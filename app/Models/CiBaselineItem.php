<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class CiBaselineItem
{
    /**
     * @param array<string, mixed> $snapshotData
     */
    public function __construct(
        public int $id,
        public int $baselineId,
        public int $ciId,
        public string $ciNumber,
        public string $ciName,
        public string $ciType,
        public array $snapshotData,
        public DateTimeImmutable $createdAt,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $snapshot = [];
        if (!empty($data['snapshot_data'])) {
            $snapshot = is_string($data['snapshot_data'])
                ? (json_decode($data['snapshot_data'], true) ?: [])
                : (array) $data['snapshot_data'];
        }

        return new self(
            id:           (int) $data['id'],
            baselineId:   (int) $data['baseline_id'],
            ciId:         (int) $data['ci_id'],
            ciNumber:     (string) ($data['ci_number'] ?? ($snapshot['ci_number'] ?? '')),
            ciName:       (string) ($data['ci_name'] ?? ($snapshot['name'] ?? '')),
            ciType:       (string) ($data['ci_type'] ?? ($snapshot['type'] ?? '')),
            snapshotData: $snapshot,
            createdAt:    new DateTimeImmutable((string) $data['created_at']),
        );
    }
}

