<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\KedbStatus;
use DateTimeImmutable;

final readonly class KnownError
{
    public function __construct(
        public int $id,
        public string $kedbNumber,
        public ?int $problemTicketId,
        public ?string $problemTicketNumber,
        public string $title,
        public string $rootCause,
        public string $workaround,
        public KedbStatus $status,
        public int $createdBy,
        public ?string $authorName,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $authorName = null;
        if (!empty($data['first_name']) || !empty($data['last_name'])) {
            $authorName = trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''));
        } elseif (!empty($data['author_name'])) {
            $authorName = (string) $data['author_name'];
        }

        return new self(
            id: (int) $data['id'],
            kedbNumber: (string) $data['kedb_number'],
            problemTicketId: isset($data['problem_ticket_id']) && $data['problem_ticket_id'] !== null ? (int) $data['problem_ticket_id'] : null,
            problemTicketNumber: isset($data['problem_ticket_number']) && $data['problem_ticket_number'] !== null ? (string) $data['problem_ticket_number'] : null,
            title: (string) $data['title'],
            rootCause: (string) $data['root_cause'],
            workaround: (string) $data['workaround'],
            status: KedbStatus::from((string) $data['status']),
            createdBy: (int) $data['created_by'],
            authorName: $authorName,
            createdAt: new DateTimeImmutable((string) $data['created_at']),
            updatedAt: new DateTimeImmutable((string) $data['updated_at']),
        );
    }
}
