<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\CreateRoleDto;
use App\DTOs\DecidePermissionGrantDto;
use App\DTOs\UpdateDualControlPermissionsDto;
use App\DTOs\UpdateRolePermissionsDto;
use App\Enums\PermissionGrantStatus;
use App\Enums\PermissionGrantType;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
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
            'pageTitle'        => 'Rollen- & Berechtigungsverwaltung – ServiceAnker',
            'roles'            => $roles,
            'userCounts'       => $userCounts,
            'baseRoles'        => UserRole::cases(),
            'pendingGrants'    => $this->roleService->getPendingPermissionGrants(),
            'dualControlSlugs' => $this->permissionRepository->findDualControlSlugs(),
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
                "Die neue Custom-Rolle '{$created->name}' ({$created->slug}) wurde erfolgreich erstellt und im Audit-Log vermerkt."
            );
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
            Session::flash('error', 'Rolle nicht gefunden.');
            Response::redirect('/admin/roles');
        }

        View::render('admin/role_permissions', [
            'pageTitle'          => "Berechtigungs-Matrix: {$role->name} – ServiceAnker",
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
                    "Berechtigungen aktualisiert. Für die Vergabe von '{$permList}' ist ein technisches Vier-Augen-Prinzip erforderlich. Der Freigabeantrag wurde hinterlegt und muss von einer zweiten berechtigten Person genehmigt werden."
                );
            } else {
                Session::flash('success', 'Berechtigungen erfolgreich aktualisiert.');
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
            'pageTitle'          => '4-Augen-Prinzip (Dual Control) Konfiguration – ServiceAnker',
            'groupedPermissions' => $this->permissionRepository->findAllGroupedByModule(),
            'dualControlSlugs'   => $this->permissionRepository->findDualControlSlugs(),
            'pendingRemovals'    => $this->roleService->getPendingDualControlRemovals(),
        ]);
    }

    public function updateDualControlSettings(Request $request): void
    {
        if ($this->resolveActorBaseRole() !== UserRole::ADMIN) {
            Response::abort($request, 403, 'Zugriff verweigert: Nur Administratoren dürfen das Vier-Augen-Prinzip konfigurieren.');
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
                $addedNote = $result['added_permissions'] !== []
                    ? ' Neu aktivierte 4AP-Rechte wurden sofort übernommen.'
                    : '';
                Session::flash(
                    'info',
                    "Für das Entfernen der 4-Augen-Pflicht bei '{$removalList}' ist eine Zweitprüfung erforderlich. Der Freigabeantrag wurde hinterlegt und muss von einem zweiten Administrator genehmigt werden.{$addedNote}"
                );
            } else {
                Session::flash('success', '4-Augen-Prinzip (Dual Control) Konfiguration erfolgreich gespeichert.');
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
        $comment = trim((string) $request->input('comment', ''));

        $dto = new DecidePermissionGrantDto(
            requestId:      $requestId,
            reviewerUserId: $actorUserId,
            decision:       PermissionGrantStatus::APPROVED,
            comment:        $comment !== '' ? $comment : 'Freigabe durch Zweitprüfer',
            ipAddress:      $request->ip(),
            userAgent:      $request->userAgent(),
        );

        try {
            $grant = $this->roleService->decidePermissionGrant($dto);
            if ($grant->grantType === PermissionGrantType::DUAL_CONTROL_REMOVAL) {
                Session::flash('success', "Die 4-Augen-Pflicht für die Berechtigung '{$grant->permissionSlug}' wurde im Vier-Augen-Prinzip aufgehoben.");
            } elseif ($grant->grantType === PermissionGrantType::ROLE_ASSIGNMENT) {
                $userName = $grant->targetUserName ?? ('Benutzer #' . $grant->targetUserId);
                $roleName = $grant->roleName ?? ('Rolle #' . $grant->roleId);
                Session::flash('success', "Die Zuweisung von '{$userName}' zur privilegierten 4AP-Rolle '{$roleName}' wurde im Vier-Augen-Prinzip erfolgreich freigegeben.");
            } else {
                Session::flash('success', "Die Berechtigung '{$grant->permissionSlug}' wurde im Vier-Augen-Prinzip erfolgreich freigegeben.");
            }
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
        $comment = trim((string) $request->input('comment', ''));

        $dto = new DecidePermissionGrantDto(
            requestId:      $requestId,
            reviewerUserId: $actorUserId,
            decision:       PermissionGrantStatus::REJECTED,
            comment:        $comment !== '' ? $comment : 'Abgelehnt durch Zweitprüfer',
            ipAddress:      $request->ip(),
            userAgent:      $request->userAgent(),
        );

        try {
            $grant = $this->roleService->decidePermissionGrant($dto);
            if ($grant->grantType === PermissionGrantType::DUAL_CONTROL_REMOVAL) {
                Session::flash('warning', "Der Antrag zur Aufhebung der 4-Augen-Pflicht für '{$grant->permissionSlug}' wurde abgelehnt. Der 4AP-Schutz bleibt aktiv.");
            } elseif ($grant->grantType === PermissionGrantType::ROLE_ASSIGNMENT) {
                $userName = $grant->targetUserName ?? ('Benutzer #' . $grant->targetUserId);
                $roleName = $grant->roleName ?? ('Rolle #' . $grant->roleId);
                Session::flash('warning', "Der Freigabeantrag für die Zuweisung von '{$userName}' zur Rolle '{$roleName}' wurde abgelehnt.");
            } else {
                Session::flash('warning', "Der Freigabeantrag für die Berechtigung '{$grant->permissionSlug}' wurde abgelehnt.");
            }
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
            && $this->resolveActorBaseRole() !== UserRole::ADMIN
            && ($targetRole->baseRole === UserRole::ADMIN || $targetRole->baseRole === UserRole::REVISOR)
        ) {
            Response::abort($request, 403, 'Zugriff verweigert: Nur Administratoren dürfen privilegierte Rollen löschen.');
        }

        try {
            $this->roleService->deleteRole(
                roleId:      $roleId,
                actorUserId: (int) Session::get('user_id', 0),
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', 'Rolle erfolgreich gelöscht.');
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        }

        Response::redirect('/admin/roles');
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
