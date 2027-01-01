<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\AccessGovernance\AccessGovernanceContextDto;
use App\DTOs\DecommissionServiceCenterDto;
use App\DTOs\SaveCustomGroupDto;
use App\DTOs\SaveServiceCenterDto;
use App\DTOs\SyncServiceCenterHandlersDto;
use App\Enums\AccessGovernanceEntityType;
use App\Enums\ServiceCenterSupportLevel;
use App\Enums\SystemModule;
use App\Exceptions\ValidationException;
use App\Models\MailCenterProfile;
use App\Repositories\CsatRepository;
use App\Repositories\LdapGroupMappingRepository;
use App\Repositories\MailCenterProfileRepository;
use App\Repositories\UserRepository;
use App\Services\AccessGovernanceService;
use App\Services\CustomGroupService;
use App\Services\ModuleManagementService;
use App\Services\ServiceCenterScopeService;
use App\Services\ServiceCenterService;
use Throwable;

/**
 * Web-Controller zur Verwaltung von Service-Centern, Außerbetriebnahme und Agent-/Gruppen-Zuweisungen im ESM (F-002 / F-080).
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
        private ?MailCenterProfileRepository $mailCenterProfileRepository = null,
        private ?AccessGovernanceService $governanceService = null,
        private ?ModuleManagementService $moduleService = null,
    ) {}

    public function index(Request $request): void
    {
        $requestedTab = strtolower(trim((string) $request->input('tab', 'centers')));
        // F-132: Benutzerdefinierte Gruppen wurden eigenständig unter „Benutzer & Zugriff“ (/admin/groups) verankert
        if ($requestedTab === 'groups') {
            Response::redirect('/admin/groups');
        }
        $activeTab = 'centers';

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

        // Mail-Center-Profile für Übersichtsspalte laden (/admin/mail?tab=center-profiles, F-080)
        /** @var array<int, MailCenterProfile> $mailProfilesByCenterId */
        $mailProfilesByCenterId = [];
        if ($this->mailCenterProfileRepository !== null) {
            try {
                foreach ($this->mailCenterProfileRepository->findAll() as $profile) {
                    $mailProfilesByCenterId[$profile->serviceCenterId] = $profile;
                }
            } catch (Throwable) {
                // Unkritisch falls Tabelle in isolierter Umgebung nicht existiert
            }
        }

        // Strikte Trennung zwischen direkten Teamleads, direkten Bearbeitern und effektiven Bearbeitern (F-080 / F-095)
        $directAssignedMap = [];
        $directLeadMap = [];
        $directAgentOnlyMap = [];
        $effectiveAssignedMap = [];
        $effectiveLeadMap = [];
        $assignedGroupsMap = [];
        $assignedCustomGroupMap = [];
        $leadCustomGroupMap = [];
        $assignedLdapGroupMap = [];
        $leadLdapGroupMap = [];
        /** @var array<int, list<string>> $customGroupUsageMap */
        $customGroupUsageMap = [];

        foreach ($centers as $center) {
            $directAssignedMap[$center->id] = $this->serviceCenterService->getDirectAssignedUserIds($center->id);
            $directLeadMap[$center->id] = $this->serviceCenterService->getDirectLeadUserIds($center->id);
            $directAgentOnlyMap[$center->id] = $this->serviceCenterService->getDirectAgentOnlyUserIds($center->id);
            $effectiveAssignedMap[$center->id] = $this->serviceCenterService->getAssignedUserIds($center->id);
            $effectiveLeadMap[$center->id] = $this->serviceCenterService->getEffectiveLeadUserIds($center->id);
            $groups = $this->serviceCenterService->getAssignedGroups($center->id);
            $assignedGroupsMap[$center->id] = $groups;

            $customIds = [];
            $leadCustomIds = [];
            $ldapNames = [];
            $leadLdapNames = [];
            foreach ($groups as $g) {
                if ($g->groupType === 'custom' && $g->customGroupId !== null) {
                    $customIds[] = $g->customGroupId;
                    if ($g->memberRole->isLead()) {
                        $leadCustomIds[] = $g->customGroupId;
                    }
                    $customGroupUsageMap[$g->customGroupId][] = $center->name;
                } elseif ($g->groupType === 'ldap' && $g->ldapGroupName !== null) {
                    $ldapNames[] = $g->ldapGroupName;
                    if ($g->memberRole->isLead()) {
                        $leadLdapNames[] = $g->ldapGroupName;
                    }
                    $knownLdapGroups[$g->ldapGroupName] = $g->ldapGroupName;
                }
            }
            $assignedCustomGroupMap[$center->id] = $customIds;
            $leadCustomGroupMap[$center->id] = $leadCustomIds;
            $assignedLdapGroupMap[$center->id] = $ldapNames;
            $leadLdapGroupMap[$center->id] = $leadLdapNames;
        }

        ksort($knownLdapGroups, SORT_NATURAL | SORT_FLAG_CASE);

        $isGlobalCsatEnabled = $this->csatRepository->getCsatSettings()->enabled;
        $isRevisor = Session::isReadOnlyRevisor();
        $canManageMail = Session::hasPermission('mail.manage') && !$isRevisor;

        // Berechtigungs-Cache je role_id für Warn-Indikator „Rolle ohne Leitungsrechte“ (F-095)
        /** @var array<int, bool> $roleHasLeadPermsCache */
        $roleHasLeadPermsCache = [];
        $staffById = [];
        $staffPayload = [];
        foreach ($staffUsers as $staff) {
            $staffById[$staff->id] = $staff;
            if (!array_key_exists($staff->roleId, $roleHasLeadPermsCache)) {
                if ($staff->isSystemAdmin()) {
                    $roleHasLeadPermsCache[$staff->roleId] = true;
                } else {
                    try {
                        $rolePerms = $this->userRepository->findPermissionSlugsByRoleId($staff->roleId);
                        $roleHasLeadPermsCache[$staff->roleId] = array_intersect($rolePerms, ServiceCenterScopeService::LEAD_SCOPED_PERMISSIONS) !== [];
                    } catch (Throwable) {
                        $roleHasLeadPermsCache[$staff->roleId] = false;
                    }
                }
            }
            $staffPayload[] = [
                'id'                 => $staff->id,
                'name'               => $staff->fullName(),
                'email'              => $staff->email,
                'role'               => $staff->role->label(),
                'roleKey'            => $staff->role->value,
                'hasLeadPermissions' => $roleHasLeadPermsCache[$staff->roleId],
            ];
        }

        $groupsPayload = [];
        foreach ($customGroups as $cg) {
            $groupsPayload[] = [
                'id'            => $cg->id,
                'name'          => $cg->name,
                'slug'          => $cg->slug,
                'description'   => $cg->description ?? '',
                'memberCount'   => $cg->memberCount,
                'memberUserIds' => $cg->memberUserIds,
            ];
        }

        $centersPayload = [];
        foreach ($centers as $center) {
            $centersPayload[(string) $center->id] = [
                'id'                 => $center->id,
                'name'               => $center->name,
                'slug'               => $center->slug,
                'codePrefix'         => $center->codePrefix,
                'description'        => $center->description ?? '',
                'isConfidential'             => $center->isConfidential,
                'allowRequesterCoRequesters' => $center->allowRequesterCoRequesters,
                'supportLevel'               => $center->supportLevel->value,
                'isActive'                   => $center->isActive,
                'isCsatEnabled'      => $center->isCsatEnabled,
                'aiEnabled'          => $center->aiEnabled,
                'openTicketCount'    => $center->openTicketCount,
                'directUserIds'      => $directAssignedMap[$center->id] ?? [],
                'directLeadUserIds'  => $directLeadMap[$center->id] ?? [],
                'directAgentUserIds' => $directAgentOnlyMap[$center->id] ?? [],
                'effectiveLeadIds'   => $effectiveLeadMap[$center->id] ?? [],
                'customGroupIds'     => $assignedCustomGroupMap[$center->id] ?? [],
                'leadCustomGroupIds' => $leadCustomGroupMap[$center->id] ?? [],
                'ldapGroups'         => $assignedLdapGroupMap[$center->id] ?? [],
                'leadLdapGroups'     => $leadLdapGroupMap[$center->id] ?? [],
                'mailProfileUrl'     => '/admin/mail/center-profiles/' . $center->id . '/edit',
            ];
        }

        $activeCentersPayload = [];
        foreach ($activeCenters as $ac) {
            $activeCentersPayload[] = [
                'id'         => $ac->id,
                'name'       => $ac->name,
                'codePrefix' => $ac->codePrefix,
            ];
        }

        $frontendState = [
            'canManageMail'  => $canManageMail,
            'staffUsers'     => $staffPayload,
            'customGroups'   => $groupsPayload,
            'knownLdapGroups'=> array_values($knownLdapGroups),
            'centers'        => $centersPayload,
            'activeCenters'  => $activeCentersPayload,
        ];

        $inlineImpactMap = [];
        if ($this->governanceService !== null) {
            try {
                $actorUid = (int) Session::get('user_id', 0);
                $rawPerms = Session::get('permissions', []);
                $perms = is_array($rawPerms) ? array_values(array_map('strval', $rawPerms)) : [];
                $govCtx = new AccessGovernanceContextDto(
                    actorUserId:              $actorUid,
                    actorRoleSlug:            (string) Session::get('role_slug', 'requester'),
                    actorPermissions:         $perms,
                    actorIsRevisor:           $isRevisor,
                    irmModuleEnabled:         $this->moduleService?->isEnabled(SystemModule::IRM) ?? true,
                    procurementModuleEnabled: $this->moduleService?->isEnabled(SystemModule::APP_PROCUREMENT) ?? true,
                    changeModuleEnabled:      $this->moduleService?->isEnabled(SystemModule::CHANGE_MANAGEMENT) ?? true,
                    cmdbModuleEnabled:        $this->moduleService?->isEnabled(SystemModule::CMDB) ?? true,
                    ticketingModuleEnabled:   $this->moduleService?->isEnabled(SystemModule::TICKETING) ?? true,
                    scimModuleEnabled:        $this->moduleService?->isEnabled(SystemModule::SCIM) ?? false,
                );
                $inlineImpactMap = $this->governanceService->getInlineImpactMap($govCtx, AccessGovernanceEntityType::SERVICE_CENTER);
            } catch (Throwable) {
                $inlineImpactMap = [];
            }
        }

        View::render('admin/service_centers/index', [
            'pageTitle'              => Translator::trans('admin.service_centers.page_title'),
            'activeTab'              => $activeTab,
            'centers'                => $centers,
            'activeCenters'          => $activeCenters,
            'staffUsers'             => $staffUsers,
            'staffById'              => $staffById,
            'customGroups'           => $customGroups,
            'knownLdapGroups'        => array_values($knownLdapGroups),
            'assignedMap'            => $effectiveAssignedMap,
            'directAssignedMap'      => $directAssignedMap,
            'directLeadMap'          => $directLeadMap,
            'effectiveLeadMap'       => $effectiveLeadMap,
            'assignedGroupsMap'      => $assignedGroupsMap,
            'assignedCustomGroupMap' => $assignedCustomGroupMap,
            'leadCustomGroupMap'     => $leadCustomGroupMap,
            'assignedLdapGroupMap'   => $assignedLdapGroupMap,
            'leadLdapGroupMap'       => $leadLdapGroupMap,
            'customGroupUsageMap'    => $customGroupUsageMap,
            'mailProfilesByCenterId' => $mailProfilesByCenterId,
            'canManageMail'          => $canManageMail,
            'isGlobalCsatEnabled'    => $isGlobalCsatEnabled,
            'inlineImpactMap'        => $inlineImpactMap,
            'frontendState'          => $frontendState,
        ]);
    }

    public function store(Request $request): void
    {
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
        }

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

        $isConfidential = (bool) $request->input('is_confidential', false);
        $allowRequesterCoRequesters = $request->input('allow_requester_co_requesters_present') !== null
            ? (bool) $request->input('allow_requester_co_requesters', false)
            : ($request->input('allow_requester_co_requesters') !== null
                ? (bool) $request->input('allow_requester_co_requesters')
                : !$isConfidential);

        $supportLevel = ServiceCenterSupportLevel::tryFrom(trim((string) $request->input('support_level', '')))
            ?? ServiceCenterSupportLevel::FIRST_LEVEL;

        $dto = new SaveServiceCenterDto(
            id:                         null,
            slug:                       trim((string) $request->input('slug', '')),
            codePrefix:                 trim((string) $request->input('code_prefix', 'IT')),
            name:                       trim((string) $request->input('name', '')),
            description:                trim((string) $request->input('description', '')) ?: null,
            contactEmail:               trim((string) $request->input('contact_email', '')) ?: null,
            defaultSlaProfileId:        null,
            isConfidential:             $isConfidential,
            isActive:                   (bool) $request->input('is_active', false),
            isCsatEnabled:              (bool) $request->input('is_csat_enabled', false),
            aiEnabled:                  (bool) $request->input('ai_enabled', false),
            agentUserIds:               $agentUserIds,
            primaryUserId:              $primaryUserId,
            customGroupIds:             $customGroupIds,
            ldapGroupNames:             $ldapGroupNames,
            allowRequesterCoRequesters: $allowRequesterCoRequesters,
            supportLevel:               $supportLevel,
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
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
        }

        try {
            // Bestehenden Aktiv-Status, SLA-Default & Legacy-contactEmail bewahren (F-080)
            $existing = $this->serviceCenterService->getCenterById($centerId);
            $contactEmailInput = $request->input('contact_email');
            $resolvedContactEmail = $contactEmailInput !== null
                ? (trim((string) $contactEmailInput) ?: null)
                : $existing->contactEmail;

            $isConfidentialUpdate = (bool) $request->input('is_confidential', false);
            $allowCoReqUpdate = $request->input('allow_requester_co_requesters_present') !== null
                ? (bool) $request->input('allow_requester_co_requesters', false)
                : ($request->input('allow_requester_co_requesters') !== null
                    ? (bool) $request->input('allow_requester_co_requesters')
                    : $existing->allowRequesterCoRequesters);

            $supportLevelUpdate = ServiceCenterSupportLevel::tryFrom(trim((string) $request->input('support_level', '')))
                ?? $existing->supportLevel;

            $dto = new SaveServiceCenterDto(
                id:                         $centerId,
                slug:                       trim((string) $request->input('slug', '')),
                codePrefix:                 trim((string) $request->input('code_prefix', 'IT')),
                name:                       trim((string) $request->input('name', '')),
                description:                trim((string) $request->input('description', '')) ?: null,
                contactEmail:               $resolvedContactEmail,
                defaultSlaProfileId:        $existing->defaultSlaProfileId,
                isConfidential:             $isConfidentialUpdate,
                isActive:                   $existing->isActive,
                isCsatEnabled:              (bool) $request->input('is_csat_enabled', false),
                aiEnabled:                  (bool) $request->input('ai_enabled', false),
                allowRequesterCoRequesters: $allowCoReqUpdate,
                supportLevel:               $supportLevelUpdate,
            );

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
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
        }

        $leadIdsRaw   = (array) $request->input('lead_user_ids', []);
        $leadUserIds  = array_values(array_unique(array_map('intval', array_filter($leadIdsRaw, fn($v) => is_numeric($v) && (int) $v > 0))));

        $agentIdsRaw  = (array) $request->input('agent_user_ids', []);
        $agentUserIds = array_values(array_unique(array_map('intval', array_filter($agentIdsRaw, fn($v) => is_numeric($v) && (int) $v > 0))));

        $customGroupIdsRaw = (array) $request->input('custom_group_ids', []);
        $customGroupIds = array_values(array_unique(array_map('intval', array_filter($customGroupIdsRaw, fn($v) => is_numeric($v) && (int) $v > 0))));

        $leadCustomGroupIdsRaw = (array) $request->input('lead_custom_group_ids', []);
        $leadCustomGroupIds = array_values(array_unique(array_map('intval', array_filter($leadCustomGroupIdsRaw, fn($v) => is_numeric($v) && (int) $v > 0))));

        $ldapGroupsRaw = (array) $request->input('ldap_groups', []);
        $ldapGroupNames = array_values(array_unique(array_filter(array_map('trim', $ldapGroupsRaw))));

        $leadLdapGroupsRaw = (array) $request->input('lead_ldap_groups', []);
        $leadLdapGroupNames = array_values(array_unique(array_filter(array_map('trim', $leadLdapGroupsRaw))));

        $newCustomLdap = trim((string) $request->input('new_ldap_group', ''));
        if ($newCustomLdap !== '') {
            $ldapGroupNames[] = $newCustomLdap;
            $ldapGroupNames = array_values(array_unique($ldapGroupNames));
        }

        $primaryUserId = $request->input('primary_user_id') !== null && is_numeric($request->input('primary_user_id'))
            ? (int) $request->input('primary_user_id')
            : null;

        try {
            $this->serviceCenterService->syncHandlersByDto(new SyncServiceCenterHandlersDto(
                centerId:           $centerId,
                leadUserIds:        $leadUserIds,
                agentUserIds:       $agentUserIds,
                customGroupIds:     $customGroupIds,
                ldapGroupNames:     $ldapGroupNames,
                actorUserId:        $actorUserId,
                leadCustomGroupIds: $leadCustomGroupIds,
                leadLdapGroupNames: $leadLdapGroupNames,
                primaryUserId:      $primaryUserId,
                ipAddress:          $request->ip(),
                userAgent:          $request->userAgent(),
            ));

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
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
        }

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
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
        }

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
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
        }

        $memberIdsRaw = (array) $request->input('member_user_ids', []);
        $memberUserIds = array_values(array_unique(array_map('intval', array_filter($memberIdsRaw, fn($v) => is_numeric($v) && (int) $v > 0))));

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

        Response::redirect('/admin/service-centers?tab=groups');
    }

    /**
     * Benutzerdefinierte Gruppe aktualisieren.
     */
    public function updateGroup(Request $request, string|int $id): void
    {
        $groupId     = (int) $id;
        $actorUserId = (int) Session::get('user_id', 0);
        if ($actorUserId <= 0) {
            Response::abort($request, 403, Translator::trans('errors.http.403_message'));
        }

        $memberIdsRaw = (array) $request->input('member_user_ids', []);
        $memberUserIds = array_values(array_unique(array_map('intval', array_filter($memberIdsRaw, fn($v) => is_numeric($v) && (int) $v > 0))));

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

        Response::redirect('/admin/service-centers?tab=groups');
    }

    /**
     * Benutzerdefinierte Gruppe löschen.
     */
    public function deleteGroup(Request $request, string|int $id): void
    {
        $groupId     = (int) $id;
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

        Response::redirect('/admin/service-centers?tab=groups');
    }
}
