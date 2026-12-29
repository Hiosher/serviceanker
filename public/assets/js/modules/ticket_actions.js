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
    const panels = {
        status: document.getElementById('drawer-panel-status'),
        follow_up: document.getElementById('drawer-panel-follow-up'),
        assign: document.getElementById('drawer-panel-assign'),
        collaborate: document.getElementById('drawer-panel-collaborate'),
        approval: document.getElementById('drawer-panel-approval'),
        transfer: document.getElementById('drawer-panel-transfer'),
        reclassify: document.getElementById('drawer-panel-reclassify'),
        macro: document.getElementById('drawer-panel-macro'),
    };
    const toggles = {
        status: document.getElementById('btn-toggle-status-details'),
        follow_up: document.getElementById('btn-toggle-follow-up-drawer'),
        assign: document.getElementById('btn-toggle-assign-drawer'),
        collaborate: document.getElementById('btn-toggle-collaborate-drawer'),
        approval: document.getElementById('btn-toggle-approval-drawer'),
        transfer: document.getElementById('btn-toggle-transfer-sc'),
        macro: document.getElementById('btn-toggle-macro-drawer'),
    };

    const formStatus = document.getElementById('form-sticky-status');
    const statusSelect = document.getElementById('next-status');
    const resolutionInput = document.getElementById('resolution_summary');
    const commentInput = document.getElementById('status_comment');
    const resAsterisk = document.getElementById('resolution-required-asterisk');
    const commAsterisk = document.getElementById('comment-required-asterisk');

    const btnAssignToMe = document.getElementById('btn-assign-to-me');
    const assignSelect = document.getElementById('assigned_agent_id');
    const formAssign = document.getElementById('form-sticky-assign');

    let activePanel = null;

    function focusPanelField(panelKey) {
        if (panelKey === 'status') {
            if (resolutionInput && resolutionInput.required) {
                resolutionInput.focus();
            } else if (commentInput) {
                commentInput.focus();
            }
            return;
        }
        const panelEl = panels[panelKey];
        if (!panelEl) return;
        const focusable = panelEl.querySelector('.searchable-select-control, input:not([type="hidden"]), select:not([data-searchable-initialized]), textarea');
        if (focusable) {
            focusable.focus();
        }
    }

    function openPanel(panelKey) {
        if (!drawer || !panels[panelKey]) return;
        drawer.classList.add('is-open');
        activePanel = panelKey;

        Object.entries(panels).forEach(([key, panelEl]) => {
            if (!panelEl) return;
            const isTarget = key === panelKey;
            if (panelEl.dataset.useHiddenClass === '1') {
                panelEl.classList.toggle('is-hidden', !isTarget);
            } else {
                panelEl.style.display = isTarget ? 'block' : 'none';
            }
        });

        Object.entries(toggles).forEach(([key, toggleEl]) => {
            if (toggleEl) {
                const isActive = key === panelKey;
                toggleEl.classList.toggle('is-active', isActive);
                toggleEl.setAttribute('aria-expanded', isActive ? 'true' : 'false');
            }
        });
    }

    function closeDrawer() {
        if (!drawer) return;
        drawer.classList.remove('is-open');
        activePanel = null;

        Object.values(panels).forEach((panelEl) => {
            if (!panelEl) return;
            if (panelEl.dataset.useHiddenClass === '1') {
                panelEl.classList.add('is-hidden');
            } else {
                panelEl.style.display = 'none';
            }
        });

        Object.values(toggles).forEach((toggleEl) => {
            if (toggleEl) {
                toggleEl.classList.remove('is-active');
                toggleEl.setAttribute('aria-expanded', 'false');
            }
        });
    }

    // 1. Drawer Toggles (gegenseitiges Umschalten, Escape schließt aktives Panel)
    Object.entries(toggles).forEach(([panelKey, toggleEl]) => {
        if (!toggleEl) return;
        toggleEl.addEventListener('click', () => {
            if (activePanel === panelKey) {
                closeDrawer();
            } else {
                openPanel(panelKey);
                focusPanelField(panelKey);
            }
        });
    });

    wrap.querySelectorAll('[data-close-ticket-drawer="true"]').forEach((btn) => {
        btn.addEventListener('click', closeDrawer);
    });

    // Externe Auslöser (z. B. "+" Buttons in der Seitenleiste oder Genehmigungs-Karte)
    document.querySelectorAll('[data-open-ticket-drawer]').forEach((trigger) => {
        trigger.addEventListener('click', () => {
            const panelKey = trigger.getAttribute('data-open-ticket-drawer');
            if (!panelKey || !panels[panelKey]) {
                return;
            }
            openPanel(panelKey);
            focusPanelField(panelKey);
        });
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && activePanel !== null) {
            closeDrawer();
        }
    });

    const statusFollowUpBox = document.getElementById('status-drawer-follow-up-box');
    const statusFollowUpDueInput = document.getElementById('status_follow_up_due_at');
    const statusFollowUpStar = document.getElementById('status-follow-up-required-star');

    // 1-Klick-Schnellwahl-Presets für Wiedervorlagen (Drawer, Statuswechsel & E-Mail-Formular, F-122)
    document.querySelectorAll('[data-follow-up-preset-target]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-follow-up-preset-target');
            const presetVal = btn.getAttribute('data-follow-up-preset-value') || '';
            const targetInput = targetId ? document.getElementById(targetId) : null;
            if (targetInput instanceof HTMLInputElement) {
                targetInput.value = presetVal;
                targetInput.dispatchEvent(new Event('input', { bubbles: true }));
                targetInput.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });
    });

    // Pflicht-Anzeige im E-Mail-Formular bei Übergang auf Warten + aktivem mandatory_on_pending
    const emailTransitionSelect = document.getElementById('email-transition-status');
    const emailFollowUpBox = document.getElementById('email-follow-up-box');
    const emailFollowUpInput = document.getElementById('email-follow-up-due-at');
    const emailFollowUpStar = document.getElementById('email-follow-up-required-star');
    function syncEmailFollowUpRequirement() {
        if (!emailTransitionSelect || !emailFollowUpBox || !emailFollowUpInput) return;
        const val = emailTransitionSelect.value;
        const isPending = val === 'pending_customer' || val === 'pending_vendor';
        const mandatory = emailFollowUpBox.dataset.mandatoryOnPending === '1';
        const hasScheduled = emailFollowUpBox.dataset.hasScheduled === '1';
        const req = isPending && mandatory && !hasScheduled;
        emailFollowUpInput.required = req;
        emailFollowUpBox.classList.toggle('is-mandatory', req);
        if (emailFollowUpStar) {
            emailFollowUpStar.classList.toggle('is-hidden', !req);
        }
    }
    if (emailTransitionSelect) {
        emailTransitionSelect.addEventListener('change', syncEmailFollowUpRequirement);
        syncEmailFollowUpRequirement();
    }

    // 2. Status Select Automatik
    function checkStatusRequirements(autoOpen = true) {
        if (!statusSelect) return;
        const opt = statusSelect.options[statusSelect.selectedIndex];
        if (!opt) return;

        const reqResolution = opt.dataset.requiresResolution === '1';
        const reqComment = opt.dataset.requiresComment === '1';
        const pausesSla = opt.dataset.pausesSla === '1';

        if (resAsterisk) resAsterisk.style.display = reqResolution ? 'inline' : 'none';
        if (commAsterisk) commAsterisk.style.display = reqComment ? 'inline' : 'none';

        let reqFollowUp = false;
        if (statusFollowUpBox) {
            statusFollowUpBox.classList.toggle('is-hidden', !pausesSla);
            const mandatory = statusFollowUpBox.dataset.mandatoryOnPending === '1';
            const hasScheduled = statusFollowUpBox.dataset.hasScheduled === '1';
            reqFollowUp = pausesSla && mandatory && !hasScheduled;
            statusFollowUpBox.classList.toggle('is-mandatory', reqFollowUp);
            if (statusFollowUpStar) {
                statusFollowUpStar.classList.toggle('is-hidden', !reqFollowUp);
            }
            if (statusFollowUpDueInput instanceof HTMLInputElement) {
                statusFollowUpDueInput.required = reqFollowUp;
            }
        }

        if (reqResolution || reqComment || reqFollowUp) {
            if (autoOpen) {
                openPanel('status');
                if (reqResolution && resolutionInput && !resolutionInput.value.trim()) {
                    resolutionInput.focus();
                } else if (reqComment && commentInput && !commentInput.value.trim()) {
                    commentInput.focus();
                } else if (reqFollowUp && statusFollowUpDueInput && !statusFollowUpDueInput.value.trim()) {
                    statusFollowUpDueInput.focus();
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
            const pausesSla = opt.dataset.pausesSla === '1';
            const reqFollowUp = Boolean(
                pausesSla
                && statusFollowUpBox
                && statusFollowUpBox.dataset.mandatoryOnPending === '1'
                && statusFollowUpBox.dataset.hasScheduled !== '1'
            );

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

            if (reqFollowUp && statusFollowUpDueInput instanceof HTMLInputElement && !statusFollowUpDueInput.value.trim()) {
                e.preventDefault();
                openPanel('status');
                statusFollowUpDueInput.focus();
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
