<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class ScimApiToken
{
    public function __construct(
        public int $id,
        public string $name,
        public string $tokenHash,
        public string $tokenPrefix,
        public bool $isActive,
        public ?DateTimeImmutable $expiresAt,
        public ?DateTimeImmutable $lastUsedAt,
        public int $createdByUserId,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $createdByName = null,
    ) {}

    public function isExpired(DateTimeImmutable $now): bool
    {
        return $this->expiresAt !== null && $this->expiresAt < $now;
    }

    public function isValid(DateTimeImmutable $now): bool
    {
        return $this->isActive && !$this->isExpired($now);
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $utc = new \DateTimeZone('UTC');
        return new self(
            id:              (int) $data['id'],
            name:            (string) $data['name'],
            tokenHash:       (string) $data['token_hash'],
            tokenPrefix:     (string) $data['token_prefix'],
            isActive:        (bool) ($data['is_active'] ?? true),
            expiresAt:       !empty($data['expires_at']) ? new DateTimeImmutable((string) $data['expires_at'], $utc) : null,
            lastUsedAt:      !empty($data['last_used_at']) ? new DateTimeImmutable((string) $data['last_used_at'], $utc) : null,
            createdByUserId: (int) ($data['created_by_user_id'] ?? 0),
            createdAt:       new DateTimeImmutable((string) ($data['created_at'] ?? 'now'), $utc),
            updatedAt:       new DateTimeImmutable((string) ($data['updated_at'] ?? 'now'), $utc),
            createdByName:   isset($data['created_by_name']) ? (string) $data['created_by_name'] : null,
        );
    }
}

