/**
 * Smart Search & Ticket Deflection (F-012)
 * Hybride Live-Vorschläge (KB & Katalog) mit Tastaturnavigation und 1-Klick-Feedback
 */
import { t } from './i18n.js';

export function initSmartSearch(
    inputSelector = '#smart-search-input',
    dropdownSelector = '#smart-search-dropdown',
    spinnerSelector = '#smart-search-spinner'
) {
    const input = document.querySelector(inputSelector);
    const dropdown = document.querySelector(dropdownSelector);
    const spinner = document.querySelector(spinnerSelector);

    if (!input || !dropdown) {
        return;
    }

    let debounceTimer = null;
    let selectedIndex = -1;
    let currentResults = [];
    let isTracking = false;

    // Quick Topic Buttons
    document.querySelectorAll('.quick-topic-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const query = btn.dataset.query || btn.textContent.trim();
            input.value = query;
            input.focus();
            triggerSearch(query);
        });
    });

    input.addEventListener('input', () => {
        clearTimeout(debounceTimer);
        const query = input.value.trim();

        if (query.length < 2) {
            closeDropdown();
            return;
        }

        debounceTimer = setTimeout(() => {
            triggerSearch(query);
        }, 300);
    });

    input.addEventListener('keydown', (e) => {
        const items = dropdown.querySelectorAll('.search-result-item');
        if (items.length === 0 || dropdown.style.display === 'none') {
            if (e.key === 'Escape') {
                closeDropdown();
            }
            return;
        }

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            selectedIndex = (selectedIndex + 1) % items.length;
            updateSelection(items);
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            selectedIndex = (selectedIndex - 1 + items.length) % items.length;
            updateSelection(items);
        } else if (e.key === 'Enter') {
            if (selectedIndex >= 0 && items[selectedIndex]) {
                e.preventDefault();
                items[selectedIndex].click();
            }
        } else if (e.key === 'Escape') {
            closeDropdown();
        }
    });

    // Klick außerhalb schließt das Dropdown
    document.addEventListener('click', (e) => {
        if (!input.contains(e.target) && !dropdown.contains(e.target)) {
            closeDropdown();
        }
    });

    // Ereignisdelegation ohne Inline-Event-Handler (CWE-79 / GUI-Richtlinie)
    dropdown.addEventListener('click', (e) => {
        const resolveBtn = e.target.closest('.btn-deflection-resolve');
        if (resolveBtn) {
            e.preventDefault();
            e.stopPropagation();
            const kbId = Number(resolveBtn.dataset.kbId || 0);
            const query = resolveBtn.dataset.query || '';
            if (kbId > 0) {
                window.ServiceAnkerResolveKb(resolveBtn, kbId, query);
            }
            return;
        }

        const kbCard = e.target.closest('.smart-search-kb-card');
        if (kbCard) {
            const safeUrl = sanitizeClientUrl(kbCard.dataset.actionUrl || '');
            if (safeUrl !== '#') {
                window.open(safeUrl, '_blank', 'noopener,noreferrer');
            }
            return;
        }

        const serviceCard = e.target.closest('.smart-search-service-card');
        if (serviceCard) {
            const serviceId = Number(serviceCard.dataset.id || 0);
            const safeUrl = sanitizeClientUrl(serviceCard.dataset.actionUrl || '');
            const query = serviceCard.dataset.query || '';
            if (serviceId > 0 && safeUrl !== '#') {
                window.ServiceAnkerSelectService(serviceId, safeUrl, query);
            }
            return;
        }

        const fallbackLink = e.target.closest('.smart-search-fallback-link');
        if (fallbackLink) {
            window.ServiceAnkerTrackIncidentFallback(fallbackLink.dataset.query || '');
        }
    });

    async function triggerSearch(query) {
        if (spinner) spinner.style.display = 'inline';

        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const res = await fetch(`/api/smart-search?q=${encodeURIComponent(query)}`, {
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-Token': csrfToken
                }
            });

            if (!res.ok) {
                closeDropdown();
                return;
            }

            const json = await res.json();
            if (json.success && json.data) {
                renderDropdown(json.data, query);
            } else {
                closeDropdown();
            }
        } catch (err) {
            console.debug('Smart search error:', err);
            closeDropdown();
        } finally {
            if (spinner) spinner.style.display = 'none';
        }
    }

    function renderDropdown(data, query) {
        const kbArticles = data.kb_articles || [];
        const services = data.services || [];
        const hasKb = kbArticles.length > 0;
        const hasServices = services.length > 0;
        const fallbackUrl = data.fallback_incident_url || `/tickets/create-incident?title=${encodeURIComponent(query)}`;

        if (!hasKb && !hasServices) {
            const safeFallbackUrl = sanitizeClientUrl(fallbackUrl);
            const pre = escapeHtml(t('smart_search.no_results_pre', {}, 'Keine passenden Einträge für'));
            const post = escapeHtml(t('smart_search.no_results_post', {}, 'gefunden.'));
            const reportLabel = escapeHtml(t('smart_search.report_incident', {}, 'Störung melden'));
            const arrowRightSvg = '<svg class="icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>';
            dropdown.innerHTML = `
                <div style="padding:1.5rem;text-align:center;color:var(--text-muted);">
                    <p style="margin:0 0 1rem;font-size:0.95rem;">
                        ${pre} <em>„${escapeHtml(query)}“</em> ${post}
                    </p>
                    <a href="${escapeHtml(safeFallbackUrl)}" class="btn btn-primary btn-sm search-result-item smart-search-fallback-link" data-query="${escapeHtml(query)}" style="text-decoration:none;">
                        ${reportLabel} ${arrowRightSvg}
                    </a>
                </div>
            `;
            dropdown.style.display = 'block';
            selectedIndex = 0;
            return;
        }

        const arrowRightSvg = '<svg class="icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>';

        let html = '';

        // KI Intent-Hinweis falls erkannt
        if (data.llm_enhanced && (data.detected_intent || (data.extracted_keywords && data.extracted_keywords.length > 0))) {
            const intentLabel = data.detected_intent === 'incident'
                ? t('smart_search.intent_incident', {}, 'Störung vermutet')
                : (data.detected_intent === 'service_request'
                    ? t('smart_search.intent_request', {}, 'Anfrage vermutet')
                    : t('smart_search.intent_analyzed', {}, 'Analysiert'));
            const kwList = data.extracted_keywords && data.extracted_keywords.length > 0 ? data.extracted_keywords.join(', ') : '';
            const aiBadgeLabel = escapeHtml(t('smart_search.ai_badge', {}, 'KI-Analyse'));
            html += `
                <div style="background:var(--bg-input);padding:0.45rem 1rem;border-bottom:1px solid var(--border-color);font-size:0.78rem;color:var(--text-muted);display:flex;justify-content:space-between;align-items:center;">
                    <span class="inline-cluster gap-xs"><span class="badge badge-info">${aiBadgeLabel}</span> <strong>${escapeHtml(t('smart_search.detected_prefix', {}, 'Erkannt:'))}</strong> ${escapeHtml(intentLabel)}</span>
                    ${kwList ? `<span>${escapeHtml(t('smart_search.tags_prefix', {}, 'Tags:'))} <em>${escapeHtml(kwList)}</em></span>` : ''}
                </div>
            `;
        }

        html += `<div style="display:grid;grid-template-columns:${hasKb && hasServices ? '1fr 1fr' : '1fr'};gap:0;">`;

        // 1. Spalte: Wissensdatenbank (Self-Service)
        if (hasKb) {
            const kbHeading = escapeHtml(t('smart_search.kb_heading', {}, 'Wissensdatenbank'));
            const kbFallback = t('smart_search.kb_badge_fallback', {}, 'Wissen');
            const resolvedLabel = escapeHtml(t('smart_search.btn_resolved', {}, 'Problem gelöst'));
            html += `
                <div style="padding:1rem;border-right:${hasKb && hasServices ? '1px solid var(--border-color)' : 'none'};">
                    <div style="font-size:0.78rem;font-weight:700;text-transform:uppercase;color:var(--text-muted);margin-bottom:0.75rem;display:flex;align-items:center;gap:0.4rem;">
                        ${kbHeading}
                    </div>
                    <div class="list-stack" style="display:flex;flex-direction:column;gap:0.6rem;">
            `;

            kbArticles.forEach((art) => {
                const safeActionUrl = sanitizeClientUrl(art.action_url || '');
                html += `
                    <div class="search-result-item card smart-search-kb-card" data-type="kb" data-id="${Number(art.id)}" data-action-url="${escapeHtml(safeActionUrl)}" style="padding:0.75rem;border:1px solid var(--border-color);border-radius:6px;transition:all 0.15s;cursor:pointer;background:var(--bg-surface);">
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:0.5rem;">
                            <div style="font-weight:600;font-size:0.95rem;color:var(--primary);">
                                ${escapeHtml(art.title)} <svg class="icon" style="width:13px;height:13px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                            </div>
                            <span class="badge badge-info" style="font-size:0.7rem;">${escapeHtml(art.category || kbFallback)}</span>
                        </div>
                        <div style="font-size:0.82rem;color:var(--text-muted);margin-top:0.25rem;line-height:1.4;">
                            ${escapeHtml(art.snippet)}
                        </div>
                        <div style="margin-top:0.5rem;padding-top:0.4rem;border-top:1px dashed var(--border-color);display:flex;justify-content:flex-end;">
                            <button type="button" class="btn btn-sm btn-outline btn-deflection-resolve" data-kb-id="${Number(art.id)}" data-query="${escapeHtml(query)}"
                                    style="font-size:0.75rem;padding:0.2rem 0.5rem;color:var(--success);border-color:var(--success);background:var(--success-light);">
                                ${resolvedLabel}
                            </button>
                        </div>
                    </div>
                `;
            });

            html += `</div></div>`;
        }

        // 2. Spalte: Service-Katalog-Leistungen
        if (hasServices) {
            const catHeading = escapeHtml(t('smart_search.catalog_heading', {}, 'Servicekatalog'));
            const catFallback = t('smart_search.catalog_badge_fallback', {}, 'Katalog');
            const selectLabel = escapeHtml(t('smart_search.btn_select', {}, 'Auswählen'));
            html += `
                <div style="padding:1rem;">
                    <div style="font-size:0.78rem;font-weight:700;text-transform:uppercase;color:var(--text-muted);margin-bottom:0.75rem;display:flex;align-items:center;gap:0.4rem;">
                        ${catHeading}
                    </div>
                    <div class="list-stack" style="display:flex;flex-direction:column;gap:0.6rem;">
            `;

            services.forEach((srv) => {
                const safeActionUrl = sanitizeClientUrl(srv.action_url || '');
                html += `
                    <div class="search-result-item card smart-search-service-card" data-type="service" data-id="${Number(srv.id)}" data-action-url="${escapeHtml(safeActionUrl)}" data-query="${escapeHtml(query)}" style="padding:0.75rem;border:1px solid var(--border-color);border-radius:6px;transition:all 0.15s;cursor:pointer;background:var(--bg-surface);">
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:0.5rem;">
                            <div style="font-weight:600;font-size:0.95rem;color:var(--text-main);">
                                ${escapeHtml(srv.title)}
                            </div>
                            <span class="badge badge-neutral" style="font-size:0.7rem;">${escapeHtml(srv.category || catFallback)}</span>
                        </div>
                        <div style="font-size:0.82rem;color:var(--text-muted);margin-top:0.25rem;line-height:1.4;">
                            ${escapeHtml(srv.snippet)}
                        </div>
                        <div style="margin-top:0.4rem;font-size:0.78rem;color:var(--primary);font-weight:500;">
                            ${selectLabel} ${arrowRightSvg}
                        </div>
                    </div>
                `;
            });

            html += `</div></div>`;
        }

        html += `</div>`;

        // Footer: 1-Klick-Incident-Fallback
        const safeFallbackUrl = sanitizeClientUrl(fallbackUrl);
        html += `
            <div style="background:var(--bg-input);padding:0.85rem 1.25rem;border-top:1px solid var(--border-color);display:flex;justify-content:space-between;align-items:center;font-size:0.88rem;">
                <span style="color:var(--text-muted);">${escapeHtml(t('smart_search.nothing_found_footer', {}, 'Nichts Passendes dabei?'))}</span>
                <a href="${escapeHtml(safeFallbackUrl)}" class="btn btn-outline btn-sm search-result-item smart-search-fallback-link" data-query="${escapeHtml(query)}" style="border-color:var(--border-input);font-weight:600;">
                    ${escapeHtml(t('smart_search.report_incident', {}, 'Störung melden'))} ${arrowRightSvg}
                </a>
            </div>
        `;

        dropdown.innerHTML = html;
        dropdown.style.display = 'block';
        selectedIndex = -1;
    }

    function updateSelection(items) {
        items.forEach((item, i) => {
            if (i === selectedIndex) {
                item.style.borderColor = 'var(--primary)';
                item.style.boxShadow = '0 0 0 2px var(--primary-light)';
                item.scrollIntoView({ block: 'nearest' });
            } else {
                item.style.borderColor = 'var(--border-color)';
                item.style.boxShadow = 'none';
            }
        });
    }

    function closeDropdown() {
        dropdown.innerHTML = '';
        dropdown.style.display = 'none';
        selectedIndex = -1;
    }
}

// Globale Aktionen für Klicks auf KB, Services und Incident-Fallback
window.ServiceAnkerResolveKb = async function(btn, kbId, query) {
    btn.disabled = true;
    btn.innerHTML = `<svg class="icon icon-spin" style="width:14px;height:14px;vertical-align:-2px;margin-right:4px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg> ${escapeHtml(t('smart_search.saving', {}, 'Speichere...'))}`;

    try {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        await fetch('/api/deflection/track', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify({
                _csrf_token: csrfToken,
                search_query: query,
                result_action: 'resolved_by_kb',
                matched_kb_article_id: kbId
            })
        });

        const card = btn.closest('.search-result-item');
        if (card) {
            card.style.background = 'var(--success-light)';
            card.style.borderColor = 'var(--success)';
            card.innerHTML = `
                <div style="color:var(--success);padding:0.5rem 0;text-align:center;">
                    <div style="font-size:1.1rem;font-weight:700;display:flex;align-items:center;justify-content:center;gap:0.4rem;">
                        <svg class="icon" style="width:18px;height:18px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                        <span>${escapeHtml(t('smart_search.great_heading', {}, 'Wunderbar!'))}</span>
                    </div>
                    <div style="font-size:0.85rem;margin-top:0.25rem;">
                        ${escapeHtml(t('smart_search.deflection_thanks', {}, 'Vielen Dank für deine Rückmeldung. Es wurde kein Support-Ticket erforderlich.'))}
                    </div>
                </div>
            `;
        }
    } catch (e) {
        console.error('Deflection tracking error:', e);
        btn.innerHTML = `<svg class="icon" style="width:14px;height:14px;vertical-align:-2px;margin-right:4px;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg> ${escapeHtml(t('smart_search.marked_resolved', {}, 'Gelöst vermerkt'))}`;
    }
};

window.ServiceAnkerSelectService = async function(serviceId, url, query) {
    const safeUrl = sanitizeClientUrl(url);
    if (safeUrl === '#') {
        return;
    }
    try {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        fetch('/api/deflection/track', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            body: JSON.stringify({
                _csrf_token: csrfToken,
                search_query: query,
                result_action: 'service_selected',
                matched_catalog_item_id: serviceId
            })
        });
    } catch (e) {
        // silent
    }
    window.location.href = safeUrl;
};

window.ServiceAnkerTrackIncidentFallback = function(query) {
    try {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        navigator.sendBeacon('/api/deflection/track', new Blob([JSON.stringify({
            _csrf_token: csrfToken,
            search_query: query,
            result_action: 'incident_created'
        })], { type: 'application/json' }));
    } catch (e) {
        // silent
    }
};

function sanitizeClientUrl(rawUrl) {
    if (typeof rawUrl !== 'string') {
        return '#';
    }
    const url = rawUrl.trim();
    if (url === '' || /[\x00-\x1F\x7F]/.test(url)) {
        return '#';
    }
    if (url.startsWith('/') && !url.startsWith('//') && !url.startsWith('/\\') && !/^\/%5c/i.test(url)) {
        return url;
    }
    if (/^https?:\/\//i.test(url)) {
        return url;
    }
    return '#';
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
