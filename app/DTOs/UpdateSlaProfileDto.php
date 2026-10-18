<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class UpdateSlaProfileDto
{
    /**
     * @param list<int>|null $businessDays ISO-8601 Wochentage (1 = Montag bis 7 = Sonntag)
     */
    public function __construct(
        public int $profileId,
        public int $responseTimeMinutes,
        public int $resolutionTimeMinutes,
        public int $warningThresholdPercent,
        public string $workStartTime,
        public string $workEndTime,
        public bool $is24x7,
        public int $actorUserId,
        public ?string $name = null,
        public ?array $businessDays = null,
        public ?string $timezone = null,
        public ?string $calendarCode = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
