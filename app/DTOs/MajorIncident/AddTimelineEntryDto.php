<?php
declare(strict_types=1);

namespace App\DTOs\MajorIncident;

use App\Enums\MajorIncidentEventType;

final readonly class AddTimelineEntryDto
{
    public function __construct(
        public int $majorIncidentId,
        public int $userId,
        public MajorIncidentEventType $eventType,
        public string $message,
        public bool $isPinned = false,
    ) {}
}
