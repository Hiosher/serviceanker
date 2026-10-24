<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\PermissionGrantStatus;

final readonly class DecidePermissionGrantDto
{
    public function __construct(
        public int $requestId,
        public int $reviewerUserId,
        public PermissionGrantStatus $decision,
        public ?string $comment,
        public string $ipAddress,
        public string $userAgent,
    ) {}
}
