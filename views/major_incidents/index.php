<?php
declare(strict_types=1);

/**
 * @var list<\App\Models\MajorIncident> $incidents
 * @var int $totalCount
 * @var array<string, int> $statusCounts
 * @var string $statusFilter
 * @var ?float $avgMttr
 * @var int $currentPage
 * @var int $totalPages
 */
?>

<!-- KPI Tiles -->
<div class="grid-stats mb-lg" style="display:grid;grid-template-columns:repeat(auto-fit, minmax(200px, 1fr));gap:1rem;">
    <div class="card kpi-accent-danger" style="padding:1rem;">
        <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;"><?= _e('problems.major_incidents.index.kpi_active_label') ?></div>
        <div class="kpi-stat-value text-danger">
            <?= e($statusCounts['active'] ?? 0) ?>
        </div>
        <div class="text-muted" style="font-size:0.75rem;"><?= _e('problems.major_incidents.index.kpi_active_meta') ?></div>
    </div>

    <div class="card kpi-accent-warning" style="padding:1rem;">
        <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;"><?= _e('problems.major_incidents.index.kpi_monitoring_label') ?></div>
        <div class="kpi-stat-value text-warning">
            <?= e($statusCounts['monitoring'] ?? 0) ?>
        </div>
        <div class="text-muted" style="font-size:0.75rem;"><?= _e('problems.major_incidents.index.kpi_monitoring_meta') ?></div>
    </div>

    <div class="card kpi-accent-primary" style="padding:1rem;">
        <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;"><?= _e('problems.major_incidents.index.kpi_mitigated_label') ?></div>
        <div class="kpi-stat-value text-primary">
            <?= e($statusCounts['mitigated'] ?? 0) ?>
        </div>
        <div class="text-muted" style="font-size:0.75rem;"><?= _e('problems.major_incidents.index.kpi_mitigated_meta') ?></div>
    </div>

    <div class="card kpi-accent-success" style="padding:1rem;">
        <div class="text-muted" style="font-size:0.8rem;text-transform:uppercase;font-weight:600;"><?= _e('problems.major_incidents.index.kpi_mttr_label') ?></div>
        <div class="kpi-stat-value text-success">
            <?= $avgMttr !== null ? e(format_number($avgMttr, ($avgMttr == floor($avgMttr)) ? 0 : 1)) . ' <span style="font-size:1rem;font-weight:400;">' . _e('problems.major_incidents.common.unit_min') . '</span>' : '–' ?>
        </div>
        <div class="text-muted" style="font-size:0.75rem;"><?= _e('problems.major_incidents.index.kpi_mttr_meta') ?></div>
    </div>
</div>

<!-- Filter Tabs -->
<div class="card mb-lg">
    <div style="padding:0.75rem 1rem;border-bottom:1px solid var(--border-color);display:flex;gap:0.5rem;flex-wrap:wrap;align-items:center;">
        <span style="font-size:0.85rem;font-weight:600;margin-right:0.5rem;"><?= _e('problems.major_incidents.index.filter_label') ?></span>
        <a href="/major-incidents?status=active_only" class="btn btn-sm <?= $statusFilter === 'active_only' ? 'btn-primary' : 'btn-outline' ?>">
            <?= _e('problems.major_incidents.index.filter_active_only', ['count' => ($statusCounts['active'] ?? 0) + ($statusCounts['monitoring'] ?? 0)]) ?>
        </a>
        <a href="/major-incidents?status=active" class="btn btn-sm <?= $statusFilter === 'active' ? 'btn-primary' : 'btn-outline' ?>">
            <?= _e('problems.major_incidents.index.filter_active', ['count' => $statusCounts['active'] ?? 0]) ?>
        </a>
        <a href="/major-incidents?status=monitoring" class="btn btn-sm <?= $statusFilter === 'monitoring' ? 'btn-primary' : 'btn-outline' ?>">
            <?= _e('problems.major_incidents.index.filter_monitoring', ['count' => $statusCounts['monitoring'] ?? 0]) ?>
        </a>
        <a href="/major-incidents?status=mitigated" class="btn btn-sm <?= $statusFilter === 'mitigated' ? 'btn-primary' : 'btn-outline' ?>">
            <?= _e('problems.major_incidents.index.filter_mitigated', ['count' => $statusCounts['mitigated'] ?? 0]) ?>
        </a>
        <a href="/major-incidents?status=resolved" class="btn btn-sm <?= $statusFilter === 'resolved' ? 'btn-primary' : 'btn-outline' ?>">
            <?= _e('problems.major_incidents.index.filter_resolved', ['count' => $statusCounts['resolved'] ?? 0]) ?>
        </a>
        <a href="/major-incidents?status=closed" class="btn btn-sm <?= $statusFilter === 'closed' ? 'btn-primary' : 'btn-outline' ?>">
            <?= _e('problems.major_incidents.index.filter_closed', ['count' => $statusCounts['closed'] ?? 0]) ?>
        </a>
        <a href="/major-incidents?status=all" class="btn btn-sm <?= $statusFilter === 'all' ? 'btn-primary' : 'btn-outline' ?>">
            <?= _e('problems.major_incidents.index.filter_all', ['count' => $statusCounts['total'] ?? 0]) ?>
        </a>
    </div>

    <!-- Incidents Table -->
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th style="width:130px;"><?= _e('problems.major_incidents.index.th_basis_ticket') ?></th>
                    <th><?= _e('problems.major_incidents.index.th_title_impact') ?></th>
                    <th style="width:140px;"><?= _e('problems.major_incidents.index.th_status') ?></th>
                    <th style="width:160px;"><?= _e('problems.major_incidents.index.th_commander') ?></th>
                    <th style="width:150px;"><?= _e('problems.major_incidents.index.th_started_duration') ?></th>
                    <th style="width:150px;"><?= _e('problems.major_incidents.index.th_next_broadcast') ?></th>
                    <th style="width:150px;text-align:right;"><?= _e('problems.major_incidents.index.th_actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($incidents)): ?>
                    <tr>
                        <td colspan="7" style="text-align:center;padding:2.5rem 1rem;" class="text-muted">
                            <div style="font-size:1.1rem;margin-bottom:0.3rem;"><?= _e('problems.major_incidents.index.empty_title') ?></div>
                            <div style="font-size:0.85rem;"><?= _e('problems.major_incidents.index.empty_hint') ?></div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($incidents as $mi): ?>
                        <tr style="<?= $mi->isActive() ? 'background:rgba(239, 68, 68, 0.04);' : '' ?>">
                            <td>
                                <a href="/tickets/<?= e($mi->ticketId) ?>" class="text-mono" style="font-weight:600;color:var(--primary);">
                                    <?= e($mi->ticketNumber ?? __('problems.major_incidents.common.ticket_fallback', ['id' => $mi->ticketId])) ?>
                                </a>
                            </td>
                            <td>
                                <div style="font-weight:600;font-size:0.95rem;margin-bottom:0.2rem;">
                                    <a href="/major-incidents/<?= e($mi->id) ?>/war-room" style="color:inherit;text-decoration:none;">
                                        <?= e($mi->ticketTitle ?? __('problems.major_incidents.common.incident_id_fallback', ['id' => $mi->id])) ?>
                                    </a>
                                </div>
                                <div class="text-muted" style="font-size:0.82rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:450px;">
                                    <?= e($mi->businessImpact) ?>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?= e($mi->currentStatus->badgeClass()) ?>">
                                    <?= e($mi->currentStatus->label()) ?>
                                </span>
                            </td>
                            <td>
                                <div style="font-size:0.85rem;font-weight:600;"><?= e($mi->commanderName ?? __('problems.major_incidents.common.user_fallback', ['id' => $mi->commanderUserId])) ?></div>
                                <div class="text-muted" style="font-size:0.75rem;"><?= _e('problems.major_incidents.common.incident_commander') ?></div>
                            </td>
                            <td>
                                <div style="font-size:0.82rem;"><?= e(format_datetime($mi->startedAt)) ?></div>
                                <div class="text-muted" style="font-size:0.75rem;">
                                    <?php if ($mi->isResolved() || $mi->isClosed()): ?>
                                        <?= _e('problems.major_incidents.index.mttr_value', ['minutes' => $mi->getMttrMinutes() ?? 0]) ?>
                                    <?php else: ?>
                                        <?= _e('problems.major_incidents.index.duration_value', ['minutes' => $mi->getDurationMinutes()]) ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <?php if ($mi->isClosed()): ?>
                                    <span class="text-muted" style="font-size:0.8rem;">–</span>
                                <?php elseif ($mi->nextBroadcastDueAt !== null): ?>
                                    <?php $isOverdue = $mi->isBroadcastOverdue(new DateTimeImmutable('now')); ?>
                                    <span style="font-size:0.82rem;font-weight:<?= $isOverdue ? '700;color:var(--danger);' : '500;' ?>">
                                        <?= _e('problems.major_incidents.common.time_clock', ['time' => \App\Core\LocaleFormatter::formatTime($mi->nextBroadcastDueAt)]) ?>
                                        <?php if ($isOverdue): ?>
                                            <?= _e('problems.major_incidents.index.broadcast_overdue') ?>
                                        <?php endif; ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted" style="font-size:0.8rem;"><?= _e('problems.major_incidents.index.broadcast_unscheduled') ?></span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right;">
                                <div style="display:inline-flex;gap:0.3rem;">
                                    <a href="/major-incidents/<?= e($mi->id) ?>/war-room" class="btn <?= $mi->isActive() ? 'btn-danger' : 'btn-outline' ?> btn-xs" title="<?= _e('problems.major_incidents.index.btn_war_room_title') ?>">
                                        <?= svg_icon('zap') ?> <?= _e('problems.major_incidents.index.btn_war_room') ?>
                                    </a>
                                    <a href="/major-incidents/<?= e($mi->id) ?>/pir" class="btn btn-outline btn-xs" title="<?= _e('problems.major_incidents.index.btn_pir_title') ?>">
                                        <?= svg_icon('file-text') ?> <?= _e('problems.major_incidents.index.btn_pir') ?>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
        <div style="padding:0.75rem 1rem;border-top:1px solid var(--border-color);display:flex;justify-content:space-between;align-items:center;">
            <div class="text-muted" style="font-size:0.8rem;">
                <?= _e('problems.major_incidents.index.pagination_summary', ['current' => $currentPage, 'total' => $totalPages, 'count' => $totalCount]) ?>
            </div>
            <div style="display:flex;gap:0.25rem;">
                <?php if ($currentPage > 1): ?>
                    <a href="/major-incidents?status=<?= e($statusFilter) ?>&page=<?= e($currentPage - 1) ?>" class="btn btn-outline btn-xs">&larr; <?= _e('problems.common.pagination_prev') ?></a>
                <?php endif; ?>
                <?php if ($currentPage < $totalPages): ?>
                    <a href="/major-incidents?status=<?= e($statusFilter) ?>&page=<?= e($currentPage + 1) ?>" class="btn btn-outline btn-xs"><?= _e('problems.common.pagination_next') ?> &rarr;</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
