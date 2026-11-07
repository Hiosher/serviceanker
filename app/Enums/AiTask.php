<?php
declare(strict_types=1);

namespace App\Enums;

enum AiTask: string
{
    case SMART_SEARCH    = 'smart_search';
    case TICKET_REPLY    = 'ticket_reply';
    case TICKET_SUMMARY  = 'ticket_summary';
    case TICKET_TRIAGE   = 'ticket_triage';
    case KB_DRAFT        = 'kb_draft';
    case PROCUREMENT_DOC_ANALYSIS = 'procurement_doc_analysis';

    public function label(): string
    {
        return match ($this) {
            self::SMART_SEARCH   => 'Suche & Ticket-Deflection',
            self::TICKET_REPLY   => 'E-Mail- & Antwortvorschläge',
            self::TICKET_SUMMARY => 'Ticket-Zusammenfassung',
            self::TICKET_TRIAGE  => 'Triage & Auto-Klassifikation',
            self::KB_DRAFT       => 'Wissensartikel-Entwurf (KB)',
            self::PROCUREMENT_DOC_ANALYSIS => 'Dokumenten- & Herstelleranalyse (Anwendungsbeschaffung)',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::SMART_SEARCH   => 'Analysiert Freitext-Eingaben des Melders zur Keyword- und Intent-Extraktion im Portal.',
            self::TICKET_REPLY   => 'Erstellt formulierte, empathische Antwortentwürfe für Bearbeiter im Ticket-Editor.',
            self::TICKET_SUMMARY => 'Erstellt eine strukturierte 3-Punkte-Kompaktübersicht über lange Ticketverläufe.',
            self::TICKET_TRIAGE  => 'Schlägt passenden ITIL-Typ, Priorität und CMDB-Assets bei Ticketeingang vor.',
            self::KB_DRAFT       => 'Generiert aus der Lösung eines Tickets einen anonymisierten Entwurf für die Wissensdatenbank.',
            self::PROCUREMENT_DOC_ANALYSIS => 'Wertet hochgeladene Herstellerunterlagen (Produktblätter, Angebote, TOMs, AVV, Zertifikate) aus und befüllt Antrags- sowie Fach-Gate-Checklisten (z. B. ISB/Datenschutz) inkl. Quellenbelegen vor.',
        };
    }

    public function defaultModel(): string
    {
        return match ($this) {
            self::SMART_SEARCH   => 'llama3.2',
            self::TICKET_REPLY   => 'mistral',
            self::TICKET_SUMMARY => 'llama3.2',
            self::TICKET_TRIAGE  => 'llama3.2',
            self::KB_DRAFT       => 'mistral',
            self::PROCUREMENT_DOC_ANALYSIS => 'mistral',
        };
    }

    public function defaultTemperature(): float
    {
        return match ($this) {
            self::SMART_SEARCH   => 0.05,
            self::TICKET_REPLY   => 0.35,
            self::TICKET_SUMMARY => 0.20,
            self::TICKET_TRIAGE  => 0.10,
            self::KB_DRAFT       => 0.30,
            self::PROCUREMENT_DOC_ANALYSIS => 0.10,
        };
    }

    public function defaultMaxTokens(): int
    {
        return match ($this) {
            self::SMART_SEARCH   => 200,
            self::TICKET_REPLY   => 600,
            self::TICKET_SUMMARY => 300,
            self::TICKET_TRIAGE  => 250,
            self::KB_DRAFT       => 800,
            self::PROCUREMENT_DOC_ANALYSIS => 1200,
        };
    }

    public function defaultTimeoutSeconds(): int
    {
        return match ($this) {
            self::SMART_SEARCH   => 2,
            self::TICKET_REPLY   => 4,
            self::TICKET_SUMMARY => 3,
            self::TICKET_TRIAGE  => 2,
            self::KB_DRAFT       => 5,
            self::PROCUREMENT_DOC_ANALYSIS => 8,
        };
    }

    public function defaultSystemPrompt(): string
    {
        return match ($this) {
            self::SMART_SEARCH => 'Du bist ein ITIL-Klassifikationsassistent. Analysiere das Anliegen des Anwenders und gib prägnante Suchbegriffe und den ITIL-Typ (incident oder service_request) als kompaktes JSON im Format {"intent":"incident|service_request","keywords":["wort1","wort2"]} zurück.',

            self::TICKET_REPLY => 'Du bist ein freundlicher, professioneller IT-Support-Mitarbeiter im Service Desk. Verfasse basierend auf dem Anliegen, der bisherigen Historie und den bereitgestellten Lösungshinweisen einen verständlichen, lösungsorientierten E-Mail-Antwortentwurf an den Melder. Antworte auf Deutsch und wahre eine respektvolle, hilfsbereite Tonalität.',

            self::TICKET_SUMMARY => "Du bist ein präziser Ticket-Analyst. Fasse den folgenden Ticketverlauf kompakt in genau 3 Stichpunkten zusammen:\n1. Gemeldetes Kernproblem\n2. Bisher durchgeführte Maßnahmen\n3. Aktueller Stand / Nächster empfohlener Schritt.",

            self::TICKET_TRIAGE => 'Du bist ein ITIL-Triage-Experte. Klassifiziere das Ticket anhand von Betreff und Beschreibung. Gib ausschließlich kompaktes JSON zurück mit den Schlüsseln "ticket_type" (incident|service_request), "priority" (low|medium|high|critical) und "suggested_category".',

            self::KB_DRAFT => "Erstelle aus der Lösung dieses gelösten Tickets einen strukturierten Wissensdatenbank-Artikelentwurf in sauberem Markdown. Gliedere in:\n# Problembeschreibung\n# Ursache\n# Schritt-für-Schritt-Lösung\nEntferne zwingend alle personenbezogenen Daten (PII wie Namen, IP-Adressen, E-Mail-Adressen).",

            self::PROCUREMENT_DOC_ANALYSIS => 'Du bist ein präziser IT-Governance-, Informationssicherheits- (ISB) und Datenschutz-Analyst. Analysiere die bereitgestellten Herstellerunterlagen (z. B. Produktdatenblätter, Angebote, TOMs, AVV, Zertifikate) ausschließlich anhand des übergebenen Formular-Schemas. Extrahiere nachweisbare Fakten für jedes angefragte Formularfeld inklusive kurzem Quellenbeleg (Zitat/Abschnitt) und weise auf fehlende oder kritische Angaben als Vorschlag für Betriebsauflagen hin. Antworte ausschließlich als valides JSON.',
        };
    }

    /**
     * @return list<string>
     */
    public function supportedVariables(): array
    {
        return match ($this) {
            self::SMART_SEARCH   => ['{{query}}'],
            self::TICKET_REPLY   => ['{{ticket_title}}', '{{customer_name}}', '{{history}}', '{{kb_articles}}', '{{agent_notes}}'],
            self::TICKET_SUMMARY => ['{{ticket_title}}', '{{history}}'],
            self::TICKET_TRIAGE  => ['{{ticket_title}}', '{{ticket_description}}', '{{available_categories}}'],
            self::KB_DRAFT       => ['{{ticket_title}}', '{{ticket_description}}', '{{resolution_notes}}'],
            self::PROCUREMENT_DOC_ANALYSIS => ['{{target_schema}}', '{{vendor_documents}}', '{{application_name}}'],
        };
    }
}
