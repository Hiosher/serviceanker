<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Backed Enum für alle E-Mail-fähigen Benachrichtigungs-Ereignisse in ServiceAnker (F-038).
 */
enum NotificationEvent: string
{
    // Ticketing & ESM
    case TICKET_ASSIGNED        = 'ticket.assigned';
    case TICKET_COMMENTED       = 'ticket.commented';
    case TICKET_CREATED         = 'ticket.created';
    case TICKET_STATUS_CHANGED  = 'ticket.status_changed';
    case TICKET_TRANSFERRED     = 'ticket.transferred';

    // Fristen & SLAs
    case SLA_WARNING            = 'sla.warning';
    case SLA_BREACHED           = 'sla.breached';

    // Genehmigungen (Approvals)
    case APPROVAL_REQUESTED     = 'approval.requested';
    case APPROVAL_DECIDED       = 'approval.decided';

    // Change Management
    case CHANGE_CAB_REVIEW      = 'change.cab_review';
    case CHANGE_DECIDED         = 'change.decided';

    // Major Incident Management
    case MAJOR_INCIDENT_BROADCAST = 'major_incident.broadcast';

    // Verträge & Lizenzen
    case CONTRACT_CANCELLATION_WARNING = 'contract.cancellation_warning';

    // Anwendungsbeschaffung & Software-Onboarding (F-048)
    case PROCUREMENT_GATE_ASSIGNED            = 'procurement.gate_assigned';
    case PROCUREMENT_CLARIFICATION_REQUESTED  = 'procurement.clarification_requested';
    case PROCUREMENT_CLARIFICATION_ANSWERED   = 'procurement.clarification_answered';
    case PROCUREMENT_COMPLETED                = 'procurement.completed';
    case PROCUREMENT_REJECTED                 = 'procurement.rejected';
    case PROCUREMENT_EMAIL_RECEIVED           = 'procurement.email_received';

    // Pflicht-Systembenachrichtigungen (nicht deaktivierbar)
    case AUTH_PASSWORD_RESET    = 'auth.password_reset';

    public function label(): string
    {
        return match ($this) {
            self::TICKET_ASSIGNED        => 'Ticket-Zuweisung an mich',
            self::TICKET_COMMENTED       => 'Neue Melder-Rückmeldung / Kommentar',
            self::TICKET_CREATED         => 'Ticket-Eingangsbestätigung',
            self::TICKET_STATUS_CHANGED  => 'Ticket-Statusänderung',
            self::TICKET_TRANSFERRED     => 'Ticket-Übernahme ins Service-Center',
            self::SLA_WARNING            => 'SLA-Vorwarnstufe erreicht',
            self::SLA_BREACHED           => 'SLA-Bruch & Eskalation',
            self::APPROVAL_REQUESTED     => 'Offene Genehmigungsanfrage',
            self::APPROVAL_DECIDED       => 'Genehmigungsentscheidung erfolgt',
            self::CHANGE_CAB_REVIEW      => 'CAB-Begutachtung für Change',
            self::CHANGE_DECIDED         => 'Change genehmigt oder abgelehnt',
            self::MAJOR_INCIDENT_BROADCAST => 'Großstörungs-Alarm & Krisen-Updates',
            self::CONTRACT_CANCELLATION_WARNING => 'Vertragskündigungs-Fristenwarnung',
            self::PROCUREMENT_GATE_ASSIGNED => 'Prüf-Gate Zuweisung & Aufforderung',
            self::PROCUREMENT_CLARIFICATION_REQUESTED => 'Rückfrage zu Beschaffungsantrag',
            self::PROCUREMENT_CLARIFICATION_ANSWERED => 'Rückfrage beantwortet',
            self::PROCUREMENT_COMPLETED => 'Beschaffungsantrag vollständig genehmigt',
            self::PROCUREMENT_REJECTED => 'Beschaffungsantrag abgelehnt',
            self::PROCUREMENT_EMAIL_RECEIVED => 'Eingehende E-Mail-Antwort in Beschaffungsakte',
            self::AUTH_PASSWORD_RESET    => 'Kennwort-Zurücksetzung & Sicherheitslinks',
        };
    }

    public function categoryKey(): string
    {
        return match ($this) {
            self::TICKET_ASSIGNED,
            self::TICKET_COMMENTED,
            self::TICKET_CREATED,
            self::TICKET_STATUS_CHANGED,
            self::TICKET_TRANSFERRED     => 'ticketing',

            self::SLA_WARNING,
            self::SLA_BREACHED           => 'sla',

            self::APPROVAL_REQUESTED,
            self::APPROVAL_DECIDED       => 'approval',

            self::CHANGE_CAB_REVIEW,
            self::CHANGE_DECIDED         => 'change',

            self::MAJOR_INCIDENT_BROADCAST => 'major_incident',

            self::CONTRACT_CANCELLATION_WARNING => 'contract',

            self::PROCUREMENT_GATE_ASSIGNED,
            self::PROCUREMENT_CLARIFICATION_REQUESTED,
            self::PROCUREMENT_CLARIFICATION_ANSWERED,
            self::PROCUREMENT_COMPLETED,
            self::PROCUREMENT_REJECTED,
            self::PROCUREMENT_EMAIL_RECEIVED => 'procurement',

            self::AUTH_PASSWORD_RESET    => 'security',
        };
    }

    public function categoryLabel(): string
    {
        return match ($this->categoryKey()) {
            'ticketing'      => 'Ticketing & Service Desk',
            'sla'            => 'SLA-Überwachung & Fristen',
            'approval'       => 'Genehmigungen & Freigaben',
            'change'         => 'Change Management (CAB)',
            'major_incident' => 'Major Incident Management (MIM)',
            'contract'       => 'Verträge & Lizenzfristen',
            'procurement'    => 'Anwendungsbeschaffung & Onboarding',
            'security'       => 'Sicherheit & Authentifizierung',
            default          => 'Allgemein',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::TICKET_ASSIGNED        => 'Benachrichtigt den Bearbeiter, sobald ein Incident oder Request direkt zugewiesen wird.',
            self::TICKET_COMMENTED       => 'Benachrichtigt den zugewiesenen Bearbeiter, wenn der Melder eine neue Nachricht hinterlegt.',
            self::TICKET_CREATED         => 'Eingangsbestätigung mit Vorgangsnummer und Betreff an den Ticketersteller.',
            self::TICKET_STATUS_CHANGED  => 'Informiert den Melder über Statuswechsel (z. B. In Bearbeitung, Warten auf Kunde, Gelöst).',
            self::TICKET_TRANSFERRED     => 'Informiert das Ziel-Service-Center über ein übergebenes Ticket.',
            self::SLA_WARNING            => 'Warnt den Bearbeiter oder Teamlead vor drohendem SLA-Ablauf (z. B. bei 80% Zeitverbrauch).',
            self::SLA_BREACHED           => 'Eskalationsnachricht bei Überschreitung der garantierten Lösungszeit.',
            self::APPROVAL_REQUESTED     => 'Informiert Vorgesetzte oder Fachverantwortliche über anstehende Freigaben.',
            self::APPROVAL_DECIDED       => 'Informiert Melder und Bearbeiter über Genehmigung oder Ablehnung eines Antrags.',
            self::CHANGE_CAB_REVIEW      => 'Fordert Mitglieder des Change Advisory Boards zur formalen Begutachtung auf.',
            self::CHANGE_DECIDED         => 'Informiert Change-Owner und Teams über das Ergebnis der CAB-Entscheidung.',
            self::MAJOR_INCIDENT_BROADCAST => 'Eilt-Alarmierung bei Ausrufung einer Großstörung (P1) und Live-Statusberichte.',
            self::CONTRACT_CANCELLATION_WARNING => 'Erinnert Vertragsverantwortliche rechtzeitig vor Ablauf von Kündigungsfristen.',
            self::PROCUREMENT_GATE_ASSIGNED => 'Informiert Prüfer (Architektur, ISB, DSB, Betriebsrat, Einkauf), sobald ein Prüf-Gate aktiv wird.',
            self::PROCUREMENT_CLARIFICATION_REQUESTED => 'Benachrichtigt den Antragsteller, wenn ein Prüfer eine Rückfrage zu den Angaben oder Dokumenten stellt.',
            self::PROCUREMENT_CLARIFICATION_ANSWERED => 'Informiert den zuständigen Prüfer, sobald der Antragsteller die offene Rückfrage beantwortet hat.',
            self::PROCUREMENT_COMPLETED => 'Benachrichtigt Antragsteller, Prüfer und hinterlegte Verteiler über die Freigabe und Auflagen.',
            self::PROCUREMENT_REJECTED => 'Informiert den Antragsteller über die Ablehnung des Beschaffungsverfahrens inklusive Begründung.',
            self::PROCUREMENT_EMAIL_RECEIVED => 'Informiert den ursprünglichen Absender bzw. zuständige Fachprüfer, sobald eine E-Mail-Antwort (z. B. vom Hersteller) in der Beschaffungsakte eingeht.',
            self::AUTH_PASSWORD_RESET    => 'Transaktionale Sicherheitsnachricht bei Kennwort-Rücksetzungen (nicht abwählbar).',
        };
    }

    /**
     * Bestimmt, ob diese Benachrichtigung aus Sicherheitsgründen unumgehbar ist.
     */
    public function isMandatory(): bool
    {
        return $this === self::AUTH_PASSWORD_RESET;
    }

    /**
     * Ordnet modulgebundene Benachrichtigungs-Ereignisse ihrem Systemmodul zu (F-065).
     * Gibt `null` für modulübergreifende Ereignisse (Genehmigungen, Sicherheitsmails) zurück.
     */
    public function requiredModule(): ?SystemModule
    {
        return match ($this) {
            self::TICKET_ASSIGNED,
            self::TICKET_COMMENTED,
            self::TICKET_CREATED,
            self::TICKET_STATUS_CHANGED,
            self::TICKET_TRANSFERRED,
            self::SLA_WARNING,
            self::SLA_BREACHED                  => SystemModule::TICKETING,

            self::CHANGE_CAB_REVIEW,
            self::CHANGE_DECIDED                => SystemModule::CHANGE_MANAGEMENT,

            self::MAJOR_INCIDENT_BROADCAST      => SystemModule::MAJOR_INCIDENTS,

            self::CONTRACT_CANCELLATION_WARNING => SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT,

            self::PROCUREMENT_GATE_ASSIGNED,
            self::PROCUREMENT_CLARIFICATION_REQUESTED,
            self::PROCUREMENT_CLARIFICATION_ANSWERED,
            self::PROCUREMENT_COMPLETED,
            self::PROCUREMENT_REJECTED,
            self::PROCUREMENT_EMAIL_RECEIVED    => SystemModule::APP_PROCUREMENT,

            self::APPROVAL_REQUESTED,
            self::APPROVAL_DECIDED,
            self::AUTH_PASSWORD_RESET           => null,
        };
    }
}

