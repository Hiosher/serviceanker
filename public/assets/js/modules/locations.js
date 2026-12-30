/**
 * ES6-Modul für die hierarchische Standortverwaltung (`/locations`) sowie
 * die einklappbaren Detail-Karten auf `/cmdb/{id}` (F-126).
 */
import { t } from './i18n.js';

const ALLOWED_PARENT_TYPES = {
    site: [],
    building: ['site'],
    floor: ['building'],
    room: ['floor', 'building', 'site'],
};

function openOverlay(overlay) {
    if (!(overlay instanceof HTMLElement)) return;
    overlay.style.display = overlay.getAttribute('data-modal-display') || 'flex';
}

function initLocationAdmin() {
    const root = document.getElementById('locations-root');
    if (!root) return;

    const modal = document.getElementById('modal-location-form');
    const form = document.getElementById('location-crud-form');
    if (!modal || !form) return;

    const titleEl = modal.querySelector('[data-loc-modal-title="true"]');
    const typeSelect = document.getElementById('loc_type');
    const parentGroup = document.getElementById('loc-parent-group');
    const parentSelect = document.getElementById('loc_parent_id');
    const nameInput = document.getElementById('loc_name');
    const codeInput = document.getElementById('loc_code');
    const descInput = document.getElementById('loc_description');
    const sortInput = document.getElementById('loc_sort_order');
    const activeSelect = document.getElementById('loc_is_active');

    let currentEditId = '';

    function syncParentOptions(selectedParentId) {
        if (!(typeSelect instanceof HTMLSelectElement) || !(parentSelect instanceof HTMLSelectElement)) {
            return;
        }
        const selectedType = typeSelect.value;
        const allowed = ALLOWED_PARENT_TYPES[selectedType] || [];
        const isSite = selectedType === 'site';

        if (parentGroup) {
            parentGroup.classList.toggle('is-hidden', isSite);
        }
        parentSelect.required = !isSite;

        let selectedStillValid = false;
        for (let i = 0; i < parentSelect.options.length; i += 1) {
            const opt = parentSelect.options[i];
            if (!opt.value) {
                opt.hidden = !isSite;
                opt.disabled = !isSite;
                continue;
            }
            const nodeType = opt.getAttribute('data-loc-node-type') || '';
            const isSelf = currentEditId !== '' && opt.value === String(currentEditId);
            const ok = !isSite && !isSelf && allowed.includes(nodeType);
            opt.hidden = !ok;
            opt.disabled = !ok;
            if (ok && selectedParentId && opt.value === String(selectedParentId)) {
                selectedStillValid = true;
            }
        }

        if (isSite) {
            parentSelect.value = '';
        } else if (selectedStillValid) {
            parentSelect.value = String(selectedParentId);
        } else {
            let fallbackVal = '';
            for (let i = 0; i < parentSelect.options.length; i += 1) {
                const opt = parentSelect.options[i];
                if (opt.value && !opt.hidden && !opt.disabled) {
                    fallbackVal = opt.value;
                    break;
                }
            }
            parentSelect.value = fallbackVal;
        }
    }

    if (typeSelect instanceof HTMLSelectElement) {
        typeSelect.addEventListener('change', () => {
            syncParentOptions(parentSelect instanceof HTMLSelectElement ? parentSelect.value : '');
        });
    }

    // Event-Delegation auf #locations-root erhält Klick-Handler auch nach AJAX-Paginierung im Vollbildmodus (F-121)
    root.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;

        const createBtn = event.target.closest('[data-location-create="true"]');
        if (createBtn) {
            currentEditId = '';
            form.action = '/locations';
            if (titleEl) {
                titleEl.textContent = t('locations.modal.create_title', {}, 'Neuen Standort anlegen');
            }
            const defaultType = createBtn.getAttribute('data-default-type') || 'site';
            const parentId = createBtn.getAttribute('data-parent-id') || '';

            if (typeSelect instanceof HTMLSelectElement) typeSelect.value = defaultType;
            if (nameInput instanceof HTMLInputElement) nameInput.value = '';
            if (codeInput instanceof HTMLInputElement) codeInput.value = '';
            if (descInput instanceof HTMLInputElement) descInput.value = '';
            if (sortInput instanceof HTMLInputElement) sortInput.value = '100';
            if (activeSelect instanceof HTMLSelectElement) activeSelect.value = '1';

            syncParentOptions(parentId);
            openOverlay(modal);
            if (nameInput instanceof HTMLInputElement) nameInput.focus();
            return;
        }

        const editBtn = event.target.closest('[data-location-edit="true"]');
        if (editBtn) {
            const locId = editBtn.getAttribute('data-loc-id') || '';
            currentEditId = locId;
            form.action = `/locations/${encodeURIComponent(locId)}`;
            if (titleEl) {
                titleEl.textContent = t('locations.modal.edit_title', {}, 'Standort bearbeiten');
            }
            const locType = editBtn.getAttribute('data-loc-type') || 'site';
            const parentId = editBtn.getAttribute('data-loc-parent-id') || '';

            if (typeSelect instanceof HTMLSelectElement) typeSelect.value = locType;
            if (nameInput instanceof HTMLInputElement) nameInput.value = editBtn.getAttribute('data-loc-name') || '';
            if (codeInput instanceof HTMLInputElement) codeInput.value = editBtn.getAttribute('data-loc-code') || '';
            if (descInput instanceof HTMLInputElement) descInput.value = editBtn.getAttribute('data-loc-description') || '';
            if (sortInput instanceof HTMLInputElement) sortInput.value = editBtn.getAttribute('data-loc-sort-order') || '100';
            if (activeSelect instanceof HTMLSelectElement) {
                activeSelect.value = editBtn.getAttribute('data-loc-is-active') === '0' ? '0' : '1';
            }

            syncParentOptions(parentId);
            openOverlay(modal);
            if (nameInput instanceof HTMLInputElement) nameInput.focus();
        }
    });
}

function initCmdbCollapsibleDetailCards() {
    const container = document.querySelector('[data-cmdb-detail-cards="true"]');
    if (!container) return;

    const cards = Array.from(container.querySelectorAll('details.card-collapsible'));
    const toggleBtn = document.querySelector('[data-cmdb-toggle-all-cards="true"]');

    // URL-Anker (z. B. #ci-recent-tickets oder #ci-personal-assignment) klappt Zielkarte automatisch auf
    const hash = window.location.hash ? window.location.hash.slice(1) : '';
    if (hash) {
        const target = document.getElementById(hash);
        if (target instanceof HTMLDetailsElement) {
            target.open = true;
        }
    }

    if (toggleBtn && cards.length > 0) {
        const syncToggleLabel = () => {
            const allOpen = cards.every((el) => el.open);
            toggleBtn.setAttribute('data-state', allOpen ? 'open' : 'closed');
            const labelSpan = toggleBtn.querySelector('[data-toggle-label="true"]');
            if (labelSpan) {
                labelSpan.textContent = allOpen
                    ? toggleBtn.getAttribute('data-label-collapse') || ''
                    : toggleBtn.getAttribute('data-label-expand') || '';
            }
        };

        toggleBtn.addEventListener('click', () => {
            const shouldOpen = !cards.every((el) => el.open);
            cards.forEach((el) => {
                el.open = shouldOpen;
            });
            syncToggleLabel();
        });

        cards.forEach((el) => el.addEventListener('toggle', syncToggleLabel));
        syncToggleLabel();
    }
}

export function initLocationsAndCmdbDetails() {
    initLocationAdmin();
    initCmdbCollapsibleDetailCards();
}
