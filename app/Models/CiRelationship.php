<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\CiRelationType;
use DateTimeImmutable;

final readonly class CiRelationship
{
    public function __construct(
        public int $id,
        public int $parentCiId,
        public string $parentCiNumber,
        public string $parentCiName,
        public int $childCiId,
        public string $childCiNumber,
        public string $childCiName,
        public CiRelationType $relationType,
        public DateTimeImmutable $createdAt,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        return new self(
            id: (int) $data['id'],
            parentCiId: (int) $data['parent_ci_id'],
            parentCiNumber: (string) ($data['parent_ci_number'] ?? ''),
            parentCiName: (string) ($data['parent_ci_name'] ?? ''),
            childCiId: (int) $data['child_ci_id'],
            childCiNumber: (string) ($data['child_ci_number'] ?? ''),
            childCiName: (string) ($data['child_ci_name'] ?? ''),
            relationType: CiRelationType::from((string) $data['relation_type']),
            createdAt: new DateTimeImmutable((string) $data['created_at']),
        );
    }
}
