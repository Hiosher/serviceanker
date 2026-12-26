/**
 * Frontend-Interaktionen für das IT-Vertragsmanagement (F-110):
 * - Deklaratives Ein-/Ausblenden der Kostenfelder in Anlage-/Bearbeitungsformularen
 * - Dynamisches Regel-Modal unter /contracts/health (Anlegen & Bearbeiten inkl. Parameter-Feldern)
 */

export function initContracts() {
    initCostToggle();
    initContractHealthRuleModal();
}

function initCostToggle() {
    const containers = document.querySelectorAll('[data-contract-cost-toggle="true"]');
    containers.forEach((container) => {
        const checkbox = container.querySelector('[data-cost-toggle-input]');
        const fieldsWrap = container.querySelector('[data-contract-cost-fields]');
        if (!(checkbox instanceof HTMLInputElement) || !(fieldsWrap instanceof HTMLElement)) {
            return;
        }

        const syncState = () => {
            const enabled = checkbox.checked;
            fieldsWrap.hidden = !enabled;
            fieldsWrap.querySelectorAll('input, select').forEach((field) => {
                if (field instanceof HTMLInputElement || field instanceof HTMLSelectElement) {
                    field.disabled = !enabled;
                }
            });
        };

        checkbox.addEventListener('change', syncState);
        syncState();
    });
}

function initContractHealthRuleModal() {
    const root = document.querySelector('[data-contract-health-root="true"]');
    if (!(root instanceof HTMLElement)) {
        return;
    }

    const modal = document.getElementById('modal-contract-policy-rule');
    const form = document.getElementById('contract-policy-rule-form');
    const titleEl = document.getElementById('contract-policy-rule-modal-title');
    if (!(modal instanceof HTMLElement) || !(form instanceof HTMLFormElement)) {
        return;
    }

    const nameInput = form.querySelector('#rule_name');
    const codeInput = form.querySelector('#rule_code');
    const ruleTypeSelect = form.querySelector('#rule_type');
    const ruleTypeHidden = form.querySelector('#rule_type_hidden');
    const severitySelect = form.querySelector('#rule_severity');
    const filterTypeSelect = form.querySelector('#rule_filter_contract_type');
    const descriptionInput = form.querySelector('#rule_description');
    const activeCheckbox = form.querySelector('#rule_is_active');
    const paramDaysWrap = form.querySelector('[data-rule-param-days]');
    const paramDaysInput = form.querySelector('#rule_param_max_days');
    const paramCategoryWrap = form.querySelector('[data-rule-param-category]');
    const paramCategorySelect = form.querySelector('#rule_param_document_category');

    const syncParameterVisibility = (resetDefaultDays = false) => {
        if (!(ruleTypeSelect instanceof HTMLSelectElement)) {
            return;
        }
        const selectedOption = ruleTypeSelect.options[ruleTypeSelect.selectedIndex];
        const mode = selectedOption ? (selectedOption.getAttribute('data-param-mode') || 'none') : 'none';
        const defaultDays = selectedOption ? (selectedOption.getAttribute('data-default-days') || '30') : '30';

        if (paramDaysWrap instanceof HTMLElement) {
            paramDaysWrap.hidden = mode !== 'days';
        }
        if (paramDaysInput instanceof HTMLInputElement) {
            paramDaysInput.disabled = mode !== 'days';
            if (mode === 'days' && (resetDefaultDays || paramDaysInput.value.trim() === '')) {
                paramDaysInput.value = defaultDays;
            }
        }

        if (paramCategoryWrap instanceof HTMLElement) {
            paramCategoryWrap.hidden = mode !== 'document_category';
        }
        if (paramCategorySelect instanceof HTMLSelectElement) {
            paramCategorySelect.disabled = mode !== 'document_category';
        }

        if (ruleTypeHidden instanceof HTMLInputElement) {
            ruleTypeHidden.value = ruleTypeSelect.value;
        }
    };

    if (ruleTypeSelect instanceof HTMLSelectElement) {
        ruleTypeSelect.addEventListener('change', () => syncParameterVisibility(true));
    }

    root.addEventListener('click', (event) => {
        const createBtn = event.target instanceof Element ? event.target.closest('[data-contract-rule-create]') : null;
        if (createBtn) {
            form.action = '/contracts/health/rules';
            if (titleEl) {
                titleEl.textContent = modal.getAttribute('data-title-create') || '';
            }
            if (nameInput instanceof HTMLInputElement) nameInput.value = '';
            if (codeInput instanceof HTMLInputElement) {
                codeInput.value = '';
                codeInput.readOnly = false;
            }
            if (ruleTypeSelect instanceof HTMLSelectElement) {
                ruleTypeSelect.disabled = false;
                ruleTypeSelect.value = 'missing_document';
            }
            if (severitySelect instanceof HTMLSelectElement) severitySelect.value = 'warning';
            if (filterTypeSelect instanceof HTMLSelectElement) filterTypeSelect.value = '';
            if (descriptionInput instanceof HTMLTextAreaElement) descriptionInput.value = '';
            if (activeCheckbox instanceof HTMLInputElement) activeCheckbox.checked = true;
            if (paramDaysInput instanceof HTMLInputElement) paramDaysInput.value = '30';
            if (paramCategorySelect instanceof HTMLSelectElement) paramCategorySelect.value = 'main_contract';
            syncParameterVisibility(false);
            return;
        }

        const editBtn = event.target instanceof Element ? event.target.closest('[data-contract-rule-edit]') : null;
        if (editBtn) {
            const ruleId = editBtn.getAttribute('data-rule-id') || '';
            const isSystem = editBtn.getAttribute('data-rule-system') === '1';

            form.action = '/contracts/health/rules/' + encodeURIComponent(ruleId);
            if (titleEl) {
                titleEl.textContent = modal.getAttribute('data-title-edit') || '';
            }
            if (nameInput instanceof HTMLInputElement) {
                nameInput.value = editBtn.getAttribute('data-rule-name') || '';
            }
            if (codeInput instanceof HTMLInputElement) {
                codeInput.value = editBtn.getAttribute('data-rule-code') || '';
                codeInput.readOnly = true;
            }
            if (ruleTypeSelect instanceof HTMLSelectElement) {
                ruleTypeSelect.value = editBtn.getAttribute('data-rule-type') || 'missing_document';
                ruleTypeSelect.disabled = isSystem;
            }
            if (severitySelect instanceof HTMLSelectElement) {
                severitySelect.value = editBtn.getAttribute('data-rule-severity') || 'warning';
            }
            if (filterTypeSelect instanceof HTMLSelectElement) {
                filterTypeSelect.value = editBtn.getAttribute('data-rule-filter-type') || '';
            }
            if (descriptionInput instanceof HTMLTextAreaElement) {
                descriptionInput.value = editBtn.getAttribute('data-rule-description') || '';
            }
            if (activeCheckbox instanceof HTMLInputElement) {
                activeCheckbox.checked = editBtn.getAttribute('data-rule-active') === '1';
            }
            if (paramDaysInput instanceof HTMLInputElement) {
                paramDaysInput.value = editBtn.getAttribute('data-rule-param-days') || '30';
            }
            if (paramCategorySelect instanceof HTMLSelectElement) {
                paramCategorySelect.value = editBtn.getAttribute('data-rule-param-category') || 'main_contract';
            }
            syncParameterVisibility(false);
        }
    });

    syncParameterVisibility(false);
}
