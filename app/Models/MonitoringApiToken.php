<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class MonitoringApiToken
{
    public function __construct(
        public int $id,
        public string $name,
        public string $tokenHash,
        public ?int $defaultServiceCenterId,
        public bool $isActive,
        public ?DateTimeImmutable $lastUsedAt,
        public DateTimeImmutable $createdAt,
        public ?string $serviceCenterName = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        return new self(
            id:                     (int) $data['id'],
            name:                   (string) $data['name'],
            tokenHash:              (string) $data['token_hash'],
            defaultServiceCenterId: isset($data['default_service_center_id']) ? (int) $data['default_service_center_id'] : null,
            isActive:               (bool) ($data['is_active'] ?? true),
            lastUsedAt:             !empty($data['last_used_at']) ? new DateTimeImmutable((string) $data['last_used_at']) : null,
            createdAt:              new DateTimeImmutable((string) ($data['created_at'] ?? 'now')),
            serviceCenterName:      isset($data['service_center_name']) ? (string) $data['service_center_name'] : null,
        );
    }
}
