<?php
declare(strict_types=1);

namespace App\Events;

use DateTimeImmutable;

final readonly class TicketApprovalRejectedEvent
{
    public function __construct(
        public int $ticketId,
        public int $decidedByUserId,
        public DateTimeImmutable $occurredAt,
    ) {}
}
