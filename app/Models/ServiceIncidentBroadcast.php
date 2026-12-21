<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\BroadcastSeverity;
use App\Enums\BroadcastStatus;
use DateTimeImmutable;

final readonly class ServiceIncidentBroadcast
{
    public function __construct(
        public int $id,
        public ?int $serviceId,
        public string $title,
        public string $message,
        public BroadcastSeverity $severity,
        public BroadcastStatus $status,
        public DateTimeImmutable $startTime,
        public ?DateTimeImmutable $endTime,
        public bool $pauseSla,
        public bool $showBannerInPortal,
        public int $createdByUserId,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $serviceName = null,
        public ?string $createdByName = null,
        public int $subscriberCount = 0,
        public int $linkedTicketCount = 0,
        public bool $isPublic = true,
    ) {}

    public function isActive(): bool
    {
        return $this->status->isActive();
    }

    public function isResolved(): bool
    {
        return $this->status === BroadcastStatus::RESOLVED;
    }

    public function isScheduled(): bool
    {
        return $this->status === BroadcastStatus::SCHEDULED;
    }

    public function isOngoingAt(DateTimeImmutable $dateTime): bool
    {
        if ($dateTime < $this->startTime) {
            return false;
        }

        if ($this->endTime !== null && $dateTime >= $this->endTime) {
            return false;
        }

        return $this->isActive();
    }
}
