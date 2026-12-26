/**
 * Frontend-Interaktionen für CMDB Health & Policies (F-113):
 * - Dynamisches Regel-Modal unter /cmdb/health (Anlegen & Bearbeiten inkl. Multi-CI-Typ-Auswahl
 *   und regeltypabhängiger Parameter-Sektionen: Tage, Stamm-/Custom-Feld, Exposition & Absicherungen)
 */

export function initCmdbHealth() {
    const root = document.querySelector('[data-cmdb-health-root="true"]');
    if (!(root instanceof HTMLElement)) {
        return;
    }

    const modal = document.getElementById('modal-cmdb-policy-rule');
    const form = document.getElementById('cmdb-policy-rule-form');
    const titleEl = document.getElementById('cmdb-policy-rule-modal-title');
    if (!(modal instanceof HTMLElement) || !(form instanceof HTMLFormElement)) {
        return;
    }

    const nameInput = form.querySelector('#cmdb_rule_name');
    const codeInput = form.querySelector('#cmdb_rule_code');
    const ruleTypeSelect = form.querySelector('#cmdb_rule_type');
    const ruleTypeHidden = form.querySelector('#cmdb_rule_type_hidden');
    const severitySelect = form.querySelector('#cmdb_rule_severity');
    const filterStatusSelect = form.querySelector('#cmdb_rule_filter_status');
    const filterTypesGroup = form.querySelector('[data-cmdb-filter-types-group]');
    const descriptionInput = form.querySelector('#cmdb_rule_description');
    const activeCheckbox = form.querySelector('#cmdb_rule_is_active');

    const paramDaysWrap = form.querySelector('[data-cmdb-param-days]');
    const paramDaysInput = form.querySelector('#cmdb_rule_param_max_days');

    const paramFieldWrap = form.querySelector('[data-cmdb-param-field]');
    const paramFieldSelect = form.querySelector('#cmdb_rule_param_field');
    const paramCustomFieldWrap = form.querySelector('[data-cmdb-param-custom-field]');
    const paramCustomFieldInput = form.querySelector('#cmdb_rule_param_custom_key');

    const paramExposureWrap = form.querySelector('[data-cmdb-param-exposure]');
    const paramMinCritSelect = form.querySelector('#cmdb_rule_param_min_crit');
    const paramExposuresGroup = form.querySelector('[data-cmdb-param-exposures-group]');
    const paramSafeguardsGroup = form.querySelector('[data-cmdb-param-safeguards-group]');

    const parseJsonList = (raw) => {
        if (!raw) return [];
        try {
            const parsed = JSON.parse(raw);
            return Array.isArray(parsed) ? parsed.map(String) : [];
        } catch {
            return [];
        }
    };

    const setCheckboxGroupValues = (groupEl, values) => {
        if (!(groupEl instanceof HTMLElement)) return;
        const selected = new Set(values);
        groupEl.querySelectorAll('input[type="checkbox"]').forEach((cb) => {
            if (cb instanceof HTMLInputElement) {
                cb.checked = selected.has(cb.value);
            }
        });
    };

    const setGroupDisabled = (containerEl, disabled) => {
        if (!(containerEl instanceof HTMLElement)) return;
        containerEl.querySelectorAll('input, select').forEach((el) => {
            if (el instanceof HTMLInputElement || el instanceof HTMLSelectElement) {
                el.disabled = disabled;
            }
        });
    };

    const syncCustomFieldVisibility = (fieldModeActive) => {
        const isCustom = fieldModeActive
            && paramFieldSelect instanceof HTMLSelectElement
            && paramFieldSelect.value === '__custom__';

        if (paramCustomFieldWrap instanceof HTMLElement) {
            paramCustomFieldWrap.hidden = !isCustom;
        }
        if (paramCustomFieldInput instanceof HTMLInputElement) {
            paramCustomFieldInput.disabled = !isCustom;
            paramCustomFieldInput.required = isCustom;
        }
    };

    const syncParameterVisibility = (resetDefaultDays = false) => {
        if (!(ruleTypeSelect instanceof HTMLSelectElement)) {
            return;
        }
        const selectedOption = ruleTypeSelect.options[ruleTypeSelect.selectedIndex];
        const mode = selectedOption ? (selectedOption.getAttribute('data-param-mode') || 'none') : 'none';
        const defaultDays = selectedOption ? (selectedOption.getAttribute('data-default-days') || '0') : '0';
        const minDays = selectedOption ? (selectedOption.getAttribute('data-min-days') || '0') : '0';

        const isDays = mode === 'days';
        if (paramDaysWrap instanceof HTMLElement) {
            paramDaysWrap.hidden = !isDays;
        }
        if (paramDaysInput instanceof HTMLInputElement) {
            paramDaysInput.disabled = !isDays;
            paramDaysInput.min = minDays;
            if (isDays && (resetDefaultDays || paramDaysInput.value.trim() === '')) {
                paramDaysInput.value = defaultDays;
            }
        }

        const isField = mode === 'field';
        if (paramFieldWrap instanceof HTMLElement) {
            paramFieldWrap.hidden = !isField;
        }
        if (paramFieldSelect instanceof HTMLSelectElement) {
            paramFieldSelect.disabled = !isField;
        }
        syncCustomFieldVisibility(isField);

        const isExposure = mode === 'exposure_safeguards';
        if (paramExposureWrap instanceof HTMLElement) {
            paramExposureWrap.hidden = !isExposure;
            setGroupDisabled(paramExposureWrap, !isExposure);
        }

        if (ruleTypeHidden instanceof HTMLInputElement) {
            ruleTypeHidden.value = ruleTypeSelect.value;
        }
    };

    const setFieldSelectorValue = (fieldKey) => {
        if (!(paramFieldSelect instanceof HTMLSelectElement)) return;
        const normalized = (fieldKey || 'core:asset_tag').trim();
        const matchingOption = Array.from(paramFieldSelect.options).find((opt) => opt.value === normalized);

        if (matchingOption) {
            paramFieldSelect.value = normalized;
            if (paramCustomFieldInput instanceof HTMLInputElement) {
                paramCustomFieldInput.value = '';
            }
        } else if (normalized.startsWith('attr:')) {
            paramFieldSelect.value = '__custom__';
            if (paramCustomFieldInput instanceof HTMLInputElement) {
                paramCustomFieldInput.value = normalized.slice(5);
            }
        } else {
            paramFieldSelect.value = 'core:asset_tag';
            if (paramCustomFieldInput instanceof HTMLInputElement) {
                paramCustomFieldInput.value = '';
            }
        }
    };

    if (ruleTypeSelect instanceof HTMLSelectElement) {
        ruleTypeSelect.addEventListener('change', () => syncParameterVisibility(true));
    }
    if (paramFieldSelect instanceof HTMLSelectElement) {
        paramFieldSelect.addEventListener('change', () => {
            const selectedOption = ruleTypeSelect instanceof HTMLSelectElement
                ? ruleTypeSelect.options[ruleTypeSelect.selectedIndex]
                : null;
            const mode = selectedOption ? (selectedOption.getAttribute('data-param-mode') || 'none') : 'none';
            syncCustomFieldVisibility(mode === 'field');
        });
    }

    root.addEventListener('click', (event) => {
        const createBtn = event.target instanceof Element ? event.target.closest('[data-cmdb-rule-create]') : null;
        if (createBtn) {
            form.action = '/cmdb/health/rules';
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
                ruleTypeSelect.value = 'missing_field';
            }
            if (severitySelect instanceof HTMLSelectElement) severitySelect.value = 'warning';
            if (filterStatusSelect instanceof HTMLSelectElement) filterStatusSelect.value = '';
            setCheckboxGroupValues(filterTypesGroup, []);
            if (descriptionInput instanceof HTMLTextAreaElement) descriptionInput.value = '';
            if (activeCheckbox instanceof HTMLInputElement) activeCheckbox.checked = true;
            if (paramDaysInput instanceof HTMLInputElement) paramDaysInput.value = '180';
            setFieldSelectorValue('core:asset_tag');
            if (paramMinCritSelect instanceof HTMLSelectElement) paramMinCritSelect.value = 'high';
            setCheckboxGroupValues(paramExposuresGroup, ['internet_exposed', 'dmz']);
            setCheckboxGroupValues(paramSafeguardsGroup, ['owner', 'baseline', 'access_control_classified']);
            syncParameterVisibility(false);
            return;
        }

        const editBtn = event.target instanceof Element ? event.target.closest('[data-cmdb-rule-edit]') : null;
        if (editBtn) {
            const ruleId = editBtn.getAttribute('data-rule-id') || '';
            const isSystem = editBtn.getAttribute('data-rule-system') === '1';

            form.action = '/cmdb/health/rules/' + encodeURIComponent(ruleId);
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
                ruleTypeSelect.value = editBtn.getAttribute('data-rule-type') || 'missing_owner';
                ruleTypeSelect.disabled = isSystem;
            }
            if (severitySelect instanceof HTMLSelectElement) {
                severitySelect.value = editBtn.getAttribute('data-rule-severity') || 'warning';
            }
            if (filterStatusSelect instanceof HTMLSelectElement) {
                filterStatusSelect.value = editBtn.getAttribute('data-rule-filter-status') || '';
            }
            setCheckboxGroupValues(filterTypesGroup, parseJsonList(editBtn.getAttribute('data-rule-filter-types')));
            if (descriptionInput instanceof HTMLTextAreaElement) {
                descriptionInput.value = editBtn.getAttribute('data-rule-description') || '';
            }
            if (activeCheckbox instanceof HTMLInputElement) {
                activeCheckbox.checked = editBtn.getAttribute('data-rule-active') === '1';
            }
            if (paramDaysInput instanceof HTMLInputElement) {
                paramDaysInput.value = editBtn.getAttribute('data-rule-param-days') || '0';
            }
            setFieldSelectorValue(editBtn.getAttribute('data-rule-param-field') || 'core:asset_tag');
            if (paramMinCritSelect instanceof HTMLSelectElement) {
                paramMinCritSelect.value = editBtn.getAttribute('data-rule-param-min-crit') || 'high';
            }
            setCheckboxGroupValues(paramExposuresGroup, parseJsonList(editBtn.getAttribute('data-rule-param-exposures')));
            setCheckboxGroupValues(paramSafeguardsGroup, parseJsonList(editBtn.getAttribute('data-rule-param-safeguards')));
            syncParameterVisibility(false);
        }
    });

    syncParameterVisibility(false);
}
