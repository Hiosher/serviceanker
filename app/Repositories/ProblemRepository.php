<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\DTOs\Problem\CreateProblemDto;
use App\Enums\Priority;
use App\Enums\ProblemStatus;
use App\Models\Problem;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class ProblemRepository
{
    private DateTimeZone $utc;

    public function __construct(
        protected PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function nextProblemNumber(DateTimeImmutable $date): string
    {
        $dayStr = $date->setTimezone($this->utc)->format('Y-m-d');
        $escapedDay = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $dayStr);
        $pattern = 'PRB#' . $escapedDay . '-%';

        $maxSeq = 0;
        if (isset($this->pdo)) {
            try {
                $stmt = $this->pdo->prepare("
                    SELECT `problem_number`
                    FROM `problems`
                    WHERE `problem_number` LIKE :pattern ESCAPE '!'
                    ORDER BY `id` DESC
                ");
                if ($stmt !== false && $stmt->execute([':pattern' => $pattern])) {
                    $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);
                    if (is_array($rows)) {
                        foreach ($rows as $num) {
                            if (preg_match('/-(\d+)$/', (string) $num, $matches)) {
                                $val = (int) $matches[1];
                                if ($val > $maxSeq) {
                                    $maxSeq = $val;
                                }
                            }
                        }
                    }
                }
            } catch (\Throwable) {
                // Toleranter Fallback
            }
        }

        $nextSeq = $maxSeq + 1;
        return sprintf('PRB#%s-%04d', $dayStr, $nextSeq);
    }

    /**
     * Legt ein Problem kollisionssicher mit automatischem Savepoint-Retry bei UNIQUE-Konflikt an (F-123).
     *
     * @return array{id: int, problem_number: string}
     */
    public function insertWithUniqueNumber(CreateProblemDto $dto, DateTimeImmutable $now, int $maxRetries = 12): array
    {
        $retries = max(1, $maxRetries);
        $lastException = null;

        for ($attempt = 0; $attempt < $retries; $attempt++) {
            $base = $this->nextProblemNumber($now);
            $candidate = $attempt === 0 ? $base : Database::incrementSequentialNumber($base, $attempt);
            try {
                $id = isset($this->pdo)
                    ? Database::runWithSavepoint($this->pdo, fn (): int => $this->insert($dto, $candidate, $now))
                    : $this->insert($dto, $candidate, $now);
                return ['id' => $id, 'problem_number' => $candidate];
            } catch (\Throwable $e) {
                if (Database::isUniqueConstraintViolation($e) && ($attempt + 1) < $retries) {
                    $lastException = $e;
                    continue;
                }
                throw $e;
            }
        }

        throw $lastException ?? new \RuntimeException('Problem-Nummer konnte nach mehreren Versuchen nicht eindeutig vergeben werden.');
    }

    public function insert(CreateProblemDto $dto, string $problemNumber, DateTimeImmutable $now): int
    {
        $nowStr = $now->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $fiveWhysJson = null;

        $stmt = $this->pdo->prepare("
            INSERT INTO `problems` (
                `problem_number`,
                `service_center_id`,
                `title`,
                `description`,
                `status`,
                `priority`,
                `assigned_user_id`,
                `root_cause`,
                `five_whys`,
                `workaround`,
                `created_by_user_id`,
                `created_at`,
                `updated_at`
            ) VALUES (
                :problem_number,
                :service_center_id,
                :title,
                :description,
                :status,
                :priority,
                :assigned_user_id,
                :root_cause,
                :five_whys,
                :workaround,
                :created_by_user_id,
                :created_at,
                :updated_at
            )
        ");

        $stmt->execute([
            ':problem_number'     => $problemNumber,
            ':service_center_id'  => $dto->serviceCenterId,
            ':title'              => $dto->title,
            ':description'        => $dto->description,
            ':status'             => ProblemStatus::DRAFT->value,
            ':priority'           => $dto->priority->value,
            ':assigned_user_id'   => $dto->assignedUserId,
            ':root_cause'         => $dto->rootCause,
            ':five_whys'          => $fiveWhysJson,
            ':workaround'         => $dto->workaround,
            ':created_by_user_id' => $dto->createdByUserId,
            ':created_at'         => $nowStr,
            ':updated_at'         => $nowStr,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Explizite Spalten-Allowlist für dynamische Updates (Schutz gegen SQL-Identifier-Injection, LOW-06).
     */
    private const ALLOWED_UPDATE_COLUMNS = [
        'title',
        'description',
        'status',
        'priority',
        'category',
        'service_center_id',
        'assigned_user_id',
        'root_cause',
        'five_whys',
        'workaround',
        'workaround_published_at',
        'resolution',
        'resolution_notes',
        'kedb_article_id',
        'change_id',
        'change_ticket_id',
        'resolved_at',
        'closed_at',
        'updated_at',
    ];

    /**
     * @param array<string, mixed> $fields
     */
    public function update(int $id, array $fields, DateTimeImmutable $now): bool
    {
        if (empty($fields)) {
            return false;
        }

        $fields['updated_at'] = $now->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $sets = [];
        $params = [':id' => $id];

        foreach ($fields as $col => $val) {
            if (!in_array($col, self::ALLOWED_UPDATE_COLUMNS, true)) {
                throw new \InvalidArgumentException("Unzulässige Spalte für Problem-Update: {$col}");
            }
            $paramName = ':' . $col;
            $sets[] = "`{$col}` = {$paramName}";
            $params[$paramName] = $val;
        }

        $sql = "UPDATE `problems` SET " . implode(', ', $sets) . " WHERE `id` = :id";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute($params);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM `problems` WHERE `id` = :id");
        return $stmt->execute([':id' => $id]);
    }

    public function findById(int $id): ?Problem
    {
        $stmt = $this->pdo->prepare("
            SELECT p.*,
                   sc.name AS service_center_name,
                   CONCAT(u_assign.first_name, ' ', u_assign.last_name) AS assigned_user_name,
                   CONCAT(u_create.first_name, ' ', u_create.last_name) AS created_by_user_name,
                   ke.kedb_number,
                   c_chg.change_number AS change_ticket_number,
                   (SELECT COUNT(*) FROM problem_incident_links pil WHERE pil.problem_id = p.id) AS linked_incidents_count,
                   (SELECT COUNT(*) FROM problem_asset_links pal WHERE pal.problem_id = p.id) AS linked_assets_count
            FROM `problems` p
            LEFT JOIN `service_centers` sc ON sc.id = p.service_center_id
            LEFT JOIN `users` u_assign ON u_assign.id = p.assigned_user_id
            LEFT JOIN `users` u_create ON u_create.id = p.created_by_user_id
            LEFT JOIN `known_errors` ke ON ke.id = p.kedb_article_id
            LEFT JOIN `changes` c_chg ON c_chg.id = p.change_id
            WHERE p.`id` = :id
            LIMIT 1
        ");

        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? Problem::fromDatabaseRow($row) : null;
    }

    public function findByNumber(string $problemNumber): ?Problem
    {
        $stmt = $this->pdo->prepare("
            SELECT p.*,
                   sc.name AS service_center_name,
                   CONCAT(u_assign.first_name, ' ', u_assign.last_name) AS assigned_user_name,
                   CONCAT(u_create.first_name, ' ', u_create.last_name) AS created_by_user_name,
                   ke.kedb_number,
                   c_chg.change_number AS change_ticket_number,
                   (SELECT COUNT(*) FROM problem_incident_links pil WHERE pil.problem_id = p.id) AS linked_incidents_count,
                   (SELECT COUNT(*) FROM problem_asset_links pal WHERE pal.problem_id = p.id) AS linked_assets_count
            FROM `problems` p
            LEFT JOIN `service_centers` sc ON sc.id = p.service_center_id
            LEFT JOIN `users` u_assign ON u_assign.id = p.assigned_user_id
            LEFT JOIN `users` u_create ON u_create.id = p.created_by_user_id
            LEFT JOIN `known_errors` ke ON ke.id = p.kedb_article_id
            LEFT JOIN `changes` c_chg ON c_chg.id = p.change_id
            WHERE p.`problem_number` = :num
            LIMIT 1
        ");

        $stmt->execute([':num' => $problemNumber]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? Problem::fromDatabaseRow($row) : null;
    }

    /**
     * @param array<string, mixed> $filters
     * @return list<Problem>
     */
    public function findAll(array $filters = [], int $limit = 50, int $offset = 0): array
    {
        [$whereSql, $params] = $this->buildFilterWhere($filters);

        $safeLimit = max(1, min(500, $limit));
        $safeOffset = max(0, $offset);
        $sql = "
            SELECT p.*,
                   sc.name AS service_center_name,
                   CONCAT(u_assign.first_name, ' ', u_assign.last_name) AS assigned_user_name,
                   CONCAT(u_create.first_name, ' ', u_create.last_name) AS created_by_user_name,
                   ke.kedb_number,
                   c_chg.change_number AS change_ticket_number,
                   (SELECT COUNT(*) FROM problem_incident_links pil WHERE pil.problem_id = p.id) AS linked_incidents_count,
                   (SELECT COUNT(*) FROM problem_asset_links pal WHERE pal.problem_id = p.id) AS linked_assets_count
            FROM `problems` p
            LEFT JOIN `service_centers` sc ON sc.id = p.service_center_id
            LEFT JOIN `users` u_assign ON u_assign.id = p.assigned_user_id
            LEFT JOIN `users` u_create ON u_create.id = p.created_by_user_id
            LEFT JOIN `known_errors` ke ON ke.id = p.kedb_article_id
            LEFT JOIN `changes` c_chg ON c_chg.id = p.change_id
            {$whereSql}
            ORDER BY p.`id` DESC
            LIMIT {$safeLimit} OFFSET {$safeOffset}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = Problem::fromDatabaseRow($row);
        }
        return $results;
    }

    /**
     * Liefert offene (nicht gelöste/geschlossene) Probleme für Verknüpfungs-Dropdowns,
     * priorisiert nach dem bevorzugten Service-Center (eigenes Ticket-Center zuerst) und jeweils neueste zuerst.
     *
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<Problem>
     */
    public function findOpenProblemsForLinking(
        ?int $preferredServiceCenterId = null,
        ?array $allowedServiceCenterIds = null,
        int $limit = 200,
    ): array {
        $safeLimit = max(1, min(500, $limit));
        $conditions = ["p.`status` NOT IN ('resolved', 'closed')"];
        $params = [];

        if ($allowedServiceCenterIds !== null) {
            $allowedIds = array_values(array_unique(array_filter(
                array_map('intval', $allowedServiceCenterIds),
                static fn(int $id): bool => $id > 0
            )));
            if ($allowedIds === []) {
                // Fail-Closed bei leerer Vertraulichkeits-Allowlist
                return [];
            }
            $placeholders = [];
            foreach ($allowedIds as $idx => $cid) {
                $key = ':asc_' . $idx;
                $placeholders[] = $key;
                $params[$key] = $cid;
            }
            $conditions[] = 'p.`service_center_id` IN (' . implode(', ', $placeholders) . ')';
        }

        $orderBySql = 'p.`id` DESC';
        if ($preferredServiceCenterId !== null && $preferredServiceCenterId > 0) {
            // Portables ANSI-SQL (MySQL/MariaDB, PostgreSQL, MS SQL Server, SQLite):
            // Probleme des aktuellen Ticket-Service-Centers werden vor dem LIMIT priorisiert.
            $orderBySql = 'CASE WHEN p.`service_center_id` = :preferred_sc_id THEN 0 ELSE 1 END ASC, p.`id` DESC';
            $params[':preferred_sc_id'] = $preferredServiceCenterId;
        }

        $sql = "
            SELECT p.*,
                   sc.name AS service_center_name
            FROM `problems` p
            LEFT JOIN `service_centers` sc ON sc.id = p.service_center_id
            WHERE " . implode(' AND ', $conditions) . "
            ORDER BY {$orderBySql}
            LIMIT {$safeLimit}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = Problem::fromDatabaseRow($row);
        }
        return $results;
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function count(array $filters = []): int
    {
        [$whereSql, $params] = $this->buildFilterWhere($filters);

        $sql = "
            SELECT COUNT(*)
            FROM `problems` p
            {$whereSql}
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /**
     * @return array<string, int>
     */
    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return array<string, int>
     */
    public function getStatusCounts(?array $allowedServiceCenterIds = null): array
    {
        $counts = [
            'all'                  => 0,
            'draft'                => 0,
            'under_investigation'  => 0,
            'workaround_found'     => 0,
            'known_error'          => 0,
            'resolved'             => 0,
            'closed'               => 0,
            'open_total'           => 0,
        ];

        try {
            $whereSql = '';
            $params = [];
            if ($allowedServiceCenterIds !== null) {
                $ids = array_values(array_unique(array_filter(array_map('intval', $allowedServiceCenterIds), static fn(int $id): bool => $id > 0)));
                if ($ids === []) {
                    return $counts;
                }
                $ph = [];
                foreach ($ids as $idx => $cid) {
                    $k = ':psc_' . $idx;
                    $ph[] = $k;
                    $params[$k] = $cid;
                }
                $whereSql = ' WHERE `service_center_id` IN (' . implode(', ', $ph) . ')';
            }

            $stmt = $this->pdo->prepare("
                SELECT `status`, COUNT(*) as cnt
                FROM `problems`{$whereSql}
                GROUP BY `status`
            ");
            if ($stmt !== false && $stmt->execute($params)) {
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $st = (string) $row['status'];
                    $c = (int) $row['cnt'];
                    if (isset($counts[$st])) {
                        $counts[$st] = $c;
                    }
                    $counts['all'] += $c;
                    if (!in_array($st, ['resolved', 'closed'], true)) {
                        $counts['open_total'] += $c;
                    }
                }
            }
        } catch (\Throwable) {
            // Toleranter Fallback
        }

        return $counts;
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildFilterWhere(array $filters): array
    {
        $conditions = [];
        $params = [];

        if (!empty($filters['status'])) {
            $statusVal = $filters['status'] instanceof ProblemStatus ? $filters['status']->value : (string) $filters['status'];
            if ($statusVal === 'open') {
                $conditions[] = "p.`status` NOT IN ('resolved', 'closed')";
            } elseif ($statusVal !== 'all') {
                $conditions[] = "p.`status` = :status";
                $params[':status'] = $statusVal;
            }
        }

        if (!empty($filters['service_center_id'])) {
            $conditions[] = "p.`service_center_id` = :sc_id";
            $params[':sc_id'] = (int) $filters['service_center_id'];
        }

        if (isset($filters['allowed_service_center_ids']) && is_array($filters['allowed_service_center_ids'])) {
            $allowedIds = array_values(array_unique(array_filter(array_map('intval', $filters['allowed_service_center_ids']), static fn(int $id): bool => $id > 0)));
            if ($allowedIds === []) {
                $conditions[] = '1 = 0';
            } else {
                $conditions[] = 'p.`service_center_id` IN (' . implode(',', $allowedIds) . ')';
            }
        }

        if (!empty($filters['priority'])) {
            $prioVal = $filters['priority'] instanceof Priority ? $filters['priority']->value : (string) $filters['priority'];
            $conditions[] = "p.`priority` = :priority";
            $params[':priority'] = $prioVal;
        }

        if (!empty($filters['assigned_user_id'])) {
            $conditions[] = "p.`assigned_user_id` = :assignee_id";
            $params[':assignee_id'] = (int) $filters['assigned_user_id'];
        }

        if (!empty($filters['search'])) {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim((string) $filters['search']));
            $search = '%' . $escaped . '%';
            $conditions[] = "(p.`problem_number` LIKE :search1 ESCAPE '!' OR p.`title` LIKE :search2 ESCAPE '!' OR p.`description` LIKE :search3 ESCAPE '!' OR p.`root_cause` LIKE :search4 ESCAPE '!')";
            $params[':search1'] = $search;
            $params[':search2'] = $search;
            $params[':search3'] = $search;
            $params[':search4'] = $search;
        }

        $whereSql = !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '';
        return [$whereSql, $params];
    }
}
