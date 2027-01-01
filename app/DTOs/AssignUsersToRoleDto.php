<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\UserRole;

/**
 * Typisiertes Eingabe-DTO für die Mehrfach-Zuweisung von Benutzern zu einer Zielrolle unter `/admin/roles` (F-132).
 */
final readonly class AssignUsersToRoleDto
{
    /**
     * @param list<int> $userIds
     * @param list<string>|null $actorPermissions
     */
    public function __construct(
        public int $roleId,
        public array $userIds,
        public int $actorUserId,
        public string $ipAddress,
        public string $userAgent,
        public ?UserRole $actorBaseRole = null,
        public ?array $actorPermissions = null,
    ) {}
}
