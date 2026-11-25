<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\CmdbQueueStatus;
use App\Models\CmdbSyncQueueItem;
use PDO;

class CmdbSyncQueueRepository
{
    public function __construct(
        protected PDO $pdo,
    ) {}

    /**
     * @param array<string, mixed> $payload
     */
    public function enqueue(
        int $connectorId,
        int $ciId,
        string $direction,
        string $operation,
        array $payload,
        int $delaySeconds = 0
    ): int {
        $utc = new \DateTimeZone('UTC');
        $now = new \DateTimeImmutable('now', $utc);
        $delaySeconds = max(0, $delaySeconds);
        $nowStr = $now->format('Y-m-d H:i:s');
        $scheduledStr = $now->modify("+{$delaySeconds} seconds")->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO `cmdb_sync_queue` (
                `connector_id`, `ci_id`, `direction`, `operation`, `payload_json`,
                `status`, `retry_count`, `max_retries`, `scheduled_at`, `created_at`
            ) VALUES (
                :connector_id, :ci_id, :direction, :operation, :payload_json,
                :status, 0, 5, :scheduled_at, :created_at
            )
        ");

        $stmt->execute([
            'connector_id' => $connectorId,
            'ci_id'        => $ciId,
            'direction'    => $direction,
            'operation'    => $operation,
            'payload_json' => json_encode($payload),
            'status'       => CmdbQueueStatus::PENDING->value,
            'scheduled_at' => $scheduledStr,
            'created_at'   => $nowStr,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return list<CmdbSyncQueueItem>
     */
    public function fetchPending(int $limit = 50): array
    {
        $limit = max(1, min(500, $limit));
        $nowStr = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            SELECT q.*, c.name AS connector_name, ci.name AS ci_name, ci.ci_number
            FROM `cmdb_sync_queue` q
            JOIN `cmdb_external_connectors` c ON q.connector_id = c.id
            JOIN `configuration_items` ci ON q.ci_id = ci.id
            WHERE q.status = 'pending' AND q.scheduled_at <= :now
            ORDER BY q.scheduled_at ASC
            LIMIT :limit
        ");
        $stmt->bindValue(':now', $nowStr);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $items = [];
        foreach ($rows as $row) {
            $items[] = CmdbSyncQueueItem::fromDatabaseRow($row);
        }

        return $items;
    }

    public function findById(int $id): ?CmdbSyncQueueItem
    {
        $stmt = $this->pdo->prepare("
            SELECT q.*, c.name AS connector_name, ci.name AS ci_name, ci.ci_number
            FROM `cmdb_sync_queue` q
            LEFT JOIN `cmdb_external_connectors` c ON q.connector_id = c.id
            LEFT JOIN `configuration_items` ci ON q.ci_id = ci.id
            WHERE q.id = :id
            LIMIT 1
        ");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? CmdbSyncQueueItem::fromDatabaseRow($row) : null;
    }

    public function markProcessing(int $id): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE `cmdb_sync_queue`
            SET `status` = 'processing'
            WHERE `id` = :id
        ");
        return $stmt->execute(['id' => $id]);
    }

    public function markCompleted(int $id): bool
    {
        $nowStr = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `cmdb_sync_queue`
            SET `status` = 'completed', `processed_at` = :processed_at
            WHERE `id` = :id
        ");
        return $stmt->execute(['processed_at' => $nowStr, 'id' => $id]);
    }

    public function markFailed(int $id, string $error, int $retryAfterSeconds = 60): bool
    {
        $retryAfterSeconds = max(0, $retryAfterSeconds);
        $scheduledStr = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->modify("+{$retryAfterSeconds} seconds")
            ->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `cmdb_sync_queue`
            SET `retry_count` = `retry_count` + 1,
                `last_error` = :error,
                `status` = CASE WHEN `retry_count` + 1 >= `max_retries` THEN 'failed' ELSE 'pending' END,
                `scheduled_at` = :scheduled_at
            WHERE `id` = :id
        ");
        return $stmt->execute([
            'error'        => $error,
            'scheduled_at' => $scheduledStr,
            'id'           => $id,
        ]);
    }

    public function markConflict(int $id, string $error): bool
    {
        $nowStr = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `cmdb_sync_queue`
            SET `status` = 'conflict',
                `last_error` = :error,
                `processed_at` = :processed_at
            WHERE `id` = :id
        ");
        return $stmt->execute([
            'error'        => $error,
            'processed_at' => $nowStr,
            'id'           => $id,
        ]);
    }

    public function countPending(): int
    {
        $stmt = $this->pdo->query("SELECT COUNT(*) FROM `cmdb_sync_queue` WHERE `status` = 'pending'");
        return (int) $stmt->fetchColumn();
    }
}

