<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ServiceCenterMemberRole;
use DateTimeImmutable;

/**
 * Repräsentiert eine zugewiesene Gruppe (benutzerdefiniert oder LDAP) als Bearbeiter oder Teamleitung eines Service-Centers (F-002 / F-095).
 */
final readonly class ServiceCenterGroup
{
    public function __construct(
        public int $id,
        public int $serviceCenterId,
        public string $groupType, // 'custom' oder 'ldap'
        public ?int $customGroupId = null,
        public ?string $customGroupName = null,
        public ?string $ldapGroupName = null,
        public ?string $ldapGroupDn = null,
        public ?DateTimeImmutable $assignedAt = null,
        public int $memberCount = 0,
        public ServiceCenterMemberRole $memberRole = ServiceCenterMemberRole::AGENT,
    ) {}

    public function displayName(): string
    {
        if ($this->groupType === 'custom') {
            return $this->customGroupName ?? ('Gruppe #' . $this->customGroupId);
        }

        return $this->ldapGroupName ?? ($this->ldapGroupDn ?? 'LDAP-Gruppe');
    }
}
