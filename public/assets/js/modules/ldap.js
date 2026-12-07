/**
 * ServiceAnker: LDAP & Active Directory WebGUI Administration (F-003)
 */
import { apiRequest } from './api.js';
import { confirm } from './modal.js';
import { t } from './i18n.js';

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
            setButtonLoading(btnTestConn, true, t('ldap.testing_connection'), t('ldap.test_connection'));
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

                setFeedback('test-connection-result', true, res.message || t('ldap.connection_success'));
            } catch (err) {
                setFeedback('test-connection-result', false, err.message || t('ldap.connection_failed'));
            } finally {
                setButtonLoading(btnTestConn, false, t('ldap.testing_connection'), t('ldap.test_connection'));
            }
        });
    }

    // 4. Bind-Test
    const btnTestBind = document.getElementById('btn-test-bind');
    if (btnTestBind) {
        btnTestBind.addEventListener('click', async () => {
            setButtonLoading(btnTestBind, true, t('ldap.testing_bind'), t('ldap.test_bind'));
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

                setFeedback('test-bind-result', true, res.message || t('ldap.bind_success'));
            } catch (err) {
                setFeedback('test-bind-result', false, err.message || t('ldap.bind_failed'));
            } finally {
                setButtonLoading(btnTestBind, false, t('ldap.testing_bind'), t('ldap.test_bind'));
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
                setFeedback('test-query-result', false, t('ldap.enter_username'));
                return;
            }

            setButtonLoading(btnTestQuery, true, t('ldap.query_running'), t('ldap.test_query'));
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
                        : `<span class="text-muted">${escapeHtml(t('ldap.no_groups'))}</span>`;

                    resultContainer.innerHTML = `
                        <div class="adm-ldap-preview-card">
                            <h3 class="adm-ldap-preview-title">${escapeHtml(t('ldap.found_record'))}</h3>
                            <div class="table-responsive">
                                <table class="table">
                                    <tbody>
                                        <tr><th>${escapeHtml(t('ldap.field_username'))}</th><td><code>${escapeHtml(u.username)}</code></td></tr>
                                        <tr><th>${escapeHtml(t('ldap.field_full_name'))}</th><td>${escapeHtml(u.full_name)}</td></tr>
                                        <tr><th>${escapeHtml(t('ldap.field_email'))}</th><td>${escapeHtml(u.email)}</td></tr>
                                        <tr><th>${escapeHtml(t('ldap.field_department'))}</th><td>${escapeHtml(u.department || '–')}</td></tr>
                                        <tr><th>${escapeHtml(t('ldap.field_phone'))}</th><td>${escapeHtml(u.phone || '–')}</td></tr>
                                        <tr><th>${escapeHtml(t('ldap.field_guid'))}</th><td><code>${escapeHtml(u.guid)}</code></td></tr>
                                        <tr><th>${escapeHtml(t('ldap.field_status'))}</th><td>${u.is_active ? `<span class="badge badge-success">${escapeHtml(t('ldap.status_active'))}</span>` : `<span class="badge badge-danger">${escapeHtml(t('ldap.status_locked'))}</span>`}</td></tr>
                                        <tr><th>${escapeHtml(t('ldap.field_groups', { count: groups.length }))}</th><td>${groupItems}</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    `;
                }
                setFeedback('test-query-result', true, t('ldap.resolved_success', { username: u.username }));
            } catch (err) {
                if (resultContainer) {
                    resultContainer.innerHTML = '';
                }
                setFeedback('test-query-result', false, err.message || t('ldap.user_not_found'));
            } finally {
                setButtonLoading(btnTestQuery, false, t('ldap.query_running'), t('ldap.test_query'));
            }
        });
    }

    // 6. Manueller Sofort-Abgleich
    const btnSyncNow = document.getElementById('btn-sync-now');
    if (btnSyncNow) {
        btnSyncNow.addEventListener('click', async () => {
            const ok = await confirm(t('ldap.confirm_sync_msg'), {
                title: t('ldap.confirm_sync_title'),
                confirmText: t('ldap.confirm_sync_btn'),
                type: 'primary',
            });
            if (!ok) {
                return;
            }

            setButtonLoading(btnSyncNow, true, t('ldap.sync_running'), t('ldap.sync_now'));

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

                const msg = t('ldap.sync_summary', {
                    duration: res.duration_seconds,
                    imported: res.users_imported,
                    updated: res.users_updated,
                    deactivated: res.users_deactivated,
                    skipped: res.users_skipped,
                });

                setFeedback('sync-now-result', res.status !== 'failed', msg);
            } catch (err) {
                setFeedback('sync-now-result', false, err.message || t('ldap.sync_failed'));
            } finally {
                setButtonLoading(btnSyncNow, false, t('ldap.sync_running'), t('ldap.sync_now'));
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
