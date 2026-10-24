<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ExportFormat;
use App\Enums\ImportExportDomain;
use App\Enums\ImportExportType;

final readonly class SaveImportExportTemplateDto
{
    /**
     * @param list<FieldMappingItemDto> $fieldMappings
     * @param array<string, mixed>|null $filterCriteria
     */
    public function __construct(
        public ?int $id,
        public string $name,
        public ImportExportType $type,
        public ImportExportDomain $domain,
        public string $entityType,
        public ExportFormat $format,
        public ?string $matchingKey,
        public array $fieldMappings,
        public ?array $filterCriteria = null,
        public ?string $description = null,
        public ?int $createdBy = null
    ) {}
}
