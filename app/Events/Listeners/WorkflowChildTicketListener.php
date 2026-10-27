<?php
declare(strict_types=1);

namespace App\Events\Listeners;

use App\Enums\TicketStatus;
use App\Events\Contracts\EventListenerInterface;
use App\Events\TicketStatusChangedEvent;
use App\Services\ApprovalWorkflowService;

/**
 * Reagiert auf Statuswechsel von Child-Tickets (Unteraufträgen).
 * Wenn ein verknüpftes Child-Ticket gelöst oder geschlossen wird, meldet dieser Listener
 * den Abschluss an den ApprovalWorkflowService, um abhängige parallele Schritte
 * im Eltern-Workflow (Fork-Join) zu entsperren.
 */
final readonly class WorkflowChildTicketListener implements EventListenerInterface
{
    public function __construct(
        private ApprovalWorkflowService $approvalWorkflowService,
    ) {}

    public function handle(object $event): void
    {
        if (!$event instanceof TicketStatusChangedEvent) {
            return;
        }

        if ($event->newStatus !== TicketStatus::RESOLVED && $event->newStatus !== TicketStatus::CLOSED) {
            return;
        }

        $childTicket = $event->ticket;
        if ($childTicket->masterTicketId === null) {
            return;
        }

        $this->approvalWorkflowService->handleStepCompletion('child_ticket', $childTicket->id, $event->actorUserId);
    }
}
