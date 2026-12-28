<?php

declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\MailMonitorStatsDto;
use App\Enums\MailQuarantineStatus;
use App\Enums\MailQueueStatus;
use App\Models\MailIngestLog;
use App\Models\MailQuarantineAttachment;
use App\Models\MailQueueItem;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class MailMonitorRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    /**
     * @return list<MailQueueItem>
     */
    public function findQueueItems(
        ?MailQueueStatus $status = null,
        ?int $serviceCenterId = null,
        ?string $search = null,
        int $limit = 50,
        int $offset = 0,
    ): array {
        $where = [];
        $params = [];

        if ($status !== null) {
            $where[] = "mq.`status` = :status";
            $params[':status'] = $status->value;
        }

        if ($serviceCenterId !== null) {
            $where[] = "mq.`service_center_id` = :service_center_id";
            $params[':service_center_id'] = $serviceCenterId;
        }

        if ($search !== null && trim($search) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($search));
            $term = '%' . $escaped . '%';
            $where[] = "(mq.`recipient_email` LIKE :search1 ESCAPE '!' OR mq.`subject` LIKE :search2 ESCAPE '!' OR mq.`message_id_header` LIKE :search3 ESCAPE '!')";
            $params[':search1'] = $term;
            $params[':search2'] = $term;
            $params[':search3'] = $term;
        }

        $whereClause = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';
        $safeLimit  = max(1, min(250, $limit));
        $safeOffset = max(0, $offset);

        $sql = "
            SELECT
                mq.*,
                sc.name AS service_center_name,
                ma.name AS mail_account_name,
                t.ticket_number AS ticket_number,
                CONCAT(u.first_name, ' ', u.last_name) AS cancelled_by_user_name
            FROM `mail_queue` mq
            LEFT JOIN `service_centers` sc ON sc.id = mq.service_center_id
            LEFT JOIN `mail_accounts` ma ON ma.id = mq.mail_account_id
            LEFT JOIN `tickets` t ON t.id = mq.ticket_id
            LEFT JOIN `users` u ON u.id = mq.cancelled_by_user_id
            {$whereClause}
            ORDER BY mq.id DESC
            LIMIT {$safeLimit} OFFSET {$safeOffset}
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrateQueueItem($row);
        }

        return $items;
    }

    /**
     * Scoped-Variante von findQueueItems() mit strikter Mandanten-/Vertraulichkeits-Isolation.
     *
     * @param list<int>|null $allowedServiceCenterIds Strikte Positivliste erlaubter Service-Center (z. B. Teamlead); [] = kein Zugriff
     * @param list<int> $memberServiceCenterIds Eigene Service-Center-Mitgliedschaften bei $restrictConfidential = true
     * @return list<MailQueueItem>
     */
    public function findScopedQueueItems(
        ?MailQueueStatus $status = null,
        ?int $serviceCenterId = null,
        ?string $search = null,
        int $limit = 50,
        int $offset = 0,
        ?array $allowedServiceCenterIds = null,
        bool $restrictConfidential = false,
        array $memberServiceCenterIds = [],
        bool $includeUnscopedSystemMails = true,
    ): array {
        if ($allowedServiceCenterIds !== null && $allowedServiceCenterIds === []) {
            return [];
        }

        $where = [];
        $params = [];

        if ($status !== null) {
            $where[] = "mq.`status` = :status";
            $params[':status'] = $status->value;
        }

        if ($serviceCenterId !== null) {
            $where[] = "mq.`service_center_id` = :service_center_id";
            $params[':service_center_id'] = $serviceCenterId;
        }

        $this->appendScopeClause(
            alias:                      'mq',
            where:                      $where,
            params:                     $params,
            allowedServiceCenterIds:    $allowedServiceCenterIds,
            restrictConfidential:       $restrictConfidential,
            memberServiceCenterIds:     $memberServiceCenterIds,
            includeUnscopedSystemMails: $includeUnscopedSystemMails,
        );

        if ($search !== null && trim($search) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($search));
            $term = '%' . $escaped . '%';
            $where[] = "(mq.`recipient_email` LIKE :search1 ESCAPE '!' OR mq.`subject` LIKE :search2 ESCAPE '!' OR mq.`message_id_header` LIKE :search3 ESCAPE '!')";
            $params[':search1'] = $term;
            $params[':search2'] = $term;
            $params[':search3'] = $term;
        }

        $whereClause = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';
        $safeLimit  = max(1, min(250, $limit));
        $safeOffset = max(0, $offset);

        $sql = "
            SELECT
                mq.*,
                sc.name AS service_center_name,
                ma.name AS mail_account_name,
                t.ticket_number AS ticket_number,
                CONCAT(u.first_name, ' ', u.last_name) AS cancelled_by_user_name
            FROM `mail_queue` mq
            LEFT JOIN `service_centers` sc ON sc.id = mq.service_center_id
            LEFT JOIN `mail_accounts` ma ON ma.id = mq.mail_account_id
            LEFT JOIN `tickets` t ON t.id = mq.ticket_id
            LEFT JOIN `users` u ON u.id = mq.cancelled_by_user_id
            {$whereClause}
            ORDER BY mq.id DESC
            LIMIT {$safeLimit} OFFSET {$safeOffset}
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrateQueueItem($row);
        }

        return $items;
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @param list<int> $memberServiceCenterIds
     */
    public function countScopedQueueItems(
        ?MailQueueStatus $status = null,
        ?int $serviceCenterId = null,
        ?string $search = null,
        ?array $allowedServiceCenterIds = null,
        bool $restrictConfidential = false,
        array $memberServiceCenterIds = [],
        bool $includeUnscopedSystemMails = true,
    ): int {
        if ($allowedServiceCenterIds !== null && $allowedServiceCenterIds === []) {
            return 0;
        }

        $where = [];
        $params = [];

        if ($status !== null) {
            $where[] = "mq.`status` = :status";
            $params[':status'] = $status->value;
        }

        if ($serviceCenterId !== null) {
            $where[] = "mq.`service_center_id` = :service_center_id";
            $params[':service_center_id'] = $serviceCenterId;
        }

        $this->appendScopeClause(
            alias:                      'mq',
            where:                      $where,
            params:                     $params,
            allowedServiceCenterIds:    $allowedServiceCenterIds,
            restrictConfidential:       $restrictConfidential,
            memberServiceCenterIds:     $memberServiceCenterIds,
            includeUnscopedSystemMails: $includeUnscopedSystemMails,
        );

        if ($search !== null && trim($search) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($search));
            $term = '%' . $escaped . '%';
            $where[] = "(mq.`recipient_email` LIKE :search1 ESCAPE '!' OR mq.`subject` LIKE :search2 ESCAPE '!' OR mq.`message_id_header` LIKE :search3 ESCAPE '!')";
            $params[':search1'] = $term;
            $params[':search2'] = $term;
            $params[':search3'] = $term;
        }

        $whereClause = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM `mail_queue` mq
            LEFT JOIN `service_centers` sc ON sc.id = mq.service_center_id
            {$whereClause}
        ");
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    public function countQueueItems(
        ?MailQueueStatus $status = null,
        ?int $serviceCenterId = null,
        ?string $search = null,
    ): int {
        $where = [];
        $params = [];

        if ($status !== null) {
            $where[] = "mq.`status` = :status";
            $params[':status'] = $status->value;
        }

        if ($serviceCenterId !== null) {
            $where[] = "mq.`service_center_id` = :service_center_id";
            $params[':service_center_id'] = $serviceCenterId;
        }

        if ($search !== null && trim($search) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($search));
            $term = '%' . $escaped . '%';
            $where[] = "(mq.`recipient_email` LIKE :search1 ESCAPE '!' OR mq.`subject` LIKE :search2 ESCAPE '!' OR mq.`message_id_header` LIKE :search3 ESCAPE '!')";
            $params[':search1'] = $term;
            $params[':search2'] = $term;
            $params[':search3'] = $term;
        }

        $whereClause = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM `mail_queue` mq {$whereClause}");
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    public function findQueueItemById(int $id): ?MailQueueItem
    {
        $stmt = $this->pdo->prepare("
            SELECT
                mq.*,
                sc.name AS service_center_name,
                ma.name AS mail_account_name,
                t.ticket_number AS ticket_number,
                CONCAT(u.first_name, ' ', u.last_name) AS cancelled_by_user_name
            FROM `mail_queue` mq
            LEFT JOIN `service_centers` sc ON sc.id = mq.service_center_id
            LEFT JOIN `mail_accounts` ma ON ma.id = mq.mail_account_id
            LEFT JOIN `tickets` t ON t.id = mq.ticket_id
            LEFT JOIN `users` u ON u.id = mq.cancelled_by_user_id
            WHERE mq.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrateQueueItem($row) : null;
    }

    public function retryQueueItem(int $id, DateTimeImmutable $scheduledAtUtc, DateTimeImmutable $nowUtc): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE `mail_queue`
            SET
                `status`          = :queued_status,
                `attempts`        = 0,
                `scheduled_at`    = :scheduled_at,
                `last_retried_at` = :now,
                `last_error`      = NULL
            WHERE `id` = :id
        ");

        return $stmt->execute([
            ':queued_status' => MailQueueStatus::QUEUED->value,
            ':scheduled_at'  => $scheduledAtUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':now'           => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':id'            => $id,
        ]);
    }

    public function retryFailedBatch(?int $serviceCenterId, DateTimeImmutable $scheduledAtUtc, DateTimeImmutable $nowUtc): int
    {
        $where = ["`status` = :failed_status"];
        $params = [
            ':failed_status' => MailQueueStatus::FAILED->value,
            ':queued_status' => MailQueueStatus::QUEUED->value,
            ':scheduled_at'  => $scheduledAtUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':now'           => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ];

        if ($serviceCenterId !== null) {
            $where[] = "`service_center_id` = :service_center_id";
            $params[':service_center_id'] = $serviceCenterId;
        }

        $whereClause = implode(' AND ', $where);

        $sql = "
            UPDATE `mail_queue`
            SET
                `status`          = :queued_status,
                `attempts`        = 0,
                `scheduled_at`    = :scheduled_at,
                `last_retried_at` = :now,
                `last_error`      = NULL
            WHERE {$whereClause}
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->rowCount();
    }

    public function cancelQueueItem(int $id, int $userId, DateTimeImmutable $cancelledAtUtc): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE `mail_queue`
            SET
                `status`               = :cancelled_status,
                `cancelled_at`         = :cancelled_at,
                `cancelled_by_user_id` = :cancelled_by_user_id
            WHERE `id` = :id
              AND `status` NOT IN (:sent_status, :not_cancelled_status)
        ");

        $stmt->execute([
            ':cancelled_status'     => MailQueueStatus::CANCELLED->value,
            ':cancelled_at'         => $cancelledAtUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':cancelled_by_user_id' => $userId,
            ':sent_status'          => MailQueueStatus::SENT->value,
            ':not_cancelled_status' => MailQueueStatus::CANCELLED->value,
            ':id'                   => $id,
        ]);

        return $stmt->rowCount() > 0;
    }

    /**
     * @return list<MailIngestLog>
     */
    public function findIngestLogs(
        ?string $actionTaken = null,
        ?int $serviceCenterId = null,
        ?string $search = null,
        int $limit = 50,
        int $offset = 0,
    ): array {
        $where = [];
        $params = [];

        if ($actionTaken !== null && $actionTaken !== '') {
            if ($actionTaken === 'suppressed') {
                $where[] = "(mil.`action_taken` LIKE 'suppressed_%' OR mil.`action_taken` = 'quarantined')";
            } elseif ($actionTaken === 'quarantine_pending') {
                $where[] = "mil.`quarantine_status` = 'pending'";
            } else {
                $where[] = "mil.`action_taken` = :action_taken";
                $params[':action_taken'] = $actionTaken;
            }
        }

        if ($serviceCenterId !== null) {
            $where[] = "mil.`service_center_id` = :service_center_id";
            $params[':service_center_id'] = $serviceCenterId;
        }

        if ($search !== null && trim($search) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($search));
            $term = '%' . $escaped . '%';
            $where[] = "(mil.`sender_email` LIKE :search1 ESCAPE '!' OR mil.`subject` LIKE :search2 ESCAPE '!' OR mil.`message_id` LIKE :search3 ESCAPE '!')";
            $params[':search1'] = $term;
            $params[':search2'] = $term;
            $params[':search3'] = $term;
        }

        $whereClause = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';
        $safeLimit  = max(1, min(250, $limit));
        $safeOffset = max(0, $offset);

        $sql = "
            SELECT
                mil.*,
                sc.name AS service_center_name,
                ma.name AS mail_account_name,
                t.ticket_number AS ticket_number,
                CONCAT(u.first_name, ' ', u.last_name) AS reprocessed_by_user_name
            FROM `mail_ingest_logs` mil
            LEFT JOIN `service_centers` sc ON sc.id = mil.service_center_id
            LEFT JOIN `mail_accounts` ma ON ma.id = mil.mail_account_id
            LEFT JOIN `tickets` t ON t.id = mil.ticket_id
            LEFT JOIN `users` u ON u.id = mil.reprocessed_by_user_id
            {$whereClause}
            ORDER BY mil.id DESC
            LIMIT {$safeLimit} OFFSET {$safeOffset}
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrateIngestLog($row);
        }

        return $items;
    }

    /**
     * Scoped-Variante von findIngestLogs() mit strikter Mandanten-/Vertraulichkeits-Isolation.
     *
     * @param list<int>|null $allowedServiceCenterIds
     * @param list<int> $memberServiceCenterIds
     * @return list<MailIngestLog>
     */
    public function findScopedIngestLogs(
        ?string $actionTaken = null,
        ?int $serviceCenterId = null,
        ?string $search = null,
        int $limit = 50,
        int $offset = 0,
        ?array $allowedServiceCenterIds = null,
        bool $restrictConfidential = false,
        array $memberServiceCenterIds = [],
        bool $includeUnscopedSystemMails = true,
    ): array {
        if ($allowedServiceCenterIds !== null && $allowedServiceCenterIds === []) {
            return [];
        }

        $where = [];
        $params = [];

        if ($actionTaken !== null && $actionTaken !== '') {
            if ($actionTaken === 'suppressed') {
                $where[] = "(mil.`action_taken` LIKE 'suppressed_%' OR mil.`action_taken` = 'quarantined')";
            } elseif ($actionTaken === 'quarantine_pending') {
                $where[] = "mil.`quarantine_status` = 'pending'";
            } else {
                $where[] = "mil.`action_taken` = :action_taken";
                $params[':action_taken'] = $actionTaken;
            }
        }

        if ($serviceCenterId !== null) {
            $where[] = "mil.`service_center_id` = :service_center_id";
            $params[':service_center_id'] = $serviceCenterId;
        }

        $this->appendScopeClause(
            alias:                      'mil',
            where:                      $where,
            params:                     $params,
            allowedServiceCenterIds:    $allowedServiceCenterIds,
            restrictConfidential:       $restrictConfidential,
            memberServiceCenterIds:     $memberServiceCenterIds,
            includeUnscopedSystemMails: $includeUnscopedSystemMails,
        );

        if ($search !== null && trim($search) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($search));
            $term = '%' . $escaped . '%';
            $where[] = "(mil.`sender_email` LIKE :search1 ESCAPE '!' OR mil.`subject` LIKE :search2 ESCAPE '!' OR mil.`message_id` LIKE :search3 ESCAPE '!')";
            $params[':search1'] = $term;
            $params[':search2'] = $term;
            $params[':search3'] = $term;
        }

        $whereClause = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';
        $safeLimit  = max(1, min(250, $limit));
        $safeOffset = max(0, $offset);

        $sql = "
            SELECT
                mil.*,
                sc.name AS service_center_name,
                ma.name AS mail_account_name,
                t.ticket_number AS ticket_number,
                CONCAT(u.first_name, ' ', u.last_name) AS reprocessed_by_user_name
            FROM `mail_ingest_logs` mil
            LEFT JOIN `service_centers` sc ON sc.id = mil.service_center_id
            LEFT JOIN `mail_accounts` ma ON ma.id = mil.mail_account_id
            LEFT JOIN `tickets` t ON t.id = mil.ticket_id
            LEFT JOIN `users` u ON u.id = mil.reprocessed_by_user_id
            {$whereClause}
            ORDER BY mil.id DESC
            LIMIT {$safeLimit} OFFSET {$safeOffset}
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrateIngestLog($row);
        }

        return $items;
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @param list<int> $memberServiceCenterIds
     */
    public function countScopedIngestLogs(
        ?string $actionTaken = null,
        ?int $serviceCenterId = null,
        ?string $search = null,
        ?array $allowedServiceCenterIds = null,
        bool $restrictConfidential = false,
        array $memberServiceCenterIds = [],
        bool $includeUnscopedSystemMails = true,
    ): int {
        if ($allowedServiceCenterIds !== null && $allowedServiceCenterIds === []) {
            return 0;
        }

        $where = [];
        $params = [];

        if ($actionTaken !== null && $actionTaken !== '') {
            if ($actionTaken === 'suppressed') {
                $where[] = "(mil.`action_taken` LIKE 'suppressed_%' OR mil.`action_taken` = 'quarantined')";
            } elseif ($actionTaken === 'quarantine_pending') {
                $where[] = "mil.`quarantine_status` = 'pending'";
            } else {
                $where[] = "mil.`action_taken` = :action_taken";
                $params[':action_taken'] = $actionTaken;
            }
        }

        if ($serviceCenterId !== null) {
            $where[] = "mil.`service_center_id` = :service_center_id";
            $params[':service_center_id'] = $serviceCenterId;
        }

        $this->appendScopeClause(
            alias:                      'mil',
            where:                      $where,
            params:                     $params,
            allowedServiceCenterIds:    $allowedServiceCenterIds,
            restrictConfidential:       $restrictConfidential,
            memberServiceCenterIds:     $memberServiceCenterIds,
            includeUnscopedSystemMails: $includeUnscopedSystemMails,
        );

        if ($search !== null && trim($search) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($search));
            $term = '%' . $escaped . '%';
            $where[] = "(mil.`sender_email` LIKE :search1 ESCAPE '!' OR mil.`subject` LIKE :search2 ESCAPE '!' OR mil.`message_id` LIKE :search3 ESCAPE '!')";
            $params[':search1'] = $term;
            $params[':search2'] = $term;
            $params[':search3'] = $term;
        }

        $whereClause = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM `mail_ingest_logs` mil
            LEFT JOIN `service_centers` sc ON sc.id = mil.service_center_id
            {$whereClause}
        ");
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    public function countIngestLogs(
        ?string $actionTaken = null,
        ?int $serviceCenterId = null,
        ?string $search = null,
    ): int {
        $where = [];
        $params = [];

        if ($actionTaken !== null && $actionTaken !== '') {
            if ($actionTaken === 'suppressed') {
                $where[] = "(mil.`action_taken` LIKE 'suppressed_%' OR mil.`action_taken` = 'quarantined')";
            } elseif ($actionTaken === 'quarantine_pending') {
                $where[] = "mil.`quarantine_status` = 'pending'";
            } else {
                $where[] = "mil.`action_taken` = :action_taken";
                $params[':action_taken'] = $actionTaken;
            }
        }

        if ($serviceCenterId !== null) {
            $where[] = "mil.`service_center_id` = :service_center_id";
            $params[':service_center_id'] = $serviceCenterId;
        }

        if ($search !== null && trim($search) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($search));
            $term = '%' . $escaped . '%';
            $where[] = "(mil.`sender_email` LIKE :search1 ESCAPE '!' OR mil.`subject` LIKE :search2 ESCAPE '!' OR mil.`message_id` LIKE :search3 ESCAPE '!')";
            $params[':search1'] = $term;
            $params[':search2'] = $term;
            $params[':search3'] = $term;
        }

        $whereClause = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM `mail_ingest_logs` mil {$whereClause}");
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    public function findIngestLogById(int $id): ?MailIngestLog
    {
        $stmt = $this->pdo->prepare("
            SELECT
                mil.*,
                sc.name AS service_center_name,
                ma.name AS mail_account_name,
                t.ticket_number AS ticket_number,
                CONCAT(u.first_name, ' ', u.last_name) AS reprocessed_by_user_name
            FROM `mail_ingest_logs` mil
            LEFT JOIN `service_centers` sc ON sc.id = mil.service_center_id
            LEFT JOIN `mail_accounts` ma ON ma.id = mil.mail_account_id
            LEFT JOIN `tickets` t ON t.id = mil.ticket_id
            LEFT JOIN `users` u ON u.id = mil.reprocessed_by_user_id
            WHERE mil.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrateIngestLog($row) : null;
    }

    public function markIngestReprocessed(int $logId, int $ticketId, int $userId, DateTimeImmutable $nowUtc): bool
    {
        return $this->markIngestReleased($logId, 'ticket', $ticketId, $ticketId, $userId, $nowUtc);
    }

    public function markIngestReleased(
        int $logId,
        string $releasedEntityType,
        int $releasedEntityId,
        ?int $ticketId,
        int $userId,
        DateTimeImmutable $nowUtc,
    ): bool {
        $ts = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `mail_ingest_logs`
            SET
                `ticket_id`               = :ticket_id,
                `action_taken`            = 'reprocessed',
                `quarantine_status`       = CASE WHEN `quarantine_status` IS NOT NULL THEN 'released' ELSE `quarantine_status` END,
                `quarantine_body_text`    = NULL,
                `quarantine_purged_at`    = CASE WHEN `quarantine_status` IS NOT NULL THEN :purged_at ELSE `quarantine_purged_at` END,
                `matched_entity_type`     = :entity_type,
                `matched_entity_id`       = :entity_id,
                `reprocessed_at`          = :reprocessed_at,
                `reprocessed_by_user_id`  = :user_id
            WHERE `id` = :id
        ");

        return $stmt->execute([
            ':ticket_id'      => $ticketId,
            ':purged_at'      => $ts,
            ':entity_type'    => $releasedEntityType,
            ':entity_id'      => $releasedEntityId,
            ':reprocessed_at' => $ts,
            ':user_id'        => $userId,
            ':id'             => $logId,
        ]);
    }

    public function markQuarantineDiscarded(int $logId, int $userId, DateTimeImmutable $nowUtc): bool
    {
        $ts = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `mail_ingest_logs`
            SET
                `quarantine_status`      = 'discarded',
                `quarantine_body_text`   = NULL,
                `quarantine_purged_at`   = :purged_at,
                `reprocessed_at`         = :reprocessed_at,
                `reprocessed_by_user_id` = :user_id
            WHERE `id` = :id
        ");

        return $stmt->execute([
            ':purged_at'      => $ts,
            ':reprocessed_at' => $ts,
            ':user_id'        => $userId,
            ':id'             => $logId,
        ]);
    }

    public function insertQuarantineAttachment(
        int $ingestLogId,
        string $originalFilename,
        string $storageFilename,
        string $mimeType,
        int $fileSizeBytes,
        string $sha256Hash,
        DateTimeImmutable $createdAtUtc,
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO `mail_quarantine_attachments` (
                `ingest_log_id`, `original_filename`, `storage_filename`,
                `mime_type`, `file_size_bytes`, `sha256_hash`, `is_purged`, `created_at`
            ) VALUES (
                :ingest_log_id, :orig_name, :storage_name,
                :mime, :size_bytes, :sha256, 0, :created_at
            )
        ");

        $stmt->execute([
            ':ingest_log_id' => $ingestLogId,
            ':orig_name'     => substr(trim($originalFilename), 0, 255),
            ':storage_name'  => substr(trim($storageFilename), 0, 255),
            ':mime'          => substr(trim($mimeType), 0, 100),
            ':size_bytes'    => max(0, $fileSizeBytes),
            ':sha256'        => substr(trim($sha256Hash), 0, 64),
            ':created_at'    => $createdAtUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return list<MailQuarantineAttachment>
     */
    public function findQuarantineAttachmentsByLogId(int $ingestLogId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM `mail_quarantine_attachments`
            WHERE `ingest_log_id` = :ingest_log_id
              AND `is_purged` = 0
            ORDER BY `id` ASC
        ");
        $stmt->execute([':ingest_log_id' => $ingestLogId]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = new MailQuarantineAttachment(
                id:               (int) $row['id'],
                ingestLogId:      (int) $row['ingest_log_id'],
                originalFilename: (string) $row['original_filename'],
                storageFilename:  (string) $row['storage_filename'],
                mimeType:         (string) $row['mime_type'],
                fileSizeBytes:    (int) $row['file_size_bytes'],
                sha256Hash:       (string) $row['sha256_hash'],
                isPurged:         ((int) ($row['is_purged'] ?? 0)) === 1,
                createdAt:        new DateTimeImmutable((string) $row['created_at'], $this->utc),
            );
        }

        return $items;
    }

    public function markQuarantineAttachmentPurged(int $attachmentId): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `mail_quarantine_attachments`
            SET `is_purged` = 1
            WHERE `id` = :id
        ");
        $stmt->execute([':id' => $attachmentId]);
    }

    /**
     * @return list<MailIngestLog>
     */
    public function findExpiredQuarantineLogs(DateTimeImmutable $nowUtc, int $limit = 100): array
    {
        $safeLimit = max(1, min(500, $limit));
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM `mail_ingest_logs`
            WHERE `quarantine_purged_at` IS NULL
              AND `quarantine_expires_at` IS NOT NULL
              AND `quarantine_expires_at` <= :now_utc
            ORDER BY `quarantine_expires_at` ASC
            LIMIT {$safeLimit}
        ");
        $stmt->execute([':now_utc' => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s')]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrateIngestLog($row);
        }

        return $items;
    }

    public function purgeExpiredQuarantineLogPayload(int $logId, DateTimeImmutable $nowUtc): void
    {
        $ts = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `mail_ingest_logs`
            SET
                `quarantine_status`    = CASE WHEN `quarantine_status` = 'pending' THEN 'expired' ELSE `quarantine_status` END,
                `quarantine_body_text` = NULL,
                `quarantine_purged_at` = :purged_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':purged_at' => $ts,
            ':id'        => $logId,
        ]);
    }

    public function getMonitorStats(?int $serviceCenterId, DateTimeImmutable $nowUtc): MailMonitorStatsDto
    {
        $since24h = $nowUtc->modify('-24 hours')->setTimezone($this->utc)->format('Y-m-d H:i:s');

        // Mail-Queue Stats
        $mqWhere = [];
        $mqParams = [':since' => $since24h];
        if ($serviceCenterId !== null) {
            $mqWhere[] = "service_center_id = :sc_id";
            $mqParams[':sc_id'] = $serviceCenterId;
        }
        $mqWhereExtra = $mqWhere !== [] ? ' AND ' . implode(' AND ', $mqWhere) : '';

        $sqlQueue = "
            SELECT
                SUM(CASE WHEN `status` = 'queued' THEN 1 ELSE 0 END) AS queued_count,
                SUM(CASE WHEN `status` = 'sending' THEN 1 ELSE 0 END) AS sending_count,
                SUM(CASE WHEN `status` = 'sent' AND `sent_at` >= :since THEN 1 ELSE 0 END) AS sent_count_24h,
                SUM(CASE WHEN `status` = 'failed' THEN 1 ELSE 0 END) AS failed_count,
                SUM(CASE WHEN `status` = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_count
            FROM `mail_queue`
            WHERE 1=1 {$mqWhereExtra}
        ";
        $stmtQueue = $this->pdo->prepare($sqlQueue);
        $stmtQueue->execute($mqParams);
        $queueRow = $stmtQueue->fetch(PDO::FETCH_ASSOC) ?: [];

        // Mail Ingest Stats
        $milWhere = ["`processed_at` >= :since"];
        $milParams = [':since' => $since24h];
        if ($serviceCenterId !== null) {
            $milWhere[] = "service_center_id = :sc_id";
            $milParams[':sc_id'] = $serviceCenterId;
        }
        $milWhereClause = implode(' AND ', $milWhere);

        $sqlIngest = "
            SELECT
                COUNT(*) AS total_24h,
                SUM(CASE WHEN `action_taken` LIKE 'suppressed_%' OR `action_taken` = 'quarantined' THEN 1 ELSE 0 END) AS suppressed_24h,
                SUM(CASE WHEN `action_taken` IN ('ticket_created', 'reprocessed') THEN 1 ELSE 0 END) AS created_24h
            FROM `mail_ingest_logs`
            WHERE {$milWhereClause}
        ";
        $stmtIngest = $this->pdo->prepare($sqlIngest);
        $stmtIngest->execute($milParams);
        $ingestRow = $stmtIngest->fetch(PDO::FETCH_ASSOC) ?: [];

        return new MailMonitorStatsDto(
            queuedCount:         (int) ($queueRow['queued_count'] ?? 0),
            sendingCount:        (int) ($queueRow['sending_count'] ?? 0),
            sentCount24h:        (int) ($queueRow['sent_count_24h'] ?? 0),
            failedCount:         (int) ($queueRow['failed_count'] ?? 0),
            cancelledCount:      (int) ($queueRow['cancelled_count'] ?? 0),
            ingestTotal24h:      (int) ($ingestRow['total_24h'] ?? 0),
            ingestSuppressed24h: (int) ($ingestRow['suppressed_24h'] ?? 0),
            ingestCreated24h:    (int) ($ingestRow['created_24h'] ?? 0),
        );
    }

    /**
     * Scoped-Statistiken für den Mail-Monitor unter Wahrung der Vertraulichkeits-Isolation.
     *
     * @param list<int>|null $allowedServiceCenterIds
     * @param list<int> $memberServiceCenterIds
     */
    public function getScopedMonitorStats(
        ?int $serviceCenterId,
        DateTimeImmutable $nowUtc,
        ?array $allowedServiceCenterIds = null,
        bool $restrictConfidential = false,
        array $memberServiceCenterIds = [],
        bool $includeUnscopedSystemMails = true,
    ): MailMonitorStatsDto {
        if ($allowedServiceCenterIds !== null && $allowedServiceCenterIds === []) {
            return new MailMonitorStatsDto(0, 0, 0, 0, 0, 0, 0, 0);
        }

        $since24h = $nowUtc->modify('-24 hours')->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $mqWhere = [];
        $mqParams = [':since' => $since24h];
        if ($serviceCenterId !== null) {
            $mqWhere[] = "mq.`service_center_id` = :sc_id";
            $mqParams[':sc_id'] = $serviceCenterId;
        }
        $this->appendScopeClause(
            alias:                      'mq',
            where:                      $mqWhere,
            params:                     $mqParams,
            allowedServiceCenterIds:    $allowedServiceCenterIds,
            restrictConfidential:       $restrictConfidential,
            memberServiceCenterIds:     $memberServiceCenterIds,
            includeUnscopedSystemMails: $includeUnscopedSystemMails,
        );
        $mqWhereExtra = $mqWhere !== [] ? ' AND ' . implode(' AND ', $mqWhere) : '';

        $sqlQueue = "
            SELECT
                SUM(CASE WHEN mq.`status` = 'queued' THEN 1 ELSE 0 END) AS queued_count,
                SUM(CASE WHEN mq.`status` = 'sending' THEN 1 ELSE 0 END) AS sending_count,
                SUM(CASE WHEN mq.`status` = 'sent' AND mq.`sent_at` >= :since THEN 1 ELSE 0 END) AS sent_count_24h,
                SUM(CASE WHEN mq.`status` = 'failed' THEN 1 ELSE 0 END) AS failed_count,
                SUM(CASE WHEN mq.`status` = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_count
            FROM `mail_queue` mq
            LEFT JOIN `service_centers` sc ON sc.id = mq.service_center_id
            WHERE 1=1 {$mqWhereExtra}
        ";
        $stmtQueue = $this->pdo->prepare($sqlQueue);
        $stmtQueue->execute($mqParams);
        $queueRow = $stmtQueue->fetch(PDO::FETCH_ASSOC) ?: [];

        $milWhere = ["mil.`processed_at` >= :since"];
        $milParams = [':since' => $since24h];
        if ($serviceCenterId !== null) {
            $milWhere[] = "mil.`service_center_id` = :sc_id";
            $milParams[':sc_id'] = $serviceCenterId;
        }
        $this->appendScopeClause(
            alias:                      'mil',
            where:                      $milWhere,
            params:                     $milParams,
            allowedServiceCenterIds:    $allowedServiceCenterIds,
            restrictConfidential:       $restrictConfidential,
            memberServiceCenterIds:     $memberServiceCenterIds,
            includeUnscopedSystemMails: $includeUnscopedSystemMails,
        );
        $milWhereClause = implode(' AND ', $milWhere);

        $sqlIngest = "
            SELECT
                COUNT(*) AS total_24h,
                SUM(CASE WHEN mil.`action_taken` LIKE 'suppressed_%' OR mil.`action_taken` = 'quarantined' THEN 1 ELSE 0 END) AS suppressed_24h,
                SUM(CASE WHEN mil.`action_taken` IN ('ticket_created', 'reprocessed') THEN 1 ELSE 0 END) AS created_24h
            FROM `mail_ingest_logs` mil
            LEFT JOIN `service_centers` sc ON sc.id = mil.service_center_id
            WHERE {$milWhereClause}
        ";
        $stmtIngest = $this->pdo->prepare($sqlIngest);
        $stmtIngest->execute($milParams);
        $ingestRow = $stmtIngest->fetch(PDO::FETCH_ASSOC) ?: [];

        return new MailMonitorStatsDto(
            queuedCount:         (int) ($queueRow['queued_count'] ?? 0),
            sendingCount:        (int) ($queueRow['sending_count'] ?? 0),
            sentCount24h:        (int) ($queueRow['sent_count_24h'] ?? 0),
            failedCount:         (int) ($queueRow['failed_count'] ?? 0),
            cancelledCount:      (int) ($queueRow['cancelled_count'] ?? 0),
            ingestTotal24h:      (int) ($ingestRow['total_24h'] ?? 0),
            ingestSuppressed24h: (int) ($ingestRow['suppressed_24h'] ?? 0),
            ingestCreated24h:    (int) ($ingestRow['created_24h'] ?? 0),
        );
    }

    /**
     * Ergänzt eine Mandanten-/Vertraulichkeits-WHERE-Klausel für `mail_queue` oder `mail_ingest_logs`.
     *
     * @param list<string> $where
     * @param array<string, mixed> $params
     * @param list<int>|null $allowedServiceCenterIds
     * @param list<int> $memberServiceCenterIds
     */
    private function appendScopeClause(
        string $alias,
        array &$where,
        array &$params,
        ?array $allowedServiceCenterIds,
        bool $restrictConfidential,
        array $memberServiceCenterIds,
        bool $includeUnscopedSystemMails,
    ): void {
        if ($allowedServiceCenterIds !== null) {
            $placeholders = [];
            foreach (array_values(array_unique(array_map('intval', $allowedServiceCenterIds))) as $idx => $cid) {
                $key = ":sc_allow_{$idx}";
                $placeholders[] = $key;
                $params[$key] = $cid;
            }
            $inList = implode(', ', $placeholders);
            $where[] = "{$alias}.`service_center_id` IN ({$inList})";
            return;
        }

        if ($restrictConfidential) {
            $memberIds = array_values(array_unique(array_filter(array_map('intval', $memberServiceCenterIds), static fn(int $id): bool => $id > 0)));
            if ($memberIds !== []) {
                $placeholders = [];
                foreach ($memberIds as $idx => $cid) {
                    $key = ":sc_mem_{$idx}";
                    $placeholders[] = $key;
                    $params[$key] = $cid;
                }
                $inList = implode(', ', $placeholders);
                $centerCond = "({$alias}.`service_center_id` IS NOT NULL AND (COALESCE(sc.`is_confidential`, 0) = 0 OR {$alias}.`service_center_id` IN ({$inList})))";
            } else {
                $centerCond = "({$alias}.`service_center_id` IS NOT NULL AND COALESCE(sc.`is_confidential`, 0) = 0)";
            }

            if ($includeUnscopedSystemMails) {
                $where[] = "({$alias}.`service_center_id` IS NULL OR {$centerCond})";
            } else {
                $where[] = $centerCond;
            }
            return;
        }

        if (!$includeUnscopedSystemMails) {
            $where[] = "{$alias}.`service_center_id` IS NOT NULL";
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateQueueItem(array $row): MailQueueItem
    {
        return new MailQueueItem(
            id:                  (int) $row['id'],
            ticketId:            isset($row['ticket_id']) ? (int) $row['ticket_id'] : null,
            recipientEmail:      (string) $row['recipient_email'],
            recipientName:       isset($row['recipient_name']) ? (string) $row['recipient_name'] : null,
            subject:             (string) $row['subject'],
            bodyText:            (string) $row['body_text'],
            eventName:           (string) $row['event_name'],
            messageIdHeader:     (string) $row['message_id_header'],
            inReplyToHeader:     isset($row['in_reply_to_header']) ? (string) $row['in_reply_to_header'] : null,
            status:              MailQueueStatus::from((string) $row['status']),
            attempts:            (int) $row['attempts'],
            maxAttempts:         (int) $row['max_attempts'],
            lastError:           isset($row['last_error']) ? (string) $row['last_error'] : null,
            scheduledAt:         new DateTimeImmutable((string) $row['scheduled_at'], $this->utc),
            sentAt:              !empty($row['sent_at']) ? new DateTimeImmutable((string) $row['sent_at'], $this->utc) : null,
            createdAt:           new DateTimeImmutable((string) $row['created_at'], $this->utc),
            mailAccountId:       isset($row['mail_account_id']) ? (int) $row['mail_account_id'] : null,
            serviceCenterId:     isset($row['service_center_id']) ? (int) $row['service_center_id'] : null,
            cancelledAt:         !empty($row['cancelled_at']) ? new DateTimeImmutable((string) $row['cancelled_at'], $this->utc) : null,
            cancelledByUserId:   isset($row['cancelled_by_user_id']) ? (int) $row['cancelled_by_user_id'] : null,
            lastRetriedAt:       !empty($row['last_retried_at']) ? new DateTimeImmutable((string) $row['last_retried_at'], $this->utc) : null,
            serviceCenterName:   isset($row['service_center_name']) ? (string) $row['service_center_name'] : null,
            cancelledByUserName: isset($row['cancelled_by_user_name']) ? (string) $row['cancelled_by_user_name'] : null,
            ticketNumber:        isset($row['ticket_number']) ? (string) $row['ticket_number'] : null,
            mailAccountName:     isset($row['mail_account_name']) ? (string) $row['mail_account_name'] : null,
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateIngestLog(array $row): MailIngestLog
    {
        $quarantineStatus = !empty($row['quarantine_status'])
            ? MailQuarantineStatus::tryFrom((string) $row['quarantine_status'])
            : null;

        return new MailIngestLog(
            id:                     (int) $row['id'],
            messageId:              (string) $row['message_id'],
            inReplyTo:              isset($row['in_reply_to']) ? (string) $row['in_reply_to'] : null,
            senderEmail:            (string) $row['sender_email'],
            subject:                (string) $row['subject'],
            ticketId:               isset($row['ticket_id']) ? (int) $row['ticket_id'] : null,
            actionTaken:            (string) $row['action_taken'],
            suppressionReason:      isset($row['suppression_reason']) ? (string) $row['suppression_reason'] : null,
            processedAt:            new DateTimeImmutable((string) $row['processed_at'], $this->utc),
            mailAccountId:          isset($row['mail_account_id']) ? (int) $row['mail_account_id'] : null,
            serviceCenterId:        isset($row['service_center_id']) ? (int) $row['service_center_id'] : null,
            rawHeaders:             isset($row['raw_headers']) ? (string) $row['raw_headers'] : null,
            reprocessedAt:          !empty($row['reprocessed_at']) ? new DateTimeImmutable((string) $row['reprocessed_at'], $this->utc) : null,
            reprocessedByUserId:    isset($row['reprocessed_by_user_id']) ? (int) $row['reprocessed_by_user_id'] : null,
            ticketNumber:           isset($row['ticket_number']) ? (string) $row['ticket_number'] : null,
            mailAccountName:        isset($row['mail_account_name']) ? (string) $row['mail_account_name'] : null,
            serviceCenterName:      isset($row['service_center_name']) ? (string) $row['service_center_name'] : null,
            reprocessedByUserName:  isset($row['reprocessed_by_user_name']) ? (string) $row['reprocessed_by_user_name'] : null,
            quarantineStatus:       $quarantineStatus,
            quarantineReason:       isset($row['quarantine_reason']) ? (string) $row['quarantine_reason'] : null,
            matchedEntityType:      isset($row['matched_entity_type']) ? (string) $row['matched_entity_type'] : null,
            matchedEntityId:        isset($row['matched_entity_id']) ? (int) $row['matched_entity_id'] : null,
            matchedVia:             isset($row['matched_via']) ? (string) $row['matched_via'] : null,
            authVerificationStatus: isset($row['auth_verification_status']) ? (string) $row['auth_verification_status'] : null,
            quarantineBodyText:     isset($row['quarantine_body_text']) ? (string) $row['quarantine_body_text'] : null,
            quarantineFromName:     isset($row['quarantine_from_name']) ? (string) $row['quarantine_from_name'] : null,
            quarantineCcEmails:     isset($row['quarantine_cc_emails']) ? (string) $row['quarantine_cc_emails'] : null,
            quarantineExpiresAt:    !empty($row['quarantine_expires_at']) ? new DateTimeImmutable((string) $row['quarantine_expires_at'], $this->utc) : null,
            quarantinePurgedAt:     !empty($row['quarantine_purged_at']) ? new DateTimeImmutable((string) $row['quarantine_purged_at'], $this->utc) : null,
        );
    }
}
