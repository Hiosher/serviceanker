<?php
declare(strict_types=1);

/**
 * @var bool $isEdit
 * @var \App\Models\AppProcurementBlueprint|null $blueprint
 * @var array<int, array<string, mixed>> $defaultGovernanceSchema
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<\App\Models\Role> $roles
 * @var list<\App\Models\User> $users
 * @var list<\App\Models\OrgPosition> $positions
 * @var list<\App\Enums\ProcurementDocumentCategory> $documentCategories
 * @var list<\App\Enums\CiType> $ciTypes
 * @var list<\App\Models\SlaProfile> $slaProfiles
 */

$defaultIntake = $blueprint !== null ? $blueprint->intakeFormSchema : [
    [
        'key' => 'business_justification',
        'label' => 'Fachlicher Nutzen & Begründung',
        'type' => 'textarea',
        'required' => true,
        'help_text' => 'Welches fachliche Problem löst die Anwendung?',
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

$fallbackTriageStage = $defaultTriageStage ?? [
    'stage_key'   => 'stage_0_triage',
    'title'       => 'Phase 0: Vorprüfung (Triage) & Rollen-Zustimmung',
    'description' => 'Initiale Vollständigkeitsprüfung durch das federführende Service-Center sowie formale Rollenübernahme.',
    'gates'       => [
        [
            'gate_key'                      => 'gate_triage_sc',
            'title'                         => 'Service-Center Triage & Prozess-Freigabe',
            'assignee_type'                 => 'service_center',
            'assignee_value'                => 'default',
            'required'                      => true,
            'required_approvals_count'      => 1,
            'sla_target_minutes'            => null,
            'depends_on_gate_keys'          => [],
            'condition'                     => null,
            'auto_approve_condition'        => null,
            'preferred_document_categories' => [],
            'required_document_categories'  => [],
            'form_schema'                   => [
                [
                    'key'      => 'triage_completeness_ok',
                    'label'    => 'Antrag und Unterlagen für Start der Fachprüfungen vollständig?',
                    'type'     => 'select',
                    'required' => true,
                    'options'  => [
                        ['value' => 'yes', 'label' => 'Ja – Vollständig & plausibel'],
                        ['value' => 'conditions', 'label' => 'Ja – Mit Hinweisen für Fachprüfer'],
                    ],
                ],
            ],
            'default_test_cases'            => [],
        ],
        [
            'gate_key'                      => 'gate_acceptance_business_owner',
            'title'                         => 'Zustimmung Anwendungsverantwortung',
            'assignee_type'                 => 'business_owner',
            'assignee_value'                => 'from_request',
            'required'                      => true,
            'required_approvals_count'      => 1,
            'sla_target_minutes'            => null,
            'depends_on_gate_keys'          => ['gate_triage_sc'],
            'condition'                     => null,
            'auto_approve_condition'        => null,
            'preferred_document_categories' => [],
            'required_document_categories'  => [],
            'form_schema'                   => [],
            'default_test_cases'            => [],
        ],
        [
            'gate_key'                      => 'gate_acceptance_functional_admin',
            'title'                         => 'Zustimmung Fachliche Administration',
            'assignee_type'                 => 'functional_admin',
            'assignee_value'                => 'from_request',
            'required'                      => true,
            'required_approvals_count'      => 1,
            'sla_target_minutes'            => null,
            'depends_on_gate_keys'          => ['gate_triage_sc'],
            'condition'                     => null,
            'auto_approve_condition'        => null,
            'preferred_document_categories' => [],
            'required_document_categories'  => [],
            'form_schema'                   => [],
            'default_test_cases'            => [],
        ],
        [
            'gate_key'                      => 'gate_acceptance_technical_owner',
            'title'                         => 'Zustimmung Technische Administration',
            'assignee_type'                 => 'technical_owner',
            'assignee_value'                => 'from_request',
            'required'                      => true,
            'required_approvals_count'      => 1,
            'sla_target_minutes'            => null,
            'depends_on_gate_keys'          => ['gate_triage_sc'],
            'condition'                     => null,
            'auto_approve_condition'        => null,
            'preferred_document_categories' => [],
            'required_document_categories'  => [],
            'form_schema'                   => [],
            'default_test_cases'            => [],
        ],
    ],
];

$defaultStages = $normalizedStages ?? ($blueprint !== null
    ? $blueprint->stagesDefinition
    : [
    $fallbackTriageStage,
    [
        'stage_key' => 'stage_1_architecture',
        'title' => 'Phase 1: Vorprüfung & IT-Architektur',
        'description' => 'Prüfung auf vorhandene Standardlösungen und technische Machbarkeit.',
        'gates' => [
            [
                'gate_key' => 'gate_architecture',
                'title' => 'IT-Architektur & Technik',
                'assignee_type' => 'role',
                'assignee_value' => 'agent',
                'required' => true,
                'depends_on_gate_keys' => [
                    'gate_acceptance_business_owner',
                    'gate_acceptance_functional_admin',
                    'gate_acceptance_technical_owner',
                ],
                'condition' => null,
                'preferred_document_categories' => ['product_sheet', 'architecture_diagram'],
                'form_schema' => [
                    [
                        'key' => 'arch_duplicate_checked',
                        'label' => 'Redundanzprüfung im Anwendungsbestand durchgeführt?',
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
        'title' => 'Phase 2: Sicherheits-, Datenschutz- & Richtlinienprüfung',
        'description' => 'Parallele Fachbereichsprüfungen anhand von Sicherheitskonzepten, AVV und Zertifikaten.',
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
                        'placeholder' => 'Bewertung von Authentifizierung, Netzwerkverbindung, Stabilität und Bereitstellung',
                    ],
                ],
                'default_test_cases' => [
                    ['title' => 'SSO- & MFA-Authentifizierung', 'expected' => 'Erfolgreiche Anmeldung über Unternehmens-SSO (OIDC/SAML)'],
                    ['title' => 'Netzwerk- & Firewall-Verbindung', 'expected' => 'Vollständige Erreichbarkeit aller benötigten Endpunkte'],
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
                        'placeholder' => 'Bewertung des Datenflusses und der Schnittstellen zu vor- und nachgelagerten Systemen',
                    ],
                ],
                'default_test_cases' => [
                    ['title' => 'Datenfluss & Schnittstellen', 'expected' => 'Datenaustausch mit vor- und nachgelagerten Systemen funktioniert'],
                    ['title' => 'Import- & Exportfunktionen', 'expected' => 'Dateiexporte und -importe werden vollständig verarbeitet'],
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
                        'placeholder' => 'Bewertung der Fachlogik, Bedienbarkeit und Eignung für den Fachbereich',
                    ],
                ],
                'default_test_cases' => [
                    ['title' => 'Kern-Geschäftslogik & Abläufe', 'expected' => 'Fachliche Standardabläufe lassen sich fehlerfrei durchführen'],
                    ['title' => 'Benutzeroberfläche & Bedienbarkeit', 'expected' => 'Oberfläche entspricht den fachlichen Anforderungen'],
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
]);

$defaultGovernance = $normalizedGovernance ?? ($blueprint !== null ? $blueprint->governanceFormSchema : ($defaultGovernanceSchema ?? []));

$fallbackTransitionConfig = $defaultTransitionConfig ?? [
    'create_cmdb_ci'          => ['default' => true,  'required' => false],
    'create_sam_contract'     => ['default' => false, 'required' => false],
    'create_sam_license_pool' => ['default' => false, 'required' => false],
    'create_rollout_change'   => ['default' => true,  'required' => false],
];

$defaultPdfConfig = $blueprint !== null ? $blueprint->pdfConfig : [
    'completion_recipients'        => [],
    'custom_stages_include_triage' => true,
    'transition_config'            => $fallbackTransitionConfig,
];
$transitionConfig = array_replace_recursive(
    $fallbackTransitionConfig,
    is_array($defaultPdfConfig['transition_config'] ?? null) ? $defaultPdfConfig['transition_config'] : []
);

$formAction = $isEdit && $blueprint !== null
    ? '/admin/app-procurement/blueprints/' . (int) $blueprint->id
    : '/admin/app-procurement/blueprints';

$csrfToken = \App\Core\Session::getCsrfToken();
$rolesJson = json_encode(array_map(static fn($r) => ['slug' => $r->slug, 'name' => $r->name], $roles ?? []), JSON_UNESCAPED_UNICODE);
$usersJson = json_encode(array_map(static fn($u) => ['id' => (string) $u->id, 'name' => $u->fullName() . ' (' . $u->email . ')'], $users ?? []), JSON_UNESCAPED_UNICODE);
$scsJson   = json_encode(array_map(static fn($sc) => ['id' => (string) $sc->id, 'name' => $sc->name], $serviceCenters ?? []), JSON_UNESCAPED_UNICODE);
$posJson   = json_encode(array_map(static fn($p) => ['id' => (string) $p->id, 'name' => $p->name . ($p->code ? ' (' . $p->code . ')' : '')], $positions ?? []), JSON_UNESCAPED_UNICODE);
$docCatsJson = json_encode(array_map(static fn($c) => ['value' => $c->value, 'label' => $c->label()], $documentCategories ?? []), JSON_UNESCAPED_UNICODE);
?>

<div class="proc-toolbar">
    <div class="proc-toolbar-actions">
        <a href="/admin/app-procurement/blueprints" class="btn btn-outline btn-sm">
            <?= svg_icon('arrow-left') ?> Zurück zur Übersicht
        </a>
        <?php if ($isEdit && $blueprint !== null && $blueprint->id > 0): ?>
            <form method="post" action="/admin/app-procurement/blueprints/<?= (int) $blueprint->id ?>/clone" class="inline-form">
                <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">
                <button type="submit" class="btn btn-outline btn-sm">
                    <?= svg_icon('copy') ?> Als neue Vorlage klonen
                </button>
            </form>
        <?php endif; ?>
    </div>
    <div class="proc-tabs">
        <button type="button" class="btn btn-sm btn-secondary" id="btn-mode-visual">
            <?= svg_icon('sliders') ?> Visueller Designer
        </button>
        <button type="button" class="btn btn-sm btn-outline" id="btn-mode-json">
            <?= svg_icon('code') ?> JSON-Editor
        </button>
    </div>
</div>

<form method="post"
      action="<?= e((string) $formAction) ?>"
      id="blueprint-designer-form"
      data-gov-schema="<?= e((string) json_encode($defaultGovernance, JSON_UNESCAPED_UNICODE)) ?>"
      data-intake-schema="<?= e((string) json_encode($defaultIntake, JSON_UNESCAPED_UNICODE)) ?>"
      data-stages-def="<?= e((string) json_encode($defaultStages, JSON_UNESCAPED_UNICODE)) ?>"
      data-pdf-config="<?= e((string) json_encode($defaultPdfConfig, JSON_UNESCAPED_UNICODE)) ?>"
      data-default-gov="<?= e((string) json_encode($defaultGovernanceSchema ?? [], JSON_UNESCAPED_UNICODE)) ?>"
      data-roles="<?= e((string) $rolesJson) ?>"
      data-users="<?= e((string) $usersJson) ?>"
      data-scs="<?= e((string) $scsJson) ?>"
      data-positions="<?= e((string) $posJson) ?>"
      data-doc-categories="<?= e((string) $docCatsJson) ?>">
    <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">
    <input type="hidden" name="governance_form_schema_json" id="governance_form_schema_json" value="<?= e((string) json_encode($defaultGovernance, JSON_UNESCAPED_UNICODE)) ?>">
    <input type="hidden" name="intake_form_schema_json" id="intake_form_schema_json" value="<?= e((string) json_encode($defaultIntake, JSON_UNESCAPED_UNICODE)) ?>">
    <input type="hidden" name="stages_definition_json" id="stages_definition_json" value="<?= e((string) json_encode($defaultStages, JSON_UNESCAPED_UNICODE)) ?>">
    <input type="hidden" name="pdf_config_json" id="pdf_config_json" value="<?= e((string) json_encode($defaultPdfConfig, JSON_UNESCAPED_UNICODE)) ?>">

    <!-- 1. Stammdaten -->
    <div class="card mb-lg bp-section-card" id="bp-section-1">
        <div class="card-header flex-between">
            <h2 class="mb-0">
                <?= $isEdit ? 'Prozessvorlage bearbeiten: ' . e((string) ($blueprint?->name ?? '')) : 'Neue Prozessvorlage konfigurieren' ?>
            </h2>
            <span class="badge badge-info" id="active-mode-badge">Visueller Designer</span>
        </div>
        <div class="card-body form-stack">
            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="bp_name">Name der Prozessvorlage *</label>
                    <input type="text" id="bp_name" name="name" class="form-control" required
                           value="<?= e((string) ($blueprint?->name ?? '')) ?>"
                           placeholder="z. B. Standard Cloud- &amp; Anwendungsbeschaffung">
                </div>
                <div class="form-group mb-0">
                    <label for="bp_slug">Technische Kennung *</label>
                    <input type="text" id="bp_slug" name="slug" class="form-control text-mono" required
                           pattern="[a-z0-9\-_]+"
                           value="<?= e((string) ($blueprint?->slug ?? '')) ?>"
                           placeholder="z. B. standard-app-onboarding">
                </div>
            </div>

            <?php
            $currentScId = $blueprint?->defaultServiceCenterId ?? 1;
            $allowedScIds = $blueprint?->allowedServiceCenterIds ?? [];
            if ($allowedScIds === []) {
                $allowedScIds = array_map(static fn($sc) => (int) $sc->id, $serviceCenters ?? []);
            }
            ?>
            <div class="form-group mb-0">
                <label>Freigegebene Service-Center *</label>
                <div class="proc-toolbar-actions adm-bp-sc-actions">
                    <button type="button" class="btn btn-outline btn-sm" id="btn-sc-select-all">Alle auswählen</button>
                    <button type="button" class="btn btn-outline btn-sm" id="btn-sc-invert">Auswahl umkehren</button>
                </div>
                <div class="proc-subbox adm-bp-sc-grid">
                    <?php foreach ($serviceCenters as $sc): ?>
                        <?php $isScChecked = in_array((int) $sc->id, $allowedScIds, true); ?>
                        <label class="adm-bp-sc-item">
                            <input type="checkbox" name="allowed_service_center_ids[]" class="allowed-sc-checkbox" value="<?= (int) $sc->id ?>" data-name="<?= e((string) $sc->name) ?>" <?= $isScChecked ? 'checked' : '' ?>>
                            <span><?= e((string) $sc->name) ?><?= !empty($sc->codePrefix) ? ' (' . e((string) $sc->codePrefix) . ')' : '' ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="bp_sc">Federführendes Standard-Service-Center *</label>
                    <select id="bp_sc" name="default_service_center_id" class="form-control" required>
                        <?php foreach ($serviceCenters as $sc): ?>
                            <option value="<?= (int) $sc->id ?>" <?= ($currentScId === (int) $sc->id) ? 'selected' : '' ?>>
                                <?= e((string) $sc->name) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="bp_ci_type">Standard Inventar-Gerätetyp *</label>
                    <select id="bp_ci_type" name="default_ci_type" class="form-control" required>
                        <?php $currentCiType = $blueprint?->defaultCiType ?? 'software'; ?>
                        <?php foreach ($ciTypes as $ct): ?>
                            <option value="<?= e((string) $ct->value) ?>" <?= ($currentCiType === $ct->value) ? 'selected' : '' ?>>
                                <?= e((string) $ct->label()) ?> (<?= e((string) $ct->value) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="bp_status">Status</label>
                    <select id="bp_status" name="is_active" class="form-control">
                        <option value="1" <?= ($blueprint === null || $blueprint->isActive) ? 'selected' : '' ?>>Aktiv (für Antragsteller wählbar)</option>
                        <option value="0" <?= ($blueprint !== null && !$blueprint->isActive) ? 'selected' : '' ?>>Inaktiv (Entwurf / Archiviert)</option>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <label for="bp_notification_recipients">Zusätzlicher Abschluss-Verteiler (optional)</label>
                    <input type="text" id="bp_notification_recipients" name="notification_recipients" class="form-control"
                           value="<?= e((string) implode(', ', $blueprint?->notificationRecipients ?? [])) ?>"
                           placeholder="einkauf@firma.de, controlling@firma.de">
                    <small class="form-hint">Format: Kommagetrennte E-Mail-Adressen</small>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-0">
                    <label for="bp_target_completion_days">Frist-Gesamtlaufzeit (Werktage)</label>
                    <input type="number" id="bp_target_completion_days" name="target_completion_days" class="form-control" min="1" max="365"
                           value="<?= e((string) ($blueprint?->targetCompletionDays ?? '')) ?>"
                           placeholder="z. B. 20">
                </div>
                <div class="form-group mb-0">
                    <label for="bp_sla_profile">Arbeitszeit- &amp; Feiertagskalender</label>
                    <select id="bp_sla_profile" name="sla_profile_id" class="form-control">
                        <option value="">Standard (Mo–Fr 08:00–17:00 Uhr, Bundesfeiertage)</option>
                        <?php foreach ($slaProfiles ?? [] as $sp): ?>
                            <option value="<?= (int) $sp->id ?>" <?= ($blueprint?->slaProfileId === $sp->id) ? 'selected' : '' ?>>
                                <?= e((string) $sp->name) ?> (<?= e((string) $sp->timezone) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group mb-0">
                <label for="bp_desc">Beschreibung für Antragsteller</label>
                <textarea id="bp_desc" name="description" class="form-control" rows="2"
                          placeholder="Kurze Erläuterung, wofür diese Prozessvorlage genutzt wird..."><?= e((string) ($blueprint?->description ?? '')) ?></textarea>
            </div>
        </div>
    </div>

    <!-- JSON-Editor Modus -->
    <div id="json-designer-section" class="card mb-lg adm-bp-hidden-init">
        <div class="card-header flex-between">
            <h2 class="mb-0"><?= svg_icon('code') ?> Prozessvorlage als JSON bearbeiten</h2>
            <div class="proc-toolbar-actions">
                <button type="button" class="btn btn-outline btn-sm" id="btn-json-beautify">
                    <?= svg_icon('sliders') ?> Formatieren
                </button>
                <button type="button" class="btn btn-outline btn-sm" id="btn-json-validate">
                    <?= svg_icon('check-circle') ?> Prüfen
                </button>
                <button type="button" class="btn btn-outline btn-sm" id="btn-json-copy">
                    <?= svg_icon('copy') ?> Kopieren
                </button>
            </div>
        </div>
        <div class="card-body">
            <div id="json-editor-alert" class="alert alert-error adm-bp-mb-md adm-bp-hidden-init"></div>
            <div id="json-editor-success" class="alert alert-success adm-bp-mb-md adm-bp-hidden-init"></div>
            <div class="form-group mb-0">
                <textarea id="raw-blueprint-json" class="form-control bp-code-editor adm-bp-json-editor" spellcheck="false" aria-label="Prozessvorlage JSON"></textarea>
            </div>
            <small class="form-hint d-block">
                Schlüssel: <code>stages</code>, <code>governance_form_schema</code>, <code>intake_form_schema</code> und <code>pdf_config</code>.
            </small>
        </div>
    </div>

    <!-- Visueller Designer (Bereiche 2 bis 5) + Rechte Strukturübersicht -->
    <div id="bp-designer-split" class="bp-designer-split">
        <div id="visual-designer-sections" class="bp-designer-main">
            <div class="card mb-lg bp-section-card bp-section-collapsible" id="bp-section-2" data-section-id="bp-section-2">
                <div class="card-header flex-between bp-section-header">
                    <div class="bp-section-header-main">
                        <button type="button"
                                class="bp-collapse-toggle btn-toggle-section-collapse"
                                data-section-id="bp-section-2"
                                aria-expanded="true"
                                aria-controls="bp-section-2-body"
                                title="Schritt 2 einklappen"
                                aria-label="Schritt 2 einklappen">
                            <?= svg_icon('chevron-down') ?>
                        </button>
                        <h2 class="mb-0 bp-section-heading">
                            <button type="button"
                                    class="bp-section-header-trigger"
                                    data-section-id="bp-section-2"
                                    aria-expanded="true"
                                    aria-controls="bp-section-2-body">
                                2. Verantwortlichkeiten, Mengengerüst &amp; Budget (Schritt 2)
                            </button>
                        </h2>
                    </div>
                    <span class="badge badge-neutral" id="bp-section-2-count"><?= count($defaultGovernance) ?> <?= count($defaultGovernance) === 1 ? 'Feld' : 'Felder' ?></span>
                </div>
                <div class="card-body bp-section-body" id="bp-section-2-body">
                    <div id="gov-fields-container"></div>
                    <div class="proc-toolbar-actions adm-bp-section-actions" id="gov-fields-actions">
                        <button type="button" class="btn btn-outline btn-sm bp-dashed-btn adm-bp-flex-1" id="btn-add-gov-field">
                            <?= svg_icon('plus') ?> Zusatzfeld für Schritt 2 hinzufügen
                        </button>
                        <select id="select-add-standard-gov-field" class="form-control form-control-sm adm-bp-std-gov-select">
                            <option value="">+ Standardfeld wieder hinzufügen...</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="card mb-lg bp-section-card bp-section-collapsible" id="bp-section-3" data-section-id="bp-section-3">
                <div class="card-header flex-between bp-section-header">
                    <div class="bp-section-header-main">
                        <button type="button"
                                class="bp-collapse-toggle btn-toggle-section-collapse"
                                data-section-id="bp-section-3"
                                aria-expanded="true"
                                aria-controls="bp-section-3-body"
                                title="Schritt 3 einklappen"
                                aria-label="Schritt 3 einklappen">
                            <?= svg_icon('chevron-down') ?>
                        </button>
                        <h2 class="mb-0 bp-section-heading">
                            <button type="button"
                                    class="bp-section-header-trigger"
                                    data-section-id="bp-section-3"
                                    aria-expanded="true"
                                    aria-controls="bp-section-3-body">
                                3. Fachlicher &amp; regulatorischer Fragebogen (Schritt 3)
                            </button>
                        </h2>
                    </div>
                    <span class="badge badge-neutral" id="bp-section-3-count"><?= count($defaultIntake) ?> <?= count($defaultIntake) === 1 ? 'Fachfrage' : 'Fachfragen' ?></span>
                </div>
                <div class="card-body bp-section-body" id="bp-section-3-body">
                    <div id="intake-fields-container"></div>
                    <div class="adm-bp-section-actions">
                        <button type="button" class="btn btn-outline btn-sm bp-dashed-btn" id="btn-add-intake-field">
                            <?= svg_icon('plus') ?> Fachfrage hinzufügen
                        </button>
                    </div>
                </div>
            </div>

            <div class="card mb-lg bp-section-card" id="bp-section-4">
                <div class="card-header flex-between">
                    <h2 class="mb-0">4. Prozess-Phasen &amp; Prüfschritte</h2>
                    <div class="proc-toolbar-actions">
                        <button type="button" class="btn btn-outline btn-sm" id="btn-stages-toggle-all">
                            <?= svg_icon('chevrons-up-down') ?> <span>Alle zuklappen</span>
                        </button>
                        <button type="button" class="btn btn-outline btn-sm" id="btn-toggle-dag-graph">
                            <?= svg_icon('git-branch') ?> Ablaufgraph anzeigen
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <div id="dag-graph-wrapper" class="proc-subbox mb-lg adm-bp-hidden-init"></div>
                    <div id="stages-container"></div>
                    <div class="adm-bp-stages-footer" id="stages-footer-actions">
                        <button type="button" class="btn btn-outline btn-sm bp-dashed-btn" id="btn-add-stage">
                            <?= svg_icon('plus') ?> Neue Prozess-Phase hinzufügen
                        </button>
                        <div class="proc-toolbar-actions">
                            <button type="button" class="btn btn-outline btn-sm" id="btn-insert-standard-triage-stage" title="Fügt die standardisierte Phase 0 (Service-Center Triage &amp; Übernahme der 3 Governance-Rollen) am Prozessanfang ein">
                                <?= svg_icon('shield') ?> Vorlage: Standard-Triagephase einfügen
                            </button>
                            <button type="button" class="btn btn-outline btn-sm" id="btn-insert-standard-test-stage" title="Fügt die standardisierte Test- &amp; Qualitätssicherungs-Phase mit 3 Prüfschritten und Standard-Testfällen ein">
                                <?= svg_icon('check-square') ?> Vorlage: Standard-Testphase einfügen
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-lg bp-section-card" id="bp-section-5">
                <div class="card-header">
                    <h2 class="mb-0">5. Abschluss, Betriebsüberführung &amp; Dossier-Zustellung</h2>
                </div>
                <div class="card-body form-stack">
                    <div class="form-group mb-0">
                        <label>Vorgaben für die 1-Klick Go-Live Transition (Betriebsüberführung)</label>
                        <div class="proc-subbox adm-bp-sc-grid">
                            <?php
                            $transitionItems = [
                                'create_cmdb_ci'          => 'CMDB Configuration Item (CI) anlegen',
                                'create_sam_contract'     => 'SAM-Vertrag anlegen',
                                'create_sam_license_pool' => 'SAM-Lizenzpool anlegen',
                                'create_rollout_change'   => 'Technischen Rollout-Change (CHG#) erstellen',
                            ];
                            foreach ($transitionItems as $tKey => $tLabel):
                                $tDef = !empty($transitionConfig[$tKey]['default']);
                                $tReq = !empty($transitionConfig[$tKey]['required']);
                            ?>
                                <div class="proc-subbox">
                                    <div class="text-bold mb-xs"><?= e($tLabel) ?></div>
                                    <div class="proc-toolbar-actions">
                                        <label class="adm-bp-sc-item">
                                            <input type="checkbox" class="bp-trans-default" data-trans-key="<?= e($tKey) ?>" value="1" <?= ($tDef || $tReq) ? 'checked' : '' ?>>
                                            <span>Standardmäßig vorausgewählt</span>
                                        </label>
                                        <label class="adm-bp-sc-item">
                                            <input type="checkbox" class="bp-trans-required" data-trans-key="<?= e($tKey) ?>" value="1" <?= $tReq ? 'checked' : '' ?>>
                                            <span>Verpflichtend (Pflicht bei Go-Live)</span>
                                        </label>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <small class="form-hint">
                            Lege fest, welche Artefakte bei der Betriebsüberführung (Go-Live Transition) standardmäßig aktiviert oder verpflichtend zu erzeugen sind.
                        </small>
                    </div>

                    <div class="form-group mb-0">
                        <label for="completion_recipients">
                            Automatische Dossier-Zustellung bei Freigabe (E-Mail-Empfänger)
                        </label>
                        <input type="text" id="completion_recipients" class="form-control"
                               placeholder="isb@firma.de, einkauf@firma.de, compliance@firma.de"
                               value="<?= e((string) implode(', ', (array) ($defaultPdfConfig['completion_recipients'] ?? []))) ?>">
                        <small class="form-hint">
                            Format: Kommagetrennte E-Mail-Adressen. Dokumenttitel und Fußzeile pflegst du in den <a href="/admin/settings?tab=procurement">Systemeinstellungen</a>.
                        </small>
                    </div>
                </div>
            </div>
        </div>

        <aside class="bp-outline-sidebar card" id="bp-outline-sidebar" aria-label="Blueprint-Strukturübersicht">
            <div class="bp-outline-header">
                <div class="bp-outline-title-wrap">
                    <?= svg_icon('list') ?>
                    <h3 class="bp-outline-title">Strukturübersicht</h3>
                </div>
                <button type="button"
                        class="btn btn-outline btn-xs bp-outline-mobile-toggle"
                        id="btn-outline-mobile-toggle"
                        aria-expanded="false"
                        aria-controls="bp-outline-body">
                    <?= svg_icon('chevron-down') ?>
                    <span class="bp-outline-mobile-toggle-label">Anzeigen</span>
                </button>
            </div>
            <div class="bp-outline-body" id="bp-outline-body">
                <nav class="bp-outline-list" id="bp-outline-list" aria-label="Abschnitte, Phasen und Prüfschritte"></nav>
            </div>
            <div class="bp-outline-footer">
                <button type="button" class="btn btn-outline btn-sm bp-outline-action-btn" id="btn-outline-toggle-all">
                    <?= svg_icon('chevrons-up-down') ?>
                    <span>Alle zuklappen</span>
                </button>
                <button type="submit" class="btn btn-secondary btn-sm bp-outline-action-btn" id="btn-outline-save">
                    <?= svg_icon('save') ?>
                    <span>Speichern</span>
                </button>
            </div>
        </aside>
    </div>

    <div class="proc-toolbar mb-lg">
        <a href="/admin/app-procurement/blueprints" class="btn btn-outline">Abbrechen</a>
        <button type="submit" class="btn btn-primary">
            <?= svg_icon('check') ?> Prozessvorlage speichern
        </button>
    </div>
</form>

<!-- Dialog: Hilfe zu Bedingungen & Operatoren -->
<div id="modal-condition-help" class="sa-modal-backdrop adm-bp-modal-hidden" role="dialog" aria-modal="true" aria-labelledby="cond-help-modal-title">
    <div class="sa-modal-card sa-modal-card-lg">
        <div class="sa-modal-header">
            <h3 class="sa-modal-title" id="cond-help-modal-title">Bedingte Aktivierung &amp; Operatoren</h3>
            <button type="button" class="sa-modal-close sa-modal-close-btn" data-bp-modal-close="1" aria-label="Schließen">
                <?= svg_icon('x') ?>
            </button>
        </div>
        <div class="sa-modal-body">
            <p class="text-muted adm-bp-modal-intro">
                Mit einer Bedingung wird ein Prüfschritt nur dann aktiviert (bzw. eine Fachfrage eingeblendet), wenn die Antragsdaten die Regel erfüllen. Trifft die Bedingung nicht zu, wird der Prüfschritt automatisch als nicht erforderlich übersprungen.
            </p>

            <div class="table-responsive">
                <table class="table mb-0 adm-bp-help-table">
                    <thead>
                        <tr>
                            <th>Operator</th>
                            <th>Bedeutung</th>
                            <th>Beispiel</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><code>ist gleich (=)</code></td>
                            <td>Wert entspricht exakt dem Vergleichswert</td>
                            <td><code>Personenbezogene Daten = Ja</code></td>
                        </tr>
                        <tr>
                            <td><code>ist ungleich (&ne;)</code></td>
                            <td>Wert weicht vom Vergleichswert ab</td>
                            <td><code>Betriebsmodell &ne; Eigenbetrieb</code></td>
                        </tr>
                        <tr>
                            <td><code>ist einer von (Liste)</code></td>
                            <td>Wert ist in Pipe-Liste enthalten (<code>saas|hybrid</code>)</td>
                            <td><code>Betriebsmodell in saas|hybrid</code></td>
                        </tr>
                        <tr>
                            <td><code>ist keiner von (Liste)</code></td>
                            <td>Wert ist nicht in der Liste enthalten</td>
                            <td><code>Region nicht in de|eu</code></td>
                        </tr>
                        <tr>
                            <td><code>größer als (&gt;)</code></td>
                            <td>Numerisch größer als der Schwellenwert</td>
                            <td><code>Jahreskosten &gt; 50000</code></td>
                        </tr>
                        <tr>
                            <td><code>größer oder gleich (&ge;)</code></td>
                            <td>Numerisch größer oder gleich dem Schwellenwert</td>
                            <td><code>Benutzeranzahl &ge; 50</code></td>
                        </tr>
                        <tr>
                            <td><code>kleiner als (&lt;)</code></td>
                            <td>Numerisch kleiner als der Schwellenwert</td>
                            <td><code>Einmalkosten &lt; 10000</code></td>
                        </tr>
                        <tr>
                            <td><code>kleiner oder gleich (&le;)</code></td>
                            <td>Numerisch kleiner oder gleich dem Schwellenwert</td>
                            <td><code>Benutzeranzahl &le; 10</code></td>
                        </tr>
                        <tr>
                            <td><code>ist ausgefüllt</code></td>
                            <td>Feld wurde befüllt (kein Vergleichswert nötig)</td>
                            <td><code>Fachlicher Nutzen ist ausgefüllt</code></td>
                        </tr>
                        <tr>
                            <td><code>ist leer</code></td>
                            <td>Feld ist leer (kein Vergleichswert nötig)</td>
                            <td><code>Altsystem ist leer</code></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="sa-modal-footer">
            <button type="button" class="btn btn-secondary btn-sm" data-bp-modal-close="1">Schließen</button>
        </div>
    </div>
</div>

<!-- Dialog: Vorausgesetzte Prüfschritte festlegen -->
<div id="modal-gate-deps" class="sa-modal-backdrop adm-bp-modal-hidden" role="dialog" aria-modal="true" aria-labelledby="deps-modal-title">
    <div class="sa-modal-card sa-modal-card-xl">
        <div class="sa-modal-header">
            <div>
                <h3 class="sa-modal-title" id="deps-modal-title">Vorausgesetzte Prüfschritte festlegen</h3>
                <div class="text-muted adm-bp-deps-subtitle">
                    Ziel-Prüfschritt: <strong id="modal-deps-target-title"></strong>
                    <code id="modal-deps-target-key"></code>
                    (<span id="modal-deps-target-stage"></span>)
                </div>
            </div>
            <button type="button" class="sa-modal-close sa-modal-close-btn btn-close-deps-modal" aria-label="Schließen">
                <?= svg_icon('x') ?>
            </button>
        </div>
        <div class="sa-modal-body">
            <div class="proc-toolbar adm-bp-mb-md">
                <div class="adm-bp-deps-filter-wrap">
                    <input type="text" id="modal-deps-filter" class="form-control form-control-sm" placeholder="Prüfschritte nach Titel, Kennung oder Phase filtern..." aria-label="Prüfschritte filtern">
                </div>
                <div class="proc-toolbar-actions">
                    <button type="button" class="btn btn-outline btn-sm" id="btn-deps-select-prev-stages">
                        Alle aus Vor-Phasen
                    </button>
                    <button type="button" class="btn btn-outline btn-sm" id="btn-deps-clear-all">
                        Auswahl leeren
                    </button>
                </div>
            </div>
            <div id="modal-deps-list"></div>
        </div>
        <div class="sa-modal-footer adm-bp-modal-footer-between">
            <div class="adm-bp-deps-summary" id="modal-deps-summary"></div>
            <div class="proc-toolbar-actions">
                <button type="button" class="btn btn-outline btn-sm btn-close-deps-modal">Abbrechen</button>
                <button type="button" class="btn btn-secondary btn-sm" id="btn-save-gate-deps">
                    <?= svg_icon('check') ?> Übernehmen
                </button>
            </div>
        </div>
    </div>
</div>
