<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ImportJobStatus;

final readonly class ImportExecutionResultDto
{
    public function __construct(
        public int $jobId,
        public ImportJobStatus $status,
        public int $totalRows,
        public int $insertedCount,
        public int $updatedCount,
        public int $skippedCount,
        public int $failedCount,
        public ?string $errorDownloadUrl = null,
        public ?string $message = null
    ) {}
}
