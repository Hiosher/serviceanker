/**
 * ServiceAnker – Interaktionsmodul für die Anwendungsbeschaffung
 *
 * Steuert Filterleisten, den mehrstufigen Antragsassistenten (Neu & Entwurf),
 * die KI-Vorbefüllung, Dossier-Dialoge (Ad-hoc-Aufgabe & Delegation) sowie die
 * QS-Testmatrix inklusive Zwischenablage-Screenshots.
 */

import { prompt, toast } from './modal.js';
import { t } from './i18n.js';
import { buildSafeInternalUrl } from './forms.js';

function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta && meta.content) return meta.content;
    const input = document.querySelector('input[name="_csrf_token"]');
    return input ? input.value : '';
}

function initAutoSubmitFilters() {
    // Auto-Submit für Filter-Selects läuft zentral über forms.js ([data-submit-on-change])
}

function openDialogModal(modalEl) {
    if (!modalEl) return;
    modalEl._previousFocus = document.activeElement;
    modalEl.style.display = 'flex';
    document.body.classList.add('sa-modal-open');
    const firstInput = modalEl.querySelector('input:not([type="hidden"]):not([readonly]), select, textarea, button');
    if (firstInput && typeof firstInput.focus === 'function') {
        firstInput.focus();
    }
}

function closeDialogModal(modalEl) {
    if (!modalEl) return;
    modalEl.style.display = 'none';
    const anyOpen = Array.from(document.querySelectorAll('.sa-modal-backdrop')).some(
        (el) => el.style.display !== 'none' && getComputedStyle(el).display !== 'none'
    );
    if (!anyOpen) {
        document.body.classList.remove('sa-modal-open');
    }
    if (modalEl._previousFocus && typeof modalEl._previousFocus.focus === 'function') {
        modalEl._previousFocus.focus();
    }
}

function initWizardForm() {
    const form = document.querySelector('form[data-procurement-wizard]');
    if (!form) return;

    const appNameInput = document.getElementById('application_name');
    const dupBox = document.getElementById('duplicate-warning-box');
    let dupTimer = null;

    if (appNameInput && dupBox) {
        appNameInput.addEventListener('input', () => {
            clearTimeout(dupTimer);
            const q = appNameInput.value.trim();
            if (q.length < 3) {
                dupBox.style.display = 'none';
                return;
            }
            dupTimer = setTimeout(() => {
                fetch('/api/app-procurement/duplicate-check?q=' + encodeURIComponent(q))
                    .then((r) => r.json())
                    .then((resp) => {
                        const data = resp && resp.data ? resp.data : resp;
                        const cmdbMatches = data && Array.isArray(data.cmdb_matches) ? data.cmdb_matches : [];
                        const procMatches = data && Array.isArray(data.procurement_matches) ? data.procurement_matches : [];
                        if (!cmdbMatches.length && !procMatches.length) {
                            dupBox.style.display = 'none';
                            return;
                        }
                        const msgs = [];
                        const cmdbPrefix = escapeHtml(t('procurement.dup_cmdb_prefix', {}, 'Inventar-Bestand:'));
                        const procPrefix = escapeHtml(t('procurement.dup_proc_prefix', {}, 'Laufende/Frühere Beschaffung:'));
                        cmdbMatches.forEach((m) => {
                            const code = escapeHtml(m.ci_number || m.code || '');
                            const name = escapeHtml(m.name || '');
                            const status = escapeHtml(m.status || '');
                            msgs.push(cmdbPrefix + ' <strong>' + (code ? code + ' – ' : '') + name + '</strong> (' + status + ')');
                        });
                        procMatches.forEach((p) => {
                            const reqNo = escapeHtml(p.request_number || '');
                            const app = escapeHtml(p.application_name || '');
                            const status = escapeHtml(p.status || '');
                            msgs.push(procPrefix + ' <strong>' + reqNo + ' – ' + app + '</strong> (' + status + ')');
                        });
                        dupBox.innerHTML =
                            '<strong>' +
                            escapeHtml(t('procurement.dup_warning_title', {}, 'Hinweis zur Portfolio-Redundanzprüfung:')) +
                            '</strong> ' +
                            escapeHtml(t('procurement.dup_warning_intro', {}, 'Es wurden ähnliche Anwendungen gefunden:')) +
                            '<br>' +
                            msgs.join('<br>');
                        dupBox.style.display = 'block';
                    })
                    .catch(() => {});
            }, 350);
        });
    }

    function updateConditionalFields() {
        form.querySelectorAll('.intake-dynamic-group').forEach((grp) => {
            const depField = grp.getAttribute('data-dep-field');
            const depVal = grp.getAttribute('data-dep-value') || '';
            const depOp = grp.getAttribute('data-dep-operator') || 'equals';
            if (!depField) return;

            const sourceEl = document.getElementById(depField) || document.getElementById('intake_' + depField);
            if (!sourceEl) return;

            const actual = sourceEl.value !== undefined && sourceEl.value !== null ? String(sourceEl.value) : '';
            let visible = true;

            if (depOp === 'equals' || depOp === 'eq') {
                visible = actual === depVal;
            } else if (depOp === 'not_equals' || depOp === 'neq') {
                visible = actual !== depVal;
            } else if (depOp === 'is_not_empty' || depOp === 'not_empty') {
                visible = actual.trim() !== '';
            } else if (depOp === 'is_empty' || depOp === 'empty') {
                visible = actual.trim() === '';
            } else if (depOp === 'in') {
                const listIn = (depVal.includes('|') ? depVal.split('|') : depVal.split(',')).map((s) => s.trim());
                visible = listIn.includes(actual);
            } else if (depOp === 'not_in') {
                const listNotIn = (depVal.includes('|') ? depVal.split('|') : depVal.split(',')).map((s) => s.trim());
                visible = !listNotIn.includes(actual);
            } else if (depOp === 'greater_than' || depOp === 'gt') {
                visible = !Number.isNaN(parseFloat(actual)) && !Number.isNaN(parseFloat(depVal)) && parseFloat(actual) > parseFloat(depVal);
            } else if (depOp === 'greater_than_or_equal' || depOp === 'gte') {
                visible = !Number.isNaN(parseFloat(actual)) && !Number.isNaN(parseFloat(depVal)) && parseFloat(actual) >= parseFloat(depVal);
            } else if (depOp === 'less_than' || depOp === 'lt') {
                visible = !Number.isNaN(parseFloat(actual)) && !Number.isNaN(parseFloat(depVal)) && parseFloat(actual) < parseFloat(depVal);
            } else if (depOp === 'less_than_or_equal' || depOp === 'lte') {
                visible = !Number.isNaN(parseFloat(actual)) && !Number.isNaN(parseFloat(depVal)) && parseFloat(actual) <= parseFloat(depVal);
            }

            grp.style.display = visible ? '' : 'none';
            const inputEl = grp.querySelector('input, select, textarea');
            if (inputEl) {
                if (inputEl.dataset.wasRequired === undefined && inputEl.hasAttribute('required')) {
                    inputEl.dataset.wasRequired = '1';
                }
                if (!visible) {
                    inputEl.removeAttribute('required');
                } else if (inputEl.dataset.wasRequired === '1') {
                    inputEl.setAttribute('required', 'required');
                }
            }
        });
    }

    form.addEventListener('change', updateConditionalFields);
    updateConditionalFields();

    // KI-Vorbefüllung für Erstantrag / Entwurf
    const btnAi = document.getElementById('btn_ai_prefill_intake');
    const fileAi = document.getElementById('ai_intake_doc_input');
    const statusAi = document.getElementById('ai_intake_status');

    if (btnAi && fileAi && statusAi) {
        btnAi.addEventListener('click', () => {
            if (!fileAi.files || !fileAi.files[0]) {
                statusAi.textContent = t(
                    'procurement.ai_intake_select_file',
                    {},
                    'Bitte wähle zuerst eine Herstellerunterlage (PDF, TXT, DOCX) aus.'
                );
                return;
            }
            statusAi.textContent = t(
                'procurement.ai_intake_analyzing',
                {},
                'Herstellerunterlage wird analysiert und Felder werden extrahiert...'
            );
            btnAi.disabled = true;

            const bpInput = document.getElementById('blueprint_id');
            const scInput = document.getElementById('service_center_id');
            const fd = new FormData();
            fd.append('_csrf_token', getCsrfToken());
            fd.append('blueprint_id', bpInput ? bpInput.value : '0');
            if (scInput && scInput.value) {
                fd.append('service_center_id', scInput.value);
            }
            fd.append('vendor_document', fileAi.files[0]);

            fetch('/api/app-procurement/ai/prefill-intake', {
                method: 'POST',
                body: fd,
            })
                .then((r) => r.json())
                .then((res) => {
                    btnAi.disabled = false;
                    if (!res.success) {
                        statusAi.textContent = t(
                            'procurement.ai_intake_error',
                            { message: res.error || t('procurement.ai_intake_error_default', {}, 'Analyse nicht möglich.') },
                            'Fehler: ' + (res.error || 'Analyse nicht möglich.')
                        );
                        return;
                    }
                    const payload = res.data || {};
                    const fields = payload.suggested_fields || {};
                    const quotes = payload.field_sources || {};
                    let filledCount = 0;

                    Object.keys(fields).forEach((k) => {
                        const val = fields[k];
                        if (val === null || val === '') return;
                        const target = document.getElementById(k) || document.getElementById('intake_' + k);
                        if (target) {
                            target.value = val;
                            target.style.borderColor = 'var(--primary)';
                            filledCount++;
                        }
                        const qEl = document.getElementById('quote_' + k);
                        if (qEl && quotes[k]) {
                            qEl.textContent = t(
                                'procurement.ai_intake_source',
                                { quote: quotes[k] },
                                'KI-Entwurf – Quelle: ' + quotes[k]
                            );
                        }
                    });

                    if (filledCount > 0) {
                        const aiFlag = document.getElementById('intake_ai_assisted');
                        if (aiFlag) {
                            aiFlag.value = '1';
                        }
                    }

                    updateConditionalFields();
                    const modelLabel = payload.model_used || t('procurement.ai_intake_model_fallback', {}, 'KI');
                    statusAi.textContent =
                        filledCount === 1
                            ? t(
                                  'procurement.ai_intake_done_one',
                                  { model: modelLabel },
                                  `1 Feld aus Unterlage vorbefüllt (${modelLabel}). Bitte prüfe alle Angaben vor dem Absenden.`
                              )
                            : t(
                                  'procurement.ai_intake_done_other',
                                  { count: filledCount, model: modelLabel },
                                  `${filledCount} Felder aus Unterlage vorbefüllt (${modelLabel}). Bitte prüfe alle Angaben vor dem Absenden.`
                              );
                })
                .catch(() => {
                    btnAi.disabled = false;
                    statusAi.textContent = t(
                        'procurement.ai_intake_conn_error',
                        {},
                        'Verbindungsfehler bei der Dokumentenanalyse.'
                    );
                });
        });
    }

    // Wizard Stepper
    let currentStep = 1;
    const totalSteps = 4;
    const btnPrev = document.getElementById('btn-wizard-prev');
    const btnNext = document.getElementById('btn-wizard-next');
    const btnSubmit = document.getElementById('btn-wizard-submit');
    const btnDraft = document.getElementById('btn-save-draft');
    const aiBox = document.getElementById('step-1-ai-box');

    function getSelectText(id) {
        const el = document.getElementById(id);
        if (!el) return '–';
        if (el.tagName === 'SELECT' && el.selectedIndex >= 0) {
            return el.options[el.selectedIndex].text.trim() || '–';
        }
        if (el.tagName === 'INPUT') {
            const prev = el.previousElementSibling;
            return (prev && prev.tagName === 'INPUT' ? prev.value : el.value) || '–';
        }
        return '–';
    }

    function getInputValue(id, fallback = '–') {
        const el = document.getElementById(id);
        return el && el.value.trim() !== '' ? el.value.trim() : fallback;
    }

    function renderSummary() {
        const summaryBox = document.getElementById('wizard-summary-content');
        if (!summaryBox) return;

        const naLabel = t('procurement.summary_na', {}, 'k. A.');
        const zeroCost = t('procurement.summary_zero_cost', {}, '0,00');
        const rows = [
            [t('procurement.summary_application', {}, 'Anwendung'), getInputValue('application_name')],
            [t('procurement.summary_vendor', {}, 'Hersteller'), getInputValue('vendor_name')],
            [t('procurement.summary_project', {}, 'Vorhaben'), getInputValue('title')],
            [t('procurement.summary_deployment_model', {}, 'Betriebsmodell'), getSelectText('deployment_model')],
            [t('procurement.summary_ci_type', {}, 'Inventar-Gerätetyp'), getSelectText('target_ci_type')],
            [t('procurement.summary_service_center', {}, 'Federführendes Service-Center'), getSelectText('service_center_id')],
            [t('procurement.summary_business_owner', {}, 'Anwendungsverantwortung'), getSelectText('business_owner')],
            [t('procurement.summary_functional_admin', {}, 'Fachliche Administration'), getSelectText('functional_admin')],
            [t('procurement.summary_technical_owner', {}, 'Technische Administration'), getSelectText('technical_owner')],
            [
                t('procurement.summary_users_cost_center', {}, 'Benutzer / Kostenstelle'),
                t(
                    'procurement.summary_users_cost_center_val',
                    {
                        users: getInputValue('estimated_users_count', naLabel),
                        cost_center: getInputValue('cost_center', naLabel),
                    },
                    getInputValue('estimated_users_count', naLabel) + ' Benutzer · ' + getInputValue('cost_center', naLabel)
                ),
            ],
            [
                t('procurement.summary_estimated_costs', {}, 'Geschätzte Kosten'),
                t(
                    'procurement.summary_estimated_costs_val',
                    {
                        one_time: getInputValue('estimated_one_time_cost', zeroCost),
                        annual: getInputValue('estimated_annual_cost', zeroCost),
                    },
                    getInputValue('estimated_one_time_cost', zeroCost) +
                        ' EUR einmalig · ' +
                        getInputValue('estimated_annual_cost', zeroCost) +
                        ' EUR p. a.'
                ),
            ],
        ];

        let dlHtml = '<dl class="proc-summary-dl">';
        rows.forEach(([label, val]) => {
            dlHtml += '<dt>' + escapeHtml(label) + '</dt><dd>' + escapeHtml(val) + '</dd>';
        });

        form.querySelectorAll('.intake-dynamic-group').forEach((grp) => {
            if (grp.offsetParent === null) return;
            const lbl = grp.querySelector('label');
            const input = grp.querySelector('input, select, textarea');
            if (lbl && input && input.value.trim() !== '') {
                const lText = lbl.textContent.replace(/\*/g, '').trim();
                const vText =
                    input.tagName === 'SELECT' && input.selectedIndex >= 0
                        ? input.options[input.selectedIndex].text.trim()
                        : input.value.trim();
                dlHtml += '<dt>' + escapeHtml(lText) + '</dt><dd>' + escapeHtml(vText) + '</dd>';
            }
        });
        dlHtml += '</dl>';
        summaryBox.innerHTML = dlHtml;
    }

    function validateCurrentPane(step) {
        const pane = document.getElementById('wizard-pane-' + step);
        if (!pane) return true;
        const inputs = pane.querySelectorAll('input, select, textarea');
        for (let i = 0; i < inputs.length; i++) {
            const el = inputs[i];
            if (el.offsetParent === null) continue;
            if (!el.checkValidity()) {
                el.reportValidity();
                return false;
            }
        }
        return true;
    }

    function setStep(step) {
        currentStep = step;
        for (let i = 1; i <= totalSteps; i++) {
            const p = document.getElementById('wizard-pane-' + i);
            if (p) p.style.display = i === currentStep ? '' : 'none';
        }
        if (aiBox) {
            const isAiAllowed = aiBox.dataset.aiAvailable !== '0';
            aiBox.hidden = !isAiAllowed;
            aiBox.style.display = currentStep === 1 && isAiAllowed ? '' : 'none';
        }
        document.querySelectorAll('.proc-wizard-step-btn').forEach((btn) => {
            const s = parseInt(btn.getAttribute('data-step'), 10);
            btn.classList.toggle('is-active', s === currentStep);
            btn.setAttribute('aria-current', s === currentStep ? 'step' : 'false');
        });
        if (btnPrev) btnPrev.style.display = currentStep > 1 ? '' : 'none';
        if (btnNext) btnNext.style.display = currentStep < totalSteps ? '' : 'none';
        if (btnSubmit) btnSubmit.style.display = currentStep === totalSteps ? '' : 'none';

        if (currentStep === totalSteps) {
            renderSummary();
        }
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    if (btnNext) {
        btnNext.addEventListener('click', () => {
            if (validateCurrentPane(currentStep)) {
                setStep(currentStep + 1);
            }
        });
    }

    if (btnPrev) {
        btnPrev.addEventListener('click', () => {
            setStep(currentStep - 1);
        });
    }

    document.querySelectorAll('.proc-wizard-step-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetStep = parseInt(btn.getAttribute('data-step'), 10);
            if (targetStep < currentStep) {
                setStep(targetStep);
            } else if (targetStep > currentStep && validateCurrentPane(currentStep)) {
                setStep(targetStep);
            }
        });
    });

    if (btnDraft) {
        btnDraft.addEventListener('click', () => {
            form.querySelectorAll('[required]').forEach((reqEl) => {
                reqEl.removeAttribute('required');
            });
        });
    }

    const serviceCenterEl = document.getElementById('service_center_id');
    if (serviceCenterEl && aiBox) {
        const syncAiBoxVisibility = () => {
            let scAiEnabled = true;
            if (serviceCenterEl.tagName === 'SELECT') {
                const selectedOpt = serviceCenterEl.options[serviceCenterEl.selectedIndex];
                scAiEnabled = selectedOpt ? selectedOpt.getAttribute('data-ai-enabled') === '1' : false;
            } else {
                scAiEnabled = serviceCenterEl.getAttribute('data-ai-enabled') !== '0';
            }
            aiBox.dataset.aiAvailable = scAiEnabled ? '1' : '0';
            aiBox.hidden = !scAiEnabled;
            aiBox.style.display = currentStep === 1 && scAiEnabled ? '' : 'none';
        };
        serviceCenterEl.addEventListener('change', syncAiBoxVisibility);
        syncAiBoxVisibility();
    }

    setStep(1);
}

function initDossierInteractions() {
    // KI-Gate-Vorbefüllung
    document.querySelectorAll('.btn-ai-gate-prefill').forEach((btn) => {
        btn.addEventListener('click', () => {
            const procId = btn.getAttribute('data-proc-id');
            const gateId = btn.getAttribute('data-gate-id');
            const statusBox = document.getElementById('ai-gate-status-' + gateId);
            if (statusBox) {
                statusBox.style.display = 'block';
                statusBox.textContent = t(
                    'procurement.ai_gate_analyzing',
                    {},
                    'KI analysiert hochgeladene Herstellerunterlagen für dieses Prüf-Gate...'
                );
            }
            btn.disabled = true;

            const fd = new FormData();
            fd.append('_csrf_token', getCsrfToken());

            fetch('/api/app-procurement/' + procId + '/gates/' + gateId + '/ai-prefill', {
                method: 'POST',
                body: fd,
            })
                .then((r) => r.json())
                .then((res) => {
                    btn.disabled = false;
                    if (!res.success) {
                        if (statusBox) {
                            statusBox.textContent = t(
                                'procurement.ai_gate_notice',
                                { message: res.error || t('procurement.ai_gate_failed_default', {}, 'KI-Analyse fehlgeschlagen.') },
                                'Hinweis: ' + (res.error || 'KI-Analyse fehlgeschlagen.')
                            );
                        }
                        return;
                    }
                    const payload = res.data || {};
                    const fields = payload.suggested_fields || {};
                    const quotes = payload.field_sources || {};
                    let count = 0;

                    Object.keys(fields).forEach((fKey) => {
                        const el = document.getElementById('gf_' + gateId + '_' + fKey);
                        if (el && fields[fKey] !== null && fields[fKey] !== '') {
                            el.value = fields[fKey];
                            el.style.borderColor = 'var(--primary)';
                            count++;
                        }
                        const qEl = document.getElementById('gquote_' + gateId + '_' + fKey);
                        if (qEl && quotes[fKey]) {
                            qEl.textContent = t(
                                'procurement.ai_gate_source',
                                { quote: quotes[fKey] },
                                'KI-Befund aus Herstellerunterlage: ' + quotes[fKey]
                            );
                        }
                    });

                    if (payload.suggested_conditions) {
                        const condEl = document.getElementById('gcond_' + gateId);
                        if (condEl && !condEl.value.trim()) {
                            condEl.value = payload.suggested_conditions;
                            condEl.style.borderColor = 'var(--warning)';
                        }
                    }

                    const aiAssistedEl = document.getElementById('ai_assisted_' + gateId);
                    if (aiAssistedEl) aiAssistedEl.value = '1';

                    const aiSourcesEl = document.getElementById('ai_sources_' + gateId);
                    if (aiSourcesEl && Array.isArray(payload.used_attachment_ids)) {
                        aiSourcesEl.value = payload.used_attachment_ids.join(',');
                    }

                    if (statusBox) {
                        const summaryLabel = payload.summary || t('procurement.ai_gate_summary_default', {}, 'Analyse abgeschlossen');
                        statusBox.textContent =
                            count === 1
                                ? t(
                                      'procurement.ai_gate_done_one',
                                      { summary: summaryLabel },
                                      `1 Prüffeld und Auflagen-Entwurf per KI vorbefüllt (${summaryLabel}). Bitte fachlich prüfen und freigeben.`
                                  )
                                : t(
                                      'procurement.ai_gate_done_other',
                                      { count, summary: summaryLabel },
                                      `${count} Prüffelder und Auflagen-Entwurf per KI vorbefüllt (${summaryLabel}). Bitte fachlich prüfen und freigeben.`
                                  );
                    }
                })
                .catch(() => {
                    btn.disabled = false;
                    if (statusBox) {
                        statusBox.textContent = t('procurement.ai_gate_error', {}, 'Fehler bei der KI-Gate-Vorbefüllung.');
                    }
                });
        });
    });

    // Freigabesperre bei offenen Testfehlern
    document.querySelectorAll('select[data-test-blocked-select]').forEach((sel) => {
        sel.addEventListener('change', () => {
            const form = sel.closest('form');
            const submitBtn = form ? form.querySelector('button[type="submit"]') : null;
            if (!submitBtn) return;
            const isBlocked = sel.getAttribute('data-test-blocked') === '1';
            if (sel.value === 'rejected' || sel.value === 'clarification_required') {
                submitBtn.disabled = false;
                submitBtn.title = '';
            } else if (isBlocked) {
                submitBtn.disabled = true;
                submitBtn.title = t(
                    'procurement.approval_blocked_title',
                    {},
                    'Freigabesperre aktiv: Offene Testfehler vorhanden'
                );
            }
        });
    });

    // Ad-hoc Gate Zuständigkeitsauswahl
    const adhocTypeSel = document.getElementById('adhoc_assignee_type');
    const adhocHiddenVal = document.getElementById('adhoc_assignee_value');
    if (adhocTypeSel && adhocHiddenVal) {
        const requesterId = adhocTypeSel.getAttribute('data-requester-id') || '';
        const syncAdhocVal = () => {
            const t = adhocTypeSel.value;
            const effectivePickerKey = t === 'service_center_lead' ? 'service_center' : t;
            ['role', 'service_center', 'position', 'user', 'requester'].forEach((typeKey) => {
                const el = document.getElementById('adhoc_val_' + typeKey);
                if (el) {
                    if (typeKey === effectivePickerKey) {
                        el.style.display = 'block';
                        adhocHiddenVal.value = t === 'requester' ? requesterId : el.value;
                    } else {
                        el.style.display = 'none';
                    }
                }
            });
        };
        adhocTypeSel.addEventListener('change', syncAdhocVal);
        document.querySelectorAll('.adhoc-val-picker').forEach((el) => {
            el.addEventListener('change', () => {
                adhocHiddenVal.value = el.value;
            });
        });
        syncAdhocVal();
    }

    // Reassign / Delegation Zuständigkeitsauswahl
    const reassignTypeSel = document.getElementById('reassign_assignee_type');
    const reassignHiddenVal = document.getElementById('reassign_assignee_value');
    const syncReassignVal = (preferredVal) => {
        if (!reassignTypeSel || !reassignHiddenVal) return;
        const requesterId = reassignTypeSel.getAttribute('data-requester-id') || '';
        const t = reassignTypeSel.value;
        const effectivePickerKey = t === 'service_center_lead' ? 'service_center' : t;
        ['role', 'service_center', 'position', 'user', 'requester'].forEach((typeKey) => {
            const el = document.getElementById('reassign_val_' + typeKey);
            if (el) {
                if (typeKey === effectivePickerKey) {
                    el.style.display = 'block';
                    if (preferredVal !== undefined && preferredVal !== null && preferredVal !== '') {
                        el.value = preferredVal;
                    }
                    reassignHiddenVal.value = t === 'requester' ? requesterId : el.value;
                } else {
                    el.style.display = 'none';
                }
            }
        });
    };

    if (reassignTypeSel && reassignHiddenVal) {
        reassignTypeSel.addEventListener('change', () => syncReassignVal());
        document.querySelectorAll('.reassign-val-picker').forEach((el) => {
            el.addEventListener('change', () => {
                reassignHiddenVal.value = el.value;
            });
        });
    }

    // Deklarative Modal-Steuerung (Ad-hoc & Reassign)
    document.querySelectorAll('[data-modal-open]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-modal-open');
            const modalEl = targetId ? document.getElementById(targetId) : null;
            openDialogModal(modalEl);
        });
    });

    document.querySelectorAll('[data-open-reassign]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const rawProcId = (btn.getAttribute('data-proc-id') || '').trim();
            const rawGateId = (btn.getAttribute('data-gate-id') || '').trim();
            const procId = /^\d+$/.test(rawProcId) ? Number.parseInt(rawProcId, 10) : NaN;
            const gateId = /^\d+$/.test(rawGateId) ? Number.parseInt(rawGateId, 10) : NaN;
            const gateTitle = btn.getAttribute('data-gate-title') || '';
            const currentType = btn.getAttribute('data-assignee-type') || 'role';
            const currentVal = btn.getAttribute('data-assignee-value') || '';

            const form = document.getElementById('reassign-gate-form');
            if (form && Number.isInteger(procId) && procId > 0 && Number.isInteger(gateId) && gateId > 0) {
                form.action =
                    '/app-procurement/' +
                    encodeURIComponent(String(procId)) +
                    '/gates/' +
                    encodeURIComponent(String(gateId)) +
                    '/reassign';
            }
            const titleEl = document.getElementById('reassign-modal-title');
            if (titleEl) {
                titleEl.textContent = t(
                    'procurement.reassign_modal_title',
                    { title: gateTitle },
                    'Zuständigkeit übertragen: ' + gateTitle
                );
            }
            if (reassignTypeSel) {
                reassignTypeSel.value = currentType;
            }
            syncReassignVal(currentVal);
            openDialogModal(document.getElementById('modal-reassign-gate'));
        });
    });

    document.querySelectorAll('[data-modal-close]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const modalEl = btn.closest('.sa-modal-backdrop');
            closeDialogModal(modalEl);
        });
    });

    document.querySelectorAll('#modal-adhoc-gate, #modal-reassign-gate').forEach((backdrop) => {
        backdrop.addEventListener('click', (e) => {
            if (e.target === backdrop) {
                closeDialogModal(backdrop);
            }
        });
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            document.querySelectorAll('#modal-adhoc-gate, #modal-reassign-gate').forEach((backdrop) => {
                if (backdrop.style.display !== 'none' && getComputedStyle(backdrop).display !== 'none') {
                    closeDialogModal(backdrop);
                }
            });
        }
    });
}

function initDossierSidebar() {
    const root = document.getElementById('procurement-dossier-root');
    const sidebar = document.getElementById('proc-dossier-sidebar');
    if (!root || !sidebar) return;

    const STORAGE_OPEN_KEY = 'serviceanker_proc_dossier_open';
    const STORAGE_TAB_KEY = 'serviceanker_proc_dossier_tab';
    const validTabs = ['intake', 'stages', 'docs'];
    const sidebarBody = sidebar.querySelector('.proc-dossier-body');

    function setActiveTab(tabKey) {
        const targetTab = validTabs.includes(tabKey) ? tabKey : 'intake';
        sidebar.querySelectorAll('[data-dossier-tab-btn]').forEach((btn) => {
            const isMatch = btn.getAttribute('data-dossier-tab-btn') === targetTab;
            btn.classList.toggle('is-active', isMatch);
            btn.setAttribute('aria-selected', isMatch ? 'true' : 'false');
        });
        sidebar.querySelectorAll('[data-dossier-pane]').forEach((pane) => {
            const isMatch = pane.getAttribute('data-dossier-pane') === targetTab;
            pane.classList.toggle('is-active', isMatch);
        });
        try {
            window.localStorage.setItem(STORAGE_TAB_KEY, targetTab);
        } catch {
            // LocalStorage nicht verfügbar
        }
    }

    function setDossierOpen(isOpen, optionalTabKey) {
        root.classList.toggle('is-dossier-open', Boolean(isOpen));
        document.querySelectorAll('[data-dossier-toggle]').forEach((btn) => {
            btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            const labelEl = btn.querySelector('[data-dossier-toggle-label]');
            if (labelEl) {
                labelEl.textContent = isOpen
                    ? t('procurement.dossier_hide', {}, 'Beschaffungsakte ausblenden')
                    : t('procurement.dossier_show', {}, 'Beschaffungsakte einblenden');
            }
        });
        if (optionalTabKey) {
            setActiveTab(optionalTabKey);
        }
        try {
            window.localStorage.setItem(STORAGE_OPEN_KEY, isOpen ? '1' : '0');
        } catch {
            // LocalStorage nicht verfügbar
        }
    }

    document.querySelectorAll('[data-dossier-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const currentlyOpen = root.classList.contains('is-dossier-open');
            setDossierOpen(!currentlyOpen);
        });
    });

    document.querySelectorAll('[data-dossier-close]').forEach((btn) => {
        btn.addEventListener('click', () => {
            setDossierOpen(false);
        });
    });

    document.querySelectorAll('[data-dossier-open-tab]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const tabKey = btn.getAttribute('data-dossier-open-tab') || 'intake';
            setDossierOpen(true, tabKey);
            if (sidebarBody) {
                sidebarBody.scrollTop = 0;
            }
        });
    });

    sidebar.querySelectorAll('[data-dossier-tab-btn]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const tabKey = btn.getAttribute('data-dossier-tab-btn') || 'intake';
            setActiveTab(tabKey);
            if (sidebarBody) {
                sidebarBody.scrollTop = 0;
            }
        });
    });

    // Initialzustand aus LocalStorage wiederherstellen (Standard: eingeklappt)
    let savedOpen = false;
    let savedTab = 'intake';
    try {
        savedOpen = window.localStorage.getItem(STORAGE_OPEN_KEY) === '1';
        const storedTab = window.localStorage.getItem(STORAGE_TAB_KEY);
        if (storedTab && validTabs.includes(storedTab)) {
            savedTab = storedTab;
        }
    } catch {
        // Fallback auf Standardwerte
    }

    setActiveTab(savedTab);
    setDossierOpen(savedOpen);
    if (savedOpen && sidebarBody) {
        window.ServiceAnker?.reapplyPreservedScroll?.(sidebarBody);
    }
}

function initTestMatrix() {
    const matrices = document.querySelectorAll('[data-test-matrix]');
    if (!matrices.length) return;

    function uploadScreenshotBase64(procId, caseId, dataUri, filename) {
        const row = document.getElementById('test-case-row-' + caseId);
        if (!row) return;

        const formData = new FormData();
        formData.append('data_uri', dataUri);
        formData.append('filename', filename || 'screenshot_' + Date.now() + '.png');
        formData.append('_csrf_token', getCsrfToken());

        fetch('/app-procurement/' + procId + '/test-cases/' + caseId + '/screenshots', {
            method: 'POST',
            body: formData,
            headers: { Accept: 'application/json' },
        })
            .then((res) => res.json())
            .then((json) => {
                if (json.success && json.attachment) {
                    const pool = document.querySelector('.screenshot-pool-' + caseId);
                    if (pool) {
                        const safeDownloadUrl = buildSafeInternalUrl(json.attachment.download_url);
                        if (safeDownloadUrl) {
                            const chip = document.createElement('a');
                            chip.href = safeDownloadUrl;
                            chip.target = '_blank';
                            chip.rel = 'noopener noreferrer';
                            chip.className = 'proc-shot-chip';
                            const labelSpan = document.createElement('span');
                            labelSpan.textContent = json.attachment.original_filename || 'screenshot.png';
                            chip.appendChild(labelSpan);
                            pool.appendChild(chip);
                        }
                    }
                    toast.success(t('procurement.screenshot_uploaded', {}, 'Nachweis wurde erfolgreich angehängt.'));
                } else {
                    toast.error(
                        t(
                            'procurement.upload_failed',
                            { message: json.error || t('procurement.unknown_error', {}, 'Unbekannter Fehler') },
                            'Upload fehlgeschlagen: ' + (json.error || 'Unbekannter Fehler')
                        )
                    );
                }
            })
            .catch((err) => {
                toast.error(
                    t('procurement.upload_network_error', { message: err.message }, 'Netzwerkfehler beim Upload: ' + err.message)
                );
            });
    }

    // Status-Auswahl
    document.querySelectorAll('select[data-test-status-select]').forEach((sel) => {
        sel.addEventListener('change', () => {
            const procId = sel.getAttribute('data-proc-id');
            const gateId = sel.getAttribute('data-gate-id');
            const caseId = sel.getAttribute('data-case-id');
            const row = document.getElementById('test-case-row-' + caseId);
            const titleEl = row ? row.querySelector('[data-case-title]') : null;

            const formData = new FormData();
            formData.append('test_case_id', caseId);
            formData.append('test_status', sel.value);
            if (titleEl) {
                formData.append('test_case_title', titleEl.textContent.trim());
            }
            formData.append('_csrf_token', getCsrfToken());

            fetch('/app-procurement/' + procId + '/gates/' + gateId + '/test-cases', {
                method: 'POST',
                body: formData,
                headers: { Accept: 'application/json' },
            })
                .then((res) => res.json())
                .then((json) => {
                    if (json.success) {
                        window.ServiceAnker?.preserveScroll?.();
                        window.location.reload();
                    } else {
                        toast.error(
                            t(
                                'procurement.update_failed',
                                { message: json.error || t('procurement.unknown_error', {}, 'Unbekannter Fehler') },
                                'Fehler beim Aktualisieren: ' + (json.error || 'Unbekannter Fehler')
                            )
                        );
                    }
                })
                .catch((err) => {
                    toast.error(t('procurement.network_error', { message: err.message }, 'Netzwerkfehler: ' + err.message));
                });
        });
    });

    // Festgestelltes Ergebnis bearbeiten (ServiceAnker Modal-Prompt statt window.prompt)
    document.querySelectorAll('[data-edit-actual-result]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const procId = btn.getAttribute('data-proc-id');
            const gateId = btn.getAttribute('data-gate-id');
            const caseId = btn.getAttribute('data-case-id');
            const textEl = document.getElementById('actual-text-' + caseId);
            const currentVal = btn.getAttribute('data-current-val') || '';

            const newVal = await prompt(
                t('procurement.actual_result_prompt', {}, 'Festgestelltes Ergebnis oder Prüfhinweis erfassen:'),
                currentVal,
                {
                    title: t('procurement.actual_result_title', {}, 'Testergebnis bearbeiten'),
                    confirmText: t('procurement.actual_result_save', {}, 'Speichern'),
                    placeholder: t('procurement.actual_result_placeholder', {}, 'Beobachtetes Verhalten dokumentieren...'),
                }
            );
            if (newVal === null) return;

            const row = document.getElementById('test-case-row-' + caseId);
            const titleEl = row ? row.querySelector('[data-case-title]') : null;

            const formData = new FormData();
            formData.append('test_case_id', caseId);
            formData.append('actual_result', newVal);
            if (titleEl) {
                formData.append('test_case_title', titleEl.textContent.trim());
            }
            formData.append('_csrf_token', getCsrfToken());

            fetch('/app-procurement/' + procId + '/gates/' + gateId + '/test-cases', {
                method: 'POST',
                body: formData,
                headers: { Accept: 'application/json' },
            })
                .then((res) => res.json())
                .then((json) => {
                    if (json.success) {
                        btn.setAttribute('data-current-val', newVal);
                        if (textEl) textEl.textContent = newVal.trim() !== '' ? newVal : '–';
                        toast.success(t('procurement.actual_result_saved', {}, 'Testergebnis gespeichert.'));
                    } else {
                        toast.error(
                            t(
                                'procurement.save_failed',
                                { message: json.error || t('procurement.unknown_error', {}, 'Unbekannter Fehler') },
                                'Fehler beim Speichern: ' + (json.error || 'Unbekannter Fehler')
                            )
                        );
                    }
                })
                .catch((err) => {
                    toast.error(t('procurement.network_error', { message: err.message }, 'Netzwerkfehler: ' + err.message));
                });
        });
    });

    // Screenshot-Auswahl & Dropzone
    document.querySelectorAll('[data-screenshot-trigger]').forEach((zone) => {
        const caseId = zone.getAttribute('data-case-id');
        const procId = zone.getAttribute('data-proc-id');
        const input = document.getElementById('file-input-' + caseId);

        zone.addEventListener('click', () => {
            if (input) input.click();
        });
        zone.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                if (input) input.click();
            }
        });
        zone.addEventListener('dragover', (e) => {
            e.preventDefault();
            zone.classList.add('is-dragover');
        });
        zone.addEventListener('dragleave', () => {
            zone.classList.remove('is-dragover');
        });
        zone.addEventListener('drop', (e) => {
            e.preventDefault();
            zone.classList.remove('is-dragover');
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]) {
                const file = e.dataTransfer.files[0];
                const reader = new FileReader();
                reader.onload = (evt) => {
                    uploadScreenshotBase64(procId, caseId, evt.target.result, file.name);
                };
                reader.readAsDataURL(file);
            }
        });
    });

    document.querySelectorAll('input[data-screenshot-input]').forEach((input) => {
        input.addEventListener('change', () => {
            if (!input.files || !input.files.length) return;
            const procId = input.getAttribute('data-proc-id');
            const caseId = input.getAttribute('data-case-id');
            const file = input.files[0];
            const reader = new FileReader();
            reader.onload = (evt) => {
                uploadScreenshotBase64(procId, caseId, evt.target.result, file.name);
            };
            reader.readAsDataURL(file);
        });
    });

    // Zwischenablage-Paste (Strg+V) für fokussierte Testfall-Zeile
    window.addEventListener('paste', (e) => {
        let activeCaseRow = document.activeElement ? document.activeElement.closest('.test-case-row') : null;
        if (!activeCaseRow) {
            const rows = document.querySelectorAll('.test-case-row');
            if (rows.length === 1) {
                activeCaseRow = rows[0];
            }
        }
        if (!activeCaseRow) return;

        const caseId = activeCaseRow.getAttribute('data-case-id');
        const procId = activeCaseRow.getAttribute('data-proc-id');
        if (!caseId || !procId) return;

        const clipboard = e.clipboardData || (e.originalEvent && e.originalEvent.clipboardData);
        if (!clipboard || !clipboard.items) return;

        for (let i = 0; i < clipboard.items.length; i++) {
            if (clipboard.items[i].type.indexOf('image') === 0) {
                const blob = clipboard.items[i].getAsFile();
                const reader = new FileReader();
                reader.onload = (evt) => {
                    uploadScreenshotBase64(procId, caseId, evt.target.result);
                };
                reader.readAsDataURL(blob);
                e.preventDefault();
                break;
            }
        }
    });
}

export function initProcurement() {
    initAutoSubmitFilters();
    initWizardForm();
    initDossierInteractions();
    initDossierSidebar();
    initTestMatrix();
}
