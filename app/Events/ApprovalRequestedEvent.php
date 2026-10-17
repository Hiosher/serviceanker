<?php
declare(strict_types=1);

namespace App\Events;

use App\Models\Ticket;
use App\Models\TicketApproval;
use DateTimeImmutable;

/**
 * Domain-Event: Wird gefeuert, wenn für ein Ticket ein Genehmigungsschritt erforderlich ist.
 */
final readonly class ApprovalRequestedEvent
{
    public function __construct(
        public Ticket $ticket,
        public TicketApproval $approval,
        public DateTimeImmutable $occurredAt,
    ) {}
}
