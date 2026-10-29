<?php
declare(strict_types=1);

namespace App\DTOs\MajorIncident;

use App\Enums\MajorIncidentStatus;

final readonly class BroadcastStatusUpdateDto
{
    public function __construct(
        public int $majorIncidentId,
        public int $userId,
        public string $message,
        public ?int $nextBroadcastMinutes = 30,
        public ?MajorIncidentStatus $statusUpdate = null,
        public bool $syncStatusPage = true,
        public bool $broadcastWebhook = true,
    ) {}
}
