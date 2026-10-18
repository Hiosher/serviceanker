<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class UpdateHolidayDto
{
    public function __construct(
        public int $holidayId,
        public string $calendarCode,
        public string $holidayDate,
        public string $name,
        public bool $isHalfDay,
        public ?int $actorUserId = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
