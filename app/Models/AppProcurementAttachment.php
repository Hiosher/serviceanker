<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ProcurementDocumentCategory;
use DateTimeImmutable;

final readonly class AppProcurementAttachment
{
    public function __construct(
        public int $id,
        public int $procurementId,
        public ?int $gateInstanceId,
        public int $uploadedByUserId,
        public ProcurementDocumentCategory $documentCategory,
        public string $originalFilename,
        public string $storagePath,
        public string $mimeType,
        public int $fileSizeBytes,
        public string $sha256Hash,
        public ?string $extractedText,
        public string $extractionStatus,
        public DateTimeImmutable $createdAt,
        public ?string $uploadedByName = null,
        public ?string $gateTitle = null,
        public ?int $testCaseId = null,
        public ?int $procurementEmailId = null,
        public bool $isInternal = false,
    ) {}

    public function hasExtractedText(): bool
    {
        return $this->extractedText !== null && trim($this->extractedText) !== '';
    }
}

