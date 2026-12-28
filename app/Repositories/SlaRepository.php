<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\EnqueueMailDto;
use App\Enums\MailQueueStatus;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Models\Holiday;
use App\Models\MailQueueItem;
use App\Models\RoutingRule;
use App\Models\SlaPause;
use App\Models\SlaProfile;
use App\Models\TicketSubtask;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Kapselt alle SQL-Zugriffe für Meilenstein 3:
 * SLA-Profile, Feiertagskalender, SLA-Pausen, Routing-Regeln, Sub-Tasks,
 * SMTP-Mail-Queue und IMAP-Ingest-Protollierung (Architekturregel 3).
 *
 * WICHTIG: Keine Transaktionssteuerung und keine Geschäftslogik in diesem Repository!
 */
class SlaRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    /**
     * @return list<SlaProfile>
     */
    public function findAllProfiles(): array
    {
        $stmt = $this->pdo->query("
            SELECT *
            FROM `sla_profiles`
            ORDER BY FIELD(`priority`, 'p1_critical', 'p2_high', 'p3_medium', 'p4_low'), `id` ASC
        ");

        $profiles = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $profiles[] = $this->hydrateProfile($row);
        }

        return $profiles;
    }

    public function findProfileById(int $id): ?SlaProfile
    {
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM `sla_profiles`
            WHERE `id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrateProfile($row) : null;
    }

    public function findActiveProfileByPriority(Priority $priority): ?SlaProfile
    {
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM `sla_profiles`
            WHERE `priority` = :priority
              AND `is_active` = 1
            LIMIT 1
        ");
        $stmt->execute([':priority' => $priority->value]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrateProfile($row) : null;
    }

    public function getPriorityMatrix(): ?array
    {
        try {
            $stmt = $this->pdo->prepare("SELECT `setting_value` FROM `system_settings` WHERE `setting_key` = 'sla_priority_matrix' LIMIT 1");
            $stmt->execute();
            $val = $stmt->fetchColumn();
            if ($val === false || $val === null || $val === '') {
                return null;
            }
            $decoded = json_decode((string) $val, true);
            return is_array($decoded) ? $decoded : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function savePriorityMatrix(array $matrix, DateTimeImmutable $nowUtc): void
    {
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $encoded = json_encode($matrix, JSON_THROW_ON_ERROR);
        $checkStmt = $this->pdo->prepare("SELECT COUNT(*) FROM `system_settings` WHERE `setting_key` = 'sla_priority_matrix'");
        $checkStmt->execute();

        if ((int) $checkStmt->fetchColumn() > 0) {
            $stmt = $this->pdo->prepare("
                UPDATE `system_settings`
                SET `setting_value` = :val,
                    `updated_at`    = :updated_at
                WHERE `setting_key` = 'sla_priority_matrix'
            ");
            $stmt->execute([
                ':val'        => $encoded,
                ':updated_at' => $timestamp,
            ]);
            return;
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO `system_settings` (`setting_key`, `setting_value`, `created_at`, `updated_at`)
            VALUES ('sla_priority_matrix', :val, :created_at, :updated_at)
        ");
        $stmt->execute([
            ':val'        => $encoded,
            ':created_at' => $timestamp,
            ':updated_at' => $timestamp,
        ]);
    }

    public function resetPriorityMatrix(DateTimeImmutable $nowUtc): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM `system_settings` WHERE `setting_key` = 'sla_priority_matrix'");
        $stmt->execute();
    }

    /**
     * @param list<int>|null $businessDays
     */
    public function updateProfile(
        int $id,
        int $responseTimeMinutes,
        int $resolutionTimeMinutes,
        int $warningThresholdPercent,
        string $workStartTime,
        string $workEndTime,
        bool $is24x7,
        DateTimeImmutable $nowUtc,
        ?string $name = null,
        ?array $businessDays = null,
        ?string $timezone = null,
        ?string $calendarCode = null,
    ): bool {
        $fields = [
            '`response_time_minutes`     = :response_time_minutes',
            '`resolution_time_minutes`   = :resolution_time_minutes',
            '`warning_threshold_percent` = :warning_threshold_percent',
            '`work_start_time`           = :work_start_time',
            '`work_end_time`             = :work_end_time',
            '`is_24x7`                   = :is_24x7',
            '`updated_at`                = :updated_at',
        ];
        $params = [
            ':response_time_minutes'     => $responseTimeMinutes,
            ':resolution_time_minutes'   => $resolutionTimeMinutes,
            ':warning_threshold_percent' => $warningThresholdPercent,
            ':work_start_time'           => $workStartTime,
            ':work_end_time'             => $workEndTime,
            ':is_24x7'                   => $is24x7 ? 1 : 0,
            ':updated_at'                => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':id'                        => $id,
        ];

        if ($name !== null && trim($name) !== '') {
            $fields[] = '`name` = :name';
            $params[':name'] = trim($name);
        }
        if ($businessDays !== null) {
            $fields[] = '`business_days` = :business_days';
            $params[':business_days'] = json_encode(array_values($businessDays));
        }
        if ($timezone !== null && trim($timezone) !== '') {
            $fields[] = '`timezone` = :timezone';
            $params[':timezone'] = trim($timezone);
        }
        if ($calendarCode !== null && trim($calendarCode) !== '') {
            $fields[] = '`calendar_code` = :calendar_code';
            $params[':calendar_code'] = trim($calendarCode);
        }

        $sql = "UPDATE `sla_profiles` SET " . implode(', ', $fields) . " WHERE `id` = :id";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->rowCount() >= 0;
    }

    /**
     * @return list<Holiday>
     */
    public function findHolidaysByCalendar(string $calendarCode = 'DE-BUND'): array
    {
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM `holidays`
            WHERE `calendar_code` = :calendar_code
            ORDER BY `holiday_date` ASC
        ");
        $stmt->execute([':calendar_code' => $calendarCode]);

        $holidays = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $holidays[] = $this->hydrateHoliday($row);
        }

        return $holidays;
    }

    public function findHolidayById(int $id): ?Holiday
    {
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM `holidays`
            WHERE `id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrateHoliday($row) : null;
    }

    public function updateHoliday(
        int $id,
        string $calendarCode,
        string $holidayDate,
        string $name,
        bool $isHalfDay,
    ): bool {
        $stmt = $this->pdo->prepare("
            UPDATE `holidays`
            SET `calendar_code` = :calendar_code,
                `holiday_date`  = :holiday_date,
                `name`          = :name,
                `is_half_day`   = :is_half_day
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':calendar_code' => $calendarCode,
            ':holiday_date'  => $holidayDate,
            ':name'          => $name,
            ':is_half_day'   => $isHalfDay ? 1 : 0,
            ':id'            => $id,
        ]);

        return $stmt->rowCount() >= 0;
    }

    public function deleteHoliday(int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM `holidays` WHERE `id` = :id");
        $stmt->execute([':id' => $id]);

        return $stmt->rowCount() > 0;
    }

    public function insertHoliday(
        string $calendarCode,
        string $holidayDate,
        string $name,
        bool $isHalfDay,
        DateTimeImmutable $nowUtc,
    ): int {
        $checkStmt = $this->pdo->prepare("
            SELECT `id` FROM `holidays`
            WHERE `calendar_code` = :calendar_code AND `holiday_date` = :holiday_date
        ");
        $checkStmt->execute([
            ':calendar_code' => $calendarCode,
            ':holiday_date'  => $holidayDate,
        ]);
        $existingId = $checkStmt->fetchColumn();

        if ($existingId !== false) {
            $updStmt = $this->pdo->prepare("
                UPDATE `holidays`
                SET `name`        = :name,
                    `is_half_day` = :is_half_day
                WHERE `id` = :id
            ");
            $updStmt->execute([
                ':name'        => $name,
                ':is_half_day' => $isHalfDay ? 1 : 0,
                ':id'          => (int) $existingId,
            ]);
            return (int) $existingId;
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO `holidays` (`calendar_code`, `holiday_date`, `name`, `is_half_day`, `created_at`)
            VALUES (:calendar_code, :holiday_date, :name, :is_half_day, :created_at)
        ");

        $stmt->execute([
            ':calendar_code' => $calendarCode,
            ':holiday_date'  => $holidayDate,
            ':name'          => $name,
            ':is_half_day'   => $isHalfDay ? 1 : 0,
            ':created_at'    => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return list<SlaPause>
     */
    public function findPausesByTicketId(int $ticketId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                sp.*,
                CASE
                    WHEN u.`id` IS NOT NULL THEN CONCAT(u.`first_name`, ' ', u.`last_name`)
                    ELSE NULL
                END AS `created_by_user_name`
            FROM `sla_pauses` sp
            LEFT JOIN `users` u ON u.`id` = sp.`created_by_user_id`
            WHERE sp.`ticket_id` = :ticket_id
            ORDER BY sp.`started_at` ASC, sp.`id` ASC
        ");
        $stmt->execute([':ticket_id' => $ticketId]);

        $pauses = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $pauses[] = $this->hydratePause($row);
        }

        return $pauses;
    }

    public function findOpenPauseByTicketId(int $ticketId): ?SlaPause
    {
        $stmt = $this->pdo->prepare("
            SELECT
                sp.*,
                CASE
                    WHEN u.`id` IS NOT NULL THEN CONCAT(u.`first_name`, ' ', u.`last_name`)
                    ELSE NULL
                END AS `created_by_user_name`
            FROM `sla_pauses` sp
            LEFT JOIN `users` u ON u.`id` = sp.`created_by_user_id`
            WHERE sp.`ticket_id` = :ticket_id
              AND sp.`ended_at` IS NULL
            ORDER BY sp.`started_at` DESC, sp.`id` DESC
            LIMIT 1
        ");
        $stmt->execute([':ticket_id' => $ticketId]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydratePause($row) : null;
    }

    public function insertPause(
        int $ticketId,
        TicketStatus $pauseStatus,
        ?string $reason,
        DateTimeImmutable $startedAtUtc,
        ?int $createdByUserId,
    ): int {
        $timestamp = $startedAtUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            INSERT INTO `sla_pauses` (
                `ticket_id`,
                `pause_status`,
                `reason`,
                `started_at`,
                `ended_at`,
                `net_paused_seconds`,
                `created_by_user_id`,
                `created_at`
            ) VALUES (
                :ticket_id,
                :pause_status,
                :reason,
                :started_at,
                NULL,
                0,
                :created_by_user_id,
                :created_at
            )
        ");

        $stmt->execute([
            ':ticket_id'          => $ticketId,
            ':pause_status'       => $pauseStatus->value,
            ':reason'             => $reason !== null ? substr(trim($reason), 0, 255) : null,
            ':started_at'         => $timestamp,
            ':created_by_user_id' => $createdByUserId,
            ':created_at'         => $timestamp,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function closePause(
        int $pauseId,
        DateTimeImmutable $endedAtUtc,
        int $netPausedSeconds,
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE `sla_pauses`
            SET `ended_at`           = :ended_at,
                `net_paused_seconds` = :net_paused_seconds
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':ended_at'           => $endedAtUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':net_paused_seconds' => max(0, $netPausedSeconds),
            ':id'                 => $pauseId,
        ]);
    }

    /**
     * @return list<RoutingRule>
     */
    public function findActiveRoutingRules(): array
    {
        $stmt = $this->pdo->query("
            SELECT
                rr.*,
                sc.`name` AS `target_service_center_name`,
                CASE
                    WHEN u.`id` IS NOT NULL THEN CONCAT(u.`first_name`, ' ', u.`last_name`)
                    ELSE NULL
                END AS `target_agent_name`
            FROM `routing_rules` rr
            LEFT JOIN `users` u ON u.`id` = rr.`target_agent_id`
            LEFT JOIN `service_centers` sc ON sc.`id` = rr.`target_service_center_id`
            WHERE rr.`is_active` = 1
            ORDER BY rr.`priority_order` ASC, rr.`id` ASC
        ");

        $rules = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $rules[] = $this->hydrateRoutingRule($row);
        }

        return $rules;
    }

    /**
     * @return list<RoutingRule>
     */
    public function findAllRoutingRules(): array
    {
        $stmt = $this->pdo->query("
            SELECT
                rr.*,
                sc.`name` AS `target_service_center_name`,
                CASE
                    WHEN u.`id` IS NOT NULL THEN CONCAT(u.`first_name`, ' ', u.`last_name`)
                    ELSE NULL
                END AS `target_agent_name`
            FROM `routing_rules` rr
            LEFT JOIN `users` u ON u.`id` = rr.`target_agent_id`
            LEFT JOIN `service_centers` sc ON sc.`id` = rr.`target_service_center_id`
            ORDER BY rr.`priority_order` ASC, rr.`id` ASC
        ");

        $rules = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $rules[] = $this->hydrateRoutingRule($row);
        }

        return $rules;
    }

    public function findRoutingRuleById(int $id): ?RoutingRule
    {
        $stmt = $this->pdo->prepare("
            SELECT
                rr.*,
                sc.`name` AS `target_service_center_name`,
                CASE
                    WHEN u.`id` IS NOT NULL THEN CONCAT(u.`first_name`, ' ', u.`last_name`)
                    ELSE NULL
                END AS `target_agent_name`
            FROM `routing_rules` rr
            LEFT JOIN `users` u ON u.`id` = rr.`target_agent_id`
            LEFT JOIN `service_centers` sc ON sc.`id` = rr.`target_service_center_id`
            WHERE rr.`id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrateRoutingRule($row) : null;
    }

    /**
     * @param list<array{title: string, assigned_group: string}> $subtaskTemplates
     */
    public function insertRoutingRule(
        string $name,
        ?string $matchCategory,
        ?string $matchCatalogSlug,
        ?int $targetServiceCenterId,
        ?int $targetAgentId,
        array $subtaskTemplates,
        int $priorityOrder,
        bool $isActive,
        DateTimeImmutable $nowUtc,
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO `routing_rules` (
                `name`, `match_category`, `match_catalog_slug`,
                `target_service_center_id`, `target_agent_id`,
                `subtask_templates`, `priority_order`, `is_active`, `created_at`
            ) VALUES (
                :name, :match_category, :match_catalog_slug,
                :target_service_center_id, :target_agent_id,
                :subtask_templates, :priority_order, :is_active, :created_at
            )
        ");

        $stmt->execute([
            ':name'                     => $name,
            ':match_category'           => $matchCategory,
            ':match_catalog_slug'       => $matchCatalogSlug,
            ':target_service_center_id' => $targetServiceCenterId,
            ':target_agent_id'          => $targetAgentId,
            ':subtask_templates'        => json_encode($subtaskTemplates, JSON_THROW_ON_ERROR),
            ':priority_order'           => $priorityOrder,
            ':is_active'                => $isActive ? 1 : 0,
            ':created_at'               => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param list<array{title: string, assigned_group: string}> $subtaskTemplates
     */
    public function updateRoutingRule(
        int $id,
        string $name,
        ?string $matchCategory,
        ?string $matchCatalogSlug,
        ?int $targetServiceCenterId,
        ?int $targetAgentId,
        array $subtaskTemplates,
        int $priorityOrder,
        bool $isActive,
    ): bool {
        $stmt = $this->pdo->prepare("
            UPDATE `routing_rules`
            SET `name`                     = :name,
                `match_category`           = :match_category,
                `match_catalog_slug`       = :match_catalog_slug,
                `target_service_center_id` = :target_service_center_id,
                `target_agent_id`          = :target_agent_id,
                `subtask_templates`        = :subtask_templates,
                `priority_order`           = :priority_order,
                `is_active`                = :is_active
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':name'                     => $name,
            ':match_category'           => $matchCategory,
            ':match_catalog_slug'       => $matchCatalogSlug,
            ':target_service_center_id' => $targetServiceCenterId,
            ':target_agent_id'          => $targetAgentId,
            ':subtask_templates'        => json_encode($subtaskTemplates, JSON_THROW_ON_ERROR),
            ':priority_order'           => $priorityOrder,
            ':is_active'                => $isActive ? 1 : 0,
            ':id'                       => $id,
        ]);

        return $stmt->rowCount() >= 0;
    }

    public function deleteRoutingRule(int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM `routing_rules` WHERE `id` = :id");
        $stmt->execute([':id' => $id]);

        return $stmt->rowCount() > 0;
    }

    public function toggleRoutingRuleActive(int $id, bool $isActive): bool
    {
        $stmt = $this->pdo->prepare("UPDATE `routing_rules` SET `is_active` = :is_active WHERE `id` = :id");
        $stmt->execute([
            ':is_active' => $isActive ? 1 : 0,
            ':id'        => $id,
        ]);

        return $stmt->rowCount() >= 0;
    }

    /**
     * @return list<TicketSubtask>
     */
    public function findSubtasksByTicketId(int $ticketId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                ts.*,
                CASE
                    WHEN u.`id` IS NOT NULL THEN CONCAT(u.`first_name`, ' ', u.`last_name`)
                    ELSE NULL
                END AS `completed_by_user_name`
            FROM `ticket_subtasks` ts
            LEFT JOIN `users` u ON u.`id` = ts.`completed_by_user_id`
            WHERE ts.`ticket_id` = :ticket_id
            ORDER BY ts.`id` ASC
        ");
        $stmt->execute([':ticket_id' => $ticketId]);

        $subtasks = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $subtasks[] = $this->hydrateSubtask($row);
        }

        return $subtasks;
    }

    public function findSubtaskById(int $subtaskId): ?TicketSubtask
    {
        $stmt = $this->pdo->prepare("
            SELECT
                ts.*,
                CASE
                    WHEN u.`id` IS NOT NULL THEN CONCAT(u.`first_name`, ' ', u.`last_name`)
                    ELSE NULL
                END AS `completed_by_user_name`
            FROM `ticket_subtasks` ts
            LEFT JOIN `users` u ON u.`id` = ts.`completed_by_user_id`
            WHERE ts.`id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $subtaskId]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrateSubtask($row) : null;
    }

    public function insertSubtask(
        int $ticketId,
        string $title,
        string $assignedGroup,
        DateTimeImmutable $nowUtc,
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO `ticket_subtasks` (
                `ticket_id`,
                `title`,
                `assigned_group`,
                `is_completed`,
                `created_at`
            ) VALUES (
                :ticket_id,
                :title,
                :assigned_group,
                0,
                :created_at
            )
        ");

        $stmt->execute([
            ':ticket_id'      => $ticketId,
            ':title'          => $title,
            ':assigned_group' => $assignedGroup,
            ':created_at'     => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateSubtaskCompletion(
        int $subtaskId,
        bool $isCompleted,
        ?int $completedByUserId,
        ?DateTimeImmutable $completedAtUtc,
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE `ticket_subtasks`
            SET `is_completed`         = :is_completed,
                `completed_by_user_id` = :completed_by_user_id,
                `completed_at`         = :completed_at
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':is_completed'         => $isCompleted ? 1 : 0,
            ':completed_by_user_id' => $isCompleted ? $completedByUserId : null,
            ':completed_at'         => $isCompleted ? $completedAtUtc?->setTimezone($this->utc)->format('Y-m-d H:i:s') : null,
            ':id'                   => $subtaskId,
        ]);
    }

    public function enqueueMail(EnqueueMailDto $dto, DateTimeImmutable $nowUtc): int
    {
        $timestamp = $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');

        if ($dto->messageIdHeader !== null && trim($dto->messageIdHeader) !== '') {
            $checkStmt = $this->pdo->prepare("
                SELECT COUNT(*) FROM `mail_queue`
                WHERE `message_id_header` = :message_id_header
            ");
            $checkStmt->execute([':message_id_header' => $dto->messageIdHeader]);
            if ((int) $checkStmt->fetchColumn() > 0) {
                return 0;
            }
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO `mail_queue` (
                `ticket_id`,
                `mail_account_id`,
                `service_center_id`,
                `recipient_email`,
                `recipient_name`,
                `subject`,
                `body_text`,
                `event_name`,
                `message_id_header`,
                `in_reply_to_header`,
                `status`,
                `attempts`,
                `max_attempts`,
                `scheduled_at`,
                `created_at`
            ) VALUES (
                :ticket_id,
                :mail_account_id,
                :service_center_id,
                :recipient_email,
                :recipient_name,
                :subject,
                :body_text,
                :event_name,
                :message_id_header,
                :in_reply_to_header,
                :status,
                0,
                3,
                :scheduled_at,
                :created_at
            )
        ");

        $stmt->execute([
            ':ticket_id'          => $dto->ticketId,
            ':mail_account_id'    => $dto->mailAccountId,
            ':service_center_id'  => $dto->serviceCenterId,
            ':recipient_email'    => $dto->recipientEmail,
            ':recipient_name'     => $dto->recipientName,
            ':subject'            => $dto->subject,
            ':body_text'          => $dto->bodyText,
            ':event_name'         => $dto->eventName,
            ':message_id_header'  => $dto->messageIdHeader,
            ':in_reply_to_header' => $dto->inReplyToHeader,
            ':status'             => MailQueueStatus::QUEUED->value,
            ':scheduled_at'       => $timestamp,
            ':created_at'         => $timestamp,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return list<MailQueueItem>
     */
    public function findPendingMailQueueBatch(DateTimeImmutable $nowUtc, int $limit = 25): array
    {
        $safeLimit = max(1, min(100, $limit));
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM `mail_queue`
            WHERE `status` = 'queued'
              AND `scheduled_at` <= :now
              AND `attempts` < `max_attempts`
            ORDER BY `scheduled_at` ASC, `id` ASC
            LIMIT {$safeLimit}
        ");
        $stmt->execute([
            ':now' => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrateMailQueueItem($row);
        }

        return $items;
    }

    /**
     * @return list<MailQueueItem>
     */
    public function findRecentMailQueue(int $limit = 25): array
    {
        $safeLimit = max(1, min(100, $limit));
        $stmt = $this->pdo->query("
            SELECT *
            FROM `mail_queue`
            ORDER BY `id` DESC
            LIMIT {$safeLimit}
        ");

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrateMailQueueItem($row);
        }

        return $items;
    }

    public function markMailSending(int $id): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE `mail_queue`
            SET `status`   = 'sending',
                `attempts` = `attempts` + 1
            WHERE `id` = :id
              AND `status` = 'queued'
        ");
        $stmt->execute([':id' => $id]);

        return $stmt->rowCount() === 1;
    }

    public const REDACTED_MAIL_BODY_PLACEHOLDER = '[Aus Sicherheitsgründen nach Versand entfernt]';

    public function markMailSent(int $id, DateTimeImmutable $sentAtUtc): void
    {
        // Warum: Transaktionale Sicherheits-Mails (Passwort-Reset- & CSAT-Einmaltokens)
        // dürfen nach dem Versand nicht dauerhaft im Klartext in `mail_queue` verbleiben.
        $stmt = $this->pdo->prepare("
            UPDATE `mail_queue`
            SET `status`     = 'sent',
                `sent_at`    = :sent_at,
                `last_error` = NULL,
                `body_text`  = CASE
                    WHEN `event_name` IN ('auth.password_reset', 'ticket.csat_survey')
                      OR `event_name` LIKE 'auth.%'
                      OR `event_name` LIKE 'csat.%'
                    THEN :redacted_body
                    ELSE `body_text`
                END
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':sent_at'       => $sentAtUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':redacted_body' => self::REDACTED_MAIL_BODY_PLACEHOLDER,
            ':id'            => $id,
        ]);
    }

    public function markMailFailed(
        int $id,
        string $error,
        bool $finalFailure,
        DateTimeImmutable $nextRetryAtUtc,
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE `mail_queue`
            SET `status`       = :status,
                `last_error`   = :last_error,
                `scheduled_at` = :scheduled_at
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':status'       => $finalFailure ? MailQueueStatus::FAILED->value : MailQueueStatus::QUEUED->value,
            ':last_error'   => $error,
            ':scheduled_at' => $nextRetryAtUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':id'           => $id,
        ]);
    }

    public function hasIngestedMessageId(string $messageId): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT 1
            FROM `mail_ingest_logs`
            WHERE `message_id` = :message_id
            LIMIT 1
        ");
        $stmt->execute([':message_id' => $messageId]);

        return (bool) $stmt->fetchColumn();
    }

    public function countRecentIngestsBySender(string $senderEmail, DateTimeImmutable $sinceUtc): int
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM `mail_ingest_logs`
            WHERE `sender_email` = :sender_email
              AND `processed_at` >= :since
              AND `action_taken` IN ('ticket_created', 'comment_added')
        ");
        $stmt->execute([
            ':sender_email' => strtolower(trim($senderEmail)),
            ':since'        => $sinceUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        return (int) $stmt->fetchColumn();
    }

    public function insertIngestLog(
        string $messageId,
        ?string $inReplyTo,
        string $senderEmail,
        string $subject,
        ?int $ticketId,
        string $actionTaken,
        ?string $suppressionReason,
        DateTimeImmutable $processedAtUtc,
        ?int $mailAccountId = null,
        ?int $serviceCenterId = null,
        ?string $rawHeaders = null,
    ): int {
        $cleanMessageId = substr(trim($messageId), 0, 255);
        $checkStmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM `mail_ingest_logs`
            WHERE `message_id` = :message_id
        ");
        $checkStmt->execute([':message_id' => $cleanMessageId]);
        if ((int) $checkStmt->fetchColumn() > 0) {
            return 0;
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO `mail_ingest_logs` (
                `mail_account_id`,
                `service_center_id`,
                `message_id`,
                `in_reply_to`,
                `sender_email`,
                `subject`,
                `ticket_id`,
                `action_taken`,
                `suppression_reason`,
                `raw_headers`,
                `processed_at`
            ) VALUES (
                :mail_account_id,
                :service_center_id,
                :message_id,
                :in_reply_to,
                :sender_email,
                :subject,
                :ticket_id,
                :action_taken,
                :suppression_reason,
                :raw_headers,
                :processed_at
            )
        ");

        $stmt->execute([
            ':mail_account_id'    => $mailAccountId,
            ':service_center_id'  => $serviceCenterId,
            ':message_id'         => $cleanMessageId,
            ':in_reply_to'        => $inReplyTo !== null ? substr(trim($inReplyTo), 0, 255) : null,
            ':sender_email'       => strtolower(substr(trim($senderEmail), 0, 191)),
            ':subject'            => substr(trim($subject), 0, 255),
            ':ticket_id'          => $ticketId,
            ':action_taken'       => $actionTaken,
            ':suppression_reason' => $suppressionReason !== null ? substr(trim($suppressionReason), 0, 255) : null,
            ':raw_headers'        => $rawHeaders,
            ':processed_at'       => $processedAtUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Ergänzt an einem bestehenden mail_ingest_logs-Datensatz Sicherheits-, Match- und Quarantäne-Metadaten (F-118).
     */
    public function updateIngestSecurityMetadata(
        int $ingestLogId,
        ?string $quarantineStatus = null,
        ?string $quarantineReason = null,
        ?string $matchedEntityType = null,
        ?int $matchedEntityId = null,
        ?string $matchedVia = null,
        ?string $authVerificationStatus = null,
        ?string $quarantineBodyText = null,
        ?string $quarantineFromName = null,
        ?string $quarantineCcEmails = null,
        ?DateTimeImmutable $quarantineExpiresAtUtc = null,
    ): void {
        if ($ingestLogId <= 0) {
            return;
        }

        $stmt = $this->pdo->prepare("
            UPDATE `mail_ingest_logs`
            SET
                `quarantine_status`        = :quarantine_status,
                `quarantine_reason`        = :quarantine_reason,
                `matched_entity_type`      = :matched_entity_type,
                `matched_entity_id`        = :matched_entity_id,
                `matched_via`              = :matched_via,
                `auth_verification_status` = :auth_verification_status,
                `quarantine_body_text`     = :quarantine_body_text,
                `quarantine_from_name`     = :quarantine_from_name,
                `quarantine_cc_emails`     = :quarantine_cc_emails,
                `quarantine_expires_at`    = :quarantine_expires_at
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':quarantine_status'        => $quarantineStatus,
            ':quarantine_reason'        => $quarantineReason !== null ? substr(trim($quarantineReason), 0, 80) : null,
            ':matched_entity_type'      => $matchedEntityType,
            ':matched_entity_id'        => $matchedEntityId,
            ':matched_via'              => $matchedVia,
            ':auth_verification_status' => $authVerificationStatus,
            ':quarantine_body_text'     => $quarantineBodyText,
            ':quarantine_from_name'     => $quarantineFromName !== null ? substr(trim($quarantineFromName), 0, 255) : null,
            ':quarantine_cc_emails'     => $quarantineCcEmails,
            ':quarantine_expires_at'    => $quarantineExpiresAtUtc?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':id'                       => $ingestLogId,
        ]);
    }

    public function findTicketIdByMessageReference(string $refMessageId): ?int
    {
        $cleanRef = trim($refMessageId);
        if ($cleanRef === '') {
            return null;
        }

        // 1. Suche in ticket_emails.message_id (F-013: Outbound/Inbound Mails)
        try {
            $stmtEmails = $this->pdo->prepare("
                SELECT `ticket_id`
                FROM `ticket_emails`
                WHERE `message_id` = :msg_id
                LIMIT 1
            ");
            $stmtEmails->execute([':msg_id' => $cleanRef]);
            $teId = $stmtEmails->fetchColumn();
            if ($teId !== false && $teId !== null) {
                return (int) $teId;
            }
        } catch (\Throwable) {
            // Tabelle ticket_emails existiert evtl. in manchen alten Migrations-Ständen noch nicht
        }

        // 2. Suche in tickets.external_message_id
        $stmtTicket = $this->pdo->prepare("
            SELECT `id`
            FROM `tickets`
            WHERE `external_message_id` = :msg_id
            LIMIT 1
        ");
        $stmtTicket->execute([':msg_id' => $cleanRef]);
        $tId = $stmtTicket->fetchColumn();
        if ($tId !== false) {
            return (int) $tId;
        }

        // 2. Suche in mail_queue.message_id_header (Antwort auf ausgehende System-Mail; interne SLA-Eskalationen ausschließen, SA-H11)
        $stmtQueue = $this->pdo->prepare("
            SELECT `ticket_id`
            FROM `mail_queue`
            WHERE `message_id_header` = :msg_id
              AND `ticket_id` IS NOT NULL
              AND (`event_name` IS NULL OR `event_name` NOT LIKE 'sla.%')
            LIMIT 1
        ");
        $stmtQueue->execute([':msg_id' => $cleanRef]);
        $qTicketId = $stmtQueue->fetchColumn();
        if ($qTicketId !== false) {
            return (int) $qTicketId;
        }

        // 3. Suche in mail_ingest_logs.message_id
        $stmtIngest = $this->pdo->prepare("
            SELECT `ticket_id`
            FROM `mail_ingest_logs`
            WHERE `message_id` = :msg_id
              AND `ticket_id` IS NOT NULL
            LIMIT 1
        ");
        $stmtIngest->execute([':msg_id' => $cleanRef]);
        $iTicketId = $stmtIngest->fetchColumn();
        if ($iTicketId !== false) {
            return (int) $iTicketId;
        }

        return null;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateProfile(array $row): SlaProfile
    {
        $rawDays = isset($row['business_days']) && is_string($row['business_days'])
            ? json_decode($row['business_days'], true)
            : [1, 2, 3, 4, 5];

        $days = [];
        if (is_array($rawDays)) {
            foreach ($rawDays as $d) {
                $days[] = (int) $d;
            }
        }

        return new SlaProfile(
            id:                      (int) $row['id'],
            slug:                    (string) $row['slug'],
            name:                    (string) $row['name'],
            priority:                Priority::from((string) $row['priority']),
            responseTimeMinutes:     (int) $row['response_time_minutes'],
            resolutionTimeMinutes:   (int) $row['resolution_time_minutes'],
            warningThresholdPercent: (int) $row['warning_threshold_percent'],
            timezone:                (string) $row['timezone'],
            calendarCode:            (string) $row['calendar_code'],
            is24x7:                  (bool) $row['is_24x7'],
            businessDays:            $days !== [] ? $days : [1, 2, 3, 4, 5],
            workStartTime:           (string) $row['work_start_time'],
            workEndTime:             (string) $row['work_end_time'],
            isActive:                (bool) $row['is_active'],
            createdAt:               new DateTimeImmutable((string) $row['created_at'], $this->utc),
            updatedAt:               new DateTimeImmutable((string) $row['updated_at'], $this->utc),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateHoliday(array $row): Holiday
    {
        return new Holiday(
            id:           (int) $row['id'],
            calendarCode: (string) $row['calendar_code'],
            holidayDate:  (string) $row['holiday_date'],
            name:         (string) $row['name'],
            isHalfDay:    (bool) $row['is_half_day'],
            createdAt:    new DateTimeImmutable((string) $row['created_at'], $this->utc),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydratePause(array $row): SlaPause
    {
        return new SlaPause(
            id:                (int) $row['id'],
            ticketId:          (int) $row['ticket_id'],
            pauseStatus:       TicketStatus::tryFrom((string) ($row['pause_status'] ?? '')) ?? TicketStatus::PENDING_CUSTOMER,
            reason:            isset($row['reason']) ? (string) $row['reason'] : null,
            startedAt:         new DateTimeImmutable((string) $row['started_at'], $this->utc),
            endedAt:           !empty($row['ended_at'])
                ? new DateTimeImmutable((string) $row['ended_at'], $this->utc)
                : null,
            netPausedSeconds:  (int) $row['net_paused_seconds'],
            createdByUserId:   isset($row['created_by_user_id']) ? (int) $row['created_by_user_id'] : null,
            createdByUserName: isset($row['created_by_user_name']) ? (string) $row['created_by_user_name'] : null,
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateRoutingRule(array $row): RoutingRule
    {
        $rawTemplates = isset($row['subtask_templates']) && is_string($row['subtask_templates'])
            ? json_decode($row['subtask_templates'], true)
            : [];

        $templates = [];
        if (is_array($rawTemplates)) {
            foreach ($rawTemplates as $tpl) {
                if (is_array($tpl) && isset($tpl['title'], $tpl['assigned_group'])) {
                    $templates[] = [
                        'title'          => (string) $tpl['title'],
                        'assigned_group' => (string) $tpl['assigned_group'],
                    ];
                }
            }
        }

        return new RoutingRule(
            id:               (int) $row['id'],
            name:             (string) $row['name'],
            matchCategory:    isset($row['match_category']) ? (string) $row['match_category'] : null,
            matchCatalogSlug: isset($row['match_catalog_slug']) ? (string) $row['match_catalog_slug'] : null,
            targetAgentId:    isset($row['target_agent_id']) ? (int) $row['target_agent_id'] : null,
            targetAgentName:  isset($row['target_agent_name']) ? (string) $row['target_agent_name'] : null,
            subtaskTemplates: $templates,
            priorityOrder:           (int) $row['priority_order'],
            isActive:                (bool) $row['is_active'],
            createdAt:               new DateTimeImmutable((string) $row['created_at'], $this->utc),
            targetServiceCenterId:   isset($row['target_service_center_id']) ? (int) $row['target_service_center_id'] : null,
            targetServiceCenterName: isset($row['target_service_center_name']) ? (string) $row['target_service_center_name'] : null,
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateSubtask(array $row): TicketSubtask
    {
        return new TicketSubtask(
            id:                  (int) $row['id'],
            ticketId:            (int) $row['ticket_id'],
            title:               (string) $row['title'],
            assignedGroup:       (string) $row['assigned_group'],
            isCompleted:         (bool) $row['is_completed'],
            completedByUserId:   isset($row['completed_by_user_id']) ? (int) $row['completed_by_user_id'] : null,
            completedByUserName: isset($row['completed_by_user_name']) ? (string) $row['completed_by_user_name'] : null,
            completedAt:         !empty($row['completed_at'])
                ? new DateTimeImmutable((string) $row['completed_at'], $this->utc)
                : null,
            createdAt:           new DateTimeImmutable((string) $row['created_at'], $this->utc),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateMailQueueItem(array $row): MailQueueItem
    {
        return new MailQueueItem(
            id:              (int) $row['id'],
            ticketId:        isset($row['ticket_id']) ? (int) $row['ticket_id'] : null,
            recipientEmail:  (string) $row['recipient_email'],
            recipientName:   isset($row['recipient_name']) ? (string) $row['recipient_name'] : null,
            subject:         (string) $row['subject'],
            bodyText:        (string) $row['body_text'],
            eventName:       (string) $row['event_name'],
            messageIdHeader: (string) $row['message_id_header'],
            inReplyToHeader: isset($row['in_reply_to_header']) ? (string) $row['in_reply_to_header'] : null,
            status:          MailQueueStatus::from((string) $row['status']),
            attempts:        (int) $row['attempts'],
            maxAttempts:     (int) $row['max_attempts'],
            lastError:       isset($row['last_error']) ? (string) $row['last_error'] : null,
            scheduledAt:     new DateTimeImmutable((string) $row['scheduled_at'], $this->utc),
            sentAt:          !empty($row['sent_at'])
                ? new DateTimeImmutable((string) $row['sent_at'], $this->utc)
                : null,
            createdAt:       new DateTimeImmutable((string) $row['created_at'], $this->utc),
            mailAccountId:   isset($row['mail_account_id']) ? (int) $row['mail_account_id'] : null,
            serviceCenterId: isset($row['service_center_id']) ? (int) $row['service_center_id'] : null,
            cancelledAt:     !empty($row['cancelled_at']) ? new DateTimeImmutable((string) $row['cancelled_at'], $this->utc) : null,
            cancelledByUserId: isset($row['cancelled_by_user_id']) ? (int) $row['cancelled_by_user_id'] : null,
            lastRetriedAt:   !empty($row['last_retried_at']) ? new DateTimeImmutable((string) $row['last_retried_at'], $this->utc) : null,
            serviceCenterName: isset($row['service_center_name']) ? (string) $row['service_center_name'] : null,
            cancelledByUserName: isset($row['cancelled_by_user_name']) ? (string) $row['cancelled_by_user_name'] : null,
            ticketNumber:    isset($row['ticket_number']) ? (string) $row['ticket_number'] : null,
            mailAccountName: isset($row['mail_account_name']) ? (string) $row['mail_account_name'] : null,
        );
    }
}
