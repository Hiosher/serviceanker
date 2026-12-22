<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\IrmProvisioningType;
use App\Enums\IrmRiskLevel;
use DateTimeImmutable;

final readonly class IrmEntitlement
{
    public function __construct(
        public int $id,
        public int $ciId,
        public string $name,
        public string $identifier,
        public ?string $description,
        public IrmRiskLevel $riskLevel,
        public bool $isAutoProvisionable,
        public IrmProvisioningType $provisioningType,
        public ?string $provisioningTarget,
        public bool $isActive,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $ciName = null,
        public ?int $assignedPositionsCount = null,
        public ?int $activeUsersCount = null,
        public ?int $provisioningConnectorId = null,
        public ?string $provisioningConnectorName = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        return new self(
            id: (int) $data['id'],
            ciId: (int) $data['ci_id'],
            name: (string) $data['name'],
            identifier: (string) $data['identifier'],
            description: isset($data['description']) && $data['description'] !== null ? (string) $data['description'] : null,
            riskLevel: IrmRiskLevel::from((string) ($data['risk_level'] ?? 'low')),
            isAutoProvisionable: (bool) ($data['is_auto_provisionable'] ?? false),
            provisioningType: IrmProvisioningType::from((string) ($data['provisioning_type'] ?? 'manual_ticket')),
            provisioningTarget: isset($data['provisioning_target']) && $data['provisioning_target'] !== null ? (string) $data['provisioning_target'] : null,
            isActive: (bool) ($data['is_active'] ?? true),
            createdAt: new DateTimeImmutable((string) $data['created_at']),
            updatedAt: new DateTimeImmutable((string) $data['updated_at']),
            ciName: isset($data['ci_name']) && $data['ci_name'] !== null ? (string) $data['ci_name'] : null,
            assignedPositionsCount: isset($data['assigned_positions_count']) ? (int) $data['assigned_positions_count'] : null,
            activeUsersCount: isset($data['active_users_count']) ? (int) $data['active_users_count'] : null,
            provisioningConnectorId: isset($data['provisioning_connector_id']) && $data['provisioning_connector_id'] !== null && (int) $data['provisioning_connector_id'] > 0
                ? (int) $data['provisioning_connector_id']
                : null,
            provisioningConnectorName: isset($data['provisioning_connector_name']) && $data['provisioning_connector_name'] !== null
                ? (string) $data['provisioning_connector_name']
                : null,
        );
    }
}
