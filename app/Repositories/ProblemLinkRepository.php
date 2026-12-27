<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\Problem;
use App\Models\ProblemAssetLink;
use App\Models\ProblemIncidentLink;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class ProblemLinkRepository
{
    private DateTimeZone $utc;

    public function __construct(
        protected PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function linkIncident(int $problemId, int $incidentId, int $userId, DateTimeImmutable $now): bool
    {
        $nowStr = $now->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $checkStmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM `problem_incident_links`
            WHERE `problem_id` = :problem_id AND `incident_id` = :incident_id
        ");
        $checkStmt->execute([
            ':problem_id'  => $problemId,
            ':incident_id' => $incidentId,
        ]);

        if ((int) $checkStmt->fetchColumn() > 0) {
            $stmt = $this->pdo->prepare("
                UPDATE `problem_incident_links`
                SET `linked_by_user_id` = :user_id
                WHERE `problem_id` = :problem_id AND `incident_id` = :incident_id
            ");

            return $stmt->execute([
                ':user_id'     => $userId,
                ':problem_id'  => $problemId,
                ':incident_id' => $incidentId,
            ]);
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO `problem_incident_links` (`problem_id`, `incident_id`, `linked_by_user_id`, `created_at`)
            VALUES (:problem_id, :incident_id, :user_id, :created_at)
        ");

        return $stmt->execute([
            ':problem_id'  => $problemId,
            ':incident_id' => $incidentId,
            ':user_id'     => $userId,
            ':created_at'  => $nowStr,
        ]);
    }

    public function unlinkIncident(int $problemId, int $incidentId): bool
    {
        $stmt = $this->pdo->prepare("
            DELETE FROM `problem_incident_links`
            WHERE `problem_id` = :problem_id AND `incident_id` = :incident_id
        ");

        return $stmt->execute([
            ':problem_id'  => $problemId,
            ':incident_id' => $incidentId,
        ]);
    }

    /**
     * @param list<int>|null $onlyTicketIds Optional explizite Allowlist freigegebener Ticket-IDs (SA-M14)
     */
    public function resolveLinkedIncidents(int $problemId, string $resolution, DateTimeImmutable $now, ?array $onlyTicketIds = null): int
    {
        $nowStr = $now->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $params = [
            ':res'        => $resolution,
            ':res_at'     => $nowStr,
            ':up_at'      => $nowStr,
            ':problem_id' => $problemId,
        ];
        $extraFilter = '';
        if ($onlyTicketIds !== null) {
            $cleanIds = array_values(array_unique(array_filter(array_map('intval', $onlyTicketIds), static fn(int $id): bool => $id > 0)));
            if ($cleanIds === []) {
                return 0;
            }
            $ph = [];
            foreach ($cleanIds as $idx => $tid) {
                $k = ':tid_' . $idx;
                $ph[] = $k;
                $params[$k] = $tid;
            }
            $extraFilter = ' AND `id` IN (' . implode(', ', $ph) . ')';
        }

        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `status` = 'resolved',
                `resolution_summary` = :res,
                `resolved_at` = :res_at,
                `version` = `version` + 1,
                `updated_at` = :up_at
            WHERE `id` IN (
                SELECT `incident_id` FROM `problem_incident_links` WHERE `problem_id` = :problem_id
            ) AND `status` NOT IN ('resolved', 'closed'){$extraFilter}
        ");

        $stmt->execute($params);

        return $stmt->rowCount();
    }

    public function isIncidentLinkedToProblem(int $incidentId, int $problemId): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM `problem_incident_links`
            WHERE `problem_id` = :problem_id AND `incident_id` = :incident_id
        ");
        $stmt->execute([':problem_id' => $problemId, ':incident_id' => $incidentId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<ProblemIncidentLink>
     */
    public function getLinkedIncidents(int $problemId, ?array $allowedServiceCenterIds = null): array
    {
        $params = [':problem_id' => $problemId];
        $scFilter = '';
        if ($allowedServiceCenterIds !== null) {
            $ids = array_values(array_unique(array_filter(array_map('intval', $allowedServiceCenterIds), static fn(int $id): bool => $id > 0)));
            if ($ids === []) {
                return [];
            }
            $ph = [];
            foreach ($ids as $idx => $cid) {
                $k = ':lsc_' . $idx;
                $ph[] = $k;
                $params[$k] = $cid;
            }
            $scFilter = ' AND (t.service_center_id IS NULL OR t.service_center_id IN (' . implode(', ', $ph) . '))';
        }

        $stmt = $this->pdo->prepare("
            SELECT pil.*,
                   t.ticket_number,
                   t.title AS ticket_title,
                   t.status AS ticket_status,
                   t.priority AS ticket_priority,
                   CONCAT(u_req.first_name, ' ', u_req.last_name) AS requester_name,
                   CONCAT(u_link.first_name, ' ', u_link.last_name) AS linked_by_name
            FROM `problem_incident_links` pil
            INNER JOIN `tickets` t ON t.id = pil.incident_id
            LEFT JOIN `users` u_req ON u_req.id = t.requester_id
            LEFT JOIN `users` u_link ON u_link.id = pil.linked_by_user_id
            WHERE pil.`problem_id` = :problem_id{$scFilter}
            ORDER BY pil.`id` DESC
        ");

        $stmt->execute($params);
        $links = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $links[] = ProblemIncidentLink::fromDatabaseRow($row);
        }
        return $links;
    }

    public function getLinkedProblemForIncident(int $incidentId): ?Problem
    {
        $stmt = $this->pdo->prepare("
            SELECT p.*,
                   sc.name AS service_center_name,
                   CONCAT(u_assign.first_name, ' ', u_assign.last_name) AS assigned_user_name,
                   CONCAT(u_create.first_name, ' ', u_create.last_name) AS created_by_user_name,
                   ke.kedb_number,
                   c_chg.change_number AS change_ticket_number,
                   (SELECT COUNT(*) FROM problem_incident_links pil2 WHERE pil2.problem_id = p.id) AS linked_incidents_count,
                   (SELECT COUNT(*) FROM problem_asset_links pal WHERE pal.problem_id = p.id) AS linked_assets_count
            FROM `problem_incident_links` pil
            INNER JOIN `problems` p ON p.id = pil.problem_id
            LEFT JOIN `service_centers` sc ON sc.id = p.service_center_id
            LEFT JOIN `users` u_assign ON u_assign.id = p.assigned_user_id
            LEFT JOIN `users` u_create ON u_create.id = p.created_by_user_id
            LEFT JOIN `known_errors` ke ON ke.id = p.kedb_article_id
            LEFT JOIN `changes` c_chg ON c_chg.id = p.change_id
            WHERE pil.`incident_id` = :incident_id
            LIMIT 1
        ");

        $stmt->execute([':incident_id' => $incidentId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? Problem::fromDatabaseRow($row) : null;
    }

    public function linkAsset(int $problemId, int $ciItemId, DateTimeImmutable $now): bool
    {
        $nowStr = $now->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $checkStmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM `problem_asset_links`
            WHERE `problem_id` = :problem_id AND `ci_item_id` = :ci_item_id
        ");
        $checkStmt->execute([
            ':problem_id' => $problemId,
            ':ci_item_id' => $ciItemId,
        ]);

        if ((int) $checkStmt->fetchColumn() > 0) {
            $stmt = $this->pdo->prepare("
                UPDATE `problem_asset_links`
                SET `created_at` = :created_at
                WHERE `problem_id` = :problem_id AND `ci_item_id` = :ci_item_id
            ");

            return $stmt->execute([
                ':created_at' => $nowStr,
                ':problem_id' => $problemId,
                ':ci_item_id' => $ciItemId,
            ]);
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO `problem_asset_links` (`problem_id`, `ci_item_id`, `created_at`)
            VALUES (:problem_id, :ci_item_id, :created_at)
        ");

        return $stmt->execute([
            ':problem_id' => $problemId,
            ':ci_item_id' => $ciItemId,
            ':created_at' => $nowStr,
        ]);
    }

    public function unlinkAsset(int $problemId, int $ciItemId): bool
    {
        $stmt = $this->pdo->prepare("
            DELETE FROM `problem_asset_links`
            WHERE `problem_id` = :problem_id AND `ci_item_id` = :ci_item_id
        ");

        return $stmt->execute([
            ':problem_id' => $problemId,
            ':ci_item_id' => $ciItemId,
        ]);
    }

    /**
     * @return list<ProblemAssetLink>
     */
    public function getLinkedAssets(int $problemId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT pal.*,
                   ci.name AS ci_name,
                   ci.type AS ci_type,
                   ci.status AS ci_status,
                   ci.asset_tag
            FROM `problem_asset_links` pal
            INNER JOIN `configuration_items` ci ON ci.id = pal.ci_item_id
            WHERE pal.`problem_id` = :problem_id
            ORDER BY pal.`id` DESC
        ");

        $stmt->execute([':problem_id' => $problemId]);
        $links = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $links[] = ProblemAssetLink::fromDatabaseRow($row);
        }
        return $links;
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<array{id: int, ticket_number: string, title: string, status: string, priority: string}>
     */
    public function searchIncidentsForProblem(string $query, int $limit = 10, ?array $allowedServiceCenterIds = null): array
    {
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($query));
        $search = '%' . $escaped . '%';
        $scCondition = '';
        if ($allowedServiceCenterIds !== null) {
            $ids = array_values(array_unique(array_filter(array_map('intval', $allowedServiceCenterIds), static fn(int $id): bool => $id > 0)));
            $scCondition = $ids === [] ? ' AND 1 = 0 ' : ' AND `service_center_id` IN (' . implode(',', $ids) . ') ';
        }
        $safeLimit = max(1, min(500, $limit));
        $stmt = $this->pdo->prepare("
            SELECT id, ticket_number, title, status, priority
            FROM `tickets`
            WHERE `type` = 'incident'
              {$scCondition}
              AND (`ticket_number` LIKE :s1 ESCAPE '!' OR `title` LIKE :s2 ESCAPE '!')
            ORDER BY id DESC
            LIMIT {$safeLimit}");

        $stmt->execute([':s1' => $search, ':s2' => $search]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<array{id: int, problem_number: string, title: string, status: string, priority: string}>
     */
    public function searchProblems(string $query, int $limit = 10, ?array $allowedServiceCenterIds = null): array
    {
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($query));
        $search = '%' . $escaped . '%';
        $scCondition = '';
        if ($allowedServiceCenterIds !== null) {
            $ids = array_values(array_unique(array_filter(array_map('intval', $allowedServiceCenterIds), static fn(int $id): bool => $id > 0)));
            $scCondition = $ids === [] ? ' AND 1 = 0 ' : ' AND `service_center_id` IN (' . implode(',', $ids) . ') ';
        }
        $safeLimit = max(1, min(500, $limit));
        $stmt = $this->pdo->prepare("
            SELECT id, problem_number, title, status, priority
            FROM `problems`
            WHERE (`problem_number` LIKE :s1 ESCAPE '!' OR `title` LIKE :s2 ESCAPE '!')
              {$scCondition}
            ORDER BY id DESC
            LIMIT {$safeLimit}");

        $stmt->execute([':s1' => $search, ':s2' => $search]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
