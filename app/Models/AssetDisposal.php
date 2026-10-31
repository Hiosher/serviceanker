<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class AssetDisposal
{
    public function __construct(
        public int $id,
        public int $ciItemId,
        public DateTimeImmutable $disposalDate,
        public string $disposalCompany,
        public string $securityLevel,
        public string $certificateNumber,
        public int $disposedByUserId,
        public DateTimeImmutable $createdAt,
        public ?string $ciName = null,
        public ?string $ciNumber = null,
        public ?string $disposedByName = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        return new self(
            id:                (int) $data['id'],
            ciItemId:          (int) $data['ci_item_id'],
            disposalDate:      new DateTimeImmutable((string) $data['disposal_date']),
            disposalCompany:   (string) $data['disposal_company'],
            securityLevel:     (string) ($data['security_level'] ?? 'H-5'),
            certificateNumber: (string) $data['certificate_number'],
            disposedByUserId:  (int) $data['disposed_by_user_id'],
            createdAt:         new DateTimeImmutable((string) ($data['created_at'] ?? 'now')),
            ciName:            isset($data['ci_name']) ? (string) $data['ci_name'] : null,
            ciNumber:          isset($data['ci_number']) ? (string) $data['ci_number'] : null,
            disposedByName:    isset($data['disposed_by_name']) ? (string) $data['disposed_by_name'] : null,
        );
    }
}

