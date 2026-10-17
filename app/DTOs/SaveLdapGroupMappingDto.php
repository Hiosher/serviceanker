<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class SaveLdapGroupMappingDto
{
    public function __construct(
        public int $ldapConfigId,
        public string $groupDn,
        public string $groupName,
        public int $targetRoleId,
        public ?int $targetServiceCenterId = null,
        public int $priority = 10,
    ) {}
}
