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
        $stmt = $this->pdo->prepare(
            'INSERT INTO app_procurement_blueprints
                (name, slug, description, icon, intake_form_schema_json, stages_definition_json, pdf_config_json, default_service_center_id, is_active, created_by_user_id, created_at, updated_at)
             VALUES
                (:name, :slug, :description, :icon, :intake_schema, :stages_def, :pdf_config, :sc_id, :is_active, :created_by, :created_at, :updated_at)'
        );

        $stmt->execute([
            ':name'          => $dto->name,
            ':slug'          => $dto->slug,
            ':description'   => $dto->description,
            ':icon'          => $dto->icon !== '' ? $dto->icon : 'layers',
            ':intake_schema' => json_encode($dto->intakeFormSchema, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':stages_def'    => json_encode($dto->stagesDefinition, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':pdf_config'    => json_encode($dto->pdfConfig, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':sc_id'         => $dto->defaultServiceCenterId,
            ':is_active'     => $dto->isActive ? 1 : 0,
            ':created_by'    => $createdByUserId,
            ':created_at'    => $nowStr,
            ':updated_at'    => $nowStr,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(SaveProcurementBlueprintDto $dto, string $nowStr): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE app_procurement_blueprints
             SET name = :name,
                 slug = :slug,
                 description = :description,
                 icon = :icon,
                 intake_form_schema_json = :intake_schema,
                 stages_definition_json = :stages_def,
                 pdf_config_json = :pdf_config,
                 default_service_center_id = :sc_id,
                 is_active = :is_active,
                 updated_at = :updated_at
             WHERE id = :id'
        );

        $stmt->execute([
            ':id'            => $dto->id,
            ':name'          => $dto->name,
            ':slug'          => $dto->slug,
            ':description'   => $dto->description,
            ':icon'          => $dto->icon !== '' ? $dto->icon : 'layers',
            ':intake_schema' => json_encode($dto->intakeFormSchema, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':stages_def'    => json_encode($dto->stagesDefinition, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':pdf_config'    => json_encode($dto->pdfConfig, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ':sc_id'         => $dto->defaultServiceCenterId,
            ':is_active'     => $dto->isActive ? 1 : 0,
            ':updated_at'    => $nowStr,
        ]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrate(array $row): AppProcurementBlueprint
    {
        $intakeDecoded = json_decode((string) ($row['intake_form_schema_json'] ?? '[]'), true);
        $stagesDecoded = json_decode((string) ($row['stages_definition_json'] ?? '[]'), true);
        $pdfDecoded    = json_decode((string) ($row['pdf_config_json'] ?? '{}'), true);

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
        );
    }
}

