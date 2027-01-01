<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\IrmProvisioningType;
use App\Enums\IrmQueueAction;
use App\Enums\IrmQueueStatus;
use DateTimeImmutable;

final readonly class IrmProvisioningQueueItem
{
    public function __construct(
        public int $id,
        public int $userEntitlementId,
        public IrmQueueAction $action,
        public IrmQueueStatus $status,
        public int $attempts,
        public ?string $errorMessage,
        public DateTimeImmutable $scheduledAt,
        public ?DateTimeImmutable $processedAt,
        public DateTimeImmutable $createdAt,
        public ?int $userId = null,
        public ?string $userName = null,
        public ?string $userEmail = null,
        public ?string $userLdapDn = null,
        public ?string $entitlementName = null,
        public ?string $entitlementIdentifier = null,
        public ?IrmProvisioningType $provisioningType = null,
        public ?string $provisioningTarget = null,
        public ?int $ciId = null,
        public ?string $ciName = null,
        public ?int $accessManagerId = null,
        public ?int $accessManagerPositionId = null,
        public ?int $provisioningConnectorId = null,
        public ?int $manualTicketId = null,
        public ?string $manualTicketNumber = null,
        public ?string $manualTicketStatus = null,
        public ?int $permissionGrantRequestId = null,
        public ?string $permissionGrantStatus = null,
        public ?int $requestedByUserId = null,
        public bool $forceManualTicket = false,
        public ?string $manualTicketReason = null,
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

        return new self(
            id: (int) $data['id'],
            userEntitlementId: (int) $data['user_entitlement_id'],
            action: IrmQueueAction::from((string) $data['action']),
            status: IrmQueueStatus::from((string) ($data['status'] ?? 'pending')),
            attempts: (int) ($data['attempts'] ?? 0),
            errorMessage: isset($data['error_message']) && $data['error_message'] !== null ? (string) $data['error_message'] : null,
            scheduledAt: new DateTimeImmutable((string) $data['scheduled_at']),
            processedAt: !empty($data['processed_at']) ? new DateTimeImmutable((string) $data['processed_at']) : null,
            createdAt: new DateTimeImmutable((string) $data['created_at']),
            userId: isset($data['user_id']) ? (int) $data['user_id'] : null,
            userName: $userName,
            userEmail: isset($data['user_email']) && $data['user_email'] !== null ? (string) $data['user_email'] : null,
            userLdapDn: isset($data['ldap_dn']) && $data['ldap_dn'] !== null ? (string) $data['ldap_dn'] : null,
            entitlementName: isset($data['entitlement_name']) && $data['entitlement_name'] !== null ? (string) $data['entitlement_name'] : null,
            entitlementIdentifier: isset($data['entitlement_identifier']) && $data['entitlement_identifier'] !== null ? (string) $data['entitlement_identifier'] : null,
            provisioningType: !empty($data['provisioning_type']) ? IrmProvisioningType::from((string) $data['provisioning_type']) : null,
            provisioningTarget: isset($data['provisioning_target']) && $data['provisioning_target'] !== null ? (string) $data['provisioning_target'] : null,
            ciId: isset($data['ci_id']) ? (int) $data['ci_id'] : null,
            ciName: isset($data['ci_name']) && $data['ci_name'] !== null ? (string) $data['ci_name'] : null,
            accessManagerId: isset($data['access_manager_id']) && $data['access_manager_id'] !== null ? (int) $data['access_manager_id'] : null,
            accessManagerPositionId: isset($data['access_manager_position_id']) && $data['access_manager_position_id'] !== null ? (int) $data['access_manager_position_id'] : null,
            provisioningConnectorId: isset($data['provisioning_connector_id']) && $data['provisioning_connector_id'] !== null && (int) $data['provisioning_connector_id'] > 0
                ? (int) $data['provisioning_connector_id']
                : null,
            manualTicketId: isset($data['manual_ticket_id']) && $data['manual_ticket_id'] !== null && (int) $data['manual_ticket_id'] > 0
                ? (int) $data['manual_ticket_id']
                : null,
            manualTicketNumber: isset($data['manual_ticket_number']) && $data['manual_ticket_number'] !== null ? (string) $data['manual_ticket_number'] : null,
            manualTicketStatus: isset($data['manual_ticket_status']) && $data['manual_ticket_status'] !== null ? (string) $data['manual_ticket_status'] : null,
            permissionGrantRequestId: isset($data['permission_grant_request_id']) && $data['permission_grant_request_id'] !== null && (int) $data['permission_grant_request_id'] > 0
                ? (int) $data['permission_grant_request_id']
                : null,
            permissionGrantStatus: isset($data['permission_grant_status']) && $data['permission_grant_status'] !== null && (string) $data['permission_grant_status'] !== ''
                ? (string) $data['permission_grant_status']
                : null,
            requestedByUserId: isset($data['requested_by_user_id']) && $data['requested_by_user_id'] !== null && (int) $data['requested_by_user_id'] > 0
                ? (int) $data['requested_by_user_id']
                : null,
            forceManualTicket: isset($data['force_manual_ticket']) && in_array($data['force_manual_ticket'], [true, 1, '1', 't', 'true'], true),
            manualTicketReason: isset($data['manual_ticket_reason']) && $data['manual_ticket_reason'] !== null && trim((string) $data['manual_ticket_reason']) !== ''
                ? trim((string) $data['manual_ticket_reason'])
                : null,
        );
    }
}
