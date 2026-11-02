<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class UserDeputy
{
    public function __construct(
        public int $id,
        public int $userId,
        public int $deputyUserId,
        public ?string $validFrom, // Y-m-d
        public ?string $validUntil, // Y-m-d
        public bool $isActive,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $userName = null,
        public ?string $deputyName = null,
        public ?string $userEmail = null,
        public ?string $deputyEmail = null,
    ) {}

    public function isCurrentlyValid(?DateTimeImmutable $reference = null): bool
    {
        if (!$this->isActive) {
            return false;
        }

        $today = ($reference ?? new DateTimeImmutable('now'))->format('Y-m-d');

        if ($this->validFrom !== null && $this->validFrom !== '' && $this->validFrom > $today) {
            return false;
        }

        if ($this->validUntil !== null && $this->validUntil !== '' && $this->validUntil < $today) {
            return false;
        }

        return true;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $userName = null;
        if (!empty($data['user_first_name']) || !empty($data['user_last_name'])) {
            $userName = trim(($data['user_first_name'] ?? '') . ' ' . ($data['user_last_name'] ?? ''));
        } elseif (!empty($data['user_name'])) {
            $userName = (string) $data['user_name'];
        }

        $deputyName = null;
        if (!empty($data['deputy_first_name']) || !empty($data['deputy_last_name'])) {
            $deputyName = trim(($data['deputy_first_name'] ?? '') . ' ' . ($data['deputy_last_name'] ?? ''));
        } elseif (!empty($data['deputy_name'])) {
            $deputyName = (string) $data['deputy_name'];
        }

        return new self(
            id:           (int) $data['id'],
            userId:       (int) $data['user_id'],
            deputyUserId: (int) $data['deputy_user_id'],
            validFrom:    isset($data['valid_from']) && $data['valid_from'] !== null ? (string) $data['valid_from'] : null,
            validUntil:   isset($data['valid_until']) && $data['valid_until'] !== null ? (string) $data['valid_until'] : null,
            isActive:     (bool) ($data['is_active'] ?? true),
            createdAt:    new DateTimeImmutable((string) $data['created_at']),
            updatedAt:    new DateTimeImmutable((string) $data['updated_at']),
            userName:     $userName,
            deputyName:   $deputyName,
            userEmail:    isset($data['user_email']) && $data['user_email'] !== null ? (string) $data['user_email'] : null,
            deputyEmail:  isset($data['deputy_email']) && $data['deputy_email'] !== null ? (string) $data['deputy_email'] : null,
        );
    }
}

