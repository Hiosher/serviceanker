<?php
declare(strict_types=1);

/**
 * @var \App\Models\LdapConfig|null $config
 * @var list<\App\Models\LdapGroupMapping> $mappings
 * @var list<\App\Models\Role> $roles
 * @var list<\App\Enums\LdapEncryption> $encryptions
 */

$canManageLdap = \App\Core\Session::hasPermission('ldap.manage')
    && !is_revisor();
$canSyncLdap = \App\Core\Session::hasPermission('ldap.sync')
    && !is_revisor();
$canViewUsersRoles = \App\Core\Session::hasPermission('user.view');

$activeEncryption = $config?->encryption ?? \App\Enums\LdapEncryption::LDAPS;
?>

<?php if ($canViewUsersRoles): ?>
<div class="page-toolbar flex-end">
    <div class="action-group">
        <a href="/admin/users" class="btn btn-sm btn-outline"><?= svg_icon('users') ?> <?= _e('admin_settings.ldap.toolbar_users') ?></a>
        <a href="/admin/roles" class="btn btn-sm btn-outline"><?= svg_icon('shield') ?> <?= _e('admin_settings.ldap.toolbar_roles') ?></a>
    </div>
</div>
<?php endif; ?>

<!-- Status-Übersicht -->
<div class="card adm-ldap-status-card">
    <div class="adm-ldap-status-bar">
        <div class="adm-ldap-status-group">
            <strong><?= _e('admin_settings.common.status_colon') ?></strong>
            <?php if ($config && $config->isEnabled): ?>
                <span class="badge badge-success"><?= _e('admin_settings.common.enabled') ?></span>
            <?php else: ?>
                <span class="badge badge-neutral"><?= _e('admin_settings.common.inactive') ?></span>
            <?php endif; ?>
            <span class="adm-ldap-divider">|</span>
            <strong><?= _e('admin_settings.ldap.server_label') ?></strong>
            <span><?= $config ? e((string) $config->serverName) . ' (' . e((string) $config->host) . ':' . (int) $config->port . ')' : _e('admin_settings.ldap.server_not_configured') ?></span>
        </div>
        <div class="adm-ldap-status-group">
            <strong><?= _e('admin_settings.ldap.last_sync_label') ?></strong>
            <span id="sync-last-time" class="text-mono"><?= $config?->lastSyncAt ? e(format_datetime($config->lastSyncAt, true)) : _e('admin_settings.common.never') ?></span>
            <?php if ($config?->lastSyncStatus): ?>
                <span id="sync-status-badge" class="badge <?= e((string) $config->lastSyncStatus->badgeClass()) ?>">
                    <?= e((string) $config->lastSyncStatus->label()) ?>
                </span>
            <?php else: ?>
                <span id="sync-status-badge" class="badge badge-neutral is-hidden"></span>
            <?php endif; ?>
            <?php if ($canSyncLdap): ?>
                <button type="button" id="btn-sync-now" class="btn btn-sm btn-secondary">
                    <?= svg_icon('refresh') ?> <span data-btn-label><?= _e('admin_settings.ldap.sync_now_btn') ?></span>
                </button>
            <?php endif; ?>
        </div>
    </div>
    <div id="sync-now-result" class="is-hidden"></div>
    <?php if ($config?->lastSyncMessage): ?>
        <div class="adm-ldap-sync-msg">
            <?= svg_icon('info') ?> <span><?= e((string) $config->lastSyncMessage) ?></span>
        </div>
    <?php endif; ?>
</div>

<!-- Navigations-Tabs -->
<div class="adm-ldap-tabs" role="tablist">
    <button type="button" class="btn tab-btn adm-ldap-tab-btn active" data-tab="tab-connection"><?= _e('admin_settings.ldap.tab_connection') ?></button>
    <button type="button" class="btn tab-btn adm-ldap-tab-btn" data-tab="tab-service-account"><?= _e('admin_settings.ldap.tab_credentials') ?></button>
    <button type="button" class="btn tab-btn adm-ldap-tab-btn" data-tab="tab-filters"><?= _e('admin_settings.ldap.tab_filters') ?></button>
    <button type="button" class="btn tab-btn adm-ldap-tab-btn" data-tab="tab-mappings"><?= _e('admin_settings.ldap.tab_mappings', ['count' => count($mappings)]) ?></button>
    <button type="button" class="btn tab-btn adm-ldap-tab-btn" data-tab="tab-sync"><?= _e('admin_settings.ldap.tab_sync') ?></button>
</div>

<form id="ldap-config-form" method="POST" action="/admin/ldap">
    <input type="hidden" name="csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

    <!-- TAB 1: Verbindung & Sicherheit -->
    <div id="tab-connection" class="tab-content adm-ldap-tab-panel active">
        <div class="card">
            <div class="card-header">
                <h2><?= _e('admin_settings.ldap.conn_heading') ?></h2>
            </div>
            <div class="card-body form-stack">
                <div class="form-group">
                    <label for="ldap-server-name"><?= _e('admin_settings.ldap.server_name_label') ?></label>
                    <input type="text" id="ldap-server-name" name="server_name" class="form-control"
                           value="<?= e((string) ($config?->serverName ?? 'Primary Domain Controller')) ?>" required <?= $canManageLdap ? '' : 'disabled' ?>>
                </div>

                <div class="adm-ldap-conn-grid">
                    <div class="form-group">
                        <label for="ldap-host"><?= _e('admin_settings.ldap.host_label') ?></label>
                        <input type="text" id="ldap-host" name="host" class="form-control"
                               placeholder="dc01.corp.example.com"
                               value="<?= e((string) ($config?->host ?? '')) ?>" required <?= $canManageLdap ? '' : 'disabled' ?>>
                    </div>
                    <div class="form-group">
                        <label for="ldap-encryption"><?= _e('admin_settings.ldap.encryption_label') ?></label>
                        <select id="ldap-encryption" name="encryption" class="form-control" <?= $canManageLdap ? '' : 'disabled' ?>>
                            <?php foreach ($encryptions as $enc): ?>
                                <option value="<?= e((string) $enc->value) ?>" <?= $activeEncryption === $enc ? 'selected' : '' ?>>
                                    <?= e((string) $enc->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="ldap-port"><?= _e('admin_settings.ldap.port_label') ?></label>
                        <input type="number" id="ldap-port" name="port" class="form-control"
                               value="<?= e((string) ($config?->port ?? 636)) ?>" required <?= $canManageLdap ? '' : 'disabled' ?>>
                    </div>
                </div>

                <div class="form-group">
                    <label class="adm-ldap-check-label">
                        <input type="checkbox" id="ldap-verify-cert" name="verify_cert" value="1"
                               <?= ($config === null || $config->verifyCert) ? 'checked' : '' ?> <?= $canManageLdap ? '' : 'disabled' ?>>
                        <span><?= _e('admin_settings.ldap.verify_cert_label') ?></span>
                    </label>
                </div>

                <div class="form-group">
                    <label for="ldap-ca-cert"><?= _e('admin_settings.ldap.ca_cert_label') ?></label>
                    <input type="text" id="ldap-ca-cert" name="ca_cert_path" class="form-control"
                           placeholder="/etc/ssl/certs/corp-ca.pem"
                           value="<?= e((string) ($config?->caCertPath ?? '')) ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                </div>

                <?php if ($canManageLdap): ?>
                    <div>
                        <button type="button" id="btn-test-connection" class="btn btn-outline">
                            <?= svg_icon('plug') ?> <span data-btn-label><?= _e('admin_settings.ldap.test_conn_btn') ?></span>
                        </button>
                    </div>
                    <div id="test-connection-result" class="is-hidden"></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- TAB 2: Service-Account & Pfade -->
    <div id="tab-service-account" class="tab-content adm-ldap-tab-panel">
        <div class="card">
            <div class="card-header">
                <h2><?= _e('admin_settings.ldap.creds_heading') ?></h2>
            </div>
            <div class="card-body form-stack">
                <div class="form-group">
                    <label for="ldap-bind-dn"><?= _e('admin_settings.ldap.bind_dn_label') ?></label>
                    <input type="text" id="ldap-bind-dn" name="bind_dn" class="form-control"
                           placeholder="CN=svc_serviceanker,OU=ServiceAccounts,DC=corp,DC=lan"
                           value="<?= e((string) ($config?->bindDn ?? '')) ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                </div>

                <div class="form-group">
                    <label for="ldap-bind-password"><?= _e('admin_settings.ldap.bind_password_label') ?></label>
                    <input type="password" id="ldap-bind-password" name="bind_password" class="form-control"
                           autocomplete="new-password"
                           placeholder="<?= $config?->hasBindCredentials() ? _e('admin_settings.ldap.bind_password_unchanged') : _e('admin_settings.ldap.bind_password_placeholder') ?>"
                           <?= $canManageLdap ? '' : 'disabled' ?>>
                </div>

                <div class="form-group">
                    <label for="ldap-base-dn"><?= _e('admin_settings.ldap.base_dn_label') ?></label>
                    <input type="text" id="ldap-base-dn" name="base_dn" class="form-control"
                           placeholder="OU=Users,DC=corp,DC=lan"
                           value="<?= e((string) ($config?->baseDn ?? '')) ?>" required <?= $canManageLdap ? '' : 'disabled' ?>>
                </div>

                <div class="form-group">
                    <label for="ldap-group-base-dn"><?= _e('admin_settings.ldap.group_base_dn_label') ?></label>
                    <input type="text" id="ldap-group-base-dn" name="group_base_dn" class="form-control"
                           placeholder="OU=Groups,DC=corp,DC=lan"
                           value="<?= e((string) ($config?->groupBaseDn ?? '')) ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                </div>

                <?php if ($canManageLdap): ?>
                    <div>
                        <button type="button" id="btn-test-bind" class="btn btn-outline">
                            <?= svg_icon('lock') ?> <span data-btn-label><?= _e('admin_settings.ldap.test_bind_btn') ?></span>
                        </button>
                    </div>
                    <div id="test-bind-result" class="is-hidden"></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- TAB 3: Filter & Attribut-Mapping -->
    <div id="tab-filters" class="tab-content adm-ldap-tab-panel">
        <div class="card">
            <div class="card-header">
                <h2><?= _e('admin_settings.ldap.filters_heading') ?></h2>
            </div>
            <div class="card-body form-stack">
                <div class="form-group">
                    <label for="user-search-filter"><?= _e('admin_settings.ldap.user_search_filter_label') ?></label>
                    <input type="text" id="user-search-filter" name="user_search_filter" class="form-control text-mono"
                           value="<?= e((string) ($config?->userSearchFilter ?? '(&(objectClass=user)(sAMAccountName={username}))')) ?>"
                           required <?= $canManageLdap ? '' : 'disabled' ?>>
                    <small class="text-muted"><?= _e('admin_settings.ldap.placeholder_hint') ?> <code>{username}</code></small>
                </div>

                <div class="form-group">
                    <label for="user-sync-filter"><?= _e('admin_settings.ldap.user_sync_filter_label') ?></label>
                    <input type="text" id="user-sync-filter" name="user_sync_filter" class="form-control text-mono"
                           value="<?= e((string) ($config?->userSyncFilter ?? '(&(objectClass=user)(objectCategory=person)(!(userAccountControl:1.2.840.113556.1.4.803:=2)))')) ?>"
                           required <?= $canManageLdap ? '' : 'disabled' ?>>
                </div>

                <div>
                    <h3 class="adm-ldap-section-title"><?= _e('admin_settings.ldap.attr_mapping_heading') ?></h3>
                    <div class="grid-two-col">
                        <div class="form-group">
                            <label for="attr_username"><?= _e('admin_settings.ldap.attr_username') ?></label>
                            <input type="text" id="attr_username" name="attr_username" class="form-control"
                                   value="<?= e((string) ($config ? $config->attribute('username', 'sAMAccountName') : 'sAMAccountName')) ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                        </div>
                        <div class="form-group">
                            <label for="attr_email"><?= _e('admin_settings.ldap.attr_email') ?></label>
                            <input type="text" id="attr_email" name="attr_email" class="form-control"
                                   value="<?= e((string) ($config ? $config->attribute('email', 'mail') : 'mail')) ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                        </div>
                        <div class="form-group">
                            <label for="attr_first_name"><?= _e('admin_settings.ldap.attr_first_name') ?></label>
                            <input type="text" id="attr_first_name" name="attr_first_name" class="form-control"
                                   value="<?= e((string) ($config ? $config->attribute('first_name', 'givenName') : 'givenName')) ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                        </div>
                        <div class="form-group">
                            <label for="attr_last_name"><?= _e('admin_settings.ldap.attr_last_name') ?></label>
                            <input type="text" id="attr_last_name" name="attr_last_name" class="form-control"
                                   value="<?= e((string) ($config ? $config->attribute('last_name', 'sn') : 'sn')) ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                        </div>
                        <div class="form-group">
                            <label for="attr_department"><?= _e('admin_settings.ldap.attr_department') ?></label>
                            <input type="text" id="attr_department" name="attr_department" class="form-control"
                                   value="<?= e((string) ($config ? $config->attribute('department', 'department') : 'department')) ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                        </div>
                        <div class="form-group">
                            <label for="attr_phone"><?= _e('admin_settings.ldap.attr_phone') ?></label>
                            <input type="text" id="attr_phone" name="attr_phone" class="form-control"
                                   value="<?= e((string) ($config ? $config->attribute('phone', 'telephoneNumber') : 'telephoneNumber')) ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                        </div>
                        <div class="form-group adm-ldap-span-full">
                            <label for="attr_guid"><?= _e('admin_settings.ldap.attr_guid') ?></label>
                            <input type="text" id="attr_guid" name="attr_guid" class="form-control"
                                   value="<?= e((string) ($config ? $config->attribute('guid', 'objectGUID') : 'objectGUID')) ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                        </div>
                    </div>
                </div>

                <!-- Testabfrage -->
                <?php if ($canManageLdap): ?>
                    <div class="adm-ldap-query-box">
                        <h3 class="adm-ldap-query-title"><?= _e('admin_settings.ldap.test_query_heading') ?></h3>
                        <div class="adm-ldap-query-row">
                            <input type="text" id="test-query-username" class="form-control adm-ldap-query-input" placeholder="<?= _e('admin_settings.ldap.test_query_placeholder') ?>">
                            <button type="button" id="btn-test-query" class="btn btn-outline">
                                <?= svg_icon('search') ?> <span data-btn-label><?= _e('admin_settings.ldap.test_query_btn') ?></span>
                            </button>
                        </div>
                        <div id="test-query-result" class="is-hidden"></div>
                        <div id="test-query-preview"></div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- TAB 4: Gruppen-zu-Rollen-Mapping -->
    <div id="tab-mappings" class="tab-content adm-ldap-tab-panel">
        <div class="card mb-lg" data-table-fullscreen-card="true" data-fs-key="admin_ldap_mappings">
            <div class="card-header">
                <h2><?= _e('admin_settings.ldap.mappings_heading') ?></h2>
            </div>
            <div class="card-body form-stack">
                <div class="grid-two-col" data-fs-non-table="true">
                    <div class="form-group">
                        <label for="group-search-filter"><?= _e('admin_settings.ldap.group_search_filter_label') ?></label>
                        <input type="text" id="group-search-filter" name="group_search_filter" class="form-control text-mono"
                               value="<?= e((string) ($config?->groupSearchFilter ?? '(&(objectClass=group)(cn=*))')) ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                    </div>
                    <div class="form-group">
                        <label for="group-member-attr"><?= _e('admin_settings.ldap.group_member_attr_label') ?></label>
                        <input type="text" id="group-member-attr" name="group_member_attribute" class="form-control"
                               value="<?= e((string) ($config?->groupMemberAttribute ?? 'member')) ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th class="adm-ldap-col-prio"><?= _e('admin_settings.ldap.col_priority') ?></th>
                                <th><?= _e('admin_settings.ldap.col_group_dn') ?></th>
                                <th><?= _e('admin_settings.ldap.col_assigned_role') ?></th>
                                <th><?= _e('admin_settings.ldap.col_service_center') ?></th>
                                <?php if ($canManageLdap): ?>
                                    <th class="text-right"><?= _e('admin_settings.common.actions') ?></th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($mappings)): ?>
                                <tr>
                                    <td colspan="<?= $canManageLdap ? 5 : 4 ?>" class="empty-cell">
                                        <?= _e('admin_settings.ldap.mappings_empty') ?>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($mappings as $m): ?>
                                    <tr>
                                        <td class="adm-ldap-col-prio"><strong><?= (int) $m->priority ?></strong></td>
                                        <td>
                                            <strong><?= e((string) $m->groupName) ?></strong>
                                            <div class="adm-rbac-code-sub text-mono"><?= e((string) $m->groupDn) ?></div>
                                        </td>
                                        <td>
                                            <span class="badge badge-primary">
                                                <?= e((string) ($m->roleName ?? __('admin_settings.ldap.role_fallback', ['id' => $m->targetRoleId]))) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($m->targetServiceCenterId !== null): ?>
                                                <div class="adm-sc-badges">
                                                    <span class="badge badge-info">
                                                        <?= e((string) (($serviceCenterNames ?? [])[$m->targetServiceCenterId] ?? ('#' . $m->targetServiceCenterId))) ?>
                                                    </span>
                                                    <span class="badge <?= e($m->targetMemberRole->badgeClass()) ?>">
                                                        <?= e($m->targetMemberRole->label()) ?>
                                                    </span>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-muted">–</span>
                                            <?php endif; ?>
                                        </td>
                                        <?php if ($canManageLdap): ?>
                                            <td class="text-right">
                                                <button type="submit"
                                                        formaction="/admin/ldap/mappings/<?= (int) $m->id ?>/delete"
                                                        formnovalidate
                                                        class="btn btn-sm btn-outline text-danger"
                                                        data-confirm="<?= _e('admin_settings.ldap.delete_mapping_confirm') ?>"
                                                        data-confirm-title="<?= _e('admin_settings.ldap.delete_mapping_title') ?>">
                                                    <?= svg_icon('trash') ?> <?= _e('admin_settings.common.delete') ?>
                                                </button>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php
            $tableFooterTotal = count($mappings);
            $tableFooterKey = 'admin_ldap_mappings';
            require __DIR__ . '/../partials/table_footer.php';
            ?>
        </div>

        <!-- Neues Mapping Formular -->
        <?php if ($canManageLdap): ?>
            <div class="card">
                <div class="card-header">
                    <h2><?= _e('admin_settings.ldap.new_mapping_heading') ?></h2>
                </div>
                <div class="card-body form-stack">
                    <div class="adm-ldap-mapping-grid">
                        <div class="form-group">
                            <label for="new_group_dn"><?= _e('admin_settings.ldap.new_group_dn_label') ?></label>
                            <input type="text" id="new_group_dn" name="group_dn" class="form-control" form="form-new-mapping"
                                   placeholder="CN=SG_IT_Support,OU=Groups,DC=corp,DC=lan" required>
                        </div>
                        <div class="form-group">
                            <label for="new_group_name"><?= _e('admin_settings.ldap.new_group_name_label') ?></label>
                            <input type="text" id="new_group_name" name="group_name" class="form-control" form="form-new-mapping"
                                   placeholder="<?= _e('admin_settings.ldap.new_group_name_placeholder') ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="new_target_role_id"><?= _e('admin_settings.ldap.new_target_role_label') ?></label>
                            <select id="new_target_role_id" name="target_role_id" class="form-control" form="form-new-mapping" required>
                                <?php foreach ($roles as $role): ?>
                                    <option value="<?= (int) $role->id ?>"><?= e((string) $role->name) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="new_target_service_center_id"><?= _e('admin_settings.ldap.new_target_sc_label') ?></label>
                            <select id="new_target_service_center_id" name="target_service_center_id" class="form-control" form="form-new-mapping">
                                <option value=""><?= _e('admin_settings.ldap.new_target_sc_none') ?></option>
                                <?php foreach (($serviceCenters ?? []) as $sc): ?>
                                    <option value="<?= (int) $sc->id ?>"><?= e((string) $sc->name) ?> (<?= e((string) $sc->codePrefix) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="new_target_member_role"><?= _e('admin_settings.ldap.new_target_member_role_label') ?></label>
                            <select id="new_target_member_role" name="target_member_role" class="form-control" form="form-new-mapping">
                                <?php foreach (($memberRoles ?? \App\Enums\ServiceCenterMemberRole::cases()) as $mr): ?>
                                    <option value="<?= e($mr->value) ?>"><?= e($mr->label()) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="new_priority"><?= _e('admin_settings.ldap.new_priority_label') ?></label>
                            <input type="number" id="new_priority" name="priority" class="form-control" value="10" form="form-new-mapping" required>
                        </div>
                    </div>
                    <div class="form-actions-end">
                        <button type="submit" form="form-new-mapping" class="btn btn-secondary">
                            <?= svg_icon('plus') ?> <?= _e('admin_settings.ldap.save_mapping_btn') ?>
                        </button>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- TAB 5: Sync & Verhalten -->
    <div id="tab-sync" class="tab-content adm-ldap-tab-panel">
        <div class="card">
            <div class="card-header">
                <h2><?= _e('admin_settings.ldap.sync_heading') ?></h2>
            </div>
            <div class="card-body form-stack">
                <div class="form-group">
                    <label class="adm-ldap-check-label">
                        <input type="checkbox" name="is_enabled" value="1"
                               <?= ($config && $config->isEnabled) ? 'checked' : '' ?> <?= $canManageLdap ? '' : 'disabled' ?>>
                        <span><?= _e('admin_settings.ldap.enable_ldap_label') ?></span>
                    </label>
                </div>

                <div class="form-group">
                    <label for="default-role-id"><?= _e('admin_settings.ldap.default_role_label') ?></label>
                    <select id="default-role-id" name="default_role_id" class="form-control adm-ldap-select-narrow" <?= $canManageLdap ? '' : 'disabled' ?>>
                        <?php foreach ($roles as $role): ?>
                            <option value="<?= (int) $role->id ?>" <?= ($config?->defaultRoleId === $role->id) ? 'selected' : '' ?>>
                                <?= e((string) $role->name) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="adm-ldap-check-label">
                        <input type="checkbox" name="jit_provisioning" value="1"
                               <?= ($config === null || $config->jitProvisioning) ? 'checked' : '' ?> <?= $canManageLdap ? '' : 'disabled' ?>>
                        <span><?= _e('admin_settings.ldap.jit_provisioning_label') ?></span>
                    </label>
                </div>

                <div class="form-group">
                    <label class="adm-ldap-check-label">
                        <input type="checkbox" name="sync_on_login" value="1"
                               <?= ($config === null || $config->syncOnLogin) ? 'checked' : '' ?> <?= $canManageLdap ? '' : 'disabled' ?>>
                        <span><?= _e('admin_settings.ldap.sync_on_login_label') ?></span>
                    </label>
                </div>

                <div class="form-group">
                    <label class="adm-ldap-check-label">
                        <input type="checkbox" name="deactivate_missing_users" value="1"
                               <?= ($config === null || $config->deactivateMissingUsers) ? 'checked' : '' ?> <?= $canManageLdap ? '' : 'disabled' ?>>
                        <span><?= _e('admin_settings.ldap.deactivate_missing_label') ?></span>
                    </label>
                </div>

                <div class="adm-ldap-cron-box">
                    <h3 class="adm-ldap-cron-title"><?= _e('admin_settings.ldap.cron_heading') ?></h3>
                    <code class="adm-ldap-cron-code text-mono">
                        0 * * * * php <?= e((string) (!\App\Core\DemoMode::isEnabled() && defined('BASE_PATH') ? BASE_PATH : '/var/www/serviceanker')) ?>/cli/ldap_sync.php &gt;&gt; /var/log/serviceanker/ldap_sync.log 2&gt;&amp;1
                    </code>
                </div>
            </div>
        </div>
    </div>

    <?php if ($canManageLdap): ?>
        <div class="form-actions-end">
            <button type="submit" class="btn btn-primary">
                <?= svg_icon('save') ?> <?= _e('admin_settings.ldap.save_config_btn') ?>
            </button>
        </div>
    <?php endif; ?>
</form>

<!-- Separates Formular für neues Mapping -->
<?php if ($canManageLdap): ?>
    <form id="form-new-mapping" method="POST" action="/admin/ldap/mappings" class="is-hidden">
        <input type="hidden" name="csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
    </form>
<?php endif; ?>
