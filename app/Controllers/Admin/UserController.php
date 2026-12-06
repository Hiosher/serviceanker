<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\CreateUserRequestDto;
use App\DTOs\DeactivateUserDto;
use App\DTOs\ResetFailedLoginAttemptsDto;
use App\DTOs\UpdateUserDto;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Repositories\PermissionRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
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
    ) {}

    public function index(Request $request): void
    {
        $isActiveRaw = $request->input('is_active');
        $isActive = ($isActiveRaw === '1' || $isActiveRaw === '0') ? (bool) (int) $isActiveRaw : null;

        $roleIdRaw = $request->input('role_id');
        $roleId = ($roleIdRaw !== null && $roleIdRaw !== '') ? (int) $roleIdRaw : null;

        $authSource = (string) $request->input('auth_source', '');
        $search = (string) $request->input('q', '');

        $users = $this->userRepository->findByFilters(
            isActive:   $isActive,
            roleId:     $roleId,
            authSource: $authSource !== '' ? $authSource : null,
            search:     $search !== '' ? $search : null,
        );

        View::render('admin/users', [
            'pageTitle'       => 'Benutzerverwaltung (RBAC) – ServiceAnker',
            'users'           => $users,
            'roles'           => $this->roleRepository->findAll(),
            'assignableStaff' => $this->userRepository->findAssignableStaff(),
            'nowUtc'          => new DateTimeImmutable('now', new DateTimeZone('UTC')),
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
        );

        try {
            $created = $this->authService->createUser($dto);
            if ($roleId > 0 && $created->roleId !== $roleId) {
                Session::flash(
                    'warning',
                    "Benutzer '{$created->username}' wurde zunächst mit der Basisrolle '{$created->roleName}' angelegt. Die angeforderte privilegierte Zielrolle erfordert eine 4-Augen-Freigabe."
                );
            } else {
                Session::flash(
                    'success',
                    "Benutzer '{$created->username}' ({$created->roleName}) wurde erfolgreich angelegt und im Audit-Log protokolliert."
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
            Session::flash('error', 'Der angeforderte Benutzer wurde nicht gefunden.');
            Response::redirect('/admin/users');
        }

        if (\App\Core\DemoMode::isEnabled() && \App\Core\DemoMode::isProtectedUsername($user->username)) {
            Session::flash(
                'warning',
                "Im öffentlichen Demo-Modus ist das Standard-Benutzerkonto '{$user->username}' schreibgeschützt und kann nicht bearbeitet werden."
            );
            Response::redirect('/admin/users');
        }

        $permRepo = $this->permissionRepository ?? \App\Core\Container::getInstance()->get(PermissionRepository::class);
        $dualControlSlugs = $permRepo->findDualControlSlugs();

        View::render('admin/user_edit', [
            'pageTitle'        => "Benutzer bearbeiten: {$user->fullName()} – ServiceAnker",
            'user'             => $user,
            'roles'            => $this->roleRepository->findAll(),
            'dualControlSlugs' => $dualControlSlugs,
            'nowUtc'           => new DateTimeImmutable('now', new DateTimeZone('UTC')),
        ]);
    }

    public function update(Request $request, string $id): void
    {
        $userId = (int) $id;
        $newPassword = $request->input('password');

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
        );

        try {
            $updated = $this->userService->updateUser($dto);
            if ($updated->roleId !== $dto->roleId) {
                $targetRole = $this->roleRepository->findById($dto->roleId);
                $targetRoleName = $targetRole?->name ?? "Rolle #{$dto->roleId}";
                Session::flash(
                    'info',
                    "Benutzerdaten aktualisiert. Die Zuweisung zur privilegierten 4AP-Rolle '{$targetRoleName}' erfordert eine Vier-Augen-Freigabe durch einen zweiten Administrator."
                );
            } else {
                Session::flash(
                    'success',
                    "Benutzer '{$updated->username}' wurde erfolgreich aktualisiert und im Audit-Log vermerkt."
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
                ? 'Benutzerkonto wurde erfolgreich deaktiviert und zugewiesene Tickets verarbeitet.'
                : 'Benutzerkonto wurde erfolgreich reaktiviert.';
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
            $email = $targetUser ? $targetUser->email : 'den Benutzer';
            Session::flash(
                'success',
                "Kennwort-Reset-E-Mail wurde erfolgreich an '{$email}' in die Versand-Warteschlange eingereiht."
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
            userId:      $userId,
            actorUserId: (int) Session::get('user_id', 0),
            ipAddress:   $request->ip(),
            userAgent:   $request->userAgent(),
        );

        try {
            $updated = $this->userService->resetFailedLoginAttempts($dto);
            Session::flash(
                'success',
                "Fehlbedienungszähler für Benutzer '{$updated->username}' wurde zurückgesetzt und eine eventuelle Kontosperre aufgehoben."
            );
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        $referer = (string) $request->server('HTTP_REFERER', '');
        if ($referer !== '' && str_contains($referer, "/admin/users/{$userId}/edit")) {
            Response::redirect("/admin/users/{$userId}/edit");
        }

        Response::redirect('/admin/users');
    }

    private function resolveActorBaseRole(): UserRole
    {
        $base = (string) Session::get('base_role', '');
        $slug = (string) Session::get('role_slug', '');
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
