<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\IrmAssignmentType;
use App\Enums\IrmDecision;
use App\Enums\IrmRiskLevel;
use DateTimeImmutable;

final readonly class IrmCertificationItem
{
    public function __construct(
        public int $id,
        public int $campaignId,
        public int $userEntitlementId,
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
        }

        $decidedByName = null;
        if (!empty($data['decider_first_name']) || !empty($data['decider_last_name'])) {
            $decidedByName = trim(($data['decider_first_name'] ?? '') . ' ' . ($data['decider_last_name'] ?? ''));
        }

        return new self(
            id: (int) $data['id'],
            campaignId: (int) $data['campaign_id'],
            userEntitlementId: (int) $data['user_entitlement_id'],
            decision: IrmDecision::from((string) ($data['decision'] ?? 'pending')),
            comment: isset($data['comment']) && $data['comment'] !== null ? (string) $data['comment'] : null,
            decidedAt: !empty($data['decided_at']) ? new DateTimeImmutable((string) $data['decided_at']) : null,
            decidedBy: isset($data['decided_by']) && $data['decided_by'] !== null ? (int) $data['decided_by'] : null,
            decidedByName: $decidedByName,
            userId: isset($data['user_id']) ? (int) $data['user_id'] : null,
            userName: $userName,
            userEmail: isset($data['user_email']) && $data['user_email'] !== null ? (string) $data['user_email'] : null,
            entitlementName: isset($data['entitlement_name']) && $data['entitlement_name'] !== null ? (string) $data['entitlement_name'] : null,
            entitlementIdentifier: isset($data['entitlement_identifier']) && $data['entitlement_identifier'] !== null ? (string) $data['entitlement_identifier'] : null,
            assignmentType: !empty($data['assignment_type']) ? IrmAssignmentType::from((string) $data['assignment_type']) : null,
            sourcePositionName: isset($data['source_position_name']) && $data['source_position_name'] !== null ? (string) $data['source_position_name'] : null,
            riskLevel: !empty($data['risk_level']) ? IrmRiskLevel::from((string) $data['risk_level']) : null,
            validFrom: isset($data['valid_from']) ? (string) $data['valid_from'] : null,
            validUntil: isset($data['valid_until']) && $data['valid_until'] !== null ? (string) $data['valid_until'] : null,
        );
    }
}
