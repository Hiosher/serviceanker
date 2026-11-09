<?php
declare(strict_types=1);

namespace App\Events;

use App\Models\AppProcurementRequest;
use DateTimeImmutable;

/**
 * Domain-Event: Wird ausgelöst, wenn ein Beschaffungsverfahren oder Gate abgelehnt wird (F-048).
 */
final readonly class ProcurementRejectedEvent
{
    public function __construct(
        public AppProcurementRequest $procurement,
        public ?string $reason,
        public DateTimeImmutable $occurredAt,
        public ?int $actorUserId = null,
        public ?int $gateId = null,
    ) {}
}
