<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\LdapEncryption;

final readonly class SaveLdapConfigDto
{
    /**
     * @param array<string, string> $attributeMapping
     */
    public function __construct(
        public bool $isEnabled,
        public string $serverName,
        public string $host,
        public int $port,
        public LdapEncryption $encryption,
        public bool $verifyCert,
        public ?string $caCertPath,
        public ?string $bindDn,
        public ?string $bindPassword,
        public string $baseDn,
        public string $userSearchFilter,
        public string $userSyncFilter,
        public ?string $groupBaseDn,
        public string $groupSearchFilter,
        public string $groupMemberAttribute,
        public array $attributeMapping,
        public int $defaultRoleId,
        public bool $jitProvisioning,
        public bool $syncOnLogin,
        public bool $deactivateMissingUsers,
    ) {}
}
