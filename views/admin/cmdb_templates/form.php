<?php
/**
 * @var string|null $pageTitle
 * @var \App\Enums\CiType $ciType
 * @var \App\Models\CmdbTypeTemplate $template
 * @var list<\App\Enums\CustomFieldType> $customFieldTypes
 * @var list<\App\Enums\CiType>|null $availableTypes
 * @var array<string, \App\Models\CmdbTypeTemplate>|null $existingTemplates
 * @var bool|null $isCreate
 */
$isCreate = $isCreate ?? false;
$availableTypes = $availableTypes ?? \App\Enums\CiType::cases();
$existingTemplates = $existingTemplates ?? [];
$initialSchemaJson = json_encode($template->toSchemaArray(), JSON_UNESCAPED_UNICODE);
?>
<div class="mb-3 flex-between">
    <div>
        <div class="d-flex align-items-center gap-2">
            <span><?= $ciType->icon() ?></span>
            <h2 class="mb-0"><?= $isCreate ? 'Neue CMDB-Vorlage erstellen' : 'Vorlage für ' . e($ciType->label()) ?></h2>
        </div>
        <p class="text-muted mb-0"><?= $isCreate ? 'Wähle einen Gerätetyp und definiere dessen typ-spezifische Zusatzfelder.' : 'Definiere die Zusatzfelder für diesen Gerätetyp (gespeichert als JSON in der CMDB).' ?></p>
    </div>
    <a href="/admin/cmdb/templates" class="btn btn-outline btn-sm">&larr; Zurück zur Übersicht</a>
</div>

<div class="card">
    <div class="card-header flex-between">
        <div>
            <h3>Zusatzfelder konfigurieren</h3>
            <?php if (!$isCreate): ?>
                <span class="text-muted font-monospace small">Typ: <?= e($ciType->value) ?></span>
            <?php endif; ?>
        </div>
        <button type="button" class="btn btn-sm btn-primary" onclick="addFieldRow()">
            + Feld hinzufügen
        </button>
    </div>
    <div class="card-body">
        <form method="post" action="<?= $isCreate ? '/admin/cmdb/templates' : '/admin/cmdb/templates/' . e($ciType->value) ?>" id="template-form" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <input type="hidden" name="form_schema_json" id="form_schema_json" value="<?= e($initialSchemaJson) ?>">

            <?php if ($isCreate): ?>
                <div class="form-group mb-4 p-3" style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px;">
                    <label for="ci_type_select" style="font-weight: 600; display: block; margin-bottom: 0.5rem;">Gerätetyp (CI-Typ) *</label>
                    <select name="ci_type" id="ci_type_select" class="form-control" style="max-width: 420px;" onchange="window.location.href='/admin/cmdb/templates/create?type=' + encodeURIComponent(this.value);">
                        <?php foreach ($availableTypes as $t): ?>
                            <?php
                            $hasFields = isset($existingTemplates[$t->value]) && count($existingTemplates[$t->value]->fields) > 0;
                            ?>
                            <option value="<?= e($t->value) ?>" <?= $t === $ciType ? 'selected' : '' ?>>
                                <?= e($t->label()) ?> (<?= e($t->value) ?>)<?= $hasFields ? ' – Vorlage existiert bereits' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted d-block mt-1">Wähle den Ziel-Gerätetyp aus. Beim Wechsel werden eventuell bereits vorhandene Felder geladen.</small>
                </div>
            <?php else: ?>
                <input type="hidden" name="ci_type" value="<?= e($ciType->value) ?>">
            <?php endif; ?>

            <div id="fields-container" style="display: flex; flex-direction: column; gap: 1rem;">
                <!-- Dynamische Feldzeilen via JavaScript -->
            </div>

            <div id="no-fields-notice" style="text-align: center; padding: 2.5rem 1rem; background: #f8fafc; border: 2px dashed #cbd5e1; border-radius: 8px; display: none;">
                <p class="text-muted mb-2">Für diesen CI-Typ sind noch keine strukturierten Vorlagefelder definiert.</p>
                <button type="button" class="btn btn-sm btn-secondary" onclick="addFieldRow()">
                    Erstes Feld anlegen
                </button>
            </div>

            <div class="d-flex justify-content-end gap-2 mt-4 pt-3" style="border-top: 1px solid #e2e8f0;">
                <a href="/admin/cmdb/templates" class="btn btn-outline">Abbrechen</a>
                <button type="submit" class="btn btn-primary"><?= $isCreate ? 'Vorlage erstellen' : 'Vorlage speichern' ?></button>
            </div>
        </form>
    </div>
</div>

<template id="field-row-template">
    <div class="field-row card" style="padding: 1.25rem; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 8px; box-shadow: 0 1px 2px rgba(0,0,0,0.05);">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <div class="d-flex align-items-center gap-2">
                <span class="field-index-badge text-mono" style="font-size: 0.8rem; background: #e0f2fe; color: #0369a1; padding: 2px 8px; border-radius: 4px; font-weight: 600;">
                    Feld #
                </span>
            </div>
            <div class="d-flex gap-1">
                <button type="button" class="btn btn-link btn-sm text-muted btn-move-up" title="Nach oben" onclick="moveField(this, -1)">
                    <?= svg_icon('arrow-up') ?>
                </button>
                <button type="button" class="btn btn-link btn-sm text-muted btn-move-down" title="Nach unten" onclick="moveField(this, 1)">
                    <?= svg_icon('arrow-down') ?>
                </button>
                <button type="button" class="btn btn-link btn-sm text-danger" title="Feld entfernen" onclick="removeFieldRow(this)">
                    <?= svg_icon('trash') ?>
                </button>
            </div>
        </div>

        <div class="grid-two-col">
            <div class="form-group mb-2">
                <label style="font-size: 0.85rem; font-weight: 600;">Feldname / Schlüssel (Key) *</label>
                <input type="text" class="form-control form-control-sm field-key font-monospace" required
                       placeholder="z.B. os oder ram_gb" pattern="^[a-zA-Z0-9_-]+$" title="Nur Buchstaben, Zahlen, Minus und Unterstrich">
                <small class="text-muted">Technischer JSON-Schlüssel (z. B. <code>cpu_cores</code>)</small>
            </div>
            <div class="form-group mb-2">
                <label style="font-size: 0.85rem; font-weight: 600;">Anzeigename (Label) *</label>
                <input type="text" class="form-control form-control-sm field-label" required
                       placeholder="z.B. Betriebssystem oder RAM (GB)">
                <small class="text-muted">Wird in Formularen und Details angezeigt</small>
            </div>
        </div>

        <div class="grid-two-col mt-2">
            <div class="form-group mb-2">
                <label style="font-size: 0.85rem; font-weight: 600;">Feldtyp *</label>
                <select class="form-control form-control-sm field-type" onchange="onFieldTypeChange(this)">
                    <?php foreach ($customFieldTypes as $cft): ?>
                        <option value="<?= e($cft->value) ?>"><?= e($cft->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group mb-2">
                <label style="font-size: 0.85rem; font-weight: 600;">Platzhalter (optional)</label>
                <input type="text" class="form-control form-control-sm field-placeholder"
                       placeholder="z.B. z.B. Ubuntu 24.04">
            </div>
        </div>

        <div class="form-group mb-2 field-options-group" style="display: none; background: #f8fafc; padding: 0.75rem; border-radius: 6px; border: 1px solid #e2e8f0;">
            <label style="font-size: 0.85rem; font-weight: 600;">Auswahloptionen (kommagetrennt) *</label>
            <input type="text" class="form-control form-control-sm field-options"
                   placeholder="Option 1, Option 2, Option 3">
            <small class="text-muted">Gib die Optionen durch Komma getrennt ein.</small>
        </div>

        <div class="mt-2">
            <label style="display: inline-flex; align-items: center; gap: 0.4rem; cursor: pointer; font-size: 0.85rem;">
                <input type="checkbox" class="field-required" value="1">
                <span>Pflichtfeld</span>
            </label>
        </div>
    </div>
</template>

<script>
let fields = [];
try {
    fields = JSON.parse(document.getElementById('form_schema_json').value) || [];
} catch(e) {
    fields = [];
}

const container = document.getElementById('fields-container');
const template = document.getElementById('field-row-template');
const notice = document.getElementById('no-fields-notice');

function renderFields() {
    container.innerHTML = '';
    if (fields.length === 0) {
        notice.style.display = 'block';
        return;
    }
    notice.style.display = 'none';

    fields.forEach((field, index) => {
        const clone = template.content.cloneNode(true);
        const row = clone.querySelector('.field-row');

        row.querySelector('.field-index-badge').textContent = `Feld #${index + 1}`;
        row.querySelector('.field-key').value = field.key || field.name || '';
        row.querySelector('.field-label').value = field.label || '';
        row.querySelector('.field-type').value = field.type || 'text';
        row.querySelector('.field-placeholder').value = field.placeholder || '';
        row.querySelector('.field-required').checked = !!field.required;

        const optionsGroup = row.querySelector('.field-options-group');
        const optionsInput = row.querySelector('.field-options');
        optionsGroup.style.display = field.type === 'select' ? 'block' : 'none';

        if (field.type === 'select') {
            optionsInput.value = Array.isArray(field.options) ? field.options.join(', ') : (field.options || '');
        }

        container.appendChild(row);
    });
}

function onFieldTypeChange(selectElem) {
    const row = selectElem.closest('.field-row');
    const optionsGroup = row.querySelector('.field-options-group');
    optionsGroup.style.display = selectElem.value === 'select' ? 'block' : 'none';
}

function addFieldRow() {
    saveCurrentDomToFields();
    fields.push({
        key: 'feld_' + (fields.length + 1),
        label: 'Neues Feld ' + (fields.length + 1),
        type: 'text',
        required: false,
        placeholder: '',
        options: []
    });
    renderFields();
    const rows = container.querySelectorAll('.field-row');
    if (rows.length > 0) {
        const lastRow = rows[rows.length - 1];
        lastRow.querySelector('.field-label').focus();
        lastRow.querySelector('.field-label').select();
    }
}

function removeFieldRow(btn) {
    saveCurrentDomToFields();
    const row = btn.closest('.field-row');
    const index = Array.from(container.children).indexOf(row);
    if (index > -1) {
        fields.splice(index, 1);
        renderFields();
    }
}

function moveField(btn, direction) {
    saveCurrentDomToFields();
    const row = btn.closest('.field-row');
    const index = Array.from(container.children).indexOf(row);
    const newIndex = index + direction;
    if (newIndex >= 0 && newIndex < fields.length) {
        const item = fields.splice(index, 1)[0];
        fields.splice(newIndex, 0, item);
        renderFields();
    }
}

function saveCurrentDomToFields() {
    const rows = container.querySelectorAll('.field-row');
    fields = [];
    rows.forEach(row => {
        const key = row.querySelector('.field-key').value.trim();
        const label = row.querySelector('.field-label').value.trim();
        const type = row.querySelector('.field-type').value;
        const placeholder = row.querySelector('.field-placeholder').value.trim();
        const required = row.querySelector('.field-required').checked;
        const optionsStr = row.querySelector('.field-options').value;

        let options = [];
        if (type === 'select' && optionsStr) {
            options = optionsStr.split(',').map(s => s.trim()).filter(s => s.length > 0);
        }

        fields.push({
            name: key,
            key: key,
            label: label,
            type: type,
            required: required,
            placeholder: placeholder || null,
            options: options
        });
    });
}

document.getElementById('template-form').addEventListener('submit', function(e) {
    saveCurrentDomToFields();
    for (let i = 0; i < fields.length; i++) {
        if (!fields[i].key) {
            if (window.ServiceAnker?.toast?.error) {
                window.ServiceAnker.toast.error(`Feld #${i + 1}: Bitte gib einen Schlüssel (Key) an.`);
            }
            e.preventDefault();
            return;
        }
        if (!fields[i].label) {
            if (window.ServiceAnker?.toast?.error) {
                window.ServiceAnker.toast.error(`Feld #${i + 1}: Bitte gib ein Label an.`);
            }
            e.preventDefault();
            return;
        }
        if (fields[i].type === 'select' && (!fields[i].options || fields[i].options.length === 0)) {
            if (window.ServiceAnker?.toast?.error) {
                window.ServiceAnker.toast.error(`Feld #${i + 1} (${fields[i].label}): Für ein Auswahlfeld muss mindestens eine Option angegeben werden.`);
            }
            e.preventDefault();
            return;
        }
    }
    document.getElementById('form_schema_json').value = JSON.stringify(fields);
});

// Initiales Rendern
renderFields();
</script>
