<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ApprovalStatus;
use DateTimeImmutable;

final readonly class ChangeApproval
{
    public function __construct(
        public int $id,
        public int $changeId,
        public int $stepOrder,
        public string $stepName,
        public ?string $approverRole,
        public ?int $approverId,
        public ?string $approverName,
        public ?string $approverSource,
        public ?string $approverSourceRef,
        public ?int $deputyUserId,
        public ?string $deputyName,
        public ApprovalStatus $status,
        public ?string $decisionComment,
        public ?int $decidedByUserId,
        public ?string $decidedByName,
        public ?DateTimeImmutable $decidedAt,
        public DateTimeImmutable $createdAt,
        public bool $isOverride = false,
    ) {}
}
