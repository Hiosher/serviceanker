<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\Csat\CsatConfigurationDto;
use App\DTOs\Csat\CsatMetricsDto;
use App\DTOs\Csat\CsatReportFilterDto;
use App\Models\TicketFeedback;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Datenbank-Repository für Customer Satisfaction (CSAT) und Service-Feedback (F-008).
 * Architekturregel 3: Kapselt ausschließlich SQL/PDO. Keine Transaktionssteuerung und keine Fachlogik.
 */
class CsatRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    /**
     * Lädt die globale CSAT-Systemkonfiguration.
     */
    public function getCsatSettings(): CsatConfigurationDto
    {
        $stmt = $this->pdo->query("
            SELECT `setting_key`, `setting_value`
            FROM `system_settings`
            WHERE `setting_key` IN (
                'csat.enabled',
                'csat.token_validity_days',
                'csat.cooldown_days',
                'csat.default_sample_rate'
            )
        ");

        $settings = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $settings[(string) $row['setting_key']] = (string) $row['setting_value'];
        }

        return new CsatConfigurationDto(
            enabled:           ($settings['csat.enabled'] ?? '0') === '1',
            tokenValidityDays: max(1, (int) ($settings['csat.token_validity_days'] ?? 7)),
            cooldownDays:      max(0, (int) ($settings['csat.cooldown_days'] ?? 14)),
            defaultSampleRate: min(100, max(1, (int) ($settings['csat.default_sample_rate'] ?? 100))),
        );
    }

    /**
     * Speichert die globale CSAT-Systemkonfiguration.
     */
    public function saveCsatSettings(CsatConfigurationDto $dto): void
    {
        $nowStr = (new \DateTimeImmutable('now', $this->utc))->format('Y-m-d H:i:s');
        $pairs = [
            'csat.enabled'             => $dto->enabled ? '1' : '0',
            'csat.token_validity_days' => (string) $dto->tokenValidityDays,
            'csat.cooldown_days'       => (string) $dto->cooldownDays,
            'csat.default_sample_rate' => (string) $dto->defaultSampleRate,
        ];

        $checkStmt = $this->pdo->prepare("SELECT COUNT(*) FROM `system_settings` WHERE `setting_key` = :key");
        $updateStmt = $this->pdo->prepare("UPDATE `system_settings` SET `setting_value` = :val, `updated_at` = :updated_at WHERE `setting_key` = :key");
        $insertStmt = $this->pdo->prepare("INSERT INTO `system_settings` (`setting_key`, `setting_value`, `created_at`, `updated_at`) VALUES (:key, :val, :created_at, :updated_at)");

        foreach ($pairs as $key => $val) {
            $checkStmt->execute([':key' => $key]);
            if ((int) $checkStmt->fetchColumn() > 0) {
                $updateStmt->execute([':key' => $key, ':val' => $val, ':updated_at' => $nowStr]);
            } else {
                $insertStmt->execute([':key' => $key, ':val' => $val, ':created_at' => $nowStr, ':updated_at' => $nowStr]);
            }
        }
    }

    public function findFeedbackByTicketId(int $ticketId): ?TicketFeedback
    {
        $stmt = $this->pdo->prepare("
            SELECT tf.*,
                   t.ticket_number,
                   t.title AS ticket_title,
                   sc.name AS service_center_name,
                   sci.name AS catalog_item_name,
                   CONCAT(u.first_name, ' ', u.last_name) AS agent_name
            FROM `ticket_feedback` tf
            JOIN `tickets` t ON tf.ticket_id = t.id
            JOIN `service_centers` sc ON tf.service_center_id = sc.id
            LEFT JOIN `service_catalog_items` sci ON tf.catalog_item_id = sci.id
            LEFT JOIN `users` u ON tf.agent_id = u.id
            WHERE tf.ticket_id = :ticket_id
            LIMIT 1
        ");
        $stmt->execute([':ticket_id' => $ticketId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->hydrate($row) : null;
    }

    public function findFeedbackByTokenHash(string $tokenHash): ?TicketFeedback
    {
        $stmt = $this->pdo->prepare("
            SELECT tf.*,
                   t.ticket_number,
                   t.title AS ticket_title,
                   sc.name AS service_center_name,
                   sci.name AS catalog_item_name,
                   CONCAT(u.first_name, ' ', u.last_name) AS agent_name
            FROM `ticket_feedback` tf
            JOIN `tickets` t ON tf.ticket_id = t.id
            JOIN `service_centers` sc ON tf.service_center_id = sc.id
            LEFT JOIN `service_catalog_items` sci ON tf.catalog_item_id = sci.id
            LEFT JOIN `users` u ON tf.agent_id = u.id
            WHERE tf.token_hash = :hash
            LIMIT 1
        ");
        $stmt->execute([':hash' => $tokenHash]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? $this->hydrate($row) : null;
    }

    public function hasFeedbackForTicket(int $ticketId): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT 1 FROM `ticket_feedback` WHERE `ticket_id` = :ticket_id LIMIT 1
        ");
        $stmt->execute([':ticket_id' => $ticketId]);

        return (bool) $stmt->fetchColumn();
    }

    /**
     * Prüft, ob ein Melder innerhalb der Cooldown-Frist bereits eine CSAT-Einladung erhalten hat.
     */
    public function hasRecentFeedbackForRequester(int $requesterId, int $cooldownDays, DateTimeImmutable $now): bool
    {
        if ($cooldownDays <= 0) {
            return false;
        }

        $cutoff = $now->modify("-{$cooldownDays} days")->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            SELECT 1
            FROM `ticket_feedback` tf
            JOIN `tickets` t ON tf.ticket_id = t.id
            WHERE t.requester_id = :requester_id
              AND tf.created_at >= :cutoff
            LIMIT 1
        ");
        $stmt->execute([
            ':requester_id' => $requesterId,
            ':cutoff'       => $cutoff,
        ]);

        return (bool) $stmt->fetchColumn();
    }

    /**
     * Legt einen neuen Feedback-Einladungs-Datensatz atomar an.
     */
    public function createInvitation(
        int $ticketId,
        int $serviceCenterId,
        ?int $catalogItemId,
        ?int $agentId,
        string $tokenHash,
        DateTimeImmutable $expiresAt,
        DateTimeImmutable $createdAt,
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO `ticket_feedback` (
                `ticket_id`,
                `service_center_id`,
                `catalog_item_id`,
                `agent_id`,
                `token_hash`,
                `token_expires_at`,
                `created_at`
            ) VALUES (
                :ticket_id,
                :service_center_id,
                :catalog_item_id,
                :agent_id,
                :token_hash,
                :token_expires_at,
                :created_at
            )
        ");

        $stmt->execute([
            ':ticket_id'         => $ticketId,
            ':service_center_id' => $serviceCenterId,
            ':catalog_item_id'   => $catalogItemId,
            ':agent_id'          => $agentId,
            ':token_hash'        => $tokenHash,
            ':token_expires_at'  => $expiresAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':created_at'        => $createdAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Speichert die vom Melder abgegebene Bewertung atomar (nur wenn noch nicht übermittelt, L-03 / F-119).
     *
     * @return bool true, wenn genau ein Datensatz atomar abgeschlossen wurde; false bei bereits genutztem Token (Race-Schutz)
     */
    public function submitFeedback(
        int $feedbackId,
        int $rating,
        ?string $comment,
        ?string $pseudonymizedIp,
        DateTimeImmutable $submittedAt,
    ): bool {
        $stmt = $this->pdo->prepare("
            UPDATE `ticket_feedback`
            SET `rating` = :rating,
                `comment` = :comment,
                `ip_address_pseudonymized` = :ip,
                `submitted_at` = :submitted_at
            WHERE `id` = :id
              AND `submitted_at` IS NULL
        ");

        $stmt->execute([
            ':id'           => $feedbackId,
            ':rating'       => $rating,
            ':comment'      => $comment,
            ':ip'           => $pseudonymizedIp,
            ':submitted_at' => $submittedAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        return $stmt->rowCount() === 1;
    }

    /**
     * Berechnet die CSAT-Metriken (Rücklaufquote, Net CSAT Score, Durchschnittsbewertung, Sternverteilung).
     *
     * @param list<int>|null $allowedServiceCenterIds
     */
    public function getMetrics(CsatReportFilterDto $filter, ?array $allowedServiceCenterIds = null): CsatMetricsDto
    {
        [$whereSql, $params] = $this->buildFilterConditions($filter, $allowedServiceCenterIds);

        // 1. Gesamtzahlen & Durchschnitte
        $sql = "
            SELECT COUNT(*) AS total_invitations,
                   COUNT(tf.submitted_at) AS total_responses,
                   AVG(CASE WHEN tf.submitted_at IS NOT NULL THEN tf.rating ELSE NULL END) AS avg_rating,
                   SUM(CASE WHEN tf.submitted_at IS NOT NULL AND tf.rating >= 4 THEN 1 ELSE 0 END) AS positive_count,
                   SUM(CASE WHEN tf.submitted_at IS NOT NULL AND tf.rating <= 2 THEN 1 ELSE 0 END) AS detractor_count
            FROM `ticket_feedback` tf
            JOIN `tickets` t ON tf.ticket_id = t.id
            WHERE 1=1 {$whereSql}
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $totalInvitations = (int) ($row['total_invitations'] ?? 0);
        $totalResponses   = (int) ($row['total_responses'] ?? 0);
        $avgRating        = $row['avg_rating'] !== null ? round((float) $row['avg_rating'], 2) : 0.0;
        $positiveCount    = (int) ($row['positive_count'] ?? 0);
        $detractorCount   = (int) ($row['detractor_count'] ?? 0);

        $responseRate = $totalInvitations > 0 ? round(($totalResponses / $totalInvitations) * 100, 1) : 0.0;
        $positiveRate = $totalResponses > 0 ? round(($positiveCount / $totalResponses) * 100, 1) : 0.0;
        $netScore     = $totalResponses > 0 ? round((($positiveCount - $detractorCount) / $totalResponses) * 100, 1) : 0.0;

        // 2. Stern-Verteilung (1 bis 5)
        $breakdownSql = "
            SELECT tf.rating, COUNT(*) as cnt
            FROM `ticket_feedback` tf
            JOIN `tickets` t ON tf.ticket_id = t.id
            WHERE tf.submitted_at IS NOT NULL {$whereSql}
            GROUP BY tf.rating
        ";

        $bStmt = $this->pdo->prepare($breakdownSql);
        $bStmt->execute($params);

        $ratingBreakdown = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
        while ($bRow = $bStmt->fetch(PDO::FETCH_ASSOC)) {
            $r = (int) $bRow['rating'];
            if (isset($ratingBreakdown[$r])) {
                $ratingBreakdown[$r] = (int) $bRow['cnt'];
            }
        }

        return new CsatMetricsDto(
            totalInvitations:    $totalInvitations,
            totalResponses:      $totalResponses,
            responseRatePercent: $responseRate,
            averageRating:       $avgRating,
            positiveRatePercent: $positiveRate,
            netCsatScore:        $netScore,
            ratingBreakdown:     $ratingBreakdown,
        );
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<TicketFeedback>
     */
    public function findFeedbacks(
        CsatReportFilterDto $filter,
        int $limit = 50,
        int $offset = 0,
        ?array $allowedServiceCenterIds = null,
    ): array {
        [$whereSql, $params] = $this->buildFilterConditions($filter, $allowedServiceCenterIds);

        $sql = "
            SELECT tf.*,
                   t.ticket_number,
                   t.title AS ticket_title,
                   sc.name AS service_center_name,
                   sci.name AS catalog_item_name,
                   CONCAT(u.first_name, ' ', u.last_name) AS agent_name
            FROM `ticket_feedback` tf
            JOIN `tickets` t ON tf.ticket_id = t.id
            JOIN `service_centers` sc ON tf.service_center_id = sc.id
            LEFT JOIN `service_catalog_items` sci ON tf.catalog_item_id = sci.id
            LEFT JOIN `users` u ON tf.agent_id = u.id
            WHERE 1=1 {$whereSql}
            ORDER BY tf.created_at DESC
            LIMIT :limit OFFSET :offset
        ";

        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrate($row);
        }

        return $items;
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     */
    public function countFeedbacks(CsatReportFilterDto $filter, ?array $allowedServiceCenterIds = null): int
    {
        [$whereSql, $params] = $this->buildFilterConditions($filter, $allowedServiceCenterIds);

        $sql = "
            SELECT COUNT(*)
            FROM `ticket_feedback` tf
            JOIN `tickets` t ON tf.ticket_id = t.id
            WHERE 1=1 {$whereSql}
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildFilterConditions(CsatReportFilterDto $filter, ?array $allowedServiceCenterIds = null): array
    {
        $whereSql = '';
        $params   = [];

        if ($filter->dateFrom !== null) {
            $whereSql .= " AND tf.created_at >= :date_from";
            $params[':date_from'] = $filter->dateFrom->setTimezone($this->utc)->format('Y-m-d H:i:s');
        }

        if ($filter->dateTo !== null) {
            $whereSql .= " AND tf.created_at <= :date_to";
            $params[':date_to'] = $filter->dateTo->setTimezone($this->utc)->format('Y-m-d H:i:s');
        }

        if ($filter->serviceCenterId !== null && $filter->serviceCenterId > 0) {
            $whereSql .= " AND tf.service_center_id = :service_center_id";
            $params[':service_center_id'] = $filter->serviceCenterId;
        }

        if ($filter->agentId !== null && $filter->agentId > 0) {
            $whereSql .= " AND tf.agent_id = :agent_id";
            $params[':agent_id'] = $filter->agentId;
        }

        if ($filter->catalogItemId !== null && $filter->catalogItemId > 0) {
            $whereSql .= " AND tf.catalog_item_id = :catalog_item_id";
            $params[':catalog_item_id'] = $filter->catalogItemId;
        }

        if ($filter->rating !== null && $filter->rating > 0) {
            $whereSql .= " AND tf.rating = :rating";
            $params[':rating'] = $filter->rating;
        }

        // Mandantentrennung für Teamleads: Beschränkung auf erlaubte Service-Center
        if ($allowedServiceCenterIds !== null) {
            if (empty($allowedServiceCenterIds)) {
                $whereSql .= " AND 1=0";
            } else {
                $placeholders = implode(',', array_map('intval', $allowedServiceCenterIds));
                $whereSql .= " AND tf.service_center_id IN ({$placeholders})";
            }
        }

        return [$whereSql, $params];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): TicketFeedback
    {
        return new TicketFeedback(
            id:                     (int) $row['id'],
            ticketId:               (int) $row['ticket_id'],
            serviceCenterId:        (int) $row['service_center_id'],
            catalogItemId:          isset($row['catalog_item_id']) && $row['catalog_item_id'] !== null ? (int) $row['catalog_item_id'] : null,
            agentId:                isset($row['agent_id']) && $row['agent_id'] !== null ? (int) $row['agent_id'] : null,
            rating:                 isset($row['rating']) && $row['rating'] !== null ? (int) $row['rating'] : null,
            comment:                isset($row['comment']) && is_string($row['comment']) ? $row['comment'] : null,
            tokenHash:              (string) $row['token_hash'],
            tokenExpiresAt:         new DateTimeImmutable((string) $row['token_expires_at'], $this->utc),
            submittedAt:            isset($row['submitted_at']) && $row['submitted_at'] !== null ? new DateTimeImmutable((string) $row['submitted_at'], $this->utc) : null,
            ipAddressPseudonymized: isset($row['ip_address_pseudonymized']) ? (string) $row['ip_address_pseudonymized'] : null,
            createdAt:              new DateTimeImmutable((string) $row['created_at'], $this->utc),
            ticketNumber:           isset($row['ticket_number']) ? (string) $row['ticket_number'] : null,
            ticketTitle:            isset($row['ticket_title']) ? (string) $row['ticket_title'] : null,
            serviceCenterName:      isset($row['service_center_name']) ? (string) $row['service_center_name'] : null,
            catalogItemName:        isset($row['catalog_item_name']) ? (string) $row['catalog_item_name'] : null,
            agentName:              isset($row['agent_name']) && trim((string) $row['agent_name']) !== '' ? (string) $row['agent_name'] : null,
        );
    }
}
