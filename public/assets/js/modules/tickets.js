/**
 * ServiceAnker – Interaktionsmodul für Ticketing & Change-Erfassung
 *
 * Bündelt clientseitige Interaktionen für:
 * - Ticket-Übersicht (Schnellsuche-Shortcut, Such-Historie, klickbare Zeilen)
 * - Störungsmeldung (Vorlagenauswahl, Prioritäts-Mapping, Kategorie-Filterung, Screenshot-Paste)
 * - Service-Anfrage (Bedingungslogik für Zusatzfelder, CMDB-Attribut-Synchronisation)
 * - Änderungsantrag / RFC (Notfall-Fast-Track, Vorlagen, Live-Konfliktprüfung, Wartungsfenster)
 * - Ticket-Detailansicht (Kommentar/E-Mail-Tabs, Zitat-/Weiterleitungs-Editor, Textbausteine & Slash-Commands, KI-Assistenten)
 */

import { t } from './i18n.js';
import { apiRequest } from './api.js';
import { toast } from './modal.js';
import { initTicketAiAssistant } from '../ticket-ai-assistant.js';

function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function parseJsonAttribute(el, attrName, fallback) {
    if (!el) return fallback;
    const raw = el.getAttribute(attrName);
    if (!raw) return fallback;
    try {
        return JSON.parse(raw);
    } catch {
        return fallback;
    }
}

function formatAttachmentSize(bytes) {
    if (!Number.isFinite(bytes) || bytes < 0) return '0 KB';
    if (bytes >= 1024 * 1024) {
        return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
    }
    return `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

export function enableScreenshotPaste(textareaId, fileInputId, previewContainerId) {
    const textarea = document.getElementById(textareaId);
    const fileInput = document.getElementById(fileInputId);
    const previewContainer = document.getElementById(previewContainerId);
    if (!textarea || !fileInput) return;

    const attachmentCard = fileInput.closest('[data-attachment-card="true"]');
    const countBadge = attachmentCard ? attachmentCard.querySelector('[data-attachment-count-badge="true"]') : null;
    const emptyHint = attachmentCard ? attachmentCard.querySelector('[data-attachment-empty-hint="true"]') : null;
    const isSidebarAttachmentCard = Boolean(attachmentCard);

    function syncAttachmentCardState(hasFile, autoOpen = false) {
        if (!isSidebarAttachmentCard) return;
        if (countBadge) {
            countBadge.textContent = hasFile ? '1' : '0';
            countBadge.classList.toggle('badge-info', hasFile);
            countBadge.classList.toggle('badge-neutral', !hasFile);
        }
        if (emptyHint) {
            emptyHint.classList.toggle('is-hidden', hasFile);
        }
        if (hasFile && autoOpen && attachmentCard instanceof HTMLDetailsElement) {
            attachmentCard.open = true;
        }
    }

    function clearPreview() {
        if (previewContainer) {
            previewContainer.innerHTML = '';
            if (isSidebarAttachmentCard) {
                previewContainer.classList.add('is-hidden');
            } else {
                previewContainer.style.display = 'none';
            }
        }
        syncAttachmentCardState(false, false);
    }

    function bindRemoveButton() {
        if (!previewContainer) return;
        const removeBtn = previewContainer.querySelector('[data-attachment-remove-btn="true"]');
        if (removeBtn) {
            removeBtn.addEventListener('click', () => {
                fileInput.value = '';
                clearPreview();
            });
        }
    }

    function renderPreview(file, source = 'selected') {
        if (!file) {
            clearPreview();
            return;
        }

        const isImage = Boolean(file.type && file.type.startsWith('image/'));
        if (!isSidebarAttachmentCard && !isImage) {
            clearPreview();
            return;
        }

        syncAttachmentCardState(true, true);
        if (!previewContainer) return;

        const sizeLabel = formatAttachmentSize(file.size);
        const sizeMetaText = source === 'pasted'
            ? t('tickets.attachment_pasted_size', { size: sizeLabel }, `${sizeLabel} (aus Zwischenablage eingefügt)`)
            : t('tickets.attachment_selected_size', { size: sizeLabel }, `${sizeLabel} (ausgewählt)`);
        const removeTitle = isImage
            ? t('tickets.screenshot_remove_title', {}, 'Screenshot entfernen')
            : t('tickets.attachment_remove_title', {}, 'Anhang entfernen');
        const removeLabel = t('tickets.attachment_remove_btn', {}, 'Entfernen');

        const renderMarkup = (thumbHtml) => {
            if (isSidebarAttachmentCard) {
                previewContainer.className = 'ticket-create-attachment-preview';
                previewContainer.classList.remove('is-hidden');
            } else {
                previewContainer.className = 'screenshot-preview-box';
                previewContainer.style.display = 'flex';
            }
            previewContainer.innerHTML = `
                ${thumbHtml}
                <div class="ticket-create-attachment-meta">
                    <div class="ticket-create-attachment-name" title="${escapeHtml(file.name)}">${escapeHtml(file.name)}</div>
                    <div class="text-muted ticket-create-attachment-size">${escapeHtml(sizeMetaText)}</div>
                </div>
                <button type="button" class="btn btn-sm btn-outline screenshot-remove-btn" data-attachment-remove-btn="true" title="${escapeHtml(removeTitle)}">
                    &times; ${escapeHtml(removeLabel)}
                </button>
            `;
            bindRemoveButton();
        };

        if (isImage) {
            const reader = new FileReader();
            reader.addEventListener('load', (e) => {
                const thumb = `<img src="${escapeHtml(e.target.result)}" alt="${escapeHtml(t('tickets.screenshot_preview_alt', {}, 'Vorschau'))}" class="screenshot-preview-img">`;
                renderMarkup(thumb);
            });
            reader.readAsDataURL(file);
        } else {
            const iconHtml = '<span class="ticket-create-attachment-icon" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l8.57-8.57A4 4 0 1 1 18 8.84l-8.59 8.57a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg></span>';
            renderMarkup(iconHtml);
        }
    }

    textarea.addEventListener('paste', (e) => {
        const clipboardData = e.clipboardData || window.clipboardData;
        if (!clipboardData || !clipboardData.items) return;

        for (let i = 0; i < clipboardData.items.length; i++) {
            const item = clipboardData.items[i];
            if (item.type.indexOf('image') !== -1) {
                const blob = item.getAsFile();
                if (!blob) continue;

                const now = new Date();
                const pad = (n) => String(n).padStart(2, '0');
                const stamp = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}_${pad(now.getHours())}-${pad(now.getMinutes())}-${pad(now.getSeconds())}`;
                const ext = blob.type.split('/')[1] || 'png';
                const filename = `screenshot_${stamp}.${ext}`;

                const file = new File([blob], filename, { type: blob.type || 'image/png' });
                try {
                    const dt = new DataTransfer();
                    dt.items.add(file);
                    fileInput.files = dt.files;
                } catch {
                    // DataTransfer nicht unterstützt
                }

                renderPreview(file, 'pasted');
                break;
            }
        }
    });

    fileInput.addEventListener('change', () => {
        if (fileInput.files && fileInput.files[0]) {
            renderPreview(fileInput.files[0], 'selected');
        } else {
            renderPreview(null);
        }
    });

    if (fileInput.files && fileInput.files[0]) {
        renderPreview(fileInput.files[0], 'selected');
    } else {
        syncAttachmentCardState(false, false);
    }
}

/**
 * Berechnet die nutzbare Höhe der rechten Ticket-Seitenleiste dynamisch anhand von
 * .app-scroll-area, oberer Position (Toolbar/Banner) und .ticket-sticky-footer,
 * damit aufgeklappte Karten beim Scrollen vollständig oberhalb der Sticky-Fußzeile erreichbar bleiben (F-115).
 */
function initTicketSidebarViewportBounds() {
    const sidebar = document.querySelector('.ticket-detail-sidebar');
    if (!(sidebar instanceof HTMLElement)) return;
    if (sidebar.dataset.sidebarBoundsInit === '1') return;
    sidebar.dataset.sidebarBoundsInit = '1';

    const scrollArea = document.querySelector('.app-scroll-area');
    const stickyFooterBar = document.querySelector('.ticket-sticky-footer');

    const updateMaxHeight = () => {
        if (window.innerWidth <= 1080) {
            sidebar.style.removeProperty('--ticket-sidebar-max-height');
            return;
        }

        const scrollRect = scrollArea instanceof HTMLElement
            ? scrollArea.getBoundingClientRect()
            : { top: 0, bottom: window.innerHeight, height: window.innerHeight };
        const stickyBarHeight = stickyFooterBar instanceof HTMLElement ? stickyFooterBar.offsetHeight : 0;

        // Effektiver Abstand der Seitenleiste ab Oberkante der .app-scroll-area (mindestens Sticky-Offset 16px)
        const visibleTopOffset = Math.max(
            16,
            Math.round(sidebar.getBoundingClientRect().top - scrollRect.top)
        );
        const bottomClearance = stickyBarHeight + 20;
        const maxPinnedHeight = Math.floor(scrollRect.height - 16 - bottomClearance);
        const availableHeight = Math.floor(scrollRect.height - visibleTopOffset - bottomClearance);
        const minUsableHeight = Math.min(300, Math.max(200, maxPinnedHeight));
        const finalHeight = Math.max(minUsableHeight, Math.min(availableHeight, maxPinnedHeight));

        if (Number.isFinite(finalHeight) && finalHeight > 0) {
            sidebar.style.setProperty('--ticket-sidebar-max-height', `${finalHeight}px`);
        }
    };

    let rafId = 0;
    const scheduleUpdate = () => {
        if (rafId) return;
        rafId = window.requestAnimationFrame(() => {
            rafId = 0;
            updateMaxHeight();
        });
    };

    updateMaxHeight();
    window.ServiceAnker?.reapplyPreservedScroll?.(sidebar);
    window.addEventListener('resize', scheduleUpdate, { passive: true });
    if (scrollArea instanceof HTMLElement) {
        scrollArea.addEventListener('scroll', scheduleUpdate, { passive: true });
    }
    if (typeof ResizeObserver !== 'undefined') {
        const ro = new ResizeObserver(scheduleUpdate);
        if (scrollArea instanceof HTMLElement) ro.observe(scrollArea);
        if (stickyFooterBar instanceof HTMLElement) ro.observe(stickyFooterBar);
    }
    document.addEventListener('click', (event) => {
        if (event.target instanceof Element && event.target.closest('[data-dismiss-alert]')) {
            scheduleUpdate();
        }
    });
}

/**
 * Öffnet bei HTML5-Validierungsfehlern automatisch zugeklappte <details.card-collapsible>-Karten,
 * damit Pflichtfelder fokussierbar bleiben und Fehlermeldungen sichtbar angezeigt werden (F-115).
 */
function initCollapsibleFormValidation(form) {
    if (!form || form.dataset.collapsibleValidationInit === '1') return;
    form.dataset.collapsibleValidationInit = '1';

    const openCardsForInvalidFields = () => {
        const closedCards = form.querySelectorAll('details.card-collapsible:not([open])');
        closedCards.forEach((card) => {
            if (card instanceof HTMLDetailsElement && card.querySelector(':invalid')) {
                card.open = true;
            }
        });
    };

    form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach((btn) => {
        btn.addEventListener('click', openCardsForInvalidFields);
    });

    form.addEventListener(
        'invalid',
        (event) => {
            const target = event.target;
            if (!(target instanceof HTMLElement)) return;
            const enclosingCard = target.closest('details.card-collapsible');
            if (enclosingCard instanceof HTMLDetailsElement && !enclosingCard.open) {
                enclosingCard.open = true;
            }
        },
        true
    );
}

function initTicketList() {
    const searchInput = document.getElementById('ticket-search-input');
    const table = document.querySelector('.ticket-table-main');
    if (!searchInput && !table) return;

    // '/' fokussiert das Ticket-Suchfeld (Strg+K bleibt exklusiv für das globale Spotlight in topbar.js)
    window.addEventListener('keydown', (e) => {
        if (
            e.key === '/' &&
            !e.ctrlKey &&
            !e.metaKey &&
            !e.altKey &&
            document.activeElement &&
            !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName) &&
            !document.activeElement.isContentEditable
        ) {
            e.preventDefault();
            if (searchInput) {
                searchInput.focus();
                searchInput.select();
            }
        }
    });

    const RECENT_KEY = 'serviceanker_recent_ticket_searches';
    const LAST_SEARCH_KEY = 'serviceanker_last_ticket_search';
    const LAST_ACTIVITY_KEY = 'serviceanker_last_ticket_activity';
    const datalist = document.getElementById('recent-ticket-searches');

    function loadRecentSearches() {
        try {
            return JSON.parse(localStorage.getItem(RECENT_KEY) || '[]');
        } catch {
            return [];
        }
    }

    function saveSearchTerm(term) {
        if (!term || !term.trim()) {
            localStorage.removeItem(LAST_SEARCH_KEY);
            return;
        }
        const cleaned = term.trim();
        localStorage.setItem(LAST_SEARCH_KEY, cleaned);
        let list = loadRecentSearches().filter((s) => s.toLowerCase() !== cleaned.toLowerCase());
        list.unshift(cleaned);
        if (list.length > 6) list = list.slice(0, 6);
        try {
            localStorage.setItem(RECENT_KEY, JSON.stringify(list));
        } catch {
            // LocalStorage nicht verfügbar
        }
    }

    function renderDatalist() {
        if (!datalist) return;
        datalist.innerHTML = '';
        loadRecentSearches().forEach((term) => {
            const opt = document.createElement('option');
            opt.value = term;
            datalist.appendChild(opt);
        });
    }

    renderDatalist();

    if (searchInput) {
        if (searchInput.value && searchInput.value.trim()) {
            saveSearchTerm(searchInput.value.trim());
            renderDatalist();
        }
        if (searchInput.form) {
            searchInput.form.addEventListener('submit', () => {
                saveSearchTerm(searchInput.value);
            });
        }
    }

    document.querySelectorAll('.ticket-search-clear, .ticket-filter-chip-search, a[href*="reset=1"]').forEach((btn) => {
        btn.addEventListener('click', () => {
            localStorage.removeItem(LAST_SEARCH_KEY);
            if (btn.matches('a[href*="reset=1"]')) {
                localStorage.removeItem(LAST_ACTIVITY_KEY);
            }
        });
    });

    document.querySelectorAll('.ticket-view-tabs a[href*="activity="]').forEach((link) => {
        link.addEventListener('click', () => {
            const url = new URL(link.href, window.location.origin);
            const act = url.searchParams.get('activity') || '';
            if (act) {
                localStorage.setItem(LAST_ACTIVITY_KEY, act);
            } else {
                localStorage.removeItem(LAST_ACTIVITY_KEY);
            }
        });
    });

    // Gemeinsamer Popover-Manager für Spaltenkopf-Filter und Spalten-Konfigurator (fixed-positioniert gegen Overflow-Clipping)
    let activePopover = null;
    let activeTrigger = null;

    function positionPopover(trigger, popover, alignRight = false) {
        const rect = trigger.getBoundingClientRect();
        const margin = 12;
        const popRect = popover.getBoundingClientRect();
        const popWidth = popRect.width || 240;
        const popHeight = popRect.height || 260;

        let left = alignRight ? rect.right - popWidth : rect.left;
        if (left + popWidth > window.innerWidth - margin) {
            left = window.innerWidth - popWidth - margin;
        }
        if (left < margin) {
            left = margin;
        }

        const spaceBelow = window.innerHeight - rect.bottom - margin;
        const spaceAbove = rect.top - margin;
        let top = rect.bottom + 6;
        if (spaceBelow < popHeight && spaceAbove > spaceBelow) {
            top = Math.max(margin, rect.top - popHeight - 6);
        }

        popover.style.left = `${Math.round(left)}px`;
        popover.style.top = `${Math.round(top)}px`;
    }

    function closeActivePopover(returnFocus = false) {
        if (!activePopover || !activeTrigger) return;
        activePopover.hidden = true;
        activeTrigger.setAttribute('aria-expanded', 'false');
        const prevTrigger = activeTrigger;
        activePopover = null;
        activeTrigger = null;
        if (returnFocus) {
            prevTrigger.focus();
        }
    }

    function openPopover(trigger, popover, alignRight = false) {
        if (activePopover === popover) {
            closeActivePopover(false);
            return;
        }
        closeActivePopover(false);
        popover.hidden = false;
        trigger.setAttribute('aria-expanded', 'true');
        activePopover = popover;
        activeTrigger = trigger;
        positionPopover(trigger, popover, alignRight);
    }

    // Spaltenkopf-Filter-Popovers
    document.querySelectorAll('[data-th-filter-trigger]').forEach((trigger) => {
        const key = trigger.getAttribute('data-th-filter-trigger');
        const popover = document.querySelector(`[data-th-filter-popover="${key}"]`);
        if (!popover) return;

        trigger.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            openPopover(trigger, popover, false);
        });

        popover.addEventListener('keydown', (e) => {
            const options = Array.from(popover.querySelectorAll('.th-filter-option'));
            if (options.length === 0) return;
            const currentIdx = options.indexOf(document.activeElement);

            if (e.key === 'ArrowDown') {
                e.preventDefault();
                const next = options[(currentIdx + 1) % options.length];
                next.focus();
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                const prev = options[(currentIdx - 1 + options.length) % options.length];
                prev.focus();
            } else if (e.key === 'Home') {
                e.preventDefault();
                options[0].focus();
            } else if (e.key === 'End') {
                e.preventDefault();
                options[options.length - 1].focus();
            }
        });
    });

    // Spalten-Konfigurator (Ein-/Ausblenden + Drag & Drop + Hoch/Runter + Persistenz)
    const columnsPicker = document.querySelector('[data-columns-picker]');
    if (columnsPicker && table) {
        const columnsTrigger = columnsPicker.querySelector('[data-columns-trigger]');
        const columnsPopover = columnsPicker.querySelector('[data-columns-popover]');
        const columnsList = columnsPicker.querySelector('[data-columns-list]');
        const resetBtn = columnsPicker.querySelector('[data-columns-reset]');
        const saveUrl = columnsPicker.getAttribute('data-save-url') || '';
        const resetUrl = columnsPicker.getAttribute('data-reset-url') || '';
        let saveTimer = null;
        let draggedItem = null;

        function readStateFromList() {
            const items = Array.from(columnsList.querySelectorAll('[data-col-item]'));
            const order = [];
            const visible = [];
            items.forEach((item) => {
                const colKey = item.getAttribute('data-col-item');
                const isReq = item.getAttribute('data-col-required') === '1';
                const cb = item.querySelector('[data-col-checkbox]');
                if (!colKey) return;
                order.push(colKey);
                if (isReq || (cb && cb.checked)) {
                    visible.push(colKey);
                }
            });
            return { order, visible };
        }

        function updateMoveButtons() {
            const items = Array.from(columnsList.querySelectorAll('[data-col-item]'));
            items.forEach((item, idx) => {
                const upBtn = item.querySelector('[data-col-move="up"]');
                const downBtn = item.querySelector('[data-col-move="down"]');
                if (upBtn) upBtn.disabled = idx === 0;
                if (downBtn) downBtn.disabled = idx === items.length - 1;
            });
        }

        function applyColumnStateToTable(order, visible) {
            const visibleSet = new Set(visible);
            const headRow = table.querySelector('thead tr');
            if (headRow) {
                const thMap = new Map();
                headRow.querySelectorAll('th[data-col]').forEach((th) => {
                    thMap.set(th.getAttribute('data-col'), th);
                });
                order.forEach((colKey) => {
                    const th = thMap.get(colKey);
                    if (!th) return;
                    th.classList.toggle('ticket-col-hidden', !visibleSet.has(colKey));
                    headRow.appendChild(th);
                });
            }

            const selectOffset = table.querySelector('thead th.ticket-col-select') ? 1 : 0;
            const visibleMetaCount = Math.max(1, visible.length);
            table.querySelectorAll('tbody tr').forEach((row) => {
                if (row.hasAttribute('data-empty-row')) {
                    const emptyCell = row.querySelector('[data-empty-colspan]');
                    if (emptyCell) {
                        emptyCell.setAttribute('colspan', String(visibleMetaCount + selectOffset));
                    }
                    return;
                }
                const subjectSpanCell = row.querySelector('[data-subject-colspan]');
                if (subjectSpanCell) {
                    subjectSpanCell.setAttribute('colspan', String(visibleMetaCount));
                    return;
                }
                const tdMap = new Map();
                row.querySelectorAll('td[data-col]').forEach((td) => {
                    tdMap.set(td.getAttribute('data-col'), td);
                });
                order.forEach((colKey) => {
                    const td = tdMap.get(colKey);
                    if (!td) return;
                    td.classList.toggle('ticket-col-hidden', !visibleSet.has(colKey));
                    row.appendChild(td);
                });
            });

            updateMoveButtons();
        }

        function applyPreferencesToList(order, visible) {
            const visibleSet = new Set(visible);
            const itemMap = new Map();
            columnsList.querySelectorAll('[data-col-item]').forEach((item) => {
                itemMap.set(item.getAttribute('data-col-item'), item);
            });
            order.forEach((colKey) => {
                const item = itemMap.get(colKey);
                if (!item) return;
                const isReq = item.getAttribute('data-col-required') === '1';
                const cb = item.querySelector('[data-col-checkbox]');
                if (cb) {
                    cb.checked = isReq || visibleSet.has(colKey);
                }
                columnsList.appendChild(item);
            });
        }

        function persistColumnState() {
            if (!saveUrl) return;
            clearTimeout(saveTimer);
            saveTimer = setTimeout(async () => {
                const { order, visible } = readStateFromList();
                try {
                    await apiRequest(saveUrl, {
                        method: 'POST',
                        body: { order, visible },
                    });
                } catch (err) {
                    toast.error(
                        err?.message ||
                        t('tickets.columns_save_error', {}, 'Spaltenkonfiguration konnte nicht gespeichert werden.')
                    );
                }
            }, 180);
        }

        function syncAndPersist() {
            const { order, visible } = readStateFromList();
            applyColumnStateToTable(order, visible);
            persistColumnState();
        }

        if (columnsTrigger && columnsPopover) {
            columnsTrigger.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                openPopover(columnsTrigger, columnsPopover, true);
            });
        }

        if (columnsList) {
            columnsList.addEventListener('change', (e) => {
                if (e.target.matches('[data-col-checkbox]')) {
                    syncAndPersist();
                }
            });

            columnsList.addEventListener('click', (e) => {
                const moveBtn = e.target.closest('[data-col-move]');
                if (!moveBtn) return;
                e.preventDefault();
                const dir = moveBtn.getAttribute('data-col-move');
                const item = moveBtn.closest('[data-col-item]');
                if (!item) return;

                if (dir === 'up' && item.previousElementSibling) {
                    columnsList.insertBefore(item, item.previousElementSibling);
                    syncAndPersist();
                    moveBtn.focus();
                } else if (dir === 'down' && item.nextElementSibling) {
                    columnsList.insertBefore(item.nextElementSibling, item);
                    syncAndPersist();
                    moveBtn.focus();
                }
            });

            columnsList.addEventListener('dragstart', (e) => {
                const item = e.target.closest('[data-col-item]');
                if (!item) return;
                draggedItem = item;
                item.classList.add('is-dragging');
                if (e.dataTransfer) {
                    e.dataTransfer.effectAllowed = 'move';
                    e.dataTransfer.setData('text/plain', item.getAttribute('data-col-item') || '');
                }
            });

            columnsList.addEventListener('dragover', (e) => {
                if (!draggedItem) return;
                e.preventDefault();
                const targetItem = e.target.closest('[data-col-item]');
                columnsList.querySelectorAll('.is-drag-over-before, .is-drag-over-after').forEach((el) => {
                    el.classList.remove('is-drag-over-before', 'is-drag-over-after');
                });
                if (!targetItem || targetItem === draggedItem) return;
                const rect = targetItem.getBoundingClientRect();
                const isAfter = e.clientY > rect.top + rect.height / 2;
                targetItem.classList.add(isAfter ? 'is-drag-over-after' : 'is-drag-over-before');
            });

            columnsList.addEventListener('drop', (e) => {
                if (!draggedItem) return;
                e.preventDefault();
                const targetItem = e.target.closest('[data-col-item]');
                columnsList.querySelectorAll('.is-drag-over-before, .is-drag-over-after').forEach((el) => {
                    el.classList.remove('is-drag-over-before', 'is-drag-over-after');
                });
                if (!targetItem || targetItem === draggedItem) return;

                const rect = targetItem.getBoundingClientRect();
                const isAfter = e.clientY > rect.top + rect.height / 2;
                if (isAfter) {
                    columnsList.insertBefore(draggedItem, targetItem.nextElementSibling);
                } else {
                    columnsList.insertBefore(draggedItem, targetItem);
                }
                syncAndPersist();
            });

            columnsList.addEventListener('dragend', () => {
                if (draggedItem) {
                    draggedItem.classList.remove('is-dragging');
                    draggedItem = null;
                }
                columnsList.querySelectorAll('.is-drag-over-before, .is-drag-over-after').forEach((el) => {
                    el.classList.remove('is-drag-over-before', 'is-drag-over-after');
                });
            });

            updateMoveButtons();
        }

        // Nach einem adaptiven Auto-Paginierungs-Update (F-102) aktive Spaltenauswahl & colspan synchron halten
        document.addEventListener('serviceanker:table-updated', (event) => {
            if (!event.detail || !event.detail.container || !event.detail.container.contains(table)) {
                return;
            }
            const { order, visible } = readStateFromList();
            applyColumnStateToTable(order, visible);
        });

        if (resetBtn && resetUrl) {
            resetBtn.addEventListener('click', async () => {
                clearTimeout(saveTimer);
                resetBtn.disabled = true;
                try {
                    const data = await apiRequest(resetUrl, { method: 'POST', body: {} });
                    const prefs = data?.preferences;
                    if (prefs && Array.isArray(prefs.order) && Array.isArray(prefs.visible)) {
                        applyPreferencesToList(prefs.order, prefs.visible);
                        applyColumnStateToTable(prefs.order, prefs.visible);
                    }
                    toast.success(
                        t('tickets.columns_reset_success', {}, 'Standardspalten wurden wiederhergestellt.')
                    );
                } catch (err) {
                    toast.error(
                        err?.message ||
                        t('tickets.columns_save_error', {}, 'Spaltenkonfiguration konnte nicht gespeichert werden.')
                    );
                } finally {
                    resetBtn.disabled = false;
                }
            });
        }
    }

    // Popovers bei Außenklick, Escape, Resize oder äußerem Scroll schließen
    document.addEventListener('click', (e) => {
        if (!activePopover || !activeTrigger) return;
        if (!activePopover.contains(e.target) && !activeTrigger.contains(e.target)) {
            closeActivePopover(false);
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && activePopover) {
            e.preventDefault();
            closeActivePopover(true);
        }
    });

    window.addEventListener('resize', () => closeActivePopover(false));

    const scrollContainers = [
        document.querySelector('.app-scroll-area'),
        table?.closest('.table-responsive'),
    ].filter(Boolean);
    scrollContainers.forEach((sc) => {
        sc.addEventListener('scroll', () => closeActivePopover(false), { passive: true });
    });

    if (table) {
        table.addEventListener('click', (e) => {
            if (e.target.closest('a, button, input, select, textarea, label, .ticket-popover')) {
                return;
            }
            const row = e.target.closest('tr[data-href]');
            if (row && row.dataset.href) {
                const selection = window.getSelection();
                if (selection && selection.toString().trim().length > 0) {
                    return;
                }
                window.location.href = row.dataset.href;
            }
        });

        table.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                const row = e.target.closest('tr[data-href]');
                if (row && row.dataset.href && e.target === row) {
                    window.location.href = row.dataset.href;
                }
            }
        });
    }

    // Gebündelte Ticket-Aktionen (F-094): Mehrfachauswahl & dynamische Ziel-Auswahlfelder
    const bulkForm = document.getElementById('ticket-bulk-form');
    const selectAllCb = document.getElementById('ticket-bulk-select-all');
    if (bulkForm && table) {
        const countEl = bulkForm.querySelector('[data-ticket-bulk-count]');
        const actionSelect = document.getElementById('ticket-bulk-action');
        const agentWrap = document.getElementById('ticket-bulk-agent-wrap');
        const statusWrap = document.getElementById('ticket-bulk-status-wrap');
        const statusSelect = document.getElementById('ticket-bulk-status');
        const followUpWrap = document.getElementById('ticket-bulk-follow-up-wrap');
        const followUpDueInput = document.getElementById('ticket-bulk-follow-up-due');
        const clearBtn = document.getElementById('ticket-bulk-clear');

        const getRowCheckboxes = () => Array.from(table.querySelectorAll('.ticket-bulk-checkbox'));

        function syncBulkBar() {
            const boxes = getRowCheckboxes();
            const checkedCount = boxes.filter((cb) => cb.checked).length;
            if (countEl) {
                countEl.textContent = String(checkedCount);
            }
            bulkForm.classList.toggle('is-hidden', checkedCount === 0);
            if (selectAllCb) {
                selectAllCb.checked = boxes.length > 0 && checkedCount === boxes.length;
                selectAllCb.indeterminate = checkedCount > 0 && checkedCount < boxes.length;
            }
        }

        function syncBulkActionFields() {
            if (!actionSelect) return;
            const val = actionSelect.value;
            const isAssign = val === 'assign';
            const isStatus = val === 'status';
            const isFollowUpSet = val === 'follow_up_set';
            let statusIsPending = false;
            let statusRequiresFu = false;
            if (isStatus && statusSelect instanceof HTMLSelectElement) {
                const selOpt = statusSelect.options[statusSelect.selectedIndex];
                statusIsPending = selOpt ? selOpt.dataset.pausesSla === '1' : false;
                statusRequiresFu = statusIsPending && statusSelect.dataset.mandatoryFollowUp === '1';
            }
            const showFollowUp = isFollowUpSet || statusIsPending;
            if (agentWrap) agentWrap.classList.toggle('is-hidden', !isAssign);
            if (statusWrap) statusWrap.classList.toggle('is-hidden', !isStatus);
            if (followUpWrap) followUpWrap.classList.toggle('is-hidden', !showFollowUp);
            if (followUpDueInput instanceof HTMLInputElement) {
                followUpDueInput.required = isFollowUpSet || statusRequiresFu;
            }
        }

        if (selectAllCb) {
            selectAllCb.addEventListener('change', () => {
                getRowCheckboxes().forEach((cb) => {
                    cb.checked = selectAllCb.checked;
                });
                syncBulkBar();
            });
        }

        table.addEventListener('change', (e) => {
            if (e.target && e.target.matches('.ticket-bulk-checkbox')) {
                syncBulkBar();
            }
        });

        if (actionSelect) {
            actionSelect.addEventListener('change', syncBulkActionFields);
            if (statusSelect) {
                statusSelect.addEventListener('change', syncBulkActionFields);
            }
            syncBulkActionFields();
        }

        if (clearBtn) {
            clearBtn.addEventListener('click', () => {
                getRowCheckboxes().forEach((cb) => {
                    cb.checked = false;
                });
                syncBulkBar();
            });
        }

        document.addEventListener('serviceanker:table-updated', syncBulkBar);
        syncBulkBar();
    }
}

function initCreateIncident() {
    const form = document.querySelector('form[action="/tickets/incident"]');
    if (!form) return;

    initCollapsibleFormValidation(form);

    const incidentTemplates = parseJsonAttribute(form, 'data-incident-templates', []);
    const intakeAreas = parseJsonAttribute(form, 'data-intake-areas', []);
    const selectableCis = parseJsonAttribute(form, 'data-selectable-cis', []);
    const serviceCentersMeta = parseJsonAttribute(form, 'data-service-centers-meta', {});
    const priorityMeta = parseJsonAttribute(form, 'data-priority-meta', {});
    const impactLabels = parseJsonAttribute(form, 'data-impact-labels', {});
    const urgencyLabels = parseJsonAttribute(form, 'data-urgency-labels', {});
    const priorityBadges = form.querySelectorAll('[data-live-priority-badge="true"]');
    const liveImpactEl = form.querySelector('[data-live-impact-label="true"]');
    const liveUrgencyEl = form.querySelector('[data-live-urgency-label="true"]');
    const priorityBadgeClasses = ['badge-priority-p1', 'badge-priority-p2', 'badge-priority-p3', 'badge-priority-p4', 'badge-neutral'];
    const levelWeights = { low: 1, medium: 2, high: 3, critical: 4 };

    const areaRadios = Array.from(form.querySelectorAll('[data-intake-area-radio="true"]'));
    const areaCards = Array.from(form.querySelectorAll('[data-intake-area-card]'));
    const templateSelect = document.getElementById('template_selector');
    const cmdbSelect = form.querySelector('[data-cmdb-ci-select="true"]');
    const scSelect = document.getElementById('service_center_id');
    const manualScWrap = form.querySelector('[data-manual-sc-wrap="true"]');
    const routingBanner = form.querySelector('[data-routing-banner="true"]');
    const routingReasonEl = form.querySelector('[data-routing-reason="true"]');
    const routingTargetEl = form.querySelector('[data-routing-target="true"]');
    const routingSourceBadge = form.querySelector('[data-routing-source-badge="true"]');
    const liveRoutingBadge = form.querySelector('[data-live-routing-badge="true"]');
    const cmdbCountBadge = form.querySelector('[data-cmdb-count-badge="true"]');
    const cmdbSelectedList = form.querySelector('[data-cmdb-selected-list="true"]');
    const cmdbSelectedName = form.querySelector('[data-cmdb-selected-name="true"]');
    const cmdbSelectedMeta = form.querySelector('[data-cmdb-selected-meta="true"]');
    const cmdbSelectedBadge = form.querySelector('[data-cmdb-selected-badge="true"]');
    const cmdbEmptyHint = form.querySelector('[data-cmdb-empty-hint="true"]');
    const cmdbDetailsCard = document.getElementById('ticket-linked-assets-card');
    const impactSelect = document.getElementById('impact');
    const urgencySelect = document.getElementById('urgency');
    const titleEl = document.getElementById('title');
    const descEl = document.getElementById('description');
    const initialImpactValue = impactSelect instanceof HTMLSelectElement ? impactSelect.value : 'low';
    const initialUrgencyValue = urgencySelect instanceof HTMLSelectElement ? urgencySelect.value : 'low';
    /** @type {{ title: string|null, description: string|null, impact: string|null, urgency: string|null } | null} */
    let appliedTemplate = null;

    function getSelectedArea() {
        const checked = areaRadios.find((r) => r instanceof HTMLInputElement && r.checked);
        if (!checked) return null;
        return intakeAreas.find((a) => String(a.id) === String(checked.value)) || null;
    }

    function getSelectedCi() {
        if (!(cmdbSelect instanceof HTMLSelectElement) || !cmdbSelect.value) return null;
        return selectableCis.find((c) => String(c.id) === String(cmdbSelect.value)) || null;
    }

    function getSelectedTemplate() {
        if (!(templateSelect instanceof HTMLSelectElement) || !templateSelect.value) return null;
        return incidentTemplates.find((tpl) => String(tpl.id) === String(templateSelect.value)) || null;
    }

    function computePriorityKey() {
        const score = (levelWeights[impactSelect?.value] || 1) + (levelWeights[urgencySelect?.value] || 1);
        if (score >= 7) return 'p1_critical';
        if (score >= 5) return 'p2_high';
        if (score >= 3) return 'p3_medium';
        return 'p4_low';
    }

    function syncIncidentPriorityBadge() {
        if (liveImpactEl && impactSelect instanceof HTMLSelectElement) {
            liveImpactEl.textContent = impactLabels[impactSelect.value] || impactSelect.value;
        }
        if (liveUrgencyEl && urgencySelect instanceof HTMLSelectElement) {
            liveUrgencyEl.textContent = urgencyLabels[urgencySelect.value] || urgencySelect.value;
        }
        if (priorityBadges.length === 0) return;
        const key = computePriorityKey();
        const meta = priorityMeta[key];
        if (!meta) return;

        priorityBadges.forEach((badge) => {
            badge.textContent = meta.label;
            priorityBadgeClasses.forEach((cls) => badge.classList.remove(cls));
            badge.classList.add(meta.badgeClass || 'badge-neutral');
        });
    }

    function resetTemplatePrefills() {
        if (!appliedTemplate) return;

        // Betreff und Beschreibung nur zurücksetzen, wenn der Melder den Vorlagentext unverändert gelassen hat
        if (
            titleEl instanceof HTMLInputElement
            && appliedTemplate.title !== null
            && titleEl.value === appliedTemplate.title
        ) {
            titleEl.value = '';
            titleEl.dispatchEvent(new Event('input', { bubbles: true }));
        }

        if (
            descEl instanceof HTMLTextAreaElement
            && appliedTemplate.description !== null
            && descEl.value === appliedTemplate.description
        ) {
            descEl.value = '';
        }

        if (
            impactSelect instanceof HTMLSelectElement
            && appliedTemplate.impact !== null
            && impactSelect.value === appliedTemplate.impact
        ) {
            impactSelect.value = initialImpactValue;
        }

        if (
            urgencySelect instanceof HTMLSelectElement
            && appliedTemplate.urgency !== null
            && urgencySelect.value === appliedTemplate.urgency
        ) {
            urgencySelect.value = initialUrgencyValue;
        }

        appliedTemplate = null;
        syncIncidentPriorityBadge();
    }

    function filterTemplatesForArea() {
        if (!(templateSelect instanceof HTMLSelectElement)) return;
        const area = getSelectedArea();
        const areaIdStr = area ? String(area.id) : '';
        const currentVal = templateSelect.value;
        let currentStillVisible = !currentVal;

        for (let i = 0; i < templateSelect.options.length; i++) {
            const opt = templateSelect.options[i];
            if (!opt.value) {
                opt.hidden = false;
                opt.disabled = false;
                continue;
            }
            const tplAreaId = opt.getAttribute('data-intake-area-id') || '';
            const visible = !areaIdStr || !tplAreaId || tplAreaId === areaIdStr;
            opt.hidden = !visible;
            opt.disabled = !visible;
            if (visible && opt.value === currentVal) {
                currentStillVisible = true;
            }
        }

        if (!currentStillVisible) {
            templateSelect.value = '';
            resetTemplatePrefills();
        }
        templateSelect.dispatchEvent(new CustomEvent('searchable-select:sync', { bubbles: true }));
    }

    function syncCmdbSidebarSummary() {
        const ci = getSelectedCi();
        const hasCi = ci !== null;

        if (cmdbCountBadge) {
            cmdbCountBadge.textContent = hasCi ? '1' : '0';
            cmdbCountBadge.classList.toggle('badge-info', hasCi);
            cmdbCountBadge.classList.toggle('badge-neutral', !hasCi);
        }
        if (cmdbSelectedList) {
            cmdbSelectedList.classList.toggle('is-hidden', !hasCi);
        }
        if (cmdbEmptyHint) {
            cmdbEmptyHint.classList.toggle('is-hidden', hasCi);
        }
        if (hasCi) {
            if (cmdbSelectedName) cmdbSelectedName.textContent = ci.name || '';
            if (cmdbSelectedMeta) {
                cmdbSelectedMeta.textContent = ci.location_path
                    ? `${ci.ci_number} · ${ci.location_path}`
                    : (ci.ci_number || '');
            }
            if (cmdbSelectedBadge) {
                cmdbSelectedBadge.textContent = ci.type_label || '';
            }
            if (cmdbDetailsCard instanceof HTMLDetailsElement && !cmdbDetailsCard.open) {
                cmdbDetailsCard.open = true;
            }
        }
    }

    const hasSingleServiceCenter = scSelect instanceof HTMLSelectElement
        && scSelect.getAttribute('data-single-service-center') === '1';
    const isStaffForm = scSelect instanceof HTMLSelectElement
        && scSelect.getAttribute('data-is-staff') === '1';
    let wasAutoDetermined = false;

    function clearScInvalidState() {
        if (!(scSelect instanceof HTMLSelectElement)) return;
        const searchableWrap = scSelect.closest('.searchable-select');
        if (searchableWrap) {
            searchableWrap.classList.remove('is-invalid');
        }
    }

    function setManualServiceCenterValue(newValue) {
        if (!(scSelect instanceof HTMLSelectElement) || hasSingleServiceCenter) return;
        const targetVal = newValue !== null && newValue !== undefined ? String(newValue) : '';
        if (targetVal !== '') {
            const optExists = Array.from(scSelect.options).some((o) => String(o.value) === targetVal);
            scSelect.value = optExists ? targetVal : '';
            if (optExists) {
                clearScInvalidState();
            }
        } else {
            scSelect.value = '';
        }
    }

    function applyAreaDefaultOrClearSc() {
        if (!(scSelect instanceof HTMLSelectElement) || hasSingleServiceCenter) return;
        const area = getSelectedArea();
        if (area && area.default_service_center_id) {
            setManualServiceCenterValue(area.default_service_center_id);
        } else {
            setManualServiceCenterValue('');
        }
    }

    function syncCoRequesterRestrictionForEffectiveCenter(effectiveScId) {
        const coReqSection = form.querySelector('[data-co-requester-section="true"]');
        if (!coReqSection || coReqSection.getAttribute('data-is-staff') === '1') return;
        const scMeta = effectiveScId ? serviceCentersMeta[String(effectiveScId)] : null;
        // Solange noch kein Service-Center feststeht, bleiben die Felder normal nutzbar;
        // sobald ein restriktives/vertrauliches Center greift, sperrt ticket_co_requesters.js sie fail-closed.
        const allowed = scMeta ? Boolean(scMeta.allow_requester_co_req) : true;
        form.dataset.effectiveCoReqAllowed = allowed ? '1' : '0';
        form.dispatchEvent(new CustomEvent('service-center:effective-change', {
            detail: { allowed },
        }));
    }

    function syncRoutingState() {
        const ci = getSelectedCi();
        const tpl = getSelectedTemplate();
        const area = getSelectedArea();

        const autoDetermined = Boolean(
            (ci && ci.effective_service_center_id)
            || (tpl && tpl.default_service_center_id)
        );
        // Beim Verlassen von CI-/Vorlagen-Auto-Routing das manuelle Feld konsistent zurücksetzen
        // (auf den Bereichs-Standard, bei genau einem SC unverändert, sonst wieder leer).
        if (wasAutoDetermined && !autoDetermined) {
            applyAreaDefaultOrClearSc();
        }
        wasAutoDetermined = autoDetermined;

        let effectiveScId = null;
        let effectiveScName = '';
        let reasonText = isStaffForm
            ? t('tickets.routing_reason_required_staff', {}, 'Zuständiges Service-Center')
            : t('tickets.routing_reason_required', {}, 'Zuständiges Service-Center (1st-Level)');
        let isAreaDefault = false;

        // Exakte F-127-Vorrangregel: CI 1st -> CI 2nd (wenn 1st leer) -> Vorlage -> Manuell / Bereichs-Standard
        if (ci && ci.effective_service_center_id) {
            effectiveScId = Number(ci.effective_service_center_id);
            effectiveScName = ci.effective_service_center_name
                || (serviceCentersMeta[String(effectiveScId)]?.name || '');
            reasonText = ci.effective_source === 'ci_second_level'
                ? t('tickets.routing_reason_ci_second', {}, 'Direkt an 2nd-Level über gewähltes Gerät / Anwendung')
                : t('tickets.routing_reason_ci_first', {}, 'Automatisch über gewähltes Gerät / Anwendung (1st-Level)');
        } else if (tpl && tpl.default_service_center_id) {
            effectiveScId = Number(tpl.default_service_center_id);
            effectiveScName = tpl.default_service_center_name
                || (serviceCentersMeta[String(effectiveScId)]?.name || '');
            reasonText = t('tickets.routing_reason_template', {}, 'Automatisch über gewählte Störungsvorlage');
        } else if (scSelect instanceof HTMLSelectElement && scSelect.value) {
            effectiveScId = Number(scSelect.value);
            effectiveScName = serviceCentersMeta[String(effectiveScId)]?.name
                || scSelect.options[scSelect.selectedIndex]?.textContent?.trim()
                || '';
            isAreaDefault = Boolean(area && area.default_service_center_id && Number(area.default_service_center_id) === effectiveScId);
            if (isAreaDefault) {
                reasonText = t('tickets.routing_reason_area', {}, 'Standard des gewählten Einstiegsbereichs');
            } else {
                reasonText = isStaffForm
                    ? t('tickets.routing_reason_manual_staff', {}, 'Manuell gewähltes Service-Center')
                    : t('tickets.routing_reason_manual', {}, 'Manuell gewähltes Service-Center (1st-Level)');
            }
        }

        const selectionRequired = !autoDetermined && effectiveScId === null;

        if (manualScWrap) {
            manualScWrap.classList.toggle('is-hidden', autoDetermined);
        }
        if (scSelect instanceof HTMLSelectElement) {
            scSelect.required = !autoDetermined && !hasSingleServiceCenter;
            if (autoDetermined || effectiveScId !== null) {
                clearScInvalidState();
            }
        }

        if (routingBanner) {
            if (routingReasonEl) routingReasonEl.textContent = reasonText;
            if (routingTargetEl) {
                routingTargetEl.textContent = effectiveScName
                    || t('tickets.routing_select_prompt', {}, 'Bitte zuständiges Service-Center auswählen');
            }
            if (routingSourceBadge) {
                if (autoDetermined) {
                    routingSourceBadge.textContent = t('tickets.routing_badge_auto', {}, 'Automatisch');
                } else if (selectionRequired) {
                    routingSourceBadge.textContent = t('tickets.routing_badge_required', {}, 'Auswahl erforderlich');
                } else {
                    routingSourceBadge.textContent = t('tickets.routing_badge_manual', {}, 'Wählbar');
                }
                routingSourceBadge.classList.toggle('badge-success', autoDetermined);
                routingSourceBadge.classList.toggle('badge-warning', selectionRequired);
                routingSourceBadge.classList.toggle('badge-info', !autoDetermined && !selectionRequired);
            }
        }

        if (liveRoutingBadge) {
            if (effectiveScName) {
                liveRoutingBadge.textContent = effectiveScName;
                liveRoutingBadge.classList.remove('is-hidden');
            } else {
                liveRoutingBadge.classList.add('is-hidden');
            }
        }

        syncCoRequesterRestrictionForEffectiveCenter(effectiveScId);
    }

    function applyTemplateData(data) {
        const nextApplied = {
            title: null,
            description: null,
            impact: null,
            urgency: null,
        };

        // Eigene Eingaben des Melders in Betreff/Beschreibung weder beim Vorlagenwechsel überschreiben noch später löschen
        if (titleEl instanceof HTMLInputElement) {
            const canReplaceTitle = titleEl.value.trim() === ''
                || (appliedTemplate !== null && appliedTemplate.title !== null && titleEl.value === appliedTemplate.title);
            if (canReplaceTitle) {
                const nextTitle = typeof data.default_title_prefix === 'string' ? data.default_title_prefix : '';
                titleEl.value = nextTitle;
                titleEl.dispatchEvent(new Event('input', { bubbles: true }));
                nextApplied.title = nextTitle !== '' ? titleEl.value : null;
            }
        }

        if (descEl instanceof HTMLTextAreaElement) {
            const canReplaceDesc = descEl.value.trim() === ''
                || (appliedTemplate !== null && appliedTemplate.description !== null && descEl.value === appliedTemplate.description);
            if (canReplaceDesc) {
                const nextDesc = typeof data.default_description_template === 'string' ? data.default_description_template : '';
                descEl.value = nextDesc;
                nextApplied.description = nextDesc !== '' ? descEl.value : null;
            }
        }

        if (impactSelect instanceof HTMLSelectElement) {
            const canReplaceImpact = impactSelect.value === initialImpactValue
                || (appliedTemplate !== null && appliedTemplate.impact !== null && impactSelect.value === appliedTemplate.impact);
            if (canReplaceImpact) {
                const nextImpact = typeof data.default_impact === 'string' && data.default_impact !== ''
                    ? data.default_impact
                    : initialImpactValue;
                impactSelect.value = nextImpact;
                nextApplied.impact = impactSelect.value;
            }
        }

        if (urgencySelect instanceof HTMLSelectElement) {
            const canReplaceUrgency = urgencySelect.value === initialUrgencyValue
                || (appliedTemplate !== null && appliedTemplate.urgency !== null && urgencySelect.value === appliedTemplate.urgency);
            if (canReplaceUrgency) {
                const nextUrgency = typeof data.default_urgency === 'string' && data.default_urgency !== ''
                    ? data.default_urgency
                    : initialUrgencyValue;
                urgencySelect.value = nextUrgency;
                nextApplied.urgency = urgencySelect.value;
            }
        }

        appliedTemplate = nextApplied;
        syncIncidentPriorityBadge();
        syncRoutingState();
    }

    areaRadios.forEach((radio) => {
        radio.addEventListener('change', () => {
            areaCards.forEach((card) => {
                const isSelected = card.getAttribute('data-intake-area-card') === String(radio.value) && radio.checked;
                card.classList.toggle('is-selected', isSelected);
            });
            // Bereich mit Standard-SC belegt vor; Bereich ohne Standard-SC leert immer zurück auf bewusste Auswahl
            applyAreaDefaultOrClearSc();
            filterTemplatesForArea();
            syncRoutingState();
        });
    });

    if (templateSelect instanceof HTMLSelectElement) {
        templateSelect.addEventListener('change', () => {
            const templateId = templateSelect.value;
            if (!templateId) {
                resetTemplatePrefills();
                syncRoutingState();
                return;
            }
            const local = incidentTemplates.find((tpl) => String(tpl.id) === String(templateId));
            if (local) {
                applyTemplateData(local);
            } else {
                fetch('/api/templates/' + encodeURIComponent(templateId))
                    .then((res) => res.json())
                    .then((res) => {
                        if (templateSelect.value !== String(templateId)) {
                            return;
                        }
                        if (res && res.success && res.data) {
                            applyTemplateData(res.data);
                        }
                    })
                    .catch((err) => console.error('Fehler beim Laden der Vorlage:', err));
            }
        });
    }

    if (cmdbSelect instanceof HTMLSelectElement) {
        cmdbSelect.addEventListener('change', () => {
            syncCmdbSidebarSummary();
            syncRoutingState();
        });
    }

    if (scSelect instanceof HTMLSelectElement) {
        scSelect.addEventListener('change', syncRoutingState);
    }

    if (impactSelect instanceof HTMLSelectElement) {
        impactSelect.addEventListener('change', syncIncidentPriorityBadge);
    }
    if (urgencySelect instanceof HTMLSelectElement) {
        urgencySelect.addEventListener('change', syncIncidentPriorityBadge);
    }

    filterTemplatesForArea();
    syncCmdbSidebarSummary();
    syncIncidentPriorityBadge();
    syncRoutingState();
    enableScreenshotPaste('description', 'attachment', 'description-screenshot-preview');
}

function initCreateRequest() {
    const form = document.querySelector('form[action="/tickets/request"]');
    if (!form) return;

    initCollapsibleFormValidation(form);

    const urgencyMeta = parseJsonAttribute(form, 'data-urgency-meta', {});
    const urgencyBadges = form.querySelectorAll('[data-live-urgency-badge="true"]');
    const urgencySelect = document.getElementById('urgency');
    const urgencyBadgeClasses = ['badge-danger', 'badge-warning', 'badge-info', 'badge-neutral'];

    function syncRequestUrgencyBadge() {
        if (!(urgencySelect instanceof HTMLSelectElement) || urgencyBadges.length === 0) return;
        const meta = urgencyMeta[urgencySelect.value];
        if (!meta) return;
        urgencyBadges.forEach((badge) => {
            badge.textContent = meta.label;
            urgencyBadgeClasses.forEach((cls) => badge.classList.remove(cls));
            badge.classList.add(meta.badgeClass || 'badge-neutral');
        });
    }

    if (urgencySelect instanceof HTMLSelectElement) {
        urgencySelect.addEventListener('change', syncRequestUrgencyBadge);
        syncRequestUrgencyBadge();
    }

    enableScreenshotPaste('description', 'attachment', 'request-screenshot-preview');

    const dynamicGroups = document.querySelectorAll('.custom-field-group[data-depends-field]');
    const cmdbCiSelects = document.querySelectorAll('.cmdb-ci-select');

    function evaluateDependencies() {
        dynamicGroups.forEach((group) => {
            const parentName = group.dataset.dependsField;
            const operator = group.dataset.dependsOperator || 'equals';
            const expectedRaw = group.dataset.dependsValue || '';

            const parentGroup = document.querySelector(`.custom-field-group[data-field-name="${parentName}"]`);
            const parentInput = parentGroup ? parentGroup.querySelector('[data-cf-input]') : null;

            let parentVal = '';
            if (parentInput) {
                parentVal = parentInput.type === 'checkbox' ? (parentInput.checked ? '1' : '0') : parentInput.value;
            }

            let isSatisfied = false;
            switch (operator) {
                case 'equals':
                    isSatisfied = String(parentVal).trim() === String(expectedRaw).trim();
                    break;
                case 'not_equals':
                    isSatisfied = String(parentVal).trim() !== String(expectedRaw).trim();
                    break;
                case 'is_not_empty':
                    isSatisfied = parentVal !== null && String(parentVal).trim() !== '';
                    break;
                case 'in': {
                    let expectedArr = [];
                    try {
                        expectedArr = JSON.parse(expectedRaw);
                    } catch {
                        expectedArr = expectedRaw.split(',').map((s) => s.trim());
                    }
                    if (!Array.isArray(expectedArr)) expectedArr = [expectedArr];
                    isSatisfied = expectedArr.map(String).includes(String(parentVal).trim());
                    break;
                }
                default:
                    isSatisfied = true;
            }

            const childInput = group.querySelector('[data-cf-input]');
            const isOriginallyRequired = group.dataset.required === '1';

            if (isSatisfied) {
                group.style.display = '';
                if (childInput) {
                    childInput.disabled = false;
                    if (isOriginallyRequired) {
                        childInput.required = true;
                    }
                }
            } else {
                group.style.display = 'none';
                if (childInput) {
                    childInput.disabled = true;
                    childInput.required = false;
                }
            }
        });
    }

    cmdbCiSelects.forEach((select) => {
        const ciType = select.dataset.ciType || '';
        const url = '/api/cmdb/options' + (ciType ? '?type=' + encodeURIComponent(ciType) : '');

        fetch(url, { headers: { Accept: 'application/json' } })
            .then((res) => res.json())
            .then((response) => {
                const items = response.data || [];
                select.innerHTML = `<option value="">${escapeHtml(t('tickets.select_placeholder', {}, '– Bitte wählen –'))}</option>`;
                items.forEach((ci) => {
                    const opt = document.createElement('option');
                    opt.value = ci.id;
                    opt.textContent = `${ci.name} (${ci.ci_number})`;
                    select.appendChild(opt);
                });
            })
            .catch(() => {
                select.innerHTML = `<option value="">${escapeHtml(t('tickets.cmdb_load_error', {}, 'Fehler beim Laden der Geräte / Systeme (CMDB)'))}</option>`;
            });

        select.addEventListener('change', () => {
            const fieldName = select.dataset.fieldName;
            const ciId = select.value;
            const targetInputs = document.querySelectorAll(`.cmdb-attribute-input[data-source-field="${fieldName}"]`);

            if (!ciId) {
                targetInputs.forEach((input) => {
                    input.value = '';
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                });
                return;
            }

            fetch(`/api/cmdb/${encodeURIComponent(ciId)}/attributes`, { headers: { Accept: 'application/json' } })
                .then((res) => res.json())
                .then((res) => {
                    const data = res.data || {};
                    targetInputs.forEach((input) => {
                        const attrKey = input.dataset.ciAttribute;
                        let val = data[attrKey];
                        if (val === undefined && data.attributes && typeof data.attributes === 'object') {
                            val = data.attributes[attrKey];
                        }
                        input.value = val !== undefined && val !== null ? val : '';
                        input.dispatchEvent(new Event('change', { bubbles: true }));
                    });
                })
                .catch(() => {
                    targetInputs.forEach((input) => {
                        input.value = '';
                    });
                });
        });
    });

    document.querySelectorAll('[data-cf-input]').forEach((input) => {
        input.addEventListener('change', evaluateDependencies);
        input.addEventListener('input', evaluateDependencies);
    });

    evaluateDependencies();
}

function initCreateChange() {
    const form = document.getElementById('create-change-form');
    if (!form) return;

    const categoryEl = document.getElementById('chg_cat') || document.getElementById('change_category');
    const fastTrackBox = document.getElementById('emergency-fast-track-box');
    const fastTrackCheck = document.getElementById('chg_emergency_fast_track') || document.getElementById('is_emergency_fast_track');
    const justGroup = document.getElementById('emergency-justification-group');
    const justInput = document.getElementById('chg_emerg_just') || document.getElementById('emergency_justification');
    const targetTypeSelect = document.getElementById('chg_target_type');
    const targetCmdbRadio = document.getElementById('target_cmdb');
    const targetDepRadio = document.getElementById('target_deployment');
    const downtimeCheck = document.getElementById('chg_requires_downtime') || document.getElementById('requires_downtime');
    const downtimeGroup = document.getElementById('downtime-minutes-group');

    function isCmdbTargetSelected() {
        if (targetTypeSelect) {
            return targetTypeSelect.value === 'cmdb_assets' || targetTypeSelect.value === 'cmdb';
        }
        return targetCmdbRadio ? targetCmdbRadio.checked : true;
    }

    function onFastTrackToggled() {
        if (!fastTrackCheck || !justGroup) return;
        const checked = fastTrackCheck.checked;
        justGroup.style.display = checked ? 'block' : 'none';
        if (justInput) {
            justInput.required = checked;
        }
    }

    function onChangeCategoryChanged() {
        if (!categoryEl || !fastTrackBox) return;
        if (categoryEl.value === 'emergency_patch') {
            fastTrackBox.style.display = '';
        } else {
            fastTrackBox.style.display = 'none';
            if (fastTrackCheck) {
                fastTrackCheck.checked = false;
                onFastTrackToggled();
            }
        }
    }

    async function triggerConflictCheck() {
        const startEl = document.getElementById('chg_start') || document.getElementById('planned_start_at');
        const endEl = document.getElementById('chg_end') || document.getElementById('planned_end_at');
        const banner = document.getElementById('conflict-warning-banner');
        const list = document.getElementById('conflict-warning-list');
        if (!startEl || !endEl || !banner || !list) return;

        const hideBanner = () => {
            banner.classList.add('is-hidden');
            banner.style.display = 'none';
        };
        const showBanner = () => {
            banner.classList.remove('is-hidden');
            banner.style.display = 'block';
        };

        const startVal = startEl.value;
        const endVal = endEl.value;
        if (!startVal || !endVal) {
            hideBanner();
            return;
        }

        const isCmdb = isCmdbTargetSelected();
        const params = new URLSearchParams({ start: startVal, end: endVal });
        if (form.dataset.excludeChangeId) {
            params.set('exclude_change_id', form.dataset.excludeChangeId);
        }

        if (isCmdb) {
            const ciSelect = document.getElementById('chg_assets') || document.getElementById('affected_ci_ids');
            const selected = ciSelect ? Array.from(ciSelect.selectedOptions).map((o) => o.value).filter(Boolean) : [];
            if (selected.length === 0) {
                hideBanner();
                return;
            }
            params.set('ci_ids', selected.join(','));
        } else {
            const depSelect = document.getElementById('chg_dep_type') || document.getElementById('deployment_type_id');
            const depId = depSelect ? depSelect.value : '';
            if (!depId) {
                hideBanner();
                return;
            }
            params.set('deployment_type_id', depId);
        }

        try {
            const res = await fetch('/api/changes/conflicts?' + params.toString(), {
                headers: { Accept: 'application/json' },
            });
            const json = await res.json();
            if (json && json.success && json.data && Array.isArray(json.data.conflicts) && json.data.conflicts.length > 0) {
                list.innerHTML = '';
                json.data.conflicts.forEach((c) => {
                    const li = document.createElement('li');
                    const num = c.change_number || c.ticket_number || ('CHG#' + (c.id || ''));
                    const reason = c.reason || c.conflict_reason || '';
                    li.textContent = t(
                        'tickets.conflict_range',
                        {
                            number: num,
                            title: c.title || '',
                            start: c.planned_start_at || '',
                            end: c.planned_end_at || '',
                            reason,
                        },
                        `${num} (${c.title || ''}): ${c.planned_start_at || ''} bis ${c.planned_end_at || ''} – ${reason}`
                    );
                    list.appendChild(li);
                });
                showBanner();
            } else {
                hideBanner();
            }
        } catch {
            hideBanner();
        }
    }

    function onTargetTypeChanged() {
        const isCmdb = isCmdbTargetSelected();
        const secCmdb = document.getElementById('target-section-cmdb');
        const secDep = document.getElementById('target-section-deployment');
        if (secCmdb) secCmdb.style.display = isCmdb ? '' : 'none';
        if (secDep) secDep.style.display = isCmdb ? 'none' : '';
        triggerConflictCheck();
    }

    async function onChangeTemplateSelected(templateId) {
        const customSec = document.getElementById('change-custom-fields-section');
        const customContainer = document.getElementById('change-custom-fields-container');
        if (!customSec || !customContainer) return;
        customContainer.innerHTML = '';

        if (!templateId) {
            customSec.style.display = 'none';
            return;
        }

        try {
            const res = await fetch('/api/templates/' + encodeURIComponent(templateId), {
                headers: { Accept: 'application/json' },
            });
            const json = await res.json();
            if (!json || !json.success || !json.data) return;

            const tpl = json.data;
            const titleEl = document.getElementById('title');
            if (tpl.default_title_prefix && titleEl && !titleEl.value) {
                titleEl.value = tpl.default_title_prefix;
            }
            const catEl = document.getElementById('category');
            if (tpl.category && catEl) {
                catEl.value = tpl.category;
            }
            const descEl = document.getElementById('description');
            if (tpl.default_description_template && descEl && !descEl.value) {
                descEl.value = tpl.default_description_template;
            }
            if (tpl.default_change_category && categoryEl) {
                categoryEl.value = tpl.default_change_category;
                onChangeCategoryChanged();
            }
            const riskEl = document.getElementById('risk_level');
            if (tpl.default_risk_level && riskEl) {
                riskEl.value = tpl.default_risk_level;
            }
            const impEl = document.getElementById('impact');
            if (tpl.default_impact && impEl) {
                impEl.value = tpl.default_impact;
            }
            const urgEl = document.getElementById('urgency');
            if (tpl.default_urgency && urgEl) {
                urgEl.value = tpl.default_urgency;
            }
            if (tpl.default_target_type) {
                if (tpl.default_target_type === 'deployment_type' && targetDepRadio) {
                    targetDepRadio.checked = true;
                } else if (targetCmdbRadio) {
                    targetCmdbRadio.checked = true;
                }
                onTargetTypeChanged();
            }
            const depSelect = document.getElementById('deployment_type_id');
            if (tpl.default_deployment_type_id && depSelect) {
                depSelect.value = String(tpl.default_deployment_type_id);
            }
            const rbEl = document.getElementById('rollback_plan');
            if (tpl.default_rollback_template && rbEl) {
                rbEl.value = tpl.default_rollback_template;
            }
            const tpEl = document.getElementById('test_plan');
            if (tpl.default_test_plan_template && tpEl) {
                tpEl.value = tpl.default_test_plan_template;
            }

            if (Array.isArray(tpl.form_schema) && tpl.form_schema.length > 0) {
                customSec.style.display = 'block';
                tpl.form_schema.forEach((field) => {
                    const key = field.name || field.key;
                    const div = document.createElement('div');
                    div.className = 'form-group';
                    const label = document.createElement('label');
                    label.textContent = field.label + (field.required ? ' *' : '');
                    div.appendChild(label);

                    if (field.type === 'select' && Array.isArray(field.options)) {
                        const sel = document.createElement('select');
                        sel.name = `custom_fields[${key}]`;
                        sel.className = 'form-control';
                        sel.required = Boolean(field.required);
                        const emptyOpt = document.createElement('option');
                        emptyOpt.value = '';
                        emptyOpt.textContent = t('tickets.select_placeholder', {}, '– Bitte wählen –');
                        sel.appendChild(emptyOpt);
                        field.options.forEach((opt) => {
                            const o = document.createElement('option');
                            o.value = opt;
                            o.textContent = opt;
                            sel.appendChild(o);
                        });
                        div.appendChild(sel);
                    } else if (field.type === 'checkbox') {
                        const chkWrap = document.createElement('label');
                        chkWrap.style.cssText = 'display:inline-flex;align-items:center;gap:0.4rem;cursor:pointer;';
                        const chk = document.createElement('input');
                        chk.type = 'checkbox';
                        chk.name = `custom_fields[${key}]`;
                        chk.value = '1';
                        chk.required = Boolean(field.required);
                        chkWrap.appendChild(chk);
                        const span = document.createElement('span');
                        span.textContent = field.label;
                        chkWrap.appendChild(span);
                        div.innerHTML = '';
                        div.appendChild(chkWrap);
                    } else if (field.type === 'textarea') {
                        const ta = document.createElement('textarea');
                        ta.name = `custom_fields[${key}]`;
                        ta.rows = 2;
                        ta.className = 'form-control';
                        ta.required = Boolean(field.required);
                        div.appendChild(ta);
                    } else {
                        const inp = document.createElement('input');
                        inp.type = field.type === 'number' ? 'number' : field.type === 'date' ? 'date' : 'text';
                        inp.name = `custom_fields[${key}]`;
                        inp.className = 'form-control';
                        inp.required = Boolean(field.required);
                        if (field.placeholder) inp.placeholder = field.placeholder;
                        div.appendChild(inp);
                    }
                    customContainer.appendChild(div);
                });
            } else {
                customSec.style.display = 'none';
            }
        } catch (err) {
            console.error('Fehler beim Laden der Change-Vorlage:', err);
        }
    }

    const templateSelect = document.getElementById('catalog_item_id');
    if (templateSelect) {
        templateSelect.addEventListener('change', () => onChangeTemplateSelected(templateSelect.value));
    }
    if (categoryEl) {
        categoryEl.addEventListener('change', onChangeCategoryChanged);
    }
    if (fastTrackCheck) {
        fastTrackCheck.addEventListener('change', onFastTrackToggled);
    }
    if (targetTypeSelect) {
        targetTypeSelect.addEventListener('change', onTargetTypeChanged);
    }
    if (targetCmdbRadio) {
        targetCmdbRadio.addEventListener('change', onTargetTypeChanged);
    }
    if (targetDepRadio) {
        targetDepRadio.addEventListener('change', onTargetTypeChanged);
    }
    ['chg_assets', 'chg_dep_type', 'chg_start', 'chg_end', 'affected_ci_ids', 'deployment_type_id', 'planned_start_at', 'planned_end_at'].forEach((id) => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('change', triggerConflictCheck);
        }
    });
    if (downtimeCheck && downtimeGroup) {
        const syncDowntime = () => {
            downtimeGroup.style.display = downtimeCheck.checked ? '' : 'none';
        };
        downtimeCheck.addEventListener('change', syncDowntime);
        syncDowntime();
    }
    onChangeCategoryChanged();
    onFastTrackToggled();
    onTargetTypeChanged();
}

export function attachSlashCommandAutocomplete(textareaId, cannedResponsesData) {
    const textarea = document.getElementById(textareaId);
    if (!textarea || !textarea.parentElement || !Array.isArray(cannedResponsesData) || cannedResponsesData.length === 0) {
        return;
    }

    const popup = document.createElement('div');
    popup.className = 'card slash-popup';
    textarea.parentElement.appendChild(popup);

    textarea.addEventListener('input', () => {
        const cursorPos = textarea.selectionStart || 0;
        const textBeforeCursor = textarea.value.substring(0, cursorPos);
        const match = textBeforeCursor.match(/(?:^|\s)\/([a-zA-Z0-9_-]*)$/);

        if (!match) {
            popup.style.display = 'none';
            return;
        }

        const query = (match[1] || '').toLowerCase();
        const matches = cannedResponsesData
            .filter(
                (cr) =>
                    String(cr.shortcut || '').toLowerCase().indexOf(query) !== -1 ||
                    String(cr.title || '').toLowerCase().indexOf(query) !== -1
            )
            .slice(0, 8);

        if (matches.length === 0) {
            popup.style.display = 'none';
            return;
        }

        popup.innerHTML = '';
        matches.forEach((cr) => {
            const row = document.createElement('button');
            row.type = 'button';
            row.className = 'slash-popup-item';

            const leftSpan = document.createElement('span');
            const normalizedShortcut = String(cr.shortcut || '').replace(/^\/+/, '');
            leftSpan.innerHTML =
                (normalizedShortcut ? '<strong>/' + escapeHtml(normalizedShortcut) + '</strong> &ndash; ' : '') +
                escapeHtml(cr.title || '');
            const rightSpan = document.createElement('span');
            rightSpan.className = 'badge badge-neutral';
            rightSpan.style.fontSize = '0.7rem';
            rightSpan.textContent = String(cr.category || t('tickets.category_general', {}, 'Allgemein'));

            row.appendChild(leftSpan);
            row.appendChild(rightSpan);

            row.addEventListener('mousedown', (ev) => {
                ev.preventDefault();
                const slashIndex = textBeforeCursor.lastIndexOf('/' + match[1]);
                const beforeSlash = textarea.value.substring(0, slashIndex);
                const afterCursor = textarea.value.substring(cursorPos);
                const replacement = String(cr.interpolated_content || cr.content || '');
                textarea.value = beforeSlash + replacement + afterCursor;
                popup.style.display = 'none';
                textarea.focus();
                const newPos = (beforeSlash + replacement).length;
                textarea.setSelectionRange(newPos, newPos);
            });

            popup.appendChild(row);
        });

        popup.style.display = 'block';
    });

    textarea.addEventListener('blur', () => {
        setTimeout(() => {
            popup.style.display = 'none';
        }, 150);
    });
}

function initTicketDetail() {
    initTicketAiAssistant();

    // Visuelle Trennung Öffentliche Antwort vs. Interne Notiz im Kommentar-Composer (F-093)
    const commentForm = document.querySelector('form[data-composer-visibility-form="true"]');
    const visibilitySelect = document.getElementById('visibility');
    const commentSubmitBtn = document.getElementById('btn-submit-comment');
    if (commentForm && visibilitySelect) {
        const syncComposerMode = () => {
            const isInternal = visibilitySelect.value === 'internal';
            commentForm.classList.toggle('composer-mode-internal', isInternal);
            if (commentSubmitBtn) {
                const label = isInternal
                    ? commentSubmitBtn.getAttribute('data-label-internal')
                    : commentSubmitBtn.getAttribute('data-label-public');
                if (label) {
                    commentSubmitBtn.textContent = label;
                }
            }
        };
        visibilitySelect.addEventListener('change', syncComposerMode);
        syncComposerMode();
    }

    enableScreenshotPaste('comment-body', 'comment-attachment', 'comment-screenshot-preview');
    enableScreenshotPaste('email-body', 'email-attachment', 'email-screenshot-preview');

    // Broadcast-Verknüpfung dynamische Form-Action
    document.querySelectorAll('form[data-broadcast-link-form]').forEach((form) => {
        form.addEventListener('submit', () => {
            const sel = form.elements.namedItem('broadcast_select');
            if (sel && sel.value) {
                form.action = '/admin/services/broadcast/' + encodeURIComponent(sel.value) + '/link-ticket';
            }
        });
    });

    // Textbausteine & Slash-Command Autocomplete
    const cannedHolder = document.querySelector('[data-canned-responses]');
    if (cannedHolder) {
        const cannedResponsesData = parseJsonAttribute(cannedHolder, 'data-canned-responses', []);

        function insertCannedResponseIntoField(selectEl, targetTextareaId) {
            const selectedId = parseInt(selectEl.value || '0', 10);
            selectEl.value = '';
            if (!selectedId) return;

            const item = cannedResponsesData.find((cr) => parseInt(cr.id, 10) === selectedId);
            if (!item) return;

            const textarea = document.getElementById(targetTextareaId);
            if (!textarea) return;

            const textToInsert = String(item.interpolated_content || item.content || '');
            const start = typeof textarea.selectionStart === 'number' ? textarea.selectionStart : textarea.value.length;
            const end = typeof textarea.selectionEnd === 'number' ? textarea.selectionEnd : textarea.value.length;
            const before = textarea.value.substring(0, start);
            const after = textarea.value.substring(end);
            const prefix = before.length > 0 && !before.endsWith('\n') && !before.endsWith(' ') ? '\n\n' : '';
            textarea.value = before + prefix + textToInsert + after;
            textarea.focus();
            const cursor = (before + prefix + textToInsert).length;
            textarea.setSelectionRange(cursor, cursor);
        }

        document.querySelectorAll('select[data-canned-target]').forEach((selectEl) => {
            selectEl.addEventListener('change', () => {
                const targetId = selectEl.getAttribute('data-canned-target') || '';
                if (targetId) {
                    insertCannedResponseIntoField(selectEl, targetId);
                }
            });
        });

        attachSlashCommandAutocomplete('comment-body', cannedResponsesData);
        attachSlashCommandAutocomplete('email-body', cannedResponsesData);
    }

    // Kommentar- & E-Mail-Editor Steuerung
    const emailDataRoot = document.getElementById('ticket-email-data-root');
    if (!emailDataRoot) return;

    const emailsMap = parseJsonAttribute(emailDataRoot, 'data-ticket-emails', {});
    const commentsMap = parseJsonAttribute(emailDataRoot, 'data-ticket-comments', {});
    const initialTicket = parseJsonAttribute(emailDataRoot, 'data-ticket-initial', {});

    function showTicketActionTab(tab) {
        const btnComment = document.getElementById('tab-btn-comment');
        const btnEmail = document.getElementById('tab-btn-email');
        const formComment = document.getElementById('form-ticket-comment');
        const formEmail = document.getElementById('form-ticket-email');
        if (!btnComment || !btnEmail || !formComment || !formEmail) return;

        if (tab === 'email') {
            btnEmail.classList.remove('btn-outline');
            btnEmail.classList.add('btn-primary');
            btnComment.classList.remove('btn-primary');
            btnComment.classList.add('btn-outline');
            formComment.style.display = 'none';
            formEmail.style.display = 'block';
        } else {
            btnComment.classList.remove('btn-outline');
            btnComment.classList.add('btn-primary');
            btnEmail.classList.remove('btn-primary');
            btnEmail.classList.add('btn-outline');
            formEmail.style.display = 'none';
            formComment.style.display = 'block';
        }
    }

    function toggleRecipientType(type) {
        const reqDisplay = document.getElementById('email-requester-display');
        const extFields = document.getElementById('email-third-party-fields');
        const reqEmail = document.getElementById('recipient-email-requester');
        const reqName = document.getElementById('recipient-name-requester');
        const extEmail = document.getElementById('recipient-email-ext');
        const extName = document.getElementById('recipient-name-ext');
        const statusSelect = document.getElementById('email-transition-status');

        if (type === 'third_party') {
            if (reqDisplay) reqDisplay.style.display = 'none';
            if (extFields) extFields.style.display = 'grid';
            if (reqEmail) reqEmail.removeAttribute('name');
            if (reqName) reqName.removeAttribute('name');
            if (extEmail) {
                extEmail.setAttribute('name', 'recipient_email');
                extEmail.required = true;
            }
            if (extName) extName.setAttribute('name', 'recipient_name');
            if (statusSelect) {
                statusSelect.value = statusSelect.querySelector('option[value="pending_vendor"]') ? 'pending_vendor' : '';
            }
        } else {
            if (reqDisplay) reqDisplay.style.display = 'block';
            if (extFields) extFields.style.display = 'none';
            if (extEmail) {
                extEmail.removeAttribute('name');
                extEmail.required = false;
            }
            if (extName) extName.removeAttribute('name');
            if (reqEmail) reqEmail.setAttribute('name', 'recipient_email');
            if (reqName) reqName.setAttribute('name', 'recipient_name');
            if (statusSelect) {
                statusSelect.value = statusSelect.querySelector('option[value="pending_customer"]') ? 'pending_customer' : '';
            }
        }
    }

    function showEmailContextBanner(message) {
        const banner = document.getElementById('email-context-banner');
        const text = document.getElementById('email-context-text');
        if (banner && text) {
            text.textContent = message;
            banner.style.display = 'flex';
        }
    }

    function prepareEmailReply(emailId) {
        const email = emailsMap[emailId];
        if (!email) return;

        showTicketActionTab('email');
        document.getElementById('email-reply-to-id').value = email.id;
        document.getElementById('email-action-type').value = 'reply';

        if (email.isRequester) {
            const reqRadio = document.querySelector('input[name="recipient_type"][value="requester"]');
            if (reqRadio) {
                reqRadio.checked = true;
                toggleRecipientType('requester');
            }
        } else {
            const extRadio = document.querySelector('input[name="recipient_type"][value="third_party"]');
            if (extRadio) {
                extRadio.checked = true;
                toggleRecipientType('third_party');
            }
            const extEmail = document.getElementById('recipient-email-ext');
            const extName = document.getElementById('recipient-name-ext');
            if (extEmail) extEmail.value = email.senderEmail;
            if (extName) extName.value = email.senderName || '';
        }

        const ticketTag = '[' + (initialTicket.ticketNumber || '') + ']';
        let cleanSubj = String(email.subject || '').replace(ticketTag, '').trim();
        cleanSubj = cleanSubj.replace(/^((Re|AW|WG|Fwd):\s*)+/i, '').trim();
        document.getElementById('email-subject').value = ticketTag + ' ' + t('tickets.subject_prefix_re', {}, 'Re:') + ' ' + cleanSubj;

        const senderDisplay = email.senderName ? email.senderName + ' <' + email.senderEmail + '>' : email.senderEmail;
        const quoted = String(email.bodyText || '')
            .split('\n')
            .map((l) => '> ' + l)
            .join('\n');
        const quoteHeader = t('tickets.quote_header', { sender: senderDisplay, date: email.date }, `--- Ursprüngliche Nachricht von ${senderDisplay} am ${email.date} ---`);
        const quoteText = `\n\n${quoteHeader}\n${quoted}`;
        const bodyEl = document.getElementById('email-body');
        bodyEl.value = quoteText;

        showEmailContextBanner(t('tickets.reply_email_banner', { sender: senderDisplay, date: email.date }, `Antwort auf E-Mail von ${senderDisplay} (${email.date})`));

        const submitBtn = document.getElementById('btn-submit-email');
        if (submitBtn) submitBtn.textContent = t('tickets.btn_send_reply', {}, 'Antwort senden');

        const formEmail = document.getElementById('form-ticket-email');
        formEmail.scrollIntoView({ behavior: 'smooth', block: 'center' });
        bodyEl.focus();
        bodyEl.setSelectionRange(0, 0);
    }

    function prepareEmailForward(emailId) {
        const email = emailsMap[emailId];
        if (!email) return;

        showTicketActionTab('email');
        document.getElementById('email-reply-to-id').value = email.id;
        document.getElementById('email-action-type').value = 'forward';

        const extRadio = document.querySelector('input[name="recipient_type"][value="third_party"]');
        if (extRadio) {
            extRadio.checked = true;
            toggleRecipientType('third_party');
        }
        const extEmail = document.getElementById('recipient-email-ext');
        const extName = document.getElementById('recipient-name-ext');
        if (extEmail) extEmail.value = '';
        if (extName) extName.value = '';

        const ticketTag = '[' + (initialTicket.ticketNumber || '') + ']';
        let cleanSubj = String(email.subject || '').replace(ticketTag, '').trim();
        cleanSubj = cleanSubj.replace(/^((Re|AW|WG|Fwd):\s*)+/i, '').trim();
        document.getElementById('email-subject').value = ticketTag + ' ' + t('tickets.subject_prefix_fwd', {}, 'WG:') + ' ' + cleanSubj;

        const senderDisplay = email.senderName ? email.senderName + ' <' + email.senderEmail + '>' : email.senderEmail;
        const fwdHeader =
            '\n\n' + t('tickets.forward_header', {}, '---------- Weitergeleitete Nachricht ----------') + '\n' +
            t('tickets.forward_from', {}, 'Von:') + ' ' + senderDisplay + '\n' +
            t('tickets.forward_date', {}, 'Datum:') + ' ' + email.date + '\n' +
            t('tickets.forward_subject', {}, 'Betreff:') + ' ' + email.subject + '\n' +
            t('tickets.forward_to', {}, 'An:') + ' ' + (email.recipientEmail || t('tickets.support_fallback', {}, 'Support')) + '\n\n' +
            email.bodyText;
        const bodyEl = document.getElementById('email-body');
        bodyEl.value = fwdHeader;

        showEmailContextBanner(t('tickets.forward_email_banner', { sender: senderDisplay, date: email.date }, `Weiterleitung der E-Mail von ${senderDisplay} (${email.date})`));

        const submitBtn = document.getElementById('btn-submit-email');
        if (submitBtn) submitBtn.textContent = t('tickets.btn_forward', {}, 'Weiterleiten');

        const formEmail = document.getElementById('form-ticket-email');
        formEmail.scrollIntoView({ behavior: 'smooth', block: 'center' });
        if (extEmail) extEmail.focus();
    }

    function prepareCommentReply(commentId) {
        const c = commentsMap[commentId];
        if (!c) return;

        showTicketActionTab('email');
        document.getElementById('email-reply-to-id').value = '';
        document.getElementById('email-action-type').value = 'reply';

        const reqRadio = document.querySelector('input[name="recipient_type"][value="requester"]');
        if (reqRadio) {
            reqRadio.checked = true;
            toggleRecipientType('requester');
        }

        const ticketTag = '[' + (initialTicket.ticketNumber || '') + ']';
        let cleanSubj = String(initialTicket.title || '').replace(ticketTag, '').trim();
        cleanSubj = cleanSubj.replace(/^((Re|AW|WG|Fwd):\s*)+/i, '').trim();
        document.getElementById('email-subject').value = ticketTag + ' ' + t('tickets.subject_prefix_re', {}, 'Re:') + ' ' + cleanSubj;

        const quoted = String(c.body || '')
            .split('\n')
            .map((l) => '> ' + l)
            .join('\n');
        const quoteHeader = t('tickets.quote_header', { sender: c.authorName, date: c.date }, `--- Ursprüngliche Nachricht von ${c.authorName} am ${c.date} ---`);
        const quoteText = `\n\n${quoteHeader}\n${quoted}`;
        const bodyEl = document.getElementById('email-body');
        bodyEl.value = quoteText;

        showEmailContextBanner(t('tickets.reply_comment_banner', { sender: c.authorName, date: c.date }, `Antwort auf Nachricht von ${c.authorName} (${c.date})`));

        const submitBtn = document.getElementById('btn-submit-email');
        if (submitBtn) submitBtn.textContent = t('tickets.btn_send_reply', {}, 'Antwort senden');

        const formEmail = document.getElementById('form-ticket-email');
        formEmail.scrollIntoView({ behavior: 'smooth', block: 'center' });
        bodyEl.focus();
        bodyEl.setSelectionRange(0, 0);
    }

    function prepareCommentForward(commentId) {
        const c = commentsMap[commentId];
        if (!c) return;

        showTicketActionTab('email');
        document.getElementById('email-reply-to-id').value = '';
        document.getElementById('email-action-type').value = 'forward';

        const extRadio = document.querySelector('input[name="recipient_type"][value="third_party"]');
        if (extRadio) {
            extRadio.checked = true;
            toggleRecipientType('third_party');
        }
        const extEmail = document.getElementById('recipient-email-ext');
        const extName = document.getElementById('recipient-name-ext');
        if (extEmail) extEmail.value = '';
        if (extName) extName.value = '';

        const ticketTag = '[' + (initialTicket.ticketNumber || '') + ']';
        let cleanSubj = String(initialTicket.title || '').replace(ticketTag, '').trim();
        cleanSubj = cleanSubj.replace(/^((Re|AW|WG|Fwd):\s*)+/i, '').trim();
        document.getElementById('email-subject').value = ticketTag + ' ' + t('tickets.subject_prefix_fwd', {}, 'WG:') + ' ' + cleanSubj;

        const fwdHeader =
            '\n\n' + t('tickets.forward_header', {}, '---------- Weitergeleitete Nachricht ----------') + '\n' +
            t('tickets.forward_from', {}, 'Von:') + ' ' + c.authorName + '\n' +
            t('tickets.forward_date', {}, 'Datum:') + ' ' + c.date + '\n\n' +
            c.body;
        const bodyEl = document.getElementById('email-body');
        bodyEl.value = fwdHeader;

        showEmailContextBanner(t('tickets.forward_comment_banner', { sender: c.authorName, date: c.date }, `Weiterleitung der Nachricht von ${c.authorName} (${c.date})`));

        const submitBtn = document.getElementById('btn-submit-email');
        if (submitBtn) submitBtn.textContent = t('tickets.btn_forward', {}, 'Weiterleiten');

        const formEmail = document.getElementById('form-ticket-email');
        formEmail.scrollIntoView({ behavior: 'smooth', block: 'center' });
        if (extEmail) extEmail.focus();
    }

    function prepareTicketInitialReply() {
        showTicketActionTab('email');
        document.getElementById('email-reply-to-id').value = '';
        document.getElementById('email-action-type').value = 'reply';

        const reqRadio = document.querySelector('input[name="recipient_type"][value="requester"]');
        if (reqRadio) {
            reqRadio.checked = true;
            toggleRecipientType('requester');
        }

        const ticketTag = '[' + (initialTicket.ticketNumber || '') + ']';
        let cleanSubj = String(initialTicket.title || '').replace(ticketTag, '').trim();
        cleanSubj = cleanSubj.replace(/^((Re|AW|WG|Fwd):\s*)+/i, '').trim();
        document.getElementById('email-subject').value = ticketTag + ' ' + t('tickets.subject_prefix_re', {}, 'Re:') + ' ' + cleanSubj;

        const senderDisplay = initialTicket.requesterName + ' <' + initialTicket.requesterEmail + '>';
        const quoted = String(initialTicket.description || '')
            .split('\n')
            .map((l) => '> ' + l)
            .join('\n');
        const quoteHeader = t('tickets.quote_header', { sender: senderDisplay, date: initialTicket.date }, `--- Ursprüngliche Nachricht von ${senderDisplay} am ${initialTicket.date} ---`);
        const quoteText = `\n\n${quoteHeader}\n${quoted}`;
        const bodyEl = document.getElementById('email-body');
        bodyEl.value = quoteText;

        showEmailContextBanner(t('tickets.reply_initial_banner', { sender: senderDisplay }, `Antwort auf Ticket-Erstanfrage von ${senderDisplay}`));

        const submitBtn = document.getElementById('btn-submit-email');
        if (submitBtn) submitBtn.textContent = t('tickets.btn_send_reply', {}, 'Antwort senden');

        const formEmail = document.getElementById('form-ticket-email');
        formEmail.scrollIntoView({ behavior: 'smooth', block: 'center' });
        bodyEl.focus();
        bodyEl.setSelectionRange(0, 0);
    }

    function prepareTicketInitialForward() {
        showTicketActionTab('email');
        document.getElementById('email-reply-to-id').value = '';
        document.getElementById('email-action-type').value = 'forward';

        const extRadio = document.querySelector('input[name="recipient_type"][value="third_party"]');
        if (extRadio) {
            extRadio.checked = true;
            toggleRecipientType('third_party');
        }
        const extEmail = document.getElementById('recipient-email-ext');
        const extName = document.getElementById('recipient-name-ext');
        if (extEmail) extEmail.value = '';
        if (extName) extName.value = '';

        const ticketTag = '[' + (initialTicket.ticketNumber || '') + ']';
        let cleanSubj = String(initialTicket.title || '').replace(ticketTag, '').trim();
        cleanSubj = cleanSubj.replace(/^((Re|AW|WG|Fwd):\s*)+/i, '').trim();
        document.getElementById('email-subject').value = ticketTag + ' ' + t('tickets.subject_prefix_fwd', {}, 'WG:') + ' ' + cleanSubj;

        const senderDisplay = initialTicket.requesterName + ' <' + initialTicket.requesterEmail + '>';
        const fwdHeader =
            '\n\n' + t('tickets.forward_header', {}, '---------- Weitergeleitete Nachricht ----------') + '\n' +
            t('tickets.forward_from', {}, 'Von:') + ' ' + senderDisplay + '\n' +
            t('tickets.forward_date', {}, 'Datum:') + ' ' + initialTicket.date + '\n' +
            t('tickets.forward_subject', {}, 'Betreff:') + ' ' + initialTicket.title + '\n\n' +
            initialTicket.description;
        const bodyEl = document.getElementById('email-body');
        bodyEl.value = fwdHeader;

        showEmailContextBanner(t('tickets.forward_initial_banner', { sender: senderDisplay }, `Weiterleitung der Ticket-Erstanfrage von ${senderDisplay}`));

        const submitBtn = document.getElementById('btn-submit-email');
        if (submitBtn) submitBtn.textContent = t('tickets.btn_forward', {}, 'Weiterleiten');

        const formEmail = document.getElementById('form-ticket-email');
        formEmail.scrollIntoView({ behavior: 'smooth', block: 'center' });
        if (extEmail) extEmail.focus();
    }

    function resetEmailForm() {
        document.getElementById('email-reply-to-id').value = '';
        document.getElementById('email-action-type').value = '';
        const banner = document.getElementById('email-context-banner');
        if (banner) banner.style.display = 'none';

        const reqRadio = document.querySelector('input[name="recipient_type"][value="requester"]');
        if (reqRadio) {
            reqRadio.checked = true;
            toggleRecipientType('requester');
        }

        document.getElementById('email-subject').value = '[' + (initialTicket.ticketNumber || '') + '] ' + (initialTicket.title || '');
        document.getElementById('email-body').value = '';

        const submitBtn = document.getElementById('btn-submit-email');
        if (submitBtn) submitBtn.textContent = t('tickets.btn_send_email', {}, 'E-Mail senden');
    }

    const tabComment = document.getElementById('tab-btn-comment');
    const tabEmail = document.getElementById('tab-btn-email');
    if (tabComment) tabComment.addEventListener('click', () => showTicketActionTab('comment'));
    if (tabEmail) tabEmail.addEventListener('click', () => showTicketActionTab('email'));

    document.querySelectorAll('input[name="recipient_type"]').forEach((radio) => {
        radio.addEventListener('change', () => toggleRecipientType(radio.value));
    });

    const resetBtn = document.getElementById('btn-reset-email-form');
    if (resetBtn) {
        resetBtn.addEventListener('click', resetEmailForm);
    }

    document.addEventListener('click', (event) => {
        const actionBtn = event.target.closest('[data-ticket-email-action]');
        if (!actionBtn) return;

        event.preventDefault();
        event.stopPropagation();

        const action = actionBtn.getAttribute('data-ticket-email-action');
        const id = actionBtn.getAttribute('data-target-id') || '';

        switch (action) {
            case 'email-reply':
                prepareEmailReply(id);
                break;
            case 'email-forward':
                prepareEmailForward(id);
                break;
            case 'comment-reply':
                prepareCommentReply(id);
                break;
            case 'comment-forward':
                prepareCommentForward(id);
                break;
            case 'initial-reply':
                prepareTicketInitialReply();
                break;
            case 'initial-forward':
                prepareTicketInitialForward();
                break;
        }
    });
}

export function initTickets() {
    initTicketList();
    initCreateIncident();
    initCreateRequest();
    initCreateChange();
    initTicketDetail();
    initTicketSidebarViewportBounds();
}
