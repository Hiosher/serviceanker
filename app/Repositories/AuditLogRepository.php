<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\AuditLogFilterDto;
use App\DTOs\RecordAuditLogDto;
use App\Models\AuditLog;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Append-Only Repository für den revisionssicheren Audit-Trail (Architekturregel 5).
 * WICHTIG: Dieses Repository darf NIEMALS update()- oder delete()-Methoden enthalten!
 */
class AuditLogRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function record(RecordAuditLogDto $dto): int
    {
        return $this->insert($dto, new DateTimeImmutable('now', $this->utc));
    }

    public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int
    {
        $actorUserId = ($dto->actorUserId !== null && $dto->actorUserId > 0) ? $dto->actorUserId : null;

        $stmt = $this->pdo->prepare("
            INSERT INTO `audit_logs` (
                `actor_user_id`,
                `entity_type`,
                `entity_id`,
                `action`,
                `old_values`,
                `new_values`,
                `ip_address`,
                `user_agent`,
                `created_at`
            ) VALUES (
                :actor_user_id,
                :entity_type,
                :entity_id,
                :action,
                :old_values,
                :new_values,
                :ip_address,
                :user_agent,
                :created_at
            )
        ");

        $stmt->execute([
            ':actor_user_id' => $actorUserId,
            ':entity_type'   => $dto->entityType,
            ':entity_id'     => $dto->entityId,
            ':action'        => $dto->action,
            ':old_values'    => $dto->oldValues !== null
                ? json_encode($dto->oldValues, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
                : null,
            ':new_values'    => $dto->newValues !== null
                ? json_encode($dto->newValues, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
                : null,
            ':ip_address'    => $dto->ipAddress,
            ':user_agent'    => $dto->userAgent !== null ? substr($dto->userAgent, 0, 255) : null,
            ':created_at'    => $createdAtUtc->setTimezone($this->utc)->format('Y-m-d H:i:s.v'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return list<AuditLog>
     */
    public function findByFilter(AuditLogFilterDto $filter): array
    {
        $where = $this->buildWhereClause($filter);

        $sql = "
            SELECT
                al.`id`,
                al.`actor_user_id`,
                u.`username` AS `actor_username`,
                CONCAT(u.`first_name`, ' ', u.`last_name`) AS `actor_full_name`,
                al.`entity_type`,
                al.`entity_id`,
                al.`action`,
                al.`old_values`,
                al.`new_values`,
                al.`ip_address`,
                al.`user_agent`,
                al.`created_at`
            FROM `audit_logs` al
            LEFT JOIN `users` u ON u.`id` = al.`actor_user_id`
            WHERE 1 = 1
            {$where['sql']}
        ";

        $limit = max(1, min(500, $filter->limit));
        $offset = max(0, $filter->offset);
        $sql .= " ORDER BY al.`created_at` DESC, al.`id` DESC OFFSET {$offset} ROWS FETCH NEXT {$limit} ROWS ONLY";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($where['params']);

        $logs = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $logs[] = $this->hydrate($row);
        }

        return $logs;
    }

    public function countByFilter(AuditLogFilterDto $filter): int
    {
        $where = $this->buildWhereClause($filter);
        $joinUsers = ($filter->searchQuery !== null && trim($filter->searchQuery) !== '')
            ? ' LEFT JOIN `users` u ON u.`id` = al.`actor_user_id`'
            : '';

        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM `audit_logs` al
            {$joinUsers}
            WHERE 1 = 1
            {$where['sql']}
        ");
        $stmt->execute($where['params']);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Liefert reale Evidence-Hub-Kennzahlen ohne DBMS-Dialekt-Lock-in (F-094).
     *
     * @return array{total: int, last_24h: int, unique_actors_30d: int, oldest_at: ?string}
     */
    public function getSummaryStats(?DateTimeImmutable $nowUtc = null): array
    {
        $now = ($nowUtc ?? new DateTimeImmutable('now', $this->utc))->setTimezone($this->utc);
        $since24h = $now->modify('-24 hours')->format('Y-m-d H:i:s');
        $since30d = $now->modify('-30 days')->format('Y-m-d H:i:s');

        $total = $this->countAll();

        $stmt24 = $this->pdo->prepare("SELECT COUNT(*) FROM `audit_logs` WHERE `created_at` >= :since_24h");
        $stmt24->execute([':since_24h' => $since24h]);
        $last24h = (int) $stmt24->fetchColumn();

        $stmtActors = $this->pdo->prepare("
            SELECT COUNT(DISTINCT `actor_user_id`)
            FROM `audit_logs`
            WHERE `actor_user_id` IS NOT NULL AND `created_at` >= :since_30d
        ");
        $stmtActors->execute([':since_30d' => $since30d]);
        $uniqueActors30d = (int) $stmtActors->fetchColumn();

        $oldestRaw = $this->pdo->query("SELECT MIN(`created_at`) FROM `audit_logs`")->fetchColumn();
        $oldestAt = (is_string($oldestRaw) && trim($oldestRaw) !== '') ? trim($oldestRaw) : null;

        return [
            'total'             => $total,
            'last_24h'          => $last24h,
            'unique_actors_30d' => $uniqueActors30d,
            'oldest_at'         => $oldestAt,
        ];
    }

    /**
     * @return array{sql: string, params: array<string, mixed>}
     */
    private function buildWhereClause(AuditLogFilterDto $filter): array
    {
        $sql = '';
        $params = [];

        if ($filter->entityType !== null && $filter->entityType !== '') {
            $sql .= " AND al.`entity_type` = :entity_type";
            $params[':entity_type'] = $filter->entityType;
        }

        if ($filter->entityId !== null && $filter->entityId > 0) {
            $sql .= " AND al.`entity_id` = :entity_id";
            $params[':entity_id'] = $filter->entityId;
        }

        if ($filter->action !== null && $filter->action !== '') {
            $sql .= " AND al.`action` = :action";
            $params[':action'] = $filter->action;
        }

        if ($filter->actorUserId !== null && $filter->actorUserId > 0) {
            $sql .= " AND al.`actor_user_id` = :actor_user_id";
            $params[':actor_user_id'] = $filter->actorUserId;
        }

        if ($filter->dateFrom !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($filter->dateFrom)) === 1) {
            $sql .= " AND al.`created_at` >= :date_from";
            $params[':date_from'] = trim($filter->dateFrom) . ' 00:00:00';
        }

        if ($filter->dateTo !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($filter->dateTo)) === 1) {
            $sql .= " AND al.`created_at` <= :date_to";
            $params[':date_to'] = trim($filter->dateTo) . ' 23:59:59.999';
        }

        if ($filter->searchQuery !== null && trim($filter->searchQuery) !== '') {
            $rawQ = trim($filter->searchQuery);
            $lowerQ = function_exists('mb_strtolower') ? mb_strtolower($rawQ, 'UTF-8') : strtolower($rawQ);
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $lowerQ);
            $like = '%' . $escaped . '%';
            $sql .= " AND ("
                . "LOWER(al.`entity_type`) LIKE :sq1 ESCAPE '!'"
                . " OR LOWER(al.`action`) LIKE :sq2 ESCAPE '!'"
                . " OR LOWER(COALESCE(CAST(al.`old_values` AS CHAR), '')) LIKE :sq3 ESCAPE '!'"
                . " OR LOWER(COALESCE(CAST(al.`new_values` AS CHAR), '')) LIKE :sq4 ESCAPE '!'"
                . " OR LOWER(COALESCE(u.`username`, '')) LIKE :sq5 ESCAPE '!'"
                . " OR LOWER(COALESCE(u.`first_name`, '')) LIKE :sq6 ESCAPE '!'"
                . " OR LOWER(COALESCE(u.`last_name`, '')) LIKE :sq7 ESCAPE '!'"
                . ")";
            $params[':sq1'] = $like;
            $params[':sq2'] = $like;
            $params[':sq3'] = $like;
            $params[':sq4'] = $like;
            $params[':sq5'] = $like;
            $params[':sq6'] = $like;
            $params[':sq7'] = $like;
        }

        return ['sql' => $sql, 'params' => $params];
    }

    /**
     * @return list<string>
     */
    public function findDistinctEntityTypes(): array
    {
        $stmt = $this->pdo->query("SELECT DISTINCT `entity_type` FROM `audit_logs` ORDER BY `entity_type` ASC");
        /** @var list<string> */
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * @return list<string>
     */
    public function findDistinctActions(): array
    {
        $stmt = $this->pdo->query("SELECT DISTINCT `action` FROM `audit_logs` ORDER BY `action` ASC");
        /** @var list<string> */
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function countAll(): int
    {
        return (int) $this->pdo->query("SELECT COUNT(*) FROM `audit_logs`")->fetchColumn();
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): AuditLog
    {
        $oldValues = isset($row['old_values']) && is_string($row['old_values']) && $row['old_values'] !== ''
            ? json_decode($row['old_values'], true)
            : null;

        $newValues = isset($row['new_values']) && is_string($row['new_values']) && $row['new_values'] !== ''
            ? json_decode($row['new_values'], true)
            : null;

        return new AuditLog(
            id:            (int) $row['id'],
            actorUserId:   isset($row['actor_user_id']) ? (int) $row['actor_user_id'] : null,
            actorUsername: isset($row['actor_username']) ? (string) $row['actor_username'] : null,
            actorFullName: isset($row['actor_full_name']) && trim((string) $row['actor_full_name']) !== ''
                ? trim((string) $row['actor_full_name'])
                : null,
            entityType:    (string) $row['entity_type'],
            entityId:      (int) $row['entity_id'],
            action:        (string) $row['action'],
            oldValues:     is_array($oldValues) ? $oldValues : null,
            newValues:     is_array($newValues) ? $newValues : null,
            ipAddress:     isset($row['ip_address']) ? (string) $row['ip_address'] : null,
            userAgent:     isset($row['user_agent']) ? (string) $row['user_agent'] : null,
            createdAt:     new DateTimeImmutable((string) $row['created_at'], $this->utc),
        );
    }
}
