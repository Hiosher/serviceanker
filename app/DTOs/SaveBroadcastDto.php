<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\BroadcastSeverity;
use App\Enums\BroadcastStatus;
use DateTimeImmutable;

final readonly class SaveBroadcastDto
{
    public function __construct(
        public ?int $id,
        public ?int $serviceId,
        public string $title,
        public string $message,
        public BroadcastSeverity $severity,
        public BroadcastStatus $status,
        public DateTimeImmutable $startTime,
        public ?DateTimeImmutable $endTime,
        public bool $pauseSla,
        public bool $showBannerInPortal,
        public int $userId,
    ) {}
}
