<?php
declare(strict_types=1);

namespace App\Events;

use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementRequest;
use DateTimeImmutable;

/**
 * Domain-Event: Wird ausgelöst, wenn ein Prüf-Gate aktiviert oder neu zugewiesen wird (F-048).
 */
final readonly class ProcurementGateAssignedEvent
{
    public function __construct(
        public AppProcurementRequest $procurement,
        public AppProcurementGateInstance $gate,
        public DateTimeImmutable $occurredAt,
        public ?int $actorUserId = null,
    ) {}
}
