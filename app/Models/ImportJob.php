<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ImportJobStatus;
use App\Enums\ImportMode;
use App\Enums\ImportTransactionMode;
use DateTimeImmutable;

final readonly class ImportJob
{
    /**
     * @param array<string, mixed>|null $errorSummary
     */
    public function __construct(
        public int $id,
        public ?int $templateId,
        public string $domain,
        public string $entityType,
        public ImportMode $mode,
        public ImportTransactionMode $transactionMode,
        public ImportJobStatus $status,
        public string $sourceFilename,
        public string $storedFilepath,
        public string $fileHashSha256,
        public int $totalRows,
        public int $insertedRows,
        public int $updatedRows,
        public int $skippedRows,
        public int $failedRows,
        public ?array $errorSummary,
        public ?string $errorFilepath,
        public int $userId,
        public DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $completedAt,
        public ?string $userName = null,
        public ?string $templateName = null
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $errorSummary = null;
        if (isset($data['error_summary']) && $data['error_summary'] !== null) {
            $errorSummary = is_string($data['error_summary'])
                ? json_decode((string) $data['error_summary'], true)
                : (is_array($data['error_summary']) ? $data['error_summary'] : null);
        }

        return new self(
            id: (int) $data['id'],
            templateId: isset($data['template_id']) && $data['template_id'] !== null ? (int) $data['template_id'] : null,
            domain: (string) $data['domain'],
            entityType: (string) $data['entity_type'],
            mode: ImportMode::from((string) ($data['mode'] ?? 'upsert')),
            transactionMode: ImportTransactionMode::from((string) ($data['transaction_mode'] ?? 'rollback_on_error')),
            status: ImportJobStatus::from((string) ($data['status'] ?? 'previewed')),
            sourceFilename: (string) $data['source_filename'],
            storedFilepath: (string) $data['stored_filepath'],
            fileHashSha256: (string) $data['file_hash_sha256'],
            totalRows: (int) ($data['total_rows'] ?? 0),
            insertedRows: (int) ($data['inserted_rows'] ?? 0),
            updatedRows: (int) ($data['updated_rows'] ?? 0),
            skippedRows: (int) ($data['skipped_rows'] ?? 0),
            failedRows: (int) ($data['failed_rows'] ?? 0),
            errorSummary: $errorSummary,
            errorFilepath: isset($data['error_filepath']) && $data['error_filepath'] !== null ? (string) $data['error_filepath'] : null,
            userId: (int) $data['user_id'],
            createdAt: new DateTimeImmutable((string) $data['created_at']),
            completedAt: isset($data['completed_at']) && $data['completed_at'] !== null ? new DateTimeImmutable((string) $data['completed_at']) : null,
            userName: isset($data['user_name']) ? (string) $data['user_name'] : null,
            templateName: isset($data['template_name']) ? (string) $data['template_name'] : null
        );
    }
}
