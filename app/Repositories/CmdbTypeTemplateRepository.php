<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\CustomFieldDefinitionDto;
use App\Enums\CiType;
use App\Models\CmdbTypeTemplate;
use PDO;

class CmdbTypeTemplateRepository
{
    public function __construct(
        private PDO $pdo,
    ) {}

    /**
     * @return array<string, CmdbTypeTemplate>
     */
    public function findAll(): array
    {
        $stmt = $this->pdo->query("
            SELECT `id`, `ci_type`, `schema_definition`, `created_at`, `updated_at`
            FROM `cmdb_type_templates`
            ORDER BY `id` ASC
        ");

        $templates = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $tpl = CmdbTypeTemplate::fromDatabaseRow($row);
            $templates[$tpl->ciType->value] = $tpl;
        }

        return $templates;
    }

    public function findByType(CiType $type): ?CmdbTypeTemplate
    {
        $stmt = $this->pdo->prepare("
            SELECT `id`, `ci_type`, `schema_definition`, `created_at`, `updated_at`
            FROM `cmdb_type_templates`
            WHERE `ci_type` = :ci_type
            LIMIT 1
        ");
        $stmt->execute([':ci_type' => $type->value]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? CmdbTypeTemplate::fromDatabaseRow($row) : null;
    }

    /**
     * @param list<CustomFieldDefinitionDto>|list<array<string, mixed>> $fields
     */
    public function upsert(CiType $type, array $fields): CmdbTypeTemplate
    {
        $normalizedFields = [];
        foreach ($fields as $field) {
            if ($field instanceof CustomFieldDefinitionDto) {
                $normalizedFields[] = $field->toArray();
            } elseif (is_array($field)) {
                $normalizedFields[] = CustomFieldDefinitionDto::fromArray($field)->toArray();
            }
        }

        $schemaJson = json_encode($normalizedFields, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $existing = $this->findByType($type);
        if ($existing !== null) {
            $stmt = $this->pdo->prepare("
                UPDATE `cmdb_type_templates`
                SET `schema_definition` = :schema_definition,
                    `updated_at` = UTC_TIMESTAMP()
                WHERE `ci_type` = :ci_type
            ");
            $stmt->execute([
                ':schema_definition' => $schemaJson,
                ':ci_type'           => $type->value,
            ]);
        } else {
            $stmt = $this->pdo->prepare("
                INSERT INTO `cmdb_type_templates`
                    (`ci_type`, `schema_definition`, `created_at`, `updated_at`)
                VALUES
                    (:ci_type, :schema_definition, UTC_TIMESTAMP(), UTC_TIMESTAMP())
            ");
            $stmt->execute([
                ':ci_type'           => $type->value,
                ':schema_definition' => $schemaJson,
            ]);
        }

        return $this->findByType($type) ?? new CmdbTypeTemplate(
            id: 0,
            ciType: $type,
            fields: array_map(fn($f) => CustomFieldDefinitionDto::fromArray($f), $normalizedFields),
        );
    }
}
