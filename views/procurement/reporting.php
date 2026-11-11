<?php
/**
 * @var \App\DTOs\Procurement\ProcurementKpiSummaryDto $summary
 * @var \App\DTOs\Procurement\ProcurementReportingFilterDto $filter
 * @var list<\App\Models\AppProcurementBlueprint> $blueprints
 * @var list<\App\Models\ServiceCenter> $serviceCenters
 */

$exportQuery = http_build_query([
    'date_from'          => $filter->dateFrom?->format('Y-m-d') ?? '',
    'date_to'            => $filter->dateTo?->format('Y-m-d') ?? '',
    'service_center_id'  => $filter->serviceCenterId ?? '',
    'blueprint_id'       => $filter->blueprintId ?? '',
    'status'             => $filter->status ?? '',
]);
?>
<div class="mb-4 flex-between">
    <div>
        <h1 class="h2 mb-1">SLA- &amp; Prozessmanagement-Reporting</h1>
        <p class="text-muted mb-0">
            Kennzahlen, Durchlaufzeiten und Engpass-Analysen für Anwendungsbeschaffungen und Freigabe-Gates.
        </p>
    </div>
    <div class="d-flex gap-2">
        <a href="/app-procurement" class="btn btn-outline btn-sm">
            <?= svg_icon('arrow-left') ?> Zurück zu Vorgängen
        </a>
        <a href="/app-procurement/reporting/export?<?= e($exportQuery) ?>" class="btn btn-primary btn-sm">
            <?= svg_icon('download') ?> CSV-Export herunterladen
        </a>
    </div>
</div>

<!-- Filter-Bar -->
<div class="card p-3 mb-4">
    <form method="GET" action="/app-procurement/reporting" class="row g-2 align-items-end">
        <div class="col-md-2">
            <label class="form-label small text-muted mb-1">Von Datum</label>
            <input type="date" name="date_from" class="form-control form-control-sm" value="<?= e($filter->dateFrom?->format('Y-m-d') ?? '') ?>">
        </div>
        <div class="col-md-2">
            <label class="form-label small text-muted mb-1">Bis Datum</label>
            <input type="date" name="date_to" class="form-control form-control-sm" value="<?= e($filter->dateTo?->format('Y-m-d') ?? '') ?>">
        </div>
        <div class="col-md-3">
            <label class="form-label small text-muted mb-1">Prozess-Blueprint</label>
            <select name="blueprint_id" class="form-select form-select-sm">
                <option value="">Alle Blueprints</option>
                <?php foreach ($blueprints as $bp): ?>
                    <option value="<?= e((string) $bp->id) ?>" <?= $filter->blueprintId === $bp->id ? 'selected' : '' ?>>
                        <?= e($bp->name) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small text-muted mb-1">Federführendes Service-Center</label>
            <select name="service_center_id" class="form-select form-select-sm">
                <option value="">Alle Service-Center</option>
                <?php foreach ($serviceCenters as $sc): ?>
                    <option value="<?= e((string) $sc->id) ?>" <?= $filter->serviceCenterId === $sc->id ? 'selected' : '' ?>>
                        <?= e($sc->name) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm w-100">
                <?= svg_icon('filter') ?> Filtern
            </button>
            <a href="/app-procurement/reporting" class="btn btn-outline btn-sm">
                <?= svg_icon('rotate-ccw') ?>
            </a>
        </div>
    </form>
</div>

<!-- KPI-Übersichtskarten -->
<div class="grid-stats mb-4">
    <div class="card stat-card">
        <div class="stat-label">Beschaffungsvorgänge gesamt</div>
        <div class="stat-value"><?= e((string) $summary->totalRequests) ?></div>
        <div class="text-muted small mt-1">
            <span class="text-success font-semibold"><?= e((string) $summary->activeRequests) ?></span> aktiv &bull;
            <span class="text-neutral font-semibold"><?= e((string) $summary->completedRequests) ?></span> abgeschlossen
        </div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">SLA-Einhaltungsquote</div>
        <div class="stat-value <?= $summary->overallComplianceRate >= 85 ? 'text-success' : ($summary->overallComplianceRate >= 70 ? 'text-warning' : 'text-danger') ?>">
            <?= e(number_format($summary->overallComplianceRate, 1, ',', '.')) ?>%
        </div>
        <div class="text-muted small mt-1">
            <?php if ($summary->breachedRequests > 0): ?>
                <span class="text-danger font-semibold"><?= e((string) $summary->breachedRequests) ?></span> Vorgänge überzogen
            <?php else: ?>
                <span class="text-success">Alle Vorgänge im Zeitplan</span>
            <?php endif; ?>
        </div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">&Oslash; Netto-Bearbeitungszeit</div>
        <div class="stat-value"><?= e(number_format($summary->avgCompletionWorkdays, 1, ',', '.')) ?> <span class="text-sm text-muted">Tage</span></div>
        <div class="text-muted small mt-1">Reine Werktage innerhalb der Geschäftszeiten</div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">&Oslash; Wartezeit auf Antragsteller</div>
        <div class="stat-value text-info"><?= e(number_format($summary->avgApplicantWaitWorkdays, 1, ',', '.')) ?> <span class="text-sm text-muted">Tage</span></div>
        <div class="text-muted small mt-1">Rückfragen &amp; Zuarbeiten (SLA ruhte)</div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">3-Jahres-TCO (Portfolio)</div>
        <div class="stat-value text-primary"><?= e(number_format($summary->totalThreeYearTco, 2, ',', '.')) ?> <span class="text-sm text-muted">&euro;</span></div>
        <div class="text-muted small mt-1">Laufende Kosten p. a.: <?= e(number_format($summary->totalAnnualCost, 2, ',', '.')) ?> &euro;</div>
    </div>
</div>

<div class="grid-2 gap-4 mb-4">
    <!-- Blueprint Performance Tabelle -->
    <div class="card p-0">
        <div class="card-header p-3 border-bottom">
            <h3 class="h4 mb-0"><?= svg_icon('layers') ?> SLA-Compliance nach Blueprint</h3>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Blueprint</th>
                        <th class="text-center">Gesamt</th>
                        <th class="text-center">Eingehalten</th>
                        <th class="text-center">Fristbruch</th>
                        <th class="text-end">Quote</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($summary->blueprintMetrics)): ?>
                        <tr><td colspan="5" class="text-center text-muted p-4">Keine Daten für den gewählten Filterzeitraum.</td></tr>
                    <?php else: ?>
                        <?php foreach ($summary->blueprintMetrics as $bm): ?>
                            <tr>
                                <td class="font-semibold"><?= e($bm['blueprint_name']) ?></td>
                                <td class="text-center"><?= e((string) $bm['total']) ?></td>
                                <td class="text-center text-success"><?= e((string) $bm['compliant']) ?></td>
                                <td class="text-center <?= $bm['breached'] > 0 ? 'text-danger font-semibold' : 'text-muted' ?>"><?= e((string) $bm['breached']) ?></td>
                                <td class="text-end font-semibold <?= $bm['compliance_rate'] >= 85 ? 'text-success' : ($bm['compliance_rate'] >= 70 ? 'text-warning' : 'text-danger') ?>">
                                    <?= e(number_format($bm['compliance_rate'], 1, ',', '.')) ?>%
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Bottleneck Heatmap Tabelle -->
    <div class="card p-0">
        <div class="card-header p-3 border-bottom">
            <h3 class="h4 mb-0"><?= svg_icon('activity') ?> Prüfschritt-Engpässe (Bottlenecks)</h3>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Prüf-Gate</th>
                        <th>Zuständig</th>
                        <th class="text-center">Prüfungen</th>
                        <th class="text-center">Überfällig</th>
                        <th class="text-end">&Oslash; Bearbeitung</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($summary->gateBottlenecks)): ?>
                        <tr><td colspan="5" class="text-center text-muted p-4">Keine Gate-Daten vorhanden.</td></tr>
                    <?php else: ?>
                        <?php foreach ($summary->gateBottlenecks as $gb): ?>
                            <tr>
                                <td class="font-semibold"><?= e($gb['gate_title']) ?></td>
                                <td><span class="badge badge-neutral"><?= e($gb['assignee_value']) ?></span></td>
                                <td class="text-center"><?= e((string) $gb['total_evaluations']) ?></td>
                                <td class="text-center <?= $gb['overdue_count'] > 0 ? 'text-danger font-semibold' : 'text-muted' ?>">
                                    <?= e((string) $gb['overdue_count']) ?>
                                    <?php if ($gb['overdue_rate'] > 0): ?>
                                        <span class="text-xs text-muted">(<?= e(number_format($gb['overdue_rate'], 0)) ?>%)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end"><?= e(number_format($gb['avg_net_days'], 1, ',', '.')) ?> Tage</td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Finanz- & Budget-Übersicht (3J-TCO) -->
<div class="grid-2 gap-4 mb-4">
    <!-- TCO nach Betriebsmodell -->
    <div class="card p-0">
        <div class="card-header p-3 border-bottom">
            <h3 class="h4 mb-0"><?= svg_icon('pie-chart') ?> 3J-TCO nach Betriebsmodell</h3>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Betriebsmodell</th>
                        <th class="text-end">3J-TCO (&euro;)</th>
                        <th class="text-end">Anteil</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($summary->tcoByDeploymentModel)): ?>
                        <tr><td colspan="3" class="text-center text-muted p-3">Keine Kostendaten vorhanden</td></tr>
                    <?php else: ?>
                        <?php foreach ($summary->tcoByDeploymentModel as $modelName => $amount): ?>
                            <tr>
                                <td class="font-semibold"><?= e($modelName) ?></td>
                                <td class="text-end font-semibold"><?= number_format($amount, 2, ',', '.') ?> &euro;</td>
                                <td class="text-end text-muted">
                                    <?= $summary->totalThreeYearTco > 0 ? round(($amount / $summary->totalThreeYearTco) * 100, 1) : 0 ?>%
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- TCO nach Service-Center -->
    <div class="card p-0">
        <div class="card-header p-3 border-bottom">
            <h3 class="h4 mb-0"><?= svg_icon('map-pin') ?> 3J-TCO nach Service-Center</h3>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Service-Center</th>
                        <th class="text-end">3J-TCO (&euro;)</th>
                        <th class="text-end">Anteil</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($summary->tcoByServiceCenter)): ?>
                        <tr><td colspan="3" class="text-center text-muted p-3">Keine Kostendaten vorhanden</td></tr>
                    <?php else: ?>
                        <?php foreach ($summary->tcoByServiceCenter as $scName => $amount): ?>
                            <tr>
                                <td class="font-semibold"><?= e($scName) ?></td>
                                <td class="text-end font-semibold"><?= number_format($amount, 2, ',', '.') ?> &euro;</td>
                                <td class="text-end text-muted">
                                    <?= $summary->totalThreeYearTco > 0 ? round(($amount / $summary->totalThreeYearTco) * 100, 1) : 0 ?>%
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Aktuell überfällige Beschaffungsanträge -->
<div class="card p-0">
    <div class="card-header p-3 border-bottom flex-between">
        <h3 class="h4 mb-0 text-danger"><?= svg_icon('alert-triangle') ?> Aktuell überfällige Vorgänge (SLA Breached)</h3>
        <span class="badge badge-error"><?= e((string) count($summary->recentOverdueRequests)) ?> Vorgänge</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Antrag</th>
                    <th>Anwendung</th>
                    <th>Blueprint</th>
                    <th>Service-Center</th>
                    <th>Fristablauf (SLA Due)</th>
                    <th>Wartezeit Antragsteller</th>
                    <th>Aktion</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($summary->recentOverdueRequests)): ?>
                    <tr><td colspan="7" class="text-center text-muted p-4">Aktuell sind keine offenen Beschaffungsvorgänge im SLA-Verzug.</td></tr>
                <?php else: ?>
                    <?php foreach ($summary->recentOverdueRequests as $or): ?>
                        <tr>
                            <td>
                                <a href="/app-procurement/<?= e((string) $or['id']) ?>" class="font-semibold">
                                    <?= e($or['request_number']) ?>
                                </a>
                                <div class="text-muted small"><?= e($or['title']) ?></div>
                            </td>
                            <td><?= e($or['application_name']) ?></td>
                            <td><span class="badge badge-outline"><?= e($or['blueprint_name'] ?? '–') ?></span></td>
                            <td><?= e($or['service_center_name'] ?? '–') ?></td>
                            <td class="text-danger font-semibold">
                                <?= !empty($or['sla_due_at']) ? e((new \DateTimeImmutable($or['sla_due_at']))->format('d.m.Y H:i')) : '–' ?>
                            </td>
                            <td>
                                <?= e((string) round(((int) ($or['total_applicant_wait_minutes'] ?? 0)) / (8 * 60), 1)) ?> Tage
                            </td>
                            <td>
                                <a href="/app-procurement/<?= e((string) $or['id']) ?>" class="btn btn-outline btn-xs">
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
