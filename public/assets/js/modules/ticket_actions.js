/**
 * Ticket-Aktionen & Ergonomie (F-023)
 * Steuerung der fixen Aktions-Fußzeile, Drawers für Folgeangaben & Zuweisung-Shortcuts
 */

export function initTicketActions() {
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
