/**
 * Berechtigungsmanagement (IRM):
 * - Berechtigungsantrags-Assistent (views/irm/request_index.php)
 * - Rezertifizierungskampagnen-Formular (views/irm/certification_index.php)
 * - Inline-Legitimierungsformulare in Rezertifizierungen (views/irm/certification_show.php)
 * - Verantwortlichkeits-Tabs unter "Meine Zugriffe" (views/irm/my_access.php)
 */

import { apiRequest } from './api.js';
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

    let allCis = [];
    try {
        allCis = JSON.parse(form.getAttribute('data-cis') || '[]');
    } catch {
        allCis = [];
    }

    const recipientEndpoint = form.getAttribute('data-recipient-endpoint') || '/irm/request/recipient-entitlements';
    let pendingInitialCiId = parseInt(form.getAttribute('data-initial-ci-id') || '0', 10) || 0;

    const ciSelect = document.getElementById('ci_id');
    const ciHint = document.getElementById('ci_hint');
    const entSelect = document.getElementById('entitlement_id');
    const hint = document.getElementById('entitlement_hint');
    const detailBox = document.getElementById('entitlement_detail_box');
    const detailDesc = document.getElementById('entitlement_detail_desc');

    const posWrapper = document.getElementById('position_recipient_wrapper');
    const userWrapper = document.getElementById('user_recipient_wrapper');
    const targetPosSelect = document.getElementById('target_position_id');
    const targetUserSelect = document.getElementById('target_user_id');
    const recipientStatusHint = document.getElementById('recipient_status_hint');
    const exceptionWrapper = document.getElementById('exception_justification_wrapper');
    const exceptionTextarea = document.getElementById('exception_justification');

    const validitySelect = document.getElementById('validity_type');
    const validUntilContainer = document.getElementById('valid_until_container');
    const validUntilInput = document.getElementById('valid_until');

    let hasLoadedRecipient = false;
    let recipientStatuses = {};
    let fetchAbortController = null;

    function getSelectedRecipientType() {
        const checked = form.querySelector('input[name="recipient_type"]:checked');
        return checked && checked.value === 'user' ? 'user' : 'position';
    }

    function getSelectedRecipient() {
        const type = getSelectedRecipientType();
        const rawVal = type === 'user'
            ? (targetUserSelect ? targetUserSelect.value : '')
            : (targetPosSelect ? targetPosSelect.value : '');
        const id = parseInt(rawVal || '0', 10);
        return { type, id: Number.isFinite(id) && id > 0 ? id : 0 };
    }

    function getStatusLabel(status) {
        if (status === 'soll') {
            return t('irm.status_in_blueprint', {}, 'Im Sollkonzept');
        }
        if (status === 'active') {
            return t('irm.status_already_active', {}, 'Bereits aktiv');
        }
        return t('irm.status_already_pending', {}, 'Bereits beantragt');
    }

    function setHintEl(el, text, isError = false) {
        if (!el) {
            return;
        }
        if (!text) {
            el.textContent = '';
            el.classList.add('is-hidden');
            el.classList.remove('is-block', 'text-danger');
            el.classList.add('text-muted');
            return;
        }
        el.textContent = text;
        el.classList.remove('is-hidden');
        el.classList.add('is-block');
        el.classList.toggle('text-danger', isError);
        el.classList.toggle('text-muted', !isError);
    }

    function showEntitlementDescription(entId) {
        if (!detailBox || !detailDesc) {
            return;
        }
        if (!entId) {
            detailBox.classList.add('is-hidden');
            detailDesc.textContent = '';
            return;
        }

        const entIdNum = parseInt(entId, 10);
        const found = allEntitlements.find((item) => item.id === entIdNum);
        if (found && found.description && found.description.trim().length > 0) {
            detailDesc.textContent = found.description;
            detailBox.classList.remove('is-hidden');
        } else {
            detailBox.classList.add('is-hidden');
            detailDesc.textContent = '';
        }
    }

    function filterEntitlements(ciId, selectedEntId = null) {
        if (!entSelect) {
            return;
        }

        entSelect.innerHTML = '';
        setHintEl(hint, '');
        if (detailBox) {
            detailBox.classList.add('is-hidden');
        }
        if (detailDesc) {
            detailDesc.textContent = '';
        }

        if (!hasLoadedRecipient) {
            entSelect.disabled = true;
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = t(
                'irm.select_recipient_and_app_first',
                {},
                '-- Zuerst Empfänger und Anwendung auswählen --'
            );
            entSelect.appendChild(opt);
            entSelect.value = '';
            return;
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
            setHintEl(
                hint,
                t(
                    'irm.no_entitlements_hint',
                    {},
                    'Für das ausgewählte System wurden noch keine Berechtigungen oder Rollen hinterlegt.'
                )
            );
            return;
        }

        const available = [];
        const assigned = [];
        matches.forEach((ent) => {
            const existingStatus = recipientStatuses[String(ent.id)];
            if (existingStatus) {
                assigned.push({ ent, status: existingStatus });
            } else {
                available.push(ent);
            }
        });

        if (available.length === 0) {
            entSelect.disabled = true;
            const emptyOpt = document.createElement('option');
            emptyOpt.value = '';
            emptyOpt.textContent = t(
                'irm.all_entitlements_assigned_option',
                {},
                '-- Alle Berechtigungen dieser Anwendung bereits vergeben oder beantragt --'
            );
            entSelect.appendChild(emptyOpt);

            const assignedGroup = document.createElement('optgroup');
            assignedGroup.label = t('irm.entitlement_group_assigned', {}, 'Bereits vergeben / beantragt');
            assigned.forEach(({ ent, status }) => {
                const opt = document.createElement('option');
                opt.value = String(ent.id);
                opt.disabled = true;
                opt.textContent = t(
                    'irm.entitlement_option_assigned',
                    { name: ent.name, identifier: ent.identifier, status: getStatusLabel(status) },
                    `${ent.name} (${ent.identifier}) [${getStatusLabel(status)}]`
                );
                assignedGroup.appendChild(opt);
            });
            entSelect.appendChild(assignedGroup);
            entSelect.value = '';

            setHintEl(
                hint,
                t(
                    'irm.all_entitlements_assigned_hint',
                    {},
                    'Für den gewählten Empfänger sind bereits alle Berechtigungen dieser Anwendung vergeben oder laufend beantragt.'
                )
            );
            return;
        }

        entSelect.disabled = false;
        const promptOpt = document.createElement('option');
        promptOpt.value = '';
        promptOpt.textContent = t(
            'irm.select_entitlement_prompt',
            { count: available.length },
            `-- Berechtigung / Rolle auswählen (${available.length} verfügbar) --`
        );
        entSelect.appendChild(promptOpt);

        let hasMatchedSelected = false;
        const buildAvailableOption = (ent) => {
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
            return opt;
        };

        if (assigned.length > 0) {
            const availableGroup = document.createElement('optgroup');
            availableGroup.label = t('irm.entitlement_group_available', {}, 'Verfügbare Berechtigungen');
            available.forEach((ent) => availableGroup.appendChild(buildAvailableOption(ent)));
            entSelect.appendChild(availableGroup);

            const assignedGroup = document.createElement('optgroup');
            assignedGroup.label = t('irm.entitlement_group_assigned', {}, 'Bereits vergeben / beantragt');
            assigned.forEach(({ ent, status }) => {
                const opt = document.createElement('option');
                opt.value = String(ent.id);
                opt.disabled = true;
                opt.textContent = t(
                    'irm.entitlement_option_assigned',
                    { name: ent.name, identifier: ent.identifier, status: getStatusLabel(status) },
                    `${ent.name} (${ent.identifier}) [${getStatusLabel(status)}]`
                );
                if (ent.description) {
                    opt.title = ent.description;
                }
                assignedGroup.appendChild(opt);
            });
            entSelect.appendChild(assignedGroup);
        } else {
            available.forEach((ent) => entSelect.appendChild(buildAvailableOption(ent)));
        }

        if (!hasMatchedSelected) {
            entSelect.value = '';
        } else {
            entSelect.value = String(selectedEntId);
            showEntitlementDescription(selectedEntId);
        }
    }

    function rebuildCiOptions(preferredCiId = null, preferredEntId = null, isFromInitialUrl = false) {
        if (!ciSelect) {
            return;
        }

        ciSelect.innerHTML = '';
        setHintEl(ciHint, '');

        if (allCis.length === 0) {
            ciSelect.disabled = true;
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = t(
                'irm.no_apps_available_option',
                {},
                '-- Keine Anwendungen mit aktiven Berechtigungen vorhanden --'
            );
            ciSelect.appendChild(opt);
            ciSelect.value = '';
            filterEntitlements('');
            return;
        }

        if (!hasLoadedRecipient) {
            ciSelect.disabled = true;
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = t('irm.select_recipient_first', {}, '-- Zuerst einen Empfänger auswählen --');
            ciSelect.appendChild(opt);
            ciSelect.value = '';
            filterEntitlements('');
            return;
        }

        const availableCis = [];
        const coveredCis = [];

        allCis.forEach((ci) => {
            const ciEnts = allEntitlements.filter((ent) => ent.ci_id === ci.id);
            const freeCount = ciEnts.filter((ent) => !recipientStatuses[String(ent.id)]).length;
            if (freeCount > 0) {
                availableCis.push(ci);
            } else {
                coveredCis.push(ci);
            }
        });

        ciSelect.disabled = false;

        const placeholderOpt = document.createElement('option');
        placeholderOpt.value = '';
        placeholderOpt.textContent = availableCis.length > 0
            ? t('irm.select_app', {}, '-- Anwendung auswählen --')
            : t('irm.all_apps_covered_option', {}, '-- Alle Berechtigungen bereits vorhanden oder beantragt --');
        ciSelect.appendChild(placeholderOpt);

        let matchedCiId = '';
        const buildAvailableCiOpt = (ci) => {
            const opt = document.createElement('option');
            opt.value = String(ci.id);
            opt.textContent = `${ci.name} (${ci.ci_number})`;
            if (preferredCiId && Number(preferredCiId) === ci.id) {
                opt.selected = true;
                matchedCiId = String(ci.id);
            }
            return opt;
        };

        const buildCoveredCiOpt = (ci) => {
            const opt = document.createElement('option');
            opt.value = String(ci.id);
            opt.disabled = true;
            opt.textContent = t(
                'irm.app_option_all_covered',
                { name: ci.name, number: ci.ci_number },
                `${ci.name} (${ci.ci_number}) – alle Rechte vorhanden`
            );
            return opt;
        };

        if (coveredCis.length > 0) {
            if (availableCis.length > 0) {
                const availGroup = document.createElement('optgroup');
                availGroup.label = t('irm.app_group_available', {}, 'Verfügbare Anwendungen');
                availableCis.forEach((ci) => availGroup.appendChild(buildAvailableCiOpt(ci)));
                ciSelect.appendChild(availGroup);
            }

            const coveredGroup = document.createElement('optgroup');
            coveredGroup.label = t('irm.app_group_covered', {}, 'Bereits vollständig abgedeckt');
            coveredCis.forEach((ci) => coveredGroup.appendChild(buildCoveredCiOpt(ci)));
            ciSelect.appendChild(coveredGroup);
        } else {
            availableCis.forEach((ci) => ciSelect.appendChild(buildAvailableCiOpt(ci)));
        }

        if (availableCis.length === 0) {
            setHintEl(
                ciHint,
                t(
                    'irm.all_apps_covered_hint',
                    {},
                    'Für den gewählten Empfänger sind bereits alle verfügbaren Berechtigungen sämtlicher Anwendungen vergeben oder beantragt.'
                )
            );
        } else if (
            isFromInitialUrl
            && preferredCiId
            && !matchedCiId
            && coveredCis.some((ci) => ci.id === Number(preferredCiId))
        ) {
            setHintEl(
                ciHint,
                t(
                    'irm.preselected_app_covered_hint',
                    {},
                    'Für die vorausgewählte Anwendung sind bereits alle Berechtigungen vergeben oder beantragt.'
                )
            );
        }

        ciSelect.value = matchedCiId;
        filterEntitlements(matchedCiId, matchedCiId ? preferredEntId : null);
    }

    async function loadRecipientEntitlements() {
        const { type, id } = getSelectedRecipient();

        if (fetchAbortController) {
            fetchAbortController.abort();
            fetchAbortController = null;
        }

        if (!id) {
            hasLoadedRecipient = false;
            recipientStatuses = {};
            setHintEl(recipientStatusHint, '');
            rebuildCiOptions(null, null, false);
            return;
        }

        const currentCiVal = ciSelect && ciSelect.value ? parseInt(ciSelect.value, 10) : 0;
        const currentEntVal = entSelect && entSelect.value ? entSelect.value : null;
        const useInitialUrlCi = !currentCiVal && pendingInitialCiId > 0;
        const preferredCi = currentCiVal || (useInitialUrlCi ? pendingInitialCiId : 0);

        hasLoadedRecipient = false;
        recipientStatuses = {};
        if (ciSelect) {
            ciSelect.disabled = true;
        }
        if (entSelect) {
            entSelect.disabled = true;
        }
        setHintEl(
            recipientStatusHint,
            t('irm.loading_recipient_entitlements', {}, 'Bestehende Berechtigungen werden geprüft…')
        );

        const controller = new AbortController();
        fetchAbortController = controller;
        const url = `${recipientEndpoint}?recipient_type=${encodeURIComponent(type)}&recipient_id=${encodeURIComponent(String(id))}`;

        try {
            const data = await apiRequest(url, { method: 'GET', signal: controller.signal });
            if (controller.signal.aborted) {
                return;
            }
            const latest = getSelectedRecipient();
            if (latest.type !== type || latest.id !== id) {
                return;
            }

            recipientStatuses = data && typeof data.entitlement_statuses === 'object' && data.entitlement_statuses !== null
                ? data.entitlement_statuses
                : {};
            hasLoadedRecipient = true;
            if (useInitialUrlCi) {
                pendingInitialCiId = 0;
            }
            setHintEl(recipientStatusHint, '');
            rebuildCiOptions(preferredCi || null, currentEntVal, useInitialUrlCi);
        } catch (err) {
            if (controller.signal.aborted || (err && err.name === 'AbortError')) {
                return;
            }
            const latest = getSelectedRecipient();
            if (latest.type !== type || latest.id !== id) {
                return;
            }
            // Resilienz-Fallback: Auswahl entsperren, das Backend prüft Duplikate beim Absenden strikt fail-closed.
            recipientStatuses = {};
            hasLoadedRecipient = true;
            if (useInitialUrlCi) {
                pendingInitialCiId = 0;
            }
            setHintEl(
                recipientStatusHint,
                t(
                    'irm.recipient_load_error',
                    {},
                    'Bestehende Berechtigungen konnten nicht geladen werden. Das Backend prüft Duplikate beim Absenden weiterhin automatisch.'
                ),
                true
            );
            rebuildCiOptions(preferredCi || null, currentEntVal, useInitialUrlCi);
        } finally {
            if (fetchAbortController === controller) {
                fetchAbortController = null;
            }
        }
    }

    function toggleRecipientType(type, { triggerLoad = true } = {}) {
        if (!posWrapper || !userWrapper) {
            return;
        }
        if (type === 'user') {
            posWrapper.classList.add('is-hidden');
            userWrapper.classList.remove('is-hidden');
            if (exceptionWrapper) exceptionWrapper.classList.remove('is-hidden');
            if (targetPosSelect) targetPosSelect.required = false;
            if (targetUserSelect) targetUserSelect.required = true;
            if (exceptionTextarea) exceptionTextarea.required = true;
        } else {
            posWrapper.classList.remove('is-hidden');
            userWrapper.classList.add('is-hidden');
            if (exceptionWrapper) exceptionWrapper.classList.add('is-hidden');
            if (targetPosSelect) targetPosSelect.required = true;
            if (targetUserSelect) targetUserSelect.required = false;
            if (exceptionTextarea) exceptionTextarea.required = false;
        }

        if (triggerLoad) {
            loadRecipientEntitlements();
        }
    }

    function toggleValidityDate(type) {
        if (!validUntilContainer) {
            return;
        }
        if (type === 'temporary') {
            validUntilContainer.classList.remove('is-hidden');
            if (validUntilInput) validUntilInput.required = true;
        } else {
            validUntilContainer.classList.add('is-hidden');
            if (validUntilInput) validUntilInput.required = false;
        }
    }

    const selfGrantNotice = document.getElementById('irm-self-grant-notice');
    const selfGrantNoticeText = document.getElementById('irm-self-grant-notice-text');
    const requestSubmitBtn = document.getElementById('irm-request-submit-btn');
    const currentUserId = Number(form.getAttribute('data-current-user-id') || '0');
    const allowSelfGrant = form.getAttribute('data-allow-self-grant') === '1';
    let selfPosIds = new Set();
    let boCiMeta = {};
    try {
        const parsedPos = JSON.parse(form.getAttribute('data-self-position-ids') || '[]');
        if (Array.isArray(parsedPos)) {
            selfPosIds = new Set(parsedPos.map((v) => Number(v)));
        }
        const parsedMeta = JSON.parse(form.getAttribute('data-bo-ci-meta') || '{}');
        if (parsedMeta && typeof parsedMeta === 'object') {
            boCiMeta = parsedMeta;
        }
    } catch {
        // Fallback auf leere Metadaten
    }

    function updateSelfGrantNotice() {
        if (!selfGrantNotice || !selfGrantNoticeText) {
            return;
        }
        const ciId = ciSelect ? String(ciSelect.value || '') : '';
        const meta = ciId !== '' ? boCiMeta[ciId] : null;
        if (!meta) {
            selfGrantNotice.classList.add('is-hidden');
            selfGrantNoticeText.textContent = '';
            if (requestSubmitBtn instanceof HTMLButtonElement) {
                requestSubmitBtn.disabled = false;
            }
            return;
        }

        const rType = getSelectedRecipientType();
        let isSelfTarget = false;
        if (rType === 'user' && targetUserSelect) {
            isSelfTarget = Number(targetUserSelect.value || '0') === currentUserId;
        } else if (rType === 'position' && targetPosSelect) {
            isSelfTarget = selfPosIds.has(Number(targetPosSelect.value || '0'));
        }

        if (!isSelfTarget) {
            selfGrantNotice.classList.add('is-hidden');
            selfGrantNoticeText.textContent = '';
            if (requestSubmitBtn instanceof HTMLButtonElement) {
                requestSubmitBtn.disabled = false;
            }
            return;
        }

        let blocked = false;
        let msg = '';
        if (!allowSelfGrant) {
            blocked = true;
            msg = t('irm.self_grant_disabled_notice');
        } else if (!meta.am_configured) {
            blocked = true;
            msg = t('irm.self_grant_no_am_notice');
        } else if (!meta.am_distinct) {
            blocked = true;
            msg = t('irm.self_grant_same_am_notice');
        } else {
            msg = t('irm.self_grant_manual_ticket_notice');
        }

        selfGrantNoticeText.textContent = msg;
        selfGrantNotice.classList.remove('is-hidden');
        if (requestSubmitBtn instanceof HTMLButtonElement) {
            requestSubmitBtn.disabled = blocked;
        }
    }

    if (ciSelect) {
        ciSelect.addEventListener('change', () => {
            filterEntitlements(ciSelect.value);
            updateSelfGrantNotice();
        });
    }

    if (entSelect) {
        entSelect.addEventListener('change', () => {
            showEntitlementDescription(entSelect.value);
        });
    }

    if (targetPosSelect) {
        targetPosSelect.addEventListener('change', () => {
            if (getSelectedRecipientType() === 'position') {
                loadRecipientEntitlements();
            }
            updateSelfGrantNotice();
        });
    }

    if (targetUserSelect) {
        targetUserSelect.addEventListener('change', () => {
            if (getSelectedRecipientType() === 'user') {
                loadRecipientEntitlements();
            }
            updateSelfGrantNotice();
        });
    }

    form.querySelectorAll('input[name="recipient_type"]').forEach((radio) => {
        radio.addEventListener('change', () => {
            if (radio.checked) {
                toggleRecipientType(radio.value);
                updateSelfGrantNotice();
            }
        });
    });

    if (validitySelect) {
        validitySelect.addEventListener('change', () => {
            toggleValidityDate(validitySelect.value);
        });
        toggleValidityDate(validitySelect.value);
    }

    toggleRecipientType(getSelectedRecipientType(), { triggerLoad: true });
    updateSelfGrantNotice();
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
        const needsSnapshot = type === 'soll_ist' || type === 'combined';
        if (needsSnapshot) {
            snapGroup.classList.remove('is-hidden');
            snapSelect.required = true;
        } else {
            snapGroup.classList.add('is-hidden');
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
            const willOpen = panel.classList.contains('is-hidden');
            panel.classList.toggle('is-hidden');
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
            if (!row.classList.contains('is-hidden')) {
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
            emptyRow.classList.toggle('is-hidden', visibleCount > 0);
        }
    }

    function applyFilter() {
        const selectedCiId = filterSelect instanceof HTMLSelectElement ? filterSelect.value : '';
        rows.forEach((row) => {
            const rowCiId = row.getAttribute('data-ci-id') || '';
            const matches = selectedCiId === '' || rowCiId === selectedCiId;
            row.classList.toggle('is-hidden', !matches);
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

    const internalConnectorCiId = root.getAttribute('data-internal-connector-ci-id') || '';

    function toggleConnectorGroup(selectEl) {
        const val = selectEl.value;
        const isWebhook = val === 'webhook';
        const isInternal = val === 'internal_serviceanker';

        const targetGroupId = selectEl.getAttribute('data-irm-prov-type-select');
        const group = targetGroupId ? document.getElementById(targetGroupId) : null;
        if (group) {
            group.classList.toggle('is-hidden', !isWebhook);
        }

        const textGroupId = selectEl.getAttribute('data-irm-text-target-group');
        const textGroup = textGroupId ? document.getElementById(textGroupId) : null;
        if (textGroup) {
            textGroup.classList.toggle('is-hidden', isInternal);
        }

        const internalGroupId = selectEl.getAttribute('data-irm-internal-target-group');
        const internalGroup = internalGroupId ? document.getElementById(internalGroupId) : null;
        if (internalGroup) {
            internalGroup.classList.toggle('is-hidden', !isInternal);
            const internalSelect = internalGroup.querySelector('select');
            if (internalSelect instanceof HTMLSelectElement) {
                internalSelect.required = isInternal;
            }
        }

        const ciSelectId = selectEl.getAttribute('data-irm-ci-select');
        if (isInternal && ciSelectId && internalConnectorCiId !== '') {
            const ciSelect = document.getElementById(ciSelectId);
            if (ciSelect instanceof HTMLSelectElement && ciSelect.value === '') {
                ciSelect.value = internalConnectorCiId;
            }
        }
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
            setVal('edit_ent_internal_serviceanker_target', data.provisioning_target);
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
            headerGroup.classList.toggle('is-hidden', !needsHeader);
        }
        if (headerInput instanceof HTMLInputElement) {
            headerInput.required = needsHeader;
        }
        if (secretGroup) {
            secretGroup.classList.toggle('is-hidden', !needsSecret);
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

    // System-Admin-Modal für den integrierten ServiceAnker-Konnektor (F-124)
    const internalModal = document.getElementById('modal-irm-internal-connector');
    const internalForm = document.getElementById('irm-internal-connector-form');
    const internalCiSelect = document.getElementById('internal_conn_ci_id');
    const internalActiveCb = document.getElementById('internal_conn_is_active');

    if (internalModal && internalForm) {
        const syncInternalActiveState = () => {
            if (!(internalCiSelect instanceof HTMLSelectElement) || !(internalActiveCb instanceof HTMLInputElement)) {
                return;
            }
            const hasCi = internalCiSelect.value !== '';
            internalActiveCb.disabled = !hasCi;
            if (!hasCi) {
                internalActiveCb.checked = false;
            }
        };

        if (internalCiSelect instanceof HTMLSelectElement) {
            internalCiSelect.addEventListener('change', syncInternalActiveState);
        }

        root.querySelectorAll('[data-irm-internal-connector-edit]').forEach((btn) => {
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

                internalForm.setAttribute('action', '/irm/entitlements/connectors/' + String(data.id));
                const nameEl = document.getElementById('internal_conn_name');
                if (nameEl instanceof HTMLInputElement) {
                    nameEl.value = data.name ?? '';
                }
                if (internalCiSelect instanceof HTMLSelectElement) {
                    internalCiSelect.value = data.ci_id ?? '';
                }
                if (internalActiveCb instanceof HTMLInputElement) {
                    internalActiveCb.checked = !!data.is_active;
                }
                syncInternalActiveState();
                openModalOverlay(internalModal);
            });
        });
    }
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
                        leaverHint.classList.remove('is-hidden');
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
                        leaverHint.classList.remove('is-hidden');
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
                        leaverHint.classList.remove('is-hidden');
                    }
                } else {
                    leaverDeactivateCb.disabled = false;
                    if (leaverHint) {
                        leaverHint.textContent = '';
                        leaverHint.classList.add('is-hidden');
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
                            detailLeaverHint.classList.remove('is-hidden');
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
                            detailLeaverHint.classList.remove('is-hidden');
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
                            detailLeaverHint.classList.remove('is-hidden');
                        }
                    } else {
                        detailLeaverDeactivateCb.disabled = false;
                        detailLeaverDeactivateCb.checked = true;
                        if (detailLeaverHint) {
                            detailLeaverHint.textContent = '';
                            detailLeaverHint.classList.add('is-hidden');
                        }
                    }
                }
                openModalOverlay(leaverModal);
            });
        });
    }
}

function initIrmScheduleModals() {
    function bindScheduleForm(form) {
        const intervalSelect = form.querySelector('[data-schedule-interval]');
        const typeSelect = form.querySelector('[data-schedule-type]');
        const dueInput = form.querySelector('[data-schedule-due]');
        const activeGroups = Array.from(form.querySelectorAll('[data-schedule-active-field]'));
        const sollIstGroup = form.querySelector('[data-schedule-soll-ist-only]');
        const reasonLabel = form.querySelector('[data-schedule-reason-label]');
        const reasonInput = form.querySelector('[data-schedule-reason-input]');

        function getSuggestedMap() {
            try {
                return JSON.parse(form.getAttribute('data-suggested-by-interval') || '{}');
            } catch {
                return {};
            }
        }

        function syncFormState(autoPrefillDue = false) {
            const intervalVal = intervalSelect ? intervalSelect.value : 'none';
            const isScheduled = intervalVal !== 'none';
            const typeVal = typeSelect ? typeSelect.value : 'soll_soll';

            activeGroups.forEach((group) => {
                group.classList.toggle('is-hidden', !isScheduled);
            });

            if (sollIstGroup) {
                const requiresSnapshot = typeVal === 'soll_ist' || typeVal === 'combined';
                sollIstGroup.classList.toggle('is-hidden', !(isScheduled && requiresSnapshot));
            }

            if (dueInput instanceof HTMLInputElement) {
                dueInput.required = isScheduled;
                if (isScheduled && autoPrefillDue && (!dueInput.value || dueInput.dataset.autoPrefilled === '1')) {
                    const suggestedMap = getSuggestedMap();
                    if (suggestedMap && typeof suggestedMap[intervalVal] === 'string' && suggestedMap[intervalVal] !== '') {
                        dueInput.value = suggestedMap[intervalVal];
                        dueInput.dataset.autoPrefilled = '1';
                    }
                }
                if (!isScheduled) {
                    dueInput.dataset.autoPrefilled = '0';
                }
            }

            const originalInterval = form.getAttribute('data-original-interval') || 'none';
            const originalDue = form.getAttribute('data-original-due') || '';
            const wasScheduled = originalInterval !== 'none';
            const isDeactivating = wasScheduled && !isScheduled;
            const currentDue = dueInput instanceof HTMLInputElement ? dueInput.value : '';
            const isPostponing = wasScheduled
                && isScheduled
                && originalDue !== ''
                && currentDue !== ''
                && currentDue > originalDue;

            if (reasonInput instanceof HTMLTextAreaElement || reasonInput instanceof HTMLInputElement) {
                reasonInput.required = isDeactivating || isPostponing;
            }
            if (reasonLabel) {
                if (isDeactivating) {
                    reasonLabel.textContent = t(
                        'irm.schedule_reason_required_deactivate',
                        {},
                        'Begründung (Pflicht beim Deaktivieren eines aktiven Turnus) *'
                    );
                } else if (isPostponing) {
                    reasonLabel.textContent = t(
                        'irm.schedule_reason_required_postpone',
                        {},
                        'Begründung (Pflicht beim Verschieben des Stichtags nach hinten) *'
                    );
                } else {
                    reasonLabel.textContent = t(
                        'irm.schedule_reason_optional',
                        {},
                        'Änderungsbegründung (optional)'
                    );
                }
            }
        }

        if (intervalSelect) {
            intervalSelect.addEventListener('change', () => syncFormState(true));
        }
        if (typeSelect) {
            typeSelect.addEventListener('change', () => syncFormState(false));
        }
        if (dueInput) {
            dueInput.addEventListener('change', () => {
                dueInput.dataset.autoPrefilled = '0';
                syncFormState(false);
            });
            dueInput.addEventListener('input', () => {
                dueInput.dataset.autoPrefilled = '0';
                syncFormState(false);
            });
        }

        form._syncScheduleState = syncFormState;
        syncFormState(false);
    }

    document.querySelectorAll('form[data-irm-schedule-form]').forEach((form) => {
        bindScheduleForm(form);
    });

    const editModal = document.getElementById('modal-irm-schedule-edit');
    if (!editModal) {
        return;
    }

    const editForm = editModal.querySelector('form[data-irm-schedule-form]');
    const ciLabelEl = document.getElementById('irm-schedule-modal-ci-label');
    const intervalEl = document.getElementById('sched_edit_interval');
    const typeEl = document.getElementById('sched_edit_type');
    const dueEl = document.getElementById('sched_edit_next_due');
    const deadlineEl = document.getElementById('sched_edit_deadline_days');
    const reviewerEl = document.getElementById('sched_edit_reviewer');
    const autoSnapEl = document.getElementById('sched_edit_auto_snapshot');
    const reasonEl = document.getElementById('sched_edit_reason');

    document.addEventListener('click', (event) => {
        const trigger = event.target instanceof Element ? event.target.closest('[data-irm-schedule-edit]') : null;
        if (!trigger || !(editForm instanceof HTMLFormElement)) {
            return;
        }

        let payload = null;
        try {
            payload = JSON.parse(trigger.getAttribute('data-payload') || 'null');
        } catch {
            payload = null;
        }
        if (!payload || !payload.ci_id) {
            return;
        }

        editForm.action = `/irm/certification/schedules/${encodeURIComponent(String(payload.ci_id))}`;
        editForm.setAttribute('data-original-interval', String(payload.interval_type || 'none'));
        editForm.setAttribute('data-original-due', String(payload.next_due_date || ''));
        editForm.setAttribute('data-suggested-by-interval', JSON.stringify(payload.suggested_by_interval || {}));

        if (ciLabelEl) {
            ciLabelEl.textContent = `${String(payload.ci_name || '')} (${String(payload.ci_number || '')})`;
        }
        if (intervalEl instanceof HTMLSelectElement) {
            intervalEl.value = String(payload.interval_type || 'none');
        }
        if (typeEl instanceof HTMLSelectElement) {
            typeEl.value = String(payload.campaign_type || 'soll_soll');
        }
        if (dueEl instanceof HTMLInputElement) {
            dueEl.value = String(payload.next_due_date || '');
            dueEl.dataset.autoPrefilled = '0';
        }
        if (deadlineEl instanceof HTMLInputElement) {
            deadlineEl.value = payload.deadline_days_override !== '' && payload.deadline_days_override !== null
                ? String(payload.deadline_days_override)
                : '';
        }
        if (reviewerEl instanceof HTMLSelectElement) {
            reviewerEl.value = payload.default_reviewer_id !== '' && payload.default_reviewer_id !== null
                ? String(payload.default_reviewer_id)
                : '';
        }
        if (autoSnapEl instanceof HTMLInputElement) {
            autoSnapEl.checked = Boolean(payload.auto_start_on_fresh_snapshot);
        }
        if (reasonEl instanceof HTMLTextAreaElement) {
            reasonEl.value = '';
        }

        if (typeof editForm._syncScheduleState === 'function') {
            editForm._syncScheduleState(false);
        }

        openModalOverlay(editModal);
    });
}

function initIrmSollCaptureModals() {
    const form = document.querySelector('[data-irm-capture-soll-form]');
    if (!form) {
        return;
    }

    const posGroup = form.querySelector('[data-capture-position-group]');
    const userGroup = form.querySelector('[data-capture-user-group]');
    const validUntilGroup = form.querySelector('[data-capture-valid-until-group]');
    const posSelect = form.querySelector('[data-capture-position-select]');
    const userSelect = form.querySelector('[data-capture-user-select]');
    const provisionSelect = form.querySelector('[data-capture-provision-select]');
    const selfNotice = document.getElementById('capture-soll-self-notice');
    const selfNoticeText = document.getElementById('capture-soll-self-notice-text');
    const submitBtn = form.querySelector('[data-capture-submit-btn]');

    const currentUserId = Number(form.getAttribute('data-current-user-id') || '0');
    const allowSelfGrant = form.getAttribute('data-allow-self-grant') === '1';
    const amConfigured = form.getAttribute('data-am-configured') === '1';
    const amDistinct = form.getAttribute('data-am-distinct') === '1';
    const initiallyDisabled = submitBtn instanceof HTMLButtonElement && submitBtn.hasAttribute('disabled');

    let selfPosIds = new Set();
    try {
        const parsed = JSON.parse(form.getAttribute('data-self-position-ids') || '[]');
        if (Array.isArray(parsed)) {
            selfPosIds = new Set(parsed.map((v) => Number(v)));
        }
    } catch {
        // Fallback
    }

    function updateSelfCaptureNotice() {
        if (!selfNotice || !selfNoticeText) {
            return;
        }
        const checked = form.querySelector('input[name="recipient_type"]:checked');
        const isUser = checked instanceof HTMLInputElement && checked.value === 'user';
        let isSelf = false;
        if (isUser && userSelect instanceof HTMLSelectElement) {
            isSelf = currentUserId > 0 && Number(userSelect.value || '0') === currentUserId;
        } else if (!isUser && posSelect instanceof HTMLSelectElement) {
            isSelf = selfPosIds.has(Number(posSelect.value || '0'));
        }

        if (!isSelf) {
            selfNotice.classList.add('is-hidden');
            selfNoticeText.textContent = '';
            if (submitBtn instanceof HTMLButtonElement && !initiallyDisabled) {
                submitBtn.disabled = false;
            }
            return;
        }

        const mode = provisionSelect instanceof HTMLSelectElement ? provisionSelect.value : 'document_only';
        let blocked = false;
        let msg = '';
        if (mode === 'document_only') {
            msg = t('irm.soll_self_capture_doc_notice');
        } else if (!allowSelfGrant) {
            blocked = true;
            msg = t('irm.soll_self_capture_provision_disabled_notice');
        } else if (!amConfigured) {
            blocked = true;
            msg = t('irm.self_grant_no_am_notice');
        } else if (!amDistinct) {
            blocked = true;
            msg = t('irm.self_grant_same_am_notice');
        } else {
            msg = t('irm.soll_self_capture_provision_manual_notice');
        }

        selfNoticeText.textContent = msg;
        selfNotice.classList.remove('is-hidden');
        if (submitBtn instanceof HTMLButtonElement && !initiallyDisabled) {
            submitBtn.disabled = blocked;
        }
    }

    function syncRecipientMode() {
        const checked = form.querySelector('input[name="recipient_type"]:checked');
        const isUser = checked instanceof HTMLInputElement && checked.value === 'user';
        if (posGroup) {
            posGroup.classList.toggle('is-hidden', isUser);
        }
        if (userGroup) {
            userGroup.classList.toggle('is-hidden', !isUser);
        }
        if (validUntilGroup) {
            validUntilGroup.classList.toggle('is-hidden', !isUser);
        }
        if (posSelect instanceof HTMLSelectElement) {
            posSelect.required = !isUser;
        }
        if (userSelect instanceof HTMLSelectElement) {
            userSelect.required = isUser;
        }
        updateSelfCaptureNotice();
    }

    form.querySelectorAll('input[name="recipient_type"]').forEach((radio) => {
        radio.addEventListener('change', syncRecipientMode);
    });
    if (posSelect instanceof HTMLSelectElement) {
        posSelect.addEventListener('change', updateSelfCaptureNotice);
    }
    if (userSelect instanceof HTMLSelectElement) {
        userSelect.addEventListener('change', updateSelfCaptureNotice);
    }
    if (provisionSelect instanceof HTMLSelectElement) {
        provisionSelect.addEventListener('change', updateSelfCaptureNotice);
    }
    syncRecipientMode();
}

function initAccessControlForms() {
    function bindAccessControlForm(form) {
        const selectEl = form.querySelector('[data-ac-status-select]');
        const reasonGroup = form.querySelector('[data-ac-reason-group]');
        const reasonLabel = form.querySelector('[data-ac-reason-label]');
        const reasonInput = form.querySelector('[data-ac-reason-input]');

        function syncAcState() {
            const original = form.getAttribute('data-original-ac-status') || 'unknown';
            const current = selectEl instanceof HTMLSelectElement ? selectEl.value : original;
            const requiresReason = original === 'yes' && current === 'no';

            if (reasonGroup) {
                const alwaysVisible = reasonGroup.getAttribute('data-ac-reason-always') === '1';
                if (!alwaysVisible) {
                    reasonGroup.classList.toggle('is-hidden', !requiresReason);
                }
            }
            if (reasonInput instanceof HTMLTextAreaElement || reasonInput instanceof HTMLInputElement) {
                reasonInput.required = requiresReason;
            }
            if (reasonLabel) {
                reasonLabel.textContent = requiresReason
                    ? t('irm.access_control_reason_required', {}, 'Begründung (Pflicht bei Wechsel von „Ja“ auf „Nein“) *')
                    : t('irm.access_control_reason_optional', {}, 'Begründung (optional)');
            }
        }

        if (selectEl) {
            selectEl.addEventListener('change', syncAcState);
        }
        form._syncAcState = syncAcState;
        syncAcState();
    }

    document.querySelectorAll('form[data-access-control-form]').forEach((form) => {
        bindAccessControlForm(form);
    });

    const acModal = document.getElementById('modal-irm-access-control');
    if (!acModal) {
        return;
    }

    const acForm = acModal.querySelector('form[data-access-control-form]');
    const ciLabelEl = document.getElementById('irm-ac-modal-ci-label');
    const statusEl = document.getElementById('irm_ac_status_select');
    const reasonEl = document.getElementById('irm_ac_reason_input');

    document.addEventListener('click', (event) => {
        const trigger = event.target instanceof Element ? event.target.closest('[data-irm-ac-classify]') : null;
        if (!trigger || !(acForm instanceof HTMLFormElement)) {
            return;
        }

        let payload = null;
        try {
            payload = JSON.parse(trigger.getAttribute('data-payload') || 'null');
        } catch {
            payload = null;
        }
        if (!payload || !payload.ci_id) {
            return;
        }

        const origStatus = String(payload.access_control_status || 'unknown');
        acForm.action = `/cmdb/${encodeURIComponent(String(payload.ci_id))}/access-control`;
        acForm.setAttribute('data-original-ac-status', origStatus);

        if (ciLabelEl) {
            ciLabelEl.textContent = `${String(payload.ci_name || '')} (${String(payload.ci_number || '')})`;
        }
        if (statusEl instanceof HTMLSelectElement) {
            statusEl.value = origStatus;
        }
        if (reasonEl instanceof HTMLTextAreaElement) {
            reasonEl.value = '';
        }
        if (typeof acForm._syncAcState === 'function') {
            acForm._syncAcState();
        }
        openModalOverlay(acModal);
    });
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
    initIrmScheduleModals();
    initIrmSollCaptureModals();
    initAccessControlForms();
}
