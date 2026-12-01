<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\DTOs\SaveLdapConfigDto;
use App\DTOs\SaveLdapGroupMappingDto;
use App\Enums\LdapEncryption;
use App\Enums\UserRole;
use App\Exceptions\ValidationException;
use App\Repositories\LdapConfigRepository;
use App\Repositories\LdapGroupMappingRepository;
use App\Repositories\RoleRepository;
use App\Services\LdapSyncService;

final readonly class LdapController
{
    public function __construct(
        private LdapConfigRepository $configRepository,
        private LdapGroupMappingRepository $groupMappingRepository,
        private RoleRepository $roleRepository,
        private LdapSyncService $syncService,
    ) {}

    public function index(Request $request): void
    {
        $config = $this->configRepository->findConfig();
        $mappings = $config !== null ? $this->groupMappingRepository->findAllByConfigId($config->id) : [];
        $roles = $this->roleRepository->findAll();

        View::render('admin/ldap', [
            'pageTitle' => 'LDAP / Active Directory Integration – ServiceAnker',
            'config'    => $config,
            'mappings'  => $mappings,
            'roles'     => $roles,
            'encryptions' => LdapEncryption::cases(),
        ]);
    }

    public function save(Request $request): void
    {
        $host = trim((string) $request->input('host', ''));
        $baseDn = trim((string) $request->input('base_dn', ''));
        $defaultRoleId = (int) $request->input('default_role_id', 0);

        $errors = [];
        if ($host === '') {
            $errors['host'] = 'Server Hostname oder IP ist erforderlich.';
        }
        if ($baseDn === '') {
            $errors['base_dn'] = 'Benutzer Basis-DN ist erforderlich.';
        }
        if ($defaultRoleId <= 0) {
            $errors['default_role_id'] = 'Bitte eine gültige Standardrolle wählen.';
        }

        if (!empty($errors)) {
            Session::flash('error', implode(' ', $errors));
            Response::redirect('/admin/ldap');
            return;
        }

        if ($this->isPrivilegedLdapTargetRole($defaultRoleId)) {
            Session::flash('error', 'Privilegierte Rollen (Admin, Revisor oder Rollen mit 4AP-Rechten) dürfen nicht als LDAP-Standardrolle konfiguriert werden.');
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
            $this->syncService->saveConfig($dto, $existing?->id, $actorUserId);
            Session::flash('success', 'LDAP-Konfiguration wurde erfolgreich gespeichert.');
        } catch (\Throwable $e) {
            Session::flash('error', 'Fehler beim Speichern: ' . $e->getMessage());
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
            Session::flash('error', 'Bitte zuerst die Server-Basiskonfiguration speichern.');
            Response::redirect('/admin/ldap');
            return;
        }

        if ($groupDn === '' || $groupName === '' || $targetRoleId <= 0) {
            Session::flash('error', 'Bitte Gruppen-DN, Gruppen-Name und Zielrolle vollständig ausfüllen.');
            Response::redirect('/admin/ldap#tab-mappings');
            return;
        }

        if ($this->isPrivilegedLdapTargetRole($targetRoleId)) {
            Session::flash('error', 'Privilegierte Rollen (Admin, Revisor oder Rollen mit 4AP-Rechten) dürfen nicht über LDAP-Gruppen-Mappings vergeben werden.');
            Response::redirect('/admin/ldap#tab-mappings');
            return;
        }

        $dto = new SaveLdapGroupMappingDto(
            ldapConfigId:          $config->id,
            groupDn:               $groupDn,
            groupName:             $groupName,
            targetRoleId:          $targetRoleId,
            targetServiceCenterId: null,
            priority:              $priority,
        );

        $actorUserId = Session::userId();

        try {
            $this->syncService->saveMapping($dto, $mappingId, $actorUserId);
            Session::flash('success', 'Gruppen-Mapping erfolgreich gespeichert.');
        } catch (\Throwable $e) {
            Session::flash('error', 'Fehler beim Speichern des Mappings: ' . $e->getMessage());
        }

        Response::redirect('/admin/ldap#tab-mappings');
    }

    public function deleteMapping(Request $request, string $id = ''): void
    {
        $id = (int) ($id !== '' ? $id : ($request->param('id') ?? $request->input('id')));
        $actorUserId = Session::userId() ?? 0;

        if ($id > 0) {
            try {
                $this->syncService->deleteMapping($id, $actorUserId);
                Session::flash('success', 'Gruppen-Mapping wurde gelöscht.');
            } catch (\Throwable $e) {
                Session::flash('error', 'Fehler beim Löschen: ' . $e->getMessage());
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
        $perms = $this->roleRepository->findPermissionSlugsByRoleId($role->id);
        return array_intersect($perms, \App\Services\RoleService::DUAL_CONTROL_PERMISSIONS) !== [];
    }
}
