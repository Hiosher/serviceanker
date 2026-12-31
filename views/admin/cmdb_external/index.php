<?php
declare(strict_types=1);

use App\Core\Session;
use App\Models\CmdbExternalConnector;

/**
 * @var list<CmdbExternalConnector> $connectors
 * @var int $pendingQueueCount
 * @var int $openConflictCount
 */

$canManage = Session::hasPermission('cmdb.external.manage')
    && !is_revisor();
$canSync = Session::hasPermission('cmdb.external.sync')
    && !is_revisor();
$canResolve = Session::hasPermission('cmdb.external.resolve_conflicts')
    && !is_revisor();
$csrfToken = Session::getCsrfToken();
$activeCount = isset($activeCount) ? (int) $activeCount : count(array_filter($connectors, static fn(CmdbExternalConnector $c): bool => $c->isActive));
$totalConnectors = isset($totalConnectors) ? (int) $totalConnectors : count($connectors);
?>

<div class="grid-stats mb-lg">
    <div class="card stat-card">
        <div class="stat-label"><?= _e('cmdb.external.index.stat_active_label') ?></div>
        <div class="stat-value"><?= (int) $activeCount ?> / <?= (int) $totalConnectors ?></div>
        <div class="stat-meta"><?= _e('cmdb.external.index.stat_active_meta') ?></div>
    </div>

    <div class="card stat-card">
        <div class="stat-label"><?= _e('cmdb.external.index.stat_queue_label') ?></div>
        <div class="stat-value<?= $pendingQueueCount > 0 ? ' text-primary' : '' ?>"><?= (int) $pendingQueueCount ?></div>
        <div class="stat-meta"><?= _e('cmdb.external.index.stat_queue_meta') ?></div>
    </div>

    <div class="card stat-card">
        <div class="stat-label"><?= _e('cmdb.external.index.stat_conflicts_label') ?></div>
        <div class="stat-value<?= $openConflictCount > 0 ? ' text-danger' : '' ?>"><?= (int) $openConflictCount ?></div>
        <div class="stat-meta"><?= _e('cmdb.external.index.stat_conflicts_meta') ?></div>
    </div>
</div>

<div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>
    <div class="card-header flex-between">
        <span class="badge badge-neutral"><?= _e('cmdb.external.index.count_badge', ['count' => $totalConnectors]) ?></span>
        <div class="action-group">
            <?php if ($canResolve && $openConflictCount > 0): ?>
                <a href="/admin/cmdb/external/conflicts" class="btn btn-secondary btn-sm">
                    <?= svg_icon('alert-triangle') ?> <?= _e('cmdb.external.index.btn_open_conflicts', ['count' => (int) $openConflictCount]) ?>
                </a>
            <?php endif; ?>
            <?php if ($canManage): ?>
                <a href="/admin/cmdb/external/create" class="btn btn-primary btn-sm">
                    <?= svg_icon('plus') ?> <?= _e('cmdb.external.index.btn_new_connector') ?>
                </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="card-body p-none">
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th><?= _e('cmdb.external.index.col_status') ?></th>
                        <th><?= _e('cmdb.external.index.col_name_system') ?></th>
                        <th><?= _e('cmdb.external.index.col_endpoint') ?></th>
                        <th><?= _e('cmdb.external.index.col_mode') ?></th>
                        <th><?= _e('cmdb.external.index.col_interval') ?></th>
                        <th><?= _e('cmdb.external.index.col_last_sync') ?></th>
                        <th class="text-right"><?= _e('cmdb.common.label_actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($connectors)): ?>
                        <tr>
                            <td colspan="7" class="empty-cell">
                                <?= _e('cmdb.external.index.empty') ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($connectors as $c): ?>
                            <tr>
                                <td>
                                    <?php if ($c->isActive): ?>
                                        <span class="badge badge-success"><?= _e('cmdb.external.index.status_active') ?></span>
                                    <?php else: ?>
                                        <span class="badge badge-neutral"><?= _e('cmdb.external.index.status_paused') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?= e($c->name) ?></strong>
                                    <div class="text-muted adm-int-subtext">
                                        <?= e($c->provider->label()) ?>
                                    </div>
                                </td>
                                <td>
                                    <code class="adm-int-code-chip text-mono"><?= e($c->apiUrl) ?></code>
                                </td>
                                <td>
                                    <?= e($c->syncMode->label()) ?>
                                </td>
                                <td class="text-mono">
                                    <?= _e('cmdb.external.index.interval_minutes', ['minutes' => (int) $c->syncIntervalMinutes]) ?>
                                </td>
                                <td>
                                    <?php if ($c->lastSyncRunAt): ?>
                                        <span class="text-mono"><?= e(format_datetime($c->lastSyncRunAt)) ?></span>
                                        <?php if ($c->lastSyncStatus === 'success'): ?>
                                            <span class="is-block text-success adm-int-subtext"><?= _e('cmdb.external.index.sync_success') ?></span>
                                        <?php elseif ($c->lastSyncStatus === 'failed'): ?>
                                            <span class="is-block text-danger adm-int-subtext" title="<?= e((string) ($c->lastErrorMessage ?? '')) ?>">
                                                <?= _e('cmdb.external.index.sync_failed') ?>
                                            </span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted"><?= _e('cmdb.external.index.sync_never') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-right">
                                    <div class="action-group">
                                        <?php if ($canSync): ?>
                                            <form method="post" action="/admin/cmdb/external/<?= (int) $c->id ?>/sync-now" class="inline-form">
                                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                <button type="submit" class="btn btn-secondary btn-sm" title="<?= _e('cmdb.external.index.btn_sync_title') ?>">
                                                    <?= svg_icon('refresh-cw') ?> <?= _e('cmdb.external.index.btn_sync') ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if ($canManage): ?>
                                            <a href="/admin/cmdb/external/<?= (int) $c->id ?>/edit" class="btn btn-outline btn-sm" title="<?= _e('cmdb.common.btn_edit') ?>">
                                                <?= svg_icon('edit') ?>
                                            </a>
                                            <form method="post" action="/admin/cmdb/external/<?= (int) $c->id ?>/toggle" class="inline-form">
                                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                <button type="submit" class="btn btn-outline btn-sm" title="<?= $c->isActive ? _e('cmdb.external.index.btn_pause_title') : _e('cmdb.external.index.btn_activate_title') ?>">
                                                    <?= svg_icon($c->isActive ? 'pause' : 'play') ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
    $paginationItemCount = count($connectors);
    require __DIR__ . '/../../partials/pagination.php';
    ?>
</div>
