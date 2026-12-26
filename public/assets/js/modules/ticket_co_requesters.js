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
    const pickers = document.querySelectorAll('[data-co-requester-picker="true"]');
    pickers.forEach((picker) => {
        if (picker.dataset.coReqInit === '1') {
            return;
        }
        picker.dataset.coReqInit = '1';

        const select = picker.querySelector('[data-co-requester-select]');
        const addBtn = picker.querySelector('[data-co-requester-add]');
        const chipsWrap = picker.querySelector('[data-co-requester-chips]');
        const maxCount = parseInt(picker.getAttribute('data-max-co-requesters') || '20', 10) || 20;
        const currentUserId = parseInt(picker.getAttribute('data-current-user-id') || '0', 10) || 0;
        const isStaff = picker.getAttribute('data-is-staff') === '1';

        const form = picker.closest('form');
        const onBehalfSelect = form ? form.querySelector('select[name="on_behalf_of_user_id"]') : null;
        const serviceCenterSelect = form ? form.querySelector('select[name="service_center_id"]') : null;
        const sectionWrap = picker.closest('[data-co-requester-section]') || picker;
        const restrictedHint = form ? form.querySelector('[data-co-requester-restricted-hint]') : null;

        /** @type {Map<number, string>} */
        const selectedUsers = new Map();

        function getEffectivePrimaryId() {
            if (onBehalfSelect instanceof HTMLSelectElement) {
                const v = parseInt(onBehalfSelect.value || '0', 10);
                if (v > 0) {
                    return v;
                }
            }
            return currentUserId;
        }

        function renderChips() {
            if (!(chipsWrap instanceof HTMLElement)) {
                return;
            }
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
            chipsWrap.classList.toggle('d-none', selectedUsers.size === 0);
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
                }
            });
        }

        // Für Endanwender: Bei Auswahl eines vertraulichen/restriktiven Service-Centers Felder sperren & leeren
        function syncCenterRestriction() {
            if (isStaff || !(serviceCenterSelect instanceof HTMLSelectElement)) {
                return;
            }
            const selectedOpt = serviceCenterSelect.options[serviceCenterSelect.selectedIndex];
            const allowed = !selectedOpt || selectedOpt.getAttribute('data-allow-co-requesters') !== '0';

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
                sectionWrap.classList.add('is-disabled');
                if (restrictedHint instanceof HTMLElement) {
                    restrictedHint.classList.remove('d-none');
                }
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
                sectionWrap.classList.remove('is-disabled');
                if (restrictedHint instanceof HTMLElement) {
                    restrictedHint.classList.add('d-none');
                }
            }
        }

        if (serviceCenterSelect instanceof HTMLSelectElement && !isStaff) {
            serviceCenterSelect.addEventListener('change', syncCenterRestriction);
            syncCenterRestriction();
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
        warningBox.classList.toggle('d-none', !restricts);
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
