<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class IrmTargetSystemSnapshotItem
{
    public function __construct(
        public int $id,
        public int $snapshotId,
        public string $rawUserIdentifier,
        public string $rawEntitlementIdentifier,
        public ?string $rawAccountName,
        public ?string $rawAccountStatus,
        public ?string $rawValidUntil,
        public ?int $matchedUserId,
        public ?int $matchedEntitlementId,
        public DateTimeImmutable $createdAt,
        public ?string $matchedUserName = null,
        public ?string $matchedUserEmail = null,
        public ?string $matchedEntitlementName = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $matchedUserName = null;
        if (!empty($data['first_name']) || !empty($data['last_name'])) {
            $matchedUserName = trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''));
        } elseif (!empty($data['user_name'])) {
            $matchedUserName = (string) $data['user_name'];
        }

        return new self(
            id: (int) $data['id'],
            snapshotId: (int) $data['snapshot_id'],
            rawUserIdentifier: (string) $data['raw_user_identifier'],
            rawEntitlementIdentifier: (string) $data['raw_entitlement_identifier'],
            rawAccountName: isset($data['raw_account_name']) && $data['raw_account_name'] !== null ? (string) $data['raw_account_name'] : null,
            rawAccountStatus: isset($data['raw_account_status']) && $data['raw_account_status'] !== null ? (string) $data['raw_account_status'] : null,
            rawValidUntil: isset($data['raw_valid_until']) && $data['raw_valid_until'] !== null ? (string) $data['raw_valid_until'] : null,
            matchedUserId: isset($data['matched_user_id']) && $data['matched_user_id'] !== null ? (int) $data['matched_user_id'] : null,
            matchedEntitlementId: isset($data['matched_entitlement_id']) && $data['matched_entitlement_id'] !== null ? (int) $data['matched_entitlement_id'] : null,
            createdAt: new DateTimeImmutable((string) $data['created_at']),
            matchedUserName: $matchedUserName,
            matchedUserEmail: isset($data['user_email']) && $data['user_email'] !== null ? (string) $data['user_email'] : null,
            matchedEntitlementName: isset($data['entitlement_name']) && $data['entitlement_name'] !== null ? (string) $data['entitlement_name'] : null,
        );
    }
}
