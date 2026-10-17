<?php
declare(strict_types=1);

namespace App\Events;

use App\Models\Ticket;
use DateTimeImmutable;

/**
 * Domain-Event: Wird gefeuert, sobald ein neues Incident- oder Service-Request-Ticket angelegt wurde.
 */
final readonly class TicketCreatedEvent
{
    public function __construct(
        public Ticket $ticket,
        public ?int $actorUserId,
        public DateTimeImmutable $occurredAt,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
