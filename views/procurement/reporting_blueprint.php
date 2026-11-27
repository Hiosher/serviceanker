<?php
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
            <?= svg_icon('arrow-left') ?> Zurück zum Gesamt-Reporting
        </a>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/app-procurement/reporting/export?<?= e($exportQuery) ?>" class="btn btn-outline btn-sm">
            <?= svg_icon('download') ?> CSV-Export dieser Vorlage
        </a>
    </div>
</div>

<!-- Einheitliche Such- & Filterleiste -->
<div class="card filter-card mb-lg">
    <form method="get" action="/app-procurement/reporting/blueprint/<?= e((string) $detail->blueprintId) ?>" class="filter-bar">
        <div class="form-group filter-field">
            <label for="bp_rep_date_from">Von</label>
            <input type="date" id="bp_rep_date_from" name="date_from" class="form-control form-control-sm" value="<?= e($filter->dateFrom?->format('Y-m-d') ?? '') ?>">
        </div>

        <div class="form-group filter-field">
            <label for="bp_rep_date_to">Bis</label>
            <input type="date" id="bp_rep_date_to" name="date_to" class="form-control form-control-sm" value="<?= e($filter->dateTo?->format('Y-m-d') ?? '') ?>">
        </div>

        <div class="form-group filter-field">
            <label for="bp_rep_sc">Service-Center</label>
            <select id="bp_rep_sc" name="service_center_id" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="">– Alle Service-Center –</option>
                <?php foreach ($serviceCenters as $sc): ?>
                    <option value="<?= e((string) $sc->id) ?>" <?= $filter->serviceCenterId === $sc->id ? 'selected' : '' ?>>
                        <?= e($sc->name) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-secondary btn-sm">
                <?= svg_icon('search') ?> Filtern
            </button>
            <?php if ($hasActiveFilters): ?>
                <a href="/app-procurement/reporting/blueprint/<?= e((string) $detail->blueprintId) ?>" class="btn btn-outline btn-sm">Zurücksetzen</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Chronologische Prüfschritt-Analyse -->
<div class="card mb-4">
    <div class="card-header">
        <h2 class="h5 mb-0" style="display: flex; align-items: center; gap: 0.4rem;">
            <?= svg_icon('layers') ?>
            <span>Chronologische Prüfschritt-Analyse: <?= e($detail->blueprintName) ?></span>
        </h2>
        <div style="display: flex; align-items: center; gap: 0.5rem;">
            <span class="badge badge-neutral"><?= e((string) $detail->totalRequests) ?> Vorgänge</span>
            <?php if ($detail->targetCompletionDays !== null): ?>
                <span class="badge badge-info">Soll-Gesamtziel: <?= e((string) $detail->targetCompletionDays) ?> Tage</span>
            <?php endif; ?>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Phase</th>
                    <th>Prüfschritt</th>
                    <th class="text-right">Soll-Vorgabe</th>
                    <th class="text-right">Prüfungen</th>
                    <th class="text-right">Eingehalten</th>
                    <th class="text-right">Überfällig</th>
                    <th class="text-right">Quote</th>
                    <th class="text-right">&Oslash; Ist-Durchlaufzeit</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($detail->gateAnalysis)): ?>
                    <tr>
                        <td colspan="8" class="text-center text-muted">Für diese Prozessvorlage sind noch keine Prüfschritte hinterlegt.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($detail->gateAnalysis as $ga): ?>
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
                                    <span class="badge badge-warning">Ad-hoc</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right text-muted">
                                <?= $targetDays !== null ? e(number_format((float) $targetDays, 1, ',', '.')) . ' Tage' : '–' ?>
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
                                        <span class="small text-muted">(<?= e(number_format((float) $ga['overdue_rate'], 0)) ?> %)</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-right <?= $evals === 0 ? 'text-muted' : ($compRate >= 85 ? 'text-success' : ($compRate >= 70 ? 'text-warning' : 'text-danger')) ?>">
                                <?php if ($evals === 0): ?>
                                    <span class="text-muted">Keine Prüfungen</span>
                                <?php else: ?>
                                    <strong><?= e(number_format($compRate, 1, ',', '.')) ?> %</strong>
                                <?php endif; ?>
                            </td>
                            <td class="text-right <?= $isDurationExceeded ? 'text-danger' : '' ?>">
                                <?php if ($evals === 0): ?>
                                    <span class="text-muted">–</span>
                                <?php else: ?>
                                    <strong><?= e(number_format($avgNet, 1, ',', '.')) ?> Tage</strong>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
