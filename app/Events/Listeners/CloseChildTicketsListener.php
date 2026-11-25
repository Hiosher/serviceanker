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

/**
 * Observer-Listener (Meilenstein 3 / Vorbereitung Major Incident Bündelung):
 * Wenn ein Master-Ticket auf RESOLVED oder CLOSED gesetzt wird, erben alle
 * verknüpften offenen Child-Tickets automatisch den Status und den Lösungstext.
 */
final readonly class CloseChildTicketsListener implements EventListenerInterface
{
    public function __construct(
        private TicketRepository $ticketRepository,
        private SlaRepository $slaRepository,
        private AuditLoggerService $auditLogger,
    ) {}

    public function handle(object $event): void
    {
        if (!$event instanceof TicketStatusChangedEvent) {
            return;
        }

        if ($event->newStatus !== TicketStatus::RESOLVED && $event->newStatus !== TicketStatus::CLOSED) {
            return;
        }

        $masterTicket = $event->ticket;
        $openChildren = $this->ticketRepository->findOpenChildTickets($masterTicket->id);
        if ($openChildren === []) {
            return;
        }

        $inheritedSummary = sprintf(
            '[Automatisch gelöst durch Master-Ticket %s]: %s',
            $masterTicket->ticketNumber,
            $masterTicket->resolutionSummary ?? 'Lösung im Master-Ticket dokumentiert.'
        );

        foreach ($openChildren as $child) {
            // Eventuell offene SLA-Pause des Child-Tickets mit realer Pausendauer sauber schließen
            $openPause = $this->slaRepository->findOpenPauseByTicketId($child->id);
            if ($openPause !== null) {
                $pausedSeconds = max(0, $event->occurredAt->getTimestamp() - $openPause->startedAt->getTimestamp());
                $this->slaRepository->closePause($openPause->id, $event->occurredAt, $pausedSeconds);
            }

            $resolvedAt = $child->resolvedAt ?? $event->occurredAt;
            $closedAt   = $event->newStatus === TicketStatus::CLOSED ? $event->occurredAt : $child->closedAt;

            $updated = $this->ticketRepository->updateStatusWithOptimisticLock(
                ticketId:          $child->id,
                newStatus:         $event->newStatus,
                resolutionSummary: $inheritedSummary,
                resolvedAtUtc:     $resolvedAt,
                closedAtUtc:       $closedAt,
                expectedVersion:   $child->version,
                nowUtc:            $event->occurredAt,
            );

            if ($updated) {
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $event->actorUserId,
                    entityType:  'ticket',
                    entityId:    $child->id,
                    action:      'child_status_inherited',
                    oldValues:   [
                        'status'  => $child->status->value,
                        'version' => $child->version,
                    ],
                    newValues:   [
                        'status'             => $event->newStatus->value,
                        'master_ticket_id'   => $masterTicket->id,
                        'master_ticket_num'  => $masterTicket->ticketNumber,
                        'resolution_summary' => $inheritedSummary,
                        'version'            => $child->version + 1,
                    ],
                    ipAddress:   $event->ipAddress,
                    userAgent:   $event->userAgent,
                ));
            }
        }
    }
}
