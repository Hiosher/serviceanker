<?php
declare(strict_types=1);

/**
 * @var string|null $pageTitle
 * @var \App\Enums\CiType $ciType
 * @var \App\Models\CmdbTypeTemplate $template
 * @var list<\App\Enums\CustomFieldType> $customFieldTypes
 * @var list<\App\Enums\CiType>|null $availableTypes
 * @var array<string, \App\Models\CmdbTypeTemplate>|null $existingTemplates
 * @var bool|null $isCreate
 */
use App\Core\Session;

$isCreate = (bool) ($isCreate ?? false);
$availableTypes = $availableTypes ?? \App\Enums\CiType::cases();
$existingTemplates = $existingTemplates ?? [];
$initialFields = $template->fields;
$initialSchemaJson = (string) json_encode($template->toSchemaArray(), JSON_UNESCAPED_UNICODE);
?>
<div id="cmdb-type-template-root" data-admin-integrations="true">
    <div class="adm-int-toolbar">
        <div class="adm-int-heading-icon">
            <?= $ciType->icon() ?>
            <h2><?= $isCreate ? 'Neue Typ-Vorlage (CMDB) erstellen' : 'Vorlage für ' . e($ciType->label()) ?></h2>
        </div>
        <a href="/admin/cmdb/templates" class="btn btn-outline btn-sm">
            <?= svg_icon('arrow-left') ?> Zurück zur Übersicht
        </a>
    </div>

    <div class="card">
        <div class="card-header flex-between">
            <div class="adm-int-heading-icon">
                <h3>Zusatzfelder konfigurieren</h3>
                <?php if (!$isCreate): ?>
                    <code class="adm-int-code-chip text-mono"><?= e($ciType->value) ?></code>
                <?php endif; ?>
            </div>
            <button type="button" class="btn btn-secondary btn-sm" data-add-field-item="true">
                <?= svg_icon('plus') ?> Feld hinzufügen
            </button>
        </div>

        <div class="card-body">
            <form method="post"
                  action="<?= $isCreate ? '/admin/cmdb/templates' : '/admin/cmdb/templates/' . e($ciType->value) ?>"
                  id="cmdb-type-template-form"
                  data-cmdb-type-template-form="true"
                  class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(Session::getCsrfToken()) ?>">
                <input type="hidden" name="form_schema_json" id="form_schema_json" value="<?= e($initialSchemaJson) ?>">

                <?php if ($isCreate): ?>
                    <div class="form-group mb-0 adm-cmdb-type-picker">
                        <label for="ci_type_select">Gerätetyp (CI) *</label>
                        <select name="ci_type"
                                id="ci_type_select"
                                class="form-control adm-cmdb-type-select"
                                data-template-type-redirect="/admin/cmdb/templates/create?type=">
                            <?php foreach ($availableTypes as $t): ?>
                                <?php
                                $hasFields = isset($existingTemplates[$t->value]) && count($existingTemplates[$t->value]->fields) > 0;
                                ?>
                                <option value="<?= e($t->value) ?>" <?= $t === $ciType ? 'selected' : '' ?>>
                                    <?= e($t->label()) ?> (<?= e($t->value) ?>)<?= $hasFields ? ' – Vorlage vorhanden' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php else: ?>
                    <input type="hidden" name="ci_type" value="<?= e($ciType->value) ?>">
                <?php endif; ?>

                <div id="fields-container" class="adm-cmdb-fields-stack">
                    <?php foreach ($initialFields as $idx => $field): ?>
                        <div class="adm-cmdb-field-item">
                            <div class="adm-cmdb-field-head">
                                <span class="badge badge-info text-mono field-index-badge">Feld #<?= (int) ($idx + 1) ?></span>
                                <div class="action-group">
                                    <button type="button" class="btn btn-ghost btn-sm btn-move-up" data-field-move="-1" title="Nach oben">
                                        <?= svg_icon('arrow-up') ?>
                                    </button>
                                    <button type="button" class="btn btn-ghost btn-sm btn-move-down" data-field-move="1" title="Nach unten">
                                        <?= svg_icon('arrow-down') ?>
                                    </button>
                                    <button type="button" class="btn btn-ghost btn-sm text-danger btn-remove-field" data-field-remove="true" title="Feld entfernen">
                                        <?= svg_icon('trash') ?>
                                    </button>
                                </div>
                            </div>

                            <div class="grid-two-col">
                                <div class="form-group mb-0">
                                    <label>Technischer Schlüssel (Key) *</label>
                                    <input type="text"
                                           class="form-control form-control-sm field-key text-mono"
                                           required
                                           pattern="^[a-zA-Z0-9_-]+$"
                                           title="Zulässig: Buchstaben, Zahlen, Bindestrich und Unterstrich"
                                           placeholder="z. B. os oder ram_gb"
                                           value="<?= e($field->key) ?>">
                                    <small class="form-hint text-muted">Format: a-z, 0-9, _ und - (z. B. cpu_cores)</small>
                                </div>
                                <div class="form-group mb-0">
                                    <label>Anzeigename (Label) *</label>
                                    <input type="text"
                                           class="form-control form-control-sm field-label"
                                           required
                                           placeholder="z. B. Betriebssystem oder RAM (GB)"
                                           value="<?= e($field->label) ?>">
                                </div>
                            </div>

                            <div class="grid-two-col">
                                <div class="form-group mb-0">
                                    <label>Feldtyp *</label>
                                    <select class="form-control form-control-sm field-type" data-no-search="true">
                                        <?php foreach ($customFieldTypes as $cft): ?>
                                            <option value="<?= e($cft->value) ?>" <?= $field->type === $cft ? 'selected' : '' ?>>
                                                <?= e($cft->label()) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group mb-0">
                                    <label>Platzhalter (optional)</label>
                                    <input type="text"
                                           class="form-control form-control-sm field-placeholder"
                                           placeholder="z. B. Ubuntu 24.04 LTS"
                                           value="<?= e($field->placeholder ?? '') ?>">
                                </div>
                            </div>

                            <div class="form-group mb-0 field-options-group adm-cmdb-options-box<?= $field->type->value === 'select' ? '' : ' d-none' ?>">
                                <label>Auswahloptionen (kommagetrennt) *</label>
                                <input type="text"
                                       class="form-control form-control-sm field-options"
                                       placeholder="Option 1, Option 2, Option 3"
                                       value="<?= e(implode(', ', $field->options)) ?>">
                            </div>

                            <div>
                                <label class="radio-inline-label">
                                    <input type="checkbox" class="field-required" value="1" <?= $field->required ? 'checked' : '' ?>>
                                    <span>Pflichtfeld</span>
                                </label>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div id="no-fields-notice" class="adm-cmdb-empty-fields<?= count($initialFields) > 0 ? ' d-none' : '' ?>">
                    <p class="text-muted">Für diesen Gerätetyp (CI) sind noch keine strukturierten Vorlagefelder definiert.</p>
                    <button type="button" class="btn btn-secondary btn-sm" data-add-field-item="true">
                        <?= svg_icon('plus') ?> Erstes Feld anlegen
                    </button>
                </div>

                <div class="form-actions-end adm-int-form-footer">
                    <a href="/admin/cmdb/templates" class="btn btn-secondary">Abbrechen</a>
                    <button type="submit" class="btn btn-primary"><?= $isCreate ? 'Vorlage erstellen' : 'Vorlage speichern' ?></button>
                </div>
            </form>
        </div>
    </div>

    <template id="field-item-template">
        <div class="adm-cmdb-field-item">
            <div class="adm-cmdb-field-head">
                <span class="badge badge-info text-mono field-index-badge">Feld #</span>
                <div class="action-group">
                    <button type="button" class="btn btn-ghost btn-sm btn-move-up" data-field-move="-1" title="Nach oben">
                        <?= svg_icon('arrow-up') ?>
                    </button>
                    <button type="button" class="btn btn-ghost btn-sm btn-move-down" data-field-move="1" title="Nach unten">
                        <?= svg_icon('arrow-down') ?>
                    </button>
                    <button type="button" class="btn btn-ghost btn-sm text-danger btn-remove-field" data-field-remove="true" title="Feld entfernen">
                        <?= svg_icon('trash') ?>
                    </button>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label>Technischer Schlüssel (Key) *</label>
                    <input type="text"
                           class="form-control form-control-sm field-key text-mono"
                           required
                           pattern="^[a-zA-Z0-9_-]+$"
                           title="Zulässig: Buchstaben, Zahlen, Bindestrich und Unterstrich"
                           placeholder="z. B. os oder ram_gb">
                    <small class="form-hint text-muted">Format: a-z, 0-9, _ und - (z. B. cpu_cores)</small>
                </div>
                <div class="form-group mb-0">
                    <label>Anzeigename (Label) *</label>
                    <input type="text"
                           class="form-control form-control-sm field-label"
                           required
                           placeholder="z. B. Betriebssystem oder RAM (GB)">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label>Feldtyp *</label>
                    <select class="form-control form-control-sm field-type" data-no-search="true">
                        <?php foreach ($customFieldTypes as $cft): ?>
                            <option value="<?= e($cft->value) ?>"><?= e($cft->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label>Platzhalter (optional)</label>
                    <input type="text"
                           class="form-control form-control-sm field-placeholder"
                           placeholder="z. B. Ubuntu 24.04 LTS">
                </div>
            </div>

            <div class="form-group mb-0 field-options-group adm-cmdb-options-box d-none">
                <label>Auswahloptionen (kommagetrennt) *</label>
                <input type="text"
                       class="form-control form-control-sm field-options"
                       placeholder="Option 1, Option 2, Option 3">
            </div>

            <div>
                <label class="radio-inline-label">
                    <input type="checkbox" class="field-required" value="1">
                    <span>Pflichtfeld</span>
                </label>
            </div>
        </div>
    </template>
</div>
