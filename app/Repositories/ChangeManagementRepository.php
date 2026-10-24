<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\ChangeCategory;
use App\Enums\ChangeOutcome;
use App\Enums\ChangePhase;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Models\ChangeDeploymentType;
use App\Models\ChangeRequestDetail;
use App\Models\Ticket;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Kapselt alle Datenbankabfragen für das Enterprise Change Management (F-018):
 * Ausbringungstypen, Change-Spezifika, Change-Übersicht, Change-Kalender und Konfliktprüfung.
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
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM `change_deployment_types`
            WHERE `id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrateDeploymentType($row) : null;
    }

    public function findDeploymentTypeBySlug(string $slug): ?ChangeDeploymentType
    {
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM `change_deployment_types`
            WHERE `slug` = :slug
            LIMIT 1
        ");
        $stmt->execute([':slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrateDeploymentType($row) : null;
    }

    public function insertDeploymentType(ChangeDeploymentType $type): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO `change_deployment_types` (
                `slug`,
                `name`,
                `description`,
                `icon`,
                `default_risk_level`,
                `requires_cab_by_default`,
                `sort_order`,
                `is_active`,
                `created_at`,
                `updated_at`
            ) VALUES (
                :slug,
                :name,
                :description,
                :icon,
                :default_risk_level,
                :requires_cab_by_default,
                :sort_order,
                :is_active,
                :created_at,
                :updated_at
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
            SET
                `slug`                    = :slug,
                `name`                    = :name,
                `description`             = :description,
                `icon`                    = :icon,
                `default_risk_level`      = :default_risk_level,
                `requires_cab_by_default` = :requires_cab_by_default,
                `sort_order`              = :sort_order,
                `is_active`               = :is_active,
                `updated_at`              = :updated_at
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

    public function toggleDeploymentType(int $id, bool $isActive, DateTimeImmutable $nowUtc): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `change_deployment_types`
            SET `is_active`  = :is_active,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'         => $id,
            ':is_active'  => $isActive ? 1 : 0,
            ':updated_at' => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    // =========================================================================
    // 2. Change-Details (change_request_details)
    // =========================================================================

    public function insertChangeDetails(ChangeRequestDetail $detail): void
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO `change_request_details` (
                `ticket_id`,
                `change_category`,
                `target_type`,
                `deployment_type_id`,
                `risk_level`,
                `change_phase`,
                `is_emergency_fast_track`,
                `emergency_justification`,
                `planned_start_at`,
                `planned_end_at`,
                `actual_start_at`,
                `actual_end_at`,
                `requires_downtime`,
                `estimated_downtime_minutes`,
                `implementation_plan`,
                `rollback_plan`,
                `test_plan`,
                `communication_plan`,
                `publish_maintenance_window`,
                `monitored_service_id`,
                `broadcast_id`,
                `related_problem_ticket_id`,
                `related_known_error_id`,
                `pir_summary`,
                `outcome`,
                `pir_completed_by_user_id`,
                `pir_completed_at`,
                `created_at`,
                `updated_at`
            ) VALUES (
                :ticket_id,
                :change_category,
                :target_type,
                :deployment_type_id,
                :risk_level,
                :change_phase,
                :is_emergency_fast_track,
                :emergency_justification,
                :planned_start_at,
                :planned_end_at,
                :actual_start_at,
                :actual_end_at,
                :requires_downtime,
                :estimated_downtime_minutes,
                :implementation_plan,
                :rollback_plan,
                :test_plan,
                :communication_plan,
                :publish_maintenance_window,
                :monitored_service_id,
                :broadcast_id,
                :related_problem_ticket_id,
                :related_known_error_id,
                :pir_summary,
                :outcome,
                :pir_completed_by_user_id,
                :pir_completed_at,
                :created_at,
                :updated_at
            )
        ");

        $stmt->execute([
            ':ticket_id'                  => $detail->ticketId,
            ':change_category'            => $detail->changeCategory->value,
            ':target_type'                => $detail->targetType->value,
            ':deployment_type_id'         => $detail->deploymentTypeId,
            ':risk_level'                 => $detail->riskLevel->value,
            ':change_phase'               => $detail->changePhase->value,
            ':is_emergency_fast_track'    => $detail->isEmergencyFastTrack ? 1 : 0,
            ':emergency_justification'    => $detail->emergencyJustification,
            ':planned_start_at'           => $detail->plannedStartAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':planned_end_at'             => $detail->plannedEndAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':actual_start_at'            => $detail->actualStartAt?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':actual_end_at'              => $detail->actualEndAt?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':requires_downtime'          => $detail->requiresDowntime ? 1 : 0,
            ':estimated_downtime_minutes' => max(0, $detail->estimatedDowntimeMinutes),
            ':implementation_plan'        => $detail->implementationPlan,
            ':rollback_plan'              => $detail->rollbackPlan,
            ':test_plan'                  => $detail->testPlan,
            ':communication_plan'         => $detail->communicationPlan,
            ':publish_maintenance_window' => $detail->publishMaintenanceWindow ? 1 : 0,
            ':monitored_service_id'       => $detail->monitoredServiceId,
            ':broadcast_id'               => $detail->broadcastId,
            ':related_problem_ticket_id'  => $detail->relatedProblemTicketId,
            ':related_known_error_id'     => $detail->relatedKnownErrorId,
            ':pir_summary'                => $detail->pirSummary,
            ':outcome'                    => $detail->outcome?->value,
            ':pir_completed_by_user_id'   => $detail->pirCompletedByUserId,
            ':pir_completed_at'           => $detail->pirCompletedAt?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':created_at'                 => $detail->createdAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':updated_at'                 => $detail->updatedAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    public function findChangeDetailByTicketId(int $ticketId): ?ChangeRequestDetail
    {
        $stmt = $this->pdo->prepare($this->baseChangeDetailSelectSql() . " WHERE crd.`ticket_id` = :ticket_id LIMIT 1");
        $stmt->execute([':ticket_id' => $ticketId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrateChangeDetail($row) : null;
    }

    public function updateChangePhaseAndOutcome(
        int $ticketId,
        ChangePhase $phase,
        ?DateTimeImmutable $actualStartAtUtc,
        ?DateTimeImmutable $actualEndAtUtc,
        ?ChangeOutcome $outcome,
        ?string $pirSummary,
        ?int $pirCompletedByUserId,
        ?DateTimeImmutable $pirCompletedAtUtc,
        DateTimeImmutable $nowUtc,
    ): void {
        $stmt = $this->pdo->prepare("
            UPDATE `change_request_details`
            SET
                `change_phase`             = :change_phase,
                `actual_start_at`          = :actual_start_at,
                `actual_end_at`            = :actual_end_at,
                `outcome`                  = :outcome,
                `pir_summary`              = :pir_summary,
                `pir_completed_by_user_id` = :pir_completed_by_user_id,
                `pir_completed_at`         = :pir_completed_at,
                `updated_at`               = :updated_at
            WHERE `ticket_id` = :ticket_id
        ");

        $stmt->execute([
            ':ticket_id'                => $ticketId,
            ':change_phase'             => $phase->value,
            ':actual_start_at'          => $actualStartAtUtc?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':actual_end_at'            => $actualEndAtUtc?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':outcome'                  => $outcome?->value,
            ':pir_summary'              => $pirSummary,
            ':pir_completed_by_user_id' => $pirCompletedByUserId,
            ':pir_completed_at'         => $pirCompletedAtUtc?->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':updated_at'               => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    public function updateBroadcastId(int $ticketId, int $broadcastId, DateTimeImmutable $nowUtc): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `change_request_details`
            SET `broadcast_id` = :broadcast_id,
                `updated_at`   = :updated_at
            WHERE `ticket_id` = :ticket_id
        ");
        $stmt->execute([
            ':ticket_id'    => $ticketId,
            ':broadcast_id' => $broadcastId,
            ':updated_at'   => $nowUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    // =========================================================================
    // 3. Change-Übersicht, KPIs & Change-Kalender
    // =========================================================================

    /**
     * @return list<array{ticket: Ticket, detail: ChangeRequestDetail, asset_names: list<string>}>
     */
    public function findChangesByFilter(
        ?ChangeCategory $category = null,
        ?ChangePhase $phase = null,
        ?ChangeRiskLevel $riskLevel = null,
        ?ChangeTargetType $targetType = null,
        ?string $searchQuery = null,
        int $limit = 100
    ): array {
        $sql = $this->baseJoinedTicketAndDetailSql() . " WHERE t.`type` = 'change'";
        $params = [];

        if ($category !== null) {
            $sql .= " AND crd.`change_category` = :category";
            $params[':category'] = $category->value;
        }
        if ($phase !== null) {
            $sql .= " AND crd.`change_phase` = :phase";
            $params[':phase'] = $phase->value;
        }
        if ($riskLevel !== null) {
            $sql .= " AND crd.`risk_level` = :risk_level";
            $params[':risk_level'] = $riskLevel->value;
        }
        if ($targetType !== null) {
            $sql .= " AND crd.`target_type` = :target_type";
            $params[':target_type'] = $targetType->value;
        }
        if ($searchQuery !== null && trim($searchQuery) !== '') {
            $q = '%' . trim($searchQuery) . '%';
            $sql .= " AND (t.`ticket_number` LIKE :q1 OR t.`title` LIKE :q2 OR t.`description` LIKE :q3)";
            $params[':q1'] = $q;
            $params[':q2'] = $q;
            $params[':q3'] = $q;
        }

        $safeLimit = max(1, min(500, $limit));
        $sql .= " ORDER BY crd.`planned_start_at` DESC, t.`id` DESC LIMIT {$safeLimit}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $results = [];
        $ticketIds = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $ticket = $this->hydrateTicket($row);
            $detail = $this->hydrateChangeDetail($row);
            $ticketIds[] = $ticket->id;
            $results[$ticket->id] = [
                'ticket'      => $ticket,
                'detail'      => $detail,
                'asset_names' => [],
            ];
        }

        if ($ticketIds !== []) {
            $assetNamesByTicket = $this->findLinkedAssetNamesForTickets($ticketIds);
            foreach ($assetNamesByTicket as $tid => $names) {
                if (isset($results[$tid])) {
                    $results[$tid]['asset_names'] = $names;
                }
            }
        }

        return array_values($results);
    }

    /**
     * @return array{
     *     upcoming_scheduled: int,
     *     pending_cab_review: int,
     *     currently_implementing: int,
     *     emergency_patches_30d: int
     * }
     */
    public function getChangeKpis(DateTimeImmutable $nowUtc): array
    {
        $thirtyDaysAgo = $nowUtc->modify('-30 days')->setTimezone($this->utc)->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare("
            SELECT
                COALESCE(SUM(CASE WHEN crd.`change_phase` = 'scheduled' THEN 1 ELSE 0 END), 0) AS `upcoming_scheduled`,
                COALESCE(SUM(CASE WHEN crd.`change_phase` IN ('submitted', 'cab_review') THEN 1 ELSE 0 END), 0) AS `pending_cab_review`,
                COALESCE(SUM(CASE WHEN crd.`change_phase` = 'implementing' THEN 1 ELSE 0 END), 0) AS `currently_implementing`,
                COALESCE(SUM(CASE WHEN crd.`change_category` = 'emergency_patch' AND crd.`created_at` >= :since_30d THEN 1 ELSE 0 END), 0) AS `emergency_patches_30d`
            FROM `change_request_details` crd
            INNER JOIN `tickets` t ON t.`id` = crd.`ticket_id`
        ");
        $stmt->execute([':since_30d' => $thirtyDaysAgo]);
        $row = (array) $stmt->fetch(PDO::FETCH_ASSOC);

        return [
            'upcoming_scheduled'     => (int) ($row['upcoming_scheduled'] ?? 0),
            'pending_cab_review'     => (int) ($row['pending_cab_review'] ?? 0),
            'currently_implementing' => (int) ($row['currently_implementing'] ?? 0),
            'emergency_patches_30d'  => (int) ($row['emergency_patches_30d'] ?? 0),
        ];
    }

    /**
     * Lädt alle Changes innerhalb eines Kalender-Zeitraums (inkl. überlappender Fenster).
     *
     * @return list<array{ticket: Ticket, detail: ChangeRequestDetail, asset_names: list<string>, asset_ids: list<int>}>
     */
    public function findChangesForCalendar(
        DateTimeImmutable $fromUtc,
        DateTimeImmutable $toUtc,
        ?ChangeCategory $category = null,
        ?ChangePhase $phase = null
    ): array {
        $sql = $this->baseJoinedTicketAndDetailSql() . "
            WHERE t.`type` = 'change'
              AND crd.`planned_start_at` < :to_utc
              AND crd.`planned_end_at` > :from_utc
        ";
        $params = [
            ':from_utc' => $fromUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':to_utc'   => $toUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ];

        if ($category !== null) {
            $sql .= " AND crd.`change_category` = :category";
            $params[':category'] = $category->value;
        }
        if ($phase !== null) {
            $sql .= " AND crd.`change_phase` = :phase";
            $params[':phase'] = $phase->value;
        }

        $sql .= " ORDER BY crd.`planned_start_at` ASC, t.`id` ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $results = [];
        $ticketIds = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $ticket = $this->hydrateTicket($row);
            $detail = $this->hydrateChangeDetail($row);
            $ticketIds[] = $ticket->id;
            $results[$ticket->id] = [
                'ticket'      => $ticket,
                'detail'      => $detail,
                'asset_names' => [],
                'asset_ids'   => [],
            ];
        }

        if ($ticketIds !== []) {
            $assetsByTicket = $this->findLinkedAssetsMetaForTickets($ticketIds);
            foreach ($assetsByTicket as $tid => $meta) {
                if (isset($results[$tid])) {
                    $results[$tid]['asset_names'] = $meta['names'];
                    $results[$tid]['asset_ids']   = $meta['ids'];
                }
            }
        }

        return array_values($results);
    }

    /**
     * Prüft auf zeitliche und fachliche Überschneidungen mit anderen aktiven Changes:
     * Zeitüberlappung: existing.planned_start_at < :end_utc AND existing.planned_end_at > :start_utc
     * Fachliche Überlappung: gleiches CMDB-Asset ODER gleicher Ausbringungstyp.
     *
     * @param list<int> $ciIds
     * @return list<array{ticket: Ticket, detail: ChangeRequestDetail, conflict_reason: string}>
     */
    public function findConflictingChanges(
        DateTimeImmutable $startUtc,
        DateTimeImmutable $endUtc,
        array $ciIds,
        ?int $deploymentTypeId,
        ?int $excludeTicketId = null
    ): array {
        $cleanCiIds = array_values(array_unique(array_filter(array_map('intval', $ciIds), static fn(int $id): bool => $id > 0)));
        if ($cleanCiIds === [] && ($deploymentTypeId === null || $deploymentTypeId <= 0)) {
            return [];
        }

        $sql = $this->baseJoinedTicketAndDetailSql() . "
            WHERE t.`type` = 'change'
              AND crd.`change_phase` IN ('submitted', 'cab_review', 'scheduled', 'implementing')
              AND crd.`planned_start_at` < :end_utc
              AND crd.`planned_end_at` > :start_utc
        ";
        $params = [
            ':start_utc' => $startUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':end_utc'   => $endUtc->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ];

        if ($excludeTicketId !== null && $excludeTicketId > 0) {
            $sql .= " AND t.`id` != :exclude_id";
            $params[':exclude_id'] = $excludeTicketId;
        }

        $targetConditions = [];
        if ($deploymentTypeId !== null && $deploymentTypeId > 0) {
            $targetConditions[] = "(crd.`target_type` = 'deployment_type' AND crd.`deployment_type_id` = :dep_type_id)";
            $params[':dep_type_id'] = $deploymentTypeId;
        }

        if ($cleanCiIds !== []) {
            $placeholders = [];
            foreach ($cleanCiIds as $idx => $ciId) {
                $ph = ':ci_' . $idx;
                $placeholders[] = $ph;
                $params[$ph] = $ciId;
            }
            $inList = implode(', ', $placeholders);
            $targetConditions[] = "EXISTS (
                SELECT 1
                FROM `ticket_asset_links` tal
                WHERE tal.`ticket_id` = t.`id`
                  AND tal.`ci_id` IN ({$inList})
            )";
        }

        $sql .= " AND (" . implode(' OR ', $targetConditions) . ")";
        $sql .= " ORDER BY crd.`planned_start_at` ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $conflicts = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $ticket = $this->hydrateTicket($row);
            $detail = $this->hydrateChangeDetail($row);
            $reason = $detail->targetsDeploymentType()
                ? 'Gleicher Ausbringungstyp (' . ($detail->deploymentTypeName ?? 'Standard') . ') im selben Zeitfenster'
                : 'Überschneidung betroffener CMDB-Assets im selben Zeitfenster';

            $conflicts[] = [
                'ticket'          => $ticket,
                'detail'          => $detail,
                'conflict_reason' => $reason,
            ];
        }

        return $conflicts;
    }

    /**
     * @param list<int> $ticketIds
     * @return array<int, list<string>>
     */
    private function findLinkedAssetNamesForTickets(array $ticketIds): array
    {
        $meta = $this->findLinkedAssetsMetaForTickets($ticketIds);
        $result = [];
        foreach ($meta as $tid => $entry) {
            $result[$tid] = $entry['names'];
        }
        return $result;
    }

    /**
     * @param list<int> $ticketIds
     * @return array<int, array{ids: list<int>, names: list<string>}>
     */
    private function findLinkedAssetsMetaForTickets(array $ticketIds): array
    {
        $cleanIds = array_values(array_unique(array_map('intval', $ticketIds)));
        if ($cleanIds === []) {
            return [];
        }

        $placeholders = [];
        $params = [];
        foreach ($cleanIds as $idx => $tid) {
            $ph = ':t_' . $idx;
            $placeholders[] = $ph;
            $params[$ph] = $tid;
        }

        $sql = "
            SELECT tal.`ticket_id`, ci.`id` AS `ci_id`, ci.`name`, ci.`asset_tag`
            FROM `ticket_asset_links` tal
            INNER JOIN `configuration_items` ci ON ci.`id` = tal.`ci_id`
            WHERE tal.`ticket_id` IN (" . implode(', ', $placeholders) . ")
            ORDER BY ci.`name` ASC
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $result = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $tid = (int) $row['ticket_id'];
            if (!isset($result[$tid])) {
                $result[$tid] = ['ids' => [], 'names' => []];
            }
            $result[$tid]['ids'][]   = (int) $row['ci_id'];
            $result[$tid]['names'][] = (string) $row['asset_tag'] . ' – ' . (string) $row['name'];
        }

        return $result;
    }

    // =========================================================================
    // Private SQL & Hydrator Helpers
    // =========================================================================

    private function baseChangeDetailSelectSql(): string
    {
        return "
            SELECT
                crd.*,
                cdt.`name` AS `deployment_type_name`,
                cdt.`icon` AS `deployment_type_icon`,
                ms.`name` AS `monitored_service_name`,
                pt.`ticket_number` AS `related_problem_ticket_number`,
                ke.`title` AS `related_known_error_title`,
                CASE
                    WHEN piru.`id` IS NOT NULL THEN CONCAT(piru.`first_name`, ' ', piru.`last_name`)
                    ELSE NULL
                END AS `pir_completed_by_user_name`
            FROM `change_request_details` crd
            LEFT JOIN `change_deployment_types` cdt ON cdt.`id` = crd.`deployment_type_id`
            LEFT JOIN `monitored_services` ms ON ms.`id` = crd.`monitored_service_id`
            LEFT JOIN `tickets` pt ON pt.`id` = crd.`related_problem_ticket_id`
            LEFT JOIN `known_errors` ke ON ke.`id` = crd.`related_known_error_id`
            LEFT JOIN `users` piru ON piru.`id` = crd.`pir_completed_by_user_id`
        ";
    }

    private function baseJoinedTicketAndDetailSql(): string
    {
        return "
            SELECT
                t.*,
                sci.`name` AS `catalog_item_name`,
                sp.`name` AS `sla_profile_name`,
                sc.`name` AS `service_center_name`,
                CONCAT(req.`first_name`, ' ', req.`last_name`) AS `requester_name`,
                req.`department` AS `requester_department`,
                req.`email` AS `requester_email`,
                CASE
                    WHEN ag.`id` IS NOT NULL THEN CONCAT(ag.`first_name`, ' ', ag.`last_name`)
                    ELSE NULL
                END AS `assigned_agent_name`,
                crd.`ticket_id`,
                crd.`change_category`,
                crd.`target_type`,
                crd.`deployment_type_id`,
                crd.`risk_level`,
                crd.`change_phase`,
                crd.`is_emergency_fast_track`,
                crd.`emergency_justification`,
                crd.`planned_start_at`,
                crd.`planned_end_at`,
                crd.`actual_start_at`,
                crd.`actual_end_at`,
                crd.`requires_downtime`,
                crd.`estimated_downtime_minutes`,
                crd.`implementation_plan`,
                crd.`rollback_plan`,
                crd.`test_plan`,
                crd.`communication_plan`,
                crd.`publish_maintenance_window`,
                crd.`monitored_service_id`,
                crd.`broadcast_id`,
                crd.`related_problem_ticket_id`,
                crd.`related_known_error_id`,
                crd.`pir_summary`,
                crd.`outcome`,
                crd.`pir_completed_by_user_id`,
                crd.`pir_completed_at`,
                crd.`created_at` AS `crd_created_at`,
                crd.`updated_at` AS `crd_updated_at`,
                cdt.`name` AS `deployment_type_name`,
                cdt.`icon` AS `deployment_type_icon`,
                ms.`name` AS `monitored_service_name`,
                pt.`ticket_number` AS `related_problem_ticket_number`,
                ke.`title` AS `related_known_error_title`,
                CASE
                    WHEN piru.`id` IS NOT NULL THEN CONCAT(piru.`first_name`, ' ', piru.`last_name`)
                    ELSE NULL
                END AS `pir_completed_by_user_name`
            FROM `change_request_details` crd
            INNER JOIN `tickets` t ON t.`id` = crd.`ticket_id`
            INNER JOIN `users` req ON req.`id` = t.`requester_id`
            LEFT JOIN `users` ag ON ag.`id` = t.`assigned_agent_id`
            LEFT JOIN `service_catalog_items` sci ON sci.`id` = t.`catalog_item_id`
            LEFT JOIN `sla_profiles` sp ON sp.`id` = t.`sla_profile_id`
            LEFT JOIN `service_centers` sc ON sc.`id` = t.`service_center_id`
            LEFT JOIN `change_deployment_types` cdt ON cdt.`id` = crd.`deployment_type_id`
            LEFT JOIN `monitored_services` ms ON ms.`id` = crd.`monitored_service_id`
            LEFT JOIN `tickets` pt ON pt.`id` = crd.`related_problem_ticket_id`
            LEFT JOIN `known_errors` ke ON ke.`id` = crd.`related_known_error_id`
            LEFT JOIN `users` piru ON piru.`id` = crd.`pir_completed_by_user_id`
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
            description:          isset($row['description']) && is_string($row['description']) ? $row['description'] : null,
            icon:                 isset($row['icon']) && is_string($row['icon']) && $row['icon'] !== '' ? $row['icon'] : 'layers',
            defaultRiskLevel:     ChangeRiskLevel::tryFrom((string) ($row['default_risk_level'] ?? 'medium')) ?? ChangeRiskLevel::MEDIUM,
            requiresCabByDefault: (bool) ($row['requires_cab_by_default'] ?? false),
            sortOrder:            (int) ($row['sort_order'] ?? 100),
            isActive:             (bool) ($row['is_active'] ?? true),
            createdAt:            new DateTimeImmutable((string) $row['created_at'], $this->utc),
            updatedAt:            new DateTimeImmutable((string) $row['updated_at'], $this->utc),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateChangeDetail(array $row): ChangeRequestDetail
    {
        $createdAtRaw = (string) ($row['crd_created_at'] ?? $row['created_at']);
        $updatedAtRaw = (string) ($row['crd_updated_at'] ?? $row['updated_at']);

        return new ChangeRequestDetail(
            ticketId:                   (int) $row['ticket_id'],
            changeCategory:             ChangeCategory::tryFrom((string) $row['change_category']) ?? ChangeCategory::UPDATE,
            targetType:                 ChangeTargetType::tryFrom((string) $row['target_type']) ?? ChangeTargetType::CMDB_ASSETS,
            deploymentTypeId:           isset($row['deployment_type_id']) && $row['deployment_type_id'] !== null ? (int) $row['deployment_type_id'] : null,
            deploymentTypeName:         isset($row['deployment_type_name']) && is_string($row['deployment_type_name']) ? $row['deployment_type_name'] : null,
            deploymentTypeIcon:         isset($row['deployment_type_icon']) && is_string($row['deployment_type_icon']) ? $row['deployment_type_icon'] : null,
            riskLevel:                  ChangeRiskLevel::tryFrom((string) $row['risk_level']) ?? ChangeRiskLevel::MEDIUM,
            changePhase:                ChangePhase::tryFrom((string) $row['change_phase']) ?? ChangePhase::SUBMITTED,
            isEmergencyFastTrack:       (bool) ($row['is_emergency_fast_track'] ?? false),
            emergencyJustification:     isset($row['emergency_justification']) && is_string($row['emergency_justification']) ? $row['emergency_justification'] : null,
            plannedStartAt:             new DateTimeImmutable((string) $row['planned_start_at'], $this->utc),
            plannedEndAt:               new DateTimeImmutable((string) $row['planned_end_at'], $this->utc),
            actualStartAt:              !empty($row['actual_start_at']) ? new DateTimeImmutable((string) $row['actual_start_at'], $this->utc) : null,
            actualEndAt:                !empty($row['actual_end_at']) ? new DateTimeImmutable((string) $row['actual_end_at'], $this->utc) : null,
            requiresDowntime:           (bool) ($row['requires_downtime'] ?? false),
            estimatedDowntimeMinutes:   (int) ($row['estimated_downtime_minutes'] ?? 0),
            implementationPlan:         (string) $row['implementation_plan'],
            rollbackPlan:               (string) $row['rollback_plan'],
            testPlan:                   isset($row['test_plan']) && is_string($row['test_plan']) ? $row['test_plan'] : null,
            communicationPlan:          isset($row['communication_plan']) && is_string($row['communication_plan']) ? $row['communication_plan'] : null,
            publishMaintenanceWindow:   (bool) ($row['publish_maintenance_window'] ?? false),
            monitoredServiceId:         isset($row['monitored_service_id']) && $row['monitored_service_id'] !== null ? (int) $row['monitored_service_id'] : null,
            monitoredServiceName:       isset($row['monitored_service_name']) && is_string($row['monitored_service_name']) ? $row['monitored_service_name'] : null,
            broadcastId:                isset($row['broadcast_id']) && $row['broadcast_id'] !== null ? (int) $row['broadcast_id'] : null,
            relatedProblemTicketId:     isset($row['related_problem_ticket_id']) && $row['related_problem_ticket_id'] !== null ? (int) $row['related_problem_ticket_id'] : null,
            relatedProblemTicketNumber: isset($row['related_problem_ticket_number']) && is_string($row['related_problem_ticket_number']) ? $row['related_problem_ticket_number'] : null,
            relatedKnownErrorId:        isset($row['related_known_error_id']) && $row['related_known_error_id'] !== null ? (int) $row['related_known_error_id'] : null,
            relatedKnownErrorTitle:     isset($row['related_known_error_title']) && is_string($row['related_known_error_title']) ? $row['related_known_error_title'] : null,
            pirSummary:                 isset($row['pir_summary']) && is_string($row['pir_summary']) ? $row['pir_summary'] : null,
            outcome:                    isset($row['outcome']) && is_string($row['outcome']) ? ChangeOutcome::tryFrom($row['outcome']) : null,
            pirCompletedByUserId:       isset($row['pir_completed_by_user_id']) && $row['pir_completed_by_user_id'] !== null ? (int) $row['pir_completed_by_user_id'] : null,
            pirCompletedByUserName:     isset($row['pir_completed_by_user_name']) && is_string($row['pir_completed_by_user_name']) ? $row['pir_completed_by_user_name'] : null,
            pirCompletedAt:             !empty($row['pir_completed_at']) ? new DateTimeImmutable((string) $row['pir_completed_at'], $this->utc) : null,
            createdAt:                  new DateTimeImmutable($createdAtRaw, $this->utc),
            updatedAt:                  new DateTimeImmutable($updatedAtRaw, $this->utc),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateTicket(array $row): Ticket
    {
        $customFields = isset($row['custom_fields']) && is_string($row['custom_fields']) && $row['custom_fields'] !== ''
            ? json_decode($row['custom_fields'], true)
            : null;

        return new Ticket(
            id:                  (int) $row['id'],
            ticketNumber:        (string) $row['ticket_number'],
            type:                TicketType::from((string) $row['type']),
            catalogItemId:       isset($row['catalog_item_id']) ? (int) $row['catalog_item_id'] : null,
            catalogItemName:     isset($row['catalog_item_name']) ? (string) $row['catalog_item_name'] : null,
            requesterId:         (int) $row['requester_id'],
            requesterName:       (string) $row['requester_name'],
            requesterDepartment: isset($row['requester_department']) ? (string) $row['requester_department'] : null,
            assignedAgentId:     isset($row['assigned_agent_id']) ? (int) $row['assigned_agent_id'] : null,
            assignedAgentName:   isset($row['assigned_agent_name']) ? (string) $row['assigned_agent_name'] : null,
            masterTicketId:      isset($row['master_ticket_id']) ? (int) $row['master_ticket_id'] : null,
            title:               (string) $row['title'],
            description:         (string) $row['description'],
            category:            (string) $row['category'],
            status:              TicketStatus::from((string) $row['status']),
            impact:              Impact::from((string) $row['impact']),
            urgency:             Urgency::from((string) $row['urgency']),
            priority:            Priority::from((string) $row['priority']),
            customFields:        is_array($customFields) ? $customFields : null,
            resolutionSummary:   isset($row['resolution_summary']) ? (string) $row['resolution_summary'] : null,
            version:             (int) $row['version'],
            resolvedAt:          !empty($row['resolved_at']) ? new DateTimeImmutable((string) $row['resolved_at'], $this->utc) : null,
            closedAt:            !empty($row['closed_at']) ? new DateTimeImmutable((string) $row['closed_at'], $this->utc) : null,
            createdAt:           new DateTimeImmutable((string) $row['created_at'], $this->utc),
            updatedAt:           new DateTimeImmutable((string) $row['updated_at'], $this->utc),
            slaProfileId:        isset($row['sla_profile_id']) ? (int) $row['sla_profile_id'] : null,
            slaProfileName:      isset($row['sla_profile_name']) ? (string) $row['sla_profile_name'] : null,
            firstResponseDueAt:  !empty($row['first_response_due_at']) ? new DateTimeImmutable((string) $row['first_response_due_at'], $this->utc) : null,
            firstRespondedAt:    !empty($row['first_responded_at']) ? new DateTimeImmutable((string) $row['first_responded_at'], $this->utc) : null,
            resolutionDueAt:     !empty($row['resolution_due_at']) ? new DateTimeImmutable((string) $row['resolution_due_at'], $this->utc) : null,
            slaPausedSeconds:    isset($row['sla_paused_seconds']) ? (int) $row['sla_paused_seconds'] : 0,
            slaWarningSentAt:    !empty($row['sla_warning_sent_at']) ? new DateTimeImmutable((string) $row['sla_warning_sent_at'], $this->utc) : null,
            slaBreachedAt:       !empty($row['sla_breached_at']) ? new DateTimeImmutable((string) $row['sla_breached_at'], $this->utc) : null,
            externalMessageId:   isset($row['external_message_id']) ? (string) $row['external_message_id'] : null,
            serviceCenterId:     isset($row['service_center_id']) ? (int) $row['service_center_id'] : 1,
            serviceCenterName:   isset($row['service_center_name']) ? (string) $row['service_center_name'] : null,
            externalAlarmId:     isset($row['external_alarm_id']) ? (string) $row['external_alarm_id'] : null,
            requesterEmail:      isset($row['requester_email']) ? (string) $row['requester_email'] : null,
        );
    }
}
