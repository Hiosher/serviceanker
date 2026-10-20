<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\IrmAssignmentType;
use App\Enums\IrmEntitlementStatus;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmRiskLevel;
use DateTimeImmutable;

final readonly class IrmUserEntitlement
{
    public function __construct(
        public int $id,
        public int $userId,
        public int $entitlementId,
        public IrmAssignmentType $assignmentType,
        public ?int $sourcePositionId,
        public ?int $ticketId,
        public IrmEntitlementStatus $status,
        public string $validFrom, // Y-m-d
        public ?string $validUntil, // Y-m-d
        public ?DateTimeImmutable $lastCertifiedAt,
        public ?int $lastCertifiedBy,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $userName = null,
        public ?string $userEmail = null,
        public ?string $entitlementName = null,
        public ?string $entitlementIdentifier = null,
        public ?int $ciId = null,
        public ?string $ciName = null,
        public ?IrmRiskLevel $riskLevel = null,
        public ?IrmProvisioningType $provisioningType = null,
        public ?string $sourcePositionName = null,
        public ?string $lastCertifiedByName = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $userName = null;
        if (!empty($data['user_first_name']) || !empty($data['user_last_name'])) {
            $userName = trim(($data['user_first_name'] ?? '') . ' ' . ($data['user_last_name'] ?? ''));
        } elseif (!empty($data['user_name'])) {
            $userName = (string) $data['user_name'];
        }

        $certByName = null;
        if (!empty($data['cert_first_name']) || !empty($data['cert_last_name'])) {
            $certByName = trim(($data['cert_first_name'] ?? '') . ' ' . ($data['cert_last_name'] ?? ''));
        }

        return new self(
            id: (int) $data['id'],
            userId: (int) $data['user_id'],
            entitlementId: (int) $data['entitlement_id'],
            assignmentType: IrmAssignmentType::from((string) ($data['assignment_type'] ?? 'position_based')),
            sourcePositionId: isset($data['source_position_id']) && $data['source_position_id'] !== null ? (int) $data['source_position_id'] : null,
            ticketId: isset($data['ticket_id']) && $data['ticket_id'] !== null ? (int) $data['ticket_id'] : null,
            status: IrmEntitlementStatus::from((string) ($data['status'] ?? 'pending_provisioning')),
            validFrom: (string) $data['valid_from'],
            validUntil: isset($data['valid_until']) && $data['valid_until'] !== null ? (string) $data['valid_until'] : null,
            lastCertifiedAt: !empty($data['last_certified_at']) ? new DateTimeImmutable((string) $data['last_certified_at']) : null,
            lastCertifiedBy: isset($data['last_certified_by']) && $data['last_certified_by'] !== null ? (int) $data['last_certified_by'] : null,
            createdAt: new DateTimeImmutable((string) $data['created_at']),
            updatedAt: new DateTimeImmutable((string) $data['updated_at']),
            userName: $userName,
            userEmail: isset($data['user_email']) && $data['user_email'] !== null ? (string) $data['user_email'] : null,
            entitlementName: isset($data['entitlement_name']) && $data['entitlement_name'] !== null ? (string) $data['entitlement_name'] : null,
            entitlementIdentifier: isset($data['entitlement_identifier']) && $data['entitlement_identifier'] !== null ? (string) $data['entitlement_identifier'] : null,
            ciId: isset($data['ci_id']) && $data['ci_id'] !== null ? (int) $data['ci_id'] : null,
            ciName: isset($data['ci_name']) && $data['ci_name'] !== null ? (string) $data['ci_name'] : null,
            riskLevel: !empty($data['risk_level']) ? IrmRiskLevel::from((string) $data['risk_level']) : null,
            provisioningType: !empty($data['provisioning_type']) ? IrmProvisioningType::from((string) $data['provisioning_type']) : null,
            sourcePositionName: isset($data['source_position_name']) && $data['source_position_name'] !== null ? (string) $data['source_position_name'] : null,
            lastCertifiedByName: $certByName,
        );
    }
}
