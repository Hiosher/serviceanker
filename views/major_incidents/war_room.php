<?php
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

$isCommander = ((int) \App\Core\Session::get('user_id', 0) === $incident->commanderUserId)
    || \App\Core\Session::hasPermission('major_incident.manage')
    || (string) \App\Core\Session::get('role_slug', '') === 'admin';
$canContribute = \App\Core\Session::hasPermission('major_incident.contribute')
    || \App\Core\Session::hasPermission('major_incident.manage')
    || (string) \App\Core\Session::get('role_slug', '') === 'admin';
$canBroadcast = \App\Core\Session::hasPermission('major_incident.broadcast')
    || $isCommander;
?>
<div class="war-room-container" id="war-room-root" data-mi-id="<?= e($incident->id) ?>">
    <!-- Krisen-Header -->
    <div class="card mb-lg" style="background:linear-gradient(135deg, #1e293b 0%, #0f172a 100%);color:#fff;border:none;padding:1.25rem 1.5rem;box-shadow:0 10px 25px -5px rgba(0,0,0,0.3);">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:1rem;">
            <div>
                <div style="display:flex;align-items:center;gap:0.6rem;margin-bottom:0.5rem;flex-wrap:wrap;">
                    <span class="badge" style="background:#dc2626;color:#fff;font-weight:700;letter-spacing:0.05em;padding:4px 8px;">
                        <?= svg_icon('zap', ['style' => 'width:14px;height:14px;vertical-align:-2px;']) ?> MAJOR INCIDENT #<?= e($incident->id) ?>
                    </span>
                    <a href="/tickets/<?= e($incident->ticketId) ?>" style="color:#93c5fd;font-family:monospace;font-weight:600;text-decoration:none;">
                        Basis: <?= e($incident->ticketNumber ?? 'Ticket #' . $incident->ticketId) ?> &rarr;
                    </a>
                    <span class="badge <?= e($incident->currentStatus->badgeClass()) ?>" style="font-size:0.8rem;">
                        <?= e($incident->currentStatus->label()) ?>
                    </span>
                    <span style="font-size:0.8rem;color:#cbd5e1;">
                        Laufzeit: <strong><?= e($incident->getDurationMinutes()) ?> Min.</strong>
                    </span>
                </div>
                <h1 style="color:#fff;font-size:1.45rem;margin:0 0 0.4rem 0;font-weight:700;">
                    <?= e($incident->ticketTitle ?? 'Unbenannte Großstörung') ?>
                </h1>
                <div style="font-size:0.88rem;color:#94a3b8;max-width:800px;">
                    <strong>Auswirkung:</strong> <?= e($incident->businessImpact) ?>
                </div>
            </div>

            <!-- Header Quick Actions -->
            <div style="display:flex;gap:0.6rem;align-items:center;flex-wrap:wrap;">
                <?php if (!empty($incident->bridgeUrl)): ?>
                    <a href="<?= e($incident->bridgeUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary btn-sm" style="background:#2563eb;border-color:#1d4ed8;font-weight:600;display:inline-flex;align-items:center;gap:0.4rem;box-shadow:0 4px 6px -1px rgba(37,99,235,0.4);">
                        <?= svg_icon('megaphone') ?> Konferenz-Bridge öffnen
                    </a>
                <?php endif; ?>
                <a href="/major-incidents/<?= e($incident->id) ?>/pir" class="btn btn-outline btn-sm" style="color:#fff;border-color:#475569;display:inline-flex;align-items:center;gap:0.3rem;">
                    <?= svg_icon('file-text') ?> Post-Incident Review
                </a>
                <a href="/major-incidents" class="btn btn-outline btn-sm" style="color:#cbd5e1;border-color:#475569;">
                    &larr; Alle Krisen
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
                    <strong>Stakeholder-Broadcast getaktet:</strong>
                    Nächstes Update fällig um <?= e(\App\Core\View::formatLocal($incident->nextBroadcastDueAt, 'H:i')) ?> Uhr.
                    <?php if ($isOverdue): ?>
                        <span style="color:var(--danger);font-weight:700;margin-left:0.3rem;">(Dringend überfällig!)</span>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($canBroadcast): ?>
                <button type="button" class="btn btn-sm btn-danger" onclick="document.getElementById('broadcast-box').scrollIntoView({behavior:'smooth'});document.getElementById('broadcast-message').focus();">
                    Jetzt Broadcast senden &rarr;
                </button>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- 2-Spalten War-Room Grid -->
    <div style="display:grid;grid-template-columns:1fr 380px;gap:1.5rem;align-items:start;">
        <!-- Linke Hauptspalte: Live-Timeline & Quick Post -->
        <div class="form-stack">
            <!-- Neuer Eintrag erfassen -->
            <?php if ($canContribute && !$incident->isClosed()): ?>
                <section class="card">
                    <div class="card-header flex-between" style="padding:0.75rem 1rem;">
                        <strong><?= svg_icon('edit') ?> Live-Ereignis erfassen</strong>
                        <span class="text-muted" style="font-size:0.78rem;">Wird sekundengenau synchronisiert</span>
                    </div>
                    <div style="padding:1rem;">
                        <form method="post" action="/major-incidents/<?= e($incident->id) ?>/timeline" id="timeline-form">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <div class="form-group mb-sm">
                                <textarea name="message" id="timeline-message" rows="2" class="form-control" placeholder="Befund, durchgeführte Maßnahme, Diagnose oder Entscheidung dokumentieren..." required></textarea>
                            </div>
                            <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.75rem;">
                                <div style="display:flex;gap:0.75rem;align-items:center;">
                                    <select name="event_type" class="form-control form-control-sm" style="width:auto;font-size:0.8rem;">
                                        <?php foreach ($eventTypes as $et): ?>
                                            <option value="<?= e($et->value) ?>"><?= e($et->label()) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <label style="font-size:0.8rem;display:flex;align-items:center;gap:0.3rem;cursor:pointer;">
                                        <input type="checkbox" name="is_pinned" value="1"> Wichtig (Anpinnen)
                                    </label>
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <?= svg_icon('plus') ?> Eintrag posten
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
                        <strong><?= svg_icon('clock') ?> Krisen-Timeline (Protokoll)</strong>
                        <span class="badge badge-neutral" id="timeline-count"><?= e(count($timeline)) ?> Einträge</span>
                    </div>
                    <div style="display:flex;gap:0.6rem;align-items:center;flex-wrap:wrap;">
                        <label for="timeline-sort-select" style="font-size:0.75rem;margin:0;color:var(--text-muted);display:flex;align-items:center;gap:0.25rem;">
                            Sortierung:
                            <select id="timeline-sort-select" class="form-control" style="padding:2px 8px;font-size:0.75rem;height:auto;display:inline-block;width:auto;" onchange="changeTimelineSort(this.value)">
                                <option value="pinned_first" <?= ($currentSort ?? 'pinned_first') === 'pinned_first' ? 'selected' : '' ?>>Gepinnte zuerst</option>
                                <option value="desc" <?= ($currentSort ?? '') === 'desc' ? 'selected' : '' ?>>Neueste zuerst</option>
                                <option value="asc" <?= ($currentSort ?? '') === 'asc' ? 'selected' : '' ?>>Älteste zuerst</option>
                            </select>
                        </label>
                        <span class="text-muted" style="font-size:0.75rem;" id="auto-refresh-indicator">Auto-Refresh: aktiv (10s)</span>
                        <button type="button" class="btn btn-outline btn-xs" onclick="fetchTimelineUpdates(true);" title="Manuell aktualisieren">
                            <?= svg_icon('refresh-cw') ?>
                        </button>
                    </div>
                </div>

                <div style="padding:1rem;">
                    <div id="timeline-container" style="display:flex;flex-direction:column;gap:0.85rem;">
                        <?php if (empty($timeline)): ?>
                            <div class="text-muted" style="text-align:center;padding:2rem;" id="timeline-empty-hint">
                                Noch keine Ereignisse dokumentiert.
                            </div>
                        <?php else: ?>
                            <?php foreach ($timeline as $entry): ?>
                                <div class="timeline-item-card" data-entry-id="<?= e($entry->id) ?>" style="border-left:4px solid <?= $entry->isPinned ? 'var(--danger)' : 'var(--border-color)' ?>;background:<?= $entry->isPinned ? 'rgba(239, 68, 68, 0.04)' : 'var(--bg-body)' ?>;padding:0.75rem 1rem;border-radius:var(--radius);border-top:1px solid var(--border-color);border-right:1px solid var(--border-color);border-bottom:1px solid var(--border-color);">
                                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.35rem;font-size:0.78rem;">
                                        <div style="display:flex;align-items:center;gap:0.4rem;">
                                            <span class="badge <?= e($entry->eventType->badgeClass()) ?>" style="font-size:0.72rem;padding:2px 6px;">
                                                <?= svg_icon($entry->eventType->icon(), ['style' => 'width:12px;height:12px;vertical-align:-1px;']) ?>
                                                <?= e($entry->eventType->label()) ?>
                                            </span>
                                            <strong><?= e($entry->userName ?? 'System') ?></strong>
                                            <?php if ($entry->isPinned): ?>
                                                <span class="badge badge-danger" style="font-size:0.68rem;">Gepinnt</span>
                                            <?php endif; ?>
                                        </div>
                                        <div style="display:flex;align-items:center;gap:0.5rem;">
                                            <span class="text-muted" title="<?= e($entry->createdAt->format('d.m.Y H:i:s')) ?>">
                                                <?= e(\App\Core\View::formatLocal($entry->createdAt, 'H:i:s')) ?> Uhr
                                            </span>
                                            <?php if ($isCommander): ?>
                                                <form method="post" action="/major-incidents/<?= e($incident->id) ?>/timeline/<?= e($entry->id) ?>/pin" style="display:inline;">
                                                    <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                                    <input type="hidden" name="is_pinned" value="<?= $entry->isPinned ? '0' : '1' ?>">
                                                    <button type="submit" class="btn btn-xs btn-outline" style="padding:1px 5px;font-size:0.7rem;" title="<?= $entry->isPinned ? 'Pin lösen' : 'Eintrag anpinnen' ?>">
                                                        <?= $entry->isPinned ? 'Entpinnen' : 'Pin' ?>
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
                    <strong><?= svg_icon('activity') ?> Krisen-Status</strong>
                </div>
                <div style="padding:1rem;">
                    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:0.75rem;">
                        <span class="text-muted" style="font-size:0.85rem;">Aktueller Status:</span>
                        <span class="badge <?= e($incident->currentStatus->badgeClass()) ?>" style="font-size:0.85rem;">
                            <?= e($incident->currentStatus->label()) ?>
                        </span>
                    </div>

                    <?php if ($isCommander && !$incident->isClosed()): ?>
                        <form method="post" action="/major-incidents/<?= e($incident->id) ?>/status" style="display:flex;flex-direction:column;gap:0.5rem;">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <label style="font-size:0.78rem;font-weight:600;">Status ändern:</label>
                            <select name="status" class="form-control form-control-sm" style="font-size:0.82rem;">
                                <?php foreach ($statuses as $st): ?>
                                    <option value="<?= e($st->value) ?>" <?= $incident->currentStatus === $st ? 'selected' : '' ?>>
                                        <?= e($st->label()) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <input type="text" name="note" class="form-control form-control-sm" placeholder="Optionale Statusnotiz..." style="font-size:0.8rem;">
                            <button type="submit" class="btn btn-outline btn-sm btn-block">
                                Status aktualisieren
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Stakeholder Broadcast Trigger -->
            <?php if ($canBroadcast && !$incident->isClosed()): ?>
                <section class="card" id="broadcast-box" style="border:1px solid var(--primary);">
                    <div class="card-header flex-between" style="padding:0.75rem 1rem;background:rgba(37,99,235,0.05);">
                        <strong style="color:var(--primary);"><?= svg_icon('megaphone') ?> Stakeholder-Broadcast</strong>
                        <span class="badge badge-primary" style="font-size:0.7rem;">Multichannel</span>
                    </div>
                    <div style="padding:1rem;">
                        <form method="post" action="/major-incidents/<?= e($incident->id) ?>/broadcast">
                            <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                            <div class="form-group mb-sm">
                                <label style="font-size:0.78rem;font-weight:600;">Broadcast-Mitteilung *</label>
                                <textarea name="message" id="broadcast-message" rows="3" class="form-control form-control-sm" placeholder="Verständliche Zusammenfassung für C-Level, Anwender &amp; Kunden..." required></textarea>
                            </div>
                            <div class="form-group mb-sm">
                                <label style="font-size:0.78rem;font-weight:600;">Neuer Status (optional)</label>
                                <select name="status_update" class="form-control form-control-sm" style="font-size:0.8rem;">
                                    <option value="">Status beibehalten (<?= e($incident->currentStatus->label()) ?>)</option>
                                    <?php foreach ($statuses as $st): ?>
                                        <?php if ($st !== $incident->currentStatus): ?>
                                            <option value="<?= e($st->value) ?>"><?= e($st->label()) ?></option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group mb-sm">
                                <label style="font-size:0.78rem;font-weight:600;">Nächster Broadcast fällig in:</label>
                                <select name="next_broadcast_minutes" class="form-control form-control-sm" style="font-size:0.8rem;">
                                    <option value="15">15 Minuten</option>
                                    <option value="30" selected>30 Minuten</option>
                                    <option value="60">60 Minuten</option>
                                    <option value="120">2 Stunden</option>
                                </select>
                            </div>
                            <div style="display:flex;flex-direction:column;gap:0.3rem;margin-bottom:0.75rem;font-size:0.75rem;">
                                <label style="display:flex;align-items:center;gap:0.3rem;">
                                    <input type="checkbox" name="sync_status_page" value="1" checked> Status-Page Banner schalten
                                </label>
                                <label style="display:flex;align-items:center;gap:0.3rem;">
                                    <input type="checkbox" name="broadcast_webhook" value="1" checked> Krisen-Channel (Teams/Slack) alarmieren
                                </label>
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm btn-block">
                                <?= svg_icon('forward') ?> Broadcast versenden
                            </button>
                        </form>
                    </div>
                </section>
            <?php endif; ?>

            <!-- Swarm Team (Krisenteam) -->
            <section class="card">
                <div class="card-header flex-between" style="padding:0.75rem 1rem;">
                    <strong><?= svg_icon('users') ?> Swarm-Krisenteam</strong>
                    <span class="badge badge-neutral"><?= e(count($responders)) ?></span>
                </div>
                <div style="padding:1rem;">
                    <div style="display:flex;flex-direction:column;gap:0.5rem;margin-bottom:1rem;">
                        <?php foreach ($responders as $resp): ?>
                            <div style="display:flex;justify-content:space-between;align-items:center;padding:0.4rem 0.6rem;background:var(--bg-body);border-radius:var(--radius);font-size:0.82rem;">
                                <div>
                                    <div style="font-weight:600;"><?= e($resp->userName ?? 'User #' . $resp->userId) ?></div>
                                    <span class="badge <?= e($resp->roleInIncident->badgeClass()) ?>" style="font-size:0.7rem;padding:1px 5px;">
                                        <?= e($resp->roleInIncident->label()) ?>
                                    </span>
                                </div>
                                <?php if ($isCommander && $resp->userId !== $incident->commanderUserId): ?>
                                    <form method="post" action="/major-incidents/<?= e($incident->id) ?>/responders/<?= e($resp->userId) ?>/delete" data-confirm="Mitglied wirklich aus dem Team entfernen?" data-confirm-title="Mitglied entfernen">
                                        <input type="hidden" name="_csrf_token" value="<?= e(\App\Core\Session::getCsrfToken()) ?>">
                                        <button type="submit" class="btn btn-outline btn-xs text-danger" title="Entfernen">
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
                            <label style="font-size:0.78rem;font-weight:600;margin-bottom:0.3rem;display:block;">Mitglied hinzuziehen:</label>
                            <div style="display:flex;flex-direction:column;gap:0.4rem;">
                                <select name="user_id" class="form-control form-control-sm" style="font-size:0.8rem;" required>
                                    <option value="">– Bearbeiter wählen –</option>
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
                                    <?= svg_icon('plus') ?> Zuweisen
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>
</div>

<script>
/**
 * War-Room Polling für Echtzeit-Synchronisation
 */
let currentSort = '<?= e($currentSort ?? 'pinned_first') ?>';
let lastEntryCount = <?= (int) count($timeline) ?>;
const isCommander = <?= $isCommander ? 'true' : 'false' ?>;
const csrfToken = '<?= e(\App\Core\Session::getCsrfToken()) ?>';
const miId = '<?= e($incident->id) ?>';

function changeTimelineSort(newSort) {
    currentSort = newSort;
    fetchTimelineUpdates(true);
}

function fetchTimelineUpdates(isManual = false) {
    if (!miId) return;

    fetch('/api/major-incidents/' + miId + '/timeline?sort=' + encodeURIComponent(currentSort))
        .then(response => response.json())
        .then(res => {
            if (res.success && Array.isArray(res.data)) {
                if (res.count !== lastEntryCount || isManual) {
                    renderTimeline(res.data);
                    lastEntryCount = res.count;
                    const badge = document.getElementById('timeline-count');
                    if (badge) badge.innerText = res.count + ' Einträge';
                }
            }
        })
        .catch(err => {
            console.warn('War-Room Sync Error:', err);
        });
}

function renderTimeline(entries) {
    const container = document.getElementById('timeline-container');
    if (!container) return;

    if (entries.length === 0) {
        container.innerHTML = '<div class="text-muted" style="text-align:center;padding:2rem;" id="timeline-empty-hint">Noch keine Ereignisse dokumentiert.</div>';
        return;
    }

    let html = '';
    entries.forEach(entry => {
        const borderCol = entry.is_pinned ? 'var(--danger)' : 'var(--border-color)';
        const bgCol = entry.is_pinned ? 'rgba(239, 68, 68, 0.04)' : 'var(--bg-body)';

        let pinButtonHtml = '';
        if (isCommander) {
            const nextPinned = entry.is_pinned ? '0' : '1';
            const pinLabel = entry.is_pinned ? 'Entpinnen' : 'Pin';
            const pinTitle = entry.is_pinned ? 'Pin lösen' : 'Eintrag anpinnen';
            pinButtonHtml = `
                <form method="post" action="/major-incidents/${miId}/timeline/${entry.id}/pin" style="display:inline;">
                    <input type="hidden" name="_csrf_token" value="${csrfToken}">
                    <input type="hidden" name="is_pinned" value="${nextPinned}">
                    <button type="submit" class="btn btn-xs btn-outline" style="padding:1px 5px;font-size:0.7rem;" title="${pinTitle}">
                        ${pinLabel}
                    </button>
                </form>
            `;
        }

        html += `
            <div class="timeline-item-card" data-entry-id="${entry.id}" style="border-left:4px solid ${borderCol};background:${bgCol};padding:0.75rem 1rem;border-radius:var(--radius);border-top:1px solid var(--border-color);border-right:1px solid var(--border-color);border-bottom:1px solid var(--border-color);">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:0.35rem;font-size:0.78rem;">
                    <div style="display:flex;align-items:center;gap:0.4rem;">
                        <span class="badge ${entry.badge_class}" style="font-size:0.72rem;padding:2px 6px;">
                            ${entry.type_label}
                        </span>
                        <strong>${escapeHtml(entry.user_name)}</strong>
                        ${entry.is_pinned ? '<span class="badge badge-danger" style="font-size:0.68rem;">Gepinnt</span>' : ''}
                    </div>
                    <div style="display:flex;align-items:center;gap:0.5rem;">
                        <span class="text-muted">${entry.time_human} Uhr</span>
                        ${pinButtonHtml}
                    </div>
                </div>
                <div style="font-size:0.88rem;white-space:pre-wrap;line-height:1.45;">${escapeHtml(entry.message)}</div>
            </div>
        `;
    });
    container.innerHTML = html;
}

function escapeHtml(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

// Polling-Intervall: alle 10 Sekunden
setInterval(() => {
    fetchTimelineUpdates(false);
}, 10000);
</script>
