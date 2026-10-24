<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ImportMode;
use App\Enums\ImportTransactionMode;

final readonly class ImportPreviewRequestDto
{
    public function __construct(
        public int $templateId,
        public string $uploadedTmpPath,
        public string $originalFilename,
        public ImportMode $mode,
        public ImportTransactionMode $transactionMode,
        public int $userId
    ) {}
}
