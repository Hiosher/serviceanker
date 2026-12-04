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
    case TICKET_STATUS_CHANGED = 'ticket.status_changed';
    case TICKET_TRANSFERRED    = 'ticket.transferred';
    case TICKET_CSAT_SURVEY    = 'ticket.csat_survey';
    case SLA_WARNING           = 'sla.warning';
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

    // Sicherheit (Pflicht-Mail, nicht deaktivierbar)
    case AUTH_PASSWORD_RESET = 'auth.password_reset';

    public function label(): string
    {
        return match ($this) {
            self::TICKET_CREATED                      => 'Ticket-Eingangsbestätigung',
            self::TICKET_ASSIGNED                     => 'Ticket-Zuweisung an Bearbeiter',
            self::TICKET_STATUS_CHANGED               => 'Ticket-Statusänderung',
            self::TICKET_TRANSFERRED                  => 'Ticket-Übergabe an Service-Center',
            self::TICKET_CSAT_SURVEY                  => 'Kundenzufriedenheits-Umfrage (CSAT)',
            self::SLA_WARNING                         => 'SLA-Vorwarnung',
            self::SLA_BREACHED                        => 'SLA-Bruch & Eskalation',
            self::PROCUREMENT_GATE_ASSIGNED           => 'Beschaffung: Prüf-Gate zugewiesen',
            self::PROCUREMENT_CLARIFICATION_REQUESTED => 'Beschaffung: Rückfrage an Antragsteller',
            self::PROCUREMENT_CLARIFICATION_ANSWERED  => 'Beschaffung: Rückfrage beantwortet',
            self::PROCUREMENT_COMPLETED               => 'Beschaffung: Freigabe (Antragsteller)',
            self::PROCUREMENT_COMPLETED_DISTRIBUTION  => 'Beschaffung: Freigabedossier (Verteiler)',
            self::PROCUREMENT_REJECTED                => 'Beschaffung: Antrag abgelehnt',
            self::PROCUREMENT_SLA_ESCALATION          => 'Beschaffung: SLA-Eskalation',
            self::PROCUREMENT_EMAIL_RECEIVED          => 'Beschaffung: Eingehende E-Mail-Antwort',
            self::BROADCAST_RESOLVED                  => 'Statusseite: Störung behoben (Entwarnung)',
            self::AUTH_PASSWORD_RESET                 => 'Kennwort zurücksetzen (Sicherheitslink)',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::TICKET_CREATED                      => 'Eingangsbestätigung an den Melder unmittelbar nach Ticketerstellung.',
            self::TICKET_ASSIGNED                     => 'Benachrichtigung an den zugewiesenen Bearbeiter bei direkter Zuweisung.',
            self::TICKET_STATUS_CHANGED               => 'Informiert den Melder über Statuswechsel inkl. optionaler Mitteilung, Lösung und SLA-Pause.',
            self::TICKET_TRANSFERRED                  => 'Informiert das Ziel-Service-Center bei Übernahme eines Vorgangs.',
            self::TICKET_CSAT_SURVEY                  => 'Einladung zur 1-Klick-Zufriedenheitsbewertung nach Lösung eines Tickets.',
            self::SLA_WARNING                         => 'Warnmeldung an Bearbeiter oder Teamleitung bei Erreichen der SLA-Vorwarnstufe.',
            self::SLA_BREACHED                        => 'Eskalationsmeldung bei Überschreitung der Netto-SLA-Lösungszeit.',
            self::PROCUREMENT_GATE_ASSIGNED           => 'Informiert zuständige Fachprüfer, sobald ein Prüf-Gate aktiv wird.',
            self::PROCUREMENT_CLARIFICATION_REQUESTED => 'Benachrichtigt den Antragsteller über eine offene Rückfrage aus der Fachprüfung.',
            self::PROCUREMENT_CLARIFICATION_ANSWERED  => 'Informiert den Prüfer über die eingegangene Antwort auf seine Rückfrage.',
            self::PROCUREMENT_COMPLETED               => 'Informiert den Antragsteller über die vollständige Freigabe inkl. Auflagen.',
            self::PROCUREMENT_COMPLETED_DISTRIBUTION  => 'Informiert hinterlegte Abschluss-Verteiler (z. B. Einkauf, Controlling) über das Freigabedossier.',
            self::PROCUREMENT_REJECTED                => 'Informiert den Antragsteller über die Ablehnung des Beschaffungsantrags.',
            self::PROCUREMENT_SLA_ESCALATION          => 'Mehrstufige Eskalations-E-Mail bei Überschreitung von Beschaffungs-SLA-Fristen.',
            self::PROCUREMENT_EMAIL_RECEIVED          => 'Informiert beteiligte Prüfer bzw. den Absender, sobald eine externe E-Mail-Antwort (z. B. vom Hersteller) in der Beschaffungsakte eingeht.',
            self::BROADCAST_RESOLVED                  => 'Entwarnungs-E-Mail an Abonnenten einer Störungsmeldung auf der Statusseite.',
            self::AUTH_PASSWORD_RESET                 => 'Sicherheits-E-Mail mit Einmal-Link zum Zurücksetzen des Kennworts (nicht deaktivierbar).',
        };
    }

    public function categoryKey(): string
    {
        return match ($this) {
            self::TICKET_CREATED,
            self::TICKET_ASSIGNED,
            self::TICKET_STATUS_CHANGED,
            self::TICKET_TRANSFERRED,
            self::TICKET_CSAT_SURVEY => 'ticketing',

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

            self::AUTH_PASSWORD_RESET => 'security',
        };
    }

    public function categoryLabel(): string
    {
        return match ($this->categoryKey()) {
            'ticketing'   => 'Ticketing & Service Desk',
            'sla'         => 'SLA-Überwachung & Fristen',
            'procurement' => 'Anwendungsbeschaffung & Onboarding',
            'status_page' => 'Systemstatus & Dienstüberwachung',
            'security'    => 'Sicherheit & Authentifizierung',
            default       => 'Allgemein',
        };
    }

    public function requiredModule(): ?SystemModule
    {
        return match ($this) {
            self::TICKET_CREATED,
            self::TICKET_ASSIGNED,
            self::TICKET_STATUS_CHANGED,
            self::TICKET_TRANSFERRED,
            self::TICKET_CSAT_SURVEY,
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

    public function defaultSubject(): string
    {
        return match ($this) {
            self::TICKET_CREATED                      => '[{ticket_number}] Eingangsbestätigung: {ticket_title}',
            self::TICKET_ASSIGNED                     => '[{ticket_number}] Zuweisung an dich: {ticket_title}',
            self::TICKET_STATUS_CHANGED               => '[{ticket_number}] Status-Update ({new_status}): {ticket_title}',
            self::TICKET_TRANSFERRED                  => '[{ticket_number}] Vorgangsübernahme an Service-Center {target_center_name}: {ticket_title}',
            self::TICKET_CSAT_SURVEY                  => 'Wie zufrieden warst du mit der Bearbeitung von Ticket [{ticket_number}]?',
            self::SLA_WARNING                         => '[{ticket_number}] SLA-VORWARNUNG: {ticket_title} ({consumed_percentage}% verbraucht)',
            self::SLA_BREACHED                        => '[{ticket_number}] SLA-BRUCH ESKALATION: {ticket_title} ({consumed_percentage}% verbraucht)',
            self::PROCUREMENT_GATE_ASSIGNED           => '[{request_number}] Prüf-Gate zugewiesen: {gate_title} ({application_name})',
            self::PROCUREMENT_CLARIFICATION_REQUESTED => '[{request_number}] Rückfrage zu deinem Beschaffungsantrag: {gate_title}',
            self::PROCUREMENT_CLARIFICATION_ANSWERED  => '[{request_number}] Rückfrage beantwortet: {gate_title} ({application_name})',
            self::PROCUREMENT_COMPLETED               => '[{request_number}] Beschaffungsantrag freigegeben: {application_name}',
            self::PROCUREMENT_COMPLETED_DISTRIBUTION  => '[{request_number}] Freigabedossier Anwendungsbeschaffung: {application_name} ({vendor_name})',
            self::PROCUREMENT_REJECTED                => '[{request_number}] Beschaffungsantrag abgelehnt: {application_name}',
            self::PROCUREMENT_SLA_ESCALATION          => '[{request_number}] {level_title} – Gate: {gate_title}',
            self::PROCUREMENT_EMAIL_RECEIVED          => '[{request_number}] Neue E-Mail-Antwort von {sender_email}: {application_name}',
            self::BROADCAST_RESOLVED                  => '[Entwarnung] Störung behoben: {broadcast_title}',
            self::AUTH_PASSWORD_RESET                 => '[ServiceAnker] Zurücksetzen deines Kennworts',
        };
    }

    public function defaultBody(): string
    {
        return match ($this) {
            self::TICKET_CREATED => implode("\n", [
                'Hallo {recipient_name},',
                '',
                'vielen Dank für deine Meldung. Dein Vorgang wurde im ServiceAnker-System registriert:',
                '',
                'Ticket-Nummer: {ticket_number}',
                'Prozesstyp:    {ticket_type}',
                'Kategorie:     {ticket_category}',
                'Priorität:     {ticket_priority}',
                'Status:        {ticket_status}',
                '',
                'Du kannst auf diese E-Mail antworten (bitte das Tag [{ticket_number}] im Betreff belassen),',
                'um weitere Informationen direkt zum Vorgang hinzuzufügen.',
                '',
                '{signature}',
            ]),

            self::TICKET_ASSIGNED => implode("\n", [
                'Hallo {recipient_name},',
                '',
                'dir wurde ein Vorgang zur Bearbeitung zugewiesen:',
                '',
                'Ticket-Nummer: {ticket_number}',
                'Betreff:       {ticket_title}',
                'Prozesstyp:    {ticket_type}',
                'Priorität:     {ticket_priority}',
                'Status:        {ticket_status}',
                'Kategorie:     {ticket_category}',
                '',
                'Bitte öffne ServiceAnker, um den Vorgang zu bearbeiten.',
                '',
                '{signature}',
            ]),

            self::TICKET_STATUS_CHANGED => implode("\n", [
                'Hallo {recipient_name},',
                '',
                'der Status deines Tickets {ticket_number} hat sich geändert:',
                '',
                'Vorheriger Status: {previous_status}',
                'Neuer Status:      {new_status}',
                '{#sla_paused}',
                'SLA-Hinweis:       Die SLA-Bearbeitungszeit pausiert, bis deine Rückmeldung vorliegt.',
                '{/sla_paused}',
                '{#comment}',
                '',
                'Mitteilung des Service Desks:',
                '{comment}',
                '{/comment}',
                '{#resolution_summary}',
                '',
                'Dokumentierte Lösung:',
                '{resolution_summary}',
                '{/resolution_summary}',
                '',
                '{signature}',
            ]),

            self::TICKET_TRANSFERRED => implode("\n", [
                'Hallo Team {target_center_name},',
                '',
                'an dein Service-Center wurde ein Ticket aus dem Service-Center \'{source_center_name}\' übertragen:',
                '',
                'Ticket-Nummer:    {ticket_number}',
                'Betreff:          {ticket_title}',
                'Priorität:        {ticket_priority}',
                'Aktueller Status: {ticket_status}',
                'Übergabenotiz:    {transfer_reason}',
                '',
                'Bitte prüfe den Vorgang in deiner Queue.',
                '',
                '{signature}',
            ]),

            self::TICKET_CSAT_SURVEY => implode("\n", [
                'Hallo {recipient_name},',
                '',
                'dein Ticket [{ticket_number}] \'{ticket_title}\' wurde gelöst.',
                '',
                'Um unseren Service kontinuierlich zu verbessern, möchten wir gerne erfahren, wie zufrieden du mit der Bearbeitung warst.',
                '',
                'Gib deine Bewertung bitte mit einem Klick ab:',
                '  * [ 5 Sterne - Sehr zufrieden ]  -> {feedback_url}?rating=5',
                '  * [ 4 Sterne - Zufrieden ]       -> {feedback_url}?rating=4',
                '  * [ 3 Sterne - Neutral ]         -> {feedback_url}?rating=3',
                '  * [ 2 Sterne - Unzufrieden ]     -> {feedback_url}?rating=2',
                '  * [ 1 Stern  - Sehr unzufrieden] -> {feedback_url}?rating=1',
                '',
                'Alternativ kannst du direkt das Feedback-Formular aufrufen und einen kurzen Kommentar hinterlassen:',
                '{feedback_url}',
                '',
                'Vielen Dank für deine Unterstützung!',
                '',
                '{signature}',
            ]),

            self::SLA_WARNING => implode("\n", [
                'Hallo {recipient_name},',
                '',
                'das Ticket {ticket_number} hat die SLA-Vorwarnstufe ({consumed_percentage}%) erreicht.',
                '',
                'Ticket-Nummer:     {ticket_number}',
                'Betreff:           {ticket_title}',
                'Priorität:         {ticket_priority}',
                'SLA-Profil:        {sla_profile_name}',
                'Verbrauchte Zeit:  {elapsed_time}',
                'Verbleibende Zeit: {remaining_time}',
                '',
                '{signature}',
            ]),

            self::SLA_BREACHED => implode("\n", [
                'Hallo {recipient_name},',
                '',
                'für das Ticket {ticket_number} wurde die vereinbarte Netto-SLA-Lösungszeit überschritten!',
                '',
                'Ticket-Nummer:     {ticket_number}',
                'Betreff:           {ticket_title}',
                'Priorität:         {ticket_priority}',
                'SLA-Profil:        {sla_profile_name}',
                'Verbrauchte Zeit:  {elapsed_time}',
                'Verbleibende Zeit: {remaining_time}',
                '',
                '{signature}',
            ]),

            self::PROCUREMENT_GATE_ASSIGNED => implode("\n", [
                'Hallo {recipient_name},',
                '',
                'im Anwendungsbeschaffungsverfahren {request_number} ({application_name} - {vendor_name}) wurde dir oder deiner Organisationseinheit ein Prüf-Gate zur Bearbeitung zugewiesen:',
                '',
                'Vorgangsnummer: {request_number}',
                'Anwendung:      {application_name}',
                'Hersteller:     {vendor_name}',
                'Prüfphase:      {stage_title}',
                'Prüf-Gate:      {gate_title}',
                'Status:         {gate_status}',
                'Antragsteller:  {requester_name}',
                '',
                'Bitte öffne den folgenden Link, um das Prüfformular auszufüllen und dein Votum abzugeben:',
                '{gate_url}',
                '',
                '{signature}',
            ]),

            self::PROCUREMENT_CLARIFICATION_REQUESTED => implode("\n", [
                'Hallo {recipient_name},',
                '',
                'zu deinem Anwendungsbeschaffungsantrag {request_number} ({application_name}) liegt eine Rückfrage aus der Fachprüfung vor:',
                '',
                'Vorgangsnummer: {request_number}',
                'Anwendung:      {application_name}',
                'Prüfphase:      {stage_title}',
                'Prüf-Gate:      {gate_title}',
                'Gestellt von:   {requested_by_name}',
                '',
                'Rückfrage:',
                '{question}',
                '',
                'Bitte beantworte die Rückfrage über folgenden Link, damit das Prüfverfahren fortgesetzt werden kann:',
                '{gate_url}',
                '',
                '{signature}',
            ]),

            self::PROCUREMENT_CLARIFICATION_ANSWERED => implode("\n", [
                'Hallo {recipient_name},',
                '',
                'der Antragsteller hat die offene Rückfrage im Prüf-Gate „{gate_title}“ für den Beschaffungsantrag {request_number} ({application_name}) beantwortet:',
                '',
                'Vorgangsnummer: {request_number}',
                'Anwendung:      {application_name}',
                'Antragsteller:  {requester_name}',
                '',
                'Ursprüngliche Rückfrage:',
                '{question}',
                '',
                'Antwort des Antragstellers:',
                '{answer}',
                '',
                'Du kannst das Prüf-Gate nun über folgenden Link weiter bearbeiten:',
                '{gate_url}',
                '',
                '{signature}',
            ]),

            self::PROCUREMENT_COMPLETED => implode("\n", [
                'Hallo {recipient_name},',
                '',
                'dein Anwendungsbeschaffungsantrag {request_number} ({application_name} - {vendor_name}) wurde erfolgreich durch alle Prüfinstanzen freigegeben und abgeschlossen.',
                '',
                'Status:                {procurement_status}',
                'Verbindliche Auflagen: {conditions_text}',
                '',
                'Das vollständige Freigabedossier sowie die Dokumentation stehen im ServiceAnker-Portal zum Abruf bereit:',
                '{procurement_url}',
                '',
                '{signature}',
            ]),

            self::PROCUREMENT_COMPLETED_DISTRIBUTION => implode("\n", [
                'Hallo,',
                '',
                'das Anwendungsbeschaffungsverfahren {request_number} ({application_name} - {vendor_name}) wurde erfolgreich durch alle Prüfinstanzen freigegeben und abgeschlossen.',
                '',
                'Vorgangsnummer:        {request_number}',
                'Anwendung:             {application_name}',
                'Hersteller:            {vendor_name}',
                'Status:                {procurement_status}',
                'Antragsteller:         {requester_name}',
                'Verbindliche Auflagen: {conditions_text}',
                '',
                'Das vollständige Freigabedossier steht im ServiceAnker-Portal zum Abruf bereit:',
                '{procurement_url}',
                '',
                '{signature}',
            ]),

            self::PROCUREMENT_REJECTED => implode("\n", [
                'Hallo {recipient_name},',
                '',
                'dein Anwendungsbeschaffungsantrag {request_number} ({application_name} - {vendor_name}) wurde leider abgelehnt.',
                '',
                'Vorgangsnummer: {request_number}',
                'Anwendung:      {application_name}',
                'Hersteller:     {vendor_name}',
                'Status:         {procurement_status}',
                '',
                'Begründung / Kommentar:',
                '{rejection_reason}',
                '',
                'Details zum Prüfverlauf findest du im ServiceAnker-Portal:',
                '{procurement_url}',
                '',
                '{signature}',
            ]),

            self::PROCUREMENT_SLA_ESCALATION => implode("\n", [
                'Hallo,',
                '',
                'für den Beschaffungsvorgang \'{request_title}\' ({request_number}) wurde die folgende Eskalationsstufe erreicht:',
                '',
                'Stufe:            {level_title}',
                'Prüfschritt:      {gate_title} (Phase: {stage_title})',
                'Anwendung:        {application_name} ({vendor_name})',
                'Verbrauchte Zeit: {elapsed_time} ({consumed_percentage}%)',
                'Verbleibend:      {remaining_time}',
                'Fristablauf:      {due_at}',
                '',
                'Bitte prüfe den Vorgang zeitnah im ServiceAnker-Portal:',
                '{procurement_url}',
                '',
                '{signature}',
            ]),

            self::PROCUREMENT_EMAIL_RECEIVED => implode("\n", [
                'Hallo {recipient_name},',
                '',
                'zu dem Beschaffungsvorgang {request_number} ({application_name} – {vendor_name}) ist eine neue E-Mail-Antwort eingegangen:',
                '',
                'Absender:  {sender_display}',
                'Betreff:   {email_subject}',
                '{#gate_title}',
                'Prüf-Gate: {gate_title}',
                '{/gate_title}',
                '{#attachments_info}',
                'Anhänge:   {attachments_info}',
                '{/attachments_info}',
                '',
                'Nachrichtenauszug:',
                '{email_excerpt}',
                '',
                'Du kannst die vollständige E-Mail inklusive ggf. importierter Herstellerunterlagen direkt in der Beschaffungsakte einsehen und beantworten:',
                '{procurement_url}',
                '',
                '{signature}',
            ]),

            self::BROADCAST_RESOLVED => implode("\n", [
                'Hallo,',
                '',
                'die gemeldete Störung / Wartung wurde erfolgreich behoben:',
                '',
                'Betreff: {broadcast_title}',
                '',
                'Der Service steht ab sofort wieder regulär zur Verfügung.',
                '',
                '{signature}',
            ]),

            self::AUTH_PASSWORD_RESET => implode("\n", [
                'Hallo {recipient_name},',
                '',
                'für dein Benutzerkonto bei ServiceAnker ({username}) wurde das Zurücksetzen deines Kennworts angefordert.',
                '',
                'Bitte klicke auf den folgenden Link, um ein neues Kennwort festzulegen:',
                '{reset_url}',
                '',
                'Hinweis: Dieser Link ist aus Sicherheitsgründen {validity_hours} Stunden gültig.',
                'Falls du diese Anfrage nicht ausgelöst oder veranlasst hast, wende dich bitte an deinen Administrator oder ignoriere diese E-Mail. Dein Kennwort bleibt unverändert.',
                '',
                '{signature}',
            ]),
        };
    }

    /**
     * Gibt alle unterstützten Platzhalter und optionalen Bedingungsblöcke für den Editor zurück.
     *
     * @return list<array{key: string, token: string, label: string, isBlock: bool}>
     */
    public function placeholders(): array
    {
        $specific = match ($this) {
            self::TICKET_CREATED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => 'Name des Melders', 'isBlock' => false],
                ['key' => 'ticket_number', 'token' => '{ticket_number}', 'label' => 'Vorgangsnummer (z. B. INC#...)', 'isBlock' => false],
                ['key' => 'ticket_title', 'token' => '{ticket_title}', 'label' => 'Betreff des Tickets', 'isBlock' => false],
                ['key' => 'ticket_type', 'token' => '{ticket_type}', 'label' => 'Prozesstyp (Incident / Service Request)', 'isBlock' => false],
                ['key' => 'ticket_category', 'token' => '{ticket_category}', 'label' => 'Kategorie', 'isBlock' => false],
                ['key' => 'ticket_priority', 'token' => '{ticket_priority}', 'label' => 'Priorität', 'isBlock' => false],
                ['key' => 'ticket_status', 'token' => '{ticket_status}', 'label' => 'Aktueller Status', 'isBlock' => false],
            ],
            self::TICKET_ASSIGNED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => 'Name des Bearbeiters', 'isBlock' => false],
                ['key' => 'ticket_number', 'token' => '{ticket_number}', 'label' => 'Vorgangsnummer', 'isBlock' => false],
                ['key' => 'ticket_title', 'token' => '{ticket_title}', 'label' => 'Betreff des Tickets', 'isBlock' => false],
                ['key' => 'ticket_type', 'token' => '{ticket_type}', 'label' => 'Prozesstyp', 'isBlock' => false],
                ['key' => 'ticket_priority', 'token' => '{ticket_priority}', 'label' => 'Priorität', 'isBlock' => false],
                ['key' => 'ticket_status', 'token' => '{ticket_status}', 'label' => 'Status', 'isBlock' => false],
                ['key' => 'ticket_category', 'token' => '{ticket_category}', 'label' => 'Kategorie', 'isBlock' => false],
            ],
            self::TICKET_STATUS_CHANGED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => 'Name des Melders', 'isBlock' => false],
                ['key' => 'ticket_number', 'token' => '{ticket_number}', 'label' => 'Vorgangsnummer', 'isBlock' => false],
                ['key' => 'ticket_title', 'token' => '{ticket_title}', 'label' => 'Betreff des Tickets', 'isBlock' => false],
                ['key' => 'previous_status', 'token' => '{previous_status}', 'label' => 'Vorheriger Status', 'isBlock' => false],
                ['key' => 'new_status', 'token' => '{new_status}', 'label' => 'Neuer Status', 'isBlock' => false],
                ['key' => 'comment', 'token' => '{comment}', 'label' => 'Mitteilung des Service Desks', 'isBlock' => false],
                ['key' => 'resolution_summary', 'token' => '{resolution_summary}', 'label' => 'Dokumentierte Lösung', 'isBlock' => false],
                ['key' => 'sla_paused', 'token' => "{#sla_paused}\n...\n{/sla_paused}", 'label' => 'Bedingungsblock: nur wenn SLA pausiert', 'isBlock' => true],
                ['key' => 'comment_block', 'token' => "{#comment}\nMitteilung:\n{comment}\n{/comment}", 'label' => 'Bedingungsblock: nur wenn Kommentar vorhanden', 'isBlock' => true],
                ['key' => 'resolution_block', 'token' => "{#resolution_summary}\nLösung:\n{resolution_summary}\n{/resolution_summary}", 'label' => 'Bedingungsblock: nur wenn Lösung dokumentiert', 'isBlock' => true],
            ],
            self::TICKET_TRANSFERRED => [
                ['key' => 'target_center_name', 'token' => '{target_center_name}', 'label' => 'Ziel-Service-Center', 'isBlock' => false],
                ['key' => 'source_center_name', 'token' => '{source_center_name}', 'label' => 'Quell-Service-Center', 'isBlock' => false],
                ['key' => 'ticket_number', 'token' => '{ticket_number}', 'label' => 'Vorgangsnummer', 'isBlock' => false],
                ['key' => 'ticket_title', 'token' => '{ticket_title}', 'label' => 'Betreff des Tickets', 'isBlock' => false],
                ['key' => 'ticket_priority', 'token' => '{ticket_priority}', 'label' => 'Priorität', 'isBlock' => false],
                ['key' => 'ticket_status', 'token' => '{ticket_status}', 'label' => 'Aktueller Status', 'isBlock' => false],
                ['key' => 'transfer_reason', 'token' => '{transfer_reason}', 'label' => 'Übergabenotiz / Begründung', 'isBlock' => false],
            ],
            self::TICKET_CSAT_SURVEY => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => 'Name des Melders', 'isBlock' => false],
                ['key' => 'ticket_number', 'token' => '{ticket_number}', 'label' => 'Vorgangsnummer', 'isBlock' => false],
                ['key' => 'ticket_title', 'token' => '{ticket_title}', 'label' => 'Betreff des Tickets', 'isBlock' => false],
                ['key' => 'feedback_url', 'token' => '{feedback_url}', 'label' => 'Persönlicher Feedback-Link', 'isBlock' => false],
            ],
            self::SLA_WARNING,
            self::SLA_BREACHED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => 'Name des Empfängers', 'isBlock' => false],
                ['key' => 'ticket_number', 'token' => '{ticket_number}', 'label' => 'Vorgangsnummer', 'isBlock' => false],
                ['key' => 'ticket_title', 'token' => '{ticket_title}', 'label' => 'Betreff des Tickets', 'isBlock' => false],
                ['key' => 'ticket_priority', 'token' => '{ticket_priority}', 'label' => 'Priorität', 'isBlock' => false],
                ['key' => 'sla_profile_name', 'token' => '{sla_profile_name}', 'label' => 'Name des SLA-Profils', 'isBlock' => false],
                ['key' => 'consumed_percentage', 'token' => '{consumed_percentage}', 'label' => 'Verbrauchte SLA-Zeit in Prozent', 'isBlock' => false],
                ['key' => 'elapsed_time', 'token' => '{elapsed_time}', 'label' => 'Verbrauchte Geschäftszeit', 'isBlock' => false],
                ['key' => 'remaining_time', 'token' => '{remaining_time}', 'label' => 'Verbleibende Geschäftszeit', 'isBlock' => false],
            ],
            self::PROCUREMENT_GATE_ASSIGNED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => 'Name des Prüfers', 'isBlock' => false],
                ['key' => 'request_number', 'token' => '{request_number}', 'label' => 'Vorgangsnummer (APP#...)', 'isBlock' => false],
                ['key' => 'application_name', 'token' => '{application_name}', 'label' => 'Name der Anwendung', 'isBlock' => false],
                ['key' => 'vendor_name', 'token' => '{vendor_name}', 'label' => 'Hersteller / Anbieter', 'isBlock' => false],
                ['key' => 'stage_title', 'token' => '{stage_title}', 'label' => 'Prüfphase', 'isBlock' => false],
                ['key' => 'gate_title', 'token' => '{gate_title}', 'label' => 'Prüf-Gate', 'isBlock' => false],
                ['key' => 'gate_status', 'token' => '{gate_status}', 'label' => 'Gate-Status', 'isBlock' => false],
                ['key' => 'requester_name', 'token' => '{requester_name}', 'label' => 'Antragsteller', 'isBlock' => false],
                ['key' => 'gate_url', 'token' => '{gate_url}', 'label' => 'Direktlink zum Prüf-Gate', 'isBlock' => false],
            ],
            self::PROCUREMENT_CLARIFICATION_REQUESTED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => 'Name des Antragstellers', 'isBlock' => false],
                ['key' => 'request_number', 'token' => '{request_number}', 'label' => 'Vorgangsnummer', 'isBlock' => false],
                ['key' => 'application_name', 'token' => '{application_name}', 'label' => 'Name der Anwendung', 'isBlock' => false],
                ['key' => 'stage_title', 'token' => '{stage_title}', 'label' => 'Prüfphase', 'isBlock' => false],
                ['key' => 'gate_title', 'token' => '{gate_title}', 'label' => 'Prüf-Gate', 'isBlock' => false],
                ['key' => 'requested_by_name', 'token' => '{requested_by_name}', 'label' => 'Fragender Prüfer', 'isBlock' => false],
                ['key' => 'question', 'token' => '{question}', 'label' => 'Rückfrage-Text', 'isBlock' => false],
                ['key' => 'gate_url', 'token' => '{gate_url}', 'label' => 'Direktlink zum Prüf-Gate', 'isBlock' => false],
            ],
            self::PROCUREMENT_CLARIFICATION_ANSWERED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => 'Name des Prüfers', 'isBlock' => false],
                ['key' => 'request_number', 'token' => '{request_number}', 'label' => 'Vorgangsnummer', 'isBlock' => false],
                ['key' => 'application_name', 'token' => '{application_name}', 'label' => 'Name der Anwendung', 'isBlock' => false],
                ['key' => 'gate_title', 'token' => '{gate_title}', 'label' => 'Prüf-Gate', 'isBlock' => false],
                ['key' => 'requester_name', 'token' => '{requester_name}', 'label' => 'Antragsteller', 'isBlock' => false],
                ['key' => 'question', 'token' => '{question}', 'label' => 'Ursprüngliche Rückfrage', 'isBlock' => false],
                ['key' => 'answer', 'token' => '{answer}', 'label' => 'Antwort des Antragstellers', 'isBlock' => false],
                ['key' => 'gate_url', 'token' => '{gate_url}', 'label' => 'Direktlink zum Prüf-Gate', 'isBlock' => false],
            ],
            self::PROCUREMENT_COMPLETED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => 'Name des Antragstellers', 'isBlock' => false],
                ['key' => 'request_number', 'token' => '{request_number}', 'label' => 'Vorgangsnummer', 'isBlock' => false],
                ['key' => 'application_name', 'token' => '{application_name}', 'label' => 'Name der Anwendung', 'isBlock' => false],
                ['key' => 'vendor_name', 'token' => '{vendor_name}', 'label' => 'Hersteller / Anbieter', 'isBlock' => false],
                ['key' => 'procurement_status', 'token' => '{procurement_status}', 'label' => 'Status', 'isBlock' => false],
                ['key' => 'conditions_text', 'token' => '{conditions_text}', 'label' => 'Verbindliche Auflagen', 'isBlock' => false],
                ['key' => 'procurement_url', 'token' => '{procurement_url}', 'label' => 'Direktlink zum Vorgang', 'isBlock' => false],
            ],
            self::PROCUREMENT_COMPLETED_DISTRIBUTION => [
                ['key' => 'request_number', 'token' => '{request_number}', 'label' => 'Vorgangsnummer', 'isBlock' => false],
                ['key' => 'application_name', 'token' => '{application_name}', 'label' => 'Name der Anwendung', 'isBlock' => false],
                ['key' => 'vendor_name', 'token' => '{vendor_name}', 'label' => 'Hersteller / Anbieter', 'isBlock' => false],
                ['key' => 'procurement_status', 'token' => '{procurement_status}', 'label' => 'Status', 'isBlock' => false],
                ['key' => 'requester_name', 'token' => '{requester_name}', 'label' => 'Antragsteller', 'isBlock' => false],
                ['key' => 'conditions_text', 'token' => '{conditions_text}', 'label' => 'Verbindliche Auflagen', 'isBlock' => false],
                ['key' => 'procurement_url', 'token' => '{procurement_url}', 'label' => 'Direktlink zum Vorgang', 'isBlock' => false],
            ],
            self::PROCUREMENT_REJECTED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => 'Name des Antragstellers', 'isBlock' => false],
                ['key' => 'request_number', 'token' => '{request_number}', 'label' => 'Vorgangsnummer', 'isBlock' => false],
                ['key' => 'application_name', 'token' => '{application_name}', 'label' => 'Name der Anwendung', 'isBlock' => false],
                ['key' => 'vendor_name', 'token' => '{vendor_name}', 'label' => 'Hersteller / Anbieter', 'isBlock' => false],
                ['key' => 'procurement_status', 'token' => '{procurement_status}', 'label' => 'Status', 'isBlock' => false],
                ['key' => 'rejection_reason', 'token' => '{rejection_reason}', 'label' => 'Begründung / Kommentar', 'isBlock' => false],
                ['key' => 'procurement_url', 'token' => '{procurement_url}', 'label' => 'Direktlink zum Vorgang', 'isBlock' => false],
            ],
            self::PROCUREMENT_SLA_ESCALATION => [
                ['key' => 'request_number', 'token' => '{request_number}', 'label' => 'Vorgangsnummer', 'isBlock' => false],
                ['key' => 'request_title', 'token' => '{request_title}', 'label' => 'Titel des Antrags', 'isBlock' => false],
                ['key' => 'level_title', 'token' => '{level_title}', 'label' => 'Eskalationsstufe', 'isBlock' => false],
                ['key' => 'stage_title', 'token' => '{stage_title}', 'label' => 'Prüfphase', 'isBlock' => false],
                ['key' => 'gate_title', 'token' => '{gate_title}', 'label' => 'Prüf-Gate', 'isBlock' => false],
                ['key' => 'application_name', 'token' => '{application_name}', 'label' => 'Name der Anwendung', 'isBlock' => false],
                ['key' => 'vendor_name', 'token' => '{vendor_name}', 'label' => 'Hersteller', 'isBlock' => false],
                ['key' => 'elapsed_time', 'token' => '{elapsed_time}', 'label' => 'Verbrauchte Zeit', 'isBlock' => false],
                ['key' => 'consumed_percentage', 'token' => '{consumed_percentage}', 'label' => 'Zeitverbrauch in Prozent', 'isBlock' => false],
                ['key' => 'remaining_time', 'token' => '{remaining_time}', 'label' => 'Verbleibende Zeit', 'isBlock' => false],
                ['key' => 'due_at', 'token' => '{due_at}', 'label' => 'Fristablauf', 'isBlock' => false],
                ['key' => 'procurement_url', 'token' => '{procurement_url}', 'label' => 'Direktlink zum Vorgang', 'isBlock' => false],
            ],
            self::PROCUREMENT_EMAIL_RECEIVED => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => 'Name des Empfängers', 'isBlock' => false],
                ['key' => 'request_number', 'token' => '{request_number}', 'label' => 'Vorgangsnummer (APP#...)', 'isBlock' => false],
                ['key' => 'application_name', 'token' => '{application_name}', 'label' => 'Name der Anwendung', 'isBlock' => false],
                ['key' => 'vendor_name', 'token' => '{vendor_name}', 'label' => 'Hersteller / Anbieter', 'isBlock' => false],
                ['key' => 'sender_email', 'token' => '{sender_email}', 'label' => 'Absender-E-Mail-Adresse', 'isBlock' => false],
                ['key' => 'sender_display', 'token' => '{sender_display}', 'label' => 'Absender (Name & E-Mail)', 'isBlock' => false],
                ['key' => 'email_subject', 'token' => '{email_subject}', 'label' => 'Betreff der eingegangenen E-Mail', 'isBlock' => false],
                ['key' => 'email_excerpt', 'token' => '{email_excerpt}', 'label' => 'Auszug der E-Mail-Nachricht', 'isBlock' => false],
                ['key' => 'gate_title', 'token' => "{#gate_title}\nPrüf-Gate: {gate_title}\n{/gate_title}", 'label' => 'Bedingungsblock: verknüpftes Prüf-Gate', 'isBlock' => true],
                ['key' => 'attachments_info', 'token' => "{#attachments_info}\nAnhänge: {attachments_info}\n{/attachments_info}", 'label' => 'Bedingungsblock: importierte Dateianhänge', 'isBlock' => true],
                ['key' => 'procurement_url', 'token' => '{procurement_url}', 'label' => 'Direktlink zur Beschaffungsakte', 'isBlock' => false],
            ],
            self::BROADCAST_RESOLVED => [
                ['key' => 'broadcast_title', 'token' => '{broadcast_title}', 'label' => 'Titel der Störung / Wartung', 'isBlock' => false],
            ],
            self::AUTH_PASSWORD_RESET => [
                ['key' => 'recipient_name', 'token' => '{recipient_name}', 'label' => 'Name des Benutzers', 'isBlock' => false],
                ['key' => 'username', 'token' => '{username}', 'label' => 'Benutzername', 'isBlock' => false],
                ['key' => 'reset_url', 'token' => '{reset_url}', 'label' => 'Sicherheitslink zum Zurücksetzen', 'isBlock' => false],
                ['key' => 'validity_hours', 'token' => '{validity_hours}', 'label' => 'Gültigkeitsdauer in Stunden', 'isBlock' => false],
            ],
        };

        $specific[] = [
            'key'     => 'signature',
            'token'   => '{signature}',
            'label'   => 'Service-Center-Signatur & globaler Disclaimer (Fallback: Standard-Fußzeile)',
            'isBlock' => false,
        ];

        return $specific;
    }

    public function defaultSignatureFallback(): string
    {
        return match ($this->categoryKey()) {
            'sla'         => "-- \nServiceAnker Automatisierte SLA-Überwachung",
            'procurement' => "-- \nServiceAnker IT-Governance & Anwendungsbeschaffung",
            default       => "-- \nServiceAnker IT Service Desk",
        };
    }
}
