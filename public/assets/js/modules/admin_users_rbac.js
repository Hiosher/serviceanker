/**
 * ServiceAnker: Admin-Modul für Benutzerverwaltung, RBAC-Berechtigungen,
 * 4-Augen-Prinzip (Dual Control) und OIDC Single Sign-On (Teilpaket 6A).
 */
import { t } from './i18n.js';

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

export function initAdminUsersRbac() {
    initUserDeactivateModal();
    initRoleEditModal();
    initRolePermissionsMatrix();
    initDualControlMatrix();
    initSsoConnectionTest();
}
