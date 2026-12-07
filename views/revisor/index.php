<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\AuditLog> $logs
 * @var list<string> $entityTypes
 * @var list<string> $actions
 * @var int $totalCount
 * @var \App\DTOs\AuditLogFilterDto $filter
 */
$canViewIp = \App\Core\Session::hasPermission('audit.view_ip');
$hasActiveFilters = !empty($filter->entityType) || !empty($filter->action) || ($filter->limit !== 100 && $filter->limit !== 50);
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= _e('reports.audit.toolbar.entries_count', ['count' => (int) $totalCount]) ?></span>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/reports/export?type=audit_compliance&format=pdf" target="_blank" class="btn btn-outline btn-sm">
            <?= svg_icon('printer') ?> <?= _e('reports.audit.toolbar.print_pdf') ?>
        </a>
        <a href="/reports/export?type=audit_compliance&format=csv" class="btn btn-primary btn-sm">
            <?= svg_icon('download') ?> <?= _e('reports.audit.toolbar.export_csv') ?>
        </a>
    </div>
</div>

<div class="grid-stats mb-lg">
    <div class="card stat-card">
        <div class="stat-label"><?= _e('reports.audit.revisor.stats.total_label') ?></div>
        <div class="stat-value"><?= e(format_number((int) $totalCount)) ?></div>
        <div class="stat-meta"><?= _e('reports.audit.revisor.stats.total_meta') ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label"><?= _e('reports.audit.revisor.stats.status_label') ?></div>
        <div class="stat-value text-success"><?= _e('reports.audit.revisor.stats.status_value') ?></div>
        <div class="stat-meta"><?= _e('reports.audit.revisor.stats.status_meta') ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label"><?= _e('reports.audit.revisor.stats.period_label') ?></div>
        <div class="stat-value"><?= _e('reports.audit.revisor.stats.period_value') ?></div>
        <div class="stat-meta"><?= _e('reports.audit.revisor.stats.period_meta') ?></div>
    </div>
</div>

<section class="card filter-card mb-lg">
    <form method="get" action="/revisor" class="filter-bar">
        <div class="form-group filter-field">
            <label for="entity_type"><?= _e('reports.audit.filter.entity_type') ?></label>
            <select name="entity_type" id="entity_type" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('reports.audit.filter.all_entities') ?></option>
                <?php foreach ($entityTypes as $type): ?>
                    <option value="<?= e($type) ?>" <?= $filter->entityType === $type ? 'selected' : '' ?>>
                        <?= e($type) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="action"><?= _e('reports.audit.filter.action') ?></label>
            <select name="action" id="action" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('reports.audit.filter.all_actions') ?></option>
                <?php foreach ($actions as $act): ?>
                    <option value="<?= e($act) ?>" <?= $filter->action === $act ? 'selected' : '' ?>>
                        <?= e($act) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="limit"><?= _e('reports.audit.filter.limit') ?></label>
            <select name="limit" id="limit" class="form-control form-control-sm" data-submit-on-change="true">
                <?php foreach ([50, 100, 250, 500] as $lim): ?>
                    <option value="<?= e($lim) ?>" <?= $filter->limit === $lim ? 'selected' : '' ?>>
                        <?= e($lim) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('reports.audit.filter.submit') ?></button>
            <?php if ($hasActiveFilters): ?>
                <a href="/revisor" class="btn btn-outline btn-sm"><?= _e('reports.audit.filter.reset') ?></a>
            <?php endif; ?>
        </div>
    </form>
</section>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th><?= _e('reports.audit.table.col_timestamp') ?></th>
                    <th><?= _e('reports.audit.table.col_user') ?></th>
                    <th><?= _e('reports.audit.table.col_action') ?></th>
                    <th><?= _e('reports.audit.table.col_entity') ?></th>
                    <th><?= _e('reports.audit.table.col_id') ?></th>
                    <th><?= _e('reports.audit.table.col_old_value') ?></th>
                    <th><?= _e('reports.audit.table.col_new_value') ?></th>
                    <th><?= _e('reports.audit.table.col_ip_address') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted py-lg">
                            <?= _e('reports.audit.table.empty_revisor') ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td class="text-mono small"><?= e(format_datetime($log->createdAt, true)) ?></td>
                            <td><?= e($log->actorFullName ?? $log->actorUsername ?? ($log->actorUserId ? __('reports.audit.table.user_fallback', ['id' => (string) $log->actorUserId]) : __('reports.audit.table.system_cron'))) ?></td>
                            <td><span class="badge badge-neutral"><?= e($log->action) ?></span></td>
                            <td><code><?= e($log->entityType) ?></code></td>
                            <td class="text-mono">#<?= e($log->entityId) ?></td>
                            <td class="small text-muted text-mono audit-value-cell">
                                <?= e(is_array($log->oldValues) ? json_encode($log->oldValues) : (string) $log->oldValues) ?>
                            </td>
                            <td class="small text-mono audit-value-cell">
                                <?= e(is_array($log->newValues) ? json_encode($log->newValues) : (string) $log->newValues) ?>
                            </td>
                            <td class="small text-muted">
                                <?php if ($canViewIp): ?>
                                    <code><?= e($log->ipAddress ?? '—') ?></code>
                                <?php else: ?>
                                    <span class="text-muted text-mono small" title="<?= _e('reports.audit.table.ip_hidden_tooltip') ?>"><?= _e('reports.audit.table.ip_hidden_badge') ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
