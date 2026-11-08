<?php
/**
 * @var bool $isEdit
 * @var \App\Models\AppProcurementBlueprint|null $blueprint
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<\App\Enums\ProcurementDocumentCategory> $documentCategories
 */

$defaultIntake = $blueprint !== null ? $blueprint->intakeFormSchema : [
    [
        'key' => 'business_justification',
        'label' => 'Fachlicher Nutzen & Business Case',
        'type' => 'textarea',
        'required' => true,
        'help_text' => 'Welches Geschäftsproblem löst die Anwendung?',
    ],
    [
        'key' => 'processes_personal_data',
        'label' => 'Werden personenbezogene Daten verarbeitet (DSGVO)?',
        'type' => 'select',
        'required' => true,
        'options' => [
            ['value' => 'no', 'label' => 'Nein'],
            ['value' => 'yes_standard', 'label' => 'Ja – Standard-Mitarbeiter-/Kundendaten'],
            ['value' => 'yes_special', 'label' => 'Ja – Besondere Kategorien nach Art. 9 DSGVO'],
        ],
    ],
];

$defaultStages = $blueprint !== null ? $blueprint->stagesDefinition : [
    [
        'stage_key' => 'stage_1_triage',
        'title' => 'Phase 1: Bedarfs- & Architektur-Vorprüfung',
        'description' => 'Prüfung auf vorhandene Standardlösungen und technische Machbarkeit.',
        'gates' => [
            [
                'gate_key' => 'gate_architecture',
                'title' => 'Enterprise Architecture & Technik',
                'assignee_type' => 'role',
                'assignee_value' => 'agent',
                'required' => true,
                'depends_on_gate_keys' => [],
                'condition' => null,
                'preferred_document_categories' => ['product_sheet', 'architecture_diagram'],
                'form_schema' => [
                    [
                        'key' => 'arch_duplicate_checked',
                        'label' => 'Redundanzprüfung im Portfolio durchgeführt?',
                        'type' => 'select',
                        'required' => true,
                        'options' => [
                            ['value' => 'no_overlap', 'label' => 'Keine Überschneidung'],
                            ['value' => 'justified', 'label' => 'Abweichung fachlich begründet'],
                        ],
                    ],
                ],
            ],
        ],
    ],
    [
        'stage_key' => 'stage_2_compliance',
        'title' => 'Phase 2: Sicherheits-, Datenschutz- & Compliance-Prüfung',
        'description' => 'Parallele Fachbereichsprüfungen anhand von TOMs, AVV und Sicherheitszertifikaten.',
        'gates' => [
            [
                'gate_key' => 'gate_isb',
                'title' => 'Informationssicherheit (ISB) & TOM-Prüfung',
                'assignee_type' => 'role',
                'assignee_value' => 'revisor',
                'required' => true,
                'depends_on_gate_keys' => ['gate_architecture'],
                'condition' => null,
                'preferred_document_categories' => ['toms_security', 'security_certificate'],
                'form_schema' => [
                    [
                        'key' => 'isb_tom_evaluation',
                        'label' => 'Bewertung der Technischen & Organisatorischen Maßnahmen (TOMs)',
                        'type' => 'select',
                        'required' => true,
                        'options' => [
                            ['value' => 'sufficient', 'label' => 'TOMs vollständig & angemessen'],
                            ['value' => 'conditions', 'label' => 'Freigabe nur unter technischen Auflagen'],
                        ],
                    ],
                ],
            ],
            [
                'gate_key' => 'gate_dsb',
                'title' => 'Datenschutzbeauftragter (DSB) & AVV-Prüfung',
                'assignee_type' => 'role',
                'assignee_value' => 'revisor',
                'required' => true,
                'depends_on_gate_keys' => ['gate_architecture'],
                'condition' => [
                    'field' => 'intake.processes_personal_data',
                    'operator' => 'neq',
                    'value' => 'no',
                ],
                'preferred_document_categories' => ['avv_gdpr', 'toms_security'],
                'form_schema' => [
                    [
                        'key' => 'dsb_avv_status',
                        'label' => 'Auftragsverarbeitungsvertrag (AVV nach Art. 28 DSGVO)',
                        'type' => 'select',
                        'required' => true,
                        'options' => [
                            ['value' => 'checked_ok', 'label' => 'AVV geprüft und datenschutzkonform'],
                            ['value' => 'addendum_needed', 'label' => 'Zusatzvereinbarung erforderlich'],
                        ],
                    ],
                ],
            ],
        ],
    ],
];

$defaultPdfConfig = $blueprint !== null ? $blueprint->pdfConfig : [
    'include_intake' => true,
    'include_gate_details' => true,
    'include_conditions_summary' => true,
    'include_signature_block' => true,
    'footer_text' => 'ServiceAnker – Revisionssicheres Anwendungsbeschaffungs- & Software-Onboarding-Dossier',
];

$formAction = $isEdit && $blueprint !== null
    ? '/admin/app-procurement/blueprints/' . $blueprint->id
    : '/admin/app-procurement/blueprints';
?>

<div class="mb-3 flex-between">
    <a href="/admin/app-procurement/blueprints" class="btn btn-outline btn-sm">&larr; Zurück zur Blueprint-Übersicht</a>
    <?php if ($isEdit && $blueprint !== null && $blueprint->id > 0): ?>
        <form method="post" action="/admin/app-procurement/blueprints/<?= e((string) $blueprint->id) ?>/clone" style="display:inline;margin:0;">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <button type="submit" class="btn btn-outline btn-sm">
                <?= svg_icon('copy') ?> Als neuen Blueprint klonen
            </button>
        </form>
    <?php endif; ?>
</div>

<form method="post" action="<?= e($formAction) ?>" id="blueprint-designer-form">
    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
    <input type="hidden" name="intake_form_schema_json" id="intake_form_schema_json" value="<?= e((string) json_encode($defaultIntake, JSON_UNESCAPED_UNICODE)) ?>">
    <input type="hidden" name="stages_definition_json" id="stages_definition_json" value="<?= e((string) json_encode($defaultStages, JSON_UNESCAPED_UNICODE)) ?>">
    <input type="hidden" name="pdf_config_json" id="pdf_config_json" value="<?= e((string) json_encode($defaultPdfConfig, JSON_UNESCAPED_UNICODE)) ?>">

    <!-- 1. Stammdaten -->
    <div class="card mb-4">
        <div class="card-header flex-between">
            <h2 class="h4 mb-0">
                <?= $isEdit ? 'Prozess-Blueprint bearbeiten: ' . e($blueprint->name ?? '') : 'Neuen Beschaffungs-Blueprint konfigurieren' ?>
            </h2>
            <span class="badge badge-info">Visueller Prozess- &amp; Gate-Designer</span>
        </div>
        <div class="card-body">
            <div class="grid-two-col">
                <div class="form-group">
                    <label for="bp_name">Name des Prozess-Blueprints *</label>
                    <input type="text" id="bp_name" name="name" class="form-control" required
                           value="<?= e($blueprint->name ?? '') ?>"
                           placeholder="z. B. Standard SaaS- & Anwendungsbeschaffung">
                </div>
                <div class="form-group">
                    <label for="bp_slug">Technischer Slug *</label>
                    <input type="text" id="bp_slug" name="slug" class="form-control" required
                           pattern="[a-z0-9\-_]+"
                           value="<?= e($blueprint->slug ?? '') ?>"
                           placeholder="z. B. standard-app-onboarding">
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="bp_sc">Federführendes Service-Center (optional)</label>
                    <select id="bp_sc" name="default_service_center_id" class="form-control">
                        <option value="0">– Kein festes Service-Center –</option>
                        <?php foreach ($serviceCenters as $sc): ?>
                            <option value="<?= e((string) $sc->id) ?>" <?= ($blueprint?->defaultServiceCenterId === $sc->id) ? 'selected' : '' ?>>
                                <?= e($sc->name) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="bp_status">Status</label>
                    <select id="bp_status" name="is_active" class="form-control">
                        <option value="1" <?= ($blueprint === null || $blueprint->isActive) ? 'selected' : '' ?>>Aktiv (für Antragsteller wählbar)</option>
                        <option value="0" <?= ($blueprint !== null && !$blueprint->isActive) ? 'selected' : '' ?>>Inaktiv (Entwurf / Archiviert)</option>
                    </select>
                </div>
            </div>

            <div class="form-group mb-0">
                <label for="bp_desc">Beschreibung für Antragsteller</label>
                <textarea id="bp_desc" name="description" class="form-control" rows="2"
                          placeholder="Kurze Erläuterung, für welche Art von Software- oder Cloud-Beschaffung dieser Prozess genutzt wird..."><?= e($blueprint->description ?? '') ?></textarea>
            </div>
        </div>
    </div>

    <!-- 2. Dynamischer Intake-Fragebogen -->
    <div class="card mb-4">
        <div class="card-header flex-between">
            <div>
                <h3 class="h5 mb-0">1. Dynamischer Erstantrags-Fragebogen (Intake Schema)</h3>
                <small class="text-muted">Diese Fragen beantwortet der Antragsteller (auf Wunsch per KI-Vorbefüllung aus Produktblättern/Angeboten).</small>
            </div>
            <button type="button" class="btn btn-outline btn-sm" id="btn-add-intake-field">
                + Intake-Frage hinzufügen
            </button>
        </div>
        <div class="card-body">
            <div id="intake-fields-container"></div>
        </div>
    </div>

    <!-- 3. Phasen (Stages) & Fachbereichs-Prüf-Gates (DAG + KI-Dokumentenbezug) -->
    <div class="card mb-4">
        <div class="card-header flex-between">
            <div>
                <h3 class="h5 mb-0">2. Prozess-Phasen (Stages) &amp; Fachbereichs-Prüf-Gates (DAG)</h3>
                <small class="text-muted">Definieren Sie Phasen, parallele oder abhängige Prüf-Gates (`depends_on_gate_keys`), Aktivierungsbedingungen (`condition`), bevorzugte KI-Dokumentkategorien (z. B. TOMs für ISB, AVV für DSB) und spezifische Gate-Checklisten.</small>
            </div>
            <button type="button" class="btn btn-primary btn-sm" id="btn-add-stage">
                + Neue Prozess-Phase (Stage) hinzufügen
            </button>
        </div>
        <div class="card-body">
            <div id="stages-container"></div>
        </div>
    </div>

    <!-- 4. PDF-Dossier-Konfiguration -->
    <div class="card mb-4">
        <div class="card-header">
            <h3 class="h5 mb-0">3. Abschluss- &amp; Revisions-PDF Konfiguration</h3>
        </div>
        <div class="card-body">
            <div class="grid-two-col">
                <div>
                    <label class="d-block mb-2">
                        <input type="checkbox" id="pdf_inc_intake" <?= !empty($defaultPdfConfig['include_intake']) ? 'checked' : '' ?>>
                        Intake-Fachfragebogen im PDF-Dossier ausgeben
                    </label>
                    <label class="d-block mb-2">
                        <input type="checkbox" id="pdf_inc_gates" <?= !empty($defaultPdfConfig['include_gate_details']) ? 'checked' : '' ?>>
                        Alle Gate-Checklisten &amp; Einzelantworten detailliert aufführen
                    </label>
                    <label class="d-block mb-2">
                        <input type="checkbox" id="pdf_inc_cond" <?= !empty($defaultPdfConfig['include_conditions_summary']) ? 'checked' : '' ?>>
                        Konsolidiertes Kapitel „Verbindliche Betriebsauflagen (ISB/DSB/BR)“ erzeugen
                    </label>
                    <label class="d-block mb-2">
                        <input type="checkbox" id="pdf_inc_sig" <?= !empty($defaultPdfConfig['include_signature_block']) ? 'checked' : '' ?>>
                        Signatur- &amp; Freigabematrix inkl. SHA-256 Prüfsiegel anhängen
                    </label>
                </div>
                <div class="form-group mb-0">
                    <label for="pdf_footer_text">Fußzeilentext auf allen PDF-Dossier-Seiten</label>
                    <input type="text" id="pdf_footer_text" class="form-control"
                           value="<?= e((string) ($defaultPdfConfig['footer_text'] ?? 'ServiceAnker – Revisionssicheres Anwendungsbeschaffungs-Dossier')) ?>">
                </div>
            </div>
            <div class="form-group mt-3 mb-0">
                <label for="completion_recipients" class="font-weight-bold">
                    Automatische Dossier-Zustellung bei finaler Freigabe (E-Mail-Empfänger)
                </label>
                <input type="text" id="completion_recipients" class="form-control"
                       placeholder="isb@firma.de, einkauf@firma.de, compliance@firma.de"
                       value="<?= e(implode(', ', (array) ($defaultPdfConfig['completion_recipients'] ?? []))) ?>">
                <small class="text-muted">Kommagetrennte Liste von E-Mail-Adressen, die das vollständige Freigabedossier bei Genehmigung erhalten.</small>
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-between align-items-center mb-5">
        <a href="/admin/app-procurement/blueprints" class="btn btn-outline">Abbrechen</a>
        <button type="submit" class="btn btn-primary">
            <?= svg_icon('check') ?> Prozess-Blueprint verbindlich speichern
        </button>
    </div>
</form>

<script>
(function () {
    var intakeSchema = <?= json_encode($defaultIntake, JSON_UNESCAPED_UNICODE) ?>;
    var stagesDef = <?= json_encode($defaultStages, JSON_UNESCAPED_UNICODE) ?>;
    var pdfConfig = <?= json_encode($defaultPdfConfig, JSON_UNESCAPED_UNICODE) ?>;

    var intakeContainer = document.getElementById('intake-fields-container');
    var stagesContainer = document.getElementById('stages-container');

    function esc(str) {
        return String(str === null || str === undefined ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function renderIntakeFields() {
        if (!intakeSchema.length) {
            intakeContainer.innerHTML = '<p class="text-muted mb-0">Keine Intake-Felder definiert.</p>';
            return;
        }
        var html = '';
        intakeSchema.forEach(function (f, idx) {
            var optsStr = Array.isArray(f.options)
                ? f.options.map(function (o) { return (o.value || '') + ':' + (o.label || ''); }).join(', ')
                : '';
            var depField = (f.depends_on && f.depends_on.field) ? f.depends_on.field : '';
            var depVal   = (f.depends_on && f.depends_on.value) ? f.depends_on.value : '';

            html += '<div class="card mb-2" style="border:1px solid var(--border-color,#cbd5e1);background:var(--bg-subtle,#f8fafc);padding:0.85rem;">' +
                '<div style="display:grid;grid-template-columns:1fr 1.5fr 1fr auto;gap:0.75rem;align-items:end;">' +
                    '<div><label class="small font-weight-bold">Feld-Key *</label>' +
                    '<input type="text" class="form-control form-control-sm intake-key" data-idx="' + idx + '" value="' + esc(f.key) + '"></div>' +
                    '<div><label class="small font-weight-bold">Anzeige-Label / Frage *</label>' +
                    '<input type="text" class="form-control form-control-sm intake-label" data-idx="' + idx + '" value="' + esc(f.label) + '"></div>' +
                    '<div><label class="small font-weight-bold">Feldtyp</label>' +
                    '<select class="form-control form-control-sm intake-type" data-idx="' + idx + '">' +
                        '<option value="text" ' + (f.type === 'text' ? 'selected' : '') + '>Textfeld (einzeilig)</option>' +
                        '<option value="textarea" ' + (f.type === 'textarea' ? 'selected' : '') + '>Textbereich (mehrzeilig)</option>' +
                        '<option value="select" ' + (f.type === 'select' ? 'selected' : '') + '>Auswahlfeld (Select)</option>' +
                        '<option value="number" ' + (f.type === 'number' ? 'selected' : '') + '>Zahl</option>' +
                    '</select></div>' +
                    '<div><button type="button" class="btn btn-outline btn-sm text-danger btn-del-intake" data-idx="' + idx + '">Entfernen</button></div>' +
                '</div>' +
                '<div style="display:grid;grid-template-columns:1.5fr 1fr 1fr auto;gap:0.75rem;margin-top:0.5rem;align-items:center;">' +
                    '<div><label class="small text-muted">Auswahl-Optionen (Format: <code>wert:Anzeigename, wert2:Name2</code>)</label>' +
                    '<input type="text" class="form-control form-control-sm intake-opts" data-idx="' + idx + '" value="' + esc(optsStr) + '"></div>' +
                    '<div><label class="small text-muted">Hilfetext</label>' +
                    '<input type="text" class="form-control form-control-sm intake-help" data-idx="' + idx + '" value="' + esc(f.help_text || '') + '"></div>' +
                    '<div><label class="small text-muted">Bedingt sichtbar (Feld=Wert)</label>' +
                    '<input type="text" class="form-control form-control-sm intake-dep" data-idx="' + idx + '" placeholder="z.B. deployment_model=saas" value="' + esc(depField ? (depField + '=' + depVal) : '') + '"></div>' +
                    '<div style="padding-top:1.1rem;"><label class="small"><input type="checkbox" class="intake-req" data-idx="' + idx + '" ' + (f.required ? 'checked' : '') + '> Pflicht</label></div>' +
                '</div>' +
            '</div>';
        });
        intakeContainer.innerHTML = html;
    }

    function renderStages() {
        if (!stagesDef.length) {
            stagesContainer.innerHTML = '<p class="text-muted mb-0">Noch keine Phasen definiert.</p>';
            return;
        }
        var html = '';
        stagesDef.forEach(function (st, sIdx) {
            var gates = Array.isArray(st.gates) ? st.gates : [];
            html += '<div class="card mb-3" style="border:2px solid var(--border-color,#cbd5e1);padding:1rem;">' +
                '<div class="flex-between mb-2" style="gap:0.75rem;">' +
                    '<div style="display:flex;gap:0.75rem;flex-grow:1;flex-wrap:wrap;">' +
                        '<input type="text" class="form-control form-control-sm stage-key" data-sidx="' + sIdx + '" style="max-width:200px;font-family:monospace;" value="' + esc(st.stage_key) + '" placeholder="stage_key">' +
                        '<input type="text" class="form-control form-control-sm stage-title" data-sidx="' + sIdx + '" style="max-width:340px;font-weight:600;" value="' + esc(st.title) + '" placeholder="Phasen-Titel">' +
                        '<input type="text" class="form-control form-control-sm stage-desc" data-sidx="' + sIdx + '" style="flex-grow:1;" value="' + esc(st.description || '') + '" placeholder="Beschreibung der Phase">' +
                    '</div>' +
                    '<div style="display:flex;gap:0.4rem;">' +
                        '<button type="button" class="btn btn-outline btn-sm btn-add-gate" data-sidx="' + sIdx + '">+ Prüf-Gate</button>' +
                        '<button type="button" class="btn btn-outline btn-sm text-danger btn-del-stage" data-sidx="' + sIdx + '">Phase löschen</button>' +
                    '</div>' +
                '</div>';

            if (!gates.length) {
                html += '<p class="text-muted small mb-0">Keine Gates in dieser Phase.</p>';
            } else {
                gates.forEach(function (g, gIdx) {
                    var depsStr = Array.isArray(g.depends_on_gate_keys) ? g.depends_on_gate_keys.join(', ') : '';
                    var prefCatsStr = Array.isArray(g.preferred_document_categories) ? g.preferred_document_categories.join(', ') : '';
                    var condStr = '';
                    if (g.condition && g.condition.field) {
                        condStr = g.condition.field + ':' + (g.condition.operator || 'eq') + ':' + (Array.isArray(g.condition.value) ? g.condition.value.join('|') : g.condition.value);
                    }
                    var gFields = Array.isArray(g.form_schema) ? g.form_schema : [];

                    html += '<div class="card mt-2" style="background:var(--bg-subtle,#f8fafc);border:1px solid var(--border-color,#cbd5e1);padding:0.85rem;">' +
                        '<div style="display:grid;grid-template-columns:1fr 1.6fr 1fr 1fr auto;gap:0.6rem;align-items:end;">' +
                            '<div><label class="small font-weight-bold">Gate-Key *</label>' +
                            '<input type="text" class="form-control form-control-sm gate-key" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" value="' + esc(g.gate_key) + '"></div>' +
                            '<div><label class="small font-weight-bold">Fachbereich / Gate-Titel *</label>' +
                            '<input type="text" class="form-control form-control-sm gate-title" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" value="' + esc(g.title) + '"></div>' +
                            '<div><label class="small font-weight-bold">Zuständigkeitstyp</label>' +
                            '<select class="form-control form-control-sm gate-atype" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '">' +
                                '<option value="role" ' + (g.assignee_type === 'role' ? 'selected' : '') + '>Rolle (Role)</option>' +
                                '<option value="service_center" ' + (g.assignee_type === 'service_center' ? 'selected' : '') + '>Service-Center</option>' +
                                '<option value="user" ' + (g.assignee_type === 'user' ? 'selected' : '') + '>Fester Benutzer</option>' +
                            '</select></div>' +
                            '<div><label class="small font-weight-bold">Rolle / Empfänger</label>' +
                            '<input type="text" class="form-control form-control-sm gate-aval" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" value="' + esc(g.assignee_value || 'revisor') + '"></div>' +
                            '<div><button type="button" class="btn btn-outline btn-sm text-danger btn-del-gate" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '">Gate ×</button></div>' +
                        '</div>' +
                        '<div style="display:grid;grid-template-columns:0.8fr 1fr 1fr 1fr 1fr;gap:0.6rem;margin-top:0.5rem;">' +
                            '<div><label class="small text-muted font-weight-bold">Quorum (Stimmen)</label>' +
                            '<input type="number" min="1" max="10" class="form-control form-control-sm gate-quorum" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" value="' + (g.required_approvals_count || 1) + '"></div>' +
                            '<div><label class="small text-muted">SLA-Ziel (Minuten)</label>' +
                            '<input type="number" min="0" step="30" class="form-control form-control-sm gate-sla" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" placeholder="z.B. 1440" value="' + (g.sla_target_minutes || '') + '"></div>' +
                            '<div><label class="small text-muted">Vorausgesetzte Gates (DAG)</label>' +
                            '<input type="text" class="form-control form-control-sm gate-deps" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" placeholder="z.B. gate_architecture" value="' + esc(depsStr) + '"></div>' +
                            '<div><label class="small text-muted">Bedingung (<code>feld:op:wert</code>)</label>' +
                            '<input type="text" class="form-control form-control-sm gate-cond" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" placeholder="intake.processes_personal_data:neq:no" value="' + esc(condStr) + '"></div>' +
                            '<div><label class="small text-muted">KI-Dokumentfokus</label>' +
                            '<input type="text" class="form-control form-control-sm gate-docs" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" placeholder="toms_security, avv_gdpr" value="' + esc(prefCatsStr) + '"></div>' +
                        '</div>' +
                        '<div class="mt-2 pt-2" style="border-top:1px dashed var(--border-color,#cbd5e1);">' +
                            '<div class="flex-between mb-1">' +
                                '<span class="small font-weight-bold">Gate-Checkliste / Prüffragen (' + gFields.length + ')</span>' +
                                '<button type="button" class="btn btn-outline btn-sm btn-add-gate-field" style="padding:0.15rem 0.5rem;font-size:0.75rem;" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '">+ Prüffrage hinzufügen</button>' +
                            '</div>';

                    gFields.forEach(function (gf, fIdx) {
                        var gfOpts = Array.isArray(gf.options)
                            ? gf.options.map(function (o) { return (o.value || '') + ':' + (o.label || ''); }).join(', ')
                            : '';
                        html += '<div style="display:grid;grid-template-columns:1fr 1.5fr 0.8fr 1.4fr auto;gap:0.4rem;margin-bottom:0.35rem;align-items:center;">' +
                            '<input type="text" class="form-control form-control-sm gf-key" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" data-fidx="' + fIdx + '" placeholder="feld_key" value="' + esc(gf.key) + '">' +
                            '<input type="text" class="form-control form-control-sm gf-label" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" data-fidx="' + fIdx + '" placeholder="Prüffrage / Label" value="' + esc(gf.label) + '">' +
                            '<select class="form-control form-control-sm gf-type" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" data-fidx="' + fIdx + '">' +
                                '<option value="select" ' + (gf.type === 'select' ? 'selected' : '') + '>Auswahl</option>' +
                                '<option value="textarea" ' + (gf.type === 'textarea' ? 'selected' : '') + '>Textarea</option>' +
                                '<option value="text" ' + (gf.type === 'text' ? 'selected' : '') + '>Text</option>' +
                            '</select>' +
                            '<input type="text" class="form-control form-control-sm gf-opts" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" data-fidx="' + fIdx + '" placeholder="ok:Erfüllt, nok:Nicht erfüllt" value="' + esc(gfOpts) + '">' +
                            '<button type="button" class="btn btn-outline btn-sm text-danger btn-del-gf" style="padding:0.15rem 0.4rem;" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" data-fidx="' + fIdx + '">×</button>' +
                        '</div>';
                    });

                    html += '</div></div>';
                });
            }
            html += '</div>';
        });
        stagesContainer.innerHTML = html;
    }

    function parseOptionsString(raw) {
        if (!raw || !raw.trim()) return [];
        return raw.split(',').map(function (part) {
            var p = part.trim();
            if (!p) return null;
            var colonPos = p.indexOf(':');
            if (colonPos > -1) {
                return { value: p.substring(0, colonPos).trim(), label: p.substring(colonPos + 1).trim() };
            }
            return { value: p, label: p };
        }).filter(Boolean);
    }

    function syncFromDom() {
        // Sync Intake
        document.querySelectorAll('.intake-key').forEach(function (el) {
            var idx = parseInt(el.getAttribute('data-idx'), 10);
            if (!intakeSchema[idx]) return;
            intakeSchema[idx].key = el.value.trim();
        });
        document.querySelectorAll('.intake-label').forEach(function (el) {
            var idx = parseInt(el.getAttribute('data-idx'), 10);
            if (!intakeSchema[idx]) return;
            intakeSchema[idx].label = el.value.trim();
        });
        document.querySelectorAll('.intake-type').forEach(function (el) {
            var idx = parseInt(el.getAttribute('data-idx'), 10);
            if (!intakeSchema[idx]) return;
            intakeSchema[idx].type = el.value;
        });
        document.querySelectorAll('.intake-opts').forEach(function (el) {
            var idx = parseInt(el.getAttribute('data-idx'), 10);
            if (!intakeSchema[idx]) return;
            var opts = parseOptionsString(el.value);
            if (opts.length) intakeSchema[idx].options = opts;
            else delete intakeSchema[idx].options;
        });
        document.querySelectorAll('.intake-help').forEach(function (el) {
            var idx = parseInt(el.getAttribute('data-idx'), 10);
            if (!intakeSchema[idx]) return;
            intakeSchema[idx].help_text = el.value.trim();
        });
        document.querySelectorAll('.intake-dep').forEach(function (el) {
            var idx = parseInt(el.getAttribute('data-idx'), 10);
            if (!intakeSchema[idx]) return;
            var v = el.value.trim();
            if (v.indexOf('=') > 0) {
                var parts = v.split('=');
                intakeSchema[idx].depends_on = { field: parts[0].trim(), value: parts.slice(1).join('=').trim() };
            } else {
                delete intakeSchema[idx].depends_on;
            }
        });
        document.querySelectorAll('.intake-req').forEach(function (el) {
            var idx = parseInt(el.getAttribute('data-idx'), 10);
            if (!intakeSchema[idx]) return;
            intakeSchema[idx].required = el.checked;
        });

        // Sync Stages & Gates
        document.querySelectorAll('.stage-key').forEach(function (el) {
            var s = parseInt(el.getAttribute('data-sidx'), 10);
            if (stagesDef[s]) stagesDef[s].stage_key = el.value.trim();
        });
        document.querySelectorAll('.stage-title').forEach(function (el) {
            var s = parseInt(el.getAttribute('data-sidx'), 10);
            if (stagesDef[s]) stagesDef[s].title = el.value.trim();
        });
        document.querySelectorAll('.stage-desc').forEach(function (el) {
            var s = parseInt(el.getAttribute('data-sidx'), 10);
            if (stagesDef[s]) stagesDef[s].description = el.value.trim();
        });

        document.querySelectorAll('.gate-key').forEach(function (el) {
            var s = parseInt(el.getAttribute('data-sidx'), 10);
            var g = parseInt(el.getAttribute('data-gidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g]) stagesDef[s].gates[g].gate_key = el.value.trim();
        });
        document.querySelectorAll('.gate-title').forEach(function (el) {
            var s = parseInt(el.getAttribute('data-sidx'), 10);
            var g = parseInt(el.getAttribute('data-gidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g]) stagesDef[s].gates[g].title = el.value.trim();
        });
        document.querySelectorAll('.gate-atype').forEach(function (el) {
            var s = parseInt(el.getAttribute('data-sidx'), 10);
            var g = parseInt(el.getAttribute('data-gidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g]) stagesDef[s].gates[g].assignee_type = el.value;
        });
        document.querySelectorAll('.gate-aval').forEach(function (el) {
            var s = parseInt(el.getAttribute('data-sidx'), 10);
            var g = parseInt(el.getAttribute('data-gidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g]) stagesDef[s].gates[g].assignee_value = el.value.trim();
        });
        document.querySelectorAll('.gate-deps').forEach(function (el) {
            var s = parseInt(el.getAttribute('data-sidx'), 10);
            var g = parseInt(el.getAttribute('data-gidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g]) {
                stagesDef[s].gates[g].depends_on_gate_keys = el.value.split(',').map(function (x) { return x.trim(); }).filter(Boolean);
            }
        });
        document.querySelectorAll('.gate-cond').forEach(function (el) {
            var s = parseInt(el.getAttribute('data-sidx'), 10);
            var g = parseInt(el.getAttribute('data-gidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g]) {
                var raw = el.value.trim();
                var parts = raw.split(':');
                if (parts.length >= 3) {
                    var valRaw = parts.slice(2).join(':').trim();
                    stagesDef[s].gates[g].condition = {
                        field: parts[0].trim(),
                        operator: parts[1].trim(),
                        value: valRaw.indexOf('|') > -1 ? valRaw.split('|') : valRaw
                    };
                } else {
                    stagesDef[s].gates[g].condition = null;
                }
            }
        });
        document.querySelectorAll('.gate-docs').forEach(function (el) {
            var s = parseInt(el.getAttribute('data-sidx'), 10);
            var g = parseInt(el.getAttribute('data-gidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g]) {
                stagesDef[s].gates[g].preferred_document_categories = el.value.split(',').map(function (x) { return x.trim(); }).filter(Boolean);
            }
        });
        document.querySelectorAll('.gate-quorum').forEach(function (el) {
            var s = parseInt(el.getAttribute('data-sidx'), 10);
            var g = parseInt(el.getAttribute('data-gidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g]) {
                stagesDef[s].gates[g].required_approvals_count = Math.max(1, parseInt(el.value, 10) || 1);
            }
        });
        document.querySelectorAll('.gate-sla').forEach(function (el) {
            var s = parseInt(el.getAttribute('data-sidx'), 10);
            var g = parseInt(el.getAttribute('data-gidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g]) {
                var v = parseInt(el.value, 10);
                stagesDef[s].gates[g].sla_target_minutes = (v > 0) ? v : null;
            }
        });

        document.querySelectorAll('.gf-key').forEach(function (el) {
            var s = parseInt(el.getAttribute('data-sidx'), 10);
            var g = parseInt(el.getAttribute('data-gidx'), 10);
            var f = parseInt(el.getAttribute('data-fidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g] && stagesDef[s].gates[g].form_schema[f]) {
                stagesDef[s].gates[g].form_schema[f].key = el.value.trim();
            }
        });
        document.querySelectorAll('.gf-label').forEach(function (el) {
            var s = parseInt(el.getAttribute('data-sidx'), 10);
            var g = parseInt(el.getAttribute('data-gidx'), 10);
            var f = parseInt(el.getAttribute('data-fidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g] && stagesDef[s].gates[g].form_schema[f]) {
                stagesDef[s].gates[g].form_schema[f].label = el.value.trim();
            }
        });
        document.querySelectorAll('.gf-type').forEach(function (el) {
            var s = parseInt(el.getAttribute('data-sidx'), 10);
            var g = parseInt(el.getAttribute('data-gidx'), 10);
            var f = parseInt(el.getAttribute('data-fidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g] && stagesDef[s].gates[g].form_schema[f]) {
                stagesDef[s].gates[g].form_schema[f].type = el.value;
            }
        });
        document.querySelectorAll('.gf-opts').forEach(function (el) {
            var s = parseInt(el.getAttribute('data-sidx'), 10);
            var g = parseInt(el.getAttribute('data-gidx'), 10);
            var f = parseInt(el.getAttribute('data-fidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g] && stagesDef[s].gates[g].form_schema[f]) {
                var opts = parseOptionsString(el.value);
                if (opts.length) stagesDef[s].gates[g].form_schema[f].options = opts;
                else delete stagesDef[s].gates[g].form_schema[f].options;
            }
        });

        var recEl = document.getElementById('completion_recipients');
        var recList = recEl ? recEl.value.split(',').map(function (x) { return x.trim(); }).filter(Boolean) : [];

        pdfConfig = {
            include_intake: document.getElementById('pdf_inc_intake').checked,
            include_gate_details: document.getElementById('pdf_inc_gates').checked,
            include_conditions_summary: document.getElementById('pdf_inc_cond').checked,
            include_signature_block: document.getElementById('pdf_inc_sig').checked,
            footer_text: document.getElementById('pdf_footer_text').value.trim(),
            completion_recipients: recList
        };

        document.getElementById('intake_form_schema_json').value = JSON.stringify(intakeSchema);
        document.getElementById('stages_definition_json').value = JSON.stringify(stagesDef);
        document.getElementById('pdf_config_json').value = JSON.stringify(pdfConfig);
    }

    document.getElementById('btn-add-intake-field').addEventListener('click', function () {
        syncFromDom();
        intakeSchema.push({
            key: 'custom_question_' + (intakeSchema.length + 1),
            label: 'Neue Fachfrage an den Antragsteller',
            type: 'text',
            required: false,
            help_text: ''
        });
        renderIntakeFields();
        syncFromDom();
    });

    document.getElementById('btn-add-stage').addEventListener('click', function () {
        syncFromDom();
        var nextNum = stagesDef.length + 1;
        stagesDef.push({
            stage_key: 'stage_' + nextNum,
            title: 'Phase ' + nextNum + ': Weitere Prüfphase',
            description: '',
            gates: [
                {
                    gate_key: 'gate_custom_' + nextNum,
                    title: 'Neues Fachbereichs-Gate',
                    assignee_type: 'role',
                    assignee_value: 'revisor',
                    required: true,
                    depends_on_gate_keys: [],
                    condition: null,
                    preferred_document_categories: ['toms_security'],
                    form_schema: [
                        {
                            key: 'check_result_' + nextNum,
                            label: 'Fachliche Bewertung',
                            type: 'select',
                            required: true,
                            options: [
                                { value: 'ok', label: 'Anforderungen erfüllt' },
                                { value: 'conditions', label: 'Nur unter Auflagen' }
                            ]
                        }
                    ]
                }
            ]
        });
        renderStages();
        syncFromDom();
    });

    document.addEventListener('click', function (ev) {
        var t = ev.target;
        if (t.classList.contains('btn-del-intake')) {
            syncFromDom();
            intakeSchema.splice(parseInt(t.getAttribute('data-idx'), 10), 1);
            renderIntakeFields();
            syncFromDom();
        } else if (t.classList.contains('btn-del-stage')) {
            syncFromDom();
            stagesDef.splice(parseInt(t.getAttribute('data-sidx'), 10), 1);
            renderStages();
            syncFromDom();
        } else if (t.classList.contains('btn-add-gate')) {
            syncFromDom();
            var sIdx = parseInt(t.getAttribute('data-sidx'), 10);
            stagesDef[sIdx].gates.push({
                gate_key: 'gate_' + (sIdx + 1) + '_' + (stagesDef[sIdx].gates.length + 1),
                title: 'Weiteres Prüf-Gate',
                assignee_type: 'role',
                assignee_value: 'revisor',
                required: true,
                depends_on_gate_keys: [],
                condition: null,
                preferred_document_categories: ['general'],
                form_schema: []
            });
            renderStages();
            syncFromDom();
        } else if (t.classList.contains('btn-del-gate')) {
            syncFromDom();
            var sIdx2 = parseInt(t.getAttribute('data-sidx'), 10);
            var gIdx2 = parseInt(t.getAttribute('data-gidx'), 10);
            stagesDef[sIdx2].gates.splice(gIdx2, 1);
            renderStages();
            syncFromDom();
        } else if (t.classList.contains('btn-add-gate-field')) {
            syncFromDom();
            var sIdx3 = parseInt(t.getAttribute('data-sidx'), 10);
            var gIdx3 = parseInt(t.getAttribute('data-gidx'), 10);
            if (!Array.isArray(stagesDef[sIdx3].gates[gIdx3].form_schema)) {
                stagesDef[sIdx3].gates[gIdx3].form_schema = [];
            }
            var nextF = stagesDef[sIdx3].gates[gIdx3].form_schema.length + 1;
            stagesDef[sIdx3].gates[gIdx3].form_schema.push({
                key: 'gate_q_' + nextF,
                label: 'Neue Prüffrage #' + nextF,
                type: 'select',
                required: true,
                options: [
                    { value: 'ok', label: 'Konform / Erfüllt' },
                    { value: 'conditions', label: 'Mit Auflagen' }
                ]
            });
            renderStages();
            syncFromDom();
        } else if (t.classList.contains('btn-del-gf')) {
            syncFromDom();
            var sIdx4 = parseInt(t.getAttribute('data-sidx'), 10);
            var gIdx4 = parseInt(t.getAttribute('data-gidx'), 10);
            var fIdx4 = parseInt(t.getAttribute('data-fidx'), 10);
            stagesDef[sIdx4].gates[gIdx4].form_schema.splice(fIdx4, 1);
            renderStages();
            syncFromDom();
        }
    });

    document.getElementById('blueprint-designer-form').addEventListener('submit', function () {
        syncFromDom();
    });

    renderIntakeFields();
    renderStages();
})();
</script>

