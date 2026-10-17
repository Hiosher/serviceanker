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
}
