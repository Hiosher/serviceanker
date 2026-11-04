/**
 * ServiceAnker: LDAP & Active Directory WebGUI Administration (F-003)
 */
import { apiRequest } from './api.js';
import { confirm } from './modal.js';

export function initLdapAdmin() {
    const ldapForm = document.getElementById('ldap-config-form');
    if (!ldapForm) {
        return;
    }

    // 1. Tab Switching
    const tabLinks = document.querySelectorAll('.tab-btn[data-tab]');
    const tabContents = document.querySelectorAll('.tab-content');

    function activateTab(tabId) {
        tabLinks.forEach(btn => {
            btn.classList.toggle('active', btn.dataset.tab === tabId);
        });
        tabContents.forEach(content => {
            content.classList.toggle('active', content.id === tabId);
        });
    }

    tabLinks.forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            const tabId = btn.dataset.tab;
            activateTab(tabId);
            window.location.hash = tabId;
        });
    });

    if (window.location.hash) {
        const hashTab = window.location.hash.replace('#', '');
        if (document.getElementById(hashTab)) {
            activateTab(hashTab);
        }
    }

    // 2. Port Auto-Switching based on encryption
    const encryptionSelect = document.getElementById('ldap-encryption');
    const portInput = document.getElementById('ldap-port');
    if (encryptionSelect && portInput) {
        encryptionSelect.addEventListener('change', () => {
            const val = encryptionSelect.value;
            if (val === 'ldaps') {
                if (portInput.value === '389' || portInput.value === '') {
                    portInput.value = '636';
                }
            } else if (val === 'none' || val === 'starttls') {
                if (portInput.value === '636' || portInput.value === '') {
                    portInput.value = '389';
                }
            }
        });
    }

    // Helper to render feedback messages
    function setFeedback(elementId, isSuccess, message) {
        const el = document.getElementById(elementId);
        if (!el) return;
        el.className = `alert ${isSuccess ? 'alert-success' : 'alert-danger'} mt-2`;
        el.textContent = message;
        el.style.display = 'block';
    }

    // 3. Test Connection
    const btnTestConn = document.getElementById('btn-test-connection');
    if (btnTestConn) {
        btnTestConn.addEventListener('click', async () => {
            btnTestConn.disabled = true;
            btnTestConn.textContent = 'Verbindung wird geprüft...';
            try {
                const data = {
                    host: document.getElementById('ldap-host')?.value || '',
                    port: document.getElementById('ldap-port')?.value || '',
                    encryption: document.getElementById('ldap-encryption')?.value || 'ldaps',
                    verify_cert: document.getElementById('ldap-verify-cert')?.checked ? 1 : 0,
                    ca_cert_path: document.getElementById('ldap-ca-cert')?.value || '',
                };

                const res = await apiRequest('/api/ldap/test-connection', {
                    method: 'POST',
                    body: data,
                });

                setFeedback('test-connection-result', true, res.message || 'Verbindung erfolgreich');
            } catch (err) {
                setFeedback('test-connection-result', false, err.message || 'Verbindung fehlgeschlagen.');
            } finally {
                btnTestConn.disabled = false;
                btnTestConn.textContent = 'Verbindung testen';
            }
        });
    }

    // 4. Test Bind
    const btnTestBind = document.getElementById('btn-test-bind');
    if (btnTestBind) {
        btnTestBind.addEventListener('click', async () => {
            btnTestBind.disabled = true;
            btnTestBind.textContent = 'Anmeldung wird geprüft...';
            try {
                const data = {
                    host: document.getElementById('ldap-host')?.value || '',
                    port: document.getElementById('ldap-port')?.value || '',
                    encryption: document.getElementById('ldap-encryption')?.value || 'ldaps',
                    verify_cert: document.getElementById('ldap-verify-cert')?.checked ? 1 : 0,
                    ca_cert_path: document.getElementById('ldap-ca-cert')?.value || '',
                    bind_dn: document.getElementById('ldap-bind-dn')?.value || '',
                    bind_password: document.getElementById('ldap-bind-password')?.value || '',
                };

                const res = await apiRequest('/api/ldap/test-bind', {
                    method: 'POST',
                    body: data,
                });

                setFeedback('test-bind-result', true, res.message || 'Anmeldung erfolgreich');
            } catch (err) {
                setFeedback('test-bind-result', false, err.message || 'Anmeldung fehlgeschlagen.');
            } finally {
                btnTestBind.disabled = false;
                btnTestBind.textContent = 'Anmeldung testen';
            }
        });
    }

    // 5. Test Query / Preview
    const btnTestQuery = document.getElementById('btn-test-query');
    if (btnTestQuery) {
        btnTestQuery.addEventListener('click', async () => {
            const usernameInput = document.getElementById('test-query-username');
            const username = usernameInput ? usernameInput.value.trim() : '';
            if (!username) {
                setFeedback('test-query-result', false, 'Bitte einen Benutzernamen eingeben.');
                return;
            }

            btnTestQuery.disabled = true;
            btnTestQuery.textContent = 'Abfrage läuft...';
            const resultContainer = document.getElementById('test-query-preview');

            try {
                const res = await apiRequest('/api/ldap/test-query', {
                    method: 'POST',
                    body: { username },
                });

                const u = res.user;
                if (resultContainer) {
                    resultContainer.innerHTML = `
                        <div class="card p-3 mt-3 bg-light">
                            <h6>Gefundener Datensatz:</h6>
                            <table class="table table-sm table-bordered mt-2">
                                <tr><th>Benutzername</th><td><code>${escapeHtml(u.username)}</code></td></tr>
                                <tr><th>Vollständiger Name</th><td>${escapeHtml(u.full_name)}</td></tr>
                                <tr><th>E-Mail</th><td>${escapeHtml(u.email)}</td></tr>
                                <tr><th>Abteilung</th><td>${escapeHtml(u.department || '–')}</td></tr>
                                <tr><th>Telefon</th><td>${escapeHtml(u.phone || '–')}</td></tr>
                                <tr><th>GUID</th><td><code>${escapeHtml(u.guid)}</code></td></tr>
                                <tr><th>Status</th><td>${u.is_active ? '<span class="badge badge-success">Aktiv</span>' : '<span class="badge badge-danger">Gesperrt</span>'}</td></tr>
                                <tr><th>Gruppen (${u.groups ? u.groups.length : 0})</th><td><ul class="mb-0 pl-3">${(u.groups || []).map(g => `<li><code>${escapeHtml(g)}</code></li>`).join('')}</ul></td></tr>
                            </table>
                        </div>
                    `;
                }
                setFeedback('test-query-result', true, `Erfolgreich aufgelöst: ${u.username}`);
            } catch (err) {
                if (resultContainer) resultContainer.innerHTML = '';
                setFeedback('test-query-result', false, err.message || 'Benutzer nicht gefunden.');
            } finally {
                btnTestQuery.disabled = false;
                btnTestQuery.textContent = 'Abfrage testen';
            }
        });
    }

    // 6. Manual Sync Now
    const btnSyncNow = document.getElementById('btn-sync-now');
    if (btnSyncNow) {
        btnSyncNow.addEventListener('click', async () => {
            const ok = await confirm('Möchten Sie die LDAP-Synchronisation jetzt starten?', {
                title: 'Synchronisation starten',
                confirmText: 'Jetzt starten',
                type: 'primary'
            });
            if (!ok) {
                return;
            }

            btnSyncNow.disabled = true;
            btnSyncNow.textContent = 'Synchronisation läuft...';

            try {
                const res = await apiRequest('/api/ldap/sync-now', {
                    method: 'POST',
                });

                const badge = document.getElementById('sync-status-badge');
                if (badge) {
                    badge.className = `badge ${res.badge_class}`;
                    badge.textContent = res.status_label;
                }

                const lastSyncEl = document.getElementById('sync-last-time');
                if (lastSyncEl && res.synced_at) {
                    lastSyncEl.textContent = res.synced_at;
                }

                const msg = `Synchronisation abgeschlossen (${res.duration_seconds}s): ` +
                    `${res.users_imported} importiert, ${res.users_updated} aktualisiert, ` +
                    `${res.users_deactivated} deaktiviert, ${res.users_skipped} übersprungen.`;

                setFeedback('sync-now-result', res.status !== 'failed', msg);
            } catch (err) {
                setFeedback('sync-now-result', false, err.message || 'Synchronisation fehlgeschlagen.');
            } finally {
                btnSyncNow.disabled = false;
                btnSyncNow.textContent = 'Jetzt synchronisieren';
            }
        });
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }
}
