<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class ScimGroupMapping
{
    public function __construct(
        public int $id,
        public string $scimGroupName,
        public int $targetRoleId,
        public ?int $targetServiceCenterId,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $roleName = null,
        public ?string $roleSlug = null,
        public ?string $serviceCenterName = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        return new self(
            id:                    (int) $data['id'],
            scimGroupName:         (string) $data['scim_group_name'],
            targetRoleId:          (int) $data['target_role_id'],
            targetServiceCenterId: isset($data['target_service_center_id']) && $data['target_service_center_id'] !== null ? (int) $data['target_service_center_id'] : null,
            createdAt:             new DateTimeImmutable((string) ($data['created_at'] ?? 'now')),
            updatedAt:             new DateTimeImmutable((string) ($data['updated_at'] ?? 'now')),
            roleName:              isset($data['role_name']) ? (string) $data['role_name'] : null,
            roleSlug:              isset($data['role_slug']) ? (string) $data['role_slug'] : null,
            serviceCenterName:     isset($data['service_center_name']) ? (string) $data['service_center_name'] : null,
        );
    }
}

