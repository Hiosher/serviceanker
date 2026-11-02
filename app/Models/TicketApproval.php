<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ApprovalStatus;
use DateTimeImmutable;

final readonly class TicketApproval
{
    public function __construct(
        public int $id,
        public int $ticketId,
        public int $stepNumber,
        public ?int $approverId,
        public ?string $approverName,
        public string $roleSlug,
        public ApprovalStatus $status,
        public ?string $comment,
        public ?DateTimeImmutable $decidedAt,
        public DateTimeImmutable $createdAt,
        public string $approverSource = 'role',
        public ?int $deputyUserId = null,
        public ?string $deputyName = null,
        public ?int $decidedByUserId = null,
        public ?string $decidedByName = null,
        public ?int $positionId = null,
        public ?string $positionName = null,
        public ?int $customGroupId = null,
        public ?string $customGroupName = null,
        public ?string $ldapGroupName = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $approverName = null;
        if (!empty($data['first_name']) || !empty($data['last_name'])) {
            $approverName = trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''));
        } elseif (!empty($data['approver_name'])) {
            $approverName = (string) $data['approver_name'];
        }

        $deputyName = null;
        if (!empty($data['deputy_first_name']) || !empty($data['deputy_last_name'])) {
            $deputyName = trim(($data['deputy_first_name'] ?? '') . ' ' . ($data['deputy_last_name'] ?? ''));
        } elseif (!empty($data['deputy_name'])) {
            $deputyName = (string) $data['deputy_name'];
        }

        $decidedByName = null;
        if (!empty($data['decider_first_name']) || !empty($data['decider_last_name'])) {
            $decidedByName = trim(($data['decider_first_name'] ?? '') . ' ' . ($data['decider_last_name'] ?? ''));
        } elseif (!empty($data['decided_by_name'])) {
            $decidedByName = (string) $data['decided_by_name'];
        }

        return new self(
            id:              (int) $data['id'],
            ticketId:        (int) $data['ticket_id'],
            stepNumber:      (int) $data['step_number'],
            approverId:      isset($data['approver_id']) && $data['approver_id'] !== null ? (int) $data['approver_id'] : null,
            approverName:    $approverName,
            roleSlug:        (string) ($data['role_slug'] ?? 'approver'),
            status:          ApprovalStatus::from((string) $data['status']),
            comment:         isset($data['comment']) && $data['comment'] !== null ? (string) $data['comment'] : null,
            decidedAt:       !empty($data['decided_at']) ? new DateTimeImmutable((string) $data['decided_at']) : null,
            createdAt:       new DateTimeImmutable((string) $data['created_at']),
            approverSource:  (string) ($data['approver_source'] ?? 'role'),
            deputyUserId:    isset($data['deputy_user_id']) && $data['deputy_user_id'] !== null ? (int) $data['deputy_user_id'] : null,
            deputyName:      $deputyName,
            decidedByUserId: isset($data['decided_by_user_id']) && $data['decided_by_user_id'] !== null ? (int) $data['decided_by_user_id'] : null,
            decidedByName:   $decidedByName,
            positionId:      isset($data['position_id']) && $data['position_id'] !== null ? (int) $data['position_id'] : null,
            positionName:    isset($data['position_name']) && $data['position_name'] !== null ? (string) $data['position_name'] : null,
            customGroupId:   isset($data['custom_group_id']) && $data['custom_group_id'] !== null ? (int) $data['custom_group_id'] : null,
            customGroupName: isset($data['custom_group_name']) && $data['custom_group_name'] !== null ? (string) $data['custom_group_name'] : null,
            ldapGroupName:   isset($data['ldap_group_name']) && $data['ldap_group_name'] !== null ? (string) $data['ldap_group_name'] : null,
        );
    }
}
