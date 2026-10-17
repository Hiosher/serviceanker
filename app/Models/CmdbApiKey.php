<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class CmdbApiKey
{
    /**
     * @param list<string>|null $allowedCiTypes
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $apiKeyHash,
        public ?array $allowedCiTypes,
        public bool $isActive,
        public ?DateTimeImmutable $lastUsedAt,
        public DateTimeImmutable $createdAt,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $allowed = null;
        if (!empty($data['allowed_ci_types'])) {
            $allowed = is_string($data['allowed_ci_types'])
                ? json_decode($data['allowed_ci_types'], true)
                : $data['allowed_ci_types'];
        }

        $lastUsed = null;
        if (!empty($data['last_used_at'])) {
            $lastUsed = new DateTimeImmutable((string) $data['last_used_at']);
        }

        return new self(
            id:             (int) $data['id'],
            name:           (string) $data['name'],
            apiKeyHash:     (string) $data['api_key_hash'],
            allowedCiTypes: is_array($allowed) ? array_values($allowed) : null,
            isActive:       (bool) ($data['is_active'] ?? true),
            lastUsedAt:     $lastUsed,
            createdAt:      new DateTimeImmutable((string) ($data['created_at'] ?? 'now')),
        );
    }
}
