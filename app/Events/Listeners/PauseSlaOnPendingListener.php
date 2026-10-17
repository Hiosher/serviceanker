<?php
declare(strict_types=1);

namespace App\Events\Listeners;

use App\DTOs\RecordAuditLogDto;
use App\Enums\TicketStatus;
use App\Events\Contracts\EventListenerInterface;
use App\Events\TicketStatusChangedEvent;
use App\Repositories\SlaRepository;
use App\Repositories\TicketRepository;
use App\Services\AuditLoggerService;
use App\Services\PriorityMatrixService;
use App\Services\SlaCalculatorService;

/**
 * Observer-Listener (Meilenstein 3):
 * Steuert das SLA-Pause-Tracking nach dem Stop-Watch-Prinzip bei Statuswechseln:
 * - Dokumentiert die Erstreaktion (first_responded_at), sobald das Ticket erstmalig bearbeitet wird.
 * - Startet eine SLA-Pause in `sla_pauses`, wenn das Ticket in PENDING_CUSTOMER oder PENDING_VENDOR wechselt.
 * - Beendet eine offene SLA-Pause bei Rückkehr in einen aktiven Status, berechnet die pausierten
 *   Netto-Geschäftssekunden und verschiebt die Lösungsfrist (`resolution_due_at`) entsprechend nach hinten.
 */
final readonly class PauseSlaOnPendingListener implements EventListenerInterface
{
    public function __construct(
        private SlaRepository $slaRepository,
        private TicketRepository $ticketRepository,
        private SlaCalculatorService $slaCalculator,
        private PriorityMatrixService $priorityMatrix,
        private AuditLoggerService $auditLogger,
    ) {}

    public function handle(object $event): void
    {
        if (!$event instanceof TicketStatusChangedEvent) {
            return;
        }

        $ticket = $event->ticket;

        // 1. Erstreaktion (Response Time) dokumentieren, sobald Ticket den Status NEW verlässt
        if (
            $event->previousStatus === TicketStatus::NEW
            && $event->newStatus !== TicketStatus::NEW
            && $ticket->firstRespondedAt === null
        ) {
            $this->ticketRepository->markFirstResponded($ticket->id, $event->occurredAt);
        }

        $wasPaused = $event->previousStatus->pausesSla();
        $isNowPaused = $event->newStatus->pausesSla();

        // 2. Falls eine offene SLA-Pause beendet wird (oder der Pending-Typ wechselt)
        if ($wasPaused && (!$isNowPaused || $event->previousStatus !== $event->newStatus)) {
            $openPause = $this->slaRepository->findOpenPauseByTicketId($ticket->id);
            if ($openPause !== null) {
                $profile = $ticket->slaProfileId !== null
                    ? $this->slaRepository->findProfileById($ticket->slaProfileId)
                    : null;
                $profile ??= $this->priorityMatrix->resolveSlaProfileForPriority($ticket->priority);
                $holidays = $this->slaRepository->findHolidaysByCalendar($profile->calendarCode);

                $netPausedSeconds = $this->slaCalculator->calculateNetBusinessSecondsBetween(
                    fromUtc:  $openPause->startedAt,
                    toUtc:    $event->occurredAt,
                    profile:  $profile,
                    holidays: $holidays,
                );

                $this->slaRepository->closePause(
                    pauseId:          $openPause->id,
                    endedAtUtc:       $event->occurredAt,
                    netPausedSeconds: $netPausedSeconds,
                );

                $newTotalPausedSeconds = $ticket->slaPausedSeconds + $netPausedSeconds;
                $baseResolutionDueAt   = $ticket->resolutionDueAt
                    ?? $this->slaCalculator->calculateDueAt($ticket->createdAt, $profile->resolutionTimeMinutes, $profile, $holidays);

                $shiftedResolutionDueAt = $this->slaCalculator->addNetBusinessSeconds(
                    startUtc:        $baseResolutionDueAt,
                    netSecondsToAdd: $netPausedSeconds,
                    profile:         $profile,
                    holidays:        $holidays,
                );

                $this->ticketRepository->updateSlaPauseExtension(
                    ticketId:              $ticket->id,
                    newResolutionDueAtUtc: $shiftedResolutionDueAt,
                    totalPausedSeconds:    $newTotalPausedSeconds,
                    nowUtc:                $event->occurredAt,
                );

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $event->actorUserId,
                    entityType:  'ticket',
                    entityId:    $ticket->id,
                    action:      'sla_pause_ended',
                    oldValues:   [
                        'pause_status'      => $openPause->pauseStatus->value,
                        'resolution_due_at' => $ticket->resolutionDueAt?->format('Y-m-d H:i:s'),
                    ],
                    newValues:   [
                        'net_paused_seconds'       => $netPausedSeconds,
                        'total_sla_paused_seconds' => $newTotalPausedSeconds,
                        'shifted_resolution_due_at'=> $shiftedResolutionDueAt->format('Y-m-d H:i:s'),
                    ],
                    ipAddress:   $event->ipAddress,
                    userAgent:   $event->userAgent,
                ));
            }
        }

        // 3. Falls neu in einen Pending-Status gewechselt wird (Stop-Watch anhalten)
        if ($isNowPaused && (!$wasPaused || $event->previousStatus !== $event->newStatus)) {
            $existingOpen = $this->slaRepository->findOpenPauseByTicketId($ticket->id);
            if ($existingOpen === null) {
                $pauseId = $this->slaRepository->insertPause(
                    ticketId:        $ticket->id,
                    pauseStatus:     $event->newStatus,
                    reason:          $event->comment,
                    startedAtUtc:    $event->occurredAt,
                    createdByUserId: $event->actorUserId,
                );

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $event->actorUserId,
                    entityType:  'ticket',
                    entityId:    $ticket->id,
                    action:      'sla_pause_started',
                    oldValues:   ['sla_clock' => 'running'],
                    newValues:   [
                        'sla_clock'    => 'paused',
                        'pause_id'     => $pauseId,
                        'pause_status' => $event->newStatus->value,
                        'reason'       => $event->comment,
                    ],
                    ipAddress:   $event->ipAddress,
                    userAgent:   $event->userAgent,
                ));
            }
        }
    }
}
