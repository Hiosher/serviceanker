<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class GdprCleanupLog
{
    public function __construct(
        public int $id,
        public DateTimeImmutable $executedAt,
        public int $retentionDays,
        public int $usersAnonymized,
        public int $ticketsScrubbed,
        public int $commentsScrubbed,
        public int $attachmentsDeleted,
        public string $status,
        public ?string $details,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        return new self(
            id: (int) $data['id'],
            executedAt: new DateTimeImmutable((string) $data['executed_at']),
            retentionDays: (int) $data['retention_days'],
            usersAnonymized: (int) $data['users_anonymized'],
            ticketsScrubbed: (int) $data['tickets_scrubbed'],
            commentsScrubbed: (int) $data['comments_scrubbed'],
            attachmentsDeleted: (int) $data['attachments_deleted'],
            status: (string) $data['status'],
            details: isset($data['details']) && $data['details'] !== null ? (string) $data['details'] : null,
        );
    }
}
