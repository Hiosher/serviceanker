<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class CreateHolidayDto
{
    public function __construct(
        public string $calendarCode,
        public string $holidayDate,
        public string $name,
        public bool $isHalfDay,
        public int $actorUserId,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
