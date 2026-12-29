/**
 * ServiceAnker – Admin-Modul für Kategorien, Textbausteine, 1-Klick-Makros,
 * CSAT-Fortschrittsbalken & Blueprint-Initialzustand (Teilpaket 6B-3).
 */
import { t } from './i18n.js';

const SVG_CLOSE_ICON =
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="icon icon-x"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';

function esc(value) {
    return String(value === null || value === undefined ? '' : value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function parseJsonAttr(el, attrName, fallback) {
    const raw = el.getAttribute(attrName);
    if (!raw) {
        return fallback;
    }
    try {
        return JSON.parse(raw);
    } catch {
        return fallback;
    }
}

function slugifyCategoryName(name) {
    let s = String(name || '').toLowerCase().trim();
    s = s
        .replace(/ä/g, 'ae')
        .replace(/ö/g, 'oe')
        .replace(/ü/g, 'ue')
        .replace(/ß/g, 'ss');
    s = s.replace(/[^a-z0-9_-]+/g, '-');
    s = s.replace(/^-+|-+$/g, '');
    return s;
}

function initCategoryForm() {
    const root = document.getElementById('admin-category-form-root');
    if (!root) {
        return;
    }

    const isEdit = root.getAttribute('data-is-edit') === '1';
    const nameInput = root.querySelector('[data-cat-name-input]');
    const slugInput = document.getElementById('slug');
    const globalCheckbox = root.querySelector('[data-cat-global-toggle]');
    const scContainer = document.getElementById('service_centers_container');

    if (globalCheckbox instanceof HTMLInputElement && scContainer) {
        globalCheckbox.addEventListener('change', () => {
            scContainer.classList.toggle('is-hidden', globalCheckbox.checked);
        });
    }

    if (slugInput instanceof HTMLInputElement) {
        slugInput.addEventListener('input', () => {
            slugInput.dataset.touched = 'true';
        });
    }

    if (!isEdit && nameInput instanceof HTMLInputElement && slugInput instanceof HTMLInputElement) {
        nameInput.addEventListener('input', () => {
            if (slugInput.dataset.touched !== 'true' || slugInput.value === '') {
                slugInput.value = slugifyCategoryName(nameInput.value);
            }
        });
    }
}

function initCannedResponsesEditor() {
    const root = document.getElementById('admin-canned-responses-root');
    if (!root) {
        return;
    }

    root.addEventListener('click', (event) => {
        const btn = event.target.closest('[data-cr-insert-placeholder]');
        if (!btn) {
            return;
        }
        event.preventDefault();
        const placeholder = btn.getAttribute('data-cr-insert-placeholder') || '';
        const textarea = document.getElementById('cr-content');
        if (!(textarea instanceof HTMLTextAreaElement) || !placeholder) {
            return;
        }

        const start = textarea.selectionStart || 0;
        const end = textarea.selectionEnd || 0;
        const val = textarea.value;
        textarea.value = val.substring(0, start) + placeholder + val.substring(end);
        textarea.focus();
        const newPos = start + placeholder.length;
        textarea.setSelectionRange(newPos, newPos);
    });
}

function initMacroBuilder() {
    const form = document.getElementById('macro-builder-form');
    const container = document.getElementById('macro-steps-container');
    if (!form || !container) {
        return;
    }

    const initialActions = parseJsonAttr(form, 'data-initial-actions', []);
    const statusOptions = parseJsonAttr(form, 'data-status-options', []);
    const staffOptions = parseJsonAttr(form, 'data-staff-options', []);
    const scOptions = parseJsonAttr(form, 'data-sc-options', []);
    const crOptions = parseJsonAttr(form, 'data-cr-options', []);

    let macroStepCounter = 0;

    function renderMacroStepParams(idx, type, val) {
        const stepVal = val && typeof val === 'object' ? val : {};
        const reqStar = '<span class="text-danger required-star" aria-hidden="true">*</span>';

        if (type === 'set_status') {
            const opts = statusOptions
                .map(
                    (s) =>
                        '<option value="' +
                        esc(s.value) +
                        '"' +
                        (stepVal.status === s.value ? ' selected' : '') +
                        '>' +
                        esc(s.label) +
                        '</option>'
                )
                .join('');

            return (
                '<div class="form-group adm-macro-step-field">' +
                '<label class="adm-macro-step-label">' +
                esc(t('admin_macros.target_status')) +
                ' ' +
                reqStar +
                '</label>' +
                '<select name="actions[' +
                idx +
                '][status]" class="form-control form-control-sm">' +
                opts +
                '</select>' +
                '</div>' +
                '<div class="form-group mb-none">' +
                '<label class="adm-macro-step-label">' +
                esc(t('admin_macros.resolution_summary_label')) +
                '</label>' +
                '<input type="text" name="actions[' +
                idx +
                '][resolution_summary]" class="form-control form-control-sm" value="' +
                esc(stepVal.resolution_summary || '') +
                '" placeholder="' +
                esc(t('admin_macros.resolution_summary_placeholder')) +
                '">' +
                '</div>'
            );
        }

        if (type === 'assign_user') {
            const staffOpts = staffOptions
                .map(
                    (u) =>
                        '<option value="' +
                        esc(u.id) +
                        '"' +
                        (String(stepVal.assign_to) === String(u.id) ? ' selected' : '') +
                        '>' +
                        esc(u.name) +
                        '</option>'
                )
                .join('');

            const isCurrent = !stepVal.assign_to || stepVal.assign_to === 'current_user';
            const isUnassign = stepVal.assign_to === 'unassign';

            return (
                '<div class="form-group mb-none">' +
                '<label class="adm-macro-step-label">' +
                esc(t('admin_macros.assign_to')) +
                ' ' +
                reqStar +
                '</label>' +
                '<select name="actions[' +
                idx +
                '][assign_to]" class="form-control form-control-sm">' +
                '<option value="current_user"' +
                (isCurrent ? ' selected' : '') +
                '>' +
                esc(t('admin_macros.assign_current_user')) +
                '</option>' +
                '<option value="unassign"' +
                (isUnassign ? ' selected' : '') +
                '>' +
                esc(t('admin_macros.assign_unassign')) +
                '</option>' +
                staffOpts +
                '</select>' +
                '</div>'
            );
        }

        if (type === 'set_priority') {
            const imp = stepVal.impact || 'medium';
            const urg = stepVal.urgency || 'medium';
            return (
                '<div class="grid-two-col">' +
                '<div class="form-group mb-none">' +
                '<label class="adm-macro-step-label">' +
                esc(t('admin_macros.impact')) +
                '</label>' +
                '<select name="actions[' +
                idx +
                '][impact]" class="form-control form-control-sm" data-no-search="true">' +
                '<option value="low"' +
                (imp === 'low' ? ' selected' : '') +
                '>' +
                esc(t('admin_macros.level_low')) +
                '</option>' +
                '<option value="medium"' +
                (imp === 'medium' ? ' selected' : '') +
                '>' +
                esc(t('admin_macros.level_medium')) +
                '</option>' +
                '<option value="high"' +
                (imp === 'high' ? ' selected' : '') +
                '>' +
                esc(t('admin_macros.level_high')) +
                '</option>' +
                '</select>' +
                '</div>' +
                '<div class="form-group mb-none">' +
                '<label class="adm-macro-step-label">' +
                esc(t('admin_macros.urgency')) +
                '</label>' +
                '<select name="actions[' +
                idx +
                '][urgency]" class="form-control form-control-sm" data-no-search="true">' +
                '<option value="low"' +
                (urg === 'low' ? ' selected' : '') +
                '>' +
                esc(t('admin_macros.level_low')) +
                '</option>' +
                '<option value="medium"' +
                (urg === 'medium' ? ' selected' : '') +
                '>' +
                esc(t('admin_macros.level_medium')) +
                '</option>' +
                '<option value="high"' +
                (urg === 'high' ? ' selected' : '') +
                '>' +
                esc(t('admin_macros.level_high')) +
                '</option>' +
                '</select>' +
                '</div>' +
                '</div>'
            );
        }

        if (type === 'transfer_service_center') {
            const scOpts = scOptions
                .map(
                    (sc) =>
                        '<option value="' +
                        esc(sc.id) +
                        '"' +
                        (Number(stepVal.service_center_id) === Number(sc.id) ? ' selected' : '') +
                        '>' +
                        esc(sc.name) +
                        '</option>'
                )
                .join('');

            return (
                '<div class="form-group mb-none">' +
                '<label class="adm-macro-step-label">' +
                esc(t('admin_macros.target_sc')) +
                ' ' +
                reqStar +
                '</label>' +
                '<select name="actions[' +
                idx +
                '][service_center_id]" class="form-control form-control-sm">' +
                scOpts +
                '</select>' +
                '</div>'
            );
        }

        if (type === 'add_comment' || type === 'send_email') {
            const crOpts = crOptions
                .map((cr) => {
                    const label = cr.title + (cr.shortcut ? ' (' + cr.shortcut + ')' : '');
                    return (
                        '<option value="' +
                        esc(cr.id) +
                        '"' +
                        (Number(stepVal.canned_response_id) === Number(cr.id) ? ' selected' : '') +
                        '>' +
                        esc(label) +
                        '</option>'
                    );
                })
                .join('');

            const extraField =
                type === 'send_email'
                    ? '<div class="form-group adm-macro-step-field">' +
                      '<label class="adm-macro-step-label">' +
                      esc(t('admin_macros.email_subject_label')) +
                      '</label>' +
                      '<input type="text" name="actions[' +
                      idx +
                      '][subject]" class="form-control form-control-sm" value="' +
                      esc(stepVal.subject || '') +
                      '" placeholder="' +
                      esc(t('admin_macros.email_subject_placeholder')) +
                      '">' +
                      '</div>'
                    : '<div class="form-group adm-macro-step-field">' +
                      '<label class="adm-macro-check-label adm-macro-step-check">' +
                      '<input type="checkbox" name="actions[' +
                      idx +
                      '][is_internal]" value="1"' +
                      (stepVal.is_internal ? ' checked' : '') +
                      '>' +
                      '<span>' +
                      esc(t('admin_macros.internal_note_label')) +
                      '</span>' +
                      '</label>' +
                      '</div>';

            return (
                '<div class="form-group adm-macro-step-field">' +
                '<label class="adm-macro-step-label">' +
                esc(t('admin_macros.linked_canned_response')) +
                '</label>' +
                '<select name="actions[' +
                idx +
                '][canned_response_id]" class="form-control form-control-sm">' +
                '<option value="">' +
                esc(t('admin_macros.use_freetext')) +
                '</option>' +
                crOpts +
                '</select>' +
                '</div>' +
                extraField +
                '<div class="form-group mb-none">' +
                '<label class="adm-macro-step-label">' +
                esc(t('admin_macros.message_body_label')) +
                '</label>' +
                '<textarea name="actions[' +
                idx +
                '][body]" rows="3" class="form-control form-control-sm" placeholder="' +
                esc(t('admin_macros.message_body_placeholder')) +
                '">' +
                esc(stepVal.body || stepVal.content || '') +
                '</textarea>' +
                '</div>'
            );
        }

        if (type === 'set_follow_up') {
            const amount = Number(stepVal.offset_amount || 3) || 3;
            const unit = String(stepVal.offset_unit || 'business_days');
            const timeOfDay = String(stepVal.time_of_day || '');
            const note = String(stepVal.note || '');
            const autoResume = stepVal.auto_resume_on_due === undefined ? true : Boolean(stepVal.auto_resume_on_due);
            const cancelOnReply = stepVal.cancel_on_reply === undefined ? true : Boolean(stepVal.cancel_on_reply);

            return (
                '<div class="grid-two-col adm-macro-step-field">' +
                '<div class="form-group mb-none">' +
                '<label class="adm-macro-step-label">' +
                esc(t('admin_macros.follow_up_offset_label')) +
                ' ' +
                reqStar +
                '</label>' +
                '<input type="number" min="1" max="365" name="actions[' +
                idx +
                '][offset_amount]" class="form-control form-control-sm" value="' +
                esc(amount) +
                '">' +
                '</div>' +
                '<div class="form-group mb-none">' +
                '<label class="adm-macro-step-label">' +
                esc(t('admin_macros.follow_up_unit_label')) +
                '</label>' +
                '<select name="actions[' +
                idx +
                '][offset_unit]" class="form-control form-control-sm" data-no-search="true">' +
                '<option value="business_days"' +
                (unit === 'business_days' ? ' selected' : '') +
                '>' +
                esc(t('admin_macros.follow_up_unit_business_days')) +
                '</option>' +
                '<option value="calendar_days"' +
                (unit === 'calendar_days' ? ' selected' : '') +
                '>' +
                esc(t('admin_macros.follow_up_unit_calendar_days')) +
                '</option>' +
                '<option value="hours"' +
                (unit === 'hours' ? ' selected' : '') +
                '>' +
                esc(t('admin_macros.follow_up_unit_hours')) +
                '</option>' +
                '</select>' +
                '</div>' +
                '</div>' +
                '<div class="grid-two-col adm-macro-step-field">' +
                '<div class="form-group mb-none">' +
                '<label class="adm-macro-step-label">' +
                esc(t('admin_macros.follow_up_time_label')) +
                '</label>' +
                '<input type="time" name="actions[' +
                idx +
                '][time_of_day]" class="form-control form-control-sm" value="' +
                esc(timeOfDay) +
                '">' +
                '</div>' +
                '<div class="form-group mb-none">' +
                '<label class="adm-macro-step-label">' +
                esc(t('admin_macros.follow_up_note_label')) +
                '</label>' +
                '<input type="text" maxlength="500" name="actions[' +
                idx +
                '][note]" class="form-control form-control-sm" value="' +
                esc(note) +
                '" placeholder="' +
                esc(t('admin_macros.follow_up_note_placeholder')) +
                '">' +
                '</div>' +
                '</div>' +
                '<div class="inline-cluster gap-md">' +
                '<label class="adm-macro-check-label adm-macro-step-check">' +
                '<input type="hidden" name="actions[' +
                idx +
                '][auto_resume_on_due]" value="0">' +
                '<input type="checkbox" name="actions[' +
                idx +
                '][auto_resume_on_due]" value="1"' +
                (autoResume ? ' checked' : '') +
                '>' +
                '<span>' +
                esc(t('admin_macros.follow_up_auto_resume_label')) +
                '</span>' +
                '</label>' +
                '<label class="adm-macro-check-label adm-macro-step-check">' +
                '<input type="hidden" name="actions[' +
                idx +
                '][cancel_on_reply]" value="0">' +
                '<input type="checkbox" name="actions[' +
                idx +
                '][cancel_on_reply]" value="1"' +
                (cancelOnReply ? ' checked' : '') +
                '>' +
                '<span>' +
                esc(t('admin_macros.follow_up_cancel_on_reply_label')) +
                '</span>' +
                '</label>' +
                '</div>'
            );
        }

        return '';
    }

    function enhanceStepSelects(scopeEl) {
        if (
            scopeEl &&
            window.ServiceAnker &&
            typeof window.ServiceAnker.initSearchableSelect === 'function'
        ) {
            window.ServiceAnker.initSearchableSelect(scopeEl);
        }
    }

    function addMacroStep(initialData) {
        const idx = macroStepCounter++;
        const type = initialData && initialData.action_type ? String(initialData.action_type) : 'set_status';
        const val = initialData && initialData.action_value ? initialData.action_value : {};

        const stepEl = document.createElement('div');
        stepEl.className = 'adm-macro-step-card';
        stepEl.setAttribute('data-macro-step-idx', String(idx));
        stepEl.innerHTML =
            '<div class="flex-between adm-macro-step-head">' +
            '<select name="actions[' +
            idx +
            '][action_type]" class="form-control form-control-sm adm-macro-type-select" data-macro-type-select="' +
            idx +
            '" data-no-search="true">' +
            '<option value="set_status"' +
            (type === 'set_status' ? ' selected' : '') +
            '>' +
            esc(t('admin_macros.action_set_status')) +
            '</option>' +
            '<option value="assign_user"' +
            (type === 'assign_user' ? ' selected' : '') +
            '>' +
            esc(t('admin_macros.action_assign_user')) +
            '</option>' +
            '<option value="set_priority"' +
            (type === 'set_priority' ? ' selected' : '') +
            '>' +
            esc(t('admin_macros.action_set_priority')) +
            '</option>' +
            '<option value="add_comment"' +
            (type === 'add_comment' ? ' selected' : '') +
            '>' +
            esc(t('admin_macros.action_add_comment')) +
            '</option>' +
            '<option value="send_email"' +
            (type === 'send_email' ? ' selected' : '') +
            '>' +
            esc(t('admin_macros.action_send_email')) +
            '</option>' +
            '<option value="transfer_service_center"' +
            (type === 'transfer_service_center' ? ' selected' : '') +
            '>' +
            esc(t('admin_macros.action_transfer_sc')) +
            '</option>' +
            '<option value="set_follow_up"' +
            (type === 'set_follow_up' ? ' selected' : '') +
            '>' +
            esc(t('admin_macros.action_set_follow_up')) +
            '</option>' +
            '</select>' +
            '<button type="button" class="btn btn-outline btn-xs text-danger" data-macro-remove-step="1" title="' +
            esc(t('admin_macros.remove_step')) +
            '" aria-label="' +
            esc(t('admin_macros.remove_step')) +
            '">' +
            SVG_CLOSE_ICON +
            '</button>' +
            '</div>' +
            '<div class="adm-macro-step-params">' +
            renderMacroStepParams(idx, type, val) +
            '</div>';

        container.appendChild(stepEl);
        enhanceStepSelects(stepEl);
    }

    const addBtn = document.getElementById('btn-add-macro-step');
    if (addBtn) {
        addBtn.addEventListener('click', (event) => {
            event.preventDefault();
            addMacroStep(null);
        });
    }

    container.addEventListener('change', (event) => {
        const typeSelect = event.target.closest('[data-macro-type-select]');
        if (!(typeSelect instanceof HTMLSelectElement)) {
            return;
        }
        const idx = parseInt(typeSelect.getAttribute('data-macro-type-select') || '0', 10);
        const stepCard = typeSelect.closest('.adm-macro-step-card');
        const paramsContainer = stepCard ? stepCard.querySelector('.adm-macro-step-params') : null;
        if (paramsContainer) {
            paramsContainer.innerHTML = renderMacroStepParams(idx, typeSelect.value, {});
            enhanceStepSelects(paramsContainer);
        }
    });

    container.addEventListener('click', (event) => {
        const removeBtn = event.target.closest('[data-macro-remove-step]');
        if (!removeBtn) {
            return;
        }
        event.preventDefault();
        const stepCard = removeBtn.closest('.adm-macro-step-card');
        if (stepCard) {
            stepCard.remove();
        }
    });

    const macroPlaceholderTargetSelector =
        'textarea[name$="[body]"], input[name$="[subject]"], input[name$="[resolution_summary]"]';
    let lastFocusedMacroTextField = null;
    container.addEventListener('focusin', (event) => {
        const target = event.target;
        if (
            (target instanceof HTMLTextAreaElement || (target instanceof HTMLInputElement && target.type === 'text')) &&
            target.matches(macroPlaceholderTargetSelector)
        ) {
            lastFocusedMacroTextField = target;
        }
    });

    form.addEventListener('click', (event) => {
        const btn = event.target.closest('[data-macro-insert-placeholder]');
        if (!btn) {
            return;
        }
        event.preventDefault();
        const placeholder = btn.getAttribute('data-macro-insert-placeholder') || '';
        if (!placeholder) {
            return;
        }

        const targetField =
            lastFocusedMacroTextField && container.contains(lastFocusedMacroTextField)
                ? lastFocusedMacroTextField
                : container.querySelector(macroPlaceholderTargetSelector);

        if (
            !(targetField instanceof HTMLTextAreaElement) &&
            !(targetField instanceof HTMLInputElement && targetField.type === 'text')
        ) {
            return;
        }

        const start = targetField.selectionStart ?? targetField.value.length;
        const end = targetField.selectionEnd ?? targetField.value.length;
        const val = targetField.value;
        targetField.value = val.substring(0, start) + placeholder + val.substring(end);
        targetField.focus();
        const newPos = start + placeholder.length;
        targetField.setSelectionRange(newPos, newPos);
    });

    if (Array.isArray(initialActions) && initialActions.length > 0) {
        initialActions.forEach((step) => {
            addMacroStep(step);
        });
    } else {
        addMacroStep(null);
    }
}

function initCsatProgressBars() {
    document.querySelectorAll('[data-progress-width]').forEach((el) => {
        if (!(el instanceof HTMLElement)) {
            return;
        }
        const raw = parseFloat(el.getAttribute('data-progress-width') || '0');
        const pct = Number.isFinite(raw) ? Math.max(0, Math.min(100, raw)) : 0;
        el.style.width = pct + '%';
    });
}

function initBlueprintDagState() {
    const dagWrapper = document.getElementById('dag-graph-wrapper');
    if (dagWrapper instanceof HTMLElement && !dagWrapper.style.display) {
        dagWrapper.style.display = 'none';
    }
}

export function initAdminCatalogMacros() {
    initCategoryForm();
    initCannedResponsesEditor();
    initMacroBuilder();
    initCsatProgressBars();
    initBlueprintDagState();
}
