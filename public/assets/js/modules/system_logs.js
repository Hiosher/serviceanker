/**
 * ServiceAnker – Web-GUI-System-Log-Viewer (F-128)
 *
 * Sicherheits- & Architektur-Invarianten:
 * - Sämtliche Logzeilen, Nachrichten und Stacktraces werden strikt per DOM-API (`textContent`)
 *   gerendert – niemals als rohes `innerHTML`, sodass Log-Injection/XSS ausgeschlossen ist.
 * - Live-Tail-Polling nutzt dediziert `/api/admin/logs/tail` (in `AuthMiddleware::isBackgroundPollPath()`
 *   ausgenommen, verlängert das serverseitige Session-Idle-Timeout nicht) und pausiert automatisch
 *   bei inaktivem Tab oder Tab-Wechsel.
 */
import { confirm as modalConfirm, toast } from './modal.js';
import { t } from './i18n.js';
import { buildSafeInternalUrl } from './forms.js';

const PREFS_KEY = 'sa_syslog_prefs_v1';
const LIVE_TAIL_INTERVAL_MS = 5000;

function readPrefs() {
    try {
        const raw = window.localStorage.getItem(PREFS_KEY);
        if (!raw) {
            return {};
        }
        const parsed = JSON.parse(raw);
        return parsed && typeof parsed === 'object' ? parsed : {};
    } catch {
        return {};
    }
}

function writePrefs(prefs) {
    try {
        window.localStorage.setItem(PREFS_KEY, JSON.stringify(prefs));
    } catch {
        // Ignoriere Speicherfehler (z. B. Private Mode)
    }
}

function getCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

function appendHighlightedText(parent, text, query) {
    const str = String(text ?? '');
    const needle = String(query ?? '').trim();
    if (!needle) {
        parent.appendChild(document.createTextNode(str));
        return;
    }

    const lowerStr = str.toLowerCase();
    const lowerNeedle = needle.toLowerCase();
    let offset = 0;

    while (offset < str.length) {
        const idx = lowerStr.indexOf(lowerNeedle, offset);
        if (idx === -1) {
            parent.appendChild(document.createTextNode(str.slice(offset)));
            break;
        }
        if (idx > offset) {
            parent.appendChild(document.createTextNode(str.slice(offset, idx)));
        }
        const mark = document.createElement('mark');
        mark.className = 'syslog-highlight';
        mark.textContent = str.slice(idx, idx + needle.length);
        parent.appendChild(mark);
        offset = idx + needle.length;
    }
}

async function copyTextToClipboard(text, successMsg) {
    if (!text) {
        toast(t('system_logs.copy_empty', {}, 'Kein Log-Inhalt zum Kopieren vorhanden.'), 'info');
        return;
    }
    try {
        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            await navigator.clipboard.writeText(text);
        } else {
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('readonly', 'readonly');
            ta.className = 'is-hidden';
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            document.body.removeChild(ta);
        }
        toast(successMsg, 'success');
    } catch {
        toast(t('system_logs.copy_failed', {}, 'Kopieren in die Zwischenablage fehlgeschlagen.'), 'error');
    }
}

export function initSystemLogs() {
    const root = document.querySelector('[data-system-logs="true"]');
    if (!(root instanceof HTMLElement)) {
        return;
    }

    const workspace = document.getElementById('syslog-workspace');
    const fileSelect = document.getElementById('syslog-file-select');
    const metaSize = document.getElementById('syslog-meta-size');
    const metaModified = document.getElementById('syslog-meta-modified');
    const totalUsageBadge = document.getElementById('syslog-total-usage-badge');
    const totalUsageValue = document.getElementById('syslog-total-usage-value');
    const countsValue = document.getElementById('syslog-counts-value');
    const refreshBtn = document.getElementById('syslog-refresh-btn');
    const rotateForm = document.getElementById('syslog-rotate-form');
    const rotateBtn = document.getElementById('syslog-rotate-btn');

    const searchInput = document.getElementById('syslog-search-input');
    const searchClearBtn = document.getElementById('syslog-search-clear-btn');
    const severitySelect = document.getElementById('syslog-severity-select');
    const limitSelect = document.getElementById('syslog-limit-select');
    const sortSelect = document.getElementById('syslog-sort-select');
    const modeStructuredBtn = document.getElementById('syslog-mode-structured');
    const modeRawBtn = document.getElementById('syslog-mode-raw');
    const toggleStacksBtn = document.getElementById('syslog-toggle-stacks-btn');
    const wrapToggleBtn = document.getElementById('syslog-wrap-toggle');
    const liveToggleBtn = document.getElementById('syslog-live-toggle');
    const liveLabelEl = document.getElementById('syslog-live-label');
    const fullscreenToggleBtn = document.getElementById('syslog-fullscreen-toggle');
    const fullscreenLabelEl = document.getElementById('syslog-fullscreen-label');
    const copyAllBtn = document.getElementById('syslog-copy-all-btn');
    const downloadFullBtn = document.getElementById('syslog-download-full-btn');
    const downloadFilteredBtn = document.getElementById('syslog-download-filtered-btn');

    const resultSummaryEl = document.getElementById('syslog-result-summary');
    const redactedBadgeEl = document.getElementById('syslog-redacted-count-badge');
    const scanWarningEl = document.getElementById('syslog-scan-warning');
    const viewportEl = document.getElementById('syslog-viewport');
    const structuredEl = document.getElementById('syslog-content-structured');
    const rawEl = document.getElementById('syslog-content-raw');
    const emptyStateEl = document.getElementById('syslog-empty-state');
    const emptyTitleEl = document.getElementById('syslog-empty-title');
    const emptyBodyEl = document.getElementById('syslog-empty-body');
    const loadOlderWrap = document.getElementById('syslog-load-older-wrap');
    const loadOlderBtn = document.getElementById('syslog-load-older-btn');

    const apiFilesUrl = buildSafeInternalUrl(root.getAttribute('data-api-files')) || '/api/admin/logs/files';
    const apiEntriesUrl = buildSafeInternalUrl(root.getAttribute('data-api-entries')) || '/api/admin/logs/entries';
    const apiTailUrl = buildSafeInternalUrl(root.getAttribute('data-api-tail')) || '/api/admin/logs/tail';
    const downloadBaseUrl = buildSafeInternalUrl(root.getAttribute('data-download-url')) || '/admin/settings/system/logs/download';
    const rotateUrl = buildSafeInternalUrl(root.getAttribute('data-rotate-url')) || '/admin/settings/system/logs/rotate';

    const savedPrefs = readPrefs();
    const state = {
        initialized: false,
        file: root.getAttribute('data-initial-file') || (fileSelect instanceof HTMLSelectElement ? fileSelect.value : ''),
        isArchive: false,
        query: root.getAttribute('data-initial-query') || '',
        severity: root.getAttribute('data-initial-severity') || '',
        limit: Number(limitSelect instanceof HTMLSelectElement ? limitSelect.value : 200) || 200,
        sort: sortSelect instanceof HTMLSelectElement ? sortSelect.value : 'desc',
        viewMode: savedPrefs.viewMode === 'raw' ? 'raw' : 'structured',
        wrap: savedPrefs.wrap !== false,
        stacksExpanded: false,
        liveTail: false,
        liveTimer: null,
        fullscreen: false,
        loading: false,
        entries: [],
        rawLines: [],
        hasOlder: false,
        nextBeforeOffset: null,
        nextBeforeLine: null,
        totalRedacted: 0,
        searchTimer: null,
    };

    function isTabActive() {
        return root.classList.contains('active');
    }

    function syncSelectedFileMeta() {
        if (!(fileSelect instanceof HTMLSelectElement)) {
            return;
        }
        const opt = fileSelect.selectedOptions[0] || null;
        state.file = opt ? opt.value : '';
        state.isArchive = opt ? opt.getAttribute('data-is-archive') === '1' : false;

        if (metaSize) {
            metaSize.textContent = opt?.getAttribute('data-size') || '–';
        }
        if (metaModified) {
            metaModified.textContent = opt?.getAttribute('data-modified') || '–';
        }

        if (state.isArchive && state.liveTail) {
            setLiveTail(false);
        }
        if (liveToggleBtn instanceof HTMLButtonElement) {
            liveToggleBtn.disabled = !state.file || state.isArchive;
            if (state.isArchive) {
                liveToggleBtn.title = t('system_logs.live_tail_archive_hint', {}, 'Live-Tail ist nur für aktive *.log-Dateien verfügbar.');
            }
        }
        updateDownloadLinks();
    }

    function updateDownloadLinks() {
        if (!(downloadFullBtn instanceof HTMLAnchorElement) || !(downloadFilteredBtn instanceof HTMLAnchorElement)) {
            return;
        }
        if (!state.file) {
            downloadFullBtn.classList.add('is-hidden');
            downloadFilteredBtn.classList.add('is-hidden');
            return;
        }

        const fullParams = new URLSearchParams({
            file: state.file,
            mode: 'full',
        });
        const safeFullDownloadUrl = buildSafeInternalUrl(`${downloadBaseUrl}?${fullParams.toString()}`);
        if (safeFullDownloadUrl) {
            downloadFullBtn.href = safeFullDownloadUrl;
            downloadFullBtn.classList.remove('is-hidden');
        } else {
            downloadFullBtn.classList.add('is-hidden');
        }

        const filteredParams = new URLSearchParams({
            file: state.file,
            mode: 'filtered',
            limit: String(state.limit),
            sort: state.sort,
        });
        if (state.severity) {
            filteredParams.set('severity', state.severity);
        }
        if (state.query) {
            filteredParams.set('q', state.query);
        }
        const safeFilteredDownloadUrl = buildSafeInternalUrl(`${downloadBaseUrl}?${filteredParams.toString()}`);
        if (safeFilteredDownloadUrl) {
            downloadFilteredBtn.href = safeFilteredDownloadUrl;
            downloadFilteredBtn.classList.remove('is-hidden');
        } else {
            downloadFilteredBtn.classList.add('is-hidden');
        }
    }

    function syncUrlParams() {
        if (!isTabActive()) {
            return;
        }
        try {
            const url = new URL(window.location.href);
            url.searchParams.set('tab', 'logs');
            if (state.file) {
                url.searchParams.set('file', state.file);
            } else {
                url.searchParams.delete('file');
            }
            if (state.query) {
                url.searchParams.set('q', state.query);
            } else {
                url.searchParams.delete('q');
            }
            if (state.severity) {
                url.searchParams.set('severity', state.severity);
            } else {
                url.searchParams.delete('severity');
            }
            window.history.replaceState({}, '', url.toString());
        } catch {
            // Ignoriere History-Fehler
        }
    }

    function applyViewModeAndWrap() {
        const isStructured = state.viewMode === 'structured';
        if (modeStructuredBtn) {
            modeStructuredBtn.classList.toggle('is-active', isStructured);
            modeStructuredBtn.setAttribute('aria-pressed', isStructured ? 'true' : 'false');
        }
        if (modeRawBtn) {
            modeRawBtn.classList.toggle('is-active', !isStructured);
            modeRawBtn.setAttribute('aria-pressed', !isStructured ? 'true' : 'false');
        }
        if (toggleStacksBtn) {
            toggleStacksBtn.classList.toggle('is-hidden', !isStructured);
        }
        if (structuredEl) {
            structuredEl.classList.toggle('is-hidden', !isStructured || state.entries.length === 0);
        }
        if (rawEl) {
            rawEl.classList.toggle('is-hidden', isStructured || state.rawLines.length === 0);
        }
        if (viewportEl) {
            viewportEl.classList.toggle('is-wrapped', state.wrap);
        }
        if (wrapToggleBtn) {
            wrapToggleBtn.classList.toggle('is-active', state.wrap);
            wrapToggleBtn.setAttribute('aria-pressed', state.wrap ? 'true' : 'false');
        }
    }

    function setEmptyState(visible, titleText, bodyText) {
        if (!emptyStateEl) {
            return;
        }
        emptyStateEl.classList.toggle('is-hidden', !visible);
        if (visible) {
            if (emptyTitleEl && titleText) {
                emptyTitleEl.textContent = titleText;
            }
            if (emptyBodyEl) {
                emptyBodyEl.textContent = bodyText || '';
            }
            if (structuredEl) {
                structuredEl.classList.add('is-hidden');
            }
            if (rawEl) {
                rawEl.classList.add('is-hidden');
            }
        }
    }

    function renderStructuredEntries() {
        if (!structuredEl) {
            return;
        }
        structuredEl.replaceChildren();

        const frag = document.createDocumentFragment();
        state.entries.forEach((entry) => {
            const card = document.createElement('article');
            card.className = `syslog-entry is-${entry.severity || 'info'}`;

            const head = document.createElement('div');
            head.className = 'syslog-entry-head';

            const metaLeft = document.createElement('div');
            metaLeft.className = 'syslog-entry-meta';

            const sevBadge = document.createElement('span');
            sevBadge.className = `badge ${entry.badge_class || 'badge-neutral'}`;
            sevBadge.textContent = entry.severity_label || entry.severity || 'info';
            metaLeft.appendChild(sevBadge);

            if (entry.timestamp) {
                const timeEl = document.createElement('span');
                timeEl.className = 'syslog-entry-time text-mono';
                timeEl.textContent = entry.timestamp;
                metaLeft.appendChild(timeEl);
            }

            const linesEl = document.createElement('span');
            linesEl.className = 'syslog-entry-lines text-mono text-muted';
            linesEl.textContent = entry.start_line === entry.end_line
                ? t('system_logs.line_label', { line: String(entry.start_line) }, `Zeile ${entry.start_line}`)
                : t('system_logs.line_range_label', { start: String(entry.start_line), end: String(entry.end_line) }, `Zeilen ${entry.start_line}–${entry.end_line}`);
            metaLeft.appendChild(linesEl);

            if (entry.error_reference) {
                const refBtn = document.createElement('button');
                refBtn.type = 'button';
                refBtn.className = 'syslog-entry-ref-btn text-mono';
                refBtn.textContent = entry.error_reference;
                refBtn.title = t('system_logs.filter_by_ref_title', {}, 'Nach dieser Fehler-ID filtern');
                refBtn.addEventListener('click', () => {
                    if (searchInput instanceof HTMLInputElement) {
                        searchInput.value = entry.error_reference;
                    }
                    state.query = entry.error_reference;
                    if (searchClearBtn) {
                        searchClearBtn.classList.remove('is-hidden');
                    }
                    loadLogs({ appendOlder: false, isPoll: false });
                });
                metaLeft.appendChild(refBtn);
            }

            head.appendChild(metaLeft);

            const copyBtn = document.createElement('button');
            copyBtn.type = 'button';
            copyBtn.className = 'btn btn-outline btn-xs syslog-entry-copy-btn';
            copyBtn.textContent = t('system_logs.copy_entry', {}, 'Eintrag kopieren');
            copyBtn.addEventListener('click', () => {
                const entryText = Array.isArray(entry.raw_lines) ? entry.raw_lines.join('\n') : String(entry.message || '');
                copyTextToClipboard(
                    entryText,
                    t('system_logs.copied_entry', {}, 'Log-Eintrag in die Zwischenablage kopiert.')
                );
            });
            head.appendChild(copyBtn);

            card.appendChild(head);

            const msgEl = document.createElement('div');
            msgEl.className = 'syslog-entry-msg text-mono';
            appendHighlightedText(msgEl, entry.message || '', state.query);
            card.appendChild(msgEl);

            if (Array.isArray(entry.stack_trace) && entry.stack_trace.length > 0) {
                const details = document.createElement('details');
                details.className = 'syslog-stack';
                if (state.stacksExpanded) {
                    details.open = true;
                }

                const summary = document.createElement('summary');
                summary.className = 'syslog-stack-summary';
                summary.textContent = t(
                    'system_logs.stacktrace_toggle',
                    { count: String(entry.stack_trace.length) },
                    `Stacktrace (${entry.stack_trace.length} Zeilen)`
                );
                details.appendChild(summary);

                const body = document.createElement('pre');
                body.className = 'syslog-stack-body text-mono';
                entry.stack_trace.forEach((traceLine, idx) => {
                    if (idx > 0) {
                        body.appendChild(document.createTextNode('\n'));
                    }
                    appendHighlightedText(body, traceLine, state.query);
                });
                details.appendChild(body);
                card.appendChild(details);
            }

            frag.appendChild(card);
        });

        structuredEl.appendChild(frag);
    }

    function renderRawLines() {
        if (!rawEl) {
            return;
        }
        rawEl.replaceChildren();

        const frag = document.createDocumentFragment();
        state.rawLines.forEach((rawItem) => {
            const lineWrap = document.createElement('div');
            lineWrap.className = `syslog-raw-line is-${rawItem.severity || 'info'}`;

            const numEl = document.createElement('span');
            numEl.className = 'syslog-raw-num text-mono';
            numEl.textContent = String(rawItem.line ?? '');
            lineWrap.appendChild(numEl);

            const textEl = document.createElement('span');
            textEl.className = 'syslog-raw-text text-mono';
            appendHighlightedText(textEl, rawItem.text ?? '', state.query);
            lineWrap.appendChild(textEl);

            frag.appendChild(lineWrap);
        });

        rawEl.appendChild(frag);
    }

    function renderResults(data, appendOlder) {
        if (data.file) {
            if (metaSize) {
                metaSize.textContent = data.file.size_human || '–';
            }
            if (metaModified) {
                metaModified.textContent = data.file.modified_at_utc || '–';
            }
        }

        const incomingEntries = Array.isArray(data.entries) ? data.entries : [];
        const incomingRaw = Array.isArray(data.raw_lines) ? data.raw_lines : [];

        if (appendOlder) {
            if (state.sort === 'desc') {
                state.entries = state.entries.concat(incomingEntries);
                state.rawLines = state.rawLines.concat(incomingRaw);
            } else {
                state.entries = incomingEntries.concat(state.entries);
                state.rawLines = incomingRaw.concat(state.rawLines);
            }
            state.totalRedacted += Number(data.redacted_matches || 0);
        } else {
            state.entries = incomingEntries;
            state.rawLines = incomingRaw;
            state.totalRedacted = Number(data.redacted_matches || 0);
        }

        state.hasOlder = Boolean(data.has_older);
        state.nextBeforeOffset = data.next_before_offset ?? null;
        state.nextBeforeLine = data.next_before_line ?? null;

        if (resultSummaryEl) {
            resultSummaryEl.textContent = t(
                'system_logs.entries_summary',
                { entries: String(state.entries.length), lines: String(state.rawLines.length) },
                `${state.entries.length} Einträge (${state.rawLines.length} Zeilen)`
            );
        }

        if (redactedBadgeEl) {
            if (state.totalRedacted > 0) {
                redactedBadgeEl.textContent = t(
                    'system_logs.redacted_count_badge',
                    { count: String(state.totalRedacted) },
                    `${state.totalRedacted} Secrets maskiert`
                );
                redactedBadgeEl.classList.remove('is-hidden');
            } else {
                redactedBadgeEl.classList.add('is-hidden');
            }
        }

        if (scanWarningEl) {
            const warnings = [];
            if (data.decompression_truncated) {
                warnings.push(
                    t(
                        'system_logs.gzip_truncated_notice',
                        {},
                        'Das komprimierte Archiv überschreitet das sichere Ansichts-Dekompressionslimit und wurde gekürzt dargestellt.'
                    )
                );
            }
            if (data.scan_limit_reached) {
                warnings.push(
                    t(
                        'system_logs.scan_limit_notice',
                        { lines: String(data.scanned_lines || 0) },
                        `Such-Scan-Limit erreicht (${data.scanned_lines || 0} Zeilen durchsucht).`
                    )
                );
            }
            if (warnings.length > 0) {
                scanWarningEl.textContent = warnings.join(' ');
                scanWarningEl.classList.remove('is-hidden');
            } else {
                scanWarningEl.classList.add('is-hidden');
            }
        }

        if (loadOlderWrap) {
            loadOlderWrap.classList.toggle('is-hidden', !state.hasOlder);
        }

        if (state.entries.length === 0) {
            const hasFilter = Boolean(state.query || state.severity);
            setEmptyState(
                true,
                hasFilter
                    ? t('system_logs.no_matches', {}, 'Keine Log-Einträge für die aktuellen Filter gefunden.')
                    : t('system_logs.empty_file', {}, 'Die ausgewählte Logdatei ist derzeit leer.'),
                ''
            );
        } else {
            setEmptyState(false);
            renderStructuredEntries();
            renderRawLines();
            applyViewModeAndWrap();
        }
    }

    async function refreshFileList(keepCurrentFile = true) {
        try {
            const res = await fetch(apiFilesUrl, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            const json = await res.json();
            if (!res.ok || !json?.success || !json?.data) {
                return;
            }

            const files = Array.isArray(json.data.files) ? json.data.files : [];
            const summary = json.data.summary || {};

            if (totalUsageValue && summary.total_human) {
                totalUsageValue.textContent = summary.total_human;
            }
            if (countsValue) {
                countsValue.textContent = t(
                    'system_logs.counts_summary',
                    { active: String(summary.active_count ?? 0), archives: String(summary.archive_count ?? 0) },
                    `${summary.active_count ?? 0} aktiv, ${summary.archive_count ?? 0} Archive`
                );
            }
            if (totalUsageBadge) {
                totalUsageBadge.classList.remove('badge-neutral', 'badge-warning', 'badge-danger');
                if (summary.status === 'danger') {
                    totalUsageBadge.classList.add('badge-danger');
                } else if (summary.status === 'warning') {
                    totalUsageBadge.classList.add('badge-warning');
                } else {
                    totalUsageBadge.classList.add('badge-neutral');
                }
            }

            if (fileSelect instanceof HTMLSelectElement) {
                const prevFile = keepCurrentFile ? state.file : '';
                fileSelect.replaceChildren();

                const activeFiles = files.filter((f) => !f.is_archive);
                const archiveFiles = files.filter((f) => f.is_archive);

                if (files.length === 0) {
                    const opt = document.createElement('option');
                    opt.value = '';
                    opt.textContent = t('system_logs.empty_file', {}, 'Keine Logdateien vorhanden');
                    fileSelect.appendChild(opt);
                } else {
                    const buildGroup = (label, list) => {
                        if (list.length === 0) {
                            return;
                        }
                        const grp = document.createElement('optgroup');
                        grp.label = label;
                        list.forEach((f) => {
                            const opt = document.createElement('option');
                            opt.value = f.name;
                            opt.textContent = `${f.name} (${f.size_human})`;
                            opt.setAttribute('data-is-archive', f.is_archive ? '1' : '0');
                            opt.setAttribute('data-size', f.size_human || '–');
                            opt.setAttribute('data-modified', f.modified_at_utc || '–');
                            grp.appendChild(opt);
                        });
                        fileSelect.appendChild(grp);
                    };

                    buildGroup(
                        document.getElementById('syslog-optgroup-active')?.getAttribute('label') || 'Aktive Logs',
                        activeFiles
                    );
                    buildGroup(
                        document.getElementById('syslog-optgroup-archives')?.getAttribute('label') || t('system_logs.archive_badge', {}, 'Archiv'),
                        archiveFiles
                    );

                    const exists = files.some((f) => f.name === prevFile);
                    fileSelect.value = exists ? prevFile : files[0].name;
                }
                syncSelectedFileMeta();
            }
        } catch {
            // Still halten bei Netzwerkaussetzer
        }
    }

    async function loadLogs({ appendOlder = false, isPoll = false } = {}) {
        if (!state.file) {
            setEmptyState(true);
            return;
        }
        if (state.loading) {
            return;
        }

        state.loading = true;
        if (appendOlder && loadOlderBtn instanceof HTMLButtonElement) {
            loadOlderBtn.disabled = true;
            loadOlderBtn.textContent = t('system_logs.load_older_loading', {}, 'Lade ältere Zeilen...');
        } else if (!isPoll && resultSummaryEl) {
            resultSummaryEl.textContent = t('system_logs.loading', {}, 'Lade Logdatei...');
        }

        const params = new URLSearchParams({
            file: state.file,
            limit: String(state.limit),
            sort: state.sort,
        });
        if (state.severity) {
            params.set('severity', state.severity);
        }
        if (state.query) {
            params.set('q', state.query);
        }
        if (appendOlder) {
            if (state.nextBeforeOffset !== null) {
                params.set('before_offset', String(state.nextBeforeOffset));
            }
            if (state.nextBeforeLine !== null) {
                params.set('before_line', String(state.nextBeforeLine));
            }
        }

        const endpoint = isPoll ? apiTailUrl : apiEntriesUrl;

        try {
            const res = await fetch(`${endpoint}?${params.toString()}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            const json = await res.json();
            if (!res.ok || !json?.success || !json?.data) {
                const msg = json?.error?.message || `HTTP ${res.status}`;
                if (res.status === 401 && state.liveTail) {
                    setLiveTail(false);
                }
                if (!isPoll) {
                    toast(t('system_logs.load_error', { message: msg }, `Logdatei konnte nicht geladen werden: ${msg}`), 'error');
                }
                return;
            }

            renderResults(json.data, appendOlder);
            if (!isPoll) {
                syncUrlParams();
                updateDownloadLinks();
            }
        } catch (err) {
            if (!isPoll) {
                const msg = err?.message || 'Netzwerkfehler';
                toast(t('system_logs.load_error', { message: msg }, `Logdatei konnte nicht geladen werden: ${msg}`), 'error');
            }
        } finally {
            state.loading = false;
            if (loadOlderBtn instanceof HTMLButtonElement) {
                loadOlderBtn.disabled = false;
                loadOlderBtn.textContent = t('system_logs.load_older_btn', {}, 'Ältere Zeilen laden');
            }
        }
    }

    function setLiveTail(enabled) {
        state.liveTail = Boolean(enabled) && Boolean(state.file) && !state.isArchive;
        if (state.liveTimer !== null) {
            window.clearInterval(state.liveTimer);
            state.liveTimer = null;
        }
        if (liveToggleBtn) {
            liveToggleBtn.classList.toggle('is-active', state.liveTail);
            liveToggleBtn.setAttribute('aria-pressed', state.liveTail ? 'true' : 'false');
        }
        if (liveLabelEl) {
            liveLabelEl.textContent = state.liveTail
                ? t('system_logs.live_tail_on', {}, 'Live-Tail aktiv (5 s)')
                : t('system_logs.live_tail_off', {}, 'Live-Tail');
        }

        if (state.liveTail) {
            state.liveTimer = window.setInterval(() => {
                if (document.hidden || !isTabActive() || state.isArchive) {
                    return;
                }
                loadLogs({ appendOlder: false, isPoll: true });
            }, LIVE_TAIL_INTERVAL_MS);
        }
    }

    function setFullscreen(enabled) {
        state.fullscreen = Boolean(enabled);
        if (workspace) {
            workspace.classList.toggle('is-syslog-fullscreen', state.fullscreen);
        }
        document.body.classList.toggle('is-syslog-fullscreen-lock', state.fullscreen);
        if (fullscreenToggleBtn) {
            fullscreenToggleBtn.classList.toggle('is-active', state.fullscreen);
            fullscreenToggleBtn.setAttribute('aria-pressed', state.fullscreen ? 'true' : 'false');
        }
        if (fullscreenLabelEl) {
            fullscreenLabelEl.textContent = state.fullscreen
                ? t('system_logs.fullscreen_exit', {}, 'Vollbild beenden')
                : t('system_logs.fullscreen_enter', {}, 'Vollbild');
        }
    }

    // Event-Bindings
    if (fileSelect instanceof HTMLSelectElement) {
        fileSelect.addEventListener('change', () => {
            syncSelectedFileMeta();
            loadLogs({ appendOlder: false, isPoll: false });
        });
    }

    if (searchInput instanceof HTMLInputElement) {
        const triggerSearch = () => {
            state.query = searchInput.value.trim();
            if (searchClearBtn) {
                searchClearBtn.classList.toggle('is-hidden', state.query === '');
            }
            loadLogs({ appendOlder: false, isPoll: false });
        };

        searchInput.addEventListener('input', () => {
            if (searchClearBtn) {
                searchClearBtn.classList.toggle('is-hidden', searchInput.value.trim() === '');
            }
            if (state.searchTimer !== null) {
                window.clearTimeout(state.searchTimer);
            }
            state.searchTimer = window.setTimeout(triggerSearch, 350);
        });

        searchInput.addEventListener('keydown', (ev) => {
            if (ev.key === 'Enter') {
                ev.preventDefault();
                if (state.searchTimer !== null) {
                    window.clearTimeout(state.searchTimer);
                }
                triggerSearch();
            }
        });
    }

    if (searchClearBtn) {
        searchClearBtn.addEventListener('click', () => {
            if (searchInput instanceof HTMLInputElement) {
                searchInput.value = '';
                searchInput.focus();
            }
            state.query = '';
            searchClearBtn.classList.add('is-hidden');
            loadLogs({ appendOlder: false, isPoll: false });
        });
    }

    if (severitySelect instanceof HTMLSelectElement) {
        severitySelect.addEventListener('change', () => {
            state.severity = severitySelect.value;
            loadLogs({ appendOlder: false, isPoll: false });
        });
    }

    if (limitSelect instanceof HTMLSelectElement) {
        limitSelect.addEventListener('change', () => {
            state.limit = Number(limitSelect.value) || 200;
            loadLogs({ appendOlder: false, isPoll: false });
        });
    }

    if (sortSelect instanceof HTMLSelectElement) {
        sortSelect.addEventListener('change', () => {
            state.sort = sortSelect.value === 'asc' ? 'asc' : 'desc';
            loadLogs({ appendOlder: false, isPoll: false });
        });
    }

    if (modeStructuredBtn) {
        modeStructuredBtn.addEventListener('click', () => {
            state.viewMode = 'structured';
            writePrefs({ viewMode: state.viewMode, wrap: state.wrap });
            applyViewModeAndWrap();
        });
    }

    if (modeRawBtn) {
        modeRawBtn.addEventListener('click', () => {
            state.viewMode = 'raw';
            writePrefs({ viewMode: state.viewMode, wrap: state.wrap });
            applyViewModeAndWrap();
        });
    }

    if (toggleStacksBtn) {
        toggleStacksBtn.addEventListener('click', () => {
            state.stacksExpanded = !state.stacksExpanded;
            if (structuredEl) {
                structuredEl.querySelectorAll('details.syslog-stack').forEach((det) => {
                    det.open = state.stacksExpanded;
                });
            }
            toggleStacksBtn.classList.toggle('is-active', state.stacksExpanded);
            toggleStacksBtn.title = state.stacksExpanded
                ? t('system_logs.collapse_stacks', {}, 'Alle Stacktraces einklappen')
                : t('system_logs.expand_stacks', {}, 'Alle Stacktraces ausklappen');
        });
    }

    if (wrapToggleBtn) {
        wrapToggleBtn.addEventListener('click', () => {
            state.wrap = !state.wrap;
            writePrefs({ viewMode: state.viewMode, wrap: state.wrap });
            applyViewModeAndWrap();
        });
    }

    if (liveToggleBtn) {
        liveToggleBtn.addEventListener('click', () => {
            setLiveTail(!state.liveTail);
        });
    }

    if (fullscreenToggleBtn) {
        fullscreenToggleBtn.addEventListener('click', () => {
            setFullscreen(!state.fullscreen);
        });
    }

    document.addEventListener('keydown', (ev) => {
        if (ev.key === 'Escape' && state.fullscreen) {
            setFullscreen(false);
        }
    });

    if (copyAllBtn) {
        copyAllBtn.addEventListener('click', () => {
            const text = state.rawLines.map((rawItem) => rawItem.text).join('\n');
            copyTextToClipboard(
                text,
                t('system_logs.copied_excerpt', {}, 'Sichtbarer Log-Ausschnitt in die Zwischenablage kopiert.')
            );
        });
    }

    if (refreshBtn) {
        refreshBtn.addEventListener('click', async () => {
            await refreshFileList(true);
            await loadLogs({ appendOlder: false, isPoll: false });
        });
    }

    if (loadOlderBtn) {
        loadOlderBtn.addEventListener('click', () => {
            loadLogs({ appendOlder: true, isPoll: false });
        });
    }

    if (rotateForm instanceof HTMLFormElement && rotateBtn instanceof HTMLButtonElement) {
        rotateForm.addEventListener('submit', async (ev) => {
            ev.preventDefault();
            const confirmMsg = rotateBtn.getAttribute('data-rotate-confirm')
                || t('system_logs.rotate_confirm_title', {}, 'Log-Rotation jetzt anstoßen?');
            const confirmed = await modalConfirm(confirmMsg, {
                title: t('system_logs.rotate_confirm_title', {}, 'Log-Rotation jetzt anstoßen?'),
                confirmLabel: t('system_logs.rotate_confirm_btn', {}, 'Jetzt rotieren'),
                variant: 'primary',
            });
            if (!confirmed) {
                return;
            }

            const origText = rotateBtn.textContent;
            rotateBtn.disabled = true;
            rotateBtn.textContent = t('system_logs.rotate_running', {}, 'Rotiere...');

            try {
                const body = new URLSearchParams({ _csrf_token: getCsrfToken() });
                const res = await fetch(rotateUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-Token': getCsrfToken(),
                    },
                    credentials: 'same-origin',
                    body: body.toString(),
                });
                const json = await res.json();
                if (!res.ok || !json?.success) {
                    const errMsg = json?.error?.message || `HTTP ${res.status}`;
                    toast(t('system_logs.rotate_failed', { message: errMsg }, `Log-Rotation fehlgeschlagen: ${errMsg}`), 'error');
                    return;
                }

                toast(json.data?.message || '', 'success');
                await refreshFileList(true);
                await loadLogs({ appendOlder: false, isPoll: false });
            } catch (err) {
                const errMsg = err?.message || 'Netzwerkfehler';
                toast(t('system_logs.rotate_failed', { message: errMsg }, `Log-Rotation fehlgeschlagen: ${errMsg}`), 'error');
            } finally {
                rotateBtn.disabled = false;
                rotateBtn.textContent = origText;
            }
        });
    }

    document.addEventListener('sa:settings-tab-changed', (ev) => {
        const activeKey = ev?.detail?.tab || '';
        if (activeKey === 'logs') {
            if (!state.initialized) {
                state.initialized = true;
                syncSelectedFileMeta();
                loadLogs({ appendOlder: false, isPoll: false });
            }
        } else if (state.liveTail) {
            setLiveTail(false);
        }
    });

    document.addEventListener('visibilitychange', () => {
        if (!state.liveTail || !liveLabelEl) {
            return;
        }
        liveLabelEl.textContent = document.hidden
            ? t('system_logs.live_tail_paused', {}, 'Live-Tail pausiert')
            : t('system_logs.live_tail_on', {}, 'Live-Tail aktiv (5 s)');
    });

    // Initialzustand anwenden
    applyViewModeAndWrap();
    syncSelectedFileMeta();
    if (isTabActive()) {
        state.initialized = true;
        loadLogs({ appendOlder: false, isPoll: false });
    }
}
