<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class MonitoringAlertDto
{
    /**
     * @param array<string, mixed>|null $rawPayload
     */
    public function __construct(
        public string $alertId,
        public string $title,
        public string $description,
        public string $severity = 'critical',
        public ?string $host = null,
        public ?string $ipAddress = null,
        public ?int $serviceCenterId = null,
        public string $status = 'problem',
        public ?array $rawPayload = null,
    ) {}
}
