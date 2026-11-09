<?php
declare(strict_types=1);

namespace App\Events;

use App\Models\AppProcurementRequest;
use DateTimeImmutable;

/**
 * Domain-Event: Wird ausgelöst, wenn ein Beschaffungsverfahren vollständig freigegeben und abgeschlossen wird (F-048).
 */
final readonly class ProcurementCompletedEvent
{
    public function __construct(
        public AppProcurementRequest $procurement,
        public DateTimeImmutable $occurredAt,
        public ?int $actorUserId = null,
    ) {}
}
