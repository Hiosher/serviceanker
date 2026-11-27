<?php
/**
 * @var list<\App\Models\IrmTargetImportTemplate> $templates
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var int|null $ciId
 */
$canManage = \App\Core\Session::hasPermission('irm.target_systems.import')
    || \App\Core\Session::hasPermission('irm.admin');
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <nav class="data-tabs-nav mb-0" aria-label="Zielsystem-Importe">
            <a href="/irm/actual-entitlements" class="data-tab-link">
                <?= svg_icon('database') ?> Ist-Stand-Aufnahmen (Snapshots)
            </a>
            <a href="/irm/actual-entitlements/templates" class="data-tab-link active">
                <?= svg_icon('file-text') ?> Import-Vorlagen (<?= (int) count($templates) ?>)
            </a>
        </nav>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/irm/actual-entitlements" class="btn btn-sm btn-outline">
            <?= svg_icon('arrow-left') ?> Zu den Aufnahmen (Snapshots)
        </a>
    </div>
</div>

<?php if ($canManage): ?>
<div class="card mb-lg">
    <div class="card-header">
        <h2 class="irm-heading-icon">
            <?= svg_icon('plus') ?> Neue Zielsystem-Import-Vorlage anlegen
        </h2>
    </div>
    <div class="card-body">
        <form method="POST" action="/irm/actual-entitlements/templates">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="irm-template-grid-3">
                <div class="form-group mb-0">
                    <label for="name">Name der Vorlage *</label>
                    <input type="text" id="name" name="name" class="form-control" placeholder="z. B. Active Directory Gruppen-Export" required>
                </div>

                <div class="form-group mb-0">
                    <label for="ci_id">Anwendung / System (CI) (optional)</label>
                    <select id="ci_id" name="ci_id" class="form-control">
                        <option value="">-- Global / für alle Systeme (CIs) nutzbar --</option>
                        <?php foreach ($cis as $ci): ?>
                            <option value="<?= (int) $ci->id ?>"><?= e($ci->name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-0">
                    <label for="delimiter">CSV-Trennzeichen</label>
                    <select id="delimiter" name="delimiter" class="form-control">
                        <option value=";">Semikolon ( ; )</option>
                        <option value=",">Komma ( , )</option>
                        <option value="&#9;">Tabulator</option>
                    </select>
                </div>
            </div>

            <div class="irm-mapping-panel">
                <div>
                    <h3 class="irm-mapping-col-title">Benutzer-Zuordnung</h3>
                    <div class="form-group">
                        <label for="user_mapping_field">Identifikator in ServiceAnker</label>
                        <select id="user_mapping_field" name="user_mapping_field" class="form-control">
                            <?php foreach (\App\Enums\IrmUserMappingField::cases() as $f): ?>
                                <option value="<?= e($f->value) ?>"><?= e($f->label()) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group mb-0">
                        <label for="user_column_name">Spaltenname in der Datei *</label>
                        <input type="text" id="user_column_name" name="user_column_name" class="form-control" value="email" placeholder="z. B. Mail, UserPrincipalName, Username" required>
                    </div>
                </div>

                <div>
                    <h3 class="irm-mapping-col-title">Berechtigungs-Zuordnung</h3>
                    <div class="form-group">
                        <label for="entitlement_mapping_field">Identifikator am System (CI)</label>
                        <select id="entitlement_mapping_field" name="entitlement_mapping_field" class="form-control">
                            <?php foreach (\App\Enums\IrmEntitlementMappingField::cases() as $f): ?>
                                <option value="<?= e($f->value) ?>"><?= e($f->label()) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group mb-0">
                        <label for="entitlement_column_name">Spaltenname in der Datei *</label>
                        <input type="text" id="entitlement_column_name" name="entitlement_column_name" class="form-control" value="entitlement" placeholder="z. B. RoleName, MemberOf, Berechtigung" required>
                    </div>
                </div>
            </div>

            <div class="irm-template-grid-3">
                <div class="form-group mb-0">
                    <label for="account_name_column">Spalte Anzeigename (optional)</label>
                    <input type="text" id="account_name_column" name="account_name_column" class="form-control" placeholder="z. B. DisplayName">
                </div>
                <div class="form-group mb-0">
                    <label for="account_status_column">Spalte Kontostatus (optional)</label>
                    <input type="text" id="account_status_column" name="account_status_column" class="form-control" placeholder="z. B. AccountStatus">
                </div>
                <div class="form-group mb-0">
                    <label for="valid_until_column">Spalte Gültig bis (optional)</label>
                    <input type="text" id="valid_until_column" name="valid_until_column" class="form-control" placeholder="z. B. ExpirationDate">
                </div>
            </div>

            <div class="form-actions-end">
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('save') ?> Vorlage speichern
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h2>Vorhandene Zielsystem-Import-Vorlagen (<?= (int) count($templates) ?>)</h2>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Vorlagen-Name</th>
                    <th>Zugeordnete Anwendung</th>
                    <th>Trennzeichen</th>
                    <th>Benutzer-Zuordnung</th>
                    <th>Berechtigungs-Zuordnung</th>
                    <th class="text-right">Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($templates)): ?>
                    <tr>
                        <td colspan="6" class="empty-cell">
                            Noch keine spezifischen Import-Vorlagen definiert.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($templates as $tmpl): ?>
                        <tr>
                            <td>
                                <strong><?= e($tmpl->name) ?></strong>
                                <?php if ($tmpl->description): ?>
                                    <div class="text-muted irm-subtext"><?= e($tmpl->description) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($tmpl->ciName ?? 'Global (Alle Anwendungen)') ?></td>
                            <td><code class="text-mono"><?= e($tmpl->delimiter === "\t" ? 'Tab' : $tmpl->delimiter) ?></code></td>
                            <td>
                                <span class="badge badge-neutral"><?= e($tmpl->userMappingField->label()) ?></span>
                                <div class="text-muted irm-subtext">Spalte: <code class="text-mono"><?= e($tmpl->userColumnName) ?></code></div>
                            </td>
                            <td>
                                <span class="badge badge-neutral"><?= e($tmpl->entitlementMappingField->label()) ?></span>
                                <div class="text-muted irm-subtext">Spalte: <code class="text-mono"><?= e($tmpl->entitlementColumnName) ?></code></div>
                            </td>
                            <td class="text-right">
                                <?php if ($canManage): ?>
                                    <form method="POST" action="/irm/actual-entitlements/templates/<?= (int) $tmpl->id ?>/delete" data-confirm="Möchtest du diese Vorlage wirklich löschen?" data-confirm-title="Vorlage löschen" data-confirm-type="danger" data-confirm-btn="Löschen" class="inline-form">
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
