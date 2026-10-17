<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LdapEncryption;
use App\Enums\LdapSyncStatus;
use DateTimeImmutable;

final readonly class LdapConfig
{
    /**
     * @param array<string, string> $attributeMapping
     */
    public function __construct(
        public int $id,
        public bool $isEnabled,
        public string $serverName,
        public string $host,
        public int $port,
        public LdapEncryption $encryption,
        public bool $verifyCert,
        public ?string $caCertPath,
        public ?string $bindDn,
        public ?string $bindPasswordEncrypted,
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
        public ?DateTimeImmutable $lastSyncAt,
        public ?LdapSyncStatus $lastSyncStatus,
        public ?string $lastSyncMessage,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}

    public function attribute(string $key, string $default = ''): string
    {
        return $this->attributeMapping[$key] ?? $default;
    }

    public function hasBindCredentials(): bool
    {
        return !empty($this->bindDn) && !empty($this->bindPasswordEncrypted);
    }

    public function isSecure(): bool
    {
        return $this->encryption->isSecure();
    }
}
