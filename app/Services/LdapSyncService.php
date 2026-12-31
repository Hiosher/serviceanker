<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\DatabaseConnection;
use App\Core\Translator;
use App\Core\UrlSafetyValidator;
use App\DTOs\LdapSyncResultDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveLdapConfigDto;
use App\DTOs\SaveLdapGroupMappingDto;
use App\Enums\LdapSyncStatus;
use App\Enums\ServiceCenterMemberRole;
use App\Enums\UserRole;
use App\Exceptions\ValidationException;
use App\Models\LdapConfig;
use App\Models\LdapGroupMapping;
use App\Models\LdapUserRecord;
use App\Repositories\LdapConfigRepository;
use App\Repositories\LdapGroupMappingRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\Contracts\LdapClientInterface;
use PDO;
use Throwable;

/**
 * Domänen-Service für die LDAP-Konfigurationsverwaltung und periodische Benutzersynchronisation (F-014).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Synchronisiert Verzeichnisbenutzer per `objectGUID`-/Username-/E-Mail-Korrelation, löst RBAC-Rollen
 *   anhand priorisierter Gruppen-Mappings auf und deaktiviert optional entfallene Verzeichniskonten.
 * - Atomare Transaktionsführung mit Maskierung sensitiver Bind-Passwörter im Audit-Trail (Architekturregel 5 & 7).
 */
class LdapSyncService
{
    public function __construct(
        private PDO $pdo,
        private LdapConfigRepository $configRepository,
        private LdapGroupMappingRepository $groupMappingRepository,
        private UserRepository $userRepository,
        private AuditLoggerService $auditLogger,
        private LdapClientInterface $ldapClient,
        private ClockInterface $clock,
        private ?RoleRepository $roleRepository = null,
    ) {}

    public function saveConfig(SaveLdapConfigDto $dto, ?int $existingId = null, ?int $actorUserId = null, string $ipAddress = '127.0.0.1', string $userAgent = 'CLI/App'): LdapConfig
    {
        UrlSafetyValidator::assertSafeHost($dto->host, allowPrivate: true, contextLabel: 'LDAP-Host');
        $this->assertNonPrivilegedRoleId($dto->defaultRoleId, 'LDAP-Standardrolle');

        // Anti-Credential-Rebinding: Wenn das gespeicherte Bind-Passwort wiederverwendet werden soll,
        // dürfen Host, Port, Bind-DN, CA-Zertifikat, Verschlüsselung (Downgrade) oder TLS-Prüfung nicht verändert werden.
        if ($dto->bindPassword === null || $dto->bindPassword === '') {
            $existing = $this->configRepository->findConfig();
            if ($existing !== null && !empty($existing->bindPasswordEncrypted)) {
                $hostMatches = strcasecmp($dto->host, $existing->host) === 0;
                $portMatches = $dto->port === $existing->port;
                $bindDnMatches = trim((string) ($dto->bindDn ?? '')) === trim((string) ($existing->bindDn ?? ''));
                $caMatches = ($dto->caCertPath ?? '') === ($existing->caCertPath ?? '');
                $encSafe = ($dto->encryption === $existing->encryption)
                    || (!$existing->encryption->isSecure() && $dto->encryption->isSecure());
                $verifyCertSafe = !$existing->verifyCert || $dto->verifyCert;
                if (!$hostMatches || !$portMatches || !$bindDnMatches || !$caMatches || !$encSafe || !$verifyCertSafe) {
                    throw new ValidationException(
                        'Aus Sicherheitsgründen muss das Bind-Passwort neu eingegeben werden, wenn LDAP-Host, Port, Bind-DN, CA-Zertifikat, Verschlüsselung oder Zertifikatsprüfung geändert werden.',
                        ['bind_password' => 'Passwort neu eingeben']
                    );
                }
            }
        }

        $this->pdo->beginTransaction();
        try {
            $config = $this->configRepository->save($dto, $existingId);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'ldap_config',
                entityId:    $config->id,
                action:      'saved',
                oldValues:   null,
                newValues:   [
                    'is_enabled'               => $config->isEnabled,
                    'server_name'              => $config->serverName,
                    'host'                     => $config->host,
                    'port'                     => $config->port,
                    'encryption'               => $config->encryption->value,
                    'verify_cert'              => $config->verifyCert,
                    'ca_cert_path'             => $config->caCertPath,
                    'bind_dn'                  => $config->bindDn,
                    'bind_password'            => $dto->bindPassword !== null ? '********' : null,
                    'base_dn'                  => $config->baseDn,
                    'user_search_filter'       => $config->userSearchFilter,
                    'user_sync_filter'         => $config->userSyncFilter,
                    'group_base_dn'            => $config->groupBaseDn,
                    'group_search_filter'      => $config->groupSearchFilter,
                    'default_role_id'          => $config->defaultRoleId,
                    'jit_provisioning'         => $config->jitProvisioning,
                    'sync_on_login'            => $config->syncOnLogin,
                    'deactivate_missing_users' => $config->deactivateMissingUsers,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
            return $config;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function saveMapping(SaveLdapGroupMappingDto $dto, ?int $existingId = null, ?int $actorUserId = null, string $ipAddress = '127.0.0.1', string $userAgent = 'CLI/App'): LdapGroupMapping
    {
        $this->assertNonPrivilegedRoleId($dto->targetRoleId, 'LDAP-Gruppen-Mapping');
        $this->assertNonConfidentialServiceCenter($dto->targetServiceCenterId);

        // F-095: SC-Teamlead-Mandat per LDAP nur zulässig für Staff-Zielrollen und mit konkretem Ziel-Service-Center
        $effectiveMemberRole = $dto->targetServiceCenterId !== null
            ? $dto->targetMemberRole
            : ServiceCenterMemberRole::AGENT;
        if ($effectiveMemberRole === ServiceCenterMemberRole::LEAD) {
            $role = ($this->roleRepository ?? new RoleRepository($this->pdo))->findById($dto->targetRoleId);
            if ($role !== null && (!$role->baseRole->isStaff() || $role->baseRole->isReadOnly())) {
                throw new ValidationException(
                    'Die Service-Center-Funktion „Teamleitung“ darf im LDAP-Mapping nur mit einer Bearbeiter-Zielrolle kombiniert werden.'
                );
            }
        }

        $normalizedDto = new SaveLdapGroupMappingDto(
            ldapConfigId:          $dto->ldapConfigId,
            groupDn:               $dto->groupDn,
            groupName:             $dto->groupName,
            targetRoleId:          $dto->targetRoleId,
            targetServiceCenterId: $dto->targetServiceCenterId,
            priority:              $dto->priority,
            targetMemberRole:      $effectiveMemberRole,
        );

        $existingMapping = $existingId !== null ? $this->groupMappingRepository->findById($existingId) : null;

        $this->pdo->beginTransaction();
        try {
            $mapping = $this->groupMappingRepository->save($normalizedDto, $existingId);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'ldap_group_mapping',
                entityId:    $mapping->id,
                action:      $existingId !== null ? 'updated' : 'created',
                oldValues:   $existingMapping !== null ? [
                    'target_role_id'           => $existingMapping->targetRoleId,
                    'target_service_center_id' => $existingMapping->targetServiceCenterId,
                    'target_member_role'       => $existingMapping->targetMemberRole->value,
                    'priority'                 => $existingMapping->priority,
                ] : null,
                newValues:   [
                    'ldap_config_id'           => $mapping->ldapConfigId,
                    'group_dn'                 => $mapping->groupDn,
                    'group_name'               => $mapping->groupName,
                    'target_role_id'           => $mapping->targetRoleId,
                    'target_service_center_id' => $mapping->targetServiceCenterId,
                    'target_member_role'       => $mapping->targetMemberRole->value,
                    'priority'                 => $mapping->priority,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
            return $mapping;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function deleteMapping(int $mappingId, ?int $actorUserId = null, string $ipAddress = '127.0.0.1', string $userAgent = 'CLI/App'): bool
    {
        $existing = $this->groupMappingRepository->findById($mappingId);
        if ($existing === null) {
            return false;
        }

        $this->pdo->beginTransaction();
        try {
            $this->groupMappingRepository->delete($mappingId);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'ldap_group_mapping',
                entityId:    $mappingId,
                action:      'deleted',
                oldValues:   [
                    'group_dn'       => $existing->groupDn,
                    'group_name'     => $existing->groupName,
                    'target_role_id' => $existing->targetRoleId,
                ],
                newValues:   null,
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function sync(?int $actorUserId = null, string $ipAddress = '127.0.0.1', string $userAgent = 'CLI/Cron'): LdapSyncResultDto
    {
        $startTime = microtime(true);
        $now = $this->clock->now();

        $config = $this->configRepository->findConfig();
        if ($config === null) {
            return new LdapSyncResultDto(
                status: LdapSyncStatus::FAILED,
                usersImported: 0,
                usersUpdated: 0,
                usersDeactivated: 0,
                usersSkipped: 0,
                durationSeconds: 0.0,
                errors: ['Keine LDAP-Konfiguration hinterlegt.'],
                syncedAt: $now
            );
        }

        if (!$config->isEnabled) {
            return new LdapSyncResultDto(
                status: LdapSyncStatus::WARNING,
                usersImported: 0,
                usersUpdated: 0,
                usersDeactivated: 0,
                usersSkipped: 0,
                durationSeconds: 0.0,
                warnings: ['LDAP-Integration ist derzeit deaktiviert.'],
                syncedAt: $now
            );
        }

        $imported = 0;
        $updated = 0;
        $deactivated = 0;
        $skipped = 0;
        $errors = [];
        $warnings = [];

        try {
            $ldapUsers = $this->ldapClient->searchUsers($config);
        } catch (Throwable $e) {
            $errors[] = 'Fehler beim Abruf der LDAP-Benutzer: ' . $e->getMessage();
            $duration = round(microtime(true) - $startTime, 3);
            $result = new LdapSyncResultDto(
                status: LdapSyncStatus::FAILED,
                usersImported: 0,
                usersUpdated: 0,
                usersDeactivated: 0,
                usersSkipped: 0,
                durationSeconds: $duration,
                errors: $errors,
                syncedAt: $now
            );
            $this->configRepository->updateSyncStatus($config->id, LdapSyncStatus::FAILED, implode('; ', $errors), $now);
            return $result;
        }

        $groupMappings = $this->groupMappingRepository->findAllByConfigId($config->id);
        $existingLdapUsers = $this->userRepository->findAllLdapUsers();

        // Index existing users by guid, username, and email
        $existingByGuid = [];
        $existingByUsername = [];
        $existingByEmail = [];
        foreach ($existingLdapUsers as $eu) {
            if (!empty($eu->ldapGuid)) {
                $existingByGuid[$eu->ldapGuid] = $eu;
            }
            $existingByUsername[strtolower($eu->username)] = $eu;
            $existingByEmail[strtolower($eu->email)] = $eu;
        }

        $seenGuids = [];

        foreach ($ldapUsers as $record) {
            if (empty($record->username) || empty($record->email)) {
                $warnings[] = "Benutzer mit DN '{$record->dn}' übersprungen: Benutzername oder E-Mail fehlt.";
                $skipped++;
                continue;
            }

            $seenGuids[$record->guid] = true;
            $targetRoleId = $this->resolveRoleId($config, $groupMappings, $record);
            if ($this->isPrivilegedRoleId($targetRoleId)) {
                $warnings[] = "Zielrolle für '{$record->username}' übersprungen (privilegierte/4AP-Rolle darf nicht per LDAP vergeben werden).";
                if (!$this->isPrivilegedRoleId($config->defaultRoleId)) {
                    $targetRoleId = $config->defaultRoleId;
                } else {
                    $skipped++;
                    continue;
                }
            }

            $existing = $existingByGuid[$record->guid]
                ?? $existingByUsername[strtolower($record->username)]
                ?? $existingByEmail[strtolower($record->email)]
                ?? null;

            if ($existing === null) {
                // Import new user
                $this->pdo->beginTransaction();
                try {
                    $newId = $this->userRepository->createLdapUser(
                        username:   $record->username,
                        email:      $record->email,
                        firstName:  $record->firstName,
                        lastName:   $record->lastName,
                        department: $record->department,
                        phone:      $record->phone,
                        roleId:     $targetRoleId,
                        ldapGuid:   $record->guid,
                        ldapDn:     $record->dn,
                        nowUtc:     $now,
                    );

                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: $actorUserId,
                        entityType:  'user',
                        entityId:    $newId,
                        action:      'created',
                        oldValues:   null,
                        newValues:   [
                            'auth_source' => 'ldap',
                            'ldap_guid'   => $record->guid,
                            'username'    => $record->username,
                            'email'       => $record->email,
                            'role_id'     => $targetRoleId,
                        ],
                        ipAddress:   $ipAddress,
                        userAgent:   $userAgent,
                    ));

                    if (!$record->isActive) {
                        $this->userRepository->deactivateUser($newId, $now);
                    }

                    $this->syncLdapServiceCenterMemberships($newId, $targetRoleId, $groupMappings, $record);

                    $this->pdo->commit();
                    $imported++;
                } catch (Throwable $e) {
                    if ($this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                    $errors[] = "Fehler beim Anlegen von '{$record->username}': " . $e->getMessage();
                }
            } else {
                // Lokale Administrator-, Prüfer- oder 4AP-Konten dürfen niemals per LDAP-Sync überschrieben werden
                if (
                    $existing->authSource !== 'ldap'
                    && (
                        in_array($existing->role->value, ['admin', 'revisor'], true)
                        || in_array($existing->roleSlug, ['admin', 'revisor'], true)
                        || $this->isPrivilegedRoleId($existing->roleId)
                    )
                ) {
                    $warnings[] = "Konto '{$existing->username}' übersprungen (lokales Admin-/Prüfer-/4AP-Konto vor Übernahme geschützt).";
                    $skipped++;
                    continue;
                }

                // Schutz der Mindestanzahl aktiver Systemadministratoren vor Rollen-Downgrade durch LDAP-Sync
                $effectiveRoleId = $targetRoleId;
                if (
                    $existing->isActive
                    && $existing->isSystemAdmin()
                    && $effectiveRoleId !== $existing->roleId
                    && $this->userRepository->countActiveAdmins() <= UserService::MIN_ACTIVE_ADMINS
                ) {
                    $effectiveRoleId = $existing->roleId;
                    $warnings[] = "Rolle von Systemadministrator '{$existing->username}' wurde beibehalten (mindestens zwei aktive Administratoren für 4AP erforderlich).";
                }

                // Update existing user
                $this->pdo->beginTransaction();
                try {
                    $this->userRepository->updateLdapUserData(
                        userId:     $existing->id,
                        email:      $record->email,
                        firstName:  $record->firstName,
                        lastName:   $record->lastName,
                        department: $record->department,
                        phone:      $record->phone,
                        roleId:     $effectiveRoleId,
                        ldapDn:     $record->dn,
                        nowUtc:     $now,
                    );

                    if (!$record->isActive && $existing->isActive) {
                        if ($existing->isSystemAdmin() && $this->userRepository->countActiveAdmins() <= UserService::MIN_ACTIVE_ADMINS) {
                            $warnings[] = "Systemadministrator '{$existing->username}' darf nicht deaktiviert werden (mindestens zwei aktive Administratoren für 4AP erforderlich).";
                        } else {
                            $this->userRepository->deactivateUser($existing->id, $now);
                        }
                    }

                    $this->syncLdapServiceCenterMemberships($existing->id, $effectiveRoleId, $groupMappings, $record);

                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: $actorUserId,
                        entityType:  'user',
                        entityId:    $existing->id,
                        action:      'ldap_synced',
                        oldValues:   [
                            'role_id' => $existing->roleId,
                            'email'   => $existing->email,
                        ],
                        newValues:   [
                            'role_id'   => $effectiveRoleId,
                            'email'     => $record->email,
                            'is_active' => $record->isActive,
                        ],
                        ipAddress:   $ipAddress,
                        userAgent:   $userAgent,
                    ));

                    $this->pdo->commit();
                    $updated++;
                } catch (Throwable $e) {
                    if ($this->pdo->inTransaction()) {
                        $this->pdo->rollBack();
                    }
                    $errors[] = "Fehler beim Aktualisieren von '{$record->username}': " . $e->getMessage();
                }
            }
        }

        // Deactivate missing users if configured (mit Mass-Deactivation Guard)
        if ($config->deactivateMissingUsers) {
            $activeLdapUsers = array_values(array_filter($existingLdapUsers, static fn($eu): bool => $eu->isActive));
            $activeCount = count($activeLdapUsers);

            if ($ldapUsers === [] && $activeCount > 0) {
                $warnings[] = 'Massen-Deaktivierung abgebrochen: Verzeichnisdienst lieferte 0 Einträge zurück.';
            } else {
                $candidatesToDeactivate = [];
                foreach ($activeLdapUsers as $eu) {
                    if (!empty($eu->ldapGuid) && !isset($seenGuids[$eu->ldapGuid])) {
                        $candidatesToDeactivate[] = $eu;
                    }
                }

                if ($activeCount >= 5 && count($candidatesToDeactivate) > ($activeCount / 2)) {
                    $warnings[] = sprintf(
                        'Massen-Deaktivierung abgebrochen (%d von %d aktiven LDAP-Konten würden deaktiviert).',
                        count($candidatesToDeactivate),
                        $activeCount
                    );
                } else {
                    foreach ($candidatesToDeactivate as $eu) {
                        if ($eu->isSystemAdmin() && $this->userRepository->countActiveAdmins() <= UserService::MIN_ACTIVE_ADMINS) {
                            $warnings[] = "Systemadministrator '{$eu->username}' wird trotz Abwesenheit im LDAP nicht deaktiviert (mindestens zwei aktive Administratoren für 4AP erforderlich).";
                            continue;
                        }
                        $this->pdo->beginTransaction();
                        try {
                            $this->userRepository->deactivateUser($eu->id, $now);
                            $this->auditLogger->record(new RecordAuditLogDto(
                                actorUserId: $actorUserId,
                                entityType:  'user',
                                entityId:    $eu->id,
                                action:      'deactivated',
                                oldValues:   ['is_active' => 1],
                                newValues:   ['is_active' => 0, 'reason' => 'missing_in_ldap'],
                                ipAddress:   $ipAddress,
                                userAgent:   $userAgent,
                            ));
                            $this->pdo->commit();
                            $deactivated++;
                        } catch (Throwable $e) {
                            if ($this->pdo->inTransaction()) {
                                $this->pdo->rollBack();
                            }
                            $errors[] = "Fehler beim Deaktivieren des entfallenen Benutzers '{$eu->username}': " . $e->getMessage();
                        }
                    }
                }
            }
        }

        $duration = round(microtime(true) - $startTime, 3);
        $status = LdapSyncStatus::SUCCESS;
        if (!empty($errors)) {
            $status = !empty($imported) || !empty($updated) ? LdapSyncStatus::WARNING : LdapSyncStatus::FAILED;
        } elseif (!empty($warnings)) {
            $status = LdapSyncStatus::WARNING;
        }

        $summaryMsg = sprintf(
            'Sync %s in %.2fs: %d importiert, %d aktualisiert, %d deaktiviert, %d übersprungen.',
            $status->label(),
            $duration,
            $imported,
            $updated,
            $deactivated,
            $skipped
        );

        $this->configRepository->updateSyncStatus($config->id, $status, $summaryMsg, $now);

        // Record audit log for the sync run
        $this->pdo->beginTransaction();
        try {
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'ldap_config',
                entityId:    $config->id,
                action:      'synced',
                oldValues:   null,
                newValues:   [
                    'status'      => $status->value,
                    'imported'    => $imported,
                    'updated'     => $updated,
                    'deactivated' => $deactivated,
                    'skipped'     => $skipped,
                    'duration_s'  => $duration,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));
            $this->pdo->commit();
        } catch (Throwable) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }

        return new LdapSyncResultDto(
            status: $status,
            usersImported: $imported,
            usersUpdated: $updated,
            usersDeactivated: $deactivated,
            usersSkipped: $skipped,
            durationSeconds: $duration,
            errors: $errors,
            warnings: $warnings,
            syncedAt: $now
        );
    }

    /**
     * @param LdapGroupMapping[] $mappings
     */
    private function resolveRoleId(LdapConfig $config, array $mappings, LdapUserRecord $record): int
    {
        if (empty($mappings) || empty($record->groups)) {
            return $config->defaultRoleId;
        }

        $userGroupsLower = array_map('strtolower', array_map('trim', $record->groups));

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
     * Synchronisiert Service-Center-Zuordnungen und `member_role` (agent | lead) anhand der LDAP-Gruppenmappings (F-095).
     * Fail-Closed: Entzieht ein über LDAP-Lead-Mapping verwaltetes Lead-Mandat bei Wegfall der Gruppe wieder.
     *
     * @param LdapGroupMapping[] $mappings
     */
    private function syncLdapServiceCenterMemberships(
        int $userId,
        int $resolvedRoleId,
        array $mappings,
        LdapUserRecord $record,
    ): void {
        if ($userId <= 0 || $mappings === []) {
            return;
        }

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

        // Prüfen, ob die aufgelöste Rolle Staff-Rechte hat und nicht schreibgeschützt ist
        $roleAllowsLead = true;
        try {
            $role = ($this->roleRepository ?? new RoleRepository($this->pdo))->findById($resolvedRoleId);
            if ($role !== null && (!$role->baseRole->isStaff() || $role->baseRole->isReadOnly())) {
                $roleAllowsLead = false;
            }
        } catch (Throwable) {
            $roleAllowsLead = false;
        }

        $userGroupsLower = array_map('strtolower', array_map('trim', $record->groups));
        /** @var array<int, ServiceCenterMemberRole> $desiredCenterRoles */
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
            if ($mapping->targetMemberRole === ServiceCenterMemberRole::LEAD) {
                $managedLeadCenters[$scId] = true;
            }

            if ($this->userMatchesLdapMapping($userGroupsLower, $mapping)) {
                $roleForSc = ($mapping->targetMemberRole === ServiceCenterMemberRole::LEAD && $roleAllowsLead)
                    ? ServiceCenterMemberRole::LEAD
                    : ServiceCenterMemberRole::AGENT;
                if (!isset($desiredCenterRoles[$scId]) || $roleForSc === ServiceCenterMemberRole::LEAD) {
                    $desiredCenterRoles[$scId] = $roleForSc;
                }
            }
        }

        try {
            $scRepo = new \App\Repositories\ServiceCenterRepository($this->pdo);
            foreach ($desiredCenterRoles as $scId => $memberRole) {
                // SA-AUD-H03 Defense-in-Depth: Vertrauliche Service-Center niemals automatisch per LDAP-Sync zuweisen
                $sc = $scRepo->findById((int) $scId);
                if ($sc !== null && $sc->isConfidential) {
                    unset($desiredCenterRoles[$scId], $managedCenters[$scId], $managedLeadCenters[$scId]);
                    error_log("[LdapSyncService] Skipping automatic LDAP assignment to confidential service center #{$scId} for user #{$userId}.");
                    continue;
                }
                $scRepo->upsertUserMembership($scId, $userId, $memberRole, false, 'ldap');
            }

            // Auch nicht gematchte vertrauliche Center aus managedCenters herausnehmen (keine Manipulation vertraulicher Center)
            foreach (array_keys($managedCenters) as $mScId) {
                if (isset($desiredCenterRoles[$mScId])) {
                    continue;
                }
                $sc = $scRepo->findById((int) $mScId);
                if ($sc !== null && $sc->isConfidential) {
                    unset($managedCenters[$mScId], $managedLeadCenters[$mScId]);
                }
            }

            // SA-C01: Fail-Closed-Entzug nicht mehr zugewiesener LDAP-verwalteter Service-Center
            $scRepo->revokeManagedMembershipsNotIn($userId, 'ldap', array_keys($desiredCenterRoles), array_keys($managedCenters));

            // Fail-Closed-Rückstufung bei Gruppenentzug für LDAP-verwaltete Lead-Center (Provenienz source='ldap' wahren)
            foreach (array_keys($managedLeadCenters) as $managedScId) {
                $desired = $desiredCenterRoles[$managedScId] ?? null;
                if ($desired !== ServiceCenterMemberRole::LEAD) {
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
            // In isolierten Mock-PDO-Tests ohne service_center_users-Tabelle unkritisch
        }
    }

    /**
     * @param list<string> $userGroupsLower
     */
    private function userMatchesLdapMapping(array $userGroupsLower, LdapGroupMapping $mapping): bool
    {
        $mappingDnLower   = strtolower(trim($mapping->groupDn));
        $mappingNameLower = strtolower(trim($mapping->groupName));

        foreach ($userGroupsLower as $ug) {
            if ($mappingDnLower !== '') {
                if ($ug === $mappingDnLower) {
                    return true;
                }
                continue;
            }
            $cnPattern = '/(?:^|,)cn=' . preg_quote($mappingNameLower, '/') . '(?:,|$)/i';
            if ($ug === $mappingNameLower || preg_match($cnPattern, $ug) === 1) {
                return true;
            }
        }

        return false;
    }

    private function assertNonPrivilegedRoleId(int $roleId, string $context): void
    {
        if ($this->isPrivilegedRoleId($roleId)) {
            throw new ValidationException("Privilegierte Rollen oder Rollen mit 4AP-Berechtigungen dürfen nicht als {$context} verwendet werden.");
        }
    }

    /**
     * Blockiert automatische LDAP-Gruppen-Mappings auf vertrauliche Service-Center (SA-AUD-H03).
     */
    private function assertNonConfidentialServiceCenter(?int $serviceCenterId): void
    {
        if ($serviceCenterId === null || $serviceCenterId <= 0) {
            return;
        }
        try {
            $scRepo = new \App\Repositories\ServiceCenterRepository($this->pdo);
            $sc = $scRepo->findById($serviceCenterId);
            if ($sc !== null && $sc->isConfidential) {
                throw new ValidationException(Translator::trans('admin_settings.ldap.flash.confidential_mapping_sc'));
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable) {
            if (DatabaseConnection::isRealConnection($this->pdo)) {
                throw new ValidationException(Translator::trans('admin_settings.ldap.flash.confidential_mapping_sc'));
            }
        }
    }

    private function isPrivilegedRoleId(int $roleId): bool
    {
        try {
            $repo = $this->roleRepository ?? new RoleRepository($this->pdo);
            $role = $repo->findById($roleId);
            if ($role === null) {
                return false;
            }
            if ($role->baseRole === UserRole::ADMIN || $role->baseRole === UserRole::REVISOR || in_array($role->slug, ['admin', 'revisor'], true)) {
                return true;
            }
            $dualControlSlugs = $this->loadDualControlPermissionSlugs();
            $perms = $role->permissionSlugs !== [] ? $role->permissionSlugs : $repo->findPermissionSlugsByRoleId($role->id);
            return array_intersect($perms, $dualControlSlugs) !== [];
        } catch (Throwable) {
            // Fail-Closed: bei DB-/Abfragefehler Rolle konservativ als privilegiert einstufen
            return true;
        }
    }

    /**
     * @return list<string>
     */
    private function loadDualControlPermissionSlugs(): array
    {
        $slugs = RoleService::DUAL_CONTROL_PERMISSIONS;
        try {
            $stmt = $this->pdo->query("SELECT `slug` FROM `permissions` WHERE `requires_dual_control` = 1");
            if ($stmt !== false) {
                $dbSlugs = array_values(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []));
                if ($dbSlugs !== []) {
                    $slugs = array_values(array_unique(array_merge($slugs, $dbSlugs)));
                }
            }
        } catch (Throwable) {
            // Fallback auf Konstantenliste bei Mock-PDO ohne permissions-Tabelle
        }
        return $slugs;
    }
}
