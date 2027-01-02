<?php
declare(strict_types=1);

/**
 * Übersetzungen der ITIL-Standardrollen und aller 136 granularen RBAC-Berechtigungen
 * nach technischem Slug (DE, F-074).
 * Custom-Rollen und benutzerdefinierte Berechtigungen greifen automatisch auf ihre DB-Texte zurück.
 */
return [
    'roles' => [
        'requester' => [
            'name'        => 'Melder / Endanwender (Requester)',
            'description' => 'Erstellt Incidents und Service Requests im Self-Service-Portal und verfolgt eigene Tickets.',
        ],
        'agent' => [
            'name'        => 'Bearbeiter (Service Desk Agent)',
            'description' => 'Bearbeitet Incidents und Service Requests, pflegt Assets (CMDB) und verfasst interne Notizen.',
        ],
        'teamlead' => [
            'name'        => 'Teamleiter / Service Owner',
            'description' => 'Steuert Ticket-Zuweisungen, überwacht Team-SLAs, koordiniert Major Incidents und sieht KPIs.',
        ],
        'approver' => [
            'name'        => 'Genehmiger / CAB-Mitglied (Approver)',
            'description' => 'Prüft und entscheidet über Freigabeanträge bei Service Requests und Infrastruktur-Changes.',
        ],
        'revisor' => [
            'name'        => 'IT-Revisor (Prüfer)',
            'description' => 'Schreibgeschützter Vollzugriff auf Audit-Logs, Berichte, SLA-Kennzahlen und Compliance-Nachweise.',
        ],
        'asset_manager' => [
            'name'        => 'Asset Manager',
            'description' => 'CMDB- und Asset-Lifecycle-Verwaltung.',
        ],
        'admin' => [
            'name'        => 'Systemadministrator',
            'description' => 'Vollzugriff auf Systemkonfiguration, Rollen, Module, Schnittstellen und Governance.',
        ],
    ],
    'permissions' => [
        // Ticket-Modul & Kategorien
        'ticket__create'                     => 'Neue Incidents und Service Requests erstellen',
        'ticket__view__own'                  => 'Eigene gemeldete Tickets einsehen',
        'ticket__view__all'                  => 'Alle Tickets im System einsehen',
        'ticket__work'                       => 'Tickets bearbeiten, Status ändern und interne Notizen verfassen',
        'ticket__assign'                     => 'Tickets Agenten oder Gruppen zuweisen',
        'ticket__link_master'                => 'Incidents zu Master/Child-Tickets bündeln',
        'ticket__transfer_center'            => 'Tickets an ein anderes Service-Center verschieben/übertragen',
        'ticket__reclassify'                 => 'Tickets zwischen Störung (Incident) und Service-Anfrage umklassifizieren',
        'ticket__collaborate'                => 'Weitere Personen, Gruppen, IRM-Stellen oder Service-Center zur Zuarbeit an Tickets hinzuziehen',
        'ticket__approval__request'          => 'Ad-hoc-Genehmigungen während der Ticketbearbeitung anfordern und offene Anfragen stornieren',
        'ticket__email__send'                => 'Verfassen und Versenden von E-Mails aus Incidents und Requests an Melder und Dritte',
        'template__use'                      => 'Vorlagen für Incidents und Service Requests anwenden',
        'category__view'                     => 'Kategorien und Service-Center-Zuordnungen einsehen',
        'category__manage'                   => 'Kategorien zentral verwalten, Service-Center zuweisen und sortieren',
        'user__deputies__manage'             => 'Eigene Stellvertreter für Freigaben und Genehmigungsworkflows verwalten',

        // Approval & SLA
        'approval__decide'                   => 'Service Requests und Changes genehmigen oder ablehnen',
        'approval__override'                 => 'Übergeordnete Freigabe und Entscheidung fremder Genehmigungen, Prüf-Gates und Rezertifizierungen mit Pflichtbegründung (Vier-Augen-Prinzip)',
        'sla__override'                      => 'SLA-Profil oder Priorität mit Pflichtbegründung übersteuern',

        // Change Management
        'change__view'                       => 'Zugriff auf Change-Übersicht, Change-Kalender und Change-Details',
        'change__create'                     => 'Erstellen und Einreichen von Change Requests (RfC)',
        'change__edit'                       => 'Bearbeiten von Change Requests, Zuweisungen, Kommentaren, Anhängen, Teilaufgaben und E-Mails',
        'change__approve'                    => 'Genehmigen und Ablehnen von Change Requests im CAB- und Workflow-Freigabeprozess',
        'change__implement'                  => 'Durchführung, Phasenwechsel und Post-Implementation Review (PIR) von Changes',
        'change__manage'                     => 'Verwaltung von Ausbringungstypen, Change-Vorlagen und Notfall-Eskalationen',
        'change__approve_emergency'          => 'Eil- und Nachtrags-Freigabe für Notfallpatches (Emergency Patches)',

        // Problem Management
        'problem__view'                      => 'Problem-Tickets und Ursachenanalysen einsehen',
        'problem__create'                    => 'Neue Problem-Tickets erstellen',
        'problem__edit'                      => 'Problem-Tickets und RCA bearbeiten',
        'problem__broadcast'                 => 'Workaround an verknüpfte Incidents verteilen',
        'problem__link_incident'             => 'Incidents mit Problems verknüpfen und lösen',
        'problem__close'                     => 'Problem-Tickets schließen',
        'problem__delete'                    => 'Problem-Tickets unwiderruflich löschen',
        'problem__manage'                    => 'Problem-Management vollumfänglich verwalten',

        // Major Incident Management
        'major_incident__view'               => 'Major Incidents und War-Rooms einsehen',
        'major_incident__declare'            => 'Incidents zu Major Incidents hochstufen',
        'major_incident__contribute'         => 'Im War-Room mitwirken und Timeline-Einträge verfassen',
        'major_incident__broadcast'          => 'Stakeholder-Broadcasts versenden',
        'major_incident__manage'             => 'Major Incident Management und Swarm-Teams koordinieren',
        'major_incident__close'              => 'Major Incidents beenden und PIR freigeben',

        // Textbausteine & Makros
        'canned_response__view'              => 'Textbausteine (Canned Responses) einsehen',
        'canned_response__use'               => 'Textbausteine im Ticket-Editor und E-Mail-Composer verwenden',
        'canned_response__manage'            => 'Textbausteine erstellen, bearbeiten und löschen',
        'macro__view'                        => '1-Klick-Aktions-Makros und deren Aktionsketten einsehen',
        'macro__use'                         => '1-Klick-Aktions-Makros auf Tickets ausführen',
        'macro__manage'                      => '1-Klick-Aktions-Makros erstellen, bearbeiten und löschen',

        // CMDB, SACM & externe CMDB-Connectors
        'cmdb__view'                         => 'Configuration Items (Assets) und Abhängigkeiten einsehen',
        'cmdb__manage'                       => 'Configuration Items anlegen und bearbeiten',
        'cmdb__api_ingest'                   => 'CMDB Ingest-API für Discovery-Scanner nutzen',
        'cmdb__baseline_manage'              => 'Konfigurations-Baselines anlegen, einfrieren, freigeben und vergleichen',
        'cmdb__drift_view'                   => 'Erkannte Configuration Drifts und Abweichungen einsehen',
        'cmdb__drift_manage'                 => 'Erkannte Configuration Drifts auflösen, akzeptieren oder korrigieren',
        'cmdb__policy_manage'                => 'Configuration Health & Policy-Regeln verwalten und manuell ausführen',
        'cmdb__topology_view'                => 'Interaktive Topologie- und Blast-Radius-Karten einsehen',
        'cmdb__external__manage'             => 'Externe CMDB-Connectors verwalten und Credentials pflegen',
        'cmdb__external__sync'               => 'Manuelle CMDB-Synchronisation auslösen und Status prüfen',
        'cmdb__external__resolve_conflicts'  => 'CMDB-Attributkonflikte einsehen und auflösen',

        // Vertragsmanagement, Lizenzen (SAM) & Ausmusterung
        'contract__view'                     => 'Verträge und zugehörige Assets/Lizenzen einsehen',
        'contract__create'                   => 'Neue Verträge anlegen',
        'contract__edit'                     => 'Bestehende Verträge bearbeiten und verknüpfen',
        'contract__delete'                   => 'Verträge löschen',
        'contract__manage'                   => 'Vollständige Vertragsverwaltung',
        'contract__policy_manage'            => 'Vertrags-Health & Policy-Regeln verwalten und Audits manuell ausführen',
        'license__view'                      => 'Lizenzpools und Compliance-Dashboard einsehen',
        'license__assign'                    => 'Lizenzen an Benutzer oder CIs zuweisen oder entziehen',
        'license__manage'                    => 'Lizenzpools anlegen, bearbeiten und verwalten',
        'asset__dispose'                     => 'DIN 66399 Entsorgungsnachweis erfassen und Assets ausmustern',

        // Anwendungsbeschaffung & Software-Onboarding
        'procurement__create'                => 'Neue Anwendungsbeschaffung beantragen und eigene Anträge verfolgen',
        'procurement__view__all'             => 'Alle Beschaffungsdossiers und Prüfstände einsehen',
        'procurement__gate__decide'          => 'Zugewiesene Fachbereichs-Prüf-Gates (Architektur, ISB, DSB, Betriebsrat, Einkauf) bearbeiten und freigeben',
        'procurement__manage'                => 'Beschaffungsprozesse administrativ steuern, Gates neu zuweisen und Verfahren abschließen',
        'procurement__blueprint__manage'     => 'Prozess-Blueprints, Phasen, Prüf-Gates, Checklisten und Bedingungen im WebGUI-Designer konfigurieren',
        'procurement__gate__reopen'          => 'Bereits entschiedene Prüf-Gates begründet wiedereröffnen',
        'procurement__gate__adhoc'           => 'Ad-hoc Prüf-Gates zur Laufzeit in ein Beschaffungsverfahren einfügen',
        'procurement__clarification__request'=> 'Rückfragen und Nachbesserungs-Schleifen an Antragsteller stellen',
        'procurement__transition'            => '1-Klick Go-Live Transition (CMDB-CI, SAM-Vertrag, Lizenzpool & Rollout-Change) auslösen',
        'procurement__pdf__export'           => 'Vollständiges Beschaffungs- und Compliance-Dossier als PDF herunterladen',
        'procurement__email__send'           => 'E-Mails direkt aus Beschaffungsakten versenden, beantworten, weiterleiten und Hersteller-SLA-Pausen verwalten',
        'procurement__gate__assign'          => 'Prüf-Gates in Anwendungsbeschaffungsverfahren beliebigen Stellen, Rollen, Service-Centern oder Benutzern zuweisen oder umhängen',
        'procurement__reporting'             => 'Beschaffungs- & Prozess-Reporting einsehen, SLA-Kennzahlen analysieren und Exporte durchführen',

        // Wissensdatenbank, Deflection & KI/LLM
        'kb__view'                           => 'Wissensdatenbank-Artikel lesen',
        'kb__manage'                         => 'Wissensdatenbank-Artikel verfassen und veröffentlichen',
        'deflection__use'                    => 'Intelligente Einstiegssuche und Ticket-Deflection nutzen',
        'deflection__view'                   => 'Statistiken und Logs zur Ticket-Deflection einsehen',
        'llm_config__manage'                 => 'LLM-Konfiguration für Smart Search und Intent Detection verwalten',
        'llm_config__view'                   => 'LLM-Konfiguration und Test-Status einsehen',

        // Service-Statusseite
        'service_status__view'               => 'Statusseite, Wartungen und Störungen einsehen',
        'service_status__manage'             => 'Wartungsfenster, Status-Services und Broadcasts verwalten',

        // Identity & Rights Management (IRM)
        'irm__admin'                         => 'Vollzugriff: Stellenverwaltung, Sollkonzepte, Connector-Konfiguration, Queue-Einsicht',
        'irm__positions__manage'             => 'Organisatorische Stellen anlegen, pflegen und Mitarbeiter zuordnen',
        'irm__entitlements__manage'          => 'Berechtigungen an CIs und Soll-Matrix verwalten',
        'irm__ci__manage_entitlements'       => 'Soll-Matrix eigener CIs verwalten und Ausnahmen freigeben',
        'irm__certification__review'         => 'Periodische Rezertifizierungen (Access Reviews) durchführen',
        'irm__fulfillment__process'          => 'Manuelle Zuweisungs- und Entzugs-Aufträge bearbeiten',
        'irm__team__view_rights'             => 'Ist-Berechtigungen unterstellter Mitarbeiter einsehen',
        'irm__requests__approve_supervisor'  => 'Disziplinarische Freigabe von Berechtigungsanträgen',
        'irm__catalog__request'              => 'Berechtigungen über den Service-Katalog anfordern',
        'irm__target_systems__import'        => 'Zielsystem-Ist-Berechtigungen importieren und Vorlagen verwalten',
        'irm__audit__view'                   => 'Revisionssichere IRM-Auswertungen und Rezertifizierungs-Historie einsehen',
        'irm__reports__export'               => 'IRM-Berichte und Soll-Ist-Abweichungen exportieren',

        // SCIM, SSO & MFA
        'scim__manage'                       => 'SCIM 2.0 Identity Provisioning Schnittstelle, Tokens und Gruppen-Mappings verwalten',
        'scim__view'                         => 'SCIM Konfigurationen, Tokens und Bereitstellungs-Logs revisionssicher einsehen',
        'auth_security__manage'              => 'OIDC Single Sign-On und globale MFA-Richtlinien verwalten sowie MFA für Benutzer zurücksetzen',
        'auth_security__view'                => 'Sicherheitskonfigurationen und SSO/MFA-Audit-Logs revisionssicher einsehen',
        'user__self_mfa'                     => 'Eigenes Benutzerkonto mit TOTP-Zwei-Faktor-Authentifizierung verknüpfen und Recovery-Codes generieren',

        // Daten-Import & -Export
        'data__templates__manage'            => 'Import- und Export-Vorlagen für alle Bereiche verwalten',
        'data__policies__manage'             => 'Granulare Zielobjekt-Berechtigungsmatrix für Import, Export und Vorlagen je Rolle verwalten',
        'data__history__view'                => 'Verlauf und Prüfprotokolle aller Datenimporte einsehen',
        'data__cmdb__import'                 => 'Configuration Items und Inventardaten importieren',
        'data__cmdb__export'                 => 'Configuration Items und Inventardaten exportieren',
        'data__locations__import'            => 'Hierarchische Standorte, Gebäude, Etagen und Räume importieren',
        'data__locations__export'            => 'Hierarchische Standorte, Gebäude, Etagen und Räume exportieren',
        'data__irm__import'                  => 'Stellen und Berechtigungen (IRM) importieren',
        'data__irm__export'                  => 'Stellen und Berechtigungen (IRM) exportieren',
        'data__contracts__import'            => 'Verträge und Software-Lizenzen importieren',
        'data__contracts__export'            => 'Verträge und Software-Lizenzen exportieren',
        'data__users__import'                => 'Benutzer-Stammdaten und benutzerdefinierte Gruppen importieren (ohne 4AP-Eskalation)',
        'data__users__export'                => 'Benutzer-Stammdaten und benutzerdefinierte Gruppen exportieren (ohne Zugangsdaten)',
        'data__knowledge__import'            => 'Wissensdatenbank-Artikel importieren',
        'data__knowledge__export'            => 'Wissensdatenbank-Artikel exportieren',
        'data__service_desk__import'         => 'Service-Desk-Stammdaten (Kategorien, Textbausteine, Service-Center) importieren',
        'data__service_desk__export'         => 'Service-Desk-Stammdaten (Kategorien, Textbausteine, Service-Center) exportieren',

        // Reporting, CSAT, Webhooks & Audit
        'report__view'                       => 'KPI-Dashboards und SLA-Auswertungen einsehen',
        'report__export'                     => 'Berichte als CSV oder PDF exportieren',
        'csat__manage'                       => 'CSAT-Umfragen, globale Einstellungen und Fragebögen verwalten',
        'csat__view'                         => 'CSAT-KPIs, Feedback-Ergebnisse und Zufriedenheitsberichte einsehen',
        'webhook__manage'                    => 'Webhook-Abonnements pflegen, Inbound-API-Tokens verwalten, Webhook-Queue überwachen',
        'webhook__view'                      => 'Webhook-Konfigurationen, Logs und Queue-Status einsehen',
        'audit__view'                        => 'Revisionssicheren Audit-Trail durchsuchen und prüfen',
        'audit__view_ip'                     => 'Einsicht in ungekürzte IP-Adressen im Änderungsprotokoll und Revisions-Cockpit (Vier-Augen-Prinzip)',
        'template__view'                     => 'Vorlagen-Konfiguration und Änderungen einsehen',
        'service_center__view_all'           => 'Systemweiter Lesezugriff auf alle Service-Center',
        'mail_account__view'                 => 'Revisionssicherer Lesezugriff auf E-Mail-Postfächer',

        // System- & Benutzeradministration
        'user__view'                         => 'Benutzer- und Rollenverzeichnis einsehen',
        'user__manage'                       => 'Benutzer anlegen, bearbeiten, sperren und Rollen zuweisen',
        'role__manage'                       => 'Rollen und Berechtigungs-Matrix verwalten',
        'system__settings'                   => 'Systemkonfiguration, SLA-Profile, Feiertage und Workflows verwalten',
        'system__logs__view'                 => 'System-Logdateien unter storage/logs/ in der Web-GUI einsehen, durchsuchen und redaktiert herunterladen',
        'system__modules__manage'            => 'Module und Funktionsbereiche im Vier-Augen-Prinzip verwalten',
        'gdpr__execute'                      => 'DSGVO-Pseudonymisierung für Altdaten ausführen',
        'template__manage'                   => 'Ticket- und Service-Katalog-Vorlagen verwalten',
        'service_center__manage'             => 'Service-Center anlegen, bearbeiten und Agenten zuweisen',
        'mail_account__manage'               => 'E-Mail-Postfächer anlegen, bearbeiten und testen',
        'mail__manage'                       => 'Allgemeine Mailing-Administration, globale Limits & Templates verwalten',
        'mail_queue__manage'                 => 'Mail-Monitor: Ausstehende Queue-Mails erneut senden (Retry) oder abbrechen',
        'mail_monitor__view'                 => 'Mail-Monitor einsehen: Queue-Status und Ingest-Logs analysieren',
        'ldap__manage'                       => 'LDAP-Konfiguration und Gruppen-Mappings verwalten',
        'ldap__sync'                         => 'LDAP-Synchronisation manuell starten',
        'ldap__view'                         => 'LDAP-Konfiguration, Gruppen-Mappings und Sync-Historie einsehen',
        'ssl__manage'                        => 'SSL/TLS-Zertifikate und HTTPS-Erzwingung verwalten',
        'admin__database__manage'            => 'Externe Unternehmens-Datenbanken anbinden, Verbindungstests durchführen & Live-Migration starten',
        'user__notifications__manage'        => 'Eigene E-Mail-Benachrichtigungs-Präferenzen modular konfigurieren und Presets anwenden',
        'user__quick_links__manage'          => 'Eigene Topbar-Schnellzugriffe anlegen, sortieren und verwalten',
        'search__global'                     => 'Modulübergreifende Globale Suche in der Topbar nutzen',
        'cmdb__sbom__manage'                 => 'Software- und SBOM-Komponenten (CycloneDX/SPDX) sowie Schutzbedarf an CMDB-Assets pflegen',
        'vulnerability__view'                => 'Schwachstellen-Katalog (Advisories) und Findings der eigenen Service-Center einsehen',
        'vulnerability__view_own_assets'     => 'Findings an selbst verantworteten CMDB-Assets (Owner / Stelle) einsehen',
        'vulnerability__view_all'            => 'Unternehmensweite Übersicht über alle Schwachstellen-Findings einsehen',
        'vulnerability__manage'              => 'Schwachstellen-Findings anlegen, zuweisen, kommentieren, importieren und beheben',
        'vulnerability__triage'              => 'Advisories bewerten (Betroffen / Nicht betroffen), Shadow-IT zuordnen und Risiko-Überschreibungen dokumentieren',
        'vulnerability__exception__request'  => 'Risikoakzeptanzen, kompensierende Maßnahmen und False-Positives beantragen',
        'vulnerability__exception__approve'  => 'Risikoakzeptanzen und Ausnahmen im Vier-Augen-Prinzip freigeben oder ablehnen',
        'vulnerability__settings__manage'    => 'Remediation-SLAs, öffentliche Feeds, Scanner-Connectoren und Automationsregeln konfigurieren',
        'vulnerability__report'              => 'Schwachstellen-KPIs einsehen sowie Compliance-PDF- und CSV-Berichte exportieren',
        'location__view'                     => 'Standorte, Gebäude, Etagen und Räume einsehen',
        'location__manage'                   => 'Standorte, Gebäude, Etagen und Räume anlegen, bearbeiten, deaktivieren und löschen',
    ],
];
