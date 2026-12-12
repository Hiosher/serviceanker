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
            throw new ValidationException('Dieses Verzeichniskonto ist im LDAP/Active Directory deaktiviert.');
        }

        // Determine target role based on group mappings (ordered by priority DESC)
        $roleId = $this->resolveRoleId($config, $ldapUser);
        if ($this->isPrivilegedRoleId($roleId)) {
            if (!$this->isPrivilegedRoleId($config->defaultRoleId)) {
                $roleId = $config->defaultRoleId;
            } else {
                throw new ValidationException('Privilegierte Rollen oder 4AP-Rollen dürfen nicht automatisch über LDAP vergeben werden.');
            }
        }

        // Find existing local user by GUID, username, or email
        $user = $this->userRepository->findByLdapGuid($ldapUser->guid)
            ?? $this->userRepository->findByUsername($ldapUser->username)
            ?? $this->userRepository->findByIdentifier($ldapUser->email);

        if ($user !== null) {
            if (
                $user->authSource !== 'ldap'
                && (
                    in_array($user->role->value, ['admin', 'revisor'], true)
                    || in_array($user->roleSlug, ['admin', 'revisor'], true)
                    || $this->isPrivilegedRoleId($user->roleId)
                )
            ) {
                throw new ValidationException('Lokale Administrator-, Prüfer- oder 4AP-Konten können nicht durch LDAP-Logins übernommen werden.');
            }
            if ($user->isLocked($now)) {
                throw new ValidationException('Dieses Benutzerkonto ist wegen zu vieler Fehlversuche vorübergehend gesperrt.');
            }
        }

        if ($user === null) {
            if (!$config->jitProvisioning) {
                throw new ValidationException('Benutzerkonto existiert nicht im lokalen System und automatische Benutzeranlage (JIT) ist deaktiviert.');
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
                    action:      'login_succeeded',
                    oldValues:   null,
                    newValues:   [
                        'auth_source' => 'ldap',
                        'username'    => $ldapUser->username,
                    ],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ));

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
                throw new ValidationException('Dieses Benutzerkonto ist deaktiviert.');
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
                }

                if (!$deferLoginRecord) {
                    $this->userRepository->recordSuccessfulLogin($user->id, $now);
                }

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $user->id,
                    entityType:  'auth',
                    entityId:    $user->id,
                    action:      'login_succeeded',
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

    private function isPrivilegedRoleId(int $roleId): bool
    {
        try {
            $repo = new \App\Repositories\RoleRepository($this->pdo);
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
            return false;
        }
    }
}
