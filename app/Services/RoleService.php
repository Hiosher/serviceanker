<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\CreateRoleDto;
use App\DTOs\DecidePermissionGrantDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\RequestPermissionGrantDto;
use App\DTOs\UpdateRoleDto;
use App\DTOs\UpdateRolePermissionsDto;
use App\Enums\PermissionGrantStatus;
use App\Exceptions\ValidationException;
use App\Models\PermissionGrantRequest;
use App\Models\Role;
use App\Repositories\PermissionGrantRequestRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\RoleRepository;
use App\Services\AuditLoggerService;
use PDO;
use RuntimeException;
use Throwable;

final class RoleService
{
    public const DUAL_CONTROL_PERMISSIONS = [
        'audit.view_ip',
    ];

    private const CORE_ADMIN_PERMISSIONS = [
        'user.manage',
        'role.manage',
        'system.settings',
    ];

    private readonly PermissionGrantRequestRepository $permissionGrantRepo;

    public function __construct(
        private readonly PDO $pdo,
        private readonly RoleRepository $roleRepository,
        private readonly PermissionRepository $permissionRepository,
        private readonly AuditLoggerService $auditLogger,
        private readonly ClockInterface $clock,
        ?PermissionGrantRequestRepository $permissionGrantRepository = null,
    ) {
        $this->permissionGrantRepo = $permissionGrantRepository ?? new PermissionGrantRequestRepository($this->pdo);
    }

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

            if ($dto->permissionSlugs !== []) {
                $permIds = $this->permissionRepository->findIdsBySlugs($dto->permissionSlugs);
                $this->roleRepository->syncPermissions($roleId, $permIds);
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
                    'permissions' => $dto->permissionSlugs,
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
     * Aktualisiert Stammdaten einer Rolle (Name, Beschreibung, Basistyp).
     * Systemrollen behalten zwingend ihren Basistyp.
     */
    public function updateRole(UpdateRoleDto $dto): Role
    {
        $role = $this->roleRepository->findById($dto->roleId);
        if ($role === null) {
            throw new ValidationException('Rolle nicht gefunden.');
        }

        $name = trim($dto->name);
        if ($name === '') {
            throw new ValidationException('Der Rollenname ist ein Pflichtfeld.');
        }

        $baseRole = $role->isSystem ? $role->baseRole : $dto->baseRole;

        $this->pdo->beginTransaction();
        try {
            $this->roleRepository->update(
                id:          $role->id,
                name:        $name,
                description: $dto->description !== null && trim($dto->description) !== '' ? trim($dto->description) : null,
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
                    'name'        => $name,
                    'description' => $dto->description,
                    'base_role'   => $baseRole->value,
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
     * Aktualisiert die Berechtigungs-Matrix einer Rolle.
     * Verhindert das Entfernen von Kernberechtigungen der Admin-Rolle.
     * Sensible Rechte (wie audit.view_ip) unterliegen dem Vier-Augen-Prinzip
     * und werden bei einer Neuvergabe nicht sofort aktiv, sondern erzeugen
     * einen Freigabeantrag (Pending Dual Control).
     *
     * @return array{dual_control_requested: bool, requested_permissions: list<string>}
     */
    public function updatePermissions(UpdateRolePermissionsDto $dto): array
    {
        $role = $this->roleRepository->findById($dto->roleId);
        if ($role === null) {
            throw new ValidationException('Rolle nicht gefunden.');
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

        // Vier-Augen-Prinzip: Prüfen, ob sensible Berechtigungen neu vergeben werden sollen
        $effectivePermissionsToSync = [];
        $requestedDualControl = [];

        foreach ($dto->permissionSlugs as $slug) {
            if (in_array($slug, self::DUAL_CONTROL_PERMISSIONS, true)) {
                // Wenn die Rolle das Recht bereits aktiv besitzt, bleibt es erhalten
                if (in_array($slug, $oldPermissions, true)) {
                    $effectivePermissionsToSync[] = $slug;
                } else {
                    // Neuvergabe erfordert Vier-Augen-Freigabe!
                    $requestedDualControl[] = $slug;
                }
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
            foreach (self::DUAL_CONTROL_PERMISSIONS as $dcPerm) {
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

    /**
     * Entscheidet über einen Vier-Augen-Freigabeantrag (Genehmigen / Ablehnen).
     * Erzwingt strikt das technische Vier-Augen-Prinzip:
     * Der Antragsteller darf seinen eigenen Antrag niemals selbst freigeben!
     */
    public function decidePermissionGrant(DecidePermissionGrantDto $dto): PermissionGrantRequest
    {
        $request = $this->permissionGrantRepo->findById($dto->requestId);
        if ($request === null) {
            throw new ValidationException('Freigabeantrag nicht gefunden.');
        }

        if ($request->status !== PermissionGrantStatus::PENDING) {
            throw new ValidationException("Der Freigabeantrag wurde bereits entschieden (Status: {$request->status->label()}).");
        }

        // Striktes technisches Vier-Augen-Prinzip (Dual Control)
        if ($dto->reviewerUserId === $request->requestedByUserId) {
            throw new ValidationException(
                'Vier-Augen-Prinzip verletzt: Der Antragsteller kann seinen eigenen Freigabeantrag nicht selbst genehmigen oder bearbeiten.'
            );
        }

        if ($dto->decision !== PermissionGrantStatus::APPROVED && $dto->decision !== PermissionGrantStatus::REJECTED) {
            throw new ValidationException('Ungültige Entscheidung.');
        }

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
                // Berechtigung der Rolle zuweisen
                $permIds = $this->permissionRepository->findIdsBySlugs([$request->permissionSlug]);
                if (isset($permIds[0])) {
                    $this->roleRepository->assignPermission($request->roleId, $permIds[0]);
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
            } else {
                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $dto->reviewerUserId,
                    entityType:  'permission_grant_request',
                    entityId:    $request->id,
                    action:      'permission_grant_rejected',
                    oldValues:   ['status' => PermissionGrantStatus::PENDING->value],
                    newValues:   [
                        'status'          => PermissionGrantStatus::REJECTED->value,
                        'role_id'         => $request->roleId,
                        'permission_slug' => $request->permissionSlug,
                        'reviewed_by'     => $dto->reviewerUserId,
                        'comment'         => $dto->comment,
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

        $updated = $this->permissionGrantRepo->findById($request->id);
        if ($updated === null) {
            throw new RuntimeException('Aktualisierter Freigabeantrag konnte nicht geladen werden.');
        }

        return $updated;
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

        if ($role->isSystem) {
            throw new ValidationException('Systemrollen können nicht gelöscht werden.');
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
