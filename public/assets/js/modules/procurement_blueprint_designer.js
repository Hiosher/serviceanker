/**
 * ServiceAnker – Visueller Prozess- & Formular-Designer für Beschaffungs-Blueprints
 *
 * Steuert Governance-Felder (Schritt 2), Intake-Fragebogen (Schritt 3),
 * mehrstufige Phasen & Prüf-Gates inkl. DAG-Abhängigkeitseditor, Bedingungs-Builder
 * sowie den bidirektionalen JSON-Code-Editor.
 */

import { confirm, toast } from './modal.js';
import { t } from './i18n.js';

const SVG_ICONS = {
    arrowUp: '<svg class="icon" viewBox="0 0 24 24" width="14" height="14" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><polyline points="18 15 12 9 6 15"/></svg>',
    arrowDown: '<svg class="icon" viewBox="0 0 24 24" width="14" height="14" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>',
    arrowRight: '<svg class="icon" viewBox="0 0 24 24" width="16" height="16" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>',
    help: '<svg class="icon" viewBox="0 0 24 24" width="13" height="13" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
    branch: '<svg class="icon" viewBox="0 0 24 24" width="14" height="14" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><line x1="6" y1="3" x2="6" y2="15"/><circle cx="18" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="M18 9a9 9 0 0 1-9 9"/></svg>',
    sliders: '<svg class="icon" viewBox="0 0 24 24" width="14" height="14" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/></svg>',
    close: '<svg class="icon" viewBox="0 0 24 24" width="14" height="14" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>',
    chevronDown: '<svg class="icon" viewBox="0 0 24 24" width="14" height="14" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>',
    chevronRight: '<svg class="icon" viewBox="0 0 24 24" width="14" height="14" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>',
};

function esc(str) {
    return String(str === null || str === undefined ? '' : str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function parseJsonAttr(el, attr, fallback) {
    const raw = el.getAttribute(attr);
    if (!raw) return fallback;
    try {
        return JSON.parse(raw);
    } catch {
        return fallback;
    }
}

export function initProcurementBlueprintDesigner() {
    const form = document.getElementById('blueprint-designer-form');
    if (!form) return;

    let govSchema = parseJsonAttr(form, 'data-gov-schema', []);
    let intakeSchema = parseJsonAttr(form, 'data-intake-schema', []);
    let stagesDef = parseJsonAttr(form, 'data-stages-def', []);
    let pdfConfig = parseJsonAttr(form, 'data-pdf-config', {});

    const defaultStandardGovFields = parseJsonAttr(form, 'data-default-gov', []);
    const systemRoles = parseJsonAttr(form, 'data-roles', [
        { slug: 'admin', name: t('blueprint_designer.role_admin', {}, 'Administrator') },
        { slug: 'teamlead', name: t('blueprint_designer.role_teamlead', {}, 'Teamleiter') },
        { slug: 'agent', name: t('blueprint_designer.role_agent', {}, 'Agent') },
        { slug: 'approver', name: t('blueprint_designer.role_approver', {}, 'Genehmiger') },
        { slug: 'revisor', name: t('blueprint_designer.role_revisor', {}, 'Revisor / ISB / DSB') },
    ]);
    const systemUsers = parseJsonAttr(form, 'data-users', []);
    const systemSCs = parseJsonAttr(form, 'data-scs', []);
    const systemPositions = parseJsonAttr(form, 'data-positions', []);

    const govContainer = document.getElementById('gov-fields-container');
    const intakeContainer = document.getElementById('intake-fields-container');
    const stagesContainer = document.getElementById('stages-container');
    const outlineSidebar = document.getElementById('bp-outline-sidebar');
    const outlineBody = document.getElementById('bp-outline-body');
    const outlineList = document.getElementById('bp-outline-list');

    // Objektbasierter Einklappzustand bleibt auch bei Umsortierung von Phasen/Gates konsistent
    const COLLAPSIBLE_SECTION_IDS = ['bp-section-2', 'bp-section-3'];
    const collapsedSectionIds = new Set();
    const collapsedStageObjs = new WeakSet();
    const collapsedGateObjs = new WeakSet();

    let activeOutlineState = {
        sectionId: 'bp-section-1',
        stageIdx: null,
        gateIdx: null,
    };
    let focusOverrideTarget = null;
    let suppressScrollspyClearUntil = 0;
    let scrollspyRafId = null;

    const standardGovKeys = [
        'service_center_id',
        'business_owner',
        'functional_admin',
        'technical_owner',
        'estimated_users_count',
        'cost_center',
        'estimated_one_time_cost',
        'estimated_annual_cost',
    ];

    const permanentGovKeys = ['service_center_id', 'business_owner', 'functional_admin', 'technical_owner'];

    function isStandardGovKey(key) {
        return standardGovKeys.includes(key);
    }

    function isPermanentGovKey(key) {
        return permanentGovKeys.includes(key);
    }

    const STANDARD_PROCUREMENT_FIELDS = [
        {
            key: 'deployment_model',
            label: t('blueprint_designer.std_field_deployment_model', {}, 'Betriebsmodell (deployment_model)'),
            type: 'select',
            options: [
                { value: 'saas', label: t('blueprint_designer.opt_saas', {}, 'SaaS (Cloud)') },
                { value: 'on_premise', label: t('blueprint_designer.opt_on_premise', {}, 'On-Premise (Eigenbetrieb)') },
                { value: 'hybrid', label: t('blueprint_designer.opt_hybrid', {}, 'Hybrid') },
                { value: 'cloud_hosting', label: t('blueprint_designer.opt_cloud_hosting', {}, 'Cloud Hosting (IaaS/PaaS)') },
            ],
        },
        {
            key: 'target_ci_type',
            label: t('blueprint_designer.std_field_target_ci_type', {}, 'Inventar-Gerätetyp (target_ci_type)'),
            type: 'select',
            options: [
                { value: 'cloud_service', label: t('blueprint_designer.opt_cloud_service', {}, 'Cloud Service') },
                { value: 'software', label: t('blueprint_designer.opt_software', {}, 'Software / Anwendung') },
                { value: 'hardware', label: t('blueprint_designer.opt_hardware', {}, 'Hardware') },
                { value: 'service', label: t('blueprint_designer.opt_service', {}, 'IT-Service') },
            ],
        },
        {
            key: 'estimated_users_count',
            label: t('blueprint_designer.std_field_estimated_users', {}, 'Geschätzte Benutzeranzahl (estimated_users_count)'),
            type: 'number',
        },
        {
            key: 'estimated_annual_cost',
            label: t('blueprint_designer.std_field_estimated_annual_cost', {}, 'Geschätzte Jahreskosten (estimated_annual_cost)'),
            type: 'number',
        },
        {
            key: 'estimated_one_time_cost',
            label: t('blueprint_designer.std_field_estimated_one_time_cost', {}, 'Geschätzte Einmalkosten (estimated_one_time_cost)'),
            type: 'number',
        },
    ];

    const CONDITION_OPERATORS = [
        { value: 'equals', label: t('blueprint_designer.op_equals', {}, 'ist gleich (=)'), sym: '=' },
        { value: 'not_equals', label: t('blueprint_designer.op_not_equals', {}, 'ist ungleich (!=)'), sym: '!=' },
        { value: 'in', label: t('blueprint_designer.op_in', {}, 'ist einer von (Liste mit |)'), sym: t('blueprint_designer.op_in_sym', {}, 'in') },
        { value: 'not_in', label: t('blueprint_designer.op_not_in', {}, 'ist keiner von (Liste mit |)'), sym: t('blueprint_designer.op_not_in_sym', {}, 'nicht in') },
        { value: 'greater_than', label: t('blueprint_designer.op_gt', {}, 'größer als (>)'), sym: '>' },
        { value: 'greater_than_or_equal', label: t('blueprint_designer.op_gte', {}, 'größer oder gleich (>=)'), sym: '>=' },
        { value: 'less_than', label: t('blueprint_designer.op_lt', {}, 'kleiner als (<)'), sym: '<' },
        { value: 'less_than_or_equal', label: t('blueprint_designer.op_lte', {}, 'kleiner oder gleich (<=)'), sym: '<=' },
        { value: 'is_not_empty', label: t('blueprint_designer.op_not_empty', {}, 'ist ausgefüllt (nicht leer)'), sym: t('blueprint_designer.op_not_empty_sym', {}, 'ausgefüllt'), noValue: true },
        { value: 'is_empty', label: t('blueprint_designer.op_empty', {}, 'ist leer (nicht befüllt)'), sym: t('blueprint_designer.op_empty_sym', {}, 'leer'), noValue: true },
    ];

    function openModal(modalEl) {
        if (!modalEl) return;
        modalEl._previousFocus = document.activeElement;
        modalEl.style.display = 'flex';
        document.body.classList.add('sa-modal-open');
        const firstFocus = modalEl.querySelector('input:not([type="hidden"]), button, select');
        if (firstFocus && typeof firstFocus.focus === 'function') {
            firstFocus.focus();
        }
    }

    function closeModal(modalEl) {
        if (!modalEl) return;
        modalEl.style.display = 'none';
        const anyOpen = Array.from(document.querySelectorAll('.sa-modal-backdrop')).some(
            (el) => el.style.display !== 'none' && getComputedStyle(el).display !== 'none'
        );
        if (!anyOpen) {
            document.body.classList.remove('sa-modal-open');
        }
        if (modalEl._previousFocus && typeof modalEl._previousFocus.focus === 'function') {
            modalEl._previousFocus.focus();
        }
    }

    function normalizeCondition(rawCond) {
        if (!rawCond) return null;
        if (typeof rawCond === 'string') {
            const raw = rawCond.trim();
            if (raw.includes(':')) {
                const parts = raw.split(':');
                if (parts.length >= 3) {
                    const v = parts.slice(2).join(':').trim();
                    const op = parts[1].trim();
                    return {
                        field: parts[0].trim(),
                        operator: op,
                        value: (op === 'in' || op === 'not_in') && v.includes('|') ? v.split('|') : v,
                        match: 'all',
                        rules: [
                            {
                                field: parts[0].trim(),
                                operator: op,
                                value: (op === 'in' || op === 'not_in') && v.includes('|') ? v.split('|') : v,
                            },
                        ],
                    };
                }
            } else if (raw.indexOf('=') > 0) {
                const partsEq = raw.split('=');
                const r = {
                    field: partsEq[0].trim(),
                    operator: 'equals',
                    value: partsEq.slice(1).join('=').trim(),
                };
                return { ...r, match: 'all', rules: [r] };
            }
            return null;
        }
        if (typeof rawCond === 'object') {
            if (Array.isArray(rawCond.rules) && rawCond.rules.length > 0) {
                const matchMode = rawCond.match === 'any' ? 'any' : 'all';
                const normRules = rawCond.rules
                    .map((r) => {
                        if (!r || typeof r !== 'object') return null;
                        return {
                            field: String(r.field !== undefined && r.field !== null ? r.field : '').trim(),
                            operator: String(r.operator || 'equals').trim(),
                            value: r.value !== undefined && r.value !== null ? r.value : '',
                        };
                    })
                    .filter(Boolean);
                if (!normRules.length) return null;
                return {
                    field: normRules[0].field,
                    operator: normRules[0].operator,
                    value: normRules[0].value,
                    match: matchMode,
                    rules: normRules,
                };
            }
            const f = String(rawCond.field !== undefined && rawCond.field !== null ? rawCond.field : '').trim();
            const op = String(rawCond.operator || 'equals').trim();
            const val = rawCond.value !== undefined && rawCond.value !== null ? rawCond.value : '';
            return { field: f, operator: op, value: val, match: 'all', rules: [{ field: f, operator: op, value: val }] };
        }
        return null;
    }

    function getConditionFieldCatalog(contextType, currentFieldKey) {
        const groups = [
            { group: t('blueprint_designer.cond_group_master_data', {}, 'Antrags-Stammdaten'), fields: [] },
            { group: t('blueprint_designer.cond_group_gov', {}, 'Governance-Felder (Schritt 2)'), fields: [] },
            { group: t('blueprint_designer.cond_group_intake', {}, 'Fachfragen (Schritt 3)'), fields: [] },
        ];

        STANDARD_PROCUREMENT_FIELDS.forEach((sf) => {
            groups[0].fields.push({
                key: sf.key,
                label: sf.label,
                type: sf.type,
                options: sf.options || [],
            });
        });

        govSchema.forEach((gf) => {
            if (!gf.key) return;
            groups[1].fields.push({
                key: gf.key,
                label: (gf.label || gf.key) + ' (' + gf.key + ')',
                type: gf.type,
                options: Array.isArray(gf.options) ? gf.options : [],
            });
        });

        intakeSchema.forEach((inf) => {
            if (!inf.key) return;
            if (contextType === 'intake' && inf.key === currentFieldKey) return;
            const fullKey = contextType === 'gate' || contextType === 'gate_auto' ? 'intake.' + inf.key : inf.key;
            groups[2].fields.push({
                key: fullKey,
                rawKey: inf.key,
                label: (inf.label || inf.key) + ' (' + inf.key + ')',
                type: inf.type,
                options: Array.isArray(inf.options) ? inf.options : [],
            });
        });

        if (contextType === 'gate' || contextType === 'gate_auto') {
            const gateGroup = {
                group: t('blueprint_designer.cond_group_prev_gates', {}, 'Prüfergebnisse vorgelagerter Gates (Phase 0 / Vorphasen)'),
                fields: [],
            };
            stagesDef.forEach((st) => {
                (st.gates || []).forEach((g) => {
                    if (!g.gate_key) return;
                    const gTitle = g.title || g.gate_key;
                    gateGroup.fields.push({
                        key: 'gate.' + g.gate_key + '.status',
                        label: t(
                            'blueprint_designer.cond_gate_status_label',
                            { title: gTitle, key: g.gate_key },
                            `${gTitle} – Gate-Status (gate.${g.gate_key}.status)`
                        ),
                        type: 'select',
                        options: [
                            { value: 'approved', label: t('blueprint_designer.cond_gate_status_approved', {}, 'Freigegeben (approved)') },
                            { value: 'rejected', label: t('blueprint_designer.cond_gate_status_rejected', {}, 'Abgelehnt (rejected)') },
                            {
                                value: 'not_applicable',
                                label: t('blueprint_designer.cond_gate_status_not_applicable', {}, 'Nicht erforderlich (not_applicable)'),
                            },
                        ],
                    });
                    (g.form_schema || []).forEach((gf) => {
                        if (!gf.key) return;
                        gateGroup.fields.push({
                            key: 'gate.' + g.gate_key + '.' + gf.key,
                            label: gTitle + ': ' + (gf.label || gf.key) + ' (gate.' + g.gate_key + '.' + gf.key + ')',
                            type: gf.type || 'text',
                            options: Array.isArray(gf.options) ? gf.options : [],
                        });
                    });
                });
            });
            if (gateGroup.fields.length > 0) {
                groups.push(gateGroup);
            }
        }

        return groups;
    }

    function findConditionFieldDef(fieldKey, contextType, currentFieldKey) {
        if (!fieldKey) return null;
        const catalog = getConditionFieldCatalog(contextType, currentFieldKey);
        for (let g = 0; g < catalog.length; g++) {
            const fList = catalog[g].fields;
            for (let i = 0; i < fList.length; i++) {
                if (fList[i].key === fieldKey) {
                    return fList[i];
                }
                if (contextType === 'gate') {
                    if (fList[i].key === 'intake.' + fieldKey || (fList[i].rawKey && fList[i].rawKey === fieldKey)) {
                        return fList[i];
                    }
                }
            }
        }
        return null;
    }

    function renderFieldSelectOptions(catalog, selectedKey) {
        let html = '<option value="">' + esc(t('blueprint_designer.cond_select_field', {}, '– Prüffeld wählen –')) + '</option>';
        let foundSelected = false;

        catalog.forEach((grp) => {
            if (!grp.fields.length) return;
            html += '<optgroup label="' + esc(grp.group) + '">';
            grp.fields.forEach((f) => {
                const isSel = f.key === selectedKey || (f.rawKey && f.rawKey === selectedKey);
                if (isSel) foundSelected = true;
                html += '<option value="' + esc(f.key) + '" ' + (isSel ? 'selected' : '') + '>' + esc(f.label) + '</option>';
            });
            html += '</optgroup>';
        });

        const isCustom = Boolean(selectedKey && !foundSelected);
        html += '<optgroup label="' + esc(t('blueprint_designer.cond_group_custom', {}, 'Benutzerdefiniert')) + '">';
        html +=
            '<option value="__custom__" ' +
            (isCustom ? 'selected' : '') +
            '>' +
            esc(t('blueprint_designer.cond_manual_field_key', {}, 'Manueller Feld-Schlüssel...')) +
            '</option>';
        html += '</optgroup>';

        return { html, isCustom };
    }

    function renderOperatorSelectOptions(selectedOp) {
        let html = '';
        CONDITION_OPERATORS.forEach((op) => {
            const isSel =
                op.value === selectedOp ||
                (selectedOp === 'eq' && op.value === 'equals') ||
                (selectedOp === 'neq' && op.value === 'not_equals') ||
                (selectedOp === 'gt' && op.value === 'greater_than') ||
                (selectedOp === 'gte' && op.value === 'greater_than_or_equal') ||
                (selectedOp === 'lt' && op.value === 'less_than') ||
                (selectedOp === 'lte' && op.value === 'less_than_or_equal') ||
                (selectedOp === 'not_empty' && op.value === 'is_not_empty') ||
                (selectedOp === 'empty' && op.value === 'is_empty');
            html += '<option value="' + esc(op.value) + '" ' + (isSel ? 'selected' : '') + '>' + esc(op.label) + '</option>';
        });
        return html;
    }

    function renderValueInputHtml(contextType, idx1, idx2, fieldDef, opKey, currentVal) {
        const safeContext = contextType === 'gate' ? 'gate' : 'intake';
        const dataAttr =
            safeContext === 'gate'
                ? 'data-sidx="' + esc(idx1) + '" data-gidx="' + esc(idx2) + '"'
                : 'data-idx="' + esc(idx1) + '"';
        const isNoValue = opKey === 'is_not_empty' || opKey === 'is_empty' || opKey === 'not_empty' || opKey === 'empty';
        if (isNoValue) return '';

        const hasOptions = fieldDef && Array.isArray(fieldDef.options) && fieldDef.options.length > 0;
        const isListOp = opKey === 'in' || opKey === 'not_in';

        if (hasOptions && !isListOp) {
            let optsHtml =
                '<select class="form-control form-control-sm ' +
                safeContext +
                '-cond-val-select" ' +
                dataAttr +
                '><option value="">' +
                esc(t('blueprint_designer.cond_select_value', {}, '– Wert auswählen –')) +
                '</option>';
            fieldDef.options.forEach((opt) => {
                const isSel = String(opt.value) === String(currentVal);
                optsHtml +=
                    '<option value="' + esc(opt.value) + '" ' + (isSel ? 'selected' : '') + '>' + esc(opt.label || opt.value) + '</option>';
            });
            optsHtml += '</select>';
            return optsHtml;
        }

        const placeholder = isListOp
            ? t('blueprint_designer.cond_ph_list', {}, 'z. B. saas|hybrid')
            : t('blueprint_designer.cond_ph_value', {}, 'z. B. yes, saas, 100');
        return (
            '<input type="text" class="form-control form-control-sm ' +
            safeContext +
            '-cond-val-text" ' +
            dataAttr +
            ' placeholder="' +
            esc(placeholder) +
            '" value="' +
            esc(currentVal) +
            '">'
        );
    }

    function buildValueInputElement(contextType, idx1, idx2, fieldDef, opKey, currentVal) {
        const isNoValue = opKey === 'is_not_empty' || opKey === 'is_empty' || opKey === 'not_empty' || opKey === 'empty';
        if (isNoValue) return null;

        const safeContext = contextType === 'gate' ? 'gate' : 'intake';
        const hasOptions = fieldDef && Array.isArray(fieldDef.options) && fieldDef.options.length > 0;
        const isListOp = opKey === 'in' || opKey === 'not_in';

        const applyDataIndices = (el) => {
            if (safeContext === 'gate') {
                el.setAttribute('data-sidx', String(idx1 ?? ''));
                el.setAttribute('data-gidx', String(idx2 ?? ''));
            } else {
                el.setAttribute('data-idx', String(idx1 ?? ''));
            }
        };

        if (hasOptions && !isListOp) {
            const selectEl = document.createElement('select');
            selectEl.className = 'form-control form-control-sm ' + safeContext + '-cond-val-select';
            applyDataIndices(selectEl);

            const emptyOpt = document.createElement('option');
            emptyOpt.value = '';
            emptyOpt.textContent = t('blueprint_designer.cond_select_value', {}, '– Wert auswählen –');
            selectEl.appendChild(emptyOpt);

            fieldDef.options.forEach((opt) => {
                const optEl = document.createElement('option');
                optEl.value = String(opt.value ?? '');
                optEl.textContent = String(opt.label || opt.value || '');
                if (String(opt.value) === String(currentVal)) {
                    optEl.selected = true;
                }
                selectEl.appendChild(optEl);
            });

            return selectEl;
        }

        const inputEl = document.createElement('input');
        inputEl.type = 'text';
        inputEl.className = 'form-control form-control-sm ' + safeContext + '-cond-val-text';
        applyDataIndices(inputEl);
        inputEl.placeholder = isListOp
            ? t('blueprint_designer.cond_ph_list', {}, 'z. B. saas|hybrid')
            : t('blueprint_designer.cond_ph_value', {}, 'z. B. yes, saas, 100');
        inputEl.value = String(currentVal ?? '');
        return inputEl;
    }

    function getConditionSentence(fieldKey, opKey, val, contextType, currentFieldKey) {
        if (!fieldKey) {
            return contextType === 'gate'
                ? t('blueprint_designer.cond_always_active', {}, 'Immer aktiv (Pflichtprüfung)')
                : t('blueprint_designer.cond_always_visible', {}, 'Frage immer sichtbar');
        }

        const fDef = findConditionFieldDef(fieldKey, contextType, currentFieldKey);
        const fLabel = fDef ? fDef.label : fieldKey;

        const opObj = CONDITION_OPERATORS.find(
            (o) =>
                o.value === opKey ||
                (opKey === 'eq' && o.value === 'equals') ||
                (opKey === 'neq' && o.value === 'not_equals') ||
                (opKey === 'gt' && o.value === 'greater_than') ||
                (opKey === 'gte' && o.value === 'greater_than_or_equal') ||
                (opKey === 'lt' && o.value === 'less_than') ||
                (opKey === 'lte' && o.value === 'less_than_or_equal') ||
                (opKey === 'not_empty' && o.value === 'is_not_empty') ||
                (opKey === 'empty' && o.value === 'is_empty')
        );
        const opSym = opObj ? opObj.sym : opKey;

        const prefix =
            contextType === 'gate_auto'
                ? t('blueprint_designer.cond_prefix_auto', {}, 'Auto-Freigabe wenn: ')
                : contextType === 'gate'
                  ? t('blueprint_designer.cond_prefix_gate', {}, 'Aktiv wenn: ')
                  : t('blueprint_designer.cond_prefix_intake', {}, 'Sichtbar wenn: ');

        if (opKey === 'is_not_empty' || opKey === 'not_empty') {
            return t(
                'blueprint_designer.cond_sentence_not_empty',
                { prefix, field: fLabel },
                `${prefix}„${fLabel}“ ausgefüllt ist`
            );
        }
        if (opKey === 'is_empty' || opKey === 'empty') {
            return t('blueprint_designer.cond_sentence_empty', { prefix, field: fLabel }, `${prefix}„${fLabel}“ leer ist`);
        }

        let valDisplay = val;
        if (fDef && Array.isArray(fDef.options) && fDef.options.length) {
            const matched = fDef.options.find((o) => String(o.value) === String(val));
            if (matched) {
                valDisplay = matched.label + ' (' + matched.value + ')';
            }
        }

        const shownValue = valDisplay !== '' ? valDisplay : t('blueprint_designer.cond_value_placeholder', {}, '(Wert)');
        return t(
            'blueprint_designer.cond_sentence_cmp',
            { prefix, field: fLabel, op: opSym, value: shownValue },
            `${prefix}„${fLabel}“ ${opSym} „${shownValue}“`
        );
    }

    function renderGateConditionBox(sIdx, gIdx, condition) {
        const cond = normalizeCondition(condition);
        const isEnabled = cond !== null;
        const selectedField = cond ? cond.field : '';
        const selectedOp = cond ? cond.operator : 'equals';
        const selectedVal = cond
            ? Array.isArray(cond.value)
                ? cond.value.join('|')
                : cond.value !== undefined && cond.value !== null
                  ? String(cond.value)
                  : ''
            : '';
        const matchMode = cond && cond.match === 'any' ? 'any' : 'all';
        const extraRule = cond && Array.isArray(cond.rules) && cond.rules.length > 1 ? cond.rules[1] : null;
        const hasExtraRule = Boolean(extraRule && extraRule.field);
        const selectedField2 = extraRule ? extraRule.field : '';
        const selectedOp2 = extraRule ? extraRule.operator || 'equals' : 'equals';
        const selectedVal2 = extraRule
            ? Array.isArray(extraRule.value)
                ? extraRule.value.join('|')
                : extraRule.value !== undefined && extraRule.value !== null
                  ? String(extraRule.value)
                  : ''
            : '';

        const catalog = getConditionFieldCatalog('gate');
        const fieldSelInfo = renderFieldSelectOptions(catalog, selectedField);
        const fieldDef = findConditionFieldDef(selectedField, 'gate');
        const isNoValue =
            selectedOp === 'is_not_empty' || selectedOp === 'is_empty' || selectedOp === 'not_empty' || selectedOp === 'empty';

        const fieldSelInfo2 = renderFieldSelectOptions(catalog, selectedField2);
        const fieldDef2 = findConditionFieldDef(selectedField2, 'gate');
        const isNoValue2 =
            selectedOp2 === 'is_not_empty' ||
            selectedOp2 === 'is_empty' ||
            selectedOp2 === 'not_empty' ||
            selectedOp2 === 'empty';

        let previewSentence = getConditionSentence(selectedField, selectedOp, selectedVal, 'gate');
        if (hasExtraRule) {
            const gatePrefix = t('blueprint_designer.cond_prefix_gate', {}, 'Aktiv wenn: ');
            let secondSentence = getConditionSentence(selectedField2, selectedOp2, selectedVal2, 'gate');
            if (secondSentence.startsWith(gatePrefix)) {
                secondSentence = secondSentence.slice(gatePrefix.length);
            }
            const joinWord =
                matchMode === 'any'
                    ? t('blueprint_designer.cond_join_or', {}, 'ODER')
                    : t('blueprint_designer.cond_join_and', {}, 'UND');
            previewSentence += ' ' + joinWord + ' ' + secondSentence;
        }

        return (
            '<div class="gate-cond-box proc-subbox-surface mt-2" data-sidx="' +
            sIdx +
            '" data-gidx="' +
            gIdx +
            '">' +
            '<div class="flex-between" style="flex-wrap:wrap;gap:0.4rem;">' +
            '<div class="d-flex align-items-center gap-2">' +
            '<label class="small mb-0 font-weight-bold" style="cursor:pointer;display:flex;align-items:center;gap:0.4rem;">' +
            '<input type="checkbox" class="gate-cond-enabled" data-sidx="' +
            sIdx +
            '" data-gidx="' +
            gIdx +
            '" ' +
            (isEnabled ? 'checked' : '') +
            '> ' +
            esc(t('blueprint_designer.gate_cond_toggle', {}, 'Gate nur unter Bedingung anfordern')) +
            '</label>' +
            '<button type="button" class="btn btn-outline btn-sm btn-cond-help" title="' +
            esc(t('blueprint_designer.cond_help_title', {}, 'Operator-Hilfe anzeigen')) +
            '">' +
            SVG_ICONS.help +
            ' ' +
            esc(t('blueprint_designer.cond_help_btn', {}, 'Hilfe')) +
            '</button>' +
            '</div>' +
            '<div class="gate-cond-preview-badge">' +
            (isEnabled
                ? '<span class="badge badge-info" title="' + esc(previewSentence) + '">' + esc(previewSentence) + '</span>'
                : '<span class="badge badge-success">' +
                  esc(t('blueprint_designer.cond_always_active', {}, 'Immer aktiv (Pflichtprüfung)')) +
                  '</span>') +
            '</div>' +
            '</div>' +
            '<div class="gate-cond-builder mt-2 pt-2" style="border-top:1px dashed var(--border-color);' +
            (isEnabled ? 'display:block;' : 'display:none;') +
            '">' +
            '<div class="form-grid-3" style="align-items:end;">' +
            '<div>' +
            '<label class="small text-muted font-weight-bold mb-1">' +
            esc(t('blueprint_designer.cond_step1_field', {}, '1. Prüffeld auswählen')) +
            '</label>' +
            '<select class="form-control form-control-sm gate-cond-field" data-sidx="' +
            sIdx +
            '" data-gidx="' +
            gIdx +
            '">' +
            fieldSelInfo.html +
            '</select>' +
            '<input type="text" class="form-control form-control-sm gate-cond-custom-field mt-1 text-mono" data-sidx="' +
            sIdx +
            '" data-gidx="' +
            gIdx +
            '" placeholder="' +
            esc(t('blueprint_designer.cond_step1_custom_ph', {}, 'z. B. intake.processes_personal_data')) +
            '" value="' +
            esc(selectedField) +
            '" style="' +
            (fieldSelInfo.isCustom ? 'display:block;' : 'display:none;') +
            '">' +
            '</div>' +
            '<div>' +
            '<label class="small text-muted font-weight-bold mb-1">' +
            esc(t('blueprint_designer.cond_step2_op', {}, '2. Operator')) +
            '</label>' +
            '<select class="form-control form-control-sm gate-cond-op" data-sidx="' +
            sIdx +
            '" data-gidx="' +
            gIdx +
            '">' +
            renderOperatorSelectOptions(selectedOp) +
            '</select>' +
            '</div>' +
            '<div>' +
            '<label class="small text-muted font-weight-bold mb-1 gate-cond-val-label" style="' +
            (isNoValue ? 'display:none;' : 'display:block;') +
            '">' +
            esc(t('blueprint_designer.cond_step3_val', {}, '3. Vergleichswert')) +
            '</label>' +
            '<div class="gate-cond-val-container" style="' +
            (isNoValue ? 'display:none;' : 'display:block;') +
            '">' +
            renderValueInputHtml('gate', sIdx, gIdx, fieldDef, selectedOp, selectedVal) +
            '</div>' +
            (isNoValue
                ? '<div class="small text-muted pt-1"><em>' +
                  esc(t('blueprint_designer.cond_no_val_required', {}, 'Kein Vergleichswert erforderlich')) +
                  '</em></div>'
                : '') +
            '</div>' +
            '</div>' +
            '<div class="mt-2 pt-2" style="border-top:1px dotted var(--border-color);">' +
            '<div class="flex-between" style="flex-wrap:wrap;gap:0.5rem;">' +
            '<label class="small mb-0" style="cursor:pointer;display:flex;align-items:center;gap:0.4rem;">' +
            '<input type="checkbox" class="gate-cond-rule2-enabled" data-sidx="' +
            sIdx +
            '" data-gidx="' +
            gIdx +
            '" ' +
            (hasExtraRule ? 'checked' : '') +
            '> ' +
            esc(t('blueprint_designer.gate_cond_rule2_toggle', {}, 'Zweites Kriterium kombinieren (UND / ODER)')) +
            '</label>' +
            '<div class="gate-cond-match-wrap" style="' +
            (hasExtraRule ? 'display:flex;' : 'display:none;') +
            'align-items:center;gap:0.4rem;">' +
            '<span class="small text-muted">' +
            esc(t('blueprint_designer.gate_cond_match_label', {}, 'Verknüpfung:')) +
            '</span>' +
            '<select class="form-control form-control-sm gate-cond-match" data-sidx="' +
            sIdx +
            '" data-gidx="' +
            gIdx +
            '" style="width:auto;">' +
            '<option value="all" ' +
            (matchMode === 'all' ? 'selected' : '') +
            '>' +
            esc(t('blueprint_designer.gate_cond_match_all', {}, 'UND (Alle müssen zutreffen)')) +
            '</option>' +
            '<option value="any" ' +
            (matchMode === 'any' ? 'selected' : '') +
            '>' +
            esc(t('blueprint_designer.gate_cond_match_any', {}, 'ODER (Mindestens eines muss zutreffen)')) +
            '</option>' +
            '</select>' +
            '</div>' +
            '</div>' +
            '<div class="gate-cond-rule2-row form-grid-3 mt-2" style="align-items:end;' +
            (hasExtraRule ? 'display:grid;' : 'display:none;') +
            '">' +
            '<div>' +
            '<label class="small text-muted mb-1">' +
            esc(t('blueprint_designer.gate_cond_field2_label', {}, '2. Prüffeld')) +
            '</label>' +
            '<select class="form-control form-control-sm gate-cond-field2" data-sidx="' +
            sIdx +
            '" data-gidx="' +
            gIdx +
            '">' +
            fieldSelInfo2.html +
            '</select>' +
            '</div>' +
            '<div>' +
            '<label class="small text-muted mb-1">' +
            esc(t('blueprint_designer.gate_cond_op2_label', {}, 'Operator')) +
            '</label>' +
            '<select class="form-control form-control-sm gate-cond-op2" data-sidx="' +
            sIdx +
            '" data-gidx="' +
            gIdx +
            '">' +
            renderOperatorSelectOptions(selectedOp2) +
            '</select>' +
            '</div>' +
            '<div>' +
            '<label class="small text-muted mb-1">' +
            esc(t('blueprint_designer.gate_cond_val2_label', {}, 'Vergleichswert')) +
            '</label>' +
            '<input type="text" class="form-control form-control-sm gate-cond-val2" data-sidx="' +
            sIdx +
            '" data-gidx="' +
            gIdx +
            '" placeholder="' +
            esc(t('blueprint_designer.gate_cond_val2_ph', {}, 'z. B. yes, low, 1000')) +
            '" value="' +
            esc(selectedVal2) +
            '" ' +
            (isNoValue2 ? 'disabled' : '') +
            '>' +
            '</div>' +
            '</div>' +
            '</div>' +
            '<div class="small text-muted mt-2"><strong>' +
            esc(t('blueprint_designer.cond_rule_label', {}, 'Regel:')) +
            '</strong> <span class="gate-cond-summary-text">' +
            esc(previewSentence) +
            '</span></div>' +
            '</div>' +
            '</div>'
        );
    }

    function renderGateAutoApproveBox(sIdx, gIdx, autoApproveCondition) {
        const cond = normalizeCondition(autoApproveCondition);
        const isEnabled = cond !== null;
        const selectedField = cond ? cond.field : '';
        const selectedOp = cond ? cond.operator : 'less_than_or_equal';
        const selectedVal = cond
            ? Array.isArray(cond.value)
                ? cond.value.join('|')
                : cond.value !== undefined && cond.value !== null
                  ? String(cond.value)
                  : ''
            : '';

        const catalog = getConditionFieldCatalog('gate_auto');
        const fieldSelInfo = renderFieldSelectOptions(catalog, selectedField);
        const previewSentence = isEnabled
            ? getConditionSentence(selectedField, selectedOp, selectedVal, 'gate_auto')
            : t('blueprint_designer.gate_auto_manual_required', {}, 'Manuelle Freigabe erforderlich');

        return (
            '<div class="gate-auto-box proc-subbox-surface mt-2" data-sidx="' +
            sIdx +
            '" data-gidx="' +
            gIdx +
            '">' +
            '<div class="flex-between" style="flex-wrap:wrap;gap:0.4rem;">' +
            '<label class="small mb-0 font-weight-bold" style="cursor:pointer;display:flex;align-items:center;gap:0.4rem;">' +
            '<input type="checkbox" class="gate-auto-enabled" data-sidx="' +
            sIdx +
            '" data-gidx="' +
            gIdx +
            '" ' +
            (isEnabled ? 'checked' : '') +
            '> ' +
            esc(t('blueprint_designer.gate_auto_toggle', {}, 'Automatische Freigabe (Auto-Approval / Fast-Track) bei erfüllter Bedingung')) +
            '</label>' +
            '<div class="gate-auto-preview-badge">' +
            (isEnabled
                ? '<span class="badge badge-warning" title="' + esc(previewSentence) + '">' + esc(previewSentence) + '</span>'
                : '<span class="badge badge-neutral">' +
                  esc(t('blueprint_designer.gate_auto_manual_badge', {}, 'Manuelle Prüfung')) +
                  '</span>') +
            '</div>' +
            '</div>' +
            '<div class="gate-auto-builder mt-2 pt-2" style="border-top:1px dashed var(--border-color);' +
            (isEnabled ? 'display:block;' : 'display:none;') +
            '">' +
            '<div class="form-grid-3" style="align-items:end;">' +
            '<div>' +
            '<label class="small text-muted font-weight-bold mb-1">' +
            esc(t('blueprint_designer.gate_auto_step1', {}, '1. Prüffeld für Auto-Freigabe')) +
            '</label>' +
            '<select class="form-control form-control-sm gate-auto-field" data-sidx="' +
            sIdx +
            '" data-gidx="' +
            gIdx +
            '">' +
            fieldSelInfo.html +
            '</select>' +
            '</div>' +
            '<div>' +
            '<label class="small text-muted font-weight-bold mb-1">' +
            esc(t('blueprint_designer.cond_step2_op', {}, '2. Operator')) +
            '</label>' +
            '<select class="form-control form-control-sm gate-auto-op" data-sidx="' +
            sIdx +
            '" data-gidx="' +
            gIdx +
            '">' +
            renderOperatorSelectOptions(selectedOp) +
            '</select>' +
            '</div>' +
            '<div>' +
            '<label class="small text-muted font-weight-bold mb-1">' +
            esc(t('blueprint_designer.gate_auto_step3', {}, '3. Schwellen- / Vergleichswert')) +
            '</label>' +
            '<input type="text" class="form-control form-control-sm gate-auto-val" data-sidx="' +
            sIdx +
            '" data-gidx="' +
            gIdx +
            '" placeholder="' +
            esc(t('blueprint_designer.gate_auto_val_ph', {}, 'z. B. 500, no, ok')) +
            '" value="' +
            esc(selectedVal) +
            '">' +
            '</div>' +
            '</div>' +
            '</div>' +
            '</div>'
        );
    }

    function renderIntakeConditionBox(idx, dependsOn) {
        const cond = normalizeCondition(dependsOn);
        const isEnabled = cond !== null;
        const currentFieldKey = intakeSchema[idx] ? intakeSchema[idx].key : '';
        const selectedField = cond ? cond.field : '';
        const selectedOp = cond ? cond.operator : 'equals';
        const selectedVal = cond
            ? Array.isArray(cond.value)
                ? cond.value.join('|')
                : cond.value !== undefined && cond.value !== null
                  ? String(cond.value)
                  : ''
            : '';

        const catalog = getConditionFieldCatalog('intake', currentFieldKey);
        const fieldSelInfo = renderFieldSelectOptions(catalog, selectedField);
        const fieldDef = findConditionFieldDef(selectedField, 'intake', currentFieldKey);
        const isNoValue =
            selectedOp === 'is_not_empty' || selectedOp === 'is_empty' || selectedOp === 'not_empty' || selectedOp === 'empty';
        const previewSentence = getConditionSentence(selectedField, selectedOp, selectedVal, 'intake', currentFieldKey);

        return (
            '<div class="intake-cond-box proc-subbox-surface mt-2" data-idx="' +
            idx +
            '">' +
            '<div class="flex-between" style="flex-wrap:wrap;gap:0.4rem;">' +
            '<label class="small mb-0 font-weight-bold" style="cursor:pointer;display:flex;align-items:center;gap:0.4rem;">' +
            '<input type="checkbox" class="intake-cond-enabled" data-idx="' +
            idx +
            '" ' +
            (isEnabled ? 'checked' : '') +
            '> ' +
            esc(t('blueprint_designer.intake_cond_toggle', {}, 'Frage nur bedingt einblenden (abhängig von anderem Feld)')) +
            '</label>' +
            '<div class="intake-cond-preview-badge">' +
            (isEnabled
                ? '<span class="badge badge-info" title="' + esc(previewSentence) + '">' + esc(previewSentence) + '</span>'
                : '<span class="badge badge-success">' +
                  esc(t('blueprint_designer.cond_always_visible_short', {}, 'Immer sichtbar')) +
                  '</span>') +
            '</div>' +
            '</div>' +
            '<div class="intake-cond-builder mt-2 pt-2" style="border-top:1px dashed var(--border-color);' +
            (isEnabled ? 'display:block;' : 'display:none;') +
            '">' +
            '<div class="form-grid-3" style="align-items:end;">' +
            '<div>' +
            '<label class="small text-muted font-weight-bold mb-1">' +
            esc(t('blueprint_designer.intake_cond_step1', {}, '1. Übergeordnetes Feld')) +
            '</label>' +
            '<select class="form-control form-control-sm intake-cond-field" data-idx="' +
            idx +
            '">' +
            fieldSelInfo.html +
            '</select>' +
            '<input type="text" class="form-control form-control-sm intake-cond-custom-field mt-1 text-mono" data-idx="' +
            idx +
            '" placeholder="' +
            esc(t('blueprint_designer.intake_cond_custom_ph', {}, 'z. B. deployment_model')) +
            '" value="' +
            esc(selectedField) +
            '" style="' +
            (fieldSelInfo.isCustom ? 'display:block;' : 'display:none;') +
            '">' +
            '</div>' +
            '<div>' +
            '<label class="small text-muted font-weight-bold mb-1">' +
            esc(t('blueprint_designer.cond_step2_op', {}, '2. Operator')) +
            '</label>' +
            '<select class="form-control form-control-sm intake-cond-op" data-idx="' +
            idx +
            '">' +
            renderOperatorSelectOptions(selectedOp) +
            '</select>' +
            '</div>' +
            '<div>' +
            '<label class="small text-muted font-weight-bold mb-1 intake-cond-val-label" style="' +
            (isNoValue ? 'display:none;' : 'display:block;') +
            '">' +
            esc(t('blueprint_designer.intake_cond_step3', {}, '3. Erwarteter Wert')) +
            '</label>' +
            '<div class="intake-cond-val-container" style="' +
            (isNoValue ? 'display:none;' : 'display:block;') +
            '">' +
            renderValueInputHtml('intake', idx, null, fieldDef, selectedOp, selectedVal) +
            '</div>' +
            (isNoValue
                ? '<div class="small text-muted pt-1"><em>' +
                  esc(t('blueprint_designer.cond_no_val_required', {}, 'Kein Vergleichswert erforderlich')) +
                  '</em></div>'
                : '') +
            '</div>' +
            '</div>' +
            '<div class="small text-muted mt-2"><strong>' +
            esc(t('blueprint_designer.cond_rule_label', {}, 'Regel:')) +
            '</strong> <span class="intake-cond-summary-text">' +
            esc(previewSentence) +
            '</span></div>' +
            '</div>' +
            '</div>'
        );
    }

    function updateConditionLivePreview(boxEl, contextType, currentFieldKey) {
        if (!boxEl) return;
        const chk = boxEl.querySelector('.' + contextType + '-cond-enabled');
        const isEnabled = chk && chk.checked;
        const builder = boxEl.querySelector('.' + contextType + '-cond-builder');
        const badge = boxEl.querySelector('.' + contextType + '-cond-preview-badge');
        const summary = boxEl.querySelector('.' + contextType + '-cond-summary-text');
        const fSel = boxEl.querySelector('.' + contextType + '-cond-field');
        const fCust = boxEl.querySelector('.' + contextType + '-cond-custom-field');
        const opSel = boxEl.querySelector('.' + contextType + '-cond-op');
        const valSel = boxEl.querySelector('.' + contextType + '-cond-val-select');
        const valInp = boxEl.querySelector('.' + contextType + '-cond-val-text');

        if (!isEnabled) {
            if (builder) builder.style.display = 'none';
            if (badge) {
                const statusBadge = document.createElement('span');
                statusBadge.className = 'badge badge-success';
                statusBadge.textContent =
                    contextType === 'gate'
                        ? t('blueprint_designer.cond_always_active', {}, 'Immer aktiv (Pflichtprüfung)')
                        : t('blueprint_designer.cond_always_visible_short', {}, 'Immer sichtbar');
                badge.replaceChildren(statusBadge);
            }
            if (summary) {
                summary.textContent =
                    contextType === 'gate'
                        ? t('blueprint_designer.cond_always_active', {}, 'Immer aktiv (Pflichtprüfung)')
                        : t('blueprint_designer.cond_always_visible', {}, 'Frage immer sichtbar');
            }
            return;
        }

        if (builder) builder.style.display = 'block';
        const fVal = fSel && fSel.value === '__custom__' ? (fCust ? fCust.value.trim() : '') : fSel ? fSel.value.trim() : '';
        const opVal = opSel ? opSel.value : 'equals';
        const isNoVal = opVal === 'is_not_empty' || opVal === 'is_empty' || opVal === 'not_empty' || opVal === 'empty';

        let valVal = '';
        if (isNoVal) {
            valVal = '1';
        } else if (valSel && valSel.style.display !== 'none') {
            valVal = valSel.value;
        } else if (valInp) {
            valVal = valInp.value;
        }

        const sentence = getConditionSentence(fVal, opVal, valVal, contextType, currentFieldKey);
        if (badge) {
            const previewBadge = document.createElement('span');
            previewBadge.className = 'badge badge-info';
            previewBadge.title = sentence;
            previewBadge.textContent = sentence;
            badge.replaceChildren(previewBadge);
        }
        if (summary) {
            summary.textContent = sentence;
        }
    }

    function updateConditionValueContainer(boxEl, contextType, currentFieldKey) {
        if (!boxEl) return;
        const fSel = boxEl.querySelector('.' + contextType + '-cond-field');
        const fCustom = boxEl.querySelector('.' + contextType + '-cond-custom-field');
        const opSel = boxEl.querySelector('.' + contextType + '-cond-op');
        const valCont = boxEl.querySelector('.' + contextType + '-cond-val-container');
        const valLabel = boxEl.querySelector('.' + contextType + '-cond-val-label');
        if (!fSel || !opSel || !valCont) return;

        const isCustom = fSel.value === '__custom__';
        if (fCustom) fCustom.style.display = isCustom ? 'block' : 'none';

        const fieldKey = isCustom ? (fCustom ? fCustom.value.trim() : '') : fSel.value.trim();
        const opKey = opSel.value;
        const isNoValue = opKey === 'is_not_empty' || opKey === 'is_empty' || opKey === 'not_empty' || opKey === 'empty';

        if (valLabel) valLabel.style.display = isNoValue ? 'none' : 'block';
        valCont.style.display = isNoValue ? 'none' : 'block';

        let valHelp = boxEl.querySelector('.cond-no-val-help');
        if (isNoValue) {
            if (!valHelp) {
                valHelp = document.createElement('div');
                valHelp.className = 'small text-muted pt-1 cond-no-val-help';
                const em = document.createElement('em');
                em.textContent = t('blueprint_designer.cond_no_val_required', {}, 'Kein Vergleichswert erforderlich');
                valHelp.appendChild(em);
                valCont.parentNode.appendChild(valHelp);
            }
            valHelp.style.display = 'block';
        } else if (valHelp) {
            valHelp.style.display = 'none';
        }

        if (!isNoValue) {
            const parseIndexAttr = (attrName) => {
                const raw = (boxEl.getAttribute(attrName) || '').trim();
                return /^\d+$/.test(raw) ? String(Number.parseInt(raw, 10)) : '';
            };
            const fieldDef = findConditionFieldDef(fieldKey, contextType, currentFieldKey);
            const sIdx = parseIndexAttr('data-sidx');
            const gIdx = parseIndexAttr('data-gidx');
            const idx = parseIndexAttr('data-idx');
            const curValEl =
                boxEl.querySelector('.' + contextType + '-cond-val-select') ||
                boxEl.querySelector('.' + contextType + '-cond-val-text');
            const curVal = curValEl ? curValEl.value : '';

            const valueInputEl = buildValueInputElement(
                contextType,
                contextType === 'gate' ? sIdx : idx,
                gIdx,
                fieldDef,
                opKey,
                curVal
            );
            if (valueInputEl) {
                valCont.replaceChildren(valueInputEl);
            } else {
                valCont.replaceChildren();
            }
        }

        updateConditionLivePreview(boxEl, contextType, currentFieldKey);
    }

    function updateStandardGovDropdown() {
        const sel = document.getElementById('select-add-standard-gov-field');
        if (!sel) return;
        const presentKeys = govSchema.map((f) => f.key);
        const missing = defaultStandardGovFields.filter((df) => !presentKeys.includes(df.key));
        if (missing.length === 0) {
            sel.style.display = 'none';
            sel.innerHTML =
                '<option value="">' + esc(t('blueprint_designer.std_gov_readd_empty', {}, 'Standardfeld wieder hinzufügen...')) + '</option>';
        } else {
            sel.style.display = 'inline-block';
            let opts =
                '<option value="">' +
                esc(
                    t(
                        'blueprint_designer.std_gov_readd_count',
                        { count: missing.length },
                        `Standardfeld wieder hinzufügen (${missing.length} verfügbar)...`
                    )
                ) +
                '</option>';
            missing.forEach((mf) => {
                opts += '<option value="' + esc(mf.key) + '">' + esc(mf.label) + '</option>';
            });
            sel.innerHTML = opts;
        }
    }

    function renderGovernanceFields() {
        updateStandardGovDropdown();
        if (!govContainer) return;
        if (!govSchema.length) {
            govContainer.innerHTML =
                '<p class="text-muted mb-0">' +
                esc(t('blueprint_designer.gov_empty', {}, 'Keine Governance-Felder für Schritt 2 definiert.')) +
                '</p>';
            renderOutline();
            return;
        }
        let html = '';
        govSchema.forEach((f, idx) => {
            const isStd = isStandardGovKey(f.key) || Boolean(f.is_standard);
            const isAct = f.is_active !== false;
            const optsStr = Array.isArray(f.options)
                ? f.options.map((o) => (o.value || '') + ':' + (o.label || '')).join(', ')
                : '';
            const optSrc = f.options_source || 'custom';

            html +=
                '<div class="bp-field-card' +
                (!isAct ? ' is-inactive' : '') +
                '">' +
                '<div style="display:grid;grid-template-columns:1.5fr 1fr 1fr auto;gap:0.75rem;align-items:end;">' +
                '<div>' +
                '<div class="flex-between mb-1">' +
                '<label class="small font-weight-bold mb-0">' +
                esc(t('blueprint_designer.field_label', {}, 'Anzeige-Label *')) +
                '</label>' +
                (isStd
                    ? '<span class="badge badge-neutral">' + esc(t('blueprint_designer.badge_std_field', {}, 'Standardfeld')) + '</span>'
                    : '<span class="badge badge-info">' + esc(t('blueprint_designer.badge_custom_field', {}, 'Zusatzfeld')) + '</span>') +
                '</div>' +
                '<input type="text" class="form-control form-control-sm gov-label" data-idx="' +
                idx +
                '" value="' +
                esc(f.label) +
                '" placeholder="' +
                esc(t('blueprint_designer.field_label_ph', {}, 'Bezeichnung')) +
                '">' +
                '</div>' +
                '<div><label class="small font-weight-bold">' +
                esc(t('blueprint_designer.field_key', {}, 'Feld-Schlüssel *')) +
                '</label>' +
                '<input type="text" class="form-control form-control-sm gov-key text-mono" data-idx="' +
                idx +
                '" value="' +
                esc(f.key) +
                '" ' +
                (isStd ? 'readonly' : '') +
                ' placeholder="' +
                esc(t('blueprint_designer.field_key_gov_ph', {}, 'z. B. project_code')) +
                '"></div>' +
                '<div><label class="small font-weight-bold">' +
                esc(t('blueprint_designer.field_type', {}, 'Feldtyp')) +
                '</label>' +
                '<select class="form-control form-control-sm gov-type" data-idx="' +
                idx +
                '" ' +
                (isStd ? 'disabled' : '') +
                '>' +
                '<option value="text" ' +
                (f.type === 'text' ? 'selected' : '') +
                '>' +
                esc(t('blueprint_designer.type_text', {}, 'Textfeld (einzeilig)')) +
                '</option>' +
                '<option value="textarea" ' +
                (f.type === 'textarea' ? 'selected' : '') +
                '>' +
                esc(t('blueprint_designer.type_textarea', {}, 'Textbereich (mehrzeilig)')) +
                '</option>' +
                '<option value="select" ' +
                (f.type === 'select' ? 'selected' : '') +
                '>' +
                esc(t('blueprint_designer.type_select', {}, 'Auswahlfeld (Select)')) +
                '</option>' +
                '<option value="number" ' +
                (f.type === 'number' ? 'selected' : '') +
                '>' +
                esc(t('blueprint_designer.type_number_currency', {}, 'Zahl / Währung')) +
                '</option>' +
                '<option value="date" ' +
                (f.type === 'date' ? 'selected' : '') +
                '>' +
                esc(t('blueprint_designer.type_date', {}, 'Datum')) +
                '</option>' +
                '</select></div>' +
                '<div style="display:flex;gap:0.5rem;align-items:center;padding-bottom:0.15rem;">';

            if (isStd) {
                if (isPermanentGovKey(f.key)) {
                    html += '<span class="badge badge-success">' + esc(t('blueprint_designer.badge_required', {}, 'Pflicht')) + '</span>';
                } else {
                    html +=
                        '<label class="small mb-0" style="cursor:pointer;white-space:nowrap;">' +
                        '<input type="checkbox" class="gov-active" data-idx="' +
                        idx +
                        '" ' +
                        (isAct ? 'checked' : '') +
                        '> ' +
                        esc(t('blueprint_designer.label_active', {}, 'Aktiv')) +
                        '</label>';
                }
            }
            if (!isPermanentGovKey(f.key)) {
                html +=
                    '<button type="button" class="btn btn-outline btn-sm text-danger btn-del-gov" data-idx="' +
                    idx +
                    '">' +
                    esc(t('blueprint_designer.btn_remove', {}, 'Entfernen')) +
                    '</button>';
            }
            html += '</div></div>';

            if (f.type === 'select' && !isStd) {
                html +=
                    '<div class="proc-subbox-surface mt-2">' +
                    '<div class="form-grid-2" style="align-items:center;">' +
                    '<div>' +
                    '<label class="small font-weight-bold mb-1">' +
                    esc(t('blueprint_designer.opts_source_label', {}, 'Auswahllisten-Quelle')) +
                    '</label>' +
                    '<select class="form-control form-control-sm gov-opts-source" data-idx="' +
                    idx +
                    '">' +
                    '<option value="custom" ' +
                    (optSrc === 'custom' ? 'selected' : '') +
                    '>' +
                    esc(t('blueprint_designer.opts_source_custom', {}, 'Statische Optionen (Manuelle Eingabe)')) +
                    '</option>' +
                    '<option value="irm_positions" ' +
                    (optSrc === 'irm_positions' ? 'selected' : '') +
                    '>' +
                    esc(t('blueprint_designer.opts_source_irm_positions', {}, 'Organisationsstellen (IRM)')) +
                    '</option>' +
                    '<option value="roles" ' +
                    (optSrc === 'roles' ? 'selected' : '') +
                    '>' +
                    esc(t('blueprint_designer.opts_source_roles', {}, 'System-Rollen')) +
                    '</option>' +
                    '<option value="users" ' +
                    (optSrc === 'users' ? 'selected' : '') +
                    '>' +
                    esc(t('blueprint_designer.opts_source_users', {}, 'Aktive Benutzer')) +
                    '</option>' +
                    '<option value="service_centers" ' +
                    (optSrc === 'service_centers' ? 'selected' : '') +
                    '>' +
                    esc(t('blueprint_designer.opts_source_scs', {}, 'Service-Center')) +
                    '</option>' +
                    '</select>' +
                    '</div>' +
                    '<div>' +
                    (optSrc === 'custom'
                        ? '<label class="small text-muted mb-1">' +
                          esc(t('blueprint_designer.opts_static_label', {}, 'Optionen')) +
                          ' (<code>' +
                          esc(t('blueprint_designer.opts_static_format', {}, 'wert:Anzeigename, wert2:Name2')) +
                          '</code>)</label>' +
                          '<input type="text" class="form-control form-control-sm gov-opts" data-idx="' +
                          idx +
                          '" placeholder="' +
                          esc(t('blueprint_designer.opts_static_gov_ph', {}, 'opt1:Option 1, opt2:Option 2')) +
                          '" value="' +
                          esc(optsStr) +
                          '">'
                        : '<div class="small text-muted"><em>' +
                          esc(t('blueprint_designer.opts_dynamic_hint', {}, 'Wird im Antrag dynamisch aus den Stammdaten befüllt.')) +
                          '</em></div>') +
                    '</div>' +
                    '</div>' +
                    '</div>';
            }

            html +=
                '<div style="display:grid;grid-template-columns:1.5fr 1fr auto;gap:0.75rem;margin-top:0.5rem;align-items:center;">' +
                '<div><label class="small text-muted">' +
                esc(t('blueprint_designer.field_help_text', {}, 'Hilfetext')) +
                '</label>' +
                '<input type="text" class="form-control form-control-sm gov-help" data-idx="' +
                idx +
                '" value="' +
                esc(f.help_text || '') +
                '"></div>' +
                '<div><label class="small text-muted">' +
                esc(t('blueprint_designer.field_placeholder', {}, 'Platzhalter')) +
                '</label>' +
                '<input type="text" class="form-control form-control-sm gov-placeholder" data-idx="' +
                idx +
                '" value="' +
                esc(f.placeholder || '') +
                '"></div>' +
                '<div style="padding-top:1.1rem;"><label class="small' +
                (isPermanentGovKey(f.key) ? ' text-muted' : '') +
                '"><input type="checkbox" class="gov-req" data-idx="' +
                idx +
                '" ' +
                (f.required || isPermanentGovKey(f.key) ? 'checked' : '') +
                (isPermanentGovKey(f.key) ? ' disabled' : '') +
                '> ' +
                esc(
                    isPermanentGovKey(f.key)
                        ? t('blueprint_designer.field_required_fixed', {}, 'Pflichtfeld (fixiert)')
                        : t('blueprint_designer.field_required', {}, 'Pflichtfeld')
                ) +
                '</label></div>' +
                '</div>' +
                '</div>';
        });
        govContainer.innerHTML = html;
        renderOutline();
    }

    function getGateByKey(gateKey) {
        if (!gateKey) return null;
        for (let s = 0; s < stagesDef.length; s++) {
            const st = stagesDef[s];
            const gates = Array.isArray(st.gates) ? st.gates : [];
            for (let g = 0; g < gates.length; g++) {
                if (gates[g].gate_key === gateKey) {
                    return {
                        stageIndex: s,
                        stageKey: st.stage_key,
                        stageTitle: st.title || st.stage_key,
                        gate: gates[g],
                        title: gates[g].title || gates[g].gate_key,
                    };
                }
            }
        }
        return null;
    }

    const activeDepsTarget = {
        sIdx: null,
        gIdx: null,
        tempDeps: [],
    };

    function updateModalDepsSummary() {
        const count = activeDepsTarget.tempDeps.length;
        const summaryEl = document.getElementById('modal-deps-summary');
        if (!summaryEl) return;
        if (count === 0) {
            summaryEl.innerHTML =
                '<span class="text-success font-weight-bold">' +
                esc(t('blueprint_designer.deps_none_title', {}, 'Keine Voraussetzungen')) +
                '</span> ' +
                esc(t('blueprint_designer.deps_none_suffix', {}, '(Start-Gate startet sofort)'));
        } else {
            const countLabel =
                count === 1
                    ? t('blueprint_designer.deps_selected_one', {}, '1 Gate')
                    : t('blueprint_designer.deps_selected_other', { count }, `${count} Gates`);
            summaryEl.innerHTML =
                '<strong class="text-primary">' +
                esc(countLabel) +
                '</strong> ' +
                esc(t('blueprint_designer.deps_selected_suffix', {}, 'als Voraussetzung ausgewählt'));
        }
    }

    function renderModalDepsList() {
        const sIdx = activeDepsTarget.sIdx;
        const gIdx = activeDepsTarget.gIdx;
        if (sIdx === null || gIdx === null || !stagesDef[sIdx] || !stagesDef[sIdx].gates[gIdx]) return;
        const curGate = stagesDef[sIdx].gates[gIdx];
        const listEl = document.getElementById('modal-deps-list');
        const filterEl = document.getElementById('modal-deps-filter');
        if (!listEl) return;
        const filter = (filterEl ? filterEl.value : '').toLowerCase().trim();

        let html = '';
        let totalAvailable = 0;

        stagesDef.forEach((st, s) => {
            const gates = Array.isArray(st.gates) ? st.gates : [];
            const stageGates = [];

            gates.forEach((g, gI) => {
                if (s === sIdx && gI === gIdx) return;
                if (!g.gate_key) return;

                const matchesFilter =
                    !filter ||
                    (g.title || '').toLowerCase().includes(filter) ||
                    (g.gate_key || '').toLowerCase().includes(filter) ||
                    (st.title || '').toLowerCase().includes(filter);

                if (matchesFilter) {
                    stageGates.push({ gate: g, sIdx: s, gIdx: gI });
                }
            });

            if (stageGates.length > 0) {
                totalAvailable += stageGates.length;
                let stageRelationBadge = '';
                if (s < sIdx) {
                    stageRelationBadge =
                        '<span class="badge badge-info">' +
                        esc(t('blueprint_designer.deps_stage_prev', {}, 'Vorherige Phase')) +
                        '</span>';
                } else if (s === sIdx) {
                    stageRelationBadge =
                        '<span class="badge badge-warning">' +
                        esc(t('blueprint_designer.deps_stage_same', {}, 'Gleiche Phase')) +
                        '</span>';
                } else {
                    stageRelationBadge =
                        '<span class="badge badge-neutral">' +
                        esc(t('blueprint_designer.deps_stage_next', {}, 'Nachfolgende Phase')) +
                        '</span>';
                }

                html +=
                    '<div class="proc-subbox-surface mb-3">' +
                    '<div class="flex-between mb-2 pb-1" style="border-bottom:1px solid var(--border-color);">' +
                    '<div class="d-flex align-items-center gap-2">' +
                    '<strong>' +
                    esc(st.title || t('blueprint_designer.stage_fallback_hash', { num: s + 1 }, 'Phase #' + (s + 1))) +
                    '</strong> ' +
                    '<code class="text-muted">(' +
                    esc(st.stage_key) +
                    ')</code> ' +
                    stageRelationBadge +
                    '</div>' +
                    '<div class="d-flex gap-1">' +
                    '<button type="button" class="btn btn-outline btn-sm btn-deps-stage-all" data-stage="' +
                    s +
                    '">' +
                    esc(t('blueprint_designer.deps_select_all', {}, 'Alle wählen')) +
                    '</button>' +
                    '<button type="button" class="btn btn-outline btn-sm btn-deps-stage-none" data-stage="' +
                    s +
                    '">' +
                    esc(t('blueprint_designer.deps_select_none', {}, 'Keine')) +
                    '</button>' +
                    '</div>' +
                    '</div>' +
                    '<div class="form-grid-2">';

                stageGates.forEach((item) => {
                    const g = item.gate;
                    const isSelected = activeDepsTarget.tempDeps.includes(g.gate_key);
                    const causesDirectCycle =
                        Array.isArray(g.depends_on_gate_keys) && g.depends_on_gate_keys.includes(curGate.gate_key);

                    html +=
                        '<div class="bp-dep-item modal-dep-item' +
                        (isSelected ? ' is-selected' : '') +
                        '" data-key="' +
                        esc(g.gate_key) +
                        '" data-stage="' +
                        item.sIdx +
                        '">' +
                        '<div class="d-flex align-items-center gap-2" style="flex-grow:1;">' +
                        '<input type="checkbox" class="modal-dep-chk" data-key="' +
                        esc(g.gate_key) +
                        '" ' +
                        (isSelected ? 'checked' : '') +
                        '>' +
                        '<div>' +
                        '<div class="font-weight-bold small">' +
                        esc(g.title) +
                        '</div>' +
                        '<div class="small text-muted">' +
                        '<code>' +
                        esc(g.gate_key) +
                        '</code> &middot; ' +
                        esc(t('blueprint_designer.deps_assignee_prefix', {}, 'Zuständig:')) +
                        ' ' +
                        esc(g.assignee_type || 'role') +
                        (g.assignee_value ? ' (' + esc(g.assignee_value) + ')' : '') +
                        (causesDirectCycle
                            ? ' <span class="badge badge-danger">' +
                              esc(t('blueprint_designer.deps_circular_badge', {}, 'Zirkuläre Abhängigkeit')) +
                              '</span>'
                            : '') +
                        '</div>' +
                        '</div>' +
                        '</div>' +
                        '<div>' +
                        (isSelected
                            ? '<span class="badge badge-primary">' +
                              esc(t('blueprint_designer.deps_badge_selected', {}, 'Ausgewählt')) +
                              '</span>'
                            : '<span class="small text-muted">' +
                              esc(t('blueprint_designer.deps_badge_open', {}, 'Offen')) +
                              '</span>') +
                        '</div>' +
                        '</div>';
                });

                html += '</div></div>';
            }
        });

        if (totalAvailable === 0) {
            html =
                '<div class="text-center text-muted p-4">' +
                esc(t('blueprint_designer.deps_empty', {}, 'Keine weiteren Gates vorhanden oder Filter liefert keine Treffer.')) +
                '</div>';
        }

        listEl.innerHTML = html;
        updateModalDepsSummary();
    }

    function renderDagGraph() {
        const wrapper = document.getElementById('dag-graph-wrapper');
        if (!wrapper || wrapper.style.display === 'none') return;

        const allGates = {};
        const adj = {};
        let totalGates = 0;
        let totalEdges = 0;

        stagesDef.forEach((st) => {
            (st.gates || []).forEach((g) => {
                if (g.gate_key) {
                    totalGates++;
                    allGates[g.gate_key] = {
                        title: g.title || g.gate_key,
                        stageTitle: st.title || st.stage_key,
                        deps: Array.isArray(g.depends_on_gate_keys) ? g.depends_on_gate_keys : [],
                    };
                    adj[g.gate_key] = allGates[g.gate_key].deps;
                    totalEdges += allGates[g.gate_key].deps.length;
                }
            });
        });

        const visited = {};
        const recStack = {};
        let cycleDetected = null;

        function detectCycle(node, path) {
            visited[node] = true;
            recStack[node] = true;
            const neighbors = adj[node] || [];
            for (let i = 0; i < neighbors.length; i++) {
                const neighbor = neighbors[i];
                if (!visited[neighbor]) {
                    if (detectCycle(neighbor, path.concat([neighbor]))) return true;
                } else if (recStack[neighbor]) {
                    cycleDetected = path.concat([neighbor]).join(' -> ');
                    return true;
                }
            }
            recStack[node] = false;
            return false;
        }

        Object.keys(allGates).some((k) => (!visited[k] ? detectCycle(k, [k]) : false));

        const alertHtml = cycleDetected
            ? '<div class="alert alert-error mb-3">' +
              '<strong>' +
              esc(t('blueprint_designer.dag_cycle_title', {}, 'Zirkuläre Gate-Abhängigkeit entdeckt:')) +
              '</strong> <code>' +
              esc(cycleDetected) +
              '</code>. ' +
              esc(t('blueprint_designer.dag_cycle_hint', {}, 'Bitte löse diesen Zyklus auf.')) +
              '</div>'
            : '<div class="alert alert-success mb-3 flex-between">' +
              '<span><strong>' +
              esc(t('blueprint_designer.dag_valid_title', {}, 'Gültiger Ablaufgraph:')) +
              '</strong> ' +
              esc(t('blueprint_designer.dag_valid_desc', {}, 'Alle Gate-Abhängigkeiten sind zyklenfrei.')) +
              '</span>' +
              '<span class="small">' +
              esc(
                  t(
                      'blueprint_designer.dag_stats',
                      { stages: stagesDef.length, gates: totalGates, edges: totalEdges },
                      `${stagesDef.length} Phasen · ${totalGates} Gates · ${totalEdges} Kanten`
                  )
              ) +
              '</span>' +
              '</div>';

        let flowHtml = '<div class="bp-dag-columns">';
        stagesDef.forEach((st, sIdx) => {
            const gates = Array.isArray(st.gates) ? st.gates : [];
            flowHtml +=
                '<div class="bp-dag-col">' +
                '<div class="bp-dag-col-header">' +
                '<span class="badge badge-info">' +
                esc(t('blueprint_designer.dag_phase_badge', { num: sIdx + 1 }, 'Phase ' + (sIdx + 1))) +
                '</span>' +
                '<div class="font-weight-bold small mt-1">' +
                esc(st.title || st.stage_key) +
                '</div>' +
                '<code class="small text-muted">' +
                esc(st.stage_key) +
                '</code>' +
                '</div>' +
                '<div style="display:flex;flex-direction:column;gap:0.5rem;flex-grow:1;">';

            if (!gates.length) {
                flowHtml +=
                    '<div class="text-muted small text-center p-2"><em>' +
                    esc(t('blueprint_designer.dag_no_gates', {}, 'Keine Gates')) +
                    '</em></div>';
            } else {
                gates.forEach((g) => {
                    const deps = Array.isArray(g.depends_on_gate_keys) ? g.depends_on_gate_keys : [];
                    flowHtml +=
                        '<div class="proc-subbox">' +
                        '<div class="font-weight-bold small">' +
                        esc(g.title || g.gate_key) +
                        '</div>' +
                        '<div class="small text-muted mb-1"><code>' +
                        esc(g.gate_key) +
                        '</code></div>';
                    if (deps.length > 0) {
                        flowHtml +=
                            '<div class="small text-muted mt-1 pt-1" style="border-top:1px dashed var(--border-color);">' +
                            esc(t('blueprint_designer.dag_waits_for', {}, 'Wartet auf:')) +
                            '<div class="badge-list mt-1">';
                        deps.forEach((dKey) => {
                            const dInfo = allGates[dKey];
                            const dTitle = dInfo ? dInfo.title : dKey;
                            flowHtml += '<span class="badge badge-info">' + esc(dTitle) + '</span>';
                        });
                        flowHtml += '</div></div>';
                    } else {
                        flowHtml +=
                            '<div class="mt-1 pt-1" style="border-top:1px dashed var(--border-color);"><span class="badge badge-success">' +
                            esc(t('blueprint_designer.dag_active_immediately', {}, 'Sofort aktiv')) +
                            '</span></div>';
                    }
                    flowHtml += '</div>';
                });
            }

            flowHtml += '</div></div>';
            if (sIdx < stagesDef.length - 1) {
                flowHtml += '<div class="bp-dag-arrow">' + SVG_ICONS.arrowRight + '</div>';
            }
        });
        flowHtml += '</div>';

        wrapper.innerHTML =
            '<div class="flex-between mb-2">' +
            '<h3 class="h6 mb-0 font-weight-bold">' +
            esc(t('blueprint_designer.dag_heading', {}, 'Ablaufgraph der Prüf-Gates')) +
            '</h3>' +
            '<button type="button" class="btn btn-outline btn-sm" id="btn-close-dag-graph">' +
            esc(t('blueprint_designer.dag_close', {}, 'Schließen')) +
            '</button>' +
            '</div>' +
            alertHtml +
            flowHtml;

        const closeBtn = document.getElementById('btn-close-dag-graph');
        if (closeBtn) {
            closeBtn.addEventListener('click', () => {
                wrapper.style.display = 'none';
                const btnDagToggle = document.getElementById('btn-toggle-dag-graph');
                if (btnDagToggle) {
                    btnDagToggle.classList.remove('btn-primary');
                    btnDagToggle.classList.add('btn-outline');
                }
            });
        }
    }

    function renderAssigneeValueSelect(sIdx, gIdx, aType, curVal) {
        if (aType === 'requester') {
            return (
                '<input type="text" class="form-control form-control-sm gate-aval" data-sidx="' +
                sIdx +
                '" data-gidx="' +
                gIdx +
                '" value="requester" readonly title="' +
                esc(
                    t(
                        'blueprint_designer.assignee_requester_title',
                        {},
                        'Wird beim Einreichen automatisch auf den jeweiligen Antragsteller aufgelöst'
                    )
                ) +
                '">'
            );
        }
        if (aType === 'business_owner' || aType === 'functional_admin' || aType === 'technical_owner') {
            const labels = {
                business_owner: t('blueprint_designer.assignee_business_owner', {}, 'Anwendungsverantwortung (aus Antrag)'),
                functional_admin: t('blueprint_designer.assignee_functional_admin', {}, 'Fachliche Administration (aus Antrag)'),
                technical_owner: t('blueprint_designer.assignee_technical_owner', {}, 'Technische Administration (aus Antrag)'),
            };
            return (
                '<input type="text" class="form-control form-control-sm gate-aval" data-sidx="' +
                sIdx +
                '" data-gidx="' +
                gIdx +
                '" value="selected" readonly title="' +
                esc(
                    t(
                        'blueprint_designer.assignee_auto_resolved_title',
                        { role: labels[aType] },
                        `Wird automatisch aus ${labels[aType]} aufgelöst`
                    )
                ) +
                '">'
            );
        }
        let html = '<select class="form-control form-control-sm gate-aval" data-sidx="' + sIdx + '" data-gidx="' + gIdx + '">';
        if (aType === 'service_center' || aType === 'service_center_lead') {
            html +=
                '<option value="selected" ' +
                (String(curVal) === 'selected' || !curVal ? 'selected' : '') +
                '>' +
                esc(t('blueprint_designer.assignee_selected_sc', {}, 'Ausgewähltes Service-Center (aus Antrag)')) +
                '</option>';
            systemSCs.forEach((sc) => {
                html += '<option value="' + esc(sc.id) + '" ' + (String(curVal) === String(sc.id) ? 'selected' : '') + '>' + esc(sc.name) + '</option>';
            });
            if (!systemSCs.length) {
                html += '<option value="0">' + esc(t('blueprint_designer.assignee_no_scs', {}, '– Keine Service-Center definiert –')) + '</option>';
            }
        } else if (aType === 'position') {
            systemPositions.forEach((pos) => {
                html += '<option value="' + esc(pos.id) + '" ' + (String(curVal) === String(pos.id) ? 'selected' : '') + '>' + esc(pos.name) + '</option>';
            });
            if (!systemPositions.length) {
                html += '<option value="0">' + esc(t('blueprint_designer.assignee_no_positions', {}, '– Keine IRM-Stellen definiert –')) + '</option>';
            }
        } else if (aType === 'user') {
            systemUsers.forEach((u) => {
                html += '<option value="' + esc(u.id) + '" ' + (String(curVal) === String(u.id) ? 'selected' : '') + '>' + esc(u.name) + '</option>';
            });
            if (!systemUsers.length) {
                html += '<option value="1">' + esc(t('blueprint_designer.assignee_user_fallback', {}, 'Benutzer #1')) + '</option>';
            }
        } else {
            systemRoles.forEach((r) => {
                html += '<option value="' + esc(r.slug) + '" ' + (curVal === r.slug ? 'selected' : '') + '>' + esc(r.name) + ' (' + esc(r.slug) + ')</option>';
            });
        }
        html += '</select>';
        return html;
    }

    function renderIntakeFields() {
        if (!intakeContainer) return;
        if (!intakeSchema.length) {
            intakeContainer.innerHTML =
                '<p class="text-muted mb-0">' + esc(t('blueprint_designer.intake_empty', {}, 'Keine Fachfragen definiert.')) + '</p>';
            renderOutline();
            return;
        }
        let html = '';
        intakeSchema.forEach((f, idx) => {
            const optsStr = Array.isArray(f.options)
                ? f.options.map((o) => (o.value || '') + ':' + (o.label || '')).join(', ')
                : '';
            const optSrc = f.options_source || 'custom';

            html +=
                '<div class="bp-field-card">' +
                '<div style="display:grid;grid-template-columns:1.5fr 1fr 1fr auto;gap:0.75rem;align-items:end;">' +
                '<div><label class="small font-weight-bold">' +
                esc(t('blueprint_designer.intake_field_label', {}, 'Anzeige-Label / Frage *')) +
                '</label>' +
                '<input type="text" class="form-control form-control-sm intake-label" data-idx="' +
                idx +
                '" value="' +
                esc(f.label) +
                '" placeholder="' +
                esc(t('blueprint_designer.intake_field_label_ph', {}, 'z. B. Hosting-Standort')) +
                '"></div>' +
                '<div><label class="small font-weight-bold">' +
                esc(t('blueprint_designer.field_key', {}, 'Feld-Schlüssel *')) +
                '</label>' +
                '<input type="text" class="form-control form-control-sm intake-key text-mono" data-idx="' +
                idx +
                '" value="' +
                esc(f.key) +
                '" placeholder="' +
                esc(t('blueprint_designer.intake_field_key_ph', {}, 'z. B. hosting_location')) +
                '"></div>' +
                '<div><label class="small font-weight-bold">' +
                esc(t('blueprint_designer.field_type', {}, 'Feldtyp')) +
                '</label>' +
                '<select class="form-control form-control-sm intake-type" data-idx="' +
                idx +
                '">' +
                '<option value="text" ' +
                (f.type === 'text' ? 'selected' : '') +
                '>' +
                esc(t('blueprint_designer.type_text', {}, 'Textfeld (einzeilig)')) +
                '</option>' +
                '<option value="textarea" ' +
                (f.type === 'textarea' ? 'selected' : '') +
                '>' +
                esc(t('blueprint_designer.type_textarea', {}, 'Textbereich (mehrzeilig)')) +
                '</option>' +
                '<option value="select" ' +
                (f.type === 'select' ? 'selected' : '') +
                '>' +
                esc(t('blueprint_designer.type_select', {}, 'Auswahlfeld (Select)')) +
                '</option>' +
                '<option value="number" ' +
                (f.type === 'number' ? 'selected' : '') +
                '>' +
                esc(t('blueprint_designer.type_number', {}, 'Zahl')) +
                '</option>' +
                '<option value="date" ' +
                (f.type === 'date' ? 'selected' : '') +
                '>' +
                esc(t('blueprint_designer.type_date', {}, 'Datum')) +
                '</option>' +
                '</select></div>' +
                '<div><button type="button" class="btn btn-outline btn-sm text-danger btn-del-intake" data-idx="' +
                idx +
                '">' +
                esc(t('blueprint_designer.btn_remove', {}, 'Entfernen')) +
                '</button></div>' +
                '</div>';

            if (f.type === 'select') {
                html +=
                    '<div class="proc-subbox-surface mt-2">' +
                    '<div class="form-grid-2" style="align-items:center;">' +
                    '<div>' +
                    '<label class="small font-weight-bold mb-1">' +
                    esc(t('blueprint_designer.opts_source_label', {}, 'Auswahllisten-Quelle')) +
                    '</label>' +
                    '<select class="form-control form-control-sm intake-opts-source" data-idx="' +
                    idx +
                    '">' +
                    '<option value="custom" ' +
                    (optSrc === 'custom' ? 'selected' : '') +
                    '>' +
                    esc(t('blueprint_designer.opts_source_custom', {}, 'Statische Optionen (Manuelle Eingabe)')) +
                    '</option>' +
                    '<option value="irm_positions" ' +
                    (optSrc === 'irm_positions' ? 'selected' : '') +
                    '>' +
                    esc(t('blueprint_designer.opts_source_irm_positions', {}, 'Organisationsstellen (IRM)')) +
                    '</option>' +
                    '<option value="roles" ' +
                    (optSrc === 'roles' ? 'selected' : '') +
                    '>' +
                    esc(t('blueprint_designer.opts_source_roles', {}, 'System-Rollen')) +
                    '</option>' +
                    '<option value="users" ' +
                    (optSrc === 'users' ? 'selected' : '') +
                    '>' +
                    esc(t('blueprint_designer.opts_source_users', {}, 'Aktive Benutzer')) +
                    '</option>' +
                    '</select>' +
                    '</div>' +
                    '<div>' +
                    (optSrc === 'custom'
                        ? '<label class="small text-muted mb-1">' +
                          esc(t('blueprint_designer.opts_static_label', {}, 'Optionen')) +
                          ' (<code>' +
                          esc(t('blueprint_designer.opts_static_format', {}, 'wert:Anzeigename, wert2:Name2')) +
                          '</code>)</label>' +
                          '<input type="text" class="form-control form-control-sm intake-opts" data-idx="' +
                          idx +
                          '" placeholder="' +
                          esc(t('blueprint_designer.opts_static_intake_ph', {}, 'de:Deutschland, eu:EU/EWR')) +
                          '" value="' +
                          esc(optsStr) +
                          '">'
                        : '<div class="small text-muted"><em>' +
                          esc(t('blueprint_designer.opts_dynamic_hint', {}, 'Wird im Antrag dynamisch aus den Stammdaten befüllt.')) +
                          '</em></div>') +
                    '</div>' +
                    '</div>' +
                    '</div>';
            }

            html +=
                '<div style="display:grid;grid-template-columns:1fr auto;gap:0.75rem;margin-top:0.5rem;align-items:center;">' +
                '<div><label class="small text-muted mb-0">' +
                esc(t('blueprint_designer.intake_help_label', {}, 'Hilfetext für Antragsteller')) +
                '</label>' +
                '<input type="text" class="form-control form-control-sm intake-help" data-idx="' +
                idx +
                '" value="' +
                esc(f.help_text || '') +
                '" placeholder="' +
                esc(t('blueprint_designer.intake_help_ph', {}, 'Optionaler Hinweistext...')) +
                '"></div>' +
                '<div style="padding-top:1.1rem;"><label class="small mb-0 font-weight-bold" style="cursor:pointer;"><input type="checkbox" class="intake-req" data-idx="' +
                idx +
                '" ' +
                (f.required ? 'checked' : '') +
                '> ' +
                esc(t('blueprint_designer.field_required', {}, 'Pflichtfeld')) +
                '</label></div>' +
                '</div>' +
                renderIntakeConditionBox(idx, f.depends_on) +
                '</div>';
        });
        intakeContainer.innerHTML = html;
        renderOutline();
    }

    function setSectionCollapsed(sectionId, collapsed) {
        if (!COLLAPSIBLE_SECTION_IDS.includes(sectionId)) return;
        const sectionEl = document.getElementById(sectionId);
        if (!sectionEl) return;

        if (collapsed) collapsedSectionIds.add(sectionId);
        else collapsedSectionIds.delete(sectionId);

        sectionEl.classList.toggle('is-collapsed', collapsed);
        const stepLabel =
            sectionId === 'bp-section-2'
                ? t('blueprint_designer.step_2', {}, 'Schritt 2')
                : t('blueprint_designer.step_3', {}, 'Schritt 3');
        const actionLabel = collapsed
            ? t('blueprint_designer.step_expand', { step: stepLabel }, stepLabel + ' aufklappen')
            : t('blueprint_designer.step_collapse', { step: stepLabel }, stepLabel + ' einklappen');
        const toggleBtn = sectionEl.querySelector('.btn-toggle-section-collapse');
        if (toggleBtn) {
            toggleBtn.setAttribute('aria-expanded', !collapsed ? 'true' : 'false');
            toggleBtn.setAttribute('title', actionLabel);
            toggleBtn.setAttribute('aria-label', actionLabel);
            toggleBtn.innerHTML = collapsed ? SVG_ICONS.chevronRight : SVG_ICONS.chevronDown;
        }
        const triggerBtn = sectionEl.querySelector('.bp-section-header-trigger');
        if (triggerBtn) {
            triggerBtn.setAttribute('aria-expanded', !collapsed ? 'true' : 'false');
        }
    }

    function updateSectionCountBadges() {
        const sec2Count = document.getElementById('bp-section-2-count');
        if (sec2Count) {
            sec2Count.textContent =
                govSchema.length === 1
                    ? t('blueprint_designer.count_field_one', {}, '1 Feld')
                    : t('blueprint_designer.count_field_other', { count: govSchema.length }, `${govSchema.length} Felder`);
        }
        const sec3Count = document.getElementById('bp-section-3-count');
        if (sec3Count) {
            sec3Count.textContent =
                intakeSchema.length === 1
                    ? t('blueprint_designer.count_question_one', {}, '1 Fachfrage')
                    : t('blueprint_designer.count_question_other', { count: intakeSchema.length }, `${intakeSchema.length} Fachfragen`);
        }
    }

    function updateToggleAllButtonsLabel() {
        const allStagesCollapsed =
            stagesDef.length > 0 && stagesDef.every((st) => collapsedStageObjs.has(st));
        const stagesBtn = document.getElementById('btn-stages-toggle-all');
        if (stagesBtn) {
            stagesBtn.disabled = stagesDef.length === 0;
            stagesBtn.setAttribute('aria-pressed', allStagesCollapsed ? 'true' : 'false');
            const span = stagesBtn.querySelector('span');
            if (span) {
                span.textContent = allStagesCollapsed
                    ? t('blueprint_designer.toggle_expand_all', {}, 'Alle aufklappen')
                    : t('blueprint_designer.toggle_collapse_all', {}, 'Alle zuklappen');
            }
        }

        const allSectionsCollapsed = COLLAPSIBLE_SECTION_IDS.every((id) => collapsedSectionIds.has(id));
        const allOutlineCollapsed =
            allSectionsCollapsed && (stagesDef.length === 0 || allStagesCollapsed);
        const outlineBtn = document.getElementById('btn-outline-toggle-all');
        if (outlineBtn) {
            outlineBtn.disabled = false;
            outlineBtn.setAttribute('aria-pressed', allOutlineCollapsed ? 'true' : 'false');
            const span = outlineBtn.querySelector('span');
            if (span) {
                span.textContent = allOutlineCollapsed
                    ? t('blueprint_designer.toggle_expand_all', {}, 'Alle aufklappen')
                    : t('blueprint_designer.toggle_collapse_all', {}, 'Alle zuklappen');
            }
        }
    }

    function ensureOutlineItemVisible() {
        if (!outlineBody || !outlineList) return;
        if (outlineBody.scrollHeight <= outlineBody.clientHeight) return;
        const target =
            outlineList.querySelector('.bp-outline-gate.is-active') ||
            outlineList.querySelector('.bp-outline-stage.is-active') ||
            outlineList.querySelector('.bp-outline-item.is-active');
        if (!target) return;

        const bodyRect = outlineBody.getBoundingClientRect();
        const itemRect = target.getBoundingClientRect();
        if (itemRect.top < bodyRect.top + 8) {
            outlineBody.scrollTop -= bodyRect.top + 8 - itemRect.top;
        } else if (itemRect.bottom > bodyRect.bottom - 8) {
            outlineBody.scrollTop += itemRect.bottom - (bodyRect.bottom - 8);
        }
    }

    function applyOutlineActiveState() {
        if (!outlineList) return;
        outlineList.querySelectorAll('.is-active').forEach((el) => el.classList.remove('is-active'));

        const secEl = outlineList.querySelector(
            '.bp-outline-item[data-jump-target="' + activeOutlineState.sectionId + '"]'
        );
        if (secEl) secEl.classList.add('is-active');

        if (activeOutlineState.stageIdx !== null && activeOutlineState.stageIdx !== undefined) {
            const stEl = outlineList.querySelector(
                '.bp-outline-stage[data-outline-sidx="' + activeOutlineState.stageIdx + '"]'
            );
            if (stEl) stEl.classList.add('is-active');
        }

        if (
            activeOutlineState.stageIdx !== null &&
            activeOutlineState.stageIdx !== undefined &&
            activeOutlineState.gateIdx !== null &&
            activeOutlineState.gateIdx !== undefined
        ) {
            const gEl = outlineList.querySelector(
                '.bp-outline-gate[data-outline-sidx="' +
                    activeOutlineState.stageIdx +
                    '"][data-outline-gidx="' +
                    activeOutlineState.gateIdx +
                    '"]'
            );
            if (gEl) gEl.classList.add('is-active');
        }

        ensureOutlineItemVisible();
    }

    function computeScrollspyState() {
        const scrollArea = document.querySelector('.app-scroll-area');
        const areaRect = scrollArea ? scrollArea.getBoundingClientRect() : { top: 0, height: window.innerHeight };
        const refY = areaRect.top + Math.min(160, Math.max(90, areaRect.height * 0.24));

        const sections = ['bp-section-1', 'bp-section-2', 'bp-section-3', 'bp-section-4', 'bp-section-5'];
        let activeSectionId = 'bp-section-1';

        if (scrollArea && scrollArea.scrollTop + scrollArea.clientHeight >= scrollArea.scrollHeight - 24) {
            const sec5 = document.getElementById('bp-section-5');
            if (sec5 && sec5.getBoundingClientRect().top < areaRect.top + areaRect.height) {
                activeSectionId = 'bp-section-5';
            }
        }

        if (activeSectionId !== 'bp-section-5') {
            sections.forEach((id) => {
                const el = document.getElementById(id);
                if (el && el.getBoundingClientRect().top <= refY) {
                    activeSectionId = id;
                }
            });
        }

        let activeStageIdx = null;
        let activeGateIdx = null;

        if (activeSectionId === 'bp-section-4' && stagesContainer) {
            const stageCards = Array.from(stagesContainer.querySelectorAll('.bp-stage-card'));
            let matchedStageEl = null;
            for (let i = 0; i < stageCards.length; i++) {
                const rect = stageCards[i].getBoundingClientRect();
                if (rect.top <= refY + 24 && rect.bottom >= areaRect.top + 48) {
                    matchedStageEl = stageCards[i];
                }
            }
            if (!matchedStageEl && stageCards.length > 0) {
                for (let j = 0; j < stageCards.length; j++) {
                    const r = stageCards[j].getBoundingClientRect();
                    if (r.bottom >= areaRect.top + 48 && r.top <= areaRect.top + areaRect.height) {
                        matchedStageEl = stageCards[j];
                        break;
                    }
                }
            }

            if (matchedStageEl) {
                activeStageIdx = parseInt(matchedStageEl.getAttribute('data-sidx'), 10);
                if (!matchedStageEl.classList.contains('is-collapsed')) {
                    const gateCards = Array.from(matchedStageEl.querySelectorAll('.bp-gate-card'));
                    let matchedGateEl = null;
                    for (let k = 0; k < gateCards.length; k++) {
                        const gRect = gateCards[k].getBoundingClientRect();
                        if (gRect.top <= refY + 24 && gRect.bottom >= areaRect.top + 48) {
                            matchedGateEl = gateCards[k];
                        }
                    }
                    if (!matchedGateEl && gateCards.length > 0) {
                        for (let m = 0; m < gateCards.length; m++) {
                            const gr = gateCards[m].getBoundingClientRect();
                            if (gr.bottom >= areaRect.top + 48 && gr.top <= areaRect.top + areaRect.height) {
                                matchedGateEl = gateCards[m];
                                break;
                            }
                        }
                    }
                    if (matchedGateEl) {
                        activeGateIdx = parseInt(matchedGateEl.getAttribute('data-gidx'), 10);
                    }
                }
            }
        }

        return {
            sectionId: activeSectionId,
            stageIdx: Number.isNaN(activeStageIdx) ? null : activeStageIdx,
            gateIdx: Number.isNaN(activeGateIdx) ? null : activeGateIdx,
        };
    }

    function scheduleScrollspyUpdate() {
        if (scrollspyRafId !== null) return;
        scrollspyRafId = window.requestAnimationFrame(() => {
            scrollspyRafId = null;
            if (focusOverrideTarget) {
                activeOutlineState = { ...focusOverrideTarget };
            } else {
                activeOutlineState = computeScrollspyState();
            }
            applyOutlineActiveState();
        });
    }

    function renderOutline() {
        if (!outlineList) return;
        const prevScrollTop = outlineBody ? outlineBody.scrollTop : 0;

        let html = '';
        html +=
            '<button type="button" class="bp-outline-item" data-jump-target="bp-section-1">' +
            '<span class="bp-outline-item-label"><span class="bp-outline-label-text">' +
            esc(t('blueprint_designer.outline_sec_1', {}, '1. Stammdaten')) +
            '</span></span>' +
            '</button>';
        html +=
            '<button type="button" class="bp-outline-item" data-jump-target="bp-section-2">' +
            '<span class="bp-outline-item-label"><span class="bp-outline-label-text">' +
            esc(t('blueprint_designer.outline_sec_2', {}, '2. Governance & Budget')) +
            '</span></span>' +
            '<span class="bp-outline-count">' +
            govSchema.length +
            '</span>' +
            '</button>';
        html +=
            '<button type="button" class="bp-outline-item" data-jump-target="bp-section-3">' +
            '<span class="bp-outline-item-label"><span class="bp-outline-label-text">' +
            esc(t('blueprint_designer.outline_sec_3', {}, '3. Fachfragebogen')) +
            '</span></span>' +
            '<span class="bp-outline-count">' +
            intakeSchema.length +
            '</span>' +
            '</button>';
        html +=
            '<button type="button" class="bp-outline-item" data-jump-target="bp-section-4">' +
            '<span class="bp-outline-item-label"><span class="bp-outline-label-text">' +
            esc(t('blueprint_designer.outline_sec_4', {}, '4. Prozess-Phasen')) +
            '</span></span>' +
            '<span class="bp-outline-count">' +
            stagesDef.length +
            '</span>' +
            '</button>';

        if (!stagesDef.length) {
            html +=
                '<div class="bp-outline-empty">' +
                esc(t('blueprint_designer.outline_no_stages', {}, 'Noch keine Phasen definiert')) +
                '</div>';
        } else {
            stagesDef.forEach((st, sIdx) => {
                const gates = Array.isArray(st.gates) ? st.gates : [];
                const accentClass = 'bp-stage-accent-' + (sIdx % 4);
                const stageLabel =
                    (st.title || '').trim() || t('blueprint_designer.stage_fallback', { num: sIdx + 1 }, 'Phase ' + (sIdx + 1));

                html +=
                    '<button type="button" class="bp-outline-stage ' +
                    accentClass +
                    '" data-jump-target="bp-stage-' +
                    sIdx +
                    '" data-outline-sidx="' +
                    sIdx +
                    '">' +
                    '<span class="bp-outline-item-label">' +
                    '<span class="bp-outline-dot"></span>' +
                    '<span class="bp-outline-label-text">' +
                    esc(stageLabel) +
                    '</span>' +
                    '</span>' +
                    '<span class="bp-outline-count">' +
                    gates.length +
                    '</span>' +
                    '</button>';

                gates.forEach((g, gIdx) => {
                    const gateParity = gIdx % 2 === 0 ? 'bp-gate-even' : 'bp-gate-odd';
                    const gateLabel =
                        (g.title || '').trim() ||
                        (g.gate_key || '').trim() ||
                        t('blueprint_designer.gate_fallback', { num: gIdx + 1 }, 'Gate ' + (gIdx + 1));

                    html +=
                        '<button type="button" class="bp-outline-gate ' +
                        accentClass +
                        ' ' +
                        gateParity +
                        '" data-jump-target="bp-gate-' +
                        sIdx +
                        '-' +
                        gIdx +
                        '" data-outline-sidx="' +
                        sIdx +
                        '" data-outline-gidx="' +
                        gIdx +
                        '">' +
                        '<span class="bp-outline-item-label">' +
                        '<span class="bp-outline-gate-mark"></span>' +
                        '<span class="bp-outline-label-text">' +
                        esc(gateLabel) +
                        '</span>' +
                        '</span>' +
                        '</button>';
                });
            });
        }

        html +=
            '<button type="button" class="bp-outline-item" data-jump-target="bp-section-5">' +
            '<span class="bp-outline-item-label"><span class="bp-outline-label-text">' +
            esc(t('blueprint_designer.outline_sec_5', {}, '5. Abschluss & Transition')) +
            '</span></span>' +
            '</button>';

        outlineList.innerHTML = html;
        if (outlineBody) outlineBody.scrollTop = prevScrollTop;
        updateSectionCountBadges();
        updateToggleAllButtonsLabel();
        scheduleScrollspyUpdate();
    }

    function renderStages() {
        if (!stagesContainer) return;
        if (!stagesDef.length) {
            stagesContainer.innerHTML =
                '<p class="text-muted mb-0">' +
                esc(t('blueprint_designer.stages_empty', {}, 'Noch keine Phasen definiert.')) +
                '</p>';
            renderOutline();
            return;
        }
        let html = '';
        stagesDef.forEach((st, sIdx) => {
            const gates = Array.isArray(st.gates) ? st.gates : [];
            const stageAccentClass = 'bp-stage-accent-' + (sIdx % 4);
            const isStageCollapsed = collapsedStageObjs.has(st);
            const stageCollapseLabel = isStageCollapsed
                ? t('blueprint_designer.stage_expand', {}, 'Phase aufklappen')
                : t('blueprint_designer.stage_collapse', {}, 'Phase einklappen');
            const gatesCountLabel =
                gates.length === 1
                    ? t('blueprint_designer.count_gate_one', {}, '1 Gate')
                    : t('blueprint_designer.count_gate_other', { count: gates.length }, `${gates.length} Gates`);

            html +=
                '<div class="bp-stage-card ' +
                stageAccentClass +
                (isStageCollapsed ? ' is-collapsed' : '') +
                '" id="bp-stage-' +
                sIdx +
                '" data-sidx="' +
                sIdx +
                '">' +
                '<div class="bp-stage-header">' +
                '<div class="bp-stage-header-inputs">' +
                '<button type="button" class="bp-collapse-toggle btn-toggle-stage-collapse" data-sidx="' +
                sIdx +
                '" aria-expanded="' +
                (!isStageCollapsed ? 'true' : 'false') +
                '" title="' +
                esc(stageCollapseLabel) +
                '" aria-label="' +
                esc(stageCollapseLabel) +
                '">' +
                (isStageCollapsed ? SVG_ICONS.chevronRight : SVG_ICONS.chevronDown) +
                '</button>' +
                '<input type="text" class="form-control form-control-sm stage-key text-mono" data-sidx="' +
                sIdx +
                '" style="max-width:180px;" value="' +
                esc(st.stage_key) +
                '" placeholder="stage_key">' +
                '<input type="text" class="form-control form-control-sm stage-title font-weight-bold" data-sidx="' +
                sIdx +
                '" style="max-width:300px;" value="' +
                esc(st.title) +
                '" placeholder="' +
                esc(t('blueprint_designer.stage_title_ph', {}, 'Phasen-Titel')) +
                '">' +
                '<input type="text" class="form-control form-control-sm stage-desc" data-sidx="' +
                sIdx +
                '" style="flex-grow:1;min-width:180px;" value="' +
                esc(st.description || '') +
                '" placeholder="' +
                esc(t('blueprint_designer.stage_desc_ph', {}, 'Beschreibung der Phase')) +
                '">' +
                '</div>' +
                '<div class="d-flex gap-1 align-items-center">' +
                '<span class="badge badge-neutral">' +
                esc(gatesCountLabel) +
                '</span>' +
                (sIdx > 0
                    ? '<button type="button" class="btn btn-outline btn-sm btn-move-stage-up" data-sidx="' +
                      sIdx +
                      '" title="' +
                      esc(t('blueprint_designer.stage_move_up', {}, 'Phase nach oben')) +
                      '" aria-label="' +
                      esc(t('blueprint_designer.stage_move_up', {}, 'Phase nach oben')) +
                      '">' +
                      SVG_ICONS.arrowUp +
                      '</button>'
                    : '') +
                (sIdx < stagesDef.length - 1
                    ? '<button type="button" class="btn btn-outline btn-sm btn-move-stage-down" data-sidx="' +
                      sIdx +
                      '" title="' +
                      esc(t('blueprint_designer.stage_move_down', {}, 'Phase nach unten')) +
                      '" aria-label="' +
                      esc(t('blueprint_designer.stage_move_down', {}, 'Phase nach unten')) +
                      '">' +
                      SVG_ICONS.arrowDown +
                      '</button>'
                    : '') +
                '<button type="button" class="btn btn-outline btn-sm text-danger btn-del-stage" data-sidx="' +
                sIdx +
                '">' +
                esc(t('blueprint_designer.stage_delete', {}, 'Phase löschen')) +
                '</button>' +
                '</div>' +
                '</div>' +
                '<div class="bp-stage-body">';

            if (!gates.length) {
                html +=
                    '<p class="text-muted small mb-0">' +
                    esc(t('blueprint_designer.stage_no_gates', {}, 'Keine Gates in dieser Phase.')) +
                    '</p>';
            } else {
                gates.forEach((g, gIdx) => {
                    const prefCatsStr = Array.isArray(g.preferred_document_categories)
                        ? g.preferred_document_categories.join(', ')
                        : '';
                    const reqCatsStr = Array.isArray(g.required_document_categories)
                        ? g.required_document_categories.join(', ')
                        : '';
                    const gFields = Array.isArray(g.form_schema) ? g.form_schema : [];
                    const gDeps = Array.isArray(g.depends_on_gate_keys) ? g.depends_on_gate_keys : [];
                    const gateParityClass = gIdx % 2 === 0 ? 'bp-gate-even' : 'bp-gate-odd';
                    const isGateCollapsed = collapsedGateObjs.has(g);
                    const hasCond = Boolean(normalizeCondition(g.condition));
                    const hasAutoApprove = Boolean(normalizeCondition(g.auto_approve_condition));
                    let depsChipsHtml = '';
                    let depsHiddenInputs = '';

                    if (!gDeps.length) {
                        depsChipsHtml =
                            '<span class="badge badge-success">' +
                            esc(t('blueprint_designer.gate_no_deps_chip', {}, 'Keine Voraussetzungen (Start-Gate)')) +
                            '</span>';
                    } else {
                        gDeps.forEach((depKey) => {
                            const depInfo = getGateByKey(depKey);
                            const depTitle = depInfo ? depInfo.title : depKey;
                            const depStage = depInfo ? depInfo.stageTitle : '';
                            depsChipsHtml +=
                                '<span class="badge badge-info gate-dep-chip" style="display:inline-flex;align-items:center;gap:0.35rem;" title="' +
                                esc(t('blueprint_designer.gate_dep_phase_title', { stage: depStage }, 'Phase: ' + depStage)) +
                                '">' +
                                (depStage ? '<span style="opacity:0.8;">[' + esc(depStage) + ']</span> ' : '') +
                                '<strong>' +
                                esc(depTitle) +
                                '</strong> <code>(' +
                                esc(depKey) +
                                ')</code>' +
                                '<button type="button" class="btn-del-dep-chip" data-sidx="' +
                                sIdx +
                                '" data-gidx="' +
                                gIdx +
                                '" data-dep="' +
                                esc(depKey) +
                                '" style="background:transparent;border:none;color:inherit;padding:0;cursor:pointer;display:inline-flex;" title="' +
                                esc(t('blueprint_designer.gate_dep_remove', {}, 'Abhängigkeit entfernen')) +
                                '" aria-label="' +
                                esc(t('blueprint_designer.gate_dep_remove', {}, 'Abhängigkeit entfernen')) +
                                '">' +
                                SVG_ICONS.close +
                                '</button>' +
                                '</span>';
                            depsHiddenInputs +=
                                '<input type="hidden" class="gate-dep-val" data-sidx="' +
                                sIdx +
                                '" data-gidx="' +
                                gIdx +
                                '" value="' +
                                esc(depKey) +
                                '">';
                        });
                    }

                    const depsBadge =
                        gDeps.length > 0
                            ? '<span class="badge badge-primary">' +
                              esc(
                                  gDeps.length === 1
                                      ? t('blueprint_designer.gate_preds_one', {}, '1 Vorgänger')
                                      : t('blueprint_designer.gate_preds_other', { count: gDeps.length }, `${gDeps.length} Vorgänger`)
                              ) +
                              '</span>'
                            : '<span class="badge badge-success">' +
                              esc(t('blueprint_designer.gate_start_badge', {}, 'Start-Gate')) +
                              '</span>';
                    const gateCollapseLabel = isGateCollapsed
                        ? t('blueprint_designer.gate_expand', {}, 'Gate aufklappen')
                        : t('blueprint_designer.gate_collapse', {}, 'Gate einklappen');
                    const gateQCountLabel =
                        gFields.length === 1
                            ? t('blueprint_designer.gate_check_q_one', {}, '1 Prüffrage')
                            : t('blueprint_designer.gate_check_q_other', { count: gFields.length }, `${gFields.length} Prüffragen`);

                    html +=
                        '<div class="bp-field-card bp-gate-card ' +
                        gateParityClass +
                        (isGateCollapsed ? ' is-collapsed' : '') +
                        ' mt-2" id="bp-gate-' +
                        sIdx +
                        '-' +
                        gIdx +
                        '" data-sidx="' +
                        sIdx +
                        '" data-gidx="' +
                        gIdx +
                        '">' +
                        '<div class="bp-gate-header">' +
                        '<div class="bp-gate-header-main">' +
                        '<button type="button" class="bp-collapse-toggle btn-toggle-gate-collapse" data-sidx="' +
                        sIdx +
                        '" data-gidx="' +
                        gIdx +
                        '" aria-expanded="' +
                        (!isGateCollapsed ? 'true' : 'false') +
                        '" title="' +
                        esc(gateCollapseLabel) +
                        '" aria-label="' +
                        esc(gateCollapseLabel) +
                        '">' +
                        (isGateCollapsed ? SVG_ICONS.chevronRight : SVG_ICONS.chevronDown) +
                        '</button>' +
                        '<button type="button" class="bp-gate-header-trigger" data-sidx="' +
                        sIdx +
                        '" data-gidx="' +
                        gIdx +
                        '">' +
                        '<span class="bp-gate-header-title">' +
                        esc((g.title || '').trim() || t('blueprint_designer.gate_new_title_fallback', {}, 'Neues Prüf-Gate')) +
                        '</span>' +
                        '<code class="bp-gate-header-key">' +
                        esc((g.gate_key || '').trim()) +
                        '</code>' +
                        '</button>' +
                        '<div class="bp-gate-header-badges">' +
                        depsBadge +
                        (hasCond
                            ? '<span class="badge badge-info">' +
                              esc(t('blueprint_designer.gate_badge_conditional', {}, 'Bedingt')) +
                              '</span>'
                            : '') +
                        (hasAutoApprove
                            ? '<span class="badge badge-warning">' +
                              esc(t('blueprint_designer.gate_badge_auto_approve', {}, 'Auto-Freigabe')) +
                              '</span>'
                            : '') +
                        '<span class="badge badge-neutral">' +
                        esc(gateQCountLabel) +
                        '</span>' +
                        '</div>' +
                        '</div>' +
                        '<div class="d-flex gap-1 align-items-center">' +
                        (gIdx > 0
                            ? '<button type="button" class="btn btn-outline btn-sm btn-move-gate-up" data-sidx="' +
                              sIdx +
                              '" data-gidx="' +
                              gIdx +
                              '" title="' +
                              esc(t('blueprint_designer.gate_move_up', {}, 'Gate nach oben')) +
                              '" aria-label="' +
                              esc(t('blueprint_designer.gate_move_up', {}, 'Gate nach oben')) +
                              '">' +
                              SVG_ICONS.arrowUp +
                              '</button>'
                            : '') +
                        (gIdx < gates.length - 1
                            ? '<button type="button" class="btn btn-outline btn-sm btn-move-gate-down" data-sidx="' +
                              sIdx +
                              '" data-gidx="' +
                              gIdx +
                              '" title="' +
                              esc(t('blueprint_designer.gate_move_down', {}, 'Gate nach unten')) +
                              '" aria-label="' +
                              esc(t('blueprint_designer.gate_move_down', {}, 'Gate nach unten')) +
                              '">' +
                              SVG_ICONS.arrowDown +
                              '</button>'
                            : '') +
                        '<button type="button" class="btn btn-outline btn-sm text-danger btn-del-gate" data-sidx="' +
                        sIdx +
                        '" data-gidx="' +
                        gIdx +
                        '">' +
                        esc(t('blueprint_designer.gate_delete', {}, 'Löschen')) +
                        '</button>' +
                        '</div>' +
                        '</div>' +
                        '<div class="bp-gate-body">' +
                        '<div class="bp-gate-primary-grid">' +
                        '<div><label class="small font-weight-bold">' +
                        esc(t('blueprint_designer.gate_label_title', {}, 'Fachbereich / Gate-Titel *')) +
                        '</label>' +
                        '<input type="text" class="form-control form-control-sm gate-title" data-sidx="' +
                        sIdx +
                        '" data-gidx="' +
                        gIdx +
                        '" value="' +
                        esc(g.title) +
                        '" placeholder="' +
                        esc(t('blueprint_designer.gate_ph_title', {}, 'z. B. Informationssicherheit (ISB)')) +
                        '"></div>' +
                        '<div><label class="small font-weight-bold">' +
                        esc(t('blueprint_designer.gate_label_key', {}, 'Gate-Schlüssel *')) +
                        '</label>' +
                        '<input type="text" class="form-control form-control-sm gate-key text-mono" data-sidx="' +
                        sIdx +
                        '" data-gidx="' +
                        gIdx +
                        '" value="' +
                        esc(g.gate_key) +
                        '" placeholder="' +
                        esc(t('blueprint_designer.gate_ph_key', {}, 'z. B. isb_security')) +
                        '"></div>' +
                        '<div><label class="small font-weight-bold">' +
                        esc(t('blueprint_designer.gate_label_atype', {}, 'Zuständigkeitstyp')) +
                        '</label>' +
                        '<select class="form-control form-control-sm gate-atype" data-sidx="' +
                        sIdx +
                        '" data-gidx="' +
                        gIdx +
                        '">' +
                        '<option value="role" ' +
                        (g.assignee_type === 'role' ? 'selected' : '') +
                        '>' +
                        esc(t('blueprint_designer.atype_role', {}, 'Rolle')) +
                        '</option>' +
                        '<option value="service_center" ' +
                        (g.assignee_type === 'service_center' ? 'selected' : '') +
                        '>' +
                        esc(t('blueprint_designer.atype_service_center', {}, 'Service-Center')) +
                        '</option>' +
                        '<option value="service_center_lead" ' +
                        (g.assignee_type === 'service_center_lead' ? 'selected' : '') +
                        '>' +
                        esc(t('blueprint_designer.atype_service_center_lead', {}, 'Teamleitung (Service-Center)')) +
                        '</option>' +
                        '<option value="position" ' +
                        (g.assignee_type === 'position' ? 'selected' : '') +
                        '>' +
                        esc(t('blueprint_designer.atype_position', {}, 'Organisationsstelle (IRM)')) +
                        '</option>' +
                        '<option value="user" ' +
                        (g.assignee_type === 'user' ? 'selected' : '') +
                        '>' +
                        esc(t('blueprint_designer.atype_user', {}, 'Fester Benutzer')) +
                        '</option>' +
                        '<option value="requester" ' +
                        (g.assignee_type === 'requester' ? 'selected' : '') +
                        '>' +
                        esc(t('blueprint_designer.atype_requester', {}, 'Antragsteller')) +
                        '</option>' +
                        '<option value="business_owner" ' +
                        (g.assignee_type === 'business_owner' ? 'selected' : '') +
                        '>' +
                        esc(t('blueprint_designer.assignee_business_owner', {}, 'Anwendungsverantwortung (aus Antrag)')) +
                        '</option>' +
                        '<option value="functional_admin" ' +
                        (g.assignee_type === 'functional_admin' ? 'selected' : '') +
                        '>' +
                        esc(t('blueprint_designer.assignee_functional_admin', {}, 'Fachliche Administration (aus Antrag)')) +
                        '</option>' +
                        '<option value="technical_owner" ' +
                        (g.assignee_type === 'technical_owner' ? 'selected' : '') +
                        '>' +
                        esc(t('blueprint_designer.assignee_technical_owner', {}, 'Technische Administration (aus Antrag)')) +
                        '</option>' +
                        '</select></div>' +
                        '<div><label class="small font-weight-bold">' +
                        esc(t('blueprint_designer.gate_label_aval', {}, 'Zuständige Einheit / Rolle')) +
                        '</label>' +
                        renderAssigneeValueSelect(sIdx, gIdx, g.assignee_type || 'role', g.assignee_value) +
                        '</div>' +
                        '</div>' +
                        '<div class="bp-gate-meta-grid">' +
                        '<div><label class="small text-muted font-weight-bold">' +
                        esc(t('blueprint_designer.gate_label_quorum', {}, 'Quorum (Stimmen)')) +
                        '</label>' +
                        '<input type="number" min="1" max="10" class="form-control form-control-sm gate-quorum" data-sidx="' +
                        sIdx +
                        '" data-gidx="' +
                        gIdx +
                        '" value="' +
                        (g.required_approvals_count || 1) +
                        '"></div>' +
                        '<div><label class="small text-muted">' +
                        esc(t('blueprint_designer.gate_label_sla', {}, 'Bearbeitungsfrist (Minuten)')) +
                        '</label>' +
                        '<input type="number" min="0" step="30" class="form-control form-control-sm gate-sla" data-sidx="' +
                        sIdx +
                        '" data-gidx="' +
                        gIdx +
                        '" placeholder="' +
                        esc(t('blueprint_designer.gate_ph_sla', {}, 'z. B. 1440')) +
                        '" value="' +
                        (g.sla_target_minutes || '') +
                        '"></div>' +
                        '<div><label class="small text-muted">' +
                        esc(t('blueprint_designer.gate_label_ai_docs', {}, 'KI-Dokumentfokus (Kategorien)')) +
                        '</label>' +
                        '<input type="text" class="form-control form-control-sm gate-docs" data-sidx="' +
                        sIdx +
                        '" data-gidx="' +
                        gIdx +
                        '" placeholder="toms_security, avv_gdpr" value="' +
                        esc(prefCatsStr) +
                        '"></div>' +
                        '<div><label class="small text-muted font-weight-bold">' +
                        esc(t('blueprint_designer.gate_label_req_docs', {}, 'Pflicht-Dokumente vor Freigabe')) +
                        '</label>' +
                        '<input type="text" class="form-control form-control-sm gate-req-docs" data-sidx="' +
                        sIdx +
                        '" data-gidx="' +
                        gIdx +
                        '" placeholder="' +
                        esc(t('blueprint_designer.gate_ph_req_docs', {}, 'z. B. avv_gdpr, commercial_offer')) +
                        '" value="' +
                        esc(reqCatsStr) +
                        '"></div>' +
                        '</div>' +
                        renderGateConditionBox(sIdx, gIdx, g.condition) +
                        renderGateAutoApproveBox(sIdx, gIdx, g.auto_approve_condition) +
                        '<div class="gate-dag-bar proc-subbox-surface mt-2" data-sidx="' +
                        sIdx +
                        '" data-gidx="' +
                        gIdx +
                        '">' +
                        '<div class="flex-between mb-1" style="flex-wrap:wrap;gap:0.4rem;">' +
                        '<div class="d-flex align-items-center gap-2">' +
                        '<span class="small font-weight-bold">' +
                        SVG_ICONS.branch +
                        ' ' +
                        esc(t('blueprint_designer.gate_dag_heading', {}, 'Vorausgesetzte Gates (DAG):')) +
                        '</span>' +
                        depsBadge +
                        '</div>' +
                        '<button type="button" class="btn btn-outline btn-sm btn-edit-gate-deps" data-sidx="' +
                        sIdx +
                        '" data-gidx="' +
                        gIdx +
                        '">' +
                        SVG_ICONS.sliders +
                        ' ' +
                        esc(t('blueprint_designer.gate_dag_edit_btn', {}, 'Vorgänger bearbeiten')) +
                        '</button>' +
                        '</div>' +
                        '<div class="badge-list mt-1">' +
                        depsChipsHtml +
                        '</div>' +
                        depsHiddenInputs +
                        '</div>' +
                        '<div class="mt-2 pt-2" style="border-top:1px dashed var(--border-color);">' +
                        '<div class="mb-1"><span class="small font-weight-bold">' +
                        esc(
                            t(
                                'blueprint_designer.gate_checklist_heading',
                                { count: gFields.length },
                                `Gate-Checkliste / Prüffragen (${gFields.length})`
                            )
                        ) +
                        '</span></div>';

                    gFields.forEach((gf, fIdx) => {
                        const gfOpts = Array.isArray(gf.options)
                            ? gf.options.map((o) => (o.value || '') + ':' + (o.label || '')).join(', ')
                            : '';
                        html +=
                            '<div style="display:grid;grid-template-columns:1fr 1.5fr 0.8fr 1.4fr auto;gap:0.4rem;margin-bottom:0.35rem;align-items:center;">' +
                            '<input type="text" class="form-control form-control-sm gf-key text-mono" data-sidx="' +
                            sIdx +
                            '" data-gidx="' +
                            gIdx +
                            '" data-fidx="' +
                            fIdx +
                            '" placeholder="' +
                            esc(t('blueprint_designer.gf_ph_key', {}, 'feld_key')) +
                            '" value="' +
                            esc(gf.key) +
                            '">' +
                            '<input type="text" class="form-control form-control-sm gf-label" data-sidx="' +
                            sIdx +
                            '" data-gidx="' +
                            gIdx +
                            '" data-fidx="' +
                            fIdx +
                            '" placeholder="' +
                            esc(t('blueprint_designer.gf_ph_label', {}, 'Prüffrage / Label')) +
                            '" value="' +
                            esc(gf.label) +
                            '">' +
                            '<select class="form-control form-control-sm gf-type" data-sidx="' +
                            sIdx +
                            '" data-gidx="' +
                            gIdx +
                            '" data-fidx="' +
                            fIdx +
                            '">' +
                            '<option value="select" ' +
                            (gf.type === 'select' ? 'selected' : '') +
                            '>' +
                            esc(t('blueprint_designer.gf_type_select', {}, 'Auswahl')) +
                            '</option>' +
                            '<option value="textarea" ' +
                            (gf.type === 'textarea' ? 'selected' : '') +
                            '>' +
                            esc(t('blueprint_designer.gf_type_textarea', {}, 'Textbereich')) +
                            '</option>' +
                            '<option value="text" ' +
                            (gf.type === 'text' ? 'selected' : '') +
                            '>' +
                            esc(t('blueprint_designer.gf_type_text', {}, 'Text')) +
                            '</option>' +
                            '<option value="date" ' +
                            (gf.type === 'date' ? 'selected' : '') +
                            '>' +
                            esc(t('blueprint_designer.gf_type_date', {}, 'Datum')) +
                            '</option>' +
                            '</select>' +
                            '<input type="text" class="form-control form-control-sm gf-opts" data-sidx="' +
                            sIdx +
                            '" data-gidx="' +
                            gIdx +
                            '" data-fidx="' +
                            fIdx +
                            '" placeholder="' +
                            esc(t('blueprint_designer.gf_ph_opts', {}, 'ok:Erfüllt, nok:Nicht erfüllt')) +
                            '" value="' +
                            esc(gfOpts) +
                            '">' +
                            '<button type="button" class="btn btn-outline btn-sm text-danger btn-del-gf" data-sidx="' +
                            sIdx +
                            '" data-gidx="' +
                            gIdx +
                            '" data-fidx="' +
                            fIdx +
                            '" aria-label="' +
                            esc(t('blueprint_designer.gf_remove_aria', {}, 'Prüffrage entfernen')) +
                            '">' +
                            SVG_ICONS.close +
                            '</button>' +
                            '</div>';
                    });

                    html +=
                        '<div class="mt-2">' +
                        '<button type="button" class="btn btn-outline btn-sm bp-dashed-btn btn-add-gate-field" data-sidx="' +
                        sIdx +
                        '" data-gidx="' +
                        gIdx +
                        '">' +
                        esc(t('blueprint_designer.gf_add_btn', {}, 'Prüffrage hinzufügen')) +
                        '</button>' +
                        '</div></div>';

                    const gTestCases = Array.isArray(g.default_test_cases) ? g.default_test_cases : [];
                    html +=
                        '<div class="mt-2 pt-2" style="border-top:1px dashed var(--border-color);">' +
                        '<div class="mb-1"><span class="small font-weight-bold">' +
                        esc(
                            t(
                                'blueprint_designer.tc_heading',
                                { count: gTestCases.length },
                                `Standard-Testfälle (${gTestCases.length})`
                            )
                        ) +
                        '</span></div>';

                    if (!gTestCases.length) {
                        html +=
                            '<p class="text-muted small mb-1"><em>' +
                            esc(t('blueprint_designer.tc_empty', {}, 'Keine Standard-Testfälle hinterlegt.')) +
                            '</em></p>';
                    } else {
                        gTestCases.forEach((tc, tcIdx) => {
                            html +=
                                '<div style="display:grid;grid-template-columns:1.5fr 2fr auto;gap:0.4rem;margin-bottom:0.35rem;align-items:center;">' +
                                '<input type="text" class="form-control form-control-sm tc-title" data-sidx="' +
                                sIdx +
                                '" data-gidx="' +
                                gIdx +
                                '" data-tcidx="' +
                                tcIdx +
                                '" placeholder="' +
                                esc(t('blueprint_designer.tc_ph_title', {}, 'Funktionsbezeichnung / Testfall')) +
                                '" value="' +
                                esc(tc.title || '') +
                                '">' +
                                '<input type="text" class="form-control form-control-sm tc-expected" data-sidx="' +
                                sIdx +
                                '" data-gidx="' +
                                gIdx +
                                '" data-tcidx="' +
                                tcIdx +
                                '" placeholder="' +
                                esc(t('blueprint_designer.tc_ph_expected', {}, 'Erwartetes Verhalten')) +
                                '" value="' +
                                esc(tc.expected || '') +
                                '">' +
                                '<button type="button" class="btn btn-outline btn-sm text-danger btn-del-tc" data-sidx="' +
                                sIdx +
                                '" data-gidx="' +
                                gIdx +
                                '" data-tcidx="' +
                                tcIdx +
                                '" aria-label="' +
                                esc(t('blueprint_designer.tc_remove_aria', {}, 'Testfall entfernen')) +
                                '">' +
                                SVG_ICONS.close +
                                '</button>' +
                                '</div>';
                        });
                    }

                    html +=
                        '<div class="mt-2">' +
                        '<button type="button" class="btn btn-outline btn-sm bp-dashed-btn btn-add-gate-tc" data-sidx="' +
                        sIdx +
                        '" data-gidx="' +
                        gIdx +
                        '">' +
                        esc(t('blueprint_designer.tc_add_btn', {}, 'Standard-Testfall hinzufügen')) +
                        '</button>' +
                        '</div></div></div></div>';
                });
            }

            html +=
                '<div class="mt-3">' +
                '<button type="button" class="btn btn-outline btn-sm bp-dashed-btn btn-add-gate" data-sidx="' +
                sIdx +
                '">' +
                esc(t('blueprint_designer.stage_add_gate_btn', {}, 'Prüf-Gate zu dieser Phase hinzufügen')) +
                '</button>' +
                '</div></div></div>';
        });

        stagesContainer.innerHTML = html;
        renderOutline();
        const dagWrapper = document.getElementById('dag-graph-wrapper');
        if (dagWrapper && dagWrapper.style.display !== 'none') {
            renderDagGraph();
        }
    }

    function parseOptionsString(raw) {
        if (!raw || !raw.trim()) return [];
        return raw
            .split(',')
            .map((part) => {
                const p = part.trim();
                if (!p) return null;
                const colonPos = p.indexOf(':');
                if (colonPos > -1) {
                    return { value: p.substring(0, colonPos).trim(), label: p.substring(colonPos + 1).trim() };
                }
                return { value: p, label: p };
            })
            .filter(Boolean);
    }

    function syncFromDom() {
        document.querySelectorAll('.gov-key').forEach((el) => {
            const idx = parseInt(el.getAttribute('data-idx'), 10);
            if (govSchema[idx] && !isStandardGovKey(govSchema[idx].key)) {
                govSchema[idx].key = el.value.trim();
            }
        });
        document.querySelectorAll('.gov-label').forEach((el) => {
            const idx = parseInt(el.getAttribute('data-idx'), 10);
            if (govSchema[idx]) govSchema[idx].label = el.value.trim();
        });
        document.querySelectorAll('.gov-type').forEach((el) => {
            const idx = parseInt(el.getAttribute('data-idx'), 10);
            if (govSchema[idx] && !isStandardGovKey(govSchema[idx].key)) {
                govSchema[idx].type = el.value;
            }
        });
        document.querySelectorAll('.gov-opts-source').forEach((el) => {
            const idx = parseInt(el.getAttribute('data-idx'), 10);
            if (!govSchema[idx]) return;
            const val = el.value.trim();
            if (val === 'custom') delete govSchema[idx].options_source;
            else govSchema[idx].options_source = val;
        });
        document.querySelectorAll('.gov-opts').forEach((el) => {
            const idx = parseInt(el.getAttribute('data-idx'), 10);
            if (!govSchema[idx]) return;
            const opts = parseOptionsString(el.value);
            if (opts.length) govSchema[idx].options = opts;
            else delete govSchema[idx].options;
        });
        document.querySelectorAll('.gov-help').forEach((el) => {
            const idx = parseInt(el.getAttribute('data-idx'), 10);
            if (govSchema[idx]) govSchema[idx].help_text = el.value.trim();
        });
        document.querySelectorAll('.gov-placeholder').forEach((el) => {
            const idx = parseInt(el.getAttribute('data-idx'), 10);
            if (govSchema[idx]) govSchema[idx].placeholder = el.value.trim();
        });
        document.querySelectorAll('.gov-req').forEach((el) => {
            const idx = parseInt(el.getAttribute('data-idx'), 10);
            if (govSchema[idx]) govSchema[idx].required = el.checked;
        });
        document.querySelectorAll('.gov-active').forEach((el) => {
            const idx = parseInt(el.getAttribute('data-idx'), 10);
            if (govSchema[idx]) govSchema[idx].is_active = el.checked;
        });
        govSchema.forEach((f) => {
            if (isPermanentGovKey(f.key)) {
                f.required = true;
                f.is_active = true;
            }
        });

        document.querySelectorAll('.intake-key').forEach((el) => {
            const idx = parseInt(el.getAttribute('data-idx'), 10);
            if (intakeSchema[idx]) intakeSchema[idx].key = el.value.trim();
        });
        document.querySelectorAll('.intake-label').forEach((el) => {
            const idx = parseInt(el.getAttribute('data-idx'), 10);
            if (intakeSchema[idx]) intakeSchema[idx].label = el.value.trim();
        });
        document.querySelectorAll('.intake-type').forEach((el) => {
            const idx = parseInt(el.getAttribute('data-idx'), 10);
            if (intakeSchema[idx]) intakeSchema[idx].type = el.value;
        });
        document.querySelectorAll('.intake-opts-source').forEach((el) => {
            const idx = parseInt(el.getAttribute('data-idx'), 10);
            if (!intakeSchema[idx]) return;
            const val = el.value.trim();
            if (val === 'custom') delete intakeSchema[idx].options_source;
            else intakeSchema[idx].options_source = val;
        });
        document.querySelectorAll('.intake-opts').forEach((el) => {
            const idx = parseInt(el.getAttribute('data-idx'), 10);
            if (!intakeSchema[idx]) return;
            const opts = parseOptionsString(el.value);
            if (opts.length) intakeSchema[idx].options = opts;
            else delete intakeSchema[idx].options;
        });
        document.querySelectorAll('.intake-help').forEach((el) => {
            const idx = parseInt(el.getAttribute('data-idx'), 10);
            if (intakeSchema[idx]) intakeSchema[idx].help_text = el.value.trim();
        });
        document.querySelectorAll('.intake-cond-enabled').forEach((chk) => {
            const idx = parseInt(chk.getAttribute('data-idx'), 10);
            if (!intakeSchema[idx]) return;
            if (chk.checked) {
                const box = chk.closest('.intake-cond-box');
                if (!box) return;
                const fSel = box.querySelector('.intake-cond-field');
                const fCustom = box.querySelector('.intake-cond-custom-field');
                const opSel = box.querySelector('.intake-cond-op');
                const valSel = box.querySelector('.intake-cond-val-select');
                const valInp = box.querySelector('.intake-cond-val-text');

                const fieldVal =
                    fSel && fSel.value === '__custom__' ? (fCustom ? fCustom.value.trim() : '') : fSel ? fSel.value.trim() : '';
                const opVal = opSel ? opSel.value : 'equals';
                let valVal = '';
                if (opVal === 'is_not_empty' || opVal === 'is_empty' || opVal === 'not_empty' || opVal === 'empty') {
                    valVal = '1';
                } else if (valSel && valSel.style.display !== 'none') {
                    valVal = valSel.value;
                } else if (valInp) {
                    valVal = valInp.value.trim();
                }
                intakeSchema[idx].depends_on = { field: fieldVal, operator: opVal, value: valVal };
            } else {
                delete intakeSchema[idx].depends_on;
            }
        });
        document.querySelectorAll('.intake-req').forEach((el) => {
            const idx = parseInt(el.getAttribute('data-idx'), 10);
            if (intakeSchema[idx]) intakeSchema[idx].required = el.checked;
        });

        document.querySelectorAll('.stage-key').forEach((el) => {
            const s = parseInt(el.getAttribute('data-sidx'), 10);
            if (stagesDef[s]) stagesDef[s].stage_key = el.value.trim();
        });
        document.querySelectorAll('.stage-title').forEach((el) => {
            const s = parseInt(el.getAttribute('data-sidx'), 10);
            if (stagesDef[s]) stagesDef[s].title = el.value.trim();
        });
        document.querySelectorAll('.stage-desc').forEach((el) => {
            const s = parseInt(el.getAttribute('data-sidx'), 10);
            if (stagesDef[s]) stagesDef[s].description = el.value.trim();
        });

        document.querySelectorAll('.gate-key').forEach((el) => {
            const s = parseInt(el.getAttribute('data-sidx'), 10);
            const g = parseInt(el.getAttribute('data-gidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g]) stagesDef[s].gates[g].gate_key = el.value.trim();
        });
        document.querySelectorAll('.gate-title').forEach((el) => {
            const s = parseInt(el.getAttribute('data-sidx'), 10);
            const g = parseInt(el.getAttribute('data-gidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g]) stagesDef[s].gates[g].title = el.value.trim();
        });
        document.querySelectorAll('.gate-atype').forEach((el) => {
            const s = parseInt(el.getAttribute('data-sidx'), 10);
            const g = parseInt(el.getAttribute('data-gidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g]) {
                stagesDef[s].gates[g].assignee_type = el.value;
                if (el.value === 'requester') stagesDef[s].gates[g].assignee_value = 'requester';
                if (el.value === 'business_owner' || el.value === 'functional_admin' || el.value === 'technical_owner') {
                    stagesDef[s].gates[g].assignee_value = 'selected';
                }
            }
        });
        document.querySelectorAll('.gate-aval').forEach((el) => {
            const s = parseInt(el.getAttribute('data-sidx'), 10);
            const g = parseInt(el.getAttribute('data-gidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g]) stagesDef[s].gates[g].assignee_value = el.value.trim();
        });

        stagesDef.forEach((st, s) => {
            (st.gates || []).forEach((g, gIdx) => {
                const depInputs = document.querySelectorAll('.gate-dep-val[data-sidx="' + s + '"][data-gidx="' + gIdx + '"]');
                const checkedDeps = [];
                depInputs.forEach((chk) => {
                    const v = chk.value.trim();
                    if (v && !checkedDeps.includes(v)) checkedDeps.push(v);
                });
                const barEl = document.querySelector('.gate-dag-bar[data-sidx="' + s + '"][data-gidx="' + gIdx + '"]');
                if (barEl) {
                    g.depends_on_gate_keys = checkedDeps;
                }
            });
        });

        document.querySelectorAll('.gate-cond-enabled').forEach((chk) => {
            const s = parseInt(chk.getAttribute('data-sidx'), 10);
            const g = parseInt(chk.getAttribute('data-gidx'), 10);
            if (!stagesDef[s] || !stagesDef[s].gates[g]) return;
            if (chk.checked) {
                const box = chk.closest('.gate-cond-box');
                if (!box) return;
                const fSel = box.querySelector('.gate-cond-field');
                const fCustom = box.querySelector('.gate-cond-custom-field');
                const opSel = box.querySelector('.gate-cond-op');
                const valSel = box.querySelector('.gate-cond-val-select');
                const valInp = box.querySelector('.gate-cond-val-text');

                const fieldVal =
                    fSel && fSel.value === '__custom__' ? (fCustom ? fCustom.value.trim() : '') : fSel ? fSel.value.trim() : '';
                const opVal = opSel ? opSel.value : 'equals';
                let valVal = '';
                if (opVal === 'is_not_empty' || opVal === 'is_empty' || opVal === 'not_empty' || opVal === 'empty') {
                    valVal = '1';
                } else if (valSel && valSel.style.display !== 'none') {
                    valVal = valSel.value;
                } else if (valInp) {
                    valVal = valInp.value.trim();
                }

                const primaryRule = {
                    field: fieldVal,
                    operator: opVal,
                    value: (opVal === 'in' || opVal === 'not_in') && valVal.includes('|') ? valVal.split('|') : valVal,
                };

                const r2Chk = box.querySelector('.gate-cond-rule2-enabled');
                const matchSel = box.querySelector('.gate-cond-match');
                const fSel2 = box.querySelector('.gate-cond-field2');
                const opSel2 = box.querySelector('.gate-cond-op2');
                const valInp2 = box.querySelector('.gate-cond-val2');

                if (r2Chk && r2Chk.checked && fSel2 && fSel2.value.trim() !== '') {
                    const opVal2 = opSel2 ? opSel2.value : 'equals';
                    const rawVal2 = valInp2 ? valInp2.value.trim() : '';
                    const secondaryRule = {
                        field: fSel2.value.trim(),
                        operator: opVal2,
                        value: (opVal2 === 'in' || opVal2 === 'not_in') && rawVal2.includes('|') ? rawVal2.split('|') : rawVal2,
                    };
                    stagesDef[s].gates[g].condition = {
                        match: matchSel && matchSel.value === 'any' ? 'any' : 'all',
                        rules: [primaryRule, secondaryRule],
                    };
                } else {
                    stagesDef[s].gates[g].condition = primaryRule;
                }
            } else {
                stagesDef[s].gates[g].condition = null;
            }
        });

        document.querySelectorAll('.gate-auto-enabled').forEach((chk) => {
            const s = parseInt(chk.getAttribute('data-sidx'), 10);
            const g = parseInt(chk.getAttribute('data-gidx'), 10);
            if (!stagesDef[s] || !stagesDef[s].gates[g]) return;
            if (chk.checked) {
                const box = chk.closest('.gate-auto-box');
                if (!box) return;
                const fSel = box.querySelector('.gate-auto-field');
                const opSel = box.querySelector('.gate-auto-op');
                const valInp = box.querySelector('.gate-auto-val');
                const fieldVal = fSel ? fSel.value.trim() : '';
                const opVal = opSel ? opSel.value : 'less_than_or_equal';
                const valVal = valInp ? valInp.value.trim() : '';
                if (fieldVal) {
                    stagesDef[s].gates[g].auto_approve_condition = {
                        field: fieldVal,
                        operator: opVal,
                        value: (opVal === 'in' || opVal === 'not_in') && valVal.includes('|') ? valVal.split('|') : valVal,
                    };
                } else {
                    stagesDef[s].gates[g].auto_approve_condition = null;
                }
            } else {
                stagesDef[s].gates[g].auto_approve_condition = null;
            }
        });

        document.querySelectorAll('.gate-docs').forEach((el) => {
            const s = parseInt(el.getAttribute('data-sidx'), 10);
            const g = parseInt(el.getAttribute('data-gidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g]) {
                stagesDef[s].gates[g].preferred_document_categories = el.value
                    .split(',')
                    .map((x) => x.trim())
                    .filter(Boolean);
            }
        });
        document.querySelectorAll('.gate-req-docs').forEach((el) => {
            const s = parseInt(el.getAttribute('data-sidx'), 10);
            const g = parseInt(el.getAttribute('data-gidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g]) {
                stagesDef[s].gates[g].required_document_categories = el.value
                    .split(',')
                    .map((x) => x.trim())
                    .filter(Boolean);
            }
        });
        document.querySelectorAll('.gate-quorum').forEach((el) => {
            const s = parseInt(el.getAttribute('data-sidx'), 10);
            const g = parseInt(el.getAttribute('data-gidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g]) {
                stagesDef[s].gates[g].required_approvals_count = Math.max(1, parseInt(el.value, 10) || 1);
            }
        });
        document.querySelectorAll('.gate-sla').forEach((el) => {
            const s = parseInt(el.getAttribute('data-sidx'), 10);
            const g = parseInt(el.getAttribute('data-gidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g]) {
                const v = parseInt(el.value, 10);
                if (v > 0) {
                    if (v <= 60) {
                        stagesDef[s].gates[g].target_duration_days = v;
                        stagesDef[s].gates[g].sla_target_minutes = v * 480;
                    } else {
                        stagesDef[s].gates[g].sla_target_minutes = v;
                        stagesDef[s].gates[g].target_duration_days = Math.ceil(v / 480);
                    }
                } else {
                    stagesDef[s].gates[g].sla_target_minutes = null;
                    stagesDef[s].gates[g].target_duration_days = null;
                }
            }
        });

        document.querySelectorAll('.gf-key').forEach((el) => {
            const s = parseInt(el.getAttribute('data-sidx'), 10);
            const g = parseInt(el.getAttribute('data-gidx'), 10);
            const f = parseInt(el.getAttribute('data-fidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g] && stagesDef[s].gates[g].form_schema[f]) {
                stagesDef[s].gates[g].form_schema[f].key = el.value.trim();
            }
        });
        document.querySelectorAll('.gf-label').forEach((el) => {
            const s = parseInt(el.getAttribute('data-sidx'), 10);
            const g = parseInt(el.getAttribute('data-gidx'), 10);
            const f = parseInt(el.getAttribute('data-fidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g] && stagesDef[s].gates[g].form_schema[f]) {
                stagesDef[s].gates[g].form_schema[f].label = el.value.trim();
            }
        });
        document.querySelectorAll('.gf-type').forEach((el) => {
            const s = parseInt(el.getAttribute('data-sidx'), 10);
            const g = parseInt(el.getAttribute('data-gidx'), 10);
            const f = parseInt(el.getAttribute('data-fidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g] && stagesDef[s].gates[g].form_schema[f]) {
                stagesDef[s].gates[g].form_schema[f].type = el.value;
            }
        });
        document.querySelectorAll('.gf-opts').forEach((el) => {
            const s = parseInt(el.getAttribute('data-sidx'), 10);
            const g = parseInt(el.getAttribute('data-gidx'), 10);
            const f = parseInt(el.getAttribute('data-fidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g] && stagesDef[s].gates[g].form_schema[f]) {
                const opts = parseOptionsString(el.value);
                if (opts.length) stagesDef[s].gates[g].form_schema[f].options = opts;
                else delete stagesDef[s].gates[g].form_schema[f].options;
            }
        });

        document.querySelectorAll('.tc-title').forEach((el) => {
            const s = parseInt(el.getAttribute('data-sidx'), 10);
            const g = parseInt(el.getAttribute('data-gidx'), 10);
            const tc = parseInt(el.getAttribute('data-tcidx'), 10);
            if (stagesDef[s] && stagesDef[s].gates[g]) {
                if (!Array.isArray(stagesDef[s].gates[g].default_test_cases)) {
                    stagesDef[s].gates[g].default_test_cases = [];
                }
                if (stagesDef[s].gates[g].default_test_cases[tc]) {
                    stagesDef[s].gates[g].default_test_cases[tc].title = el.value.trim();
                }
            }
        });
        document.querySelectorAll('.tc-expected').forEach((el) => {
            const s = parseInt(el.getAttribute('data-sidx'), 10);
            const g = parseInt(el.getAttribute('data-gidx'), 10);
            const tc = parseInt(el.getAttribute('data-tcidx'), 10);
            if (
                stagesDef[s] &&
                stagesDef[s].gates[g] &&
                stagesDef[s].gates[g].default_test_cases &&
                stagesDef[s].gates[g].default_test_cases[tc]
            ) {
                stagesDef[s].gates[g].default_test_cases[tc].expected = el.value.trim();
            }
        });

        const recEl = document.getElementById('completion_recipients');
        const recList = recEl
            ? recEl.value
                  .split(',')
                  .map((x) => x.trim())
                  .filter(Boolean)
            : [];
        const transitionConfig = {};
        document.querySelectorAll('.bp-trans-default').forEach((chk) => {
            const k = chk.getAttribute('data-key');
            if (k) {
                transitionConfig[k] = transitionConfig[k] || {};
                transitionConfig[k].default = chk.checked;
            }
        });
        document.querySelectorAll('.bp-trans-required').forEach((chk) => {
            const k = chk.getAttribute('data-key');
            if (k) {
                transitionConfig[k] = transitionConfig[k] || {};
                transitionConfig[k].required = chk.checked;
                if (chk.checked) {
                    transitionConfig[k].default = true;
                }
            }
        });
        pdfConfig = {
            ...pdfConfig,
            completion_recipients: recList,
            custom_stages_include_triage: true,
            transition_config: transitionConfig,
        };

        const cleanStages = JSON.parse(JSON.stringify(stagesDef));
        cleanStages.forEach((st) => {
            (st.gates || []).forEach((g) => {
                if (
                    g.condition &&
                    !Array.isArray(g.condition.rules) &&
                    (!g.condition.field || String(g.condition.field).trim() === '')
                ) {
                    g.condition = null;
                }
                if (
                    g.auto_approve_condition &&
                    !Array.isArray(g.auto_approve_condition.rules) &&
                    (!g.auto_approve_condition.field || String(g.auto_approve_condition.field).trim() === '')
                ) {
                    g.auto_approve_condition = null;
                }
            });
        });
        const cleanIntake = JSON.parse(JSON.stringify(intakeSchema));
        cleanIntake.forEach((f) => {
            if (f.depends_on && (!f.depends_on.field || String(f.depends_on.field).trim() === '')) {
                delete f.depends_on;
            }
        });

        document.getElementById('governance_form_schema_json').value = JSON.stringify(govSchema);
        document.getElementById('intake_form_schema_json').value = JSON.stringify(cleanIntake);
        document.getElementById('stages_definition_json').value = JSON.stringify(cleanStages);
        document.getElementById('pdf_config_json').value = JSON.stringify(pdfConfig);
    }

    function focusElement(selector, block) {
        setTimeout(() => {
            const el = document.querySelector(selector);
            if (el) {
                el.scrollIntoView({ behavior: 'smooth', block: block || 'nearest' });
                el.focus();
                if (typeof el.select === 'function') el.select();
            }
        }, 60);
    }

    const btnAddGov = document.getElementById('btn-add-gov-field');
    if (btnAddGov) {
        btnAddGov.addEventListener('click', () => {
            syncFromDom();
            govSchema.push({
                key: 'gov_custom_' + (govSchema.length + 1),
                label: t('blueprint_designer.default_new_gov_label', {}, 'Neues Governance-Feld'),
                type: 'text',
                required: false,
                is_standard: false,
                is_active: true,
                placeholder: '',
                help_text: '',
            });
            renderGovernanceFields();
            syncFromDom();
            focusElement('.gov-label[data-idx="' + (govSchema.length - 1) + '"]');
        });
    }

    const selAddStd = document.getElementById('select-add-standard-gov-field');
    if (selAddStd) {
        selAddStd.addEventListener('change', function () {
            const key = this.value;
            if (!key) return;
            const fieldDef = defaultStandardGovFields.find((f) => f.key === key);
            if (fieldDef) {
                syncFromDom();
                govSchema.push(JSON.parse(JSON.stringify(fieldDef)));
                renderGovernanceFields();
                syncFromDom();
                focusElement('.gov-label[data-idx="' + (govSchema.length - 1) + '"]');
            }
            this.value = '';
        });
    }

    const btnAddIntake = document.getElementById('btn-add-intake-field');
    if (btnAddIntake) {
        btnAddIntake.addEventListener('click', () => {
            syncFromDom();
            intakeSchema.push({
                key: 'custom_question_' + (intakeSchema.length + 1),
                label: t('blueprint_designer.default_new_intake_label', {}, 'Neue Fachfrage an den Antragsteller'),
                type: 'text',
                required: false,
                help_text: '',
            });
            renderIntakeFields();
            syncFromDom();
            focusElement('.intake-label[data-idx="' + (intakeSchema.length - 1) + '"]');
        });
    }

    const btnAddStage = document.getElementById('btn-add-stage');
    if (btnAddStage) {
        btnAddStage.addEventListener('click', () => {
            syncFromDom();
            const nextNum = stagesDef.length + 1;
            stagesDef.push({
                stage_key: 'stage_' + nextNum,
                title: t('blueprint_designer.default_new_stage_title', { num: nextNum }, `Phase ${nextNum}: Weitere Prüfphase`),
                description: '',
                gates: [
                    {
                        gate_key: 'gate_custom_' + nextNum,
                        title: t('blueprint_designer.default_new_gate_title', {}, 'Neues Fachbereichs-Gate'),
                        assignee_type: 'role',
                        assignee_value: 'revisor',
                        required: true,
                        depends_on_gate_keys: [],
                        condition: null,
                        preferred_document_categories: ['toms_security'],
                        form_schema: [
                            {
                                key: 'check_result_' + nextNum,
                                label: t('blueprint_designer.default_new_gate_q_label', {}, 'Fachliche Bewertung'),
                                type: 'select',
                                required: true,
                                options: [
                                    { value: 'ok', label: t('blueprint_designer.default_opt_met', {}, 'Anforderungen erfüllt') },
                                    { value: 'conditions', label: t('blueprint_designer.default_opt_conditions', {}, 'Nur unter Auflagen') },
                                ],
                            },
                        ],
                    },
                ],
            });
            renderStages();
            syncFromDom();
            focusElement('.stage-title[data-sidx="' + (stagesDef.length - 1) + '"]', 'center');
        });
    }

    const btnInsertTriage = document.getElementById('btn-insert-standard-triage-stage');
    if (btnInsertTriage) {
        btnInsertTriage.addEventListener('click', async () => {
            syncFromDom();
            const hasTriageStage = stagesDef.some(
                (st) =>
                    st.stage_key === 'stage_0_triage' ||
                    (st.gates || []).some(
                        (g) => g.gate_key === 'gate_triage_sc' || (g.gate_key || '').indexOf('gate_acceptance_') === 0
                    )
            );

            if (hasTriageStage) {
                const ok = await confirm(
                    t(
                        'blueprint_designer.confirm_triage_msg',
                        {},
                        'Es existiert bereits eine Triage-Phase (Phase 0) oder ein Triage-Gate in diesem Blueprint. Möchtest du die Standard-Triagephase dennoch am Anfang einfügen?'
                    ),
                    {
                        type: 'warning',
                        title: t('blueprint_designer.confirm_triage_title', {}, 'Standard-Triagephase einfügen'),
                        confirmText: t('blueprint_designer.confirm_insert_anyway', {}, 'Dennoch einfügen'),
                    }
                );
                if (!ok) return;
            }

            const newTriageStage = {
                stage_key: 'stage_0_triage',
                title: t('blueprint_designer.triage_stage_title', {}, 'Phase 0: Triage & Rollen-Übernahme'),
                description: t(
                    'blueprint_designer.triage_stage_desc',
                    {},
                    'Formale Vollständigkeitsprüfung durch das Service-Center sowie verbindliche Rollen-Übernahme durch Anwendungsverantwortung, Fachliche Administration und Technische Administration.'
                ),
                gates: [
                    {
                        gate_key: 'gate_triage_sc',
                        title: t('blueprint_designer.triage_gate_sc_title', {}, 'Formale Vollständigkeitsprüfung & Triage (Service-Center)'),
                        assignee_type: 'service_center',
                        assignee_value: 'selected',
                        required_approvals_count: 1,
                        sla_target_minutes: 960,
                        depends_on_gate_keys: [],
                        condition: null,
                        preferred_document_categories: ['product_sheet', 'commercial_offer', 'architecture_diagram'],
                        form_schema: [
                            {
                                key: 'triage_assessment',
                                label: t('blueprint_designer.triage_gate_sc_q_label', {}, 'Ergebnis der Triage & Vollständigkeitsprüfung'),
                                type: 'select',
                                required: true,
                                options: [
                                    {
                                        value: 'ready',
                                        label: t('blueprint_designer.triage_gate_sc_opt_ready', {}, 'Antrag vollständig – Fachprüfung freigeben'),
                                    },
                                    {
                                        value: 'minor_notes',
                                        label: t('blueprint_designer.triage_gate_sc_opt_notes', {}, 'Vollständig mit Hinweisen für Fachprüfer'),
                                    },
                                ],
                            },
                        ],
                    },
                    {
                        gate_key: 'gate_acceptance_business_owner',
                        title: t('blueprint_designer.triage_gate_bo_title', {}, 'Rollen-Übernahme: Anwendungsverantwortung (Business Owner)'),
                        assignee_type: 'business_owner',
                        assignee_value: 'selected',
                        required_approvals_count: 1,
                        sla_target_minutes: 1440,
                        depends_on_gate_keys: ['gate_triage_sc'],
                        condition: null,
                        preferred_document_categories: ['product_sheet', 'commercial_offer'],
                        form_schema: [
                            {
                                key: 'owner_consent',
                                label: t('blueprint_designer.triage_gate_bo_q_label', {}, 'Bestätigung der Anwendungsverantwortung (Business Ownership)'),
                                type: 'select',
                                required: true,
                                options: [
                                    { value: 'accepted', label: t('blueprint_designer.triage_gate_bo_opt', {}, 'Verantwortung verbindlich übernommen') },
                                ],
                            },
                        ],
                    },
                    {
                        gate_key: 'gate_acceptance_functional_admin',
                        title: t('blueprint_designer.triage_gate_fa_title', {}, 'Rollen-Übernahme: Fachliche Administration'),
                        assignee_type: 'functional_admin',
                        assignee_value: 'selected',
                        required_approvals_count: 1,
                        sla_target_minutes: 1440,
                        depends_on_gate_keys: ['gate_triage_sc'],
                        condition: null,
                        preferred_document_categories: ['product_sheet'],
                        form_schema: [
                            {
                                key: 'functional_consent',
                                label: t('blueprint_designer.triage_gate_fa_q_label', {}, 'Bestätigung der Fachlichen Administration'),
                                type: 'select',
                                required: true,
                                options: [
                                    {
                                        value: 'accepted',
                                        label: t('blueprint_designer.triage_gate_fa_opt', {}, 'Fachliche Administration verbindlich übernommen'),
                                    },
                                ],
                            },
                        ],
                    },
                    {
                        gate_key: 'gate_acceptance_technical_owner',
                        title: t('blueprint_designer.triage_gate_to_title', {}, 'Rollen-Übernahme: Technische Administration (Application Owner)'),
                        assignee_type: 'technical_owner',
                        assignee_value: 'selected',
                        required_approvals_count: 1,
                        sla_target_minutes: 1440,
                        depends_on_gate_keys: ['gate_triage_sc'],
                        condition: null,
                        preferred_document_categories: ['architecture_diagram', 'product_sheet'],
                        form_schema: [
                            {
                                key: 'tech_consent',
                                label: t('blueprint_designer.triage_gate_to_q_label', {}, 'Bestätigung der Technischen Administration'),
                                type: 'select',
                                required: true,
                                options: [
                                    {
                                        value: 'accepted',
                                        label: t('blueprint_designer.triage_gate_to_opt', {}, 'Technische Administration verbindlich übernommen'),
                                    },
                                ],
                            },
                        ],
                    },
                ],
            };

            stagesDef.unshift(newTriageStage);
            if (stagesDef.length > 1 && Array.isArray(stagesDef[1].gates)) {
                stagesDef[1].gates.forEach((g) => {
                    if (!Array.isArray(g.depends_on_gate_keys) || g.depends_on_gate_keys.length === 0) {
                        g.depends_on_gate_keys = [
                            'gate_acceptance_business_owner',
                            'gate_acceptance_functional_admin',
                            'gate_acceptance_technical_owner',
                        ];
                    }
                });
            }

            renderStages();
            syncFromDom();
            focusElement('.stage-title[data-sidx="0"]', 'center');
        });
    }

    const btnInsertTest = document.getElementById('btn-insert-standard-test-stage');
    if (btnInsertTest) {
        btnInsertTest.addEventListener('click', async () => {
            syncFromDom();
            const hasTestStage = stagesDef.some(
                (st) =>
                    (st.stage_key || '').includes('test') ||
                    (st.gates || []).some((g) => (g.gate_key || '').indexOf('test_') === 0)
            );

            if (hasTestStage) {
                const ok = await confirm(
                    t(
                        'blueprint_designer.confirm_test_msg',
                        {},
                        'Es existiert bereits eine Testphase oder ein Test-Gate in diesem Blueprint. Möchtest du die Standard-Testphase dennoch einfügen?'
                    ),
                    {
                        type: 'warning',
                        title: t('blueprint_designer.confirm_test_title', {}, 'Standard-Testphase einfügen'),
                        confirmText: t('blueprint_designer.confirm_insert_anyway', {}, 'Dennoch einfügen'),
                    }
                );
                if (!ok) return;
            }

            const prevGateKeys = [];
            stagesDef.forEach((st) => {
                if (!(st.stage_key || '').includes('test') && !(st.stage_key || '').includes('commercial')) {
                    (st.gates || []).forEach((g) => {
                        if (g.gate_key && !prevGateKeys.includes(g.gate_key)) {
                            prevGateKeys.push(g.gate_key);
                        }
                    });
                }
            });

            const newTestStage = {
                stage_key: 'stage_3_testing',
                title: t('blueprint_designer.test_stage_title', {}, 'Phase 3: Test, Integration & Qualitätssicherung'),
                description: t(
                    'blueprint_designer.test_stage_desc',
                    {},
                    'Parallele Durchführung von technischem Test durch das Service-Center sowie fachlicher Integration und Funktion durch den Antragsteller.'
                ),
                gates: [
                    {
                        gate_key: 'test_technical',
                        title: t('blueprint_designer.test_gate_tech_title', {}, 'Technischer Test & Systemstabilität'),
                        assignee_type: 'service_center',
                        assignee_value: 'selected',
                        required_approvals_count: 1,
                        sla_target_minutes: null,
                        depends_on_gate_keys: prevGateKeys.slice(0, 2),
                        condition: null,
                        preferred_document_categories: ['architecture_diagram', 'product_sheet'],
                        form_schema: [
                            {
                                key: 'tech_test_summary',
                                label: t('blueprint_designer.test_gate_tech_q_label', {}, 'Zusammenfassung des technischen Tests'),
                                type: 'textarea',
                                required: true,
                                placeholder: t(
                                    'blueprint_designer.test_gate_tech_q_ph',
                                    {},
                                    'Bewertung von Authentifizierung, SSO, Netzwerkverbindung, Stabilität und Bereitstellung'
                                ),
                            },
                        ],
                        default_test_cases: [
                            {
                                title: t('blueprint_designer.test_tc_sso_title', {}, 'SSO- & MFA-Authentifizierung'),
                                expected: t(
                                    'blueprint_designer.test_tc_sso_expected',
                                    {},
                                    'Erfolgreiche Anmeldung über Unternehmens-SSO (OIDC/SAML)'
                                ),
                            },
                            {
                                title: t('blueprint_designer.test_tc_net_title', {}, 'Netzwerk- & Firewall-Konnektivität'),
                                expected: t(
                                    'blueprint_designer.test_tc_net_expected',
                                    {},
                                    'Vollständige Erreichbarkeit aller benötigten Endpunkte'
                                ),
                            },
                            {
                                title: t('blueprint_designer.test_tc_rbac_title', {}, 'Berechtigungs- & Rollenmodell'),
                                expected: t(
                                    'blueprint_designer.test_tc_rbac_expected',
                                    {},
                                    'Rollenkonzept entspricht Minimal-Privilegien und greift fehlerfrei'
                                ),
                            },
                        ],
                    },
                    {
                        gate_key: 'test_functional_integration',
                        title: t('blueprint_designer.test_gate_int_title', {}, 'Fachliche Integration & Schnittstellen'),
                        assignee_type: 'requester',
                        assignee_value: 'requester',
                        required_approvals_count: 1,
                        sla_target_minutes: null,
                        depends_on_gate_keys: prevGateKeys.slice(0, 2),
                        condition: null,
                        preferred_document_categories: ['product_sheet'],
                        form_schema: [
                            {
                                key: 'integration_test_summary',
                                label: t('blueprint_designer.test_gate_int_q_label', {}, 'Zusammenfassung der Integrationsprüfung'),
                                type: 'textarea',
                                required: true,
                                placeholder: t(
                                    'blueprint_designer.test_gate_int_q_ph',
                                    {},
                                    'Bewertung des Datenflusses und der Schnittstellen zu vor- und nachgelagerten Systemen'
                                ),
                            },
                        ],
                        default_test_cases: [
                            {
                                title: t('blueprint_designer.test_tc_data_title', {}, 'Datenfluss & Schnittstellen'),
                                expected: t(
                                    'blueprint_designer.test_tc_data_expected',
                                    {},
                                    'Datenaustausch mit vor- und nachgelagerten Systemen funktioniert'
                                ),
                            },
                            {
                                title: t('blueprint_designer.test_tc_impexp_title', {}, 'Import- & Exportfunktionen'),
                                expected: t(
                                    'blueprint_designer.test_tc_impexp_expected',
                                    {},
                                    'Dateiexporte und -importe werden korrekt verarbeitet'
                                ),
                            },
                        ],
                    },
                    {
                        gate_key: 'test_functional_features',
                        title: t('blueprint_designer.test_gate_func_title', {}, 'Fachliche Funktion & Kernanwendungsfälle'),
                        assignee_type: 'requester',
                        assignee_value: 'requester',
                        required_approvals_count: 1,
                        sla_target_minutes: null,
                        depends_on_gate_keys: prevGateKeys.slice(0, 2),
                        condition: null,
                        preferred_document_categories: ['product_sheet'],
                        form_schema: [
                            {
                                key: 'functional_test_summary',
                                label: t('blueprint_designer.test_gate_func_q_label', {}, 'Zusammenfassung der Funktionsprüfung'),
                                type: 'textarea',
                                required: true,
                                placeholder: t(
                                    'blueprint_designer.test_gate_func_q_ph',
                                    {},
                                    'Bewertung der Fachlogik, Bedienbarkeit und Eignung für den Fachbereich'
                                ),
                            },
                        ],
                        default_test_cases: [
                            {
                                title: t('blueprint_designer.test_tc_logic_title', {}, 'Kern-Geschäftslogik & Abläufe'),
                                expected: t(
                                    'blueprint_designer.test_tc_logic_expected',
                                    {},
                                    'Fachliche Standardabläufe lassen sich fehlerfrei durchführen'
                                ),
                            },
                            {
                                title: t('blueprint_designer.test_tc_ui_title', {}, 'Benutzeroberfläche & Bedienbarkeit'),
                                expected: t(
                                    'blueprint_designer.test_tc_ui_expected',
                                    {},
                                    'Oberfläche entspricht den fachlichen Anforderungen'
                                ),
                            },
                        ],
                    },
                ],
            };

            const commercialIdx = stagesDef.findIndex((st) => (st.stage_key || '').includes('commercial'));
            if (commercialIdx > -1) {
                stagesDef.splice(commercialIdx, 0, newTestStage);
            } else {
                stagesDef.push(newTestStage);
            }

            renderStages();
            syncFromDom();
            const targetIdx = commercialIdx > -1 ? commercialIdx : stagesDef.length - 1;
            focusElement('.stage-title[data-sidx="' + targetIdx + '"]', 'center');
        });
    }

    document.addEventListener('click', (ev) => {
        const targetEl = ev.target;
        const btn = targetEl.closest('button') || targetEl;

        if (btn.hasAttribute('data-bp-modal-close')) {
            closeModal(btn.closest('.sa-modal-backdrop'));
            return;
        }

        if (btn.id === 'btn-outline-mobile-toggle' && outlineSidebar) {
            const isOpen = outlineSidebar.classList.toggle('is-mobile-open');
            btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            const lbl = btn.querySelector('.bp-outline-mobile-toggle-label');
            if (lbl) {
                lbl.textContent = isOpen
                    ? t('blueprint_designer.outline_mobile_hide', {}, 'Ausblenden')
                    : t('blueprint_designer.outline_mobile_show', {}, 'Anzeigen');
            }
            return;
        }

        if (btn.id === 'btn-stages-toggle-all') {
            if (!stagesDef.length) return;
            syncFromDom();
            const allCollapsed = stagesDef.every((st) => collapsedStageObjs.has(st));
            if (allCollapsed) {
                stagesDef.forEach((st) => {
                    collapsedStageObjs.delete(st);
                    (st.gates || []).forEach((g) => collapsedGateObjs.delete(g));
                });
            } else {
                stagesDef.forEach((st) => collapsedStageObjs.add(st));
            }
            renderStages();
            return;
        }

        if (btn.id === 'btn-outline-toggle-all') {
            syncFromDom();
            const allSectionsCollapsed = COLLAPSIBLE_SECTION_IDS.every((id) => collapsedSectionIds.has(id));
            const allStagesCollapsed = stagesDef.length === 0 || stagesDef.every((st) => collapsedStageObjs.has(st));
            const allCollapsed = allSectionsCollapsed && allStagesCollapsed;
            if (allCollapsed) {
                COLLAPSIBLE_SECTION_IDS.forEach((id) => setSectionCollapsed(id, false));
                stagesDef.forEach((st) => {
                    collapsedStageObjs.delete(st);
                    (st.gates || []).forEach((g) => collapsedGateObjs.delete(g));
                });
            } else {
                COLLAPSIBLE_SECTION_IDS.forEach((id) => setSectionCollapsed(id, true));
                stagesDef.forEach((st) => collapsedStageObjs.add(st));
            }
            renderStages();
            return;
        }

        if (btn.classList.contains('btn-toggle-section-collapse') || btn.classList.contains('bp-section-header-trigger')) {
            const secId = btn.getAttribute('data-section-id');
            if (secId && COLLAPSIBLE_SECTION_IDS.includes(secId)) {
                setSectionCollapsed(secId, !collapsedSectionIds.has(secId));
                updateToggleAllButtonsLabel();
                scheduleScrollspyUpdate();
            }
            return;
        }

        if (btn.classList.contains('btn-toggle-stage-collapse')) {
            const sIdxCol = parseInt(btn.getAttribute('data-sidx'), 10);
            const stageObj = stagesDef[sIdxCol];
            const cardEl = btn.closest('.bp-stage-card');
            if (stageObj && cardEl) {
                const nowCollapsed = !collapsedStageObjs.has(stageObj);
                if (nowCollapsed) collapsedStageObjs.add(stageObj);
                else collapsedStageObjs.delete(stageObj);
                cardEl.classList.toggle('is-collapsed', nowCollapsed);
                btn.setAttribute('aria-expanded', !nowCollapsed ? 'true' : 'false');
                const stageLbl = nowCollapsed
                    ? t('blueprint_designer.stage_expand', {}, 'Phase aufklappen')
                    : t('blueprint_designer.stage_collapse', {}, 'Phase einklappen');
                btn.setAttribute('title', stageLbl);
                btn.setAttribute('aria-label', stageLbl);
                btn.innerHTML = nowCollapsed ? SVG_ICONS.chevronRight : SVG_ICONS.chevronDown;
                updateToggleAllButtonsLabel();
                scheduleScrollspyUpdate();
            }
            return;
        }

        if (btn.classList.contains('btn-toggle-gate-collapse') || btn.classList.contains('bp-gate-header-trigger')) {
            const sIdxGCol = parseInt(btn.getAttribute('data-sidx'), 10);
            const gIdxGCol = parseInt(btn.getAttribute('data-gidx'), 10);
            const gateObj = stagesDef[sIdxGCol] && stagesDef[sIdxGCol].gates ? stagesDef[sIdxGCol].gates[gIdxGCol] : null;
            const gateCardEl = btn.closest('.bp-gate-card');
            if (gateObj && gateCardEl) {
                const nowCollapsedG = !collapsedGateObjs.has(gateObj);
                if (nowCollapsedG) collapsedGateObjs.add(gateObj);
                else collapsedGateObjs.delete(gateObj);
                gateCardEl.classList.toggle('is-collapsed', nowCollapsedG);
                const toggleBtn = gateCardEl.querySelector('.btn-toggle-gate-collapse');
                if (toggleBtn) {
                    toggleBtn.setAttribute('aria-expanded', !nowCollapsedG ? 'true' : 'false');
                    const gateLbl = nowCollapsedG
                        ? t('blueprint_designer.gate_expand', {}, 'Gate aufklappen')
                        : t('blueprint_designer.gate_collapse', {}, 'Gate einklappen');
                    toggleBtn.setAttribute('title', gateLbl);
                    toggleBtn.setAttribute('aria-label', gateLbl);
                    toggleBtn.innerHTML = nowCollapsedG ? SVG_ICONS.chevronRight : SVG_ICONS.chevronDown;
                }
                scheduleScrollspyUpdate();
            }
            return;
        }

        if (btn.hasAttribute('data-jump-target')) {
            const targetId = btn.getAttribute('data-jump-target');
            if (!targetId) return;

            let didExpand = false;
            if (COLLAPSIBLE_SECTION_IDS.includes(targetId) && collapsedSectionIds.has(targetId)) {
                setSectionCollapsed(targetId, false);
                updateToggleAllButtonsLabel();
            }
            const sAttr = btn.getAttribute('data-outline-sidx');
            const gAttr = btn.getAttribute('data-outline-gidx');
            const jumpSIdx = sAttr !== null ? parseInt(sAttr, 10) : null;
            const jumpGIdx = gAttr !== null ? parseInt(gAttr, 10) : null;

            if (jumpSIdx !== null && stagesDef[jumpSIdx]) {
                if (collapsedStageObjs.has(stagesDef[jumpSIdx])) {
                    collapsedStageObjs.delete(stagesDef[jumpSIdx]);
                    didExpand = true;
                }
                if (jumpGIdx !== null && stagesDef[jumpSIdx].gates && stagesDef[jumpSIdx].gates[jumpGIdx]) {
                    if (collapsedGateObjs.has(stagesDef[jumpSIdx].gates[jumpGIdx])) {
                        collapsedGateObjs.delete(stagesDef[jumpSIdx].gates[jumpGIdx]);
                        didExpand = true;
                    }
                }
            }

            if (didExpand) {
                syncFromDom();
                renderStages();
            }

            const targetEl = document.getElementById(targetId);
            if (!targetEl) return;

            focusOverrideTarget = {
                sectionId: jumpSIdx !== null ? 'bp-section-4' : targetId,
                stageIdx: jumpSIdx,
                gateIdx: jumpGIdx,
            };
            activeOutlineState = { ...focusOverrideTarget };
            suppressScrollspyClearUntil = Date.now() + 850;
            applyOutlineActiveState();

            targetEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
            targetEl.classList.remove('bp-jump-highlight');
            void targetEl.offsetWidth;
            targetEl.classList.add('bp-jump-highlight');
            setTimeout(() => targetEl.classList.remove('bp-jump-highlight'), 1500);
            return;
        }

        if (btn.classList.contains('btn-del-intake')) {
            syncFromDom();
            intakeSchema.splice(parseInt(btn.getAttribute('data-idx'), 10), 1);
            renderIntakeFields();
            syncFromDom();
        } else if (btn.classList.contains('btn-del-stage')) {
            syncFromDom();
            stagesDef.splice(parseInt(btn.getAttribute('data-sidx'), 10), 1);
            renderStages();
            syncFromDom();
        } else if (btn.classList.contains('btn-add-gate')) {
            syncFromDom();
            const sIdx = parseInt(btn.getAttribute('data-sidx'), 10);
            stagesDef[sIdx].gates.push({
                gate_key: 'gate_' + (sIdx + 1) + '_' + (stagesDef[sIdx].gates.length + 1),
                title: t('blueprint_designer.default_additional_gate_title', {}, 'Weiteres Prüf-Gate'),
                assignee_type: 'role',
                assignee_value: 'revisor',
                required: true,
                depends_on_gate_keys: [],
                condition: null,
                preferred_document_categories: ['general'],
                form_schema: [],
                default_test_cases: [],
            });
            renderStages();
            syncFromDom();
            const newGIdx = stagesDef[sIdx].gates.length - 1;
            focusElement('.gate-title[data-sidx="' + sIdx + '"][data-gidx="' + newGIdx + '"]', 'center');
        } else if (btn.classList.contains('btn-del-gate')) {
            syncFromDom();
            const sIdx2 = parseInt(btn.getAttribute('data-sidx'), 10);
            const gIdx2 = parseInt(btn.getAttribute('data-gidx'), 10);
            stagesDef[sIdx2].gates.splice(gIdx2, 1);
            renderStages();
            syncFromDom();
        } else if (btn.classList.contains('btn-add-gate-field')) {
            syncFromDom();
            const sIdx3 = parseInt(btn.getAttribute('data-sidx'), 10);
            const gIdx3 = parseInt(btn.getAttribute('data-gidx'), 10);
            if (!Array.isArray(stagesDef[sIdx3].gates[gIdx3].form_schema)) {
                stagesDef[sIdx3].gates[gIdx3].form_schema = [];
            }
            const nextF = stagesDef[sIdx3].gates[gIdx3].form_schema.length + 1;
            stagesDef[sIdx3].gates[gIdx3].form_schema.push({
                key: 'gate_q_' + nextF,
                label: t('blueprint_designer.default_gate_q_label', { num: nextF }, 'Neue Prüffrage #' + nextF),
                type: 'select',
                required: true,
                options: [
                    { value: 'ok', label: t('blueprint_designer.default_opt_compliant', {}, 'Konform / Erfüllt') },
                    { value: 'conditions', label: t('blueprint_designer.default_opt_with_cond', {}, 'Mit Auflagen') },
                ],
            });
            renderStages();
            syncFromDom();
            const newFIdx = stagesDef[sIdx3].gates[gIdx3].form_schema.length - 1;
            focusElement('.gf-label[data-sidx="' + sIdx3 + '"][data-gidx="' + gIdx3 + '"][data-fidx="' + newFIdx + '"]');
        } else if (btn.classList.contains('btn-del-gf')) {
            syncFromDom();
            const sIdx4 = parseInt(btn.getAttribute('data-sidx'), 10);
            const gIdx4 = parseInt(btn.getAttribute('data-gidx'), 10);
            const fIdx4 = parseInt(btn.getAttribute('data-fidx'), 10);
            stagesDef[sIdx4].gates[gIdx4].form_schema.splice(fIdx4, 1);
            renderStages();
            syncFromDom();
        } else if (btn.classList.contains('btn-add-gate-tc')) {
            syncFromDom();
            const sIdxTc = parseInt(btn.getAttribute('data-sidx'), 10);
            const gIdxTc = parseInt(btn.getAttribute('data-gidx'), 10);
            if (!Array.isArray(stagesDef[sIdxTc].gates[gIdxTc].default_test_cases)) {
                stagesDef[sIdxTc].gates[gIdxTc].default_test_cases = [];
            }
            const nextTc = stagesDef[sIdxTc].gates[gIdxTc].default_test_cases.length + 1;
            stagesDef[sIdxTc].gates[gIdxTc].default_test_cases.push({
                title: t('blueprint_designer.default_new_tc_title', { num: nextTc }, 'Neuer Testfall #' + nextTc),
                expected: t('blueprint_designer.default_new_tc_expected', {}, 'Erwartetes Verhalten dokumentieren'),
            });
            renderStages();
            syncFromDom();
            const newTcIdx = stagesDef[sIdxTc].gates[gIdxTc].default_test_cases.length - 1;
            focusElement('.tc-title[data-sidx="' + sIdxTc + '"][data-gidx="' + gIdxTc + '"][data-tcidx="' + newTcIdx + '"]');
        } else if (btn.classList.contains('btn-del-tc')) {
            syncFromDom();
            const sIdxTc2 = parseInt(btn.getAttribute('data-sidx'), 10);
            const gIdxTc2 = parseInt(btn.getAttribute('data-gidx'), 10);
            const tcIdx2 = parseInt(btn.getAttribute('data-tcidx'), 10);
            if (Array.isArray(stagesDef[sIdxTc2].gates[gIdxTc2].default_test_cases)) {
                stagesDef[sIdxTc2].gates[gIdxTc2].default_test_cases.splice(tcIdx2, 1);
            }
            renderStages();
            syncFromDom();
        } else if (btn.classList.contains('btn-move-stage-up')) {
            syncFromDom();
            const sUp = parseInt(btn.getAttribute('data-sidx'), 10);
            if (sUp > 0) {
                const tmpS = stagesDef[sUp];
                stagesDef[sUp] = stagesDef[sUp - 1];
                stagesDef[sUp - 1] = tmpS;
                renderStages();
                syncFromDom();
            }
        } else if (btn.classList.contains('btn-move-stage-down')) {
            syncFromDom();
            const sDown = parseInt(btn.getAttribute('data-sidx'), 10);
            if (sDown < stagesDef.length - 1) {
                const tmpSD = stagesDef[sDown];
                stagesDef[sDown] = stagesDef[sDown + 1];
                stagesDef[sDown + 1] = tmpSD;
                renderStages();
                syncFromDom();
            }
        } else if (btn.classList.contains('btn-move-gate-up')) {
            syncFromDom();
            const sIdxGu = parseInt(btn.getAttribute('data-sidx'), 10);
            const gIdxGu = parseInt(btn.getAttribute('data-gidx'), 10);
            if (stagesDef[sIdxGu] && gIdxGu > 0) {
                const tmpG = stagesDef[sIdxGu].gates[gIdxGu];
                stagesDef[sIdxGu].gates[gIdxGu] = stagesDef[sIdxGu].gates[gIdxGu - 1];
                stagesDef[sIdxGu].gates[gIdxGu - 1] = tmpG;
                renderStages();
                syncFromDom();
            }
        } else if (btn.classList.contains('btn-move-gate-down')) {
            syncFromDom();
            const sIdxGd = parseInt(btn.getAttribute('data-sidx'), 10);
            const gIdxGd = parseInt(btn.getAttribute('data-gidx'), 10);
            if (stagesDef[sIdxGd] && gIdxGd < stagesDef[sIdxGd].gates.length - 1) {
                const tmpGD = stagesDef[sIdxGd].gates[gIdxGd];
                stagesDef[sIdxGd].gates[gIdxGd] = stagesDef[sIdxGd].gates[gIdxGd + 1];
                stagesDef[sIdxGd].gates[gIdxGd + 1] = tmpGD;
                renderStages();
                syncFromDom();
            }
        } else if (btn.classList.contains('btn-del-gov')) {
            syncFromDom();
            govSchema.splice(parseInt(btn.getAttribute('data-idx'), 10), 1);
            renderGovernanceFields();
            syncFromDom();
        } else if (btn.classList.contains('btn-cond-help')) {
            openModal(document.getElementById('modal-condition-help'));
        } else if (btn.classList.contains('btn-edit-gate-deps')) {
            syncFromDom();
            const sIdxEd = parseInt(btn.getAttribute('data-sidx'), 10);
            const gIdxEd = parseInt(btn.getAttribute('data-gidx'), 10);
            if (stagesDef[sIdxEd] && stagesDef[sIdxEd].gates[gIdxEd]) {
                activeDepsTarget.sIdx = sIdxEd;
                activeDepsTarget.gIdx = gIdxEd;
                const curG = stagesDef[sIdxEd].gates[gIdxEd];
                activeDepsTarget.tempDeps = Array.isArray(curG.depends_on_gate_keys) ? curG.depends_on_gate_keys.slice() : [];
                document.getElementById('modal-deps-target-title').textContent = curG.title || curG.gate_key;
                document.getElementById('modal-deps-target-key').textContent =
                    '(' + (curG.gate_key || t('blueprint_designer.deps_no_key', {}, 'kein Key')) + ')';
                document.getElementById('modal-deps-target-stage').textContent =
                    stagesDef[sIdxEd].title || t('blueprint_designer.stage_fallback_hash', { num: sIdxEd + 1 }, 'Phase #' + (sIdxEd + 1));
                const filterInpEl = document.getElementById('modal-deps-filter');
                if (filterInpEl) filterInpEl.value = '';
                renderModalDepsList();
                openModal(document.getElementById('modal-gate-deps'));
            }
        } else if (btn.classList.contains('btn-del-dep-chip')) {
            syncFromDom();
            const sIdxChip = parseInt(btn.getAttribute('data-sidx'), 10);
            const gIdxChip = parseInt(btn.getAttribute('data-gidx'), 10);
            const depToRemove = btn.getAttribute('data-dep');
            if (stagesDef[sIdxChip] && stagesDef[sIdxChip].gates[gIdxChip]) {
                const curDeps = Array.isArray(stagesDef[sIdxChip].gates[gIdxChip].depends_on_gate_keys)
                    ? stagesDef[sIdxChip].gates[gIdxChip].depends_on_gate_keys
                    : [];
                stagesDef[sIdxChip].gates[gIdxChip].depends_on_gate_keys = curDeps.filter((k) => k !== depToRemove);
                renderStages();
                syncFromDom();
            }
        } else if (btn.classList.contains('btn-close-deps-modal')) {
            closeModal(document.getElementById('modal-gate-deps'));
        } else if (btn.hasAttribute('data-bp-modal-close')) {
            closeModal(btn.closest('.sa-modal-backdrop'));
        } else if (btn.id === 'btn-save-gate-deps') {
            if (
                activeDepsTarget.sIdx !== null &&
                activeDepsTarget.gIdx !== null &&
                stagesDef[activeDepsTarget.sIdx] &&
                stagesDef[activeDepsTarget.sIdx].gates[activeDepsTarget.gIdx]
            ) {
                stagesDef[activeDepsTarget.sIdx].gates[activeDepsTarget.gIdx].depends_on_gate_keys =
                    activeDepsTarget.tempDeps.slice();
                renderStages();
                syncFromDom();
                closeModal(document.getElementById('modal-gate-deps'));
            }
        } else if (btn.id === 'btn-deps-select-prev-stages') {
            if (activeDepsTarget.sIdx !== null) {
                for (let s = 0; s < activeDepsTarget.sIdx; s++) {
                    (stagesDef[s].gates || []).forEach((g) => {
                        if (g.gate_key && !activeDepsTarget.tempDeps.includes(g.gate_key)) {
                            activeDepsTarget.tempDeps.push(g.gate_key);
                        }
                    });
                }
                renderModalDepsList();
            }
        } else if (btn.id === 'btn-deps-clear-all') {
            activeDepsTarget.tempDeps = [];
            renderModalDepsList();
        } else if (btn.classList.contains('btn-deps-stage-all')) {
            const stIdxAll = parseInt(btn.getAttribute('data-stage'), 10);
            if (stagesDef[stIdxAll]) {
                (stagesDef[stIdxAll].gates || []).forEach((g, gI) => {
                    if (stIdxAll === activeDepsTarget.sIdx && gI === activeDepsTarget.gIdx) return;
                    if (g.gate_key && !activeDepsTarget.tempDeps.includes(g.gate_key)) {
                        activeDepsTarget.tempDeps.push(g.gate_key);
                    }
                });
                renderModalDepsList();
            }
        } else if (btn.classList.contains('btn-deps-stage-none')) {
            const stIdxNone = parseInt(btn.getAttribute('data-stage'), 10);
            if (stagesDef[stIdxNone]) {
                (stagesDef[stIdxNone].gates || []).forEach((g) => {
                    const idx = activeDepsTarget.tempDeps.indexOf(g.gate_key);
                    if (idx > -1) activeDepsTarget.tempDeps.splice(idx, 1);
                });
                renderModalDepsList();
            }
        } else if (targetEl.closest('.modal-dep-item')) {
            const depItem = targetEl.closest('.modal-dep-item');
            const depKey = depItem.getAttribute('data-key');
            const idx2 = activeDepsTarget.tempDeps.indexOf(depKey);
            if (idx2 > -1) activeDepsTarget.tempDeps.splice(idx2, 1);
            else activeDepsTarget.tempDeps.push(depKey);
            renderModalDepsList();
        }
    });

    document.querySelectorAll('#modal-condition-help, #modal-gate-deps').forEach((backdrop) => {
        backdrop.addEventListener('click', (e) => {
            if (e.target === backdrop) closeModal(backdrop);
        });
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            document.querySelectorAll('#modal-condition-help, #modal-gate-deps').forEach((backdrop) => {
                if (backdrop.style.display !== 'none' && getComputedStyle(backdrop).display !== 'none') {
                    closeModal(backdrop);
                }
            });
        }
    });

    const btnDagToggle = document.getElementById('btn-toggle-dag-graph');
    if (btnDagToggle) {
        btnDagToggle.addEventListener('click', () => {
            const wrapper = document.getElementById('dag-graph-wrapper');
            if (!wrapper) return;
            syncFromDom();
            if (wrapper.style.display === 'none') {
                wrapper.style.display = 'block';
                renderDagGraph();
                btnDagToggle.classList.add('btn-primary');
                btnDagToggle.classList.remove('btn-outline');
            } else {
                wrapper.style.display = 'none';
                btnDagToggle.classList.remove('btn-primary');
                btnDagToggle.classList.add('btn-outline');
            }
        });
    }

    const filterInp = document.getElementById('modal-deps-filter');
    if (filterInp) {
        filterInp.addEventListener('input', () => renderModalDepsList());
    }

    document.addEventListener('change', (ev) => {
        if (ev.target.classList.contains('gate-atype')) {
            syncFromDom();
            renderStages();
        } else if (ev.target.classList.contains('gate-cond-enabled')) {
            const boxG = ev.target.closest('.gate-cond-box');
            if (boxG) {
                const builderG = boxG.querySelector('.gate-cond-builder');
                if (builderG) builderG.style.display = ev.target.checked ? 'block' : 'none';
                updateConditionLivePreview(boxG, 'gate');
            }
            syncFromDom();
        } else if (ev.target.classList.contains('gate-cond-field') || ev.target.classList.contains('gate-cond-op')) {
            const boxG2 = ev.target.closest('.gate-cond-box');
            if (boxG2) updateConditionValueContainer(boxG2, 'gate');
            syncFromDom();
        } else if (ev.target.classList.contains('gate-cond-val-select')) {
            const boxG3 = ev.target.closest('.gate-cond-box');
            if (boxG3) updateConditionLivePreview(boxG3, 'gate');
            syncFromDom();
        } else if (ev.target.classList.contains('gate-cond-rule2-enabled')) {
            const boxG4 = ev.target.closest('.gate-cond-box');
            if (boxG4) {
                const r2Row = boxG4.querySelector('.gate-cond-rule2-row');
                const matchWrap = boxG4.querySelector('.gate-cond-match-wrap');
                if (r2Row) r2Row.style.display = ev.target.checked ? 'grid' : 'none';
                if (matchWrap) matchWrap.style.display = ev.target.checked ? 'flex' : 'none';
            }
            syncFromDom();
        } else if (ev.target.classList.contains('gate-auto-enabled')) {
            const boxAuto = ev.target.closest('.gate-auto-box');
            if (boxAuto) {
                const builderAuto = boxAuto.querySelector('.gate-auto-builder');
                if (builderAuto) builderAuto.style.display = ev.target.checked ? 'block' : 'none';
            }
            syncFromDom();
        } else if (ev.target.classList.contains('bp-trans-required')) {
            const k = ev.target.getAttribute('data-key');
            if (k && ev.target.checked) {
                const defChk = document.querySelector('.bp-trans-default[data-key="' + k + '"]');
                if (defChk) defChk.checked = true;
            }
            syncFromDom();
        } else if (ev.target.classList.contains('bp-trans-default')) {
            syncFromDom();
        } else if (
            ev.target.classList.contains('gov-type') ||
            ev.target.classList.contains('gov-opts-source') ||
            ev.target.classList.contains('gov-active')
        ) {
            syncFromDom();
            renderGovernanceFields();
        } else if (ev.target.classList.contains('intake-type') || ev.target.classList.contains('intake-opts-source')) {
            syncFromDom();
            renderIntakeFields();
        } else if (ev.target.classList.contains('intake-cond-enabled')) {
            const boxI = ev.target.closest('.intake-cond-box');
            if (boxI) {
                const builderI = boxI.querySelector('.intake-cond-builder');
                if (builderI) builderI.style.display = ev.target.checked ? 'block' : 'none';
                const curIdx = parseInt(boxI.getAttribute('data-idx'), 10);
                updateConditionLivePreview(boxI, 'intake', intakeSchema[curIdx] ? intakeSchema[curIdx].key : '');
            }
            syncFromDom();
        } else if (ev.target.classList.contains('intake-cond-field') || ev.target.classList.contains('intake-cond-op')) {
            const boxI2 = ev.target.closest('.intake-cond-box');
            if (boxI2) {
                const curIdx2 = parseInt(boxI2.getAttribute('data-idx'), 10);
                updateConditionValueContainer(boxI2, 'intake', intakeSchema[curIdx2] ? intakeSchema[curIdx2].key : '');
            }
            syncFromDom();
        } else if (ev.target.classList.contains('intake-cond-val-select')) {
            const boxI3 = ev.target.closest('.intake-cond-box');
            if (boxI3) {
                const curIdx3 = parseInt(boxI3.getAttribute('data-idx'), 10);
                updateConditionLivePreview(boxI3, 'intake', intakeSchema[curIdx3] ? intakeSchema[curIdx3].key : '');
            }
            syncFromDom();
        }
    });

    document.addEventListener('input', (ev) => {
        if (ev.target.classList.contains('stage-title')) {
            const sIdxLive = parseInt(ev.target.getAttribute('data-sidx'), 10);
            if (stagesDef[sIdxLive]) {
                stagesDef[sIdxLive].title = ev.target.value;
            }
            if (outlineList) {
                const spanEl = outlineList.querySelector(
                    '.bp-outline-stage[data-outline-sidx="' + sIdxLive + '"] .bp-outline-label-text'
                );
                if (spanEl) {
                    spanEl.textContent =
                        ev.target.value.trim() || t('blueprint_designer.stage_fallback', { num: sIdxLive + 1 }, 'Phase ' + (sIdxLive + 1));
                }
            }
        } else if (ev.target.classList.contains('gate-title') || ev.target.classList.contains('gate-key')) {
            const sIdxLiveG = parseInt(ev.target.getAttribute('data-sidx'), 10);
            const gIdxLiveG = parseInt(ev.target.getAttribute('data-gidx'), 10);
            const gateObj = stagesDef[sIdxLiveG] && stagesDef[sIdxLiveG].gates ? stagesDef[sIdxLiveG].gates[gIdxLiveG] : null;
            if (gateObj) {
                if (ev.target.classList.contains('gate-title')) gateObj.title = ev.target.value;
                else gateObj.gate_key = ev.target.value;
            }
            const gateCard = ev.target.closest('.bp-gate-card');
            if (gateCard) {
                const titleInput = gateCard.querySelector('.gate-title');
                const keyInput = gateCard.querySelector('.gate-key');
                const liveTitle = titleInput ? titleInput.value.trim() : '';
                const liveKey = keyInput ? keyInput.value.trim() : '';
                const hdrTitle = gateCard.querySelector('.bp-gate-header-title');
                const hdrKey = gateCard.querySelector('.bp-gate-header-key');
                if (hdrTitle) {
                    hdrTitle.textContent = liveTitle || t('blueprint_designer.gate_new_title_fallback', {}, 'Neues Prüf-Gate');
                }
                if (hdrKey) hdrKey.textContent = liveKey;

                if (outlineList) {
                    const outSpan = outlineList.querySelector(
                        '.bp-outline-gate[data-outline-sidx="' +
                            sIdxLiveG +
                            '"][data-outline-gidx="' +
                            gIdxLiveG +
                            '"] .bp-outline-label-text'
                    );
                    if (outSpan) {
                        outSpan.textContent =
                            liveTitle || liveKey || t('blueprint_designer.gate_fallback', { num: gIdxLiveG + 1 }, 'Gate ' + (gIdxLiveG + 1));
                    }
                }
            }
        } else if (ev.target.classList.contains('gate-cond-val-text') || ev.target.classList.contains('gate-cond-custom-field')) {
            const boxG = ev.target.closest('.gate-cond-box');
            if (boxG) updateConditionLivePreview(boxG, 'gate');
        } else if (
            ev.target.classList.contains('intake-cond-val-text') ||
            ev.target.classList.contains('intake-cond-custom-field')
        ) {
            const boxI = ev.target.closest('.intake-cond-box');
            if (boxI) {
                const curIdx = parseInt(boxI.getAttribute('data-idx'), 10);
                updateConditionLivePreview(boxI, 'intake', intakeSchema[curIdx] ? intakeSchema[curIdx].key : '');
            }
        }
    });

    // JSON-Code-Editor & Modus-Umschaltung
    let currentMode = 'visual';
    const designerSplit = document.getElementById('bp-designer-split');
    const visualSections = document.getElementById('visual-designer-sections');
    const jsonSection = document.getElementById('json-designer-section');
    const rawJsonEl = document.getElementById('raw-blueprint-json');
    const jsonAlert = document.getElementById('json-editor-alert');
    const jsonSuccess = document.getElementById('json-editor-success');
    const btnModeVisual = document.getElementById('btn-mode-visual');
    const btnModeJson = document.getElementById('btn-mode-json');
    const modeBadge = document.getElementById('active-mode-badge');

    function getFullBlueprintJsonObject() {
        syncFromDom();
        const cleanStages = JSON.parse(JSON.stringify(stagesDef));
        cleanStages.forEach((st) => {
            (st.gates || []).forEach((g) => {
                if (g.condition && (!g.condition.field || String(g.condition.field).trim() === '')) {
                    g.condition = null;
                }
            });
        });
        const cleanIntake = JSON.parse(JSON.stringify(intakeSchema));
        cleanIntake.forEach((f) => {
            if (f.depends_on && (!f.depends_on.field || String(f.depends_on.field).trim() === '')) {
                delete f.depends_on;
            }
        });
        return {
            stages: cleanStages,
            governance_form_schema: govSchema,
            intake_form_schema: cleanIntake,
            pdf_config: pdfConfig,
        };
    }

    function applyJsonEditorToState() {
        if (!rawJsonEl) return true;
        if (jsonAlert) jsonAlert.style.display = 'none';
        if (jsonSuccess) jsonSuccess.style.display = 'none';

        let parsed;
        try {
            parsed = JSON.parse(rawJsonEl.value);
        } catch (err) {
            if (jsonAlert) {
                jsonAlert.textContent = t(
                    'blueprint_designer.json_invalid_syntax',
                    { message: err.message },
                    'Ungültige JSON-Syntax: ' + err.message
                );
                jsonAlert.style.display = 'block';
            }
            return false;
        }

        if (typeof parsed !== 'object' || parsed === null) {
            if (jsonAlert) {
                jsonAlert.textContent = t(
                    'blueprint_designer.json_must_be_object',
                    {},
                    'Das JSON muss ein valides JSON-Objekt sein.'
                );
                jsonAlert.style.display = 'block';
            }
            return false;
        }

        if (Array.isArray(parsed.stages)) stagesDef = parsed.stages;
        if (Array.isArray(parsed.governance_form_schema)) govSchema = parsed.governance_form_schema;
        if (Array.isArray(parsed.intake_form_schema)) intakeSchema = parsed.intake_form_schema;
        if (typeof parsed.pdf_config === 'object' && parsed.pdf_config !== null) {
            pdfConfig = parsed.pdf_config;
            const recEl = document.getElementById('completion_recipients');
            if (recEl) {
                recEl.value = Array.isArray(pdfConfig.completion_recipients)
                    ? pdfConfig.completion_recipients.join(', ')
                    : pdfConfig.completion_recipients || '';
            }
        }

        const cleanStages = JSON.parse(JSON.stringify(stagesDef));
        cleanStages.forEach((st) => {
            (st.gates || []).forEach((g) => {
                if (g.condition && (!g.condition.field || String(g.condition.field).trim() === '')) {
                    g.condition = null;
                }
            });
        });
        const cleanIntake = JSON.parse(JSON.stringify(intakeSchema));
        cleanIntake.forEach((f) => {
            if (f.depends_on && (!f.depends_on.field || String(f.depends_on.field).trim() === '')) {
                delete f.depends_on;
            }
        });

        document.getElementById('governance_form_schema_json').value = JSON.stringify(govSchema);
        document.getElementById('intake_form_schema_json').value = JSON.stringify(cleanIntake);
        document.getElementById('stages_definition_json').value = JSON.stringify(cleanStages);
        document.getElementById('pdf_config_json').value = JSON.stringify(pdfConfig);
        return true;
    }

    function switchToVisualMode() {
        if (!applyJsonEditorToState()) return;
        currentMode = 'visual';
        renderGovernanceFields();
        renderIntakeFields();
        renderStages();
        if (jsonSection) jsonSection.style.display = 'none';
        if (designerSplit) designerSplit.style.display = '';
        if (visualSections) visualSections.style.display = '';
        if (btnModeVisual) btnModeVisual.className = 'btn btn-sm btn-primary';
        if (btnModeJson) btnModeJson.className = 'btn btn-sm btn-outline';
        if (modeBadge) {
            modeBadge.className = 'badge badge-info';
            modeBadge.textContent = t('blueprint_designer.mode_visual', {}, 'Visueller Designer');
        }
        scheduleScrollspyUpdate();
    }

    function switchToJsonMode() {
        syncFromDom();
        currentMode = 'json';
        if (rawJsonEl) rawJsonEl.value = JSON.stringify(getFullBlueprintJsonObject(), null, 2);
        if (jsonAlert) jsonAlert.style.display = 'none';
        if (jsonSuccess) jsonSuccess.style.display = 'none';
        if (designerSplit) designerSplit.style.display = 'none';
        if (visualSections) visualSections.style.display = 'none';
        if (jsonSection) jsonSection.style.display = 'block';
        if (btnModeJson) btnModeJson.className = 'btn btn-sm btn-primary';
        if (btnModeVisual) btnModeVisual.className = 'btn btn-sm btn-outline';
        if (modeBadge) {
            modeBadge.className = 'badge badge-warning';
            modeBadge.textContent = t('blueprint_designer.mode_json', {}, 'JSON-Code-Editor aktiv');
        }
        if (rawJsonEl) rawJsonEl.focus();
    }

    if (btnModeVisual) {
        btnModeVisual.addEventListener('click', () => {
            if (currentMode !== 'visual') switchToVisualMode();
        });
    }
    if (btnModeJson) {
        btnModeJson.addEventListener('click', () => {
            if (currentMode !== 'json') switchToJsonMode();
        });
    }

    const btnJsonBeautify = document.getElementById('btn-json-beautify');
    if (btnJsonBeautify) {
        btnJsonBeautify.addEventListener('click', () => {
            try {
                const obj = JSON.parse(rawJsonEl.value);
                rawJsonEl.value = JSON.stringify(obj, null, 2);
                if (jsonAlert) jsonAlert.style.display = 'none';
                toast.success(t('blueprint_designer.json_formatted', {}, 'JSON wurde erfolgreich formatiert.'));
            } catch (err) {
                if (jsonAlert) {
                    jsonAlert.textContent = t(
                        'blueprint_designer.json_syntax_error',
                        { message: err.message },
                        'Syntaxfehler: ' + err.message
                    );
                    jsonAlert.style.display = 'block';
                }
            }
        });
    }

    const btnJsonValidate = document.getElementById('btn-json-validate');
    if (btnJsonValidate) {
        btnJsonValidate.addEventListener('click', () => {
            try {
                JSON.parse(rawJsonEl.value);
                if (jsonAlert) jsonAlert.style.display = 'none';
                toast.success(t('blueprint_designer.json_valid', {}, 'JSON ist syntaktisch fehlerfrei.'));
            } catch (err) {
                if (jsonAlert) {
                    jsonAlert.textContent = t(
                        'blueprint_designer.json_syntax_error',
                        { message: err.message },
                        'Syntaxfehler: ' + err.message
                    );
                    jsonAlert.style.display = 'block';
                }
            }
        });
    }

    const btnJsonCopy = document.getElementById('btn-json-copy');
    if (btnJsonCopy) {
        btnJsonCopy.addEventListener('click', () => {
            const val = rawJsonEl ? rawJsonEl.value : '';
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(val).then(() => {
                    toast.success(t('blueprint_designer.json_copied', {}, 'Blueprint-JSON in die Zwischenablage kopiert.'));
                });
            } else if (rawJsonEl) {
                rawJsonEl.select();
                document.execCommand('copy');
                toast.success(t('blueprint_designer.json_copied', {}, 'Blueprint-JSON in die Zwischenablage kopiert.'));
            }
        });
    }

    function syncDefaultScDropdown() {
        const scSelect = document.getElementById('bp_sc');
        if (!scSelect) return;
        const curVal = scSelect.value;
        const checkboxes = document.querySelectorAll('.allowed-sc-checkbox');
        const checkedItems = [];
        checkboxes.forEach((cb) => {
            if (cb.checked) {
                checkedItems.push({ id: cb.value, name: cb.getAttribute('data-name') || cb.value });
            }
        });

        if (checkedItems.length === 0 && checkboxes.length > 0) {
            toast.warning(
                t('blueprint_designer.sc_min_one_warning', {}, 'Mindestens ein Service-Center muss freigegeben bleiben.')
            );
            checkboxes[0].checked = true;
            checkedItems.push({
                id: checkboxes[0].value,
                name: checkboxes[0].getAttribute('data-name') || checkboxes[0].value,
            });
        }

        let opts = '';
        let curValFound = false;
        checkedItems.forEach((item) => {
            if (item.id === curVal) curValFound = true;
            opts += '<option value="' + esc(item.id) + '">' + esc(item.name) + '</option>';
        });
        scSelect.innerHTML = opts;

        if (curValFound) scSelect.value = curVal;
        else if (checkedItems.length > 0) scSelect.value = checkedItems[0].id;
    }

    const btnScAll = document.getElementById('btn-sc-select-all');
    if (btnScAll) {
        btnScAll.addEventListener('click', () => {
            document.querySelectorAll('.allowed-sc-checkbox').forEach((cb) => {
                cb.checked = true;
            });
            syncDefaultScDropdown();
        });
    }

    const btnScInvert = document.getElementById('btn-sc-invert');
    if (btnScInvert) {
        btnScInvert.addEventListener('click', () => {
            document.querySelectorAll('.allowed-sc-checkbox').forEach((cb) => {
                cb.checked = !cb.checked;
            });
            syncDefaultScDropdown();
        });
    }

    document.querySelectorAll('.allowed-sc-checkbox').forEach((cb) => {
        cb.addEventListener('change', () => syncDefaultScDropdown());
    });

    form.addEventListener('submit', (ev) => {
        const scCheckboxes = document.querySelectorAll('.allowed-sc-checkbox:checked');
        if (scCheckboxes.length === 0) {
            ev.preventDefault();
            toast.error(
                t(
                    'blueprint_designer.sc_min_one_error',
                    {},
                    'Bitte wähle mindestens ein freigegebenes Service-Center für diesen Blueprint aus.'
                )
            );
            return;
        }

        if (currentMode === 'json') {
            if (!applyJsonEditorToState()) {
                ev.preventDefault();
                toast.error(
                    t(
                        'blueprint_designer.submit_json_error',
                        {},
                        'Das Formular kann nicht gespeichert werden, da das Blueprint-JSON Syntaxfehler enthält.'
                    )
                );
            }
        } else {
            syncFromDom();
        }
    });

    const scrollAreaEl = document.querySelector('.app-scroll-area');
    if (scrollAreaEl) {
        scrollAreaEl.addEventListener(
            'scroll',
            () => {
                if (Date.now() > suppressScrollspyClearUntil) {
                    focusOverrideTarget = null;
                }
                scheduleScrollspyUpdate();
            },
            { passive: true }
        );
    }
    window.addEventListener('resize', () => scheduleScrollspyUpdate(), { passive: true });

    form.addEventListener('focusin', (ev) => {
        if (currentMode !== 'visual') return;
        const gateCard = ev.target.closest('.bp-gate-card');
        const stageCard = ev.target.closest('.bp-stage-card');
        const sectionCard = ev.target.closest('.bp-section-card');
        if (!sectionCard) return;

        const secId = sectionCard.id || 'bp-section-1';
        const sIdxF = stageCard ? parseInt(stageCard.getAttribute('data-sidx'), 10) : null;
        const gIdxF = gateCard ? parseInt(gateCard.getAttribute('data-gidx'), 10) : null;

        focusOverrideTarget = {
            sectionId: secId,
            stageIdx: sIdxF !== null && !Number.isNaN(sIdxF) ? sIdxF : null,
            gateIdx: gIdxF !== null && !Number.isNaN(gIdxF) ? gIdxF : null,
        };
        activeOutlineState = { ...focusOverrideTarget };
        applyOutlineActiveState();
    });

    syncDefaultScDropdown();
    renderGovernanceFields();
    renderIntakeFields();
    renderStages();
    scheduleScrollspyUpdate();
}
