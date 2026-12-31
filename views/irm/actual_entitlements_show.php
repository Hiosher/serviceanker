<?php
declare(strict_types=1);

/**
 * @var \App\Models\IrmTargetSystemSnapshot $snapshot
 * @var list<\App\Models\IrmTargetSystemSnapshotItem> $items
 */
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/irm/actual-entitlements" class="btn btn-sm btn-outline">
            <?= svg_icon('arrow-left') ?> <?= _e('irm.actual_show.btn_back') ?>
        </a>
    </div>
    <div class="page-toolbar-right action-group">
        <span class="text-muted"><?= _e('irm.actual_show.snapshot_date_label') ?> <strong><?= e($snapshot->snapshotDate) ?></strong></span>
        <?php if (!is_revisor() && (\App\Core\Session::hasPermission('irm.certification.review') || \App\Core\Session::hasPermission('irm.admin'))): ?>
            <a href="/irm/certification?ci_id=<?= (int) $snapshot->ciId ?>&amp;snapshot_id=<?= (int) $snapshot->id ?>&amp;type=soll_ist" class="btn btn-sm btn-primary">
                <?= svg_icon('check-circle') ?> <?= _e('irm.actual_show.btn_start_recert') ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="card mb-lg">
    <div class="card-body">
        <div class="irm-snapshot-meta">
            <div class="text-muted">
                <?= _e('irm.actual_show.meta_ci') ?> <strong><?= e($snapshot->ciName) ?></strong> &bull;
                <?= _e('irm.actual_show.meta_filename') ?> <code class="text-mono"><?= e($snapshot->filename) ?></code> &bull;
                <?= _e('irm.actual_show.meta_imported_at', ['datetime' => format_datetime($snapshot->createdAt)]) ?>
            </div>
            <div class="irm-snapshot-kpis">
                <div>
                    <div class="irm-snapshot-kpi-val"><?= (int) (isset($totalItems) ? $totalItems : count($items)) ?></div>
                    <small class="text-muted"><?= _e('irm.actual_show.kpi_rows') ?></small>
                </div>
                <div>
                    <div class="irm-snapshot-kpi-val text-success"><?= (int) $snapshot->matchedUsersCount ?></div>
                    <small class="text-muted"><?= _e('irm.actual_show.kpi_matched') ?></small>
                </div>
                <div>
                    <div class="irm-snapshot-kpi-val <?= $snapshot->unmatchedUsersCount > 0 ? 'text-danger' : 'text-muted' ?>"><?= (int) $snapshot->unmatchedUsersCount ?></div>
                    <small class="text-muted"><?= _e('irm.actual_show.kpi_orphans') ?></small>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card" data-table-fullscreen-card="true" data-fs-key="<?= e(isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->fullscreenKey() : 'irm_snapshot_items') ?>">
    <div class="card-header">
        <h2><?= _e('irm.actual_show.list_heading', ['count' => isset($totalItems) ? (int) $totalItems : count($items)]) ?></h2>
    </div>

    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('irm.actual_show.col_raw_user') ?></th>
                    <th><?= _e('irm.actual_show.col_matched_user') ?></th>
                    <th><?= _e('irm.actual_show.col_raw_entitlement') ?></th>
                    <th><?= _e('irm.actual_show.col_matched_entitlement') ?></th>
                    <th><?= _e('irm.actual_show.col_account_status') ?></th>
                    <th><?= _e('irm.common.col_valid_until') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($items)): ?>
                    <tr>
                        <td colspan="6" class="empty-cell"><?= _e('irm.actual_show.empty') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($items as $item): ?>
                        <tr class="<?= $item->matchedUserId === null ? 'irm-row-danger' : '' ?>">
                            <td>
                                <code class="text-mono"><?= e($item->rawUserIdentifier) ?></code>
                                <?php if ($item->rawAccountName): ?>
                                    <div class="text-muted irm-subtext"><?= e($item->rawAccountName) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($item->matchedUserId !== null): ?>
                                    <strong class="text-success"><?= e($item->matchedUserName) ?></strong>
                                    <div class="text-muted irm-subtext"><?= e($item->matchedUserEmail) ?></div>
                                <?php else: ?>
                                    <span class="badge badge-danger"><?= _e('irm.actual_show.badge_orphan_account') ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <code class="text-mono"><?= e($item->rawEntitlementIdentifier) ?></code>
                            </td>
                            <td>
                                <?php if ($item->matchedEntitlementId !== null): ?>
                                    <strong><?= e($item->matchedEntitlementName) ?></strong>
                                <?php else: ?>
                                    <span class="badge badge-warning"><?= _e('irm.actual_show.badge_unmapped_entitlement') ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($item->rawAccountStatus ?? '–') ?></td>
                            <td><?= e($item->rawValidUntil ?? __('irm.common.unlimited')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    $paginationItemCount = count($items);
    require __DIR__ . '/../partials/pagination.php';
    ?>
</div>
