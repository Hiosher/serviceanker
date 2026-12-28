<?php
declare(strict_types=1);

namespace App\Events\Listeners;

use App\Events\ApprovalRequestedEvent;
use App\Events\Contracts\EventListenerInterface;
use App\Events\SlaBreachedEvent;
use App\Events\TicketCreatedEvent;
use App\Events\TicketReclassifiedEvent;
use App\Events\TicketStatusChangedEvent;
use App\Events\TicketTransferredEvent;
use App\Models\Ticket;
use App\Services\WebhookQueueService;

final readonly class QueueWebhookEventListener implements EventListenerInterface
{
    public function __construct(
        private WebhookQueueService $webhookQueueService,
    ) {}

    public function handle(object $event): void
    {
        if ($event instanceof TicketCreatedEvent) {
            $ticket = $event->ticket;
            $data = [
                'ticket' => $this->serializeTicket($ticket),
            ];
            $this->webhookQueueService->enqueueEvent('ticket.created', $data, $ticket->serviceCenterId);
            return;
        }

        if ($event instanceof TicketStatusChangedEvent) {
            $ticket = $event->ticket;
            $data = [
                'ticket'          => $this->serializeTicket($ticket),
                'previous_status' => $event->previousStatus->value,
                'new_status'      => $event->newStatus->value,
                'comment'         => $event->comment,
                'auto_closed'     => $event->isAutoClose,
            ];
            $this->webhookQueueService->enqueueEvent('ticket.status_changed', $data, $ticket->serviceCenterId);
            return;
        }

        if ($event instanceof TicketTransferredEvent) {
            $ticket = $event->ticket;
            $data = [
                'ticket'                     => $this->serializeTicket($ticket),
                'previous_service_center_id' => $event->sourceServiceCenter->id,
                'new_service_center_id'      => $event->targetServiceCenter->id,
                'transfer_reason'            => $event->transferReason,
            ];
            $this->webhookQueueService->enqueueEvent('ticket.transferred', $data, $ticket->serviceCenterId);
            return;
        }

        if ($event instanceof TicketReclassifiedEvent) {
            $ticket = $event->ticket;
            $data = [
                'ticket'            => $this->serializeTicket($ticket),
                'old_ticket_number' => $event->oldTicketNumber,
                'new_ticket_number' => $event->newTicketNumber,
                'old_type'          => $event->oldType->value,
                'new_type'          => $event->newType->value,
                'reason'            => $event->reason,
                'sla_recalculated'  => $event->slaRecalculated,
                'sla_activated'     => $event->slaActivated,
                'ai_assisted'       => $event->aiAssisted,
                'service_center_id' => $ticket->serviceCenterId,
            ];
            $this->webhookQueueService->enqueueEvent('ticket.reclassified', $data, $ticket->serviceCenterId);
            return;
        }

        if ($event instanceof SlaBreachedEvent) {
            $ticket = $event->ticket;
            $eventName = $event->isBreach ? 'sla.breached' : 'sla.warning';
            $data = [
                'ticket'              => $this->serializeTicket($ticket),
                'is_breach'           => $event->isBreach,
                'sla_profile_name'    => $event->slaProfileName,
                'consumed_percentage' => $event->consumedPercentage,
            ];
            $this->webhookQueueService->enqueueEvent($eventName, $data, $ticket->serviceCenterId);
            return;
        }

        if ($event instanceof ApprovalRequestedEvent) {
            $ticket = $event->ticket;
            $data = [
                'ticket'      => $this->serializeTicket($ticket),
                'step_number' => $event->approval->stepNumber,
                'role_slug'   => $event->approval->roleSlug,
                'status'      => $event->approval->status->value,
            ];
            $this->webhookQueueService->enqueueEvent('approval.requested', $data, $ticket->serviceCenterId);
            return;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeTicket(Ticket $ticket): array
    {
        return [
            'id'                  => $ticket->id,
            'ticket_number'       => $ticket->ticketNumber,
            'type'                => $ticket->type->value,
            'title'               => $ticket->title,
            'description'         => $ticket->description,
            'status'              => $ticket->status->value,
            'priority'            => $ticket->priority->value,
            'impact'              => $ticket->impact->value,
            'urgency'             => $ticket->urgency->value,
            'category'            => $ticket->category,
            'service_center_id'   => $ticket->serviceCenterId,
            'service_center_name' => $ticket->serviceCenterName,
            'requester_name'      => $ticket->requesterName,
            'assigned_agent_name' => $ticket->assignedAgentName,
            'custom_fields'       => $ticket->customFields,
            'created_at'          => $ticket->createdAt->format('Y-m-d\TH:i:s\Z'),
            'updated_at'          => $ticket->updatedAt->format('Y-m-d\TH:i:s\Z'),
            'url'                 => '/tickets/' . $ticket->id,
        ];
    }
}
