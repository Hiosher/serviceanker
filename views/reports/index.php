<?php
/**
 * @var \App\DTOs\KpiDashboardDto $kpis
 * @var list<\App\Enums\ReportType> $reportTypes
 * @var list<\App\Enums\ExportFormat> $formats
 */
?>
<div class="card mb-lg">
    <div class="card-header flex-between">
        <div>
            <h2>Kennzahlen &amp; Berichte</h2>
        </div>
        <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-export">
            <?= svg_icon('download') ?> Bericht exportieren
        </button>
    </div>
</div>

<!-- KPI-Karten -->
<div class="grid-stats mb-lg">
    <div class="card stat-card">
        <div class="stat-label">Fristen-Erfüllung (SLA)</div>
        <div class="stat-value text-success"><?= e($kpis->slaComplianceRatePercent) ?>%</div>
        <div class="stat-meta">Eingehaltene Fristen</div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Mittlere Lösungszeit</div>
        <div class="stat-value"><?= e($kpis->mttrHours) ?> Std.</div>
        <div class="stat-meta"><?= e($kpis->mttrMinutes) ?> Arbeitsminuten</div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Sofortlösungsquote</div>
        <div class="stat-value text-info"><?= e($kpis->firstContactResolutionRatePercent) ?>%</div>
        <div class="stat-meta">Sofort gelöst (&le; 1 Antwort)</div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Offene Tickets</div>
        <div class="stat-value text-warning"><?= e($kpis->totalOpenBacklog) ?></div>
        <div class="stat-meta">In Bearbeitung oder wartend</div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Fristfreie Vorgänge</div>
        <div class="stat-value text-muted"><?= e($kpis->slaExemptTickets) ?> <span class="small">(<?= e($kpis->slaExemptPercentage) ?>%)</span></div>
        <div class="stat-meta">Ohne Fristen-Überwachung (SLA)</div>
    </div>
</div>

<div class="grid-two-col mb-lg">
    <!-- Tickets nach Priorität -->
    <div class="card">
        <div class="card-header">
            <h3>Offene Tickets nach Priorität</h3>
        </div>
        <div class="card-body">
            <table class="table table-hover">
                <thead>
                    <tr><th>Priorität</th><th class="text-right">Offene Tickets</th><th>Status</th></tr>
                </thead>
                <tbody>
                    <tr>
                        <td><span class="badge badge-danger">P1 – Kritisch</span></td>
                        <td class="fw-bold text-right"><?= e($kpis->backlogByPriority['p1_critical'] ?? 0) ?></td>
                        <td><?= ($kpis->backlogByPriority['p1_critical'] ?? 0) > 0 ? svg_icon('critical', ['class' => 'icon text-danger']) . ' Sofortige Eskalation aktiv' : 'Keine kritischen Störungen' ?></td>
                    </tr>
                    <tr>
                        <td><span class="badge badge-warning">P2 – Hoch</span></td>
                        <td class="fw-bold text-right"><?= e($kpis->backlogByPriority['p2_high'] ?? 0) ?></td>
                        <td>Gefährdete Fristen überwachen</td>
                    </tr>
                    <tr>
                        <td><span class="badge badge-info">P3 – Mittel</span></td>
                        <td class="fw-bold text-right"><?= e($kpis->backlogByPriority['p3_medium'] ?? 0) ?></td>
                        <td>Standard</td>
                    </tr>
                    <tr>
                        <td><span class="badge badge-neutral">P4 – Niedrig</span></td>
                        <td class="fw-bold text-right"><?= e($kpis->backlogByPriority['p4_low'] ?? 0) ?></td>
                        <td>Gering</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Ticket-Volumen nach Typ -->
    <div class="card">
        <div class="card-header">
            <h3>Gesamtvolumen nach Ticket-Art</h3>
        </div>
        <div class="card-body">
            <table class="table table-hover">
                <thead>
                    <tr><th>Art</th><th class="text-right">Gesamt</th><th class="text-right">Anteil</th></tr>
                </thead>
                <tbody>
                    <?php
                        $sum = array_sum($kpis->volumeByType);
                    ?>
                    <?php foreach ($kpis->volumeByType as $type => $count): ?>
                        <tr>
                            <td class="fw-bold">
                                <?php
                                    $typeLabel = match($type) {
                                        'incident' => 'Störung',
                                        'service_request' => 'Anfrage',
                                        'change' => 'Änderung',
                                        default => ucfirst(str_replace('_', ' ', (string) $type)),
                                    };
                                    echo e($typeLabel);
                                ?>
                            </td>
                            <td class="text-right"><?= e($count) ?></td>
                            <td class="text-right"><?= $sum > 0 ? e((string) round(($count / $sum) * 100, 1)) : '0' ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal: Export konfigurieren -->
<div id="modal-export" class="modal kb-modal-overlay" data-modal-overlay>
    <div class="kb-modal-dialog">
        <div class="flex-between mb-md">
            <h3 class="mb-0">Bericht exportieren</h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-export" aria-label="Dialog schließen"><?= svg_icon('x') ?></button>
        </div>
        <form method="get" action="/reports/export" class="form-stack">
            <div class="form-group">
                <label for="type">Berichtstyp *</label>
                <select id="type" name="type" class="form-control" required>
                    <?php foreach ($reportTypes as $rt): ?>
                        <option value="<?= e($rt->value) ?>"><?= e($rt->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="format">Ausgabeformat *</label>
                <select id="format" name="format" class="form-control" required>
                    <option value="csv">CSV</option>
                    <option value="pdf">Druckansicht / PDF</option>
                </select>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="start_date">Von Datum</label>
                    <input type="date" id="start_date" name="start_date" class="form-control">
                </div>
                <div class="form-group">
                    <label for="end_date">Bis Datum</label>
                    <input type="date" id="end_date" name="end_date" class="form-control">
                </div>
            </div>

            <div class="form-actions">
                <button type="button" class="btn btn-outline" data-modal-close="modal-export">Abbrechen</button>
                <button type="submit" class="btn btn-primary">Exportieren</button>
            </div>
        </form>
    </div>
</div>
