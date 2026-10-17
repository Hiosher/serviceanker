<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ServiceHealthStatus;
use DateTimeImmutable;

final readonly class MonitoredService
{
    public function __construct(
        public int $id,
        public int $serviceCenterId,
        public string $name,
        public ?string $description,
        public ServiceHealthStatus $currentStatus,
        public ?int $ciId,
        public int $displayOrder,
        public bool $isVisiblePublic,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $serviceCenterName = null,
        public ?string $ciName = null,
        public ?string $ciNumber = null,
    ) {}

    public function isOperational(): bool
    {
        return $this->currentStatus->isOperational();
    }

    public function isOutage(): bool
    {
        return $this->currentStatus->isOutage();
    }

    public function isMaintenance(): bool
    {
        return $this->currentStatus->isMaintenance();
    }
}
