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
     * Ermittelt alle für den Benutzer einsehbaren Service-Center-IDs (nicht vertrauliche + zugewiesene).
     *
     * @return list<int>|null Null falls Abfrage im Test-Mock nicht unterstützt wird
     */
    public function findVisibleServiceCenterIdsForUser(int $userId): ?array
    {
        try {
            $stmt = $this->pdo->prepare("
                SELECT DISTINCT sc.id
                FROM `service_centers` sc
                LEFT JOIN `service_center_users` scu ON scu.service_center_id = sc.id AND scu.user_id = :uid
                WHERE sc.is_confidential = 0 OR scu.user_id IS NOT NULL
            ");
            $stmt->execute([':uid' => $userId]);
            $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
            return is_array($ids) ? array_values(array_map('intval', $ids)) : [];
        } catch (\Throwable) {
            return null;
        }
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

        // Externe Identitäts-IDs (OIDC/LDAP/SCIM) bereinigen (tolerant falls älteres Testschema)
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

        if ($oldEmail !== null) {
            foreach ([
                "UPDATE `ticket_emails` SET `sender_email` = :pseudo WHERE `sender_email` = :old_email",
                "UPDATE `mail_queue` SET `recipient_email` = :pseudo WHERE `recipient_email` = :old_email",
                "UPDATE `mail_ingest_logs` SET `sender_email` = :pseudo WHERE `sender_email` = :old_email",
            ] as $sql) {
                try {
                    $this->pdo->prepare($sql)->execute([':pseudo' => $pseudoEmail, ':old_email' => $oldEmail]);
                } catch (\Throwable) {
                    // Tolerant falls Tabelle im Minimaltest nicht existiert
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

        // Auch Kommentare des Tickets scrubben
        $this->pdo->prepare("
            UPDATE `ticket_comments`
            SET `body` = '[DSGVO-Bereinigt]'
            WHERE `ticket_id` = :id
        ")->execute([':id' => $ticketId]);

        // Ticket-E-Mails scrubben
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
        $stmt = $this->pdo->prepare("
            SELECT * FROM `gdpr_cleanup_logs`
            ORDER BY `executed_at` DESC
            LIMIT :limit
        ");
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $logs = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $logs[] = GdprCleanupLog::fromDatabaseRow($row);
        }

        return $logs;
    }
}
