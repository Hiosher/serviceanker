<?php
declare(strict_types=1);

/**
 * Zentrale deutsche Übersetzungen für alle 95 Backed Enums in App\Enums\* (F-074).
 */
return [
    'access_governance_entity_type' => [
        'label' => [
            'user'           => 'Benutzer',
            'role'           => 'Rolle',
            'group'          => 'Gruppe',
            'service_center' => 'Service-Center',
            'position'       => 'Organisatorische Stelle',
        ],
    ],
    'access_governance_finding_severity' => [
        'label' => [
            'critical' => 'Kritisch',
            'warning'  => 'Warnung',
            'info'     => 'Hinweis',
        ],
    ],
    'ai_task' => [
        'label' => [
            'smart_search' => 'Suche & Ticket-Deflection',
            'ticket_reply' => 'E-Mail- & Antwortvorschläge',
            'ticket_summary' => 'Ticket-Zusammenfassung',
            'ticket_triage' => 'Triage & Auto-Klassifikation',
            'kb_draft' => 'Wissensartikel-Entwurf (KB)',
            'procurement_doc_analysis'       => 'Dokumenten- & Herstelleranalyse (Anwendungsbeschaffung)',
            'vulnerability_advisory_summary' => 'Schwachstellen-Advisory-Zusammenfassung',
            'vulnerability_triage_draft'     => 'Schwachstellen-Triage-Entwurf',
        ],
        'description' => [
            'smart_search'                   => 'Analysiert Freitext-Eingaben des Melders zur Keyword- und Intent-Extraktion im Portal.',
            'ticket_reply'                   => 'Erstellt formulierte, empathische Antwortentwürfe für Bearbeiter im Ticket-Editor.',
            'ticket_summary'                 => 'Erstellt eine strukturierte 3-Punkte-Kompaktübersicht über lange Ticketverläufe.',
            'ticket_triage'                  => 'Schlägt passenden ITIL-Typ, Priorität und CMDB-Assets bei Ticketeingang vor.',
            'kb_draft'                       => 'Generiert aus der Lösung eines Tickets einen anonymisierten Entwurf für die Wissensdatenbank.',
            'procurement_doc_analysis'       => 'Wertet hochgeladene Herstellerunterlagen (Produktblätter, Angebote, TOMs, AVV, Zertifikate) aus und befüllt Antrags- sowie Fach-Gate-Checklisten (z. B. ISB/Datenschutz) inkl. Quellenbelegen vor.',
            'vulnerability_advisory_summary' => 'Fasst komplexe Schwachstellen-Advisories (CERT-Bund, CSAF, CVE) kompakt als unverbindlichen Management- und Workaround-Entwurf zusammen.',
            'vulnerability_triage_draft'     => 'Erstellt unverbindliche Betroffenheits- und Begründungsentwürfe (Human-in-the-Loop) anhand von Advisory- und CMDB-/SBOM-Treffern.',
        ],
    ],
    'application_deployment_model' => [
        'label' => [
            'saas' => 'Cloud / SaaS (Software-as-a-Service)',
            'on_premise' => 'On-Premise (Eigenes Rechenzentrum)',
            'hybrid' => 'Hybrid (Lokaler Server + Cloud-Dienste)',
            'desktop_client' => 'Lokale Arbeitsplatz-Software (Fat Client)',
            'mobile_app' => 'Mobile Applikation (iOS / Android)',
        ],
    ],
    'approval_status' => [
        'label' => [
            'pending' => 'Ausstehend',
            'approved' => 'Genehmigt',
            'rejected' => 'Abgelehnt',
            'cancelled' => 'Storniert',
        ],
    ],
    'broadcast_severity' => [
        'label' => [
            'info' => 'Information',
            'warning' => 'Warnung',
            'critical' => 'Kritisch (Großstörung)',
        ],
    ],
    'broadcast_status' => [
        'label' => [
            'scheduled' => 'Geplant (Wartung)',
            'investigating' => 'Wird untersucht',
            'identified' => 'Ursache identifiziert',
            'monitoring' => 'Beobachtung / Verifizierung',
            'resolved' => 'Behoben / Abgeschlossen',
        ],
    ],
    'change_category' => [
        'label' => [
            'release' => 'Release',
            'update' => 'Update',
            'maintenance' => 'Wartung',
            'emergency_patch' => 'Notfallpatch',
        ],
    ],
    'change_outcome' => [
        'label' => [
            'successful' => 'Erfolgreich durchgeführt',
            'successful_with_issues' => 'Erfolgreich mit Abweichungen',
            'failed_rolled_back' => 'Fehlgeschlagen (Rollback durchgeführt)',
            'cancelled' => 'Vor Durchführung abgebrochen',
        ],
    ],
    'change_phase' => [
        'label' => [
            'draft' => 'Entwurf',
            'submitted' => 'Eingereicht',
            'cab_review' => 'In Freigabeprüfung',
            'scheduled' => 'Eingeplant',
            'implementing' => 'In Durchführung',
            'pir_review' => 'Nachprüfung (PIR)',
            'completed' => 'Abgeschlossen',
            'rejected' => 'Abgelehnt',
            'cancelled' => 'Abgebrochen',
        ],
    ],
    'change_risk_level' => [
        'label' => [
            'low' => 'Niedrig',
            'medium' => 'Mittel',
            'high' => 'Hoch',
            'critical' => 'Kritisch',
        ],
    ],
    'change_target_type' => [
        'label' => [
            'cmdb_assets' => 'CMDB-Assets (1..n)',
            'deployment_type' => 'Ausbringungstyp',
        ],
    ],
    'ci_access_control_status' => [
        'label' => [
            'unknown' => 'Ungeprüft',
            'yes'     => 'Ja (hat Berechtigungssystem)',
            'no'      => 'Nein (kein Berechtigungssystem)',
        ],
        'short_label' => [
            'unknown' => 'Ungeprüft',
            'yes'     => 'Ja',
            'no'      => 'Nein',
        ],
    ],
    'ci_baseline_status' => [
        'label' => [
            'draft' => 'Entwurf',
            'approved' => 'Freigegeben',
            'active' => 'Aktiv',
            'superseded' => 'Abgelöst',
        ],
    ],
    'ci_drift_status' => [
        'label' => [
            'detected' => 'Erkannt (Offen)',
            'acknowledged' => 'In Prüfung',
            'accepted_as_baseline' => 'Als Baseline übernommen',
            'reverted' => 'Zurückgesetzt',
        ],
    ],
    'ci_drift_type' => [
        'label' => [
            'unauthorized_change' => 'Unautorisierte Änderung',
            'baseline_divergence' => 'Baseline-Abweichung',
            'missing_ci' => 'Fehlendes Asset',
        ],
    ],
    'ci_policy_rule_type' => [
        'label' => [
            'missing_owner'          => 'Fehlender Verantwortlicher',
            'missing_relationship'   => 'Keine CI-Beziehungen',
            'unlinked_contract'      => 'Fehlender Wartungsvertrag',
            'lifecycle_stale'        => 'Veralteter Lebenszyklus / Kein Sync',
            'inactive_owner'         => 'Inaktiver Verantwortlicher / Vakante Stelle',
            'missing_field'          => 'Fehlendes Pflichtfeld / Custom-Attribut',
            'missing_baseline'       => 'Fehlende freigegebene Baseline',
            'open_drift'             => 'Offener Configuration Drift',
            'unknown_access_control' => 'Ungeklärter Zugriffskontroll-Status',
            'exposed_critical_ci'    => 'Exponiertes / hochkritisches CI ohne Absicherung',
        ],
        'description' => [
            'missing_owner'          => 'Prüft, ob dem CI ein fachlicher oder technischer Verantwortlicher (Benutzer oder Stelle) zugeordnet ist.',
            'missing_relationship'   => 'Prüft, ob das CI mit mindestens einem anderen CI oder Service verknüpft ist.',
            'unlinked_contract'      => 'Prüft, ob für das CI mindestens ein aktiver Wartungs- oder Supportvertrag verknüpft ist.',
            'lifecycle_stale'        => 'Prüft, ob das CI seit mehr als der konfigurierten Tagesanzahl weder gepflegt noch synchronisiert wurde.',
            'inactive_owner'         => 'Prüft, ob zugeordnete Benutzer aktiv sind und zugeordnete Stellen mindestens einen aktiven Stelleninhaber haben.',
            'missing_field'          => 'Prüft, ob ein gewähltes Stammfeld oder Zusatzattribut am CI ausgefüllt ist.',
            'missing_baseline'       => 'Prüft, ob das CI in mindestens einer genehmigten oder aktiven Configuration Baseline erfasst ist.',
            'open_drift'             => 'Prüft, ob am CI unaufgelöste Konfigurationsabweichungen (Drifts) vorliegen.',
            'unknown_access_control' => 'Prüft, ob am CI bereits geklärt wurde, ob es ein Berechtigungssystem für Rezertifizierungen ist.',
            'exposed_critical_ci'    => 'Prüft, ob exponierte oder hochkritische CIs die definierten Mindest-Absicherungen erfüllen.',
        ],
    ],
    'ci_policy_severity' => [
        'label' => [
            'info' => 'Information',
            'warning' => 'Warnung',
            'critical' => 'Kritisch',
        ],
    ],
    'ci_relation_type' => [
        'label' => [
            'depends_on' => 'ist abhängig von (depends on)',
            'connects_to' => 'verbunden mit (connects to)',
            'runs_on' => 'läuft auf (runs on)',
            'installed_on' => 'installiert auf (installed on)',
            'backup_of' => 'Backup für (backup of)',
        ],
    ],
    'ci_status' => [
        'label' => [
            'operational' => 'In Betrieb',
            'degraded' => 'Eingeschränkt',
            'maintenance' => 'Wartung',
            'decommissioned' => 'Außer Betrieb',
        ],
    ],
    'ci_type' => [
        'label' => [
            'server' => 'Server',
            'workstation' => 'Arbeitsplatzrechner',
            'network' => 'Netzwerkkomponente',
            'software' => 'Software',
            'cloud_service' => 'Cloud-Dienst',
            'database' => 'Datenbank',
        ],
    ],
    'cmdb_conflict_status' => [
        'label' => [
            'open' => 'Offen',
            'resolved_local' => 'ServiceAnker gewinnt (Lokal)',
            'resolved_remote' => 'Quellsystem gewinnt (Remote)',
            'ignored' => 'Ignoriert',
        ],
    ],
    'cmdb_number_counter_scope' => [
        'label' => [
            'per_type' => 'Typ-eigener Zähler',
            'shared'   => 'Gemeinsamer Inventar-Zählerkreis',
        ],
    ],
    'cmdb_number_field' => [
        'label' => [
            'ci_number' => 'CI-Nummer',
            'asset_tag' => 'Inventarnummer',
        ],
    ],
    'cmdb_number_reset_period' => [
        'label' => [
            'never'   => 'Nie (fortlaufend)',
            'yearly'  => 'Jährlich',
            'monthly' => 'Monatlich',
        ],
    ],
    'cmdb_provider_type' => [
        'label' => [
            'idoit' => 'i-doit (JSON-RPC 2.0)',
            'snipeit' => 'Snipe-IT (REST API)',
            'generic_rest' => 'Generischer REST-Connector',
        ],
    ],
    'cmdb_queue_status' => [
        'label' => [
            'pending' => 'Ausstehend',
            'processing' => 'In Verarbeitung',
            'completed' => 'Erfolgreich übertragen',
            'failed' => 'Fehlgeschlagen',
            'conflict' => 'Konflikt',
        ],
    ],
    'cmdb_sync_mode' => [
        'label' => [
            'read_only' => 'Nur Lesen (Inbound-Sync)',
            'bidirectional' => 'Bidirektional (Inbound & Outbound Write-Back)',
        ],
    ],
    'cmdb_sync_status' => [
        'label' => [
            'synced' => 'Synchronisiert',
            'pending_writeback' => 'Ausstehender Write-Back',
            'conflict' => 'Synchronisationskonflikt',
            'error' => 'Fehlerhaft',
        ],
    ],
    'collision_mode' => [
        'label' => [
            'viewing' => 'betrachtet dieses Ticket',
            'typing' => 'verfasst gerade eine Antwort oder Statusänderung',
        ],
    ],
    'color_scheme' => [
        'label' => [
            'blue' => 'ServiceAnker Blau (Standard)',
            'teal' => 'Ozean & Petrol (Teal)',
            'emerald' => 'Smaragd & Natur (Emerald)',
            'indigo' => 'Königlich Indigo (Indigo)',
            'amber' => 'Bernstein & Kupfer (Amber)',
            'slate' => 'Schiefer & Monochrom (Slate)',
            'custom' => 'Eigenes Corporate-Design (Benutzerdefiniert)',
        ],
        'short_label' => [
            'blue' => 'Standard-Blau',
            'teal' => 'Ozean / Petrol',
            'emerald' => 'Smaragd',
            'indigo' => 'Indigo',
            'amber' => 'Bernstein / Kupfer',
            'slate' => 'Schiefer / Neutral',
            'custom' => 'Benutzerdefiniert',
        ],
        'description' => [
            'blue' => 'Klassisches, klares ITSM-Blau mit dunkelblauer Schiefer-Seitenleiste und kühler Schiefer-Typografie.',
            'teal' => 'Ruhige, augenschonende Petrol- und Meeresblautöne mit tiefdunkler Ozean-Typografie für den Schichtbetrieb.',
            'emerald' => 'Souveränes Smaragdgrün mit tiefdunkler Wald-Seitenleiste und harmonisch abgestimmter Natur-Typografie.',
            'indigo' => 'Modernes Indigo-Violett mit nachtblauer Seitenleiste und kontraststarker Indigo-Schiefer-Schrift.',
            'amber' => 'Warme Kupfer- und Bernsteinausprägung mit Anthrazit-Seitenleiste und warmer Espresso-Steingrau-Schrift.',
            'slate' => 'Zurückhaltendes, fast monochromes Graphit- und Schiefer-Schema für maximalen Inhaltsfokus.',
            'custom' => 'Getrennte Hell- & Dunkel-Farbkonfiguration (7 Kernfarben + 20 Feintuning-Tokens inkl. Flächen, Rahmen, Topbar & WCAG-Prüfung).',
        ],
    ],
    'dark_mode_mood' => [
        'label' => [
            'neutral' => 'Neutral-Anthrazit (Farbneutrales Dunkel)',
            'slate'   => 'Tief-Schiefer (Kühles Enterprise-Slate)',
            'tinted'  => 'Subtil markengetönt (Aus Akzentfarbe abgeleitet)',
        ],
        'description' => [
            'neutral' => 'Ausgewogene, farbneutra­le Anthrazit-Flächen – ideal für warme, rote, gelbe oder graue Markenfarben.',
            'slate'   => 'Klassische dunkle Schiefer-Flächen analog zum ServiceAnker-Standard-Dunkelmodus.',
            'tinted'  => 'Dunkle Flächen mit dezenter Einfärbung aus deiner Primär- und Sidebar-Farbe.',
        ],
    ],
    'brand_logo_display' => [
        'label' => [
            'logo_and_title' => 'Logo + Portalname nebeneinander',
            'logo_only'      => 'Nur Logo (Wortmarke – Portalname visuell ausblenden)',
        ],
        'description' => [
            'logo_and_title' => 'Zeigt das hochgeladene Symbol-Logo zusammen mit dem Portalnamen in Sidebar und Login.',
            'logo_only'      => 'Zeigt ausschließlich das hochgeladene Wortmarken-Logo (der Portalname bleibt für Screenreader & Browser-Tab aktiv).',
        ],
    ],
    'contract_status' => [
        'label' => [
            'active' => 'Aktiv',
            'terminating' => 'In Kündigung',
            'expired' => 'Abgelaufen',
            'cancelled' => 'Gekündigt',
        ],
    ],
    'contract_type' => [
        'label' => [
            'maintenance' => 'Wartungsvertrag',
            'leasing' => 'Leasingvertrag',
            'saas' => 'SaaS-Abonnement',
            'framework' => 'Rahmenvertrag',
            'support' => 'Supportvereinbarung',
        ],
    ],
    'contract_document_category' => [
        'label' => [
            'main_contract' => 'Hauptvertrag',
            'addendum' => 'Nachtrag / Addendum',
            'sla' => 'SLA / Leistungsschein',
            'avv_gdpr' => 'AVV / Datenschutz',
            'toms_security' => 'TOMs / Sicherheit',
            'termination_confirmation' => 'Kündigungsbestätigung',
            'offer_pricing' => 'Angebot / Preisliste',
            'other' => 'Sonstiges',
        ],
    ],
    'contract_policy_severity' => [
        'label' => [
            'info' => 'Hinweis',
            'warning' => 'Warnung',
            'critical' => 'Kritisch',
        ],
    ],
    'contract_policy_rule_type' => [
        'label' => [
            'expired_while_active' => 'Abgelaufenes Enddatum bei aktivem Status',
            'cancellation_deadline_approaching' => 'Kritische oder verpasste Kündigungsfrist',
            'inactive_responsible_user' => 'Inaktiver Vertragsverantwortlicher',
            'missing_document' => 'Fehlendes Pflichtdokument (nach Kategorie)',
            'decommissioned_asset_linked' => 'Ausgemustertes CMDB-Asset verknüpft',
            'missing_cost_amount' => 'Fehlender Kostenbetrag (kostenpflichtig)',
            'stale_contract_review' => 'Vertrag lange ungeprüft',
            'license_non_compliant' => 'Verknüpfter Lizenzpool nicht konform',
            'unlinked_contract' => 'Verwaister Vertrag (ohne CIs/Lizenzen)',
        ],
        'description' => [
            'expired_while_active' => 'Prüft, ob ein aktiver Vertrag ein Enddatum in der Vergangenheit besitzt.',
            'cancellation_deadline_approaching' => 'Prüft, ob der Kündigungsstichtag eines aktiven Vertrags überschritten ist oder innerhalb des Schwellenwerts liegt.',
            'inactive_responsible_user' => 'Prüft, ob der zugeordnete Vertragsverantwortliche ein aktives Benutzerkonto besitzt.',
            'missing_document' => 'Prüft, ob für aktive Verträge mindestens ein Dokument der gewählten Kategorie hinterlegt ist.',
            'decommissioned_asset_linked' => 'Prüft, ob ein aktiver Vertrag mit einem ausgemusterten oder stillgelegten Inventarobjekt (CI) verknüpft ist.',
            'missing_cost_amount' => 'Prüft, ob bei aktiven Verträgen mit aktivierter Kosten-Erfassung ein Kostenbetrag hinterlegt ist.',
            'stale_contract_review' => 'Prüft, ob ein aktiver Vertrag seit längerem weder aktualisiert noch überprüft wurde.',
            'license_non_compliant' => 'Prüft, ob ein aktiver Vertrag mit einem überbuchten oder abgelaufenen Software-Lizenzpool verknüpft ist.',
            'unlinked_contract' => 'Prüft, ob ein aktiver Vertrag weder mit Inventarobjekten (CIs) noch mit Software-Lizenzen verknüpft ist.',
        ],
    ],
    'custom_field_type' => [
        'label' => [
            'text' => 'Einzeiliger Text',
            'textarea' => 'Mehrzeiliger Text',
            'number' => 'Zahlenwert',
            'select' => 'Auswahlfeld',
            'date' => 'Datum',
            'checkbox' => 'Kontrollkästchen',
            'cmdb_ci' => 'CMDB-Element (Auswahl)',
            'cmdb_attribute' => 'CMDB-Attribut',
        ],
    ],
    'deflection_action' => [
        'label' => [
            'resolved_by_kb' => 'Gelöst durch Wissensdatenbank (Deflected)',
            'service_selected' => 'Katalog-Service ausgewählt',
            'incident_created' => 'Störungsmeldung eröffnet (Incident)',
            'abandoned' => 'Suche ohne Aktion abgebrochen',
        ],
    ],
    'deflection_result_type' => [
        'label' => [
            'kb_article' => 'Wissensdatenbank-Artikel',
            'service_item' => 'Service-Katalog-Leistung',
        ],
    ],
    'deployment_environment' => [
        'label' => [
            'docker_local' => 'Docker Compose (Integrierte DB: local-db)',
            'docker_external' => 'Docker Compose (Externe DB)',
            'linux_bare_metal' => 'Linux Bare-Metal (Apache / Nginx)',
            'windows_iis' => 'Windows Server (IIS & PHP-FastCGI)',
        ],
        'short_label' => [
            'docker_local' => 'Docker (Integrierte DB)',
            'docker_external' => 'Docker (Externe DB)',
            'linux_bare_metal' => 'Linux Bare-Metal',
            'windows_iis' => 'Windows Server (IIS)',
        ],
    ],
    'email_direction' => [
        'label' => [
            'outbound' => 'Ausgehend',
            'inbound' => 'Eingehend',
        ],
    ],
    'email_recipient_type' => [
        'label' => [
            'requester' => 'Melder (Requester)',
            'third_party' => 'Externer Dritter / Lieferant',
        ],
    ],
    'export_format' => [
        'label' => [
            'csv' => 'CSV (Trennzeichen-getrennt)',
            'pdf' => 'PDF / Druckversion',
            'json' => 'JSON (Strukturiertes Datenformat)',
        ],
    ],
    'data_package_format' => [
        'label' => [
            'zip'  => 'ZIP-Paket (manifest.json + CSV-Dateien je Zielobjekt)',
            'json' => 'Multi-Entity-JSON-Bundle (.json)',
        ],
    ],
    'impact' => [
        'label' => [
            'low' => 'Niedrig',
            'medium' => 'Mittel',
            'high' => 'Hoch',
            'critical' => 'Kritisch',
        ],
    ],
    'import_export_domain' => [
        'label' => [
            'cmdb'         => 'Inventar (CMDB)',
            'locations'    => 'Standorte & Räume',
            'irm'          => 'Identitäten & Berechtigungen (IRM)',
            'contracts'    => 'Verträge & Lizenzen',
            'users'        => 'Benutzer & Gruppen',
            'knowledge'    => 'Wissensdatenbank (Knowledge)',
            'service_desk' => 'Service-Desk-Stammdaten',
        ],
    ],
    'data_access_action' => [
        'label' => [
            'import'           => 'Import',
            'export'           => 'Export',
            'manage_templates' => 'Vorlagen verwalten',
        ],
    ],
    'import_export_type' => [
        'label' => [
            'import' => 'Import',
            'export' => 'Export',
        ],
    ],
    'import_job_status' => [
        'label' => [
            'previewed' => 'Geprüft (Vorschau)',
            'running' => 'In Ausführung',
            'completed' => 'Erfolgreich abgeschlossen',
            'failed' => 'Fehlgeschlagen',
            'rolled_back' => 'Zurückgerollt (Fehler)',
        ],
    ],
    'import_mode' => [
        'label' => [
            'upsert' => 'Abgleich & Aktualisierung (Upsert)',
            'insert_only' => 'Nur neue Datensätze anlegen (Insert Only)',
            'update_only' => 'Nur bestehende Datensätze aktualisieren (Update Only)',
        ],
        'description' => [
            'upsert' => 'Legt neue Einträge an und aktualisiert bestehende anhand des Identifikators.',
            'insert_only' => 'Erstellt ausschließlich neue Datensätze. Bereits vorhandene Identifikatoren werden abgewiesen.',
            'update_only' => 'Aktualisiert ausschließlich existierende Datensätze. Unbekannte Datensätze werden ignoriert oder als Fehler markiert.',
        ],
    ],
    'import_transaction_mode' => [
        'label' => [
            'rollback_on_error' => 'Strikte Transaktion (All-or-Nothing / Rollback bei Fehlern)',
            'skip_errors' => 'Fehlerhafte Zeilen überspringen (Best-Effort mit Fehlerprotokoll)',
        ],
        'description' => [
            'rollback_on_error' => 'Bricht den gesamten Import ab und stellt den Ursprungszustand wieder her, sobald mindestens ein Datensatz fehlerhaft ist (Standard).',
            'skip_errors' => 'Importiert alle validen Datensätze und erzeugt eine herunterladbare Fehler-Datei mit den abgewiesenen Zeilen.',
        ],
    ],
    'irm_assignment_type' => [
        'label' => [
            'position_based' => 'Stellenbasiert (Sollkonzept)',
            'direct_exception' => 'Direkte Sonderberechtigung (Ausnahme)',
        ],
    ],
    'irm_campaign_status' => [
        'label' => [
            'active' => 'Aktiv',
            'completed' => 'Abgeschlossen',
            'cancelled' => 'Abgebrochen',
        ],
    ],
    'irm_campaign_trigger_source' => [
        'label' => [
            'manual' => 'Manuell',
            'scheduled' => 'Turnus (Automatisch)',
        ],
    ],
    'irm_certification_interval' => [
        'label' => [
            'none' => 'Kein Turnus',
            'quarterly' => 'Quartalsweise (3 Monate)',
            'semi_annual' => 'Halbjährlich (6 Monate)',
            'annual' => 'Jährlich (12 Monate)',
        ],
    ],
    'irm_schedule_compliance_status' => [
        'label' => [
            'unscheduled' => 'Kein Turnus',
            'on_track' => 'Aktuell',
            'due_soon' => 'Bald fällig',
            'overdue' => 'Fällig / Überfällig',
            'active_campaign' => 'Kampagne aktiv',
            'awaiting_snapshot' => 'Wartet auf Snapshot',
            'blocked' => 'Blocker',
            'paused_decommissioned' => 'Pausiert (Außer Betrieb)',
        ],
    ],
    'irm_campaign_type' => [
        'label' => [
            'soll_soll' => 'Soll-Soll Rezertifizierung (Interne Dokumentation)',
            'soll_ist'  => 'Soll-Ist Rezertifizierung (Abgleich Zielsystem-Export)',
            'combined'  => 'Soll-Soll + Soll-Ist Rezertifizierung (Zweistufig)',
        ],
        'short_label' => [
            'soll_soll' => 'Soll-Soll',
            'soll_ist'  => 'Soll-Ist',
            'combined'  => 'Kombi (Soll-Soll + Soll-Ist)',
        ],
    ],
    'irm_campaign_phase' => [
        'label' => [
            'soll_soll' => 'Phase 1: Soll-Soll (Sollkonzept-Prüfung)',
            'soll_ist'  => 'Phase 2: Soll-Ist (Zielsystem-Abgleich)',
        ],
        'short_label' => [
            'soll_soll' => 'Phase 1: Soll-Soll',
            'soll_ist'  => 'Phase 2: Soll-Ist',
        ],
    ],
    'irm_soll_capture_provision_mode' => [
        'label' => [
            'document_only' => 'Nur im Soll dokumentieren (Berechtigung existiert bereits im Zielsystem)',
            'provision'     => 'Im Soll dokumentieren & zur Provisionierung einreihen (GRANT-Auftrag)',
        ],
    ],
    'irm_decision' => [
        'label' => [
            'pending' => 'Ausstehend',
            'confirmed' => 'Bestätigt',
            'revoked' => 'Entzogen',
            'regularized' => 'Legitimiert (Ausnahme)',
        ],
    ],
    'irm_delta_status' => [
        'label' => [
            'conform' => 'Konform (Soll = Ist)',
            'unauthorized' => 'Unberechtigt / Wildwuchs (Ist ohne Soll)',
            'missing' => 'Fehlend (Soll ohne Ist)',
            'orphan' => 'Verwaistes Konto (Orphan Account)',
        ],
        'short_label' => [
            'conform' => 'Konform',
            'unauthorized' => 'Unberechtigt',
            'missing' => 'Fehlend',
            'orphan' => 'Verwaist',
        ],
    ],
    'irm_entitlement_mapping_field' => [
        'label' => [
            'identifier' => 'Technischer Bezeichner (identifier / Gruppe / Rollen-Key)',
            'name' => 'Berechtigungsname (name / Klartext)',
        ],
    ],
    'irm_entitlement_status' => [
        'label' => [
            'active' => 'Aktiv',
            'pending_provisioning' => 'Wartet auf Provisionierung',
            'pending_revocation' => 'Wartet auf Entzug',
            'revoked' => 'Entzogen',
            'expired' => 'Abgelaufen',
        ],
    ],
    'irm_provisioning_type' => [
        'label' => [
            'ldap_group'            => 'LDAP / Active Directory Gruppe',
            'manual_ticket'         => 'Manueller Auftrag an Berechtigungsmanager',
            'webhook'               => 'REST Webhook / Externe Schnittstelle',
            'internal_serviceanker' => 'ServiceAnker (Integriert)',
        ],
    ],
    'irm_connector_type' => [
        'label' => [
            'webhook'               => 'Externer Webhook (HTTP)',
            'internal_serviceanker' => 'ServiceAnker (Integriert)',
        ],
    ],
    'irm_connector_auth_type' => [
        'label' => [
            'none'           => 'Keine Authentifizierung',
            'bearer'         => 'Bearer-Token (Authorization-Header)',
            'api_key_header' => 'API-Key (Benutzerdefinierter Header)',
            'hmac_sha256'    => 'HMAC-SHA256-Signatur (X-ServiceAnker-Signature)',
        ],
    ],
    'irm_queue_action' => [
        'label' => [
            'grant' => 'Berechtigung vergeben',
            'revoke' => 'Berechtigung entziehen',
        ],
    ],
    'irm_queue_status' => [
        'label' => [
            'pending'           => 'Ausstehend',
            'processing'        => 'In Bearbeitung',
            'awaiting_approval' => 'Wartet auf 4-Augen-Freigabe',
            'completed'         => 'Abgeschlossen',
            'failed'            => 'Fehlgeschlagen',
        ],
    ],
    'irm_risk_level' => [
        'label' => [
            'low' => 'Niedrig',
            'medium' => 'Mittel',
            'high' => 'Hoch',
            'critical' => 'Kritisch',
        ],
    ],
    'irm_user_mapping_field' => [
        'label' => [
            'email' => 'E-Mail-Adresse',
            'username' => 'Benutzername (Username)',
            'employee_id' => 'Mitarbeiternummer / ID',
        ],
    ],
    'kedb_status' => [
        'label' => [
            'open' => 'In Analyse',
            'workaround_available' => 'Übergangslösung verfügbar',
            'permanently_fixed' => 'Dauerhaft behoben',
            'closed' => 'Geschlossen',
        ],
    ],
    'ldap_encryption' => [
        'label' => [
            'none' => 'Keine Verschlüsselung (Klartext)',
            'starttls' => 'StartTLS (Port 389)',
            'ldaps' => 'LDAPS (SSL/TLS, Port 636)',
        ],
    ],
    'ldap_sync_status' => [
        'label' => [
            'success' => 'Erfolgreich',
            'warning' => 'Mit Warnungen abgeschlossen',
            'failed' => 'Fehlgeschlagen',
        ],
    ],
    'license_model' => [
        'label' => [
            'named_user' => 'Named User (Benutzer)',
            'device' => 'Device (Endgerät)',
            'per_core' => 'Per Core (Prozessor-Kerne)',
            'site_enterprise' => 'Site / Enterprise (Standortlizenz)',
        ],
    ],
    'llm_provider' => [
        'label' => [
            'ollama' => 'Ollama (On-Premise / Local Daemon)',
            'openai_compatible' => 'OpenAI-Kompatibel (v1/chat/completions)',
        ],
    ],
    'mim_responder_role' => [
        'label' => [
            'commander' => 'Incident Commander (Leitung)',
            'tech_lead' => 'Technical Lead (Technik)',
            'communications' => 'Communications Lead (Stakeholder)',
            'scribe' => 'Scribe (Protokollant)',
        ],
        'description' => [
            'commander' => 'Trägt die operative Gesamtverantwortung, leitet den War-Room und trifft finale Entscheidungen.',
            'tech_lead' => 'Koordiniert die technische Fehleranalyse, Workarounds und Systemwiederherstellung.',
            'communications' => 'Erstellt und versendet Stakeholder-Broadcasts und pflegt die Statusseite.',
            'scribe' => 'Dokumentiert Befunde, Timeline-Ereignisse und bereitet den Post-Incident Review vor.',
        ],
    ],
    'macro_action_type' => [
        'label' => [
            'set_status' => 'Ticket-Status ändern',
            'assign_user' => 'Bearbeiter zuweisen',
            'set_priority' => 'Priorität & SLA ändern',
            'add_comment' => 'Kommentar / Notiz einfügen',
            'send_email' => 'E-Mail an Melder / Empfänger senden',
            'transfer_service_center' => 'An Service-Center übergeben',
            'set_follow_up'           => 'Wiedervorlage setzen',
        ],
        'description' => [
            'set_status' => 'Setzt den Ticket-Status unter Einhaltung der ITIL-State-Machine (inkl. optionaler Lösungszusammenfassung).',
            'assign_user' => 'Weist das Ticket dem ausführenden Bearbeiter ("Mir selbst"), einem bestimmten Agenten oder niemandem zu.',
            'set_priority' => 'Übersteuert Auswirkung (Impact) und Dringlichkeit (Urgency) samt Neuberechnung der Priorität.',
            'add_comment' => 'Fügt einen öffentlichen Kommentar oder eine interne Agenten-Notiz mit aufgelösten Platzhaltern hinzu.',
            'send_email' => 'Versendet eine ausgehende E-Mail mit aufgelösten Platzhaltern über das Service-Center-Postfach.',
            'transfer_service_center' => 'Übergibt das Ticket revisionssicher an ein anderes Service-Center.',
            'set_follow_up'           => 'Setzt oder verschiebt eine interne Ticket-Wiedervorlage mit relativem Zeitversatz.',
        ],
    ],
    'mail_post_process_action' => [
        'label' => [
            'mark_read' => 'Als gelesen markieren',
            'move_to_archive' => 'In Archivordner verschieben',
            'delete' => 'Nach Import löschen',
        ],
    ],
    'mail_provider_type' => [
        'label' => [
            'ms_graph' => 'Microsoft Graph (OAuth 2.0)',
            'imap_smtp' => 'Klassisch (IMAP / SMTP)',
        ],
    ],
    'mail_queue_status' => [
        'label' => [
            'queued' => 'In Warteschlange',
            'sending' => 'Wird gesendet',
            'sent' => 'Versendet',
            'failed' => 'Fehlgeschlagen',
            'cancelled' => 'Abgebrochen',
        ],
    ],
    'mail_sync_status' => [
        'label' => [
            'success' => 'Erfolgreich',
            'warning' => 'Warnung',
            'failed' => 'Fehlgeschlagen',
        ],
    ],
    'mail_auth_check_mode' => [
        'label' => [
            'off'    => 'Deaktiviert (Keine Header-Prüfung)',
            'soft'   => 'Soft-Warnung (Im Log & Vorgang warnen)',
            'strict' => 'Strikt (Bei Auth-Fail/Spoofing in Quarantäne)',
        ],
    ],
    'mail_quarantine_status' => [
        'label' => [
            'pending'   => 'Ausstehend',
            'released'  => 'Freigegeben',
            'discarded' => 'Verworfen',
            'expired'   => 'Abgelaufen',
        ],
    ],
    'transfer_notification_mode' => [
        'label' => [
            'agents'             => 'Alle aktiven Bearbeiter',
            'distribution_email' => 'Verteiler-Adresse',
            'disabled'           => 'Ausgeschaltet',
        ],
        'description' => [
            'agents'             => 'Benachrichtigt alle aktiven Bearbeiter des Ziel-Service-Centers (direkt & über Gruppen) unter Berücksichtigung ihrer persönlichen Benachrichtigungs-Einstellungen.',
            'distribution_email' => 'Sendet genau eine Benachrichtigung an die unten konfigurierte Verteiler-E-Mail-Adresse.',
            'disabled'           => 'Versendet bei Ticket-Weiterleitungen an dieses Service-Center keine automatischen E-Mail-Benachrichtigungen.',
        ],
    ],
    'major_incident_event_type' => [
        'label' => [
            'status_update' => 'Status-Update',
            'action_taken' => 'Aktion durchgeführt',
            'finding' => 'Erkenntnis / Diagnose',
            'decision' => 'Entscheidung getroffen',
            'broadcast_sent' => 'Stakeholder-Broadcast',
        ],
    ],
    'major_incident_status' => [
        'label' => [
            'active' => 'Aktiv (Krise)',
            'monitoring' => 'Überwachung / Monitoring',
            'mitigated' => 'Eingedämmt (Mitigated)',
            'resolved' => 'Behoben (Resolved)',
            'closed' => 'Abgeschlossen (PIR freigegeben)',
        ],
    ],
    'module_request_status' => [
        'label' => [
            'pending' => 'Ausstehend (Vier-Augen-Prüfung)',
            'approved' => 'Genehmigt',
            'rejected' => 'Abgelehnt',
        ],
    ],
    'notification_event' => [
        'label' => [
            'ticket_assigned' => 'Ticket-Zuweisung an mich',
            'ticket_commented' => 'Neue Melder-Rückmeldung / Kommentar',
            'ticket_created' => 'Ticket-Eingangsbestätigung',
            'ticket_status_changed' => 'Ticket-Statusänderung',
            'ticket_auto_close_warning' => 'Erinnerung vor automatischer Ticket-Schließung',
            'ticket_auto_closed' => 'Ticket automatisch geschlossen',
            'ticket_follow_up_due' => 'Wiedervorlage fällig',
            'ticket_transferred' => 'Ticket-Übernahme ins Service-Center',
            'ticket_reclassified' => 'Ticket-Umklassifizierung (neue Ticketnummer)',
            'ticket_collaborator_added' => 'Zuarbeit / Hinzuziehen an Ticket',
            'ticket_collaborator_completed' => 'Zuarbeit an Ticket erledigt',
            'ticket_co_requester_added' => 'Als Mitmelder zu Ticket hinzugefügt',
            'sla_warning' => 'SLA-Vorwarnstufe erreicht',
            'sla_breached' => 'SLA-Bruch & Eskalation',
            'approval_requested' => 'Offene Genehmigungsanfrage',
            'approval_decided' => 'Genehmigungsentscheidung erfolgt',
            'change_cab_review' => 'CAB-Begutachtung für Change',
            'change_decided' => 'Change genehmigt oder abgelehnt',
            'major_incident_broadcast' => 'Großstörungs-Alarm & Krisen-Updates',
            'contract_cancellation_warning' => 'Vertragskündigungs-Fristenwarnung',
            'procurement_gate_assigned' => 'Prüf-Gate Zuweisung & Aufforderung',
            'procurement_clarification_requested' => 'Rückfrage zu Beschaffungsantrag',
            'procurement_clarification_answered' => 'Rückfrage beantwortet',
            'procurement_completed' => 'Beschaffungsantrag vollständig genehmigt',
            'procurement_rejected' => 'Beschaffungsantrag abgelehnt',
            'procurement_email_received'        => 'Eingehende E-Mail-Antwort in Beschaffungsakte',
            'vulnerability_critical_detected'   => 'Kritische Schwachstelle / KEV erkannt',
            'vulnerability_sla_warning'         => 'Schwachstellen-SLA-Vorwarnstufe erreicht',
            'vulnerability_sla_breached'        => 'Schwachstellen-SLA überschritten',
            'vulnerability_exception_requested' => 'Risikoakzeptanz / Ausnahme beantragt (4AP)',
            'vulnerability_exception_decided'   => 'Risikoakzeptanz / Ausnahme entschieden',
            'vulnerability_exception_expiring'  => 'Genehmigte Ausnahme läuft bald ab',
            'vulnerability_regression_reopened' => 'Schwachstelle erneut erkannt (Regression)',
            'auth_password_reset'               => 'Kennwort-Zurücksetzung & Sicherheitslinks',
        ],
        'description' => [
            'ticket_assigned'                   => 'Benachrichtigt den Bearbeiter, sobald ein Incident oder Request direkt zugewiesen wird.',
            'ticket_commented'                  => 'Benachrichtigt Melder, Mitmelder und Bearbeiter über neue öffentliche Kommentare am Ticket.',
            'ticket_created'                    => 'Eingangsbestätigung mit Vorgangsnummer und Betreff an den Ticketersteller.',
            'ticket_status_changed'             => 'Informiert den Melder über Statuswechsel (z. B. In Bearbeitung, Warten auf Kunde, Gelöst).',
            'ticket_auto_close_warning'         => 'Erinnert den Melder vorab, bevor ein gelöstes Ticket nach Ablauf der Frist automatisch geschlossen wird.',
            'ticket_auto_closed'                => 'Informiert den Melder, sobald ein gelöstes Ticket nach Fristablauf automatisch geschlossen wurde.',
            'ticket_follow_up_due'              => 'Benachrichtigt den zuständigen Bearbeiter (bzw. Teamleads bei unzugewiesenen Tickets), sobald eine Ticket-Wiedervorlage fällig wird.',
            'ticket_transferred'                => 'Informiert das Ziel-Service-Center über ein übergebenes Ticket.',
            'ticket_reclassified'               => 'Informiert Melder und Mitmelder, wenn ein Ticket zwischen Störung und Service-Anfrage umklassifiziert und neu nummeriert wird.',
            'ticket_collaborator_added'         => 'Benachrichtigt hinzugezogene Personen, Gruppen, Stellen oder Service-Center über eine Zuarbeitsanfrage.',
            'ticket_collaborator_completed'     => 'Informiert den anfordernden und zugewiesenen Bearbeiter, sobald eine Zuarbeit als erledigt markiert wurde.',
            'ticket_co_requester_added'         => 'Informiert dich, sobald du als weiterer Melder (Mitmelder) zu einem Ticket hinzugefügt wurdest.',
            'sla_warning'                       => 'Warnt den Bearbeiter oder Teamlead vor drohendem SLA-Ablauf (z. B. bei 80% Zeitverbrauch).',
            'sla_breached'                      => 'Eskalationsnachricht bei Überschreitung der garantierten Lösungszeit.',
            'approval_requested'                => 'Informiert Vorgesetzte oder Fachverantwortliche über anstehende Freigaben.',
            'approval_decided'                  => 'Informiert Melder und Bearbeiter über Genehmigung oder Ablehnung eines Antrags.',
            'change_cab_review'                 => 'Fordert Mitglieder des Change Advisory Boards zur formalen Begutachtung auf.',
            'change_decided'                    => 'Informiert Change-Owner und Teams über das Ergebnis der CAB-Entscheidung.',
            'major_incident_broadcast'          => 'Eilt-Alarmierung bei Ausrufung einer Großstörung (P1) und Live-Statusberichte.',
            'contract_cancellation_warning'     => 'Erinnert Vertragsverantwortliche rechtzeitig vor Ablauf von Kündigungsfristen.',
            'procurement_gate_assigned'         => 'Informiert Prüfer (Architektur, ISB, DSB, Betriebsrat, Einkauf), sobald ein Prüf-Gate aktiv wird.',
            'procurement_clarification_requested'=> 'Benachrichtigt den Antragsteller, wenn ein Prüfer eine Rückfrage zu den Angaben oder Dokumenten stellt.',
            'procurement_clarification_answered'=> 'Informiert den zuständigen Prüfer, sobald der Antragsteller die offene Rückfrage beantwortet hat.',
            'procurement_completed'             => 'Benachrichtigt Antragsteller, Prüfer und hinterlegte Verteiler über die Freigabe und Auflagen.',
            'procurement_rejected'              => 'Informiert den Antragsteller über die Ablehnung des Beschaffungsverfahrens inklusive Begründung.',
            'procurement_email_received'        => 'Informiert den ursprünglichen Absender bzw. zuständige Fachprüfer, sobald eine E-Mail-Antwort (z. B. vom Hersteller) in der Beschaffungsakte eingeht.',
            'vulnerability_critical_detected'   => 'Alarmiert bei neuen kritischen Schwachstellen oder aktiv ausgenutzten CISA-KEV-Meldungen.',
            'vulnerability_sla_warning'         => 'Warnt rechtzeitig vor Ablauf der Behebungsfrist (Remediation-SLA) einer Schwachstelle.',
            'vulnerability_sla_breached'        => 'Eskaliert bei Überschreitung der verbindlichen Behebungsfrist eines Findings.',
            'vulnerability_exception_requested' => 'Informiert Freigeber (ISB / Teamleitung) über einen neuen 4-Augen-Antrag auf Risikoakzeptanz.',
            'vulnerability_exception_decided'   => 'Informiert den Antragsteller über Genehmigung oder Ablehnung einer Ausnahme.',
            'vulnerability_exception_expiring'  => 'Erinnert 14 Tage vor Ablauf einer befristeten Risikoakzeptanz.',
            'vulnerability_regression_reopened' => 'Meldet eine zuvor geschlossene Schwachstelle, die bei einem erneuten Scan wieder aufgetreten ist.',
            'auth_password_reset'               => 'Transaktionale Sicherheitsnachricht bei Kennwort-Rücksetzungen (nicht abwählbar).',
        ],
        'category_label' => [
            'ticketing'      => 'Ticketing & Service Desk',
            'sla'            => 'SLA-Überwachung & Fristen',
            'approval'       => 'Genehmigungen & Freigaben',
            'change'         => 'Change Management (CAB)',
            'major_incident' => 'Major Incident Management (MIM)',
            'contract'       => 'Verträge & Lizenzfristen',
            'procurement'    => 'Anwendungsbeschaffung & Onboarding',
            'vulnerability'  => 'Schwachstellenmanagement',
            'security'       => 'Sicherheit & Authentifizierung',
            'default'        => 'Allgemein',
        ],
    ],
    'notification_preset' => [
        'label' => [
            'urgent_only' => 'Nur Notfälle & Zuweisungen',
            'my_work' => 'Standard (Meine Vorgänge)',
            'all' => 'Vollständiger Feed (Alles)',
            'none' => 'Keine E-Mails (Stumm)',
            'custom' => 'Individuell angepasst',
        ],
        'description' => [
            'urgent_only' => 'Empfohlen für 2nd/3rd-Level: Nur Zuweisungen an mich, SLA-Eskalationen, Genehmigungsanträge und Major Incidents.',
            'my_work' => 'Empfohlen für aktive Bearbeiter: Alle Vorgänge, bei denen ich Bearbeiter, Melder oder Genehmiger bin.',
            'all' => 'Alle Benachrichtigungen inklusive Center-Transfers und Statusänderungen aktivieren.',
            'none' => 'E-Mail-Benachrichtigungen vollständig deaktivieren (außer sicherheitsrelevante System-Mails).',
            'custom' => 'Benutzerdefinierte Auswahl einzelner Benachrichtigungs-Ereignisse.',
        ],
    ],
    'permission_grant_status' => [
        'label' => [
            'pending' => 'Ausstehend (Vier-Augen-Prüfung)',
            'approved' => 'Genehmigt',
            'rejected' => 'Abgelehnt',
            'revoked' => 'Widerrufen',
        ],
    ],
    'permission_grant_type' => [
        'label' => [
            'permission' => 'Berechtigungsvergabe',
            'role_assignment' => 'Privilegierte Rollenzuweisung',
            'dual_control_removal' => 'Aufhebung 4-Augen-Prinzip',
        ],
    ],
    'priority' => [
        'label' => [
            'p1_critical' => 'P1 – Kritisch',
            'p2_high' => 'P2 – Hoch',
            'p3_medium' => 'P3 – Mittel',
            'p4_low' => 'P4 – Niedrig',
        ],
    ],
    'problem_status' => [
        'label' => [
            'draft' => 'Entwurf',
            'under_investigation' => 'In Untersuchung',
            'workaround_found' => 'Workaround gefunden',
            'known_error' => 'Bekannter Fehler (KEDB)',
            'resolved' => 'Gelöst',
            'closed' => 'Geschlossen',
        ],
    ],
    'procurement_document_category' => [
        'label' => [
            'product_sheet' => 'Produktdatenblatt / Leistungsbeschreibung',
            'offer' => 'Angebot / Preis- & Lizenzblatt',
            'toms_security' => 'TOMs (Technische & Organisatorische Maßnahmen)',
            'avv_gdpr' => 'AVV / Datenschutz- & Subunternehmerverzeichnis',
            'security_certificate' => 'Sicherheitszertifikat (ISO 27001, BSI C5, SOC 2, Pentest)',
            'architecture_diagram' => 'Architektur-, Schnittstellen- & SSO-Spezifikation',
            'works_council' => 'Betriebs- / Personalratsunterlagen',
            'dossier_pdf' => 'Archiviertes Freigabe- & Compliance-Dossier (PDF)',
            'general' => 'Sonstige Herstellerunterlage',
        ],
        'target_audience_hint' => [
            'product_sheet' => 'Für Antragsteller & Architektur',
            'offer' => 'Für Einkauf & Budgetprüfung',
            'toms_security' => 'Für Informationssicherheit (ISB)',
            'avv_gdpr' => 'Für Datenschutzbeauftragten (DSB)',
            'security_certificate' => 'Für ISB & Revision',
            'architecture_diagram' => 'Für Enterprise Architecture',
            'works_council' => 'Für Betriebs- / Personalrat',
            'dossier_pdf' => 'Gesamtdossier',
            'general' => 'Alle Fachbereiche',
        ],
    ],
    'procurement_gate_status' => [
        'label' => [
            'locked' => 'Wartet auf Vorstufe',
            'pending' => 'Bereit zur Prüfung',
            'in_progress' => 'In Prüfung',
            'clarification_requested' => 'Rückfrage an Antragsteller',
            'approved' => 'Freigegeben',
            'approved_with_conditions' => 'Freigegeben unter Auflagen',
            'rejected' => 'Abgelehnt',
            'skipped_by_condition' => 'Nicht erforderlich (Bedingt übersprungen)',
        ],
    ],
    'procurement_sla_status' => [
        'label' => [
            'on_track' => 'Im Zeitplan',
            'warning' => 'Vorwarnstufe erreicht',
            'breached' => 'Frist überschritten',
            'paused' => 'Frist pausiert (Warten auf Zuarbeit)',
            'completed' => 'Abgeschlossen',
        ],
    ],
    'procurement_status' => [
        'label' => [
            'draft' => 'Entwurf',
            'submitted' => 'Eingereicht',
            'in_review' => 'In Fachprüfung',
            'clarification_needed' => 'Rückfrage offen',
            'approved' => 'Freigegeben',
            'approved_with_conditions' => 'Freigegeben mit Auflagen',
            'purchasing' => 'In Beschaffung / Einkauf',
            'rollout' => 'Technische Bereitstellung',
            'completed' => 'Abgeschlossen (Im Betrieb)',
            'rejected' => 'Abgelehnt',
            'cancelled' => 'Storniert',
        ],
    ],
    'procurement_test_status' => [
        'label' => [
            'pending' => 'Offen',
            'passed' => 'Bestanden',
            'passed_with_conditions' => 'Bestanden mit Mängeln',
            'failed' => 'Fehlgeschlagen',
        ],
    ],
    'report_type' => [
        'label' => [
            'kpi_summary' => 'ITIL KPI-Zusammenfassung (MTTR, FCR, Netto-SLA)',
            'sla_performance' => 'SLA-Erfüllungsgrad & Reaktionszeiten',
            'ticket_volume' => 'Ticketaufkommen & Backlog-Entwicklung',
            'audit_compliance' => 'Revisions- & Compliance-Audit-Trail',
            'csat_feedback' => 'Zufriedenheit & Service-Feedback (CSAT)',
        ],
    ],
    'service_center_member_role' => [
        'label' => [
            'agent' => 'Bearbeiter',
            'lead'  => 'Teamleitung',
        ],
        'description' => [
            'agent' => 'Reguläre Bearbeitung von Tickets, Zuarbeiten und zugeordneten Vorgängen im Service-Center.',
            'lead'  => 'Fachliche Leitung des Service-Centers (Leitungsrechte im Center, SLA-Eskalationen und Teamlead-Freigaben).',
        ],
    ],
    'service_health_status' => [
        'label' => [
            'operational' => 'Betriebsbereit',
            'degraded' => 'Leistungsbeeinträchtigung',
            'partial_outage' => 'Teilausfall',
            'major_outage' => 'Großstörung',
            'maintenance' => 'Wartungsarbeiten',
        ],
    ],
    'sla_status' => [
        'label' => [
            'on_track' => 'Im Zeitplan',
            'paused' => 'Pausiert',
            'warning' => 'Warnstufe',
            'breached' => 'Frist überschritten',
            'met' => 'Eingehalten',
        ],
    ],
    'state_machine_mode' => [
        'label' => [
            'itil' => 'Striktes ITIL-v4-Regelwerk (Standard)',
            'custom' => 'Individuell steuerbare Statusübergänge (Praxis / Flexibel)',
        ],
    ],
    'system_email_template' => [
        'label' => [
            'ticket_created' => 'Ticket-Eingangsbestätigung',
            'ticket_assigned' => 'Ticket-Zuweisung an Bearbeiter',
            'ticket_status_changed' => 'Ticket-Statusänderung',
            'ticket_auto_close_warning' => 'Ticket: Vorwarnung vor automatischem Schließen',
            'ticket_auto_closed' => 'Ticket: Automatisches Schließen',
            'ticket_follow_up_due' => 'Ticket: Fällige Wiedervorlage',
            'ticket_transferred' => 'Ticket-Übergabe an Service-Center',
            'ticket_reclassified' => 'Ticket: Umklassifizierung (neue Vorgangsnummer)',
            'ticket_collaborator_added' => 'Ticket: Zur Zuarbeit hinzugezogen',
            'ticket_collaborator_completed' => 'Ticket: Zuarbeit erledigt',
            'ticket_co_requester_added' => 'Ticket: Als Mitmelder hinzugefügt',
            'ticket_commented' => 'Ticket: Neuer öffentlicher Kommentar',
            'ticket_csat_survey' => 'Kundenzufriedenheits-Umfrage (CSAT)',
            'approval_requested' => 'Genehmigung angefordert',
            'approval_decided' => 'Genehmigung entschieden',
            'sla_warning' => 'SLA-Vorwarnung',
            'sla_breached' => 'SLA-Bruch & Eskalation',
            'procurement_gate_assigned' => 'Beschaffung: Prüf-Gate zugewiesen',
            'procurement_clarification_requested' => 'Beschaffung: Rückfrage an Antragsteller',
            'procurement_clarification_answered' => 'Beschaffung: Rückfrage beantwortet',
            'procurement_completed' => 'Beschaffung: Freigabe (Antragsteller)',
            'procurement_completed_distribution' => 'Beschaffung: Freigabedossier (Verteiler)',
            'procurement_rejected' => 'Beschaffung: Antrag abgelehnt',
            'procurement_sla_escalation' => 'Beschaffung: SLA-Eskalation',
            'procurement_email_received' => 'Beschaffung: Eingehende E-Mail-Antwort',
            'broadcast_resolved' => 'Statusseite: Störung behoben (Entwarnung)',
            'vulnerability_critical_detected' => 'Schwachstellen: Kritisch / CISA KEV erkannt',
            'vulnerability_sla_warning' => 'Schwachstellen: Remediation-SLA-Vorwarnung',
            'vulnerability_sla_breached' => 'Schwachstellen: Remediation-SLA überschritten',
            'vulnerability_exception_requested' => 'Schwachstellen: 4AP-Ausnahme beantragt',
            'vulnerability_exception_decided' => 'Schwachstellen: 4AP-Ausnahme entschieden',
            'vulnerability_exception_expiring' => 'Schwachstellen: Frist-Erinnerung (Ausnahmen & Ausschlüsse)',
            'vulnerability_regression_reopened' => 'Schwachstellen: Wiedereröffnung / Regression / neue Treffer',
            'auth_password_reset' => 'Kennwort zurücksetzen (Sicherheitslink)',
        ],
        'description' => [
            'ticket_created' => 'Eingangsbestätigung an den Melder unmittelbar nach Ticketerstellung.',
            'ticket_assigned' => 'Benachrichtigung an den zugewiesenen Bearbeiter bei direkter Zuweisung.',
            'ticket_status_changed' => 'Informiert den Melder über Statuswechsel inkl. optionaler Mitteilung, Lösung und SLA-Pause.',
            'ticket_auto_close_warning' => 'Einmalige Erinnerungs-E-Mail an den Melder vor dem automatischen Schließen eines gelösten Tickets.',
            'ticket_auto_closed' => 'Abschluss-E-Mail an den Melder nach dem automatischen Schließen eines gelösten Tickets.',
            'ticket_follow_up_due' => 'Einmalige Erinnerungs-E-Mail an den zuständigen Bearbeiter (bzw. Teamleads), sobald eine interne Ticket-Wiedervorlage fällig ist.',
            'ticket_transferred' => 'Informiert das Ziel-Service-Center bei Übernahme eines Vorgangs.',
            'ticket_reclassified' => 'Informiert Melder und Mitmelder über die Umklassifizierung eines Tickets inklusive bisheriger und neuer Vorgangsnummer sowie Alias-Hinweis.',
            'ticket_collaborator_added' => 'Benachrichtigt hinzugezogene Beteiligte (Person, Gruppe, IRM-Stelle, Service-Center) inklusive Direktlink zum Ticket.',
            'ticket_collaborator_completed' => 'Informiert anfordernde und zugewiesene Bearbeiter nach Abschluss einer Zuarbeit.',
            'ticket_co_requester_added' => 'Informiert neu hinzugefügte Mitmelder inklusive Direktlink zum Ticket.',
            'ticket_commented' => 'Informiert die übrigen Melder und Mitmelder über neue öffentliche Portal-Kommentare am Ticket.',
            'ticket_csat_survey' => 'Einladung zur 1-Klick-Zufriedenheitsbewertung nach Lösung eines Tickets.',
            'approval_requested' => 'Fordert berechtigte Genehmiger und Stellvertreter zur Freigabe eines Tickets auf (inkl. Quorum-Hinweis).',
            'approval_decided' => 'Informiert anfordernde und zugewiesene Bearbeiter über das Ergebnis oder eine Stornierung einer Genehmigung.',
            'sla_warning' => 'Warnmeldung an Bearbeiter oder Teamleitung bei Erreichen der SLA-Vorwarnstufe.',
            'sla_breached' => 'Eskalationsmeldung bei Überschreitung der Netto-SLA-Lösungszeit.',
            'procurement_gate_assigned' => 'Informiert zuständige Fachprüfer, sobald ein Prüf-Gate aktiv wird.',
            'procurement_clarification_requested' => 'Benachrichtigt den Antragsteller über eine offene Rückfrage aus der Fachprüfung.',
            'procurement_clarification_answered' => 'Informiert den Prüfer über die eingegangene Antwort auf seine Rückfrage.',
            'procurement_completed' => 'Informiert den Antragsteller über die vollständige Freigabe inkl. Auflagen.',
            'procurement_completed_distribution' => 'Informiert hinterlegte Abschluss-Verteiler (z. B. Einkauf, Controlling) über das Freigabedossier.',
            'procurement_rejected' => 'Informiert den Antragsteller über die Ablehnung des Beschaffungsantrags.',
            'procurement_sla_escalation' => 'Mehrstufige Eskalations-E-Mail bei Überschreitung von Beschaffungs-SLA-Fristen.',
            'procurement_email_received' => 'Informiert beteiligte Prüfer bzw. den Absender, sobald eine externe E-Mail-Antwort (z. B. vom Hersteller) in der Beschaffungsakte eingeht.',
            'broadcast_resolved' => 'Entwarnungs-E-Mail an Abonnenten einer Störungsmeldung auf der Statusseite.',
            'vulnerability_critical_detected' => 'Informiert das zuständige Service-Center über neu erkannte kritische oder aktiv ausgenutzte (CISA KEV) Findings (Einzel- oder Sammelmail).',
            'vulnerability_sla_warning' => 'Konsolidierte SLA-Vorwarnung je Service-Center für offene Schwachstellen-Findings.',
            'vulnerability_sla_breached' => 'Konsolidierte Eskalationsmeldung je Service-Center bei Überschreitung der Remediation-SLA.',
            'vulnerability_exception_requested' => 'Sofort-Benachrichtigung an berechtigte 4-Augen-Freigeber (ohne Antragsteller) über einen neuen Ausnahmeantrag.',
            'vulnerability_exception_decided' => 'Informiert den Antragsteller über Genehmigung oder Ablehnung seines Ausnahmeantrags.',
            'vulnerability_exception_expiring' => 'Konsolidierte 14-Tage-Frist-Erinnerung für bald ablaufende Risikoakzeptanzen und periodisch geprüfte Ausschlussregeln.',
            'vulnerability_regression_reopened' => 'Konsolidierte Meldung bei Scanner-Regressionen oder automatisch wiedereröffneten Advisories nach Bestandsabgleich.',
            'auth_password_reset' => 'Sicherheits-E-Mail mit Einmal-Link zum Zurücksetzen des Kennworts (nicht deaktivierbar).',
        ],
        'category_label' => [
            'ticketing' => 'Ticketing & Service Desk',
            'sla' => 'SLA-Überwachung & Fristen',
            'procurement' => 'Anwendungsbeschaffung & Onboarding',
            'status_page' => 'Systemstatus & Dienstüberwachung',
            'vulnerability' => 'Schwachstellenmanagement',
            'security' => 'Sicherheit & Authentifizierung',
            'default' => 'Allgemein',
        ],
    ],
    'system_module' => [
        'label' => [
            'ticketing' => 'Incident- & Request-Management',
            'change_management' => 'Enterprise Change Management',
            'cmdb' => 'CMDB & Inventarverwaltung',
            'irm' => 'Identity & Rights Management (IRM)',
            'knowledge_base' => 'Wissensdatenbank (Knowledge Base)',
            'reporting_csat' => 'Berichte, Kennzahlen & CSAT',
            'status_page' => 'Systemstatus & Dienstüberwachung',
            'ai_assistant' => 'Künstliche Intelligenz & LLM-Assistenz',
            'problem_management' => 'Problem Management & Ursachenanalyse (RCA)',
            'major_incidents' => 'Major Incident Management & Live-War-Room',
            'canned_responses_macros' => 'Textbausteine & Aktions-Makros',
            'contract_and_license_management' => 'IT-Vertragsmanagement & Lizenz-Compliance (SAM)',
            'app_procurement' => 'Anwendungsbeschaffung & Software-Onboarding',
            'scim' => 'SCIM 2.0 Identity Provisioning',
            'self_service_orders'      => 'Self-Service-Aufträge & Anträge',
            'vulnerability_management' => 'Schwachstellenmanagement (Vulnerability Management)',
        ],
        'description' => [
            'ticketing' => 'Erfassung und Bearbeitung von Störungen, Serviceanfragen, SLAs und eingehendem Ticket-E-Mail-Abruf.',
            'change_management' => 'Planung, CAB-Genehmigungen und Ausbringung von Changes inkl. Change-Kalender.',
            'cmdb' => 'Verwaltung von Configuration Items (CIs), Beziehungen, QR-Codes und Discovery.',
            'irm' => 'Soll-Berechtigungskonzepte, Rezertifizierung, Ist-Imports und Provisionierungs-Queue.',
            'knowledge_base' => 'Artikel- und FAQ-Verwaltung zur Lösungsfindung und Ticket-Deflection.',
            'reporting_csat' => 'Statistische Kennzahlen, Kundenzufriedenheitsbefragungen und Revisions-Cockpit.',
            'status_page' => 'Öffentliche und interne Dienststatusanzeige für IT-Services und Wartungsfenster.',
            'ai_assistant' => 'Task-basierte Sprachmodelle für Suche, Mail-Antworten, Ticket-Zusammenfassungen und Triage.',
            'problem_management' => 'Bündelung wiederkehrender Incidents, strukturierte 5-Why-Ursachenanalyse, KEDB-Kopplung und Workaround-Broadcasting.',
            'major_incidents' => 'Krisen-Workflow für Großstörungen (P1), Incident-Swarming, Stakeholder-Broadcasts und sekundengenauer Live-War-Room.',
            'canned_responses_macros' => 'Wiederverwendbare Antwortvorlagen mit dynamischen Platzhaltern (/Shortcut) sowie 1-Klick-Aktionsketten für die Ticketbearbeitung.',
            'contract_and_license_management' => 'Wartungs-, Leasing- und SaaS-Verträge mit automatischem Fristen-Monitor (90/60/30 Tage), Software-Lizenz-Cockpit und DIN-66399-Ausmusterungsnachweisen.',
            'app_procurement' => 'Mehrphasiges Software-Onboarding mit flexiblem GUI-Blueprint-Designer, parallelen Fach-Gates (ISB, Datenschutz, Architektur, Einkauf), KI-Dokumentenauswertung (TOMs/AVV), 1-Klick-Transition und PDF-Freigabedossier.',
            'scim' => 'Standardisierte REST-API (RFC 7643 / 7644) zur automatisierten Benutzer- und Gruppenbereitstellung aus Cloud-IdPs (Entra ID, Okta).',
            'self_service_orders' => 'Schlanke Auftragsansicht (/orders) für Endanwender bei inaktivem Ticketing: eigene Anträge und Berechtigungen, Genehmigungen und Bereitstellungs-Queue. Deaktivierbar, wenn Aufträge nicht genutzt werden.',
            'vulnerability_management' => 'Zentrales Enterprise-Schwachstellenmanagement mit öffentlichen Feeds (CERT-Bund, CSAF, CISA KEV, NVD, EPSS, OSV), SBOM-Inventar, externen Scannern (OpenVAS, Tenable, Defender, Qualys, Wazuh, SARIF), kontextbasiertem Risiko-Scoring, 4-Augen-Ausnahmen, Patch-Kampagnen und BSI/NIS2-Compliance-Berichten.',
        ],
    ],
    'ticket_collaboration_status' => [
        'label' => [
            'open' => 'Offen',
            'completed' => 'Erledigt',
            'removed' => 'Entfernt',
        ],
    ],
    'ticket_collaboration_target_type' => [
        'label' => [
            'user' => 'Person',
            'custom_group' => 'Gruppe',
            'ldap_group' => 'LDAP-Gruppe',
            'irm_position' => 'IRM-Stelle',
            'service_center' => 'Service-Center',
        ],
    ],
    'ticket_follow_up_status' => [
        'label' => [
            'scheduled' => 'Geplant',
            'due'       => 'Fällig',
            'completed' => 'Erledigt',
            'cancelled' => 'Aufgehoben',
        ],
    ],

    'ticket_status' => [
        'label' => [
            'new' => 'Neu',
            'assigned' => 'Zugewiesen',
            'in_progress' => 'In Bearbeitung',
            'pending_customer' => 'Warten auf Kunde',
            'pending_vendor' => 'Warten auf Drittanbieter',
            'resolved' => 'Gelöst',
            'closed' => 'Geschlossen',
        ],
    ],
    'ticket_type' => [
        'label' => [
            'incident' => 'Störung',
            'service_request' => 'Anfrage',
            'problem' => 'Problem',
        ],
        'short_label' => [
            'incident' => 'Störung',
            'service_request' => 'Anfrage',
            'problem' => 'Problem',
        ],
    ],
    'urgency' => [
        'label' => [
            'low' => 'Niedrig',
            'medium' => 'Mittel',
            'high' => 'Hoch',
            'critical' => 'Kritisch',
        ],
    ],
    'user_role' => [
        'label' => [
            'requester' => 'Melder',
            'agent' => 'Bearbeiter',
            'teamlead' => 'Teamleitung',
            'approver' => 'Genehmiger',
            'revisor' => 'Prüfer',
            'asset_manager' => 'Inventarverwaltung',
            'admin' => 'Administrator',
        ],
    ],
    'webhook_payload_format' => [
        'label' => [
            'generic_json' => 'Generic JSON (REST/Custom API)',
            'ms_teams' => 'Microsoft Teams (Connector / Adaptive Card)',
            'slack' => 'Slack / Mattermost (Incoming Webhook)',
        ],
    ],
    'webhook_status' => [
        'label' => [
            'queued' => 'In Warteschlange',
            'sending' => 'Wird übertragen',
            'success' => 'Erfolgreich',
            'failed' => 'Fehlgeschlagen',
        ],
    ],
    'workflow_approver_source' => [
        'label' => [
            'role' => 'Rolle (RBAC)',
            'ci_owner' => 'CI-Dataowner aus CMDB',
            'user' => 'Fester Benutzer',
            'irm_supervisor' => 'Vorgesetzter des Melders (IRM-Hierarchie)',
            'irm_position' => 'IRM-Stelle (Organisatorische Stelle)',
            'custom_group' => 'Berechtigungsgruppe (ServiceAnker)',
            'ldap_group' => 'LDAP-Gruppe',
            'service_center_lead' => 'Teamleitung des zuständigen Service-Centers',
        ],
    ],
    'workflow_condition_operator' => [
        'label' => [
            'equals' => 'Gleich (=)',
            'not_equals' => 'Ungleich (!=)',
            'in' => 'Enthalten in Liste',
            'is_not_empty' => 'Nicht leer',
        ],
    ],
    'workflow_step_status' => [
        'label' => [
            'waiting' => 'Wartend',
            'in_progress' => 'In Bearbeitung',
            'completed' => 'Abgeschlossen',
            'failed' => 'Fehlgeschlagen / Abgelehnt',
            'aborted' => 'Abgebrochen',
            'skipped' => 'Übersprungen',
        ],
    ],
    'workflow_step_type' => [
        'label' => [
            'approval' => 'Genehmigung',
            'sub_request' => 'Unterauftrag (Child-Ticket)',
            'subtask' => 'Teilaufgabe (Checkliste)',
            'webhook' => 'Automatisierte Aktion (Webhook)',
        ],
    ],
    'ci_security_criticality' => [
        'label' => [
            'normal'    => 'Normal (Standard)',
            'high'      => 'Hoch',
            'very_high' => 'Sehr hoch (KRITIS / Kernbetrieb)',
        ],
    ],
    'ci_network_exposure' => [
        'label' => [
            'isolated'         => 'Isoliert / Air-Gap',
            'internal'         => 'Internes Netz',
            'dmz'              => 'DMZ / Übergangsnetz',
            'internet_exposed' => 'Internet-exponiert',
        ],
    ],
    'vulnerability_severity' => [
        'label' => [
            'critical' => 'Kritisch',
            'high'     => 'Hoch',
            'medium'   => 'Mittel',
            'low'      => 'Niedrig',
            'info'     => 'Information',
        ],
    ],
    'vulnerability_finding_status' => [
        'label' => [
            'open'                 => 'Offen',
            'triaged'              => 'Bewertet (Triage)',
            'in_remediation'       => 'In Behebung',
            'pending_verification' => 'Prüfung ausstehend (Re-Scan)',
            'verified_fixed'       => 'Verifiziert behoben',
            'risk_accepted'        => 'Risiko akzeptiert (4AP)',
            'mitigated'            => 'Mitigiert (Kompensiert)',
            'false_positive'       => 'Fehlalarm (False Positive)',
            'reopened'             => 'Wiedereröffnet (Regression)',
        ],
    ],
    'vulnerability_advisory_triage_status' => [
        'label' => [
            'pending'      => 'Prüfung offen',
            'affected'     => 'Betroffen',
            'not_affected' => 'Nicht betroffen',
            'monitoring'   => 'Unter Beobachtung',
        ],
    ],
    'vulnerability_exception_type' => [
        'label' => [
            'risk_acceptance'      => 'Befristete Risikoakzeptanz',
            'compensating_control' => 'Kompensierende Maßnahme',
            'false_positive'       => 'Fehlalarm (False Positive)',
        ],
    ],
    'vulnerability_exception_status' => [
        'label' => [
            'pending'  => 'Freigabe ausstehend (4AP)',
            'approved' => 'Genehmigt',
            'rejected' => 'Abgelehnt',
            'expired'  => 'Abgelaufen',
            'revoked'  => 'Widerrufen',
        ],
    ],
    'vulnerability_sla_status' => [
        'label' => [
            'on_track' => 'Im Zeitplan',
            'warning'  => 'Vorwarnung',
            'breached' => 'Überschritten',
            'paused'   => 'Pausiert (Ausnahme)',
            'met'      => 'Eingehalten',
            'exempt'   => 'Ausgenommen',
        ],
    ],
    'software_component_source' => [
        'label' => [
            'manual'         => 'Manuell',
            'discovery'      => 'Discovery',
            'sbom_cyclonedx' => 'SBOM (CycloneDX)',
            'sbom_spdx'      => 'SBOM (SPDX)',
        ],
    ],
    'vulnerability_feed_provider' => [
        'label' => [
            'cert_bund_csaf' => 'CERT-Bund / BSI WID (CSAF 2.0)',
            'cert_bund_rss'  => 'CERT-Bund / BSI WID (RSS/Atom)',
            'csaf_generic'   => 'CSAF 2.0 Provider (Generisch)',
            'cisa_kev'       => 'CISA KEV (Aktiv ausgenutzt)',
            'nvd_api'        => 'NVD CVE API 2.0',
            'first_epss'     => 'FIRST EPSS (Exploit-Wahrscheinlichkeit)',
            'osv_api'        => 'OSV.dev / GitHub Advisory (SBOM)',
        ],
    ],
    'advisory_match_type' => [
        'label' => [
            'cpe_exact'         => 'CPE 2.3 Treffer',
            'purl_exact'        => 'PURL / SBOM Treffer',
            'sbom_version'      => 'SBOM Produkt/Version',
            'sam_license'       => 'Software-Lizenz (SAM)',
            'ci_attribute'      => 'CMDB-Attribut',
            'watchlist_keyword' => 'Produkt-Watchlist',
        ],
    ],
    'match_confidence' => [
        'label' => [
            'high'   => 'Hoch',
            'medium' => 'Mittel',
            'low'    => 'Niedrig',
        ],
    ],
    'scanner_provider_type' => [
        'label' => [
            'generic_json' => 'ServiceAnker Generic JSON',
            'sarif'        => 'SARIF 2.1.0 (Trivy / Grype / Semgrep)',
            'csv_custom'   => 'Konfigurierbarer CSV-Import',
            'openvas'      => 'Greenbone / OpenVAS',
            'tenable'      => 'Tenable / Nessus',
            'defender_tvm' => 'Microsoft Defender Vulnerability Mgmt',
            'qualys'       => 'Qualys VMDR',
            'wazuh'        => 'Wazuh Vulnerability Detector',
        ],
    ],
    'scanner_integration_mode' => [
        'label' => [
            'pull'        => 'Automatischer Pull (Cron)',
            'push'        => 'REST Push-API / Webhook',
            'upload_only' => 'Manueller Datei-Upload',
        ],
    ],
    'scan_scope' => [
        'label' => [
            'full'        => 'Vollscan (Auto-Close aktiv)',
            'delta'       => 'Delta-Scan (Teilprüfung)',
            'single_host' => 'Einzelhost-Scan',
        ],
    ],
    'unmatched_host_status' => [
        'label' => [
            'pending'    => 'Triage offen',
            'linked'     => 'Mit CI verknüpft',
            'ci_created' => 'Als CI angelegt',
            'ignored'    => 'Ignoriert',
        ],
    ],
    'vulnerability_campaign_status' => [
        'label' => [
            'open'                 => 'Offen',
            'in_progress'          => 'In Umsetzung',
            'pending_verification' => 'Prüfung ausstehend',
            'completed'            => 'Abgeschlossen',
            'cancelled'            => 'Abgebrochen',
        ],
    ],
    'vulnerability_itsm_target_type' => [
        'label' => [
            'change'         => 'Change',
            'ticket'         => 'Ticket / Incident',
            'problem'        => 'Problem (RCA)',
            'major_incident' => 'Major Incident',
        ],
    ],
    'vulnerability_automation_action' => [
        'label' => [
            'create_emergency_change_draft' => 'Emergency-Change-Entwurf anlegen',
            'create_incident'               => 'Störung (Incident) anlegen',
            'trigger_webhook'               => 'Outbound-Webhook auslösen',
        ],
    ],
    'vulnerability_exclusion_match_scope' => [
        'label' => [
            'vendor'         => 'Gesamter Hersteller (Vendor)',
            'vendor_product' => 'Hersteller & Produkt',
            'product'        => 'Produkt (herstellerunabhängig)',
            'cpe_prefix'     => 'CPE-2.3-Präfix',
            'purl_prefix'    => 'PURL-Präfix',
            'ecosystem'      => 'Paket-Ökosystem (z. B. npm, PyPI)',
        ],
    ],
    'vulnerability_correlation_scope' => [
        'label' => [
            'full'      => 'Vollabgleich (CMDB, SBOM, SAM & Watchlists)',
            'watchlist' => 'Produkt-Watchlist',
            'ci'        => 'CMDB-Asset / SBOM',
        ],
    ],
    'location_type' => [
        'label' => [
            'site'     => 'Standort',
            'building' => 'Gebäude',
            'floor'    => 'Etage',
            'room'     => 'Raum',
        ],
    ],
    'service_center_support_level' => [
        'label' => [
            'first_level'  => '1st-Level (Erstkontakt / Service Desk)',
            'second_level' => '2nd-Level (Fachteam / Eskalation)',
        ],
        'short' => [
            'first_level'  => '1st-Level',
            'second_level' => '2nd-Level',
        ],
    ],
    'log_severity' => [
        'label' => [
            'error'   => 'Fehler & Fatal',
            'warning' => 'Warnung',
            'notice'  => 'Hinweis & Veraltet',
            'info'    => 'Info & Sonstiges',
        ],
    ],
];
