<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Crypto;
use App\Core\Env;
use App\Core\EventDispatcher;
use App\DTOs\AddTicketCommentDto;
use App\DTOs\CreateIncidentDto;
use App\DTOs\InboundEmailAttachmentDto;
use App\DTOs\InboundEmailDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\EmailDirection;
use App\Enums\EmailRecipientType;
use App\Enums\Impact;
use App\Enums\MailPostProcessAction;
use App\Enums\MailProviderType;
use App\Enums\MailSyncStatus;
use App\Enums\TicketStatus;
use App\Enums\Urgency;
use App\Enums\UserRole;
use App\Events\TicketEmailReceivedEvent;
use App\Models\MailAccount;
use App\Models\Ticket;
use App\Models\TicketEmail;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\MailAccountRepository;
use App\Repositories\SlaRepository;
use App\Repositories\TicketCoRequesterRepository;
use App\Repositories\TicketEmailRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\Contracts\MsGraphClientInterface;
use DateTimeZone;
use Throwable;

/**
 * Intelligentes E-Mail-Gateway mit mehrstufiger Loop-Protection, Multi-Account & Thread-Matching (F-005).
 *
 * Funktionen:
 * 1. Idempotente Duplikatprüfung anhand der RFC-5322 `Message-ID`.
 * 2. Mehrstufiger Loop-Schutz (RFC 3834 `Auto-Submitted`, `Precedence`, `X-Auto-Response-Suppress`,
 *    Mailer-Daemon/No-Reply-Filter sowie Schutz aller konfigurierten mail_accounts).
 * 3. Intelligentes Thread-Matching über Ticket-Tags im Betreff (`[INC-2026-00001]`, `[SRQ-2026-00002]`)
 *    oder `In-Reply-To` / `References` Header.
 * 4. Automatische Zuordnung zu Ziel-Service-Center und Standard-Kategorie.
 * 5. Speicherung von E-Mail-Dateianhängen außerhalb von public/ via AttachmentService.
 * 6. Unterstützung für Microsoft Graph (OAuth 2.0) und klassisches IMAP/SMTP.
 */
final readonly class ImapIngestService
{
    private const RATE_LIMIT_WINDOW_MINUTES = 15;
    private const RATE_LIMIT_MAX_EMAILS     = 5;

    public function __construct(
        private TicketService $ticketService,
        private TicketRepository $ticketRepository,
        private SlaRepository $slaRepository,
        private UserRepository $userRepository,
        private ClockInterface $clock,
        private ?MailAccountRepository $mailAccountRepository = null,
        private ?MailAccountService $mailAccountService = null,
        private ?MsGraphClientInterface $msGraphClient = null,
        private ?AttachmentService $attachmentService = null,
        private ?\App\Repositories\MailSettingsRepository $mailSettingsRepository = null,
        private ?TicketEmailRepository $ticketEmailRepository = null,
        private ?EventDispatcher $eventDispatcher = null,
        private ?AuditLogRepository $auditLogRepository = null,
        private ?ModuleManagementService $moduleService = null,
        private ?ChangeEmailService $changeEmailService = null,
        private ?\App\Repositories\ServiceCenterRepository $serviceCenterRepository = null,
        private ?ProcurementEmailService $procurementEmailService = null,
        private ?TicketCoRequesterRepository $coRequesterRepository = null,
    ) {}

    // =========================================================================
    // 1. LOOP-PROTECTION & BETREFF-EXTRAKTION
    // =========================================================================

    /**
     * Prüft E-Mail-Header und Absender auf Auto-Responder / Out-of-Office / Mailinglisten,
     * um Endlosschleifen zwischen Ticketsystemen zuverlässig zu verhindern.
     *
     * @param array<string, string> $headers
     * @return array{suppressed: bool, reason: ?string}
     */
    public function evaluateLoopProtectionHeaders(
        string $senderEmail,
        string $subject,
        array $headers,
    ): array {
        $normalizedHeaders = [];
        foreach ($headers as $k => $v) {
            $normalizedHeaders[strtolower(trim((string) $k))] = strtolower(trim((string) $v));
        }

        $cleanSender         = strtolower(trim($senderEmail));
        $ownFrom             = strtolower((string) Env::get('SMTP_FROM_ADDRESS', 'servicedesk@serviceanker.local'));
        $configuredAddresses = (isset($this->mailAccountRepository) && $this->mailAccountRepository !== null)
            ? $this->mailAccountRepository->getAllConfiguredEmailAddresses()
            : [];

        // 1. Eigene Systemadresse oder typische System-/Daemon-Absender blockieren
        if (
            $cleanSender === $ownFrom
            || in_array($cleanSender, $configuredAddresses, true)
            || str_starts_with($cleanSender, 'mailer-daemon@')
            || str_starts_with($cleanSender, 'postmaster@')
            || str_starts_with($cleanSender, 'noreply@')
            || str_starts_with($cleanSender, 'no-reply@')
        ) {
            return [
                'suppressed' => true,
                'reason'     => "System- oder No-Reply-Absenderadresse ({$cleanSender})",
            ];
        }

        // 2. RFC 3834 Auto-Submitted Header prüfen (alles außer 'no' wird verworfen)
        $autoSubmitted = $normalizedHeaders['auto-submitted'] ?? 'no';
        if ($autoSubmitted !== '' && $autoSubmitted !== 'no') {
            return [
                'suppressed' => true,
                'reason'     => "Header Auto-Submitted: {$autoSubmitted}",
            ];
        }

        // 3. Precedence Header prüfen (bulk, junk, list, auto_reply)
        $precedence = $normalizedHeaders['precedence'] ?? '';
        if (in_array($precedence, ['bulk', 'junk', 'list', 'auto_reply'], true)) {
            return [
                'suppressed' => true,
                'reason'     => "Header Precedence: {$precedence}",
            ];
        }

        // 4. Microsoft Exchange / O365 X-Auto-Response-Suppress & X-Autoreply & X-Loop Header
        $suppressHeader = $normalizedHeaders['x-auto-response-suppress'] ?? '';
        if ($suppressHeader !== '' && $suppressHeader !== 'none') {
            return [
                'suppressed' => true,
                'reason'     => "Header X-Auto-Response-Suppress: {$suppressHeader}",
            ];
        }

        if (isset($normalizedHeaders['x-autoreply']) || isset($normalizedHeaders['x-loop'])) {
            return [
                'suppressed' => true,
                'reason'     => 'Header X-Autoreply / X-Loop gesetzt',
            ];
        }

        // 5. Out-of-Office Betreff-Erkennung bei leerem Return-Path
        $returnPath = $normalizedHeaders['return-path'] ?? '';
        if ($returnPath === '<>' || $returnPath === '') {
            $lowerSubject = function_exists('mb_strtolower') ? mb_strtolower($subject) : strtolower($subject);
            foreach (['out of office', 'abwesenheitsnotiz', 'automatische antwort', 'auto-reply', 'undeliverable'] as $pattern) {
                if (str_contains($lowerSubject, $pattern)) {
                    return [
                        'suppressed' => true,
                        'reason'     => "Null-Return-Path mit Auto-Responder-Betreff ({$pattern})",
                    ];
                }
            }
        }

        return ['suppressed' => false, 'reason' => null];
    }

    /**
     * Extrahiert eine Ticket-Referenznummer (z. B. SRQ#2026-10-27-0001, INC#2026-10-27-0001 oder Altreferenzen) aus dem Betreff.
     */
    public function extractTicketNumberFromSubject(string $subject): ?string
    {
        if (preg_match('/\b((?:INC|SRQ|CHG|PRB|IRM)#\d{4}-\d{2}-\d{2}-\d+|(?:INC|SRQ|CHG|PRB|REQ)-\d{4}-\d+)\b/i', $subject, $matches) === 1) {
            return strtoupper($matches[1]);
        }

        return null;
    }

    // =========================================================================
    // 2. IDEMPOTENTE E-MAIL-VERARBEITUNG (INGEST-PIPELINE)
    // =========================================================================

    /**
     * Verarbeitet eine einzelne eingehende E-Mail (aus MS Graph oder IMAP) idempotent.
     *
     * @return array{action: string, ticketId: ?int, reason: ?string}
     */
    public function processInboundEmail(InboundEmailDto $email): array
    {
        $nowUtc    = ($email->receivedAt ?? $this->clock->now())->setTimezone(new DateTimeZone('UTC'));
        $messageId = trim($email->messageId) !== ''
            ? trim($email->messageId)
            : '<generated-' . hash('sha256', $email->fromEmail . '|' . $email->subject . '|' . $email->bodyText) . '@ingest>';

        // 1. Idempotenz-Prüfung: Wurde diese Message-ID bereits verarbeitet?
        if ($this->slaRepository->hasIngestedMessageId($messageId)) {
            return [
                'action'   => 'ignored_duplicate',
                'ticketId' => null,
                'reason'   => "Message-ID {$messageId} wurde bereits importiert.",
            ];
        }

        $rawHeaders = !empty($email->headers) ? json_encode($email->headers, JSON_UNESCAPED_UNICODE) : null;

        // 2. Mehrstufige Header-Loop-Protection prüfen
        $loopCheck = $this->evaluateLoopProtectionHeaders(
            senderEmail: $email->fromEmail,
            subject:     $email->subject,
            headers:     $email->headers,
        );

        if ($loopCheck['suppressed']) {
            $this->slaRepository->insertIngestLog(
                messageId:         $messageId,
                inReplyTo:         $email->inReplyTo,
                senderEmail:       $email->fromEmail,
                subject:           $email->subject,
                ticketId:          null,
                actionTaken:       'suppressed_loop_header',
                suppressionReason: $loopCheck['reason'],
                processedAtUtc:    $nowUtc,
                mailAccountId:     $email->mailAccountId,
                serviceCenterId:   $email->targetServiceCenterId,
                rawHeaders:        $rawHeaders,
            );

            return [
                'action'   => 'suppressed_loop_header',
                'ticketId' => null,
                'reason'   => $loopCheck['reason'],
            ];
        }

        // 3. Rate-Limiting pro Absenderadresse prüfen (Schutz vor Mail-Loops / Floods)
        $rateLimitWindow = self::RATE_LIMIT_WINDOW_MINUTES;
        $rateLimitMax = self::RATE_LIMIT_MAX_EMAILS;
        if ($this->mailSettingsRepository !== null) {
            $settings = $this->mailSettingsRepository->loadGlobalMailSettings();
            $rateLimitWindow = $settings->rateLimitWindowMinutes;
            $rateLimitMax = $settings->rateLimitMaxEmails;
        }

        $windowStartUtc = $nowUtc->modify('-' . $rateLimitWindow . ' minutes');
        $recentCount    = $this->slaRepository->countRecentIngestsBySender($email->fromEmail, $windowStartUtc);

        if ($recentCount >= $rateLimitMax) {
            $reason = sprintf(
                'Rate-Limit überschritten: >= %d E-Mails von %s innerhalb von %d Minuten',
                $rateLimitMax,
                $email->fromEmail,
                $rateLimitWindow
            );

            $this->slaRepository->insertIngestLog(
                messageId:         $messageId,
                inReplyTo:         $email->inReplyTo,
                senderEmail:       $email->fromEmail,
                subject:           $email->subject,
                ticketId:          null,
                actionTaken:       'suppressed_rate_limit',
                suppressionReason: $reason,
                processedAtUtc:    $nowUtc,
                mailAccountId:     $email->mailAccountId,
                serviceCenterId:   $email->targetServiceCenterId,
                rawHeaders:        $rawHeaders,
            );

            return [
                'action'   => 'suppressed_rate_limit',
                'ticketId' => null,
                'reason'   => $reason,
            ];
        }

        // 4. Absender einem bekannten Benutzer zuordnen (oder Fallback auf Standard-Requester)
        $senderUser = $this->resolveSenderUser($email->fromEmail);

        // 4b. Change-Management-Antworten ([CHG#...] / In-Reply-To) auch bei deaktiviertem Ticketing zuordnen (F-071)
        $moduleService = $this->moduleService ?? new ModuleManagementService();
        if ($moduleService->isEnabled(\App\Enums\SystemModule::CHANGE_MANAGEMENT) && $this->changeEmailService !== null) {
            $matchedChangeId = $this->changeEmailService->ingestInboundReply(
                fromEmail:            $email->fromEmail,
                toEmail:              (string) ($email->headers['to'] ?? 'changes@serviceanker.local'),
                subject:              $email->subject,
                bodyText:             $email->bodyText,
                messageId:            $messageId,
                inReplyTo:            $email->inReplyTo,
                referencesHeader:     $email->references,
                mailAccountId:        $email->mailAccountId,
                fallbackAuthorUserId: $senderUser->id,
            );
            if ($matchedChangeId !== null) {
                $this->slaRepository->insertIngestLog(
                    messageId:         $messageId,
                    inReplyTo:         $email->inReplyTo,
                    senderEmail:       $email->fromEmail,
                    subject:           $email->subject,
                    ticketId:          null,
                    actionTaken:       'commented_change',
                    suppressionReason: "Change #{$matchedChangeId} zugeordnet",
                    processedAtUtc:    $nowUtc,
                    mailAccountId:     $email->mailAccountId,
                    serviceCenterId:   $email->targetServiceCenterId,
                    rawHeaders:        $rawHeaders,
                );
                return [
                    'action'   => 'commented_change',
                    'ticketId' => null,
                    'reason'   => null,
                ];
            }
        }

        // 4c. Anwendungsbeschaffung-Antworten ([APP#...] / In-Reply-To / References) inkl. Anhängen auch bei deaktiviertem Ticketing zuordnen (F-072)
        if ($moduleService->isEnabled(\App\Enums\SystemModule::APP_PROCUREMENT) && $this->procurementEmailService !== null) {
            $matchedProc = $this->procurementEmailService->ingestInboundReply(
                fromEmail:            $email->fromEmail,
                toEmail:              (string) ($email->headers['to'] ?? 'procurement@serviceanker.local'),
                subject:              $email->subject,
                bodyText:             $email->bodyText,
                fromName:             $email->fromName,
                messageId:            $messageId,
                inReplyTo:            $email->inReplyTo,
                referencesHeader:     $email->references,
                ccEmails:             !empty($email->headers['cc']) ? trim((string) $email->headers['cc']) : null,
                mailAccountId:        $email->mailAccountId,
                fallbackAuthorUserId: $senderUser->id,
                attachments:          $email->attachments,
            );
            if ($matchedProc !== null) {
                $attNote = $matchedProc['attachmentsImported'] > 0
                    ? sprintf(' (%d Anhänge importiert)', $matchedProc['attachmentsImported'])
                    : '';
                $this->slaRepository->insertIngestLog(
                    messageId:         $messageId,
                    inReplyTo:         $email->inReplyTo,
                    senderEmail:       $email->fromEmail,
                    subject:           $email->subject,
                    ticketId:          null,
                    actionTaken:       'commented_procurement',
                    suppressionReason: "Beschaffung #{$matchedProc['procurementId']} zugeordnet{$attNote}",
                    processedAtUtc:    $nowUtc,
                    mailAccountId:     $email->mailAccountId,
                    serviceCenterId:   $email->targetServiceCenterId,
                    rawHeaders:        $rawHeaders,
                );
                return [
                    'action'   => 'commented_procurement',
                    'ticketId' => null,
                    'reason'   => null,
                ];
            }
        }

        // Falls Ticketing deaktiviert ist, werden keine neuen Tickets erstellt
        if (!$moduleService->isEnabled(\App\Enums\SystemModule::TICKETING)) {
            $reason = 'Modul Ticketing ist deaktiviert und keine passende Change- oder Beschaffungsnummer gefunden.';
            $this->slaRepository->insertIngestLog(
                messageId:         $messageId,
                inReplyTo:         $email->inReplyTo,
                senderEmail:       $email->fromEmail,
                subject:           $email->subject,
                ticketId:          null,
                actionTaken:       'suppressed_ticketing_disabled',
                suppressionReason: $reason,
                processedAtUtc:    $nowUtc,
                mailAccountId:     $email->mailAccountId,
                serviceCenterId:   $email->targetServiceCenterId,
                rawHeaders:        $rawHeaders,
            );
            return [
                'action'   => 'suppressed_ticketing_disabled',
                'ticketId' => null,
                'reason'   => $reason,
            ];
        }

        // 5. Thread-Matching: Bestehendes Ticket über Betreff-Tag oder In-Reply-To / References suchen
        $matchedTicket = $this->matchExistingTicket($email);

        $cleanBody = trim($email->bodyText);
        if (strlen($cleanBody) < 10) {
            $cleanBody = str_pad($cleanBody !== '' ? $cleanBody : 'E-Mail-Nachricht ohne Textkörper.', 12, '.');
        }

        // 6a. Wenn ein offenes Ticket gefunden wurde -> Öffentlichen Kommentar anhängen (inkl. Auto-Resume aus Pending)
        if ($matchedTicket !== null && $matchedTicket->status !== TicketStatus::CLOSED) {
            $reqUser = $this->userRepository->findById($matchedTicket->requesterId);
            $isPrimaryRequester = ($reqUser !== null && strtolower(trim($email->fromEmail)) === strtolower(trim($reqUser->email)));
            $isCoRequester = !$isPrimaryRequester
                && $this->coRequesterRepository !== null
                && $this->coRequesterRepository->isEmailCoRequesterOnTicket($matchedTicket->id, $email->fromEmail);
            $isRequester = $isPrimaryRequester || $isCoRequester;

            $recipientType = $isRequester ? EmailRecipientType::REQUESTER : EmailRecipientType::THIRD_PARTY;
            $senderLabel   = $isPrimaryRequester ? 'Melder' : ($isCoRequester ? 'Mitmelder' : 'externem Dritten');
            $commentBody   = sprintf("[E-Mail-Antwort von %s: %s]\n\n%s", $senderLabel, $email->fromEmail, $cleanBody);

            $cleanFromName = $email->fromName !== null && trim($email->fromName) !== ''
                ? trim(trim($email->fromName), '"\'')
                : null;
            if ($cleanFromName === '') {
                $cleanFromName = null;
            }

            $emailId = null;
            $persistedEmail = null;
            if ($this->ticketEmailRepository !== null) {
                $emailModel = new TicketEmail(
                    id:                 0,
                    ticketId:           $matchedTicket->id,
                    commentId:          null,
                    direction:          EmailDirection::INBOUND,
                    recipientType:      $recipientType,
                    senderEmail:        $email->fromEmail,
                    senderName:         $cleanFromName,
                    recipientEmail:     $matchedTicket->serviceCenterName ?? 'support@serviceanker.local',
                    recipientName:      null,
                    ccEmails:           !empty($email->headers['cc']) ? trim((string) $email->headers['cc']) : null,
                    subject:            $email->subject,
                    bodyText:           $cleanBody,
                    bodyHtml:           null,
                    messageId:          $messageId,
                    inReplyTo:          $email->inReplyTo,
                    referencesHeader:   $email->references,
                    mailAccountId:      $email->mailAccountId,
                    serviceCenterId:    $matchedTicket->serviceCenterId ?? 1,
                    createdByUserId:    null,
                    createdAt:          $nowUtc,
                );
                $emailId = $this->ticketEmailRepository->insert($emailModel);
            }

            $comment = $this->ticketService->addComment(new AddTicketCommentDto(
                ticketId:   $matchedTicket->id,
                authorId:   $senderUser->id,
                authorRole: UserRole::REQUESTER,
                body:       $commentBody,
                isInternal: false,
                attachment: null,
                ipAddress:  '127.0.0.1',
                userAgent:  'CLI/ImapIngestService',
                isEmail:    true,
                emailId:    $emailId,
            ));

            if ($emailId !== null && $this->ticketEmailRepository !== null) {
                $this->ticketEmailRepository->updateCommentId($emailId, $comment->id);
                $persistedEmail = $this->ticketEmailRepository->findById($emailId);
            }

            if (!empty($email->attachments) && isset($this->attachmentService) && $this->attachmentService !== null) {
                foreach ($email->attachments as $att) {
                    $this->attachmentService->storeRawAttachment(
                        ticketId:         $matchedTicket->id,
                        commentId:        $comment->id,
                        uploadedByUserId: $senderUser->id,
                        originalFilename: $att->fileName,
                        contentBytes:     $att->contentBytes,
                        isInternal:       false,
                    );
                }
            }

            if ($this->auditLogRepository !== null) {
                $this->auditLogRepository->insert(new RecordAuditLogDto(
                    actorUserId: null,
                    entityType:  'ticket',
                    entityId:    $matchedTicket->id,
                    action:      'ticket_email_received',
                    oldValues:   ['status' => $matchedTicket->status->value],
                    newValues:   [
                        'email_id'          => $emailId,
                        'direction'         => EmailDirection::INBOUND->value,
                        'recipient_type'    => $recipientType->value,
                        'sender_email'      => $email->fromEmail,
                        'sender_name'       => $email->fromName,
                        'subject'           => $email->subject,
                        'message_id'        => $messageId,
                        'in_reply_to'       => $email->inReplyTo,
                        'service_center_id' => $matchedTicket->serviceCenterId,
                    ],
                    ipAddress:   '127.0.0.1',
                    userAgent:   'CLI/ImapIngestService',
                ), $nowUtc);
            }

            if ($this->eventDispatcher !== null && $persistedEmail !== null) {
                $this->eventDispatcher->dispatch(new TicketEmailReceivedEvent(
                    ticket:     $matchedTicket,
                    email:      $persistedEmail,
                    comment:    $comment,
                    occurredAt: $nowUtc,
                ));
            }

            $this->slaRepository->insertIngestLog(
                messageId:         $messageId,
                inReplyTo:         $email->inReplyTo,
                senderEmail:       $email->fromEmail,
                subject:           $email->subject,
                ticketId:          $matchedTicket->id,
                actionTaken:       'comment_added',
                suppressionReason: null,
                processedAtUtc:    $nowUtc,
                mailAccountId:     $email->mailAccountId,
                serviceCenterId:   $email->targetServiceCenterId,
                rawHeaders:        $rawHeaders,
            );

            return [
                'action'   => 'comment_added',
                'ticketId' => $matchedTicket->id,
                'reason'   => null,
            ];
        }

        // 6b. Kein offenes Ticket gefunden -> Neues Incident-Ticket eröffnen
        $cleanSubject = trim($email->subject);
        if (strlen($cleanSubject) < 5) {
            $cleanSubject = 'E-Mail-Störungsmeldung: ' . ($cleanSubject !== '' ? $cleanSubject : 'Ohne Betreff');
        }

        $category = !empty($email->defaultCategory) ? $email->defaultCategory : 'E-Mail & Kommunikation';
        $targetServiceCenterId = $email->targetServiceCenterId;

        $ticket = $this->ticketService->createIncident(new CreateIncidentDto(
            title:           function_exists('mb_substr') ? mb_substr($cleanSubject, 0, 250) : substr($cleanSubject, 0, 250),
            description:     "[E-Mail-Import von {$email->fromName} <{$email->fromEmail}>]\n\n" . $cleanBody,
            category:        $category,
            impact:          Impact::MEDIUM,
            urgency:         Urgency::MEDIUM,
            requesterId:     $senderUser->id,
            attachment:      null,
            ipAddress:       '127.0.0.1',
            userAgent:       'CLI/ImapIngestService',
            serviceCenterId: $targetServiceCenterId,
        ));

        if (!empty($email->attachments) && isset($this->attachmentService) && $this->attachmentService !== null) {
            foreach ($email->attachments as $att) {
                $this->attachmentService->storeRawAttachment(
                    ticketId:         $ticket->id,
                    commentId:        null,
                    uploadedByUserId: $senderUser->id,
                    originalFilename: $att->fileName,
                    contentBytes:     $att->contentBytes,
                    isInternal:       false,
                );
            }
        }

        $this->ticketRepository->updateExternalMessageId($ticket->id, $messageId);

        if ($this->ticketEmailRepository !== null) {
            $cleanFromName = $email->fromName !== null && trim($email->fromName) !== ''
                ? trim(trim($email->fromName), '"\'')
                : null;
            if ($cleanFromName === '') {
                $cleanFromName = null;
            }

            $emailModel = new TicketEmail(
                id:                 0,
                ticketId:           $ticket->id,
                commentId:          null,
                direction:          EmailDirection::INBOUND,
                recipientType:      EmailRecipientType::REQUESTER,
                senderEmail:        $email->fromEmail,
                senderName:         $cleanFromName,
                recipientEmail:     $ticket->serviceCenterName ?? 'support@serviceanker.local',
                recipientName:      null,
                ccEmails:           !empty($email->headers['cc']) ? (string) $email->headers['cc'] : null,
                subject:            $email->subject,
                bodyText:           $cleanBody,
                bodyHtml:           null,
                messageId:          $messageId,
                inReplyTo:          $email->inReplyTo,
                referencesHeader:   $email->references,
                mailAccountId:      $email->mailAccountId,
                serviceCenterId:    $targetServiceCenterId ?? 1,
                createdByUserId:    null,
                createdAt:          $nowUtc,
            );
            $this->ticketEmailRepository->insert($emailModel);
        }

        $this->slaRepository->insertIngestLog(
            messageId:         $messageId,
            inReplyTo:         $email->inReplyTo,
            senderEmail:       $email->fromEmail,
            subject:           $email->subject,
            ticketId:          $ticket->id,
            actionTaken:       'ticket_created',
            suppressionReason: null,
            processedAtUtc:    $nowUtc,
            mailAccountId:     $email->mailAccountId,
            serviceCenterId:   $email->targetServiceCenterId,
            rawHeaders:        $rawHeaders,
        );

        return [
            'action'   => 'ticket_created',
            'ticketId' => $ticket->id,
            'reason'   => null,
        ];
    }

    // =========================================================================
    // 3. POSTFACH-POLLING (MS GRAPH & IMAP)
    // =========================================================================

    /**
     * Pollt alle aktiven E-Mail-Postfächer (MS Graph und IMAP) sowie optional den .env-Fallback.
     *
     * @return array{polled: int, created: int, commented: int, suppressed: int}
     */
    public function pollAllActiveMailboxes(): array
    {
        $totals = ['polled' => 0, 'created' => 0, 'commented' => 0, 'suppressed' => 0];

        $moduleService = $this->moduleService ?? new ModuleManagementService();
        if (
            !$moduleService->isEnabled(\App\Enums\SystemModule::TICKETING)
            && !$moduleService->isEnabled(\App\Enums\SystemModule::CHANGE_MANAGEMENT)
            && !$moduleService->isEnabled(\App\Enums\SystemModule::APP_PROCUREMENT)
        ) {
            return $totals;
        }

        $accounts = $this->mailAccountRepository?->findAllActiveForIngest() ?? [];
        foreach ($accounts as $account) {
            $res = $this->pollAccount($account);
            $totals['polled']     += $res['polled'];
            $totals['created']    += $res['created'];
            $totals['commented']  += $res['commented'];
            $totals['suppressed'] += $res['suppressed'];
        }

        // Falls keine accounts konfiguriert sind, Legacy-.env-IMAP prüfen
        $envHost = trim((string) Env::get('IMAP_HOST', ''));
        if ($envHost !== '' && empty($accounts)) {
            $res = $this->pollMailbox();
            $totals['polled']     += $res['polled'];
            $totals['created']    += $res['created'];
            $totals['commented']  += $res['commented'];
            $totals['suppressed'] += $res['suppressed'];
        }

        return $totals;
    }

    /**
     * Pollt ein bestimmtes MailAccount (MS Graph oder IMAP).
     *
     * @return array{polled: int, created: int, commented: int, suppressed: int}
     */
    public function pollAccount(MailAccount $account): array
    {
        \App\Core\DemoMode::assertOutboundAllowed('E-Mail-Abruf (IMAP/MS Graph)');

        // F-065 / F-071 / F-072: Abruf nur sperren, wenn keines der empfangsfähigen Module aktiv ist.
        $moduleService = $this->moduleService ?? new ModuleManagementService();
        if (
            !$moduleService->isEnabled(\App\Enums\SystemModule::TICKETING)
            && !$moduleService->isEnabled(\App\Enums\SystemModule::CHANGE_MANAGEMENT)
            && !$moduleService->isEnabled(\App\Enums\SystemModule::APP_PROCUREMENT)
        ) {
            throw new \App\Exceptions\ValidationException(
                'Der E-Mail-Abruf ist pausiert, solange weder „Ticketing“, „Change Management“ noch „Anwendungsbeschaffung“ aktiv ist.'
            );
        }

        if ($account->providerType === MailProviderType::MS_GRAPH) {
            return $this->pollMsGraphAccount($account);
        }

        return $this->pollImapAccount($account);
    }

    private function pollMsGraphAccount(MailAccount $account): array
    {
        $stats = ['polled' => 0, 'created' => 0, 'commented' => 0, 'suppressed' => 0];

        if ($this->mailAccountService === null || $this->msGraphClient === null) {
            return $stats;
        }

        try {
            $accessToken = $this->mailAccountService->getValidAccessToken($account);
            $upn         = $account->getEffectiveMailboxUpn();
            $folder      = $account->graphFolder;

            $messages = $this->msGraphClient->fetchUnreadMessages($accessToken, $upn, $folder, 25);

            foreach ($messages as $msg) {
                $stats['polled']++;

                // Nachricht mit Account-Informationen anreichern
                $enrichedMsg = new InboundEmailDto(
                    messageId:             $msg->messageId,
                    inReplyTo:             $msg->inReplyTo,
                    references:            $msg->references,
                    fromEmail:             $msg->fromEmail,
                    fromName:              $msg->fromName,
                    subject:               $msg->subject,
                    bodyText:              $msg->bodyText,
                    headers:               $msg->headers,
                    receivedAt:            $msg->receivedAt,
                    mailAccountId:         $account->id,
                    targetServiceCenterId: $account->targetServiceCenterId,
                    defaultCategory:       $account->defaultCategory,
                    attachments:           $account->importAttachments ? $msg->attachments : [],
                );

                $result = $this->processInboundEmail($enrichedMsg);

                if ($result['action'] === 'ticket_created') {
                    $stats['created']++;
                } elseif (in_array($result['action'], ['comment_added', 'commented_change', 'commented_procurement'], true)) {
                    $stats['commented']++;
                } else {
                    $stats['suppressed']++;
                }

                // Post-Processing-Aktion (mark_read, move_to_archive, delete)
                $graphMsgId = $msg->headers['x-graph-message-id'] ?? null;
                if ($graphMsgId !== null && $graphMsgId !== '') {
                    try {
                        if ($account->graphPostAction === MailPostProcessAction::MARK_READ) {
                            $this->msGraphClient->markAsRead($accessToken, $upn, $graphMsgId);
                        } elseif ($account->graphPostAction === MailPostProcessAction::MOVE_TO_ARCHIVE) {
                            $archiveFolder = $account->graphArchiveFolder ?? 'Archive';
                            $this->msGraphClient->moveToFolder($accessToken, $upn, $graphMsgId, $archiveFolder);
                        } elseif ($account->graphPostAction === MailPostProcessAction::DELETE) {
                            $this->msGraphClient->deleteMessage($accessToken, $upn, $graphMsgId);
                        }
                    } catch (Throwable) {
                        // Fehlgeschlagenes Post-Processing soll den Ingest nicht abbringen
                    }
                }
            }

            $msgSummary = sprintf(
                '%d Mails abgerufen (%d neue Tickets, %d Antworten, %d gefiltert)',
                $stats['polled'],
                $stats['created'],
                $stats['commented'],
                $stats['suppressed']
            );

            $this->mailAccountRepository?->updatePollStatus(
                id:          $account->id,
                status:      MailSyncStatus::SUCCESS,
                message:     $msgSummary,
                polledAtUtc: $this->clock->now(),
            );
        } catch (Throwable $e) {
            $this->mailAccountRepository?->updatePollStatus(
                id:          $account->id,
                status:      MailSyncStatus::FAILED,
                message:     $e->getMessage(),
                polledAtUtc: $this->clock->now(),
            );
        }

        return $stats;
    }

    private function pollImapAccount(MailAccount $account): array
    {
        $stats = ['polled' => 0, 'created' => 0, 'commented' => 0, 'suppressed' => 0];

        if (empty($account->imapHost) || empty($account->imapUsername) || !function_exists('imap_open')) {
            return $stats;
        }

        $secrets = $this->mailAccountRepository?->findRawSecretsById($account->id);
        $password = '';
        if (!empty($secrets['imap_password_encrypted'])) {
            $decrypted = Crypto::decrypt($secrets['imap_password_encrypted']);
            if ($decrypted === null) {
                $this->mailAccountRepository?->updatePollStatus(
                    id:          $account->id,
                    status:      MailSyncStatus::FAILED,
                    message:     'IMAP-Passwort konnte nicht entschlüsselt werden (APP_KEY prüfen).',
                    polledAtUtc: $this->clock->now(),
                );
                return $stats;
            }
            $password = $decrypted;
        }

        try {
            $safeHost = \App\Core\UrlSafetyValidator::assertSafeHost(
                (string) $account->imapHost,
                allowPrivate: true,
                contextLabel: 'IMAP-Host',
                resolveDns: true,
                requireDnsResolution: false
            );
        } catch (Throwable $e) {
            $this->mailAccountRepository?->updatePollStatus(
                id:          $account->id,
                status:      MailSyncStatus::FAILED,
                message:     $e->getMessage(),
                polledAtUtc: $this->clock->now(),
            );
            return $stats;
        }

        $flags = match (strtolower((string) ($account->imapEncryption ?? 'ssl'))) {
            'ssl'      => '/imap/ssl/validate-cert',
            'starttls' => '/imap/tls/validate-cert',
            default    => '/imap/notls',
        };

        $imapPort = (int) ($account->imapPort ?? 993);
        if ($imapPort < 1 || $imapPort > 65535) {
            $imapPort = 993;
        }
        $mailboxStr = sprintf('{%s:%d%s}INBOX', $safeHost, $imapPort, $flags);
        $inbox = @imap_open($mailboxStr, $account->imapUsername, $password);
        if ($inbox === false) {
            $this->mailAccountRepository?->updatePollStatus(
                id:          $account->id,
                status:      MailSyncStatus::FAILED,
                message:     'IMAP-Verbindung fehlgeschlagen: ' . (imap_last_error() ?: 'Unbekannter Fehler'),
                polledAtUtc: $this->clock->now(),
            );
            return $stats;
        }

        try {
            $msgNumbers = imap_search($inbox, 'UNSEEN') ?: [];
            foreach ($msgNumbers as $msgNum) {
                $stats['polled']++;
                $rawHeaders = (string) imap_fetchheader($inbox, (int) $msgNum);
                $overview   = imap_headerinfo($inbox, (int) $msgNum);
                $extracted  = $this->extractImapBodyAndAttachments($inbox, (int) $msgNum, $account->importAttachments);

                $parsedHeaders = $this->parseRawHeaderLines($rawHeaders);
                $fromEmail     = isset($overview->from[0]->mailbox, $overview->from[0]->host)
                    ? $overview->from[0]->mailbox . '@' . $overview->from[0]->host
                    : 'requester@serviceanker.local';
                $fromName      = isset($overview->from[0]->personal)
                    ? (function_exists('imap_utf8') ? imap_utf8((string) $overview->from[0]->personal) : (string) $overview->from[0]->personal)
                    : $fromEmail;
                $subject       = isset($overview->subject)
                    ? (function_exists('imap_utf8') ? imap_utf8((string) $overview->subject) : (string) $overview->subject)
                    : 'E-Mail-Meldung';
                $messageId     = (string) ($overview->message_id ?? ('<imap-' . $msgNum . '-' . time() . '@local>'));
                $inReplyTo     = isset($overview->in_reply_to) ? (string) $overview->in_reply_to : null;
                $references    = isset($overview->references) ? (string) $overview->references : null;

                $result = $this->processInboundEmail(new InboundEmailDto(
                    messageId:             $messageId,
                    inReplyTo:             $inReplyTo,
                    references:            $references,
                    fromEmail:             $fromEmail,
                    fromName:              $fromName,
                    subject:               $subject,
                    bodyText:              $extracted['bodyText'],
                    headers:               $parsedHeaders,
                    mailAccountId:         $account->id,
                    targetServiceCenterId: $account->targetServiceCenterId,
                    defaultCategory:       $account->defaultCategory,
                    attachments:           $extracted['attachments'],
                ));

                if ($result['action'] === 'ticket_created') {
                    $stats['created']++;
                } elseif (in_array($result['action'], ['comment_added', 'commented_change', 'commented_procurement'], true)) {
                    $stats['commented']++;
                } else {
                    $stats['suppressed']++;
                }

                imap_setflag_full($inbox, (string) $msgNum, '\\Seen');
            }

            $this->mailAccountRepository?->updatePollStatus(
                id:          $account->id,
                status:      MailSyncStatus::SUCCESS,
                message:     sprintf('%d Mails verarbeitet', $stats['polled']),
                polledAtUtc: $this->clock->now(),
            );
        } catch (Throwable $e) {
            $this->mailAccountRepository?->updatePollStatus(
                id:          $account->id,
                status:      MailSyncStatus::FAILED,
                message:     $e->getMessage(),
                polledAtUtc: $this->clock->now(),
            );
        } finally {
            imap_close($inbox);
        }

        return $stats;
    }

    /**
     * Ruft ungelesene E-Mails über die PHP-IMAP-Extension ab (falls IMAP_HOST in .env konfiguriert ist).
     *
     * @return array{polled: int, created: int, commented: int, suppressed: int}
     */
    public function pollMailbox(): array
    {
        \App\Core\DemoMode::assertOutboundAllowed('IMAP-Postfachabruf');

        $imapHost = trim((string) Env::get('IMAP_HOST', ''));
        $imapUser = trim((string) Env::get('IMAP_USERNAME', ''));
        $imapPass = (string) Env::get('IMAP_PASSWORD', '');
        $imapPort = (int) Env::get('IMAP_PORT', '143');
        $rawFlags = strtolower(trim((string) Env::get('IMAP_FLAGS', '/imap/notls')));

        if ($imapHost === '' || $imapUser === '' || !function_exists('imap_open')) {
            return ['polled' => 0, 'created' => 0, 'commented' => 0, 'suppressed' => 0];
        }

        $safeHost = \App\Core\UrlSafetyValidator::assertSafeHost($imapHost, allowPrivate: true, contextLabel: 'IMAP-Host', resolveDns: true, requireDnsResolution: false);
        if ($imapPort < 1 || $imapPort > 65535) {
            return ['polled' => 0, 'created' => 0, 'commented' => 0, 'suppressed' => 0];
        }

        // Strikte Allowlist für IMAP-Flags (verhindert Flag-Injection und unsicheres /novalidate-cert)
        $imapFlags = match ($rawFlags) {
            '/imap/ssl', '/imap/ssl/validate-cert' => '/imap/ssl/validate-cert',
            '/imap/tls', '/imap/tls/validate-cert' => '/imap/tls/validate-cert',
            '/imap/notls'                          => '/imap/notls',
            default                                => throw new \App\Exceptions\ValidationException('Ungültige IMAP_FLAGS-Konfiguration.'),
        };

        $mailbox = sprintf('{%s:%d%s}INBOX', $safeHost, $imapPort, $imapFlags);
        $inbox   = @imap_open($mailbox, $imapUser, $imapPass);
        if ($inbox === false) {
            return ['polled' => 0, 'created' => 0, 'commented' => 0, 'suppressed' => 0];
        }

        $polled     = 0;
        $created    = 0;
        $commented  = 0;
        $suppressed = 0;

        try {
            $msgNumbers = imap_search($inbox, 'UNSEEN') ?: [];
            foreach ($msgNumbers as $msgNum) {
                $polled++;
                $rawHeaders = (string) imap_fetchheader($inbox, (int) $msgNum);
                $overview   = imap_headerinfo($inbox, (int) $msgNum);
                $extracted  = $this->extractImapBodyAndAttachments($inbox, (int) $msgNum, true);

                $parsedHeaders = $this->parseRawHeaderLines($rawHeaders);
                $fromEmail     = isset($overview->from[0]->mailbox, $overview->from[0]->host)
                    ? $overview->from[0]->mailbox . '@' . $overview->from[0]->host
                    : 'requester@serviceanker.local';
                $fromName      = isset($overview->from[0]->personal)
                    ? (function_exists('imap_utf8') ? imap_utf8((string) $overview->from[0]->personal) : (string) $overview->from[0]->personal)
                    : $fromEmail;
                $subject       = isset($overview->subject)
                    ? (function_exists('imap_utf8') ? imap_utf8((string) $overview->subject) : (string) $overview->subject)
                    : 'E-Mail-Meldung';
                $messageId     = (string) ($overview->message_id ?? ('<imap-' . $msgNum . '-' . time() . '@local>'));
                $inReplyTo     = isset($overview->in_reply_to) ? (string) $overview->in_reply_to : null;
                $references    = isset($overview->references) ? (string) $overview->references : null;

                $result = $this->processInboundEmail(new InboundEmailDto(
                    messageId:   $messageId,
                    inReplyTo:   $inReplyTo,
                    references:  $references,
                    fromEmail:   $fromEmail,
                    fromName:    $fromName,
                    subject:     $subject,
                    bodyText:    $extracted['bodyText'],
                    headers:     $parsedHeaders,
                    attachments: $extracted['attachments'],
                ));

                if ($result['action'] === 'ticket_created') {
                    $created++;
                } elseif (in_array($result['action'], ['comment_added', 'commented_change', 'commented_procurement'], true)) {
                    $commented++;
                } else {
                    $suppressed++;
                }

                imap_setflag_full($inbox, (string) $msgNum, '\\Seen');
            }
        } finally {
            imap_close($inbox);
        }

        return [
            'polled'     => $polled,
            'created'    => $created,
            'commented'  => $commented,
            'suppressed' => $suppressed,
        ];
    }

    // =========================================================================
    // 4. THREAD-MATCHING & HILFSMETHODEN
    // =========================================================================

    private function matchExistingTicket(InboundEmailDto $email): ?Ticket
    {
        // 1. Primär: ticket_emails.message_id über In-Reply-To oder References
        if ($email->inReplyTo !== null && trim($email->inReplyTo) !== '') {
            $cleanInReplyTo = trim($email->inReplyTo);
            if ($this->ticketEmailRepository !== null) {
                $te = $this->ticketEmailRepository->findByMessageId($cleanInReplyTo);
                if ($te !== null) {
                    $t = $this->ticketRepository->findById($te->ticketId);
                    if ($t !== null && $this->isInboundSenderAuthorizedForTicket($t, $email)) {
                        return $t;
                    }
                }
            }
        }

        if ($email->references !== null && trim($email->references) !== '') {
            if (preg_match_all('/<[^>]+>/', $email->references, $refMatches)) {
                foreach (array_reverse($refMatches[0]) as $refId) {
                    if ($this->ticketEmailRepository !== null) {
                        $te = $this->ticketEmailRepository->findByMessageId($refId);
                        if ($te !== null) {
                            $t = $this->ticketRepository->findById($te->ticketId);
                            if ($t !== null && $this->isInboundSenderAuthorizedForTicket($t, $email)) {
                                return $t;
                            }
                        }
                    }
                }
            }
        }

        // 2. Sekundär: mail_queue.message_id_header / tickets.external_message_id
        if ($email->inReplyTo !== null && trim($email->inReplyTo) !== '') {
            $ticketId = $this->slaRepository->findTicketIdByMessageReference($email->inReplyTo);
            if ($ticketId !== null) {
                $t = $this->ticketRepository->findById($ticketId);
                if ($t !== null && $this->isInboundSenderAuthorizedForTicket($t, $email)) {
                    return $t;
                }
            }
        }

        if ($email->references !== null && trim($email->references) !== '') {
            if (preg_match_all('/<[^>]+>/', $email->references, $refMatches)) {
                foreach (array_reverse($refMatches[0]) as $refId) {
                    $ticketId = $this->slaRepository->findTicketIdByMessageReference($refId);
                    if ($ticketId !== null) {
                        $t = $this->ticketRepository->findById($ticketId);
                        if ($t !== null && $this->isInboundSenderAuthorizedForTicket($t, $email)) {
                            return $t;
                        }
                    }
                }
            }
        }

        // 3. Tertiär: Betreff-Tag [INC-2026-00001] oder [SRQ-...] (nicht für fremde Absender bei vertraulichen Centern)
        $ticketNumber = $this->extractTicketNumberFromSubject($email->subject);
        if ($ticketNumber !== null) {
            $ticket = $this->ticketRepository->findByTicketNumber($ticketNumber);
            if ($ticket !== null && $this->isInboundSenderAuthorizedForTicket($ticket, $email)) {
                return $ticket;
            }
        }

        return null;
    }

    /**
     * Erzwingt für alle Thread-Matching-Pfade (In-Reply-To, References, Betreff-Tag), dass unbeteiligte
     * Absender keine Kommentare in Tickets vertraulicher Service-Center einschleusen können (SA-H11, Fail-Closed).
     */
    private function isInboundSenderAuthorizedForTicket(Ticket $ticket, InboundEmailDto $email): bool
    {
        if ($this->serviceCenterRepository === null || $ticket->serviceCenterId <= 0) {
            return true;
        }

        try {
            $sc = $this->serviceCenterRepository->findById($ticket->serviceCenterId);
            if ($sc === null || !$sc->isConfidential) {
                return true;
            }

            $fromLower = strtolower(trim($email->fromEmail));
            if ($fromLower === '') {
                return false;
            }

            $reqUser = $this->userRepository->findById($ticket->requesterId);
            if ($reqUser !== null && $fromLower === strtolower(trim($reqUser->email))) {
                return true;
            }

            if (
                $this->coRequesterRepository !== null
                && $this->coRequesterRepository->isEmailCoRequesterOnTicket($ticket->id, $email->fromEmail)
            ) {
                return true;
            }

            // Aktive System-Admins oder explizit diesem vertraulichen Service-Center zugeordnete Bearbeiter zulassen
            $senderUser = $this->userRepository->findByIdentifier($fromLower);
            if ($senderUser !== null && $senderUser->isActive && !$senderUser->isAnonymized) {
                if (
                    $senderUser->isSystemAdmin()
                    || $this->serviceCenterRepository->isUserAssignedToCenter($ticket->serviceCenterId, $senderUser->id)
                ) {
                    return true;
                }
            }

            return false;
        } catch (Throwable) {
            // Fail-Closed bei fehlgeschlagener Vertraulichkeits- oder Zugehörigkeitsprüfung
            return false;
        }
    }

    private function resolveSenderUser(string $fromEmail): User
    {
        $user = $this->userRepository->findByIdentifier(strtolower(trim($fromEmail)));
        if ($user !== null && $user->isActive && !$user->isAnonymized) {
            return $user;
        }

        // Fallback ausschließlich auf nicht-privilegierten Requester-Account (niemals auf Admin/Staff!)
        $fallback = $this->userRepository->findByIdentifier('requester');
        if ($fallback !== null && $fallback->isActive && $fallback->role === UserRole::REQUESTER) {
            return $fallback;
        }

        $allUsers = $this->userRepository->findAll();
        foreach ($allUsers as $candidate) {
            if ($candidate->isActive && !$candidate->isAnonymized && $candidate->role === UserRole::REQUESTER) {
                return $candidate;
            }
        }

        throw new \RuntimeException('Kein nicht-privilegierter Requester-Fallback-Benutzer für den E-Mail-Ingest in der Datenbank gefunden.');
    }

    /**
     * @return array<string, string>
     */
    private function parseRawHeaderLines(string $rawHeaders): array
    {
        // RFC 5322 Header-Folding (Fortsetzungszeilen mit führendem Leerzeichen/Tab) zusammenführen
        $unfolded = preg_replace('/\r?\n[ \t]+/', ' ', $rawHeaders) ?? $rawHeaders;
        $headers  = [];
        $lines    = preg_split('/\r\n|\r|\n/', $unfolded) ?: [];
        foreach ($lines as $line) {
            if (str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $headers[strtolower(trim($k))] = trim($v);
            }
        }
        return $headers;
    }

    /**
     * Extrahiert Textkörper (text/plain bevorzugt, Fallback text/html) und MIME-Dateianhänge aus einer IMAP-Nachricht (F-072).
     *
     * @param mixed $inbox IMAP-Connection-Resource/Objekt
     * @return array{bodyText: string, attachments: list<InboundEmailAttachmentDto>}
     */
    private function extractImapBodyAndAttachments(mixed $inbox, int $msgNum, bool $importAttachments): array
    {
        $structure = function_exists('imap_fetchstructure') ? @imap_fetchstructure($inbox, $msgNum) : false;
        if (!is_object($structure)) {
            $rawBody = (string) @imap_fetchbody($inbox, $msgNum, '1');
            return [
                'bodyText'    => quoted_printable_decode($rawBody),
                'attachments' => [],
            ];
        }

        $plainParts  = [];
        $htmlParts   = [];
        $attachments = [];

        if (empty($structure->parts)) {
            $raw = (string) @imap_body($inbox, $msgNum);
            $decoded = $this->decodeImapPayload($raw, (int) ($structure->encoding ?? 0), $this->extractImapCharset($structure));
            $subtype = strtoupper((string) ($structure->subtype ?? 'PLAIN'));
            if ($subtype === 'HTML') {
                $htmlParts[] = $decoded;
            } else {
                $plainParts[] = $decoded;
            }
        } else {
            $this->collectImapMimeParts(
                inbox:             $inbox,
                msgNum:            $msgNum,
                parts:             $structure->parts,
                prefix:            '',
                importAttachments: $importAttachments,
                plainParts:        $plainParts,
                htmlParts:         $htmlParts,
                attachments:       $attachments,
            );
        }

        $bodyText = trim(implode("\n\n", array_filter($plainParts, static fn(string $s): bool => trim($s) !== '')));
        if ($bodyText === '' && $htmlParts !== []) {
            $htmlJoined = implode("\n", $htmlParts);
            $htmlJoined = preg_replace('/<(br|\/p|\/div|\/li)[^>]*>/i', "\n", $htmlJoined) ?? $htmlJoined;
            $bodyText   = trim(html_entity_decode(strip_tags($htmlJoined), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        return [
            'bodyText'    => $bodyText,
            'attachments' => $attachments,
        ];
    }

    /**
     * @param array<int, object> $parts
     * @param list<string> $plainParts
     * @param list<string> $htmlParts
     * @param list<InboundEmailAttachmentDto> $attachments
     */
    private function collectImapMimeParts(
        mixed $inbox,
        int $msgNum,
        array $parts,
        string $prefix,
        bool $importAttachments,
        array &$plainParts,
        array &$htmlParts,
        array &$attachments
    ): void {
        foreach ($parts as $idx => $part) {
            $partNumber = $prefix === '' ? (string) ($idx + 1) : $prefix . '.' . ($idx + 1);

            if (!empty($part->parts) && is_array($part->parts)) {
                $this->collectImapMimeParts(
                    inbox:             $inbox,
                    msgNum:            $msgNum,
                    parts:             $part->parts,
                    prefix:            $partNumber,
                    importAttachments: $importAttachments,
                    plainParts:        $plainParts,
                    htmlParts:         $htmlParts,
                    attachments:       $attachments,
                );
                continue;
            }

            $fileName    = $this->extractImapPartFilename($part);
            $disposition = strtolower((string) ($part->disposition ?? ''));
            $isAttachment = ($disposition === 'attachment') || ($fileName !== null && ($disposition === 'inline' || (int) ($part->type ?? 0) !== 0));

            if ($isAttachment) {
                if (!$importAttachments) {
                    continue;
                }
                $rawBytes = (string) @imap_fetchbody($inbox, $msgNum, $partNumber);
                $bytes    = $this->decodeImapBinary($rawBytes, (int) ($part->encoding ?? 0));
                if ($bytes !== '') {
                    $attachments[] = new InboundEmailAttachmentDto(
                        fileName:     $fileName ?? ('anhang_' . str_replace('.', '_', $partNumber) . '.bin'),
                        mimeType:     $this->resolveImapMimeType($part),
                        contentBytes: $bytes,
                        sizeBytes:    strlen($bytes),
                        isInline:     $disposition === 'inline',
                    );
                }
                continue;
            }

            // Text-Teile (Typ 0 = TYPETEXT)
            if ((int) ($part->type ?? -1) === 0) {
                $rawText = (string) @imap_fetchbody($inbox, $msgNum, $partNumber);
                $decoded = $this->decodeImapPayload($rawText, (int) ($part->encoding ?? 0), $this->extractImapCharset($part));
                $subtype = strtoupper((string) ($part->subtype ?? 'PLAIN'));
                if ($subtype === 'PLAIN') {
                    $plainParts[] = $decoded;
                } elseif ($subtype === 'HTML') {
                    $htmlParts[] = $decoded;
                }
            }
        }
    }

    private function extractImapPartFilename(object $part): ?string
    {
        if (!empty($part->ifdparameters) && !empty($part->dparameters) && is_array($part->dparameters)) {
            foreach ($part->dparameters as $param) {
                if (strtolower((string) ($param->attribute ?? '')) === 'filename' && !empty($param->value)) {
                    return $this->decodeImapMimeHeader((string) $param->value);
                }
            }
        }
        if (!empty($part->ifparameters) && !empty($part->parameters) && is_array($part->parameters)) {
            foreach ($part->parameters as $param) {
                if (strtolower((string) ($param->attribute ?? '')) === 'name' && !empty($param->value)) {
                    return $this->decodeImapMimeHeader((string) $param->value);
                }
            }
        }
        return null;
    }

    private function extractImapCharset(object $part): string
    {
        if (!empty($part->ifparameters) && !empty($part->parameters) && is_array($part->parameters)) {
            foreach ($part->parameters as $param) {
                if (strtolower((string) ($param->attribute ?? '')) === 'charset' && !empty($param->value)) {
                    return strtoupper(trim((string) $param->value));
                }
            }
        }
        return 'UTF-8';
    }

    private function decodeImapBinary(string $raw, int $encoding): string
    {
        return match ($encoding) {
            3 => base64_decode($raw, true) ?: '',
            4 => quoted_printable_decode($raw),
            default => $raw,
        };
    }

    private function decodeImapPayload(string $raw, int $encoding, string $charset): string
    {
        $decoded = $this->decodeImapBinary($raw, $encoding);
        if ($charset !== '' && $charset !== 'UTF-8' && $charset !== 'US-ASCII' && function_exists('mb_convert_encoding')) {
            try {
                $converted = @mb_convert_encoding($decoded, 'UTF-8', $charset);
                if (is_string($converted) && $converted !== '') {
                    return $converted;
                }
            } catch (Throwable) {
                // Original beibehalten
            }
        }
        return $decoded;
    }

    private function decodeImapMimeHeader(string $value): string
    {
        if (function_exists('imap_utf8')) {
            return trim(imap_utf8($value));
        }
        return trim($value);
    }

    private function resolveImapMimeType(object $part): string
    {
        $primary = match ((int) ($part->type ?? 3)) {
            0 => 'text',
            1 => 'multipart',
            2 => 'message',
            3 => 'application',
            4 => 'audio',
            5 => 'image',
            6 => 'video',
            default => 'application',
        };
        $sub = strtolower(trim((string) ($part->subtype ?? 'octet-stream')));
        return $primary . '/' . ($sub !== '' ? $sub : 'octet-stream');
    }
}
