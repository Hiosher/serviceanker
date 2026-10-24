<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class RequestPermissionGrantDto
{
    public function __construct(
        public int $roleId,
        public string $permissionSlug,
        public int $requestedByUserId,
        public ?string $reason,
        public string $ipAddress,
        public string $userAgent,
    ) {}
}
