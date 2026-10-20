<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class OrgPosition
{
    public function __construct(
        public int $id,
        public string $name,
        public string $code,
        public ?string $description,
        public ?string $department,
        public ?int $supervisorPositionId,
        public bool $isActive,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $supervisorPositionName = null,
        public ?string $supervisorUserName = null,
        public ?int $assignedUsersCount = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        return new self(
            id: (int) $data['id'],
            name: (string) $data['name'],
            code: (string) $data['code'],
            description: isset($data['description']) && $data['description'] !== null ? (string) $data['description'] : null,
            department: isset($data['department']) && $data['department'] !== null ? (string) $data['department'] : null,
            supervisorPositionId: isset($data['supervisor_position_id']) && $data['supervisor_position_id'] !== null ? (int) $data['supervisor_position_id'] : null,
            isActive: (bool) ($data['is_active'] ?? true),
            createdAt: new DateTimeImmutable((string) $data['created_at']),
            updatedAt: new DateTimeImmutable((string) $data['updated_at']),
            supervisorPositionName: isset($data['supervisor_position_name']) && $data['supervisor_position_name'] !== null ? (string) $data['supervisor_position_name'] : null,
            supervisorUserName: isset($data['supervisor_user_name']) && $data['supervisor_user_name'] !== null ? (string) $data['supervisor_user_name'] : null,
            assignedUsersCount: isset($data['assigned_users_count']) ? (int) $data['assigned_users_count'] : null,
        );
    }
}
