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
     * @param list<string>|null $allowedEndpoints
     * @param list<string>|null $allowedLocations
     * @param list<string>|null $allowedCiNumberPrefixes
     */
    public function insert(
        string $name,
        string $apiKeyHash,
        ?array $allowedCiTypes,
        bool $isActive,
        ?array $allowedEndpoints = null,
        ?array $allowedLocations = null,
        ?array $allowedCiNumberPrefixes = null,
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO `cmdb_api_keys`
                (`name`, `api_key_hash`, `allowed_ci_types`, `allowed_endpoints`, `allowed_locations`, `allowed_ci_number_prefixes`, `is_active`, `created_at`)
            VALUES
                (:name, :hash, :allowed, :allowed_endpoints, :allowed_locations, :allowed_prefixes, :is_active, :created_at)
        ");
        $stmt->execute([
            ':name'              => $name,
            ':hash'              => $apiKeyHash,
            ':allowed'           => $allowedCiTypes !== null ? json_encode(array_values($allowedCiTypes), JSON_THROW_ON_ERROR) : null,
            ':allowed_endpoints' => $allowedEndpoints !== null ? json_encode(array_values($allowedEndpoints), JSON_THROW_ON_ERROR) : null,
            ':allowed_locations' => $allowedLocations !== null ? json_encode(array_values($allowedLocations), JSON_THROW_ON_ERROR) : null,
            ':allowed_prefixes'  => $allowedCiNumberPrefixes !== null ? json_encode(array_values($allowedCiNumberPrefixes), JSON_THROW_ON_ERROR) : null,
            ':is_active'         => $isActive ? 1 : 0,
            ':created_at'        => gmdate('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param list<string>|null $allowedCiTypes
     * @param list<string>|null $allowedEndpoints
     * @param list<string>|null $allowedLocations
     * @param list<string>|null $allowedCiNumberPrefixes
     */
    public function update(
        int $id,
        string $name,
        ?array $allowedCiTypes,
        bool $isActive,
        ?array $allowedEndpoints = null,
        ?array $allowedLocations = null,
        ?array $allowedCiNumberPrefixes = null,
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE `cmdb_api_keys`
            SET `name` = :name,
                `allowed_ci_types` = :allowed,
                `allowed_endpoints` = :allowed_endpoints,
                `allowed_locations` = :allowed_locations,
                `allowed_ci_number_prefixes` = :allowed_prefixes,
                `is_active` = :is_active
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'                => $id,
            ':name'              => $name,
            ':allowed'           => $allowedCiTypes !== null ? json_encode(array_values($allowedCiTypes), JSON_THROW_ON_ERROR) : null,
            ':allowed_endpoints' => $allowedEndpoints !== null ? json_encode(array_values($allowedEndpoints), JSON_THROW_ON_ERROR) : null,
            ':allowed_locations' => $allowedLocations !== null ? json_encode(array_values($allowedLocations), JSON_THROW_ON_ERROR) : null,
            ':allowed_prefixes'  => $allowedCiNumberPrefixes !== null ? json_encode(array_values($allowedCiNumberPrefixes), JSON_THROW_ON_ERROR) : null,
            ':is_active'         => $isActive ? 1 : 0,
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
