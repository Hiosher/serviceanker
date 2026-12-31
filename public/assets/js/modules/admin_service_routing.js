/**
 * Admin-Modul für Teilpaket 6B-1:
 * - Service-Center & Gruppen-Dialoge (views/admin/service_centers/index.php)
 * - Systemstatus-Meldungen & Überwachte Dienste (views/admin/services/index.php)
 * - Ticket-Routing & Dispatching-Regeln (views/admin/routing_rules.php)
 * - Fristenprofile (SLA) & Feiertagskalender (views/admin/sla_profiles.php)
 */
import { t } from './i18n.js';
import { DualListPicker } from './dual_list.js';
import { buildSafeInternalUrl } from './forms.js';

const REMOVE_ICON_SVG =
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="icon icon-x" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>';

let globalListenersBound = false;

function syncSelectElement(selectEl) {
    if (selectEl instanceof HTMLSelectElement) {
        selectEl.dispatchEvent(new Event('change', { bubbles: true }));
    }
}

function syncFormSelects(formEl) {
    if (!(formEl instanceof HTMLFormElement)) {
        return;
    }
    formEl.querySelectorAll('select').forEach((sel) => {
        syncSelectElement(sel);
    });
}

function openOverlayModal(modalEl, focusTargetId = '') {
    if (!(modalEl instanceof HTMLElement)) {
        return;
    }
    modalEl.classList.remove('is-hidden');
    if (focusTargetId) {
        const focusEl = document.getElementById(focusTargetId);
        if (focusEl instanceof HTMLElement) {
            focusEl.focus();
        }
    }
}

function closeOverlayModal(modalEl) {
    if (modalEl instanceof HTMLElement) {
        modalEl.classList.add('is-hidden');
    }
}

function showAppModalOverlay(modalEl, focusTarget = null) {
    if (!(modalEl instanceof HTMLElement)) {
        return;
    }
    modalEl.style.display = 'flex';
    if (focusTarget instanceof HTMLElement) {
        requestAnimationFrame(() => focusTarget.focus());
    }
}

function hideAppModalOverlay(modalEl) {
    if (modalEl instanceof HTMLElement) {
        modalEl.style.display = 'none';
    }
}

function initServiceCentersAdmin() {
    const root = document.querySelector('[data-admin-service-routing="service-centers"]');
    if (!(root instanceof HTMLElement) || root.dataset.scInitialized === 'true') {
        return;
    }
    root.dataset.scInitialized = 'true';

    let state = {
        canManageMail: false,
        staffUsers: [],
        customGroups: [],
        knownLdapGroups: [],
        centers: {},
        activeCenters: [],
    };
    try {
        const raw = root.getAttribute('data-sc-state') || '{}';
        const parsed = JSON.parse(raw);
        if (parsed && typeof parsed === 'object') {
            state = { ...state, ...parsed };
        }
    } catch {
        // Fallback auf leeren State
    }

    const staffById = new Map();
    (state.staffUsers || []).forEach((u) => {
        staffById.set(Number(u.id), u);
    });

    const groupsById = new Map();
    (state.customGroups || []).forEach((g) => {
        groupsById.set(Number(g.id), g);
    });

    // ---- 1. Seiten-Tabs (Service-Center <-> Benutzerdefinierte Gruppen) ----
    const pageTabBtns = root.querySelectorAll('[data-sc-page-tab]');
    const panelCenters = document.getElementById('tab-sc-centers');
    const panelGroups = document.getElementById('tab-sc-groups');
    const toolbarNewCenterBtn = document.getElementById('btn-sc-toolbar-new-center');
    const toolbarNewGroupBtn = document.getElementById('btn-sc-toolbar-new-group');
    const toolbarCountBadge = document.getElementById('adm-sc-toolbar-count');

    function activatePageTab(tabKey) {
        const isGroups = tabKey === 'groups';
        pageTabBtns.forEach((btn) => {
            const active = btn.getAttribute('data-sc-page-tab') === (isGroups ? 'groups' : 'centers');
            btn.classList.toggle('active', active);
            btn.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        if (panelCenters) panelCenters.classList.toggle('active', !isGroups);
        if (panelGroups) panelGroups.classList.toggle('active', isGroups);
        if (toolbarNewCenterBtn) toolbarNewCenterBtn.classList.toggle('is-hidden', isGroups);
        if (toolbarNewGroupBtn) toolbarNewGroupBtn.classList.toggle('is-hidden', !isGroups);
        if (toolbarCountBadge) {
            toolbarCountBadge.textContent = isGroups
                ? t('admin_routing.sc_groups_count_badge', { count: (state.customGroups || []).length })
                : t('admin_routing.sc_centers_count_badge', { count: Object.keys(state.centers || {}).length });
        }

        try {
            const url = new URL(window.location.href);
            if (isGroups) {
                url.searchParams.set('tab', 'groups');
            } else {
                url.searchParams.delete('tab');
            }
            window.history.replaceState({}, '', url.toString());
        } catch {
            // Ignorieren falls History API eingeschränkt
        }
    }

    pageTabBtns.forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            activatePageTab(btn.getAttribute('data-sc-page-tab') || 'centers');
        });
    });

    // ---- 2. Live-Suche in der Gruppen-Tabelle ----
    const groupsFilterInput = document.getElementById('sc-groups-filter-input');
    const groupRows = root.querySelectorAll('tr[data-sc-group-row]');
    const groupNoMatchRow = document.getElementById('sc-groups-no-match-row');
    if (groupsFilterInput instanceof HTMLInputElement && groupRows.length > 0) {
        groupsFilterInput.addEventListener('input', () => {
            const q = groupsFilterInput.value.trim().toLowerCase();
            let visible = 0;
            groupRows.forEach((row) => {
                const hay = (row.getAttribute('data-sc-group-row') || '').toLowerCase();
                const match = q === '' || hay.includes(q);
                row.classList.toggle('is-hidden', !match);
                if (match) visible++;
            });
            if (groupNoMatchRow) {
                groupNoMatchRow.classList.toggle('is-hidden', visible > 0);
            }
        });
    }

    // ---- 3. Modal 1: Service-Center anlegen / bearbeiten ----
    const modalCenter = document.getElementById('modal-sc-center');
    const formCenter = document.getElementById('form-sc-center');
    const centerModalTitle = document.getElementById('sc-center-modal-title');
    const centerNameInput = document.getElementById('sc_center_name');
    const centerSlugInput = document.getElementById('sc_center_slug');
    const centerPrefixInput = document.getElementById('sc_center_prefix');
    const centerDescInput = document.getElementById('sc_center_desc');
    const centerSupportLevelSelect = document.getElementById('sc_center_support_level');
    const centerActiveWrap = document.getElementById('sc-center-active-wrap');
    const centerActiveInput = document.getElementById('sc_center_active');
    const centerConfInput = document.getElementById('sc_center_confidential');
    const centerAllowCoReqInput = document.getElementById('sc_center_allow_co_requesters');
    const centerCsatInput = document.getElementById('sc_center_csat');
    const centerAiInput = document.getElementById('sc_center_ai');
    const centerMailBox = document.getElementById('sc-center-mail-link-box');
    const centerMailLink = document.getElementById('sc-center-mail-link');
    const centerSubmitBtn = document.getElementById('sc-center-submit-btn');

    function openCreateCenterModal() {
        if (!(modalCenter instanceof HTMLElement) || !(formCenter instanceof HTMLFormElement)) return;
        formCenter.action = '/admin/service-centers';
        formCenter.reset();
        if (centerModalTitle) centerModalTitle.textContent = t('admin_routing.sc_create_title');
        if (centerSubmitBtn) centerSubmitBtn.textContent = t('admin_routing.sc_create_submit');
        if (centerActiveWrap) centerActiveWrap.classList.remove('is-hidden');
        if (centerActiveInput instanceof HTMLInputElement) centerActiveInput.checked = true;
        if (centerConfInput instanceof HTMLInputElement) centerConfInput.checked = false;
        if (centerAllowCoReqInput instanceof HTMLInputElement) centerAllowCoReqInput.checked = true;
        if (centerSupportLevelSelect instanceof HTMLSelectElement) centerSupportLevelSelect.value = 'first_level';
        if (centerCsatInput instanceof HTMLInputElement) centerCsatInput.checked = false;
        if (centerAiInput instanceof HTMLInputElement) centerAiInput.checked = true;
        if (centerMailBox) centerMailBox.classList.add('is-hidden');
        showAppModalOverlay(modalCenter, centerNameInput);
    }

    function openEditCenterModal(centerId) {
        const center = state.centers ? state.centers[String(centerId)] : null;
        if (!center || !(modalCenter instanceof HTMLElement) || !(formCenter instanceof HTMLFormElement)) return;
        formCenter.action = `/admin/service-centers/${encodeURIComponent(String(center.id))}`;
        if (centerModalTitle) {
            centerModalTitle.textContent = t('admin_routing.sc_edit_title', { name: center.name });
        }
        if (centerSubmitBtn) centerSubmitBtn.textContent = t('admin_routing.save_changes');
        if (centerNameInput instanceof HTMLInputElement) centerNameInput.value = center.name || '';
        if (centerSlugInput instanceof HTMLInputElement) centerSlugInput.value = center.slug || '';
        if (centerPrefixInput instanceof HTMLInputElement) centerPrefixInput.value = center.codePrefix || '';
        if (centerDescInput instanceof HTMLTextAreaElement) centerDescInput.value = center.description || '';
        if (centerActiveWrap) centerActiveWrap.classList.add('is-hidden');
        if (centerActiveInput instanceof HTMLInputElement) centerActiveInput.checked = Boolean(center.isActive);
        if (centerConfInput instanceof HTMLInputElement) centerConfInput.checked = Boolean(center.isConfidential);
        if (centerAllowCoReqInput instanceof HTMLInputElement) {
            centerAllowCoReqInput.checked = center.allowRequesterCoRequesters !== undefined
                ? Boolean(center.allowRequesterCoRequesters)
                : !Boolean(center.isConfidential);
        }
        if (centerSupportLevelSelect instanceof HTMLSelectElement) {
            centerSupportLevelSelect.value = center.supportLevel === 'second_level' ? 'second_level' : 'first_level';
        }
        if (centerCsatInput instanceof HTMLInputElement) centerCsatInput.checked = Boolean(center.isCsatEnabled);
        if (centerAiInput instanceof HTMLInputElement) centerAiInput.checked = Boolean(center.aiEnabled);
        if (centerMailBox) centerMailBox.classList.remove('is-hidden');
        if (centerMailLink instanceof HTMLAnchorElement && center.mailProfileUrl) {
            const safeMailUrl = buildSafeInternalUrl(center.mailProfileUrl);
            if (safeMailUrl) {
                centerMailLink.setAttribute('href', safeMailUrl);
            }
        }
        showAppModalOverlay(modalCenter, centerNameInput);
    }

    // ---- 4. Modal 2: Teamleitung, Bearbeiter & Gruppen (4 Tabs + DualList + Live-Effektiv-Ansicht, F-080 / F-095) ----
    const modalAgents = document.getElementById('modal-sc-agents');
    const formAgents = document.getElementById('form-sc-agents');
    const agentsModalTitle = document.getElementById('sc-agents-modal-title');
    const directLeadsDualListEl = document.getElementById('sc-direct-leads-dual-list');
    const directDualListEl = document.getElementById('sc-direct-agents-dual-list');
    const customGroupsListEl = document.getElementById('sc-assign-custom-groups-list');
    const ldapGroupsListEl = document.getElementById('sc-assign-ldap-groups-list');
    const customGroupSearchInput = document.getElementById('sc-assign-custom-group-search');
    const ldapGroupSearchInput = document.getElementById('sc-assign-ldap-group-search');
    const newLdapInput = document.getElementById('sc-assign-new-ldap-input');
    const addLdapBtn = document.getElementById('sc-assign-add-ldap-btn');
    const effectiveSearchInput = document.getElementById('sc-effective-search');
    const effectiveListEl = document.getElementById('sc-effective-list');
    const effectiveLdapNoteEl = document.getElementById('sc-effective-ldap-note');
    const countLeadsBadge = document.getElementById('sc-tab-count-leads');
    const countDirectBadge = document.getElementById('sc-tab-count-direct');
    const countGroupsBadge = document.getElementById('sc-tab-count-groups');
    const countEffectiveBadge = document.getElementById('sc-tab-count-effective');
    const customGroupsSelectedBadge = document.getElementById('sc-custom-groups-selected-count');
    const ldapGroupsSelectedBadge = document.getElementById('sc-ldap-groups-selected-count');
    const agentsTabBtns = modalAgents ? modalAgents.querySelectorAll('[data-sc-agents-tab]') : [];

    let leadsPicker = null;
    let directPicker = null;
    let selectedCustomGroupIds = new Set();
    let leadCustomGroupIds = new Set();
    let selectedLdapGroups = new Set();
    let leadLdapGroups = new Set();
    let allLdapGroupNames = [];

    function activateAgentsTab(tabName) {
        if (!modalAgents) return;
        agentsTabBtns.forEach((btn) => {
            const active = btn.getAttribute('data-sc-agents-tab') === tabName;
            btn.classList.toggle('active', active);
            btn.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        ['leads', 'direct', 'groups', 'effective'].forEach((key) => {
            const panel = document.getElementById(`sc-agents-panel-${key}`);
            if (panel) {
                panel.classList.toggle('active', key === tabName);
            }
        });
    }

    agentsTabBtns.forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            activateAgentsTab(btn.getAttribute('data-sc-agents-tab') || 'leads');
        });
    });

    function buildGroupMembershipMap() {
        // userId -> list<{name: string, isLead: boolean}>
        const map = new Map();
        selectedCustomGroupIds.forEach((groupId) => {
            const g = groupsById.get(groupId);
            if (!g || !Array.isArray(g.memberUserIds)) return;
            const isLead = leadCustomGroupIds.has(groupId);
            g.memberUserIds.forEach((uidRaw) => {
                const uid = Number(uidRaw);
                if (!map.has(uid)) {
                    map.set(uid, []);
                }
                map.get(uid).push({ name: g.name, isLead });
            });
        });
        return map;
    }

    function updateAssignmentCountsAndEffectiveView() {
        const leadIds = leadsPicker ? leadsPicker.getSelectedIds() : [];
        const leadSet = new Set(leadIds);
        const rawDirectIds = directPicker ? directPicker.getSelectedIds() : [];
        // Gegenseitige Exklusivität: Personen in Teamleitung werden im Bearbeiter-Tab nicht doppelt gezählt
        const directOnlyIds = rawDirectIds.filter((id) => !leadSet.has(id));
        const directOnlySet = new Set(directOnlyIds);
        const groupMemberMap = buildGroupMembershipMap();

        // Vereinigung aller effektiven Bearbeiter (Teamleads + direkte Bearbeiter + Custom-Gruppen)
        const effectiveIds = new Set([...leadIds, ...directOnlyIds]);
        groupMemberMap.forEach((_groups, uid) => {
            effectiveIds.add(uid);
        });

        const totalGroupsCount = selectedCustomGroupIds.size + selectedLdapGroups.size;

        if (countLeadsBadge) countLeadsBadge.textContent = String(leadIds.length);
        if (countDirectBadge) countDirectBadge.textContent = String(directOnlyIds.length);
        if (countGroupsBadge) countGroupsBadge.textContent = String(totalGroupsCount);
        if (countEffectiveBadge) countEffectiveBadge.textContent = String(effectiveIds.size);
        if (customGroupsSelectedBadge) customGroupsSelectedBadge.textContent = String(selectedCustomGroupIds.size);
        if (ldapGroupsSelectedBadge) ldapGroupsSelectedBadge.textContent = String(selectedLdapGroups.size);

        // Badges in der Teamlead-Dual-List: Hinweis, falls Rolle keine globalen Leitungsrechte besitzt
        if (leadsPicker) {
            leadsPicker.setExtraBadgesProvider((item) => {
                const badges = [];
                const staffObj = staffById.get(item.id);
                if (staffObj && staffObj.hasLeadPermissions === false) {
                    badges.push({
                        text: t('admin_routing.sc_lead_no_global_perms_badge'),
                        variant: 'warning',
                    });
                }
                const viaGroups = (groupMemberMap.get(item.id) || []).filter((g) => g.isLead);
                if (viaGroups.length === 1) {
                    badges.push({
                        text: t('admin_routing.sc_via_group_one', { group: viaGroups[0].name }),
                        variant: 'info',
                    });
                } else if (viaGroups.length > 1) {
                    badges.push({
                        text: t('admin_routing.sc_via_group_many', { count: viaGroups.length }),
                        variant: 'info',
                    });
                }
                return badges;
            });
        }

        // Badges in der Bearbeiter-Dual-List
        if (directPicker) {
            directPicker.setExtraBadgesProvider((item) => {
                const badges = [];
                if (leadSet.has(item.id)) {
                    badges.push({
                        text: t('admin_routing.sc_already_lead_badge'),
                        variant: 'primary',
                    });
                }
                const viaGroups = groupMemberMap.get(item.id);
                if (viaGroups && viaGroups.length > 0) {
                    const label =
                        viaGroups.length === 1
                            ? t('admin_routing.sc_via_group_one', { group: viaGroups[0].name })
                            : t('admin_routing.sc_via_group_many', { count: viaGroups.length });
                    badges.push({ text: label, variant: 'info' });
                }
                return badges;
            });
        }

        renderEffectiveList(leadSet, directOnlySet, groupMemberMap, effectiveIds);
    }

    function renderEffectiveList(leadSet, directOnlySet, groupMemberMap, effectiveIds) {
        if (!effectiveListEl) return;

        if (effectiveLdapNoteEl) {
            if (selectedLdapGroups.size > 0) {
                const formattedLdap = Array.from(selectedLdapGroups).map((g) =>
                    leadLdapGroups.has(g) ? `${g} (${t('admin_routing.sc_member_role_lead')})` : g
                );
                effectiveLdapNoteEl.textContent = t('admin_routing.sc_effective_ldap_note', {
                    groups: formattedLdap.join(', '),
                });
                effectiveLdapNoteEl.classList.remove('is-hidden');
            } else {
                effectiveLdapNoteEl.textContent = '';
                effectiveLdapNoteEl.classList.add('is-hidden');
            }
        }

        const q = effectiveSearchInput instanceof HTMLInputElement ? effectiveSearchInput.value.trim().toLowerCase() : '';
        const effectiveUsers = [];
        effectiveIds.forEach((uid) => {
            const u = staffById.get(uid);
            if (!u) return;
            const groups = groupMemberMap.get(uid) || [];
            const isDirectLead = leadSet.has(uid);
            const isGroupLead = groups.some((g) => g.isLead);
            const isEffectiveLead = isDirectLead || isGroupLead;
            const hay = `${u.name} ${u.email} ${u.role} ${groups.map((g) => g.name).join(' ')} ${isEffectiveLead ? 'teamlead lead' : 'agent'}`.toLowerCase();
            if (q === '' || hay.includes(q)) {
                effectiveUsers.push({
                    user: u,
                    isDirectLead,
                    isDirectAgent: directOnlySet.has(uid),
                    isEffectiveLead,
                    groups,
                });
            }
        });

        // Teamleitungen zuerst, dann alphabetisch
        effectiveUsers.sort((a, b) => {
            if (a.isEffectiveLead !== b.isEffectiveLead) {
                return a.isEffectiveLead ? -1 : 1;
            }
            return a.user.name.localeCompare(b.user.name);
        });

        effectiveListEl.innerHTML = '';
        if (effectiveUsers.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'dl-empty';
            empty.textContent =
                effectiveIds.size === 0
                    ? t('admin_routing.sc_effective_empty')
                    : t('admin_routing.sc_effective_no_match');
            effectiveListEl.appendChild(empty);
            return;
        }

        const frag = document.createDocumentFragment();
        effectiveUsers.forEach(({ user, isDirectLead, isDirectAgent, isEffectiveLead, groups }) => {
            const row = document.createElement('div');
            row.className = 'adm-sc-effective-row';

            const left = document.createElement('div');
            left.className = 'adm-sc-effective-user';

            const nameLine = document.createElement('div');
            nameLine.className = 'dl-item-name-line';
            const nameStrong = document.createElement('strong');
            nameStrong.textContent = user.name;
            const roleBadge = document.createElement('span');
            roleBadge.className = 'badge badge-neutral';
            roleBadge.textContent = user.role;
            nameLine.appendChild(nameStrong);
            nameLine.appendChild(roleBadge);

            const funcBadge = document.createElement('span');
            funcBadge.className = isEffectiveLead ? 'badge badge-primary' : 'badge badge-neutral';
            funcBadge.textContent = isEffectiveLead
                ? t('admin_routing.sc_member_role_lead')
                : t('admin_routing.sc_member_role_agent');
            nameLine.appendChild(funcBadge);

            if (isEffectiveLead && user.hasLeadPermissions === false) {
                const warnBadge = document.createElement('span');
                warnBadge.className = 'badge badge-warning';
                warnBadge.textContent = t('admin_routing.sc_lead_no_global_perms_badge');
                nameLine.appendChild(warnBadge);
            }

            const emailEl = document.createElement('div');
            emailEl.className = 'dl-item-email text-muted';
            emailEl.textContent = user.email;

            left.appendChild(nameLine);
            left.appendChild(emailEl);

            const sources = document.createElement('div');
            sources.className = 'adm-sc-badges';
            if (isDirectLead) {
                const directLeadBadge = document.createElement('span');
                directLeadBadge.className = 'badge badge-primary';
                directLeadBadge.textContent = t('admin_routing.sc_source_direct_lead');
                sources.appendChild(directLeadBadge);
            } else if (isDirectAgent) {
                const directBadge = document.createElement('span');
                directBadge.className = 'badge badge-neutral';
                directBadge.textContent = t('admin_routing.sc_source_direct');
                sources.appendChild(directBadge);
            }
            groups.forEach((g) => {
                const gBadge = document.createElement('span');
                gBadge.className = g.isLead ? 'badge badge-primary' : 'badge badge-info';
                gBadge.textContent = g.isLead
                    ? t('admin_routing.sc_source_group_lead', { group: g.name })
                    : t('admin_routing.sc_source_group', { group: g.name });
                sources.appendChild(gBadge);
            });

            row.appendChild(left);
            row.appendChild(sources);
            frag.appendChild(row);
        });

        effectiveListEl.appendChild(frag);
    }

    function renderCustomGroupChecklist() {
        if (!customGroupsListEl) return;
        const q = customGroupSearchInput instanceof HTMLInputElement ? customGroupSearchInput.value.trim().toLowerCase() : '';
        customGroupsListEl.innerHTML = '';

        const groups = state.customGroups || [];
        if (groups.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'dl-empty';
            empty.textContent = t('admin_routing.sc_no_custom_groups');
            customGroupsListEl.appendChild(empty);
            return;
        }

        const frag = document.createDocumentFragment();
        let visibleCount = 0;

        groups.forEach((g) => {
            const gid = Number(g.id);
            const hay = `${g.name} ${g.slug} ${g.description || ''}`.toLowerCase();
            const matches = q === '' || hay.includes(q);
            const checked = selectedCustomGroupIds.has(gid);
            const isLead = leadCustomGroupIds.has(gid);

            const itemRow = document.createElement('div');
            itemRow.className = `adm-sc-checklist-item${matches ? '' : ' is-hidden'}`;

            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.name = 'custom_group_ids[]';
            checkbox.value = String(gid);
            checkbox.checked = checked;

            const hiddenLead = document.createElement('input');
            hiddenLead.type = 'hidden';
            hiddenLead.name = 'lead_custom_group_ids[]';
            hiddenLead.value = String(gid);
            hiddenLead.disabled = !(checked && isLead);

            const roleSelect = document.createElement('select');
            roleSelect.className = 'form-control form-control-sm adm-sc-group-role-select';
            roleSelect.disabled = !checked;
            roleSelect.setAttribute('aria-label', t('admin_routing.sc_group_role_aria', { group: g.name }));
            const optAgent = document.createElement('option');
            optAgent.value = 'agent';
            optAgent.textContent = t('admin_routing.sc_member_role_agent');
            const optLead = document.createElement('option');
            optLead.value = 'lead';
            optLead.textContent = t('admin_routing.sc_member_role_lead');
            roleSelect.appendChild(optAgent);
            roleSelect.appendChild(optLead);
            roleSelect.value = isLead ? 'lead' : 'agent';

            checkbox.addEventListener('change', () => {
                if (checkbox.checked) {
                    selectedCustomGroupIds.add(gid);
                    roleSelect.disabled = false;
                    hiddenLead.disabled = roleSelect.value !== 'lead';
                } else {
                    selectedCustomGroupIds.delete(gid);
                    leadCustomGroupIds.delete(gid);
                    roleSelect.value = 'agent';
                    roleSelect.disabled = true;
                    hiddenLead.disabled = true;
                }
                updateAssignmentCountsAndEffectiveView();
            });

            roleSelect.addEventListener('change', () => {
                if (roleSelect.value === 'lead') {
                    leadCustomGroupIds.add(gid);
                    hiddenLead.disabled = false;
                } else {
                    leadCustomGroupIds.delete(gid);
                    hiddenLead.disabled = true;
                }
                updateAssignmentCountsAndEffectiveView();
            });

            const textWrap = document.createElement('span');
            textWrap.className = 'adm-sc-checklist-text';
            const titleEl = document.createElement('strong');
            titleEl.textContent = g.name;
            const slugEl = document.createElement('span');
            slugEl.className = 'text-mono text-muted adm-sc-meta';
            slugEl.textContent = g.slug;
            textWrap.appendChild(titleEl);
            textWrap.appendChild(slugEl);

            const countBadge = document.createElement('span');
            countBadge.className = 'badge badge-info';
            countBadge.textContent = t('admin_routing.sc_members_count', { count: Number(g.memberCount || 0) });

            itemRow.appendChild(checkbox);
            itemRow.appendChild(hiddenLead);
            itemRow.appendChild(textWrap);
            itemRow.appendChild(countBadge);
            itemRow.appendChild(roleSelect);
            frag.appendChild(itemRow);

            if (matches) visibleCount++;
        });

        customGroupsListEl.appendChild(frag);
        if (visibleCount === 0) {
            const empty = document.createElement('div');
            empty.className = 'dl-empty';
            empty.textContent = t('admin_routing.sc_groups_no_match');
            customGroupsListEl.appendChild(empty);
        }
    }

    function renderLdapGroupChecklist() {
        if (!ldapGroupsListEl) return;
        const q = ldapGroupSearchInput instanceof HTMLInputElement ? ldapGroupSearchInput.value.trim().toLowerCase() : '';
        ldapGroupsListEl.innerHTML = '';

        if (allLdapGroupNames.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'dl-empty';
            empty.textContent = t('admin_routing.sc_no_ldap_groups');
            ldapGroupsListEl.appendChild(empty);
            return;
        }

        const frag = document.createDocumentFragment();
        let visibleCount = 0;

        allLdapGroupNames.forEach((groupName) => {
            const matches = q === '' || groupName.toLowerCase().includes(q);
            const checked = selectedLdapGroups.has(groupName);
            const isLead = leadLdapGroups.has(groupName);

            const itemRow = document.createElement('div');
            itemRow.className = `adm-sc-checklist-item${matches ? '' : ' is-hidden'}`;

            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.name = 'ldap_groups[]';
            checkbox.value = groupName;
            checkbox.checked = checked;

            const hiddenLead = document.createElement('input');
            hiddenLead.type = 'hidden';
            hiddenLead.name = 'lead_ldap_groups[]';
            hiddenLead.value = groupName;
            hiddenLead.disabled = !(checked && isLead);

            const roleSelect = document.createElement('select');
            roleSelect.className = 'form-control form-control-sm adm-sc-group-role-select';
            roleSelect.disabled = !checked;
            roleSelect.setAttribute('aria-label', t('admin_routing.sc_group_role_aria', { group: groupName }));
            const optAgent = document.createElement('option');
            optAgent.value = 'agent';
            optAgent.textContent = t('admin_routing.sc_member_role_agent');
            const optLead = document.createElement('option');
            optLead.value = 'lead';
            optLead.textContent = t('admin_routing.sc_member_role_lead');
            roleSelect.appendChild(optAgent);
            roleSelect.appendChild(optLead);
            roleSelect.value = isLead ? 'lead' : 'agent';

            checkbox.addEventListener('change', () => {
                if (checkbox.checked) {
                    selectedLdapGroups.add(groupName);
                    roleSelect.disabled = false;
                    hiddenLead.disabled = roleSelect.value !== 'lead';
                } else {
                    selectedLdapGroups.delete(groupName);
                    leadLdapGroups.delete(groupName);
                    roleSelect.value = 'agent';
                    roleSelect.disabled = true;
                    hiddenLead.disabled = true;
                }
                updateAssignmentCountsAndEffectiveView();
            });

            roleSelect.addEventListener('change', () => {
                if (roleSelect.value === 'lead') {
                    leadLdapGroups.add(groupName);
                    hiddenLead.disabled = false;
                } else {
                    leadLdapGroups.delete(groupName);
                    hiddenLead.disabled = true;
                }
                updateAssignmentCountsAndEffectiveView();
            });

            const textWrap = document.createElement('span');
            textWrap.className = 'adm-sc-checklist-text';
            const titleEl = document.createElement('strong');
            titleEl.className = 'text-mono';
            titleEl.textContent = groupName;
            textWrap.appendChild(titleEl);

            itemRow.appendChild(checkbox);
            itemRow.appendChild(hiddenLead);
            itemRow.appendChild(textWrap);
            itemRow.appendChild(roleSelect);
            frag.appendChild(itemRow);

            if (matches) visibleCount++;
        });

        ldapGroupsListEl.appendChild(frag);
        if (visibleCount === 0) {
            const empty = document.createElement('div');
            empty.className = 'dl-empty';
            empty.textContent = t('admin_routing.sc_groups_no_match');
            ldapGroupsListEl.appendChild(empty);
        }
    }

    function addCustomLdapGroup() {
        if (!(newLdapInput instanceof HTMLInputElement)) return;
        const val = newLdapInput.value.trim();
        if (!val) return;
        if (!allLdapGroupNames.includes(val)) {
            allLdapGroupNames.push(val);
            allLdapGroupNames.sort((a, b) => a.localeCompare(b));
        }
        selectedLdapGroups.add(val);
        newLdapInput.value = '';
        renderLdapGroupChecklist();
        updateAssignmentCountsAndEffectiveView();
    }

    if (customGroupSearchInput instanceof HTMLInputElement) {
        customGroupSearchInput.addEventListener('input', renderCustomGroupChecklist);
    }
    if (ldapGroupSearchInput instanceof HTMLInputElement) {
        ldapGroupSearchInput.addEventListener('input', renderLdapGroupChecklist);
    }
    if (effectiveSearchInput instanceof HTMLInputElement) {
        effectiveSearchInput.addEventListener('input', () => {
            updateAssignmentCountsAndEffectiveView();
        });
    }
    if (addLdapBtn) {
        addLdapBtn.addEventListener('click', addCustomLdapGroup);
    }
    if (newLdapInput instanceof HTMLInputElement) {
        newLdapInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                addCustomLdapGroup();
            }
        });
    }

    function openAgentsModal(centerId) {
        const center = state.centers ? state.centers[String(centerId)] : null;
        if (!center || !(modalAgents instanceof HTMLElement) || !(formAgents instanceof HTMLFormElement)) return;

        formAgents.action = `/admin/service-centers/${encodeURIComponent(String(center.id))}/agents`;
        if (agentsModalTitle) {
            agentsModalTitle.textContent = t('admin_routing.sc_agents_title', { name: center.name });
        }

        const initialLeadIds = Array.isArray(center.directLeadUserIds) ? center.directLeadUserIds : [];
        const initialAgentOnlyIds = Array.isArray(center.directAgentUserIds)
            ? center.directAgentUserIds
            : (center.directUserIds || []).filter((id) => !initialLeadIds.includes(id));

        if (!leadsPicker && directLeadsDualListEl instanceof HTMLElement) {
            leadsPicker = new DualListPicker(directLeadsDualListEl, {
                inputName: 'lead_user_ids[]',
                items: state.staffUsers || [],
                selectedIds: initialLeadIds,
                onChange: () => updateAssignmentCountsAndEffectiveView(),
            });
        } else if (leadsPicker) {
            leadsPicker.setSelectedIds(initialLeadIds);
        }

        if (!directPicker && directDualListEl instanceof HTMLElement) {
            directPicker = new DualListPicker(directDualListEl, {
                inputName: 'agent_user_ids[]',
                items: state.staffUsers || [],
                selectedIds: initialAgentOnlyIds,
                onChange: () => updateAssignmentCountsAndEffectiveView(),
            });
        } else if (directPicker) {
            directPicker.setSelectedIds(initialAgentOnlyIds);
        }

        selectedCustomGroupIds = new Set((center.customGroupIds || []).map((id) => Number(id)));
        leadCustomGroupIds = new Set((center.leadCustomGroupIds || []).map((id) => Number(id)));
        selectedLdapGroups = new Set((center.ldapGroups || []).map((name) => String(name)));
        leadLdapGroups = new Set((center.leadLdapGroups || []).map((name) => String(name)));
        allLdapGroupNames = Array.from(new Set([...(state.knownLdapGroups || []), ...selectedLdapGroups])).sort((a, b) =>
            a.localeCompare(b)
        );

        if (customGroupSearchInput instanceof HTMLInputElement) customGroupSearchInput.value = '';
        if (ldapGroupSearchInput instanceof HTMLInputElement) ldapGroupSearchInput.value = '';
        if (newLdapInput instanceof HTMLInputElement) newLdapInput.value = '';
        if (effectiveSearchInput instanceof HTMLInputElement) effectiveSearchInput.value = '';

        renderCustomGroupChecklist();
        renderLdapGroupChecklist();
        updateAssignmentCountsAndEffectiveView();
        activateAgentsTab('leads');
        showAppModalOverlay(modalAgents);
    }

    // ---- 5. Modal 3: Außerbetriebnahme ----
    const modalDecom = document.getElementById('modal-sc-decom');
    const formDecom = document.getElementById('form-sc-decom');
    const decomTitleText = document.getElementById('sc-decom-modal-title-text');
    const decomOpenAlert = document.getElementById('sc-decom-open-alert');
    const decomOpenWarningText = document.getElementById('sc-decom-open-warning-text');
    const decomTargetSelect = document.getElementById('sc_decom_target_center');
    const decomReasonInput = document.getElementById('sc_decom_reason');

    function openDecomModal(centerId) {
        const center = state.centers ? state.centers[String(centerId)] : null;
        if (!center || !(modalDecom instanceof HTMLElement) || !(formDecom instanceof HTMLFormElement)) return;

        formDecom.action = `/admin/service-centers/${encodeURIComponent(String(center.id))}/decommission`;
        if (decomTitleText) {
            decomTitleText.textContent = t('admin_routing.sc_decom_title', { name: center.name });
        }
        if (decomReasonInput instanceof HTMLTextAreaElement) {
            decomReasonInput.value = '';
        }

        const openCount = Number(center.openTicketCount || 0);
        if (decomOpenAlert && decomTargetSelect instanceof HTMLSelectElement) {
            decomTargetSelect.innerHTML = '';
            const phOpt = document.createElement('option');
            phOpt.value = '';
            phOpt.textContent = t('admin_routing.sc_decom_target_ph');
            decomTargetSelect.appendChild(phOpt);

            (state.activeCenters || []).forEach((ac) => {
                if (Number(ac.id) !== Number(center.id)) {
                    const opt = document.createElement('option');
                    opt.value = String(ac.id);
                    opt.textContent = `${ac.name} (${ac.codePrefix})`;
                    decomTargetSelect.appendChild(opt);
                }
            });

            if (openCount > 0) {
                decomOpenAlert.classList.remove('is-hidden');
                decomTargetSelect.required = true;
                if (decomOpenWarningText) {
                    decomOpenWarningText.textContent = t('admin_routing.sc_decom_open_warning', { count: openCount });
                }
            } else {
                decomOpenAlert.classList.add('is-hidden');
                decomTargetSelect.required = false;
            }
        }

        showAppModalOverlay(modalDecom, decomReasonInput);
    }

    // ---- 6. Modal 4: Benutzerdefinierte Gruppe anlegen / bearbeiten ----
    const modalGroup = document.getElementById('modal-sc-group');
    const formGroup = document.getElementById('form-sc-group');
    const groupModalTitle = document.getElementById('sc-group-modal-title');
    const groupNameInput = document.getElementById('sc_group_name');
    const groupSlugInput = document.getElementById('sc_group_slug');
    const groupDescInput = document.getElementById('sc_group_desc');
    const groupDualListEl = document.getElementById('sc-group-members-dual-list');
    const groupSubmitBtn = document.getElementById('sc-group-submit-btn');

    let groupMembersPicker = null;

    function ensureGroupPicker(selectedIds) {
        if (!groupMembersPicker && groupDualListEl instanceof HTMLElement) {
            groupMembersPicker = new DualListPicker(groupDualListEl, {
                inputName: 'member_user_ids[]',
                items: state.staffUsers || [],
                selectedIds,
            });
        } else if (groupMembersPicker) {
            groupMembersPicker.setSelectedIds(selectedIds);
        }
    }

    function openCreateGroupModal() {
        if (!(modalGroup instanceof HTMLElement) || !(formGroup instanceof HTMLFormElement)) return;
        formGroup.action = '/admin/service-centers/groups';
        formGroup.reset();
        if (groupModalTitle) groupModalTitle.textContent = t('admin_routing.sc_group_create_title');
        if (groupSubmitBtn) groupSubmitBtn.textContent = t('admin_routing.sc_group_create_submit');
        ensureGroupPicker([]);
        showAppModalOverlay(modalGroup, groupNameInput);
    }

    function openEditGroupModal(groupId) {
        const group = groupsById.get(Number(groupId));
        if (!group || !(modalGroup instanceof HTMLElement) || !(formGroup instanceof HTMLFormElement)) return;
        formGroup.action = `/admin/service-centers/groups/${encodeURIComponent(String(group.id))}`;
        if (groupModalTitle) {
            groupModalTitle.textContent = t('admin_routing.sc_group_edit_title', { name: group.name });
        }
        if (groupSubmitBtn) groupSubmitBtn.textContent = t('admin_routing.sc_group_save_submit');
        if (groupNameInput instanceof HTMLInputElement) groupNameInput.value = group.name || '';
        if (groupSlugInput instanceof HTMLInputElement) groupSlugInput.value = group.slug || '';
        if (groupDescInput instanceof HTMLTextAreaElement) groupDescInput.value = group.description || '';
        ensureGroupPicker(Array.isArray(group.memberUserIds) ? group.memberUserIds : []);
        showAppModalOverlay(modalGroup, groupNameInput);
    }

    // ---- 7. Event-Delegation innerhalb der Service-Center-Verwaltung ----
    root.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof Element)) return;

        if (target.closest('[data-sc-create-center]')) {
            event.preventDefault();
            openCreateCenterModal();
            return;
        }

        const editCenterBtn = target.closest('[data-sc-edit-center]');
        if (editCenterBtn) {
            event.preventDefault();
            openEditCenterModal(editCenterBtn.getAttribute('data-sc-edit-center') || '');
            return;
        }

        const openAgentsBtn = target.closest('[data-sc-open-agents]');
        if (openAgentsBtn) {
            event.preventDefault();
            openAgentsModal(openAgentsBtn.getAttribute('data-sc-open-agents') || '');
            return;
        }

        const decomBtn = target.closest('[data-sc-decom-center]');
        if (decomBtn) {
            event.preventDefault();
            openDecomModal(decomBtn.getAttribute('data-sc-decom-center') || '');
            return;
        }

        if (target.closest('[data-sc-create-group]')) {
            event.preventDefault();
            openCreateGroupModal();
            return;
        }

        const editGroupBtn = target.closest('[data-sc-edit-group]');
        if (editGroupBtn) {
            event.preventDefault();
            openEditGroupModal(editGroupBtn.getAttribute('data-sc-edit-group') || '');
            return;
        }
    });

    // Escape schließt geöffnete .app-modal-overlay Modals
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        [modalCenter, modalAgents, modalDecom, modalGroup].forEach((m) => {
            if (m instanceof HTMLElement && m.style.display === 'flex') {
                hideAppModalOverlay(m);
            }
        });
    });
}

function initServicesAndBroadcasts() {
    const broadcastForm = document.getElementById('broadcast-form');
    const serviceForm = document.getElementById('service-form');
    const broadcastModal = document.getElementById('modal-broadcast-form');
    const serviceModal = document.getElementById('modal-service-form');

    const showAppModal = (modalEl, focusEl = null) => {
        if (!(modalEl instanceof HTMLElement)) {
            return;
        }
        modalEl.style.display = 'flex';
        if (focusEl instanceof HTMLElement) {
            focusEl.focus();
        }
    };

    if (broadcastForm instanceof HTMLFormElement) {
        const titleText = document.getElementById('broadcast-form-title-text');
        const bcTitle = document.getElementById('bc_title');
        const bcServiceId = document.getElementById('bc_service_id');
        const bcSeverity = document.getElementById('bc_severity');
        const bcStatus = document.getElementById('bc_status');
        const bcStartTime = document.getElementById('bc_start_time');
        const bcEndTime = document.getElementById('bc_end_time');
        const bcMessage = document.getElementById('bc_message');
        const bcPauseSla = document.getElementById('bc_pause_sla');
        const bcShowBanner = document.getElementById('bc_show_banner');
        const bcSubmitBtn = document.getElementById('bc_submit_btn');

        const resetBroadcastForm = () => {
            broadcastForm.action = '/admin/services/broadcast';
            broadcastForm.reset();
            syncFormSelects(broadcastForm);
            if (titleText) {
                titleText.textContent = t('admin_routing.broadcast_new_title');
            }
            if (bcSubmitBtn) {
                bcSubmitBtn.textContent = t('admin_routing.broadcast_publish_btn');
            }
        };

        document.querySelectorAll('[data-create-broadcast]').forEach((btn) => {
            if (btn.dataset.bcCreateBound === 'true') {
                return;
            }
            btn.dataset.bcCreateBound = 'true';
            btn.addEventListener('click', () => {
                resetBroadcastForm();
                showAppModal(broadcastModal, bcTitle);
            });
        });

        document.querySelectorAll('[data-edit-broadcast]').forEach((btn) => {
            if (btn.dataset.bcBound === 'true') {
                return;
            }
            btn.dataset.bcBound = 'true';

            btn.addEventListener('click', () => {
                let data = null;
                try {
                    data = JSON.parse(btn.getAttribute('data-edit-broadcast') || '{}');
                } catch {
                    return;
                }
                if (!data || !data.id) {
                    return;
                }

                broadcastForm.action = '/admin/services/broadcast/' + String(data.id);
                if (titleText) {
                    titleText.textContent = t('admin_routing.broadcast_edit_title', { id: data.id });
                }
                if (bcTitle instanceof HTMLInputElement) {
                    bcTitle.value = data.title || '';
                }
                if (bcServiceId instanceof HTMLSelectElement) {
                    bcServiceId.value = data.serviceId ? String(data.serviceId) : '';
                    syncSelectElement(bcServiceId);
                }
                if (bcSeverity instanceof HTMLSelectElement && data.severity) {
                    bcSeverity.value = String(data.severity);
                    syncSelectElement(bcSeverity);
                }
                if (bcStatus instanceof HTMLSelectElement && data.status) {
                    bcStatus.value = String(data.status);
                    syncSelectElement(bcStatus);
                }
                if (bcStartTime instanceof HTMLInputElement) {
                    bcStartTime.value = data.startTime || '';
                }
                if (bcEndTime instanceof HTMLInputElement) {
                    bcEndTime.value = data.endTime || '';
                }
                if (bcMessage instanceof HTMLTextAreaElement) {
                    bcMessage.value = data.message || '';
                }
                if (bcPauseSla instanceof HTMLInputElement) {
                    bcPauseSla.checked = Boolean(data.pauseSla);
                }
                if (bcShowBanner instanceof HTMLInputElement) {
                    bcShowBanner.checked = Boolean(data.showBannerInPortal);
                }
                if (bcSubmitBtn) {
                    bcSubmitBtn.textContent = t('admin_routing.save_changes');
                }
                showAppModal(broadcastModal, bcTitle);
            });
        });
    }

    if (serviceForm instanceof HTMLFormElement) {
        const srvTitleText = document.getElementById('service-form-title-text');
        const srvName = document.getElementById('srv_name');
        const srvCenterId = document.getElementById('srv_service_center_id');
        const srvDesc = document.getElementById('srv_description');
        const srvStatus = document.getElementById('srv_current_status');
        const srvCiId = document.getElementById('srv_ci_id');
        const srvOrder = document.getElementById('srv_display_order');
        const srvVisible = document.getElementById('srv_is_visible_public');
        const srvSubmitBtn = document.getElementById('srv_submit_btn');

        const resetServiceForm = () => {
            serviceForm.action = '/admin/services';
            serviceForm.reset();
            syncFormSelects(serviceForm);
            if (srvTitleText) {
                srvTitleText.textContent = t('admin_routing.service_new_title');
            }
            if (srvSubmitBtn) {
                srvSubmitBtn.textContent = t('admin_routing.service_save_btn');
            }
        };

        document.querySelectorAll('[data-create-service]').forEach((btn) => {
            if (btn.dataset.srvCreateBound === 'true') {
                return;
            }
            btn.dataset.srvCreateBound = 'true';
            btn.addEventListener('click', () => {
                resetServiceForm();
                showAppModal(serviceModal, srvName);
            });
        });

        document.querySelectorAll('[data-edit-service]').forEach((btn) => {
            if (btn.dataset.srvBound === 'true') {
                return;
            }
            btn.dataset.srvBound = 'true';

            btn.addEventListener('click', () => {
                let data = null;
                try {
                    data = JSON.parse(btn.getAttribute('data-edit-service') || '{}');
                } catch {
                    return;
                }
                if (!data || !data.id) {
                    return;
                }

                serviceForm.action = '/admin/services/' + String(data.id);
                if (srvTitleText) {
                    srvTitleText.textContent = t('admin_routing.service_edit_title', { id: data.id });
                }
                if (srvName instanceof HTMLInputElement) {
                    srvName.value = data.name || '';
                }
                if (srvCenterId instanceof HTMLSelectElement && data.serviceCenterId) {
                    srvCenterId.value = String(data.serviceCenterId);
                    syncSelectElement(srvCenterId);
                }
                if (srvDesc instanceof HTMLInputElement) {
                    srvDesc.value = data.description || '';
                }
                if (srvStatus instanceof HTMLSelectElement && data.currentStatus) {
                    srvStatus.value = String(data.currentStatus);
                    syncSelectElement(srvStatus);
                }
                if (srvCiId instanceof HTMLSelectElement) {
                    srvCiId.value = data.ciId ? String(data.ciId) : '';
                    syncSelectElement(srvCiId);
                }
                if (srvOrder instanceof HTMLInputElement) {
                    srvOrder.value = data.displayOrder !== undefined ? String(data.displayOrder) : '10';
                }
                if (srvVisible instanceof HTMLInputElement) {
                    srvVisible.checked = Boolean(data.isVisiblePublic);
                }
                if (srvSubmitBtn) {
                    srvSubmitBtn.textContent = t('admin_routing.save_changes');
                }
                showAppModal(serviceModal, srvName);
            });
        });
    }
}

function initRoutingRules() {
    const modalRule = document.getElementById('modal-routing-rule');
    const formRule = document.getElementById('form-routing-rule');
    const subtaskContainer = document.getElementById('subtask-templates-list');

    if (!(modalRule instanceof HTMLElement) || !(formRule instanceof HTMLFormElement) || !(subtaskContainer instanceof HTMLElement)) {
        return;
    }

    const headingEl = document.getElementById('modal-rule-heading');
    const editIdInput = document.getElementById('edit-rule-id');
    const nameInput = document.getElementById('rule-name');
    const priorityInput = document.getElementById('rule-priority');
    const activeCheckbox = document.getElementById('rule-active');
    const matchCatInput = document.getElementById('rule-match-category');
    const matchCatalogSelect = document.getElementById('rule-match-catalog');
    const targetCenterSelect = document.getElementById('rule-target-center');
    const targetAgentSelect = document.getElementById('rule-target-agent');
    const btnAddSubtask = document.getElementById('btn-add-subtask-row');
    const btnCreateRule = document.getElementById('btn-create-rule');

    function addSubtaskRow(title = '', group = '1st-Level Support') {
        const lineEl = document.createElement('div');
        lineEl.className = 'adm-rt-subtask-line';

        const titleField = document.createElement('input');
        titleField.type = 'text';
        titleField.name = 'subtask_title[]';
        titleField.className = 'form-control form-control-sm';
        titleField.placeholder = t('admin_routing.subtask_title_placeholder');
        titleField.required = true;
        titleField.value = title ? String(title) : '';

        const groupField = document.createElement('input');
        groupField.type = 'text';
        groupField.name = 'subtask_group[]';
        groupField.className = 'form-control form-control-sm';
        groupField.placeholder = t('admin_routing.subtask_group_placeholder');
        groupField.value = group ? String(group) : '';

        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'btn btn-outline btn-xs text-danger btn-remove-subtask';
        removeBtn.title = t('admin_routing.remove');
        removeBtn.setAttribute('aria-label', t('admin_routing.remove_subtask_aria'));
        removeBtn.innerHTML = REMOVE_ICON_SVG;
        removeBtn.addEventListener('click', () => {
            lineEl.remove();
        });

        lineEl.appendChild(titleField);
        lineEl.appendChild(groupField);
        lineEl.appendChild(removeBtn);
        subtaskContainer.appendChild(lineEl);
    }

    if (btnAddSubtask && btnAddSubtask.dataset.rtBound !== 'true') {
        btnAddSubtask.dataset.rtBound = 'true';
        btnAddSubtask.addEventListener('click', () => {
            addSubtaskRow('', '1st-Level Support');
        });
    }

    if (btnCreateRule && btnCreateRule.dataset.rtBound !== 'true') {
        btnCreateRule.dataset.rtBound = 'true';
        btnCreateRule.addEventListener('click', () => {
            if (headingEl) {
                headingEl.textContent = t('admin_routing.rule_new_title');
            }
            formRule.action = '/admin/routing/rules';
            if (editIdInput instanceof HTMLInputElement) editIdInput.value = '';
            if (nameInput instanceof HTMLInputElement) nameInput.value = '';
            if (priorityInput instanceof HTMLInputElement) priorityInput.value = '10';
            if (activeCheckbox instanceof HTMLInputElement) activeCheckbox.checked = true;
            if (matchCatInput instanceof HTMLInputElement) matchCatInput.value = '';
            if (matchCatalogSelect instanceof HTMLSelectElement) {
                matchCatalogSelect.value = '';
                syncSelectElement(matchCatalogSelect);
            }
            if (targetCenterSelect instanceof HTMLSelectElement) {
                targetCenterSelect.value = '';
                syncSelectElement(targetCenterSelect);
            }
            if (targetAgentSelect instanceof HTMLSelectElement) {
                targetAgentSelect.value = '';
                syncSelectElement(targetAgentSelect);
            }
            subtaskContainer.innerHTML = '';
            openOverlayModal(modalRule, 'rule-name');
        });
    }

    document.querySelectorAll('.btn-edit-rule').forEach((btn) => {
        if (btn.dataset.rtBound === 'true') {
            return;
        }
        btn.dataset.rtBound = 'true';

        btn.addEventListener('click', () => {
            let data = null;
            try {
                data = JSON.parse(btn.getAttribute('data-rule') || '{}');
            } catch {
                return;
            }
            if (!data || !data.id) {
                return;
            }

            if (headingEl) {
                headingEl.textContent = t('admin_routing.rule_edit_title', { name: String(data.name || '') });
            }
            formRule.action = '/admin/routing/rules/update';
            if (editIdInput instanceof HTMLInputElement) editIdInput.value = String(data.id);
            if (nameInput instanceof HTMLInputElement) nameInput.value = data.name || '';
            if (priorityInput instanceof HTMLInputElement) {
                priorityInput.value = String(data.priority_order || 10);
            }
            if (activeCheckbox instanceof HTMLInputElement) {
                activeCheckbox.checked = Boolean(data.is_active);
            }
            if (matchCatInput instanceof HTMLInputElement) {
                matchCatInput.value = data.match_category || '';
            }
            if (matchCatalogSelect instanceof HTMLSelectElement) {
                matchCatalogSelect.value = data.match_catalog_slug || '';
                syncSelectElement(matchCatalogSelect);
            }
            if (targetCenterSelect instanceof HTMLSelectElement) {
                targetCenterSelect.value = data.target_service_center_id ? String(data.target_service_center_id) : '';
                syncSelectElement(targetCenterSelect);
            }
            if (targetAgentSelect instanceof HTMLSelectElement) {
                targetAgentSelect.value = data.target_agent_id ? String(data.target_agent_id) : '';
                syncSelectElement(targetAgentSelect);
            }

            subtaskContainer.innerHTML = '';
            if (Array.isArray(data.subtask_templates) && data.subtask_templates.length > 0) {
                data.subtask_templates.forEach((tpl) => {
                    addSubtaskRow(tpl.title || '', tpl.assigned_group || '');
                });
            }

            openOverlayModal(modalRule, 'rule-name');
        });
    });
}

function initSlaProfilesAndHolidays() {
    const modalProfile = document.getElementById('modal-edit-profile');
    const is24x7Checkbox = document.getElementById('edit-is-24x7');
    const workingHoursBox = document.getElementById('working-hours-container');

    function toggleWorkingHours() {
        if (!(is24x7Checkbox instanceof HTMLInputElement) || !(workingHoursBox instanceof HTMLElement)) {
            return;
        }
        workingHoursBox.classList.toggle('adm-sla-hours-disabled', is24x7Checkbox.checked);
    }

    if (is24x7Checkbox instanceof HTMLInputElement && is24x7Checkbox.dataset.slaBound !== 'true') {
        is24x7Checkbox.dataset.slaBound = 'true';
        is24x7Checkbox.addEventListener('change', toggleWorkingHours);
    }

    if (modalProfile instanceof HTMLElement) {
        const profileTitleEl = document.getElementById('modal-profile-title');
        const profileIdInput = document.getElementById('edit-profile-id');
        const profileNameInput = document.getElementById('edit-profile-name');
        const responseMinInput = document.getElementById('edit-response-minutes');
        const resolutionMinInput = document.getElementById('edit-resolution-minutes');
        const warningPctInput = document.getElementById('edit-warning-threshold');
        const workStartInput = document.getElementById('edit-work-start');
        const workEndInput = document.getElementById('edit-work-end');
        const timezoneInput = document.getElementById('edit-timezone');
        const calendarInput = document.getElementById('edit-calendar-code');

        document.querySelectorAll('.btn-edit-profile').forEach((btn) => {
            if (btn.dataset.slaBound === 'true') {
                return;
            }
            btn.dataset.slaBound = 'true';

            btn.addEventListener('click', () => {
                let data = null;
                try {
                    data = JSON.parse(btn.getAttribute('data-profile') || '{}');
                } catch {
                    return;
                }
                if (!data || !data.id) {
                    return;
                }

                if (profileTitleEl) {
                    profileTitleEl.textContent = String(data.name || '') + ' (' + String(data.priority_label || '') + ')';
                }
                if (profileIdInput instanceof HTMLInputElement) profileIdInput.value = String(data.id);
                if (profileNameInput instanceof HTMLInputElement) profileNameInput.value = data.name || '';
                if (responseMinInput instanceof HTMLInputElement) {
                    responseMinInput.value = String(data.response_time_minutes ?? '');
                }
                if (resolutionMinInput instanceof HTMLInputElement) {
                    resolutionMinInput.value = String(data.resolution_time_minutes ?? '');
                }
                if (warningPctInput instanceof HTMLInputElement) {
                    warningPctInput.value = String(data.warning_threshold_percent ?? '');
                }
                if (workStartInput instanceof HTMLInputElement) {
                    workStartInput.value = data.work_start_time || '08:00';
                }
                if (workEndInput instanceof HTMLInputElement) {
                    workEndInput.value = data.work_end_time || '17:00';
                }
                if (timezoneInput instanceof HTMLInputElement) {
                    timezoneInput.value = data.timezone || 'Europe/Berlin';
                }
                if (calendarInput instanceof HTMLInputElement) {
                    calendarInput.value = data.calendar_code || 'DE-BUND';
                }
                if (is24x7Checkbox instanceof HTMLInputElement) {
                    is24x7Checkbox.checked = Boolean(data.is_24x7);
                }

                toggleWorkingHours();

                const bdays = Array.isArray(data.business_days)
                    ? data.business_days.map((d) => Number(d))
                    : [1, 2, 3, 4, 5];

                for (let day = 1; day <= 7; day++) {
                    const cb = document.getElementById('bday-' + String(day));
                    if (cb instanceof HTMLInputElement) {
                        cb.checked = bdays.includes(day);
                    }
                }

                openOverlayModal(modalProfile, 'edit-profile-name');
            });
        });
    }

    const modalHoliday = document.getElementById('modal-edit-holiday');
    if (modalHoliday instanceof HTMLElement) {
        const holidayIdInput = document.getElementById('edit-holiday-id');
        const holidayCalInput = document.getElementById('edit-holiday-calendar');
        const holidayDateInput = document.getElementById('edit-holiday-date');
        const holidayNameInput = document.getElementById('edit-holiday-name');
        const holidayHalfCheckbox = document.getElementById('edit-holiday-half');

        document.querySelectorAll('.btn-edit-holiday').forEach((btn) => {
            if (btn.dataset.slaHolidayBound === 'true') {
                return;
            }
            btn.dataset.slaHolidayBound = 'true';

            btn.addEventListener('click', () => {
                if (holidayIdInput instanceof HTMLInputElement) {
                    holidayIdInput.value = btn.getAttribute('data-id') || '';
                }
                if (holidayCalInput instanceof HTMLInputElement) {
                    holidayCalInput.value = btn.getAttribute('data-calendar') || 'DE-BUND';
                }
                if (holidayDateInput instanceof HTMLInputElement) {
                    holidayDateInput.value = btn.getAttribute('data-date') || '';
                }
                if (holidayNameInput instanceof HTMLInputElement) {
                    holidayNameInput.value = btn.getAttribute('data-name') || '';
                }
                if (holidayHalfCheckbox instanceof HTMLInputElement) {
                    holidayHalfCheckbox.checked = btn.getAttribute('data-half') === '1';
                }

                openOverlayModal(modalHoliday, 'edit-holiday-date');
            });
        });
    }
}

function bindGlobalDelegatedEvents() {
    if (globalListenersBound) {
        return;
    }
    globalListenersBound = true;

    document.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof Element)) {
            return;
        }

        const rtCloseBtn = target.closest('[data-rt-modal-close]');
        if (rtCloseBtn) {
            event.preventDefault();
            const modalId = rtCloseBtn.getAttribute('data-rt-modal-close') || '';
            const modalEl = modalId ? document.getElementById(modalId) : rtCloseBtn.closest('[data-rt-modal-overlay]');
            closeOverlayModal(modalEl);
            return;
        }

        const slaCloseBtn = target.closest('[data-sla-modal-close]');
        if (slaCloseBtn) {
            event.preventDefault();
            const modalId = slaCloseBtn.getAttribute('data-sla-modal-close') || '';
            const modalEl = modalId ? document.getElementById(modalId) : slaCloseBtn.closest('[data-sla-modal-overlay]');
            closeOverlayModal(modalEl);
            return;
        }

        if (target.hasAttribute('data-rt-modal-overlay') || target.hasAttribute('data-sla-modal-overlay')) {
            closeOverlayModal(target);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            document.querySelectorAll('[data-rt-modal-overlay], [data-sla-modal-overlay]').forEach((overlay) => {
                if (overlay instanceof HTMLElement && !overlay.classList.contains('is-hidden')) {
                    closeOverlayModal(overlay);
                }
            });
        }
    });
}

function initIncidentIntakeAreasAdmin() {
    const root = document.getElementById('admin-intake-areas-root');
    if (!root) return;

    const modal = document.getElementById('modal-intake-area');
    const form = document.getElementById('form-intake-area');
    if (!(modal instanceof HTMLElement) || !(form instanceof HTMLFormElement)) return;

    let areasMap = {};
    try {
        areasMap = JSON.parse(root.getAttribute('data-intake-areas') || '{}');
    } catch {
        areasMap = {};
    }

    const titleEl = document.getElementById('intake-area-modal-title');
    const nameInput = document.getElementById('ia_name');
    const slugInput = document.getElementById('ia_slug');
    const descInput = document.getElementById('ia_description');
    const iconSelect = document.getElementById('ia_icon');
    const scSelect = document.getElementById('ia_default_sc');
    const sortInput = document.getElementById('ia_sort_order');
    const activeSelect = document.getElementById('ia_is_active');
    const ciTypeChecks = form.querySelectorAll('input[data-ia-ci-type]');

    const openModal = () => {
        modal.style.display = modal.getAttribute('data-modal-display') || 'flex';
        if (nameInput instanceof HTMLInputElement) nameInput.focus();
    };

    root.addEventListener('click', (event) => {
        if (!(event.target instanceof Element)) return;

        const createBtn = event.target.closest('[data-intake-area-create="true"]');
        if (createBtn) {
            form.action = '/admin/incident-intake-areas';
            form.reset();
            if (titleEl) titleEl.textContent = t('admin_routing.intake_area_create_title', {}, 'Neuen Einstiegsbereich anlegen');
            if (iconSelect instanceof HTMLSelectElement) iconSelect.value = 'help-circle';
            if (scSelect instanceof HTMLSelectElement) scSelect.value = '';
            if (sortInput instanceof HTMLInputElement) sortInput.value = '100';
            if (activeSelect instanceof HTMLSelectElement) activeSelect.value = '1';
            ciTypeChecks.forEach((cb) => {
                if (cb instanceof HTMLInputElement) cb.checked = false;
            });
            openModal();
            return;
        }

        const editBtn = event.target.closest('[data-intake-area-edit]');
        if (editBtn) {
            const areaId = editBtn.getAttribute('data-intake-area-edit') || '';
            const area = areasMap[areaId];
            if (!area) return;

            form.action = `/admin/incident-intake-areas/${encodeURIComponent(areaId)}`;
            if (titleEl) {
                titleEl.textContent = t('admin_routing.intake_area_edit_title', { name: area.name || '' }, 'Einstiegsbereich bearbeiten');
            }
            if (nameInput instanceof HTMLInputElement) nameInput.value = area.name || '';
            if (slugInput instanceof HTMLInputElement) slugInput.value = area.slug || '';
            if (descInput instanceof HTMLInputElement) descInput.value = area.description || '';
            if (iconSelect instanceof HTMLSelectElement) iconSelect.value = area.icon || 'help-circle';
            if (scSelect instanceof HTMLSelectElement) scSelect.value = area.defaultServiceCenterId ? String(area.defaultServiceCenterId) : '';
            if (sortInput instanceof HTMLInputElement) sortInput.value = String(area.sortOrder ?? 100);
            if (activeSelect instanceof HTMLSelectElement) activeSelect.value = area.isActive ? '1' : '0';
            const selectedTypes = Array.isArray(area.ciTypes) ? area.ciTypes : [];
            ciTypeChecks.forEach((cb) => {
                if (cb instanceof HTMLInputElement) {
                    cb.checked = selectedTypes.includes(cb.value);
                }
            });
            openModal();
        }
    });
}

export function initAdminServiceRouting() {
    bindGlobalDelegatedEvents();
    initServiceCentersAdmin();
    initIncidentIntakeAreasAdmin();
    initServicesAndBroadcasts();
    initRoutingRules();
    initSlaProfilesAndHolidays();
}
