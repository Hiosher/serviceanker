<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Env;
use App\DTOs\EmailAuthEvaluationDto;
use App\DTOs\EnqueueMailDto;
use App\DTOs\InboundThreadActionResultDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SendChangeEmailDto;
use App\Enums\EmailDirection;
use App\Enums\EmailRecipientType;
use App\Enums\MailAuthCheckMode;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ChangeEmail;
use App\Models\ChangeRequest;
use App\Models\MailAccount;
use App\Repositories\AuditLogRepository;
use App\Repositories\ChangeEmailRepository;
use App\Repositories\ChangeManagementRepository;
use App\Repositories\MailAccountRepository;
use App\Repositories\MailCenterProfileRepository;
use App\Repositories\UserRepository;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Domänen-Service für bidirektionale E-Mail-Kommunikation direkt aus Changes (F-071 / F-118).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Nutzt die seit F-065 vom Ticketing entkoppelte Mail-Infrastruktur (`SmtpQueueService`, `mail_accounts`).
 * - Protokolliert ausgehende und eingehende Antworten atomar in `change_emails`, optionalem `change_comments`
 *   und `audit_logs` (`entity_type = 'change'`).
 * - Isoliert unbekannte Dritte als interne Notiz (`is_internal = 1`) und erzwingt für vertrauliche
 *   Service-Center eine fail-closed Teilnehmerprüfung ohne `In-Reply-To`-Bypass (F-118).
 */
final readonly class ChangeEmailService
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo,
        private ChangeManagementRepository $changeRepository,
        private ChangeEmailRepository $changeEmailRepository,
        private AuditLogRepository $auditLogRepository,
        private SmtpQueueService $smtpQueueService,
        private ClockInterface $clock,
        private ?MailCenterProfileRepository $mailCenterProfileRepository = null,
        private ?MailAccountRepository $mailAccountRepository = null,
        private ?\App\Repositories\ServiceCenterRepository $serviceCenterRepository = null,
        private ?UserRepository $userRepository = null,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    /**
     * @return list<ChangeEmail>
     */
    public function listEmailsForChange(int $changeId): array
    {
        return $this->changeEmailRepository->findByChangeId($changeId);
    }

    public function sendEmail(SendChangeEmailDto $dto): int
    {
        $change = $this->changeRepository->findById($dto->changeId);
        if ($change === null) {
            throw new NotFoundException("Change #{$dto->changeId} wurde nicht gefunden.");
        }

        $toEmail = trim($dto->toEmail);
        if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            throw new ValidationException('Bitte gib eine gültige Empfänger-E-Mail-Adresse an.', ['to_email' => 'Ungültige E-Mail-Adresse']);
        }

        $bodyText = trim($dto->bodyText);
        if ($bodyText === '') {
            throw new ValidationException('Der E-Mail-Text darf nicht leer sein.', ['body_text' => 'Pflichtfeld']);
        }

        $subject = trim($dto->subject);
        if ($subject === '') {
            $subject = "[{$change->changeNumber}] {$change->title}";
        } elseif (!str_contains($subject, $change->changeNumber)) {
            $subject = "[{$change->changeNumber}] {$subject}";
        }

        $sender = $this->resolveSenderContext($change);
        $now = $this->clock->now()->setTimezone($this->utc);
        $messageId = '<chg-' . $change->id . '-' . bin2hex(random_bytes(8)) . '@serviceanker.local>';

        $fullBody = $bodyText;
        if (!empty($sender['signatureText'])) {
            $fullBody .= "\n\n-- \n" . $sender['signatureText'];
        }

        $this->pdo->beginTransaction();
        try {
            $commentId = null;
            if ($dto->addPublicComment) {
                $commentBody = "E-Mail gesendet an {$toEmail}\nBetreff: {$subject}\n\n{$bodyText}";
                $commentId = $this->changeRepository->insertComment(
                    changeId:   $change->id,
                    authorId:   $dto->actorUserId,
                    body:       $commentBody,
                    isInternal: false,
                    now:        $now
                );
            }

            $cleanCc = $this->validateAndNormalizeCc($dto->ccEmails);

            $emailId = $this->changeEmailRepository->insert(
                changeId:         $change->id,
                commentId:        $commentId,
                direction:        EmailDirection::OUTBOUND,
                recipientType:    $dto->recipientType,
                fromEmail:        $sender['email'],
                toEmail:          $toEmail,
                ccEmails:         $cleanCc,
                subject:          $subject,
                bodyText:         $fullBody,
                messageId:        $messageId,
                inReplyTo:        $dto->inReplyTo,
                referencesHeader: $dto->referencesHeader,
                sentByUserId:     $dto->actorUserId,
                mailAccountId:    $sender['accountId'],
                now:              $now
            );

            $this->smtpQueueService->enqueue(new EnqueueMailDto(
                ticketId:        null,
                recipientEmail:  $toEmail,
                recipientName:   null,
                subject:         $subject,
                bodyText:        $fullBody,
                eventName:       'change.email_sent',
                messageIdHeader: $messageId,
                inReplyToHeader: $dto->inReplyTo,
                mailAccountId:   $sender['accountId'],
                serviceCenterId: $change->serviceCenterId,
                ccEmails:        $cleanCc,
            ));

            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'change',
                    entityId:    $change->id,
                    action:      'email_sent',
                    actorUserId: $dto->actorUserId,
                    oldValues:   null,
                    newValues:   [
                        'change_email_id' => $emailId,
                        'to_email'        => $toEmail,
                        'subject'         => $subject,
                    ],
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ),
                $now
            );

            $this->pdo->commit();
            return $emailId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Abwärtskompatibler Wrapper für Tests/Bestandsaufrufer: liefert die Change-ID oder `null` (auch bei Quarantäne).
     */
    public function ingestInboundReply(
        string $fromEmail,
        string $toEmail,
        string $subject,
        string $bodyText,
        ?string $messageId = null,
        ?string $inReplyTo = null,
        ?string $referencesHeader = null,
        ?int $mailAccountId = null,
        ?int $fallbackAuthorUserId = null,
        ?MailAccount $mailAccount = null,
        ?EmailAuthEvaluationDto $authEvaluation = null,
    ): ?int {
        $res = $this->ingestInboundReplyWithResult(
            fromEmail:            $fromEmail,
            toEmail:              $toEmail,
            subject:              $subject,
            bodyText:             $bodyText,
            messageId:            $messageId,
            inReplyTo:            $inReplyTo,
            referencesHeader:     $referencesHeader,
            mailAccountId:        $mailAccountId,
            fallbackAuthorUserId: $fallbackAuthorUserId,
            mailAccount:          $mailAccount,
            authEvaluation:       $authEvaluation,
        );

        if ($res === null || $res->action !== InboundThreadActionResultDto::ACTION_COMMENTED) {
            return null;
        }

        return $res->entityId;
    }

    /**
     * Ordnet eine eingehende E-Mail anhand von `[CHG#YYYY-MM-DD-NNNN]` oder `In-Reply-To`/`References`
     * einem bestehenden Change zu und wendet F-118-Teilnehmer-, Vertraulichkeits- und Auth-Prüfungen an.
     */
    public function ingestInboundReplyWithResult(
        string $fromEmail,
        string $toEmail,
        string $subject,
        string $bodyText,
        ?string $messageId = null,
        ?string $inReplyTo = null,
        ?string $referencesHeader = null,
        ?int $mailAccountId = null,
        ?int $fallbackAuthorUserId = null,
        ?MailAccount $mailAccount = null,
        ?EmailAuthEvaluationDto $authEvaluation = null,
    ): ?InboundThreadActionResultDto {
        $match = $this->matchChangeWithDetails($subject, $inReplyTo, $referencesHeader);
        if ($match === null) {
            return null;
        }

        $change = $this->changeRepository->findById($match['changeId']);
        if ($change === null) {
            return null;
        }

        $fromLower = strtolower(trim($fromEmail));
        [$participantRole, $knownInSystem] = $this->classifyParticipant($change, $fromLower);
        $isConfidential = $this->isConfidentialServiceCenterFailClosed($change->serviceCenterId);

        if ($isConfidential === null) {
            return new InboundThreadActionResultDto(
                action:           InboundThreadActionResultDto::ACTION_QUARANTINED,
                entityId:         $change->id,
                entityType:       'change',
                serviceCenterId:  $change->serviceCenterId,
                matchedVia:       $match['matchedVia'],
                quarantineReason: 'confidential_unauthorized',
            );
        }

        $authMode = $mailAccount?->authCheckMode ?? MailAuthCheckMode::OFF;

        // 1. Vertrauliche Service-Center: In-Reply-To darf niemals Teilnehmerprüfung umgehen (F-118)
        if ($isConfidential && $participantRole === 'third_party') {
            return new InboundThreadActionResultDto(
                action:           InboundThreadActionResultDto::ACTION_QUARANTINED,
                entityId:         $change->id,
                entityType:       'change',
                serviceCenterId:  $change->serviceCenterId,
                matchedVia:       $match['matchedVia'],
                quarantineReason: $match['matchedViaHeader'] ? 'header_bypass_blocked' : 'confidential_unauthorized',
            );
        }

        // 2. Authentication-Results im Modus Strict (Anti-Spoofing)
        if ($authMode === MailAuthCheckMode::STRICT && $authEvaluation !== null) {
            $mustBlock = ($isConfidential && !$authEvaluation->isPassing())
                || (($participantRole !== 'third_party' || $knownInSystem) && $authEvaluation->isRejectedInStrictMode())
                || $authEvaluation->isExplicitFailure();

            if ($mustBlock) {
                return new InboundThreadActionResultDto(
                    action:           InboundThreadActionResultDto::ACTION_QUARANTINED,
                    entityId:         $change->id,
                    entityType:       'change',
                    serviceCenterId:  $change->serviceCenterId,
                    matchedVia:       $match['matchedVia'],
                    quarantineReason: 'spoofing_suspected',
                );
            }
        }

        $isInternal = ($participantRole === 'third_party');
        $recipientType = $participantRole === 'requester'
            ? EmailRecipientType::REQUESTER
            : EmailRecipientType::THIRD_PARTY;

        $authWarning = '';
        if ($authMode === MailAuthCheckMode::SOFT && $authEvaluation !== null && !$authEvaluation->isPassing() && $authEvaluation->status !== EmailAuthEvaluationDto::STATUS_NOT_CHECKED) {
            $authWarning = "[Warnung E-Mail-Auth: {$authEvaluation->status}" . ($authEvaluation->detailNote ? " – {$authEvaluation->detailNote}" : '') . "]\n";
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $authorId = $fallbackAuthorUserId ?? $change->requesterId;

        $this->pdo->beginTransaction();
        try {
            $rolePrefix = $isInternal ? 'Eingehende Dritt-E-Mail (intern) von' : 'Eingehende E-Mail von';
            $commentBody = "{$authWarning}{$rolePrefix} {$fromEmail}\nBetreff: {$subject}\n\n" . trim($bodyText);
            $commentId = $this->changeRepository->insertComment(
                changeId:   $change->id,
                authorId:   $authorId,
                body:       $commentBody,
                isInternal: $isInternal,
                now:        $now
            );

            $emailId = $this->changeEmailRepository->insert(
                changeId:         $change->id,
                commentId:        $commentId,
                direction:        EmailDirection::INBOUND,
                recipientType:    $recipientType,
                fromEmail:        $fromEmail,
                toEmail:          $toEmail,
                ccEmails:         null,
                subject:          $subject,
                bodyText:         trim($bodyText),
                messageId:        $messageId,
                inReplyTo:        $inReplyTo,
                referencesHeader: $referencesHeader,
                sentByUserId:     null,
                mailAccountId:    $mailAccountId,
                now:              $now
            );

            if ($isInternal) {
                $this->changeEmailRepository->markEmailInternal($emailId, true);
            }

            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'change',
                    entityId:    $change->id,
                    action:      'email_received',
                    actorUserId: $authorId,
                    oldValues:   null,
                    newValues:   [
                        'change_email_id' => $emailId,
                        'from_email'      => $fromEmail,
                        'subject'         => $subject,
                        'is_internal'     => $isInternal,
                        'participant'     => $participantRole,
                    ],
                ),
                $now
            );

            $this->pdo->commit();
            return new InboundThreadActionResultDto(
                action:          InboundThreadActionResultDto::ACTION_COMMENTED,
                entityId:        $change->id,
                entityType:      'change',
                serviceCenterId: $change->serviceCenterId,
                emailId:         $emailId,
                matchedVia:      $match['matchedVia'],
                isInternal:      $isInternal,
            );
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Gibt eine zuvor in Quarantäne gestellte E-Mail manuell als Kommentar/E-Mail an einen Change frei (F-118).
     */
    public function releaseQuarantinedReplyToChange(
        int $changeId,
        string $fromEmail,
        string $toEmail,
        string $subject,
        string $bodyText,
        ?string $messageId,
        ?string $inReplyTo,
        ?string $referencesHeader,
        ?int $mailAccountId,
        int $releasedByUserId,
        ?string $adminComment = null,
        bool $markInternal = true,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'WebGUI',
    ): int {
        $change = $this->changeRepository->findById($changeId);
        if ($change === null) {
            throw new NotFoundException("Change #{$changeId} wurde nicht gefunden.");
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $this->pdo->beginTransaction();
        try {
            $commentBody = sprintf(
                "[Manuell aus Quarantäne freigegebene E-Mail von %s]\nBetreff: %s\n%s\n%s",
                $fromEmail,
                $subject,
                $adminComment ? "\nHinweis bei Freigabe: {$adminComment}\n" : '',
                trim($bodyText) !== '' ? trim($bodyText) : 'E-Mail-Nachricht ohne Textkörper.'
            );

            $commentId = $this->changeRepository->insertComment(
                changeId:   $change->id,
                authorId:   $releasedByUserId,
                body:       $commentBody,
                isInternal: $markInternal,
                now:        $now,
            );

            $emailId = $this->changeEmailRepository->insert(
                changeId:         $change->id,
                commentId:        $commentId,
                direction:        EmailDirection::INBOUND,
                recipientType:    EmailRecipientType::THIRD_PARTY,
                fromEmail:        $fromEmail,
                toEmail:          $toEmail,
                ccEmails:         null,
                subject:          $subject,
                bodyText:         trim($bodyText) !== '' ? trim($bodyText) : 'E-Mail-Nachricht ohne Textkörper.',
                messageId:        $messageId,
                inReplyTo:        $inReplyTo,
                referencesHeader: $referencesHeader,
                sentByUserId:     null,
                mailAccountId:    $mailAccountId,
                now:              $now,
            );

            if ($markInternal) {
                $this->changeEmailRepository->markEmailInternal($emailId, true);
            }

            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'change',
                    entityId:    $change->id,
                    action:      'quarantined_email_released',
                    actorUserId: $releasedByUserId,
                    oldValues:   null,
                    newValues:   [
                        'change_email_id' => $emailId,
                        'from_email'      => $fromEmail,
                        'is_internal'     => $markInternal,
                    ],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ),
                $now
            );

            $this->pdo->commit();
            return $emailId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Sucht einen passenden Change anhand von Betreff-Nummer (`CHG#...`) oder `In-Reply-To`/`References`.
     */
    public function matchChangeId(string $subject, ?string $inReplyTo = null, ?string $referencesHeader = null): ?int
    {
        $match = $this->matchChangeWithDetails($subject, $inReplyTo, $referencesHeader);
        return $match !== null ? $match['changeId'] : null;
    }

    /**
     * @return array{changeId: int, matchedViaHeader: bool, matchedVia: string}|null
     */
    private function matchChangeWithDetails(string $subject, ?string $inReplyTo, ?string $referencesHeader): ?array
    {
        $headerMatchedId = null;
        $headerType      = null;

        if ($inReplyTo !== null && trim($inReplyTo) !== '') {
            $byReply = $this->changeEmailRepository->findChangeIdByMessageId(trim($inReplyTo));
            if ($byReply !== null) {
                $headerMatchedId = $byReply;
                $headerType      = 'in_reply_to';
            }
        }

        if ($headerMatchedId === null && $referencesHeader !== null && trim($referencesHeader) !== '') {
            $tokens = preg_split('/\s+/', trim($referencesHeader)) ?: [];
            foreach (array_reverse($tokens) as $ref) {
                $byRef = $this->changeEmailRepository->findChangeIdByMessageId($ref);
                if ($byRef !== null) {
                    $headerMatchedId = $byRef;
                    $headerType      = 'references';
                    break;
                }
            }
        }

        if (preg_match('/(CHG#\d{4}-\d{2}-\d{2}-\d{4})/i', $subject, $m)) {
            $change = $this->changeRepository->findByNumber(strtoupper($m[1]));
            if ($change !== null) {
                $sameByHeader = ($headerMatchedId !== null && $headerMatchedId === $change->id);
                return [
                    'changeId'         => $change->id,
                    'matchedViaHeader' => $sameByHeader,
                    'matchedVia'       => $sameByHeader ? (string) $headerType : 'subject_tag',
                ];
            }
        }

        if ($headerMatchedId !== null) {
            return [
                'changeId'         => $headerMatchedId,
                'matchedViaHeader' => true,
                'matchedVia'       => (string) $headerType,
            ];
        }

        return null;
    }

    /**
     * @return array{0: string, 1: bool} [participantRole, knownInSystem]
     */
    private function classifyParticipant(ChangeRequest $change, string $fromLower): array
    {
        if ($fromLower === '') {
            return ['third_party', false];
        }

        $knownInSystem = false;
        if ($this->userRepository !== null) {
            $reqUser = $this->userRepository->findById($change->requesterId);
            if ($reqUser !== null && strtolower(trim($reqUser->email)) === $fromLower) {
                return ['requester', true];
            }

            if ($change->assignedUserId !== null) {
                $assignedUser = $this->userRepository->findById($change->assignedUserId);
                if ($assignedUser !== null && $assignedUser->isActive && strtolower(trim($assignedUser->email)) === $fromLower) {
                    return ['staff', true];
                }
            }

            $senderUser = $this->userRepository->findByIdentifier($fromLower);
            if ($senderUser !== null && $senderUser->isActive && !$senderUser->isAnonymized) {
                $knownInSystem = true;
                if ($senderUser->isSystemAdmin()) {
                    return ['staff', true];
                }
                if (
                    $change->serviceCenterId !== null
                    && $change->serviceCenterId > 0
                    && $this->serviceCenterRepository !== null
                    && $this->serviceCenterRepository->isUserAssignedToCenter($change->serviceCenterId, $senderUser->id)
                ) {
                    return ['staff', true];
                }
            }
        }

        foreach ($this->changeEmailRepository->findByChangeId($change->id) as $prevEmail) {
            if ($prevEmail->isInternal) {
                continue;
            }
            if (
                strtolower(trim($prevEmail->toEmail)) === $fromLower
                || strtolower(trim($prevEmail->fromEmail)) === $fromLower
                || in_array($fromLower, $this->splitCcAddresses($prevEmail->ccEmails), true)
            ) {
                return ['known_contact', $knownInSystem];
            }
        }

        return ['third_party', $knownInSystem];
    }

    /**
     * @return list<string>
     */
    private function splitCcAddresses(?string $rawCc): array
    {
        if ($rawCc === null || trim($rawCc) === '') {
            return [];
        }
        $list = [];
        foreach (preg_split('/[,;]+/', $rawCc) ?: [] as $part) {
            $clean = strtolower(trim($part));
            if ($clean !== '') {
                $list[] = $clean;
            }
        }
        return $list;
    }

    /**
     * @return ?bool null bedeutet Datenbank-/Vertraulichkeitsfehler -> Fail-Closed Quarantäne
     */
    private function isConfidentialServiceCenterFailClosed(?int $serviceCenterId): ?bool
    {
        if ($serviceCenterId === null || $serviceCenterId <= 0 || $this->serviceCenterRepository === null) {
            return false;
        }
        try {
            $sc = $this->serviceCenterRepository->findById($serviceCenterId);
            return $sc !== null && $sc->isConfidential;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array{email: string, name: ?string, accountId: ?int, signatureText: ?string}
     */
    private function resolveSenderContext(ChangeRequest $change): array
    {
        if ($change->serviceCenterId !== null && $this->mailCenterProfileRepository !== null && $this->mailAccountRepository !== null) {
            $profile = $this->mailCenterProfileRepository->findByServiceCenterId($change->serviceCenterId);
            if ($profile !== null && $profile->outboundAccountId !== null) {
                $outAccount = $this->mailAccountRepository->findById($profile->outboundAccountId);
                if ($outAccount !== null && $outAccount->isOutboundEnabled) {
                    return [
                        'email'         => $outAccount->emailAddress,
                        'name'          => $profile->senderDisplayName ?? $outAccount->fromName,
                        'accountId'     => $outAccount->id,
                        'signatureText' => $profile->emailSignatureText,
                    ];
                }
            }

            $scAccount = $this->mailAccountRepository->findOutboundAccountForServiceCenter($change->serviceCenterId);
            if ($scAccount !== null && $scAccount->isOutboundEnabled) {
                return [
                    'email'         => $scAccount->emailAddress,
                    'name'          => $scAccount->fromName,
                    'accountId'     => $scAccount->id,
                    'signatureText' => null,
                ];
            }
        }

        $fallbackEmail = Env::get('MAIL_FROM_ADDRESS', 'noreply@serviceanker.local') ?: 'noreply@serviceanker.local';
        $fallbackName  = Env::get('MAIL_FROM_NAME', 'ServiceAnker Change Management') ?: 'ServiceAnker Change Management';

        return [
            'email'         => $fallbackEmail,
            'name'          => $fallbackName,
            'accountId'     => null,
            'signatureText' => null,
        ];
    }

    private function validateAndNormalizeCc(?string $ccEmails): ?string
    {
        if ($ccEmails === null || trim($ccEmails) === '') {
            return null;
        }

        $parts = array_map('trim', preg_split('/[,;]+/', $ccEmails) ?: []);
        $valid = [];
        $seen  = [];
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            if (preg_match('/[\s<>"\'\\\\]/', $part) === 1 || filter_var($part, FILTER_VALIDATE_EMAIL) === false) {
                throw new ValidationException("Ungültige CC-E-Mail-Adresse: {$part}", ['cc_emails' => 'Ungültige E-Mail-Adresse']);
            }
            $lower = strtolower($part);
            if (!isset($seen[$lower])) {
                $seen[$lower] = true;
                $valid[]      = $part;
            }
        }

        return $valid !== [] ? implode(', ', $valid) : null;
    }
}
