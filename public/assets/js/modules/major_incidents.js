/**
 * ServiceAnker – Major Incident Management (War-Room Echtzeit-Synchronisation)
 */

import { t } from './i18n.js';

function escapeHtml(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta && meta.content) return meta.content;
    const input = document.querySelector('input[name="_csrf_token"]');
    return input ? input.value : '';
}

export function initMajorIncidents() {
    const root = document.getElementById('war-room-root');
    if (!root) return;

    const miId = root.dataset.miId || '';
    if (!miId) return;

    let currentSort = root.dataset.currentSort || 'pinned_first';
    let lastEntryCount = parseInt(root.dataset.entryCount || '0', 10);
    const isCommander = root.dataset.isCommander === '1';
    const csrfToken = getCsrfToken();

    function renderTimeline(entries) {
        const container = document.getElementById('timeline-container');
        if (!container) return;

        if (entries.length === 0) {
            container.innerHTML = `<div class="text-muted text-center" style="padding:2rem;" id="timeline-empty-hint">${escapeHtml(t('major_incidents.empty_timeline', {}, 'Noch keine Ereignisse dokumentiert.'))}</div>`;
            return;
        }

        let html = '';
        entries.forEach((entry) => {
            const pinnedClass = entry.is_pinned ? ' is-pinned' : '';
            let pinButtonHtml = '';

            if (isCommander) {
                const nextPinned = entry.is_pinned ? '0' : '1';
                const pinLabel = entry.is_pinned
                    ? t('major_incidents.btn_unpin', {}, 'Entpinnen')
                    : t('major_incidents.btn_pin', {}, 'Pin');
                const pinTitle = entry.is_pinned
                    ? t('major_incidents.title_unpin', {}, 'Pin lösen')
                    : t('major_incidents.title_pin', {}, 'Eintrag anpinnen');
                pinButtonHtml = `
                    <form method="post" action="/major-incidents/${encodeURIComponent(miId)}/timeline/${encodeURIComponent(entry.id)}/pin" style="display:inline;">
                        <input type="hidden" name="_csrf_token" value="${escapeHtml(csrfToken)}">
                        <input type="hidden" name="is_pinned" value="${nextPinned}">
                        <button type="submit" class="btn btn-xs btn-outline" style="padding:1px 5px;font-size:0.7rem;" title="${escapeHtml(pinTitle)}">
                            ${escapeHtml(pinLabel)}
                        </button>
                    </form>
                `;
            }

            const pinnedBadge = entry.is_pinned
                ? `<span class="badge badge-danger" style="font-size:0.68rem;">${escapeHtml(t('major_incidents.badge_pinned', {}, 'Gepinnt'))}</span>`
                : '';
            const timeLabel = t('major_incidents.time_suffix', { time: entry.time_human || '' }, `${entry.time_human || ''} Uhr`);

            html += `
                <div class="timeline-item-card war-room-timeline-item${pinnedClass}" data-entry-id="${escapeHtml(entry.id)}">
                    <div class="flex-between" style="margin-bottom:0.35rem;font-size:0.78rem;">
                        <div style="display:flex;align-items:center;gap:0.4rem;">
                            <span class="badge ${escapeHtml(entry.badge_class)}" style="font-size:0.72rem;padding:2px 6px;">
                                ${escapeHtml(entry.type_label)}
                            </span>
                            <strong>${escapeHtml(entry.user_name)}</strong>
                            ${pinnedBadge}
                        </div>
                        <div style="display:flex;align-items:center;gap:0.5rem;">
                            <span class="text-muted">${escapeHtml(timeLabel)}</span>
                            ${pinButtonHtml}
                        </div>
                    </div>
                    <div style="font-size:0.88rem;white-space:pre-wrap;line-height:1.45;">${escapeHtml(entry.message)}</div>
                </div>
            `;
        });
        container.innerHTML = html;
    }

    function fetchTimelineUpdates(isManual = false) {
        fetch('/api/major-incidents/' + encodeURIComponent(miId) + '/timeline?sort=' + encodeURIComponent(currentSort))
            .then((response) => response.json())
            .then((res) => {
                if (res && res.success && Array.isArray(res.data)) {
                    if (res.count !== lastEntryCount || isManual) {
                        renderTimeline(res.data);
                        lastEntryCount = res.count;
                        const badge = document.getElementById('timeline-count');
                        if (badge) {
                            badge.innerText = res.count === 1
                                ? t('major_incidents.entries_count_one', {}, '1 Eintrag')
                                : t('major_incidents.entries_count_other', { count: res.count }, `${res.count} Einträge`);
                        }
                    }
                }
            })
            .catch((err) => {
                console.warn('War-Room Sync Error:', err);
            });
    }

    const sortSelect = document.getElementById('timeline-sort-select');
    if (sortSelect) {
        sortSelect.addEventListener('change', () => {
            currentSort = sortSelect.value || 'pinned_first';
            fetchTimelineUpdates(true);
        });
    }

    const refreshBtn = document.getElementById('btn-war-room-refresh');
    if (refreshBtn) {
        refreshBtn.addEventListener('click', () => {
            fetchTimelineUpdates(true);
        });
    }

    const WAR_ROOM_POLL_INTERVAL_MS = 15000;
    const pollIntervalId = window.setInterval(() => {
        if (!document.hidden) {
            fetchTimelineUpdates(false);
        }
    }, WAR_ROOM_POLL_INTERVAL_MS);

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            fetchTimelineUpdates(false);
        }
    });

    window.addEventListener('beforeunload', () => {
        window.clearInterval(pollIntervalId);
    });
}
