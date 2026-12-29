import { apiRequest } from './api.js';

/**
 * Agent Collision Detection & Optimistic-Locking-Monitor (Meilenstein 2).
 * Sendet asynchrone Fetch-Heartbeats an /api/tickets/{id}/heartbeat und warnt Bearbeiter
 * in Echtzeit, wenn Kollegen dasselbe Ticket betrachten oder gerade eine Antwort verfassen.
 */
export function initCollisionDetection() {
    const root = document.getElementById('ticket-collaboration-root');
    if (!root) {
        return;
    }

    const ticketId = parseInt(root.dataset.ticketId || '0', 10);
    const clientVersion = parseInt(root.dataset.ticketVersion || '1', 10);
    if (!ticketId) {
        return;
    }

    // Dynamische Pflichtfeld-Markierung für das State-Machine-Formular (auch ohne Heartbeat nutzbar)
    const statusSelect = document.getElementById('next-status');
    const resolutionInput = document.getElementById('resolution_summary');
    const commentInput = document.getElementById('status_comment');

    function syncStateMachineRequiredFields() {
        if (!statusSelect) {
            return;
        }
        const selectedOption = statusSelect.options[statusSelect.selectedIndex];
        if (!selectedOption) {
            return;
        }

        const requiresResolution = selectedOption.dataset.requiresResolution === '1';
        const requiresComment = selectedOption.dataset.requiresComment === '1';

        if (resolutionInput) {
            resolutionInput.required = requiresResolution;
        }
        if (commentInput) {
            commentInput.required = requiresComment;
        }
    }

    if (statusSelect) {
        statusSelect.addEventListener('change', syncStateMachineRequiredFields);
        syncStateMachineRequiredFields();
    }

    // Heartbeat nur für Bearbeiter mit ticket.work senden (vermeidet 403-Fehler für Melder/Genehmiger/Revisoren)
    if (root.dataset.collisionEnabled === '0') {
        return;
    }

    const liveAlertsWrap = document.getElementById('ticket-live-alerts');
    const collisionBanner = document.getElementById('collision-banner');
    const collisionText = document.getElementById('collision-banner-text');
    const outdatedBanner = document.getElementById('outdated-banner');

    function syncLiveAlertsVisibility() {
        if (!liveAlertsWrap) {
            return;
        }
        const hasCollision = collisionBanner && collisionBanner.style.display !== 'none';
        const hasOutdated = outdatedBanner && outdatedBanner.style.display !== 'none';
        liveAlertsWrap.classList.toggle('has-active-alert', Boolean(hasCollision || hasOutdated));
    }

    const HEARTBEAT_INTERVAL_MS = 20000;
    let currentMode = 'viewing';
    let typingTimeoutId = null;
    let inFlight = false;

    async function sendHeartbeat() {
        if (document.hidden || inFlight) {
            return;
        }
        inFlight = true;
        try {
            const data = await apiRequest(`/api/tickets/${ticketId}/heartbeat`, {
                method: 'POST',
                body: {
                    mode: currentMode,
                    version: clientVersion,
                },
            });

            if (collisionBanner && collisionText) {
                const collaborators = Array.isArray(data.active_collaborators) ? data.active_collaborators : [];
                if (collaborators.length > 0) {
                    const summary = collaborators
                        .map((c) => `${c.full_name} (${c.role_label}) ${c.mode_label}`)
                        .join(' • ');
                    collisionText.textContent = ' ' + summary;
                    collisionBanner.style.display = 'flex';
                } else {
                    collisionBanner.style.display = 'none';
                    collisionText.textContent = '';
                }
            }

            if (outdatedBanner) {
                outdatedBanner.style.display = data.is_outdated ? 'flex' : 'none';
            }

            syncLiveAlertsVisibility();
        } catch (err) {
            // Stille Behandlung bei kurzzeitigen Netzwerkunterbrechungen
            console.warn('Collision-Heartbeat fehlgeschlagen:', err.message);
        } finally {
            inFlight = false;
        }
    }

    // Ersten Heartbeat sofort beim Öffnen des Tickets senden, danach alle 20 Sekunden (pausiert in Hintergrund-Tabs, F-123)
    if (!document.hidden) {
        sendHeartbeat();
    }
    const intervalId = window.setInterval(() => {
        if (!document.hidden) {
            sendHeartbeat();
        }
    }, HEARTBEAT_INTERVAL_MS);

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            sendHeartbeat();
        }
    });

    // Bei Eingaben in Antwort- oder Statusformularen sofort in den Modus 'typing' wechseln
    const watchedInputs = root.querySelectorAll('[data-collision-watch="true"] textarea, [data-collision-watch="true"] select');
    watchedInputs.forEach((el) => {
        el.addEventListener('input', () => {
            const wasViewing = currentMode === 'viewing';
            currentMode = 'typing';

            if (typingTimeoutId) {
                window.clearTimeout(typingTimeoutId);
            }
            typingTimeoutId = window.setTimeout(() => {
                currentMode = 'viewing';
            }, 15000);

            if (wasViewing) {
                sendHeartbeat();
            }
        });
    });

    window.addEventListener('beforeunload', () => {
        window.clearInterval(intervalId);
    });
}
