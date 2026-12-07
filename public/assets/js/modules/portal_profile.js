/**
 * ServiceAnker – Portal-, Profil- & CSAT-Interaktionen (ohne Inline-JS).
 */
import { t } from './i18n.js';

const URGENT_KEYS = [
    'ticket.assigned',
    'sla.warning',
    'sla.breached',
    'approval.requested',
    'major_incident.broadcast',
    'procurement.gate_assigned',
    'procurement.clarification_requested'
];

const MY_WORK_KEYS = [
    'ticket.assigned',
    'ticket.commented',
    'ticket.created',
    'ticket.status_changed',
    'sla.warning',
    'sla.breached',
    'approval.requested',
    'approval.decided',
    'major_incident.broadcast',
    'procurement.gate_assigned',
    'procurement.clarification_requested',
    'procurement.clarification_answered',
    'procurement.completed',
    'procurement.rejected'
];

const CSAT_FALLBACK_DESCRIPTIONS = {
    1: 'Sehr unzufrieden',
    2: 'Unzufrieden',
    3: 'Neutral / Zufriedenstellend',
    4: 'Zufrieden',
    5: 'Sehr zufrieden'
};

export function initProfileNotifications() {
    const form = document.getElementById('notificationsForm');
    if (!form) {
        return;
    }

    const presetInput = document.getElementById('selectedPresetInput');
    const checkboxes = form.querySelectorAll('input[type="checkbox"][data-event-key]:not([disabled])');

    document.querySelectorAll('[data-notification-preset]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const presetName = btn.getAttribute('data-notification-preset') || '';
            if (presetInput) {
                presetInput.value = presetName;
            }

            checkboxes.forEach((cb) => {
                const key = cb.getAttribute('data-event-key');
                if (!key) {
                    return;
                }
                if (presetName === 'all') {
                    cb.checked = true;
                } else if (presetName === 'none') {
                    cb.checked = false;
                } else if (presetName === 'urgent_only') {
                    cb.checked = URGENT_KEYS.includes(key);
                } else if (presetName === 'my_work') {
                    cb.checked = MY_WORK_KEYS.includes(key);
                }
            });
        });
    });

    checkboxes.forEach((cb) => {
        cb.addEventListener('change', () => {
            if (presetInput) {
                presetInput.value = 'custom';
            }
        });
    });
}

export function initCsatFeedback() {
    const form = document.getElementById('csat-form');
    const ratingInput = document.getElementById('rating-input');
    const ratingLabel = document.getElementById('rating-label');
    if (!form || !ratingInput || !ratingLabel) {
        return;
    }

    const starBtns = form.querySelectorAll('.star-btn');

    const updateStars = (val) => {
        starBtns.forEach((btn) => {
            const btnVal = parseInt(btn.getAttribute('data-value') || '0', 10);
            btn.classList.toggle('is-active', btnVal <= val);
        });

        if (CSAT_FALLBACK_DESCRIPTIONS[val]) {
            ratingLabel.textContent = t(`csat.rating_${val}`, {}, CSAT_FALLBACK_DESCRIPTIONS[val]);
            ratingLabel.classList.remove('text-muted');
        } else {
            ratingLabel.textContent = t('csat.click_stars', {}, 'Bitte Sterne anklicken');
            ratingLabel.classList.add('text-muted');
        }
    };

    starBtns.forEach((btn) => {
        btn.addEventListener('mouseenter', () => {
            const hoverVal = parseInt(btn.getAttribute('data-value') || '0', 10);
            updateStars(hoverVal);
        });

        btn.addEventListener('mouseleave', () => {
            const currentVal = parseInt(ratingInput.value || '0', 10) || 0;
            updateStars(currentVal);
        });

        btn.addEventListener('click', () => {
            const val = parseInt(btn.getAttribute('data-value') || '0', 10);
            ratingInput.value = String(val);
            updateStars(val);
        });
    });

    form.addEventListener('submit', (event) => {
        const val = parseInt(ratingInput.value || '0', 10);
        if (!val || val < 1 || val > 5) {
            event.preventDefault();
            window.ServiceAnker?.toast?.warning(t('csat.select_before_submit', {}, 'Bitte wähle vor dem Absenden eine Bewertung von 1 bis 5 Sternen aus.'));
        }
    });

    const initialVal = parseInt(ratingInput.value || '0', 10) || 0;
    if (initialVal > 0) {
        updateStars(initialVal);
    }
}
