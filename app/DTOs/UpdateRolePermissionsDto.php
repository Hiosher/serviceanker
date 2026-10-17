<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class UpdateRolePermissionsDto
{
    /**
     * @param list<string> $permissionSlugs
     */
    public function __construct(
        public int $roleId,
        public array $permissionSlugs,
        public int $actorUserId,
        public string $ipAddress,
        public string $userAgent,
    ) {}
}
