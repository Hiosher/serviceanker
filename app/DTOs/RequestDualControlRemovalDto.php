<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class RequestDualControlRemovalDto
{
    public function __construct(
        public string $permissionSlug,
        public int $requestedByUserId,
        public ?string $reason = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
