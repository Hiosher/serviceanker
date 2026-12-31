<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Models\GdprCleanupLog;
use DateTimeImmutable;
use PDO;

class ReportingRepository
{
    public function __construct(
        private PDO $pdo,
    ) {}

    /**
     * Berechnet die Mean Time to Resolve (MTTR) in Netto-Minuten.
     */
    public function calculateMttrMinutes(): int
    {
        $stmt = $this->pdo->query("
            SELECT `created_at`, `resolved_at`, `sla_paused_seconds`
            FROM `tickets`
            WHERE `status` IN ('resolved', 'closed')
              AND `resolved_at` IS NOT NULL
              AND `created_at` IS NOT NULL
        ");
        if ($stmt === false) {
            return 0;
        }

        $utc = new \DateTimeZone('UTC');
        $totalNetMinutes = 0;
        $count = 0;

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            try {
                $created = new DateTimeImmutable((string) $row['created_at'], $utc);
                $resolved = new DateTimeImmutable((string) $row['resolved_at'], $utc);
            } catch (\Throwable) {
                continue;
            }
            $grossMinutes = intdiv(max(0, $resolved->getTimestamp() - $created->getTimestamp()), 60);
            $pausedMinutes = (int) round(((int) ($row['sla_paused_seconds'] ?? 0)) / 60);
            $totalNetMinutes += max(0, $grossMinutes - $pausedMinutes);
            $count++;
        }

        return $count > 0 ? (int) round($totalNetMinutes / $count) : 0;
    }

    /**
     * Berechnet die First Contact Resolution Rate (FCR) in Prozent.
     */
    public function calculateFcrRate(): float
    {
        // Resolved Tickets
        $totalResolvedStmt = $this->pdo->query("
            SELECT COUNT(*) FROM `tickets` WHERE `status` IN ('resolved', 'closed')
        ");
        $totalResolved = (int) $totalResolvedStmt->fetchColumn();

        if ($totalResolved === 0) {
            return 100.0;
        }

        // Tickets mit maximal 1 Agenten-Antwort
        $fcrStmt = $this->pdo->query("
            SELECT COUNT(*) FROM `tickets` t
            WHERE t.`status` IN ('resolved', 'closed')
              AND (
                  SELECT COUNT(*)
                  FROM `ticket_comments` c
                  JOIN `users` u ON c.`author_id` = u.`id`
                  JOIN `roles` r ON u.`role_id` = r.`id`
                  WHERE c.`ticket_id` = t.`id` AND r.`slug` IN ('agent', 'teamlead', 'admin')
              ) <= 1
        ");
        $fcrCount = (int) $fcrStmt->fetchColumn();

        return round(($fcrCount / $totalResolved) * 100, 1);
    }

    /**
     * Berechnet den Netto-SLA-Erfüllungsgrad in Prozent.
     */
    public function calculateSlaComplianceRate(): float
    {
        try {
            $stmt = $this->pdo->query("
                SELECT
                    COUNT(*) as total_resolved,
                    SUM(CASE WHEN `sla_breached_at` IS NULL THEN 1 ELSE 0 END) as met_count
                FROM `tickets`
                WHERE `status` IN ('resolved', 'closed')
                  AND (`is_sla_exempt` = 0 AND `sla_profile_id` IS NOT NULL)
            ");
            $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : null;
        } catch (\Throwable) {
            $row = null;
        }

        $total = (int) ($row['total_resolved'] ?? 0);
        $met   = (int) ($row['met_count'] ?? 0);

        if ($total === 0) {
            return 100.0;
        }

        return round(($met / $total) * 100, 1);
    }

    /**
     * Ermittelt Kennzahlen zu fristfreien Vorgängen (F-029).
     *
     * @return array{totalTickets: int, exemptTickets: int, exemptPercentage: float}
     */
    public function getSlaExemptStats(): array
    {
        try {
            $stmt = $this->pdo->query("
                SELECT
                    COUNT(*) as total_tickets,
                    SUM(CASE WHEN `is_sla_exempt` = 1 OR `sla_profile_id` IS NULL THEN 1 ELSE 0 END) as exempt_count
                FROM `tickets`
            ");
            $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : null;
        } catch (\Throwable) {
            $row = null;
        }

        $total  = (int) ($row['total_tickets'] ?? 0);
        $exempt = (int) ($row['exempt_count'] ?? 0);
        $pct    = $total > 0 ? round(($exempt / $total) * 100, 1) : 0.0;

        return [
            'totalTickets'     => $total,
            'exemptTickets'    => $exempt,
            'exemptPercentage' => $pct,
        ];
    }

    /**
     * @return array{totalResolved: int, totalBreached: int, totalOpen: int}
     */
    public function getTicketStatusTotals(): array
    {
        $stmt = $this->pdo->query("
            SELECT
                SUM(CASE WHEN `status` IN ('resolved', 'closed') THEN 1 ELSE 0 END) as total_resolved,
                SUM(CASE WHEN `sla_breached_at` IS NOT NULL THEN 1 ELSE 0 END) as total_breached,
                SUM(CASE WHEN `status` NOT IN ('resolved', 'closed') THEN 1 ELSE 0 END) as total_open
            FROM `tickets`
        ");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return [
            'totalResolved' => (int) ($row['total_resolved'] ?? 0),
            'totalBreached' => (int) ($row['total_breached'] ?? 0),
            'totalOpen'     => (int) ($row['total_open'] ?? 0),
        ];
    }

    /**
     * @return array<string, int>
     */
    public function getBacklogByPriority(): array
    {
        $stmt = $this->pdo->query("
            SELECT `priority`, COUNT(*) as cnt
            FROM `tickets`
            WHERE `status` NOT IN ('resolved', 'closed')
            GROUP BY `priority`
        ");

        $data = ['p1_critical' => 0, 'p2_high' => 0, 'p3_medium' => 0, 'p4_low' => 0];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $data[(string) $row['priority']] = (int) $row['cnt'];
        }

        return $data;
    }

    /**
     * @return array<string, int>
     */
    public function getBacklogByStatus(): array
    {
        $stmt = $this->pdo->query("
            SELECT `status`, COUNT(*) as cnt
            FROM `tickets`
            WHERE `status` NOT IN ('resolved', 'closed')
            GROUP BY `status`
        ");

        $data = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $data[(string) $row['status']] = (int) $row['cnt'];
        }

        return $data;
    }

    /**
     * @return array<string, int>
     */
    public function getVolumeByType(): array
    {
        $stmt = $this->pdo->query("
            SELECT `type`, COUNT(*) as cnt
            FROM `tickets`
            GROUP BY `type`
        ");

        $data = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $data[(string) $row['type']] = (int) $row['cnt'];
        }

        return $data;
    }

    /**
     * Ermittelt alle für den Benutzer einsehbaren Service-Center-IDs
     * (nicht vertrauliche + direkt, per Gruppe oder per LDAP-Mapping zugewiesene Center).
     * Fail-Closed: Gibt bei DB-Fehler ein leeres Array statt null zurück.
     *
     * @return list<int>
     */
    public function findVisibleServiceCenterIdsForUser(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }
        try {
            // SA-C01: Mitgliedschaften ausschließlich aus service_center_users & custom_group_members ableiten
            $stmt = $this->pdo->prepare("
                SELECT DISTINCT sc.`id`
                FROM `service_centers` sc
                LEFT JOIN `service_center_users` scu ON scu.`service_center_id` = sc.`id` AND scu.`user_id` = :uid1
                LEFT JOIN `service_center_groups` scg_c ON scg_c.`service_center_id` = sc.`id` AND scg_c.`group_type` = 'custom'
                LEFT JOIN `custom_group_members` cgm ON cgm.`group_id` = scg_c.`custom_group_id` AND cgm.`user_id` = :uid2
                WHERE sc.`is_confidential` = 0
                   OR scu.`user_id` IS NOT NULL
                   OR cgm.`user_id` IS NOT NULL
            ");
            $stmt->execute([
                ':uid1' => $userId,
                ':uid2' => $userId,
            ]);
            $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
            return is_array($ids) ? array_values(array_map('intval', $ids)) : [];
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Berechnet sämtliche KPI-Dashboard-Kennzahlen strikt gefiltert auf die zulässigen Service-Center.
     *
     * @param list<int> $allowedCenterIds
     * @return array{
     *     mttrMinutes: int,
     *     fcrPercent: float,
     *     slaPercent: float,
     *     totals: array{totalResolved: int, totalBreached: int, totalOpen: int},
     *     byPriority: array<string, int>,
     *     byStatus: array<string, int>,
     *     byType: array<string, int>,
     *     exemptStats: array{totalTickets: int, exemptTickets: int, exemptPercentage: float}
     * }
     */
    public function getScopedKpiMetrics(array $allowedCenterIds): array
    {
        $scopeSql = '';
        $scopeParams = [];
        if ($allowedCenterIds === []) {
            $scopeSql = ' AND 1 = 0';
        } else {
            $placeholders = [];
            foreach (array_values($allowedCenterIds) as $idx => $scId) {
                $key = ':kpi_sc_' . $idx;
                $placeholders[] = $key;
                $scopeParams[$key] = (int) $scId;
            }
            $scopeSql = ' AND (t.`service_center_id` IS NULL OR t.`service_center_id` IN (' . implode(', ', $placeholders) . '))';
        }

        // 1. MTTR
        $mttrStmt = $this->pdo->prepare("
            SELECT t.`created_at`, t.`resolved_at`, t.`sla_paused_seconds`
            FROM `tickets` t
            WHERE t.`status` IN ('resolved', 'closed')
              AND t.`resolved_at` IS NOT NULL
              AND t.`created_at` IS NOT NULL
              {$scopeSql}
        ");
        $mttrStmt->execute($scopeParams);
        $utc = new \DateTimeZone('UTC');
        $totalNetMinutes = 0;
        $mttrCount = 0;
        while ($row = $mttrStmt->fetch(PDO::FETCH_ASSOC)) {
            try {
                $created = new DateTimeImmutable((string) $row['created_at'], $utc);
                $resolved = new DateTimeImmutable((string) $row['resolved_at'], $utc);
            } catch (\Throwable) {
                continue;
            }
            $grossMinutes = intdiv(max(0, $resolved->getTimestamp() - $created->getTimestamp()), 60);
            $pausedMinutes = (int) round(((int) ($row['sla_paused_seconds'] ?? 0)) / 60);
            $totalNetMinutes += max(0, $grossMinutes - $pausedMinutes);
            $mttrCount++;
        }
        $mttrMinutes = $mttrCount > 0 ? (int) round($totalNetMinutes / $mttrCount) : 0;

        // 2. FCR
        $totalResStmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM `tickets` t
            WHERE t.`status` IN ('resolved', 'closed') {$scopeSql}
        ");
        $totalResStmt->execute($scopeParams);
        $totalResolvedFcr = (int) $totalResStmt->fetchColumn();
        $fcrPercent = 100.0;
        if ($totalResolvedFcr > 0) {
            $fcrStmt = $this->pdo->prepare("
                SELECT COUNT(*) FROM `tickets` t
                WHERE t.`status` IN ('resolved', 'closed')
                  {$scopeSql}
                  AND (
                      SELECT COUNT(*)
                      FROM `ticket_comments` c
                      JOIN `users` u ON c.`author_id` = u.`id`
                      JOIN `roles` r ON u.`role_id` = r.`id`
                      WHERE c.`ticket_id` = t.`id` AND r.`slug` IN ('agent', 'teamlead', 'admin')
                  ) <= 1
            ");
            $fcrStmt->execute($scopeParams);
            $fcrPercent = round((((int) $fcrStmt->fetchColumn()) / $totalResolvedFcr) * 100, 1);
        }

        // 3. SLA Compliance
        $slaPercent = 100.0;
        try {
            $slaStmt = $this->pdo->prepare("
                SELECT
                    COUNT(*) AS total_resolved,
                    SUM(CASE WHEN t.`sla_breached_at` IS NULL THEN 1 ELSE 0 END) AS met_count
                FROM `tickets` t
                WHERE t.`status` IN ('resolved', 'closed')
                  AND (t.`is_sla_exempt` = 0 AND t.`sla_profile_id` IS NOT NULL)
                  {$scopeSql}
            ");
            $slaStmt->execute($scopeParams);
            $slaRow = $slaStmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $slaTotal = (int) ($slaRow['total_resolved'] ?? 0);
            $slaMet   = (int) ($slaRow['met_count'] ?? 0);
            if ($slaTotal > 0) {
                $slaPercent = round(($slaMet / $slaTotal) * 100, 1);
            }
        } catch (\Throwable) {
            $slaPercent = 100.0;
        }

        // 4. Status Totals
        $totStmt = $this->pdo->prepare("
            SELECT
                SUM(CASE WHEN t.`status` IN ('resolved', 'closed') THEN 1 ELSE 0 END) AS total_resolved,
                SUM(CASE WHEN t.`sla_breached_at` IS NOT NULL THEN 1 ELSE 0 END) AS total_breached,
                SUM(CASE WHEN t.`status` NOT IN ('resolved', 'closed') THEN 1 ELSE 0 END) AS total_open
            FROM `tickets` t
            WHERE 1=1 {$scopeSql}
        ");
        $totStmt->execute($scopeParams);
        $totRow = $totStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $totals = [
            'totalResolved' => (int) ($totRow['total_resolved'] ?? 0),
            'totalBreached' => (int) ($totRow['total_breached'] ?? 0),
            'totalOpen'     => (int) ($totRow['total_open'] ?? 0),
        ];

        // 5. Backlog by Priority
        $prioStmt = $this->pdo->prepare("
            SELECT t.`priority`, COUNT(*) AS cnt
            FROM `tickets` t
            WHERE t.`status` NOT IN ('resolved', 'closed') {$scopeSql}
            GROUP BY t.`priority`
        ");
        $prioStmt->execute($scopeParams);
        $byPriority = ['p1_critical' => 0, 'p2_high' => 0, 'p3_medium' => 0, 'p4_low' => 0];
        while ($row = $prioStmt->fetch(PDO::FETCH_ASSOC)) {
            $byPriority[(string) $row['priority']] = (int) $row['cnt'];
        }

        // 6. Backlog by Status
        $statusStmt = $this->pdo->prepare("
            SELECT t.`status`, COUNT(*) AS cnt
            FROM `tickets` t
            WHERE t.`status` NOT IN ('resolved', 'closed') {$scopeSql}
            GROUP BY t.`status`
        ");
        $statusStmt->execute($scopeParams);
        $byStatus = [];
        while ($row = $statusStmt->fetch(PDO::FETCH_ASSOC)) {
            $byStatus[(string) $row['status']] = (int) $row['cnt'];
        }

        // 7. Volume by Type
        $typeStmt = $this->pdo->prepare("
            SELECT t.`type`, COUNT(*) AS cnt
            FROM `tickets` t
            WHERE 1=1 {$scopeSql}
            GROUP BY t.`type`
        ");
        $typeStmt->execute($scopeParams);
        $byType = [];
        while ($row = $typeStmt->fetch(PDO::FETCH_ASSOC)) {
            $byType[(string) $row['type']] = (int) $row['cnt'];
        }

        // 8. SLA Exempt Stats
        $exemptTotal = 0;
        $exemptCount = 0;
        try {
            $exStmt = $this->pdo->prepare("
                SELECT
                    COUNT(*) AS total_tickets,
                    SUM(CASE WHEN t.`is_sla_exempt` = 1 OR t.`sla_profile_id` IS NULL THEN 1 ELSE 0 END) AS exempt_count
                FROM `tickets` t
                WHERE 1=1 {$scopeSql}
            ");
            $exStmt->execute($scopeParams);
            $exRow = $exStmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $exemptTotal = (int) ($exRow['total_tickets'] ?? 0);
            $exemptCount = (int) ($exRow['exempt_count'] ?? 0);
        } catch (\Throwable) {
            $exemptTotal = 0;
            $exemptCount = 0;
        }
        $exemptStats = [
            'totalTickets'     => $exemptTotal,
            'exemptTickets'    => $exemptCount,
            'exemptPercentage' => $exemptTotal > 0 ? round(($exemptCount / $exemptTotal) * 100, 1) : 0.0,
        ];

        return [
            'mttrMinutes' => $mttrMinutes,
            'fcrPercent'  => $fcrPercent,
            'slaPercent'  => $slaPercent,
            'totals'      => $totals,
            'byPriority'  => $byPriority,
            'byStatus'    => $byStatus,
            'byType'      => $byType,
            'exemptStats' => $exemptStats,
        ];
    }

    /**
     * Lädt Tickets für den tabellarischen Datenexport.
     *
     * @param list<int>|null $allowedCenterIds
     * @return list<array<string, mixed>>
     */
    public function findTicketsForExport(?string $startDate = null, ?string $endDate = null, ?array $allowedCenterIds = null): array
    {
        $sql = "
            SELECT t.id, t.ticket_number, t.type, t.title, t.category, t.status, t.priority,
                   u.username as requester_username,
                   CONCAT(u.first_name, ' ', u.last_name) as requester_name,
                   CONCAT(a.first_name, ' ', a.last_name) as agent_name,
                   t.created_at, t.resolved_at, t.sla_breached_at, t.sla_paused_seconds
            FROM `tickets` t
            LEFT JOIN `users` u ON t.requester_id = u.id
            LEFT JOIN `users` a ON t.assigned_agent_id = a.id
            WHERE 1=1
        ";
        $params = [];

        if ($startDate !== null && $startDate !== '') {
            $sql .= " AND t.created_at >= :start_date";
            $params[':start_date'] = $startDate . ' 00:00:00';
        }
        if ($endDate !== null && $endDate !== '') {
            $sql .= " AND t.created_at <= :end_date";
            $params[':end_date'] = $endDate . ' 23:59:59';
        }
        if ($allowedCenterIds !== null) {
            if (empty($allowedCenterIds)) {
                return [];
            }
            $placeholders = implode(',', array_map('intval', $allowedCenterIds));
            $sql .= " AND t.service_center_id IN ({$placeholders})";
        }

        $sql .= " ORDER BY t.created_at DESC LIMIT 5000";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lädt Audit-Logs für Revisions- & Compliance-Nachweise.
     *
     * @return list<array<string, mixed>>
     */
    public function findAuditLogsForExport(?string $startDate = null, ?string $endDate = null): array
    {
        $sql = "
            SELECT al.id, al.created_at, al.action, al.entity_type, al.entity_id,
                   al.actor_user_id, u.username, CONCAT(u.first_name, ' ', u.last_name) as user_name,
                   al.old_values, al.new_values, al.ip_address
            FROM `audit_logs` al
            LEFT JOIN `users` u ON al.actor_user_id = u.id
            WHERE 1=1
        ";
        $params = [];

        if ($startDate !== null && $startDate !== '') {
            $sql .= " AND al.created_at >= :start_date";
            $params[':start_date'] = $startDate . ' 00:00:00';
        }
        if ($endDate !== null && $endDate !== '') {
            $sql .= " AND al.created_at <= :end_date";
            $params[':end_date'] = $endDate . ' 23:59:59';
        }

        $sql .= " ORDER BY al.created_at DESC LIMIT 10000";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lädt CSAT-Bewertungsdaten für den Export, aufgeschlüsselt nach Service-Center und Leistung.
     *
     * @param list<int>|null $allowedCenterIds
     * @return list<array<string, mixed>>
     */
    public function findCsatFeedbackForExport(?string $startDate = null, ?string $endDate = null, ?array $allowedCenterIds = null): array
    {
        $sql = "
            SELECT tf.id,
                   t.ticket_number,
                   t.title AS ticket_title,
                   sc.name AS service_center_name,
                   sci.name AS catalog_item_name,
                   CONCAT(u.first_name, ' ', u.last_name) AS agent_name,
                   tf.rating,
                   tf.comment,
                   tf.created_at AS invitation_created_at,
                   tf.submitted_at
            FROM `ticket_feedback` tf
            JOIN `tickets` t ON tf.ticket_id = t.id
            JOIN `service_centers` sc ON tf.service_center_id = sc.id
            LEFT JOIN `service_catalog_items` sci ON tf.catalog_item_id = sci.id
            LEFT JOIN `users` u ON tf.agent_id = u.id
            WHERE tf.submitted_at IS NOT NULL
        ";
        $params = [];

        if ($startDate !== null && $startDate !== '') {
            $sql .= " AND tf.submitted_at >= :start_date";
            $params[':start_date'] = $startDate . ' 00:00:00';
        }
        if ($endDate !== null && $endDate !== '') {
            $sql .= " AND tf.submitted_at <= :end_date";
            $params[':end_date'] = $endDate . ' 23:59:59';
        }

        if ($allowedCenterIds !== null) {
            if (empty($allowedCenterIds)) {
                return [];
            }
            $placeholders = implode(',', array_map('intval', $allowedCenterIds));
            $sql .= " AND tf.service_center_id IN ({$placeholders})";
        }

        $sql .= " ORDER BY tf.submitted_at DESC LIMIT 5000";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // =========================================================================
    // DSGVO-Pseudonymisierungs-Routinen (Datenbankoperationen)
    // =========================================================================

    /**
     * Findet inaktive oder zur Löschung vorgemerkte Benutzer älter als Cutoff-Datum.
     *
     * @return list<array{id: int, username: string, email: string}>
     */
    public function findUsersForAnonymization(DateTimeImmutable $cutoffDate): array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, username, email
            FROM `users`
            WHERE `is_active` = 0
              AND `is_anonymized` = 0
              AND `updated_at` <= :cutoff
        ");
        $stmt->execute([':cutoff' => $cutoffDate->format('Y-m-d H:i:s')]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function anonymizeUser(int $userId): void
    {
        $oldEmail = null;
        try {
            $emailStmt = $this->pdo->prepare("SELECT `email` FROM `users` WHERE `id` = :id LIMIT 1");
            if ($emailStmt !== false && $emailStmt->execute([':id' => $userId])) {
                $fetched = $emailStmt->fetchColumn();
                if (is_string($fetched) && $fetched !== '') {
                    $oldEmail = $fetched;
                }
            }
        } catch (\Throwable) {
            // Ignorieren falls Minimalschema
        }

        $pseudonym = "anonymized-user-{$userId}";
        $pseudoEmail = "{$pseudonym}@dsgvo-geloescht.local";

        $stmt = $this->pdo->prepare("
            UPDATE `users`
            SET `username` = :username,
                `email` = :email,
                `first_name` = 'Ehemaliger',
                `last_name` = 'Mitarbeiter (DSGVO)',
                `phone` = NULL,
                `department` = 'Archiv',
                `password_hash` = 'DELETED',
                `is_active` = 0,
                `totp_enabled` = 0,
                `totp_secret_encrypted` = NULL,
                `totp_recovery_codes_hash` = NULL,
                `is_anonymized` = 1,
                `anonymized_at` = UTC_TIMESTAMP()
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':username' => $pseudonym,
            ':email'    => $pseudoEmail,
            ':id'       => $userId,
        ]);

        // Externe Identitäts-IDs (OIDC/LDAP/SCIM) sowie Standort- & persönliche CI-Zuordnungen bereinigen (F-126)
        try {
            $this->pdo->prepare("
                UPDATE `users`
                SET `oidc_sub` = NULL,
                    `ldap_dn` = NULL,
                    `ldap_guid` = NULL,
                    `scim_external_id` = NULL,
                    `location_id` = NULL
                WHERE `id` = :id
            ")->execute([':id' => $userId]);
        } catch (\Throwable) {
            try {
                $this->pdo->prepare("
                    UPDATE `users`
                    SET `oidc_sub` = NULL,
                        `ldap_dn` = NULL,
                        `ldap_guid` = NULL,
                        `scim_external_id` = NULL
                    WHERE `id` = :id
                ")->execute([':id' => $userId]);
            } catch (\Throwable) {
                // Optionales Feld-Scrubbing
            }
        }

        // Persönliche CI-Zuweisungen lösen & Namens-Snapshots in der Ausgabehistorie pseudonymisieren (Art. 17 DSGVO, F-126)
        try {
            $nowUtc = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            $assignRepo = new CiUserAssignmentRepository($this->pdo);
            $assignRepo->closeAllActiveForUser($userId, null, 'DSGVO-Anonymisierung', $nowUtc);
            $assignRepo->anonymizeUserSnapshots($userId, "Ehemaliger Mitarbeiter (DSGVO #{$userId})", $nowUtc);
            (new CmdbRepository($this->pdo))->clearAssignedUserForUser($userId, $nowUtc);
            (new TicketRepository($this->pdo))->scrubRequesterLocationInSnapshotsForUser($userId);
        } catch (\Throwable) {
            // Tolerant falls Tabellen im Minimaltest nicht existieren
        }

        // Passwort-Reset-Metadaten (IP/User-Agent) und Status-Broadcast-Abos bereinigen (SA-AUD-H09, Art. 17 DSGVO)
        foreach ([
            "UPDATE `password_resets` SET `ip_address` = NULL, `user_agent` = NULL WHERE `user_id` = :uid",
            "DELETE FROM `service_broadcast_subscribers` WHERE `user_id` = :uid",
        ] as $userCleanupSql) {
            try {
                $this->pdo->prepare($userCleanupSql)->execute([':uid' => $userId]);
            } catch (\Throwable) {
                // Tolerant falls Tabelle im Minimaltest nicht existiert
            }
        }

        if ($oldEmail !== null) {
            $escapedLike = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $oldEmail) . '%';

            // Broadcast-Abos per E-Mail entfernen
            try {
                $this->pdo->prepare("DELETE FROM `service_broadcast_subscribers` WHERE `email` = :old_email")
                    ->execute([':old_email' => $oldEmail]);
            } catch (\Throwable) {
            }

            // ticket_emails (Sender, Empfänger, Namen, CC)
            try {
                $this->pdo->prepare(
                    "UPDATE `ticket_emails` SET `sender_email` = :pseudo, `sender_name` = '[DSGVO-Bereinigt]' WHERE `sender_email` = :old_email"
                )->execute([':pseudo' => $pseudoEmail, ':old_email' => $oldEmail]);
            } catch (\Throwable) {
                try {
                    $this->pdo->prepare("UPDATE `ticket_emails` SET `sender_email` = :pseudo WHERE `sender_email` = :old_email")
                        ->execute([':pseudo' => $pseudoEmail, ':old_email' => $oldEmail]);
                } catch (\Throwable) {
                }
            }
            try {
                $this->pdo->prepare(
                    "UPDATE `ticket_emails` SET `recipient_email` = :pseudo, `recipient_name` = '[DSGVO-Bereinigt]' WHERE `recipient_email` = :old_email"
                )->execute([':pseudo' => $pseudoEmail, ':old_email' => $oldEmail]);
            } catch (\Throwable) {
                try {
                    $this->pdo->prepare("UPDATE `ticket_emails` SET `recipient_email` = :pseudo WHERE `recipient_email` = :old_email")
                        ->execute([':pseudo' => $pseudoEmail, ':old_email' => $oldEmail]);
                } catch (\Throwable) {
                }
            }
            try {
                $this->pdo->prepare("UPDATE `ticket_emails` SET `cc_emails` = NULL WHERE `cc_emails` LIKE :old_email_like ESCAPE '!'")
                    ->execute([':old_email_like' => $escapedLike]);
            } catch (\Throwable) {
            }

            // mail_queue (Empfänger, Name, Betreff & Body-Text)
            try {
                $this->pdo->prepare(
                    "UPDATE `mail_queue` SET `recipient_email` = :pseudo, `recipient_name` = '[DSGVO-Bereinigt]', `subject` = '[DSGVO-Bereinigt]', `body_text` = '[DSGVO-Bereinigt]' WHERE `recipient_email` = :old_email"
                )->execute([':pseudo' => $pseudoEmail, ':old_email' => $oldEmail]);
            } catch (\Throwable) {
                try {
                    $this->pdo->prepare("UPDATE `mail_queue` SET `recipient_email` = :pseudo WHERE `recipient_email` = :old_email")
                        ->execute([':pseudo' => $pseudoEmail, ':old_email' => $oldEmail]);
                } catch (\Throwable) {
                }
            }

            // mail_ingest_logs (Absender, Betreff, rohe Header & Quarantäne-Inhalte)
            try {
                $this->pdo->prepare(
                    "UPDATE `mail_ingest_logs` SET `sender_email` = :pseudo, `subject` = '[DSGVO-Bereinigt]', `raw_headers` = NULL, `quarantine_from_name` = NULL, `quarantine_cc_emails` = NULL, `quarantine_body_text` = NULL WHERE `sender_email` = :old_email"
                )->execute([':pseudo' => $pseudoEmail, ':old_email' => $oldEmail]);
            } catch (\Throwable) {
                try {
                    $this->pdo->prepare(
                        "UPDATE `mail_ingest_logs` SET `sender_email` = :pseudo, `subject` = '[DSGVO-Bereinigt]', `raw_headers` = NULL WHERE `sender_email` = :old_email"
                    )->execute([':pseudo' => $pseudoEmail, ':old_email' => $oldEmail]);
                } catch (\Throwable) {
                    try {
                        $this->pdo->prepare(
                            "UPDATE `mail_ingest_logs` SET `sender_email` = :pseudo, `subject` = '[DSGVO-Bereinigt]' WHERE `sender_email` = :old_email"
                        )->execute([':pseudo' => $pseudoEmail, ':old_email' => $oldEmail]);
                    } catch (\Throwable) {
                    }
                }
            }
            try {
                $this->pdo->prepare("UPDATE `mail_ingest_logs` SET `quarantine_cc_emails` = NULL WHERE `quarantine_cc_emails` LIKE :old_email_like ESCAPE '!'")
                    ->execute([':old_email_like' => $escapedLike]);
            } catch (\Throwable) {
            }

            // change_emails & app_procurement_emails (Absender, Empfänger, CC, Body)
            foreach ([
                "UPDATE `change_emails` SET `from_email` = :pseudo, `body_text` = '[DSGVO-Bereinigt]' WHERE `from_email` = :old_email",
                "UPDATE `change_emails` SET `to_email` = :pseudo, `body_text` = '[DSGVO-Bereinigt]' WHERE `to_email` = :old_email",
                "UPDATE `app_procurement_emails` SET `from_email` = :pseudo, `from_name` = '[DSGVO-Bereinigt]', `body_text` = '[DSGVO-Bereinigt]' WHERE `from_email` = :old_email",
                "UPDATE `app_procurement_emails` SET `to_email` = :pseudo, `to_name` = '[DSGVO-Bereinigt]', `body_text` = '[DSGVO-Bereinigt]' WHERE `to_email` = :old_email",
            ] as $emailSql) {
                try {
                    $this->pdo->prepare($emailSql)->execute([':pseudo' => $pseudoEmail, ':old_email' => $oldEmail]);
                } catch (\Throwable) {
                }
            }
            foreach ([
                "UPDATE `change_emails` SET `cc_emails` = NULL WHERE `cc_emails` LIKE :old_email_like ESCAPE '!'",
                "UPDATE `app_procurement_emails` SET `cc_emails` = NULL WHERE `cc_emails` LIKE :old_email_like ESCAPE '!'",
            ] as $ccSql) {
                try {
                    $this->pdo->prepare($ccSql)->execute([':old_email_like' => $escapedLike]);
                } catch (\Throwable) {
                }
            }
        }
    }

    /**
     * Findet geschlossene Tickets älter als Cutoff-Datum für Text-Scrubbing.
     *
     * @return list<int>
     */
    public function findClosedTicketIdsOlderThan(DateTimeImmutable $cutoffDate): array
    {
        $stmt = $this->pdo->prepare("
            SELECT id
            FROM `tickets`
            WHERE `status` = 'closed'
              AND `closed_at` <= :cutoff
              AND `description` NOT LIKE '[DSGVO-Bereinigt]%'
        ");
        $stmt->execute([':cutoff' => $cutoffDate->format('Y-m-d H:i:s')]);

        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function scrubTicketDetails(int $ticketId): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `title` = '[DSGVO-Bereinigt]',
                `description` = '[DSGVO-Bereinigt]: Personenbezogene Daten nach Ablauf der Aufbewahrungsfrist bereinigt.',
                `resolution_summary` = '[DSGVO-Bereinigt]',
                `custom_fields` = NULL
            WHERE `id` = :id
        ");
        $stmt->execute([':id' => $ticketId]);

        // Gecachte KI-Zusammenfassung bereinigen (SA-AUD-H09, optional im Minimalschema)
        try {
            $this->pdo->prepare("
                UPDATE `tickets`
                SET `ai_summary` = NULL,
                    `ai_summary_generated_at` = NULL
                WHERE `id` = :id
            ")->execute([':id' => $ticketId]);
        } catch (\Throwable) {
            // Tolerant falls KI-Spalten im Minimaltest fehlen
        }

        // Auch Kommentare des Tickets scrubben
        $this->pdo->prepare("
            UPDATE `ticket_comments`
            SET `body` = '[DSGVO-Bereinigt]'
            WHERE `ticket_id` = :id
        ")->execute([':id' => $ticketId]);

        // Ticket-E-Mails scrubben (inkl. Absender-/Empfänger-Namen & CC)
        try {
            $this->pdo->prepare("
                UPDATE `ticket_emails`
                SET `subject` = '[DSGVO-Bereinigt]',
                    `body_text` = '[DSGVO-Bereinigt]',
                    `body_html` = NULL,
                    `sender_email` = 'dsgvo-bereinigt@dsgvo-geloescht.local',
                    `sender_name` = '[DSGVO-Bereinigt]',
                    `recipient_email` = 'dsgvo-bereinigt@dsgvo-geloescht.local',
                    `recipient_name` = '[DSGVO-Bereinigt]',
                    `cc_emails` = NULL
                WHERE `ticket_id` = :id
            ")->execute([':id' => $ticketId]);
        } catch (\Throwable) {
            try {
                $this->pdo->prepare("
                    UPDATE `ticket_emails`
                    SET `subject` = '[DSGVO-Bereinigt]',
                        `body_text` = '[DSGVO-Bereinigt]',
                        `body_html` = NULL,
                        `sender_email` = 'dsgvo-bereinigt@dsgvo-geloescht.local',
                        `recipient_email` = 'dsgvo-bereinigt@dsgvo-geloescht.local'
                    WHERE `ticket_id` = :id
                ")->execute([':id' => $ticketId]);
            } catch (\Throwable) {
                // Tolerant falls Tabelle im Minimaltest fehlt
            }
        }

        // Ticketbezogene Einträge in mail_queue scrubben (SA-AUD-H09)
        try {
            $this->pdo->prepare("
                UPDATE `mail_queue`
                SET `recipient_email` = 'dsgvo-bereinigt@dsgvo-geloescht.local',
                    `recipient_name` = '[DSGVO-Bereinigt]',
                    `subject` = '[DSGVO-Bereinigt]',
                    `body_text` = '[DSGVO-Bereinigt]'
                WHERE `ticket_id` = :id
            ")->execute([':id' => $ticketId]);
        } catch (\Throwable) {
        }

        // Ticketbezogene Einträge in mail_ingest_logs scrubben (inkl. roher Header & Quarantäne-Text)
        try {
            $this->pdo->prepare("
                UPDATE `mail_ingest_logs`
                SET `sender_email` = 'dsgvo-bereinigt@dsgvo-geloescht.local',
                    `subject` = '[DSGVO-Bereinigt]',
                    `raw_headers` = NULL,
                    `quarantine_from_name` = NULL,
                    `quarantine_cc_emails` = NULL,
                    `quarantine_body_text` = NULL
                WHERE `ticket_id` = :id1
                   OR (`matched_entity_type` = 'ticket' AND `matched_entity_id` = :id2)
            ")->execute([':id1' => $ticketId, ':id2' => $ticketId]);
        } catch (\Throwable) {
            try {
                $this->pdo->prepare("
                    UPDATE `mail_ingest_logs`
                    SET `sender_email` = 'dsgvo-bereinigt@dsgvo-geloescht.local',
                        `subject` = '[DSGVO-Bereinigt]',
                        `raw_headers` = NULL
                    WHERE `ticket_id` = :id
                ")->execute([':id' => $ticketId]);
            } catch (\Throwable) {
                try {
                    $this->pdo->prepare("
                        UPDATE `mail_ingest_logs`
                        SET `sender_email` = 'dsgvo-bereinigt@dsgvo-geloescht.local',
                            `subject` = '[DSGVO-Bereinigt]'
                        WHERE `ticket_id` = :id
                    ")->execute([':id' => $ticketId]);
                } catch (\Throwable) {
                }
            }
        }

        // Zuarbeiten, Wiedervorlagen und Genehmigungsbegründungen des Tickets scrubben (SA-AUD-H09)
        try {
            $this->pdo->prepare("
                UPDATE `ticket_collaborations`
                SET `request_note` = '[DSGVO-Bereinigt]',
                    `completion_note` = CASE WHEN `completion_note` IS NOT NULL THEN '[DSGVO-Bereinigt]' ELSE NULL END,
                    `removal_reason` = CASE WHEN `removal_reason` IS NOT NULL THEN '[DSGVO-Bereinigt]' ELSE NULL END
                WHERE `ticket_id` = :id
            ")->execute([':id' => $ticketId]);
        } catch (\Throwable) {
        }

        try {
            $this->pdo->prepare("
                UPDATE `ticket_follow_ups`
                SET `note` = NULL,
                    `history_json` = NULL
                WHERE `ticket_id` = :id
            ")->execute([':id' => $ticketId]);
        } catch (\Throwable) {
        }

        try {
            $this->pdo->prepare("
                UPDATE `ticket_approvals`
                SET `comment` = CASE WHEN `comment` IS NOT NULL THEN '[DSGVO-Bereinigt]' ELSE NULL END,
                    `request_reason` = CASE WHEN `request_reason` IS NOT NULL THEN '[DSGVO-Bereinigt]' ELSE NULL END
                WHERE `ticket_id` = :id
            ")->execute([':id' => $ticketId]);
        } catch (\Throwable) {
            try {
                $this->pdo->prepare("
                    UPDATE `ticket_approvals`
                    SET `comment` = CASE WHEN `comment` IS NOT NULL THEN '[DSGVO-Bereinigt]' ELSE NULL END
                    WHERE `ticket_id` = :id
                ")->execute([':id' => $ticketId]);
            } catch (\Throwable) {
            }
        }

        // Auch CSAT-Kundenfeedback des Tickets pseudonymisieren (Freitextkommentar & IP entfernen, Bewertung bleibt für Metriken erhalten)
        $this->pdo->prepare("
            UPDATE `ticket_feedback`
            SET `comment` = NULL,
                `ip_address_pseudonymized` = NULL
            WHERE `ticket_id` = :id
        ")->execute([':id' => $ticketId]);
    }

    /**
     * @return list<array{id: int, stored_uuid_filename: string}>
     */
    public function findAttachmentsForDeletion(DateTimeImmutable $cutoffDate): array
    {
        $stmt = $this->pdo->prepare("
            SELECT a.id, a.stored_uuid_filename
            FROM `ticket_attachments` a
            JOIN `tickets` t ON a.ticket_id = t.id
            WHERE t.status = 'closed'
              AND t.closed_at <= :cutoff
        ");
        $stmt->execute([':cutoff' => $cutoffDate->format('Y-m-d H:i:s')]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function deleteAttachmentRecord(int $attachmentId): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM `ticket_attachments` WHERE `id` = :id");
        $stmt->execute([':id' => $attachmentId]);
    }

    public function insertGdprCleanupLog(
        int $retentionDays,
        int $usersAnonymized,
        int $ticketsScrubbed,
        int $commentsScrubbed,
        int $attachmentsDeleted,
        string $status,
        string $details,
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO `gdpr_cleanup_logs`
                (`retention_days`, `users_anonymized`, `tickets_scrubbed`, `comments_scrubbed`, `attachments_deleted`, `status`, `details`, `executed_at`)
            VALUES
                (:retention_days, :users_anonymized, :tickets_scrubbed, :comments_scrubbed, :attachments_deleted, :status, :details, UTC_TIMESTAMP())
        ");
        $stmt->execute([
            ':retention_days'      => $retentionDays,
            ':users_anonymized'    => $usersAnonymized,
            ':tickets_scrubbed'    => $ticketsScrubbed,
            ':comments_scrubbed'   => $commentsScrubbed,
            ':attachments_deleted' => $attachmentsDeleted,
            ':status'              => $status,
            ':details'             => $details,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return list<GdprCleanupLog>
     */
    public function findRecentGdprLogs(int $limit = 20): array
    {
        $safeLimit = max(1, min(500, $limit));
        $stmt = $this->pdo->prepare("
            SELECT * FROM `gdpr_cleanup_logs`
            ORDER BY `executed_at` DESC
            LIMIT :limit
        ");
        $stmt->bindValue(':limit', $safeLimit, PDO::PARAM_INT);
        $stmt->execute();

        $logs = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $logs[] = GdprCleanupLog::fromDatabaseRow($row);
        }

        return $logs;
    }
}
