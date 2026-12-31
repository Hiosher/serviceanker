/**
 * ServiceAnker – E-Mail-Administration, Monitor, Center-Profile & Postfächer (Teilpaket 6C)
 */
import { apiRequest } from './api.js';
import { confirm, prompt, toast } from './modal.js';
import { t } from './i18n.js';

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
        if (tabKey !== 'queue') {
            url.searchParams.delete('subtab');
        }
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
                sectionMsGraph.classList.toggle('is-hidden', !isGraph);
                sectionImapSmtp.classList.toggle('is-hidden', isGraph);
            });
        });
    }

    // 3. Live-Verbindungstest für Microsoft Graph
    const btnTestGraph = document.getElementById('btn-test-graph-connection');
    const testSpinner = document.getElementById('test-spinner');
    const testAlert = document.getElementById('test-connection-alert');

    if (btnTestGraph) {
        const originalGraphBtnLabel = btnTestGraph.textContent.trim() || t('admin_mail.test_connection');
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
            btnTestGraph.textContent = t('admin_mail.testing_connection');
            if (testSpinner) testSpinner.classList.remove('is-hidden');
            if (testAlert) testAlert.classList.add('is-hidden');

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

                const msg = data?.message || t('admin_mail.connection_success');
                showFeedback('test-connection-alert', true, msg);
                toast.success(msg);
            } catch (err) {
                const errMsg = err.message || t('admin_mail.connection_failed');
                showFeedback('test-connection-alert', false, errMsg);
                toast.error(errMsg);
            } finally {
                btnTestGraph.disabled = false;
                btnTestGraph.textContent = originalGraphBtnLabel;
                if (testSpinner) testSpinner.classList.add('is-hidden');
            }
        });
    }

    // 4. Sofortiger Abruf (Poll Now) in der Postfach-Übersicht
    document.querySelectorAll('.btn-poll-now').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const accountId = btn.getAttribute('data-account-id');
            if (!accountId) return;

            const originalLabel = btn.textContent.trim() || t('admin_mail.poll_default');
            btn.disabled = true;
            btn.textContent = t('admin_mail.polling');

            try {
                const data = await apiRequest(`/api/admin/mail-accounts/${encodeURIComponent(accountId)}/poll-now`, {
                    method: 'POST',
                });
                const msg = data?.message || t('admin_mail.poll_done');
                showFeedback('mail-accounts-alert', true, msg);
                toast.success(msg);
                setTimeout(() => {
                    window.ServiceAnker?.preserveScroll?.();
                    window.location.reload();
                }, 1500);
            } catch (err) {
                const errMsg = err.message || t('admin_mail.poll_failed');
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
                modalTitle.textContent = accName
                    ? t('admin_mail.send_test_title_with_name', { name: accName })
                    : t('admin_mail.send_test_title');
            }
            if (modalFeedback) {
                modalFeedback.className = 'adm-mail-feedback is-hidden';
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
                modalFeedback.textContent = t('admin_mail.invalid_recipient');
            }
            return;
        }

        if (btnSubmitTestMail) {
            btnSubmitTestMail.disabled = true;
            btnSubmitTestMail.textContent = t('admin_mail.sending');
        }

        try {
            const data = await apiRequest(`/api/admin/mail-accounts/${encodeURIComponent(accId)}/send-test`, {
                method: 'POST',
                body: { recipient_email: recipient },
            });
            const msg = data?.message || t('admin_mail.send_test_success');
            if (modalFeedback) {
                modalFeedback.className = 'alert alert-success adm-mail-feedback';
                modalFeedback.textContent = msg;
            }
            toast.success(msg);
            setTimeout(() => closeModal(modalTestMail), 1800);
        } catch (err) {
            const errMsg = err.message || t('admin_mail.send_test_failed');
            if (modalFeedback) {
                modalFeedback.className = 'alert alert-error adm-mail-feedback';
                modalFeedback.textContent = errMsg;
            }
            toast.error(errMsg);
        } finally {
            if (btnSubmitTestMail) {
                btnSubmitTestMail.disabled = false;
                btnSubmitTestMail.textContent = t('admin_mail.send');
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
                modalDetailsTitle.textContent = t('admin_mail.queue_details_title', { id: btn.dataset.id || '' });
            }
            let out = `${t('admin_mail.detail_subject', { value: btn.dataset.subject || '' })}\n`;
            if (btn.dataset.header) {
                out += `${t('admin_mail.detail_message_id', { value: btn.dataset.header })}\n`;
            }
            if (btn.dataset.error) {
                out += `\n${t('admin_mail.detail_error_header')}\n${btn.dataset.error}\n`;
            }
            out += `\n${t('admin_mail.detail_body_header')}\n${btn.dataset.body || t('admin_mail.detail_no_body')}`;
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
                modalDetailsTitle.textContent = t('admin_mail.ingest_headers_title', { id: btn.dataset.id || '' });
            }
            const bodyPreview = (btn.dataset.body || '').trim();
            const bodySection = bodyPreview !== ''
                ? `\n\n${t('admin_mail.detail_body_header')}\n${bodyPreview}`
                : '';
            const out =
                `${t('admin_mail.detail_sender', { value: btn.dataset.sender || '' })}\n` +
                `${t('admin_mail.detail_subject', { value: btn.dataset.subject || '' })}` +
                `${bodySection}\n\n` +
                `${t('admin_mail.detail_raw_headers')}\n${btn.dataset.headers || ''}`;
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

            const ok = await confirm(t('admin_mail.retry_confirm_msg', { id }), {
                title: t('admin_mail.retry_confirm_title'),
                type: 'primary',
                confirmText: t('admin_mail.retry_btn'),
            });
            if (!ok) return;

            const originalLabel = btn.textContent.trim() || t('admin_mail.retry_btn');
            btn.disabled = true;
            btn.textContent = t('admin_mail.requeuing');

            try {
                const data = await apiRequest(`/api/admin/mail/queue/${encodeURIComponent(id)}/retry`, {
                    method: 'POST',
                });
                const msg = data?.message || t('admin_mail.retry_success');
                showFeedback('monitor-alert', true, msg);
                toast.success(msg);
                setTimeout(() => {
                    window.ServiceAnker?.preserveScroll?.();
                    window.location.reload();
                }, 800);
            } catch (err) {
                const errMsg = err.message || t('admin_mail.retry_failed');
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
                t('admin_mail.cancel_prompt_msg'),
                t('admin_mail.cancel_default_reason'),
                {
                    title: t('admin_mail.cancel_prompt_title'),
                    confirmText: t('admin_mail.cancel_confirm_btn'),
                    cancelText: t('admin_mail.cancel_abort_btn'),
                }
            );
            if (reason === null) return;

            const originalLabel = btn.textContent.trim() || t('admin_mail.cancel_abort_btn');
            btn.disabled = true;
            btn.textContent = t('admin_mail.cancelling');

            try {
                const data = await apiRequest(`/api/admin/mail/queue/${encodeURIComponent(id)}/cancel`, {
                    method: 'POST',
                    body: { reason },
                });
                const msg = data?.message || t('admin_mail.cancel_success');
                showFeedback('monitor-alert', true, msg);
                toast.success(msg);
                setTimeout(() => {
                    window.ServiceAnker?.preserveScroll?.();
                    window.location.reload();
                }, 800);
            } catch (err) {
                const errMsg = err.message || t('admin_mail.cancel_failed');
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
            const ok = await confirm(t('admin_mail.batch_retry_msg'), {
                title: t('admin_mail.batch_retry_title'),
                type: 'primary',
                confirmText: t('admin_mail.batch_retry_btn'),
            });
            if (!ok) return;

            const scRaw = btnBatchRetry.dataset.serviceCenterId || '';
            const serviceCenterId = scRaw !== '' ? parseInt(scRaw, 10) : null;
            const originalLabel = btnBatchRetry.textContent.trim();
            btnBatchRetry.disabled = true;
            btnBatchRetry.textContent = t('admin_mail.requeuing');

            try {
                const data = await apiRequest('/api/admin/mail/queue/retry-failed', {
                    method: 'POST',
                    body: { service_center_id: serviceCenterId },
                });
                const msg = data?.message || t('admin_mail.batch_retry_success');
                showFeedback('monitor-alert', true, msg);
                toast.success(msg);
                setTimeout(() => {
                    window.ServiceAnker?.preserveScroll?.();
                    window.location.reload();
                }, 900);
            } catch (err) {
                const errMsg = err.message || t('admin_mail.batch_retry_failed');
                showFeedback('monitor-alert', false, errMsg);
                toast.error(errMsg);
                btnBatchRetry.disabled = false;
                btnBatchRetry.textContent = originalLabel;
            }
        });
    }

    // 10. Modal für Ingest-Freigabe (Reprozessieren / Quarantäne-Release & Verwerfen)
    const modalReprocess = document.getElementById('modal-reprocess');
    const formReprocess = document.getElementById('form-reprocess');
    const reprocessLogId = document.getElementById('reprocess-log-id');
    const reprocessInfo = document.getElementById('reprocess-info');
    const reprocessBodyGroup = document.getElementById('reprocess-body-group');
    const reprocessBodyPreview = document.getElementById('reprocess-body-preview');
    const reprocessModeGroup = document.getElementById('reprocess-release-mode-group');
    const reprocessModeSelect = document.getElementById('reprocess-release-mode');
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
            const bodyVal = (btn.dataset.body || '').trim();
            if (reprocessBodyGroup && reprocessBodyPreview) {
                if (bodyVal !== '') {
                    reprocessBodyPreview.textContent = bodyVal.slice(0, 600);
                    reprocessBodyGroup.classList.remove('is-hidden');
                } else {
                    reprocessBodyPreview.textContent = '';
                    reprocessBodyGroup.classList.add('is-hidden');
                }
            }
            const hasEntity = Boolean((btn.dataset.entityType || '') !== '' && (btn.dataset.entityId || '') !== '');
            if (reprocessModeGroup && reprocessModeSelect) {
                reprocessModeSelect.value = hasEntity ? 'auto_target' : 'new_ticket';
                if (hasEntity) {
                    reprocessModeGroup.classList.remove('is-hidden');
                } else {
                    reprocessModeGroup.classList.add('is-hidden');
                }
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

    document.querySelectorAll('.action-discard-quarantine').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const id = btn.dataset.id;
            if (!id) return;

            const ok = await confirm(t('admin_mail.discard_confirm_msg', { id }), {
                title: t('admin_mail.discard_confirm_title'),
                type: 'danger',
                confirmText: t('admin_mail.discard_btn'),
            });
            if (!ok) return;

            btn.disabled = true;
            btn.textContent = t('admin_mail.discarding');

            try {
                const data = await apiRequest(`/api/admin/mail/ingest/${encodeURIComponent(id)}/discard`, {
                    method: 'POST',
                });
                const msg = data?.message || t('admin_mail.discard_success');
                showFeedback('monitor-alert', true, msg);
                toast.success(msg);
                setTimeout(() => {
                    window.ServiceAnker?.preserveScroll?.();
                    window.location.reload();
                }, 900);
            } catch (err) {
                const errMsg = err.message || t('admin_mail.discard_failed');
                showFeedback('monitor-alert', false, errMsg);
                toast.error(errMsg);
                btn.disabled = false;
                btn.textContent = t('admin_mail.discard_btn');
            }
        });
    });

    if (formReprocess) {
        formReprocess.addEventListener('submit', async (e) => {
            e.preventDefault();
            const id = reprocessLogId?.value || '';
            if (!id) return;

            const centerVal = reprocessCenterSelect?.value || '';
            const commentVal = reprocessComment?.value || '';
            const releaseModeVal = reprocessModeSelect?.value || 'auto_target';

            if (btnReprocessSubmit) {
                btnReprocessSubmit.disabled = true;
                btnReprocessSubmit.textContent = t('admin_mail.reprocessing');
            }

            try {
                const data = await apiRequest(`/api/admin/mail/ingest/${encodeURIComponent(id)}/reprocess`, {
                    method: 'POST',
                    body: {
                        target_service_center_id: centerVal ? parseInt(centerVal, 10) : null,
                        custom_comment: commentVal,
                        release_mode: releaseModeVal,
                    },
                });
                closeModal(modalReprocess);
                const msg = data?.message || t('admin_mail.reprocess_success');
                showFeedback('monitor-alert', true, msg);
                toast.success(msg);
                setTimeout(() => {
                    window.ServiceAnker?.preserveScroll?.();
                    window.location.reload();
                }, 900);
            } catch (err) {
                const errMsg = err.message || t('admin_mail.reprocess_failed');
                showFeedback('monitor-alert', false, errMsg);
                toast.error(errMsg);
                if (btnReprocessSubmit) {
                    btnReprocessSubmit.disabled = false;
                    btnReprocessSubmit.textContent = t('admin_mail.reprocess_btn');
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

    // 12. Center-E-Mail-Profil: Weiterleitungs-Benachrichtigungsmodus (F-080)
    const transferModeRadios = document.querySelectorAll('input[name="transfer_notification_mode"]');
    const transferEmailWrap = document.getElementById('transfer-notification-email-wrap');
    const transferEmailInput = document.getElementById('transfer_notification_email');

    if (transferModeRadios.length > 0 && transferEmailWrap && transferEmailInput) {
        const syncTransferModeUi = () => {
            const checked = document.querySelector('input[name="transfer_notification_mode"]:checked');
            const isDistribution = checked instanceof HTMLInputElement && checked.value === 'distribution_email';
            transferEmailWrap.classList.toggle('is-hidden', !isDistribution);
            transferEmailInput.required = isDistribution;
            if (isDistribution && document.activeElement !== transferEmailInput) {
                transferEmailInput.focus();
            }
        };

        transferModeRadios.forEach((radio) => {
            radio.addEventListener('change', syncTransferModeUi);
        });
    }

    // 13. Globale Mail-Einstellungen: Live-Prüfung, ob für die Standard-Absender-Adresse ein Abruf-Postfach aktiv ist
    const fallbackSenderInput = document.getElementById('fallback_sender_email');
    const fallbackSenderCheckBtn = document.getElementById('btn-check-fallback-sender');
    const fallbackSenderStatusBox = document.getElementById('fallback-sender-mailbox-status');

    if (fallbackSenderInput && fallbackSenderStatusBox) {
        const endpoint = fallbackSenderStatusBox.getAttribute('data-check-endpoint') || '/api/admin/mail/settings/check-sender-mailbox';
        const btnLabelEl = fallbackSenderCheckBtn?.querySelector('[data-check-btn-label]') || null;
        const originalBtnLabel = btnLabelEl?.textContent?.trim() || fallbackSenderCheckBtn?.textContent?.trim() || '';
        const titleEl = fallbackSenderStatusBox.querySelector('[data-sender-status-title]');
        const msgEl = fallbackSenderStatusBox.querySelector('[data-sender-status-message]');
        const subNoteEl = fallbackSenderStatusBox.querySelector('[data-sender-status-subnote]');
        const actionsWrap = fallbackSenderStatusBox.querySelector('[data-sender-status-actions]');
        const actionLinkEl = fallbackSenderStatusBox.querySelector('[data-sender-status-link]');
        const actionTabBtnEl = fallbackSenderStatusBox.querySelector('[data-sender-status-tab-btn]');
        const iconActive = fallbackSenderStatusBox.querySelector('[data-sender-icon="active"]');
        const iconWarning = fallbackSenderStatusBox.querySelector('[data-sender-icon="warning"]');
        const iconInvalid = fallbackSenderStatusBox.querySelector('[data-sender-icon="invalid"]');

        let debounceTimer = null;
        let checkSeq = 0;
        let lastCheckedEmail = fallbackSenderInput.value.trim().toLowerCase();

        const renderSenderCheckResult = (data) => {
            const status = typeof data?.status === 'string' ? data.status : 'missing';
            const alertClass = status === 'active'
                ? 'alert-success'
                : (status === 'invalid' ? 'alert-error' : 'alert-warning');

            fallbackSenderStatusBox.className = `alert ${alertClass} adm-mail-sender-status`;

            if (iconActive) iconActive.classList.toggle('is-hidden', status !== 'active');
            if (iconWarning) iconWarning.classList.toggle('is-hidden', status !== 'inactive' && status !== 'missing');
            if (iconInvalid) iconInvalid.classList.toggle('is-hidden', status !== 'invalid');

            if (titleEl) titleEl.textContent = typeof data?.title === 'string' ? data.title : '';
            if (msgEl) msgEl.textContent = typeof data?.message === 'string' ? data.message : '';

            if (subNoteEl) {
                const subNote = typeof data?.sub_note === 'string' ? data.sub_note.trim() : '';
                subNoteEl.textContent = subNote;
                subNoteEl.classList.toggle('is-hidden', subNote === '');
            }

            let hasVisibleAction = false;
            const actionLabel = typeof data?.action_label === 'string' ? data.action_label : '';
            const actionUrl = typeof data?.action_url === 'string' ? data.action_url : '';

            if (actionLinkEl) {
                const safeUrl = actionUrl.startsWith('/admin/mail-accounts/') ? actionUrl : '';
                if (safeUrl !== '' && actionLabel !== '') {
                    actionLinkEl.setAttribute('href', safeUrl);
                    actionLinkEl.textContent = actionLabel;
                    actionLinkEl.classList.remove('is-hidden');
                    hasVisibleAction = true;
                } else {
                    actionLinkEl.classList.add('is-hidden');
                }
            }

            if (actionTabBtnEl) {
                if (data?.action_type === 'switch_accounts' && actionLabel !== '') {
                    actionTabBtnEl.textContent = actionLabel;
                    actionTabBtnEl.classList.remove('is-hidden');
                    hasVisibleAction = true;
                } else {
                    actionTabBtnEl.classList.add('is-hidden');
                }
            }

            if (actionsWrap) {
                actionsWrap.classList.toggle('is-hidden', !hasVisibleAction);
            }
        };

        const runSenderMailboxCheck = async ({ explicit = false } = {}) => {
            const rawEmail = fallbackSenderInput.value.trim();
            const normalized = rawEmail.toLowerCase();
            if (!explicit && normalized === lastCheckedEmail) {
                return;
            }

            const seq = ++checkSeq;
            if (explicit && fallbackSenderCheckBtn) {
                fallbackSenderCheckBtn.disabled = true;
                if (btnLabelEl) {
                    btnLabelEl.textContent = t('admin_mail.checking_sender_mailbox');
                }
            }

            try {
                const data = await apiRequest(`${endpoint}?email=${encodeURIComponent(rawEmail)}`, {
                    method: 'GET',
                });
                if (seq !== checkSeq) {
                    return;
                }
                lastCheckedEmail = normalized;
                renderSenderCheckResult(data);
            } catch (err) {
                if (seq !== checkSeq) {
                    return;
                }
                if (explicit) {
                    toast.error(err?.message || t('admin_mail.check_sender_mailbox_failed'));
                }
            } finally {
                if (seq === checkSeq && fallbackSenderCheckBtn) {
                    fallbackSenderCheckBtn.disabled = false;
                    if (btnLabelEl && originalBtnLabel !== '') {
                        btnLabelEl.textContent = originalBtnLabel;
                    }
                }
            }
        };

        fallbackSenderInput.addEventListener('input', () => {
            if (debounceTimer !== null) {
                window.clearTimeout(debounceTimer);
            }
            debounceTimer = window.setTimeout(() => {
                debounceTimer = null;
                runSenderMailboxCheck({ explicit: false });
            }, 350);
        });

        fallbackSenderInput.addEventListener('blur', () => {
            if (debounceTimer !== null) {
                window.clearTimeout(debounceTimer);
                debounceTimer = null;
            }
            runSenderMailboxCheck({ explicit: false });
        });

        if (fallbackSenderCheckBtn) {
            fallbackSenderCheckBtn.addEventListener('click', () => {
                if (debounceTimer !== null) {
                    window.clearTimeout(debounceTimer);
                    debounceTimer = null;
                }
                runSenderMailboxCheck({ explicit: true });
            });
        }
    }
}
