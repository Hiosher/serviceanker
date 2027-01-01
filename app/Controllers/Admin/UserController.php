<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\AccessGovernance\AccessGovernanceContextDto;
use App\DTOs\CreateUserRequestDto;
use App\DTOs\DeactivateUserDto;
use App\DTOs\PaginationDto;
use App\DTOs\ResetFailedLoginAttemptsDto;
use App\DTOs\UpdateUserDto;
use App\Enums\SystemModule;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Repositories\PermissionRepository;
use App\Repositories\RoleRepository;
use App\Repositories\ServiceCenterRepository;
use App\Repositories\UserRepository;
use App\Services\AccessGovernanceService;
use App\Services\AuthService;
use App\Services\CiAssignmentService;
use App\Services\LocationService;
use App\Services\ModuleManagementService;
use App\Services\PasswordResetService;
use App\Services\UserService;
use DateTimeImmutable;
use DateTimeZone;

final readonly class UserController
{
    public function __construct(
        private AuthService $authService,
        private UserService $userService,
        private UserRepository $userRepository,
        private RoleRepository $roleRepository,
        private ?PasswordResetService $passwordResetService = null,
        private ?PermissionRepository $permissionRepository = null,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
    ) {}

    public function index(Request $request): void
    {
        $isActiveRaw = $request->input('is_active');
        $isActive = ($isActiveRaw === '1' || $isActiveRaw === '0') ? (bool) (int) $isActiveRaw : null;

        $roleIdRaw = $request->input('role_id');
        $roleId = ($roleIdRaw !== null && $roleIdRaw !== '') ? (int) $roleIdRaw : null;

        $authSource = (string) $request->input('auth_source', '');
        $search = (string) $request->input('q', '');

        $totalUsers = $this->userRepository->countByFilters(
            isActive:   $isActive,
            roleId:     $roleId,
            authSource: $authSource !== '' ? $authSource : null,
            search:     $search !== '' ? $search : null,
        );

        $pagination = PaginationDto::fromRequest(
            request:         $request,
            totalItems:      $totalUsers,
            basePath:        '/admin/users',
            queryParams:     [
                'is_active'   => $isActiveRaw !== null && $isActiveRaw !== '' ? (string) $isActiveRaw : '',
                'role_id'     => $roleId !== null ? (string) $roleId : '',
                'auth_source' => $authSource,
                'q'           => $search,
            ],
            autoModeEnabled: true,
            viewportKey:     'admin_users',
        );

        $users = $this->userRepository->findByFilters(
            isActive:   $isActive,
            roleId:     $roleId,
            authSource: $authSource !== '' ? $authSource : null,
            search:     $search !== '' ? $search : null,
            limit:      $pagination->limit(),
            offset:     $pagination->offset(),
        );

        $userCenterMemberships = [];
        if ($this->serviceCenterRepository !== null && $users !== []) {
            try {
                $userIds = array_map(static fn($u): int => $u->id, $users);
                $userCenterMemberships = $this->serviceCenterRepository->findCenterMembershipsForUsers($userIds);
            } catch (\Throwable) {
                $userCenterMemberships = [];
            }
        }

        $activeLocations = [];
        $assignedCiCounts = [];
        try {
            $pdo = Database::getConnection();
            $activeLocations = (new LocationService($pdo))->listTree(onlyActive: true, includeUsageCounts: false);
            if ($users !== []) {
                $uIds = array_map(static fn($u): int => $u->id, $users);
                $ph = [];
                $p = [];
                foreach ($uIds as $idx => $uid) {
                    $key = ':au_' . $idx;
                    $ph[] = $key;
                    $p[$key] = $uid;
                }
                $stmt = $pdo->prepare(
                    "SELECT `assigned_user_id`, COUNT(*) AS `cnt` FROM `configuration_items` WHERE `assigned_user_id` IN (" . implode(', ', $ph) . ") AND `status` <> 'decommissioned' GROUP BY `assigned_user_id`"
                );
                if ($stmt !== false) {
                    $stmt->execute($p);
                    while ($r = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                        $assignedCiCounts[(int) $r['assigned_user_id']] = (int) $r['cnt'];
                    }
                }
            }
        } catch (\Throwable) {
            // Tolerant bei Minimal-Testumgebungen
        }

        View::render('admin/users', [
            'pageTitle'             => Translator::trans('admin.users.page_title'),
            'users'                 => $users,
            'totalUsers'            => $totalUsers,
            'pagination'            => $pagination,
            'roles'                 => $this->roleRepository->findAll(),
            'assignableStaff'       => $this->userRepository->findAssignableStaff(),
            'userCenterMemberships' => $userCenterMemberships,
            'activeLocations'       => $activeLocations,
            'assignedCiCounts'      => $assignedCiCounts,
            'nowUtc'                => new DateTimeImmutable('now', new DateTimeZone('UTC')),
            'filters'         => [
                'is_active'   => $isActiveRaw !== null && $isActiveRaw !== '' ? (string) $isActiveRaw : '',
                'role_id'     => $roleId !== null ? (string) $roleId : '',
                'auth_source' => $authSource,
                'q'           => $search,
            ],
        ]);
    }

    public function store(Request $request): void
    {
        $roleId = (int) $request->input('role_id', 0);
        $role = null;

        if ($roleId > 0) {
            $roleObj = $this->roleRepository->findById($roleId);
            $role = $roleObj?->baseRole ?? UserRole::REQUESTER;
        } else {
            $roleValue = (string) $request->input('role', UserRole::REQUESTER->value);
            $role = UserRole::tryFrom($roleValue) ?? UserRole::REQUESTER;
            $roleObj = $this->roleRepository->findBySlug($role->value);
            $roleId = $roleObj?->id ?? 0;
        }

        $locationRaw = $request->input('location_id');
        $locationId = ($locationRaw !== null && $locationRaw !== '' && is_numeric($locationRaw) && (int) $locationRaw > 0)
            ? (int) $locationRaw
            : null;

        $dto = new CreateUserRequestDto(
            username:         (string) $request->input('username', ''),
            email:            (string) $request->input('email', ''),
            plainPassword:    (string) $request->input('password', ''),
            firstName:        (string) $request->input('first_name', ''),
            lastName:         (string) $request->input('last_name', ''),
            role:             $role,
            department:       (string) $request->input('department', ''),
            phone:            (string) $request->input('phone', ''),
            actorUserId:      (int) Session::get('user_id', 0),
            ipAddress:        $request->ip(),
            userAgent:        $request->userAgent(),
            roleId:           $roleId > 0 ? $roleId : null,
            actorBaseRole:    $this->resolveActorBaseRole(),
            actorPermissions: $this->resolveActorPermissions(),
            locationId:       $locationId,
        );

        try {
            $created = $this->authService->createUser($dto);
            $createdRoleName = $this->resolveLocalizedRoleName($created->roleId, $created->roleName);
            if ($roleId > 0 && $created->roleId !== $roleId) {
                Session::flash(
                    'warning',
                    Translator::trans('admin.users.flash.created_pending_dual_control', [
                        'username' => $created->username,
                        'role'     => $createdRoleName,
                    ])
                );
            } else {
                Session::flash(
                    'success',
                    Translator::trans('admin.users.flash.created', [
                        'username' => $created->username,
                        'role'     => $createdRoleName,
                    ])
                );
            }
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/users');
    }

    public function edit(Request $request, string $id): void
    {
        $userId = (int) $id;
        $user = $this->userRepository->findById($userId);

        if ($user === null) {
            Session::flash('error', Translator::trans('admin.users.flash.not_found'));
            Response::redirect('/admin/users');
        }

        if (\App\Core\DemoMode::isEnabled() && \App\Core\DemoMode::isProtectedUsername($user->username)) {
            Session::flash(
                'warning',
                Translator::trans('admin.users.flash.demo_protected', ['username' => $user->username])
            );
            Response::redirect('/admin/users');
        }

        $permRepo = $this->permissionRepository ?? \App\Core\Container::getInstance()->get(PermissionRepository::class);
        $dualControlSlugs = $permRepo->findDualControlSlugs();
        $activeLocations = [];
        $assignedCis = [];
        $governanceProfile = null;
        try {
            $pdo = Database::getConnection();
            $activeLocations = (new LocationService($pdo))->listTree(onlyActive: true, includeUsageCounts: false);
            $assignedCis = (new CiAssignmentService($pdo))->getActiveAssignedCisForUser($user->id);
            $actorUid = (int) Session::get('user_id', 0);
            if ($actorUid > 0) {
                $modSvc = new ModuleManagementService();
                $rawPerms = Session::get('permissions', []);
                $perms = is_array($rawPerms) ? array_values(array_map('strval', $rawPerms)) : [];
                $govCtx = new AccessGovernanceContextDto(
                    actorUserId:              $actorUid,
                    actorRoleSlug:            (string) Session::get('role_slug', 'requester'),
                    actorPermissions:         $perms,
                    actorIsRevisor:           Session::isReadOnlyRevisor(),
                    irmModuleEnabled:         $modSvc->isEnabled(SystemModule::IRM),
                    procurementModuleEnabled: $modSvc->isEnabled(SystemModule::APP_PROCUREMENT),
                    changeModuleEnabled:      $modSvc->isEnabled(SystemModule::CHANGE_MANAGEMENT),
                    cmdbModuleEnabled:        $modSvc->isEnabled(SystemModule::CMDB),
                    ticketingModuleEnabled:   $modSvc->isEnabled(SystemModule::TICKETING),
                    scimModuleEnabled:        $modSvc->isEnabled(SystemModule::SCIM),
                );
                $governanceProfile = (new AccessGovernanceService($pdo))->inspectUser($govCtx, $user->id);
            }
        } catch (\Throwable) {
            // Tolerant
        }

        View::render('admin/user_edit', [
            'pageTitle'         => Translator::trans('admin.users.edit_page_title', ['name' => $user->fullName()]),
            'user'              => $user,
            'roles'             => $this->roleRepository->findAll(),
            'dualControlSlugs'  => $dualControlSlugs,
            'activeLocations'   => $activeLocations,
            'assignedCis'       => $assignedCis,
            'governanceProfile' => $governanceProfile,
            'nowUtc'            => new DateTimeImmutable('now', new DateTimeZone('UTC')),
        ]);
    }

    public function update(Request $request, string $id): void
    {
        $userId = (int) $id;
        $newPassword = $request->input('password');

        $locationRaw = $request->input('location_id');
        $locationIdProvided = $request->has('location_id');
        $locationId = ($locationRaw !== null && $locationRaw !== '' && is_numeric($locationRaw) && (int) $locationRaw > 0)
            ? (int) $locationRaw
            : null;

        $dto = new UpdateUserDto(
            userId:              $userId,
            username:            (string) $request->input('username', ''),
            email:               (string) $request->input('email', ''),
            firstName:           (string) $request->input('first_name', ''),
            lastName:            (string) $request->input('last_name', ''),
            roleId:              (int) $request->input('role_id', 0),
            department:          (string) $request->input('department', ''),
            phone:               (string) $request->input('phone', ''),
            newPassword:         $newPassword !== null && $newPassword !== '' ? (string) $newPassword : null,
            mustChangePassword:  (bool) $request->input('must_change_password', 0),
            actorUserId:         (int) Session::get('user_id', 0),
            ipAddress:           $request->ip(),
            userAgent:           $request->userAgent(),
            actorBaseRole:       $this->resolveActorBaseRole(),
            actorPermissions:    $this->resolveActorPermissions(),
            locationId:          $locationId,
            locationIdProvided:  $locationIdProvided,
        );

        try {
            $updated = $this->userService->updateUser($dto);
            if ($updated->roleId !== $dto->roleId) {
                $targetRoleName = $this->resolveLocalizedRoleName(
                    $dto->roleId,
                    Translator::trans('admin.common.role_fallback', ['id' => $dto->roleId])
                );
                Session::flash(
                    'info',
                    Translator::trans('admin.users.flash.updated_pending_dual_control', ['role' => $targetRoleName])
                );
            } else {
                Session::flash(
                    'success',
                    Translator::trans('admin.users.flash.updated', ['username' => $updated->username])
                );
            }
            Response::redirect('/admin/users');
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect("/admin/users/{$userId}/edit");
        }
    }

    public function toggleActive(Request $request, string $id): void
    {
        $userId = (int) $id;
        $deactivate = (bool) (int) $request->input('deactivate', 1);

        $reassignToRaw = $request->input('reassign_tickets_to');
        $reassignTo = ($reassignToRaw !== null && $reassignToRaw !== '' && (int) $reassignToRaw > 0)
            ? (int) $reassignToRaw
            : null;

        $dto = new DeactivateUserDto(
            userId:                  $userId,
            deactivate:              $deactivate,
            reassignTicketsToUserId: $reassignTo,
            actorUserId:             (int) Session::get('user_id', 0),
            ipAddress:               $request->ip(),
            userAgent:               $request->userAgent(),
            actorBaseRole:           $this->resolveActorBaseRole(),
            actorPermissions:        $this->resolveActorPermissions(),
        );

        try {
            $this->userService->toggleUserActive($dto);
            $msg = $deactivate
                ? Translator::trans('admin.users.flash.deactivated')
                : Translator::trans('admin.users.flash.reactivated');
            Session::flash('success', $msg);
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/users');
    }

    public function sendPasswordResetMail(Request $request, string $id): void
    {
        $userId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        $actorBaseRole = $this->resolveActorBaseRole();

        try {
            $resetService = $this->passwordResetService ?? \App\Core\Container::getInstance()->get(PasswordResetService::class);
            $resetService->sendResetMail(
                userId:        $userId,
                actorUserId:   $actorUserId > 0 ? $actorUserId : null,
                ipAddress:     $request->ip(),
                userAgent:     $request->userAgent(),
                actorBaseRole: $actorBaseRole,
            );

            $targetUser = $this->userRepository->findById($userId);
            Session::flash(
                'success',
                $targetUser !== null
                    ? Translator::trans('admin.users.flash.password_reset_queued', ['email' => $targetUser->email])
                    : Translator::trans('admin.users.flash.password_reset_queued_generic')
            );
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        $referer = (string) $request->server('HTTP_REFERER', '');
        if ($referer !== '' && str_contains($referer, "/admin/users/{$userId}/edit")) {
            Response::redirect("/admin/users/{$userId}/edit");
        }

        Response::redirect('/admin/users');
    }

    public function resetFailedLogins(Request $request, string $id): void
    {
        $userId = (int) $id;

        $dto = new ResetFailedLoginAttemptsDto(
            userId:           $userId,
            actorUserId:      (int) Session::get('user_id', 0),
            ipAddress:        $request->ip(),
            userAgent:        $request->userAgent(),
            actorBaseRole:    $this->resolveActorBaseRole(),
            actorPermissions: $this->resolveActorPermissions(),
        );

        try {
            $updated = $this->userService->resetFailedLoginAttempts($dto);
            Session::flash(
                'success',
                Translator::trans('admin.users.flash.failed_logins_reset', ['username' => $updated->username])
            );
        } catch (AuthorizationException $e) {
            Response::abort($request, 403, $e->getMessage());
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        $referer = (string) $request->server('HTTP_REFERER', '');
        if ($referer !== '' && str_contains($referer, "/admin/users/{$userId}/edit")) {
            Response::redirect("/admin/users/{$userId}/edit");
        }

        Response::redirect('/admin/users');
    }

    private function resolveLocalizedRoleName(?int $roleId, string $fallbackName): string
    {
        if ($roleId !== null && $roleId > 0) {
            $role = $this->roleRepository->findById($roleId);
            if ($role !== null) {
                $key = 'roles_permissions.roles.' . $role->slug . '.name';
                if ($role->isSystem && Translator::has($key)) {
                    return Translator::trans($key);
                }
                return $role->name;
            }
        }

        return $fallbackName;
    }

    private function resolveActorBaseRole(): UserRole
    {
        // Nur die echte Systemrolle 'admin' gilt als Admin; Custom-Rollen mit base_role='admin' erhalten keine Admin-Sonderrechte (SEC-01)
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
