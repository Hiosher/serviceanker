/**
 * Frontend-Modul für Inventar (CMDB), Topologie-Graph, Lizenzverwaltung (SAM)
 * und Datenaustausch-Vorlagen (Spalten-Zuordnung).
 */

import { buildSafeInternalUrl } from './forms.js';
import { t } from './i18n.js';

function parseJsonAttr(el, attrName, fallback) {
    if (!el) return fallback;
    const raw = el.getAttribute(attrName);
    if (!raw) return fallback;
    try {
        return JSON.parse(raw);
    } catch {
        return fallback;
    }
}

export function initCmdbAttributeForms() {
    const forms = document.querySelectorAll('[data-cmdb-attr-form]');
    forms.forEach((form) => {
        const typeTemplates = parseJsonAttr(form, 'data-type-templates', {});
        const initialAttributes = parseJsonAttr(form, 'data-initial-attributes', {});
        const idPrefix = form.getAttribute('data-id-prefix') || 'attr_';
        const isCompact = form.getAttribute('data-compact') === 'true';

        const typeSelect = form.querySelector('[data-cmdb-type-select]');
        const section = form.querySelector('[data-cmdb-attr-section]');
        const container = form.querySelector('[data-cmdb-attr-container]');
        const extraTextarea = form.querySelector('[data-cmdb-extra-textarea]');
        const extraDetails = form.querySelector('[data-cmdb-extra-details]');

        if (!typeSelect || !container || !section) {
            return;
        }

        const controlClass = isCompact ? 'form-control form-control-sm' : 'form-control';

        const renderAttributes = (selectedType, values) => {
            container.textContent = '';
            const fields = Array.isArray(typeTemplates[selectedType]) ? typeTemplates[selectedType] : [];
            section.style.display = fields.length === 0 ? 'none' : 'block';

            const templateKeys = new Set();

            fields.forEach((f) => {
                templateKeys.add(f.key);
                const val = values && values[f.key] !== undefined && values[f.key] !== null ? values[f.key] : '';
                const fieldWrapper = document.createElement('div');
                fieldWrapper.className = 'form-group';

                const inputId = idPrefix + f.key;

                if (f.type === 'checkbox') {
                    const groupLabel = document.createElement('label');
                    groupLabel.textContent = f.label;
                    fieldWrapper.appendChild(groupLabel);

                    const checkLabel = document.createElement('label');
                    checkLabel.className = 'radio-inline-label';

                    const input = document.createElement('input');
                    input.type = 'checkbox';
                    input.id = inputId;
                    input.name = `attribute_fields[${f.key}]`;
                    input.value = '1';
                    input.checked = Boolean(val);

                    const textSpan = document.createElement('span');
                    textSpan.textContent = t('cmdb.checkbox_active_yes', {}, 'Aktiv / Ja');

                    checkLabel.appendChild(input);
                    checkLabel.appendChild(textSpan);
                    fieldWrapper.appendChild(checkLabel);
                } else {
                    const label = document.createElement('label');
                    label.htmlFor = inputId;
                    label.textContent = f.label;
                    if (f.required) {
                        const reqSpan = document.createElement('span');
                        reqSpan.className = 'text-danger required-star';
                        reqSpan.setAttribute('aria-hidden', 'true');
                        reqSpan.textContent = '*';
                        label.appendChild(reqSpan);
                    }
                    fieldWrapper.appendChild(label);

                    if (f.type === 'select') {
                        const select = document.createElement('select');
                        select.id = inputId;
                        select.name = `attribute_fields[${f.key}]`;
                        select.className = controlClass;
                        if (f.required) select.required = true;

                        const defaultOpt = document.createElement('option');
                        defaultOpt.value = '';
                        defaultOpt.textContent = t('cmdb.select_placeholder', {}, '– Bitte wählen –');
                        select.appendChild(defaultOpt);

                        (Array.isArray(f.options) ? f.options : []).forEach((opt) => {
                            const optElem = document.createElement('option');
                            optElem.value = String(opt);
                            optElem.textContent = String(opt);
                            if (String(val) === String(opt)) {
                                optElem.selected = true;
                            }
                            select.appendChild(optElem);
                        });
                        fieldWrapper.appendChild(select);
                    } else if (f.type === 'textarea') {
                        const textarea = document.createElement('textarea');
                        textarea.id = inputId;
                        textarea.name = `attribute_fields[${f.key}]`;
                        textarea.className = controlClass;
                        textarea.rows = 2;
                        if (f.placeholder) textarea.placeholder = f.placeholder;
                        if (f.required) textarea.required = true;
                        textarea.value = String(val);
                        fieldWrapper.appendChild(textarea);
                    } else {
                        const input = document.createElement('input');
                        input.type = f.type === 'number' ? 'number' : f.type === 'date' ? 'date' : 'text';
                        input.id = inputId;
                        input.name = `attribute_fields[${f.key}]`;
                        input.className = controlClass;
                        if (f.placeholder) input.placeholder = f.placeholder;
                        if (f.required) input.required = true;
                        input.value = String(val);
                        fieldWrapper.appendChild(input);
                    }
                }

                container.appendChild(fieldWrapper);
            });

            if (extraTextarea && values && typeof values === 'object') {
                const extra = {};
                Object.entries(values).forEach(([k, v]) => {
                    if (!templateKeys.has(k)) {
                        extra[k] = v;
                    }
                });

                if (Object.keys(extra).length > 0) {
                    extraTextarea.value = JSON.stringify(extra, null, 2);
                    if (extraDetails) {
                        extraDetails.open = true;
                    }
                } else {
                    extraTextarea.value = '';
                }
            }
        };

        const numberPreviews = parseJsonAttr(form, 'data-number-previews', null);
        const numberPreviewUrl = form.getAttribute('data-number-preview-url') || '';
        const ciNumberInput = form.querySelector('[data-cmdb-ci-number-input]');
        const ciNumberHint = form.querySelector('[data-cmdb-ci-number-hint]');
        const ciNumberLabel = form.querySelector('[data-cmdb-ci-number-label]');
        const assetTagInput = form.querySelector('[data-cmdb-asset-tag-input]');
        const assetTagHint = form.querySelector('[data-cmdb-asset-tag-hint]');
        const editAssetInput = form.querySelector('[data-cmdb-edit-asset-input]');
        const editAssetGenWrap = form.querySelector('[data-cmdb-edit-asset-gen-wrap]');
        const editAssetGenToggle = form.querySelector('[data-cmdb-edit-asset-gen-toggle]');
        const editAssetGenLabel = form.querySelector('[data-cmdb-edit-asset-gen-label]');

        const applyCreateFieldPreview = (inputEl, hintEl, labelEl, hasPattern, nextVal, allowManual, isCiNumber) => {
            if (!inputEl) {
                return;
            }
            const defaultPh = inputEl.getAttribute('data-default-placeholder') || '';

            if (hasPattern && nextVal) {
                inputEl.required = false;
                if (!allowManual) {
                    inputEl.value = '';
                    inputEl.readOnly = true;
                    inputEl.classList.add('cmdb-input-locked');
                    inputEl.placeholder = t('cmdb.numbering_auto_locked_ph', { preview: nextVal });
                    if (hintEl) {
                        hintEl.textContent = t('cmdb.numbering_auto_locked_hint', { preview: nextVal });
                        hintEl.classList.remove('is-hidden');
                    }
                } else {
                    inputEl.readOnly = false;
                    inputEl.classList.remove('cmdb-input-locked');
                    inputEl.placeholder = t('cmdb.numbering_auto_ph', { preview: nextVal });
                    if (hintEl) {
                        hintEl.textContent = t('cmdb.numbering_auto_hint', { preview: nextVal });
                        hintEl.classList.remove('is-hidden');
                    }
                }
                if (labelEl && isCiNumber) {
                    labelEl.textContent = t('cmdb.numbering_ci_label_optional');
                }
            } else {
                inputEl.readOnly = false;
                inputEl.classList.remove('cmdb-input-locked');
                inputEl.required = Boolean(isCiNumber);
                inputEl.placeholder = defaultPh;
                if (hintEl) {
                    hintEl.textContent = '';
                    hintEl.classList.add('is-hidden');
                }
                if (labelEl && isCiNumber) {
                    labelEl.textContent = t('cmdb.numbering_ci_label_required');
                }
            }
        };

        const applyEditAssetPreview = (previewObj) => {
            if (!editAssetGenWrap || !editAssetGenToggle) {
                return;
            }
            const available = Boolean(previewObj && previewObj.asset_tag_has_pattern && previewObj.asset_tag_next);
            editAssetGenWrap.classList.toggle('is-hidden', !available);
            if (!available) {
                editAssetGenToggle.checked = false;
                if (editAssetInput) {
                    editAssetInput.readOnly = false;
                    editAssetInput.classList.remove('cmdb-input-locked');
                    editAssetInput.placeholder = editAssetInput.getAttribute('data-default-placeholder') || '';
                }
                return;
            }
            if (editAssetGenLabel) {
                editAssetGenLabel.textContent = t('cmdb.numbering_edit_gen_label', { preview: previewObj.asset_tag_next });
            }
            if (editAssetInput) {
                if (editAssetGenToggle.checked) {
                    editAssetInput.value = '';
                    editAssetInput.readOnly = true;
                    editAssetInput.classList.add('cmdb-input-locked');
                    editAssetInput.placeholder = t('cmdb.numbering_auto_ph', { preview: previewObj.asset_tag_next });
                } else {
                    editAssetInput.readOnly = false;
                    editAssetInput.classList.remove('cmdb-input-locked');
                    editAssetInput.placeholder = editAssetInput.getAttribute('data-default-placeholder') || '';
                }
            }
        };

        const applyPreviewForType = (selectedType) => {
            if (!numberPreviews || typeof numberPreviews !== 'object') {
                return;
            }
            const p = numberPreviews[selectedType] || null;
            if (ciNumberInput || assetTagInput) {
                applyCreateFieldPreview(
                    ciNumberInput,
                    ciNumberHint,
                    ciNumberLabel,
                    Boolean(p && p.ci_number_has_pattern),
                    p ? p.ci_number_next : null,
                    p ? Boolean(p.ci_number_allow_manual) : true,
                    true,
                );
                applyCreateFieldPreview(
                    assetTagInput,
                    assetTagHint,
                    null,
                    Boolean(p && p.asset_tag_has_pattern),
                    p ? p.asset_tag_next : null,
                    p ? Boolean(p.asset_tag_allow_manual) : true,
                    false,
                );
            }
            if (editAssetGenWrap) {
                applyEditAssetPreview(p);
            }
        };

        const refreshLivePreview = (selectedType) => {
            if (!numberPreviewUrl || !selectedType || !numberPreviews) {
                return;
            }
            const url = buildSafeInternalUrl(`${numberPreviewUrl}?type=${encodeURIComponent(selectedType)}`);
            if (!url) {
                return;
            }
            fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then((res) => (res.ok ? res.json() : null))
                .then((payload) => {
                    if (payload && payload.success && payload.data && payload.data.ci_type === selectedType) {
                        numberPreviews[selectedType] = payload.data;
                        if (typeSelect.value === selectedType) {
                            applyPreviewForType(selectedType);
                        }
                    }
                })
                .catch(() => {
                    // Fallback auf initial gerenderte Vorschau bleibt aktiv
                });
        };

        if (editAssetGenToggle) {
            editAssetGenToggle.addEventListener('change', () => {
                applyPreviewForType(typeSelect.value);
            });
        }

        if (ciNumberInput) {
            document.querySelectorAll('[data-modal-open="modal-create-ci"]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    applyPreviewForType(typeSelect.value);
                    refreshLivePreview(typeSelect.value);
                });
            });
        }

        typeSelect.addEventListener('change', () => {
            renderAttributes(typeSelect.value, initialAttributes);
            applyPreviewForType(typeSelect.value);
            refreshLivePreview(typeSelect.value);
        });
        renderAttributes(typeSelect.value, initialAttributes);
        applyPreviewForType(typeSelect.value);
    });
}

export function initCmdbTopology() {
    const rootEl = document.getElementById('topology-root');
    if (!rootEl) return;

    const rawNodes = parseJsonAttr(rootEl, 'data-nodes', []);
    const rawEdges = parseJsonAttr(rootEl, 'data-edges', []);
    const typeLabels = parseJsonAttr(rootEl, 'data-type-labels', {});
    const statusLabels = parseJsonAttr(rootEl, 'data-status-labels', {});

    const svg = document.getElementById('topology-svg');
    const viewport = document.getElementById('viewport-g');
    const nodesLayer = document.getElementById('nodes-layer');
    const edgesLayer = document.getElementById('edges-layer');

    if (!svg || !viewport || !nodesLayer || !edgesLayer) return;

    let currentScale = 1;
    let translateX = 0;
    let translateY = 0;
    let isPanning = false;
    let startX = 0;
    let startY = 0;

    const cx = 450;
    const cy = 250;
    const nodePositions = {};

    // Konzentrisches BFS-Ring-Layout nach Topologie-Hop-Distanz vom Root-CI (F-094)
    const rootNode = rawNodes.find((n) => n.is_root) || rawNodes[0];
    if (rootNode) {
        nodePositions[rootNode.id] = { x: cx, y: cy };

        const adjacency = new Map();
        rawNodes.forEach((n) => adjacency.set(n.id, []));
        rawEdges.forEach((e) => {
            if (adjacency.has(e.source_id)) adjacency.get(e.source_id).push(e.target_id);
            if (adjacency.has(e.target_id)) adjacency.get(e.target_id).push(e.source_id);
        });

        const distMap = new Map([[rootNode.id, 0]]);
        const queue = [rootNode.id];
        let maxDist = 0;
        while (queue.length > 0) {
            const curr = queue.shift();
            const d = distMap.get(curr) || 0;
            const neighbors = adjacency.get(curr) || [];
            neighbors.forEach((nextId) => {
                if (!distMap.has(nextId)) {
                    distMap.set(nextId, d + 1);
                    if (d + 1 > maxDist) maxDist = d + 1;
                    queue.push(nextId);
                }
            });
        }

        const rings = new Map();
        rawNodes.forEach((node) => {
            if (node.id === rootNode.id) return;
            const ring = distMap.has(node.id) ? distMap.get(node.id) : Math.max(1, maxDist + 1);
            if (!rings.has(ring)) rings.set(ring, []);
            rings.get(ring).push(node);
        });

        Array.from(rings.keys())
            .sort((a, b) => a - b)
            .forEach((ringLevel) => {
                const ringNodes = rings.get(ringLevel) || [];
                const ringCount = ringNodes.length;
                const radius = 125 + (ringLevel - 1) * 95 + Math.min(35, Math.max(0, ringCount - 6) * 5);
                const angleOffset = (ringLevel - 1) * 0.35;
                ringNodes.forEach((node, i) => {
                    const angle = angleOffset + ((2 * Math.PI) / ringCount) * i;
                    nodePositions[node.id] = {
                        x: cx + radius * Math.cos(angle),
                        y: cy + radius * Math.sin(angle),
                    };
                });
            });
    }

    const resolveStatusBadgeClass = (status) => {
        if (status === 'operational' || status === 'active') return 'badge-success';
        if (status === 'decommissioned' || status === 'retired') return 'badge-neutral';
        if (status === 'outage' || status === 'incident' || status === 'broken') return 'badge-danger';
        return 'badge-warning';
    };

    const selectNode = (node) => {
        const content = document.getElementById('inspector-content');
        const nameEl = document.getElementById('insp-name');
        const numberEl = document.getElementById('insp-number');
        const typeEl = document.getElementById('insp-type');
        const stBadge = document.getElementById('insp-status');
        const ipEl = document.getElementById('insp-ip');
        const locEl = document.getElementById('insp-loc');
        const linkEl = document.getElementById('insp-link');
        const driftEl = document.getElementById('insp-drift-warning');

        if (content) content.style.display = 'block';
        if (nameEl) nameEl.textContent = node.name || '';
        if (numberEl) numberEl.textContent = node.ci_number || '';
        if (typeEl) typeEl.textContent = typeLabels[node.type] || node.type || '';
        if (stBadge) {
            stBadge.textContent = statusLabels[node.status] || node.status || '';
            stBadge.className = 'badge ' + resolveStatusBadgeClass(node.status);
        }
        if (ipEl) ipEl.textContent = node.ip_address || '–';
        if (locEl) locEl.textContent = node.location || '–';
        if (linkEl) linkEl.href = '/cmdb/' + encodeURIComponent(String(node.id));
        if (driftEl) driftEl.style.display = node.has_drift ? 'block' : 'none';
    };

    rawEdges.forEach((edge) => {
        const p1 = nodePositions[edge.source_id];
        const p2 = nodePositions[edge.target_id];
        if (!p1 || !p2) return;

        const line = document.createElementNS('http://www.w3.org/2000/svg', 'line');
        line.setAttribute('x1', String(p1.x));
        line.setAttribute('y1', String(p1.y));
        line.setAttribute('x2', String(p2.x));
        line.setAttribute('y2', String(p2.y));
        line.setAttribute('stroke', 'var(--border-input)');
        line.setAttribute('stroke-width', '2');
        line.setAttribute('marker-end', 'url(#arrow)');
        edgesLayer.appendChild(line);

        const midX = (p1.x + p2.x) / 2;
        const midY = (p1.y + p2.y) / 2;
        const text = document.createElementNS('http://www.w3.org/2000/svg', 'text');
        text.setAttribute('x', String(midX));
        text.setAttribute('y', String(midY - 4));
        text.setAttribute('font-size', '10');
        text.setAttribute('fill', 'var(--text-muted)');
        text.setAttribute('text-anchor', 'middle');
        text.textContent = edge.relationship_type || '';
        edgesLayer.appendChild(text);
    });

    rawNodes.forEach((node) => {
        const pos = nodePositions[node.id] || { x: cx, y: cy };
        const g = document.createElementNS('http://www.w3.org/2000/svg', 'g');
        g.setAttribute('transform', `translate(${pos.x}, ${pos.y})`);
        g.style.cursor = 'pointer';

        // Echte Status-/Drift-Farbe auch für den Root-Knoten; Root-Identität über äußeren Fokusring (F-094)
        let fill = node.is_root ? 'var(--success)' : 'var(--primary)';
        if (node.has_drift) fill = 'var(--warning)';
        if (node.status === 'degraded' || node.status === 'maintenance') fill = 'var(--warning)';
        if (node.status === 'outage' || node.status === 'incident' || node.status === 'broken') fill = 'var(--danger)';
        if (node.status === 'decommissioned' || node.status === 'retired') fill = 'var(--text-muted)';

        if (node.is_root) {
            const halo = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
            halo.setAttribute('r', '32');
            halo.setAttribute('fill', 'none');
            halo.setAttribute('stroke', 'var(--primary)');
            halo.setAttribute('stroke-width', '2.5');
            halo.setAttribute('stroke-dasharray', '4 3');
            g.appendChild(halo);
        }

        const circle = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
        circle.setAttribute('r', node.is_root ? '25' : '20');
        circle.setAttribute('fill', fill);
        circle.setAttribute('stroke', 'var(--bg-surface)');
        circle.setAttribute('stroke-width', '3');
        g.appendChild(circle);

        const label = document.createElementNS('http://www.w3.org/2000/svg', 'text');
        label.setAttribute('y', node.is_root ? '38' : '32');
        label.setAttribute('text-anchor', 'middle');
        label.setAttribute('font-size', '11');
        label.setAttribute('font-weight', node.is_root ? 'bold' : 'normal');
        label.setAttribute('fill', 'var(--text-main)');
        const nodeName = String(node.name || '');
        label.textContent = nodeName.length > 18 ? nodeName.substring(0, 16) + '...' : nodeName;
        g.appendChild(label);

        g.addEventListener('click', (e) => {
            e.stopPropagation();
            selectNode(node);
        });

        nodesLayer.appendChild(g);
    });

    const updateTransform = () => {
        viewport.setAttribute('transform', `translate(${translateX}, ${translateY}) scale(${currentScale})`);
    };

    svg.addEventListener('mousedown', (e) => {
        isPanning = true;
        startX = e.clientX - translateX;
        startY = e.clientY - translateY;
        svg.classList.add('is-panning');
    });

    window.addEventListener('mousemove', (e) => {
        if (!isPanning) return;
        translateX = e.clientX - startX;
        translateY = e.clientY - startY;
        updateTransform();
    });

    window.addEventListener('mouseup', () => {
        isPanning = false;
        svg.classList.remove('is-panning');
    });

    document.querySelectorAll('[data-topology-zoom]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const action = btn.getAttribute('data-topology-zoom');
            if (action === 'in') {
                currentScale = Math.min(2.5, currentScale + 0.2);
            } else if (action === 'out') {
                currentScale = Math.max(0.4, currentScale - 0.2);
            } else if (action === 'reset') {
                currentScale = 1;
                translateX = 0;
                translateY = 0;
            }
            updateTransform();
        });
    });

    if (rootNode) {
        selectNode(rootNode);
    }
}

export function initLicenseAssignmentModal() {
    const modal = document.getElementById('modal-assign-license');
    if (!modal) return;

    const userGroup = document.getElementById('group-user');
    const ciGroup = document.getElementById('group-ci');
    const userSelect = document.getElementById('assign_user_id');
    const ciSelect = document.getElementById('assign_ci_item_id');

    modal.querySelectorAll('input[name="target_type"]').forEach((radio) => {
        radio.addEventListener('change', () => {
            if (radio.value === 'user' && radio.checked) {
                if (userGroup) userGroup.style.display = 'block';
                if (ciGroup) ciGroup.style.display = 'none';
                if (ciSelect) ciSelect.value = '';
            } else if (radio.value === 'ci' && radio.checked) {
                if (userGroup) userGroup.style.display = 'none';
                if (ciGroup) ciGroup.style.display = 'block';
                if (userSelect) userSelect.value = '';
            }
        });
    });
}

export function initDataTemplateMapping() {
    const form = document.getElementById('template-form');
    if (!form) return;

    const domainSelect = form.querySelector('select[data-create-domain-url]');
    const typeSelect = form.querySelector('#type');
    const entitySelect = form.querySelector('#entity_type');
    const buildCreateTemplateUrl = (domainVal, entityVal) => {
        const currentType = typeSelect ? typeSelect.value : 'import';
        const params = new URLSearchParams({
            type: currentType || 'import',
            domain: domainVal || 'cmdb',
        });
        if (entityVal) {
            params.set('entity_type', entityVal);
        }
        return buildSafeInternalUrl('/data/templates/create?' + params.toString());
    };
    if (domainSelect && !domainSelect.disabled) {
        domainSelect.addEventListener('change', () => {
            const safeUrl = buildCreateTemplateUrl(domainSelect.value, '');
            if (safeUrl) {
                window.location.assign(safeUrl);
            }
        });
    }
    if (entitySelect && !entitySelect.disabled && domainSelect && !domainSelect.disabled) {
        entitySelect.addEventListener('change', () => {
            const safeUrl = buildCreateTemplateUrl(domainSelect.value, entitySelect.value);
            if (safeUrl) {
                window.location.assign(safeUrl);
            }
        });
    }

    const table = document.getElementById('mapping-table');
    const tbody = document.getElementById('mapping-tbody');
    const addBtn = document.getElementById('btn-add-mapping');
    if (!table || !tbody || !addBtn) return;

    const fieldOptions = parseJsonAttr(table, 'data-field-options', []);
    let rowIndex = Number(table.getAttribute('data-next-index') || tbody.querySelectorAll('tr').length);

    addBtn.addEventListener('click', () => {
        const idx = rowIndex++;
        const tr = document.createElement('tr');
        tr.className = 'mapping-row';

        const tdSource = document.createElement('td');
        const sourceInput = document.createElement('input');
        sourceInput.type = 'text';
        sourceInput.name = `mappings[${idx}][source_column]`;
        sourceInput.className = 'form-control form-control-sm';
        sourceInput.required = true;
        sourceInput.placeholder = t('cmdb.mapping_source_ph', {}, 'Spaltenname in Datei');
        tdSource.appendChild(sourceInput);

        const tdTarget = document.createElement('td');
        const targetSelect = document.createElement('select');
        targetSelect.name = `mappings[${idx}][target_field]`;
        targetSelect.className = 'form-control form-control-sm';
        targetSelect.required = true;
        fieldOptions.forEach((opt) => {
            const optionEl = document.createElement('option');
            optionEl.value = String(opt.key);
            optionEl.textContent = `${opt.label} (${opt.key})${opt.required ? ' *' : ''}`;
            targetSelect.appendChild(optionEl);
        });
        tdTarget.appendChild(targetSelect);

        const tdDefault = document.createElement('td');
        const defaultInput = document.createElement('input');
        defaultInput.type = 'text';
        defaultInput.name = `mappings[${idx}][default_value]`;
        defaultInput.className = 'form-control form-control-sm';
        defaultInput.placeholder = t('cmdb.mapping_default_ph', {}, 'Optional');
        tdDefault.appendChild(defaultInput);

        const tdReq = document.createElement('td');
        tdReq.className = 'text-center';
        const reqCheck = document.createElement('input');
        reqCheck.type = 'checkbox';
        reqCheck.name = `mappings[${idx}][is_required]`;
        reqCheck.value = '1';
        tdReq.appendChild(reqCheck);

        const tdRemove = document.createElement('td');
        tdRemove.className = 'text-right';
        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'btn btn-sm btn-ghost text-danger btn-remove-mapping';
        removeBtn.title = t('cmdb.mapping_remove_title', {}, 'Entfernen');

        const existingIcon = tbody.querySelector('.btn-remove-mapping svg');
        if (existingIcon) {
            removeBtn.appendChild(existingIcon.cloneNode(true));
        } else {
            removeBtn.textContent = '×';
        }
        tdRemove.appendChild(removeBtn);

        tr.appendChild(tdSource);
        tr.appendChild(tdTarget);
        tr.appendChild(tdDefault);
        tr.appendChild(tdReq);
        tr.appendChild(tdRemove);
        tbody.appendChild(tr);
    });

    tbody.addEventListener('click', (e) => {
        const removeBtn = e.target.closest('.btn-remove-mapping');
        if (!removeBtn) return;

        const tr = removeBtn.closest('tr');
        if (tbody.querySelectorAll('tr').length > 1) {
            if (tr) tr.remove();
        } else {
            window.ServiceAnker?.toast?.warning(
                t('cmdb.mapping_min_one_warning', {}, 'Mindestens eine Zuordnungszeile muss bestehen bleiben.')
            );
        }
    });
}

function posixQuote(value) {
    const str = String(value ?? '');
    if (/^[A-Za-z0-9_./:@=,-]+$/.test(str) && str !== '') {
        return str;
    }
    return "'" + str.replace(/'/g, "'\"'\"'") + "'";
}

export function initLinuxSbomAssistant() {
    const root = document.querySelector('[data-sbom-assistant="true"]');
    if (!root) {
        return;
    }

    const ciId = root.getAttribute('data-ci-id') || '0';
    const ciNumber = root.getAttribute('data-ci-number') || '';
    const baseUrl = (root.getAttribute('data-base-url') || 'https://serviceanker.example.local').replace(/\/+$/, '');

    const tabBtns = root.querySelectorAll('[data-sbom-tab-btn]');
    const tabPanels = root.querySelectorAll('[data-sbom-tab-panel]');

    const activateTab = (tabName) => {
        tabBtns.forEach((btn) => {
            const active = btn.getAttribute('data-sbom-tab-btn') === tabName;
            btn.setAttribute('aria-selected', active ? 'true' : 'false');
            btn.classList.toggle('btn-secondary', active);
            btn.classList.toggle('btn-outline', !active);
        });
        tabPanels.forEach((panel) => {
            const active = panel.getAttribute('data-sbom-tab-panel') === tabName;
            panel.classList.toggle('is-hidden', !active);
        });
    };

    tabBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            activateTab(btn.getAttribute('data-sbom-tab-btn') || 'upload');
        });
    });

    document.querySelectorAll('[data-sbom-open-tab]').forEach((trigger) => {
        trigger.addEventListener('click', () => {
            activateTab(trigger.getAttribute('data-sbom-open-tab') || 'upload');
        });
    });

    const modeSelect = root.querySelector('[data-sbom-mode="true"]');
    const docInput = root.querySelector('[data-sbom-doc-input="true"]');
    const scanPathInput = root.querySelector('[data-sbom-scan-path="true"]');
    const pipCb = root.querySelector('[data-sbom-flag="pip"]');
    const containersCb = root.querySelector('[data-sbom-flag="containers"]');
    const syncOsCb = root.querySelector('[data-sbom-flag="sync_os"]');
    const gzipCb = root.querySelector('[data-sbom-flag="gzip"]');
    const pushOnlyEls = root.querySelectorAll('[data-sbom-push-only="true"]');
    const cmdOutput = root.querySelector('[data-sbom-cmd-output="true"]');
    const altOutput = root.querySelector('[data-sbom-alt-output="true"]');

    const renderCommands = () => {
        const mode = modeSelect ? modeSelect.value : 'local';
        const isPush = mode === 'push_ci' || mode === 'push_fleet';
        pushOnlyEls.forEach((el) => el.classList.toggle('is-hidden', !isPush));

        const docName = (docInput ? docInput.value.trim() : '') || 'linux-os-sbom.cdx.json';
        const scanPath = scanPathInput ? scanPathInput.value.trim() : '';

        const args = ['sh', 'serviceanker-linux-sbom.sh'];
        if (mode === 'local') {
            args.push('--output', posixQuote(docName));
        } else if (mode === 'push_ci') {
            args.push('--push-url', posixQuote(`${baseUrl}/api/v1/cmdb/cis/${ciId}/sbom`));
            args.push('--api-key-file', '/etc/serviceanker/sbom.key');
            args.push('--doc-name', posixQuote(docName));
        } else {
            args.push('--push-url', posixQuote(`${baseUrl}/api/v1/cmdb/sbom/ingest`));
            args.push('--api-key-file', '/etc/serviceanker/sbom.key');
            args.push('--doc-name', posixQuote(docName));
            if (ciNumber !== '') {
                args.push('--ci-number', posixQuote(ciNumber));
            }
        }

        if (scanPath !== '') {
            args.push('--scan-path', posixQuote(scanPath));
        }
        if (pipCb && pipCb.checked) {
            args.push('--include-pip');
        }
        if (containersCb && containersCb.checked) {
            args.push('--include-containers');
        }
        if (syncOsCb && !syncOsCb.checked) {
            args.push('--no-sync-os');
        }
        if (isPush && gzipCb && gzipCb.checked) {
            args.push('--gzip');
        }

        if (cmdOutput) {
            const prefix = isPush
                ? `${t('cmdb.sbom_api_key_comment', {}, '# API-Key einmalig geschuetzt ablegen (chmod 0600 /etc/serviceanker/sbom.key)')}\n`
                : '';
            cmdOutput.textContent = prefix + args.join(' ');
        }

        if (altOutput) {
            const pushTarget = mode === 'push_fleet'
                ? `${baseUrl}/api/v1/cmdb/sbom/ingest`
                : `${baseUrl}/api/v1/cmdb/cis/${ciId}/sbom`;
            const syftLine = `syft dir:/ -o cyclonedx-json=${posixQuote(docName)}`;
            const trivyLine = `trivy rootfs --format cyclonedx --output ${posixQuote(docName)} /`;
            if (isPush) {
                const pushLine = `curl -fsS -X POST ${posixQuote(pushTarget)} -H "X-API-Key: \${SA_API_KEY}" -H "Content-Type: application/json" -H ${posixQuote(`X-SBOM-Filename: ${docName}`)} --data-binary @${posixQuote(docName)}`;
                altOutput.textContent = `${syftLine}\n# oder / or:\n${trivyLine}\n\n# Upload:\n${pushLine}`;
            } else {
                altOutput.textContent = `${syftLine}\n# oder / or:\n${trivyLine}`;
            }
        }
    };

    [modeSelect, docInput, scanPathInput, pipCb, containersCb, syncOsCb, gzipCb].forEach((el) => {
        if (!el) return;
        el.addEventListener('change', renderCommands);
        if (el.tagName === 'INPUT' && el.type === 'text') {
            el.addEventListener('input', renderCommands);
        }
    });

    root.querySelectorAll('[data-sbom-copy]').forEach((copyBtn) => {
        copyBtn.addEventListener('click', async () => {
            const which = copyBtn.getAttribute('data-sbom-copy');
            const targetEl = which === 'alt' ? altOutput : cmdOutput;
            const text = targetEl ? targetEl.textContent || '' : '';
            if (!text) return;
            try {
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    await navigator.clipboard.writeText(text);
                } else {
                    const ta = document.createElement('textarea');
                    ta.value = text;
                    document.body.appendChild(ta);
                    ta.select();
                    document.execCommand('copy');
                    document.body.removeChild(ta);
                }
                window.ServiceAnker?.toast?.(
                    t('cmdb.sbom_cmd_copied', {}, 'Befehl in die Zwischenablage kopiert.'),
                    'success'
                );
            } catch {
                window.ServiceAnker?.toast?.(
                    t('cmdb.sbom_cmd_copy_failed', {}, 'Befehl konnte nicht kopiert werden.'),
                    'error'
                );
            }
        });
    });

    renderCommands();
}

export function initCmdbAndAssets() {
    initCmdbAttributeForms();
    initCmdbTopology();
    initLicenseAssignmentModal();
    initDataTemplateMapping();
    initLinuxSbomAssistant();
}
