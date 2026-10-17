<?php
/**
 * @var bool $isEdit
 * @var \App\Models\ServiceCatalogItem|null $item
 * @var \App\Enums\TicketType $defaultType
 * @var list<\App\Enums\Impact> $impacts
 * @var list<\App\Enums\Urgency> $urgencies
 * @var list<string> $categories
 * @var list<\App\Enums\CustomFieldType> $customFieldTypes
 */
use App\Enums\Impact;
use App\Enums\TicketType;
use App\Enums\Urgency;

$currentType = $item?->templateType ?? $defaultType;
$currentImpact = $item?->defaultImpact ?? Impact::LOW;
$currentUrgency = $item?->defaultUrgency ?? Urgency::MEDIUM;
$actionUrl = $isEdit ? "/admin/templates/{$item->id}" : '/admin/templates';
$initialSchemaJson = json_encode($item?->formSchema ?? [], JSON_UNESCAPED_UNICODE);
?>
<div class="card" style="max-width:960px;margin:0 auto;">
    <div class="card-header flex-between">
        <div>
            <h2><?= $isEdit ? 'Vorlage bearbeiten' : 'Neue Ticket-Vorlage erstellen' ?></h2>
            <p class="text-muted">
                Konfigurieren Sie Standard-Werte, Kategorien, Prioritäten und dynamische Formularfelder für Incidents oder Service Requests.
            </p>
        </div>
        <a href="/admin/templates" class="btn btn-outline btn-sm">&larr; Zurück zur Übersicht</a>
    </div>

    <form method="post" action="<?= e($actionUrl) ?>" id="template-form" class="form-stack">
        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
        <input type="hidden" name="form_schema_json" id="form_schema_json" value="<?= e($initialSchemaJson) ?>">

        <!-- 1. Vorlagentyp-Auswahl -->
        <fieldset class="schema-fieldset">
            <legend>1. ITIL-Vorlagentyp *</legend>
            <div style="display:flex;gap:2rem;align-items:center;">
                <label style="display:inline-flex;align-items:center;gap:0.5rem;cursor:pointer;font-weight:600;">
                    <input type="radio" name="template_type" value="service_request" id="type_request"
                           <?= $currentType === TicketType::SERVICE_REQUEST ? 'checked' : '' ?>
                           onchange="onTemplateTypeChanged()">
                    <span>🛒 Service Request (Katalog-Bestellung / Anfrage)</span>
                </label>
                <label style="display:inline-flex;align-items:center;gap:0.5rem;cursor:pointer;font-weight:600;">
                    <input type="radio" name="template_type" value="incident" id="type_incident"
                           <?= $currentType === TicketType::INCIDENT ? 'checked' : '' ?>
                           onchange="onTemplateTypeChanged()">
                    <span>🚨 Incident (Standardisierte Störungsmeldung)</span>
                </label>
            </div>
        </fieldset>

        <!-- 2. Stammdaten -->
        <fieldset class="schema-fieldset">
            <legend>2. Allgemeine Vorlagendaten</legend>
            <div class="grid-two-col">
                <div class="form-group">
                    <label for="name">Vorlagen-Name / Bezeichnung *</label>
                    <input type="text" id="name" name="name" class="form-control" required minlength="3" maxlength="150"
                           value="<?= e($item?->name ?? '') ?>"
                           placeholder="z.B. VPN-Verbindungsabbruch oder Hardware-Bestellung"
                           oninput="onNameInput(this.value)">
                </div>

                <div class="form-group">
                    <label for="slug">Technischer Slug (Eindeutiger Bezeichner) *</label>
                    <input type="text" id="slug" name="slug" class="form-control" required maxlength="100"
                           value="<?= e($item?->slug ?? '') ?>"
                           placeholder="z.B. vpn-verbindungsabbruch"
                           pattern="^[a-z0-9]+(?:-[a-z0-9]+)*$"
                           title="Nur Kleinbuchstaben, Zahlen und Bindestriche erlaubt.">
                    <small class="text-muted">Wird z.B. für API- und System-Mappings verwendet.</small>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="category">ITIL-Kategorie *</label>
                    <input type="text" id="category" name="category" class="form-control" required maxlength="100"
                           value="<?= e($item?->category ?? '') ?>"
                           list="category-suggestions"
                           placeholder="z.B. Netzwerk &amp; VPN, Arbeitsplatz, Cloud...">
                    <datalist id="category-suggestions">
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= e($cat) ?>">
                        <?php endforeach; ?>
                        <option value="Netzwerk & VPN">
                        <option value="Arbeitsplatz & Hardware">
                        <option value="Server & Cloud-Infrastruktur">
                        <option value="E-Mail & Kommunikation">
                        <option value="ERP & Fachanwendungen">
                        <option value="IT-Sicherheit & Zugriff">
                        <option value="Benutzer & Berechtigungen">
                    </datalist>
                </div>

                <div class="form-group">
                    <label for="sort_order">Sortier-Reihenfolge</label>
                    <input type="number" id="sort_order" name="sort_order" class="form-control" min="0" max="99999"
                           value="<?= e($item?->sortOrder ?? 100) ?>">
                    <small class="text-muted">Niedrigere Zahlen werden im Katalog weiter oben angezeigt.</small>
                </div>
            </div>

            <div class="form-group">
                <label for="description">Kurzbeschreibung der Vorlage *</label>
                <textarea id="description" name="description" rows="2" class="form-control" required
                          placeholder="Kurze Erläuterung für Melder und Bearbeiter..."><?= e($item?->description ?? '') ?></textarea>
            </div>

            <div class="form-group">
                <label for="keywords">Such-Schlagwörter / Tags (kommagetrennt)</label>
                <input type="text" id="keywords" name="keywords" class="form-control" maxlength="500"
                       value="<?= e($item?->keywords ?? '') ?>"
                       placeholder="z. B. maus, tastatur, peripherie, display, vpn, homeoffice">
                <small class="text-muted">Synonyme und typische Fehlermeldungen für die intelligente Einstiegssuche &amp; Ticket-Deflection.</small>
            </div>

            <div style="display:flex;gap:2rem;margin-top:0.5rem;flex-wrap:wrap;">
                <label style="display:inline-flex;align-items:center;gap:0.4rem;cursor:pointer;">
                    <input type="checkbox" name="is_public" value="1" <?= ($item?->isPublic ?? true) ? 'checked' : '' ?>>
                    <span>🌐 Im Self-Service-Portal für Melder sichtbar (Öffentlich)</span>
                </label>

                <div id="section-approval" style="<?= $currentType === TicketType::INCIDENT ? 'display:none;' : '' ?>">
                    <label style="display:inline-flex;align-items:center;gap:0.4rem;cursor:pointer;">
                        <input type="checkbox" name="requires_approval" value="1" <?= ($item?->requiresApproval ?? false) ? 'checked' : '' ?>>
                        <span>⚠️ Erfordert Genehmigung vor Ausführung (Approval-Workflow)</span>
                    </label>
                </div>
            </div>
        </fieldset>

        <!-- 3. Standard-Texte (Spezifisch für Incidents & Textvorlagen) -->
        <fieldset class="schema-fieldset" id="section-incident-texts">
            <legend>3. Textbausteine &amp; Checklisten (Vorausfüllung bei Neuerstellung)</legend>
            <div class="form-group">
                <label for="default_title_prefix">Standard-Betreff / Präfix</label>
                <input type="text" id="default_title_prefix" name="default_title_prefix" class="form-control" maxlength="150"
                       value="<?= e($item?->defaultTitlePrefix ?? '') ?>"
                       placeholder="z.B. [Störung] VPN-Verbindungsabbruch: ">
                <small class="text-muted">Wird beim Auswählen der Vorlage automatisch in das Betrefffeld des Tickets eingefügt.</small>
            </div>

            <div class="form-group">
                <label for="default_description_template">Vorausgefüllte Checkliste / Fragen im Beschreibungstext</label>
                <textarea id="default_description_template" name="default_description_template" rows="5" class="form-control"
                          placeholder="Checkliste zur Fehleranalyse:&#10;- Welche Fehlermeldung erscheint?&#10;- Welches Gerät ist betroffen?&#10;- Wurde das System neugestartet?"><?= e($item?->defaultDescriptionTemplate ?? '') ?></textarea>
                <small class="text-muted">Unterstützt den Melder bei der Erfassung vollständiger Informationen zur Fehleranalyse.</small>
            </div>
        </fieldset>

        <!-- 4. ITIL Prioritäts-Vorschlag (Impact & Urgency Matrix) -->
        <fieldset class="schema-fieldset">
            <legend>4. Standard-Einstufung (ITIL Prioritäts-Matrix)</legend>
            <div class="grid-two-col">
                <div class="form-group">
                    <label for="default_impact">Auswirkung (Impact) *</label>
                    <select id="default_impact" name="default_impact" class="form-control" required onchange="updateCalculatedPriority()">
                        <?php foreach ($impacts as $impact): ?>
                            <option value="<?= e($impact->value) ?>" <?= $impact === $currentImpact ? 'selected' : '' ?>>
                                <?= e($impact->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="default_urgency">Dringlichkeit (Urgency) *</label>
                    <select id="default_urgency" name="default_urgency" class="form-control" required onchange="updateCalculatedPriority()">
                        <?php foreach ($urgencies as $urgency): ?>
                            <option value="<?= e($urgency->value) ?>" <?= $urgency === $currentUrgency ? 'selected' : '' ?>>
                                <?= e($urgency->label()) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div style="background:var(--bg-subtle,#f8fafc);padding:0.75rem 1rem;border-radius:4px;border:1px solid var(--border-color,#e2e8f0);display:flex;align-items:center;gap:1rem;">
                <span style="font-size:0.9rem;font-weight:600;">Berechnete ITIL-Standard-Priorität:</span>
                <span id="priority-preview-badge" class="badge">Wird berechnet...</span>
            </div>
        </fieldset>

        <!-- 5. Visueller Formular-Builder für dynamische Zusatzfelder (form_schema) -->
        <fieldset class="schema-fieldset" id="section-form-builder">
            <div class="flex-between mb-sm">
                <legend style="margin-bottom:0;">5. Dynamische Zusatzfelder (Formular-Builder für Service Requests)</legend>
                <button type="button" class="btn btn-sm btn-outline" onclick="addFieldRow()">
                    ➕ Zusatzfeld hinzufügen
                </button>
            </div>
            <p class="text-muted" style="font-size:0.85rem;margin-bottom:1rem;">
                Definieren Sie typenspezifische Zusatzfelder, die vom Melder beim Bestellen im Service-Katalog abgefragt und serverseitig validiert werden.
            </p>

            <div id="fields-container" style="display:flex;flex-direction:column;gap:0.75rem;">
                <!-- Dynamische Feldzeilen werden per JS injiziert -->
            </div>

            <div id="no-fields-notice" style="text-align:center;padding:1.5rem;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:6px;display:none;">
                <span class="text-muted">Keine dynamischen Zusatzfelder definiert. Klicken Sie oben auf „➕ Zusatzfeld hinzufügen“.</span>
            </div>
        </fieldset>

        <!-- Speichern & Abbrechen -->
        <div class="filter-actions mt-lg" style="display:flex;gap:1rem;align-items:center;">
            <button type="submit" class="btn btn-primary">
                <?= $isEdit ? '💾 Änderungen an der Vorlage speichern' : '✅ Vorlage verbindlich anlegen' ?>
            </button>
            <a href="/admin/templates" class="btn btn-outline">Abbrechen</a>
        </div>
    </form>
</div>

<!-- Template für eine Feldzeile im Form-Builder -->
<template id="field-row-template">
    <div class="field-row card" style="padding:1rem;background:#fff;border:1px solid #cbd5e1;border-radius:6px;position:relative;">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.75rem;">
            <span class="field-index-badge text-mono" style="font-size:0.8rem;background:#e2e8f0;padding:2px 8px;border-radius:4px;font-weight:600;">
                Feld #1
            </span>
            <button type="button" class="btn btn-sm btn-ghost text-danger delete-field-btn" title="Feld entfernen" style="padding:2px 6px;">
                ❌ Entfernen
            </button>
        </div>

        <div class="grid-two-col">
            <div class="form-group mb-sm">
                <label>Feld-Schlüssel (technisch: nur a-z, 0-9, _) *</label>
                <input type="text" class="form-control form-control-sm field-key" required
                       placeholder="z.B. cost_center oder laptop_model"
                       pattern="^[a-z0-9_]{2,50}$">
            </div>

            <div class="form-group mb-sm">
                <label>Feld-Bezeichnung (Anzeige für Benutzer) *</label>
                <input type="text" class="form-control form-control-sm field-label" required
                       placeholder="z.B. Kostenstelle oder Modell-Auswahl">
            </div>
        </div>

        <div class="grid-two-col">
            <div class="form-group mb-sm">
                <label>Feld-Typ *</label>
                <select class="form-control form-control-sm field-type" onchange="onFieldTypeChange(this)">
                    <?php foreach ($customFieldTypes as $cft): ?>
                        <option value="<?= e($cft->value) ?>"><?= e($cft->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group mb-sm">
                <label>Platzhalter / Hilfetext</label>
                <input type="text" class="form-control form-control-sm field-placeholder"
                       placeholder="z.B. KST-1234">
            </div>
        </div>

        <div class="form-group mb-sm field-options-group" style="display:none;">
            <label>Auswahl-Optionen (kommagetrennt oder eine Option pro Zeile) *</label>
            <textarea class="form-control form-control-sm field-options" rows="2"
                      placeholder="Option 1, Option 2, Option 3"></textarea>
            <small class="text-muted">Geben Sie mindestens zwei Auswahloptionen an.</small>
        </div>

        <div style="margin-top:0.25rem;">
            <label style="display:inline-flex;align-items:center;gap:0.4rem;cursor:pointer;font-size:0.85rem;">
                <input type="checkbox" class="field-required" value="1">
                <span>Pflichtfeld (Muss vom Melder ausgefüllt werden)</span>
            </label>
        </div>
    </div>
</template>

<script>
// 1. Prioritäts-Matrix
const priorityMatrix = {
    'critical': { 'critical': 'P1 (Kritisch)', 'high': 'P1 (Kritisch)', 'medium': 'P2 (Hoch)',     'low': 'P3 (Mittel)' },
    'high':     { 'critical': 'P1 (Kritisch)', 'high': 'P2 (Hoch)',     'medium': 'P3 (Mittel)',   'low': 'P3 (Mittel)' },
    'medium':   { 'critical': 'P2 (Hoch)',     'high': 'P3 (Mittel)',   'medium': 'P3 (Mittel)',   'low': 'P4 (Niedrig)' },
    'low':      { 'critical': 'P3 (Mittel)',   'high': 'P3 (Mittel)',   'medium': 'P4 (Niedrig)',  'low': 'P4 (Niedrig)' }
};

const priorityClasses = {
    'critical': { 'critical': 'badge-priority-p1', 'high': 'badge-priority-p1', 'medium': 'badge-priority-p2', 'low': 'badge-priority-p3' },
    'high':     { 'critical': 'badge-priority-p1', 'high': 'badge-priority-p2', 'medium': 'badge-priority-p3', 'low': 'badge-priority-p3' },
    'medium':   { 'critical': 'badge-priority-p2', 'high': 'badge-priority-p3', 'medium': 'badge-priority-p3', 'low': 'badge-priority-p4' },
    'low':      { 'critical': 'badge-priority-p3', 'high': 'badge-priority-p3', 'medium': 'badge-priority-p4', 'low': 'badge-priority-p4' }
};

function updateCalculatedPriority() {
    const impact = document.getElementById('default_impact').value;
    const urgency = document.getElementById('default_urgency').value;
    const badge = document.getElementById('priority-preview-badge');

    if (priorityMatrix[impact] && priorityMatrix[impact][urgency]) {
        badge.textContent = priorityMatrix[impact][urgency];
        badge.className = 'badge ' + priorityClasses[impact][urgency];
    }
}

// 2. Automatischer Slug aus Name bei Neuanlage
let isAutoSlug = <?= $isEdit ? 'false' : 'true' ?>;
function onNameInput(val) {
    if (!isAutoSlug) return;
    const slug = val.toLowerCase()
        .replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
    document.getElementById('slug').value = slug;
}
document.getElementById('slug').addEventListener('input', function() {
    isAutoSlug = false;
});

// 3. Vorlagentyp-Umschaltung
function onTemplateTypeChanged() {
    const isIncident = document.getElementById('type_incident').checked;
    const approvalSec = document.getElementById('section-approval');
    const formBuilderSec = document.getElementById('section-form-builder');

    if (isIncident) {
        approvalSec.style.display = 'none';
        // Bei Incident Standard-Präfix vorschlagen falls leer
        const titlePrefix = document.getElementById('default_title_prefix');
        if (!titlePrefix.value) {
            titlePrefix.placeholder = '[Störung] Betreff der Störung: ';
        }
    } else {
        approvalSec.style.display = 'block';
    }
}

// 4. Visueller Formular-Builder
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

        row.querySelector('.field-index-badge').textContent = `Zusatzfeld #${index + 1}`;
        row.querySelector('.field-key').value = field.key || field.name || '';
        row.querySelector('.field-label').value = field.label || '';
        row.querySelector('.field-type').value = field.type || 'text';
        row.querySelector('.field-placeholder').value = field.placeholder || '';
        row.querySelector('.field-required').checked = !!field.required;

        const optionsGroup = row.querySelector('.field-options-group');
        const optionsInput = row.querySelector('.field-options');
        if (field.type === 'select') {
            optionsGroup.style.display = 'block';
            optionsInput.value = Array.isArray(field.options) ? field.options.join(', ') : (field.options || '');
        }

        // Event-Bindings
        row.querySelector('.field-key').addEventListener('input', (e) => {
            field.key = e.target.value;
            field.name = e.target.value;
        });
        row.querySelector('.field-label').addEventListener('input', (e) => {
            field.label = e.target.value;
        });
        row.querySelector('.field-type').addEventListener('change', (e) => {
            field.type = e.target.value;
            optionsGroup.style.display = e.target.value === 'select' ? 'block' : 'none';
        });
        row.querySelector('.field-placeholder').addEventListener('input', (e) => {
            field.placeholder = e.target.value;
        });
        row.querySelector('.field-required').addEventListener('change', (e) => {
            field.required = e.target.checked;
        });
        row.querySelector('.field-options').addEventListener('input', (e) => {
            field.options = e.target.value.split(/[\r\n,]+/).map(s => s.trim()).filter(s => s.length > 0);
        });

        row.querySelector('.delete-field-btn').addEventListener('click', () => {
            fields.splice(index, 1);
            renderFields();
        });

        container.appendChild(clone);
    });
}

function addFieldRow() {
    fields.push({
        key: 'field_' + (fields.length + 1),
        name: 'field_' + (fields.length + 1),
        label: 'Neues Zusatzfeld ' + (fields.length + 1),
        type: 'text',
        required: false,
        placeholder: '',
        options: []
    });
    renderFields();
}

function onFieldTypeChange(selectElem) {
    const row = selectElem.closest('.field-row');
    const optionsGroup = row.querySelector('.field-options-group');
    optionsGroup.style.display = selectElem.value === 'select' ? 'block' : 'none';
}

// Formular-Submit: JSON serialisieren
document.getElementById('template-form').addEventListener('submit', function(e) {
    // Schema serialisieren
    document.getElementById('form_schema_json').value = JSON.stringify(fields);
});

// Initialisierung
updateCalculatedPriority();
onTemplateTypeChanged();
renderFields();
</script>
