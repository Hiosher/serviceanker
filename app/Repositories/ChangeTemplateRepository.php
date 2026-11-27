<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Enums\ChangeCategory;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\Impact;
use App\Enums\Urgency;
use App\Models\ChangeTemplate;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Persistenz-Repository für eigenständige Change-Vorlagen (`change_templates`, F-071).
 */
class ChangeTemplateRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    /**
     * @return list<ChangeTemplate>
     */
    public function findAll(bool $onlyActive = false, bool $onlyPublic = false): array
    {
        $sql = "
            SELECT ct.*, dt.`name` AS deployment_type_name
            FROM `change_templates` ct
            LEFT JOIN `change_deployment_types` dt ON dt.`id` = ct.`default_deployment_type_id`
            WHERE 1=1
        ";
        if ($onlyActive) {
            $sql .= " AND ct.`is_active` = 1";
        }
        if ($onlyPublic) {
            $sql .= " AND ct.`is_public` = 1";
        }
        $sql .= " ORDER BY ct.`category` ASC, ct.`name` ASC";

        $stmt = $this->pdo->query($sql);
        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrate($row);
        }

        return $items;
    }

    public function findById(int $id): ?ChangeTemplate
    {
        $stmt = $this->pdo->prepare("
            SELECT ct.*, dt.`name` AS deployment_type_name
            FROM `change_templates` ct
            LEFT JOIN `change_deployment_types` dt ON dt.`id` = ct.`default_deployment_type_id`
            WHERE ct.`id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function findBySlug(string $slug): ?ChangeTemplate
    {
        $stmt = $this->pdo->prepare("
            SELECT ct.*, dt.`name` AS deployment_type_name
            FROM `change_templates` ct
            LEFT JOIN `change_deployment_types` dt ON dt.`id` = ct.`default_deployment_type_id`
            WHERE ct.`slug` = :slug
            LIMIT 1
        ");
        $stmt->execute([':slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function insert(ChangeTemplate $template): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO `change_templates` (
                `name`, `slug`, `category`, `description`, `form_schema`, `workflow_definition`,
                `requires_approval`, `default_change_category`, `default_target_type`,
                `default_deployment_type_id`, `default_risk_level`, `default_impact`, `default_urgency`,
                `default_rollback_template`, `default_test_plan_template`,
                `is_public`, `is_active`, `created_at`, `updated_at`
            ) VALUES (
                :name, :slug, :category, :description, :form_schema, :workflow_definition,
                :requires_approval, :default_change_category, :default_target_type,
                :default_deployment_type_id, :default_risk_level, :default_impact, :default_urgency,
                :default_rollback_template, :default_test_plan_template,
                :is_public, :is_active, :created_at, :updated_at
            )
        ");

        $stmt->execute([
            ':name'                       => $template->name,
            ':slug'                       => $template->slug,
            ':category'                   => $template->category,
            ':description'                => $template->description,
            ':form_schema'                => json_encode($template->formSchema, JSON_UNESCAPED_UNICODE),
            ':workflow_definition'        => json_encode($template->workflowDefinition, JSON_UNESCAPED_UNICODE),
            ':requires_approval'          => $template->requiresApproval ? 1 : 0,
            ':default_change_category'    => $template->defaultChangeCategory->value,
            ':default_target_type'        => $template->defaultTargetType->value,
            ':default_deployment_type_id' => $template->defaultDeploymentTypeId,
            ':default_risk_level'         => $template->defaultRiskLevel->value,
            ':default_impact'             => $template->defaultImpact->value,
            ':default_urgency'            => $template->defaultUrgency->value,
            ':default_rollback_template'  => $template->defaultRollbackTemplate,
            ':default_test_plan_template' => $template->defaultTestPlanTemplate,
            ':is_public'                  => $template->isPublic ? 1 : 0,
            ':is_active'                  => $template->isActive ? 1 : 0,
            ':created_at'                 => $template->createdAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
            ':updated_at'                 => $template->updatedAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(ChangeTemplate $template): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `change_templates`
            SET `name` = :name,
                `slug` = :slug,
                `category` = :category,
                `description` = :description,
                `form_schema` = :form_schema,
                `workflow_definition` = :workflow_definition,
                `requires_approval` = :requires_approval,
                `default_change_category` = :default_change_category,
                `default_target_type` = :default_target_type,
                `default_deployment_type_id` = :default_deployment_type_id,
                `default_risk_level` = :default_risk_level,
                `default_impact` = :default_impact,
                `default_urgency` = :default_urgency,
                `default_rollback_template` = :default_rollback_template,
                `default_test_plan_template` = :default_test_plan_template,
                `is_public` = :is_public,
                `is_active` = :is_active,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':id'                         => $template->id,
            ':name'                       => $template->name,
            ':slug'                       => $template->slug,
            ':category'                   => $template->category,
            ':description'                => $template->description,
            ':form_schema'                => json_encode($template->formSchema, JSON_UNESCAPED_UNICODE),
            ':workflow_definition'        => json_encode($template->workflowDefinition, JSON_UNESCAPED_UNICODE),
            ':requires_approval'          => $template->requiresApproval ? 1 : 0,
            ':default_change_category'    => $template->defaultChangeCategory->value,
            ':default_target_type'        => $template->defaultTargetType->value,
            ':default_deployment_type_id' => $template->defaultDeploymentTypeId,
            ':default_risk_level'         => $template->defaultRiskLevel->value,
            ':default_impact'             => $template->defaultImpact->value,
            ':default_urgency'            => $template->defaultUrgency->value,
            ':default_rollback_template'  => $template->defaultRollbackTemplate,
            ':default_test_plan_template' => $template->defaultTestPlanTemplate,
            ':is_public'                  => $template->isPublic ? 1 : 0,
            ':is_active'                  => $template->isActive ? 1 : 0,
            ':updated_at'                 => $template->updatedAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    public function setActive(int $id, bool $active, DateTimeImmutable $now): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `change_templates`
            SET `is_active` = :active, `updated_at` = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            ':id'         => $id,
            ':active'     => $active ? 1 : 0,
            ':updated_at' => $now->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare("DELETE FROM `change_templates` WHERE `id` = :id");
        $stmt->execute([':id' => $id]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): ChangeTemplate
    {
        $formSchema = [];
        if (!empty($row['form_schema'])) {
            $decoded = is_string($row['form_schema']) ? json_decode($row['form_schema'], true) : $row['form_schema'];
            if (is_array($decoded)) {
                $formSchema = array_values($decoded);
            }
        }

        $workflowDef = [];
        if (!empty($row['workflow_definition'])) {
            $decoded = is_string($row['workflow_definition']) ? json_decode($row['workflow_definition'], true) : $row['workflow_definition'];
            if (is_array($decoded)) {
                $workflowDef = array_values($decoded);
            }
        }

        return new ChangeTemplate(
            id:                        (int) $row['id'],
            name:                      (string) $row['name'],
            slug:                      (string) $row['slug'],
            category:                  (string) ($row['category'] ?? 'Allgemein'),
            description:               isset($row['description']) && $row['description'] !== '' ? (string) $row['description'] : null,
            formSchema:                $formSchema,
            workflowDefinition:        $workflowDef,
            requiresApproval:          !empty($row['requires_approval']),
            defaultChangeCategory:     ChangeCategory::tryFrom((string) ($row['default_change_category'] ?? 'update')) ?? ChangeCategory::UPDATE,
            defaultTargetType:         ChangeTargetType::tryFrom((string) ($row['default_target_type'] ?? 'cmdb_assets')) ?? ChangeTargetType::CMDB_ASSETS,
            defaultDeploymentTypeId:   isset($row['default_deployment_type_id']) && $row['default_deployment_type_id'] !== null ? (int) $row['default_deployment_type_id'] : null,
            defaultRiskLevel:          ChangeRiskLevel::tryFrom((string) ($row['default_risk_level'] ?? 'medium')) ?? ChangeRiskLevel::MEDIUM,
            defaultImpact:             Impact::tryFrom((string) ($row['default_impact'] ?? 'medium')) ?? Impact::MEDIUM,
            defaultUrgency:            Urgency::tryFrom((string) ($row['default_urgency'] ?? 'medium')) ?? Urgency::MEDIUM,
            defaultRollbackTemplate:   isset($row['default_rollback_template']) && $row['default_rollback_template'] !== '' ? (string) $row['default_rollback_template'] : null,
            defaultTestPlanTemplate:   isset($row['default_test_plan_template']) && $row['default_test_plan_template'] !== '' ? (string) $row['default_test_plan_template'] : null,
            isPublic:                  !empty($row['is_public']),
            isActive:                  !empty($row['is_active']),
            createdAt:                 new DateTimeImmutable((string) $row['created_at'], $this->utc),
            updatedAt:                 new DateTimeImmutable((string) $row['updated_at'], $this->utc),
            defaultDeploymentTypeName: isset($row['deployment_type_name']) && $row['deployment_type_name'] !== '' ? (string) $row['deployment_type_name'] : null,
        );
    }
}
