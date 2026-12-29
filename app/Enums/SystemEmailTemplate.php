<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Backed Enum für alle bearbeitbaren System-E-Mail-Vorlagen in ServiceAnker (F-068).
 */
enum SystemEmailTemplate: string
{
    // Ticketing & SLA
    case TICKET_CREATED        = 'ticket.created';
    case TICKET_ASSIGNED       = 'ticket.assigned';
    case TICKET_STATUS_CHANGED         = 'ticket.status_changed';
    case TICKET_AUTO_CLOSE_WARNING     = 'ticket.auto_close_warning';
    case TICKET_AUTO_CLOSED            = 'ticket.auto_closed';
    case TICKET_FOLLOW_UP_DUE          = 'ticket.follow_up_due';
    case TICKET_TRANSFERRED            = 'ticket.transferred';
    case TICKET_RECLASSIFIED           = 'ticket.reclassified';
    case TICKET_COLLABORATOR_ADDED     = 'ticket.collaborator_added';
    case TICKET_COLLABORATOR_COMPLETED = 'ticket.collaborator_completed';
    case TICKET_CO_REQUESTER_ADDED     = 'ticket.co_requester_added';
    case TICKET_COMMENTED              = 'ticket.commented';
    case TICKET_CSAT_SURVEY            = 'ticket.csat_survey';
    case APPROVAL_REQUESTED            = 'approval.requested';
    case APPROVAL_DECIDED              = 'approval.decided';
    case SLA_WARNING                   = 'sla.warning';
    case SLA_BREACHED          = 'sla.breached';

    // Anwendungsbeschaffung & Software-Onboarding (F-048 / F-053)
    case PROCUREMENT_GATE_ASSIGNED           = 'procurement.gate_assigned';
    case PROCUREMENT_CLARIFICATION_REQUESTED = 'procurement.clarification_requested';
    case PROCUREMENT_CLARIFICATION_ANSWERED  = 'procurement.clarification_answered';
    case PROCUREMENT_COMPLETED               = 'procurement.completed';
    case PROCUREMENT_COMPLETED_DISTRIBUTION  = 'procurement.completed_distribution';
    case PROCUREMENT_REJECTED                = 'procurement.rejected';
    case PROCUREMENT_SLA_ESCALATION          = 'procurement.sla.escalation';
    case PROCUREMENT_EMAIL_RECEIVED          = 'procurement.email_received';

    // Statusseite (F-009)
    case BROADCAST_RESOLVED = 'broadcast.resolved';

    // Schwachstellenmanagement (F-081 bis F-087)
    case VULNERABILITY_CRITICAL_DETECTED   = 'vulnerability.critical_detected';
    case VULNERABILITY_SLA_WARNING         = 'vulnerability.sla_warning';
    case VULNERABILITY_SLA_BREACHED        = 'vulnerability.sla_breached';
    case VULNERABILITY_EXCEPTION_REQUESTED = 'vulnerability.exception_requested';
    case VULNERABILITY_EXCEPTION_DECIDED   = 'vulnerability.exception_decided';
    case VULNERABILITY_EXCEPTION_EXPIRING  = 'vulnerability.exception_expiring';
    case VULNERABILITY_REGRESSION_REOPENED = 'vulnerability.regression_reopened';

    // Sicherheit (Pflicht-Mail, nicht deaktivierbar)
    case AUTH_PASSWORD_RESET = 'auth.password_reset';

    public function label(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.system_email_template.label.' . str_replace('.', '_', $this->value), [], $locale);
    }

    public function description(?string $locale = null): string
    {
        return \App\Core\Translator::trans('enums.system_email_template.description.' . str_replace('.', '_', $this->value), [], $locale);
    }

    public function categoryKey(): string
    {
        return match ($this) {
            self::TICKET_CREATED,
            self::TICKET_ASSIGNED,
            self::TICKET_STATUS_CHANGED,
            self::TICKET_AUTO_CLOSE_WARNING,
            self::TICKET_AUTO_CLOSED,
            self::TICKET_FOLLOW_UP_DUE,
            self::TICKET_TRANSFERRED,
            self::TICKET_RECLASSIFIED,
            self::TICKET_COLLABORATOR_ADDED,
            self::TICKET_COLLABORATOR_COMPLETED,
            self::TICKET_CO_REQUESTER_ADDED,
            self::TICKET_COMMENTED,
            self::TICKET_CSAT_SURVEY,
            self::APPROVAL_REQUESTED,
            self::APPROVAL_DECIDED => 'ticketing',

            self::SLA_WARNING,
            self::SLA_BREACHED => 'sla',

            self::PROCUREMENT_GATE_ASSIGNED,
            self::PROCUREMENT_CLARIFICATION_REQUESTED,
            self::PROCUREMENT_CLARIFICATION_ANSWERED,
            self::PROCUREMENT_COMPLETED,
            self::PROCUREMENT_COMPLETED_DISTRIBUTION,
            self::PROCUREMENT_REJECTED,
            self::PROCUREMENT_SLA_ESCALATION,
            self::PROCUREMENT_EMAIL_RECEIVED => 'procurement',

            self::BROADCAST_RESOLVED => 'status_page',

            self::VULNERABILITY_CRITICAL_DETECTED,
            self::VULNERABILITY_SLA_WARNING,
            self::VULNERABILITY_SLA_BREACHED,
            self::VULNERABILITY_EXCEPTION_REQUESTED,
            self::VULNERABILITY_EXCEPTION_DECIDED,
            self::VULNERABILITY_EXCEPTION_EXPIRING,
            self::VULNERABILITY_REGRESSION_REOPENED => 'vulnerability',

            self::AUTH_PASSWORD_RESET => 'security',
        };
    }

    public function categoryLabel(?string $locale = null): string
    {
        $key = 'enums.system_email_template.category_label.' . $this->categoryKey();
        $translated = \App\Core\Translator::trans($key, [], $locale);
        return $translated !== $key
            ? $translated
            : \App\Core\Translator::trans('enums.system_email_template.category_label.default', [], $locale);
    }

    public function requiredModule(): ?SystemModule
    {
        return match ($this) {
            self::TICKET_CREATED,
            self::TICKET_ASSIGNED,
            self::TICKET_STATUS_CHANGED,
            self::TICKET_AUTO_CLOSE_WARNING,
            self::TICKET_AUTO_CLOSED,
            self::TICKET_FOLLOW_UP_DUE,
            self::TICKET_TRANSFERRED,
            self::TICKET_RECLASSIFIED,
            self::TICKET_COLLABORATOR_ADDED,
            self::TICKET_COLLABORATOR_COMPLETED,
            self::TICKET_CO_REQUESTER_ADDED,
            self::TICKET_COMMENTED,
            self::TICKET_CSAT_SURVEY,
            self::APPROVAL_REQUESTED,
            self::APPROVAL_DECIDED,
            self::SLA_WARNING,
            self::SLA_BREACHED => SystemModule::TICKETING,

            self::PROCUREMENT_GATE_ASSIGNED,
            self::PROCUREMENT_CLARIFICATION_REQUESTED,
            self::PROCUREMENT_CLARIFICATION_ANSWERED,
            self::PROCUREMENT_COMPLETED,
            self::PROCUREMENT_COMPLETED_DISTRIBUTION,
            self::PROCUREMENT_REJECTED,
            self::PROCUREMENT_SLA_ESCALATION,
            self::PROCUREMENT_EMAIL_RECEIVED => SystemModule::APP_PROCUREMENT,

            self::BROADCAST_RESOLVED => SystemModule::STATUS_PAGE,

            self::VULNERABILITY_CRITICAL_DETECTED,
            self::VULNERABILITY_SLA_WARNING,
            self::VULNERABILITY_SLA_BREACHED,
            self::VULNERABILITY_EXCEPTION_REQUESTED,
            self::VULNERABILITY_EXCEPTION_DECIDED,
            self::VULNERABILITY_EXCEPTION_EXPIRING,
            self::VULNERABILITY_REGRESSION_REOPENED => SystemModule::VULNERABILITY_MANAGEMENT,

            self::AUTH_PASSWORD_RESET => null,
        };
    }

    public function isMandatory(): bool
    {
        return $this === self::AUTH_PASSWORD_RESET;
    }

    public function supportsServiceCenterOverride(): bool
    {
        return match ($this) {
            self::BROADCAST_RESOLVED,
            self::AUTH_PASSWORD_RESET => false,
            default                   => true,
        };
    }

    public function defaultSubject(?string $locale = null): string
    {
        return \App\Core\Translator::trans('emails.templates.' . $this->translationKey() . '.subject', [], $locale);
    }

    public function defaultBody(?string $locale = null): string
    {
        return \App\Core\Translator::trans('emails.templates.' . $this->translationKey() . '.body', [], $locale);
    }

    /**
     * Gibt alle unterstützten Platzhalter und optionalen Bedingungsblöcke für den Editor zurück.
     *
     * @return list<array{key: string, token: string, label: string, isBlock: bool}>
     */
    public function placeholders(?string $locale = null): array
    {
        $tr = static fn(string $key): string => \App\Core\Translator::trans('emails.placeholders.' . $key, [], $locale);

        $specific = match ($this) {
            self::TICKET_CREATED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_requester'), 'isBlock' => false],
                ['key' => 'ticket_number', 'token' => '{ticket_number}', 'label' => $tr('ticket_number_example'), 'isBlock' => false],
                ['key' => 'ticket_title', 'token' => '{ticket_title}', 'label' => $tr('ticket_title'), 'isBlock' => false],
                ['key' => 'ticket_type', 'token' => '{ticket_type}', 'label' => $tr('ticket_type_example'), 'isBlock' => false],
                ['key' => 'ticket_category', 'token' => '{ticket_category}', 'label' => $tr('ticket_category'), 'isBlock' => false],
                ['key' => 'ticket_priority', 'token' => '{ticket_priority}', 'label' => $tr('ticket_priority'), 'isBlock' => false],
                ['key' => 'ticket_status', 'token' => '{ticket_status}', 'label' => $tr('ticket_status_current'), 'isBlock' => false],
                ['key' => 'created_by_name', 'token' => '{created_by_name}', 'label' => $tr('created_by_name'), 'isBlock' => false],
                ['key' => 'on_behalf_block', 'token' => $tr('block_token_on_behalf'), 'label' => $tr('block_on_behalf'), 'isBlock' => true],
            ],
            self::TICKET_ASSIGNED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_agent'), 'isBlock' => false],
                ['key' => 'ticket_number', 'token' => '{ticket_number}', 'label' => $tr('ticket_number'), 'isBlock' => false],
                ['key' => 'ticket_title', 'token' => '{ticket_title}', 'label' => $tr('ticket_title'), 'isBlock' => false],
                ['key' => 'ticket_type', 'token' => '{ticket_type}', 'label' => $tr('ticket_type'), 'isBlock' => false],
                ['key' => 'ticket_priority', 'token' => '{ticket_priority}', 'label' => $tr('ticket_priority'), 'isBlock' => false],
                ['key' => 'ticket_status', 'token' => '{ticket_status}', 'label' => $tr('ticket_status'), 'isBlock' => false],
                ['key' => 'ticket_category', 'token' => '{ticket_category}', 'label' => $tr('ticket_category'), 'isBlock' => false],
            ],
            self::TICKET_STATUS_CHANGED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_requester'), 'isBlock' => false],
                ['key' => 'ticket_number', 'token' => '{ticket_number}', 'label' => $tr('ticket_number'), 'isBlock' => false],
                ['key' => 'ticket_title', 'token' => '{ticket_title}', 'label' => $tr('ticket_title'), 'isBlock' => false],
                ['key' => 'previous_status', 'token' => '{previous_status}', 'label' => $tr('previous_status'), 'isBlock' => false],
                ['key' => 'new_status', 'token' => '{new_status}', 'label' => $tr('new_status'), 'isBlock' => false],
                ['key' => 'comment', 'token' => '{comment}', 'label' => $tr('comment'), 'isBlock' => false],
                ['key' => 'resolution_summary', 'token' => '{resolution_summary}', 'label' => $tr('resolution_summary'), 'isBlock' => false],
                ['key' => 'sla_paused', 'token' => "{#sla_paused}\n...\n{/sla_paused}", 'label' => $tr('block_sla_paused'), 'isBlock' => true],
                ['key' => 'comment_block', 'token' => $tr('block_token_comment'), 'label' => $tr('block_comment'), 'isBlock' => true],
                ['key' => 'resolution_block', 'token' => $tr('block_token_resolution'), 'label' => $tr('block_resolution'), 'isBlock' => true],
            ],
            self::TICKET_AUTO_CLOSE_WARNING => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_requester'), 'isBlock' => false],
                ['key' => 'ticket_number', 'token' => '{ticket_number}', 'label' => $tr('ticket_number'), 'isBlock' => false],
                ['key' => 'ticket_title', 'token' => '{ticket_title}', 'label' => $tr('ticket_title'), 'isBlock' => false],
                ['key' => 'auto_close_date', 'token' => '{auto_close_date}', 'label' => $tr('auto_close_date'), 'isBlock' => false],
                ['key' => 'remaining_days', 'token' => '{remaining_days}', 'label' => $tr('auto_close_remaining_days'), 'isBlock' => false],
                ['key' => 'close_after_days', 'token' => '{close_after_days}', 'label' => $tr('auto_close_days'), 'isBlock' => false],
                ['key' => 'ticket_url', 'token' => '{ticket_url}', 'label' => $tr('ticket_url'), 'isBlock' => false],
            ],
            self::TICKET_AUTO_CLOSED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_requester'), 'isBlock' => false],
                ['key' => 'ticket_number', 'token' => '{ticket_number}', 'label' => $tr('ticket_number'), 'isBlock' => false],
                ['key' => 'ticket_title', 'token' => '{ticket_title}', 'label' => $tr('ticket_title'), 'isBlock' => false],
                ['key' => 'close_after_days', 'token' => '{close_after_days}', 'label' => $tr('auto_close_days'), 'isBlock' => false],
                ['key' => 'resolution_summary', 'token' => '{resolution_summary}', 'label' => $tr('resolution_summary'), 'isBlock' => false],
                ['key' => 'resolution_block', 'token' => $tr('block_token_resolution'), 'label' => $tr('block_resolution'), 'isBlock' => true],
                ['key' => 'ticket_url', 'token' => '{ticket_url}', 'label' => $tr('ticket_url'), 'isBlock' => false],
            ],
            self::TICKET_FOLLOW_UP_DUE => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_agent'), 'isBlock' => false],
                ['key' => 'ticket_number', 'token' => '{ticket_number}', 'label' => $tr('ticket_number'), 'isBlock' => false],
                ['key' => 'ticket_title', 'token' => '{ticket_title}', 'label' => $tr('ticket_title'), 'isBlock' => false],
                ['key' => 'ticket_status', 'token' => '{ticket_status}', 'label' => $tr('ticket_status_current'), 'isBlock' => false],
                ['key' => 'ticket_priority', 'token' => '{ticket_priority}', 'label' => $tr('ticket_priority'), 'isBlock' => false],
                ['key' => 'follow_up_due_at', 'token' => '{follow_up_due_at}', 'label' => $tr('follow_up_due_at'), 'isBlock' => false],
                ['key' => 'follow_up_note', 'token' => '{follow_up_note}', 'label' => $tr('follow_up_note'), 'isBlock' => false],
                ['key' => 'note_block', 'token' => $tr('block_token_follow_up_note'), 'label' => $tr('block_follow_up_note'), 'isBlock' => true],
                ['key' => 'auto_resumed_block', 'token' => $tr('block_token_auto_resumed'), 'label' => $tr('block_auto_resumed'), 'isBlock' => true],
                ['key' => 'ticket_url', 'token' => '{ticket_url}', 'label' => $tr('ticket_url'), 'isBlock' => false],
            ],
            self::TICKET_TRANSFERRED => [
                ['key' => 'target_center_name', 'token' => '{target_center_name}', 'label' => $tr('target_center_name'), 'isBlock' => false],
                ['key' => 'source_center_name', 'token' => '{source_center_name}', 'label' => $tr('source_center_name'), 'isBlock' => false],
                ['key' => 'ticket_number', 'token' => '{ticket_number}', 'label' => $tr('ticket_number'), 'isBlock' => false],
                ['key' => 'ticket_title', 'token' => '{ticket_title}', 'label' => $tr('ticket_title'), 'isBlock' => false],
                ['key' => 'ticket_priority', 'token' => '{ticket_priority}', 'label' => $tr('ticket_priority'), 'isBlock' => false],
                ['key' => 'ticket_status', 'token' => '{ticket_status}', 'label' => $tr('ticket_status_current'), 'isBlock' => false],
                ['key' => 'transfer_reason', 'token' => '{transfer_reason}', 'label' => $tr('transfer_reason'), 'isBlock' => false],
            ],
            self::TICKET_RECLASSIFIED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_requester'), 'isBlock' => false],
                ['key' => 'old_ticket_number', 'token' => '{old_ticket_number}', 'label' => $tr('old_ticket_number'), 'isBlock' => false],
                ['key' => 'ticket_number', 'token' => '{ticket_number}', 'label' => $tr('ticket_number'), 'isBlock' => false],
                ['key' => 'old_type_label', 'token' => '{old_type_label}', 'label' => $tr('old_type_label'), 'isBlock' => false],
                ['key' => 'new_type_label', 'token' => '{new_type_label}', 'label' => $tr('new_type_label'), 'isBlock' => false],
                ['key' => 'ticket_title', 'token' => '{ticket_title}', 'label' => $tr('ticket_title'), 'isBlock' => false],
                ['key' => 'reason', 'token' => '{reason}', 'label' => $tr('reclassification_reason'), 'isBlock' => false],
                ['key' => 'actor_name', 'token' => '{actor_name}', 'label' => $tr('actor_name'), 'isBlock' => false],
                ['key' => 'ticket_url', 'token' => '{ticket_url}', 'label' => $tr('ticket_url'), 'isBlock' => false],
            ],
            self::TICKET_COLLABORATOR_ADDED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_generic'), 'isBlock' => false],
                ['key' => 'ticket_number', 'token' => '{ticket_number}', 'label' => $tr('ticket_number'), 'isBlock' => false],
                ['key' => 'ticket_title', 'token' => '{ticket_title}', 'label' => $tr('ticket_title'), 'isBlock' => false],
                ['key' => 'requested_by_name', 'token' => '{requested_by_name}', 'label' => $tr('requested_by_name'), 'isBlock' => false],
                ['key' => 'target_label', 'token' => '{target_label}', 'label' => $tr('collaboration_target_label'), 'isBlock' => false],
                ['key' => 'request_note', 'token' => '{request_note}', 'label' => $tr('collaboration_request_note'), 'isBlock' => false],
                ['key' => 'ticket_url', 'token' => '{ticket_url}', 'label' => $tr('ticket_url'), 'isBlock' => false],
            ],
            self::TICKET_COLLABORATOR_COMPLETED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_agent'), 'isBlock' => false],
                ['key' => 'ticket_number', 'token' => '{ticket_number}', 'label' => $tr('ticket_number'), 'isBlock' => false],
                ['key' => 'ticket_title', 'token' => '{ticket_title}', 'label' => $tr('ticket_title'), 'isBlock' => false],
                ['key' => 'completed_by_name', 'token' => '{completed_by_name}', 'label' => $tr('collaboration_completed_by'), 'isBlock' => false],
                ['key' => 'target_label', 'token' => '{target_label}', 'label' => $tr('collaboration_target_label'), 'isBlock' => false],
                ['key' => 'completion_note', 'token' => '{completion_note}', 'label' => $tr('collaboration_completion_note'), 'isBlock' => false],
                ['key' => 'ticket_url', 'token' => '{ticket_url}', 'label' => $tr('ticket_url'), 'isBlock' => false],
            ],
            self::TICKET_CO_REQUESTER_ADDED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_requester'), 'isBlock' => false],
                ['key' => 'ticket_number', 'token' => '{ticket_number}', 'label' => $tr('ticket_number'), 'isBlock' => false],
                ['key' => 'ticket_title', 'token' => '{ticket_title}', 'label' => $tr('ticket_title'), 'isBlock' => false],
                ['key' => 'primary_requester_name', 'token' => '{primary_requester_name}', 'label' => $tr('primary_requester_name'), 'isBlock' => false],
                ['key' => 'added_by_name', 'token' => '{added_by_name}', 'label' => $tr('added_by_name'), 'isBlock' => false],
                ['key' => 'ticket_status', 'token' => '{ticket_status}', 'label' => $tr('ticket_status_current'), 'isBlock' => false],
                ['key' => 'ticket_url', 'token' => '{ticket_url}', 'label' => $tr('ticket_url'), 'isBlock' => false],
            ],
            self::TICKET_COMMENTED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_requester'), 'isBlock' => false],
                ['key' => 'ticket_number', 'token' => '{ticket_number}', 'label' => $tr('ticket_number'), 'isBlock' => false],
                ['key' => 'ticket_title', 'token' => '{ticket_title}', 'label' => $tr('ticket_title'), 'isBlock' => false],
                ['key' => 'author_name', 'token' => '{author_name}', 'label' => $tr('comment_author_name'), 'isBlock' => false],
                ['key' => 'comment', 'token' => '{comment}', 'label' => $tr('comment'), 'isBlock' => false],
                ['key' => 'ticket_status', 'token' => '{ticket_status}', 'label' => $tr('ticket_status_current'), 'isBlock' => false],
                ['key' => 'ticket_url', 'token' => '{ticket_url}', 'label' => $tr('ticket_url'), 'isBlock' => false],
            ],
            self::APPROVAL_REQUESTED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_generic'), 'isBlock' => false],
                ['key' => 'ticket_number', 'token' => '{ticket_number}', 'label' => $tr('ticket_number'), 'isBlock' => false],
                ['key' => 'ticket_title', 'token' => '{ticket_title}', 'label' => $tr('ticket_title'), 'isBlock' => false],
                ['key' => 'approval_title', 'token' => '{approval_title}', 'label' => $tr('approval_title'), 'isBlock' => false],
                ['key' => 'requested_by_name', 'token' => '{requested_by_name}', 'label' => $tr('requested_by_name'), 'isBlock' => false],
                ['key' => 'request_reason', 'token' => '{request_reason}', 'label' => $tr('approval_request_reason'), 'isBlock' => false],
                ['key' => 'quorum_info', 'token' => '{quorum_info}', 'label' => $tr('approval_quorum_info'), 'isBlock' => false],
                ['key' => 'ticket_url', 'token' => '{ticket_url}', 'label' => $tr('ticket_url'), 'isBlock' => false],
            ],
            self::APPROVAL_DECIDED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_agent'), 'isBlock' => false],
                ['key' => 'ticket_number', 'token' => '{ticket_number}', 'label' => $tr('ticket_number'), 'isBlock' => false],
                ['key' => 'ticket_title', 'token' => '{ticket_title}', 'label' => $tr('ticket_title'), 'isBlock' => false],
                ['key' => 'approval_title', 'token' => '{approval_title}', 'label' => $tr('approval_title'), 'isBlock' => false],
                ['key' => 'decision_label', 'token' => '{decision_label}', 'label' => $tr('approval_decision_label'), 'isBlock' => false],
                ['key' => 'decided_by_name', 'token' => '{decided_by_name}', 'label' => $tr('approval_decided_by'), 'isBlock' => false],
                ['key' => 'decision_comment', 'token' => '{decision_comment}', 'label' => $tr('comment'), 'isBlock' => false],
                ['key' => 'quorum_info', 'token' => '{quorum_info}', 'label' => $tr('approval_quorum_info'), 'isBlock' => false],
                ['key' => 'ticket_url', 'token' => '{ticket_url}', 'label' => $tr('ticket_url'), 'isBlock' => false],
            ],
            self::TICKET_CSAT_SURVEY => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_requester'), 'isBlock' => false],
                ['key' => 'ticket_number', 'token' => '{ticket_number}', 'label' => $tr('ticket_number'), 'isBlock' => false],
                ['key' => 'ticket_title', 'token' => '{ticket_title}', 'label' => $tr('ticket_title'), 'isBlock' => false],
                ['key' => 'feedback_url', 'token' => '{feedback_url}', 'label' => $tr('feedback_url'), 'isBlock' => false],
            ],
            self::SLA_WARNING,
            self::SLA_BREACHED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_generic'), 'isBlock' => false],
                ['key' => 'ticket_number', 'token' => '{ticket_number}', 'label' => $tr('ticket_number'), 'isBlock' => false],
                ['key' => 'ticket_title', 'token' => '{ticket_title}', 'label' => $tr('ticket_title'), 'isBlock' => false],
                ['key' => 'ticket_priority', 'token' => '{ticket_priority}', 'label' => $tr('ticket_priority'), 'isBlock' => false],
                ['key' => 'sla_profile_name', 'token' => '{sla_profile_name}', 'label' => $tr('sla_profile_name'), 'isBlock' => false],
                ['key' => 'consumed_percentage', 'token' => '{consumed_percentage}', 'label' => $tr('consumed_percentage'), 'isBlock' => false],
                ['key' => 'elapsed_time', 'token' => '{elapsed_time}', 'label' => $tr('elapsed_time_business'), 'isBlock' => false],
                ['key' => 'remaining_time', 'token' => '{remaining_time}', 'label' => $tr('remaining_time_business'), 'isBlock' => false],
            ],
            self::PROCUREMENT_GATE_ASSIGNED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_reviewer'), 'isBlock' => false],
                ['key' => 'request_number', 'token' => '{request_number}', 'label' => $tr('request_number_example'), 'isBlock' => false],
                ['key' => 'application_name', 'token' => '{application_name}', 'label' => $tr('application_name'), 'isBlock' => false],
                ['key' => 'vendor_name', 'token' => '{vendor_name}', 'label' => $tr('vendor_name_provider'), 'isBlock' => false],
                ['key' => 'stage_title', 'token' => '{stage_title}', 'label' => $tr('stage_title'), 'isBlock' => false],
                ['key' => 'gate_title', 'token' => '{gate_title}', 'label' => $tr('gate_title'), 'isBlock' => false],
                ['key' => 'gate_status', 'token' => '{gate_status}', 'label' => $tr('gate_status'), 'isBlock' => false],
                ['key' => 'requester_name', 'token' => '{requester_name}', 'label' => $tr('requester_name'), 'isBlock' => false],
                ['key' => 'gate_url', 'token' => '{gate_url}', 'label' => $tr('gate_url'), 'isBlock' => false],
            ],
            self::PROCUREMENT_CLARIFICATION_REQUESTED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_applicant'), 'isBlock' => false],
                ['key' => 'request_number', 'token' => '{request_number}', 'label' => $tr('request_number'), 'isBlock' => false],
                ['key' => 'application_name', 'token' => '{application_name}', 'label' => $tr('application_name'), 'isBlock' => false],
                ['key' => 'stage_title', 'token' => '{stage_title}', 'label' => $tr('stage_title'), 'isBlock' => false],
                ['key' => 'gate_title', 'token' => '{gate_title}', 'label' => $tr('gate_title'), 'isBlock' => false],
                ['key' => 'requested_by_name', 'token' => '{requested_by_name}', 'label' => $tr('requested_by_name'), 'isBlock' => false],
                ['key' => 'question', 'token' => '{question}', 'label' => $tr('question'), 'isBlock' => false],
                ['key' => 'gate_url', 'token' => '{gate_url}', 'label' => $tr('gate_url'), 'isBlock' => false],
            ],
            self::PROCUREMENT_CLARIFICATION_ANSWERED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_reviewer'), 'isBlock' => false],
                ['key' => 'request_number', 'token' => '{request_number}', 'label' => $tr('request_number'), 'isBlock' => false],
                ['key' => 'application_name', 'token' => '{application_name}', 'label' => $tr('application_name'), 'isBlock' => false],
                ['key' => 'gate_title', 'token' => '{gate_title}', 'label' => $tr('gate_title'), 'isBlock' => false],
                ['key' => 'requester_name', 'token' => '{requester_name}', 'label' => $tr('requester_name'), 'isBlock' => false],
                ['key' => 'question', 'token' => '{question}', 'label' => $tr('question_original'), 'isBlock' => false],
                ['key' => 'answer', 'token' => '{answer}', 'label' => $tr('answer'), 'isBlock' => false],
                ['key' => 'gate_url', 'token' => '{gate_url}', 'label' => $tr('gate_url'), 'isBlock' => false],
            ],
            self::PROCUREMENT_COMPLETED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_applicant'), 'isBlock' => false],
                ['key' => 'request_number', 'token' => '{request_number}', 'label' => $tr('request_number'), 'isBlock' => false],
                ['key' => 'application_name', 'token' => '{application_name}', 'label' => $tr('application_name'), 'isBlock' => false],
                ['key' => 'vendor_name', 'token' => '{vendor_name}', 'label' => $tr('vendor_name_provider'), 'isBlock' => false],
                ['key' => 'procurement_status', 'token' => '{procurement_status}', 'label' => $tr('procurement_status'), 'isBlock' => false],
                ['key' => 'conditions_text', 'token' => '{conditions_text}', 'label' => $tr('conditions_text'), 'isBlock' => false],
                ['key' => 'procurement_url', 'token' => '{procurement_url}', 'label' => $tr('procurement_url'), 'isBlock' => false],
            ],
            self::PROCUREMENT_COMPLETED_DISTRIBUTION => [
                ['key' => 'request_number', 'token' => '{request_number}', 'label' => $tr('request_number'), 'isBlock' => false],
                ['key' => 'application_name', 'token' => '{application_name}', 'label' => $tr('application_name'), 'isBlock' => false],
                ['key' => 'vendor_name', 'token' => '{vendor_name}', 'label' => $tr('vendor_name_provider'), 'isBlock' => false],
                ['key' => 'procurement_status', 'token' => '{procurement_status}', 'label' => $tr('procurement_status'), 'isBlock' => false],
                ['key' => 'requester_name', 'token' => '{requester_name}', 'label' => $tr('requester_name'), 'isBlock' => false],
                ['key' => 'conditions_text', 'token' => '{conditions_text}', 'label' => $tr('conditions_text'), 'isBlock' => false],
                ['key' => 'procurement_url', 'token' => '{procurement_url}', 'label' => $tr('procurement_url'), 'isBlock' => false],
            ],
            self::PROCUREMENT_REJECTED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_applicant'), 'isBlock' => false],
                ['key' => 'request_number', 'token' => '{request_number}', 'label' => $tr('request_number'), 'isBlock' => false],
                ['key' => 'application_name', 'token' => '{application_name}', 'label' => $tr('application_name'), 'isBlock' => false],
                ['key' => 'vendor_name', 'token' => '{vendor_name}', 'label' => $tr('vendor_name_provider'), 'isBlock' => false],
                ['key' => 'procurement_status', 'token' => '{procurement_status}', 'label' => $tr('procurement_status'), 'isBlock' => false],
                ['key' => 'rejection_reason', 'token' => '{rejection_reason}', 'label' => $tr('rejection_reason'), 'isBlock' => false],
                ['key' => 'procurement_url', 'token' => '{procurement_url}', 'label' => $tr('procurement_url'), 'isBlock' => false],
            ],
            self::PROCUREMENT_SLA_ESCALATION => [
                ['key' => 'request_number', 'token' => '{request_number}', 'label' => $tr('request_number'), 'isBlock' => false],
                ['key' => 'request_title', 'token' => '{request_title}', 'label' => $tr('request_title'), 'isBlock' => false],
                ['key' => 'level_title', 'token' => '{level_title}', 'label' => $tr('level_title'), 'isBlock' => false],
                ['key' => 'stage_title', 'token' => '{stage_title}', 'label' => $tr('stage_title'), 'isBlock' => false],
                ['key' => 'gate_title', 'token' => '{gate_title}', 'label' => $tr('gate_title'), 'isBlock' => false],
                ['key' => 'application_name', 'token' => '{application_name}', 'label' => $tr('application_name'), 'isBlock' => false],
                ['key' => 'vendor_name', 'token' => '{vendor_name}', 'label' => $tr('vendor_name'), 'isBlock' => false],
                ['key' => 'elapsed_time', 'token' => '{elapsed_time}', 'label' => $tr('elapsed_time'), 'isBlock' => false],
                ['key' => 'consumed_percentage', 'token' => '{consumed_percentage}', 'label' => $tr('consumed_percentage_generic'), 'isBlock' => false],
                ['key' => 'remaining_time', 'token' => '{remaining_time}', 'label' => $tr('remaining_time'), 'isBlock' => false],
                ['key' => 'due_at', 'token' => '{due_at}', 'label' => $tr('due_at'), 'isBlock' => false],
                ['key' => 'procurement_url', 'token' => '{procurement_url}', 'label' => $tr('procurement_url'), 'isBlock' => false],
            ],
            self::PROCUREMENT_EMAIL_RECEIVED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_generic'), 'isBlock' => false],
                ['key' => 'request_number', 'token' => '{request_number}', 'label' => $tr('request_number_example'), 'isBlock' => false],
                ['key' => 'application_name', 'token' => '{application_name}', 'label' => $tr('application_name'), 'isBlock' => false],
                ['key' => 'vendor_name', 'token' => '{vendor_name}', 'label' => $tr('vendor_name_provider'), 'isBlock' => false],
                ['key' => 'sender_email', 'token' => '{sender_email}', 'label' => $tr('sender_email'), 'isBlock' => false],
                ['key' => 'sender_display', 'token' => '{sender_display}', 'label' => $tr('sender_display'), 'isBlock' => false],
                ['key' => 'email_subject', 'token' => '{email_subject}', 'label' => $tr('email_subject'), 'isBlock' => false],
                ['key' => 'email_excerpt', 'token' => '{email_excerpt}', 'label' => $tr('email_excerpt'), 'isBlock' => false],
                ['key' => 'gate_title', 'token' => $tr('block_token_gate_title'), 'label' => $tr('block_gate_title'), 'isBlock' => true],
                ['key' => 'attachments_info', 'token' => $tr('block_token_attachments_info'), 'label' => $tr('block_attachments_info'), 'isBlock' => true],
                ['key' => 'procurement_url', 'token' => '{procurement_url}', 'label' => $tr('procurement_dossier_url'), 'isBlock' => false],
            ],
            self::BROADCAST_RESOLVED => [
                ['key' => 'broadcast_title', 'token' => '{broadcast_title}', 'label' => $tr('broadcast_title'), 'isBlock' => false],
            ],
            self::VULNERABILITY_CRITICAL_DETECTED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_generic'), 'isBlock' => false],
                ['key' => 'service_center_name', 'token' => '{service_center_name}', 'label' => $tr('vuln_service_center_name'), 'isBlock' => false],
                ['key' => 'count', 'token' => '{count}', 'label' => $tr('vuln_count'), 'isBlock' => false],
                ['key' => 'summary_lines', 'token' => '{summary_lines}', 'label' => $tr('vuln_summary_lines'), 'isBlock' => false],
                ['key' => 'cockpit_url', 'token' => '{cockpit_url}', 'label' => $tr('vuln_cockpit_url'), 'isBlock' => false],
            ],
            self::VULNERABILITY_SLA_WARNING,
            self::VULNERABILITY_SLA_BREACHED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_generic'), 'isBlock' => false],
                ['key' => 'service_center_name', 'token' => '{service_center_name}', 'label' => $tr('vuln_service_center_name'), 'isBlock' => false],
                ['key' => 'count', 'token' => '{count}', 'label' => $tr('vuln_count'), 'isBlock' => false],
                ['key' => 'summary_lines', 'token' => '{summary_lines}', 'label' => $tr('vuln_summary_lines'), 'isBlock' => false],
                ['key' => 'cockpit_url', 'token' => '{cockpit_url}', 'label' => $tr('vuln_cockpit_url'), 'isBlock' => false],
            ],
            self::VULNERABILITY_EXCEPTION_REQUESTED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_reviewer'), 'isBlock' => false],
                ['key' => 'finding_number', 'token' => '{finding_number}', 'label' => $tr('vuln_finding_number'), 'isBlock' => false],
                ['key' => 'finding_title', 'token' => '{finding_title}', 'label' => $tr('vuln_finding_title'), 'isBlock' => false],
                ['key' => 'exception_type', 'token' => '{exception_type}', 'label' => $tr('vuln_exception_type'), 'isBlock' => false],
                ['key' => 'requested_by_name', 'token' => '{requested_by_name}', 'label' => $tr('requester_name'), 'isBlock' => false],
                ['key' => 'expires_at', 'token' => '{expires_at}', 'label' => $tr('due_at'), 'isBlock' => false],
                ['key' => 'justification', 'token' => '{justification}', 'label' => $tr('vuln_justification'), 'isBlock' => false],
                ['key' => 'exceptions_url', 'token' => '{exceptions_url}', 'label' => $tr('vuln_exceptions_url'), 'isBlock' => false],
            ],
            self::VULNERABILITY_EXCEPTION_DECIDED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_applicant'), 'isBlock' => false],
                ['key' => 'finding_number', 'token' => '{finding_number}', 'label' => $tr('vuln_finding_number'), 'isBlock' => false],
                ['key' => 'finding_title', 'token' => '{finding_title}', 'label' => $tr('vuln_finding_title'), 'isBlock' => false],
                ['key' => 'decision_label', 'token' => '{decision_label}', 'label' => $tr('approval_decision_label'), 'isBlock' => false],
                ['key' => 'decided_by_name', 'token' => '{decided_by_name}', 'label' => $tr('approval_decided_by'), 'isBlock' => false],
                ['key' => 'decision_note', 'token' => '{decision_note}', 'label' => $tr('comment'), 'isBlock' => false],
                ['key' => 'finding_url', 'token' => '{finding_url}', 'label' => $tr('vuln_finding_url'), 'isBlock' => false],
            ],
            self::VULNERABILITY_EXCEPTION_EXPIRING => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_generic'), 'isBlock' => false],
                ['key' => 'count', 'token' => '{count}', 'label' => $tr('vuln_count'), 'isBlock' => false],
                ['key' => 'summary_lines', 'token' => '{summary_lines}', 'label' => $tr('vuln_summary_lines'), 'isBlock' => false],
                ['key' => 'cockpit_url', 'token' => '{cockpit_url}', 'label' => $tr('vuln_cockpit_url'), 'isBlock' => false],
            ],
            self::VULNERABILITY_REGRESSION_REOPENED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_generic'), 'isBlock' => false],
                ['key' => 'context_label', 'token' => '{context_label}', 'label' => $tr('vuln_context_label'), 'isBlock' => false],
                ['key' => 'count', 'token' => '{count}', 'label' => $tr('vuln_count'), 'isBlock' => false],
                ['key' => 'summary_lines', 'token' => '{summary_lines}', 'label' => $tr('vuln_summary_lines'), 'isBlock' => false],
                ['key' => 'triage_url', 'token' => '{triage_url}', 'label' => $tr('vuln_triage_url'), 'isBlock' => false],
            ],
            self::AUTH_PASSWORD_RESET => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => $tr('recipient_name_user'), 'isBlock' => false],
                ['key' => 'username', 'token' => '{username}', 'label' => $tr('username'), 'isBlock' => false],
                ['key' => 'reset_url', 'token' => '{reset_url}', 'label' => $tr('reset_url'), 'isBlock' => false],
                ['key' => 'validity_hours', 'token' => '{validity_hours}', 'label' => $tr('validity_hours'), 'isBlock' => false],
            ],
        };

        $specific[] = [
            'key'     => 'signature',
            'token'   => '{signature}',
            'label'   => $tr('signature'),
            'isBlock' => false,
        ];

        return $specific;
    }

    public function defaultSignatureFallback(?string $locale = null): string
    {
        return \App\Core\Translator::trans('emails.templates.' . $this->translationKey() . '.signature', [], $locale);
    }

    private function translationKey(): string
    {
        return str_replace('.', '_', $this->value);
    }
}
