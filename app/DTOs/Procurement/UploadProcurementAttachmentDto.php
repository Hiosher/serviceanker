<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

use App\Enums\ProcurementDocumentCategory;

final readonly class UploadProcurementAttachmentDto
{
    public function __construct(
        public int $procurementId,
        public ?int $gateInstanceId,
        public int $uploadedByUserId,
        public ProcurementDocumentCategory $documentCategory,
        public string $originalFilename,
        public string $tmpFilePath,
        public string $mimeType,
        public int $fileSizeBytes,
    ) {}
}

