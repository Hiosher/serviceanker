<?php
declare(strict_types=1);

namespace App\Events;

use App\Models\Ticket;
use DateTimeImmutable;

/**
 * Domain-Event: Wird gefeuert, wenn ein Ticket eine SLA-Grenze (Warnung oder Bruch) überschreitet.
 */
final readonly class SlaBreachedEvent
{
    public function __construct(
        public Ticket $ticket,
        public bool $isBreach,
        public DateTimeImmutable $occurredAt,
        public ?string $slaProfileName = null,
        public ?string $consumedPercentage = null,
    ) {}
}
