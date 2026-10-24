<?php
/**
 * @var list<\App\Models\ImportExportTemplate> $templates
 * @var string $activeTab
 */
?>
<div class="card">
    <div class="card-header flex-between">
        <div>
            <h2>Daten-Export</h2>
        </div>
        <div class="actions">
            <a href="/data/templates/export" class="btn btn-outline btn-sm">Export-Vorlagen verwalten</a>
        </div>
    </div>

    <div class="card-body">
        <?php require __DIR__ . '/partials/tabs.php'; ?>

        <div style="max-width:800px;">
            <p style="color:var(--text-muted);margin-bottom:1.5rem;">
                Wählen Sie eine definierte Export-Vorlage aus, um aktuelle Datensätze strukturiert als CSV oder JSON herunterzuladen.
            </p>

            <?php if (empty($templates)): ?>
                <div class="alert alert-info">
                    Es sind noch keine Export-Vorlagen eingerichtet. Bitte erstellen Sie zuerst unter <a href="/data/templates/export">Export-Vorlagen</a> eine Definition.
                </div>
            <?php else: ?>
                <form method="post" action="/data/export/download" class="form">
                    <?= \App\Core\Csrf::fields() ?>

                    <div class="form-group mb-lg">
                        <label for="template_id" style="font-weight:600;">Export-Vorlage auswählen *</label>
                        <select id="template_id" name="template_id" class="form-control" required style="max-width:550px;">
                            <option value="">– Bitte Vorlage wählen –</option>
                            <?php foreach ($templates as $tpl): ?>
                                <option value="<?= $tpl->id ?>">
                                    [<?= e($tpl->domain->label()) ?>] <?= e($tpl->name) ?> (Format: <?= e(strtoupper($tpl->format->value)) ?>, <?= count($tpl->fieldMappings) ?> Spalten)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-actions mt-lg">
                        <button type="submit" class="btn btn-primary">
                            <?= svg_icon('download', ['style' => 'width:16px;height:16px;margin-right:0.35rem;']) ?>
                            Export jetzt generieren &amp; herunterladen
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
