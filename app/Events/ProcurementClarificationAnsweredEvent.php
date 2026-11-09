<?php
declare(strict_types=1);

namespace App\Events;

use App\Models\AppProcurementClarification;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementRequest;
use DateTimeImmutable;

/**
 * Domain-Event: Wird ausgelöst, wenn eine Rückfrage beantwortet wird (F-048).
 */
final readonly class ProcurementClarificationAnsweredEvent
{
    public function __construct(
        public AppProcurementRequest $procurement,
        public AppProcurementGateInstance $gate,
        public AppProcurementClarification $clarification,
        public DateTimeImmutable $occurredAt,
        public ?int $actorUserId = null,
    ) {}
}
