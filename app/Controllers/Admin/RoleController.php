<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\CreateRoleDto;
use App\DTOs\UpdateRolePermissionsDto;
use App\Enums\UserRole;
use App\Exceptions\ValidationException;
use App\Repositories\PermissionRepository;
use App\Repositories\RoleRepository;
use App\Services\RoleService;

final readonly class RoleController
{
    public function __construct(
        private RoleService $roleService,
        private RoleRepository $roleRepository,
        private PermissionRepository $permissionRepository,
    ) {}

    public function index(Request $request): void
    {
        $roles = $this->roleRepository->findAll();
        $userCounts = [];
        foreach ($roles as $role) {
            $userCounts[$role->id] = $this->roleRepository->countAssignedUsers($role->id);
        }

        View::render('admin/roles', [
            'pageTitle'  => 'Rollen- & Berechtigungsverwaltung – ServiceAnker ITSM',
            'roles'      => $roles,
            'userCounts' => $userCounts,
            'baseRoles'  => UserRole::cases(),
        ]);
    }

    public function store(Request $request): void
    {
        $baseRoleValue = (string) $request->input('base_role', UserRole::REQUESTER->value);
        $baseRole = UserRole::tryFrom($baseRoleValue) ?? UserRole::REQUESTER;

        $permissionSlugs = (array) $request->input('permissions', []);
        $cleanPermissions = [];
        foreach ($permissionSlugs as $slug) {
            if (is_string($slug) && $slug !== '') {
                $cleanPermissions[] = $slug;
            }
        }
        if ($cleanPermissions === []) {
            $cleanPermissions = ['deflection.use'];
        }

        $dto = new CreateRoleDto(
            slug:            (string) $request->input('slug', ''),
            name:            (string) $request->input('name', ''),
            description:     (string) $request->input('description', ''),
            baseRole:        $baseRole,
            permissionSlugs: $cleanPermissions,
            actorUserId:     (int) Session::get('user_id', 0),
            ipAddress:       $request->ip(),
            userAgent:       $request->userAgent(),
        );

        try {
            $created = $this->roleService->createRole($dto);
            Session::flash(
                'success',
                "Die neue Custom-Rolle '{$created->name}' ({$created->slug}) wurde erfolgreich erstellt und im Audit-Log vermerkt."
            );
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/roles');
    }

    public function editPermissions(Request $request, string $id): void
    {
        $roleId = (int) $id;
        $role = $this->roleRepository->findById($roleId);

        if ($role === null) {
            Session::flash('error', 'Rolle nicht gefunden.');
            Response::redirect('/admin/roles');
        }

        View::render('admin/role_permissions', [
            'pageTitle'          => "Berechtigungs-Matrix: {$role->name} – ServiceAnker ITSM",
            'role'               => $role,
            'groupedPermissions' => $this->permissionRepository->findAllGroupedByModule(),
            'rolePermissions'    => $this->roleRepository->findPermissionSlugsByRoleId($roleId),
        ]);
    }

    public function updatePermissions(Request $request, string $id): void
    {
        $roleId = (int) $id;
        $permissionSlugs = (array) $request->input('permissions', []);
        $cleanPermissions = [];
        foreach ($permissionSlugs as $slug) {
            if (is_string($slug) && $slug !== '') {
                $cleanPermissions[] = $slug;
            }
        }

        $dto = new UpdateRolePermissionsDto(
            roleId:          $roleId,
            permissionSlugs: $cleanPermissions,
            actorUserId:     (int) Session::get('user_id', 0),
            ipAddress:       $request->ip(),
            userAgent:       $request->userAgent(),
        );

        try {
            $this->roleService->updatePermissions($dto);
            Session::flash('success', 'Berechtigungen wurden erfolgreich aktualisiert und im Audit-Log dokumentiert.');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect("/admin/roles/{$roleId}/permissions");
    }

    public function delete(Request $request, string $id): void
    {
        $roleId = (int) $id;

        try {
            $this->roleService->deleteRole(
                roleId:      $roleId,
                actorUserId: (int) Session::get('user_id', 0),
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', 'Custom-Rolle wurde erfolgreich gelöscht und im Audit-Log vermerkt.');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/roles');
    }
}
