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
        'stage_key' => 'stage_1_architecture',
        'title' => 'Phase 1: Vorprüfung & IT-Architektur',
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
                'default_test_cases' => [],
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
                'default_test_cases' => [],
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
                'default_test_cases' => [],
            ],
        ],
    ],
    [
        'stage_key' => 'stage_3_testing',
        'title' => 'Phase 3: Test, Integration & Qualitätssicherung',
        'description' => 'Parallele Durchführung von technischem Test durch das Service-Center sowie fachlicher Integration und Funktion durch den Antragsteller.',
        'gates' => [
            [
                'gate_key' => 'test_technical',
                'title' => 'Technischer Test & Systemstabilität',
                'assignee_type' => 'service_center',
                'assignee_value' => 'selected',
                'required' => true,
                'depends_on_gate_keys' => ['gate_isb', 'gate_dsb'],
                'condition' => null,
                'preferred_document_categories' => ['architecture_diagram', 'product_sheet'],
                'form_schema' => [
                    [
                        'key' => 'tech_test_summary',
                        'label' => 'Zusammenfassung des technischen Tests',
                        'type' => 'textarea',
                        'required' => true,
                        'placeholder' => 'Bewertung von Authentifizierung, SSO, Netzwerkverbindung, Stabilität und Bereitstellung',
                    ],
                ],
                'default_test_cases' => [
                    ['title' => 'SSO- & MFA-Authentifizierung', 'expected' => 'Erfolgreicher Login via Unternehmens-SSO (OIDC/SAML)'],
                    ['title' => 'Netzwerk- & Firewall-Konnektivität', 'expected' => 'Vollständige Erreichbarkeit aller benötigten Endpunkte/Ports'],
                    ['title' => 'Berechtigungs- & Rollenmodell', 'expected' => 'Rollenkonzept entspricht Minimal-Privilegien und greift fehlerfrei'],
                ],
            ],
            [
                'gate_key' => 'test_functional_integration',
                'title' => 'Fachliche Integration & Schnittstellen',
                'assignee_type' => 'requester',
                'assignee_value' => 'requester',
                'required' => true,
                'depends_on_gate_keys' => ['gate_isb', 'gate_dsb'],
                'condition' => null,
                'preferred_document_categories' => ['product_sheet'],
                'form_schema' => [
                    [
                        'key' => 'integration_test_summary',
                        'label' => 'Zusammenfassung der Integrationsprüfung',
                        'type' => 'textarea',
                        'required' => true,
                        'placeholder' => 'Bewertung des Datenflusses und Schnittstellen zu vor- und nachgelagerten Systemen',
                    ],
                ],
                'default_test_cases' => [
                    ['title' => 'End-to-End Datenfluss & Schnittstellen', 'expected' => 'Datenaustausch mit vor- und nachgelagerten Systemen funktioniert'],
                    ['title' => 'Import- & Exportfunktionen', 'expected' => 'Dateiexporte und -importe werden korrekt und vollständig verarbeitet'],
                ],
            ],
            [
                'gate_key' => 'test_functional_features',
                'title' => 'Fachliche Funktion & Kernanwendungsfälle',
                'assignee_type' => 'requester',
                'assignee_value' => 'requester',
                'required' => true,
                'depends_on_gate_keys' => ['gate_isb', 'gate_dsb'],
                'condition' => null,
                'preferred_document_categories' => ['product_sheet'],
                'form_schema' => [
                    [
                        'key' => 'functional_test_summary',
                        'label' => 'Zusammenfassung der Funktionsprüfung',
                        'type' => 'textarea',
                        'required' => true,
                        'placeholder' => 'Bewertung der Fachlogik, Usability und Eignung für den Fachbereich',
                    ],
                ],
                'default_test_cases' => [
                    ['title' => 'Kern-Geschäftslogik & Workflows', 'expected' => 'Fachliche Standard-Workflows lassen sich fehlerfrei durchführen'],
                    ['title' => 'Benutzeroberfläche & Usability', 'expected' => 'UI entspricht den fachlichen Anforderungen und Erwartungen'],
                ],
            ],
        ],
    ],
    [
        'stage_key' => 'stage_4_commercial',
        'title' => 'Phase 4: Einkauf, Lizenzmodell & Budgetfreigabe',
        'description' => 'Kaufmännische Prüfung, Vertragsverhandlung und Budgetfreigabe.',
        'gates' => [
            [
                'gate_key' => 'gate_commercial',
                'title' => 'Einkauf, Vertragsprüfung & Budgetfreigabe',
                'assignee_type' => 'role',
                'assignee_value' => 'teamlead',
                'required' => true,
                'depends_on_gate_keys' => ['test_technical', 'test_functional_integration', 'test_functional_features'],
                'condition' => null,
                'preferred_document_categories' => ['offer'],
                'form_schema' => [
                    [
                        'key' => 'commercial_terms_ok',
                        'label' => 'Kaufmännische und lizenzrechtliche Prüfung erfolgreich?',
                        'type' => 'select',
                        'required' => true,
                        'options' => [
                            ['value' => 'approved', 'label' => 'Freigegeben'],
                            ['value' => 'renegotiate', 'label' => 'Nachverhandlung erforderlich'],
                        ],
                    ],
                ],
                'default_test_cases' => [],
            ],
        ],
    ],
];

$defaultGovernance = $blueprint !== null
    ? $blueprint->governanceFormSchema
    : \App\Services\AppProcurementBlueprintService::getDefaultGovernanceFormSchema();

$defaultPdfConfig = $blueprint !== null ? $blueprint->pdfConfig : [
    'completion_recipients' => [],
];

$formAction = $isEdit && $blueprint !== null
    ? '/admin/app-procurement/blueprints/' . $blueprint->id
    : '/admin/app-procurement/blueprints';
?>

<div class="mb-3 flex-between" style="flex-wrap:wrap;gap:0.5rem;">
    <div class="d-flex align-items-center gap-2">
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
    <div class="d-flex align-items-center gap-1" style="background:var(--bg-subtle,#f1f5f9);padding:3px;border-radius:6px;border:1px solid var(--border-color,#cbd5e1);">
        <button type="button" class="btn btn-sm btn-primary" id="btn-mode-visual" style="padding:0.25rem 0.65rem;">
            🎨 Visueller Designer
        </button>
        <button type="button" class="btn btn-sm btn-outline" id="btn-mode-json" style="padding:0.25rem 0.65rem;border:none;background:transparent;">
            { } JSON-Code-Editor
        </button>
    </div>
</div>

<form method="post" action="<?= e($formAction) ?>" id="blueprint-designer-form">
    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
    <input type="hidden" name="governance_form_schema_json" id="governance_form_schema_json" value="<?= e((string) json_encode($defaultGovernance, JSON_UNESCAPED_UNICODE)) ?>">
    <input type="hidden" name="intake_form_schema_json" id="intake_form_schema_json" value="<?= e((string) json_encode($defaultIntake, JSON_UNESCAPED_UNICODE)) ?>">
    <input type="hidden" name="stages_definition_json" id="stages_definition_json" value="<?= e((string) json_encode($defaultStages, JSON_UNESCAPED_UNICODE)) ?>">
    <input type="hidden" name="pdf_config_json" id="pdf_config_json" value="<?= e((string) json_encode($defaultPdfConfig, JSON_UNESCAPED_UNICODE)) ?>">

    <!-- 1. Stammdaten -->
    <div class="card mb-4">
        <div class="card-header flex-between">
            <h2 class="h4 mb-0">
                <?= $isEdit ? 'Prozess-Blueprint bearbeiten: ' . e($blueprint->name ?? '') : 'Neuen Beschaffungs-Blueprint konfigurieren' ?>
            </h2>
            <span class="badge badge-info" id="active-mode-badge">Visueller Designer</span>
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

            <?php
            $currentScId = $blueprint?->defaultServiceCenterId ?? 1;
            $allowedScIds = $blueprint?->allowedServiceCenterIds ?? [];
            if ($allowedScIds === []) {
                $allowedScIds = array_map(fn($sc) => (int)$sc->id, $serviceCenters ?? []);
            }
            ?>
            <div class="form-group mb-3">
                <label class="font-weight-bold">Freigegebene Service-Center (Whitelist für Antragsteller) *</label>
                <div class="small text-muted mb-2">
                    Legen Sie fest, welche Service-Center bei Anträgen für diesen Blueprint gewählt werden dürfen.
                    Das unten ausgewählte Standard-Service-Center muss zwingend zu den freigegebenen Service-Centern gehören.
                </div>
                <div class="mb-2" style="display:flex;gap:0.5rem;">
                    <button type="button" class="btn btn-outline btn-sm" id="btn-sc-select-all">Alle auswählen</button>
                    <button type="button" class="btn btn-outline btn-sm" id="btn-sc-invert">Auswahl umkehren</button>
                </div>
                <div style="display:grid;grid-template-columns:repeat(auto-fill, minmax(260px, 1fr));gap:0.5rem;padding:0.75rem;background:var(--bg-subtle,#f8fafc);border:1px solid var(--border-color,#cbd5e1);border-radius:4px;">
                    <?php foreach ($serviceCenters as $sc): ?>
                        <?php $isScChecked = in_array((int)$sc->id, $allowedScIds, true); ?>
                        <label class="mb-0" style="cursor:pointer;display:flex;align-items:center;gap:0.5rem;">
                            <input type="checkbox" name="allowed_service_center_ids[]" class="allowed-sc-checkbox" value="<?= e((string)$sc->id) ?>" data-name="<?= e($sc->name) ?>" <?= $isScChecked ? 'checked' : '' ?>>
                            <span><?= e($sc->name) ?><?= !empty($sc->codePrefix) ? ' (' . e($sc->codePrefix) . ')' : '' ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="bp_sc">Federführendes Standard-Service-Center *</label>
                    <select id="bp_sc" name="default_service_center_id" class="form-control" required>
                        <?php foreach ($serviceCenters as $sc): ?>
                            <option value="<?= e((string) $sc->id) ?>" <?= ($currentScId === (int)$sc->id) ? 'selected' : '' ?>>
                                <?= e($sc->name) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted">Standard-Service-Center, das im Antragsformular vorbelegt wird. Muss aus den freigegebenen SCs stammen.</small>
                </div>
                <div class="form-group">
                    <label for="bp_ci_type">Standard CMDB-Gerätetyp (CI-Typ) *</label>
                    <select id="bp_ci_type" name="default_ci_type" class="form-control" required>
                        <?php
                        $ciCases = isset($ciTypes) && is_array($ciTypes) ? $ciTypes : \App\Enums\CiType::cases();
                        $currentCiType = $blueprint?->defaultCiType ?? 'software';
                        ?>
                        <?php foreach ($ciCases as $ct): ?>
                            <option value="<?= e($ct->value) ?>" <?= ($currentCiType === $ct->value) ? 'selected' : '' ?>>
                                <?= e($ct->label()) ?> (<?= e($ct->value) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted">Standard-Gerätetyp, der im Antragsformular vorbelegt und beim Go-Live in der CMDB erzeugt wird.</small>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="bp_status">Status</label>
                    <select id="bp_status" name="is_active" class="form-control">
                        <option value="1" <?= ($blueprint === null || $blueprint->isActive) ? 'selected' : '' ?>>Aktiv (für Antragsteller wählbar)</option>
                        <option value="0" <?= ($blueprint !== null && !$blueprint->isActive) ? 'selected' : '' ?>>Inaktiv (Entwurf / Archiviert)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="bp_notification_recipients">Zusätzliche Abschluss-Verteiler (optional)</label>
                    <input type="text" id="bp_notification_recipients" name="notification_recipients" class="form-control"
                           value="<?= e(implode(', ', $blueprint?->notificationRecipients ?? [])) ?>"
                           placeholder="einkauf@firma.de, controlling@firma.de">
                    <small class="text-muted">E-Mail-Verteiler (Komma-getrennt), die bei finaler Freigabe automatisch informiert werden.</small>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="bp_target_completion_days">SLA-Gesamtlaufzeit (Werktage)</label>
                    <input type="number" id="bp_target_completion_days" name="target_completion_days" class="form-control" min="1" max="365"
                           value="<?= e((string) ($blueprint?->targetCompletionDays ?? '')) ?>"
                           placeholder="z. B. 20">
                    <small class="text-muted">Gesamtziel für den Beschaffungsantrag in Werktagen.</small>
                </div>
                <div class="form-group">
                    <label for="bp_sla_profile">SLA-Arbeitszeit- &amp; Feiertagskalender</label>
                    <select id="bp_sla_profile" name="sla_profile_id" class="form-control">
                        <option value="">Standard (Mo–Fr 08:00–17:00 Uhr, Bundesfeiertage)</option>
                        <?php if (isset($slaProfiles) && is_array($slaProfiles)): ?>
                            <?php foreach ($slaProfiles as $sp): ?>
                                <option value="<?= e((string) $sp->id) ?>" <?= ($blueprint?->slaProfileId === $sp->id) ? 'selected' : '' ?>>
                                    <?= e($sp->name) ?> (<?= e($sp->timezone) ?>)
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                    <small class="text-muted">Grundlage zur Netto-Berechnung von Werktagen und Gate-SLAs.</small>
                </div>
            </div>

            <div class="form-group mb-0">
                <label for="bp_desc">Beschreibung für Antragsteller</label>
                <textarea id="bp_desc" name="description" class="form-control" rows="2"
                          placeholder="Kurze Erläuterung, für welche Art von Software- oder Cloud-Beschaffung dieser Prozess genutzt wird..."><?= e($blueprint->description ?? '') ?></textarea>
            </div>
        </div>
    </div>

    <!-- JSON-Code-Editor Modus -->
    <div id="json-designer-section" class="card mb-4" style="display:none;">
        <div class="card-header flex-between" style="flex-wrap:wrap;gap:0.5rem;">
            <div>
                <h3 class="h5 mb-0">{ } Vollständige Prozess-Blueprint-Definition (JSON)</h3>
                <small class="text-muted">Direkte Bearbeitung aller Phasen, Gates, DAG-Abhängigkeiten, Checklisten, Governance- und Intake-Felder sowie PDF-Einstellungen.</small>
            </div>
            <div class="d-flex align-items-center gap-2">
                <button type="button" class="btn btn-outline btn-sm" id="btn-json-beautify" title="JSON mit 2 Leerzeichen formatieren">
                    ✨ Formatieren
                </button>
                <button type="button" class="btn btn-outline btn-sm" id="btn-json-validate" title="JSON-Syntax prüfen">
                    🔍 Prüfen
                </button>
                <button type="button" class="btn btn-outline btn-sm" id="btn-json-copy" title="In Zwischenablage kopieren">
                    📋 Kopieren
                </button>
            </div>
        </div>
        <div class="card-body">
            <div id="json-editor-alert" class="alert alert-danger mb-3" style="display:none;"></div>
            <div id="json-editor-success" class="alert alert-success mb-3" style="display:none;"></div>
            <div class="form-group mb-0">
                <textarea id="raw-blueprint-json" class="form-control" style="font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;font-size:0.85rem;line-height:1.45;min-height:580px;white-space:pre;tab-size:2;background:#f8fafc;border:1px solid var(--border-color,#cbd5e1);" spellcheck="false" placeholder="Lade Blueprint-JSON..."></textarea>
            </div>
            <small class="text-muted d-block mt-2">
                ℹ️ Das JSON umfasst die Schlüssel <code>stages</code> (Phasen &amp; DAG-Gates), <code>governance_form_schema</code> (Schritt 2 Baukasten), <code>intake_form_schema</code> (Fachfragen) und <code>pdf_config</code> (Abschluss-Zustellung). Beim Wechsel zurück in den visuellen Modus oder beim Speichern wird die Syntax automatisch validiert und in die Formularfelder übernommen.
            </small>
        </div>
    </div>

    <!-- Visueller Designer (Bereiche 2 bis 5) -->
    <div id="visual-designer-sections">
        <!-- 2. Verantwortlichkeiten, Mengengerüst & Budget (Schritt 2 Baukasten) -->
        <div class="card mb-4">
            <div class="card-header flex-between">
                <div>
                    <h3 class="h5 mb-0">2. Verantwortlichkeiten, Mengengerüst &amp; Budget (Schritt 2 Baukasten)</h3>
                    <small class="text-muted">Konfigurieren Sie die Felder für Schritt 2 (Standardfelder anpassen oder entfernen, Pflichtfeld-Status steuern oder eigene Zusatzfelder wie Kostenstellen, Projektcodes etc. ergänzen).</small>
                </div>
            </div>
            <div class="card-body">
                <div id="gov-fields-container"></div>
                <div class="mt-3 d-flex align-items-center gap-2" id="gov-fields-actions">
                    <button type="button" class="btn btn-outline-primary btn-sm w-100" id="btn-add-gov-field" style="border:2px dashed var(--border-color,#cbd5e1);background:var(--bg-surface,#fff);padding:0.5rem;font-weight:500;">
                        + Zusatzfeld für Schritt 2 hinzufügen
                    </button>
                    <select id="select-add-standard-gov-field" class="form-control form-control-sm" style="width:auto;display:none;min-width:240px;">
                        <option value="">+ Standardfeld wieder hinzufügen...</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- 3. Dynamischer Intake-Fragebogen -->
        <div class="card mb-4">
            <div class="card-header flex-between">
                <div>
                    <h3 class="h5 mb-0">3. Fachlicher &amp; regulatorischer Erstfragebogen (Intake Schema)</h3>
                    <small class="text-muted">Diese Fragen beantwortet der Antragsteller (auf Wunsch per KI-Vorbefüllung aus Produktblättern/Angeboten).</small>
                </div>
            </div>
            <div class="card-body">
                <div id="intake-fields-container"></div>
                <div class="mt-3">
                    <button type="button" class="btn btn-outline-primary btn-sm w-100" id="btn-add-intake-field" style="border:2px dashed var(--border-color,#cbd5e1);background:var(--bg-surface,#fff);padding:0.5rem;font-weight:500;">
                        + Intake-Frage hinzufügen
                    </button>
                </div>
            </div>
        </div>

        <!-- 4. Phasen (Stages) & Fachbereichs-Prüf-Gates (DAG + KI-Dokumentenbezug) -->
        <div class="card mb-4">
            <div class="card-header flex-between" style="flex-wrap:wrap;gap:0.5rem;">
                <div>
                    <h3 class="h5 mb-0">4. Prozess-Phasen (Stages) &amp; Fachbereichs-Prüf-Gates (DAG)</h3>
                    <small class="text-muted">Definieren Sie Phasen, parallele oder abhängige Prüf-Gates (DAG), Aktivierungsbedingungen, KI-Dokumentfokus und spezifische Gate-Checklisten.</small>
                </div>
                <div>
                    <button type="button" class="btn btn-outline btn-sm" id="btn-toggle-dag-graph">
                        🗺️ DAG-Ablaufgraph visualisieren
                    </button>
                </div>
            </div>
            <div class="card-body">
                <div id="dag-graph-wrapper" class="mb-4 p-3" style="display:none;background:#f8fafc;border:1px solid var(--border-color,#cbd5e1);border-radius:6px;"></div>
                <div id="stages-container"></div>
                <div class="mt-3 d-flex flex-column gap-2" id="stages-footer-actions">
                    <button type="button" class="btn btn-outline-primary btn-sm w-100" id="btn-add-stage" style="border:2px dashed var(--border-color,#cbd5e1);background:var(--bg-surface,#fff);padding:0.65rem;font-weight:600;">
                        + Neue Prozess-Phase (Stage) hinzufügen
                    </button>
                    <div class="text-center">
                        <button type="button" class="btn btn-link btn-sm text-muted" id="btn-insert-standard-test-stage" title="Fügt die standardisierte Test- &amp; Qualitätssicherungs-Phase (F-047) mit den 3 Gates und Standard-Testfällen mit einem Klick ein">
                            🧪 Vorlage: Standard-Testphase (F-047) einfügen
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- 5. Abschluss & Benachrichtigungen -->
        <div class="card mb-4">
            <div class="card-header">
                <h3 class="h5 mb-0">5. Abschluss &amp; Benachrichtigungen</h3>
            </div>
            <div class="card-body">
                <div class="alert alert-info mb-3" style="font-size:0.875rem;">
                    ℹ️ Das PDF-Compliance- &amp; Freigabedossier wird automatisch nach dem organisationsweit einheitlichen Vollständigkeitsstandard generiert. Dokumententitel, Untertitel und Fußzeile werden zentral in den <a href="/admin/settings?tab=procurement" class="alert-link" target="_blank">Systemeinstellungen</a> gepflegt.
                </div>
                <div class="form-group mb-0">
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
    </div>

    <div class="d-flex justify-content-between align-items-center mb-5">
        <a href="/admin/app-procurement/blueprints" class="btn btn-outline">Abbrechen</a>
        <button type="submit" class="btn btn-primary">
            <?= svg_icon('check') ?> Prozess-Blueprint verbindlich speichern
        </button>
    </div>
</form>

<!-- Modal: Hilfe zu Gate- & Intake-Bedingungen -->
<div id="modal-condition-help" style="display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.5);align-items:center;justify-content:center;z-index:9999;">
    <div style="background:#fff;border-radius:8px;max-width:720px;width:95%;max-height:90vh;overflow-y:auto;padding:1.5rem;box-shadow:0 10px 25px rgba(0,0,0,0.2);">
        <div class="flex-between mb-3">
            <h3 class="h5 mb-0 font-weight-bold">ℹ️ Anleitung: Bedingte Aktivierung &amp; Operatoren</h3>
            <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('modal-condition-help').style.display='none'">&times;</button>
        </div>
        <p class="small text-muted mb-3">
            Mit einer Bedingung wird ein Prüf-Gate nur dann zur Pflichtprüfung aktiviert (bzw. eine Intake-Frage eingeblendet), wenn die Antragsdaten die konfigurierte Regel erfüllen.
            Trifft die Bedingung nicht zu, wird das Gate beim Start des Verfahrens automatisch übersprungen (<em>„Nicht erforderlich / Übersprungen“</em>).
        </p>

        <h4 class="h6 font-weight-bold mb-1">Visueller Bedingungs-Builder</h4>
        <p class="small text-muted mb-3">
            Der Blueprint-Designer bietet für jede Bedingung eine geführte 3-teilige Maske:
            <strong>1. Feld-Auswahl</strong> (Antrags-Stammdaten, Governance-Felder oder Intake-Fragen),
            <strong>2. Operator</strong> und
            <strong>3. Vergleichswert</strong> (bei Feldern mit festen Auswahloptionen automatisch als Dropdown).
        </p>

        <h4 class="h6 font-weight-bold mb-1">Verfügbare Operatoren</h4>
        <div class="table-responsive mb-3">
            <table class="table table-sm table-bordered small mb-0">
                <thead class="thead-light">
                    <tr>
                        <th style="width:25%;">Operator</th>
                        <th style="width:35%;">Bedeutung</th>
                        <th style="width:40%;">Beispiel</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><code>ist gleich (=)</code></td>
                        <td>Wert entspricht exakt dem Vergleichswert</td>
                        <td><code>Verarbeitet personenbezogene Daten? = Ja</code></td>
                    </tr>
                    <tr>
                        <td><code>ist ungleich (≠)</code></td>
                        <td>Wert weicht vom Vergleichswert ab</td>
                        <td><code>Betriebsmodell ≠ On-Premise</code></td>
                    </tr>
                    <tr>
                        <td><code>ist einer von (Liste)</code></td>
                        <td>Wert ist in Pipe-Liste enthalten (z. B. <code>saas|hybrid</code>)</td>
                        <td><code>Betriebsmodell ∈ saas|hybrid</code></td>
                    </tr>
                    <tr>
                        <td><code>ist keiner von (Liste)</code></td>
                        <td>Wert ist nicht in der Liste enthalten</td>
                        <td><code>Hosting-Region ∉ de|eu</code></td>
                    </tr>
                    <tr>
                        <td><code>größer als (&gt;)</code></td>
                        <td>Numerisch größer als der Schwellenwert</td>
                        <td><code>Jahreskosten &gt; 50000</code></td>
                    </tr>
                    <tr>
                        <td><code>größer oder gleich (≥)</code></td>
                        <td>Numerisch größer oder gleich dem Schwellenwert</td>
                        <td><code>Benutzeranzahl ≥ 50</code></td>
                    </tr>
                    <tr>
                        <td><code>kleiner als (&lt;)</code></td>
                        <td>Numerisch kleiner als der Schwellenwert</td>
                        <td><code>Einmalkosten &lt; 10000</code></td>
                    </tr>
                    <tr>
                        <td><code>kleiner oder gleich (≤)</code></td>
                        <td>Numerisch kleiner oder gleich dem Schwellenwert</td>
                        <td><code>Benutzeranzahl ≤ 10</code></td>
                    </tr>
                    <tr>
                        <td><code>ist ausgefüllt</code></td>
                        <td>Feld wurde befüllt / ist nicht leer (kein Wert erforderlich)</td>
                        <td><code>Fachlicher Nutzen ist ausgefüllt</code></td>
                    </tr>
                    <tr>
                        <td><code>ist leer</code></td>
                        <td>Feld ist nicht befüllt / leer (kein Wert erforderlich)</td>
                        <td><code>Altsystem ist leer</code></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="d-flex justify-content-end">
            <button type="button" class="btn btn-primary btn-sm" onclick="document.getElementById('modal-condition-help').style.display='none'">Verstanden &amp; Schließen</button>
        </div>
    </div>
</div>

<!-- Modal: Vorausgesetzte Gates (DAG) Auswahldialog -->
<div id="modal-gate-deps" style="display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.5);align-items:center;justify-content:center;z-index:9999;">
    <div style="background:#fff;border-radius:8px;max-width:1400px;width:95vw;height:90vh;display:flex;flex-direction:column;box-shadow:0 10px 25px rgba(0,0,0,0.2);">
        <div class="flex-between p-3" style="border-bottom:1px solid var(--border-color,#cbd5e1);">
            <div>
                <h3 class="h5 mb-1 font-weight-bold">🔗 Vorausgesetzte Gates festlegen (DAG)</h3>
                <div class="small text-muted">
                    Ziel-Gate: <strong id="modal-deps-target-title" class="text-dark"></strong> 
                    <code id="modal-deps-target-key" class="text-muted"></code> 
                    (<span id="modal-deps-target-stage" class="text-muted"></span>)
                </div>
            </div>
            <button type="button" class="btn btn-outline btn-sm btn-close-deps-modal" style="font-size:1.1rem;line-height:1;padding:0.2rem 0.5rem;">&times;</button>
        </div>
        <div class="p-3 bg-light" style="border-bottom:1px solid var(--border-color,#cbd5e1);display:flex;gap:0.75rem;align-items:center;flex-wrap:wrap;">
            <div style="flex-grow:1;min-width:220px;">
                <input type="text" id="modal-deps-filter" class="form-control form-control-sm" placeholder="🔍 Gates nach Titel, Key oder Phase filtern...">
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-outline btn-sm" id="btn-deps-select-prev-stages" title="Wählt alle Gates aus vorherigen Phasen als Vorgänger aus">
                    Alle aus Vor-Phasen
                </button>
                <button type="button" class="btn btn-outline btn-sm" id="btn-deps-clear-all" title="Entfernt alle Abhängigkeiten (Sofort aktivierbar)">
                    Auswahl leeren (Start-Gate)
                </button>
            </div>
        </div>
        <div id="modal-deps-list" class="p-3" style="overflow-y:auto;flex:1 1 auto;min-height:0;"></div>
        <div class="flex-between p-3" style="border-top:1px solid var(--border-color,#cbd5e1);background:#f8fafc;">
            <div class="small" id="modal-deps-summary"></div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-outline btn-sm btn-close-deps-modal">Abbrechen</button>
                <button type="button" class="btn btn-primary btn-sm" id="btn-save-gate-deps">
                    <?= svg_icon('check') ?> Übernehmen
                </button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var govSchema    = <?= json_encode($defaultGovernance, JSON_UNESCAPED_UNICODE) ?>;
    var intakeSchema = <?= json_encode($defaultIntake, JSON_UNESCAPED_UNICODE) ?>;
    var stagesDef    = <?= json_encode($defaultStages, JSON_UNESCAPED_UNICODE) ?>;
    var pdfConfig    = <?= json_encode($defaultPdfConfig, JSON_UNESCAPED_UNICODE) ?>;

    var systemRoles = <?= json_encode(array_map(static fn($r) => ['slug' => $r->slug, 'name' => $r->name], $roles ?? [
        (object)['slug' => 'admin', 'name' => 'Administrator'],
        (object)['slug' => 'teamlead', 'name' => 'Teamleiter'],
        (object)['slug' => 'agent', 'name' => 'Agent'],
        (object)['slug' => 'approver', 'name' => 'Genehmiger'],
        (object)['slug' => 'revisor', 'name' => 'Revisor / ISB / DSB'],
    ]), JSON_UNESCAPED_UNICODE) ?>;
    var systemUsers     = <?= json_encode(array_map(static fn($u) => ['id' => (string)$u->id, 'name' => $u->fullName . ' (' . $u->email . ')'], $users ?? []), JSON_UNESCAPED_UNICODE) ?>;
    var systemSCs       = <?= json_encode(array_map(static fn($sc) => ['id' => (string)$sc->id, 'name' => $sc->name], $serviceCenters ?? []), JSON_UNESCAPED_UNICODE) ?>;
    var systemPositions = <?= json_encode(array_map(static fn($p) => ['id' => (string)$p->id, 'name' => $p->name . ($p->code ? ' (' . $p->code . ')' : '')], $positions ?? []), JSON_UNESCAPED_UNICODE) ?>;

    var govContainer    = document.getElementById('gov-fields-container');
    var intakeContainer = document.getElementById('intake-fields-container');
    var stagesContainer = document.getElementById('stages-container');

    var standardGovKeys = ['service_center_id', 'business_owner', 'functional_admin', 'technical_owner', 'estimated_users_count', 'cost_center', 'estimated_one_time_cost', 'estimated_annual_cost'];
    var defaultStandardGovFields = <?= json_encode(\App\Services\AppProcurementBlueprintService::getDefaultGovernanceFormSchema(), JSON_UNESCAPED_UNICODE) ?>;

    function isStandardGovKey(key) {
        return standardGovKeys.indexOf(key) !== -1;
    }

    function esc(str) {
        return String(str === null || str === undefined ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    var STANDARD_PROCUREMENT_FIELDS = [
        {
            key: 'deployment_model',
            label: 'Betriebsmodell (deployment_model)',
            type: 'select',
            options: [
                { value: 'saas', label: 'SaaS (Cloud)' },
                { value: 'on_premise', label: 'On-Premise (Eigenbetrieb)' },
                { value: 'hybrid', label: 'Hybrid' },
                { value: 'cloud_hosting', label: 'Cloud Hosting (IaaS/PaaS)' }
            ]
        },
        {
            key: 'target_ci_type',
            label: 'Ziel-CI-Typ (target_ci_type)',
            type: 'select',
            options: [
                { value: 'cloud_service', label: 'Cloud Service' },
                { value: 'software', label: 'Software / Anwendung' },
                { value: 'hardware', label: 'Hardware' },
                { value: 'service', label: 'IT-Service' }
            ]
        },
        {
            key: 'estimated_users_count',
            label: 'Geschätzte Benutzeranzahl (estimated_users_count)',
            type: 'number'
        },
        {
            key: 'estimated_annual_cost',
            label: 'Geschätzte Jahreskosten (estimated_annual_cost)',
            type: 'number'
        },
        {
            key: 'estimated_one_time_cost',
            label: 'Geschätzte Einmalkosten (estimated_one_time_cost)',
            type: 'number'
        }
    ];

    var CONDITION_OPERATORS = [
        { value: 'equals', label: 'ist gleich (=)', sym: '=' },
        { value: 'not_equals', label: 'ist ungleich (≠)', sym: '≠' },
        { value: 'in', label: 'ist einer von (Liste mit |)', sym: '∈' },
        { value: 'not_in', label: 'ist keiner von (Liste mit |)', sym: '∉' },
        { value: 'greater_than', label: 'größer als (>)', sym: '>' },
        { value: 'greater_than_or_equal', label: 'größer oder gleich (≥)', sym: '≥' },
        { value: 'less_than', label: 'kleiner als (<)', sym: '<' },
        { value: 'less_than_or_equal', label: 'kleiner oder gleich (≤)', sym: '≤' },
        { value: 'is_not_empty', label: 'ist ausgefüllt (nicht leer)', sym: 'ausgefüllt', noValue: true },
        { value: 'is_empty', label: 'ist leer (nicht befüllt)', sym: 'leer', noValue: true }
    ];

    function normalizeCondition(rawCond) {
        if (!rawCond) return null;
        if (typeof rawCond === 'string') {
            var raw = rawCond.trim();
            if (raw.indexOf(':') > -1) {
                var parts = raw.split(':');
                if (parts.length >= 3) {
                    var v = parts.slice(2).join(':').trim();
                    var op = parts[1].trim();
                    return {
                        field: parts[0].trim(),
                        operator: op,
                        value: (op === 'in' || op === 'not_in') && v.indexOf('|') > -1 ? v.split('|') : v
                    };
                }
            } else if (raw.indexOf('=') > 0) {
                var partsEq = raw.split('=');
                return {
                    field: partsEq[0].trim(),
                    operator: 'equals',
                    value: partsEq.slice(1).join('=').trim()
                };
            }
            return null;
        }
        if (typeof rawCond === 'object') {
            var f = String(rawCond.field !== undefined && rawCond.field !== null ? rawCond.field : '').trim();
            var op = String(rawCond.operator || 'equals').trim();
            var val = rawCond.value !== undefined && rawCond.value !== null ? rawCond.value : '';
            return {
                field: f,
                operator: op,
                value: val
            };
        }
        return null;
    }

    function getConditionFieldCatalog(contextType, currentFieldKey) {
        var groups = [
            { group: 'Antrags-Stammdaten', fields: [] },
            { group: 'Governance-Felder (Schritt 2)', fields: [] },
            { group: 'Intake-Fragen (Schritt 3)', fields: [] }
        ];

        STANDARD_PROCUREMENT_FIELDS.forEach(function (sf) {
            groups[0].fields.push({
                key: sf.key,
                label: sf.label,
                type: sf.type,
                options: sf.options || []
            });
        });

        govSchema.forEach(function (gf) {
            if (!gf.key) return;
            groups[1].fields.push({
                key: gf.key,
                label: (gf.label || gf.key) + ' (' + gf.key + ')',
                type: gf.type,
                options: Array.isArray(gf.options) ? gf.options : []
            });
        });

        intakeSchema.forEach(function (inf) {
            if (!inf.key) return;
            if (contextType === 'intake' && inf.key === currentFieldKey) return;
            var fullKey = contextType === 'gate' ? ('intake.' + inf.key) : inf.key;
            groups[2].fields.push({
                key: fullKey,
                rawKey: inf.key,
                label: (inf.label || inf.key) + ' (' + inf.key + ')',
                type: inf.type,
                options: Array.isArray(inf.options) ? inf.options : []
            });
        });

        return groups;
    }

    function findConditionFieldDef(fieldKey, contextType, currentFieldKey) {
        if (!fieldKey) return null;
        var catalog = getConditionFieldCatalog(contextType, currentFieldKey);
        for (var g = 0; g < catalog.length; g++) {
            var fList = catalog[g].fields;
            for (var i = 0; i < fList.length; i++) {
                if (fList[i].key === fieldKey) {
                    return fList[i];
                }
                if (contextType === 'gate') {
                    if (fList[i].key === 'intake.' + fieldKey || (fList[i].rawKey && fList[i].rawKey === fieldKey)) {
                        return fList[i];
                    }
                }
            }
        }
        return null;
    }

    function renderFieldSelectOptions(catalog, selectedKey) {
        var html = '<option value="">-- Prüffeld wählen --</option>';
        var foundSelected = false;

        catalog.forEach(function (grp) {
            if (!grp.fields.length) return;
            html += '<optgroup label="' + esc(grp.group) + '">';
            grp.fields.forEach(function (f) {
                var isSel = (f.key === selectedKey || (f.rawKey && f.rawKey === selectedKey));
                if (isSel) foundSelected = true;
                html += '<option value="' + esc(f.key) + '" ' + (isSel ? 'selected' : '') + '>' + esc(f.label) + '</option>';
            });
            html += '</optgroup>';
        });

        var isCustom = selectedKey && !foundSelected;
        html += '<optgroup label="Benutzerdefiniert">';
        html += '<option value="__custom__" ' + (isCustom ? 'selected' : '') + '>✎ Anderer / Manueller Feld-Key...</option>';
        html += '</optgroup>';

        return { html: html, isCustom: isCustom };
    }

    function renderOperatorSelectOptions(selectedOp) {
        var html = '';
        CONDITION_OPERATORS.forEach(function (op) {
            var isSel = (op.value === selectedOp ||
                (selectedOp === 'eq' && op.value === 'equals') ||
                (selectedOp === 'neq' && op.value === 'not_equals') ||
                (selectedOp === 'gt' && op.value === 'greater_than') ||
                (selectedOp === 'gte' && op.value === 'greater_than_or_equal') ||
                (selectedOp === 'lt' && op.value === 'less_than') ||
                (selectedOp === 'lte' && op.value === 'less_than_or_equal') ||
                (selectedOp === 'not_empty' && op.value === 'is_not_empty') ||
                (selectedOp === 'empty' && op.value === 'is_empty'));
            html += '<option value="' + esc(op.value) + '" ' + (isSel ? 'selected' : '') + '>' + esc(op.label) + '</option>';
        });
        return html;
    }

    function renderValueInputHtml(contextType, idx1, idx2, fieldDef, opKey, currentVal) {
        var dataAttr = contextType === 'gate'
            ? ('data-sidx="' + idx1 + '" data-gidx="' + idx2 + '"')
            : ('data-idx="' + idx1 + '"');
        var isNoValue = (opKey === 'is_not_empty' || opKey === 'is_empty' || opKey === 'not_empty' || opKey === 'empty');
        if (isNoValue) {
            return '';
        }

        var hasOptions = fieldDef && Array.isArray(fieldDef.options) && fieldDef.options.length > 0;
        var isListOp = (opKey === 'in' || opKey === 'not_in');

        if (hasOptions && !isListOp) {
            var optsHtml = '<select class="form-control form-control-sm ' + contextType + '-cond-val-select" ' + dataAttr + '>' +
                '<option value="">-- Wert auswählen --</option>';
            fieldDef.options.forEach(function (opt) {
                var isSel = (String(opt.value) === String(currentVal));
                optsHtml += '<option value="' + esc(opt.value) + '" ' + (isSel ? 'selected' : '') + '>' + esc(opt.label || opt.value) + '</option>';
            });
            optsHtml += '</select>';
            return optsHtml;
        }

        var placeholder = isListOp ? 'z. B. saas|hybrid' : 'z. B. yes, saas, 100';
        return '<input type="text" class="form-control form-control-sm ' + contextType + '-cond-val-text" ' + dataAttr + ' placeholder="' + esc(placeholder) + '" value="' + esc(currentVal) + '">';
    }

    function getConditionSentence(fieldKey, opKey, val, contextType, currentFieldKey) {
        if (!fieldKey) {
            return contextType === 'gate' ? 'Gate ist immer aktiv (Pflichtprüfung)' : 'Frage ist immer sichtbar';
        }

        var fDef = findConditionFieldDef(fieldKey, contextType, currentFieldKey);
        var fLabel = fDef ? fDef.label : fieldKey;

        var opObj = null;
        for (var i = 0; i < CONDITION_OPERATORS.length; i++) {
            if (CONDITION_OPERATORS[i].value === opKey ||
               (opKey === 'eq' && CONDITION_OPERATORS[i].value === 'equals') ||
               (opKey === 'neq' && CONDITION_OPERATORS[i].value === 'not_equals') ||
               (opKey === 'gt' && CONDITION_OPERATORS[i].value === 'greater_than') ||
               (opKey === 'gte' && CONDITION_OPERATORS[i].value === 'greater_than_or_equal') ||
               (opKey === 'lt' && CONDITION_OPERATORS[i].value === 'less_than') ||
               (opKey === 'lte' && CONDITION_OPERATORS[i].value === 'less_than_or_equal') ||
               (opKey === 'not_empty' && CONDITION_OPERATORS[i].value === 'is_not_empty') ||
               (opKey === 'empty' && CONDITION_OPERATORS[i].value === 'is_empty')) {
                opObj = CONDITION_OPERATORS[i];
                break;
            }
        }
        var opSym = opObj ? opObj.sym : opKey;

        if (opKey === 'is_not_empty' || opKey === 'not_empty') {
            return (contextType === 'gate' ? 'Gate aktiv, wenn: ' : 'Sichtbar, wenn: ') + '„' + fLabel + '“ ausgefüllt ist';
        }
        if (opKey === 'is_empty' || opKey === 'empty') {
            return (contextType === 'gate' ? 'Gate aktiv, wenn: ' : 'Sichtbar, wenn: ') + '„' + fLabel + '“ leer ist';
        }

        var valDisplay = val;
        if (fDef && Array.isArray(fDef.options) && fDef.options.length) {
            var matched = fDef.options.filter(function (o) { return String(o.value) === String(val); });
            if (matched.length > 0) {
                valDisplay = matched[0].label + ' (' + matched[0].value + ')';
            }
        }

        var prefix = contextType === 'gate' ? 'Gate aktiv, wenn: ' : 'Sichtbar, wenn: ';
        return prefix + '„' + fLabel + '“ ' + opSym + ' „' + (valDisplay !== '' ? valDisplay : '(Wert)') + '“';
    }

    function renderGateConditionBox(sIdx, gIdx, condition) {
        var cond = normalizeCondition(condition);
        var isEnabled = (cond !== null);
        var selectedField = cond ? cond.field : '';
        var selectedOp = cond ? cond.operator : 'equals';
        var selectedVal = cond ? (Array.isArray(cond.value) ? cond.value.join('|') : (cond.value !== undefined && cond.value !== null ? String(cond.value) : '')) : '';

        var catalog = getConditionFieldCatalog('gate');
        var fieldSelInfo = renderFieldSelectOptions(catalog, selectedField);
        var fieldDef = findConditionFieldDef(selectedField, 'gate');

        var isNoValue = (selectedOp === 'is_not_empty' || selectedOp === 'is_empty' || selectedOp === 'not_empty' || selectedOp === 'empty');
        var previewSentence = getConditionSentence(selectedField, selectedOp, selectedVal, 'gate');

        return '<div class="gate-cond-box mt-2 p-2" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" style="background:#fff;border:1px solid var(--border-color,#cbd5e1);border-radius:4px;">' +
            '<div class="flex-between" style="flex-wrap:wrap;gap:0.4rem;">' +
                '<div class="d-flex align-items-center gap-2">' +
                    '<label class="small mb-0 font-weight-bold" style="cursor:pointer;display:flex;align-items:center;gap:0.4rem;color:var(--text-color,#1e293b);">' +
                        '<input type="checkbox" class="gate-cond-enabled" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" ' + (isEnabled ? 'checked' : '') + '> ' +
                        '⚡ Gate nur unter bestimmter Bedingung fordern' +
                    '</label>' +
                    '<button type="button" class="btn btn-outline btn-sm btn-cond-help" style="padding:0 0.35rem;font-size:0.7rem;line-height:1.2;" title="Operator-Hilfe">ℹ️ Hilfe</button>' +
                '</div>' +
                '<div class="gate-cond-preview-badge">' +
                    (isEnabled
                        ? '<span class="badge" style="background:#eff6ff;color:#1e40af;border:1px solid #bfdbfe;font-size:0.75rem;padding:0.2rem 0.45rem;" title="' + esc(previewSentence) + '">⚡ ' + esc(previewSentence) + '</span>'
                        : '<span class="badge" style="background:#f0fdf4;color:#166534;border:1px solid #bbf7d0;font-size:0.75rem;padding:0.2rem 0.45rem;">🟢 Immer aktiv (Pflichtprüfung)</span>'
                    ) +
                '</div>' +
            '</div>' +
            '<div class="gate-cond-builder mt-2 pt-2" style="border-top:1px dashed #e2e8f0;' + (isEnabled ? 'display:block;' : 'display:none;') + '">' +
                '<div style="display:grid;grid-template-columns:1.8fr 1.3fr 1.5fr;gap:0.6rem;align-items:end;">' +
                    '<div>' +
                        '<label class="small text-muted font-weight-bold mb-1">1. Prüffeld auswählen</label>' +
                        '<select class="form-control form-control-sm gate-cond-field" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '">' +
                            fieldSelInfo.html +
                        '</select>' +
                        '<input type="text" class="form-control form-control-sm gate-cond-custom-field mt-1" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" placeholder="z. B. intake.processes_personal_data" value="' + esc(selectedField) + '" style="' + (fieldSelInfo.isCustom ? 'display:block;' : 'display:none;') + '">' +
                    '</div>' +
                    '<div>' +
                        '<label class="small text-muted font-weight-bold mb-1">2. Operator</label>' +
                        '<select class="form-control form-control-sm gate-cond-op" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '">' +
                            renderOperatorSelectOptions(selectedOp) +
                        '</select>' +
                    '</div>' +
                    '<div>' +
                        '<label class="small text-muted font-weight-bold mb-1 gate-cond-val-label" style="' + (isNoValue ? 'display:none;' : 'display:block;') + '">3. Vergleichswert</label>' +
                        '<div class="gate-cond-val-container" style="' + (isNoValue ? 'display:none;' : 'display:block;') + '">' +
                            renderValueInputHtml('gate', sIdx, gIdx, fieldDef, selectedOp, selectedVal) +
                        '</div>' +
                        (isNoValue ? '<div class="small text-muted pt-1"><em>Kein Vergleichswert erforderlich</em></div>' : '') +
                    '</div>' +
                '</div>' +
                '<div class="small text-muted mt-2 d-flex align-items-center gap-2">' +
                    '<strong>Klartext-Regel:</strong> ' +
                    '<span class="gate-cond-summary-text">' + esc(previewSentence) + '</span>' +
                '</div>' +
            '</div>' +
        '</div>';
    }

    function renderIntakeConditionBox(idx, dependsOn) {
        var cond = normalizeCondition(dependsOn);
        var isEnabled = (cond !== null);
        var currentFieldKey = intakeSchema[idx] ? intakeSchema[idx].key : '';
        var selectedField = cond ? cond.field : '';
        var selectedOp = cond ? cond.operator : 'equals';
        var selectedVal = cond ? (Array.isArray(cond.value) ? cond.value.join('|') : (cond.value !== undefined && cond.value !== null ? String(cond.value) : '')) : '';

        var catalog = getConditionFieldCatalog('intake', currentFieldKey);
        var fieldSelInfo = renderFieldSelectOptions(catalog, selectedField);
        var fieldDef = findConditionFieldDef(selectedField, 'intake', currentFieldKey);

        var isNoValue = (selectedOp === 'is_not_empty' || selectedOp === 'is_empty' || selectedOp === 'not_empty' || selectedOp === 'empty');
        var previewSentence = getConditionSentence(selectedField, selectedOp, selectedVal, 'intake', currentFieldKey);

        return '<div class="intake-cond-box mt-2 p-2" data-idx="' + idx + '" style="background:#fff;border:1px solid var(--border-color,#cbd5e1);border-radius:4px;">' +
            '<div class="flex-between" style="flex-wrap:wrap;gap:0.4rem;">' +
                '<label class="small mb-0 font-weight-bold" style="cursor:pointer;display:flex;align-items:center;gap:0.4rem;color:var(--text-color,#1e293b);">' +
                    '<input type="checkbox" class="intake-cond-enabled" data-idx="' + idx + '" ' + (isEnabled ? 'checked' : '') + '> ' +
                    '👁️ Frage nur bedingt anzeigen (abhängig von anderem Feld)' +
                '</label>' +
                '<div class="intake-cond-preview-badge">' +
                    (isEnabled
                        ? '<span class="badge" style="background:#eff6ff;color:#1e40af;border:1px solid #bfdbfe;font-size:0.75rem;padding:0.2rem 0.45rem;" title="' + esc(previewSentence) + '">⚡ ' + esc(previewSentence) + '</span>'
                        : '<span class="badge" style="background:#f0fdf4;color:#166534;border:1px solid #bbf7d0;font-size:0.75rem;padding:0.2rem 0.45rem;">🟢 Immer sichtbar</span>'
                    ) +
                '</div>' +
            '</div>' +
            '<div class="intake-cond-builder mt-2 pt-2" style="border-top:1px dashed #e2e8f0;' + (isEnabled ? 'display:block;' : 'display:none;') + '">' +
                '<div style="display:grid;grid-template-columns:1.8fr 1.3fr 1.5fr;gap:0.6rem;align-items:end;">' +
                    '<div>' +
                        '<label class="small text-muted font-weight-bold mb-1">1. Übergeordnetes Feld</label>' +
                        '<select class="form-control form-control-sm intake-cond-field" data-idx="' + idx + '">' +
                            fieldSelInfo.html +
                        '</select>' +
                        '<input type="text" class="form-control form-control-sm intake-cond-custom-field mt-1" data-idx="' + idx + '" placeholder="z. B. deployment_model" value="' + esc(selectedField) + '" style="' + (fieldSelInfo.isCustom ? 'display:block;' : 'display:none;') + '">' +
                    '</div>' +
                    '<div>' +
                        '<label class="small text-muted font-weight-bold mb-1">2. Operator</label>' +
                        '<select class="form-control form-control-sm intake-cond-op" data-idx="' + idx + '">' +
                            renderOperatorSelectOptions(selectedOp) +
                        '</select>' +
                    '</div>' +
                    '<div>' +
                        '<label class="small text-muted font-weight-bold mb-1 intake-cond-val-label" style="' + (isNoValue ? 'display:none;' : 'display:block;') + '">3. Erwarteter Wert</label>' +
                        '<div class="intake-cond-val-container" style="' + (isNoValue ? 'display:none;' : 'display:block;') + '">' +
                            renderValueInputHtml('intake', idx, null, fieldDef, selectedOp, selectedVal) +
                        '</div>' +
                        (isNoValue ? '<div class="small text-muted pt-1"><em>Kein Vergleichswert erforderlich</em></div>' : '') +
                    '</div>' +
                '</div>' +
                '<div class="small text-muted mt-2 d-flex align-items-center gap-2">' +
                    '<strong>Klartext-Regel:</strong> ' +
                    '<span class="intake-cond-summary-text">' + esc(previewSentence) + '</span>' +
                '</div>' +
            '</div>' +
        '</div>';
    }

    function updateConditionLivePreview(boxEl, contextType, currentFieldKey) {
        if (!boxEl) return;
        var chk = boxEl.querySelector('.' + contextType + '-cond-enabled');
        var isEnabled = chk && chk.checked;
        var builder = boxEl.querySelector('.' + contextType + '-cond-builder');
        var badge = boxEl.querySelector('.' + contextType + '-cond-preview-badge');
        var summary = boxEl.querySelector('.' + contextType + '-cond-summary-text');
        var fSel = boxEl.querySelector('.' + contextType + '-cond-field');
        var fCust = boxEl.querySelector('.' + contextType + '-cond-custom-field');
        var opSel = boxEl.querySelector('.' + contextType + '-cond-op');
        var valSel = boxEl.querySelector('.' + contextType + '-cond-val-select');
        var valInp = boxEl.querySelector('.' + contextType + '-cond-val-text');

        if (!isEnabled) {
            if (builder) builder.style.display = 'none';
            if (badge) {
                badge.innerHTML = '<span class="badge" style="background:#f0fdf4;color:#166534;border:1px solid #bbf7d0;font-size:0.75rem;padding:0.2rem 0.45rem;">' +
                    (contextType === 'gate' ? '🟢 Immer aktiv (Pflichtprüfung)' : '🟢 Immer sichtbar') +
                    '</span>';
            }
            if (summary) summary.textContent = (contextType === 'gate' ? 'Gate ist immer aktiv (Pflichtprüfung)' : 'Frage ist immer sichtbar');
            return;
        }

        if (builder) builder.style.display = 'block';

        var fVal = (fSel && fSel.value === '__custom__') ? (fCust ? fCust.value.trim() : '') : (fSel ? fSel.value.trim() : '');
        var opVal = opSel ? opSel.value : 'equals';
        var isNoVal = (opVal === 'is_not_empty' || opVal === 'is_empty' || opVal === 'not_empty' || opVal === 'empty');

        var valVal = '';
        if (isNoVal) {
            valVal = '1';
        } else if (valSel && valSel.style.display !== 'none') {
            valVal = valSel.value;
        } else if (valInp) {
            valVal = valInp.value;
        }

        var sentence = getConditionSentence(fVal, opVal, valVal, contextType, currentFieldKey);
        if (badge) {
            badge.innerHTML = '<span class="badge" style="background:#eff6ff;color:#1e40af;border:1px solid #bfdbfe;font-size:0.75rem;padding:0.2rem 0.45rem;" title="' + esc(sentence) + '">' +
                '⚡ ' + esc(sentence) +
                '</span>';
        }
        if (summary) {
            summary.textContent = sentence;
        }
    }

    function updateConditionValueContainer(boxEl, contextType, currentFieldKey) {
        if (!boxEl) return;
        var fSel = boxEl.querySelector('.' + contextType + '-cond-field');
        var fCustom = boxEl.querySelector('.' + contextType + '-cond-custom-field');
        var opSel = boxEl.querySelector('.' + contextType + '-cond-op');
        var valCont = boxEl.querySelector('.' + contextType + '-cond-val-container');
        var valLabel = boxEl.querySelector('.' + contextType + '-cond-val-label');
        if (!fSel || !opSel || !valCont) return;

        var isCustom = (fSel.value === '__custom__');
        if (fCustom) {
            fCustom.style.display = isCustom ? 'block' : 'none';
        }

        var fieldKey = isCustom ? (fCustom ? fCustom.value.trim() : '') : fSel.value.trim();
        var opKey = opSel.value;
        var isNoValue = (opKey === 'is_not_empty' || opKey === 'is_empty' || opKey === 'not_empty' || opKey === 'empty');

        if (valLabel) valLabel.style.display = isNoValue ? 'none' : 'block';
        valCont.style.display = isNoValue ? 'none' : 'block';

        var valHelp = boxEl.querySelector('.cond-no-val-help');
        if (isNoValue) {
            if (!valHelp) {
                valHelp = document.createElement('div');
                valHelp.className = 'small text-muted pt-1 cond-no-val-help';
                valHelp.innerHTML = '<em>Kein Vergleichswert erforderlich</em>';
                valCont.parentNode.appendChild(valHelp);
            }
            valHelp.style.display = 'block';
        } else if (valHelp) {
            valHelp.style.display = 'none';
        }

        if (!isNoValue) {
            var fieldDef = findConditionFieldDef(fieldKey, contextType, currentFieldKey);
            var sIdx = boxEl.getAttribute('data-sidx');
            var gIdx = boxEl.getAttribute('data-gidx');
            var idx = boxEl.getAttribute('data-idx');
            var curValEl = boxEl.querySelector('.' + contextType + '-cond-val-select') || boxEl.querySelector('.' + contextType + '-cond-val-text');
            var curVal = curValEl ? curValEl.value : '';

            valCont.innerHTML = renderValueInputHtml(contextType, contextType === 'gate' ? sIdx : idx, gIdx, fieldDef, opKey, curVal);
        }

        updateConditionLivePreview(boxEl, contextType, currentFieldKey);
    }

    function updateStandardGovDropdown() {
        var sel = document.getElementById('select-add-standard-gov-field');
        if (!sel) return;
        var presentKeys = govSchema.map(function (f) { return f.key; });
        var missing = defaultStandardGovFields.filter(function (df) {
            return presentKeys.indexOf(df.key) === -1;
        });
        if (missing.length === 0) {
            sel.style.display = 'none';
            sel.innerHTML = '<option value="">+ Standardfeld wieder hinzufügen...</option>';
        } else {
            sel.style.display = 'inline-block';
            var opts = '<option value="">+ Standardfeld wieder hinzufügen (' + missing.length + ' verfügbar)...</option>';
            missing.forEach(function (mf) {
                opts += '<option value="' + esc(mf.key) + '">' + esc(mf.label) + '</option>';
            });
            sel.innerHTML = opts;
        }
    }

    function renderGovernanceFields() {
        updateStandardGovDropdown();
        if (!govSchema.length) {
            govContainer.innerHTML = '<p class="text-muted mb-0">Keine Governance-Felder für Schritt 2 definiert. Alle Standard- und Zusatzfelder wurden entfernt.</p>';
            return;
        }
        var html = '';
        govSchema.forEach(function (f, idx) {
            var isStd = isStandardGovKey(f.key) || !!f.is_standard;
            var isAct = f.is_active !== false;
            var optsStr = Array.isArray(f.options)
                ? f.options.map(function (o) { return (o.value || '') + ':' + (o.label || ''); }).join(', ')
                : '';
            var optSrc = f.options_source || 'custom';

            html += '<div class="card mb-2" style="border:1px solid var(--border-color,#cbd5e1);background:var(--bg-subtle,#f8fafc);padding:0.85rem;' + (!isAct ? 'opacity:0.6;' : '') + '">' +
                '<div style="display:grid;grid-template-columns:1.5fr 1fr 1fr auto;gap:0.75rem;align-items:end;">' +
                    '<div>' +
                        '<div class="flex-between mb-1">' +
                            '<label class="small font-weight-bold mb-0">Anzeige-Label *</label>' +
                            (isStd ? '<span class="badge badge-secondary" style="font-size:0.65rem;">Standard-Feld</span>' : '<span class="badge badge-info" style="font-size:0.65rem;">Zusatzfeld</span>') +
                        '</div>' +
                        '<input type="text" class="form-control form-control-sm gov-label" data-idx="' + idx + '" value="' + esc(f.label) + '" placeholder="Bezeichnung">' +
                    '</div>' +
                    '<div><label class="small font-weight-bold">Feld-Key *</label>' +
                    '<input type="text" class="form-control form-control-sm gov-key" data-idx="' + idx + '" value="' + esc(f.key) + '" ' + (isStd ? 'readonly style="background:#f1f5f9;font-family:monospace;"' : 'style="font-family:monospace;"') + ' placeholder="z. B. project_code"></div>' +
                    '<div><label class="small font-weight-bold">Feldtyp</label>' +
                    '<select class="form-control form-control-sm gov-type" data-idx="' + idx + '" ' + (isStd ? 'disabled style="background:#f1f5f9;"' : '') + '>' +
                        '<option value="text" ' + (f.type === 'text' ? 'selected' : '') + '>Textfeld (einzeilig)</option>' +
                        '<option value="textarea" ' + (f.type === 'textarea' ? 'selected' : '') + '>Textbereich (mehrzeilig)</option>' +
                        '<option value="select" ' + (f.type === 'select' ? 'selected' : '') + '>Auswahlfeld (Select)</option>' +
                        '<option value="number" ' + (f.type === 'number' ? 'selected' : '') + '>Zahl / Währung</option>' +
                        '<option value="date" ' + (f.type === 'date' ? 'selected' : '') + '>Datum</option>' +
                    '</select></div>' +
                    '<div style="display:flex;gap:0.5rem;align-items:center;padding-bottom:0.15rem;">';
            if (isStd) {
                if (f.key === 'service_center_id') {
                    html += '<span class="badge badge-success small" style="white-space:nowrap;" title="Das Service-Center ist für diesen Blueprint zwingend aktiv und verpflichtend">Zwingend aktiv</span>';
                } else {
                    html += '<label class="small mb-0" style="cursor:pointer;white-space:nowrap;" title="Feld vorübergehend aktiv/inaktiv schalten">' +
                        '<input type="checkbox" class="gov-active" data-idx="' + idx + '" ' + (isAct ? 'checked' : '') + '> Aktiv</label>';
                }
            }
            if (f.key !== 'service_center_id') {
                html += '<button type="button" class="btn btn-outline btn-sm text-danger btn-del-gov" data-idx="' + idx + '" title="Feld aus Schritt 2 entfernen">Entfernen</button>';
            }
            html += '</div></div>';

            if (f.type === 'select' && !isStd) {
                html += '<div class="mt-2 p-2" style="background:#fff;border:1px solid var(--border-color,#cbd5e1);border-radius:4px;">' +
                    '<div style="display:grid;grid-template-columns:1.2fr 2fr;gap:0.75rem;align-items:center;">' +
                        '<div>' +
                            '<label class="small font-weight-bold mb-1">Auswahllisten-Quelle</label>' +
                            '<select class="form-control form-control-sm gov-opts-source" data-idx="' + idx + '">' +
                                '<option value="custom" ' + (optSrc === 'custom' ? 'selected' : '') + '>Statische Optionen (Manuelle Eingabe)</option>' +
                                '<option value="irm_positions" ' + (optSrc === 'irm_positions' ? 'selected' : '') + '>🏛️ Organisationsstellen (IRM)</option>' +
                                '<option value="roles" ' + (optSrc === 'roles' ? 'selected' : '') + '>👥 System-Rollen</option>' +
                                '<option value="users" ' + (optSrc === 'users' ? 'selected' : '') + '>👤 Aktive Benutzer</option>' +
                                '<option value="service_centers" ' + (optSrc === 'service_centers' ? 'selected' : '') + '>🏢 Service-Center</option>' +
                            '</select>' +
                        '</div>' +
                        '<div>' +
                            (optSrc === 'custom'
                                ? '<label class="small text-muted mb-1">Auswahl-Optionen (Format: <code>wert:Anzeigename, wert2:Name2</code>)</label>' +
                                  '<input type="text" class="form-control form-control-sm gov-opts" data-idx="' + idx + '" placeholder="opt1:Option 1, opt2:Option 2" value="' + esc(optsStr) + '">'
                                : '<div class="small text-muted pt-3"><em>ℹ️ Auswahlliste wird im Antrag dynamisch aus den ServiceAnker-Stammdaten befüllt.</em></div>'
                            ) +
                        '</div>' +
                    '</div>' +
                '</div>';
            }

            html += '<div style="display:grid;grid-template-columns:1.5fr 1fr auto;gap:0.75rem;margin-top:0.5rem;align-items:center;">' +
                '<div><label class="small text-muted">Hilfetext / Erläuterung</label>' +
                '<input type="text" class="form-control form-control-sm gov-help" data-idx="' + idx + '" value="' + esc(f.help_text || '') + '"></div>' +
                '<div><label class="small text-muted">Platzhalter</label>' +
                '<input type="text" class="form-control form-control-sm gov-placeholder" data-idx="' + idx + '" value="' + esc(f.placeholder || '') + '"></div>' +
                '<div style="padding-top:1.1rem;"><label class="small' + (f.key === 'service_center_id' ? ' text-muted' : '') + '"><input type="checkbox" class="gov-req" data-idx="' + idx + '" ' + ((f.required || f.key === 'service_center_id') ? 'checked' : '') + (f.key === 'service_center_id' ? ' disabled' : '') + '> Pflichtfeld' + (f.key === 'service_center_id' ? ' (fixiert)' : '') + '</label></div>' +
            '</div>' +
        '</div>';
        });
        govContainer.innerHTML = html;
    }

    function getAllGateKeys(excludeKey) {
        var list = [];
        stagesDef.forEach(function (st) {
            (st.gates || []).forEach(function (g) {
                if (g.gate_key && g.gate_key !== excludeKey) {
                    list.push({ key: g.gate_key, title: g.title || g.gate_key, stage: st.title || st.stage_key });
                }
            });
        });
        return list;
    }

    function getGateByKey(gateKey) {
        if (!gateKey) return null;
        for (var s = 0; s < stagesDef.length; s++) {
            var st = stagesDef[s];
            var gates = Array.isArray(st.gates) ? st.gates : [];
            for (var g = 0; g < gates.length; g++) {
                if (gates[g].gate_key === gateKey) {
                    return {
                        stageIndex: s,
                        stageKey: st.stage_key,
                        stageTitle: st.title || st.stage_key,
                        gate: gates[g],
                        title: gates[g].title || gates[g].gate_key
                    };
                }
            }
        }
        return null;
    }

    var activeDepsTarget = {
        sIdx: null,
        gIdx: null,
        tempDeps: []
    };

    function updateModalDepsSummary() {
        var count = activeDepsTarget.tempDeps.length;
        var summaryEl = document.getElementById('modal-deps-summary');
        if (!summaryEl) return;
        if (count === 0) {
            summaryEl.innerHTML = '<span class="text-success font-weight-bold">🟢 Keine Voraussetzungen</span> (Gate startet sofort bzw. parallel)';
        } else {
            summaryEl.innerHTML = '<strong class="text-primary">' + count + ' ' + (count === 1 ? 'Gate' : 'Gates') + '</strong> als Voraussetzung ausgewählt';
        }
    }

    function renderModalDepsList() {
        var sIdx = activeDepsTarget.sIdx;
        var gIdx = activeDepsTarget.gIdx;
        if (sIdx === null || gIdx === null || !stagesDef[sIdx] || !stagesDef[sIdx].gates[gIdx]) return;
        var curGate = stagesDef[sIdx].gates[gIdx];
        var listEl = document.getElementById('modal-deps-list');
        var filterEl = document.getElementById('modal-deps-filter');
        var filter = (filterEl ? filterEl.value : '').toLowerCase().trim();

        var html = '';
        var totalAvailable = 0;

        stagesDef.forEach(function (st, s) {
            var gates = Array.isArray(st.gates) ? st.gates : [];
            var stageGates = [];

            gates.forEach(function (g, gI) {
                if (s === sIdx && gI === gIdx) return;
                if (!g.gate_key) return;

                var matchesFilter = !filter ||
                    (g.title || '').toLowerCase().indexOf(filter) > -1 ||
                    (g.gate_key || '').toLowerCase().indexOf(filter) > -1 ||
                    (st.title || '').toLowerCase().indexOf(filter) > -1;

                if (matchesFilter) {
                    stageGates.push({ gate: g, sIdx: s, gIdx: gI });
                }
            });

            if (stageGates.length > 0) {
                totalAvailable += stageGates.length;
                var stageRelationBadge = '';
                if (s < sIdx) {
                    stageRelationBadge = '<span class="badge" style="background:#dbeafe;color:#1e40af;font-size:0.7rem;font-weight:normal;">Vorherige Phase</span>';
                } else if (s === sIdx) {
                    stageRelationBadge = '<span class="badge" style="background:#fef3c7;color:#92400e;font-size:0.7rem;font-weight:normal;">Gleiche Phase (Paralleles Gate)</span>';
                } else {
                    stageRelationBadge = '<span class="badge" style="background:#f1f5f9;color:#64748b;font-size:0.7rem;font-weight:normal;">Nachfolgende Phase</span>';
                }

                html += '<div class="card mb-3 p-2" style="border:1px solid var(--border-color,#cbd5e1);background:#fff;">' +
                    '<div class="flex-between mb-2 pb-1" style="border-bottom:1px solid #f1f5f9;">' +
                        '<div class="d-flex align-items-center gap-2">' +
                            '<strong style="font-size:0.85rem;">📁 ' + esc(st.title || ('Phase #' + (s + 1))) + '</strong> ' +
                            '<code class="text-muted" style="font-size:0.75rem;">(' + esc(st.stage_key) + ')</code> ' +
                            stageRelationBadge +
                        '</div>' +
                        '<div class="d-flex gap-1">' +
                            '<button type="button" class="btn btn-outline btn-sm btn-deps-stage-all" data-stage="' + s + '" style="font-size:0.7rem;padding:0.1rem 0.4rem;">Alle wählen</button>' +
                            '<button type="button" class="btn btn-outline btn-sm btn-deps-stage-none" data-stage="' + s + '" style="font-size:0.7rem;padding:0.1rem 0.4rem;">Keine</button>' +
                        '</div>' +
                    '</div>' +
                    '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(380px,1fr));gap:0.35rem;">';

                stageGates.forEach(function (item) {
                    var g = item.gate;
                    var isSelected = activeDepsTarget.tempDeps.indexOf(g.gate_key) > -1;
                    var causesDirectCycle = Array.isArray(g.depends_on_gate_keys) && g.depends_on_gate_keys.indexOf(curGate.gate_key) > -1;

                    var rowBg = isSelected ? '#f0f9ff' : '#ffffff';
                    var borderCol = isSelected ? '#93c5fd' : '#e2e8f0';

                    html += '<div class="modal-dep-item p-2 rounded" data-key="' + esc(g.gate_key) + '" data-stage="' + item.sIdx + '" style="background:' + rowBg + ';border:1px solid ' + borderCol + ';cursor:pointer;display:flex;align-items:center;justify-content:space-between;transition:all 0.15s ease;">' +
                        '<div class="d-flex align-items-center gap-2" style="flex-grow:1;">' +
                            '<input type="checkbox" class="modal-dep-chk" data-key="' + esc(g.gate_key) + '" ' + (isSelected ? 'checked' : '') + ' style="cursor:pointer;width:16px;height:16px;">' +
                            '<div>' +
                                '<div style="font-weight:600;font-size:0.85rem;color:var(--text-color,#1e293b);">' + esc(g.title) + '</div>' +
                                '<div class="d-flex align-items-center gap-2 text-muted" style="font-size:0.75rem;">' +
                                    '<code>' + esc(g.gate_key) + '</code>' +
                                    '<span>&bull; Zuständig: ' + esc(g.assignee_type || 'role') + (g.assignee_value ? ' (' + esc(g.assignee_value) + ')' : '') + '</span>' +
                                    (causesDirectCycle ? '<span class="badge" style="background:#fee2e2;color:#991b1b;font-size:0.68rem;">⚠️ Zirkulär: Hängt bereits von diesem Gate ab!</span>' : '') +
                                '</div>' +
                            '</div>' +
                        '</div>' +
                        '<div>' +
                            (isSelected ? '<span class="badge" style="background:#0284c7;color:#fff;font-size:0.7rem;">Ausgewählt</span>' : '<span class="text-muted" style="font-size:0.7rem;">Nicht aktiv</span>') +
                        '</div>' +
                    '</div>';
                });

                html += '</div></div>';
            }
        });

        if (totalAvailable === 0) {
            html = '<div class="text-center text-muted p-4"><p class="mb-0">Keine weiteren Gates vorhanden oder Filter liefert keine Treffer.</p></div>';
        }

        listEl.innerHTML = html;
        updateModalDepsSummary();
    }

    function renderDagGraph() {
        var wrapper = document.getElementById('dag-graph-wrapper');
        if (!wrapper || wrapper.style.display === 'none') return;

        var allGates = {};
        var adj = {};
        var totalGates = 0;
        var totalEdges = 0;

        stagesDef.forEach(function (st) {
            (st.gates || []).forEach(function (g) {
                if (g.gate_key) {
                    totalGates++;
                    allGates[g.gate_key] = {
                        title: g.title || g.gate_key,
                        stageTitle: st.title || st.stage_key,
                        assignee: (g.assignee_type || 'role') + (g.assignee_value ? ': ' + g.assignee_value : ''),
                        deps: Array.isArray(g.depends_on_gate_keys) ? g.depends_on_gate_keys : []
                    };
                    adj[g.gate_key] = allGates[g.gate_key].deps;
                    totalEdges += allGates[g.gate_key].deps.length;
                }
            });
        });

        var visited = {};
        var recStack = {};
        var cycleDetected = null;

        function detectCycle(node, path) {
            visited[node] = true;
            recStack[node] = true;
            var neighbors = adj[node] || [];
            for (var i = 0; i < neighbors.length; i++) {
                var neighbor = neighbors[i];
                if (!visited[neighbor]) {
                    if (detectCycle(neighbor, path.concat([neighbor]))) return true;
                } else if (recStack[neighbor]) {
                    cycleDetected = path.concat([neighbor]).join(' ➔ ');
                    return true;
                }
            }
            recStack[node] = false;
            return false;
        }

        for (var k in allGates) {
            if (!visited[k]) {
                if (detectCycle(k, [k])) break;
            }
        }

        var alertHtml = '';
        if (cycleDetected) {
            alertHtml = '<div class="alert alert-danger mb-3 p-2 d-flex align-items-center gap-2" style="font-size:0.85rem;">' +
                '<strong>⚠️ Zirkuläre Gate-Abhängigkeit entdeckt:</strong> ' +
                '<span><code>' + esc(cycleDetected) + '</code>. Bitte lösen Sie diesen Zyklus auf.</span>' +
            '</div>';
        } else {
            alertHtml = '<div class="alert alert-success mb-3 p-2 d-flex justify-content-between align-items-center" style="font-size:0.85rem;background:#f0fdf4;border-color:#bbf7d0;color:#166534;">' +
                '<div><strong>✅ Gültiger DAG:</strong> Alle Gate-Abhängigkeiten sind azyklisch und auflösbar.</div>' +
                '<div class="small">' + stagesDef.length + ' Phasen &bull; ' + totalGates + ' Prüf-Gates &bull; ' + totalEdges + ' DAG-Kanten</div>' +
            '</div>';
        }

        var flowHtml = '<div style="display:flex;gap:0.75rem;overflow-x:auto;padding-bottom:0.5rem;align-items:stretch;">';

        stagesDef.forEach(function (st, sIdx) {
            var gates = Array.isArray(st.gates) ? st.gates : [];
            flowHtml += '<div style="flex:1;min-width:240px;background:#fff;border:1px solid #cbd5e1;border-radius:6px;padding:0.75rem;display:flex;flex-direction:column;">' +
                '<div class="mb-2 pb-1" style="border-bottom:2px solid var(--primary-color,#0284c7);">' +
                    '<span class="badge" style="background:#e0f2fe;color:#0369a1;font-size:0.68rem;text-transform:uppercase;">Phase ' + (sIdx + 1) + '</span>' +
                    '<div style="font-weight:700;font-size:0.85rem;color:var(--text-color,#1e293b);">' + esc(st.title || st.stage_key) + '</div>' +
                    '<code class="text-muted" style="font-size:0.7rem;">' + esc(st.stage_key) + '</code>' +
                '</div>' +
                '<div style="display:flex;flex-direction:column;gap:0.5rem;flex-grow:1;">';

            if (!gates.length) {
                flowHtml += '<div class="text-muted small p-2 text-center" style="font-style:italic;">Keine Gates</div>';
            } else {
                gates.forEach(function (g) {
                    var deps = Array.isArray(g.depends_on_gate_keys) ? g.depends_on_gate_keys : [];
                    var hasDeps = deps.length > 0;
                    flowHtml += '<div class="p-2 rounded" style="background:#f8fafc;border:1px solid #e2e8f0;font-size:0.8rem;">' +
                        '<div class="d-flex justify-content-between align-items-center mb-1">' +
                            '<strong style="color:var(--text-color,#1e293b);">' + esc(g.title || g.gate_key) + '</strong>' +
                        '</div>' +
                        '<div class="text-muted mb-1" style="font-size:0.7rem;"><code>' + esc(g.gate_key) + '</code></div>';

                    if (hasDeps) {
                        flowHtml += '<div class="mt-1 pt-1" style="border-top:1px dashed #e2e8f0;font-size:0.72rem;">' +
                            '<span class="text-muted">↳ Wartet auf:</span> ' +
                            '<div class="d-flex flex-wrap gap-1 mt-1">';
                        deps.forEach(function (dKey) {
                            var dInfo = allGates[dKey];
                            var dTitle = dInfo ? dInfo.title : dKey;
                            flowHtml += '<span class="badge" style="background:#e0f2fe;color:#0369a1;font-size:0.68rem;padding:0.15rem 0.35rem;" title="' + esc(dTitle) + '">➔ ' + esc(dTitle) + '</span>';
                        });
                        flowHtml += '</div></div>';
                    } else {
                        flowHtml += '<div class="mt-1 pt-1" style="border-top:1px dashed #e2e8f0;font-size:0.72rem;">' +
                            '<span class="badge" style="background:#f0fdf4;color:#166534;font-size:0.68rem;padding:0.15rem 0.35rem;">🟢 Sofort aktiv (Parallel)</span>' +
                        '</div>';
                    }

                    flowHtml += '</div>';
                });
            }

            flowHtml += '</div></div>';

            if (sIdx < stagesDef.length - 1) {
                flowHtml += '<div style="display:flex;align-items:center;color:#94a3b8;font-size:1.3rem;user-select:none;">➔</div>';
            }
        });

        flowHtml += '</div>';

        wrapper.innerHTML = '<div class="flex-between mb-2">' +
            '<h4 class="h6 mb-0 font-weight-bold">🗺️ DAG-Ablaufgraph der Prüf-Gates</h4>' +
            '<button type="button" class="btn btn-outline btn-sm" id="btn-close-dag-graph" style="font-size:0.75rem;padding:0.15rem 0.4rem;">Schließen &times;</button>' +
        '</div>' + alertHtml + flowHtml;

        var closeBtn = document.getElementById('btn-close-dag-graph');
        if (closeBtn) {
            closeBtn.addEventListener('click', function () {
                wrapper.style.display = 'none';
                var btnDagToggle = document.getElementById('btn-toggle-dag-graph');
                if (btnDagToggle) {
                    btnDagToggle.classList.remove('btn-primary');
                    btnDagToggle.classList.add('btn-outline');
                }
            });
        }
    }

    function renderAssigneeValueSelect(sIdx, gIdx, aType, curVal) {
        if (aType === 'requester') {
            return '<input type="text" class="form-control form-control-sm gate-aval" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" value="requester" readonly style="background:#f1f5f9;color:#475569;font-style:italic;" title="Wird beim Einreichen automatisch auf den jeweiligen Antragsteller aufgelöst">';
        }
        var html = '<select class="form-control form-control-sm gate-aval" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '">';
        if (aType === 'service_center') {
            systemSCs.forEach(function (sc) {
                html += '<option value="' + esc(sc.id) + '" ' + (String(curVal) === String(sc.id) ? 'selected' : '') + '>' + esc(sc.name) + '</option>';
            });
            if (!systemSCs.length) {
                html += '<option value="0">– Keine Service-Center definiert –</option>';
            }
        } else if (aType === 'position') {
            systemPositions.forEach(function (pos) {
                html += '<option value="' + esc(pos.id) + '" ' + (String(curVal) === String(pos.id) ? 'selected' : '') + '>' + esc(pos.name) + '</option>';
            });
            if (!systemPositions.length) {
                html += '<option value="0">– Keine IRM-Stellen definiert –</option>';
            }
        } else if (aType === 'user') {
            systemUsers.forEach(function (u) {
                html += '<option value="' + esc(u.id) + '" ' + (String(curVal) === String(u.id) ? 'selected' : '') + '>' + esc(u.name) + '</option>';
            });
            if (!systemUsers.length) {
                html += '<option value="1">User #1</option>';
            }
        } else { // role
            systemRoles.forEach(function (r) {
                html += '<option value="' + esc(r.slug) + '" ' + (curVal === r.slug ? 'selected' : '') + '>' + esc(r.name) + ' (' + esc(r.slug) + ')</option>';
            });
        }
        html += '</select>';
        return html;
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
            var optSrc   = f.options_source || 'custom';

            html += '<div class="card mb-2" style="border:1px solid var(--border-color,#cbd5e1);background:var(--bg-subtle,#f8fafc);padding:0.85rem;">' +
                '<div style="display:grid;grid-template-columns:1.5fr 1fr 1fr auto;gap:0.75rem;align-items:end;">' +
                    '<div><label class="small font-weight-bold">Anzeige-Label / Frage *</label>' +
                    '<input type="text" class="form-control form-control-sm intake-label" data-idx="' + idx + '" value="' + esc(f.label) + '" placeholder="z. B. Hosting-Standort"></div>' +
                    '<div><label class="small font-weight-bold">Feld-Key *</label>' +
                    '<input type="text" class="form-control form-control-sm intake-key" data-idx="' + idx + '" value="' + esc(f.key) + '" placeholder="z. B. hosting_location"></div>' +
                    '<div><label class="small font-weight-bold">Feldtyp</label>' +
                    '<select class="form-control form-control-sm intake-type" data-idx="' + idx + '">' +
                        '<option value="text" ' + (f.type === 'text' ? 'selected' : '') + '>Textfeld (einzeilig)</option>' +
                        '<option value="textarea" ' + (f.type === 'textarea' ? 'selected' : '') + '>Textbereich (mehrzeilig)</option>' +
                        '<option value="select" ' + (f.type === 'select' ? 'selected' : '') + '>Auswahlfeld (Select)</option>' +
                        '<option value="number" ' + (f.type === 'number' ? 'selected' : '') + '>Zahl</option>' +
                        '<option value="date" ' + (f.type === 'date' ? 'selected' : '') + '>Datum</option>' +
                    '</select></div>' +
                    '<div><button type="button" class="btn btn-outline btn-sm text-danger btn-del-intake" data-idx="' + idx + '">Entfernen</button></div>' +
                '</div>';

            if (f.type === 'select') {
                html += '<div class="mt-2 p-2" style="background:#fff;border:1px solid var(--border-color,#cbd5e1);border-radius:4px;">' +
                    '<div style="display:grid;grid-template-columns:1.2fr 2fr;gap:0.75rem;align-items:center;">' +
                        '<div>' +
                            '<label class="small font-weight-bold mb-1">Auswahllisten-Quelle</label>' +
                            '<select class="form-control form-control-sm intake-opts-source" data-idx="' + idx + '">' +
                                '<option value="custom" ' + (optSrc === 'custom' ? 'selected' : '') + '>Statische Optionen (Manuelle Eingabe)</option>' +
                                '<option value="irm_positions" ' + (optSrc === 'irm_positions' ? 'selected' : '') + '>🏛️ Organisationsstellen (IRM)</option>' +
                                '<option value="roles" ' + (optSrc === 'roles' ? 'selected' : '') + '>👥 System-Rollen</option>' +
                                '<option value="users" ' + (optSrc === 'users' ? 'selected' : '') + '>👤 Aktive Benutzer</option>' +
                            '</select>' +
                        '</div>' +
                        '<div>' +
                            (optSrc === 'custom'
                                ? '<label class="small text-muted mb-1">Auswahl-Optionen (Format: <code>wert:Anzeigename, wert2:Name2</code>)</label>' +
                                  '<input type="text" class="form-control form-control-sm intake-opts" data-idx="' + idx + '" placeholder="de:Deutschland, eu:EU/EWR" value="' + esc(optsStr) + '">'
                                : '<div class="small text-muted pt-3"><em>ℹ️ Auswahlliste wird im Antrag dynamisch aus den ServiceAnker-Stammdaten (' +
                                  (optSrc === 'irm_positions' ? 'Organisationsstellen / IRM' : (optSrc === 'roles' ? 'System-Rollen' : 'Aktive Benutzer')) +
                                  ') befüllt.</em></div>'
                            ) +
                        '</div>' +
                    '</div>' +
                '</div>';
            }

            html += '<div style="display:grid;grid-template-columns:1fr auto;gap:0.75rem;margin-top:0.5rem;align-items:center;">' +
                '<div><label class="small text-muted mb-0">Hilfetext / Erläuterung für den Antragsteller</label>' +
                '<input type="text" class="form-control form-control-sm intake-help" data-idx="' + idx + '" value="' + esc(f.help_text || '') + '" placeholder="Optionaler Hinweistext..."></div>' +
                '<div style="padding-top:1.1rem;"><label class="small mb-0 font-weight-bold" style="cursor:pointer;"><input type="checkbox" class="intake-req" data-idx="' + idx + '" ' + (f.required ? 'checked' : '') + '> Pflichtfeld</label></div>' +
            '</div>';

            html += renderIntakeConditionBox(idx, f.depends_on);

            html += '</div>';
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
                        '<input type="text" class="form-control form-control-sm stage-key" data-sidx="' + sIdx + '" style="max-width:180px;font-family:monospace;" value="' + esc(st.stage_key) + '" placeholder="stage_key">' +
                        '<input type="text" class="form-control form-control-sm stage-title" data-sidx="' + sIdx + '" style="max-width:320px;font-weight:600;" value="' + esc(st.title) + '" placeholder="Phasen-Titel">' +
                        '<input type="text" class="form-control form-control-sm stage-desc" data-sidx="' + sIdx + '" style="flex-grow:1;" value="' + esc(st.description || '') + '" placeholder="Beschreibung der Phase">' +
                    '</div>' +
                    '<div style="display:flex;gap:0.3rem;align-items:center;">' +
                        (sIdx > 0 ? '<button type="button" class="btn btn-outline btn-sm btn-move-stage-up" data-sidx="' + sIdx + '" title="Phase nach oben">▲</button>' : '') +
                        (sIdx < stagesDef.length - 1 ? '<button type="button" class="btn btn-outline btn-sm btn-move-stage-down" data-sidx="' + sIdx + '" title="Phase nach unten">▼</button>' : '') +
                        '<button type="button" class="btn btn-outline btn-sm text-danger btn-del-stage" data-sidx="' + sIdx + '">Phase löschen</button>' +
                    '</div>' +
                '</div>';

            if (!gates.length) {
                html += '<p class="text-muted small mb-0">Keine Gates in dieser Phase.</p>';
            } else {
                gates.forEach(function (g, gIdx) {
                    var prefCatsStr = Array.isArray(g.preferred_document_categories) ? g.preferred_document_categories.join(', ') : '';
                    var gFields = Array.isArray(g.form_schema) ? g.form_schema : [];
                    var gDeps = Array.isArray(g.depends_on_gate_keys) ? g.depends_on_gate_keys : [];
                    var depsChipsHtml = '';
                    var depsHiddenInputs = '';

                    if (!gDeps.length) {
                        depsChipsHtml = '<span class="badge" style="background:#f0fdf4;color:#166534;border:1px solid #bbf7d0;font-size:0.75rem;padding:0.25rem 0.55rem;font-weight:500;">' +
                            '🟢 Keine Voraussetzungen (Start-Gate – startet sofort oder parallel zu anderen Gates)' +
                        '</span>';
                    } else {
                        gDeps.forEach(function (depKey) {
                            var depInfo = getGateByKey(depKey);
                            var depTitle = depInfo ? depInfo.title : depKey;
                            var depStage = depInfo ? depInfo.stageTitle : '';
                            depsChipsHtml += '<span class="badge gate-dep-chip" style="background:#e0f2fe;color:#0369a1;border:1px solid #bae6fd;padding:0.25rem 0.55rem;font-size:0.75rem;display:inline-flex;align-items:center;gap:0.35rem;" title="Phase: ' + esc(depStage) + '">' +
                                (depStage ? '<span style="opacity:0.75;font-size:0.7rem;font-weight:normal;">[' + esc(depStage) + ']</span> ' : '') +
                                '<strong>' + esc(depTitle) + '</strong> ' +
                                '<code style="font-size:0.7rem;background:rgba(255,255,255,0.7);padding:1px 3px;border-radius:2px;">(' + esc(depKey) + ')</code>' +
                                '<button type="button" class="btn-del-dep-chip" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" data-dep="' + esc(depKey) + '" style="background:transparent;border:none;color:#0369a1;padding:0;margin-left:2px;cursor:pointer;font-weight:bold;font-size:0.85rem;line-height:1;" title="Abhängigkeit entfernen">&times;</button>' +
                            '</span>';
                            depsHiddenInputs += '<input type="hidden" class="gate-dep-val" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" value="' + esc(depKey) + '">';
                        });
                    }

                    var depsBadge = gDeps.length > 0
                        ? '<span class="badge" style="background:#0284c7;color:#fff;font-size:0.7rem;font-weight:600;padding:0.2rem 0.45rem;">' + gDeps.length + ' ' + (gDeps.length === 1 ? 'Vorgänger-Gate' : 'Vorgänger-Gates') + '</span>'
                        : '<span class="badge" style="background:#dcfce7;color:#15803d;font-size:0.7rem;font-weight:500;padding:0.2rem 0.45rem;">Start-Gate</span>';

                    html += '<div class="card mt-2" style="background:var(--bg-subtle,#f8fafc);border:1px solid var(--border-color,#cbd5e1);padding:0.85rem;">' +
                        '<div style="display:grid;grid-template-columns:1.6fr 1fr 1fr 1.2fr auto;gap:0.6rem;align-items:end;">' +
                            '<div><label class="small font-weight-bold">Fachbereich / Gate-Titel *</label>' +
                            '<input type="text" class="form-control form-control-sm gate-title" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" value="' + esc(g.title) + '" placeholder="z. B. Informationssicherheit (ISB)"></div>' +
                            '<div><label class="small font-weight-bold">Gate-Key *</label>' +
                            '<input type="text" class="form-control form-control-sm gate-key" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" value="' + esc(g.gate_key) + '" placeholder="z. B. isb_security"></div>' +
                            '<div><label class="small font-weight-bold">Zuständigkeitstyp</label>' +
                            '<select class="form-control form-control-sm gate-atype" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '">' +
                                '<option value="role" ' + (g.assignee_type === 'role' ? 'selected' : '') + '>Rolle</option>' +
                                '<option value="service_center" ' + (g.assignee_type === 'service_center' ? 'selected' : '') + '>Service-Center</option>' +
                                '<option value="position" ' + (g.assignee_type === 'position' ? 'selected' : '') + '>Organisatorische Stelle (IRM)</option>' +
                                '<option value="user" ' + (g.assignee_type === 'user' ? 'selected' : '') + '>Fester Benutzer</option>' +
                                '<option value="requester" ' + (g.assignee_type === 'requester' ? 'selected' : '') + '>Antragsteller</option>' +
                            '</select></div>' +
                            '<div><label class="small font-weight-bold">Zuständige Einheit / Rolle</label>' +
                            renderAssigneeValueSelect(sIdx, gIdx, g.assignee_type || 'role', g.assignee_value) +
                            '</div>' +
                            '<div style="display:flex;gap:0.2rem;align-items:center;">' +
                                (gIdx > 0 ? '<button type="button" class="btn btn-outline btn-sm btn-move-gate-up" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" title="Gate nach oben" style="padding:0.15rem 0.4rem;">▲</button>' : '') +
                                (gIdx < gates.length - 1 ? '<button type="button" class="btn btn-outline btn-sm btn-move-gate-down" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" title="Gate nach unten" style="padding:0.15rem 0.4rem;">▼</button>' : '') +
                                '<button type="button" class="btn btn-outline btn-sm text-danger btn-del-gate" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" style="padding:0.15rem 0.4rem;">Gate ×</button>' +
                            '</div>' +
                        '</div>' +
                        '<div style="display:grid;grid-template-columns:0.8fr 1fr 1.8fr;gap:0.6rem;margin-top:0.5rem;align-items:end;">' +
                            '<div><label class="small text-muted font-weight-bold">Quorum (Stimmen)</label>' +
                            '<input type="number" min="1" max="10" class="form-control form-control-sm gate-quorum" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" value="' + (g.required_approvals_count || 1) + '"></div>' +
                            '<div><label class="small text-muted">SLA-Ziel (Minuten)</label>' +
                            '<input type="number" min="0" step="30" class="form-control form-control-sm gate-sla" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" placeholder="z.B. 1440" value="' + (g.sla_target_minutes || '') + '"></div>' +
                            '<div><label class="small text-muted">KI-Dokumentfokus (Bevorzugte Dokumente)</label>' +
                            '<input type="text" class="form-control form-control-sm gate-docs" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" placeholder="toms_security, avv_gdpr" value="' + esc(prefCatsStr) + '"></div>' +
                        '</div>' +
                        renderGateConditionBox(sIdx, gIdx, g.condition) +
                        '<div class="gate-dag-bar mt-2 p-2" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" style="background:#fff;border:1px solid var(--border-color,#cbd5e1);border-radius:4px;">' +
                            '<div class="flex-between mb-1" style="flex-wrap:wrap;gap:0.4rem;">' +
                                '<div class="d-flex align-items-center gap-2">' +
                                    '<span class="small font-weight-bold" style="color:var(--text-color,#1e293b);">🔗 Vorausgesetzte Gates (DAG):</span>' +
                                    depsBadge +
                                '</div>' +
                                '<button type="button" class="btn btn-outline btn-sm btn-edit-gate-deps" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" style="padding:0.15rem 0.55rem;font-size:0.75rem;">' +
                                    '⚙️ Vorgänger auswählen / bearbeiten' +
                                '</button>' +
                            '</div>' +
                            '<div class="d-flex flex-wrap gap-1 align-items-center mt-1">' +
                                depsChipsHtml +
                            '</div>' +
                            depsHiddenInputs +
                        '</div>' +
                        '<div class="mt-2 pt-2" style="border-top:1px dashed var(--border-color,#cbd5e1);">' +
                            '<div class="mb-1">' +
                                '<span class="small font-weight-bold">Gate-Checkliste / Prüffragen (' + gFields.length + ')</span>' +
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
                                '<option value="date" ' + (gf.type === 'date' ? 'selected' : '') + '>Datum</option>' +
                            '</select>' +
                            '<input type="text" class="form-control form-control-sm gf-opts" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" data-fidx="' + fIdx + '" placeholder="ok:Erfüllt, nok:Nicht erfüllt" value="' + esc(gfOpts) + '">' +
                            '<button type="button" class="btn btn-outline btn-sm text-danger btn-del-gf" style="padding:0.15rem 0.4rem;" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" data-fidx="' + fIdx + '">×</button>' +
                        '</div>';
                    });
                    html += '<div class="mt-2 text-center">' +
                        '<button type="button" class="btn btn-outline btn-sm btn-add-gate-field w-100" style="border:1px dashed var(--border-color,#cbd5e1);padding:0.25rem 0.5rem;font-size:0.75rem;" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '">+ Prüffrage hinzufügen</button>' +
                    '</div>' +
                    '</div>';

                    var gTestCases = Array.isArray(g.default_test_cases) ? g.default_test_cases : [];
                    html += '<div class="mt-2 pt-2" style="border-top:1px dashed var(--border-color,#cbd5e1);">' +
                        '<div class="mb-1">' +
                            '<span class="small font-weight-bold" style="color:var(--text-color,#1e293b);">📋 Standard-Testfälle / Vordefinierte Testmatrix (' + gTestCases.length + ')</span>' +
                        '</div>' +
                        '<small class="text-muted d-block mb-2" style="font-size:0.75rem;">Vordefinierte Testzeilen, die bei neuen Anträgen automatisch in die Testmatrix dieses Gates vorbefüllt werden (F-047).</small>';

                    if (!gTestCases.length) {
                        html += '<p class="text-muted small mb-0" style="font-style:italic;">Keine Standard-Testfälle für dieses Gate hinterlegt (Tester erfassen Testfälle manuell).</p>';
                    } else {
                        gTestCases.forEach(function (tc, tcIdx) {
                            html += '<div style="display:grid;grid-template-columns:1.5fr 2fr auto;gap:0.4rem;margin-bottom:0.35rem;align-items:center;">' +
                                '<input type="text" class="form-control form-control-sm tc-title" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" data-tcidx="' + tcIdx + '" placeholder="Funktionsbezeichnung / Testfall" value="' + esc(tc.title || '') + '">' +
                                '<input type="text" class="form-control form-control-sm tc-expected" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" data-tcidx="' + tcIdx + '" placeholder="Erwartetes Verhalten" value="' + esc(tc.expected || '') + '">' +
                                '<button type="button" class="btn btn-outline btn-sm text-danger btn-del-tc" style="padding:0.15rem 0.4rem;" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '" data-tcidx="' + tcIdx + '" title="Testfall entfernen">×</button>' +
                            '</div>';
                        });
                    }
                    html += '<div class="mt-2 text-center">' +
                        '<button type="button" class="btn btn-outline btn-sm btn-add-gate-tc w-100" style="border:1px dashed var(--border-color,#cbd5e1);padding:0.25rem 0.5rem;font-size:0.75rem;" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '">+ Standard-Testfall hinzufügen</button>' +
                    '</div>' +
                    '</div>';

                    html += '</div>';
                });
            }
            html += '<div class="mt-3">' +
                '<button type="button" class="btn btn-outline-primary btn-sm btn-add-gate w-100" data-sidx="' + sIdx + '" style="border:2px dashed var(--border-color,#cbd5e1);background:var(--bg-surface,#fff);padding:0.5rem;font-weight:500;">' +
                    '+ Prüf-Gate zu dieser Phase hinzufügen' +
                '</button>' +
            '</div>';
            html += '</div>';
        });
        stagesContainer.innerHTML = html;
        var dagWrapper = document.getElementById('dag-graph-wrapper');
        if (dagWrapper && dagWrapper.style.display !== 'none') {
            renderDagGraph();
        }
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
        // Sync Governance (Schritt 2 Baukasten)
        document.querySelectorAll('.gov-key').forEach(function (el) {
            var idx = parseInt(el.getAttribute('data-idx'), 10);
            if (!govSchema[idx]) return;
            if (!isStandardGovKey(govSchema[idx].key)) {
                govSchema[idx].key = el.value.trim();
            }
        });
        document.querySelectorAll('.gov-label').forEach(function (el) {
            var idx = parseInt(el.getAttribute('data-idx'), 10);
            if (!govSchema[idx]) return;
            govSchema[idx].label = el.value.trim();
        });
        document.querySelectorAll('.gov-type').forEach(function (el) {
            var idx = parseInt(el.getAttribute('data-idx'), 10);
            if (!govSchema[idx]) return;
            if (!isStandardGovKey(govSchema[idx].key)) {
                govSchema[idx].type = el.value;
            }
        });
        document.querySelectorAll('.gov-opts-source').forEach(function (el) {
            var idx = parseInt(el.getAttribute('data-idx'), 10);
            if (!govSchema[idx]) return;
            var val = el.value.trim();
            if (val === 'custom') {
                delete govSchema[idx].options_source;
            } else {
                govSchema[idx].options_source = val;
            }
        });
        document.querySelectorAll('.gov-opts').forEach(function (el) {
            var idx = parseInt(el.getAttribute('data-idx'), 10);
            if (!govSchema[idx]) return;
            var opts = parseOptionsString(el.value);
            if (opts.length) govSchema[idx].options = opts;
            else delete govSchema[idx].options;
        });
        document.querySelectorAll('.gov-help').forEach(function (el) {
            var idx = parseInt(el.getAttribute('data-idx'), 10);
            if (!govSchema[idx]) return;
            govSchema[idx].help_text = el.value.trim();
        });
        document.querySelectorAll('.gov-placeholder').forEach(function (el) {
            var idx = parseInt(el.getAttribute('data-idx'), 10);
            if (!govSchema[idx]) return;
            govSchema[idx].placeholder = el.value.trim();
        });
        document.querySelectorAll('.gov-req').forEach(function (el) {
            var idx = parseInt(el.getAttribute('data-idx'), 10);
            if (!govSchema[idx]) return;
            govSchema[idx].required = el.checked;
        });
        document.querySelectorAll('.gov-active').forEach(function (el) {
            var idx = parseInt(el.getAttribute('data-idx'), 10);
            if (!govSchema[idx]) return;
            govSchema[idx].is_active = el.checked;
        });

        // service_center_id ist zwingend aktiv und Pflichtfeld
        govSchema.forEach(function (f) {
            if (f.key === 'service_center_id') {
                f.required = true;
                f.is_active = true;
            }
        });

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
        document.querySelectorAll('.intake-opts-source').forEach(function (el) {
            var idx = parseInt(el.getAttribute('data-idx'), 10);
            if (!intakeSchema[idx]) return;
            var val = el.value.trim();
            if (val === 'custom') {
                delete intakeSchema[idx].options_source;
            } else {
                intakeSchema[idx].options_source = val;
            }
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
        document.querySelectorAll('.intake-cond-enabled').forEach(function (chk) {
            var idx = parseInt(chk.getAttribute('data-idx'), 10);
            if (!intakeSchema[idx]) return;
            if (chk.checked) {
                var box = chk.closest('.intake-cond-box');
                if (!box) return;
                var fSel = box.querySelector('.intake-cond-field');
                var fCustom = box.querySelector('.intake-cond-custom-field');
                var opSel = box.querySelector('.intake-cond-op');
                var valSel = box.querySelector('.intake-cond-val-select');
                var valInp = box.querySelector('.intake-cond-val-text');

                var fieldVal = (fSel && fSel.value === '__custom__') ? (fCustom ? fCustom.value.trim() : '') : (fSel ? fSel.value.trim() : '');
                var opVal = opSel ? opSel.value : 'equals';
                var valVal = '';
                if (opVal === 'is_not_empty' || opVal === 'is_empty' || opVal === 'not_empty' || opVal === 'empty') {
                    valVal = '1';
                } else if (valSel && valSel.style.display !== 'none') {
                    valVal = valSel.value;
                } else if (valInp) {
                    valVal = valInp.value.trim();
                }

                intakeSchema[idx].depends_on = {
                    field: fieldVal,
                    operator: opVal,
                    value: valVal
                };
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
            if (stagesDef[s] && stagesDef[s].gates[g]) {
                stagesDef[s].gates[g].assignee_type = el.value;
                if (el.value === 'requester') {
                    stagesDef[s].gates[g].assignee_value = 'requester';
                }
            }
        });
        document.querySelectorAll('.gate-aval').forEach(function (el) {
            var s = parseInt(el.getAttribute('data-sidx'), 10);
            var g = parseInt(el.getAttribute('data-gidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g]) stagesDef[s].gates[g].assignee_value = el.value.trim();
        });
        stagesDef.forEach(function (st, s) {
            (st.gates || []).forEach(function (g, gIdx) {
                var depInputs = document.querySelectorAll('.gate-dep-val[data-sidx="' + s + '"][data-gidx="' + gIdx + '"]');
                var checkedDeps = [];
                depInputs.forEach(function (chk) {
                    var v = chk.value.trim();
                    if (v && checkedDeps.indexOf(v) === -1) checkedDeps.push(v);
                });
                var barEl = document.querySelector('.gate-dag-bar[data-sidx="' + s + '"][data-gidx="' + gIdx + '"]');
                if (barEl) {
                    g.depends_on_gate_keys = checkedDeps;
                }
            });
        });
        document.querySelectorAll('.gate-cond-enabled').forEach(function (chk) {
            var s = parseInt(chk.getAttribute('data-sidx'), 10);
            var g = parseInt(chk.getAttribute('data-gidx'), 10);
            if (!stagesDef[s] || !stagesDef[s].gates[g]) return;
            if (chk.checked) {
                var box = chk.closest('.gate-cond-box');
                if (!box) return;
                var fSel = box.querySelector('.gate-cond-field');
                var fCustom = box.querySelector('.gate-cond-custom-field');
                var opSel = box.querySelector('.gate-cond-op');
                var valSel = box.querySelector('.gate-cond-val-select');
                var valInp = box.querySelector('.gate-cond-val-text');

                var fieldVal = (fSel && fSel.value === '__custom__') ? (fCustom ? fCustom.value.trim() : '') : (fSel ? fSel.value.trim() : '');
                var opVal = opSel ? opSel.value : 'equals';
                var valVal = '';
                if (opVal === 'is_not_empty' || opVal === 'is_empty' || opVal === 'not_empty' || opVal === 'empty') {
                    valVal = '1';
                } else if (valSel && valSel.style.display !== 'none') {
                    valVal = valSel.value;
                } else if (valInp) {
                    valVal = valInp.value.trim();
                }

                stagesDef[s].gates[g].condition = {
                    field: fieldVal,
                    operator: opVal,
                    value: (opVal === 'in' || opVal === 'not_in') && valVal.indexOf('|') > -1 ? valVal.split('|') : valVal
                };
            } else {
                stagesDef[s].gates[g].condition = null;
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
                if (v > 0) {
                    if (v <= 60) {
                        stagesDef[s].gates[g].target_duration_days = v;
                        stagesDef[s].gates[g].sla_target_minutes = v * 480;
                    } else {
                        stagesDef[s].gates[g].sla_target_minutes = v;
                        stagesDef[s].gates[g].target_duration_days = Math.ceil(v / 480);
                    }
                } else {
                    stagesDef[s].gates[g].sla_target_minutes = null;
                    stagesDef[s].gates[g].target_duration_days = null;
                }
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

        document.querySelectorAll('.tc-title').forEach(function (el) {
            var s = parseInt(el.getAttribute('data-sidx'), 10);
            var g = parseInt(el.getAttribute('data-gidx'), 10);
            var tc = parseInt(el.getAttribute('data-tcidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g]) {
                if (!Array.isArray(stagesDef[s].gates[g].default_test_cases)) {
                    stagesDef[s].gates[g].default_test_cases = [];
                }
                if (stagesDef[s].gates[g].default_test_cases[tc]) {
                    stagesDef[s].gates[g].default_test_cases[tc].title = el.value.trim();
                }
            }
        });
        document.querySelectorAll('.tc-expected').forEach(function (el) {
            var s = parseInt(el.getAttribute('data-sidx'), 10);
            var g = parseInt(el.getAttribute('data-gidx'), 10);
            var tc = parseInt(el.getAttribute('data-tcidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g] && stagesDef[s].gates[g].default_test_cases && stagesDef[s].gates[g].default_test_cases[tc]) {
                stagesDef[s].gates[g].default_test_cases[tc].expected = el.value.trim();
            }
        });

        var recEl = document.getElementById('completion_recipients');
        var recList = recEl ? recEl.value.split(',').map(function (x) { return x.trim(); }).filter(Boolean) : [];

        pdfConfig = {
            completion_recipients: recList
        };

        var cleanStages = JSON.parse(JSON.stringify(stagesDef));
        cleanStages.forEach(function (st) {
            (st.gates || []).forEach(function (g) {
                if (g.condition && (!g.condition.field || String(g.condition.field).trim() === '')) {
                    g.condition = null;
                }
            });
        });
        var cleanIntake = JSON.parse(JSON.stringify(intakeSchema));
        cleanIntake.forEach(function (f) {
            if (f.depends_on && (!f.depends_on.field || String(f.depends_on.field).trim() === '')) {
                delete f.depends_on;
            }
        });

        document.getElementById('governance_form_schema_json').value = JSON.stringify(govSchema);
        document.getElementById('intake_form_schema_json').value = JSON.stringify(cleanIntake);
        document.getElementById('stages_definition_json').value = JSON.stringify(cleanStages);
        document.getElementById('pdf_config_json').value = JSON.stringify(pdfConfig);
    }

    function focusElement(selector, block) {
        setTimeout(function () {
            var el = document.querySelector(selector);
            if (el) {
                el.scrollIntoView({ behavior: 'smooth', block: block || 'nearest' });
                el.focus();
                if (typeof el.select === 'function') {
                    el.select();
                }
            }
        }, 60);
    }

    document.getElementById('btn-add-gov-field').addEventListener('click', function () {
        syncFromDom();
        govSchema.push({
            key: 'gov_custom_' + (govSchema.length + 1),
            label: 'Neues Governance- / Budget-Feld',
            type: 'text',
            required: false,
            is_standard: false,
            is_active: true,
            placeholder: '',
            help_text: ''
        });
        renderGovernanceFields();
        syncFromDom();
        var newIdx = govSchema.length - 1;
        focusElement('.gov-label[data-idx="' + newIdx + '"]');
    });

    var selAddStd = document.getElementById('select-add-standard-gov-field');
    if (selAddStd) {
        selAddStd.addEventListener('change', function () {
            var key = this.value;
            if (!key) return;
            var fieldDef = null;
            for (var i = 0; i < defaultStandardGovFields.length; i++) {
                if (defaultStandardGovFields[i].key === key) {
                    fieldDef = defaultStandardGovFields[i];
                    break;
                }
            }
            if (fieldDef) {
                syncFromDom();
                govSchema.push(JSON.parse(JSON.stringify(fieldDef)));
                renderGovernanceFields();
                syncFromDom();
                var newIdx = govSchema.length - 1;
                focusElement('.gov-label[data-idx="' + newIdx + '"]');
            }
            this.value = '';
        });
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
        var newIdx = intakeSchema.length - 1;
        focusElement('.intake-label[data-idx="' + newIdx + '"]');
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
        var newSIdx = stagesDef.length - 1;
        focusElement('.stage-title[data-sidx="' + newSIdx + '"]', 'center');
    });

    var btnInsertTest = document.getElementById('btn-insert-standard-test-stage');
    if (btnInsertTest) {
        btnInsertTest.addEventListener('click', function () {
            syncFromDom();
            var hasTestStage = stagesDef.some(function (st) {
                return (st.stage_key || '').indexOf('test') > -1 || (st.gates || []).some(function (g) {
                    return (g.gate_key || '').indexOf('test_') === 0;
                });
            });

            if (hasTestStage && !confirm('Es existiert bereits eine Test-Phase oder Test-Gates in diesem Blueprint. Möchten Sie die Standard-Testphase (F-047) dennoch einfügen?')) {
                return;
            }

            var prevGateKeys = [];
            stagesDef.forEach(function (st) {
                if ((st.stage_key || '').indexOf('test') === -1 && (st.stage_key || '').indexOf('commercial') === -1) {
                    (st.gates || []).forEach(function (g) {
                        if (g.gate_key && prevGateKeys.indexOf(g.gate_key) === -1) {
                            prevGateKeys.push(g.gate_key);
                        }
                    });
                }
            });

            var newTestStage = {
                stage_key: 'stage_3_testing',
                title: 'Phase 3: Test, Integration & Qualitätssicherung',
                description: 'Parallele Durchführung von technischem Test durch das Service-Center sowie fachlicher Integration und Funktion durch den Antragsteller.',
                gates: [
                    {
                        gate_key: 'test_technical',
                        title: 'Technischer Test & Systemstabilität',
                        assignee_type: 'service_center',
                        assignee_value: 'selected',
                        required_approvals_count: 1,
                        sla_target_minutes: null,
                        depends_on_gate_keys: prevGateKeys.slice(0, 2),
                        condition: null,
                        preferred_document_categories: ['architecture_diagram', 'product_sheet'],
                        form_schema: [
                            {
                                key: 'tech_test_summary',
                                label: 'Zusammenfassung des technischen Tests',
                                type: 'textarea',
                                required: true,
                                placeholder: 'Bewertung von Authentifizierung, SSO, Netzwerkverbindung, Stabilität und Bereitstellung'
                            }
                        ],
                        default_test_cases: [
                            { title: 'SSO- & MFA-Authentifizierung', expected: 'Erfolgreicher Login via Unternehmens-SSO (OIDC/SAML)' },
                            { title: 'Netzwerk- & Firewall-Konnektivität', expected: 'Vollständige Erreichbarkeit aller benötigten Endpunkte/Ports' },
                            { title: 'Berechtigungs- & Rollenmodell', expected: 'Rollenkonzept entspricht Minimal-Privilegien und greift fehlerfrei' }
                        ]
                    },
                    {
                        gate_key: 'test_functional_integration',
                        title: 'Fachliche Integration & Schnittstellen',
                        assignee_type: 'requester',
                        assignee_value: 'requester',
                        required_approvals_count: 1,
                        sla_target_minutes: null,
                        depends_on_gate_keys: prevGateKeys.slice(0, 2),
                        condition: null,
                        preferred_document_categories: ['product_sheet'],
                        form_schema: [
                            {
                                key: 'integration_test_summary',
                                label: 'Zusammenfassung der Integrationsprüfung',
                                type: 'textarea',
                                required: true,
                                placeholder: 'Bewertung des Datenflusses und Schnittstellen zu vor- und nachgelagerten Systemen'
                            }
                        ],
                        default_test_cases: [
                            { title: 'End-to-End Datenfluss & Schnittstellen', expected: 'Datenaustausch mit vor- und nachgelagerten Systemen funktioniert' },
                            { title: 'Import- & Exportfunktionen', expected: 'Dateiexporte und -importe werden korrekt und vollständig verarbeitet' }
                        ]
                    },
                    {
                        gate_key: 'test_functional_features',
                        title: 'Fachliche Funktion & Kernanwendungsfälle',
                        assignee_type: 'requester',
                        assignee_value: 'requester',
                        required_approvals_count: 1,
                        sla_target_minutes: null,
                        depends_on_gate_keys: prevGateKeys.slice(0, 2),
                        condition: null,
                        preferred_document_categories: ['product_sheet'],
                        form_schema: [
                            {
                                key: 'functional_test_summary',
                                label: 'Zusammenfassung der Funktionsprüfung',
                                type: 'textarea',
                                required: true,
                                placeholder: 'Bewertung der Fachlogik, Usability und Eignung für den Fachbereich'
                            }
                        ],
                        default_test_cases: [
                            { title: 'Kern-Geschäftslogik & Workflows', expected: 'Fachliche Standard-Workflows lassen sich fehlerfrei durchführen' },
                            { title: 'Benutzeroberfläche & Usability', expected: 'UI entspricht den fachlichen Anforderungen und Erwartungen' }
                        ]
                    }
                ]
            };

            var commercialIdx = -1;
            for (var i = 0; i < stagesDef.length; i++) {
                if ((stagesDef[i].stage_key || '').indexOf('commercial') > -1) {
                    commercialIdx = i;
                    break;
                }
            }

            if (commercialIdx > -1) {
                stagesDef.splice(commercialIdx, 0, newTestStage);
            } else {
                stagesDef.push(newTestStage);
            }

            renderStages();
            syncFromDom();
            var targetIdx = commercialIdx > -1 ? commercialIdx : (stagesDef.length - 1);
            focusElement('.stage-title[data-sidx="' + targetIdx + '"]', 'center');
        });
    }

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
                form_schema: [],
                default_test_cases: []
            });
            renderStages();
            syncFromDom();
            var newGIdx = stagesDef[sIdx].gates.length - 1;
            focusElement('.gate-title[data-sidx="' + sIdx + '"][data-gidx="' + newGIdx + '"]', 'center');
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
            var newFIdx = stagesDef[sIdx3].gates[gIdx3].form_schema.length - 1;
            focusElement('.gf-label[data-sidx="' + sIdx3 + '"][data-gidx="' + gIdx3 + '"][data-fidx="' + newFIdx + '"]');
        } else if (t.classList.contains('btn-del-gf')) {
            syncFromDom();
            var sIdx4 = parseInt(t.getAttribute('data-sidx'), 10);
            var gIdx4 = parseInt(t.getAttribute('data-gidx'), 10);
            var fIdx4 = parseInt(t.getAttribute('data-fidx'), 10);
            stagesDef[sIdx4].gates[gIdx4].form_schema.splice(fIdx4, 1);
            renderStages();
            syncFromDom();
        } else if (t.classList.contains('btn-add-gate-tc')) {
            syncFromDom();
            var sIdxTc = parseInt(t.getAttribute('data-sidx'), 10);
            var gIdxTc = parseInt(t.getAttribute('data-gidx'), 10);
            if (!Array.isArray(stagesDef[sIdxTc].gates[gIdxTc].default_test_cases)) {
                stagesDef[sIdxTc].gates[gIdxTc].default_test_cases = [];
            }
            var nextTc = stagesDef[sIdxTc].gates[gIdxTc].default_test_cases.length + 1;
            stagesDef[sIdxTc].gates[gIdxTc].default_test_cases.push({
                title: 'Neuer Testfall #' + nextTc,
                expected: 'Erwartetes Verhalten dokumentieren'
            });
            renderStages();
            syncFromDom();
            var newTcIdx = stagesDef[sIdxTc].gates[gIdxTc].default_test_cases.length - 1;
            focusElement('.tc-title[data-sidx="' + sIdxTc + '"][data-gidx="' + gIdxTc + '"][data-tcidx="' + newTcIdx + '"]');
        } else if (t.classList.contains('btn-del-tc')) {
            syncFromDom();
            var sIdxTc2 = parseInt(t.getAttribute('data-sidx'), 10);
            var gIdxTc2 = parseInt(t.getAttribute('data-gidx'), 10);
            var tcIdx2  = parseInt(t.getAttribute('data-tcidx'), 10);
            if (Array.isArray(stagesDef[sIdxTc2].gates[gIdxTc2].default_test_cases)) {
                stagesDef[sIdxTc2].gates[gIdxTc2].default_test_cases.splice(tcIdx2, 1);
            }
            renderStages();
            syncFromDom();
        } else if (t.classList.contains('btn-move-stage-up')) {
            syncFromDom();
            var sUp = parseInt(t.getAttribute('data-sidx'), 10);
            if (sUp > 0) {
                var tmpS = stagesDef[sUp];
                stagesDef[sUp] = stagesDef[sUp - 1];
                stagesDef[sUp - 1] = tmpS;
                renderStages();
                syncFromDom();
            }
        } else if (t.classList.contains('btn-move-stage-down')) {
            syncFromDom();
            var sDown = parseInt(t.getAttribute('data-sidx'), 10);
            if (sDown < stagesDef.length - 1) {
                var tmpSD = stagesDef[sDown];
                stagesDef[sDown] = stagesDef[sDown + 1];
                stagesDef[sDown + 1] = tmpSD;
                renderStages();
                syncFromDom();
            }
        } else if (t.classList.contains('btn-move-gate-up')) {
            syncFromDom();
            var sIdxGu = parseInt(t.getAttribute('data-sidx'), 10);
            var gIdxGu = parseInt(t.getAttribute('data-gidx'), 10);
            if (stagesDef[sIdxGu] && gIdxGu > 0) {
                var tmpG = stagesDef[sIdxGu].gates[gIdxGu];
                stagesDef[sIdxGu].gates[gIdxGu] = stagesDef[sIdxGu].gates[gIdxGu - 1];
                stagesDef[sIdxGu].gates[gIdxGu - 1] = tmpG;
                renderStages();
                syncFromDom();
            }
        } else if (t.classList.contains('btn-move-gate-down')) {
            syncFromDom();
            var sIdxGd = parseInt(t.getAttribute('data-sidx'), 10);
            var gIdxGd = parseInt(t.getAttribute('data-gidx'), 10);
            if (stagesDef[sIdxGd] && gIdxGd < stagesDef[sIdxGd].gates.length - 1) {
                var tmpGD = stagesDef[sIdxGd].gates[gIdxGd];
                stagesDef[sIdxGd].gates[gIdxGd] = stagesDef[sIdxGd].gates[gIdxGd + 1];
                stagesDef[sIdxGd].gates[gIdxGd + 1] = tmpGD;
                renderStages();
                syncFromDom();
            }
        } else if (t.classList.contains('btn-del-gov')) {
            syncFromDom();
            var gIdxDel = parseInt(t.getAttribute('data-idx'), 10);
            govSchema.splice(gIdxDel, 1);
            renderGovernanceFields();
            syncFromDom();
        } else if (t.classList.contains('btn-cond-help')) {
            document.getElementById('modal-condition-help').style.display = 'flex';
        } else if (t.classList.contains('btn-edit-gate-deps')) {
            syncFromDom();
            var sIdxEd = parseInt(t.getAttribute('data-sidx'), 10);
            var gIdxEd = parseInt(t.getAttribute('data-gidx'), 10);
            if (stagesDef[sIdxEd] && stagesDef[sIdxEd].gates[gIdxEd]) {
                activeDepsTarget.sIdx = sIdxEd;
                activeDepsTarget.gIdx = gIdxEd;
                var curG = stagesDef[sIdxEd].gates[gIdxEd];
                activeDepsTarget.tempDeps = Array.isArray(curG.depends_on_gate_keys) ? curG.depends_on_gate_keys.slice() : [];
                document.getElementById('modal-deps-target-title').textContent = curG.title || curG.gate_key;
                document.getElementById('modal-deps-target-key').textContent = '(' + (curG.gate_key || 'kein Key') + ')';
                document.getElementById('modal-deps-target-stage').textContent = stagesDef[sIdxEd].title || ('Phase #' + (sIdxEd + 1));
                var filterInpEl = document.getElementById('modal-deps-filter');
                if (filterInpEl) filterInpEl.value = '';
                renderModalDepsList();
                document.getElementById('modal-gate-deps').style.display = 'flex';
            }
        } else if (t.classList.contains('btn-del-dep-chip')) {
            syncFromDom();
            var sIdxChip = parseInt(t.getAttribute('data-sidx'), 10);
            var gIdxChip = parseInt(t.getAttribute('data-gidx'), 10);
            var depToRemove = t.getAttribute('data-dep');
            if (stagesDef[sIdxChip] && stagesDef[sIdxChip].gates[gIdxChip]) {
                var curDeps = Array.isArray(stagesDef[sIdxChip].gates[gIdxChip].depends_on_gate_keys)
                    ? stagesDef[sIdxChip].gates[gIdxChip].depends_on_gate_keys
                    : [];
                stagesDef[sIdxChip].gates[gIdxChip].depends_on_gate_keys = curDeps.filter(function (k) { return k !== depToRemove; });
                renderStages();
                syncFromDom();
            }
        } else if (t.classList.contains('btn-close-deps-modal')) {
            document.getElementById('modal-gate-deps').style.display = 'none';
        } else if (t.id === 'btn-save-gate-deps') {
            if (activeDepsTarget.sIdx !== null && activeDepsTarget.gIdx !== null && stagesDef[activeDepsTarget.sIdx] && stagesDef[activeDepsTarget.sIdx].gates[activeDepsTarget.gIdx]) {
                stagesDef[activeDepsTarget.sIdx].gates[activeDepsTarget.gIdx].depends_on_gate_keys = activeDepsTarget.tempDeps.slice();
                renderStages();
                syncFromDom();
                document.getElementById('modal-gate-deps').style.display = 'none';
            }
        } else if (t.id === 'btn-deps-select-prev-stages') {
            if (activeDepsTarget.sIdx !== null) {
                for (var s = 0; s < activeDepsTarget.sIdx; s++) {
                    (stagesDef[s].gates || []).forEach(function (g) {
                        if (g.gate_key && activeDepsTarget.tempDeps.indexOf(g.gate_key) === -1) {
                            activeDepsTarget.tempDeps.push(g.gate_key);
                        }
                    });
                }
                renderModalDepsList();
            }
        } else if (t.id === 'btn-deps-clear-all') {
            activeDepsTarget.tempDeps = [];
            renderModalDepsList();
        } else if (t.classList.contains('btn-deps-stage-all')) {
            var stIdxAll = parseInt(t.getAttribute('data-stage'), 10);
            if (stagesDef[stIdxAll]) {
                (stagesDef[stIdxAll].gates || []).forEach(function (g, gI) {
                    if (stIdxAll === activeDepsTarget.sIdx && gI === activeDepsTarget.gIdx) return;
                    if (g.gate_key && activeDepsTarget.tempDeps.indexOf(g.gate_key) === -1) {
                        activeDepsTarget.tempDeps.push(g.gate_key);
                    }
                });
                renderModalDepsList();
            }
        } else if (t.classList.contains('btn-deps-stage-none')) {
            var stIdxNone = parseInt(t.getAttribute('data-stage'), 10);
            if (stagesDef[stIdxNone]) {
                (stagesDef[stIdxNone].gates || []).forEach(function (g) {
                    var idx = activeDepsTarget.tempDeps.indexOf(g.gate_key);
                    if (idx > -1) activeDepsTarget.tempDeps.splice(idx, 1);
                });
                renderModalDepsList();
            }
        } else if (t.closest('.modal-dep-item')) {
            var depItem = t.closest('.modal-dep-item');
            var depKey = depItem.getAttribute('data-key');
            var idx2 = activeDepsTarget.tempDeps.indexOf(depKey);
            if (idx2 > -1) {
                activeDepsTarget.tempDeps.splice(idx2, 1);
            } else {
                activeDepsTarget.tempDeps.push(depKey);
            }
            renderModalDepsList();
        }
    });

    var btnDagToggle = document.getElementById('btn-toggle-dag-graph');
    if (btnDagToggle) {
        btnDagToggle.addEventListener('click', function () {
            var wrapper = document.getElementById('dag-graph-wrapper');
            if (!wrapper) return;
            syncFromDom();
            if (wrapper.style.display === 'none') {
                wrapper.style.display = 'block';
                renderDagGraph();
                btnDagToggle.classList.add('btn-primary');
                btnDagToggle.classList.remove('btn-outline');
            } else {
                wrapper.style.display = 'none';
                btnDagToggle.classList.remove('btn-primary');
                btnDagToggle.classList.add('btn-outline');
            }
        });
    }

    var filterInp = document.getElementById('modal-deps-filter');
    if (filterInp) {
        filterInp.addEventListener('input', function () {
            renderModalDepsList();
        });
    }

    document.addEventListener('change', function (ev) {
        if (ev.target.classList.contains('gate-atype')) {
            syncFromDom();
            renderStages();
        } else if (ev.target.classList.contains('gate-cond-enabled')) {
            var boxG = ev.target.closest('.gate-cond-box');
            if (boxG) {
                var builderG = boxG.querySelector('.gate-cond-builder');
                if (builderG) builderG.style.display = ev.target.checked ? 'block' : 'none';
                updateConditionLivePreview(boxG, 'gate');
            }
            syncFromDom();
        } else if (ev.target.classList.contains('gate-cond-field') || ev.target.classList.contains('gate-cond-op')) {
            var boxG2 = ev.target.closest('.gate-cond-box');
            if (boxG2) {
                updateConditionValueContainer(boxG2, 'gate');
            }
            syncFromDom();
        } else if (ev.target.classList.contains('gate-cond-val-select')) {
            var boxG3 = ev.target.closest('.gate-cond-box');
            if (boxG3) updateConditionLivePreview(boxG3, 'gate');
            syncFromDom();
        } else if (ev.target.classList.contains('gov-type') || ev.target.classList.contains('gov-opts-source') || ev.target.classList.contains('gov-active')) {
            syncFromDom();
            renderGovernanceFields();
        } else if (ev.target.classList.contains('intake-type') || ev.target.classList.contains('intake-opts-source')) {
            syncFromDom();
            renderIntakeFields();
        } else if (ev.target.classList.contains('intake-cond-enabled')) {
            var boxI = ev.target.closest('.intake-cond-box');
            if (boxI) {
                var builderI = boxI.querySelector('.intake-cond-builder');
                if (builderI) builderI.style.display = ev.target.checked ? 'block' : 'none';
                var curIdx = parseInt(boxI.getAttribute('data-idx'), 10);
                updateConditionLivePreview(boxI, 'intake', intakeSchema[curIdx] ? intakeSchema[curIdx].key : '');
            }
            syncFromDom();
        } else if (ev.target.classList.contains('intake-cond-field') || ev.target.classList.contains('intake-cond-op')) {
            var boxI2 = ev.target.closest('.intake-cond-box');
            if (boxI2) {
                var curIdx2 = parseInt(boxI2.getAttribute('data-idx'), 10);
                updateConditionValueContainer(boxI2, 'intake', intakeSchema[curIdx2] ? intakeSchema[curIdx2].key : '');
            }
            syncFromDom();
        } else if (ev.target.classList.contains('intake-cond-val-select')) {
            var boxI3 = ev.target.closest('.intake-cond-box');
            if (boxI3) {
                var curIdx3 = parseInt(boxI3.getAttribute('data-idx'), 10);
                updateConditionLivePreview(boxI3, 'intake', intakeSchema[curIdx3] ? intakeSchema[curIdx3].key : '');
            }
            syncFromDom();
        }
    });

    document.addEventListener('input', function (ev) {
        if (ev.target.classList.contains('gate-cond-val-text') || ev.target.classList.contains('gate-cond-custom-field')) {
            var boxG = ev.target.closest('.gate-cond-box');
            if (boxG) updateConditionLivePreview(boxG, 'gate');
        } else if (ev.target.classList.contains('intake-cond-val-text') || ev.target.classList.contains('intake-cond-custom-field')) {
            var boxI = ev.target.closest('.intake-cond-box');
            if (boxI) {
                var curIdx = parseInt(boxI.getAttribute('data-idx'), 10);
                updateConditionLivePreview(boxI, 'intake', intakeSchema[curIdx] ? intakeSchema[curIdx].key : '');
            }
        }
    });

    // ==========================================
    // JSON-Code-Editor & Modus-Umschaltung
    // ==========================================
    var currentMode = 'visual';
    var visualSections = document.getElementById('visual-designer-sections');
    var jsonSection = document.getElementById('json-designer-section');
    var rawJsonEl = document.getElementById('raw-blueprint-json');
    var jsonAlert = document.getElementById('json-editor-alert');
    var jsonSuccess = document.getElementById('json-editor-success');
    var btnModeVisual = document.getElementById('btn-mode-visual');
    var btnModeJson = document.getElementById('btn-mode-json');
    var modeBadge = document.getElementById('active-mode-badge');

    function getFullBlueprintJsonObject() {
        syncFromDom();
        var cleanStages = JSON.parse(JSON.stringify(stagesDef));
        cleanStages.forEach(function (st) {
            (st.gates || []).forEach(function (g) {
                if (g.condition && (!g.condition.field || String(g.condition.field).trim() === '')) {
                    g.condition = null;
                }
            });
        });
        var cleanIntake = JSON.parse(JSON.stringify(intakeSchema));
        cleanIntake.forEach(function (f) {
            if (f.depends_on && (!f.depends_on.field || String(f.depends_on.field).trim() === '')) {
                delete f.depends_on;
            }
        });
        return {
            stages: cleanStages,
            governance_form_schema: govSchema,
            intake_form_schema: cleanIntake,
            pdf_config: pdfConfig
        };
    }

    function applyJsonEditorToState() {
        if (!rawJsonEl) return true;
        if (jsonAlert) jsonAlert.style.display = 'none';
        if (jsonSuccess) jsonSuccess.style.display = 'none';

        var text = rawJsonEl.value;
        var parsed;
        try {
            parsed = JSON.parse(text);
        } catch (err) {
            if (jsonAlert) {
                jsonAlert.textContent = '❌ Ungültige JSON-Syntax: ' + err.message;
                jsonAlert.style.display = 'block';
            }
            return false;
        }

        if (typeof parsed !== 'object' || parsed === null) {
            if (jsonAlert) {
                jsonAlert.textContent = '❌ Das JSON muss ein valides JSON-Objekt sein (z.B. { "stages": [...] }).';
                jsonAlert.style.display = 'block';
            }
            return false;
        }

        if (Array.isArray(parsed.stages)) {
            stagesDef = parsed.stages;
        }
        if (Array.isArray(parsed.governance_form_schema)) {
            govSchema = parsed.governance_form_schema;
        }
        if (Array.isArray(parsed.intake_form_schema)) {
            intakeSchema = parsed.intake_form_schema;
        }
        if (typeof parsed.pdf_config === 'object' && parsed.pdf_config !== null) {
            pdfConfig = parsed.pdf_config;
            var recEl = document.getElementById('completion_recipients');
            if (recEl) {
                recEl.value = Array.isArray(pdfConfig.completion_recipients)
                    ? pdfConfig.completion_recipients.join(', ')
                    : (pdfConfig.completion_recipients || '');
            }
        }

        var cleanStages = JSON.parse(JSON.stringify(stagesDef));
        cleanStages.forEach(function (st) {
            (st.gates || []).forEach(function (g) {
                if (g.condition && (!g.condition.field || String(g.condition.field).trim() === '')) {
                    g.condition = null;
                }
            });
        });
        var cleanIntake = JSON.parse(JSON.stringify(intakeSchema));
        cleanIntake.forEach(function (f) {
            if (f.depends_on && (!f.depends_on.field || String(f.depends_on.field).trim() === '')) {
                delete f.depends_on;
            }
        });

        document.getElementById('governance_form_schema_json').value = JSON.stringify(govSchema);
        document.getElementById('intake_form_schema_json').value = JSON.stringify(cleanIntake);
        document.getElementById('stages_definition_json').value = JSON.stringify(cleanStages);
        document.getElementById('pdf_config_json').value = JSON.stringify(pdfConfig);

        return true;
    }

    function switchToVisualMode() {
        if (!applyJsonEditorToState()) {
            return;
        }
        currentMode = 'visual';
        renderGovernanceFields();
        renderIntakeFields();
        renderStages();
        if (jsonSection) jsonSection.style.display = 'none';
        if (visualSections) visualSections.style.display = 'block';
        if (btnModeVisual) {
            btnModeVisual.className = 'btn btn-sm btn-primary';
            btnModeVisual.style.border = '';
            btnModeVisual.style.background = '';
        }
        if (btnModeJson) {
            btnModeJson.className = 'btn btn-sm btn-outline';
            btnModeJson.style.border = 'none';
            btnModeJson.style.background = 'transparent';
        }
        if (modeBadge) {
            modeBadge.className = 'badge badge-info';
            modeBadge.textContent = 'Visueller Designer';
        }
    }

    function switchToJsonMode() {
        syncFromDom();
        currentMode = 'json';
        if (rawJsonEl) {
            rawJsonEl.value = JSON.stringify(getFullBlueprintJsonObject(), null, 2);
        }
        if (jsonAlert) jsonAlert.style.display = 'none';
        if (jsonSuccess) jsonSuccess.style.display = 'none';
        if (visualSections) visualSections.style.display = 'none';
        if (jsonSection) jsonSection.style.display = 'block';
        if (btnModeJson) {
            btnModeJson.className = 'btn btn-sm btn-primary';
            btnModeJson.style.border = '';
            btnModeJson.style.background = '';
        }
        if (btnModeVisual) {
            btnModeVisual.className = 'btn btn-sm btn-outline';
            btnModeVisual.style.border = 'none';
            btnModeVisual.style.background = 'transparent';
        }
        if (modeBadge) {
            modeBadge.className = 'badge badge-warning';
            modeBadge.textContent = '{ } JSON-Code-Editor aktiv';
        }
        if (rawJsonEl) rawJsonEl.focus();
    }

    if (btnModeVisual) {
        btnModeVisual.addEventListener('click', function () {
            if (currentMode !== 'visual') {
                switchToVisualMode();
            }
        });
    }

    if (btnModeJson) {
        btnModeJson.addEventListener('click', function () {
            if (currentMode !== 'json') {
                switchToJsonMode();
            }
        });
    }

    var btnJsonBeautify = document.getElementById('btn-json-beautify');
    if (btnJsonBeautify) {
        btnJsonBeautify.addEventListener('click', function () {
            try {
                var obj = JSON.parse(rawJsonEl.value);
                rawJsonEl.value = JSON.stringify(obj, null, 2);
                if (jsonAlert) jsonAlert.style.display = 'none';
                if (jsonSuccess) {
                    jsonSuccess.textContent = '✅ JSON wurde erfolgreich mit 2 Leerzeichen formatiert.';
                    jsonSuccess.style.display = 'block';
                    setTimeout(function () { jsonSuccess.style.display = 'none'; }, 2500);
                }
            } catch (err) {
                if (jsonSuccess) jsonSuccess.style.display = 'none';
                if (jsonAlert) {
                    jsonAlert.textContent = '❌ Syntaxfehler: ' + err.message;
                    jsonAlert.style.display = 'block';
                }
            }
        });
    }

    var btnJsonValidate = document.getElementById('btn-json-validate');
    if (btnJsonValidate) {
        btnJsonValidate.addEventListener('click', function () {
            try {
                JSON.parse(rawJsonEl.value);
                if (jsonAlert) jsonAlert.style.display = 'none';
                if (jsonSuccess) {
                    jsonSuccess.textContent = '✅ JSON ist syntaktisch vollkommen fehlerfrei.';
                    jsonSuccess.style.display = 'block';
                    setTimeout(function () { jsonSuccess.style.display = 'none'; }, 2500);
                }
            } catch (err) {
                if (jsonSuccess) jsonSuccess.style.display = 'none';
                if (jsonAlert) {
                    jsonAlert.textContent = '❌ Syntaxfehler: ' + err.message;
                    jsonAlert.style.display = 'block';
                }
            }
        });
    }

    var btnJsonCopy = document.getElementById('btn-json-copy');
    if (btnJsonCopy) {
        btnJsonCopy.addEventListener('click', function () {
            var val = rawJsonEl ? rawJsonEl.value : '';
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(val).then(function () {
                    if (jsonSuccess) {
                        jsonSuccess.textContent = '📋 Vollständiges Blueprint-JSON in Zwischenablage kopiert.';
                        jsonSuccess.style.display = 'block';
                        setTimeout(function () { jsonSuccess.style.display = 'none'; }, 2500);
                    }
                });
            } else {
                if (rawJsonEl) {
                    rawJsonEl.select();
                    document.execCommand('copy');
                }
                if (jsonSuccess) {
                    jsonSuccess.textContent = '📋 Vollständiges Blueprint-JSON in Zwischenablage kopiert.';
                    jsonSuccess.style.display = 'block';
                    setTimeout(function () { jsonSuccess.style.display = 'none'; }, 2500);
                }
            }
        });
    }

    function syncDefaultScDropdown() {
        var scSelect = document.getElementById('bp_sc');
        if (!scSelect) return;
        var curVal = scSelect.value;
        var checkboxes = document.querySelectorAll('.allowed-sc-checkbox');
        var checkedItems = [];
        checkboxes.forEach(function (cb) {
            if (cb.checked) {
                checkedItems.push({ id: cb.value, name: cb.getAttribute('data-name') || cb.value });
            }
        });

        if (checkedItems.length === 0 && checkboxes.length > 0) {
            alert('Mindestens ein Service-Center muss freigegeben bleiben.');
            checkboxes[0].checked = true;
            checkedItems.push({ id: checkboxes[0].value, name: checkboxes[0].getAttribute('data-name') || checkboxes[0].value });
        }

        var opts = '';
        var curValFound = false;
        checkedItems.forEach(function (item) {
            if (item.id === curVal) {
                curValFound = true;
            }
            opts += '<option value="' + esc(item.id) + '">' + esc(item.name) + '</option>';
        });
        scSelect.innerHTML = opts;

        if (curValFound) {
            scSelect.value = curVal;
        } else if (checkedItems.length > 0) {
            scSelect.value = checkedItems[0].id;
        }
    }

    var btnScAll = document.getElementById('btn-sc-select-all');
    if (btnScAll) {
        btnScAll.addEventListener('click', function () {
            document.querySelectorAll('.allowed-sc-checkbox').forEach(function (cb) { cb.checked = true; });
            syncDefaultScDropdown();
        });
    }

    var btnScInvert = document.getElementById('btn-sc-invert');
    if (btnScInvert) {
        btnScInvert.addEventListener('click', function () {
            document.querySelectorAll('.allowed-sc-checkbox').forEach(function (cb) { cb.checked = !cb.checked; });
            syncDefaultScDropdown();
        });
    }

    document.querySelectorAll('.allowed-sc-checkbox').forEach(function (cb) {
        cb.addEventListener('change', function () {
            syncDefaultScDropdown();
        });
    });

    document.getElementById('blueprint-designer-form').addEventListener('submit', function (ev) {
        var scCheckboxes = document.querySelectorAll('.allowed-sc-checkbox:checked');
        if (scCheckboxes.length === 0) {
            ev.preventDefault();
            alert('Bitte wählen Sie mindestens ein freigegebenes Service-Center für diesen Blueprint aus.');
            return false;
        }

        if (currentMode === 'json') {
            if (!applyJsonEditorToState()) {
                ev.preventDefault();
                alert('Das Formular kann nicht gespeichert werden, da das Blueprint-JSON Syntaxfehler enthält. Bitte korrigieren Sie das JSON vor dem Speichern.');
                return false;
            }
        } else {
            syncFromDom();
        }
    });

    syncDefaultScDropdown();
    renderGovernanceFields();
    renderIntakeFields();
    renderStages();
})();
</script>

