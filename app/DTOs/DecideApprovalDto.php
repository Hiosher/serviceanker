<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ApprovalStatus;

/**
 * Data Transfer Object zur Entscheidung über einen Genehmigungsschritt (Approvals).
 */
final readonly class DecideApprovalDto
{
    public function __construct(
        public int $approvalId,
        public ApprovalStatus $decision,
        public ?string $comment,
        public int $userId,
        public string $userRoleSlug,
        public ?int $expectedTicketId = null,
    ) {}
}
