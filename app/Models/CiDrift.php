<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\CiDriftStatus;
use App\Enums\CiDriftType;
use DateTimeImmutable;

final readonly class CiDrift
{
    public function __construct(
        public int $id,
        public int $ciId,
        public string $ciNumber,
        public string $ciName,
        public ?int $baselineId,
        public ?string $baselineNumber,
        public ?int $changeId,
        public ?string $changeNumber,
        public CiDriftType $driftType,
        public string $fieldName,
        public ?string $expectedValue,
        public ?string $actualValue,
        public CiDriftStatus $status,
        public DateTimeImmutable $detectedAt,
        public ?int $resolvedBy,
        public ?string $resolvedByName,
        public ?DateTimeImmutable $resolvedAt,
        public ?string $resolutionNotes,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $resolvedByName = null;
        if (!empty($data['resolver_first_name']) || !empty($data['resolver_last_name'])) {
            $resolvedByName = trim(($data['resolver_first_name'] ?? '') . ' ' . ($data['resolver_last_name'] ?? ''));
        } elseif (!empty($data['resolved_by_name'])) {
            $resolvedByName = (string) $data['resolved_by_name'];
        }

        return new self(
            id:              (int) $data['id'],
            ciId:            (int) $data['ci_id'],
            ciNumber:        (string) ($data['ci_number'] ?? ''),
            ciName:          (string) ($data['ci_name'] ?? ''),
            baselineId:      isset($data['baseline_id']) ? (int) $data['baseline_id'] : null,
            baselineNumber:  isset($data['baseline_number']) ? (string) $data['baseline_number'] : null,
            changeId:        isset($data['change_id']) ? (int) $data['change_id'] : null,
            changeNumber:    isset($data['change_ticket_number']) ? (string) $data['change_ticket_number'] : null,
            driftType:       CiDriftType::from((string) $data['drift_type']),
            fieldName:       (string) $data['field_name'],
            expectedValue:   isset($data['expected_value']) ? (string) $data['expected_value'] : null,
            actualValue:     isset($data['actual_value']) ? (string) $data['actual_value'] : null,
            status:          CiDriftStatus::from((string) $data['status']),
            detectedAt:      new DateTimeImmutable((string) $data['detected_at']),
            resolvedBy:      isset($data['resolved_by']) ? (int) $data['resolved_by'] : null,
            resolvedByName:  $resolvedByName,
            resolvedAt:      !empty($data['resolved_at']) ? new DateTimeImmutable((string) $data['resolved_at']) : null,
            resolutionNotes: isset($data['resolution_notes']) ? (string) $data['resolution_notes'] : null,
        );
    }
}

