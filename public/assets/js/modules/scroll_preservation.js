/**
 * ServiceAnker – Globale automatische Scroll-Wiederherstellung (F-111)
 *
 * Verhindert, dass das Ausführen von Aktionen (POST-Formulare, data-confirm-Aktionen,
 * Reloads) in nach unten oder horizontal gescrollten Ansichten die Seite zurück an
 * den Anfang springen lässt.
 *
 * Invarianten:
 * - Speichert kurzlebig (TTL 15 s, Einmal-Verbrauch) in sessionStorage.
 * - Erfasst .app-scroll-area, window-Scroll sowie gescrollte .table-responsive-Container.
 * - Stellt nur wieder her, wenn die normalisierte Ziel-URL (ohne temporäre Dialog-Parameter
 *   wie `edit` / `modal`) übereinstimmt und kein expliziter #hash-Anker vorgegeben ist.
 * - Opt-out für einzelne Formulare/Trigger via `data-scroll-reset="true"`.
 */

const STORAGE_KEY = 'serviceanker:scroll-restore:v1';
const RESTORE_TTL_MS = 15000;
const TRANSIENT_QUERY_PARAMS = new Set(['edit', 'modal']);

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

/**
 * Sichert die aktuelle Scroll-Position (.app-scroll-area, window, .table-responsive)
 * für den unmittelbar folgenden Same-Page-Reload in sessionStorage.
 *
 * @returns {boolean} true, wenn eine nicht-triviale Scroll-Position gesichert wurde
 */
export function preserveScroll() {
    try {
        const appScrollArea = document.querySelector('.app-scroll-area');
        const appScrollTop = appScrollArea ? Math.round(appScrollArea.scrollTop || 0) : 0;
        const windowScrollY = Math.round(window.scrollY || document.documentElement.scrollTop || 0);
        const windowScrollX = Math.round(window.scrollX || document.documentElement.scrollLeft || 0);

        const tables = [];
        document.querySelectorAll('.table-responsive').forEach((el, index) => {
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

        if (appScrollTop <= 0 && windowScrollY <= 0 && windowScrollX <= 0 && tables.length === 0) {
            window.sessionStorage.removeItem(STORAGE_KEY);
            return false;
        }

        const payload = {
            urlKey: normalizeScrollUrlKey(window.location.href),
            savedAt: Date.now(),
            appScrollTop,
            windowScrollY,
            windowScrollX,
            tables,
        };

        window.sessionStorage.setItem(STORAGE_KEY, JSON.stringify(payload));
        return true;
    } catch {
        return false;
    }
}

/**
 * Stellt eine zuvor gesicherte Scroll-Position einmalig und ohne Sprung-Animation wieder her.
 */
export function restorePreservedScroll() {
    let raw = null;
    try {
        raw = window.sessionStorage.getItem(STORAGE_KEY);
        if (raw !== null) {
            window.sessionStorage.removeItem(STORAGE_KEY);
        }
    } catch {
        return false;
    }

    if (!raw) {
        return false;
    }

    let payload = null;
    try {
        payload = JSON.parse(raw);
    } catch {
        return false;
    }

    if (!payload || typeof payload !== 'object') {
        return false;
    }

    const savedAt = Number(payload.savedAt || 0);
    if (!Number.isFinite(savedAt) || Date.now() - savedAt > RESTORE_TTL_MS) {
        return false;
    }

    // Explizite #hash-Anker haben stets Vorrang vor gespeicherter Scroll-Position
    if (window.location.hash && window.location.hash.length > 1) {
        return false;
    }

    const currentUrlKey = normalizeScrollUrlKey(window.location.href);
    if (payload.urlKey !== currentUrlKey) {
        return false;
    }

    const applyPositions = () => {
        const appScrollArea = document.querySelector('.app-scroll-area');
        if (appScrollArea && typeof payload.appScrollTop === 'number' && payload.appScrollTop > 0) {
            appScrollArea.scrollTop = payload.appScrollTop;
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
                if (typeof entry.top === 'number' && entry.top > 0) {
                    target.scrollTop = entry.top;
                }
                if (typeof entry.left === 'number' && entry.left > 0) {
                    target.scrollLeft = entry.left;
                }
            });
        }
    };

    // Sofort synchron anwenden (Zero-Jump) und nach erstem Layout-Frame absichern
    applyPositions();
    if (typeof window.requestAnimationFrame === 'function') {
        window.requestAnimationFrame(() => applyPositions());
    }

    return true;
}

/**
 * Initialisiert die globale Scroll-Wiederherstellung für Same-Page-Aktionen.
 * Registriert den Submit-Listener auf `window` in der Bubble-Phase, damit
 * element- und dokumentseitige Validatoren sowie AJAX-Handler zuerst laufen.
 */
export function initScrollPreservation() {
    restorePreservedScroll();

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
}
