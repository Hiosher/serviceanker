<?php
declare(strict_types=1);

/**
 * @var \App\Models\LdapConfig|null $config
 * @var list<\App\Models\LdapGroupMapping> $mappings
 * @var list<\App\Models\Role> $roles
 * @var list<\App\Enums\LdapEncryption> $encryptions
 */

$canManageLdap = \App\Core\Session::hasPermission('ldap.manage')
    && \App\Core\Session::get('role_slug') !== 'revisor';
$canSyncLdap = \App\Core\Session::hasPermission('ldap.sync')
    && \App\Core\Session::get('role_slug') !== 'revisor';

$activeEncryption = $config?->encryption ?? \App\Enums\LdapEncryption::LDAPS;
?>

<div class="adm-ldap-toolbar justify-content-end">
    <div class="action-group">
        <a href="/admin/users" class="btn btn-sm btn-outline"><?= svg_icon('users') ?> Benutzerverwaltung</a>
        <a href="/admin/roles" class="btn btn-sm btn-outline"><?= svg_icon('shield') ?> Rollenverwaltung</a>
    </div>
</div>

<!-- Status-Übersicht -->
<div class="card adm-ldap-status-card">
    <div class="adm-ldap-status-bar">
        <div class="adm-ldap-status-group">
            <strong>Status:</strong>
            <?php if ($config && $config->isEnabled): ?>
                <span class="badge badge-success">Aktiviert</span>
            <?php else: ?>
                <span class="badge badge-neutral">Inaktiv</span>
            <?php endif; ?>
            <span class="adm-ldap-divider">|</span>
            <strong>Server:</strong>
            <span><?= $config ? e((string) $config->serverName) . ' (' . e((string) $config->host) . ':' . (int) $config->port . ')' : 'Noch nicht konfiguriert' ?></span>
        </div>
        <div class="adm-ldap-status-group">
            <strong>Letzter Abgleich:</strong>
            <span id="sync-last-time" class="text-mono"><?= $config?->lastSyncAt ? e(\App\Core\View::formatLocal($config->lastSyncAt, 'd.m.Y H:i:s')) : 'Nie' ?></span>
            <?php if ($config?->lastSyncStatus): ?>
                <span id="sync-status-badge" class="badge <?= e((string) $config->lastSyncStatus->badgeClass()) ?>">
                    <?= e((string) $config->lastSyncStatus->label()) ?>
                </span>
            <?php else: ?>
                <span id="sync-status-badge" class="badge badge-neutral d-none"></span>
            <?php endif; ?>
            <?php if ($canSyncLdap): ?>
                <button type="button" id="btn-sync-now" class="btn btn-sm btn-secondary">
                    <?= svg_icon('refresh') ?> <span data-btn-label>Jetzt abgleichen</span>
                </button>
            <?php endif; ?>
        </div>
    </div>
    <div id="sync-now-result" class="d-none"></div>
    <?php if ($config?->lastSyncMessage): ?>
        <div class="adm-ldap-sync-msg">
            <?= svg_icon('info') ?> <span><?= e((string) $config->lastSyncMessage) ?></span>
        </div>
    <?php endif; ?>
</div>

<!-- Navigations-Tabs -->
<div class="adm-ldap-tabs" role="tablist">
    <button type="button" class="btn tab-btn adm-ldap-tab-btn active" data-tab="tab-connection">1. Verbindung</button>
    <button type="button" class="btn tab-btn adm-ldap-tab-btn" data-tab="tab-service-account">2. Zugangsdaten</button>
    <button type="button" class="btn tab-btn adm-ldap-tab-btn" data-tab="tab-filters">3. Filter &amp; Felder</button>
    <button type="button" class="btn tab-btn adm-ldap-tab-btn" data-tab="tab-mappings">4. Gruppen (<?= count($mappings) ?>)</button>
    <button type="button" class="btn tab-btn adm-ldap-tab-btn" data-tab="tab-sync">5. Verhalten</button>
</div>

<form id="ldap-config-form" method="POST" action="/admin/ldap">
    <input type="hidden" name="csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

    <!-- TAB 1: Verbindung & Sicherheit -->
    <div id="tab-connection" class="tab-content adm-ldap-tab-panel active">
        <div class="card">
            <div class="card-header">
                <h2>Server-Verbindung &amp; Verschlüsselung</h2>
            </div>
            <div class="card-body form-stack">
                <div class="form-group">
                    <label for="ldap-server-name">Server-Bezeichnung *</label>
                    <input type="text" id="ldap-server-name" name="server_name" class="form-control"
                           value="<?= e((string) ($config?->serverName ?? 'Primary Domain Controller')) ?>" required <?= $canManageLdap ? '' : 'disabled' ?>>
                </div>

                <div class="adm-ldap-conn-grid">
                    <div class="form-group">
                        <label for="ldap-host">Server-Hostname oder IP *</label>
                        <input type="text" id="ldap-host" name="host" class="form-control"
                               placeholder="dc01.corp.example.com"
                               value="<?= e((string) ($config?->host ?? '')) ?>" required <?= $canManageLdap ? '' : 'disabled' ?>>
                    </div>
                    <div class="form-group">
                        <label for="ldap-encryption">Verschlüsselung</label>
                        <select id="ldap-encryption" name="encryption" class="form-control" <?= $canManageLdap ? '' : 'disabled' ?>>
                            <?php foreach ($encryptions as $enc): ?>
                                <option value="<?= e((string) $enc->value) ?>" <?= $activeEncryption === $enc ? 'selected' : '' ?>>
                                    <?= e((string) $enc->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="ldap-port">Port *</label>
                        <input type="number" id="ldap-port" name="port" class="form-control"
                               value="<?= e((string) ($config?->port ?? 636)) ?>" required <?= $canManageLdap ? '' : 'disabled' ?>>
                    </div>
                </div>

                <div class="form-group">
                    <label class="adm-ldap-check-label">
                        <input type="checkbox" id="ldap-verify-cert" name="verify_cert" value="1"
                               <?= ($config === null || $config->verifyCert) ? 'checked' : '' ?> <?= $canManageLdap ? '' : 'disabled' ?>>
                        <span>Zertifikat validieren (empfohlen)</span>
                    </label>
                </div>

                <div class="form-group">
                    <label for="ldap-ca-cert">Pfad zur Root-CA (optional)</label>
                    <input type="text" id="ldap-ca-cert" name="ca_cert_path" class="form-control"
                           placeholder="/etc/ssl/certs/corp-ca.pem"
                           value="<?= e((string) ($config?->caCertPath ?? '')) ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                </div>

                <?php if ($canManageLdap): ?>
                    <div>
                        <button type="button" id="btn-test-connection" class="btn btn-outline">
                            <?= svg_icon('plug') ?> <span data-btn-label>Verbindung testen</span>
                        </button>
                    </div>
                    <div id="test-connection-result" class="d-none"></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- TAB 2: Service-Account & Pfade -->
    <div id="tab-service-account" class="tab-content adm-ldap-tab-panel">
        <div class="card">
            <div class="card-header">
                <h2>Zugangsdaten &amp; Basis-DN</h2>
            </div>
            <div class="card-body form-stack">
                <div class="form-group">
                    <label for="ldap-bind-dn">Service-Account Bind-DN</label>
                    <input type="text" id="ldap-bind-dn" name="bind_dn" class="form-control"
                           placeholder="CN=svc_serviceanker,OU=ServiceAccounts,DC=corp,DC=lan"
                           value="<?= e((string) ($config?->bindDn ?? '')) ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                </div>

                <div class="form-group">
                    <label for="ldap-bind-password">Bind-Kennwort</label>
                    <input type="password" id="ldap-bind-password" name="bind_password" class="form-control"
                           autocomplete="new-password"
                           placeholder="<?= $config?->hasBindCredentials() ? '•••••••••••••••• (Unverändert)' : 'Kennwort eingeben' ?>"
                           <?= $canManageLdap ? '' : 'disabled' ?>>
                </div>

                <div class="form-group">
                    <label for="ldap-base-dn">Benutzer Basis-DN (Base DN) *</label>
                    <input type="text" id="ldap-base-dn" name="base_dn" class="form-control"
                           placeholder="OU=Users,DC=corp,DC=lan"
                           value="<?= e((string) ($config?->baseDn ?? '')) ?>" required <?= $canManageLdap ? '' : 'disabled' ?>>
                </div>

                <div class="form-group">
                    <label for="ldap-group-base-dn">Gruppen Basis-DN (optional)</label>
                    <input type="text" id="ldap-group-base-dn" name="group_base_dn" class="form-control"
                           placeholder="OU=Groups,DC=corp,DC=lan"
                           value="<?= e((string) ($config?->groupBaseDn ?? '')) ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                </div>

                <?php if ($canManageLdap): ?>
                    <div>
                        <button type="button" id="btn-test-bind" class="btn btn-outline">
                            <?= svg_icon('lock') ?> <span data-btn-label>Bind testen</span>
                        </button>
                    </div>
                    <div id="test-bind-result" class="d-none"></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- TAB 3: Filter & Attribut-Mapping -->
    <div id="tab-filters" class="tab-content adm-ldap-tab-panel">
        <div class="card">
            <div class="card-header">
                <h2>Filter &amp; Felder</h2>
            </div>
            <div class="card-body form-stack">
                <div class="form-group">
                    <label for="user-search-filter">Suchfilter Anmeldung *</label>
                    <input type="text" id="user-search-filter" name="user_search_filter" class="form-control text-mono"
                           value="<?= e((string) ($config?->userSearchFilter ?? '(&(objectClass=user)(sAMAccountName={username}))')) ?>"
                           required <?= $canManageLdap ? '' : 'disabled' ?>>
                    <small class="text-muted">Platzhalter: <code>{username}</code></small>
                </div>

                <div class="form-group">
                    <label for="user-sync-filter">Suchfilter Hintergrund-Abgleich *</label>
                    <input type="text" id="user-sync-filter" name="user_sync_filter" class="form-control text-mono"
                           value="<?= e((string) ($config?->userSyncFilter ?? '(&(objectClass=user)(objectCategory=person)(!(userAccountControl:1.2.840.113556.1.4.803:=2)))')) ?>"
                           required <?= $canManageLdap ? '' : 'disabled' ?>>
                </div>

                <div>
                    <h3 class="adm-ldap-section-title">Attribut-Zuordnung</h3>
                    <div class="grid-two-col">
                        <div class="form-group">
                            <label for="attr_username">Benutzername</label>
                            <input type="text" id="attr_username" name="attr_username" class="form-control"
                                   value="<?= e((string) ($config ? $config->attribute('username', 'sAMAccountName') : 'sAMAccountName')) ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                        </div>
                        <div class="form-group">
                            <label for="attr_email">E-Mail-Adresse</label>
                            <input type="text" id="attr_email" name="attr_email" class="form-control"
                                   value="<?= e((string) ($config ? $config->attribute('email', 'mail') : 'mail')) ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                        </div>
                        <div class="form-group">
                            <label for="attr_first_name">Vorname</label>
                            <input type="text" id="attr_first_name" name="attr_first_name" class="form-control"
                                   value="<?= e((string) ($config ? $config->attribute('first_name', 'givenName') : 'givenName')) ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                        </div>
                        <div class="form-group">
                            <label for="attr_last_name">Nachname</label>
                            <input type="text" id="attr_last_name" name="attr_last_name" class="form-control"
                                   value="<?= e((string) ($config ? $config->attribute('last_name', 'sn') : 'sn')) ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                        </div>
                        <div class="form-group">
                            <label for="attr_department">Abteilung</label>
                            <input type="text" id="attr_department" name="attr_department" class="form-control"
                                   value="<?= e((string) ($config ? $config->attribute('department', 'department') : 'department')) ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                        </div>
                        <div class="form-group">
                            <label for="attr_phone">Telefon</label>
                            <input type="text" id="attr_phone" name="attr_phone" class="form-control"
                                   value="<?= e((string) ($config ? $config->attribute('phone', 'telephoneNumber') : 'telephoneNumber')) ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                        </div>
                        <div class="form-group adm-ldap-span-full">
                            <label for="attr_guid">Eindeutige ID (objectGUID / entryUUID)</label>
                            <input type="text" id="attr_guid" name="attr_guid" class="form-control"
                                   value="<?= e((string) ($config ? $config->attribute('guid', 'objectGUID') : 'objectGUID')) ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                        </div>
                    </div>
                </div>

                <!-- Testabfrage -->
                <div class="adm-ldap-query-box">
                    <h3 class="adm-ldap-query-title">Testabfrage</h3>
                    <div class="adm-ldap-query-row">
                        <input type="text" id="test-query-username" class="form-control adm-ldap-query-input" placeholder="z. B. max.mustermann">
                        <button type="button" id="btn-test-query" class="btn btn-outline">
                            <?= svg_icon('search') ?> <span data-btn-label>Abfrage testen</span>
                        </button>
                    </div>
                    <div id="test-query-result" class="d-none"></div>
                    <div id="test-query-preview"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 4: Gruppen-zu-Rollen-Mapping -->
    <div id="tab-mappings" class="tab-content adm-ldap-tab-panel">
        <div class="card mb-lg">
            <div class="card-header">
                <h2>Gruppen-Zuordnung</h2>
            </div>
            <div class="card-body form-stack">
                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="group-search-filter">Gruppen-Suchfilter</label>
                        <input type="text" id="group-search-filter" name="group_search_filter" class="form-control text-mono"
                               value="<?= e((string) ($config?->groupSearchFilter ?? '(&(objectClass=group)(cn=*))')) ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                    </div>
                    <div class="form-group">
                        <label for="group-member-attr">Gruppen-Mitgliedsattribut</label>
                        <input type="text" id="group-member-attr" name="group_member_attribute" class="form-control"
                               value="<?= e((string) ($config?->groupMemberAttribute ?? 'member')) ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th class="adm-ldap-col-prio">Priorität</th>
                                <th>Gruppen-DN / Bezeichnung</th>
                                <th>Zugewiesene Rolle</th>
                                <?php if ($canManageLdap): ?>
                                    <th class="text-right">Aktionen</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($mappings)): ?>
                                <tr>
                                    <td colspan="<?= $canManageLdap ? 4 : 3 ?>" class="empty-cell">
                                        Noch keine Gruppen-Zuordnungen hinterlegt.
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
                                                <?= e((string) ($m->roleName ?? 'Rolle #' . $m->targetRoleId)) ?>
                                            </span>
                                        </td>
                                        <?php if ($canManageLdap): ?>
                                            <td class="text-right">
                                                <button type="submit"
                                                        formaction="/admin/ldap/mappings/<?= (int) $m->id ?>/delete"
                                                        class="btn btn-sm btn-outline text-danger"
                                                        data-confirm="Möchtest du diese Gruppen-Zuordnung wirklich löschen?"
                                                        data-confirm-title="Gruppen-Zuordnung löschen">
                                                    <?= svg_icon('trash') ?> Löschen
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
        </div>

        <!-- Neues Mapping Formular -->
        <?php if ($canManageLdap): ?>
            <div class="card">
                <div class="card-header">
                    <h2>Neue Gruppen-Zuordnung</h2>
                </div>
                <div class="card-body form-stack">
                    <div class="adm-ldap-mapping-grid">
                        <div class="form-group">
                            <label for="new_group_dn">Gruppen-DN oder Name *</label>
                            <input type="text" id="new_group_dn" name="group_dn" class="form-control" form="form-new-mapping"
                                   placeholder="CN=SG_IT_Support,OU=Groups,DC=corp,DC=lan" required>
                        </div>
                        <div class="form-group">
                            <label for="new_group_name">Bezeichnung *</label>
                            <input type="text" id="new_group_name" name="group_name" class="form-control" form="form-new-mapping"
                                   placeholder="IT-Support Gruppe" required>
                        </div>
                        <div class="form-group">
                            <label for="new_target_role_id">Zielrolle *</label>
                            <select id="new_target_role_id" name="target_role_id" class="form-control" form="form-new-mapping" required>
                                <?php foreach ($roles as $role): ?>
                                    <option value="<?= (int) $role->id ?>"><?= e((string) $role->name) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="new_priority">Priorität *</label>
                            <input type="number" id="new_priority" name="priority" class="form-control" value="10" form="form-new-mapping" required>
                        </div>
                    </div>
                    <div class="form-actions-end">
                        <button type="submit" form="form-new-mapping" class="btn btn-secondary">
                            <?= svg_icon('plus') ?> Zuordnung speichern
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
                <h2>Verhalten &amp; Synchronisation</h2>
            </div>
            <div class="card-body form-stack">
                <div class="form-group">
                    <label class="adm-ldap-check-label">
                        <input type="checkbox" name="is_enabled" value="1"
                               <?= ($config && $config->isEnabled) ? 'checked' : '' ?> <?= $canManageLdap ? '' : 'disabled' ?>>
                        <span>LDAP-Anmeldung aktivieren</span>
                    </label>
                </div>

                <div class="form-group">
                    <label for="default-role-id">Standardrolle für neue Benutzer *</label>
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
                        <span>Benutzerkonto bei erster Anmeldung automatisch anlegen (JIT-Provisioning)</span>
                    </label>
                </div>

                <div class="form-group">
                    <label class="adm-ldap-check-label">
                        <input type="checkbox" name="sync_on_login" value="1"
                               <?= ($config === null || $config->syncOnLogin) ? 'checked' : '' ?> <?= $canManageLdap ? '' : 'disabled' ?>>
                        <span>Stammdaten bei jeder Anmeldung aktualisieren</span>
                    </label>
                </div>

                <div class="form-group">
                    <label class="adm-ldap-check-label">
                        <input type="checkbox" name="deactivate_missing_users" value="1"
                               <?= ($config === null || $config->deactivateMissingUsers) ? 'checked' : '' ?> <?= $canManageLdap ? '' : 'disabled' ?>>
                        <span>Gelöschte LDAP-Benutzer automatisch deaktivieren</span>
                    </label>
                </div>

                <div class="adm-ldap-cron-box">
                    <h3 class="adm-ldap-cron-title">Automatischer Hintergrundabgleich (Cronjob)</h3>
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
                <?= svg_icon('save') ?> Konfiguration speichern
            </button>
        </div>
    <?php endif; ?>
</form>

<!-- Separates Formular für neues Mapping -->
<?php if ($canManageLdap): ?>
    <form id="form-new-mapping" method="POST" action="/admin/ldap/mappings" class="d-none">
        <input type="hidden" name="csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
    </form>
<?php endif; ?>
