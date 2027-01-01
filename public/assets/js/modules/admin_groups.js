/**
 * Eigenständiges Admin-Modul für Benutzerdefinierte Gruppen (/admin/groups, F-132).
 * Nutzt DualListPicker für skalierbare Mitgliederpflege sowie Live-Tabellenfilterung.
 */
import { t } from './i18n.js';
import { DualListPicker } from './dual_list.js';

function showModal(modalEl, focusEl = null) {
    if (!(modalEl instanceof HTMLElement)) {
        return;
    }
    modalEl.style.display = 'flex';
    if (focusEl instanceof HTMLElement) {
        requestAnimationFrame(() => focusEl.focus());
    }
}

function hideModal(modalEl) {
    if (modalEl instanceof HTMLElement) {
        modalEl.style.display = 'none';
    }
}

export function initAdminCustomGroups() {
    const root = document.querySelector('[data-admin-custom-groups="true"]');
    if (!(root instanceof HTMLElement) || root.dataset.groupsInitialized === 'true') {
        return;
    }
    root.dataset.groupsInitialized = 'true';

    let state = {
        users: [],
        customGroups: [],
    };
    try {
        const raw = root.getAttribute('data-groups-state') || '{}';
        const parsed = JSON.parse(raw);
        if (parsed && typeof parsed === 'object') {
            state = { ...state, ...parsed };
        }
    } catch {
        // Fallback auf leeren State
    }

    const usersById = new Map();
    (state.users || []).forEach((u) => {
        usersById.set(Number(u.id), u);
    });

    const groupsById = new Map();
    (state.customGroups || []).forEach((g) => {
        groupsById.set(Number(g.id), g);
    });

    // 1. Live-Suche in der Tabelle
    const filterInput = document.getElementById('custom-groups-filter-input');
    const rows = root.querySelectorAll('tr[data-custom-group-row]');
    const noMatchRow = document.getElementById('custom-groups-no-match-row');
    if (filterInput instanceof HTMLInputElement && rows.length > 0) {
        filterInput.addEventListener('input', () => {
            const q = filterInput.value.trim().toLowerCase();
            let visible = 0;
            rows.forEach((row) => {
                const hay = (row.getAttribute('data-custom-group-row') || '').toLowerCase();
                const match = q === '' || hay.includes(q);
                row.classList.toggle('is-hidden', !match);
                if (match) {
                    visible++;
                }
            });
            if (noMatchRow) {
                noMatchRow.classList.toggle('is-hidden', visible > 0);
            }
            const tableCard = root.querySelector('[data-table-fullscreen-card="true"]');
            if (tableCard) {
                tableCard.dispatchEvent(new CustomEvent('serviceanker:table-updated', { bubbles: true }));
            }
        });
    }

    // 2. Modal für Erstellen / Bearbeiten
    const modal = document.getElementById('modal-custom-group');
    const form = document.getElementById('form-custom-group');
    const titleEl = document.getElementById('custom-group-modal-title');
    const nameInput = document.getElementById('cg_name');
    const slugInput = document.getElementById('cg_slug');
    const descInput = document.getElementById('cg_desc');
    const activeInput = document.getElementById('cg_is_active');
    const dualListEl = document.getElementById('custom-group-members-dual-list');
    const submitBtn = document.getElementById('custom-group-submit-btn');

    function mountMemberPicker(selectedIds) {
        if (!(dualListEl instanceof HTMLElement)) {
            return;
        }
        const normalizedSelected = (Array.isArray(selectedIds) ? selectedIds : [])
            .map((id) => Number(id))
            .filter((id) => id > 0);
        const selectedSet = new Set(normalizedSelected);

        // DualListPicker erwartet { id, name, email, role, roleKey }; inaktive Benutzer nur für ihre bestehende Gruppe einblenden
        const pickerItems = (state.users || []).filter(
            (u) => !u.isInactive || selectedSet.has(Number(u.id))
        );

        new DualListPicker(dualListEl, {
            inputName: 'member_user_ids[]',
            items: pickerItems,
            selectedIds: normalizedSelected,
            getExtraBadges: (item) => {
                const user = usersById.get(Number(item.id));
                if (user && user.isInactive && user.inactiveBadge) {
                    return [{ text: String(user.inactiveBadge), variant: 'warning' }];
                }
                return [];
            },
        });
    }

    function openCreateModal() {
        if (!(modal instanceof HTMLElement) || !(form instanceof HTMLFormElement)) {
            return;
        }
        form.action = '/admin/groups';
        form.reset();
        if (titleEl) {
            titleEl.textContent = t('admin_routing.sc_group_create_title');
        }
        if (submitBtn) {
            submitBtn.textContent = t('admin_routing.sc_group_create_submit');
        }
        if (nameInput instanceof HTMLInputElement) nameInput.value = '';
        if (slugInput instanceof HTMLInputElement) slugInput.value = '';
        if (descInput instanceof HTMLTextAreaElement) descInput.value = '';
        if (activeInput instanceof HTMLInputElement) activeInput.checked = true;
        mountMemberPicker([]);
        showModal(modal, nameInput);
    }

    function openEditModal(groupId) {
        const group = groupsById.get(Number(groupId));
        if (!group || !(modal instanceof HTMLElement) || !(form instanceof HTMLFormElement)) {
            return;
        }
        form.action = `/admin/groups/${encodeURIComponent(String(group.id))}`;
        if (titleEl) {
            titleEl.textContent = t('admin_routing.sc_group_edit_title', { name: group.name });
        }
        if (submitBtn) {
            submitBtn.textContent = t('admin_routing.sc_group_save_submit');
        }
        if (nameInput instanceof HTMLInputElement) nameInput.value = group.name || '';
        if (slugInput instanceof HTMLInputElement) slugInput.value = group.slug || '';
        if (descInput instanceof HTMLTextAreaElement) descInput.value = group.description || '';
        if (activeInput instanceof HTMLInputElement) activeInput.checked = group.isActive !== false;
        mountMemberPicker(group.memberUserIds || []);
        showModal(modal, nameInput);
    }

    root.querySelectorAll('[data-group-create]').forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            openCreateModal();
        });
    });

    root.querySelectorAll('[data-group-edit]').forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            const gid = btn.getAttribute('data-group-edit');
            if (gid) {
                openEditModal(gid);
            }
        });
    });

    if (modal instanceof HTMLElement) {
        modal.querySelectorAll('[data-modal-close="modal-custom-group"]').forEach((btn) => {
            btn.addEventListener('click', () => hideModal(modal));
        });
        modal.addEventListener('click', (e) => {
            if (e.target === modal) {
                hideModal(modal);
            }
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && modal.style.display === 'flex') {
                hideModal(modal);
            }
        });
    }
}
