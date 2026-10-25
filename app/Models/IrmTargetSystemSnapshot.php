<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class IrmTargetSystemSnapshot
{
    public function __construct(
        public int $id,
        public int $ciId,
        public ?int $importTemplateId,
        public string $name,
        public int $importedBy,
        public string $snapshotDate, // Y-m-d
        public string $filename,
        public int $totalRecords,
        public int $matchedUsersCount,
        public int $unmatchedUsersCount,
        public ?string $notes,
        public DateTimeImmutable $createdAt,
        public ?string $ciName = null,
        public ?string $templateName = null,
        public ?string $importedByName = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $importedByName = null;
        if (!empty($data['imported_by_first_name']) || !empty($data['imported_by_last_name'])) {
            $importedByName = trim(($data['imported_by_first_name'] ?? '') . ' ' . ($data['imported_by_last_name'] ?? ''));
        } elseif (!empty($data['imported_by_name'])) {
            $importedByName = (string) $data['imported_by_name'];
        }

        return new self(
            id: (int) $data['id'],
            ciId: (int) $data['ci_id'],
            importTemplateId: isset($data['import_template_id']) && $data['import_template_id'] !== null ? (int) $data['import_template_id'] : null,
            name: (string) $data['name'],
            importedBy: (int) $data['imported_by'],
            snapshotDate: (string) $data['snapshot_date'],
            filename: (string) $data['filename'],
            totalRecords: (int) ($data['total_records'] ?? 0),
            matchedUsersCount: (int) ($data['matched_users_count'] ?? 0),
            unmatchedUsersCount: (int) ($data['unmatched_users_count'] ?? 0),
            notes: isset($data['notes']) && $data['notes'] !== null ? (string) $data['notes'] : null,
            createdAt: new DateTimeImmutable((string) $data['created_at']),
            ciName: isset($data['ci_name']) && $data['ci_name'] !== null ? (string) $data['ci_name'] : null,
            templateName: isset($data['template_name']) && $data['template_name'] !== null ? (string) $data['template_name'] : null,
            importedByName: $importedByName,
        );
    }
}
