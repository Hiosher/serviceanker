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

    // 1. Tab-Umschaltung
    const tabLinks = document.querySelectorAll('.tab-btn[data-tab]');
    const tabContents = document.querySelectorAll('.tab-content');

    function activateTab(tabId) {
        tabLinks.forEach((btn) => {
            btn.classList.toggle('active', btn.dataset.tab === tabId);
        });
        tabContents.forEach((content) => {
            content.classList.toggle('active', content.id === tabId);
        });
    }

    tabLinks.forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            const tabId = btn.dataset.tab;
            if (tabId) {
                activateTab(tabId);
                window.location.hash = tabId;
            }
        });
    });

    if (window.location.hash) {
        const hashTab = window.location.hash.replace('#', '');
        if (hashTab && document.getElementById(hashTab)) {
            activateTab(hashTab);
        }
    }

    // 2. Automatische Port-Vorbelegung anhand der Verschlüsselung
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

    function setButtonLoading(btn, isLoading, loadingText, defaultText) {
        btn.disabled = isLoading;
        const labelEl = btn.querySelector('[data-btn-label]');
        if (labelEl) {
            labelEl.textContent = isLoading ? loadingText : defaultText;
        } else {
            btn.textContent = isLoading ? loadingText : defaultText;
        }
    }

    function setFeedback(elementId, isSuccess, message) {
        const el = document.getElementById(elementId);
        if (!el) return;
        el.className = `alert ${isSuccess ? 'alert-success' : 'alert-error'} adm-ldap-feedback`;
        el.textContent = message;
    }

    // 3. Verbindungstest
    const btnTestConn = document.getElementById('btn-test-connection');
    if (btnTestConn) {
        btnTestConn.addEventListener('click', async () => {
            setButtonLoading(btnTestConn, true, 'Verbindung wird geprüft...', 'Verbindung testen');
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

                setFeedback('test-connection-result', true, res.message || 'Verbindung erfolgreich.');
            } catch (err) {
                setFeedback('test-connection-result', false, err.message || 'Verbindung fehlgeschlagen.');
            } finally {
                setButtonLoading(btnTestConn, false, 'Verbindung wird geprüft...', 'Verbindung testen');
            }
        });
    }

    // 4. Bind-Test
    const btnTestBind = document.getElementById('btn-test-bind');
    if (btnTestBind) {
        btnTestBind.addEventListener('click', async () => {
            setButtonLoading(btnTestBind, true, 'Anmeldung wird geprüft...', 'Bind testen');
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

                setFeedback('test-bind-result', true, res.message || 'Anmeldung erfolgreich.');
            } catch (err) {
                setFeedback('test-bind-result', false, err.message || 'Anmeldung fehlgeschlagen.');
            } finally {
                setButtonLoading(btnTestBind, false, 'Anmeldung wird geprüft...', 'Bind testen');
            }
        });
    }

    // 5. Testabfrage / Vorschau
    const btnTestQuery = document.getElementById('btn-test-query');
    if (btnTestQuery) {
        btnTestQuery.addEventListener('click', async () => {
            const usernameInput = document.getElementById('test-query-username');
            const username = usernameInput ? usernameInput.value.trim() : '';
            if (!username) {
                setFeedback('test-query-result', false, 'Bitte gib einen Benutzernamen ein.');
                return;
            }

            setButtonLoading(btnTestQuery, true, 'Abfrage läuft...', 'Abfrage testen');
            const resultContainer = document.getElementById('test-query-preview');

            try {
                const res = await apiRequest('/api/ldap/test-query', {
                    method: 'POST',
                    body: { username },
                });

                const u = res.user;
                if (resultContainer) {
                    const groups = Array.isArray(u.groups) ? u.groups : [];
                    const groupItems = groups.length > 0
                        ? `<ul class="adm-ldap-group-list">${groups.map((g) => `<li><code>${escapeHtml(g)}</code></li>`).join('')}</ul>`
                        : '<span class="text-muted">Keine Gruppen</span>';

                    resultContainer.innerHTML = `
                        <div class="adm-ldap-preview-card">
                            <h3 class="adm-ldap-preview-title">Gefundener Datensatz</h3>
                            <div class="table-responsive">
                                <table class="table">
                                    <tbody>
                                        <tr><th>Benutzername</th><td><code>${escapeHtml(u.username)}</code></td></tr>
                                        <tr><th>Vollständiger Name</th><td>${escapeHtml(u.full_name)}</td></tr>
                                        <tr><th>E-Mail</th><td>${escapeHtml(u.email)}</td></tr>
                                        <tr><th>Abteilung</th><td>${escapeHtml(u.department || '–')}</td></tr>
                                        <tr><th>Telefon</th><td>${escapeHtml(u.phone || '–')}</td></tr>
                                        <tr><th>GUID</th><td><code>${escapeHtml(u.guid)}</code></td></tr>
                                        <tr><th>Status</th><td>${u.is_active ? '<span class="badge badge-success">Aktiv</span>' : '<span class="badge badge-danger">Gesperrt</span>'}</td></tr>
                                        <tr><th>Gruppen (${groups.length})</th><td>${groupItems}</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    `;
                }
                setFeedback('test-query-result', true, `Erfolgreich aufgelöst: ${u.username}`);
            } catch (err) {
                if (resultContainer) {
                    resultContainer.innerHTML = '';
                }
                setFeedback('test-query-result', false, err.message || 'Benutzer nicht gefunden.');
            } finally {
                setButtonLoading(btnTestQuery, false, 'Abfrage läuft...', 'Abfrage testen');
            }
        });
    }

    // 6. Manueller Sofort-Abgleich
    const btnSyncNow = document.getElementById('btn-sync-now');
    if (btnSyncNow) {
        btnSyncNow.addEventListener('click', async () => {
            const ok = await confirm('Möchtest du die LDAP-Synchronisation jetzt starten?', {
                title: 'Synchronisation starten',
                confirmText: 'Jetzt starten',
                type: 'primary',
            });
            if (!ok) {
                return;
            }

            setButtonLoading(btnSyncNow, true, 'Synchronisation läuft...', 'Jetzt abgleichen');

            try {
                const res = await apiRequest('/api/ldap/sync-now', {
                    method: 'POST',
                });

                const badge = document.getElementById('sync-status-badge');
                if (badge) {
                    badge.className = `badge ${res.badge_class || 'badge-neutral'}`;
                    badge.textContent = res.status_label || '';
                }

                const lastSyncEl = document.getElementById('sync-last-time');
                if (lastSyncEl && res.synced_at) {
                    lastSyncEl.textContent = res.synced_at;
                }

                const msg =
                    `Synchronisation abgeschlossen (${res.duration_seconds}s): ` +
                    `${res.users_imported} importiert, ${res.users_updated} aktualisiert, ` +
                    `${res.users_deactivated} deaktiviert, ${res.users_skipped} übersprungen.`;

                setFeedback('sync-now-result', res.status !== 'failed', msg);
            } catch (err) {
                setFeedback('sync-now-result', false, err.message || 'Synchronisation fehlgeschlagen.');
            } finally {
                setButtonLoading(btnSyncNow, false, 'Synchronisation läuft...', 'Jetzt abgleichen');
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
            .replace(/'/g, '&apos;');
    }
}
