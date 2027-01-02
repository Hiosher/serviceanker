/**
 * Datenverwaltung (F-134): Quick-Import, Quick-Export, dynamische Filter,
 * 1-Klick-Musterdateien und granulare Zielobjekt-Berechtigungsmatrix.
 */
import { apiRequest } from './api.js';
import { t } from './i18n.js';

function buildSafeDataUrl(path) {
    if (typeof path !== 'string' || !path.startsWith('/') || path.startsWith('//') || path.includes('\\')) {
        return null;
    }
    return path;
}

function renderDynamicFilters(container, wrap, filterDefs, savedValues = {}) {
    if (!container || !wrap) {
        return;
    }
    container.replaceChildren();
    const keys = filterDefs && typeof filterDefs === 'object' ? Object.keys(filterDefs) : [];
    if (keys.length === 0) {
        wrap.classList.add('is-hidden');
        return;
    }

    keys.forEach((key) => {
        const def = filterDefs[key] || {};
        const group = document.createElement('div');
        group.className = 'form-group mb-none';

        const inputId = `${container.id}_filter_${key}`;
        const label = document.createElement('label');
        label.setAttribute('for', inputId);
        label.textContent = String(def.label || key);
        group.appendChild(label);

        const currentVal = savedValues && Object.prototype.hasOwnProperty.call(savedValues, key)
            ? String(savedValues[key] ?? '')
            : '';

        if (def.type === 'select' && def.options && typeof def.options === 'object') {
            const sel = document.createElement('select');
            sel.id = inputId;
            sel.name = `filters[${key}]`;
            sel.className = 'form-control form-control-sm';

            const allOpt = document.createElement('option');
            allOpt.value = '';
            allOpt.textContent = t('data.filter_all', {}, '– Alle –');
            sel.appendChild(allOpt);

            Object.entries(def.options).forEach(([optVal, optLabel]) => {
                const opt = document.createElement('option');
                opt.value = String(optVal);
                opt.textContent = String(optLabel);
                if (currentVal === String(optVal)) {
                    opt.selected = true;
                }
                sel.appendChild(opt);
            });
            group.appendChild(sel);
        } else {
            const input = document.createElement('input');
            input.type = 'text';
            input.id = inputId;
            input.name = `filters[${key}]`;
            input.className = 'form-control form-control-sm';
            input.value = currentVal;
            if (def.placeholder) {
                input.placeholder = String(def.placeholder);
            }
            group.appendChild(input);
        }

        container.appendChild(group);
    });

    wrap.classList.remove('is-hidden');
}

function initModeSwitches(root) {
    const bindSwitch = (btnAttr, panelAttr) => {
        const btns = root.querySelectorAll(`[${btnAttr}]`);
        const panels = root.querySelectorAll(`[${panelAttr}]`);
        if (btns.length === 0 || panels.length === 0) {
            return;
        }
        btns.forEach((btn) => {
            btn.addEventListener('click', () => {
                const target = btn.getAttribute(btnAttr) || '';
                btns.forEach((b) => {
                    const active = (b.getAttribute(btnAttr) || '') === target;
                    b.classList.toggle('is-active', active);
                    b.setAttribute('aria-selected', active ? 'true' : 'false');
                });
                panels.forEach((p) => {
                    const match = (p.getAttribute(panelAttr) || '') === target;
                    p.classList.toggle('is-hidden', !match);
                });
            });
        });
    };

    bindSwitch('data-wizard-mode-btn', 'data-wizard-panel');
    bindSwitch('data-export-mode-btn', 'data-export-panel');
    bindSwitch('data-package-mode-btn', 'data-package-panel');

    root.querySelectorAll('[data-save-template-toggle]').forEach((checkbox) => {
        if (!(checkbox instanceof HTMLInputElement)) {
            return;
        }
        const targetId = checkbox.getAttribute('data-save-template-toggle') || '';
        const box = targetId ? document.getElementById(targetId) : null;
        if (!box) {
            return;
        }
        const sync = () => {
            box.classList.toggle('is-hidden', !checkbox.checked);
            const nameInput = box.querySelector('input[name="template_name"]');
            if (nameInput instanceof HTMLInputElement) {
                nameInput.required = checkbox.checked;
            }
        };
        checkbox.addEventListener('change', sync);
        sync();
    });
}

function initImportWizardQuickUx(root) {
    // 1. Musterdatei-Link für ausgewählte Import-Vorlage
    const tplSelect = root.querySelector('[data-sample-template-select="true"]');
    const tplSampleBtn = document.getElementById('btn-download-template-sample');
    if (tplSelect instanceof HTMLSelectElement && tplSampleBtn instanceof HTMLAnchorElement) {
        const updateTplSample = () => {
            const tplId = Number(tplSelect.value || '0');
            if (tplId > 0) {
                const safeHref = buildSafeDataUrl(`/data/sample?template_id=${encodeURIComponent(String(tplId))}`);
                if (safeHref) {
                    tplSampleBtn.href = safeHref;
                    tplSampleBtn.classList.remove('is-hidden');
                    return;
                }
            }
            tplSampleBtn.href = '#';
            tplSampleBtn.classList.add('is-hidden');
        };
        tplSelect.addEventListener('change', updateTplSample);
        updateTplSample();
    }

    // 2. Musterdatei-Links (CSV & JSON) für Schnell-Import-Zielobjekt
    const quickTargetSelect = root.querySelector('[data-quick-sample-target="true"]');
    const sampleCsvBtn = document.getElementById('btn-quick-sample-csv');
    const sampleJsonBtn = document.getElementById('btn-quick-sample-json');
    if (quickTargetSelect instanceof HTMLSelectElement && sampleCsvBtn instanceof HTMLAnchorElement && sampleJsonBtn instanceof HTMLAnchorElement) {
        const updateQuickSamples = () => {
            const raw = String(quickTargetSelect.value || '');
            const sepIdx = raw.indexOf(':');
            if (sepIdx > 0) {
                const domain = raw.slice(0, sepIdx);
                const entity = raw.slice(sepIdx + 1);
                const base = `/data/sample?domain=${encodeURIComponent(domain)}&entity_type=${encodeURIComponent(entity)}`;
                const csvUrl = buildSafeDataUrl(`${base}&format=csv`);
                const jsonUrl = buildSafeDataUrl(`${base}&format=json`);
                if (csvUrl && jsonUrl) {
                    sampleCsvBtn.href = csvUrl;
                    sampleJsonBtn.href = jsonUrl;
                    sampleCsvBtn.classList.remove('is-hidden');
                    sampleJsonBtn.classList.remove('is-hidden');
                    return;
                }
            }
            sampleCsvBtn.href = '#';
            sampleJsonBtn.href = '#';
            sampleCsvBtn.classList.add('is-hidden');
            sampleJsonBtn.classList.add('is-hidden');
        };
        quickTargetSelect.addEventListener('change', updateQuickSamples);
        updateQuickSamples();
    }
}

function initExportCenterQuickUx(root) {
    // 1. Dynamische Laufzeit-Filter für ausgewählte Export-Vorlage
    const tplSelect = root.querySelector('[data-export-template-select="true"]');
    const tplFilterWrap = document.getElementById('template-export-filters-wrap');
    const tplFilterGrid = document.getElementById('template-export-filters-grid');
    if (tplSelect instanceof HTMLSelectElement && tplFilterWrap && tplFilterGrid) {
        let tplAbort = null;
        const loadTemplateMeta = async () => {
            const tplId = Number(tplSelect.value || '0');
            if (tplAbort) {
                tplAbort.abort();
            }
            if (tplId <= 0) {
                tplFilterGrid.replaceChildren();
                tplFilterWrap.classList.add('is-hidden');
                return;
            }
            tplAbort = new AbortController();
            try {
                const resp = await apiRequest(`/api/data/template-meta?template_id=${encodeURIComponent(String(tplId))}`, {
                    method: 'GET',
                    signal: tplAbort.signal,
                });
                const payload = resp && resp.data ? resp.data : null;
                if (payload && payload.filters) {
                    renderDynamicFilters(tplFilterGrid, tplFilterWrap, payload.filters, payload.saved_filters || {});
                } else {
                    tplFilterGrid.replaceChildren();
                    tplFilterWrap.classList.add('is-hidden');
                }
            } catch (err) {
                if (err && err.name === 'AbortError') {
                    return;
                }
                tplFilterGrid.replaceChildren();
                tplFilterWrap.classList.add('is-hidden');
            }
        };
        tplSelect.addEventListener('change', loadTemplateMeta);
        if (Number(tplSelect.value || '0') > 0) {
            loadTemplateMeta();
        }
    }

    // 2. Schnell-Export: Spalten-Checkliste & Filter je Zielobjekt laden
    const targetSelect = root.querySelector('[data-quick-export-target="true"]');
    const fieldsWrap = document.getElementById('quick-export-fields-wrap');
    const fieldsList = document.getElementById('quick-export-fields-list');
    const filtersWrap = document.getElementById('quick-export-filters-wrap');
    const filtersGrid = document.getElementById('quick-export-filters-grid');

    if (targetSelect instanceof HTMLSelectElement && fieldsWrap && fieldsList) {
        let fieldAbort = null;

        root.querySelectorAll('[data-quick-fields-toggle]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const selectAll = btn.getAttribute('data-quick-fields-toggle') === 'all';
                fieldsList.querySelectorAll('input[type="checkbox"][name="fields[]"]').forEach((cb) => {
                    if (cb instanceof HTMLInputElement) {
                        cb.checked = selectAll;
                    }
                });
            });
        });

        const loadTargetSchema = async () => {
            const raw = String(targetSelect.value || '');
            const sepIdx = raw.indexOf(':');
            if (fieldAbort) {
                fieldAbort.abort();
            }
            if (sepIdx <= 0) {
                fieldsList.replaceChildren();
                fieldsWrap.classList.add('is-hidden');
                if (filtersGrid && filtersWrap) {
                    filtersGrid.replaceChildren();
                    filtersWrap.classList.add('is-hidden');
                }
                return;
            }
            const domain = raw.slice(0, sepIdx);
            const entity = raw.slice(sepIdx + 1);
            fieldAbort = new AbortController();
            try {
                const url = `/api/data/fields?domain=${encodeURIComponent(domain)}&entity_type=${encodeURIComponent(entity)}&action=export`;
                const resp = await apiRequest(url, { method: 'GET', signal: fieldAbort.signal });
                const payload = resp && resp.data ? resp.data : null;
                fieldsList.replaceChildren();

                const fields = payload && payload.fields ? payload.fields : {};
                const keys = Object.keys(fields);
                keys.forEach((fKey) => {
                    const meta = fields[fKey] || {};
                    const label = document.createElement('label');
                    label.className = 'irm-checkbox-label';

                    const cb = document.createElement('input');
                    cb.type = 'checkbox';
                    cb.name = 'fields[]';
                    cb.value = fKey;
                    cb.checked = true;

                    const span = document.createElement('span');
                    span.textContent = String(meta.label || fKey);

                    label.appendChild(cb);
                    label.appendChild(span);
                    fieldsList.appendChild(label);
                });
                fieldsWrap.classList.toggle('is-hidden', keys.length === 0);

                if (filtersGrid && filtersWrap) {
                    renderDynamicFilters(filtersGrid, filtersWrap, payload ? payload.filters : {}, {});
                }
            } catch (err) {
                if (err && err.name === 'AbortError') {
                    return;
                }
                fieldsList.replaceChildren();
                fieldsWrap.classList.add('is-hidden');
            }
        };

        targetSelect.addEventListener('change', loadTargetSchema);
        if (targetSelect.value) {
            loadTargetSchema();
        }
    }
}

function initPolicyMatrix(root) {
    const policyRoot = root.matches('[data-data-policies-root="true"]')
        ? root
        : root.querySelector('[data-data-policies-root="true"]');
    if (!policyRoot) {
        return;
    }

    policyRoot.querySelectorAll('[data-policy-domain-toggle]').forEach((toggle) => {
        if (!(toggle instanceof HTMLInputElement)) {
            return;
        }
        const domainKey = toggle.getAttribute('data-policy-domain-toggle') || '';
        const card = policyRoot.querySelector(`[data-policy-domain-card="${CSS.escape(domainKey)}"]`);
        if (!card) {
            return;
        }
        const modeBadge = card.querySelector('[data-policy-mode-badge="true"]');

        const syncDomainCheckboxes = () => {
            const active = toggle.checked;
            card.querySelectorAll('input[type="checkbox"][data-policy-flag]').forEach((cb) => {
                if (!(cb instanceof HTMLInputElement)) {
                    return;
                }
                const rbacAllowed = cb.getAttribute('data-policy-rbac-allowed') === '1';
                cb.disabled = !active || !rbacAllowed;
            });
            if (modeBadge) {
                modeBadge.textContent = active
                    ? t('data.policy_mode_granular', {}, 'Granular aktiv')
                    : t('data.policy_mode_default', {}, 'Standard (Domain-RBAC)');
                modeBadge.classList.toggle('badge-warning', active);
                modeBadge.classList.toggle('badge-neutral', !active);
            }
        };

        toggle.addEventListener('change', syncDomainCheckboxes);
    });
}

function initDataPackagesUx(root) {
    const pkgRoot = root.matches('[data-packages-root="true"]')
        ? root
        : root.querySelector('[data-packages-root="true"]');
    if (!pkgRoot) {
        return;
    }

    const form = pkgRoot.querySelector('#data-package-export-form');
    if (!form) {
        return;
    }

    const presetInput = form.querySelector('#package_preset_key');
    const formatSelect = form.querySelector('[data-package-format-select="true"]');
    const sampleBtn = form.querySelector('#btn-download-sample-package');
    const countBadge = form.querySelector('[data-package-selected-count="true"]');
    const presetBtns = Array.from(form.querySelectorAll('[data-package-preset]'));
    const targetCbs = Array.from(form.querySelectorAll('input[type="checkbox"][data-package-target-cb="true"]'));

    const syncPackageUi = () => {
        const selectedKeys = targetCbs
            .filter((cb) => cb instanceof HTMLInputElement && !cb.disabled && cb.checked)
            .map((cb) => cb.value);

        if (countBadge) {
            countBadge.textContent = t(
                'data.packages_selected_count',
                { count: String(selectedKeys.length) },
                `${selectedKeys.length} Zielobjekte ausgewählt`
            );
        }

        if (sampleBtn instanceof HTMLAnchorElement) {
            if (selectedKeys.length === 0) {
                sampleBtn.href = '#';
                sampleBtn.classList.add('is-hidden');
            } else {
                const fmt = formatSelect instanceof HTMLSelectElement ? formatSelect.value : 'zip';
                const presetKey = presetInput instanceof HTMLInputElement ? presetInput.value.trim() : '';
                const base = `/data/packages/sample?format=${encodeURIComponent(fmt)}`;
                const queryPart = presetKey !== ''
                    ? `&preset=${encodeURIComponent(presetKey)}`
                    : `&targets=${encodeURIComponent(selectedKeys.join(','))}`;
                const safeHref = buildSafeDataUrl(base + queryPart);
                if (safeHref) {
                    sampleBtn.href = safeHref;
                    sampleBtn.classList.remove('is-hidden');
                }
            }
        }
    };

    const setActivePreset = (presetKey) => {
        if (presetInput instanceof HTMLInputElement) {
            presetInput.value = presetKey;
        }
        presetBtns.forEach((btn) => {
            const active = presetKey !== '' && btn.getAttribute('data-package-preset') === presetKey;
            btn.classList.toggle('is-active', active);
        });
    };

    presetBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            const pKey = btn.getAttribute('data-package-preset') || '';
            const rawTargets = (btn.getAttribute('data-preset-targets') || '')
                .split(',')
                .map((s) => s.trim())
                .filter(Boolean);
            const targetSet = new Set(rawTargets);
            targetCbs.forEach((cb) => {
                if (cb instanceof HTMLInputElement && !cb.disabled) {
                    cb.checked = targetSet.has(cb.value);
                }
            });
            setActivePreset(pKey);
            syncPackageUi();
        });
    });

    targetCbs.forEach((cb) => {
        cb.addEventListener('change', () => {
            setActivePreset('');
            syncPackageUi();
        });
    });

    form.querySelectorAll('[data-package-targets-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const selectAll = btn.getAttribute('data-package-targets-toggle') === 'all';
            targetCbs.forEach((cb) => {
                if (cb instanceof HTMLInputElement && !cb.disabled) {
                    cb.checked = selectAll;
                }
            });
            setActivePreset('');
            syncPackageUi();
        });
    });

    if (formatSelect instanceof HTMLSelectElement) {
        formatSelect.addEventListener('change', syncPackageUi);
    }

    syncPackageUi();
}

export function initDataManagement() {
    document.querySelectorAll('[data-data-mgmt-root="true"]').forEach((root) => {
        initModeSwitches(root);
        initImportWizardQuickUx(root);
        initExportCenterQuickUx(root);
        initPolicyMatrix(root);
        initDataPackagesUx(root);
    });
}
