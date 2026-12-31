<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\MajorIncidentStatus;
use App\Enums\MIMResponderRole;
use App\Models\MajorIncident;
use App\Models\MajorIncidentResponder;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class MajorIncidentRepository
{
    private DateTimeZone $utc;

    public function __construct(
        protected PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function findById(int $id): ?MajorIncident
    {
        $stmt = $this->pdo->prepare("
            SELECT mi.*,
                   t.ticket_number,
                   t.title AS ticket_title,
                   t.priority AS ticket_priority,
                   t.status AS ticket_status,
                   CONCAT(u_cmd.first_name, ' ', u_cmd.last_name) AS commander_name,
                   u_cmd.email AS commander_email,
                   (SELECT COUNT(*) FROM major_incident_responders mir WHERE mir.major_incident_id = mi.id) AS responders_count,
                   (SELECT COUNT(*) FROM major_incident_timeline mit WHERE mit.major_incident_id = mi.id) AS timeline_count
            FROM `major_incidents` mi
            INNER JOIN `tickets` t ON t.id = mi.ticket_id
            INNER JOIN `users` u_cmd ON u_cmd.id = mi.commander_user_id
            WHERE mi.`id` = :id
            LIMIT 1
        ");

        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? MajorIncident::fromDatabaseRow($row) : null;
    }

    public function findByTicketId(int $ticketId): ?MajorIncident
    {
        $stmt = $this->pdo->prepare("
            SELECT mi.*,
                   t.ticket_number,
                   t.title AS ticket_title,
                   t.priority AS ticket_priority,
                   t.status AS ticket_status,
                   CONCAT(u_cmd.first_name, ' ', u_cmd.last_name) AS commander_name,
                   u_cmd.email AS commander_email,
                   (SELECT COUNT(*) FROM major_incident_responders mir WHERE mir.major_incident_id = mi.id) AS responders_count,
                   (SELECT COUNT(*) FROM major_incident_timeline mit WHERE mit.major_incident_id = mi.id) AS timeline_count
            FROM `major_incidents` mi
            INNER JOIN `tickets` t ON t.id = mi.ticket_id
            INNER JOIN `users` u_cmd ON u_cmd.id = mi.commander_user_id
            WHERE mi.`ticket_id` = :ticket_id
            LIMIT 1
        ");

        $stmt->execute([':ticket_id' => $ticketId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? MajorIncident::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<MajorIncident>
     */
    public function findAll(?string $statusFilter = null, int $limit = 25, int $offset = 0): array
    {
        $sql = "
            SELECT mi.*,
                   t.ticket_number,
                   t.title AS ticket_title,
                   t.priority AS ticket_priority,
                   t.status AS ticket_status,
                   CONCAT(u_cmd.first_name, ' ', u_cmd.last_name) AS commander_name,
                   u_cmd.email AS commander_email,
                   (SELECT COUNT(*) FROM major_incident_responders mir WHERE mir.major_incident_id = mi.id) AS responders_count,
                   (SELECT COUNT(*) FROM major_incident_timeline mit WHERE mit.major_incident_id = mi.id) AS timeline_count
            FROM `major_incidents` mi
            INNER JOIN `tickets` t ON t.id = mi.ticket_id
            INNER JOIN `users` u_cmd ON u_cmd.id = mi.commander_user_id
        ";

        $params = [];
        if ($statusFilter !== null && $statusFilter !== '' && $statusFilter !== 'all') {
            if ($statusFilter === 'active_only') {
                $sql .= " WHERE mi.`current_status` IN ('active', 'monitoring') ";
            } else {
                $sql .= " WHERE mi.`current_status` = :status ";
                $params[':status'] = $statusFilter;
            }
        }

        $safeLimit = max(1, min(500, $limit));
        $safeOffset = max(0, $offset);
        $sql .= " ORDER BY (CASE WHEN mi.`current_status` = 'active' THEN 1 WHEN mi.`current_status` = 'monitoring' THEN 2 ELSE 3 END), mi.`started_at` DESC ";
        $sql .= " LIMIT {$safeLimit} OFFSET {$safeOffset}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = MajorIncident::fromDatabaseRow($row);
        }
        return $results;
    }

    public function countAll(?string $statusFilter = null): int
    {
        $sql = "SELECT COUNT(*) FROM `major_incidents` mi";
        $params = [];

        if ($statusFilter !== null && $statusFilter !== '' && $statusFilter !== 'all') {
            if ($statusFilter === 'active_only') {
                $sql .= " WHERE mi.`current_status` IN ('active', 'monitoring') ";
            } else {
                $sql .= " WHERE mi.`current_status` = :status ";
                $params[':status'] = $statusFilter;
            }
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /**
     * @return list<MajorIncident>
     */
    public function findActiveIncidents(): array
    {
        return $this->findAll('active_only', 100, 0);
    }

    /**
     * @return array<string, int>
     */
    public function getStatusCounts(): array
    {
        $stmt = $this->pdo->query("
            SELECT `current_status`, COUNT(*) AS cnt
            FROM `major_incidents`
            GROUP BY `current_status`
        ");

        $counts = [
            'total'      => 0,
            'active'     => 0,
            'monitoring' => 0,
            'mitigated'  => 0,
            'resolved'   => 0,
            'closed'     => 0,
        ];

        if ($stmt !== false) {
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $status = (string) $row['current_status'];
                $cnt = (int) $row['cnt'];
                $counts[$status] = $cnt;
                $counts['total'] += $cnt;
            }
        }

        return $counts;
    }

    public function getAverageMttrMinutes(): ?float
    {
        $stmt = $this->pdo->query("
            SELECT `started_at`, `resolved_at`
            FROM `major_incidents`
            WHERE `resolved_at` IS NOT NULL AND `started_at` IS NOT NULL AND `resolved_at` >= `started_at`
        ");

        if ($stmt === false) {
            return null;
        }

        $totalMinutes = 0.0;
        $count = 0;
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            try {
                $start = new DateTimeImmutable((string) $row['started_at'], $this->utc);
                $end = new DateTimeImmutable((string) $row['resolved_at'], $this->utc);
            } catch (\Throwable) {
                continue;
            }
            $diffSeconds = max(0, $end->getTimestamp() - $start->getTimestamp());
            $totalMinutes += ($diffSeconds / 60.0);
            $count++;
        }

        return $count > 0 ? round($totalMinutes / $count, 1) : null;
    }

    public function insert(
        int $ticketId,
        int $commanderUserId,
        string $businessImpact,
        ?string $bridgeUrl,
        ?DateTimeImmutable $nextBroadcastDueAt,
        DateTimeImmutable $now
    ): int {
        $nowStr = $now->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $nextDueStr = $nextBroadcastDueAt?->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO `major_incidents` (
                `ticket_id`,
                `commander_user_id`,
                `bridge_url`,
                `business_impact`,
                `current_status`,
                `started_at`,
                `next_broadcast_due_at`,
                `created_at`,
                `updated_at`
            ) VALUES (
                :ticket_id,
                :commander_user_id,
                :bridge_url,
                :business_impact,
                'active',
                :started_at,
                :next_broadcast_due_at,
                :created_at,
                :updated_at
            )
        ");

        $stmt->execute([
            ':ticket_id'              => $ticketId,
            ':commander_user_id'      => $commanderUserId,
            ':bridge_url'             => $bridgeUrl,
            ':business_impact'        => $businessImpact,
            ':started_at'             => $nowStr,
            ':next_broadcast_due_at'  => $nextDueStr,
            ':created_at'             => $nowStr,
            ':updated_at'             => $nowStr,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateStatus(
        int $id,
        MajorIncidentStatus $status,
        ?DateTimeImmutable $mitigatedAt,
        ?DateTimeImmutable $resolvedAt,
        ?DateTimeImmutable $nextBroadcastDue,
        DateTimeImmutable $now
    ): bool {
        $nowStr = $now->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $mitigatedStr = $mitigatedAt?->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $resolvedStr = $resolvedAt?->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $nextDueStr = $nextBroadcastDue?->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $sql = "
            UPDATE `major_incidents`
            SET `current_status` = :status,
                `updated_at`     = :updated_at
        ";
        $params = [
            ':id'         => $id,
            ':status'     => $status->value,
            ':updated_at' => $nowStr,
        ];

        if ($mitigatedAt !== null) {
            $sql .= ", `mitigated_at` = :mitigated_at ";
            $params[':mitigated_at'] = $mitigatedStr;
        }
        if ($resolvedAt !== null) {
            $sql .= ", `resolved_at` = :resolved_at ";
            $params[':resolved_at'] = $resolvedStr;
        }
        if ($nextBroadcastDue !== null) {
            $sql .= ", `next_broadcast_due_at` = :next_due ";
            $params[':next_due'] = $nextDueStr;
        }

        $sql .= " WHERE `id` = :id ";

        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }

    public function updateBridgeUrl(int $id, ?string $bridgeUrl, DateTimeImmutable $now): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE `major_incidents`
            SET `bridge_url` = :bridge_url,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");

        return $stmt->execute([
            ':id'         => $id,
            ':bridge_url' => $bridgeUrl,
            ':updated_at' => $now->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    public function updateNextBroadcastDue(int $id, ?DateTimeImmutable $nextDue, DateTimeImmutable $now): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE `major_incidents`
            SET `next_broadcast_due_at` = :next_due,
                `updated_at`            = :updated_at
            WHERE `id` = :id
        ");

        return $stmt->execute([
            ':id'         => $id,
            ':next_due'   => $nextDue?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':updated_at' => $now->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    public function updatePir(int $id, string $pirSummary, DateTimeImmutable $now): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE `major_incidents`
            SET `pir_summary` = :pir_summary,
                `updated_at`  = :updated_at
            WHERE `id` = :id
        ");

        return $stmt->execute([
            ':id'          => $id,
            ':pir_summary' => $pirSummary,
            ':updated_at'  => $now->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @return list<MajorIncidentResponder>
     */
    public function findResponders(int $majorIncidentId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT mir.*,
                   CONCAT(u.first_name, ' ', u.last_name) AS user_name,
                   u.email AS user_email
            FROM `major_incident_responders` mir
            INNER JOIN `users` u ON u.id = mir.user_id
            WHERE mir.`major_incident_id` = :mi_id
            ORDER BY mir.`joined_at` ASC
        ");

        $stmt->execute([':mi_id' => $majorIncidentId]);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = MajorIncidentResponder::fromDatabaseRow($row);
        }
        return $results;
    }

    public function isUserResponderInAnyMajorIncident(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        $stmt = $this->pdo->prepare("
            SELECT 1 FROM `major_incident_responders` mir
            INNER JOIN `major_incidents` mi ON mi.id = mir.major_incident_id
            WHERE mir.`user_id` = :user_id AND mi.`current_status` != 'closed'
            LIMIT 1
        ");
        $stmt->execute([':user_id' => $userId]);
        return (bool) $stmt->fetchColumn();
    }

    public function findResponder(int $majorIncidentId, int $userId): ?MajorIncidentResponder
    {
        $stmt = $this->pdo->prepare("
            SELECT mir.*,
                   CONCAT(u.first_name, ' ', u.last_name) AS user_name,
                   u.email AS user_email
            FROM `major_incident_responders` mir
            INNER JOIN `users` u ON u.id = mir.user_id
            WHERE mir.`major_incident_id` = :mi_id
              AND mir.`user_id` = :user_id
            LIMIT 1
        ");

        $stmt->execute([
            ':mi_id'   => $majorIncidentId,
            ':user_id' => $userId,
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? MajorIncidentResponder::fromDatabaseRow($row) : null;
    }

    public function addResponder(
        int $majorIncidentId,
        int $userId,
        MIMResponderRole $role,
        DateTimeImmutable $now
    ): int {
        $checkStmt = $this->pdo->prepare("
            SELECT `id` FROM `major_incident_responders`
            WHERE `major_incident_id` = :major_incident_id
              AND `user_id` = :user_id
        ");
        $checkStmt->execute([
            ':major_incident_id' => $majorIncidentId,
            ':user_id'           => $userId,
        ]);
        $existingId = $checkStmt->fetchColumn();

        if ($existingId !== false) {
            $updStmt = $this->pdo->prepare("
                UPDATE `major_incident_responders`
                SET `role_in_incident` = :role_in_incident
                WHERE `id` = :id
            ");
            $updStmt->execute([
                ':role_in_incident' => $role->value,
                ':id'               => (int) $existingId,
            ]);
            return (int) $existingId;
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO `major_incident_responders` (
                `major_incident_id`,
                `user_id`,
                `role_in_incident`,
                `joined_at`
            ) VALUES (
                :major_incident_id,
                :user_id,
                :role_in_incident,
                :joined_at
            )
        ");

        $stmt->execute([
            ':major_incident_id' => $majorIncidentId,
            ':user_id'           => $userId,
            ':role_in_incident'  => $role->value,
            ':joined_at'         => $now->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function removeResponder(int $majorIncidentId, int $userId): bool
    {
        $stmt = $this->pdo->prepare("
            DELETE FROM `major_incident_responders`
            WHERE `major_incident_id` = :major_incident_id
              AND `user_id` = :user_id
        ");

        return $stmt->execute([
            ':major_incident_id' => $majorIncidentId,
            ':user_id'           => $userId,
        ]);
    }
}
