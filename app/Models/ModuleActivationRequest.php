<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ModuleRequestStatus;
use App\Enums\SystemModule;
use DateTimeImmutable;

final readonly class ModuleActivationRequest
{
    public ?string $reviewNote;

    public function __construct(
        public int $id,
        public SystemModule $module,
        public bool $requestedState,
        public string $reason,
        public int $requestedByUserId,
        public ModuleRequestStatus $status,
        public ?int $reviewedByUserId,
        public ?DateTimeImmutable $reviewedAt,
        public ?string $reviewComment,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $requesterName = null,
        public ?string $reviewerName = null,
        ?string $reviewNote = null,
    ) {
        $this->reviewNote = $reviewNote ?? $reviewComment;
    }
}
