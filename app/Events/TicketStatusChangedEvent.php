<?php
declare(strict_types=1);

namespace App\Events;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use DateTimeImmutable;

/**
 * Domain-Event: Wird gefeuert, sobald ein Ticket seinen Status über die State Machine wechselt.
 */
final readonly class TicketStatusChangedEvent
{
    public function __construct(
        public Ticket $ticket,
        public TicketStatus $previousStatus,
        public TicketStatus $newStatus,
        public ?int $actorUserId,
        public ?string $comment,
        public DateTimeImmutable $occurredAt,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
        public bool $isAutoClose = false,
        public bool $suppressRequesterNotification = false,
    ) {}
}
