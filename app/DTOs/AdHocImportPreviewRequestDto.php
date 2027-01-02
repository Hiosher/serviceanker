<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ImportExportDomain;
use App\Enums\ImportMode;
use App\Enums\ImportTransactionMode;

final readonly class AdHocImportPreviewRequestDto
{
    /**
     * @param list<FieldMappingItemDto> $fieldMappings
     */
    public function __construct(
        public string $stagingToken,
        public ImportExportDomain $domain,
        public string $entityType,
        public ?string $matchingKey,
        public array $fieldMappings,
        public ImportMode $mode,
        public ImportTransactionMode $transactionMode,
        public int $userId,
        public bool $saveAsTemplate = false,
        public ?string $templateName = null,
        public ?string $templateDescription = null,
    ) {}
}
