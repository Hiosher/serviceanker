<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ExportFormat;
use App\Enums\ImportExportDomain;

final readonly class QuickInspectResultDto
{
    /**
     * @param list<string> $headers
     * @param list<AutoMappingSuggestionDto> $suggestions
     * @param array<string, array{label: string, type: string, required: bool, is_identifier?: bool, options?: array}> $availableFields
     */
    public function __construct(
        public string $stagingToken,
        public ImportExportDomain $domain,
        public string $entityType,
        public string $entityLabel,
        public ExportFormat $format,
        public string $filename,
        public int $totalRows,
        public array $headers,
        public array $suggestions,
        public ?string $suggestedMatchingKey,
        public array $availableFields,
    ) {}
}
