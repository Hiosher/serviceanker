<?php
declare(strict_types=1);

namespace App\Events;

use App\Enums\TicketType;
use App\Models\Ticket;
use DateTimeImmutable;

final readonly class TicketReclassifiedEvent
{
    public function __construct(
        public Ticket $ticket,
        public string $oldTicketNumber,
        public string $newTicketNumber,
        public TicketType $oldType,
        public TicketType $newType,
        public string $reason,
        public int $actorUserId,
        public string $actorName,
        public bool $notifyRequester,
        public bool $slaRecalculated,
        public bool $slaActivated,
        public bool $aiAssisted,
        public DateTimeImmutable $occurredAt,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
