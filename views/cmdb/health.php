<?php
declare(strict_types=1);
/**
 * @var string $pageTitle
 * @var list<\App\Models\CiPolicyRule> $rules
 * @var list<\App\Models\CiPolicyViolation> $violations
 * @var array<string, int> $stats
 * @var int $totalOpen
 */
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= _e('cmdb.health.count_badge', ['count' => (int) $totalOpen]) ?></span>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/cmdb" class="btn btn-outline btn-sm"><?= _e('cmdb.common.btn_inventory') ?></a>
        <a href="/cmdb/baselines" class="btn btn-outline btn-sm"><?= _e('cmdb.common.btn_baselines') ?></a>
        <a href="/cmdb/drifts" class="btn btn-outline btn-sm"><?= _e('cmdb.common.btn_drifts') ?></a>
        <?php if (!is_revisor() && \App\Core\Session::hasPermission('cmdb.policy_manage')): ?>
            <form method="post" action="/cmdb/health/run" class="inline-form">
                <?= \App\Core\Csrf::tokenField() ?>
                <button type="submit" class="btn btn-primary btn-sm"><?= svg_icon('play') ?> <?= _e('cmdb.health.btn_run_audit') ?></button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="card mb-lg">
    <div class="card-body">
        <div class="cmdb-kpi-grid mt-0">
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

<div class="cmdb-split-grid mb-lg">
    <div class="card">
        <div class="card-header">
            <h3><?= _e('cmdb.health.rules_heading', ['count' => count($rules)]) ?></h3>
        </div>
        <div class="card-body">
            <?php foreach ($rules as $r): ?>
                <div class="cmdb-rule-item">
                    <div class="flex-between">
                        <strong><?= e($r->name) ?></strong>
                        <span class="badge <?= e($r->severity->badgeClass()) ?>"><?= e($r->severity->label()) ?></span>
                    </div>
                    <p class="text-muted mb-0"><small><?= e($r->description) ?></small></p>
                    <div class="flex-between text-muted">
                        <small><?= _e('cmdb.health.rule_code_prefix') ?> <code><?= e($r->code) ?></code></small>
                        <small><?= _e('cmdb.health.rule_violations_count', ['count' => (int) $r->violationCount]) ?></small>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3><?= _e('cmdb.health.violations_heading') ?></h3>
        </div>
        <div class="table-responsive">
            <table class="table table-hover table-sm mb-0">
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
                                    <a href="/cmdb/<?= (int) $v->ciId ?>" class="text-mono fw-bold">
                                        <?= e($v->ciNumber) ?>
                                    </a>
                                    <div><small class="text-muted"><?= e($v->ciName) ?></small></div>
                                </td>
                                <td><code><?= e($v->ruleCode) ?></code></td>
                                <td><?= e($v->violationMessage) ?></td>
                                <td class="text-right cell-nowrap">
                                    <?php if (!is_revisor() && (\App\Core\Session::hasPermission('cmdb.manage') || \App\Core\Session::hasPermission('ticket.work'))): ?>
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
    </div>
</div>
