<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\CmdbApiKey;
use DateTimeImmutable;
use PDO;

class CmdbApiKeyRepository
{
    public function __construct(
        private PDO $pdo,
    ) {}

    public function findById(int $id): ?CmdbApiKey
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM `cmdb_api_keys`
            WHERE `id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? CmdbApiKey::fromDatabaseRow($row) : null;
    }

    public function findByKeyHash(string $hash): ?CmdbApiKey
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM `cmdb_api_keys`
            WHERE `api_key_hash` = :hash
            LIMIT 1
        ");
        $stmt->execute([':hash' => $hash]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? CmdbApiKey::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<CmdbApiKey>
     */
    public function findAll(): array
    {
        $stmt = $this->pdo->query("
            SELECT * FROM `cmdb_api_keys`
            ORDER BY `created_at` DESC
        ");

        $keys = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $keys[] = CmdbApiKey::fromDatabaseRow($row);
        }

        return $keys;
    }

    /**
     * @param list<string>|null $allowedCiTypes
     */
    public function insert(string $name, string $apiKeyHash, ?array $allowedCiTypes, bool $isActive): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO `cmdb_api_keys`
                (`name`, `api_key_hash`, `allowed_ci_types`, `is_active`, `created_at`)
            VALUES
                (:name, :hash, :allowed, :is_active, UTC_TIMESTAMP())
        ");
        $stmt->execute([
            ':name'      => $name,
            ':hash'      => $apiKeyHash,
            ':allowed'   => $allowedCiTypes !== null ? json_encode($allowedCiTypes, JSON_THROW_ON_ERROR) : null,
            ':is_active' => $isActive ? 1 : 0,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param list<string>|null $allowedCiTypes
     */
    public function update(int $id, string $name, ?array $allowedCiTypes, bool $isActive): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `cmdb_api_keys`
            SET `name` = :name,
                `allowed_ci_types` = :allowed,
                `is_active` = :is_active
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'        => $id,
            ':name'      => $name,
            ':allowed'   => $allowedCiTypes !== null ? json_encode($allowedCiTypes, JSON_THROW_ON_ERROR) : null,
            ':is_active' => $isActive ? 1 : 0,
        ]);
    }

    public function updateLastUsed(int $id, DateTimeImmutable $usedAt): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `cmdb_api_keys`
            SET `last_used_at` = :last_used
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'        => $id,
            ':last_used' => $usedAt->format('Y-m-d H:i:s'),
        ]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM `cmdb_api_keys` WHERE `id` = :id");
        $stmt->execute([':id' => $id]);
    }
}
