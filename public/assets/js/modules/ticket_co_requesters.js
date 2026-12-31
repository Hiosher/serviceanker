import { t } from './i18n.js';
import { toast } from './modal.js';

/**
 * Interaktive Steuerung für zusätzliche Melder (Mitmelder / Co-Requester),
 * „Im Auftrag melden“, E-Mail-CC-Vorbefüllung und vertrauliche Transfer-Warnung (F-114).
 */
export function initTicketCoRequesters() {
    initCreateFormCoRequesterPickers();
    initEmailComposerCoRequesterCc();
    initTransferConfidentialCoRequesterWarning();
}

function initCreateFormCoRequesterPickers() {
    const sections = document.querySelectorAll('[data-co-requester-section="true"]');
    sections.forEach((sectionWrap) => {
        if (sectionWrap.dataset.coReqSectionInit === '1') {
            return;
        }
        sectionWrap.dataset.coReqSectionInit = '1';

        const picker = sectionWrap.querySelector('[data-co-requester-picker="true"]');
        const select = picker ? picker.querySelector('[data-co-requester-select]') : null;
        const addBtn = picker ? picker.querySelector('[data-co-requester-add]') : null;
        const chipsWrap = picker ? picker.querySelector('[data-co-requester-chips]') : null;
        const maxCount = picker ? (parseInt(picker.getAttribute('data-max-co-requesters') || '20', 10) || 20) : 20;
        const currentUserId = picker ? (parseInt(picker.getAttribute('data-current-user-id') || '0', 10) || 0) : 0;
        const isStaff = sectionWrap.getAttribute('data-is-staff') === '1'
            || (picker ? picker.getAttribute('data-is-staff') === '1' : false);

        const form = sectionWrap.closest('form');
        const onBehalfSelect = sectionWrap.querySelector('select[name="on_behalf_of_user_id"]')
            || (form ? form.querySelector('select[name="on_behalf_of_user_id"]') : null);
        const serviceCenterSelect = form ? form.querySelector('select[name="service_center_id"]') : null;
        const controlsWrap = sectionWrap.querySelector('[data-co-requester-controls="true"]') || sectionWrap;
        const restrictedHint = sectionWrap.querySelector('[data-co-requester-restricted-hint]')
            || (form ? form.querySelector('[data-co-requester-restricted-hint]') : null);
        const countBadge = sectionWrap.querySelector('[data-co-requester-count-badge="true"]');
        const primaryCard = sectionWrap.querySelector('[data-primary-requester-card="true"]');
        const primaryNameEl = primaryCard ? primaryCard.querySelector('[data-primary-requester-name="true"]') : null;
        const primaryMetaEl = primaryCard ? primaryCard.querySelector('[data-primary-requester-meta="true"]') : null;

        /** @type {Map<number, string>} */
        const selectedUsers = new Map();

        function getOnBehalfId() {
            if (onBehalfSelect instanceof HTMLSelectElement && !onBehalfSelect.disabled) {
                const v = parseInt(onBehalfSelect.value || '0', 10);
                if (v > 0) {
                    return v;
                }
            }
            return 0;
        }

        function getEffectivePrimaryId() {
            const onBehalfId = getOnBehalfId();
            return onBehalfId > 0 ? onBehalfId : currentUserId;
        }

        function syncPrimaryRequesterCard() {
            if (!(primaryCard instanceof HTMLElement) || !(primaryNameEl instanceof HTMLElement)) {
                return;
            }
            let displayName = primaryCard.getAttribute('data-self-name') || '';
            let displayDept = primaryCard.getAttribute('data-self-department') || '';
            let displayEmail = primaryCard.getAttribute('data-self-email') || '';

            if (onBehalfSelect instanceof HTMLSelectElement && !onBehalfSelect.disabled && onBehalfSelect.value !== '') {
                const opt = onBehalfSelect.options[onBehalfSelect.selectedIndex];
                if (opt) {
                    displayName = opt.getAttribute('data-user-name') || (opt.textContent || '').trim() || displayName;
                    displayDept = opt.getAttribute('data-user-department') || '';
                    displayEmail = opt.getAttribute('data-user-email') || '';
                }
            }

            primaryNameEl.textContent = displayName;
            if (primaryMetaEl instanceof HTMLElement) {
                const parts = [displayDept, displayEmail].filter((v) => v && v.trim() !== '');
                primaryMetaEl.textContent = parts.join(' \u00b7 ');
                primaryMetaEl.classList.toggle('is-hidden', parts.length === 0);
            }
        }

        function syncCountBadge() {
            if (!(countBadge instanceof HTMLElement)) {
                return;
            }
            const autoSelfCoReq = !isStaff && getOnBehalfId() > 0 ? 1 : 0;
            const total = 1 + selectedUsers.size + autoSelfCoReq;
            countBadge.textContent = String(total);
            countBadge.classList.toggle('badge-info', total > 1);
            countBadge.classList.toggle('badge-neutral', total <= 1);
        }

        function renderChips() {
            if (chipsWrap instanceof HTMLElement) {
                chipsWrap.innerHTML = '';
                selectedUsers.forEach((label, uid) => {
                    const chip = document.createElement('span');
                    chip.className = 'co-requester-chip';

                    const textSpan = document.createElement('span');
                    textSpan.textContent = label;
                    chip.appendChild(textSpan);

                    const hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = 'co_requester_user_ids[]';
                    hidden.value = String(uid);
                    chip.appendChild(hidden);

                    const removeBtn = document.createElement('button');
                    removeBtn.type = 'button';
                    removeBtn.className = 'co-requester-chip-remove';
                    removeBtn.setAttribute('aria-label', t('co_requesters.remove_chip_aria', { name: label }));
                    removeBtn.textContent = '\u00d7';
                    removeBtn.addEventListener('click', () => {
                        selectedUsers.delete(uid);
                        renderChips();
                    });
                    chip.appendChild(removeBtn);

                    chipsWrap.appendChild(chip);
                });
                chipsWrap.classList.toggle('is-hidden', selectedUsers.size === 0);
            }
            syncCountBadge();
        }

        function addSelectedUser() {
            if (!(select instanceof HTMLSelectElement)) {
                return;
            }
            const uid = parseInt(select.value || '0', 10);
            if (uid <= 0) {
                return;
            }
            const opt = select.options[select.selectedIndex];
            const label = opt ? (opt.textContent || '').trim() : `#${uid}`;

            if (uid === getEffectivePrimaryId()) {
                toast(t('co_requesters.is_primary_selected'), 'warning');
                select.value = '';
                return;
            }
            if (selectedUsers.has(uid)) {
                toast(t('co_requesters.already_selected'), 'info');
                select.value = '';
                return;
            }
            if (selectedUsers.size >= maxCount) {
                toast(t('co_requesters.max_limit_reached', { max: maxCount }), 'warning');
                select.value = '';
                return;
            }

            selectedUsers.set(uid, label);
            renderChips();
            select.value = '';
            select.dispatchEvent(new Event('change', { bubbles: false }));
        }

        if (addBtn instanceof HTMLButtonElement) {
            addBtn.addEventListener('click', addSelectedUser);
        }

        if (select instanceof HTMLSelectElement) {
            select.addEventListener('change', () => {
                if (select.value !== '') {
                    addSelectedUser();
                }
            });
        }

        if (onBehalfSelect instanceof HTMLSelectElement) {
            onBehalfSelect.addEventListener('change', () => {
                const newPrimary = getEffectivePrimaryId();
                if (selectedUsers.has(newPrimary)) {
                    selectedUsers.delete(newPrimary);
                    renderChips();
                } else {
                    syncCountBadge();
                }
                syncPrimaryRequesterCard();
            });
        }

        // Für Endanwender: Bei Auswahl oder Auto-Routing auf ein vertrauliches/restriktives Service-Center Felder sperren & leeren
        function applyCenterRestriction(allowed) {
            if (isStaff) {
                return;
            }
            if (!allowed) {
                if (onBehalfSelect instanceof HTMLSelectElement) {
                    onBehalfSelect.value = '';
                    onBehalfSelect.disabled = true;
                }
                if (select instanceof HTMLSelectElement) {
                    select.value = '';
                    select.disabled = true;
                }
                if (addBtn instanceof HTMLButtonElement) {
                    addBtn.disabled = true;
                }
                if (selectedUsers.size > 0) {
                    selectedUsers.clear();
                    renderChips();
                }
                controlsWrap.classList.add('is-disabled');
                if (restrictedHint instanceof HTMLElement) {
                    restrictedHint.classList.remove('is-hidden');
                }
                if (sectionWrap instanceof HTMLDetailsElement) {
                    sectionWrap.open = false;
                }
                syncPrimaryRequesterCard();
                syncCountBadge();
            } else {
                if (onBehalfSelect instanceof HTMLSelectElement) {
                    onBehalfSelect.disabled = false;
                }
                if (select instanceof HTMLSelectElement) {
                    select.disabled = false;
                }
                if (addBtn instanceof HTMLButtonElement) {
                    addBtn.disabled = false;
                }
                controlsWrap.classList.remove('is-disabled');
                if (restrictedHint instanceof HTMLElement) {
                    restrictedHint.classList.add('is-hidden');
                }
                syncPrimaryRequesterCard();
                syncCountBadge();
            }
        }

        function syncCenterRestriction() {
            if (isStaff || !(serviceCenterSelect instanceof HTMLSelectElement)) {
                return;
            }
            const selectedOpt = serviceCenterSelect.options[serviceCenterSelect.selectedIndex];
            const allowed = !selectedOpt || selectedOpt.getAttribute('data-allow-co-requesters') !== '0';
            applyCenterRestriction(allowed);
        }

        const isManagedByIncidentRouting = form instanceof HTMLFormElement
            && form.getAttribute('data-ticket-create-form') === 'incident';

        if (form instanceof HTMLFormElement && !isStaff) {
            form.addEventListener('service-center:effective-change', (event) => {
                const detail = event instanceof CustomEvent ? event.detail : null;
                if (detail && typeof detail.allowed === 'boolean') {
                    applyCenterRestriction(detail.allowed);
                }
            });
        }

        if (!isStaff && isManagedByIncidentRouting) {
            if (typeof form.dataset.effectiveCoReqAllowed === 'string') {
                applyCenterRestriction(form.dataset.effectiveCoReqAllowed !== '0');
            } else {
                syncPrimaryRequesterCard();
                syncCountBadge();
            }
        } else if (serviceCenterSelect instanceof HTMLSelectElement && !isStaff) {
            serviceCenterSelect.addEventListener('change', syncCenterRestriction);
            syncCenterRestriction();
        } else {
            syncPrimaryRequesterCard();
            syncCountBadge();
        }
    });
}

function initEmailComposerCoRequesterCc() {
    const ccInput = document.getElementById('email-cc');
    if (!(ccInput instanceof HTMLInputElement)) {
        return;
    }
    const defaultCc = (ccInput.getAttribute('data-default-co-requester-cc') || '').trim();
    if (defaultCc === '') {
        return;
    }

    const radios = document.querySelectorAll('input[name="recipient_type"]');
    radios.forEach((radio) => {
        if (!(radio instanceof HTMLInputElement)) {
            return;
        }
        radio.addEventListener('change', () => {
            if (!radio.checked) {
                return;
            }
            // Beim Wechsel zu externem Dritten vorausgefüllte Mitmelder-CCs leeren (Schutz vor unbeabsichtigtem CC-Leak)
            if (radio.value === 'third_party') {
                if (ccInput.value.trim() === defaultCc) {
                    ccInput.value = '';
                }
            } else if (radio.value === 'requester') {
                if (ccInput.value.trim() === '') {
                    ccInput.value = defaultCc;
                }
            }
        });
    });
}

function initTransferConfidentialCoRequesterWarning() {
    const warningBox = document.getElementById('transfer-co-requester-warning');
    const targetSelect = document.getElementById('target_service_center_id');
    if (!(warningBox instanceof HTMLElement) || !(targetSelect instanceof HTMLSelectElement)) {
        return;
    }

    const coCount = parseInt(warningBox.getAttribute('data-co-requester-count') || '0', 10) || 0;
    if (coCount <= 0) {
        return;
    }

    const actionRadios = warningBox.querySelectorAll('input[name="co_requester_transfer_action"]');

    function syncWarning() {
        const opt = targetSelect.options[targetSelect.selectedIndex];
        const restricts = Boolean(opt && opt.getAttribute('data-restricts-co-requesters') === '1');
        warningBox.classList.toggle('is-hidden', !restricts);
        actionRadios.forEach((r) => {
            if (r instanceof HTMLInputElement) {
                r.disabled = !restricts;
                r.required = restricts;
            }
        });
    }

    targetSelect.addEventListener('change', syncWarning);
    syncWarning();
}
