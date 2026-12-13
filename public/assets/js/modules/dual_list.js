/**
 * Wiederverwendbare zweispaltige Dual-List / Transfer-Komponente (Vanilla ES6, zero dependencies, F-080).
 *
 * Skalierbare Personenauswahl für große Datenbestände (50–500+ Benutzer):
 * - Links „Verfügbar“ mit Volltextsuche, Rollen-Filter und „Alle sichtbaren hinzufügen“
 * - Rechts „Zugewiesen (N)“ mit eigener Suche, Rolle/E-Mail, direktem Entfernen und „Alle entfernen“
 * - Synchronisiert versteckte <input type="hidden">-Felder für regulären Form-Submit
 */
import { t } from './i18n.js';

const PLUS_ICON_SVG =
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="icon" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>';

const REMOVE_ICON_SVG =
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="icon" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>';

export class DualListPicker {
    /**
     * @param {HTMLElement} container
     * @param {{
     *   inputName: string,
     *   items: Array<{id: number, name: string, email?: string, role?: string, roleKey?: string}>,
     *   selectedIds?: Array<number>,
     *   getExtraBadges?: (item: {id: number, name: string, email?: string, role?: string, roleKey?: string}) => Array<{text: string, variant?: string}>,
     *   onChange?: (selectedIds: Array<number>) => void,
     * }} options
     */
    constructor(container, options) {
        this.container = container;
        this.inputName = options.inputName || 'user_ids[]';
        this.items = Array.isArray(options.items)
            ? options.items.map((item) => ({
                  id: Number(item.id),
                  name: String(item.name || ''),
                  email: String(item.email || ''),
                  role: String(item.role || ''),
                  roleKey: String(item.roleKey || ''),
                  searchHaystack: `${item.name || ''} ${item.email || ''} ${item.role || ''}`.toLowerCase(),
              }))
            : [];
        this.selectedSet = new Set((options.selectedIds || []).map((id) => Number(id)).filter((id) => id > 0));
        this.getExtraBadges = typeof options.getExtraBadges === 'function' ? options.getExtraBadges : null;
        this.onChange = typeof options.onChange === 'function' ? options.onChange : null;

        this.availableQuery = '';
        this.availableRole = '';
        this.assignedQuery = '';

        this.buildDom();
        this.render();
    }

    buildDom() {
        this.container.innerHTML = '';
        this.container.classList.add('dl-picker');

        // Versteckte Inputs für Formular-Submit
        this.hiddenWrap = document.createElement('div');
        this.hiddenWrap.className = 'dl-hidden-inputs';
        this.container.appendChild(this.hiddenWrap);

        const grid = document.createElement('div');
        grid.className = 'dl-grid';

        // ---- Linke Spalte: Verfügbar ----
        const availPane = document.createElement('div');
        availPane.className = 'dl-pane';

        const availHead = document.createElement('div');
        availHead.className = 'dl-pane-header';

        const availTitleWrap = document.createElement('div');
        availTitleWrap.className = 'dl-pane-title';
        const availLabel = document.createElement('span');
        availLabel.textContent = t('dual_list.available_title', {}, 'Verfügbar');
        this.availCountBadge = document.createElement('span');
        this.availCountBadge.className = 'badge badge-neutral';
        this.availCountBadge.textContent = '0';
        availTitleWrap.appendChild(availLabel);
        availTitleWrap.appendChild(this.availCountBadge);

        this.btnAddAllVisible = document.createElement('button');
        this.btnAddAllVisible.type = 'button';
        this.btnAddAllVisible.className = 'btn btn-link btn-xs dl-bulk-btn';
        this.btnAddAllVisible.textContent = t('dual_list.add_all_visible', {}, 'Alle sichtbaren hinzufügen');
        this.btnAddAllVisible.addEventListener('click', () => this.addAllVisible());

        availHead.appendChild(availTitleWrap);
        availHead.appendChild(this.btnAddAllVisible);
        availPane.appendChild(availHead);

        const availControls = document.createElement('div');
        availControls.className = 'dl-controls';

        this.availSearchInput = document.createElement('input');
        this.availSearchInput.type = 'search';
        this.availSearchInput.className = 'form-control form-control-sm dl-search-input';
        this.availSearchInput.placeholder = t('dual_list.search_available_ph', {}, 'Name oder E-Mail suchen…');
        this.availSearchInput.setAttribute('aria-label', t('dual_list.search_available_ph', {}, 'Name oder E-Mail suchen…'));
        this.availSearchInput.addEventListener('input', () => {
            this.availableQuery = this.availSearchInput.value.trim().toLowerCase();
            this.renderAvailable();
        });

        this.roleSelect = document.createElement('select');
        this.roleSelect.className = 'form-control form-control-sm dl-role-select';
        this.roleSelect.dataset.noSearch = 'true';
        this.roleSelect.setAttribute('aria-label', t('dual_list.filter_role_aria', {}, 'Nach Rolle filtern'));

        const allOpt = document.createElement('option');
        allOpt.value = '';
        allOpt.textContent = t('dual_list.all_roles', {}, 'Alle Rollen');
        this.roleSelect.appendChild(allOpt);

        const seenRoles = new Map();
        this.items.forEach((item) => {
            if (item.roleKey && !seenRoles.has(item.roleKey)) {
                seenRoles.set(item.roleKey, item.role || item.roleKey);
            }
        });
        Array.from(seenRoles.entries())
            .sort((a, b) => a[1].localeCompare(b[1]))
            .forEach(([key, label]) => {
                const opt = document.createElement('option');
                opt.value = key;
                opt.textContent = label;
                this.roleSelect.appendChild(opt);
            });

        this.roleSelect.addEventListener('change', () => {
            this.availableRole = this.roleSelect.value;
            this.renderAvailable();
        });

        availControls.appendChild(this.availSearchInput);
        if (seenRoles.size > 1) {
            availControls.appendChild(this.roleSelect);
        }
        availPane.appendChild(availControls);

        this.availListEl = document.createElement('div');
        this.availListEl.className = 'dl-list';
        this.availListEl.setAttribute('role', 'list');
        availPane.appendChild(this.availListEl);

        // ---- Rechte Spalte: Zugewiesen ----
        const assignedPane = document.createElement('div');
        assignedPane.className = 'dl-pane dl-pane-assigned';

        const assignedHead = document.createElement('div');
        assignedHead.className = 'dl-pane-header';

        const assignedTitleWrap = document.createElement('div');
        assignedTitleWrap.className = 'dl-pane-title';
        const assignedLabel = document.createElement('span');
        assignedLabel.textContent = t('dual_list.assigned_title', {}, 'Zugewiesen');
        this.assignedCountBadge = document.createElement('span');
        this.assignedCountBadge.className = 'badge badge-info';
        this.assignedCountBadge.textContent = '0';
        assignedTitleWrap.appendChild(assignedLabel);
        assignedTitleWrap.appendChild(this.assignedCountBadge);

        this.btnRemoveAll = document.createElement('button');
        this.btnRemoveAll.type = 'button';
        this.btnRemoveAll.className = 'btn btn-link btn-xs text-danger dl-bulk-btn';
        this.btnRemoveAll.textContent = t('dual_list.remove_all', {}, 'Alle entfernen');
        this.btnRemoveAll.addEventListener('click', () => this.removeAllAssigned());

        assignedHead.appendChild(assignedTitleWrap);
        assignedHead.appendChild(this.btnRemoveAll);
        assignedPane.appendChild(assignedHead);

        const assignedControls = document.createElement('div');
        assignedControls.className = 'dl-controls';

        this.assignedSearchInput = document.createElement('input');
        this.assignedSearchInput.type = 'search';
        this.assignedSearchInput.className = 'form-control form-control-sm dl-search-input';
        this.assignedSearchInput.placeholder = t('dual_list.search_assigned_ph', {}, 'Zugewiesene filtern…');
        this.assignedSearchInput.setAttribute('aria-label', t('dual_list.search_assigned_ph', {}, 'Zugewiesene filtern…'));
        this.assignedSearchInput.addEventListener('input', () => {
            this.assignedQuery = this.assignedSearchInput.value.trim().toLowerCase();
            this.renderAssigned();
        });

        assignedControls.appendChild(this.assignedSearchInput);
        assignedPane.appendChild(assignedControls);

        this.assignedListEl = document.createElement('div');
        this.assignedListEl.className = 'dl-list';
        this.assignedListEl.setAttribute('role', 'list');
        assignedPane.appendChild(this.assignedListEl);

        grid.appendChild(availPane);
        grid.appendChild(assignedPane);
        this.container.appendChild(grid);
    }

    /**
     * @param {Array<number>} ids
     */
    setSelectedIds(ids) {
        this.selectedSet = new Set((ids || []).map((id) => Number(id)).filter((id) => id > 0));
        this.availableQuery = '';
        this.availableRole = '';
        this.assignedQuery = '';
        if (this.availSearchInput) this.availSearchInput.value = '';
        if (this.roleSelect) this.roleSelect.value = '';
        if (this.assignedSearchInput) this.assignedSearchInput.value = '';
        this.render();
    }

    /**
     * @param {((item: Object) => Array<{text: string, variant?: string}>)|null} provider
     */
    setExtraBadgesProvider(provider) {
        this.getExtraBadges = typeof provider === 'function' ? provider : null;
        this.renderAvailable();
        this.renderAssigned();
    }

    /**
     * @returns {Array<number>}
     */
    getSelectedIds() {
        return Array.from(this.selectedSet).sort((a, b) => a - b);
    }

    getFilteredAvailableItems() {
        return this.items.filter((item) => {
            if (this.selectedSet.has(item.id)) {
                return false;
            }
            if (this.availableRole !== '' && item.roleKey !== this.availableRole) {
                return false;
            }
            if (this.availableQuery !== '' && !item.searchHaystack.includes(this.availableQuery)) {
                return false;
            }
            return true;
        });
    }

    getFilteredAssignedItems() {
        return this.items.filter((item) => {
            if (!this.selectedSet.has(item.id)) {
                return false;
            }
            if (this.assignedQuery !== '' && !item.searchHaystack.includes(this.assignedQuery)) {
                return false;
            }
            return true;
        });
    }

    addItem(id) {
        if (this.selectedSet.has(id)) {
            return;
        }
        this.selectedSet.add(id);
        this.render();
        this.notifyChange();
    }

    removeItem(id) {
        if (!this.selectedSet.has(id)) {
            return;
        }
        this.selectedSet.delete(id);
        this.render();
        this.notifyChange();
    }

    addAllVisible() {
        const visible = this.getFilteredAvailableItems();
        if (visible.length === 0) {
            return;
        }
        visible.forEach((item) => this.selectedSet.add(item.id));
        this.render();
        this.notifyChange();
    }

    removeAllAssigned() {
        if (this.selectedSet.size === 0) {
            return;
        }
        if (this.assignedQuery !== '') {
            const visible = this.getFilteredAssignedItems();
            visible.forEach((item) => this.selectedSet.delete(item.id));
        } else {
            this.selectedSet.clear();
        }
        this.render();
        this.notifyChange();
    }

    notifyChange() {
        if (this.onChange) {
            this.onChange(this.getSelectedIds());
        }
    }

    syncHiddenInputs() {
        this.hiddenWrap.innerHTML = '';
        const frag = document.createDocumentFragment();
        this.getSelectedIds().forEach((id) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = this.inputName;
            input.value = String(id);
            frag.appendChild(input);
        });
        this.hiddenWrap.appendChild(frag);
    }

    render() {
        this.syncHiddenInputs();
        this.renderAvailable();
        this.renderAssigned();
    }

    renderAvailable() {
        const totalAvailable = this.items.length - this.selectedSet.size;
        const filtered = this.getFilteredAvailableItems();

        this.availCountBadge.textContent =
            filtered.length !== totalAvailable ? `${filtered.length} / ${totalAvailable}` : String(totalAvailable);
        this.btnAddAllVisible.disabled = filtered.length === 0;

        this.availListEl.innerHTML = '';
        if (filtered.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'dl-empty';
            empty.textContent =
                totalAvailable === 0
                    ? t('dual_list.empty_available', {}, 'Alle Personen sind bereits zugewiesen.')
                    : t('dual_list.empty_filter', {}, 'Keine passenden Personen gefunden.');
            this.availListEl.appendChild(empty);
            return;
        }

        const frag = document.createDocumentFragment();
        filtered.forEach((item) => {
            frag.appendChild(this.createRow(item, 'add'));
        });
        this.availListEl.appendChild(frag);
    }

    renderAssigned() {
        const totalAssigned = this.selectedSet.size;
        const filtered = this.getFilteredAssignedItems();

        this.assignedCountBadge.textContent =
            filtered.length !== totalAssigned ? `${filtered.length} / ${totalAssigned}` : String(totalAssigned);
        this.btnRemoveAll.disabled = filtered.length === 0;
        this.btnRemoveAll.textContent =
            this.assignedQuery !== ''
                ? t('dual_list.remove_visible', {}, 'Sichtbare entfernen')
                : t('dual_list.remove_all', {}, 'Alle entfernen');

        this.assignedListEl.innerHTML = '';
        if (filtered.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'dl-empty';
            empty.textContent =
                totalAssigned === 0
                    ? t('dual_list.empty_assigned', {}, 'Noch keine Personen zugewiesen.')
                    : t('dual_list.empty_filter', {}, 'Keine passenden Personen gefunden.');
            this.assignedListEl.appendChild(empty);
            return;
        }

        const frag = document.createDocumentFragment();
        filtered.forEach((item) => {
            frag.appendChild(this.createRow(item, 'remove'));
        });
        this.assignedListEl.appendChild(frag);
    }

    createRow(item, mode) {
        const row = document.createElement('div');
        row.className = 'dl-item';
        row.setAttribute('role', 'listitem');

        const info = document.createElement('div');
        info.className = 'dl-item-info';

        const nameLine = document.createElement('div');
        nameLine.className = 'dl-item-name-line';

        const nameEl = document.createElement('strong');
        nameEl.className = 'dl-item-name';
        nameEl.textContent = item.name;
        nameLine.appendChild(nameEl);

        if (item.role) {
            const roleBadge = document.createElement('span');
            roleBadge.className = 'badge badge-neutral dl-item-role';
            roleBadge.textContent = item.role;
            nameLine.appendChild(roleBadge);
        }

        if (this.getExtraBadges) {
            const extraBadges = this.getExtraBadges(item) || [];
            extraBadges.forEach((badgeDef) => {
                const badgeEl = document.createElement('span');
                const variant = badgeDef.variant || 'info';
                badgeEl.className = `badge badge-${variant} dl-item-extra-badge`;
                badgeEl.textContent = badgeDef.text;
                nameLine.appendChild(badgeEl);
            });
        }

        info.appendChild(nameLine);

        if (item.email) {
            const emailEl = document.createElement('div');
            emailEl.className = 'dl-item-email text-muted';
            emailEl.textContent = item.email;
            info.appendChild(emailEl);
        }

        const actionBtn = document.createElement('button');
        actionBtn.type = 'button';
        actionBtn.className =
            mode === 'add'
                ? 'btn btn-outline btn-xs dl-item-action dl-item-action-add'
                : 'btn btn-outline btn-xs text-danger dl-item-action dl-item-action-remove';
        actionBtn.innerHTML = mode === 'add' ? PLUS_ICON_SVG : REMOVE_ICON_SVG;

        const ariaLabel =
            mode === 'add'
                ? t('dual_list.add_aria', { name: item.name }, `${item.name} hinzufügen`)
                : t('dual_list.remove_aria', { name: item.name }, `${item.name} entfernen`);
        actionBtn.setAttribute('aria-label', ariaLabel);
        actionBtn.title = ariaLabel;

        const onTrigger = (e) => {
            e.preventDefault();
            e.stopPropagation();
            if (mode === 'add') {
                this.addItem(item.id);
            } else {
                this.removeItem(item.id);
            }
        };

        actionBtn.addEventListener('click', onTrigger);
        row.addEventListener('click', onTrigger);

        row.appendChild(info);
        row.appendChild(actionBtn);
        return row;
    }
}
