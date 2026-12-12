<?php
declare(strict_types=1);

namespace App\Events;

use App\Models\Ticket;
use App\Models\TicketCollaboration;
use DateTimeImmutable;

/**
 * Domain-Event: Eine Ticket-Zuarbeit wurde als erledigt markiert (F-077).
 */
final readonly class TicketCollaborationCompletedEvent
{
    public function __construct(
        public Ticket $ticket,
        public TicketCollaboration $collaboration,
        public int $actorUserId,
        public DateTimeImmutable $occurredAt,
    ) {}
}
