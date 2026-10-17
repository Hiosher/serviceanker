<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\MonitoringApiToken;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class MonitoringTokenRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function findById(int $id): ?MonitoringApiToken
    {
        $stmt = $this->pdo->prepare("
            SELECT mat.*, sc.name AS service_center_name
            FROM `monitoring_api_tokens` mat
            LEFT JOIN `service_centers` sc ON sc.id = mat.default_service_center_id
            WHERE mat.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? MonitoringApiToken::fromDatabaseRow($row) : null;
    }

    public function findByTokenHash(string $hash): ?MonitoringApiToken
    {
        $stmt = $this->pdo->prepare("
            SELECT mat.*, sc.name AS service_center_name
            FROM `monitoring_api_tokens` mat
            LEFT JOIN `service_centers` sc ON sc.id = mat.default_service_center_id
            WHERE mat.token_hash = :hash
            LIMIT 1
        ");
        $stmt->execute([':hash' => $hash]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? MonitoringApiToken::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<MonitoringApiToken>
     */
    public function findAll(): array
    {
        $stmt = $this->pdo->query("
            SELECT mat.*, sc.name AS service_center_name
            FROM `monitoring_api_tokens` mat
            LEFT JOIN `service_centers` sc ON sc.id = mat.default_service_center_id
            ORDER BY mat.id DESC
        ");

        $list = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $list[] = MonitoringApiToken::fromDatabaseRow($row);
        }

        return $list;
    }

    public function insert(
        string $name,
        string $tokenHash,
        ?int $defaultServiceCenterId,
        bool $isActive,
        DateTimeImmutable $nowUtc,
    ): int {
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO `monitoring_api_tokens` (
                `name`,
                `token_hash`,
                `default_service_center_id`,
                `is_active`,
                `created_at`
            ) VALUES (
                :name,
                :hash,
                :sc_id,
                :is_active,
                :created_at
            )
        ");
        $stmt->execute([
            ':name'       => $name,
            ':hash'       => $tokenHash,
            ':sc_id'      => $defaultServiceCenterId,
            ':is_active'  => $isActive ? 1 : 0,
            ':created_at' => $timestamp,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateLastUsed(int $id, DateTimeImmutable $usedAt): void
    {
        $timestamp = $usedAt->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `monitoring_api_tokens`
            SET `last_used_at` = :last_used
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'        => $id,
            ':last_used' => $timestamp,
        ]);
    }

    public function toggle(int $id, bool $isActive): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `monitoring_api_tokens`
            SET `is_active` = :is_active
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'        => $id,
            ':is_active' => $isActive ? 1 : 0,
        ]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM `monitoring_api_tokens` WHERE `id` = :id");
        $stmt->execute([':id' => $id]);
    }
}
