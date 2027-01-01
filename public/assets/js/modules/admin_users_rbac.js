/**
 * ServiceAnker: Admin-Modul für Benutzerverwaltung, RBAC-Berechtigungen,
 * 4-Augen-Prinzip (Dual Control) und OIDC Single Sign-On (Teilpaket 6A).
 */
import { t } from './i18n.js';
import { DualListPicker } from './dual_list.js';

const PERM_STORAGE_KEY = 'serviceanker_roles_perm_modules_state';
const DC_STORAGE_KEY = 'serviceanker_dual_control_modules_state';

function initUserDeactivateModal() {
    const overlay = document.getElementById('deactivateDialog');
    const form = document.getElementById('deactivateForm');
    const nameEl = document.getElementById('deactivateUserName');

    if (!overlay || !form || !nameEl) {
        return;
    }

    let lastTrigger = null;

    function openModal(userId, userName, triggerEl) {
        lastTrigger = triggerEl || null;
        form.action = '/admin/users/' + encodeURIComponent(userId) + '/toggle-active';
        nameEl.textContent = t('admin_rbac.confirm_deactivate_user', { name: userName });
        overlay.classList.add('is-open');

        const cancelBtn = overlay.querySelector('[data-deactivate-close]');
        if (cancelBtn instanceof HTMLElement) {
            cancelBtn.focus();
        }
    }

    function closeModal() {
        if (!overlay.classList.contains('is-open')) {
            return;
        }
        overlay.classList.remove('is-open');
        if (lastTrigger && typeof lastTrigger.focus === 'function') {
            lastTrigger.focus();
        }
        lastTrigger = null;
    }

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-deactivate-user-id]');
        if (trigger) {
            event.preventDefault();
            const userId = trigger.getAttribute('data-deactivate-user-id') || '';
            const userName = trigger.getAttribute('data-deactivate-user-name') || '';
            if (userId) {
                openModal(userId, userName, trigger);
            }
            return;
        }

        const closeBtn = event.target.closest('[data-deactivate-close]');
        if (closeBtn) {
            event.preventDefault();
            closeModal();
            return;
        }

        if (event.target === overlay) {
            closeModal();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && overlay.classList.contains('is-open')) {
            event.preventDefault();
            closeModal();
        }
    });
}

function saveDetailsState(storageKey, selector, skipSave) {
    if (skipSave) {
        return;
    }
    try {
        const state = {};
        document.querySelectorAll(selector).forEach((detailsEl) => {
            const mod = detailsEl.getAttribute('data-module');
            if (mod) {
                state[mod] = detailsEl.open;
            }
        });
        localStorage.setItem(storageKey, JSON.stringify(state));
    } catch {
        // Storage-Fehler ignorieren
    }
}

function restoreDetailsState(storageKey, selector) {
    try {
        const raw = localStorage.getItem(storageKey);
        if (!raw) {
            return;
        }
        const state = JSON.parse(raw);
        if (state && typeof state === 'object') {
            document.querySelectorAll(selector).forEach((detailsEl) => {
                const mod = detailsEl.getAttribute('data-module');
                if (mod && Object.prototype.hasOwnProperty.call(state, mod)) {
                    detailsEl.open = Boolean(state[mod]);
                }
            });
        }
    } catch {
        // Storage-Fehler ignorieren
    }
}

function setupCollapsibleMatrix({ formEl, storageKey, searchInputId, clearBtnId, statusFilterId = null }) {
    const moduleSelector = 'details.adm-rbac-module-card';
    let isFiltering = false;

    restoreDetailsState(storageKey, moduleSelector);

    formEl.querySelectorAll(moduleSelector).forEach((detailsEl) => {
        detailsEl.addEventListener('toggle', () => {
            saveDetailsState(storageKey, moduleSelector, isFiltering);
        });
    });

    const btnExpandAll = formEl.querySelector('#btn-expand-all');
    if (btnExpandAll) {
        btnExpandAll.addEventListener('click', () => {
            formEl.querySelectorAll(moduleSelector).forEach((detailsEl) => {
                detailsEl.open = true;
            });
            saveDetailsState(storageKey, moduleSelector, isFiltering);
        });
    }

    const btnCollapseAll = formEl.querySelector('#btn-collapse-all');
    if (btnCollapseAll) {
        btnCollapseAll.addEventListener('click', () => {
            formEl.querySelectorAll(moduleSelector).forEach((detailsEl) => {
                detailsEl.open = false;
            });
            saveDetailsState(storageKey, moduleSelector, isFiltering);
        });
    }

    const searchInput = document.getElementById(searchInputId);
    const clearBtn = document.getElementById(clearBtnId);
    const statusFilter = statusFilterId ? document.getElementById(statusFilterId) : null;

    function applyFilter() {
        const q = (searchInput ? searchInput.value : '').trim().toLowerCase();
        const statusVal = statusFilter ? statusFilter.value : 'all';
        isFiltering = q !== '' || statusVal !== 'all';

        if (clearBtn) {
            clearBtn.classList.toggle('is-hidden', !isFiltering);
        }

        formEl.querySelectorAll(moduleSelector).forEach((modEl) => {
            const items = modEl.querySelectorAll('.adm-rbac-perm-item');
            let hasMatch = false;

            items.forEach((item) => {
                const slug = (item.querySelector('.adm-rbac-perm-slug')?.textContent || '').toLowerCase();
                const desc = (item.querySelector('.adm-rbac-perm-desc')?.textContent || '').toLowerCase();
                const matchesText = q === '' || slug.includes(q) || desc.includes(q);

                let matchesStatus = true;
                if (statusVal !== 'all') {
                    const cb = item.querySelector('.adm-rbac-perm-check');
                    const isLocked = item.querySelector('input[data-perm-locked]') !== null;
                    const isActive = isLocked || (cb instanceof HTMLInputElement && cb.checked);
                    if (statusVal === 'active') {
                        matchesStatus = isActive;
                    } else if (statusVal === 'inactive') {
                        matchesStatus = !isActive;
                    } else if (statusVal === 'dual_control') {
                        matchesStatus = item.getAttribute('data-perm-dc') === '1';
                    } else if (statusVal === 'pending') {
                        matchesStatus = item.getAttribute('data-perm-pending') === '1';
                    }
                }

                const matches = matchesText && matchesStatus;
                item.classList.toggle('is-hidden', !matches);
                if (matches) {
                    hasMatch = true;
                }
            });

            if (isFiltering) {
                modEl.classList.toggle('is-hidden', !hasMatch);
                if (hasMatch) {
                    modEl.open = true;
                }
            } else {
                modEl.classList.remove('is-hidden');
            }
        });

        if (!isFiltering) {
            restoreDetailsState(storageKey, moduleSelector);
        }
    }

    if (searchInput) {
        searchInput.addEventListener('input', applyFilter);
    }

    if (statusFilter) {
        statusFilter.addEventListener('change', applyFilter);
    }

    if (clearBtn) {
        clearBtn.addEventListener('click', () => {
            if (searchInput) {
                searchInput.value = '';
            }
            if (statusFilter) {
                statusFilter.value = 'all';
            }
            applyFilter();
            if (searchInput) {
                searchInput.focus();
            }
        });
    }

    return { applyFilter };
}

function initRolePermissionsMatrix() {
    const formEl = document.getElementById('role-permissions-form');
    if (!formEl) {
        return;
    }

    const matrixCtrl = setupCollapsibleMatrix({
        formEl,
        storageKey: PERM_STORAGE_KEY,
        searchInputId: 'perm-search-input',
        clearBtnId: 'btn-clear-search',
        statusFilterId: 'perm-status-filter',
    });

    function updateOverallCount() {
        const totalEl = document.getElementById('role-perm-total-active');
        if (!totalEl) {
            return;
        }
        let total = 0;
        formEl.querySelectorAll('input[data-perm-module]').forEach((cb) => {
            if (cb instanceof HTMLInputElement && cb.checked) {
                total++;
            }
        });
        total += formEl.querySelectorAll('input[data-perm-locked]').length;
        totalEl.textContent = String(total);
    }

    function updateModuleCount(moduleName) {
        const checkboxes = formEl.querySelectorAll(`input[data-perm-module="${CSS.escape(moduleName)}"]`);
        let count = 0;
        checkboxes.forEach((cb) => {
            if (cb.checked) {
                count++;
            }
            const item = cb.closest('.adm-rbac-perm-item');
            if (item) {
                item.setAttribute('data-perm-active', cb.checked ? '1' : '0');
            }
        });
        const lockedInputs = formEl.querySelectorAll(`input[data-perm-locked="${CSS.escape(moduleName)}"]`);
        count += lockedInputs.length;

        const counterEl = document.getElementById('active-count-' + moduleName);
        if (counterEl) {
            counterEl.textContent = String(count);
        }

        const badgeEl = document.getElementById('badge-count-' + moduleName);
        if (badgeEl) {
            badgeEl.classList.toggle('badge-primary', count > 0);
            badgeEl.classList.toggle('badge-neutral', count === 0);
        }

        updateOverallCount();
    }

    formEl.addEventListener('click', (event) => {
        const toggleBtn = event.target.closest('[data-perm-module-toggle]');
        if (!toggleBtn) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();

        const moduleName = toggleBtn.getAttribute('data-module') || '';
        const checkState = toggleBtn.getAttribute('data-perm-module-toggle') === 'all';
        if (!moduleName) {
            return;
        }

        formEl.querySelectorAll(`input[data-perm-module="${CSS.escape(moduleName)}"]`).forEach((cb) => {
            if (!cb.disabled) {
                cb.checked = checkState;
            }
        });
        updateModuleCount(moduleName);
        matrixCtrl.applyFilter();
    });

    formEl.addEventListener('change', (event) => {
        const target = event.target;
        if (target instanceof HTMLInputElement && target.dataset.permModule) {
            updateModuleCount(target.dataset.permModule);
        }
    });
}

function initDualControlMatrix() {
    const formEl = document.getElementById('dual-control-form');
    if (!formEl) {
        return;
    }

    setupCollapsibleMatrix({
        formEl,
        storageKey: DC_STORAGE_KEY,
        searchInputId: 'dc-search-input',
        clearBtnId: 'btn-clear-search',
    });

    function updateOverallCount() {
        let overall = 0;
        formEl.querySelectorAll('.dc-check-item').forEach((cb) => {
            if (cb instanceof HTMLInputElement && cb.checked) {
                overall++;
            }
        });
        const totalEl = document.getElementById('total-dc-count');
        if (totalEl) {
            totalEl.textContent = String(overall);
        }
    }

    function syncCheckboxVisuals(cb) {
        const parentLabel = cb.closest('.adm-rbac-perm-item');
        if (parentLabel) {
            parentLabel.classList.toggle('is-dc-active', cb.checked);
            const indicator = parentLabel.querySelector('[data-dc-indicator]');
            if (indicator) {
                indicator.classList.toggle('is-hidden', !cb.checked);
            }
        }
    }

    function updateModuleCount(moduleName) {
        const checkboxes = formEl.querySelectorAll(`input[data-dc-module="${CSS.escape(moduleName)}"]`);
        let count = 0;
        checkboxes.forEach((cb) => {
            if (cb instanceof HTMLInputElement && cb.checked) {
                count++;
            }
        });

        const counterEl = document.getElementById('active-count-' + moduleName);
        if (counterEl) {
            counterEl.textContent = String(count);
        }

        const badgeEl = document.getElementById('badge-count-' + moduleName);
        if (badgeEl) {
            badgeEl.classList.toggle('badge-revisor', count > 0);
            badgeEl.classList.toggle('badge-neutral', count === 0);
        }

        updateOverallCount();
    }

    formEl.addEventListener('click', (event) => {
        const toggleBtn = event.target.closest('[data-dc-module-toggle]');
        if (!toggleBtn) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();

        const moduleName = toggleBtn.getAttribute('data-module') || '';
        const checkState = toggleBtn.getAttribute('data-dc-module-toggle') === 'all';
        if (!moduleName) {
            return;
        }

        formEl.querySelectorAll(`input[data-dc-module="${CSS.escape(moduleName)}"]`).forEach((cb) => {
            if (cb instanceof HTMLInputElement && !cb.disabled) {
                cb.checked = checkState;
                syncCheckboxVisuals(cb);
            }
        });
        updateModuleCount(moduleName);
    });

    formEl.addEventListener('change', (event) => {
        const target = event.target;
        if (target instanceof HTMLInputElement && target.classList.contains('dc-check-item')) {
            syncCheckboxVisuals(target);
            if (target.dataset.dcModule) {
                updateModuleCount(target.dataset.dcModule);
            } else {
                updateOverallCount();
            }
        }
    });
}

function initSsoConnectionTest() {
    const formEl = document.getElementById('sso-config-form');
    if (!formEl) {
        return;
    }

    const btnTest = document.getElementById('btn-test-connection');
    const inputUrl = document.getElementById('discovery_url');
    const resultBox = document.getElementById('test-connection-result');

    if (!btnTest || !inputUrl || !resultBox) {
        return;
    }

    function setBtnLoading(isLoading) {
        btnTest.disabled = isLoading;
        const labelEl = btnTest.querySelector('[data-btn-label]');
        if (labelEl) {
            labelEl.textContent = isLoading ? t('admin_rbac.sso_testing') : t('admin_rbac.sso_test');
        } else {
            btnTest.textContent = isLoading ? t('admin_rbac.sso_testing') : t('admin_rbac.sso_test');
        }
    }

    function showError(msg) {
        resultBox.textContent = msg;
        resultBox.className = 'alert alert-error adm-sso-feedback';
    }

    btnTest.addEventListener('click', async () => {
        const url = inputUrl.value.trim();
        if (!url) {
            showError(t('admin_rbac.sso_enter_discovery_url'));
            return;
        }

        setBtnLoading(true);
        resultBox.classList.add('is-hidden');

        const csrfToken =
            document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ||
            formEl.querySelector('input[name="_csrf_token"]')?.value ||
            '';

        try {
            const res = await fetch('/api/security/sso/test', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(csrfToken ? { 'X-CSRF-Token': csrfToken } : {}),
                },
                body: new URLSearchParams({
                    _csrf_token: csrfToken,
                    discovery_url: url,
                }),
            });

            const data = await res.json();
            if (data && data.success) {
                resultBox.textContent = '';
                resultBox.className = 'alert alert-success adm-sso-feedback';

                const titleEl = document.createElement('strong');
                titleEl.textContent = data.message || t('admin_rbac.sso_connection_success');
                resultBox.appendChild(titleEl);

                if (data.details) {
                    const detailsWrap = document.createElement('div');
                    detailsWrap.className = 'adm-sso-feedback-details';

                    const lines = [
                        t('admin_rbac.sso_issuer', { value: data.details.issuer || '–' }),
                        t('admin_rbac.sso_auth_endpoint', { value: data.details.authorization_endpoint || '–' }),
                        t('admin_rbac.sso_token_endpoint', { value: data.details.token_endpoint || '–' }),
                    ];
                    lines.forEach((line, idx) => {
                        if (idx > 0) {
                            detailsWrap.appendChild(document.createElement('br'));
                        }
                        detailsWrap.appendChild(document.createTextNode(line));
                    });

                    resultBox.appendChild(detailsWrap);
                }
            } else {
                showError((data && data.message) || t('admin_rbac.sso_connection_failed'));
            }
        } catch (err) {
            showError(t('admin_rbac.network_error', { message: err instanceof Error ? err.message : String(err) }));
        } finally {
            setBtnLoading(false);
        }
    });
}

function initRoleEditModal() {
    const modal = document.getElementById('modal-edit-role');
    const form = document.getElementById('form-edit-role');
    const slugDisplay = document.getElementById('edit_role_slug_display');
    const usersBadge = document.getElementById('edit_role_users_badge');
    const nameInput = document.getElementById('edit_role_name');
    const descInput = document.getElementById('edit_role_description');
    const baseSelect = document.getElementById('edit_base_role');
    const fallbackHidden = document.getElementById('edit_base_role_fallback');
    const baseHint = document.getElementById('edit_base_role_hint');
    const lockNotice = document.getElementById('edit_base_role_lock_notice');
    const lockText = document.getElementById('edit_base_role_lock_text');
    const impactNotice = document.getElementById('edit_base_role_impact_notice');
    const impactText = document.getElementById('edit_base_role_impact_text');

    if (
        !(modal instanceof HTMLElement)
        || !(form instanceof HTMLFormElement)
        || !(nameInput instanceof HTMLInputElement)
        || !(descInput instanceof HTMLTextAreaElement)
        || !(baseSelect instanceof HTMLSelectElement)
        || !(fallbackHidden instanceof HTMLInputElement)
    ) {
        return;
    }

    const isSystemAdmin = modal.getAttribute('data-is-system-admin') === '1';
    const privilegedBases = new Set(['admin', 'revisor']);
    const scStaffBases = new Set(['agent', 'teamlead', 'admin']);

    let currentRoleMeta = {
        originalBase: 'requester',
        assignedUsers: 0,
        scAssignments: 0,
    };

    function updateImpactNotice() {
        if (!(impactNotice instanceof HTMLElement) || !(impactText instanceof HTMLElement)) {
            return;
        }
        const selectedBase = baseSelect.value;
        const { originalBase, assignedUsers, scAssignments } = currentRoleMeta;

        if (baseSelect.disabled || selectedBase === originalBase || assignedUsers <= 0) {
            impactNotice.classList.add('is-hidden');
            impactText.textContent = '';
            return;
        }

        const parts = [
            t(
                assignedUsers === 1 ? 'admin_rbac.role_base_change_impact_users_one' : 'admin_rbac.role_base_change_impact_users_other',
                { count: assignedUsers }
            ),
        ];

        const wasScStaff = scStaffBases.has(originalBase);
        const willBeScStaff = scStaffBases.has(selectedBase);

        if (wasScStaff && !willBeScStaff && scAssignments > 0) {
            parts.push(
                t(
                    scAssignments === 1 ? 'admin_rbac.role_base_change_sc_orphaned_one' : 'admin_rbac.role_base_change_sc_orphaned_other',
                    { count: scAssignments }
                )
            );
        } else if (!wasScStaff && willBeScStaff) {
            parts.push(t('admin_rbac.role_base_change_sc_enabled'));
        }

        impactText.textContent = parts.join(' ');
        impactNotice.classList.remove('is-hidden');
    }

    function populateModal(trigger) {
        const roleId = trigger.getAttribute('data-role-id') || '0';
        const slug = trigger.getAttribute('data-role-slug') || '';
        const name = trigger.getAttribute('data-role-name') || '';
        const description = trigger.getAttribute('data-role-description') || '';
        const baseRole = trigger.getAttribute('data-role-base') || 'requester';
        const baseLabel = trigger.getAttribute('data-role-base-label') || baseRole;
        const assignedUsers = Number.parseInt(trigger.getAttribute('data-role-users') || '0', 10) || 0;
        const scAssignments = Number.parseInt(trigger.getAttribute('data-role-sc-assignments') || '0', 10) || 0;

        currentRoleMeta = {
            originalBase: baseRole,
            assignedUsers,
            scAssignments,
        };

        form.action = '/admin/roles/' + encodeURIComponent(roleId);
        if (slugDisplay) {
            slugDisplay.textContent = slug;
        }
        if (usersBadge) {
            usersBadge.textContent = t(
                assignedUsers === 1 ? 'admin_rbac.role_edit_users_badge_one' : 'admin_rbac.role_edit_users_badge_other',
                { count: assignedUsers }
            );
        }

        nameInput.value = name;
        descInput.value = description;

        const baseLockedForPrivilegedUsers = assignedUsers > 0 && privilegedBases.has(baseRole);

        Array.from(baseSelect.options).forEach((opt) => {
            const isPrivOpt = privilegedBases.has(opt.value);
            if (baseLockedForPrivilegedUsers) {
                opt.disabled = opt.value !== baseRole;
            } else if (isPrivOpt && (!isSystemAdmin || assignedUsers > 0)) {
                opt.disabled = true;
            } else {
                opt.disabled = false;
            }
        });

        baseSelect.value = baseRole;

        if (baseLockedForPrivilegedUsers) {
            baseSelect.disabled = true;
            fallbackHidden.value = baseRole;
            fallbackHidden.disabled = false;

            if (lockNotice instanceof HTMLElement && lockText instanceof HTMLElement) {
                lockText.textContent = t(
                    assignedUsers === 1 ? 'admin_rbac.role_base_locked_privileged_one' : 'admin_rbac.role_base_locked_privileged_other',
                    {
                        role: baseLabel,
                        count: assignedUsers,
                    }
                );
                lockNotice.classList.remove('is-hidden');
            }
            if (baseHint instanceof HTMLElement) {
                baseHint.classList.add('is-hidden');
                baseHint.textContent = '';
            }
        } else {
            baseSelect.disabled = false;
            fallbackHidden.value = '';
            fallbackHidden.disabled = true;

            if (lockNotice instanceof HTMLElement && lockText instanceof HTMLElement) {
                lockNotice.classList.add('is-hidden');
                lockText.textContent = '';
            }
            if (baseHint instanceof HTMLElement) {
                if (isSystemAdmin && assignedUsers > 0) {
                    baseHint.textContent = t('admin_rbac.role_base_privileged_disabled_hint');
                    baseHint.classList.remove('is-hidden');
                } else {
                    baseHint.textContent = '';
                    baseHint.classList.add('is-hidden');
                }
            }
        }

        updateImpactNotice();
    }

    baseSelect.addEventListener('change', updateImpactNotice);

    // Capture-Phase: Felder befüllen, bevor forms.js das Modal öffnet und fokussiert
    document.addEventListener(
        'click',
        (event) => {
            const trigger = event.target instanceof Element ? event.target.closest('[data-role-edit-trigger]') : null;
            if (trigger) {
                populateModal(trigger);
            }
        },
        true
    );
}

function initRoleAssignUsersModal() {
    const root = document.querySelector('[data-admin-users-rbac][data-role-assign-state]');
    const modal = document.getElementById('modal-assign-role-users');
    const form = document.getElementById('form-assign-role-users');
    const titleEl = document.getElementById('role-assign-modal-title');
    const slugEl = document.getElementById('role-assign-slug-display');
    const baseBadgeEl = document.getElementById('role-assign-base-badge');
    const fourApBadgeEl = document.getElementById('role-assign-4ap-badge');
    const fourApNoticeEl = document.getElementById('role-assign-4ap-notice');
    const fourApTextEl = document.getElementById('role-assign-4ap-text');
    const dualListEl = document.getElementById('role-assign-dual-list');
    const selectedCountBadge = document.getElementById('role-assign-selected-count');
    const currentCountBadge = document.getElementById('role-assign-current-count');
    const groupsNoticeEl = document.getElementById('role-assign-groups-notice');
    const groupsTextEl = document.getElementById('role-assign-groups-text');
    const extraNoticeEl = document.getElementById('role-assign-extra-notice');
    const extraTextEl = document.getElementById('role-assign-extra-text');
    const currentSearchInput = document.getElementById('role-assign-current-search');
    const currentListEl = document.getElementById('role-assign-current-list');
    const footerSummaryEl = document.getElementById('role-assign-footer-summary');
    const submitBtn = document.getElementById('role-assign-submit-btn');

    if (
        !(root instanceof HTMLElement)
        || !(modal instanceof HTMLElement)
        || !(form instanceof HTMLFormElement)
        || !(dualListEl instanceof HTMLElement)
        || modal.dataset.roleAssignInit === 'true'
    ) {
        return;
    }
    modal.dataset.roleAssignInit = 'true';

    let state = {
        roles: {},
        users: [],
        pendingByRole: {},
        actorIsSystemAdmin: false,
    };
    try {
        const parsed = JSON.parse(root.getAttribute('data-role-assign-state') || '{}');
        if (parsed && typeof parsed === 'object') {
            state = { ...state, ...parsed };
        }
    } catch {
        return;
    }

    const usersById = new Map();
    (state.users || []).forEach((u) => {
        usersById.set(Number(u.id), u);
    });

    const staffBases = new Set(['agent', 'teamlead', 'admin']);
    const tabBtns = modal.querySelectorAll('[data-role-assign-tab]');

    let activeRole = null;
    let activePendingSet = new Set();
    let currentMembers = [];

    function showModal() {
        modal.style.display = 'flex';
    }

    function hideModal() {
        modal.style.display = 'none';
    }

    function activateTab(tabKey) {
        tabBtns.forEach((btn) => {
            const isActive = btn.getAttribute('data-role-assign-tab') === tabKey;
            btn.classList.toggle('active', isActive);
            btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
        });
        ['assign', 'current'].forEach((key) => {
            const panel = document.getElementById(`role-assign-panel-${key}`);
            if (panel) {
                panel.classList.toggle('active', key === tabKey);
            }
        });
    }

    tabBtns.forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            activateTab(btn.getAttribute('data-role-assign-tab') || 'assign');
        });
    });

    function formatGroupBadgeText(groups) {
        if (!Array.isArray(groups) || groups.length === 0) {
            return '';
        }
        if (groups.length === 1) {
            return t('admin_rbac.role_assign_group_badge_one', { group: groups[0] });
        }
        return t('admin_rbac.role_assign_group_badge_many', {
            count: groups.length,
            first: groups[0],
        });
    }

    function formatAuthSourceBadge(source) {
        if (source === 'ldap') return 'LDAP';
        if (source === 'oidc') return 'OIDC / SSO';
        if (source === 'scim') return 'SCIM';
        return '';
    }

    function updateImpactPreview(selectedIds) {
        if (!activeRole) {
            return;
        }
        const count = selectedIds.length;
        if (selectedCountBadge) {
            selectedCountBadge.textContent = String(count);
        }
        if (submitBtn instanceof HTMLButtonElement) {
            submitBtn.disabled = count === 0;
            if (count === 0) {
                submitBtn.textContent = activeRole.isPrivileged
                    ? t('admin_rbac.role_assign_submit_4ap_empty')
                    : t('admin_rbac.role_assign_submit_empty');
            } else if (activeRole.isPrivileged) {
                submitBtn.textContent = t(
                    count === 1 ? 'admin_rbac.role_assign_submit_4ap_one' : 'admin_rbac.role_assign_submit_4ap_other',
                    { count }
                );
            } else {
                submitBtn.textContent = t(
                    count === 1 ? 'admin_rbac.role_assign_submit_one' : 'admin_rbac.role_assign_submit_other',
                    { count }
                );
            }
        }

        if (footerSummaryEl) {
            if (count === 0) {
                footerSummaryEl.textContent = t('admin_rbac.role_assign_summary_none');
            } else {
                footerSummaryEl.textContent = t(
                    count === 1 ? 'admin_rbac.role_assign_summary_one' : 'admin_rbac.role_assign_summary_other',
                    { count, role: activeRole.name }
                );
            }
        }

        const selectedUsers = selectedIds.map((id) => usersById.get(Number(id))).filter(Boolean);
        const targetIsStaff = staffBases.has(activeRole.baseRole);

        // 1. Gruppen-Transparenz-Hinweis: Benutzer mit Gruppenmitgliedschaften klar ausweisen
        const usersInGroups = selectedUsers.filter((u) => Array.isArray(u.customGroups) && u.customGroups.length > 0);
        if (groupsNoticeEl && groupsTextEl) {
            if (usersInGroups.length > 0) {
                const previewItems = usersInGroups.slice(0, 4).map((u) => `${u.name} (${u.customGroups.join(', ')})`);
                const suffix = usersInGroups.length > 4
                    ? ' ' + t('admin_rbac.role_assign_groups_more', { count: usersInGroups.length - 4 })
                    : '';
                const baseMsg = t(
                    usersInGroups.length === 1
                        ? 'admin_rbac.role_assign_groups_notice_one'
                        : 'admin_rbac.role_assign_groups_notice_other',
                    {
                        count: usersInGroups.length,
                        details: previewItems.join('; ') + suffix,
                    }
                );
                const nonStaffHint = !targetIsStaff
                    ? ' ' + t('admin_rbac.role_assign_groups_non_staff_hint')
                    : '';
                groupsTextEl.textContent = baseMsg + nonStaffHint;
                groupsNoticeEl.classList.remove('is-hidden');
            } else {
                groupsTextEl.textContent = '';
                groupsNoticeEl.classList.add('is-hidden');
            }
        }

        // 2. Weitere Wirkungs-Hinweise (SC-Zuweisungen beim Verlassen von Staff-Basisrollen, Verzeichnis-Sync, Stellvertretung)
        const extraWarnings = [];
        const leavingStaffWithSc = !targetIsStaff
            ? selectedUsers.filter((u) => staffBases.has(u.baseRole) && Number(u.serviceCenterCount || 0) > 0)
            : [];
        if (leavingStaffWithSc.length > 0) {
            extraWarnings.push(
                t(
                    leavingStaffWithSc.length === 1
                        ? 'admin_rbac.role_assign_sc_leaving_one'
                        : 'admin_rbac.role_assign_sc_leaving_other',
                    { count: leavingStaffWithSc.length }
                )
            );
        }

        const externalUsers = selectedUsers.filter((u) => u.authSource && u.authSource !== 'local');
        if (externalUsers.length > 0) {
            extraWarnings.push(
                t(
                    externalUsers.length === 1
                        ? 'admin_rbac.role_assign_external_sync_one'
                        : 'admin_rbac.role_assign_external_sync_other',
                    { count: externalUsers.length }
                )
            );
        }

        if (activeRole.baseRole === 'requester' || activeRole.baseRole === 'revisor') {
            if (selectedUsers.length > 0) {
                extraWarnings.push(t('admin_rbac.role_assign_deputy_deactivation_hint'));
            }
        }

        if (extraNoticeEl && extraTextEl) {
            if (extraWarnings.length > 0) {
                extraTextEl.textContent = extraWarnings.join(' ');
                extraNoticeEl.classList.remove('is-hidden');
            } else {
                extraTextEl.textContent = '';
                extraNoticeEl.classList.add('is-hidden');
            }
        }
    }

    function renderCurrentMembersList() {
        if (!currentListEl) {
            return;
        }
        const q = currentSearchInput instanceof HTMLInputElement ? currentSearchInput.value.trim().toLowerCase() : '';
        const filtered = currentMembers.filter((u) => {
            if (q === '') return true;
            const hay = `${u.name} ${u.email} ${u.username || ''} ${(u.customGroups || []).join(' ')}`.toLowerCase();
            return hay.includes(q);
        });

        currentListEl.innerHTML = '';
        if (filtered.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'dl-empty';
            empty.textContent = currentMembers.length === 0
                ? t('admin_rbac.role_assign_current_empty')
                : t('admin_rbac.role_assign_current_no_match');
            currentListEl.appendChild(empty);
            return;
        }

        const frag = document.createDocumentFragment();
        filtered.forEach((u) => {
            const row = document.createElement('div');
            row.className = 'adm-sc-effective-row';

            const userCol = document.createElement('div');
            userCol.className = 'adm-sc-effective-user';

            const nameEl = document.createElement('strong');
            nameEl.textContent = u.name;
            userCol.appendChild(nameEl);

            if (u.email) {
                const emailEl = document.createElement('div');
                emailEl.className = 'text-muted text-sm';
                emailEl.textContent = u.email;
                userCol.appendChild(emailEl);
            }

            const badgesCol = document.createElement('div');
            badgesCol.className = 'inline-cluster';

            if (Array.isArray(u.customGroups) && u.customGroups.length > 0) {
                const grpBadge = document.createElement('span');
                grpBadge.className = 'badge badge-info';
                grpBadge.title = u.customGroups.join(', ');
                grpBadge.textContent = formatGroupBadgeText(u.customGroups);
                badgesCol.appendChild(grpBadge);
            }

            const authBadgeText = formatAuthSourceBadge(u.authSource);
            if (authBadgeText !== '') {
                const authBadge = document.createElement('span');
                authBadge.className = 'badge badge-neutral';
                authBadge.textContent = authBadgeText;
                badgesCol.appendChild(authBadge);
            }

            const inspectLink = document.createElement('a');
            inspectLink.href = `/admin/access-overview?tab=user&user_id=${encodeURIComponent(String(u.id))}`;
            inspectLink.className = 'btn btn-sm btn-outline';
            inspectLink.textContent = t('admin_rbac.role_assign_link_inspector');
            badgesCol.appendChild(inspectLink);

            const editLink = document.createElement('a');
            editLink.href = `/admin/users/${encodeURIComponent(String(u.id))}/edit`;
            editLink.className = 'btn btn-sm btn-outline';
            editLink.textContent = t('admin_rbac.role_assign_link_edit');
            badgesCol.appendChild(editLink);

            row.appendChild(userCol);
            row.appendChild(badgesCol);
            frag.appendChild(row);
        });
        currentListEl.appendChild(frag);
    }

    function openForRole(roleId) {
        const role = state.roles ? state.roles[String(roleId)] : null;
        if (!role || !role.canAssign) {
            return;
        }
        activeRole = role;
        activePendingSet = new Set(
            ((state.pendingByRole && state.pendingByRole[String(role.id)]) || []).map((id) => Number(id))
        );

        form.action = `/admin/roles/${encodeURIComponent(String(role.id))}/users`;
        if (titleEl) {
            titleEl.textContent = t('admin_rbac.role_assign_modal_title', { role: role.name });
        }
        if (slugEl) {
            slugEl.textContent = role.slug;
        }
        if (baseBadgeEl) {
            baseBadgeEl.textContent = role.baseRoleLabel;
        }
        if (fourApBadgeEl) {
            fourApBadgeEl.classList.toggle('is-hidden', !role.isPrivileged);
        }
        if (fourApNoticeEl && fourApTextEl) {
            if (role.isPrivileged) {
                fourApTextEl.textContent = t('admin_rbac.role_assign_4ap_notice', { role: role.name });
                fourApNoticeEl.classList.remove('is-hidden');
            } else {
                fourApTextEl.textContent = '';
                fourApNoticeEl.classList.add('is-hidden');
            }
        }

        const allUsers = state.users || [];
        currentMembers = allUsers.filter((u) => Number(u.roleId) === Number(role.id));
        const candidateUsers = allUsers.filter(
            (u) => Number(u.roleId) !== Number(role.id) && u.canSwitch !== false
        );

        if (currentCountBadge) {
            currentCountBadge.textContent = String(currentMembers.length);
        }
        if (currentSearchInput instanceof HTMLInputElement) {
            currentSearchInput.value = '';
        }
        renderCurrentMembersList();

        new DualListPicker(dualListEl, {
            inputName: 'user_ids[]',
            items: candidateUsers,
            selectedIds: [],
            getExtraBadges: (item) => {
                const user = usersById.get(Number(item.id));
                if (!user) {
                    return [];
                }
                const badges = [];
                if (Array.isArray(user.customGroups) && user.customGroups.length > 0) {
                    badges.push({
                        text: formatGroupBadgeText(user.customGroups),
                        variant: 'info',
                    });
                }
                if (activePendingSet.has(Number(user.id))) {
                    badges.push({
                        text: t('admin_rbac.role_assign_pending_badge'),
                        variant: 'warning',
                    });
                }
                const authLabel = formatAuthSourceBadge(user.authSource);
                if (authLabel !== '') {
                    badges.push({
                        text: authLabel,
                        variant: 'neutral',
                    });
                }
                return badges;
            },
            onChange: (selectedIds) => {
                updateImpactPreview(selectedIds);
            },
        });

        updateImpactPreview([]);
        activateTab('assign');
        showModal();
    }

    if (currentSearchInput instanceof HTMLInputElement) {
        currentSearchInput.addEventListener('input', () => renderCurrentMembersList());
    }

    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        if (!target) {
            return;
        }
        const trigger = target.closest('[data-role-assign-users]');
        if (trigger) {
            event.preventDefault();
            const rid = trigger.getAttribute('data-role-assign-users');
            if (rid) {
                openForRole(rid);
            }
            return;
        }
        if (target.closest('[data-modal-close="modal-assign-role-users"]')) {
            event.preventDefault();
            hideModal();
            return;
        }
        if (target === modal) {
            hideModal();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && modal.style.display === 'flex') {
            hideModal();
        }
    });
}

export function initAdminUsersRbac() {
    initUserDeactivateModal();
    initRoleEditModal();
    initRoleAssignUsersModal();
    initRolePermissionsMatrix();
    initDualControlMatrix();
    initSsoConnectionTest();
}
