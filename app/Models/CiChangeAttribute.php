<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class CiChangeAttribute
{
    public function __construct(
        public int $id,
        public int $changeId,
        public string $changeNumber,
        public int $ciId,
        public string $ciNumber,
        public string $ciName,
        public string $attributeKey,
        public string $plannedValue,
        public ?string $previousValue,
        public ?DateTimeImmutable $appliedAt,
        public DateTimeImmutable $createdAt,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        return new self(
            id:            (int) $data['id'],
            changeId:      (int) $data['change_id'],
            changeNumber:  (string) ($data['change_number'] ?? ''),
            ciId:          (int) $data['ci_id'],
            ciNumber:      (string) ($data['ci_number'] ?? ''),
            ciName:        (string) ($data['ci_name'] ?? ''),
            attributeKey:  (string) $data['attribute_key'],
            plannedValue:  (string) $data['planned_value'],
            previousValue: isset($data['previous_value']) ? (string) $data['previous_value'] : null,
            appliedAt:     !empty($data['applied_at']) ? new DateTimeImmutable((string) $data['applied_at']) : null,
            createdAt:     new DateTimeImmutable((string) $data['created_at']),
        );
    }
}

