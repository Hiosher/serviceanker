<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class RequestRoleAssignmentGrantDto
{
    public function __construct(
        public int $roleId,
        public int $targetUserId,
        public int $requestedByUserId,
        public ?string $reason = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}

