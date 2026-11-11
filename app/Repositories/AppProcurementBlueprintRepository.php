<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\Procurement\SaveProcurementBlueprintDto;
use App\Models\AppProcurementBlueprint;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class AppProcurementBlueprintRepository
{
    private DateTimeZone $utc;

    public function __construct(private readonly PDO $pdo)
    {
        $this->utc = new DateTimeZone('UTC');
        try {
            if (!$this->pdo->inTransaction()) {
                $this->ensureCiTypeColumn();
                $this->ensureGovernanceSchemaColumn();
                $this->ensureNotificationRecipientsColumn();
                $this->ensureAllowedServiceCentersColumn();
            }
        } catch (\Throwable) {
            // Bei Mock-PDO oder Rechten ignorieren
        }
    }

    /**
     * @return list<AppProcurementBlueprint>
     */
    public function findAll(bool $onlyActive = false): array
    {
        $sql = 'SELECT b.*, sc.name AS service_center_name
                FROM app_procurement_blueprints b
                LEFT JOIN service_centers sc ON sc.id = b.default_service_center_id';
        if ($onlyActive) {
            $sql .= ' WHERE b.is_active = 1';
        }
        $sql .= ' ORDER BY b.name ASC';

        $stmt = $this->pdo->query($sql);
        if ($stmt === false) {
            return [];
        }

        $items = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $items[] = $this->hydrate($row);
        }
        return $items;
    }

    public function findById(int $id): ?AppProcurementBlueprint
    {
        $stmt = $this->pdo->prepare(
            'SELECT b.*, sc.name AS service_center_name
             FROM app_procurement_blueprints b
             LEFT JOIN service_centers sc ON sc.id = b.default_service_center_id
             WHERE b.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function findBySlug(string $slug): ?AppProcurementBlueprint
    {
        $stmt = $this->pdo->prepare(
            'SELECT b.*, sc.name AS service_center_name
             FROM app_procurement_blueprints b
             LEFT JOIN service_centers sc ON sc.id = b.default_service_center_id
             WHERE b.slug = :slug LIMIT 1'
        );
        $stmt->execute([':slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->hydrate($row) : null;
    }

    public function insert(SaveProcurementBlueprintDto $dto, ?int $createdByUserId, string $nowStr): int
    {
        $this->ensureCiTypeColumn();
        $this->ensureGovernanceSchemaColumn();
        $this->ensureNotificationRecipientsColumn();
        $this->ensureAllowedServiceCentersColumn();
        $this->ensureSlaColumns();
        $stmt = $this->pdo->prepare(
            'INSERT INTO app_procurement_blueprints
                (name, slug, description, icon, intake_form_schema_json, governance_form_schema_json, notification_recipients_json, stages_definition_json, pdf_config_json, default_service_center_id, allowed_service_center_ids_json, default_ci_type, target_completion_days, sla_profile_id, escalation_config, is_active, created_by_user_id, created_at, updated_at)
             VALUES
                (:name, :slug, :description, :icon, :intake_schema, :gov_schema, :notif_recipients, :stages_def, :pdf_config, :sc_id, :allowed_sc_ids, :default_ci_type, :target_days, :sla_profile_id, :esc_config, :is_active, :created_by, :created_at, :updated_at)'
        );

        $recipients = $dto->notificationRecipients !== [] ? $dto->notificationRecipients : $dto->completionRecipients;

        $stmt->execute([
            ':name'             => $dto->name,
            ':slug'             => $dto->slug,
            ':description'      => $dto->description,
            ':icon'             => $dto->icon !== '' ? $dto->icon : 'layers',
            ':intake_schema'    => json_encode($dto->intakeFormSchema, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':gov_schema'       => json_encode($dto->governanceFormSchema, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':notif_recipients' => json_encode($recipients, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':stages_def'       => json_encode($dto->stagesDefinition, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':pdf_config'       => json_encode($dto->pdfConfig, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':sc_id'            => $dto->defaultServiceCenterId,
            ':allowed_sc_ids'   => json_encode(array_values(array_unique(array_filter(array_map('intval', $dto->allowedServiceCenterIds), fn(int $id) => $id > 0))), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':default_ci_type'  => $dto->defaultCiType !== '' ? $dto->defaultCiType : 'software',
            ':target_days'      => $dto->targetCompletionDays,
            ':sla_profile_id'   => $dto->slaProfileId,
            ':esc_config'       => $dto->escalationConfig !== [] ? json_encode($dto->escalationConfig, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
            ':is_active'        => $dto->isActive ? 1 : 0,
            ':created_by'       => $createdByUserId,
            ':created_at'       => $nowStr,
            ':updated_at'       => $nowStr,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(SaveProcurementBlueprintDto $dto, string $nowStr): void
    {
        $this->ensureCiTypeColumn();
        $this->ensureGovernanceSchemaColumn();
        $this->ensureNotificationRecipientsColumn();
        $this->ensureAllowedServiceCentersColumn();
        $this->ensureSlaColumns();
        $stmt = $this->pdo->prepare(
            'UPDATE app_procurement_blueprints
             SET name = :name,
                 slug = :slug,
                 description = :description,
                 icon = :icon,
                 intake_form_schema_json = :intake_schema,
                 governance_form_schema_json = :gov_schema,
                 notification_recipients_json = :notif_recipients,
                 stages_definition_json = :stages_def,
                 pdf_config_json = :pdf_config,
                 default_service_center_id = :sc_id,
                 allowed_service_center_ids_json = :allowed_sc_ids,
                 default_ci_type = :default_ci_type,
                 target_completion_days = :target_days,
                 sla_profile_id = :sla_profile_id,
                 escalation_config = :esc_config,
                 is_active = :is_active,
                 updated_at = :updated_at
             WHERE id = :id'
        );

        $recipients = $dto->notificationRecipients !== [] ? $dto->notificationRecipients : $dto->completionRecipients;

        $stmt->execute([
            ':id'               => $dto->id,
            ':name'             => $dto->name,
            ':slug'             => $dto->slug,
            ':description'      => $dto->description,
            ':icon'             => $dto->icon !== '' ? $dto->icon : 'layers',
            ':intake_schema'    => json_encode($dto->intakeFormSchema, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':gov_schema'       => json_encode($dto->governanceFormSchema, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':notif_recipients' => json_encode($recipients, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':stages_def'       => json_encode($dto->stagesDefinition, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':pdf_config'       => json_encode($dto->pdfConfig, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':sc_id'            => $dto->defaultServiceCenterId,
            ':allowed_sc_ids'   => json_encode(array_values(array_unique(array_filter(array_map('intval', $dto->allowedServiceCenterIds), fn(int $id) => $id > 0))), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':default_ci_type'  => $dto->defaultCiType !== '' ? $dto->defaultCiType : 'software',
            ':target_days'      => $dto->targetCompletionDays,
            ':sla_profile_id'   => $dto->slaProfileId,
            ':esc_config'       => $dto->escalationConfig !== [] ? json_encode($dto->escalationConfig, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
            ':is_active'        => $dto->isActive ? 1 : 0,
            ':updated_at'       => $nowStr,
        ]);
    }

    private static bool $ciTypeColumnEnsured = false;
    private static bool $govColumnEnsured = false;
    private static bool $notifRecipientsColumnEnsured = false;
    private static bool $allowedServiceCentersColumnEnsured = false;
    private static bool $slaColumnsEnsured = false;

    public function ensureSlaColumns(): void
    {
        if (self::$slaColumnsEnsured) {
            return;
        }

        if ($this->pdo->inTransaction()) {
            return;
        }

        try {
            $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        } catch (\Throwable) {
            $driver = 'mysql';
        }

        try {
            if ($driver === 'pgsql') {
                $this->pdo->exec('ALTER TABLE "app_procurement_blueprints" ADD COLUMN IF NOT EXISTS "target_completion_days" INT NULL');
                $this->pdo->exec('ALTER TABLE "app_procurement_blueprints" ADD COLUMN IF NOT EXISTS "sla_profile_id" INT NULL');
                $this->pdo->exec('ALTER TABLE "app_procurement_blueprints" ADD COLUMN IF NOT EXISTS "escalation_config" TEXT NULL');
            } elseif ($driver === 'sqlsrv') {
                $this->pdo->exec("IF COL_LENGTH('app_procurement_blueprints', 'target_completion_days') IS NULL ALTER TABLE app_procurement_blueprints ADD target_completion_days INT NULL");
                $this->pdo->exec("IF COL_LENGTH('app_procurement_blueprints', 'sla_profile_id') IS NULL ALTER TABLE app_procurement_blueprints ADD sla_profile_id INT NULL");
                $this->pdo->exec("IF COL_LENGTH('app_procurement_blueprints', 'escalation_config') IS NULL ALTER TABLE app_procurement_blueprints ADD escalation_config NVARCHAR(MAX) NULL");
            } elseif ($driver === 'sqlite') {
                $this->pdo->exec("ALTER TABLE `app_procurement_blueprints` ADD COLUMN `target_completion_days` INT NULL");
                $this->pdo->exec("ALTER TABLE `app_procurement_blueprints` ADD COLUMN `sla_profile_id` INT NULL");
                $this->pdo->exec("ALTER TABLE `app_procurement_blueprints` ADD COLUMN `escalation_config` TEXT NULL");
            } else {
                $this->pdo->exec("ALTER TABLE `app_procurement_blueprints` ADD COLUMN `target_completion_days` INT UNSIGNED NULL");
                $this->pdo->exec("ALTER TABLE `app_procurement_blueprints` ADD COLUMN `sla_profile_id` INT UNSIGNED NULL");
                $this->pdo->exec("ALTER TABLE `app_procurement_blueprints` ADD COLUMN `escalation_config` LONGTEXT NULL");
            }
        } catch (\Throwable) {
            // Bereits vorhanden
        }

        self::$slaColumnsEnsured = true;
    }

    public function ensureAllowedServiceCentersColumn(): void
    {
        if (self::$allowedServiceCentersColumnEnsured) {
            return;
        }

        if ($this->pdo->inTransaction()) {
            return;
        }

        try {
            $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        } catch (\Throwable) {
            $driver = 'mysql';
        }

        try {
            if ($driver === 'pgsql') {
                $this->pdo->exec('ALTER TABLE "app_procurement_blueprints" ADD COLUMN IF NOT EXISTS "allowed_service_center_ids_json" TEXT NULL');
            } elseif ($driver === 'sqlsrv') {
                $this->pdo->exec("IF COL_LENGTH('app_procurement_blueprints', 'allowed_service_center_ids_json') IS NULL ALTER TABLE app_procurement_blueprints ADD allowed_service_center_ids_json NVARCHAR(MAX) NULL");
            } elseif ($driver === 'sqlite') {
                $this->pdo->exec("ALTER TABLE `app_procurement_blueprints` ADD COLUMN `allowed_service_center_ids_json` TEXT NULL");
            } else {
                $this->pdo->exec("ALTER TABLE `app_procurement_blueprints` ADD COLUMN `allowed_service_center_ids_json` LONGTEXT NULL");
            }
        } catch (\Throwable) {
            // Bereits vorhanden
        }

        self::$allowedServiceCentersColumnEnsured = true;
    }

    public function ensureNotificationRecipientsColumn(): void
    {
        if (self::$notifRecipientsColumnEnsured) {
            return;
        }

        if ($this->pdo->inTransaction()) {
            return;
        }

        try {
            $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        } catch (\Throwable) {
            $driver = 'mysql';
        }

        try {
            if ($driver === 'pgsql') {
                $this->pdo->exec('ALTER TABLE "app_procurement_blueprints" ADD COLUMN IF NOT EXISTS "notification_recipients_json" TEXT NULL');
            } elseif ($driver === 'sqlsrv') {
                $this->pdo->exec("IF COL_LENGTH('app_procurement_blueprints', 'notification_recipients_json') IS NULL ALTER TABLE app_procurement_blueprints ADD notification_recipients_json NVARCHAR(MAX) NULL");
            } elseif ($driver === 'sqlite') {
                $this->pdo->exec("ALTER TABLE `app_procurement_blueprints` ADD COLUMN `notification_recipients_json` TEXT NULL");
            } else {
                $this->pdo->exec("ALTER TABLE `app_procurement_blueprints` ADD COLUMN `notification_recipients_json` LONGTEXT NULL");
            }
        } catch (\Throwable) {
            // Bereits vorhanden
        }

        self::$notifRecipientsColumnEnsured = true;
    }

    public function ensureGovernanceSchemaColumn(): void
    {
        if (self::$govColumnEnsured) {
            return;
        }

        if ($this->pdo->inTransaction()) {
            return;
        }

        try {
            $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        } catch (\Throwable) {
            $driver = 'mysql';
        }

        try {
            if ($driver === 'pgsql') {
                $this->pdo->exec('ALTER TABLE "app_procurement_blueprints" ADD COLUMN IF NOT EXISTS "governance_form_schema_json" TEXT NULL');
            } elseif ($driver === 'sqlsrv') {
                $this->pdo->exec("IF COL_LENGTH('app_procurement_blueprints', 'governance_form_schema_json') IS NULL ALTER TABLE app_procurement_blueprints ADD governance_form_schema_json NVARCHAR(MAX) NULL");
            } elseif ($driver === 'sqlite') {
                $this->pdo->exec("ALTER TABLE `app_procurement_blueprints` ADD COLUMN `governance_form_schema_json` TEXT NULL");
            } else {
                $this->pdo->exec("ALTER TABLE `app_procurement_blueprints` ADD COLUMN `governance_form_schema_json` LONGTEXT NULL");
            }
        } catch (\Throwable) {
            // Bereits vorhanden
        }

        self::$govColumnEnsured = true;
    }

    public function ensureCiTypeColumn(): void
    {
        if (self::$ciTypeColumnEnsured) {
            return;
        }

        if ($this->pdo->inTransaction()) {
            return;
        }

        try {
            $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        } catch (\Throwable) {
            $driver = 'mysql';
        }

        try {
            if ($driver === 'pgsql') {
                $this->pdo->exec('ALTER TABLE "app_procurement_blueprints" ADD COLUMN IF NOT EXISTS "default_ci_type" VARCHAR(50) NOT NULL DEFAULT \'software\'');
            } elseif ($driver === 'sqlsrv') {
                $this->pdo->exec("IF COL_LENGTH('app_procurement_blueprints', 'default_ci_type') IS NULL ALTER TABLE app_procurement_blueprints ADD default_ci_type NVARCHAR(50) NOT NULL DEFAULT 'software'");
            } else {
                $this->pdo->exec("ALTER TABLE `app_procurement_blueprints` ADD COLUMN `default_ci_type` VARCHAR(50) NOT NULL DEFAULT 'software'");
            }
        } catch (\Throwable) {
            // Bereits vorhanden
        }

        self::$ciTypeColumnEnsured = true;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): AppProcurementBlueprint
    {
        $intakeDecoded = json_decode((string) ($row['intake_form_schema_json'] ?? '[]'), true);
        $govRaw        = $row['governance_form_schema_json'] ?? null;
        if ($govRaw === null) {
            $govSchema = \App\Services\AppProcurementBlueprintService::getDefaultGovernanceFormSchema();
        } else {
            $govDecoded = json_decode((string) $govRaw, true);
            $govSchema  = is_array($govDecoded) ? array_values($govDecoded) : [];
        }
        $stagesDecoded = json_decode((string) ($row['stages_definition_json'] ?? '[]'), true);
        $pdfDecoded    = json_decode((string) ($row['pdf_config_json'] ?? '{}'), true);
        $notifRaw      = $row['notification_recipients_json'] ?? null;
        $notifRecipients = [];
        if ($notifRaw !== null && $notifRaw !== '') {
            $notifDecoded = json_decode((string) $notifRaw, true);
            $notifRecipients = is_array($notifDecoded) ? array_values(array_filter($notifDecoded, fn($m) => is_string($m) && trim($m) !== '')) : [];
        }

        $allowedScRaw = $row['allowed_service_center_ids_json'] ?? null;
        $allowedScIds = [];
        if ($allowedScRaw !== null && $allowedScRaw !== '') {
            $allowedScDecoded = json_decode((string) $allowedScRaw, true);
            if (is_array($allowedScDecoded)) {
                $allowedScIds = array_values(array_unique(array_filter(array_map('intval', $allowedScDecoded), fn(int $id) => $id > 0)));
            }
        }

        $escRaw = $row['escalation_config'] ?? null;
        $escConfig = [];
        if ($escRaw !== null && $escRaw !== '') {
            $escDecoded = json_decode((string) $escRaw, true);
            $escConfig = is_array($escDecoded) ? $escDecoded : [];
        }

        return new AppProcurementBlueprint(
            id:                     (int) $row['id'],
            name:                   (string) $row['name'],
            slug:                   (string) $row['slug'],
            description:            isset($row['description']) && $row['description'] !== '' ? (string) $row['description'] : null,
            icon:                   (string) ($row['icon'] ?? 'layers'),
            intakeFormSchema:       is_array($intakeDecoded) ? array_values($intakeDecoded) : [],
            stagesDefinition:       is_array($stagesDecoded) ? array_values($stagesDecoded) : [],
            pdfConfig:              is_array($pdfDecoded) ? $pdfDecoded : [],
            defaultServiceCenterId: isset($row['default_service_center_id']) ? (int) $row['default_service_center_id'] : null,
            isActive:               ((int) ($row['is_active'] ?? 1)) === 1,
            createdByUserId:        isset($row['created_by_user_id']) ? (int) $row['created_by_user_id'] : null,
            createdAt:              new DateTimeImmutable((string) ($row['created_at'] ?? 'now'), $this->utc),
            updatedAt:              new DateTimeImmutable((string) ($row['updated_at'] ?? 'now'), $this->utc),
            serviceCenterName:      isset($row['service_center_name']) ? (string) $row['service_center_name'] : null,
            defaultCiType:          (string) ($row['default_ci_type'] ?? 'software'),
            governanceFormSchema:   $govSchema,
            notificationRecipients: $notifRecipients,
            allowedServiceCenterIds: $allowedScIds,
            targetCompletionDays:   isset($row['target_completion_days']) && $row['target_completion_days'] !== null ? (int) $row['target_completion_days'] : null,
            slaProfileId:           isset($row['sla_profile_id']) && $row['sla_profile_id'] !== null ? (int) $row['sla_profile_id'] : null,
            escalationConfig:       $escConfig,
        );
    }
}

