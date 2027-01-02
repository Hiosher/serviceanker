<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ImportJobStatus;

final readonly class DataPackageExecutionResultDto
{
    /**
     * @param list<array{domain: string, entity_type: string, entity_label: string, job_id: int, total: int, inserted: int, updated: int, skipped: int, failed: int}> $entityResults
     */
    public function __construct(
        public ImportJobStatus $status,
        public int $totalEntities,
        public int $totalRows,
        public int $insertedCount,
        public int $updatedCount,
        public int $skippedCount,
        public int $failedCount,
        public array $entityResults,
        public string $message,
    ) {}
}
