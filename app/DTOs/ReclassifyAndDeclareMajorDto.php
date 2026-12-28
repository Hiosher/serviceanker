<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class ReclassifyAndDeclareMajorDto
{
    public function __construct(
        public ReclassifyTicketDto $reclassify,
        public string $businessImpact,
        public ?string $bridgeUrl = null,
        public ?int $commanderUserId = null,
        public ?int $nextBroadcastMinutes = 30,
        public bool $syncStatusPage = true,
        public bool $broadcastWebhook = true,
    ) {}
}
