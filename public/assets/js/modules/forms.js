import { t } from './i18n.js';
import { preserveScroll } from './scroll_preservation.js';

/**
 * Stellt sicher, dass Pflichtfeld-Sternchen in allen <label>-Elementen
 * der Anwendung einheitlich rot (--danger) gerendert werden.
 */
export function initRequiredLabels() {
    const walker = document.createTreeWalker(
        document.body,
        NodeFilter.SHOW_TEXT,
        {
            acceptNode(node) {
                if (
                    node.parentElement &&
                    node.parentElement.closest('label') &&
                    node.nodeValue &&
                    node.nodeValue.includes('*')
                ) {
                    if (
                        node.parentElement.classList.contains('text-danger') ||
                        node.parentElement.classList.contains('required-star')
                    ) {
                        return NodeFilter.FILTER_REJECT;
                    }
                    return NodeFilter.FILTER_ACCEPT;
                }
                return NodeFilter.FILTER_SKIP;
            },
        }
    );

    const nodesToReplace = [];
    while (walker.nextNode()) {
        nodesToReplace.push(walker.currentNode);
    }

    nodesToReplace.forEach((node) => {
        const parts = node.nodeValue.split('*');
        const fragment = document.createDocumentFragment();
        parts.forEach((part, index) => {
            if (part) {
                fragment.appendChild(document.createTextNode(part));
            }
            if (index < parts.length - 1) {
                const star = document.createElement('span');
                star.className = 'text-danger required-star';
                star.setAttribute('aria-hidden', 'true');
                star.textContent = '*';
                fragment.appendChild(star);
            }
        });
        if (node.parentNode) {
            node.parentNode.replaceChild(fragment, node);
        }
    });
}

/**
 * Validiert eine interne Same-Origin-Ziel-URL und rekonstruiert Pfad, Query und Hash
 * ausschließlich aus URI-kodierten Einzelbestandteilen mit sicherem führendem Slash.
 * Verhindert DOM-XSS (javascript:/data:-Schemas) sowie Open-Redirects (//host).
 *
 * @param {string | null | undefined} rawUrl
 * @returns {string | null}
 */
export function buildSafeInternalUrl(rawUrl) {
    if (typeof rawUrl !== 'string') {
        return null;
    }
    const trimmed = rawUrl.trim();
    if (
        trimmed === '' ||
        !trimmed.startsWith('/') ||
        trimmed.startsWith('//') ||
        trimmed.startsWith('/\\') ||
        /[\u0000-\u001F\u007F]/.test(trimmed)
    ) {
        return null;
    }

    let parsed;
    try {
        parsed = new URL(trimmed, window.location.origin);
    } catch {
        return null;
    }

    if (
        parsed.origin !== window.location.origin ||
        (parsed.protocol !== 'http:' && parsed.protocol !== 'https:')
    ) {
        return null;
    }

    const decodeSafe = (value) => {
        try {
            return decodeURIComponent(value);
        } catch {
            return value;
        }
    };

    const encodedSegments = [];
    for (const segment of parsed.pathname.split('/')) {
        if (segment !== '') {
            encodedSegments.push(encodeURIComponent(decodeSafe(segment)));
        }
    }

    const hasTrailingSlash = parsed.pathname.length > 1 && parsed.pathname.endsWith('/');
    const safePath = '/' + encodedSegments.join('/') + (hasTrailingSlash ? '/' : '');

    const encodedQueryParts = [];
    parsed.searchParams.forEach((value, key) => {
        encodedQueryParts.push(encodeURIComponent(key) + '=' + encodeURIComponent(value));
    });
    const safeQuery = encodedQueryParts.length > 0 ? '?' + encodedQueryParts.join('&') : '';

    const safeHash = parsed.hash ? '#' + encodeURIComponent(decodeSafe(parsed.hash.slice(1))) : '';

    return safePath + safeQuery + safeHash;
}

/**
 * Deklarative Standard-Interaktionen ohne Inline-JavaScript:
 * - [data-dismiss-alert]: Schließt umgebendes .alert-Element
 * - [data-modal-open="id"]: Öffnet ein modales Overlay (#id)
 * - [data-modal-close="id"]: Schließt ein modales Overlay (#id oder nächstes .modal)
 * - [data-modal-auto-open="true"]: Öffnet ein modales Overlay beim Laden der Seite (z. B. Edit-Modus)
 * - [data-modal-close-url]: Navigiert beim Schließen zu dieser URL (z. B. zum Zurücksetzen von ?edit=)
 * - [data-print-page]: Öffnet den nativen Druckdialog
 */
export function initDeclarativeUiActions() {
    const modalReturnFocus = new WeakMap();
    const FOCUSABLE_SELECTOR = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

    const getOpenDeclarativeModals = () => {
        return Array.from(document.querySelectorAll('.modal, [data-modal-overlay]')).filter(
            (el) => el instanceof HTMLElement && el.style.display !== 'none' && el.style.display !== ''
        );
    };

    const closeModalElement = (modalEl) => {
        if (!(modalEl instanceof HTMLElement)) {
            return;
        }
        const closeUrl = modalEl.getAttribute('data-modal-close-url');
        if (closeUrl) {
            const safeCloseUrl = buildSafeInternalUrl(closeUrl);
            if (safeCloseUrl) {
                if (modalEl.getAttribute('data-scroll-reset') !== 'true') {
                    preserveScroll();
                }
                window.location.assign(safeCloseUrl);
                return;
            }
        }
        modalEl.style.display = 'none';
        const prev = modalReturnFocus.get(modalEl);
        if (prev instanceof HTMLElement && document.contains(prev)) {
            prev.focus();
        }
    };

    const openModalElement = (modalEl, triggerEl = null) => {
        if (!(modalEl instanceof HTMLElement)) {
            return;
        }
        if (triggerEl instanceof HTMLElement) {
            modalReturnFocus.set(modalEl, triggerEl);
        } else if (document.activeElement instanceof HTMLElement) {
            modalReturnFocus.set(modalEl, document.activeElement);
        }
        modalEl.style.display = modalEl.getAttribute('data-modal-display') || 'flex';
        const firstFocus = modalEl.querySelector('input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), button:not([disabled])');
        if (firstFocus instanceof HTMLElement) {
            firstFocus.focus();
        }
    };

    document.querySelectorAll('[data-modal-auto-open="true"]').forEach((modalEl) => {
        openModalElement(modalEl);
    });

    document.addEventListener('click', (event) => {
        const dismissBtn = event.target.closest('[data-dismiss-alert]');
        if (dismissBtn) {
            event.preventDefault();
            const alertEl = dismissBtn.closest('.alert');
            if (alertEl) {
                alertEl.remove();
            }
            return;
        }

        const openModalBtn = event.target.closest('[data-modal-open]');
        if (openModalBtn) {
            event.preventDefault();
            const targetId = openModalBtn.getAttribute('data-modal-open');
            const modalEl = targetId ? document.getElementById(targetId) : null;
            if (modalEl) {
                openModalElement(modalEl, openModalBtn);
            }
            return;
        }

        const closeModalBtn = event.target.closest('[data-modal-close]');
        if (closeModalBtn) {
            event.preventDefault();
            const targetId = closeModalBtn.getAttribute('data-modal-close');
            const modalEl = targetId
                ? document.getElementById(targetId)
                : closeModalBtn.closest('.modal, [data-modal-overlay]');
            if (modalEl) {
                closeModalElement(modalEl);
            }
            return;
        }

        if (event.target instanceof HTMLElement && event.target.matches('.app-modal-overlay[data-modal-overlay]')) {
            closeModalElement(event.target);
            return;
        }

        const printBtn = event.target.closest('[data-print-page]');
        if (printBtn) {
            event.preventDefault();
            window.print();
            return;
        }

        const reloadBtn = event.target.closest('[data-reload-page]');
        if (reloadBtn) {
            event.preventDefault();
            if (reloadBtn.getAttribute('data-scroll-reset') !== 'true') {
                preserveScroll();
            }
            window.location.reload();
            return;
        }

        const toggleBtn = event.target.closest('[data-toggle-target]');
        if (toggleBtn) {
            event.preventDefault();
            const targetId = toggleBtn.getAttribute('data-toggle-target');
            const targetEl = targetId ? document.getElementById(targetId) : null;
            if (targetEl) {
                const openDisplay = toggleBtn.getAttribute('data-toggle-display') || 'block';
                const isHidden = targetEl.style.display === 'none' || getComputedStyle(targetEl).display === 'none';
                targetEl.style.display = isHidden ? openDisplay : 'none';
            }
            return;
        }

        const hideBtn = event.target.closest('[data-hide-target]');
        if (hideBtn) {
            event.preventDefault();
            const targetId = hideBtn.getAttribute('data-hide-target');
            const targetEl = targetId ? document.getElementById(targetId) : null;
            if (targetEl) {
                targetEl.style.display = 'none';
            }
            return;
        }

        const scrollBtn = event.target.closest('[data-scroll-to]');
        if (scrollBtn) {
            event.preventDefault();
            const targetId = scrollBtn.getAttribute('data-scroll-to');
            const targetEl = targetId ? document.getElementById(targetId) : null;
            if (targetEl) {
                targetEl.scrollIntoView({ behavior: 'smooth' });
            }
            return;
        }

        const stopPropEl = event.target.closest('[data-stop-propagation]');
        if (stopPropEl) {
            event.stopPropagation();
        }

        const copyBtn = event.target.closest('[data-copy-text], [data-copy-target]');
        if (copyBtn) {
            event.preventDefault();
            let textToCopy = copyBtn.getAttribute('data-copy-text') || '';
            const targetId = copyBtn.getAttribute('data-copy-target');
            if (!textToCopy && targetId) {
                const targetEl = document.getElementById(targetId);
                if (targetEl) {
                    textToCopy = 'value' in targetEl ? targetEl.value : (targetEl.textContent || '').trim();
                }
            }
            if (textToCopy && navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                navigator.clipboard.writeText(textToCopy).then(() => {
                    if (window.ServiceAnker && window.ServiceAnker.toast) {
                        window.ServiceAnker.toast.success(t('common.copied', {}, 'In die Zwischenablage kopiert.'));
                    }
                });
            }
            return;
        }
    });

    document.addEventListener('change', (event) => {
        const autoSubmitEl = event.target.closest('[data-submit-on-change]');
        if (autoSubmitEl && autoSubmitEl.form) {
            autoSubmitEl.form.submit();
        }
    });

    document.addEventListener('submit', (event) => {
        const submitter = event.submitter;
        if (!(submitter instanceof HTMLElement)) {
            return;
        }
        const commentFieldId = submitter.getAttribute('data-require-comment');
        if (commentFieldId) {
            const field = document.getElementById(commentFieldId);
            if (field && 'value' in field && String(field.value || '').trim() === '') {
                event.preventDefault();
                field.focus();
                const msg = submitter.getAttribute('data-require-comment-msg')
                    || t('common.comment_required', {}, 'Bitte gib eine Begründung ein.');
                if (window.ServiceAnker && window.ServiceAnker.toast) {
                    window.ServiceAnker.toast.warning(msg);
                }
                return;
            }
        }

        if (!event.defaultPrevented && submitter.getAttribute('data-submit-loading') === 'true') {
            if (submitter.getAttribute('data-submitting') === 'true') {
                event.preventDefault();
                return;
            }
            submitter.setAttribute('data-submitting', 'true');
            const loadingLabel = submitter.getAttribute('data-loading-label');
            window.setTimeout(() => {
                if (submitter instanceof HTMLButtonElement || submitter instanceof HTMLInputElement) {
                    submitter.disabled = true;
                }
                submitter.setAttribute('aria-busy', 'true');
                if (loadingLabel) {
                    submitter.textContent = loadingLabel;
                }
            }, 0);
        }
    });

    document.addEventListener('keydown', (event) => {
        const openModals = getOpenDeclarativeModals();
        if (openModals.length === 0) {
            return;
        }
        const topModal = openModals[openModals.length - 1];

        if (event.key === 'Escape') {
            event.preventDefault();
            closeModalElement(topModal);
            return;
        }

        if (event.key === 'Tab') {
            const focusables = Array.from(topModal.querySelectorAll(FOCUSABLE_SELECTOR)).filter(
                (el) => el instanceof HTMLElement && el.offsetParent !== null
            );
            if (focusables.length === 0) {
                return;
            }
            const first = focusables[0];
            const last = focusables[focusables.length - 1];
            if (event.shiftKey && (document.activeElement === first || !topModal.contains(document.activeElement))) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && (document.activeElement === last || !topModal.contains(document.activeElement))) {
                event.preventDefault();
                first.focus();
            }
        }
    });
}
