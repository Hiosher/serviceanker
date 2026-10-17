<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class TicketAssetLink
{
    public function __construct(
        public int $id,
        public int $ticketId,
        public int $ciId,
        public string $ciNumber,
        public string $ciName,
        public string $ciType,
        public string $ciStatus,
        public string $impactType,
        public DateTimeImmutable $createdAt,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        return new self(
            id: (int) $data['id'],
            ticketId: (int) $data['ticket_id'],
            ciId: (int) $data['ci_id'],
            ciNumber: (string) ($data['ci_number'] ?? ''),
            ciName: (string) ($data['name'] ?? $data['ci_name'] ?? ''),
            ciType: (string) ($data['type'] ?? $data['ci_type'] ?? ''),
            ciStatus: (string) ($data['status'] ?? $data['ci_status'] ?? ''),
            impactType: (string) $data['impact_type'],
            createdAt: new DateTimeImmutable((string) $data['created_at']),
        );
    }
}
