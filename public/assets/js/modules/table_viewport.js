/**
 * ServiceAnker – Viewport-angepasster Tabellenrahmen, dynamische Auto-Paginierung (F-102)
 * & app-interner Tabellen-Vollbildmodus / Fokusmodus (F-121).
 *
 * - F-102: Misst in Einzel-Tabellen-Views die nutzbare Höhe zwischen Tabellenkopf und
 *   Paginierungsleiste, persistiert die berechnete Zeilenanzahl gerätelokal im nicht-sensiblen
 *   UI-Cookie `sa_vp_rows` und synchronisiert im aktiven `Auto`-Modus `<tbody>` + `.table-pagination-bar`.
 * - F-121: Maximiert jede paginierte Datentabelle auf Wunsch als leicht eingerücktes Vollbild-Overlay
 *   mit kompakter Kopfzeile, ein-/ausklappbarer Filterleiste, dynamischem `Auto` ohne Cookie-Überschreibung,
 *   flackerfreiem AJAX-Blättern, hierarchischem `Esc`-Beenden und Tab-lokaler `sessionStorage`-Persistenz.
 */

import { t } from './i18n.js';

// =========================================================================
// Konstanten & Zustand
// =========================================================================

const COOKIE_NAME = 'sa_vp_rows';
const COOKIE_MAX_AGE_SECONDS = 2592000; // 30 Tage
const COOKIE_MAX_BYTES = 1024;
const COOKIE_MAX_ENTRIES = 32;
const VIEWPORT_ROWS_PARAM = 'vp_rows';
const MIN_SCROLLBOX_HEIGHT = 220;
const RESIZE_DEBOUNCE_MS = 300;
const HEIGHT_CHANGE_THRESHOLD_PX = 12;
const VIEWPORT_KEY_RE = /^[a-z0-9_]{1,32}$/;

const FS_STORAGE_KEY = 'serviceanker:table_fullscreen';
const FS_STORAGE_MAX_ENTRIES = 32;
const FS_KEY_RE = /^[a-z0-9_-]{1,64}$/;
const IGNORED_FILTER_NAMES = new Set([
    'page',
    'per_page',
    'vp_rows',
    'tab',
    'subtab',
    '_csrf_token',
    'view',
    'sbom_page',
    'sbom_per_page',
]);

const desktopMediaQuery = typeof window !== 'undefined' && typeof window.matchMedia === 'function'
    ? window.matchMedia('(min-width: 993px) and (min-height: 700px)')
    : null;

/** @type {Map<HTMLElement, object>} */
const cardControllers = new Map();
/** @type {Map<string, object>} */
const controllersByKey = new Map();
/** @type {object|null} */
let activeFullscreenState = null;
let globalFullscreenListenersBound = false;
let overlayWasOpenOnEscCapture = false;

// =========================================================================
// Allgemeine Hilfsfunktionen (Cookie, Storage, Icons, Messungen)
// =========================================================================

function clamp(value, minVal, maxVal) {
    return Math.max(minVal, Math.min(value, maxVal));
}

function formatCountNumber(num) {
    const safe = Number.isFinite(num) ? Math.max(0, Math.round(num)) : 0;
    try {
        const locale = (document.documentElement.getAttribute('lang') || 'de').trim() || 'de';
        return new Intl.NumberFormat(locale).format(safe);
    } catch {
        return String(safe);
    }
}

function formatItemsCountBadge(total, visible = null) {
    const safeTotal = Number.isFinite(total) ? Math.max(0, Math.round(total)) : 0;
    if (visible !== null && Number.isFinite(visible)) {
        const safeVisible = Math.max(0, Math.round(visible));
        if (safeVisible < safeTotal) {
            return t(
                'table_fullscreen.items_count_filtered',
                { visible: formatCountNumber(safeVisible), total: formatCountNumber(safeTotal) },
                `${safeVisible} von ${safeTotal} Einträgen`,
            );
        }
    }
    if (safeTotal === 1) {
        return t('table_fullscreen.items_count_one', {}, '1 Eintrag');
    }
    return t('table_fullscreen.items_count', { count: formatCountNumber(safeTotal) }, `${safeTotal} Einträge`);
}

function isEmptyPlaceholderRow(tr) {
    if (
        tr.classList.contains('empty-row')
        || tr.hasAttribute('data-empty-row')
        || tr.querySelector('.empty-cell, .empty-state, .ticket-empty-cell') !== null
    ) {
        return true;
    }
    const cells = tr.children;
    if (cells.length === 1 && cells[0].tagName === 'TD') {
        const colspan = Number.parseInt(cells[0].getAttribute('colspan') || '1', 10);
        if (Number.isFinite(colspan) && colspan >= 2) {
            return true;
        }
    }
    return false;
}

function isRowFilteredHidden(tr) {
    return tr.hidden
        || tr.classList.contains('is-hidden')
        || tr.style.display === 'none'
        || tr.getAttribute('aria-hidden') === 'true';
}

function createIconSvg(iconName) {
    const svgNs = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(svgNs, 'svg');
    svg.setAttribute('class', 'icon');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');

    const appendEl = (tag, attrs) => {
        const el = document.createElementNS(svgNs, tag);
        for (const [k, v] of Object.entries(attrs)) {
            el.setAttribute(k, v);
        }
        svg.appendChild(el);
    };

    if (iconName === 'minimize-2') {
        appendEl('polyline', { points: '4 14 10 14 10 20' });
        appendEl('polyline', { points: '20 10 14 10 14 4' });
        appendEl('line', { x1: '14', y1: '10', x2: '21', y2: '3' });
        appendEl('line', { x1: '3', y1: '21', x2: '10', y2: '14' });
    } else if (iconName === 'filter') {
        appendEl('polygon', { points: '22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3' });
    } else {
        appendEl('polyline', { points: '15 3 21 3 21 9' });
        appendEl('polyline', { points: '9 21 3 21 3 15' });
        appendEl('line', { x1: '21', y1: '3', x2: '14', y2: '10' });
        appendEl('line', { x1: '3', y1: '21', x2: '10', y2: '14' });
    }

    return svg;
}

function readViewportCookieMap() {
    const map = new Map();
    const rawCookie = document.cookie || '';
    if (rawCookie === '') {
        return map;
    }

    const prefix = `${COOKIE_NAME}=`;
    const cookiePart = rawCookie
        .split(';')
        .map((part) => part.trim())
        .find((part) => part.startsWith(prefix));

    if (!cookiePart) {
        return map;
    }

    let decoded = '';
    try {
        decoded = decodeURIComponent(cookiePart.slice(prefix.length));
    } catch {
        return map;
    }

    if (decoded === '' || decoded.length > COOKIE_MAX_BYTES) {
        return map;
    }

    for (const item of decoded.split(',').slice(0, COOKIE_MAX_ENTRIES)) {
        const trimmed = item.trim();
        const sep = trimmed.indexOf(':');
        if (sep <= 0) {
            continue;
        }
        const key = trimmed.slice(0, sep).trim();
        const valStr = trimmed.slice(sep + 1).trim();
        if (!VIEWPORT_KEY_RE.test(key) || !/^\d{1,3}$/.test(valStr)) {
            continue;
        }
        const num = Number.parseInt(valStr, 10);
        if (num > 0) {
            map.set(key, num);
        }
    }

    return map;
}

function writeViewportCookie(vpKey, rows) {
    if (!VIEWPORT_KEY_RE.test(vpKey) || !Number.isFinite(rows) || rows <= 0) {
        return;
    }

    const map = readViewportCookieMap();
    // Neu geschriebenen Schlüssel ans Ende schieben (LRU-Verhalten bei Limit > 32)
    map.delete(vpKey);
    map.set(vpKey, Math.round(rows));

    while (map.size > COOKIE_MAX_ENTRIES) {
        const oldestKey = map.keys().next().value;
        if (oldestKey === undefined) {
            break;
        }
        map.delete(oldestKey);
    }

    let serialized = Array.from(map.entries())
        .map(([k, v]) => `${k}:${v}`)
        .join(',');

    while (serialized.length > COOKIE_MAX_BYTES && map.size > 1) {
        const oldestKey = map.keys().next().value;
        if (oldestKey === undefined) {
            break;
        }
        map.delete(oldestKey);
        serialized = Array.from(map.entries())
            .map(([k, v]) => `${k}:${v}`)
            .join(',');
    }

    const secureFlag = window.location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = `${COOKIE_NAME}=${encodeURIComponent(serialized)}; Path=/; SameSite=Lax; Max-Age=${COOKIE_MAX_AGE_SECONDS}${secureFlag}`;
}

function readFullscreenStorageMap() {
    const map = new Map();
    try {
        const raw = window.sessionStorage.getItem(FS_STORAGE_KEY);
        if (!raw || raw.length > 4096) {
            return map;
        }
        const parsed = JSON.parse(raw);
        if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
            return map;
        }
        for (const [pathKey, fsKey] of Object.entries(parsed).slice(0, FS_STORAGE_MAX_ENTRIES)) {
            if (typeof pathKey === 'string' && pathKey.startsWith('/') && typeof fsKey === 'string' && FS_KEY_RE.test(fsKey)) {
                map.set(pathKey, fsKey);
            }
        }
    } catch {
        // Privater Modus oder blockiertes sessionStorage: stillschweigend ignorieren
    }
    return map;
}

function writeFullscreenStorageMap(map) {
    try {
        while (map.size > FS_STORAGE_MAX_ENTRIES) {
            const oldestKey = map.keys().next().value;
            if (oldestKey === undefined) {
                break;
            }
            map.delete(oldestKey);
        }
        if (map.size === 0) {
            window.sessionStorage.removeItem(FS_STORAGE_KEY);
            return;
        }
        const obj = {};
        for (const [k, v] of map.entries()) {
            obj[k] = v;
        }
        window.sessionStorage.setItem(FS_STORAGE_KEY, JSON.stringify(obj));
    } catch {
        // Ignorieren, falls Storage nicht schreibbar ist
    }
}

function saveFullscreenState(pathname, fsKey) {
    if (!pathname.startsWith('/') || !FS_KEY_RE.test(fsKey)) {
        return;
    }
    const map = readFullscreenStorageMap();
    map.delete(pathname);
    map.set(pathname, fsKey);
    writeFullscreenStorageMap(map);
}

function clearFullscreenState(pathname) {
    const map = readFullscreenStorageMap();
    if (map.delete(pathname)) {
        writeFullscreenStorageMap(map);
    }
}

function measureMedianRowHeight(tbody, fallbackHeight) {
    if (!tbody) {
        return fallbackHeight;
    }

    const rows = Array.from(tbody.querySelectorAll(':scope > tr')).filter(
        (tr) => tr.offsetParent !== null && !tr.querySelector('.empty-cell, .empty-state, .ticket-empty-cell'),
    );

    const groupedHeights = new Map();
    const standaloneHeights = [];

    for (const tr of rows) {
        const h = tr.getBoundingClientRect().height;
        if (!Number.isFinite(h) || h < 12) {
            continue;
        }
        const groupId = (tr.getAttribute('data-vp-item-group') || '').trim();
        if (groupId !== '') {
            groupedHeights.set(groupId, (groupedHeights.get(groupId) || 0) + h);
        } else if (h >= 18) {
            standaloneHeights.push(h);
        }
    }

    const heights = groupedHeights.size > 0
        ? Array.from(groupedHeights.values()).filter((h) => h >= 18)
        : standaloneHeights;

    if (heights.length === 0) {
        return fallbackHeight;
    }

    heights.sort((a, b) => a - b);
    const mid = Math.floor(heights.length / 2);
    return heights.length % 2 === 1
        ? heights[mid]
        : (heights[mid - 1] + heights[mid]) / 2;
}

function readCardConfig(card) {
    const vpKey = (card.getAttribute('data-vp-key') || '').trim();
    const isAuto = card.getAttribute('data-vp-auto') === '1';
    const page = Math.max(1, Number.parseInt(card.getAttribute('data-vp-page') || '1', 10) || 1);
    const perPage = Math.max(1, Number.parseInt(card.getAttribute('data-vp-per-page') || '25', 10) || 25);
    const total = Math.max(0, Number.parseInt(card.getAttribute('data-vp-total') || '0', 10) || 0);
    const minRows = Math.max(1, Number.parseInt(card.getAttribute('data-vp-min') || '5', 10) || 5);
    const maxRows = Math.max(minRows, Number.parseInt(card.getAttribute('data-vp-max') || '100', 10) || 100);
    const pageParam = (card.getAttribute('data-vp-page-param') || 'page').trim() || 'page';
    const perPageParam = (card.getAttribute('data-vp-per-page-param') || 'per_page').trim() || 'per_page';
    const estRowHeight = clamp(
        Number.parseInt(card.getAttribute('data-vp-est-row-height') || '48', 10) || 48,
        28,
        120,
    );

    return {
        vpKey,
        isAuto,
        page,
        perPage,
        total,
        minRows,
        maxRows,
        pageParam,
        perPageParam,
        estRowHeight,
    };
}

function resolveCardFullscreenKey(card) {
    const candidates = [
        card.getAttribute('data-vp-key'),
        card.getAttribute('data-fs-key'),
        card.querySelector('[data-table-fullscreen-toggle="true"]')?.getAttribute('data-fs-key'),
        card.querySelector('[data-table-pagination-bar="true"]')?.getAttribute('data-fs-key'),
        card.querySelector('[data-table-footer-bar="true"]')?.getAttribute('data-fs-key'),
    ];

    for (const raw of candidates) {
        const clean = (raw || '').trim().toLowerCase();
        if (clean !== '' && FS_KEY_RE.test(clean)) {
            return clean;
        }
    }

    return '';
}

function resolveCardCountState(card) {
    const footerBar = card.querySelector('[data-table-footer-bar="true"]');
    const isLiveCount = card.getAttribute('data-table-live-count') === 'true'
        || footerBar?.getAttribute('data-table-live-count') === 'true';

    if (isLiveCount) {
        const tbody = card.querySelector('.table-responsive table tbody');
        if (tbody) {
            const dataRows = Array.from(tbody.querySelectorAll(':scope > tr')).filter((tr) => !isEmptyPlaceholderRow(tr));
            const total = dataRows.length;
            const visible = dataRows.filter((tr) => !isRowFilteredHidden(tr)).length;
            return { total, visible, isFiltered: visible < total };
        }
    }

    const total = resolveCardTotalCount(card);
    return { total, visible: total, isFiltered: false };
}

function resolveCardTotalCount(card) {
    const bar = card.querySelector('[data-table-pagination-bar="true"], [data-table-footer-bar="true"]');
    if (bar) {
        const barTotal = Number.parseInt(bar.getAttribute('data-fs-total') || '', 10);
        if (Number.isFinite(barTotal) && barTotal >= 0) {
            return barTotal;
        }
    }

    const vpTotalAttr = card.getAttribute('data-vp-total');
    if (vpTotalAttr !== null && vpTotalAttr !== '') {
        const vpTotal = Number.parseInt(vpTotalAttr, 10);
        if (Number.isFinite(vpTotal) && vpTotal >= 0) {
            return vpTotal;
        }
    }

    const tbody = card.querySelector('.table-responsive table tbody');
    if (!tbody) {
        return 0;
    }

    return Array.from(tbody.querySelectorAll(':scope > tr')).filter(
        (tr) => !isEmptyPlaceholderRow(tr),
    ).length;
}

function stripTrailingCountSuffix(text) {
    return text.replace(/\s*\(\d[\d.,\s]*\)\s*$/, '').trim();
}

function resolveCardTitle(card) {
    const explicit = (card.getAttribute('data-fs-title') || '').trim();
    if (explicit !== '') {
        return stripTrailingCountSuffix(explicit) || explicit;
    }

    const cardHeading = card.querySelector(
        ':scope > .card-header h2, :scope > .card-header h3, :scope > .card-header h4, :scope > h2, :scope > h3, :scope > h4',
    );
    if (cardHeading) {
        const headingText = stripTrailingCountSuffix((cardHeading.textContent || '').replace(/\s+/g, ' ').trim());
        if (headingText !== '') {
            return headingText;
        }
    }

    const topbarTitle = (document.querySelector('.topbar-title-text')?.textContent || '').replace(/\s+/g, ' ').trim();
    if (topbarTitle !== '') {
        return topbarTitle;
    }

    const docTitle = (document.title || '').split('–')[0].trim();
    return docTitle || t('table_fullscreen.dialog_aria', {}, 'Tabellen-Vollbildansicht');
}

function findFilterContainer(card, fsKey) {
    if (fsKey !== '') {
        const explicitTargets = Array.from(document.querySelectorAll('[data-fs-filter-target]'));
        const explicit = explicitTargets.find(
            (el) => (el.getAttribute('data-fs-filter-target') || '').trim().toLowerCase() === fsKey && !card.contains(el),
        );
        if (explicit instanceof HTMLElement) {
            return explicit;
        }
    }

    let sibling = card.previousElementSibling;
    while (sibling) {
        if (
            sibling.matches('[data-table-viewport="true"], [data-table-fullscreen-card="true"]')
            || sibling.querySelector('[data-table-fullscreen-toggle="true"]')
        ) {
            break;
        }
        if (sibling.classList.contains('filter-card')) {
            return sibling;
        }
        sibling = sibling.previousElementSibling;
    }

    return null;
}

function countActiveFilters(filterEl) {
    if (!filterEl) {
        return 0;
    }

    const form = filterEl.matches('form') ? filterEl : filterEl.querySelector('form');
    const scopeRoot = form || filterEl;
    const isClientOnlyScope = !form;

    let count = 0;
    const seenRadioNames = new Set();
    const fields = scopeRoot.querySelectorAll('input, select, textarea');

    for (const field of fields) {
        if (field.disabled) {
            continue;
        }
        const name = (field.getAttribute('name') || '').trim();
        if (name !== '' && IGNORED_FILTER_NAMES.has(name)) {
            continue;
        }
        if (name === '' && !isClientOnlyScope) {
            continue;
        }

        if (field instanceof HTMLInputElement) {
            const type = (field.type || 'text').toLowerCase();
            if (type === 'hidden' || type === 'submit' || type === 'button' || type === 'reset' || type === 'file') {
                continue;
            }
            if (type === 'checkbox') {
                if (field.checked) {
                    count += 1;
                }
            } else if (type === 'radio') {
                const radioKey = name || field.id || '__radio__';
                if (field.checked && field.value.trim() !== '' && !seenRadioNames.has(radioKey)) {
                    seenRadioNames.add(radioKey);
                    count += 1;
                }
            } else if (field.value.trim() !== '') {
                count += 1;
            }
        } else if (field instanceof HTMLSelectElement) {
            const hasEmptyOption = Array.from(field.options).some((opt) => opt.value === '');
            if (hasEmptyOption) {
                if (field.value.trim() !== '') {
                    count += 1;
                }
            } else if (field.selectedIndex > 0) {
                count += 1;
            }
        } else if (field instanceof HTMLTextAreaElement) {
            if (field.value.trim() !== '') {
                count += 1;
            }
        }
    }

    return count;
}

function isElementVisiblyOpen(el) {
    if (!(el instanceof HTMLElement)) {
        return false;
    }
    if (el.hidden || el.classList.contains('is-hidden')) {
        return false;
    }
    const style = window.getComputedStyle(el);
    return style.display !== 'none' && style.visibility !== 'hidden' && style.opacity !== '0';
}

function hasOpenHigherOverlay(activeCard) {
    const selectors = [
        '.sa-modal-backdrop',
        '.modal-backdrop-spotlight',
        '.app-modal-overlay.is-open',
        '.adm-mail-modal-overlay.is-open',
        '[data-modal-overlay].is-open',
        '.modal.is-open',
        '.modal.open',
        '.modal.show',
        '.th-filter-popover',
        '.column-picker-popover',
        '.dropdown-menu.is-open',
        '.dropdown-menu.show',
        '.ss-dropdown.is-open',
        '.searchable-select-dropdown.is-open',
    ];

    for (const sel of selectors) {
        const matches = document.querySelectorAll(sel);
        for (const el of matches) {
            if (el === activeCard) {
                continue;
            }
            if (isElementVisiblyOpen(el)) {
                return true;
            }
        }
    }

    const openDialogs = document.querySelectorAll('[role="dialog"], [role="alertdialog"]');
    for (const dlg of openDialogs) {
        if (dlg === activeCard) {
            continue;
        }
        if (isElementVisiblyOpen(dlg)) {
            return true;
        }
    }

    return false;
}

function findMatchingCardInDoc(doc, fsKey, isViewportCard) {
    if (isViewportCard) {
        const vpMatch = Array.from(doc.querySelectorAll('[data-table-viewport="true"]')).find(
            (el) => (el.getAttribute('data-vp-key') || '').trim().toLowerCase() === fsKey,
        );
        if (vpMatch) {
            return vpMatch;
        }
    }

    const explicitCard = Array.from(doc.querySelectorAll('[data-table-fullscreen-card="true"]')).find(
        (el) => (el.getAttribute('data-fs-key') || '').trim().toLowerCase() === fsKey,
    );
    if (explicitCard) {
        return explicitCard;
    }

    const bar = Array.from(doc.querySelectorAll('[data-table-pagination-bar="true"], [data-table-footer-bar="true"]')).find(
        (el) => (el.getAttribute('data-fs-key') || '').trim().toLowerCase() === fsKey,
    );
    if (bar) {
        return bar.closest('.card, .table-fs-subpanel, section');
    }

    return null;
}

function syncFilterFormPerPage(filterEl, incomingDoc, fsKey, perPageParam) {
    if (!filterEl || !incomingDoc || !perPageParam) {
        return;
    }

    const currentForm = filterEl.matches('form') ? filterEl : filterEl.querySelector('form');
    if (!currentForm) {
        return;
    }

    let incomingForm = null;
    const explicitIncoming = Array.from(incomingDoc.querySelectorAll('[data-fs-filter-target]')).find(
        (el) => (el.getAttribute('data-fs-filter-target') || '').trim().toLowerCase() === fsKey,
    );
    if (explicitIncoming) {
        incomingForm = explicitIncoming.matches('form') ? explicitIncoming : explicitIncoming.querySelector('form');
    } else {
        const currentAction = currentForm.getAttribute('action') || '';
        incomingForm = Array.from(incomingDoc.querySelectorAll('.filter-card form')).find(
            (f) => (f.getAttribute('action') || '') === currentAction,
        ) || incomingDoc.querySelector('.filter-card form');
    }

    if (!incomingForm) {
        return;
    }

    const incomingHidden = Array.from(incomingForm.querySelectorAll('input[type="hidden"]')).find(
        (inp) => inp.getAttribute('name') === perPageParam,
    );
    const currentHidden = Array.from(currentForm.querySelectorAll('input[type="hidden"]')).find(
        (inp) => inp.getAttribute('name') === perPageParam,
    );

    if (incomingHidden) {
        const val = incomingHidden.getAttribute('value') || '';
        if (currentHidden) {
            currentHidden.setAttribute('value', val);
            currentHidden.value = val;
        } else {
            const created = document.createElement('input');
            created.type = 'hidden';
            created.name = perPageParam;
            created.value = val;
            currentForm.prepend(created);
        }
    } else if (currentHidden) {
        currentHidden.remove();
    }
}

// =========================================================================
// Karten-Controller (Viewport Auto-Sizing F-102 + Vollbild-Synchronisation F-121)
// =========================================================================

function createCardController(card) {
    if (cardControllers.has(card)) {
        return cardControllers.get(card);
    }

    const isViewportCard = card.getAttribute('data-table-viewport') === 'true';
    const fsKey = resolveCardFullscreenKey(card);
    const scrollBox = card.querySelector('.table-responsive');
    const table = scrollBox ? scrollBox.querySelector('table') : null;

    if (!scrollBox || !table || fsKey === '') {
        return null;
    }

    let resizeTimer = null;
    let activeAbortController = null;
    let activeFetchUrl = '';
    let lastMeasuredHeight = -1;
    let hasInitialCalibrationRun = false;

    const isFullscreen = () => card.classList.contains('is-table-fullscreen');

    const computeTargetRows = () => {
        if (!isViewportCard) {
            return null;
        }
        const config = readCardConfig(card);
        const currentScrollHeight = scrollBox.clientHeight;
        if (currentScrollHeight <= 0) {
            return null;
        }
        const thead = table.querySelector('thead');
        const tbody = table.querySelector('tbody');
        const theadHeight = thead ? thead.getBoundingClientRect().height : 0;
        const availableBodyHeight = Math.max(0, currentScrollHeight - theadHeight - 4);
        const rowHeight = measureMedianRowHeight(tbody, config.estRowHeight);
        return clamp(Math.floor(availableBodyHeight / Math.max(18, rowHeight)), config.minRows, config.maxRows);
    };

    const syncToggleButtonState = (open) => {
        const toggleBtn = card.querySelector('[data-table-fullscreen-toggle="true"]');
        if (!(toggleBtn instanceof HTMLButtonElement)) {
            return;
        }
        toggleBtn.setAttribute('aria-pressed', open ? 'true' : 'false');
        toggleBtn.setAttribute(
            'title',
            open
                ? t('table_fullscreen.exit_title', {}, 'Tabellen-Vollbildmodus beenden (Esc)')
                : t('table_fullscreen.enter_title', {}, 'Tabelle im Vollbildmodus öffnen'),
        );
        toggleBtn.setAttribute(
            'aria-label',
            open
                ? t('table_fullscreen.exit', {}, 'Vollbild beenden')
                : t('table_fullscreen.enter', {}, 'Vollbild'),
        );
        const labelSpan = toggleBtn.querySelector('.table-fullscreen-toggle-label');
        if (labelSpan) {
            labelSpan.textContent = open
                ? t('table_fullscreen.exit', {}, 'Vollbild beenden')
                : t('table_fullscreen.enter', {}, 'Vollbild');
        }
    };

    const fetchTableUpdate = async (fetchUrl, options = {}) => {
        const {
            pushHistory = false,
            cleanHistoryUrl = null,
            partialHeader = 'table-viewport',
            fallbackOnFailure = false,
        } = options;

        let parsedTarget;
        try {
            parsedTarget = new URL(fetchUrl, window.location.href);
        } catch {
            return false;
        }

        // Strikte Same-Origin- & Same-Pathname-Grenze für partiellen DOM-Tausch
        if (parsedTarget.origin !== window.location.origin || parsedTarget.pathname !== window.location.pathname) {
            if (fallbackOnFailure) {
                window.location.assign(parsedTarget.toString());
            }
            return false;
        }

        if (activeAbortController && activeFetchUrl === parsedTarget.toString()) {
            return false;
        }
        if (activeAbortController) {
            activeAbortController.abort();
        }
        const controller = new AbortController();
        activeAbortController = controller;
        activeFetchUrl = parsedTarget.toString();

        card.classList.add('is-vp-loading');
        card.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(parsedTarget.toString(), {
                method: 'GET',
                credentials: 'same-origin',
                signal: controller.signal,
                headers: {
                    'X-ServiceAnker-Partial': partialHeader,
                },
            });

            if (controller.signal.aborted) {
                return false;
            }

            if (response.redirected) {
                const redirectedUrl = new URL(response.url, window.location.origin);
                if (redirectedUrl.origin === window.location.origin && redirectedUrl.pathname !== window.location.pathname) {
                    window.location.assign(redirectedUrl.toString());
                    return false;
                }
            }

            if (!response.ok) {
                if (fallbackOnFailure) {
                    window.location.assign((cleanHistoryUrl || parsedTarget).toString());
                }
                return false;
            }

            const html = await response.text();
            if (controller.signal.aborted) {
                return false;
            }

            const doc = new DOMParser().parseFromString(html, 'text/html');
            const incomingCard = findMatchingCardInDoc(doc, fsKey, isViewportCard);
            if (!incomingCard) {
                if (fallbackOnFailure) {
                    window.location.assign((cleanHistoryUrl || parsedTarget).toString());
                }
                return false;
            }

            const incomingTbody = incomingCard.querySelector('.table-responsive table tbody');
            const currentTbody = table.querySelector('tbody');
            if (!incomingTbody || !currentTbody) {
                if (fallbackOnFailure) {
                    window.location.assign((cleanHistoryUrl || parsedTarget).toString());
                }
                return false;
            }

            const importedRows = Array.from(incomingTbody.childNodes).map((node) => document.importNode(node, true));
            currentTbody.replaceChildren(...importedRows);

            const incomingBar = incomingCard.querySelector('.table-pagination-bar');
            const currentBar = card.querySelector('.table-pagination-bar');
            if (incomingBar && currentBar) {
                currentBar.replaceWith(document.importNode(incomingBar, true));
            } else if (incomingBar && !currentBar) {
                const parent = scrollBox.parentElement || card;
                parent.appendChild(document.importNode(incomingBar, true));
            } else if (!incomingBar && currentBar) {
                currentBar.remove();
            }

            // Optionale gekoppelte Kopfzeilen-Badges (z. B. Seitenanzeige) mitsynchronisieren
            card.querySelectorAll('[data-vp-sync]').forEach((targetEl) => {
                const syncKey = targetEl.getAttribute('data-vp-sync');
                if (!syncKey) {
                    return;
                }
                const incomingSync = Array.from(incomingCard.querySelectorAll('[data-vp-sync]')).find(
                    (el) => el.getAttribute('data-vp-sync') === syncKey,
                );
                if (incomingSync) {
                    targetEl.textContent = incomingSync.textContent;
                }
            });

            if (isViewportCard) {
                for (const attr of ['data-vp-auto', 'data-vp-page', 'data-vp-per-page', 'data-vp-total']) {
                    const val = incomingCard.getAttribute(attr);
                    if (val !== null) {
                        card.setAttribute(attr, val);
                    }
                }
            }

            const currentlyFullscreen = isFullscreen();
            syncToggleButtonState(currentlyFullscreen);

            // Live-Treffer-Badge & Filterformular-per_page synchronisieren
            if (activeFullscreenState && activeFullscreenState.controller === cardController) {
                updateFullscreenHeaderCount(activeFullscreenState);
                const barParam = card.querySelector('[data-table-pagination-bar="true"]')?.getAttribute('data-fs-per-page-param') || '';
                const perPageParam = isViewportCard
                    ? readCardConfig(card).perPageParam
                    : (barParam.trim() || 'per_page');
                syncFilterFormPerPage(activeFullscreenState.filterEl, doc, fsKey, perPageParam);
            }

            scrollBox.scrollTop = 0;

            const historyTarget = cleanHistoryUrl ? new URL(cleanHistoryUrl, window.location.href) : new URL(parsedTarget.toString());
            historyTarget.searchParams.delete(VIEWPORT_ROWS_PARAM);

            if (historyTarget.toString() !== window.location.href) {
                if (pushHistory) {
                    window.history.pushState({ saTableFs: currentlyFullscreen, fsKey }, '', historyTarget.toString());
                } else {
                    window.history.replaceState(window.history.state, '', historyTarget.toString());
                }
            }

            const updatedConfig = isViewportCard ? readCardConfig(card) : null;
            document.dispatchEvent(new CustomEvent('serviceanker:table-updated', {
                detail: {
                    container: card,
                    vpKey: updatedConfig ? updatedConfig.vpKey : fsKey,
                    fsKey,
                    page: updatedConfig ? updatedConfig.page : 1,
                    perPage: updatedConfig ? updatedConfig.perPage : 0,
                    isFullscreen: currentlyFullscreen,
                },
            }));

            return true;
        } catch (err) {
            if (err && err.name === 'AbortError') {
                return false;
            }
            if (fallbackOnFailure) {
                window.location.assign((cleanHistoryUrl || parsedTarget).toString());
            }
            return false;
        } finally {
            if (activeAbortController === controller) {
                activeAbortController = null;
                activeFetchUrl = '';
                card.classList.remove('is-vp-loading');
                card.removeAttribute('aria-busy');
            }
        }
    };

    const fetchAutoViewportRows = async (config, targetRows) => {
        const firstVisibleOffset = Math.max(0, (config.page - 1) * config.perPage);
        const nextPage = Math.max(1, Math.floor(firstVisibleOffset / targetRows) + 1);

        const fetchUrl = new URL(window.location.href);
        fetchUrl.searchParams.delete(config.perPageParam);
        if (nextPage > 1) {
            fetchUrl.searchParams.set(config.pageParam, String(nextPage));
        } else {
            fetchUrl.searchParams.delete(config.pageParam);
        }
        fetchUrl.searchParams.set(VIEWPORT_ROWS_PARAM, String(targetRows));

        const cleanUrl = new URL(fetchUrl.toString());
        cleanUrl.searchParams.delete(VIEWPORT_ROWS_PARAM);

        await fetchTableUpdate(fetchUrl.toString(), {
            pushHistory: false,
            cleanHistoryUrl: cleanUrl.toString(),
            partialHeader: isFullscreen() ? 'table-fullscreen' : 'table-viewport',
            fallbackOnFailure: false,
        });
    };

    const evaluateViewport = (isInitialCall) => {
        if (!isViewportCard) {
            return;
        }

        const inFullscreen = isFullscreen();

        if (!inFullscreen) {
            if (desktopMediaQuery && !desktopMediaQuery.matches) {
                card.classList.remove('is-viewport-fallback');
                return;
            }

            // Synchron prüfen, ob genug Netto-Höhe für den Viewport-Rahmen existiert (ohne sichtbares Flackern)
            card.classList.remove('is-viewport-fallback');
            const currentScrollHeight = scrollBox.clientHeight;
            if (currentScrollHeight < MIN_SCROLLBOX_HEIGHT) {
                card.classList.add('is-viewport-fallback');
                return;
            }
        } else {
            card.classList.remove('is-viewport-fallback');
        }

        const currentScrollHeight = scrollBox.clientHeight;
        if (currentScrollHeight <= 0) {
            return;
        }

        // Anti-Thrashing: nach Erstkalibrierung nur bei echter Höhenänderung neu berechnen
        if (
            !isInitialCall
            && hasInitialCalibrationRun
            && lastMeasuredHeight > 0
            && Math.abs(currentScrollHeight - lastMeasuredHeight) < HEIGHT_CHANGE_THRESHOLD_PX
        ) {
            return;
        }

        const config = readCardConfig(card);
        const targetRows = computeTargetRows();
        if (targetRows === null) {
            return;
        }

        lastMeasuredHeight = currentScrollHeight;
        hasInitialCalibrationRun = true;

        // Normalmodus-Cookie `sa_vp_rows` im Vollbildmodus NICHT überschreiben (F-121)
        if (!inFullscreen) {
            writeViewportCookie(config.vpKey, targetRows);
        }

        if (!config.isAuto) {
            return;
        }

        if (targetRows === config.perPage) {
            return;
        }

        // Wenn ohnehin bereits sämtliche Treffer auf der Seite angezeigt werden, ist kein Nachladen nötig
        if (config.total <= Math.min(targetRows, config.perPage)) {
            return;
        }

        // Laufende Checkbox-Mehrfachauswahl nicht durch ein automatisches Nachladen zerstören
        const tbody = table.querySelector('tbody');
        if (tbody && tbody.querySelector('input[type="checkbox"]:checked') !== null) {
            return;
        }

        void fetchAutoViewportRows(config, targetRows);
    };

    const onFullscreenExited = (preFullscreenAutoPerPage) => {
        if (!isViewportCard) {
            return;
        }
        lastMeasuredHeight = -1;
        const config = readCardConfig(card);

        if (desktopMediaQuery && !desktopMediaQuery.matches) {
            // Auf kleinen Bildschirmen ohne Desktop-Viewport-Rahmen: Auto-Zeilenanzahl bei Bedarf zurücksetzen
            if (
                config.isAuto
                && Number.isFinite(preFullscreenAutoPerPage)
                && preFullscreenAutoPerPage > 0
                && preFullscreenAutoPerPage !== config.perPage
                && config.total > Math.min(preFullscreenAutoPerPage, config.perPage)
            ) {
                const tbody = table.querySelector('tbody');
                if (!tbody || tbody.querySelector('input[type="checkbox"]:checked') === null) {
                    void fetchAutoViewportRows(config, preFullscreenAutoPerPage);
                }
            }
            return;
        }

        evaluateViewport(true);
    };

    const scheduleEvaluation = () => {
        if (!isViewportCard) {
            return;
        }
        if (resizeTimer !== null) {
            window.clearTimeout(resizeTimer);
        }
        resizeTimer = window.setTimeout(() => {
            resizeTimer = null;
            evaluateViewport(false);
        }, RESIZE_DEBOUNCE_MS);
    };

    if (isViewportCard) {
        if (typeof ResizeObserver === 'function') {
            const observer = new ResizeObserver(() => {
                scheduleEvaluation();
            });
            observer.observe(scrollBox);
        }

        window.addEventListener('resize', scheduleEvaluation, { passive: true });
        if (desktopMediaQuery && typeof desktopMediaQuery.addEventListener === 'function') {
            desktopMediaQuery.addEventListener('change', scheduleEvaluation);
        }

        // Erstmessung nach dem ersten Frame (sobald Flex-Layout vollständig berechnet ist)
        window.requestAnimationFrame(() => {
            evaluateViewport(true);
        });
    }

    const syncLiveFooterCount = () => {
        const footerBar = card.querySelector('[data-table-footer-bar="true"]');
        const isLiveCount = card.getAttribute('data-table-live-count') === 'true'
            || footerBar?.getAttribute('data-table-live-count') === 'true';
        if (!isLiveCount) {
            return;
        }
        const { total, visible, isFiltered } = resolveCardCountState(card);
        if (footerBar) {
            footerBar.setAttribute('data-fs-total', String(total));
            const countEl = footerBar.querySelector('[data-table-footer-count="true"]');
            if (countEl) {
                countEl.textContent = formatItemsCountBadge(total, isFiltered ? visible : null);
            }
        }
        if (activeFullscreenState && activeFullscreenState.controller === cardController) {
            updateFullscreenHeaderCount(activeFullscreenState);
        }
    };

    const cardController = {
        card,
        fsKey,
        isViewportCard,
        scrollBox,
        table,
        isFullscreen,
        computeTargetRows,
        evaluateViewport,
        fetchTableUpdate,
        onFullscreenExited,
        syncToggleButtonState,
        syncLiveFooterCount,
    };

    const initialFooterBar = card.querySelector('[data-table-footer-bar="true"]');
    const enableLiveCountObserver = card.getAttribute('data-table-live-count') === 'true'
        || initialFooterBar?.getAttribute('data-table-live-count') === 'true';
    if (enableLiveCountObserver && typeof MutationObserver === 'function') {
        const tbody = table.querySelector('tbody');
        if (tbody) {
            let liveCountRaf = 0;
            const liveObserver = new MutationObserver(() => {
                if (liveCountRaf !== 0) {
                    return;
                }
                liveCountRaf = window.requestAnimationFrame(() => {
                    liveCountRaf = 0;
                    syncLiveFooterCount();
                });
            });
            liveObserver.observe(tbody, {
                childList: true,
                subtree: true,
                attributes: true,
                attributeFilter: ['class', 'style', 'hidden', 'aria-hidden'],
            });
        }
    }

    card.dataset.vpInitialized = 'true';
    cardControllers.set(card, cardController);
    if (!controllersByKey.has(fsKey)) {
        controllersByKey.set(fsKey, cardController);
    }

    return cardController;
}

// =========================================================================
// Tabellen-Vollbildmodus (Overlay, Kopfzeile, Filter-Drawer, Esc, History)
// =========================================================================

function updateFullscreenHeaderCount(state) {
    if (!state || !state.countBadge) {
        return;
    }
    const { total, visible, isFiltered } = resolveCardCountState(state.controller.card);
    state.countBadge.textContent = formatItemsCountBadge(total, isFiltered ? visible : null);
}

function updateFullscreenFilterButton(state) {
    if (!state || !state.filterBtn || !state.filterLabelSpan) {
        return;
    }
    const activeCount = countActiveFilters(state.filterEl);
    state.filterLabelSpan.textContent = activeCount > 0
        ? t('table_fullscreen.filter_btn_active', { count: activeCount }, `Filter (${activeCount})`)
        : t('table_fullscreen.filter_btn', {}, 'Filter');
    state.filterBtn.classList.toggle('is-has-active-filters', activeCount > 0);
}

function enterFullscreen(controller, options = {}) {
    const { persist = true } = options;
    if (!controller || !controller.card) {
        return;
    }

    if (activeFullscreenState && activeFullscreenState.controller === controller) {
        return;
    }

    if (activeFullscreenState) {
        exitFullscreen({ clearStorage: false, restoreFocus: false });
    }

    const { card, fsKey, isViewportCard } = controller;
    const preFullscreenAutoPerPage = isViewportCard ? readCardConfig(card).perPage : 0;

    // 1. Abgedunkelter Backdrop (bewusst ohne Klick-zum-Schließen, F-121)
    const backdrop = document.createElement('div');
    backdrop.className = 'table-fullscreen-backdrop';
    backdrop.setAttribute('aria-hidden', 'true');
    document.body.appendChild(backdrop);

    // 2. Kompakte Vollbild-Kopfzeile (Titel, Treffer-Badge, Filter-Toggle, Beenden + Esc)
    const header = document.createElement('div');
    header.className = 'table-fullscreen-header';

    const headerLeft = document.createElement('div');
    headerLeft.className = 'table-fullscreen-header-left';

    const titleEl = document.createElement('span');
    titleEl.className = 'table-fullscreen-title';
    titleEl.textContent = resolveCardTitle(card);
    headerLeft.appendChild(titleEl);

    const countBadge = document.createElement('span');
    countBadge.className = 'badge badge-neutral table-fullscreen-count';
    headerLeft.appendChild(countBadge);

    const headerActions = document.createElement('div');
    headerActions.className = 'table-fullscreen-header-actions';

    // 3. Optionaler ein-/ausklappbarer Filter-Drawer (startet eingeklappt)
    const filterEl = findFilterContainer(card, fsKey);
    let filterPlaceholder = null;
    let filterDrawer = null;
    let filterBtn = null;
    let filterLabelSpan = null;
    let filterChangeHandler = null;

    if (filterEl && filterEl.parentNode) {
        filterDrawer = document.createElement('div');
        filterDrawer.className = 'table-fullscreen-filter-drawer';
        const drawerId = `table-fs-filters-${fsKey}`;
        filterDrawer.id = drawerId;

        filterPlaceholder = document.createComment(`table-fs-filter-placeholder:${fsKey}`);
        filterEl.parentNode.insertBefore(filterPlaceholder, filterEl);
        filterDrawer.appendChild(filterEl);

        filterBtn = document.createElement('button');
        filterBtn.type = 'button';
        filterBtn.className = 'btn btn-xs btn-outline table-fullscreen-filter-btn';
        filterBtn.setAttribute('aria-expanded', 'false');
        filterBtn.setAttribute('aria-controls', drawerId);
        filterBtn.setAttribute(
            'aria-label',
            t('table_fullscreen.filter_toggle_aria', {}, 'Filterleiste ein- oder ausblenden'),
        );
        filterBtn.appendChild(createIconSvg('filter'));

        filterLabelSpan = document.createElement('span');
        filterBtn.appendChild(filterLabelSpan);
        headerActions.appendChild(filterBtn);
    }

    const exitBtn = document.createElement('button');
    exitBtn.type = 'button';
    exitBtn.className = 'btn btn-xs btn-secondary table-fullscreen-exit-btn';
    exitBtn.setAttribute('title', t('table_fullscreen.exit_title', {}, 'Tabellen-Vollbildmodus beenden (Esc)'));
    exitBtn.appendChild(createIconSvg('minimize-2'));

    const exitLabel = document.createElement('span');
    exitLabel.textContent = t('table_fullscreen.exit', {}, 'Vollbild beenden');
    exitBtn.appendChild(exitLabel);

    const escKbd = document.createElement('kbd');
    escKbd.className = 'table-fullscreen-kbd';
    escKbd.setAttribute('aria-hidden', 'true');
    escKbd.textContent = t('table_fullscreen.esc_hint', {}, 'Esc');
    exitBtn.appendChild(escKbd);

    exitBtn.addEventListener('click', () => {
        exitFullscreen({ clearStorage: true, restoreFocus: true });
    });

    headerActions.appendChild(exitBtn);
    header.appendChild(headerLeft);
    header.appendChild(headerActions);

    // Header + optionalen Filter-Drawer ganz oben in der realen Tabellen-Card einhängen
    if (filterDrawer) {
        card.prepend(filterDrawer);
    }
    card.prepend(header);

    const state = {
        controller,
        backdrop,
        header,
        countBadge,
        filterEl,
        filterPlaceholder,
        filterDrawer,
        filterBtn,
        filterLabelSpan,
        filterChangeHandler: null,
        preFullscreenAutoPerPage,
    };

    if (filterBtn && filterDrawer && filterEl) {
        filterBtn.addEventListener('click', () => {
            const willOpen = !filterDrawer.classList.contains('is-open');
            filterDrawer.classList.toggle('is-open', willOpen);
            filterBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            // Nach dem Auf-/Zuklappen der Filterleiste Auto-Höhe neu berechnen (ohne Cookie-Write)
            window.requestAnimationFrame(() => {
                controller.evaluateViewport(false);
            });
        });

        filterChangeHandler = () => updateFullscreenFilterButton(state);
        state.filterChangeHandler = filterChangeHandler;
        filterEl.addEventListener('input', filterChangeHandler);
        filterEl.addEventListener('change', filterChangeHandler);
        updateFullscreenFilterButton(state);
    }

    activeFullscreenState = state;
    updateFullscreenHeaderCount(state);

    card.classList.remove('is-viewport-fallback');
    card.classList.add('is-table-fullscreen');
    card.setAttribute('role', 'dialog');
    card.setAttribute('aria-modal', 'true');
    card.setAttribute('aria-label', `${titleEl.textContent} – ${t('table_fullscreen.dialog_aria', {}, 'Tabellen-Vollbildansicht')}`);
    document.body.classList.add('has-table-fullscreen');

    controller.syncToggleButtonState(true);

    if (persist) {
        saveFullscreenState(window.location.pathname, fsKey);
    }

    // Nach Layout-Reflow im Vollbild: Auto-Zeilenanzahl für die größere Fläche berechnen (ohne Cookie-Write)
    window.requestAnimationFrame(() => {
        controller.evaluateViewport(true);
    });
}

function exitFullscreen(options = {}) {
    const { clearStorage = true, restoreFocus = true } = options;
    const state = activeFullscreenState;
    if (!state) {
        return;
    }

    const {
        controller,
        backdrop,
        header,
        filterEl,
        filterPlaceholder,
        filterDrawer,
        filterChangeHandler,
        preFullscreenAutoPerPage,
    } = state;
    const { card } = controller;

    activeFullscreenState = null;

    if (filterEl && filterChangeHandler) {
        filterEl.removeEventListener('input', filterChangeHandler);
        filterEl.removeEventListener('change', filterChangeHandler);
    }

    if (filterEl && filterPlaceholder && filterPlaceholder.parentNode) {
        filterPlaceholder.parentNode.insertBefore(filterEl, filterPlaceholder);
        filterPlaceholder.remove();
    }

    if (filterDrawer && filterDrawer.parentNode) {
        filterDrawer.remove();
    }

    if (header && header.parentNode) {
        header.remove();
    }

    if (backdrop && backdrop.parentNode) {
        backdrop.remove();
    }

    card.classList.remove('is-table-fullscreen');
    card.removeAttribute('role');
    card.removeAttribute('aria-modal');
    card.removeAttribute('aria-label');
    document.body.classList.remove('has-table-fullscreen');

    controller.syncToggleButtonState(false);

    if (clearStorage) {
        clearFullscreenState(window.location.pathname);
    }

    if (restoreFocus) {
        const toggleBtn = card.querySelector('[data-table-fullscreen-toggle="true"]');
        if (toggleBtn instanceof HTMLElement) {
            toggleBtn.focus();
        }
    }

    window.requestAnimationFrame(() => {
        controller.onFullscreenExited(preFullscreenAutoPerPage);
    });
}

function bindGlobalFullscreenListeners() {
    if (globalFullscreenListenersBound) {
        return;
    }
    globalFullscreenListenersBound = true;

    // 1. Klick auf Vollbild-Button oder Paginierungslinks im Vollbild (Event-Delegation)
    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        if (!target) {
            return;
        }

        const toggleBtn = target.closest('[data-table-fullscreen-toggle="true"]');
        if (toggleBtn) {
            event.preventDefault();
            const fsKey = (toggleBtn.getAttribute('data-fs-key') || '').trim().toLowerCase();
            const ownerCard = toggleBtn.closest('[data-table-viewport="true"], [data-table-fullscreen-card="true"], .card, .table-fs-subpanel');
            let controller = ownerCard ? cardControllers.get(ownerCard) : null;
            if (!controller && ownerCard instanceof HTMLElement) {
                controller = createCardController(ownerCard);
            }
            if (!controller && fsKey !== '') {
                controller = controllersByKey.get(fsKey) || null;
            }
            if (!controller) {
                return;
            }
            if (activeFullscreenState && activeFullscreenState.controller === controller) {
                exitFullscreen({ clearStorage: true, restoreFocus: true });
            } else {
                enterFullscreen(controller, { persist: true });
            }
            return;
        }

        // Flackerfreies AJAX-Blättern & Auto/25/50/100-Wechsel innerhalb des Vollbildmodus (F-121)
        if (!activeFullscreenState) {
            return;
        }
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        const link = target.closest('.table-pagination-bar a[href]');
        if (!link || !activeFullscreenState.controller.card.contains(link)) {
            return;
        }

        const href = link.getAttribute('href') || '';
        if (href === '' || href.startsWith('#')) {
            return;
        }

        let targetUrl;
        try {
            targetUrl = new URL(href, window.location.href);
        } catch {
            return;
        }

        if (targetUrl.origin !== window.location.origin || targetUrl.pathname !== window.location.pathname) {
            return;
        }

        event.preventDefault();

        const controller = activeFullscreenState.controller;
        const fetchUrl = new URL(targetUrl.toString());

        // Wenn im Vollbild auf "Auto" geklickt wird: optimale Vollbild-Zeilenzahl direkt in 1 Request mitgeben
        if (controller.isViewportCard) {
            const cfg = readCardConfig(controller.card);
            const isSelectingAuto = !fetchUrl.searchParams.has(cfg.perPageParam)
                || (fetchUrl.searchParams.get(cfg.perPageParam) || '').toLowerCase() === 'auto';
            if (isSelectingAuto) {
                const targetRows = controller.computeTargetRows();
                if (targetRows !== null && targetRows > 0) {
                    fetchUrl.searchParams.set(VIEWPORT_ROWS_PARAM, String(targetRows));
                }
            }
        }

        void controller.fetchTableUpdate(fetchUrl.toString(), {
            pushHistory: true,
            cleanHistoryUrl: targetUrl.toString(),
            partialHeader: 'table-fullscreen',
            fallbackOnFailure: true,
        });
    });

    // 2. Zweistufiges hierarchisches Esc-Beenden (Capture erkennt offene Modals/Popovers bevor sie sich schließen)
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && activeFullscreenState) {
            overlayWasOpenOnEscCapture = hasOpenHigherOverlay(activeFullscreenState.controller.card);
        }
    }, true);

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || !activeFullscreenState) {
            overlayWasOpenOnEscCapture = false;
            return;
        }

        const blocked = overlayWasOpenOnEscCapture
            || event.defaultPrevented
            || hasOpenHigherOverlay(activeFullscreenState.controller.card);
        overlayWasOpenOnEscCapture = false;

        if (!blocked) {
            event.preventDefault();
            exitFullscreen({ clearStorage: true, restoreFocus: true });
        }
    });

    // 3. Browser-Zurück/Vorwärts innerhalb AJAX-paginierter Vollbild-Zustände synchronisieren
    window.addEventListener('popstate', () => {
        if (!activeFullscreenState) {
            restoreFullscreenFromSession();
            return;
        }

        const controller = activeFullscreenState.controller;
        const targetUrl = new URL(window.location.href);
        const fetchUrl = new URL(targetUrl.toString());

        if (controller.isViewportCard) {
            const cfg = readCardConfig(controller.card);
            const isAutoTarget = !fetchUrl.searchParams.has(cfg.perPageParam)
                || (fetchUrl.searchParams.get(cfg.perPageParam) || '').toLowerCase() === 'auto';
            if (isAutoTarget) {
                const targetRows = controller.computeTargetRows();
                if (targetRows !== null && targetRows > 0) {
                    fetchUrl.searchParams.set(VIEWPORT_ROWS_PARAM, String(targetRows));
                }
            }
        }

        void controller.fetchTableUpdate(fetchUrl.toString(), {
            pushHistory: false,
            cleanHistoryUrl: targetUrl.toString(),
            partialHeader: 'table-fullscreen',
            fallbackOnFailure: true,
        });
    });

    // 4. bfcache-Rückkehr von Detailseiten (z. B. Ticket/CI öffnen -> Browser-Zurück)
    window.addEventListener('pageshow', () => {
        restoreFullscreenFromSession();
    });

    // 5. Explizite Benachrichtigung clientseitiger Tabellenfilter (Stufe 2 Live-Zähler, F-129)
    document.addEventListener('serviceanker:table-filtered', (event) => {
        const detail = event instanceof CustomEvent && event.detail && typeof event.detail === 'object'
            ? event.detail
            : null;
        if (!detail) {
            return;
        }
        let controller = null;
        if (detail.container instanceof HTMLElement) {
            controller = cardControllers.get(detail.container) || null;
        } else if (detail.table instanceof HTMLElement) {
            const ownerCard = detail.table.closest('[data-table-viewport="true"], [data-table-fullscreen-card="true"], .card, .table-fs-subpanel');
            controller = ownerCard instanceof HTMLElement ? (cardControllers.get(ownerCard) || null) : null;
        } else if (typeof detail.fsKey === 'string' && detail.fsKey.trim() !== '') {
            controller = controllersByKey.get(detail.fsKey.trim().toLowerCase()) || null;
        }
        if (controller && typeof controller.syncLiveFooterCount === 'function') {
            controller.syncLiveFooterCount();
        }
    });
}

function restoreFullscreenFromSession() {
    const savedMap = readFullscreenStorageMap();
    const savedKey = savedMap.get(window.location.pathname);
    if (!savedKey) {
        return;
    }

    const controller = controllersByKey.get(savedKey);
    if (!controller) {
        return;
    }

    if (activeFullscreenState && activeFullscreenState.controller === controller) {
        return;
    }

    enterFullscreen(controller, { persist: false });
}

// =========================================================================
// Initialisierung
// =========================================================================

export function initTableViewport() {
    const discoveredCards = new Set();

    document.querySelectorAll('[data-table-viewport="true"], [data-table-fullscreen-card="true"]').forEach((el) => {
        if (el instanceof HTMLElement) {
            discoveredCards.add(el);
        }
    });

    document.querySelectorAll('[data-table-fullscreen-toggle="true"], [data-table-footer-bar="true"]').forEach((btn) => {
        const container = btn.closest('[data-table-viewport="true"], [data-table-fullscreen-card="true"], .card, .table-fs-subpanel');
        if (container instanceof HTMLElement) {
            discoveredCards.add(container);
        }
    });

    discoveredCards.forEach((card) => {
        createCardController(card);
    });

    bindGlobalFullscreenListeners();
    restoreFullscreenFromSession();
    window.ServiceAnker?.reapplyPreservedScroll?.();
}
