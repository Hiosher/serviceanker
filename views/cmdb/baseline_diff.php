<?php
declare(strict_types=1);
/**
 * @var string $pageTitle
 * @var array<string, mixed> $diffResult
 * @var \App\Models\CiBaseline $baseline
 * @var int|null $compareBaselineId
 * @var list<\App\Models\CiBaseline> $allBaselines
 */
$summary = $diffResult['summary'];
$diffs = $diffResult['differences'];
$isLive = (bool) $diffResult['is_live_compare'];
$baseB = $diffResult['baseline_b'];
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <span class="badge badge-neutral text-mono"><?= e($baseline->baselineNumber) ?></span>
        <div class="action-group">
            <a href="/cmdb/baselines/<?= (int) $baseline->id ?>" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('cmdb.baseline_diff.btn_back') ?></a>
            <form method="get" action="/cmdb/baselines/<?= (int) $baseline->id ?>/diff" class="action-group">
                <select name="compare_with" class="form-control form-control-sm" data-submit-on-change="true">
                    <option value=""><?= _e('cmdb.baseline_diff.compare_live_option') ?></option>
                    <?php foreach ($allBaselines as $ob): ?>
                        <?php if ($ob->id !== $baseline->id): ?>
                            <option value="<?= (int) $ob->id ?>" <?= $compareBaselineId === $ob->id ? 'selected' : '' ?>>
                                <?= _e('cmdb.baseline_diff.compare_other_option', ['number' => $ob->baselineNumber, 'name' => $ob->name]) ?>
                            </option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>
    </div>

    <div class="card-body">
        <div class="text-muted">
            <?php if ($isLive): ?>
                <?= _e('cmdb.baseline_diff.desc_live_prefix', ['datetime' => format_datetime($baseline->createdAt)]) ?> <strong><?= _e('cmdb.baseline_diff.desc_live_strong') ?></strong><?= _e('cmdb.baseline_diff.desc_live_suffix') ?>
            <?php else: ?>
                <?= _e('cmdb.baseline_diff.desc_between_prefix') ?> <strong><?= e($baseline->baselineNumber) ?></strong> <?= _e('cmdb.baseline_diff.desc_between_and') ?> <strong><?= e((string) ($baseB->baselineNumber ?? '')) ?> (<?= e((string) ($baseB->name ?? '')) ?>)</strong><?= _e('cmdb.baseline_diff.desc_between_suffix') ?>
            <?php endif; ?>
        </div>

        <div class="cmdb-kpi-grid">
            <div class="cmdb-kpi-box">
                <small class="text-muted"><?= _e('cmdb.baseline_diff.kpi_checked') ?></small>
                <div class="cmdb-kpi-value"><?= (int) $summary['total_items'] ?></div>
            </div>
            <div class="cmdb-kpi-box">
                <small class="text-success"><?= _e('cmdb.baseline_diff.kpi_identical') ?></small>
                <div class="cmdb-kpi-value text-success"><?= (int) $summary['identical_items'] ?></div>
            </div>
            <div class="cmdb-kpi-box">
                <small class="text-warning"><?= _e('cmdb.baseline_diff.kpi_modified') ?></small>
                <div class="cmdb-kpi-value text-warning"><?= (int) $summary['modified_items'] ?></div>
            </div>
            <div class="cmdb-kpi-box">
                <small class="text-danger"><?= _e('cmdb.baseline_diff.kpi_missing') ?></small>
                <div class="cmdb-kpi-value text-danger"><?= (int) $summary['missing_items'] ?></div>
            </div>
        </div>
    </div>
</div>

<div class="card" data-table-fullscreen-card="true" data-fs-key="cmdb_baseline_diff">
    <div class="card-header">
        <h3><?= _e('cmdb.baseline_diff.details_heading', ['count' => count($diffs)]) ?></h3>
    </div>

    <?php if (empty($diffs)): ?>
        <div class="card-body text-center text-success">
            <strong><?= _e('cmdb.baseline_diff.no_diffs_title') ?></strong> <?= _e('cmdb.baseline_diff.no_diffs_desc') ?>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th><?= _e('cmdb.baseline_diff.col_ci') ?></th>
                        <th><?= _e('cmdb.baseline_diff.col_status') ?></th>
                        <th><?= _e('cmdb.baseline_diff.col_differences') ?></th>
                        <th class="text-right"><?= _e('cmdb.common.label_actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($diffs as $diff): ?>
                        <tr>
                            <td>
                                <a href="/cmdb/<?= (int) $diff['ci_id'] ?>" class="text-mono text-bold">
                                    <?= e((string) $diff['ci_number']) ?>
                                </a>
                                <div><?= e((string) $diff['ci_name']) ?></div>
                            </td>
                            <td>
                                <?php if ($diff['status'] === 'modified'): ?>
                                    <span class="badge badge-warning"><?= _e('cmdb.baseline_diff.status_modified') ?></span>
                                <?php elseif ($diff['status'] === 'missing'): ?>
                                    <span class="badge badge-danger"><?= _e('cmdb.baseline_diff.status_missing') ?></span>
                                <?php elseif ($diff['status'] === 'missing_in_target'): ?>
                                    <span class="badge badge-danger"><?= _e('cmdb.baseline_diff.status_missing_in_target') ?></span>
                                <?php elseif ($diff['status'] === 'added'): ?>
                                    <span class="badge badge-info"><?= _e('cmdb.baseline_diff.status_added') ?></span>
                                <?php else: ?>
                                    <span class="badge badge-neutral"><?= e((string) $diff['status']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (is_array($diff['changes']) && !empty($diff['changes'])): ?>
                                    <table class="table table-sm table-bordered mb-none">
                                        <thead>
                                            <tr>
                                                <th><?= _e('cmdb.baseline_diff.inner_col_field') ?></th>
                                                <th><?= _e('cmdb.baseline_diff.inner_col_target', ['number' => $baseline->baselineNumber]) ?></th>
                                                <th><?= $isLive ? _e('cmdb.baseline_diff.inner_col_live') : _e('cmdb.baseline_diff.inner_col_compare') ?></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($diff['changes'] as $ch): ?>
                                                <?php if (is_array($ch)): ?>
                                                    <?php
                                                    $baseVal = (string) ($ch['baseline_value'] ?? '');
                                                    $currVal = (string) ($ch['current_value'] ?? '');
                                                    ?>
                                                    <tr>
                                                        <td><code><?= e((string) $ch['field']) ?></code></td>
                                                        <td class="text-success"><strong><?= e($baseVal !== '' ? $baseVal : __('cmdb.common.empty_value')) ?></strong></td>
                                                        <td class="text-danger"><strong><?= e($currVal !== '' ? $currVal : __('cmdb.common.empty_value')) ?></strong></td>
                                                    </tr>
                                                <?php else: ?>
                                                    <tr>
                                                        <td colspan="3"><?= e((string) $ch) ?></td>
                                                    </tr>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                <?php endif; ?>
                            </td>
                            <td class="text-right cell-nowrap">
                                <?php if (\App\Core\Session::hasPermission('cmdb.topology_view')): ?>
                                    <a href="/cmdb/<?= (int) $diff['ci_id'] ?>/topology" class="btn btn-outline btn-xs"><?= _e('cmdb.common.btn_topology') ?></a>
                                <?php endif; ?>
                                <a href="/cmdb/<?= (int) $diff['ci_id'] ?>" class="btn btn-outline btn-xs"><?= _e('cmdb.common.btn_open') ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
        $tableFooterTotal = count($diffs);
        $tableFooterKey = 'cmdb_baseline_diff';
        require __DIR__ . '/../partials/table_footer.php';
        ?>
    <?php endif; ?>
</div>
