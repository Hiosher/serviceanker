/**
 * Ticket-Aktionen & Ergonomie (F-023, F-026)
 * Steuerung der fixen Aktions-Fußzeile, Drawers für Folgeangaben & Zuweisung-Shortcuts
 * sowie einklappbare Verlaufseinträge (Collapsible Comment Stream).
 */
import { t } from './i18n.js';

export function initCommentCollapsibles() {
    const stream = document.getElementById('ticket-comment-stream');
    if (!stream) {
        return;
    }

    const comments = Array.from(stream.querySelectorAll('details.comment-collapsible'));
    if (comments.length === 0) {
        return;
    }

    const btnToggleAll = document.getElementById('btn-toggle-all-comments');
    const textToggleAll = document.getElementById('toggle-all-comments-text');
    const iconToggleAll = document.getElementById('toggle-all-comments-icon');

    function areAllExpanded() {
        return comments.every(c => c.open);
    }

    function updateToggleAllButton() {
        if (!btnToggleAll || !textToggleAll) return;
        const allOpen = areAllExpanded();
        textToggleAll.textContent = allOpen
            ? t('tickets.collapse_all', {}, 'Alle einklappen')
            : t('tickets.expand_all', {}, 'Alle aufklappen');
        if (iconToggleAll) {
            iconToggleAll.innerHTML = allOpen
                ? '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="icon" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:12px;height:12px;"><polyline points="18 15 12 9 6 15"/></svg>'
                : '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="icon" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:12px;height:12px;"><polyline points="6 9 12 15 18 9"/></svg>';
        }
    }

    window.toggleAllTicketComments = function() {
        const targetState = !areAllExpanded();
        comments.forEach(c => {
            c.open = targetState;
        });
        updateToggleAllButton();
    };

    if (btnToggleAll) {
        btnToggleAll.addEventListener('click', () => {
            window.toggleAllTicketComments();
        });
    }

    comments.forEach(c => {
        c.addEventListener('toggle', () => {
            updateToggleAllButton();
        });
    });

    if (window.location.hash) {
        try {
            const targetComment = document.querySelector(window.location.hash);
            if (targetComment && targetComment.tagName === 'DETAILS') {
                targetComment.open = true;
                targetComment.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        } catch (_) {
            // Ungültiger Hash-Selektor ignoriert
        }
    }

    updateToggleAllButton();
}

export function initTicketActions() {
    initCommentCollapsibles();

    const wrap = document.getElementById('ticket-action-bar-wrap');
    if (!wrap) {
        return;
    }

    const drawer = document.getElementById('ticket-action-drawer');
    const panelStatus = document.getElementById('drawer-panel-status');
    const panelTransfer = document.getElementById('drawer-panel-transfer');

    const btnToggleStatus = document.getElementById('btn-toggle-status-details');
    const btnToggleTransfer = document.getElementById('btn-toggle-transfer-sc');

    const btnCloseStatus = document.getElementById('btn-close-status-drawer');
    const btnCancelStatus = document.getElementById('btn-cancel-status-drawer');
    const btnCloseTransfer = document.getElementById('btn-close-transfer-drawer');
    const btnCancelTransfer = document.getElementById('btn-cancel-transfer-drawer');

    const formStatus = document.getElementById('form-sticky-status');
    const statusSelect = document.getElementById('next-status');
    const resolutionInput = document.getElementById('resolution_summary');
    const commentInput = document.getElementById('status_comment');
    const resAsterisk = document.getElementById('resolution-required-asterisk');
    const commAsterisk = document.getElementById('comment-required-asterisk');

    const btnAssignToMe = document.getElementById('btn-assign-to-me');
    const assignSelect = document.getElementById('assigned_agent_id');
    const formAssign = document.getElementById('form-sticky-assign');

    function openPanel(panel) {
        if (!drawer) return;
        drawer.classList.add('is-open');
        if (panel === 'status') {
            if (panelStatus) panelStatus.style.display = 'block';
            if (panelTransfer) panelTransfer.style.display = 'none';
        } else if (panel === 'transfer') {
            if (panelTransfer) panelTransfer.style.display = 'block';
            if (panelStatus) panelStatus.style.display = 'none';
        }
    }

    function closeDrawer() {
        if (!drawer) return;
        drawer.classList.remove('is-open');
        if (panelStatus) panelStatus.style.display = 'none';
        if (panelTransfer) panelTransfer.style.display = 'none';
    }

    // 1. Drawer Toggles
    if (btnToggleStatus) {
        btnToggleStatus.addEventListener('click', () => {
            const isStatusOpen = drawer && drawer.classList.contains('is-open') && panelStatus && panelStatus.style.display !== 'none';
            if (isStatusOpen) {
                closeDrawer();
            } else {
                openPanel('status');
                if (resolutionInput && resolutionInput.required) {
                    resolutionInput.focus();
                } else if (commentInput) {
                    commentInput.focus();
                }
            }
        });
    }

    if (btnToggleTransfer) {
        btnToggleTransfer.addEventListener('click', () => {
            const isTransferOpen = drawer && drawer.classList.contains('is-open') && panelTransfer && panelTransfer.style.display !== 'none';
            if (isTransferOpen) {
                closeDrawer();
            } else {
                openPanel('transfer');
                const targetSc = document.getElementById('target_service_center_id');
                if (targetSc) targetSc.focus();
            }
        });
    }

    [btnCloseStatus, btnCancelStatus, btnCloseTransfer, btnCancelTransfer].forEach((btn) => {
        if (btn) {
            btn.addEventListener('click', closeDrawer);
        }
    });

    // 2. Status Select Automatik
    function checkStatusRequirements(autoOpen = true) {
        if (!statusSelect) return;
        const opt = statusSelect.options[statusSelect.selectedIndex];
        if (!opt) return;

        const reqResolution = opt.dataset.requiresResolution === '1';
        const reqComment = opt.dataset.requiresComment === '1';

        if (resAsterisk) resAsterisk.style.display = reqResolution ? 'inline' : 'none';
        if (commAsterisk) commAsterisk.style.display = reqComment ? 'inline' : 'none';

        if (reqResolution || reqComment) {
            if (autoOpen) {
                openPanel('status');
                if (reqResolution && resolutionInput && !resolutionInput.value.trim()) {
                    resolutionInput.focus();
                } else if (reqComment && commentInput && !commentInput.value.trim()) {
                    commentInput.focus();
                }
            }
        }
    }

    if (statusSelect) {
        statusSelect.addEventListener('change', () => checkStatusRequirements(true));
        // Initiale Prüfung ohne direktes Aufdrängen beim Seitenladen
        checkStatusRequirements(false);
    }

    // 3. Validierung beim Absenden des Statusformulars
    if (formStatus) {
        formStatus.addEventListener('submit', (e) => {
            if (!statusSelect) return;
            const opt = statusSelect.options[statusSelect.selectedIndex];
            if (!opt) return;

            const reqResolution = opt.dataset.requiresResolution === '1';
            const reqComment = opt.dataset.requiresComment === '1';

            if (reqResolution && resolutionInput && !resolutionInput.value.trim()) {
                e.preventDefault();
                openPanel('status');
                resolutionInput.focus();
                return;
            }

            if (reqComment && commentInput && !commentInput.value.trim()) {
                e.preventDefault();
                openPanel('status');
                commentInput.focus();
                return;
            }
        });
    }

    // 4. "Mir zuweisen" Shortcut
    if (btnAssignToMe && assignSelect && formAssign) {
        btnAssignToMe.addEventListener('click', () => {
            const myUserId = btnAssignToMe.dataset.userId;
            if (myUserId) {
                assignSelect.value = myUserId;
                formAssign.submit();
            }
        });
    }
}
