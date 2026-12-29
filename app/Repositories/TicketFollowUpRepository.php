<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\TicketFollowUpStatus;
use App\Models\TicketFollowUp;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Reine PDO-Persistenz für Ticket-Wiedervorlagen (`ticket_follow_ups`) und die
 * denormalisierten Schnellzugriffsspalten auf `tickets` (F-122, Architekturregel 3).
 * Keine Transaktionssteuerung und keine Geschäftslogik.
 */
class TicketFollowUpRepository
{
    private DateTimeZone $utc;
    private ?bool $hasTableCache = null;
    private ?bool $hasTicketColsCache = null;

    public function __construct(
        private PDO $pdo,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function hasTable(): bool
    {
        if ($this->hasTableCache !== null) {
            return $this->hasTableCache;
        }
        try {
            if (strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) !== 'sqlite') {
                return $this->hasTableCache = true;
            }
            $stmt = $this->pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'ticket_follow_ups' LIMIT 1");
            return $this->hasTableCache = ($stmt !== false && $stmt->fetchColumn() !== false);
        } catch (Throwable) {
            return $this->hasTableCache = false;
        }
    }

    public function hasTicketFollowUpColumns(): bool
    {
        if ($this->hasTicketColsCache !== null) {
            return $this->hasTicketColsCache;
        }
        try {
            if (strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME)) !== 'sqlite') {
                return $this->hasTicketColsCache = true;
            }
            $stmt = $this->pdo->query("PRAGMA table_info(`tickets`)");
            if ($stmt === false) {
                return $this->hasTicketColsCache = false;
            }
            while ($col = $stmt->fetch(PDO::FETCH_ASSOC)) {
                if (($col['name'] ?? '') === 'follow_up_status') {
                    return $this->hasTicketColsCache = true;
                }
            }
            return $this->hasTicketColsCache = false;
        } catch (Throwable) {
            return $this->hasTicketColsCache = false;
        }
    }

    public function findById(int $id): ?TicketFollowUp
    {
        if ($id <= 0 || !$this->hasTable()) {
            return null;
        }

        $stmt = $this->pdo->prepare($this->baseSelectSql() . " WHERE f.`id` = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function findActiveByTicketId(int $ticketId): ?TicketFollowUp
    {
        if ($ticketId <= 0 || !$this->hasTable()) {
            return null;
        }

        $stmt = $this->pdo->prepare(
            $this->baseSelectSql()
            . " WHERE f.`ticket_id` = :ticket_id AND f.`status` IN ('scheduled', 'due') ORDER BY f.`id` DESC LIMIT 1"
        );
        $stmt->execute([':ticket_id' => $ticketId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * @param list<int> $ticketIds
     * @return array<int, TicketFollowUp> Map von ticket_id => aktive Wiedervorlage
     */
    public function findActiveByTicketIds(array $ticketIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ticketIds), static fn(int $id): bool => $id > 0)));
        if ($ids === [] || !$this->hasTable()) {
            return [];
        }

        $placeholders = [];
        $params = [];
        foreach ($ids as $idx => $tid) {
            $key = ':tid_' . $idx;
            $placeholders[] = $key;
            $params[$key] = $tid;
        }

        $sql = $this->baseSelectSql()
            . " WHERE f.`ticket_id` IN (" . implode(', ', $placeholders) . ")"
            . " AND f.`status` IN ('scheduled', 'due')"
            . " ORDER BY f.`id` DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $map = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $item = $this->hydrate($row);
            if (!isset($map[$item->ticketId])) {
                $map[$item->ticketId] = $item;
            }
        }

        return $map;
    }

    /**
     * Liefert aktive und frühere Wiedervorlagen eines Tickets für die kompakte Historien-Ansicht.
     *
     * @return list<TicketFollowUp>
     */
    public function findHistoryByTicketId(int $ticketId, int $limit = 15): array
    {
        if ($ticketId <= 0 || !$this->hasTable()) {
            return [];
        }

        $clampedLimit = max(1, min(100, $limit));
        $stmt = $this->pdo->prepare(
            $this->baseSelectSql()
            . " WHERE f.`ticket_id` = :ticket_id ORDER BY f.`id` DESC LIMIT {$clampedLimit}"
        );
        $stmt->execute([':ticket_id' => $ticketId]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrate($row);
        }

        return $items;
    }

    public function insert(
        int $ticketId,
        DateTimeImmutable $dueAtUtc,
        ?string $note,
        bool $autoResumeOnDue,
        bool $cancelOnReply,
        ?int $createdByUserId,
        string $historyJson,
        DateTimeImmutable $nowUtc,
    ): int {
        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $dueStr = $dueAtUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO `ticket_follow_ups` (
                `ticket_id`,
                `status`,
                `due_at`,
                `note`,
                `auto_resume_on_due`,
                `cancel_on_reply`,
                `created_by_user_id`,
                `updated_by_user_id`,
                `reschedule_count`,
                `history_json`,
                `created_at`,
                `updated_at`
            ) VALUES (
                :ticket_id,
                'scheduled',
                :due_at,
                :note,
                :auto_resume_on_due,
                :cancel_on_reply,
                :created_by_user_id,
                :updated_by_user_id,
                0,
                :history_json,
                :created_at,
                :updated_at
            )
        ");

        $stmt->execute([
            ':ticket_id'          => $ticketId,
            ':due_at'             => $dueStr,
            ':note'               => $note,
            ':auto_resume_on_due' => $autoResumeOnDue ? 1 : 0,
            ':cancel_on_reply'    => $cancelOnReply ? 1 : 0,
            ':created_by_user_id' => $createdByUserId,
            ':updated_by_user_id' => $createdByUserId,
            ':history_json'       => $historyJson,
            ':created_at'         => $nowStr,
            ':updated_at'         => $nowStr,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateActive(
        int $id,
        DateTimeImmutable $dueAtUtc,
        ?string $note,
        bool $autoResumeOnDue,
        bool $cancelOnReply,
        ?int $updatedByUserId,
        int $rescheduleCount,
        string $historyJson,
        DateTimeImmutable $nowUtc,
    ): bool {
        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $dueStr = $dueAtUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `ticket_follow_ups`
            SET `status`             = 'scheduled',
                `due_at`             = :due_at,
                `note`               = :note,
                `auto_resume_on_due` = :auto_resume_on_due,
                `cancel_on_reply`    = :cancel_on_reply,
                `updated_by_user_id` = :updated_by_user_id,
                `triggered_at`       = NULL,
                `notified_at`        = NULL,
                `resolved_at`        = NULL,
                `resolved_by_user_id`= NULL,
                `resolution_reason`  = NULL,
                `reschedule_count`   = :reschedule_count,
                `history_json`       = :history_json,
                `updated_at`         = :updated_at
            WHERE `id` = :id
              AND `status` IN ('scheduled', 'due')
        ");

        $stmt->execute([
            ':id'                 => $id,
            ':due_at'             => $dueStr,
            ':note'               => $note,
            ':auto_resume_on_due' => $autoResumeOnDue ? 1 : 0,
            ':cancel_on_reply'    => $cancelOnReply ? 1 : 0,
            ':updated_by_user_id' => $updatedByUserId,
            ':reschedule_count'   => max(0, $rescheduleCount),
            ':history_json'       => $historyJson,
            ':updated_at'         => $nowStr,
        ]);

        return $stmt->rowCount() > 0;
    }

    public function markResolved(
        int $id,
        TicketFollowUpStatus $targetStatus,
        ?int $resolvedByUserId,
        string $resolutionReason,
        string $historyJson,
        DateTimeImmutable $nowUtc,
    ): bool {
        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `ticket_follow_ups`
            SET `status`              = :status,
                `resolved_at`         = :resolved_at,
                `resolved_by_user_id` = :resolved_by_user_id,
                `resolution_reason`   = :resolution_reason,
                `history_json`        = :history_json,
                `updated_at`          = :updated_at
            WHERE `id` = :id
              AND `status` IN ('scheduled', 'due')
        ");

        $stmt->execute([
            ':id'                  => $id,
            ':status'              => $targetStatus->value,
            ':resolved_at'         => $nowStr,
            ':resolved_by_user_id' => $resolvedByUserId,
            ':resolution_reason'   => $resolutionReason,
            ':history_json'        => $historyJson,
            ':updated_at'          => $nowStr,
        ]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Atomarer Idempotenz-Claim für den CLI-Worker (`cli/cron_ticket_follow_up.php`):
     * Überführt eine geplante Wiedervorlage genau einmal in `due`.
     */
    public function claimScheduledAsDue(int $id, string $historyJson, DateTimeImmutable $nowUtc): bool
    {
        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            UPDATE `ticket_follow_ups`
            SET `status`       = 'due',
                `triggered_at` = :triggered_at,
                `history_json` = :history_json,
                `updated_at`   = :updated_at
            WHERE `id` = :id
              AND `status` = 'scheduled'
              AND `triggered_at` IS NULL
        ");

        $stmt->execute([
            ':id'           => $id,
            ':triggered_at' => $nowStr,
            ':history_json' => $historyJson,
            ':updated_at'   => $nowStr,
        ]);

        return $stmt->rowCount() === 1;
    }

    public function markNotified(int $id, DateTimeImmutable $nowUtc): void
    {
        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `ticket_follow_ups`
            SET `notified_at` = :notified_at,
                `updated_at`  = :updated_at
            WHERE `id` = :id
              AND `notified_at` IS NULL
        ");
        $stmt->execute([
            ':id'          => $id,
            ':notified_at' => $nowStr,
            ':updated_at'  => $nowStr,
        ]);
    }

    /**
     * Synchronisiert die denormalisierten Schnellzugriffsspalten auf `tickets`.
     */
    public function syncTicketColumns(
        int $ticketId,
        ?DateTimeImmutable $followUpAtUtc,
        ?TicketFollowUpStatus $followUpStatus,
        ?DateTimeImmutable $followUpSetAtUtc,
    ): void {
        if ($ticketId <= 0 || !$this->hasTicketFollowUpColumns()) {
            return;
        }

        $stmt = $this->pdo->prepare("
            UPDATE `tickets`
            SET `follow_up_at`     = :follow_up_at,
                `follow_up_status` = :follow_up_status,
                `follow_up_set_at` = :follow_up_set_at
            WHERE `id` = :ticket_id
        ");
        $stmt->execute([
            ':ticket_id'        => $ticketId,
            ':follow_up_at'     => $followUpAtUtc?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':follow_up_status' => $followUpStatus?->value,
            ':follow_up_set_at' => $followUpSetAtUtc?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Liefert geplante Wiedervorlagen, deren Fälligkeitszeitpunkt erreicht ist.
     *
     * @return list<TicketFollowUp>
     */
    public function findScheduledDueBefore(DateTimeImmutable $nowUtc, int $limit = 200): array
    {
        if (!$this->hasTable()) {
            return [];
        }

        $clampedLimit = max(1, min(500, $limit));
        $nowStr = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare(
            $this->baseSelectSql()
            . " WHERE f.`status` = 'scheduled'"
            . "   AND f.`triggered_at` IS NULL"
            . "   AND f.`due_at` <= :now_utc"
            . " ORDER BY f.`due_at` ASC, f.`id` ASC"
            . " LIMIT {$clampedLimit}"
        );
        $stmt->execute([':now_utc' => $nowStr]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrate($row);
        }

        return $items;
    }

    /**
     * Zählt fällige (`due`) Wiedervorlagen offener Tickets für einen Bearbeiter unter strikter
     * Wahrung der Service-Center-Isolation (Fail-Closed bei leerer Center-Liste).
     *
     * @param list<int>|null $allowedServiceCenterIds null = System-Admin / service_center.view_all / Revisor
     */
    public function countDueForStaffUser(int $userId, ?array $allowedServiceCenterIds, bool $includeAllInCenter = false): int
    {
        $counts = $this->countActiveByStatusForStaffUser($userId, $allowedServiceCenterIds, $includeAllInCenter);
        return $counts['due'];
    }

    /**
     * Liefert Zähler für fällige (`due`) und geplante (`scheduled`) Wiedervorlagen offener Tickets.
     *
     * @param list<int>|null $allowedServiceCenterIds null = System-Admin / service_center.view_all / Revisor
     * @return array{due: int, scheduled: int, total: int}
     */
    public function countActiveByStatusForStaffUser(
        int $userId,
        ?array $allowedServiceCenterIds,
        bool $includeAllInCenter = false,
    ): array {
        if ($userId <= 0 || !$this->hasTicketFollowUpColumns()) {
            return ['due' => 0, 'scheduled' => 0, 'total' => 0];
        }

        if ($allowedServiceCenterIds !== null && $allowedServiceCenterIds === []) {
            return ['due' => 0, 'scheduled' => 0, 'total' => 0];
        }

        $where = "t.`type` IN ('incident', 'service_request')"
            . " AND t.`status` NOT IN ('resolved', 'closed')"
            . " AND t.`follow_up_status` IN ('due', 'scheduled')"
            . " AND t.`follow_up_at` IS NOT NULL";
        $params = [];

        if ($allowedServiceCenterIds !== null) {
            $scPlaceholders = [];
            foreach (array_values($allowedServiceCenterIds) as $idx => $scId) {
                $key = ':sc_' . $idx;
                $scPlaceholders[] = $key;
                $params[$key] = (int) $scId;
            }
            $where .= " AND t.`service_center_id` IN (" . implode(', ', $scPlaceholders) . ")";
        }

        if (!$includeAllInCenter) {
            $where .= " AND (t.`assigned_agent_id` = :uid OR t.`assigned_agent_id` IS NULL)";
            $params[':uid'] = $userId;
        }

        $stmt = $this->pdo->prepare("
            SELECT
                SUM(CASE WHEN t.`follow_up_status` = 'due' THEN 1 ELSE 0 END) AS `due_cnt`,
                SUM(CASE WHEN t.`follow_up_status` = 'scheduled' THEN 1 ELSE 0 END) AS `scheduled_cnt`
            FROM `tickets` t
            WHERE {$where}
        ");
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $due = is_array($row) ? (int) ($row['due_cnt'] ?? 0) : 0;
        $scheduled = is_array($row) ? (int) ($row['scheduled_cnt'] ?? 0) : 0;

        return [
            'due'       => $due,
            'scheduled' => $scheduled,
            'total'     => $due + $scheduled,
        ];
    }

    /**
     * Aggregierte Kennzahlen für die Admin-Vorschaukarte unter /admin/transitions (ohne Einzelticket-Leaks).
     *
     * @return array{scheduled: int, due: int}
     */
    public function getGlobalPreviewCounts(): array
    {
        if (!$this->hasTicketFollowUpColumns()) {
            return ['scheduled' => 0, 'due' => 0];
        }

        $stmt = $this->pdo->query("
            SELECT
                SUM(CASE WHEN `follow_up_status` = 'scheduled' THEN 1 ELSE 0 END) AS `scheduled_cnt`,
                SUM(CASE WHEN `follow_up_status` = 'due' THEN 1 ELSE 0 END) AS `due_cnt`
            FROM `tickets`
            WHERE `type` IN ('incident', 'service_request')
              AND `status` NOT IN ('resolved', 'closed')
              AND `follow_up_status` IN ('scheduled', 'due')
        ");
        $row = $stmt !== false ? $stmt->fetch(PDO::FETCH_ASSOC) : false;

        return [
            'scheduled' => is_array($row) ? (int) ($row['scheduled_cnt'] ?? 0) : 0,
            'due'       => is_array($row) ? (int) ($row['due_cnt'] ?? 0) : 0,
        ];
    }

    private function baseSelectSql(): string
    {
        return "
            SELECT
                f.*,
                CASE WHEN uc.`id` IS NOT NULL THEN TRIM(CONCAT(COALESCE(uc.`first_name`, ''), ' ', COALESCE(uc.`last_name`, ''))) ELSE NULL END AS `created_by_name`,
                CASE WHEN uu.`id` IS NOT NULL THEN TRIM(CONCAT(COALESCE(uu.`first_name`, ''), ' ', COALESCE(uu.`last_name`, ''))) ELSE NULL END AS `updated_by_name`,
                CASE WHEN ur.`id` IS NOT NULL THEN TRIM(CONCAT(COALESCE(ur.`first_name`, ''), ' ', COALESCE(ur.`last_name`, ''))) ELSE NULL END AS `resolved_by_name`
            FROM `ticket_follow_ups` f
            LEFT JOIN `users` uc ON uc.`id` = f.`created_by_user_id`
            LEFT JOIN `users` uu ON uu.`id` = f.`updated_by_user_id`
            LEFT JOIN `users` ur ON ur.`id` = f.`resolved_by_user_id`
        ";
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): TicketFollowUp
    {
        $history = [];
        if (isset($row['history_json']) && is_string($row['history_json']) && trim($row['history_json']) !== '') {
            $decoded = json_decode($row['history_json'], true);
            if (is_array($decoded)) {
                foreach ($decoded as $entry) {
                    if (is_array($entry)) {
                        $history[] = $entry;
                    }
                }
            }
        }

        $status = TicketFollowUpStatus::tryFrom((string) ($row['status'] ?? '')) ?? TicketFollowUpStatus::SCHEDULED;

        return new TicketFollowUp(
            id:               (int) $row['id'],
            ticketId:         (int) $row['ticket_id'],
            status:           $status,
            dueAt:            new DateTimeImmutable((string) $row['due_at'], $this->utc),
            note:             isset($row['note']) && is_string($row['note']) && trim($row['note']) !== '' ? $row['note'] : null,
            autoResumeOnDue:  !empty($row['auto_resume_on_due']),
            cancelOnReply:    !empty($row['cancel_on_reply']),
            createdByUserId:  isset($row['created_by_user_id']) && $row['created_by_user_id'] !== null ? (int) $row['created_by_user_id'] : null,
            createdByName:    isset($row['created_by_name']) && is_string($row['created_by_name']) && trim($row['created_by_name']) !== '' ? trim($row['created_by_name']) : null,
            updatedByUserId:  isset($row['updated_by_user_id']) && $row['updated_by_user_id'] !== null ? (int) $row['updated_by_user_id'] : null,
            updatedByName:    isset($row['updated_by_name']) && is_string($row['updated_by_name']) && trim($row['updated_by_name']) !== '' ? trim($row['updated_by_name']) : null,
            triggeredAt:      !empty($row['triggered_at']) ? new DateTimeImmutable((string) $row['triggered_at'], $this->utc) : null,
            notifiedAt:       !empty($row['notified_at']) ? new DateTimeImmutable((string) $row['notified_at'], $this->utc) : null,
            resolvedAt:       !empty($row['resolved_at']) ? new DateTimeImmutable((string) $row['resolved_at'], $this->utc) : null,
            resolvedByUserId: isset($row['resolved_by_user_id']) && $row['resolved_by_user_id'] !== null ? (int) $row['resolved_by_user_id'] : null,
            resolvedByName:   isset($row['resolved_by_name']) && is_string($row['resolved_by_name']) && trim($row['resolved_by_name']) !== '' ? trim($row['resolved_by_name']) : null,
            resolutionReason: isset($row['resolution_reason']) && is_string($row['resolution_reason']) && trim($row['resolution_reason']) !== '' ? $row['resolution_reason'] : null,
            rescheduleCount:  isset($row['reschedule_count']) ? (int) $row['reschedule_count'] : 0,
            history:          $history,
            createdAt:        new DateTimeImmutable((string) $row['created_at'], $this->utc),
            updatedAt:        new DateTimeImmutable((string) $row['updated_at'], $this->utc),
        );
    }
}
