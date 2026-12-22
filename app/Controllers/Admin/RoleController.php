<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\CreateRoleDto;
use App\DTOs\DecidePermissionGrantDto;
use App\DTOs\UpdateDualControlPermissionsDto;
use App\DTOs\UpdateRoleDto;
use App\DTOs\UpdateRolePermissionsDto;
use App\Enums\PermissionGrantStatus;
use App\Enums\PermissionGrantType;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Repositories\PermissionRepository;
use App\Repositories\RoleRepository;
use App\Services\RoleService;
use Throwable;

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
        $scAssignmentCounts = [];
        foreach ($roles as $role) {
            $userCounts[$role->id] = $this->roleRepository->countAssignedUsers($role->id);
            try {
                $scAssignmentCounts[$role->id] = $this->roleRepository->countServiceCenterAssignmentsForRole($role->id);
            } catch (Throwable) {
                $scAssignmentCounts[$role->id] = 0;
            }
        }

        View::render('admin/roles', [
            'pageTitle'          => Translator::trans('admin.roles.page_title'),
            'roles'              => $roles,
            'userCounts'         => $userCounts,
            'scAssignmentCounts' => $scAssignmentCounts,
            'baseRoles'          => UserRole::cases(),
            'pendingGrants'      => $this->roleService->getPendingPermissionGrants(),
            'dualControlSlugs'   => $this->permissionRepository->findDualControlSlugs(),
            'isSystemAdmin'      => $this->isActorSystemAdmin(),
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
            slug:             (string) $request->input('slug', ''),
            name:             (string) $request->input('name', ''),
            description:      (string) $request->input('description', ''),
            baseRole:         $baseRole,
            permissionSlugs:  $cleanPermissions,
            actorUserId:      (int) Session::get('user_id', 0),
            ipAddress:        $request->ip(),
            userAgent:        $request->userAgent(),
            actorBaseRole:    $this->resolveActorBaseRole(),
            actorPermissions: $this->resolveActorPermissions(),
        );

        try {
            $created = $this->roleService->createRole($dto);
            Session::flash(
                'success',
                Translator::trans('admin.roles.flash.created', [
                    'name' => $created->name,
                    'slug' => $created->slug,
                ])
            );
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/roles');
    }

    /**
     * Aktualisiert Stammdaten (Name, Beschreibung, Basistyp) einer benutzerdefinierten Rolle (F-097).
     */
    public function update(Request $request, string $id): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
        }

        $roleId = (int) $id;
        if ($roleId <= 0) {
            Session::flash('error', Translator::trans('admin.roles.flash.not_found'));
            Response::redirect('/admin/roles');
        }

        $baseRoleValue = trim((string) $request->input('base_role', ''));
        $baseRole = UserRole::tryFrom($baseRoleValue);
        if ($baseRole === null) {
            Session::flash('error', Translator::trans('admin.roles.flash.invalid_base_role'));
            Response::redirect('/admin/roles');
        }

        $existing = $this->roleRepository->findById($roleId);

        $dto = new UpdateRoleDto(
            roleId:           $roleId,
            name:             (string) $request->input('name', ''),
            description:      (string) $request->input('description', ''),
            baseRole:         $baseRole,
            actorUserId:      $actorUserId,
            ipAddress:        $request->ip(),
            userAgent:        $request->userAgent(),
            actorBaseRole:    $this->resolveActorBaseRole(),
            actorPermissions: $this->resolveActorPermissions(),
        );

        try {
            $updated = $this->roleService->updateRole($dto);

            if ($existing !== null && $existing->baseRole !== $updated->baseRole) {
                $scStaffRoles = [UserRole::AGENT, UserRole::TEAMLEAD, UserRole::ADMIN];
                $leftScStaff = in_array($existing->baseRole, $scStaffRoles, true)
                    && !in_array($updated->baseRole, $scStaffRoles, true);

                $scAssignments = 0;
                if ($leftScStaff) {
                    try {
                        $scAssignments = $this->roleRepository->countServiceCenterAssignmentsForRole($roleId);
                    } catch (Throwable) {
                        $scAssignments = 0;
                    }
                }

                if ($leftScStaff && $scAssignments > 0) {
                    Session::flash(
                        'success',
                        Translator::trans('admin.roles.flash.updated_base_role_sc_warning', [
                            'name'     => $updated->name,
                            'old_base' => $existing->baseRole->label(),
                            'new_base' => $updated->baseRole->label(),
                            'sc_count' => $scAssignments,
                        ])
                    );
                } else {
                    Session::flash(
                        'success',
                        Translator::trans('admin.roles.flash.updated_base_role', [
                            'name'     => $updated->name,
                            'old_base' => $existing->baseRole->label(),
                            'new_base' => $updated->baseRole->label(),
                        ])
                    );
                }
            } else {
                Session::flash(
                    'success',
                    Translator::trans('admin.roles.flash.updated', [
                        'name' => $updated->name,
                    ])
                );
            }
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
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
            Session::flash('error', Translator::trans('admin.roles.flash.not_found'));
            Response::redirect('/admin/roles');
        }

        $roleLabel = $this->resolveLocalizedRoleName($role);

        View::render('admin/role_permissions', [
            'pageTitle'          => Translator::trans('admin.roles.permissions_page_title', ['role' => $roleLabel]),
            'role'               => $role,
            'groupedPermissions' => $this->permissionRepository->findAllGroupedByModule(),
            'rolePermissions'    => $this->roleRepository->findPermissionSlugsByRoleId($roleId),
            'rolePendingGrants'  => $this->roleService->getPermissionGrantsForRole($roleId),
            'dualControlSlugs'   => $this->permissionRepository->findDualControlSlugs(),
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
            roleId:           $roleId,
            permissionSlugs:  $cleanPermissions,
            actorUserId:      (int) Session::get('user_id', 0),
            ipAddress:        $request->ip(),
            userAgent:        $request->userAgent(),
            actorBaseRole:    $this->resolveActorBaseRole(),
            actorPermissions: $this->resolveActorPermissions(),
        );

        try {
            $result = $this->roleService->updatePermissions($dto);
            if ($result['dual_control_requested']) {
                $permList = implode(', ', $result['requested_permissions']);
                Session::flash(
                    'info',
                    Translator::trans('admin.roles.flash.permissions_updated_dual_control', ['permissions' => $permList])
                );
            } else {
                Session::flash('success', Translator::trans('admin.roles.flash.permissions_updated'));
            }
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect("/admin/roles/{$roleId}/permissions");
    }

    public function dualControlSettings(Request $request): void
    {
        View::render('admin/role_dual_control', [
            'pageTitle'                 => Translator::trans('admin.roles.dual_control_page_title'),
            'groupedPermissions'        => $this->permissionRepository->findAllGroupedByModule(),
            'dualControlSlugs'          => $this->permissionRepository->findDualControlSlugs(),
            'immutableDualControlSlugs' => \App\Services\RoleService::DUAL_CONTROL_PERMISSIONS,
            'pendingRemovals'           => $this->roleService->getPendingDualControlRemovals(),
        ]);
    }

    public function updateDualControlSettings(Request $request): void
    {
        if (!$this->isActorSystemAdmin()) {
            Response::abort($request, 403, Translator::trans('admin.roles.flash.dual_control_forbidden'));
        }

        $selectedSlugs = (array) $request->input('dual_control_slugs', []);
        $cleanSlugs = [];
        foreach ($selectedSlugs as $slug) {
            if (is_string($slug) && $slug !== '') {
                $cleanSlugs[] = $slug;
            }
        }

        $dto = new UpdateDualControlPermissionsDto(
            actorUserId:      (int) Session::get('user_id', 0),
            dualControlSlugs: $cleanSlugs,
            ipAddress:        $request->ip(),
            userAgent:        $request->userAgent(),
        );

        try {
            $result = $this->roleService->updateDualControlPermissions($dto);
            if ($result['dual_control_removal_requested']) {
                $removalList = implode(', ', $result['requested_removals']);
                $flashKey = $result['added_permissions'] !== []
                    ? 'admin.roles.flash.dual_control_removal_requested_with_added'
                    : 'admin.roles.flash.dual_control_removal_requested';
                Session::flash('info', Translator::trans($flashKey, ['permissions' => $removalList]));
            } else {
                Session::flash('success', Translator::trans('admin.roles.flash.dual_control_saved'));
            }
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/roles/dual-control');
    }

    public function approvePermissionGrant(Request $request, string $id): void
    {
        $requestId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
        }
        $comment = trim((string) $request->input('comment', ''));

        $dto = new DecidePermissionGrantDto(
            requestId:      $requestId,
            reviewerUserId: $actorUserId,
            decision:       PermissionGrantStatus::APPROVED,
            comment:        $comment !== '' ? $comment : Translator::trans('admin.roles.default_approve_comment'),
            ipAddress:      $request->ip(),
            userAgent:      $request->userAgent(),
        );

        try {
            $grant = $this->roleService->decidePermissionGrant($dto);
            if ($grant->grantType === PermissionGrantType::DUAL_CONTROL_REMOVAL) {
                Session::flash('success', Translator::trans('admin.roles.flash.grant_approved_dc_removal', [
                    'permission' => (string) $grant->permissionSlug,
                ]));
            } elseif ($grant->grantType === PermissionGrantType::ROLE_ASSIGNMENT) {
                $userName = $grant->targetUserName ?? Translator::trans('admin.common.user_fallback', ['id' => (int) $grant->targetUserId]);
                $roleName = $this->resolveLocalizedGrantRoleName($grant->roleSlug, $grant->roleName, $grant->roleId);
                Session::flash('success', Translator::trans('admin.roles.flash.grant_approved_role_assignment', [
                    'user' => $userName,
                    'role' => $roleName,
                ]));
            } else {
                Session::flash('success', Translator::trans('admin.roles.flash.grant_approved_permission', [
                    'permission' => (string) $grant->permissionSlug,
                ]));
            }
        } catch (\App\Exceptions\AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        $returnUrl = trim((string) $request->input('return_url', '/admin/roles'));
        if (!\App\Middleware\AuthMiddleware::isSafeRedirectUrl($returnUrl)) {
            $returnUrl = '/admin/roles';
        }
        Response::redirect($returnUrl);
    }

    public function rejectPermissionGrant(Request $request, string $id): void
    {
        $requestId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
        }
        $comment = trim((string) $request->input('comment', ''));

        $dto = new DecidePermissionGrantDto(
            requestId:      $requestId,
            reviewerUserId: $actorUserId,
            decision:       PermissionGrantStatus::REJECTED,
            comment:        $comment !== '' ? $comment : Translator::trans('admin.roles.default_reject_comment'),
            ipAddress:      $request->ip(),
            userAgent:      $request->userAgent(),
        );

        try {
            $grant = $this->roleService->decidePermissionGrant($dto);
            if ($grant->grantType === PermissionGrantType::DUAL_CONTROL_REMOVAL) {
                Session::flash('warning', Translator::trans('admin.roles.flash.grant_rejected_dc_removal', [
                    'permission' => (string) $grant->permissionSlug,
                ]));
            } elseif ($grant->grantType === PermissionGrantType::ROLE_ASSIGNMENT) {
                $userName = $grant->targetUserName ?? Translator::trans('admin.common.user_fallback', ['id' => (int) $grant->targetUserId]);
                $roleName = $this->resolveLocalizedGrantRoleName($grant->roleSlug, $grant->roleName, $grant->roleId);
                Session::flash('warning', Translator::trans('admin.roles.flash.grant_rejected_role_assignment', [
                    'user' => $userName,
                    'role' => $roleName,
                ]));
            } else {
                Session::flash('warning', Translator::trans('admin.roles.flash.grant_rejected_permission', [
                    'permission' => (string) $grant->permissionSlug,
                ]));
            }
        } catch (\App\Exceptions\AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        $returnUrl = trim((string) $request->input('return_url', '/admin/roles'));
        if (!\App\Middleware\AuthMiddleware::isSafeRedirectUrl($returnUrl)) {
            $returnUrl = '/admin/roles';
        }
        Response::redirect($returnUrl);
    }

    public function delete(Request $request, string $id): void
    {
        $roleId = (int) $id;
        $targetRole = $this->roleRepository->findById($roleId);
        if (
            $targetRole !== null
            && !$this->isActorSystemAdmin()
            && $this->roleService->isRolePrivileged($targetRole)
        ) {
            Response::abort($request, 403, Translator::trans('admin.roles.flash.delete_privileged_forbidden'));
        }

        try {
            $this->roleService->deleteRole(
                roleId:      $roleId,
                actorUserId: (int) Session::get('user_id', 0),
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans('admin.roles.flash.deleted'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/roles');
    }

    private function resolveLocalizedRoleName(\App\Models\Role $role): string
    {
        $key = 'roles_permissions.roles.' . $role->slug . '.name';
        if ($role->isSystem && Translator::has($key)) {
            return Translator::trans($key);
        }

        return $role->name;
    }

    private function resolveLocalizedGrantRoleName(?string $roleSlug, ?string $roleName, ?int $roleId): string
    {
        if ($roleSlug !== null && $roleSlug !== '') {
            $key = 'roles_permissions.roles.' . $roleSlug . '.name';
            if (Translator::has($key)) {
                return Translator::trans($key);
            }
        }

        return $roleName ?? Translator::trans('admin.common.role_fallback', ['id' => (int) $roleId]);
    }

    private function isActorSystemAdmin(): bool
    {
        return (string) Session::get('role_slug', '') === 'admin';
    }

    private function resolveActorBaseRole(): UserRole
    {
        // Nur die echte Systemrolle 'admin' gilt als Admin; Custom-Rollen mit base_role='admin' erhalten keine Admin-Sonderrechte
        $slug = (string) Session::get('role_slug', '');
        if ($slug === 'admin') {
            return UserRole::ADMIN;
        }
        $base = (string) Session::get('base_role', '');
        if ($base === 'admin') {
            return UserRole::AGENT;
        }
        return UserRole::tryFrom($base) ?? UserRole::tryFrom($slug) ?? UserRole::REQUESTER;
    }

    /**
     * @return list<string>
     */
    private function resolveActorPermissions(): array
    {
        return array_values(array_map('strval', (array) Session::get('permissions', [])));
    }
}
