<?php
declare(strict_types=1);
/**
 * @var \App\DTOs\Procurement\ProcurementBlueprintDetailReportDto $detail
 * @var \App\DTOs\Procurement\ProcurementReportingFilterDto $filter
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 */

$backQuery = http_build_query(array_filter([
    'date_from'         => $filter->dateFrom?->format('Y-m-d') ?? '',
    'date_to'           => $filter->dateTo?->format('Y-m-d') ?? '',
    'service_center_id' => $filter->serviceCenterId !== null ? (string) $filter->serviceCenterId : '',
], static fn(string $val): bool => $val !== ''));
$backUrl = '/app-procurement/reporting' . ($backQuery !== '' ? ('?' . $backQuery) : '');

$exportQuery = http_build_query([
    'date_from'         => $filter->dateFrom?->format('Y-m-d') ?? '',
    'date_to'           => $filter->dateTo?->format('Y-m-d') ?? '',
    'service_center_id' => $filter->serviceCenterId ?? '',
    'blueprint_id'      => $detail->blueprintId,
]);
?>
<?php
$hasActiveFilters = $filter->dateFrom !== null
    || $filter->dateTo !== null
    || $filter->serviceCenterId !== null;
?>
<div class="page-toolbar">
    <div class="page-toolbar-left">
        <a href="<?= e($backUrl) ?>" class="btn btn-outline btn-sm">
            <?= svg_icon('arrow-left') ?> <?= _e('procurement.reporting_blueprint.btn_back_reporting') ?>
        </a>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/app-procurement/reporting/export?<?= e($exportQuery) ?>" class="btn btn-outline btn-sm">
            <?= svg_icon('download') ?> <?= _e('procurement.reporting_blueprint.btn_export_csv') ?>
        </a>
    </div>
</div>

<!-- Einheitliche Such- & Filterleiste -->
<div class="card filter-card mb-lg">
    <form method="get" action="/app-procurement/reporting/blueprint/<?= e((string) $detail->blueprintId) ?>" class="filter-bar">
        <?php if (isset($pagination) && $pagination instanceof \App\DTOs\PaginationDto && $pagination->shouldPersistPerPageInForm()): ?>
            <input type="hidden" name="per_page" value="<?= (int) $pagination->perPage ?>">
        <?php endif; ?>
        <div class="form-group filter-field">
            <label for="bp_rep_date_from"><?= _e('procurement.reporting.filter_from') ?></label>
            <input type="date" id="bp_rep_date_from" name="date_from" class="form-control form-control-sm" value="<?= e($filter->dateFrom?->format('Y-m-d') ?? '') ?>">
        </div>

        <div class="form-group filter-field">
            <label for="bp_rep_date_to"><?= _e('procurement.reporting.filter_to') ?></label>
            <input type="date" id="bp_rep_date_to" name="date_to" class="form-control form-control-sm" value="<?= e($filter->dateTo?->format('Y-m-d') ?? '') ?>">
        </div>

        <div class="form-group filter-field">
            <label for="bp_rep_sc"><?= _e('procurement.reporting.filter_service_center') ?></label>
            <select id="bp_rep_sc" name="service_center_id" class="form-control form-control-sm" data-submit-on-change="true">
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
                <a href="/app-procurement/reporting/blueprint/<?= e((string) $detail->blueprintId) ?>" class="btn btn-outline btn-sm"><?= _e('procurement.common.reset') ?></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Chronologische Prüfschritt-Analyse -->
<?php $gateRows = isset($gateAnalysis) && is_array($gateAnalysis) ? $gateAnalysis : $detail->gateAnalysis; ?>
<div class="card mb-lg<?= table_viewport_class($pagination ?? null) ?>"<?= table_viewport_attrs($pagination ?? null) ?>>
    <div class="card-header">
        <h2 class="mb-none inline-cluster gap-xs">
            <?= svg_icon('layers') ?>
            <span><?= _e('procurement.reporting_blueprint.heading', ['name' => $detail->blueprintName]) ?></span>
        </h2>
        <div class="inline-cluster gap-sm">
            <span class="badge badge-neutral"><?= _e('procurement.reporting.requests_count_badge', ['count' => $detail->totalRequests]) ?></span>
            <?php if ($detail->targetCompletionDays !== null): ?>
                <span class="badge badge-info"><?= _e('procurement.reporting_blueprint.target_total_badge', ['days' => $detail->targetCompletionDays]) ?></span>
            <?php endif; ?>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-none">
            <thead>
                <tr>
                    <th><?= _e('procurement.reporting_blueprint.col_stage') ?></th>
                    <th><?= _e('procurement.reporting_blueprint.col_gate') ?></th>
                    <th class="text-right"><?= _e('procurement.reporting_blueprint.col_target') ?></th>
                    <th class="text-right"><?= _e('procurement.reporting_blueprint.col_evaluations') ?></th>
                    <th class="text-right"><?= _e('procurement.reporting_blueprint.col_compliant') ?></th>
                    <th class="text-right"><?= _e('procurement.reporting_blueprint.col_overdue') ?></th>
                    <th class="text-right"><?= _e('procurement.reporting_blueprint.col_rate') ?></th>
                    <th class="text-right"><?= _e('procurement.reporting_blueprint.col_avg_actual') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($gateRows)): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted"><?= _e('procurement.reporting_blueprint.empty') ?></td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($gateRows as $ga): ?>
                        <?php
                        $evals = (int) $ga['total_evaluations'];
                        $overdue = (int) $ga['overdue_count'];
                        $compliant = (int) $ga['compliant_count'];
                        $compRate = (float) $ga['compliance_rate'];
                        $avgNet = (float) $ga['avg_net_days'];
                        $targetDays = $ga['target_days'];
                        $isDurationExceeded = $evals > 0 && $targetDays !== null && $avgNet > (float) $targetDays;
                        ?>
                        <tr>
                            <td>
                                <span class="badge badge-neutral"><?= e((string) $ga['stage_title']) ?></span>
                            </td>
                            <td>
                                <strong><?= e((string) $ga['gate_title']) ?></strong>
                                <?php if (!empty($ga['is_adhoc'])): ?>
                                    <span class="badge badge-warning"><?= _e('procurement.common.adhoc_badge') ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right text-muted">
                                <?= $targetDays !== null ? _e('procurement.common.days_value', ['days' => format_number((float) $targetDays, 1)]) : '–' ?>
                            </td>
                            <td class="text-right">
                                <?= e((string) $evals) ?>
                            </td>
                            <td class="text-right <?= $evals > 0 ? 'text-success' : 'text-muted' ?>">
                                <?= $evals > 0 ? e((string) $compliant) : '–' ?>
                            </td>
                            <td class="text-right <?= $overdue > 0 ? 'text-danger' : 'text-muted' ?>">
                                <?php if ($evals === 0): ?>
                                    –
                                <?php else: ?>
                                    <?= e((string) $overdue) ?>
                                    <?php if ($overdue > 0): ?>
                                        <span class="text-sm text-muted">(<?= e(format_number((float) $ga['overdue_rate'], 0)) ?> %)</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-right <?= $evals === 0 ? 'text-muted' : ($compRate >= 85 ? 'text-success' : ($compRate >= 70 ? 'text-warning' : 'text-danger')) ?>">
                                <?php if ($evals === 0): ?>
                                    <span class="text-muted"><?= _e('procurement.reporting_blueprint.no_evaluations') ?></span>
                                <?php else: ?>
                                    <strong><?= e(format_number($compRate, 1)) ?> %</strong>
                                <?php endif; ?>
                            </td>
                            <td class="text-right <?= $isDurationExceeded ? 'text-danger' : '' ?>">
                                <?php if ($evals === 0): ?>
                                    <span class="text-muted">–</span>
                                <?php else: ?>
                                    <strong><?= _e('procurement.common.days_value', ['days' => format_number($avgNet, 1)]) ?></strong>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    $paginationItemCount = count($gateRows);
    require __DIR__ . '/../partials/pagination.php';
    ?>
</div>
