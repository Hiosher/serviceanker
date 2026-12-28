/**
 * ServiceAnker – KI-Assistenten für ITSM-Workflows (F-028)
 * Leitplanke 1: Human-in-the-Loop – Textentwürfe & Empfehlungen bedürfen immer menschlicher Bestätigung.
 * Leitplanke 3: Graceful Degradation – Resiliente Fehlerbehandlung ohne Systemblockaden.
 * Leitplanke 5: Revisionssicherheit – Kennzeichnung KI-unterstützter Aktionen.
 */

import { getLocale, t } from './modules/i18n.js';

const AI_SPINNER_SVG = '<svg class="icon icon-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>';

function formatAiTimestamp(isoDate) {
    const date = new Date(isoDate);
    if (Number.isNaN(date.getTime())) {
        return String(isoDate);
    }
    const locale = getLocale();
    return locale === 'de' ? date.toLocaleString('de-DE') : date.toLocaleString('sv-SE');
}

function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    if (meta) return meta.getAttribute('content');
    const input = document.querySelector('input[name="_csrf_token"]');
    return input ? input.value : '';
}

/**
 * Extrahiert eine verständliche Fehlermeldung aus dem standardisierten API-Error-Envelope (Architekturregel 4).
 */
function extractErrorMessage(result, fallback) {
    if (!result) return fallback;
    if (typeof result.error === 'string' && result.error.trim() !== '') {
        return result.error;
    }
    if (result.error && typeof result.error === 'object') {
        if (typeof result.error.message === 'string' && result.error.message.trim() !== '') {
            return result.error.message;
        }
        return JSON.stringify(result.error);
    }
    if (typeof result.message === 'string' && result.message.trim() !== '') {
        return result.message;
    }
    return fallback;
}

/**
 * 1. E-Mail-Antwortvorschlag generieren (AiTask::TICKET_REPLY)
 */
async function runAiReplySuggestion(ticketId) {
    const btn = document.getElementById('btn-ai-suggest-reply');
    const banner = document.getElementById('ai-reply-banner');
    const textarea = document.getElementById('email-body');
    const presetSelect = document.getElementById('ai-reply-preset');
    const aiAssistedInput = document.getElementById('email-ai-assisted');

    if (!btn || !textarea) return;

    const originalHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = `${AI_SPINNER_SVG} ${escapeHtml(t('ai.generating', {}, 'Generiere...'))}`;

    const preset = presetSelect ? presetSelect.value : 'solution';

    try {
        const response = await fetch(`/api/tickets/${ticketId}/ai/suggest-reply`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': getCsrfToken()
            },
            body: JSON.stringify({
                intent_preset: preset
            })
        });

        const result = await response.json().catch(() => null);

        if (!response.ok || !result || !result.success) {
            throw new Error(extractErrorMessage(result, t('ai.reply_failed', {}, 'Antwortvorschlag konnte nicht generiert werden.')));
        }

        const data = result.data || {};
        const draft = data.suggestedText || '';

        // Falls bereits Text (z.B. Zitate) vorhanden ist, den Entwurf davor einsetzen
        if (textarea.value.trim() !== '') {
            textarea.value = draft + "\n\n" + textarea.value;
        } else {
            textarea.value = draft;
        }

        if (aiAssistedInput) {
            aiAssistedInput.value = '1';
        }

        if (banner) {
            banner.style.display = 'block';
        }

        textarea.focus();
        textarea.setSelectionRange(0, 0);
    } catch (err) {
        if (window.ServiceAnker?.toast?.error) {
            window.ServiceAnker.toast.error(t('ai.reply_toast_prefix', { message: err.message }, `KI-Assistenz: ${err.message}`));
        } else {
            console.error('KI-Assistenz:', err);
        }
    } finally {
        btn.disabled = false;
        btn.innerHTML = originalHtml;
    }
}

/**
 * 2. 3-Punkte-Ticketzusammenfassung (AiTask::TICKET_SUMMARY)
 */
async function runAiSummarize(ticketId, forceRefresh = false) {
    const btn = document.getElementById('btn-ai-summarize');
    const content = document.getElementById('ai-summary-content');
    const textBox = document.getElementById('ai-summary-text');
    const timeBox = document.getElementById('ai-summary-time');
    const badgeContainer = document.getElementById('ai-summary-badge-container');

    if (!btn || !textBox) return false;

    const originalHtml = btn.innerHTML;
    let succeeded = false;
    btn.disabled = true;
    btn.innerHTML = `${AI_SPINNER_SVG} ${escapeHtml(t('ai.loading', {}, 'Lädt...'))}`;

    try {
        const response = await fetch(`/api/tickets/${ticketId}/ai/summarize`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': getCsrfToken()
            },
            body: JSON.stringify({
                force_refresh: forceRefresh ? 1 : 0
            })
        });

        const result = await response.json().catch(() => null);

        if (!response.ok || !result || !result.success) {
            throw new Error(extractErrorMessage(result, t('ai.summary_failed', {}, 'Zusammenfassung konnte nicht erstellt werden.')));
        }

        const data = result.data || {};
        textBox.innerText = data.summary || t('ai.summary_empty', {}, 'Keine Zusammenfassung verfügbar.');

        if (timeBox && data.generatedAt) {
            const formattedDt = formatAiTimestamp(data.generatedAt);
            timeBox.innerText = t('ai.summary_as_of', { datetime: formattedDt, model: data.modelUsed || '' }, `Stand: ${formattedDt} (${data.modelUsed})`);
        }

        if (badgeContainer) {
            if (data.isCached) {
                badgeContainer.innerHTML = `<span class="badge badge-info" style="font-size:0.75rem;">${escapeHtml(t('ai.badge_cached', {}, 'Gecacht'))}</span>`;
                if (data.isOutdated) {
                    badgeContainer.innerHTML += ` <span class="badge badge-warning" style="font-size:0.75rem;" title="${escapeHtml(t('ai.badge_stale_title', {}, 'Neue Aktivitäten vorhanden'))}">${escapeHtml(t('ai.badge_stale', {}, 'Veraltet'))}</span>`;
                }
            } else {
                badgeContainer.innerHTML = `<span class="badge badge-success" style="font-size:0.75rem;">${escapeHtml(t('ai.badge_fresh', {}, 'Neu generiert'))}</span>`;
            }
        }

        if (content) {
            content.style.display = 'block';
        }
        succeeded = true;
    } catch (err) {
        if (window.ServiceAnker?.toast?.error) {
            window.ServiceAnker.toast.error(t('ai.summary_toast_prefix', { message: err.message }, `KI-Zusammenfassung: ${err.message}`));
        } else {
            console.error('KI-Zusammenfassung:', err);
        }
    } finally {
        btn.disabled = false;
        btn.innerHTML = originalHtml;
        if (succeeded) {
            const updatedBtnText = document.getElementById('btn-ai-summarize-text');
            if (updatedBtnText) {
                updatedBtnText.innerText = t('ai.btn_refresh', {}, 'Aktualisieren');
            }
        }
    }

    return succeeded;
}

/**
 * 3. Triage & Klassifikationsvorschlag (AiTask::TICKET_TRIAGE)
 */
async function runAiTriage(ticketId) {
    const btn = document.getElementById('btn-ai-triage');
    const resultBox = document.getElementById('ai-triage-result');
    const badgeLine = document.getElementById('ai-triage-badge-line');
    const reasoningBox = document.getElementById('ai-triage-reasoning');
    const applyBtn = document.getElementById('btn-apply-ai-triage');

    if (!btn || !resultBox) return;

    const originalHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = `${AI_SPINNER_SVG} ${escapeHtml(t('ai.checking', {}, 'Prüfe...'))}`;

    try {
        const response = await fetch(`/api/tickets/${ticketId}/ai/triage`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': getCsrfToken()
            }
        });

        const result = await response.json().catch(() => null);

        if (!response.ok || !result || !result.success) {
            throw new Error(extractErrorMessage(result, t('ai.triage_failed', {}, 'Triage-Empfehlung nicht verfügbar.')));
        }

        const data = result.data || {};

        if (badgeLine) {
            let html = '';
            if (data.ticketTypeLabel) {
                html += `<span class="badge badge-primary mr-xs">${escapeHtml(data.ticketTypeLabel)}</span> `;
            }
            if (data.priorityLabel) {
                html += `<span class="badge badge-warning mr-xs">${escapeHtml(data.priorityLabel)}</span> `;
            }
            if (data.suggestedCategory) {
                html += `<span class="badge badge-neutral">${escapeHtml(data.suggestedCategory)}</span>`;
            }
            badgeLine.innerHTML = html;
        }

        if (reasoningBox) {
            reasoningBox.innerText = data.reasoning || t('ai.triage_default_reason', {}, 'Klassifikation anhand von Titel und Beschreibung.');
        }

        if (applyBtn) {
            applyBtn.setAttribute('data-type', data.ticketType || '');
            applyBtn.setAttribute('data-priority', data.priority || '');
            applyBtn.setAttribute('data-category', data.suggestedCategory || '');
            applyBtn.setAttribute('data-reasoning', data.reasoning || '');
        }

        resultBox.style.display = 'block';
    } catch (err) {
        if (window.ServiceAnker?.toast?.error) {
            window.ServiceAnker.toast.error(t('ai.triage_toast_prefix', { message: err.message }, `KI-Triage: ${err.message}`));
        } else {
            console.error('KI-Triage:', err);
        }
    } finally {
        btn.disabled = false;
        btn.innerHTML = originalHtml;
    }
}

/**
 * 4. Triage-Empfehlung auf Ticket anwenden (Human-in-the-Loop)
 */
async function applyAiTriage(ticketId, version) {
    const applyBtn = document.getElementById('btn-apply-ai-triage');
    if (!applyBtn) return;

    const type = applyBtn.getAttribute('data-type') || null;
    const priority = applyBtn.getAttribute('data-priority') || null;
    const category = applyBtn.getAttribute('data-category') || null;
    const reasoning = applyBtn.getAttribute('data-reasoning') || null;

    applyBtn.disabled = true;
    applyBtn.innerText = t('ai.saving', {}, 'Speichere...');

    try {
        const response = await fetch(`/api/tickets/${ticketId}/ai/apply-triage`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': getCsrfToken()
            },
            body: JSON.stringify({
                type: type,
                priority: priority,
                category: category,
                reasoning: reasoning,
                expected_version: version
            })
        });

        const result = await response.json().catch(() => null);

        if (!response.ok || !result || !result.success) {
            throw new Error(extractErrorMessage(result, t('ai.triage_apply_failed', {}, 'Klassifikation konnte nicht übernommen werden.')));
        }

        // Seite neu laden zur Aktualisierung von Badges, Fristen und Audit-Trail
        window.ServiceAnker?.preserveScroll?.();
        window.location.reload();
    } catch (err) {
        if (window.ServiceAnker?.toast?.error) {
            window.ServiceAnker.toast.error(t('ai.triage_apply_error', { message: err.message }, `Fehler beim Übernehmen: ${err.message}`));
        } else {
            console.error('Fehler beim Übernehmen:', err);
        }
        applyBtn.disabled = false;
        applyBtn.innerText = t('ai.btn_apply', {}, 'Übernehmen');
    }
}

/**
 * 5. Wissensartikel-Entwurf (AiTask::KB_DRAFT)
 */
async function runAiKbDraft(ticketId) {
    const btn = document.getElementById('btn-ai-kb-draft');
    const modal = document.getElementById('dialog-ai-kb-draft');
    const titleInput = document.getElementById('kb-draft-title');
    const catInput = document.getElementById('kb-draft-category');
    const contentTextarea = document.getElementById('kb-draft-content');

    if (!btn) return;

    const originalHtml = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = `${AI_SPINNER_SVG} ${escapeHtml(t('ai.drafting_article', {}, 'Entwerfe Artikel...'))}`;

    try {
        const response = await fetch(`/api/tickets/${ticketId}/ai/generate-kb-draft`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': getCsrfToken()
            }
        });

        const result = await response.json().catch(() => null);

        if (!response.ok || !result || !result.success) {
            throw new Error(extractErrorMessage(result, t('ai.kb_draft_failed', {}, 'Wissensartikel-Entwurf konnte nicht generiert werden.')));
        }

        const data = result.data || {};

        if (titleInput) titleInput.value = data.title || '';
        if (catInput) catInput.value = data.category || t('ai.kb_category_default', {}, 'Allgemein');
        if (contentTextarea) contentTextarea.value = data.markdownContent || '';

        if (modal) {
            modal.style.display = 'flex';
        }
    } catch (err) {
        if (window.ServiceAnker?.toast?.error) {
            window.ServiceAnker.toast.error(t('ai.kb_toast_prefix', { message: err.message }, `KI-Wissensmanagement: ${err.message}`));
        } else {
            console.error('KI-Wissensmanagement:', err);
        }
    } finally {
        btn.disabled = false;
        btn.innerHTML = originalHtml;
    }
}

function closeAiKbModal() {
    const modal = document.getElementById('dialog-ai-kb-draft');
    if (modal) modal.style.display = 'none';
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

export function initTicketAiAssistant() {
    const summarizeBtn = document.getElementById('btn-ai-summarize');
    if (summarizeBtn) {
        summarizeBtn.addEventListener('click', async () => {
            const ticketId = parseInt(summarizeBtn.dataset.ticketId || '0', 10);
            const forceRefresh = summarizeBtn.dataset.forceRefresh === '1';
            if (ticketId > 0) {
                const ok = await runAiSummarize(ticketId, forceRefresh);
                if (ok) {
                    summarizeBtn.dataset.forceRefresh = '1';
                }
            }
        });
    }

    const replyBtn = document.getElementById('btn-ai-suggest-reply');
    if (replyBtn) {
        replyBtn.addEventListener('click', () => {
            const ticketId = parseInt(replyBtn.dataset.ticketId || '0', 10);
            if (ticketId > 0) {
                runAiReplySuggestion(ticketId);
            }
        });
    }

    const triageBtn = document.getElementById('btn-ai-triage');
    if (triageBtn) {
        triageBtn.addEventListener('click', () => {
            const ticketId = parseInt(triageBtn.dataset.ticketId || '0', 10);
            if (ticketId > 0) {
                runAiTriage(ticketId);
            }
        });
    }

    const applyTriageBtn = document.getElementById('btn-apply-ai-triage');
    if (applyTriageBtn) {
        applyTriageBtn.addEventListener('click', () => {
            const ticketId = parseInt(applyTriageBtn.dataset.ticketId || '0', 10);
            const version = parseInt(applyTriageBtn.dataset.ticketVersion || '1', 10);
            if (ticketId > 0) {
                applyAiTriage(ticketId, version);
            }
        });
    }

    const kbDraftBtn = document.getElementById('btn-ai-kb-draft');
    if (kbDraftBtn) {
        kbDraftBtn.addEventListener('click', () => {
            const ticketId = parseInt(kbDraftBtn.dataset.ticketId || '0', 10);
            if (ticketId > 0) {
                runAiKbDraft(ticketId);
            }
        });
    }

    document.querySelectorAll('[data-close-ai-kb-modal]').forEach((btn) => {
        btn.addEventListener('click', () => closeAiKbModal());
    });
}

