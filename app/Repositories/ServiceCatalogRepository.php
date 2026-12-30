<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\ChangeCategory;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\TicketType;
use App\Enums\Urgency;
use App\Models\ServiceCatalogItem;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Kapselt alle Datenbankoperationen für Service-Katalog- und Incident-Vorlagen (F-001).
 * Architekturregel 3: Enthält keine Geschäftslogik und keine Transaktionssteuerung.
 */
class ServiceCatalogRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    /**
     * @return list<ServiceCatalogItem>
     */
    public function findAllForAdmin(?TicketType $type = null): array
    {
        $sql = "
            SELECT *
            FROM `service_catalog_items`
        ";
        $params = [];

        if ($type !== null) {
            $sql .= " WHERE `template_type` = :template_type";
            $params[':template_type'] = $type->value;
        }

        $sql .= " ORDER BY `sort_order` ASC, `category` ASC, `name` ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrate($row);
        }

        return $items;
    }

    /**
     * @return list<ServiceCatalogItem>
     */
    public function findActiveByType(TicketType $type, bool $onlyPublic = true): array
    {
        $sql = "
            SELECT *
            FROM `service_catalog_items`
            WHERE `is_active` = 1
              AND `template_type` = :template_type
        ";
        $params = [':template_type' => $type->value];

        if ($onlyPublic) {
            $sql .= " AND `is_public` = 1";
        }

        $sql .= " ORDER BY `sort_order` ASC, `category` ASC, `name` ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrate($row);
        }

        return $items;
    }

    /**
     * @return list<ServiceCatalogItem>
     */
    public function findAllActive(bool $onlyPublic = false): array
    {
        $sql = "
            SELECT *
            FROM `service_catalog_items`
            WHERE `is_active` = 1
        ";
        if ($onlyPublic) {
            $sql .= " AND `is_public` = 1";
        }
        $sql .= " ORDER BY `sort_order` ASC, `category` ASC, `name` ASC";

        $stmt = $this->pdo->query($sql);

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrate($row);
        }

        return $items;
    }

    public function findById(int $id): ?ServiceCatalogItem
    {
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM `service_catalog_items`
            WHERE `id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function findBySlug(string $slug): ?ServiceCatalogItem
    {
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM `service_catalog_items`
            WHERE `slug` = :slug
            LIMIT 1
        ");
        $stmt->execute([':slug' => $slug]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $this->hydrate($row) : null;
    }

    /**
     * @return list<string>
     */
    public function findDistinctCategories(): array
    {
        $stmt = $this->pdo->query("
            SELECT DISTINCT `category`
            FROM `service_catalog_items`
            ORDER BY `category` ASC
        ");

        /** @var list<string> */
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function insert(ServiceCatalogItem $item): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO `service_catalog_items` (
                `slug`,
                `template_type`,
                `name`,
                `category`,
                `description`,
                `default_title_prefix`,
                `default_description_template`,
                `form_schema`,
                `default_impact`,
                `default_urgency`,
                `default_priority`,
                `requires_approval`,
                `is_public`,
                `is_active`,
                `sort_order`,
                `default_service_center_id`,
                `keywords`,
                `is_csat_enabled`,
                `workflow_definition`,
                `default_change_category`,
                `default_target_type`,
                `default_deployment_type_id`,
                `default_risk_level`,
                `default_rollback_template`,
                `default_test_plan_template`,
                `subtask_templates`,
                `is_sla_enabled`,
                `allow_co_requesters`,
                `allow_on_behalf_of`,
                `created_at`,
                `updated_at`
            ) VALUES (
                :slug,
                :template_type,
                :name,
                :category,
                :description,
                :default_title_prefix,
                :default_description_template,
                :form_schema,
                :default_impact,
                :default_urgency,
                :default_priority,
                :requires_approval,
                :is_public,
                :is_active,
                :sort_order,
                :default_service_center_id,
                :keywords,
                :is_csat_enabled,
                :workflow_definition,
                :default_change_category,
                :default_target_type,
                :default_deployment_type_id,
                :default_risk_level,
                :default_rollback_template,
                :default_test_plan_template,
                :subtask_templates,
                :is_sla_enabled,
                :allow_co_requesters,
                :allow_on_behalf_of,
                :created_at,
                :updated_at
            )
        ");

        $stmt->execute([
            ':slug'                         => $item->slug,
            ':template_type'                => $item->templateType->value,
            ':name'                         => $item->name,
            ':category'                     => $item->category,
            ':description'                  => $item->description,
            ':default_title_prefix'         => $item->defaultTitlePrefix,
            ':default_description_template' => $item->defaultDescriptionTemplate,
            ':form_schema'                  => json_encode($item->formSchema, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ':default_impact'               => $item->defaultImpact->value,
            ':default_urgency'              => $item->defaultUrgency->value,
            ':default_priority'             => $item->defaultPriority->value,
            ':requires_approval'            => $item->requiresApproval ? 1 : 0,
            ':is_public'                    => $item->isPublic ? 1 : 0,
            ':is_active'                    => $item->isActive ? 1 : 0,
            ':sort_order'                   => $item->sortOrder,
            ':default_service_center_id'    => $item->defaultServiceCenterId,
            ':keywords'                     => $item->keywords !== null && trim($item->keywords) !== '' ? trim($item->keywords) : null,
            ':is_csat_enabled'              => $item->isCsatEnabled ? 1 : 0,
            ':workflow_definition'          => $item->workflowDefinition !== null ? json_encode($item->workflowDefinition, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null,
            ':default_change_category'      => $item->defaultChangeCategory?->value,
            ':default_target_type'          => $item->defaultTargetType?->value,
            ':default_deployment_type_id'   => $item->defaultDeploymentTypeId,
            ':default_risk_level'           => $item->defaultRiskLevel?->value,
            ':default_rollback_template'    => $item->defaultRollbackTemplate,
            ':default_test_plan_template'   => $item->defaultTestPlanTemplate,
            ':subtask_templates'            => $item->subtaskTemplates !== [] ? json_encode($item->subtaskTemplates, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null,
            ':is_sla_enabled'               => $item->isSlaEnabled ? 1 : 0,
            ':allow_co_requesters'          => $item->allowCoRequesters ? 1 : 0,
            ':allow_on_behalf_of'           => $item->allowOnBehalfOf ? 1 : 0,
            ':created_at'                   => $item->createdAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':updated_at'                   => $item->updatedAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        $newId = (int) $this->pdo->lastInsertId();
        if ($newId > 0) {
            $this->updateIntakeAreaId($newId, $item->intakeAreaId);
        }

        return $newId;
    }

    public function update(ServiceCatalogItem $item): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `service_catalog_items`
            SET
                `slug`                         = :slug,
                `template_type`                = :template_type,
                `name`                         = :name,
                `category`                     = :category,
                `description`                  = :description,
                `default_title_prefix`         = :default_title_prefix,
                `default_description_template` = :default_description_template,
                `form_schema`                  = :form_schema,
                `default_impact`               = :default_impact,
                `default_urgency`              = :default_urgency,
                `default_priority`             = :default_priority,
                `requires_approval`            = :requires_approval,
                `is_public`                    = :is_public,
                `is_active`                    = :is_active,
                `sort_order`                   = :sort_order,
                `default_service_center_id`    = :default_service_center_id,
                `keywords`                     = :keywords,
                `is_csat_enabled`              = :is_csat_enabled,
                `workflow_definition`          = :workflow_definition,
                `default_change_category`      = :default_change_category,
                `default_target_type`          = :default_target_type,
                `default_deployment_type_id`   = :default_deployment_type_id,
                `default_risk_level`           = :default_risk_level,
                `default_rollback_template`    = :default_rollback_template,
                `default_test_plan_template`   = :default_test_plan_template,
                `subtask_templates`            = :subtask_templates,
                `is_sla_enabled`               = :is_sla_enabled,
                `allow_co_requesters`          = :allow_co_requesters,
                `allow_on_behalf_of`           = :allow_on_behalf_of,
                `updated_at`                   = :updated_at
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':id'                           => $item->id,
            ':slug'                         => $item->slug,
            ':template_type'                => $item->templateType->value,
            ':name'                         => $item->name,
            ':category'                     => $item->category,
            ':description'                  => $item->description,
            ':default_title_prefix'         => $item->defaultTitlePrefix,
            ':default_description_template' => $item->defaultDescriptionTemplate,
            ':form_schema'                  => json_encode($item->formSchema, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ':default_impact'               => $item->defaultImpact->value,
            ':default_urgency'              => $item->defaultUrgency->value,
            ':default_priority'             => $item->defaultPriority->value,
            ':requires_approval'            => $item->requiresApproval ? 1 : 0,
            ':is_public'                    => $item->isPublic ? 1 : 0,
            ':is_active'                    => $item->isActive ? 1 : 0,
            ':sort_order'                   => $item->sortOrder,
            ':default_service_center_id'    => $item->defaultServiceCenterId,
            ':keywords'                     => $item->keywords !== null && trim($item->keywords) !== '' ? trim($item->keywords) : null,
            ':is_csat_enabled'              => $item->isCsatEnabled ? 1 : 0,
            ':workflow_definition'          => $item->workflowDefinition !== null ? json_encode($item->workflowDefinition, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null,
            ':default_change_category'      => $item->defaultChangeCategory?->value,
            ':default_target_type'          => $item->defaultTargetType?->value,
            ':default_deployment_type_id'   => $item->defaultDeploymentTypeId,
            ':default_risk_level'           => $item->defaultRiskLevel?->value,
            ':default_rollback_template'    => $item->defaultRollbackTemplate,
            ':default_test_plan_template'   => $item->defaultTestPlanTemplate,
            ':subtask_templates'            => $item->subtaskTemplates !== [] ? json_encode($item->subtaskTemplates, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null,
            ':is_sla_enabled'               => $item->isSlaEnabled ? 1 : 0,
            ':allow_co_requesters'          => $item->allowCoRequesters ? 1 : 0,
            ':allow_on_behalf_of'           => $item->allowOnBehalfOf ? 1 : 0,
            ':updated_at'                   => $item->updatedAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        $this->updateIntakeAreaId($item->id, $item->intakeAreaId);
    }

    /**
     * Aktualisiert den optionalen Störungs-Einstiegsbereich (`intake_area_id`) fehlertolerant (F-127).
     */
    public function updateIntakeAreaId(int $catalogItemId, ?int $intakeAreaId): void
    {
        if ($catalogItemId <= 0) {
            return;
        }
        try {
            $stmt = $this->pdo->prepare("
                UPDATE `service_catalog_items`
                SET `intake_area_id` = :intake_area_id
                WHERE `id` = :id
            ");
            $stmt->execute([
                ':intake_area_id' => $intakeAreaId !== null && $intakeAreaId > 0 ? $intakeAreaId : null,
                ':id'             => $catalogItemId,
            ]);
        } catch (\Throwable) {
            // Tolerieren falls Minimal-Testschema ohne intake_area_id
        }
    }

    public function toggleActive(int $id, bool $isActive, DateTimeImmutable $updatedAt): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `service_catalog_items`
            SET `is_active` = :is_active,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':id'         => $id,
            ':is_active'  => $isActive ? 1 : 0,
            ':updated_at' => $updatedAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM `service_catalog_items` WHERE `id` = :id");
        $stmt->execute([':id' => $id]);
    }

    public function hasReferencedTickets(int $id): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM `tickets`
            WHERE `catalog_item_id` = :id
        ");
        $stmt->execute([':id' => $id]);

        return ((int) $stmt->fetchColumn()) > 0;
    }

    /**
     * Hybride Suche in Service-Katalog-Vorlagen nach Volltext und Schlagwörtern.
     *
     * @param list<string> $keywords
     * @return list<array{
     *     item: ServiceCatalogItem,
     *     score: float,
     *     matched_keywords: list<string>
     * }>
     */
    public function searchWithKeywords(
        string $query,
        array $keywords = [],
        ?int $serviceCenterId = null,
        int $limit = 5,
        bool $onlyPublic = true,
        ?array $allowedServiceCenterIds = null,
    ): array {
        $cleanQuery = trim($query);
        $tokens = [];

        if ($this->strLen($cleanQuery) >= 3) {
            $words = preg_split('/\s+/', $cleanQuery) ?: [];
            foreach ($words as $w) {
                $cw = trim($w, " \t\n\r\0\x0B,.-;:_!?\"'");
                if ($this->strLen($cw) >= 3) {
                    $tokens[] = $this->strLower($cw);
                }
            }
        }

        foreach ($keywords as $kw) {
            $ckw = $this->strLower(trim($kw));
            if ($this->strLen($ckw) >= 2 && !in_array($ckw, $tokens, true)) {
                $tokens[] = $ckw;
            }
        }

        if (empty($tokens)) {
            return [];
        }

        $sql = "
            SELECT *
            FROM `service_catalog_items`
            WHERE `is_active` = 1
        ";
        $params = [];

        if ($onlyPublic) {
            $sql .= " AND `is_public` = 1";
        }

        if ($serviceCenterId !== null) {
            $sql .= " AND (`default_service_center_id` = :sc_id OR `default_service_center_id` IS NULL)";
            $params[':sc_id'] = $serviceCenterId;
        }

        if ($allowedServiceCenterIds !== null) {
            $cleanIds = array_values(array_unique(array_filter(array_map('intval', $allowedServiceCenterIds), static fn(int $id): bool => $id > 0)));
            if ($cleanIds === []) {
                $sql .= " AND `default_service_center_id` IS NULL";
            } else {
                $ph = [];
                foreach ($cleanIds as $idx => $cid) {
                    $k = ':asc_' . $idx;
                    $ph[] = $k;
                    $params[$k] = $cid;
                }
                $sql .= " AND (`default_service_center_id` IS NULL OR `default_service_center_id` IN (" . implode(', ', $ph) . "))";
            }
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $scored = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $item = $this->hydrate($row);
            $score = 0.0;
            $matched = [];

            $nameLower        = $this->strLower($item->name);
            $descriptionLower = $this->strLower($item->description);
            $categoryLower    = $this->strLower($item->category);
            $keywordsLower    = $this->strLower($item->keywords ?? '');

            foreach ($tokens as $token) {
                $tokenMatched = false;

                // Match in Keywords hat die höchste Priorität
                if ($keywordsLower !== '' && str_contains($keywordsLower, $token)) {
                    $score += 4.0;
                    $tokenMatched = true;
                }

                // Match im Namen
                if (str_contains($nameLower, $token)) {
                    $score += 3.0;
                    $tokenMatched = true;
                }

                // Match in der Beschreibung
                if (str_contains($descriptionLower, $token)) {
                    $score += 1.5;
                    $tokenMatched = true;
                }

                // Match in der Kategorie
                if (str_contains($categoryLower, $token)) {
                    $score += 1.0;
                    $tokenMatched = true;
                }

                if ($tokenMatched) {
                    $matched[] = $token;
                }
            }

            if ($score > 0.0) {
                $scored[] = [
                    'item'             => $item,
                    'score'            => $score,
                    'matched_keywords' => array_values(array_unique($matched)),
                ];
            }
        }

        usort($scored, static function (array $a, array $b): int {
            if ($b['score'] === $a['score']) {
                return $a['item']->sortOrder <=> $b['item']->sortOrder;
            }
            return $b['score'] <=> $a['score'] ? -1 : 1;
        });

        return array_slice($scored, 0, $limit);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): ServiceCatalogItem
    {
        $schema = isset($row['form_schema']) && is_string($row['form_schema'])
            ? json_decode($row['form_schema'], true)
            : [];

        $templateType = isset($row['template_type']) && is_string($row['template_type']) && $row['template_type'] !== ''
            ? TicketType::tryFrom($row['template_type']) ?? TicketType::SERVICE_REQUEST
            : TicketType::SERVICE_REQUEST;

        $workflowDefinition = isset($row['workflow_definition']) && is_string($row['workflow_definition']) && trim($row['workflow_definition']) !== ''
            ? json_decode($row['workflow_definition'], true)
            : (isset($row['workflow_definition']) && is_array($row['workflow_definition']) ? $row['workflow_definition'] : null);

        $subtaskTemplates = isset($row['subtask_templates']) && is_string($row['subtask_templates']) && trim($row['subtask_templates']) !== ''
            ? json_decode($row['subtask_templates'], true)
            : (isset($row['subtask_templates']) && is_array($row['subtask_templates']) ? $row['subtask_templates'] : []);

        return new ServiceCatalogItem(
            id:                         (int) $row['id'],
            slug:                       (string) $row['slug'],
            name:                       (string) $row['name'],
            category:                   (string) $row['category'],
            description:                (string) $row['description'],
            formSchema:                 is_array($schema) ? array_values($schema) : [],
            defaultImpact:              Impact::from((string) $row['default_impact']),
            defaultUrgency:             Urgency::from((string) $row['default_urgency']),
            defaultPriority:            Priority::from((string) $row['default_priority']),
            requiresApproval:           (bool) $row['requires_approval'],
            isActive:                   (bool) $row['is_active'],
            createdAt:                  new DateTimeImmutable((string) $row['created_at'], $this->utc),
            updatedAt:                  new DateTimeImmutable((string) $row['updated_at'], $this->utc),
            templateType:               $templateType,
            defaultTitlePrefix:         isset($row['default_title_prefix']) && is_string($row['default_title_prefix']) ? $row['default_title_prefix'] : null,
            defaultDescriptionTemplate: isset($row['default_description_template']) && is_string($row['default_description_template']) ? $row['default_description_template'] : null,
            isPublic:                   isset($row['is_public']) ? (bool) $row['is_public'] : true,
            sortOrder:                  isset($row['sort_order']) ? (int) $row['sort_order'] : 100,
            defaultServiceCenterId:     isset($row['default_service_center_id']) ? (int) $row['default_service_center_id'] : null,
            keywords:                   isset($row['keywords']) && is_string($row['keywords']) ? $row['keywords'] : null,
            isCsatEnabled:              (bool) ($row['is_csat_enabled'] ?? false),
            workflowDefinition:         is_array($workflowDefinition) ? $workflowDefinition : null,
            defaultChangeCategory:      isset($row['default_change_category']) && is_string($row['default_change_category'])
                ? ChangeCategory::tryFrom($row['default_change_category'])
                : null,
            defaultTargetType:          isset($row['default_target_type']) && is_string($row['default_target_type'])
                ? ChangeTargetType::tryFrom($row['default_target_type'])
                : null,
            defaultDeploymentTypeId:    isset($row['default_deployment_type_id']) && $row['default_deployment_type_id'] !== null
                ? (int) $row['default_deployment_type_id']
                : null,
            defaultRiskLevel:           isset($row['default_risk_level']) && is_string($row['default_risk_level'])
                ? ChangeRiskLevel::tryFrom($row['default_risk_level'])
                : null,
            defaultRollbackTemplate:    isset($row['default_rollback_template']) && is_string($row['default_rollback_template'])
                ? $row['default_rollback_template']
                : null,
            defaultTestPlanTemplate:    isset($row['default_test_plan_template']) && is_string($row['default_test_plan_template'])
                ? $row['default_test_plan_template']
                : null,
            subtaskTemplates:           is_array($subtaskTemplates) ? $subtaskTemplates : [],
            isSlaEnabled:               isset($row['is_sla_enabled']) ? (bool) $row['is_sla_enabled'] : true,
            allowCoRequesters:          isset($row['allow_co_requesters']) ? (bool) $row['allow_co_requesters'] : true,
            allowOnBehalfOf:            isset($row['allow_on_behalf_of']) ? (bool) $row['allow_on_behalf_of'] : true,
            intakeAreaId:               isset($row['intake_area_id']) && $row['intake_area_id'] !== null && (int) $row['intake_area_id'] > 0
                ? (int) $row['intake_area_id']
                : null,
            intakeAreaName:             isset($row['intake_area_name']) && is_string($row['intake_area_name']) && trim($row['intake_area_name']) !== ''
                ? trim($row['intake_area_name'])
                : null,
        );
    }

    private function strLower(string $str): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($str) : strtolower($str);
    }

    private function strLen(string $str): int
    {
        return function_exists('mb_strlen') ? mb_strlen($str) : strlen($str);
    }
}
