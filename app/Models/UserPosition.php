<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class UserPosition
{
    public function __construct(
        public int $id,
        public int $userId,
        public int $positionId,
        public bool $isPrimary,
        public string $validFrom, // Y-m-d
        public ?string $validUntil, // Y-m-d
        public DateTimeImmutable $createdAt,
        public ?string $positionName = null,
        public ?string $positionCode = null,
        public ?string $userName = null,
        public ?string $department = null,
        public ?string $username = null,
        public ?bool $userIsActive = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $userName = null;
        if (!empty($data['first_name']) || !empty($data['last_name'])) {
            $userName = trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''));
        } elseif (!empty($data['user_name'])) {
            $userName = (string) $data['user_name'];
        }

        $username = null;
        if (isset($data['user_username']) && $data['user_username'] !== null) {
            $username = (string) $data['user_username'];
        } elseif (isset($data['username']) && $data['username'] !== null) {
            $username = (string) $data['username'];
        }

        $userIsActive = null;
        if (array_key_exists('user_is_active', $data) && $data['user_is_active'] !== null) {
            $userIsActive = (bool) $data['user_is_active'];
        }

        return new self(
            id: (int) $data['id'],
            userId: (int) $data['user_id'],
            positionId: (int) $data['position_id'],
            isPrimary: (bool) ($data['is_primary'] ?? true),
            validFrom: (string) $data['valid_from'],
            validUntil: isset($data['valid_until']) && $data['valid_until'] !== null ? (string) $data['valid_until'] : null,
            createdAt: new DateTimeImmutable((string) $data['created_at']),
            positionName: isset($data['position_name']) && $data['position_name'] !== null ? (string) $data['position_name'] : null,
            positionCode: isset($data['position_code']) && $data['position_code'] !== null ? (string) $data['position_code'] : null,
            userName: $userName,
            department: isset($data['department']) && $data['department'] !== null ? (string) $data['department'] : null,
            username: $username,
            userIsActive: $userIsActive,
        );
    }
}
