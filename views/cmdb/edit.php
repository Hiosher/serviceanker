<?php
/**
 * @var string|null $pageTitle
 * @var \App\Models\ConfigurationItem $ci
 * @var list<\App\Enums\CiType> $ciTypes
 * @var list<\App\Enums\CiStatus> $ciStatuses
 * @var list<\App\Models\OrgPosition> $positions
 * @var array<string, \App\Models\CmdbTypeTemplate> $typeTemplates
 */
$typeTemplatesData = [];
if (!empty($typeTemplates)) {
    foreach ($typeTemplates as $k => $tpl) {
        $typeTemplatesData[$k] = $tpl->toSchemaArray();
    }
}
$ciAttributes = $ci->attributes ?? [];
?>
<div class="mb-3 flex-between">
    <a href="/cmdb/<?= e($ci->id) ?>" class="btn btn-outline btn-sm">&larr; Zurück zum CI</a>
</div>

<div class="card">
    <div class="card-header">
        <h2>Configuration Item bearbeiten: <?= e($ci->name) ?></h2>
        <div class="text-muted font-monospace"><?= e($ci->ciNumber) ?></div>
    </div>
    <div class="card-body">
        <form method="post" action="/cmdb/<?= e($ci->id) ?>" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="ci_number">CI-Nummer *</label>
                    <input type="text" id="ci_number" name="ci_number" class="form-control" required value="<?= e($ci->ciNumber) ?>">
                </div>
                <div class="form-group">
                    <label for="name">Name *</label>
                    <input type="text" id="name" name="name" class="form-control" required value="<?= e($ci->name) ?>">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="asset_tag">Inventarnummer (Asset Tag)</label>
                    <input type="text" id="asset_tag" name="asset_tag" class="form-control" value="<?= e($ci->assetTag ?? '') ?>" placeholder="z.B. TAG-2026-00042">
                </div>
                <div class="form-group">
                    <label for="barcode_data">Barcode</label>
                    <input type="text" id="barcode_data" name="barcode_data" class="form-control" value="<?= e($ci->barcodeData ?? '') ?>" placeholder="z.B. 100042">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="type">Gerätetyp *</label>
                    <select id="type" name="type" class="form-control" required>
                        <?php foreach ($ciTypes as $t): ?>
                            <option value="<?= e($t->value) ?>" <?= $ci->type === $t ? 'selected' : '' ?>>
                                <?= e($t->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="status">Status *</label>
                    <select id="status" name="status" class="form-control" required>
                        <?php foreach ($ciStatuses as $s): ?>
                            <option value="<?= e($s->value) ?>" <?= $ci->status === $s ? 'selected' : '' ?>>
                                <?= e($s->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="ip_address">IP-Adresse</label>
                    <input type="text" id="ip_address" name="ip_address" class="form-control" value="<?= e($ci->ipAddress ?? '') ?>" placeholder="z.B. 10.0.1.50">
                </div>
                <div class="form-group">
                    <label for="location">Standort</label>
                    <input type="text" id="location" name="location" class="form-control" value="<?= e($ci->location ?? '') ?>" placeholder="z.B. RZ Frankfurt Rack 12">
                </div>
            </div>

            <div class="form-group">
                <label for="business_owner_position_id">Fachverantwortlicher (Stelle aus Organisation)</label>
                <select id="business_owner_position_id" name="business_owner_position_id" class="form-control" data-searchable="true">
                    <option value="">-- Keine Stelle ausgewählt --</option>
                    <?php if (!empty($positions)): ?>
                        <?php foreach ($positions as $pos): ?>
                            <option value="<?= e($pos->id) ?>" <?= $ci->businessOwnerPositionId === $pos->id ? 'selected' : '' ?>>
                                <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="technical_owner_position_id">Technischer Verantwortlicher (Stelle aus Organisation)</label>
                    <select id="technical_owner_position_id" name="technical_owner_position_id" class="form-control" data-searchable="true">
                        <option value="">-- Keine Stelle ausgewählt --</option>
                        <?php if (!empty($positions)): ?>
                            <?php foreach ($positions as $pos): ?>
                                <option value="<?= e($pos->id) ?>" <?= $ci->technicalOwnerPositionId === $pos->id ? 'selected' : '' ?>>
                                    <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="access_manager_position_id">Berechtigungsmanager (Stelle aus Organisation)</label>
                    <select id="access_manager_position_id" name="access_manager_position_id" class="form-control" data-searchable="true">
                        <option value="">-- Keine Stelle ausgewählt --</option>
                        <?php if (!empty($positions)): ?>
                            <?php foreach ($positions as $pos): ?>
                                <option value="<?= e($pos->id) ?>" <?= $ci->accessManagerPositionId === $pos->id ? 'selected' : '' ?>>
                                    <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
            </div>

            <!-- Dynamische Zusatzfelder gemäß Vorlage -->
            <div id="type-attributes-section" class="mt-4 pt-3" style="border-top: 1px solid #e2e8f0;">
                <h4 class="mb-3" style="font-size: 1rem; color: #1e293b;">
                    <?= svg_icon('tool') ?> Zusatzangaben für Gerätetyp
                </h4>
                <div id="type-attributes-container" class="grid-two-col"></div>
            </div>

            <!-- Zusätzliche / Unstrukturierte Angaben (Freitext / JSON Fallback) -->
            <details class="mt-3" id="extra-attributes-details" style="background: #f8fafc; padding: 0.75rem 1rem; border-radius: 6px; border: 1px solid #e2e8f0;">
                <summary style="cursor: pointer; font-size: 0.85rem; font-weight: 600; color: #475569;">
                    + Weitere / unstrukturierte Attribute (JSON)
                </summary>
                <div class="form-group mt-2 mb-0">
                    <small class="text-muted d-block mb-1">Attribute, die nicht in der Vorlage definiert sind oder über automatische Discovery importiert wurden.</small>
                    <textarea id="attributes" name="attributes" class="form-control font-monospace" rows="3" placeholder='{"benutzerdefiniertes_feld": "wert"}'></textarea>
                </div>
            </details>

            <div class="d-flex justify-content-end gap-2 mt-4">
                <a href="/cmdb/<?= e($ci->id) ?>" class="btn btn-outline">Abbrechen</a>
                <button type="submit" class="btn btn-primary">Änderungen speichern</button>
            </div>
        </form>
    </div>
</div>

<script>
(function() {
    const typeTemplates = <?= json_encode($typeTemplatesData, JSON_UNESCAPED_UNICODE) ?>;
    const initialAttributes = <?= json_encode($ciAttributes, JSON_UNESCAPED_UNICODE) ?>;
    const typeSelect = document.getElementById('type');
    const container = document.getElementById('type-attributes-container');
    const section = document.getElementById('type-attributes-section');
    const extraTextarea = document.getElementById('attributes');
    const extraDetails = document.getElementById('extra-attributes-details');

    function renderAttributesForType(selectedType, values) {
        container.innerHTML = '';
        const fields = typeTemplates[selectedType] || [];

        if (fields.length === 0) {
            section.style.display = 'none';
        } else {
            section.style.display = 'block';
        }

        const templateKeys = new Set();

        fields.forEach(f => {
            templateKeys.add(f.key);
            const val = values[f.key] !== undefined ? values[f.key] : '';
            const fieldWrapper = document.createElement('div');
            fieldWrapper.className = 'form-group';

            const label = document.createElement('label');
            label.htmlFor = 'attr_' + f.key;
            label.textContent = f.label;
            if (f.required) {
                const reqSpan = document.createElement('span');
                reqSpan.className = 'text-danger';
                reqSpan.textContent = ' *';
                label.appendChild(reqSpan);
            }
            fieldWrapper.appendChild(label);

            let input;
            if (f.type === 'checkbox') {
                const checkLabel = document.createElement('label');
                checkLabel.style.display = 'flex';
                checkLabel.style.alignItems = 'center';
                checkLabel.style.gap = '0.5rem';
                checkLabel.style.cursor = 'pointer';
                checkLabel.style.marginTop = '0.25rem';

                input = document.createElement('input');
                input.type = 'checkbox';
                input.id = 'attr_' + f.key;
                input.name = `attribute_fields[${f.key}]`;
                input.value = '1';
                input.checked = !!val;

                const textSpan = document.createElement('span');
                textSpan.textContent = 'Aktivieren / Ja';

                checkLabel.appendChild(input);
                checkLabel.appendChild(textSpan);
                fieldWrapper.innerHTML = ''; // clear simple label
                const groupLabel = document.createElement('label');
                groupLabel.textContent = f.label;
                fieldWrapper.appendChild(groupLabel);
                fieldWrapper.appendChild(checkLabel);
            } else if (f.type === 'select') {
                input = document.createElement('select');
                input.id = 'attr_' + f.key;
                input.name = `attribute_fields[${f.key}]`;
                input.className = 'form-control';
                if (f.required) input.required = true;

                const defaultOpt = document.createElement('option');
                defaultOpt.value = '';
                defaultOpt.textContent = '-- Bitte wählen --';
                input.appendChild(defaultOpt);

                (f.options || []).forEach(opt => {
                    const optElem = document.createElement('option');
                    optElem.value = opt;
                    optElem.textContent = opt;
                    if (String(val) === String(opt)) {
                        optElem.selected = true;
                    }
                    input.appendChild(optElem);
                });
                fieldWrapper.appendChild(input);
            } else if (f.type === 'textarea') {
                input = document.createElement('textarea');
                input.id = 'attr_' + f.key;
                input.name = `attribute_fields[${f.key}]`;
                input.className = 'form-control';
                input.rows = 2;
                if (f.placeholder) input.placeholder = f.placeholder;
                if (f.required) input.required = true;
                input.value = val;
                fieldWrapper.appendChild(input);
            } else {
                input = document.createElement('input');
                input.type = f.type === 'number' ? 'number' : (f.type === 'date' ? 'date' : 'text');
                input.id = 'attr_' + f.key;
                input.name = `attribute_fields[${f.key}]`;
                input.className = 'form-control';
                if (f.placeholder) input.placeholder = f.placeholder;
                if (f.required) input.required = true;
                input.value = val;
                fieldWrapper.appendChild(input);
            }

            container.appendChild(fieldWrapper);
        });

        // Determine extra attributes (keys in values not present in template)
        const extra = {};
        for (const [k, v] of Object.entries(values)) {
            if (!templateKeys.has(k)) {
                extra[k] = v;
            }
        }

        if (Object.keys(extra).length > 0) {
            extraTextarea.value = JSON.stringify(extra, null, 2);
            extraDetails.open = true;
        } else {
            extraTextarea.value = '';
        }
    }

    if (typeSelect) {
        typeSelect.addEventListener('change', function() {
            renderAttributesForType(this.value, initialAttributes);
        });
        renderAttributesForType(typeSelect.value, initialAttributes);
    }
})();
</script>
