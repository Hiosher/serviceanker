<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\DeflectionAction;
use App\Models\TicketDeflectionLog;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class TicketDeflectionLogRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function insert(TicketDeflectionLog $log): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO `ticket_deflection_logs`
                (`user_id`, `search_query`, `matched_kb_article_id`, `matched_catalog_item_id`, `result_action`, `llm_boosted`, `created_at`)
            VALUES
                (:user_id, :search_query, :matched_kb_article_id, :matched_catalog_item_id, :result_action, :llm_boosted, :created_at)
        ");

        $stmt->execute([
            ':user_id'                 => $log->userId,
            ':search_query'            => $log->searchQuery,
            ':matched_kb_article_id'   => $log->matchedKbArticleId,
            ':matched_catalog_item_id' => $log->matchedCatalogItemId,
            ':result_action'           => $log->resultAction->value,
            ':llm_boosted'             => $log->llmBoosted ? 1 : 0,
            ':created_at'              => $log->createdAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Aggregiert Erfolgsmetriken für das Continual Improvement Reporting.
     *
     * @return array{
     *     total: int,
     *     resolved_by_kb: int,
     *     service_selected: int,
     *     incident_created: int,
     *     abandoned: int,
     *     llm_boosted: int,
     *     deflection_rate_pct: float
     * }
     */
    public function getDeflectionStats(?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): array
    {
        $sql = "
            SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN `result_action` = 'resolved_by_kb' THEN 1 ELSE 0 END) AS resolved_by_kb,
                SUM(CASE WHEN `result_action` = 'service_selected' THEN 1 ELSE 0 END) AS service_selected,
                SUM(CASE WHEN `result_action` = 'incident_created' THEN 1 ELSE 0 END) AS incident_created,
                SUM(CASE WHEN `result_action` = 'abandoned' THEN 1 ELSE 0 END) AS abandoned,
                SUM(CASE WHEN `llm_boosted` = 1 THEN 1 ELSE 0 END) AS llm_boosted
            FROM `ticket_deflection_logs`
            WHERE 1=1
        ";
        $params = [];

        if ($from !== null) {
            $sql .= " AND `created_at` >= :from_date";
            $params[':from_date'] = $from->setTimezone($this->utc)->format('Y-m-d H:i:s');
        }

        if ($to !== null) {
            $sql .= " AND `created_at` <= :to_date";
            $params[':to_date'] = $to->setTimezone($this->utc)->format('Y-m-d H:i:s');
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $total           = (int) ($row['total'] ?? 0);
        $resolvedByKb    = (int) ($row['resolved_by_kb'] ?? 0);
        $serviceSelected = (int) ($row['service_selected'] ?? 0);
        $incidentCreated = (int) ($row['incident_created'] ?? 0);
        $abandoned       = (int) ($row['abandoned'] ?? 0);
        $llmBoosted      = (int) ($row['llm_boosted'] ?? 0);

        // Deflection-Erfolg: Tickets die durch KB gelöst oder direkt in strukturierte Katalog-Leistungen geführt wurden
        $deflectedCount = $resolvedByKb + $serviceSelected;
        $deflectionRate = $total > 0 ? round(($deflectedCount / $total) * 100, 1) : 0.0;

        return [
            'total'               => $total,
            'resolved_by_kb'      => $resolvedByKb,
            'service_selected'    => $serviceSelected,
            'incident_created'    => $incidentCreated,
            'abandoned'           => $abandoned,
            'llm_boosted'         => $llmBoosted,
            'deflection_rate_pct' => $deflectionRate,
        ];
    }
}
