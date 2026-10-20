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
        );
    }
}
