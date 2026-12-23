/**
 * Berechtigungsmanagement (IRM):
 * - Berechtigungsantrags-Assistent (views/irm/request_index.php)
 * - Rezertifizierungskampagnen-Formular (views/irm/certification_index.php)
 * - Inline-Legitimierungsformulare in Rezertifizierungen (views/irm/certification_show.php)
 * - Verantwortlichkeits-Tabs unter "Meine Zugriffe" (views/irm/my_access.php)
 */

import { t } from './i18n.js';

function initIrmRequestForm() {
    const form = document.querySelector('[data-irm-request-form]');
    if (!form) {
        return;
    }

    let allEntitlements = [];
    try {
        allEntitlements = JSON.parse(form.getAttribute('data-entitlements') || '[]');
    } catch {
        allEntitlements = [];
    }

    const ciSelect = document.getElementById('ci_id');
    const entSelect = document.getElementById('entitlement_id');
    const hint = document.getElementById('entitlement_hint');
    const detailBox = document.getElementById('entitlement_detail_box');
    const detailDesc = document.getElementById('entitlement_detail_desc');

    const posWrapper = document.getElementById('position_recipient_wrapper');
    const userWrapper = document.getElementById('user_recipient_wrapper');
    const targetPosSelect = document.getElementById('target_position_id');
    const targetUserSelect = document.getElementById('target_user_id');
    const exceptionTextarea = document.getElementById('exception_justification');

    const validitySelect = document.getElementById('validity_type');
    const validUntilContainer = document.getElementById('valid_until_container');
    const validUntilInput = document.getElementById('valid_until');

    function showEntitlementDescription(entId) {
        if (!detailBox || !detailDesc) {
            return;
        }
        if (!entId) {
            detailBox.classList.add('d-none');
            detailDesc.textContent = '';
            return;
        }

        const entIdNum = parseInt(entId, 10);
        const found = allEntitlements.find((item) => item.id === entIdNum);
        if (found && found.description && found.description.trim().length > 0) {
            detailDesc.textContent = found.description;
            detailBox.classList.remove('d-none');
        } else {
            detailBox.classList.add('d-none');
            detailDesc.textContent = '';
        }
    }

    function filterEntitlements(ciId, selectedEntId = null) {
        if (!entSelect) {
            return;
        }

        entSelect.innerHTML = '';
        if (hint) {
            hint.classList.add('d-none');
            hint.textContent = '';
        }
        if (detailBox) {
            detailBox.classList.add('d-none');
        }

        const selectedCi = ciId ? parseInt(ciId, 10) : 0;

        if (!selectedCi) {
            entSelect.disabled = true;
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = t('irm.select_app_first', {}, '-- Zuerst eine Anwendung auswählen --');
            entSelect.appendChild(opt);
            entSelect.value = '';
            return;
        }

        const matches = allEntitlements.filter((ent) => ent.ci_id === selectedCi);
        if (matches.length === 0) {
            entSelect.disabled = true;
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = t('irm.no_entitlements_option', {}, '-- Keine Berechtigungen für diese Anwendung vorhanden --');
            entSelect.appendChild(opt);
            entSelect.value = '';
            if (hint) {
                hint.classList.remove('d-none');
                hint.textContent = t(
                    'irm.no_entitlements_hint',
                    {},
                    'Für das ausgewählte System wurden noch keine Berechtigungen oder Rollen hinterlegt.'
                );
            }
            return;
        }

        entSelect.disabled = false;
        const promptOpt = document.createElement('option');
        promptOpt.value = '';
        promptOpt.textContent = t(
            'irm.select_entitlement_prompt',
            { count: matches.length },
            `-- Berechtigung / Rolle auswählen (${matches.length} verfügbar) --`
        );
        entSelect.appendChild(promptOpt);

        let hasMatchedSelected = false;
        matches.forEach((ent) => {
            const opt = document.createElement('option');
            opt.value = String(ent.id);
            opt.textContent = t(
                'irm.entitlement_option_label',
                { name: ent.name, identifier: ent.identifier, risk: ent.risk },
                `${ent.name} (${ent.identifier}) [Risiko: ${ent.risk}]`
            );
            if (ent.description) {
                opt.title = ent.description;
            }
            if (selectedEntId && String(selectedEntId) === String(ent.id)) {
                opt.selected = true;
                hasMatchedSelected = true;
            }
            entSelect.appendChild(opt);
        });

        if (!hasMatchedSelected) {
            entSelect.value = '';
        } else {
            showEntitlementDescription(selectedEntId);
        }
    }

    function toggleRecipientType(type) {
        if (!posWrapper || !userWrapper) {
            return;
        }
        if (type === 'user') {
            posWrapper.classList.add('d-none');
            userWrapper.classList.remove('d-none');
            if (targetPosSelect) targetPosSelect.required = false;
            if (targetUserSelect) targetUserSelect.required = true;
            if (exceptionTextarea) exceptionTextarea.required = true;
        } else {
            posWrapper.classList.remove('d-none');
            userWrapper.classList.add('d-none');
            if (targetPosSelect) targetPosSelect.required = true;
            if (targetUserSelect) targetUserSelect.required = false;
            if (exceptionTextarea) exceptionTextarea.required = false;
        }
    }

    function toggleValidityDate(type) {
        if (!validUntilContainer) {
            return;
        }
        if (type === 'temporary') {
            validUntilContainer.classList.remove('d-none');
            if (validUntilInput) validUntilInput.required = true;
        } else {
            validUntilContainer.classList.add('d-none');
            if (validUntilInput) validUntilInput.required = false;
        }
    }

    if (ciSelect) {
        ciSelect.addEventListener('change', () => {
            filterEntitlements(ciSelect.value);
        });
        if (ciSelect.value) {
            const initialEntId = entSelect ? entSelect.value : null;
            filterEntitlements(ciSelect.value, initialEntId);
        }
    }

    if (entSelect) {
        entSelect.addEventListener('change', () => {
            showEntitlementDescription(entSelect.value);
        });
    }

    form.querySelectorAll('input[name="recipient_type"]').forEach((radio) => {
        radio.addEventListener('change', () => {
            if (radio.checked) {
                toggleRecipientType(radio.value);
            }
        });
    });

    if (validitySelect) {
        validitySelect.addEventListener('change', () => {
            toggleValidityDate(validitySelect.value);
        });
    }
}

function initIrmCampaignForm() {
    const form = document.querySelector('[data-irm-campaign-form]');
    if (!form) {
        return;
    }

    const typeSelect = document.getElementById('campaign_type');
    const ciSelect = document.getElementById('ci_id');
    const snapGroup = document.getElementById('snapshot_field_group');
    const snapSelect = document.getElementById('target_snapshot_id');

    const allSnapshotOptions = snapSelect
        ? Array.from(snapSelect.options).map((opt) => ({
              value: opt.value,
              text: opt.textContent || '',
              ciId: opt.getAttribute('data-ci') || '',
              selected: opt.selected,
          }))
        : [];

    function toggleSnapshotField(type) {
        if (!snapGroup || !snapSelect) {
            return;
        }
        if (type === 'soll_ist') {
            snapGroup.classList.remove('d-none');
            snapSelect.required = true;
        } else {
            snapGroup.classList.add('d-none');
            snapSelect.required = false;
        }
    }

    function filterSnapshotsByCi(ciId) {
        if (!snapSelect || allSnapshotOptions.length === 0) {
            return;
        }
        const currentValue = snapSelect.value;
        snapSelect.innerHTML = '';

        let preservedSelection = false;
        allSnapshotOptions.forEach((item) => {
            if (!item.ciId || !ciId || item.ciId === String(ciId)) {
                const opt = document.createElement('option');
                opt.value = item.value;
                opt.textContent = item.text;
                if (item.ciId) {
                    opt.setAttribute('data-ci', item.ciId);
                }
                if (currentValue && item.value === currentValue) {
                    opt.selected = true;
                    preservedSelection = true;
                }
                snapSelect.appendChild(opt);
            }
        });

        if (!preservedSelection) {
            snapSelect.value = '';
        }
    }

    if (typeSelect) {
        typeSelect.addEventListener('change', () => {
            toggleSnapshotField(typeSelect.value);
        });
        toggleSnapshotField(typeSelect.value);
    }

    if (ciSelect) {
        ciSelect.addEventListener('change', () => {
            filterSnapshotsByCi(ciSelect.value);
        });
        if (ciSelect.value) {
            filterSnapshotsByCi(ciSelect.value);
        }
    }
}

function initIrmRegularizeToggles() {
    document.querySelectorAll('[data-irm-regularize-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const itemId = btn.getAttribute('data-irm-regularize-toggle');
            const panel = itemId ? document.getElementById('regularize_form_' + itemId) : null;
            if (!panel) {
                return;
            }
            const willOpen = panel.classList.contains('d-none');
            panel.classList.toggle('d-none');
            if (willOpen) {
                const input = panel.querySelector('input[name="justification"]');
                if (input instanceof HTMLElement) {
                    input.focus();
                }
            }
        });
    });
}

function initIrmResponsibilityTabs() {
    const tabBtns = document.querySelectorAll('.ci-tab-btn[data-ci-tab]');
    if (tabBtns.length === 0) {
        return;
    }

    tabBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-ci-tab');
            tabBtns.forEach((b) => b.classList.remove('active'));
            document.querySelectorAll('.ci-tab-content').forEach((panel) => {
                panel.classList.remove('active');
            });
            btn.classList.add('active');
            const content = targetId ? document.getElementById(targetId) : null;
            if (content) {
                content.classList.add('active');
            }
        });
    });
}

function initIrmBulkReview() {
    const bulkForm = document.querySelector('[data-irm-bulk-form]');
    if (!bulkForm) {
        return;
    }

    const globalSelectAll = document.getElementById('irm-bulk-select-all');
    const countEl = bulkForm.querySelector('[data-irm-bulk-count]');
    const submitBtns = Array.from(bulkForm.querySelectorAll('[data-irm-bulk-submit]'));
    const allBoxes = () => Array.from(document.querySelectorAll('.irm-bulk-checkbox'));
    const sectionSelectAlls = Array.from(document.querySelectorAll('.irm-section-select-all'));

    function syncState() {
        const boxes = allBoxes();
        const checkedCount = boxes.filter((cb) => cb.checked).length;

        if (countEl) {
            countEl.textContent = String(checkedCount);
        }
        submitBtns.forEach((btn) => {
            btn.disabled = checkedCount === 0;
        });

        if (globalSelectAll) {
            globalSelectAll.checked = boxes.length > 0 && checkedCount === boxes.length;
            globalSelectAll.indeterminate = checkedCount > 0 && checkedCount < boxes.length;
        }

        sectionSelectAlls.forEach((secCb) => {
            const tbl = secCb.closest('table');
            const secBoxes = tbl ? Array.from(tbl.querySelectorAll('.irm-bulk-checkbox')) : [];
            const secChecked = secBoxes.filter((cb) => cb.checked).length;
            secCb.disabled = secBoxes.length === 0;
            secCb.checked = secBoxes.length > 0 && secChecked === secBoxes.length;
            secCb.indeterminate = secChecked > 0 && secChecked < secBoxes.length;
        });
    }

    if (globalSelectAll) {
        globalSelectAll.addEventListener('change', () => {
            allBoxes().forEach((cb) => {
                cb.checked = globalSelectAll.checked;
            });
            syncState();
        });
    }

    sectionSelectAlls.forEach((secCb) => {
        secCb.addEventListener('change', () => {
            const tbl = secCb.closest('table');
            if (!tbl) {
                return;
            }
            tbl.querySelectorAll('.irm-bulk-checkbox').forEach((cb) => {
                cb.checked = secCb.checked;
            });
            syncState();
        });
    });

    document.addEventListener('change', (e) => {
        if (e.target && e.target.matches('.irm-bulk-checkbox')) {
            syncState();
        }
    });

    document.addEventListener('serviceanker:table-updated', syncState);
    syncState();
}

function openModalOverlay(modalEl) {
    if (!modalEl) {
        return;
    }
    modalEl.style.display = 'flex';
    const firstInput = modalEl.querySelector('input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled])');
    if (firstInput instanceof HTMLElement) {
        firstInput.focus();
    }
}

function initIrmBlueprintFilter() {
    const root = document.querySelector('[data-irm-blueprint-root]');
    if (!root) {
        return;
    }

    const filterSelect = root.querySelector('[data-irm-blueprint-filter]');
    const rows = Array.from(root.querySelectorAll('[data-irm-blueprint-row]'));
    const emptyRow = root.querySelector('#irm-blueprint-filter-empty');
    const selectedBadge = root.querySelector('[data-irm-blueprint-selected-count]');
    const visibleBadge = root.querySelector('[data-irm-blueprint-visible-count]');

    function updateCounters() {
        let selectedCount = 0;
        let visibleCount = 0;

        rows.forEach((row) => {
            const cb = row.querySelector('.irm-blueprint-checkbox');
            if (cb instanceof HTMLInputElement && cb.checked) {
                selectedCount++;
                row.classList.add('irm-row-confirmed');
            } else {
                row.classList.remove('irm-row-confirmed');
            }
            if (!row.classList.contains('d-none')) {
                visibleCount++;
            }
        });

        if (selectedBadge) {
            selectedBadge.textContent = t(
                'irm.blueprint_selected_badge',
                { selected: selectedCount },
                `${selectedCount} ausgewählt`
            );
        }
        if (visibleBadge) {
            visibleBadge.textContent = t(
                'irm.blueprint_visible_suffix',
                { visible: visibleCount },
                `${visibleCount} sichtbar`
            );
        }
        if (emptyRow) {
            emptyRow.classList.toggle('d-none', visibleCount > 0);
        }
    }

    function applyFilter() {
        const selectedCiId = filterSelect instanceof HTMLSelectElement ? filterSelect.value : '';
        rows.forEach((row) => {
            const rowCiId = row.getAttribute('data-ci-id') || '';
            const matches = selectedCiId === '' || rowCiId === selectedCiId;
            row.classList.toggle('d-none', !matches);
        });
        updateCounters();
    }

    if (filterSelect) {
        filterSelect.addEventListener('change', applyFilter);
    }

    root.addEventListener('change', (e) => {
        if (e.target && e.target.matches('.irm-blueprint-checkbox')) {
            updateCounters();
        }
    });

    updateCounters();
}

function initIrmTemplateEditModal() {
    const root = document.querySelector('[data-irm-templates-root]');
    if (!root) {
        return;
    }

    const modal = document.getElementById('modal-edit-target-template');
    const form = document.getElementById('irm-template-edit-form');
    if (!modal || !form) {
        return;
    }

    root.querySelectorAll('[data-irm-template-edit]').forEach((btn) => {
        btn.addEventListener('click', () => {
            let data = null;
            try {
                data = JSON.parse(btn.getAttribute('data-template-payload') || '{}');
            } catch {
                return;
            }
            if (!data || !data.id) {
                return;
            }

            form.setAttribute('action', '/irm/actual-entitlements/templates/' + String(data.id));
            const setVal = (id, val) => {
                const el = document.getElementById(id);
                if (el instanceof HTMLInputElement || el instanceof HTMLSelectElement || el instanceof HTMLTextAreaElement) {
                    el.value = val ?? '';
                }
            };

            setVal('edit_tmpl_name', data.name);
            setVal('edit_tmpl_ci_id', data.ci_id);
            setVal('edit_tmpl_delimiter', data.delimiter);
            setVal('edit_tmpl_user_mapping_field', data.user_mapping_field);
            setVal('edit_tmpl_user_column_name', data.user_column_name);
            setVal('edit_tmpl_entitlement_mapping_field', data.entitlement_mapping_field);
            setVal('edit_tmpl_entitlement_column_name', data.entitlement_column_name);
            setVal('edit_tmpl_account_name_column', data.account_name_column);
            setVal('edit_tmpl_account_status_column', data.account_status_column);
            setVal('edit_tmpl_valid_until_column', data.valid_until_column);
            setVal('edit_tmpl_description', data.description);

            openModalOverlay(modal);
        });
    });
}

function initIrmEntitlementModals() {
    const root = document.querySelector('[data-irm-entitlements-root]');
    if (!root) {
        return;
    }

    function toggleConnectorGroup(selectEl) {
        const targetGroupId = selectEl.getAttribute('data-irm-prov-type-select');
        const group = targetGroupId ? document.getElementById(targetGroupId) : null;
        if (!group) {
            return;
        }
        group.classList.toggle('d-none', selectEl.value !== 'webhook');
    }

    root.querySelectorAll('[data-irm-prov-type-select]').forEach((sel) => {
        if (sel instanceof HTMLSelectElement) {
            sel.addEventListener('change', () => toggleConnectorGroup(sel));
            toggleConnectorGroup(sel);
        }
    });

    const modal = document.getElementById('modal-edit-entitlement');
    const form = document.getElementById('irm-entitlement-edit-form');
    if (!modal || !form) {
        return;
    }

    root.querySelectorAll('[data-irm-entitlement-edit]').forEach((btn) => {
        btn.addEventListener('click', () => {
            let data = null;
            try {
                data = JSON.parse(btn.getAttribute('data-entitlement-payload') || '{}');
            } catch {
                return;
            }
            if (!data || !data.id) {
                return;
            }

            form.setAttribute('action', '/irm/entitlements/' + String(data.id));
            const setVal = (id, val) => {
                const el = document.getElementById(id);
                if (el instanceof HTMLInputElement || el instanceof HTMLSelectElement || el instanceof HTMLTextAreaElement) {
                    el.value = val ?? '';
                }
            };

            setVal('edit_ent_name', data.name);
            setVal('edit_ent_identifier', data.identifier);
            setVal('edit_ent_risk_level', data.risk_level);
            setVal('edit_ent_provisioning_type', data.provisioning_type);
            setVal('edit_ent_provisioning_target', data.provisioning_target);
            setVal('edit_ent_provisioning_connector_id', data.provisioning_connector_id);
            setVal('edit_ent_description', data.description);

            const activeCb = document.getElementById('edit_ent_is_active');
            if (activeCb instanceof HTMLInputElement) {
                activeCb.checked = !!data.is_active;
            }

            const provTypeEl = document.getElementById('edit_ent_provisioning_type');
            if (provTypeEl instanceof HTMLSelectElement) {
                toggleConnectorGroup(provTypeEl);
            }

            openModalOverlay(modal);
        });
    });
}

function initIrmConnectorModal() {
    const root = document.querySelector('[data-irm-connectors-root]');
    if (!root) {
        return;
    }

    const modal = document.getElementById('modal-irm-connector');
    const form = document.getElementById('irm-connector-form');
    const titleEl = document.getElementById('irmConnectorModalTitle');
    const authTypeSelect = document.getElementById('conn_auth_type');
    const headerGroup = document.getElementById('conn_auth_header_group');
    const headerInput = document.getElementById('conn_auth_header_name');
    const secretGroup = document.getElementById('conn_auth_secret_group');
    const secretInput = document.getElementById('conn_auth_secret');

    if (!modal || !form) {
        return;
    }

    let isEditMode = false;
    let editHasSecret = false;

    function syncAuthFields() {
        const authVal = authTypeSelect instanceof HTMLSelectElement ? authTypeSelect.value : 'none';
        const needsHeader = authVal === 'api_key_header';
        const needsSecret = authVal !== 'none';

        if (headerGroup) {
            headerGroup.classList.toggle('d-none', !needsHeader);
        }
        if (headerInput instanceof HTMLInputElement) {
            headerInput.required = needsHeader;
        }
        if (secretGroup) {
            secretGroup.classList.toggle('d-none', !needsSecret);
        }
        if (secretInput instanceof HTMLInputElement) {
            secretInput.required = needsSecret && (!isEditMode || !editHasSecret);
            if (isEditMode && secretInput.dataset.placeholderEdit) {
                secretInput.placeholder = secretInput.dataset.placeholderEdit;
            } else if (!isEditMode && secretInput.dataset.placeholderCreate) {
                secretInput.placeholder = secretInput.dataset.placeholderCreate;
            }
        }
    }

    function resetForCreate() {
        isEditMode = false;
        editHasSecret = false;
        form.setAttribute('action', '/irm/entitlements/connectors');
        if (titleEl && titleEl.dataset.titleCreate) {
            titleEl.textContent = titleEl.dataset.titleCreate;
        }

        const ciSelect = document.getElementById('conn_ci_id');
        const defaultCi = ciSelect ? (ciSelect.getAttribute('data-default-ci') || '') : '';
        const setVal = (id, val) => {
            const el = document.getElementById(id);
            if (el instanceof HTMLInputElement || el instanceof HTMLSelectElement) {
                el.value = val;
            }
        };

        setVal('conn_name', '');
        setVal('conn_ci_id', defaultCi);
        setVal('conn_target_url', '');
        setVal('conn_http_method', 'POST');
        setVal('conn_timeout_seconds', '10');
        setVal('conn_auth_type', 'none');
        setVal('conn_auth_header_name', '');
        setVal('conn_auth_secret', '');

        const activeCb = document.getElementById('conn_is_active');
        if (activeCb instanceof HTMLInputElement) {
            activeCb.checked = true;
        }
        syncAuthFields();
    }

    if (authTypeSelect) {
        authTypeSelect.addEventListener('change', syncAuthFields);
    }

    root.querySelectorAll('[data-irm-connector-create]').forEach((btn) => {
        btn.addEventListener('click', resetForCreate);
    });

    root.querySelectorAll('[data-irm-connector-edit]').forEach((btn) => {
        btn.addEventListener('click', () => {
            let data = null;
            try {
                data = JSON.parse(btn.getAttribute('data-connector-payload') || '{}');
            } catch {
                return;
            }
            if (!data || !data.id) {
                return;
            }

            isEditMode = true;
            editHasSecret = !!data.has_secret;
            form.setAttribute('action', '/irm/entitlements/connectors/' + String(data.id));
            if (titleEl && titleEl.dataset.titleEdit) {
                titleEl.textContent = titleEl.dataset.titleEdit;
            }

            const setVal = (id, val) => {
                const el = document.getElementById(id);
                if (el instanceof HTMLInputElement || el instanceof HTMLSelectElement) {
                    el.value = val ?? '';
                }
            };

            setVal('conn_name', data.name);
            setVal('conn_ci_id', data.ci_id);
            setVal('conn_target_url', data.target_url);
            setVal('conn_http_method', data.http_method || 'POST');
            setVal('conn_timeout_seconds', String(data.timeout_seconds || 10));
            setVal('conn_auth_type', data.auth_type || 'none');
            setVal('conn_auth_header_name', data.auth_header_name || '');
            setVal('conn_auth_secret', '');

            const activeCb = document.getElementById('conn_is_active');
            if (activeCb instanceof HTMLInputElement) {
                activeCb.checked = !!data.is_active;
            }

            syncAuthFields();
            openModalOverlay(modal);
        });
    });

    syncAuthFields();
}

function initIrmPositionJmlModals() {
    // 1. Stellenübersicht (/irm/positions & /admin/settings/positions)
    const indexRoot = document.querySelector('[data-irm-positions-root]');
    if (indexRoot) {
        const moverForm = document.getElementById('irm-mover-index-form');
        const userSelect = document.getElementById('mover_user_id');
        const oldPosSelect = document.getElementById('mover_old_position_id');
        const newPosSelect = document.getElementById('mover_new_position_id');

        if (moverForm && userSelect instanceof HTMLSelectElement && oldPosSelect instanceof HTMLSelectElement) {
            let userPosMap = {};
            try {
                userPosMap = JSON.parse(moverForm.getAttribute('data-user-positions-map') || '{}') || {};
            } catch {
                userPosMap = {};
            }

            const syncTargetPositionExclusions = () => {
                if (!(newPosSelect instanceof HTMLSelectElement)) {
                    return;
                }
                const selectedOldId = oldPosSelect.value;
                Array.from(newPosSelect.options).forEach((opt) => {
                    if (!opt.value) {
                        opt.disabled = false;
                        return;
                    }
                    const isSame = selectedOldId !== '' && opt.value === selectedOldId;
                    opt.disabled = isSame;
                    if (isSame && opt.selected) {
                        newPosSelect.value = '';
                    }
                });
            };

            const populateOldPositions = () => {
                const uid = userSelect.value;
                oldPosSelect.innerHTML = '';

                if (!uid) {
                    oldPosSelect.disabled = true;
                    const opt = document.createElement('option');
                    opt.value = '';
                    opt.textContent = t('irm.mover_select_employee_first', {}, '-- Zuerst Mitarbeiter auswählen --');
                    oldPosSelect.appendChild(opt);
                    syncTargetPositionExclusions();
                    return;
                }

                const list = Array.isArray(userPosMap[uid]) ? userPosMap[uid] : [];
                if (list.length === 0) {
                    oldPosSelect.disabled = true;
                    const opt = document.createElement('option');
                    opt.value = '';
                    opt.textContent = t('irm.mover_no_positions_for_employee', {}, '-- Keine aktiven Stellen vorhanden --');
                    oldPosSelect.appendChild(opt);
                    syncTargetPositionExclusions();
                    return;
                }

                oldPosSelect.disabled = false;
                const primarySuffix = t('irm.mover_primary_suffix', {}, '(Primär)');
                list.forEach((pos, idx) => {
                    const opt = document.createElement('option');
                    opt.value = String(pos.id);
                    const codePart = pos.code ? ` (${pos.code})` : '';
                    const primPart = pos.is_primary ? ` ${primarySuffix}` : '';
                    opt.textContent = `${pos.name}${codePart}${primPart}`;
                    if (idx === 0) {
                        opt.selected = true;
                    }
                    oldPosSelect.appendChild(opt);
                });
                syncTargetPositionExclusions();
            };

            userSelect.addEventListener('change', populateOldPositions);
            oldPosSelect.addEventListener('change', syncTargetPositionExclusions);
            populateOldPositions();
        }

        const leaverUserSelect = document.getElementById('leaver_user_id');
        const leaverDeactivateCb = document.getElementById('leaver_deactivate_account');
        const leaverHint = document.getElementById('leaver_deactivate_hint');
        if (leaverUserSelect instanceof HTMLSelectElement && leaverDeactivateCb instanceof HTMLInputElement) {
            const baseCanDeactivate = leaverDeactivateCb.getAttribute('data-can-deactivate') === '1';
            const baseHintText = leaverHint ? (leaverHint.textContent || '').trim() : '';

            const syncIndexLeaverDeactivate = () => {
                const opt = leaverUserSelect.options[leaverUserSelect.selectedIndex];
                const isSelf = opt ? opt.getAttribute('data-is-self') === '1' : false;
                const isActive = opt ? opt.getAttribute('data-is-active') !== '0' : true;

                if (!baseCanDeactivate) {
                    leaverDeactivateCb.checked = false;
                    leaverDeactivateCb.disabled = true;
                    if (leaverHint) {
                        leaverHint.textContent = baseHintText;
                        leaverHint.classList.remove('d-none');
                    }
                    return;
                }

                if (isSelf) {
                    leaverDeactivateCb.checked = false;
                    leaverDeactivateCb.disabled = true;
                    if (leaverHint) {
                        leaverHint.textContent = t(
                            'irm.leaver_deactivate_self_hint',
                            {},
                            'Dein eigenes Benutzerkonto kann hier nicht deaktiviert werden.'
                        );
                        leaverHint.classList.remove('d-none');
                    }
                } else if (!isActive) {
                    leaverDeactivateCb.checked = false;
                    leaverDeactivateCb.disabled = true;
                    if (leaverHint) {
                        leaverHint.textContent = t(
                            'irm.leaver_deactivate_already_inactive_hint',
                            {},
                            'Dieses Benutzerkonto ist bereits deaktiviert.'
                        );
                        leaverHint.classList.remove('d-none');
                    }
                } else {
                    leaverDeactivateCb.disabled = false;
                    if (leaverHint) {
                        leaverHint.textContent = '';
                        leaverHint.classList.add('d-none');
                    }
                }
            };

            leaverUserSelect.addEventListener('change', syncIndexLeaverDeactivate);
            indexRoot.querySelectorAll('[data-irm-leaver-open]').forEach((btn) => {
                btn.addEventListener('click', syncIndexLeaverDeactivate);
            });
            syncIndexLeaverDeactivate();
        }
    }

    // 2. Stellen-Detailansicht (/irm/positions/{id} & /admin/settings/positions/{id})
    const detailRoot = document.querySelector('[data-irm-position-detail-root]');
    if (!detailRoot) {
        return;
    }

    const parsePayload = (btn) => {
        try {
            const parsed = JSON.parse(btn.getAttribute('data-jml-payload') || '{}');
            return parsed && parsed.user_id ? parsed : null;
        } catch {
            return null;
        }
    };

    const moverModal = document.getElementById('modal-irm-mover');
    const detailMoverUserId = document.getElementById('detail_mover_user_id');
    const detailMoverUserName = document.getElementById('detail_mover_user_name');
    const detailMoverNewPos = document.getElementById('detail_mover_new_position_id');
    const detailMoverPrimary = document.getElementById('detail_mover_is_primary');
    const detailMoverComment = document.getElementById('detail_mover_comment');

    if (moverModal && detailMoverUserId instanceof HTMLInputElement) {
        detailRoot.querySelectorAll('[data-irm-mover-trigger]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const data = parsePayload(btn);
                if (!data) {
                    return;
                }
                detailMoverUserId.value = String(data.user_id);
                if (detailMoverUserName) {
                    detailMoverUserName.textContent = String(data.user_name || '');
                }
                if (detailMoverNewPos instanceof HTMLSelectElement) {
                    detailMoverNewPos.value = '';
                }
                if (detailMoverPrimary instanceof HTMLInputElement) {
                    detailMoverPrimary.checked = !!data.is_primary;
                }
                if (detailMoverComment instanceof HTMLTextAreaElement) {
                    detailMoverComment.value = '';
                }
                openModalOverlay(moverModal);
            });
        });
    }

    const endModal = document.getElementById('modal-irm-end-assignment');
    const detailEndUserId = document.getElementById('detail_end_user_id');
    const detailEndUserName = document.getElementById('detail_end_user_name');
    const detailEndComment = document.getElementById('detail_end_comment');

    if (endModal && detailEndUserId instanceof HTMLInputElement) {
        detailRoot.querySelectorAll('[data-irm-end-pos-trigger]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const data = parsePayload(btn);
                if (!data) {
                    return;
                }
                detailEndUserId.value = String(data.user_id);
                if (detailEndUserName) {
                    detailEndUserName.textContent = String(data.user_name || '');
                }
                if (detailEndComment instanceof HTMLTextAreaElement) {
                    detailEndComment.value = '';
                }
                openModalOverlay(endModal);
            });
        });
    }

    const leaverModal = document.getElementById('modal-irm-leaver');
    const detailLeaverUserId = document.getElementById('detail_leaver_user_id');
    const detailLeaverUserName = document.getElementById('detail_leaver_user_name');
    const detailLeaverDeactivateCb = document.getElementById('detail_leaver_deactivate_account');
    const detailLeaverHint = document.getElementById('detail_leaver_deactivate_hint');
    const detailLeaverComment = document.getElementById('detail_leaver_comment');

    if (leaverModal && detailLeaverUserId instanceof HTMLInputElement) {
        const baseCanDeactivate = detailLeaverDeactivateCb instanceof HTMLInputElement
            && detailLeaverDeactivateCb.getAttribute('data-can-deactivate') === '1';
        const baseHintText = detailLeaverHint ? (detailLeaverHint.textContent || '').trim() : '';

        detailRoot.querySelectorAll('[data-irm-leaver-trigger]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const data = parsePayload(btn);
                if (!data) {
                    return;
                }
                detailLeaverUserId.value = String(data.user_id);
                if (detailLeaverUserName) {
                    detailLeaverUserName.textContent = String(data.user_name || '');
                }
                if (detailLeaverComment instanceof HTMLTextAreaElement) {
                    detailLeaverComment.value = '';
                }
                if (detailLeaverDeactivateCb instanceof HTMLInputElement) {
                    if (!baseCanDeactivate) {
                        detailLeaverDeactivateCb.checked = false;
                        detailLeaverDeactivateCb.disabled = true;
                        if (detailLeaverHint) {
                            detailLeaverHint.textContent = baseHintText;
                            detailLeaverHint.classList.remove('d-none');
                        }
                    } else if (data.is_self) {
                        detailLeaverDeactivateCb.checked = false;
                        detailLeaverDeactivateCb.disabled = true;
                        if (detailLeaverHint) {
                            detailLeaverHint.textContent = t(
                                'irm.leaver_deactivate_self_hint',
                                {},
                                'Dein eigenes Benutzerkonto kann hier nicht deaktiviert werden.'
                            );
                            detailLeaverHint.classList.remove('d-none');
                        }
                    } else if (!data.user_is_active) {
                        detailLeaverDeactivateCb.checked = false;
                        detailLeaverDeactivateCb.disabled = true;
                        if (detailLeaverHint) {
                            detailLeaverHint.textContent = t(
                                'irm.leaver_deactivate_already_inactive_hint',
                                {},
                                'Dieses Benutzerkonto ist bereits deaktiviert.'
                            );
                            detailLeaverHint.classList.remove('d-none');
                        }
                    } else {
                        detailLeaverDeactivateCb.disabled = false;
                        detailLeaverDeactivateCb.checked = true;
                        if (detailLeaverHint) {
                            detailLeaverHint.textContent = '';
                            detailLeaverHint.classList.add('d-none');
                        }
                    }
                }
                openModalOverlay(leaverModal);
            });
        });
    }
}

export function initIrm() {
    initIrmRequestForm();
    initIrmCampaignForm();
    initIrmRegularizeToggles();
    initIrmResponsibilityTabs();
    initIrmBulkReview();
    initIrmBlueprintFilter();
    initIrmTemplateEditModal();
    initIrmEntitlementModals();
    initIrmConnectorModal();
    initIrmPositionJmlModals();
}
