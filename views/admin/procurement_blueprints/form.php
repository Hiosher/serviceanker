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
        'label' => __('procurement.blueprints_form.defaults.intake_justification_label'),
        'type' => 'textarea',
        'required' => true,
        'help_text' => __('procurement.blueprints_form.defaults.intake_justification_help'),
    ],
    [
        'key' => 'processes_personal_data',
        'label' => __('procurement.blueprints_form.defaults.intake_gdpr_label'),
        'type' => 'select',
        'required' => true,
        'options' => [
            ['value' => 'no', 'label' => __('procurement.blueprints_form.defaults.intake_gdpr_no')],
            ['value' => 'yes_standard', 'label' => __('procurement.blueprints_form.defaults.intake_gdpr_standard')],
            ['value' => 'yes_special', 'label' => __('procurement.blueprints_form.defaults.intake_gdpr_special')],
        ],
    ],
];

$fallbackTriageStage = $defaultTriageStage ?? [
    'stage_key'   => 'stage_0_triage',
    'title'       => __('procurement.blueprints_form.defaults.stage_0_title'),
    'description' => __('procurement.blueprints_form.defaults.stage_0_desc'),
    'gates'       => [
        [
            'gate_key'                      => 'gate_triage_sc',
            'title'                         => __('procurement.blueprints_form.defaults.gate_triage_title'),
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
                    'label'    => __('procurement.blueprints_form.defaults.gate_triage_q_label'),
                    'type'     => 'select',
                    'required' => true,
                    'options'  => [
                        ['value' => 'yes', 'label' => __('procurement.blueprints_form.defaults.gate_triage_opt_yes')],
                        ['value' => 'conditions', 'label' => __('procurement.blueprints_form.defaults.gate_triage_opt_cond')],
                    ],
                ],
            ],
            'default_test_cases'            => [],
        ],
        [
            'gate_key'                      => 'gate_acceptance_business_owner',
            'title'                         => __('procurement.blueprints_form.defaults.gate_accept_bo_title'),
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
            'title'                         => __('procurement.blueprints_form.defaults.gate_accept_fa_title'),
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
            'title'                         => __('procurement.blueprints_form.defaults.gate_accept_to_title'),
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
        'title' => __('procurement.blueprints_form.defaults.stage_1_title'),
        'description' => __('procurement.blueprints_form.defaults.stage_1_desc'),
        'gates' => [
            [
                'gate_key' => 'gate_architecture',
                'title' => __('procurement.blueprints_form.defaults.gate_arch_title'),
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
                        'label' => __('procurement.blueprints_form.defaults.gate_arch_q_label'),
                        'type' => 'select',
                        'required' => true,
                        'options' => [
                            ['value' => 'no_overlap', 'label' => __('procurement.blueprints_form.defaults.gate_arch_opt_no_overlap')],
                            ['value' => 'justified', 'label' => __('procurement.blueprints_form.defaults.gate_arch_opt_justified')],
                        ],
                    ],
                ],
                'default_test_cases' => [],
            ],
        ],
    ],
    [
        'stage_key' => 'stage_2_compliance',
        'title' => __('procurement.blueprints_form.defaults.stage_2_title'),
        'description' => __('procurement.blueprints_form.defaults.stage_2_desc'),
        'gates' => [
            [
                'gate_key' => 'gate_isb',
                'title' => __('procurement.blueprints_form.defaults.gate_isb_title'),
                'assignee_type' => 'role',
                'assignee_value' => 'revisor',
                'required' => true,
                'depends_on_gate_keys' => ['gate_architecture'],
                'condition' => null,
                'preferred_document_categories' => ['toms_security', 'security_certificate'],
                'form_schema' => [
                    [
                        'key' => 'isb_tom_evaluation',
                        'label' => __('procurement.blueprints_form.defaults.gate_isb_q_label'),
                        'type' => 'select',
                        'required' => true,
                        'options' => [
                            ['value' => 'sufficient', 'label' => __('procurement.blueprints_form.defaults.gate_isb_opt_sufficient')],
                            ['value' => 'conditions', 'label' => __('procurement.blueprints_form.defaults.gate_isb_opt_conditions')],
                        ],
                    ],
                ],
                'default_test_cases' => [],
            ],
            [
                'gate_key' => 'gate_dsb',
                'title' => __('procurement.blueprints_form.defaults.gate_dsb_title'),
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
                        'label' => __('procurement.blueprints_form.defaults.gate_dsb_q_label'),
                        'type' => 'select',
                        'required' => true,
                        'options' => [
                            ['value' => 'checked_ok', 'label' => __('procurement.blueprints_form.defaults.gate_dsb_opt_ok')],
                            ['value' => 'addendum_needed', 'label' => __('procurement.blueprints_form.defaults.gate_dsb_opt_addendum')],
                        ],
                    ],
                ],
                'default_test_cases' => [],
            ],
        ],
    ],
    [
        'stage_key' => 'stage_3_testing',
        'title' => __('procurement.blueprints_form.defaults.stage_3_title'),
        'description' => __('procurement.blueprints_form.defaults.stage_3_desc'),
        'gates' => [
            [
                'gate_key' => 'test_technical',
                'title' => __('procurement.blueprints_form.defaults.gate_test_tech_title'),
                'assignee_type' => 'service_center',
                'assignee_value' => 'selected',
                'required' => true,
                'depends_on_gate_keys' => ['gate_isb', 'gate_dsb'],
                'condition' => null,
                'preferred_document_categories' => ['architecture_diagram', 'product_sheet'],
                'form_schema' => [
                    [
                        'key' => 'tech_test_summary',
                        'label' => __('procurement.blueprints_form.defaults.gate_test_tech_q_label'),
                        'type' => 'textarea',
                        'required' => true,
                        'placeholder' => __('procurement.blueprints_form.defaults.gate_test_tech_q_ph'),
                    ],
                ],
                'default_test_cases' => [
                    ['title' => __('procurement.blueprints_form.defaults.tc_sso_title'), 'expected' => __('procurement.blueprints_form.defaults.tc_sso_expected')],
                    ['title' => __('procurement.blueprints_form.defaults.tc_net_title'), 'expected' => __('procurement.blueprints_form.defaults.tc_net_expected')],
                    ['title' => __('procurement.blueprints_form.defaults.tc_rbac_title'), 'expected' => __('procurement.blueprints_form.defaults.tc_rbac_expected')],
                ],
            ],
            [
                'gate_key' => 'test_functional_integration',
                'title' => __('procurement.blueprints_form.defaults.gate_test_int_title'),
                'assignee_type' => 'requester',
                'assignee_value' => 'requester',
                'required' => true,
                'depends_on_gate_keys' => ['gate_isb', 'gate_dsb'],
                'condition' => null,
                'preferred_document_categories' => ['product_sheet'],
                'form_schema' => [
                    [
                        'key' => 'integration_test_summary',
                        'label' => __('procurement.blueprints_form.defaults.gate_test_int_q_label'),
                        'type' => 'textarea',
                        'required' => true,
                        'placeholder' => __('procurement.blueprints_form.defaults.gate_test_int_q_ph'),
                    ],
                ],
                'default_test_cases' => [
                    ['title' => __('procurement.blueprints_form.defaults.tc_flow_title'), 'expected' => __('procurement.blueprints_form.defaults.tc_flow_expected')],
                    ['title' => __('procurement.blueprints_form.defaults.tc_io_title'), 'expected' => __('procurement.blueprints_form.defaults.tc_io_expected')],
                ],
            ],
            [
                'gate_key' => 'test_functional_features',
                'title' => __('procurement.blueprints_form.defaults.gate_test_func_title'),
                'assignee_type' => 'requester',
                'assignee_value' => 'requester',
                'required' => true,
                'depends_on_gate_keys' => ['gate_isb', 'gate_dsb'],
                'condition' => null,
                'preferred_document_categories' => ['product_sheet'],
                'form_schema' => [
                    [
                        'key' => 'functional_test_summary',
                        'label' => __('procurement.blueprints_form.defaults.gate_test_func_q_label'),
                        'type' => 'textarea',
                        'required' => true,
                        'placeholder' => __('procurement.blueprints_form.defaults.gate_test_func_q_ph'),
                    ],
                ],
                'default_test_cases' => [
                    ['title' => __('procurement.blueprints_form.defaults.tc_core_title'), 'expected' => __('procurement.blueprints_form.defaults.tc_core_expected')],
                    ['title' => __('procurement.blueprints_form.defaults.tc_ui_title'), 'expected' => __('procurement.blueprints_form.defaults.tc_ui_expected')],
                ],
            ],
        ],
    ],
    [
        'stage_key' => 'stage_4_commercial',
        'title' => __('procurement.blueprints_form.defaults.stage_4_title'),
        'description' => __('procurement.blueprints_form.defaults.stage_4_desc'),
        'gates' => [
            [
                'gate_key' => 'gate_commercial',
                'title' => __('procurement.blueprints_form.defaults.gate_comm_title'),
                'assignee_type' => 'role',
                'assignee_value' => 'teamlead',
                'required' => true,
                'depends_on_gate_keys' => ['test_technical', 'test_functional_integration', 'test_functional_features'],
                'condition' => null,
                'preferred_document_categories' => ['offer'],
                'form_schema' => [
                    [
                        'key' => 'commercial_terms_ok',
                        'label' => __('procurement.blueprints_form.defaults.gate_comm_q_label'),
                        'type' => 'select',
                        'required' => true,
                        'options' => [
                            ['value' => 'approved', 'label' => __('procurement.blueprints_form.defaults.gate_comm_opt_approved')],
                            ['value' => 'renegotiate', 'label' => __('procurement.blueprints_form.defaults.gate_comm_opt_renegotiate')],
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
            <?= svg_icon('arrow-left') ?> <?= _e('procurement.common.back_to_overview') ?>
        </a>
        <?php if ($isEdit && $blueprint !== null && $blueprint->id > 0): ?>
            <form method="post" action="/admin/app-procurement/blueprints/<?= (int) $blueprint->id ?>/clone" class="inline-form">
                <input type="hidden" name="_csrf_token" value="<?= e((string) $csrfToken) ?>">
                <button type="submit" class="btn btn-outline btn-sm">
                    <?= svg_icon('copy') ?> <?= _e('procurement.blueprints_form.btn_clone_as_new') ?>
                </button>
            </form>
        <?php endif; ?>
    </div>
    <div class="proc-tabs">
        <button type="button" class="btn btn-sm btn-secondary" id="btn-mode-visual">
            <?= svg_icon('sliders') ?> <?= _e('procurement.blueprints_form.mode_visual') ?>
        </button>
        <button type="button" class="btn btn-sm btn-outline" id="btn-mode-json">
            <?= svg_icon('code') ?> <?= _e('procurement.blueprints_form.mode_json') ?>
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
            <h2 class="mb-none"><?= _e('procurement.blueprints_form.section_1_title') ?></h2>
            <span class="badge badge-info" id="active-mode-badge"><?= _e('procurement.blueprints_form.mode_visual') ?></span>
        </div>
        <div class="card-body form-stack">
            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="bp_name"><?= _e('procurement.blueprints_form.field_name') ?></label>
                    <input type="text" id="bp_name" name="name" class="form-control" required
                           value="<?= e((string) ($blueprint?->name ?? '')) ?>"
                           placeholder="<?= _e('procurement.blueprints_form.field_name_ph') ?>">
                </div>
                <div class="form-group mb-none">
                    <label for="bp_slug"><?= _e('procurement.blueprints_form.field_slug') ?></label>
                    <input type="text" id="bp_slug" name="slug" class="form-control text-mono" required
                           pattern="[a-z0-9\-_]+"
                           value="<?= e((string) ($blueprint?->slug ?? '')) ?>"
                           placeholder="<?= _e('procurement.blueprints_form.field_slug_ph') ?>">
                </div>
            </div>

            <?php
            $currentScId = $blueprint?->defaultServiceCenterId ?? 1;
            $allowedScIds = $blueprint?->allowedServiceCenterIds ?? [];
            if ($allowedScIds === []) {
                $allowedScIds = array_map(static fn($sc) => (int) $sc->id, $serviceCenters ?? []);
            }
            ?>
            <div class="form-group mb-none">
                <label><?= _e('procurement.blueprints_form.field_allowed_sc') ?></label>
                <div class="proc-toolbar-actions adm-bp-sc-actions">
                    <button type="button" class="btn btn-outline btn-sm" id="btn-sc-select-all"><?= _e('procurement.blueprints_form.btn_sc_select_all') ?></button>
                    <button type="button" class="btn btn-outline btn-sm" id="btn-sc-invert"><?= _e('procurement.blueprints_form.btn_sc_invert') ?></button>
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
                <div class="form-group mb-none">
                    <label for="bp_sc"><?= _e('procurement.blueprints_form.field_default_sc') ?></label>
                    <select id="bp_sc" name="default_service_center_id" class="form-control" required>
                        <?php foreach ($serviceCenters as $sc): ?>
                            <option value="<?= (int) $sc->id ?>" <?= ($currentScId === (int) $sc->id) ? 'selected' : '' ?>>
                                <?= e((string) $sc->name) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="bp_ci_type"><?= _e('procurement.blueprints_form.field_default_ci_type') ?></label>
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
                <div class="form-group mb-none">
                    <label for="bp_status"><?= _e('procurement.blueprints_form.field_status') ?></label>
                    <select id="bp_status" name="is_active" class="form-control">
                        <option value="1" <?= ($blueprint === null || $blueprint->isActive) ? 'selected' : '' ?>><?= _e('procurement.blueprints_form.status_active_option') ?></option>
                        <option value="0" <?= ($blueprint !== null && !$blueprint->isActive) ? 'selected' : '' ?>><?= _e('procurement.blueprints_form.status_inactive_option') ?></option>
                    </select>
                </div>
                <div class="form-group mb-none">
                    <label for="bp_notification_recipients"><?= _e('procurement.blueprints_form.field_recipients') ?></label>
                    <input type="text" id="bp_notification_recipients" name="notification_recipients" class="form-control"
                           value="<?= e((string) implode(', ', $blueprint?->notificationRecipients ?? [])) ?>"
                           placeholder="<?= _e('procurement.blueprints_form.field_recipients_ph') ?>">
                    <small class="form-hint"><?= _e('procurement.blueprints_form.field_recipients_hint') ?></small>
                </div>
            </div>

            <div class="grid-two-col">
                <div class="form-group mb-none">
                    <label for="bp_target_completion_days"><?= _e('procurement.blueprints_form.field_target_days') ?></label>
                    <input type="number" id="bp_target_completion_days" name="target_completion_days" class="form-control" min="1" max="365"
                           value="<?= e((string) ($blueprint?->targetCompletionDays ?? '')) ?>"
                           placeholder="<?= _e('procurement.blueprints_form.field_target_days_ph') ?>">
                </div>
                <div class="form-group mb-none">
                    <label for="bp_sla_profile"><?= _e('procurement.blueprints_form.field_sla_profile') ?></label>
                    <select id="bp_sla_profile" name="sla_profile_id" class="form-control">
                        <option value=""><?= _e('procurement.blueprints_form.sla_profile_default') ?></option>
                        <?php foreach ($slaProfiles ?? [] as $sp): ?>
                            <option value="<?= (int) $sp->id ?>" <?= ($blueprint?->slaProfileId === $sp->id) ? 'selected' : '' ?>>
                                <?= e((string) $sp->name) ?> (<?= e((string) $sp->timezone) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group mb-none">
                <label for="bp_desc"><?= _e('procurement.blueprints_form.field_description') ?></label>
                <textarea id="bp_desc" name="description" class="form-control" rows="2"
                          placeholder="<?= _e('procurement.blueprints_form.field_description_ph') ?>"><?= e((string) ($blueprint?->description ?? '')) ?></textarea>
            </div>
        </div>
    </div>

    <!-- JSON-Editor Modus -->
    <div id="json-designer-section" class="card mb-lg adm-bp-hidden-init">
        <div class="card-header flex-between">
            <h2 class="mb-none"><?= svg_icon('code') ?> <?= _e('procurement.blueprints_form.json_heading') ?></h2>
            <div class="proc-toolbar-actions">
                <button type="button" class="btn btn-outline btn-sm" id="btn-json-beautify">
                    <?= svg_icon('sliders') ?> <?= _e('procurement.blueprints_form.btn_json_beautify') ?>
                </button>
                <button type="button" class="btn btn-outline btn-sm" id="btn-json-validate">
                    <?= svg_icon('check-circle') ?> <?= _e('procurement.blueprints_form.btn_json_validate') ?>
                </button>
                <button type="button" class="btn btn-outline btn-sm" id="btn-json-copy">
                    <?= svg_icon('copy') ?> <?= _e('procurement.blueprints_form.btn_json_copy') ?>
                </button>
            </div>
        </div>
        <div class="card-body">
            <div id="json-editor-alert" class="alert alert-error adm-bp-mb-md adm-bp-hidden-init"></div>
            <div id="json-editor-success" class="alert alert-success adm-bp-mb-md adm-bp-hidden-init"></div>
            <div class="form-group mb-none">
                <textarea id="raw-blueprint-json" class="form-control bp-code-editor adm-bp-json-editor" spellcheck="false" aria-label="<?= _e('procurement.blueprints_form.json_editor_aria') ?>"></textarea>
            </div>
            <small class="form-hint">
                <?= _e('procurement.blueprints_form.json_keys_prefix') ?> <code>stages</code>, <code>governance_form_schema</code>, <code>intake_form_schema</code> <?= _e('procurement.blueprints_form.json_keys_and') ?> <code>pdf_config</code>.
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
                                title="<?= _e('procurement.blueprints_form.collapse_step_2') ?>"
                                aria-label="<?= _e('procurement.blueprints_form.collapse_step_2') ?>">
                            <?= svg_icon('chevron-down') ?>
                        </button>
                        <h2 class="mb-none bp-section-heading">
                            <button type="button"
                                    class="bp-section-header-trigger"
                                    data-section-id="bp-section-2"
                                    aria-expanded="true"
                                    aria-controls="bp-section-2-body">
                                <?= _e('procurement.blueprints_form.section_2_title') ?>
                            </button>
                        </h2>
                    </div>
                    <span class="badge badge-neutral" id="bp-section-2-count"><?= _e('procurement.blueprints_form.section_2_count', ['count' => count($defaultGovernance)]) ?></span>
                </div>
                <div class="card-body bp-section-body" id="bp-section-2-body">
                    <div id="gov-fields-container"></div>
                    <div class="proc-toolbar-actions adm-bp-section-actions" id="gov-fields-actions">
                        <button type="button" class="btn btn-outline btn-sm bp-dashed-btn adm-bp-flex-1" id="btn-add-gov-field">
                            <?= svg_icon('plus') ?> <?= _e('procurement.blueprints_form.btn_add_gov_field') ?>
                        </button>
                        <select id="select-add-standard-gov-field" class="form-control form-control-sm adm-bp-std-gov-select">
                            <option value=""><?= _e('procurement.blueprints_form.select_add_std_gov_field') ?></option>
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
                                title="<?= _e('procurement.blueprints_form.collapse_step_3') ?>"
                                aria-label="<?= _e('procurement.blueprints_form.collapse_step_3') ?>">
                            <?= svg_icon('chevron-down') ?>
                        </button>
                        <h2 class="mb-none bp-section-heading">
                            <button type="button"
                                    class="bp-section-header-trigger"
                                    data-section-id="bp-section-3"
                                    aria-expanded="true"
                                    aria-controls="bp-section-3-body">
                                <?= _e('procurement.blueprints_form.section_3_title') ?>
                            </button>
                        </h2>
                    </div>
                    <span class="badge badge-neutral" id="bp-section-3-count"><?= _e('procurement.blueprints_form.section_3_count', ['count' => count($defaultIntake)]) ?></span>
                </div>
                <div class="card-body bp-section-body" id="bp-section-3-body">
                    <div id="intake-fields-container"></div>
                    <div class="adm-bp-section-actions">
                        <button type="button" class="btn btn-outline btn-sm bp-dashed-btn" id="btn-add-intake-field">
                            <?= svg_icon('plus') ?> <?= _e('procurement.blueprints_form.btn_add_intake_field') ?>
                        </button>
                    </div>
                </div>
            </div>

            <div class="card mb-lg bp-section-card" id="bp-section-4">
                <div class="card-header flex-between">
                    <h2 class="mb-none"><?= _e('procurement.blueprints_form.section_4_title') ?></h2>
                    <div class="proc-toolbar-actions">
                        <button type="button" class="btn btn-outline btn-sm" id="btn-stages-toggle-all">
                            <?= svg_icon('chevrons-up-down') ?> <span><?= _e('procurement.blueprints_form.btn_collapse_all') ?></span>
                        </button>
                        <button type="button" class="btn btn-outline btn-sm" id="btn-toggle-dag-graph">
                            <?= svg_icon('git-branch') ?> <?= _e('procurement.blueprints_form.btn_show_dag_graph') ?>
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <div id="dag-graph-wrapper" class="proc-subbox mb-lg adm-bp-hidden-init"></div>
                    <div id="stages-container"></div>
                    <div class="adm-bp-stages-footer" id="stages-footer-actions">
                        <button type="button" class="btn btn-outline btn-sm bp-dashed-btn" id="btn-add-stage">
                            <?= svg_icon('plus') ?> <?= _e('procurement.blueprints_form.btn_add_stage') ?>
                        </button>
                        <div class="proc-toolbar-actions">
                            <button type="button" class="btn btn-outline btn-sm" id="btn-insert-standard-triage-stage" title="<?= _e('procurement.blueprints_form.btn_insert_triage_title') ?>">
                                <?= svg_icon('shield') ?> <?= _e('procurement.blueprints_form.btn_insert_triage_stage') ?>
                            </button>
                            <button type="button" class="btn btn-outline btn-sm" id="btn-insert-standard-test-stage" title="<?= _e('procurement.blueprints_form.btn_insert_test_title') ?>">
                                <?= svg_icon('check-square') ?> <?= _e('procurement.blueprints_form.btn_insert_test_stage') ?>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-lg bp-section-card" id="bp-section-5">
                <div class="card-header">
                    <h2 class="mb-none"><?= _e('procurement.blueprints_form.section_5_title') ?></h2>
                </div>
                <div class="card-body form-stack">
                    <div class="form-group mb-none">
                        <label><?= _e('procurement.blueprints_form.transition_config_label') ?></label>
                        <div class="proc-subbox adm-bp-sc-grid">
                            <?php
                            $transitionItems = [
                                'create_cmdb_ci'          => __('procurement.blueprints_form.transition_item_ci'),
                                'create_sam_contract'     => __('procurement.blueprints_form.transition_item_contract'),
                                'create_sam_license_pool' => __('procurement.blueprints_form.transition_item_license'),
                                'create_rollout_change'   => __('procurement.blueprints_form.transition_item_change'),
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
                                            <span><?= _e('procurement.blueprints_form.transition_opt_default') ?></span>
                                        </label>
                                        <label class="adm-bp-sc-item">
                                            <input type="checkbox" class="bp-trans-required" data-trans-key="<?= e($tKey) ?>" value="1" <?= $tReq ? 'checked' : '' ?>>
                                            <span><?= _e('procurement.blueprints_form.transition_opt_required') ?></span>
                                        </label>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <small class="form-hint">
                            <?= _e('procurement.blueprints_form.transition_config_hint') ?>
                        </small>
                    </div>

                    <div class="form-group mb-none">
                        <label for="completion_recipients">
                            <?= _e('procurement.blueprints_form.completion_recipients_label') ?>
                        </label>
                        <input type="text" id="completion_recipients" class="form-control"
                               placeholder="<?= _e('procurement.blueprints_form.completion_recipients_ph') ?>"
                               value="<?= e((string) implode(', ', (array) ($defaultPdfConfig['completion_recipients'] ?? []))) ?>">
                        <small class="form-hint">
                            <?= _e('procurement.blueprints_form.completion_recipients_hint_before') ?> <a href="/admin/app-procurement/blueprints?tab=pdf"><?= _e('procurement.blueprints_form.completion_recipients_hint_link') ?></a>.
                        </small>
                    </div>
                </div>
            </div>
        </div>

        <aside class="bp-outline-sidebar card" id="bp-outline-sidebar" aria-label="<?= _e('procurement.blueprints_form.outline_aria') ?>">
            <div class="bp-outline-header">
                <div class="bp-outline-title-wrap">
                    <?= svg_icon('list') ?>
                    <h3 class="bp-outline-title"><?= _e('procurement.blueprints_form.outline_title') ?></h3>
                </div>
                <button type="button"
                        class="btn btn-outline btn-xs bp-outline-mobile-toggle"
                        id="btn-outline-mobile-toggle"
                        aria-expanded="false"
                        aria-controls="bp-outline-body">
                    <?= svg_icon('chevron-down') ?>
                    <span class="bp-outline-mobile-toggle-label"><?= _e('procurement.blueprints_form.outline_mobile_show') ?></span>
                </button>
            </div>
            <div class="bp-outline-body" id="bp-outline-body">
                <nav class="bp-outline-list" id="bp-outline-list" aria-label="<?= _e('procurement.blueprints_form.outline_nav_aria') ?>"></nav>
            </div>
            <div class="bp-outline-footer">
                <button type="button" class="btn btn-outline btn-sm bp-outline-action-btn" id="btn-outline-toggle-all">
                    <?= svg_icon('chevrons-up-down') ?>
                    <span><?= _e('procurement.blueprints_form.btn_collapse_all') ?></span>
                </button>
                <button type="submit" class="btn btn-secondary btn-sm bp-outline-action-btn" id="btn-outline-save">
                    <?= svg_icon('save') ?>
                    <span><?= _e('procurement.common.save') ?></span>
                </button>
            </div>
        </aside>
    </div>

    <div class="proc-toolbar mb-lg">
        <a href="/admin/app-procurement/blueprints" class="btn btn-outline"><?= _e('procurement.common.cancel') ?></a>
        <button type="submit" class="btn btn-primary">
            <?= svg_icon('check') ?> <?= _e('procurement.blueprints_form.btn_save_blueprint') ?>
        </button>
    </div>
</form>

<!-- Dialog: Hilfe zu Bedingungen & Operatoren -->
<div id="modal-condition-help" class="sa-modal-backdrop adm-bp-modal-hidden" role="dialog" aria-modal="true" aria-labelledby="cond-help-modal-title">
    <div class="sa-modal-card sa-modal-card-lg">
        <div class="sa-modal-header">
            <h3 class="sa-modal-title" id="cond-help-modal-title"><?= _e('procurement.blueprints_form.cond_modal_title') ?></h3>
            <button type="button" class="sa-modal-close sa-modal-close-btn" data-bp-modal-close="1" aria-label="<?= _e('procurement.common.close') ?>">
                <?= svg_icon('x') ?>
            </button>
        </div>
        <div class="sa-modal-body">
            <p class="text-muted adm-bp-modal-intro">
                <?= _e('procurement.blueprints_form.cond_modal_intro') ?>
            </p>

            <div class="table-responsive">
                <table class="table mb-none adm-bp-help-table">
                    <thead>
                        <tr>
                            <th><?= _e('procurement.blueprints_form.cond_col_operator') ?></th>
                            <th><?= _e('procurement.blueprints_form.cond_col_meaning') ?></th>
                            <th><?= _e('procurement.blueprints_form.cond_col_example') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><code><?= _e('procurement.blueprints_form.cond_op_eq') ?></code></td>
                            <td><?= _e('procurement.blueprints_form.cond_op_eq_desc') ?></td>
                            <td><code><?= _e('procurement.blueprints_form.cond_op_eq_ex') ?></code></td>
                        </tr>
                        <tr>
                            <td><code><?= _e('procurement.blueprints_form.cond_op_neq') ?></code></td>
                            <td><?= _e('procurement.blueprints_form.cond_op_neq_desc') ?></td>
                            <td><code><?= _e('procurement.blueprints_form.cond_op_neq_ex') ?></code></td>
                        </tr>
                        <tr>
                            <td><code><?= _e('procurement.blueprints_form.cond_op_in') ?></code></td>
                            <td><?= _e('procurement.blueprints_form.cond_op_in_desc_prefix') ?><code>saas|hybrid</code><?= _e('procurement.blueprints_form.cond_op_in_desc_suffix') ?></td>
                            <td><code><?= _e('procurement.blueprints_form.cond_op_in_ex') ?></code></td>
                        </tr>
                        <tr>
                            <td><code><?= _e('procurement.blueprints_form.cond_op_not_in') ?></code></td>
                            <td><?= _e('procurement.blueprints_form.cond_op_not_in_desc') ?></td>
                            <td><code><?= _e('procurement.blueprints_form.cond_op_not_in_ex') ?></code></td>
                        </tr>
                        <tr>
                            <td><code><?= _e('procurement.blueprints_form.cond_op_gt') ?></code></td>
                            <td><?= _e('procurement.blueprints_form.cond_op_gt_desc') ?></td>
                            <td><code><?= _e('procurement.blueprints_form.cond_op_gt_ex') ?></code></td>
                        </tr>
                        <tr>
                            <td><code><?= _e('procurement.blueprints_form.cond_op_gte') ?></code></td>
                            <td><?= _e('procurement.blueprints_form.cond_op_gte_desc') ?></td>
                            <td><code><?= _e('procurement.blueprints_form.cond_op_gte_ex') ?></code></td>
                        </tr>
                        <tr>
                            <td><code><?= _e('procurement.blueprints_form.cond_op_lt') ?></code></td>
                            <td><?= _e('procurement.blueprints_form.cond_op_lt_desc') ?></td>
                            <td><code><?= _e('procurement.blueprints_form.cond_op_lt_ex') ?></code></td>
                        </tr>
                        <tr>
                            <td><code><?= _e('procurement.blueprints_form.cond_op_lte') ?></code></td>
                            <td><?= _e('procurement.blueprints_form.cond_op_lte_desc') ?></td>
                            <td><code><?= _e('procurement.blueprints_form.cond_op_lte_ex') ?></code></td>
                        </tr>
                        <tr>
                            <td><code><?= _e('procurement.blueprints_form.cond_op_not_empty') ?></code></td>
                            <td><?= _e('procurement.blueprints_form.cond_op_not_empty_desc') ?></td>
                            <td><code><?= _e('procurement.blueprints_form.cond_op_not_empty_ex') ?></code></td>
                        </tr>
                        <tr>
                            <td><code><?= _e('procurement.blueprints_form.cond_op_empty') ?></code></td>
                            <td><?= _e('procurement.blueprints_form.cond_op_empty_desc') ?></td>
                            <td><code><?= _e('procurement.blueprints_form.cond_op_empty_ex') ?></code></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="sa-modal-footer">
            <button type="button" class="btn btn-secondary btn-sm" data-bp-modal-close="1"><?= _e('procurement.common.close') ?></button>
        </div>
    </div>
</div>

<!-- Dialog: Vorausgesetzte Prüfschritte festlegen -->
<div id="modal-gate-deps" class="sa-modal-backdrop adm-bp-modal-hidden" role="dialog" aria-modal="true" aria-labelledby="deps-modal-title">
    <div class="sa-modal-card sa-modal-card-xl">
        <div class="sa-modal-header">
            <div>
                <h3 class="sa-modal-title" id="deps-modal-title"><?= _e('procurement.blueprints_form.deps_modal_title') ?></h3>
                <div class="text-muted adm-bp-deps-subtitle">
                    <?= _e('procurement.blueprints_form.deps_target_label') ?> <strong id="modal-deps-target-title"></strong>
                    <code id="modal-deps-target-key"></code>
                    (<span id="modal-deps-target-stage"></span>)
                </div>
            </div>
            <button type="button" class="sa-modal-close sa-modal-close-btn btn-close-deps-modal" aria-label="<?= _e('procurement.common.close') ?>">
                <?= svg_icon('x') ?>
            </button>
        </div>
        <div class="sa-modal-body">
            <div class="proc-toolbar adm-bp-mb-md">
                <div class="adm-bp-deps-filter-wrap">
                    <input type="text" id="modal-deps-filter" class="form-control form-control-sm" placeholder="<?= _e('procurement.blueprints_form.deps_filter_ph') ?>" aria-label="<?= _e('procurement.blueprints_form.deps_filter_aria') ?>">
                </div>
                <div class="proc-toolbar-actions">
                    <button type="button" class="btn btn-outline btn-sm" id="btn-deps-select-prev-stages">
                        <?= _e('procurement.blueprints_form.deps_btn_select_prev') ?>
                    </button>
                    <button type="button" class="btn btn-outline btn-sm" id="btn-deps-clear-all">
                        <?= _e('procurement.blueprints_form.deps_btn_clear') ?>
                    </button>
                </div>
            </div>
            <div id="modal-deps-list"></div>
        </div>
        <div class="sa-modal-footer adm-bp-modal-footer-between">
            <div class="adm-bp-deps-summary" id="modal-deps-summary"></div>
            <div class="proc-toolbar-actions">
                <button type="button" class="btn btn-outline btn-sm btn-close-deps-modal"><?= _e('procurement.common.cancel') ?></button>
                <button type="button" class="btn btn-secondary btn-sm" id="btn-save-gate-deps">
                    <?= svg_icon('check') ?> <?= _e('procurement.blueprints_form.deps_btn_apply') ?>
                </button>
            </div>
        </div>
    </div>
</div>
