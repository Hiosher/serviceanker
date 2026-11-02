<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Ticket;
use App\Models\User;
use DateTimeImmutable;

/**
 * Domain-Event: Wird gefeuert, wenn ein Ticket einem Bearbeiter neu oder umgewiesen wird (F-038).
 */
final readonly class TicketAssignedEvent
{
    public function __construct(
        public Ticket $ticket,
        public User $assignedAgent,
        public ?int $actorUserId,
        public DateTimeImmutable $occurredAt,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}

