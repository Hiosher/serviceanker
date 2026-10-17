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
            <h2>📊 Enterprise Reporting &amp; ITIL KPI-Dashboard</h2>
            <p class="text-muted">Echtzeit-Kennzahlen zu Lösungszeiten (MTTR), First Contact Resolution Rate, Netto-SLA-Erfüllungsgrad und Backlog-Entwicklung.</p>
        </div>
        <button type="button" class="btn btn-primary btn-sm" onclick="document.getElementById('modal-export').style.display='block'">
            📥 Bericht exportieren (CSV / Druck-PDF)
        </button>
    </div>
</div>

<!-- KPI-Karten -->
<div class="grid-stats mb-lg">
    <div class="card stat-card">
        <div class="stat-label">Netto-SLA-Erfüllungsgrad</div>
        <div class="stat-value text-success"><?= e($kpis->slaComplianceRatePercent) ?>%</div>
        <div class="stat-meta">Eingehaltene Service Level Agreements</div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Mittlere Lösungszeit (MTTR)</div>
        <div class="stat-value"><?= e($kpis->mttrHours) ?> Std.</div>
        <div class="stat-meta"><?= e($kpis->mttrMinutes) ?> Netto-Geschäftsminuten (exkl. SLA-Pausen)</div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">First Contact Resolution (FCR)</div>
        <div class="stat-value text-info"><?= e($kpis->firstContactResolutionRatePercent) ?>%</div>
        <div class="stat-meta">Sofortlösung beim Erstkontakt (&le; 1 Antwort)</div>
    </div>
    <div class="card stat-card">
        <div class="stat-label">Offener Backlog</div>
        <div class="stat-value text-warning"><?= e($kpis->totalOpenBacklog) ?></div>
        <div class="stat-meta">Tickets in Bearbeitung / Warten</div>
    </div>
</div>

<div class="grid-two-col mb-4">
    <!-- Backlog nach Priorität -->
    <div class="card">
        <div class="card-header">
            <h3>Offener Backlog nach Priorität</h3>
        </div>
        <div class="card-body">
            <table class="table">
                <thead>
                    <tr><th>Prioritätsstufe</th><th>Anzahl offener Tickets</th><th>Status</th></tr>
                </thead>
                <tbody>
                    <tr>
                        <td><span class="badge badge-danger">P1 – Kritisch</span></td>
                        <td class="fw-bold"><?= e($kpis->backlogByPriority['p1_critical'] ?? 0) ?></td>
                        <td><?= ($kpis->backlogByPriority['p1_critical'] ?? 0) > 0 ? '🚨 Sofortige Eskalation aktiv' : 'Keine kritischen Incidents' ?></td>
                    </tr>
                    <tr>
                        <td><span class="badge badge-warning">P2 – Hoch</span></td>
                        <td class="fw-bold"><?= e($kpis->backlogByPriority['p2_high'] ?? 0) ?></td>
                        <td>Gefährdete SLA-Ziele überwachen</td>
                    </tr>
                    <tr>
                        <td><span class="badge badge-info">P3 – Mittel</span></td>
                        <td class="fw-bold"><?= e($kpis->backlogByPriority['p3_medium'] ?? 0) ?></td>
                        <td>Standard-Queue</td>
                    </tr>
                    <tr>
                        <td><span class="badge badge-neutral">P4 – Niedrig</span></td>
                        <td class="fw-bold"><?= e($kpis->backlogByPriority['p4_low'] ?? 0) ?></td>
                        <td>Geringe Dringlichkeit</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Ticket-Volumen nach Typ -->
    <div class="card">
        <div class="card-header">
            <h3>Historisches Gesamtvolumen nach ITIL-Prozess</h3>
        </div>
        <div class="card-body">
            <table class="table">
                <thead>
                    <tr><th>Prozesstyp</th><th>Gesamt erfasst</th><th>Anteil</th></tr>
                </thead>
                <tbody>
                    <?php
                        $sum = array_sum($kpis->volumeByType);
                    ?>
                    <?php foreach ($kpis->volumeByType as $type => $count): ?>
                        <tr>
                            <td class="fw-bold"><?= e(strtoupper(str_replace('_', ' ', $type))) ?></td>
                            <td><?= e($count) ?></td>
                            <td><?= $sum > 0 ? round(($count / $sum) * 100, 1) : 0 ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal: Export konfigurieren -->
<div id="modal-export" class="modal" style="display:none; position:fixed; z-index:1000; left:0; top:0; width:100%; height:100%; overflow:auto; background-color:rgba(0,0,0,0.5);">
    <div class="modal-dialog" style="max-width:550px; margin:80px auto; background:#fff; padding:24px; border-radius:8px;">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h3>Bericht / Nachweis exportieren</h3>
            <button type="button" class="btn btn-link" onclick="document.getElementById('modal-export').style.display='none'">✕</button>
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
                    <option value="csv">CSV (Excel-kompatibel mit UTF-8 BOM)</option>
                    <option value="pdf">Druckfähiges HTML / Revisions-PDF</option>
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

            <div class="d-flex justify-content-end gap-2 mt-4">
                <button type="button" class="btn btn-outline" onclick="document.getElementById('modal-export').style.display='none'">Abbrechen</button>
                <button type="submit" class="btn btn-primary">Export generieren &amp; herunterladen</button>
            </div>
        </form>
    </div>
</div>
