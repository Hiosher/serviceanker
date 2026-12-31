<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Translator;
use App\Core\View;
use App\DTOs\SaveLdapConfigDto;
use App\DTOs\SaveLdapGroupMappingDto;
use App\Enums\LdapEncryption;
use App\Enums\ServiceCenterMemberRole;
use App\Enums\UserRole;
use App\Exceptions\ValidationException;
use App\Repositories\LdapConfigRepository;
use App\Repositories\LdapGroupMappingRepository;
use App\Repositories\RoleRepository;
use App\Repositories\ServiceCenterRepository;
use App\Services\LdapSyncService;

final readonly class LdapController
{
    public function __construct(
        private LdapConfigRepository $configRepository,
        private LdapGroupMappingRepository $groupMappingRepository,
        private RoleRepository $roleRepository,
        private LdapSyncService $syncService,
        private ?ServiceCenterRepository $serviceCenterRepository = null,
    ) {}

    public function index(Request $request): void
    {
        $config = $this->configRepository->findConfig();
        $mappings = $config !== null ? $this->groupMappingRepository->findAllByConfigId($config->id) : [];
        $roles = $this->roleRepository->findAll();
        $allServiceCenters = $this->serviceCenterRepository !== null ? $this->serviceCenterRepository->findAllActive() : [];
        // SA-AUD-H03: Vertrauliche Service-Center dürfen nicht als Ziel für automatische LDAP-Mappings angeboten werden
        $serviceCenters = array_values(array_filter(
            $allServiceCenters,
            static fn($sc): bool => !$sc->isConfidential
        ));
        $canViewConfidentialNames = (string) Session::get('role_slug', 'requester') === 'admin'
            || Session::hasPermission('service_center.view_all');
        $serviceCenterNames = [];
        foreach ($allServiceCenters as $sc) {
            if (!$sc->isConfidential || $canViewConfidentialNames) {
                $serviceCenterNames[$sc->id] = $sc->name;
            }
        }

        View::render('admin/ldap', [
            'pageTitle'          => Translator::trans('admin_settings.ldap.page_title'),
            'config'             => $config,
            'mappings'           => $mappings,
            'roles'              => $roles,
            'serviceCenters'     => $serviceCenters,
            'serviceCenterNames' => $serviceCenterNames,
            'memberRoles'        => ServiceCenterMemberRole::cases(),
            'encryptions'        => LdapEncryption::cases(),
        ]);
    }

    public function save(Request $request): void
    {
        $host = trim((string) $request->input('host', ''));
        $baseDn = trim((string) $request->input('base_dn', ''));
        $defaultRoleId = (int) $request->input('default_role_id', 0);

        $errors = [];
        if ($host === '') {
            $errors['host'] = Translator::trans('admin_settings.ldap.flash.host_required');
        }
        if ($baseDn === '') {
            $errors['base_dn'] = Translator::trans('admin_settings.ldap.flash.base_dn_required');
        }
        if ($defaultRoleId <= 0) {
            $errors['default_role_id'] = Translator::trans('admin_settings.ldap.flash.default_role_required');
        }

        if (!empty($errors)) {
            Session::flash('error', implode(' ', $errors));
            Response::redirect('/admin/ldap');
            return;
        }

        if ($this->isPrivilegedLdapTargetRole($defaultRoleId)) {
            Session::flash('error', Translator::trans('admin_settings.ldap.flash.privileged_default_role'));
            Response::redirect('/admin/ldap');
            return;
        }

        $encryption = LdapEncryption::tryFrom((string) $request->input('encryption', 'ldaps')) ?? LdapEncryption::LDAPS;
        $port = (int) $request->input('port', $encryption->defaultPort());
        if ($port <= 0 || $port > 65535) {
            $port = $encryption->defaultPort();
        }

        $attributeMapping = [
            'username'   => trim((string) $request->input('attr_username', 'sAMAccountName')),
            'email'      => trim((string) $request->input('attr_email', 'mail')),
            'first_name' => trim((string) $request->input('attr_first_name', 'givenName')),
            'last_name'  => trim((string) $request->input('attr_last_name', 'sn')),
            'department' => trim((string) $request->input('attr_department', 'department')),
            'phone'      => trim((string) $request->input('attr_phone', 'telephoneNumber')),
            'guid'       => trim((string) $request->input('attr_guid', 'objectGUID')),
        ];

        $bindPassword = $request->input('bind_password');
        $bindPasswordStr = is_string($bindPassword) && $bindPassword !== '' ? $bindPassword : null;

        $existing = $this->configRepository->findConfig();

        $dto = new SaveLdapConfigDto(
            isEnabled:              filter_var($request->input('is_enabled', false), FILTER_VALIDATE_BOOL),
            serverName:             trim((string) $request->input('server_name', 'Primary Domain Controller')),
            host:                   $host,
            port:                   $port,
            encryption:             $encryption,
            verifyCert:             filter_var($request->input('verify_cert', false), FILTER_VALIDATE_BOOL),
            caCertPath:             trim((string) $request->input('ca_cert_path')) ?: null,
            bindDn:                 trim((string) $request->input('bind_dn')) ?: null,
            bindPassword:           $bindPasswordStr,
            baseDn:                 $baseDn,
            userSearchFilter:       trim((string) $request->input('user_search_filter', '(&(objectClass=user)(sAMAccountName={username}))')),
            userSyncFilter:         trim((string) $request->input('user_sync_filter', '(&(objectClass=user)(objectCategory=person)(!(userAccountControl:1.2.840.113556.1.4.803:=2)))')),
            groupBaseDn:            trim((string) $request->input('group_base_dn')) ?: null,
            groupSearchFilter:      trim((string) $request->input('group_search_filter', '(&(objectClass=group)(cn=*))')),
            groupMemberAttribute:   trim((string) $request->input('group_member_attribute', 'member')),
            attributeMapping:       $attributeMapping,
            defaultRoleId:          $defaultRoleId,
            jitProvisioning:        filter_var($request->input('jit_provisioning', false), FILTER_VALIDATE_BOOL),
            syncOnLogin:            filter_var($request->input('sync_on_login', false), FILTER_VALIDATE_BOOL),
            deactivateMissingUsers: filter_var($request->input('deactivate_missing_users', false), FILTER_VALIDATE_BOOL),
        );

        $actorUserId = Session::userId();

        try {
            $this->syncService->saveConfig($dto, $existing?->id, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('admin_settings.ldap.flash.config_saved'));
        } catch (\Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.ldap.flash.save_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/ldap');
    }

    public function saveMapping(Request $request): void
    {
        $groupDn = trim((string) $request->input('group_dn', ''));
        $groupName = trim((string) $request->input('group_name', ''));
        $targetRoleId = (int) $request->input('target_role_id', 0);
        $priority = (int) $request->input('priority', 10);
        $mappingIdRaw = $request->input('mapping_id');
        $mappingId = !empty($mappingIdRaw) ? (int) $mappingIdRaw : null;

        $config = $this->configRepository->findConfig();
        if ($config === null) {
            Session::flash('error', Translator::trans('admin_settings.ldap.flash.save_base_first'));
            Response::redirect('/admin/ldap');
            return;
        }

        if ($groupDn === '' || $groupName === '' || $targetRoleId <= 0) {
            Session::flash('error', Translator::trans('admin_settings.ldap.flash.mapping_fields_required'));
            Response::redirect('/admin/ldap#tab-mappings');
            return;
        }

        if ($this->isPrivilegedLdapTargetRole($targetRoleId)) {
            Session::flash('error', Translator::trans('admin_settings.ldap.flash.privileged_mapping_role'));
            Response::redirect('/admin/ldap#tab-mappings');
            return;
        }

        $targetScRaw = $request->input('target_service_center_id');
        $targetServiceCenterId = ($targetScRaw !== null && is_numeric($targetScRaw) && (int) $targetScRaw > 0)
            ? (int) $targetScRaw
            : null;
        if ($targetServiceCenterId !== null && $this->serviceCenterRepository !== null) {
            $targetSc = $this->serviceCenterRepository->findById($targetServiceCenterId);
            if ($targetSc !== null && $targetSc->isConfidential) {
                Session::flash('error', Translator::trans('admin_settings.ldap.flash.confidential_mapping_sc'));
                Response::redirect('/admin/ldap#tab-mappings');
                return;
            }
        }
        $targetMemberRoleRaw = trim((string) $request->input('target_member_role', 'agent'));
        $targetMemberRole = $targetServiceCenterId !== null
            ? (ServiceCenterMemberRole::tryFrom($targetMemberRoleRaw) ?? ServiceCenterMemberRole::AGENT)
            : ServiceCenterMemberRole::AGENT;

        $dto = new SaveLdapGroupMappingDto(
            ldapConfigId:          $config->id,
            groupDn:               $groupDn,
            groupName:             $groupName,
            targetRoleId:          $targetRoleId,
            targetServiceCenterId: $targetServiceCenterId,
            priority:              $priority,
            targetMemberRole:      $targetMemberRole,
        );

        $actorUserId = Session::userId();

        try {
            $this->syncService->saveMapping($dto, $mappingId, $actorUserId, $request->ip(), $request->userAgent());
            Session::flash('success', Translator::trans('admin_settings.ldap.flash.mapping_saved'));
        } catch (\Throwable $e) {
            Session::flash('error', Translator::trans('admin_settings.ldap.flash.mapping_save_error', ['message' => $e->getMessage()]));
        }

        Response::redirect('/admin/ldap#tab-mappings');
    }

    public function deleteMapping(Request $request, string $id = ''): void
    {
        $id = (int) ($id !== '' ? $id : ($request->param('id') ?? $request->input('id')));
        $actorUserId = Session::userId() ?? 0;

        if ($id > 0) {
            try {
                $this->syncService->deleteMapping($id, $actorUserId, $request->ip(), $request->userAgent());
                Session::flash('success', Translator::trans('admin_settings.ldap.flash.mapping_deleted'));
            } catch (\Throwable $e) {
                Session::flash('error', Translator::trans('admin_settings.ldap.flash.delete_error', ['message' => $e->getMessage()]));
            }
        }

        Response::redirect('/admin/ldap#tab-mappings');
    }

    private function isPrivilegedLdapTargetRole(int $roleId): bool
    {
        $role = $this->roleRepository->findById($roleId);
        if ($role === null) {
            return false;
        }
        if ($role->baseRole === UserRole::ADMIN || $role->baseRole === UserRole::REVISOR || in_array($role->slug, ['admin', 'revisor'], true)) {
            return true;
        }
        $dualControlSlugs = \App\Services\RoleService::DUAL_CONTROL_PERMISSIONS;
        try {
            $dbSlugs = (new \App\Repositories\PermissionRepository(\App\Core\Database::getConnection()))->findDualControlSlugs();
            if ($dbSlugs !== []) {
                $dualControlSlugs = array_values(array_unique(array_merge($dualControlSlugs, $dbSlugs)));
            }
        } catch (\Throwable) {
            // Fallback auf Konstantenliste bei fehlender DB-Verbindung in isolierten Tests
        }
        $perms = $this->roleRepository->findPermissionSlugsByRoleId($role->id);
        return array_intersect($perms, $dualControlSlugs) !== [];
    }
}
