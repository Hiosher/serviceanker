<?php
use App\Enums\ExportFormat;
use App\Enums\ImportExportDomain;
use App\Enums\ImportExportType;
use App\Models\ImportExportTemplate;

/**
 * @var ImportExportTemplate|null $template
 * @var ImportExportType $type
 * @var ImportExportDomain $domain
 * @var list<ImportExportDomain> $domains
 * @var array<string, string> $entities
 * @var string $selectedEntity
 * @var array<string, array{label: string, type: string, required: bool, is_identifier?: bool, options?: array}> $fields
 * @var list<ExportFormat> $formats
 * @var string $activeTab
 */

$isEdit = $template !== null;
$pageTitle = $isEdit ? "Vorlage bearbeiten: " . $template->name : "Neue " . ($type === ImportExportType::IMPORT ? "Import" : "Export") . "-Vorlage";
?>
<div class="card">
    <div class="card-header flex-between">
        <div>
            <h2><?= e($pageTitle) ?></h2>
        </div>
        <div class="actions">
            <a href="<?= $type === ImportExportType::IMPORT ? '/data/templates/import' : '/data/templates/export' ?>" class="btn btn-outline btn-sm">
                &larr; Zurück zur Übersicht
            </a>
        </div>
    </div>

    <div class="card-body">
        <?php require __DIR__ . '/partials/tabs.php'; ?>

        <form method="post" action="/data/templates" class="form" id="template-form">
            <?= \App\Core\Csrf::fields() ?>
            <?php if ($isEdit): ?>
                <input type="hidden" name="id" value="<?= $template->id ?>">
            <?php endif; ?>

            <div class="grid-two-col" style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem;margin-bottom:1.5rem;">
                <div class="form-group mb-0">
                    <label for="name" style="font-weight:600;">Vorlagenname *</label>
                    <input type="text" id="name" name="name" class="form-control" value="<?= e($template?->name ?? '') ?>" required placeholder="z. B. CMDB Hardware-Import (Lansweeper)">
                </div>

                <div class="form-group mb-0">
                    <label for="type" style="font-weight:600;">Vorlagentyp *</label>
                    <select id="type" name="type" class="form-control" <?= $isEdit ? 'disabled' : '' ?>>
                        <option value="import" <?= ($type === ImportExportType::IMPORT) ? 'selected' : '' ?>>Import-Vorlage</option>
                        <option value="export" <?= ($type === ImportExportType::EXPORT) ? 'selected' : '' ?>>Export-Vorlage</option>
                    </select>
                    <?php if ($isEdit): ?>
                        <input type="hidden" name="type" value="<?= e($type->value) ?>">
                    <?php endif; ?>
                </div>
            </div>

            <div class="grid-two-col" style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem;margin-bottom:1.5rem;">
                <div class="form-group mb-0">
                    <label for="domain" style="font-weight:600;">Fachbereich *</label>
                    <select id="domain" name="domain" class="form-control" onchange="window.location.href='/data/templates/create?type=<?= e($type->value) ?>&domain=' + this.value;" <?= $isEdit ? 'disabled' : '' ?>>
                        <?php foreach ($domains as $d): ?>
                            <option value="<?= e($d->value) ?>" <?= ($domain === $d) ? 'selected' : '' ?>><?= e($d->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($isEdit): ?>
                        <input type="hidden" name="domain" value="<?= e($domain->value) ?>">
                    <?php endif; ?>
                </div>

                <div class="form-group mb-0">
                    <label for="entity_type" style="font-weight:600;">Ziel-Objekt / Entität *</label>
                    <select id="entity_type" name="entity_type" class="form-control" required <?= $isEdit ? 'disabled' : '' ?>>
                        <?php foreach ($entities as $entKey => $entLabel): ?>
                            <option value="<?= e($entKey) ?>" <?= ($selectedEntity === $entKey) ? 'selected' : '' ?>><?= e($entLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($isEdit): ?>
                        <input type="hidden" name="entity_type" value="<?= e($template->entityType) ?>">
                    <?php endif; ?>
                </div>
            </div>

            <div class="grid-two-col" style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem;margin-bottom:1.5rem;">
                <div class="form-group mb-0">
                    <label for="format" style="font-weight:600;">Dateiformat *</label>
                    <select id="format" name="format" class="form-control">
                        <?php foreach ($formats as $fmt): ?>
                            <option value="<?= e($fmt->value) ?>" <?= (($template?->format ?? ExportFormat::CSV) === $fmt) ? 'selected' : '' ?>>
                                <?= e($fmt->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-0">
                    <label for="matching_key" style="font-weight:600;">Eindeutiger Identifikator (Matching-Key für Updates)</label>
                    <select id="matching_key" name="matching_key" class="form-control">
                        <option value="">– Kein Identifikator (nur Insert) –</option>
                        <?php foreach ($fields as $fKey => $fMeta): ?>
                            <?php if (!empty($fMeta['is_identifier'])): ?>
                                <option value="<?= e($fKey) ?>" <?= (($template?->matchingKey ?? '') === $fKey) ? 'selected' : '' ?>>
                                    <?= e($fMeta['label']) ?> (<?= e($fKey) ?>)
                                </option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group mb-lg">
                <label for="description" style="font-weight:600;">Beschreibung</label>
                <input type="text" id="description" name="description" class="form-control" value="<?= e($template?->description ?? '') ?>" placeholder="Optionale Hinweise zur Nutzung dieser Vorlage">
            </div>

            <hr style="border:0;border-top:1px solid var(--border-color,#e2e8f0);margin:2rem 0 1.5rem;">

            <!-- SPALTEN-MAPPING -->
            <div class="flex-between mb-md" style="align-items:center;">
                <div>
                    <h3 style="margin:0 0 0.25rem;">Spalten-Zuordnung (Mapping)</h3>
                    <div style="font-size:0.85rem;color:var(--text-muted);">
                        Definieren Sie, wie die Spalten der Datei den Attributen des Systems entsprechen.
                    </div>
                </div>
                <button type="button" class="btn btn-outline btn-sm" id="btn-add-mapping">
                    <?= svg_icon('plus', ['style' => 'width:14px;height:14px;margin-right:0.25rem;']) ?> Zeile hinzufügen
                </button>
            </div>

            <table class="table table-hover" id="mapping-table" style="background:#fff;border:1px solid var(--border-color,#e2e8f0);border-radius:6px;">
                <thead>
                    <tr>
                        <th style="width:30%;">Dateispalte (Kopfzeile) *</th>
                        <th style="width:35%;">System-Attribut (Zielfeld) *</th>
                        <th style="width:20%;">Standardwert (Fallback)</th>
                        <th style="width:10%;text-align:center;">Pflicht</th>
                        <th style="width:5%;text-align:right;"></th>
                    </tr>
                </thead>
                <tbody id="mapping-tbody">
                    <?php
                    $existingMappings = $template?->fieldMappings ?? [];
                    if (empty($existingMappings)) {
                        // Vorbelegen mit den Pflichtfeldern
                        $idx = 0;
                        foreach ($fields as $fKey => $fMeta) {
                            if (!empty($fMeta['required']) || !empty($fMeta['is_identifier'])) {
                                $existingMappings[] = new \App\DTOs\FieldMappingItemDto(
                                    sourceColumn: $fMeta['label'],
                                    targetField: $fKey,
                                    defaultValue: null,
                                    isRequired: !empty($fMeta['required']),
                                    isIdentifier: !empty($fMeta['is_identifier'])
                                );
                            }
                        }
                    }
                    ?>

                    <?php foreach ($existingMappings as $index => $mapping): ?>
                        <tr class="mapping-row">
                            <td>
                                <input type="text" name="mappings[<?= $index ?>][source_column]" class="form-control form-control-sm" value="<?= e($mapping->sourceColumn) ?>" required placeholder="z. B. Seriennummer">
                            </td>
                            <td>
                                <select name="mappings[<?= $index ?>][target_field]" class="form-control form-control-sm" required>
                                    <?php foreach ($fields as $fKey => $fMeta): ?>
                                        <option value="<?= e($fKey) ?>" <?= ($mapping->targetField === $fKey) ? 'selected' : '' ?>>
                                            <?= e($fMeta['label']) ?> (<?= e($fKey) ?>)<?= !empty($fMeta['required']) ? ' *' : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td>
                                <input type="text" name="mappings[<?= $index ?>][default_value]" class="form-control form-control-sm" value="<?= e($mapping->defaultValue ?? '') ?>" placeholder="Optional">
                            </td>
                            <td style="text-align:center;">
                                <input type="checkbox" name="mappings[<?= $index ?>][is_required]" value="1" <?= $mapping->isRequired ? 'checked' : '' ?>>
                            </td>
                            <td style="text-align:right;">
                                <button type="button" class="btn btn-sm btn-ghost text-danger btn-remove-mapping" title="Entfernen">
                                    <?= svg_icon('x', ['style' => 'width:14px;height:14px;']) ?>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="form-actions mt-lg" style="margin-top:2rem;display:flex;gap:1rem;">
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check', ['style' => 'width:16px;height:16px;margin-right:0.35rem;']) ?> Vorlage speichern
                </button>
                <a href="<?= $type === ImportExportType::IMPORT ? '/data/templates/import' : '/data/templates/export' ?>" class="btn btn-ghost">
                    Abbrechen
                </a>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    let rowIndex = <?= count($existingMappings) ?>;
    const tbody = document.getElementById('mapping-tbody');
    const addBtn = document.getElementById('btn-add-mapping');

    const fieldsOptions = `<?php
        $optionsHtml = '';
        foreach ($fields as $fKey => $fMeta) {
            $req = !empty($fMeta['required']) ? ' *' : '';
            $optionsHtml .= '<option value="' . e($fKey) . '">' . e($fMeta['label']) . ' (' . e($fKey) . ')' . $req . '</option>';
        }
        echo $optionsHtml;
    ?>`;

    addBtn.addEventListener('click', function() {
        rowIndex++;
        const tr = document.createElement('tr');
        tr.className = 'mapping-row';
        tr.innerHTML = `
            <td>
                <input type="text" name="mappings[${rowIndex}][source_column]" class="form-control form-control-sm" required placeholder="Spaltenname in Datei">
            </td>
            <td>
                <select name="mappings[${rowIndex}][target_field]" class="form-control form-control-sm" required>
                    ${fieldsOptions}
                </select>
            </td>
            <td>
                <input type="text" name="mappings[${rowIndex}][default_value]" class="form-control form-control-sm" placeholder="Optional">
            </td>
            <td style="text-align:center;">
                <input type="checkbox" name="mappings[${rowIndex}][is_required]" value="1">
            </td>
            <td style="text-align:right;">
                <button type="button" class="btn btn-sm btn-ghost text-danger btn-remove-mapping" title="Entfernen">
                    <?= svg_icon('x', ['style' => 'width:14px;height:14px;']) ?>
                </button>
            </td>
        `;
        tbody.appendChild(tr);
    });

    tbody.addEventListener('click', function(e) {
        const removeBtn = e.target.closest('.btn-remove-mapping');
        if (removeBtn) {
            const tr = removeBtn.closest('tr');
            if (tbody.querySelectorAll('tr').length > 1) {
                tr.remove();
            } else {
                if (window.ServiceAnker?.toast?.warning) {
                    window.ServiceAnker.toast.warning('Mindestens eine Zuordnungszeile muss bestehen bleiben.');
                } else {
                    alert('Mindestens eine Zuordnungszeile muss bestehen bleiben.');
                }
            }
        }
    });
});
</script>
