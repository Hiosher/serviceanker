<?php
declare(strict_types=1);
/**
 * @var string $pageTitle
 * @var list<\App\Models\ContractPolicyRule> $rules
 * @var list<\App\Models\ContractPolicyViolation> $violations
 * @var array<string, int> $stats
 * @var int $totalOpen
 * @var string $selectedSeverity
 * @var int $selectedRuleId
 * @var list<\App\Enums\ContractPolicyRuleType> $ruleTypes
 * @var list<\App\Enums\ContractPolicySeverity> $severities
 * @var list<\App\Enums\ContractType> $contractTypes
 * @var list<\App\Enums\ContractDocumentCategory> $documentCategories
 */
$canManagePolicies = !is_revisor() && \App\Core\Session::hasPermission('contract.policy_manage');
?>
<div data-contract-health-root="true">
    <div class="page-toolbar">
        <div class="page-toolbar-left">
            <span class="badge badge-neutral"><?= _e('cmdb.contracts.health.count_badge', ['count' => (int) $totalOpen]) ?></span>
        </div>
        <div class="page-toolbar-right action-group">
            <a href="/contracts" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('cmdb.contracts.health.btn_back_contracts') ?></a>
            <?php if (\App\Core\Session::hasPermission('license.view')): ?>
                <a href="/licenses" class="btn btn-outline btn-sm"><?= svg_icon('shield') ?> <?= _e('cmdb.contracts.index.btn_licenses') ?></a>
            <?php endif; ?>
            <?php if ($canManagePolicies): ?>
                <button type="button" class="btn btn-outline btn-sm" data-modal-open="modal-contract-policy-rule" data-contract-rule-create="true">
                    <?= svg_icon('plus') ?> <?= _e('cmdb.contracts.health.btn_new_rule') ?>
                </button>
                <form method="post" action="/contracts/health/run" class="inline-form">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                    <button type="submit" class="btn btn-primary btn-sm"><?= svg_icon('play') ?> <?= _e('cmdb.contracts.health.btn_run_audit') ?></button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="card mb-lg">
        <div class="card-body">
            <div class="cmdb-kpi-grid mt-none">
                <div class="cmdb-kpi-box">
                    <small class="text-muted"><?= _e('cmdb.contracts.health.kpi_total_open') ?></small>
                    <div class="cmdb-kpi-value"><?= (int) $totalOpen ?></div>
                </div>
                <div class="cmdb-kpi-box">
                    <small class="text-danger"><?= _e('cmdb.contracts.health.kpi_critical') ?></small>
                    <div class="cmdb-kpi-value text-danger"><?= (int) ($stats['critical'] ?? 0) ?></div>
                </div>
                <div class="cmdb-kpi-box">
                    <small class="text-warning"><?= _e('cmdb.contracts.health.kpi_warnings') ?></small>
                    <div class="cmdb-kpi-value text-warning"><?= (int) ($stats['warning'] ?? 0) ?></div>
                </div>
                <div class="cmdb-kpi-box">
                    <small class="text-info"><?= _e('cmdb.contracts.health.kpi_info') ?></small>
                    <div class="cmdb-kpi-value text-info"><?= (int) ($stats['info'] ?? 0) ?></div>
                </div>
            </div>
        </div>
    </div>

    <div class="card filter-card mb-lg" data-fs-filter-target="<?= e(isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->fullscreenKey() : 'contracts_health') ?>">
        <form method="get" action="/contracts/health" class="filter-bar">
            <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
                <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
            <?php endif; ?>
            <div class="form-group filter-field">
                <label for="health-filter-severity"><?= _e('cmdb.contracts.health.col_severity') ?></label>
                <select id="health-filter-severity" name="severity" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value=""><?= _e('cmdb.contracts.health.filter_severity_all') ?></option>
                    <?php foreach ($severities as $sev): ?>
                        <option value="<?= e($sev->value) ?>" <?= $selectedSeverity === $sev->value ? 'selected' : '' ?>>
                            <?= e($sev->label()) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group filter-field">
                <label for="health-filter-rule"><?= _e('cmdb.contracts.health.col_rule') ?></label>
                <select id="health-filter-rule" name="rule_id" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value=""><?= _e('cmdb.contracts.health.filter_rule_all') ?></option>
                    <?php foreach ($rules as $r): ?>
                        <option value="<?= (int) $r->id ?>" <?= $selectedRuleId === $r->id ? 'selected' : '' ?>>
                            <?= e($r->name) ?> (<?= (int) $r->violationCount ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('cmdb.common.btn_filter') ?></button>
                <?php if ($selectedSeverity !== '' || $selectedRuleId > 0): ?>
                    <a href="/contracts/health" class="btn btn-outline btn-sm"><?= _e('cmdb.common.btn_reset') ?></a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <div class="cmdb-split-grid mb-lg">
        <div class="card">
            <div class="card-header">
                <h3><?= _e('cmdb.contracts.health.rules_heading', ['count' => count($rules)]) ?></h3>
            </div>
            <div class="card-body">
                <?php foreach ($rules as $r): ?>
                    <?php
                    $paramDays = $r->getParameterInt('max_days', $r->ruleType->defaultDays() ?? 30);
                    $paramDocCat = $r->getParameterString('document_category', \App\Enums\ContractDocumentCategory::MAIN_CONTRACT->value);
                    $paramDocEnum = \App\Enums\ContractDocumentCategory::tryFrom($paramDocCat);
                    ?>
                    <div class="cmdb-rule-item<?= !$r->isActive ? ' contract-rule-inactive' : '' ?>">
                        <div class="flex-between">
                            <strong><?= e($r->name) ?></strong>
                            <span class="badge <?= e($r->severity->badgeClass()) ?>"><?= e($r->severity->label()) ?></span>
                        </div>
                        <p class="text-muted mb-none"><small><?= e($r->description) ?></small></p>
                        <div class="contract-rule-meta">
                            <span class="badge badge-neutral"><?= $r->isSystem ? _e('cmdb.contracts.health.rule_system_badge') : _e('cmdb.contracts.health.rule_custom_badge') ?></span>
                            <span class="badge badge-neutral">
                                <?= $r->filterContractType !== null ? e($r->filterContractType->label()) : _e('cmdb.contracts.health.rule_type_all') ?>
                            </span>
                            <?php if (!$r->isActive): ?>
                                <span class="badge badge-neutral"><?= _e('cmdb.contracts.health.rule_inactive_badge') ?></span>
                            <?php endif; ?>
                            <?php if ($r->ruleType->parameterMode() === 'days'): ?>
                                <span class="badge badge-info"><?= _e('cmdb.contracts.health.rule_param_days', ['days' => (int) $paramDays]) ?></span>
                            <?php elseif ($r->ruleType->parameterMode() === 'document_category'): ?>
                                <span class="badge badge-info">
                                    <?= $paramDocCat === 'any'
                                        ? _e('cmdb.contracts.health.rule_param_doc_any')
                                        : _e('cmdb.contracts.health.rule_param_doc_cat', ['category' => $paramDocEnum !== null ? $paramDocEnum->label() : $paramDocCat]) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <div class="flex-between text-muted">
                            <small><?= _e('cmdb.contracts.health.rule_code_prefix') ?> <code><?= e($r->code) ?></code></small>
                            <small><?= _e('cmdb.contracts.health.rule_violations_count', ['count' => (int) $r->violationCount]) ?></small>
                        </div>
                        <?php if ($canManagePolicies): ?>
                            <div class="contract-rule-actions">
                                <button
                                    type="button"
                                    class="btn btn-outline btn-xs"
                                    data-modal-open="modal-contract-policy-rule"
                                    data-contract-rule-edit="true"
                                    data-rule-id="<?= (int) $r->id ?>"
                                    data-rule-code="<?= e($r->code) ?>"
                                    data-rule-name="<?= e($r->name) ?>"
                                    data-rule-description="<?= e($r->description) ?>"
                                    data-rule-severity="<?= e($r->severity->value) ?>"
                                    data-rule-filter-type="<?= e($r->filterContractType?->value ?? '') ?>"
                                    data-rule-type="<?= e($r->ruleType->value) ?>"
                                    data-rule-param-days="<?= (int) $paramDays ?>"
                                    data-rule-param-category="<?= e($paramDocCat) ?>"
                                    data-rule-active="<?= $r->isActive ? '1' : '0' ?>"
                                    data-rule-system="<?= $r->isSystem ? '1' : '0' ?>"
                                >
                                    <?= svg_icon('edit') ?> <?= _e('cmdb.common.btn_edit') ?>
                                </button>
                                <form method="post" action="/contracts/health/rules/<?= (int) $r->id ?>/toggle" class="inline-form">
                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                    <input type="hidden" name="is_active" value="<?= $r->isActive ? '0' : '1' ?>">
                                    <button type="submit" class="btn btn-outline btn-xs">
                                        <?= $r->isActive ? _e('cmdb.contracts.health.btn_disable_rule') : _e('cmdb.contracts.health.btn_enable_rule') ?>
                                    </button>
                                </form>
                                <?php if (!$r->isSystem): ?>
                                    <form method="post" action="/contracts/health/rules/<?= (int) $r->id ?>/delete" class="inline-form" data-confirm="<?= _e('cmdb.contracts.health.confirm_delete_rule_msg') ?>" data-confirm-title="<?= _e('cmdb.contracts.health.confirm_delete_rule_title') ?>">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <button type="submit" class="btn btn-link text-danger btn-xs p-none"><?= _e('cmdb.common.btn_delete') ?></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="card" data-table-fullscreen-card="true" data-fs-key="<?= e(isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->fullscreenKey() : 'contracts_health') ?>">
            <div class="card-header">
                <h3><?= _e('cmdb.contracts.health.violations_heading') ?></h3>
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-sm mb-none">
                    <thead>
                        <tr>
                            <th><?= _e('cmdb.contracts.health.col_severity') ?></th>
                            <th><?= _e('cmdb.contracts.health.col_contract') ?></th>
                            <th><?= _e('cmdb.contracts.health.col_rule') ?></th>
                            <th><?= _e('cmdb.contracts.health.col_message') ?></th>
                            <th class="text-right"><?= _e('cmdb.common.label_actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($violations)): ?>
                            <tr>
                                <td colspan="5" class="empty-cell"><?= _e('cmdb.contracts.health.empty') ?></td>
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
                                        <a href="/contracts/<?= (int) $v->contractId ?>" class="text-mono text-bold">
                                            <?= e($v->contractNumber) ?>
                                        </a>
                                        <div><small class="text-muted"><?= e($v->contractTitle) ?></small></div>
                                    </td>
                                    <td><code><?= e($v->ruleCode) ?></code></td>
                                    <td><?= e($v->violationMessage) ?></td>
                                    <td class="text-right cell-nowrap">
                                        <a href="/contracts/<?= (int) $v->contractId ?>" class="btn btn-outline btn-xs"><?= _e('cmdb.contracts.health.btn_open_contract') ?></a>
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
        id="modal-contract-policy-rule"
        class="app-modal-overlay"
        data-modal-overlay="true"
        data-title-create="<?= _e('cmdb.contracts.health.modal_title_create') ?>"
        data-title-edit="<?= _e('cmdb.contracts.health.modal_title_edit') ?>"
    >
        <div class="app-modal-dialog">
            <div class="flex-between mb-lg">
                <h3 id="contract-policy-rule-modal-title" class="mt-none mb-none"><?= _e('cmdb.contracts.health.modal_title_create') ?></h3>
                <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-contract-policy-rule" aria-label="<?= _e('cmdb.common.btn_close') ?>"><?= svg_icon('x') ?></button>
            </div>
            <form id="contract-policy-rule-form" method="post" action="/contracts/health/rules" class="form-stack">
                <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                <input type="hidden" id="rule_type_hidden" name="rule_type" value="missing_document">

                <div class="form-group mb-none">
                    <label for="rule_name"><?= _e('cmdb.contracts.health.field_name') ?></label>
                    <input type="text" id="rule_name" name="name" class="form-control" required maxlength="150" placeholder="<?= _e('cmdb.contracts.health.field_name_ph') ?>">
                </div>

                <div class="grid-two-col">
                    <div class="form-group mb-none">
                        <label for="rule_code"><?= _e('cmdb.contracts.health.field_code') ?></label>
                        <input type="text" id="rule_code" name="code" class="form-control text-mono" maxlength="64" placeholder="<?= _e('cmdb.contracts.health.field_code_ph') ?>">
                    </div>
                    <div class="form-group mb-none">
                        <label for="rule_severity"><?= _e('cmdb.contracts.health.field_severity') ?></label>
                        <select id="rule_severity" name="severity" class="form-control" required>
                            <?php foreach ($severities as $sev): ?>
                                <option value="<?= e($sev->value) ?>"><?= e($sev->label()) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="grid-two-col">
                    <div class="form-group mb-none">
                        <label for="rule_type"><?= _e('cmdb.contracts.health.field_rule_type') ?></label>
                        <select id="rule_type" class="form-control" required>
                            <?php foreach ($ruleTypes as $rt): ?>
                                <option
                                    value="<?= e($rt->value) ?>"
                                    data-param-mode="<?= e($rt->parameterMode()) ?>"
                                    data-default-days="<?= (int) ($rt->defaultDays() ?? 30) ?>"
                                >
                                    <?= e($rt->label()) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group mb-none">
                        <label for="rule_filter_contract_type"><?= _e('cmdb.contracts.health.field_filter_type') ?></label>
                        <select id="rule_filter_contract_type" name="filter_contract_type" class="form-control">
                            <option value=""><?= _e('cmdb.contracts.health.rule_type_all') ?></option>
                            <?php foreach ($contractTypes as $ct): ?>
                                <option value="<?= e($ct->value) ?>"><?= e($ct->label()) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group mb-none" data-rule-param-days="true" hidden>
                    <label for="rule_param_max_days"><?= _e('cmdb.contracts.health.field_param_days') ?></label>
                    <input type="number" id="rule_param_max_days" name="param_max_days" class="form-control" min="0" max="3650" value="30">
                    <small class="text-muted"><?= _e('cmdb.contracts.health.field_param_days_hint') ?></small>
                </div>

                <div class="form-group mb-none" data-rule-param-category="true">
                    <label for="rule_param_document_category"><?= _e('cmdb.contracts.health.field_param_category') ?></label>
                    <select id="rule_param_document_category" name="param_document_category" class="form-control">
                        <option value="any"><?= _e('cmdb.contracts.health.param_category_any') ?></option>
                        <?php foreach ($documentCategories as $cat): ?>
                            <option value="<?= e($cat->value) ?>"><?= e($cat->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-none">
                    <label for="rule_description"><?= _e('cmdb.contracts.health.field_description') ?></label>
                    <textarea id="rule_description" name="description" rows="2" class="form-control" placeholder="<?= _e('cmdb.contracts.health.field_description_ph') ?>"></textarea>
                </div>

                <div class="contract-cost-toggle-box">
                    <input type="hidden" name="is_active" value="0">
                    <label class="contract-cost-toggle-label" for="rule_is_active">
                        <input type="checkbox" id="rule_is_active" name="is_active" value="1" checked>
                        <span><?= _e('cmdb.contracts.health.field_is_active') ?></span>
                    </label>
                </div>

                <div class="form-actions-end">
                    <button type="button" class="btn btn-outline" data-modal-close="modal-contract-policy-rule"><?= _e('cmdb.common.btn_cancel') ?></button>
                    <button type="submit" class="btn btn-primary"><?= _e('cmdb.contracts.health.btn_save_rule') ?></button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>
</div>
