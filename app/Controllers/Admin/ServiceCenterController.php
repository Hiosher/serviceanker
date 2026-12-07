<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\DecommissionServiceCenterDto;
use App\DTOs\SaveCustomGroupDto;
use App\DTOs\SaveServiceCenterDto;
use App\Exceptions\ValidationException;
use App\Repositories\CsatRepository;
use App\Repositories\LdapGroupMappingRepository;
use App\Repositories\UserRepository;
use App\Services\CustomGroupService;
use App\Services\ServiceCenterService;
use Throwable;

/**
 * Web-Controller zur Verwaltung von Service-Centern, Außerbetriebnahme und Agent-/Gruppen-Zuweisungen im ESM (F-002).
 * Zugriff für Administratoren (service_center.manage).
 */
final readonly class ServiceCenterController
{
    public function __construct(
        private ServiceCenterService $serviceCenterService,
        private UserRepository $userRepository,
        private CsatRepository $csatRepository,
        private CustomGroupService $customGroupService,
        private LdapGroupMappingRepository $ldapGroupMappingRepository,
    ) {}

    public function index(Request $request): void
    {
        $centers = $this->serviceCenterService->listAllCenters();
        $activeCenters = array_values(array_filter($centers, fn($c) => $c->isActive));
        $staffUsers = $this->userRepository->findAssignableStaff();
        $customGroups = $this->customGroupService->listAllGroups();

        // Bekannte LDAP-Gruppen aus LDAP-Mappings ermitteln
        $knownLdapGroups = [];
        try {
            $ldapMappings = $this->ldapGroupMappingRepository->findAll();
            foreach ($ldapMappings as $m) {
                $knownLdapGroups[$m->groupName] = $m->groupName;
            }
        } catch (Throwable) {
            // Unkritisch falls keine Mappings vorhanden oder LDAP nicht konfiguriert
        }

        // Mappings für direkte Bearbeiter und Gruppen vorladen
        $assignedMap = [];
        $assignedGroupsMap = [];
        $assignedCustomGroupMap = [];
        $assignedLdapGroupMap = [];

        foreach ($centers as $center) {
            $assignedMap[$center->id] = $this->serviceCenterService->getAssignedUserIds($center->id);
            $groups = $this->serviceCenterService->getAssignedGroups($center->id);
            $assignedGroupsMap[$center->id] = $groups;

            $customIds = [];
            $ldapNames = [];
            foreach ($groups as $g) {
                if ($g->groupType === 'custom' && $g->customGroupId !== null) {
                    $customIds[] = $g->customGroupId;
                } elseif ($g->groupType === 'ldap' && $g->ldapGroupName !== null) {
                    $ldapNames[] = $g->ldapGroupName;
                    $knownLdapGroups[$g->ldapGroupName] = $g->ldapGroupName;
                }
            }
            $assignedCustomGroupMap[$center->id] = $customIds;
            $assignedLdapGroupMap[$center->id] = $ldapNames;
        }

        $isGlobalCsatEnabled = $this->csatRepository->getCsatSettings()->enabled;

        View::render('admin/service_centers/index', [
            'pageTitle'              => Translator::trans('admin.service_centers.page_title'),
            'centers'                => $centers,
            'activeCenters'          => $activeCenters,
            'staffUsers'             => $staffUsers,
            'customGroups'           => $customGroups,
            'knownLdapGroups'        => array_values($knownLdapGroups),
            'assignedMap'            => $assignedMap,
            'assignedGroupsMap'      => $assignedGroupsMap,
            'assignedCustomGroupMap' => $assignedCustomGroupMap,
            'assignedLdapGroupMap'   => $assignedLdapGroupMap,
            'isGlobalCsatEnabled'    => $isGlobalCsatEnabled,
        ]);
    }

    public function store(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        $agentIdsRaw = (array) $request->input('agent_user_ids', []);
        $agentUserIds = array_map('intval', array_filter($agentIdsRaw, fn($v) => is_numeric($v) && (int) $v > 0));

        $customGroupIdsRaw = (array) $request->input('custom_group_ids', []);
        $customGroupIds = array_map('intval', array_filter($customGroupIdsRaw, fn($v) => is_numeric($v) && (int) $v > 0));

        $ldapGroupsRaw = (array) $request->input('ldap_groups', []);
        $ldapGroupNames = array_values(array_unique(array_filter(array_map('trim', $ldapGroupsRaw))));

        $newCustomLdap = trim((string) $request->input('new_ldap_group', ''));
        if ($newCustomLdap !== '') {
            $ldapGroupNames[] = $newCustomLdap;
            $ldapGroupNames = array_values(array_unique($ldapGroupNames));
        }

        $primaryUserId = $request->input('primary_user_id') !== null && is_numeric($request->input('primary_user_id'))
            ? (int) $request->input('primary_user_id')
            : null;

        $dto = new SaveServiceCenterDto(
            id:                  null,
            slug:                trim((string) $request->input('slug', '')),
            codePrefix:          trim((string) $request->input('code_prefix', 'IT')),
            name:                trim((string) $request->input('name', '')),
            description:         trim((string) $request->input('description', '')) ?: null,
            contactEmail:        trim((string) $request->input('contact_email', '')) ?: null,
            defaultSlaProfileId: null,
            isConfidential:      (bool) $request->input('is_confidential', false),
            isActive:            (bool) $request->input('is_active', true),
            isCsatEnabled:       (bool) $request->input('is_csat_enabled', false),
            aiEnabled:           (bool) $request->input('ai_enabled', true),
            agentUserIds:        $agentUserIds,
            primaryUserId:       $primaryUserId,
            customGroupIds:      $customGroupIds,
            ldapGroupNames:      $ldapGroupNames,
        );

        try {
            $center = $this->serviceCenterService->createCenter(
                dto:         $dto,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );

            Session::flash('success', Translator::trans('admin.service_centers.flash.created', ['name' => $center->name]));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin.service_centers.flash.create_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/service-centers');
    }

    public function update(Request $request, string|int $id): void
    {
        $centerId    = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);

        $dto = new SaveServiceCenterDto(
            id:                  $centerId,
            slug:                trim((string) $request->input('slug', '')),
            codePrefix:          trim((string) $request->input('code_prefix', 'IT')),
            name:                trim((string) $request->input('name', '')),
            description:         trim((string) $request->input('description', '')) ?: null,
            contactEmail:        trim((string) $request->input('contact_email', '')) ?: null,
            defaultSlaProfileId: null,
            isConfidential:      (bool) $request->input('is_confidential', false),
            isActive:            (bool) $request->input('is_active', true),
            isCsatEnabled:       (bool) $request->input('is_csat_enabled', false),
            aiEnabled:           (bool) $request->input('ai_enabled', true),
        );

        try {
            $center = $this->serviceCenterService->updateCenter(
                dto:         $dto,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );

            Session::flash('success', Translator::trans('admin.service_centers.flash.updated', ['name' => $center->name]));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin.service_centers.flash.update_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/service-centers');
    }

    public function assignAgents(Request $request, string|int $id): void
    {
        $centerId     = (int) $id;
        $actorUserId  = (int) Session::get('user_id', 0);

        $agentIdsRaw  = (array) $request->input('agent_user_ids', []);
        $agentUserIds = array_map('intval', array_filter($agentIdsRaw, fn($v) => is_numeric($v) && (int) $v > 0));

        $customGroupIdsRaw = (array) $request->input('custom_group_ids', []);
        $customGroupIds = array_map('intval', array_filter($customGroupIdsRaw, fn($v) => is_numeric($v) && (int) $v > 0));

        $ldapGroupsRaw = (array) $request->input('ldap_groups', []);
        $ldapGroupNames = array_values(array_unique(array_filter(array_map('trim', $ldapGroupsRaw))));

        $newCustomLdap = trim((string) $request->input('new_ldap_group', ''));
        if ($newCustomLdap !== '') {
            $ldapGroupNames[] = $newCustomLdap;
            $ldapGroupNames = array_values(array_unique($ldapGroupNames));
        }

        $primaryUserId = $request->input('primary_user_id') !== null && is_numeric($request->input('primary_user_id'))
            ? (int) $request->input('primary_user_id')
            : null;

        try {
            $this->serviceCenterService->syncHandlers(
                centerId:       $centerId,
                agentUserIds:   $agentUserIds,
                customGroupIds: $customGroupIds,
                ldapGroupNames: $ldapGroupNames,
                actorUserId:    $actorUserId,
                primaryUserId:  $primaryUserId,
                ipAddress:      $request->ip(),
                userAgent:      $request->userAgent(),
            );

            Session::flash('success', Translator::trans('admin.service_centers.flash.handlers_saved'));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin.service_centers.flash.handlers_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/service-centers');
    }

    /**
     * Außerbetriebnahme eines Service-Centers.
     */
    public function decommission(Request $request, string|int $id): void
    {
        $centerId    = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);

        $targetCenterIdRaw = $request->input('target_center_id');
        $targetCenterId = ($targetCenterIdRaw !== null && is_numeric($targetCenterIdRaw) && (int) $targetCenterIdRaw > 0)
            ? (int) $targetCenterIdRaw
            : null;

        $reason = trim((string) $request->input('reason', '')) ?: null;

        $dto = new DecommissionServiceCenterDto(
            serviceCenterId: $centerId,
            reason:          $reason,
            targetCenterId:  $targetCenterId,
        );

        try {
            $center = $this->serviceCenterService->decommissionCenter(
                dto:         $dto,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );

            Session::flash('success', Translator::trans('admin.service_centers.flash.decommissioned', ['name' => $center->name]));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin.service_centers.flash.decommission_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/service-centers');
    }

    /**
     * Wiederinbetriebnahme eines Service-Centers.
     */
    public function reactivate(Request $request, string|int $id): void
    {
        $centerId    = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);

        try {
            $center = $this->serviceCenterService->reactivateCenter(
                centerId:    $centerId,
                actorUserId: $actorUserId,
                ipAddress:   $request->ip(),
                userAgent:   $request->userAgent(),
            );

            Session::flash('success', Translator::trans('admin.service_centers.flash.reactivated', ['name' => $center->name]));
        } catch (ValidationException $e) {
            Session::flash('error', $e->getMessage());
        } catch (Throwable $e) {
            Session::flash('error', Translator::trans('admin.service_centers.flash.reactivate_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/service-centers');
    }

    /**
     * Benutzerdefinierte Gruppe erstellen.
     */
    public function storeGroup(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        $memberIdsRaw = (array) $request->input('member_user_ids', []);
        $memberUserIds = array_map('intval', array_filter($memberIdsRaw, fn($v) => is_numeric($v) && (int) $v > 0));

        $dto = new SaveCustomGroupDto(
            id:            null,
            name:          trim((string) $request->input('name', '')),
            slug:          trim((string) $request->input('slug', '')),
            description:   trim((string) $request->input('description', '')) ?: null,
            isActive:      (bool) $request->input('is_active', true),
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

        Response::redirect('/admin/service-centers');
    }

    /**
     * Benutzerdefinierte Gruppe aktualisieren.
     */
    public function updateGroup(Request $request, string|int $id): void
    {
        $groupId     = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        $memberIdsRaw = (array) $request->input('member_user_ids', []);
        $memberUserIds = array_map('intval', array_filter($memberIdsRaw, fn($v) => is_numeric($v) && (int) $v > 0));

        $dto = new SaveCustomGroupDto(
            id:            $groupId,
            name:          trim((string) $request->input('name', '')),
            slug:          trim((string) $request->input('slug', '')),
            description:   trim((string) $request->input('description', '')) ?: null,
            isActive:      (bool) $request->input('is_active', true),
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

        Response::redirect('/admin/service-centers');
    }

    /**
     * Benutzerdefinierte Gruppe löschen.
     */
    public function deleteGroup(Request $request, string|int $id): void
    {
        $groupId     = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);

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

        Response::redirect('/admin/service-centers');
    }
}
