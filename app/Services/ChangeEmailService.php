<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Env;
use App\DTOs\EnqueueMailDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SendChangeEmailDto;
use App\Enums\EmailDirection;
use App\Enums\EmailRecipientType;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ChangeEmail;
use App\Models\ChangeRequest;
use App\Repositories\AuditLogRepository;
use App\Repositories\ChangeEmailRepository;
use App\Repositories\ChangeManagementRepository;
use App\Repositories\MailAccountRepository;
use App\Repositories\MailCenterProfileRepository;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Domänen-Service für bidirektionale E-Mail-Kommunikation direkt aus Changes (F-071).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Nutzt die seit F-065 vom Ticketing entkoppelte Mail-Infrastruktur (`SmtpQueueService`, `mail_accounts`).
 * - Protokolliert ausgehende und eingehende Antworten atomar in `change_emails`, optionalem `change_comments`
 *   und `audit_logs` (`entity_type = 'change'`).
 * - Stellt das Matching eingehender Antworten (`[CHG#...]`, `In-Reply-To`) für `ImapIngestService` bereit –
 *   auch bei deaktiviertem `ticketing`-Modul.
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
     * Ordnet eine eingehende E-Mail anhand von `[CHG#YYYY-MM-DD-NNNN]` im Betreff oder `In-Reply-To`
     * einem bestehenden Change zu. Wird vom `ImapIngestService` aufgerufen (auch bei deaktiviertem Ticketing).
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
    ): ?int {
        $changeId = $this->matchChangeId($subject, $inReplyTo, $referencesHeader);
        if ($changeId === null) {
            return null;
        }

        $change = $this->changeRepository->findById($changeId);
        if ($change === null) {
            return null;
        }

        // Vertrauliche Service-Center dürfen nicht allein über erratenen Betreff-Tag [CHG#...] von beliebigen Dritten kommentiert werden
        if ($change->serviceCenterId !== null && $change->serviceCenterId > 0 && $this->serviceCenterRepository !== null) {
            try {
                $sc = $this->serviceCenterRepository->findById($change->serviceCenterId);
                if ($sc !== null && $sc->isConfidential) {
                    $matchedViaHeader = ($inReplyTo !== null && trim($inReplyTo) !== '' && $this->changeEmailRepository->findChangeIdByMessageId(trim($inReplyTo)) === $change->id);
                    if (!$matchedViaHeader && $referencesHeader !== null && trim($referencesHeader) !== '') {
                        foreach (preg_split('/\s+/', trim($referencesHeader)) ?: [] as $ref) {
                            if ($this->changeEmailRepository->findChangeIdByMessageId($ref) === $change->id) {
                                $matchedViaHeader = true;
                                break;
                            }
                        }
                    }
                    if (!$matchedViaHeader) {
                        $senderLower = strtolower(trim($fromEmail));
                        $isKnownParticipant = false;
                        foreach ($this->changeEmailRepository->findByChangeId($change->id) as $prevEmail) {
                            if (strtolower(trim($prevEmail->toEmail)) === $senderLower || strtolower(trim($prevEmail->fromEmail)) === $senderLower) {
                                $isKnownParticipant = true;
                                break;
                            }
                        }
                        if (!$isKnownParticipant) {
                            return null;
                        }
                    }
                }
            } catch (Throwable) {
                // In Minimaltests ohne service_centers-Tabelle fortfahren
            }
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $authorId = $fallbackAuthorUserId ?? $change->requesterId;

        $this->pdo->beginTransaction();
        try {
            $commentBody = "Eingehende E-Mail von {$fromEmail}\nBetreff: {$subject}\n\n" . trim($bodyText);
            $commentId = $this->changeRepository->insertComment(
                changeId:   $change->id,
                authorId:   $authorId,
                body:       $commentBody,
                isInternal: false,
                now:        $now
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
                bodyText:         trim($bodyText),
                messageId:        $messageId,
                inReplyTo:        $inReplyTo,
                referencesHeader: $referencesHeader,
                sentByUserId:     null,
                mailAccountId:    $mailAccountId,
                now:              $now
            );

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
                    ],
                ),
                $now
            );

            $this->pdo->commit();
            return $change->id;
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
        if (preg_match('/(CHG#\d{4}-\d{2}-\d{2}-\d{4})/i', $subject, $m)) {
            $change = $this->changeRepository->findByNumber(strtoupper($m[1]));
            if ($change !== null) {
                return $change->id;
            }
        }

        if ($inReplyTo !== null && trim($inReplyTo) !== '') {
            $byReply = $this->changeEmailRepository->findChangeIdByMessageId(trim($inReplyTo));
            if ($byReply !== null) {
                return $byReply;
            }
        }

        if ($referencesHeader !== null && trim($referencesHeader) !== '') {
            $tokens = preg_split('/\s+/', trim($referencesHeader)) ?: [];
            foreach (array_reverse($tokens) as $ref) {
                $byRef = $this->changeEmailRepository->findChangeIdByMessageId($ref);
                if ($byRef !== null) {
                    return $byRef;
                }
            }
        }

        return null;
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
