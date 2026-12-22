/**
 * ServiceAnker – Viewport-angepasster Tabellenrahmen & dynamische Zeilenanzahl (F-102).
 *
 * Misst in Einzel-Tabellen-Views die nutzbare Höhe zwischen Tabellenkopf und Paginierungsleiste,
 * persistiert die berechnete Zeilenanzahl gerätelokal im nicht-sensiblen UI-Cookie `sa_vp_rows`
 * und synchronisiert im aktiven `Auto`-Modus sanft `<tbody>` + `.table-pagination-bar` per Same-Origin-`fetch()`.
 */

const COOKIE_NAME = 'sa_vp_rows';
const COOKIE_MAX_AGE_SECONDS = 2592000; // 30 Tage
const COOKIE_MAX_BYTES = 1024;
const COOKIE_MAX_ENTRIES = 32;
const VIEWPORT_ROWS_PARAM = 'vp_rows';
const MIN_SCROLLBOX_HEIGHT = 220;
const RESIZE_DEBOUNCE_MS = 300;
const HEIGHT_CHANGE_THRESHOLD_PX = 12;
const VIEWPORT_KEY_RE = /^[a-z0-9_]{1,32}$/;

const desktopMediaQuery = typeof window !== 'undefined' && typeof window.matchMedia === 'function'
    ? window.matchMedia('(min-width: 993px) and (min-height: 700px)')
    : null;

function clamp(value, minVal, maxVal) {
    return Math.max(minVal, Math.min(value, maxVal));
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

function initViewportCard(card) {
    if (card.dataset.vpInitialized === 'true') {
        return;
    }

    const initialConfig = readCardConfig(card);
    if (!VIEWPORT_KEY_RE.test(initialConfig.vpKey)) {
        return;
    }

    const scrollBox = card.querySelector('.table-responsive');
    const table = scrollBox ? scrollBox.querySelector('table') : null;
    if (!scrollBox || !table) {
        return;
    }

    card.dataset.vpInitialized = 'true';

    let resizeTimer = null;
    let activeAbortController = null;
    let lastMeasuredHeight = -1;
    let hasInitialCalibrationRun = false;

    const evaluateViewport = (isInitialCall) => {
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
        const thead = table.querySelector('thead');
        const tbody = table.querySelector('tbody');
        const theadHeight = thead ? thead.getBoundingClientRect().height : 0;
        const availableBodyHeight = Math.max(0, currentScrollHeight - theadHeight - 4);
        const rowHeight = measureMedianRowHeight(tbody, config.estRowHeight);
        const targetRows = clamp(Math.floor(availableBodyHeight / Math.max(18, rowHeight)), config.minRows, config.maxRows);

        lastMeasuredHeight = currentScrollHeight;
        hasInitialCalibrationRun = true;

        // Berechnete Zeilenanzahl immer gerätelokal im Cookie merken (für flackerfreies SSR ab dem nächsten Aufruf)
        writeViewportCookie(config.vpKey, targetRows);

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
        if (tbody && tbody.querySelector('input[type="checkbox"]:checked') !== null) {
            return;
        }

        void fetchUpdatedTable(config, targetRows);
    };

    const fetchUpdatedTable = async (config, targetRows) => {
        if (activeAbortController) {
            activeAbortController.abort();
        }
        const controller = new AbortController();
        activeAbortController = controller;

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

        card.classList.add('is-vp-loading');
        card.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(fetchUrl.toString(), {
                method: 'GET',
                credentials: 'same-origin',
                signal: controller.signal,
                headers: {
                    'X-ServiceAnker-Partial': 'table-viewport',
                },
            });

            if (controller.signal.aborted) {
                return;
            }

            if (response.redirected) {
                const redirectedUrl = new URL(response.url, window.location.origin);
                if (redirectedUrl.origin === window.location.origin && redirectedUrl.pathname !== window.location.pathname) {
                    window.location.assign(redirectedUrl.toString());
                    return;
                }
            }

            if (!response.ok) {
                return;
            }

            const html = await response.text();
            if (controller.signal.aborted) {
                return;
            }

            const doc = new DOMParser().parseFromString(html, 'text/html');
            const incomingCard = Array.from(doc.querySelectorAll('[data-table-viewport="true"]')).find(
                (el) => (el.getAttribute('data-vp-key') || '').trim() === config.vpKey,
            );
            if (!incomingCard) {
                return;
            }

            const incomingTbody = incomingCard.querySelector('table tbody');
            const currentTbody = table.querySelector('tbody');
            if (!incomingTbody || !currentTbody) {
                return;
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

            // Metadaten am Container mit dem gerenderten Server-Zustand synchronisieren
            for (const attr of ['data-vp-auto', 'data-vp-page', 'data-vp-per-page', 'data-vp-total']) {
                const val = incomingCard.getAttribute(attr);
                if (val !== null) {
                    card.setAttribute(attr, val);
                }
            }

            scrollBox.scrollTop = 0;

            const updatedConfig = readCardConfig(card);
            const cleanUrl = new URL(window.location.href);
            cleanUrl.searchParams.delete(VIEWPORT_ROWS_PARAM);
            cleanUrl.searchParams.delete(config.perPageParam);
            if (updatedConfig.page > 1) {
                cleanUrl.searchParams.set(config.pageParam, String(updatedConfig.page));
            } else {
                cleanUrl.searchParams.delete(config.pageParam);
            }
            if (cleanUrl.toString() !== window.location.href) {
                window.history.replaceState(null, '', cleanUrl.toString());
            }

            document.dispatchEvent(new CustomEvent('serviceanker:table-updated', {
                detail: {
                    container: card,
                    vpKey: updatedConfig.vpKey,
                    page: updatedConfig.page,
                    perPage: updatedConfig.perPage,
                },
            }));
        } catch (err) {
            if (err && err.name === 'AbortError') {
                return;
            }
        } finally {
            if (activeAbortController === controller) {
                activeAbortController = null;
                card.classList.remove('is-vp-loading');
                card.removeAttribute('aria-busy');
            }
        }
    };

    const scheduleEvaluation = () => {
        if (resizeTimer !== null) {
            window.clearTimeout(resizeTimer);
        }
        resizeTimer = window.setTimeout(() => {
            resizeTimer = null;
            evaluateViewport(false);
        }, RESIZE_DEBOUNCE_MS);
    };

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

export function initTableViewport() {
    const cards = document.querySelectorAll('[data-table-viewport="true"]');
    cards.forEach((card) => {
        initViewportCard(card);
    });
}
