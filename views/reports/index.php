<?php
declare(strict_types=1);

/**
 * @var \App\DTOs\KpiDashboardDto $kpis
 * @var list<\App\Enums\ReportType> $reportTypes
 * @var list<\App\Enums\ExportFormat> $formats
 */
?>
<div class="card mb-lg">
    <div class="card-header flex-between flex-end">
        <button type="button" class="btn btn-primary btn-sm" data-modal-open="modal-export">
            <?= svg_icon('download') ?> <?= _e('reports.index.export_button') ?>
        </button>
    </div>
</div>

<!-- KPI-Karten -->
<div class="grid-stats mb-lg">
    <div class="card stat-card">
        <div class="stat-label"><?= _e('reports.index.sla_compliance_label') ?></div>
        <div class="stat-value text-success"><?= e(format_number((float) $kpis->slaComplianceRatePercent, 1)) ?>%</div>
        <div class="stat-meta"><?= _e('reports.index.sla_compliance_meta') ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label"><?= _e('reports.index.mttr_label') ?></div>
        <div class="stat-value"><?= _e('reports.index.mttr_hours', ['hours' => format_number((float) $kpis->mttrHours, 1)]) ?></div>
        <div class="stat-meta"><?= _e('reports.index.mttr_minutes_meta', ['minutes' => format_number((int) $kpis->mttrMinutes)]) ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label"><?= _e('reports.index.fcr_label') ?></div>
        <div class="stat-value text-info"><?= e(format_number((float) $kpis->firstContactResolutionRatePercent, 1)) ?>%</div>
        <div class="stat-meta"><?= _e('reports.index.fcr_meta') ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label"><?= _e('reports.index.open_tickets_label') ?></div>
        <div class="stat-value text-warning"><?= e(format_number((int) $kpis->totalOpenBacklog)) ?></div>
        <div class="stat-meta"><?= _e('reports.index.open_tickets_meta') ?></div>
    </div>
    <div class="card stat-card">
        <div class="stat-label"><?= _e('reports.index.sla_exempt_label') ?></div>
        <div class="stat-value text-muted"><?= e(format_number((int) $kpis->slaExemptTickets)) ?> <span class="text-sm">(<?= e(format_number((float) $kpis->slaExemptPercentage, 1)) ?>%)</span></div>
        <div class="stat-meta"><?= _e('reports.index.sla_exempt_meta') ?></div>
    </div>
</div>

<div class="grid-two-col mb-lg">
    <!-- Tickets nach Priorität -->
    <div class="card" data-table-fullscreen-card="true" data-fs-key="reports_backlog_priority">
        <div class="card-header">
            <h3><?= _e('reports.index.backlog_by_priority_heading') ?></h3>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th><?= _e('reports.index.th_priority') ?></th>
                        <th class="text-right"><?= _e('reports.index.th_open_tickets') ?></th>
                        <th><?= _e('reports.index.th_status') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><span class="badge badge-danger"><?= _e('reports.index.priority_p1') ?></span></td>
                        <td class="text-bold text-right"><?= e(format_number((int) ($kpis->backlogByPriority['p1_critical'] ?? 0))) ?></td>
                        <td><?= ($kpis->backlogByPriority['p1_critical'] ?? 0) > 0 ? svg_icon('critical', ['class' => 'icon text-danger']) . ' ' . _e('reports.index.p1_escalation_active') : _e('reports.index.p1_no_critical') ?></td>
                    </tr>
                    <tr>
                        <td><span class="badge badge-warning"><?= _e('reports.index.priority_p2') ?></span></td>
                        <td class="text-bold text-right"><?= e(format_number((int) ($kpis->backlogByPriority['p2_high'] ?? 0))) ?></td>
                        <td><?= _e('reports.index.p2_monitor_sla') ?></td>
                    </tr>
                    <tr>
                        <td><span class="badge badge-info"><?= _e('reports.index.priority_p3') ?></span></td>
                        <td class="text-bold text-right"><?= e(format_number((int) ($kpis->backlogByPriority['p3_medium'] ?? 0))) ?></td>
                        <td><?= _e('reports.index.p3_standard') ?></td>
                    </tr>
                    <tr>
                        <td><span class="badge badge-neutral"><?= _e('reports.index.priority_p4') ?></span></td>
                        <td class="text-bold text-right"><?= e(format_number((int) ($kpis->backlogByPriority['p4_low'] ?? 0))) ?></td>
                        <td><?= _e('reports.index.p4_low') ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <?php
        $tableFooterTotal = 4;
        $tableFooterKey = 'reports_backlog_priority';
        require __DIR__ . '/../partials/table_footer.php';
        ?>
    </div>

    <!-- Ticket-Volumen nach Typ -->
    <div class="card" data-table-fullscreen-card="true" data-fs-key="reports_volume_type">
        <div class="card-header">
            <h3><?= _e('reports.index.volume_by_type_heading') ?></h3>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-none">
                <thead>
                    <tr>
                        <th><?= _e('reports.index.th_type') ?></th>
                        <th class="text-right"><?= _e('reports.index.th_total') ?></th>
                        <th class="text-right"><?= _e('reports.index.th_share') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                        $sum = array_sum($kpis->volumeByType);
                    ?>
                    <?php foreach ($kpis->volumeByType as $type => $count): ?>
                        <tr>
                            <td class="text-bold">
                                <?php
                                    $typeLabel = match ($type) {
                                        'incident' => __('reports.index.type_incident'),
                                        'service_request' => __('reports.index.type_service_request'),
                                        'change' => __('reports.index.type_change'),
                                        default => ucfirst(str_replace('_', ' ', (string) $type)),
                                    };
                                    echo e($typeLabel);
                                ?>
                            </td>
                            <td class="text-right"><?= e(format_number((int) $count)) ?></td>
                            <td class="text-right"><?= $sum > 0 ? e(format_number(round(($count / $sum) * 100, 1), 1)) : e(format_number(0, 0)) ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
        $tableFooterTotal = count($kpis->volumeByType);
        $tableFooterKey = 'reports_volume_type';
        require __DIR__ . '/../partials/table_footer.php';
        ?>
    </div>
</div>

<!-- Modal: Export konfigurieren -->
<div id="modal-export" class="modal kb-modal-overlay" data-modal-overlay>
    <div class="kb-modal-dialog">
        <div class="flex-between mb-md">
            <h3 class="mb-none"><?= _e('reports.index.export_modal_title') ?></h3>
            <button type="button" class="btn btn-ghost btn-sm" data-modal-close="modal-export" aria-label="<?= _e('reports.index.export_modal_close') ?>"><?= svg_icon('x') ?></button>
        </div>
        <form method="get" action="/reports/export" class="form-stack">
            <div class="form-group">
                <label for="type"><?= _e('reports.index.field_report_type') ?></label>
                <select id="type" name="type" class="form-control" required>
                    <?php foreach ($reportTypes as $rt): ?>
                        <option value="<?= e($rt->value) ?>"><?= e($rt->label()) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="format"><?= _e('reports.index.field_format') ?></label>
                <select id="format" name="format" class="form-control" required>
                    <option value="csv"><?= _e('reports.index.format_csv') ?></option>
                    <option value="pdf"><?= _e('reports.index.format_pdf') ?></option>
                </select>
            </div>

            <div class="grid-two-col">
                <div class="form-group">
                    <label for="start_date"><?= _e('reports.index.field_start_date') ?></label>
                    <input type="date" id="start_date" name="start_date" class="form-control">
                </div>
                <div class="form-group">
                    <label for="end_date"><?= _e('reports.index.field_end_date') ?></label>
                    <input type="date" id="end_date" name="end_date" class="form-control">
                </div>
            </div>

            <div class="form-actions">
                <button type="button" class="btn btn-outline" data-modal-close="modal-export"><?= _e('reports.index.btn_cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= _e('reports.index.btn_export') ?></button>
            </div>
        </form>
    </div>
</div>
