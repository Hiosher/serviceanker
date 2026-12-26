<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ContractDocumentCategory;
use DateTimeImmutable;

final readonly class ContractAttachment
{
    public function __construct(
        public int $id,
        public int $contractId,
        public int $uploadedByUserId,
        public ContractDocumentCategory $documentCategory,
        public ?string $description,
        public string $originalFilename,
        public string $storedFilename,
        public string $mimeType,
        public int $fileSizeBytes,
        public string $sha256Hash,
        public DateTimeImmutable $createdAt,
        public ?string $uploadedByName = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $category = ContractDocumentCategory::tryFrom((string) ($data['document_category'] ?? 'other'))
            ?? ContractDocumentCategory::OTHER;

        return new self(
            id:               (int) $data['id'],
            contractId:       (int) $data['contract_id'],
            uploadedByUserId: (int) $data['uploaded_by_user_id'],
            documentCategory: $category,
            description:      isset($data['description']) && trim((string) $data['description']) !== '' ? (string) $data['description'] : null,
            originalFilename: (string) $data['original_filename'],
            storedFilename:   (string) $data['stored_filename'],
            mimeType:         (string) $data['mime_type'],
            fileSizeBytes:    (int) $data['file_size_bytes'],
            sha256Hash:       (string) $data['sha256_hash'],
            createdAt:        new DateTimeImmutable((string) ($data['created_at'] ?? 'now')),
            uploadedByName:   isset($data['uploaded_by_name']) && trim((string) $data['uploaded_by_name']) !== '' ? (string) $data['uploaded_by_name'] : null,
        );
    }

    public function formattedFileSize(): string
    {
        if ($this->fileSizeBytes < 1024) {
            return $this->fileSizeBytes . ' B';
        }
        if ($this->fileSizeBytes < 1_048_576) {
            return number_format($this->fileSizeBytes / 1024, 1, ',', '.') . ' KB';
        }
        return number_format($this->fileSizeBytes / 1_048_576, 2, ',', '.') . ' MB';
    }
}
