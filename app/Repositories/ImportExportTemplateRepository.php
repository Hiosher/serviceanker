<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\SaveImportExportTemplateDto;
use App\Enums\ImportExportDomain;
use App\Enums\ImportExportType;
use App\Models\ImportExportTemplate;
use PDO;

final class ImportExportTemplateRepository
{
    public function __construct(
        private PDO $pdo
    ) {}

    public function findById(int $id): ?ImportExportTemplate
    {
        $stmt = $this->pdo->prepare("
            SELECT t.*, CONCAT(u.first_name, ' ', u.last_name) AS created_by_name
            FROM `import_export_templates` t
            LEFT JOIN `users` u ON t.created_by = u.id
            WHERE t.id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? ImportExportTemplate::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<ImportExportTemplate>
     */
    public function findAll(?ImportExportDomain $domain = null, ?ImportExportType $type = null): array
    {
        $sql = "
            SELECT t.*, CONCAT(u.first_name, ' ', u.last_name) AS created_by_name
            FROM `import_export_templates` t
            LEFT JOIN `users` u ON t.created_by = u.id
            WHERE 1=1
        ";
        $params = [];

        if ($domain !== null) {
            $sql .= " AND t.domain = :domain";
            $params[':domain'] = $domain->value;
        }

        if ($type !== null) {
            $sql .= " AND t.type = :type";
            $params[':type'] = $type->value;
        }

        $sql .= " ORDER BY t.domain ASC, t.name ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        $templates = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $templates[] = ImportExportTemplate::fromDatabaseRow($row);
        }

        return $templates;
    }

    public function insert(SaveImportExportTemplateDto $dto): int
    {
        $fieldMappingsJson = json_encode(
            array_map(static fn($m) => is_object($m) && method_exists($m, 'toArray') ? $m->toArray() : (array) $m, $dto->fieldMappings),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        );

        $filterCriteriaJson = $dto->filterCriteria !== null
            ? json_encode($dto->filterCriteria, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
            : null;

        $stmt = $this->pdo->prepare("
            INSERT INTO `import_export_templates` (
                `name`, `type`, `domain`, `entity_type`, `format`, `matching_key`,
                `field_mappings`, `filter_criteria`, `description`, `created_by`
            ) VALUES (
                :name, :type, :domain, :entity_type, :format, :matching_key,
                :field_mappings, :filter_criteria, :description, :created_by
            )
        ");

        $stmt->execute([
            ':name'            => $dto->name,
            ':type'            => $dto->type->value,
            ':domain'          => $dto->domain->value,
            ':entity_type'     => $dto->entityType,
            ':format'          => $dto->format->value,
            ':matching_key'    => $dto->matchingKey,
            ':field_mappings'  => $fieldMappingsJson,
            ':filter_criteria' => $filterCriteriaJson,
            ':description'     => $dto->description,
            ':created_by'      => $dto->createdBy,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(SaveImportExportTemplateDto $dto): void
    {
        if ($dto->id === null) {
            return;
        }

        $fieldMappingsJson = json_encode(
            array_map(static fn($m) => is_object($m) && method_exists($m, 'toArray') ? $m->toArray() : (array) $m, $dto->fieldMappings),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        );

        $filterCriteriaJson = $dto->filterCriteria !== null
            ? json_encode($dto->filterCriteria, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
            : null;

        $stmt = $this->pdo->prepare("
            UPDATE `import_export_templates` SET
                `name` = :name,
                `type` = :type,
                `domain` = :domain,
                `entity_type` = :entity_type,
                `format` = :format,
                `matching_key` = :matching_key,
                `field_mappings` = :field_mappings,
                `filter_criteria` = :filter_criteria,
                `description` = :description
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':id'              => $dto->id,
            ':name'            => $dto->name,
            ':type'            => $dto->type->value,
            ':domain'          => $dto->domain->value,
            ':entity_type'     => $dto->entityType,
            ':format'          => $dto->format->value,
            ':matching_key'    => $dto->matchingKey,
            ':field_mappings'  => $fieldMappingsJson,
            ':filter_criteria' => $filterCriteriaJson,
            ':description'     => $dto->description,
        ]);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM `import_export_templates` WHERE `id` = :id");
        return $stmt->execute([':id' => $id]);
    }
}
