<?php
declare(strict_types=1);

/**
 * @var \App\Models\MajorIncident $incident
 * @var list<\App\Models\MajorIncidentTimelineEntry> $timeline
 * @var list<\App\Models\MajorIncidentResponder> $responders
 * @var ?\App\Models\Ticket $ticket
 * @var list<\App\Models\User> $availableStaff
 * @var list<\App\Enums\MajorIncidentEventType> $eventTypes
 * @var list<\App\Enums\MIMResponderRole> $responderRoles
 * @var list<\App\Enums\MajorIncidentStatus> $statuses
 */

$currentUserId = (int) \App\Core\Session::get('user_id', 0);
$isReadOnlyRevisor = is_revisor();
$isAssignedResponder = false;
foreach ($responders as $respItem) {
    if ($respItem->userId === $currentUserId) {
        $isAssignedResponder = true;
        break;
    }
}
$canLeadIncident = isset($canLeadIncidentCenter) ? (bool) $canLeadIncidentCenter : true;
$isCommander = !$isReadOnlyRevisor && (
    (string) \App\Core\Session::get('role_slug', '') === 'admin'
    || ($canLeadIncident && \App\Core\Session::hasPermission('major_incident.manage'))
);
$canContribute = !$isReadOnlyRevisor && (
    \App\Core\Session::hasPermission('major_incident.contribute')
    || $isCommander
    || $isAssignedResponder
    || (string) \App\Core\Session::get('role_slug', '') === 'admin'
);
$canBroadcast = !$isReadOnlyRevisor && (
    $isCommander
    || ($canLeadIncident && \App\Core\Session::hasPermission('major_incident.broadcast'))
);
$isConfidentialCenter = !empty($isConfidentialCenter);
$directStatuses = array_values(array_filter(
    $statuses,
    static fn(\App\Enums\MajorIncidentStatus $st): bool => $st !== \App\Enums\MajorIncidentStatus::CLOSED
));
?>
<div class="war-room-container" id="war-room-root"
     data-mi-id="<?= e($incident->id) ?>"
     data-current-sort="<?= e($currentSort ?? 'pinned_first') ?>"
     data-entry-count="<?= (int) count($timeline) ?>"
     data-is-commander="<?= $isCommander ? '1' : '0' ?>">
    <!-- Krisen-Header -->
    <div class="card war-room-hero mb-lg">
        <div class="flex-between" style="align-items:flex-start;flex-wrap:wrap;gap:1rem;">
            <div>
                <div style="display:flex;align-items:center;gap:0.6rem;margin-bottom:0.5rem;flex-wrap:wrap;">
                    <span class="badge badge-danger" style="font-weight:700;letter-spacing:0.05em;padding:4px 8px;">
                        <?= svg_icon('zap', ['style' => 'width:14px;height:14px;vertical-align:-2px;']) ?> <?= _e('problems.major_incidents.war_room.badge_heading', ['id' => $incident->id]) ?>
                    </span>
                    <a href="/tickets/<?= e($incident->ticketId) ?>" class="war-room-ticket-link">
                        <?= _e('problems.major_incidents.war_room.basis_ticket', ['number' => $incident->ticketNumber ?? __('problems.major_incidents.common.ticket_fallback', ['id' => $incident->ticketId])]) ?> <?= svg_icon('arrow-right') ?>
                    </a>
                    <span class="badge <?= e($incident->currentStatus->badgeClass()) ?>" style="font-size:0.8rem;">
                        <?= e($incident->currentStatus->label()) ?>
                    </span>
                    <span class="war-room-meta">
                        <?= _e('problems.major_incidents.war_room.duration_label') ?> <strong><?= _e('problems.major_incidents.war_room.duration_minutes', ['minutes' => $incident->getDurationMinutes()]) ?></strong>
                    </span>
                </div>
                <h2 class="war-room-hero-title">
                    <?= e($incident->ticketTitle ?? __('problems.major_incidents.war_room.untitled_incident')) ?>
                </h2>
                <div class="war-room-hero-impact">
                    <strong><?= _e('problems.major_incidents.war_room.impact_label') ?></strong> <?= e($incident->businessImpact) ?>
                </div>
            </div>

            <!-- Header Quick Actions -->
            <div style="display:flex;gap:0.6rem;align-items:center;flex-wrap:wrap;">
                <?php if (!empty($incident->bridgeUrl) && \App\Core\UrlSafetyValidator::isSafeHttpUrl($incident->bridgeUrl)): ?>
                    <a href="<?= safe_href($incident->bridgeUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm" style="font-weight:600;display:inline-flex;align-items:center;gap:0.4rem;">
                        <?= svg_icon('megaphone') ?> <?= _e('problems.major_incidents.war_room.btn_bridge') ?>
                    </a>
                <?php endif; ?>
                <a href="/major-incidents/<?= e($incident->id) ?>/pir" class="btn btn-outline btn-sm war-room-outline-btn" style="display:inline-flex;align-items:center;gap:0.3rem;">
                    <?= svg_icon('file-text') ?> <?= _e('problems.major_incidents.war_room.btn_pir') ?>
                </a>
                <a href="/major-incidents" class="btn btn-outline btn-sm war-room-outline-btn">
                    <?= svg_icon('arrow-left') ?> <?= _e('problems.major_incidents.war_room.btn_all_incidents') ?>
                </a>
            </div>
        </div>
    </div>

    <!-- Stakeholder Broadcast Banner & Countdown -->
    <?php if (!$incident->isClosed() && $incident->nextBroadcastDueAt !== null): ?>
        <?php $isOverdue = $incident->isBroadcastOverdue(new DateTimeImmutable('now')); ?>
        <div class="alert <?= $isOverdue ? 'alert-danger' : 'alert-warning' ?> mb-lg" style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;">
            <div style="display:flex;align-items:center;gap:0.6rem;">
                <span style="font-size:1.3rem;"><?= svg_icon('megaphone') ?></span>
                <div>
                    <strong><?= _e('problems.major_incidents.war_room.broadcast_banner_title') ?></strong>
                    <?= _e('problems.major_incidents.war_room.broadcast_due_at', ['time' => \App\Core\LocaleFormatter::formatTime($incident->nextBroadcastDueAt)]) ?>
                    <?php if ($isOverdue): ?>
                        <span class="text-danger text-bold" style="margin-left:0.3rem;"><?= _e('problems.major_incidents.war_room.broadcast_urgently_overdue') ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($canBroadcast): ?>
                <button type="button" class="btn btn-sm btn-danger" data-scroll-to="broadcast-box">
                    <?= _e('problems.major_incidents.war_room.btn_send_broadcast_now') ?> <?= svg_icon('arrow-right') ?>
                </button>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- 2-Spalten War-Room Grid -->
    <div class="war-room-grid">
        <!-- Linke Hauptspalte: Live-Timeline & Quick Post -->
        <div class="form-stack">
            <!-- Neuer Eintrag erfassen -->
            <?php if ($canContribute && !$incident->isClosed()): ?>
                <section class="card">
                    <div class="card-header flex-between" style="padding:0.75rem 1rem;">
                        <strong><?= svg_icon('edit') ?> <?= _e('problems.major_incidents.war_room.new_entry_title') ?></strong>
                        <span class="text-muted" style="font-size:0.78rem;"><?= _e('problems.major_incidents.war_room.new_entry_sync_hint') ?></span>
                    </div>
                    <div style="padding:1rem;">
                        <form method="post" action="/major-incidents/<?= e($incident->id) ?>/timeline" id="timeline-form">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <div class="form-group mb-sm">
                                <textarea name="message" id="timeline-message" rows="2" class="form-control" placeholder="<?= _e('problems.major_incidents.war_room.new_entry_placeholder') ?>" required></textarea>
                            </div>
                            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.75rem;">
                                <div style="display:flex;gap:0.75rem;align-items:center;">
                                    <select name="event_type" class="form-control form-control-sm" style="width:auto;font-size:0.8rem;">
                                        <?php foreach ($eventTypes as $et): ?>
                                            <option value="<?= e($et->value) ?>"><?= e($et->label()) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php if ($isCommander): ?>
                                    <label style="font-size:0.8rem;display:flex;align-items:center;gap:0.3rem;cursor:pointer;">
                                        <input type="checkbox" name="is_pinned" value="1"> <?= _e('problems.major_incidents.war_room.new_entry_pin_label') ?>
                                    </label>
                                    <?php endif; ?>
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <?= svg_icon('plus') ?> <?= _e('problems.major_incidents.war_room.new_entry_btn_submit') ?>
                                </button>
                            </div>
                        </form>
                    </div>
                </section>
            <?php endif; ?>

            <!-- Chronologische Live-Timeline -->
            <section class="card">
                <div class="card-header flex-between" style="padding:0.75rem 1rem;flex-wrap:wrap;gap:0.5rem;">
                    <div style="display:flex;align-items:center;gap:0.5rem;">
                        <strong><?= svg_icon('clock') ?> <?= _e('problems.major_incidents.war_room.timeline_title') ?></strong>
                        <span class="badge badge-neutral" id="timeline-count"><?= _e('problems.major_incidents.war_room.timeline_count', ['count' => count($timeline)]) ?></span>
                    </div>
                    <div style="display:flex;gap:0.6rem;align-items:center;flex-wrap:wrap;">
                        <label for="timeline-sort-select" style="font-size:0.75rem;margin:0;color:var(--text-muted);display:flex;align-items:center;gap:0.25rem;">
                            <?= _e('problems.major_incidents.war_room.timeline_sort_label') ?>
                            <select id="timeline-sort-select" class="form-control" style="padding:2px 8px;font-size:0.75rem;height:auto;display:inline-block;width:auto;">
                                <option value="pinned_first" <?= ($currentSort ?? 'pinned_first') === 'pinned_first' ? 'selected' : '' ?>><?= _e('problems.major_incidents.war_room.sort_pinned_first') ?></option>
                                <option value="desc" <?= ($currentSort ?? '') === 'desc' ? 'selected' : '' ?>><?= _e('problems.major_incidents.war_room.sort_newest_first') ?></option>
                                <option value="asc" <?= ($currentSort ?? '') === 'asc' ? 'selected' : '' ?>><?= _e('problems.major_incidents.war_room.sort_oldest_first') ?></option>
                            </select>
                        </label>
                        <span class="text-muted" style="font-size:0.75rem;" id="auto-refresh-indicator"><?= _e('problems.major_incidents.war_room.auto_refresh_active') ?></span>
                        <button type="button" class="btn btn-outline btn-xs" id="btn-war-room-refresh" title="<?= _e('problems.major_incidents.war_room.btn_refresh_title') ?>">
                            <?= svg_icon('refresh-cw') ?>
                        </button>
                    </div>
                </div>

                <div style="padding:1rem;">
                    <div id="timeline-container" style="display:flex;flex-direction:column;gap:0.85rem;">
                        <?php if (empty($timeline)): ?>
                            <div class="text-muted" style="text-align:center;padding:2rem;" id="timeline-empty-hint">
                                <?= _e('problems.major_incidents.war_room.timeline_empty') ?>
                            </div>
                        <?php else: ?>
                            <?php foreach ($timeline as $entry): ?>
                                <div class="timeline-item-card war-room-timeline-item<?= $entry->isPinned ? ' is-pinned' : '' ?>" data-entry-id="<?= e($entry->id) ?>">
                                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.35rem;font-size:0.78rem;">
                                        <div style="display:flex;align-items:center;gap:0.4rem;">
                                            <span class="badge <?= e($entry->eventType->badgeClass()) ?>" style="font-size:0.72rem;padding:2px 6px;">
                                                <?= svg_icon($entry->eventType->icon(), ['style' => 'width:12px;height:12px;vertical-align:-1px;']) ?>
                                                <?= e($entry->eventType->label()) ?>
                                            </span>
                                            <strong><?= e($entry->userName ?? __('problems.common.system')) ?></strong>
                                            <?php if ($entry->isPinned): ?>
                                                <span class="badge badge-danger" style="font-size:0.68rem;"><?= _e('problems.major_incidents.war_room.badge_pinned') ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <div style="display:flex;align-items:center;gap:0.5rem;">
                                            <span class="text-muted" title="<?= e(format_datetime($entry->createdAt, true)) ?>">
                                                <?= _e('problems.major_incidents.common.time_clock', ['time' => \App\Core\LocaleFormatter::formatTime($entry->createdAt, true)]) ?>
                                            </span>
                                            <?php if ($isCommander): ?>
                                                <form method="post" action="/major-incidents/<?= e($incident->id) ?>/timeline/<?= e($entry->id) ?>/pin" style="display:inline;">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <input type="hidden" name="is_pinned" value="<?= $entry->isPinned ? '0' : '1' ?>">
                                                    <button type="submit" class="btn btn-xs btn-outline" style="padding:1px 5px;font-size:0.7rem;" title="<?= $entry->isPinned ? _e('problems.major_incidents.war_room.btn_unpin_title') : _e('problems.major_incidents.war_room.btn_pin_title') ?>">
                                                        <?= $entry->isPinned ? _e('problems.major_incidents.war_room.btn_unpin') : _e('problems.major_incidents.war_room.btn_pin') ?>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div style="font-size:0.88rem;white-space:pre-wrap;line-height:1.45;"><?= nl2br(e($entry->message)) ?></div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </section>
        </div>

        <!-- Rechte Sidebar: Swarm-Team, Status-Steuerung & Stakeholder Broadcast -->
        <div class="form-stack">
            <!-- Status-Steuerung -->
            <section class="card">
                <div class="card-header" style="padding:0.75rem 1rem;">
                    <strong><?= svg_icon('activity') ?> <?= _e('problems.major_incidents.war_room.status_card_title') ?></strong>
                </div>
                <div style="padding:1rem;">
                    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:0.75rem;">
                        <span class="text-muted" style="font-size:0.85rem;"><?= _e('problems.major_incidents.war_room.current_status_label') ?></span>
                        <span class="badge <?= e($incident->currentStatus->badgeClass()) ?>" style="font-size:0.85rem;">
                            <?= e($incident->currentStatus->label()) ?>
                        </span>
                    </div>

                    <?php if ($isCommander && !$incident->isClosed()): ?>
                        <form method="post" action="/major-incidents/<?= e($incident->id) ?>/status" style="display:flex;flex-direction:column;gap:0.5rem;">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <label style="font-size:0.78rem;font-weight:600;"><?= _e('problems.major_incidents.war_room.change_status_label') ?></label>
                            <select name="status" class="form-control form-control-sm" style="font-size:0.82rem;">
                                <?php foreach ($directStatuses as $st): ?>
                                    <option value="<?= e($st->value) ?>" <?= $incident->currentStatus === $st ? 'selected' : '' ?>>
                                        <?= e($st->label()) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <input type="text" name="note" class="form-control form-control-sm" placeholder="<?= _e('problems.major_incidents.war_room.status_note_placeholder') ?>" style="font-size:0.8rem;">
                            <button type="submit" class="btn btn-outline btn-sm btn-block">
                                <?= _e('problems.major_incidents.war_room.btn_update_status') ?>
                            </button>
                            <div class="text-muted text-sm">
                                <a href="/major-incidents/<?= e($incident->id) ?>/pir"><?= _e('problems.major_incidents.war_room.close_via_pir_hint') ?></a>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Stakeholder Broadcast Trigger -->
            <?php if ($canBroadcast && !$incident->isClosed()): ?>
                <section class="card" id="broadcast-box" style="border:1px solid var(--primary);">
                    <div class="card-header flex-between" style="padding:0.75rem 1rem;background:rgba(37,99,235,0.05);">
                        <strong style="color:var(--primary);"><?= svg_icon('megaphone') ?> <?= _e('problems.major_incidents.war_room.broadcast_title') ?></strong>
                        <span class="badge badge-primary" style="font-size:0.7rem;"><?= _e('problems.major_incidents.war_room.broadcast_badge') ?></span>
                    </div>
                    <div style="padding:1rem;">
                        <form method="post" action="/major-incidents/<?= e($incident->id) ?>/broadcast"
                              data-confirm="<?= _e('problems.major_incidents.war_room.broadcast_confirm_msg') ?>"
                              data-confirm-title="<?= _e('problems.major_incidents.war_room.broadcast_title') ?>"
                              data-confirm-type="warning"
                              data-confirm-btn="<?= _e('problems.major_incidents.war_room.btn_broadcast_submit') ?>">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <div class="form-group mb-sm">
                                <label style="font-size:0.78rem;font-weight:600;"><?= _e('problems.major_incidents.war_room.broadcast_message_label') ?></label>
                                <textarea name="message" id="broadcast-message" rows="3" class="form-control form-control-sm" placeholder="<?= _e('problems.major_incidents.war_room.broadcast_message_placeholder') ?>" required></textarea>
                            </div>
                            <div class="form-group mb-sm">
                                <label style="font-size:0.78rem;font-weight:600;"><?= _e('problems.major_incidents.war_room.broadcast_status_label') ?></label>
                                <select name="status_update" class="form-control form-control-sm" style="font-size:0.8rem;">
                                    <option value=""><?= _e('problems.major_incidents.war_room.broadcast_keep_status', ['status' => $incident->currentStatus->label()]) ?></option>
                                    <?php foreach ($directStatuses as $st): ?>
                                        <?php if ($st !== $incident->currentStatus): ?>
                                            <option value="<?= e($st->value) ?>"><?= e($st->label()) ?></option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group mb-sm">
                                <label style="font-size:0.78rem;font-weight:600;"><?= _e('problems.major_incidents.war_room.broadcast_interval_label') ?></label>
                                <select name="next_broadcast_minutes" class="form-control form-control-sm" style="font-size:0.8rem;">
                                    <option value="15"><?= _e('problems.major_incidents.war_room.interval_15m') ?></option>
                                    <option value="30" selected><?= _e('problems.major_incidents.war_room.interval_30m') ?></option>
                                    <option value="60"><?= _e('problems.major_incidents.war_room.interval_60m') ?></option>
                                    <option value="120"><?= _e('problems.major_incidents.war_room.interval_120m') ?></option>
                                </select>
                            </div>
                            <div style="display:flex;flex-direction:column;gap:0.3rem;margin-bottom:0.75rem;font-size:0.75rem;">
                                <?php if ($isConfidentialCenter): ?>
                                    <div class="alert alert-warning mb-none text-sm">
                                        <?= svg_icon('lock') ?> <?= _e('problems.major_incidents.war_room.confidential_status_page_blocked') ?>
                                    </div>
                                <?php else: ?>
                                    <label style="display:flex;align-items:center;gap:0.3rem;">
                                        <input type="checkbox" name="sync_status_page" value="1" checked> <?= _e('problems.major_incidents.war_room.broadcast_sync_status_page') ?>
                                    </label>
                                <?php endif; ?>
                                <label style="display:flex;align-items:center;gap:0.3rem;">
                                    <input type="checkbox" name="broadcast_webhook" value="1" checked> <?= _e('problems.major_incidents.war_room.broadcast_webhook') ?>
                                </label>
                            </div>
                            <button type="submit" class="btn btn-secondary btn-sm btn-block">
                                <?= svg_icon('forward') ?> <?= _e('problems.major_incidents.war_room.btn_broadcast_submit') ?>
                            </button>
                        </form>
                    </div>
                </section>
            <?php endif; ?>

            <!-- Swarm Team (Krisenteam) -->
            <section class="card">
                <div class="card-header flex-between" style="padding:0.75rem 1rem;">
                    <strong><?= svg_icon('users') ?> <?= _e('problems.major_incidents.war_room.swarm_title') ?></strong>
                    <span class="badge badge-neutral"><?= e(count($responders)) ?></span>
                </div>
                <div style="padding:1rem;">
                    <div style="display:flex;flex-direction:column;gap:0.5rem;margin-bottom:1rem;">
                        <?php foreach ($responders as $resp): ?>
                            <div style="display:flex;justify-content:space-between;align-items:center;padding:0.4rem 0.6rem;background:var(--bg-body);border-radius:var(--radius);font-size:0.82rem;">
                                <div>
                                    <div style="font-weight:600;"><?= e($resp->userName ?? __('problems.major_incidents.common.user_fallback', ['id' => $resp->userId])) ?></div>
                                    <span class="badge <?= e($resp->roleInIncident->badgeClass()) ?>" style="font-size:0.7rem;padding:1px 5px;">
                                        <?= e($resp->roleInIncident->label()) ?>
                                    </span>
                                </div>
                                <?php if ($isCommander && $resp->userId !== $incident->commanderUserId): ?>
                                    <form method="post" action="/major-incidents/<?= e($incident->id) ?>/responders/<?= e($resp->userId) ?>/delete" data-confirm="<?= _e('problems.major_incidents.war_room.responder_remove_confirm') ?>" data-confirm-title="<?= _e('problems.major_incidents.war_room.responder_remove_title') ?>">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <button type="submit" class="btn btn-outline btn-xs text-danger" title="<?= _e('problems.major_incidents.war_room.btn_remove_title') ?>">
                                            <?= svg_icon('x') ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($isCommander && !$incident->isClosed()): ?>
                        <form method="post" action="/major-incidents/<?= e($incident->id) ?>/responders" style="border-top:1px dashed var(--border-color);padding-top:0.75rem;">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <label style="font-size:0.78rem;font-weight:600;margin-bottom:0.3rem;display:block;"><?= _e('problems.major_incidents.war_room.responder_add_label') ?></label>
                            <div style="display:flex;flex-direction:column;gap:0.4rem;">
                                <select name="user_id" class="form-control form-control-sm" style="font-size:0.8rem;" required>
                                    <option value=""><?= _e('problems.major_incidents.war_room.responder_select_placeholder') ?></option>
                                    <?php foreach ($availableStaff as $staff): ?>
                                        <option value="<?= e($staff->id) ?>">
                                            <?= e($staff->fullName()) ?> (<?= e($staff->role->label()) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <select name="role" class="form-control form-control-sm" style="font-size:0.8rem;">
                                    <?php foreach ($responderRoles as $rr): ?>
                                        <option value="<?= e($rr->value) ?>"><?= e($rr->label()) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn btn-outline btn-sm btn-block">
                                    <?= svg_icon('plus') ?> <?= _e('problems.major_incidents.war_room.btn_assign') ?>
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
</div>
