<?php
/**
 * @var string|null $pageTitle
 * @var list<\App\Models\ConfigurationItem> $cis
 * @var string $selectedType
 * @var string $selectedStatus
 * @var string $search
 * @var list<\App\Enums\CiType> $ciTypes
 * @var list<\App\Enums\CiStatus> $ciStatuses
 * @var array<string, \App\Models\CmdbTypeTemplate> $typeTemplates
 */
$typeTemplatesData = [];
if (!empty($typeTemplates)) {
    foreach ($typeTemplates as $k => $tpl) {
        $typeTemplatesData[$k] = $tpl->toSchemaArray();
    }
}
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <div>
            <h2>Inventar & CMDB</h2>
        </div>
        <div class="d-flex gap-2">
            <a href="/cmdb" class="btn btn-primary btn-sm">Inventar</a>
            <a href="/cmdb/baselines" class="btn btn-outline btn-sm">Baselines</a>
            <a href="/cmdb/drifts" class="btn btn-outline btn-sm">Drift Cockpit</a>
            <a href="/cmdb/health" class="btn btn-outline btn-sm">Health & Policies</a>
            <?php if (\App\Core\Session::hasPermission('cmdb.manage') || \App\Core\Session::hasPermission('system.settings')): ?>
                <a href="/admin/cmdb/templates" class="btn btn-outline btn-sm">
                    Attribut-Vorlagen
                </a>
                <a href="/admin/cmdb/api-keys" class="btn btn-outline btn-sm">
                    API-Schlüssel
                </a>
            <?php endif; ?>
            <?php if (\App\Core\Session::hasPermission('system.settings') || \App\Core\Session::hasPermission('ticket.work') || \App\Core\Session::hasPermission('cmdb.manage')): ?>
                <button type="button" class="btn btn-primary btn-sm" onclick="document.getElementById('modal-create-ci').style.display='block'">
                    + Neues Gerät anlegen
                </button>
            <?php endif; ?>
        </div>
    </div>

    <form method="get" action="/cmdb" class="filter-bar">
        <div class="form-group">
            <label for="filter-type">Gerätetyp</label>
            <select id="filter-type" name="type" class="form-control">
                <option value="">Alle Typen</option>
                <?php foreach ($ciTypes as $t): ?>
                    <option value="<?= e($t->value) ?>" <?= $selectedType === $t->value ? 'selected' : '' ?>>
                        <?= e($t->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label for="filter-status">Status</label>
            <select id="filter-status" name="status" class="form-control">
                <option value="">Alle Status</option>
                <?php foreach ($ciStatuses as $s): ?>
                    <option value="<?= e($s->value) ?>" <?= $selectedStatus === $s->value ? 'selected' : '' ?>>
                        <?= e($s->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group" style="flex:2;">
            <label for="filter-q">Suche</label>
            <input type="text" id="filter-q" name="q" value="<?= e($search) ?>" class="form-control" placeholder="Name, Nummer, IP oder Standort...">
        </div>

        <div class="form-group align-self-end">
            <button type="submit" class="btn btn-secondary">Filtern</button>
            <a href="/cmdb" class="btn btn-outline">Zurücksetzen</a>
        </div>
    </form>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Nummer</th>
                    <th>Inventarnummer</th>
                    <th>Name</th>
                    <th>Typ</th>
                    <th>Status</th>
                    <th>Fachverantwortlicher</th>
                    <th>Technischer Verantwortlicher</th>
                    <th>Berechtigungsmanager</th>
                    <th>IP-Adresse</th>
                    <th>Standort</th>
                    <th>Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($cis)): ?>
                    <tr>
                        <td colspan="11" class="text-center text-muted py-4">
                            Keine Geräte gefunden.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($cis as $ci): ?>
                        <tr>
                            <td>
                                <a href="/cmdb/<?= e($ci->id) ?>" class="fw-bold font-monospace">
                                    <?= e($ci->ciNumber) ?>
                                </a>
                            </td>
                            <td>
                                <?php if ($ci->assetTag): ?>
                                    <span class="badge bg-secondary font-monospace"><?= e($ci->assetTag) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($ci->name) ?></td>
                            <td>
                                <span><?= $ci->type->svg() ?></span>
                                <small class="text-muted"><?= e($ci->type->label()) ?></small>
                            </td>
                            <td>
                                <span class="badge <?= e($ci->status->badgeClass()) ?>">
                                    <?= e($ci->status->label()) ?>
                                </span>
                            </td>
                            <td><?= e($ci->getFachverantwortlicherLabel()) ?></td>
                            <td><?= e($ci->getTechnischerVerantwortlicherLabel()) ?></td>
                            <td><?= e($ci->getBerechtigungsmanagerLabel()) ?></td>
                            <td><code><?= e($ci->ipAddress ?? '—') ?></code></td>
                            <td><?= e($ci->location ?? '—') ?></td>
                            <td>
                                <div class="d-inline-flex gap-1">
                                    <a href="/cmdb/<?= e($ci->id) ?>" class="btn btn-outline btn-sm">Details</a>
                                    <a href="/cmdb/<?= e($ci->id) ?>/edit" class="btn btn-outline btn-sm" title="Bearbeiten"><?= svg_icon('edit') ?></a>
                                    <a href="/cmdb/<?= e($ci->id) ?>/label" class="btn btn-outline btn-sm" title="Etikett drucken"><?= svg_icon('tag') ?></a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal: Neues CI anlegen -->
<div id="modal-create-ci" class="modal" style="display:none; position:fixed; z-index:1000; left:0; top:0; width:100%; height:100%; overflow:auto; background-color:rgba(0,0,0,0.5);">
    <div class="modal-dialog" style="max-width:600px; margin:60px auto; background:#fff; padding:24px; border-radius:8px;">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h3>Neues Gerät anlegen</h3>
            <button type="button" class="btn btn-link" onclick="document.getElementById('modal-create-ci').style.display='none'"><?= svg_icon('x') ?></button>
        </div>
        <form method="post" action="/cmdb" class="form-stack">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="ci_number">Nummer *</label>
                    <input type="text" id="ci_number" name="ci_number" class="form-control" required placeholder="z.B. CI-SRV-001">
                </div>
                <div class="form-group">
                    <label for="name">Name *</label>
                    <input type="text" id="name" name="name" class="form-control" required placeholder="z.B. prod-db-primary">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="asset_tag">Inventarnummer</label>
                    <input type="text" id="asset_tag" name="asset_tag" class="form-control" placeholder="z.B. TAG-2026-00042">
                </div>
                <div class="form-group">
                    <label for="barcode_data">Barcode</label>
                    <input type="text" id="barcode_data" name="barcode_data" class="form-control" placeholder="z.B. 100042">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="type">Gerätetyp *</label>
                    <select id="type" name="type" class="form-control" required>
                        <?php foreach ($ciTypes as $t): ?>
                            <option value="<?= e($t->value) ?>"><?= e($t->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="status">Status *</label>
                    <select id="status" name="status" class="form-control" required>
                        <?php foreach ($ciStatuses as $s): ?>
                            <option value="<?= e($s->value) ?>"><?= e($s->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="ip_address">IP-Adresse</label>
                    <input type="text" id="ip_address" name="ip_address" class="form-control" placeholder="z.B. 10.0.1.50">
                </div>
                <div class="form-group">
                    <label for="location">Standort</label>
                    <input type="text" id="location" name="location" class="form-control" placeholder="z.B. RZ Frankfurt Rack 12">
                </div>
            </div>

            <div class="form-group">
                <label for="business_owner_position_id">Fachverantwortlicher (Stelle aus Organisation)</label>
                <select id="business_owner_position_id" name="business_owner_position_id" class="form-control">
                    <option value="">-- Keine Stelle ausgewählt --</option>
                    <?php if (!empty($positions)): ?>
                        <?php foreach ($positions as $pos): ?>
                            <option value="<?= e($pos->id) ?>">
                                <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="technical_owner_position_id">Technischer Verantwortlicher (Stelle)</label>
                    <select id="technical_owner_position_id" name="technical_owner_position_id" class="form-control">
                        <option value="">-- Keine Stelle ausgewählt --</option>
                        <?php if (!empty($positions)): ?>
                            <?php foreach ($positions as $pos): ?>
                                <option value="<?= e($pos->id) ?>">
                                    <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="access_manager_position_id">Berechtigungsmanager (Stelle)</label>
                    <select id="access_manager_position_id" name="access_manager_position_id" class="form-control">
                        <option value="">-- Keine Stelle ausgewählt --</option>
                        <?php if (!empty($positions)): ?>
                            <?php foreach ($positions as $pos): ?>
                                <option value="<?= e($pos->id) ?>">
                                    <?= e($pos->name) ?> (<?= e($pos->code) ?>)<?= $pos->department ? ' – ' . e($pos->department) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
            </div>

            <!-- Dynamische Zusatzfelder gemäß Vorlage -->
            <div id="create-type-attributes-section" class="mt-3 pt-2" style="border-top: 1px solid #e2e8f0;">
                <h5 class="mb-2" style="font-size: 0.95rem; color: #1e293b;">
                    <?= svg_icon('tool') ?> Zusatzangaben für Gerätetyp
                </h5>
                <div id="create-type-attributes-container" class="grid-two-col"></div>
            </div>

            <details class="mt-2" id="create-extra-attributes-details" style="background: #f8fafc; padding: 0.5rem 0.75rem; border-radius: 6px; border: 1px solid #e2e8f0;">
                <summary style="cursor: pointer; font-size: 0.8rem; font-weight: 600; color: #475569;">
                    + Weitere / unstrukturierte Attribute (JSON)
                </summary>
                <div class="form-group mt-2 mb-0">
                    <textarea id="attributes" name="attributes" class="form-control font-monospace" rows="2" placeholder='{"benutzerdefiniertes_feld": "wert"}'></textarea>
                </div>
            </details>

            <div class="d-flex justify-content-end gap-2 mt-4">
                <button type="button" class="btn btn-outline" onclick="document.getElementById('modal-create-ci').style.display='none'">Abbrechen</button>
                <button type="submit" class="btn btn-primary">Speichern</button>
            </div>
        </form>
    </div>
</div>

<script>
(function() {
    const typeTemplates = <?= json_encode($typeTemplatesData, JSON_UNESCAPED_UNICODE) ?>;
    const typeSelect = document.getElementById('type');
    const container = document.getElementById('create-type-attributes-container');
    const section = document.getElementById('create-type-attributes-section');

    function renderCreateAttributes(selectedType) {
        if (!container) return;
        container.innerHTML = '';
        const fields = typeTemplates[selectedType] || [];

        if (fields.length === 0) {
            section.style.display = 'none';
        } else {
            section.style.display = 'block';
        }

        fields.forEach(f => {
            const fieldWrapper = document.createElement('div');
            fieldWrapper.className = 'form-group mb-2';

            const label = document.createElement('label');
            label.htmlFor = 'create_attr_' + f.key;
            label.textContent = f.label;
            label.style.fontSize = '0.85rem';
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
                checkLabel.style.marginTop = '0.2rem';
                checkLabel.style.fontSize = '0.85rem';

                input = document.createElement('input');
                input.type = 'checkbox';
                input.id = 'create_attr_' + f.key;
                input.name = `attribute_fields[${f.key}]`;
                input.value = '1';

                const textSpan = document.createElement('span');
                textSpan.textContent = 'Ja / Aktiv';

                checkLabel.appendChild(input);
                checkLabel.appendChild(textSpan);
                fieldWrapper.innerHTML = '';
                const groupLabel = document.createElement('label');
                groupLabel.textContent = f.label;
                groupLabel.style.fontSize = '0.85rem';
                fieldWrapper.appendChild(groupLabel);
                fieldWrapper.appendChild(checkLabel);
            } else if (f.type === 'select') {
                input = document.createElement('select');
                input.id = 'create_attr_' + f.key;
                input.name = `attribute_fields[${f.key}]`;
                input.className = 'form-control form-control-sm';
                if (f.required) input.required = true;

                const defaultOpt = document.createElement('option');
                defaultOpt.value = '';
                defaultOpt.textContent = '-- Bitte wählen --';
                input.appendChild(defaultOpt);

                (f.options || []).forEach(opt => {
                    const optElem = document.createElement('option');
                    optElem.value = opt;
                    optElem.textContent = opt;
                    input.appendChild(optElem);
                });
                fieldWrapper.appendChild(input);
            } else if (f.type === 'textarea') {
                input = document.createElement('textarea');
                input.id = 'create_attr_' + f.key;
                input.name = `attribute_fields[${f.key}]`;
                input.className = 'form-control form-control-sm';
                input.rows = 2;
                if (f.placeholder) input.placeholder = f.placeholder;
                if (f.required) input.required = true;
                fieldWrapper.appendChild(input);
            } else {
                input = document.createElement('input');
                input.type = f.type === 'number' ? 'number' : (f.type === 'date' ? 'date' : 'text');
                input.id = 'create_attr_' + f.key;
                input.name = `attribute_fields[${f.key}]`;
                input.className = 'form-control form-control-sm';
                if (f.placeholder) input.placeholder = f.placeholder;
                if (f.required) input.required = true;
                fieldWrapper.appendChild(input);
            }

            container.appendChild(fieldWrapper);
        });
    }

    if (typeSelect) {
        typeSelect.addEventListener('change', function() {
            renderCreateAttributes(this.value);
        });
        renderCreateAttributes(typeSelect.value);
    }
})();
</script>
