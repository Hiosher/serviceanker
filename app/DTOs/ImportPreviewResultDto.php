<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ImportMode;
use App\Enums\ImportTransactionMode;

final readonly class ImportPreviewResultDto
{
    /**
     * @param list<ImportRowPreviewDto> $sampleRows
     * @param list<string> $fileHeaders
     */
    public function __construct(
        public string $stagingToken,
        public int $templateId,
        public string $templateName,
        public string $domain,
        public string $entityType,
        public string $filename,
        public int $totalRows,
        public int $insertCount,
        public int $updateCount,
        public int $skipCount,
        public int $errorCount,
        public array $sampleRows,
        public array $fileHeaders,
        public bool $canExecute,
        public ImportMode $mode,
        public ImportTransactionMode $transactionMode,
        public bool $isAdHoc = false
    ) {}
}
