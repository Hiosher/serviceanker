<?php
declare(strict_types=1);

namespace App\Events\Listeners;

use App\Events\Contracts\EventListenerInterface;
use App\Events\TicketApprovalRejectedEvent;
use App\Events\TicketFullyApprovedEvent;
use App\Services\ChangeManagementService;

final readonly class ChangeTicketApprovalListener implements EventListenerInterface
{
    public function __construct(
        private ChangeManagementService $changeManagementService,
    ) {}

    public function handle(object $event): void
    {
        if ($event instanceof TicketFullyApprovedEvent) {
            $this->changeManagementService->onTicketFullyApproved($event->ticketId, $event->decidedByUserId);
        } elseif ($event instanceof TicketApprovalRejectedEvent) {
            $this->changeManagementService->onTicketApprovalRejected($event->ticketId, $event->decidedByUserId);
        }
    }
}
