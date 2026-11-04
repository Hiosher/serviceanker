<?php
/**
 * @var list<\App\Models\ImportExportTemplate> $templates
 * @var \App\Enums\ImportExportDomain|null $selectedDomain
 * @var list<\App\Enums\ImportExportDomain> $domains
 * @var string $activeTab
 */
$canManage = \App\Core\Session::hasPermission('data.templates.manage')
    && \App\Core\Session::get('role_slug') !== 'revisor';
?>
<div class="card">
    <div class="card-header flex-between">
        <div>
            <h2>Datenverwaltung</h2>
        </div>
        <?php if ($canManage): ?>
            <div class="actions">
                <a href="/data/templates/create?type=export" class="btn btn-primary btn-sm">
                    <?= svg_icon('plus', ['style' => 'width:14px;height:14px;margin-right:0.3rem;']) ?> Neue Export-Vorlage
                </a>
            </div>
        <?php endif; ?>
    </div>

    <div class="card-body">
        <?php require __DIR__ . '/partials/tabs.php'; ?>

        <!-- Filterleiste -->
        <form method="get" action="/data/templates/export" class="filter-bar mb-lg" style="display:flex;gap:0.75rem;align-items:flex-end;flex-wrap:wrap;background:var(--bg-subtle,#f8fafc);padding:0.75rem 1rem;border-radius:var(--radius-md,6px);border:1px solid var(--border-color,#e2e8f0);margin-bottom:1.5rem;">
            <div class="form-group mb-0" style="min-width:200px;">
                <label for="filter_domain" style="font-size:0.85rem;font-weight:600;">Fachbereich</label>
                <select id="filter_domain" name="domain" class="form-control form-control-sm">
                    <option value="">– Alle Bereiche –</option>
                    <?php foreach ($domains as $d): ?>
                        <option value="<?= e($d->value) ?>" <?= ($selectedDomain === $d) ? 'selected' : '' ?>><?= e($d->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-actions mb-0">
                <button type="submit" class="btn btn-sm btn-outline">Filtern</button>
                <?php if ($selectedDomain !== null): ?>
                    <a href="/data/templates/export" class="btn btn-sm btn-ghost">Zurücksetzen</a>
                <?php endif; ?>
            </div>
        </form>

        <?php if (empty($templates)): ?>
            <div class="alert alert-info" style="display:flex;align-items:center;gap:0.75rem;">
                <?= svg_icon('info', ['style' => 'width:18px;height:18px;flex-shrink:0;']) ?>
                <div>
                    Bisher sind keine Export-Vorlagen hinterlegt. Erstellen Sie eine Vorlage, um Datenfelder standardisiert in CSV oder JSON zu exportieren.
                </div>
            </div>
        <?php else: ?>
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Vorlage</th>
                        <th>Bereich</th>
                        <th>Quell-Objekt</th>
                        <th>Format</th>
                        <th>Exportierte Spalten</th>
                        <th style="text-align:right;">Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($templates as $tpl): ?>
                        <tr>
                            <td>
                                <strong><?= e($tpl->name) ?></strong>
                                <?php if ($tpl->description): ?>
                                    <div style="font-size:0.8rem;color:var(--text-muted);"><?= e($tpl->description) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge badge-secondary"><?= e($tpl->domain->label()) ?></span>
                            </td>
                            <td>
                                <code><?= e($tpl->entityType) ?></code>
                            </td>
                            <td>
                                <span class="badge"><?= e(strtoupper($tpl->format->value)) ?></span>
                            </td>
                            <td>
                                <?= count($tpl->fieldMappings) ?> Spalten
                            </td>
                            <td style="text-align:right;white-space:nowrap;">
                                <form method="post" action="/data/export/download" style="display:inline;">
                                    <?= \App\Core\Csrf::fields() ?>
                                    <input type="hidden" name="template_id" value="<?= $tpl->id ?>">
                                    <button type="submit" class="btn btn-sm btn-outline" title="Export jetzt herunterladen">
                                        <?= svg_icon('download', ['style' => 'width:14px;height:14px;margin-right:0.25rem;']) ?> Herunterladen
                                    </button>
                                </form>
                                <?php if ($canManage): ?>
                                    <a href="/data/templates/<?= $tpl->id ?>/edit" class="btn btn-sm btn-ghost" title="Bearbeiten">
                                        <?= svg_icon('edit', ['style' => 'width:14px;height:14px;']) ?>
                                    </a>
                                    <form method="post" action="/data/templates/<?= $tpl->id ?>/delete" style="display:inline;" data-confirm="Möchten Sie diese Vorlage wirklich löschen?" data-confirm-title="Vorlage löschen">
                                        <?= \App\Core\Csrf::fields() ?>
                                        <button type="submit" class="btn btn-sm btn-ghost text-danger" title="Löschen">
                                            <?= svg_icon('trash', ['style' => 'width:14px;height:14px;']) ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>
