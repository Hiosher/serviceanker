/**
 * ServiceAnker – Systemeinstellungen & Dokumentations-Explorer (Teilpaket 6E)
 *
 * Kapselt sämtliche Client-Logik für:
 * - views/admin/settings/platform.php
 * - views/admin/settings/system.php
 * - views/admin/transitions/index.php
 * - views/admin/settings/documentation.php
 */
import { confirm as modalConfirm, toast } from './modal.js';
import { getLocale, t } from './i18n.js';
import { restoreDocExplorerScroll, saveDocExplorerScroll } from './scroll_restoration.js';

const SVG_ICONS = {
    checkCircle: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="icon icon-check-circle" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
    hourglass: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="icon icon-hourglass" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 22h14"/><path d="M5 2h14"/><path d="M17 22v-4.172a2 2 0 0 0-.586-1.414L12 12l-4.414 4.414A2 2 0 0 0 7 17.828V22"/><path d="M7 2v4.172a2 2 0 0 0 .586 1.414L12 12l4.414-4.414A2 2 0 0 0 17 6.172V2"/></svg>',
    statusDot: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" class="icon icon-status-dot"><circle cx="12" cy="12" r="6" fill="currentColor"/></svg>',
    unlock: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="icon icon-unlock" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 9.9-1"/></svg>',
    lock: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="icon icon-lock" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>',
    plug: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="icon icon-plug" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22v-5"/><path d="M9 8V2"/><path d="M15 2v6"/><path d="M18 8v5a6 6 0 0 1-12 0V8z"/></svg>',
    spinner: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="icon icon-spinner icon-spin" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>',
    copy: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="icon icon-copy" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>',
    refresh: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="icon icon-refresh" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>',
    warning: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="icon icon-warning" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
    externalLink: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="icon icon-external-link" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>',
};

function escapeHtmlText(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function getCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

function initProgressBars() {
    document.querySelectorAll('[data-progress-width]').forEach((bar) => {
        if (!(bar instanceof HTMLElement)) {
            return;
        }
        const pct = Math.min(100, Math.max(0, Number(bar.getAttribute('data-progress-width') || 0)));
        bar.style.width = `${pct}%`;
    });
}

function initDocExplorer() {
    const sidebar = document.querySelector('[data-doc-sidebar]');
    const catalogList = document.getElementById('doc-catalog-list');
    const filterInput = document.getElementById('doc-filter-input');
    const filterClearBtn = document.getElementById('doc-filter-clear');
    const filterEmptyEl = document.getElementById('doc-filter-empty');
    const totalBadge = document.getElementById('doc-total-count-badge');
    const sidebarToggleBtn = document.querySelector('[data-doc-sidebar-toggle]');
    const sidebarHeader = document.querySelector('[data-doc-sidebar-header]');

    const SIDEBAR_STORAGE_KEY = 'sa_doc_sidebar_collapsed_v1';
    const catalogMode = sidebar?.getAttribute('data-catalog-mode') || 'full';
    const CAT_STORAGE_KEY = `sa_doc_cats_v1_${catalogMode}`;
    const mobileMedia = window.matchMedia('(max-width: 992px)');

    function readStorageJson(key) {
        try {
            const raw = window.localStorage.getItem(key);
            if (!raw) {
                return {};
            }
            const parsed = JSON.parse(raw);
            return parsed && typeof parsed === 'object' ? parsed : {};
        } catch {
            return {};
        }
    }

    function writeStorage(key, value) {
        try {
            window.localStorage.setItem(key, value);
        } catch {
            // Ignoriere Speicherfehler (z. B. strikter Private-Mode)
        }
    }

    function setCategoryExpanded(group, expanded) {
        const toggle = group.querySelector('[data-doc-category-toggle]');
        const panel = group.querySelector('.doc-category-items');
        group.classList.toggle('is-collapsed', !expanded);
        if (toggle) {
            toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        }
        if (panel instanceof HTMLElement) {
            panel.hidden = !expanded;
        }
    }

    function isCategoryExpanded(group) {
        return !group.classList.contains('is-collapsed');
    }

    function syncSidebarToggleA11y() {
        if (!sidebar || !sidebarToggleBtn) {
            return;
        }
        const isCollapsed = mobileMedia.matches
            ? sidebar.classList.contains('is-mobile-collapsed')
            : sidebar.classList.contains('is-collapsed');
        const label = isCollapsed ? t('docs.sidebar_expand') : t('docs.sidebar_collapse');
        sidebarToggleBtn.setAttribute('aria-expanded', isCollapsed ? 'false' : 'true');
        sidebarToggleBtn.setAttribute('title', label);
        sidebarToggleBtn.setAttribute('aria-label', label);
    }

    function scrollActiveDocIntoSidebarView(options = {}) {
        if (!catalogList || !sidebar) {
            return;
        }
        const isCollapsed = mobileMedia.matches
            ? sidebar.classList.contains('is-mobile-collapsed')
            : sidebar.classList.contains('is-collapsed');
        if (isCollapsed) {
            return;
        }
        window.requestAnimationFrame(() => {
            restoreDocExplorerScroll(options);
        });
    }

    // 1. Gespeicherten Desktop-Zustand der Sidebar wiederherstellen
    if (sidebar) {
        try {
            if (window.localStorage.getItem(SIDEBAR_STORAGE_KEY) === '1') {
                sidebar.classList.add('is-collapsed');
            }
        } catch {
            // Ignoriere Speicherfehler
        }
        syncSidebarToggleA11y();

        const toggleSidebar = () => {
            if (mobileMedia.matches) {
                const wasExpanded = !sidebar.classList.contains('is-mobile-collapsed');
                if (wasExpanded) {
                    saveDocExplorerScroll();
                }
                sidebar.classList.toggle('is-mobile-collapsed');
            } else {
                const wasExpanded = !sidebar.classList.contains('is-collapsed');
                if (wasExpanded) {
                    saveDocExplorerScroll();
                }
                const nextCollapsed = !sidebar.classList.contains('is-collapsed');
                sidebar.classList.toggle('is-collapsed', nextCollapsed);
                writeStorage(SIDEBAR_STORAGE_KEY, nextCollapsed ? '1' : '0');
            }
            syncSidebarToggleA11y();
            scrollActiveDocIntoSidebarView();
        };

        if (sidebarToggleBtn) {
            sidebarToggleBtn.addEventListener('click', (event) => {
                event.stopPropagation();
                toggleSidebar();
            });
        }

        if (sidebarHeader) {
            sidebarHeader.addEventListener('click', () => {
                if (mobileMedia.matches) {
                    toggleSidebar();
                }
            });
        }

        if (typeof mobileMedia.addEventListener === 'function') {
            mobileMedia.addEventListener('change', syncSidebarToggleA11y);
        }
    }

    // 2. Einklappbare Kategorien initialisieren (Smart Defaults + localStorage + aktive Kategorie)
    const categoryGroups = catalogList
        ? Array.from(catalogList.querySelectorAll('.doc-category-group'))
        : [];
    const storedCategoryMap = readStorageJson(CAT_STORAGE_KEY);

    categoryGroups.forEach((group) => {
        const catKey = group.getAttribute('data-doc-category') || '';
        const defaultExpanded = group.getAttribute('data-default-expanded') === '1';
        const hasActive = group.getAttribute('data-has-active') === '1';

        let initialExpanded = defaultExpanded;
        if (hasActive) {
            initialExpanded = true;
        } else if (catKey && Object.prototype.hasOwnProperty.call(storedCategoryMap, catKey)) {
            initialExpanded = Boolean(storedCategoryMap[catKey]);
        }
        setCategoryExpanded(group, initialExpanded);

        const toggleBtn = group.querySelector('[data-doc-category-toggle]');
        if (toggleBtn) {
            toggleBtn.addEventListener('click', () => {
                const nextExpanded = !isCategoryExpanded(group);
                setCategoryExpanded(group, nextExpanded);

                // Während aktiver Suche den Benutzerspeicher nicht überschreiben
                const hasQuery = filterInput instanceof HTMLInputElement && filterInput.value.trim() !== '';
                if (!hasQuery && catKey) {
                    storedCategoryMap[catKey] = nextExpanded;
                    writeStorage(CAT_STORAGE_KEY, JSON.stringify(storedCategoryMap));
                    window.requestAnimationFrame(() => {
                        saveDocExplorerScroll();
                    });
                }
            });
        }
    });

    // 3. Scroll-Position & aktives Dokument in der Sidebar synchronisieren (auch bei Tab-Wechsel)
    scrollActiveDocIntoSidebarView();
    document.querySelectorAll('.tab-btn[data-tab="tab-documentation"]').forEach((tabBtn) => {
        tabBtn.addEventListener('click', () => {
            window.setTimeout(() => scrollActiveDocIntoSidebarView({ ensureActiveVisible: true }), 50);
        });
    });

    // 4. Live-Suche mit Auto-Expand, Zähler-Aktualisierung, Leerzustand & State-Restore
    if (filterInput instanceof HTMLInputElement && catalogList) {
        let preSearchStates = null;
        const totalDocsCount = Number(totalBadge?.getAttribute('data-total-count') || 0);

        const updateTotalBadge = (count, isFiltering) => {
            if (!totalBadge) {
                return;
            }
            if (isFiltering) {
                totalBadge.textContent = count === 1
                    ? t('docs.matches_count_one')
                    : t('docs.matches_count_other', { count });
            } else {
                totalBadge.textContent = totalDocsCount === 1
                    ? t('docs.files_count_one')
                    : t('docs.files_count_other', { count: totalDocsCount });
            }
        };

        const applyFilter = () => {
            const rawQuery = filterInput.value.toLowerCase().trim();
            const tokens = rawQuery === '' ? [] : rawQuery.split(/\s+/).filter(Boolean);
            const isFiltering = tokens.length > 0;

            if (filterClearBtn instanceof HTMLElement) {
                filterClearBtn.hidden = !isFiltering;
            }

            if (isFiltering && preSearchStates === null) {
                preSearchStates = new Map();
                categoryGroups.forEach((group) => {
                    preSearchStates.set(group, isCategoryExpanded(group));
                });
            }

            let totalVisible = 0;

            categoryGroups.forEach((group) => {
                const items = Array.from(group.querySelectorAll('.doc-item-link'));
                const countEl = group.querySelector('[data-doc-cat-count]');
                const catTotal = Number(countEl?.getAttribute('data-doc-cat-count') || items.length);
                let catVisible = 0;

                items.forEach((item) => {
                    if (!(item instanceof HTMLElement)) {
                        return;
                    }
                    if (!isFiltering) {
                        item.hidden = false;
                        catVisible++;
                        return;
                    }
                    const haystack = (item.getAttribute('data-name') || '').toLowerCase();
                    const matches = tokens.every((tok) => haystack.includes(tok));
                    item.hidden = !matches;
                    if (matches) {
                        catVisible++;
                    }
                });

                totalVisible += catVisible;

                if (isFiltering) {
                    group.hidden = catVisible === 0;
                    if (catVisible > 0) {
                        setCategoryExpanded(group, true);
                    }
                    if (countEl) {
                        countEl.textContent = catVisible === catTotal ? String(catVisible) : `${catVisible}/${catTotal}`;
                    }
                } else {
                    group.hidden = false;
                    if (countEl) {
                        countEl.textContent = String(catTotal);
                    }
                    if (preSearchStates && preSearchStates.has(group)) {
                        setCategoryExpanded(group, Boolean(preSearchStates.get(group)));
                    }
                }
            });

            const wasFiltering = preSearchStates !== null;
            if (!isFiltering) {
                preSearchStates = null;
            }

            if (filterEmptyEl instanceof HTMLElement) {
                filterEmptyEl.hidden = !isFiltering || totalVisible > 0;
            }

            updateTotalBadge(totalVisible, isFiltering);

            if (wasFiltering && !isFiltering) {
                restoreDocExplorerScroll();
                scrollActiveDocIntoSidebarView();
            }
        };

        filterInput.addEventListener('input', applyFilter);
        filterInput.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && filterInput.value !== '') {
                event.preventDefault();
                filterInput.value = '';
                applyFilter();
            }
        });

        if (filterClearBtn instanceof HTMLElement) {
            filterClearBtn.addEventListener('click', () => {
                filterInput.value = '';
                applyFilter();
                filterInput.focus();
            });
        }
    }

    document.querySelectorAll('[data-doc-scroll-top]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-doc-scroll-top') || '';
            const scrollEl = targetId ? document.getElementById(targetId) : null;
            if (scrollEl) {
                scrollEl.scrollTo({ top: 0, behavior: 'smooth' });
            }
        });
    });
}

function initInlineDrawers() {
    document.querySelectorAll('[data-adm-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-adm-toggle') || '';
            const drawer = targetId ? document.getElementById(targetId) : null;
            if (!drawer) {
                return;
            }
            const willOpen = drawer.classList.contains('is-hidden');
            drawer.classList.toggle('is-hidden', !willOpen);
            if (willOpen) {
                const firstInput = drawer.querySelector('input:not([type="hidden"]), textarea, select');
                if (firstInput instanceof HTMLElement) {
                    firstInput.focus();
                }
            }
        });
    });
}

function initStateMachineMatrix() {
    const form = document.getElementById('form-state-machine-settings');
    if (!form) {
        return;
    }

    let itilStaffMap = {};
    let itilReqMap = {};
    let flexStaffMap = {};
    let flexReqMap = {};

    try {
        itilStaffMap = JSON.parse(form.getAttribute('data-preset-itil-staff') || '{}');
        itilReqMap = JSON.parse(form.getAttribute('data-preset-itil-req') || '{}');
        flexStaffMap = JSON.parse(form.getAttribute('data-preset-flex-staff') || '{}');
        flexReqMap = JSON.parse(form.getAttribute('data-preset-flex-req') || '{}');
    } catch {
        // Sichere leere Fallbacks beibehalten
    }

    const cardItil = document.getElementById('card-mode-itil');
    const cardCustom = document.getElementById('card-mode-custom');
    const badge = document.getElementById('matrix-mode-hint-badge');

    function setModeUi(mode) {
        const isCustom = mode === 'custom';
        if (cardCustom) {
            cardCustom.classList.toggle('is-selected', isCustom);
        }
        if (cardItil) {
            cardItil.classList.toggle('is-selected', !isCustom);
        }
        if (badge) {
            badge.textContent = isCustom
                ? t('admin_settings.sm_mode_custom')
                : t('admin_settings.sm_mode_itil');
        }
    }

    function autoSwitchToCustomMode() {
        const customRadio = form.querySelector('input[name="mode"][value="custom"]');
        if (customRadio instanceof HTMLInputElement && !customRadio.checked) {
            customRadio.checked = true;
            setModeUi('custom');
        }
    }

    function applyTransitionPreset(presetName) {
        const staffMap = presetName === 'flexible' ? flexStaffMap : itilStaffMap;
        const reqMap = presetName === 'flexible' ? flexReqMap : itilReqMap;

        form.querySelectorAll('.sm-staff-checkbox').forEach((cb) => {
            if (!(cb instanceof HTMLInputElement)) {
                return;
            }
            const fromKey = cb.getAttribute('data-from') || '';
            const toKey = cb.getAttribute('data-to') || '';
            const allowed = Array.isArray(staffMap[fromKey]) ? staffMap[fromKey] : [];
            cb.checked = allowed.includes(toKey);
        });

        form.querySelectorAll('.sm-req-checkbox').forEach((cb) => {
            if (!(cb instanceof HTMLInputElement)) {
                return;
            }
            const fromKey = cb.getAttribute('data-from') || '';
            const toKey = cb.getAttribute('data-to') || '';
            const allowed = Array.isArray(reqMap[fromKey]) ? reqMap[fromKey] : [];
            cb.checked = allowed.includes(toKey);
        });

        if (presetName === 'flexible') {
            autoSwitchToCustomMode();
        }
    }

    form.querySelectorAll('input[name="mode"]').forEach((radio) => {
        radio.addEventListener('change', () => {
            if (radio instanceof HTMLInputElement && radio.checked) {
                setModeUi(radio.value);
            }
        });
    });

    form.querySelectorAll('.sm-staff-checkbox, .sm-req-checkbox, #sm-req-resolution, #sm-req-pending, #sm-req-reopen').forEach((cb) => {
        cb.addEventListener('change', autoSwitchToCustomMode);
    });

    form.querySelectorAll('[data-sm-preset]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const preset = btn.getAttribute('data-sm-preset') || 'itil';
            applyTransitionPreset(preset);
        });
    });
}

function initTicketAutoCloseSettings() {
    const form = document.getElementById('form-ticket-auto-close-settings');
    if (!form) {
        return;
    }

    const closeDaysInput = document.getElementById('ac-close-after-days');
    const warningCheckbox = document.getElementById('ac-warning-enabled');
    const warningDaysInput = document.getElementById('ac-warning-days-before');

    function syncWarningConstraints() {
        const closeDays = closeDaysInput instanceof HTMLInputElement
            ? Math.max(1, parseInt(closeDaysInput.value || '7', 10) || 7)
            : 7;
        const maxWarning = Math.max(1, closeDays - 1);

        if (warningCheckbox instanceof HTMLInputElement) {
            if (closeDays <= 1) {
                warningCheckbox.checked = false;
                warningCheckbox.disabled = true;
            } else {
                warningCheckbox.disabled = false;
            }
        }

        if (warningDaysInput instanceof HTMLInputElement) {
            warningDaysInput.max = String(maxWarning);
            const currentWarn = parseInt(warningDaysInput.value || '1', 10) || 1;
            if (currentWarn > maxWarning) {
                warningDaysInput.value = String(maxWarning);
            }
            const warnEnabled = warningCheckbox instanceof HTMLInputElement && warningCheckbox.checked && !warningCheckbox.disabled;
            warningDaysInput.disabled = !warnEnabled;
        }
    }

    if (closeDaysInput) {
        closeDaysInput.addEventListener('input', syncWarningConstraints);
        closeDaysInput.addEventListener('change', syncWarningConstraints);
    }
    if (warningCheckbox) {
        warningCheckbox.addEventListener('change', syncWarningConstraints);
    }
    syncWarningConstraints();

    // Ticket-Wiedervorlagen-Einstellungen (F-122): abhängige Schalter bei Deaktivierung sperren
    const fuEnabled = document.getElementById('fu-enabled');
    const fuMandatory = document.getElementById('fu-mandatory-on-pending');
    if (fuEnabled instanceof HTMLInputElement && fuMandatory instanceof HTMLInputElement) {
        const syncFuState = () => {
            if (!fuEnabled.checked) {
                fuMandatory.checked = false;
                fuMandatory.disabled = true;
            } else {
                fuMandatory.disabled = false;
            }
        };
        fuEnabled.addEventListener('change', syncFuState);
        syncFuState();
    }
}

function initTabsAndMaintenance() {
    let maintenancePollTimer = null;
    let isMaintenanceRequestInFlight = false;
    let isScheduleDirty = false;
    let lastKnownMaintenanceActive = null;
    let lastKnownScheduleInput = null;

    const scheduleBar = document.getElementById('maint-schedule-bar');
    const expectedEndInput = document.getElementById('maint-expected-end-at');
    const clearEtaBtn = document.getElementById('btn-maint-eta-clear');
    const saveScheduleBtn = document.getElementById('btn-maint-schedule-save');
    const defaultSaveScheduleHtml = saveScheduleBtn instanceof HTMLButtonElement ? saveScheduleBtn.innerHTML : '';

    function formatDateTimeLocalInTimezone(dateObj, timeZone) {
        if (timeZone) {
            try {
                const parts = new Intl.DateTimeFormat('en-CA', {
                    timeZone,
                    year: 'numeric',
                    month: '2-digit',
                    day: '2-digit',
                    hour: '2-digit',
                    minute: '2-digit',
                    hourCycle: 'h23',
                }).formatToParts(dateObj);
                const map = {};
                for (const p of parts) {
                    if (p.type !== 'literal') {
                        map[p.type] = p.value;
                    }
                }
                if (map.year && map.month && map.day && map.hour && map.minute) {
                    const hour = map.hour === '24' ? '00' : map.hour;
                    return `${map.year}-${map.month}-${map.day}T${hour}:${map.minute}`;
                }
            } catch {
                // Fallback auf Browser-Lokalzeit, falls die Zeitzone im Client nicht unterstützt wird
            }
        }
        const pad = (n) => String(n).padStart(2, '0');
        return `${dateObj.getFullYear()}-${pad(dateObj.getMonth() + 1)}-${pad(dateObj.getDate())}T${pad(dateObj.getHours())}:${pad(dateObj.getMinutes())}`;
    }

    function syncClearEtaButton() {
        if (clearEtaBtn && expectedEndInput instanceof HTMLInputElement) {
            clearEtaBtn.classList.toggle('is-hidden', expectedEndInput.value.trim() === '');
        }
    }

    function syncGlobalMaintenanceBanner(isActive, schedule) {
        const globalBanner = document.getElementById('global-maintenance-banner');
        if (globalBanner) {
            globalBanner.classList.toggle('is-hidden', !isActive);
        }
        const globalBannerEta = document.getElementById('global-maintenance-banner-eta');
        if (globalBannerEta) {
            const displayVal = typeof schedule?.expected_end_display === 'string' && schedule.expected_end_display !== ''
                ? schedule.expected_end_display
                : '';
            if (isActive && displayVal !== '') {
                const etaText = schedule?.is_overdue
                    ? t('admin_settings.maint_banner_eta_overdue', { datetime: displayVal })
                    : t('admin_settings.maint_banner_eta_until', { datetime: displayVal });
                globalBannerEta.textContent = ` · ${etaText}`;
                globalBannerEta.classList.remove('is-hidden');
            } else {
                globalBannerEta.textContent = '';
                globalBannerEta.classList.add('is-hidden');
            }
        }
    }

    function renderMaintenanceUi(data, { syncInput = false } = {}) {
        if (!data) {
            return;
        }

        const isActive = Boolean(data.maintenance_active);
        const schedule = data.schedule || {};
        const stateChanged = lastKnownMaintenanceActive !== null && lastKnownMaintenanceActive !== isActive;
        lastKnownMaintenanceActive = isActive;
        const serverInputVal = isActive && typeof schedule.expected_end_local_input === 'string'
            ? schedule.expected_end_local_input
            : '';
        const scheduleChanged = lastKnownScheduleInput !== null && lastKnownScheduleInput !== serverInputVal;
        lastKnownScheduleInput = serverInputVal;

        const banner = document.getElementById('maint-status-banner');
        const icon = document.getElementById('maint-status-icon');
        const headline = document.getElementById('maint-status-headline');
        const subline = document.getElementById('maint-status-subline');
        const etaMeta = document.getElementById('maint-eta-meta');
        const etaSummary = document.getElementById('maint-eta-summary');
        const toggleBtn = document.getElementById('btn-maint-toggle');
        const formAction = document.getElementById('maint-form-action');
        const tabBadge = document.getElementById('tab-maint-badge');
        const checkedAt = document.getElementById('maint-checked-at');

        if (checkedAt && data.checked_at) {
            checkedAt.textContent = data.checked_at;
        }

        if (tabBadge) {
            tabBadge.classList.toggle('is-hidden', !isActive);
        }

        if (scheduleBar && typeof schedule.display_timezone === 'string' && schedule.display_timezone !== '') {
            scheduleBar.setAttribute('data-display-timezone', schedule.display_timezone);
        }

        syncGlobalMaintenanceBanner(isActive, schedule);

        if (etaMeta && etaSummary) {
            etaMeta.classList.toggle('is-hidden', !isActive);
            if (isActive) {
                const displayVal = typeof schedule.expected_end_display === 'string' && schedule.expected_end_display !== ''
                    ? schedule.expected_end_display
                    : '';
                if (displayVal !== '') {
                    const overdueHtml = schedule.is_overdue
                        ? `<span class="badge badge-warning">${escapeHtmlText(t('admin_settings.maint_eta_overdue_badge'))}</span> `
                        : '';
                    etaSummary.innerHTML = overdueHtml + escapeHtmlText(
                        t('admin_settings.maint_eta_active_until', { datetime: displayVal })
                    );
                } else {
                    etaSummary.textContent = t('admin_settings.maint_eta_active_default');
                }
            }
        }

        if (saveScheduleBtn instanceof HTMLButtonElement) {
            saveScheduleBtn.classList.toggle('is-hidden', !isActive);
        }

        if (expectedEndInput instanceof HTMLInputElement) {
            const isInputFocused = document.activeElement === expectedEndInput;
            if (syncInput || ((stateChanged || scheduleChanged) && !isScheduleDirty && !isInputFocused)) {
                expectedEndInput.value = serverInputVal;
                isScheduleDirty = false;
                syncClearEtaButton();
            }
        }

        if (banner && icon && headline && subline) {
            banner.classList.remove('is-ready', 'is-draining', 'is-inactive');
            const flagHtml = '<code>/storage/maintenance.flag</code>';
            if (data.state === 'ready') {
                banner.classList.add('is-ready');
                icon.innerHTML = SVG_ICONS.checkCircle;
                headline.textContent = t('admin_settings.maint_ready_headline');
                subline.innerHTML = escapeHtmlText(
                    t('admin_settings.maint_ready_subline', { flag: '__MAINT_FLAG__' })
                ).replace('__MAINT_FLAG__', flagHtml);
            } else if (data.state === 'draining') {
                banner.classList.add('is-draining');
                icon.innerHTML = SVG_ICONS.hourglass;
                headline.textContent = t('admin_settings.maint_draining_headline');
                subline.innerHTML = escapeHtmlText(
                    t('admin_settings.maint_draining_subline', { flag: '__MAINT_FLAG__' })
                ).replace('__MAINT_FLAG__', flagHtml);
            } else {
                banner.classList.add('is-inactive');
                icon.innerHTML = SVG_ICONS.statusDot;
                headline.textContent = t('admin_settings.maint_inactive_headline');
                subline.textContent = t('admin_settings.maint_inactive_subline');
            }
        }

        if (toggleBtn && formAction instanceof HTMLInputElement) {
            if (data.maintenance_active) {
                formAction.value = 'disable';
                toggleBtn.className = 'btn btn-primary';
                toggleBtn.innerHTML = `${SVG_ICONS.unlock} ${escapeHtmlText(t('admin_settings.maint_btn_disable'))}`;
            } else {
                formAction.value = 'enable';
                toggleBtn.className = 'btn btn-danger';
                toggleBtn.innerHTML = `${SVG_ICONS.lock} ${escapeHtmlText(t('admin_settings.maint_btn_enable'))}`;
            }
        }

        const workersBadge = document.getElementById('maint-workers-badge');
        const workersTbody = document.getElementById('maint-workers-tbody');
        if (workersBadge && data.workers) {
            const wCount = Number(data.workers.active_count || 0);
            const wErrCount = Number(data.workers.error_count || 0);
            if (wErrCount > 0) {
                workersBadge.className = 'badge badge-danger';
                workersBadge.textContent = t('admin_settings.maint_count_error', { count: wErrCount });
            } else if (wCount > 0) {
                workersBadge.className = 'badge badge-warning';
                workersBadge.textContent = t('admin_settings.maint_count_active', { count: wCount });
            } else {
                workersBadge.className = 'badge badge-success';
                workersBadge.textContent = t('admin_settings.maint_workers_idle');
            }
        }
        if (workersTbody && data.workers && Array.isArray(data.workers.items)) {
            workersTbody.innerHTML = data.workers.items.map((w) => `
                <tr>
                    <td>${escapeHtmlText(w.name)}</td>
                    <td class="text-mono text-muted">${escapeHtmlText(w.last_activity || t('admin_settings.maint_never'))}</td>
                    <td class="text-right">
                        ${w.lock_error
                            ? `<span class="badge badge-danger" title="${escapeHtmlText(w.lock_error)}">${SVG_ICONS.warning} ${escapeHtmlText(t('admin_settings.maint_lock_error'))}</span>`
                            : (w.is_running
                                ? `<span class="badge badge-warning">${SVG_ICONS.hourglass} ${escapeHtmlText(t('admin_settings.maint_working'))}</span>`
                                : `<span class="badge badge-success">${escapeHtmlText(t('admin_settings.maint_idle'))}</span>`)}
                    </td>
                </tr>
            `).join('');
        }

        const queuesBadge = document.getElementById('maint-queues-badge');
        const queuesList = document.getElementById('maint-queues-list');
        const qInProg = Number(data.queues?.in_progress_count || 0) + Number(data.cli_processes?.active_count || 0);
        if (queuesBadge) {
            queuesBadge.className = 'badge ' + (qInProg === 0 ? 'badge-success' : 'badge-warning');
            queuesBadge.textContent =
                qInProg === 0
                    ? t('admin_settings.maint_queues_idle')
                    : t('admin_settings.maint_queues_busy', { count: qInProg });
        }
        const formatCliProcHtml = (count) =>
            count > 0
                ? `<strong class="text-warning">${escapeHtmlText(
                      count === 1
                          ? t('admin_settings.maint_cli_proc_one')
                          : t('admin_settings.maint_cli_proc_other', { count })
                  )}</strong>`
                : `<span class="text-success">${escapeHtmlText(t('admin_settings.maint_cli_proc_none'))}</span>`;
        if (queuesList && Array.isArray(data.queues?.items)) {
            const cCount = Number(data.cli_processes?.active_count || 0);
            const queueRowsHtml = data.queues.items.map((q) => {
                const inProg = Number(q.in_progress || 0);
                const staleInProg = Number(q.stale_in_progress || 0);
                const queued = Number(q.queued || 0);
                const rawUrl = typeof q.manage_url === 'string' ? q.manage_url : '';
                const safeUrl = rawUrl.startsWith('/') && !rawUrl.startsWith('//') && !rawUrl.startsWith('/\\') && !rawUrl.toLowerCase().startsWith('/%5c') ? rawUrl : '';
                return `
                    <div class="adm-set-kv-row">
                        <span>${escapeHtmlText(q.name)}</span>
                        <span class="adm-set-queue-status">
                            ${inProg > 0
                                ? `<strong class="text-warning">${escapeHtmlText(t('admin_settings.maint_queue_sending', { count: inProg }))}</strong>`
                                : `<span class="text-success">${escapeHtmlText(t('admin_settings.maint_queue_zero_processing'))}</span>`}
                            ${staleInProg > 0
                                ? `<span class="badge badge-warning">${escapeHtmlText(t('admin_settings.maint_queue_stale_badge', { count: staleInProg }))}</span>`
                                : ''}
                            <span class="text-muted">${escapeHtmlText(t('admin_settings.maint_queue_waiting', { count: queued }))}</span>
                            ${inProg > 0 && safeUrl !== ''
                                ? `<a href="${escapeHtmlText(safeUrl)}" class="btn btn-xs btn-outline">${escapeHtmlText(t('admin_settings.maint_queue_open'))}</a>`
                                : ''}
                        </span>
                    </div>
                `;
            }).join('');
            const cliRowHtml = `
                <div class="adm-set-kv-row">
                    <span>${escapeHtmlText(t('admin_settings.maint_cli_proc_label'))}</span>
                    <span id="maint-cli-proc-count">
                        ${formatCliProcHtml(cCount)}
                    </span>
                </div>
            `;
            queuesList.innerHTML = queueRowsHtml + cliRowHtml;
        } else {
            const cliProcCount = document.getElementById('maint-cli-proc-count');
            if (cliProcCount && data.cli_processes) {
                const cCount = Number(data.cli_processes.active_count || 0);
                cliProcCount.innerHTML = formatCliProcHtml(cCount);
            }
        }

        const staleRecoveryBox = document.getElementById('maint-stale-recovery-box');
        const staleRecoveryText = document.getElementById('maint-stale-recovery-text');
        const staleTotal = Number(data.queues?.stale_in_progress_count || 0);
        if (staleRecoveryBox) {
            staleRecoveryBox.classList.toggle('is-hidden', staleTotal <= 0);
        }
        if (staleRecoveryText && staleTotal > 0) {
            staleRecoveryText.textContent = staleTotal === 1
                ? t('admin_settings.maint_recover_stale_hint_one')
                : t('admin_settings.maint_recover_stale_hint_other', { count: staleTotal });
        }

        const dbBadge = document.getElementById('maint-db-badge');
        const dbDetail = document.getElementById('maint-db-detail');
        const locksDetail = document.getElementById('maint-locks-detail');
        const dbCount = Number(data.database?.active_count || 0);
        const locksCount = Number(data.ticket_locks?.active_count || 0);
        if (dbBadge) {
            dbBadge.className = 'badge ' + ((dbCount + locksCount) === 0 ? 'badge-success' : 'badge-warning');
            dbBadge.textContent =
                (dbCount + locksCount) === 0
                    ? t('admin_settings.maint_idle')
                    : t('admin_settings.maint_count_active', { count: dbCount + locksCount });
        }
        if (dbDetail) {
            dbDetail.innerHTML = dbCount > 0
                ? `<strong class="text-warning">${escapeHtmlText(t('admin_settings.maint_count_active', { count: dbCount }))}</strong>`
                : `<span class="text-success">${escapeHtmlText(t('admin_settings.maint_db_zero'))}</span>`;
        }
        if (locksDetail) {
            locksDetail.innerHTML = locksCount > 0
                ? `<strong class="text-warning">${escapeHtmlText(
                      locksCount === 1
                          ? t('admin_settings.maint_locks_active_one')
                          : t('admin_settings.maint_locks_active_other', { count: locksCount })
                  )}</strong>`
                : `<span class="text-success">${escapeHtmlText(t('admin_settings.maint_locks_zero'))}</span>`;
        }
    }

    async function refreshMaintenanceStatus(manual = false) {
        if (!manual && isMaintenanceRequestInFlight) {
            return null;
        }
        try {
            const res = await fetch('/api/admin/maintenance/status', {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const json = await res.json().catch(() => null);
            if (!res.ok || !json || !json.success || !json.data) {
                const errMsg = json?.error?.message || `HTTP ${res.status}`;
                if (manual) {
                    toast.error(t('admin_settings.maint_check_failed', { error: errMsg }));
                }
                return null;
            }
            renderMaintenanceUi(json.data);
            if (manual) {
                const blockersCount = Number(json.data.blockers_count || 0);
                if (blockersCount === 0) {
                    toast.success(t('admin_settings.maint_check_all_idle'));
                } else {
                    toast.warning(
                        blockersCount === 1
                            ? t('admin_settings.maint_check_blockers_one')
                            : t('admin_settings.maint_check_blockers_other', { count: blockersCount })
                    );
                }
            }
            return json.data;
        } catch (err) {
            if (manual) {
                toast.error(
                    t('admin_settings.maint_check_network_error', {
                        error: err?.message || t('admin_settings.connection_failed'),
                    })
                );
            }
            return null;
        }
    }

    function updateMaintenancePolling() {
        const maintTab = document.getElementById('tab-maintenance');
        const isVisible = Boolean(maintTab && maintTab.classList.contains('active'));
        if (isVisible) {
            if (!maintenancePollTimer) {
                refreshMaintenanceStatus(false);
                maintenancePollTimer = setInterval(() => refreshMaintenanceStatus(false), 2000);
            }
        } else if (maintenancePollTimer) {
            clearInterval(maintenancePollTimer);
            maintenancePollTimer = null;
        }
    }

    const refreshBtn = document.getElementById('btn-maint-refresh');
    if (refreshBtn instanceof HTMLButtonElement) {
        const defaultRefreshHtml = refreshBtn.innerHTML;
        refreshBtn.addEventListener('click', async () => {
            if (isMaintenanceRequestInFlight) {
                return;
            }
            isMaintenanceRequestInFlight = true;
            refreshBtn.disabled = true;
            refreshBtn.innerHTML = `${SVG_ICONS.spinner} ${escapeHtmlText(t('admin_settings.maint_checking'))}`;
            try {
                await refreshMaintenanceStatus(true);
            } finally {
                refreshBtn.innerHTML = defaultRefreshHtml;
                refreshBtn.disabled = false;
                isMaintenanceRequestInFlight = false;
            }
        });
    }

    if (expectedEndInput instanceof HTMLInputElement) {
        syncClearEtaButton();
        const markDirty = () => {
            isScheduleDirty = true;
            syncClearEtaButton();
        };
        expectedEndInput.addEventListener('input', markDirty);
        expectedEndInput.addEventListener('change', markDirty);
        expectedEndInput.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter') {
                return;
            }
            event.preventDefault();
            const formActionEl = document.getElementById('maint-form-action');
            if (formActionEl instanceof HTMLInputElement && formActionEl.value === 'disable') {
                submitMaintenanceSchedule();
            }
        });
    }

    document.querySelectorAll('[data-maint-eta-preset]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!(expectedEndInput instanceof HTMLInputElement)) {
                return;
            }
            const minutes = Number(btn.getAttribute('data-maint-eta-preset') || 0);
            if (!Number.isFinite(minutes) || minutes <= 0) {
                return;
            }
            const displayTz = scheduleBar?.getAttribute('data-display-timezone') || '';
            const targetDate = new Date(Date.now() + minutes * 60 * 1000);
            expectedEndInput.value = formatDateTimeLocalInTimezone(targetDate, displayTz);
            isScheduleDirty = true;
            syncClearEtaButton();
        });
    });

    if (clearEtaBtn instanceof HTMLButtonElement) {
        clearEtaBtn.addEventListener('click', () => {
            if (!(expectedEndInput instanceof HTMLInputElement)) {
                return;
            }
            expectedEndInput.value = '';
            isScheduleDirty = true;
            syncClearEtaButton();
        });
    }

    async function submitMaintenanceSchedule() {
        if (isMaintenanceRequestInFlight) {
            return;
        }
        const expectedEndValue = expectedEndInput instanceof HTMLInputElement ? expectedEndInput.value.trim() : '';

        isMaintenanceRequestInFlight = true;
        if (saveScheduleBtn instanceof HTMLButtonElement) {
            saveScheduleBtn.disabled = true;
            saveScheduleBtn.innerHTML = `${SVG_ICONS.spinner} ${escapeHtmlText(t('admin_settings.maint_saving_schedule'))}`;
        }

        try {
            const res = await fetch('/api/admin/maintenance/schedule', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': getCsrfToken(),
                },
                body: JSON.stringify({
                    expected_end_at: expectedEndValue !== '' ? expectedEndValue : null,
                }),
            });
            const json = await res.json().catch(() => null);
            if (!res.ok || !json || !json.success || !json.data) {
                const errMsg = json?.error?.message || `HTTP ${res.status}`;
                toast.error(t('admin_settings.maint_schedule_failed', { error: errMsg }));
                if (res.status === 422 && expectedEndInput instanceof HTMLInputElement) {
                    expectedEndInput.focus();
                }
                return;
            }

            renderMaintenanceUi(json.data, { syncInput: true });

            const updatedDisplay = typeof json.data.schedule?.expected_end_display === 'string'
                ? json.data.schedule.expected_end_display
                : '';
            if (updatedDisplay !== '') {
                toast.success(t('admin_settings.maint_schedule_updated', { datetime: updatedDisplay }));
            } else {
                toast.success(t('admin_settings.maint_schedule_cleared'));
            }
        } catch (err) {
            toast.error(
                t('admin_settings.maint_schedule_network_error', {
                    error: err?.message || t('admin_settings.connection_failed'),
                })
            );
        } finally {
            if (saveScheduleBtn instanceof HTMLButtonElement) {
                saveScheduleBtn.innerHTML = defaultSaveScheduleHtml;
                saveScheduleBtn.disabled = false;
            }
            isMaintenanceRequestInFlight = false;
        }
    }

    if (saveScheduleBtn instanceof HTMLButtonElement) {
        saveScheduleBtn.addEventListener('click', (event) => {
            event.preventDefault();
            submitMaintenanceSchedule();
        });
    }

    const maintForm = document.getElementById('maint-toggle-form');
    if (maintForm instanceof HTMLFormElement) {
        maintForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (event.submitter instanceof HTMLElement && event.submitter.id === 'btn-maint-schedule-save') {
                await submitMaintenanceSchedule();
                return;
            }
            if (isMaintenanceRequestInFlight) {
                return;
            }

            const formActionEl = document.getElementById('maint-form-action');
            const formAction = formActionEl instanceof HTMLInputElement ? formActionEl.value : 'enable';
            const shouldEnable = formAction !== 'disable';
            const toggleBtn = document.getElementById('btn-maint-toggle');
            const endpoint = shouldEnable
                ? '/api/admin/maintenance/enable'
                : '/api/admin/maintenance/disable';
            const expectedEndValue = expectedEndInput instanceof HTMLInputElement ? expectedEndInput.value.trim() : '';
            const requestBody = shouldEnable
                ? { expected_end_at: expectedEndValue !== '' ? expectedEndValue : null }
                : {};

            isMaintenanceRequestInFlight = true;
            const prevToggleHtml = toggleBtn instanceof HTMLButtonElement ? toggleBtn.innerHTML : '';
            if (toggleBtn instanceof HTMLButtonElement) {
                toggleBtn.disabled = true;
                toggleBtn.innerHTML = `${SVG_ICONS.spinner} ${escapeHtmlText(
                    shouldEnable ? t('admin_settings.maint_enabling') : t('admin_settings.maint_disabling')
                )}`;
            }

            try {
                const res = await fetch(endpoint, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-Token': getCsrfToken(),
                    },
                    body: JSON.stringify(requestBody),
                });
                const json = await res.json().catch(() => null);
                if (!res.ok || !json || !json.success || !json.data) {
                    const errMsg = json?.error?.message || `HTTP ${res.status}`;
                    toast.error(t('admin_settings.maint_toggle_failed', { error: errMsg }));
                    if (toggleBtn instanceof HTMLButtonElement) {
                        toggleBtn.innerHTML = prevToggleHtml;
                    }
                    if (res.status === 422 && expectedEndInput instanceof HTMLInputElement) {
                        expectedEndInput.focus();
                    }
                    return;
                }

                renderMaintenanceUi(json.data, { syncInput: true });

                const activeNow = Boolean(json.data.maintenance_active);
                if (shouldEnable && !activeNow) {
                    toast.error(t('admin_settings.maint_enable_perm_error'));
                } else if (!shouldEnable && activeNow) {
                    toast.error(t('admin_settings.maint_disable_perm_error'));
                } else if (shouldEnable) {
                    const enabledDisplay = typeof json.data.schedule?.expected_end_display === 'string'
                        ? json.data.schedule.expected_end_display
                        : '';
                    if (enabledDisplay !== '') {
                        toast.success(t('admin_settings.maint_enabled_until_success', { datetime: enabledDisplay }));
                    } else {
                        toast.success(t('admin_settings.maint_enabled_success'));
                    }
                } else {
                    toast.success(t('admin_settings.maint_disabled_success'));
                }
            } catch (err) {
                toast.error(
                    t('admin_settings.maint_toggle_network_error', {
                        error: err?.message || t('admin_settings.connection_failed'),
                    })
                );
                if (toggleBtn instanceof HTMLButtonElement) {
                    toggleBtn.innerHTML = prevToggleHtml;
                }
            } finally {
                if (toggleBtn instanceof HTMLButtonElement) {
                    toggleBtn.disabled = false;
                }
                isMaintenanceRequestInFlight = false;
            }
        });
    }

    const recoverStaleBtn = document.getElementById('btn-maint-recover-stale');
    if (recoverStaleBtn instanceof HTMLButtonElement) {
        const defaultRecoverHtml = recoverStaleBtn.innerHTML;
        recoverStaleBtn.addEventListener('click', async () => {
            if (isMaintenanceRequestInFlight) {
                return;
            }

            const ok = await modalConfirm(
                t('admin_settings.maint_recover_stale_confirm_msg'),
                {
                    title: t('admin_settings.maint_recover_stale_confirm_title'),
                    type: 'warning',
                    confirmText: t('admin_settings.maint_recover_stale_confirm_btn'),
                }
            );
            if (!ok) {
                return;
            }

            isMaintenanceRequestInFlight = true;
            recoverStaleBtn.disabled = true;
            recoverStaleBtn.innerHTML = `${SVG_ICONS.spinner} ${escapeHtmlText(t('admin_settings.maint_recovering_stale'))}`;

            try {
                const res = await fetch('/api/admin/maintenance/recover-stale-queues', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-Token': getCsrfToken(),
                    },
                    body: JSON.stringify({}),
                });
                const json = await res.json().catch(() => null);
                if (!res.ok || !json || !json.success || !json.data) {
                    const errMsg = json?.error?.message || `HTTP ${res.status}`;
                    toast.error(t('admin_settings.maint_recover_stale_failed', { error: errMsg }));
                    return;
                }

                if (json.data.status) {
                    renderMaintenanceUi(json.data.status);
                }

                const recoveredCount = Number(json.data.recovery?.recovered_total || 0);
                if (recoveredCount === 1) {
                    toast.success(t('admin_settings.maint_recover_stale_success_one'));
                } else if (recoveredCount > 1) {
                    toast.success(t('admin_settings.maint_recover_stale_success_other', { count: recoveredCount }));
                } else {
                    toast.info(t('admin_settings.maint_recover_stale_none'));
                }
            } catch (err) {
                toast.error(
                    t('admin_settings.maint_recover_stale_network_error', {
                        error: err?.message || t('admin_settings.connection_failed'),
                    })
                );
            } finally {
                recoverStaleBtn.innerHTML = defaultRecoverHtml;
                recoverStaleBtn.disabled = false;
                isMaintenanceRequestInFlight = false;
            }
        });
    }

    function activateSettingsTab(targetTab) {
        if (!targetTab) {
            return;
        }
        document.querySelectorAll('.tab-btn[data-tab]').forEach((b) => {
            b.classList.toggle('active', b.getAttribute('data-tab') === targetTab);
        });
        document.querySelectorAll('.tab-content').forEach((c) => {
            c.classList.toggle('active', c.id === targetTab);
        });

        const tabKey = targetTab.replace(/^tab-/, '');
        const url = new URL(window.location.href);
        url.searchParams.set('tab', tabKey);
        window.history.replaceState({}, '', url.toString());

        updateMaintenancePolling();
        document.dispatchEvent(new CustomEvent('sa:settings-tab-changed', { detail: { tab: tabKey } }));
    }

    document.querySelectorAll('.tab-btn[data-tab]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetTab = btn.getAttribute('data-tab') || '';
            activateSettingsTab(targetTab);
        });
    });

    document.querySelectorAll('[data-switch-tab]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetTab = btn.getAttribute('data-switch-tab') || '';
            activateSettingsTab(targetTab);
        });
    });

    updateMaintenancePolling();
}

function initHardeningGenerator() {
    const form = document.getElementById('hardening-generator-form');
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    const migBox = document.getElementById('gen-box-migrator');
    const migPassBox = document.getElementById('gen-box-migrator-pass');
    const audBox = document.getElementById('gen-box-auditor');
    const audPassBox = document.getElementById('gen-box-auditor-pass');
    const envSelect = document.getElementById('gen-environment');
    const driverSelect = document.getElementById('gen-driver');
    const hostInput = document.getElementById('gen-host');
    const hostLabel = document.getElementById('gen-host-label');
    const envTabsEl = document.getElementById('hardening-env-tabs');
    const envWarningsEl = document.getElementById('hardening-env-warnings');
    const envStepsEl = document.getElementById('hardening-env-steps');

    let userEditedHost = false;
    let currentInstructions = {};

    function getDefaultHostOrSchema(driver, envKey) {
        if (driver === 'pgsql') return 'public';
        if (driver === 'sqlsrv') return 'dbo';
        return envKey.startsWith('docker') ? '%' : 'localhost';
    }

    function syncHostOrSchemaField(syncValue = true) {
        if (!(driverSelect instanceof HTMLSelectElement) || !(hostInput instanceof HTMLInputElement)) {
            return;
        }
        const driver = driverSelect.value || 'mysql';
        let envKey = envSelect instanceof HTMLSelectElement ? envSelect.value : 'docker_local';

        // Integrierte Compose-DB ('local-db') unterstützt ausschließlich MySQL
        if (driver !== 'mysql' && envKey === 'docker_local' && envSelect instanceof HTMLSelectElement) {
            envSelect.value = 'docker_external';
            envKey = 'docker_external';
        }

        if (hostLabel) {
            hostLabel.textContent =
                driver === 'mysql'
                    ? t('admin_settings.hardening_host_label_mysql')
                    : t('admin_settings.hardening_host_label_schema');
        }
        hostInput.placeholder = driver === 'mysql'
            ? t('admin_settings.hardening_host_placeholder_mysql')
            : (driver === 'sqlsrv' ? 'dbo' : 'public');

        if (!syncValue) {
            return;
        }

        const cur = hostInput.value.trim();
        const isAutoValue = cur === '' || ['%', 'localhost', '127.0.0.1', 'public', 'dbo'].includes(cur);
        if (!userEditedHost || isAutoValue) {
            hostInput.value = getDefaultHostOrSchema(driver, envKey);
            userEditedHost = false;
        }
    }

    function copyTextToClipboard(text) {
        if (!text) return;
        navigator.clipboard.writeText(text).then(() => {
            toast.success(t('admin_settings.copied_to_clipboard'));
        });
    }

    function renderCommandBlock(command, altLabel, altCommand) {
        let html = '';
        const copyLabel = escapeHtmlText(t('admin_settings.copy'));
        if (command) {
            html += `
                <div class="adm-set-env-cmd-row">
                    <pre class="adm-set-env-cmd-code"><code>${escapeHtmlText(command)}</code></pre>
                    <button type="button" class="btn btn-outline btn-sm" data-copy-cmd="${escapeHtmlText(command)}">
                        ${SVG_ICONS.copy} ${copyLabel}
                    </button>
                </div>
            `;
        }
        if (altCommand) {
            html += `
                <div class="adm-set-env-alt-label">${escapeHtmlText(altLabel || t('admin_settings.hardening_alternative'))}</div>
                <div class="adm-set-env-cmd-row">
                    <pre class="adm-set-env-cmd-code"><code>${escapeHtmlText(altCommand)}</code></pre>
                    <button type="button" class="btn btn-outline btn-sm" data-copy-cmd="${escapeHtmlText(altCommand)}">
                        ${SVG_ICONS.copy} ${copyLabel}
                    </button>
                </div>
            `;
        }
        return html;
    }

    function renderHardeningInstructions(activeEnvKey) {
        if (!envTabsEl || !envWarningsEl || !envStepsEl) {
            return;
        }
        const envKeys = Object.keys(currentInstructions);
        if (envKeys.length === 0) {
            return;
        }
        const resolvedKey = currentInstructions[activeEnvKey] ? activeEnvKey : envKeys[0];
        const activeData = currentInstructions[resolvedKey];

        envTabsEl.innerHTML = envKeys.map((key) => {
            const item = currentInstructions[key];
            const isActive = key === resolvedKey;
            return `<button type="button" role="tab" class="adm-set-env-tab ${isActive ? 'active' : ''}" aria-selected="${isActive ? 'true' : 'false'}" data-hardening-env="${escapeHtmlText(key)}">${escapeHtmlText(item.label)}</button>`;
        }).join('');

        envTabsEl.querySelectorAll('[data-hardening-env]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const targetEnv = btn.getAttribute('data-hardening-env') || '';
                if (targetEnv) {
                    renderHardeningInstructions(targetEnv);
                }
            });
        });

        const warnings = Array.isArray(activeData.warnings) ? activeData.warnings : [];
        envWarningsEl.classList.toggle('is-hidden', warnings.length === 0);
        envWarningsEl.innerHTML = warnings.map((w) => `
            <div class="adm-set-env-warning">
                ${SVG_ICONS.warning}
                <span>${escapeHtmlText(w)}</span>
            </div>
        `).join('');

        const steps = Array.isArray(activeData.steps) ? activeData.steps : [];
        envStepsEl.innerHTML = steps.map((step) => `
            <div class="adm-set-env-step">
                <strong class="adm-set-env-step-title">${escapeHtmlText(step.title)}</strong>
                <div class="adm-set-env-step-desc">${escapeHtmlText(step.description)}</div>
                ${renderCommandBlock(step.command, step.alt_label, step.alt_command)}
            </div>
        `).join('');

        envStepsEl.querySelectorAll('[data-copy-cmd]').forEach((btn) => {
            btn.addEventListener('click', () => {
                copyTextToClipboard(btn.getAttribute('data-copy-cmd') || '');
            });
        });
    }

    if (hostInput instanceof HTMLInputElement) {
        hostInput.addEventListener('input', () => {
            userEditedHost = hostInput.value.trim() !== '';
        });
    }
    if (driverSelect instanceof HTMLSelectElement) {
        driverSelect.addEventListener('change', () => syncHostOrSchemaField(true));
    }
    if (envSelect instanceof HTMLSelectElement) {
        envSelect.addEventListener('change', () => syncHostOrSchemaField(true));
    }
    syncHostOrSchemaField(false);

    function syncTierFields(tier) {
        const showMig = tier !== 'a';
        const showAud = tier === 'c';
        if (migBox) migBox.classList.toggle('is-hidden', !showMig);
        if (migPassBox) migPassBox.classList.toggle('is-hidden', !showMig);
        if (audBox) audBox.classList.toggle('is-hidden', !showAud);
        if (audPassBox) audPassBox.classList.toggle('is-hidden', !showAud);
    }

    form.querySelectorAll('input[name="target_tier"]').forEach((radio) => {
        radio.addEventListener('change', () => {
            if (radio instanceof HTMLInputElement && radio.checked) {
                syncTierFields(radio.value);
            }
        });
    });

    const initialTierRadio = form.querySelector('input[name="target_tier"]:checked');
    if (initialTierRadio instanceof HTMLInputElement) {
        syncTierFields(initialTierRadio.value);
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const tierRadio = form.querySelector('input[name="target_tier"]:checked');
        const tier = tierRadio instanceof HTMLInputElement ? tierRadio.value : 'b';
        const environment = envSelect instanceof HTMLSelectElement ? envSelect.value : 'docker_local';
        const driver = driverSelect instanceof HTMLSelectElement ? driverSelect.value : 'mysql';
        const database = document.getElementById('gen-database')?.value.trim() || 'serviceanker';
        const appUser = document.getElementById('gen-app-user')?.value.trim() || 'serviceanker_app';
        const appPass = document.getElementById('gen-app-pass')?.value || '';
        const migUser = document.getElementById('gen-mig-user')?.value.trim() || 'serviceanker_migrator';
        const migPass = document.getElementById('gen-mig-pass')?.value || '';
        const audUser = document.getElementById('gen-aud-user')?.value.trim() || 'serviceanker_auditor';
        const audPass = document.getElementById('gen-aud-pass')?.value || '';
        const rawHostOrSchema = hostInput instanceof HTMLInputElement ? hostInput.value.trim() : '';
        const host = driver === 'mysql' ? (rawHostOrSchema || getDefaultHostOrSchema('mysql', environment)) : '%';
        const schema = driver === 'mysql' ? 'public' : (rawHostOrSchema || getDefaultHostOrSchema(driver, environment));

        const submitBtn = form.querySelector('button[type="submit"]');
        if (submitBtn instanceof HTMLButtonElement) {
            submitBtn.disabled = true;
        }

        try {
            const res = await fetch('/api/admin/database/generate-grants', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-Token': getCsrfToken(),
                },
                body: JSON.stringify({
                    tier,
                    environment,
                    driver,
                    database,
                    app_user: appUser,
                    app_pass: appPass,
                    migrator_user: migUser,
                    migrator_pass: migPass,
                    auditor_user: audUser,
                    auditor_pass: audPass,
                    host,
                    schema,
                }),
            });

            const json = await res.json();
            if (json.success && json.data) {
                const resultsArea = document.getElementById('hardening-results-area');
                const sqlOut = document.getElementById('hardening-sql-output');
                const envOut = document.getElementById('hardening-env-output');
                const summary = document.getElementById('hardening-tier-summary');

                if (resultsArea) resultsArea.classList.remove('is-hidden');
                if (sqlOut instanceof HTMLTextAreaElement) sqlOut.value = json.data.sql || '';
                if (envOut instanceof HTMLTextAreaElement) envOut.value = json.data.env_snippet || '';
                if (summary) {
                    summary.innerHTML = `<strong>${escapeHtmlText(json.data.tier_label)}:</strong> ${escapeHtmlText(json.data.summary)}`;
                }

                currentInstructions = json.data.instructions || {};
                renderHardeningInstructions(json.data.environment || environment);
            } else {
                toast.error(
                    t('admin_settings.error_prefix', {
                        message: json.error?.message || json.message || t('admin_settings.unknown_error'),
                    })
                );
            }
        } catch (err) {
            toast.error(
                t('admin_settings.network_error_prefix', {
                    message: err?.message || t('admin_settings.connection_failed'),
                })
            );
        } finally {
            if (submitBtn instanceof HTMLButtonElement) {
                submitBtn.disabled = false;
            }
        }
    });

    document.querySelectorAll('[data-copy-hardening]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-copy-hardening') || '';
            const el = targetId ? document.getElementById(targetId) : null;
            if (!(el instanceof HTMLTextAreaElement) || !el.value) {
                return;
            }
            copyTextToClipboard(el.value);
        });
    });

    const downloadBtn = document.getElementById('btn-download-hardening-sql');
    if (downloadBtn) {
        downloadBtn.addEventListener('click', () => {
            const sqlEl = document.getElementById('hardening-sql-output');
            const sql = sqlEl instanceof HTMLTextAreaElement ? sqlEl.value : '';
            if (!sql) {
                return;
            }
            const blob = new Blob([sql], { type: 'text/plain;charset=utf-8' });
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = 'serviceanker_grants.sql';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(a.href);
        });
    }

    const verifyBtn = document.getElementById('btn-verify-hardening');
    if (verifyBtn instanceof HTMLButtonElement) {
        verifyBtn.addEventListener('click', async () => {
            const box = document.getElementById('hardening-verification-box');
            const list = document.getElementById('hardening-checks-list');
            if (!box || !list) {
                return;
            }

            box.classList.remove('is-hidden');
            verifyBtn.disabled = true;
            list.innerHTML = `<div class="text-muted">${SVG_ICONS.spinner} ${escapeHtmlText(t('admin_settings.hardening_running_checks'))}</div>`;

            try {
                const res = await fetch('/api/admin/database/verify-hardening', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-Token': getCsrfToken(),
                    },
                });

                const json = await res.json();
                if (json.success && json.data) {
                    const checks = Array.isArray(json.data.checks) ? json.data.checks : [];
                    if (checks.length === 0) {
                        list.innerHTML = `<div class="text-muted">${escapeHtmlText(t('admin_settings.hardening_no_results'))}</div>`;
                        return;
                    }

                    list.innerHTML = checks.map((c) => {
                        let badgeClass = 'badge-success';
                        let badgeText = t('admin_settings.hardening_status_ok');
                        let itemMod = 'is-ok';

                        if (c.status === 'warning') {
                            badgeClass = 'badge-warning';
                            badgeText = t('admin_settings.hardening_status_warning');
                            itemMod = 'is-warning';
                        } else if (c.status === 'fail') {
                            badgeClass = 'badge-danger';
                            badgeText = t('admin_settings.hardening_status_fail');
                            itemMod = 'is-fail';
                        } else if (c.status === 'info') {
                            badgeClass = 'badge-info';
                            badgeText = t('admin_settings.hardening_status_info');
                            itemMod = 'is-info';
                        }

                        return `
                            <div class="adm-set-check-item ${itemMod}">
                                <div class="flex-between">
                                    <strong>${escapeHtmlText(c.title)}</strong>
                                    <span class="badge ${badgeClass}">${escapeHtmlText(badgeText)}</span>
                                </div>
                                <div>${escapeHtmlText(c.message)}</div>
                                ${c.details ? `<div class="adm-set-check-detail text-mono">${escapeHtmlText(c.details)}</div>` : ''}
                            </div>
                        `;
                    }).join('');
                } else {
                    list.innerHTML = `<div class="text-danger">${escapeHtmlText(
                        t('admin_settings.hardening_verify_error', {
                            message: json.error?.message || json.message || t('admin_settings.unknown_error'),
                        })
                    )}</div>`;
                }
            } catch (err) {
                list.innerHTML = `<div class="text-danger">${escapeHtmlText(
                    t('admin_settings.network_error_prefix', {
                        message: err?.message || t('admin_settings.connection_failed'),
                    })
                )}</div>`;
            } finally {
                verifyBtn.disabled = false;
            }
        });
    }
}

function initDatabaseMigrationWizard() {
    const migForm = document.getElementById('db-migration-form');
    if (!(migForm instanceof HTMLFormElement)) {
        return;
    }

    migForm.addEventListener('submit', (e) => e.preventDefault());

    const driverSelect = document.getElementById('target-driver');
    const portInput = document.getElementById('target-port');
    const portHint = document.getElementById('port-hint');
    const sqlsrvOpt = document.getElementById('sqlsrv-options');
    const pgsqlOpt = document.getElementById('pgsql-options');

    function updateDriverDefaults(driver) {
        if (!(portInput instanceof HTMLInputElement)) {
            return;
        }
        if (driver === 'sqlsrv') {
            portInput.value = '1433';
            if (portHint) portHint.textContent = t('admin_settings.mig_port_hint_sqlsrv');
            if (sqlsrvOpt) sqlsrvOpt.classList.remove('is-hidden');
            if (pgsqlOpt) pgsqlOpt.classList.add('is-hidden');
        } else if (driver === 'pgsql') {
            portInput.value = '5432';
            if (portHint) portHint.textContent = t('admin_settings.mig_port_hint_pgsql');
            if (sqlsrvOpt) sqlsrvOpt.classList.add('is-hidden');
            if (pgsqlOpt) pgsqlOpt.classList.remove('is-hidden');
        } else {
            portInput.value = '3306';
            if (portHint) portHint.textContent = t('admin_settings.mig_port_hint_mysql');
            if (sqlsrvOpt) sqlsrvOpt.classList.add('is-hidden');
            if (pgsqlOpt) pgsqlOpt.classList.add('is-hidden');
        }
    }

    if (driverSelect instanceof HTMLSelectElement) {
        driverSelect.addEventListener('change', () => {
            updateDriverDefaults(driverSelect.value);
        });
    }

    function getMigrationConfig() {
        return {
            driver: document.getElementById('target-driver')?.value || 'sqlsrv',
            host: document.getElementById('target-host')?.value.trim() || '',
            port: document.getElementById('target-port')?.value.trim() || '1433',
            database: document.getElementById('target-database')?.value.trim() || '',
            username: document.getElementById('target-username')?.value.trim() || '',
            password: document.getElementById('target-password')?.value || '',
            trust_server_certificate: document.getElementById('sqlsrv-trust-cert')?.checked ?? true,
            encrypt: document.getElementById('sqlsrv-encrypt')?.checked ?? true,
            ssl_mode: document.getElementById('pgsql-ssl-mode')?.value ?? 'prefer',
        };
    }

    function logToConsole(msg) {
        const consoleBox = document.getElementById('migration-console-log');
        if (!consoleBox) {
            return;
        }
        const now = new Date().toISOString().substring(11, 19);
        consoleBox.textContent += `[${now}] ${msg}\n`;
        consoleBox.scrollTop = consoleBox.scrollHeight;
    }

    function showBanner(type, message) {
        const b = document.getElementById('migration-alert');
        if (!b) {
            return;
        }
        const alertClass = type === 'success'
            ? 'alert-success'
            : (type === 'warning' ? 'alert-warning' : 'alert-danger');
        b.className = `alert ${alertClass} mb-lg`;
        b.textContent = message;
    }

    const testBtn = document.getElementById('btn-test-conn');
    const startBtn = document.getElementById('btn-start-mig');

    if (testBtn instanceof HTMLButtonElement) {
        testBtn.addEventListener('click', async () => {
            const cfg = getMigrationConfig();
            if (!cfg.host || !cfg.database || !cfg.username) {
                showBanner('error', t('admin_settings.mig_missing_fields'));
                return;
            }

            testBtn.disabled = true;
            testBtn.textContent = t('admin_settings.mig_testing_conn');

            try {
                const res = await fetch('/api/admin/database/test-connection', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': getCsrfToken(),
                    },
                    body: JSON.stringify(cfg),
                });

                const data = await res.json();
                if (data.success) {
                    showBanner(
                        'success',
                        t('admin_settings.mig_conn_success', { version: data.data?.server_version || 'OK' })
                    );
                    if (startBtn instanceof HTMLButtonElement) startBtn.disabled = false;
                } else {
                    showBanner(
                        'error',
                        t('admin_settings.mig_conn_error', {
                            message: data.error?.message || t('admin_settings.unknown_error'),
                        })
                    );
                    if (startBtn instanceof HTMLButtonElement) startBtn.disabled = true;
                }
            } catch (err) {
                showBanner(
                    'error',
                    t('admin_settings.mig_conn_network_error', {
                        message: err?.message || t('admin_settings.connection_failed'),
                    })
                );
                if (startBtn instanceof HTMLButtonElement) startBtn.disabled = true;
            } finally {
                testBtn.disabled = false;
                testBtn.innerHTML = `${SVG_ICONS.plug} ${escapeHtmlText(t('admin_settings.mig_btn_test_conn'))}`;
            }
        });
    }

    if (startBtn instanceof HTMLButtonElement) {
        startBtn.addEventListener('click', async () => {
            const ok = await modalConfirm(
                t('admin_settings.mig_confirm_msg'),
                {
                    title: t('admin_settings.mig_confirm_title'),
                    type: 'warning',
                    confirmText: t('admin_settings.mig_confirm_btn'),
                }
            );

            if (!ok) {
                return;
            }

            const cfg = getMigrationConfig();
            const csrfToken = getCsrfToken();

            const progressCard = document.getElementById('migration-progress-card');
            const progressBar = document.getElementById('migration-progress-bar');
            const phaseLabel = document.getElementById('progress-phase-label');
            const percentLabel = document.getElementById('progress-percent-label');
            const detailLabel = document.getElementById('progress-detail-label');
            const consoleBox = document.getElementById('migration-console-log');

            if (progressCard) progressCard.classList.remove('is-hidden');
            if (consoleBox) consoleBox.textContent = '';
            if (testBtn instanceof HTMLButtonElement) testBtn.disabled = true;
            startBtn.disabled = true;

            try {
                if (phaseLabel) phaseLabel.textContent = t('admin_settings.mig_step1_label');
                logToConsole(t('admin_settings.mig_step1_log'));

                const startRes = await fetch('/api/admin/database/start-migration', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
                    body: JSON.stringify({ target: cfg }),
                });
                const startData = await startRes.json();
                if (!startData.success) {
                    throw new Error(startData.error?.message || t('admin_settings.mig_start_error'));
                }

                const tables = Array.isArray(startData.data?.tables) ? startData.data.tables : [];
                logToConsole(t('admin_settings.mig_step1_done_log', { count: tables.length }));

                if (phaseLabel) phaseLabel.textContent = t('admin_settings.mig_step2_label');
                if (progressBar instanceof HTMLElement) progressBar.style.width = '10%';
                if (percentLabel) percentLabel.textContent = '10%';
                logToConsole(t('admin_settings.mig_step2_log', { driver: cfg.driver }));

                const ddlRes = await fetch('/api/admin/database/migrate-schema', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
                    body: JSON.stringify({ target: cfg }),
                });
                const ddlData = await ddlRes.json();
                if (!ddlData.success) {
                    throw new Error(ddlData.error?.message || t('admin_settings.mig_schema_error'));
                }

                logToConsole(t('admin_settings.mig_step2_done_log', { count: ddlData.data?.executed?.length || 0 }));

                if (phaseLabel) phaseLabel.textContent = t('admin_settings.mig_step3_label');
                let tableIndex = 0;

                for (const tbl of tables) {
                    tableIndex++;
                    let offset = 0;
                    let finished = false;

                    while (!finished) {
                        const chunkRes = await fetch('/api/admin/database/transfer-chunk', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
                            body: JSON.stringify({ target: cfg, table: tbl, offset, limit: 500 }),
                        });

                        const cData = await chunkRes.json();
                        if (!cData.success) {
                            throw new Error(cData.error?.message || t('admin_settings.mig_table_error', { table: tbl }));
                        }

                        const info = cData.data;
                        offset += info.transferred;
                        finished = Boolean(info.is_finished);

                        const overallPercent = Math.min(85, Math.round(10 + (tableIndex / Math.max(1, tables.length)) * 75));
                        if (progressBar instanceof HTMLElement) progressBar.style.width = `${overallPercent}%`;
                        if (percentLabel) percentLabel.textContent = `${overallPercent}%`;
                        if (detailLabel) {
                            detailLabel.textContent = t('admin_settings.mig_chunk_detail', {
                                table: tbl,
                                offset,
                                total: info.total,
                            });
                        }
                        logToConsole(
                            t('admin_settings.mig_chunk_log', {
                                table: tbl,
                                offset,
                                total: info.total,
                            })
                        );
                    }
                }

                if (phaseLabel) phaseLabel.textContent = t('admin_settings.mig_step4_label');
                if (progressBar instanceof HTMLElement) progressBar.style.width = '95%';
                if (percentLabel) percentLabel.textContent = '95%';
                logToConsole(t('admin_settings.mig_step4_log'));

                const finalRes = await fetch('/api/admin/database/finalize', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
                    body: JSON.stringify({ target: cfg }),
                });
                const fData = await finalRes.json();
                if (!fData.success) {
                    throw new Error(fData.error?.message || t('admin_settings.mig_finalize_error'));
                }

                if (progressBar instanceof HTMLElement) progressBar.style.width = '100%';
                if (percentLabel) percentLabel.textContent = '100%';
                if (phaseLabel) phaseLabel.textContent = t('admin_settings.mig_step5_label');

                const envWritten = fData.data?.env_written !== false;
                const isDockerEnv = Boolean(fData.data?.is_docker) || migForm.getAttribute('data-is-docker') === '1';
                const nextAction = fData.data?.next_action || '';

                logToConsole(
                    t('admin_settings.mig_step5_log', {
                        envStatus: envWritten
                            ? t('admin_settings.mig_env_updated')
                            : t('admin_settings.mig_env_not_writable'),
                    })
                );
                if (nextAction) {
                    logToConsole(t('admin_settings.mig_next_step_log', { action: nextAction }));
                }

                if (!envWritten || isDockerEnv) {
                    const bannerType = envWritten ? 'success' : 'warning';
                    const msg = fData.data?.message || t('admin_settings.mig_docker_done_fallback');
                    showBanner(bannerType, msg);
                } else {
                    showBanner('success', t('admin_settings.mig_done_reload'));
                    setTimeout(() => {
                        window.ServiceAnker?.preserveScroll?.();
                        window.location.reload();
                    }, 3000);
                }
            } catch (err) {
                const msg = err?.message || t('admin_settings.unknown_error');
                logToConsole(t('admin_settings.mig_abort_log', { message: msg }));
                showBanner('error', t('admin_settings.mig_abort_banner', { message: msg }));
                if (phaseLabel) phaseLabel.textContent = t('admin_settings.mig_abort_phase');
                if (testBtn instanceof HTMLButtonElement) testBtn.disabled = false;
            }
        });
    }

    const cancelBtn = document.getElementById('btn-cancel-mig');
    if (cancelBtn instanceof HTMLButtonElement) {
        cancelBtn.addEventListener('click', async () => {
            const ok = await modalConfirm(
                t('admin_settings.mig_cancel_confirm_msg'),
                {
                    title: t('admin_settings.mig_cancel_confirm_title'),
                    type: 'warning',
                    confirmText: t('admin_settings.mig_cancel_confirm_btn'),
                }
            );
            if (!ok) {
                return;
            }

            try {
                const res = await fetch('/api/admin/database/cancel', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': getCsrfToken() },
                });
                const data = await res.json();
                toast.success(data.data?.message || t('admin_settings.mig_cancel_success'));
                setTimeout(() => {
                    window.ServiceAnker?.preserveScroll?.();
                    window.location.reload();
                }, 800);
            } catch (err) {
                toast.error(
                    t('admin_settings.error_prefix', {
                        message: err?.message || t('admin_settings.connection_failed'),
                    })
                );
            }
        });
    }
}

function initBrandingSettings() {
    const brandForm = document.getElementById('form-branding-settings');
    if (!brandForm) {
        return;
    }

    if (brandForm.dataset.demoLocked === '1') {
        brandForm.addEventListener('submit', (event) => {
            event.preventDefault();
        });
        return;
    }

    const nameInput = document.getElementById('brand-name-input');
    if (nameInput instanceof HTMLInputElement) {
        nameInput.addEventListener('input', () => {
            const val = nameInput.value.trim() || 'ServiceAnker';
            document.querySelectorAll('[data-preview-brand-name]').forEach((el) => {
                el.textContent = val;
            });
        });
    }

    brandForm.querySelectorAll('[data-brand-file-input]').forEach((input) => {
        if (!(input instanceof HTMLInputElement)) {
            return;
        }
        const slot = input.getAttribute('data-brand-file-input') || '';
        const stage = brandForm.querySelector(`[data-brand-preview-stage="${slot}"]`);
        if (!stage) {
            return;
        }

        input.addEventListener('change', () => {
            const file = input.files?.[0];
            if (!file) {
                return;
            }
            const reader = new FileReader();
            reader.onload = () => {
                if (typeof reader.result !== 'string') {
                    return;
                }
                const img = document.createElement('img');
                img.src = reader.result;
                img.alt = slot;
                img.className = slot === 'favicon' ? 'branding-preview-img is-favicon' : 'branding-preview-img';
                stage.innerHTML = '';
                stage.appendChild(img);
            };
            reader.readAsDataURL(file);
        });
    });
}

function initAppearanceSettings() {
    const form = document.getElementById('form-appearance-settings');
    if (!form) {
        return;
    }

    const CORE_KEYS = [
        'primary',
        'text_on_primary',
        'bg_body',
        'bg_surface',
        'text_main',
        'bg_sidebar',
        'text_sidebar_main',
    ];

    const OVERRIDE_GROUPS = {
        surfaces: ['bg_surface_elevated', 'bg_surface_hover', 'bg_surface_stripe'],
        borders_forms: ['border_color', 'bg_input', 'border_input', 'border_input_hover'],
        typography: ['text_secondary', 'text_muted', 'text_sidebar_muted'],
        navigation: ['bg_sidebar_elevated', 'border_sidebar', 'bg_topbar', 'border_topbar', 'text_topbar'],
        primary_accents: ['primary_hover', 'primary_light', 'primary_subtle', 'primary_border', 'primary_text_strong'],
    };

    const OVERRIDE_KEYS = Object.values(OVERRIDE_GROUPS).flat();

    const TOKEN_TO_CSS_VAR = {
        primary: '--primary',
        text_on_primary: '--text-on-primary',
        bg_body: '--bg-body',
        bg_surface: '--bg-surface',
        text_main: '--text-main',
        bg_sidebar: '--bg-sidebar',
        text_sidebar_main: '--text-sidebar-main',
        bg_surface_elevated: '--bg-surface-elevated',
        bg_surface_hover: '--bg-surface-hover',
        bg_surface_stripe: '--bg-surface-stripe',
        border_color: '--border-color',
        bg_input: '--bg-input',
        border_input: '--border-input',
        border_input_hover: '--border-input-hover',
        text_secondary: '--text-secondary',
        text_muted: '--text-muted',
        text_sidebar_muted: '--text-sidebar-muted',
        bg_sidebar_elevated: '--bg-sidebar-elevated',
        border_sidebar: '--border-sidebar',
        bg_topbar: '--bg-topbar',
        border_topbar: '--border-topbar',
        text_topbar: '--text-topbar',
        primary_hover: '--primary-hover',
        primary_light: '--primary-light',
        primary_subtle: '--primary-subtle',
        primary_border: '--primary-border',
        primary_text_strong: '--primary-text-strong',
    };

    const PAGE_PREVIEW_PROPS = [
        ...Object.values(TOKEN_TO_CSS_VAR),
        '--bg-disabled',
        '--text-topbar-muted',
        '--swatch-custom-primary',
        '--swatch-custom-sidebar',
        '--swatch-custom-text',
        '--swatch-custom-sidebar-text',
        '--swatch-custom-on-primary',
    ];

    const customPanel = document.getElementById('custom-color-scheme-panel');
    const resetPreviewBtn = document.getElementById('btn-reset-appearance-preview');
    const defaultColorsBtn = document.getElementById('btn-custom-colors-default');
    const activeBadge = document.getElementById('appearance-active-scheme-badge');
    const darkSyncInput = document.getElementById('studio-dark-sync-input');
    const darkSyncBadge = document.getElementById('studio-dark-sync-badge');
    const darkMoodSelect = document.getElementById('studio-dark-mood-select');
    const deriveDarkBtn = document.getElementById('btn-derive-dark-from-light');
    const presetSelect = document.getElementById('studio-preset-select');
    const applyPresetBtn = document.getElementById('btn-studio-apply-preset');
    const importBtn = document.getElementById('btn-studio-import-json');
    const importFileInput = document.getElementById('studio-json-import-file');
    const livePageToggle = document.getElementById('studio-live-page-toggle');
    const previewGrid = document.getElementById('studio-preview-grid');

    let studioPresets = {};
    try {
        studioPresets = JSON.parse(form.getAttribute('data-studio-presets') || '{}');
    } catch {
        studioPresets = {};
    }

    let activeEditMode = 'light';
    let temporaryThemeOverrideActive = false;
    let savedUserDataTheme = document.documentElement.getAttribute('data-theme') || 'system';
    let savedUserResolvedTheme = document.documentElement.getAttribute('data-resolved-theme') || '';
    const savedSidebarToneLight = document.documentElement.getAttribute('data-sidebar-tone-light') || 'dark';
    const savedSidebarToneDark = document.documentElement.getAttribute('data-sidebar-tone-dark') || 'dark';

    function isValidHex(val) {
        return /^#[0-9a-fA-F]{6}$/.test((val || '').trim());
    }

    function normalizeHex(val, fallback) {
        const trimmed = String(val || '').trim().toLowerCase();
        const prefixed = trimmed && !trimmed.startsWith('#') ? '#' + trimmed : trimmed;
        return isValidHex(prefixed) ? prefixed : fallback;
    }

    function hexToRgb(hex) {
        const clean = normalizeHex(hex, '#000000').replace('#', '');
        return [
            parseInt(clean.substring(0, 2), 16),
            parseInt(clean.substring(2, 4), 16),
            parseInt(clean.substring(4, 6), 16),
        ];
    }

    function rgbToHex(r, g, b) {
        const clamp = (n) => Math.max(0, Math.min(255, Math.round(n)));
        return (
            '#' +
            [clamp(r), clamp(g), clamp(b)]
                .map((c) => c.toString(16).padStart(2, '0'))
                .join('')
        );
    }

    function mixColors(hex1, hex2, weight) {
        const w = Math.max(0, Math.min(1, weight));
        const [r1, g1, b1] = hexToRgb(hex1);
        const [r2, g2, b2] = hexToRgb(hex2);
        return rgbToHex(
            r1 * (1 - w) + r2 * w,
            g1 * (1 - w) + g2 * w,
            b1 * (1 - w) + b2 * w
        );
    }

    function adjustBrightness(hex, percent) {
        if (percent >= 0) {
            return mixColors(hex, '#ffffff', percent / 100);
        }
        return mixColors(hex, '#000000', Math.abs(percent) / 100);
    }

    function relativeLuminance(hex) {
        const [r, g, b] = hexToRgb(hex).map((v) => {
            const c = v / 255;
            return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
        });
        return 0.2126 * r + 0.7152 * g + 0.0722 * b;
    }

    function contrastRatio(hex1, hex2) {
        const l1 = relativeLuminance(hex1);
        const l2 = relativeLuminance(hex2);
        return (Math.max(l1, l2) + 0.05) / (Math.min(l1, l2) + 0.05);
    }

    function isDarkModeActiveOnPage() {
        const resolved = document.documentElement.getAttribute('data-resolved-theme');
        if (resolved === 'dark' || resolved === 'light') {
            return resolved === 'dark';
        }
        const explicit = document.documentElement.getAttribute('data-theme');
        if (explicit === 'dark') return true;
        if (explicit === 'light') return false;
        return typeof window.matchMedia === 'function' && window.matchMedia('(prefers-color-scheme: dark)').matches;
    }

    function isDarkSyncEnabled() {
        return darkSyncInput instanceof HTMLInputElement && darkSyncInput.value === '1';
    }

    function setDarkSyncEnabled(enabled) {
        if (darkSyncInput instanceof HTMLInputElement) {
            darkSyncInput.value = enabled ? '1' : '0';
        }
        if (darkSyncBadge) {
            darkSyncBadge.className = 'badge ' + (enabled ? 'badge-info' : 'badge-neutral');
            darkSyncBadge.textContent = enabled
                ? t('admin_settings.appearance_dark_sync_auto')
                : t('admin_settings.appearance_dark_sync_custom');
        }
    }

    function getCurrentDarkMood() {
        return darkMoodSelect instanceof HTMLSelectElement ? darkMoodSelect.value : 'slate';
    }

    function readModePaletteFromDom(mode) {
        const defaults = mode === 'dark'
            ? {
                primary: '#3b82f6',
                text_on_primary: '#ffffff',
                bg_body: '#0f172a',
                bg_surface: '#1e293b',
                text_main: '#f1f5f9',
                bg_sidebar: '#090d16',
                text_sidebar_main: '#f8fafc',
            }
            : {
                primary: '#2563eb',
                text_on_primary: '#ffffff',
                bg_body: '#f1f5f9',
                bg_surface: '#ffffff',
                text_main: '#0f172a',
                bg_sidebar: '#0f172a',
                text_sidebar_main: '#f8fafc',
            };

        const core = {};
        CORE_KEYS.forEach((key) => {
            const hexEl = form.querySelector(`[data-studio-core-hex="${mode}:${key}"]`);
            core[key] = normalizeHex(hexEl instanceof HTMLInputElement ? hexEl.value : '', defaults[key]);
        });

        const overrides = {};
        OVERRIDE_KEYS.forEach((key) => {
            const toggleEl = form.querySelector(`[data-studio-override-toggle="${mode}:${key}"]`);
            const hexEl = form.querySelector(`[data-studio-override-hex="${mode}:${key}"]`);
            if (toggleEl instanceof HTMLInputElement && toggleEl.checked && hexEl instanceof HTMLInputElement && isValidHex(hexEl.value)) {
                overrides[key] = hexEl.value.toLowerCase();
            } else {
                overrides[key] = null;
            }
        });

        return { core, overrides };
    }

    function writeModePaletteToDom(mode, palette) {
        const core = palette.core || {};
        const overrides = palette.overrides || {};

        CORE_KEYS.forEach((key) => {
            const val = normalizeHex(core[key], '#2563eb');
            const hexEl = form.querySelector(`[data-studio-core-hex="${mode}:${key}"]`);
            const pickerEl = form.querySelector(`[data-studio-core-picker="${mode}:${key}"]`);
            if (hexEl instanceof HTMLInputElement) hexEl.value = val;
            if (pickerEl instanceof HTMLInputElement) pickerEl.value = val;
        });

        OVERRIDE_KEYS.forEach((key) => {
            const ovVal = overrides[key];
            const isOverridden = typeof ovVal === 'string' && isValidHex(ovVal);
            const toggleEl = form.querySelector(`[data-studio-override-toggle="${mode}:${key}"]`);
            const hexEl = form.querySelector(`[data-studio-override-hex="${mode}:${key}"]`);
            const pickerEl = form.querySelector(`[data-studio-override-picker="${mode}:${key}"]`);
            const cardEl = form.querySelector(`[data-studio-override-card="${mode}:${key}"]`);

            if (toggleEl instanceof HTMLInputElement) {
                toggleEl.checked = isOverridden;
            }
            if (cardEl) {
                cardEl.classList.toggle('is-overridden', isOverridden);
            }
            if (isOverridden) {
                const norm = ovVal.toLowerCase();
                if (hexEl instanceof HTMLInputElement) hexEl.value = norm;
                if (pickerEl instanceof HTMLInputElement) pickerEl.value = norm;
            }
        });
    }

    function deriveDarkPaletteFromLight(lightPalette, mood) {
        const lc = lightPalette.core;
        const pHex = lc.primary;
        const sHex = lc.bg_sidebar;
        const tMainHex = lc.text_main;
        const tSidebarHex = lc.text_sidebar_main;
        const tOnPrimaryHex = lc.text_on_primary;
        const sidebarIsLight = relativeLuminance(sHex) > 0.32;

        let darkBgBody = '#0f172a';
        let darkBgSurface = '#1e293b';
        let darkTextMain = '#f1f5f9';
        let darkSidebar = '#090d16';

        if (mood === 'neutral') {
            darkBgBody = '#121316';
            darkBgSurface = '#1b1d22';
            darkTextMain = '#f4f4f5';
            darkSidebar = sidebarIsLight ? '#0c0d10' : mixColors('#0c0d10', sHex, 0.35);
        } else if (mood === 'tinted') {
            darkBgBody = mixColors('#0e1116', pHex, 0.08);
            darkBgSurface = mixColors('#191e26', pHex, 0.11);
            darkTextMain = mixColors('#f4f6f9', pHex, 0.06);
            darkSidebar = sidebarIsLight ? mixColors('#090c11', pHex, 0.12) : mixColors('#090c11', sHex, 0.55);
        } else {
            darkBgBody = '#0f172a';
            darkBgSurface = '#1e293b';
            darkTextMain = contrastRatio(tMainHex, '#1e293b') >= 7.0 ? tMainHex : mixColors('#f1f5f9', tMainHex, 0.12);
            darkSidebar = sidebarIsLight ? mixColors('#090d16', sHex, 0.25) : adjustBrightness(sHex, -6);
        }

        let darkPrimary = mixColors(pHex, '#ffffff', 0.2);
        if (contrastRatio(darkPrimary, darkBgSurface) < 3.5) {
            darkPrimary = mixColors(pHex, '#ffffff', 0.36);
        }

        const darkTextOnPrimary = contrastRatio(darkPrimary, tOnPrimaryHex) >= 3.0
            ? tOnPrimaryHex
            : (contrastRatio(darkPrimary, '#ffffff') >= contrastRatio(darkPrimary, '#0f172a') ? '#ffffff' : '#0f172a');

        const darkTextSidebarMain = contrastRatio(darkSidebar, tSidebarHex) >= 4.5
            ? tSidebarHex
            : (contrastRatio(darkSidebar, '#f8fafc') >= contrastRatio(darkSidebar, '#0f172a') ? '#f8fafc' : '#0f172a');

        const emptyOverrides = {};
        OVERRIDE_KEYS.forEach((k) => {
            emptyOverrides[k] = null;
        });

        return {
            core: {
                primary: darkPrimary,
                text_on_primary: darkTextOnPrimary,
                bg_body: darkBgBody,
                bg_surface: darkBgSurface,
                text_main: darkTextMain,
                bg_sidebar: darkSidebar,
                text_sidebar_main: darkTextSidebarMain,
            },
            overrides: emptyOverrides,
        };
    }

    function resolveModeTokens(palette, isDark) {
        const c = palette.core;
        const ov = palette.overrides || {};
        const pick = (key, fallback) => (typeof ov[key] === 'string' && isValidHex(ov[key]) ? ov[key].toLowerCase() : fallback);

        const sidebarIsLight = relativeLuminance(c.bg_sidebar) > 0.32;
        let auto;
        if (isDark) {
            auto = {
                bg_surface_elevated: mixColors(c.bg_surface, '#ffffff', 0.07),
                bg_surface_hover: mixColors(c.bg_surface, '#ffffff', 0.09),
                bg_surface_stripe: mixColors(c.bg_surface, c.bg_body, 0.38),
                border_color: mixColors(c.bg_surface, '#ffffff', 0.14),
                bg_input: mixColors(c.bg_body, c.bg_surface, 0.25),
                bg_disabled: mixColors(c.bg_body, c.bg_surface, 0.45),
                border_input: mixColors(c.bg_surface, '#ffffff', 0.22),
                border_input_hover: mixColors(c.bg_surface, '#ffffff', 0.35),
                text_secondary: mixColors(c.text_main, c.bg_surface, 0.18),
                text_muted: mixColors(c.text_main, c.bg_surface, 0.40),
                bg_sidebar_elevated: sidebarIsLight ? adjustBrightness(c.bg_sidebar, -7) : mixColors(c.bg_sidebar, '#ffffff', 0.08),
                border_sidebar: sidebarIsLight ? adjustBrightness(c.bg_sidebar, -14) : mixColors(c.bg_sidebar, '#ffffff', 0.15),
                text_sidebar_muted: mixColors(c.bg_sidebar, c.text_sidebar_main, 0.64),
                primary_hover: adjustBrightness(c.primary, -12),
                primary_light: mixColors(c.bg_surface, c.primary, 0.20),
                primary_subtle: mixColors(c.bg_surface, c.primary, 0.12),
                primary_border: mixColors(c.bg_surface, c.primary, 0.38),
                primary_text_strong: mixColors(c.primary, '#ffffff', 0.48),
            };
        } else {
            auto = {
                bg_surface_elevated: mixColors(c.bg_surface, c.bg_body, 0.45),
                bg_surface_hover: mixColors(c.bg_surface, c.bg_body, 0.55),
                bg_surface_stripe: mixColors(c.bg_surface, c.bg_body, 0.28),
                border_color: mixColors(c.bg_surface, c.text_main, 0.13),
                bg_input: mixColors(c.bg_surface, c.bg_body, 0.40),
                bg_disabled: mixColors(c.bg_body, c.text_main, 0.04),
                border_input: mixColors(c.bg_surface, c.text_main, 0.22),
                border_input_hover: mixColors(c.bg_surface, c.text_main, 0.38),
                text_secondary: mixColors(c.text_main, c.bg_surface, 0.20),
                text_muted: mixColors(c.text_main, c.bg_surface, 0.42),
                bg_sidebar_elevated: sidebarIsLight ? adjustBrightness(c.bg_sidebar, -7) : adjustBrightness(c.bg_sidebar, 10),
                border_sidebar: sidebarIsLight ? adjustBrightness(c.bg_sidebar, -14) : adjustBrightness(c.bg_sidebar, 18),
                text_sidebar_muted: mixColors(c.bg_sidebar, c.text_sidebar_main, 0.65),
                primary_hover: adjustBrightness(c.primary, -14),
                primary_light: mixColors(c.bg_surface, c.primary, 0.16),
                primary_subtle: mixColors(c.bg_surface, c.primary, 0.08),
                primary_border: mixColors(c.bg_surface, c.primary, 0.30),
                primary_text_strong: adjustBrightness(c.primary, -26),
            };
        }

        const effectiveBorderColor = pick('border_color', auto.border_color);
        const effectiveBgTopbar = pick('bg_topbar', c.bg_surface);
        auto.bg_topbar = c.bg_surface;
        auto.border_topbar = ov.bg_topbar
            ? (relativeLuminance(effectiveBgTopbar) > 0.32 ? adjustBrightness(effectiveBgTopbar, -12) : mixColors(effectiveBgTopbar, '#ffffff', 0.16))
            : effectiveBorderColor;
        auto.text_topbar = contrastRatio(c.text_main, effectiveBgTopbar) >= 4.5
            ? c.text_main
            : (contrastRatio('#f8fafc', effectiveBgTopbar) >= contrastRatio('#0f172a', effectiveBgTopbar) ? '#f8fafc' : '#0f172a');

        const effectiveTextSecondary = pick('text_secondary', auto.text_secondary);
        const effectiveTextTopbar = pick('text_topbar', auto.text_topbar);

        const tokens = {
            '--bg-body': c.bg_body,
            '--bg-surface': c.bg_surface,
            '--bg-surface-elevated': pick('bg_surface_elevated', auto.bg_surface_elevated),
            '--bg-surface-hover': pick('bg_surface_hover', auto.bg_surface_hover),
            '--bg-surface-stripe': pick('bg_surface_stripe', auto.bg_surface_stripe),
            '--bg-input': pick('bg_input', auto.bg_input),
            '--bg-disabled': auto.bg_disabled,
            '--border-color': effectiveBorderColor,
            '--border-input': pick('border_input', auto.border_input),
            '--border-input-hover': pick('border_input_hover', auto.border_input_hover),
            '--primary': c.primary,
            '--primary-hover': pick('primary_hover', auto.primary_hover),
            '--primary-light': pick('primary_light', auto.primary_light),
            '--primary-subtle': pick('primary_subtle', auto.primary_subtle),
            '--primary-border': pick('primary_border', auto.primary_border),
            '--primary-text-strong': pick('primary_text_strong', auto.primary_text_strong),
            '--text-on-primary': c.text_on_primary,
            '--text-main': c.text_main,
            '--text-secondary': effectiveTextSecondary,
            '--text-muted': pick('text_muted', auto.text_muted),
            '--bg-sidebar': c.bg_sidebar,
            '--bg-sidebar-elevated': pick('bg_sidebar_elevated', auto.bg_sidebar_elevated),
            '--border-sidebar': pick('border_sidebar', auto.border_sidebar),
            '--text-sidebar-main': c.text_sidebar_main,
            '--text-sidebar-muted': pick('text_sidebar_muted', auto.text_sidebar_muted),
            '--bg-topbar': effectiveBgTopbar,
            '--border-topbar': pick('border_topbar', auto.border_topbar),
            '--text-topbar': effectiveTextTopbar,
            '--text-topbar-muted': mixColors(effectiveBgTopbar, effectiveTextTopbar, 0.62),
        };

        const contrast = {
            text_main: { ratio: contrastRatio(c.text_main, c.bg_surface), min: 4.5 },
            text_secondary: { ratio: contrastRatio(effectiveTextSecondary, c.bg_surface), min: 4.5 },
            sidebar: { ratio: contrastRatio(c.text_sidebar_main, c.bg_sidebar), min: 4.5 },
            primary: { ratio: contrastRatio(c.text_on_primary, c.primary), min: 3.0 },
            topbar: { ratio: contrastRatio(effectiveTextTopbar, effectiveBgTopbar), min: 4.5 },
        };

        Object.keys(contrast).forEach((k) => {
            contrast[k].passed = contrast[k].ratio >= contrast[k].min;
        });

        return { tokens, auto, contrast };
    }

    function clearInlineCustomPreview() {
        PAGE_PREVIEW_PROPS.forEach((prop) => {
            document.documentElement.style.removeProperty(prop);
        });
        document.documentElement.setAttribute('data-sidebar-tone-light', savedSidebarToneLight);
        document.documentElement.setAttribute('data-sidebar-tone-dark', savedSidebarToneDark);
        if (temporaryThemeOverrideActive) {
            document.documentElement.setAttribute('data-theme', savedUserDataTheme);
            if (savedUserResolvedTheme) {
                document.documentElement.setAttribute('data-resolved-theme', savedUserResolvedTheme);
            }
            temporaryThemeOverrideActive = false;
        }
    }

    function applyMiniPreviewFrame(mode, tokens, contrast) {
        const frame = form.querySelector(`[data-studio-preview="${mode}"]`);
        if (!(frame instanceof HTMLElement)) {
            return;
        }
        const map = {
            '--pv-bg-body': tokens['--bg-body'],
            '--pv-bg-surface': tokens['--bg-surface'],
            '--pv-bg-surface-elevated': tokens['--bg-surface-elevated'],
            '--pv-bg-surface-stripe': tokens['--bg-surface-stripe'],
            '--pv-bg-input': tokens['--bg-input'],
            '--pv-border-color': tokens['--border-color'],
            '--pv-border-input': tokens['--border-input'],
            '--pv-primary': tokens['--primary'],
            '--pv-primary-light': tokens['--primary-light'],
            '--pv-primary-border': tokens['--primary-border'],
            '--pv-primary-text-strong': tokens['--primary-text-strong'],
            '--pv-text-on-primary': tokens['--text-on-primary'],
            '--pv-text-main': tokens['--text-main'],
            '--pv-text-secondary': tokens['--text-secondary'],
            '--pv-text-muted': tokens['--text-muted'],
            '--pv-bg-sidebar': tokens['--bg-sidebar'],
            '--pv-bg-sidebar-elevated': tokens['--bg-sidebar-elevated'],
            '--pv-border-sidebar': tokens['--border-sidebar'],
            '--pv-text-sidebar-main': tokens['--text-sidebar-main'],
            '--pv-text-sidebar-muted': tokens['--text-sidebar-muted'],
            '--pv-bg-topbar': tokens['--bg-topbar'],
            '--pv-border-topbar': tokens['--border-topbar'],
            '--pv-text-topbar': tokens['--text-topbar'],
        };
        Object.entries(map).forEach(([k, v]) => {
            frame.style.setProperty(k, v);
        });

        const summaryEl = frame.querySelector(`[data-preview-wcag-summary="${mode}"]`);
        if (summaryEl) {
            const passedCount = Object.values(contrast).filter((item) => item.passed).length;
            summaryEl.textContent = `WCAG ${passedCount}/5`;
        }
    }

    function syncAutoInputsAndGroupBadges(mode, palette, resolved) {
        OVERRIDE_KEYS.forEach((key) => {
            const isOverridden = palette.overrides[key] !== null;
            const cardEl = form.querySelector(`[data-studio-override-card="${mode}:${key}"]`);
            if (cardEl) {
                cardEl.classList.toggle('is-overridden', isOverridden);
            }
            if (!isOverridden) {
                const autoVal = resolved.auto[key];
                const hexEl = form.querySelector(`[data-studio-override-hex="${mode}:${key}"]`);
                const pickerEl = form.querySelector(`[data-studio-override-picker="${mode}:${key}"]`);
                if (hexEl instanceof HTMLInputElement && document.activeElement !== hexEl) {
                    hexEl.value = autoVal;
                }
                if (pickerEl instanceof HTMLInputElement) {
                    pickerEl.value = autoVal;
                }
            }
        });

        Object.entries(OVERRIDE_GROUPS).forEach(([groupKey, keys]) => {
            const activeCount = keys.filter((k) => palette.overrides[k] !== null).length;
            const badgeEl = form.querySelector(`[data-studio-group-badge="${mode}:${groupKey}"]`);
            if (badgeEl) {
                badgeEl.className = 'badge ' + (activeCount > 0 ? 'badge-primary' : 'badge-neutral');
                badgeEl.textContent = activeCount > 0
                    ? t('admin_settings.appearance_group_overrides_active', { count: activeCount })
                    : t('admin_settings.appearance_group_overrides_auto');
            }
        });
    }

    function renderModeWcag(mode, contrast) {
        const formatContrastRatio = (ratio) => {
            const fixed = ratio.toFixed(2);
            return (getLocale() === 'de' ? fixed.replace('.', ',') : fixed) + ' : 1';
        };
        const wcagPassedLabel = t('admin_settings.wcag_aa_passed');
        const wcagCheckLabel = t('admin_settings.wcag_check_contrast');

        Object.entries(contrast).forEach(([pairKey, info]) => {
            const ratioEl = form.querySelector(`[data-wcag-ratio="${mode}:${pairKey}"]`);
            const badgeEl = form.querySelector(`[data-wcag-badge="${mode}:${pairKey}"]`);
            if (ratioEl) {
                ratioEl.textContent = formatContrastRatio(info.ratio);
            }
            if (badgeEl) {
                badgeEl.className = 'badge ' + (info.passed ? 'badge-success' : 'badge-warning');
                badgeEl.textContent = info.passed ? wcagPassedLabel : wcagCheckLabel;
            }
        });
    }

    function updateStudioPreviewAndWcag(syncPageTheme = false) {
        const lightPalette = readModePaletteFromDom('light');
        let darkPalette = readModePaletteFromDom('dark');

        if (isDarkSyncEnabled()) {
            darkPalette = deriveDarkPaletteFromLight(lightPalette, getCurrentDarkMood());
            writeModePaletteToDom('dark', darkPalette);
        }

        const resolvedLight = resolveModeTokens(lightPalette, false);
        const resolvedDark = resolveModeTokens(darkPalette, true);

        syncAutoInputsAndGroupBadges('light', lightPalette, resolvedLight);
        syncAutoInputsAndGroupBadges('dark', darkPalette, resolvedDark);
        renderModeWcag('light', resolvedLight.contrast);
        renderModeWcag('dark', resolvedDark.contrast);
        applyMiniPreviewFrame('light', resolvedLight.tokens, resolvedLight.contrast);
        applyMiniPreviewFrame('dark', resolvedDark.tokens, resolvedDark.contrast);

        document.documentElement.style.setProperty('--swatch-custom-primary', lightPalette.core.primary);
        document.documentElement.style.setProperty('--swatch-custom-sidebar', lightPalette.core.bg_sidebar);
        document.documentElement.style.setProperty('--swatch-custom-text', lightPalette.core.text_main);
        document.documentElement.style.setProperty('--swatch-custom-sidebar-text', lightPalette.core.text_sidebar_main);
        document.documentElement.style.setProperty('--swatch-custom-on-primary', lightPalette.core.text_on_primary);

        const selectedRadio = form.querySelector('input[name="color_scheme"]:checked');
        const isCustomSelected = selectedRadio instanceof HTMLInputElement && selectedRadio.value === 'custom';
        const isLivePageEnabled = !(livePageToggle instanceof HTMLInputElement) || livePageToggle.checked;

        if (!isCustomSelected || !isLivePageEnabled) {
            clearInlineCustomPreview();
            return;
        }

        if (syncPageTheme) {
            if (!temporaryThemeOverrideActive) {
                savedUserDataTheme = document.documentElement.getAttribute('data-theme') || 'system';
                savedUserResolvedTheme = document.documentElement.getAttribute('data-resolved-theme') || '';
                temporaryThemeOverrideActive = true;
            }
            document.documentElement.setAttribute('data-theme', activeEditMode);
            document.documentElement.setAttribute('data-resolved-theme', activeEditMode);
        }

        document.documentElement.setAttribute(
            'data-sidebar-tone-light',
            relativeLuminance(lightPalette.core.bg_sidebar) > 0.32 ? 'light' : 'dark'
        );
        document.documentElement.setAttribute(
            'data-sidebar-tone-dark',
            relativeLuminance(darkPalette.core.bg_sidebar) > 0.32 ? 'light' : 'dark'
        );

        const activeTokens = isDarkModeActiveOnPage() ? resolvedDark.tokens : resolvedLight.tokens;
        Object.entries(activeTokens).forEach(([prop, val]) => {
            document.documentElement.style.setProperty(prop, val);
        });
    }

    function switchEditMode(targetMode, triggerLiveTheme = true) {
        activeEditMode = targetMode === 'dark' ? 'dark' : 'light';
        form.querySelectorAll('[data-studio-edit-mode]').forEach((btn) => {
            const isMatch = btn.getAttribute('data-studio-edit-mode') === activeEditMode;
            btn.classList.toggle('is-active', isMatch);
            btn.setAttribute('aria-selected', isMatch ? 'true' : 'false');
        });
        form.querySelectorAll('[data-studio-pane]').forEach((pane) => {
            const isMatch = pane.getAttribute('data-studio-pane') === activeEditMode;
            pane.classList.toggle('is-hidden', !isMatch);
        });
        updateStudioPreviewAndWcag(triggerLiveTheme);
    }

    function applySchemeSelection(schemeVal) {
        form.querySelectorAll('.scheme-palette-card').forEach((card) => {
            const cardScheme = card.getAttribute('data-scheme-card');
            card.classList.toggle('is-selected', cardScheme === schemeVal);
        });

        if (customPanel) {
            customPanel.classList.toggle('is-hidden', schemeVal !== 'custom');
        }

        document.documentElement.setAttribute('data-color-scheme', schemeVal);

        const selectedCard = form.querySelector(`.scheme-palette-card[data-scheme-card="${schemeVal}"]`);
        const titleSpan = selectedCard?.querySelector('.scheme-palette-card-title span:last-child');
        if (activeBadge && titleSpan) {
            activeBadge.textContent = titleSpan.textContent || schemeVal;
        }

        if (schemeVal === 'custom') {
            updateStudioPreviewAndWcag(false);
        } else {
            clearInlineCustomPreview();
        }
    }

    // Scheme Radio Listener
    form.querySelectorAll('.scheme-radio-input').forEach((radio) => {
        radio.addEventListener('change', () => {
            if (radio instanceof HTMLInputElement && radio.checked) {
                applySchemeSelection(radio.value);
            }
        });
    });

    // Mode Edit Tabs (Light / Dark)
    form.querySelectorAll('[data-studio-edit-mode]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const target = btn.getAttribute('data-studio-edit-mode') || 'light';
            switchEditMode(target, true);
        });
    });

    // Mini-UI Preview Layout Switcher (Split / Light / Dark)
    form.querySelectorAll('[data-preview-layout]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const layout = btn.getAttribute('data-preview-layout') || 'split';
            form.querySelectorAll('[data-preview-layout]').forEach((b) => {
                b.classList.toggle('is-active', b === btn);
            });
            if (previewGrid) {
                previewGrid.classList.toggle('is-split', layout === 'split');
            }
            form.querySelectorAll('[data-studio-preview]').forEach((frame) => {
                const fMode = frame.getAttribute('data-studio-preview');
                frame.classList.toggle('is-hidden', layout !== 'split' && fMode !== layout);
            });
        });
    });

    // Live Page Preview Toggle
    if (livePageToggle instanceof HTMLInputElement) {
        livePageToggle.addEventListener('change', () => {
            if (!livePageToggle.checked) {
                clearInlineCustomPreview();
            } else {
                updateStudioPreviewAndWcag(false);
            }
        });
    }

    // Core Color Inputs Binding
    ['light', 'dark'].forEach((mode) => {
        CORE_KEYS.forEach((key) => {
            const pickerEl = form.querySelector(`[data-studio-core-picker="${mode}:${key}"]`);
            const hexEl = form.querySelector(`[data-studio-core-hex="${mode}:${key}"]`);
            if (!(pickerEl instanceof HTMLInputElement) || !(hexEl instanceof HTMLInputElement)) {
                return;
            }
            const onChanged = () => {
                if (mode === 'dark' && isDarkSyncEnabled()) {
                    setDarkSyncEnabled(false);
                }
                updateStudioPreviewAndWcag(false);
            };
            pickerEl.addEventListener('input', () => {
                hexEl.value = pickerEl.value.toLowerCase();
                onChanged();
            });
            hexEl.addEventListener('input', () => {
                let val = hexEl.value.trim();
                if (val && !val.startsWith('#')) {
                    val = '#' + val;
                }
                if (isValidHex(val)) {
                    const norm = val.toLowerCase();
                    if (hexEl.value !== norm) hexEl.value = norm;
                    pickerEl.value = norm;
                    onChanged();
                }
            });
        });

        // Override Inputs Binding
        OVERRIDE_KEYS.forEach((key) => {
            const toggleEl = form.querySelector(`[data-studio-override-toggle="${mode}:${key}"]`);
            const pickerEl = form.querySelector(`[data-studio-override-picker="${mode}:${key}"]`);
            const hexEl = form.querySelector(`[data-studio-override-hex="${mode}:${key}"]`);
            if (!(toggleEl instanceof HTMLInputElement) || !(pickerEl instanceof HTMLInputElement) || !(hexEl instanceof HTMLInputElement)) {
                return;
            }
            const activateOverride = () => {
                if (!toggleEl.checked) {
                    toggleEl.checked = true;
                }
                if (mode === 'dark' && isDarkSyncEnabled()) {
                    setDarkSyncEnabled(false);
                }
                updateStudioPreviewAndWcag(false);
            };
            toggleEl.addEventListener('change', () => {
                if (mode === 'dark' && isDarkSyncEnabled()) {
                    setDarkSyncEnabled(false);
                }
                updateStudioPreviewAndWcag(false);
            });
            pickerEl.addEventListener('input', () => {
                hexEl.value = pickerEl.value.toLowerCase();
                activateOverride();
            });
            hexEl.addEventListener('input', () => {
                let val = hexEl.value.trim();
                if (val && !val.startsWith('#')) {
                    val = '#' + val;
                }
                if (isValidHex(val)) {
                    const norm = val.toLowerCase();
                    if (hexEl.value !== norm) hexEl.value = norm;
                    pickerEl.value = norm;
                    activateOverride();
                }
            });
        });
    });

    // Dark Mood Change
    if (darkMoodSelect instanceof HTMLSelectElement) {
        darkMoodSelect.addEventListener('change', () => {
            if (isDarkSyncEnabled()) {
                updateStudioPreviewAndWcag(false);
            }
        });
    }

    // 1-Klick Dunkel aus Hell ableiten
    if (deriveDarkBtn) {
        deriveDarkBtn.addEventListener('click', async () => {
            if (!isDarkSyncEnabled()) {
                const ok = await modalConfirm(
                    t('admin_settings.appearance_derive_dark_confirm_msg'),
                    {
                        title: t('admin_settings.appearance_derive_dark_confirm_title'),
                        type: 'warning',
                        confirmText: t('admin_settings.appearance_derive_dark_confirm_btn'),
                    }
                );
                if (!ok) {
                    return;
                }
            }
            setDarkSyncEnabled(true);
            updateStudioPreviewAndWcag(false);
            toast.success(t('admin_settings.appearance_dark_derived_success'));
        });
    }

    // Kuratierte Palette als Startvorlage übernehmen
    if (applyPresetBtn && presetSelect instanceof HTMLSelectElement) {
        applyPresetBtn.addEventListener('click', () => {
            const presetKey = presetSelect.value;
            const preset = studioPresets[presetKey];
            if (!preset || !preset.light || !preset.dark) {
                return;
            }
            const emptyOv = {};
            OVERRIDE_KEYS.forEach((k) => {
                emptyOv[k] = null;
            });
            writeModePaletteToDom('light', { core: preset.light, overrides: emptyOv });
            writeModePaletteToDom('dark', { core: preset.dark, overrides: emptyOv });
            if (darkMoodSelect instanceof HTMLSelectElement && preset.dark_mood) {
                darkMoodSelect.value = preset.dark_mood;
            }
            setDarkSyncEnabled(false);
            updateStudioPreviewAndWcag(false);
            toast.success(t('admin_settings.appearance_preset_loaded'));
        });
    }

    // 1-Klick Kontrast-Korrektur für aktiven Modus
    form.querySelectorAll('[data-studio-fix-contrast]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const mode = btn.getAttribute('data-studio-fix-contrast') === 'dark' ? 'dark' : 'light';
            const palette = readModePaletteFromDom(mode);
            const c = palette.core;

            const pickBestFg = (bg, lightCand, darkCand) => (
                contrastRatio(lightCand, bg) >= contrastRatio(darkCand, bg) ? lightCand : darkCand
            );

            if (contrastRatio(c.text_main, c.bg_surface) < 4.5) {
                c.text_main = pickBestFg(c.bg_surface, '#f8fafc', '#0f172a');
            }
            if (contrastRatio(c.text_sidebar_main, c.bg_sidebar) < 4.5) {
                c.text_sidebar_main = pickBestFg(c.bg_sidebar, '#f8fafc', '#0f172a');
            }
            if (contrastRatio(c.text_on_primary, c.primary) < 3.0) {
                c.text_on_primary = pickBestFg(c.primary, '#ffffff', '#0f172a');
            }
            // Falls überschriebene Sekundär- oder Topbar-Textfarbe den Kontrast verletzt, auf Auto zurücksetzen
            const preCheck = resolveModeTokens(palette, mode === 'dark');
            if (!preCheck.contrast.text_secondary.passed) {
                palette.overrides.text_secondary = null;
            }
            if (!preCheck.contrast.topbar.passed) {
                palette.overrides.text_topbar = null;
            }

            if (mode === 'dark' && isDarkSyncEnabled()) {
                setDarkSyncEnabled(false);
            }
            writeModePaletteToDom(mode, palette);
            updateStudioPreviewAndWcag(false);
            toast.success(t('admin_settings.appearance_auto_tuned'));
        });
    });

    // JSON Import direkt ins Live-Studio
    if (importBtn && importFileInput instanceof HTMLInputElement) {
        importBtn.addEventListener('click', () => {
            importFileInput.value = '';
            importFileInput.click();
        });

        importFileInput.addEventListener('change', () => {
            const file = importFileInput.files?.[0];
            if (!file) {
                return;
            }
            if (file.size > 65536) {
                toast.error(t('admin_settings.appearance_import_too_large'));
                return;
            }
            const reader = new FileReader();
            reader.onload = () => {
                try {
                    const parsed = JSON.parse(String(reader.result || ''));
                    if (!parsed || typeof parsed !== 'object' || !parsed.light?.core) {
                        throw new Error('invalid_schema');
                    }

                    const validateMode = (modeObj) => {
                        const core = {};
                        for (const k of CORE_KEYS) {
                            const candidate = normalizeHex(modeObj?.core?.[k], '');
                            if (!isValidHex(candidate)) {
                                throw new Error('invalid_hex_' + k);
                            }
                            core[k] = candidate;
                        }
                        const overrides = {};
                        for (const k of OVERRIDE_KEYS) {
                            const rawOv = modeObj?.overrides?.[k];
                            if (rawOv === null || rawOv === undefined || rawOv === '') {
                                overrides[k] = null;
                            } else {
                                const cand = normalizeHex(rawOv, '');
                                if (!isValidHex(cand)) {
                                    throw new Error('invalid_override_' + k);
                                }
                                overrides[k] = cand;
                            }
                        }
                        return { core, overrides };
                    };

                    const importedLight = validateMode(parsed.light);
                    const mood = ['neutral', 'slate', 'tinted'].includes(parsed.dark_mood) ? parsed.dark_mood : 'slate';
                    const syncEnabled = Boolean(parsed.dark_sync_enabled);
                    const importedDark = (!syncEnabled && parsed.dark?.core)
                        ? validateMode(parsed.dark)
                        : deriveDarkPaletteFromLight(importedLight, mood);

                    if (darkMoodSelect instanceof HTMLSelectElement) {
                        darkMoodSelect.value = mood;
                    }
                    setDarkSyncEnabled(syncEnabled);
                    writeModePaletteToDom('light', importedLight);
                    writeModePaletteToDom('dark', importedDark);

                    const customRadio = form.querySelector('input[name="color_scheme"][value="custom"]');
                    if (customRadio instanceof HTMLInputElement) {
                        customRadio.checked = true;
                    }
                    applySchemeSelection('custom');
                    toast.success(t('admin_settings.appearance_import_success'));
                } catch {
                    toast.error(t('admin_settings.appearance_import_invalid'));
                }
            };
            reader.readAsText(file);
        });
    }

    // Standardwerte laden
    if (defaultColorsBtn && resetPreviewBtn) {
        defaultColorsBtn.addEventListener('click', () => {
            try {
                const defLight = JSON.parse(resetPreviewBtn.getAttribute('data-default-light') || '{}');
                const defDark = JSON.parse(resetPreviewBtn.getAttribute('data-default-dark') || '{}');
                writeModePaletteToDom('light', defLight);
                writeModePaletteToDom('dark', defDark);
                if (darkMoodSelect instanceof HTMLSelectElement) {
                    darkMoodSelect.value = 'slate';
                }
                setDarkSyncEnabled(true);
                updateStudioPreviewAndWcag(false);
            } catch {
                // Ignoriere Parse-Fehler
            }
        });
    }

    // Vorschau auf zuletzt gespeicherten Zustand zurücksetzen
    if (resetPreviewBtn) {
        resetPreviewBtn.addEventListener('click', () => {
            try {
                const saved = JSON.parse(resetPreviewBtn.getAttribute('data-saved-state') || '{}');
                const savedScheme = saved.color_scheme || 'blue';
                if (darkMoodSelect instanceof HTMLSelectElement && saved.dark_mood) {
                    darkMoodSelect.value = saved.dark_mood;
                }
                setDarkSyncEnabled(Boolean(saved.dark_sync_enabled));
                if (saved.light) writeModePaletteToDom('light', saved.light);
                if (saved.dark) writeModePaletteToDom('dark', saved.dark);

                const targetRadio = form.querySelector(`input[name="color_scheme"][value="${savedScheme}"]`);
                if (targetRadio instanceof HTMLInputElement) {
                    targetRadio.checked = true;
                }
                clearInlineCustomPreview();
                applySchemeSelection(savedScheme);
                toast.info(t('admin_settings.appearance_preview_reset'));
            } catch {
                clearInlineCustomPreview();
            }
        });
    }

    // Reaktion auf den globalen 3-Wege-Umschalter (System / Hell / Dunkel)
    document.addEventListener('click', (event) => {
        if (event.target.closest('[data-theme-set]')) {
            temporaryThemeOverrideActive = false;
            setTimeout(() => {
                savedUserDataTheme = document.documentElement.getAttribute('data-theme') || 'system';
                savedUserResolvedTheme = document.documentElement.getAttribute('data-resolved-theme') || '';
                const selectedRadio = form.querySelector('input[name="color_scheme"]:checked');
                if (selectedRadio instanceof HTMLInputElement && selectedRadio.value === 'custom') {
                    updateStudioPreviewAndWcag(false);
                }
            }, 25);
        }
    });

    if (typeof window.matchMedia === 'function') {
        const darkMql = window.matchMedia('(prefers-color-scheme: dark)');
        const onSystemThemeChange = () => {
            const selectedRadio = form.querySelector('input[name="color_scheme"]:checked');
            if (selectedRadio instanceof HTMLInputElement && selectedRadio.value === 'custom') {
                updateStudioPreviewAndWcag(false);
            }
        };
        if (typeof darkMql.addEventListener === 'function') {
            darkMql.addEventListener('change', onSystemThemeChange);
        }
    }

    // Initiale Mini-Vorschau & WCAG-Synchronisation
    updateStudioPreviewAndWcag(false);
}

function initSystemUpdateCheck() {
    const card = document.querySelector('[data-system-update-check]');
    const checkBtn = document.getElementById('btn-system-update-check');
    const tbody = document.getElementById('system-update-table-body');
    const overallBadge = document.getElementById('system-update-overall-badge');
    const commandsBox = document.getElementById('system-update-commands-box');
    const commandsList = document.getElementById('system-update-commands-list');
    const footerMeta = document.getElementById('system-update-footer-meta');

    if (!card || !(checkBtn instanceof HTMLButtonElement) || !tbody) {
        return;
    }

    const endpoint = card.getAttribute('data-update-check-url') || '/api/admin/system/update-check';
    const allowedBadges = new Set(['badge-success', 'badge-warning', 'badge-info', 'badge-danger', 'badge-neutral']);
    const allowedReleasePrefixes = [
        'https://github.com/Hiosher/serviceanker/',
        'https://www.php.net/',
        'https://hub.docker.com/',
    ];

    function sanitizeExternalUrl(url) {
        if (typeof url !== 'string') {
            return null;
        }
        const trimmed = url.trim();
        if (!trimmed) {
            return null;
        }
        return allowedReleasePrefixes.some((prefix) => trimmed.startsWith(prefix)) ? trimmed : null;
    }

    function renderComponents(components) {
        if (!Array.isArray(components)) {
            return;
        }
        tbody.innerHTML = components.map((comp) => {
            const badgeClass = allowedBadges.has(comp?.badge_class) ? comp.badge_class : 'badge-neutral';
            const optBadge = comp?.is_optional_dev
                ? ` <span class="badge badge-neutral">${escapeHtmlText(t('admin_settings.update_optional_dev_badge'))}</span>`
                : '';
            const sourceHtml = comp?.source_label
                ? `<div class="adm-set-update-subline">${escapeHtmlText(comp.source_label)}</div>`
                : '';
            const noteHtml = comp?.note
                ? `<div class="adm-set-update-note">${escapeHtmlText(comp.note)}</div>`
                : '';

            let activeHtml = '';
            if (comp?.running_version) {
                activeHtml += `<div class="text-bold">${escapeHtmlText(comp.running_version)}</div>`;
            }
            if (comp?.pinned_image) {
                activeHtml += `<div class="adm-set-update-subline">${escapeHtmlText(t('admin_settings.update_pin_label', { image: comp.pinned_image }))}</div>`;
            } else if (!comp?.running_version) {
                activeHtml += '<span class="text-muted">–</span>';
            }
            if (comp?.short_pinned_digest) {
                activeHtml += `<div class="adm-set-update-subline" title="${escapeHtmlText(comp.pinned_digest || '')}">${escapeHtmlText(comp.short_pinned_digest)}</div>`;
            }

            let upstreamHtml = '';
            const latestLabel = comp?.latest_tag || comp?.latest_version || '';
            if (latestLabel) {
                upstreamHtml += `<div class="text-bold">${escapeHtmlText(latestLabel)}</div>`;
                if (comp?.short_latest_digest) {
                    const driftSpan = comp?.digest_drift
                        ? ` &middot; <span class="text-warning text-bold">${escapeHtmlText(t('admin_settings.update_digest_changed'))}</span>`
                        : '';
                    upstreamHtml += `<div class="adm-set-update-subline" title="${escapeHtmlText(comp.latest_digest || '')}">${escapeHtmlText(comp.short_latest_digest)}${driftSpan}</div>`;
                }
                if (comp?.published_at_display) {
                    upstreamHtml += `<div class="adm-set-update-subline">${escapeHtmlText(t('admin_settings.update_published_at', { date: comp.published_at_display }))}</div>`;
                }
                const safeUrl = sanitizeExternalUrl(comp?.release_url);
                if (safeUrl) {
                    upstreamHtml += `<div class="adm-set-update-subline"><a href="${escapeHtmlText(safeUrl)}" target="_blank" rel="noopener noreferrer" class="adm-set-update-link">${SVG_ICONS.externalLink} ${escapeHtmlText(t('admin_settings.update_release_link'))}</a></div>`;
                }
            } else if (comp?.status === 'unchecked') {
                upstreamHtml = `<span class="text-muted">${escapeHtmlText(t('admin_settings.update_not_checked_yet'))}</span>`;
            } else {
                upstreamHtml = '<span class="text-muted">–</span>';
            }

            return `<tr>
                <td>
                    <div class="text-bold">${escapeHtmlText(comp?.label || '')}${optBadge}</div>
                    ${sourceHtml}
                    ${noteHtml}
                </td>
                <td class="text-mono">${activeHtml}</td>
                <td class="text-mono">${upstreamHtml}</td>
                <td class="text-right"><span class="badge ${badgeClass}">${escapeHtmlText(comp?.status_label || '')}</span></td>
            </tr>`;
        }).join('');
    }

    function renderCommands(commands) {
        if (!commandsBox || !commandsList) {
            return;
        }
        if (!Array.isArray(commands) || commands.length === 0) {
            commandsBox.classList.add('is-hidden');
            commandsList.innerHTML = '';
            return;
        }

        const copyLabel = escapeHtmlText(t('admin_settings.update_copy_btn'));
        commandsList.innerHTML = commands.map((item) => {
            const cmd = String(item?.command || '');
            const noteHtml = item?.note
                ? `<div class="adm-set-action-step-note">${escapeHtmlText(item.note)}</div>`
                : '';
            return `<div class="adm-set-action-step">
                <div class="adm-set-action-step-label">${escapeHtmlText(item?.label || '')}</div>
                <div class="adm-set-env-cmd-row">
                    <pre class="adm-set-env-cmd-code"><code>${escapeHtmlText(cmd)}</code></pre>
                    <button type="button" class="btn btn-outline btn-sm" data-copy-text="${escapeHtmlText(cmd)}">${SVG_ICONS.copy} ${copyLabel}</button>
                </div>
                ${noteHtml}
            </div>`;
        }).join('');
        commandsBox.classList.remove('is-hidden');
    }

    checkBtn.addEventListener('click', async () => {
        if (checkBtn.disabled) {
            return;
        }
        const originalHtml = checkBtn.innerHTML;
        checkBtn.disabled = true;
        checkBtn.innerHTML = `${SVG_ICONS.spinner} ${escapeHtmlText(t('admin_settings.update_checking_btn'))}`;

        try {
            const response = await fetch(endpoint, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-Token': getCsrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });

            const payload = await response.json().catch(() => null);
            if (!response.ok || !payload?.success || !payload?.data) {
                const errMsg = (typeof payload?.error === 'string' && payload.error)
                    || (typeof payload?.error?.message === 'string' && payload.error.message)
                    || (typeof payload?.message === 'string' && payload.message)
                    || `HTTP ${response.status}`;
                toast.error(t('admin_settings.update_toast_error', { message: errMsg }));
                return;
            }

            const report = payload.data;
            renderComponents(report.components || []);
            renderCommands(report.recommended_commands || []);

            if (overallBadge) {
                overallBadge.className = 'badge ' + (
                    report.overall_status === 'ok'
                        ? 'badge-success'
                        : (report.overall_status === 'warning' ? 'badge-warning' : 'badge-neutral')
                );
                overallBadge.textContent = report.overall_label || '';
            }

            if (footerMeta && report.online_checked_at_display) {
                footerMeta.textContent = t('admin_settings.update_footer_checked_at', {
                    time: report.online_checked_at_display,
                });
            }

            if ((report.rebuild_required_count || 0) > 0) {
                toast.warning(t('admin_settings.update_toast_rebuild'));
            } else if ((report.updates_available_count || 0) > 0) {
                toast.warning(t('admin_settings.update_toast_updates'));
            } else if ((report.unreachable_count || 0) > 0) {
                toast.info(t('admin_settings.update_toast_partial'));
            } else {
                toast.success(t('admin_settings.update_toast_ok'));
            }

            if (window.ServiceAnker && typeof window.ServiceAnker.reapplyPreservedScroll === 'function') {
                window.ServiceAnker.reapplyPreservedScroll();
            }
        } catch (err) {
            toast.error(t('admin_settings.update_toast_error', { message: err?.message || 'HTTP' }));
        } finally {
            checkBtn.disabled = false;
            checkBtn.innerHTML = originalHtml;
        }
    });
}

export function initAdminSettings() {
    const initializers = [
        initTabsAndMaintenance,
        initProgressBars,
        initSystemUpdateCheck,
        initDocExplorer,
        initInlineDrawers,
        initStateMachineMatrix,
        initTicketAutoCloseSettings,
        initBrandingSettings,
        initAppearanceSettings,
        initHardeningGenerator,
        initDatabaseMigrationWizard,
    ];
    initializers.forEach((fn) => {
        try {
            fn();
        } catch (err) {
            console.error('[ServiceAnker] Fehler in Admin-Settings-Modul:', err);
        }
    });
}
