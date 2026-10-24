<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ImportMode;
use App\Enums\ImportTransactionMode;

final readonly class ImportExecutionRequestDto
{
    public function __construct(
        public string $stagingToken,
        public int $templateId,
        public ImportMode $mode,
        public ImportTransactionMode $transactionMode,
        public int $userId
    ) {}
}
