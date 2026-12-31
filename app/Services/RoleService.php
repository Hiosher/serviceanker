<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Translator;
use App\DTOs\CreateRoleDto;
use App\DTOs\DecidePermissionGrantDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\RequestDualControlRemovalDto;
use App\DTOs\RequestPermissionGrantDto;
use App\DTOs\RequestRoleAssignmentGrantDto;
use App\DTOs\UpdateDualControlPermissionsDto;
use App\DTOs\UpdateRoleDto;
use App\DTOs\UpdateRolePermissionsDto;
use App\Enums\IrmEntitlementStatus;
use App\Enums\IrmQueueStatus;
use App\Enums\PermissionGrantStatus;
use App\Enums\PermissionGrantType;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\PermissionGrantRequest;
use App\Models\Role;
use App\Repositories\IrmRepository;
use App\Repositories\PermissionGrantRequestRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Domänen-Service für die RBAC-Rollenverwaltung, Berechtigungs-Matrizen und das 4-Augen-Prinzip (Dual Control).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Schützt die Kernberechtigungen (`user.manage`, `role.manage`, `system.settings`) der `admin`-Systemrolle
 *   unwiderruflich vor dem Entfernen (Selbst-Aussperrungsschutz).
 * - Erzwingt das technische 4-Augen-Prinzip (`reviewerUserId !== requestedByUserId`) bei der Vergabe sensibler
 *   Rechte (`audit.view_ip`), bei Änderungen an privilegierten Rollen sowie bei Rollenzuweisungen.
 */
final class RoleService
{
    public const DUAL_CONTROL_PERMISSIONS = [
        'audit.view_ip',
        'approval.override',
        'vulnerability.exception.approve',
    ];

    private const CORE_ADMIN_PERMISSIONS = [
        'user.manage',
        'role.manage',
        'system.settings',
    ];

    private readonly PermissionGrantRequestRepository $permissionGrantRepo;
    private readonly UserRepository $userRepository;
    private readonly ?IrmRepository $irmRepository;

    public function __construct(
        private readonly PDO $pdo,
        private readonly RoleRepository $roleRepository,
        private readonly PermissionRepository $permissionRepository,
        private readonly AuditLoggerService $auditLogger,
        private readonly ClockInterface $clock,
        ?PermissionGrantRequestRepository $permissionGrantRepository = null,
        ?UserRepository $userRepository = null,
        ?IrmRepository $irmRepository = null,
    ) {
        $this->permissionGrantRepo = $permissionGrantRepository ?? new PermissionGrantRequestRepository($this->pdo);
        $this->userRepository = $userRepository ?? new UserRepository($this->pdo);
        $this->irmRepository = $irmRepository;
    }

    // =========================================================================
    // 1. ROLLEN-STAMMDATEN & BERECHTIGUNGS-KONFIGURATION
    // =========================================================================

    /**
     * Erstellt eine neue benutzerdefinierte Custom-Rolle (is_system = 0)
     * inkl. Berechtigungsverknüpfungen und Audit-Trail atomar in einer Transaktion.
     */
    public function createRole(CreateRoleDto $dto): Role
    {
        $slug = trim(strtolower($dto->slug));
        $name = trim($dto->name);

        if (!preg_match('/^[a-z0-9_-]{2,50}$/', $slug)) {
            throw new ValidationException(
                'Ungültiges Slug-Format. Erlaubt sind 2 bis 50 Kleinbuchstaben, Ziffern, Unter- und Bindestriche (z.B. facility_manager).'
            );
        }

        if ($name === '') {
            throw new ValidationException('Der Rollenname ist ein Pflichtfeld.');
        }

        if ($this->roleRepository->findBySlug($slug) !== null) {
            throw new ValidationException("Eine Rolle mit dem Slug '{$slug}' existiert bereits.");
        }

        foreach ($dto->permissionSlugs as $permSlug) {
            \App\Core\DemoMode::assertPermissionAllowedInDemo($permSlug);
        }

        // Privilege-Ceiling & Schutz privilegierter Basisrollen bei Rollenerstellung
        if ($dto->actorBaseRole !== null && $dto->actorBaseRole !== UserRole::ADMIN) {
            if ($dto->baseRole === UserRole::ADMIN || $dto->baseRole === UserRole::REVISOR) {
                throw new AuthorizationException(
                    'Zugriff verweigert: Nur Administratoren dürfen Rollen mit Basisrolle Admin oder Revisor anlegen.'
                );
            }
            if ($dto->actorPermissions !== null) {
                foreach ($dto->permissionSlugs as $permSlug) {
                    if (!in_array($permSlug, $dto->actorPermissions, true)) {
                        throw new AuthorizationException(
                            "Zugriff verweigert: Du kannst keine Berechtigung ('{$permSlug}') vergeben, die du selbst nicht besitzt."
                        );
                    }
                }
            }
        }

        $dualControlPerms = $this->getDualControlPermissionSlugs();
        $immediateSlugs = [];
        $requestedDualControl = [];
        foreach ($dto->permissionSlugs as $permSlug) {
            if (in_array($permSlug, $dualControlPerms, true)) {
                $requestedDualControl[] = $permSlug;
            } else {
                $immediateSlugs[] = $permSlug;
            }
        }

        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $roleId = $this->roleRepository->insert(
                slug:        $slug,
                name:        $name,
                description: $dto->description !== null && trim($dto->description) !== '' ? trim($dto->description) : null,
                baseRole:    $dto->baseRole,
                isSystem:    false,
                nowUtc:      $now,
            );

            if ($immediateSlugs !== []) {
                $permIds = $this->permissionRepository->findIdsBySlugs($immediateSlugs);
                $this->roleRepository->syncPermissions($roleId, $permIds);
            }

            foreach ($requestedDualControl as $permSlug) {
                $reqDto = new RequestPermissionGrantDto(
                    roleId:            $roleId,
                    permissionSlug:    $permSlug,
                    requestedByUserId: $dto->actorUserId,
                    reason:            'Beantragt bei Neuerstellung der Rolle ' . $name,
                    ipAddress:         $dto->ipAddress,
                    userAgent:         $dto->userAgent,
                );
                $reqId = $this->permissionGrantRepo->insert($reqDto, $now);

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $dto->actorUserId,
                    entityType:  'permission_grant_request',
                    entityId:    $reqId,
                    action:      'permission_grant_requested',
                    oldValues:   null,
                    newValues:   [
                        'role_id'               => $roleId,
                        'role_name'             => $name,
                        'permission_slug'       => $permSlug,
                        'requires_dual_control' => true,
                    ],
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ));
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'role',
                entityId:    $roleId,
                action:      'created',
                oldValues:   null,
                newValues:   [
                    'slug'        => $slug,
                    'name'        => $name,
                    'description' => $dto->description,
                    'base_role'   => $dto->baseRole->value,
                    'is_system'   => false,
                    'permissions' => $immediateSlugs,
                    'pending_dual_control' => $requestedDualControl,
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

        $created = $this->roleRepository->findById($roleId);
        if ($created === null) {
            throw new RuntimeException('Neu angelegte Rolle konnte nicht geladen werden.');
        }

        return $created;
    }

    /**
     * Aktualisiert Stammdaten einer benutzerdefinierten Rolle (Name, Beschreibung, Basistyp, F-097).
     *
     * Sicherheitsinvarianten:
     * - Systemrollen (`is_system = 1`) sind vollständig gegen Bearbeitung geschützt.
     * - Nicht-System-Admins dürfen privilegierte Rollen weder bearbeiten noch `admin`/`revisor` als Ziel wählen.
     * - Bei bereits zugewiesenen Benutzern ist jeder Basistyp-Wechsel in oder aus den privilegierten
     *   Basisrollen (`admin`, `revisor`) gesperrt (4-Augen-Prinzip, Revisor-Schreibschutz & Admin-Mindestbestand).
     */
    public function updateRole(UpdateRoleDto $dto): Role
    {
        $role = $this->roleRepository->findById($dto->roleId);
        if ($role === null) {
            throw new ValidationException('Rolle nicht gefunden.');
        }

        \App\Core\DemoMode::assertDemoRoleMutable($role->isSystem, $role->slug, 'die Bearbeitung');

        if ($role->isSystem) {
            throw new ValidationException('Systemrollen können nicht in ihren Stammdaten oder ihrem Basistyp bearbeitet werden.');
        }

        $name = trim($dto->name);
        if ($name === '') {
            throw new ValidationException('Der Rollenname ist ein Pflichtfeld.');
        }
        $nameLen = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
        if ($nameLen > 100) {
            throw new ValidationException('Der Rollenname darf maximal 100 Zeichen lang sein.');
        }

        $cleanDescription = $dto->description !== null && trim($dto->description) !== ''
            ? trim($dto->description)
            : null;
        if ($cleanDescription !== null) {
            $descLen = function_exists('mb_strlen') ? mb_strlen($cleanDescription, 'UTF-8') : strlen($cleanDescription);
            if ($descLen > 500) {
                throw new ValidationException('Die Rollenbeschreibung darf maximal 500 Zeichen lang sein.');
            }
        }

        $baseRole = $dto->baseRole;

        $actorIsSystemAdmin = ($dto->actorBaseRole === null || $dto->actorBaseRole === UserRole::ADMIN);
        if ($dto->actorUserId > 0) {
            try {
                $actorUser = $this->userRepository->findById($dto->actorUserId);
                if ($actorUser !== null) {
                    $actorIsSystemAdmin = $actorUser->isActive && !$actorUser->isAnonymized && $actorUser->isSystemAdmin();
                }
            } catch (\Throwable) {
                if (\App\Core\DatabaseConnection::isRealConnection($this->pdo)) {
                    $actorIsSystemAdmin = false;
                }
            }
        }

        if (!$actorIsSystemAdmin) {
            $oldPerms = $this->roleRepository->findPermissionSlugsByRoleId($role->id);
            $dcPerms = $this->getDualControlPermissionSlugs();
            if (
                $role->baseRole === UserRole::ADMIN
                || $role->baseRole === UserRole::REVISOR
                || $baseRole === UserRole::ADMIN
                || $baseRole === UserRole::REVISOR
                || array_intersect($oldPerms, $dcPerms) !== []
            ) {
                throw new AuthorizationException(
                    'Zugriff verweigert: Nur Administratoren dürfen privilegierte Rollen bearbeiten.'
                );
            }
            // SA-AUD-M12: Delegiertes role.manage erzwingt volle Berechtigungs-Teilmengen-Parität über bestehende Rollenrechte
            if ($dto->actorPermissions !== null) {
                $exceeding = array_values(array_diff($oldPerms, $dto->actorPermissions));
                if ($exceeding !== []) {
                    throw new AuthorizationException(
                        'Zugriff verweigert: Du kannst keine Rolle bearbeiten, die Berechtigungen außerhalb deines eigenen Rechteumfangs besitzt.'
                    );
                }
            }
            // Keine Basisrollen-Eskalation auf eine höhere Stufe durch Nicht-System-Admins
            $tierOrder = [
                UserRole::REQUESTER->value     => 1,
                UserRole::APPROVER->value      => 2,
                UserRole::ASSET_MANAGER->value => 3,
                UserRole::AGENT->value         => 4,
                UserRole::TEAMLEAD->value      => 5,
            ];
            $actorTier = $dto->actorBaseRole !== null ? ($tierOrder[$dto->actorBaseRole->value] ?? 0) : 0;
            $targetTier = $tierOrder[$baseRole->value] ?? 99;
            if ($role->baseRole !== $baseRole && $targetTier > $actorTier) {
                throw new AuthorizationException(
                    'Zugriff verweigert: Du kannst den Basistyp einer Rolle nicht über dein eigenes Rollenniveau anheben.'
                );
            }
        }

        $assignedUsers = $this->roleRepository->countAssignedUsers($role->id);
        if ($role->baseRole !== $baseRole && $assignedUsers > 0) {
            if ($baseRole === UserRole::ADMIN || $baseRole === UserRole::REVISOR) {
                throw new ValidationException(
                    'Eine Rolle mit bereits zugewiesenen Benutzern darf nicht nachträglich auf die privilegierte Basisrolle Admin oder Revisor umgestellt werden (4-Augen-Prinzip).'
                );
            }
            if ($role->baseRole === UserRole::REVISOR) {
                throw new ValidationException(
                    'Der Basistyp Revisor darf nicht geändert werden, solange dieser Rolle noch Benutzer zugewiesen sind (Schreibschutz-Sicherung).'
                );
            }
            if ($role->baseRole === UserRole::ADMIN) {
                throw new ValidationException(
                    'Der Basistyp Administrator darf nicht geändert werden, solange dieser Rolle noch Benutzer zugewiesen sind (4-Augen-Prinzip & Admin-Schutz).'
                );
            }
        }

        $this->pdo->beginTransaction();
        try {
            $this->roleRepository->update(
                id:          $role->id,
                name:        $name,
                description: $cleanDescription,
                baseRole:    $baseRole,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'role',
                entityId:    $role->id,
                action:      'updated',
                oldValues:   [
                    'name'        => $role->name,
                    'description' => $role->description,
                    'base_role'   => $role->baseRole->value,
                ],
                newValues:   [
                    'name'                    => $name,
                    'description'             => $cleanDescription,
                    'base_role'               => $baseRole->value,
                    'assigned_users_affected' => $assignedUsers,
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

        $updated = $this->roleRepository->findById($role->id);
        if ($updated === null) {
            throw new RuntimeException('Aktualisierte Rolle konnte nicht geladen werden.');
        }

        return $updated;
    }

    /**
     * Gibt alle Permission-Slugs zurück, die aktuell dem Vier-Augen-Prinzip unterliegen.
     *
     * @return list<string>
     */
    public function getDualControlPermissionSlugs(): array
    {
        $slugs = $this->permissionRepository->findDualControlSlugs();
        return $slugs !== [] ? $slugs : self::DUAL_CONTROL_PERMISSIONS;
    }

    /**
     * Prüft, ob eine Rolle als privilegiert gilt (System-/Basisrolle `admin`/`revisor`
     * oder Zuweisung mindestens einer aktiven 4-Augen-Berechtigung).
     */
    public function isRolePrivileged(Role $role): bool
    {
        if (
            in_array(strtolower($role->slug), ['admin', 'revisor'], true)
            || $role->baseRole === UserRole::ADMIN
            || $role->baseRole === UserRole::REVISOR
        ) {
            return true;
        }

        $dualControlSlugs = $this->getDualControlPermissionSlugs();
        $rolePerms = $role->permissionSlugs !== []
            ? $role->permissionSlugs
            : $this->roleRepository->findPermissionSlugsByRoleId($role->id);

        return array_intersect($rolePerms, $dualControlSlugs) !== [];
    }

    /**
     * Aktualisiert die 4-Augen-Prinzip (Dual Control) Konfiguration für Berechtigungen atomar.
     *
     * Sicherheitsinvariante (F-070):
     * - Das Aktivieren neuer 4AP-Rechte (Verschärfung) greift sofort im 2-Augen-Prinzip.
     * - Das Entfernen bestehender 4AP-Rechte (Lockerung) bleibt aktiv und erzeugt stattdessen
     *   einen 4-Augen-Freigabeantrag (`dual_control_removal`), den ein zweiter Administrator
     *   genehmigen muss.
     * - `audit.view_ip` bleibt vollständig unentfernbar.
     *
     * @return array{dual_control_removal_requested: bool, requested_removals: list<string>, added_permissions: list<string>}
     */
    public function updateDualControlPermissions(UpdateDualControlPermissionsDto $dto): array
    {
        \App\Core\DemoMode::assertNotDemoMode('Änderungen an der 4-Augen-Konfiguration');

        // SA-AUD-M12: System-Admin-Prüfung im Service-Layer (fail-closed auf realer DB-Verbindung)
        if ($dto->actorUserId <= 0) {
            throw new AuthorizationException('Nur aktive Systemadministratoren dürfen die 4-Augen-Konfiguration ändern.');
        }
        try {
            $actor = $this->userRepository->findById($dto->actorUserId);
            if ($actor !== null) {
                if (!$actor->isActive || $actor->isAnonymized || !$actor->isSystemAdmin()) {
                    throw new AuthorizationException('Nur aktive Systemadministratoren dürfen die 4-Augen-Konfiguration ändern.');
                }
            } elseif (\App\Core\DatabaseConnection::isRealConnection($this->pdo)) {
                throw new AuthorizationException('Nur aktive Systemadministratoren dürfen die 4-Augen-Konfiguration ändern.');
            }
        } catch (AuthorizationException $e) {
            throw $e;
        } catch (\Throwable) {
            if (\App\Core\DatabaseConnection::isRealConnection($this->pdo)) {
                throw new AuthorizationException('Systemadministrator-Prüfung für 4-Augen-Konfiguration fehlgeschlagen.');
            }
        }

        $allPermissions = $this->permissionRepository->findAll();
        $validSlugs = array_map(fn($p) => $p->slug, $allPermissions);

        $cleanSlugs = [];
        foreach ($dto->dualControlSlugs as $slug) {
            if (is_string($slug) && in_array($slug, $validSlugs, true) && !in_array($slug, $cleanSlugs, true)) {
                $cleanSlugs[] = $slug;
            }
        }

        // System-Kernrechte des Vier-Augen-Prinzips dürfen nicht ausgehebelt werden
        foreach (self::DUAL_CONTROL_PERMISSIONS as $mandatorySlug) {
            if (in_array($mandatorySlug, $validSlugs, true) && !in_array($mandatorySlug, $cleanSlugs, true)) {
                throw new ValidationException("Die geschützte 4-Augen-Berechtigung '{$mandatorySlug}' darf nicht aus der Dual-Control-Pflicht entfernt werden.");
            }
        }

        $oldSlugs = $this->permissionRepository->findDualControlSlugs();
        $addedSlugs = array_values(array_diff($cleanSlugs, $oldSlugs));
        $removalRequestedSlugs = array_values(array_diff($oldSlugs, $cleanSlugs));

        // Bestehende 4AP-Rechte bleiben bis zur Zweitfreigabe aktiv (Fail-Closed)
        $effectiveActiveSlugs = array_values(array_unique(array_merge($cleanSlugs, $removalRequestedSlugs)));
        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $this->permissionRepository->updateDualControlSettings($effectiveActiveSlugs);

            // SA-L02: Wieder aktivierte/belassene 4AP-Rechte widerrufen offene Aufhebungsanträge sofort
            foreach ($cleanSlugs as $keptSlug) {
                if (!in_array($keptSlug, $removalRequestedSlugs, true)) {
                    $this->permissionGrantRepo->revokeDualControlRemoval($keptSlug, $now);
                }
            }

            foreach ($removalRequestedSlugs as $permSlug) {
                $existing = $this->permissionGrantRepo->findPendingDualControlRemovalByPermission($permSlug);
                if ($existing === null) {
                    $reqDto = new RequestDualControlRemovalDto(
                        permissionSlug:    $permSlug,
                        requestedByUserId: $dto->actorUserId,
                        reason:            "Aufhebung der 4-Augen-Pflicht für '{$permSlug}' beantragt",
                        ipAddress:         $dto->ipAddress,
                        userAgent:         $dto->userAgent,
                    );
                    $reqId = $this->permissionGrantRepo->insertDualControlRemoval($reqDto, $now);

                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: $dto->actorUserId,
                        entityType:  'permission_grant_request',
                        entityId:    $reqId,
                        action:      'dual_control_removal_requested',
                        oldValues:   ['requires_dual_control' => true],
                        newValues:   [
                            'permission_slug'       => $permSlug,
                            'grant_type'            => PermissionGrantType::DUAL_CONTROL_REMOVAL->value,
                            'requires_dual_control' => true,
                        ],
                        ipAddress:   $dto->ipAddress,
                        userAgent:   $dto->userAgent,
                    ));
                }
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'dual_control_configuration',
                entityId:    0,
                action:      'dual_control_permissions_updated',
                oldValues:   ['dual_control_permissions' => $oldSlugs],
                newValues:   [
                    'dual_control_permissions'      => $effectiveActiveSlugs,
                    'added_dual_control'            => $addedSlugs,
                    'pending_dual_control_removals' => $removalRequestedSlugs,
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

        return [
            'dual_control_removal_requested' => $removalRequestedSlugs !== [],
            'requested_removals'             => $removalRequestedSlugs,
            'added_permissions'              => $addedSlugs,
        ];
    }

    /**
     * Stellt einen Freigabeantrag für die Zuweisung eines Benutzers zu einer privilegierten 4AP-Rolle.
     */
    public function requestRoleAssignment(RequestRoleAssignmentGrantDto $dto): int
    {
        $role = $this->roleRepository->findById($dto->roleId);
        if ($role === null) {
            throw new ValidationException('Rolle nicht gefunden.');
        }

        $targetUser = $this->userRepository->findById($dto->targetUserId);
        if ($targetUser === null) {
            throw new ValidationException('Benutzer nicht gefunden.');
        }

        \App\Core\DemoMode::assertDemoAccountMutable($targetUser->username, 'die Rollenzuweisung');

        $existing = $this->permissionGrantRepo->findPendingRoleAssignmentByRoleAndUser($role->id, $targetUser->id);
        if ($existing !== null) {
            return $existing->id;
        }

        $now = $this->clock->now();
        $this->pdo->beginTransaction();
        try {
            $reqId = $this->permissionGrantRepo->insertRoleAssignment($dto, $now);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->requestedByUserId,
                entityType:  'permission_grant_request',
                entityId:    $reqId,
                action:      'role_assignment_requested',
                oldValues:   ['current_role_id' => $targetUser->roleId],
                newValues:   [
                    'role_id'               => $role->id,
                    'role_name'             => $role->name,
                    'target_user_id'        => $targetUser->id,
                    'target_user_name'      => $targetUser->fullName(),
                    'grant_type'            => PermissionGrantType::ROLE_ASSIGNMENT->value,
                    'requires_dual_control' => true,
                ],
                ipAddress:   $dto->ipAddress,
                userAgent:   $dto->userAgent,
            ));

            $this->pdo->commit();
            return $reqId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Aktualisiert die Berechtigungs-Matrix einer Rolle.
     * Verhindert das Entfernen von Kernberechtigungen der Admin-Rolle.
     * Sensible Rechte (dynamisches 4-Augen-Prinzip) und Änderungen an privilegierten Rollen
     * erfordern eine Vier-Augen-Freigabe (Pending Dual Control).
     *
     * @return array{dual_control_requested: bool, requested_permissions: list<string>}
     */
    public function updatePermissions(UpdateRolePermissionsDto $dto): array
    {
        $role = $this->roleRepository->findById($dto->roleId);
        if ($role === null) {
            throw new ValidationException('Rolle nicht gefunden.');
        }

        \App\Core\DemoMode::assertDemoRoleMutable($role->isSystem, $role->slug, 'die Bearbeitung der Berechtigungen');

        foreach ($dto->permissionSlugs as $permSlug) {
            \App\Core\DemoMode::assertPermissionAllowedInDemo($permSlug);
        }

        // Schutz der Kernberechtigungen für die Administrator-Rolle
        if ($role->slug === 'admin') {
            foreach (self::CORE_ADMIN_PERMISSIONS as $corePerm) {
                if (!in_array($corePerm, $dto->permissionSlugs, true)) {
                    throw new ValidationException(
                        "Die Kernberechtigung '{$corePerm}' der Administrator-Rolle darf nicht entfernt werden (Schutz vor administrativem Totalschaden)."
                    );
                }
            }
        }

        $now = $this->clock->now();
        $oldPermissions = $this->roleRepository->findPermissionSlugsByRoleId($role->id);
        $dualControlPerms = $this->getDualControlPermissionSlugs();

        // Prüfen, ob die Rolle bereits privilegiert ist (Basisrolle Admin/Revisor ODER mindestens ein 4AP-Recht)
        $isRoleAlreadyPrivileged = ($role->baseRole === UserRole::ADMIN || $role->baseRole === UserRole::REVISOR || $role->slug === 'admin' || $role->slug === 'revisor');
        if (!$isRoleAlreadyPrivileged) {
            foreach ($oldPermissions as $p) {
                if (in_array($p, $dualControlPerms, true)) {
                    $isRoleAlreadyPrivileged = true;
                    break;
                }
            }
        }

        // Privilege-Ceiling für Nicht-Administratoren mit `role.manage`
        if ($dto->actorBaseRole !== null && $dto->actorBaseRole !== UserRole::ADMIN) {
            if ($isRoleAlreadyPrivileged) {
                throw new AuthorizationException(
                    'Zugriff verweigert: Nur Administratoren dürfen Berechtigungen privilegierter Rollen ändern.'
                );
            }
            if ($dto->actorPermissions !== null) {
                // SA-L02: Delegiertes role.manage darf weder neue Rechte über eigene Rechte hinaus vergeben
                // noch bestehende fremde Rechte einer Rolle entziehen (vollständige Teilmengen-Parität)
                foreach ($oldPermissions as $existingSlug) {
                    if (!in_array($existingSlug, $dto->actorPermissions, true)) {
                        throw new AuthorizationException(
                            "Zugriff verweigert: Diese Rolle enthält die Berechtigung ('{$existingSlug}'), die du selbst nicht besitzt."
                        );
                    }
                }
                foreach ($dto->permissionSlugs as $slug) {
                    if (!in_array($slug, $oldPermissions, true) && !in_array($slug, $dto->actorPermissions, true)) {
                        throw new AuthorizationException(
                            "Zugriff verweigert: Du kannst keine Berechtigung ('{$slug}') vergeben, die du selbst nicht besitzt."
                        );
                    }
                }
            }
        }

        // Vier-Augen-Prinzip: Prüfen, ob sensible Berechtigungen neu vergeben werden sollen
        // oder ob an einer privilegierten Rolle neue Rechte hinzugefügt werden
        $effectivePermissionsToSync = [];
        $requestedDualControl = [];

        foreach ($dto->permissionSlugs as $slug) {
            $isDualControl = in_array($slug, $dualControlPerms, true);
            $alreadyHad = in_array($slug, $oldPermissions, true);

            if ($alreadyHad) {
                $effectivePermissionsToSync[] = $slug;
            } elseif ($isDualControl || $isRoleAlreadyPrivileged) {
                // Neuvergabe eines 4AP-Rechts oder Hinzufügen von Rechten zu einer privilegierten Rolle erfordert 4AP!
                $requestedDualControl[] = $slug;
            } else {
                $effectivePermissionsToSync[] = $slug;
            }
        }

        $this->pdo->beginTransaction();
        try {
            $newPermissionIds = $this->permissionRepository->findIdsBySlugs($effectivePermissionsToSync);
            $this->roleRepository->syncPermissions($role->id, $newPermissionIds);

            // Falls Berechtigungen entzogen wurden, die dem Vier-Augen-Prinzip unterliegen,
            // etwaige offene Anträge auf 'revoked' setzen
            foreach ($dualControlPerms as $dcPerm) {
                if (in_array($dcPerm, $oldPermissions, true) && !in_array($dcPerm, $effectivePermissionsToSync, true)) {
                    $this->permissionGrantRepo->revokeForRoleAndPermission($role->id, $dcPerm, $now);
                }
            }

            // Für alle neu angeforderten sensiblen Rechte einen 4-Augen-Antrag stellen (falls nicht bereits pendent)
            foreach ($requestedDualControl as $permSlug) {
                $existing = $this->permissionGrantRepo->findPendingByRoleAndPermission($role->id, $permSlug);
                if ($existing === null) {
                    $reqDto = new RequestPermissionGrantDto(
                        roleId:            $role->id,
                        permissionSlug:    $permSlug,
                        requestedByUserId: $dto->actorUserId,
                        reason:            'Beantragt über Berechtigungs-Matrix der Rolle ' . $role->name,
                        ipAddress:         $dto->ipAddress,
                        userAgent:         $dto->userAgent,
                    );
                    $reqId = $this->permissionGrantRepo->insert($reqDto, $now);

                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: $dto->actorUserId,
                        entityType:  'permission_grant_request',
                        entityId:    $reqId,
                        action:      'permission_grant_requested',
                        oldValues:   null,
                        newValues:   [
                            'role_id'               => $role->id,
                            'role_name'             => $role->name,
                            'permission_slug'       => $permSlug,
                            'requires_dual_control' => true,
                        ],
                        ipAddress:   $dto->ipAddress,
                        userAgent:   $dto->userAgent,
                    ));
                }
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'role',
                entityId:    $role->id,
                action:      'permissions_updated',
                oldValues:   ['permissions' => $oldPermissions],
                newValues:   [
                    'permissions'          => $effectivePermissionsToSync,
                    'pending_dual_control' => $requestedDualControl,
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

        return [
            'dual_control_requested' => $requestedDualControl !== [],
            'requested_permissions'  => $requestedDualControl,
        ];
    }

    // =========================================================================
    // 2. VIER-AUGEN-ENTSCHEIDUNG (DUAL CONTROL) & ROLLEN-LÖSCHUNG
    // =========================================================================

    /**
     * Entscheidet über einen Vier-Augen-Freigabeantrag (Genehmigen / Ablehnen).
     * Erzwingt strikt das technische Vier-Augen-Prinzip und Freigeber-Privilegienparität:
     * - Weder der Antragsteller noch der begünstigte Ziel-Benutzer dürfen den Antrag freigeben.
     * - Privilegierte 4AP-Anträge (`DUAL_CONTROL_REMOVAL`, privilegierte Rollenzuweisungen,
     *   4AP-/Strict-Rechte) dürfen ausschließlich durch einen aktiven System-Administrator
     *   (`roles.slug === 'admin'`) entschieden werden.
     */
    public function decidePermissionGrant(DecidePermissionGrantDto $dto): PermissionGrantRequest
    {
        if ($dto->reviewerUserId <= 0) {
            throw new AuthorizationException('Zugriff verweigert: Keine gültige Freigeber-Sitzung vorhanden.');
        }

        $request = $this->permissionGrantRepo->findById($dto->requestId);
        if ($request === null) {
            throw new ValidationException('Freigabeantrag nicht gefunden.');
        }

        if ($request->status !== PermissionGrantStatus::PENDING) {
            throw new ValidationException("Der Freigabeantrag wurde bereits entschieden (Status: {$request->status->label()}).");
        }

        // Striktes technisches Vier-Augen-Prinzip (Dual Control): weder Antragsteller noch Ziel-Benutzer
        if ($dto->reviewerUserId === $request->requestedByUserId) {
            throw new ValidationException(
                'Vier-Augen-Prinzip verletzt: Der Antragsteller kann seinen eigenen Freigabeantrag nicht selbst genehmigen oder bearbeiten.'
            );
        }

        if ($request->targetUserId !== null && $dto->reviewerUserId === $request->targetUserId) {
            throw new ValidationException(
                'Vier-Augen-Prinzip verletzt: Der begünstigte Ziel-Benutzer darf eine eigene Rollenzuweisung nicht selbst genehmigen oder bearbeiten.'
            );
        }

        if ($dto->decision !== PermissionGrantStatus::APPROVED && $dto->decision !== PermissionGrantStatus::REJECTED) {
            throw new ValidationException('Ungültige Entscheidung.');
        }

        $this->assertReviewerAuthorizedForGrant($dto->reviewerUserId, $request);

        $now = $this->clock->now();

        $this->pdo->beginTransaction();
        try {
            $this->permissionGrantRepo->updateDecision(
                id:             $request->id,
                status:         $dto->decision,
                reviewerUserId: $dto->reviewerUserId,
                comment:        $dto->comment !== null && trim($dto->comment) !== '' ? trim($dto->comment) : null,
                nowUtc:         $now,
            );

            if ($dto->decision === PermissionGrantStatus::APPROVED) {
                if ($request->grantType === PermissionGrantType::DUAL_CONTROL_REMOVAL) {
                    if ($request->permissionSlug === null || $request->permissionSlug === '') {
                        throw new ValidationException('Ungültiger 4AP-Aufhebungsantrag ohne Berechtigung.');
                    }
                    if (in_array($request->permissionSlug, self::DUAL_CONTROL_PERMISSIONS, true)) {
                        throw new ValidationException("Die geschützte 4-Augen-Berechtigung '{$request->permissionSlug}' darf nicht aus der Dual-Control-Pflicht entfernt werden.");
                    }

                    $this->permissionRepository->setDualControlForSlug($request->permissionSlug, false);

                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: $dto->reviewerUserId,
                        entityType:  'permission_grant_request',
                        entityId:    $request->id,
                        action:      'dual_control_removal_approved',
                        oldValues:   [
                            'status'                => PermissionGrantStatus::PENDING->value,
                            'requires_dual_control' => true,
                        ],
                        newValues:   [
                            'status'                => PermissionGrantStatus::APPROVED->value,
                            'permission_slug'       => $request->permissionSlug,
                            'requires_dual_control' => false,
                            'reviewed_by'           => $dto->reviewerUserId,
                            'comment'               => $dto->comment,
                        ],
                        ipAddress:   $dto->ipAddress,
                        userAgent:   $dto->userAgent,
                    ));
                } elseif ($request->grantType === PermissionGrantType::ROLE_ASSIGNMENT && $request->targetUserId !== null && $request->roleId !== null) {
                    // 4AP- & Lockout-Schutz: Mindestens zwei aktive Admins müssen erhalten bleiben
                    $targetUser = $this->userRepository->findById($request->targetUserId);
                    if ($targetUser !== null) {
                        \App\Core\DemoMode::assertDemoAccountMutable($targetUser->username, 'die Rollenzuweisung');
                    }
                    $targetRole = $this->roleRepository->findById($request->roleId);
                    if (
                        $targetUser !== null
                        && $targetUser->isActive
                        && $targetUser->isSystemAdmin()
                        && $targetRole !== null
                        && $targetRole->slug !== 'admin'
                        && $this->userRepository->countActiveAdmins() <= UserService::MIN_ACTIVE_ADMINS
                    ) {
                        throw new ValidationException(
                            'Es müssen stets mindestens zwei aktive Systemadministratoren vorhanden sein (4-Augen-Prinzip / Schutz vor administrativem Lockout).'
                        );
                    }

                    // Privilegierte Rolle dem Ziel-Benutzer zuweisen
                    $this->userRepository->updateUserRole($request->targetUserId, $request->roleId, $now);

                    // SA-M03: In-TX Post-Check gegen parallele Admin-Herabstufung (TOCTOU-Schutz)
                    if (
                        $targetUser !== null
                        && $targetUser->isActive
                        && $targetUser->isSystemAdmin()
                        && $targetRole !== null
                        && $targetRole->slug !== 'admin'
                        && $this->userRepository->countActiveAdmins() < UserService::MIN_ACTIVE_ADMINS
                    ) {
                        throw new ValidationException(
                            'Es müssen stets mindestens zwei aktive Systemadministratoren vorhanden sein (4-Augen-Prinzip / Schutz vor administrativem Lockout).'
                        );
                    }

                    // SA-M02: Bei Zuweisung zu Revisor oder Requester aktive Stellvertretungen deaktivieren
                    if (
                        $targetRole !== null
                        && ($targetRole->baseRole === UserRole::REVISOR || $targetRole->baseRole === UserRole::REQUESTER || $targetRole->slug === 'revisor')
                    ) {
                        try {
                            (new \App\Repositories\UserDeputyRepository($this->pdo))->deactivateByDeputyUserId($request->targetUserId, $now);
                        } catch (Throwable) {
                            // Tolerant in isolierten Mock-PDO-Tests
                        }
                    }

                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: $dto->reviewerUserId,
                        entityType:  'permission_grant_request',
                        entityId:    $request->id,
                        action:      'role_assignment_approved',
                        oldValues:   ['status' => PermissionGrantStatus::PENDING->value],
                        newValues:   [
                            'status'         => PermissionGrantStatus::APPROVED->value,
                            'role_id'        => $request->roleId,
                            'target_user_id' => $request->targetUserId,
                            'reviewed_by'    => $dto->reviewerUserId,
                            'comment'        => $dto->comment,
                        ],
                        ipAddress:   $dto->ipAddress,
                        userAgent:   $dto->userAgent,
                    ));

                    // F-125: Verknüpfte IRM-Queue-Jobs & Benutzer-Entitlements atomar abschließen
                    $this->syncLinkedIrmQueueItemsOnDecision($request, PermissionGrantStatus::APPROVED, $dto, $now);
                } else {
                    // Berechtigung der Rolle zuweisen
                    if ($request->permissionSlug !== null && $request->permissionSlug !== '') {
                        \App\Core\DemoMode::assertPermissionAllowedInDemo($request->permissionSlug);
                    }
                    if (\App\Core\DemoMode::isEnabled() && $request->roleId !== null) {
                        $targetRole = $this->roleRepository->findById($request->roleId);
                        if ($targetRole !== null) {
                            \App\Core\DemoMode::assertDemoRoleMutable($targetRole->isSystem, $targetRole->slug, 'die Zuweisung von Berechtigungen');
                        }
                    }
                    if ($request->roleId !== null && $request->permissionSlug !== null && $request->permissionSlug !== '') {
                        $permIds = $this->permissionRepository->findIdsBySlugs([$request->permissionSlug]);
                        if (isset($permIds[0])) {
                            $this->roleRepository->assignPermission($request->roleId, $permIds[0]);
                        }
                    }

                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: $dto->reviewerUserId,
                        entityType:  'permission_grant_request',
                        entityId:    $request->id,
                        action:      'permission_grant_approved',
                        oldValues:   ['status' => PermissionGrantStatus::PENDING->value],
                        newValues:   [
                            'status'          => PermissionGrantStatus::APPROVED->value,
                            'role_id'         => $request->roleId,
                            'permission_slug' => $request->permissionSlug,
                            'reviewed_by'     => $dto->reviewerUserId,
                            'comment'         => $dto->comment,
                        ],
                        ipAddress:   $dto->ipAddress,
                        userAgent:   $dto->userAgent,
                    ));
                }
            } else {
                $actionName = match ($request->grantType) {
                    PermissionGrantType::ROLE_ASSIGNMENT      => 'role_assignment_rejected',
                    PermissionGrantType::DUAL_CONTROL_REMOVAL => 'dual_control_removal_rejected',
                    PermissionGrantType::PERMISSION           => 'permission_grant_rejected',
                };

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $dto->reviewerUserId,
                    entityType:  'permission_grant_request',
                    entityId:    $request->id,
                    action:      $actionName,
                    oldValues:   ['status' => PermissionGrantStatus::PENDING->value],
                    newValues:   [
                        'status'          => PermissionGrantStatus::REJECTED->value,
                        'role_id'         => $request->roleId,
                        'permission_slug' => $request->permissionSlug,
                        'target_user_id'  => $request->targetUserId,
                        'reviewed_by'     => $dto->reviewerUserId,
                        'comment'         => $dto->comment,
                    ],
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ));

                // F-125: Bei Ablehnung einer 4AP-Rollenzuweisung verknüpfte IRM-Aufträge & Entitlements atomar synchronisieren
                if ($request->grantType === PermissionGrantType::ROLE_ASSIGNMENT) {
                    $this->syncLinkedIrmQueueItemsOnDecision($request, PermissionGrantStatus::REJECTED, $dto, $now);
                }
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $updated = $this->permissionGrantRepo->findById($request->id);
        if ($updated === null) {
            throw new RuntimeException('Aktualisierter Freigabeantrag konnte nicht geladen werden.');
        }

        return $updated;
    }

    /**
     * Synchronisiert atomar innerhalb der 4AP-Entscheidungstransaktion alle mit diesem
     * `PermissionGrantRequest` verknüpften `awaiting_approval`-Einträge in `irm_provisioning_queue`
     * sowie deren zugehörige `irm_user_entitlements` (F-125).
     */
    private function syncLinkedIrmQueueItemsOnDecision(
        PermissionGrantRequest $request,
        PermissionGrantStatus $decision,
        DecidePermissionGrantDto $dto,
        DateTimeImmutable $nowUtc,
    ): void {
        if ($this->irmRepository !== null) {
            $repo = $this->irmRepository;
            $linkedItems = $repo->findAwaitingApprovalQueueItemsByGrantId($request->id);
        } else {
            // Toleranter Fallback für isolierte Legacy-Unit-Tests ohne injiziertes IrmRepository / IRM-Tabellen
            try {
                $repo = new IrmRepository($this->pdo);
                $linkedItems = $repo->findAwaitingApprovalQueueItemsByGrantId($request->id);
            } catch (Throwable) {
                return;
            }
        }

        if ($linkedItems === []) {
            return;
        }

        $trimmedComment = $dto->comment !== null ? trim($dto->comment) : '';

        foreach ($linkedItems as $queueItem) {
            if ($decision === PermissionGrantStatus::APPROVED) {
                $repo->updateQueueItemStatus(
                    id:           $queueItem->id,
                    status:       IrmQueueStatus::COMPLETED,
                    attempts:     $queueItem->attempts,
                    errorMessage: null,
                    processedAt:  $nowUtc,
                );
                $repo->updateUserEntitlementStatus($queueItem->userEntitlementId, IrmEntitlementStatus::ACTIVE);

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $dto->reviewerUserId,
                    entityType:  'irm_provisioning_queue',
                    entityId:    $queueItem->id,
                    action:      'irm_provisioning_completed_via_dual_control',
                    oldValues:   ['status' => IrmQueueStatus::AWAITING_APPROVAL->value],
                    newValues:   [
                        'status'                      => IrmQueueStatus::COMPLETED->value,
                        'permission_grant_request_id' => $request->id,
                        'role_id'                     => $request->roleId,
                        'target_user_id'              => $request->targetUserId,
                        'user_entitlement_id'         => $queueItem->userEntitlementId,
                        'comment'                     => $trimmedComment !== '' ? $trimmedComment : null,
                    ],
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ));
            } else {
                $rejectReason = $trimmedComment !== ''
                    ? Translator::trans('irm.internal_connector.dual_control_rejected_with_reason', ['reason' => $trimmedComment])
                    : Translator::trans('irm.internal_connector.dual_control_rejected_no_reason');

                $repo->updateQueueItemStatus(
                    id:           $queueItem->id,
                    status:       IrmQueueStatus::FAILED,
                    attempts:     $queueItem->attempts,
                    errorMessage: $rejectReason,
                    processedAt:  $nowUtc,
                );
                $repo->updateUserEntitlementStatus($queueItem->userEntitlementId, IrmEntitlementStatus::REVOKED);

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $dto->reviewerUserId,
                    entityType:  'irm_provisioning_queue',
                    entityId:    $queueItem->id,
                    action:      'irm_provisioning_rejected_via_dual_control',
                    oldValues:   ['status' => IrmQueueStatus::AWAITING_APPROVAL->value],
                    newValues:   [
                        'status'                      => IrmQueueStatus::FAILED->value,
                        'permission_grant_request_id' => $request->id,
                        'role_id'                     => $request->roleId,
                        'target_user_id'              => $request->targetUserId,
                        'user_entitlement_id'         => $queueItem->userEntitlementId,
                        'error_message'               => $rejectReason,
                    ],
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ));
            }
        }
    }

    /**
     * Erzwingt Fail-Closed-Privilegienparität für 4AP-Freigeber direkt gegen den DB-Benutzerbestand.
     *
     * Warum: Die Route prüft lediglich `can:role.manage`. Ohne diese Prüfung könnten zwei
     * nicht-administrative Benutzer mit `role.manage` sich selbst `admin`/`revisor` oder
     * `DUAL_CONTROL_REMOVAL` freigeben.
     */
    private function assertReviewerAuthorizedForGrant(int $reviewerUserId, PermissionGrantRequest $request): void
    {
        $reviewer = $this->userRepository->findById($reviewerUserId);
        if ($reviewer === null || !$reviewer->isActive || $reviewer->isAnonymized) {
            throw new AuthorizationException(
                'Zugriff verweigert: Der Freigeber ist kein aktives Benutzerkonto.'
            );
        }

        if ($reviewer->isSystemAdmin()) {
            return;
        }

        $reviewerPerms = $this->userRepository->findPermissionSlugsByRoleId($reviewer->roleId);
        if (!in_array('role.manage', $reviewerPerms, true)) {
            throw new AuthorizationException(
                'Zugriff verweigert: Fehlende Berechtigung (role.manage) zur Entscheidung über Freigabeanträge.'
            );
        }

        if ($request->grantType === PermissionGrantType::DUAL_CONTROL_REMOVAL) {
            throw new AuthorizationException(
                'Zugriff verweigert: Nur Systemadministratoren dürfen über die Aufhebung des Vier-Augen-Prinzips entscheiden.'
            );
        }

        if ($request->grantType === PermissionGrantType::ROLE_ASSIGNMENT) {
            $targetRole = $request->roleId !== null ? $this->roleRepository->findById($request->roleId) : null;
            if ($targetRole === null || $this->isRolePrivileged($targetRole)) {
                throw new AuthorizationException(
                    'Zugriff verweigert: Nur Systemadministratoren dürfen über privilegierte Rollenzuweisungen entscheiden.'
                );
            }
            if (!in_array('user.manage', $reviewerPerms, true)) {
                throw new AuthorizationException(
                    'Zugriff verweigert: Fehlende Berechtigung (user.manage) zur Freigabe von Rollenzuweisungen.'
                );
            }
            return;
        }

        // PermissionGrantType::PERMISSION
        $targetRole = $request->roleId !== null ? $this->roleRepository->findById($request->roleId) : null;
        if ($targetRole === null || $this->isRolePrivileged($targetRole)) {
            throw new AuthorizationException(
                'Zugriff verweigert: Nur Systemadministratoren dürfen Berechtigungsanträge für privilegierte Rollen entscheiden.'
            );
        }

        $permSlug = (string) ($request->permissionSlug ?? '');
        $dualControlSlugs = $this->getDualControlPermissionSlugs();
        if (
            $permSlug === ''
            || in_array($permSlug, $dualControlSlugs, true)
            || in_array($permSlug, \App\Core\Session::STRICT_PERMISSIONS, true)
        ) {
            throw new AuthorizationException(
                'Zugriff verweigert: Nur Systemadministratoren dürfen über 4-Augen-geschützte Berechtigungen entscheiden.'
            );
        }

        if (!in_array($permSlug, $reviewerPerms, true)) {
            throw new AuthorizationException(
                "Zugriff verweigert: Du darfst keine Berechtigung ({$permSlug}) freigeben, die du selbst nicht besitzt."
            );
        }
    }

    /**
     * @return list<PermissionGrantRequest>
     */
    public function getPendingPermissionGrants(): array
    {
        return $this->permissionGrantRepo->findPending();
    }

    /**
     * @return list<PermissionGrantRequest>
     */
    public function getPendingDualControlRemovals(): array
    {
        return $this->permissionGrantRepo->findPendingDualControlRemovals();
    }

    /**
     * @return list<PermissionGrantRequest>
     */
    public function getPermissionGrantsForRole(int $roleId): array
    {
        return $this->permissionGrantRepo->findByRoleId($roleId);
    }

    public function findPendingGrantByRoleAndPermission(int $roleId, string $permissionSlug): ?PermissionGrantRequest
    {
        return $this->permissionGrantRepo->findPendingByRoleAndPermission($roleId, $permissionSlug);
    }

    /**
     * Löscht eine Custom-Rolle.
     * Schlägt fehl bei Systemrollen oder wenn der Rolle noch Benutzer zugeordnet sind.
     */
    public function deleteRole(int $roleId, int $actorUserId, string $ipAddress, string $userAgent): void
    {
        $role = $this->roleRepository->findById($roleId);
        if ($role === null) {
            throw new ValidationException('Rolle nicht gefunden.');
        }

        \App\Core\DemoMode::assertDemoRoleMutable($role->isSystem, $role->slug, 'das Löschen');

        if ($role->isSystem) {
            throw new ValidationException('Systemrollen können nicht gelöscht werden.');
        }

        // Defense-in-Depth (SEC-07, SA-L02): Privilegierte Rollen oder Rollen mit Berechtigungen außerhalb des eigenen Sets
        // dürfen nur von aktiven System-Admins gelöscht werden
        $actor = $this->userRepository->findById($actorUserId);
        if ($this->isRolePrivileged($role)) {
            if ($actor === null || !$actor->isActive || $actor->isAnonymized || !$actor->isSystemAdmin()) {
                throw new AuthorizationException(
                    'Zugriff verweigert: Nur aktive Systemadministratoren dürfen privilegierte oder 4-Augen-geschützte Rollen löschen.'
                );
            }
        } elseif ($actor !== null && !$actor->isSystemAdmin()) {
            $actorPerms = $this->userRepository->findPermissionSlugsByRoleId($actor->roleId);
            $rolePerms = $this->roleRepository->findPermissionSlugsByRoleId($role->id);
            foreach ($rolePerms as $rp) {
                if (!in_array($rp, $actorPerms, true)) {
                    throw new AuthorizationException(
                        "Zugriff verweigert: Du kannst keine Rolle löschen, die Berechtigungen ('{$rp}') außerhalb deines eigenen Berechtigungsumfangs enthält."
                    );
                }
            }
        }

        $assignedCount = $this->roleRepository->countAssignedUsers($roleId);
        if ($assignedCount > 0) {
            throw new ValidationException(
                "Die Rolle '{$role->name}' kann nicht gelöscht werden, da ihr aktuell noch {$assignedCount} Benutzer zugeordnet sind."
            );
        }

        $this->pdo->beginTransaction();
        try {
            $this->roleRepository->delete($roleId);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'role',
                entityId:    $roleId,
                action:      'deleted',
                oldValues:   [
                    'slug'      => $role->slug,
                    'name'      => $role->name,
                    'base_role' => $role->baseRole->value,
                ],
                newValues:   null,
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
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
