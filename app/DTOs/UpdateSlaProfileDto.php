<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class UpdateSlaProfileDto
{
    public function __construct(
        public int $profileId,
        public int $responseTimeMinutes,
        public int $resolutionTimeMinutes,
        public int $warningThresholdPercent,
        public string $workStartTime,
        public string $workEndTime,
        public bool $is24x7,
        public int $actorUserId,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
