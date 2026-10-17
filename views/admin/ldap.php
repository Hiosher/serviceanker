<?php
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

<div class="container-fluid" style="padding: 1.5rem 0;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
        <div>
            <h2 style="margin: 0;">🔑 Verzeichnisdienst (LDAP / Active Directory)</h2>
            <p class="text-muted" style="margin: 4px 0 0 0;">
                Zentrale Benutzer-Authentifizierung, Attribut-Synchronisation und Gruppen-zu-Rollen-Mapping (F-003).
            </p>
        </div>
        <div style="display: flex; gap: 8px;">
            <a href="/admin/users" class="btn btn-outline">👥 Benutzerverwaltung</a>
            <a href="/admin/roles" class="btn btn-outline">🛡️ Rollenverwaltung</a>
        </div>
    </div>

    <?php if ($success = \App\Core\Session::getFlash('success')): ?>
        <div class="alert alert-success" style="margin-bottom: 1rem;"><?= e($success) ?></div>
    <?php endif; ?>
    <?php if ($error = \App\Core\Session::getFlash('error')): ?>
        <div class="alert alert-danger" style="margin-bottom: 1rem;"><?= e($error) ?></div>
    <?php endif; ?>

    <!-- Status Overview Banner -->
    <div class="card" style="margin-bottom: 1.5rem; background: #f8fafc;">
        <div class="card-body" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
            <div>
                <strong>Status: </strong>
                <?php if ($config && $config->isEnabled): ?>
                    <span class="badge badge-success">Aktiviert</span>
                <?php else: ?>
                    <span class="badge" style="background: #e2e8f0; color: #475569;">Inaktiv</span>
                <?php endif; ?>
                &nbsp;|&nbsp;
                <strong>Server: </strong>
                <span><?= $config ? e($config->serverName) . ' (' . e($config->host) . ':' . e($config->port) . ')' : 'Noch nicht konfiguriert' ?></span>
            </div>
            <div>
                <strong>Letzter Sync: </strong>
                <span id="sync-last-time"><?= $config?->lastSyncAt ? e($config->lastSyncAt->format('d.m.Y H:i:s')) . ' UTC' : 'Nie' ?></span>
                <?php if ($config?->lastSyncStatus): ?>
                    <span id="sync-status-badge" class="badge <?= e($config->lastSyncStatus->badgeClass()) ?>">
                        <?= e($config->lastSyncStatus->label()) ?>
                    </span>
                <?php endif; ?>
                <?php if ($canSyncLdap): ?>
                    <button type="button" id="btn-sync-now" class="btn btn-sm btn-primary" style="margin-left: 12px;">
                        🔄 Jetzt synchronisieren
                    </button>
                <?php endif; ?>
            </div>
        </div>
        <div id="sync-now-result" style="display: none; margin: 0 1rem 1rem 1rem;"></div>
        <?php if ($config?->lastSyncMessage): ?>
            <div class="card-footer text-muted" style="font-size: 0.85rem; padding: 0.5rem 1rem; background: #f1f5f9;">
                ℹ️ <?= e($config->lastSyncMessage) ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Navigation Tabs -->
    <div class="tabs-nav" style="display: flex; gap: 4px; border-bottom: 2px solid #e2e8f0; margin-bottom: 1.5rem;">
        <button type="button" class="btn tab-btn active" data-tab="tab-connection">🔌 1. Verbindung &amp; Sicherheit</button>
        <button type="button" class="btn tab-btn" data-tab="tab-service-account">👤 2. Service-Account &amp; Pfade</button>
        <button type="button" class="btn tab-btn" data-tab="tab-filters">🔍 3. Filter &amp; Attribute</button>
        <button type="button" class="btn tab-btn" data-tab="tab-mappings">👥 4. Gruppen-Mappings (<?= count($mappings) ?>)</button>
        <button type="button" class="btn tab-btn" data-tab="tab-sync">⚙️ 5. Sync &amp; Verhalten</button>
    </div>

    <form id="ldap-config-form" method="POST" action="/admin/ldap">
        <input type="hidden" name="csrf_token" value="<?= e(\App\Core\Session::get('csrf_token')) ?>">

        <!-- TAB 1: Verbindung & Sicherheit -->
        <div id="tab-connection" class="tab-content active">
            <div class="card">
                <div class="card-header">
                    <h3>🔌 Server-Verbindung &amp; Verschlüsselung</h3>
                    <p class="text-muted">Geben Sie die Verbindungsdaten zu Ihrem Active Directory oder OpenLDAP Domain Controller an.</p>
                </div>
                <div class="card-body">
                    <div class="form-group" style="margin-bottom: 1rem;">
                        <label for="ldap-server-name"><strong>Server-Bezeichnung:</strong></label>
                        <input type="text" id="ldap-server-name" name="server_name" class="form-control"
                               value="<?= e($config?->serverName ?? 'Primary Domain Controller') ?>" required <?= $canManageLdap ? '' : 'disabled' ?>>
                        <small class="text-muted">Interne Bezeichnung des Verzeichnisdienstes zur Orientierung.</small>
                    </div>

                    <div style="display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 1rem; margin-bottom: 1rem;">
                        <div class="form-group">
                            <label for="ldap-host"><strong>Server-Hostname oder IP:</strong></label>
                            <input type="text" id="ldap-host" name="host" class="form-control"
                                   placeholder="dc01.corp.example.com"
                                   value="<?= e($config?->host ?? '') ?>" required <?= $canManageLdap ? '' : 'disabled' ?>>
                        </div>
                        <div class="form-group">
                            <label for="ldap-encryption"><strong>Verschlüsselung:</strong></label>
                            <select id="ldap-encryption" name="encryption" class="form-control" <?= $canManageLdap ? '' : 'disabled' ?>>
                                <?php foreach ($encryptions as $enc): ?>
                                    <option value="<?= e($enc->value) ?>" <?= $activeEncryption === $enc ? 'selected' : '' ?>>
                                        <?= e($enc->label()) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="ldap-port"><strong>Port:</strong></label>
                            <input type="number" id="ldap-port" name="port" class="form-control"
                                   value="<?= e((string) ($config?->port ?? 636)) ?>" required <?= $canManageLdap ? '' : 'disabled' ?>>
                        </div>
                    </div>

                    <div class="form-group" style="margin-bottom: 1rem;">
                        <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                            <input type="checkbox" id="ldap-verify-cert" name="verify_cert" value="1"
                                   <?= ($config === null || $config->verifyCert) ? 'checked' : '' ?> <?= $canManageLdap ? '' : 'disabled' ?>>
                            <strong>TLS/SSL-Zertifikatskette validieren (Empfohlen)</strong>
                        </label>
                        <small class="text-muted">Deaktivieren Sie diese Option nur für Testzwecke bei selbstsignierten Zertifikaten.</small>
                    </div>

                    <div class="form-group" style="margin-bottom: 1rem;">
                        <label for="ldap-ca-cert"><strong>Pfad zu Unternehmens-Root-CA (Optional):</strong></label>
                        <input type="text" id="ldap-ca-cert" name="ca_cert_path" class="form-control"
                               placeholder="/etc/ssl/certs/corp-ca.pem"
                               value="<?= e($config?->caCertPath ?? '') ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                        <small class="text-muted">Absoluter Dateipfad auf dem Server zu einer benutzerdefinierten Stammzertifizierungsstelle.</small>
                    </div>

                    <?php if ($canManageLdap): ?>
                        <div style="margin-top: 1.5rem; display: flex; align-items: center; gap: 12px;">
                            <button type="button" id="btn-test-connection" class="btn btn-outline">
                                🔌 Verbindung testen
                            </button>
                            <button type="submit" class="btn btn-primary">Konfiguration speichern</button>
                        </div>
                        <div id="test-connection-result" style="display: none;"></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- TAB 2: Service-Account & Pfade -->
        <div id="tab-service-account" class="tab-content" style="display: none;">
            <div class="card">
                <div class="card-header">
                    <h3>👤 Service-Account &amp; Suchbasis</h3>
                    <p class="text-muted">Zugangsdaten zum Durchsuchen des Verzeichnisses sowie Basis-DNs (Distinguished Names).</p>
                </div>
                <div class="card-body">
                    <div class="form-group" style="margin-bottom: 1rem;">
                        <label for="ldap-bind-dn"><strong>Service-Account Bind-DN:</strong></label>
                        <input type="text" id="ldap-bind-dn" name="bind_dn" class="form-control"
                               placeholder="CN=svc_serviceanker,OU=ServiceAccounts,DC=corp,DC=lan"
                               value="<?= e($config?->bindDn ?? '') ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                        <small class="text-muted">Distinguished Name des Kontos mit Leseberechtigung im Verzeichnisdienst.</small>
                    </div>

                    <div class="form-group" style="margin-bottom: 1rem;">
                        <label for="ldap-bind-password"><strong>Bind-Kennwort:</strong></label>
                        <input type="password" id="ldap-bind-password" name="bind_password" class="form-control"
                               autocomplete="new-password"
                               placeholder="<?= $config?->hasBindCredentials() ? '•••••••••••••••• (Unverändert)' : 'Kennwort eingeben' ?>"
                               <?= $canManageLdap ? '' : 'disabled' ?>>
                        <small class="text-muted">Wird mit AES-256-GCM verschlüsselt gespeichert. Leer lassen, um das bestehende Kennwort beizubehalten.</small>
                    </div>

                    <div class="form-group" style="margin-bottom: 1rem;">
                        <label for="ldap-base-dn"><strong>Benutzer Basis-DN (Base DN):</strong></label>
                        <input type="text" id="ldap-base-dn" name="base_dn" class="form-control"
                               placeholder="OU=Users,DC=corp,DC=lan"
                               value="<?= e($config?->baseDn ?? '') ?>" required <?= $canManageLdap ? '' : 'disabled' ?>>
                        <small class="text-muted">Ausgangspunkt für die Suche nach Benutzerkonten.</small>
                    </div>

                    <div class="form-group" style="margin-bottom: 1rem;">
                        <label for="ldap-group-base-dn"><strong>Gruppen Basis-DN (Optional):</strong></label>
                        <input type="text" id="ldap-group-base-dn" name="group_base_dn" class="form-control"
                               placeholder="OU=Groups,DC=corp,DC=lan"
                               value="<?= e($config?->groupBaseDn ?? '') ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                        <small class="text-muted">Falls Gruppen in einer separaten Organisationseinheit abgelegt sind. Wenn leer, wird der Benutzer-Basis-DN verwendet.</small>
                    </div>

                    <?php if ($canManageLdap): ?>
                        <div style="margin-top: 1.5rem; display: flex; align-items: center; gap: 12px;">
                            <button type="button" id="btn-test-bind" class="btn btn-outline">
                                🔐 Bind testen
                            </button>
                            <button type="submit" class="btn btn-primary">Konfiguration speichern</button>
                        </div>
                        <div id="test-bind-result" style="display: none;"></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- TAB 3: Filter & Attribut-Mapping -->
        <div id="tab-filters" class="tab-content" style="display: none;">
            <div class="card">
                <div class="card-header">
                    <h3>🔍 LDAP-Filter &amp; Attribut-Mapping</h3>
                    <p class="text-muted">Konfiguration der Suchfilter und Feldzuordnungen vom LDAP-Verzeichnis zu ServiceAnker.</p>
                </div>
                <div class="card-body">
                    <div class="form-group" style="margin-bottom: 1rem;">
                        <label for="user-search-filter"><strong>Suchfilter Authentifizierung (Login):</strong></label>
                        <input type="text" id="user-search-filter" name="user_search_filter" class="form-control text-mono"
                               value="<?= e($config?->userSearchFilter ?? '(&(objectClass=user)(sAMAccountName={username}))') ?>"
                               required <?= $canManageLdap ? '' : 'disabled' ?>>
                        <small class="text-muted">Filter zum Auffinden des Benutzers beim Login. Platzhalter: <code>{username}</code></small>
                    </div>

                    <div class="form-group" style="margin-bottom: 1.5rem;">
                        <label for="user-sync-filter"><strong>Suchfilter Hintergrund-Synchronisation:</strong></label>
                        <input type="text" id="user-sync-filter" name="user_sync_filter" class="form-control text-mono"
                               value="<?= e($config?->userSyncFilter ?? '(&(objectClass=user)(objectCategory=person)(!(userAccountControl:1.2.840.113556.1.4.803:=2)))') ?>"
                               required <?= $canManageLdap ? '' : 'disabled' ?>>
                        <small class="text-muted">Filter zum zyklischen Importieren aller aktiven Konten.</small>
                    </div>

                    <h4>Attribut-Zuordnung (Feld-Mapping)</h4>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1.5rem;">
                        <div class="form-group">
                            <label><strong>Benutzername:</strong></label>
                            <input type="text" name="attr_username" class="form-control"
                                   value="<?= e($config ? $config->attribute('username', 'sAMAccountName') : 'sAMAccountName') ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                        </div>
                        <div class="form-group">
                            <label><strong>E-Mail-Adresse:</strong></label>
                            <input type="text" name="attr_email" class="form-control"
                                   value="<?= e($config ? $config->attribute('email', 'mail') : 'mail') ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                        </div>
                        <div class="form-group">
                            <label><strong>Vorname:</strong></label>
                            <input type="text" name="attr_first_name" class="form-control"
                                   value="<?= e($config ? $config->attribute('first_name', 'givenName') : 'givenName') ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                        </div>
                        <div class="form-group">
                            <label><strong>Nachname:</strong></label>
                            <input type="text" name="attr_last_name" class="form-control"
                                   value="<?= e($config ? $config->attribute('last_name', 'sn') : 'sn') ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                        </div>
                        <div class="form-group">
                            <label><strong>Abteilung:</strong></label>
                            <input type="text" name="attr_department" class="form-control"
                                   value="<?= e($config ? $config->attribute('department', 'department') : 'department') ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                        </div>
                        <div class="form-group">
                            <label><strong>Telefon:</strong></label>
                            <input type="text" name="attr_phone" class="form-control"
                                   value="<?= e($config ? $config->attribute('phone', 'telephoneNumber') : 'telephoneNumber') ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                        </div>
                        <div class="form-group" style="grid-column: 1 / -1;">
                            <label><strong>Eindeutige GUID (ObjectGUID / entryUUID):</strong></label>
                            <input type="text" name="attr_guid" class="form-control"
                                   value="<?= e($config ? $config->attribute('guid', 'objectGUID') : 'objectGUID') ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                            <small class="text-muted">Unveränderliche Kennung zur stabilen Zuordnung auch bei Namensänderungen (Heirat/UPN-Änderung).</small>
                        </div>
                    </div>

                    <!-- Test-Abfrage Werkzeug -->
                    <div class="card p-3" style="background: #f8fafc; border: 1px dashed #cbd5e1;">
                        <h4 style="margin-top: 0;">🧪 Attribut-Mapping Testabfrage</h4>
                        <p class="text-muted" style="margin-bottom: 0.75rem;">
                            Testen Sie die Attribut-Auflösung mit einem realen Test-Benutzernamen aus Ihrem Verzeichnisdienst.
                        </p>
                        <div style="display: flex; gap: 8px;">
                            <input type="text" id="test-query-username" class="form-control" placeholder="z.B. max.mustermann" style="max-width: 320px;">
                            <button type="button" id="btn-test-query" class="btn btn-outline">Abfrage testen</button>
                        </div>
                        <div id="test-query-result" style="display: none;"></div>
                        <div id="test-query-preview"></div>
                    </div>

                    <?php if ($canManageLdap): ?>
                        <div style="margin-top: 1.5rem;">
                            <button type="submit" class="btn btn-primary">Konfiguration speichern</button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- TAB 4: Gruppen-zu-Rollen-Mapping -->
        <div id="tab-mappings" class="tab-content" style="display: none;">
            <div class="card" style="margin-bottom: 1.5rem;">
                <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <h3>👥 Gruppen-zu-Rollen-Mapping</h3>
                        <p class="text-muted">Ordnet Verzeichnis-Sicherheitsgruppen automatisch ServiceAnker ITIL-Rollen zu.</p>
                    </div>
                </div>
                <div class="card-body">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1.5rem;">
                        <div class="form-group">
                            <label for="group-search-filter"><strong>Gruppen-Suchfilter:</strong></label>
                            <input type="text" id="group-search-filter" name="group_search_filter" class="form-control text-mono"
                                   value="<?= e($config?->groupSearchFilter ?? '(&(objectClass=group)(cn=*))') ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                        </div>
                        <div class="form-group">
                            <label for="group-member-attr"><strong>Gruppen-Mitgliedsattribut:</strong></label>
                            <input type="text" id="group-member-attr" name="group_member_attribute" class="form-control"
                                   value="<?= e($config?->groupMemberAttribute ?? 'member') ?>" <?= $canManageLdap ? '' : 'disabled' ?>>
                            <small class="text-muted"><code>member</code> für Active Directory, <code>memberUid</code> für OpenLDAP/RFC2307.</small>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered">
                            <thead>
                                <tr>
                                    <th style="width: 80px;">Priorität</th>
                                    <th>Gruppen-DN / Bezeichnung</th>
                                    <th>Zugewiesene Rolle</th>
                                    <?php if ($canManageLdap): ?>
                                        <th style="width: 90px; text-align: center;">Aktionen</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($mappings)): ?>
                                    <tr>
                                        <td colspan="<?= $canManageLdap ? 4 : 3 ?>" class="text-muted text-center" style="padding: 1.5rem;">
                                            Noch keine Gruppen-Mappings hinterlegt. Benutzer erhalten die Standardrolle.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($mappings as $m): ?>
                                        <tr>
                                            <td style="text-align: center;"><strong><?= e($m->priority) ?></strong></td>
                                            <td>
                                                <strong><?= e($m->groupName) ?></strong>
                                                <div class="text-muted text-mono" style="font-size: 0.8rem;"><?= e($m->groupDn) ?></div>
                                            </td>
                                            <td>
                                                <span class="badge" style="background: #e0f2fe; color: #0369a1; font-weight: 600;">
                                                    <?= e($m->roleName ?? 'Rolle #' . $m->targetRoleId) ?>
                                                </span>
                                            </td>
                                            <?php if ($canManageLdap): ?>
                                                <td style="text-align: center;">
                                                    <button type="submit"
                                                            formaction="/admin/ldap/mappings/<?= e($m->id) ?>/delete"
                                                            class="btn btn-sm btn-danger"
                                                            onclick="return confirm('Soll dieses Gruppen-Mapping wirklich gelöscht werden?');">
                                                        Löschen
                                                    </button>
                                                </td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($canManageLdap): ?>
                        <div style="margin-top: 1rem;">
                            <button type="submit" class="btn btn-primary">Konfiguration speichern</button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Neues Mapping Formular -->
            <?php if ($canManageLdap): ?>
                <div class="card">
                    <div class="card-header">
                        <h4>➕ Neues Gruppen-Mapping hinzufügen</h4>
                    </div>
                    <div class="card-body">
                        <div style="display: grid; grid-template-columns: 2fr 1fr 1fr 100px; gap: 1rem; align-items: flex-end;">
                            <div class="form-group">
                                <label><strong>Gruppen-DN oder Name im AD:</strong></label>
                                <input type="text" name="group_dn" class="form-control" form="form-new-mapping"
                                       placeholder="CN=SG_IT_Support,OU=Groups,DC=corp,DC=lan" required>
                            </div>
                            <div class="form-group">
                                <label><strong>Lesbare Bezeichnung:</strong></label>
                                <input type="text" name="group_name" class="form-control" form="form-new-mapping"
                                       placeholder="IT-Support Gruppe" required>
                            </div>
                            <div class="form-group">
                                <label><strong>Zielrolle:</strong></label>
                                <select name="target_role_id" class="form-control" form="form-new-mapping" required>
                                    <?php foreach ($roles as $role): ?>
                                        <option value="<?= e($role->id) ?>"><?= e($role->name) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label><strong>Priorität:</strong></label>
                                <input type="number" name="priority" class="form-control" value="10" form="form-new-mapping" required>
                            </div>
                        </div>
                        <div style="margin-top: 1rem;">
                            <button type="submit" form="form-new-mapping" class="btn btn-success">Mapping hinzufügen</button>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- TAB 5: Sync & Verhalten -->
        <div id="tab-sync" class="tab-content" style="display: none;">
            <div class="card">
                <div class="card-header">
                    <h3>⚙️ Synchronisationsverhalten &amp; Berechtigungen</h3>
                    <p class="text-muted">Steuerung des automatischen Benutzer-Imports, Deaktivierungs-Regeln und Standardrolle.</p>
                </div>
                <div class="card-body">
                    <div class="form-group" style="margin-bottom: 1.5rem;">
                        <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                            <input type="checkbox" name="is_enabled" value="1"
                                   <?= ($config && $config->isEnabled) ? 'checked' : '' ?> <?= $canManageLdap ? '' : 'disabled' ?>>
                            <strong style="font-size: 1.05rem;">LDAP-Authentifizierung global aktivieren</strong>
                        </label>
                        <small class="text-muted">Wenn aktiv, können sich Benutzer mit ihren Domänen-Zugangsdaten am System anmelden.</small>
                    </div>

                    <div class="form-group" style="margin-bottom: 1.5rem;">
                        <label for="default-role-id"><strong>Standardrolle für neue Benutzer:</strong></label>
                        <select id="default-role-id" name="default_role_id" class="form-control" style="max-width: 400px;" <?= $canManageLdap ? '' : 'disabled' ?>>
                            <?php foreach ($roles as $role): ?>
                                <option value="<?= e($role->id) ?>" <?= ($config?->defaultRoleId === $role->id) ? 'selected' : '' ?>>
                                    <?= e($role->name) ?> (<?= e($role->slug) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted">Wird zugewiesen, wenn für den Benutzer kein spezifisches Gruppen-Mapping greift.</small>
                    </div>

                    <div class="form-group" style="margin-bottom: 1rem;">
                        <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                            <input type="checkbox" name="jit_provisioning" value="1"
                                   <?= ($config === null || $config->jitProvisioning) ? 'checked' : '' ?> <?= $canManageLdap ? '' : 'disabled' ?>>
                            <strong>Just-in-Time (JIT) Provisioning: Benutzerkonto bei Erst-Login automatisch anlegen</strong>
                        </label>
                        <small class="text-muted">Unbekannte Domänen-Benutzer werden beim ersten erfolgreichen Login automatisch im System angelegt.</small>
                    </div>

                    <div class="form-group" style="margin-bottom: 1rem;">
                        <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                            <input type="checkbox" name="sync_on_login" value="1"
                                   <?= ($config === null || $config->syncOnLogin) ? 'checked' : '' ?> <?= $canManageLdap ? '' : 'disabled' ?>>
                            <strong>Attribute &amp; Rollen bei jedem Benutzer-Login aktualisieren</strong>
                        </label>
                        <small class="text-muted">Stellt sicher, dass Namensänderungen oder neue Gruppenmitgliedschaften sofort beim Login wirksam werden.</small>
                    </div>

                    <div class="form-group" style="margin-bottom: 1.5rem;">
                        <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                            <input type="checkbox" name="deactivate_missing_users" value="1"
                                   <?= ($config === null || $config->deactivateMissingUsers) ? 'checked' : '' ?> <?= $canManageLdap ? '' : 'disabled' ?>>
                            <strong>Entfallene LDAP-Benutzer automatisch deaktivieren (DSGVO- &amp; Audit-konform)</strong>
                        </label>
                        <small class="text-muted">
                            Benutzer, die im LDAP gelöscht oder deaktiviert wurden, werden lokal auf <code>is_active = 0</code> gesetzt.
                            <strong>Kein Hard-Delete</strong> – Ticket-Historien bleiben revisionssicher erhalten.
                        </small>
                    </div>

                    <div class="card p-3 mb-3 bg-light" style="border-left: 4px solid #3b82f6;">
                        <h5 style="margin-top: 0;">⏱️ Automatischer Hintergrundabgleich (Cronjob)</h5>
                        <p style="margin-bottom: 0.5rem; font-size: 0.9rem;">
                            Richten Sie den CLI-Worker auf Ihrem Server ein, um Benutzer periodisch im Hintergrund abzugleichen:
                        </p>
                        <code style="background: #1e293b; color: #f8fafc; padding: 6px 12px; border-radius: 4px; display: block; overflow-x: auto;">
                            0 * * * * php <?= e(defined('BASE_PATH') ? BASE_PATH : '/var/www/serviceanker') ?>/cli/ldap_sync.php &gt;&gt; /var/log/serviceanker/ldap_sync.log 2&gt;&amp;1
                        </code>
                    </div>

                    <?php if ($canManageLdap): ?>
                        <div style="margin-top: 1.5rem;">
                            <button type="submit" class="btn btn-primary">Konfiguration speichern</button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </form>

    <!-- Separates Formular für neues Mapping -->
    <?php if ($canManageLdap): ?>
        <form id="form-new-mapping" method="POST" action="/admin/ldap/mappings" style="display: none;">
            <input type="hidden" name="csrf_token" value="<?= e(\App\Core\Session::get('csrf_token')) ?>">
        </form>
    <?php endif; ?>
</div>

<style>
.tab-btn {
    border: none;
    background: none;
    padding: 0.6rem 1.2rem;
    font-size: 0.95rem;
    font-weight: 500;
    color: #64748b;
    border-bottom: 3px solid transparent;
    cursor: pointer;
    transition: all 0.15s ease-in-out;
}
.tab-btn:hover {
    color: #0f172a;
}
.tab-btn.active {
    color: #2563eb;
    border-bottom-color: #2563eb;
    font-weight: 600;
}
.tab-content {
    display: none;
}
.tab-content.active {
    display: block;
}
.badge-success { background: #dcfce7; color: #15803d; }
.badge-warning { background: #fef9c3; color: #854d0e; }
.badge-danger  { background: #fee2e2; color: #b91c1c; }
</style>
