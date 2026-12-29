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
    case TICKET_STATUS_CHANGED         = 'ticket.status_changed';
    case TICKET_AUTO_CLOSE_WARNING     = 'ticket.auto_close_warning';
    case TICKET_AUTO_CLOSED            = 'ticket.auto_closed';
    case TICKET_FOLLOW_UP_DUE          = 'ticket.follow_up_due';
    case TICKET_TRANSFERRED            = 'ticket.transferred';
    case TICKET_RECLASSIFIED           = 'ticket.reclassified';
    case TICKET_COLLABORATOR_ADDED     = 'ticket.collaborator_added';
    case TICKET_COLLABORATOR_COMPLETED = 'ticket.collaborator_completed';
    case TICKET_CO_REQUESTER_ADDED     = 'ticket.co_requester_added';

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

    // Schwachstellenmanagement (F-081 bis F-084)
    case VULNERABILITY_CRITICAL_DETECTED      = 'vulnerability.critical_detected';
    case VULNERABILITY_SLA_WARNING            = 'vulnerability.sla_warning';
    case VULNERABILITY_SLA_BREACHED           = 'vulnerability.sla_breached';
    case VULNERABILITY_EXCEPTION_REQUESTED    = 'vulnerability.exception_requested';
    case VULNERABILITY_EXCEPTION_DECIDED      = 'vulnerability.exception_decided';
    case VULNERABILITY_EXCEPTION_EXPIRING     = 'vulnerability.exception_expiring';
    case VULNERABILITY_REGRESSION_REOPENED    = 'vulnerability.regression_reopened';

    // Pflicht-Systembenachrichtigungen (nicht deaktivierbar)
    case AUTH_PASSWORD_RESET    = 'auth.password_reset';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.notification_event.label.' . str_replace('.', '_', $this->value), [], $locale);
    }

    public function categoryKey(): string
    {
        return match ($this) {
            self::TICKET_ASSIGNED,
            self::TICKET_COMMENTED,
            self::TICKET_CREATED,
            self::TICKET_STATUS_CHANGED,
            self::TICKET_AUTO_CLOSE_WARNING,
            self::TICKET_AUTO_CLOSED,
            self::TICKET_FOLLOW_UP_DUE,
            self::TICKET_TRANSFERRED,
            self::TICKET_RECLASSIFIED,
            self::TICKET_COLLABORATOR_ADDED,
            self::TICKET_COLLABORATOR_COMPLETED,
            self::TICKET_CO_REQUESTER_ADDED => 'ticketing',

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

            self::VULNERABILITY_CRITICAL_DETECTED,
            self::VULNERABILITY_SLA_WARNING,
            self::VULNERABILITY_SLA_BREACHED,
            self::VULNERABILITY_EXCEPTION_REQUESTED,
            self::VULNERABILITY_EXCEPTION_DECIDED,
            self::VULNERABILITY_EXCEPTION_EXPIRING,
            self::VULNERABILITY_REGRESSION_REOPENED => 'vulnerability',

            self::AUTH_PASSWORD_RESET    => 'security',
        };
    }

    public function categoryLabel(?string $locale = null): string
    {
        $key = 'enums.notification_event.category_label.' . $this->categoryKey();
        $translated = \App\Core\Translator::trans($key, [], $locale);
        return $translated !== $key
            ? $translated
            : \App\Core\Translator::trans('enums.notification_event.category_label.default', [], $locale);
    }

    public function description(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.notification_event.description.' . str_replace('.', '_', $this->value), [], $locale);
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
            self::TICKET_AUTO_CLOSE_WARNING,
            self::TICKET_AUTO_CLOSED,
            self::TICKET_FOLLOW_UP_DUE,
            self::TICKET_TRANSFERRED,
            self::TICKET_RECLASSIFIED,
            self::TICKET_COLLABORATOR_ADDED,
            self::TICKET_COLLABORATOR_COMPLETED,
            self::TICKET_CO_REQUESTER_ADDED,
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

            self::VULNERABILITY_CRITICAL_DETECTED,
            self::VULNERABILITY_SLA_WARNING,
            self::VULNERABILITY_SLA_BREACHED,
            self::VULNERABILITY_EXCEPTION_REQUESTED,
            self::VULNERABILITY_EXCEPTION_DECIDED,
            self::VULNERABILITY_EXCEPTION_EXPIRING,
            self::VULNERABILITY_REGRESSION_REOPENED => SystemModule::VULNERABILITY_MANAGEMENT,

            self::APPROVAL_REQUESTED,
            self::APPROVAL_DECIDED,
            self::AUTH_PASSWORD_RESET           => null,
        };
    }
}

