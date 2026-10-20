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
        );
    }
}
