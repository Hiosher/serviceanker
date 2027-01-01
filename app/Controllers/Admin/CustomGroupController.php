<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\AccessGovernance\AccessGovernanceContextDto;
use App\DTOs\SaveCustomGroupDto;
use App\Enums\SystemModule;
use App\Exceptions\ValidationException;
use App\Repositories\UserRepository;
use App\Services\AccessGovernanceService;
use App\Services\CustomGroupService;
use App\Services\ModuleManagementService;
use Throwable;

/**
 * Eigenständiger Web-Controller zur Verwaltung benutzerdefinierter Gruppen unter „Benutzer & Zugriff“ (F-132).
 *
 * Löst die bisherige Verortung im 2. Tab unter `/admin/service-centers` ab, zeigt modulübergreifende
 * Verwendungen (Service-Center, Workflows, IRM-Konnektor, Kollaborationen) und bietet direkte Sprunglinks
 * in die Zugriffs- & Organisations-Übersicht (`/admin/access-overview`).
 */
final readonly class CustomGroupController
{
    public function __construct(
        private CustomGroupService $customGroupService,
        private UserRepository $userRepository,
        private AccessGovernanceService $governanceService,
        private ModuleManagementService $moduleService,
    ) {}

    public function index(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
        }

        $customGroups = $this->customGroupService->listAllGroups();
        $allUsers = $this->userRepository->findAll();

        // Bereits zugewiesene (ggf. inzwischen deaktivierte) Mitglieder bleiben im Bearbeiten-Modal sichtbar,
        // damit Admins verwaiste Gruppenmitgliedschaften gezielt aufräumen können.
        $assignedMemberIds = [];
        foreach ($customGroups as $cg) {
            foreach ($cg->memberUserIds as $uid) {
                $assignedMemberIds[$uid] = true;
            }
        }

        $selectableUsers = array_values(array_filter(
            $allUsers,
            static fn($u): bool => ($u->isActive && !$u->isAnonymized) || (!$u->isAnonymized && isset($assignedMemberIds[$u->id]))
        ));
        usort($selectableUsers, static function ($a, $b): int {
            $nameA = $a->fullName() !== '' ? $a->fullName() : $a->username;
            $nameB = $b->fullName() !== '' ? $b->fullName() : $b->username;
            return strcasecmp($nameA, $nameB);
        });

        $rawPerms = Session::get('permissions', []);
        $perms = is_array($rawPerms) ? array_values(array_map('strval', $rawPerms)) : [];
        $ctx = new AccessGovernanceContextDto(
            actorUserId:              $actorUserId,
            actorRoleSlug:            (string) Session::get('role_slug', 'requester'),
            actorPermissions:         $perms,
            actorIsRevisor:           Session::isReadOnlyRevisor(),
            irmModuleEnabled:         $this->moduleService->isEnabled(SystemModule::IRM),
            procurementModuleEnabled: $this->moduleService->isEnabled(SystemModule::APP_PROCUREMENT),
            changeModuleEnabled:      $this->moduleService->isEnabled(SystemModule::CHANGE_MANAGEMENT),
            cmdbModuleEnabled:        $this->moduleService->isEnabled(SystemModule::CMDB),
            ticketingModuleEnabled:   $this->moduleService->isEnabled(SystemModule::TICKETING),
            scimModuleEnabled:        $this->moduleService->isEnabled(SystemModule::SCIM),
        );

        $usageSummary = $this->governanceService->getCustomGroupUsageSummary($ctx);

        $inactiveLabel = Translator::trans('admin.common.disabled');
        $usersPayload = [];
        foreach ($selectableUsers as $u) {
            $displayName = $u->fullName() !== '' ? $u->fullName() : $u->username;
            $usersPayload[] = [
                'id'            => $u->id,
                'name'          => $displayName,
                'email'         => $u->email,
                'role'          => $u->role->label(),
                'roleKey'       => $u->role->value,
                'isInactive'    => !$u->isActive,
                'inactiveBadge' => !$u->isActive ? $inactiveLabel : '',
            ];
        }

        $groupsPayload = [];
        foreach ($customGroups as $cg) {
            $groupsPayload[] = [
                'id'            => $cg->id,
                'name'          => $cg->name,
                'slug'          => $cg->slug,
                'description'   => (string) ($cg->description ?? ''),
                'isActive'      => $cg->isActive,
                'memberUserIds' => $cg->memberUserIds,
                'memberCount'   => $cg->memberCount,
            ];
        }

        $canManage = Session::hasPermission('service_center.manage') && !Session::isReadOnlyRevisor();

        View::render('admin/groups/index', [
            'pageTitle'     => Translator::trans('admin.groups.page_title'),
            'customGroups'  => $customGroups,
            'usageSummary'  => $usageSummary,
            'canManage'     => $canManage,
            'frontendState' => [
                'users'        => $usersPayload,
                'customGroups' => $groupsPayload,
            ],
        ]);
    }

    public function store(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
        }

        $memberIdsRaw = (array) $request->input('member_user_ids', []);
        $memberUserIds = array_values(array_unique(array_map(
            'intval',
            array_filter($memberIdsRaw, static fn($v): bool => is_numeric($v) && (int) $v > 0)
        )));

        $isActive = $request->input('is_active_present') !== null
            ? (bool) $request->input('is_active', false)
            : (bool) $request->input('is_active', true);

        $dto = new SaveCustomGroupDto(
            id:            null,
            name:          trim((string) $request->input('name', '')),
            slug:          trim((string) $request->input('slug', '')),
            description:   trim((string) $request->input('description', '')) ?: null,
            isActive:      $isActive,
            memberUserIds: $memberUserIds,
        );

        try {
            $group = $this->customGroupService->createGroup(
                dto:         $dto,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans('admin.service_centers.flash.group_created', ['name' => $group->name]));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin.service_centers.flash.group_create_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/groups');
    }

    public function update(Request $request, string|int $id): void
    {
        $groupId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
        }

        $memberIdsRaw = (array) $request->input('member_user_ids', []);
        $memberUserIds = array_values(array_unique(array_map(
            'intval',
            array_filter($memberIdsRaw, static fn($v): bool => is_numeric($v) && (int) $v > 0)
        )));

        $isActive = $request->input('is_active_present') !== null
            ? (bool) $request->input('is_active', false)
            : (bool) $request->input('is_active', true);

        $dto = new SaveCustomGroupDto(
            id:            $groupId,
            name:          trim((string) $request->input('name', '')),
            slug:          trim((string) $request->input('slug', '')),
            description:   trim((string) $request->input('description', '')) ?: null,
            isActive:      $isActive,
            memberUserIds: $memberUserIds,
        );

        try {
            $group = $this->customGroupService->updateGroup(
                dto:         $dto,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans('admin.service_centers.flash.group_updated', ['name' => $group->name]));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin.service_centers.flash.group_update_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/groups');
    }

    public function delete(Request $request, string|int $id): void
    {
        $groupId = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
        }

        try {
            $this->customGroupService->deleteGroup(
                id:          $groupId,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );
            Session::flash('success', Translator::trans('admin.service_centers.flash.group_deleted'));
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin.service_centers.flash.group_delete_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/groups');
    }
}
