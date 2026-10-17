<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ServiceHealthStatus;

final readonly class SaveMonitoredServiceDto
{
    public function __construct(
        public ?int $id,
        public int $serviceCenterId,
        public string $name,
        public ?string $description,
        public ServiceHealthStatus $currentStatus,
        public ?int $ciId = null,
        public int $displayOrder = 10,
        public bool $isVisiblePublic = true,
    ) {}
}
