<?php
declare(strict_types=1);

namespace App\Events;

use App\Models\AppProcurementClarification;
use App\Models\AppProcurementGateInstance;
use App\Models\AppProcurementRequest;
use DateTimeImmutable;

/**
 * Domain-Event: Wird ausgelöst, wenn ein Prüfer eine Rückfrage stellt (F-048).
 */
final readonly class ProcurementClarificationRequestedEvent
{
    public function __construct(
        public AppProcurementRequest $procurement,
        public AppProcurementGateInstance $gate,
        public AppProcurementClarification $clarification,
        public DateTimeImmutable $occurredAt,
        public ?int $actorUserId = null,
    ) {}
}
