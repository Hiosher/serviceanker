<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\Scim\CreateScimTokenDto;
use App\Models\ScimApiToken;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class ScimTokenRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function create(CreateScimTokenDto $dto, string $tokenHash, string $tokenPrefix): ScimApiToken
    {
        $now = (new DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s');
        $expiresAt = $dto->expiresAt?->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO `scim_api_tokens` (
                `name`, `token_hash`, `token_prefix`, `is_active`, `expires_at`,
                `created_by_user_id`, `created_at`, `updated_at`
            ) VALUES (
                :name, :token_hash, :token_prefix, 1, :expires_at,
                :created_by_user_id, :created_at, :updated_at
            )
        ");

        $stmt->execute([
            ':name'               => $dto->name,
            ':token_hash'         => $tokenHash,
            ':token_prefix'       => $tokenPrefix,
            ':expires_at'         => $expiresAt,
            ':created_by_user_id' => $dto->actorUserId,
            ':created_at'         => $now,
            ':updated_at'         => $now,
        ]);

        $id = (int) $this->pdo->lastInsertId();
        return $this->findById($id) ?? new ScimApiToken(
            id:              $id,
            name:            $dto->name,
            tokenHash:       $tokenHash,
            tokenPrefix:     $tokenPrefix,
            isActive:        true,
            expiresAt:       $dto->expiresAt,
            lastUsedAt:      null,
            createdByUserId: $dto->actorUserId,
            createdAt:       new DateTimeImmutable($now, $this->utc),
            updatedAt:       new DateTimeImmutable($now, $this->utc),
        );
    }

    public function findById(int $id): ?ScimApiToken
    {
        $stmt = $this->pdo->prepare("
            SELECT t.*, u.`username` AS `created_by_name`
            FROM `scim_api_tokens` t
            LEFT JOIN `users` u ON u.`id` = t.`created_by_user_id`
            WHERE t.`id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? ScimApiToken::fromDatabaseRow($row) : null;
    }

    public function findByTokenHash(string $hash): ?ScimApiToken
    {
        $stmt = $this->pdo->prepare("
            SELECT t.*, u.`username` AS `created_by_name`
            FROM `scim_api_tokens` t
            LEFT JOIN `users` u ON u.`id` = t.`created_by_user_id`
            WHERE t.`token_hash` = :hash
            LIMIT 1
        ");
        $stmt->execute([':hash' => $hash]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? ScimApiToken::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<ScimApiToken>
     */
    public function findAll(): array
    {
        $stmt = $this->pdo->query("
            SELECT t.*, u.`username` AS `created_by_name`
            FROM `scim_api_tokens` t
            LEFT JOIN `users` u ON u.`id` = t.`created_by_user_id`
            ORDER BY t.`id` DESC
        ");

        $tokens = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $tokens[] = ScimApiToken::fromDatabaseRow($row);
        }

        return $tokens;
    }

    public function revoke(int $id): void
    {
        $now = (new DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `scim_api_tokens`
            SET `is_active` = 0, `updated_at` = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'         => $id,
            ':updated_at' => $now,
        ]);
    }

    public function recordUsage(int $id, DateTimeImmutable $usedAt): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `scim_api_tokens`
            SET `last_used_at` = :last_used_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'           => $id,
            ':last_used_at' => $usedAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }
}

