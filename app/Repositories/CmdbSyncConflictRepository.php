<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\CmdbConflictStatus;
use App\Models\CmdbSyncConflict;
use PDO;

class CmdbSyncConflictRepository
{
    public function __construct(
        protected PDO $pdo,
    ) {}

    /**
     * @param array<string, mixed> $localPayload
     * @param array<string, mixed> $remotePayload
     */
    public function createConflict(
        int $ciId,
        array $localPayload,
        array $remotePayload,
        ?int $queueId = null,
        string $type = 'attribute_mismatch'
    ): int {
        $nowUtc = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            INSERT INTO `cmdb_sync_conflicts` (
                `queue_id`, `ci_id`, `conflict_type`,
                `local_payload_json`, `remote_payload_json`,
                `status`, `created_at`
            ) VALUES (
                :queue_id, :ci_id, :conflict_type,
                :local_payload_json, :remote_payload_json,
                'open', :created_at
            )
        ");

        $stmt->execute([
            'queue_id'            => $queueId,
            'ci_id'               => $ciId,
            'conflict_type'       => $type,
            'local_payload_json'  => json_encode($localPayload),
            'remote_payload_json' => json_encode($remotePayload),
            'created_at'          => $nowUtc,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function findById(int $id): ?CmdbSyncConflict
    {
        $stmt = $this->pdo->prepare("
            SELECT cf.*, ci.name AS ci_name, ci.ci_number,
                   CONCAT(u.first_name, ' ', u.last_name) AS resolver_name
            FROM `cmdb_sync_conflicts` cf
            JOIN `configuration_items` ci ON cf.ci_id = ci.id
            LEFT JOIN `users` u ON cf.resolved_by = u.id
            WHERE cf.id = :id
            LIMIT 1
        ");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? CmdbSyncConflict::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<CmdbSyncConflict>
     */
    public function findOpen(int $limit = 50): array
    {
        $stmt = $this->pdo->prepare("
            SELECT cf.*, ci.name AS ci_name, ci.ci_number,
                   CONCAT(u.first_name, ' ', u.last_name) AS resolver_name
            FROM `cmdb_sync_conflicts` cf
            JOIN `configuration_items` ci ON cf.ci_id = ci.id
            LEFT JOIN `users` u ON cf.resolved_by = u.id
            WHERE cf.status = 'open'
            ORDER BY cf.created_at DESC
            LIMIT :limit
        ");
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $conflicts = [];
        foreach ($rows as $row) {
            $conflicts[] = CmdbSyncConflict::fromDatabaseRow($row);
        }

        return $conflicts;
    }

    public function resolve(int $id, CmdbConflictStatus $status, int $resolvedBy, ?string $notes = null): bool
    {
        $nowUtc = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `cmdb_sync_conflicts`
            SET `status` = :status,
                `resolved_by` = :resolved_by,
                `resolution_notes` = :notes,
                `resolved_at` = :resolved_at
            WHERE `id` = :id
        ");

        return $stmt->execute([
            'status'      => $status->value,
            'resolved_by' => $resolvedBy,
            'notes'       => $notes,
            'resolved_at' => $nowUtc,
            'id'          => $id,
        ]);
    }

    public function countOpen(): int
    {
        $stmt = $this->pdo->query("SELECT COUNT(*) FROM `cmdb_sync_conflicts` WHERE `status` = 'open'");
        return (int) $stmt->fetchColumn();
    }
}

