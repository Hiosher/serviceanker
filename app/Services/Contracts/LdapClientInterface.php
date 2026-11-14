<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\DTOs\TestLdapBindDto;
use App\DTOs\TestLdapConnectionDto;
use App\Models\LdapConfig;
use App\Models\LdapUserRecord;

/**
 * Vertrags-Schnittstelle für LDAP- und Active-Directory-Verzeichnisoperationen (F-014, F-037).
 *
 * Kapselt Verbindungs- und Service-Bind-Tests, Endbenutzer-Authentifizierung,
 * Benutzer- und Gruppensuche sowie das Hinzufügen/Entfernen von Gruppenmitgliedschaften
 * für die automatisierte IRM-Provisionierung.
 */
interface LdapClientInterface
{
    /**
     * @return array{success: bool, message: string, details?: array<string, mixed>}
     */
    public function testConnection(TestLdapConnectionDto $dto): array;

    /**
     * @return array{success: bool, message: string}
     */
    public function testBind(TestLdapBindDto $dto): array;

    /**
     * Authenticates a user against LDAP using their DN (or UPN/search) and password.
     */
    public function authenticate(LdapConfig $config, string $username, string $password): bool;

    /**
     * Searches for a single user record by their username using the configured user_search_filter.
     */
    public function findUserByUsername(LdapConfig $config, string $username): ?LdapUserRecord;

    /**
     * Searches for all users matching the configured user_sync_filter.
     *
     * @param string[] $attributes
     * @return LdapUserRecord[]
     */
    public function searchUsers(LdapConfig $config, ?string $customFilter = null, array $attributes = []): array;

    /**
     * Searches for groups matching group_search_filter.
     *
     * @return array<int, array{dn: string, cn: string, description: ?string}>
     */
    public function searchGroups(LdapConfig $config, ?string $filter = null): array;

    /**
     * Adds a user DN to an LDAP / Active Directory group.
     */
    public function addMemberToGroup(LdapConfig $config, string $groupDn, string $userDn): bool;

    /**
     * Removes a user DN from an LDAP / Active Directory group.
     */
    public function removeMemberFromGroup(LdapConfig $config, string $groupDn, string $userDn): bool;
}
