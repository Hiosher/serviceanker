<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class AppProcurementSlaPause
{
    public function __construct(
        public int $id,
        public int $procurementId,
        public ?int $gateInstanceId,
        public string $pauseReason,
        public ?int $clarificationId,
        public DateTimeImmutable $startedAt,
        public ?DateTimeImmutable $endedAt,
        public int $netPausedMinutes,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}

    public function isActive(): bool
    {
        return $this->endedAt === null;
    }
}
