<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\MajorIncidentEventType;
use App\Models\MajorIncidentTimelineEntry;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class MajorIncidentTimelineRepository
{
    private DateTimeZone $utc;

    public function __construct(
        protected PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    /**
     * @return list<MajorIncidentTimelineEntry>
     */
    public function findByIncidentId(int $majorIncidentId, bool $pinnedOnly = false, string $sort = 'pinned_first'): array
    {
        $sql = "
            SELECT mit.*,
                   CONCAT(u.first_name, ' ', u.last_name) AS user_name,
                   u.email AS user_email
            FROM `major_incident_timeline` mit
            INNER JOIN `users` u ON u.id = mit.user_id
            WHERE mit.`major_incident_id` = :mi_id
        ";

        if ($pinnedOnly) {
            $sql .= " AND mit.`is_pinned` = 1 ";
        }

        $orderClause = match ($sort) {
            'desc' => " ORDER BY mit.`created_at` DESC, mit.`id` DESC ",
            'asc'  => " ORDER BY mit.`created_at` ASC, mit.`id` ASC ",
            default => " ORDER BY mit.`is_pinned` DESC, mit.`created_at` DESC, mit.`id` DESC ",
        };
        $sql .= $orderClause;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':mi_id' => $majorIncidentId]);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = MajorIncidentTimelineEntry::fromDatabaseRow($row);
        }
        return $results;
    }

    public function findEntryById(int $entryId): ?MajorIncidentTimelineEntry
    {
        $stmt = $this->pdo->prepare("
            SELECT mit.*,
                   CONCAT(u.first_name, ' ', u.last_name) AS user_name,
                   u.email AS user_email
            FROM `major_incident_timeline` mit
            INNER JOIN `users` u ON u.id = mit.user_id
            WHERE mit.`id` = :id
            LIMIT 1
        ");

        $stmt->execute([':id' => $entryId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? MajorIncidentTimelineEntry::fromDatabaseRow($row) : null;
    }

    public function insertEntry(
        int $majorIncidentId,
        int $userId,
        MajorIncidentEventType $eventType,
        string $message,
        bool $isPinned,
        DateTimeImmutable $now
    ): int {
        $nowStr = $now->setTimezone($this->utc)->format('Y-m-d H:i:s.u');
        // If microsecond formatting produces .u, trim to 3 places or keep
        // MySQL TIMESTAMP(3) supports 3 decimal digits
        $nowStr = substr($nowStr, 0, 23);

        $stmt = $this->pdo->prepare("
            INSERT INTO `major_incident_timeline` (
                `major_incident_id`,
                `user_id`,
                `event_type`,
                `message`,
                `is_pinned`,
                `created_at`
            ) VALUES (
                :major_incident_id,
                :user_id,
                :event_type,
                :message,
                :is_pinned,
                :created_at
            )
        ");

        $stmt->execute([
            ':major_incident_id' => $majorIncidentId,
            ':user_id'           => $userId,
            ':event_type'        => $eventType->value,
            ':message'           => $message,
            ':is_pinned'         => $isPinned ? 1 : 0,
            ':created_at'        => $nowStr,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function togglePin(int $entryId, bool $isPinned): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE `major_incident_timeline`
            SET `is_pinned` = :is_pinned
            WHERE `id` = :id
        ");

        return $stmt->execute([
            ':id'        => $entryId,
            ':is_pinned' => $isPinned ? 1 : 0,
        ]);
    }
}
