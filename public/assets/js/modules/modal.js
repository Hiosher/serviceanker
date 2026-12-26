import { t } from './i18n.js';
import { preserveScroll } from './scroll_preservation.js';

/**
 * ServiceAnker – Einheitliches modales Dialog-, Bestätigungs- & Toast-System (F-041)
 *
 * Ersetzt native Browser-Dialoge (confirm, alert, prompt) durch barrierefreie (WCAG 2.1 AA),
 * gestylte Modals und Toast-Benachrichtigungen im ServiceAnker-Design.
 */

const ICONS = {
    danger: '<svg class="icon text-danger" viewBox="0 0 24 24" width="20" height="20" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
    warning: '<svg class="icon text-warning" viewBox="0 0 24 24" width="20" height="20" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>',
    info: '<svg class="icon text-primary" viewBox="0 0 24 24" width="20" height="20" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>',
    success: '<svg class="icon text-success" viewBox="0 0 24 24" width="20" height="20" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
    close: '<svg class="icon" viewBox="0 0 24 24" width="16" height="16" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>'
};

function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

/**
 * Modaler Bestätigungsdialog (Confirm)
 * @param {string} message
 * @param {Object} options
 * @returns {Promise<boolean>}
 */
export function confirm(message, options = {}) {
    return new Promise((resolve) => {
        const type = options.type || 'danger';
        const title = options.title || (type === 'danger' ? t('modal.confirm_delete_title', {}, 'Löschen bestätigen') : t('modal.confirm_title', {}, 'Bestätigung erforderlich'));
        const confirmText = options.confirmText || (type === 'danger' ? t('common.delete', {}, 'Löschen') : t('common.confirm', {}, 'Bestätigen'));
        const cancelText = options.cancelText || t('common.cancel', {}, 'Abbrechen');
        const closeAria = t('modal.close_aria', {}, 'Schließen');
        const iconHtml = ICONS[type] || ICONS.warning;

        const previousActive = document.activeElement;

        const backdrop = document.createElement('div');
        backdrop.className = 'sa-modal-backdrop';
        backdrop.setAttribute('role', type === 'danger' ? 'alertdialog' : 'dialog');
        backdrop.setAttribute('aria-modal', 'true');
        backdrop.setAttribute('aria-labelledby', 'sa-modal-title');
        backdrop.setAttribute('aria-describedby', 'sa-modal-desc');

        const confirmBtnClass = type === 'danger' ? 'btn btn-danger btn-sm' : 'btn btn-primary btn-sm';

        backdrop.innerHTML = `
            <div class="sa-modal-card">
                <div class="sa-modal-header">
                    <div class="sa-modal-header-left">
                        <span class="sa-modal-icon">${iconHtml}</span>
                        <h3 id="sa-modal-title" class="sa-modal-title">${escapeHtml(title)}</h3>
                    </div>
                    <button type="button" class="sa-modal-close-btn" aria-label="${escapeHtml(closeAria)}">${ICONS.close}</button>
                </div>
                <div class="sa-modal-body" id="sa-modal-desc">
                    ${escapeHtml(message).replace(/\n/g, '<br>')}
                </div>
                <div class="sa-modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm sa-modal-cancel-btn">${escapeHtml(cancelText)}</button>
                    <button type="button" class="${confirmBtnClass} sa-modal-confirm-btn">${escapeHtml(confirmText)}</button>
                </div>
            </div>
        `;

        document.body.appendChild(backdrop);
        document.body.classList.add('sa-modal-open');

        const card = backdrop.querySelector('.sa-modal-card');
        const btnClose = backdrop.querySelector('.sa-modal-close-btn');
        const btnCancel = backdrop.querySelector('.sa-modal-cancel-btn');
        const btnConfirm = backdrop.querySelector('.sa-modal-confirm-btn');

        // Fokus-Sicherheit: Bei Gefahr ('danger') zuerst den Abbrechen-Button fokussieren
        if (type === 'danger') {
            btnCancel.focus();
        } else {
            btnConfirm.focus();
        }

        function cleanup(result) {
            document.removeEventListener('keydown', handleKeyDown);
            backdrop.remove();
            if (!document.querySelector('.sa-modal-backdrop')) {
                document.body.classList.remove('sa-modal-open');
            }
            if (previousActive && typeof previousActive.focus === 'function') {
                previousActive.focus();
            }
            resolve(result);
        }

        function handleKeyDown(e) {
            if (e.key === 'Escape') {
                e.preventDefault();
                cleanup(false);
                return;
            }

            if (e.key === 'Tab') {
                const focusables = card.querySelectorAll('button:not([disabled])');
                if (focusables.length === 0) return;
                const first = focusables[0];
                const last = focusables[focusables.length - 1];

                if (e.shiftKey && document.activeElement === first) {
                    e.preventDefault();
                    last.focus();
                } else if (!e.shiftKey && document.activeElement === last) {
                    e.preventDefault();
                    first.focus();
                }
            }
        }

        document.addEventListener('keydown', handleKeyDown);

        btnConfirm.addEventListener('click', () => cleanup(true));
        btnCancel.addEventListener('click', () => cleanup(false));
        btnClose.addEventListener('click', () => cleanup(false));

        backdrop.addEventListener('click', (e) => {
            if (e.target === backdrop) {
                cleanup(false);
            }
        });
    });
}

/**
 * Modaler Hinweis- / Alert-Dialog
 * @param {string} message
 * @param {Object} options
 * @returns {Promise<void>}
 */
export function alert(message, options = {}) {
    return new Promise((resolve) => {
        const type = options.type || 'info';
        const title = options.title || t('modal.alert_title', {}, 'Hinweis');
        const badge = options.badge || '';
        const confirmText = options.confirmText || t('common.ok', {}, 'OK');
        const closeAria = t('modal.close_aria', {}, 'Schließen');
        const iconHtml = ICONS[type] || ICONS.info;
        const badgeClass = type === 'danger' ? 'badge-danger' : (type === 'warning' ? 'badge-warning' : 'badge-neutral');

        const previousActive = document.activeElement;

        const backdrop = document.createElement('div');
        backdrop.className = 'sa-modal-backdrop';
        backdrop.setAttribute('role', 'alertdialog');
        backdrop.setAttribute('aria-modal', 'true');
        backdrop.setAttribute('aria-labelledby', 'sa-modal-title');
        backdrop.setAttribute('aria-describedby', 'sa-modal-desc');

        backdrop.innerHTML = `
            <div class="sa-modal-card">
                <div class="sa-modal-header">
                    <div class="sa-modal-header-left">
                        <span class="sa-modal-icon">${iconHtml}</span>
                        <h3 id="sa-modal-title" class="sa-modal-title">${escapeHtml(title)}</h3>
                        ${badge ? `<span class="badge ${badgeClass} sa-modal-status-badge">${escapeHtml(badge)}</span>` : ''}
                    </div>
                    <button type="button" class="sa-modal-close-btn" aria-label="${escapeHtml(closeAria)}">${ICONS.close}</button>
                </div>
                <div class="sa-modal-body" id="sa-modal-desc">
                    ${escapeHtml(message).replace(/\n/g, '<br>')}
                </div>
                <div class="sa-modal-footer">
                    <button type="button" class="btn btn-primary btn-sm sa-modal-confirm-btn">${escapeHtml(confirmText)}</button>
                </div>
            </div>
        `;

        document.body.appendChild(backdrop);
        document.body.classList.add('sa-modal-open');

        const card = backdrop.querySelector('.sa-modal-card');
        const btnClose = backdrop.querySelector('.sa-modal-close-btn');
        const btnConfirm = backdrop.querySelector('.sa-modal-confirm-btn');

        btnConfirm.focus();

        function cleanup() {
            document.removeEventListener('keydown', handleKeyDown);
            backdrop.remove();
            if (!document.querySelector('.sa-modal-backdrop')) {
                document.body.classList.remove('sa-modal-open');
            }
            if (previousActive && typeof previousActive.focus === 'function') {
                previousActive.focus();
            }
            resolve();
        }

        function handleKeyDown(e) {
            if (e.key === 'Escape' || e.key === 'Enter') {
                e.preventDefault();
                cleanup();
                return;
            }

            if (e.key === 'Tab') {
                const focusables = card.querySelectorAll('button:not([disabled]), [href], [tabindex]:not([tabindex="-1"])');
                if (focusables.length === 0) return;
                const first = focusables[0];
                const last = focusables[focusables.length - 1];

                if (e.shiftKey && document.activeElement === first) {
                    e.preventDefault();
                    last.focus();
                } else if (!e.shiftKey && document.activeElement === last) {
                    e.preventDefault();
                    first.focus();
                }
            }
        }

        document.addEventListener('keydown', handleKeyDown);
        btnConfirm.addEventListener('click', cleanup);
        btnClose.addEventListener('click', cleanup);

        backdrop.addEventListener('click', (e) => {
            if (e.target === backdrop) {
                cleanup();
            }
        });
    });
}

/**
 * Modaler Prompt-Dialog zur Texteingabe
 * @param {string} message
 * @param {string} defaultValue
 * @param {Object} options
 * @returns {Promise<string|null>}
 */
export function prompt(message, defaultValue = '', options = {}) {
    return new Promise((resolve) => {
        const title = options.title || t('modal.prompt_title', {}, 'Eingabe erforderlich');
        const confirmText = options.confirmText || t('common.save', {}, 'Speichern');
        const cancelText = options.cancelText || t('common.cancel', {}, 'Abbrechen');
        const closeAria = t('modal.close_aria', {}, 'Schließen');
        const placeholder = options.placeholder || '';
        const required = !!options.required;

        const previousActive = document.activeElement;

        const backdrop = document.createElement('div');
        backdrop.className = 'sa-modal-backdrop';
        backdrop.setAttribute('role', 'dialog');
        backdrop.setAttribute('aria-modal', 'true');
        backdrop.setAttribute('aria-labelledby', 'sa-modal-title');

        backdrop.innerHTML = `
            <div class="sa-modal-card">
                <div class="sa-modal-header">
                    <div class="sa-modal-header-left">
                        <span class="sa-modal-icon">${ICONS.info}</span>
                        <h3 id="sa-modal-title" class="sa-modal-title">${escapeHtml(title)}</h3>
                    </div>
                    <button type="button" class="sa-modal-close-btn" aria-label="${escapeHtml(closeAria)}">${ICONS.close}</button>
                </div>
                <div class="sa-modal-body">
                    <p style="margin:0 0 0.5rem 0;">${escapeHtml(message)}</p>
                    <input type="text" class="form-control sa-modal-prompt-input" value="${escapeHtml(defaultValue)}" placeholder="${escapeHtml(placeholder)}" ${required ? 'required' : ''}>
                </div>
                <div class="sa-modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm sa-modal-cancel-btn">${escapeHtml(cancelText)}</button>
                    <button type="button" class="btn btn-primary btn-sm sa-modal-confirm-btn">${escapeHtml(confirmText)}</button>
                </div>
            </div>
        `;

        document.body.appendChild(backdrop);
        document.body.classList.add('sa-modal-open');

        const card = backdrop.querySelector('.sa-modal-card');
        const input = backdrop.querySelector('.sa-modal-prompt-input');
        const btnClose = backdrop.querySelector('.sa-modal-close-btn');
        const btnCancel = backdrop.querySelector('.sa-modal-cancel-btn');
        const btnConfirm = backdrop.querySelector('.sa-modal-confirm-btn');

        input.focus();
        input.select();

        function cleanup(result) {
            document.removeEventListener('keydown', handleKeyDown);
            backdrop.remove();
            if (!document.querySelector('.sa-modal-backdrop')) {
                document.body.classList.remove('sa-modal-open');
            }
            if (previousActive && typeof previousActive.focus === 'function') {
                previousActive.focus();
            }
            resolve(result);
        }

        function submitInput() {
            const val = input.value;
            if (required && !val.trim()) {
                input.focus();
                return;
            }
            cleanup(val);
        }

        function handleKeyDown(e) {
            if (e.key === 'Escape') {
                e.preventDefault();
                cleanup(null);
                return;
            }

            if (e.key === 'Enter') {
                e.preventDefault();
                submitInput();
                return;
            }

            if (e.key === 'Tab') {
                const focusables = card.querySelectorAll('input, button:not([disabled])');
                if (focusables.length === 0) return;
                const first = focusables[0];
                const last = focusables[focusables.length - 1];

                if (e.shiftKey && document.activeElement === first) {
                    e.preventDefault();
                    last.focus();
                } else if (!e.shiftKey && document.activeElement === last) {
                    e.preventDefault();
                    first.focus();
                }
            }
        }

        document.addEventListener('keydown', handleKeyDown);
        btnConfirm.addEventListener('click', submitInput);
        btnCancel.addEventListener('click', () => cleanup(null));
        btnClose.addEventListener('click', () => cleanup(null));

        backdrop.addEventListener('click', (e) => {
            if (e.target === backdrop) {
                cleanup(null);
            }
        });
    });
}

/**
 * Einheitliches Toast-Benachrichtigungssystem (Stack unten rechts, F-041 / F-111)
 *
 * Alle serverseitigen Session::flash()-Meldungen und clientseitigen JS-Toasts
 * laufen zentral über diesen Stack:
 * - Differenzierte Standard-Verweildauer (Erfolg 4,5 s, Info 5 s, Warnung 8 s, Fehler persistent)
 * - Hover- & Fokus-Pause inkl. synchronisiertem Fortschrittsbalken
 * - Max. 5 sichtbare Toasts, Duplikat-Schutz, „Alle schließen“-Aktion ab 3 Meldungen
 * - WCAG 2.1 AA (role="alert"/assertive für Fehler, role="status"/polite sonst; Escape schließt nicht)
 */
const TOAST_DEFAULT_DURATIONS = {
    success: 4500,
    info: 5000,
    warning: 8000,
    danger: 0,
};
const TOAST_MAX_VISIBLE = 5;
const TOAST_DISMISS_ALL_THRESHOLD = 3;
const TOAST_RESUME_MIN_MS = 1500;

let toastContainer = null;
let toastToolbar = null;
let toastList = null;
const activeToasts = [];

function normalizeToastType(rawType) {
    const normalized = String(rawType || 'info').trim().toLowerCase();
    if (normalized === 'error' || normalized === 'danger') return 'danger';
    if (normalized === 'success') return 'success';
    if (normalized === 'warning') return 'warning';
    return 'info';
}

function prefersReducedMotion() {
    return typeof window !== 'undefined'
        && typeof window.matchMedia === 'function'
        && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function updateToastToolbar() {
    if (!toastToolbar) return;
    const count = activeToasts.length;
    toastToolbar.classList.toggle('is-visible', count >= TOAST_DISMISS_ALL_THRESHOLD);
}

function ensureToastContainer() {
    if (!toastContainer || !document.body.contains(toastContainer)) {
        toastContainer = document.createElement('div');
        toastContainer.className = 'sa-toast-container';
        toastContainer.setAttribute('role', 'region');
        toastContainer.setAttribute('aria-label', t('modal.notifications_region', {}, 'Benachrichtigungen'));

        toastToolbar = document.createElement('div');
        toastToolbar.className = 'sa-toast-toolbar';

        const dismissAllBtn = document.createElement('button');
        dismissAllBtn.type = 'button';
        dismissAllBtn.className = 'sa-toast-dismiss-all';
        dismissAllBtn.innerHTML = `${ICONS.close}<span>${escapeHtml(t('modal.dismiss_all', {}, 'Alle schließen'))}</span>`;
        dismissAllBtn.addEventListener('click', () => dismissAllToasts());
        toastToolbar.appendChild(dismissAllBtn);

        toastList = document.createElement('div');
        toastList.className = 'sa-toast-list';

        toastContainer.appendChild(toastToolbar);
        toastContainer.appendChild(toastList);
        document.body.appendChild(toastContainer);
    }
    return { container: toastContainer, list: toastList };
}

export function dismissAllToasts() {
    const snapshot = activeToasts.slice();
    snapshot.forEach((entry) => entry.dismiss());
}

export function toast(message, options = {}) {
    const normalizedMessage = message === null || message === undefined ? '' : String(message).trim();
    if (normalizedMessage === '') {
        return { dismiss: () => {} };
    }

    const opts = typeof options === 'string' ? { type: options } : (options || {});
    const type = normalizeToastType(opts.type);
    const title = opts.title ? String(opts.title).trim() : '';
    const defaultDuration = TOAST_DEFAULT_DURATIONS[type] ?? TOAST_DEFAULT_DURATIONS.info;
    const duration = typeof opts.duration === 'number' && Number.isFinite(opts.duration) && opts.duration >= 0
        ? opts.duration
        : defaultDuration;
    const iconHtml = ICONS[type] || ICONS.info;
    const dedupeKey = `${type}::${title}::${normalizedMessage}`;

    const { list } = ensureToastContainer();

    // Duplikat-Schutz: Identische bereits offene Meldung auffrischen statt doppelt stapeln
    const existingIdx = activeToasts.findIndex((entry) => entry.key === dedupeKey && !entry.hiding);
    if (existingIdx !== -1) {
        const existing = activeToasts[existingIdx];
        activeToasts.splice(existingIdx, 1);
        activeToasts.push(existing);
        list.appendChild(existing.el);
        existing.refresh(duration);
        return { dismiss: existing.dismiss };
    }

    // Stack-Limit durchsetzen: Bevorzugt ältesten Auto-Dismiss-Toast verdrängen
    while (activeToasts.length >= TOAST_MAX_VISIBLE) {
        const evictTarget = activeToasts.find((entry) => entry.duration > 0) || activeToasts[0];
        if (!evictTarget) break;
        evictTarget.dismiss(true);
    }

    const isAssertive = type === 'danger';
    const toastEl = document.createElement('div');
    toastEl.className = `sa-toast sa-toast-${type}`;
    toastEl.setAttribute('role', isAssertive ? 'alert' : 'status');
    toastEl.setAttribute('aria-live', isAssertive ? 'assertive' : 'polite');
    toastEl.setAttribute('aria-atomic', 'true');

    toastEl.innerHTML = `
        <span class="sa-toast-icon" aria-hidden="true">${iconHtml}</span>
        <div class="sa-toast-content">
            ${title ? `<strong class="sa-toast-title">${escapeHtml(title)}</strong>` : ''}
            <span class="sa-toast-message">${escapeHtml(normalizedMessage)}</span>
        </div>
        <button type="button" class="sa-toast-close" aria-label="${escapeHtml(t('modal.close_aria', {}, 'Schließen'))}">${ICONS.close}</button>
        ${duration > 0 ? '<div class="sa-toast-progress" aria-hidden="true"><div class="sa-toast-progress-bar"></div></div>' : ''}
    `;

    list.appendChild(toastEl);

    const progressBar = toastEl.querySelector('.sa-toast-progress-bar');
    const reducedMotion = prefersReducedMotion();

    let timer = null;
    let progressAnim = null;
    let totalDuration = duration;
    let remainingMs = duration;
    let startedAt = 0;
    let isHovered = false;
    let isFocused = false;

    function stopProgressAnimation() {
        if (progressAnim) {
            try {
                progressAnim.cancel();
            } catch {
                // Ignorieren, falls Animation bereits beendet wurde
            }
            progressAnim = null;
        }
    }

    function startCountdown(ms, startScale = 1) {
        if (timer) {
            clearTimeout(timer);
            timer = null;
        }
        stopProgressAnimation();

        if (ms <= 0 || entry.hiding) {
            return;
        }

        remainingMs = ms;
        startedAt = Date.now();
        timer = setTimeout(() => dismiss(false), ms);

        if (progressBar && !reducedMotion && typeof progressBar.animate === 'function') {
            progressAnim = progressBar.animate(
                [
                    { transform: `scaleX(${Math.max(0, Math.min(1, startScale))})` },
                    { transform: 'scaleX(0)' },
                ],
                {
                    duration: ms,
                    easing: 'linear',
                    fill: 'forwards',
                }
            );
        }
    }

    function pauseCountdown() {
        if (totalDuration <= 0 || entry.hiding) return;
        if (timer) {
            clearTimeout(timer);
            timer = null;
            const elapsed = Date.now() - startedAt;
            remainingMs = Math.max(0, remainingMs - elapsed);
        }
        if (progressAnim && typeof progressAnim.pause === 'function') {
            try {
                progressAnim.pause();
            } catch {
                // Ignorieren
            }
        }
    }

    function resumeCountdown() {
        if (totalDuration <= 0 || entry.hiding || isHovered || isFocused) return;
        const nextMs = Math.max(TOAST_RESUME_MIN_MS, remainingMs);
        const startScale = totalDuration > 0 ? Math.min(1, remainingMs / totalDuration) : 1;
        startCountdown(nextMs, startScale);
    }

    function dismiss(immediate = false) {
        if (entry.hiding) return;
        entry.hiding = true;
        if (timer) {
            clearTimeout(timer);
            timer = null;
        }
        stopProgressAnimation();

        const idx = activeToasts.indexOf(entry);
        if (idx !== -1) {
            activeToasts.splice(idx, 1);
        }
        updateToastToolbar();

        if (immediate || reducedMotion) {
            toastEl.remove();
            return;
        }

        toastEl.classList.add('is-hiding');
        setTimeout(() => {
            toastEl.remove();
        }, 200);
    }

    function refresh(nextDuration) {
        if (typeof nextDuration === 'number' && nextDuration >= 0) {
            totalDuration = nextDuration;
            entry.duration = nextDuration;
        }
        if (!reducedMotion) {
            toastEl.classList.remove('is-pulsing');
            // Reflow erzwingen, damit die Puls-Animation sauber neu anläuft
            void toastEl.offsetWidth;
            toastEl.classList.add('is-pulsing');
        }
        if (totalDuration > 0 && !isHovered && !isFocused) {
            startCountdown(totalDuration, 1);
        }
    }

    const entry = {
        key: dedupeKey,
        el: toastEl,
        duration: totalDuration,
        hiding: false,
        dismiss,
        refresh,
    };

    activeToasts.push(entry);
    updateToastToolbar();

    if (totalDuration > 0) {
        startCountdown(totalDuration, 1);

        toastEl.addEventListener('mouseenter', () => {
            isHovered = true;
            pauseCountdown();
        });

        toastEl.addEventListener('mouseleave', () => {
            isHovered = false;
            resumeCountdown();
        });

        toastEl.addEventListener('focusin', () => {
            isFocused = true;
            pauseCountdown();
        });

        toastEl.addEventListener('focusout', (e) => {
            if (e.relatedTarget instanceof Node && toastEl.contains(e.relatedTarget)) {
                return;
            }
            isFocused = false;
            resumeCountdown();
        });
    }

    const closeBtn = toastEl.querySelector('.sa-toast-close');
    if (closeBtn) {
        closeBtn.addEventListener('click', () => dismiss(false));
    }

    return { dismiss: () => dismiss(false) };
}

toast.success = (msg, titleOrOpts) => {
    const opts = typeof titleOrOpts === 'object' && titleOrOpts !== null ? titleOrOpts : { title: titleOrOpts || '' };
    return toast(msg, { ...opts, type: 'success' });
};

toast.error = (msg, titleOrOpts) => {
    const opts = typeof titleOrOpts === 'object' && titleOrOpts !== null ? titleOrOpts : { title: titleOrOpts || '' };
    return toast(msg, { ...opts, type: 'danger' });
};

toast.warning = (msg, titleOrOpts) => {
    const opts = typeof titleOrOpts === 'object' && titleOrOpts !== null ? titleOrOpts : { title: titleOrOpts || '' };
    return toast(msg, { ...opts, type: 'warning' });
};

toast.info = (msg, titleOrOpts) => {
    const opts = typeof titleOrOpts === 'object' && titleOrOpts !== null ? titleOrOpts : { title: titleOrOpts || '' };
    return toast(msg, { ...opts, type: 'info' });
};

toast.dismissAll = dismissAllToasts;

/**
 * Übernimmt serverseitig vorgemerkte Session::flash()-Meldungen flackerfrei in den Toast-Stack (F-111).
 */
export function initServerFlashToasts() {
    const queues = document.querySelectorAll('[data-flash-toast-queue="true"]');
    queues.forEach((queue) => {
        const items = queue.querySelectorAll('[data-flash-toast="true"]');
        items.forEach((item) => {
            const type = item.getAttribute('data-flash-type') || 'info';
            const message = item.getAttribute('data-flash-message') || '';
            if (message.trim() !== '') {
                toast(message, { type });
            }
        });
        queue.remove();
    });
}

/**
 * Automatischer Declarative Interceptor für Formulare & Buttons mit `data-confirm`
 */
export function initModalInterception() {
    // 1. Formular-Submissions abfangen
    document.addEventListener('submit', async (e) => {
        const form = e.target;
        if (!form || !form.dataset) return;

        // Falls das Formular bereits bestätigt wurde, durchlassen
        if (form._saConfirmed) {
            delete form._saConfirmed;
            return;
        }

        const submitter = e.submitter || null;
        const confirmSource = (submitter && submitter.dataset && submitter.dataset.confirm)
            ? submitter
            : form;

        const confirmMsg = confirmSource.dataset.confirm;
        if (!confirmMsg) return;

        e.preventDefault();
        e.stopImmediatePropagation();

        const type = confirmSource.dataset.confirmType || 'danger';
        const title = confirmSource.dataset.confirmTitle || (type === 'danger'
            ? t('modal.confirm_delete_title', {}, 'Löschen bestätigen')
            : t('modal.confirm_action_title', {}, 'Aktion bestätigen'));
        const confirmText = confirmSource.dataset.confirmBtn || (type === 'danger'
            ? t('common.delete', {}, 'Löschen')
            : t('common.confirm', {}, 'Bestätigen'));
        const cancelText = confirmSource.dataset.confirmCancel || t('common.cancel', {}, 'Abbrechen');

        const ok = await confirm(confirmMsg, { type, title, confirmText, cancelText });
        if (ok) {
            form._saConfirmed = true;
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit(submitter || undefined);
            } else {
                const skipScroll = form.getAttribute('data-scroll-reset') === 'true'
                    || (submitter && submitter.getAttribute('data-scroll-reset') === 'true');
                if (!skipScroll && (form.getAttribute('target') || '').trim().toLowerCase() !== '_blank') {
                    preserveScroll();
                }
                if (submitter && submitter.name) {
                    const hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = submitter.name;
                    hidden.value = submitter.value;
                    form.appendChild(hidden);
                }
                form.submit();
            }
        }
    }, true);

    // 2. Klicks auf Links/Buttons mit data-confirm abfangen
    document.addEventListener('click', async (e) => {
        const trigger = e.target.closest('[data-confirm]');
        if (!trigger || trigger.tagName.toLowerCase() === 'form') return;

        // Wenn innerhalb eines Formulars als Submit-Button:
        // Das Form-Submit-Handling wertet e.submitter.dataset.confirm direkt aus.
        if (trigger.type === 'submit' && trigger.form) {
            return;
        }

        // Reine Links oder Buttons (z. B. <a href="..." data-confirm="...">)
        const confirmMsg = trigger.dataset.confirm;
        if (!confirmMsg) return;

        e.preventDefault();
        e.stopImmediatePropagation();

        const type = trigger.dataset.confirmType || 'danger';
        const title = trigger.dataset.confirmTitle || (type === 'danger'
            ? t('modal.confirm_delete_title', {}, 'Löschen bestätigen')
            : t('modal.confirm_action_title', {}, 'Aktion bestätigen'));
        const confirmText = trigger.dataset.confirmBtn || (type === 'danger'
            ? t('common.delete', {}, 'Löschen')
            : t('common.confirm', {}, 'Bestätigen'));
        const cancelText = trigger.dataset.confirmCancel || t('common.cancel', {}, 'Abbrechen');

        const ok = await confirm(confirmMsg, { type, title, confirmText, cancelText });
        if (ok) {
            if (trigger.tagName.toLowerCase() === 'a' && trigger.href) {
                if (
                    trigger.getAttribute('data-scroll-reset') !== 'true' &&
                    (trigger.getAttribute('target') || '').trim().toLowerCase() !== '_blank'
                ) {
                    preserveScroll();
                }
                window.location.href = trigger.href;
            } else {
                trigger.dispatchEvent(new CustomEvent('sa:confirmed', { bubbles: true }));
            }
        }
    }, true);
}

/**
 * Initialisiert serverseitig vorgemerkte Fehler-Modals (F-066) sowie deklarative Zurück-Buttons.
 */
export function initServerErrorModal() {
    const trigger = document.querySelector('[data-error-modal="true"]');
    if (trigger) {
        const code = (trigger.dataset.errorCode || '').trim();
        const title = (trigger.dataset.errorTitle || t('modal.error_default_title', {}, 'Fehler')).trim();
        const message = trigger.dataset.errorMessage || '';
        const severity = trigger.dataset.errorSeverity || 'danger';
        trigger.remove();

        if (message !== '') {
            alert(message, {
                type: severity,
                title,
                badge: code !== '' && code !== '0' ? `HTTP ${code}` : '',
                confirmText: t('modal.understood', {}, 'Verstanden')
            });
        }
    }

    document.addEventListener('click', (e) => {
        const backBtn = e.target.closest('[data-history-back="true"]');
        if (!backBtn) return;

        e.preventDefault();
        if (window.history.length > 1) {
            window.history.back();
        } else {
            window.location.href = '/';
        }
    });
}


