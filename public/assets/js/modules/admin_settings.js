/**
 * ServiceAnker – Systemeinstellungen & Dokumentations-Explorer (Teilpaket 6E)
 *
 * Kapselt sämtliche Client-Logik für:
 * - views/admin/settings/index.php
 * - views/admin/settings/documentation.php
 */
import { confirm as modalConfirm, toast } from './modal.js';

const SVG_ICONS = {
    checkCircle: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="icon icon-check-circle" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
    hourglass: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="icon icon-hourglass" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 22h14"/><path d="M5 2h14"/><path d="M17 22v-4.172a2 2 0 0 0-.586-1.414L12 12l-4.414 4.414A2 2 0 0 0 7 17.828V22"/><path d="M7 2v4.172a2 2 0 0 0 .586 1.414L12 12l4.414-4.414A2 2 0 0 0 17 6.172V2"/></svg>',
    statusDot: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" class="icon icon-status-dot"><circle cx="12" cy="12" r="6" fill="currentColor"/></svg>',
    unlock: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="icon icon-unlock" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 9.9-1"/></svg>',
    lock: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="icon icon-lock" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>',
    plug: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="icon icon-plug" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22v-5"/><path d="M9 8V2"/><path d="M15 2v6"/><path d="M18 8v5a6 6 0 0 1-12 0V8z"/></svg>',
    spinner: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="icon icon-spinner icon-spin" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>',
    copy: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="icon icon-copy" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>',
    warning: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" class="icon icon-warning" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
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
    const filterInput = document.getElementById('doc-filter-input');
    if (filterInput instanceof HTMLInputElement) {
        filterInput.addEventListener('input', () => {
            const q = filterInput.value.toLowerCase().trim();
            document.querySelectorAll('#doc-catalog-list .doc-item-link').forEach((item) => {
                const name = (item.getAttribute('data-name') || '').toLowerCase();
                item.classList.toggle('d-none', q !== '' && !name.includes(q));
            });
        });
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
            const willOpen = drawer.classList.contains('d-none');
            drawer.classList.toggle('d-none', !willOpen);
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
            badge.textContent = isCustom ? 'Individuell editierbar' : 'ITIL-Standard aktiv';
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

function initTabsAndMaintenance() {
    let maintenancePollTimer = null;
    let isMaintenanceRequestInFlight = false;

    function syncGlobalMaintenanceBanner(isActive) {
        const globalBanner = document.getElementById('global-maintenance-banner');
        if (globalBanner) {
            globalBanner.classList.toggle('d-none', !isActive);
        }
    }

    function renderMaintenanceUi(data) {
        if (!data) {
            return;
        }

        const banner = document.getElementById('maint-status-banner');
        const icon = document.getElementById('maint-status-icon');
        const headline = document.getElementById('maint-status-headline');
        const subline = document.getElementById('maint-status-subline');
        const toggleBtn = document.getElementById('btn-maint-toggle');
        const formAction = document.getElementById('maint-form-action');
        const tabBadge = document.getElementById('tab-maint-badge');
        const checkedAt = document.getElementById('maint-checked-at');

        if (checkedAt && data.checked_at) {
            checkedAt.textContent = data.checked_at;
        }

        if (tabBadge) {
            tabBadge.classList.toggle('d-none', !data.maintenance_active);
        }

        syncGlobalMaintenanceBanner(Boolean(data.maintenance_active));

        if (banner && icon && headline && subline) {
            banner.classList.remove('is-ready', 'is-draining', 'is-inactive');
            if (data.state === 'ready') {
                banner.classList.add('is-ready');
                icon.innerHTML = SVG_ICONS.checkCircle;
                headline.textContent = 'OK – Alles ruhig! Wartungsarbeiten können jetzt sicher durchgeführt werden.';
                subline.innerHTML = 'Flag <code>/storage/maintenance.flag</code> ist gesetzt, Benutzer werden auf die Wartungsseite umgeleitet und es laufen keine Hintergrund-Worker oder DB-Prozesse mehr.';
            } else if (data.state === 'draining') {
                banner.classList.add('is-draining');
                icon.innerHTML = SVG_ICONS.hourglass;
                headline.textContent = 'Wartungsmodus aktiv – Warte auf laufende Hintergrundprozesse (Drain-Phase)...';
                subline.innerHTML = 'Flag <code>/storage/maintenance.flag</code> ist gesetzt (keine neuen Aufrufe/Worker-Starts), aber es sind noch Prozesse aktiv. Bitte warte mit den Arbeiten auf das grüne OK.';
            } else {
                banner.classList.add('is-inactive');
                icon.innerHTML = SVG_ICONS.statusDot;
                headline.textContent = 'Normalbetrieb – Wartungsmodus ist deaktiviert';
                subline.textContent = 'Alle Benutzer und Hintergrund-Worker arbeiten regulär. Aktiviere den Wartungsmodus vor Updates, Backups oder Infrastrukturarbeiten.';
            }
        }

        if (toggleBtn && formAction instanceof HTMLInputElement) {
            if (data.maintenance_active) {
                formAction.value = 'disable';
                toggleBtn.className = 'btn btn-primary';
                toggleBtn.innerHTML = `${SVG_ICONS.unlock} Wartungsmodus beenden`;
            } else {
                formAction.value = 'enable';
                toggleBtn.className = 'btn btn-danger';
                toggleBtn.innerHTML = `${SVG_ICONS.lock} Wartungsmodus aktivieren`;
            }
        }

        const workersBadge = document.getElementById('maint-workers-badge');
        const workersTbody = document.getElementById('maint-workers-tbody');
        if (workersBadge && data.workers) {
            const wCount = Number(data.workers.active_count || 0);
            workersBadge.className = 'badge ' + (wCount === 0 ? 'badge-success' : 'badge-warning');
            workersBadge.textContent = wCount === 0 ? 'Alle ruhig (0 aktiv)' : `${wCount} aktiv`;
        }
        if (workersTbody && data.workers && Array.isArray(data.workers.items)) {
            workersTbody.innerHTML = data.workers.items.map((w) => `
                <tr>
                    <td>${escapeHtmlText(w.name)}</td>
                    <td class="text-mono text-muted">${escapeHtmlText(w.last_activity || 'Noch nie')}</td>
                    <td class="text-right">
                        ${w.is_running
                            ? `<span class="badge badge-warning">${SVG_ICONS.hourglass} Arbeitet...</span>`
                            : '<span class="badge badge-success">Ruhig</span>'}
                    </td>
                </tr>
            `).join('');
        }

        const queuesBadge = document.getElementById('maint-queues-badge');
        const queuesList = document.getElementById('maint-queues-list');
        const qInProg = Number(data.queues?.in_progress_count || 0) + Number(data.cli_processes?.active_count || 0);
        if (queuesBadge) {
            queuesBadge.className = 'badge ' + (qInProg === 0 ? 'badge-success' : 'badge-warning');
            queuesBadge.textContent = qInProg === 0 ? 'Ruhig (0 in Arbeit)' : `${qInProg} in Arbeit`;
        }
        if (queuesList && Array.isArray(data.queues?.items)) {
            const cCount = Number(data.cli_processes?.active_count || 0);
            const queueRowsHtml = data.queues.items.map((q) => {
                const inProg = Number(q.in_progress || 0);
                const queued = Number(q.queued || 0);
                return `
                    <div class="adm-set-kv-row">
                        <span>${escapeHtmlText(q.name)}</span>
                        <span>
                            ${inProg > 0
                                ? `<strong class="text-warning">${inProg} wird gerade versendet</strong>`
                                : '<span class="text-success">0 in Verarbeitung</span>'}
                            <span class="text-muted"> (${queued} wartend)</span>
                        </span>
                    </div>
                `;
            }).join('');
            const cliRowHtml = `
                <div class="adm-set-kv-row">
                    <span>Aktive PHP-CLI-Worker-Prozesse im Container</span>
                    <span id="maint-cli-proc-count">
                        ${cCount > 0
                            ? `<strong class="text-warning">${cCount} Prozess(e) aktiv</strong>`
                            : '<span class="text-success">Keine aktiven Prozesse</span>'}
                    </span>
                </div>
            `;
            queuesList.innerHTML = queueRowsHtml + cliRowHtml;
        } else {
            const cliProcCount = document.getElementById('maint-cli-proc-count');
            if (cliProcCount && data.cli_processes) {
                const cCount = Number(data.cli_processes.active_count || 0);
                cliProcCount.innerHTML = cCount > 0
                    ? `<strong class="text-warning">${cCount} Prozess(e) aktiv</strong>`
                    : '<span class="text-success">Keine aktiven Prozesse</span>';
            }
        }

        const dbBadge = document.getElementById('maint-db-badge');
        const dbDetail = document.getElementById('maint-db-detail');
        const locksDetail = document.getElementById('maint-locks-detail');
        const dbCount = Number(data.database?.active_count || 0);
        const locksCount = Number(data.ticket_locks?.active_count || 0);
        if (dbBadge) {
            dbBadge.className = 'badge ' + ((dbCount + locksCount) === 0 ? 'badge-success' : 'badge-warning');
            dbBadge.textContent = (dbCount + locksCount) === 0 ? 'Ruhig' : `${dbCount + locksCount} aktiv`;
        }
        if (dbDetail) {
            dbDetail.innerHTML = dbCount > 0
                ? `<strong class="text-warning">${dbCount} aktiv</strong>`
                : '<span class="text-success">0 aktiv (ruhig)</span>';
        }
        if (locksDetail) {
            locksDetail.innerHTML = locksCount > 0
                ? `<strong class="text-warning">${locksCount} Benutzer aktiv</strong>`
                : '<span class="text-success">0 aktive Bearbeitungen</span>';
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
                    toast.error(`Ruhe-Prüfung fehlgeschlagen: ${errMsg}`);
                }
                return null;
            }
            renderMaintenanceUi(json.data);
            if (manual) {
                const blockersCount = Number(json.data.blockers_count || 0);
                if (blockersCount === 0) {
                    toast.success('Ruhe-Prüfung aktualisiert: Alle Systeme sind ruhig.');
                } else {
                    toast.warning(`Ruhe-Prüfung aktualisiert: ${blockersCount} aktiver Blocker erkannt.`);
                }
            }
            return json.data;
        } catch (err) {
            if (manual) {
                toast.error(`Netzwerkfehler bei der Ruhe-Prüfung: ${err?.message || 'Verbindung fehlgeschlagen'}`);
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
            refreshBtn.innerHTML = `${SVG_ICONS.spinner} Prüfe...`;
            try {
                await refreshMaintenanceStatus(true);
            } finally {
                refreshBtn.innerHTML = defaultRefreshHtml;
                refreshBtn.disabled = false;
                isMaintenanceRequestInFlight = false;
            }
        });
    }

    const maintForm = document.getElementById('maint-toggle-form');
    if (maintForm instanceof HTMLFormElement) {
        maintForm.addEventListener('submit', async (event) => {
            event.preventDefault();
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

            isMaintenanceRequestInFlight = true;
            const prevToggleHtml = toggleBtn instanceof HTMLButtonElement ? toggleBtn.innerHTML : '';
            if (toggleBtn instanceof HTMLButtonElement) {
                toggleBtn.disabled = true;
                toggleBtn.innerHTML = `${SVG_ICONS.spinner} ${shouldEnable ? 'Aktiviere...' : 'Beende...'}`;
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
                    body: JSON.stringify({}),
                });
                const json = await res.json().catch(() => null);
                if (!res.ok || !json || !json.success || !json.data) {
                    const errMsg = json?.error?.message || `HTTP ${res.status}`;
                    toast.error(`Wartungsmodus konnte nicht umgeschaltet werden: ${errMsg}`);
                    if (toggleBtn instanceof HTMLButtonElement) {
                        toggleBtn.innerHTML = prevToggleHtml;
                    }
                    return;
                }

                renderMaintenanceUi(json.data);

                const activeNow = Boolean(json.data.maintenance_active);
                if (shouldEnable && !activeNow) {
                    toast.error('Wartungsmodus konnte nicht aktiviert werden. Bitte prüfe die Schreibrechte auf /storage.');
                } else if (!shouldEnable && activeNow) {
                    toast.error('Wartungsmodus konnte nicht beendet werden. Bitte prüfe die Schreibrechte auf /storage.');
                } else if (shouldEnable) {
                    toast.success('Wartungsmodus aktiviert (/storage/maintenance.flag gesetzt).');
                } else {
                    toast.success('Wartungsmodus beendet. Das System befindet sich wieder im Normalbetrieb.');
                }
            } catch (err) {
                toast.error(`Netzwerkfehler beim Umschalten des Wartungsmodus: ${err?.message || 'Verbindung fehlgeschlagen'}`);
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
            hostLabel.textContent = driver === 'mysql' ? 'MySQL Host-Filter' : 'Datenbank-Schema';
        }
        hostInput.placeholder = driver === 'mysql'
            ? '% (Docker) oder localhost'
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
            toast.success('In die Zwischenablage kopiert.');
        });
    }

    function renderCommandBlock(command, altLabel, altCommand) {
        let html = '';
        if (command) {
            html += `
                <div class="adm-set-env-cmd-row">
                    <pre class="adm-set-env-cmd-code"><code>${escapeHtmlText(command)}</code></pre>
                    <button type="button" class="btn btn-outline btn-sm" data-copy-cmd="${escapeHtmlText(command)}">
                        ${SVG_ICONS.copy} Kopieren
                    </button>
                </div>
            `;
        }
        if (altCommand) {
            html += `
                <div class="adm-set-env-alt-label">${escapeHtmlText(altLabel || 'Alternative:')}</div>
                <div class="adm-set-env-cmd-row">
                    <pre class="adm-set-env-cmd-code"><code>${escapeHtmlText(altCommand)}</code></pre>
                    <button type="button" class="btn btn-outline btn-sm" data-copy-cmd="${escapeHtmlText(altCommand)}">
                        ${SVG_ICONS.copy} Kopieren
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
        envWarningsEl.classList.toggle('d-none', warnings.length === 0);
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
        if (migBox) migBox.classList.toggle('d-none', !showMig);
        if (migPassBox) migPassBox.classList.toggle('d-none', !showMig);
        if (audBox) audBox.classList.toggle('d-none', !showAud);
        if (audPassBox) audPassBox.classList.toggle('d-none', !showAud);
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

                if (resultsArea) resultsArea.classList.remove('d-none');
                if (sqlOut instanceof HTMLTextAreaElement) sqlOut.value = json.data.sql || '';
                if (envOut instanceof HTMLTextAreaElement) envOut.value = json.data.env_snippet || '';
                if (summary) {
                    summary.innerHTML = `<strong>${escapeHtmlText(json.data.tier_label)}:</strong> ${escapeHtmlText(json.data.summary)}`;
                }

                currentInstructions = json.data.instructions || {};
                renderHardeningInstructions(json.data.environment || environment);
            } else {
                toast.error('Fehler: ' + (json.error?.message || json.message || 'Unbekannter Fehler'));
            }
        } catch (err) {
            toast.error('Netzwerkfehler: ' + (err?.message || 'Verbindung fehlgeschlagen'));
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

            box.classList.remove('d-none');
            verifyBtn.disabled = true;
            list.innerHTML = `<div class="text-muted">${SVG_ICONS.spinner} Diagnoseprüfungen werden ausgeführt...</div>`;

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
                        list.innerHTML = '<div class="text-muted">Keine Prüfergebnisse vorhanden.</div>';
                        return;
                    }

                    list.innerHTML = checks.map((c) => {
                        let badgeClass = 'badge-success';
                        let badgeText = 'Bestanden';
                        let itemMod = 'is-ok';

                        if (c.status === 'warning') {
                            badgeClass = 'badge-warning';
                            badgeText = 'Warnung';
                            itemMod = 'is-warning';
                        } else if (c.status === 'fail') {
                            badgeClass = 'badge-danger';
                            badgeText = 'Fehlgeschlagen';
                            itemMod = 'is-fail';
                        } else if (c.status === 'info') {
                            badgeClass = 'badge-info';
                            badgeText = 'Hinweis';
                            itemMod = 'is-info';
                        }

                        return `
                            <div class="adm-set-check-item ${itemMod}">
                                <div class="flex-between">
                                    <strong>${escapeHtmlText(c.title)}</strong>
                                    <span class="badge ${badgeClass}">${badgeText}</span>
                                </div>
                                <div>${escapeHtmlText(c.message)}</div>
                                ${c.details ? `<div class="adm-set-check-detail text-mono">${escapeHtmlText(c.details)}</div>` : ''}
                            </div>
                        `;
                    }).join('');
                } else {
                    list.innerHTML = `<div class="text-danger">Fehler bei der Prüfung: ${escapeHtmlText(json.error?.message || json.message || 'Unbekannter Fehler')}</div>`;
                }
            } catch (err) {
                list.innerHTML = `<div class="text-danger">Netzwerkfehler: ${escapeHtmlText(err?.message || 'Verbindung fehlgeschlagen')}</div>`;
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
            if (portHint) portHint.textContent = 'Standard-Port für MS-SQL: 1433';
            if (sqlsrvOpt) sqlsrvOpt.classList.remove('d-none');
            if (pgsqlOpt) pgsqlOpt.classList.add('d-none');
        } else if (driver === 'pgsql') {
            portInput.value = '5432';
            if (portHint) portHint.textContent = 'Standard-Port für PostgreSQL: 5432';
            if (sqlsrvOpt) sqlsrvOpt.classList.add('d-none');
            if (pgsqlOpt) pgsqlOpt.classList.remove('d-none');
        } else {
            portInput.value = '3306';
            if (portHint) portHint.textContent = 'Standard-Port für MySQL / MariaDB: 3306';
            if (sqlsrvOpt) sqlsrvOpt.classList.add('d-none');
            if (pgsqlOpt) pgsqlOpt.classList.add('d-none');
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
                showBanner('error', 'Bitte gib Host, Datenbankname und Benutzername an.');
                return;
            }

            testBtn.disabled = true;
            testBtn.textContent = 'Verbindung wird geprüft...';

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
                    showBanner('success', `Verbindungstest erfolgreich! Zielversion: ${data.data?.server_version || 'OK'}. DDL-Rechte bestätigt.`);
                    if (startBtn instanceof HTMLButtonElement) startBtn.disabled = false;
                } else {
                    showBanner('error', `Verbindungsfehler: ${data.error?.message || 'Unbekannter Fehler'}`);
                    if (startBtn instanceof HTMLButtonElement) startBtn.disabled = true;
                }
            } catch (err) {
                showBanner('error', `Netzwerkfehler beim Verbindungstest: ${err?.message || 'Verbindung fehlgeschlagen'}`);
                if (startBtn instanceof HTMLButtonElement) startBtn.disabled = true;
            } finally {
                testBtn.disabled = false;
                testBtn.innerHTML = `${SVG_ICONS.plug} 1. Verbindung testen &amp; DDL prüfen`;
            }
        });
    }

    if (startBtn instanceof HTMLButtonElement) {
        startBtn.addEventListener('click', async () => {
            const ok = await modalConfirm(
                'ACHTUNG: Die Live-Migration aktiviert den Wartungsmodus und überträgt alle Stammdaten, Tickets und Einstellungen auf die Zieldatenbank. Möchtest du fortfahren?',
                {
                    title: 'Live-Migration starten',
                    type: 'warning',
                    confirmText: 'Migration starten',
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

            if (progressCard) progressCard.classList.remove('d-none');
            if (consoleBox) consoleBox.textContent = '';
            if (testBtn instanceof HTMLButtonElement) testBtn.disabled = true;
            startBtn.disabled = true;

            try {
                if (phaseLabel) phaseLabel.textContent = 'Schritt 1/5: Aktiviere Wartungsmodus...';
                logToConsole('Aktiviere Wartungsmodus (storage/maintenance.flag)...');

                const startRes = await fetch('/api/admin/database/start-migration', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
                    body: JSON.stringify({ target: cfg }),
                });
                const startData = await startRes.json();
                if (!startData.success) {
                    throw new Error(startData.error?.message || 'Fehler beim Starten');
                }

                const tables = Array.isArray(startData.data?.tables) ? startData.data.tables : [];
                logToConsole(`Wartungsmodus aktiv. ${tables.length} Tabellen in geordneter Sequenz identifiziert.`);

                if (phaseLabel) phaseLabel.textContent = 'Schritt 2/5: Erstelle Zielschema (DDL)...';
                if (progressBar instanceof HTMLElement) progressBar.style.width = '10%';
                if (percentLabel) percentLabel.textContent = '10%';
                logToConsole(`Führe DDL-Migrationen für Treiber '${cfg.driver}' auf Zielinstanz aus...`);

                const ddlRes = await fetch('/api/admin/database/migrate-schema', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
                    body: JSON.stringify({ target: cfg }),
                });
                const ddlData = await ddlRes.json();
                if (!ddlData.success) {
                    throw new Error(ddlData.error?.message || 'Schema-Erstellung fehlgeschlagen');
                }

                logToConsole(`Schema erfolgreich erstellt: ${ddlData.data?.executed?.length || 0} DDL-Skripte angewandt.`);

                if (phaseLabel) phaseLabel.textContent = 'Schritt 3/5: Übertrage Datensätze (ETL-Chunking)...';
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
                            throw new Error(cData.error?.message || `Fehler bei Tabelle ${tbl}`);
                        }

                        const info = cData.data;
                        offset += info.transferred;
                        finished = Boolean(info.is_finished);

                        const overallPercent = Math.min(85, Math.round(10 + (tableIndex / Math.max(1, tables.length)) * 75));
                        if (progressBar instanceof HTMLElement) progressBar.style.width = `${overallPercent}%`;
                        if (percentLabel) percentLabel.textContent = `${overallPercent}%`;
                        if (detailLabel) detailLabel.textContent = `${tbl}: ${offset}/${info.total} Zeilen`;
                        logToConsole(`[OK] ${tbl}: Chunk kopiert (${offset}/${info.total} Datensätze)`);
                    }
                }

                if (phaseLabel) phaseLabel.textContent = 'Schritt 4/5: Validiere Zeilenzahlen und schalte .env um...';
                if (progressBar instanceof HTMLElement) progressBar.style.width = '95%';
                if (percentLabel) percentLabel.textContent = '95%';
                logToConsole('Gleiche Zeilenzahlen aller Tabellen ab...');

                const finalRes = await fetch('/api/admin/database/finalize', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
                    body: JSON.stringify({ target: cfg }),
                });
                const fData = await finalRes.json();
                if (!fData.success) {
                    throw new Error(fData.error?.message || 'Validierungsfehler bei Finalisierung');
                }

                if (progressBar instanceof HTMLElement) progressBar.style.width = '100%';
                if (percentLabel) percentLabel.textContent = '100%';
                if (phaseLabel) phaseLabel.textContent = 'Schritt 5/5: Live-Migration abgeschlossen!';

                const envWritten = fData.data?.env_written !== false;
                const isDockerEnv = Boolean(fData.data?.is_docker) || migForm.getAttribute('data-is-docker') === '1';
                const nextAction = fData.data?.next_action || '';

                logToConsole(`Wartungsmodus deaktiviert. .env ${envWritten ? 'aktualisiert' : 'NICHT schreibbar (Host-seitig pflegen)'}. Änderungsprotokoll geschrieben.`);
                if (nextAction) {
                    logToConsole(`Nächster Schritt: ${nextAction}`);
                }

                if (!envWritten || isDockerEnv) {
                    const bannerType = envWritten ? 'success' : 'warning';
                    const msg = fData.data?.message || 'Migration abgeschlossen. Container per "docker compose up -d --force-recreate app worker" neu erzeugen.';
                    showBanner(bannerType, msg);
                } else {
                    showBanner('success', 'Die Live-Migration wurde erfolgreich abgeschlossen! Die Seite wird in Kürze neu geladen.');
                    setTimeout(() => window.location.reload(), 3000);
                }
            } catch (err) {
                const msg = err?.message || 'Unbekannter Fehler';
                logToConsole(`ABBRUCH WEGEN FEHLER: ${msg}`);
                showBanner('error', `Fehler während der Live-Migration: ${msg}`);
                if (phaseLabel) phaseLabel.textContent = 'Migration mit Fehlern abgebrochen.';
                if (testBtn instanceof HTMLButtonElement) testBtn.disabled = false;
            }
        });
    }

    const cancelBtn = document.getElementById('btn-cancel-mig');
    if (cancelBtn instanceof HTMLButtonElement) {
        cancelBtn.addEventListener('click', async () => {
            const ok = await modalConfirm(
                'Möchtest du den Wartungsmodus wirklich deaktivieren und den Vorgang abbrechen?',
                {
                    title: 'Migration abbrechen',
                    type: 'warning',
                    confirmText: 'Wartungsmodus aufheben',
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
                toast.success(data.data?.message || 'Wartungsmodus deaktiviert.');
                setTimeout(() => window.location.reload(), 800);
            } catch (err) {
                toast.error('Fehler: ' + (err?.message || 'Verbindung fehlgeschlagen'));
            }
        });
    }
}

function initAppearanceSettings() {
    const form = document.getElementById('form-appearance-settings');
    if (!form) {
        return;
    }

    const customPanel = document.getElementById('custom-color-scheme-panel');
    const primaryPicker = document.getElementById('custom-primary-picker');
    const primaryHexInput = document.getElementById('custom-primary-hex');
    const sidebarPicker = document.getElementById('custom-sidebar-picker');
    const sidebarHexInput = document.getElementById('custom-sidebar-hex');
    const textMainPicker = document.getElementById('custom-text-main-picker');
    const textMainHexInput = document.getElementById('custom-text-main-hex');
    const textSidebarPicker = document.getElementById('custom-text-sidebar-picker');
    const textSidebarHexInput = document.getElementById('custom-text-sidebar-hex');
    const textOnPrimaryPicker = document.getElementById('custom-text-on-primary-picker');
    const textOnPrimaryHexInput = document.getElementById('custom-text-on-primary-hex');

    const resetPreviewBtn = document.getElementById('btn-reset-appearance-preview');
    const defaultColorsBtn = document.getElementById('btn-custom-colors-default');
    const autoTuneTextBtn = document.getElementById('btn-auto-tune-text-colors');
    const activeBadge = document.getElementById('appearance-active-scheme-badge');

    const textMainRatioLabel = document.getElementById('wcag-text-main-ratio-label');
    const textMainWcagBadge = document.getElementById('wcag-text-main-badge');
    const primaryRatioLabel = document.getElementById('wcag-primary-ratio-label');
    const primaryWcagBadge = document.getElementById('wcag-primary-badge');
    const sidebarRatioLabel = document.getElementById('wcag-sidebar-ratio-label');
    const sidebarWcagBadge = document.getElementById('wcag-sidebar-badge');

    const PREVIEW_PROPS = [
        '--primary',
        '--primary-hover',
        '--primary-light',
        '--primary-subtle',
        '--primary-border',
        '--primary-text-strong',
        '--text-on-primary',
        '--text-main',
        '--text-secondary',
        '--text-muted',
        '--bg-sidebar',
        '--bg-sidebar-elevated',
        '--border-sidebar',
        '--text-sidebar-main',
        '--text-sidebar-muted',
        '--swatch-custom-primary',
        '--swatch-custom-sidebar',
        '--swatch-custom-text',
        '--swatch-custom-sidebar-text',
        '--swatch-custom-on-primary',
    ];

    function isValidHex(val) {
        return /^#[0-9a-fA-F]{6}$/.test((val || '').trim());
    }

    function hexToRgb(hex) {
        const clean = hex.replace('#', '');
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

    function suggestOptimalTextColors(pHex, sHex) {
        let tMain = mixColors('#0f172a', sHex, 0.35);
        if (contrastRatio(tMain, '#ffffff') < 10.0) {
            tMain = '#0f172a';
        }
        const sLum = relativeLuminance(sHex);
        const tSidebar = sLum > 0.32 ? '#0f172a' : '#f8fafc';
        const cWhite = contrastRatio(pHex, '#ffffff');
        const cDark = contrastRatio(pHex, '#0f172a');
        const tOnPrimary = cWhite >= 3.0 || cWhite >= cDark ? '#ffffff' : '#0f172a';
        return { tMain, tSidebar, tOnPrimary };
    }

    function isDarkModeActive() {
        const resolved = document.documentElement.getAttribute('data-resolved-theme');
        if (resolved === 'dark' || resolved === 'light') {
            return resolved === 'dark';
        }
        const explicit = document.documentElement.getAttribute('data-theme');
        if (explicit === 'dark') {
            return true;
        }
        if (explicit === 'light') {
            return false;
        }
        return typeof window.matchMedia === 'function' && window.matchMedia('(prefers-color-scheme: dark)').matches;
    }

    function clearInlineCustomPreview() {
        PREVIEW_PROPS.forEach((prop) => {
            document.documentElement.style.removeProperty(prop);
        });
    }

    function updateCustomPreviewAndWcag() {
        const pHex = isValidHex(primaryHexInput?.value) ? primaryHexInput.value.toLowerCase() : '#2563eb';
        const sHex = isValidHex(sidebarHexInput?.value) ? sidebarHexInput.value.toLowerCase() : '#0f172a';
        const optimal = suggestOptimalTextColors(pHex, sHex);

        const tMainHex = isValidHex(textMainHexInput?.value) ? textMainHexInput.value.toLowerCase() : optimal.tMain;
        const tSidebarHex = isValidHex(textSidebarHexInput?.value) ? textSidebarHexInput.value.toLowerCase() : optimal.tSidebar;
        const tOnPrimaryHex = isValidHex(textOnPrimaryHexInput?.value) ? textOnPrimaryHexInput.value.toLowerCase() : optimal.tOnPrimary;

        const tMainRatio = contrastRatio(tMainHex, '#ffffff');
        const tMainPassed = tMainRatio >= 4.5;
        const sRatio = contrastRatio(sHex, tSidebarHex);
        const sPassed = sRatio >= 4.5;
        const pRatio = contrastRatio(pHex, tOnPrimaryHex);
        const pPassed = pRatio >= 3.0;

        if (textMainRatioLabel) {
            textMainRatioLabel.textContent = tMainRatio.toFixed(2).replace('.', ',') + ' : 1';
        }
        if (textMainWcagBadge) {
            textMainWcagBadge.className = 'badge ' + (tMainPassed ? 'badge-success' : 'badge-warning');
            textMainWcagBadge.textContent = tMainPassed ? 'WCAG AA erfüllt' : 'Kontrast prüfen';
        }
        if (primaryRatioLabel) {
            primaryRatioLabel.textContent = pRatio.toFixed(2).replace('.', ',') + ' : 1';
        }
        if (primaryWcagBadge) {
            primaryWcagBadge.className = 'badge ' + (pPassed ? 'badge-success' : 'badge-warning');
            primaryWcagBadge.textContent = pPassed ? 'WCAG AA erfüllt' : 'Kontrast prüfen';
        }
        if (sidebarRatioLabel) {
            sidebarRatioLabel.textContent = sRatio.toFixed(2).replace('.', ',') + ' : 1';
        }
        if (sidebarWcagBadge) {
            sidebarWcagBadge.className = 'badge ' + (sPassed ? 'badge-success' : 'badge-warning');
            sidebarWcagBadge.textContent = sPassed ? 'WCAG AA erfüllt' : 'Kontrast prüfen';
        }

        document.documentElement.style.setProperty('--swatch-custom-primary', pHex);
        document.documentElement.style.setProperty('--swatch-custom-sidebar', sHex);
        document.documentElement.style.setProperty('--swatch-custom-text', tMainHex);
        document.documentElement.style.setProperty('--swatch-custom-sidebar-text', tSidebarHex);
        document.documentElement.style.setProperty('--swatch-custom-on-primary', tOnPrimaryHex);

        const selectedRadio = form.querySelector('input[name="color_scheme"]:checked');
        if (!selectedRadio || selectedRadio.value !== 'custom') {
            return;
        }

        const sLum = relativeLuminance(sHex);
        const sIsLight = sLum > 0.32;

        if (isDarkModeActive()) {
            const darkPrimary = mixColors(pHex, '#ffffff', 0.2);
            const [dpr, dpg, dpb] = hexToRgb(darkPrimary);
            const darkSidebar = sIsLight ? mixColors('#090d16', sHex, 0.25) : adjustBrightness(sHex, -6);
            const darkTextOnPrimary = contrastRatio(darkPrimary, tOnPrimaryHex) >= 3.0
                ? tOnPrimaryHex
                : (contrastRatio(darkPrimary, '#ffffff') >= 3.0 ? '#ffffff' : '#0f172a');
            const darkTextMain = contrastRatio(tMainHex, '#1e293b') >= 7.0
                ? tMainHex
                : mixColors('#f1f5f9', tMainHex, 0.12);
            const darkTextSecondary = mixColors('#cbd5e1', tMainHex, 0.12);
            const darkTextMuted = mixColors('#94a3b8', tMainHex, 0.10);
            const darkTextSidebarMain = contrastRatio(darkSidebar, tSidebarHex) >= 4.5
                ? tSidebarHex
                : mixColors('#f8fafc', tSidebarHex, 0.20);
            const darkTextSidebarMuted = mixColors(darkSidebar, darkTextSidebarMain, 0.64);

            document.documentElement.style.setProperty('--primary', darkPrimary);
            document.documentElement.style.setProperty('--primary-hover', pHex);
            document.documentElement.style.setProperty('--primary-light', `rgba(${dpr}, ${dpg}, ${dpb}, 0.18)`);
            document.documentElement.style.setProperty('--primary-subtle', `rgba(${dpr}, ${dpg}, ${dpb}, 0.12)`);
            document.documentElement.style.setProperty('--primary-border', `rgba(${dpr}, ${dpg}, ${dpb}, 0.35)`);
            document.documentElement.style.setProperty('--primary-text-strong', mixColors(pHex, '#ffffff', 0.58));
            document.documentElement.style.setProperty('--text-on-primary', darkTextOnPrimary);
            document.documentElement.style.setProperty('--text-main', darkTextMain);
            document.documentElement.style.setProperty('--text-secondary', darkTextSecondary);
            document.documentElement.style.setProperty('--text-muted', darkTextMuted);
            document.documentElement.style.setProperty('--bg-sidebar', darkSidebar);
            document.documentElement.style.setProperty('--bg-sidebar-elevated', adjustBrightness(darkSidebar, 8));
            document.documentElement.style.setProperty('--border-sidebar', adjustBrightness(darkSidebar, 15));
            document.documentElement.style.setProperty('--text-sidebar-main', darkTextSidebarMain);
            document.documentElement.style.setProperty('--text-sidebar-muted', darkTextSidebarMuted);
        } else {
            document.documentElement.style.setProperty('--primary', pHex);
            document.documentElement.style.setProperty('--primary-hover', adjustBrightness(pHex, -14));
            document.documentElement.style.setProperty('--primary-light', mixColors('#ffffff', pHex, 0.16));
            document.documentElement.style.setProperty('--primary-subtle', mixColors('#ffffff', pHex, 0.08));
            document.documentElement.style.setProperty('--primary-border', mixColors('#ffffff', pHex, 0.3));
            document.documentElement.style.setProperty('--primary-text-strong', adjustBrightness(pHex, -26));
            document.documentElement.style.setProperty('--text-on-primary', tOnPrimaryHex);
            document.documentElement.style.setProperty('--text-main', tMainHex);
            document.documentElement.style.setProperty('--text-secondary', mixColors(tMainHex, '#ffffff', 0.22));
            document.documentElement.style.setProperty('--text-muted', mixColors(tMainHex, '#ffffff', 0.45));
            document.documentElement.style.setProperty('--bg-sidebar', sHex);
            document.documentElement.style.setProperty(
                '--bg-sidebar-elevated',
                sIsLight ? adjustBrightness(sHex, -7) : adjustBrightness(sHex, 10)
            );
            document.documentElement.style.setProperty(
                '--border-sidebar',
                sIsLight ? adjustBrightness(sHex, -14) : adjustBrightness(sHex, 18)
            );
            document.documentElement.style.setProperty('--text-sidebar-main', tSidebarHex);
            document.documentElement.style.setProperty(
                '--text-sidebar-muted',
                mixColors(sHex, tSidebarHex, 0.65)
            );
        }
    }

    function applySchemeSelection(schemeVal) {
        form.querySelectorAll('.scheme-palette-card').forEach((card) => {
            const cardScheme = card.getAttribute('data-scheme-card');
            card.classList.toggle('is-selected', cardScheme === schemeVal);
        });

        if (customPanel) {
            customPanel.classList.toggle('d-none', schemeVal !== 'custom');
        }

        document.documentElement.setAttribute('data-color-scheme', schemeVal);

        const selectedCard = form.querySelector(`.scheme-palette-card[data-scheme-card="${schemeVal}"]`);
        const titleSpan = selectedCard?.querySelector('.scheme-palette-card-title span:last-child');
        if (activeBadge && titleSpan) {
            activeBadge.textContent = titleSpan.textContent || schemeVal;
        }

        if (schemeVal === 'custom') {
            updateCustomPreviewAndWcag();
        } else {
            clearInlineCustomPreview();
        }
    }

    form.querySelectorAll('.scheme-radio-input').forEach((radio) => {
        radio.addEventListener('change', () => {
            if (radio instanceof HTMLInputElement && radio.checked) {
                applySchemeSelection(radio.value);
            }
        });
    });

    function bindColorPair(pickerEl, hexEl) {
        if (!(pickerEl instanceof HTMLInputElement) || !(hexEl instanceof HTMLInputElement)) {
            return;
        }
        pickerEl.addEventListener('input', () => {
            hexEl.value = pickerEl.value.toLowerCase();
            updateCustomPreviewAndWcag();
        });
        hexEl.addEventListener('input', () => {
            let val = hexEl.value.trim();
            if (val && !val.startsWith('#')) {
                val = '#' + val;
            }
            if (isValidHex(val)) {
                const normalized = val.toLowerCase();
                if (hexEl.value !== normalized) {
                    hexEl.value = normalized;
                }
                pickerEl.value = normalized;
                updateCustomPreviewAndWcag();
            }
        });
    }

    bindColorPair(primaryPicker, primaryHexInput);
    bindColorPair(sidebarPicker, sidebarHexInput);
    bindColorPair(textMainPicker, textMainHexInput);
    bindColorPair(textSidebarPicker, textSidebarHexInput);
    bindColorPair(textOnPrimaryPicker, textOnPrimaryHexInput);

    function setPairValue(pickerEl, hexEl, val) {
        if (hexEl instanceof HTMLInputElement) hexEl.value = val;
        if (pickerEl instanceof HTMLInputElement) pickerEl.value = val;
    }

    if (autoTuneTextBtn) {
        autoTuneTextBtn.addEventListener('click', () => {
            const pHex = isValidHex(primaryHexInput?.value) ? primaryHexInput.value.toLowerCase() : '#2563eb';
            const sHex = isValidHex(sidebarHexInput?.value) ? sidebarHexInput.value.toLowerCase() : '#0f172a';
            const optimal = suggestOptimalTextColors(pHex, sHex);
            setPairValue(textMainPicker, textMainHexInput, optimal.tMain);
            setPairValue(textSidebarPicker, textSidebarHexInput, optimal.tSidebar);
            setPairValue(textOnPrimaryPicker, textOnPrimaryHexInput, optimal.tOnPrimary);
            updateCustomPreviewAndWcag();
            toast.success('Schriftfarben wurden optimal auf die gewählten Hintergrundfarben abgestimmt (WCAG AA).');
        });
    }

    if (defaultColorsBtn && resetPreviewBtn) {
        defaultColorsBtn.addEventListener('click', () => {
            const defPrimary = resetPreviewBtn.getAttribute('data-default-primary') || '#2563eb';
            const defSidebar = resetPreviewBtn.getAttribute('data-default-sidebar') || '#0f172a';
            const defTextMain = resetPreviewBtn.getAttribute('data-default-text-main') || '#0f172a';
            const defTextSidebar = resetPreviewBtn.getAttribute('data-default-text-sidebar') || '#f8fafc';
            const defTextOnPrimary = resetPreviewBtn.getAttribute('data-default-text-on-primary') || '#ffffff';
            setPairValue(primaryPicker, primaryHexInput, defPrimary);
            setPairValue(sidebarPicker, sidebarHexInput, defSidebar);
            setPairValue(textMainPicker, textMainHexInput, defTextMain);
            setPairValue(textSidebarPicker, textSidebarHexInput, defTextSidebar);
            setPairValue(textOnPrimaryPicker, textOnPrimaryHexInput, defTextOnPrimary);
            updateCustomPreviewAndWcag();
        });
    }

    if (resetPreviewBtn) {
        resetPreviewBtn.addEventListener('click', () => {
            const savedScheme = resetPreviewBtn.getAttribute('data-saved-scheme') || 'blue';
            const savedPrimary = resetPreviewBtn.getAttribute('data-saved-primary') || '#2563eb';
            const savedSidebar = resetPreviewBtn.getAttribute('data-saved-sidebar') || '#0f172a';
            const savedTextMain = resetPreviewBtn.getAttribute('data-saved-text-main') || '#0f172a';
            const savedTextSidebar = resetPreviewBtn.getAttribute('data-saved-text-sidebar') || '#f8fafc';
            const savedTextOnPrimary = resetPreviewBtn.getAttribute('data-saved-text-on-primary') || '#ffffff';

            setPairValue(primaryPicker, primaryHexInput, savedPrimary);
            setPairValue(sidebarPicker, sidebarHexInput, savedSidebar);
            setPairValue(textMainPicker, textMainHexInput, savedTextMain);
            setPairValue(textSidebarPicker, textSidebarHexInput, savedTextSidebar);
            setPairValue(textOnPrimaryPicker, textOnPrimaryHexInput, savedTextOnPrimary);

            const targetRadio = form.querySelector(`input[name="color_scheme"][value="${savedScheme}"]`);
            if (targetRadio instanceof HTMLInputElement) {
                targetRadio.checked = true;
            }
            applySchemeSelection(savedScheme);
            toast.info('Live-Vorschau auf das zuletzt gespeicherte Farbschema zurückgesetzt.');
        });
    }

    document.addEventListener('click', (event) => {
        if (event.target.closest('[data-theme-set]')) {
            setTimeout(() => {
                const selectedRadio = form.querySelector('input[name="color_scheme"]:checked');
                if (selectedRadio instanceof HTMLInputElement && selectedRadio.value === 'custom') {
                    updateCustomPreviewAndWcag();
                }
            }, 20);
        }
    });

    if (typeof window.matchMedia === 'function') {
        const darkMql = window.matchMedia('(prefers-color-scheme: dark)');
        const onSystemThemeChange = () => {
            const selectedRadio = form.querySelector('input[name="color_scheme"]:checked');
            if (selectedRadio instanceof HTMLInputElement && selectedRadio.value === 'custom') {
                updateCustomPreviewAndWcag();
            }
        };
        if (typeof darkMql.addEventListener === 'function') {
            darkMql.addEventListener('change', onSystemThemeChange);
        }
    }
}

export function initAdminSettings() {
    const initializers = [
        initTabsAndMaintenance,
        initProgressBars,
        initDocExplorer,
        initInlineDrawers,
        initStateMachineMatrix,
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
