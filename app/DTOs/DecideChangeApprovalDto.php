<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ApprovalStatus;

final readonly class DecideChangeApprovalDto
{
    public function __construct(
        public int $approvalId,
        public int $actorUserId,
        public string $actorRoleSlug,
        public ApprovalStatus $decision,
        public ?string $comment = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
