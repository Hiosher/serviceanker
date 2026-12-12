<?php
declare(strict_types=1);

namespace App\Events;

use App\Models\Ticket;
use App\Models\TicketCollaboration;
use DateTimeImmutable;

/**
 * Domain-Event: Ein Benutzer, eine Gruppe, eine IRM-Stelle oder ein Service-Center
 * wurde zur Zuarbeit zu einem Ticket hinzugezogen (F-077).
 */
final readonly class TicketCollaborationAddedEvent
{
    public function __construct(
        public Ticket $ticket,
        public TicketCollaboration $collaboration,
        public int $actorUserId,
        public DateTimeImmutable $occurredAt,
    ) {}
}
