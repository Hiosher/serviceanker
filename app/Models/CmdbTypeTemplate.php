<?php
declare(strict_types=1);

namespace App\Models;

use App\DTOs\CustomFieldDefinitionDto;
use App\Enums\CiType;
use DateTimeImmutable;

final readonly class CmdbTypeTemplate
{
    /**
     * @param list<CustomFieldDefinitionDto> $fields
     */
    public function __construct(
        public int $id,
        public CiType $ciType,
        public array $fields,
        public ?DateTimeImmutable $createdAt = null,
        public ?DateTimeImmutable $updatedAt = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $schemaRaw = $data['schema_definition'] ?? '[]';
        $schemaArray = is_string($schemaRaw)
            ? (json_decode($schemaRaw, true) ?: [])
            : (is_array($schemaRaw) ? $schemaRaw : []);

        $fields = [];
        if (is_array($schemaArray)) {
            foreach ($schemaArray as $item) {
                if (is_array($item)) {
                    $fields[] = CustomFieldDefinitionDto::fromArray($item);
                }
            }
        }

        $ciTypeStr = (string) ($data['ci_type'] ?? '');
        $ciType = CiType::tryFrom($ciTypeStr) ?? CiType::SERVER;

        return new self(
            id:        (int) ($data['id'] ?? 0),
            ciType:    $ciType,
            fields:    $fields,
            createdAt: !empty($data['created_at']) ? new DateTimeImmutable((string) $data['created_at']) : null,
            updatedAt: !empty($data['updated_at']) ? new DateTimeImmutable((string) $data['updated_at']) : null,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function toSchemaArray(): array
    {
        return array_map(fn(CustomFieldDefinitionDto $f) => $f->toArray(), $this->fields);
    }

    /**
     * @return array<string, CustomFieldDefinitionDto>
     */
    public function getFieldsMappedByKey(): array
    {
        $map = [];
        foreach ($this->fields as $field) {
            $map[$field->key] = $field;
        }
        return $map;
    }
}
