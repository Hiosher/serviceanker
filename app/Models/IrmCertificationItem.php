<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\IrmAssignmentType;
use App\Enums\IrmCampaignPhase;
use App\Enums\IrmDecision;
use App\Enums\IrmDeltaStatus;
use App\Enums\IrmRiskLevel;
use DateTimeImmutable;

final readonly class IrmCertificationItem
{
    public function __construct(
        public int $id,
        public int $campaignId,
        public ?int $userEntitlementId,
        public IrmDecision $decision,
        public ?string $comment,
        public ?DateTimeImmutable $decidedAt,
        public ?int $decidedBy,
        public ?string $decidedByName = null,
        public ?int $userId = null,
        public ?string $userName = null,
        public ?string $userEmail = null,
        public ?string $entitlementName = null,
        public ?string $entitlementIdentifier = null,
        public ?IrmAssignmentType $assignmentType = null,
        public ?string $sourcePositionName = null,
        public ?IrmRiskLevel $riskLevel = null,
        public ?string $validFrom = null,
        public ?string $validUntil = null,
        public IrmDeltaStatus $deltaStatus = IrmDeltaStatus::CONFORM,
        public ?int $snapshotItemId = null,
        public ?string $targetUserIdentifier = null,
        public ?string $targetEntitlementIdentifier = null,
        public ?string $targetAccountName = null,
        public ?int $entitlementId = null,
        public ?int $regularizedUserEntitlementId = null,
        public bool $isOverride = false,
        public IrmCampaignPhase $reviewPhase = IrmCampaignPhase::SOLL_SOLL,
        public bool $isAutoResolved = false,
        public bool $isCapturedInReview = false,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $userName = null;
        if (!empty($data['first_name']) || !empty($data['last_name'])) {
            $userName = trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''));
        } elseif (!empty($data['user_name'])) {
            $userName = (string) $data['user_name'];
        } elseif (!empty($data['target_account_name'])) {
            $userName = (string) $data['target_account_name'];
        } elseif (!empty($data['target_user_identifier'])) {
            $userName = (string) $data['target_user_identifier'];
        }

        $userEmail = isset($data['user_email']) && $data['user_email'] !== null ? (string) $data['user_email'] : null;
        if ($userEmail === null && !empty($data['target_user_identifier']) && str_contains((string) $data['target_user_identifier'], '@')) {
            $userEmail = (string) $data['target_user_identifier'];
        }

        $entitlementName = isset($data['entitlement_name']) && $data['entitlement_name'] !== null ? (string) $data['entitlement_name'] : null;
        if ($entitlementName === null && !empty($data['target_entitlement_identifier'])) {
            $entitlementName = (string) $data['target_entitlement_identifier'];
        }

        $entitlementIdentifier = isset($data['entitlement_identifier']) && $data['entitlement_identifier'] !== null ? (string) $data['entitlement_identifier'] : null;
        if ($entitlementIdentifier === null && !empty($data['target_entitlement_identifier'])) {
            $entitlementIdentifier = (string) $data['target_entitlement_identifier'];
        }

        $decidedByName = null;
        if (!empty($data['decider_first_name']) || !empty($data['decider_last_name'])) {
            $decidedByName = trim(($data['decider_first_name'] ?? '') . ' ' . ($data['decider_last_name'] ?? ''));
        }

        $deltaStatus = !empty($data['delta_status'])
            ? IrmDeltaStatus::tryFrom((string) $data['delta_status']) ?? IrmDeltaStatus::CONFORM
            : IrmDeltaStatus::CONFORM;

        $reviewPhase = !empty($data['review_phase'])
            ? IrmCampaignPhase::tryFrom((string) $data['review_phase']) ?? IrmCampaignPhase::SOLL_SOLL
            : IrmCampaignPhase::SOLL_SOLL;

        return new self(
            id: (int) $data['id'],
            campaignId: (int) $data['campaign_id'],
            userEntitlementId: isset($data['user_entitlement_id']) && $data['user_entitlement_id'] !== null ? (int) $data['user_entitlement_id'] : null,
            decision: IrmDecision::from((string) ($data['decision'] ?? 'pending')),
            comment: isset($data['comment']) && $data['comment'] !== null ? (string) $data['comment'] : null,
            decidedAt: !empty($data['decided_at']) ? new DateTimeImmutable((string) $data['decided_at']) : null,
            decidedBy: isset($data['decided_by']) && $data['decided_by'] !== null ? (int) $data['decided_by'] : null,
            decidedByName: $decidedByName,
            userId: isset($data['user_id']) && $data['user_id'] !== null ? (int) $data['user_id'] : null,
            userName: $userName,
            userEmail: $userEmail,
            entitlementName: $entitlementName,
            entitlementIdentifier: $entitlementIdentifier,
            assignmentType: !empty($data['assignment_type']) ? IrmAssignmentType::tryFrom((string) $data['assignment_type']) : null,
            sourcePositionName: isset($data['source_position_name']) && $data['source_position_name'] !== null ? (string) $data['source_position_name'] : null,
            riskLevel: !empty($data['risk_level']) ? IrmRiskLevel::tryFrom((string) $data['risk_level']) : null,
            validFrom: isset($data['valid_from']) ? (string) $data['valid_from'] : null,
            validUntil: isset($data['valid_until']) && $data['valid_until'] !== null ? (string) $data['valid_until'] : null,
            deltaStatus: $deltaStatus,
            snapshotItemId: isset($data['snapshot_item_id']) && $data['snapshot_item_id'] !== null ? (int) $data['snapshot_item_id'] : null,
            targetUserIdentifier: isset($data['target_user_identifier']) && $data['target_user_identifier'] !== null ? (string) $data['target_user_identifier'] : null,
            targetEntitlementIdentifier: isset($data['target_entitlement_identifier']) && $data['target_entitlement_identifier'] !== null ? (string) $data['target_entitlement_identifier'] : null,
            targetAccountName: isset($data['target_account_name']) && $data['target_account_name'] !== null ? (string) $data['target_account_name'] : null,
            entitlementId: isset($data['entitlement_id']) && $data['entitlement_id'] !== null ? (int) $data['entitlement_id'] : null,
            regularizedUserEntitlementId: isset($data['regularized_user_entitlement_id']) && $data['regularized_user_entitlement_id'] !== null ? (int) $data['regularized_user_entitlement_id'] : null,
            isOverride: !empty($data['is_override']),
            reviewPhase: $reviewPhase,
            isAutoResolved: !empty($data['is_auto_resolved']),
            isCapturedInReview: !empty($data['is_captured_in_review']),
        );
    }
}
