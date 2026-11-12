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
$pageTitle = $isEdit
    ? 'Vorlage bearbeiten: ' . $template->name
    : 'Neue ' . ($type === ImportExportType::IMPORT ? 'Import' : 'Export') . '-Vorlage';

$existingMappings = $template?->fieldMappings ?? [];
if (empty($existingMappings)) {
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

$fieldOptionsData = [];
foreach ($fields as $fKey => $fMeta) {
    $fieldOptionsData[] = [
        'key' => (string) $fKey,
        'label' => (string) $fMeta['label'],
        'required' => !empty($fMeta['required']),
    ];
}
$fieldOptionsJson = json_encode($fieldOptionsData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
?>
<div class="card">
    <div class="card-header flex-between">
        <h2><?= e($pageTitle) ?></h2>
        <div class="action-group">
            <a href="<?= $type === ImportExportType::IMPORT ? '/data/templates/import' : '/data/templates/export' ?>" class="btn btn-outline btn-sm">
                <?= svg_icon('arrow-left') ?> Zurück zur Übersicht
            </a>
        </div>
    </div>

    <div class="card-body">
        <?php require __DIR__ . '/partials/tabs.php'; ?>

        <form method="post" action="/data/templates" class="form-stack" id="template-form">
            <?= \App\Core\Csrf::fields() ?>
            <?php if ($isEdit): ?>
                <input type="hidden" name="id" value="<?= (int) $template->id ?>">
            <?php endif; ?>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="name">Vorlagenname *</label>
                    <input type="text" id="name" name="name" class="form-control" value="<?= e($template?->name ?? '') ?>" required placeholder="z. B. Inventar Hardware-Import (Lansweeper)">
                </div>

                <div class="form-group mb-0">
                    <label for="type">Vorlagentyp *</label>
                    <select id="type" name="type" class="form-control" <?= $isEdit ? 'disabled' : '' ?>>
                        <option value="import" <?= ($type === ImportExportType::IMPORT) ? 'selected' : '' ?>>Import-Vorlage</option>
                        <option value="export" <?= ($type === ImportExportType::EXPORT) ? 'selected' : '' ?>>Export-Vorlage</option>
                    </select>
                    <?php if ($isEdit): ?>
                        <input type="hidden" name="type" value="<?= e($type->value) ?>">
                    <?php endif; ?>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="domain">Fachbereich *</label>
                    <select id="domain"
                            name="domain"
                            class="form-control"
                            data-create-domain-url="/data/templates/create?type=<?= e($type->value) ?>&amp;domain="
                            <?= $isEdit ? 'disabled' : '' ?>>
                        <?php foreach ($domains as $d): ?>
                            <option value="<?= e($d->value) ?>" <?= ($domain === $d) ? 'selected' : '' ?>><?= e($d->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($isEdit): ?>
                        <input type="hidden" name="domain" value="<?= e($domain->value) ?>">
                    <?php endif; ?>
                </div>

                <div class="form-group mb-0">
                    <label for="entity_type">Ziel-Objekt *</label>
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

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="format">Dateiformat *</label>
                    <select id="format" name="format" class="form-control">
                        <?php foreach ($formats as $fmt): ?>
                            <option value="<?= e($fmt->value) ?>" <?= (($template?->format ?? ExportFormat::CSV) === $fmt) ? 'selected' : '' ?>>
                                <?= e($fmt->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-0">
                    <label for="matching_key">Eindeutiger Identifikator (Abgleichschlüssel für Aktualisierungen)</label>
                    <select id="matching_key" name="matching_key" class="form-control">
                        <option value="">– Kein Identifikator (nur Neuanlage) –</option>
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

            <div class="form-group mb-0">
                <label for="description">Beschreibung</label>
                <input type="text" id="description" name="description" class="form-control" value="<?= e($template?->description ?? '') ?>" placeholder="Optionale Hinweise zur Vorlage">
            </div>

            <hr class="section-divider">

            <div class="flex-between">
                <h3 class="mt-0 mb-0">Spalten-Zuordnung</h3>
                <button type="button" class="btn btn-outline btn-sm" id="btn-add-mapping">
                    <?= svg_icon('plus') ?> Zeile hinzufügen
                </button>
            </div>

            <div class="table-responsive">
                <table class="table table-hover mapping-table mb-0"
                       id="mapping-table"
                       data-field-options="<?= e((string) $fieldOptionsJson) ?>"
                       data-next-index="<?= (int) count($existingMappings) ?>">
                    <thead>
                        <tr>
                            <th>Dateispalte (Kopfzeile) *</th>
                            <th>System-Attribut (Zielfeld) *</th>
                            <th>Standardwert (Ersatzwert)</th>
                            <th class="text-center">Pflicht</th>
                            <th class="text-right"></th>
                        </tr>
                    </thead>
                    <tbody id="mapping-tbody">
                        <?php foreach ($existingMappings as $index => $mapping): ?>
                            <tr class="mapping-row">
                                <td>
                                    <input type="text" name="mappings[<?= (int) $index ?>][source_column]" class="form-control form-control-sm" value="<?= e($mapping->sourceColumn) ?>" required placeholder="z. B. Seriennummer">
                                </td>
                                <td>
                                    <select name="mappings[<?= (int) $index ?>][target_field]" class="form-control form-control-sm" required>
                                        <?php foreach ($fields as $fKey => $fMeta): ?>
                                            <option value="<?= e($fKey) ?>" <?= ($mapping->targetField === $fKey) ? 'selected' : '' ?>>
                                                <?= e($fMeta['label']) ?> (<?= e($fKey) ?>)<?= !empty($fMeta['required']) ? ' *' : '' ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td>
                                    <input type="text" name="mappings[<?= (int) $index ?>][default_value]" class="form-control form-control-sm" value="<?= e($mapping->defaultValue ?? '') ?>" placeholder="Optional">
                                </td>
                                <td class="text-center">
                                    <input type="checkbox" name="mappings[<?= (int) $index ?>][is_required]" value="1" <?= $mapping->isRequired ? 'checked' : '' ?>>
                                </td>
                                <td class="text-right">
                                    <button type="button" class="btn btn-sm btn-ghost text-danger btn-remove-mapping" title="Entfernen">
                                        <?= svg_icon('x') ?>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="form-actions-end">
                <a href="<?= $type === ImportExportType::IMPORT ? '/data/templates/import' : '/data/templates/export' ?>" class="btn btn-outline">
                    Abbrechen
                </a>
                <button type="submit" class="btn btn-primary">
                    <?= svg_icon('check') ?> Vorlage speichern
                </button>
            </div>
        </form>
    </div>
</div>
