<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\UserRole;
use DateTimeImmutable;

final readonly class Role
{
    /**
     * @param list<string> $permissionSlugs
     */
    public function __construct(
        public int $id,
        public string $slug,
        public string $name,
        public ?string $description,
        public bool $isSystem,
        public UserRole $baseRole,
        public DateTimeImmutable $createdAt,
        public array $permissionSlugs = [],
    ) {}

    public function isDeletable(int $assignedUsersCount = 0): bool
    {
        return !$this->isSystem && $assignedUsersCount === 0;
    }

    /**
     * Prüft, ob die Rolle mindestens eine 4-Augen-pflichtige Berechtigung besitzt.
     *
     * @param list<string> $dualControlSlugs
     */
    public function isPrivileged(array $dualControlSlugs): bool
    {
        if ($dualControlSlugs === [] || $this->permissionSlugs === []) {
            return false;
        }

        foreach ($this->permissionSlugs as $slug) {
            if (in_array($slug, $dualControlSlugs, true)) {
                return true;
            }
        }

        return false;
    }
}
