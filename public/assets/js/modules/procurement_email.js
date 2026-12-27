/**
 * ES6-Frontend-Modul für bidirektionale E-Mail-Kommunikation in Beschaffungsakten (F-072).
 * Steuert Empfänger-Schnellauswahl sowie 1-Klick Antworten (Reply) und Weiterleiten (Forward)
 * inkl. Zitat-Formatierung, Betreff-Tag-Erhalt ([APP#...]) und RFC-5322-Threading-Referenz.
 */
import { t } from './i18n.js';

export function initProcurementEmail() {
    const root = document.getElementById('procurement-emails');
    const form = document.getElementById('procurement-email-form');
    if (!root || !form) {
        return;
    }

    const requestNumber = form.dataset.requestNumber || '';
    const defaultSubject = form.dataset.defaultSubject || '';

    const toEmailInput = form.querySelector('#proc_email_to');
    const toNameInput = form.querySelector('#proc_email_to_name');
    const ccInput = form.querySelector('#proc_email_cc');
    const subjectInput = form.querySelector('#proc_email_subject');
    const bodyInput = form.querySelector('#proc_email_body');
    const gateSelect = form.querySelector('#proc_email_gate');
    const recipientTypeInput = form.querySelector('#proc_email_recipient_type');
    const replyToIdInput = form.querySelector('#proc_email_reply_to_id');
    const actionTypeInput = form.querySelector('#proc_email_action_type');

    const banner = document.getElementById('proc-email-action-banner');
    const bannerText = document.getElementById('proc-email-action-banner-text');
    const resetBtn = document.getElementById('proc-email-reset-action');
    const presetButtons = Array.from(form.querySelectorAll('[data-proc-email-preset]'));

    const updateActivePreset = (presetKey) => {
        presetButtons.forEach((btn) => {
            btn.classList.toggle('is-active', btn.dataset.procEmailPreset === presetKey);
        });
    };

    const buildTaggedSubject = (prefix, rawSubject) => {
        const tag = requestNumber ? `[${requestNumber}]` : '';
        let clean = (rawSubject || '').trim();
        if (tag && clean.toUpperCase().includes(tag.toUpperCase())) {
            const escapedTag = tag.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            clean = clean.replace(new RegExp(escapedTag, 'gi'), '').trim();
        }
        clean = clean.replace(/^(Re|Aw|WG|Fwd)\s*:\s*/i, '').trim();
        const combined = clean !== '' ? `${prefix}: ${clean}` : prefix;
        return tag ? `${tag} ${combined}` : combined;
    };

    const quoteBody = (text) => {
        const lines = (text || '').replace(/\r\n/g, '\n').split('\n');
        return lines.map((line) => `> ${line}`).join('\n');
    };

    const resetActionContext = () => {
        if (replyToIdInput) replyToIdInput.value = '';
        if (actionTypeInput) actionTypeInput.value = 'compose';
        if (banner) banner.classList.add('is-hidden');
        if (subjectInput && defaultSubject) subjectInput.value = defaultSubject;
    };

    presetButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const preset = btn.dataset.procEmailPreset || 'external';
            const email = btn.dataset.email || '';
            const name = btn.dataset.name || '';
            const recType = btn.dataset.recipientType || 'third_party';

            if (recipientTypeInput) recipientTypeInput.value = recType;
            if (toEmailInput) toEmailInput.value = email;
            if (toNameInput) toNameInput.value = name;
            updateActivePreset(preset);

            if (preset === 'external' && toEmailInput) {
                toEmailInput.focus();
            }
        });
    });

    if (resetBtn) {
        resetBtn.addEventListener('click', () => {
            resetActionContext();
            if (bodyInput) bodyInput.value = '';
        });
    }

    root.addEventListener('click', (event) => {
        const replyBtn = event.target.closest('[data-proc-email-reply]');
        const forwardBtn = event.target.closest('[data-proc-email-forward]');
        const trigger = replyBtn || forwardBtn;
        if (!trigger) {
            return;
        }

        const card = trigger.closest('.proc-email-item');
        if (!card) {
            return;
        }

        const emailId = card.dataset.emailId || '';
        const direction = card.dataset.direction || 'inbound';
        const fromEmail = card.dataset.fromEmail || '';
        const fromName = card.dataset.fromName || '';
        const toEmail = card.dataset.toEmail || '';
        const toName = card.dataset.toName || '';
        const subject = card.dataset.subject || '';
        const createdAt = card.dataset.createdAt || '';
        const gateId = card.dataset.gateId || '';
        const recipientType = card.dataset.recipientType || 'third_party';
        const bodyEl = card.querySelector('.proc-email-raw-body');
        const originalBody = bodyEl ? bodyEl.textContent || '' : '';

        if (replyToIdInput) replyToIdInput.value = emailId;
        if (gateSelect && gateId !== '') {
            gateSelect.value = gateId;
        }

        if (replyBtn) {
            const targetEmail = direction === 'inbound' ? fromEmail : toEmail;
            const targetName = direction === 'inbound' ? fromName : toName;
            const senderDisplay = fromName ? `${fromName} <${fromEmail}>` : fromEmail;

            if (actionTypeInput) actionTypeInput.value = 'reply';
            if (recipientTypeInput) recipientTypeInput.value = recipientType;
            if (toEmailInput) toEmailInput.value = targetEmail;
            if (toNameInput) toNameInput.value = targetName;
            if (subjectInput) subjectInput.value = buildTaggedSubject(t('procurement_email.prefix_reply', {}, 'Re'), subject);
            if (bodyInput) {
                const header = t(
                    'procurement_email.quote_header',
                    { date: createdAt, sender: senderDisplay },
                    `Am ${createdAt} schrieb ${senderDisplay}:`
                );
                bodyInput.value = `\n\n${header}\n${quoteBody(originalBody)}`;
            }
            if (banner && bannerText) {
                bannerText.textContent = t(
                    'procurement_email.reply_banner',
                    { sender: fromEmail, date: createdAt },
                    `Antwort auf E-Mail von ${fromEmail} (${createdAt})`
                );
                banner.classList.remove('is-hidden');
            }
            updateActivePreset(recipientType === 'requester' ? 'requester' : 'external');
            form.scrollIntoView({ behavior: 'smooth', block: 'center' });
            if (bodyInput) {
                bodyInput.focus();
                bodyInput.setSelectionRange(0, 0);
            }
        } else if (forwardBtn) {
            const senderDisplay = fromName ? `${fromName} <${fromEmail}>` : fromEmail;
            const recipientDisplay = toName ? `${toName} <${toEmail}>` : toEmail;

            if (actionTypeInput) actionTypeInput.value = 'forward';
            if (recipientTypeInput) recipientTypeInput.value = 'third_party';
            if (toEmailInput) toEmailInput.value = '';
            if (toNameInput) toNameInput.value = '';
            if (ccInput) ccInput.value = '';
            if (subjectInput) subjectInput.value = buildTaggedSubject(t('procurement_email.prefix_forward', {}, 'WG'), subject);
            if (bodyInput) {
                const fwdHeader = [
                    t('procurement_email.forward_header', {}, '--- Weitergeleitete Nachricht ---'),
                    t('procurement_email.forward_from', { sender: senderDisplay }, `Von: ${senderDisplay}`),
                    t('procurement_email.forward_date', { date: createdAt }, `Datum: ${createdAt}`),
                    t('procurement_email.forward_subject', { subject }, `Betreff: ${subject}`),
                    t('procurement_email.forward_to', { recipient: recipientDisplay }, `An: ${recipientDisplay}`),
                    '',
                    originalBody
                ].join('\n');
                bodyInput.value = `\n\n${fwdHeader}`;
            }
            if (banner && bannerText) {
                bannerText.textContent = t(
                    'procurement_email.forward_banner',
                    { sender: fromEmail, date: createdAt },
                    `Weiterleitung der E-Mail von ${fromEmail} (${createdAt}) – bitte Zieladresse eingeben`
                );
                banner.classList.remove('is-hidden');
            }
            updateActivePreset('external');
            form.scrollIntoView({ behavior: 'smooth', block: 'center' });
            if (toEmailInput) {
                toEmailInput.focus();
            }
        }
    });
}
