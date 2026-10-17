<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\CreateRoleDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UpdateRoleDto;
use App\DTOs\UpdateRolePermissionsDto;
use App\Exceptions\ValidationException;
use App\Models\Role;
use App\Repositories\PermissionRepository;
use App\Repositories\RoleRepository;
use PDO;
use RuntimeException;
use Throwable;

final readonly class RoleService
{
    private const CORE_ADMIN_PERMISSIONS = [
        'user.manage',
        'role.manage',
        'system.settings',
    ];

    public function __construct(
        private PDO $pdo,
        private RoleRepository $roleRepository,
        private PermissionRepository $permissionRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
    ) {}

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
     */
    public function updatePermissions(UpdateRolePermissionsDto $dto): void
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

        $this->pdo->beginTransaction();
        try {
            $oldPermissions = $this->roleRepository->findPermissionSlugsByRoleId($role->id);
            $newPermissionIds = $this->permissionRepository->findIdsBySlugs($dto->permissionSlugs);

            $this->roleRepository->syncPermissions($role->id, $newPermissionIds);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->actorUserId,
                entityType:  'role',
                entityId:    $role->id,
                action:      'permissions_updated',
                oldValues:   ['permissions' => $oldPermissions],
                newValues:   ['permissions' => $dto->permissionSlugs],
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
