<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\AccessGovernance\AccessGovernanceContextDto;
use App\DTOs\AssignUsersToRoleDto;
use App\DTOs\CreateRoleDto;
use App\DTOs\DecidePermissionGrantDto;
use App\DTOs\UpdateDualControlPermissionsDto;
use App\DTOs\UpdateRoleDto;
use App\DTOs\UpdateRolePermissionsDto;
use App\Enums\AccessGovernanceEntityType;
use App\Enums\PermissionGrantStatus;
use App\Enums\PermissionGrantType;
use App\Enums\SystemModule;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Repositories\CustomGroupRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\RoleRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\UserRepository;
use App\Services\AccessGovernanceService;
use App\Services\ModuleManagementService;
use App\Services\RoleService;
use App\Services\UserService;
use Throwable;

final readonly class RoleController
{
    public function __construct(
        private RoleService $roleService,
        private RoleRepository $roleRepository,
        private PermissionRepository $permissionRepository,
        private ?AccessGovernanceService $governanceService = null,
        private ?ModuleManagementService $moduleService = null,
        private ?UserService $userService = null,
        private ?UserRepository $userRepository = null,
        private ?CustomGroupRepository $customGroupRepository = null,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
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

        $inlineImpactMap = [];
        if ($this->governanceService !== null) {
            try {
                $actorUid = (int) Session::get('user_id', 0);
                if ($actorUid > 0) {
                    $rawPerms = Session::get('permissions', []);
                    $perms = is_array($rawPerms) ? array_values(array_map('strval', $rawPerms)) : [];
                    $govCtx = new AccessGovernanceContextDto(
                        actorUserId:              $actorUid,
                        actorRoleSlug:            (string) Session::get('role_slug', 'requester'),
                        actorPermissions:         $perms,
                        actorIsRevisor:           Session::isReadOnlyRevisor(),
                        irmModuleEnabled:         $this->moduleService?->isEnabled(SystemModule::IRM) ?? true,
                        procurementModuleEnabled: $this->moduleService?->isEnabled(SystemModule::APP_PROCUREMENT) ?? true,
                        changeModuleEnabled:      $this->moduleService?->isEnabled(SystemModule::CHANGE_MANAGEMENT) ?? true,
                        cmdbModuleEnabled:        $this->moduleService?->isEnabled(SystemModule::CMDB) ?? true,
                        ticketingModuleEnabled:   $this->moduleService?->isEnabled(SystemModule::TICKETING) ?? true,
                        scimModuleEnabled:        $this->moduleService?->isEnabled(SystemModule::SCIM) ?? false,
                    );
                    $inlineImpactMap = $this->governanceService->getInlineImpactMap($govCtx, AccessGovernanceEntityType::ROLE);
                }
            } catch (Throwable) {
                $inlineImpactMap = [];
            }
        }

        $isSystemAdmin = $this->isActorSystemAdmin();
        $dualControlSlugs = $this->permissionRepository->findDualControlSlugs();
        $pendingGrants = $this->roleService->getPendingPermissionGrants();
        $canManageUsers = Session::hasPermission('user.manage') && !Session::isReadOnlyRevisor() && $this->userService !== null;

        $roleAssignState = null;
        $assignableRoleIds = [];
        if ($canManageUsers && $this->userRepository !== null) {
            $actorUid = (int) Session::get('user_id', 0);
            $actorPerms = $this->resolveActorPermissions();
            $actorPermSet = array_flip($actorPerms);

            $roleById = [];
            $roleIsPrivById = [];
            $rolePermsById = [];
            $rolesPayload = [];
            foreach ($roles as $r) {
                $roleById[$r->id] = $r;
                $rPerms = $r->permissionSlugs !== []
                    ? $r->permissionSlugs
                    : $this->roleRepository->findPermissionSlugsByRoleId($r->id);
                $rolePermsById[$r->id] = $rPerms;
                $rIsPriv = $r->isPrivileged($dualControlSlugs)
                    || in_array($r->baseRole, [UserRole::ADMIN, UserRole::REVISOR], true);
                $roleIsPrivById[$r->id] = $rIsPriv;

                $canAssignThisRole = $isSystemAdmin;
                if (!$canAssignThisRole && !$rIsPriv) {
                    $canAssignThisRole = true;
                    foreach ($rPerms as $permSlug) {
                        if (!isset($actorPermSet[$permSlug])) {
                            $canAssignThisRole = false;
                            break;
                        }
                    }
                }
                if ($canAssignThisRole) {
                    $assignableRoleIds[$r->id] = true;
                }

                $rolesPayload[(string) $r->id] = [
                    'id'            => $r->id,
                    'slug'          => $r->slug,
                    'name'          => $this->resolveLocalizedRoleName($r),
                    'baseRole'      => $r->baseRole->value,
                    'baseRoleLabel' => $r->baseRole->label(),
                    'isPrivileged'  => $rIsPriv,
                    'isSystem'      => $r->isSystem,
                    'canAssign'     => $canAssignThisRole,
                ];
            }

            // Benutzerdefinierte Gruppenmitgliedschaften je Benutzer für transparente Anzeige im Modal laden (F-132)
            /** @var array<int, list<string>> $userGroupsMap */
            $userGroupsMap = [];
            if ($this->customGroupRepository !== null) {
                try {
                    foreach ($this->customGroupRepository->findAll() as $cg) {
                        foreach ($cg->memberUserIds as $memberUid) {
                            $userGroupsMap[$memberUid][] = $cg->name;
                        }
                    }
                } catch (Throwable) {
                    $userGroupsMap = [];
                }
            }

            /** @var array<int, list<int>> $pendingByRole */
            $pendingByRole = [];
            foreach ($pendingGrants as $grant) {
                if (
                    $grant->grantType === PermissionGrantType::ROLE_ASSIGNMENT
                    && $grant->roleId !== null
                    && $grant->targetUserId !== null
                ) {
                    $pendingByRole[$grant->roleId][] = $grant->targetUserId;
                }
            }

            $activeUsers = [];
            try {
                $activeUsers = $this->userRepository->findAllActive();
            } catch (Throwable) {
                $activeUsers = [];
            }

            /** @var array<int, int> $scCountByUser */
            $scCountByUser = [];
            if ($this->serviceCenterRepository !== null && $activeUsers !== []) {
                try {
                    $uIds = array_map(static fn($u): int => $u->id, $activeUsers);
                    $memberships = $this->serviceCenterRepository->findCenterMembershipsForUsers($uIds);
                    foreach ($memberships as $uid => $list) {
                        $scCountByUser[(int) $uid] = count($list);
                    }
                } catch (Throwable) {
                    $scCountByUser = [];
                }
            }

            $demoEnabled = \App\Core\DemoMode::isEnabled();
            $usersPayload = [];
            foreach ($activeUsers as $u) {
                $displayName = $u->fullName() !== '' ? $u->fullName() : $u->username;
                $uRoleModel = $roleById[$u->roleId] ?? null;
                $uRoleLabel = $uRoleModel !== null
                    ? $this->resolveLocalizedRoleName($uRoleModel)
                    : ($u->roleName !== '' ? $u->roleName : $u->role->label());
                $uRoleKey = $uRoleModel !== null ? $uRoleModel->slug : $u->roleSlug;
                $uIsPrivAccount = $roleIsPrivById[$u->roleId]
                    ?? ($u->role === UserRole::ADMIN || $u->role === UserRole::REVISOR || in_array($u->roleSlug, ['admin', 'revisor'], true));
                $uDemoLocked = $demoEnabled && \App\Core\DemoMode::isProtectedAccount($u->username);

                $canSwitchUser = !$uDemoLocked;
                if ($canSwitchUser && !$isSystemAdmin) {
                    if ($u->id === $actorUid || $uIsPrivAccount) {
                        $canSwitchUser = false;
                    } else {
                        foreach ($rolePermsById[$u->roleId] ?? [] as $existingPerm) {
                            if (!isset($actorPermSet[$existingPerm])) {
                                $canSwitchUser = false;
                                break;
                            }
                        }
                    }
                }

                $usersPayload[] = [
                    'id'                 => $u->id,
                    'name'               => $displayName,
                    'username'           => $u->username,
                    'email'              => $u->email,
                    'roleId'             => $u->roleId,
                    'role'               => $uRoleLabel,
                    'roleKey'            => $uRoleKey,
                    'baseRole'           => $u->role->value,
                    'authSource'         => strtolower($u->authSource),
                    'customGroups'       => $userGroupsMap[$u->id] ?? [],
                    'serviceCenterCount' => $scCountByUser[$u->id] ?? 0,
                    'canSwitch'          => $canSwitchUser,
                ];
            }

            $roleAssignState = [
                'roles'             => $rolesPayload,
                'users'             => $usersPayload,
                'pendingByRole'     => $pendingByRole,
                'actorIsSystemAdmin'=> $isSystemAdmin,
            ];
        }

        View::render('admin/roles', [
            'pageTitle'          => Translator::trans('admin.roles.page_title'),
            'roles'              => $roles,
            'userCounts'         => $userCounts,
            'scAssignmentCounts' => $scAssignmentCounts,
            'inlineImpactMap'    => $inlineImpactMap,
            'baseRoles'          => UserRole::cases(),
            'pendingGrants'      => $pendingGrants,
            'dualControlSlugs'   => $dualControlSlugs,
            'isSystemAdmin'      => $isSystemAdmin,
            'canManageUsers'     => $canManageUsers,
            'assignableRoleIds'  => $assignableRoleIds,
            'roleAssignState'    => $roleAssignState,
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

    /**
     * Weist einer Rolle mehrere aktive Benutzer zu (Rollenwechsel mit Gruppen-Transparenz & 4AP-Schutz, F-132).
     */
    public function assignUsers(Request $request, string $id): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0 || !Session::hasPermission('user.manage') || Session::isReadOnlyRevisor()) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
        }

        if ($this->userService === null) {
            Session::flash('error', Translator::trans('admin.roles.flash.not_found'));
            Response::redirect('/admin/roles');
        }

        $roleId = (int) $id;
        $targetRole = $roleId > 0 ? $this->roleRepository->findById($roleId) : null;
        if ($targetRole === null) {
            Session::flash('error', Translator::trans('admin.roles.flash.not_found'));
            Response::redirect('/admin/roles');
        }

        $rawUserIds = (array) $request->input('user_ids', []);
        $userIds = array_values(array_unique(array_map(
            'intval',
            array_filter($rawUserIds, static fn($v): bool => is_numeric($v) && (int) $v > 0)
        )));

        $dto = new AssignUsersToRoleDto(
            roleId:           $roleId,
            userIds:          $userIds,
            actorUserId:      $actorUserId,
            ipAddress:        $request->ip(),
            userAgent:        $request->userAgent(),
            actorBaseRole:    $this->resolveActorBaseRole(),
            actorPermissions: $this->resolveActorPermissions(),
        );

        try {
            $result = $this->userService->assignUsersToRole($dto);
            $roleLabel = $this->resolveLocalizedRoleName($targetRole);

            if ($result->requiresDualControl) {
                $reqCount = count($result->requestedDualControlUserIds);
                $pendingCount = count($result->alreadyPendingUserIds);
                if ($reqCount > 0 && $pendingCount > 0) {
                    Session::flash('info', Translator::trans('admin.roles.flash.users_assign_dual_control_partial', [
                        'count'   => $reqCount,
                        'pending' => $pendingCount,
                        'role'    => $roleLabel,
                    ]));
                } elseif ($reqCount > 0) {
                    Session::flash('info', Translator::trans('admin.roles.flash.users_assign_dual_control', [
                        'count' => $reqCount,
                        'role'  => $roleLabel,
                    ]));
                } elseif ($pendingCount > 0) {
                    Session::flash('info', Translator::trans('admin.roles.flash.users_assign_already_pending', [
                        'count' => $pendingCount,
                        'role'  => $roleLabel,
                    ]));
                } else {
                    Session::flash('info', Translator::trans('admin.roles.flash.users_assign_none_changed', [
                        'role' => $roleLabel,
                    ]));
                }
            } else {
                $assignedCount = count($result->assignedUserIds);
                if ($assignedCount > 0) {
                    if ($result->usersInCustomGroupsCount > 0) {
                        Session::flash('success', Translator::trans('admin.roles.flash.users_assigned_with_groups', [
                            'count'       => $assignedCount,
                            'role'        => $roleLabel,
                            'group_users' => $result->usersInCustomGroupsCount,
                        ]));
                    } else {
                        Session::flash('success', Translator::trans('admin.roles.flash.users_assigned', [
                            'count' => $assignedCount,
                            'role'  => $roleLabel,
                        ]));
                    }
                } else {
                    Session::flash('info', Translator::trans('admin.roles.flash.users_assign_none_changed', [
                        'role' => $roleLabel,
                    ]));
                }
            }
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/roles');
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
