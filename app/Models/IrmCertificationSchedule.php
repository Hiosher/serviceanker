<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\IrmCampaignType;
use App\Enums\IrmCertificationInterval;
use DateTimeImmutable;

final readonly class IrmCertificationSchedule
{
    public function __construct(
        public int $id,
        public int $ciId,
        public IrmCertificationInterval $intervalType,
        public IrmCampaignType $campaignType,
        public ?string $nextDueDate,
        public ?int $defaultReviewerId,
        public ?int $deadlineDaysOverride,
        public bool $autoStartOnFreshSnapshot,
        public ?DateTimeImmutable $lastCompletedAt,
        public ?int $lastCompletedCampaignId,
        public ?string $lastBlockerCode,
        public ?string $lastBlockerMessage,
        public ?int $updatedBy,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $defaultReviewerName = null,
        public ?string $updatedByName = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $reviewerName = null;
        if (!empty($data['reviewer_first_name']) || !empty($data['reviewer_last_name'])) {
            $reviewerName = trim(($data['reviewer_first_name'] ?? '') . ' ' . ($data['reviewer_last_name'] ?? ''));
        } elseif (!empty($data['default_reviewer_name'])) {
            $reviewerName = (string) $data['default_reviewer_name'];
        }

        $updatedByName = null;
        if (!empty($data['updated_by_first_name']) || !empty($data['updated_by_last_name'])) {
            $updatedByName = trim(($data['updated_by_first_name'] ?? '') . ' ' . ($data['updated_by_last_name'] ?? ''));
        } elseif (!empty($data['updated_by_name'])) {
            $updatedByName = (string) $data['updated_by_name'];
        }

        $interval = IrmCertificationInterval::tryFrom((string) ($data['interval_type'] ?? 'none'))
            ?? IrmCertificationInterval::NONE;
        $campaignType = IrmCampaignType::tryFrom((string) ($data['campaign_type'] ?? 'soll_soll'))
            ?? IrmCampaignType::SOLL_SOLL;

        $lastCompletedAt = !empty($data['last_completed_at'])
            ? new DateTimeImmutable((string) $data['last_completed_at'])
            : null;

        return new self(
            id:                       (int) $data['id'],
            ciId:                     (int) $data['ci_id'],
            intervalType:             $interval,
            campaignType:             $campaignType,
            nextDueDate:              isset($data['next_due_date']) && $data['next_due_date'] !== '' ? (string) $data['next_due_date'] : null,
            defaultReviewerId:        isset($data['default_reviewer_id']) && $data['default_reviewer_id'] !== null ? (int) $data['default_reviewer_id'] : null,
            deadlineDaysOverride:     isset($data['deadline_days_override']) && $data['deadline_days_override'] !== null ? (int) $data['deadline_days_override'] : null,
            autoStartOnFreshSnapshot: (bool) ($data['auto_start_on_fresh_snapshot'] ?? true),
            lastCompletedAt:          $lastCompletedAt,
            lastCompletedCampaignId:  isset($data['last_completed_campaign_id']) && $data['last_completed_campaign_id'] !== null ? (int) $data['last_completed_campaign_id'] : null,
            lastBlockerCode:          isset($data['last_blocker_code']) && $data['last_blocker_code'] !== '' ? (string) $data['last_blocker_code'] : null,
            lastBlockerMessage:       isset($data['last_blocker_message']) && $data['last_blocker_message'] !== '' ? (string) $data['last_blocker_message'] : null,
            updatedBy:                isset($data['updated_by']) && $data['updated_by'] !== null ? (int) $data['updated_by'] : null,
            createdAt:                new DateTimeImmutable((string) ($data['created_at'] ?? 'now')),
            updatedAt:                new DateTimeImmutable((string) ($data['updated_at'] ?? 'now')),
            defaultReviewerName:      $reviewerName,
            updatedByName:            $updatedByName,
        );
    }
}
