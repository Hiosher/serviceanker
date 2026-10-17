<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class Holiday
{
    public function __construct(
        public int $id,
        public string $calendarCode,
        public string $holidayDate,
        public string $name,
        public bool $isHalfDay,
        public DateTimeImmutable $createdAt,
    ) {}
}
