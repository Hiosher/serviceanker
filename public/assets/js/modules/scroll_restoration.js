/**
 * ServiceAnker – Flächendeckende automatische Scroll-Wiederherstellung (F-111 / F-130)
 *
 * Zentrales, eigenständiges ES6-Modul (cache-sicher ohne Kollision mit älteren gecachten
 * Sub-Modulen) für:
 * 1. Same-Page-Aktionen (POST-Formulare, data-confirm, [data-reload-page], JS-Reloads,
 *    transiente Dialog-Links ?edit=/?modal= und data-modal-close-url).
 * 2. Browser-Reload (F5) und Browser-Zurück/-Vor (back_forward / data-history-back),
 *    da ServiceAnker sicherheitsbedingt `Cache-Control: no-store` sendet und innerhalb von
 *    `.app-scroll-area` statt im `window` scrollt.
 * 3. Seitenübergreifende Navigations-Sidebars (Haupt-Sidebar `.sidebar-nav`,
 *    Dokumentations-Explorer `#doc-catalog-list` sowie generische `[data-scroll-persist]`).
 *
 * Invarianten:
 * - Explizite Same-Page-Sicherung: kurzlebig (TTL 15 s, Einmal-Verbrauch) in sessionStorage.
 * - History-/Reload-Speicher: LRU-Map (max. 25 URLs, TTL 30 Min.) in sessionStorage,
 *   wird ausschließlich bei `reload` oder `back_forward` angewendet.
 * - Erfasst `.app-scroll-area`, `window`, `.table-responsive` sowie alle fachlichen
 *   Scroll-Regionen (`.ticket-detail-sidebar`, `.doc-viewer-scroll`, `.proc-dossier-body`,
 *   `.bp-outline-body`, `.cmdb-snapshot-list`, `.import-preview-scroll`,
 *   `.adm-set-techdoc-viewer`, `.syslog-viewport`, `[data-scroll-container]`).
 * - Explizite `#hash`-Anker haben für Inhaltsbereiche stets Vorrang; Opt-out via
 *   `data-scroll-reset="true"` (Aktion) oder `data-scroll-ignore="true"` (Container).
 */

const STORAGE_KEY = 'serviceanker:scroll-restore:v1';
const HISTORY_STORAGE_KEY = 'serviceanker:scroll-history:v1';
const COLLAPSED_SIDEBAR_KEY = 'serviceanker_sidebar_collapsed';
const MAIN_SIDEBAR_SCROLL_KEY = 'serviceanker:sidebar-scroll:v1';
const DOC_SIDEBAR_COLLAPSED_KEY = 'sa_doc_sidebar_collapsed_v1';
const DOC_SIDEBAR_SCROLL_PREFIX = 'serviceanker:doc-sidebar-scroll:v1';
const PERSIST_SCROLL_PREFIX = 'serviceanker:persist-scroll:v1';

const RESTORE_TTL_MS = 15000;
const HISTORY_TTL_MS = 30 * 60 * 1000;
const HISTORY_MAX_ENTRIES = 25;
const REAPPLY_WINDOW_MS = 4000;
const PROGRAMMATIC_SCROLL_GUARD_MS = 150;

const TRANSIENT_QUERY_PARAMS = new Set(['edit', 'modal']);

const KNOWN_REGION_CLASSES = [
    'ticket-detail-sidebar',
    'doc-viewer-scroll',
    'proc-dossier-body',
    'bp-outline-body',
    'cmdb-snapshot-list',
    'import-preview-scroll',
    'adm-set-techdoc-viewer',
    'syslog-viewport',
];

const SAME_PAGE_SCROLL_REGION_SELECTOR = [
    ...KNOWN_REGION_CLASSES.map((cls) => `.${cls}`),
    '[data-scroll-container]',
].join(', ');

let scrollPreservationInitialized = false;
let scrollResetPending = false;
let lastRestoredPayload = null;
let lastRestoredAt = 0;

const userScrolledContainers = new WeakSet();
const watchedContainers = new WeakSet();
const programmaticScrollUntil = new WeakMap();

/**
 * Normalisiert eine interne URL zu einem stabilen Vergleichsschlüssel
 * (Pfad + sortierte Query-Parameter ohne temporäre Dialog-Parameter wie `edit`/`modal`).
 *
 * @param {string} [rawHref]
 * @returns {string}
 */
export function normalizeScrollUrlKey(rawHref) {
    try {
        const parsed = new URL(rawHref || window.location.href, window.location.origin);
        let pathname = parsed.pathname || '/';
        if (pathname.length > 1 && pathname.endsWith('/')) {
            pathname = pathname.slice(0, -1);
        }

        const keptParams = [];
        parsed.searchParams.forEach((value, key) => {
            if (!TRANSIENT_QUERY_PARAMS.has(key)) {
                keptParams.push([key, value]);
            }
        });
        keptParams.sort((a, b) => {
            if (a[0] !== b[0]) return a[0] < b[0] ? -1 : 1;
            if (a[1] !== b[1]) return a[1] < b[1] ? -1 : 1;
            return 0;
        });

        const query = keptParams
            .map(([k, v]) => `${encodeURIComponent(k)}=${encodeURIComponent(v)}`)
            .join('&');

        return query !== '' ? `${pathname}?${query}` : pathname;
    } catch {
        return window.location.pathname || '/';
    }
}

/**
 * Rückt ein Element nur dann in den sichtbaren Bereich eines Scroll-Containers,
 * wenn es aktuell außerhalb des sichtbaren Ausschnitts liegt (kein unnötiges Springen).
 *
 * @param {HTMLElement|null} container
 * @param {HTMLElement|null} element
 * @param {number} [padding=12]
 * @returns {boolean} true, wenn gescrollt wurde
 */
export function ensureElementVisibleInScrollContainer(container, element, padding = 12) {
    if (!(container instanceof HTMLElement) || !(element instanceof HTMLElement)) {
        return false;
    }
    if (container.clientHeight <= 0 || container.scrollHeight <= container.clientHeight) {
        return false;
    }

    const containerRect = container.getBoundingClientRect();
    const elementRect = element.getBoundingClientRect();
    if (containerRect.height <= 0 || elementRect.height <= 0) {
        return false;
    }

    const effectivePadding = Math.min(padding, Math.floor(containerRect.height / 4));
    const isVisible =
        elementRect.top >= containerRect.top + effectivePadding &&
        elementRect.bottom <= containerRect.bottom - effectivePadding;

    if (isVisible) {
        return false;
    }

    const offsetTop = (elementRect.top - containerRect.top) + container.scrollTop;
    const targetTop = Math.max(
        0,
        Math.round(offsetTop - (container.clientHeight / 2) + (elementRect.height / 2))
    );
    container.scrollTop = targetTop;
    return true;
}

// =========================================================================
// Haupt-Sidebar (`.sidebar-nav`) – Zero-Jump & Modus-Trennung
// =========================================================================

function getMainSidebarElements() {
    const layout = document.getElementById('app-layout') || document.querySelector('.layout-app');
    const sidebar = document.getElementById('app-sidebar') || document.querySelector('.app-sidebar');
    const sidebarNav = sidebar ? sidebar.querySelector('.sidebar-nav') : document.querySelector('.sidebar-nav');
    return { layout, sidebar, sidebarNav };
}

function isCollapsedDesktopLayout(layout) {
    return Boolean(layout && layout.classList.contains('sidebar-collapsed') && window.innerWidth > 768);
}

function isMainSidebarScrollableVisible(layout) {
    if (window.innerWidth > 768) {
        return true;
    }
    return Boolean(layout && layout.classList.contains('sidebar-mobile-open'));
}

function readMainSidebarScrollState() {
    try {
        const raw = window.sessionStorage.getItem(MAIN_SIDEBAR_SCROLL_KEY);
        if (!raw) {
            return { expanded: null, collapsed: null, lastActiveHref: '' };
        }
        const parsed = JSON.parse(raw);
        if (!parsed || typeof parsed !== 'object') {
            return { expanded: null, collapsed: null, lastActiveHref: '' };
        }
        const expanded = parsed.expanded !== null && parsed.expanded !== undefined ? Number(parsed.expanded) : NaN;
        const collapsed = parsed.collapsed !== null && parsed.collapsed !== undefined ? Number(parsed.collapsed) : NaN;
        return {
            expanded: Number.isFinite(expanded) && expanded >= 0 ? Math.round(expanded) : null,
            collapsed: Number.isFinite(collapsed) && collapsed >= 0 ? Math.round(collapsed) : null,
            lastActiveHref: typeof parsed.lastActiveHref === 'string' ? parsed.lastActiveHref : '',
        };
    } catch {
        return { expanded: null, collapsed: null, lastActiveHref: '' };
    }
}

function writeMainSidebarScrollState(state) {
    try {
        window.sessionStorage.setItem(MAIN_SIDEBAR_SCROLL_KEY, JSON.stringify(state));
    } catch {
        // Ignoriere Speicherfehler (z. B. strikter Private-Mode)
    }
}

function getActiveMainSidebarLink(sidebarNav) {
    if (!(sidebarNav instanceof HTMLElement)) {
        return null;
    }
    const active = sidebarNav.querySelector('.nav-link.active');
    return active instanceof HTMLAnchorElement ? active : null;
}

function getActiveMainSidebarScrollTarget(sidebarNav, collapsed) {
    if (!(sidebarNav instanceof HTMLElement)) {
        return null;
    }
    if (collapsed) {
        const activeSummary = sidebarNav.querySelector('.nav-group.has-active-link > summary.nav-section');
        if (activeSummary instanceof HTMLElement) {
            return activeSummary;
        }
    }
    return getActiveMainSidebarLink(sidebarNav);
}

/**
 * Sichert die aktuelle Scroll-Position von `.sidebar-nav` getrennt nach Modus
 * (`expanded` vs. `collapsed` Icon-Rail), damit Moduswechsel oder geschlossene
 * mobile Drawer den gespeicherten Stand nicht überschreiben (F-130).
 *
 * @param {'expanded'|'collapsed'|null} [overrideMode=null]
 */
export function saveSidebarScrollPosition(overrideMode = null) {
    const { layout, sidebarNav } = getMainSidebarElements();
    if (!(sidebarNav instanceof HTMLElement)) {
        return false;
    }
    if (!overrideMode && !isMainSidebarScrollableVisible(layout)) {
        return false;
    }

    const mode = overrideMode || (isCollapsedDesktopLayout(layout) ? 'collapsed' : 'expanded');
    const state = readMainSidebarScrollState();
    state[mode] = Math.max(0, Math.round(sidebarNav.scrollTop || 0));

    const activeLink = getActiveMainSidebarLink(sidebarNav);
    if (activeLink) {
        state.lastActiveHref = activeLink.getAttribute('href') || state.lastActiveHref;
    }

    writeMainSidebarScrollState(state);
    return true;
}

/**
 * Stellt die gespeicherte Scroll-Position von `.sidebar-nav` für den aktuellen Modus
 * wieder her und rückt den aktiven Menüpunkt nur dann ins Sichtfeld, wenn er durch
 * Navigation von außerhalb (z. B. Schnellsuche, Quick-Link, Deep-Link) außerhalb
 * des sichtbaren Ausschnitts liegt (F-130).
 *
 * @param {{ force?: boolean, ensureActiveVisible?: boolean }} [options]
 */
export function restoreSidebarScrollPosition(options = {}) {
    const { layout, sidebarNav } = getMainSidebarElements();
    if (!(sidebarNav instanceof HTMLElement)) {
        return false;
    }
    if (options.force !== true && !isMainSidebarScrollableVisible(layout)) {
        return false;
    }

    const collapsed = isCollapsedDesktopLayout(layout);
    const mode = collapsed ? 'collapsed' : 'expanded';
    const state = readMainSidebarScrollState();
    const savedTop = state[mode];
    const hasSaved = savedTop !== null;

    if (hasSaved) {
        sidebarNav.scrollTop = savedTop;
    }

    const activeLink = getActiveMainSidebarLink(sidebarNav);
    const activeTarget = getActiveMainSidebarScrollTarget(sidebarNav, collapsed);
    const currentActiveHref = activeLink ? (activeLink.getAttribute('href') || '') : '';
    const activeChanged = currentActiveHref !== '' && state.lastActiveHref !== currentActiveHref;

    if (activeTarget instanceof HTMLElement && (!hasSaved || activeChanged || options.ensureActiveVisible === true)) {
        ensureElementVisibleInScrollContainer(sidebarNav, activeTarget, 16);
    }

    state[mode] = Math.max(0, Math.round(sidebarNav.scrollTop || 0));
    if (currentActiveHref !== '') {
        state.lastActiveHref = currentActiveHref;
    }
    writeMainSidebarScrollState(state);
    return true;
}

/**
 * Synchrone Zero-Jump-Frühinitialisierung der Haupt-Sidebar (vor `await initI18n()`):
 * - Stellt Desktop-Collapsed-Status aus localStorage her
 * - Stellt `<details class="nav-group">`-Zustände aus sessionStorage her (vor Scroll-Restore!)
 * - Stellt `.sidebar-nav`-Scrollposition flackerfrei her und bindet Scroll-Persistenz
 */
export function restoreSidebarStateEarly() {
    const { layout, sidebar, sidebarNav } = getMainSidebarElements();
    if (!(sidebar instanceof HTMLElement)) {
        return false;
    }
    if (sidebar.dataset.sidebarEarlyRestored === '1') {
        return true;
    }
    sidebar.dataset.sidebarEarlyRestored = '1';

    if (layout && window.innerWidth > 768) {
        let stored = null;
        try {
            stored = window.localStorage.getItem(COLLAPSED_SIDEBAR_KEY);
        } catch {
            stored = null;
        }
        const isCollapsed = stored !== null ? stored === 'true' : layout.classList.contains('sidebar-collapsed');
        layout.classList.toggle('sidebar-collapsed', isCollapsed);
    }

    // Aufklapp-Zustände der Gruppen synchron VOR scrollTop-Wiederherstellung anwenden,
    // damit `sidebarNav.scrollHeight` exakt dem Zustand vor dem Seitenwechsel entspricht.
    const groups = sidebar.querySelectorAll('.nav-group');
    groups.forEach((group) => {
        if (!(group instanceof HTMLDetailsElement)) {
            return;
        }
        const navId = group.dataset.navId;

        if (group.querySelector('.nav-link.active')) {
            group.classList.add('has-active-link');
            group.open = true;
        }

        if (navId) {
            const storageKey = `serviceanker_sidebar_${navId}`;
            let savedState = null;
            try {
                savedState = window.sessionStorage.getItem(storageKey);
            } catch {
                savedState = null;
            }

            if (savedState === 'open') {
                group.open = true;
            } else if (savedState === 'closed' && !group.classList.contains('has-active-link')) {
                group.open = false;
            }
        }
    });

    if (sidebarNav instanceof HTMLElement) {
        const beforeState = readMainSidebarScrollState();
        const modeBefore = isCollapsedDesktopLayout(layout) ? 'collapsed' : 'expanded';
        const savedBefore = beforeState[modeBefore];

        restoreSidebarScrollPosition();

        if (typeof window.requestAnimationFrame === 'function') {
            window.requestAnimationFrame(() => {
                if (!isMainSidebarScrollableVisible(layout)) {
                    return;
                }
                if (savedBefore !== null && savedBefore > 0 && sidebarNav.scrollTop === 0) {
                    restoreSidebarScrollPosition();
                } else {
                    const collapsed = isCollapsedDesktopLayout(layout);
                    const activeLink = getActiveMainSidebarLink(sidebarNav);
                    const activeTarget = getActiveMainSidebarScrollTarget(sidebarNav, collapsed);
                    const currentActiveHref = activeLink ? (activeLink.getAttribute('href') || '') : '';
                    if (
                        activeTarget instanceof HTMLElement &&
                        (savedBefore === null || (currentActiveHref !== '' && beforeState.lastActiveHref !== currentActiveHref))
                    ) {
                        if (ensureElementVisibleInScrollContainer(sidebarNav, activeTarget, 16)) {
                            saveSidebarScrollPosition();
                        }
                    }
                }
            });
        }

        if (sidebarNav.dataset.sidebarScrollBound !== '1') {
            sidebarNav.dataset.sidebarScrollBound = '1';
            let navScrollRaf = 0;
            sidebarNav.addEventListener(
                'scroll',
                () => {
                    if (navScrollRaf) return;
                    navScrollRaf = window.requestAnimationFrame(() => {
                        navScrollRaf = 0;
                        saveSidebarScrollPosition();
                    });
                },
                { passive: true }
            );
            sidebarNav.addEventListener('click', (event) => {
                const link = event.target instanceof Element ? event.target.closest('a.nav-link') : null;
                if (link) {
                    saveSidebarScrollPosition();
                }
            });
            window.addEventListener('pagehide', () => {
                saveSidebarScrollPosition();
            });
        }
    }

    return true;
}

// =========================================================================
// Same-Page-Aktions- & History-/Reload-Scroll-Wiederherstellung
// =========================================================================

function getNavigationType() {
    try {
        if (typeof performance !== 'undefined' && typeof performance.getEntriesByType === 'function') {
            const entries = performance.getEntriesByType('navigation');
            if (Array.isArray(entries) && entries.length > 0 && typeof entries[0].type === 'string') {
                return entries[0].type;
            }
        }
        if (typeof performance !== 'undefined' && performance.navigation) {
            if (performance.navigation.type === 1) return 'reload';
            if (performance.navigation.type === 2) return 'back_forward';
        }
    } catch {
        // Fallback auf reguläre Navigation
    }
    return 'navigate';
}

function getTableContainerKey(el, index) {
    if (el.id) {
        return `id:${el.id}`;
    }
    const explicitKey = el.getAttribute('data-scroll-key');
    if (explicitKey) {
        return `key:${explicitKey}`;
    }
    return `idx:${index}`;
}

function getRegionContainerKey(el, index) {
    if (el.id) {
        return `id:${el.id}`;
    }
    const explicitRegion = (el.getAttribute('data-scroll-container') || '').trim();
    if (explicitRegion !== '' && explicitRegion !== 'true') {
        return `region:${explicitRegion}`;
    }
    const explicitKey = (el.getAttribute('data-scroll-key') || '').trim();
    if (explicitKey !== '') {
        return `key:${explicitKey}`;
    }
    for (const cls of KNOWN_REGION_CLASSES) {
        if (el.classList.contains(cls)) {
            return `cls:${cls}:${index}`;
        }
    }
    return `idx:${index}`;
}

function collectScrollRegions() {
    const regions = [];
    const seen = new Set();
    document.querySelectorAll(SAME_PAGE_SCROLL_REGION_SELECTOR).forEach((el) => {
        if (!(el instanceof HTMLElement) || seen.has(el)) {
            return;
        }
        if (el.getAttribute('data-scroll-ignore') === 'true' || el.classList.contains('table-responsive')) {
            return;
        }
        seen.add(el);
        regions.push(el);
    });
    return regions;
}

function captureScrollSnapshot() {
    const appScrollArea = document.querySelector('.app-scroll-area');
    const appScrollTop = appScrollArea instanceof HTMLElement && appScrollArea.getAttribute('data-scroll-ignore') !== 'true'
        ? Math.round(appScrollArea.scrollTop || 0)
        : 0;
    const windowScrollY = Math.round(window.scrollY || document.documentElement.scrollTop || 0);
    const windowScrollX = Math.round(window.scrollX || document.documentElement.scrollLeft || 0);

    const tables = [];
    document.querySelectorAll('.table-responsive').forEach((el, index) => {
        if (!(el instanceof HTMLElement) || el.getAttribute('data-scroll-ignore') === 'true') {
            return;
        }
        const top = Math.round(el.scrollTop || 0);
        const left = Math.round(el.scrollLeft || 0);
        if (top > 0 || left > 0) {
            tables.push({
                key: getTableContainerKey(el, index),
                top,
                left,
            });
        }
    });

    const regions = [];
    collectScrollRegions().forEach((el, index) => {
        const top = Math.round(el.scrollTop || 0);
        const left = Math.round(el.scrollLeft || 0);
        if (top > 0 || left > 0) {
            regions.push({
                key: getRegionContainerKey(el, index),
                top,
                left,
            });
        }
    });

    if (
        appScrollTop <= 0 &&
        windowScrollY <= 0 &&
        windowScrollX <= 0 &&
        tables.length === 0 &&
        regions.length === 0
    ) {
        return null;
    }

    return {
        urlKey: normalizeScrollUrlKey(window.location.href),
        savedAt: Date.now(),
        appScrollTop,
        windowScrollY,
        windowScrollX,
        tables,
        regions,
    };
}

function readHistoryMap() {
    try {
        const raw = window.sessionStorage.getItem(HISTORY_STORAGE_KEY);
        if (!raw) {
            return {};
        }
        const parsed = JSON.parse(raw);
        return parsed && typeof parsed === 'object' ? parsed : {};
    } catch {
        return {};
    }
}

function writeHistoryMap(map) {
    try {
        const entries = Object.entries(map)
            .filter(([, entry]) => entry && typeof entry === 'object' && Number.isFinite(Number(entry.savedAt)))
            .sort((a, b) => Number(b[1].savedAt) - Number(a[1].savedAt))
            .slice(0, HISTORY_MAX_ENTRIES);

        if (entries.length === 0) {
            window.sessionStorage.removeItem(HISTORY_STORAGE_KEY);
            return;
        }
        window.sessionStorage.setItem(HISTORY_STORAGE_KEY, JSON.stringify(Object.fromEntries(entries)));
    } catch {
        // Ignoriere Speicherfehler (z. B. Quota / strikter Private-Mode)
    }
}

function saveHistoryScrollSnapshot() {
    if (scrollResetPending) {
        return;
    }
    const urlKey = normalizeScrollUrlKey(window.location.href);
    const snapshot = captureScrollSnapshot();
    const map = readHistoryMap();
    if (!snapshot) {
        if (Object.prototype.hasOwnProperty.call(map, urlKey)) {
            delete map[urlKey];
            writeHistoryMap(map);
        }
        return;
    }
    map[urlKey] = snapshot;
    writeHistoryMap(map);
}

function clearHistoryEntryForCurrentUrl() {
    const urlKey = normalizeScrollUrlKey(window.location.href);
    const map = readHistoryMap();
    if (Object.prototype.hasOwnProperty.call(map, urlKey)) {
        delete map[urlKey];
        writeHistoryMap(map);
    }
}

function attachUserScrollWatcher(el) {
    if (!(el instanceof HTMLElement) || watchedContainers.has(el)) {
        return;
    }
    watchedContainers.add(el);
    el.addEventListener(
        'scroll',
        () => {
            const guardUntil = programmaticScrollUntil.get(el) || 0;
            if (Date.now() < guardUntil) {
                return;
            }
            userScrolledContainers.add(el);
        },
        { passive: true }
    );
}

function applyContainerScrollSafely(el, top, left) {
    if (!(el instanceof HTMLElement) || userScrolledContainers.has(el)) {
        return;
    }
    attachUserScrollWatcher(el);
    programmaticScrollUntil.set(el, Date.now() + PROGRAMMATIC_SCROLL_GUARD_MS);
    if (typeof top === 'number' && top > 0) {
        el.scrollTop = top;
    }
    if (typeof left === 'number' && left > 0) {
        el.scrollLeft = left;
    }
}

function applyScrollPayload(payload, targetOnly = null) {
    if (!payload || typeof payload !== 'object') {
        return;
    }

    if (targetOnly instanceof HTMLElement) {
        if (targetOnly.classList.contains('app-scroll-area')) {
            if (typeof payload.appScrollTop === 'number' && payload.appScrollTop > 0) {
                applyContainerScrollSafely(targetOnly, payload.appScrollTop, 0);
            }
            return;
        }
        if (targetOnly.classList.contains('table-responsive') && Array.isArray(payload.tables)) {
            const tableEls = Array.from(document.querySelectorAll('.table-responsive'));
            const idx = tableEls.indexOf(targetOnly);
            if (idx >= 0) {
                const key = getTableContainerKey(targetOnly, idx);
                const match = payload.tables.find((entry) => entry && entry.key === key);
                if (match) {
                    applyContainerScrollSafely(targetOnly, match.top, match.left);
                }
            }
            return;
        }
        if (Array.isArray(payload.regions)) {
            const regionEls = collectScrollRegions();
            const idx = regionEls.indexOf(targetOnly);
            if (idx >= 0) {
                const key = getRegionContainerKey(targetOnly, idx);
                const match = payload.regions.find((entry) => entry && entry.key === key);
                if (match) {
                    applyContainerScrollSafely(targetOnly, match.top, match.left);
                }
            }
        }
        return;
    }

    const appScrollArea = document.querySelector('.app-scroll-area');
    if (appScrollArea instanceof HTMLElement && typeof payload.appScrollTop === 'number' && payload.appScrollTop > 0) {
        applyContainerScrollSafely(appScrollArea, payload.appScrollTop, 0);
    }

    const winY = typeof payload.windowScrollY === 'number' ? payload.windowScrollY : 0;
    const winX = typeof payload.windowScrollX === 'number' ? payload.windowScrollX : 0;
    if (winY > 0 || winX > 0) {
        window.scrollTo({ left: winX, top: winY, behavior: 'auto' });
    }

    if (Array.isArray(payload.tables) && payload.tables.length > 0) {
        const tableEls = Array.from(document.querySelectorAll('.table-responsive'));
        const byKey = new Map();
        tableEls.forEach((el, index) => {
            byKey.set(getTableContainerKey(el, index), el);
        });

        payload.tables.forEach((entry) => {
            if (!entry || typeof entry.key !== 'string') return;
            const target = byKey.get(entry.key);
            if (!target) return;
            applyContainerScrollSafely(target, entry.top, entry.left);
        });
    }

    if (Array.isArray(payload.regions) && payload.regions.length > 0) {
        const regionEls = collectScrollRegions();
        const byKey = new Map();
        regionEls.forEach((el, index) => {
            byKey.set(getRegionContainerKey(el, index), el);
        });

        payload.regions.forEach((entry) => {
            if (!entry || typeof entry.key !== 'string') return;
            const target = byKey.get(entry.key);
            if (!target) return;
            applyContainerScrollSafely(target, entry.top, entry.left);
        });
    }
}

/**
 * Verwirft vorgemerkte Scroll-Wiederherstellungen für die aktuelle Navigation
 * (z. B. bei explizitem `data-scroll-reset="true"`).
 */
export function resetPreservedScroll() {
    scrollResetPending = true;
    lastRestoredPayload = null;
    lastRestoredAt = 0;
    try {
        window.sessionStorage.removeItem(STORAGE_KEY);
    } catch {
        // Ignoriere Speicherfehler
    }
    clearHistoryEntryForCurrentUrl();
}

/**
 * Sichert die aktuelle Scroll-Position (.app-scroll-area, window, .table-responsive
 * sowie alle fachlichen Scroll-Regionen) für den unmittelbar folgenden Same-Page-Reload
 * in sessionStorage.
 *
 * @returns {boolean} true, wenn eine nicht-triviale Scroll-Position gesichert wurde
 */
export function preserveScroll() {
    scrollResetPending = false;
    try {
        const payload = captureScrollSnapshot();
        if (!payload) {
            window.sessionStorage.removeItem(STORAGE_KEY);
            return false;
        }

        window.sessionStorage.setItem(STORAGE_KEY, JSON.stringify(payload));
        return true;
    } catch {
        return false;
    }
}

/**
 * Wendet eine kürzlich beim Seitenstart wiederhergestellte Scroll-Position erneut auf
 * einen (oder alle) dynamisch nachgerenderten / sichtbar geschalteten Container an
 * (z. B. `.ticket-detail-sidebar`, `.proc-dossier-body`, `#bp-outline-body`,
 * Tabellen-Vollbildmodus). Überschreibt niemals Container, die der Nutzer bereits
 * manuell gescrollt hat.
 *
 * @param {HTMLElement|null} [targetEl=null]
 * @returns {boolean}
 */
export function reapplyPreservedScroll(targetEl = null) {
    if (!lastRestoredPayload || Date.now() - lastRestoredAt > REAPPLY_WINDOW_MS) {
        return false;
    }
    if (window.location.hash && window.location.hash.length > 1) {
        return false;
    }

    applyScrollPayload(lastRestoredPayload, targetEl);
    if (typeof window.requestAnimationFrame === 'function') {
        window.requestAnimationFrame(() => {
            if (lastRestoredPayload && Date.now() - lastRestoredAt <= REAPPLY_WINDOW_MS) {
                applyScrollPayload(lastRestoredPayload, targetEl);
            }
        });
    }
    return true;
}

/**
 * Stellt eine zuvor gesicherte Scroll-Position einmalig und ohne Sprung-Animation
 * wieder her (Priorität: 1. Explizite Same-Page-Aktion, 2. Browser-Reload / Zurück).
 */
export function restorePreservedScroll() {
    let raw = null;
    try {
        raw = window.sessionStorage.getItem(STORAGE_KEY);
        if (raw !== null) {
            window.sessionStorage.removeItem(STORAGE_KEY);
        }
    } catch {
        raw = null;
    }

    // Explizite #hash-Anker haben für Inhaltsbereiche stets Vorrang vor gespeicherter Scroll-Position
    if (window.location.hash && window.location.hash.length > 1) {
        return false;
    }

    const currentUrlKey = normalizeScrollUrlKey(window.location.href);
    let payload = null;

    if (raw) {
        try {
            const parsed = JSON.parse(raw);
            if (parsed && typeof parsed === 'object') {
                const savedAt = Number(parsed.savedAt || 0);
                if (
                    Number.isFinite(savedAt) &&
                    Date.now() - savedAt <= RESTORE_TTL_MS &&
                    parsed.urlKey === currentUrlKey
                ) {
                    payload = parsed;
                }
            }
        } catch {
            payload = null;
        }
    }

    // Fallback bei Browser-Reload (F5) oder Browser-Zurück/-Vor (back_forward / data-history-back)
    if (!payload) {
        const navType = getNavigationType();
        if (navType === 'reload' || navType === 'back_forward') {
            const historyMap = readHistoryMap();
            const candidate = historyMap[currentUrlKey];
            if (candidate && typeof candidate === 'object') {
                const savedAt = Number(candidate.savedAt || 0);
                if (Number.isFinite(savedAt) && Date.now() - savedAt <= HISTORY_TTL_MS) {
                    payload = candidate;
                }
            }
        }
    }

    if (!payload) {
        return false;
    }

    lastRestoredPayload = payload;
    lastRestoredAt = Date.now();

    // Sofort synchron anwenden (Zero-Jump) und nach erstem Layout-Frame absichern
    applyScrollPayload(payload);
    if (typeof window.requestAnimationFrame === 'function') {
        window.requestAnimationFrame(() => applyScrollPayload(payload));
    }

    return true;
}

// =========================================================================
// Dokumentations-Explorer-Sidebar (Zero-Jump vor async admin_settings.js)
// =========================================================================

function getDocSidebarScrollKey(sidebar) {
    const scope = (sidebar.getAttribute('data-storage-scope') || 'center').trim() || 'center';
    const mode = (sidebar.getAttribute('data-catalog-mode') || 'full').trim() || 'full';
    return `${DOC_SIDEBAR_SCROLL_PREFIX}:${scope}:${mode}`;
}

function isDocSidebarCurrentlyCollapsed(sidebar) {
    const isMobile = typeof window.matchMedia === 'function'
        ? window.matchMedia('(max-width: 992px)').matches
        : window.innerWidth <= 992;
    return isMobile
        ? sidebar.classList.contains('is-mobile-collapsed')
        : sidebar.classList.contains('is-collapsed');
}

function readDocSidebarScrollState(storageKey) {
    try {
        const raw = window.sessionStorage.getItem(storageKey);
        if (!raw) {
            return { scrollTop: null, lastActiveHref: '' };
        }
        const parsed = JSON.parse(raw);
        if (!parsed || typeof parsed !== 'object') {
            return { scrollTop: null, lastActiveHref: '' };
        }
        const top = parsed.scrollTop !== null && parsed.scrollTop !== undefined ? Number(parsed.scrollTop) : NaN;
        return {
            scrollTop: Number.isFinite(top) && top >= 0 ? Math.round(top) : null,
            lastActiveHref: typeof parsed.lastActiveHref === 'string' ? parsed.lastActiveHref : '',
        };
    } catch {
        return { scrollTop: null, lastActiveHref: '' };
    }
}

function writeDocSidebarScrollState(storageKey, scrollTop, lastActiveHref) {
    try {
        window.sessionStorage.setItem(
            storageKey,
            JSON.stringify({
                scrollTop: Math.max(0, Math.round(scrollTop || 0)),
                lastActiveHref: typeof lastActiveHref === 'string' ? lastActiveHref : '',
            })
        );
    } catch {
        // Ignoriere Speicherfehler
    }
}

function isDocExplorerFiltering() {
    const filterInput = document.getElementById('doc-filter-input');
    return filterInput instanceof HTMLInputElement && filterInput.value.trim() !== '';
}

/**
 * Sichert die aktuelle Scroll-Position des Dokumentations-Explorers (`#doc-catalog-list`),
 * sofern dieser sichtbar ist und keine Live-Suche die Liste temporär verkürzt.
 */
export function saveDocExplorerScroll() {
    const sidebar = document.querySelector('[data-doc-sidebar]');
    const catalogList = document.getElementById('doc-catalog-list');
    if (!(sidebar instanceof HTMLElement) || !(catalogList instanceof HTMLElement)) {
        return false;
    }
    if (isDocSidebarCurrentlyCollapsed(sidebar) || isDocExplorerFiltering()) {
        return false;
    }

    const storageKey = getDocSidebarScrollKey(sidebar);
    const activeItem = catalogList.querySelector('.doc-item-link.active');
    const activeHref = activeItem instanceof HTMLAnchorElement
        ? (activeItem.getAttribute('href') || '')
        : '';
    writeDocSidebarScrollState(storageKey, catalogList.scrollTop, activeHref);
    return true;
}

/**
 * Stellt die gespeicherte Scroll-Position des Dokumentations-Explorers wieder her
 * und rückt das aktive Dokument nur dann ins Sichtfeld, wenn es außerhalb des sichtbaren
 * Ausschnitts liegt (z. B. nach Sprung über In-Dokument-Link oder Footer-Changelog).
 *
 * @param {{ ensureActiveVisible?: boolean }} [options]
 * @returns {boolean}
 */
export function restoreDocExplorerScroll(options = {}) {
    const sidebar = document.querySelector('[data-doc-sidebar]');
    const catalogList = document.getElementById('doc-catalog-list');
    if (!(sidebar instanceof HTMLElement) || !(catalogList instanceof HTMLElement)) {
        return false;
    }
    if (isDocSidebarCurrentlyCollapsed(sidebar) || isDocExplorerFiltering()) {
        return false;
    }

    const storageKey = getDocSidebarScrollKey(sidebar);
    const savedState = readDocSidebarScrollState(storageKey);
    const hasSaved = savedState.scrollTop !== null;

    if (hasSaved) {
        catalogList.scrollTop = savedState.scrollTop;
    }

    const activeItem = catalogList.querySelector('.doc-item-link.active');
    const currentActiveHref = activeItem instanceof HTMLAnchorElement
        ? (activeItem.getAttribute('href') || '')
        : '';
    const activeChanged = currentActiveHref !== '' && savedState.lastActiveHref !== currentActiveHref;

    if (activeItem instanceof HTMLElement && (!hasSaved || activeChanged || options.ensureActiveVisible === true)) {
        ensureElementVisibleInScrollContainer(catalogList, activeItem, 16);
    }

    writeDocSidebarScrollState(storageKey, catalogList.scrollTop, currentActiveHref);
    return true;
}

/**
 * Synchrone Zero-Jump-Frühinitialisierung der Dokumentations-Explorer-Sidebar
 * (Collapse-Zustand, aufgeklappte Kategorien & Scroll-Position vor `await initI18n()`
 * und vor dem dynamischen Nachladen von `admin_settings.js`).
 */
export function restoreDocExplorerSidebarEarly() {
    const sidebar = document.querySelector('[data-doc-sidebar]');
    const catalogList = document.getElementById('doc-catalog-list');
    if (!(sidebar instanceof HTMLElement) || !(catalogList instanceof HTMLElement)) {
        return false;
    }

    // 1. Desktop-Collapse-Zustand synchron aus localStorage anwenden
    try {
        if (window.localStorage.getItem(DOC_SIDEBAR_COLLAPSED_KEY) === '1') {
            sidebar.classList.add('is-collapsed');
        }
    } catch {
        // Ignoriere Speicherfehler
    }

    // 2. Kategorie-Zustände synchron vor Scroll-Wiederherstellung anwenden, damit scrollHeight stimmt
    const catalogMode = sidebar.getAttribute('data-catalog-mode') || 'full';
    const catStorageKey = `sa_doc_cats_v1_${catalogMode}`;
    let storedCategoryMap = {};
    try {
        const rawCats = window.localStorage.getItem(catStorageKey);
        if (rawCats) {
            const parsedCats = JSON.parse(rawCats);
            if (parsedCats && typeof parsedCats === 'object') {
                storedCategoryMap = parsedCats;
            }
        }
    } catch {
        storedCategoryMap = {};
    }

    catalogList.querySelectorAll('.doc-category-group').forEach((group) => {
        if (!(group instanceof HTMLElement)) {
            return;
        }
        const catKey = group.getAttribute('data-doc-category') || '';
        const defaultExpanded = group.getAttribute('data-default-expanded') === '1';
        const hasActive = group.getAttribute('data-has-active') === '1';

        let initialExpanded = defaultExpanded;
        if (hasActive) {
            initialExpanded = true;
        } else if (catKey && Object.prototype.hasOwnProperty.call(storedCategoryMap, catKey)) {
            initialExpanded = Boolean(storedCategoryMap[catKey]);
        }

        group.classList.toggle('is-collapsed', !initialExpanded);
        const toggle = group.querySelector('[data-doc-category-toggle]');
        if (toggle) {
            toggle.setAttribute('aria-expanded', initialExpanded ? 'true' : 'false');
        }
        const panel = group.querySelector('.doc-category-items');
        if (panel instanceof HTMLElement) {
            panel.hidden = !initialExpanded;
        }
    });

    // 3. Scroll-Position sofort synchron wiederherstellen (+ rAF-Absicherung gegen späte Layout-Berechnung)
    const storageKey = getDocSidebarScrollKey(sidebar);
    const savedBefore = readDocSidebarScrollState(storageKey);
    restoreDocExplorerScroll();

    if (typeof window.requestAnimationFrame === 'function') {
        window.requestAnimationFrame(() => {
            if (!isDocSidebarCurrentlyCollapsed(sidebar) && !isDocExplorerFiltering()) {
                if (savedBefore.scrollTop !== null && savedBefore.scrollTop > 0 && catalogList.scrollTop === 0) {
                    restoreDocExplorerScroll();
                } else {
                    const activeItem = catalogList.querySelector('.doc-item-link.active');
                    const currentActiveHref = activeItem instanceof HTMLAnchorElement
                        ? (activeItem.getAttribute('href') || '')
                        : '';
                    if (
                        activeItem instanceof HTMLElement &&
                        (savedBefore.scrollTop === null || savedBefore.lastActiveHref !== currentActiveHref)
                    ) {
                        if (ensureElementVisibleInScrollContainer(catalogList, activeItem, 16)) {
                            saveDocExplorerScroll();
                        }
                    }
                }
            }
        });
    }

    // 4. Scroll-Persistenz beim Scrollen, Dokumentklick & Verlassen binden (idempotent)
    if (catalogList.dataset.docScrollBound !== '1') {
        catalogList.dataset.docScrollBound = '1';
        let docScrollRaf = 0;
        catalogList.addEventListener(
            'scroll',
            () => {
                if (docScrollRaf) return;
                docScrollRaf = window.requestAnimationFrame(() => {
                    docScrollRaf = 0;
                    saveDocExplorerScroll();
                });
            },
            { passive: true }
        );
        catalogList.addEventListener('click', (event) => {
            const target = event.target instanceof Element ? event.target.closest('a.doc-item-link') : null;
            if (target) {
                saveDocExplorerScroll();
            }
        });
        window.addEventListener('pagehide', () => {
            saveDocExplorerScroll();
        });
    }

    return true;
}

// =========================================================================
// Generische deklarative persistente Scroll-Container ([data-scroll-persist])
// =========================================================================

function initPersistentScrollContainers() {
    document.querySelectorAll('[data-scroll-persist]').forEach((el) => {
        if (!(el instanceof HTMLElement) || el.dataset.scrollPersistBound === '1') {
            return;
        }
        if (el.classList.contains('sidebar-nav') || el.id === 'doc-catalog-list') {
            return;
        }
        const persistKey = (el.getAttribute('data-scroll-persist') || '').trim();
        if (persistKey === '') {
            return;
        }
        el.dataset.scrollPersistBound = '1';

        const storageKey = `${PERSIST_SCROLL_PREFIX}:${persistKey}`;
        const activeSelector = (el.getAttribute('data-scroll-active-selector') || '.active').trim();

        const readState = () => {
            try {
                const raw = window.sessionStorage.getItem(storageKey);
                if (!raw) return { top: null, left: 0, lastActive: '' };
                const parsed = JSON.parse(raw);
                const top = parsed?.top !== null && parsed?.top !== undefined ? Number(parsed.top) : NaN;
                const left = Number(parsed?.left || 0);
                return {
                    top: Number.isFinite(top) && top >= 0 ? Math.round(top) : null,
                    left: Number.isFinite(left) && left >= 0 ? Math.round(left) : 0,
                    lastActive: typeof parsed?.lastActive === 'string' ? parsed.lastActive : '',
                };
            } catch {
                return { top: null, left: 0, lastActive: '' };
            }
        };

        const getActiveIdentity = () => {
            const activeEl = activeSelector ? el.querySelector(activeSelector) : null;
            if (!(activeEl instanceof HTMLElement)) {
                return { el: null, id: '' };
            }
            const id = activeEl.getAttribute('href') || activeEl.id || activeEl.textContent?.trim() || '';
            return { el: activeEl, id };
        };

        const saveState = () => {
            if (el.offsetParent === null) {
                return;
            }
            const { id } = getActiveIdentity();
            try {
                window.sessionStorage.setItem(
                    storageKey,
                    JSON.stringify({
                        top: Math.max(0, Math.round(el.scrollTop || 0)),
                        left: Math.max(0, Math.round(el.scrollLeft || 0)),
                        lastActive: id,
                    })
                );
            } catch {
                // Ignoriere Speicherfehler
            }
        };

        const saved = readState();
        if (saved.top !== null) {
            el.scrollTop = saved.top;
        }
        if (saved.left > 0) {
            el.scrollLeft = saved.left;
        }

        const activeInfo = getActiveIdentity();
        if (activeInfo.el && (saved.top === null || (activeInfo.id !== '' && saved.lastActive !== activeInfo.id))) {
            ensureElementVisibleInScrollContainer(el, activeInfo.el, 12);
        }
        saveState();

        let rafId = 0;
        el.addEventListener(
            'scroll',
            () => {
                if (rafId) return;
                rafId = window.requestAnimationFrame(() => {
                    rafId = 0;
                    saveState();
                });
            },
            { passive: true }
        );
        el.addEventListener('click', (event) => {
            const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
            if (link) {
                saveState();
            }
        });
        window.addEventListener('pagehide', saveState);
    });
}

// =========================================================================
// Globale Initialisierung
// =========================================================================

/**
 * Initialisiert die globale Scroll-Wiederherstellung für Same-Page-Aktionen,
 * Browser-Reload/History, den Dokumentations-Explorer sowie deklarative
 * `[data-scroll-persist]`-Container.
 * Registriert den Submit-Listener auf `window` in der Bubble-Phase, damit
 * element- und dokumentseitige Validatoren sowie AJAX-Handler zuerst laufen.
 */
export function initScrollPreservation() {
    restorePreservedScroll();
    restoreDocExplorerSidebarEarly();
    initPersistentScrollContainers();

    if (scrollPreservationInitialized) {
        return;
    }
    scrollPreservationInitialized = true;

    window.addEventListener('submit', (event) => {
        if (event.defaultPrevented) {
            return;
        }

        const form = event.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        const submitter = event.submitter instanceof HTMLElement ? event.submitter : null;

        if (
            form.getAttribute('data-scroll-reset') === 'true' ||
            (submitter && submitter.getAttribute('data-scroll-reset') === 'true')
        ) {
            resetPreservedScroll();
            return;
        }

        const targetAttr = (
            (submitter && submitter.getAttribute('formtarget')) ||
            form.getAttribute('target') ||
            ''
        ).trim().toLowerCase();
        if (targetAttr === '_blank') {
            return;
        }

        const method = (
            (submitter && submitter.getAttribute('formmethod')) ||
            form.getAttribute('method') ||
            'get'
        ).trim().toLowerCase();

        const forcePreserve = form.getAttribute('data-scroll-preserve') === 'true'
            || (submitter && submitter.getAttribute('data-scroll-preserve') === 'true');

        if (method === 'post' || forcePreserve) {
            preserveScroll();
        }
    }, false);

    // Deklarative Link-/Button-Triggers (`data-scroll-reset`, `data-scroll-preserve`)
    // sowie automatischer Scroll-Erhalt für transiente Same-Page-Dialog-Links (`?edit=`/`?modal=`)
    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        const target = event.target instanceof Element ? event.target : null;
        if (!target) {
            return;
        }

        const resetTrigger = target.closest('[data-scroll-reset="true"]');
        if (resetTrigger) {
            resetPreservedScroll();
            return;
        }

        const link = target.closest('a[href]');
        if (!(link instanceof HTMLAnchorElement)) {
            return;
        }

        const targetAttr = (link.getAttribute('target') || '').trim().toLowerCase();
        if (targetAttr === '_blank' || link.hasAttribute('download')) {
            return;
        }

        if (link.getAttribute('data-scroll-preserve') === 'true') {
            preserveScroll();
            return;
        }

        const rawHref = (link.getAttribute('href') || '').trim();
        if (rawHref === '' || rawHref.startsWith('#')) {
            return;
        }

        try {
            const parsed = new URL(link.href, window.location.origin);
            if (parsed.origin !== window.location.origin) {
                return;
            }
            if (parsed.hash && parsed.hash.length > 1) {
                return;
            }
            if (
                parsed.search !== window.location.search &&
                normalizeScrollUrlKey(parsed.href) === normalizeScrollUrlKey(window.location.href)
            ) {
                preserveScroll();
            }
        } catch {
            // Ungültige URL ignorieren
        }
    }, false);

    window.addEventListener('pagehide', () => {
        saveHistoryScrollSnapshot();
    });
}
