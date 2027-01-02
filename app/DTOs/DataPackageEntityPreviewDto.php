<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ImportExportDomain;

final readonly class DataPackageEntityPreviewDto
{
    /**
     * @param list<ImportRowPreviewDto> $sampleRows
     * @param list<string> $blockingErrors
     */
    public function __construct(
        public int $orderIndex,
        public ImportExportDomain $domain,
        public string $entityType,
        public string $entityLabel,
        public string $sourceFile,
        public ?string $matchingKey,
        public int $totalRows,
        public int $insertCount,
        public int $updateCount,
        public int $skipCount,
        public int $errorCount,
        public bool $authorized,
        public array $sampleRows,
        public array $blockingErrors = [],
    ) {}
}
