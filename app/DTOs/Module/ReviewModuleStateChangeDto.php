<?php
declare(strict_types=1);

namespace App\DTOs\Module;

use App\Enums\ModuleRequestStatus;

final readonly class ReviewModuleStateChangeDto
{
    public function __construct(
        public int $requestId,
        public int $reviewerUserId,
        public ModuleRequestStatus $decision,
        public ?string $comment = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
