<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ApprovalStatus;
use DateTimeImmutable;

/**
 * Einzelstimme im Quorum-Protokoll einer Ticket-Genehmigung (F-077).
 */
final readonly class TicketApprovalVote
{
    public function __construct(
        public int $id,
        public int $approvalId,
        public int $voterUserId,
        public ?string $voterName,
        public ApprovalStatus $decision,
        public ?string $comment,
        public bool $isDeputyDecision,
        public ?string $deputyType,
        public DateTimeImmutable $decidedAt,
        public bool $isOverride = false,
    ) {}

    /**
     * @param array<string, mixed> $row
     */
    public static function fromDatabaseRow(array $row): self
    {
        $voterName = null;
        if (!empty($row['voter_first_name']) || !empty($row['voter_last_name'])) {
            $voterName = trim(($row['voter_first_name'] ?? '') . ' ' . ($row['voter_last_name'] ?? ''));
        } elseif (!empty($row['voter_name'])) {
            $voterName = (string) $row['voter_name'];
        }

        return new self(
            id:               (int) $row['id'],
            approvalId:       (int) $row['approval_id'],
            voterUserId:      (int) $row['voter_user_id'],
            voterName:        $voterName,
            decision:         ApprovalStatus::from((string) $row['decision']),
            comment:          isset($row['comment']) && $row['comment'] !== null ? (string) $row['comment'] : null,
            isDeputyDecision: !empty($row['is_deputy_decision']),
            deputyType:       isset($row['deputy_type']) && $row['deputy_type'] !== null ? (string) $row['deputy_type'] : null,
            decidedAt:        new DateTimeImmutable((string) $row['decided_at']),
            isOverride:       !empty($row['is_override']),
        );
    }
}
