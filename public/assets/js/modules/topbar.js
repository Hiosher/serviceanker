import { apiRequest } from './api.js';
import { t } from './i18n.js';
import { confirm, toast } from './modal.js';

let quickLinksCache = [];
let selectedSearchIndex = -1;
let searchDebounceTimer = null;

export function initTopbar() {
    initGlobalSearch();
    initQuickLinks();
}

function initGlobalSearch() {
    const trigger = document.getElementById('global-search-trigger');
    const modal = document.getElementById('global-search-modal');
    const input = document.getElementById('global-search-input');
    const closeBtn = document.getElementById('global-search-close-btn');
    const resultsContainer = document.getElementById('global-search-results');

    if (!modal || !input) return;

    let activeSearchSeq = 0;

    function openModal() {
        clearTimeout(searchDebounceTimer);
        activeSearchSeq++;
        modal.style.display = 'flex';
        input.value = '';
        selectedSearchIndex = -1;
        resultsContainer.innerHTML = `<div class="spotlight-hint">${escapeHtml(t('topbar.search_min_chars', {}, 'Gib mindestens 2 Zeichen ein, um aktive und für dich freigegebene Module zu durchsuchen.'))}</div>`;
        setTimeout(() => input.focus(), 50);
    }

    function closeModal() {
        clearTimeout(searchDebounceTimer);
        activeSearchSeq++;
        modal.style.display = 'none';
        selectedSearchIndex = -1;
    }

    if (trigger) {
        trigger.addEventListener('click', openModal);
    }

    if (closeBtn) {
        closeBtn.addEventListener('click', closeModal);
    }

    modal.addEventListener('click', (e) => {
        if (e.target === modal) {
            closeModal();
        }
    });

    window.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && String(e.key || '').toLowerCase() === 'k') {
            e.preventDefault();
            if (modal.style.display === 'flex') {
                closeModal();
            } else {
                openModal();
            }
        } else if (e.key === 'Escape' && modal.style.display === 'flex') {
            closeModal();
        }
    });

    input.addEventListener('input', () => {
        clearTimeout(searchDebounceTimer);
        const requestSeq = ++activeSearchSeq;
        const query = input.value.trim();

        if (query.length < 2) {
            selectedSearchIndex = -1;
            resultsContainer.innerHTML = `<div class="spotlight-hint">${escapeHtml(t('topbar.search_min_chars', {}, 'Gib mindestens 2 Zeichen ein, um aktive und für dich freigegebene Module zu durchsuchen.'))}</div>`;
            return;
        }

        resultsContainer.innerHTML = `<div class="spotlight-loading"><svg class="icon icon-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg> ${escapeHtml(t('topbar.search_loading', {}, 'Suche läuft...'))}</div>`;

        searchDebounceTimer = setTimeout(async () => {
            try {
                const data = await apiRequest('/api/search/global?q=' + encodeURIComponent(query));
                if (requestSeq !== activeSearchSeq || input.value.trim().length < 2) {
                    return;
                }
                renderSearchResults(data, query);
            } catch (err) {
                if (requestSeq !== activeSearchSeq) {
                    return;
                }
                resultsContainer.innerHTML = `<div class="spotlight-error">${escapeHtml(t('topbar.search_error_prefix', {}, 'Fehler bei der Suche:'))} ${escapeHtml(err.message)}</div>`;
            }
        }, 150);
    });

    input.addEventListener('keydown', (e) => {
        if (e.isComposing) return;
        const items = resultsContainer.querySelectorAll('.spotlight-result-item');
        if (!items.length) return;

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            selectedSearchIndex = (selectedSearchIndex + 1) % items.length;
            updateSelection(items);
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            selectedSearchIndex = (selectedSearchIndex - 1 + items.length) % items.length;
            updateSelection(items);
        } else if (e.key === 'Enter') {
            e.preventDefault();
            if (selectedSearchIndex >= 0 && selectedSearchIndex < items.length) {
                const targetLink = items[selectedSearchIndex].getAttribute('href');
                if (targetLink) {
                    window.location.href = targetLink;
                }
            }
        }
    });

    function updateSelection(items) {
        items.forEach((item, index) => {
            if (index === selectedSearchIndex) {
                item.classList.add('is-selected');
                item.scrollIntoView({ block: 'nearest' });
            } else {
                item.classList.remove('is-selected');
            }
        });
    }

    function renderSearchResults(data, query) {
        selectedSearchIndex = -1;
        const categories = data?.categories || {};
        const catKeys = Object.keys(categories);

        if (!catKeys.length || data.total_count === 0) {
            const pre = escapeHtml(t('topbar.search_no_results_pre', {}, 'Keine Treffer für'));
            const post = escapeHtml(t('topbar.search_no_results_post', {}, 'gefunden.'));
            resultsContainer.innerHTML = `<div class="spotlight-no-results">${pre} „<strong>${escapeHtml(query)}</strong>“ ${post}</div>`;
            return;
        }

        let html = '';
        for (const cat of catKeys) {
            const items = categories[cat];
            if (!items || !items.length) continue;

            html += `<div class="spotlight-category-group">`;
            html += `<div class="spotlight-category-header">${escapeHtml(cat)}</div>`;
            html += `<div class="spotlight-category-items">`;

            for (const item of items) {
                html += `
                    <a href="${escapeHtml(sanitizeClientUrl(item.url))}" class="spotlight-result-item" role="option">
                        <div class="result-icon-wrap">${renderIcon(item.icon)}</div>
                        <div class="result-content-wrap">
                            <div class="result-title-line">
                                <span class="result-title">${highlightQuery(item.title, query)}</span>
                                ${item.badge ? `<span class="badge badge-sm badge-neutral">${escapeHtml(item.badge)}</span>` : ''}
                            </div>
                            ${item.subtitle ? `<div class="result-subtitle">${escapeHtml(item.subtitle)}</div>` : ''}
                        </div>
                    </a>
                `;
            }

            html += `</div></div>`;
        }

        resultsContainer.innerHTML = html;

        // Ersten Eintrag automatisch vorselektieren
        const items = resultsContainer.querySelectorAll('.spotlight-result-item');
        if (items.length > 0) {
            selectedSearchIndex = 0;
            items[0].classList.add('is-selected');
        }
    }
}

function initQuickLinks() {
    const pinBtn = document.getElementById('topbar-pin-current-btn');
    const manageBtn = document.getElementById('quick-links-manage-trigger');
    const manageModal = document.getElementById('quick-links-manage-modal');
    const manageClose = document.getElementById('quick-links-modal-close');
    const manageList = document.getElementById('quick-links-manage-list');
    const form = document.getElementById('quick-link-form');
    const cancelEditBtn = document.getElementById('ql-cancel-edit-btn');
    const submitBtn = document.getElementById('ql-submit-btn');

    // Initiale Daten laden & Cache füllen
    loadQuickLinks();

    if (pinBtn) {
        pinBtn.addEventListener('click', async () => {
            const currentTitle = pinBtn.getAttribute('data-current-title') || document.title;
            const currentUrl = pinBtn.getAttribute('data-current-url') || window.location.pathname;
            const isPinned = pinBtn.getAttribute('data-is-pinned') === '1';

            if (isPinned) {
                // Aus Schnellzugriffen entfernen
                const existing = quickLinksCache.find(l => l.url === currentUrl);
                if (existing) {
                    try {
                        await apiRequest(`/api/quick-links/${existing.id}/delete`, { method: 'POST' });
                        pinBtn.classList.remove('is-pinned');
                        pinBtn.setAttribute('data-is-pinned', '0');
                        pinBtn.setAttribute('title', t('topbar.pin_add_title', {}, 'Aktuelle Ansicht als Schnellzugriff anheften'));
                        await loadQuickLinks();
                        toast.success(t('topbar.pin_removed', {}, 'Schnellzugriff entfernt.'));
                    } catch (err) {
                        toast.error(t('topbar.pin_remove_error', { message: err.message }, `Fehler beim Entfernen: ${err.message}`));
                    }
                }
            } else {
                // Neu anheften
                try {
                    await apiRequest('/api/quick-links', {
                        method: 'POST',
                        body: {
                            title: currentTitle.split(' – ')[0].trim(),
                            url: currentUrl,
                            icon: guessIconForUrl(currentUrl),
                        }
                    });
                    pinBtn.classList.add('is-pinned');
                    pinBtn.setAttribute('data-is-pinned', '1');
                    pinBtn.setAttribute('title', t('topbar.pin_remove_title', {}, 'Aus Schnellzugriffen entfernen'));
                    await loadQuickLinks();
                    toast.success(t('topbar.pin_added', {}, 'Als Schnellzugriff angeheftet.'));
                } catch (err) {
                    toast.error(t('topbar.pin_add_error', { message: err.message }, `Fehler beim Anheften: ${err.message}`));
                }
            }
        });
    }

    let quickLinksLastFocus = null;
    const closeManageModal = () => {
        if (!manageModal) return;
        manageModal.style.display = 'none';
        if (quickLinksLastFocus instanceof HTMLElement && document.contains(quickLinksLastFocus)) {
            quickLinksLastFocus.focus();
        }
    };

    if (manageBtn && manageModal) {
        manageBtn.addEventListener('click', () => {
            quickLinksLastFocus = document.activeElement instanceof HTMLElement ? document.activeElement : manageBtn;
            manageModal.style.display = 'flex';
            renderManageModalList();
            resetForm();
            const firstInput = manageModal.querySelector('input:not([type="hidden"]), button:not([disabled])');
            if (firstInput instanceof HTMLElement) {
                firstInput.focus();
            }
        });
    }

    if (manageClose && manageModal) {
        manageClose.addEventListener('click', closeManageModal);

        manageModal.addEventListener('click', (e) => {
            if (e.target === manageModal) {
                closeManageModal();
            }
        });

        document.addEventListener('keydown', (e) => {
            if (manageModal.style.display !== 'flex') {
                return;
            }
            if (e.key === 'Escape') {
                e.preventDefault();
                closeManageModal();
                return;
            }
            if (e.key === 'Tab') {
                const focusables = Array.from(
                    manageModal.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled])')
                ).filter((el) => el instanceof HTMLElement && el.offsetParent !== null);
                if (focusables.length === 0) return;
                const first = focusables[0];
                const last = focusables[focusables.length - 1];
                if (e.shiftKey && (document.activeElement === first || !manageModal.contains(document.activeElement))) {
                    e.preventDefault();
                    last.focus();
                } else if (!e.shiftKey && (document.activeElement === last || !manageModal.contains(document.activeElement))) {
                    e.preventDefault();
                    first.focus();
                }
            }
        });
    }

    if (form) {
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const id = document.getElementById('ql-id').value;
            const title = document.getElementById('ql-title').value.trim();
            const url = document.getElementById('ql-url').value.trim();
            const icon = document.getElementById('ql-icon').value;

            try {
                if (id) {
                    await apiRequest(`/api/quick-links/${id}/update`, {
                        method: 'POST',
                        body: { title, url, icon }
                    });
                } else {
                    await apiRequest('/api/quick-links', {
                        method: 'POST',
                        body: { title, url, icon }
                    });
                }

                resetForm();
                await loadQuickLinks();
                renderManageModalList();
                toast.success(t('topbar.quick_link_saved', {}, 'Schnellzugriff gespeichert.'));
            } catch (err) {
                toast.error(t('topbar.quick_link_save_error', { message: err.message }, `Fehler beim Speichern: ${err.message}`));
            }
        });
    }

    if (cancelEditBtn) {
        cancelEditBtn.addEventListener('click', resetForm);
    }

    function resetForm() {
        if (!form) return;
        form.reset();
        document.getElementById('ql-id').value = '';
        if (cancelEditBtn) cancelEditBtn.style.display = 'none';
        if (submitBtn) submitBtn.textContent = t('common.save', {}, 'Speichern');
    }

    async function loadQuickLinks() {
        try {
            const data = await apiRequest('/api/quick-links');
            quickLinksCache = data?.quick_links || [];
            updateTopbarChips(quickLinksCache);
            updatePinState();
        } catch {
            // Bei nicht angemeldeten Benutzern oder Fehlern silent fallback
        }
    }

    function updatePinState() {
        if (!pinBtn) return;
        const currentUrl = pinBtn.getAttribute('data-current-url') || window.location.pathname;
        const isPinned = quickLinksCache.some(l => l.url === currentUrl);
        if (isPinned) {
            pinBtn.classList.add('is-pinned');
            pinBtn.setAttribute('data-is-pinned', '1');
            pinBtn.setAttribute('title', t('topbar.pin_remove_title', {}, 'Aus Schnellzugriffen entfernen'));
        } else {
            pinBtn.classList.remove('is-pinned');
            pinBtn.setAttribute('data-is-pinned', '0');
            pinBtn.setAttribute('title', t('topbar.pin_add_title', {}, 'Aktuelle Ansicht als Schnellzugriff anheften'));
        }
    }

    function updateTopbarChips(links) {
        const container = document.getElementById('topbar-quick-links-nav');
        if (!container) return;

        const currentPath = window.location.pathname;
        let html = '';

        for (const link of links) {
            const isActive = link.url === currentPath;
            html += `
                <a href="${escapeHtml(sanitizeClientUrl(link.url))}" class="quick-link-chip${isActive ? ' active' : ''}" title="${escapeHtml(link.title)}">
                    <span class="chip-icon">${renderIcon(link.icon || 'bookmark')}</span>
                    <span class="chip-title">${escapeHtml(link.title)}</span>
                </a>
            `;
        }

        container.innerHTML = html;
    }

    function renderManageModalList() {
        if (!manageList) return;

        if (!quickLinksCache.length) {
            manageList.innerHTML = `<div class="empty-state-notice">${escapeHtml(t('topbar.quick_links_empty', {}, 'Noch keine Schnellzugriffe vorhanden. Hefte Seiten über das Stecknadel-Icon an oder erstelle unten einen neuen Eintrag.'))}</div>`;
            return;
        }

        const moveUpLabel = escapeHtml(t('topbar.move_up', {}, 'Nach oben'));
        const moveDownLabel = escapeHtml(t('topbar.move_down', {}, 'Nach unten'));
        const editLabel = escapeHtml(t('topbar.btn_edit', {}, 'Bearbeiten'));
        const deleteLabel = escapeHtml(t('common.delete', {}, 'Löschen'));

        let html = '<ul class="ql-items-list">';
        quickLinksCache.forEach((item, index) => {
            const safeId = Number.isFinite(Number(item.id)) ? String(parseInt(item.id, 10)) : '0';
            html += `
                <li class="ql-item-row" data-id="${safeId}">
                    <div class="ql-item-left">
                        <span class="ql-item-icon">${renderIcon(item.icon || 'bookmark')}</span>
                        <div class="ql-item-info">
                            <strong class="ql-item-title">${escapeHtml(item.title)}</strong>
                            <code class="ql-item-url">${escapeHtml(item.url)}</code>
                        </div>
                    </div>
                    <div class="ql-item-actions">
                        <button type="button" class="btn btn-xs btn-outline ql-btn-up" data-index="${index}" title="${moveUpLabel}" aria-label="${moveUpLabel}" ${index === 0 ? 'disabled' : ''}><svg class="icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="18 15 12 9 6 15"/></svg></button>
                        <button type="button" class="btn btn-xs btn-outline ql-btn-down" data-index="${index}" title="${moveDownLabel}" aria-label="${moveDownLabel}" ${index === quickLinksCache.length - 1 ? 'disabled' : ''}><svg class="icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg></button>
                        <button type="button" class="btn btn-xs btn-secondary ql-btn-edit" data-id="${safeId}">${editLabel}</button>
                        <button type="button" class="btn btn-xs btn-danger ql-btn-delete" data-id="${safeId}">${deleteLabel}</button>
                    </div>
                </li>
            `;
        });
        html += '</ul>';

        manageList.innerHTML = html;

        // Event-Listener für Up/Down/Edit/Delete
        manageList.querySelectorAll('.ql-btn-up').forEach(btn => {
            btn.addEventListener('click', () => moveItem(parseInt(btn.getAttribute('data-index'), 10), -1));
        });

        manageList.querySelectorAll('.ql-btn-down').forEach(btn => {
            btn.addEventListener('click', () => moveItem(parseInt(btn.getAttribute('data-index'), 10), 1));
        });

        manageList.querySelectorAll('.ql-btn-edit').forEach(btn => {
            btn.addEventListener('click', () => editItem(parseInt(btn.getAttribute('data-id'), 10)));
        });

        manageList.querySelectorAll('.ql-btn-delete').forEach(btn => {
            btn.addEventListener('click', () => deleteItem(parseInt(btn.getAttribute('data-id'), 10)));
        });
    }

    async function moveItem(index, direction) {
        const targetIndex = index + direction;
        if (targetIndex < 0 || targetIndex >= quickLinksCache.length) return;

        const temp = quickLinksCache[index];
        quickLinksCache[index] = quickLinksCache[targetIndex];
        quickLinksCache[targetIndex] = temp;

        const orderedIds = quickLinksCache.map(l => l.id);

        try {
            await apiRequest('/api/quick-links/reorder', {
                method: 'POST',
                body: { ordered_ids: orderedIds }
            });
            updateTopbarChips(quickLinksCache);
            renderManageModalList();
        } catch (err) {
            toast.error(t('topbar.quick_link_sort_error', { message: err.message }, `Fehler beim Sortieren: ${err.message}`));
        }
    }

    function editItem(id) {
        const item = quickLinksCache.find(l => l.id === id);
        if (!item || !form) return;

        document.getElementById('ql-id').value = item.id;
        document.getElementById('ql-title').value = item.title;
        document.getElementById('ql-url').value = item.url;
        document.getElementById('ql-icon').value = item.icon || 'bookmark';

        if (cancelEditBtn) cancelEditBtn.style.display = 'inline-block';
        if (submitBtn) submitBtn.textContent = t('topbar.btn_update', {}, 'Aktualisieren');
        document.getElementById('ql-title').focus();
    }

    async function deleteItem(id) {
        const ok = await confirm(t('topbar.delete_confirm', {}, 'Diesen Schnellzugriff wirklich aus der Topbar entfernen?'), {
            title: t('topbar.delete_confirm_title', {}, 'Schnellzugriff entfernen'),
            confirmText: t('topbar.btn_remove', {}, 'Entfernen'),
            type: 'danger'
        });
        if (!ok) return;

        try {
            await apiRequest(`/api/quick-links/${id}/delete`, { method: 'POST' });
            await loadQuickLinks();
            renderManageModalList();
            toast.success(t('topbar.quick_link_deleted', {}, 'Schnellzugriff gelöscht.'));
        } catch (err) {
            toast.error(t('topbar.quick_link_del_error', { message: err.message }, `Fehler beim Löschen: ${err.message}`));
        }
    }
}

function guessIconForUrl(url) {
    if (url.includes('/major-incidents')) return 'zap';
    if (url.includes('/create-request')) return 'grid';
    if (url.includes('/app-procurement')) return 'layers';
    if (url.includes('/contracts')) return 'file-text';
    if (url.includes('/licenses')) return 'package';
    if (url.includes('/tickets')) return 'ticket';
    if (url.includes('/cmdb')) return 'server';
    if (url.includes('/kb')) return 'book-open';
    if (url.includes('/users') || url.includes('/profile')) return 'users';
    if (url.includes('/changes')) return 'git-pull-request';
    if (url.includes('/problems')) return 'alert-triangle';
    if (url.includes('/irm')) return 'shield';
    if (url.includes('/status') || url.includes('/admin/services')) return 'activity';
    return 'bookmark';
}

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

function highlightQuery(text, query) {
    const escaped = escapeHtml(text);
    if (!query) return escaped;
    const cleanQ = escapeHtml(query.trim());
    if (!cleanQ) return escaped;

    const regex = new RegExp(`(${cleanQ.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')})`, 'gi');
    return escaped.replace(regex, '<mark>$1</mark>');
}

function renderIcon(iconName) {
    const iconSvgs = {
        'bookmark': '<svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>',
        'ticket': '<svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="6" width="20" height="12" rx="2"/><line x1="6" y1="12" x2="6" y2="12"/><line x1="10" y1="12" x2="18" y2="12"/></svg>',
        'server': '<svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="2" width="20" height="8" rx="2" ry="2"/><rect x="2" y="14" width="20" height="8" rx="2" ry="2"/><line x1="6" y1="6" x2="6.01" y2="6"/><line x1="6" y1="18" x2="6.01" y2="18"/></svg>',
        'book-open': '<svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>',
        'users': '<svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        'git-pull-request': '<svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="18" r="3"/><circle cx="6" cy="6" r="3"/><path d="M13 6h3a2 2 0 0 1 2 2v7"/><line x1="6" y1="9" x2="6" y2="21"/></svg>',
        'git-branch': '<svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="6" y1="3" x2="6" y2="15"/><circle cx="18" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="M18 9a9 9 0 0 1-9 9"/></svg>',
        'alert-triangle': '<svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
        'shield': '<svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
        'pin': '<svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="17" x2="12" y2="22"/><path d="M5 17h14v-1.76a2 2 0 0 0-1.11-1.79l-1.78-.9A2 2 0 0 1 15 10.76V6h1a2 2 0 0 0 0-4H8a2 2 0 0 0 0 4h1v4.76a2 2 0 0 1-1.11 1.79l-1.78.9A2 2 0 0 0 5 15.24Z"/></svg>',
        'star': '<svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>',
        'activity': '<svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>',
        'zap': '<svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>',
        'grid': '<svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>',
        'layers': '<svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/></svg>',
        'file-text': '<svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>',
        'package': '<svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>',
        'search': '<svg xmlns="http://www.w3.org/2000/svg" class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>',
    };

    return Object.prototype.hasOwnProperty.call(iconSvgs, iconName) ? iconSvgs[iconName] : iconSvgs['bookmark'];
}

