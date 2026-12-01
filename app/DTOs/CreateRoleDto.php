<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\UserRole;

final readonly class CreateRoleDto
{
    /**
     * @param list<string> $permissionSlugs
     * @param list<string>|null $actorPermissions
     */
    public function __construct(
        public string $slug,
        public string $name,
        public ?string $description,
        public UserRole $baseRole,
        public array $permissionSlugs,
        public int $actorUserId,
        public string $ipAddress,
        public string $userAgent,
        public ?UserRole $actorBaseRole = null,
        public ?array $actorPermissions = null,
    ) {}
}
