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
</div>

<section class="card filter-card mb-lg">
    <form method="get" action="/audit" class="filter-bar">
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
                <a href="/audit" class="btn btn-outline btn-sm"><?= _e('reports.audit.filter.reset') ?></a>
            <?php endif; ?>
        </div>
    </form>
</section>

<section class="card">
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th><?= _e('reports.audit.table.col_id') ?></th>
                    <th><?= _e('reports.audit.table.col_timestamp') ?></th>
                    <th><?= _e('reports.audit.table.col_actor') ?></th>
                    <th><?= _e('reports.audit.table.col_entity') ?></th>
                    <th><?= _e('reports.audit.table.col_action') ?></th>
                    <th><?= _e('reports.audit.table.col_old_value') ?></th>
                    <th><?= _e('reports.audit.table.col_new_value') ?></th>
                    <th><?= _e('reports.audit.table.col_ip_client') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($logs === []): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted py-lg"><?= _e('reports.audit.table.empty') ?></td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td class="text-mono">#<?= e($log->id) ?></td>
                        <td class="text-mono">
                            <div><?= e(format_datetime($log->createdAt, true)) ?></div>
                        </td>
                        <td>
                            <?php if ($log->actorUsername !== null): ?>
                                <strong><?= e($log->actorFullName ?? $log->actorUsername) ?></strong>
                                <div class="text-muted">@<?= e($log->actorUsername) ?> (<?= _e('reports.audit.table.actor_id', ['id' => (string) $log->actorUserId]) ?>)</div>
                            <?php else: ?>
                                <span class="badge badge-neutral"><?= _e('reports.audit.table.system_cli') ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge badge-neutral"><?= e($log->entityType) ?></span>
                            <span class="text-mono">#<?= e($log->entityId) ?></span>
                        </td>
                        <td><code><?= e($log->action) ?></code></td>
                        <td>
                            <?php if ($log->oldValues !== null): ?>
                                <pre class="json-preview"><?= e(json_encode($log->oldValues, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                            <?php else: ?>
                                <span class="text-muted">–</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($log->newValues !== null): ?>
                                <pre class="json-preview"><?= e(json_encode($log->newValues, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                            <?php else: ?>
                                <span class="text-muted">–</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($canViewIp): ?>
                                <div class="text-mono"><?= e($log->ipAddress ?? '–') ?></div>
                            <?php else: ?>
                                <div class="text-muted small"><em><?= _e('reports.audit.table.ip_hidden') ?></em></div>
                            <?php endif; ?>
                            <small class="text-muted"><?= e($log->userAgent ?? '') ?></small>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
