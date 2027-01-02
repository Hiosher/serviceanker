<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ImportMode;
use App\Enums\ImportTransactionMode;

final readonly class DataPackageExecutionRequestDto
{
    public function __construct(
        public string $stagingToken,
        public ImportMode $mode,
        public ImportTransactionMode $transactionMode,
        public int $userId,
        public string $ipAddress = '127.0.0.1',
        public string $userAgent = 'Web',
    ) {}
}
