<?php
declare(strict_types=1);

namespace App\Enums;

enum SystemModule: string
{
    case TICKETING         = 'ticketing';
    case CHANGE_MANAGEMENT = 'change_management';
    case CMDB              = 'cmdb';
    case IRM               = 'irm';
    case KNOWLEDGE_BASE    = 'knowledge_base';
    case REPORTING_CSAT    = 'reporting_csat';
    case STATUS_PAGE       = 'status_page';
    case AI_ASSISTANT      = 'ai_assistant';
    case PROBLEM_MANAGEMENT = 'problem_management';
    case MAJOR_INCIDENTS    = 'major_incidents';
    case CANNED_RESPONSES_MACROS = 'canned_responses_macros';
    case CONTRACT_AND_LICENSE_MANAGEMENT = 'contract_and_license_management';
    case APP_PROCUREMENT   = 'app_procurement';
    case SCIM = 'scim';
    case SELF_SERVICE_ORDERS = 'self_service_orders';

    public function label(): string
    {
        return match ($this) {
            self::TICKETING          => 'Incident- & Request-Management',
            self::CHANGE_MANAGEMENT  => 'Enterprise Change Management',
            self::CMDB               => 'CMDB & Inventarverwaltung',
            self::IRM                => 'Identity & Rights Management (IRM)',
            self::KNOWLEDGE_BASE     => 'Wissensdatenbank (Knowledge Base)',
            self::REPORTING_CSAT     => 'Berichte, Kennzahlen & CSAT',
            self::STATUS_PAGE        => 'Systemstatus & Dienstüberwachung',
            self::AI_ASSISTANT       => 'Künstliche Intelligenz & LLM-Assistenz',
            self::PROBLEM_MANAGEMENT => 'Problem Management & Ursachenanalyse (RCA)',
            self::MAJOR_INCIDENTS    => 'Major Incident Management & Live-War-Room',
            self::CANNED_RESPONSES_MACROS => 'Textbausteine & Aktions-Makros',
            self::CONTRACT_AND_LICENSE_MANAGEMENT => 'IT-Vertragsmanagement & Lizenz-Compliance (SAM)',
            self::APP_PROCUREMENT    => 'Anwendungsbeschaffung & Software-Onboarding',
            self::SCIM               => 'SCIM 2.0 Identity Provisioning',
            self::SELF_SERVICE_ORDERS => 'Self-Service-Aufträge & Anträge',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::TICKETING          => 'Erfassung und Bearbeitung von Störungen, Serviceanfragen, SLAs und eingehendem Ticket-E-Mail-Abruf.',
            self::CHANGE_MANAGEMENT  => 'Planung, CAB-Genehmigungen und Ausbringung von Changes inkl. Change-Kalender.',
            self::CMDB               => 'Verwaltung von Configuration Items (CIs), Beziehungen, QR-Codes und Discovery.',
            self::IRM                => 'Soll-Berechtigungskonzepte, Rezertifizierung, Ist-Imports und Provisionierungs-Queue.',
            self::KNOWLEDGE_BASE     => 'Artikel- und FAQ-Verwaltung zur Lösungsfindung und Ticket-Deflection.',
            self::REPORTING_CSAT     => 'Statistische Kennzahlen, Kundenzufriedenheitsbefragungen und Revisions-Cockpit.',
            self::STATUS_PAGE        => 'Öffentliche und interne Dienststatusanzeige für IT-Services und Wartungsfenster.',
            self::AI_ASSISTANT       => 'Task-basierte Sprachmodelle für Suche, Mail-Antworten, Ticket-Zusammenfassungen und Triage.',
            self::PROBLEM_MANAGEMENT => 'Bündelung wiederkehrender Incidents, strukturierte 5-Why-Ursachenanalyse, KEDB-Kopplung und Workaround-Broadcasting.',
            self::MAJOR_INCIDENTS    => 'Krisen-Workflow für Großstörungen (P1), Incident-Swarming, Stakeholder-Broadcasts und sekundengenauer Live-War-Room.',
            self::CANNED_RESPONSES_MACROS => 'Wiederverwendbare Antwortvorlagen mit dynamischen Platzhaltern (/Shortcut) sowie 1-Klick-Aktionsketten für die Ticketbearbeitung.',
            self::CONTRACT_AND_LICENSE_MANAGEMENT => 'Wartungs-, Leasing- und SaaS-Verträge mit automatischem Fristen-Monitor (90/60/30 Tage), Software-Lizenz-Cockpit und DIN-66399-Ausmusterungsnachweisen.',
            self::APP_PROCUREMENT    => 'Mehrphasiges Software-Onboarding mit flexiblem GUI-Blueprint-Designer, parallelen Fach-Gates (ISB, Datenschutz, Architektur, Einkauf), KI-Dokumentenauswertung (TOMs/AVV), 1-Klick-Transition und PDF-Freigabedossier.',
            self::SCIM               => 'Standardisierte REST-API (RFC 7643 / 7644) zur automatisierten Benutzer- und Gruppenbereitstellung aus Cloud-IdPs (Entra ID, Okta).',
            self::SELF_SERVICE_ORDERS => 'Schlanke Auftragsansicht (/orders) für Endanwender bei inaktivem Ticketing: eigene Anträge und Berechtigungen, Genehmigungen und Bereitstellungs-Queue. Deaktivierbar, wenn Aufträge nicht genutzt werden.',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::TICKETING          => 'ticket',
            self::CHANGE_MANAGEMENT  => 'calendar',
            self::CMDB               => 'database',
            self::IRM                => 'shield',
            self::KNOWLEDGE_BASE     => 'book-open',
            self::REPORTING_CSAT     => 'bar-chart',
            self::STATUS_PAGE        => 'activity',
            self::AI_ASSISTANT       => 'sparkles',
            self::PROBLEM_MANAGEMENT => 'alert-octagon',
            self::MAJOR_INCIDENTS    => 'zap',
            self::CANNED_RESPONSES_MACROS => 'file-text',
            self::CONTRACT_AND_LICENSE_MANAGEMENT => 'briefcase',
            self::APP_PROCUREMENT    => 'layers',
            self::SCIM               => 'users',
            self::SELF_SERVICE_ORDERS => 'file-text',
        };
    }

    public function settingKey(): string
    {
        return 'module.' . $this->value . '.enabled';
    }

    public function envKey(): string
    {
        return 'MODULE_' . strtoupper($this->value) . '_ENABLED';
    }

    public function manualBasename(): string
    {
        return match ($this) {
            self::TICKETING                       => '01_ticketing.md',
            self::CHANGE_MANAGEMENT               => '02_change_management.md',
            self::CMDB                            => '03_cmdb.md',
            self::IRM                             => '04_irm.md',
            self::KNOWLEDGE_BASE                  => '05_knowledge_base.md',
            self::REPORTING_CSAT                  => '06_reporting_csat.md',
            self::STATUS_PAGE                     => '07_status_page.md',
            self::AI_ASSISTANT                    => '08_ai_assistant.md',
            self::PROBLEM_MANAGEMENT              => '09_problem_management.md',
            self::MAJOR_INCIDENTS                 => '10_major_incidents.md',
            self::CANNED_RESPONSES_MACROS         => '11_canned_responses_macros.md',
            self::CONTRACT_AND_LICENSE_MANAGEMENT => '12_contract_and_license_management.md',
            self::APP_PROCUREMENT                 => '13_app_procurement.md',
            self::SCIM                            => '14_scim.md',
            self::SELF_SERVICE_ORDERS             => '15_self_service_orders.md',
        };
    }

    public function userManualDocPath(): string
    {
        return 'modules/user/' . $this->manualBasename();
    }

    public function adminManualDocPath(): string
    {
        return 'modules/admin/' . $this->manualBasename();
    }
}
