<?php
declare(strict_types=1);

namespace App\Events\Listeners;

use App\Events\Contracts\EventListenerInterface;
use App\Events\TicketApprovalRejectedEvent;
use App\Events\TicketFullyApprovedEvent;
use App\Services\IrmService;

final readonly class IrmTicketApprovalListener implements EventListenerInterface
{
    public function __construct(
        private IrmService $irmService,
    ) {}

    public function handle(object $event): void
    {
        if ($event instanceof TicketFullyApprovedEvent) {
            $this->irmService->onTicketApproved($event->ticketId);
        } elseif ($event instanceof TicketApprovalRejectedEvent) {
            $this->irmService->onTicketRejected($event->ticketId, $event->decidedByUserId);
        }
    }
}
