<?php
declare(strict_types=1);
/**
 * @var \App\Models\AppProcurementRequest $procurement
 * @var \App\Models\AppProcurementRequest|null $predecessorProc
 * @var array<string, mixed>|null $rejectionDetails
 * @var \App\Models\AppProcurementBlueprint $activeBlueprint
 * @var array<int, array<string, mixed>> $governanceSchema
 * @var list<\App\Models\AppProcurementBlueprint> $blueprints
 * @var list<\App\Enums\ApplicationDeploymentModel> $deploymentModels
 * @var list<\App\Enums\CiType> $ciTypes
 * @var list<\App\Enums\ProcurementDocumentCategory> $documentCategories
 * @var list<\App\Models\User> $users
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 * @var list<\App\Models\OrgPosition> $positions
 * @var list<\App\Models\Role> $roles
 * @var bool $isIrmEnabled
 * @var bool $aiAvailable
 */
$govSchema = $governanceSchema ?? $activeBlueprint->governanceFormSchema;
$selectedMap = [
    'business_owner'   => $procurement->businessOwnerType . ':' . $procurement->businessOwnerValue,
    'functional_admin' => $procurement->functionalAdminType . ':' . $procurement->functionalAdminValue,
    'technical_owner'  => $procurement->technicalOwnerType . ':' . $procurement->technicalOwnerValue,
];
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/app-procurement/<?= e((string) $procurement->id) ?>" class="btn btn-outline btn-sm">
            <?= svg_icon('arrow-left') ?> <?= _e('procurement.common.back_to_dossier') ?>
        </a>
    </div>
</div>

<?php if ($procurement->replacesProcurementId !== null): ?>
    <div class="proc-banner proc-banner-info">
        <div style="display: flex; align-items: flex-start; gap: 0.65rem;">
            <?= svg_icon('info') ?>
            <div style="flex: 1;">
                <strong><?= _e('procurement.wizard.successor_draft_prefix') ?></strong> <?= _e('procurement.wizard.successor_draft_body') ?>
                <a href="/app-procurement/<?= e((string) $procurement->replacesProcurementId) ?>" target="_blank" rel="noopener">
                    <code><?= e($procurement->replacesRequestNumber ?? ('#' . $procurement->replacesProcurementId)) ?></code>
                    <?php if (!empty($predecessorProc)): ?>
                        (<?= e($predecessorProc->applicationName) ?>)
                    <?php endif; ?>
                </a>.
                <?php if (!empty($rejectionDetails)): ?>
                    <div class="proc-banner proc-banner-danger mt-sm mb-none">
                        <div class="text-sm">
                            <strong><?= _e('procurement.wizard.predecessor_rejection_heading', ['gate' => (string) ($rejectionDetails['gate_title'] ?? '')]) ?></strong>
                        </div>
                        <div class="text-sm mt-xs" style="white-space: pre-wrap;"><?= e((string) ($rejectionDetails['decision_comment'] ?? __('procurement.common.no_reason_provided'))) ?></div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="card mb-lg">
    <div class="card-body">
        <div class="proc-banner proc-banner-info">
            <div style="display: flex; align-items: center; gap: 0.75rem;">
                <div class="proc-blueprint-icon">
                    <?= svg_icon($activeBlueprint->icon !== '' ? $activeBlueprint->icon : 'layers') ?>
                </div>
                <div>
                    <h2 class="mb-none"><?= e($activeBlueprint->name) ?></h2>
                    <?php if (!empty($activeBlueprint->description)): ?>
                        <p class="text-muted text-sm mb-none mt-xs"><?= e($activeBlueprint->description) ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Schrittnavigation -->
        <div class="proc-wizard-steps mb-lg" id="wizard-steps-nav" role="tablist" aria-label="<?= _e('procurement.wizard.steps_aria') ?>">
            <button type="button" class="proc-wizard-step-btn is-active" data-step="1" aria-current="step">
                <span class="proc-wizard-step-num">1</span>
                <span><?= _e('procurement.wizard.step_1_short') ?></span>
            </button>
            <button type="button" class="proc-wizard-step-btn" data-step="2">
                <span class="proc-wizard-step-num">2</span>
                <span><?= _e('procurement.wizard.step_2_short') ?></span>
            </button>
            <button type="button" class="proc-wizard-step-btn" data-step="3">
                <span class="proc-wizard-step-num">3</span>
                <span><?= _e('procurement.wizard.step_3_short') ?></span>
            </button>
            <button type="button" class="proc-wizard-step-btn" data-step="4">
                <span class="proc-wizard-step-num">4</span>
                <span><?= _e('procurement.wizard.step_4_short') ?></span>
            </button>
        </div>

        <!-- Optionale KI-Vorbefüllung aus Herstellerunterlagen -->
        <?php if (!empty($aiModuleEnabled)): ?>
            <details class="proc-accordion mb-lg" id="step-1-ai-box" data-ai-available="<?= !empty($aiAvailable) ? '1' : '0' ?>"<?= empty($aiAvailable) ? ' hidden' : '' ?>>
                <summary>
                    <span style="display: inline-flex; align-items: center; gap: 0.5rem;">
                        <?= svg_icon('sparkles') ?>
                        <span><?= _e('procurement.wizard.ai_summary_title') ?></span>
                        <span class="badge badge-neutral"><?= _e('procurement.common.optional') ?></span>
                    </span>
                    <span class="badge badge-info"><?= _e('procurement.wizard.ai_draft_badge') ?></span>
                </summary>
                <div class="proc-accordion-body">
                    <p class="text-muted text-sm mb-sm">
                        <?= _e('procurement.wizard.ai_desc_edit') ?>
                    </p>
                    <div class="proc-toolbar-actions">
                        <input type="file" id="ai_intake_doc_input" class="form-control form-control-sm" style="max-width: 340px;" accept=".pdf,.txt,.md,.docx,.html,.json,.csv">
                        <button type="button" id="btn_ai_prefill_intake" class="btn btn-secondary btn-sm">
                            <?= svg_icon('sparkles') ?> <?= _e('procurement.wizard.ai_btn_analyze') ?>
                        </button>
                        <span id="ai_intake_status" class="text-sm text-muted"></span>
                    </div>
                </div>
            </details>
        <?php endif; ?>

        <form method="post" action="/app-procurement/<?= e((string) $procurement->id) ?>/edit" enctype="multipart/form-data" id="procurement-edit-form" data-procurement-wizard="1">
            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
            <input type="hidden" name="blueprint_id" id="blueprint_id" value="<?= e((string) $activeBlueprint->id) ?>">

            <div id="duplicate-warning-box" class="alert alert-warning mb-md" style="display: none;"></div>

            <!-- SCHRITT 1: Stammdaten -->
            <div class="wizard-pane" id="wizard-pane-1">
                <h3 class="mb-md"><?= _e('procurement.wizard.step_1_heading') ?></h3>
                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="application_name"><?= _e('procurement.wizard.field_app_name') ?></label>
                        <input type="text" id="application_name" name="application_name" class="form-control" required
                               value="<?= e($procurement->applicationName) ?>"
                               placeholder="<?= _e('procurement.wizard.field_app_name_ph') ?>">
                        <small class="text-muted" id="quote_application_name"></small>
                    </div>
                    <div class="form-group">
                        <label for="vendor_name"><?= _e('procurement.wizard.field_vendor_name') ?></label>
                        <input type="text" id="vendor_name" name="vendor_name" class="form-control" required
                               value="<?= e($procurement->vendorName) ?>"
                               placeholder="<?= _e('procurement.wizard.field_vendor_name_ph_edit') ?>">
                        <small class="text-muted" id="quote_vendor_name"></small>
                    </div>
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="vendor_contact_name"><?= _e('procurement.wizard.field_vendor_contact_name') ?></label>
                        <input type="text" id="vendor_contact_name" name="vendor_contact_name" class="form-control"
                               value="<?= e((string) ($procurement->vendorContactName ?? '')) ?>"
                               placeholder="<?= _e('procurement.wizard.field_vendor_contact_name_ph') ?>">
                    </div>
                    <div class="form-group">
                        <label for="vendor_contact_email"><?= _e('procurement.wizard.field_vendor_contact_email') ?></label>
                        <input type="email" id="vendor_contact_email" name="vendor_contact_email" class="form-control"
                               value="<?= e((string) ($procurement->vendorContactEmail ?? '')) ?>"
                               placeholder="<?= _e('procurement.wizard.field_vendor_contact_email_ph') ?>">
                    </div>
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="title"><?= _e('procurement.wizard.field_title_optional') ?></label>
                        <input type="text" id="title" name="title" class="form-control"
                               value="<?= e($procurement->title) ?>"
                               placeholder="<?= _e('procurement.wizard.field_title_ph_edit') ?>">
                    </div>
                    <div class="form-group">
                        <label for="deployment_model"><?= _e('procurement.wizard.field_deployment_model') ?></label>
                        <select id="deployment_model" name="deployment_model" class="form-control" required>
                            <?php foreach ($deploymentModels as $dm): ?>
                                <option value="<?= e($dm->value) ?>" <?= ($procurement->deploymentModel === $dm) ? 'selected' : '' ?>>
                                    <?= e($dm->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted" id="quote_deployment_model"></small>
                    </div>
                </div>

                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="target_version"><?= _e('procurement.wizard.field_target_version') ?></label>
                        <input type="text" id="target_version" name="target_version" class="form-control"
                               value="<?= e($procurement->targetVersion ?? '') ?>"
                               placeholder="<?= _e('procurement.wizard.field_target_version_ph') ?>">
                        <small class="text-muted" id="quote_target_version"></small>
                    </div>
                    <div class="form-group">
                        <label for="target_ci_type"><?= _e('procurement.wizard.field_target_ci_type') ?></label>
                        <select id="target_ci_type" name="target_ci_type" class="form-control" required>
                            <?php $currentCiType = $procurement->targetCiType ?? $activeBlueprint->defaultCiType ?? 'software'; ?>
                            <?php foreach ($ciTypes as $ct): ?>
                                <option value="<?= e($ct->value) ?>" <?= ($currentCiType === $ct->value) ? 'selected' : '' ?>>
                                    <?= e($ct->label()) ?> (<?= e($ct->value) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>

            <!-- SCHRITT 2: Rollen, Mengengerüst & Budget -->
            <div class="wizard-pane" id="wizard-pane-2" style="display: none;">
                <h3 class="mb-md"><?= _e('procurement.wizard.step_2_heading') ?></h3>

                <?php foreach ($govSchema as $gf): ?>
                    <?php
                    if (isset($gf['is_active']) && $gf['is_active'] === false) {
                        continue;
                    }
                    $gKey   = (string) ($gf['key'] ?? '');
                    $gLabel = (string) ($gf['label'] ?? $gKey);
                    $gReq   = !empty($gf['required']);
                    $gHelp  = (string) ($gf['help_text'] ?? '');
                    $gPlace = (string) ($gf['placeholder'] ?? '');
                    $gType  = (string) ($gf['type'] ?? 'text');
                    $gSrc   = (string) ($gf['options_source'] ?? 'custom');
                    ?>

                    <?php if ($gKey === 'service_center_id'): ?>
                        <?php
                        $bpAllowedScIds = $activeBlueprint->allowedServiceCenterIds ?? [];
                        $filteredServiceCenters = array_values(array_filter(
                            $serviceCenters ?? [],
                            fn($sc) => $bpAllowedScIds === [] || in_array((int) $sc->id, $bpAllowedScIds, true)
                        ));
                        if ($filteredServiceCenters === [] && !empty($serviceCenters)) {
                            $filteredServiceCenters = $serviceCenters;
                        }
                        $preselectedScId = (int) ($procurement->serviceCenterId ?? $activeBlueprint->defaultServiceCenterId ?? ($filteredServiceCenters[0]->id ?? 1));
                        $isSingleSc = count($filteredServiceCenters) === 1;
                        ?>
                        <?php if ($isSingleSc): ?>
                            <?php $singleSc = $filteredServiceCenters[0]; ?>
                            <div class="form-group mb-md">
                                <label><?= e($gLabel) ?> *</label>
                                <?php if ($gHelp !== ''): ?>
                                    <small class="text-muted form-hint mb-xs"><?= e($gHelp) ?></small>
                                <?php endif; ?>
                                <input type="text" class="form-control" value="<?= e($singleSc->name) ?><?= $singleSc->codePrefix !== '' ? ' (' . e($singleSc->codePrefix) . ')' : '' ?>" readonly>
                                <input type="hidden" id="service_center_id" name="service_center_id" value="<?= e((string) $singleSc->id) ?>" data-ai-enabled="<?= $singleSc->aiEnabled ? '1' : '0' ?>">
                            </div>
                        <?php else: ?>
                            <div class="form-group mb-md">
                                <label for="service_center_id"><?= e($gLabel) ?> *</label>
                                <?php if ($gHelp !== ''): ?>
                                    <small class="text-muted form-hint mb-xs"><?= e($gHelp) ?></small>
                                <?php endif; ?>
                                <select id="service_center_id" name="service_center_id" class="form-control" required>
                                    <option value="" data-ai-enabled="0"><?= _e('procurement.common.select_service_center') ?></option>
                                    <?php foreach ($filteredServiceCenters as $sc): ?>
                                        <option value="<?= e((string) $sc->id) ?>" data-ai-enabled="<?= $sc->aiEnabled ? '1' : '0' ?>" <?= ($preselectedScId === (int) $sc->id) ? 'selected' : '' ?>>
                                            <?= e($sc->name) ?><?= $sc->codePrefix !== '' ? ' (' . e($sc->codePrefix) . ')' : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>

                    <?php elseif (in_array($gKey, ['business_owner', 'functional_admin', 'technical_owner'], true)): ?>
                        <?php $selKey = $selectedMap[$gKey] ?? ''; ?>
                        <div class="form-group mb-md">
                            <label for="<?= e($gKey) ?>"><?= e($gLabel) ?><?= $gReq ? ' *' : '' ?></label>
                            <?php if ($gHelp !== ''): ?>
                                <small class="text-muted form-hint mb-xs"><?= e($gHelp) ?></small>
                            <?php endif; ?>
                            <select id="<?= e($gKey) ?>" name="<?= e($gKey) ?>" class="form-control" <?= $gReq ? 'required' : '' ?>>
                                <option value=""><?= _e('procurement.common.select_responsibility') ?></option>
                                <?php if (!empty($positions)): ?>
                                    <optgroup label="<?= _e('procurement.common.positions_optgroup') ?>">
                                        <?php foreach ($positions as $pos): ?>
                                            <?php $posLabel = $pos->name . ' (' . $pos->code . ($pos->department ? ' – ' . $pos->department : '') . ')'; ?>
                                            <option value="position:<?= e((string) $pos->id) ?>" <?= ($selKey === 'position:' . $pos->id) ? 'selected' : '' ?>>
                                                <?= _e('procurement.common.position_prefix', ['name' => $posLabel]) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endif; ?>
                                <optgroup label="<?= _e('procurement.common.roles_optgroup') ?>">
                                    <?php foreach ($roles as $role): ?>
                                        <option value="role:<?= e($role->slug) ?>" <?= ($selKey === 'role:' . $role->slug) ? 'selected' : '' ?>>
                                            <?= _e('procurement.common.role_prefix', ['name' => $role->name]) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            </select>
                        </div>

                    <?php elseif ($gKey === 'estimated_users_count'): ?>
                        <div class="form-group mb-md">
                            <label for="estimated_users_count"><?= e($gLabel) ?><?= $gReq ? ' *' : '' ?></label>
                            <?php if ($gHelp !== ''): ?><small class="text-muted form-hint mb-xs"><?= e($gHelp) ?></small><?php endif; ?>
                            <input type="number" min="1" id="estimated_users_count" name="estimated_users_count" class="form-control"
                                   value="<?= e((string) ($procurement->estimatedUsersCount ?? '')) ?>"
                                   placeholder="<?= e($gPlace ?: __('procurement.wizard.placeholder_users_count')) ?>" <?= $gReq ? 'required' : '' ?>>
                            <small class="text-muted" id="quote_estimated_users_count"></small>
                        </div>

                    <?php elseif ($gKey === 'cost_center'): ?>
                        <div class="form-group mb-md">
                            <label for="cost_center"><?= e($gLabel) ?><?= $gReq ? ' *' : '' ?></label>
                            <?php if ($gHelp !== ''): ?><small class="text-muted form-hint mb-xs"><?= e($gHelp) ?></small><?php endif; ?>
                            <input type="text" id="cost_center" name="cost_center" class="form-control"
                                   value="<?= e($procurement->costCenter ?? '') ?>"
                                   placeholder="<?= e($gPlace ?: __('procurement.wizard.placeholder_cost_center')) ?>" <?= $gReq ? 'required' : '' ?>>
                        </div>

                    <?php elseif ($gKey === 'estimated_one_time_cost'): ?>
                        <div class="form-group mb-md">
                            <label for="estimated_one_time_cost"><?= e($gLabel) ?><?= $gReq ? ' *' : '' ?></label>
                            <?php if ($gHelp !== ''): ?><small class="text-muted form-hint mb-xs"><?= e($gHelp) ?></small><?php endif; ?>
                            <input type="number" step="0.01" min="0" id="estimated_one_time_cost" name="estimated_one_time_cost" class="form-control"
                                   value="<?= $procurement->estimatedOneTimeCost !== null ? e(number_format($procurement->estimatedOneTimeCost, 2, '.', '')) : '' ?>"
                                   placeholder="<?= e($gPlace ?: __('procurement.wizard.placeholder_one_time_cost')) ?>" <?= $gReq ? 'required' : '' ?>>
                            <small class="text-muted" id="quote_estimated_one_time_cost"></small>
                        </div>

                    <?php elseif ($gKey === 'estimated_annual_cost'): ?>
                        <div class="form-group mb-md">
                            <label for="estimated_annual_cost"><?= e($gLabel) ?><?= $gReq ? ' *' : '' ?></label>
                            <?php if ($gHelp !== ''): ?><small class="text-muted form-hint mb-xs"><?= e($gHelp) ?></small><?php endif; ?>
                            <input type="number" step="0.01" min="0" id="estimated_annual_cost" name="estimated_annual_cost" class="form-control"
                                   value="<?= $procurement->estimatedAnnualCost !== null ? e(number_format($procurement->estimatedAnnualCost, 2, '.', '')) : '' ?>"
                                   placeholder="<?= e($gPlace ?: __('procurement.wizard.placeholder_annual_cost')) ?>" <?= $gReq ? 'required' : '' ?>>
                            <small class="text-muted" id="quote_estimated_annual_cost"></small>
                        </div>

                    <?php else: ?>
                        <?php $val = (string) ($procurement->intakeData[$gKey] ?? ''); ?>
                        <div class="form-group mb-md intake-dynamic-group" data-field-key="<?= e($gKey) ?>">
                            <label for="intake_<?= e($gKey) ?>">
                                <?= e($gLabel) ?><?= $gReq ? ' *' : '' ?>
                            </label>
                            <?php if ($gHelp !== ''): ?>
                                <small class="text-muted form-hint mb-xs"><?= e($gHelp) ?></small>
                            <?php endif; ?>
                            <?php if ($gType === 'textarea'): ?>
                                <textarea id="intake_<?= e($gKey) ?>" name="intake_<?= e($gKey) ?>" class="form-control" rows="3" placeholder="<?= e($gPlace) ?>" <?= $gReq ? 'required' : '' ?>><?= e($val) ?></textarea>
                            <?php elseif ($gType === 'number'): ?>
                                <input type="number" step="any" id="intake_<?= e($gKey) ?>" name="intake_<?= e($gKey) ?>" class="form-control" value="<?= e($val) ?>" placeholder="<?= e($gPlace) ?>" <?= $gReq ? 'required' : '' ?>>
                            <?php elseif ($gType === 'date'): ?>
                                <input type="date" id="intake_<?= e($gKey) ?>" name="intake_<?= e($gKey) ?>" class="form-control" value="<?= e($val) ?>" placeholder="<?= e($gPlace) ?>" <?= $gReq ? 'required' : '' ?>>
                            <?php elseif ($gType === 'select'): ?>
                                <select id="intake_<?= e($gKey) ?>" name="intake_<?= e($gKey) ?>" class="form-control" <?= $gReq ? 'required' : '' ?>>
                                    <option value=""><?= _e('procurement.common.select_placeholder') ?></option>
                                    <?php if ($gSrc === 'irm_positions'): ?>
                                        <?php foreach ($positions as $pos): ?>
                                            <option value="<?= e((string) $pos->id) ?>" <?= ($val === (string) $pos->id) ? 'selected' : '' ?>>
                                                <?= e($pos->name) ?><?= $pos->code ? ' (' . e($pos->code) . ')' : '' ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php elseif ($gSrc === 'roles'): ?>
                                        <?php foreach ($roles as $role): ?>
                                            <option value="<?= e($role->slug) ?>" <?= ($val === $role->slug) ? 'selected' : '' ?>><?= e($role->name) ?></option>
                                        <?php endforeach; ?>
                                    <?php elseif ($gSrc === 'users'): ?>
                                        <?php foreach ($users as $u): ?>
                                            <option value="<?= e((string) $u->id) ?>" <?= ($val === (string) $u->id) ? 'selected' : '' ?>><?= e($u->fullName()) ?></option>
                                        <?php endforeach; ?>
                                    <?php elseif ($gSrc === 'service_centers'): ?>
                                        <?php foreach ($serviceCenters as $sc): ?>
                                            <option value="<?= e((string) $sc->id) ?>" <?= ($val === (string) $sc->id) ? 'selected' : '' ?>><?= e($sc->name) ?></option>
                                        <?php endforeach; ?>
                                    <?php elseif (isset($gf['options']) && is_array($gf['options'])): ?>
                                        <?php foreach ($gf['options'] as $opt): ?>
                                            <?php
                                            $oVal = is_array($opt) ? (string) ($opt['value'] ?? '') : (string) $opt;
                                            $oLab = is_array($opt) ? (string) ($opt['label'] ?? $oVal) : (string) $opt;
                                            ?>
                                            <option value="<?= e($oVal) ?>" <?= ($val === $oVal) ? 'selected' : '' ?>><?= e($oLab) ?></option>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </select>
                            <?php else: ?>
                                <input type="text" id="intake_<?= e($gKey) ?>" name="intake_<?= e($gKey) ?>" class="form-control" value="<?= e($val) ?>" placeholder="<?= e($gPlace) ?>" <?= $gReq ? 'required' : '' ?>>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>

            <!-- SCHRITT 3: Fachlicher Fragebogen -->
            <div class="wizard-pane" id="wizard-pane-3" style="display: none;">
                <h3 class="mb-md"><?= _e('procurement.wizard.step_3_heading', ['blueprint' => $activeBlueprint->name]) ?></h3>
                <?php if ($activeBlueprint->intakeFormSchema !== []): ?>
                    <?php foreach ($activeBlueprint->intakeFormSchema as $field): ?>
                        <?php
                        $fKey   = (string) ($field['key'] ?? '');
                        $fLabel = (string) ($field['label'] ?? $fKey);
                        $fType  = (string) ($field['type'] ?? 'text');
                        $fReq   = (bool) ($field['required'] ?? false);
                        $fHelp  = (string) ($field['help_text'] ?? '');
                        $fOpts  = is_array($field['options'] ?? null) ? $field['options'] : [];
                        $depField = (string) ($field['depends_on']['field'] ?? '');
                        $depValue = (string) ($field['depends_on']['value'] ?? '');
                        $depOp    = (string) ($field['depends_on']['operator'] ?? 'equals');
                        $currentVal = $procurement->intakeData[$fKey] ?? '';
                        ?>
                        <div class="form-group intake-dynamic-group"
                             data-field-key="<?= e($fKey) ?>"
                             data-dep-field="<?= e($depField) ?>"
                             data-dep-value="<?= e($depValue) ?>"
                             data-dep-operator="<?= e($depOp) ?>">
                            <label for="intake_<?= e($fKey) ?>">
                                <?= e($fLabel) ?><?= $fReq ? ' *' : '' ?>
                            </label>
                            <?php if ($fType === 'textarea'): ?>
                                <textarea id="intake_<?= e($fKey) ?>" name="intake_<?= e($fKey) ?>" class="form-control" rows="3" <?= $fReq ? 'required' : '' ?>><?= e((string) $currentVal) ?></textarea>
                            <?php elseif ($fType === 'select'): ?>
                                <?php
                                $optSource = (string) ($field['options_source'] ?? 'custom');
                                $dynamicOpts = [];
                                if ($optSource === 'irm_positions') {
                                    foreach ($positions as $pos) {
                                        $dynamicOpts[] = ['value' => (string) $pos->id, 'label' => $pos->name . ($pos->code ? ' (' . $pos->code . ')' : '')];
                                    }
                                } elseif ($optSource === 'roles') {
                                    foreach ($roles as $r) {
                                        $dynamicOpts[] = ['value' => $r->slug, 'label' => $r->name];
                                    }
                                } elseif ($optSource === 'users') {
                                    foreach ($users as $u) {
                                        $dynamicOpts[] = ['value' => (string) $u->id, 'label' => $u->fullName()];
                                    }
                                } else {
                                    $dynamicOpts = $fOpts;
                                }
                                ?>
                                <select id="intake_<?= e($fKey) ?>" name="intake_<?= e($fKey) ?>" class="form-control" <?= $fReq ? 'required' : '' ?>>
                                    <option value=""><?= _e('procurement.common.select_placeholder') ?></option>
                                    <?php foreach ($dynamicOpts as $optKey => $opt): ?>
                                        <?php
                                        if (is_array($opt)) {
                                            $optVal = (string) ($opt['value'] ?? $optKey);
                                            $optLbl = (string) ($opt['label'] ?? $optVal);
                                        } elseif (is_string($optKey) && !is_numeric($optKey)) {
                                            $optVal = (string) $optKey;
                                            $optLbl = (string) $opt;
                                        } else {
                                            $optVal = (string) $opt;
                                            $optLbl = (string) $opt;
                                        }
                                        ?>
                                        <option value="<?= e($optVal) ?>" <?= ((string) $currentVal === $optVal) ? 'selected' : '' ?>><?= e($optLbl) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php elseif ($fType === 'date'): ?>
                                <input type="date" id="intake_<?= e($fKey) ?>" name="intake_<?= e($fKey) ?>" class="form-control" value="<?= e((string) $currentVal) ?>" <?= $fReq ? 'required' : '' ?>>
                            <?php else: ?>
                                <input type="<?= $fType === 'number' ? 'number' : 'text' ?>" id="intake_<?= e($fKey) ?>" name="intake_<?= e($fKey) ?>" class="form-control" value="<?= e((string) $currentVal) ?>" <?= $fReq ? 'required' : '' ?>>
                            <?php endif; ?>
                            <?php if ($fHelp !== ''): ?>
                                <small class="text-muted form-hint"><?= e($fHelp) ?></small>
                            <?php endif; ?>
                            <small class="text-primary form-hint" id="quote_<?= e($fKey) ?>"></small>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="text-muted"><?= _e('procurement.wizard.step_3_empty') ?></p>
                <?php endif; ?>
            </div>

            <!-- SCHRITT 4: Zusammenfassung & Unterlagen -->
            <div class="wizard-pane" id="wizard-pane-4" style="display: none;">
                <h3 class="mb-md"><?= _e('procurement.wizard.step_4_heading_edit') ?></h3>

                <div class="proc-subbox mb-lg">
                    <h4 class="mb-sm"><?= _e('procurement.wizard.summary_heading') ?></h4>
                    <div id="wizard-summary-content"></div>
                </div>

                <h4 class="mb-sm"><?= _e('procurement.wizard.attachments_heading') ?></h4>
                <div class="grid-two-col">
                    <div class="form-group">
                        <label for="initial_document_category"><?= _e('procurement.wizard.field_doc_category') ?></label>
                        <select id="initial_document_category" name="initial_document_category" class="form-control">
                            <?php foreach ($documentCategories as $cat): ?>
                                <option value="<?= e($cat->value) ?>"><?= e($cat->label()) ?> – <?= e($cat->targetAudienceHint()) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="initial_vendor_document"><?= _e('procurement.wizard.field_doc_file') ?></label>
                        <input type="file" id="initial_vendor_document" name="initial_vendor_document" class="form-control">
                    </div>
                </div>
            </div>

            <!-- Wizard Navigation Buttons -->
            <div class="proc-toolbar mt-lg pt-md" style="border-top: 1px solid var(--border-color); margin-bottom: 0;">
                <div class="proc-toolbar-actions">
                    <a href="/app-procurement/<?= e((string) $procurement->id) ?>" class="btn btn-outline btn-sm"><?= _e('procurement.common.cancel') ?></a>
                    <button type="button" class="btn btn-outline btn-sm" id="btn-wizard-prev" style="display: none;">
                        <?= svg_icon('arrow-left') ?> <?= _e('procurement.common.back') ?>
                    </button>
                </div>
                <div class="proc-toolbar-actions">
                    <button type="submit" name="action" value="draft" class="btn btn-outline btn-sm" id="btn-save-draft" formnovalidate>
                        <?= svg_icon('save') ?> <?= _e('procurement.wizard.btn_save_draft') ?>
                    </button>
                    <button type="button" class="btn btn-primary btn-sm" id="btn-wizard-next">
                        <?= _e('procurement.wizard.btn_next') ?> <?= svg_icon('arrow-right') ?>
                    </button>
                    <button type="submit" name="action" value="submit" class="btn btn-primary btn-sm" id="btn-wizard-submit" style="display: none;">
                        <?= svg_icon('check') ?> <?= _e('procurement.wizard.btn_submit') ?>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
