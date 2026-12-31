<?php
declare(strict_types=1);

/**
 * @var array{
 *     majorIncident: \App\Models\MajorIncident,
 *     ticket: ?\App\Models\Ticket,
 *     timeline: list<\App\Models\MajorIncidentTimelineEntry>,
 *     pinnedEntries: list<\App\Models\MajorIncidentTimelineEntry>,
 *     responders: list<\App\Models\MajorIncidentResponder>,
 *     durationMinutes: int,
 *     mttrMinutes: ?int,
 *     mitigationMins: ?int
 * } $report
 */

$mi = $report['majorIncident'];
$ticket = $report['ticket'];
$timeline = $report['timeline'];
$pinned = $report['pinnedEntries'];
$responders = $report['responders'];

$canClose = !is_revisor() && (
    \App\Core\Session::hasPermission('major_incident.close')
    || (string) \App\Core\Session::get('role_slug', '') === 'admin'
);
$canCreateProblem = !is_revisor()
    && is_module_enabled('problem_management')
    && \App\Core\Session::hasPermission('problem.create');
$hasCloseForm = $canClose && !$mi->isClosed();
?>
<div class="page-toolbar no-print">
    <div class="page-toolbar-left">
        <a href="/major-incidents/<?= e($mi->id) ?>/war-room" class="btn btn-outline btn-sm"><?= svg_icon('arrow-left') ?> <?= _e('problems.major_incidents.pir.btn_back_war_room') ?></a>
        <span class="badge <?= e($mi->currentStatus->badgeClass()) ?>"><?= e($mi->currentStatus->label()) ?></span>
    </div>
    <div class="page-toolbar-right action-group">
        <?php if ($canCreateProblem): ?>
            <a href="/problems/create?incident_id=<?= (int) $mi->ticketId ?>" class="btn btn-outline btn-sm">
                <?= svg_icon('alert-octagon') ?> <?= _e('problems.major_incidents.pir.btn_create_followup_problem') ?>
            </a>
        <?php endif; ?>
        <button type="button" class="btn <?= $hasCloseForm ? 'btn-secondary' : 'btn-primary' ?> btn-sm" data-print-page="true">
            <?= svg_icon('file-text') ?> <?= _e('problems.major_incidents.pir.btn_print') ?>
        </button>
    </div>
</div>

<!-- PIR Document Container -->
<div class="card pir-document-card">
    <!-- Dokumentenkopf -->
    <div class="pir-header">
        <div>
            <div style="font-size:0.85rem;text-transform:uppercase;letter-spacing:0.05em;color:var(--text-muted);font-weight:700;">
                ServiceAnker &bull; <?= _e('problems.major_incidents.pir.header_org_subtitle') ?>
            </div>
            <h3 style="font-size:1.5rem;margin:0.3rem 0;color:var(--text-main);">
                <?= _e('problems.major_incidents.pir.header_title') ?>
            </h3>
            <div style="font-size:1.05rem;font-weight:600;color:var(--primary);">
                <?= e($mi->ticketNumber ?? __('problems.major_incidents.common.incident_id_fallback', ['id' => $mi->id])) ?>: <?= e($mi->ticketTitle ?? '') ?>
            </div>
        </div>
        <div style="text-align:right;">
            <span class="badge <?= e($mi->currentStatus->badgeClass()) ?>" style="font-size:0.9rem;padding:4px 10px;">
                <?= e($mi->currentStatus->label()) ?>
            </span>
            <div class="text-muted" style="font-size:0.8rem;margin-top:0.4rem;">
                <?= _e('problems.major_incidents.pir.documented_at', ['datetime' => format_datetime(new \DateTimeImmutable('now', new \DateTimeZone('UTC')))]) ?>
            </div>
        </div>
    </div>

    <!-- Kennzahlen / KPIs -->
    <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(180px, 1fr));gap:1rem;margin-bottom:2rem;background:var(--bg-body);padding:1rem;border-radius:var(--radius);border:1px solid var(--border-color);">
        <div>
            <div class="text-muted" style="font-size:0.75rem;text-transform:uppercase;font-weight:600;"><?= _e('problems.major_incidents.pir.kpi_started_label') ?></div>
            <div style="font-size:1rem;font-weight:700;margin-top:0.2rem;">
                <?= e(format_datetime($mi->startedAt, true)) ?>
            </div>
        </div>
        <div>
            <div class="text-muted" style="font-size:0.75rem;text-transform:uppercase;font-weight:600;"><?= _e('problems.major_incidents.pir.kpi_mitigation_label') ?></div>
            <div style="font-size:1rem;font-weight:700;margin-top:0.2rem;">
                <?= $mi->mitigatedAt ? e(format_datetime($mi->mitigatedAt, true)) : '–' ?>
            </div>
            <div class="text-muted" style="font-size:0.75rem;">
                <?= $report['mitigationMins'] !== null ? _e('problems.major_incidents.war_room.duration_minutes', ['minutes' => $report['mitigationMins']]) : '' ?>
            </div>
        </div>
        <div>
            <div class="text-muted" style="font-size:0.75rem;text-transform:uppercase;font-weight:600;"><?= _e('problems.major_incidents.pir.kpi_mttr_label') ?></div>
            <div style="font-size:1rem;font-weight:700;color:var(--success);margin-top:0.2rem;">
                <?= $report['mttrMinutes'] !== null ? _e('problems.major_incidents.pir.mttr_minutes', ['minutes' => $report['mttrMinutes']]) : _e('problems.major_incidents.pir.mttr_pending') ?>
            </div>
            <div class="text-muted" style="font-size:0.75rem;">
                <?= $mi->resolvedAt ? e(\App\Core\LocaleFormatter::formatTime($mi->resolvedAt, true)) : _e('problems.major_incidents.pir.status_active') ?>
            </div>
        </div>
        <div>
            <div class="text-muted" style="font-size:0.75rem;text-transform:uppercase;font-weight:600;"><?= _e('problems.major_incidents.common.incident_commander') ?></div>
            <div style="font-size:1rem;font-weight:700;margin-top:0.2rem;">
                <?= e($mi->commanderName ?? __('problems.major_incidents.common.user_fallback', ['id' => $mi->commanderUserId])) ?>
            </div>
        </div>
    </div>

    <!-- Fachliche Auswirkung & Betroffene Systeme -->
    <div style="margin-bottom:2rem;">
        <h3 class="pir-section-title">
            <?= _e('problems.major_incidents.pir.section_impact') ?>
        </h3>
        <div class="pir-impact-box">
            <?= e($mi->businessImpact) ?>
        </div>
    </div>

    <!-- Krisenteam (Swarm Responders) -->
    <div class="table-fs-subpanel" style="margin-bottom:2rem;" data-table-fullscreen-card="true" data-fs-key="pir_responders" data-fs-title="<?= _e('problems.major_incidents.pir.section_team') ?>">
        <h3 class="pir-section-title">
            <?= _e('problems.major_incidents.pir.section_team') ?>
        </h3>
        <div class="table-responsive">
        <table class="table table-hover" style="font-size:0.88rem;">
            <thead>
                <tr>
                    <th><?= _e('problems.major_incidents.pir.team_th_role') ?></th>
                    <th><?= _e('problems.major_incidents.pir.team_th_name') ?></th>
                    <th><?= _e('problems.major_incidents.pir.team_th_email') ?></th>
                    <th><?= _e('problems.major_incidents.pir.team_th_joined_at') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($responders as $resp): ?>
                    <tr>
                        <td>
                            <span class="badge <?= e($resp->roleInIncident->badgeClass()) ?>">
                                <?= e($resp->roleInIncident->label()) ?>
                            </span>
                        </td>
                        <td><strong><?= e($resp->userName ?? __('problems.major_incidents.common.user_fallback', ['id' => $resp->userId])) ?></strong></td>
                        <td><?= e($resp->userEmail ?? '–') ?></td>
                        <td><?= e(format_datetime($resp->joinedAt, true)) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php
        $tableFooterTotal = count($responders);
        $tableFooterKey = 'pir_responders';
        require __DIR__ . '/../partials/table_footer.php';
        ?>
    </div>

    <!-- Zusammenfassung & Root Cause -->
    <div style="margin-bottom:2rem;">
        <h3 class="pir-section-title">
            <?= _e('problems.major_incidents.pir.section_summary') ?>
        </h3>
        <?php if (!empty($mi->pirSummary)): ?>
            <div class="pir-summary-box">
                <?= e($mi->pirSummary) ?>
            </div>
        <?php else: ?>
            <p class="text-muted" style="font-style:italic;">
                <?= _e('problems.major_incidents.pir.summary_empty') ?>
            </p>
        <?php endif; ?>

        <?php if ($canClose && !$mi->isClosed()): ?>
            <div class="no-print" style="margin-top:1rem;background:var(--bg-body);padding:1rem;border-radius:var(--radius);border:1px dashed var(--primary);">
                <form method="post" action="/major-incidents/<?= e($mi->id) ?>/pir">
                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                    <div class="form-group mb-sm">
                        <label style="font-weight:600;font-size:0.85rem;"><?= _e('problems.major_incidents.pir.summary_field_label') ?></label>
                        <textarea name="pir_summary" rows="4" class="form-control" placeholder="<?= _e('problems.major_incidents.pir.summary_field_placeholder') ?>" required><?= e($mi->pirSummary ?? '') ?></textarea>
                    </div>
                    <div class="form-group mb-sm">
                        <label style="display:flex;align-items:center;gap:0.4rem;font-size:0.85rem;cursor:pointer;">
                            <input type="checkbox" name="close_basis_ticket" value="1" checked> <?= _e('problems.major_incidents.pir.close_basis_ticket_label', ['number' => $mi->ticketNumber ?? __('problems.major_incidents.common.ticket_fallback', ['id' => $mi->ticketId])]) ?>
                        </label>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm" data-confirm="<?= _e('problems.major_incidents.pir.close_confirm') ?>" data-confirm-title="<?= _e('problems.major_incidents.pir.close_confirm_title') ?>" data-confirm-type="primary" data-confirm-btn="<?= _e('problems.major_incidents.pir.close_confirm_btn') ?>">
                        <?= svg_icon('check-circle') ?> <?= _e('problems.major_incidents.pir.btn_approve_close') ?>
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <!-- Executive Highlights (Angepinnte Meilensteine, F-094) -->
    <?php if (!empty($pinned)): ?>
    <div style="margin-bottom:2rem;">
        <h3 class="pir-section-title">
            <?= svg_icon('pin') ?> <?= _e('problems.major_incidents.pir.section_highlights', ['count' => count($pinned)]) ?>
        </h3>
        <div class="form-stack">
            <?php foreach ($pinned as $pinEntry): ?>
                <div class="pir-highlight-item">
                    <div class="flex-between mb-xs">
                        <div class="action-group">
                            <span class="badge <?= e($pinEntry->eventType->badgeClass()) ?>"><?= e($pinEntry->eventType->label()) ?></span>
                            <strong><?= e($pinEntry->userName ?? __('problems.common.system')) ?></strong>
                        </div>
                        <span class="text-mono text-muted text-sm"><?= e(format_datetime($pinEntry->createdAt, true)) ?></span>
                    </div>
                    <div style="white-space:pre-wrap;line-height:1.45;"><?= e($pinEntry->message) ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Chronologischer Krisen-Zeitstrahl -->
    <div class="table-fs-subpanel" style="margin-bottom:1rem;" data-table-fullscreen-card="true" data-fs-key="pir_timeline" data-fs-title="<?= _e('problems.major_incidents.pir.section_timeline') ?>">
        <h3 class="pir-section-title">
            <?= _e('problems.major_incidents.pir.section_timeline') ?>
        </h3>
        <div class="table-responsive">
        <table class="table table-hover" style="font-size:0.85rem;">
            <thead>
                <tr>
                    <th style="width:140px;"><?= _e('problems.major_incidents.pir.timeline_th_timestamp') ?></th>
                    <th style="width:140px;"><?= _e('problems.major_incidents.pir.timeline_th_type') ?></th>
                    <th style="width:140px;"><?= _e('problems.major_incidents.pir.timeline_th_actor') ?></th>
                    <th><?= _e('problems.major_incidents.pir.timeline_th_description') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($timeline as $entry): ?>
                    <tr class="<?= $entry->isPinned ? 'pir-pinned-row' : '' ?>">
                        <td class="text-mono" style="font-size:0.8rem;">
                            <?= e(format_datetime($entry->createdAt, true)) ?>
                        </td>
                        <td>
                            <span class="badge <?= e($entry->eventType->badgeClass()) ?>" style="font-size:0.7rem;">
                                <?= e($entry->eventType->label()) ?>
                            </span>
                        </td>
                        <td><?= e($entry->userName ?? __('problems.common.system')) ?></td>
                        <td style="white-space:pre-wrap;line-height:1.4;"><?= e($entry->message) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php
        $tableFooterTotal = count($timeline);
        $tableFooterKey = 'pir_timeline';
        require __DIR__ . '/../partials/table_footer.php';
        ?>
    </div>

    <!-- Revisionsvermerk Fußzeile -->
    <div style="border-top:1px solid var(--border-color);padding-top:1rem;margin-top:2rem;font-size:0.75rem;color:var(--text-muted);display:flex;justify-content:space-between;">
        <div>ServiceAnker Enterprise &bull; <?= _e('problems.major_incidents.pir.footer_audit') ?></div>
        <div><?= _e('problems.major_incidents.pir.footer_generated') ?></div>
    </div>
</div>
