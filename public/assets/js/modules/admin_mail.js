/**
 * ServiceAnker – E-Mail-Administration, Monitor, Center-Profile & Postfächer (Teilpaket 6C)
 */
import { apiRequest } from './api.js';
import { confirm, prompt, toast } from './modal.js';

export function initAdminMail() {
    const root = document.querySelector('[data-admin-mail-root]');
    if (!root) {
        return;
    }

    function showFeedback(elementId, isSuccess, message) {
        const el = document.getElementById(elementId);
        if (!el) return;
        el.className = `alert ${isSuccess ? 'alert-success' : 'alert-error'} adm-mail-feedback`;
        el.textContent = message;
        el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function openModal(modalEl) {
        if (!modalEl) return;
        modalEl.classList.add('is-open');
        const firstFocusable = modalEl.querySelector('input:not([type="hidden"]), select, textarea, button');
        if (firstFocusable) {
            firstFocusable.focus();
        }
    }

    function closeModal(modalEl) {
        if (!modalEl) return;
        modalEl.classList.remove('is-open');
    }

    // Globales Schließen für .adm-mail-modal-overlay (Schließen-Buttons, Backdrop-Klick & Escape)
    document.querySelectorAll('.adm-mail-modal-overlay').forEach((overlay) => {
        overlay.addEventListener('click', (e) => {
            if (e.target === overlay || e.target.closest('[data-adm-mail-modal-close]')) {
                e.preventDefault();
                closeModal(overlay);
            }
        });
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            document.querySelectorAll('.adm-mail-modal-overlay.is-open').forEach((overlay) => {
                closeModal(overlay);
            });
        }
    });

    // 1. Tab-Steuerung in views/admin/mail/index.php
    const tabButtons = document.querySelectorAll('.adm-mail-tab-btn[data-mail-tab]');
    const tabContents = document.querySelectorAll('.adm-mail-tab-content');
    const refreshBtn = document.getElementById('adm-mail-refresh-btn');

    function activateMailTab(targetTabId) {
        tabButtons.forEach((btn) => {
            btn.classList.toggle('active', btn.dataset.mailTab === targetTabId);
        });
        tabContents.forEach((panel) => {
            panel.classList.toggle('active', panel.id === targetTabId);
        });

        const tabKey = targetTabId.replace(/^tab-/, '');
        const url = new URL(window.location.href);
        url.searchParams.set('tab', tabKey);
        window.history.replaceState({}, '', url.toString());

        if (refreshBtn) {
            refreshBtn.setAttribute('href', `/admin/mail?tab=${encodeURIComponent(tabKey)}`);
        }
    }

    tabButtons.forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            if (btn.dataset.mailTab) {
                activateMailTab(btn.dataset.mailTab);
            }
        });
    });

    document.querySelectorAll('[data-switch-mail-tab]').forEach((trigger) => {
        trigger.addEventListener('click', (e) => {
            e.preventDefault();
            const key = trigger.dataset.switchMailTab;
            if (key) {
                activateMailTab(`tab-${key}`);
            }
        });
    });

    // 2. Verbindungstyp-Umschaltung in views/admin/mail_accounts/form.php
    const providerRadios = document.querySelectorAll('input[name="provider_type"]');
    const sectionMsGraph = document.getElementById('section-ms-graph');
    const sectionImapSmtp = document.getElementById('section-imap-smtp');

    if (providerRadios.length > 0 && sectionMsGraph && sectionImapSmtp) {
        providerRadios.forEach((radio) => {
            radio.addEventListener('change', () => {
                const isGraph = radio.value === 'ms_graph';
                sectionMsGraph.classList.toggle('d-none', !isGraph);
                sectionImapSmtp.classList.toggle('d-none', isGraph);
            });
        });
    }

    // 3. Live-Verbindungstest für Microsoft Graph
    const btnTestGraph = document.getElementById('btn-test-graph-connection');
    const testSpinner = document.getElementById('test-spinner');
    const testAlert = document.getElementById('test-connection-alert');

    if (btnTestGraph) {
        const originalGraphBtnLabel = btnTestGraph.textContent.trim() || 'Verbindung testen';
        btnTestGraph.addEventListener('click', async () => {
            const tenantId = document.getElementById('tenant_id')?.value || '';
            const clientId = document.getElementById('client_id')?.value || '';
            const clientSecret = document.getElementById('client_secret')?.value || '';
            const mailboxUpn =
                document.getElementById('graph_mailbox_upn')?.value ||
                document.getElementById('email_address')?.value ||
                '';
            const folder = document.getElementById('graph_folder')?.value || 'Inbox';
            const accountId = document.getElementById('account_id')?.value || '';

            btnTestGraph.disabled = true;
            btnTestGraph.textContent = 'Verbindung wird geprüft...';
            if (testSpinner) testSpinner.classList.remove('d-none');
            if (testAlert) testAlert.classList.add('d-none');

            try {
                const data = await apiRequest('/api/admin/mail-accounts/test-connection', {
                    method: 'POST',
                    body: {
                        tenant_id: tenantId,
                        client_id: clientId,
                        client_secret: clientSecret,
                        mailbox_upn: mailboxUpn,
                        folder: folder,
                        account_id: accountId ? parseInt(accountId, 10) : null,
                    },
                });

                const msg = data?.message || 'Verbindung erfolgreich geprüft.';
                showFeedback('test-connection-alert', true, msg);
                toast.success(msg);
            } catch (err) {
                const errMsg = err.message || 'Verbindungstest fehlgeschlagen.';
                showFeedback('test-connection-alert', false, errMsg);
                toast.error(errMsg);
            } finally {
                btnTestGraph.disabled = false;
                btnTestGraph.textContent = originalGraphBtnLabel;
                if (testSpinner) testSpinner.classList.add('d-none');
            }
        });
    }

    // 4. Sofortiger Abruf (Poll Now) in der Postfach-Übersicht
    document.querySelectorAll('.btn-poll-now').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const accountId = btn.getAttribute('data-account-id');
            if (!accountId) return;

            const originalLabel = btn.textContent.trim() || 'Abrufen';
            btn.disabled = true;
            btn.textContent = 'Wird abgerufen...';

            try {
                const data = await apiRequest(`/api/admin/mail-accounts/${encodeURIComponent(accountId)}/poll-now`, {
                    method: 'POST',
                });
                const msg = data?.message || 'Abruf abgeschlossen.';
                showFeedback('mail-accounts-alert', true, msg);
                toast.success(msg);
                setTimeout(() => window.location.reload(), 1500);
            } catch (err) {
                const errMsg = err.message || 'Abruf fehlgeschlagen.';
                showFeedback('mail-accounts-alert', false, errMsg);
                toast.error(errMsg);
                btn.disabled = false;
                btn.textContent = originalLabel;
            }
        });
    });

    // 5. Modal für Test-E-Mail-Versand
    const modalTestMail = document.getElementById('modal-test-mail');
    const formTestMail = document.getElementById('form-test-mail');
    const btnSubmitTestMail = document.getElementById('btn-submit-test-mail');
    const modalAccountId = document.getElementById('modal-test-account-id');
    const modalRecipient = document.getElementById('modal-test-recipient');
    const modalTitle = document.getElementById('modal-test-title');
    const modalFeedback = document.getElementById('modal-test-feedback');

    document.querySelectorAll('.btn-send-test').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!modalTestMail) return;
            const accId = btn.getAttribute('data-account-id') || '';
            const accName = btn.getAttribute('data-account-name') || '';
            if (modalAccountId) modalAccountId.value = accId;
            if (modalTitle) {
                modalTitle.textContent = accName ? `Test-E-Mail senden (${accName})` : 'Test-E-Mail senden';
            }
            if (modalFeedback) {
                modalFeedback.className = 'adm-mail-feedback d-none';
                modalFeedback.textContent = '';
            }
            openModal(modalTestMail);
        });
    });

    async function handleSendTestMail(e) {
        if (e) e.preventDefault();
        const accId = modalAccountId?.value || '';
        const recipient = modalRecipient?.value?.trim() || '';

        if (!accId || !recipient) {
            if (modalFeedback) {
                modalFeedback.className = 'alert alert-error adm-mail-feedback';
                modalFeedback.textContent = 'Bitte gib eine gültige Empfängeradresse ein.';
            }
            return;
        }

        if (btnSubmitTestMail) {
            btnSubmitTestMail.disabled = true;
            btnSubmitTestMail.textContent = 'Wird gesendet...';
        }

        try {
            const data = await apiRequest(`/api/admin/mail-accounts/${encodeURIComponent(accId)}/send-test`, {
                method: 'POST',
                body: { recipient_email: recipient },
            });
            const msg = data?.message || 'Test-E-Mail wurde versendet.';
            if (modalFeedback) {
                modalFeedback.className = 'alert alert-success adm-mail-feedback';
                modalFeedback.textContent = msg;
            }
            toast.success(msg);
            setTimeout(() => closeModal(modalTestMail), 1800);
        } catch (err) {
            const errMsg = err.message || 'Test-E-Mail konnte nicht gesendet werden.';
            if (modalFeedback) {
                modalFeedback.className = 'alert alert-error adm-mail-feedback';
                modalFeedback.textContent = errMsg;
            }
            toast.error(errMsg);
        } finally {
            if (btnSubmitTestMail) {
                btnSubmitTestMail.disabled = false;
                btnSubmitTestMail.textContent = 'Senden';
            }
        }
    }

    if (formTestMail) {
        formTestMail.addEventListener('submit', handleSendTestMail);
    } else if (btnSubmitTestMail) {
        btnSubmitTestMail.addEventListener('click', handleSendTestMail);
    }

    // 6. Modal für Queue- & Ingest-Details
    const modalDetails = document.getElementById('modal-details');
    const modalDetailsTitle = document.getElementById('modal-details-title');
    const modalDetailsContent = document.getElementById('modal-details-content');

    document.querySelectorAll('.action-details-queue').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!modalDetails) return;
            if (modalDetailsTitle) {
                modalDetailsTitle.textContent = `Warteschlangen-Details #${btn.dataset.id || ''}`;
            }
            let out = `Betreff: ${btn.dataset.subject || ''}\n`;
            if (btn.dataset.header) {
                out += `Message-ID: ${btn.dataset.header}\n`;
            }
            if (btn.dataset.error) {
                out += `\n--- FEHLERMELDUNG ---\n${btn.dataset.error}\n`;
            }
            out += `\n--- NACHRICHTENTEXT ---\n${btn.dataset.body || '(Kein Text vorhanden)'}`;
            if (modalDetailsContent) {
                modalDetailsContent.textContent = out;
            }
            openModal(modalDetails);
        });
    });

    document.querySelectorAll('.action-details-ingest').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!modalDetails) return;
            if (modalDetailsTitle) {
                modalDetailsTitle.textContent = `Kopfzeilen #${btn.dataset.id || ''}`;
            }
            const out =
                `Absender: ${btn.dataset.sender || ''}\n` +
                `Betreff: ${btn.dataset.subject || ''}\n\n` +
                `--- ROH-HEADER ---\n${btn.dataset.headers || ''}`;
            if (modalDetailsContent) {
                modalDetailsContent.textContent = out;
            }
            openModal(modalDetails);
        });
    });

    // 7. Einzel-Wiederholung in der Warteschlange
    document.querySelectorAll('.action-retry-queue').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const id = btn.dataset.id;
            if (!id) return;

            const ok = await confirm(`Möchtest du den Eintrag #${id} erneut zur Zustellung einreihen?`, {
                title: 'Zustellung wiederholen',
                type: 'primary',
                confirmText: 'Wiederholen',
            });
            if (!ok) return;

            const originalLabel = btn.textContent.trim() || 'Wiederholen';
            btn.disabled = true;
            btn.textContent = 'Wird eingereiht...';

            try {
                const data = await apiRequest(`/api/admin/mail/queue/${encodeURIComponent(id)}/retry`, {
                    method: 'POST',
                });
                const msg = data?.message || 'Eintrag erneut eingereiht.';
                showFeedback('monitor-alert', true, msg);
                toast.success(msg);
                setTimeout(() => window.location.reload(), 800);
            } catch (err) {
                const errMsg = err.message || 'Fehler beim Wiederholen.';
                showFeedback('monitor-alert', false, errMsg);
                toast.error(errMsg);
                btn.disabled = false;
                btn.textContent = originalLabel;
            }
        });
    });

    // 8. Einzel-Stornierung in der Warteschlange
    document.querySelectorAll('.action-cancel-queue').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const id = btn.dataset.id;
            if (!id) return;

            const reason = await prompt(
                'Bitte gib optional eine Begründung für die Stornierung an:',
                'Manuell in der E-Mail-Überwachung storniert',
                {
                    title: 'Versand stornieren',
                    confirmText: 'Stornieren',
                    cancelText: 'Abbrechen',
                }
            );
            if (reason === null) return;

            const originalLabel = btn.textContent.trim() || 'Abbrechen';
            btn.disabled = true;
            btn.textContent = 'Wird storniert...';

            try {
                const data = await apiRequest(`/api/admin/mail/queue/${encodeURIComponent(id)}/cancel`, {
                    method: 'POST',
                    body: { reason },
                });
                const msg = data?.message || 'Eintrag storniert.';
                showFeedback('monitor-alert', true, msg);
                toast.success(msg);
                setTimeout(() => window.location.reload(), 800);
            } catch (err) {
                const errMsg = err.message || 'Fehler beim Stornieren.';
                showFeedback('monitor-alert', false, errMsg);
                toast.error(errMsg);
                btn.disabled = false;
                btn.textContent = originalLabel;
            }
        });
    });

    // 9. Sammel-Wiederholung fehlgeschlagener Einträge
    const btnBatchRetry = document.getElementById('btn-batch-retry');
    if (btnBatchRetry) {
        btnBatchRetry.addEventListener('click', async () => {
            const ok = await confirm('Möchtest du alle derzeit fehlgeschlagenen E-Mails erneut einreihen?', {
                title: 'Fehlgeschlagene E-Mails wiederholen',
                type: 'primary',
                confirmText: 'Alle wiederholen',
            });
            if (!ok) return;

            const scRaw = btnBatchRetry.dataset.serviceCenterId || '';
            const serviceCenterId = scRaw !== '' ? parseInt(scRaw, 10) : null;
            const originalLabel = btnBatchRetry.textContent.trim();
            btnBatchRetry.disabled = true;
            btnBatchRetry.textContent = 'Wird eingereiht...';

            try {
                const data = await apiRequest('/api/admin/mail/queue/retry-failed', {
                    method: 'POST',
                    body: { service_center_id: serviceCenterId },
                });
                const msg = data?.message || 'Fehlgeschlagene E-Mails wurden erneut eingereiht.';
                showFeedback('monitor-alert', true, msg);
                toast.success(msg);
                setTimeout(() => window.location.reload(), 900);
            } catch (err) {
                const errMsg = err.message || 'Fehler beim Sammel-Wiederholen.';
                showFeedback('monitor-alert', false, errMsg);
                toast.error(errMsg);
                btnBatchRetry.disabled = false;
                btnBatchRetry.textContent = originalLabel;
            }
        });
    }

    // 10. Modal für Ingest-Freigabe (Reprozessieren)
    const modalReprocess = document.getElementById('modal-reprocess');
    const formReprocess = document.getElementById('form-reprocess');
    const reprocessLogId = document.getElementById('reprocess-log-id');
    const reprocessInfo = document.getElementById('reprocess-info');
    const reprocessCenterSelect = document.getElementById('reprocess-center-id');
    const reprocessComment = document.getElementById('reprocess-comment');
    const btnReprocessSubmit = document.getElementById('btn-reprocess-submit');

    document.querySelectorAll('.action-reprocess-ingest').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!modalReprocess) return;
            if (reprocessLogId) reprocessLogId.value = btn.dataset.id || '';
            if (reprocessInfo) {
                reprocessInfo.textContent = `${btn.dataset.sender || ''} – ${btn.dataset.subject || ''}`;
            }
            if (reprocessCenterSelect && btn.dataset.sc) {
                reprocessCenterSelect.value = btn.dataset.sc;
            }
            if (reprocessComment) {
                reprocessComment.value = '';
            }
            openModal(modalReprocess);
        });
    });

    if (formReprocess) {
        formReprocess.addEventListener('submit', async (e) => {
            e.preventDefault();
            const id = reprocessLogId?.value || '';
            if (!id) return;

            const centerVal = reprocessCenterSelect?.value || '';
            const commentVal = reprocessComment?.value || '';

            if (btnReprocessSubmit) {
                btnReprocessSubmit.disabled = true;
                btnReprocessSubmit.textContent = 'Wird freigegeben...';
            }

            try {
                const data = await apiRequest(`/api/admin/mail/ingest/${encodeURIComponent(id)}/reprocess`, {
                    method: 'POST',
                    body: {
                        target_service_center_id: centerVal ? parseInt(centerVal, 10) : null,
                        custom_comment: commentVal,
                    },
                });
                closeModal(modalReprocess);
                const msg = data?.message || 'E-Mail wurde als Ticket freigegeben.';
                showFeedback('monitor-alert', true, msg);
                toast.success(msg);
                setTimeout(() => window.location.reload(), 900);
            } catch (err) {
                const errMsg = err.message || 'Freigabe fehlgeschlagen.';
                showFeedback('monitor-alert', false, errMsg);
                toast.error(errMsg);
                if (btnReprocessSubmit) {
                    btnReprocessSubmit.disabled = false;
                    btnReprocessSubmit.textContent = 'Freigeben';
                }
            }
        });
    }

    // 11. System-E-Mail-Vorlagen: Scope-Umschalter & klickbare Platzhalter-Chips (F-068)
    const templateScopeSelect = document.querySelector('[data-template-scope-select]');
    if (templateScopeSelect && templateScopeSelect.form) {
        templateScopeSelect.addEventListener('change', () => {
            templateScopeSelect.form.submit();
        });
    }

    const placeholderTargets = Array.from(document.querySelectorAll('[data-placeholder-target]'));
    const placeholderChips = document.querySelectorAll('[data-insert-placeholder]');
    if (placeholderTargets.length > 0 && placeholderChips.length > 0) {
        let activeTarget = document.getElementById('tpl-body') || placeholderTargets[0];

        placeholderTargets.forEach((field) => {
            field.addEventListener('focus', () => {
                activeTarget = field;
            });
        });

        placeholderChips.forEach((chip) => {
            chip.addEventListener('click', () => {
                const token = chip.dataset.insertPlaceholder || '';
                if (!token || !activeTarget || activeTarget.readOnly || activeTarget.disabled) {
                    return;
                }

                const start = typeof activeTarget.selectionStart === 'number' ? activeTarget.selectionStart : activeTarget.value.length;
                const end = typeof activeTarget.selectionEnd === 'number' ? activeTarget.selectionEnd : activeTarget.value.length;
                const before = activeTarget.value.slice(0, start);
                const after = activeTarget.value.slice(end);

                activeTarget.value = `${before}${token}${after}`;
                const nextPos = start + token.length;
                activeTarget.focus();
                if (typeof activeTarget.setSelectionRange === 'function') {
                    activeTarget.setSelectionRange(nextPos, nextPos);
                }
                activeTarget.dispatchEvent(new Event('input', { bubbles: true }));
            });
        });
    }
}
