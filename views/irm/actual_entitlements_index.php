<?php
/**
 * @var list<\App\Models\IrmTargetSystemSnapshot> $snapshots
 * @var list<\App\Models\IrmTargetImportTemplate> $templates
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var int|null $ciId
 */
$canManage = \App\Core\Session::hasPermission('irm.target_systems.import')
    || \App\Core\Session::hasPermission('irm.admin');
?>
<div style="margin-bottom: 1.5rem; display: flex; justify-content: space-between; align-items: center;">
    <div>
        <h1 style="margin: 0; font-size: 1.5rem; font-weight: 700;">Ist-Berechtigungen &amp; Zielsystem-Importe</h1>
        <p class="text-muted" style="margin: 0.25rem 0 0 0; font-size: 0.85rem;">
            Verwaltung von Zielsystem-Exporten (Ist-Stand) und anwendungsspezifischen Import-Vorlagen für Soll-Ist Rezertifizierungen.
        </p>
    </div>
    <div style="display: flex; gap: 0.5rem;">
        <a href="/irm/certification" class="btn btn-sm btn-outline">Rezertifizierungen</a>
        <a href="/irm/entitlements" class="btn btn-sm btn-outline">Sollkonzepte</a>
    </div>
</div>

<!-- Tabs -->
<div class="tabs" style="display: flex; gap: 0.5rem; margin-bottom: 1.25rem; border-bottom: 1px solid var(--border-color);">
    <a href="/irm/actual-entitlements" class="btn btn-sm btn-primary" style="border-bottom-left-radius: 0; border-bottom-right-radius: 0;">
        <?= svg_icon('database') ?> Ist-Stand Snapshots (<?= count($snapshots) ?>)
    </a>
    <a href="/irm/actual-entitlements/templates" class="btn btn-sm btn-outline" style="border-bottom-left-radius: 0; border-bottom-right-radius: 0;">
        <?= svg_icon('file-text') ?> Import-Vorlagen (<?= count($templates) ?>)
    </a>
</div>

<?php if ($canManage): ?>
<!-- Formular: Neuen Snapshot importieren -->
<div class="card" style="margin-bottom: 1.5rem;">
    <div class="card-header">
        <h2 style="font-size: 1.05rem; display: flex; align-items: center; gap: 0.5rem;">
            <?= svg_icon('upload') ?> Neuen Zielsystem-Ist-Stand importieren
        </h2>
        <p class="text-muted" style="margin: 0; font-size: 0.82rem;">
            Laden Sie eine CSV-Exportdatei aus der Zielanwendung (z. B. SAP, Active Directory, Jira, Salesforce) hoch.
        </p>
    </div>
    <div style="padding: 1.25rem;">
        <form method="POST" action="/irm/actual-entitlements/upload" enctype="multipart/form-data" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; align-items: end;">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group" style="margin-bottom: 0;">
                <label for="ci_id">Anwendung / CI *</label>
                <select id="ci_id" name="ci_id" class="form-control" required>
                    <option value="">-- CI auswählen --</option>
                    <?php foreach ($cis as $ci): ?>
                        <option value="<?= e($ci->id) ?>" <?= $ciId === $ci->id ? 'selected' : '' ?>>
                            <?= e($ci->name) ?> (<?= e($ci->ciNumber) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" style="margin-bottom: 0;">
                <label for="import_template_id">Import-Vorlage (Mapping)</label>
                <select id="import_template_id" name="import_template_id" class="form-control">
                    <option value="">-- Automatische Erkennung / Standard --</option>
                    <?php foreach ($templates as $tmpl): ?>
                        <option value="<?= e($tmpl->id) ?>">
                            <?= e($tmpl->name) ?> <?= $tmpl->ciName ? '(' . e($tmpl->ciName) . ')' : '(Global)' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group" style="margin-bottom: 0;">
                <label for="name">Bezeichnung des Snapshots *</label>
                <input type="text" id="name" name="name" class="form-control" placeholder="z. B. SAP Stichtagsexport Q4/2026" required>
            </div>

            <div class="form-group" style="margin-bottom: 0;">
                <label for="snapshot_date">Stichtags-Datum *</label>
                <input type="date" id="snapshot_date" name="snapshot_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
            </div>

            <div class="form-group" style="margin-bottom: 0;">
                <label for="csv_file">CSV-Datei des Zielsystems *</label>
                <input type="file" id="csv_file" name="csv_file" class="form-control" accept=".csv,text/csv,text/plain" required>
            </div>

            <div>
                <button type="submit" class="btn btn-primary" style="width: 100%;">
                    <?= svg_icon('upload') ?> Ist-Stand einlesen
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Übersicht der importierten Snapshots -->
<div class="card">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <h2>Importierte Ist-Stand Snapshots (<?= count($snapshots) ?>)</h2>
        <?php if (!empty($cis)): ?>
            <form method="GET" action="/irm/actual-entitlements" style="display: flex; gap: 0.5rem; align-items: center;">
                <select name="ci_id" class="form-control" style="width: auto; min-width: 180px; font-size: 0.85rem;" onchange="this.form.submit()">
                    <option value="">-- Alle CIs filtern --</option>
                    <?php foreach ($cis as $ci): ?>
                        <option value="<?= e($ci->id) ?>" <?= $ciId === $ci->id ? 'selected' : '' ?>><?= e($ci->name) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ($ciId !== null): ?>
                    <a href="/irm/actual-entitlements" class="btn btn-xs btn-outline">Zurücksetzen</a>
                <?php endif; ?>
            </form>
        <?php endif; ?>
    </div>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Anwendung (CI)</th>
                    <th>Bezeichnung</th>
                    <th>Stichtag</th>
                    <th>Dateiname</th>
                    <th style="text-align: right;">Datensätze</th>
                    <th style="text-align: right;">Benutzer zugeordnet</th>
                    <th style="text-align: right;">Verwaiste Konten</th>
                    <th>Importiert von</th>
                    <th style="text-align: right; min-width: 180px;">Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($snapshots)): ?>
                    <tr>
                        <td colspan="9" class="text-center text-muted" style="padding: 2rem;">
                            Noch keine Zielsystem-Snapshots vorhanden. Laden Sie oben eine CSV-Datei hoch, um einen Stichtags-Stand zu erfassen.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($snapshots as $snap): ?>
                        <tr>
                            <td>
                                <strong><?= e($snap->ciName) ?></strong>
                            </td>
                            <td>
                                <a href="/irm/actual-entitlements/<?= e($snap->id) ?>" style="font-weight: 600;">
                                    <?= e($snap->name) ?>
                                </a>
                                <?php if ($snap->templateName): ?>
                                    <div class="text-muted" style="font-size: 0.75rem;">Vorlage: <?= e($snap->templateName) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($snap->snapshotDate) ?></td>
                            <td><code class="text-mono" style="font-size: 0.75rem;"><?= e($snap->filename) ?></code></td>
                            <td style="text-align: right;"><strong><?= number_format($snap->totalRecords, 0, ',', '.') ?></strong></td>
                            <td style="text-align: right;">
                                <span class="badge badge-success"><?= $snap->matchedUsersCount ?></span>
                            </td>
                            <td style="text-align: right;">
                                <?php if ($snap->unmatchedUsersCount > 0): ?>
                                    <span class="badge badge-danger"><?= $snap->unmatchedUsersCount ?> Verwaist</span>
                                <?php else: ?>
                                    <span class="badge badge-neutral">0</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= e($snap->importedByName ?? 'System') ?>
                                <div class="text-muted" style="font-size: 0.72rem;"><?= e($snap->createdAt->format('d.m.Y H:i')) ?></div>
                            </td>
                            <td style="text-align: right;">
                                <div style="display: flex; gap: 0.35rem; justify-content: flex-end;">
                                    <a href="/irm/actual-entitlements/<?= e($snap->id) ?>" class="btn btn-xs btn-outline" title="Details ansehen">
                                        <?= svg_icon('eye') ?> Anzeigen
                                    </a>
                                    <a href="/irm/certification?ci_id=<?= e($snap->ciId) ?>&snapshot_id=<?= e($snap->id) ?>&type=soll_ist" class="btn btn-xs btn-primary" title="Soll-Ist Rezertifizierung starten">
                                        <?= svg_icon('check-circle') ?> Rezertifizieren
                                    </a>
                                    <?php if ($canManage): ?>
                                        <form method="POST" action="/irm/actual-entitlements/<?= e($snap->id) ?>/delete" data-confirm="Snapshot wirklich löschen?" data-confirm-title="Snapshot löschen" style="display: inline;">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <button type="submit" class="btn btn-xs btn-outline text-danger" title="Snapshot löschen">
                                                <?= svg_icon('trash') ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
