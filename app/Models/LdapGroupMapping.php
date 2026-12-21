<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ServiceCenterMemberRole;
use DateTimeImmutable;

final readonly class LdapGroupMapping
{
    public function __construct(
        public int $id,
        public int $ldapConfigId,
        public string $groupDn,
        public string $groupName,
        public int $targetRoleId,
        public ?int $targetServiceCenterId,
        public int $priority,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $roleName = null,
        public ?string $roleSlug = null,
        public ServiceCenterMemberRole $targetMemberRole = ServiceCenterMemberRole::AGENT,
    ) {}
}
