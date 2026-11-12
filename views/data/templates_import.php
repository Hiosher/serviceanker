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
        <h2>Datenverwaltung</h2>
        <?php if ($canManage): ?>
            <div class="action-group">
                <a href="/data/templates/create?type=import" class="btn btn-primary btn-sm">
                    <?= svg_icon('plus') ?> Neue Import-Vorlage
                </a>
            </div>
        <?php endif; ?>
    </div>

    <div class="card-body">
        <?php require __DIR__ . '/partials/tabs.php'; ?>

        <form method="get" action="/data/templates/import" class="data-filter-bar">
            <div class="form-group mb-0">
                <label for="filter_domain">Fachbereich</label>
                <select id="filter_domain" name="domain" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value="">– Alle Bereiche –</option>
                    <?php foreach ($domains as $d): ?>
                        <option value="<?= e($d->value) ?>" <?= ($selectedDomain === $d) ? 'selected' : '' ?>><?= e($d->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-actions">
                <button type="submit" class="btn btn-sm btn-secondary">Filtern</button>
                <?php if ($selectedDomain !== null): ?>
                    <a href="/data/templates/import" class="btn btn-sm btn-outline">Zurücksetzen</a>
                <?php endif; ?>
            </div>
        </form>

        <?php if (empty($templates)): ?>
            <p class="text-muted mb-0">Bisher sind keine Import-Vorlagen angelegt.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Vorlage</th>
                            <th>Bereich</th>
                            <th>Ziel-Objekt</th>
                            <th>Format</th>
                            <th>Identifikator</th>
                            <th>Spalten</th>
                            <th class="text-right">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($templates as $tpl): ?>
                            <tr>
                                <td>
                                    <strong><?= e($tpl->name) ?></strong>
                                    <?php if ($tpl->description): ?>
                                        <div><small class="text-muted"><?= e($tpl->description) ?></small></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge badge-neutral"><?= e($tpl->domain->label()) ?></span>
                                </td>
                                <td>
                                    <code><?= e($tpl->entityType) ?></code>
                                </td>
                                <td>
                                    <span class="badge badge-info"><?= e(strtoupper($tpl->format->value)) ?></span>
                                </td>
                                <td>
                                    <?= $tpl->matchingKey ? '<code>' . e($tpl->matchingKey) . '</code>' : '<span class="text-muted">–</span>' ?>
                                </td>
                                <td>
                                    <?= (int) count($tpl->fieldMappings) ?> Zuordnungen
                                </td>
                                <td class="text-right cell-nowrap">
                                    <a href="/data/import?template_id=<?= (int) $tpl->id ?>" class="btn btn-sm btn-outline" title="Mit dieser Vorlage importieren">
                                        <?= svg_icon('upload') ?> Importieren
                                    </a>
                                    <?php if ($canManage): ?>
                                        <a href="/data/templates/<?= (int) $tpl->id ?>/edit" class="btn btn-sm btn-ghost" title="Bearbeiten">
                                            <?= svg_icon('edit') ?>
                                        </a>
                                        <form method="post" action="/data/templates/<?= (int) $tpl->id ?>/delete" class="inline-form" data-confirm="Möchtest du diese Vorlage wirklich löschen?" data-confirm-title="Vorlage löschen">
                                            <?= \App\Core\Csrf::fields() ?>
                                            <button type="submit" class="btn btn-sm btn-ghost text-danger" title="Löschen">
                                                <?= svg_icon('trash') ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
