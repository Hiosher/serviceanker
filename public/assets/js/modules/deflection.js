/**
 * Ticket Deflection (Meilenstein 4)
 * Asynchrone Vorschläge aus der Wissensdatenbank während der Titeleingabe
 */
import { t } from './i18n.js';
export function initTicketDeflection(inputSelector = '#title', containerSelector = '#deflection-suggestions') {
    const titleInput = document.querySelector(inputSelector);
    const container = document.querySelector(containerSelector);

    if (!titleInput || !container) {
        return;
    }

    let debounceTimer = null;

    titleInput.addEventListener('input', () => {
        clearTimeout(debounceTimer);
        const query = titleInput.value.trim();

        if (query.length < 3) {
            container.innerHTML = '';
            container.style.display = 'none';
            return;
        }

        debounceTimer = setTimeout(async () => {
            try {
                const response = await fetch(`/api/deflection?q=${encodeURIComponent(query)}`);
                if (!response.ok) {
                    return;
                }

                const json = await response.json();
                if (json.success && json.data && json.data.suggestions && json.data.suggestions.length > 0) {
                    renderSuggestions(container, json.data.suggestions);
                } else {
                    container.innerHTML = '';
                    container.style.display = 'none';
                }
            } catch (err) {
                console.debug('Deflection fetch error:', err);
            }
        }, 300);
    });
}

function renderSuggestions(container, suggestions) {
    let html = `
        <div class="deflection-box card deflection-card">
            <div class="deflection-header">
                <strong>${escapeHtml(t('deflection.heading', {}, 'Vorschläge aus der Wissensdatenbank'))}</strong>
                <button type="button" class="alert-dismiss-btn btn-deflection-close" aria-label="${escapeHtml(t('common.close', {}, 'Schließen'))}"><svg class="icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
            </div>
            <div class="deflection-body">
                <ul class="deflection-list">
    `;

    suggestions.forEach(item => {
        html += `
            <li class="deflection-item">
                <div class="deflection-item-head">
                    <span class="badge badge-info">${escapeHtml(item.category)}</span>
                    <a href="/kb/${encodeURIComponent(item.slug)}" target="_blank" rel="noopener" class="text-bold">
                        ${escapeHtml(item.title)} <svg class="icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                    </a>
                </div>
                <div class="deflection-snippet">${escapeHtml(item.snippet)}</div>
            </li>
        `;
    });

    html += `
                </ul>
            </div>
        </div>
    `;

    container.innerHTML = html;
    container.style.display = 'block';
    container.querySelector('.btn-deflection-close')?.addEventListener('click', () => {
        const box = container.querySelector('.deflection-box');
        if (box) {
            box.style.display = 'none';
        }
    });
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
