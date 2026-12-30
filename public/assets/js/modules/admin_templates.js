/**
 * ServiceAnker – Admin Ticket-Vorlagen & Visueller Formular-/Workflow-Designer
 *
 * Steuert Prioritätsmatrix-Vorschau, Auto-Slug, Vorlagentyp-Umschaltung,
 * Service-Center-Kategoriefilter, Zusatzfelder-Builder, DAG-Workflow-Builder
 * sowie automatische Teilaufgaben.
 */
import { t } from './i18n.js';

const IMPACT_WEIGHTS = {
    low: 1,
    medium: 2,
    high: 3,
    critical: 4,
};

const URGENCY_WEIGHTS = {
    low: 1,
    medium: 2,
    high: 3,
    critical: 4,
};

function getStepTypeLabel(type) {
    const map = {
        approval: 'admin_templates.step_type_approval',
        sub_request: 'admin_templates.step_type_sub_request',
        subtask: 'admin_templates.step_type_subtask',
        webhook: 'admin_templates.step_type_webhook',
    };
    return map[type] ? t(map[type]) : type;
}

function parseJsonData(raw, fallback) {
    if (!raw || typeof raw !== 'string') {
        return fallback;
    }
    try {
        const parsed = JSON.parse(raw);
        return parsed !== null && parsed !== undefined ? parsed : fallback;
    } catch {
        return fallback;
    }
}

function slugifyHyphen(text) {
    return String(text || '')
        .toLowerCase()
        .replace(/ä/g, 'ae')
        .replace(/ö/g, 'oe')
        .replace(/ü/g, 'ue')
        .replace(/ß/g, 'ss')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
}

function slugifyUnderscore(text) {
    return String(text || '')
        .toLowerCase()
        .replace(/ä/g, 'ae')
        .replace(/ö/g, 'oe')
        .replace(/ü/g, 'ue')
        .replace(/ß/g, 'ss')
        .replace(/[^a-z0-9_]+/g, '_')
        .replace(/^_+|_+$/g, '');
}

function setVisible(el, visible) {
    if (!el) return;
    el.classList.toggle('is-hidden', !visible);
}

export function initAdminTemplates() {
    const form = document.querySelector('[data-admin-template-form]');
    if (!form) {
        return;
    }

    const isEdit = form.getAttribute('data-is-edit') === '1';
    let isAutoSlug = !isEdit;

    const schemaInput = document.getElementById('form_schema_json');
    const workflowInput = document.getElementById('workflow_definition_json');
    const subtasksInput = document.getElementById('subtask_templates_json');

    let fields = parseJsonData(
        form.getAttribute('data-initial-schema') || (schemaInput ? schemaInput.value : ''),
        []
    );
    if (!Array.isArray(fields)) {
        fields = [];
    }

    const rawWorkflowDef = parseJsonData(
        form.getAttribute('data-initial-workflow') || (workflowInput ? workflowInput.value : ''),
        null
    );
    let workflowSteps = [];
    if (rawWorkflowDef) {
        if (Array.isArray(rawWorkflowDef.steps)) {
            workflowSteps = rawWorkflowDef.steps;
        } else if (Array.isArray(rawWorkflowDef)) {
            workflowSteps = rawWorkflowDef;
        }
    }

    let subtasks = parseJsonData(
        form.getAttribute('data-initial-subtasks') || (subtasksInput ? subtasksInput.value : ''),
        []
    );
    if (!Array.isArray(subtasks)) {
        subtasks = [];
    }

    // DOM-Referenzen
    const nameInput = document.getElementById('name');
    const slugInput = document.getElementById('slug');
    const impactSelect = document.getElementById('default_impact');
    const urgencySelect = document.getElementById('default_urgency');
    const priorityBadge = document.getElementById('priority-preview-badge');

    const typeIncident = document.getElementById('type_incident');
    const typeChange = document.getElementById('type_change');
    const approvalSection = document.getElementById('section-approval');
    const intakeAreaSection = document.getElementById('section-incident-intake-area');
    const changeDefaultsSection = document.getElementById('section-change-defaults');
    const workflowSection = document.getElementById('section-workflow-builder');
    const requiresApprovalCheckbox = document.getElementById('requires_approval');
    const titlePrefixInput = document.getElementById('default_title_prefix');

    const scSelect = document.getElementById('default_service_center_id');
    const catSelect = document.getElementById('category');

    const fieldsContainer = document.getElementById('fields-container');
    const fieldRowTemplate = document.getElementById('field-row-template');
    const noFieldsNotice = document.getElementById('no-fields-notice');
    const btnAddField = document.getElementById('btn-add-field');

    const wfContainer = document.getElementById('workflow-steps-container');
    const wfStepTemplate = document.getElementById('workflow-step-template');
    const noStepsNotice = document.getElementById('no-steps-notice');
    const btnAddWorkflowStep = document.getElementById('btn-add-workflow-step');

    const subtasksContainer = document.getElementById('subtasks-container');
    const subtaskRowTemplate = document.getElementById('subtask-row-template');
    const noSubtasksNotice = document.getElementById('no-subtasks-notice');
    const btnAddSubtask = document.getElementById('btn-add-subtask');

    // 1. Prioritäts-Matrix Vorschau
    function updateCalculatedPriority() {
        if (!impactSelect || !urgencySelect || !priorityBadge) {
            return;
        }
        const wImpact = IMPACT_WEIGHTS[impactSelect.value] || 1;
        const wUrgency = URGENCY_WEIGHTS[urgencySelect.value] || 2;
        const score = wImpact + wUrgency;

        if (score >= 7) {
            priorityBadge.textContent = t('admin_templates.priority_p1');
            priorityBadge.className = 'badge badge-priority-p1';
        } else if (score >= 5) {
            priorityBadge.textContent = t('admin_templates.priority_p2');
            priorityBadge.className = 'badge badge-priority-p2';
        } else if (score >= 3) {
            priorityBadge.textContent = t('admin_templates.priority_p3');
            priorityBadge.className = 'badge badge-priority-p3';
        } else {
            priorityBadge.textContent = t('admin_templates.priority_p4');
            priorityBadge.className = 'badge badge-priority-p4';
        }
    }

    // 2. Auto-Slug
    if (nameInput && slugInput) {
        nameInput.addEventListener('input', () => {
            if (!isAutoSlug) return;
            slugInput.value = slugifyHyphen(nameInput.value);
        });
        slugInput.addEventListener('input', () => {
            isAutoSlug = false;
        });
    }

    if (impactSelect) {
        impactSelect.addEventListener('change', updateCalculatedPriority);
    }
    if (urgencySelect) {
        urgencySelect.addEventListener('change', updateCalculatedPriority);
    }

    // 3. Vorlagentyp & Genehmigungs-Umschaltung
    function updateTypeVisibility() {
        const isIncident = Boolean(typeIncident && typeIncident.checked);
        const isChange = Boolean(typeChange && typeChange.checked);
        const isApprChecked = Boolean(requiresApprovalCheckbox && requiresApprovalCheckbox.checked);

        setVisible(changeDefaultsSection, isChange);
        setVisible(approvalSection, !isIncident);
        setVisible(intakeAreaSection, isIncident);
        setVisible(workflowSection, !isIncident && isApprChecked);
        if (catSelect) {
            catSelect.required = !isIncident;
        }

        if (titlePrefixInput && !titlePrefixInput.value) {
            if (isIncident) {
                titlePrefixInput.placeholder = t('admin_templates.prefix_incident');
            } else if (isChange) {
                titlePrefixInput.placeholder = t('admin_templates.prefix_change');
            } else {
                titlePrefixInput.placeholder = t('admin_templates.prefix_request');
            }
        }
    }

    form.querySelectorAll('input[name="template_type"]').forEach((radio) => {
        radio.addEventListener('change', updateTypeVisibility);
    });

    if (requiresApprovalCheckbox) {
        requiresApprovalCheckbox.addEventListener('change', updateTypeVisibility);
    }

    // 4. Kategorie-Filter nach Service-Center
    function filterCategoriesByServiceCenter() {
        if (!catSelect || catSelect.tagName !== 'SELECT') {
            return;
        }
        const selectedScId = scSelect ? scSelect.value : '';
        const currentVal = catSelect.value;
        let hasCurrentVisible = false;

        for (let i = 0; i < catSelect.options.length; i++) {
            const opt = catSelect.options[i];
            if (!opt.value) continue;

            const isGlobal = opt.getAttribute('data-global') === '1';
            const centersStr = opt.getAttribute('data-centers') || '';
            const centers = centersStr ? centersStr.split(',') : [];

            const visible = !selectedScId || isGlobal || centers.includes(selectedScId);
            opt.hidden = !visible;
            opt.disabled = !visible;

            if (visible && opt.value === currentVal) {
                hasCurrentVisible = true;
            }
        }

        if (!hasCurrentVisible && currentVal) {
            catSelect.value = '';
        }
    }

    if (scSelect) {
        scSelect.addEventListener('change', filterCategoriesByServiceCenter);
    }

    // 5. Hilfsfunktionen für Abhängigkeits-Dropdowns
    function populateCustomFieldSelect(selectElem, excludeKey, selectedValue) {
        if (!selectElem) return;
        const currentVal =
            selectedValue !== undefined && selectedValue !== null
                ? String(selectedValue)
                : String(selectElem.value || '');
        selectElem.textContent = '';

        const defaultOpt = document.createElement('option');
        defaultOpt.value = '';
        defaultOpt.textContent =
            fields.length === 0
                ? t('admin_templates.no_custom_fields')
                : t('admin_templates.select_custom_field');
        selectElem.appendChild(defaultOpt);

        let foundSelected = false;
        fields.forEach((f) => {
            const key = f.key || f.name;
            if (!key) return;
            if (excludeKey && (key === excludeKey || f.key === excludeKey || f.name === excludeKey)) {
                return;
            }
            const opt = document.createElement('option');
            opt.value = key;
            opt.textContent = `${f.label || key} (${key})`;
            if (key === currentVal) {
                opt.selected = true;
                foundSelected = true;
            }
            selectElem.appendChild(opt);
        });

        if (currentVal && !foundSelected) {
            const customOpt = document.createElement('option');
            customOpt.value = currentVal;
            customOpt.textContent = t('admin_templates.custom_field_fallback', { key: currentVal });
            customOpt.selected = true;
            selectElem.appendChild(customOpt);
        }
    }

    function updateAllDependencyDropdowns() {
        if (fieldsContainer) {
            const fieldRows = fieldsContainer.querySelectorAll('.adm-tpl-field-item');
            fieldRows.forEach((rowEl, idx) => {
                const field = fields[idx];
                if (!field) return;
                const sel = rowEl.querySelector('.field-depends-field');
                if (sel) {
                    const currentSelected =
                        field.depends_on && field.depends_on.field !== undefined
                            ? field.depends_on.field
                            : sel.value;
                    populateCustomFieldSelect(sel, field.key || field.name, currentSelected);
                }
            });
        }

        if (wfContainer) {
            const stepRows = wfContainer.querySelectorAll('.adm-tpl-step-item');
            stepRows.forEach((rowEl, idx) => {
                const step = workflowSteps[idx];
                if (!step) return;
                const sel = rowEl.querySelector('.step-cond-field');
                if (sel) {
                    const currentSelected =
                        step.condition && step.condition.field !== undefined
                            ? step.condition.field
                            : sel.value;
                    populateCustomFieldSelect(sel, null, currentSelected);
                }
            });
        }
    }

    // 6. Zusatzfelder-Builder
    function renderFields() {
        if (!fieldsContainer || !fieldRowTemplate) return;
        fieldsContainer.textContent = '';

        if (fields.length === 0) {
            setVisible(noFieldsNotice, true);
            return;
        }
        setVisible(noFieldsNotice, false);

        fields.forEach((field, index) => {
            const clone = fieldRowTemplate.content.cloneNode(true);
            const row = clone.querySelector('.adm-tpl-field-item');
            if (!row) return;

            row.querySelector('.field-index-badge').textContent = t('admin_templates.field_badge', { num: index + 1 });
            row.querySelector('.field-key').value = field.key || field.name || '';
            row.querySelector('.field-label').value = field.label || '';
            row.querySelector('.field-type').value = field.type || 'text';
            row.querySelector('.field-placeholder').value = field.placeholder || '';
            row.querySelector('.field-required').checked = Boolean(field.required);

            const optionsGroup = row.querySelector('.field-options-group');
            const optionsInput = row.querySelector('.field-options');
            const cmdbCiGroup = row.querySelector('.field-cmdb-ci-group');
            const ciTypeSelect = row.querySelector('.field-ci-type');
            const cmdbAttrGroup = row.querySelector('.field-cmdb-attr-group');
            const sourceCiInput = row.querySelector('.field-source-ci');
            const ciAttrInput = row.querySelector('.field-ci-attribute');
            const readOnlyCheck = row.querySelector('.field-read-only');

            const updateTypeGroups = (type) => {
                setVisible(optionsGroup, type === 'select');
                setVisible(cmdbCiGroup, type === 'cmdb_ci');
                setVisible(cmdbAttrGroup, type === 'cmdb_attribute');
            };
            updateTypeGroups(field.type || 'text');

            if (field.type === 'select') {
                optionsInput.value = Array.isArray(field.options)
                    ? field.options.join(', ')
                    : field.options || '';
            }
            if (field.ci_type) {
                ciTypeSelect.value = field.ci_type;
            }
            if (field.source_field) {
                sourceCiInput.value = field.source_field;
            }
            if (field.ci_attribute) {
                ciAttrInput.value = field.ci_attribute;
            }
            readOnlyCheck.checked = Boolean(field.read_only);

            const dependsCheck = row.querySelector('.field-depends-enabled');
            const dependsGroup = row.querySelector('.field-depends-group');
            const dependsFieldSelect = row.querySelector('.field-depends-field');
            const dependsOpSelect = row.querySelector('.field-depends-operator');
            const dependsValInput = row.querySelector('.field-depends-value');

            const savedDependsField =
                field.depends_on && typeof field.depends_on === 'object'
                    ? field.depends_on.field || ''
                    : '';
            populateCustomFieldSelect(dependsFieldSelect, field.key || field.name, savedDependsField);

            if (field.depends_on && typeof field.depends_on === 'object') {
                dependsCheck.checked = true;
                setVisible(dependsGroup, true);
                dependsFieldSelect.value = savedDependsField;
                dependsOpSelect.value = field.depends_on.operator || 'equals';
                dependsValInput.value =
                    field.depends_on.value !== undefined
                        ? Array.isArray(field.depends_on.value)
                            ? field.depends_on.value.join(', ')
                            : String(field.depends_on.value)
                        : '';
            } else {
                setVisible(dependsGroup, false);
            }

            const updateFieldDepends = () => {
                if (dependsCheck.checked) {
                    setVisible(dependsGroup, true);
                    field.depends_on = {
                        field: dependsFieldSelect.value.trim(),
                        operator: dependsOpSelect.value,
                        value: dependsValInput.value,
                    };
                } else {
                    setVisible(dependsGroup, false);
                    field.depends_on = null;
                }
            };

            dependsCheck.addEventListener('change', updateFieldDepends);
            dependsFieldSelect.addEventListener('change', updateFieldDepends);
            dependsOpSelect.addEventListener('change', updateFieldDepends);
            dependsValInput.addEventListener('input', updateFieldDepends);

            row.querySelector('.field-label').addEventListener('input', (e) => {
                field.label = e.target.value;
                const keyInput = row.querySelector('.field-key');
                if (!field._customKey && (!field.key || field.key.startsWith('field_'))) {
                    const slug = slugifyUnderscore(e.target.value);
                    if (slug) {
                        field.key = slug;
                        field.name = slug;
                        keyInput.value = slug;
                    }
                }
                updateAllDependencyDropdowns();
            });

            row.querySelector('.field-key').addEventListener('input', (e) => {
                field._customKey = true;
                field.key = e.target.value;
                field.name = e.target.value;
                updateAllDependencyDropdowns();
            });

            row.querySelector('.field-type').addEventListener('change', (e) => {
                field.type = e.target.value;
                updateTypeGroups(e.target.value);
            });

            row.querySelector('.field-placeholder').addEventListener('input', (e) => {
                field.placeholder = e.target.value;
            });

            row.querySelector('.field-required').addEventListener('change', (e) => {
                field.required = e.target.checked;
            });

            optionsInput.addEventListener('input', (e) => {
                field.options = e.target.value
                    .split(/[\r\n,]+/)
                    .map((s) => s.trim())
                    .filter((s) => s.length > 0);
            });

            ciTypeSelect.addEventListener('change', (e) => {
                field.ci_type = e.target.value || null;
            });

            sourceCiInput.addEventListener('input', (e) => {
                field.source_field = e.target.value.trim();
            });

            ciAttrInput.addEventListener('input', (e) => {
                field.ci_attribute = e.target.value.trim();
            });

            readOnlyCheck.addEventListener('change', (e) => {
                field.read_only = e.target.checked;
            });

            row.querySelector('.delete-field-btn').addEventListener('click', () => {
                fields.splice(index, 1);
                renderFields();
                updateAllDependencyDropdowns();
            });

            fieldsContainer.appendChild(clone);
        });
    }

    if (btnAddField) {
        btnAddField.addEventListener('click', () => {
            const nextNum = fields.length + 1;
            fields.push({
                key: 'field_' + nextNum,
                name: 'field_' + nextNum,
                label: t('admin_templates.field_badge', { num: nextNum }),
                type: 'text',
                required: false,
                placeholder: '',
                options: [],
                depends_on: null,
                ci_type: null,
                source_field: null,
                ci_attribute: null,
                read_only: false,
            });
            renderFields();
            updateAllDependencyDropdowns();
        });
    }

    // 7. DAG Workflow-Builder
    function renderStepDependencyChips(rowEl, step, stepIndex) {
        const dependsList = rowEl.querySelector('.step-depends-list');
        const dependsEmpty = rowEl.querySelector('.step-depends-empty');
        if (!dependsList || !dependsEmpty) return;

        dependsList.textContent = '';
        const otherSteps = workflowSteps.filter((_s, i) => i !== stepIndex);
        if (otherSteps.length === 0) {
            setVisible(dependsEmpty, true);
            return;
        }
        setVisible(dependsEmpty, false);

        otherSteps.forEach((other, otherIdx) => {
            const depKey = other.step_key || `step_${other.step_number || otherIdx + 1}`;
            const lbl = document.createElement('label');
            lbl.className = 'adm-tpl-dep-chip';

            const chk = document.createElement('input');
            chk.type = 'checkbox';
            chk.value = depKey;
            chk.checked = Array.isArray(step.depends_on) && step.depends_on.includes(depKey);
            chk.addEventListener('change', () => {
                if (!Array.isArray(step.depends_on)) {
                    step.depends_on = [];
                }
                if (chk.checked) {
                    if (!step.depends_on.includes(depKey)) {
                        step.depends_on.push(depKey);
                    }
                } else {
                    step.depends_on = step.depends_on.filter((k) => k !== depKey);
                }
            });

            const span = document.createElement('span');
            span.textContent = `${other.name || depKey} [${depKey}]`;

            lbl.appendChild(chk);
            lbl.appendChild(span);
            dependsList.appendChild(lbl);
        });
    }

    function refreshAllStepDependencyChips() {
        if (!wfContainer) return;
        const stepRows = wfContainer.querySelectorAll('.adm-tpl-step-item');
        stepRows.forEach((rowEl, idx) => {
            const step = workflowSteps[idx];
            if (step) {
                renderStepDependencyChips(rowEl, step, idx);
            }
        });
    }

    function renderWorkflowSteps() {
        if (!wfContainer || !wfStepTemplate) return;
        wfContainer.textContent = '';

        if (workflowSteps.length === 0) {
            setVisible(noStepsNotice, true);
            return;
        }
        setVisible(noStepsNotice, false);

        workflowSteps.forEach((step, index) => {
            const clone = wfStepTemplate.content.cloneNode(true);
            const row = clone.querySelector('.adm-tpl-step-item');
            if (!row) return;

            step.step_number = index + 1;
            step.step_key = step.step_key || `step_${index + 1}`;
            step.step_type = step.step_type || 'approval';
            if (!Array.isArray(step.depends_on)) {
                step.depends_on = [];
            }
            if (step.is_visible_to_requester === undefined) {
                step.is_visible_to_requester = true;
            }

            row.querySelector('.step-index-badge').textContent = t('admin_templates.step_badge', { num: index + 1 });
            row.querySelector('.step-key').value = step.step_key;
            row.querySelector('.step-type').value = step.step_type;
            row.querySelector('.step-name').value = step.name || t('admin_templates.step_badge', { num: index + 1 });
            row.querySelector('.step-visible-requester').checked = Boolean(step.is_visible_to_requester);

            const updateTypeConfig = (type) => {
                setVisible(row.querySelector('.step-type-config-approval'), type === 'approval');
                setVisible(row.querySelector('.step-type-config-subrequest'), type === 'sub_request');
                setVisible(row.querySelector('.step-type-config-subtask'), type === 'subtask');
                setVisible(row.querySelector('.step-type-config-webhook'), type === 'webhook');
                row.querySelector('.step-type-badge').textContent = getStepTypeLabel(type);
            };
            updateTypeConfig(step.step_type);

            // Approval Config
            row.querySelector('.step-approver-source').value = step.approver_source || 'role';
            row.querySelector('.step-role-slug').value = step.role_slug || 'approver';
            row.querySelector('.step-source-ci-field').value = step.source_ci_field || '';
            row.querySelector('.step-user-id').value = step.user_id || '';
            row.querySelector('.step-deputy-user-id').value = step.deputy_user_id || '';
            row.querySelector('.step-position-id').value = step.position_id || '';
            row.querySelector('.step-custom-group-id').value = step.custom_group_id || '';
            row.querySelector('.step-ldap-group-name').value = step.ldap_group_name || '';
            row.querySelector('.step-auto-approve').checked = Boolean(step.auto_approve_if_requester);

            const roleConfig = row.querySelector('.step-role-config');
            const ciConfig = row.querySelector('.step-ci-config');
            const userConfig = row.querySelector('.step-user-config');
            const deputyConfig = row.querySelector('.step-deputy-config');
            const posConfig = row.querySelector('.step-position-config');
            const groupConfig = row.querySelector('.step-custom-group-config');
            const ldapConfig = row.querySelector('.step-ldap-group-config');

            const updateSourceConfig = (source) => {
                setVisible(roleConfig, source === 'role');
                setVisible(ciConfig, source === 'ci_owner');
                setVisible(userConfig, source === 'user');
                setVisible(deputyConfig, source === 'user');
                setVisible(posConfig, source === 'irm_position');
                setVisible(groupConfig, source === 'custom_group');
                setVisible(ldapConfig, source === 'ldap_group');
            };
            updateSourceConfig(step.approver_source || 'role');

            // Sub-Request Config
            const subReqTpl = row.querySelector('.step-subrequest-template');
            const subReqTitle = row.querySelector('.step-subrequest-title');
            if (subReqTpl) subReqTpl.value = step.sub_request_catalog_item_id || '';
            if (subReqTitle) subReqTitle.value = step.sub_request_title_template || '';

            // Subtask Config
            const subtaskTitle = row.querySelector('.step-subtask-title');
            const subtaskGroup = row.querySelector('.step-subtask-group');
            if (subtaskTitle) subtaskTitle.value = step.subtask_title || '';
            if (subtaskGroup) subtaskGroup.value = step.subtask_assigned_group || '';

            // Webhook Config
            const webhookEvent = row.querySelector('.step-webhook-event');
            if (webhookEvent) webhookEvent.value = step.webhook_event || '';

            // DAG Voraussetzungen
            renderStepDependencyChips(row, step, index);

            // Bedingung
            const condEnabled = row.querySelector('.step-cond-enabled');
            const condGroup = row.querySelector('.step-cond-group');
            const condFieldSelect = row.querySelector('.step-cond-field');
            const condOp = row.querySelector('.step-cond-operator');
            const condVal = row.querySelector('.step-cond-value');

            const savedCondField =
                step.condition && typeof step.condition === 'object' ? step.condition.field || '' : '';
            populateCustomFieldSelect(condFieldSelect, null, savedCondField);

            if (step.condition && typeof step.condition === 'object') {
                condEnabled.checked = true;
                setVisible(condGroup, true);
                condFieldSelect.value = savedCondField;
                condOp.value = step.condition.operator || 'equals';
                condVal.value = step.condition.value !== undefined ? String(step.condition.value) : '';
            } else {
                setVisible(condGroup, false);
            }

            const updateCondition = () => {
                if (condEnabled.checked) {
                    setVisible(condGroup, true);
                    step.condition = {
                        field: condFieldSelect.value.trim(),
                        operator: condOp.value,
                        value: condVal.value,
                    };
                } else {
                    setVisible(condGroup, false);
                    step.condition = null;
                }
            };

            condEnabled.addEventListener('change', updateCondition);
            condFieldSelect.addEventListener('change', updateCondition);
            condOp.addEventListener('change', updateCondition);
            condVal.addEventListener('input', updateCondition);

            row.querySelector('.step-name').addEventListener('input', (e) => {
                step.name = e.target.value;
                const keyInput = row.querySelector('.step-key');
                if (!step._customKey && (!step.step_key || step.step_key.startsWith('step_'))) {
                    const slug = slugifyUnderscore(e.target.value);
                    if (slug) {
                        const prevKey = step.step_key;
                        step.step_key = slug;
                        keyInput.value = slug;
                        workflowSteps.forEach((other) => {
                            if (Array.isArray(other.depends_on)) {
                                other.depends_on = other.depends_on.map((k) => (k === prevKey ? slug : k));
                            }
                        });
                    }
                }
                refreshAllStepDependencyChips();
            });

            row.querySelector('.step-key').addEventListener('input', (e) => {
                const prevKey = step.step_key;
                const nextKey = e.target.value.trim();
                step._customKey = true;
                step.step_key = nextKey;
                if (prevKey && nextKey && prevKey !== nextKey) {
                    workflowSteps.forEach((other) => {
                        if (Array.isArray(other.depends_on)) {
                            other.depends_on = other.depends_on.map((k) => (k === prevKey ? nextKey : k));
                        }
                    });
                }
                refreshAllStepDependencyChips();
            });

            row.querySelector('.step-type').addEventListener('change', (e) => {
                step.step_type = e.target.value;
                updateTypeConfig(e.target.value);
            });

            row.querySelector('.step-visible-requester').addEventListener('change', (e) => {
                step.is_visible_to_requester = e.target.checked;
            });

            row.querySelector('.step-approver-source').addEventListener('change', (e) => {
                step.approver_source = e.target.value;
                updateSourceConfig(e.target.value);
            });

            row.querySelector('.step-role-slug').addEventListener('input', (e) => {
                step.role_slug = e.target.value;
            });
            row.querySelector('.step-source-ci-field').addEventListener('input', (e) => {
                step.source_ci_field = e.target.value;
            });
            row.querySelector('.step-user-id').addEventListener('change', (e) => {
                step.user_id = e.target.value ? parseInt(e.target.value, 10) : null;
            });
            row.querySelector('.step-deputy-user-id').addEventListener('change', (e) => {
                step.deputy_user_id = e.target.value ? parseInt(e.target.value, 10) : null;
            });
            row.querySelector('.step-position-id').addEventListener('change', (e) => {
                step.position_id = e.target.value ? parseInt(e.target.value, 10) : null;
            });
            row.querySelector('.step-custom-group-id').addEventListener('change', (e) => {
                step.custom_group_id = e.target.value ? parseInt(e.target.value, 10) : null;
            });
            row.querySelector('.step-ldap-group-name').addEventListener('input', (e) => {
                step.ldap_group_name = e.target.value.trim() !== '' ? e.target.value.trim() : null;
            });
            row.querySelector('.step-auto-approve').addEventListener('change', (e) => {
                step.auto_approve_if_requester = e.target.checked;
            });

            if (subReqTpl) {
                subReqTpl.addEventListener('change', (e) => {
                    step.sub_request_catalog_item_id = e.target.value ? parseInt(e.target.value, 10) : null;
                });
            }
            if (subReqTitle) {
                subReqTitle.addEventListener('input', (e) => {
                    step.sub_request_title_template = e.target.value.trim() !== '' ? e.target.value : null;
                });
            }
            if (subtaskTitle) {
                subtaskTitle.addEventListener('input', (e) => {
                    step.subtask_title = e.target.value;
                });
            }
            if (subtaskGroup) {
                subtaskGroup.addEventListener('input', (e) => {
                    step.subtask_assigned_group = e.target.value;
                });
            }
            if (webhookEvent) {
                webhookEvent.addEventListener('input', (e) => {
                    step.webhook_event = e.target.value;
                });
            }

            row.querySelector('.delete-step-btn').addEventListener('click', () => {
                const removedKey = step.step_key;
                workflowSteps.splice(index, 1);
                if (removedKey) {
                    workflowSteps.forEach((other) => {
                        if (Array.isArray(other.depends_on)) {
                            other.depends_on = other.depends_on.filter((k) => k !== removedKey);
                        }
                    });
                }
                renderWorkflowSteps();
            });

            wfContainer.appendChild(clone);
        });
    }

    if (btnAddWorkflowStep) {
        btnAddWorkflowStep.addEventListener('click', () => {
            const nextNum = workflowSteps.length + 1;
            workflowSteps.push({
                step_number: nextNum,
                step_key: `step_${nextNum}`,
                name: t('admin_templates.step_badge', { num: nextNum }),
                step_type: 'approval',
                depends_on: [],
                is_visible_to_requester: true,
                approver_source: 'role',
                role_slug: 'approver',
                source_ci_field: null,
                auto_approve_if_requester: true,
                condition: null,
                user_id: null,
                deputy_user_id: null,
                position_id: null,
                custom_group_id: null,
                ldap_group_name: null,
                sub_request_catalog_item_id: null,
                sub_request_title_template: null,
                subtask_assigned_group: 'Desktop Support',
                subtask_title: t('admin_templates.subtask_default_title', { num: nextNum }),
                webhook_event: 'workflow.action',
            });
            renderWorkflowSteps();
        });
    }

    // 8. Automatische Teilaufgaben (Sub-Tasks)
    function renderSubtasks() {
        if (!subtasksContainer || !subtaskRowTemplate) return;
        subtasksContainer.textContent = '';

        if (subtasks.length === 0) {
            setVisible(noSubtasksNotice, true);
            return;
        }
        setVisible(noSubtasksNotice, false);

        subtasks.forEach((st, index) => {
            const clone = subtaskRowTemplate.content.cloneNode(true);
            const row = clone.querySelector('.adm-tpl-subtask-item');
            if (!row) return;

            const titleInput = row.querySelector('.subtask-title');
            titleInput.value = st.title || '';
            titleInput.addEventListener('input', (e) => {
                st.title = e.target.value;
            });

            const groupInput = row.querySelector('.subtask-group');
            groupInput.value = st.assigned_group || '';
            groupInput.addEventListener('input', (e) => {
                st.assigned_group = e.target.value;
            });

            row.querySelector('.delete-subtask-btn').addEventListener('click', () => {
                subtasks.splice(index, 1);
                renderSubtasks();
            });

            subtasksContainer.appendChild(clone);
        });
    }

    if (btnAddSubtask) {
        btnAddSubtask.addEventListener('click', () => {
            subtasks.push({
                title: '',
                assigned_group: '1st-Level Support',
            });
            renderSubtasks();
            const inputs = subtasksContainer ? subtasksContainer.querySelectorAll('.subtask-title') : [];
            if (inputs.length > 0) {
                inputs[inputs.length - 1].focus();
            }
        });
    }

    // 9. Formular-Submit: JSON-Serialisierung
    form.addEventListener('submit', () => {
        if (schemaInput) {
            schemaInput.value = JSON.stringify(fields);
        }
        if (workflowInput) {
            workflowInput.value =
                workflowSteps.length > 0 ? JSON.stringify({ steps: workflowSteps }) : '';
        }
        if (subtasksInput) {
            const validSubtasks = subtasks.filter((s) => s.title && String(s.title).trim() !== '');
            subtasksInput.value = JSON.stringify(validSubtasks);
        }
    });

    // Initialer Aufbau
    updateCalculatedPriority();
    updateTypeVisibility();
    renderFields();
    renderWorkflowSteps();
    renderSubtasks();
    updateAllDependencyDropdowns();
    filterCategoriesByServiceCenter();
}
