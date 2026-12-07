/**
 * Admin-Modul für Teilpaket 6B-1:
 * - Service-Center & Gruppen-Dialoge (views/admin/service_centers/index.php)
 * - Systemstatus-Meldungen & Überwachte Dienste (views/admin/services/index.php)
 * - Ticket-Routing & Dispatching-Regeln (views/admin/routing_rules.php)
 * - Fristenprofile (SLA) & Feiertagskalender (views/admin/sla_profiles.php)
 */
import { t } from './i18n.js';

const REMOVE_ICON_SVG =
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="icon icon-x" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>';

let globalListenersBound = false;

function syncSelectElement(selectEl) {
    if (selectEl instanceof HTMLSelectElement) {
        selectEl.dispatchEvent(new Event('change', { bubbles: true }));
    }
}

function syncFormSelects(formEl) {
    if (!(formEl instanceof HTMLFormElement)) {
        return;
    }
    formEl.querySelectorAll('select').forEach((sel) => {
        syncSelectElement(sel);
    });
}

function openNativeDialog(dialogId) {
    const dialog = dialogId ? document.getElementById(dialogId) : null;
    if (!(dialog instanceof HTMLElement)) {
        return;
    }
    if (typeof dialog.showModal === 'function') {
        if (!dialog.open) {
            dialog.showModal();
        }
    } else {
        dialog.setAttribute('open', '');
    }
}

function closeNativeDialog(dialogId) {
    const dialog = dialogId ? document.getElementById(dialogId) : null;
    if (!(dialog instanceof HTMLElement)) {
        return;
    }
    if (typeof dialog.close === 'function') {
        if (dialog.open) {
            dialog.close();
        }
    } else {
        dialog.removeAttribute('open');
    }
}

function openOverlayModal(modalEl, focusTargetId = '') {
    if (!(modalEl instanceof HTMLElement)) {
        return;
    }
    modalEl.classList.remove('d-none');
    if (focusTargetId) {
        const focusEl = document.getElementById(focusTargetId);
        if (focusEl instanceof HTMLElement) {
            focusEl.focus();
        }
    }
}

function closeOverlayModal(modalEl) {
    if (modalEl instanceof HTMLElement) {
        modalEl.classList.add('d-none');
    }
}

function initServiceCenterDialogs() {
    document.querySelectorAll('dialog[data-sc-dialog]').forEach((dialog) => {
        if (dialog.dataset.scBackdropBound === 'true') {
            return;
        }
        dialog.dataset.scBackdropBound = 'true';

        dialog.addEventListener('click', (event) => {
            if (event.target !== dialog) {
                return;
            }
            const rect = dialog.getBoundingClientRect();
            const clickedInside =
                rect.top <= event.clientY &&
                event.clientY <= rect.bottom &&
                rect.left <= event.clientX &&
                event.clientX <= rect.right;

            if (!clickedInside) {
                if (typeof dialog.close === 'function') {
                    dialog.close();
                } else {
                    dialog.removeAttribute('open');
                }
            }
        });
    });
}

function initServicesAndBroadcasts() {
    const broadcastForm = document.getElementById('broadcast-form');
    const serviceForm = document.getElementById('service-form');
    const broadcastModal = document.getElementById('modal-broadcast-form');
    const serviceModal = document.getElementById('modal-service-form');

    const showAppModal = (modalEl, focusEl = null) => {
        if (!(modalEl instanceof HTMLElement)) {
            return;
        }
        modalEl.style.display = 'flex';
        if (focusEl instanceof HTMLElement) {
            focusEl.focus();
        }
    };

    if (broadcastForm instanceof HTMLFormElement) {
        const titleText = document.getElementById('broadcast-form-title-text');
        const bcTitle = document.getElementById('bc_title');
        const bcServiceId = document.getElementById('bc_service_id');
        const bcSeverity = document.getElementById('bc_severity');
        const bcStatus = document.getElementById('bc_status');
        const bcStartTime = document.getElementById('bc_start_time');
        const bcEndTime = document.getElementById('bc_end_time');
        const bcMessage = document.getElementById('bc_message');
        const bcPauseSla = document.getElementById('bc_pause_sla');
        const bcShowBanner = document.getElementById('bc_show_banner');
        const bcSubmitBtn = document.getElementById('bc_submit_btn');

        const resetBroadcastForm = () => {
            broadcastForm.action = '/admin/services/broadcast';
            broadcastForm.reset();
            syncFormSelects(broadcastForm);
            if (titleText) {
                titleText.textContent = t('admin_routing.broadcast_new_title');
            }
            if (bcSubmitBtn) {
                bcSubmitBtn.textContent = t('admin_routing.broadcast_publish_btn');
            }
        };

        document.querySelectorAll('[data-create-broadcast]').forEach((btn) => {
            if (btn.dataset.bcCreateBound === 'true') {
                return;
            }
            btn.dataset.bcCreateBound = 'true';
            btn.addEventListener('click', () => {
                resetBroadcastForm();
                showAppModal(broadcastModal, bcTitle);
            });
        });

        document.querySelectorAll('[data-edit-broadcast]').forEach((btn) => {
            if (btn.dataset.bcBound === 'true') {
                return;
            }
            btn.dataset.bcBound = 'true';

            btn.addEventListener('click', () => {
                let data = null;
                try {
                    data = JSON.parse(btn.getAttribute('data-edit-broadcast') || '{}');
                } catch {
                    return;
                }
                if (!data || !data.id) {
                    return;
                }

                broadcastForm.action = '/admin/services/broadcast/' + String(data.id);
                if (titleText) {
                    titleText.textContent = t('admin_routing.broadcast_edit_title', { id: data.id });
                }
                if (bcTitle instanceof HTMLInputElement) {
                    bcTitle.value = data.title || '';
                }
                if (bcServiceId instanceof HTMLSelectElement) {
                    bcServiceId.value = data.serviceId ? String(data.serviceId) : '';
                    syncSelectElement(bcServiceId);
                }
                if (bcSeverity instanceof HTMLSelectElement && data.severity) {
                    bcSeverity.value = String(data.severity);
                    syncSelectElement(bcSeverity);
                }
                if (bcStatus instanceof HTMLSelectElement && data.status) {
                    bcStatus.value = String(data.status);
                    syncSelectElement(bcStatus);
                }
                if (bcStartTime instanceof HTMLInputElement) {
                    bcStartTime.value = data.startTime || '';
                }
                if (bcEndTime instanceof HTMLInputElement) {
                    bcEndTime.value = data.endTime || '';
                }
                if (bcMessage instanceof HTMLTextAreaElement) {
                    bcMessage.value = data.message || '';
                }
                if (bcPauseSla instanceof HTMLInputElement) {
                    bcPauseSla.checked = Boolean(data.pauseSla);
                }
                if (bcShowBanner instanceof HTMLInputElement) {
                    bcShowBanner.checked = Boolean(data.showBannerInPortal);
                }
                if (bcSubmitBtn) {
                    bcSubmitBtn.textContent = t('admin_routing.save_changes');
                }
                showAppModal(broadcastModal, bcTitle);
            });
        });
    }

    if (serviceForm instanceof HTMLFormElement) {
        const srvTitleText = document.getElementById('service-form-title-text');
        const srvName = document.getElementById('srv_name');
        const srvCenterId = document.getElementById('srv_service_center_id');
        const srvDesc = document.getElementById('srv_description');
        const srvStatus = document.getElementById('srv_current_status');
        const srvCiId = document.getElementById('srv_ci_id');
        const srvOrder = document.getElementById('srv_display_order');
        const srvVisible = document.getElementById('srv_is_visible_public');
        const srvSubmitBtn = document.getElementById('srv_submit_btn');

        const resetServiceForm = () => {
            serviceForm.action = '/admin/services';
            serviceForm.reset();
            syncFormSelects(serviceForm);
            if (srvTitleText) {
                srvTitleText.textContent = t('admin_routing.service_new_title');
            }
            if (srvSubmitBtn) {
                srvSubmitBtn.textContent = t('admin_routing.service_save_btn');
            }
        };

        document.querySelectorAll('[data-create-service]').forEach((btn) => {
            if (btn.dataset.srvCreateBound === 'true') {
                return;
            }
            btn.dataset.srvCreateBound = 'true';
            btn.addEventListener('click', () => {
                resetServiceForm();
                showAppModal(serviceModal, srvName);
            });
        });

        document.querySelectorAll('[data-edit-service]').forEach((btn) => {
            if (btn.dataset.srvBound === 'true') {
                return;
            }
            btn.dataset.srvBound = 'true';

            btn.addEventListener('click', () => {
                let data = null;
                try {
                    data = JSON.parse(btn.getAttribute('data-edit-service') || '{}');
                } catch {
                    return;
                }
                if (!data || !data.id) {
                    return;
                }

                serviceForm.action = '/admin/services/' + String(data.id);
                if (srvTitleText) {
                    srvTitleText.textContent = t('admin_routing.service_edit_title', { id: data.id });
                }
                if (srvName instanceof HTMLInputElement) {
                    srvName.value = data.name || '';
                }
                if (srvCenterId instanceof HTMLSelectElement && data.serviceCenterId) {
                    srvCenterId.value = String(data.serviceCenterId);
                    syncSelectElement(srvCenterId);
                }
                if (srvDesc instanceof HTMLInputElement) {
                    srvDesc.value = data.description || '';
                }
                if (srvStatus instanceof HTMLSelectElement && data.currentStatus) {
                    srvStatus.value = String(data.currentStatus);
                    syncSelectElement(srvStatus);
                }
                if (srvCiId instanceof HTMLSelectElement) {
                    srvCiId.value = data.ciId ? String(data.ciId) : '';
                    syncSelectElement(srvCiId);
                }
                if (srvOrder instanceof HTMLInputElement) {
                    srvOrder.value = data.displayOrder !== undefined ? String(data.displayOrder) : '10';
                }
                if (srvVisible instanceof HTMLInputElement) {
                    srvVisible.checked = Boolean(data.isVisiblePublic);
                }
                if (srvSubmitBtn) {
                    srvSubmitBtn.textContent = t('admin_routing.save_changes');
                }
                showAppModal(serviceModal, srvName);
            });
        });
    }
}

function initRoutingRules() {
    const modalRule = document.getElementById('modal-routing-rule');
    const formRule = document.getElementById('form-routing-rule');
    const subtaskContainer = document.getElementById('subtask-templates-list');

    if (!(modalRule instanceof HTMLElement) || !(formRule instanceof HTMLFormElement) || !(subtaskContainer instanceof HTMLElement)) {
        return;
    }

    const headingEl = document.getElementById('modal-rule-heading');
    const editIdInput = document.getElementById('edit-rule-id');
    const nameInput = document.getElementById('rule-name');
    const priorityInput = document.getElementById('rule-priority');
    const activeCheckbox = document.getElementById('rule-active');
    const matchCatInput = document.getElementById('rule-match-category');
    const matchCatalogSelect = document.getElementById('rule-match-catalog');
    const targetCenterSelect = document.getElementById('rule-target-center');
    const targetAgentSelect = document.getElementById('rule-target-agent');
    const btnAddSubtask = document.getElementById('btn-add-subtask-row');
    const btnCreateRule = document.getElementById('btn-create-rule');

    function addSubtaskRow(title = '', group = '1st-Level Support') {
        const lineEl = document.createElement('div');
        lineEl.className = 'adm-rt-subtask-line';

        const titleField = document.createElement('input');
        titleField.type = 'text';
        titleField.name = 'subtask_title[]';
        titleField.className = 'form-control form-control-sm';
        titleField.placeholder = t('admin_routing.subtask_title_placeholder');
        titleField.required = true;
        titleField.value = title ? String(title) : '';

        const groupField = document.createElement('input');
        groupField.type = 'text';
        groupField.name = 'subtask_group[]';
        groupField.className = 'form-control form-control-sm';
        groupField.placeholder = t('admin_routing.subtask_group_placeholder');
        groupField.value = group ? String(group) : '';

        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'btn btn-outline btn-xs text-danger btn-remove-subtask';
        removeBtn.title = t('admin_routing.remove');
        removeBtn.setAttribute('aria-label', t('admin_routing.remove_subtask_aria'));
        removeBtn.innerHTML = REMOVE_ICON_SVG;
        removeBtn.addEventListener('click', () => {
            lineEl.remove();
        });

        lineEl.appendChild(titleField);
        lineEl.appendChild(groupField);
        lineEl.appendChild(removeBtn);
        subtaskContainer.appendChild(lineEl);
    }

    if (btnAddSubtask && btnAddSubtask.dataset.rtBound !== 'true') {
        btnAddSubtask.dataset.rtBound = 'true';
        btnAddSubtask.addEventListener('click', () => {
            addSubtaskRow('', '1st-Level Support');
        });
    }

    if (btnCreateRule && btnCreateRule.dataset.rtBound !== 'true') {
        btnCreateRule.dataset.rtBound = 'true';
        btnCreateRule.addEventListener('click', () => {
            if (headingEl) {
                headingEl.textContent = t('admin_routing.rule_new_title');
            }
            formRule.action = '/admin/routing/rules';
            if (editIdInput instanceof HTMLInputElement) editIdInput.value = '';
            if (nameInput instanceof HTMLInputElement) nameInput.value = '';
            if (priorityInput instanceof HTMLInputElement) priorityInput.value = '10';
            if (activeCheckbox instanceof HTMLInputElement) activeCheckbox.checked = true;
            if (matchCatInput instanceof HTMLInputElement) matchCatInput.value = '';
            if (matchCatalogSelect instanceof HTMLSelectElement) {
                matchCatalogSelect.value = '';
                syncSelectElement(matchCatalogSelect);
            }
            if (targetCenterSelect instanceof HTMLSelectElement) {
                targetCenterSelect.value = '';
                syncSelectElement(targetCenterSelect);
            }
            if (targetAgentSelect instanceof HTMLSelectElement) {
                targetAgentSelect.value = '';
                syncSelectElement(targetAgentSelect);
            }
            subtaskContainer.innerHTML = '';
            openOverlayModal(modalRule, 'rule-name');
        });
    }

    document.querySelectorAll('.btn-edit-rule').forEach((btn) => {
        if (btn.dataset.rtBound === 'true') {
            return;
        }
        btn.dataset.rtBound = 'true';

        btn.addEventListener('click', () => {
            let data = null;
            try {
                data = JSON.parse(btn.getAttribute('data-rule') || '{}');
            } catch {
                return;
            }
            if (!data || !data.id) {
                return;
            }

            if (headingEl) {
                headingEl.textContent = t('admin_routing.rule_edit_title', { name: String(data.name || '') });
            }
            formRule.action = '/admin/routing/rules/update';
            if (editIdInput instanceof HTMLInputElement) editIdInput.value = String(data.id);
            if (nameInput instanceof HTMLInputElement) nameInput.value = data.name || '';
            if (priorityInput instanceof HTMLInputElement) {
                priorityInput.value = String(data.priority_order || 10);
            }
            if (activeCheckbox instanceof HTMLInputElement) {
                activeCheckbox.checked = Boolean(data.is_active);
            }
            if (matchCatInput instanceof HTMLInputElement) {
                matchCatInput.value = data.match_category || '';
            }
            if (matchCatalogSelect instanceof HTMLSelectElement) {
                matchCatalogSelect.value = data.match_catalog_slug || '';
                syncSelectElement(matchCatalogSelect);
            }
            if (targetCenterSelect instanceof HTMLSelectElement) {
                targetCenterSelect.value = data.target_service_center_id ? String(data.target_service_center_id) : '';
                syncSelectElement(targetCenterSelect);
            }
            if (targetAgentSelect instanceof HTMLSelectElement) {
                targetAgentSelect.value = data.target_agent_id ? String(data.target_agent_id) : '';
                syncSelectElement(targetAgentSelect);
            }

            subtaskContainer.innerHTML = '';
            if (Array.isArray(data.subtask_templates) && data.subtask_templates.length > 0) {
                data.subtask_templates.forEach((tpl) => {
                    addSubtaskRow(tpl.title || '', tpl.assigned_group || '');
                });
            }

            openOverlayModal(modalRule, 'rule-name');
        });
    });
}

function initSlaProfilesAndHolidays() {
    const modalProfile = document.getElementById('modal-edit-profile');
    const is24x7Checkbox = document.getElementById('edit-is-24x7');
    const workingHoursBox = document.getElementById('working-hours-container');

    function toggleWorkingHours() {
        if (!(is24x7Checkbox instanceof HTMLInputElement) || !(workingHoursBox instanceof HTMLElement)) {
            return;
        }
        workingHoursBox.classList.toggle('adm-sla-hours-disabled', is24x7Checkbox.checked);
    }

    if (is24x7Checkbox instanceof HTMLInputElement && is24x7Checkbox.dataset.slaBound !== 'true') {
        is24x7Checkbox.dataset.slaBound = 'true';
        is24x7Checkbox.addEventListener('change', toggleWorkingHours);
    }

    if (modalProfile instanceof HTMLElement) {
        const profileTitleEl = document.getElementById('modal-profile-title');
        const profileIdInput = document.getElementById('edit-profile-id');
        const profileNameInput = document.getElementById('edit-profile-name');
        const responseMinInput = document.getElementById('edit-response-minutes');
        const resolutionMinInput = document.getElementById('edit-resolution-minutes');
        const warningPctInput = document.getElementById('edit-warning-threshold');
        const workStartInput = document.getElementById('edit-work-start');
        const workEndInput = document.getElementById('edit-work-end');
        const timezoneInput = document.getElementById('edit-timezone');
        const calendarInput = document.getElementById('edit-calendar-code');

        document.querySelectorAll('.btn-edit-profile').forEach((btn) => {
            if (btn.dataset.slaBound === 'true') {
                return;
            }
            btn.dataset.slaBound = 'true';

            btn.addEventListener('click', () => {
                let data = null;
                try {
                    data = JSON.parse(btn.getAttribute('data-profile') || '{}');
                } catch {
                    return;
                }
                if (!data || !data.id) {
                    return;
                }

                if (profileTitleEl) {
                    profileTitleEl.textContent = String(data.name || '') + ' (' + String(data.priority_label || '') + ')';
                }
                if (profileIdInput instanceof HTMLInputElement) profileIdInput.value = String(data.id);
                if (profileNameInput instanceof HTMLInputElement) profileNameInput.value = data.name || '';
                if (responseMinInput instanceof HTMLInputElement) {
                    responseMinInput.value = String(data.response_time_minutes ?? '');
                }
                if (resolutionMinInput instanceof HTMLInputElement) {
                    resolutionMinInput.value = String(data.resolution_time_minutes ?? '');
                }
                if (warningPctInput instanceof HTMLInputElement) {
                    warningPctInput.value = String(data.warning_threshold_percent ?? '');
                }
                if (workStartInput instanceof HTMLInputElement) {
                    workStartInput.value = data.work_start_time || '08:00';
                }
                if (workEndInput instanceof HTMLInputElement) {
                    workEndInput.value = data.work_end_time || '17:00';
                }
                if (timezoneInput instanceof HTMLInputElement) {
                    timezoneInput.value = data.timezone || 'Europe/Berlin';
                }
                if (calendarInput instanceof HTMLInputElement) {
                    calendarInput.value = data.calendar_code || 'DE-BUND';
                }
                if (is24x7Checkbox instanceof HTMLInputElement) {
                    is24x7Checkbox.checked = Boolean(data.is_24x7);
                }

                toggleWorkingHours();

                const bdays = Array.isArray(data.business_days)
                    ? data.business_days.map((d) => Number(d))
                    : [1, 2, 3, 4, 5];

                for (let day = 1; day <= 7; day++) {
                    const cb = document.getElementById('bday-' + String(day));
                    if (cb instanceof HTMLInputElement) {
                        cb.checked = bdays.includes(day);
                    }
                }

                openOverlayModal(modalProfile, 'edit-profile-name');
            });
        });
    }

    const modalHoliday = document.getElementById('modal-edit-holiday');
    if (modalHoliday instanceof HTMLElement) {
        const holidayIdInput = document.getElementById('edit-holiday-id');
        const holidayCalInput = document.getElementById('edit-holiday-calendar');
        const holidayDateInput = document.getElementById('edit-holiday-date');
        const holidayNameInput = document.getElementById('edit-holiday-name');
        const holidayHalfCheckbox = document.getElementById('edit-holiday-half');

        document.querySelectorAll('.btn-edit-holiday').forEach((btn) => {
            if (btn.dataset.slaHolidayBound === 'true') {
                return;
            }
            btn.dataset.slaHolidayBound = 'true';

            btn.addEventListener('click', () => {
                if (holidayIdInput instanceof HTMLInputElement) {
                    holidayIdInput.value = btn.getAttribute('data-id') || '';
                }
                if (holidayCalInput instanceof HTMLInputElement) {
                    holidayCalInput.value = btn.getAttribute('data-calendar') || 'DE-BUND';
                }
                if (holidayDateInput instanceof HTMLInputElement) {
                    holidayDateInput.value = btn.getAttribute('data-date') || '';
                }
                if (holidayNameInput instanceof HTMLInputElement) {
                    holidayNameInput.value = btn.getAttribute('data-name') || '';
                }
                if (holidayHalfCheckbox instanceof HTMLInputElement) {
                    holidayHalfCheckbox.checked = btn.getAttribute('data-half') === '1';
                }

                openOverlayModal(modalHoliday, 'edit-holiday-date');
            });
        });
    }
}

function bindGlobalDelegatedEvents() {
    if (globalListenersBound) {
        return;
    }
    globalListenersBound = true;

    document.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof Element)) {
            return;
        }

        const scOpenBtn = target.closest('[data-sc-dialog-open]');
        if (scOpenBtn) {
            event.preventDefault();
            openNativeDialog(scOpenBtn.getAttribute('data-sc-dialog-open') || '');
            return;
        }

        const scCloseBtn = target.closest('[data-sc-dialog-close]');
        if (scCloseBtn) {
            event.preventDefault();
            closeNativeDialog(scCloseBtn.getAttribute('data-sc-dialog-close') || '');
            return;
        }

        const rtCloseBtn = target.closest('[data-rt-modal-close]');
        if (rtCloseBtn) {
            event.preventDefault();
            const modalId = rtCloseBtn.getAttribute('data-rt-modal-close') || '';
            const modalEl = modalId ? document.getElementById(modalId) : rtCloseBtn.closest('[data-rt-modal-overlay]');
            closeOverlayModal(modalEl);
            return;
        }

        const slaCloseBtn = target.closest('[data-sla-modal-close]');
        if (slaCloseBtn) {
            event.preventDefault();
            const modalId = slaCloseBtn.getAttribute('data-sla-modal-close') || '';
            const modalEl = modalId ? document.getElementById(modalId) : slaCloseBtn.closest('[data-sla-modal-overlay]');
            closeOverlayModal(modalEl);
            return;
        }

        if (target.hasAttribute('data-rt-modal-overlay') || target.hasAttribute('data-sla-modal-overlay')) {
            closeOverlayModal(target);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            document.querySelectorAll('[data-rt-modal-overlay], [data-sla-modal-overlay]').forEach((overlay) => {
                if (overlay instanceof HTMLElement && !overlay.classList.contains('d-none')) {
                    closeOverlayModal(overlay);
                }
            });
        }
    });
}

export function initAdminServiceRouting() {
    bindGlobalDelegatedEvents();
    initServiceCenterDialogs();
    initServicesAndBroadcasts();
    initRoutingRules();
    initSlaProfilesAndHolidays();
}
