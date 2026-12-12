<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ApprovalStatus;
use DateTimeImmutable;

final readonly class TicketApproval
{
    /**
     * @param list<TicketApprovalVote> $votes
     */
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
        public bool $isAdhoc = false,
        public ?string $title = null,
        public ?string $requestReason = null,
        public ?int $requestedByUserId = null,
        public ?string $requestedByName = null,
        public int $requiredApprovalsCount = 1,
        public int $approvedVotesCount = 0,
        public array $votes = [],
        public ?int $cancelledByUserId = null,
        public ?string $cancelledByName = null,
        public ?string $cancellationReason = null,
        public ?DateTimeImmutable $cancelledAt = null,
        public bool $confidentialAcknowledged = false,
        public bool $isOverride = false,
    ) {}

    public function hasUserVoted(int $userId): bool
    {
        foreach ($this->votes as $vote) {
            if ($vote->voterUserId === $userId) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param list<TicketApprovalVote> $votes
     */
    public function withVotes(array $votes): self
    {
        $approvedCount = 0;
        foreach ($votes as $v) {
            if ($v->decision === ApprovalStatus::APPROVED) {
                $approvedCount++;
            }
        }

        return new self(
            id:                       $this->id,
            ticketId:                 $this->ticketId,
            stepNumber:               $this->stepNumber,
            approverId:               $this->approverId,
            approverName:             $this->approverName,
            roleSlug:                 $this->roleSlug,
            status:                   $this->status,
            comment:                  $this->comment,
            decidedAt:                $this->decidedAt,
            createdAt:                $this->createdAt,
            approverSource:           $this->approverSource,
            deputyUserId:             $this->deputyUserId,
            deputyName:               $this->deputyName,
            decidedByUserId:          $this->decidedByUserId,
            decidedByName:            $this->decidedByName,
            positionId:               $this->positionId,
            positionName:             $this->positionName,
            customGroupId:            $this->customGroupId,
            customGroupName:          $this->customGroupName,
            ldapGroupName:            $this->ldapGroupName,
            isAdhoc:                  $this->isAdhoc,
            title:                    $this->title,
            requestReason:            $this->requestReason,
            requestedByUserId:        $this->requestedByUserId,
            requestedByName:          $this->requestedByName,
            requiredApprovalsCount:   $this->requiredApprovalsCount,
            approvedVotesCount:       $approvedCount,
            votes:                    $votes,
            cancelledByUserId:        $this->cancelledByUserId,
            cancelledByName:          $this->cancelledByName,
            cancellationReason:       $this->cancellationReason,
            cancelledAt:              $this->cancelledAt,
            confidentialAcknowledged: $this->confidentialAcknowledged,
            isOverride:               $this->isOverride,
        );
    }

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

        $requestedByName = null;
        if (!empty($data['requester_first_name']) || !empty($data['requester_last_name'])) {
            $requestedByName = trim(($data['requester_first_name'] ?? '') . ' ' . ($data['requester_last_name'] ?? ''));
        } elseif (!empty($data['requested_by_name'])) {
            $requestedByName = (string) $data['requested_by_name'];
        }

        $cancelledByName = null;
        if (!empty($data['canceller_first_name']) || !empty($data['canceller_last_name'])) {
            $cancelledByName = trim(($data['canceller_first_name'] ?? '') . ' ' . ($data['canceller_last_name'] ?? ''));
        } elseif (!empty($data['cancelled_by_name'])) {
            $cancelledByName = (string) $data['cancelled_by_name'];
        }

        $requiredCount = isset($data['required_approvals_count']) && is_numeric($data['required_approvals_count'])
            ? max(1, (int) $data['required_approvals_count'])
            : 1;

        return new self(
            id:                       (int) $data['id'],
            ticketId:                 (int) $data['ticket_id'],
            stepNumber:               (int) $data['step_number'],
            approverId:               isset($data['approver_id']) && $data['approver_id'] !== null ? (int) $data['approver_id'] : null,
            approverName:             $approverName,
            roleSlug:                 (string) ($data['role_slug'] ?? 'approver'),
            status:                   ApprovalStatus::from((string) $data['status']),
            comment:                  isset($data['comment']) && $data['comment'] !== null ? (string) $data['comment'] : null,
            decidedAt:                !empty($data['decided_at']) ? new DateTimeImmutable((string) $data['decided_at']) : null,
            createdAt:                new DateTimeImmutable((string) $data['created_at']),
            approverSource:           (string) ($data['approver_source'] ?? 'role'),
            deputyUserId:             isset($data['deputy_user_id']) && $data['deputy_user_id'] !== null ? (int) $data['deputy_user_id'] : null,
            deputyName:               $deputyName,
            decidedByUserId:          isset($data['decided_by_user_id']) && $data['decided_by_user_id'] !== null ? (int) $data['decided_by_user_id'] : null,
            decidedByName:            $decidedByName,
            positionId:               isset($data['position_id']) && $data['position_id'] !== null ? (int) $data['position_id'] : null,
            positionName:             isset($data['position_name']) && $data['position_name'] !== null ? (string) $data['position_name'] : null,
            customGroupId:            isset($data['custom_group_id']) && $data['custom_group_id'] !== null ? (int) $data['custom_group_id'] : null,
            customGroupName:          isset($data['custom_group_name']) && $data['custom_group_name'] !== null ? (string) $data['custom_group_name'] : null,
            ldapGroupName:            isset($data['ldap_group_name']) && $data['ldap_group_name'] !== null ? (string) $data['ldap_group_name'] : null,
            isAdhoc:                  !empty($data['is_adhoc']),
            title:                    isset($data['title']) && $data['title'] !== null ? (string) $data['title'] : null,
            requestReason:            isset($data['request_reason']) && $data['request_reason'] !== null ? (string) $data['request_reason'] : null,
            requestedByUserId:        isset($data['requested_by_user_id']) && $data['requested_by_user_id'] !== null ? (int) $data['requested_by_user_id'] : null,
            requestedByName:          $requestedByName,
            requiredApprovalsCount:   $requiredCount,
            approvedVotesCount:       isset($data['approved_votes_count']) ? (int) $data['approved_votes_count'] : 0,
            votes:                    [],
            cancelledByUserId:        isset($data['cancelled_by_user_id']) && $data['cancelled_by_user_id'] !== null ? (int) $data['cancelled_by_user_id'] : null,
            cancelledByName:          $cancelledByName,
            cancellationReason:       isset($data['cancellation_reason']) && $data['cancellation_reason'] !== null ? (string) $data['cancellation_reason'] : null,
            cancelledAt:              !empty($data['cancelled_at']) ? new DateTimeImmutable((string) $data['cancelled_at']) : null,
            confidentialAcknowledged: !empty($data['confidential_acknowledged']),
            isOverride:               !empty($data['is_override']),
        );
    }
}
