<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Translator;
use App\DTOs\AddTicketCommentDto;
use App\DTOs\CreateIncidentDto;
use App\DTOs\InboundEmailAttachmentDto;
use App\DTOs\MailMonitorStatsDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\Impact;
use App\Enums\MailQuarantineStatus;
use App\Enums\MailQueueStatus;
use App\Enums\SystemModule;
use App\Enums\TicketStatus;
use App\Enums\Urgency;
use App\Exceptions\ValidationException;
use App\Models\MailIngestLog;
use App\Models\MailQueueItem;
use App\Repositories\MailMonitorRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * Domänen-Service für die Überwachung der E-Mail-Warteschlangen, Ingest-Protokolle und Quarantäne-Nachverarbeitung (F-005 / F-035).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Ermöglicht das Zurücksetzen fehlgeschlagener Ausgangs-Mails sowie das manuelle Nachverarbeiten
 *   abgelehnter oder verirrter Eingangs-Mails zu neuen Incidents oder bestehenden Ticket-Kommentaren.
 * - Maskiert sensible Einmal-Tokens (`auth.password_reset`, `ticket.csat_survey`, `/password-reset/...`, `/feedback/...`)
 *   strikt in allen Monitor-Ausgaben und isoliert vertrauliche Service-Center fail-closed.
 * - Alle administrativen Queue-Eingriffe werden im Append-Only `audit_logs` protokolliert (Architekturregel 7).
 */
final readonly class MailMonitorService
{
    public const SENSITIVE_EVENT_NAMES = [
        'auth.password_reset',
        'ticket.csat_survey',
    ];

    public const REDACTED_DISPLAY_FALLBACK = '[Aus Sicherheitsgründen verborgen – enthält zeitlich begrenzte Zugangs- oder Feedback-Tokens.]';

    public function __construct(
        private MailMonitorRepository $monitorRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        private PDO $pdo,
        private TicketService $ticketService,
        private TicketRepository $ticketRepository,
        private UserRepository $userRepository,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
        private ?ModuleManagementService $moduleService = null,
        private ?ServiceCenterScopeService $scopeService = null,
        private ?AttachmentService $attachmentService = null,
        private ?ChangeEmailService $changeEmailService = null,
        private ?ProcurementEmailService $procurementEmailService = null,
        private ?string $quarantineStorageDir = null,
    ) {}

    /**
     * Prüft, ob ein Queue-Event zeitlich begrenzte Sicherheits- oder Feedback-Tokens enthält,
     * deren Klartext-Inhalt im Mail-Monitor niemals angezeigt werden darf.
     */
    public static function isSensitiveEvent(string $eventName): bool
    {
        $normalized = strtolower(trim($eventName));
        if ($normalized === '') {
            return false;
        }

        if (in_array($normalized, self::SENSITIVE_EVENT_NAMES, true)) {
            return true;
        }

        return str_starts_with($normalized, 'auth.') || str_starts_with($normalized, 'csat.');
    }

    /**
     * Defense-in-Depth: Erkennt direkte Einmal-Token-URLs im Textkörper unabhängig vom Event-Namen.
     */
    public static function containsSensitiveTokenUrl(string $bodyText): bool
    {
        return preg_match('#/(?:password-reset|feedback)/[a-zA-Z0-9_-]{16,}#i', $bodyText) === 1;
    }

    /**
     * Ersetzt den Klartext-Body sensibler Nachrichten durch einen neutralen Hinweis.
     */
    public static function redactSensitiveBody(MailQueueItem $item): MailQueueItem
    {
        if (!self::isSensitiveEvent($item->eventName) && !self::containsSensitiveTokenUrl($item->bodyText)) {
            return $item;
        }

        $translated = Translator::trans('emails.admin.queue.sensitive_body_redacted');
        $redactedText = ($translated !== '' && $translated !== 'emails.admin.queue.sensitive_body_redacted')
            ? $translated
            : self::REDACTED_DISPLAY_FALLBACK;

        return new MailQueueItem(
            id:                  $item->id,
            ticketId:            $item->ticketId,
            recipientEmail:      $item->recipientEmail,
            recipientName:       $item->recipientName,
            subject:             $item->subject,
            bodyText:            $redactedText,
            eventName:           $item->eventName,
            messageIdHeader:     $item->messageIdHeader,
            inReplyToHeader:     $item->inReplyToHeader,
            status:              $item->status,
            attempts:            $item->attempts,
            maxAttempts:         $item->maxAttempts,
            lastError:           $item->lastError,
            scheduledAt:         $item->scheduledAt,
            sentAt:              $item->sentAt,
            createdAt:           $item->createdAt,
            mailAccountId:       $item->mailAccountId,
            serviceCenterId:     $item->serviceCenterId,
            cancelledAt:         $item->cancelledAt,
            cancelledByUserId:   $item->cancelledByUserId,
            lastRetriedAt:       $item->lastRetriedAt,
            serviceCenterName:   $item->serviceCenterName,
            cancelledByUserName: $item->cancelledByUserName,
            ticketNumber:        $item->ticketNumber,
            mailAccountName:     $item->mailAccountName,
        );
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @param list<int> $memberServiceCenterIds
     */
    public function getStats(
        ?int $serviceCenterId = null,
        ?array $allowedServiceCenterIds = null,
        bool $restrictConfidential = false,
        array $memberServiceCenterIds = [],
        bool $includeUnscopedSystemMails = true,
    ): MailMonitorStatsDto {
        if ($allowedServiceCenterIds !== null || $restrictConfidential || !$includeUnscopedSystemMails) {
            return $this->monitorRepository->getScopedMonitorStats(
                serviceCenterId:            $serviceCenterId,
                nowUtc:                     $this->clock->now(),
                allowedServiceCenterIds:    $allowedServiceCenterIds,
                restrictConfidential:       $restrictConfidential,
                memberServiceCenterIds:     $memberServiceCenterIds,
                includeUnscopedSystemMails: $includeUnscopedSystemMails,
            );
        }

        return $this->monitorRepository->getMonitorStats($serviceCenterId, $this->clock->now());
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @param list<int> $memberServiceCenterIds
     * @return list<MailQueueItem>
     */
    public function getQueueItems(
        ?MailQueueStatus $status = null,
        ?int $serviceCenterId = null,
        ?string $search = null,
        int $limit = 50,
        int $offset = 0,
        ?array $allowedServiceCenterIds = null,
        bool $restrictConfidential = false,
        array $memberServiceCenterIds = [],
        bool $includeUnscopedSystemMails = true,
    ): array {
        if ($allowedServiceCenterIds !== null || $restrictConfidential || !$includeUnscopedSystemMails) {
            $items = $this->monitorRepository->findScopedQueueItems(
                status:                     $status,
                serviceCenterId:            $serviceCenterId,
                search:                     $search,
                limit:                      $limit,
                offset:                     $offset,
                allowedServiceCenterIds:    $allowedServiceCenterIds,
                restrictConfidential:       $restrictConfidential,
                memberServiceCenterIds:     $memberServiceCenterIds,
                includeUnscopedSystemMails: $includeUnscopedSystemMails,
            );
        } else {
            $items = $this->monitorRepository->findQueueItems($status, $serviceCenterId, $search, $limit, $offset);
        }

        return array_map([self::class, 'redactSensitiveBody'], $items);
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @param list<int> $memberServiceCenterIds
     */
    public function countQueueItems(
        ?MailQueueStatus $status = null,
        ?int $serviceCenterId = null,
        ?string $search = null,
        ?array $allowedServiceCenterIds = null,
        bool $restrictConfidential = false,
        array $memberServiceCenterIds = [],
        bool $includeUnscopedSystemMails = true,
    ): int {
        if ($allowedServiceCenterIds !== null || $restrictConfidential || !$includeUnscopedSystemMails) {
            return $this->monitorRepository->countScopedQueueItems(
                status:                     $status,
                serviceCenterId:            $serviceCenterId,
                search:                     $search,
                allowedServiceCenterIds:    $allowedServiceCenterIds,
                restrictConfidential:       $restrictConfidential,
                memberServiceCenterIds:     $memberServiceCenterIds,
                includeUnscopedSystemMails: $includeUnscopedSystemMails,
            );
        }

        return $this->monitorRepository->countQueueItems($status, $serviceCenterId, $search);
    }

    public function getQueueItem(int $id): ?MailQueueItem
    {
        $item = $this->monitorRepository->findQueueItemById($id);
        return $item !== null ? self::redactSensitiveBody($item) : null;
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @param list<int> $memberServiceCenterIds
     * @return list<MailIngestLog>
     */
    public function getIngestLogs(
        ?string $actionTaken = null,
        ?int $serviceCenterId = null,
        ?string $search = null,
        int $limit = 50,
        int $offset = 0,
        ?array $allowedServiceCenterIds = null,
        bool $restrictConfidential = false,
        array $memberServiceCenterIds = [],
        bool $includeUnscopedSystemMails = true,
    ): array {
        if ($allowedServiceCenterIds !== null || $restrictConfidential || !$includeUnscopedSystemMails) {
            return $this->monitorRepository->findScopedIngestLogs(
                actionTaken:                $actionTaken,
                serviceCenterId:            $serviceCenterId,
                search:                     $search,
                limit:                      $limit,
                offset:                     $offset,
                allowedServiceCenterIds:    $allowedServiceCenterIds,
                restrictConfidential:       $restrictConfidential,
                memberServiceCenterIds:     $memberServiceCenterIds,
                includeUnscopedSystemMails: $includeUnscopedSystemMails,
            );
        }

        return $this->monitorRepository->findIngestLogs($actionTaken, $serviceCenterId, $search, $limit, $offset);
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @param list<int> $memberServiceCenterIds
     */
    public function countIngestLogs(
        ?string $actionTaken = null,
        ?int $serviceCenterId = null,
        ?string $search = null,
        ?array $allowedServiceCenterIds = null,
        bool $restrictConfidential = false,
        array $memberServiceCenterIds = [],
        bool $includeUnscopedSystemMails = true,
    ): int {
        if ($allowedServiceCenterIds !== null || $restrictConfidential || !$includeUnscopedSystemMails) {
            return $this->monitorRepository->countScopedIngestLogs(
                actionTaken:                $actionTaken,
                serviceCenterId:            $serviceCenterId,
                search:                     $search,
                allowedServiceCenterIds:    $allowedServiceCenterIds,
                restrictConfidential:       $restrictConfidential,
                memberServiceCenterIds:     $memberServiceCenterIds,
                includeUnscopedSystemMails: $includeUnscopedSystemMails,
            );
        }

        return $this->monitorRepository->countIngestLogs($actionTaken, $serviceCenterId, $search);
    }

    public function getIngestLog(int $id): ?MailIngestLog
    {
        return $this->monitorRepository->findIngestLogById($id);
    }

    public function retryQueueItem(
        int $id,
        int $actingUserId,
        ?string $userRole = null,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI',
    ): bool {
        if ($userRole === 'revisor') {
            throw new ValidationException('Schreibschutz aktiv: Die Rolle "Revisor" verfügt über reinen Lesezugriff.');
        }

        $item = $this->monitorRepository->findQueueItemById($id);
        if ($item === null) {
            throw new ValidationException("Queue-Eintrag mit ID {$id} wurde nicht gefunden.");
        }

        if ($item->status === MailQueueStatus::SENT) {
            throw new ValidationException('Bereits erfolgreich versendete E-Mails können nicht erneut eingereiht werden.');
        }

        $this->checkCenterScope($item->serviceCenterId, $actingUserId, $userRole);

        $nowUtc = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $success = $this->monitorRepository->retryQueueItem($id, $nowUtc, $nowUtc);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actingUserId,
                entityType:  'mail_queue',
                entityId:    $id,
                action:      'retried',
                oldValues:   [
                    'status'   => $item->status->value,
                    'attempts' => $item->attempts,
                ],
                newValues:   [
                    'status'          => MailQueueStatus::QUEUED->value,
                    'attempts'        => 0,
                    'scheduled_at'    => $nowUtc->format('Y-m-d H:i:s'),
                    'last_retried_at' => $nowUtc->format('Y-m-d H:i:s'),
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
            return $success;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function retryFailedBatch(
        ?int $serviceCenterId,
        int $actingUserId,
        ?string $userRole = null,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI',
    ): int {
        if ($userRole === 'revisor') {
            throw new ValidationException('Schreibschutz aktiv: Die Rolle "Revisor" verfügt über reinen Lesezugriff.');
        }

        if ($serviceCenterId !== null) {
            $this->checkCenterScope($serviceCenterId, $actingUserId, $userRole);
        } elseif ($userRole !== 'admin' && $userRole !== null && !\App\Core\Session::hasPermission('service_center.view_all')) {
            if ($this->scopeService !== null || $this->serviceCenterRepository !== null) {
                $leadCenters = $this->scopeService !== null
                    ? $this->scopeService->resolveLeadCenters($actingUserId, $userRole, false)
                    : $this->serviceCenterRepository->findLeadCentersForUser($actingUserId);
                if ($leadCenters === []) {
                    throw new ValidationException('Zugriff verweigert: Dir ist kein Service-Center als Teamleitung für den Stapel-Retry zugeordnet.');
                }
                $serviceCenterId = $leadCenters[0]->id;
            } else {
                throw new ValidationException('Zugriff verweigert: Ein globaler Stapel-Retry ohne Service-Center-Filter ist nur für Administratoren zulässig.');
            }
        }

        $nowUtc = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $affected = $this->monitorRepository->retryFailedBatch($serviceCenterId, $nowUtc, $nowUtc);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actingUserId,
                entityType:  'mail_queue',
                entityId:    0,
                action:      'batch_retried',
                oldValues:   null,
                newValues:   [
                    'retried_count'     => $affected,
                    'service_center_id' => $serviceCenterId,
                    'scheduled_at'      => $nowUtc->format('Y-m-d H:i:s'),
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
            return $affected;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function cancelQueueItem(
        int $id,
        int $actingUserId,
        ?string $reason = null,
        ?string $userRole = null,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI',
    ): bool {
        if ($userRole === 'revisor') {
            throw new ValidationException('Schreibschutz aktiv: Die Rolle "Revisor" verfügt über reinen Lesezugriff.');
        }

        $item = $this->monitorRepository->findQueueItemById($id);
        if ($item === null) {
            throw new ValidationException("Queue-Eintrag mit ID {$id} wurde nicht gefunden.");
        }

        if ($item->status === MailQueueStatus::SENT) {
            throw new ValidationException('Bereits versendete Nachrichten können nicht storniert werden.');
        }

        if ($item->status === MailQueueStatus::CANCELLED) {
            throw new ValidationException('Diese Nachricht wurde bereits storniert.');
        }

        $this->checkCenterScope($item->serviceCenterId, $actingUserId, $userRole);

        $nowUtc = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $success = $this->monitorRepository->cancelQueueItem($id, $actingUserId, $nowUtc);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actingUserId,
                entityType:  'mail_queue',
                entityId:    $id,
                action:      'cancelled',
                oldValues:   [
                    'status' => $item->status->value,
                ],
                newValues:   [
                    'status'               => MailQueueStatus::CANCELLED->value,
                    'cancelled_at'         => $nowUtc->format('Y-m-d H:i:s'),
                    'cancelled_by_user_id' => $actingUserId,
                    'reason'               => $reason,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
            return $success;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function reprocessSuppressedMail(
        int $logId,
        int $actingUserId,
        ?int $targetServiceCenterId = null,
        ?string $customComment = null,
        ?string $userRole = null,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI',
        string $releaseMode = 'auto_target',
    ): int {
        $result = $this->releaseOrReprocessMail(
            logId:                 $logId,
            actingUserId:          $actingUserId,
            targetServiceCenterId: $targetServiceCenterId,
            customComment:         $customComment,
            userRole:              $userRole,
            ipAddress:             $ipAddress,
            userAgent:             $userAgent,
            releaseMode:           $releaseMode,
        );

        return (int) ($result['ticket_id'] ?? $result['entity_id']);
    }

    /**
     * Gibt eine unterdrückte oder in Quarantäne gestellte E-Mail für Ticket, Change oder Beschaffung frei (F-118).
     *
     * @return array{entity_type: string, entity_id: int, ticket_id: ?int}
     */
    public function releaseOrReprocessMail(
        int $logId,
        int $actingUserId,
        ?int $targetServiceCenterId = null,
        ?string $customComment = null,
        ?string $userRole = null,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI',
        string $releaseMode = 'auto_target',
    ): array {
        if ($userRole === 'revisor') {
            throw new ValidationException('Schreibschutz aktiv: Die Rolle "Revisor" verfügt über reinen Lesezugriff.');
        }

        $log = $this->monitorRepository->findIngestLogById($logId);
        if ($log === null) {
            throw new ValidationException("Ingest-Log mit ID {$logId} wurde nicht gefunden.");
        }

        if ($log->quarantineStatus === MailQuarantineStatus::DISCARDED) {
            throw new ValidationException('Diese Quarantäne-E-Mail wurde bereits verworfen.');
        }

        if ($log->isReprocessed()) {
            throw new ValidationException('Diese E-Mail wurde bereits erfolgreich reprozessiert.');
        }

        $this->checkCenterScope($log->serviceCenterId, $actingUserId, $userRole);

        $moduleService = $this->moduleService ?? new ModuleManagementService($this->pdo);
        $nowUtc        = isset($this->clock) ? $this->clock->now() : new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $isQuarantined = ($log->quarantineStatus === MailQuarantineStatus::PENDING);

        // 1. Zielvorgang Change bei expliziter Modulzuordnung (F-071 / F-118)
        if (
            $releaseMode === 'auto_target'
            && $log->matchedEntityType === 'change'
            && $log->matchedEntityId !== null
            && $log->matchedEntityId > 0
            && $this->changeEmailService !== null
        ) {
            if (!$moduleService->isEnabled(SystemModule::CHANGE_MANAGEMENT)) {
                throw new ValidationException('Die Freigabe an den Change ist pausiert, solange das Modul „Change Management“ deaktiviert ist.');
            }

            $this->changeEmailService->releaseQuarantinedReplyToChange(
                changeId:         $log->matchedEntityId,
                fromEmail:        $log->senderEmail,
                toEmail:          'changes@serviceanker.local',
                subject:          $log->subject,
                bodyText:         $log->quarantineBodyText ?? '',
                messageId:        $log->messageId,
                inReplyTo:        $log->inReplyTo,
                referencesHeader: null,
                mailAccountId:    $log->mailAccountId,
                releasedByUserId: $actingUserId,
                adminComment:     $customComment,
                markInternal:     $isQuarantined,
                ipAddress:        $ipAddress,
                userAgent:        $userAgent,
            );

            $this->finalizeQuarantineRelease($log, 'change', $log->matchedEntityId, null, $actingUserId, $nowUtc, $customComment, $ipAddress, $userAgent);
            return [
                'entity_type' => 'change',
                'entity_id'   => $log->matchedEntityId,
                'ticket_id'   => null,
            ];
        }

        // 2. Zielvorgang Anwendungsbeschaffung bei expliziter Modulzuordnung (F-072 / F-118)
        if (
            $releaseMode === 'auto_target'
            && $log->matchedEntityType === 'app_procurement'
            && $log->matchedEntityId !== null
            && $log->matchedEntityId > 0
            && $this->procurementEmailService !== null
        ) {
            if (!$moduleService->isEnabled(SystemModule::APP_PROCUREMENT)) {
                throw new ValidationException('Die Freigabe an die Beschaffungsakte ist pausiert, solange das Modul „Anwendungsbeschaffung“ deaktiviert ist.');
            }

            $attachmentDtos = $this->loadQuarantineAttachmentDtos($log->id);
            $this->procurementEmailService->releaseQuarantinedReplyToProcurement(
                procurementId:    $log->matchedEntityId,
                fromEmail:        $log->senderEmail,
                toEmail:          'procurement@serviceanker.local',
                subject:          $log->subject,
                bodyText:         $log->quarantineBodyText ?? '',
                fromName:         $log->quarantineFromName,
                messageId:        $log->messageId,
                inReplyTo:        $log->inReplyTo,
                referencesHeader: null,
                ccEmails:         $log->quarantineCcEmails,
                mailAccountId:    $log->mailAccountId,
                releasedByUserId: $actingUserId,
                attachments:      $attachmentDtos,
                adminComment:     $customComment,
                markInternal:     $isQuarantined,
                ipAddress:        $ipAddress,
                userAgent:        $userAgent,
            );

            $this->finalizeQuarantineRelease($log, 'app_procurement', $log->matchedEntityId, null, $actingUserId, $nowUtc, $customComment, $ipAddress, $userAgent);
            return [
                'entity_type' => 'app_procurement',
                'entity_id'   => $log->matchedEntityId,
                'ticket_id'   => null,
            ];
        }

        // F-065: Nachverarbeitung zu einem Ticket ist nur bei aktivem Ticketing-Modul zulässig.
        if (!$moduleService->isEnabled(SystemModule::TICKETING)) {
            throw new ValidationException('Die Nachverarbeitung zu einem Ticket ist pausiert, solange das Modul „Ticketing“ deaktiviert ist.');
        }

        $senderUser = $this->userRepository->findByEmail($log->senderEmail);
        if ($senderUser === null) {
            $requesters = $this->userRepository->findByRole('requester');
            $senderUser = $requesters[0] ?? $this->userRepository->findById($actingUserId);
            if ($senderUser === null) {
                throw new ValidationException('Es konnte kein Absender-Benutzerkonto für das Ticket ermittelt werden.');
            }
        }

        $targetCenter = $targetServiceCenterId ?? $log->serviceCenterId;
        if ($targetCenter === null || $targetCenter <= 0) {
            throw new ValidationException('Für die Nachverarbeitung muss ein gültiges Ziel-Service-Center angegeben werden.');
        }
        // SA-M08: Ziel-Service-Center bei Reprozessierung ebenfalls gegen SC-Lead-/Vertraulichkeits-Scope prüfen
        if ($targetCenter !== $log->serviceCenterId) {
            $this->checkCenterScope($targetCenter, $actingUserId, $userRole);
        }

        $existingTicket = null;
        if ($releaseMode !== 'new_ticket') {
            $candidateTicketId = $log->ticketId
                ?? (($log->matchedEntityType === 'ticket' && $log->matchedEntityId !== null) ? $log->matchedEntityId : null);
            if ($candidateTicketId !== null && $candidateTicketId > 0) {
                $existingTicket = $this->ticketRepository->findById($candidateTicketId);
            }
        }

        $attachmentDtos = $this->loadQuarantineAttachmentDtos($log->id);
        $quarantineBody = trim((string) ($log->quarantineBodyText ?? ''));

        if ($existingTicket !== null && $existingTicket->status !== TicketStatus::CLOSED) {
            // SA-AUD-L06: Vertrauliches Ziel-Service-Center eines verschobenen Bestandstickets erneut prüfen
            if ($existingTicket->serviceCenterId !== null && $existingTicket->serviceCenterId > 0) {
                $this->checkCenterScope($existingTicket->serviceCenterId, $actingUserId, $userRole);
            }
            $commentBody = sprintf(
                "[Manuell freigegebene E-Mail von %s]\n\nBetreff: %s\n\n%s%s",
                $log->senderEmail,
                $log->subject,
                $customComment ? "Hinweis des Administrators: {$customComment}\n\n" : '',
                $quarantineBody
            );

            $comment = $this->ticketService->addComment(new AddTicketCommentDto(
                ticketId:        $existingTicket->id,
                authorId:        $senderUser->id,
                authorRole:      $senderUser->role,
                body:            $commentBody,
                isInternal:      $isQuarantined,
                attachment:      null,
                ipAddress:       $ipAddress,
                userAgent:       $userAgent,
                participantRole: $isQuarantined ? 'third_party' : null,
            ));

            if ($attachmentDtos !== [] && $this->attachmentService !== null) {
                foreach ($attachmentDtos as $attDto) {
                    $this->attachmentService->storeRawAttachment(
                        ticketId:         $existingTicket->id,
                        commentId:        $comment->id,
                        uploadedByUserId: $actingUserId,
                        originalFilename: $attDto->fileName,
                        contentBytes:     $attDto->contentBytes,
                        isInternal:       $isQuarantined,
                    );
                }
            }

            $ticketId = $existingTicket->id;
        } else {
            // Neues Incident-Ticket erzeugen
            $cleanSubject = trim($log->subject);
            if (strlen($cleanSubject) < 5) {
                $cleanSubject = 'Reprozessierte E-Mail: ' . ($cleanSubject !== '' ? $cleanSubject : 'Ohne Betreff');
            }

            $description = sprintf(
                "[Manuell aus E-Mail-Monitor reprozessiert | Absender: %s]\n\nUrsprünglicher Unterdrückungsgrund: %s\n%s%s",
                $log->senderEmail,
                $log->suppressionReason ?? 'Keiner',
                $customComment ? "\nHinweis des Administrators:\n{$customComment}\n" : '',
                $quarantineBody !== '' ? "\n" . $quarantineBody : ''
            );

            $ticket = $this->ticketService->createIncident(new CreateIncidentDto(
                title:           function_exists('mb_substr') ? mb_substr($cleanSubject, 0, 250) : substr($cleanSubject, 0, 250),
                description:     $description,
                category:        'E-Mail & Kommunikation',
                impact:          Impact::MEDIUM,
                urgency:         Urgency::MEDIUM,
                requesterId:     $senderUser->id,
                attachment:      null,
                ipAddress:       $ipAddress,
                userAgent:       $userAgent,
                serviceCenterId: $targetCenter,
            ));

            if ($attachmentDtos !== [] && $this->attachmentService !== null) {
                foreach ($attachmentDtos as $attDto) {
                    $this->attachmentService->storeRawAttachment(
                        ticketId:         $ticket->id,
                        commentId:        null,
                        uploadedByUserId: $actingUserId,
                        originalFilename: $attDto->fileName,
                        contentBytes:     $attDto->contentBytes,
                        isInternal:       false,
                    );
                }
            }

            $ticketId = $ticket->id;
        }

        // Atomar Ingest-Log auf reprocessed setzen und Audit-Log schreiben
        $this->pdo->beginTransaction();
        try {
            $this->monitorRepository->markIngestReprocessed($logId, $ticketId, $actingUserId, $nowUtc);
            $this->cleanupQuarantineFilesForLog($logId);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actingUserId,
                entityType:  'mail_ingest_log',
                entityId:    $logId,
                action:      'reprocessed',
                oldValues:   [
                    'action_taken'       => $log->actionTaken,
                    'suppression_reason' => $log->suppressionReason,
                    'ticket_id'          => $log->ticketId,
                    'quarantine_status'  => $log->quarantineStatus?->value,
                ],
                newValues:   [
                    'action_taken'           => 'reprocessed',
                    'ticket_id'              => $ticketId,
                    'reprocessed_at'         => $nowUtc->format('Y-m-d H:i:s'),
                    'reprocessed_by_user_id' => $actingUserId,
                    'custom_comment'         => $customComment,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
            return [
                'entity_type' => 'ticket',
                'entity_id'   => $ticketId,
                'ticket_id'   => $ticketId,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Verwirft eine Quarantäne-E-Mail revisionssicher und löscht zwischengespeicherte Inhalte (F-118).
     */
    public function discardQuarantineMail(
        int $logId,
        int $actingUserId,
        ?string $reason = null,
        ?string $userRole = null,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI',
    ): void {
        if ($userRole === 'revisor') {
            throw new ValidationException('Schreibschutz aktiv: Die Rolle "Revisor" verfügt über reinen Lesezugriff.');
        }

        $log = $this->monitorRepository->findIngestLogById($logId);
        if ($log === null) {
            throw new ValidationException("Ingest-Log mit ID {$logId} wurde nicht gefunden.");
        }

        if ($log->quarantineStatus === MailQuarantineStatus::DISCARDED) {
            throw new ValidationException('Dieser Quarantäne-Eintrag wurde bereits verworfen.');
        }

        if ($log->isReprocessed()) {
            throw new ValidationException('Eine bereits freigegebene E-Mail kann nicht mehr verworfen werden.');
        }

        $this->checkCenterScope($log->serviceCenterId, $actingUserId, $userRole);
        $nowUtc = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $this->cleanupQuarantineFilesForLog($logId);
            $this->monitorRepository->markQuarantineDiscarded($logId, $actingUserId, $nowUtc);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actingUserId,
                entityType:  'mail_ingest_log',
                entityId:    $logId,
                action:      'quarantine_discarded',
                oldValues:   [
                    'quarantine_status' => $log->quarantineStatus?->value,
                    'quarantine_reason' => $log->quarantineReason,
                ],
                newValues:   [
                    'quarantine_status' => MailQuarantineStatus::DISCARDED->value,
                    'discard_reason'    => $reason,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Bereinigt abgelaufene Quarantäne-Inhalte (Text-Bodys und Anhänge) nach Ablauf der Aufbewahrungsfrist (F-118).
     *
     * @return array{logs_purged: int, files_deleted: int}
     */
    public function purgeExpiredQuarantine(?DateTimeImmutable $nowUtc = null): array
    {
        $now          = $nowUtc ?? $this->clock->now();
        $expiredLogs  = $this->monitorRepository->findExpiredQuarantineLogs($now, 200);
        $logsPurged   = 0;
        $filesDeleted = 0;

        foreach ($expiredLogs as $log) {
            $this->pdo->beginTransaction();
            try {
                $deleted = $this->cleanupQuarantineFilesForLog($log->id);
                $this->monitorRepository->purgeExpiredQuarantineLogPayload($log->id, $now);
                $this->pdo->commit();
                $logsPurged++;
                $filesDeleted += $deleted;
            } catch (Throwable) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
            }
        }

        if ($logsPurged > 0) {
            try {
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: null,
                    entityType:  'mail_ingest_log',
                    entityId:    0,
                    action:      'quarantine_retention_purged',
                    oldValues:   null,
                    newValues:   [
                        'logs_purged'   => $logsPurged,
                        'files_deleted' => $filesDeleted,
                    ],
                    ipAddress:   '127.0.0.1',
                    userAgent:   'CLI/RetentionCleanup',
                ));
            } catch (Throwable) {
                // Cleanup-Erfolg nicht an Audit-Fehler scheitern lassen
            }
        }

        return [
            'logs_purged'   => $logsPurged,
            'files_deleted' => $filesDeleted,
        ];
    }

    private function finalizeQuarantineRelease(
        MailIngestLog $log,
        string $entityType,
        int $entityId,
        ?int $ticketId,
        int $actingUserId,
        DateTimeImmutable $nowUtc,
        ?string $customComment,
        string $ipAddress,
        string $userAgent,
    ): void {
        $this->pdo->beginTransaction();
        try {
            $this->monitorRepository->markIngestReleased($log->id, $entityType, $entityId, $ticketId, $actingUserId, $nowUtc);
            $this->cleanupQuarantineFilesForLog($log->id);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actingUserId,
                entityType:  'mail_ingest_log',
                entityId:    $log->id,
                action:      'reprocessed',
                oldValues:   [
                    'action_taken'        => $log->actionTaken,
                    'quarantine_status'   => $log->quarantineStatus?->value,
                    'matched_entity_type' => $log->matchedEntityType,
                    'matched_entity_id'   => $log->matchedEntityId,
                ],
                newValues:   [
                    'action_taken'           => 'reprocessed',
                    'quarantine_status'      => MailQuarantineStatus::RELEASED->value,
                    'matched_entity_type'    => $entityType,
                    'matched_entity_id'      => $entityId,
                    'reprocessed_at'         => $nowUtc->format('Y-m-d H:i:s'),
                    'reprocessed_by_user_id' => $actingUserId,
                    'custom_comment'         => $customComment,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return list<InboundEmailAttachmentDto>
     */
    private function loadQuarantineAttachmentDtos(int $ingestLogId): array
    {
        $items = [];
        try {
            $attachments = $this->monitorRepository->findQuarantineAttachmentsByLogId($ingestLogId);
        } catch (Throwable) {
            return [];
        }

        $baseDir  = $this->quarantineStorageDir ?? (dirname(__DIR__, 2) . '/storage/mail_quarantine');
        $baseReal = realpath($baseDir);
        if ($baseReal === false) {
            return [];
        }

        foreach ($attachments as $att) {
            $safeName = basename($att->storageFilename);
            if ($safeName === '' || $safeName === '.' || $safeName === '..') {
                continue;
            }
            $fileReal = realpath(rtrim($baseReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $safeName);
            if ($fileReal === false || !str_starts_with($fileReal, rtrim($baseReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) || !is_file($fileReal)) {
                continue;
            }
            $bytes = @file_get_contents($fileReal);
            if (!is_string($bytes) || $bytes === '') {
                continue;
            }
            $items[] = new InboundEmailAttachmentDto(
                fileName:     $att->originalFilename,
                mimeType:     $att->mimeType,
                contentBytes: $bytes,
                sizeBytes:    strlen($bytes),
            );
        }

        return $items;
    }

    private function cleanupQuarantineFilesForLog(int $ingestLogId): int
    {
        try {
            $attachments = $this->monitorRepository->findQuarantineAttachmentsByLogId($ingestLogId);
        } catch (Throwable) {
            return 0;
        }

        $baseDir  = $this->quarantineStorageDir ?? (dirname(__DIR__, 2) . '/storage/mail_quarantine');
        $baseReal = realpath($baseDir);
        $deleted  = 0;

        foreach ($attachments as $att) {
            if ($baseReal !== false) {
                $safeName = basename($att->storageFilename);
                $fileReal = realpath(rtrim($baseReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $safeName);
                if ($fileReal !== false && str_starts_with($fileReal, rtrim($baseReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) && is_file($fileReal)) {
                    if (@unlink($fileReal)) {
                        $deleted++;
                    }
                }
            }
            try {
                $this->monitorRepository->markQuarantineAttachmentPurged($att->id);
            } catch (Throwable) {
                // Ignorieren
            }
        }

        return $deleted;
    }

    private function checkCenterScope(?int $serviceCenterId, int $actingUserId, ?string $userRole): void
    {
        if ($userRole === 'admin' || $userRole === null) {
            return;
        }

        if (\App\Core\Session::hasPermission('service_center.view_all')) {
            return;
        }

        // SA-M08: Einheitliches F-095-SC-Lead-Mandat für ALLE Nicht-Admins ohne service_center.view_all
        if ($serviceCenterId === null) {
            throw new ValidationException(
                'Zugriff verweigert: Systemweite E-Mails ohne Service-Center-Zuordnung können nur durch Administratoren bearbeitet werden.'
            );
        }

        $isLead = $this->scopeService !== null
            ? $this->scopeService->canLeadCenter($actingUserId, $userRole, $serviceCenterId, false)
            : ($this->serviceCenterRepository !== null && $this->serviceCenterRepository->isUserLeadOfCenter($serviceCenterId, $actingUserId));
        if (($this->scopeService !== null || $this->serviceCenterRepository !== null) && !$isLead) {
            throw new ValidationException(
                "Zugriff verweigert: Du bist nicht als Teamleitung für das Service-Center (ID {$serviceCenterId}) autorisiert."
            );
        }
    }
}
