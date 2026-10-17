<?php
declare(strict_types=1);

namespace App\Events;

use App\Models\ServiceCenter;
use App\Models\Ticket;
use DateTimeImmutable;

/**
 * Domain-Event: Wird gefeuert, wenn ein Ticket an ein anderes Service-Center übertragen wird (F-002).
 */
final readonly class TicketTransferredEvent
{
    public function __construct(
        public Ticket $ticket,
        public ServiceCenter $sourceServiceCenter,
        public ServiceCenter $targetServiceCenter,
        public int $actorUserId,
        public string $transferReason,
        public DateTimeImmutable $occurredAt,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
