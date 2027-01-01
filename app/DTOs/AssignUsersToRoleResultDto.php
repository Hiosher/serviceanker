<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * Typisiertes Ergebnis-DTO für die Mehrfach-Rollenzuweisung (`UserService::assignUsersToRole()`, F-132).
 */
final readonly class AssignUsersToRoleResultDto
{
    /**
     * @param list<int> $assignedUserIds
     * @param list<int> $requestedDualControlUserIds
     * @param list<int> $alreadyPendingUserIds
     * @param list<int> $skippedAlreadyInRoleUserIds
     */
    public function __construct(
        public int $roleId,
        public string $roleName,
        public bool $requiresDualControl,
        public array $assignedUserIds,
        public array $requestedDualControlUserIds,
        public array $alreadyPendingUserIds,
        public array $skippedAlreadyInRoleUserIds,
        public int $usersInCustomGroupsCount,
        public int $deactivatedDeputiesCount,
    ) {}
}
