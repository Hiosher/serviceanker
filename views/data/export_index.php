<?php
/**
 * @var list<\App\Models\ImportExportTemplate> $templates
 * @var string $activeTab
 */
?>
<div class="card">
    <div class="card-header flex-between">
        <h2>Daten-Export</h2>
        <div class="action-group">
            <a href="/data/templates/export" class="btn btn-outline btn-sm">Export-Vorlagen verwalten</a>
        </div>
    </div>

    <div class="card-body">
        <?php require __DIR__ . '/partials/tabs.php'; ?>

        <?php if (empty($templates)): ?>
            <p class="text-muted mb-0">
                Es sind noch keine Export-Vorlagen eingerichtet. Erstelle zuerst unter <a href="/data/templates/export">Export-Vorlagen</a> eine Definition.
            </p>
        <?php else: ?>
            <form method="post" action="/data/export/download" class="form-stack">
                <?= \App\Core\Csrf::fields() ?>

                <div class="form-group">
                    <label for="template_id">Export-Vorlage auswählen *</label>
                    <select id="template_id" name="template_id" class="form-control" required>
                        <option value="">– Bitte Vorlage wählen –</option>
                        <?php foreach ($templates as $tpl): ?>
                            <option value="<?= (int) $tpl->id ?>">
                                [<?= e($tpl->domain->label()) ?>] <?= e($tpl->name) ?> (Format: <?= e(strtoupper($tpl->format->value)) ?>, <?= (int) count($tpl->fieldMappings) ?> Spalten)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-actions-end">
                    <button type="submit" class="btn btn-primary">
                        <?= svg_icon('download') ?>
                        Export generieren &amp; herunterladen
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>
