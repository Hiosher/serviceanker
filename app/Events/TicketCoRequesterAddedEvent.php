<?php
declare(strict_types=1);

namespace App\Events;

use App\Models\Ticket;
use App\Models\User;
use DateTimeImmutable;

/**
 * Domain-Event: Ein Benutzer wurde als Mitmelder (Co-Requester) zu einem Ticket hinzugefügt (F-114).
 */
final readonly class TicketCoRequesterAddedEvent
{
    public function __construct(
        public Ticket $ticket,
        public User $coRequester,
        public int $actorUserId,
        public string $actorName,
        public bool $isOnBehalfCreator,
        public DateTimeImmutable $occurredAt,
    ) {}
}
