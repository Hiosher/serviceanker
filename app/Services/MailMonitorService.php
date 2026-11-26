<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\AddTicketCommentDto;
use App\DTOs\CreateIncidentDto;
use App\DTOs\MailMonitorStatsDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\Impact;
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
use PDO;
use Throwable;

/**
 * Domänen-Service für die Überwachung der E-Mail-Warteschlangen, Ingest-Protokolle und Quarantäne-Nachverarbeitung (F-005 / F-035).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Ermöglicht das Zurücksetzen fehlgeschlagener Ausgangs-Mails sowie das manuelle Nachverarbeiten
 *   abgelehnter oder verirrter Eingangs-Mails zu neuen Incidents oder bestehenden Ticket-Kommentaren.
 * - Alle administrativen Queue-Eingriffe werden im Append-Only `audit_logs` protokolliert (Architekturregel 7).
 */
final readonly class MailMonitorService
{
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
    ) {}

    public function getStats(?int $serviceCenterId = null): MailMonitorStatsDto
    {
        return $this->monitorRepository->getMonitorStats($serviceCenterId, $this->clock->now());
    }

    /**
     * @return list<MailQueueItem>
     */
    public function getQueueItems(
        ?MailQueueStatus $status = null,
        ?int $serviceCenterId = null,
        ?string $search = null,
        int $limit = 50,
        int $offset = 0,
    ): array {
        return $this->monitorRepository->findQueueItems($status, $serviceCenterId, $search, $limit, $offset);
    }

    public function countQueueItems(
        ?MailQueueStatus $status = null,
        ?int $serviceCenterId = null,
        ?string $search = null,
    ): int {
        return $this->monitorRepository->countQueueItems($status, $serviceCenterId, $search);
    }

    public function getQueueItem(int $id): ?MailQueueItem
    {
        return $this->monitorRepository->findQueueItemById($id);
    }

    /**
     * @return list<MailIngestLog>
     */
    public function getIngestLogs(
        ?string $actionTaken = null,
        ?int $serviceCenterId = null,
        ?string $search = null,
        int $limit = 50,
        int $offset = 0,
    ): array {
        return $this->monitorRepository->findIngestLogs($actionTaken, $serviceCenterId, $search, $limit, $offset);
    }

    public function countIngestLogs(
        ?string $actionTaken = null,
        ?int $serviceCenterId = null,
        ?string $search = null,
    ): int {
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
        } elseif ($userRole === 'teamlead' && $this->serviceCenterRepository !== null) {
            $centers = $this->serviceCenterRepository->findCentersForUser($actingUserId);
            if (!empty($centers)) {
                $serviceCenterId = $centers[0]->id;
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
    ): int {
        if ($userRole === 'revisor') {
            throw new ValidationException('Schreibschutz aktiv: Die Rolle "Revisor" verfügt über reinen Lesezugriff.');
        }

        $log = $this->monitorRepository->findIngestLogById($logId);
        if ($log === null) {
            throw new ValidationException("Ingest-Log mit ID {$logId} wurde nicht gefunden.");
        }

        // F-065: Nachverarbeitung zu einem Ticket ist nur bei aktivem Ticketing-Modul zulässig.
        $moduleService = $this->moduleService ?? new ModuleManagementService($this->pdo);
        if (!$moduleService->isEnabled(SystemModule::TICKETING)) {
            throw new ValidationException('Die Nachverarbeitung zu einem Ticket ist pausiert, solange das Modul „Ticketing“ deaktiviert ist.');
        }

        if ($log->isReprocessed()) {
            throw new ValidationException('Diese E-Mail wurde bereits erfolgreich reprozessiert.');
        }

        $this->checkCenterScope($log->serviceCenterId, $actingUserId, $userRole);

        $senderUser = $this->userRepository->findByEmail($log->senderEmail);
        if ($senderUser === null) {
            // Standard-Requester ermitteln
            $requesters = $this->userRepository->findByRole('requester');
            $senderUser = $requesters[0] ?? $this->userRepository->findById($actingUserId);
            if ($senderUser === null) {
                throw new ValidationException('Es konnte kein Absender-Benutzerkonto für das Ticket ermittelt werden.');
            }
        }

        $targetCenter = $targetServiceCenterId ?? $log->serviceCenterId ?? 1;

        // Wenn Ingest-Log bereits mit einem offenen Ticket assoziiert ist -> Kommentar anhängen
        $existingTicket = null;
        if ($log->ticketId !== null) {
            $existingTicket = $this->ticketRepository->findById($log->ticketId);
        }

        $nowUtc = $this->clock->now();

        if ($existingTicket !== null && $existingTicket->status !== TicketStatus::CLOSED) {
            $commentBody = sprintf(
                "[Manuell freigegebene E-Mail von %s]\n\nBetreff: %s\n\n%s",
                $log->senderEmail,
                $log->subject,
                $customComment ? "Hinweis des Administrators: {$customComment}\n\n" : ''
            );

            $comment = $this->ticketService->addComment(new AddTicketCommentDto(
                ticketId:   $existingTicket->id,
                authorId:   $senderUser->id,
                authorRole: $senderUser->role,
                body:       $commentBody,
                isInternal: false,
                attachment: null,
                ipAddress:  $ipAddress,
                userAgent:  $userAgent,
            ));

            $ticketId = $existingTicket->id;
        } else {
            // Neues Incident-Ticket erzeugen
            $cleanSubject = trim($log->subject);
            if (strlen($cleanSubject) < 5) {
                $cleanSubject = 'Reprozessierte E-Mail: ' . ($cleanSubject !== '' ? $cleanSubject : 'Ohne Betreff');
            }

            $description = sprintf(
                "[Manuell aus E-Mail-Monitor reprozessiert | Absender: %s]\n\nUrsprünglicher Unterdrückungsgrund: %s\n%s",
                $log->senderEmail,
                $log->suppressionReason ?? 'Keiner',
                $customComment ? "\nHinweis des Administrators:\n{$customComment}\n" : ''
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

            $ticketId = $ticket->id;
        }

        // Atomar Ingest-Log auf reprocessed setzen und Audit-Log schreiben
        $this->pdo->beginTransaction();
        try {
            $this->monitorRepository->markIngestReprocessed($logId, $ticketId, $actingUserId, $nowUtc);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actingUserId,
                entityType:  'mail_ingest_log',
                entityId:    $logId,
                action:      'reprocessed',
                oldValues:   [
                    'action_taken'       => $log->actionTaken,
                    'suppression_reason' => $log->suppressionReason,
                    'ticket_id'          => $log->ticketId,
                ],
                newValues:   [
                    'action_taken'            => 'reprocessed',
                    'ticket_id'               => $ticketId,
                    'reprocessed_at'          => $nowUtc->format('Y-m-d H:i:s'),
                    'reprocessed_by_user_id'  => $actingUserId,
                    'custom_comment'          => $customComment,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
            return $ticketId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function checkCenterScope(?int $serviceCenterId, int $actingUserId, ?string $userRole): void
    {
        if ($userRole !== 'teamlead' || $serviceCenterId === null) {
            return;
        }

        if ($this->serviceCenterRepository !== null && !$this->serviceCenterRepository->isUserAssignedToCenter($serviceCenterId, $actingUserId)) {
            throw new ValidationException(
                "Zugriff verweigert: Du bist als Teamlead nicht für das Service-Center (ID {$serviceCenterId}) autorisiert."
            );
        }
    }
}
