import { t } from './i18n.js';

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
 * Toast-Benachrichtigungssystem (Stack unten rechts)
 */
let toastContainer = null;

function ensureToastContainer() {
    if (!toastContainer || !document.body.contains(toastContainer)) {
        toastContainer = document.createElement('div');
        toastContainer.className = 'sa-toast-container';
        toastContainer.setAttribute('aria-live', 'polite');
        toastContainer.setAttribute('role', 'region');
        toastContainer.setAttribute('aria-label', t('modal.notifications_region', {}, 'Benachrichtigungen'));
        document.body.appendChild(toastContainer);
    }
    return toastContainer;
}

export function toast(message, options = {}) {
    const type = options.type || 'info';
    const title = options.title || '';
    const duration = options.duration !== undefined ? options.duration : 3500;
    const iconHtml = ICONS[type] || ICONS.info;

    const container = ensureToastContainer();

    const toastEl = document.createElement('div');
    toastEl.className = `sa-toast sa-toast-${type}`;

    toastEl.innerHTML = `
        <span class="sa-toast-icon">${iconHtml}</span>
        <div class="sa-toast-content">
            ${title ? `<strong class="sa-toast-title">${escapeHtml(title)}</strong>` : ''}
            <span class="sa-toast-message">${escapeHtml(message)}</span>
        </div>
        <button type="button" class="sa-toast-close" aria-label="${escapeHtml(t('modal.close_aria', {}, 'Schließen'))}">${ICONS.close}</button>
    `;

    container.appendChild(toastEl);

    let timer = null;

    function dismiss() {
        if (timer) clearTimeout(timer);
        toastEl.classList.add('is-hiding');
        setTimeout(() => {
            toastEl.remove();
        }, 200);
    }

    if (duration > 0) {
        timer = setTimeout(dismiss, duration);

        toastEl.addEventListener('mouseenter', () => {
            if (timer) clearTimeout(timer);
        });

        toastEl.addEventListener('mouseleave', () => {
            timer = setTimeout(dismiss, 1500);
        });
    }

    const closeBtn = toastEl.querySelector('.sa-toast-close');
    closeBtn.addEventListener('click', dismiss);

    return { dismiss };
}

toast.success = (msg, titleOrOpts) => {
    const opts = typeof titleOrOpts === 'object' ? titleOrOpts : { title: titleOrOpts || '' };
    return toast(msg, { ...opts, type: 'success' });
};

toast.error = (msg, titleOrOpts) => {
    const opts = typeof titleOrOpts === 'object' ? titleOrOpts : { title: titleOrOpts || '' };
    return toast(msg, { ...opts, type: 'danger' });
};

toast.warning = (msg, titleOrOpts) => {
    const opts = typeof titleOrOpts === 'object' ? titleOrOpts : { title: titleOrOpts || '' };
    return toast(msg, { ...opts, type: 'warning' });
};

toast.info = (msg, titleOrOpts) => {
    const opts = typeof titleOrOpts === 'object' ? titleOrOpts : { title: titleOrOpts || '' };
    return toast(msg, { ...opts, type: 'info' });
};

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


