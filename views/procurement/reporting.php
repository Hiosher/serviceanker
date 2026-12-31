<?php
declare(strict_types=1);
/**
 * @var \App\DTOs\Procurement\ProcurementKpiSummaryDto $summary
 * @var \App\DTOs\Procurement\ProcurementReportingFilterDto $filter
 * @var list<\App\Models\AppProcurementBlueprint> $blueprints
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 */

$exportQuery = http_build_query([
    'date_from'         => $filter->dateFrom?->format('Y-m-d') ?? '',
    'date_to'           => $filter->dateTo?->format('Y-m-d') ?? '',
    'service_center_id' => $filter->serviceCenterId ?? '',
    'blueprint_id'      => $filter->blueprintId ?? '',
    'status'            => $filter->status ?? '',
]);

$drilldownQuery = http_build_query(array_filter([
    'date_from'         => $filter->dateFrom?->format('Y-m-d') ?? '',
    'date_to'           => $filter->dateTo?->format('Y-m-d') ?? '',
    'service_center_id' => $filter->serviceCenterId !== null ? (string) $filter->serviceCenterId : '',
], static fn(string $val): bool => $val !== ''));
$drilldownSuffix = $drilldownQuery !== '' ? ('?' . $drilldownQuery) : '';

$formatUtcStringDateTime = static function (mixed $raw): string {
    if ($raw instanceof \DateTimeImmutable) {
        return format_datetime($raw);
    }
    $str = trim((string) ($raw ?? ''));
    if ($str === '') {
        return '–';
    }
    try {
        return format_datetime(new \DateTimeImmutable($str, new \DateTimeZone('UTC')));
    } catch (\Throwable) {
        return $str;
    }
};
?>
<?php
$hasActiveFilters = $filter->dateFrom !== null
    || $filter->dateTo !== null
    || $filter->blueprintId !== null
    || $filter->serviceCenterId !== null;
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="/app-procurement" class="btn btn-outline btn-sm">
            <?= svg_icon('arrow-left') ?> <?= _e('procurement.common.back_to_overview') ?>
        </a>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/app-procurement/reporting/export?<?= e($exportQuery) ?>" class="btn btn-outline btn-sm">
            <?= svg_icon('download') ?> <?= _e('procurement.reporting.btn_export_csv') ?>
        </a>
    </div>
</div>

<!-- Einheitliche Such- & Filterleiste -->
<div class="card filter-card mb-lg" data-fs-filter-target="reporting-overdue">
    <form method="get" action="/app-procurement/reporting" class="filter-bar">
        <?php if (isset($overduePagination) && $overduePagination instanceof \App\DTOs\PaginationDto && $overduePagination->shouldPersistPerPageInForm()): ?>
            <input type="hidden" name="overdue_per_page" value="<?= (int) $overduePagination->perPage ?>">
        <?php endif; ?>
        <div class="form-group filter-field">
            <label for="rep_date_from"><?= _e('procurement.reporting.filter_from') ?></label>
            <input type="date" id="rep_date_from" name="date_from" class="form-control form-control-sm" value="<?= e($filter->dateFrom?->format('Y-m-d') ?? '') ?>">
        </div>

        <div class="form-group filter-field">
            <label for="rep_date_to"><?= _e('procurement.reporting.filter_to') ?></label>
            <input type="date" id="rep_date_to" name="date_to" class="form-control form-control-sm" value="<?= e($filter->dateTo?->format('Y-m-d') ?? '') ?>">
        </div>

        <div class="form-group filter-field">
            <label for="rep_blueprint"><?= _e('procurement.reporting.filter_blueprint') ?></label>
            <select id="rep_blueprint" name="blueprint_id" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('procurement.common.all_blueprints') ?></option>
                <?php foreach ($blueprints as $bp): ?>
                    <option value="<?= e((string) $bp->id) ?>" <?= $filter->blueprintId === $bp->id ? 'selected' : '' ?>>
                        <?= e($bp->name) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="rep_sc"><?= _e('procurement.reporting.filter_service_center') ?></label>
            <select id="rep_sc" name="service_center_id" class="form-control form-control-sm" data-submit-on-change="true">
                <option value=""><?= _e('procurement.common.all_service_centers') ?></option>
                <?php foreach ($serviceCenters as $sc): ?>
                    <option value="<?= e((string) $sc->id) ?>" <?= $filter->serviceCenterId === $sc->id ? 'selected' : '' ?>>
                        <?= e($sc->name) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm">
                <?= svg_icon('search') ?> <?= _e('procurement.common.filter') ?>
            </button>
            <?php if ($hasActiveFilters): ?>
                <a href="/app-procurement/reporting" class="btn btn-outline btn-sm"><?= _e('procurement.common.reset') ?></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Kennzahlen-Karten -->
<div class="grid-stats mb-lg">
    <div class="card stat-card">
        <div class="stat-label"><?= _e('procurement.reporting.kpi_total_requests') ?></div>
        <div class="stat-value"><?= e((string) $summary->totalRequests) ?></div>
        <div class="text-muted text-sm mt-xs">
            <span class="text-success"><?= e((string) $summary->activeRequests) ?></span> <?= _e('procurement.reporting.kpi_active_label') ?> ·
            <span><?= e((string) $summary->completedRequests) ?></span> <?= _e('procurement.reporting.kpi_completed_label') ?>
        </div>
    </div>
    <div class="card stat-card">
        <div class="stat-label"><?= _e('procurement.reporting.kpi_compliance_rate') ?></div>
        <div class="stat-value <?= $summary->overallComplianceRate >= 85 ? 'text-success' : ($summary->overallComplianceRate >= 70 ? 'text-warning' : 'text-danger') ?>">
            <?= e(format_number($summary->overallComplianceRate, 1)) ?> %
        </div>
        <div class="text-muted text-sm mt-xs">
            <?php if ($summary->breachedRequests > 0): ?>
                <span class="text-danger"><?= e((string) $summary->breachedRequests) ?></span> <?= _e('procurement.reporting.kpi_breached_suffix', ['count' => $summary->breachedRequests]) ?>
            <?php else: ?>
                <span class="text-success"><?= _e('procurement.reporting.kpi_all_on_track') ?></span>
            <?php endif; ?>
        </div>
    </div>
    <div class="card stat-card">
        <div class="stat-label"><?= _e('procurement.reporting.kpi_avg_cycle_time') ?></div>
        <div class="stat-value"><?= e(format_number($summary->avgCompletionWorkdays, 1)) ?> <span class="text-sm text-muted"><?= _e('procurement.common.days_unit') ?></span></div>
        <div class="text-muted text-sm mt-xs"><?= _e('procurement.reporting.kpi_avg_cycle_hint') ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label"><?= _e('procurement.reporting.kpi_avg_wait_time') ?></div>
        <div class="stat-value text-primary"><?= e(format_number($summary->avgApplicantWaitWorkdays, 1)) ?> <span class="text-sm text-muted"><?= _e('procurement.common.days_unit') ?></span></div>
        <div class="text-muted text-sm mt-xs"><?= _e('procurement.reporting.kpi_avg_wait_hint') ?></div>
    </div>
</div>

<!-- Aktuell überfällige Beschaffungsanträge -->
<?php $overdueItems = isset($overdueRequests) && is_array($overdueRequests) ? $overdueRequests : $summary->recentOverdueRequests; ?>
<div id="reporting-overdue" class="card mb-lg" data-table-fullscreen-card="true" data-fs-key="reporting-overdue">
    <div class="card-header">
        <h2 class="mb-none text-danger inline-cluster gap-xs">
            <?= svg_icon('alert-triangle') ?>
            <span><?= _e('procurement.reporting.overdue_heading') ?></span>
        </h2>
        <span class="badge badge-danger"><?= _e('procurement.reporting.requests_count_badge', ['count' => count($summary->recentOverdueRequests)]) ?></span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('procurement.reporting.col_request') ?></th>
                    <th><?= _e('procurement.reporting.col_application') ?></th>
                    <th><?= _e('procurement.reporting.col_blueprint') ?></th>
                    <th><?= _e('procurement.reporting.col_service_center') ?></th>
                    <th><?= _e('procurement.reporting.col_due_at') ?></th>
                    <th class="text-right"><?= _e('procurement.reporting.col_applicant_wait') ?></th>
                    <th class="text-right"><?= _e('procurement.reporting.col_action') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($overdueItems)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted"><?= _e('procurement.reporting.overdue_empty') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($overdueItems as $or): ?>
                        <tr>
                            <td>
                                <a href="/app-procurement/<?= e((string) $or['id']) ?>">
                                    <code><?= e((string) $or['request_number']) ?></code>
                                </a>
                                <div class="text-muted text-sm"><?= e((string) $or['title']) ?></div>
                            </td>
                            <td><strong><?= e((string) $or['application_name']) ?></strong></td>
                            <td><span class="badge badge-neutral"><?= e((string) ($or['blueprint_name'] ?? '–')) ?></span></td>
                            <td><?= e((string) ($or['service_center_name'] ?? '–')) ?></td>
                            <td class="text-danger text-mono">
                                <?= e($formatUtcStringDateTime($or['sla_due_at'] ?? null)) ?>
                            </td>
                            <td class="text-right">
                                <?= _e('procurement.common.days_value', ['days' => format_number(round(((int) ($or['total_applicant_wait_minutes'] ?? 0)) / (8 * 60), 1), 1)]) ?>
                            </td>
                            <td class="text-right">
                                <a href="/app-procurement/<?= e((string) $or['id']) ?>" class="btn btn-outline btn-sm">
                                    <?= _e('procurement.common.open') ?> <?= svg_icon('chevron-right') ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    $pagination = $overduePagination ?? null;
    $paginationItemCount = count($overdueItems);
    require __DIR__ . '/../partials/pagination.php';
    ?>
</div>

<div class="grid-two-col mb-lg">
    <!-- Frist-Einhaltung nach Prozessvorlage -->
    <div class="card" data-table-fullscreen-card="true" data-fs-key="procurement_reporting_blueprints">
        <div class="card-header">
            <h2 class="mb-none inline-cluster gap-xs">
                <?= svg_icon('layers') ?>
                <span><?= _e('procurement.reporting.blueprints_heading') ?></span>
            </h2>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th><?= _e('procurement.reporting.col_blueprint') ?></th>
                        <th class="text-right"><?= _e('procurement.reporting.col_total') ?></th>
                        <th class="text-right"><?= _e('procurement.reporting.col_compliant') ?></th>
                        <th class="text-right"><?= _e('procurement.reporting.col_breached') ?></th>
                        <th class="text-right"><?= _e('procurement.reporting.col_rate') ?></th>
                        <th class="text-right"><?= _e('procurement.reporting.col_analysis') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($summary->blueprintMetrics)): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted"><?= _e('procurement.reporting.blueprints_empty') ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($summary->blueprintMetrics as $bm): ?>
                            <?php $bpDetailUrl = '/app-procurement/reporting/blueprint/' . (int) $bm['blueprint_id'] . $drilldownSuffix; ?>
                            <tr>
                                <td>
                                    <a href="<?= e($bpDetailUrl) ?>">
                                        <strong><?= e((string) $bm['blueprint_name']) ?></strong>
                                    </a>
                                </td>
                                <td class="text-right"><?= e((string) $bm['total']) ?></td>
                                <td class="text-right text-success"><?= e((string) $bm['compliant']) ?></td>
                                <td class="text-right <?= $bm['breached'] > 0 ? 'text-danger' : 'text-muted' ?>"><?= e((string) $bm['breached']) ?></td>
                                <td class="text-right <?= $bm['compliance_rate'] >= 85 ? 'text-success' : ($bm['compliance_rate'] >= 70 ? 'text-warning' : 'text-danger') ?>">
                                    <strong><?= e(format_number((float) $bm['compliance_rate'], 1)) ?> %</strong>
                                </td>
                                <td class="text-right">
                                    <a href="<?= e($bpDetailUrl) ?>" class="btn btn-outline btn-sm" title="<?= _e('procurement.reporting.btn_details_title') ?>">
                                        <?= _e('procurement.reporting.btn_details') ?> <?= svg_icon('chevron-right') ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        $tableFooterTotal = count($summary->blueprintMetrics);
        $tableFooterKey = 'procurement_reporting_blueprints';
        require __DIR__ . '/../partials/table_footer.php';
        ?>
    </div>

    <!-- Engpässe nach Prüfschritt -->
    <?php
    $activeBottlenecks = array_values(array_filter(
        $summary->gateBottlenecks,
        static fn(array $gb): bool => (int) ($gb['overdue_count'] ?? 0) > 0
    ));
    ?>
    <div class="card" data-table-fullscreen-card="true" data-fs-key="procurement_reporting_bottlenecks">
        <div class="card-header">
            <h2 class="mb-none inline-cluster gap-xs">
                <?= svg_icon('activity') ?>
                <span><?= _e('procurement.reporting.bottlenecks_heading') ?></span>
            </h2>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th><?= _e('procurement.reporting.col_gate') ?></th>
                        <th class="text-right"><?= _e('procurement.reporting.col_evaluations') ?></th>
                        <th class="text-right"><?= _e('procurement.reporting.col_overdue') ?></th>
                        <th class="text-right"><?= _e('procurement.reporting.col_avg_duration') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($activeBottlenecks)): ?>
                        <tr>
                            <td colspan="4" class="text-center text-muted"><?= _e('procurement.reporting.bottlenecks_empty') ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($activeBottlenecks as $gb): ?>
                            <tr>
                                <td><strong><?= e((string) $gb['gate_title']) ?></strong></td>
                                <td class="text-right"><?= e((string) $gb['total_evaluations']) ?></td>
                                <td class="text-right text-danger">
                                    <?= e((string) $gb['overdue_count']) ?>
                                    <?php if ($gb['overdue_rate'] > 0): ?>
                                        <span class="text-sm text-muted">(<?= e(format_number((float) $gb['overdue_rate'], 0)) ?> %)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-right"><?= _e('procurement.common.days_value', ['days' => format_number((float) $gb['avg_net_days'], 1)]) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        $tableFooterTotal = count($activeBottlenecks);
        $tableFooterKey = 'procurement_reporting_bottlenecks';
        require __DIR__ . '/../partials/table_footer.php';
        ?>
    </div>
</div>
