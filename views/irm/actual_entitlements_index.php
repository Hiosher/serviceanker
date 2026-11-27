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
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <nav class="data-tabs-nav mb-0" aria-label="Zielsystem-Importe">
            <a href="/irm/actual-entitlements" class="data-tab-link active">
                <?= svg_icon('database') ?> Ist-Stand-Aufnahmen (Snapshots) (<?= (int) count($snapshots) ?>)
            </a>
            <a href="/irm/actual-entitlements/templates" class="data-tab-link">
                <?= svg_icon('file-text') ?> Import-Vorlagen (<?= (int) count($templates) ?>)
            </a>
        </nav>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/irm/certification" class="btn btn-sm btn-outline">Rezertifizierungen</a>
        <a href="/irm/entitlements" class="btn btn-sm btn-outline">Sollkonzepte</a>
    </div>
</div>

<?php if ($canManage): ?>
<div class="card mb-lg">
    <div class="card-header">
        <h2 class="irm-heading-icon">
            <?= svg_icon('upload') ?> Neuen Zielsystem-Ist-Stand importieren
        </h2>
    </div>
    <div class="card-body">
        <form method="POST" action="/irm/actual-entitlements/upload" enctype="multipart/form-data" class="irm-upload-grid">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="form-group mb-0">
                <label for="ci_id">Anwendung / System (CI) *</label>
                <select id="ci_id" name="ci_id" class="form-control" required>
                    <option value="">-- System (CI) auswählen --</option>
                    <?php foreach ($cis as $ci): ?>
                        <option value="<?= (int) $ci->id ?>" <?= $ciId === $ci->id ? 'selected' : '' ?>>
                            <?= e($ci->name) ?> (<?= e($ci->ciNumber) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-0">
                <label for="import_template_id">Import-Vorlage (Spaltenzuordnung)</label>
                <select id="import_template_id" name="import_template_id" class="form-control">
                    <option value="">-- Automatische Erkennung / Standard --</option>
                    <?php foreach ($templates as $tmpl): ?>
                        <option value="<?= (int) $tmpl->id ?>">
                            <?= e($tmpl->name) ?> <?= $tmpl->ciName ? '(' . e($tmpl->ciName) . ')' : '(Global)' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-0">
                <label for="name">Bezeichnung der Aufnahme (Snapshot) *</label>
                <input type="text" id="name" name="name" class="form-control" placeholder="z. B. SAP Stichtagsexport Q4/2026" required>
            </div>

            <div class="form-group mb-0">
                <label for="snapshot_date">Stichtags-Datum *</label>
                <input type="date" id="snapshot_date" name="snapshot_date" class="form-control" value="<?= e(date('Y-m-d')) ?>" required>
            </div>

            <div class="form-group mb-0">
                <label for="csv_file">CSV-Datei des Zielsystems *</label>
                <input type="file" id="csv_file" name="csv_file" class="form-control" accept=".csv,text/csv,text/plain" required>
            </div>

            <div>
                <button type="submit" class="btn btn-primary irm-btn-block">
                    <?= svg_icon('upload') ?> Ist-Stand einlesen
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header flex-between">
        <h2>Importierte Ist-Stand-Aufnahmen (Snapshots) (<?= (int) count($snapshots) ?>)</h2>
        <?php if (!empty($cis)): ?>
            <form method="GET" action="/irm/actual-entitlements" class="irm-filter-inline">
                <select name="ci_id" class="form-control irm-select-compact" data-submit-on-change="true">
                    <option value="">-- Alle Systeme (CIs) filtern --</option>
                    <?php foreach ($cis as $ci): ?>
                        <option value="<?= (int) $ci->id ?>" <?= $ciId === $ci->id ? 'selected' : '' ?>><?= e($ci->name) ?></option>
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
                    <th>Anwendung / System (CI)</th>
                    <th>Bezeichnung</th>
                    <th>Stichtag</th>
                    <th>Dateiname</th>
                    <th class="text-right">Datensätze</th>
                    <th class="text-right">Benutzer zugeordnet</th>
                    <th class="text-right">Verwaiste Konten</th>
                    <th>Importiert von</th>
                    <th class="irm-col-actions">Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($snapshots)): ?>
                    <tr>
                        <td colspan="9" class="empty-cell">
                            Noch keine Zielsystem-Aufnahmen vorhanden. Lade oben eine CSV-Datei hoch, um einen Stichtags-Stand zu erfassen.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($snapshots as $snap): ?>
                        <tr>
                            <td>
                                <strong><?= e($snap->ciName) ?></strong>
                            </td>
                            <td>
                                <a href="/irm/actual-entitlements/<?= (int) $snap->id ?>" class="irm-link-strong">
                                    <?= e($snap->name) ?>
                                </a>
                                <?php if ($snap->templateName): ?>
                                    <div class="text-muted irm-subtext">Vorlage: <?= e($snap->templateName) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($snap->snapshotDate) ?></td>
                            <td><code class="text-mono irm-code-sm"><?= e($snap->filename) ?></code></td>
                            <td class="text-right"><strong><?= e(number_format($snap->totalRecords, 0, ',', '.')) ?></strong></td>
                            <td class="text-right">
                                <span class="badge badge-success"><?= (int) $snap->matchedUsersCount ?></span>
                            </td>
                            <td class="text-right">
                                <?php if ($snap->unmatchedUsersCount > 0): ?>
                                    <span class="badge badge-danger"><?= (int) $snap->unmatchedUsersCount ?> Verwaist</span>
                                <?php else: ?>
                                    <span class="badge badge-neutral">0</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= e($snap->importedByName ?? 'System') ?>
                                <div class="text-muted irm-subtext-xs"><?= e($snap->createdAt->format('d.m.Y H:i')) ?></div>
                            </td>
                            <td class="text-right">
                                <div class="action-group">
                                    <a href="/irm/actual-entitlements/<?= (int) $snap->id ?>" class="btn btn-xs btn-outline" title="Details ansehen">
                                        <?= svg_icon('eye') ?> Anzeigen
                                    </a>
                                    <a href="/irm/certification?ci_id=<?= (int) $snap->ciId ?>&amp;snapshot_id=<?= (int) $snap->id ?>&amp;type=soll_ist" class="btn btn-xs btn-secondary" title="Soll-Ist-Rezertifizierung starten">
                                        <?= svg_icon('check-circle') ?> Rezertifizieren
                                    </a>
                                    <?php if ($canManage): ?>
                                        <form method="POST" action="/irm/actual-entitlements/<?= (int) $snap->id ?>/delete" data-confirm="Möchtest du diese Aufnahme wirklich löschen?" data-confirm-title="Aufnahme löschen" data-confirm-type="danger" data-confirm-btn="Löschen" class="inline-form">
                                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                            <button type="submit" class="btn btn-xs btn-outline text-danger" title="Aufnahme löschen">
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
