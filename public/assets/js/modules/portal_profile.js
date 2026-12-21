/**
 * ServiceAnker – Portal-, Profil- & CSAT-Interaktionen (ohne Inline-JS).
 */
import { t } from './i18n.js';

const URGENT_KEYS = [
    'ticket.assigned',
    'ticket.collaborator_added',
    'sla.warning',
    'sla.breached',
    'approval.requested',
    'major_incident.broadcast',
    'procurement.gate_assigned',
    'procurement.clarification_requested',
    'vulnerability.critical_detected',
    'vulnerability.sla_breached',
    'vulnerability.exception_requested'
];

const MY_WORK_KEYS = [
    'ticket.assigned',
    'ticket.commented',
    'ticket.created',
    'ticket.status_changed',
    'ticket.collaborator_added',
    'ticket.collaborator_completed',
    'sla.warning',
    'sla.breached',
    'approval.requested',
    'approval.decided',
    'major_incident.broadcast',
    'procurement.gate_assigned',
    'procurement.clarification_requested',
    'procurement.clarification_answered',
    'procurement.completed',
    'procurement.rejected',
    'procurement.email_received',
    'vulnerability.critical_detected',
    'vulnerability.sla_warning',
    'vulnerability.sla_breached',
    'vulnerability.exception_requested',
    'vulnerability.exception_decided',
    'vulnerability.exception_expiring',
    'vulnerability.regression_reopened'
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
    const ratingLabel = document.getElementById('rating-label');
    if (!form || !ratingLabel) {
        return;
    }

    const radios = Array.from(form.querySelectorAll('input[type="radio"][name="rating"]'));
    const starLabels = Array.from(form.querySelectorAll('.star-btn[data-value]'));
    const legacyInput = document.getElementById('rating-input');

    const getSelectedVal = () => {
        const checked = radios.find((r) => r.checked);
        if (checked) {
            return parseInt(checked.value || '0', 10) || 0;
        }
        return legacyInput ? (parseInt(legacyInput.value || '0', 10) || 0) : 0;
    };

    const updateStars = (val) => {
        starLabels.forEach((lbl) => {
            const btnVal = parseInt(lbl.getAttribute('data-value') || '0', 10);
            lbl.classList.toggle('is-active', btnVal <= val);
        });

        if (CSAT_FALLBACK_DESCRIPTIONS[val]) {
            ratingLabel.textContent = t(`csat.rating_${val}`, {}, CSAT_FALLBACK_DESCRIPTIONS[val]);
            ratingLabel.classList.remove('text-muted');
        } else {
            ratingLabel.textContent = t('csat.click_stars', {}, 'Bitte Sterne anklicken');
            ratingLabel.classList.add('text-muted');
        }
    };

    starLabels.forEach((lbl) => {
        lbl.addEventListener('mouseenter', () => {
            const hoverVal = parseInt(lbl.getAttribute('data-value') || '0', 10);
            updateStars(hoverVal);
        });

        lbl.addEventListener('mouseleave', () => {
            updateStars(getSelectedVal());
        });

        lbl.addEventListener('click', () => {
            const val = parseInt(lbl.getAttribute('data-value') || '0', 10);
            if (legacyInput) {
                legacyInput.value = String(val);
            }
            updateStars(val);
        });
    });

    radios.forEach((radio) => {
        radio.addEventListener('change', () => {
            updateStars(getSelectedVal());
        });
    });

    form.addEventListener('submit', (event) => {
        const val = getSelectedVal();
        if (!val || val < 1 || val > 5) {
            event.preventDefault();
            window.ServiceAnker?.toast?.warning(t('csat.select_before_submit', {}, 'Bitte wähle vor dem Absenden eine Bewertung von 1 bis 5 Sternen aus.'));
        }
    });

    const initialVal = getSelectedVal();
    if (initialVal > 0) {
        updateStars(initialVal);
    }
}
