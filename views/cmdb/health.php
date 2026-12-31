<?php
declare(strict_types=1);
/**
 * @var string $pageTitle
 * @var list<\App\Models\CiPolicyRule> $rules
 * @var list<\App\Models\CiPolicyViolation> $violations
 * @var array<string, int> $stats
 * @var int $totalOpen
 * @var string $selectedSeverity
 * @var int $selectedRuleId
 * @var string $selectedCiType
 * @var list<\App\Enums\CiPolicyRuleType> $ruleTypes
 * @var list<\App\Enums\CiPolicySeverity> $severities
 * @var list<\App\Enums\CiType|\App\Models\CustomCiType> $ciTypes
 * @var array<string, string> $ciTypeLabels
 * @var list<\App\Enums\CiStatus> $activeStatuses
 * @var list<string> $coreFields
 * @var array<string, string> $templateFields
 * @var list<\App\Enums\CiSecurityCriticality> $criticalities
 * @var list<\App\Enums\CiNetworkExposure> $networkExposures
 * @var list<string> $safeguards
 */
$canManagePolicies = !is_revisor() && \App\Core\Session::hasPermission('cmdb.policy_manage');
$canFixCi = !is_revisor() && (\App\Core\Session::hasPermission('cmdb.manage') || \App\Core\Session::hasPermission('ticket.work'));
?>
<div data-cmdb-health-root="true">
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <span class="badge badge-neutral"><?= _e('cmdb.health.count_badge', ['count' => (int) $totalOpen]) ?></span>
        </div>
        <div class="page-toolbar-right action-group">
            <a href="/cmdb" class="btn btn-outline btn-sm"><?= _e('cmdb.common.btn_inventory') ?></a>
            <a href="/cmdb/baselines" class="btn btn-outline btn-sm"><?= _e('cmdb.common.btn_baselines') ?></a>
            <a href="/cmdb/drifts" class="btn btn-outline btn-sm"><?= _e('cmdb.common.btn_drifts') ?></a>
            <?php if ($canManagePolicies): ?>
                <button type="button" class="btn btn-outline btn-sm" data-modal-open="modal-cmdb-policy-rule" data-cmdb-rule-create="true">
                    <?= svg_icon('plus') ?> <?= _e('cmdb.health.btn_new_rule') ?>
                </button>
                <form method="post" action="/cmdb/health/run" class="inline-form">
                    <?= \App\Core\Csrf::tokenField() ?>
                    <button type="submit" class="btn btn-primary btn-sm"><?= svg_icon('play') ?> <?= _e('cmdb.health.btn_run_audit') ?></button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="card mb-lg">
        <div class="card-body">
            <div class="cmdb-kpi-grid mt-none">
                <div class="cmdb-kpi-box">
                    <small class="text-muted"><?= _e('cmdb.health.kpi_total_open') ?></small>
                    <div class="cmdb-kpi-value"><?= (int) $totalOpen ?></div>
                </div>
                <div class="cmdb-kpi-box">
                    <small class="text-danger"><?= _e('cmdb.health.kpi_critical') ?></small>
                    <div class="cmdb-kpi-value text-danger"><?= (int) ($stats['critical'] ?? 0) ?></div>
                </div>
                <div class="cmdb-kpi-box">
                    <small class="text-warning"><?= _e('cmdb.health.kpi_warnings') ?></small>
                    <div class="cmdb-kpi-value text-warning"><?= (int) ($stats['warning'] ?? 0) ?></div>
                </div>
                <div class="cmdb-kpi-box">
                    <small class="text-info"><?= _e('cmdb.health.kpi_info') ?></small>
                    <div class="cmdb-kpi-value text-info"><?= (int) ($stats['info'] ?? 0) ?></div>
                </div>
            </div>
        </div>
    </div>

    <div class="card filter-card mb-lg" data-fs-filter-target="<?= e(isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->fullscreenKey() : 'cmdb_health') ?>">
        <form method="get" action="/cmdb/health" class="filter-bar">
            <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
                <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
            <?php endif; ?>
            <div class="form-group filter-field">
                <label for="cmdb-health-filter-severity"><?= _e('cmdb.health.col_severity') ?></label>
                <select id="cmdb-health-filter-severity" name="severity" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value=""><?= _e('cmdb.health.filter_severity_all') ?></option>
                    <?php foreach ($severities as $sev): ?>
                        <option value="<?= e($sev->value) ?>" <?= $selectedSeverity === $sev->value ? 'selected' : '' ?>>
                            <?= e($sev->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group filter-field">
                <label for="cmdb-health-filter-rule"><?= _e('cmdb.health.col_rule') ?></label>
                <select id="cmdb-health-filter-rule" name="rule_id" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value=""><?= _e('cmdb.health.filter_rule_all') ?></option>
                    <?php foreach ($rules as $r): ?>
                        <option value="<?= (int) $r->id ?>" <?= $selectedRuleId === $r->id ? 'selected' : '' ?>>
                            <?= e($r->name) ?> (<?= (int) $r->violationCount ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group filter-field">
                <label for="cmdb-health-filter-ci-type"><?= _e('cmdb.health.filter_ci_type_label') ?></label>
                <select id="cmdb-health-filter-ci-type" name="ci_type" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value=""><?= _e('cmdb.health.filter_ci_type_all') ?></option>
                    <?php foreach ($ciTypes as $ct): ?>
                        <option value="<?= e($ct->value) ?>" <?= $selectedCiType === $ct->value ? 'selected' : '' ?>>
                            <?= e($ct->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('cmdb.common.btn_filter') ?></button>
                <?php if ($selectedSeverity !== '' || $selectedRuleId > 0 || $selectedCiType !== ''): ?>
                    <a href="/cmdb/health" class="btn btn-outline btn-sm"><?= _e('cmdb.common.btn_reset') ?></a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="cmdb-split-grid mb-lg">
        <div class="card">
            <div class="card-header">
                <h3><?= _e('cmdb.health.rules_heading', ['count' => count($rules)]) ?></h3>
            </div>
            <div class="card-body">
                <?php foreach ($rules as $r): ?>
                    <?php
                    $filterTypes = $r->effectiveFilterCiTypes();
                    $filterTypeLabels = [];
                    foreach ($filterTypes as $ftKey) {
                        $filterTypeLabels[] = $ciTypeLabels[$ftKey] ?? $ftKey;
                    }
                    $paramMode = $r->ruleType->parameterMode();
                    $paramDays = $r->getParameterInt('max_days', $r->ruleType->defaultDays() ?? 0);
                    $paramFieldKey = $r->getParameterString('field_key', 'core:asset_tag');
                    $paramFieldLabel = $paramFieldKey;
                    if (str_starts_with($paramFieldKey, 'core:')) {
                        $paramFieldLabel = \App\Core\Translator::trans('cmdb.health.core_fields.' . substr($paramFieldKey, 5));
                    } elseif (str_starts_with($paramFieldKey, 'attr:')) {
                        $attrSub = substr($paramFieldKey, 5);
                        $paramFieldLabel = $templateFields[$attrSub] ?? $attrSub;
                    }
                    $paramMinCrit = $r->getParameterString('min_criticality', \App\Enums\CiSecurityCriticality::HIGH->value);
                    $paramMinCritEnum = \App\Enums\CiSecurityCriticality::tryFrom($paramMinCrit) ?? \App\Enums\CiSecurityCriticality::HIGH;
                    $paramExposures = $r->getParameterStringList('network_exposures', [
                        \App\Enums\CiNetworkExposure::INTERNET_EXPOSED->value,
                        \App\Enums\CiNetworkExposure::DMZ->value,
                    ]);
                    $paramExposureLabels = [];
                    foreach ($paramExposures as $expVal) {
                        $expEnum = \App\Enums\CiNetworkExposure::tryFrom($expVal);
                        $paramExposureLabels[] = $expEnum !== null ? $expEnum->label() : $expVal;
                    }
                    $paramSafeguards = $r->getParameterStringList('required_safeguards', ['owner', 'baseline', 'access_control_classified']);
                    $paramSafeguardLabels = [];
                    foreach ($paramSafeguards as $sgVal) {
                        $paramSafeguardLabels[] = \App\Core\Translator::trans('cmdb.health.safeguards.' . $sgVal);
                    }
                    $filterTypesJson = json_encode($filterTypes, JSON_UNESCAPED_UNICODE) ?: '[]';
                    $exposuresJson = json_encode($paramExposures, JSON_UNESCAPED_UNICODE) ?: '[]';
                    $safeguardsJson = json_encode($paramSafeguards, JSON_UNESCAPED_UNICODE) ?: '[]';
                    ?>
                    <div class="cmdb-rule-item<?= !$r->isActive ? ' contract-rule-inactive' : '' ?>">
                        <div class="flex-between">
                            <strong><?= e($r->name) ?></strong>
                            <span class="badge <?= e($r->severity->badgeClass()) ?>"><?= e($r->severity->label()) ?></span>
                        </div>
                        <p class="text-muted mb-none"><small><?= e($r->description) ?></small></p>
                        <div class="contract-rule-meta">
                            <span class="badge badge-neutral"><?= $r->isSystem ? _e('cmdb.health.rule_system_badge') : _e('cmdb.health.rule_custom_badge') ?></span>
                            <span class="badge badge-neutral">
                                <?= $filterTypeLabels !== [] ? e(implode(', ', $filterTypeLabels)) : _e('cmdb.health.rule_type_all') ?>
                            </span>
                            <span class="badge badge-neutral">
                                <?= $r->filterCiStatus !== null ? e($r->filterCiStatus->label()) : _e('cmdb.health.rule_status_all') ?>
                            </span>
                            <?php if (!$r->isActive): ?>
                                <span class="badge badge-neutral"><?= _e('cmdb.health.rule_inactive_badge') ?></span>
                            <?php endif; ?>
                            <?php if ($paramMode === 'days'): ?>
                                <span class="badge badge-info">
                                    <?= ($r->ruleType === \App\Enums\CiPolicyRuleType::OPEN_DRIFT && $paramDays === 0)
                                        ? _e('cmdb.health.rule_param_drift_now')
                                        : _e('cmdb.health.rule_param_days', ['days' => (int) $paramDays]) ?>
                                </span>
                            <?php elseif ($paramMode === 'field'): ?>
                                <span class="badge badge-info"><?= _e('cmdb.health.rule_param_field', ['field' => $paramFieldLabel]) ?></span>
                            <?php elseif ($paramMode === 'exposure_safeguards'): ?>
                                <span class="badge badge-info">
                                    <?= _e('cmdb.health.rule_param_exposure', [
                                        'criticality' => $paramMinCritEnum->label(),
                                        'exposures'   => $paramExposureLabels !== [] ? implode(', ', $paramExposureLabels) : \App\Core\Translator::trans('cmdb.health.rule_param_exposure_all'),
                                        'safeguards'  => implode(', ', $paramSafeguardLabels),
                                    ]) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="flex-between text-muted">
                            <small><?= _e('cmdb.health.rule_code_prefix') ?> <code><?= e($r->code) ?></code></small>
                            <small><?= _e('cmdb.health.rule_violations_count', ['count' => (int) $r->violationCount]) ?></small>
                        </div>
                        <?php if ($canManagePolicies): ?>
                            <div class="contract-rule-actions">
                                <button
                                    type="button"
                                    class="btn btn-outline btn-xs"
                                    data-modal-open="modal-cmdb-policy-rule"
                                    data-cmdb-rule-edit="true"
                                    data-rule-id="<?= (int) $r->id ?>"
                                    data-rule-code="<?= e($r->code) ?>"
                                    data-rule-name="<?= e($r->name) ?>"
                                    data-rule-description="<?= e($r->description) ?>"
                                    data-rule-severity="<?= e($r->severity->value) ?>"
                                    data-rule-type="<?= e($r->ruleType->value) ?>"
                                    data-rule-filter-types="<?= e($filterTypesJson) ?>"
                                    data-rule-filter-status="<?= e($r->filterCiStatus?->value ?? '') ?>"
                                    data-rule-param-days="<?= (int) $paramDays ?>"
                                    data-rule-param-field="<?= e($paramFieldKey) ?>"
                                    data-rule-param-min-crit="<?= e($paramMinCritEnum->value) ?>"
                                    data-rule-param-exposures="<?= e($exposuresJson) ?>"
                                    data-rule-param-safeguards="<?= e($safeguardsJson) ?>"
                                    data-rule-active="<?= $r->isActive ? '1' : '0' ?>"
                                    data-rule-system="<?= $r->isSystem ? '1' : '0' ?>"
                                >
                                    <?= svg_icon('edit') ?> <?= _e('cmdb.common.btn_edit') ?>
                                </button>
                                <form method="post" action="/cmdb/health/rules/<?= (int) $r->id ?>/toggle" class="inline-form">
                                    <?= \App\Core\Csrf::tokenField() ?>
                                    <input type="hidden" name="is_active" value="<?= $r->isActive ? '0' : '1' ?>">
                                    <button type="submit" class="btn btn-outline btn-xs">
                                        <?= $r->isActive ? _e('cmdb.health.btn_disable_rule') : _e('cmdb.health.btn_enable_rule') ?>
                                    </button>
                                </form>
                                <?php if (!$r->isSystem): ?>
                                    <form method="post" action="/cmdb/health/rules/<?= (int) $r->id ?>/delete" class="inline-form" data-confirm="<?= _e('cmdb.health.confirm_delete_rule_msg') ?>" data-confirm-title="<?= _e('cmdb.health.confirm_delete_rule_title') ?>">
                                        <?= \App\Core\Csrf::tokenField() ?>
                                        <button type="submit" class="btn btn-link text-danger btn-xs p-none"><?= _e('cmdb.common.btn_delete') ?></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="card" data-table-fullscreen-card="true" data-fs-key="<?= e(isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->fullscreenKey() : 'cmdb_health') ?>">
            <div class="card-header">
                <h3><?= _e('cmdb.health.violations_heading') ?></h3>
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-sm mb-none">
                    <thead>
                        <tr>
                            <th><?= _e('cmdb.health.col_severity') ?></th>
                            <th><?= _e('cmdb.health.col_ci') ?></th>
                            <th><?= _e('cmdb.health.col_rule') ?></th>
                            <th><?= _e('cmdb.health.col_message') ?></th>
                            <th class="text-right"><?= _e('cmdb.common.label_actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($violations)): ?>
                            <tr>
                                <td colspan="5" class="empty-cell"><?= _e('cmdb.health.empty') ?></td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($violations as $v): ?>
                                <tr>
                                    <td>
                                        <span class="badge <?= e($v->ruleSeverity->badgeClass()) ?>">
                                            <?= e($v->ruleSeverity->label()) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="/cmdb/<?= (int) $v->ciId ?>" class="text-mono text-bold">
                                            <?= e($v->ciNumber) ?>
                                        </a>
                                        <div>
                                            <small class="text-muted">
                                                <?= e($v->ciName) ?>
                                                <?php if (isset($ciTypeLabels[$v->ciType])): ?>
                                                    (<?= e($ciTypeLabels[$v->ciType]) ?>)
                                                <?php endif; ?>
                                            </small>
                                        </div>
                                    </td>
                                    <td><code><?= e($v->ruleCode) ?></code></td>
                                    <td><?= e($v->violationMessage) ?></td>
                                    <td class="text-right cell-nowrap">
                                        <?php if ($canFixCi): ?>
                                            <a href="/cmdb/<?= (int) $v->ciId ?>/edit" class="btn btn-outline btn-xs"><?= _e('cmdb.health.btn_fix') ?></a>
                                        <?php else: ?>
                                            <a href="/cmdb/<?= (int) $v->ciId ?>" class="btn btn-outline btn-xs"><?= _e('cmdb.common.btn_details') ?></a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php
            $paginationItemCount = count($violations);
            require __DIR__ . '/../partials/pagination.php';
            ?>
        </div>
    </div>

    <?php if ($canManagePolicies): ?>
    <div
        id="modal-cmdb-policy-rule"
        class="app-modal-overlay"
        data-modal-overlay="true"
        data-title-create="<?= _e('cmdb.health.modal_title_create') ?>"
        data-title-edit="<?= _e('cmdb.health.modal_title_edit') ?>"
    >
        <div class="app-modal-dialog cmdb-policy-modal-dialog">
            <div class="flex-between mb-lg">
                <h3 id="cmdb-policy-rule-modal-title" class="mt-none mb-none"><?= _e('cmdb.health.modal_title_create') ?></h3>
                <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-cmdb-policy-rule" aria-label="<?= _e('cmdb.common.btn_close') ?>"><?= svg_icon('x') ?></button>
            </div>
            <form id="cmdb-policy-rule-form" method="post" action="/cmdb/health/rules" class="form-stack">
                <?= \App\Core\Csrf::tokenField() ?>
                <input type="hidden" id="cmdb_rule_type_hidden" name="rule_type" value="missing_field">

                <div class="form-group mb-none">
                    <label for="cmdb_rule_name"><?= _e('cmdb.health.field_name') ?></label>
                    <input type="text" id="cmdb_rule_name" name="name" class="form-control" required maxlength="150" placeholder="<?= _e('cmdb.health.field_name_ph') ?>">
                </div>

                <div class="grid-two-col">
                    <div class="form-group mb-none">
                        <label for="cmdb_rule_code"><?= _e('cmdb.health.field_code') ?></label>
                        <input type="text" id="cmdb_rule_code" name="code" class="form-control text-mono" maxlength="64" placeholder="<?= _e('cmdb.health.field_code_ph') ?>">
                    </div>
                    <div class="form-group mb-none">
                        <label for="cmdb_rule_severity"><?= _e('cmdb.health.field_severity') ?></label>
                        <select id="cmdb_rule_severity" name="severity" class="form-control" required>
                            <?php foreach ($severities as $sev): ?>
                                <option value="<?= e($sev->value) ?>"><?= e($sev->label()) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="grid-two-col">
                    <div class="form-group mb-none">
                        <label for="cmdb_rule_type"><?= _e('cmdb.health.field_rule_type') ?></label>
                        <select id="cmdb_rule_type" class="form-control" required>
                            <?php foreach ($ruleTypes as $rt): ?>
                                <option
                                    value="<?= e($rt->value) ?>"
                                    data-param-mode="<?= e($rt->parameterMode()) ?>"
                                    data-default-days="<?= (int) ($rt->defaultDays() ?? 0) ?>"
                                    data-min-days="<?= (int) $rt->minDays() ?>"
                                >
                                    <?= e($rt->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group mb-none">
                        <label for="cmdb_rule_filter_status"><?= _e('cmdb.health.field_filter_status') ?></label>
                        <select id="cmdb_rule_filter_status" name="filter_ci_status" class="form-control">
                            <option value=""><?= _e('cmdb.health.field_filter_status_all') ?></option>
                            <?php foreach ($activeStatuses as $st): ?>
                                <option value="<?= e($st->value) ?>"><?= e($st->label()) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group mb-none">
                    <span class="form-label-block"><?= _e('cmdb.health.field_filter_types') ?></span>
                    <div class="cmdb-policy-checkbox-grid" data-cmdb-filter-types-group="true">
                        <?php foreach ($ciTypes as $ct): ?>
                            <label class="cmdb-policy-checkbox-pill">
                                <input type="checkbox" name="filter_ci_types[]" value="<?= e($ct->value) ?>">
                                <span><?= e($ct->label()) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <small class="text-muted"><?= _e('cmdb.health.field_filter_types_hint') ?></small>
                </div>

                <div class="form-group mb-none" data-cmdb-param-days="true" hidden>
                    <label for="cmdb_rule_param_max_days"><?= _e('cmdb.health.field_param_days') ?></label>
                    <input type="number" id="cmdb_rule_param_max_days" name="param_max_days" class="form-control" min="0" max="3650" value="180">
                    <small class="text-muted"><?= _e('cmdb.health.field_param_days_hint') ?></small>
                </div>

                <div class="form-stack" data-cmdb-param-field="true">
                    <div class="form-group mb-none">
                        <label for="cmdb_rule_param_field"><?= _e('cmdb.health.field_param_field') ?></label>
                        <select id="cmdb_rule_param_field" name="param_field_key" class="form-control">
                            <optgroup label="<?= _e('cmdb.health.field_param_group_core') ?>">
                                <?php foreach ($coreFields as $cf): ?>
                                    <option value="core:<?= e($cf) ?>"><?= _e('cmdb.health.core_fields.' . $cf) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                            <?php if (!empty($templateFields)): ?>
                                <optgroup label="<?= _e('cmdb.health.field_param_group_tpl') ?>">
                                    <?php foreach ($templateFields as $attrKey => $attrLabel): ?>
                                        <option value="attr:<?= e($attrKey) ?>"><?= e($attrLabel) ?> (<?= e($attrKey) ?>)</option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endif; ?>
                            <option value="__custom__"><?= _e('cmdb.health.field_param_custom_opt') ?></option>
                        </select>
                    </div>
                    <div class="form-group mb-none" data-cmdb-param-custom-field="true" hidden>
                        <label for="cmdb_rule_param_custom_key"><?= _e('cmdb.health.field_param_custom_key') ?></label>
                        <input type="text" id="cmdb_rule_param_custom_key" name="param_custom_attr_key" class="form-control text-mono" maxlength="100" placeholder="<?= _e('cmdb.health.field_param_custom_ph') ?>">
                    </div>
                </div>

                <div class="form-stack" data-cmdb-param-exposure="true" hidden>
                    <div class="form-group mb-none">
                        <label for="cmdb_rule_param_min_crit"><?= _e('cmdb.health.field_param_min_crit') ?></label>
                        <select id="cmdb_rule_param_min_crit" name="param_min_criticality" class="form-control">
                            <?php foreach ($criticalities as $crit): ?>
                                <option value="<?= e($crit->value) ?>"><?= e($crit->label()) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group mb-none">
                        <span class="form-label-block"><?= _e('cmdb.health.field_param_exposures') ?></span>
                        <div class="cmdb-policy-checkbox-grid" data-cmdb-param-exposures-group="true">
                            <?php foreach ($networkExposures as $exp): ?>
                                <label class="cmdb-policy-checkbox-pill">
                                    <input type="checkbox" name="param_network_exposures[]" value="<?= e($exp->value) ?>">
                                    <span><?= e($exp->label()) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <small class="text-muted"><?= _e('cmdb.health.field_param_exposures_hint') ?></small>
                    </div>
                    <div class="form-group mb-none">
                        <span class="form-label-block"><?= _e('cmdb.health.field_param_safeguards') ?></span>
                        <div class="cmdb-policy-checkbox-grid" data-cmdb-param-safeguards-group="true">
                            <?php foreach ($safeguards as $sg): ?>
                                <label class="cmdb-policy-checkbox-pill">
                                    <input type="checkbox" name="param_required_safeguards[]" value="<?= e($sg) ?>">
                                    <span><?= _e('cmdb.health.safeguards.' . $sg) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="form-group mb-none">
                    <label for="cmdb_rule_description"><?= _e('cmdb.health.field_description') ?></label>
                    <textarea id="cmdb_rule_description" name="description" rows="2" class="form-control" placeholder="<?= _e('cmdb.health.field_description_ph') ?>"></textarea>
                </div>

                <div class="contract-cost-toggle-box">
                    <input type="hidden" name="is_active" value="0">
                    <label class="contract-cost-toggle-label" for="cmdb_rule_is_active">
                        <input type="checkbox" id="cmdb_rule_is_active" name="is_active" value="1" checked>
                        <span><?= _e('cmdb.health.field_is_active') ?></span>
                    </label>
                </div>

                <div class="form-actions-end">
                    <button type="button" class="btn btn-outline" data-modal-close="modal-cmdb-policy-rule"><?= _e('cmdb.common.btn_cancel') ?></button>
                    <button type="submit" class="btn btn-primary"><?= _e('cmdb.health.btn_save_rule') ?></button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>
</div>
