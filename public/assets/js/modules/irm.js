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

    syncState();
}

export function initIrm() {
    initIrmRequestForm();
    initIrmCampaignForm();
    initIrmRegularizeToggles();
    initIrmResponsibilityTabs();
    initIrmBulkReview();
}
