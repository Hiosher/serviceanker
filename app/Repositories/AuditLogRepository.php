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
        ";

        $params = [];

        if ($filter->entityType !== null && $filter->entityType !== '') {
            $sql .= " AND al.`entity_type` = :entity_type";
            $params[':entity_type'] = $filter->entityType;
        }

        if ($filter->entityId !== null) {
            $sql .= " AND al.`entity_id` = :entity_id";
            $params[':entity_id'] = $filter->entityId;
        }

        if ($filter->action !== null && $filter->action !== '') {
            $sql .= " AND al.`action` = :action";
            $params[':action'] = $filter->action;
        }

        if ($filter->actorUserId !== null) {
            $sql .= " AND al.`actor_user_id` = :actor_user_id";
            $params[':actor_user_id'] = $filter->actorUserId;
        }

        $limit = max(1, min(500, $filter->limit));
        $offset = max(0, $filter->offset);
        $sql .= " ORDER BY al.`created_at` DESC, al.`id` DESC OFFSET {$offset} ROWS FETCH NEXT {$limit} ROWS ONLY";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $logs = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $logs[] = $this->hydrate($row);
        }

        return $logs;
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
            actorFullName: isset($row['actor_full_name']) ? (string) $row['actor_full_name'] : null,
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
