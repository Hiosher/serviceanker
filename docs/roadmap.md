# ServiceAnker – Produkt-Roadmap & Geplante Erweiterungen

Dieses Dokument bildet die zentrale Übersicht über alle abgeschlossenen Meilensteine sowie geplante funktionale Erweiterungen von **ServiceAnker**.
Jede geplante Erweiterung wird vor der Implementierung in einem eigenen Spezifikationsdokument unter [`docs/features/`](features/) detailliert ausgearbeitet und gegen die verbindlichen Architekturregeln [`docs/architecture_decisions.md`](architecture_decisions.md) geprüft.

---

## 1. Status-Legende

| Status | Bedeutung |
| :--- | :--- |
| 📝 **Konzeption / Geplant** | Fachliche Anforderung ist aufgenommen und im Feature-Dokument spezifiziert. |
| 🚧 **In Umsetzung** | Datenbank-Migrationen, Backend-Services und Views werden aktuell implementiert. |
| ✅ **Abgeschlossen** | Vollständig implementiert, getestet und im Hauptzweig integriert. |

---

## 2. Geplante funktionale Erweiterungen (Backlog & Roadmap)

| ID | Feature / Erweiterung | ITIL v4 / Fachbereich | Spezifikation | Status |
| :--- | :--- | :--- | :--- | :--- |
| **F-007** | **OIDC / OAuth2 Single Sign-On (SSO) & Multi-Faktor-Authentifizierung (MFA)**<br>Anmeldung über Entra ID, Keycloak, Okta via OIDC/PKCE mit JIT-Provisioning sowie RFC-6238 TOTP-MFA für lokale Benutzerkonten mit Recovery-Codes. | Information Security Management, Service Desk | [`007-oidc-sso-and-mfa.md`](features/007-oidc-sso-and-mfa.md) | 📝 Konzeption / Geplant |
| **F-017** | **Vollwertiges Change Management (Change Enablement): Change-Arten, Ausbringungstypen, Individuelle Change-Vorlagen & Change-Kalender**<br>Unterteilung in *Release*, *Update*, *Wartung* und *Notfallpatch* (inkl. Fast-Track-Eilfreigabe), wahlweise Zuordnung zu 1..n CMDB-Assets oder frei konfigurierbaren Ausbringungstypen (z. B. Intune, GPO, Cloud, CI/CD), volle Integration in den dynamischen Vorlagen- & Workflow-Editor, dedizierter Change-Kalender mit Kollisionserkennung sowie automatische Kopplung an Status-Page-Wartungsfenster (`F-009`) und Problem/KEDB. | Change Enablement, Release & Deployment Management, Service Configuration Management (CMDB), Service Desk | [`017-enterprise-change-management.md`](features/017-enterprise-change-management.md) | 📝 Konzeption / Geplant |

---

## 3. Abgeschlossene Basis-Meilensteine (Pflichtenheft V3)

| Meilenstein | Umfang | Referenz | Status |
| :--- | :--- | :--- | :--- |
| **M1 – Core, RBAC & Audit** | 6 ITIL-Systemrollen, feingranulare Permissions, Benutzerverwaltung, Append-Only Audit-Trail (`TIMESTAMP(3)`). | [`001_init_core_rbac_audit.sql`](../database/migrations/001_init_core_rbac_audit.sql) | ✅ Abgeschlossen |
| **M2 – Ticketing & Collision Detection** | Strikte Trennung Incident vs. Service Request, dynamischer Service-Katalog, Anhänge außerhalb von `public/`, Echtzeit-Kollisionsschutz. | [`002_create_tickets_and_comments.sql`](../database/migrations/002_create_tickets_and_comments.sql) | ✅ Abgeschlossen |
| **M3 – Netto-SLA, Routing & Mail-Queue** | Geschäftszeiten- & Feiertagsberechnung, SLA-Pausen (`pending_customer`/`pending_vendor`), Regel-Engine, Sub-Tasks, asynchrone Mail-Queue. | [`003_create_sla_and_holidays.sql`](../database/migrations/003_create_sla_and_holidays.sql) | ✅ Abgeschlossen |
| **M4 – CMDB, Approvals, KEDB & KB** | Configuration Items & Topologie, mehrstufige Freigaben (CAB/Teamlead), Known Error Database, Wissensdatenbank mit Ticket Deflection. | [`004_create_cmdb_and_approvals.sql`](../database/migrations/004_create_cmdb_and_approvals.sql) | ✅ Abgeschlossen |
| **M5 – Enterprise Reporting & DSGVO** | KPI-Dashboards, Revisions-Exporte, automatisierte nächtliche DSGVO-Pseudonymisierung ohne KPI-Verlust. | [`005_enterprise_reporting_and_gdpr.sql`](../database/migrations/005_enterprise_reporting_and_gdpr.sql) | ✅ Abgeschlossen |
| **M6 – Zero-Touch Deployment** | Interaktive Pre-Flight-Skripte für Linux/macOS/WSL2 (`deploy.sh`) und Windows (`deploy.ps1` / `deploy.bat`) inkl. Port-Check und DB-Passwort-Konfiguration. | [`README.md`](../README.md) | ✅ Abgeschlossen |

---

## 4. Neue Erweiterung vorschlagen

Für jede neue Idee wird eine Kopie der Vorlage [`docs/features/_template.md`](features/_template.md) mit fortlaufender Nummerierung angelegt (z. B. `docs/features/003-feature-name.md`) und in der obigen Tabelle verlinkt.

---

## 5. Abgeschlossene Erweiterungen

| ID | Feature / Erweiterung | ITIL v4 / Fachbereich | Spezifikation | Status |
| :--- | :--- | :--- | :--- | :--- |
| **F-001** | **WebGUI-Verwaltung für Service- & Incident-Vorlagen**<br>Erstellen, Bearbeiten und Deaktivieren von Incident- und Service-Request-Vorlagen inkl. dynamischem Formular-Generator (`form_schema`) direkt im Browser. | Service Request Management & Incident Management | [`001-ticket-templates-webgui.md`](features/001-ticket-templates-webgui.md) | ✅ Abgeschlossen |
| **F-002** | **Multi-Service-Center (Enterprise Service Management)**<br>Mandanten-/Bereichsfähigkeit für verschiedene Service-Center (IT, Orga, HR, Facility etc.), n:m-Zuweisung von Agents, automatisches Eingangs-Routing sowie revisionssicheres Verschieben von Tickets zwischen Service-Centern. | Service Desk, Request Fulfillment & Incident Management (ESM) | [`002-service-centers-esm.md`](features/002-service-centers-esm.md) | ✅ Abgeschlossen |
| **F-003** | **LDAP/LDAPS-Integration & WebGUI-Administration**<br>Zentrale Authentifizierung gegen Active Directory / OpenLDAP, Just-in-Time-Provisioning, Attribut- & Gruppen-Synchronisation, Zuordnung zu ITIL-Rollen & Service-Centern sowie interaktive Verbindungstests in der WebGUI. | Service Desk, Workforce & Information Security Management | [`003-ldap-integration-webgui.md`](features/003-ldap-integration-webgui.md) | ✅ Abgeschlossen |
| **F-004** | **Erweiterte Benutzer-, Rollen- & Berechtigungsverwaltung**<br>Bearbeitung registrierter Benutzer, Deaktivierung mit Ticket-Übergabelogik, Schutz vor Admin-Lockout, CRUD für Custom-Rollen und granulare Berechtigungs-Matrix. | Workforce & Talent Management, Information Security Management, Service Desk | [`004-user-role-permission-management.md`](features/004-user-role-permission-management.md) | ✅ Abgeschlossen |
| **F-005** | **Microsoft Graph & Multi-Account E-Mail-Integration**<br>WebGUI-Verwaltung für E-Mail-Postfächer über Microsoft Graph API (OAuth 2.0 Client Credentials / Entra ID) sowie IMAP/SMTP, Zuordnung von Mail-Adressen zu Service-Centern, Ingest inkl. Anhängen & Loop-Protection sowie kontospezifischer Versand. | Service Desk, Incident Management, Service Request Fulfillment, Information Security Management | [`005-ms-graph-mail-integration.md`](features/005-ms-graph-mail-integration.md) | ✅ Abgeschlossen |
| **F-006** | **Zentrale Mail-Administration, Mail-Monitor & Service-Center-Zuweisung**<br>Zentrales Administrations-Dashboard für Mailing, interaktiver Mail-Monitor für ausgehende Queue (`mail_queue`) und eingehenden Ingest (`mail_ingest_logs`) inkl. Retry/Cancel/Reprocess, Service-Center-Zuweisungsmatrix für Mailadressen, Signaturen & Auto-Reply-Vorlagen. | Service Desk, Incident Management, Service Request Fulfillment, Information Security Management | [`006-mail-administration-and-monitor.md`](features/006-mail-administration-and-monitor.md) | ✅ Abgeschlossen |
| **F-008** | **Customer Satisfaction (CSAT) & Service-Feedback-Loop**<br>Automatisierte 1-Klick-Feedback-Schleife nach Ticket-Schließung über sichere Einmal-Tokens, Center-spezifische Feedback-Fragebögen und KPI-Dashboard für Service-Desk-Leads. | Continual Improvement, Service Desk | [`008-csat-feedback-loop.md`](features/008-csat-feedback-loop.md) | ✅ Abgeschlossen |
| **F-009** | **Wartungsfenster, Service-Status-Page & Incident-Broadcast-Banner**<br>Interne Status-Page für Kern-Services, Warn-Banner im Portal bei Großstörungen (Ticket Deflection) sowie automatische SLA-Pausierung bei genehmigten Wartungsfenstern. | Service Desk, Incident Management, Change Enablement | [`009-maintenance-and-status-page.md`](features/009-maintenance-and-status-page.md) | ✅ Abgeschlossen |
| **F-010** | **Automatisches Asset- & CMDB-Lifecycle-Tracking (Barcode/QR & Discovery-API)**<br>Druckbare QR-Code-Labels für Hardware-Assets, mobile Kamera-Schnellerfassung für Agents und gesicherte REST-Ingest-API für Netzwerk-/Inventar-Scanner (Intune, Lansweeper). | Service Configuration Management (CMDB), IT Asset Management (ITAM) | [`010-asset-tracking-and-cmdb-discovery.md`](features/010-asset-tracking-and-cmdb-discovery.md) | ✅ Abgeschlossen |
| **F-011** | **Webhook- & Event-Automation-Engine (Outbound Webhooks & REST Trigger)**<br>Asynchrone Webhooks für Teams/Slack bei P1-Incidents/SLA-Bruch sowie Inbound REST Trigger zur automatischen Ticketerstellung aus Monitoring-Tools (Zabbix, Checkmk). | Service Desk, Incident Management, Continual Improvement | [`011-webhook-event-automation.md`](features/011-webhook-event-automation.md) | ✅ Abgeschlossen |
| **F-012** | **Intelligenter Melder-Einstieg, Ticket-Deflection (KB & Services) & Optionale LLM-Anbindung (Ollama)**<br>Zentrales Such- und Eingabefeld für Melder, duale Live-Vorschläge (KB-Artikel zur Selbsthilfe & passende Service-Katalog-Leistungen), Schlagwort-Verwaltung (Keywords/Tags) für Leistungen & KB sowie optionale Administration von LLM-Backends (Ollama) zur semantischen Absichts- und Schlagwortanalyse. | Service Desk, Knowledge Management, Service Catalogue Management, Continual Improvement | [`012-smart-search-ticket-deflection-and-llm.md`](features/012-smart-search-ticket-deflection-and-llm.md) | ✅ Abgeschlossen |
| **F-013** | **Ticket-basierte E-Mail-Kommunikation mit Meldern & Dritten (Outbound Mailing & Inbound Reply-Threading)**<br>Direkter Versand von E-Mails aus Incidents/Requests an Ticketersteller oder externe Dritte über die Absenderadresse des zuständigen Service-Centers, automatisches Thread-Matching eingehender Antworten via Message-ID/Betreff und Eintragung im Ticketverlauf. | Incident Management, Service Request Management, Service Desk, Information Security Management | [`013-ticket-email-communication-and-replies.md`](features/013-ticket-email-communication-and-replies.md) | ✅ Abgeschlossen |
| **F-014** | **Identity & Rights Management (IRM / IGA) – Stellenbasiertes Berechtigungsmanagement, Sollkonzept & Provisionierung**<br>Organisatorische Stellen mit Vorgesetzten-Hierarchie, anwendungsbezogene Sollkonzepte, Verantwortungsteilung (Fachverantwortlicher vs. Berechtigungsmanager), automatisierte Delta-Steuerung bei Personalveränderungen (JML), asynchrones LDAP-Auto-Provisioning / Ticket-Dispatch und Rezertifizierungs-Kampagnen. | Information Security Management, Service Request Management, Service Configuration Management (CMDB), Workforce & Talent Management | [`014-identity-and-rights-management-irm.md`](features/014-identity-and-rights-management-irm.md) | ✅ Abgeschlossen |
| **F-015** | **Dynamische Ticket-Vorlagen: Feldabhängigkeiten, CMDB-Integration & Parallele DAG-Workflows**<br>Bedingte Zusatzfelder (`depends_on`), CMDB-Auswahlfelder (`cmdb_ci`) inkl. Auto-Fill abhängiger Attribute (z. B. Dataowner), automatische Asset-Verknüpfung sowie erweiterte parallele Workflow-Engine (Directed Acyclic Graph) mit Fork-Join-Synchronisation, 4 Schritt-Typen (`approval`, `sub_request`, `subtask`, `webhook`), Child-Ticket-Kopplung, Rejection-Abbruch und Melder-Sichtbarkeitsmaskierung. | Service Request Management, Service Desk, Change Enablement, Service Configuration Management (CMDB) | [`015-dynamic-templates-cmdb-workflows.md`](features/015-dynamic-templates-cmdb-workflows.md) | ✅ Abgeschlossen |
| **F-016** | **Externe Unternehmens-Datenbanken (MS-SQL, PostgreSQL, MySQL) & WebGUI-Live-Migration**<br>Unterstützung bestehender Enterprise-RDBMS (Microsoft SQL Server 2017+, PostgreSQL 14+, externes MySQL/MariaDB) anstelle des lokalen Docker-MySQL-Containers, transparente native DDL-Migrationspfade, Zero-Touch-Pre-Flight-Auswahl in `deploy.sh`/`deploy.ps1` sowie geführter WebGUI-Migrationsassistent mit Chunked-ETL-Transfer und unterbrechungsfreier Validierung. | Service Design, Information Security Management, Service Desk, Continual Improvement | [`016-external-database-support.md`](features/016-external-database-support.md) | ✅ Abgeschlossen |
| **F-017** | **Konfigurierbares Import- & Export-Modul (Mapping-Vorlagen, Validierungs-Dry-Run & Integritätsschutz)**<br>WebGUI-gestützte Verwaltung von Im- und Export-Vorlagen je Fachbereich (Start mit CMDB & IRM), geführter 3-Stufen-Assistent mit In-Memory Dry-Run & Fehlervorschau, konfigurierbare Transaktionsmodi (All-or-Nothing vs. Best-Effort mit Error-CSV), revisionssichere Archivierung der Quelldateien (`storage/imports/`) und granulare RBAC-Rechte. | Service Configuration Management (CMDB), Information Security Management (IRM), Continual Improvement, Service Desk | [`017-configurable-import-export-module.md`](features/017-configurable-import-export-module.md) | ✅ Abgeschlossen |
