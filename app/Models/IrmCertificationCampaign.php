<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\IrmCampaignStatus;
use App\Enums\IrmCampaignType;
use DateTimeImmutable;

final readonly class IrmCertificationCampaign
{
    public function __construct(
        public int $id,
        public string $name,
        public int $ciId,
        public int $reviewerId,
        public string $deadline, // Y-m-d
        public IrmCampaignStatus $status,
        public DateTimeImmutable $createdAt,
        public ?string $ciName = null,
        public ?string $reviewerName = null,
        public int $totalItems = 0,
        public int $pendingItems = 0,
        public int $confirmedItems = 0,
        public int $revokedItems = 0,
        public IrmCampaignType $campaignType = IrmCampaignType::SOLL_SOLL,
        public ?int $targetSnapshotId = null,
        public ?string $targetSnapshotName = null,
        public int $unauthorizedCount = 0,
        public int $orphanCount = 0,
        public int $missingCount = 0,
        public int $conformCount = 0,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $reviewerName = null;
        if (!empty($data['reviewer_first_name']) || !empty($data['reviewer_last_name'])) {
            $reviewerName = trim(($data['reviewer_first_name'] ?? '') . ' ' . ($data['reviewer_last_name'] ?? ''));
        } elseif (!empty($data['reviewer_name'])) {
            $reviewerName = (string) $data['reviewer_name'];
        }

        $campaignType = !empty($data['campaign_type'])
            ? IrmCampaignType::tryFrom((string) $data['campaign_type']) ?? IrmCampaignType::SOLL_SOLL
            : IrmCampaignType::SOLL_SOLL;

        return new self(
            id: (int) $data['id'],
            name: (string) $data['name'],
            ciId: (int) $data['ci_id'],
            reviewerId: (int) $data['reviewer_id'],
            deadline: (string) $data['deadline'],
            status: IrmCampaignStatus::from((string) ($data['status'] ?? 'active')),
            createdAt: new DateTimeImmutable((string) $data['created_at']),
            ciName: isset($data['ci_name']) && $data['ci_name'] !== null ? (string) $data['ci_name'] : null,
            reviewerName: $reviewerName,
            totalItems: (int) ($data['total_items'] ?? 0),
            pendingItems: (int) ($data['pending_items'] ?? 0),
            confirmedItems: (int) ($data['confirmed_items'] ?? 0),
            revokedItems: (int) ($data['revoked_items'] ?? 0),
            campaignType: $campaignType,
            targetSnapshotId: isset($data['target_snapshot_id']) && $data['target_snapshot_id'] !== null ? (int) $data['target_snapshot_id'] : null,
            targetSnapshotName: isset($data['target_snapshot_name']) && $data['target_snapshot_name'] !== null ? (string) $data['target_snapshot_name'] : null,
            unauthorizedCount: (int) ($data['unauthorized_count'] ?? 0),
            orphanCount: (int) ($data['orphan_count'] ?? 0),
            missingCount: (int) ($data['missing_count'] ?? 0),
            conformCount: (int) ($data['conform_count'] ?? 0),
        );
    }
}
