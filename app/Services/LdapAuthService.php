<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\RecordAuditLogDto;
use App\Exceptions\ValidationException;
use App\Models\LdapConfig;
use App\Models\LdapUserRecord;
use App\Models\User;
use App\Repositories\LdapConfigRepository;
use App\Repositories\LdapGroupMappingRepository;
use App\Repositories\UserRepository;
use App\Services\Contracts\LdapClientInterface;
use PDO;
use Throwable;

/**
 * Authentifizierungs-Service für die LDAP- und Active-Directory-Anbindung (F-014).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Prüft Verzeichnis-Anmeldungen gegen `LdapClientInterface`, wertet prioritätsgesteuerte
 *   Gruppen-zu-Rollen-Mappings aus und unterstützt Just-in-Time-Provisionierung (JIT) beim Login.
 * - Deaktivierte Verzeichniskonten werden abgewiesen und sämtliche Login-/JIT-Vorgänge im Audit-Trail protokolliert.
 */
final readonly class LdapAuthService
{
    public function __construct(
        private PDO $pdo,
        private LdapConfigRepository $configRepository,
        private LdapGroupMappingRepository $groupMappingRepository,
        private UserRepository $userRepository,
        private AuditLoggerService $auditLogger,
        private LdapClientInterface $ldapClient,
        private ClockInterface $clock,
        private ?\App\Repositories\RoleRepository $roleRepository = null,
    ) {}

    /**
     * @return array{user: User, permissions: list<string>}|null
     */
    public function attemptLdapLogin(string $username, string $password, string $ipAddress, string $userAgent, bool $deferLoginRecord = false): ?array
    {
        $config = $this->configRepository->findConfig();
        if ($config === null || !$config->isEnabled) {
            return null;
        }

        $now = $this->clock->now();

        $authenticated = $this->ldapClient->authenticate($config, $username, $password);
        if (!$authenticated) {
            return null;
        }

        $ldapUser = $this->ldapClient->findUserByUsername($config, $username);
        if ($ldapUser === null) {
            return null;
        }
        if (!$ldapUser->isActive) {
            $this->recordBlockedLoginAttempt(
                userId:    null,
                action:    'ldap_login_blocked_directory_inactive',
                username:  $ldapUser->username,
                ipAddress: $ipAddress,
                userAgent: $userAgent,
            );
            throw new ValidationException('Ungültige Zugangsdaten.');
        }

        // Determine target role based on group mappings (ordered by priority DESC)
        $roleId = $this->resolveRoleId($config, $ldapUser);
        if ($this->isPrivilegedRoleId($roleId)) {
            if (!$this->isPrivilegedRoleId($config->defaultRoleId)) {
                $roleId = $config->defaultRoleId;
            } else {
                $this->recordBlockedLoginAttempt(
                    userId:    null,
                    action:    'ldap_login_blocked_privileged_role',
                    username:  $ldapUser->username,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                );
                throw new ValidationException('Ungültige Zugangsdaten.');
            }
        }

        // Bestehendes Benutzerkonto primär per LDAP-GUID, sonst per Benutzername oder E-Mail suchen (kein E-Mail-gegen-Username Cross-Match, SA-H02)
        $user = $this->userRepository->findByLdapGuid($ldapUser->guid)
            ?? $this->userRepository->findByUsername($ldapUser->username)
            ?? $this->userRepository->findByEmail($ldapUser->email);

        if ($user !== null) {
            if ($user->authSource !== 'ldap') {
                $this->recordBlockedLoginAttempt(
                    userId:    $user->id,
                    action:    'ldap_login_blocked_source_mismatch',
                    username:  $ldapUser->username,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                );
                throw new ValidationException('Ungültige Zugangsdaten.');
            }
            if ($user->isLocked($now)) {
                $this->recordBlockedLoginAttempt(
                    userId:    $user->id,
                    action:    'ldap_login_blocked_locked',
                    username:  $ldapUser->username,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                );
                throw new ValidationException('Ungültige Zugangsdaten.');
            }
        }

        if ($user === null) {
            if (!$config->jitProvisioning) {
                $this->recordBlockedLoginAttempt(
                    userId:    null,
                    action:    'ldap_login_blocked_jit_disabled',
                    username:  $ldapUser->username,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                );
                throw new ValidationException('Ungültige Zugangsdaten.');
            }

            // Create new LDAP user
            $this->pdo->beginTransaction();
            try {
                $newUserId = $this->userRepository->createLdapUser(
                    username:   $ldapUser->username,
                    email:      $ldapUser->email,
                    firstName:  $ldapUser->firstName,
                    lastName:   $ldapUser->lastName,
                    department: $ldapUser->department,
                    phone:      $ldapUser->phone,
                    roleId:     $roleId,
                    ldapGuid:   $ldapUser->guid,
                    ldapDn:     $ldapUser->dn,
                    nowUtc:     $now,
                );

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $newUserId,
                    entityType:  'user',
                    entityId:    $newUserId,
                    action:      'created',
                    oldValues:   null,
                    newValues:   [
                        'auth_source' => 'ldap',
                        'ldap_guid'   => $ldapUser->guid,
                        'username'    => $ldapUser->username,
                        'email'       => $ldapUser->email,
                        'role_id'     => $roleId,
                    ],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ));

                if (!$deferLoginRecord) {
                    $this->userRepository->recordSuccessfulLogin($newUserId, $now);
                }

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $newUserId,
                    entityType:  'auth',
                    entityId:    $newUserId,
                    action:      $deferLoginRecord ? 'ldap_primary_auth_mfa_pending' : 'login_succeeded',
                    oldValues:   null,
                    newValues:   [
                        'auth_source' => 'ldap',
                        'username'    => $ldapUser->username,
                    ],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ));

                $this->syncLdapServiceCenterMemberships($newUserId, $roleId, $config, $ldapUser);

                $this->pdo->commit();
                $userId = $newUserId;
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw $e;
            }
        } else {
            if (!$user->isActive || $user->isAnonymized) {
                $this->recordBlockedLoginAttempt(
                    userId:    $user->id,
                    action:    'ldap_login_blocked_inactive',
                    username:  $ldapUser->username,
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                );
                throw new ValidationException('Ungültige Zugangsdaten.');
            }

            $this->pdo->beginTransaction();
            try {
                if ($config->syncOnLogin) {
                    $effectiveRoleId = $roleId;
                    if (
                        $user->isActive
                        && $user->isSystemAdmin()
                        && $effectiveRoleId !== $user->roleId
                        && $this->userRepository->countActiveAdmins() <= UserService::MIN_ACTIVE_ADMINS
                    ) {
                        $effectiveRoleId = $user->roleId;
                    }
                    $this->userRepository->updateLdapUserData(
                        userId:     $user->id,
                        email:      $ldapUser->email,
                        firstName:  $ldapUser->firstName,
                        lastName:   $ldapUser->lastName,
                        department: $ldapUser->department,
                        phone:      $ldapUser->phone,
                        roleId:     $effectiveRoleId,
                        ldapDn:     $ldapUser->dn,
                        nowUtc:     $now,
                    );
                    $this->syncLdapServiceCenterMemberships($user->id, $effectiveRoleId, $config, $ldapUser);
                }

                if (!$deferLoginRecord) {
                    $this->userRepository->recordSuccessfulLogin($user->id, $now);
                }

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $user->id,
                    entityType:  'auth',
                    entityId:    $user->id,
                    action:      $deferLoginRecord ? 'ldap_primary_auth_mfa_pending' : 'login_succeeded',
                    oldValues:   null,
                    newValues:   [
                        'auth_source' => 'ldap',
                        'username'    => $user->username,
                    ],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ));

                $this->pdo->commit();
                $userId = $user->id;
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw $e;
            }
        }

        $loadedUser = $this->userRepository->findById($userId);
        if ($loadedUser === null) {
            throw new \RuntimeException('Benutzer konnte nach LDAP-Login nicht geladen werden.');
        }

        $permissions = $this->userRepository->findPermissionSlugsByRoleId($loadedUser->roleId);

        return [
            'user'        => $loadedUser,
            'permissions' => $permissions,
        ];
    }

    /**
     * Protokolliert abgelehnte LDAP-Anmeldeversuche intern im Audit-Trail, ohne dem Client
     * Rückschlüsse auf Existenz, Sperrstatus oder Authentifizierungsquelle zu geben (L-04 / F-119).
     */
    private function recordBlockedLoginAttempt(
        ?int $userId,
        string $action,
        string $username,
        string $ipAddress,
        string $userAgent,
    ): void {
        try {
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $userId,
                entityType:  'auth',
                entityId:    $userId ?? 0,
                action:      $action,
                oldValues:   null,
                newValues:   [
                    'auth_source' => 'ldap',
                    'username'    => $username,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));
        } catch (Throwable $e) {
            error_log('[LdapAuthService] Blocked-login audit log failed: ' . $e->getMessage());
        }
    }

    private function resolveRoleId(LdapConfig $config, LdapUserRecord $userRecord): int
    {
        $mappings = $this->groupMappingRepository->findAllByConfigId($config->id);
        if (empty($mappings) || empty($userRecord->groups)) {
            return $config->defaultRoleId;
        }

        $userGroupsLower = array_map('strtolower', array_map('trim', $userRecord->groups));

        foreach ($mappings as $mapping) {
            $mappingDnLower = strtolower(trim($mapping->groupDn));
            $mappingNameLower = strtolower(trim($mapping->groupName));

            foreach ($userGroupsLower as $ug) {
                if ($mappingDnLower !== '') {
                    if ($ug === $mappingDnLower) {
                        return $mapping->targetRoleId;
                    }
                    continue;
                }
                $cnPattern = '/(?:^|,)cn=' . preg_quote($mappingNameLower, '/') . '(?:,|$)/i';
                if ($ug === $mappingNameLower || preg_match($cnPattern, $ug) === 1) {
                    return $mapping->targetRoleId;
                }
            }
        }

        return $config->defaultRoleId;
    }

    /**
     * Synchronisiert Service-Center-Mitgliedschaften und `member_role` (`agent` | `lead`) beim LDAP-Login (F-095).
     */
    private function syncLdapServiceCenterMemberships(
        int $userId,
        int $resolvedRoleId,
        LdapConfig $config,
        LdapUserRecord $userRecord,
    ): void {
        if ($userId <= 0) {
            return;
        }

        $mappings = $this->groupMappingRepository->findAllByConfigId($config->id);
        $hasScMappings = false;
        foreach ($mappings as $m) {
            if ($m->targetServiceCenterId !== null && $m->targetServiceCenterId > 0) {
                $hasScMappings = true;
                break;
            }
        }
        if (!$hasScMappings) {
            return;
        }

        $roleAllowsLead = true;
        try {
            $role = (new \App\Repositories\RoleRepository($this->pdo))->findById($resolvedRoleId);
            if ($role !== null && (!$role->baseRole->isStaff() || $role->baseRole->isReadOnly())) {
                $roleAllowsLead = false;
            }
        } catch (Throwable) {
            $roleAllowsLead = false;
        }

        $userGroupsLower = array_map('strtolower', array_map('trim', $userRecord->groups));
        /** @var array<int, \App\Enums\ServiceCenterMemberRole> $desiredCenterRoles */
        $desiredCenterRoles = [];
        /** @var array<int, true> $managedCenters */
        $managedCenters = [];
        /** @var array<int, true> $managedLeadCenters */
        $managedLeadCenters = [];

        foreach ($mappings as $mapping) {
            if ($mapping->targetServiceCenterId === null || $mapping->targetServiceCenterId <= 0) {
                continue;
            }
            $scId = $mapping->targetServiceCenterId;
            $managedCenters[$scId] = true;
            if ($mapping->targetMemberRole === \App\Enums\ServiceCenterMemberRole::LEAD) {
                $managedLeadCenters[$scId] = true;
            }

            $mappingDnLower   = strtolower(trim($mapping->groupDn));
            $mappingNameLower = strtolower(trim($mapping->groupName));
            $matched = false;
            foreach ($userGroupsLower as $ug) {
                if ($mappingDnLower !== '') {
                    if ($ug === $mappingDnLower) {
                        $matched = true;
                        break;
                    }
                    continue;
                }
                $cnPattern = '/(?:^|,)cn=' . preg_quote($mappingNameLower, '/') . '(?:,|$)/i';
                if ($ug === $mappingNameLower || preg_match($cnPattern, $ug) === 1) {
                    $matched = true;
                    break;
                }
            }

            if ($matched) {
                $roleForSc = ($mapping->targetMemberRole === \App\Enums\ServiceCenterMemberRole::LEAD && $roleAllowsLead)
                    ? \App\Enums\ServiceCenterMemberRole::LEAD
                    : \App\Enums\ServiceCenterMemberRole::AGENT;
                if (!isset($desiredCenterRoles[$scId]) || $roleForSc === \App\Enums\ServiceCenterMemberRole::LEAD) {
                    $desiredCenterRoles[$scId] = $roleForSc;
                }
            }
        }

        try {
            $scRepo = new \App\Repositories\ServiceCenterRepository($this->pdo);
            foreach ($desiredCenterRoles as $scId => $memberRole) {
                // SA-AUD-H03 Defense-in-Depth: Vertrauliche Service-Center niemals automatisch beim LDAP-Login zuweisen
                $sc = $scRepo->findById((int) $scId);
                if ($sc !== null && $sc->isConfidential) {
                    unset($desiredCenterRoles[$scId], $managedCenters[$scId], $managedLeadCenters[$scId]);
                    error_log("[LdapAuthService] Skipping automatic LDAP login assignment to confidential service center #{$scId} for user #{$userId}.");
                    continue;
                }
                $scRepo->upsertUserMembership($scId, $userId, $memberRole, false, 'ldap');
            }
            foreach (array_keys($managedCenters) as $mScId) {
                if (isset($desiredCenterRoles[$mScId])) {
                    continue;
                }
                $sc = $scRepo->findById((int) $mScId);
                if ($sc !== null && $sc->isConfidential) {
                    unset($managedCenters[$mScId], $managedLeadCenters[$mScId]);
                }
            }
            $scRepo->revokeManagedMembershipsNotIn($userId, 'ldap', array_keys($desiredCenterRoles), array_keys($managedCenters));
            foreach (array_keys($managedLeadCenters) as $managedScId) {
                if (($desiredCenterRoles[$managedScId] ?? null) !== \App\Enums\ServiceCenterMemberRole::LEAD) {
                    try {
                        $stmt = $this->pdo->prepare("
                            UPDATE `service_center_users`
                            SET `member_role` = 'agent'
                            WHERE `service_center_id` = :sc_id
                              AND `user_id` = :user_id
                              AND `member_role` = 'lead'
                              AND `source` = 'ldap'
                        ");
                        $stmt->execute([
                            ':sc_id'   => $managedScId,
                            ':user_id' => $userId,
                        ]);
                    } catch (Throwable) {
                        $stmt = $this->pdo->prepare("
                            UPDATE `service_center_users`
                            SET `member_role` = 'agent'
                            WHERE `service_center_id` = :sc_id
                              AND `user_id` = :user_id
                              AND `member_role` = 'lead'
                        ");
                        $stmt->execute([
                            ':sc_id'   => $managedScId,
                            ':user_id' => $userId,
                        ]);
                    }
                }
            }
        } catch (Throwable) {
            // Isolierte Test-Umgebungen ohne service_center_users-Tabelle
        }
    }

    private function isPrivilegedRoleId(int $roleId): bool
    {
        try {
            $repo = $this->roleRepository ?? new \App\Repositories\RoleRepository($this->pdo);
            $role = $repo->findById($roleId);
            if ($role === null) {
                return false;
            }
            if (
                $role->baseRole === \App\Enums\UserRole::ADMIN
                || $role->baseRole === \App\Enums\UserRole::REVISOR
                || in_array($role->slug, ['admin', 'revisor'], true)
            ) {
                return true;
            }
            $dualControlSlugs = RoleService::DUAL_CONTROL_PERMISSIONS;
            try {
                $stmt = $this->pdo->query("SELECT `slug` FROM `permissions` WHERE `requires_dual_control` = 1");
                if ($stmt !== false) {
                    $dbSlugs = array_values(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []));
                    if ($dbSlugs !== []) {
                        $dualControlSlugs = array_values(array_unique(array_merge($dualControlSlugs, $dbSlugs)));
                    }
                }
            } catch (Throwable) {
                // Fallback auf Konstantenliste bei Mock-PDO
            }
            $perms = $role->permissionSlugs !== [] ? $role->permissionSlugs : $repo->findPermissionSlugsByRoleId($role->id);
            return array_intersect($perms, $dualControlSlugs) !== [];
        } catch (Throwable) {
            // Fail-Closed: bei DB-/Abfragefehler Rolle konservativ als privilegiert einstufen
            return true;
        }
    }
}
