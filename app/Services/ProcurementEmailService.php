<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Env;
use App\Core\EventDispatcher;
use App\DTOs\EmailAuthEvaluationDto;
use App\DTOs\EnqueueMailDto;
use App\DTOs\InboundEmailAttachmentDto;
use App\DTOs\InboundThreadActionResultDto;
use App\DTOs\Procurement\SendProcurementEmailDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\EmailDirection;
use App\Enums\EmailRecipientType;
use App\Enums\MailAuthCheckMode;
use App\Enums\ProcurementDocumentCategory;
use App\Events\ProcurementEmailReceivedEvent;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\AppProcurementEmail;
use App\Models\AppProcurementRequest;
use App\Models\MailAccount;
use App\Repositories\AppProcurementEmailRepository;
use App\Repositories\AppProcurementGateRepository;
use App\Repositories\AppProcurementRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\MailAccountRepository;
use App\Repositories\MailCenterProfileRepository;
use App\Repositories\MailSettingsRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\UserRepository;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Domänen-Service für bidirektionale E-Mail-Kommunikation in Beschaffungsakten (F-072).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Nutzt die vom Ticketing entkoppelte Mail-Infrastruktur (`SmtpQueueService`, `mail_accounts`, F-065).
 * - Löst das Absenderpostfach mandantenbezogen über das Service-Center der Beschaffungsakte auf
 *   (`MailCenterProfile` -> Service-Center-`MailAccount` -> Standard-Outbound -> `.env`-Fallback).
 * - Persistiert ausgehende/eingehende Mails, importierte Anhänge, optionale Hersteller-SLA-Pausen
 *   und Audit-Trail-Einträge atomar in einer Transaktion; Domain-Events werden erst nach `commit()` gefeuert.
 * - Schützt vertrauliche Service-Center im Inbound-Ingest vor Fremd-Einschleusung per erratenem `[APP#...]`.
 */
final readonly class ProcurementEmailService
{
    private const BLOCKED_EXTENSIONS = [
        'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phar',
        'html', 'htm', 'svg', 'js', 'mjs', 'sh', 'bash', 'bat', 'cmd',
        'ps1', 'exe', 'dll', 'com', 'msi',
    ];

    private const BLOCKED_MIME_FRAGMENTS = [
        'application/x-php', 'text/x-php', 'application/x-httpd-php',
        'text/html', 'image/svg+xml', 'application/javascript', 'text/javascript',
    ];

    private DateTimeZone $utc;
    private string $storageBaseDir;
    private ProcurementDocumentExtractorService $extractorService;

    public function __construct(
        private PDO $pdo,
        private AppProcurementRepository $procurementRepository,
        private AppProcurementGateRepository $gateRepository,
        private AppProcurementEmailRepository $emailRepository,
        private AuditLogRepository $auditLogRepository,
        private SmtpQueueService $smtpQueueService,
        private ClockInterface $clock,
        private ?MailCenterProfileRepository $mailCenterProfileRepository = null,
        private ?MailAccountRepository $mailAccountRepository = null,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?UserRepository $userRepository = null,
        ?ProcurementDocumentExtractorService $extractorService = null,
        private ?AppProcurementSlaService $slaService = null,
        private ?EventDispatcher $eventDispatcher = null,
        private ?MailSettingsRepository $mailSettingsRepository = null,
        ?string $storageBaseDir = null,
    ) {
        $this->utc              = new DateTimeZone('UTC');
        $this->extractorService = $extractorService ?? new ProcurementDocumentExtractorService();
        $this->storageBaseDir   = $storageBaseDir ?? (dirname(__DIR__, 2) . '/storage/procurement_attachments');
    }

    /**
     * @return list<AppProcurementEmail>
     */
    public function listEmailsForProcurement(int $procurementId): array
    {
        return $this->emailRepository->findByProcurementId($procurementId);
    }

    /**
     * Ermittelt Absenderadresse, Anzeigenamen, Mail-Account und Signatur des Service-Centers der Beschaffungsakte.
     *
     * @return array{email: string, name: ?string, accountId: ?int, signatureText: ?string, serviceCenterName: string}
     */
    public function resolveSenderContext(AppProcurementRequest $procurement): array
    {
        $centerId   = $procurement->serviceCenterId;
        $centerName = $procurement->serviceCenterName ?? 'Service-Center';

        if ($centerId !== null && $centerId > 0 && $this->mailAccountRepository !== null) {
            $profile = $this->mailCenterProfileRepository?->findByServiceCenterId($centerId);
            if ($profile !== null && $profile->outboundAccountId !== null) {
                $outAccount = $this->mailAccountRepository->findById($profile->outboundAccountId);
                if ($outAccount !== null && $outAccount->isOutboundEnabled) {
                    return [
                        'email'             => $outAccount->emailAddress,
                        'name'              => $profile->senderDisplayName ?? $outAccount->fromName,
                        'accountId'         => $outAccount->id,
                        'signatureText'     => $profile->emailSignatureText,
                        'serviceCenterName' => $profile->serviceCenterName ?? $centerName,
                    ];
                }
            }

            $scAccount = $this->mailAccountRepository->findOutboundAccountForServiceCenter($centerId);
            if ($scAccount !== null && $scAccount->isOutboundEnabled) {
                return [
                    'email'             => $scAccount->emailAddress,
                    'name'              => $profile?->senderDisplayName ?? $scAccount->fromName,
                    'accountId'         => $scAccount->id,
                    'signatureText'     => $profile?->emailSignatureText,
                    'serviceCenterName' => $scAccount->serviceCenterName ?? $centerName,
                ];
            }
        }

        if ($this->mailAccountRepository !== null) {
            $defaultAccount = $this->mailAccountRepository->findDefaultOutboundAccount();
            if ($defaultAccount !== null && $defaultAccount->isOutboundEnabled) {
                return [
                    'email'             => $defaultAccount->emailAddress,
                    'name'              => $defaultAccount->fromName,
                    'accountId'         => $defaultAccount->id,
                    'signatureText'     => null,
                    'serviceCenterName' => $defaultAccount->serviceCenterName ?? $centerName,
                ];
            }
        }

        $fallbackEmail = (string) (Env::get('SMTP_FROM_ADDRESS', '') ?: Env::get('MAIL_FROM_ADDRESS', 'servicedesk@serviceanker.local'));
        $fallbackName  = (string) (Env::get('SMTP_FROM_NAME', '') ?: Env::get('MAIL_FROM_NAME', 'ServiceAnker Beschaffung'));

        return [
            'email'             => $fallbackEmail !== '' ? $fallbackEmail : 'servicedesk@serviceanker.local',
            'name'              => $fallbackName !== '' ? $fallbackName : 'ServiceAnker Beschaffung',
            'accountId'         => null,
            'signatureText'     => null,
            'serviceCenterName' => $centerName,
        ];
    }

    /**
     * Versendet eine E-Mail direkt aus einer Beschaffungsakte (inkl. Reply/Forward-Threading,
     * optionaler Prüf-Gate-Zuordnung und optionaler Hersteller-SLA-Pause).
     */
    public function sendEmail(SendProcurementEmailDto $dto): AppProcurementEmail
    {
        $procurement = $this->procurementRepository->findById($dto->procurementId);
        if ($procurement === null) {
            throw new NotFoundException("Beschaffungsvorgang #{$dto->procurementId} wurde nicht gefunden.");
        }

        $toEmail = trim($dto->toEmail);
        if ($toEmail === '' || filter_var($toEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new ValidationException('Bitte gib eine gültige Empfänger-E-Mail-Adresse an.', ['to_email' => 'Ungültige E-Mail-Adresse']);
        }

        $bodyText = trim($dto->bodyText);
        if ($bodyText === '') {
            throw new ValidationException('Der Nachrichtentext darf nicht leer sein.', ['body_text' => 'Pflichtfeld']);
        }

        $cleanCc = $this->validateAndNormalizeCc($dto->ccEmails);
        $actionType = in_array($dto->actionType, ['compose', 'reply', 'forward'], true) ? $dto->actionType : 'compose';

        // Optionales Gate prüfen
        $effectiveGateId = $dto->gateInstanceId;
        if ($effectiveGateId !== null) {
            $gate = $this->gateRepository->findById($effectiveGateId);
            if ($gate === null || $gate->procurementId !== $procurement->id) {
                throw new ValidationException('Das ausgewählte Prüf-Gate gehört nicht zu dieser Beschaffungsakte.', ['gate_instance_id' => 'Ungültiges Gate']);
            }
        }

        // Threading (In-Reply-To / References) & Gate-Vererbung bei Antwort/Weiterleitung
        $inReplyTo        = null;
        $referencesHeader = null;
        $replyToEmailId   = null;

        if ($dto->replyToEmailId !== null) {
            $targetEmail = $this->emailRepository->findById($dto->replyToEmailId);
            if ($targetEmail !== null && $targetEmail->procurementId === $procurement->id) {
                $replyToEmailId = $targetEmail->id;
                if ($targetEmail->messageId !== null && trim($targetEmail->messageId) !== '') {
                    $inReplyTo = trim($targetEmail->messageId);
                    $referencesHeader = ($targetEmail->referencesHeader !== null && trim($targetEmail->referencesHeader) !== '')
                        ? trim($targetEmail->referencesHeader) . ' ' . $inReplyTo
                        : $inReplyTo;
                }
                if ($effectiveGateId === null && $targetEmail->gateInstanceId !== null) {
                    $effectiveGateId = $targetEmail->gateInstanceId;
                }
            }
        }

        if ($inReplyTo === null && $actionType === 'reply') {
            $latestInbound = $this->emailRepository->findLatestByProcurementIdAndDirection($procurement->id, EmailDirection::INBOUND);
            if ($latestInbound !== null && $latestInbound->messageId !== null) {
                $inReplyTo = trim($latestInbound->messageId);
                $referencesHeader = ($latestInbound->referencesHeader !== null && trim($latestInbound->referencesHeader) !== '')
                    ? trim($latestInbound->referencesHeader) . ' ' . $inReplyTo
                    : $inReplyTo;
            }
        }

        // Betreff sicherstellen: Vorgangsnummer [APP#YYYY-MM-DD-XXXX] muss enthalten sein
        $subject = trim($dto->subject);
        if ($subject === '') {
            $subject = "[{$procurement->requestNumber}] {$procurement->applicationName} – {$procurement->title}";
        } elseif (stripos($subject, $procurement->requestNumber) === false) {
            $subject = "[{$procurement->requestNumber}] {$subject}";
        }

        $sender       = $this->resolveSenderContext($procurement);
        $senderDomain = substr(strrchr($sender['email'], '@') ?: '@serviceanker.local', 1);
        $messageId    = sprintf('<proc-%d-%s@%s>', $procurement->id, bin2hex(random_bytes(8)), $senderDomain);
        $nowUtc       = $this->clock->now()->setTimezone($this->utc);

        $queueBody = $bodyText;
        if (!empty($sender['signatureText'])) {
            $queueBody .= "\n\n-- \n" . $sender['signatureText'];
        }

        $this->pdo->beginTransaction();
        try {
            $emailId = $this->emailRepository->insert(
                procurementId:    $procurement->id,
                gateInstanceId:   $effectiveGateId,
                direction:        EmailDirection::OUTBOUND,
                recipientType:    $dto->recipientType,
                actionType:       $actionType,
                fromEmail:        $sender['email'],
                fromName:         $sender['name'],
                toEmail:          $toEmail,
                toName:           $dto->toName,
                ccEmails:         $cleanCc,
                subject:          $subject,
                bodyText:         $bodyText,
                messageId:        $messageId,
                inReplyTo:        $inReplyTo,
                referencesHeader: $referencesHeader,
                replyToEmailId:   $replyToEmailId,
                sentByUserId:     $dto->actorUserId,
                mailAccountId:    $sender['accountId'],
                now:              $nowUtc,
            );

            $vendorPauseStarted = false;
            if ($dto->pauseSlaForVendor && $this->slaService !== null) {
                $vendorPauseStarted = $this->slaService->startVendorWaitPause(
                    procurementId:  $procurement->id,
                    gateInstanceId: $effectiveGateId,
                    actorUserId:    $dto->actorUserId,
                    ip:             $dto->ipAddress,
                    ua:             $dto->userAgent,
                );
            }

            $this->smtpQueueService->enqueue(new EnqueueMailDto(
                ticketId:        null,
                recipientEmail:  $toEmail,
                recipientName:   $dto->toName !== null && trim($dto->toName) !== '' ? trim($dto->toName) : null,
                subject:         $subject,
                bodyText:        $queueBody,
                eventName:       'procurement.email_sent',
                messageIdHeader: $messageId,
                inReplyToHeader: $inReplyTo,
                mailAccountId:   $sender['accountId'],
                serviceCenterId: $procurement->serviceCenterId,
                ccEmails:        $cleanCc,
            ));

            if ($cleanCc !== null) {
                $seenRecipients = [strtolower($toEmail) => true];
                $ccIdx = 0;
                foreach (array_map('trim', explode(',', $cleanCc)) as $ccAddress) {
                    if ($ccAddress === '' || filter_var($ccAddress, FILTER_VALIDATE_EMAIL) === false) {
                        continue;
                    }
                    $ccLower = strtolower($ccAddress);
                    if (isset($seenRecipients[$ccLower])) {
                        continue;
                    }
                    $seenRecipients[$ccLower] = true;
                    $ccIdx++;
                    $ccMessageId = sprintf('<proc-%d-cc-%d-%s@%s>', $procurement->id, $ccIdx, bin2hex(random_bytes(6)), $senderDomain);
                    $this->smtpQueueService->enqueue(new EnqueueMailDto(
                        ticketId:        null,
                        recipientEmail:  $ccAddress,
                        recipientName:   null,
                        subject:         $subject,
                        bodyText:        $queueBody,
                        eventName:       'procurement.email_sent.cc',
                        messageIdHeader: $ccMessageId,
                        inReplyToHeader: $inReplyTo,
                        mailAccountId:   $sender['accountId'],
                        serviceCenterId: $procurement->serviceCenterId,
                        ccEmails:        $cleanCc,
                    ));
                }
            }

            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    actorUserId: $dto->actorUserId,
                    entityType:  'app_procurement_request',
                    entityId:    $procurement->id,
                    action:      'procurement.email.sent',
                    oldValues:   null,
                    newValues:   [
                        'procurement_email_id' => $emailId,
                        'to_email'             => $toEmail,
                        'cc_emails'            => $cleanCc,
                        'subject'              => $subject,
                        'action_type'          => $actionType,
                        'gate_instance_id'     => $effectiveGateId,
                        'reply_to_email_id'    => $replyToEmailId,
                        'vendor_pause_started' => $vendorPauseStarted,
                    ],
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ),
                $nowUtc
            );

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $persisted = $this->emailRepository->findById($emailId);
        if ($persisted === null) {
            throw new \RuntimeException('Beschaffungs-E-Mail konnte nach dem Speichern nicht geladen werden.');
        }

        return $persisted;
    }

    /**
     * Abwärtskompatibler Wrapper für Bestandsaufrufer/Tests: gibt Array oder `null` (auch bei Quarantäne) zurück.
     *
     * @param list<InboundEmailAttachmentDto> $attachments
     * @return array{procurementId: int, emailId: int, attachmentsImported: int}|null
     */
    public function ingestInboundReply(
        string $fromEmail,
        string $toEmail,
        string $subject,
        string $bodyText,
        ?string $fromName = null,
        ?string $messageId = null,
        ?string $inReplyTo = null,
        ?string $referencesHeader = null,
        ?string $ccEmails = null,
        ?int $mailAccountId = null,
        ?int $fallbackAuthorUserId = null,
        array $attachments = [],
        ?MailAccount $mailAccount = null,
        ?EmailAuthEvaluationDto $authEvaluation = null,
    ): ?array {
        $res = $this->ingestInboundReplyWithResult(
            fromEmail:            $fromEmail,
            toEmail:              $toEmail,
            subject:              $subject,
            bodyText:             $bodyText,
            fromName:             $fromName,
            messageId:            $messageId,
            inReplyTo:            $inReplyTo,
            referencesHeader:     $referencesHeader,
            ccEmails:             $ccEmails,
            mailAccountId:        $mailAccountId,
            fallbackAuthorUserId: $fallbackAuthorUserId,
            attachments:          $attachments,
            mailAccount:          $mailAccount,
            authEvaluation:       $authEvaluation,
        );

        if ($res === null || $res->action !== InboundThreadActionResultDto::ACTION_COMMENTED) {
            return null;
        }

        return [
            'procurementId'       => $res->entityId,
            'emailId'             => (int) ($res->emailId ?? 0),
            'attachmentsImported' => $res->attachmentsImported,
        ];
    }

    /**
     * Ordnet eine eingehende E-Mail (`[APP#YYYY-MM-DD-XXXX]` oder `In-Reply-To`/`References`)
     * einer Beschaffungsakte zu und erzwingt F-118-Teilnehmer-, Vertraulichkeits- und Auth-Schutz.
     *
     * @param list<InboundEmailAttachmentDto> $attachments
     */
    public function ingestInboundReplyWithResult(
        string $fromEmail,
        string $toEmail,
        string $subject,
        string $bodyText,
        ?string $fromName = null,
        ?string $messageId = null,
        ?string $inReplyTo = null,
        ?string $referencesHeader = null,
        ?string $ccEmails = null,
        ?int $mailAccountId = null,
        ?int $fallbackAuthorUserId = null,
        array $attachments = [],
        ?MailAccount $mailAccount = null,
        ?EmailAuthEvaluationDto $authEvaluation = null,
    ): ?InboundThreadActionResultDto {
        $match = $this->matchProcurementAndThread($subject, $inReplyTo, $referencesHeader);
        if ($match === null) {
            return null;
        }

        $procurement = $this->procurementRepository->findById($match['procurementId']);
        if ($procurement === null) {
            return null;
        }

        $parentEmail      = $match['parentEmail'];
        $matchedViaHeader = $match['matchedViaHeader'];
        $matchedVia       = $match['matchedVia'] ?? ($matchedViaHeader ? 'in_reply_to' : 'subject_tag');
        $fromLower        = strtolower(trim($fromEmail));

        [$participantRole, $knownInSystem] = $this->classifyParticipant($procurement, $fromLower);
        $isConfidential = $this->isConfidentialServiceCenterFailClosed($procurement->serviceCenterId);

        if ($isConfidential === null) {
            return new InboundThreadActionResultDto(
                action:           InboundThreadActionResultDto::ACTION_QUARANTINED,
                entityId:         $procurement->id,
                entityType:       'app_procurement',
                serviceCenterId:  $procurement->serviceCenterId,
                matchedVia:       $matchedVia,
                quarantineReason: 'confidential_unauthorized',
            );
        }

        // Vertrauliche Service-Center: In-Reply-To umgeht niemals Teilnehmerprüfung (F-118)
        if ($isConfidential && $participantRole === 'third_party') {
            return new InboundThreadActionResultDto(
                action:           InboundThreadActionResultDto::ACTION_QUARANTINED,
                entityId:         $procurement->id,
                entityType:       'app_procurement',
                serviceCenterId:  $procurement->serviceCenterId,
                matchedVia:       $matchedVia,
                quarantineReason: $matchedViaHeader ? 'header_bypass_blocked' : 'confidential_unauthorized',
            );
        }

        $authMode = $mailAccount?->authCheckMode ?? MailAuthCheckMode::OFF;
        if ($authMode === MailAuthCheckMode::STRICT && $authEvaluation !== null) {
            $mustBlock = ($isConfidential && !$authEvaluation->isPassing())
                || (($participantRole !== 'third_party' || $knownInSystem) && $authEvaluation->isRejectedInStrictMode())
                || $authEvaluation->isExplicitFailure();

            if ($mustBlock) {
                return new InboundThreadActionResultDto(
                    action:           InboundThreadActionResultDto::ACTION_QUARANTINED,
                    entityId:         $procurement->id,
                    entityType:       'app_procurement',
                    serviceCenterId:  $procurement->serviceCenterId,
                    matchedVia:       $matchedVia,
                    quarantineReason: 'spoofing_suspected',
                );
            }
        }

        $isInternal    = ($participantRole === 'third_party');
        $recipientType = $participantRole === 'requester'
            ? EmailRecipientType::REQUESTER
            : EmailRecipientType::THIRD_PARTY;

        $authWarning = '';
        if ($authMode === MailAuthCheckMode::SOFT && $authEvaluation !== null && !$authEvaluation->isPassing() && $authEvaluation->status !== EmailAuthEvaluationDto::STATUS_NOT_CHECKED) {
            $authWarning = "[Warnung E-Mail-Auth: {$authEvaluation->status}" . ($authEvaluation->detailNote ? " – {$authEvaluation->detailNote}" : '') . "]\n\n";
        }

        $inheritedGateId = $parentEmail?->gateInstanceId;
        $cleanBody       = $authWarning . (trim($bodyText) !== '' ? trim($bodyText) : 'E-Mail-Nachricht ohne Textkörper.');
        $cleanFromName   = $fromName !== null ? trim(trim($fromName), '"\'') : null;
        if ($cleanFromName === '') {
            $cleanFromName = null;
        }

        $nowUtc         = $this->clock->now()->setTimezone($this->utc);
        $uploaderUserId = ($fallbackAuthorUserId !== null && $fallbackAuthorUserId > 0)
            ? $fallbackAuthorUserId
            : $procurement->requesterUserId;

        $importedAttachmentNames = [];
        $skippedAttachments      = [];
        $storedTempPaths         = [];

        $this->pdo->beginTransaction();
        try {
            $emailId = $this->emailRepository->insert(
                procurementId:    $procurement->id,
                gateInstanceId:   $inheritedGateId,
                direction:        EmailDirection::INBOUND,
                recipientType:    $recipientType,
                actionType:       'inbound',
                fromEmail:        trim($fromEmail),
                fromName:         $cleanFromName,
                toEmail:          trim($toEmail),
                toName:           null,
                ccEmails:         $ccEmails !== null && trim($ccEmails) !== '' ? trim($ccEmails) : null,
                subject:          trim($subject) !== '' ? trim($subject) : "[{$procurement->requestNumber}] Eingehende E-Mail",
                bodyText:         $cleanBody,
                messageId:        $messageId,
                inReplyTo:        $inReplyTo,
                referencesHeader: $referencesHeader,
                replyToEmailId:   $parentEmail?->id,
                sentByUserId:     null,
                mailAccountId:    $mailAccountId,
                now:              $nowUtc,
            );

            if ($isInternal) {
                $this->emailRepository->markEmailInternal($emailId, true);
            }

            // Eingehende Dateianhänge ablegen; bei unbekannten Dritten (isInternal) intern markieren & KI-Textextraktion deaktivieren (F-118)
            foreach ($attachments as $att) {
                $importResult = $this->persistInboundAttachment(
                    procurement:        $procurement,
                    emailId:            $emailId,
                    gateInstanceId:     $inheritedGateId,
                    uploadedByUserId:   $uploaderUserId,
                    attachment:         $att,
                    nowUtc:             $nowUtc,
                    skipTextExtraction: $isInternal,
                    isInternal:         $isInternal,
                );
                if ($importResult['imported']) {
                    $importedAttachmentNames[] = $importResult['filename'];
                    if ($importResult['storedPath'] !== null) {
                        $storedTempPaths[] = $importResult['storedPath'];
                    }
                } else {
                    $skippedAttachments[] = $importResult['filename'] . ' (' . $importResult['reason'] . ')';
                }
            }

            // Hersteller-SLA-Pausen nur durch verifizierte Teilnehmer fortsetzen (niemals durch unbekannte Dritte, F-118)
            $resumedPauses = 0;
            if (!$isInternal && $this->slaService !== null) {
                $resumedPauses = $this->slaService->resumeVendorWaitPauses(
                    procurementId:  $procurement->id,
                    gateInstanceId: $inheritedGateId,
                    actorUserId:    $fallbackAuthorUserId,
                    reason:         'inbound_email',
                    ip:             '127.0.0.1',
                    ua:             'CLI/ImapIngestService',
                );
            }

            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    actorUserId: $fallbackAuthorUserId,
                    entityType:  'app_procurement_request',
                    entityId:    $procurement->id,
                    action:      'procurement.email.received',
                    oldValues:   null,
                    newValues:   [
                        'procurement_email_id'  => $emailId,
                        'from_email'            => trim($fromEmail),
                        'subject'               => $subject,
                        'gate_instance_id'      => $inheritedGateId,
                        'reply_to_email_id'     => $parentEmail?->id,
                        'attachments_imported'  => count($importedAttachmentNames),
                        'skipped_attachments'   => $skippedAttachments,
                        'vendor_pauses_resumed' => $resumedPauses,
                        'is_internal'           => $isInternal,
                        'participant'           => $participantRole,
                    ],
                    ipAddress:   '127.0.0.1',
                    userAgent:   'CLI/ImapIngestService',
                ),
                $nowUtc
            );

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            foreach ($storedTempPaths as $path) {
                @unlink($path);
            }
            throw $e;
        }

        // Domain-Event erst nach erfolgreichem Commit dispatchen (Architekturregel 7)
        if ($this->eventDispatcher !== null) {
            $persistedEmail = $this->emailRepository->findById($emailId);
            if ($persistedEmail !== null) {
                $gate = $inheritedGateId !== null ? $this->gateRepository->findById($inheritedGateId) : null;
                $this->eventDispatcher->dispatch(new ProcurementEmailReceivedEvent(
                    procurement:             $procurement,
                    email:                   $persistedEmail,
                    gate:                    $gate,
                    parentSentByUserId:      $parentEmail?->sentByUserId,
                    importedAttachmentNames: $importedAttachmentNames,
                    occurredAt:              $nowUtc,
                    isInternal:              $isInternal,
                ));
            }
        }

        return new InboundThreadActionResultDto(
            action:              InboundThreadActionResultDto::ACTION_COMMENTED,
            entityId:            $procurement->id,
            entityType:          'app_procurement',
            serviceCenterId:     $procurement->serviceCenterId,
            emailId:             $emailId,
            attachmentsImported: count($importedAttachmentNames),
            matchedVia:          $matchedVia,
            isInternal:          $isInternal,
        );
    }

    /**
     * Gibt eine zuvor in Quarantäne gestellte E-Mail manuell an eine Beschaffungsakte frei (F-118).
     *
     * @param list<InboundEmailAttachmentDto> $attachments
     * @return array{procurementId: int, emailId: int, attachmentsImported: int}
     */
    public function releaseQuarantinedReplyToProcurement(
        int $procurementId,
        string $fromEmail,
        string $toEmail,
        string $subject,
        string $bodyText,
        ?string $fromName,
        ?string $messageId,
        ?string $inReplyTo,
        ?string $referencesHeader,
        ?string $ccEmails,
        ?int $mailAccountId,
        int $releasedByUserId,
        array $attachments = [],
        ?string $adminComment = null,
        bool $markInternal = true,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'WebGUI',
    ): array {
        $procurement = $this->procurementRepository->findById($procurementId);
        if ($procurement === null) {
            throw new NotFoundException("Beschaffungsakte #{$procurementId} wurde nicht gefunden.");
        }

        $nowUtc       = $this->clock->now()->setTimezone($this->utc);
        $cleanBody    = trim($bodyText) !== '' ? trim($bodyText) : 'E-Mail-Nachricht ohne Textkörper.';
        $fullBody     = $adminComment ? "[Hinweis bei Quarantäne-Freigabe: {$adminComment}]\n\n{$cleanBody}" : $cleanBody;
        $storedPaths  = [];
        $importedCnt  = 0;

        $this->pdo->beginTransaction();
        try {
            $emailId = $this->emailRepository->insert(
                procurementId:    $procurement->id,
                gateInstanceId:   null,
                direction:        EmailDirection::INBOUND,
                recipientType:    EmailRecipientType::THIRD_PARTY,
                actionType:       'inbound',
                fromEmail:        trim($fromEmail),
                fromName:         $fromName,
                toEmail:          trim($toEmail),
                toName:           null,
                ccEmails:         $ccEmails,
                subject:          trim($subject) !== '' ? trim($subject) : "[{$procurement->requestNumber}] Freigegebene E-Mail",
                bodyText:         $fullBody,
                messageId:        $messageId,
                inReplyTo:        $inReplyTo,
                referencesHeader: $referencesHeader,
                replyToEmailId:   null,
                sentByUserId:     null,
                mailAccountId:    $mailAccountId,
                now:              $nowUtc,
            );

            if ($markInternal) {
                $this->emailRepository->markEmailInternal($emailId, true);
            }

            foreach ($attachments as $att) {
                $importResult = $this->persistInboundAttachment(
                    procurement:        $procurement,
                    emailId:            $emailId,
                    gateInstanceId:     null,
                    uploadedByUserId:   $releasedByUserId,
                    attachment:         $att,
                    nowUtc:             $nowUtc,
                    skipTextExtraction: $markInternal,
                    isInternal:         $markInternal,
                );
                if ($importResult['imported']) {
                    $importedCnt++;
                    if ($importResult['storedPath'] !== null) {
                        $storedPaths[] = $importResult['storedPath'];
                    }
                }
            }

            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    actorUserId: $releasedByUserId,
                    entityType:  'app_procurement_request',
                    entityId:    $procurement->id,
                    action:      'procurement.quarantined_email_released',
                    oldValues:   null,
                    newValues:   [
                        'procurement_email_id' => $emailId,
                        'from_email'           => trim($fromEmail),
                        'attachments_imported' => $importedCnt,
                        'is_internal'          => $markInternal,
                    ],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ),
                $nowUtc
            );

            $this->pdo->commit();
            return [
                'procurementId'       => $procurement->id,
                'emailId'             => $emailId,
                'attachmentsImported' => $importedCnt,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            foreach ($storedPaths as $path) {
                @unlink($path);
            }
            throw $e;
        }
    }

    /**
     * Sucht einen Beschaffungsvorgang anhand von `APP#YYYY-MM-DD-NNNN` im Betreff
     * sowie `In-Reply-To` / `References` gegen `app_procurement_emails.message_id`.
     *
     * @return array{procurementId: int, parentEmail: ?AppProcurementEmail, matchedViaHeader: bool, matchedVia: string}|null
     */
    public function matchProcurementAndThread(
        string $subject,
        ?string $inReplyTo = null,
        ?string $referencesHeader = null
    ): ?array {
        $parentByHeader = null;
        $headerVia      = 'in_reply_to';

        if ($inReplyTo !== null && trim($inReplyTo) !== '') {
            $parentByHeader = $this->emailRepository->findByMessageId(trim($inReplyTo));
        }

        if ($parentByHeader === null && $referencesHeader !== null && trim($referencesHeader) !== '') {
            $tokens = preg_split('/\s+/', trim($referencesHeader)) ?: [];
            foreach (array_reverse($tokens) as $ref) {
                $found = $this->emailRepository->findByMessageId($ref);
                if ($found !== null) {
                    $parentByHeader = $found;
                    $headerVia      = 'references';
                    break;
                }
            }
        }

        if (preg_match('/\b(APP#\d{4}-\d{2}-\d{2}-\d+)\b/i', $subject, $m) === 1) {
            $proc = $this->procurementRepository->findByRequestNumber(strtoupper($m[1]));
            if ($proc !== null) {
                $sameParent = ($parentByHeader !== null && $parentByHeader->procurementId === $proc->id)
                    ? $parentByHeader
                    : null;
                return [
                    'procurementId'    => $proc->id,
                    'parentEmail'      => $sameParent,
                    'matchedViaHeader' => $sameParent !== null,
                    'matchedVia'       => $sameParent !== null ? $headerVia : 'subject_tag',
                ];
            }
        }

        if ($parentByHeader !== null) {
            return [
                'procurementId'    => $parentByHeader->procurementId,
                'parentEmail'      => $parentByHeader,
                'matchedViaHeader' => true,
                'matchedVia'       => $headerVia,
            ];
        }

        return null;
    }

    /**
     * @return array{0: string, 1: bool} [participantRole, knownInSystem]
     */
    private function classifyParticipant(AppProcurementRequest $procurement, string $fromLower): array
    {
        if ($fromLower === '') {
            return ['third_party', false];
        }

        $knownInSystem = false;
        $requester     = $this->userRepository?->findById($procurement->requesterUserId);
        if ($requester !== null && strtolower(trim($requester->email)) === $fromLower) {
            return ['requester', true];
        }

        if ($this->userRepository !== null) {
            $senderUser = $this->userRepository->findByIdentifier($fromLower);
            if ($senderUser !== null && $senderUser->isActive && !$senderUser->isAnonymized) {
                $knownInSystem = true;
                if ($senderUser->isSystemAdmin()) {
                    return ['staff', true];
                }
                if (
                    $procurement->serviceCenterId !== null
                    && $procurement->serviceCenterId > 0
                    && $this->serviceCenterRepository !== null
                    && $this->serviceCenterRepository->isUserAssignedToCenter($procurement->serviceCenterId, $senderUser->id)
                ) {
                    return ['staff', true];
                }
            }
        }

        if ($procurement->vendorContactEmail !== null && strtolower(trim($procurement->vendorContactEmail)) === $fromLower) {
            return ['known_contact', $knownInSystem];
        }

        foreach ($this->emailRepository->findByProcurementId($procurement->id) as $prevEmail) {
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
     * @return ?bool null bei DB-/Vertraulichkeitsfehler (Fail-Closed Quarantäne)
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
            if (filter_var($part, FILTER_VALIDATE_EMAIL) === false) {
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

    /**
     * @return array{imported: bool, filename: string, reason: ?string, storedPath: ?string}
     */
    private function persistInboundAttachment(
        AppProcurementRequest $procurement,
        int $emailId,
        ?int $gateInstanceId,
        int $uploadedByUserId,
        InboundEmailAttachmentDto $attachment,
        \DateTimeImmutable $nowUtc,
        bool $skipTextExtraction = false,
        bool $isInternal = false
    ): array {
        $origName = basename(str_replace(['\\', "\0"], ['/', ''], trim($attachment->fileName)));
        if ($origName === '' || $origName === '.' || $origName === '..') {
            $origName = 'anhang.bin';
        }

        $bytes = $attachment->contentBytes;
        $size  = strlen($bytes);
        $maxMb = 25;
        if ($this->mailSettingsRepository !== null) {
            try {
                $settings = $this->mailSettingsRepository->loadGlobalMailSettings();
                if ($settings->maxAttachmentSizeMb > 0) {
                    $maxMb = min(25, $settings->maxAttachmentSizeMb);
                }
            } catch (Throwable) {
                // Fallback auf 25 MB
            }
        }

        if ($size <= 0 || $size > $maxMb * 1024 * 1024) {
            return ['imported' => false, 'filename' => $origName, 'reason' => "Größenlimit ({$maxMb} MB) überschritten oder leer", 'storedPath' => null];
        }

        // Strikte Extension- & Magic-Byte-Allowlist für eingehende E-Mail-Anhänge (LOW-05)
        $rawExt = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowedExtensions = [
            'pdf', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'txt', 'csv', 'json', 'zip',
            'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf', 'md',
        ];
        if ($rawExt === '' || !in_array($rawExt, $allowedExtensions, true)) {
            return ['imported' => false, 'filename' => $origName, 'reason' => "Dateityp .{$rawExt} aus Sicherheitsgründen blockiert", 'storedPath' => null];
        }

        $detectedMime = strtolower(trim($attachment->mimeType !== '' ? $attachment->mimeType : 'application/octet-stream'));
        if (class_exists(\finfo::class)) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $probe = $finfo->buffer($bytes);
            if (is_string($probe) && $probe !== '') {
                $detectedMime = strtolower(trim($probe));
            }
        }

        $allowedMimeToExt = [
            'application/pdf'                                                           => 'pdf',
            'image/png'                                                                 => 'png',
            'image/jpeg'                                                                => 'jpg',
            'image/webp'                                                                => 'webp',
            'image/gif'                                                                 => 'gif',
            'text/plain'                                                                => 'txt',
            'text/csv'                                                                  => 'csv',
            'text/markdown'                                                             => 'md',
            'application/json'                                                          => 'json',
            'application/zip'                                                           => 'zip',
            'application/msword'                                                        => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document'   => 'docx',
            'application/vnd.ms-excel'                                                  => 'xls',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'         => 'xlsx',
            'application/vnd.ms-powerpoint'                                             => 'ppt',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
            'application/vnd.oasis.opendocument.text'                                   => 'odt',
            'application/vnd.oasis.opendocument.spreadsheet'                            => 'ods',
            'application/vnd.oasis.opendocument.presentation'                           => 'odp',
            'application/rtf'                                                           => 'rtf',
            'text/rtf'                                                                  => 'rtf',
        ];
        if (!isset($allowedMimeToExt[$detectedMime])) {
            return ['imported' => false, 'filename' => $origName, 'reason' => "MIME-Typ {$detectedMime} aus Sicherheitsgründen blockiert", 'storedPath' => null];
        }

        $safeExt = $allowedMimeToExt[$detectedMime];
        if ($safeExt === 'zip' && in_array($rawExt, ['docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp'], true)) {
            $safeExt = $rawExt;
        } elseif ($safeExt === 'txt' && in_array($rawExt, ['csv', 'json', 'md'], true)) {
            $safeExt = $rawExt;
        }

        if (!is_dir($this->storageBaseDir)) {
            @mkdir($this->storageBaseDir, 0750, true);
        }

        $storedFilename = sprintf('proc_%d_mail_%s.%s', $procurement->id, bin2hex(random_bytes(8)), $safeExt);
        $targetPath     = rtrim($this->storageBaseDir, '/') . '/' . $storedFilename;

        if (@file_put_contents($targetPath, $bytes) === false) {
            return ['imported' => false, 'filename' => $origName, 'reason' => 'Dateisystem-Schreibfehler', 'storedPath' => null];
        }
        @chmod($targetPath, 0640);

        $sha256    = (string) hash_file('sha256', $targetPath);
        $extracted = $skipTextExtraction
            ? ['text' => '', 'status' => 'skipped_untrusted']
            : $this->extractorService->extractFromFile($targetPath, $detectedMime, $origName);

        $attachmentId = $this->procurementRepository->insertAttachment(
            procurementId:      $procurement->id,
            gateInstanceId:     $gateInstanceId,
            uploadedByUserId:   $uploadedByUserId,
            category:           ProcurementDocumentCategory::GENERAL,
            originalFilename:   $origName,
            storagePath:        $targetPath,
            mimeType:           $detectedMime,
            fileSizeBytes:      $size,
            sha256Hash:         $sha256,
            extractedText:      $extracted['text'] !== '' ? $extracted['text'] : null,
            extractionStatus:   $extracted['status'],
            createdAt:          $nowUtc->format('Y-m-d H:i:s.v'),
            testCaseId:         null,
            procurementEmailId: $emailId,
        );

        if ($isInternal && $attachmentId > 0) {
            $this->procurementRepository->markAttachmentInternal($attachmentId, true);
        }

        return ['imported' => true, 'filename' => $origName, 'reason' => null, 'storedPath' => $targetPath];
    }
}
