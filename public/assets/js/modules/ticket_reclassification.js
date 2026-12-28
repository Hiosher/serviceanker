/**
 * ServiceAnker – Ticket-Umklassifizierung & geführter Eskalations-Einstieg (F-117)
 *
 * Deklarative Steuerung für:
 * - Live-Prioritätsvorschau (Impact x Urgency -> P1..P4) im Umklassifizierungs-Drawer (SC-Leads/Admins)
 * - Dynamischer Hinweis bei Auswahl einer fristfreien Katalogvorlage (INC -> SRQ)
 * - Auf-/Zuklappen der kombinierten Eskalationsformulare in der Seitenleisten-Karte
 */

import { t } from './i18n.js';

const PRIORITY_MATRIX = {
    critical: { critical: 'p1', high: 'p1', medium: 'p2', low: 'p3' },
    high:     { critical: 'p1', high: 'p2', medium: 'p2', low: 'p3' },
    medium:   { critical: 'p2', high: 'p2', medium: 'p3', low: 'p4' },
    low:      { critical: 'p3', high: 'p3', medium: 'p4', low: 'p4' },
};

const PRIORITY_BADGE_CLASSES = [
    'badge-priority-p1',
    'badge-priority-p2',
    'badge-priority-p3',
    'badge-priority-p4',
];

function initPriorityPreview(drawer) {
    const impactSel = drawer.querySelector('[data-reclassify-impact="true"]');
    const urgencySel = drawer.querySelector('[data-reclassify-urgency="true"]');
    const previewBadge = document.getElementById('reclassify-priority-preview');

    if (!(impactSel instanceof HTMLSelectElement) || !(urgencySel instanceof HTMLSelectElement) || !previewBadge) {
        return;
    }

    const updatePreview = () => {
        const imp = impactSel.value || 'medium';
        const urg = urgencySel.value || 'medium';
        const prioKey = (PRIORITY_MATRIX[imp] && PRIORITY_MATRIX[imp][urg]) || 'p3';

        PRIORITY_BADGE_CLASSES.forEach((cls) => previewBadge.classList.remove(cls));
        previewBadge.classList.add(`badge-priority-${prioKey}`);
        previewBadge.textContent = t(`tickets.reclassify_priority_${prioKey}`, {}, prioKey.toUpperCase());
    };

    impactSel.addEventListener('change', updatePreview);
    urgencySel.addEventListener('change', updatePreview);
}

function initCatalogSlaHint(drawer) {
    const catalogSel = drawer.querySelector('[data-reclassify-catalog-select="true"]');
    const hintEl = document.getElementById('reclassify-catalog-sla-hint');
    if (!(catalogSel instanceof HTMLSelectElement) || !hintEl) {
        return;
    }

    const updateHint = () => {
        const selected = catalogSel.options[catalogSel.selectedIndex];
        const isExempt = Boolean(selected && selected.dataset.slaExempt === '1');
        hintEl.classList.toggle('is-hidden', !isExempt);
    };

    catalogSel.addEventListener('change', updateHint);
    updateHint();
}

function initGuidedEscalationToggles() {
    const triggers = document.querySelectorAll('[data-reclassify-toggle-target]');
    if (triggers.length === 0) {
        return;
    }

    const formIds = Array.from(triggers)
        .map((btn) => btn.getAttribute('data-reclassify-toggle-target'))
        .filter((id) => Boolean(id));

    triggers.forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-reclassify-toggle-target');
            if (!targetId) return;
            const targetForm = document.getElementById(targetId);
            if (!targetForm) return;

            const willOpen = targetForm.classList.contains('is-hidden');

            formIds.forEach((otherId) => {
                const otherForm = document.getElementById(otherId);
                if (otherForm && otherId !== targetId) {
                    otherForm.classList.add('is-hidden');
                }
            });

            targetForm.classList.toggle('is-hidden', !willOpen);
            btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');

            if (willOpen) {
                const firstField = targetForm.querySelector('.searchable-select-control, input:not([type="hidden"]), textarea, select:not([data-searchable-initialized])');
                if (firstField instanceof HTMLElement) {
                    firstField.focus();
                }
            }
        });
    });
}

export function initTicketReclassification() {
    const drawer = document.getElementById('drawer-panel-reclassify');
    if (drawer) {
        initPriorityPreview(drawer);
        initCatalogSlaHint(drawer);
    }

    initGuidedEscalationToggles();
}
