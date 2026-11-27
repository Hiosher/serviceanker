<?php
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
            <?= svg_icon('arrow-left') ?> Zurück zur Übersicht
        </a>
    </div>
    <div class="page-toolbar-right action-group">
        <a href="/app-procurement/reporting/export?<?= e($exportQuery) ?>" class="btn btn-outline btn-sm">
            <?= svg_icon('download') ?> CSV-Export herunterladen
        </a>
    </div>
</div>

<!-- Einheitliche Such- & Filterleiste -->
<div class="card filter-card mb-lg">
    <form method="get" action="/app-procurement/reporting" class="filter-bar">
        <div class="form-group filter-field">
            <label for="rep_date_from">Von</label>
            <input type="date" id="rep_date_from" name="date_from" class="form-control form-control-sm" value="<?= e($filter->dateFrom?->format('Y-m-d') ?? '') ?>">
        </div>

        <div class="form-group filter-field">
            <label for="rep_date_to">Bis</label>
            <input type="date" id="rep_date_to" name="date_to" class="form-control form-control-sm" value="<?= e($filter->dateTo?->format('Y-m-d') ?? '') ?>">
        </div>

        <div class="form-group filter-field">
            <label for="rep_blueprint">Prozessvorlage</label>
            <select id="rep_blueprint" name="blueprint_id" class="form-control form-control-sm" data-submit-on-change="true">
                <option value="">– Alle Prozessvorlagen –</option>
                <?php foreach ($blueprints as $bp): ?>
                    <option value="<?= e((string) $bp->id) ?>" <?= $filter->blueprintId === $bp->id ? 'selected' : '' ?>>
                        <?= e($bp->name) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group filter-field">
            <label for="rep_sc">Service-Center</label>
            <select id="rep_sc" name="service_center_id" class="form-control form-control-sm" data-submit-on-change="true">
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
                <a href="/app-procurement/reporting" class="btn btn-outline btn-sm">Zurücksetzen</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Kennzahlen-Karten -->
<div class="grid-stats mb-4">
    <div class="card stat-card">
        <div class="stat-label">Beschaffungsvorgänge gesamt</div>
        <div class="stat-value"><?= e((string) $summary->totalRequests) ?></div>
        <div class="text-muted small mt-1">
            <span class="text-success"><?= e((string) $summary->activeRequests) ?></span> aktiv ·
            <span><?= e((string) $summary->completedRequests) ?></span> abgeschlossen
        </div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Frist-Einhaltungsquote</div>
        <div class="stat-value <?= $summary->overallComplianceRate >= 85 ? 'text-success' : ($summary->overallComplianceRate >= 70 ? 'text-warning' : 'text-danger') ?>">
            <?= e(number_format($summary->overallComplianceRate, 1, ',', '.')) ?> %
        </div>
        <div class="text-muted small mt-1">
            <?php if ($summary->breachedRequests > 0): ?>
                <span class="text-danger"><?= e((string) $summary->breachedRequests) ?></span> Vorgänge überzogen
            <?php else: ?>
                <span class="text-success">Alle Vorgänge im Zeitplan</span>
            <?php endif; ?>
        </div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">&Oslash; Netto-Durchlaufzeit</div>
        <div class="stat-value"><?= e(number_format($summary->avgCompletionWorkdays, 1, ',', '.')) ?> <span class="small text-muted">Tage</span></div>
        <div class="text-muted small mt-1">Werktage (abzgl. Rückfrage-Pausen)</div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">&Oslash; Wartezeit auf Zuarbeit</div>
        <div class="stat-value text-primary"><?= e(number_format($summary->avgApplicantWaitWorkdays, 1, ',', '.')) ?> <span class="small text-muted">Tage</span></div>
        <div class="text-muted small mt-1">Rückfragen &amp; Zuarbeiten (Frist pausiert)</div>
    </div>
</div>

<!-- Aktuell überfällige Beschaffungsanträge -->
<div class="card mb-4">
    <div class="card-header">
        <h2 class="h5 mb-0 text-danger" style="display: flex; align-items: center; gap: 0.4rem;">
            <?= svg_icon('alert-triangle') ?>
            <span>Aktuell überfällige Vorgänge</span>
        </h2>
        <span class="badge badge-danger"><?= e((string) count($summary->recentOverdueRequests)) ?> Vorgänge</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Vorgang</th>
                    <th>Anwendung</th>
                    <th>Prozessvorlage</th>
                    <th>Service-Center</th>
                    <th>Fristablauf</th>
                    <th class="text-right">Wartezeit Zuarbeit</th>
                    <th class="text-right">Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($summary->recentOverdueRequests)): ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted">Aktuell befinden sich keine offenen Beschaffungsvorgänge im Fristverzug.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($summary->recentOverdueRequests as $or): ?>
                        <tr>
                            <td>
                                <a href="/app-procurement/<?= e((string) $or['id']) ?>">
                                    <code><?= e((string) $or['request_number']) ?></code>
                                </a>
                                <div class="text-muted small"><?= e((string) $or['title']) ?></div>
                            </td>
                            <td><strong><?= e((string) $or['application_name']) ?></strong></td>
                            <td><span class="badge badge-neutral"><?= e((string) ($or['blueprint_name'] ?? '–')) ?></span></td>
                            <td><?= e((string) ($or['service_center_name'] ?? '–')) ?></td>
                            <td class="text-danger text-mono">
                                <?= !empty($or['sla_due_at']) ? e((new \DateTimeImmutable((string) $or['sla_due_at']))->format('d.m.Y H:i')) : '–' ?>
                            </td>
                            <td class="text-right">
                                <?= e(number_format(round(((int) ($or['total_applicant_wait_minutes'] ?? 0)) / (8 * 60), 1), 1, ',', '.')) ?> Tage
                            </td>
                            <td class="text-right">
                                <a href="/app-procurement/<?= e((string) $or['id']) ?>" class="btn btn-outline btn-sm">
                                    Öffnen <?= svg_icon('chevron-right') ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="grid-two-col mb-4">
    <!-- Frist-Einhaltung nach Prozessvorlage -->
    <div class="card">
        <div class="card-header">
            <h2 class="h5 mb-0" style="display: flex; align-items: center; gap: 0.4rem;">
                <?= svg_icon('layers') ?>
                <span>Frist-Einhaltung nach Prozessvorlage</span>
            </h2>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Prozessvorlage</th>
                        <th class="text-right">Gesamt</th>
                        <th class="text-right">Eingehalten</th>
                        <th class="text-right">Überschritten</th>
                        <th class="text-right">Quote</th>
                        <th class="text-right">Analyse</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($summary->blueprintMetrics)): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted">Keine Daten für den gewählten Filterzeitraum.</td>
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
                                    <strong><?= e(number_format((float) $bm['compliance_rate'], 1, ',', '.')) ?> %</strong>
                                </td>
                                <td class="text-right">
                                    <a href="<?= e($bpDetailUrl) ?>" class="btn btn-outline btn-sm" title="Chronologische Prüfschritt-Analyse öffnen">
                                        Details <?= svg_icon('chevron-right') ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Engpässe nach Prüfschritt -->
    <?php
    $activeBottlenecks = array_values(array_filter(
        $summary->gateBottlenecks,
        static fn(array $gb): bool => (int) ($gb['overdue_count'] ?? 0) > 0
    ));
    ?>
    <div class="card">
        <div class="card-header">
            <h2 class="h5 mb-0" style="display: flex; align-items: center; gap: 0.4rem;">
                <?= svg_icon('activity') ?>
                <span>Engpässe nach Prüfschritt</span>
            </h2>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Prüfschritt</th>
                        <th class="text-right">Prüfungen</th>
                        <th class="text-right">Überfällig</th>
                        <th class="text-right">&Oslash; Durchlaufzeit</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($activeBottlenecks)): ?>
                        <tr>
                            <td colspan="4" class="text-center text-muted">Aktuell liegen keine Engpässe bei Prüfschritten vor.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($activeBottlenecks as $gb): ?>
                            <tr>
                                <td><strong><?= e((string) $gb['gate_title']) ?></strong></td>
                                <td class="text-right"><?= e((string) $gb['total_evaluations']) ?></td>
                                <td class="text-right text-danger">
                                    <?= e((string) $gb['overdue_count']) ?>
                                    <?php if ($gb['overdue_rate'] > 0): ?>
                                        <span class="small text-muted">(<?= e(number_format((float) $gb['overdue_rate'], 0)) ?> %)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-right"><?= e(number_format((float) $gb['avg_net_days'], 1, ',', '.')) ?> Tage</td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
