<?php
declare(strict_types=1);

namespace App\DTOs\MajorIncident;

final readonly class DeclareMajorIncidentDto
{
    public function __construct(
        public int $ticketId,
        public int $commanderUserId,
        public string $businessImpact,
        public ?string $bridgeUrl = null,
        public ?int $nextBroadcastMinutes = 30,
        public ?string $initialMessage = null,
        public bool $autoSetP1 = true,
        public bool $syncStatusPage = true,
        public bool $broadcastWebhook = true,
    ) {}
}
