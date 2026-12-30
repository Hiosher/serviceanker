<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Enums\ChangeCategory;
use App\Enums\ChangeOutcome;
use App\Enums\ChangePhase;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\Urgency;
use App\Models\ChangeAttachment;
use App\Models\ChangeComment;
use App\Models\ChangeDeploymentType;
use App\Models\ChangeRequest;
use App\Models\ChangeSubtask;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Kapselt alle Datenbankabfragen für das eigenständige Change Management (F-018 / F-071):
 * Ausbringungstypen, Changes, Asset- & Ticket-Verknüpfungen, Kommentare, Anhänge,
 * Teilaufgaben, Change-Kalender, Konfliktprüfung und KPIs.
 * Architekturregel 3: Enthält keine Geschäftslogik und keine Transaktionssteuerung.
 */
class ChangeManagementRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    // =========================================================================
    // 1. Ausbringungstypen (change_deployment_types)
    // =========================================================================

    /**
     * @return list<ChangeDeploymentType>
     */
    public function findAllDeploymentTypes(bool $onlyActive = true): array
    {
        $sql = "SELECT * FROM `change_deployment_types`";
        if ($onlyActive) {
            $sql .= " WHERE `is_active` = 1";
        }
        $sql .= " ORDER BY `sort_order` ASC, `name` ASC";

        $stmt = $this->pdo->query($sql);
        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrateDeploymentType($row);
        }

        return $items;
    }

    public function findDeploymentTypeById(int $id): ?ChangeDeploymentType
    {
        $stmt = $this->pdo->prepare("SELECT * FROM `change_deployment_types` WHERE `id` = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrateDeploymentType($row) : null;
    }

    public function findDeploymentTypeBySlug(string $slug): ?ChangeDeploymentType
    {
        $stmt = $this->pdo->prepare("SELECT * FROM `change_deployment_types` WHERE `slug` = :slug LIMIT 1");
        $stmt->execute([':slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrateDeploymentType($row) : null;
    }

    public function insertDeploymentType(ChangeDeploymentType $type): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO `change_deployment_types` (
                `slug`, `name`, `description`, `icon`, `default_risk_level`,
                `requires_cab_by_default`, `sort_order`, `is_active`, `created_at`, `updated_at`
            ) VALUES (
                :slug, :name, :description, :icon, :default_risk_level,
                :requires_cab_by_default, :sort_order, :is_active, :created_at, :updated_at
            )
        ");

        $stmt->execute([
            ':slug'                    => $type->slug,
            ':name'                    => $type->name,
            ':description'             => $type->description,
            ':icon'                    => $type->icon,
            ':default_risk_level'      => $type->defaultRiskLevel->value,
            ':requires_cab_by_default' => $type->requiresCabByDefault ? 1 : 0,
            ':sort_order'              => $type->sortOrder,
            ':is_active'               => $type->isActive ? 1 : 0,
            ':created_at'              => $type->createdAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':updated_at'              => $type->updatedAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function updateDeploymentType(ChangeDeploymentType $type): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `change_deployment_types`
            SET `slug` = :slug,
                `name` = :name,
                `description` = :description,
                `icon` = :icon,
                `default_risk_level` = :default_risk_level,
                `requires_cab_by_default` = :requires_cab_by_default,
                `sort_order` = :sort_order,
                `is_active` = :is_active,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':id'                      => $type->id,
            ':slug'                    => $type->slug,
            ':name'                    => $type->name,
            ':description'             => $type->description,
            ':icon'                    => $type->icon,
            ':default_risk_level'      => $type->defaultRiskLevel->value,
            ':requires_cab_by_default' => $type->requiresCabByDefault ? 1 : 0,
            ':sort_order'              => $type->sortOrder,
            ':is_active'               => $type->isActive ? 1 : 0,
            ':updated_at'              => $type->updatedAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    public function setDeploymentTypeActive(int $id, bool $isActive, DateTimeImmutable $now): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `change_deployment_types`
            SET `is_active` = :is_active, `updated_at` = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'         => $id,
            ':is_active'  => $isActive ? 1 : 0,
            ':updated_at' => $now->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    // =========================================================================
    // 2. Eigenständige Changes (changes)
    // =========================================================================

    public function nextChangeNumber(DateTimeImmutable $now): string
    {
        $datePrefix = 'CHG#' . $now->setTimezone($this->utc)->format('Y-m-d') . '-';
        $escapedPrefix = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $datePrefix);
        $stmt = $this->pdo->prepare("
            SELECT `change_number`
            FROM `changes`
            WHERE `change_number` LIKE :prefix ESCAPE '!'
            ORDER BY `id` DESC
            LIMIT 1
        ");
        $stmt->execute([':prefix' => $escapedPrefix . '%']);
        $last = $stmt->fetchColumn();

        $seq = 1;
        if (is_string($last) && str_starts_with($last, $datePrefix)) {
            $tail = substr($last, strlen($datePrefix));
            if (ctype_digit($tail)) {
                $seq = (int) $tail + 1;
            }
        }

        return $datePrefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Fügt einen Change kollisionssicher mit automatischem Savepoint-Retry bei UNIQUE-Konflikt ein (F-123).
     *
     * @param callable(string): ChangeRequest $builder
     * @return array{id: int, change_number: string}
     */
    public function insertChangeWithUniqueNumber(callable $builder, DateTimeImmutable $now, int $maxRetries = 12): array
    {
        $retries = max(1, $maxRetries);
        $lastException = null;

        for ($attempt = 0; $attempt < $retries; $attempt++) {
            $base = $this->nextChangeNumber($now);
            $candidate = $attempt === 0 ? $base : Database::incrementSequentialNumber($base, $attempt);
            $entity = $builder($candidate);
            try {
                $id = isset($this->pdo)
                    ? Database::runWithSavepoint($this->pdo, fn (): int => $this->insertChange($entity))
                    : $this->insertChange($entity);
                return ['id' => $id, 'change_number' => $candidate];
            } catch (\Throwable $e) {
                if (Database::isUniqueConstraintViolation($e) && ($attempt + 1) < $retries) {
                    $lastException = $e;
                    continue;
                }
                throw $e;
            }
        }

        throw $lastException ?? new \RuntimeException('Change-Nummer konnte nach mehreren Versuchen nicht eindeutig vergeben werden.');
    }

    public function insertChange(ChangeRequest $change): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO `changes` (
                `change_number`, `template_id`, `service_center_id`, `requester_id`, `assigned_user_id`,
                `title`, `description`, `change_category`, `target_type`, `deployment_type_id`,
                `risk_level`, `impact`, `urgency`, `priority`, `change_phase`,
                `is_emergency_fast_track`, `emergency_justification`,
                `planned_start_at`, `planned_end_at`, `actual_start_at`, `actual_end_at`,
                `requires_downtime`, `estimated_downtime_minutes`,
                `implementation_plan`, `rollback_plan`, `test_plan`, `communication_plan`,
                `custom_fields`, `publish_maintenance_window`, `monitored_service_id`, `broadcast_id`,
                `related_problem_id`, `related_known_error_id`,
                `pir_summary`, `outcome`, `pir_completed_by_user_id`, `pir_completed_at`,
                `created_at`, `updated_at`
            ) VALUES (
                :change_number, :template_id, :service_center_id, :requester_id, :assigned_user_id,
                :title, :description, :change_category, :target_type, :deployment_type_id,
                :risk_level, :impact, :urgency, :priority, :change_phase,
                :is_emergency_fast_track, :emergency_justification,
                :planned_start_at, :planned_end_at, :actual_start_at, :actual_end_at,
                :requires_downtime, :estimated_downtime_minutes,
                :implementation_plan, :rollback_plan, :test_plan, :communication_plan,
                :custom_fields, :publish_maintenance_window, :monitored_service_id, :broadcast_id,
                :related_problem_id, :related_known_error_id,
                :pir_summary, :outcome, :pir_completed_by_user_id, :pir_completed_at,
                :created_at, :updated_at
            )
        ");

        $stmt->execute([
            ':change_number'              => $change->changeNumber,
            ':template_id'                => $change->templateId,
            ':service_center_id'          => $change->serviceCenterId,
            ':requester_id'               => $change->requesterId,
            ':assigned_user_id'           => $change->assignedUserId,
            ':title'                      => $change->title,
            ':description'                => $change->description,
            ':change_category'            => $change->changeCategory->value,
            ':target_type'                => $change->targetType->value,
            ':deployment_type_id'         => $change->deploymentTypeId,
            ':risk_level'                 => $change->riskLevel->value,
            ':impact'                     => $change->impact->value,
            ':urgency'                    => $change->urgency->value,
            ':priority'                   => $change->priority->value,
            ':change_phase'               => $change->changePhase->value,
            ':is_emergency_fast_track'    => $change->isEmergencyFastTrack ? 1 : 0,
            ':emergency_justification'    => $change->emergencyJustification,
            ':planned_start_at'           => $change->plannedStartAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':planned_end_at'             => $change->plannedEndAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':actual_start_at'            => $change->actualStartAt?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':actual_end_at'              => $change->actualEndAt?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':requires_downtime'          => $change->requiresDowntime ? 1 : 0,
            ':estimated_downtime_minutes' => $change->estimatedDowntimeMinutes,
            ':implementation_plan'        => $change->implementationPlan,
            ':rollback_plan'              => $change->rollbackPlan,
            ':test_plan'                  => $change->testPlan,
            ':communication_plan'         => $change->communicationPlan,
            ':custom_fields'              => $change->customFields !== null ? json_encode($change->customFields, JSON_UNESCAPED_UNICODE) : null,
            ':publish_maintenance_window' => $change->publishMaintenanceWindow ? 1 : 0,
            ':monitored_service_id'       => $change->monitoredServiceId,
            ':broadcast_id'               => $change->broadcastId,
            ':related_problem_id'         => $change->relatedProblemId,
            ':related_known_error_id'     => $change->relatedKnownErrorId,
            ':pir_summary'                => $change->pirSummary,
            ':outcome'                    => $change->outcome?->value,
            ':pir_completed_by_user_id'   => $change->pirCompletedByUserId,
            ':pir_completed_at'           => $change->pirCompletedAt?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':created_at'                 => $change->createdAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':updated_at'                 => $change->updatedAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function findById(int $changeId): ?ChangeRequest
    {
        $stmt = $this->pdo->prepare($this->baseSelectSql() . " WHERE c.`id` = :id LIMIT 1");
        $stmt->execute([':id' => $changeId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrateChange($row) : null;
    }

    public function findByNumber(string $changeNumber): ?ChangeRequest
    {
        $stmt = $this->pdo->prepare($this->baseSelectSql() . " WHERE c.`change_number` = :num LIMIT 1");
        $stmt->execute([':num' => $changeNumber]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrateChange($row) : null;
    }

    public function updateChange(ChangeRequest $change): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `changes`
            SET `service_center_id` = :service_center_id,
                `assigned_user_id` = :assigned_user_id,
                `title` = :title,
                `description` = :description,
                `change_category` = :change_category,
                `target_type` = :target_type,
                `deployment_type_id` = :deployment_type_id,
                `risk_level` = :risk_level,
                `impact` = :impact,
                `urgency` = :urgency,
                `priority` = :priority,
                `planned_start_at` = :planned_start_at,
                `planned_end_at` = :planned_end_at,
                `requires_downtime` = :requires_downtime,
                `estimated_downtime_minutes` = :estimated_downtime_minutes,
                `implementation_plan` = :implementation_plan,
                `rollback_plan` = :rollback_plan,
                `test_plan` = :test_plan,
                `communication_plan` = :communication_plan,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'                         => $change->id,
            ':service_center_id'          => $change->serviceCenterId,
            ':assigned_user_id'           => $change->assignedUserId,
            ':title'                      => $change->title,
            ':description'                => $change->description,
            ':change_category'            => $change->changeCategory->value,
            ':target_type'                => $change->targetType->value,
            ':deployment_type_id'         => $change->deploymentTypeId,
            ':risk_level'                 => $change->riskLevel->value,
            ':impact'                     => $change->impact->value,
            ':urgency'                    => $change->urgency->value,
            ':priority'                   => $change->priority->value,
            ':planned_start_at'           => $change->plannedStartAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':planned_end_at'             => $change->plannedEndAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':requires_downtime'          => $change->requiresDowntime ? 1 : 0,
            ':estimated_downtime_minutes' => $change->estimatedDowntimeMinutes,
            ':implementation_plan'        => $change->implementationPlan,
            ':rollback_plan'              => $change->rollbackPlan,
            ':test_plan'                  => $change->testPlan,
            ':communication_plan'         => $change->communicationPlan,
            ':updated_at'                 => $change->updatedAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    public function updateAssignee(int $changeId, ?int $assignedUserId, DateTimeImmutable $now): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `changes`
            SET `assigned_user_id` = :assignee_id, `updated_at` = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'          => $changeId,
            ':assignee_id' => $assignedUserId,
            ':updated_at'  => $now->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    public function updatePhaseAndExecution(
        int $changeId,
        ChangePhase $phase,
        ?DateTimeImmutable $actualStartAt,
        ?DateTimeImmutable $actualEndAt,
        ?ChangeOutcome $outcome,
        ?string $pirSummary,
        ?int $pirCompletedByUserId,
        ?DateTimeImmutable $pirCompletedAt,
        DateTimeImmutable $now
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE `changes`
            SET `change_phase` = :phase,
                `actual_start_at` = :actual_start_at,
                `actual_end_at` = :actual_end_at,
                `outcome` = :outcome,
                `pir_summary` = :pir_summary,
                `pir_completed_by_user_id` = :pir_user_id,
                `pir_completed_at` = :pir_completed_at,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'               => $changeId,
            ':phase'            => $phase->value,
            ':actual_start_at'  => $actualStartAt?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':actual_end_at'    => $actualEndAt?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':outcome'          => $outcome?->value,
            ':pir_summary'      => $pirSummary,
            ':pir_user_id'      => $pirCompletedByUserId,
            ':pir_completed_at' => $pirCompletedAt?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':updated_at'       => $now->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    public function setBroadcastId(int $changeId, ?int $broadcastId, DateTimeImmutable $now): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `changes`
            SET `broadcast_id` = :broadcast_id, `updated_at` = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'           => $changeId,
            ':broadcast_id' => $broadcastId,
            ':updated_at'   => $now->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<ChangeRequest>
     */
    public function listChanges(
        ?ChangeCategory $category = null,
        ?ChangePhase $phase = null,
        ?ChangeRiskLevel $riskLevel = null,
        ?ChangeTargetType $targetType = null,
        ?string $searchQuery = null,
        ?int $requesterId = null,
        int $limit = 150,
        ?array $allowedServiceCenterIds = null,
        ?int $viewerUserId = null,
        int $offset = 0,
    ): array {
        $sql = $this->baseSelectSql() . " WHERE 1=1";
        $params = [];
        $this->appendListFilters(
            $sql,
            $params,
            $category,
            $phase,
            $riskLevel,
            $targetType,
            $searchQuery,
            $requesterId,
            $allowedServiceCenterIds,
            $viewerUserId,
        );

        $safeLimit = max(1, min(500, $limit));
        $safeOffset = max(0, $offset);
        $sql .= " ORDER BY c.`planned_start_at` DESC, c.`id` DESC LIMIT {$safeLimit} OFFSET {$safeOffset}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = $this->hydrateChange($row);
        }

        return $results;
    }

    /**
     * Zählt Änderungsanträge mit identischen Filter- und Vertraulichkeitsbedingungen (F-101).
     *
     * @param list<int>|null $allowedServiceCenterIds
     */
    public function countChanges(
        ?ChangeCategory $category = null,
        ?ChangePhase $phase = null,
        ?ChangeRiskLevel $riskLevel = null,
        ?ChangeTargetType $targetType = null,
        ?string $searchQuery = null,
        ?int $requesterId = null,
        ?array $allowedServiceCenterIds = null,
        ?int $viewerUserId = null,
    ): int {
        $sql = "SELECT COUNT(*) FROM `changes` c WHERE 1=1";
        $params = [];
        $this->appendListFilters(
            $sql,
            $params,
            $category,
            $phase,
            $riskLevel,
            $targetType,
            $searchQuery,
            $requesterId,
            $allowedServiceCenterIds,
            $viewerUserId,
        );

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array<string, mixed> $params
     * @param list<int>|null $allowedServiceCenterIds
     */
    private function appendListFilters(
        string &$sql,
        array &$params,
        ?ChangeCategory $category,
        ?ChangePhase $phase,
        ?ChangeRiskLevel $riskLevel,
        ?ChangeTargetType $targetType,
        ?string $searchQuery,
        ?int $requesterId,
        ?array $allowedServiceCenterIds,
        ?int $viewerUserId,
    ): void {
        if ($category !== null) {
            $sql .= " AND c.`change_category` = :category";
            $params[':category'] = $category->value;
        }
        if ($phase !== null) {
            $sql .= " AND c.`change_phase` = :phase";
            $params[':phase'] = $phase->value;
        }
        if ($riskLevel !== null) {
            $sql .= " AND c.`risk_level` = :risk_level";
            $params[':risk_level'] = $riskLevel->value;
        }
        if ($targetType !== null) {
            $sql .= " AND c.`target_type` = :target_type";
            $params[':target_type'] = $targetType->value;
        }
        if ($requesterId !== null) {
            $sql .= " AND c.`requester_id` = :requester_id";
            $params[':requester_id'] = $requesterId;
        }
        if ($searchQuery !== null && trim($searchQuery) !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($searchQuery));
            $like = '%' . $escaped . '%';
            $sql .= " AND (c.`change_number` LIKE :sq1 ESCAPE '!' OR c.`title` LIKE :sq2 ESCAPE '!' OR c.`description` LIKE :sq3 ESCAPE '!')";
            $params[':sq1'] = $like;
            $params[':sq2'] = $like;
            $params[':sq3'] = $like;
        }
        $this->appendConfidentialCenterScope($sql, $params, $allowedServiceCenterIds, 'c', 'lst_sc', $viewerUserId);
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<ChangeRequest>
     */
    public function findCalendarEntries(
        DateTimeImmutable $fromUtc,
        DateTimeImmutable $toUtc,
        ?ChangeCategory $category = null,
        ?ChangePhase $phase = null,
        ?int $requesterId = null,
        ?array $allowedServiceCenterIds = null,
        ?int $viewerUserId = null,
    ): array {
        $sql = $this->baseSelectSql() . "
            WHERE c.`planned_start_at` <= :to_utc
              AND c.`planned_end_at` >= :from_utc
              AND c.`change_phase` != 'draft'
        ";
        $params = [
            ':from_utc' => $fromUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':to_utc'   => $toUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ];

        if ($category !== null) {
            $sql .= " AND c.`change_category` = :category";
            $params[':category'] = $category->value;
        }
        if ($phase !== null) {
            $sql .= " AND c.`change_phase` = :phase";
            $params[':phase'] = $phase->value;
        }
        if ($requesterId !== null) {
            $sql .= " AND c.`requester_id` = :requester_id";
            $params[':requester_id'] = $requesterId;
        }
        $this->appendConfidentialCenterScope($sql, $params, $allowedServiceCenterIds, 'c', 'cal_sc', $viewerUserId);

        $sql .= " ORDER BY c.`planned_start_at` ASC, c.`id` ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $entries = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $entries[] = $this->hydrateChange($row);
        }

        return $entries;
    }

    /**
     * Prüft zeitliche Überschneidungen mit anderen aktiven Changes anhand gemeinsamer CIs oder Ausbringungstypen.
     *
     * @param list<int> $affectedCiIds
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<array{change_id: int, change_number: string, title: string, change_phase: string, planned_start_at: string, planned_end_at: string, reason: string}>
     */
    public function findConflicts(
        DateTimeImmutable $plannedStartUtc,
        DateTimeImmutable $plannedEndUtc,
        array $affectedCiIds = [],
        ?int $deploymentTypeId = null,
        ?int $excludeChangeId = null,
        ?array $allowedServiceCenterIds = null,
        ?int $viewerUserId = null,
    ): array {
        $startStr = $plannedStartUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $endStr   = $plannedEndUtc->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $conflicts = [];

        if ($affectedCiIds !== []) {
            $placeholders = [];
            $params = [
                ':start_at' => $startStr,
                ':end_at'   => $endStr,
            ];
            foreach (array_values($affectedCiIds) as $idx => $ciId) {
                $key = ':ci_' . $idx;
                $placeholders[] = $key;
                $params[$key] = $ciId;
            }
            $inClause = implode(', ', $placeholders);
            $excludeSql = '';
            if ($excludeChangeId !== null && $excludeChangeId > 0) {
                $excludeSql = " AND c.`id` != :exclude_id";
                $params[':exclude_id'] = $excludeChangeId;
            }
            $scopeSql = '';
            $this->appendConfidentialCenterScope($scopeSql, $params, $allowedServiceCenterIds, 'c', 'conf_ci_sc', $viewerUserId);

            $stmt = $this->pdo->prepare("
                SELECT DISTINCT c.`id`, c.`change_number`, c.`title`, c.`change_phase`,
                       c.`planned_start_at`, c.`planned_end_at`, ci.`name` AS ci_name
                FROM `changes` c
                INNER JOIN `change_asset_links` cal ON cal.`change_id` = c.`id`
                INNER JOIN `configuration_items` ci ON ci.`id` = cal.`ci_id`
                WHERE cal.`ci_id` IN ({$inClause})
                  AND c.`change_phase` IN ('submitted', 'cab_review', 'scheduled', 'implementing')
                  AND c.`planned_start_at` < :end_at
                  AND c.`planned_end_at` > :start_at
                  {$excludeSql}
                  {$scopeSql}
                ORDER BY c.`planned_start_at` ASC
            ");
            $stmt->execute($params);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $cid = (int) $row['id'];
                if (!isset($conflicts[$cid])) {
                    $conflicts[$cid] = [
                        'change_id'        => $cid,
                        'change_number'    => (string) $row['change_number'],
                        'title'            => (string) $row['title'],
                        'change_phase'     => (string) $row['change_phase'],
                        'planned_start_at' => (string) $row['planned_start_at'],
                        'planned_end_at'   => (string) $row['planned_end_at'],
                        'reason'           => 'Überschneidung auf CMDB-Asset: ' . (string) $row['ci_name'],
                    ];
                }
            }
        }

        if ($deploymentTypeId !== null && $deploymentTypeId > 0) {
            $params = [
                ':dep_id'   => $deploymentTypeId,
                ':start_at' => $startStr,
                ':end_at'   => $endStr,
            ];
            $excludeSql = '';
            if ($excludeChangeId !== null && $excludeChangeId > 0) {
                $excludeSql = " AND c.`id` != :exclude_id";
                $params[':exclude_id'] = $excludeChangeId;
            }
            $scopeSql = '';
            $this->appendConfidentialCenterScope($scopeSql, $params, $allowedServiceCenterIds, 'c', 'conf_dt_sc', $viewerUserId);

            $stmt = $this->pdo->prepare("
                SELECT c.`id`, c.`change_number`, c.`title`, c.`change_phase`,
                       c.`planned_start_at`, c.`planned_end_at`, dt.`name` AS dep_name
                FROM `changes` c
                INNER JOIN `change_deployment_types` dt ON dt.`id` = c.`deployment_type_id`
                WHERE c.`deployment_type_id` = :dep_id
                  AND c.`change_phase` IN ('submitted', 'cab_review', 'scheduled', 'implementing')
                  AND c.`planned_start_at` < :end_at
                  AND c.`planned_end_at` > :start_at
                  {$excludeSql}
                  {$scopeSql}
                ORDER BY c.`planned_start_at` ASC
            ");
            $stmt->execute($params);
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $cid = (int) $row['id'];
                if (!isset($conflicts[$cid])) {
                    $conflicts[$cid] = [
                        'change_id'        => $cid,
                        'change_number'    => (string) $row['change_number'],
                        'title'            => (string) $row['title'],
                        'change_phase'     => (string) $row['change_phase'],
                        'planned_start_at' => (string) $row['planned_start_at'],
                        'planned_end_at'   => (string) $row['planned_end_at'],
                        'reason'           => 'Gleicher Ausbringungstyp: ' . (string) $row['dep_name'],
                    ];
                }
            }
        }

        return array_values($conflicts);
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return array{total: int, open: int, cab_review: int, scheduled: int, implementing: int, emergency: int, completed_30d: int}
     */
    public function getKpis(
        DateTimeImmutable $nowUtc,
        ?int $requesterId = null,
        ?array $allowedServiceCenterIds = null,
        ?int $viewerUserId = null,
    ): array {
        $since30d = $nowUtc->modify('-30 days')->setTimezone($this->utc)->format('Y-m-d H:i:s');
        $whereSql = ' WHERE 1=1';
        $params = [':since' => $since30d];
        if ($requesterId !== null) {
            $whereSql .= ' AND c.`requester_id` = :requester_id';
            $params[':requester_id'] = $requesterId;
        }
        $this->appendConfidentialCenterScope($whereSql, $params, $allowedServiceCenterIds, 'c', 'kpi_sc', $viewerUserId);

        $stmt = $this->pdo->prepare("
            SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN c.`change_phase` IN ('draft', 'submitted', 'cab_review', 'scheduled', 'implementing', 'pir_review') THEN 1 ELSE 0 END) AS open_cnt,
                SUM(CASE WHEN c.`change_phase` = 'cab_review' THEN 1 ELSE 0 END) AS cab_cnt,
                SUM(CASE WHEN c.`change_phase` = 'scheduled' THEN 1 ELSE 0 END) AS sched_cnt,
                SUM(CASE WHEN c.`change_phase` = 'implementing' THEN 1 ELSE 0 END) AS impl_cnt,
                SUM(CASE WHEN c.`is_emergency_fast_track` = 1 AND c.`change_phase` NOT IN ('completed', 'rejected', 'cancelled') THEN 1 ELSE 0 END) AS emerg_cnt,
                SUM(CASE WHEN c.`change_phase` = 'completed' AND c.`updated_at` >= :since THEN 1 ELSE 0 END) AS done_30d
            FROM `changes` c
            {$whereSql}
        ");
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total'         => (int) ($row['total'] ?? 0),
            'open'          => (int) ($row['open_cnt'] ?? 0),
            'cab_review'    => (int) ($row['cab_cnt'] ?? 0),
            'scheduled'     => (int) ($row['sched_cnt'] ?? 0),
            'implementing'  => (int) ($row['impl_cnt'] ?? 0),
            'emergency'     => (int) ($row['emerg_cnt'] ?? 0),
            'completed_30d' => (int) ($row['done_30d'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @param list<int>|null $allowedServiceCenterIds
     */
    private function appendConfidentialCenterScope(
        string &$sql,
        array &$params,
        ?array $allowedServiceCenterIds,
        string $alias,
        string $prefix,
        ?int $viewerUserId = null,
    ): void {
        if ($allowedServiceCenterIds === null) {
            return;
        }

        $clauses = ["{$alias}.`service_center_id` IS NULL"];
        if ($allowedServiceCenterIds !== []) {
            $placeholders = [];
            foreach (array_values($allowedServiceCenterIds) as $idx => $scId) {
                $key = ':' . $prefix . '_' . $idx;
                $placeholders[] = $key;
                $params[$key] = (int) $scId;
            }
            $clauses[] = "{$alias}.`service_center_id` IN (" . implode(', ', $placeholders) . ")";
        }
        if ($viewerUserId !== null && $viewerUserId > 0) {
            $reqKey = ':' . $prefix . '_viewer_req';
            $clauses[] = "{$alias}.`requester_id` = {$reqKey}";
            $params[$reqKey] = $viewerUserId;
        }
        $sql .= ' AND (' . implode(' OR ', $clauses) . ')';
    }

    // =========================================================================
    // 3. Asset- & Ticket-Verknüpfungen
    // =========================================================================

    /**
     * @param list<int> $ciIds
     */
    public function syncAssetLinks(int $changeId, array $ciIds): void
    {
        $del = $this->pdo->prepare("DELETE FROM `change_asset_links` WHERE `change_id` = :cid");
        $del->execute([':cid' => $changeId]);

        if ($ciIds === []) {
            return;
        }

        $ins = $this->pdo->prepare("
            INSERT INTO `change_asset_links` (`change_id`, `ci_id`)
            VALUES (:cid, :ci_id)
        ");
        foreach (array_unique($ciIds) as $ciId) {
            if ($ciId > 0) {
                $ins->execute([':cid' => $changeId, ':ci_id' => $ciId]);
            }
        }
    }

    /**
     * @return list<array{id: int, asset_tag: string, name: string, ci_type: string, status: string, owner_user_id: ?int}>
     */
    public function findLinkedAssets(int $changeId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT ci.`id`, ci.`ci_number`, ci.`asset_tag`, ci.`name`, ci.`type` AS ci_type, ci.`status`, ci.`owner_id` AS owner_user_id
            FROM `change_asset_links` cal
            INNER JOIN `configuration_items` ci ON ci.`id` = cal.`ci_id`
            WHERE cal.`change_id` = :cid
            ORDER BY ci.`name` ASC
        ");
        $stmt->execute([':cid' => $changeId]);

        $assets = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $assetTag = trim((string) ($row['asset_tag'] ?? ''));
            if ($assetTag === '') {
                $assetTag = (string) ($row['ci_number'] ?? '');
            }

            $assets[] = [
                'id'            => (int) $row['id'],
                'asset_tag'     => $assetTag,
                'name'          => (string) $row['name'],
                'ci_type'       => (string) ($row['ci_type'] ?? ''),
                'status'        => (string) ($row['status'] ?? ''),
                'owner_user_id' => isset($row['owner_user_id']) && $row['owner_user_id'] !== null ? (int) $row['owner_user_id'] : null,
            ];
        }

        return $assets;
    }

    /**
     * @return list<int>
     */
    public function findLinkedAssetIds(int $changeId): array
    {
        $stmt = $this->pdo->prepare("SELECT `ci_id` FROM `change_asset_links` WHERE `change_id` = :cid");
        $stmt->execute([':cid' => $changeId]);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Lädt alle mit einem CMDB-Asset verknüpften Changes unter strikter Isolation vertraulicher Service-Center (F-090).
     *
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<ChangeRequest>
     */
    public function findChangesForCi(
        int $ciId,
        int $limit = 15,
        ?array $allowedServiceCenterIds = null,
        ?int $viewerUserId = null,
        bool $onlyRequester = false,
    ): array {
        if ($ciId <= 0) {
            return [];
        }

        $sql = $this->baseSelectSql() . "
            INNER JOIN `change_asset_links` cal_ci ON cal_ci.`change_id` = c.`id`
            WHERE cal_ci.`ci_id` = :ci_id
        ";
        $params = [':ci_id' => $ciId];

        if ($onlyRequester) {
            if ($viewerUserId === null || $viewerUserId <= 0) {
                return [];
            }
            $sql .= " AND c.`requester_id` = :ci_req_id";
            $params[':ci_req_id'] = $viewerUserId;
        } else {
            $this->appendConfidentialCenterScope($sql, $params, $allowedServiceCenterIds, 'c', 'ci_chg_sc', $viewerUserId);
        }

        $safeLimit = max(1, min(500, $limit));
        $sql .= " ORDER BY c.`planned_start_at` DESC, c.`id` DESC LIMIT {$safeLimit}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $results = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $results[] = $this->hydrateChange($row);
        }

        return $results;
    }

    /**
     * Zählt sichtbare verknüpfte Changes eines CIs mit identischer Vertraulichkeits-/Melder-Logik (F-126).
     *
     * @param list<int>|null $allowedServiceCenterIds
     */
    public function countChangesForCi(
        int $ciId,
        ?array $allowedServiceCenterIds = null,
        ?int $viewerUserId = null,
        bool $onlyRequester = false,
    ): int {
        if ($ciId <= 0) {
            return 0;
        }

        $sql = "
            SELECT COUNT(DISTINCT c.`id`)
            FROM `changes` c
            INNER JOIN `change_asset_links` cal_ci ON cal_ci.`change_id` = c.`id`
            WHERE cal_ci.`ci_id` = :ci_id
        ";
        $params = [':ci_id' => $ciId];

        if ($onlyRequester) {
            if ($viewerUserId === null || $viewerUserId <= 0) {
                return 0;
            }
            $sql .= " AND c.`requester_id` = :ci_req_id";
            $params[':ci_req_id'] = $viewerUserId;
        } else {
            $this->appendConfidentialCenterScope($sql, $params, $allowedServiceCenterIds, 'c', 'ci_chgc_sc', $viewerUserId);
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    public function linkTicket(int $changeId, int $ticketId, ?int $userId): void
    {
        $check = $this->pdo->prepare("
            SELECT COUNT(*) FROM `change_ticket_links`
            WHERE `change_id` = :cid AND `ticket_id` = :tid
        ");
        $check->execute([':cid' => $changeId, ':tid' => $ticketId]);
        if ((int) $check->fetchColumn() > 0) {
            return;
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO `change_ticket_links` (`change_id`, `ticket_id`, `linked_by_user_id`)
            VALUES (:cid, :tid, :uid)
        ");
        $stmt->execute([':cid' => $changeId, ':tid' => $ticketId, ':uid' => $userId]);
    }

    public function unlinkTicket(int $changeId, int $ticketId): void
    {
        $stmt = $this->pdo->prepare("
            DELETE FROM `change_ticket_links`
            WHERE `change_id` = :cid AND `ticket_id` = :tid
        ");
        $stmt->execute([':cid' => $changeId, ':tid' => $ticketId]);
    }

    /**
     * @return list<array{id: int, ticket_number: string, title: string, status: string, type: string}>
     */
    public function findLinkedTickets(int $changeId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT t.`id`, t.`ticket_number`, t.`title`, t.`status`, t.`type`
            FROM `change_ticket_links` ctl
            INNER JOIN `tickets` t ON t.`id` = ctl.`ticket_id`
            WHERE ctl.`change_id` = :cid
            ORDER BY ctl.`created_at` DESC
        ");
        $stmt->execute([':cid' => $changeId]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = [
                'id'            => (int) $row['id'],
                'ticket_number' => (string) $row['ticket_number'],
                'title'         => (string) $row['title'],
                'status'        => (string) $row['status'],
                'type'          => (string) $row['type'],
            ];
        }

        return $items;
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<array{id: int, change_number: string, title: string, change_phase: string, risk_level: string, planned_start_at: string, service_center_id: ?int}>
     */
    public function findChangesForTicket(
        int $ticketId,
        ?array $allowedServiceCenterIds = null,
        ?int $viewerUserId = null,
    ): array {
        $sql = "
            SELECT c.`id`, c.`change_number`, c.`title`, c.`change_phase`, c.`risk_level`, c.`planned_start_at`, c.`service_center_id`
            FROM `change_ticket_links` ctl
            INNER JOIN `changes` c ON c.`id` = ctl.`change_id`
            WHERE ctl.`ticket_id` = :tid
        ";
        $params = [':tid' => $ticketId];

        $this->appendConfidentialCenterScope(
            sql:                     $sql,
            params:                  $params,
            allowedServiceCenterIds: $allowedServiceCenterIds,
            alias:                   'c',
            prefix:                  'cft_sc',
            viewerUserId:            $viewerUserId,
        );

        $sql .= " ORDER BY c.`planned_start_at` DESC, c.`id` DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = [
                'id'                => (int) $row['id'],
                'change_number'     => (string) $row['change_number'],
                'title'             => (string) $row['title'],
                'change_phase'      => (string) $row['change_phase'],
                'risk_level'        => (string) ($row['risk_level'] ?? 'low'),
                'planned_start_at'  => (string) $row['planned_start_at'],
                'service_center_id' => isset($row['service_center_id']) && $row['service_center_id'] !== null
                    ? (int) $row['service_center_id']
                    : null,
            ];
        }

        return $items;
    }

    // =========================================================================
    // 4. Kommentare, Anhänge & Teilaufgaben
    // =========================================================================

    public function insertComment(int $changeId, int $authorId, string $body, bool $isInternal, DateTimeImmutable $now): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO `change_comments` (`change_id`, `author_id`, `body`, `is_internal`, `created_at`)
            VALUES (:cid, :author_id, :body, :is_internal, :created_at)
        ");
        $stmt->execute([
            ':cid'         => $changeId,
            ':author_id'   => $authorId,
            ':body'        => $body,
            ':is_internal' => $isInternal ? 1 : 0,
            ':created_at'  => $now->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return list<ChangeComment>
     */
    public function findCommentsByChangeId(int $changeId, bool $includeInternal = true): array
    {
        $sql = "
            SELECT cc.*, u.`first_name`, u.`last_name`, r.`slug` AS role_slug
            FROM `change_comments` cc
            INNER JOIN `users` u ON u.`id` = cc.`author_id`
            LEFT JOIN `roles` r ON r.`id` = u.`role_id`
            WHERE cc.`change_id` = :cid
        ";
        if (!$includeInternal) {
            $sql .= " AND cc.`is_internal` = 0";
        }
        $sql .= " ORDER BY cc.`created_at` ASC, cc.`id` ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':cid' => $changeId]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = new ChangeComment(
                id:             (int) $row['id'],
                changeId:       (int) $row['change_id'],
                authorId:       (int) $row['author_id'],
                authorName:     trim((string) ($row['first_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? '')),
                authorRoleSlug: (string) ($row['role_slug'] ?? 'agent'),
                body:           (string) $row['body'],
                isInternal:     !empty($row['is_internal']),
                createdAt:      new DateTimeImmutable((string) $row['created_at'], $this->utc),
            );
        }

        return $items;
    }

    public function insertAttachment(
        int $changeId,
        int $uploadedByUserId,
        string $originalFilename,
        string $storedFilename,
        string $mimeType,
        int $fileSizeBytes,
        string $sha256Hash,
        DateTimeImmutable $now
    ): int {
        $stmt = $this->pdo->prepare("
            INSERT INTO `change_attachments` (
                `change_id`, `uploaded_by_user_id`, `original_filename`, `stored_filename`,
                `mime_type`, `file_size_bytes`, `sha256_hash`, `created_at`
            ) VALUES (
                :cid, :uid, :orig, :stored, :mime, :size, :hash, :created_at
            )
        ");
        $stmt->execute([
            ':cid'        => $changeId,
            ':uid'        => $uploadedByUserId,
            ':orig'       => $originalFilename,
            ':stored'     => $storedFilename,
            ':mime'       => $mimeType,
            ':size'       => $fileSizeBytes,
            ':hash'       => $sha256Hash,
            ':created_at' => $now->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return list<ChangeAttachment>
     */
    public function findAttachmentsByChangeId(int $changeId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT ca.*, u.`first_name`, u.`last_name`
            FROM `change_attachments` ca
            INNER JOIN `users` u ON u.`id` = ca.`uploaded_by_user_id`
            WHERE ca.`change_id` = :cid
            ORDER BY ca.`created_at` DESC
        ");
        $stmt->execute([':cid' => $changeId]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrateAttachment($row);
        }

        return $items;
    }

    public function findAttachmentById(int $attachmentId): ?ChangeAttachment
    {
        $stmt = $this->pdo->prepare("
            SELECT ca.*, u.`first_name`, u.`last_name`
            FROM `change_attachments` ca
            INNER JOIN `users` u ON u.`id` = ca.`uploaded_by_user_id`
            WHERE ca.`id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $attachmentId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrateAttachment($row) : null;
    }

    public function insertSubtask(int $changeId, string $title, ?int $assignedUserId, int $sortOrder, DateTimeImmutable $now): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO `change_subtasks` (`change_id`, `title`, `assigned_user_id`, `is_completed`, `sort_order`, `created_at`)
            VALUES (:cid, :title, :uid, 0, :sort_order, :created_at)
        ");
        $stmt->execute([
            ':cid'        => $changeId,
            ':title'      => $title,
            ':uid'        => $assignedUserId,
            ':sort_order' => $sortOrder,
            ':created_at' => $now->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @return list<ChangeSubtask>
     */
    public function findSubtasksByChangeId(int $changeId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT cs.*,
                   ua.`first_name` AS a_first, ua.`last_name` AS a_last,
                   uc.`first_name` AS c_first, uc.`last_name` AS c_last
            FROM `change_subtasks` cs
            LEFT JOIN `users` ua ON ua.`id` = cs.`assigned_user_id`
            LEFT JOIN `users` uc ON uc.`id` = cs.`completed_by_user_id`
            WHERE cs.`change_id` = :cid
            ORDER BY cs.`sort_order` ASC, cs.`id` ASC
        ");
        $stmt->execute([':cid' => $changeId]);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrateSubtask($row);
        }

        return $items;
    }

    public function findSubtaskById(int $subtaskId): ?ChangeSubtask
    {
        $stmt = $this->pdo->prepare("
            SELECT cs.*,
                   ua.`first_name` AS a_first, ua.`last_name` AS a_last,
                   uc.`first_name` AS c_first, uc.`last_name` AS c_last
            FROM `change_subtasks` cs
            LEFT JOIN `users` ua ON ua.`id` = cs.`assigned_user_id`
            LEFT JOIN `users` uc ON uc.`id` = cs.`completed_by_user_id`
            WHERE cs.`id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $subtaskId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrateSubtask($row) : null;
    }

    public function setSubtaskCompleted(int $subtaskId, bool $completed, ?int $userId, ?DateTimeImmutable $completedAt): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `change_subtasks`
            SET `is_completed` = :done,
                `completed_by_user_id` = :uid,
                `completed_at` = :done_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'      => $subtaskId,
            ':done'    => $completed ? 1 : 0,
            ':uid'     => $completed ? $userId : null,
            ':done_at' => $completed ? $completedAt?->setTimezone($this->utc)->format('Y-m-d H:i:s') : null,
        ]);
    }

    public function deleteSubtask(int $subtaskId): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM `change_subtasks` WHERE `id` = :id");
        $stmt->execute([':id' => $subtaskId]);
    }

    // =========================================================================
    // Interne SQL- und Hydrations-Helper
    // =========================================================================

    private function baseSelectSql(): string
    {
        return "
            SELECT
                c.*,
                ct.`name` AS template_name,
                sc.`name` AS service_center_name,
                ur.`first_name` AS req_first, ur.`last_name` AS req_last, ur.`email` AS req_email,
                ua.`first_name` AS asg_first, ua.`last_name` AS asg_last,
                dt.`name` AS deployment_type_name, dt.`icon` AS deployment_type_icon,
                ms.`name` AS monitored_service_name,
                pr.`problem_number` AS related_problem_number,
                ke.`title` AS related_known_error_title,
                up.`first_name` AS pir_first, up.`last_name` AS pir_last,
                (SELECT COUNT(*) FROM `change_asset_links` cal WHERE cal.`change_id` = c.`id`) AS affected_ci_count
            FROM `changes` c
            LEFT JOIN `change_templates` ct ON ct.`id` = c.`template_id`
            LEFT JOIN `service_centers` sc ON sc.`id` = c.`service_center_id`
            LEFT JOIN `users` ur ON ur.`id` = c.`requester_id`
            LEFT JOIN `users` ua ON ua.`id` = c.`assigned_user_id`
            LEFT JOIN `change_deployment_types` dt ON dt.`id` = c.`deployment_type_id`
            LEFT JOIN `monitored_services` ms ON ms.`id` = c.`monitored_service_id`
            LEFT JOIN `problems` pr ON pr.`id` = c.`related_problem_id`
            LEFT JOIN `known_errors` ke ON ke.`id` = c.`related_known_error_id`
            LEFT JOIN `users` up ON up.`id` = c.`pir_completed_by_user_id`
        ";
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateDeploymentType(array $row): ChangeDeploymentType
    {
        return new ChangeDeploymentType(
            id:                   (int) $row['id'],
            slug:                 (string) $row['slug'],
            name:                 (string) $row['name'],
            description:          isset($row['description']) && $row['description'] !== '' ? (string) $row['description'] : null,
            icon:                 (string) ($row['icon'] ?? 'layers'),
            defaultRiskLevel:     ChangeRiskLevel::tryFrom((string) ($row['default_risk_level'] ?? 'medium')) ?? ChangeRiskLevel::MEDIUM,
            requiresCabByDefault: !empty($row['requires_cab_by_default']),
            sortOrder:            (int) ($row['sort_order'] ?? 100),
            isActive:             !empty($row['is_active']),
            createdAt:            new DateTimeImmutable((string) $row['created_at'], $this->utc),
            updatedAt:            new DateTimeImmutable((string) $row['updated_at'], $this->utc),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateChange(array $row): ChangeRequest
    {
        $customFields = null;
        if (!empty($row['custom_fields'])) {
            $decoded = is_string($row['custom_fields']) ? json_decode($row['custom_fields'], true) : $row['custom_fields'];
            if (is_array($decoded)) {
                $customFields = $decoded;
            }
        }

        $reqName = trim((string) ($row['req_first'] ?? '') . ' ' . (string) ($row['req_last'] ?? ''));
        $asgName = trim((string) ($row['asg_first'] ?? '') . ' ' . (string) ($row['asg_last'] ?? ''));
        $pirName = trim((string) ($row['pir_first'] ?? '') . ' ' . (string) ($row['pir_last'] ?? ''));

        return new ChangeRequest(
            id:                       (int) $row['id'],
            changeNumber:             (string) $row['change_number'],
            templateId:               isset($row['template_id']) && $row['template_id'] !== null ? (int) $row['template_id'] : null,
            serviceCenterId:          isset($row['service_center_id']) && $row['service_center_id'] !== null ? (int) $row['service_center_id'] : null,
            requesterId:              (int) $row['requester_id'],
            assignedUserId:           isset($row['assigned_user_id']) && $row['assigned_user_id'] !== null ? (int) $row['assigned_user_id'] : null,
            title:                    (string) $row['title'],
            description:              (string) $row['description'],
            changeCategory:           ChangeCategory::tryFrom((string) ($row['change_category'] ?? 'update')) ?? ChangeCategory::UPDATE,
            targetType:               ChangeTargetType::tryFrom((string) ($row['target_type'] ?? 'cmdb_assets')) ?? ChangeTargetType::CMDB_ASSETS,
            deploymentTypeId:         isset($row['deployment_type_id']) && $row['deployment_type_id'] !== null ? (int) $row['deployment_type_id'] : null,
            riskLevel:                ChangeRiskLevel::tryFrom((string) ($row['risk_level'] ?? 'medium')) ?? ChangeRiskLevel::MEDIUM,
            impact:                   Impact::tryFrom((string) ($row['impact'] ?? 'medium')) ?? Impact::MEDIUM,
            urgency:                  Urgency::tryFrom((string) ($row['urgency'] ?? 'medium')) ?? Urgency::MEDIUM,
            priority:                 Priority::tryFrom((string) ($row['priority'] ?? 'p3_medium')) ?? Priority::P3_MEDIUM,
            changePhase:              ChangePhase::tryFrom((string) ($row['change_phase'] ?? 'submitted')) ?? ChangePhase::SUBMITTED,
            isEmergencyFastTrack:     !empty($row['is_emergency_fast_track']),
            emergencyJustification:   isset($row['emergency_justification']) && $row['emergency_justification'] !== '' ? (string) $row['emergency_justification'] : null,
            plannedStartAt:           new DateTimeImmutable((string) $row['planned_start_at'], $this->utc),
            plannedEndAt:             new DateTimeImmutable((string) $row['planned_end_at'], $this->utc),
            actualStartAt:            !empty($row['actual_start_at']) ? new DateTimeImmutable((string) $row['actual_start_at'], $this->utc) : null,
            actualEndAt:              !empty($row['actual_end_at']) ? new DateTimeImmutable((string) $row['actual_end_at'], $this->utc) : null,
            requiresDowntime:         !empty($row['requires_downtime']),
            estimatedDowntimeMinutes: (int) ($row['estimated_downtime_minutes'] ?? 0),
            implementationPlan:       (string) ($row['implementation_plan'] ?? ''),
            rollbackPlan:             (string) ($row['rollback_plan'] ?? ''),
            testPlan:                 isset($row['test_plan']) && $row['test_plan'] !== '' ? (string) $row['test_plan'] : null,
            communicationPlan:        isset($row['communication_plan']) && $row['communication_plan'] !== '' ? (string) $row['communication_plan'] : null,
            customFields:             $customFields,
            publishMaintenanceWindow: !empty($row['publish_maintenance_window']),
            monitoredServiceId:       isset($row['monitored_service_id']) && $row['monitored_service_id'] !== null ? (int) $row['monitored_service_id'] : null,
            broadcastId:              isset($row['broadcast_id']) && $row['broadcast_id'] !== null ? (int) $row['broadcast_id'] : null,
            relatedProblemId:         isset($row['related_problem_id']) && $row['related_problem_id'] !== null ? (int) $row['related_problem_id'] : null,
            relatedKnownErrorId:      isset($row['related_known_error_id']) && $row['related_known_error_id'] !== null ? (int) $row['related_known_error_id'] : null,
            pirSummary:               isset($row['pir_summary']) && $row['pir_summary'] !== '' ? (string) $row['pir_summary'] : null,
            outcome:                  !empty($row['outcome']) ? ChangeOutcome::tryFrom((string) $row['outcome']) : null,
            pirCompletedByUserId:     isset($row['pir_completed_by_user_id']) && $row['pir_completed_by_user_id'] !== null ? (int) $row['pir_completed_by_user_id'] : null,
            pirCompletedAt:           !empty($row['pir_completed_at']) ? new DateTimeImmutable((string) $row['pir_completed_at'], $this->utc) : null,
            createdAt:                new DateTimeImmutable((string) $row['created_at'], $this->utc),
            updatedAt:                new DateTimeImmutable((string) $row['updated_at'], $this->utc),
            templateName:             isset($row['template_name']) && $row['template_name'] !== '' ? (string) $row['template_name'] : null,
            serviceCenterName:        isset($row['service_center_name']) && $row['service_center_name'] !== '' ? (string) $row['service_center_name'] : null,
            requesterName:            $reqName !== '' ? $reqName : null,
            requesterEmail:           isset($row['req_email']) && $row['req_email'] !== '' ? (string) $row['req_email'] : null,
            assignedUserName:         $asgName !== '' ? $asgName : null,
            deploymentTypeName:       isset($row['deployment_type_name']) && $row['deployment_type_name'] !== '' ? (string) $row['deployment_type_name'] : null,
            deploymentTypeIcon:       isset($row['deployment_type_icon']) && $row['deployment_type_icon'] !== '' ? (string) $row['deployment_type_icon'] : null,
            monitoredServiceName:     isset($row['monitored_service_name']) && $row['monitored_service_name'] !== '' ? (string) $row['monitored_service_name'] : null,
            relatedProblemNumber:     isset($row['related_problem_number']) && $row['related_problem_number'] !== '' ? (string) $row['related_problem_number'] : null,
            relatedKnownErrorTitle:   isset($row['related_known_error_title']) && $row['related_known_error_title'] !== '' ? (string) $row['related_known_error_title'] : null,
            pirCompletedByUserName:   $pirName !== '' ? $pirName : null,
            affectedCiCount:          (int) ($row['affected_ci_count'] ?? 0),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateAttachment(array $row): ChangeAttachment
    {
        return new ChangeAttachment(
            id:                 (int) $row['id'],
            changeId:           (int) $row['change_id'],
            uploadedByUserId:   (int) $row['uploaded_by_user_id'],
            uploadedByUserName: trim((string) ($row['first_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? '')),
            originalFilename:   (string) $row['original_filename'],
            storedFilename:     (string) $row['stored_filename'],
            mimeType:           (string) $row['mime_type'],
            fileSizeBytes:      (int) $row['file_size_bytes'],
            sha256Hash:         (string) $row['sha256_hash'],
            createdAt:          new DateTimeImmutable((string) $row['created_at'], $this->utc),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateSubtask(array $row): ChangeSubtask
    {
        $aName = trim((string) ($row['a_first'] ?? '') . ' ' . (string) ($row['a_last'] ?? ''));
        $cName = trim((string) ($row['c_first'] ?? '') . ' ' . (string) ($row['c_last'] ?? ''));

        return new ChangeSubtask(
            id:                  (int) $row['id'],
            changeId:            (int) $row['change_id'],
            title:               (string) $row['title'],
            assignedUserId:      isset($row['assigned_user_id']) && $row['assigned_user_id'] !== null ? (int) $row['assigned_user_id'] : null,
            assignedUserName:    $aName !== '' ? $aName : null,
            isCompleted:         !empty($row['is_completed']),
            completedByUserId:   isset($row['completed_by_user_id']) && $row['completed_by_user_id'] !== null ? (int) $row['completed_by_user_id'] : null,
            completedByUserName: $cName !== '' ? $cName : null,
            completedAt:         !empty($row['completed_at']) ? new DateTimeImmutable((string) $row['completed_at'], $this->utc) : null,
            sortOrder:           (int) ($row['sort_order'] ?? 100),
            createdAt:           new DateTimeImmutable((string) $row['created_at'], $this->utc),
        );
    }
}
