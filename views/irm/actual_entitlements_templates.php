<?php
/**
 * @var list<\App\Models\IrmTargetImportTemplate> $templates
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var int|null $ciId
 */
$canManage = \App\Core\Session::hasPermission('irm.target_systems.import')
    || \App\Core\Session::hasPermission('irm.admin');
?>
<div style="margin-bottom: 1.5rem; display: flex; justify-content: space-between; align-items: center;">
    <div>
        <h1 style="margin: 0; font-size: 1.5rem; font-weight: 700;">Import-Vorlagen für Zielsysteme</h1>
        <p class="text-muted" style="margin: 0.25rem 0 0 0; font-size: 0.85rem;">
            Flexible Zuordnungsvorlagen für die Exportformate von Zielsystemen (Spalten für E-Mail, Benutzername, Identifier oder Rollenname).
        </p>
    </div>
    <div style="display: flex; gap: 0.5rem;">
        <a href="/irm/actual-entitlements" class="btn btn-sm btn-outline">&larr; Zu den Snapshots</a>
    </div>
</div>

<!-- Tabs -->
<div class="tabs" style="display: flex; gap: 0.5rem; margin-bottom: 1.25rem; border-bottom: 1px solid var(--border-color);">
    <a href="/irm/actual-entitlements" class="btn btn-sm btn-outline" style="border-bottom-left-radius: 0; border-bottom-right-radius: 0;">
        <?= svg_icon('database') ?> Ist-Stand Snapshots
    </a>
    <a href="/irm/actual-entitlements/templates" class="btn btn-sm btn-primary" style="border-bottom-left-radius: 0; border-bottom-right-radius: 0;">
        <?= svg_icon('file-text') ?> Import-Vorlagen (<?= count($templates) ?>)
    </a>
</div>

<?php if ($canManage): ?>
<!-- Formular: Neue Import-Vorlage anlegen -->
<div class="card" style="margin-bottom: 1.5rem;">
    <div class="card-header">
        <h2 style="font-size: 1.05rem; display: flex; align-items: center; gap: 0.5rem;">
            <?= svg_icon('plus') ?> Neue Zielsystem Import-Vorlage anlegen
        </h2>
    </div>
    <div style="padding: 1.25rem;">
        <form method="POST" action="/irm/actual-entitlements/templates">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; margin-bottom: 1rem;">
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="name">Name der Vorlage *</label>
                    <input type="text" id="name" name="name" class="form-control" placeholder="z. B. Active Directory Gruppen-Export" required>
                </div>

                <div class="form-group" style="margin-bottom: 0;">
                    <label for="ci_id">Anwendung / CI (optional)</label>
                    <select id="ci_id" name="ci_id" class="form-control">
                        <option value="">-- Global / für alle CIs nutzbar --</option>
                        <?php foreach ($cis as $ci): ?>
                            <option value="<?= e($ci->id) ?>"><?= e($ci->name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom: 0;">
                    <label for="delimiter">CSV-Trennzeichen</label>
                    <select id="delimiter" name="delimiter" class="form-control">
                        <option value=";">Semikolon ( ; )</option>
                        <option value=",">Komma ( , )</option>
                        <option value="&#9;">Tabulator</option>
                    </select>
                </div>
            </div>

            <!-- Mapping Einstellungen -->
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; background: var(--bg-body); padding: 1rem; border-radius: 6px; margin-bottom: 1rem;">
                <div>
                    <h3 style="margin-top: 0; font-size: 0.9rem; font-weight: 600; color: var(--primary);">Benutzer-Zuordnung</h3>
                    <div class="form-group">
                        <label for="user_mapping_field">Identifikator in ServiceAnker</label>
                        <select id="user_mapping_field" name="user_mapping_field" class="form-control">
                            <?php foreach (\App\Enums\IrmUserMappingField::cases() as $f): ?>
                                <option value="<?= e($f->value) ?>"><?= e($f->label()) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="user_column_name">Spaltenname in der Datei *</label>
                        <input type="text" id="user_column_name" name="user_column_name" class="form-control" value="email" placeholder="z. B. Mail, UserPrincipalName, Username" required>
                    </div>
                </div>

                <div>
                    <h3 style="margin-top: 0; font-size: 0.9rem; font-weight: 600; color: var(--primary);">Berechtigungs-Zuordnung</h3>
                    <div class="form-group">
                        <label for="entitlement_mapping_field">Identifikator am CI</label>
                        <select id="entitlement_mapping_field" name="entitlement_mapping_field" class="form-control">
                            <?php foreach (\App\Enums\IrmEntitlementMappingField::cases() as $f): ?>
                                <option value="<?= e($f->value) ?>"><?= e($f->label()) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="entitlement_column_name">Spaltenname in der Datei *</label>
                        <input type="text" id="entitlement_column_name" name="entitlement_column_name" class="form-control" value="entitlement" placeholder="z. B. RoleName, MemberOf, Berechtigung" required>
                    </div>
                </div>
            </div>

            <!-- Optionale Spalten -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 1.25rem;">
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="account_name_column">Spalte Anzeigename (optional)</label>
                    <input type="text" id="account_name_column" name="account_name_column" class="form-control" placeholder="z. B. DisplayName">
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="account_status_column">Spalte Kontostatus (optional)</label>
                    <input type="text" id="account_status_column" name="account_status_column" class="form-control" placeholder="z. B. AccountStatus">
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="valid_until_column">Spalte Gültig bis (optional)</label>
                    <input type="text" id="valid_until_column" name="valid_until_column" class="form-control" placeholder="z. B. ExpirationDate">
                </div>
            </div>

            <div style="text-align: right;">
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('save') ?> Vorlage speichern
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Übersicht vorhandener Vorlagen -->
<div class="card">
    <div class="card-header">
        <h2>Vorhandene Zielsystem Import-Vorlagen (<?= count($templates) ?>)</h2>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Vorlagen-Name</th>
                    <th>Zugeordnete Anwendung</th>
                    <th>Trennzeichen</th>
                    <th>Benutzer-Mapping</th>
                    <th>Berechtigungs-Mapping</th>
                    <th style="text-align: right; min-width: 120px;">Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($templates)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted" style="padding: 2rem;">
                            Noch keine spezifischen Import-Vorlagen definiert.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($templates as $tmpl): ?>
                        <tr>
                            <td>
                                <strong><?= e($tmpl->name) ?></strong>
                                <?php if ($tmpl->description): ?>
                                    <div class="text-muted" style="font-size: 0.75rem;"><?= e($tmpl->description) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($tmpl->ciName ?? 'Global (Alle Anwendungen)') ?></td>
                            <td><code><?= e($tmpl->delimiter === "\t" ? 'Tab' : $tmpl->delimiter) ?></code></td>
                            <td>
                                <span class="badge badge-neutral"><?= e($tmpl->userMappingField->label()) ?></span>
                                <div class="text-muted" style="font-size: 0.75rem;">Spalte: <code><?= e($tmpl->userColumnName) ?></code></div>
                            </td>
                            <td>
                                <span class="badge badge-neutral"><?= e($tmpl->entitlementMappingField->label()) ?></span>
                                <div class="text-muted" style="font-size: 0.75rem;">Spalte: <code><?= e($tmpl->entitlementColumnName) ?></code></div>
                            </td>
                            <td style="text-align: right;">
                                <?php if ($canManage): ?>
                                    <form method="POST" action="/irm/actual-entitlements/templates/<?= e($tmpl->id) ?>/delete" data-confirm="Vorlage wirklich löschen?" data-confirm-title="Vorlage löschen" style="display: inline;">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <button type="submit" class="btn btn-xs btn-outline text-danger" title="Vorlage löschen">
                                            <?= svg_icon('trash') ?> Löschen
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
