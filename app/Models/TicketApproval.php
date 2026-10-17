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

        return new self(
            id: (int) $data['id'],
            ticketId: (int) $data['ticket_id'],
            stepNumber: (int) $data['step_number'],
            approverId: isset($data['approver_id']) && $data['approver_id'] !== null ? (int) $data['approver_id'] : null,
            approverName: $approverName,
            roleSlug: (string) $data['role_slug'],
            status: ApprovalStatus::from((string) $data['status']),
            comment: isset($data['comment']) && $data['comment'] !== null ? (string) $data['comment'] : null,
            decidedAt: !empty($data['decided_at']) ? new DateTimeImmutable((string) $data['decided_at']) : null,
            createdAt: new DateTimeImmutable((string) $data['created_at']),
        );
    }
}
