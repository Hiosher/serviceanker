<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\CiBaselineStatus;
use DateTimeImmutable;

final readonly class CiBaseline
{
    public function __construct(
        public int $id,
        public string $baselineNumber,
        public string $name,
        public ?string $description,
        public ?int $serviceCiId,
        public ?string $serviceCiName,
        public CiBaselineStatus $status,
        public ?int $approvedBy,
        public ?string $approvedByName,
        public ?DateTimeImmutable $approvedAt,
        public int $createdBy,
        public string $createdByName,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public int $itemCount = 0,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $createdByName = trim(($data['creator_first_name'] ?? '') . ' ' . ($data['creator_last_name'] ?? ''));
        if ($createdByName === '') {
            $createdByName = (string) ($data['created_by_name'] ?? 'Unbekannt');
        }

        $approvedByName = null;
        if (!empty($data['approver_first_name']) || !empty($data['approver_last_name'])) {
            $approvedByName = trim(($data['approver_first_name'] ?? '') . ' ' . ($data['approver_last_name'] ?? ''));
        } elseif (!empty($data['approved_by_name'])) {
            $approvedByName = (string) $data['approved_by_name'];
        }

        return new self(
            id:              (int) $data['id'],
            baselineNumber:  (string) $data['baseline_number'],
            name:            (string) $data['name'],
            description:     isset($data['description']) ? (string) $data['description'] : null,
            serviceCiId:     isset($data['service_ci_id']) ? (int) $data['service_ci_id'] : null,
            serviceCiName:   isset($data['service_ci_name']) ? (string) $data['service_ci_name'] : null,
            status:          CiBaselineStatus::from((string) $data['status']),
            approvedBy:      isset($data['approved_by']) ? (int) $data['approved_by'] : null,
            approvedByName:  $approvedByName,
            approvedAt:      !empty($data['approved_at']) ? new DateTimeImmutable((string) $data['approved_at']) : null,
            createdBy:       (int) $data['created_by'],
            createdByName:   $createdByName,
            createdAt:       new DateTimeImmutable((string) $data['created_at']),
            updatedAt:       new DateTimeImmutable((string) $data['updated_at']),
            itemCount:       isset($data['item_count']) ? (int) $data['item_count'] : 0,
        );
    }
}

