<?php
declare(strict_types=1);

namespace App\DTOs\Contract;

use App\Enums\ContractDocumentCategory;

final readonly class UploadContractAttachmentDto
{
    public function __construct(
        public int $contractId,
        public int $uploadedByUserId,
        public ContractDocumentCategory $documentCategory,
        public ?string $description,
        public string $originalFilename,
        public string $tmpFilePath,
        public string $mimeType,
        public int $fileSizeBytes,
        public int $errorCode = UPLOAD_ERR_OK,
    ) {}
}
