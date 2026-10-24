<?php
declare(strict_types=1);

namespace App\Models;

use App\DTOs\FieldMappingItemDto;
use App\Enums\ExportFormat;
use App\Enums\ImportExportDomain;
use App\Enums\ImportExportType;
use DateTimeImmutable;

final readonly class ImportExportTemplate
{
    /**
     * @param list<FieldMappingItemDto> $fieldMappings
     * @param array<string, mixed>|null $filterCriteria
     */
    public function __construct(
        public int $id,
        public string $name,
        public ImportExportType $type,
        public ImportExportDomain $domain,
        public string $entityType,
        public ExportFormat $format,
        public ?string $matchingKey,
        public array $fieldMappings,
        public ?array $filterCriteria,
        public ?string $description,
        public ?int $createdBy,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $createdByName = null
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $rawMappings = is_string($data['field_mappings'] ?? null)
            ? json_decode((string) $data['field_mappings'], true)
            : ($data['field_mappings'] ?? []);

        $fieldMappings = [];
        if (is_array($rawMappings)) {
            foreach ($rawMappings as $item) {
                if (is_array($item)) {
                    $fieldMappings[] = FieldMappingItemDto::fromArray($item);
                }
            }
        }

        $filterCriteria = null;
        if (isset($data['filter_criteria']) && $data['filter_criteria'] !== null) {
            $filterCriteria = is_string($data['filter_criteria'])
                ? json_decode((string) $data['filter_criteria'], true)
                : (is_array($data['filter_criteria']) ? $data['filter_criteria'] : null);
        }

        return new self(
            id: (int) $data['id'],
            name: (string) $data['name'],
            type: ImportExportType::from((string) $data['type']),
            domain: ImportExportDomain::from((string) $data['domain']),
            entityType: (string) $data['entity_type'],
            format: ExportFormat::tryFrom((string) $data['format']) ?? ExportFormat::CSV,
            matchingKey: isset($data['matching_key']) && trim((string) $data['matching_key']) !== '' ? (string) $data['matching_key'] : null,
            fieldMappings: $fieldMappings,
            filterCriteria: $filterCriteria,
            description: isset($data['description']) && trim((string) $data['description']) !== '' ? (string) $data['description'] : null,
            createdBy: isset($data['created_by']) && $data['created_by'] !== null ? (int) $data['created_by'] : null,
            createdAt: new DateTimeImmutable((string) $data['created_at']),
            updatedAt: new DateTimeImmutable((string) $data['updated_at']),
            createdByName: isset($data['created_by_name']) ? (string) $data['created_by_name'] : null
        );
    }
}
