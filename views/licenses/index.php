<?php
declare(strict_types=1);
/**
 * @var list<\App\Models\SoftwareLicense> $licenses
 * @var array{
 *     totalLicenses: int,
 *     totalAllocatedSeats: int,
 *     totalAssignedSeats: int,
 *     totalOverbookedLicenses: int,
 *     complianceRate: float,
 *     underlicensedPools: list<\App\Models\SoftwareLicense>
 * } $overview
 * @var string $searchQuery
 */
$complianceRate = (float) $overview['complianceRate'];
$complianceRateFormatted = format_number($complianceRate, floor($complianceRate) === $complianceRate ? 0 : 1);
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <span class="badge badge-neutral"><?= _e('cmdb.licenses.index.count_badge', ['count' => isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto ? $pagination->totalItems : count($licenses)]) ?></span>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/contracts" class="btn btn-outline btn-sm">
            <?= svg_icon('file-text') ?> <?= _e('cmdb.licenses.index.btn_contracts') ?>
        </a>
        <?php if (\App\Core\Session::hasPermission('license.manage')): ?>
            <a href="/licenses/create" class="btn btn-primary btn-sm">
                <?= svg_icon('plus') ?> <?= _e('cmdb.licenses.index.btn_new_pool') ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="sam-kpi-grid">
    <div class="card stat-card">
        <div class="stat-label"><?= _e('cmdb.licenses.index.kpi_pools_label') ?></div>
        <div class="stat-value"><?= (int) $overview['totalLicenses'] ?></div>
        <div class="stat-meta"><?= _e('cmdb.licenses.index.kpi_pools_meta', ['seats' => (int) $overview['totalAllocatedSeats']]) ?></div>
    </div>

    <div class="card stat-card">
        <div class="stat-label"><?= _e('cmdb.licenses.index.kpi_assigned_label') ?></div>
        <div class="stat-value"><?= (int) $overview['totalAssignedSeats'] ?></div>
        <div class="stat-meta"><?= _e('cmdb.licenses.index.kpi_assigned_meta') ?></div>
    </div>

    <div class="card stat-card">
        <div class="stat-label"><?= _e('cmdb.licenses.index.kpi_compliance_label') ?></div>
        <div class="stat-value <?= $complianceRate < 100 ? 'text-warning' : 'text-success' ?>">
            <?= e($complianceRateFormatted) ?>%
        </div>
        <div class="stat-meta"><?= _e('cmdb.licenses.index.kpi_compliance_meta') ?></div>
    </div>

    <div class="card stat-card <?= $overview['totalOverbookedLicenses'] > 0 ? 'kpi-accent-danger' : '' ?>">
        <div class="stat-label"><?= _e('cmdb.licenses.index.kpi_overbooked_label') ?></div>
        <div class="stat-value <?= $overview['totalOverbookedLicenses'] > 0 ? 'text-danger' : 'text-success' ?>">
            <?= (int) $overview['totalOverbookedLicenses'] ?>
        </div>
        <div class="stat-meta">
            <?= $overview['totalOverbookedLicenses'] > 0 ? _e('cmdb.licenses.index.kpi_overbooked_risk') : _e('cmdb.licenses.index.kpi_overbooked_ok') ?>
        </div>
    </div>
</div>

<?php if (!empty($overview['underlicensedPools'])): ?>
    <div class="alert alert-error mb-lg" role="alert">
        <strong><?= _e('cmdb.licenses.index.alert_underlicensed_title') ?></strong>
        <?= _e('cmdb.licenses.index.alert_underlicensed_pre') ?>
        <strong>
            <?= implode(', ', array_map(static fn($p): string => e($p->name) . ' (' . (int) $p->assignedCount . '/' . (int) $p->totalQuantity . ')', $overview['underlicensedPools'])) ?>
        </strong>.
        <?= _e('cmdb.licenses.index.alert_underlicensed_post') ?>
    </div>
<?php endif; ?>

<div class="card filter-card mb-lg">
    <form method="get" action="/licenses" class="filter-bar">
        <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
            <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
        <?php endif; ?>
        <div class="form-group filter-field-search">
            <label for="filter-q"><?= _e('cmdb.common.label_search') ?></label>
            <input type="text" id="filter-q" name="q" class="form-control form-control-sm" placeholder="<?= _e('cmdb.licenses.index.filter_search_ph') ?>" value="<?= e($searchQuery) ?>">
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm"><?= svg_icon('search') ?> <?= _e('cmdb.common.btn_filter') ?></button>
            <?php if ($searchQuery !== ''): ?>
                <a href="/licenses" class="btn btn-outline btn-sm"><?= _e('cmdb.common.btn_reset') ?></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('cmdb.licenses.index.col_name') ?></th>
                    <th><?= _e('cmdb.licenses.index.col_publisher') ?></th>
                    <th><?= _e('cmdb.licenses.index.col_model') ?></th>
                    <th><?= _e('cmdb.licenses.index.col_contract') ?></th>
                    <th><?= _e('cmdb.licenses.index.col_term') ?></th>
                    <th><?= _e('cmdb.licenses.index.col_quantities') ?></th>
                    <th><?= _e('cmdb.licenses.index.col_utilization') ?></th>
                    <th><?= _e('cmdb.licenses.index.col_compliance') ?></th>
                    <th class="text-right"><?= _e('cmdb.common.label_actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($licenses)): ?>
                    <tr>
                        <td colspan="9" class="empty-cell"><?= _e('cmdb.licenses.index.empty') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($licenses as $license): ?>
                        <?php
                        $pct = (int) min(100, $license->getUtilizationPercentage());
                        $fillClass = $license->isOverbooked()
                            ? 'utilization-fill-danger'
                            : ($license->getUtilizationPercentage() >= 90 ? 'utilization-fill-warning' : '');
                        ?>
                        <tr>
                            <td>
                                <a href="/licenses/<?= (int) $license->id ?>" class="text-bold">
                                    <?= e($license->name) ?>
                                </a>
                            </td>
                            <td><?= e($license->publisher) ?></td>
                            <td><?= e($license->licenseModel->label()) ?></td>
                            <td>
                                <?php if ($license->contractId): ?>
                                    <a href="/contracts/<?= (int) $license->contractId ?>" class="text-mono">
                                        <?= e($license->contractNumber ?? __('cmdb.common.contract_short_fallback', ['id' => (int) $license->contractId])) ?>
                                    </a>
                                <?php else: ?>
                                    <span class="text-muted">–</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($license->expiryDate): ?>
                                    <?= e(format_date($license->expiryDate)) ?>
                                <?php else: ?>
                                    <span class="text-muted"><?= _e('cmdb.common.label_unlimited') ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong><?= (int) $license->totalQuantity ?></strong> /
                                <span><?= (int) $license->assignedCount ?></span> /
                                <span class="<?= $license->getAvailableQuantity() < 0 ? 'text-danger text-bold' : '' ?>">
                                    <?= (int) $license->getAvailableQuantity() ?>
                                </span>
                            </td>
                            <td>
                                <div class="utilization-wrap">
                                    <div class="utilization-bar">
                                        <div class="utilization-fill <?= $fillClass ?>" style="width: <?= $pct ?>%;"></div>
                                    </div>
                                    <span class="text-mono"><?= (int) $license->getUtilizationPercentage() ?>%</span>
                                </div>
                            </td>
                            <td>
                                <?php if ($license->isExpired()): ?>
                                    <span class="badge badge-danger"><?= _e('cmdb.licenses.index.status_expired') ?></span>
                                <?php elseif ($license->isOverbooked()): ?>
                                    <span class="badge badge-danger"><?= _e('cmdb.licenses.index.status_underlicensed') ?></span>
                                <?php elseif ($license->assignedCount === $license->totalQuantity): ?>
                                    <span class="badge badge-warning"><?= _e('cmdb.licenses.index.status_exhausted') ?></span>
                                <?php elseif ($license->isExpiringSoon(30) || $license->getUtilizationPercentage() >= 90.0): ?>
                                    <span class="badge badge-warning"><?= _e('cmdb.licenses.index.status_warning') ?></span>
                                <?php else: ?>
                                    <span class="badge badge-success"><?= _e('cmdb.licenses.index.status_compliant') ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <a href="/licenses/<?= (int) $license->id ?>" class="btn btn-outline btn-xs"><?= _e('cmdb.common.btn_details') ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php $paginationItemCount = count($licenses); require dirname(__DIR__) . '/partials/pagination.php'; ?>
</div>
