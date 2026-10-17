<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\UserRole;

final readonly class UpdateRoleDto
{
    public function __construct(
        public int $roleId,
        public string $name,
        public ?string $description,
        public UserRole $baseRole,
        public int $actorUserId,
        public string $ipAddress,
        public string $userAgent,
    ) {}
}
