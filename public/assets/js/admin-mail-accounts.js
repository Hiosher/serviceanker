/**
 * ServiceAnker – Admin E-Mail-Postfächer & Microsoft Graph Interaktion (F-005)
 */

document.addEventListener('DOMContentLoaded', () => {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        || document.querySelector('input[name="_csrf_token"]')?.value
        || '';

    // 1. Umschaltung zwischen Microsoft Graph und IMAP/SMTP
    const providerRadios = document.querySelectorAll('input[name="provider_type"]');
    const sectionMsGraph = document.getElementById('section-ms-graph');
    const sectionImapSmtp = document.getElementById('section-imap-smtp');

    if (providerRadios.length > 0 && sectionMsGraph && sectionImapSmtp) {
        const toggleSections = (val) => {
            if (val === 'ms_graph') {
                sectionMsGraph.style.display = 'block';
                sectionImapSmtp.style.display = 'none';
            } else {
                sectionMsGraph.style.display = 'none';
                sectionImapSmtp.style.display = 'block';
            }
        };

        providerRadios.forEach(radio => {
            radio.addEventListener('change', (e) => {
                toggleSections(e.target.value);
            });
        });
    }

    // 2. Live-Verbindungstest für Microsoft Graph
    const btnTestGraph = document.getElementById('btn-test-graph-connection');
    const testSpinner = document.getElementById('test-spinner');
    const testAlert = document.getElementById('test-connection-alert');

    if (btnTestGraph) {
        btnTestGraph.addEventListener('click', async () => {
            const tenantId = document.getElementById('tenant_id')?.value || '';
            const clientId = document.getElementById('client_id')?.value || '';
            const clientSecret = document.getElementById('client_secret')?.value || '';
            const mailboxUpn = document.getElementById('graph_mailbox_upn')?.value || document.getElementById('email_address')?.value || '';
            const folder = document.getElementById('graph_folder')?.value || 'Inbox';
            const accountId = document.getElementById('account_id')?.value || '';

            btnTestGraph.disabled = true;
            if (testSpinner) testSpinner.style.display = 'inline';
            if (testAlert) testAlert.style.display = 'none';

            try {
                const response = await fetch('/api/admin/mail-accounts/test-connection', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        tenant_id: tenantId,
                        client_id: clientId,
                        client_secret: clientSecret,
                        mailbox_upn: mailboxUpn,
                        folder: folder,
                        account_id: accountId ? parseInt(accountId, 10) : null,
                    }),
                });

                const data = await response.json();

                if (testAlert) {
                    testAlert.style.display = 'block';
                    if (data.success) {
                        testAlert.innerHTML = `
                            <div style="background: #f0fdf4; border: 1px solid #86efac; color: #166534; padding: 0.85rem 1rem; border-radius: 6px;">
                                <strong>✅ Verbindung erfolgreich:</strong> ${escapeHtml(data.data?.message || 'OAuth2-Token und Postfach-Zugriff bestätigt.')}
                            </div>
                        `;
                    } else {
                        const errMsg = data.error?.message || 'Verbindungstest fehlgeschlagen.';
                        testAlert.innerHTML = `
                            <div style="background: #fef2f2; border: 1px solid #fca5a5; color: #991b1b; padding: 0.85rem 1rem; border-radius: 6px;">
                                <strong>❌ Verbindungsfehler:</strong> ${escapeHtml(errMsg)}
                            </div>
                        `;
                    }
                }
            } catch (err) {
                if (testAlert) {
                    testAlert.style.display = 'block';
                    testAlert.innerHTML = `
                        <div style="background: #fef2f2; border: 1px solid #fca5a5; color: #991b1b; padding: 0.85rem 1rem; border-radius: 6px;">
                            <strong>❌ Netzwerkfehler:</strong> ${escapeHtml(err.message)}
                        </div>
                    `;
                }
            } finally {
                btnTestGraph.disabled = false;
                if (testSpinner) testSpinner.style.display = 'none';
            }
        });
    }

    // 3. Sofortiger Ingest-Lauf (Poll Now) in der Übersicht
    const pollButtons = document.querySelectorAll('.btn-poll-now');
    const mainAlert = document.getElementById('mail-accounts-alert');

    pollButtons.forEach(btn => {
        btn.addEventListener('click', async () => {
            const accountId = btn.getAttribute('data-account-id');
            if (!accountId) return;

            const originalText = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '⏳ Abrufen...';

            try {
                const response = await fetch(`/api/admin/mail-accounts/${accountId}/poll-now`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                    },
                });

                const data = await response.json();

                if (mainAlert) {
                    mainAlert.style.display = 'block';
                    if (data.success) {
                        mainAlert.innerHTML = `
                            <div style="background: #f0fdf4; border: 1px solid #86efac; color: #166534; padding: 0.85rem 1rem; border-radius: 6px;">
                                <strong>✅ Abruf erfolgreich:</strong> ${escapeHtml(data.data?.message || 'Ingest abgeschlossen.')}
                            </div>
                        `;
                        // Nach 2 Sekunden neu laden für aktualisierte Zeitstempel
                        setTimeout(() => window.location.reload(), 2000);
                    } else {
                        mainAlert.innerHTML = `
                            <div style="background: #fef2f2; border: 1px solid #fca5a5; color: #991b1b; padding: 0.85rem 1rem; border-radius: 6px;">
                                <strong>❌ Ingest-Fehler:</strong> ${escapeHtml(data.error?.message || 'Abruf fehlgeschlagen.')}
                            </div>
                        `;
                    }
                }
            } catch (err) {
                if (mainAlert) {
                    mainAlert.style.display = 'block';
                    mainAlert.innerHTML = `
                        <div style="background: #fef2f2; border: 1px solid #fca5a5; color: #991b1b; padding: 0.85rem 1rem; border-radius: 6px;">
                            <strong>❌ Fehler:</strong> ${escapeHtml(err.message)}
                        </div>
                    `;
                }
            } finally {
                btn.disabled = false;
                btn.innerHTML = originalText;
            }
        });
    });

    // 4. Modal für Test-E-Mail-Versand
    const modalTestMail = document.getElementById('modal-test-mail');
    const btnCloseModal = document.getElementById('btn-close-test-modal');
    const btnCancelModal = document.getElementById('btn-cancel-test');
    const btnSubmitTestMail = document.getElementById('btn-submit-test-mail');
    const modalAccountId = document.getElementById('modal-test-account-id');
    const modalRecipient = document.getElementById('modal-test-recipient');
    const modalTitle = document.getElementById('modal-test-title');
    const modalFeedback = document.getElementById('modal-test-feedback');

    const openTestModal = (accId, accName) => {
        if (!modalTestMail) return;
        if (modalAccountId) modalAccountId.value = accId;
        if (modalTitle) modalTitle.textContent = `✉️ Test-E-Mail senden (${accName})`;
        if (modalFeedback) {
            modalFeedback.style.display = 'none';
            modalFeedback.innerHTML = '';
        }
        modalTestMail.style.display = 'flex';
        modalRecipient?.focus();
    };

    const closeTestModal = () => {
        if (modalTestMail) modalTestMail.style.display = 'none';
    };

    document.querySelectorAll('.btn-send-test').forEach(btn => {
        btn.addEventListener('click', () => {
            const accId = btn.getAttribute('data-account-id');
            const accName = btn.getAttribute('data-account-name') || '';
            openTestModal(accId, accName);
        });
    });

    if (btnCloseModal) btnCloseModal.addEventListener('click', closeTestModal);
    if (btnCancelModal) btnCancelModal.addEventListener('click', closeTestModal);

    if (btnSubmitTestMail) {
        btnSubmitTestMail.addEventListener('click', async () => {
            const accId = modalAccountId?.value;
            const recipient = modalRecipient?.value?.trim() || '';

            if (!accId || !recipient) {
                if (modalFeedback) {
                    modalFeedback.style.display = 'block';
                    modalFeedback.innerHTML = '<span style="color: #dc2626;">Bitte eine gültige Empfängeradresse angeben.</span>';
                }
                return;
            }

            btnSubmitTestMail.disabled = true;
            btnSubmitTestMail.innerHTML = '⏳ Sende...';

            try {
                const response = await fetch(`/api/admin/mail-accounts/${accId}/send-test`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        recipient_email: recipient,
                    }),
                });

                const data = await response.json();

                if (modalFeedback) {
                    modalFeedback.style.display = 'block';
                    if (data.success) {
                        modalFeedback.innerHTML = `
                            <div style="background: #f0fdf4; border: 1px solid #86efac; color: #166534; padding: 0.6rem 0.8rem; border-radius: 4px; font-size: 0.88rem;">
                                <strong>✅ Erfolgreich:</strong> ${escapeHtml(data.data?.message || 'Test-E-Mail wurde versendet.')}
                            </div>
                        `;
                        setTimeout(closeTestModal, 2500);
                    } else {
                        modalFeedback.innerHTML = `
                            <div style="background: #fef2f2; border: 1px solid #fca5a5; color: #991b1b; padding: 0.6rem 0.8rem; border-radius: 4px; font-size: 0.88rem;">
                                <strong>❌ Versandfehler:</strong> ${escapeHtml(data.error?.message || 'E-Mail konnte nicht gesendet werden.')}
                            </div>
                        `;
                    }
                }
            } catch (err) {
                if (modalFeedback) {
                    modalFeedback.style.display = 'block';
                    modalFeedback.innerHTML = `
                        <div style="background: #fef2f2; border: 1px solid #fca5a5; color: #991b1b; padding: 0.6rem 0.8rem; border-radius: 4px; font-size: 0.88rem;">
                            <strong>❌ Fehler:</strong> ${escapeHtml(err.message)}
                        </div>
                    `;
                }
            } finally {
                btnSubmitTestMail.disabled = false;
                btnSubmitTestMail.innerHTML = '📤 Jetzt senden';
            }
        });
    }

    function escapeHtml(str) {
        if (!str) return '';
        const div = document.createElement('div');
        div.textContent = String(str);
        return div.innerHTML;
    }
});
