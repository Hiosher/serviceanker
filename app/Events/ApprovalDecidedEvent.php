<?php
declare(strict_types=1);

namespace App\Events;

use App\Enums\ApprovalStatus;
use App\Models\Ticket;
use App\Models\TicketApproval;
use DateTimeImmutable;

/**
 * Domain-Event: Zu einer Ticket-Genehmigung wurde eine Stimme abgegeben, final entschieden
 * oder eine offene Ad-hoc-Genehmigung storniert (F-077).
 */
final readonly class ApprovalDecidedEvent
{
    public function __construct(
        public Ticket $ticket,
        public TicketApproval $approval,
        public ApprovalStatus $decision,
        public int $decidedByUserId,
        public ?string $comment,
        public bool $isFinalDecision,
        public DateTimeImmutable $occurredAt,
    ) {}
}
