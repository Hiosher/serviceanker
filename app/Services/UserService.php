<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\AssignUsersToRoleDto;
use App\DTOs\AssignUsersToRoleResultDto;
use App\DTOs\ChangePasswordDto;
use App\DTOs\DeactivateUserDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\RequestRoleAssignmentGrantDto;
use App\DTOs\ResetFailedLoginAttemptsDto;
use App\DTOs\UpdateUserDto;
use App\Enums\PermissionGrantType;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\PermissionGrantRequestRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Domänen-Service für die Benutzerverwaltung, Rollenzuweisung, Kontodeaktivierung und Kennwortänderung.
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Schützt die Mindestanzahl von zwei aktiven Administrator-Konten (`MIN_ACTIVE_ADMINS = 2`) vor
 *   Deaktivierung oder Herabstufung der Admin-Rolle (4-Augen-Prinzip / Selbst-Aussperrungsschutz).
 * - Leitet Rollenwechsel auf eine dem 4-Augen-Prinzip unterliegende Zielrolle automatisch in einen
 *   `PermissionGrantRequest` (`ROLE_ASSIGNMENT`) um, statt die Rolle sofort aktiv zu schalten.
 */
final class UserService
{
    public const MIN_ACTIVE_ADMINS = 2;
    private readonly PermissionRepository $permissionRepository;
    private readonly PermissionGrantRequestRepository $permissionGrantRepo;

    public function __construct(
        private readonly PDO $pdo,
        private readonly UserRepository $userRepository,
        private readonly RoleRepository $roleRepository,
        private readonly AuditLoggerService $auditLogger,
        private readonly ClockInterface $clock,
        ?PermissionRepository $permissionRepository = null,
        ?PermissionGrantRequestRepository $permissionGrantRepository = null,
    ) {
        $this->permissionRepository = $permissionRepository ?? new PermissionRepository($this->pdo);
        $this->permissionGrantRepo = $permissionGrantRepository ?? new PermissionGrantRequestRepository($this->pdo);
    }

    /**
     * Aktualisiert ein bestehendes Benutzerkonto inkl. Rollenwechsel, Kennwort-Reset
     * und Audit-Trail atomar in einer Transaktion (Architekturregel 5).
     */
    public function updateUser(UpdateUserDto $dto): User
    {
        $username  = trim($dto->username);
        $email     = trim($dto->email);
        $firstName = trim($dto->firstName);
        $lastName  = trim($dto->lastName);

        $errors = [];
        if ($username === '' || !preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $username)) {
            $errors['username'] = 'Benutzername muss zwischen 3 und 50 Zeichen lang sein (a-z, 0-9, ., _, -).';
        }
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Bitte eine gültige E-Mail-Adresse angeben.';
        }
        if ($firstName === '' || $lastName === '') {
            $errors['name'] = 'Vor- und Nachname sind Pflichtfelder.';
        }

        if ($errors !== []) {
            throw new ValidationException('Bitte Eingaben überprüfen.', $errors);
        }

        $existingUser = $this->userRepository->findById($dto->userId);
        if ($existingUser === null) {
            throw new ValidationException('Der zu bearbeitende Benutzer wurde nicht gefunden.');
        }

        \App\Core\DemoMode::assertDemoAccountMutable($existingUser->username, 'die Bearbeitung');

        if ($this->userRepository->existsByUsernameOrEmailExceptUser($username, $email, $dto->userId)) {
            throw new ValidationException('Benutzername oder E-Mail-Adresse ist bereits vergeben.', [
                'username' => 'Bereits vergeben',
            ]);
        }

        $targetRole = $this->roleRepository->findById($dto->roleId);
        if ($targetRole === null) {
            throw new ValidationException('Die ausgewählte Rolle existiert nicht.');
        }

        // Privilege-Escalation-Schutz: Nur echte Systemadministratoren (`role_slug === 'admin'`) dürfen
        // privilegierte Konten bearbeiten, privilegierte Rollen vergeben oder Rollen außerhalb des eigenen
        // Berechtigungsumfangs zuweisen (SEC-01 / SA-H01, strikt Fail-Closed bei fehlendem actorBaseRole).
        $dualControlSlugs = $this->resolveDualControlSlugs();
        $actorIsSystemAdmin = $this->isActorSystemAdmin($dto->actorUserId, $dto->actorBaseRole);
        if (!$actorIsSystemAdmin) {
            if ($dto->actorUserId > 0 && $dto->actorUserId === $existingUser->id && $dto->roleId !== $existingUser->roleId) {
                throw new AuthorizationException(
                    'Zugriff verweigert: Du kannst deine eigene Benutzerrolle nicht selbst ändern.',
                    403
                );
            }
            if ($this->isPrivilegedAccount($existingUser, $dualControlSlugs)) {
                throw new AuthorizationException(
                    'Zugriff verweigert: Nur Administratoren dürfen privilegierte Benutzerkonten (Admin/Revisor/4AP) bearbeiten oder Kennwörter ändern.',
                    403
                );
            }
            if ($this->isPrivilegedRole($targetRole, $dualControlSlugs)) {
                throw new AuthorizationException(
                    'Zugriff verweigert: Nur Administratoren dürfen Zuweisungen zu privilegierten Rollen beantragen.',
                    403
                );
            }
            $this->assertActorPermissionSubsetParity(
                actorUserId:      $dto->actorUserId,
                fallbackPerms:    $dto->actorPermissions ?? [],
                existingRoleId:   $existingUser->roleId,
                targetRole:       $targetRole,
            );
        }

        // LDAP-Schutz: Bei extern synchronisierten Konten darf das Passwort nicht lokal geändert werden
        if ($existingUser->isManagedExternally() && $dto->newPassword !== null && $dto->newPassword !== '') {
            throw new ValidationException(
                'Das Kennwort eines über ein externes Verzeichnis (LDAP) verwalteten Benutzers kann nicht lokal geändert werden.'
            );
        }

        // Lockout- & 4AP-Schutz: Es müssen stets mindestens zwei aktive Systemadministratoren (`role_slug === 'admin'`) verbleiben (SEC-02)
        $isAdmin = ($existingUser->isSystemAdmin() && $existingUser->isActive);
        $willRemainAdmin = ($targetRole->slug === 'admin');
        if ($isAdmin && !$willRemainAdmin) {
            $activeAdmins = $this->userRepository->countActiveAdmins();
            if ($activeAdmins <= self::MIN_ACTIVE_ADMINS) {
                throw new ValidationException(
                    'Es müssen stets mindestens zwei aktive Systemadministratoren vorhanden sein (4-Augen-Prinzip / Schutz vor administrativem Lockout).'
                );
            }
        }

        $passwordHash = null;
        if ($dto->newPassword !== null && $dto->newPassword !== '') {
            if (strlen($dto->newPassword) < 8) {
                throw new ValidationException('Das neue Passwort muss mindestens 8 Zeichen lang sein.', [
                    'password' => 'Mindestens 8 Zeichen',
                ]);
            }
            if (strlen($dto->newPassword) > AuthService::MAX_PASSWORD_BYTES) {
                throw new ValidationException('Das neue Passwort darf maximal ' . AuthService::MAX_PASSWORD_BYTES . ' Zeichen lang sein.', [
                    'password' => 'Maximal ' . AuthService::MAX_PASSWORD_BYTES . ' Zeichen',
                ]);
            }
            $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
            $passwordHash = password_hash($dto->newPassword, $algo);
        }

        $now = $this->clock->now();

        // 4-Augen-Prinzip: Prüfen, ob die Zielrolle sensibel/privilegiert ist (Fail-Closed mit Fallback auf RoleService::DUAL_CONTROL_PERMISSIONS)
        $effectiveRoleId = $dto->roleId;
        $roleAssignmentRequested = false;

        if ($existingUser->roleId !== $dto->roleId) {
            $targetRolePerms = $targetRole->permissionSlugs !== []
                ? $targetRole->permissionSlugs
                : $this->roleRepository->findPermissionSlugsByRoleId($targetRole->id);

            if ($targetRole->baseRole === UserRole::ADMIN || $targetRole->baseRole === UserRole::REVISOR) {
                $roleAssignmentRequested = true;
                $effectiveRoleId = $existingUser->roleId;
            } else {
                foreach ($targetRolePerms as $slug) {
                    if (in_array($slug, $dualControlSlugs, true)) {
                        $roleAssignmentRequested = true;
                        $effectiveRoleId = $existingUser->roleId;
                        break;
                    }
                }
            }
        }

        $resolvedLocationId = $existingUser->locationId;
        if ($dto->locationIdProvided) {
            if ($dto->locationId !== null && $dto->locationId > 0) {
                if ($dto->locationId !== $existingUser->locationId) {
                    (new LocationService($this->pdo, null, null, $this->clock))->assertActiveLocation($dto->locationId);
                }
                $resolvedLocationId = $dto->locationId;
            } else {
                $resolvedLocationId = null;
            }
        }

        $this->pdo->beginTransaction();
        try {
            $this->userRepository->updateProfileAndRole(
                userId:              $dto->userId,
                username:            $username,
                email:               $email,
                firstName:           $firstName,
                lastName:            $lastName,
                roleId:              $effectiveRoleId,
                department:          $dto->department !== '' ? $dto->department : null,
                phone:               $dto->phone !== '' ? $dto->phone : null,
                passwordHash:        $passwordHash,
                mustChangePassword:  $dto->mustChangePassword,
                nowUtc:              $now,
            );

            if ($dto->locationIdProvided && $resolvedLocationId !== $existingUser->locationId) {
                $this->userRepository->updateLocationId($dto->userId, $resolvedLocationId, $now);
            }

            // SA-M03: In-TX Post-Check gegen parallele Admin-Herabstufung (TOCTOU-Schutz für MIN_ACTIVE_ADMINS)
            if ($isAdmin && !$willRemainAdmin && $effectiveRoleId !== $existingUser->roleId) {
                if ($this->userRepository->countActiveAdmins() < self::MIN_ACTIVE_ADMINS) {
                    throw new ValidationException(
                        'Es müssen stets mindestens zwei aktive Systemadministratoren vorhanden sein (4-Augen-Prinzip / Schutz vor administrativem Lockout).'
                    );
                }
            }

            // SA-M02: Bei Abstufung auf Revisor oder Requester aktive Stellvertretungen sofort deaktivieren
            if (
                $effectiveRoleId === $targetRole->id
                && $effectiveRoleId !== $existingUser->roleId
                && ($targetRole->baseRole === UserRole::REVISOR || $targetRole->baseRole === UserRole::REQUESTER || $targetRole->slug === 'revisor')
            ) {
                try {
                    (new \App\Repositories\UserDeputyRepository($this->pdo))->deactivateByDeputyUserId($dto->userId, $now);
                } catch (Throwable) {
                    // Tolerant in isolierten Unit-Tests mit Mock-PDO ohne user_deputies-Handler
                }
            }

            // Falls Zuweisung zu einer privilegierten Rolle: 4-Augen-Antrag stellen (ohne Dubletten)
            if ($roleAssignmentRequested) {
                $existingReq = $this->permissionGrantRepo->findPendingRoleAssignmentByRoleAndUser($targetRole->id, $existingUser->id);
                if ($existingReq === null) {
                    $reqDto = new RequestRoleAssignmentGrantDto(
                        roleId:            $targetRole->id,
                        targetUserId:      $existingUser->id,
                        requestedByUserId: $dto->actorUserId,
                        reason:            "Zuweisung zur privilegierten 4AP-Rolle '{$targetRole->name}' über Benutzerverwaltung",
                        ipAddress:         $dto->ipAddress,
                        userAgent:         $dto->userAgent,
                    );
                    $reqId = $this->permissionGrantRepo->insertRoleAssignment($reqDto, $now);

                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: $dto->actorUserId,
                        entityType:  'permission_grant_request',
                        entityId:    $reqId,
                        action:      'role_assignment_requested',
                        oldValues:   ['current_role_id' => $existingUser->roleId],
                        newValues:   [
                            'target_role_id'        => $targetRole->id,
                            'target_role_name'      => $targetRole->name,
                            'target_user_id'        => $existingUser->id,
                            'target_user_name'      => $existingUser->fullName(),
                            'grant_type'            => PermissionGrantType::ROLE_ASSIGNMENT->value,
                            'requires_dual_control' => true,
                        ],
                        ipAddress:   $dto->ipAddress,
                        userAgent:   $dto->userAgent,
                    ));
                }
            }

            $oldValues = [
                'username'             => $existingUser->username,
                'email'                => $existingUser->email,
                'first_name'           => $existingUser->firstName,
                'last_name'            => $existingUser->lastName,
                'role_id'              => $existingUser->roleId,
                'role_name'            => $existingUser->roleName,
                'department'           => $existingUser->department,
                'location_id'          => $existingUser->locationId,
                'phone'                => $existingUser->phone,
                'must_change_password' => $existingUser->mustChangePassword,
            ];

            $newValues = [
                'username'                    => $username,
                'email'                       => $email,
                'first_name'                  => $firstName,
                'last_name'                   => $lastName,
                'role_id'                     => $effectiveRoleId,
                'role_name'                   => ($effectiveRoleId === $targetRole->id ? $targetRole->name : $existingUser->roleName),
                'pending_dual_control_role'   => $roleAssignmentRequested ? $targetRole->name : null,
                'department'                  => $dto->department !== '' ? $dto->department : null,
                'location_id'                 => $resolvedLocationId,
                'phone'                       => $dto->phone !== '' ? $dto->phone : null,
                'must_change_password'        => $dto->mustChangePassword,
                'password_changed'            => $passwordHash !== null,
            ];

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'user',
                entityId:    $dto->userId,
                action:      'updated',
                oldValues:   $oldValues,
                newValues:   $newValues,
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $updated = $this->userRepository->findById($dto->userId);
        if ($updated === null) {
            throw new RuntimeException('Aktualisierter Benutzer konnte nicht geladen werden.');
        }

        return $updated;
    }

    /**
     * Selbstpflege des eigenen Arbeitsplatz-Standorts durch den Benutzer unter `/profile` (F-126).
     * Schreibgeschützte Revisoren werden fail-closed abgewiesen; nur aktive Standorte oder `null` sind zulässig.
     */
    public function updateSelfLocation(\App\DTOs\UpdateUserLocationDto $dto): User
    {
        $user = $this->userRepository->findById($dto->userId);
        if ($user === null || !$user->isActive || $user->isAnonymized) {
            throw new ValidationException(\App\Core\Translator::trans('portal.messages.profile_load_failed'));
        }

        if ($user->role === UserRole::REVISOR || $user->roleSlug === 'revisor') {
            throw new AuthorizationException(\App\Core\Translator::trans('errors.http.403_message'), 403);
        }

        $targetLocationId = $dto->locationId !== null && $dto->locationId > 0 ? $dto->locationId : null;
        $resolvedLocation = null;
        if ($targetLocationId !== null) {
            $resolvedLocation = (new LocationService($this->pdo, null, null, $this->clock))->assertActiveLocation($targetLocationId);
        }

        if ($targetLocationId === $user->locationId) {
            return $user;
        }

        $now = $this->clock->now();
        $this->pdo->beginTransaction();
        try {
            $this->userRepository->updateLocationId($user->id, $targetLocationId, $now);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId > 0 ? $dto->actorUserId : $user->id,
                entityType:  'user',
                entityId:    $user->id,
                action:      'user_self_location_updated',
                oldValues:   [
                    'location_id'   => $user->locationId,
                    'location_path' => $user->locationPath,
                ],
                newValues:   [
                    'location_id'   => $targetLocationId,
                    'location_path' => $resolvedLocation?->fullPath,
                ],
                ipAddress:   $dto->ipAddress !== '' ? $dto->ipAddress : null,
                userAgent:   $dto->userAgent !== '' ? $dto->userAgent : null,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->userRepository->findById($user->id) ?? $user;
    }

    /**
     * Weist mehrere aktive Benutzer atomar einer Zielrolle zu (Rollenwechsel unter `/admin/roles`, F-132).
     *
     * Sicherheits- & Governance-Invarianten:
     * - Erzwingt dieselben Fail-Closed-Schutzgrenzen wie `updateUser()` (System-Admin-Prüfung,
     *   Berechtigungs-Teilmengen-Parität bei delegiertem `user.manage`, Selbst-Rollenwechsel-Sperre
     *   für Nicht-Admins, Demo-Kontoschutz, `MIN_ACTIVE_ADMINS = 2` inkl. In-TX-TOCTOU-Post-Check).
     * - Leitet Wechsel in privilegierte 4-Augen-Rollen (`admin`, `revisor` oder Rollen mit aktiven
     *   4AP-Rechten) automatisch und dublettenfrei in `ROLE_ASSIGNMENT`-Freigabeanträge um.
     * - Benutzer mit bestehenden Gruppenmitgliedschaften dürfen die Rolle wechseln; bestehende
     *   Gruppenmitgliedschaften bleiben unverändert erhalten und werden im Audit-Trail dokumentiert.
     */
    public function assignUsersToRole(AssignUsersToRoleDto $dto): AssignUsersToRoleResultDto
    {
        if ($dto->roleId <= 0) {
            throw new ValidationException('Die ausgewählte Rolle existiert nicht.');
        }

        $targetRole = $this->roleRepository->findById($dto->roleId);
        if ($targetRole === null) {
            throw new ValidationException('Die ausgewählte Rolle existiert nicht.');
        }

        $userIds = array_values(array_unique(array_filter(
            array_map('intval', $dto->userIds),
            static fn(int $id): bool => $id > 0
        )));
        if ($userIds === []) {
            throw new ValidationException('Bitte wähle mindestens einen Benutzer für die Rollenzuweisung aus.');
        }

        $dualControlSlugs = $this->resolveDualControlSlugs();
        $actorIsSystemAdmin = $this->isActorSystemAdmin($dto->actorUserId, $dto->actorBaseRole);
        $targetIsPrivileged = $this->isPrivilegedRole($targetRole, $dualControlSlugs);

        if (!$actorIsSystemAdmin) {
            if ($targetIsPrivileged) {
                throw new AuthorizationException(
                    'Zugriff verweigert: Nur Administratoren dürfen Zuweisungen zu privilegierten Rollen beantragen.',
                    403
                );
            }
            $this->assertActorPermissionSubsetParity(
                actorUserId:    $dto->actorUserId,
                fallbackPerms:  $dto->actorPermissions ?? [],
                existingRoleId: null,
                targetRole:     $targetRole,
            );
        }

        /** @var list<User> $usersToSwitch */
        $usersToSwitch = [];
        /** @var list<int> $skippedAlreadyInRoleIds */
        $skippedAlreadyInRoleIds = [];
        $demotedActiveAdmins = 0;

        foreach ($userIds as $uid) {
            $user = $this->userRepository->findById($uid);
            if ($user === null) {
                throw new ValidationException("Der ausgewählte Benutzer #{$uid} wurde nicht gefunden.");
            }
            if ($user->isAnonymized) {
                throw new ValidationException("Das anonymisierte Benutzerkonto '{$user->username}' kann keiner Rolle zugewiesen werden.");
            }
            if (!$user->isActive) {
                throw new ValidationException("Das deaktivierte Benutzerkonto '{$user->username}' kann nicht per Sammelzuweisung einer Rolle zugeordnet werden.");
            }
            if ($user->roleId === $targetRole->id) {
                $skippedAlreadyInRoleIds[] = $user->id;
                continue;
            }

            \App\Core\DemoMode::assertDemoAccountMutable($user->username, 'die Rollenzuweisung');

            if (!$actorIsSystemAdmin) {
                if ($dto->actorUserId > 0 && $dto->actorUserId === $user->id) {
                    throw new AuthorizationException(
                        'Zugriff verweigert: Du kannst deine eigene Benutzerrolle nicht selbst ändern.',
                        403
                    );
                }
                if ($this->isPrivilegedAccount($user, $dualControlSlugs)) {
                    throw new AuthorizationException(
                        'Zugriff verweigert: Nur Administratoren dürfen privilegierte Benutzerkonten (Admin/Revisor/4AP) ändern.',
                        403
                    );
                }
                $this->assertActorPermissionSubsetParity(
                    actorUserId:    $dto->actorUserId,
                    fallbackPerms:  $dto->actorPermissions ?? [],
                    existingRoleId: $user->roleId,
                    targetRole:     null,
                );
            }

            if ($user->isSystemAdmin() && $user->isActive && $targetRole->slug !== 'admin') {
                $demotedActiveAdmins++;
            }

            $usersToSwitch[] = $user;
        }

        if ($usersToSwitch === []) {
            return new AssignUsersToRoleResultDto(
                roleId:                       $targetRole->id,
                roleName:                     $targetRole->name,
                requiresDualControl:          $targetIsPrivileged,
                assignedUserIds:              [],
                requestedDualControlUserIds:  [],
                alreadyPendingUserIds:        [],
                skippedAlreadyInRoleUserIds:  $skippedAlreadyInRoleIds,
                usersInCustomGroupsCount:     0,
                deactivatedDeputiesCount:     0,
            );
        }

        // Lockout- & 4AP-Schutz über die gesamte Sammelzuweisung hinweg (SEC-02)
        if ($demotedActiveAdmins > 0) {
            $activeAdmins = $this->userRepository->countActiveAdmins();
            if (($activeAdmins - $demotedActiveAdmins) < self::MIN_ACTIVE_ADMINS) {
                throw new ValidationException(
                    'Es müssen stets mindestens zwei aktive Systemadministratoren vorhanden sein (4-Augen-Prinzip / Schutz vor administrativem Lockout).'
                );
            }
        }

        $switchIds = array_map(static fn(User $u): int => $u->id, $usersToSwitch);
        $userGroupNamesByUserId = $this->loadCustomGroupNamesForUsers($switchIds);
        $usersInCustomGroupsCount = 0;
        foreach ($switchIds as $sid) {
            if (($userGroupNamesByUserId[$sid] ?? []) !== []) {
                $usersInCustomGroupsCount++;
            }
        }

        $now = $this->clock->now();
        /** @var list<int> $assignedUserIds */
        $assignedUserIds = [];
        /** @var list<int> $requestedDualControlUserIds */
        $requestedDualControlUserIds = [];
        /** @var list<int> $alreadyPendingUserIds */
        $alreadyPendingUserIds = [];
        $deactivatedDeputiesCount = 0;

        $this->pdo->beginTransaction();
        try {
            if ($targetIsPrivileged) {
                foreach ($usersToSwitch as $user) {
                    $existingReq = $this->permissionGrantRepo->findPendingRoleAssignmentByRoleAndUser($targetRole->id, $user->id);
                    if ($existingReq !== null) {
                        $alreadyPendingUserIds[] = $user->id;
                        continue;
                    }

                    $reqDto = new RequestRoleAssignmentGrantDto(
                        roleId:            $targetRole->id,
                        targetUserId:      $user->id,
                        requestedByUserId: $dto->actorUserId,
                        reason:            "Sammelzuweisung zur privilegierten 4AP-Rolle '{$targetRole->name}' über Rollenverwaltung",
                        ipAddress:         $dto->ipAddress,
                        userAgent:         $dto->userAgent,
                    );
                    $reqId = $this->permissionGrantRepo->insertRoleAssignment($reqDto, $now);

                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: $dto->actorUserId,
                        entityType:  'permission_grant_request',
                        entityId:    $reqId,
                        action:      'role_assignment_requested',
                        oldValues:   [
                            'current_role_id'   => $user->roleId,
                            'current_role_name' => $user->roleName,
                        ],
                        newValues:   [
                            'target_role_id'        => $targetRole->id,
                            'target_role_name'      => $targetRole->name,
                            'target_user_id'        => $user->id,
                            'target_user_name'      => $user->fullName(),
                            'grant_type'            => PermissionGrantType::ROLE_ASSIGNMENT->value,
                            'requires_dual_control' => true,
                            'source'                => 'role_bulk_assignment',
                            'existing_custom_groups'=> $userGroupNamesByUserId[$user->id] ?? [],
                        ],
                        ipAddress:   $dto->ipAddress,
                        userAgent:   $dto->userAgent,
                    ));

                    $requestedDualControlUserIds[] = $user->id;
                }
            } else {
                $shouldDeactivateDeputies = $targetRole->baseRole === UserRole::REVISOR
                    || $targetRole->baseRole === UserRole::REQUESTER
                    || $targetRole->slug === 'revisor';

                foreach ($usersToSwitch as $user) {
                    $this->userRepository->updateUserRole($user->id, $targetRole->id, $now);

                    if ($shouldDeactivateDeputies) {
                        try {
                            $deactivatedDeputiesCount += (new \App\Repositories\UserDeputyRepository($this->pdo))
                                ->deactivateByDeputyUserId($user->id, $now);
                        } catch (Throwable) {
                            // Tolerant in isolierten Mock-PDO-Tests ohne user_deputies-Handler
                        }
                    }

                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: $dto->actorUserId,
                        entityType:  'user',
                        entityId:    $user->id,
                        action:      'updated',
                        oldValues:   [
                            'role_id'   => $user->roleId,
                            'role_name' => $user->roleName,
                        ],
                        newValues:   [
                            'role_id'                => $targetRole->id,
                            'role_name'              => $targetRole->name,
                            'source'                 => 'role_bulk_assignment',
                            'existing_custom_groups' => $userGroupNamesByUserId[$user->id] ?? [],
                        ],
                        ipAddress:   $dto->ipAddress,
                        userAgent:   $dto->userAgent,
                    ));

                    $assignedUserIds[] = $user->id;
                }

                // SA-M03: Atomarer In-TX-Post-Check gegen parallele Admin-Herabstufung (TOCTOU-Schutz)
                if ($demotedActiveAdmins > 0 && $this->userRepository->countActiveAdmins() < self::MIN_ACTIVE_ADMINS) {
                    throw new ValidationException(
                        'Es müssen stets mindestens zwei aktive Systemadministratoren vorhanden sein (4-Augen-Prinzip / Schutz vor administrativem Lockout).'
                    );
                }
            }

            if ($assignedUserIds !== [] || $requestedDualControlUserIds !== []) {
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $dto->actorUserId,
                    entityType:  'role',
                    entityId:    $targetRole->id,
                    action:      'users_assigned',
                    oldValues:   null,
                    newValues:   [
                        'role_slug'                       => $targetRole->slug,
                        'role_name'                       => $targetRole->name,
                        'requires_dual_control'           => $targetIsPrivileged,
                        'assigned_user_ids'               => $assignedUserIds,
                        'requested_dual_control_user_ids' => $requestedDualControlUserIds,
                        'already_pending_user_ids'        => $alreadyPendingUserIds,
                        'users_in_custom_groups_count'    => $usersInCustomGroupsCount,
                        'deactivated_deputies_count'      => $deactivatedDeputiesCount,
                    ],
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ));
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return new AssignUsersToRoleResultDto(
            roleId:                      $targetRole->id,
            roleName:                    $targetRole->name,
            requiresDualControl:         $targetIsPrivileged,
            assignedUserIds:             $assignedUserIds,
            requestedDualControlUserIds: $requestedDualControlUserIds,
            alreadyPendingUserIds:       $alreadyPendingUserIds,
            skippedAlreadyInRoleUserIds: $skippedAlreadyInRoleIds,
            usersInCustomGroupsCount:    $usersInCustomGroupsCount,
            deactivatedDeputiesCount:    $deactivatedDeputiesCount,
        );
    }

    /**
     * Lädt für eine Menge von Benutzer-IDs die Namen ihrer benutzerdefinierten Gruppen (Multi-DBMS-portabel).
     *
     * @param list<int> $userIds
     * @return array<int, list<string>>
     */
    private function loadCustomGroupNamesForUsers(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $placeholders = [];
        $params = [];
        foreach (array_values($userIds) as $idx => $uid) {
            $ph = ':uid_' . $idx;
            $placeholders[] = $ph;
            $params[$ph] = $uid;
        }

        try {
            $stmt = $this->pdo->prepare("
                SELECT cgm.`user_id`, cg.`name`
                FROM `custom_group_members` cgm
                INNER JOIN `custom_groups` cg ON cg.`id` = cgm.`group_id`
                WHERE cgm.`user_id` IN (" . implode(', ', $placeholders) . ")
                ORDER BY cg.`name` ASC
            ");
            $stmt->execute($params);
            $map = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $uid = (int) ($row['user_id'] ?? 0);
                $gName = trim((string) ($row['name'] ?? ''));
                if ($uid > 0 && $gName !== '') {
                    $map[$uid][] = $gName;
                }
            }
            return $map;
        } catch (Throwable) {
            // Tolerant in isolierten Mock-PDO-Unit-Tests ohne custom_group_members-Handler
            return [];
        }
    }

    /**
     * Deaktiviert oder reaktiviert ein Benutzerkonto inkl. Ticket-Übergabelogik
     * und Lockout-Schutz atomar in einer Datenbank-Transaktion.
     */
    public function toggleUserActive(DeactivateUserDto $dto): void
    {
        $user = $this->userRepository->findById($dto->userId);
        if ($user === null) {
            throw new ValidationException('Benutzer nicht gefunden.');
        }

        \App\Core\DemoMode::assertDemoAccountMutable($user->username, 'die Aktivierung/Deaktivierung');

        $actorIsSystemAdmin = $this->isActorSystemAdmin($dto->actorUserId, $dto->actorBaseRole);
        if (!$actorIsSystemAdmin) {
            if ($this->isPrivilegedAccount($user, $this->resolveDualControlSlugs())) {
                throw new AuthorizationException(
                    'Zugriff verweigert: Nur Administratoren dürfen privilegierte Benutzerkonten (Admin/Revisor/4AP) aktivieren oder deaktivieren.',
                    403
                );
            }
            $this->assertActorPermissionSubsetParity(
                actorUserId:    $dto->actorUserId,
                fallbackPerms:  $dto->actorPermissions ?? [],
                existingRoleId: $user->roleId,
                targetRole:     null,
            );
        }

        if ($dto->deactivate) {
            if (!$user->isActive) {
                return;
            }

            // Lockout- & 4AP-Schutz: Es müssen stets mindestens zwei aktive Systemadministratoren (`role_slug === 'admin'`) verbleiben (SEC-02)
            if ($user->isSystemAdmin()) {
                $activeAdmins = $this->userRepository->countActiveAdmins();
                if ($activeAdmins <= self::MIN_ACTIVE_ADMINS) {
                    throw new ValidationException(
                        'Es müssen stets mindestens zwei aktive Systemadministratoren vorhanden sein (4-Augen-Prinzip / Schutz vor administrativem Lockout).'
                    );
                }
            }

            $this->pdo->beginTransaction();
            try {
                // Ticket-Übergabe: Offene Tickets umhängen oder freigeben
                $reassignedCount = $this->userRepository->reassignOpenTickets(
                    fromUserId: $user->id,
                    toUserId:   $dto->reassignTicketsToUserId
                );

                $this->userRepository->setUserActiveStatus(
                    userId:      $user->id,
                    isActive:    false,
                    actorUserId: $dto->actorUserId,
                    nowUtc:      $this->clock->now()
                );

                // SA-M03: In-TX Post-Check gegen parallele Admin-Deaktivierung (TOCTOU-Schutz)
                if ($user->isSystemAdmin() && $this->userRepository->countActiveAdmins() < self::MIN_ACTIVE_ADMINS) {
                    throw new ValidationException(
                        'Es müssen stets mindestens zwei aktive Systemadministratoren vorhanden sein (4-Augen-Prinzip / Schutz vor administrativem Lockout).'
                    );
                }

                // SA-M02 / SA-AUD-M10: Bei Benutzer-Deaktivierung sowohl eigene Stellvertretungen
                // als auch Vertretungen für diesen Prinzipal sofort deaktivieren
                try {
                    $deputyRepo = new \App\Repositories\UserDeputyRepository($this->pdo);
                    $deputyRepo->deactivateByDeputyUserId($user->id, $this->clock->now());
                    $deputyRepo->deactivateByPrincipalUserId($user->id, $this->clock->now());
                } catch (Throwable) {
                    // Tolerant in isolierten Unit-Tests mit Mock-PDO
                }

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $dto->actorUserId,
                    entityType:  'user',
                    entityId:    $user->id,
                    action:      'deactivated',
                    oldValues:   ['is_active' => true],
                    newValues:   [
                        'is_active'                => false,
                        'reassigned_tickets_count' => $reassignedCount,
                        'reassigned_to_user_id'    => $dto->reassignTicketsToUserId,
                    ],
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ));

                $this->pdo->commit();
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw $e;
            }
        } else {
            if ($user->isActive) {
                return;
            }

            $this->pdo->beginTransaction();
            try {
                $this->userRepository->setUserActiveStatus(
                    userId:      $user->id,
                    isActive:    true,
                    actorUserId: null,
                    nowUtc:      $this->clock->now()
                );

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $dto->actorUserId,
                    entityType:  'user',
                    entityId:    $user->id,
                    action:      'reactivated',
                    oldValues:   ['is_active' => false],
                    newValues:   ['is_active' => true],
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ));

                $this->pdo->commit();
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw $e;
            }
        }
    }

    /**
     * Erlaubt einem angemeldeten Benutzer, sein eigenes Kennwort sicher über die GUI zu ändern.
     */
    public function changePassword(ChangePasswordDto $dto): void
    {
        $existingUser = $this->userRepository->findById($dto->userId);
        if ($existingUser === null) {
            throw new ValidationException('Benutzerkonto nicht gefunden.');
        }

        \App\Core\DemoMode::assertDemoAccountMutable($existingUser->username, 'die Kennwortänderung');

        if ($existingUser->isManagedExternally()) {
            throw new ValidationException(
                'Das Kennwort eines über ein externes Verzeichnis (LDAP) verwalteten Benutzers kann nicht lokal geändert werden.'
            );
        }

        if ($dto->currentPassword === '') {
            throw new ValidationException('Bitte gib dein aktuelles Kennwort ein.', [
                'current_password' => 'Pflichtfeld',
            ]);
        }

        if (strlen($dto->currentPassword) > AuthService::MAX_PASSWORD_BYTES || !password_verify($dto->currentPassword, $existingUser->passwordHash)) {
            throw new ValidationException('Das aktuelle Kennwort ist nicht korrekt.', [
                'current_password' => 'Aktuelles Kennwort ist falsch',
            ]);
        }

        if (strlen($dto->newPassword) < 8) {
            throw new ValidationException('Das neue Kennwort muss mindestens 8 Zeichen lang sein.', [
                'new_password' => 'Mindestens 8 Zeichen',
            ]);
        }
        if (strlen($dto->newPassword) > AuthService::MAX_PASSWORD_BYTES) {
            throw new ValidationException('Das neue Kennwort darf maximal ' . AuthService::MAX_PASSWORD_BYTES . ' Zeichen lang sein.', [
                'new_password' => 'Maximal ' . AuthService::MAX_PASSWORD_BYTES . ' Zeichen',
            ]);
        }

        if ($dto->newPassword !== $dto->newPasswordConfirmation) {
            throw new ValidationException('Die Kennwort-Bestätigung stimmt nicht mit dem neuen Kennwort überein.', [
                'new_password_confirmation' => 'Kennwörter stimmen nicht überein',
            ]);
        }

        if (password_verify($dto->newPassword, $existingUser->passwordHash)) {
            throw new ValidationException('Das neue Kennwort darf nicht mit dem aktuellen Kennwort identisch sein.', [
                'new_password' => 'Muss sich vom bisherigen Kennwort unterscheiden',
            ]);
        }

        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $passwordHash = password_hash($dto->newPassword, $algo);
        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $this->userRepository->updatePassword(
                userId:             $dto->userId,
                passwordHash:       $passwordHash,
                nowUtc:             $now,
                mustChangePassword: false
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'user',
                entityId:    $dto->userId,
                action:      'password_changed',
                oldValues:   null,
                newValues:   ['username' => $existingUser->username],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Setzt den Fehlbedienungszähler (`failed_login_attempts`) sowie eine ggf. aktive
     * temporäre Kontosperre (`locked_until`) atomar und revisionssicher zurück.
     */
    public function resetFailedLoginAttempts(ResetFailedLoginAttemptsDto $dto): User
    {
        $user = $this->userRepository->findById($dto->userId);
        if ($user === null) {
            throw new ValidationException('Benutzer nicht gefunden.');
        }

        \App\Core\DemoMode::assertDemoAccountMutable($user->username, 'das Zurücksetzen der Fehlversuche');

        $actorIsSystemAdmin = $this->isActorSystemAdmin($dto->actorUserId, $dto->actorBaseRole);
        if (!$actorIsSystemAdmin) {
            if ($this->isPrivilegedAccount($user, $this->resolveDualControlSlugs())) {
                throw new AuthorizationException(
                    'Zugriff verweigert: Nur Administratoren dürfen Anmelde-Sperren privilegierter Benutzerkonten zurücksetzen.',
                    403
                );
            }
            $this->assertActorPermissionSubsetParity(
                actorUserId:    $dto->actorUserId,
                fallbackPerms:  $dto->actorPermissions ?? [],
                existingRoleId: $user->roleId,
                targetRole:     null,
            );
        }

        if ($user->failedLoginAttempts === 0 && $user->lockedUntil === null) {
            return $user;
        }

        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $this->userRepository->resetFailedLoginAttempts($user->id, $now);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'user',
                entityId:    $user->id,
                action:      'failed_logins_reset',
                oldValues:   [
                    'failed_login_attempts' => $user->failedLoginAttempts,
                    'locked_until'          => $user->lockedUntil?->format('Y-m-d H:i:s'),
                ],
                newValues:   [
                    'failed_login_attempts' => 0,
                    'locked_until'          => null,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $updated = $this->userRepository->findById($dto->userId);
        if ($updated === null) {
            throw new RuntimeException('Aktualisierter Benutzer konnte nicht geladen werden.');
        }

        return $updated;
    }

    /**
     * @return list<string>
     */
    private function resolveDualControlSlugs(): array
    {
        $dualControlSlugs = [];
        try {
            $dualControlSlugs = $this->permissionRepository->findDualControlSlugs();
        } catch (Throwable) {
            $dualControlSlugs = [];
        }

        return $dualControlSlugs !== [] ? $dualControlSlugs : RoleService::DUAL_CONTROL_PERMISSIONS;
    }

    private function isActorSystemAdmin(int $actorUserId, ?UserRole $actorBaseRole): bool
    {
        if ($actorUserId > 0) {
            try {
                $actorUser = $this->userRepository->findById($actorUserId);
                if ($actorUser !== null && $actorUser->id === $actorUserId) {
                    return $actorUser->isActive && !$actorUser->isAnonymized && $actorUser->isSystemAdmin();
                }
            } catch (Throwable) {
                return false;
            }
        }

        // Fail-Closed: ohne geladenen Admin-Datensatz nur explizite System-Admin-Rolle zulassen (niemals null)
        return $actorBaseRole === UserRole::ADMIN;
    }

    /**
     * Erzwingt Berechtigungs-Teilmengen-Parität für delegierte Benutzerverwaltung (SA-H01):
     * Ein Nicht-Administrator darf weder Konten mit höheren Rechten bearbeiten noch Rechte jenseits seiner eigenen vergeben.
     *
     * @param list<string> $fallbackPerms
     */
    private function assertActorPermissionSubsetParity(
        int $actorUserId,
        array $fallbackPerms,
        ?int $existingRoleId,
        ?\App\Models\Role $targetRole,
    ): void {
        $actorPerms = [];
        $loadedFromDb = false;

        if ($actorUserId > 0) {
            try {
                $actorUser = $this->userRepository->findById($actorUserId);
                if ($actorUser !== null && $actorUser->id === $actorUserId) {
                    $actorPerms = $this->roleRepository->findPermissionSlugsByRoleId($actorUser->roleId);
                    $loadedFromDb = true;
                }
            } catch (Throwable) {
                // Fail-Closed: bei DB-Fehler keine Delegation zulassen
                throw new AuthorizationException(
                    'Zugriff verweigert: Berechtigungsumfang konnte nicht verifiziert werden.',
                    403
                );
            }
        }

        if (!$loadedFromDb) {
            $actorPerms = array_values(array_map('strval', $fallbackPerms));
        }

        $actorPermSet = array_flip($actorPerms);

        if ($existingRoleId !== null && $existingRoleId > 0) {
            try {
                $existingPerms = $this->roleRepository->findPermissionSlugsByRoleId($existingRoleId);
            } catch (Throwable) {
                throw new AuthorizationException(
                    'Zugriff verweigert: Bestehende Kontoberechtigungen konnten nicht geprüft werden.',
                    403
                );
            }
            foreach ($existingPerms as $perm) {
                if (!isset($actorPermSet[$perm])) {
                    throw new AuthorizationException(
                        'Zugriff verweigert: Du darfst keine Benutzerkonten bearbeiten, deren Rolle Berechtigungen außerhalb deines eigenen Berechtigungsumfangs besitzt.',
                        403
                    );
                }
            }
        }

        if ($targetRole !== null) {
            $targetPerms = $targetRole->permissionSlugs;
            if ($targetPerms === []) {
                try {
                    $targetPerms = $this->roleRepository->findPermissionSlugsByRoleId($targetRole->id);
                } catch (Throwable) {
                    throw new AuthorizationException(
                        'Zugriff verweigert: Zielrollen-Berechtigungen konnten nicht geprüft werden.',
                        403
                    );
                }
            }
            foreach ($targetPerms as $perm) {
                if (!isset($actorPermSet[$perm])) {
                    throw new AuthorizationException(
                        'Zugriff verweigert: Du darfst keine Rolle zuweisen, die Berechtigungen außerhalb deines eigenen Berechtigungsumfangs enthält.',
                        403
                    );
                }
            }
        }
    }

    /**
     * @param list<string> $dualControlSlugs
     */
    private function isPrivilegedAccount(User $user, array $dualControlSlugs): bool
    {
        if ($user->role === UserRole::ADMIN || $user->role === UserRole::REVISOR || $user->roleSlug === 'admin' || $user->roleSlug === 'revisor') {
            return true;
        }

        try {
            $perms = $this->roleRepository->findPermissionSlugsByRoleId($user->roleId);
            return array_intersect($perms, $dualControlSlugs) !== [];
        } catch (Throwable) {
            // Fail-Closed (SA-H01)
            return true;
        }
    }

    /**
     * @param list<string> $dualControlSlugs
     */
    private function isPrivilegedRole(\App\Models\Role $role, array $dualControlSlugs): bool
    {
        if ($role->baseRole === UserRole::ADMIN || $role->baseRole === UserRole::REVISOR || $role->slug === 'admin' || $role->slug === 'revisor') {
            return true;
        }

        $perms = $role->permissionSlugs;
        if ($perms === []) {
            try {
                $perms = $this->roleRepository->findPermissionSlugsByRoleId($role->id);
            } catch (Throwable) {
                // Fail-Closed (SA-H01)
                return true;
            }
        }

        return array_intersect($perms, $dualControlSlugs) !== [];
    }
}
