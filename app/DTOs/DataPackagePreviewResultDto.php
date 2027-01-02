<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\DataPackageFormat;
use App\Enums\ImportMode;
use App\Enums\ImportTransactionMode;

final readonly class DataPackagePreviewResultDto
{
    /**
     * @param list<DataPackageEntityPreviewDto> $entities
     * @param array<string, mixed> $manifestMeta
     */
    public function __construct(
        public string $stagingToken,
        public string $filename,
        public DataPackageFormat $format,
        public array $manifestMeta,
        public int $totalEntities,
        public int $totalRows,
        public int $insertCount,
        public int $updateCount,
        public int $skipCount,
        public int $errorCount,
        public int $unauthorizedEntityCount,
        public array $entities,
        public bool $canExecute,
        public ImportMode $mode,
        public ImportTransactionMode $transactionMode,
    ) {}
}
