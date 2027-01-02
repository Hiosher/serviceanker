# ServiceAnker – Administrator-Handbuch

> **Version:** 1.8.0  
> **Zielgruppe:** Systemadministratoren, IT-Betriebsleiter, Sicherheitsbeauftragte & ESM-Fachadministratoren  
> **Gültigkeitsbereich:** Administration, Konfiguration, Sicherheit und Betrieb von ServiceAnker  
> **Verwandte Dokumente:** [Benutzer-Handbuch](USER_MANUAL.md) · [Berechtigungs- & Rollenreferenz](PERMISSIONS.md) · [Sicherheits- & Härtungsleitfaden](hardening.md) · [Technische Gesamtdokumentation](TECHNICAL_DOCUMENTATION.md)

---

## Modul-Handbücher für Administration & Betrieb (`docs/modules/admin/`)

Neben dieser administrativen Gesamtreferenz stehen für die **Anwendungs-Basis** sowie für **jedes einzelne der 16 Systemmodule** (`App\Enums\SystemModule`) eigenständige, tiefgehende **Admin-Modulhandbücher** (inkl. 1-Klick-Umschalter zum korrespondierenden Benutzer-Handbuch unter `/documentation/admin` und direkter Verlinkung in `/admin/settings/platform?tab=modules`) zur Verfügung:

| Nr. | Modul / Bereich | SystemModule-Key | Administrative Schwerpunkte (Konfiguration, RBAC & Worker) | Admin-Handbuch |
| :--- | :--- | :--- | :--- | :--- |
| **00** | **Anwendungs-Basis & Kernfunktionen** | *(Systemkern)* | Systemeinstellungen, Modul-4AP, RBAC/4AP, LDAP, OIDC/MFA, SSL, Wartung, Live-DB-Migration, DSGVO, Webhooks | [`docs/modules/admin/00_base.md`](modules/admin/00_base.md) |
| **01** | **Incident- & Request-Management** | `ticketing` | Dynamische Vorlagen & DAG-Workflows, SLA-Matrix, Routing-Regeln, Statusmaschine, MS Graph / IMAP Mail-Monitor | [`docs/modules/admin/01_ticketing.md`](modules/admin/01_ticketing.md) |
| **02** | **Enterprise Change Management** | `change_management` | Ausbringungstypen (`/admin/deployment-types`), Change-Vorlagen, CAB-Regeln, Status-Page- & SACM-Kopplung | [`docs/modules/admin/02_change_management.md`](modules/admin/02_change_management.md) |
| **03** | **CMDB, Inventarverwaltung & SACM** | `cmdb` | Dynamische CI-Typ-Vorlagen, Discovery-API-Keys, SACM-Compliance-Cronjob, bidirektionaler i-doit-Connector | [`docs/modules/admin/03_cmdb.md`](modules/admin/03_cmdb.md) |
| **04** | **Identity & Rights Management (IRM)** | `irm` | Organigramm & Stellen-Sollkonzepte, Entitlement-Katalog, LDAP-Auto-Provisioning, Reconciliation, Kampagnen | [`docs/modules/admin/04_irm.md`](modules/admin/04_irm.md) |
| **05** | **Wissensdatenbank (Knowledge Base)** | `knowledge_base` | Kategorien-Scopes (`kb`/`both`), Service-Center-Mapping, Ticket-Deflection-Optimierung, KEDB-Governance | [`docs/modules/admin/05_knowledge_base.md`](modules/admin/05_knowledge_base.md) |
| **06** | **Berichte, Kennzahlen & CSAT** | `reporting_csat` | CSAT-Konfiguration (Sample-Rate, Cooldown, Token-Gültigkeit), Antwort-Tags (`/admin/csat`), DSGVO-Statistik-Erhalt | [`docs/modules/admin/06_reporting_csat.md`](modules/admin/06_reporting_csat.md) |
| **07** | **Systemstatus & Dienstüberwachung** | `status_page` | Überwachte Services (`/admin/services`), Wartungsfenster, Portal-Broadcast-Banner, Monitoring-Alert-API | [`docs/modules/admin/07_status_page.md`](modules/admin/07_status_page.md) |
| **08** | **Künstliche Intelligenz & LLM-Assistenz** | `ai_assistant` | Ollama/OpenAI-Provider (`/admin/llm`), 6 Task-Profile (`AiTask`), System-Prompts, Durchsetzung der 6 KI-Leitplanken | [`docs/modules/admin/08_ai_assistant.md`](modules/admin/08_ai_assistant.md) |
| **09** | **Problem Management & Ursachenanalyse** | `problem_management` | Problem-Governance, transaktionales Workaround-Broadcasting, KEDB- & RFC-Integration, Incident-Auto-Close | [`docs/modules/admin/09_problem_management.md`](modules/admin/09_problem_management.md) |
| **10** | **Major Incident Management & War-Room** | `major_incidents` | Krisen-Webhooks, War-Room-Berechtigungen, Status-Page-Kopplung, Post-Incident-Review-Governance | [`docs/modules/admin/10_major_incidents.md`](modules/admin/10_major_incidents.md) |
| **11** | **Textbausteine & Aktions-Makros** | `canned_responses_macros` | Pflege von `/`-Shortcuts & Platzhaltern (`/admin/canned-responses`) sowie 1-Klick-Makros (`/admin/macros`) | [`docs/modules/admin/11_canned_responses_macros.md`](modules/admin/11_canned_responses_macros.md) |
| **12** | **IT-Vertragsmanagement & Lizenz-Compliance** | `contract_and_license_management` | 90/60/30-Tage-Fristen-Cronjob (`cron_contract_monitor.php`), SAM-Compliance-Schwellen, DIN-66399-Nachweise | [`docs/modules/admin/12_contract_and_license_management.md`](modules/admin/12_contract_and_license_management.md) |
| **13** | **Anwendungsbeschaffung & Onboarding** | `app_procurement` | Visueller Blueprint-Designer, Bedingungs-Engine, Gate-SLAs (`cron_procurement_sla_check.php`), PDF-Dossier-Vorgaben | [`docs/modules/admin/13_app_procurement.md`](modules/admin/13_app_procurement.md) |
| **14** | **SCIM 2.0 Identity Provisioning** | `scim` | SHA-256 Bearer-Tokens (`/admin/scim`), RFC 7643/7644 Endpunkte, Entra ID / Okta Kopplung, Sync-Monitor | [`docs/modules/admin/14_scim.md`](modules/admin/14_scim.md) |
| **15** | **Self-Service-Aufträge & Anträge** | `self_service_orders` | Zusammenspiel `ticketing` vs. `self_service_orders`, Startseiten-Widget `navigation_tiles` (`NavigationService`) | [`docs/modules/admin/15_self_service_orders.md`](modules/admin/15_self_service_orders.md) |
| **16** | **Schwachstellenmanagement** | `vulnerability_management` | Remediation-SLA-Matrix, öffentliche Feeds (CERT-Bund, CSAF, CISA KEV, NVD, EPSS, OSV) & Air-Gap-Import, Produkt-Watchlists, Scanner-Connectors, ITSM-Auto-Eskalation (`VulnerabilityAdminController`) | [`docs/modules/admin/16_vulnerability_management.md`](modules/admin/16_vulnerability_management.md) |

---

## Inhaltsverzeichnis

1. [Einleitung & Erste Schritte](#1-einleitung--erste-schritte)
    - 1.1 [Zweck des Handbuchs & Sicherheitsphilosophie](#11-zweck-des-handbuchs--sicherheitsphilosophie)
    - 1.2 [Erstanmeldung, Zugangsdaten & Seeding-Auswahl](#12-erstanmeldung-zugangsdaten--seeding-auswahl)
    - 1.3 [Übersicht der Administrations-Bereiche](#13-übersicht-der-administrations-bereiche)
    - 1.4 [Ergonomie: Einheitliche Bestätigungsdialoge & Toast-Meldungen](#14-ergonomie-einheitliche-bestätigungsdialoge--toast-meldungen)
2. [System-Setup & Basis-Konfiguration](#2-system-setup--basis-konfiguration)
    - 2.1 [Umgebungskonfiguration (.env)](#21-umgebungskonfiguration-env)
    - 2.2 [Kryptografischer Schlüssel (APP_KEY)](#22-kryptografischer-schlüssel-app_key)
    - 2.3 [SSL/TLS-Zertifikate & HTTPS-Erzwingung (HSTS)](#23-ssltls-zertifikate--https-erzwingung-hsts)
    - 2.4 [Wartungsmodus & Worker-Drain-Guard](#24-wartungsmodus--worker-drain-guard)
    - 2.5 [Nativer Bare-Metal- & On-Premises-Setup-Assistent (Linux & Windows Server IIS/FastCGI)](#25-nativer-bare-metal---on-premises-setup-assistent-linux--windows-server-iisfastcgi)
    - 2.6 [Zentrales Dokumentations-Center & Master-Katalog (/docs)](#26-zentrales-dokumentations-center--master-katalog-docs)
    - 2.7 [Modulare Architektur & Steuerung einzelner Fachmodule](#27-modulare-architektur--steuerung-einzelner-fachmodule)
    - 2.8 [Startseiten- & Dashboard-Personalisierung (Widget-Steuerung)](#28-startseiten---dashboard-personalisierung-widget-steuerung)
    - 2.9 [Konfigurierbare Ticket-Statusübergänge: ITIL-Regelwerk vs. Individuell](#29-konfigurierbare-ticket-statusübergänge-itil-regelwerk-vs-individuell)
    - 2.10 [Globales Erscheinungsbild, Farbschemata & Corporate Design](#210-globales-erscheinungsbild-farbschemata--corporate-design)
3. [Benutzer-, Rollen- & Rechteverwaltung (RBAC)](#3-benutzer--rollen---rechteverwaltung-rbac)
    - 3.1 [Benutzerverwaltung & Lebenszyklus](#31-benutzerverwaltung--lebenszyklus)
    - 3.2 [Die 7 ITIL-Standardrollen & benutzerdefinierte Rollen](#32-die-7-itil-standardrollen--benutzerdefinierte-rollen)
    - 3.3 [Granulare Berechtigungen & Schutz vor Self-Lockout](#33-granulare-berechtigungen--schutz-vor-self-lockout)
    - 3.4 [Vier-Augen-Prinzip (Dual Control) für kritische Rechte & privilegierte Rollen (PAM)](#34-vier-augen-prinzip-dual-control-für-kritische-rechte--privilegierte-rollen-pam)
    - 3.5 [Passwort-Richtlinien & sichere Reset-Tokens](#35-passwort-richtlinien--sichere-reset-tokens)
    - 3.6 [Übersicht der Ticket-Berechtigungen & Statusübergänge nach Rolle](#36-übersicht-der-ticket-berechtigungen--statusübergänge-nach-rolle)
    - 3.7 [Zusammenspiel von Benutzern, Rollen, Gruppen, Service-Centern und organisatorischen Stellen](#37-zusammenspiel-von-benutzern-rollen-gruppen-service-centern-und-organisatorischen-stellen)
4. [Enterprise Service Management (ESM) & Service-Center](#4-enterprise-service-management-esm--service-center)
    - 4.1 [Mandantenfähigkeit über Service-Center](#41-mandantenfähigkeit-über-service-center)
    - 4.2 [Teamleitung, Zuweisungsgruppen & skalierbare Personenzuweisung](#42-teamleitung-zuweisungsgruppen--skalierbare-personenzuweisung)
    - 4.3 [Stilllegung & Decommissioning von Service-Centern](#43-stilllegung--decommissioning-von-service-centern)
5. [Servicekatalog- & Vorlagenverwaltung](#5-servicekatalog---vorlagenverwaltung)
    - 5.1 [Ticket-Vorlagen für Incidents, Service Requests & Changes](#51-ticket-vorlagen-für-incidents-service-requests--changes)
    - 5.2 [Dynamische Servicekatalog-Formulare & JSON-Schema-Validierung](#52-dynamische-servicekatalog-formulare--json-schema-validierung)
    - 5.3 [Zentrales Kategorien-Management & n:m Service-Center-Zuordnung](#53-zentrales-kategorien-management--nm-service-center-zuordnung)
    - 5.4 [CMDB CI-Typ-Vorlagen, eigene Gerätetypen, Nummernkreise & Attributdefinitionen](#54-cmdb-ci-typ-vorlagen-eigene-gerätetypen-nummernkreise--attributdefinitionen)
    - 5.5 [Deployment-Typen für Change Management](#55-deployment-typen-für-change-management)
    - 5.6 [Standardisiertes ITIL-Ticketnummern-Schema](#56-standardisiertes-itil-ticketnummern-schema)
    - 5.7 [Textbausteine (Canned Responses) & 1-Klick-Aktions-Makros](#57-textbausteine-canned-responses--1-klick-aktions-makros)
    - 5.8 [Beschaffungs-Blueprints & Workflow-Designer (Software-Onboarding)](#58-beschaffungs-blueprints--workflow-designer-software-onboarding)
6. [SLA-Profile, Prioritätsmatrix & Feiertagskalender](#6-sla-profile-prioritätsmatrix--feiertagskalender)
    - 6.1 [Netto-SLA-Profile & Geschäftszeiten (Mo-Fr)](#61-netto-sla-profile--geschäftszeiten-mo-fr)
    - 6.2 [Berechnung der Prioritätsmatrix (Impact × Urgency)](#62-berechnung-der-prioritätsmatrix-impact--urgency)
    - 6.3 [Feiertagskalender & Pausenkompensation](#63-feiertagskalender--pausenkompensation)
    - 6.4 [Dynamische Routing- & Dispatching-Regeln](#64-dynamische-routing---dispatching-regeln)
7. [CMDB- & Asset-Administration](#7-cmdb---asset-administration)
    - 7.1 [Konfiguration von CI-Klassen & Attributen](#71-konfiguration-von-ci-klassen--attributen)
    - 7.2 [Asset-Etiketten & QR-Code-Druck](#72-asset-etiketten--qr-code-druck)
    - 7.3 [Auto-Discovery API-Keys & Scan-Agenten-Sicherheit](#73-auto-discovery-api-keys--scan-agenten-sicherheit)
8. [Identity & Rights Management (IRM) Administration](#8-identity--rights-management-irm-administration)
    - 8.1 [Zielsysteme (CMDB-CIs) & Ist-Stand-Import](#81-zielsysteme-cmdb-cis--ist-stand-import-targetsystemimportcontroller)
    - 8.2 [Berechtigungskatalog, Provisionierungs-Schnittstellen, Organisationspositionen & Zugriffsanträge](#82-berechtigungskatalog-provisionierungs-schnittstellen-organisationspositionen--zugriffsanträge)
    - 8.3 [Soll-Ist-Abgleich (Reconciliation) & Schattenrechte-Erkennung](#83-soll-ist-abgleich-reconciliation--schattenrechte-erkennung)
    - 8.4 [Rezertifizierungskampagnen, Kombi-Phasen, Berechtigungssystem-Klassifikation & Turnus-Planung](#84-rezertifizierungskampagnen-kombi-phasen-berechtigungssystem-klassifikation--turnus-planung-certificationcontroller)
    - 8.5 [Provisioning-Queue & Fulfillment](#85-provisioning-queue--fulfillment-provisioningqueuecontroller)
9. [Enterprise Change Management & CAB-Administration](#9-enterprise-change-management--cab-administration)
    - 9.1 [Change-Klassifizierung: Standard, Normal, Emergency](#91-change-klassifizierung-standard-normal-emergency)
    - 9.2 [Change Advisory Boards (CAB) & Genehmigungs-Schwellenwerte](#92-change-advisory-boards-cab--genehmigungs-schwellenwerte)
    - 9.3 [Notfall-Änderungen & nachträgliche Revisionsprüfung](#93-notfall-änderungen--nachträgliche-revisionsprüfung)
10. [E-Mail- & Postfach-Administration](#10-e-mail---postfach-administration)
    - 10.1 [IMAP- & POP3-Postfächer anbinden](#101-imap---pop3-postfächer-anbinden)
    - 10.2 [Microsoft 365 / MS Graph API (OAuth2)](#102-microsoft-365--ms-graph-api-oauth2)
    - 10.3 [Postfach-Monitor, Ingest-Logs & Fehlerbehebung](#103-postfach-monitor-ingest-logs--fehlerbehebung)
    - 10.4 [SMTP-Versand & E-Mail-Templates](#104-smtp-versand--e-mail-templates)
11. [LDAP / Active Directory Integration](#11-ldap--active-directory-integration)
    - 11.1 [LDAP-Verbindungsparameter & Transportverschlüsselung](#111-ldap-verbindungsparameter--transportverschlüsselung)
    - 11.2 [Gruppen-Mapping auf ServiceAnker-Rollen & Service-Center](#112-gruppen-mapping-auf-serviceanker-rollen--service-center)
    - 11.3 [Synchronisations-Diagnose & CLI-Lauf](#113-synchronisations-diagnose--cli-lauf)
    - 11.4 [OpenID Connect (OIDC) Single Sign-On (SSO) & Multi-Faktor-Authentifizierung](#114-openid-connect-oidc-single-sign-on-sso--multi-faktor-authentifizierung)
    - 11.5 [SCIM 2.0 Enterprise Identity Provisioning](#115-scim-20-enterprise-identity-provisioning)
12. [Wissensdatenbank, Ticket-Deflection & LLM](#12-wissensdatenbank-ticket-deflection--llm)
    - 12.1 [Pflege der Wissensartikel & Schlagworte](#121-pflege-der-wissensartikel--schlagworte)
    - 12.2 [Ticket Deflection (Self-Service Vermeidungsrate)](#122-ticket-deflection-self-service-vermeidungsrate)
    - 12.3 [LLM-Assistent (Ollama / Cloud-APIs) & Task-basierte Prompt-Konfiguration](#123-llm-assistent-ollama--cloud-apis--task-basierte-prompt-konfiguration)
    - 12.4 [System-Handbücher im Knowledge-Management (/kb)](#124-system-handbücher-im-knowledge-management-kb)
13. [Customer Satisfaction (CSAT)](#13-customer-satisfaction-csat)
    - 13.1 [Konfiguration des CSAT-Feedback-Loops](#131-konfiguration-des-csat-feedback-loops)
    - 13.2 [Auswertungen, KPI-Metriken & Trendanalysen](#132-auswertungen-kpi-metriken--trendanalysen)
14. [Statusseite & Vorfallskommunikation](#14-statusseite--vorfallskommunikation)
    - 14.1 [Dienste & Komponenten definieren](#141-dienste--komponenten-definieren)
    - 14.2 [Vorfälle (Incidents) & geplante Wartungsfenster publizieren](#142-vorfälle-incidents--geplante-wartungsfenster-publizieren)
    - 14.3 [Major Incident Management (MIM) Governance & Berechtigungen](#143-major-incident-management-mim-governance--berechtigungen)
15. [Datenverwaltung, Import/Export & DSGVO](#15-datenverwaltung-importexport--dsgvo)
    - 15.1 [Konfigurierbarer CSV/JSON-Import mit Feld-Mapping](#151-konfigurierbarer-csvjson-import-mit-feld-mapping)
    - 15.2 [Sichere Exporte & Schutz vor Formula Injection](#152-sichere-exporte--schutz-vor-formula-injection)
    - 15.3 [DSGVO / GDPR Pseudonymisierung von Altdaten](#153-dsgvo--gdpr-pseudonymisierung-von-altdaten)
    - 15.4 [Externe Multi-Datenbank-Migration](#154-externe-multi-datenbank-migration)
    - 15.5 [Datenbank-Privilegientrennung (Least Privilege) & RDBMS-seitige Audit-Härtung](#155-datenbank-privilegientrennung-least-privilege--rdbms-seitige-audit-härtung)
16. [Webhooks & Externe Monitoring-Alarme](#16-webhooks--externe-monitoring-alarme)
    - 16.1 [Inbound Monitoring Tokens (Nagios, Zabbix, Prometheus)](#161-inbound-monitoring-tokens-nagios-zabbix-prometheus)
    - 16.2 [Outbound Webhooks, Retry-Queue & SSRF-Schutz](#162-outbound-webhooks-retry-queue--ssrf-schutz)
17. [System-Health, Diagnose & Troubleshooting](#17-system-health-diagnose--troubleshooting)
    - 17.1 [System-Health Diagnose (/admin/settings?tab=system)](#171-system-health-diagnose-adminsettingstabsystem)
    - 17.2 [Hintergrund-Worker & Lockfile-Management](#172-hintergrund-worker--lockfile-management)
    - 17.3 [Audit-Trail & Revisions-Inspektion](#173-audit-trail--revisions-inspektion)
    - 17.4 [Notfall-Routinen, Backup & Restore](#174-notfall-routinen-backup--restore)

---

## 1. Einleitung & Erste Schritte

### 1.1 Zweck des Handbuchs & Sicherheitsphilosophie
Dieses Administrator-Handbuch beschreibt die Einrichtung, Absicherung, Konfiguration und den laufenden Betrieb von **ServiceAnker**.
ServiceAnker folgt dem ITIL-v4-Standard und implementiert strikte Sicherheitskonzepte (BSI IT-Grundschutz, Revisionssicherheit, Least Privilege, Zero-Trust und DSGVO-Konformität). 

Alle administrativen Funktionen sind rollenbasiert geschützt. Schreibende Operationen erfordern die Rolle `admin` oder spezifische funktionale Berechtigungen (`can:user.manage`, `can:system.settings`, etc.). Benutzer mit der Rolle `revisor` verfügen über systemweiten Lesezugriff sowie persönliche Mitarbeiter-Self-Service- und Genehmigungsfunktionen, werden aber durch die [`RevisorReadOnlyMiddleware`](../app/Middleware/RevisorReadOnlyMiddleware.php) technisch an jeglicher operativen Bearbeitung fremder Tickets oder IT-Änderungen gehindert.

### 1.2 Erstanmeldung, Zugangsdaten & Seeding-Auswahl

Beim Deployment (via `./deploy.sh`, `deploy.ps1`, `deploy.bat`, `php cli/setup_baremetal.php` oder deklarativ über `.env` mit `SEED_TEST_DATA` und `APP_LOCALE`) laufen alle Skripte vollständig auf Deutsch oder Englisch (Auswahl direkt beim Start oder per `--locale=de|en` bzw. `--lang=de|en`). Die gewählte Sprache steuert sowohl alle Dialoge der Deployment-Skripte als auch die Initialsprache der Instanz (`APP_LOCALE` und Seeding); zusätzlich wird der gewünschte Seeding-Umfang festgelegt:

1. **Option 1: Nur Basis / Core (`SEED_TEST_DATA=false` bzw. `php cli/seed.php --core-only --locale=de|en`):**
   * **Empfohlen für den Produktivbetrieb:** Initialisiert ausschließlich die 6 ITIL-Standardrollen, Berechtigungen und das System-Admin-Konto `admin` (sowie operative Vorlagen, Blueprints und SLA-Profile in der gewählten Initialsprache).
   * **Keine Testdaten:** Es werden keine Test-Benutzer, keine Beispiel-Standorte, keine Beispiel-Tickets, keine CMDB-Assets und keine IRM-Testdaten eingespielt.
2. **Option 2: Vollständig mit Testdaten (`SEED_TEST_DATA=true` bzw. `php cli/seed.php --with-test-data --locale=de|en`):**
   * **Empfohlen für Entwicklungs-, Demo- und Staging-Umgebungen:** Initialisiert alle 6 vorkonfigurierten Rollenkonten, eine mehrstufige Beispiel-Standortstruktur (3 Standorte, 5 Gebäude, 7 Etagen und 18 Räume inkl. Benutzer- und Asset-Zuordnungen), 2 Beispiel-Tickets (`INC-2026-00001` und `SRQ-2026-00002`), 24 CMDB-Assets über alle 6 Asset-Typen inkl. 46 Topologie-Abhängigkeiten, Querverknüpfungen (Tickets, Changes, Verträge, Status-Page) sowie einer Beispiel-Baseline mit Konfigurations-Drifts, KEDB-Einträge, Wissensdatenbank-Artikel und IRM-Testdaten.

* **URL:** `http://localhost:8080/login`
* **Initialpasswörter (`admin` & `admin2`):** Über `ADMIN_INITIAL_PASSWORD=...` (und optional `ADMIN2_INITIAL_PASSWORD=...`) festlegbar; bleiben die Variablen leer, generiert das Seeding automatisch zwei unabhängige zufällige Einmalpasswörter und erzwingt beim ersten Login einen Passwortwechsel (`must_change_password = 1`). `./deploy.sh` und `deploy.ps1` zeigen diese Einmalpasswörter bei einer interaktiven Erstinstallation direkt am Ende im Terminal an (im nicht-interaktiven/CI-Modus stattdessen den Abruf-Befehl über `docker compose logs app`; sie werden niemals im Installationsbericht gespeichert). `SEED_TEST_DATA=true` legt zusätzlich optionale Demo-Testkonten für die übrigen Rollen an.

| Benutzername | Rolle | Standard-E-Mail | Bereitgestellt in | Verwendungszweck |
| :--- | :--- | :--- | :--- | :--- |
| `admin` | **Admin** | `admin@serviceanker.local` | Basis & Testdaten | Vollständige Systemadministration & Konfiguration |
| `admin2` | **Admin** | `admin2@serviceanker.local` | Basis & Testdaten | Zweites System-Admin-Konto für das 4-Augen-Prinzip |
| `revisor` | **Revisor** | `revisor@serviceanker.local` | Nur Testdaten | Unveränderbare Revisionseinsicht & Compliance-Audit |
| `teamlead` | **Teamlead** | `teamlead@serviceanker.local` | Nur Testdaten | Fachliche Leitung, Ticketzuweisungen & Eskalationen |
| `agent` | **Agent** | `agent@serviceanker.local` | Nur Testdaten | Ticketbearbeitung, CI-Verwaltung & Wissensartikel |
| `approver` | **Approver** | `approver@serviceanker.local` | Nur Testdaten | CAB-Genehmigungen & IRM-Rechteanträge |
| `requester` | **Requester** | `requester@serviceanker.local` | Nur Testdaten | Endanwender, Ticketerstellung & CSAT-Feedback |

> [!CAUTION]
> **Wichtiger Sicherheitshinweis für den Produktivbetrieb:**  
> Ändere das Passwort des Benutzers `admin` unmittelbar nach dem ersten Login unter `/profile` (oder konfiguriere vorab `ADMIN_INITIAL_PASSWORD` in `.env`)! Wähle im Produktivbetrieb stets Option 1 (`SEED_TEST_DATA=false`) und deaktiviere nach der Erstinstallation `AUTO_SEED=false`.

### 1.3 Übersicht der Administrations-Bereiche
Die Administrations-Navigation ist klar in vier Bereiche gegliedert: **Service-Konfiguration**, **Automatisierung & KI**, **Benutzer & Zugriff** sowie **System & Betrieb** (die frühere Sammel-URL `/admin/settings` sowie alle bisherigen `?tab=...`-Parameter leiten rückwärtskompatibel auf die jeweiligen neuen Zielseiten weiter):

| Bereich | URL-Pfad | Zuständiger Controller | Benötigtes Recht |
| :--- | :--- | :--- | :--- |
| **Plattform & Oberfläche** (Module, Erscheinungsbild & White-Labeling, Sprache & Region, Startseite & Widgets, Handbuch-Sichtbarkeit) | `/admin/settings/platform` (`?tab=modules\|appearance\|localization\|dashboard\|documentation`) | `SystemSettingsController` (`ModuleManagementService`, `BrandingService`, `ColorSchemeService`, `LocaleService`, `DocumentationVisibilityService`) | `can:system.settings` / `can:system.modules.manage` |
| **Systembetrieb & Technik** (Systemzustand & Komponenten, Update-Prüfung, Wartungsmodus & Drain, SSL/TLS & HTTPS, Datenbank & Migration, System-Logs) | `/admin/settings/system` (`?tab=system\|maintenance\|ssl\|database\|logs`) | `SystemSettingsController`, `SystemLogController` (`SystemHealthService`, `SystemUpdateCheckService`, `MaintenanceModeService`, `SslCertificateService`, `DatabaseMigrationService`, `SystemLogService`) | `can:system.settings` / `can:system.logs.view` |
| **Ticket-Statusübergänge** | `/admin/transitions` | `SystemSettingsController` (`TicketStateMachine`) | `can:system.settings` |
| **Organisatorische Stellen (Fallback bei inaktivem IRM)** | `/admin/settings/positions` | `PositionController` | `can:system.settings` / `can:irm.positions.manage` |
| **Dokumentations-Center (/docs)** | `/documentation/admin` (Sidebar-Footer `/documentation`, Alias `/admin/documentation`) | `DocumentationController` | `can:system.settings` oder Rolle `admin`/`revisor` |
| **Zugriffs- & Organisations-Übersicht** (Wirkungskette, Diagnose, Benutzer-Inspektor, Impact-Analyse) | `/admin/access-overview` | `AccessGovernanceController` (`AccessGovernanceService`) | `can:user.view` / `can:service_center.manage` / `can:irm.positions.manage` / `can:audit.view` / `can:system.settings` (rein lesend) |
| **Benutzerverwaltung** | `/admin/users` | `UserController` | `can:user.view` / `can:user.manage` |
| **Rollen & Berechtigungen** | `/admin/roles` | `RoleController` | `can:user.view` / `can:role.manage` |
| **Benutzerdefinierte Gruppen** | `/admin/groups` (Legacy-Redirect von `/admin/service-centers?tab=groups`) | `CustomGroupController` (`CustomGroupService`) | `can:service_center.manage` (lesend auch `can:user.view` / `can:audit.view`) |
| **Service-Center (ESM & Support-Level 1st/2nd)** | `/admin/service-centers` | `ServiceCenterController` | `can:system.settings` |
| **Störungs-Einstiegsbereiche (Stufe 1)** | `/admin/incident-intake-areas` | `IncidentIntakeAreaController` | `can:system.settings` (max. 8 aktive Bereiche gegen Wildwuchs) |
| **Kategorien-Verwaltung** | `/admin/categories` | `CategoryController` | `can:category.view` / `can:category.manage` |
| **Ticket- & Katalog-Vorlagen** | `/admin/templates` | `TemplateController` | `can:template.manage` |
| **Beschaffungs-Konfiguration (Blueprints & Compliance-PDF)** | `/admin/app-procurement/blueprints` (`?tab=blueprints\|pdf`) | `AppProcurementBlueprintController`, `SystemSettingsController` | `can:procurement.blueprint.manage` / `can:system.settings` |
| **Textbausteine (Canned Responses)** | `/admin/canned-responses` | `CannedResponseAdminController` | `can:canned_response.manage` / `can:canned_response.view` |
| **1-Klick-Aktions-Makros** | `/admin/macros` | `MacroAdminController` | `can:macro.manage` / `can:macro.view` |
| **Ticket-Routing & Dispatching** | `/admin/routing` | `RoutingRuleController` | `can:system.settings` |
| **SLA-Profile & Fristen** | `/admin/sla` | `SlaProfileController` | `can:system.settings` |
| **CMDB-Vorlagen & API-Keys** | `/admin/cmdb/templates`, `/admin/cmdb/templates/create`, `/admin/cmdb/api-keys` | `CmdbTemplateController`, `CmdbApiKeyController` | `can:cmdb.manage` |
| **Externe CMDB-Connectors & Föderierung** | `/admin/cmdb/external` | `ExternalCmdbController` | `can:cmdb.external.manage` / `can:cmdb.external.sync` |
| **Standorte & Räume (Hierarchie)** | `/locations` | `LocationController` | `can:location.view` / `can:location.manage` (auch delegierbar an Fachbereiche wie Facility Management) |
| **Change-Deployment-Typen** | `/admin/change-deployment-types` | `DeploymentTypeController` | `can:change.manage` |
| **Change-Vorlagen** | `/admin/change-templates` | `ChangeTemplateController` | `can:change.manage` |
| **E-Mail-Administration** | `/admin/mail` (Tabs: Übersicht, Postfächer, Service-Center, Vorlagen, Warteschlange, Einstellungen) | `MailAdministrationController`, `MailAccountController`, `MailMonitorController` | `can:mail.manage` / `can:mail_account.view` / `can:mail_monitor.view` |
| **LDAP / Active Directory** | `/admin/ldap` | `LdapController` | `can:ldap.view` / `can:ldap.manage` |
| **OIDC Single Sign-On (SSO) & MFA** | `/admin/security/sso` | `OidcSecurityController` | `can:auth_security.view` / `can:auth_security.manage` |
| **SCIM 2.0 Identity Provisioning** | `/admin/scim` | `ScimAdminController` | `can:scim.view` / `can:scim.manage` |
| **LLM & KI-Konfiguration** | `/admin/llm` | `LlmController` | `can:system.settings` |
| **CSAT-Zufriedenheit & Einstellungen** | `/admin/csat` (`?tab=overview\|settings`, Alias `/admin/csat/settings`) | `CsatController` | `can:csat.view` / `can:system.settings` |
| **Status-Page & Meldungen** | `/admin/services` | `StatusController` | `can:service_status.manage` |
| **DSGVO / GDPR Bereinigung** | `/admin/gdpr` | `GdprController` | `can:gdpr.execute` / `can:system.settings` |
| **Webhooks & Token-Monitoring** | `/admin/webhooks` | `WebhookController` | `can:webhook.manage` |
| **Schwachstellenmanagement-Konfiguration** | `/admin/vulnerabilities` (`?tab=sla\|feeds\|watchlists\|scanners\|automation`) | `VulnerabilityAdminController` | `can:vulnerability.settings.manage` |

### 1.4 Ergonomie: Einheitliche Bestätigungsdialoge & Toast-Meldungen
Die Administrationsoberfläche verwendet anstelle von nativen Browser-Popups ein einheitliches, barrierefreies Dialog- und Toast-System (`public/assets/js/modules/modal.js`):
* **Sicherheits-Bestätigungen vor kritischen Aktionen:** Vor dem Löschen oder Deaktivieren von Rollen, Postfächern, Vorlagen, Zertifikaten oder SCIM-Tokens erscheint ein klarer Modaldialog mit Gefahren-Icon. Bei destruktiven Aktionen liegt der Standardfokus sicherheitshalber auf dem **„Abbrechen“**-Button, um ein versehentliches Absenden per Enter-Taste zu verhindern. Dialoge lassen sich jederzeit mit der `Escape`-Taste abbrechen.
* **Klicksparende Toast-Benachrichtigungen:** Kurze Statusrückmeldungen (z. B. *„API-Schlüssel in die Zwischenablage kopiert!“*, *„Schnellzugriff gespeichert“*) erscheinen als nicht-blockierende Toast-Karten in der rechten unteren Bildschirmecke und blenden sich nach 3,5 Sekunden automatisch aus.

---

## 2. System-Setup & Basis-Konfiguration

### 2.1 Umgebungskonfiguration (.env)
Die Grundeinstellungen des Systems werden in der Datei `.env` im Anwendungs-Hauptverzeichnis definiert. Verwende `.env.example` als Vorlage:

```bash
# Sichere Produktions-Einstellungen:
APP_ENV=production
APP_DEBUG=false
DISPLAY_ERRORS=Off
APP_URL=https://itsm.beispiel-domain.de
APP_PORT=8080
APP_TIMEZONE=UTC
APP_DISPLAY_TIMEZONE=Europe/Berlin
APP_LOCALE=de
APP_FALLBACK_LOCALE=de
# Optionaler Override freigegebener Sprachen (leer = Steuerung über /admin/settings/platform?tab=localization):
APP_ENABLED_LOCALES=
```

* **Anwendungsversion, Docker-Drift & Online-Update-Prüfung (`/admin/settings/system?tab=system`):** Die aktuell installierte ServiceAnker-Version wird zentral aus der Datei `VERSION` gelesen und sowohl im Diagnose-Banner unter **System & Betrieb → Systembetrieb & Technik** als auch im Footer für angemeldete Benutzer angezeigt. Auf der öffentlichen Login-Seite wird die Versionsnummer aus Härtungsgründen bewusst nicht ausgegeben. Die Karte **„Versionen & Update-Prüfung“** erkennt automatisch, ob ServiceAnker im **Docker-Container** oder auf **Bare-Metal** läuft, und vergleicht im Docker-Betrieb bereits beim Laden vollständig offline die aktive PHP- und MySQL-Laufzeit mit den gepinnten `@sha256`-Basis-Images aus `Dockerfile` und `docker-compose.yml` (inkl. sofortiger Warnung und kopierbarer `docker compose`-Befehle, falls ein laufender Container nach einem Update noch nicht neu gebaut wurde). Über **„Jetzt auf Updates prüfen“** kannst du jederzeit explizit eine HTTPS-Prüfung gegen GitHub Releases (ServiceAnker), `php.net` und Docker Hub (inkl. Multi-Arch-Digest-Vergleich für Basis-Image-Sicherheits-Rebuilds, Datenbank und optionalem Mailpit-Dev-Container) auslösen – beim normalen Seitenaufruf entstehen keine ausgehenden Internetverbindungen; ein konfigurierter `OUTBOUND_HTTP_PROXY` wird automatisch genutzt, und das letzte Ergebnis wird lokal zwischengespeichert (im öffentlichen Demo-Modus sowie für Revisoren ist das Auslösen der Online-Prüfung gesperrt).
* **System-Logs in der Web-GUI (`/admin/settings/system?tab=logs`, `SystemLogController`):** Über die dedizierte, im Vier-Augen-Prinzip geschützte Berechtigung `system.logs.view` (standardmäßig für Administratoren aktiv, im öffentlichen Demo-Modus vollständig gesperrt) kannst du alle regulären `*.log`-Dateien unter `storage/logs/` (u. a. `php_error.log`, `worker.log`, `cron.log`, Apache-/Nginx-Logs) sowie rotierte Generationen (`*.log.<N>` und `.gz`-Archive on-the-fly dekomprimiert) direkt im Browser analysieren. Der Viewer bietet eine strukturierte Ansicht mit einklappbaren PHP-Stacktraces, umschaltbare Rohzeilen-Ansicht, Vollbild-Fokusmodus, serverseitige Rückwärts-Suche (Volltext & Schweregrad bis 10 MiB / 50.000 Zeilen Scan-Fenster), Nachladen älterer Zeilen, optionales Live-Tail (5 s, ohne Verlängerung des Session-Idle-Timeouts) sowie redaktierte Downloads der kompletten Datei oder des gefilterten Ausschnitts (`GET /admin/settings/system/logs/download`). Zugangsdaten, Einmal-Token-URLs (z. B. Passwort-Reset- und Feedback-Links), Provider-API-Keys, Passwörter, Session-Cookies, PEM-Schlüsselblöcke und DSN-Credentials werden in Ansicht und Download automatisch durch `[REDACTED]` ersetzt, während IP-Adressen für die Fehlerdiagnose lesbar bleiben; bei Downloads werden zusätzlich ANSI-Escape- und Steuerzeichen entfernt, und alle Log-Endpunkte sind rate-limitiert. Mit zusätzlicher Berechtigung `system.settings` lässt sich die atomare `copytruncate`-Log-Rotation direkt per Klick anstoßen (`POST /admin/settings/system/logs/rotate`); Downloads und manuelle Rotationen werden im Änderungsprotokoll (Audit-Log) festgehalten. Bei unbehandelten HTTP-500-Fehlern erzeugt ServiceAnker eine eindeutige Fehler-Referenz-ID (`ERR-YYYYMMDD-XXXXXX`), die im Fehlerprotokoll und auf der Fehlerseite angezeigt wird – berechtigte Administratoren springen von dort per 1-Klick-Button direkt in die vorgefilterte Log-Suche. Im Docker-Betrieb protokolliert der Hintergrund-Worker seine Ausgaben zusätzlich in `storage/logs/worker.log`.
* **Sprache & Region (`/admin/settings/platform?tab=localization`):** Im eigenen Reiter *„Sprache & Region“* unter **System & Betrieb → Plattform & Oberfläche** legst du die Instanz-Standardsprache fest, aktivierst oder deaktivierst installierte Sprachpakete (standardmäßig sind **Deutsch** und **Englisch** aktiv, inkl. Anzeige des Abdeckungsgrads) und steuerst optional die automatische Browser-Spracherkennung (`Accept-Language`) für Gäste und die Demo-Umgebung. Jede Änderung wird im Änderungsprotokoll (Audit-Log) protokolliert. Ist `APP_ENABLED_LOCALES` in `.env` gesetzt, hat diese Vorgabe Vorrang vor den Datenbank-Schaltern.
* **Performance & Worker-Skalierung (`.env`):** Im Docker-Container ist PHP OPcache standardmäßig aktiv (`OPCACHE_VALIDATE_TIMESTAMPS` wird im Produktivbetrieb automatisch auf `0` und in Dev/Test auf `1` gesetzt). Bei höherem Mail-Aufkommen kannst du `MAIL_QUEUE_BATCH_SIZE` (Standard `50`, bis `500`) anpassen und zeitkritische Hintergrund-Queues von langlaufenden Synchronisations-Jobs über `WORKER_PROFILE` trennen (`all` = alle Jobs, `fast` = SLA, Mail, Webhooks, Wiedervorlagen & IRM-Provisionierung, `slow` = Schwachstellen-Feeds, CMDB-Sync, Audits & DSGVO-Bereinigung; CLI: `php bin/worker.php run-all --profile=fast` bzw. `list-fast`/`list-slow`).

### 2.2 Kryptografischer Schlüssel (APP_KEY)
Der `APP_KEY` ist das fundamentale Master-Secret für die AES-256-GCM Verschlüsselung aller Drittsystem-Passwörter (LDAP, IMAP, SMTP, MS Graph Secrets).
* Erstelle einen Schlüssel mit 32 Zufalls-Bytes (64 Hex-Zeichen):
  ```bash
  openssl rand -hex 32
  ```
* Trage diesen Schlüssel in die `.env` ein:
  ```env
  APP_KEY=d8f1e4b8c9a0...
  ```
> [!IMPORTANT]
> **Schlüsselsicherheit:** Verliere den `APP_KEY` nicht! Ohne diesen Schlüssel können verschlüsselte Passwörter in der Datenbank nicht wieder entschlüsselt werden. Ein Ändern des Schlüssels erfordert das Neueintragen aller externen Kontopasswörter.

### 2.3 SSL/TLS-Zertifikate & HTTPS-Erzwingung (HSTS)
Unter **System & Betrieb → Systembetrieb & Technik → SSL/TLS & HTTPS** (`/admin/settings/system?tab=ssl`) können eigene Zertifikate im PEM-Format hinterlegt werden:

1. **Zertifikatskette (PEM):** Füge das Server-Zertifikat und ggf. Intermediate-CAs ein.
2. **Privater Schlüssel (PEM):** Füge den unverschlüsselten RSA- oder EC-Privatschlüssel ein.
3. **Validierung vor Speicherung:** Das System führt automatisch `openssl_x509_check_private_key()` aus. Stimmen Schlüssel und Zertifikat nicht überein, wird die Speicherung mit einer Fehlermeldung verweigert.
4. **HTTPS-Erzwingung & HSTS aktivieren:**
   * Setze den Haken bei *„HTTPS für alle Anfragen erzwingen“*.
   * Das System leitet unverschlüsselte HTTP-Anfragen per HTTP 301 auf HTTPS um und sendet den Header `Strict-Transport-Security: max-age=31536000; includeSubDomains`.
   * **Schutz vor Lockout:** Die HTTPS-Erzwingung kann nur aktiviert werden, wenn ein gültiges, nicht-abgelaufenes Zertifikat hinterlegt ist. Beim Löschen des Zertifikats wird HTTPS-Erzwingung automatisch deaktiviert.

### 2.4 Wartungsmodus & Worker-Drain-Guard
Für geplante Updates oder Datenbankmigrationen kann der Wartungsmodus über das GUI oder per API aktiviert werden:

* **Aktivierung über WebGUI:** Unter **System & Betrieb → Systembetrieb & Technik → Wartungsmodus & Drain** (`/admin/settings/system?tab=maintenance`) optional im Feld *„Voraussichtliches Wartungsende (optional)“* ein Datum mit Uhrzeit (oder über die Schnellauswahl `+15 Min.`, `+30 Min.`, `+1 Std.`, `+2 Std.`) wählen und anschließend *„Wartungsmodus aktivieren“* betätigen. Bleibt das Feld leer, zeigt die Wartungsseite weiterhin den Standardhinweis (*„wenige Minuten“*) an.
* **Voraussichtliches Wartungsende nachträglich anpassen:** Dauern laufende Arbeiten länger als erwartet, kannst du den Zeitpunkt während des aktiven Wartungsmodus jederzeit über *„Zeitpunkt aktualisieren“* (`POST /api/admin/maintenance/schedule`) verschieben oder über *„Leeren“* wieder entfernen – ohne den Wartungsmodus zu unterbrechen. Überschreitet die aktuelle Uhrzeit das geplante Ende, markiert das Admin-Banner die Überschreitung und die Wartungsseite weist Anwender transparent auf die Verzögerung hin.
* **Aktivierung über API / CLI:**
  ```bash
  # Schalterdatei im Storage-Verzeichnis erstellen:
  touch storage/maintenance.flag
  ```
* **Auswirkungen:**
  * **Web-Benutzer:** Nicht-Administratoren erhalten HTTP 503 mit einer Wartungsansicht (inkl. optionalem voraussichtlichem Abschlusszeitpunkt und passendem `Retry-After`-Header). Angemeldete Administratoren können weiterhin das System bedienen und sehen im globalen Wartungsbanner ebenfalls das gesetzte Zielende.
  * **Hintergrund-Worker (Drain-Guard):** Alle periodischen CLI-Skripte (`cron_sla_check.php`, `cron_mail_ingest.php` etc.) erkennen das Flag über `cli/bootstrap_cli.php` und pausieren sofort kontrolliert, um Dateninkonsistenzen während Wartungsarbeiten auszuschließen.
  * **Verwaiste Queue-Jobs bereinigen:** Bleibt nach einem unsauberen Prozessabbruch ein Eintrag in einer der vier Warteschlangen (`mail_queue`, `webhook_queue`, `irm_provisioning_queue`, `cmdb_sync_queue`) länger als 15 Minuten im Status *In Verarbeitung* stehen, während der zugehörige Worker nachweislich ruht, markiert die Ruhe-Prüfung diesen als **verwaist**, verlinkt direkt in die betroffene Queue und bietet die revisionssichere Aktion **„Verwaiste Queue-Jobs zurücksetzen“** an, damit die Drain-Phase sauber abschließen kann.
* **Deaktivierung:** Schalter in der GUI deaktivieren oder `rm storage/maintenance.flag`.

### 2.5 Nativer Bare-Metal- & On-Premises-Setup-Assistent (Linux & Windows Server IIS/FastCGI)
Für den nativen Betrieb auf dedizierten Linux-Servern (z. B. Debian 12, Ubuntu 24.04, RHEL/Rocky Linux 9) oder **Microsoft Windows Server (2019 / 2022 / 2025) mit IIS 10+ und PHP-FastCGI** ohne Docker bietet ServiceAnker einen geführten CLI-Assistenten:

* **Start des Assistenten:**
  ```bash
  # Direkt via PHP (interaktive Auswahl zwischen Apache 2.4, Nginx und IIS 10+):
  php cli/setup_baremetal.php

  # Unter Linux über das Deployment-Skript:
  ./deploy.sh --bare-metal

  # Unter Windows Server (PowerShell / CMD) direkt im IIS-Modus:
  .\deploy.ps1 --iis
  # (Alternativ interaktiv beim Start von .\deploy.ps1 über Option [2])
  ```

* **Wichtige CLI-Flags:**
  * `--check`: Führt ausschließlich die Pre-Flight-Prüfung aus (PHP ≥ 8.2, Treiber `pdo_mysql`/`pdo_pgsql`/`pdo_sqlsrv`, `intl`, `imap`, `zip`, `openssl`, Schreibrechte) und beendet mit Exit-Code 0 bzw. 1.
  * `--generate-only`: Generiert alle Webserver- und Worker-Konfigurationsdateien aus der vorhandenen `.env` in `storage/install/`, ohne Änderungen am System vorzunehmen.
  * `--iis` / `--webserver=iis`: Wählt direkt Microsoft IIS 10+ & PHP-FastCGI als Zielplattform vor und erkennt automatisch den Pfad zu `php-cgi.exe` (Non-Thread-Safe x64).

* **Generierte Konfigurationsdateien in `storage/install/`:**
  1. `serviceanker-apache.conf`: Gehärteter Apache 2.4 VirtualHost mit `DocumentRoot /public`, Security-Headern und Pfadsperren.
  2. `serviceanker-nginx.conf`: Nginx Server Block mit FastCGI-Pass zu PHP-FPM.
  3. `serviceanker-worker.service`: Systemd Service Unit zur dauerhaften Ausführung des Hintergrund-Workers (`bin/worker.php daemon`).
  4. `serviceanker-crontab.txt` & `serviceanker-logrotate.conf`: Vorlagen für Cron (`bin/worker.php run-all` & `gdpr:cleanup`) und Log-Rotation.
  5. `serviceanker-web.config`: Gehärtete IIS 10+ Konfiguration (entspricht `public/web.config` im Repository mit URL-Rewrite, Request-Filtering, `removeServerHeader="true"` und Security-Headern).
  6. `serviceanker-iis-setup.ps1`: Ausführbares PowerShell-Provisioning-Skript (als Administrator) zur Einrichtung des isolierten Application Pools (`ApplicationPoolIdentity`), des PHP-FastCGI-Prozesspools, der IIS-Website (Physical Path auf `public\`), optionalem HTTPS-Binding aus `Cert:\LocalMachine\My`, Freigabe der Rewrite-Servervariable `HTTP_AUTHORIZATION` (für SCIM 2.0 Bearer-Tokens) sowie restriktiver NTFS-Berechtigungen via `icacls.exe` (Read & Execute auf Code, Modify ausschließlich auf `storage\`).
  7. `serviceanker-windows-worker-tasks.ps1`: PowerShell-Skript zur Registrierung der geplanten Hintergrundaufgaben in der Windows-Aufgabenplanung (`ServiceAnker-Worker-Cycle` im 1-Minuten-Intervall mit `bin/worker.php run-all` sowie `ServiceAnker-GDPR-Cleanup` täglich um 02:30 Uhr mit `bin/worker.php gdpr:cleanup`).
  8. `serviceanker-php-iis.ini`: Gehärtetes PHP-INI-Profil speziell für Windows Server & IIS FastCGI (`cgi.force_redirect=0`, `cgi.fix_pathinfo=1`, `fastcgi.impersonate=1`, `fastcgi.logging=0`, `open_basedir`, `disable_functions`).

* **Automatisierter Installationsbericht (`storage/install/` & `storage/logs/`):**
  Nach jedem Deployment (sowohl Docker als auch Bare-Metal) sowie bei Ausführung von `php cli/generate_install_report.php` wird ein strukturierter Installationsbericht abgelegt:
  * `storage/install/installation_report.md`: Lesbarer Markdown-Bericht zur Systemdokumentation.
  * `storage/install/installation_report.json`: Maschinenlesbare JSON-Zusammenfassung.
  * `storage/logs/installation_report_<zeitstempel>.md`: Historisiertes, revisionssicheres Logfile im Storage-Archiv.
  * **Inhalt:** PHP-SAPI & Modulprüfung, Datenbankverbindung, Serverversion, Anzahl ausgeführter Migrationen, Verzeichnisberechtigungen, Sicherheits-Check (maskierter `APP_KEY`, Debug-Status) und konkrete Aktivierungsbefehle.

### 2.6 Zentrales Dokumentations-Center & Master-Katalog (/docs)
Die vollständige System-, Architektur- und Feature-Dokumentation ist als einheitliches Dokumentations-Center (`DocumentationController`) nahtlos in die Hauptnavigation und die Wissensdatenbank eingebunden:
* **Administrativer Dokumenten-Explorer:** Unter `/documentation/admin` (erreichbar über den Sidebar-Footer *„ServiceAnker Dokumentation“* sowie den Kompatibilitäts-Alias `/admin/documentation`) steht das vollständige Dokumentations-Center mit voller Fensterhöhe zur Verfügung:
  * **Master-Dokumentation:** Technische Gesamtdokumentation, Administrator-Handbuch, Benutzer-Handbuch, Berechtigungsreferenz, Roadmap, Änderungshistorie (`CHANGELOG.md`, für interne Rollen auch direkt über die Versionsnummer `vX.Y.Z` im App-Footer erreichbar).
  * **Architektur & Richtlinien:** Architekturentscheidungen (ADRs), Spezifikationen v3, GUI-Guidelines, KI-Governance (`ai_guidelines.md`), Hardening-Leitfaden, Verzeichnisstruktur.
  * **Feature-Spezifikationen:** Alle detaillierten Spezifikationsdokumente zum direkten Nachschlagen.
* **Automatische Sprachauflösung & Fallback-Hinweis:** Das Dokumentations-Center wählt Handbücher automatisch passend zur aktiv eingestellten Benutzersprache aus (`docs/en/` für Englisch, `docs/` für Deutsch). Ist ein einzelnes Dokument (z. B. eine historische Detail-Spezifikation oder Architektur-Richtlinie) noch nicht in der gewählten Sprache vorhanden, wird nahtlos die Fallback-Fassung geladen und oberhalb des Dokuments durch ein dezentes Sprachhinweis-Banner kenntlich gemacht. Alle internen Querverweise bleiben sprachneutral kanonisch, sodass die gewählte Sprache beim Navigieren erhalten bleibt.
* **Automatische Link-Standardisierung:** Alle internen Querverweise auf `.md`-Dateien (z. B. `hardening.md`, `PERMISSIONS.md`, `TECHNICAL_DOCUMENTATION.md`) sowie historische Handbuch-Pfade werden vom Markdown-Renderer automatisch und dynamisch in `/documentation/admin?doc=...` (bzw. `/documentation/user?doc=...`) transformiert. Ungültige relative Browser-Links wie `/admin/hardening.md` sind dadurch vollständig ausgeschlossen.
* **Rollenbasierte Zugriffstrennung:** Melder und Bearbeiter erhalten über `/documentation/user` eine rollenangepasste Sicht, während unberechtigte Dokumenten-Aufrufe mit einer Fehlermeldung abgefangen werden.
* **Konfigurierbare Sichtbarkeit der Benutzer-Handbücher:** Unter **System & Betrieb → Plattform & Oberfläche → Handbuch-Sichtbarkeit** (`/admin/settings/platform?tab=documentation`) können Administratoren (`system.settings`) jedes der 25 anwenderseitigen Dokumente (Master-Dokumente inkl. `CHANGELOG.md`, Rollen-Handbücher sowie Anwendungs-Basis und 16 Modul-Handbücher) einzeln ein- oder ausblenden (`POST /admin/settings/documentation/visibility`, direktes Speichern inkl. Audit-Log) sowie direkt in das Dokumentations-Center (`/documentation/admin`) springen. Der technische Modulstatus bildet dabei stets die Obergrenze (deaktivierte Module bleiben automatisch ausgeblendet). Wird `CHANGELOG.md` ausgeblendet, entfällt auch die Verlinkung der Versionsnummer im App-Footer für Nicht-Administratoren/Nicht-Revisoren; wird ein aktives Modul-Handbuch ausgeblendet (z. B. IRM bei reiner Stellennutzung), werden auch die zugehörigen Abschnitte im Haupt-Benutzerhandbuch (`USER_MANUAL.md`) automatisch entfernt; bei 0 sichtbaren Dokumenten einer Rolle werden die Einstiegs-Links in Sidebar und Wissensdatenbank ausgeblendet und `/documentation/user` zeigt einen Leerzustand. Administratoren und Revisoren behalten im administrativen Dokumentations-Center (`/documentation/admin`) jederzeit Vollzugriff.
* **Übersichtliche, einklappbare Dokumenten-Sidebar:** Alle Kategorien (Master, Rollen, Modul-Handbücher, Architektur, Feature-Spezifikationen) lassen sich per Klick auf-/zuklappen und zeigen die jeweilige Dokumentanzahl an (Zustand wird lokal im Browser gespeichert; bei umfangreichen Katalogen starten nur Master-Dokumentation und die aktive Kategorie geöffnet). Modul-Handbücher werden ohne redundante Kategorie- oder Nummernpräfixe mehrzeilig und vollständig lesbar dargestellt, Feature-Spezifikationen tragen ihre Kennung kompakt vor dem Titel, und die gesamte Seitenleiste lässt sich am Desktop für maximale Lesebreite einklappen (mobil startet sie kompakt eingeklappt). Die Live-Suche filtert mehrwortfähig über Titel, Dateinamen und Kategorien, klappt Treffer-Gruppen automatisch auf und blendet leere Kategorien aus.
* **Fokussierte Vollbild- & Druckansicht:** Jedes Dokument kann direkt unter `/documentation/admin?doc=<Dateipfad>` adressiert werden und bietet einen 1-Klick Druck- und PDF-Export.

### 2.7 Modulare Architektur & Steuerung einzelner Fachmodule
ServiceAnker unterstützt eine modulare Architektur. Unternehmen können das System schrittweise einführen (z. B. zunächst reines Berechtigungs- und Rollenmanagement via IRM, bevor Ticketing oder CMDB freigeschaltet werden):

* **Verwaltungsoberfläche:** Unter **System & Betrieb → Plattform & Oberfläche → Module & Funktionen** (`/admin/settings/platform?tab=modules`) werden die konfigurierbaren Fachmodule verwaltet:
  * `ticketing` (Störungen, Service Requests, Zuweisungen, Mail-Ingest)
  * `change_management` (RFCs, Genehmigungsketten, Phasenübergänge)
  * `problem_management` (Problem Management, Ursachenanalyse / RCA, 5-Why, Workaround-Broadcasting, KEDB)
  * `major_incidents` (Major Incident Management, Krisen-Workflow, Incident-Swarming, Stakeholder-Broadcasts, Live-War-Room, PIR)
  * `cmdb` (Configuration Items, Beziehungen, Asset-Tracking)
  * `irm` (Identity & Rights Management, Berechtigungskatalog, Rezertifizierung)
  * `knowledge_base` (Wissensdatenbank, Lösungsartikel, Deflection)
  * `reporting_csat` (Enterprise Reporting, CSAT-Zufriedenheitsanalysen, DSGVO)
  * `status_page` (Öffentliche Service-Statusseite, Incident-Broadcasts)
  * `ai_assistant` (KI-Assistenten, automatische Triage, 3-Punkte-Zusammenfassungen, Antwortentwürfe)
  * `canned_responses_macros` (Textbausteine & 1-Klick-Aktions-Makros)
  * `contract_and_license_management` (IT-Vertragsmanagement, Kündigungsfristen-Monitor, SAM-Lizenzpools, DIN-66399-Ausmusterung)
* **Technisches Vier-Augen-Prinzip (Dual Control):**
  * Jede Statusänderung (sowohl Deaktivierung als auch Reaktivierung) erfordert zwingend zwei unabhängige Administratoren.
  * **Erstes Auge (Antragsteller):** Ein Administrator stellt unter Angabe einer sachlichen Begründung (mindestens 10 Zeichen) einen Freigabeantrag (`POST /admin/settings/modules/request`).
  * **Zweites Auge (Prüfer):** Ein zweiter Administrator prüft den Antrag im Bereich *„Offene Freigabeanträge“* und genehmigt oder lehnt diesen ab (`POST /admin/settings/modules/review`).
  * **Selbstfreigabeverbot:** Der antragstellende Administrator kann den eigenen Antrag technisch nicht selbst freigeben (`requestedByUserId !== reviewerUserId`).
* **Vorrang von Umgebungsvariablen (`.env`):**
  * In Hosting- oder Multi-Tenant-Umgebungen können Module über `MODULE_*_ENABLED=true|false` fest vorgegeben werden.
  * Gesetzte `.env`-Werte übersteuern die Datenbank und sperren den Schalter im Cockpit mit dem Hinweis *„Fixiert via .env“*.
* **Zugriffsschutz & Ausfallverhalten:**
  * Aufrufe von Routen deaktivierter Module werden durch die `ModuleEnabledMiddleware` mit HTTP 403 abgefangen und zeigen eine informative Hinweisseite (`views/errors/module_disabled.php`).
  * Ist das Ticketing deaktiviert, pausiert der E-Mail-Ingest (`cli/cron_mail_ingest.php`) kontrolliert mit Log-Hinweis und in der Mail-Administration erscheint ein Warnbanner.
  * In der Sidebar wird das Menü *„Tickets“* bei inaktivem Ticketing durch den schlanken Menüpunkt *„Aufträge“* (`/orders`) ersetzt, falls IRM aktiv ist.

### 2.8 Startseiten- & Dashboard-Personalisierung (Widget-Steuerung)
Unter **System & Betrieb → Plattform & Oberfläche → Startseite & Widgets** (`/admin/settings/platform?tab=dashboard`) kann der Administrator die zentrale Startseite für alle Benutzer konfigurieren:

* **Widget-Auswahl:**
  * `smart_search`: Intelligente Schnellsuche & Wissensdatenbank
  * `action_tiles`: Aktionskacheln & Direkteinstieg
  * `ticket_stats`: Ticket-Statistiken (Störungen & Anfragen)
  * `irm_stats`: Berechtigungsstatistiken (IRM)
  * `audit_logs`: Letzte Protokolleinträge (Audit-Trail)
* **Automatische Abhängigkeitsprüfung:**
  * Jedes Widget prüft sein zugrundeliegendes Fachmodul. Ist das Modul inaktiv, wird das Widget auf der Startseite automatisch unterdrückt.
  * In der Administration wird der Abhängigkeitsstatus transparent als Warn- oder Erfolgs-Badge angezeigt.
* **Rollenadaptives Startseiten-Cockpit & 4AP-Fokus:** Die Startseite (`/`) passt ihren Einstiegsbereich automatisch an das jeweilige ITIL-Rollenprofil an (Melder, Bearbeiter, Teamleitung, Genehmiger, Inventarverwalter, Prüfer, Administrator) und blendet für Systemadministratoren bei offenen 4-Augen-Berechtigungs- oder Modulanträgen einen prioritären Aktionsbanner ein. Alle konfigurierten Widget-Schalter bleiben dabei wirksam.
* **Audit-Protokollierung:** Jede Änderung an der Startseitenkonfiguration wird im Audit-Log revisionssicher unter `dashboard_widget_toggled` festgehalten.

### 2.10 Globales Erscheinungsbild, Farbschemata & Corporate Design
Unter **System & Betrieb → Plattform & Oberfläche → Erscheinungsbild & Farben** (`/admin/settings/platform?tab=appearance`) sind Markenidentität (White-Labeling) und Farbschema in zwei klar getrennten Karten organisiert:

1. **Markenidentität & White-Labeling (`BrandingService`, schema-unabhängig):**
   * **Portalname / App-Titel & Login-Untertitel:** Gilt unabhängig vom gewählten Farbschema für Sidebar, Browser-Tab (`<title>`), Login-/Auth-Seiten, Footer, öffentliche Seiten (Wartungsseite, Status-Page, Fehlerseiten), unmodifizierte Standard-E-Mail-Vorlagen, Fallback-Absendername, MFA-TOTP-Issuer sowie Kopf-/Fußzeilen, Dateinamen und Metadaten generierter PDF-Dossiers (bei unverändert neutralem Drucklayout).
   * **Logos & Favicon:** Hochladen eines Logos für helle Flächen (Standard), eines optionalen Logos für dunkle Hintergründe (automatisch aktiv auf dunkler Sidebar sowie im Dunkel-Modus der Login-Karte) und eines eigenen Favicons (zusätzlich als kompaktes Symbol in der eingeklappten Sidebar). Erlaubt sind `PNG`, `WebP` und streng bereinigtes `SVG` (max. 512 KB) sowie `ICO` fürs Favicon (max. 256 KB); jede Datei lässt sich beim Speichern gezielt entfernen.
   * **Darstellung & Footer-Hinweis:** Wahl zwischen *„Logo + Portalname nebeneinander“* und *„Nur Logo (Wortmarke)“*; bei eigenem Portalnamen bleibt der dezente Footer-Hinweis *„Powered by ServiceAnker“* neben dem AGPL-3.0-Lizenz- und Quellcode-Link dauerhaft aktiv (`POST /admin/settings/branding`, Audit-Log `appearance.branding.updated`).
   * **Schutz im öffentlichen Demo-Modus:** Bei aktiviertem Demo-Modus (`APP_DEMO_MODE=true`) ist die Karte *Markenidentität & White-Labeling* vollständig schreibgeschützt bzw. deaktiviert (inkl. serverseitiger Sperre auf `POST /admin/settings/branding`), um Defacing zu verhindern; das Corporate-Design-Studio darunter bleibt weiterhin testbar.
2. **Kuratierte Enterprise-Farbpaletten (WCAG 2.1 AA, `ColorSchemeService`):**
   * **ServiceAnker Blau (`blue` – Standard):** Klassisches ITSM-Blau (`#2563eb`) mit Schiefer-Seitenleiste (`#0f172a`).
   * **Ozean & Petrol (`teal`):** Ruhige Petrol- und Meeresblautöne (`#0d9488`) für den Schicht- und Leitstandbetrieb.
   * **Smaragd & Natur (`emerald`):** Souveränes Smaragdgrün (`#059669`) mit tiefdunkler Wald-Seitenleiste (`#0b241c`).
   * **Königlich Indigo (`indigo`):** Modernes Indigo-Violett (`#4f46e5`) mit nachtblauer Seitenleiste (`#131633`).
   * **Bernstein & Kupfer (`amber`):** Warme Kupfer- und Bernsteinausprägung (`#b45309`) mit Anthrazit-Seitenleiste (`#1c1917`).
   * **Schiefer & Monochrom (`slate`):** Zurückhaltendes Graphit- und Schiefer-Schema (`#334155`) für maximalen Inhaltsfokus.
3. **Corporate-Design-Studio (`custom` – Benutzerdefiniert für Hell & Dunkel):**
   * **Getrennte Hell- & Dunkel-Konfiguration:** Über eigene Bearbeitungs-Tabs (*Hell-Modus* / *Dunkel-Modus*) legst du pro Modus **7 Kernfarben** (Primärfarbe, Button-Schrift, Seitenhintergrund, Kartenfläche, Haupttext, Sidebar-Fläche, Sidebar-Text) direkt fest. Über **5 aufklappbare Feintuning-Gruppen** (*Flächen & Tabellen*, *Rahmen & Formulare*, *Typografie-Nuancen*, *Sidebar & Topbar* inkl. eigener Topbar-Farben sowie *Primär- & Akzent-Nuancen*) lassen sich weitere 20 Detail-Tokens aus dem automatischen Modus („Auto“) gezielt individuell überschreiben.
   * **Startvorlagen & 1-Klick-Dunkel-Ableitung:** Jede der 6 kuratierten Paletten lässt sich als Ausgangsbasis ins Studio laden. Solange im Dunkel-Tab nichts manuell verändert wurde, bleibt der Dunkel-Modus automatisch synchron; ab der ersten manuellen Bearbeitung wird entkoppelt, und über *„Dunkel-Modus aus Hell ableiten“* steht jederzeit eine Neuberechnung in drei Grundstimmungen (*Neutral-Anthrazit*, *Tief-Schiefer*, *Subtil markengetönt*) bereit.
   * **Kombinierte Live-Vorschau, 5-Punkte-WCAG-Prüfung & JSON-Export/-Import:** Eine interaktive Mini-UI-Vorschau (Hell, Dunkel oder nebeneinander) plus optionale Live-Anwendung auf der aktuellen Seite zeigen jede Änderung sofort an. Pro Modus werden 5 reale Flächen-Kontrastpaare (Haupttext/Karte, Sekundärtext/Karte, Sidebar-Text/Sidebar, Button-Text/Primär, Topbar-Text/Topbar) nach WCAG 2.1 geprüft und lassen sich per 1-Klick optimieren. Über **JSON exportieren** (`GET /admin/settings/appearance/export`) und **JSON importieren** überträgst du abgestimmte Farbkonzepte direkt zwischen Test- und Produktivinstanzen (`POST /admin/settings/appearance`, Audit-Log `appearance.settings.updated`).
   * Einzelne Benutzer steuern weiterhin individuell ihren bevorzugten Helligkeitsmodus (System / Hell / Dunkel). Druckansichten (`@media print`) und generierte Compliance-PDF-Dossiers bleiben für Dokumentenechtheit stets im neutralen Standard-Drucklayout.

### 2.9 Konfigurierbare Ticket-Statusübergänge: ITIL-Regelwerk vs. Individuell
Unter **Service-Konfiguration → Ticket-Statusübergänge** (`/admin/transitions`, rückwärtskompatibler Alias `/admin/settings?tab=transitions`) können Administratoren steuern, nach welchem Regelwerk die [`TicketStateMachine`](../app/Services/TicketStateMachine.php) Statuswechsel für Tickets validiert:

1. **Modus 1: Striktes ITIL-v4-Regelwerk (`itil` – Standard):**
   * Erzwingt das klassische, mehrstufige ITIL-Phasenmodell.
   * Ein neues Ticket (`new`) muss zwingend zuerst zugewiesen (`assigned`) oder in Bearbeitung (`in_progress`) genommen werden, bevor eine Rückfrage gestellt (`pending_customer` / `pending_vendor`) oder das Ticket geschlossen (`closed`) werden kann.
   * Ein geschlossenes Ticket (`closed`) ist endgültig abgeschlossen und kann nicht wieder geöffnet werden.
2. **Modus 2: Individuell steuerbare Statusübergänge (`custom`):**
   * Ideal für kleinere und mittlere Betriebe (KMU) oder flache Service-Desk-Strukturen, in denen Bearbeiter und Administratoren ohne künstliche Zwischenschritte direkt aus dem Status *„Neu“* per E-Mail eine Rückfrage stellen (*„Warten auf Kunde“*) oder erledigte Tickets sofort schließen möchten.
   * **Schnellvorlagen (1-Klick-Presets):**
     * **Vorlage „Praxis / KMU (Flexibel)“ laden:** Schaltet direkte Übergänge von *Neu* nach *Warten auf Kunde*, *Warten auf Drittanbieter* und *Geschlossen* sowie die Wiedereröffnung geschlossener Tickets durch das IT-Personal frei.
     * **Vorlage „ITIL-Standard“ laden:** Lädt die klassische ITIL-Übergangsmatrix als Ausgangsbasis in die Checkboxen.
   * **Interaktive Übergangs-Matrizen:**
     * **Matrix 1 – IT-Personal (`agent`, `teamlead`, `asset_manager`, `admin`):** Freie Festlegung für jeden der 7 Ausgangsstatus (*Von Status*), in welche Zielstatus (*Nach Status*) gewechselt werden darf.
     * **Matrix 2 – Melder / Endanwender (`requester`):** Steuerung, aus welchen Status der Ersteller eines Tickets selbstständig einen Statuswechsel auslösen darf (Standard: `pending_customer` &rarr; `in_progress`, `resolved` &rarr; `closed`, `resolved` &rarr; `in_progress`).
   * **Konfigurierbare Pflichtfeld-Regeln:**
     * *Lösungstext (`resolution_summary`) bei Wechsel auf „Gelöst“ oder „Geschlossen“ erzwingen* (Standard: aktiv).
     * *Begründung / Rückfrage-Kommentar bei Wechsel auf „Warten auf Kunde“ oder „Warten auf Drittanbieter“ erzwingen* (Standard: aktiv).
     * *Begründungs-Kommentar beim Wiedereröffnen aus „Gelöst“ oder „Geschlossen“ erzwingen* (Standard: aktiv).
3. **Unveränderliche Sicherheitsinvariante für Revisoren:**
   * Unabhängig vom gewählten Modus bleibt die Rolle `revisor` (`UserRole::REVISOR`) technisch und fachlich immer schreibgeschützt (`allowedNextStatuses()` liefert stets `[]`).
4. **Revisionssicherheit & Reset:**
   * Jede Änderung (`POST /admin/settings/transitions`) sowie das Zurücksetzen auf den ITIL-Standard (`POST /admin/settings/transitions/reset`) wird atomar in `system_settings` gespeichert und im Audit-Log unter `ticket_state_machine_updated` bzw. `ticket_state_machine_reset` protokolliert.
5. **Automatisches Schließen gelöster Tickets (`Gelöst` → `Geschlossen`):**
   * Direkt unterhalb der Übergangs-Matrix befindet sich auf `/admin/transitions` eine **eigenständige Konfigurationskarte** mit separatem Speichern-Button (`POST /admin/settings/transitions/auto-close`), die **unabhängig vom Betriebsmodus** (*ITIL-Standard* oder *Individuell*) arbeitet und beim Zurücksetzen der Übergangs-Matrix unverändert bleibt.
   * **Parameter & Standardwerte:** Aktivierungs-Schalter (Standard: aktiv), gemeinsame Wartezeit in Kalendertagen ab Lösungszeitpunkt (`1–365`, Standard: `7`), Auswahl der einbezogenen Ticket-Typen (Standard: **Incident** & **Service Request** aktiv, **Problem** aus), optionale einmalige **Vorwarn-E-Mail** vor Ablauf (Standard: aktiv, `2` Tage vorher; schützt auch bestehende überfällige Alttickets mit voller Vorwarn-Schonfrist vor überraschender Schließung), Schalter für die **Abschluss-E-Mail** (Standard: aktiv, nutzt zwei eigene bearbeitbare System-E-Mail-Vorlagen ohne doppelte generische Status-Mail) sowie ein optionaler anpassbarer öffentlicher Systemkommentar (Platzhalter `{days}`).
   * **Live-Vorschau & Abschlusssperren:** Die aggregierte Vorschau zeigt ohne Preisgabe vertraulicher Inhalte, wie viele gelöste Tickets aktuell zur Vorwarnung, zum Schließen, wegen Sperren (offene Genehmigungen, Kollaborationen, Unteraufgaben oder Master-Tickets mit offenen Child-Tickets) oder aufgrund einer dauerhaften Einzel-Ausnahme am Ticket vorgemerkt bzw. übersprungen sind.
   * **Hintergrund-Worker:** Die zyklische Ausführung erfolgt über `cli/cron_ticket_auto_close.php` (bzw. `php bin/worker.php ticket:auto-close`) mit Wartungsmodus-Drain-Guard und `flock()`-Überlappungsschutz; sämtliche Änderungen und Schließungen werden revisionssicher im Audit-Log protokolliert.
6. **Wiedervorlagen für Tickets (Follow-ups & Erinnerungen):**
   * Direkt unterhalb der Auto-Close-Karte befindet sich auf `/admin/transitions` eine **eigenständige Konfigurationskarte** (`POST /admin/settings/transitions/follow-up`) mit aggregierter Live-Vorschau (fällige und geplante Wiedervorlagen).
   * **Parameter & Standardwerte:** Aktivierungs-Schalter (Standard: aktiv), Standard-Uhrzeit für Schnellwahl-Presets und Tageseingaben (Standard: `09:00`), Standard-Vorbelegung für den **stillen internen Rückwechsel** von *Warten* auf *In Bearbeitung* bei Fälligkeit (ohne Status-E-Mail an den Melder), Standard-Vorbelegung für das **automatische Aufheben bei eingehender Antwort** (Melder, Mitmelder oder angeschriebener Kontakt) sowie der optionale Schalter **„Wiedervorlage beim Wechsel auf Warten verpflichtend erzwingen“** (Standard: aus).
   * **E-Mail-Vorlage & Hintergrund-Worker:** Die einmalige Erinnerungs-E-Mail (*Ticket: Fällige Wiedervorlage*) lässt sich unter `/admin/mail?tab=templates` anpassen. Die zyklische Verarbeitung erfolgt über `cli/cron_ticket_follow_up.php` (`php bin/worker.php ticket:follow-up`) mit `ProcessLock`-Überlappungsschutz, strikter Melder- und Vertraulichkeits-Isolation sowie Teamlead-/Service-Center-Fallback bei unzugewiesenen Tickets.

#### Gegenüberstellung der Statusübergänge: Striktes ITIL-Regelwerk vs. Praxis-/KMU-Preset

| Aktueller Status | IT-Personal (`agent`, `teamlead`, `asset_manager`, `admin`)<br>**Modus: Striktes ITIL-Regelwerk (`itil`)** | IT-Personal (`agent`, `teamlead`, `asset_manager`, `admin`)<br>**Modus: Praxis / KMU-Preset (`custom`)** | Melder (`requester`)<br>*(Standard-Matrix)* | `approver` & `revisor` |
| :--- | :--- | :--- | :--- | :--- |
| **Neu (`new`)** | `assigned`, `in_progress`, `resolved` | `assigned`, `in_progress`, `pending_customer`, `pending_vendor`, `resolved`, `closed` | – | – |
| **Zugewiesen (`assigned`)** | `in_progress`, `pending_customer`, `pending_vendor`, `resolved` | `new`, `in_progress`, `pending_customer`, `pending_vendor`, `resolved`, `closed` | – | – |
| **In Bearbeitung (`in_progress`)** | `assigned`, `pending_customer`, `pending_vendor`, `resolved` | `new`, `assigned`, `pending_customer`, `pending_vendor`, `resolved`, `closed` | – | – |
| **Warten auf Kunde (`pending_customer`)** | `in_progress`, `resolved`, `closed` | `assigned`, `in_progress`, `pending_vendor`, `resolved`, `closed` | `in_progress` | – |
| **Warten auf Drittanbieter (`pending_vendor`)** | `in_progress`, `pending_customer`, `resolved` | `assigned`, `in_progress`, `pending_customer`, `resolved`, `closed` | – | – |
| **Gelöst (`resolved`)** | `in_progress`, `closed` | `in_progress`, `pending_customer`, `closed` | `closed`, `in_progress` | – |
| **Geschlossen (`closed`)** | *(Endstatus)* | `in_progress` *(Reopen)* | *(Endstatus)* | – |

### 2.10 Zentraler Standard für Beschaffungs- & Compliance-PDF-Dossiers
Unter **Service-Konfiguration → Beschaffungs-Konfiguration → Compliance-PDF** (`/admin/app-procurement/blueprints?tab=pdf`, Berechtigung `can:system.settings`, rückwärtskompatibler Alias `/admin/settings?tab=procurement`) konfigurierst du die organisationsweiten Metadaten für das generierte PDF-Abschluss- und Freigabedossier der Anwendungsbeschaffung:
* **Fester Vollständigkeitsstandard:** Jedes generierte Dossier folgt ausnahmslos einem einheitlichen 10-stufigen Prüfungs- und Revisionsstandard mit maximalem Detailgrad (Steckbrief, Intake-Fragebogen, Phasen & Gates inkl. übersprungener Prüfungen mit Begründung, Checklisten-Antworten, konsolidierte Auflagen, Freigabetabelle mit Quorum-Einzelstimmen, QS-Testprotokoll, Klärungsschleifen, verknüpfte Folge-Artefakte und vollständiges Anlagenverzeichnis).
* **Entfall manueller Signaturblöcke:** Analoge Papier-Unterschriftszeilen entfallen vollständig; die Revisionssicherheit wird digital über das kryptografische SHA-256 Integritätssiegel und Zeitstempel gewährleistet.
* **Chronologie & Audit-Trail (Kapitel 9):** Im Dossier wird automatisch eine chronologische Historie aller Statuswechsel und Phasenübergänge mit Zeitstempel (UTC) und handelndem Benutzer angedruckt.
* **Zentral konfigurierbare Metadaten:**
  * **Dokumententitel (`document_title`):** Hauptüberschrift im Kopfbereich des Dossiers (Standard: *Prüf-, Compliance- & Freigabedossier zur Anwendungsbeschaffung*).
  * **Untertitel & Governance-Referenz (`document_subtitle`):** Regulatorischer Nachweisrahmen (Standard: *Revisionssicherer Nachweis gemäß IT-Governance, Informationssicherheit (ISB) & DSGVO*).
  * **Fußzeilentext (`footer_text`):** Fußzeile auf allen Seiten mit automatischer Ersetzung des Platzhalters `{request_number}` (Standard: *ServiceAnker Compliance-Dossier | Vorgang: {request_number}*).
* **Revisionssicherheit:** Änderungen an den Einstellungen (`POST /admin/settings/procurement-pdf`) werden atomar im Audit-Log unter `procurement.pdf_settings.updated` protokolliert.

---

## 3. Benutzer-, Rollen- & Rechteverwaltung (RBAC)

### 3.1 Benutzerverwaltung & Lebenszyklus
Unter **Benutzer & Zugriff → Benutzer** (`/admin/users`) verwaltest du lokale Benutzerkonten:

* **Benutzer anlegen:** Pflichtangaben sind Benutzername, E-Mail-Adresse, Vor- und Nachname sowie die primäre Rolle. Ein Initialpasswort kann vergeben oder direkt per E-Mail-Einladung angefordert werden.
* **Fehlbedienungszähler zurücksetzen & Konto entsperren:** Sobald für ein Benutzerkonto fehlgeschlagene Anmelde- oder MFA-Versuche erfasst sind (`failed_login_attempts > 0`) oder das Konto vorübergehend gesperrt ist (`locked_until`), kannst du den Zähler in der Benutzerliste (`/admin/users`) sowie in der Bearbeitungsansicht (`/admin/users/{id}/edit`) über die Schaltfläche **„Fehlversuche zurücksetzen“** (`POST /admin/users/{id}/reset-failed-logins`, Berechtigung `can:user.manage`) wieder auf `0` setzen und eine aktive temporäre Kontosperre sofort aufheben. Die Aktion wird atomar im Audit-Log (`action: 'failed_logins_reset'`) protokolliert.
* **Durchgängiger Tabellen-Standard in der Administration (Paginierung, Viewport-Rahmen, schlanke Fußleiste & Vollbildmodus):** Alle wachsenden und durchsuchbaren Administrationslisten – neben Benutzerverwaltung (`/admin/users`), Änderungsprotokoll (`/audit`, `/revisor`) und Datenimport-Verlauf (`/data/history`) nun durchgängig auch Kategorien, Makros, Textbausteine, Ticket-Vorlagen, Mail-Konten, CMDB-API-Keys, Externe CMDB, CMDB-Vorlagen, Beschaffungs-Blueprints sowie DSGVO-Prüflisten (`/admin/gdpr`), Mail-Monitor (`/admin/mail`), CSAT-Rückmeldungen (`/admin/csat`) und die serverseitig SQL-paginierte Webhook-Zustellungs-Warteschlange (`/admin/webhooks`) – bieten einheitliche Paginierung (`Auto / 25 / 50 / 100`, im Audit-Log `Auto / 50 / 100 / 250 / 500`), wobei eigenständige Einzel-Tabellen-Views auf Desktop-Bildschirmen den verfügbaren Fensterbereich mit fixiertem Tabellenkopf und gerätelokalem Standardmodus **„Auto“** (auch im schreibgeschützten Revisor-Modus nutzbar) optimal ausnutzen. Feste Konfigurations-, Stammdaten- und Multi-Tab-Tabellen (z. B. Rollen, 4-Augen-Regeln, Service-Center, Services, SLA-Profile, Change-Vorlagen & Ausbringungstypen, Störungs-Einstiegsbereiche, LDAP, SCIM, Schwachstellen-Feeds sowie Plattform- und Systemeinstellungen inkl. Worker-Status) tragen dieselbe schlanke Fußleiste mit Eintragsanzahl (bei clientseitiger Live-Filterung dynamisch als *„X von Y Einträgen“*) und dem identischen Button **„Vollbild“**. Auf allen Bildschirmgrößen öffnet **„Vollbild“** den abgedunkelten, leicht eingerückten Fokusmodus mit fixiertem Tabellenkopf, einklappbarer Filterleiste (inkl. Aktiv-Zähler für Server- und Client-Filter), flackerfreiem Blättern, automatischer `Auto`-Neuberechnung (ohne Änderung des Normalmodus-Werts) sowie Tab-lokaler Persistenz bis zum Beenden per **„Vollbild beenden“** oder `Esc`.
* **Konto deaktivieren:** Deaktivierte Benutzer können sich nicht mehr anmelden und erhalten keine Benachrichtigungen. Bestehende Ticket-Zuweisungen bleiben zu Revisionszwecken erhalten.

### 3.2 Die 7 ITIL-Standardrollen & benutzerdefinierte Rollen
ServiceAnker verfügt über 7 fest im System verankerte Basisrollen ([`App\Enums\UserRole`](../app/Enums/UserRole.php)):

1. **Admin (`admin`):** Vollzugriff auf alle Systemeinstellungen, Benutzer, Rollen, Vorlagen und Schnittstellen.
2. **Revisor (`revisor`):** Gesetzlicher Revisions- und Prüfmodus. Vollständige Einsicht in Tickets, CMDB, IRM und Audit-Logs, jedoch durch Middleware technisch gegen jede Datenmodifikation gesperrt.
3. **Teamlead (`teamlead`):** Disziplinarische und fachliche Teamleitung. Zuweisung von Tickets innerhalb des Service-Centers, Prioritätsanpassungen, Genehmigungen und Eskalationsmanagement.
4. **Agent (`agent`):** Fachbearbeiter für Incidents, Service Requests und Asset-Pflege.
5. **Asset Manager (`asset_manager`):** Vollwertiger Inventar-, Vertrags- und Lizenzverwalter (`isStaff() = true`) für Configuration Items (CMDB inkl. SACM-Baselines, Drifts, Topologie & externem Sync), IT-Verträge & Software-Lizenzen (SAM inkl. DIN-66399-Ausmusterung), CMDB-Import/-Export, QR-Code-Etiketten, Discovery-Scanner, Go-Live-Transitions und eigenen Self-Service.
6. **Approver (`approver`):** Mitglied des Change Advisory Boards (CAB) oder Freigabeberechtigter für Serviceanfragen und IRM-Rechte.
7. **Requester (`requester`):** Endanwender / Kunde. Kann Störungen melden, eigene Anfragen verfolgen und CSAT-Bewertungen abgeben.

Unter **Administration → Rollen** (`/admin/roles`) können zusätzliche Rollen angelegt und nachträglich über **Bearbeiten** in Name, Beschreibung sowie ihrem technischen **Basistyp** angepasst werden:
* **Systemrollen bleiben geschützt:** Die 7 vordefinierten Systemrollen behalten unveränderlich ihre Stammdaten und ihren Basistyp.
* **Sofortige Wirkung & Service-Center-Sichtbarkeit:** Eine Änderung des Basistyps einer eigenen Rolle wirkt für alle zugeordneten Benutzer unmittelbar beim nächsten Seitenaufruf (z. B. beim Wechsel von *Melder* oder *Asset-Manager* auf *Bearbeiter* oder *Teamleitung*, wodurch betroffene Benutzer sofort in der Service-Center- und Ticket-Auswahl sichtbar werden). Vor dem Speichern weist der Dialog transparent auf betroffene Benutzer sowie auf noch bestehende direkte Service-Center-Zuweisungen hin, falls von einem Bearbeiter-Basistyp weggewechselt wird.
* **Schutz privilegierter Basistypen:** Solange einer eigenen Rolle noch Benutzer zugewiesen sind, ist ein Basistyp-Wechsel hinein in oder heraus aus den privilegierten Basistypen **Administrator** oder **Revisor** technisch gesperrt (Wahrung des Vier-Augen-Prinzips, des Revisor-Schreibschutzes und des Admin-Mindestbestands). Name und Beschreibung können dennoch weiterhin angepasst werden. Jede Änderung wird revisionssicher im Audit-Log protokolliert.
* **Mehrere Benutzer direkt einer Rolle zuweisen (`/admin/roles` → „Benutzer“):** Berechtigte Administratoren (`user.manage`) können über die Schaltfläche **Benutzer** an jeder Rolle mehrere aktive Benutzer per Dual-List-Auswahl (inkl. Suche und Filter nach aktueller Rolle) in einem Schritt dieser Rolle zuweisen sowie im zweiten Reiter alle aktuellen Mitglieder einsehen. Bereits bestehende Mitgliedschaften in benutzerdefinierten Gruppen werden je Benutzer als Badge sowie in einem Live-Auswirkungshinweis transparent ausgewiesen – ein Rollenwechsel bleibt ausdrücklich möglich und die Gruppenmitgliedschaften bleiben erhalten (mit Zusatzhinweis, falls die Zielrolle keinen Bearbeiter-Basistyp besitzt oder Verzeichnis-Mappings aktiv sind). Bei privilegierten bzw. 4-Augen-geschützten Zielrollen greift automatisch das Vier-Augen-Prinzip (separate Freigabeanträge statt sofortigem Wechsel), und der Schutz von mindestens zwei aktiven Systemadministratoren gilt über den gesamten Sammelwechsel hinweg.

### 3.3 Granulare Berechtigungen & Schutz vor Self-Lockout
Jeder Rolle können unter `/admin/roles/{id}/permissions` detaillierte Berechtigungen zugewiesen werden (z. B. `ticket.create`, `ticket.assign`, `cmdb.manage`, `irm.admin`, `system.settings`).

Die Berechtigungsmatrix ist für optimale Übersichtlichkeit in ein- und ausklappbare Funktionsbereiche (`<details class="card-collapsible">`) unterteilt:
* **Bereiche ein-/ausklappen:** Über globale Schaltflächen (*„Alle aufklappen“* / *„Alle einklappen“*) oder Klick auf die jeweilige Bereichs-Kopfzeile können Abschnitte kompakt zusammengefasst werden. Der Status wird lokal im Browser gespeichert (`localStorage`).
* **Aktivitäts-Zähler & Sticky-Speicherleiste:** Jeder Bereich zeigt bereits im eingeklappten Zustand an, wie viele Berechtigungen tatsächlich aktiv zugewiesen sind (ausstehende 4-Augen-Anträge werden separat als *„Ausstehend (4AP)“* markiert und nicht fälschlich angehakt). Eine mitscrollende Speicherleiste am unteren Bildschirmrand zeigt die Live-Gesamtzahl aktiver Berechtigungen und ermöglicht das direkte Speichern ohne Zurückscrollen.
* **Live- & Status-Filterung:** Neben dem Suchfeld für Schlüssel und Beschreibungen filtert ein Status-Dropdown gezielt nach *Alle*, *Nur aktive*, *Nur inaktive*, *4-Augen-geschützt* oder *Ausstehende 4AP* bei automatischer Öffnung relevanter Bereiche. Offene 4-Augen-Freigabeanträge werden Administratoren zudem direkt als Zähler-Badge am Sidebar-Menüpunkt **Rollen & Berechtigungen** angezeigt.

> **Detaillierte Berechtigungs- & Rollenreferenz (`docs/PERMISSIONS.md`):**  
> Eine vollständige Beschreibung aller **133 aktiven Berechtigungen** in 22 Funktionsmodulen, deren exakter technischer und fachlicher Zweck sowie die Gesamt-Matrix über alle Systemrollen hinweg findest du im Referenzdokument [`docs/PERMISSIONS.md`](PERMISSIONS.md) (auch direkt im Dokumentations-Explorer unter `/documentation/admin?doc=PERMISSIONS.md` abrufbar).

> [!IMPORTANT]
> **Schutz vor administrativem Self-Lockout & 4AP-Deadlock:**  
> Das System garantiert auf Service-Ebene ([`UserService`](../app/Services/UserService.php), [`RoleService`](../app/Services/RoleService.php), [`ScimProvisioningService`](../app/Services/ScimProvisioningService.php), [`LdapSyncService`](../app/Services/LdapSyncService.php), [`IrmService`](../app/Services/IrmService.php)), dass stets **mindestens zwei aktive Systemadministratoren** (`UserService::MIN_ACTIVE_ADMINS = 2`) erhalten bleiben. Zudem legt das Seeding (`DatabaseSeeder`) ab Werk immer zwei Administratoren (`admin` und `admin2`) an, damit Vier-Augen-Freigaben direkt nach der Installation ausführbar sind.

### 3.4 Vier-Augen-Prinzip (Dual Control) für kritische Rechte & privilegierte Rollen (PAM)
Für hochsensible Berechtigungen erzwingt ServiceAnker ein striktes technisches **4-Augen-Prinzip (Dual Control)**:

1. **Dynamische Konfiguration (`/admin/roles/dual-control`):**
   * Unter **Administration → Rollen → 4-Augen-Prinzip verwalten** (sowie über den Direktlink **„4-Augen-Prinzip verwalten“** in jeder Rollen-Berechtigungs-Matrix `/admin/roles/{id}/permissions`) kannst du für jede Berechtigung einzeln festlegen, ob deren Vergabe dem Vier-Augen-Prinzip unterliegt (`permissions.requires_dual_control`).
   * **Standard-Vorbelegung & dauerhaft geschützte Strikt-Rechte:** Neben den dauerhaft unentfernbar geschützten Rechten `audit.view_ip` und **`approval.override`** (beide aus der Admin-Wildcard ausgeschlossen; `approval.override` ist ab Werk **keiner** Rolle zugewiesen) sind die zentralen Administrations- und Infrastrukturrechte (`user.manage`, `role.manage`, `system.settings`, `auth_security.manage`, `ldap.manage`, `scim.manage`, `admin.database.manage`, `mail_account.manage`, `webhook.manage`, `cmdb.external.manage` und `system.modules.manage`) ab Werk mit 4AP vorbelegt.
   * **Übergeordnete Genehmigungen (`approval.override`):** Administratoren, Teamleitungen und Prozessverantwortliche dürfen fremde, anderen Personen, Gruppen, Stellen oder Rollen zugewiesene Genehmigungen (Tickets, Changes/CAB, Beschaffungs-Prüf-Gates, IRM-Rezertifizierungen) standardmäßig **nicht** entscheiden. Nur wenn einer Rolle das Sonderrecht `approval.override` explizit über das Vier-Augen-Prinzip zugewiesen wird, darf sie zugängliche Fremdgenehmigungen mit **Pflichtbegründung** übergeordnet entscheiden (unter strikter Wahrung von Selbstgenehmigungssperre, vertraulichen Service-Centern und Mehr-Augen-Quoren sowie revisionssicherer Kennzeichnung im Audit-Log und in der Oberfläche).
   * **4AP-geschützte Aufhebung:** Das Hinzufügen neuer 4AP-Rechte greift sofort. Das **Entfernen** einer bestehenden 4AP-Pflicht erfordert hingegen selbst eine Zweitprüfung (`grant_type = 'dual_control_removal'`) durch einen zweiten Administrator – bis zur Freigabe bleibt der 4AP-Schutz aktiv.
   * Die Konfiguration ist mit einer Live-Suche und ein-/ausklappbaren Modul-Karten ausgestattet; Änderungen werden atomar im Audit-Log historisiert.

2. **Privilegierte Rollen (Kaskadierender Schutz / Inherited Dual Control):**
   * Jede Rolle, die mindestens eine 4AP-geschützte Berechtigung enthält, wird vom System automatisch als **privilegierte 4AP-Rolle** (`🛡️ 4AP-Rolle`) markiert.
   * Werden an einer solchen privilegierten Rolle Berechtigungen hinzugefügt oder geändert, entsteht zwingend ein 4AP-Freigabeantrag.
   * **Strikte 4-Augen-Freigabe & Privilegienparität:** Weder Antragsteller noch der begünstigte Ziel-Benutzer dürfen einen offenen Freigabeantrag selbst genehmigen. Über die Aufhebung von 4-Augen-Pflichten, privilegierte Rollenzuweisungen sowie 4-Augen-Berechtigungen dürfen ausschließlich aktive Systemadministratoren entscheiden. Benutzerdefinierte Rollen erhalten unabhängig von ihrer Basisrolle stets nur ihre explizit zugewiesenen Berechtigungen, und rollenbasierte MFA-Pflichten greifen exakt auf den jeweiligen Rollen-Slug.

3. **Schutz vor Privilege Escalation bei der Benutzerzuweisung:**
   * Weist ein Administrator in der Benutzerverwaltung (`/admin/users/{id}/edit`) einem Benutzer eine privilegierte 4AP-Rolle zu, wird dieser Rollenwechsel **nicht sofort aktiv**, sondern erzeugt einen Zuweisungsantrag (`permission_grant_requests` mit `grant_type = 'role_assignment'`).
   * Der Benutzer verbleibt bis zur Zweitfreigabe in seiner bisherigen Rolle.

4. **Entscheidung im 4-Augen-Cockpit (`/admin/roles`):**
   * Alle offenen Anträge (sowohl Rechte-Neuvergaben als auch privilegierte Rollenzuweisungen) werden im Cockpit prominent aufgelistet.
   * Ein zweiter Administrator kann den Antrag prüfen, einen Begründungsvermerk erfassen und freigeben (`approvePermissionGrant`) oder ablehnen (`rejectPermissionGrant`).
   * **Strikte Selbstfreigabeschnittstelle:** Der antragstellende Administrator kann seinen eigenen Antrag niemals selbst freigeben.

### 3.5 Passwort-Richtlinien & sichere Reset-Tokens
* Passwörter werden mit `password_hash()` unter Nutzung von **Bcrypt** bzw. **Argon2id** gehasht.
* Kennwort-Zurücksetzen-Anfragen erzeugen Einmal-Tokens mit 30-minütiger Gültigkeit.
* Das Token wird niemals im Klartext in der Datenbank gespeichert, sondern ausschließlich als kryptografischer **SHA-256 Hash**.

### 3.6 Übersicht der Ticket-Berechtigungen & Statusübergänge nach Rolle

Die folgende Tabelle dokumentiert verbindlich, welche Systemrolle welche Berechtigungen im Ticket-Lebenszyklus besitzt:

| Funktion / Aktion am Ticket | Permission-Slug | `requester` | `approver` | `agent` | `teamlead` | `revisor` | `admin` |
| :--- | :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| **Tickets erstellen** (Incident / Service Request) | `ticket.create` | ✅ | ✅ | ✅ | ✅ | ❌ | ✅ |
| **Eigene Tickets einsehen** | `ticket.view.own` | ✅ | ✅ | ✅ | ✅ | ❌ | ✅ |
| **Alle Tickets (systemweit / Center) einsehen** | `ticket.view.all` | ❌ | ✅ *(lesend)* | ✅ | ✅ | ✅ *(Read-Only)* | ✅ |
| **Ticket operativ bearbeiten & Status ändern** | `ticket.work` | ⚠️ *(nur eigene Rückmeldung / Bestätigung / Reopen)* | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Öffentliche Kommentare & Anhänge senden** | *(Ersteller / `ticket.work`)* | ✅ *(eigene)* | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Interne Notizen lesen & verfassen** | `ticket.internal_note` | ❌ | ❌ | ✅ | ✅ | ✅ *(nur lesen)* | ✅ |
| **E-Mails aus Ticket senden / beantworten** | `ticket.email.send` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Ticket sich selbst zuweisen („Mir zuweisen“)** | `ticket.work` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Ticket an beliebige Bearbeiter zuweisen** | `ticket.assign` | ❌ | ❌ | ❌ *(nur Selbstzuweisung)* | ✅ | ❌ | ✅ |
| **Ticket in anderes Service-Center verschieben** | `ticket.transfer` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Priorität / SLA manuell übersteuern** | `sla.override` | ❌ | ❌ | ❌ | ✅ | ❌ | ✅ |
| **Major Incident ausrufen / verwalten** | `major_incident.declare` / `.manage` | ❌ | ❌ | ✅ *(Beitrag)* | ✅ | ❌ | ✅ |
| **Textbausteine & 1-Klick-Makros anwenden** | `canned_response.use` / `macro.use` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Genehmigungen (Approvals / CAB) entscheiden** | `approval.decide` | ❌ | ✅ | ❌ | ✅ | ❌ | ✅ |
| **Statusübergangs-Matrix & Modus verwalten** | `system.settings` | ❌ | ❌ | ❌ | ❌ | ❌ | ✅ |

### 3.7 Zusammenspiel von Benutzern, Rollen, Gruppen, Service-Centern und organisatorischen Stellen

In ServiceAnker greifen fünf zentrale Governance- und Organisationsbausteine eng ineinander. Änderungen an einer Stelle können direkte und indirekte Auswirkungen auf Sichtbarkeit, Genehmigungsketten, Eskalationen und Synchronisationen haben.

Unter **Benutzer & Zugriff → Zugriffs-Übersicht** (`/admin/access-overview`, verwaltet über `AccessGovernanceController`) steht dir eine rein lesende, auch für Revisoren nutzbare Analyse-Oberfläche mit direkten Sprunglinks in alle beteiligten Verwaltungsbereiche zur Verfügung:
* **Wirkungskette & Diagnose:** Visualisiert Kennzahlen über alle fünf Bereiche und prüft automatisch auf typische Fehlkonfigurationen (z. B. Service-Center-Teamleitungen ohne passende Rollen-Leitungsrechte, Service-Center ohne aktive Teamleitung oder Bearbeiter, vakante oder inaktive organisatorische Stellen mit aktiven Workflow-/Beschaffungs-/CMDB-Referenzen, leere oder deaktivierte Gruppen mit aktiven Verwendungen, LDAP-Mappings auf 4-Augen-privilegierte Rollen bzw. vertrauliche/inaktive Service-Center sowie wirkungslose Stellvertreter-Regeln).
* **Effektiver Benutzer-Inspektor (`/admin/access-overview?tab=user`):** Zeigt für jeden Benutzer auf einen Blick Rolle, Basistyp, Sonder-Flags (4-Augen-Status, globale Center-Sicht, `approval.override`), Gruppen, effektive Service-Center inkl. Funktion (*Bearbeiter* / *Teamleitung*) und Herkunft (*Manuell*, *LDAP*, *SCIM*, *IRM-Konnektor*, *Gruppe*), organisatorische Stellen samt Vorgesetztem, Stellvertretungen in beide Richtungen sowie direkte CMDB- und Workflow-Verantwortlichkeiten.
* **Verwendungs- & Impact-Analyse (`/admin/access-overview?tab=impact`):** Ermittelt vor Änderungen oder Deaktivierungen alle abhängigen Benutzer, Service-Center, Ticket-/Change-Vorlagen, Beschaffungs-Blueprints, LDAP-Mappings, CMDB-Verantwortlichkeiten und IRM-Sollkonzepte je Rolle, Gruppe, Service-Center oder Stelle. Kompakte Sprunglinks aus Benutzer-, Rollen-, Gruppen-, Service-Center- und Stellenansichten führen direkt zum jeweiligen Objekt.
* **Vertraulichkeitsschutz:** Vertrauliche Service-Center außerhalb deiner eigenen Zuordnung bleiben für eingeschränkte Betrachter (ohne System-Admin-, Revisor- oder globale Center-Sicht) strikt verborgen.

#### Wirkungsmatrix der fünf Bausteine

| Baustein & Pflegeort | Steuert direkt | Wirkt indirekt auf | Typische Fallstricke vor Änderungen |
| :--- | :--- | :--- | :--- |
| **Benutzer** (`/admin/users`) | Konto-Status, Auth-Quelle (`local`/`ldap`/`oidc`), Primärrolle, Standort, Profil-Stellvertreter | Ticket-/Change-Zuweisungen, Genehmiger- & Vertretungsketten, persönliche CMDB-Geräte | Deaktivieren entzieht aktive Vertretungen; externe Konten werden beim Verzeichnis-Sync aktualisiert. |
| **Rollen & 4AP** (`/admin/roles`) | Granulare Berechtigungen, technischer Basistyp (`base_role`), 4-Augen-Pflicht | Bearbeiter-Wählbarkeit in Service-Centern, 4AP-Status (privilegiert), Fähigkeit für SC-Teamleitung | Wechsel des Basistyps weg von *Bearbeiter/Teamleitung* blendet Nutzer in SCs aus; 4AP-Rechte blockieren automatische LDAP-/SCIM-/OIDC-Mappings. |
| **Gruppen** (`/admin/groups`, `/admin/ldap`) | Gebündelte Personenzuordnungen (Custom Groups & LDAP-Gruppen-Mappings) | Service-Center-Mitgliedschaft (`agent`/`lead`), Workflow-Genehmiger-Pools, Ticket-Zuarbeiten, interner IRM-Konnektor | Leeren oder Deaktivieren einer Gruppe betrifft gleichzeitig Service-Center, aktive Genehmiger-Pools und Zuarbeiten. |
| **Service-Center** (`/admin/service-centers`) | Mandantengrenzen, Vertraulichkeit, Support-Level (1st/2nd), Teamleitungs-Mandat (`lead`) | Sichtbarkeit von Vorgängen, SLA-Eskalationen, SC-Lead-Genehmigungen, Routing, Vorlagen, Mail-Profile, CI-Routing, Beschaffungs-Whitelists | Nach *Fähigkeit × Mandat* wirkt ein `lead`-Mandat nur mit passenden Rollen-Leitungsrechten; fehlende Teamleitung lässt SLA-Eskalationen ins Leere laufen. |
| **Organisatorische Stellen** (`/irm/positions` bzw. `/admin/settings/positions`) | Stellenbesetzungen (Primär-/Zweitstelle), Vorgesetzten-Hierarchie, IRM-Sollkonzepte | Vorgesetzten- & Stellen-Genehmigungen, Beschaffungs-Gates, CMDB-Verantwortliche, JML-Deltas sowie (bei aktivem internem Konnektor) Rückkopplung auf Rollen, Gruppen und Service-Center | Vakante oder deaktivierte Stellen unterbrechen Genehmigungsketten, Vorgesetzten-Auflösung und CMDB-Verantwortlichkeiten. |

---

## 4. Enterprise Service Management (ESM) & Service-Center

### 4.1 Mandantenfähigkeit über Service-Center
Unter **Service-Konfiguration → Service-Center** (`/admin/service-centers`) unterteilst du die Organisation in logische Leistungsbereiche (die bereichsübergreifenden **Benutzerdefinierten Gruppen** findest du eigenständig unter **Benutzer & Zugriff → Gruppen** unter `/admin/groups`, mit automatischer Weiterleitung von `/admin/service-centers?tab=groups`):
* Beispiele: *IT Service Desk*, *Facility Management*, *Personalabteilung (HR)*, *Finanzwesen / Einkauf*.
* Jedes Service-Center besitzt eine technische Kennung (Slug), ein eigenes Ticket-Kürzel (z. B. `IT`, `HR`), eine Beschreibung sowie Vertraulichkeits-, CSAT- und KI-Optionen.
* **Zentrale E-Mail-Verwaltung:** Postfächer, Absendername, Signaturen, Eingangsbestätigungen und Weiterleitungs-Benachrichtigungen werden nicht redundant am Service-Center gepflegt, sondern zentral im zugehörigen E-Mail-Profil unter **Administration → E-Mail → Service-Center** (`/admin/mail?tab=center-profiles`). Die Übersichtstabelle unter `/admin/service-centers` zeigt direkt das konfigurierte Postfach sowie den Weiterleitungs-Benachrichtigungsmodus an und verlinkt bei entsprechender Berechtigung unmittelbar ins E-Mail-Profil.
* **KI-Governance & Mandanten-Schutz (Leitplanke 6):** Über die Option *„KI-Assistenten für dieses Center erlauben“* (`ai_enabled`) können KI-gestützte Funktionen (Antwortvorschläge, Zusammenfassungen, Triage) für datenschutz- und vertraulichkeitskritische Abteilungen (z. B. HR / Personalwesen oder Geschäftsführung) gezielt und vollständig deaktiviert werden.
* **Mitmelder & „Im Auftrag melden“ für Endanwender (`allow_requester_co_requesters`):** Je Service-Center legst du fest, ob Endanwender (Melder) selbst weitere aktive Benutzer als **Mitmelder** hinzufügen oder Tickets **im Auftrag** anderer Personen erstellen dürfen. Bei regulären Service-Centern ist die Option standardmäßig aktiv; bei als **vertraulich** markierten Service-Centern (`is_confidential`) ist sie aus Datenschutzgründen standardmäßig deaktiviert (berechtigte Bearbeiter können Mitmelder dort weiterhin nach ausdrücklicher Vertraulichkeits-Bestätigung hinzufügen).
* Tickets und Servicekataloge sind an das jeweilige Service-Center gebunden, wodurch sensible Daten (z. B. Personalanträge) vor unbefugtem Zugriff geschützt sind.

### 4.2 Teamleitung, Zuweisungsgruppen & skalierbare Personenzuweisung
Innerhalb eines Service-Centers verwaltest du Teamleitungen, spezialisierte Bearbeiter und Teams über ein strukturiertes 4-Tab-Modal (**Teamleitung**, **Gruppen & LDAP**, **Direkte Bearbeiter**, **Effektiv zugewiesen**):
* **Service-Center-gebundene Teamleitung (Fähigkeit × Mandat):** Globale Rollen (z. B. `teamlead`) definieren die fachliche Fähigkeit, während das konkrete Leitungs-Mandat direkt im jeweiligen Service-Center über die Mitgliedschaftsfunktion (*Bearbeiter* oder *Teamleitung*) vergeben wird. Außerhalb der Systemadministrator-Rolle gelten Führungs- und Konfigurationsaktionen (z. B. SLA-Überschreibungen, Vorlagen-, Makro-, Textbaustein-, Statusseiten-, CSAT-, Mail-Monitor-, Major-Incident-, Problem- und Beschaffungs-Freigaben) ausschließlich in den Service-Centern, in denen ein aktives Teamleitungs-Mandat besteht. Die Übersichtstabelle unter `/admin/service-centers` zeigt die aktuellen Teamleitungen direkt in einer eigenen Spalte an und weist bei aktiven Service-Centern ohne hinterlegte Teamleitung mit einem Warn-Badge darauf hin.
* **Dedizierter Reiter „Teamleitung“ & zweispaltige Dual-List:** Sowohl für direkte Teamleitungen und direkte Service-Center-Bearbeiter als auch für Mitglieder benutzerdefinierter Gruppen (eigenständig verwaltet unter **Benutzer & Zugriff → Gruppen**, `/admin/groups`) steht eine zweispaltige Transfer-Ansicht bereit: links **Verfügbar** mit Volltextsuche, Rollen-Filter und *„Alle sichtbaren hinzufügen“*, rechts **Zugewiesen (N)** mit eigener Suche, Rolle/E-Mail, direktem Entfernen und *„Alle entfernen“*.
* **Gruppen & LDAP-Sicherheitsgruppen mit Funktionswahl:** Benutzerdefinierte Gruppen (mit Mitgliederzähler und Verwendungsübersicht) sowie LDAP-Sicherheitsgruppen werden über durchsuchbare Checkbox-Listen zugewiesen; je ausgewählter Gruppe legst du über ein Auswahlfeld fest, ob die Mitglieder als **Bearbeiter** oder als **Teamleitung** für das Service-Center wirken. Neue LDAP-Gruppennamen lassen sich direkt im Modal ergänzen.
* **Transparente Effektiv-Übersicht:** Direkte Zuweisungen und Gruppenmitgliedschaften bleiben strikt getrennt gespeichert. Der schreibgeschützte Reiter **Effektiv zugewiesen** zeigt live alle resultierenden Mitglieder samt Herkunfts- und Funktions-Badges (*Direkt* / *Gruppe: …*, hervorgehoben bei *Teamleitung*), sodass Doppelzuweisungen und effektive Teamleitungen sofort erkennbar sind.
* **Dynamische SLA-Eskalation:** Bei drohenden oder eingetretenen SLA-Überschreitungen benachrichtigt ServiceAnker automatisch alle aktiven Teamleitungen des betroffenen Service-Centers (unter Berücksichtigung individueller Benachrichtigungspräferenzen und Spracheinstellungen, ohne Doppelversand bei Personenidentität mit dem zugewiesenen Bearbeiter; fehlt eine aktive Teamleitung, greift optional die hinterlegte Weiterleitungs-E-Mail des zugehörigen E-Mail-Profils).
* Agenten können Mitglied mehrerer Gruppen sein; beim Bearbeiten einer Gruppe werden alle bestehenden Mitglieder geladen und können bei Bedarf auch vollständig entfernt werden.

### 4.3 Stilllegung & Decommissioning von Service-Centern
Muss ein Service-Center aufgelöst oder migriert werden, bietet ServiceAnker einen geführten **Stilllegungs-Assistenten** (`DecommissionServiceCenterDto`):
1. **Prüfung offener Vorgänge:** Das System prüft alle aktiven Tickets, CIs und Workflows.
2. **Umbuchungs-Ziel:** Auswahl eines Ziel-Service-Centers für bestehende Tickets.
3. **Archivierung:** Nach erfolgreicher Umbuchung wird das Center als stillgelegt markiert und für neue Anfragen gesperrt.

---

## 5. Servicekatalog- & Vorlagenverwaltung

### 5.1 Ticket-Vorlagen für Incidents, Service Requests & Changes
Unter **Administration → Ticket-Vorlagen** (`/admin/templates`) erstellst und pflegst du Standardvorlagen:
* Vorbelegung von Titel, Standardtexten/Checklisten, Ticket-Typ, Kategorie, Priorität und geschätztem Aufwand.
* **Bereitstellung im Self-Service-Portal:** Über *„Im Self-Service-Portal anbieten“* steuerst du, ob Endanwender (Melder) die Leistung im Servicekatalog anfordern können. Bei Deaktivierung bleibt die Vorlage ausschließlich intern für IT-Bearbeiter/Agenten sichtbar.
* **Gesteuerter Workflow & Genehmigungen:** Über *„Gesteuerten Workflow / Genehmigungsprozess aktivieren“* schaltest du den visuellen Workflow-Builder frei. Hierüber lassen sich mehrstufige DAG-Ablaufketten mit Genehmigungen, abhängigen Unteraufträgen (*Child-Tickets*), Teilaufgaben und automatisierten Webhooks definieren:
  * **Genehmiger-Quellen (`WorkflowApproverSource`):**
    * *Rolle:* Genehmigung durch eine definierte System- oder Custom-Rolle (z. B. `approver`, `teamlead`, CAB).
    * *Benutzer:* Direkte Zuweisung an eine konkrete Person. Hierbei kann optional ein expliziter **Schritt-Stellvertreter** hinterlegt werden, der sofort entscheidungsberechtigt ist.
    * *IRM-Stelle:* Zuweisung an eine organisatorische Stelle aus dem Identity & Rights Management (z. B. „IT-Leitung“, „Datenschutzbeauftragter“). Jeder aktuell aktive Inhaber dieser Stelle (sowie dessen hinterlegte Stellvertreter) darf die Genehmigung erteilen.
    * *Berechtigungsgruppe (Custom Group):* Zuweisung an eine im ServiceAnker konfigurierte Berechtigungsgruppe. Alle Mitglieder dieser Gruppe sind entscheidungsberechtigt.
    * *LDAP-Gruppe:* Zuweisung an eine aus dem Verzeichnisdienst synchronisierte Sicherheitsgruppe (z. B. `SG-IT-Approvers`).
    * *CI-Dataowner:* Dynamische Zuweisung anhand des im Ticket gewählten Configuration Items.
    * *Vorgesetzter (Manager):* Dynamische Zuweisung an den direkten Vorgesetzten des Melders.
    * *Teamleitung des zuständigen Service-Centers:* Dynamische Zuweisung an alle aktiven Teamleitungen des dem Ticket zugeordneten Service-Centers (inkl. automatischer Berücksichtigung hinterlegter Profil-Stellvertreter und Selbstgenehmigungssperre).
  * **Stellvertreter & Revisionssicherheit:** Neben im Schritt definierten Vertretern greift für persönliche Genehmiger automatisch die profilbasierte Stellvertretung (`/profile/deputies`). Bei Vertretungsentscheidungen wird der tatsächlich Handelnde unveränderbar in `decided_by_user_id` festgehalten und im Audit-Log dokumentiert. Ohne benutzerdefinierte Schritte greift automatisch die Standard-Rollengenehmigung.
* **CSAT-Zufriedenheitsbefragung:** Aktiviert nach Bestätigung der Lösung den automatischen Versand eines Zufriedenheitsfragebogens ausschließlich an den Hauptmelder.
* **Mitmelder & „Im Auftrag melden“ auf Vorlagenebene:** Über die beiden Schalter *„Weitere Melder (Mitmelder) erlauben“* (`allow_co_requesters`) und *„Im Auftrag melden für Endanwender erlauben“* (`allow_on_behalf_of`) steuerst du je Vorlage gezielt, ob Endanwender zusätzliche Mitmelder eintragen bzw. die Leistung im Namen einer anderen Person anfordern dürfen (Standard: jeweils aktiv; für hochsensible Einzelanträge wie persönliche Sonderberechtigungen gezielt abschaltbar, während Bearbeiter weiterhin im Auftrag erfassen können).
* **Fristen & SLA-Überwachung:** Über den Schalter *„Fristen & SLA-Überwachung aktivieren“* (Standard: aktiv) lässt sich steuern, ob für aus dieser Vorlage erstellte Tickets Reaktions- und Lösungsfristen berechnet und überwacht werden. Bei Deaktivierung entstehen fristfreie Vorgänge (`is_sla_exempt = 1`), die im SLA-Monitor ignoriert und in der Fristenerfüllungsquote neutral behandelt werden. Dies verhindert Fehlalarme bei rein informativen oder zeitunkritischen Leistungen. Gilt für alle Vorlagentypen (Service Requests, Incident- und Change-Vorlagen). Änderungen wirken sich nach dem Snapshot-Prinzip nur auf neu erstellte Tickets aus.
* **Standard-Service-Center:** Vordefinierte Ziel-Zuweisung an das zuständige Service-Center.
* **Automatische Teilaufgaben (Sub-Tasks):** Jede Vorlage kann vordefinierte Teilaufgaben (Checkliste inklusive zuständiger Gruppe) enthalten, die bei Erstellung eines Tickets aus dieser Vorlage automatisch generiert werden.

### 5.2 Dynamische Servicekatalog-Formulare & JSON-Schema-Validierung
Im Servicekatalog können für spezifische Anfragen (z. B. *„Neuer Arbeitsplatz“*, *„Software-Lizenz anfordern“*) strukturierte Formulare definiert werden:
* **Feldtypen:** Textzeile, Textbereich, Dropdown-Auswahl, Kontrollkästchen, Datumsfeld, Datei-Upload, CMDB-CI-Auswahl und abgeleitete Attribute.
* **Einheitlicher Formular- & Workflow-Builder:** Zusatzfelder und Workflowschritte besitzen eine harmonisierte Feldstruktur (*Bezeichnung*, *Schlüssel (Key)*, *Typ*). Bei Eingabe der Bezeichnung wird der technische Schlüssel automatisch vorgeschlagen.
* **Bedingte Sichtbarkeit & Workflow-Abhängigkeiten:** Bei Zusatzfeldern (`depends_on`) sowie bei Workflowschritten (Bedingte Ausführung) können Abhängigkeiten komfortabel über ein Dropdown der bereits definierten Zusatzfelder gewählt werden.
* **Pflichtfelder & Validierung:** Die Felddefinitionen werden als JSON-Schema hinterlegt. Beim Absenden prüft der [`ServiceCatalogValidator`](../app/Services/ServiceCatalogValidator.php) die Eingaben serverseitig gegen das Schema.

### 5.3 Zentrales Kategorien-Management & n:m Service-Center-Zuordnung
Unter **Administration → Kategorien** (`/admin/categories`, verwaltet über `CategoryController`) pflegst du den einheitlichen Kategorienstamm für Tickets und Wissensartikel:
* **Zentrale Pflege & Schreibweisen-Konsistenz:** Kategorien werden mit Name, eindeutigem Slug, optionaler Beschreibung, Icon und Farb-Badge definiert. Dies verhindert Tippfehler und Wildwuchs bei der Ticketerfassung.
* **n:m-Verknüpfung mit Service-Centern:** Eine Kategorie kann flexibel genau einem oder mehreren Service-Centern zugeordnet werden (z. B. IT und Liegenschaften teilen sich *„Arbeitsplatz & Ergonomie“*).
* **Globale Kategorien (`is_global`):** Übergreifende Themen (*„Allgemeine Anfrage“*, *„Feedback“*) können als global markiert werden und stehen automatisch in ausnahmslos jedem Service-Center bereit.
* **Kaskadierende Formularauswahl:** Wählt ein Administrator beim Erstellen einer Vorlage (`/admin/templates`) oder ein Anwender im Störungsformular (`/tickets/create-incident`) ein Service-Center aus, filtert das Kategorie-Dropdown dynamisch auf die für dieses Center gültigen Kategorien (plus globale).
* **Gültigkeitsbereiche (Scopes):** Kategorien können granular für Tickets (Incidents & Service Requests), für die Wissensdatenbank (KB) oder für beide Bereiche freigegeben werden.
* **Revisionssicherheit & Status-Steuerung:** Jede Erstellung, Bearbeitung, Deaktivierung und Löschung wird atomar im Audit-Log (`entity_type = 'category'`) historisiert. Veraltete Kategorien können deaktiviert werden, wodurch historische Tickets unverändert bleiben, neue Vorgänge die Kategorie jedoch nicht mehr auswählen können.

### 5.4 CMDB CI-Typ-Vorlagen, eigene Gerätetypen, Nummernkreise & Attributdefinitionen
Unter **Administration → CMDB → Typ-Vorlagen** (`/admin/cmdb/templates`) verwaltest du sowohl die 6 eingebauten Standard-Gerätetypen als auch **beliebige eigene Gerätetypen** (z. B. *Drucker*, *Smartphone*, *Monitor*, *USV*) inklusive **automatischer Nummernkreise** und benutzerdefinierter Zusatzattribute:
* **Übersicht aller Gerätetypen:** Anzeige aller 6 Standard-Typen (`server`, `workstation`, `network`, `software`, `cloud_service`, `database`, geschützt als *Standard*) sowie aller benutzerdefinierten Typen (*Eigener Typ*) inklusive Symbol, hinterlegter CI- und Inventarnummern-Schemata (samt Vorschau der nächsten Nummer, Sperr-Symbol und Zählerkreis-Kennzeichnung) sowie der definierten Zusatzfelder.
* **Neuen Gerätetyp erstellen, bearbeiten & löschen:**
  * Über *„+ Neuer Gerätetyp“* (`/admin/cmdb/templates/create`) legst du einen neuen benutzerdefinierten Gerätetyp mit Anzeigename, automatisch abgeleitetem (aber vor dem Speichern frei anpassbarem) technischen Schlüssel, SVG-Symbol (mit Live-Vorschau), Nummernkreisen und strukturierten Zusatzfeldern an. Bestehende Schlüssel werden beim Anlegen strikt gegen versehentliches Überschreiben geschützt.
  * Über *„Vorlage bearbeiten“* (`/admin/cmdb/templates/{type}`) passt du Nummernkreise und Zusatzfelder für jeden Typ an; bei eigenen Gerätetypen lassen sich zusätzlich Bezeichnung und Symbol ändern (der technische Schlüssel bleibt zur Referenzstabilität unveränderlich).
  * Eigene Gerätetypen ohne zugeordnete Inventar-Objekte können direkt aus der Übersicht revisionssicher gelöscht werden (`POST /admin/cmdb/templates/{type}/delete`). Standard-Typen und Gerätetypen, denen noch CIs zugeordnet sind, sind gegen Löschen geschützt.
* **Automatische Nummernkreise (CI-Nummer & Inventarnummer):**
  * **Platzhalter & Syntax:** Unterstützt `{JJ}`/`{YY}` (2-stelliges Jahr), `{JJJJ}`/`{YYYY}` (4-stelliges Jahr), `{MM}` (Monat), `{TT}`/`{DD}` (Tag) sowie genau eine zusammenhängende `#`-Folge (`1–10` Stellen, z. B. `CI-SRV-{JJ}####` → `CI-SRV-260001`). Überläufe wachsen sauber mit (z. B. `9999` → `10000`), begrenzt durch das Feldlimit (CI-Nummer max. 32, Inventarnummer max. 60 Zeichen). Standardmäßig sind für alle 6 Standard-Typen jährliche CI-Nummer-Schemata vorbelegt; die Inventarnummer ist optional (Opt-in).
  * **Persistente Zähler, Reset & Startwert:** Jedes Schema nutzt einen persistenten Zähler (gelöschte Nummern werden nicht wiederverwendet; Kollisionen mit bereits manuell vergebenen Nummern werden automatisch übersprungen). Der Zähler-Reset ist pro Schema wählbar (*Nie*, *Jährlich* mit Jahres-Platzhalter, *Monatlich* mit Jahres- und Monats-Platzhalter); der nächste Zählerwert lässt sich direkt im Vorlagen-Formular setzen (revisionssicher auditiert).
  * **Gemeinsamer Inventar-Zählerkreis:** Bei der Inventarnummer kannst du pro Typ (Standard- wie auch eigene Gerätetypen) zwischen *Typ-eigenem Zähler* und einem *Gemeinsamen Inventar-Zählerkreis* wählen. Beteiligte Typen teilen sich zentral Reset-Modus und Zählerstand und werden im Formular transparent ausgewiesen.
  * **Überschreibungs-Sperre & automatische Anlagewege:** Pro Feld lässt sich festlegen, ob manuelle Eingaben bei Neuanlage erlaubt oder gesperrt sind. Alle 5 internen Anlagewege (Web-UI, CSV-Import, Discovery-API, Anwendungsbeschaffung, Schwachstellen-Scanner) nutzen die hinterlegten CI-Nummer-Schemata automatisch, sofern keine Nummer übergeben wird (externe CMDB-Syncs behalten ihre Fremd-IDs); für die Inventarnummer ist die automatische Vergabe auf automatischen Anlagewegen pro Vorlage über einen eigenen Schalter aktivierbar.
* **Typ-Beispiele für Zusatzfelder:**
  * Server: CPU-Kerne, RAM (GB), IP-Adresse, Betriebssystem, Virtuelle Maschine.
  * Arbeitsplatzrechner: Modell, Monitoranzahl, Dockingstation, Tastatur-Layout.
  * Software: Versionsstand, Lizenzmodell, Gültigkeitsdauer.
  * Netzwerk: Modell/Serie, Port-Anzahl, Management-VLAN, Firmware-Version.
  * Cloud-Service: Cloud-Provider, Region, Tenant-ID, Service-Tier.
  * Datenbank: DB-Engine, Version, Port, Backup-Vorhaltezeit.
  * Eigene Gerätetypen (z. B. Drucker, Smartphone, Monitor, USV): Toner-Modell, IMEI, Bildschirmdiagonale, Batteriewechsel-Datum.

### 5.5 Deployment-Typen für Change Management
Unter **Administration → Change-Konfiguration** (`/admin/change-templates`, `ChangeTemplateController` & `DeploymentTypeController`) pflegst du in einer gemeinsamen Oberfläche mit zwei Reitern sowohl **Change-Vorlagen** (`?tab=templates`) als auch **Ausbringungstypen** (`?tab=deployment-types`, Weiterleitung von `/admin/change-deployment-types`). Bei Changes auf Basis einer Vorlage gelten vorrangig Risiko, Genehmigungspflicht und Workflow der Vorlage (vorautorisierte Standard-Changes bleiben genehmigungsfrei); die Risiko- und CAB-Werte eines Ausbringungstyps greifen als Fallback für freie Changes ohne Vorlage.

### 5.6 Standardisiertes ITIL-Ticketnummern-Schema
Die Nummernvergabe für alle Vorgänge in ServiceAnker erfolgt tagesaktuell und atomar nach einem einheitlichen Schema (`PREFIX#YYYY-MM-DD-lfd.Nummer`):
* **Service Requests (Anfragen):** `SRQ#YYYY-MM-DD-lfd.Nummer` (z. B. `SRQ#2026-10-27-0001`)
* **Incidents (Störungen):** `INC#YYYY-MM-DD-lfd.Nummer` (z. B. `INC#2026-10-27-0001`)
* **Changes (Änderungen):** `CHG#YYYY-MM-DD-lfd.Nummer` (z. B. `CHG#2026-10-27-0001`)
* **IRM-Aufträge (Berechtigungen & Rezertifizierung):** `IRM#YYYY-MM-DD-lfd.Nummer` (z. B. `IRM#2026-10-27-0001`)
* **Problems:** `PRB#YYYY-MM-DD-lfd.Nummer` (z. B. `PRB#2026-10-27-0001`)

Die laufende Nummerierung zählt am selben Kalendertag pro Präfix automatisch hoch (`0001`, `0002` etc.) und wird an jedem neuen Tag automatisch bei `0001` neu begonnen. Die E-Mail-Ingest-Engine (`ImapIngestService`) erkennt eingehende Antworten anhand des Betreff-Tags sowohl im neuen Format als auch bei Alttickets zuverlässig.

### 5.7 Textbausteine (Canned Responses) & 1-Klick-Aktions-Makros
Zur Beschleunigung wiederkehrender Anfragen und Standard-Arbeitsabläufe stellt ServiceAnker zwei eng gekoppelte Automatisierungswerkzeuge bereit:
* **Modul-Steuerung:** Das Modul `canned_responses_macros` (`SystemModule::CANNED_RESPONSES_MACROS`) kann unter **Administration → Einstellungen → Module & Funktionen** (`/admin/settings?tab=modules`) über das Vier-Augen-Prinzip oder per `.env` (`MODULE_CANNED_RESPONSES_MACROS_ENABLED=true|false`) aktiviert bzw. deaktiviert werden.
* **Verwaltung von Textbausteinen (`CannedResponseAdminController`, `/admin/canned-responses`):**
  * Administratoren pflegen globale sowie Service-Center-spezifische Textbausteine; Teamleiter (`teamlead`) verwalten Vorlagen für ihre zugewiesenen Service-Center.
  * Jedem Textbaustein können eine Kategorie, ein optionaler Schnellbefehl (z. B. `/pwdreset`, `/asklogs`) und dynamische Platzhalter (`{{requester.name}}`, `{{requester.first_name}}`, `{{ticket.number}}`, `{{ticket.title}}`, `{{ticket.service_center}}`, `{{agent.name}}`, `{{date.today}}`; abwärtskompatible Aliase wie `{{requester_name}}`, `{{ticket_number}}`, `{{agent_name}}` und `{{service_center.name}}` werden ebenfalls aufgelöst) zugewiesen werden.
* **Verwaltung von 1-Klick-Aktions-Makros (`MacroAdminController`, `/admin/macros`):**
  * Im Makro-Modal steht zusätzlich eine ausklappbare Platzhalter-Auswahl bereit, um Variablen per Klick in Kommentar-, E-Mail- oder Lösungsfelder einzufügen.
  * Ein Makro bündelt 1..n geordnete Aktionsschritte (`MacroActionType`):
    1. `set_status`: Ticket-Status ändern (inkl. Prüfung durch `TicketStateMachine` und optionalem Lösungstext).
    2. `assign_user`: Ticket dem ausführenden Bearbeiter (`current_user`), einem bestimmten Mitarbeiter zuweisen oder Zuweisung aufheben.
    3. `set_priority`: Auswirkung/Dringlichkeit bzw. Priorität (`P1`–`P4`) anpassen inkl. Netto-SLA-Neuberechnung.
    4. `add_comment`: Öffentlichen Kommentar oder interne Notiz (Freitext oder verknüpfter Textbaustein mit Platzhalter-Auflösung) einfügen.
    5. `send_email`: Ausgehende E-Mail mit aufgelösten Platzhaltern an den Melder oder Dritte senden.
    6. `transfer_service_center`: Ticket an ein anderes Service-Center übergeben.
  * Alle Schritte eines Makros werden in einer einzigen atomaren Datenbanktransaktion ausgeführt und im Audit-Log als `macro_executed` dokumentiert.

### 5.8 Beschaffungs-Blueprints & Workflow-Designer (Software-Onboarding)
Unter **Administration → Beschaffungs-Blueprints** (`/admin/app-procurement/blueprints`, `AppProcurementBlueprintController`, Berechtigung `procurement.blueprint.manage`) verwaltest du die Vorlagen für das kollaborative Software- und Cloud-Onboarding:
* **Blueprint-Übersicht & Klonen:** Zeigt alle aktiven und inaktiven Blueprints (z. B. *Standard SaaS-/Cloud-Beschaffung*, *On-Premise Fachverfahren*, *KI-System nach EU AI Act*). Über den Button **„Klonen“** kann jeder bestehende Blueprint mit einem Klick als neuer Entwurf dupliziert werden, um Varianten schnell zu erstellen.
* **Dualer Editor-Modus (Visuell vs. JSON-Editor):** Über den Modus-Umschalter in der Kopfleiste wechselst du jederzeit nahtlos zwischen dem **Visuellen Designer** und dem **{ } JSON-Editor** (`public/assets/js/modules/procurement_blueprint_designer.js`). Der JSON-Editor erlaubt das direkte Bearbeiten, Kopieren und Formatieren der gesamten Prozessvorlagen-Struktur (Phasen, Prüfschritte, Abhängigkeiten, Governance- und Fachfragen sowie PDF-Zustellung) mit automatischer Syntaxprüfung und Validierungsschutz vor dem Speichern oder Zurückwechseln.
* **Basis-Konfiguration & Inventar-Standard:**
  * **Federführendes Standard-Service-Center (`default_service_center_id`):** Zwingendes Pflichtfeld zur Vorbelegung des koordinierenden Service-Centers für Vorprüfung und Prozesskoordination.
  * **Freigegebene Service-Center (Whitelist für Antragsteller, `allowed_service_center_ids_json`):** Checkbox-Matrix aller aktiven Service-Center (inkl. Schnellaktionen *„Alle auswählen“* und *„Auswahl umkehren“*), die festlegt, welche Service-Center für diese Prozessvorlage gewählt werden dürfen. Das Dropdown des Standard-Service-Centers synchronisiert sich dynamisch mit den angehakten Checkboxen; mindestens ein Service-Center muss stets freigegeben sein.
  * **Standard Inventar-Gerätetyp (`default_ci_type`):** Vorgegebener Inventar-Typ (`CiType`: z. B. `cloud_service` für SaaS, `software` oder `server` für On-Premise, `database`, `workstation`, `network`), der im Antragsformular vorbelegt wird und bei der Betriebsüberführung den Ziel-Gerätetyp im Inventar bestimmt.
  * **SLA-Konfiguration, Zielfristen & Eskalation:**
    * **Gesamtziel-Durchlaufzeit (`target_completion_days`):** Festlegung der angestrebten Bearbeitungsdauer des gesamten Beschaffungsverfahrens in Tagen.
    * **Netto-SLA-Profil (`sla_profile_id`):** Kopplung an ein zentrales SLA-Profil (Geschäftszeiten Mo–Fr, Arbeitszeitfenster und regionaler Feiertagskalender via `SlaCalculatorService`). Ohne hinterlegtes Profil gilt die Berechnung auf Basis von Kalendertagen (24/7).
    * **Gate-spezifische Soll-Laufzeiten (`target_duration_days` / `sla_target_minutes`):** Individuelle Vorgabe der Bearbeitungsfrist je Prüf-Gate in Tagen oder Minuten.
    * **Mehrstufige Eskalationsregeln (`escalation_config`):** Automatische Alarmierung bei 80% (Vorwarnung), 100% (SLA-Bruch) und +2 Tagen Überziehung (kritische Eskalation) über den periodischen Hintergrund-Worker (`cli/cron_procurement_sla_check.php`).
* **Teil A – Verantwortlichkeiten, Mengengerüst & Budget (Schritt 2 Baukasten, `governance_form_schema`):** Visueller Formular-Baukasten für Schritt 2 des Antragsassistenten.
  * Die 4 zentralen Governance-Rollenfelder (*Federführendes Service-Center* `service_center_id`, *Anwendungsverantwortung* `business_owner`, *Fachliche Administration* `functional_admin` und *Technische Administration* `technical_owner`, `AppProcurementBlueprintService::PERMANENT_GOVERNANCE_KEYS`) sind im Formular-Baukasten fest als permanente Pflichtfelder fixiert und zwingend aktiv (Entfernen-, Deaktivierungs- und Pflichtfeld-Optionen sind gesperrt). Dadurch stehen diese Rollen in allen nachfolgenden Phasen zuverlässig als dynamische Gate-Zuständigkeiten zur Verfügung.
  * Die übrigen 4 kaufmännischen Standard-Felder (*Nutzeranzahl*, *Kostenstelle*, *Einmalkosten*, *Laufende Jahreskosten*) können individuell vorkonfiguriert werden (Label, Hilfetext, Platzhalter, Pflichtfeld-Status ja/nein oder Sichtbarkeit aktiv/inaktiv) oder über den Button **„Entfernen“** vollständig aus Schritt 2 entfernt werden. Über das dynamische Dropdown **„+ Standardfeld wieder hinzufügen“** können entfernte Standardfelder jederzeit mit ihrer Originalkonfiguration wiederhergestellt werden. Standardfelder, die nicht im Schema aktiv oder nicht als Pflichtfeld markiert sind, blockieren das Einreichen des Antrags nicht.
  * Es können beliebig viele eigene Governance- und Budget-Zusatzfelder (z. B. PSP-Projektkonto, interne Abrechnungseinheit, Betriebsmodell-Details, Zieldaten) hinzugefügt werden (Text, Textbereich, Zahl, Datum oder dynamische Auswahlfelder mit IRM-Stellen, Rollen, Benutzern oder Service-Centern).
* **Teil B – Fachlicher & regulatorischer Erstfragebogen (`intake_form_schema`):** Visueller Formular-Baukasten für die Basis- und Compliance-Fragen des Antragstellers (Label, Feld-Key, Typ wie Text, Textbereich, Zahl, Datum oder Auswahlfeld, Hilfetext, bedingte Sichtbarkeit via visuellem Inline-Bedingungs-Builder, Pflichtfeld).
  * **Bedingte Sichtbarkeit (`depends_on`):** Strukturierter Inline-Baukasten mit Unterstützung für Einzelregeln sowie kombinierte **UND/ODER-Regelgruppen (`match: all | any`)** (Feld-Auswahl, Operator und kontextsensitiver Vergleichswert mit Live-Regel-Vorschau) zur bedingten Einblendung von Folgefragen.
  * **Dynamische Stammdaten-Auswahllisten:** Für den Typ *Auswahlfeld (Select)* kann neben statischen Key-Value-Optionen direkt eine dynamische Datenquelle gewählt werden:
    * 🏛️ **Organisationsstellen (IRM):** Befüllt das Dropdown im Antrag automatisch mit den aktiven Stellen.
    * 👥 **System-Rollen:** Bietet die definierten Benutzerrollen zur Auswahl an.
    * 👤 **Aktive Benutzer:** Erlaubt die Auswahl aus allen aktiven Mitarbeitern.
* **Teil C – Phasen & Prüf-Gates (DAG-Designer):**
  * **Farbkodierte Kartenränder, Einklappbarkeit & Sticky Strukturübersicht:**
    * **Zyklische Phasen- & Gate-Akzentränder:** Phasen-Karten tragen einen `5px` breiten linken Farbrand in zyklischer 4-Farben-Rotation (Primärfarbe, Violett, Grün, Bernstein), während die Prüf-Gates innerhalb jeder Phase abwechselnd zweifarbig am linken Rand (`4px`, Phasen-Akzentfarbe vs. neutraler Kontrastton) markiert sind.
    * **Einklappbare Schritte 2 & 3, Phasen & Gates:** Über die Einklapp-Schaltflächen an Schritt 2 (*Governance & Budget*), Schritt 3 (*Fachfragebogen*) sowie je Phase und Gate – und gesammelt über *„Alle zuklappen / Alle aufklappen“* – reduzierst du umfangreiche Blueprints auf kompakte Kopfzeilen, ohne dass Eingaben oder Konfigurationen verloren gehen.
    * **Sticky Strukturübersicht rechts:** Auf Desktop-Bildschirmen (`>= 1201px`) bleibt neben dem Visuellen Designer eine kompakte Strukturübersicht angeheftet, die alle Abschnitte (1–5) sowie Phasen und Gates mit identischen Farbpunkten live beim Tippen darstellt, deine aktuelle Position per Scrollspy und Fokus-Tracking markiert, per Klick weich zum Ziel springt (inkl. automatischem Aufklappen) und über einen schnellen *„Speichern“*-Button im Aktions-Fuß verfügt (auf schmaleren Bildschirmen `<= 1200px` einklappbar oberhalb des Designers; im JSON-Editor automatisch ausgeblendet).
  * **Konfigurierbare Phase 0 Triage (`stage_0_triage`):** Die Vorprüfung (*Phase 0: Vorprüfung (Triage) & Rollen-Zustimmung* mit `gate_triage_sc` und den 3 Rollen-Akzeptanz-Gates `gate_acceptance_business_owner`, `gate_acceptance_functional_admin`, `gate_acceptance_technical_owner`) ist kein versteckter Vorprozess mehr, sondern direkt als reguläre erste Phase im Phasen-Designer sichtbar und frei konfigurierbar (eigene Prüffragen, SLAs, Quoren, Bedingungen oder teilweises/vollständiges Entfernen für Fast-Track-Blueprints via `custom_stages_include_triage`). Über den Vorlagen-Button **„Vorlage: Standard-Triagephase einfügen“** kann die Standard-Triagephase jederzeit mit einem Klick wiederhergestellt werden.
  * Beliebig viele Phasen (z. B. *Triage*, *Architektur*, *Security & Compliance*, *Einkauf*, *Go-Live*) mit Pfeiltasten (**▲ / ▼**) frei umsortierbar; die Schaltflächen zum Hinzufügen neuer Phasen, Gates, Prüffragen und Testfälle sind einheitlich und intuitiv am jeweiligen Listenende als dezente Einfügezonen platziert und fokussieren nach Klick automatisch das neue Eingabefeld.
  * Ergonomische Spaltenanordnung (Fachbereich / Gate-Titel vor Gate-Key).
  * **Ergonomische DAG-Abhängigkeiten (`depends_on_gate_keys`):**
    * Jedes Gate verfügt über eine eigene, übersichtliche DAG-Abhängigkeitsleiste mit Status-Badge (`🟢 Start-Gate` oder `N Vorgänger-Gates`) und interaktiven Chips (mit Phasen-Präfix, Gate-Titel, Key und Direkt-Entfernen via `×`).
    * **Phasengruppierter Auswahldialog mit Volltext-Filter:** Über *„⚙️ Vorgänger auswählen / bearbeiten“* öffnet sich ein modaler Dialog, der alle Gates nach Phasen strukturiert anzeigt, zwischen Vor-Phasen, parallelen Gates und Nachfolge-Phasen unterscheidet, Zyklen visuell warnt und Schnellaktionen (*„Alle aus Vor-Phasen“*, *„Auswahl leeren“*, Phasen-Presets) bietet.
    * **Interaktiver DAG-Ablaufgraph:** Oberhalb der Phasen kann über *„🗺️ DAG-Ablaufgraph visualisieren“* ein horizontaler Flowchart-Graph eingeblendet werden, der Phasen, parallele Gates, DAG-Kanten und automatische Zykluserkennung live darstellt.
  * **Quorum & Vier-Augen-Prinzip (`required_approvals_count`):** Konfiguration, wie viele voneinander unabhängige Freigabestimmen je Gate erforderlich sind (z. B. 2 Stimmen beim Informationssicherheits-Gate).
  * **SLA-Zielzeit je Gate (`sla_target_minutes`):** Festlegung der Soll-Bearbeitungszeit für den jeweiligen Fachbereich.
  * **Ergonomische & Dynamische Zuweisungsauswahl (`assignee_type`):** Dynamische Steuerung von `assignee_value` basierend auf `assignee_type`:
    * Rolle (`role`): Dropdown aller Systemrollen (`admin`, `teamlead`, `agent`, `approver`, `revisor`).
    * Service-Center (`service_center`): Dropdown aller aktiven Service-Center.
    * Organisatorische Stelle (`position`): Dropdown aller IRM-Stellen inklusive Code.
    * Benutzer (`user`): Dropdown aller aktiven Benutzer.
    * Antragsteller (`requester`): Dynamische Zuweisung direkt an den jeweiligen Antragsteller (z. B. für Abnahmebestätigungen, Datenschutzbelehrungen oder Nachforderungen; die generelle Selbstfreigabe-Sperre wird bei expliziter Antragsteller-Zuständigkeit für das betreffende Gate regulär freigegeben).
    * **Dynamische Antragsrollen (`business_owner`, `functional_admin`, `technical_owner`):** Jedes Gate über alle Phasen hinweg kann dynamisch der im Antrag hinterlegten *Anwendungsverantwortung*, *Fachlichen Administration* oder *Technischen Administration* zugewiesen werden. Bei Antragseinreichung und Entwurfsaktualisierung löst das System diese Referenzen automatisch in die im Antrag gewählte IRM-Stelle, Rolle oder Person auf.
  * **Erweiterter Bedingungs-Builder für Prüf-Gates (`condition`):** Jedes Gate verfügt über einen geführten Inline-Bedingungs-Builder mit Unterstützung für **UND/ODER-Regelgruppen (`match: all | any`)** sowie Referenzen auf Antrags-Stammdaten, Governance-Felder, Intake-Fragen **und Prüfergebnisse vorgelagerter Gates (`gate.<gate_key>.<field_key>` bzw. `gate.<gate_key>.status`)**. Referenziert eine Bedingung ein Vorgänger-Gate, das bei Antragserstellung noch nicht entschieden ist, bleibt das abhängige Gate zunächst im Status `LOCKED` (*Deferred Evaluation*) und wird erst nach Entscheidung des Vorgänger-Gates automatisch ausgewertet (entweder `PENDING` oder `SKIPPED_BY_CONDITION`).
  * **Automatische Gate-Freigabe (`auto_approve_condition`):** Optionaler zweiter Bedingungs-Baukasten je Gate (*„Gate automatisch freigeben, wenn Bedingung erfüllt“*). Sind alle Vorgänger-Gates abgeschlossen und trifft die Auto-Freigabe-Bedingung zu (z. B. `estimated_annual_cost <= 1000`), wird das Gate automatisch mit Systemvermerk auf `APPROVED` gesetzt und im Audit-Log (`procurement.gate.auto_approved`) dokumentiert.
  * **Gate-spezifische Checklisten, Bevorzugte & Verpflichtende Dokumentenkategorien (`required_document_categories`):** Eigener Formular-Designer je Gate mit Feldtypen für Auswahl, Textarea, Text und Datum (`date`), Vorauswahl empfohlener Dokumentenkategorien (`preferred_document_categories`) sowie Festlegung **verpflichtender Nachweisdokumente (`required_document_categories`)**. Eine Freigabe des Gates wird serverseitig blockiert, solange nicht mindestens ein Dokument je geforderter Pflichtkategorie im Vorgang hochgeladen wurde.
  * **Standard-Testfälle & Testmatrix (`default_test_cases`):** Jedes Prüf-Gate (insbesondere in Test- und QS-Phasen) kann mit beliebig vielen vordefinierten Testzeilen konfiguriert werden (*Funktionsbezeichnung / Testfall* und *Erwartetes Verhalten*). Wird aus dem Blueprint ein neuer Beschaffungsantrag erstellt, werden diese Testfälle automatisch in die Testmatrix des jeweiligen Gates vorbefüllt, sodass Tester sofort standardisierte Prüfungen durchführen, bewerten und per Screenshot belegen können. In bestehenden oder individuell gestalteten Blueprints kann die vollständige Phase 3 inklusive aller drei Test-Gates (`test_technical`, `test_functional_integration`, `test_functional_features`) und Standard-Testfälle jederzeit mit einem einzigen Klick über den Button **„Standard-Testphase einfügen“** nachgerüstet werden.
* **Teil D – Abschluss, Go-Live Transition & Benachrichtigungen (`completion_recipients`, `transition_config`):**
  * **Konfigurierbare Go-Live Transition (`pdf_config['transition_config']`):** In Sektion 5 des Blueprint-Designers legst du pro Ziel-Artefakt (*CMDB Configuration Item `CI#`*, *SAM-Vertrag `CTR#`*, *Software-Lizenzpool* und *Rollout-Change `CHG#`*) fest, ob dieses im Go-Live Transition Cockpit standardmäßig vorausgewählt (`default`) oder für den Abschluss **verpflichtend (`required`)** ist. Verpflichtende Artefakte sind im Go-Live-Formular fest aktiviert und werden serverseitig bei der Betriebsüberführung erzwungen.
  * **Empfängerliste (`completion_recipients` / `notification_recipients`):** E-Mail-Adressen (z. B. Einkauf, Geschäftsführung, Controlling), die bei vollständiger Freigabe automatisch per E-Mail das fertige PDF-Dossier als Anhang erhalten und über den erfolgreichen Abschluss informiert werden.
  * **Asynchroner E-Mail-Workflow:** Automatischer Benachrichtigungsversand bei Gate-Aktivierung/Zuweisung, Prüfer-Rückfragen (Clarifications), Melder-Antworten sowie Freigabe und Ablehnung über die asynchrone ServiceAnker Mail-Queue unter Berücksichtigung der Benutzerpräferenzen.
  * **Standardisiertes PDF-Dossier:** Der Umfang des PDF-Dossiers ist organisationsweit einheitlich auf maximalen Detaillierungsgrad standardisiert; Dokumententitel, Untertitel und Fußzeilen werden zentral unter **Administration → Einstellungen → Beschaffung & Compliance-PDF** gepflegt.
* **Operative Gate-Zuweisung, Delegation & Berechtigung (`procurement.gate.assign`):**
  Prüf-Gates werden im Standard gemäß Blueprint initial zugewiesen. Bei Urlaub, Vertretung oder geänderten Zuständigkeiten können zugewiesene Prüfer ihr aktives Gate eigenständig delegieren. Übergeordnete Rollen (`admin`, `teamlead` mit `procurement.gate.assign` oder `procurement.manage`) können jedes beliebige offene Gate in der Beschaffungsakte (`/app-procurement/{id}`) über **„Zuweisen / Delegieren“** an andere IRM-Stellen, Rollen, Service-Center oder feste Benutzer reallozieren. Jede Änderung wird revisionssicher im Audit-Log (`procurement.gate.reassigned`) und im Vorgangsverlauf protokolliert.
* **Neuantrag aus abgelehntem Vorgang mit Intake-Übernahme:**
  Wird ein Beschaffungsantrag durch ein Prüf-Gate abgelehnt (`status = rejected`), können Administratoren und Procurement-Manager (`procurement.manage`) direkt aus der Akte über **„Neuen Vorgang aus Vorlage starten“** einen neuen Entwurf im Namen des ursprünglichen Antragstellers anlegen (`POST /app-procurement/{id}/restart`). Alle Intake-Daten, Verantwortlichkeiten und allgemeinen Anhänge werden atomar übernommen; im neuen Entwurf wird dem Antragsteller die offizielle Ablehnungsbegründung des Vorgängers angezeigt, während beide Vorgänge über `replaces_procurement_id` nachvollziehbar verknüpft bleiben.

---

## 6. SLA-Profile, Prioritätsmatrix & Feiertagskalender

### 6.1 Netto-SLA-Profile & Geschäftszeiten (Mo-Fr)
Unter **Administration → SLA-Profile** (`/admin/sla`) verwaltest du Service Level Agreements:
* **Fristen je Priorität:** Festlegung von maximaler Reaktionszeit (*First Response*) und Lösungszeit (*Resolution Time*) in Minuten für P1 (Kritisch) bis P4 (Niedrig).
* **Geschäftszeiten-Kalender:** Definiere die Arbeitszeiten (z. B. Mo–Fr 08:00–17:00). SLA-Zeiten laufen außerhalb dieser Geschäftszeiten nicht weiter.
* **24/7-Support:** Für unternehmenskritische Systeme kann ein Rund-um-die-Uhr-Profil aktiviert werden.

### 6.2 Berechnung der Prioritätsmatrix (Impact × Urgency)
ServiceAnker ermittelt die Ticket-Priorität automatisch anhand der ITIL-Matrix:
$$\text{Priorität} = f(\text{Auswirkung / Impact}, \text{Dringlichkeit / Urgency})$$

Unter `/admin/sla` kann die Matrix bei Bedarf an unternehmensspezifische Richtlinien angepasst werden:
| Auswirkung \ Dringlichkeit | Hoch (High) | Mittel (Medium) | Niedrig (Low) |
| :--- | :--- | :--- | :--- |
| **Hoch (High)** | P1 - Kritisch | P2 - Hoch | P3 - Mittel |
| **Mittel (Medium)** | P2 - Hoch | P3 - Mittel | P4 - Niedrig |
| **Niedrig (Low)** | P3 - Mittel | P4 - Niedrig | P4 - Niedrig |

### 6.3 Feiertagskalender & Pausenkompensation
* **Feiertage pflegen:** Unter `/admin/sla/holidays` erfassst du gesetzliche Feiertage. An diesen Tagen wird die SLA-Uhr angehalten.
* **Dynamische Pausenkompensation:** Befindet sich ein Ticket im Status `pending_customer` (Warten auf Kundenrückmeldung) oder `pending_vendor` (Warten auf Drittanbieter), wird die SLA-Laufzeit automatisch gestoppt (`sla_pauses`). Das Fälligkeitsdatum (`due_at`) verlängert sich automatisch um die Dauer der Pause.

### 6.4 Dynamische Routing- & Dispatching-Regeln
Unter **Administration → Ticket-Routing** (`/admin/routing`), verwaltet über den `RoutingRuleController` und `RoutingRuleService`, definierst du ereignisgesteuerte Dispatching- und Weiterleitungsregeln:
* Filterung nach Ticket-Kategorie, Schlagwörtern oder Service-Katalog-Artikeln.
* Automatische Zuweisung an Ziel-Service-Center und Bearbeiter / Agenten.
* Automatische Erzeugung paralleler Teilaufgaben (Sub-Tasks) für fachübergreifende Prozesse.
* Beispiel: *Wenn Kategorie = „Netzwerk“ und Auswirkung = „Hoch“, weise automatisch dem Service-Center „Infrastruktur“ zu und erzeuge die Teilaufgabe „Switch-Port prüfen“ für die Gruppe „NetOps“.*

---

## 7. CMDB- & Asset-Administration

### 7.1 Konfiguration von CI-Klassen & Attributen
In der CMDB (`/cmdb`) verwaltest du die IT-Infrastruktur:
* CIs werden mit Status (*In Betrieb*, *Wartung*, *Lager*, *Ausgemustert*), Kritikalität, Seriennummer, Standort und Organisationsposition verknüpft.
* Über Beziehungen (`runs_on`, `depends_on`, `backup_of`) kannst du Abhängigkeitsbäume visualisieren und Auswirkungsanalysen vor Changes durchführen.

### 7.2 Asset-Etiketten & QR-Code-Druck
* Für jedes Asset kann unter `/cmdb/{id}/label` ein Barcode-/QR-Code-Etikett generiert werden.
* Das Etikett enthält Asset-Tag, Seriennummer und einen QR-Code, der mobile Inventur-Scans mit Smartphones oder Barcode-Scannern ermöglicht.

### 7.3 Auto-Discovery API-Keys & Scan-Agenten-Sicherheit
Für automatische Netzwerk-Scanner, Discovery- und SBOM-Ingest-Agenten:
* Generiere unter **Administration → CMDB → API-Keys** (`/admin/cmdb/api-keys`) spezifische Tokens (`CmdbApiKeyController`).
* Das Token wird ausschließlich als kryptografischer Hash gespeichert und kann optional nach **erlaubten Endpunkten** (*CMDB Discovery* und/oder *SBOM-Upload*), **Gerätetypen**, **Standorten** und **CI-Nummernpräfixen** eingeschränkt werden (Least-Privilege-Prinzip).
* Scan-Agenten senden Inventardaten per `POST /api/v1/cmdb/ingest` (`CmdbDiscoveryApiController`) bzw. SBOMs per `POST /api/v1/cmdb/sbom/ingest` oder `POST /api/v1/cmdb/cis/{id}/sbom` unter Durchsetzung der konfigurierten Schlüssel-Scopes.

### 7.4 Service Configuration Management (SACM)
Unter `/cmdb/baselines`, `/cmdb/drifts` und `/cmdb/health` steuern Administratoren und Configuration Manager die logische Integrität und Soll-Konfigurationen:
* **Configuration Baselines (`/cmdb/baselines`):** Einfrieren geprüfter Soll-Konfigurationen für geschäftskritische IT-Services inkl. Snapshot-Archivierung und Statuszyklus (`Entwurf` &rarr; `Aktiv` &rarr; `Abgelöst`). Über `/cmdb/baselines/{id}/diff` führst du visuelle Soll-Ist-Vergleiche durch.
* **Drift Cockpit (`/cmdb/drifts`):** Schleichende Fehlkonfigurationen oder unautorisierte Änderungen aus Scanner-Läufen werden automatisch als Drifts erfasst. Mit Rechten (`cmdb.drift_manage`) können Werte als neuer Soll-Zustand akzeptiert oder im CI auf den erwarteten Wert zurückgesetzt werden.
* **Interaktive Topologie & Blast-Radius (`/cmdb/{id}/topology`):** Native SVG-Karten visualisieren Kaskadenauswirkungen im Ausfallfall und listen direkt gefährdete Business Services auf.
* **Configuration Health & Policies (`/cmdb/health`):** Konfigurierbares Regelwerk mit 10 Prüfregel-Typen (fehlende Verantwortliche, inaktive Verantwortliche/unbesetzte Stellen, fehlende Beziehungen, fehlende Wartungsverträge, veraltete Datenbestände, fehlende Stamm- oder Zusatzfelder, fehlende Baselines, offene Drifts, ungeklärte Zugriffskontrolle sowie exponierte/hochkritische CIs ohne Mindest-Absicherung). Vorinstallierte Standardregeln lassen sich bearbeiten (Name, Schweregrad, Mehrfach-Gerätetyp-Filter, CI-Status-Filter, Parameter) und deaktivieren, eigene Prüfregeln neu anlegen und löschen. Ausgemusterte CIs sind grundsätzlich ausgenommen; Regel- und CI-Änderungen werden direkt ausgewertet und zusätzlich zyklisch über `cli/cron_sacm_policy_audit.php` geprüft. Lesezugriff besteht ab `cmdb.view`, Regelverwaltung und manueller Audit-Start über `cmdb.policy_manage` (standardmäßig für Admin, Teamlead und Asset Manager).
* **Change-Attribut-Synchronisation:** In Change-Tickets geplante CI-Attribute (`ci_change_attributes`) werden bei Abschluss des Changes automatisch und atomar in die CMDB übertragen.

### 7.5 Externe CMDB-Connectors & i-doit Föderierung
Unter **Administration → Externe CMDB** (`/admin/cmdb/external`, verwaltet über `ExternalCmdbController`) richtest du bidirektionale Kopplungen zu externen Asset-Management- und Dokumentationssystemen ein:
* **System-Anbindung & Provider:** Unterstützung von i-doit via JSON-RPC 2.0 API (`src/jsonrpc.php`) mit verschlüsselter API-Key-Verwaltung und interaktivem 1-Klick-Verbindungstest.
* **Webhook-Absicherung:** Eingehende Push-Trigger auf `POST /api/cmdb/external/webhook` werden pro Connector strikt über das AES-256-GCM-verschlüsselte Webhook-Secret per `HMAC-SHA256("<timestamp>.<body>")` (`X-Webhook-Signature` oder `X-Hub-Signature-256`) in Verbindung mit dem Pflicht-Header `X-Webhook-Timestamp` (±300 s Zeitfenster) und einem atomaren Replay-Cache abgesichert; unsignierte Anfragen oder wiederholte Signaturen werden mit HTTP 401 abgewiesen.
* **Inbound-Synchronisation (Shadow-Cache):** Automatisierter Import und laufender Abgleich externer CIs in die lokale `configuration_items`-Tabelle (`external_source`, `external_id`). CIs erhalten Deep-Links (*„In i-doit öffnen“*) und stehen sofort in Tickets, Vorlagen und Changes zur Verfügung.
* **Outbound Write-Back:** Bei Abschluss von Changes (`CiChangeExecutionService`) oder Statusänderungen werden neue Attributwerte asynchron in die Queue eingereiht und an das Quellsystem zurückgemeldet (`cli/worker_cmdb_sync_queue.php`).
* **Konfliktmanagement:** Erkennung gleichzeitiger Änderungen mit geführter Konfliktlösung (`/admin/cmdb/external/conflicts`) – wahlweise setzt sich ServiceAnker durch (*Lokal gewinnt*), das Quellsystem (*Remote gewinnt*) oder der Konflikt wird ignoriert.

---

## 8. Identity & Rights Management (IRM) Administration

### 8.1 Zielsysteme (CMDB-CIs) & Ist-Stand-Import (`TargetSystemImportController`)
In ServiceAnker fungieren Configuration Items der CMDB (`/cmdb`, z. B. *Active Directory*, *SAP ERP*, *Salesforce*, *GitHub Enterprise*) direkt als IRM-Zielsysteme:
* **Berechtigungsobjekte am CI:** In der CI-Detailansicht (`/cmdb/{id}`) siehst du direkt zugeordnete IRM-Provisionierungs-Schnittstellen (inkl. Direktlink ins IRM), während die möglichen Rollen, Gruppen und Systemprivilegien zentral im Berechtigungskatalog gepflegt werden.
* **Ist-Stand-Import, editierbare Mapping-Vorlagen & ServiceAnker-Live-Snapshot (`/irm/actual-entitlements`, `/irm/actual-entitlements/templates`):** Über den `TargetSystemImportController` importierst du CSV-Exporte realer Berechtigungszuweisungen aus Zielsystemen; vorhandene Spalten-Mapping-Vorlagen lassen sich direkt über die Tabelle bearbeiten oder löschen. Ist der integrierte ServiceAnker-System-Konnektor mit einem CMDB-CI verknüpft, können Systemadministratoren zusätzlich direkt ohne CSV-Export einen **Live-Ist-Snapshot aus ServiceAnker** (mit wählbarem Umfang: RBAC-Rollen inkl. 4AP-/privilegierter Rollen, Service-Center-Mitgliedschaften inkl. vertraulicher Center, benutzerdefinierte Gruppen sowie optional inaktive Benutzer) erzeugen.

### 8.2 Berechtigungskatalog, Provisionierungs-Schnittstellen, Organisationspositionen & Zugriffsanträge
* **Berechtigungen (`EntitlementController`, `/irm/entitlements`):** Pflege und Bearbeitung einzelner Rollen, Gruppen oder Systemprivilegien (z. B. *SAP_FI_BUCHHALTER*, *AD_VPN_ACCESS*) inkl. Kritikalität, Bereitstellungsart (*Manueller Auftrag*, *LDAP/AD-Gruppe*, *REST Webhook*, *ServiceAnker (Integriert)*) und optionaler Auswahl einer Provisionierungs-Schnittstelle. Für *ServiceAnker (Integriert)* steht Systemadministratoren eine strukturierte Ziel-Auswahl (sämtliche RBAC-Rollen inkl. `[4AP]`-gekennzeichneter privilegierter Rollen, aktive Service-Center als Bearbeiter/Teamleitung, aktive Gruppen) sowie ein **1-Klick-Katalog-Abgleich** (*„Fehlende ServiceAnker-Berechtigungen übernehmen“*) zur idempotenten Vollübernahme aller noch nicht angelegten ServiceAnker-Ziele zur Verfügung.
* **Anwendungs-Provisionierungs-Schnittstellen (`ProvisioningConnectorController`, `/irm/entitlements/connectors`):** Zentrale Verwaltung von Webhook-Konnektoren für einzelne Anwendungen (CIs) oder globale Middleware-Endpunkte (HTTP-Methode `POST`/`PUT`/`PATCH`, Authentifizierung via *Bearer*, *API-Key-Header* oder *HMAC-SHA256* mit verschlüsselten Secrets, SSRF-/TLS-Schutz, Anti-Credential-Rebinding bei URL-Änderung sowie Live-Verbindungstest) sowie des fest eingebauten, nicht löschbaren **ServiceAnker-System-Konnektors** (`ServiceAnker (Integriert)`). Letzterer startet inaktiv, erfordert vor Aktivierung die Zuordnung zu einem konkreten CMDB-CI, arbeitet rein intern ohne Loopback/Token, bietet einen eigenen Konfigurations- und Ziel-Selbsttest sowie den 1-Klick-Katalog-Abgleich und darf ausschließlich von echten Systemadministratoren (`admin`) konfiguriert, aktiviert, abgeglichen oder getestet werden. Bei der Vergabe (`GRANT`) privilegierter bzw. 4-Augen-Rollen (`admin`, `revisor`, 4AP-Rollen) wird die Benutzerrolle niemals direkt geändert, sondern automatisch ein 4-Augen-Freigabeantrag unter `/admin/roles` erzeugt (Queue-Status *Wartet auf 4-Augen-Freigabe*, idempotent übersprungen bei Bestands-Inhabern); Genehmigung oder Ablehnung synchronisieren den Queue-Auftrag und das Benutzer-Entitlement atomar. Der Entzug (`REVOKE`) einer 4-Augen-Rolle wirkt sofort unter Wahrung des Mindestbestands von zwei aktiven Administratoren und storniert noch offene 4-Augen-Anträge automatisch; in Stellen-Sollkonzepten dürfen 4-Augen-Rollen ausschließlich von Systemadministratoren ergänzt oder entfernt werden. Service-Center-Zuweisungen nutzen die eigene Herkunft `irm`, ohne manuelle oder LDAP-/SCIM-Zuweisungen zu überschreiben. Direkt verlinkt aus der CMDB-CI-Detailseite (`/cmdb/{id}`) sowie aus `/admin/webhooks`.
* **Organisationspositionen & JML-Lebenszyklus (`PositionController`, `/irm/positions` bzw. `/admin/settings/positions`):** Stellenprofile (z. B. *Finanzbuchhalter*, *Software-Entwickler*) mit Vorgesetzten-Hierarchie (`supervisor_position_id`), durchgängiger Pflege der Stellenbesetzungen (**Eintritt/Joiner**, **Stellenwechsel/Mover**, **Einzelstellen-Beendigung** sowie **Austritt/Leaver** inkl. optionaler Konto-Deaktivierung bei vorhandener `user.manage`-Berechtigung direkt über die Stellenübersicht und die Stellen-Detailansicht) und – bei aktivem IRM-Modul – anwendungsfilterbarer Soll-Berechtigungs-Matrix (`/irm/positions/{id}`, Synchronisation via `POST /irm/positions/{id}/sync-entitlements`) inkl. verpflichtendem Änderungskommentar, Änderungshistorie aus dem Audit-Log sowie automatischer Soll-Delta-Einreihung (`GRANT`/`REVOKE`) in `/irm/queue`. Ist das IRM-Modul deaktiviert, steht die Pflege der Stellen-Stammdaten und organisatorischen Personalwechsel unter **Benutzer & Zugriff → Organisatorische Stellen** (`/admin/settings/positions` und `/admin/settings/positions/{id}`) zur Verfügung.
* **Zugriffsanträge & Übersichten (`AccessRequestController`, `/irm/request`, `/irm/my-access`, `/irm/team-access`):** Empfänger-geführte Beantragung einzelner oder stellenbasierter Berechtigungen (*1. Berechtigungsempfänger → 2. Anwendung / System → 3. Berechtigung / Rolle → 4. Gültigkeitsdauer → 5. Begründung inkl. bedingter Sonderrechts-Begründung*) mit automatischer Filterung auf CIs mit aktiven Berechtigungen, dynamischer Erkennung bereits vergebener bzw. laufend beantragter Rechte (ausgegraute Darstellung voll abgedeckter Systeme und bestehender Rechte samt serverseitigem Duplikatsschutz) sowie persönlicher Rechteübersicht („Meine Zugriffe“) und Vorgesetzten-Teamübersicht („Team-Zugriffe“).

### 8.3 Soll-Ist-Abgleich (Reconciliation) & Schattenrechte-Erkennung
Beim Import eines Ist-Stand-Snapshots unter `/irm/actual-entitlements` (`TargetSystemImportController`, `TargetSystemImportService`) gleicht ServiceAnker den realen Zustand des Zielsystems automatisch gegen das genehmigte Soll-Konzept ab:
* **Schattenrechte / Unberechtigter Wildwuchs (`unauthorized_wild_growth`):** Ein Benutzer besitzt Rechte im Zielsystem, für die weder eine Stellenzuordnung noch ein genehmigter Einzelantrag in ServiceAnker vorliegt.
* **Verwaiste Konten (`orphan_account`):** Im Zielsystem existiert eine Kennung, die keinem aktiven Mitarbeiter zugeordnet werden kann.
* **Fehlende Bereitstellung (`missing_in_target`):** Ein genehmigtes Soll-Recht wurde im Zielsystem noch nicht eingerichtet.
* Administratoren können aus einem Snapshot mit einem Klick eine **Soll-Ist-Abgleich-Kampagne** (`POST /irm/certification`) starten oder Bereinigungsaufträge generieren.

### 8.4 Rezertifizierungskampagnen, Kombi-Phasen, Berechtigungssystem-Klassifikation & Turnus-Planung (`CertificationController`)
* Unter `/irm/certification` (`CertificationController`) starten Administratoren manuelle oder turnusmäßige Überprüfungen als **Soll-Soll-Rezertifizierung**, **Zielsystem-Soll-Ist-Abgleich** oder **zweistufige Kombi-Kampagne (`Soll-Soll + Soll-Ist`)**, erkennen in der Kampagnenliste Herkunft (*Turnus* vs. *Manuell*), aktuelle Phase sowie Abschlussdatum und überwachen den Fortschritt unter `/irm/certification/{id}`.
* **CI-Klassifikation „Verfügt über Berechtigungssystem“ (`POST /cmdb/{id}/access-control`):** An jedem CMDB-CI wird dreiwertig gepflegt, ob es über ein eigenes Berechtigungssystem verfügt (*Ungeprüft*, *Ja*, *Nein*). Die Klassifikation ist sowohl über `cmdb.manage` (in CMDB-Anlage/-Bearbeitung) als auch durch IRM-Verantwortliche (`irm.admin`, `irm.entitlements.manage`, `irm.ci.manage_entitlements` für eigene CIs) steuerbar. Der Wechsel *Ja → Nein* erfordert eine auditierte Begründung und wird blockiert, solange aktive Benutzerberechtigungen, Stellen-Sollkonzepte, aktive Kampagnen oder ein aktiver Turnus bestehen; bei *Nein* sind Turnusse und Kampagnen gesperrt, während ein Turnus- oder Kampagnenstart an einem *Ungeprüft*-CI dieses automatisch auditiert auf *Ja* hochstuft.
* **Soll-Nacherfassung, Null-Soll & Zweistufiger Phasenübergang (`POST /irm/certification/{id}/{capture-soll,add-entitlement,confirm-zero-soll,complete,advance-phase}`):** Während einer aktiven Soll-Soll-Prüfung (und in Phase 1 einer Kombi-Kampagne, auch bei 0 bestehenden Soll-Rechten) können Prüfer fehlende Soll-Berechtigungen für Stellen oder Einzelpersonen direkt nacherfassen (wahlweise nur im Soll dokumentierend oder inkl. `GRANT`-Provisionierungsauftrag) sowie fehlende CI-Katalog-Berechtigungen anlegen. Um ein vollständiges Sollkonzept sicherzustellen, ist die reine Nachdokumentation (*Nur im Soll dokumentieren*, ohne Provisionierungsauftrag) auch für die eigene Person und die eigene aktive Stelle zulässig (transparent im Audit-Trail markiert); reguläre Entscheidungen über bestehende Review-Einträge bleiben unverändert der 4-Augen-Selbstrezertifizierungssperre unterworfen. Die aktive Bereitstellung für die eigene Person oder Stelle sowie Selbstvergabe-Anträge von Fachverantwortlichen unter `/irm/request` sind standardmäßig gesperrt und nur bei expliziter Freischaltung in den globalen IRM-Einstellungen zulässig – dann zwingend mit einem aktiven, personenverschiedenen Berechtigungsmanager am CI, unter Ausschluss privilegierter 4-Augen-ServiceAnker-Rollen und immer als erzwungener manueller Auftrag an den Berechtigungsmanager (ohne automatische Konnektor-Ausführung). Ohne Soll-Konzept ist vor Abschluss eine begründete Null-Soll-Bestätigung erforderlich. Der explizite Übergang *Phase 1 → Phase 2* friert Phase 1 schreibgeschützt ein, erstellt den Soll-Ist-Abgleich gegen den gewählten (oder optional aktualisierten) Snapshot unter Ausschluss in Phase 1 entzogener Rechte, übernimmt bestätigte konforme Rechte automatisch, erkennt zeitstempel-intelligent bereits beauftragte vs. noch offene Entzüge und schließt bei 0 offenen Abweichungen sofort revisionssicher ab. Der CSV-Prüfnachweis (`/irm/certification/{id}/export`) dokumentiert beide Phasen inkl. Nacherfassungs- und Übernahmekennzeichnung.
* Im Reiter **Turnus-Planung** (`/irm/certification?tab=schedules`, Standardfilter *Relevant: Ja & Ungeprüft*) sowie direkt auf der CMDB-Detailseite (`/cmdb/{id}`) hinterlegen IRM-Administratoren und berechtigte Fachverantwortliche (`irm.admin`, `irm.entitlements.manage`, bzw. `irm.ci.manage_entitlements` für eigene CIs; reine `cmdb.manage`-Bearbeiter sehen den Turnus-Status nur lesend) für jedes rezertifizierungsfähige CI einen festen Rezertifizierungs-Turnus (*Kein Turnus*, *Quartalsweise*, *Halbjährlich*, *Jährlich*), Kampagnentyp (*Soll-Soll*, *Soll-Ist*, *Kombi*), Stichtag, optionalen Standard-Prüfer (mit deterministischem Stellen-Fallback ohne pauschalen Admin-Fallback) und optionale pro-CI-Bearbeitungsfrist. Das Deaktivieren oder Nach-hinten-Verschieben eines Turnus erfordert eine auditierte Begründung; der gesamte Planungsstand lässt sich revisionssicher als CSV exportieren (`/irm/certification/schedules/export`).
* Über **IRM-Vorgaben** in der Werkzeugleiste von `/irm/certification` (sowohl im Reiter *Kampagnen* als auch unter *Turnus-Planung*, `POST /irm/certification/schedules/settings`, nur `irm.admin`) werden die globalen Standardwerte für Bearbeitungsfrist, Soll-Ist-/Kombi-Vorwarnzeit, Snapshot-Aktualitätsfenster, Deadline-Vorwarnung sowie die zentrale Governance-Option **„Selbstvergabe durch Fachverantwortliche zulassen“** (`irm.governance.allow_business_owner_self_grant`, Standard: deaktiviert / Fail-Closed) zentral gepflegt. Ist die Selbstvergabe aktiviert, dürfen Fachverantwortliche Berechtigungen für sich selbst oder ihre eigene aktive Stelle nur beantragen bzw. zur Bereitstellung nacherfassen, wenn am CI ein aktiver, personenverschiedener Berechtigungsmanager hinterlegt ist und keine privilegierte 4-Augen-ServiceAnker-Rolle betroffen ist; alle automatischen Konnektoren (LDAP, Webhook, integrierter ServiceAnker-Konnektor) werden dabei zwingend umgangen und ein manueller Auftrag an den Berechtigungsmanager erzeugt. Der tägliche Hintergrund-Worker (`cli/cron_irm_lifecycle.php`) startet fällige Soll-Soll-Kampagnen (sowie Soll-Ist- und Kombi-Kampagnen bei vorliegendem frischem Snapshot) automatisch, versendet deduplizierte E-Mail-Benachrichtigungen über `mail_queue` (Kampagnenstart an Prüfer & Stellvertreter, Snapshot-Erinnerungen an Berechtigungsmanager & IRM-Admins, Deadline-/Überfälligkeits-Eskalationen sowie Blocker-Warnungen) und schreibt das feste Stichtagsraster beim Abschluss jeder Kampagne ohne Termin-Drift fort.
* Führungskräfte und Prüfer bestätigen, entziehen oder legitimieren Berechtigungen einzeln oder gebündelt über die Sammelauswahl (`POST /irm/certification/{id}/decide`, `POST /irm/certification/{id}/bulk-decide` bzw. `POST /irm/certification/{id}/regularize`).

### 8.5 Provisioning-Queue & Fulfillment (`ProvisioningQueueController`)
Unter `/irm/queue` (`ProvisioningQueueController`) sehen Administratoren und IT-Bearbeiter alle ausstehenden, in Verarbeitung befindlichen, auf 4-Augen-Freigabe wartenden, abgeschlossenen und fehlgeschlagenen Bereitstellungs- und Entzugsaufgaben (`POST /irm/queue/{id}/retry`, `POST /irm/queue/{id}/reset-stuck`, `POST /irm/queue/run-batch`). Direkt erzeugte manuelle Aufträge verlinken ihr Service-Request-Ticket (`IRM#...`) unmittelbar in der Queue-Tabelle; Aufträge im Status *Wartet auf 4-Augen-Freigabe* verlinken direkt zur Freigabe unter `/admin/roles`. Fehlgeschlagene reguläre automatische Jobs (LDAP, Webhook oder nicht-4AP-ServiceAnker-Aufträge) lassen sich per **„Manuell beauftragen“** (`POST /irm/queue/{id}/convert-manual`) revisionssicher inkl. Fehlerkontext in ein manuelles Ticket an den Berechtigungsmanager überführen (für 4-Augen-geschützte ServiceAnker-Rollenaufträge ist diese Umgehung gesperrt). Verwaiste Einträge im Status *In Bearbeitung* (> 15 Minuten) bereinigt der Worker automatisch beim nächsten Lauf; zusätzlich lassen sie sich bei ruhendem Worker direkt in `/irm/queue` per **„Zurücksetzen“** sicher freigeben.

---

## 9. Enterprise Change Management & CAB-Administration

### 9.1 Change-Klassifizierung: Standard, Normal, Emergency
ServiceAnker unterscheidet 3 ITIL-Change-Typen (unterteilt in fachliche Kategorien via [`App\Enums\ChangeCategory`](../app/Enums/ChangeCategory.php)):
* **Standard-Change:** Vorab genehmigte Routine-Änderungen mit geringem Risiko (z. B. Standard-Patching). Benötigt keine gesonderte CAB-Genehmigung.
* **Normaler Change:** Erfordert eine vollständige Risikoanalyse, Implementierungs- und Rollback-Planung sowie die Freigabe durch das Change Advisory Board.
* **Emergency Change (Notfall-Änderung):** Dringliche Behebung eines schweren Ausfalls (P1). Durchläuft einen verkürzten Genehmigungsprozess durch das Emergency CAB (ECAB).

### 9.2 Change Advisory Boards (CAB) & Genehmigungs-Schwellenwerte
* Administratoren weisen Fachprüfer dem CAB zu.
* Genehmigungs-Schwellenwerte: *Einstimmigkeit erforderlich*, *Einfache Mehrheit* oder *Mindestens eine Fachfreigabe*.

### 9.3 Notfall-Änderungen & nachträgliche Revisionsprüfung
Nach der Notfall-Implementierung wechselt der Change in die Phase `pir_review`. Hier ist eine **Post-Implementation Review (PIR)** zwingend vorgeschrieben, um Revisionssicherheit zu gewährleisten.

---

## 10. E-Mail- & Postfach-Administration

Die E-Mail-Verarbeitung ist als **modulunabhängige Kern-Infrastruktur** ausgelegt und steht Administratoren unter **Administration → E-Mail** (`/admin/mail`) auch dann vollständig zur Verfügung, wenn das Modul `ticketing` deaktiviert ist. Ausgehende E-Mails (`cron_mail_queue.php`) werden modulübergreifend genutzt (u. a. Anwendungsbeschaffung, Vertragsfristen, Statuspage, Change Management, Genehmigungen und Kennwort-Reset). Bei deaktiviertem Modul `ticketing` pausieren ausschließlich der eingehende Ticket-Ingest (`cron_mail_ingest.php` sowie manuelles Abrufen) und die Ticket-Nachverarbeitung (*„Als Ticket freigeben“*), während historische Ingest-Protokolle aus Revisionsgründen lesbar bleiben.

Die E-Mail-Funktionen sind in der Sidebar unter **Administration → E-Mail** (`/admin/mail`) in einer zentralen Tab-Ansicht analog zu den Systemeinstellungen zusammengefasst:
* **Übersicht:** Kennzahlen zu Queue, Fehlern und 24h-Durchsatz sowie Schnellzugriffe.
* **Postfächer:** Verwaltung und Anbindung von Microsoft Graph- und IMAP/SMTP-Konten (`MailAccountController`).
* **Service-Center:** Matrix zur Zuordnung von Eingangs- und Ausgangspostfächern, Absendernamen, E-Mail-Signaturen, automatischen Eingangsbestätigungen sowie der **Benachrichtigung bei Ticket-Weiterleitungen** pro Service-Center (wahlweise an *alle aktiven Bearbeiter* unter Berücksichtigung persönlicher Benachrichtigungs-Einstellungen, an eine zentrale *Verteiler-Adresse* oder *ausgeschaltet*).
* **Warteschlange & Ingest:** Asynchrone SMTP-Queue überwachen, Batch-Retry für fehlgeschlagene E-Mails und Audit-Logs eingehender E-Mails (`MailMonitorController`).
* **Vorlagen (System-E-Mail-Vorlagen):** Zentrale, mehrsprachige Bearbeitung aller automatisch versendeten System-Mails (Ticketing inkl. Umklassifizierung mit Nummern-Alias `ticket.reclassified`, Zuarbeit-Einladung/Abschluss und Genehmigungsanforderung/-entscheidung, SLA, CSAT, Anwendungsbeschaffung inkl. Benachrichtigung über eingehende Hersteller-E-Mails, Statusseite, Kennwort-Reset – gefiltert nach aktivierten Modulen). Unterstützt eine Sprach-Auswahl für alle aktivierten Sprachen, globale Vorlagen, optionale Überschreibungen pro Service-Center (4-stufige Kaskade: Service-Center + Sprache → Global + Sprache → Systemstandard der Zielsprache → Rückfallsprache), Aktiv-/Inaktiv-Schalter (mit Sperre für Sicherheits-Pflicht-Mails wie `auth.password_reset`), klickbare Platzhalter-Chips inkl. `{signature}` und optionalen Bedingungsblöcken (`{#key}...{/key}`) sowie Zurücksetzen auf den Systemstandard bzw. Entfernen von Center-Überschreibungen (`MailAdministrationController`). Interne Empfänger erhalten System-Mails automatisch in ihrer persönlichen Anzeigesprache; externe Empfänger und Abschlussverteiler erhalten sie in der Instanz-Standardsprache.
* **Einstellungen:** Globale Schleifenschutz-Parameter, Rate-Limits, Dateianhangsbeschränkungen und Fallback-Absender (`MailAdministrationController`).

### 10.1 IMAP- & POP3-Postfächer anbinden
Im Tab **Postfächer** (`/admin/mail?tab=accounts`) richtest du Postfächer für den automatischen Ticket-Import ein:
* Serveradresse, Port (993 für IMAP-SSL), Verschlüsselung und Zugangsdaten.
* Zugeordnetes Service-Center, Standard-Priorität sowie **Absenderprüfung (`Authentication-Results` / DMARC / DKIM / SPF)** je Postfach im Modus **Aus**, **Weich** (Warnhinweis im Vorgang) oder **Strikt** (Quarantäne bei fehlgeschlagenem oder fehlendem Nachweis bekannter Benutzer bzw. bei Neueröffnung gegen Spoofing), optional gebunden an eine kommagetrennte Liste vertrauenswürdiger **Authserv-IDs** (z. B. `mx1.firma.de`).
* Postfach-Polling wird durch den CLI-Worker `cron_mail_ingest.php` gesteuert (oder manuell über die Schaltfläche *„Abrufen“* ausgelöst). Der Abruf verarbeitet neben Tickets auch eingehende Antworten zu Change Requests (`[CHG#...]`) sowie Beschaffungsakten (`[APP#...]`, inkl. automatischem Import angehängter Herstellerunterlagen via Microsoft Graph und IMAP) – auch bei deaktiviertem Modul Ticketing.
* **Thread-Schutz & Vertraulichkeit:** Unbeteiligte Dritte erhalten bei nicht-vertraulichen Service-Centern ausschließlich interne Notizen und Anhänge ohne Status-/SLA-Änderung oder KI-Textextraktion; bei vertraulichen Service-Centern werden fremde Absender auch bei passendem `In-Reply-To`-/`References`-Header konsequent abgefangen und in die Ingest-Quarantäne geleitet.

### 10.2 Microsoft 365 / MS Graph API (OAuth2)
Für moderne Cloud-Postfächer ohne unsicheres Basic-Auth:
1. Registriere ServiceAnker im Microsoft Azure Portal als App-Registrierung.
2. Vergib die Berechtigung `Mail.ReadWrite` (Application Permission).
3. Trage im ServiceAnker E-Mail-Konto ein:
   * **Typ:** `ms_graph`
   * **Tenant ID:** GUID deines Microsoft 365 Mandanten
   * **Client ID:** Anwendungs-ID
   * **Client Secret:** Im Azure Portal generierter geheimer Schlüssel (wird mit AES-256-GCM verschlüsselt gespeichert).

### 10.3 Postfach-Monitor, Ingest-Logs & Fehlerbehebung
Im Tab **Warteschlange & Ingest** (`/admin/mail?tab=queue`) siehst du:
* Verbindungsstatus aller Postfächer und ausstehende Versandaufträge in Echtzeit.
* Fehlerhafte E-Mails können einzeln oder per Batch (*„Alle Fehlerhaften wiederholen“*) erneut eingereiht werden.
* Protokoll importierter E-Mails sowie die **einheitliche Ingest-Quarantäne** (Filter *„Quarantäne (offen)“*): Verdächtige, gespoofte oder bei vertraulichen Service-Centern unautorisierte Eingänge werden inklusive Textkörper und sicher zwischengespeicherten Anhängen angezeigt und lassen sich gezielt an den erkannten Zielvorgang (Ticket, Change, Beschaffungsakte) oder als neues Incident-Ticket freigeben bzw. revisionssicher verwerfen.
* **Schutz sensibler Einmal-Tokens & vertraulicher Service-Center:** Der Textkörper sicherheitsrelevanter Versandaufträge (insbesondere Kennwort-Reset-Links und Feedback-Einmallinks) wird im Mail-Monitor für alle Rollen verborgen und nach erfolgreichem Versand automatisch aus der Warteschlange entfernt. E-Mails vertraulicher Service-Center sind ausschließlich für berechtigte Mitglieder bzw. Rollen mit globaler Service-Center-Sicht einsehbar.

### 10.4 SMTP-Versand & E-Mail-Templates
* Im Tab **Einstellungen** (`/admin/mail?tab=settings`) verwaltest du globale Absenderdaten (`MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`), systemweite Disclaimer sowie die **Aufbewahrungsfrist für die Ingest-Quarantäne in Tagen** (Standard: 30 Tage; abgelaufene Payloads und Quarantäne-Anhänge werden automatisiert bereinigt).
* **Automatische Abruf-Postfach-Prüfung für die Standard-Absender-Adresse:** Direkt unter dem Feld *Absender-Adresse (Standard)* prüft ServiceAnker serverseitig und live (bei Eingabe sowie per Klick auf **„Prüfen“**), ob für diese Adresse ein Postfach (primäre Adresse oder Microsoft-Graph-Shared-Mailbox-UPN) angelegt und für den E-Mail-Abruf aktiviert ist. Fehlt ein Postfach oder ist der Abruf deaktiviert, zeigt die Ansicht eine nicht-blockierende Warnung (auch als Hinweis-Toast beim Speichern) inklusive Direktlink zum Anlegen (mit vorausgefüllter E-Mail-Adresse) bzw. Bearbeiten des Postfachs; bei aktivem Abruf weist ein Zusatzhinweis gegebenenfalls auf einen fehlgeschlagenen letzten Abruf oder global pausierte Empfangsmodule hin.
* Ausgehende E-Mails werden asynchron über die `mail_queue` durch `cron_mail_queue.php` versendet.

### 10.5 Modulare Benachrichtigungs-Präferenzen & E-Mail-Steuerung
Zur Vermeidung von E-Mail-Überflutung (**Notification Fatigue**) steuern Benutzer ihre E-Mail-Präferenzen modular im eigenen Profil (`/profile/notifications`, `ProfileNotificationController`):
* **Rollenbasierte System-Defaults:** Solange ein Benutzer keine individuellen Präferenzen speichert, greifen rollenspezifische Voreinstellungen (z. B. erhalten 1st/2nd-Level-Bearbeiter Benachrichtigungen bei Zuweisung `ticket.assigned`, Kundenrückmeldungen und SLA-Eskalationen, während Melder Eingangs- und Statusbestätigungen erhalten).
* **Unveränderliche Sicherheits-Mails (Mandatory):** Transaktionale Systemnachrichten wie Kennwort-Reset-Mails (`auth.password_reset`) können von Benutzern niemals abgewählt werden (`isMandatory()`).
* **Modulabhängige Filterung:** In `/profile/notifications` werden ausschließlich Benachrichtigungs-Kategorien aktuell aktiver Systemmodule angezeigt. Bereits gespeicherte Benutzer-Präferenzen für vorübergehend deaktivierte Module bleiben in der Datenbank unverändert erhalten.
* **Audit-Trail:** Jede Änderung an Benachrichtigungs-Präferenzen wird im Append-Only-Audit-Trail (`audit_logs`) unter der Aktion `user_notification_preferences_updated` revisionssicher mit vorherigen und neuen Einstellungen protokolliert.

---

## 11. LDAP / Active Directory Integration

### 11.1 LDAP-Verbindungsparameter & Transportverschlüsselung
Unter **Administration → LDAP** (`/admin/ldap`) bindest du dein Unternehmens-Verzeichnis an:
* **Server-Host:** IP oder FQDN des Domain Controllers.
* **Port & Sicherheit:** Port 636 mit LDAPS (empfohlen) oder Port 389 mit StartTLS.
* **Bind-User:** Servicekonto zum Durchsuchen des Verzeichnisses (z. B. `CN=svc_serviceanker,OU=Services,DC=firma,DC=local`).
* **Base DN:** Suchbasis für Benutzer (z. B. `OU=Mitarbeiter,DC=firma,DC=local`).

### 11.2 Gruppen-Mapping auf ServiceAnker-Rollen & Service-Center
Unter `/admin/ldap/mappings` mappst du Active Directory Sicherheitsgruppen auf ServiceAnker-Rollen sowie optional direkt auf ein Ziel-Service-Center samt Funktion (**Bearbeiter** oder **Teamleitung**):
* `CN=IT-Teamleads,OU=Gruppen...` → Rolle `Teamlead`, Service-Center `IT Service Desk` (Funktion: `Teamleitung`)
* `CN=IT-Support,OU=Gruppen...` → Rolle `Agent`, Service-Center `IT Service Desk` (Funktion: `Bearbeiter`)
* `CN=Alle-Mitarbeiter,OU=Gruppen...` → Rolle `Requester`
* **Automatische Rückstufung (Fail-Closed):** Verlässt ein Benutzer eine auf `Teamleitung` gemappte Sicherheitsgruppe im Verzeichnisdienst, entzieht der LDAP-Sync bzw. die Anmeldung das zugehörige Teamleitungs-Mandat im Ziel-Service-Center automatisch (sofern keine andere aktive Gruppenzuweisung das Mandat begründet).
* **Sicherheitshinweis:** Privilegierte Systemrollen (`admin`, `revisor`), benutzerdefinierte Rollen mit Vier-Augen-Berechtigungen sowie **vertrauliche Service-Center** können weder über LDAP-Mappings noch über SCIM-Gruppenmappings oder OIDC-Claims automatisch vergeben werden; ihre Zuweisung erfolgt ausschließlich kontrolliert innerhalb von ServiceAnker (im integrierten IRM-Konnektor sind vertrauliche Service-Center im allgemeinen Self-Service-Katalog ausgeblendet und an das Vier-Augen-Prinzip durch vertrauliche Teamleitung bzw. Systemadministratoren gebunden).
* **Zugangsdatenschutz bei Konfigurationsänderungen:** Werden bei LDAP, OIDC SSO oder E-Mail-Postfächern Zielserver, Port, Bind-DN, Client-ID, CA-Zertifikat oder die TLS-Verschlüsselung geändert, muss das zugehörige Passwort bzw. Client-Secret aus Sicherheitsgründen neu eingegeben werden (Schutz vor unbefugter Weiterleitung gespeicherter Zugangsdaten). Gespeicherte OAuth-Zugriffstoken werden bei Änderungen automatisch verworfen.

### 11.3 Synchronisations-Diagnose & CLI-Lauf
* **Verbindungstest:** Klicke auf *„Verbindung testen“*, um BIND und Zertifikatsvalidierung zu prüfen.
* **Automatischer Sync:** Der CLI-Worker `cli/ldap_sync.php` synchronisiert stündlich Benutzer und Gruppenzuweisungen.
* **Manueller CLI-Aufruf:**
  ```bash
  docker compose exec app php cli/ldap_sync.php
  ```

### 11.4 OpenID Connect (OIDC) Single Sign-On (SSO) & Multi-Faktor-Authentifizierung
Unter **Administration → SSO & MFA** (`/admin/security/sso`, `OidcSecurityController`) konfigurieren Administratoren zentrale Identity Provider sowie globale Zwei-Faktor-Richtlinien:
* **IdP-Anbindung:** Unterstützung für Microsoft Entra ID (Azure AD), Keycloak, Okta und Google Workspace mittels OAuth 2.0 Authorization Code Flow mit **PKCE (RFC 7636, S256)**.
* **Discovery-Metadaten:** Eingabe der Well-Known-URL (`/.well-known/openid-configuration`) mit interaktivem Verbindungstest (`/api/security/sso/test`).
* **Redirect-URI:** `https://<domain>/auth/oidc/callback` muss im Identity Provider als autorisierte Umleitungs-URI hinterlegt sein.
* **Just-in-Time (JIT) Provisioning & Claim-Mapping:** Automatische Benutzeranlage beim Erstlogin. Zuordnung von E-Mail, Vor- und Nachname sowie Ableitung von Rollen aus IdP-Gruppen oder Zuweisung einer Standardrolle.
* **MFA-Erzwingung bei lokalem Login:** Festlegung von Rollen (z. B. `admin`, `revisor`), für die bei lokaler Authentifizierung ein zweiter Faktor (**TOTP nach RFC 6238**) zwingend vorgeschrieben ist.
* **MFA für Benutzer zurücksetzen:** Sollte ein Benutzer sein Smartphone oder die Authenticator-App verlieren, können berechtigte Administratoren unter `/admin/users` über die Schaltfläche *„MFA-Reset“* (`POST /admin/users/{id}/reset-mfa`) den Zweitfaktor revisionssicher zurücksetzen. Für privilegierte Konten (Systemadministratoren, Prüfer sowie Konten mit Vier-Augen-Berechtigungen) ist der MFA-Reset strikt aktiven Systemadministratoren vorbehalten.
* **HTTPS-Pflicht für Produktiv-SSO:** Außerhalb lokaler Entwicklungs- und Testumgebungen akzeptiert die OIDC-Anbindung ausschließlich `https://`-Endpunkte; der PKCE-Transaktionszustand wird verschlüsselt im HttpOnly-Cookie abgelegt.

### 11.5 SCIM 2.0 Enterprise Identity Provisioning
ServiceAnker implementiert das standardisierte SCIM 2.0-Protokoll (System for Cross-domain Identity Management, RFC 7643 und RFC 7644) zur automatisierten Benutzer- und Gruppenbereitstellung aus führenden Identity Providern (z. B. Microsoft Entra ID / Azure AD, Okta, PingFederate, Keycloak).

* **Modul-Steuerung & Vier-Augen-Prinzip:**
  * Das SCIM-Modul (`SystemModule::SCIM`) ist standardmäßig als Opt-in deaktiviert.
  * Die Aktivierung erfolgt über das Vier-Augen-Prinzip (Dual Control) unter **Administration → Einstellungen → Module & Funktionen** (`/admin/settings?tab=modules`) oder per Konfigurationsvariable in `.env` (`MODULE_SCIM_ENABLED=true|false`).
* **Verwaltungsoberfläche (`ScimAdminController`, `/admin/scim`):**
  * Berechtigung `scim.manage` erforderlich (reine Leseansicht für Auditoren via `scim.view`).
  * **API-Endpunkt-Übersicht:**
    * Discovery-Endpunkte: `GET /api/scim/v2/ServiceProviderConfig`, `GET /api/scim/v2/Schemas`, `GET /api/scim/v2/ResourceTypes`
    * Ressourcen-Endpunkte: `/api/scim/v2/Users`, `/api/scim/v2/Groups`
  * **SCIM API-Token (Bearer-Authentifizierung):**
    * Generierung kryptografisch sicherer Token (64 Hex-Zeichen / 256 Bit Entropie).
    * Der Klartext-Token wird dem Administrator genau **einmalig** nach Erstellung in einem Warnbanner angezeigt; in der Datenbank wird ausschließlich ein SHA-256-Hash (`token_hash`) persistent gespeichert.
    * Konfigurierbares Ablaufdatum (optional unbegrenzt) sowie manuelle sofortige Token-Sperrung (`POST /admin/scim/tokens/{id}/revoke`).
    * Tracking von `last_used_at` bei jeder erfolgreichen API-Anfrage.
  * **Gruppen- & Rollen-Mapping (`scim_group_mappings`):**
    * Zuordnung von SCIM-Gruppennamen (`scim_group_name`, z. B. `IT-Service-Desk`, `Key-User`) zu internen Rollen (`role_name`: z. B. `service_agent`, `customer`) und optionalen Standard-Service-Centern (`service_center_id`).
    * Bei der Synchronisation von Gruppen (`PUT /api/scim/v2/Groups/{id}`) oder Benutzeranlagen weist ServiceAnker den Benutzern automatisch die konfigurierte Rolle und Service-Center-Zuordnung zu.
* **Deprovisioning & Sofort-Sperre bei Mitarbeiteraustritt:**
  * Identity Provider deprovisionieren Benutzer via `PATCH /api/scim/v2/Users/{id}` mit `{"Operations": [{"op": "replace", "path": "active", "value": false}]}`.
  * **Sicherheits-Automatisierung:**
    1. Das Benutzerkonto wird sofort deaktiviert (`is_active = 0`).
    2. Offene zugewiesene Tickets werden automatisch entkoppelt (`assigned_to_user_id = NULL`), um Bearbeitungsstillstand zu verhindern.
    3. Revisionssichere Protokollierung im Audit-Log unter der Aktion `scim_user_disabled`.
* **Schutz vor Aussperrung des letzten Administrators (Self-Lockout Prevention):**
  * Versucht ein IdP via SCIM den letzten aktiven Administrator zu deaktivieren oder dessen Admin-Rolle zu entziehen, blockiert der Service die Operation atomar mit einem RFC 7644 SCIM-Fehler (`403 Forbidden`, `mutability`).

---

## 12. Wissensdatenbank, Ticket-Deflection & LLM

### 12.1 Pflege der Wissensartikel & Schlagworte
Unter **Wissensdatenbank** (`/kb`, `KnowledgeBaseController`) pflegst du FAQ-Artikel und Lösungen:
* Jeder Artikel kann für spezifische Service-Center oder öffentlich freigegeben werden.
* Vergabe relevanter Such-Keywords zur Optimierung der Trefferquote.

### 12.2 Ticket Deflection (Self-Service Vermeidungsrate)
Tippt ein Anwender einen Störungstitel ein, sucht das System live via Fetch-API (`/api/smart-search`, `/api/deflection`) nach passenden Lösungsartikeln:
* Klickt der Anwender auf *„Problem gelöst (kein Ticket erforderlich)“*, wird dies im `ticket_deflection_logs` (`/api/deflection/track`) protokolliert.
* Unter `/reports` (`ReportController`) können Administratoren die Ticket-Vermeidungsquote auswerten.

### 12.3 LLM-Assistent (Ollama / Cloud-APIs) & Task-basierte Prompt-Konfiguration
Unter **Administration → KI & Sprachmodelle** (`/admin/llm`, `LlmController`):
* **Modul-Steuerung (`SystemModule::AI_ASSISTANT`):** Das KI-Subsystem kann im Modul-Management (`/admin/settings?tab=modules`) global deaktiviert werden. Bei Deaktivierung greift sofort Graceful Degradation (keine Fehlermeldungen, sauberes Ausblenden aller KI-Buttons).
* **Globale Provider-Basis:** Lokaler Betrieb via **Ollama** (Datensouveränität) oder OpenAI-kompatible APIs. Über die Schaltfläche *„Modelle abrufen“* liest ServiceAnker installierte Modelle live via `GET /api/tags` (`/api/admin/llm/models`) aus und stellt sie im Auswahldropdown bereit.
* **Aufgabenspezifische Profile (`ai_task_configurations`, 8 Tasks):** Jede Fachaufgabe kann separat parametrisiert werden (strikter Synchron-Timeout: 1–5 s, Standard: 2–3 s):
  * **Suche & Ticket-Deflection (`smart_search`):** Schnelles Modell (z. B. `llama3.2`), niedrige Temperatur (`0.05`).
  * **E-Mail- & Antwortvorschläge (`ticket_reply`):** Sprachgewandtes Modell (z. B. `mistral`), moderate Temperatur (`0.35`) für empathische Support-Antworten.
  * **Ticket-Zusammenfassung (`ticket_summary`):** Strukturierte 3-Punkte-Kompaktansicht für Bearbeiter.
  * **Triage & Auto-Klassifikation (`ticket_triage`):** Deterministische Klassifikation von Störung vs. Service-Anfrage.
  * **Wissensartikel-Entwurf (`kb_draft`):** Redaktionelle, anonymisierte Aufbereitung gelöster Tickets für die Wissensdatenbank.
  * **Herstellerunterlagen- & Gate-Analyse (`procurement_doc_analysis`):** Strukturierte Extraktion von Sicherheits-, Datenschutz- und Architekturmerkmalen aus PDF-/Textdokumenten für die Anwendungsbeschaffung.
  * **Schwachstellen-Advisory-Zusammenfassung (`vulnerability_advisory_summary`):** Kompakte Zusammenfassung technischer Sicherheitsmeldungen für Betrieb & Management.
  * **Schwachstellen-Triage-Entwurf (`vulnerability_triage_draft`):** Strukturierter Triage-Entwurf (`affected` / `not_affected` / `monitoring`) samt Begründung und Workaround.
* **Prompt-Editor mit Sprachvariable (`{{language}}`):** Die Standard-System-Prompts passen sich automatisch an die aktive Sprache des Benutzers an; bei eigenen Admin-Prompts steuert der Platzhalter `{{language}}` dynamisch die Zielsprache der KI-Ausgabe (z. B. *German* oder *English*). Unvertrauenswürdige Ticket-, Dokument- und Advisory-Daten werden aus Prompt-Injection-Schutzgründen niemals über Variablen in den System-Prompt interpoliert, sondern vom Backend strikt in XML-Delimitern (`<untrusted_...>`) isoliert. Ein 1-Klick-Reset auf die Werkseinstellungen ist jederzeit möglich.
* **Inline-Test-Simulator:** Direkter Probelauf eines Prompts mit Beispieltexten zur sofortigen Qualitätskontrolle.

### 12.4 System-Handbücher im Knowledge-Management (/kb)
Um Dokumentation nahtlos im Arbeitsfluss bereitzustellen, sind das **Administrator-Handbuch** und das **Benutzer-Handbuch** direkt in die Knowledge-Management-Funktion (`/kb`) eingebunden:
* **Administrator-Handbuch aufrufen:** Unter `/kb/manual/admin` steht das vollständige Admin-Handbuch formatiert mit Inhaltsverzeichnis, Code-Highlighter und Druckfunktion bereit.
* **Zugriffsschutz:** Der Aufruf von `/kb/manual/admin` ist rollenbasiert geschützt (`can:system.settings` oder Rolle `admin`). Unbefugte Aufrufe werden mit einer Sicherheitsmeldung auf `/kb` umgeleitet.
* **Benutzer-Handbuch:** Steht unter `/kb/manual/user` allen angemeldeten Benutzern direkt zur Verfügung.
* **Rendering-Engine:** Die Dokumente werden über [`App\Core\MarkdownHelper`](../app/Core/MarkdownHelper.php) direkt aus den Versionskontroll-Dateien (`docs/ADMIN_MANUAL.md` und `docs/USER_MANUAL.md`) generiert, sodass Änderungen am Markdown-Code ohne Verzögerung im Web-Portal sichtbar sind. Enthaltene Architektur-, Ablauf-, Zustands- und Sequenzdiagramme werden serverseitig dynamisch, sprachabhängig (Deutsch/Englisch) sowie hell-/dunkelmodusfähig über den [`App\Core\NativeDiagramRenderer`](../app/Core/NativeDiagramRenderer.php) vollständig offline-fähig als Vektor-SVG gerendert (Zero-Dependency & Zero-JS).

---

## 13. Customer Satisfaction (CSAT)

### 13.1 Konfiguration des CSAT-Feedback-Loops
Unter **Administration → CSAT → Einstellungen** (`/admin/csat/settings`):
* **Automatischer Versand:** Nach Schließen eines Tickets erhält der Requester eine E-Mail mit einem personalisierten Bewertungslink.
* **Token-Sicherheit:** Der Bewertungslink nutzt ein kryptografisch gehashtes Einmal-Token. Nach Abgabe wird das Token entwertet.
* **Gültigkeitsdauer:** Konfigurierbar in Tagen (Standard: 14 Tage).
* **Optionen:** Erlaubt 1–5 Sterne Bewertung sowie optionale Freitext-Rückmeldungen (anonym oder mit Benutzernamen).

### 13.2 Auswertungen, KPI-Metriken & Trendanalysen
Unter `/admin/csat` analysieren Administratoren:
* Durchschnittlicher Zufriedenheitswert (CSAT Score in %).
* Rücklaufquote der Umfragen.
* Filterung nach Zeiträumen, Service-Centern und Bearbeiter-Teams.

---

## 14. Statusseite & Vorfallskommunikation

### 14.1 Dienste & Komponenten definieren
Unter **Administration → Statusseite** (`/admin/services`, `StatusController`) definierst du öffentlich oder intern sichtbare Systemkomponenten:
* Beispiele: *E-Mail-Server*, *ERP-System*, *VPN-Zugang*, *WLAN-Infrastruktur*.
* Status-Zustände: *Betriebsbereit (Operational)*, *Leistungseinschränkung (Degraded)*, *Teilausfall (Partial Outage)*, *Schwerer Ausfall (Major Outage)*.

### 14.2 Vorfälle (Incidents) & geplante Wartungsfenster publizieren
* Bei Großstörungen können Administratoren Vorfallsmeldungen veröffentlichen, die prominent im Self-Service-Portal angezeigt werden.
* Geplante Wartungsfenster informieren Anwender vorab über Ausfallzeiten.

### 14.3 Major Incident Management (MIM) Governance & Berechtigungen
Administratoren steuern und überwachen den MIM-Krisenprozess für geschäftskritische Ausfälle (P1 Critical):
* **Modul-Aktivierung:** Unter **Administration → Einstellungen → Module & Funktionen** (`/admin/settings?tab=modules`) kann das Modul `major_incidents` ein- und ausgeschaltet werden (unterliegt dem technischen 4-Augen-Prinzip bzw. dem `.env`-Schalter `MODULE_MAJOR_INCIDENTS_ENABLED`).
* **RBAC-Berechtigungen:**
  - `major_incident.view`: Einsicht in Krisen-Cockpit, Live-War-Rooms und Post-Incident-Reviews (Standard: Revisor, Teamlead, Agent).
  - `major_incident.declare`: Erhebung regulärer Incidents zu Major Incidents (`/tickets/{id}/declare-major`) (Standard: Admin, Teamlead, Agent).
  - `major_incident.contribute`: Verfassen von Lagemeldungen im Live-Ticker und Zuweisung von Responder-Rollen (Standard: Admin, Teamlead, Agent).
  - `major_incident.broadcast`: Veröffentlichung von Stakeholder-Updates auf der Status-Seite und Portal-Banner (Standard: Admin, Teamlead).
  - `major_incident.manage`: Ernennung von Incident Commandern, Tech Leads, Scribes und Bearbeitung von Konferenz-Bridges (Standard: Admin, Teamlead).
  - `major_incident.close`: Abschluss von Major Incidents mit Lessons Learned und PIR-Freigabe (Standard: Admin, Teamlead).
* **Multi-Channel-Integration:** Bei Erhebung eines Major Incidents und Veröffentlichung von Stakeholder-Broadcasts werden automatisch Status-Page-Updates erzeugt und Webhook-Benachrichtigungen (Ereignisse `major_incident.declared`, `major_incident.broadcast`) über die sichere SSRF-geprüfte Webhook-Queue versendet.

---

## 15. Datenverwaltung, Import/Export & DSGVO

### 15.1 Konfigurierbarer CSV/JSON-Import mit Feld-Mapping
Unter **Datenverwaltung** (`/data/import`, `/data/export`, `/data/packages`, `/data/templates/import`, `/data/templates/export`, `/data/history`, `/data/permissions`, `DataManagementController`):
1. **Mit Vorlage oder Schnell-Import (Auto-Mapping):** Du kannst entweder mit einer wiederverwendbaren Import-Vorlage arbeiten oder im Modus **Schnell-Import** direkt Fachbereich und Zielobjekt wählen und eine CSV-/JSON-Datei hochladen. ServiceAnker liest die Kopfzeilen automatisch aus, schlägt passende Ziel-Attribute anhand von Schlüsseln, Bezeichnungen und Synonymen vor (inkl. Beispielwerten und Erkennungs-Badge) und erlaubt auf Wunsch das direkte Speichern der Zuordnung als neue Vorlage.
2. **1-Klick-Musterdatei (`GET /data/sample`):** Für jedes freigegebene Zielobjekt sowie jede bestehende Import-Vorlage steht eine sofort herunterladbare CSV- oder JSON-Musterdatei mit gültigen Spaltenköpfen und Beispieldaten bereit.
3. **Validierungsvorschau (Dry-Run) & Transaktionsschutz:** Vor dem Schreiben prüft das System Datentypen, Pflichtfelder und referenzielle Integrität. Du wählst zwischen *Upsert*, *Nur Neu* oder *Nur Aktualisieren* sowie striktem Gesamt-Rollback (Standard) oder zeilenweiser Ausführung inkl. herunterladbarer Fehler-CSV und revisionssicherem Datei-Archiv unter `/data/history`.
4. **Schnell-Export & dynamische Export-Filter (`/data/export`):** Neben gespeicherten Export-Vorlagen (deren Standard-Filter jetzt im Vorlagen-Formular pflegbar sind und beim Download bei Bedarf verfeinert werden können) bietet der **Schnell-Export** die freie Auswahl von Zielobjekt, Format (CSV/JSON), Spalten und dynamischen Filtern (z. B. CI-Typ, Status, Suchbegriff, Risikostufe, Aktiv-Status) – optional direkt als neue Export-Vorlage speicherbar.
5. **Granulare Zielobjekt-Berechtigungen (`/data/permissions`):** Über das Hybrid-Berechtigungsmodell steuerst du je Rolle und Fachbereich, ob der Domain-RBAC-Standard für alle Zielobjekte gilt oder ob eine explizite Zielobjekt-Matrix (getrennt nach **Import**, **Export** und **Vorlagen**, strikt Fail-Closed) greift. So kann eine Rolle z. B. im IRM organisatorische Stellen importieren, während der Import von Anwendungsberechtigungen gesperrt bleibt. Die Systemrolle `admin` behält stets Vollzugriff; Revisor-Rollen bleiben strikt lesend. Alle Änderungen werden revisionssicher im Änderungsprotokoll protokolliert.
6. **Unterstützte Fachbereiche, Zielobjekte & Inline-Referenzen:** Alle 7 Kernbereiche mit insgesamt 16 Zielobjekten stehen für Import, Export und Musterdateien bereit:
   - **CMDB:** *Configuration Items* (inkl. hierarchischem Standortpfad `location_path`, persönlicher Gerätezuweisung mit Ausgabehistorie, Fach-/Technik-/Berechtigungs-Verantwortlichen als Person oder Stelle, Schutzbedarf, Netzwerk-Exposition, Zugriffsverwaltung, 1st/2nd-Level-Service-Center, verknüpften Vertragsnummern `contract_numbers` und dynamischen Typ-Vorlagen-Attributen `attr:<key>`) sowie *CI-Abhängigkeiten & Topologie* (`ci_relationship`).
   - **Standorte:** 4-stufige Hierarchie (*Standort → Gebäude → Etage → Raum*) inkl. Pfad-/Kürzel-Auflösung, Ebenen- und Zyklenprüfung sowie Export in Baumreihenfolge.
   - **IRM (Identity & Rights Management):** *Organisatorische Stellen*, *Berechtigungen (Entitlements)*, *Stellenzuweisungen (Mitarbeiter ↔ Stelle)*, *Sollkonzept-Matrix (Stelle ↔ Berechtigung)* sowie *Ist-Berechtigungen (Benutzer ↔ Berechtigung)* unter Schutz technischer und interner Bereitstellungswege.
   - **Verträge & Software-Lizenzen:** *Verträge* (inkl. optionaler Kosten, Fristen und `linked_ci_numbers`) sowie *Software-Lizenzen* (inkl. Vertragsbezug, `assigned_user_emails` und `assigned_ci_numbers`).
   - **Benutzer & Gruppen:** *Benutzer-Stammdaten* (inkl. `location_path` und `group_slugs` – streng ohne Passwort-/MFA-Export und mit strikter Blockade von Vier-Augen-/Admin-/Revisor-Rollenzuweisungen) sowie *Benutzerdefinierte Gruppen* (inkl. `member_emails`).
   - **Wissensdatenbank:** *Wissensdatenbank-Artikel* (inkl. automatischer Slug-Erzeugung, Kategorie, Schlagwörtern, Inhalt, Lösung und Sichtbarkeit).
   - **Service-Desk-Stammdaten:** *Kategorien* (inkl. Service-Center-Zuordnungen), *Textbausteine (Canned Responses)* sowie *Service-Center* (inkl. Support-Ebene und benutzerdefinierter Gruppen) unter strikter Isolation vertraulicher Service-Center.
7. **Fachbereichsübergreifende Datenpakete (`/data/packages`):** Über den Reiter **Datenpakete** exportierst und importierst du verknüpfte Datensätze über mehrere Fachbereiche hinweg in einem Arbeitsgang – wahlweise über **5 kuratierte 1-Klick-Presets** (*CMDB & IT-Assets Komplett*, *IRM & Berechtigungskonzept*, *Organisation, Benutzer & Service Desk*, *Wissensdatenbank & Textbausteine*, *Gesamtpaket*) oder per individueller Zielobjekt-Auswahl. Als Format stehen ein **ZIP-Paket** (`manifest.json` inkl. SHA-256-Prüfsummen + Excel-kompatible UTF-8-CSVs je Zielobjekt) sowie ein kompaktes **Multi-Entity-JSON-Bundle** (inkl. 1-Klick-Musterpaket-Download) zur Verfügung. Beim Paket-Import werden alle enthaltenen Zielobjekte in fester Abhängigkeitsreihenfolge (#1 Standorte bis #16 Wissensdatenbank) zunächst im transaktionalen **Cross-Entity-Dry-Run** (inkl. Prüfung paketintern neu angelegter Referenzen ohne Datenbankänderung) validiert und anschließend atomar (Alles-oder-Nichts) oder zeilenweise eingespielt. Jedes einzelne Zielobjekt im Paket unterliegt strikt deiner Berechtigungsmatrix (Fail-Closed); Revisoren können ausschließlich autorisierte Pakete exportieren.

### 15.2 Sichere Exporte & Schutz vor Formula Injection
* Exporte aller unterstützten Fachbereiche (CMDB, Standorte, IRM, Verträge & Lizenzen, Benutzer & Gruppen, Wissensdatenbank, Service-Desk-Stammdaten sowie Tickets/Berichte) können als CSV oder JSON erzeugt werden.
* **Schutz vor CSV Formula Injection (CWE-1236):** Werte, die mit Formelzeichen (`=`, `+`, `-`, `@`, `\t`, `\r`) beginnen, werden automatisch mit einem führenden Apostroph (`'`) neutralisiert.

### 15.3 DSGVO / GDPR Pseudonymisierung von Altdaten
Unter **Administration → DSGVO** (`/admin/gdpr`):
* Gemäß Gesetzgebung dürfen personenbezogene Daten in Alttickets nach Ablauf der Aufbewahrungsfrist nicht unbegrenzt gespeichert werden.
* **Automatischer Lauf:** Der CLI-Worker `cron_gdpr_cleanup.php` läuft täglich um 02:00 Uhr und anonymisiert Tickets, die älter als `GDPR_RETENTION_DAYS` (Standard: 365 Tage) sind.
* **Manuelle Ausführung:** Kann im Notfall direkt über die Schaltfläche *„Bereinigung jetzt ausführen“* angestoßen werden.
* Personenbezogene Felder (Name, E-Mail, Telefon, IP, gecachte KI-Zusammenfassungen, E-Mail-Warteschlangen- und Eingangs-/Quarantäne-Protokolle, Ticket-, Change- und Beschaffungs-Korrespondenz, Zuarbeiten, Wiedervorlagen, Genehmigungsbegründungen, Passwort-Reset-Metadaten sowie Status-Broadcast-Abos) werden durch neutrale Pseudonyme ersetzt bzw. bereinigt; Ticket-Metadaten für statistische Auswertungen bleiben erhalten.

### 15.4 Externe Multi-Datenbank-Migration
ServiceAnker unterstützt den assistentengestützten Wechsel des Datenbank-Backends:
* Über die Endpunkte `/api/admin/database/*` kann ein unterbrechungsfreier Schematransfer und Daten-Chunk-Transfer von z. B. MySQL auf PostgreSQL oder MS SQL Server durchgeführt werden.

### 15.5 Datenbank-Privilegientrennung (Least Privilege) & RDBMS-seitige Audit-Härtung
Zur Härtung der Produktionsdatenbank und Erfüllung von Compliance-Anforderungen (BSI IT-Grundschutz, ISO/IEC 27001) stellt ServiceAnker ein **3-User-Rollenmodell** auf RDBMS-Ebene bereit:

1. **Migration-User (`serviceanker_migrator`):**
   * Besitzt DDL- und DML-Rechte (`ALL PRIVILEGES` bzw. `db_owner`).
   * Wird exklusiv von `bin/migrate.php` / `cli/migrate.php` für Schema-Migrationen genutzt.
   * Konfigurierbar über `DB_MIGRATION_USERNAME` und `DB_MIGRATION_PASSWORD` in `.env`.
2. **Runtime- / Applikations-User (`serviceanker_app`):**
   * Besitzt minimale DML-Rechte (`SELECT, INSERT, UPDATE, DELETE`) auf Fachdaten.
   * **Keine DDL-Berechtigungen** (kein `CREATE TABLE`, `ALTER TABLE`, `DROP TABLE`).
   * **Strikte Unveränderbarkeit des Audit-Logs (Append-Only):** Auf der Tabelle `audit_logs` sind `UPDATE`, `DELETE`, `DROP` und `TRUNCATE` auf Datenbankebene ausgeschlossen (bei MySQL/MariaDB über `REVOKE ALL PRIVILEGES` + `SELECT, INSERT, EXECUTE` auf `db.*` sowie gezielte `UPDATE, DELETE`-Grants je Basistabelle außer `audit_logs`, da MySQL kein Tabellen-`REVOKE` auf `db.*` zulässt; bei PostgreSQL/MS SQL über `REVOKE`/`DENY`). Der User darf auf `audit_logs` ausschließlich `SELECT` und `INSERT` ausführen (unter MySQL/MariaDB bei Erstinstallation vor `migrate.php` oder nach Updates mit neuen Tabellen Grant-Skript einmalig erneut einspielen).
   * Verhindert Spurenverwischung selbst bei einer hypothetischen SQL-Injection oder Web-Server-Kompromittierung.
   * Konfigurierbar über standardmäßiges `DB_USERNAME` und `DB_PASSWORD`.
3. **Optionaler Revisor- / Audit-User (`serviceanker_auditor`):**
   * Strenger Lesezugriff (`SELECT`) ausschließlich auf `audit_logs`.
   * Geeignet für externe Auditoren, SIEM- und SOC-Kopplungen.
   * Konfigurierbar über `DB_AUDIT_READONLY_USERNAME` und `DB_AUDIT_READONLY_PASSWORD`.

#### Integrierter WebGUI-Assistent (/admin/settings?tab=database)
Direkt in der Web-Oberfläche unter **Administration → Einstellungen → Datenbank** steht Administratoren ein geführter Assistent für den Rollenmodell-Wechsel und die Härtung zur Verfügung:
1. **Live-Statusanzeige:** Erkennt automatisch die aktive Stufe (a, b oder c), die Installationsumgebung (`Docker Compose`, `Linux Bare-Metal`, `Windows Server IIS`) sowie den Schreibstatus der `.env` und visualisiert den aktuellen Härtungsgrad mit Farb-Badges.
2. **Interaktiver Skript-, `.env`- & Umgebungs-Generator:**
   - Auswahl der Zielstufe per Radio-Button:
     - `a) Nur DDL-User` (Single-User mit Vollzugriff)
     - `b) mit Runtime-User` (2-User Least-Privilege mit Append-Only Schutz für `audit_logs`)
     - `c) mit Runtime + Audit-User` (3-User Enterprise-Compliance mit isoliertem SIEM-User)
   - Auswahl der **Installationsumgebung** (`Docker Compose Integrierte DB`, `Docker Compose Externe DB`, `Linux Bare-Metal`, `Windows Server IIS`) inklusive automatischer Erkennung und passender Vorbelegung von **MySQL Host-Filter** (`%` im Docker-Netzwerk vs. `localhost` auf Bare-Metal/IIS) bzw. **Datenbank-Schema** (`public` / `dbo`).
   - 1-Klick-Erzeugung von SQL-Befehlen, kommentiertem `.env`-Konfigurationsblock sowie einem umschaltbaren **Schritt-für-Schritt-Leitfaden mit kopierbaren Befehlen** pro Umgebung (u. a. `docker compose exec -T db ...`, Hinweis auf `docker compose up -d --force-recreate app worker` statt `restart`, `AUTO_MIGRATE=true`, sowie `docker-compose.prod.yml`-Varianten).
3. **Live-Rechte-Diagnosetest:**
   - Ein Klick auf *„Härtungsstatus & Berechtigungen live prüfen“* validiert die aktive Datenbankverbindung live gegen die Least-Privilege-Kriterien:
     - Prüfung von `SELECT` und atomarem `INSERT` auf `audit_logs`.
     - Verifikation des Manipulationsschutzes (ob `UPDATE` auf `audit_logs` richtigerweise abgewiesen wird).
     - Verifikation der DDL-Restriktion (ob `CREATE TABLE` für den Runtime-User richtigerweise gesperrt ist).
     - Verbindungstest zu separaten Migrations- und Auditor-Accounts.

#### Generierung der SQL-Berechtigungsskripte via CLI (`bin/generate_db_grants.php`)
Administratoren können passende Berechtigungsskripte, `.env`-Snippets und umgebungsspezifische Schritte für ihr spezifisches RDBMS automatisiert generieren:

```bash
# Docker Compose (integrierte DB) – SQL in geschütztes Verzeichnis (0600) schreiben + .env & Schritte anzeigen:
php bin/generate_db_grants.php --driver=mysql --db=serviceanker --env=docker-local --output=./storage/locks/serviceanker_grants.sql

# Docker Compose (direkte Pipe in MySQL-Container):
php bin/generate_db_grants.php --driver=mysql --db=serviceanker --env=docker-local | docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -u root'

# PostgreSQL (mit --env-snippet und --instructions):
php bin/generate_db_grants.php --driver=pgsql --db=serviceanker --app-user=sa_app --migrator-user=sa_migrator --env=linux --env-snippet --instructions

# Microsoft SQL Server (Windows IIS):
php bin/generate_db_grants.php --driver=sqlsrv --db=serviceanker --app-user=sa_app --migrator-user=sa_migrator --env=windows --instructions
```

> [!TIP]
> **Automatisches Docker-Provisioning & Rückwärtskompatibilität:** Sind `DB_MIGRATION_USERNAME`/`DB_MIGRATION_PASSWORD` (sowie optional `DB_AUDIT_READONLY_USERNAME`/`DB_AUDIT_READONLY_PASSWORD`) bereits vor dem Start in `.env` hinterlegt, legen `./deploy.sh` und `deploy.ps1` diese Least-Privilege-Benutzer beim Einsatz der integrierten Docker-MySQL-Datenbank automatisch in zwei Durchläufen an (vor dem App-Start für Migrationen und anschließend zur Finalisierung der Tabellen-Grants inkl. Append-Only-Schutz auf `audit_logs`) und prüfen die Erreichbarkeit der Web-App. Bleiben die Migrations-Variablen in `.env` leer, führt `bin/migrate.php` Schema-Migrationen transparent wie bisher über `DB_USERNAME` aus. Es entsteht kein Migrationszwang für bestehende Entwicklungs- oder Single-User-Umgebungen.

---

## 15. Modulverwaltung & Startseiten-Widgets

Unter **Administration → Systemeinstellungen → Module** (`/admin/settings?tab=modules`) können Administratoren alle Kernmodule von ServiceAnker über das technische Vier-Augen-Prinzip aktivieren oder deaktivieren:
- **Modul „Self-Service-Aufträge & Anträge“ (`self_service_orders`):** Ermöglicht das vollständige Deaktivieren der schlanken Auftragsansicht (`/orders`) und der zugehörigen Sidebar-Gruppe. Wird das Modul deaktiviert, verbleiben bei abgeschaltetem Ticketing keine ungenutzten Menüpunkte in der Navigation und Zugriffe auf `/orders` werden mit HTTP 403 („Funktion nicht aktiviert“) abgewiesen.
- **Startseiten-Widget „Navigation & Schnellzugriff“ (`navigation_tiles`):** Unter **Administration → Systemeinstellungen → Startseite & Widgets** (`/admin/settings?tab=dashboard`) konfigurierbar. Zeigt dem Anwender alle ihm gemäß RBAC und aktiver Module zur Verfügung stehenden Menübereiche als übersichtliche Kacheln direkt auf der Startseite an.


## 16. Webhooks & Externe Monitoring-Alarme

### 16.1 Inbound Monitoring Tokens (Nagios, Zabbix, Prometheus)
Unter **Administration → Webhooks → Monitoring-Tokens** (`/admin/webhooks`):
* Erstelle dedizierte Tokens für externe Monitoring-Systeme mit fester Service-Center-Bindung sowie optionalen CMDB-Zuordnungsgrenzen (**automatisches CMDB-CI-Matching** ein-/ausschaltbar sowie optionale Einschränkung auf erlaubte CI-Typen, Standorte und CI-Nummernpräfixe).
* Externe Systeme senden Alerts per HTTP POST an `/api/v1/inbound/monitoring-alert` (`MonitoringAlertApiController`):
  ```bash
  curl -X POST https://itsm.ihre-domain.de/api/v1/inbound/monitoring-alert \
       -H "Authorization: Bearer <MONITORING_TOKEN>" \
       -H "Content-Type: application/json" \
       -d '{"service": "Webserver-01", "state": "CRITICAL", "message": "High Memory Usage"}'
  ```
* Das System erzeugt daraus automatisch einen Incident im zuständigen Service-Center und verknüpft ein per Hostname/IP gefundenes CI nur dann, wenn der Token-Scope dies zulässt.

### 16.2 Outbound Webhooks, Retry-Queue & SSRF-Schutz
* Unter `/admin/webhooks` registrierst und bearbeitest du ausgehende Webhooks (über die Schaltfläche **„Bearbeiten“** im geteilten Erstellungs-/Bearbeitungsdialog) für Events (z. B. `ticket.created`, `ticket.reclassified`, `change.approved`). Ein leer belassenes Secret-Feld behält dabei den bestehenden HMAC-Schlüssel bei.
* **SSRF-Schutz, Proxy- & Sitzungshärtung:** Das System blockiert ausgehende Ziel-URLs auf private IP-Netze (`127.0.0.0/8`, `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`), Redirects, eingebettete URL-Zugangsdaten sowie Cloud-Metadaten-Endpunkte (`169.254.169.254`). Für interne On-Premise-Endpunkte können gezielte IPs, CIDR-Subnetze oder Hostnamen über `PRIVATE_NETWORK_ALLOWLIST` (bzw. `ALLOW_PRIVATE_NETWORK_URLS=true`) in der `.env` freigeschaltet werden; Reverse-Proxy-Header (`X-Forwarded-Proto` und `X-Forwarded-For`) werden ausschließlich für `TRUSTED_PROXIES` akzeptiert, zulässige `Host`-Header werden systemweit über `TRUSTED_HOSTS` validiert (im Produktivbetrieb bei leerem Wert automatisch auf den Host aus `APP_URL` begrenzt), und serverseitige Sitzungsfristen werden über `SESSION_IDLE_TIMEOUT` (Standard: 3600 s) sowie `SESSION_ABSOLUTE_TIMEOUT` (Standard: 43200 s) gesteuert. API-Schlüssel für Discovery- und Monitoring-Endpunkte werden aus Sicherheitsgründen ausschließlich über HTTP-Header (`Authorization: Bearer` oder `X-API-Key`) angenommen. Externe Cloud-Sprachmodelle sind für vertrauliche Service-Center standardmäßig gesperrt (nur lokaler On-Premise-Betrieb mit Ollama zulässig).
* **Retry-Queue:** Schlägt ein Webhook-Aufruf fehl, wird er mit Exponential Backoff bis zu 5-mal wiederholt (`cron_webhook_queue.php`).

---

## 17. System-Health, Diagnose & Troubleshooting

### 17.1 System-Health Diagnose (/admin/settings?tab=system)
Liefert Administratoren eine Echtzeit-Übersicht des Gesamtsystems:
* **Datenbank:** Verbindungstest, Roundtrip-Latenz und offene Verbindungen.
* **Dateisystem, Code-Schutz & Protokoll-Volumen:** Schreibberechtigungen für alle 12 Laufzeitverzeichnisse unter `storage/` (`storage/`, `appearance`, `attachments`, `cache/rate_limits`, `exports`, `imports`, `install`, `locks`, `logs`, `procurement_attachments`, `ssl`, `uploads` inkl. On-Demand-Erkennung), eigenständige Read-Only-Härtungsprüfung für Anwendungs-Code und Konfiguration (`.`, `public/`, `public/index.php`, `.htaccess`/`web.config`, `app/`, `views/`, `cli/`, `bin/`, `database/`, `lang/`, `.env`) mit umgebungs- und demo-bewussten Härtungsschritten sowie automatische Überwachung der Logdatei-Größen unter `storage/logs/` inkl. konkreter Handlungsschritte bei ungewöhnlichem Log-Wachstum.
* **Warteschlangen:** Füllstand von `mail_queue`, `webhook_queue` und `provisioning_queue`.
* **Migrations-Status:** Anzeige ausstehender Datenbankmigrationen.

### 17.2 Hintergrund-Worker & Lockfile-Management
Die Hintergrundverarbeitung läuft über CLI-Skripte mit zentral verwalteten exklusiven Prozess-Sperren unter `storage/locks/*.lock` (standardmäßig über OS-Kernel-`flock`).

Diagnose-Befehle im laufenden Docker-Container:
```bash
# Status der Container prüfen
docker compose ps

# Worker-Logs in Echtzeit einsehen
docker compose logs -f worker

# Web-App Logs einsehen
docker compose logs -f app

# Manueller Test eines CLI-Workers
docker compose exec app php cli/cron_sla_check.php
docker compose exec app php cli/cron_mail_ingest.php

# Lock-Verzeichnis, Schreibrechte & Hygiene prüfen (auch im Wartungsmodus ausführbar)
docker compose exec app php bin/worker.php locks:check --prune

# Log-Rotation manuell auslösen (ohne Container-Neustart, copytruncate + Gzip)
docker compose exec app php bin/worker.php logs:rotate --force
```

**Automatische Log-Rotation & Überlaufschutz:**
* Der Hintergrund-Worker prüft `storage/logs/*.log` (u. a. `php_error.log`, `worker.log`, `cron.log`) datenbankunabhängig in jedem Zyklus (`cron_log_rotation.php`), rotiert Dateien ab `LOG_MAX_SIZE_MB` (Standard: `20` MiB) im laufenden Betrieb per `copytruncate` in bis zu `LOG_MAX_FILES` (Standard: `5`) Gzip-komprimierte Generationen (`LOG_COMPRESS=true`) und bereinigt ungesperrte veraltete Einmal-Locks (`osv_ci_sync_*.lock`) sowie abgelöste Alt-Locks. Ältere Installationsbericht-Archive (`install_report_*.{md,json}`) werden gemäß `LOG_INSTALL_REPORT_RETENTION` (Standard: `10`) bereinigt.
* Im Docker-Betrieb sind zusätzlich die Container-Logs (`stdout`/`stderr`) aller Dienste über `DOCKER_LOG_MAX_SIZE` (Standard: `10m`) und `DOCKER_LOG_MAX_FILE` (Standard: `5`) begrenzt; für Linux Bare-Metal enthält die generierte `serviceanker-logrotate.conf` sowohl `maxsize 25M` als auch `copytruncate`.

**Verhalten nach unsauberem Neustart & Cluster-/NFS-Betrieb:**
* **Automatische Freigabe bei Absturz/Neustart:** Auf lokalen Dateisystemen (Docker, Linux Bare-Metal, Windows Server NTFS) werden aktive `flock`-Sperren beim Beenden oder Absturz eines Prozesses bzw. Neustart sofort vom Betriebssystem-Kernel freigegeben. Das Vorhandensein einer `.lock`-Datei auf der Platte blockiert keinen Folgelauf – **lösche `.lock`-Dateien daher niemals manuell im laufenden Betrieb** (ein `rm` würde den Überlappungsschutz zwischen altem und neuem Inode aushebeln).
* **Rechtefehler diagnostizieren:** Meldet ein Worker einen Lock-Fehler (`STDERR` / Exit-Code `1`) oder zeigt die Wartungsmodus-Ruheprüfung ein rotes Badge *„Lock-Fehler“*, liegt in der Regel ein Eigentümer- oder Rechtekonflikt vor (z. B. nach einem manuellen Aufruf als `root` statt `www-data`). Prüfe den Zustand mit:
  ```bash
  docker compose exec app php bin/worker.php locks:check --prune --strict
  ```
* **Netzlaufwerke (NFS/SMB), Shared-Webhosting-Cluster & Multi-Node:** Wenn `storage/` über ein Netzwerkdateisystem geteilt wird oder mehrere Knoten parallel auf dieselbe Datenbank zugreifen, setze in `.env` explizit `LOCK_BACKEND=db`. Dadurch nutzt ServiceAnker verbindungsgebundene Datenbank-Advisory-Locks (MySQL/MariaDB, PostgreSQL, MS SQL Server), die bei einem Knotenabsturz sofort mit dem Abbau der DB-Verbindung freigegeben werden und keine verwaisten NFS-Locks erzeugen.

### 17.3 Audit-Trail & Revisions-Inspektion
Unter **Revisor-Prüfcockpit** (`/revisor`) sowie **Änderungsprotokoll / Audit-Log** (`/audit`, `AuditLogController`):
* Lückenlose, chronologische Dokumentation aller Aktionen mit realen Prüfcockpit-Kennzahlen, Paginierung und formatierten JSON-Diffs.
* Filterbar nach Volltext, Akteur, Aktionstyp, Entität, Objekt-ID (inkl. direktem Drilldown-Link ins jeweilige Objekt) und Datumszeitraum.
* Gefilterter CSV-Nachweis-Export (`/revisor/export` bzw. `/audit/export`) steht unabhängig vom Reporting-Modul bereit (inkl. CSV-Formula-Injection-Schutz und `audit.view_ip`-Prüfung). Der Zugriff auf das globale Änderungsprotokoll und dessen Export erfordert neben `audit.view` eine globale Prüfberechtigung (Systemadministrator, Revisor oder `service_center.view_all`), sodass vertrauliche Service-Center geschützt bleiben.
* Revisionsprüfer (Rolle `revisor`) haben unbeschränkten Lesezugriff (inkl. objektbezogenem Audit-Trail in Ticket-Details), können Daten jedoch weder verändern noch löschen.

### 17.4 Notfall-Routinen, Backup & Restore
* **Datenbank-Backup erstellen (ohne Klartext-Passwort in Prozess-/Shell-Argumenten):**
  ```bash
  docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysqldump --single-transaction -u "$MYSQL_USER" "$MYSQL_DATABASE"' > backup_$(date +%Y%m%d).sql
  ```
* **Dateianhänge sichern:**
  Sichere das Verzeichnis `storage/attachments/` sowie deine geschützte Konfigurationsdatei `.env` (Rechte `0600`).
* **Wiederherstellung (Restore):**
  ```bash
  docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysql -u "$MYSQL_USER" "$MYSQL_DATABASE"' < backup_20261025.sql
  ```

### 17.5 Rechtliche Footer-Links & öffentlicher Demo-Modus
Für öffentlich erreichbare Instanzen im DACH-Raum lassen sich in `.env` ergänzend zum AGPL-3.0-Quellcode-Link (`APP_SOURCE_URL`) optionale Footer-Links konfigurieren:
* `APP_HOMEPAGE_URL` – Link zur Projekt- oder Dokumentationsseite (Standard: `https://serviceanker.org`, leer lassen zum Ausblenden)
* `APP_IMPRINT_URL` – Link zum Impressum (im App- und Login-Footer)
* `APP_PRIVACY_URL` – Link zur Datenschutzerklärung (im App- und Login-Footer)

Für dedizierte Evaluierungs- oder öffentliche Demo-Instanzen steht zudem ein opt-in **Demo-Modus** (`APP_DEMO_MODE=true`) zur Verfügung (im regulären Produktivbetrieb strikt auf `false` belassen):
* **1-Klick-Anmeldung & Rollenwechsel:** Besucher können auf der Login-Seite direkt eine der 6 Standardrollen (Melder, Bearbeiter, Teamleitung, Genehmiger, IT-Revisor, Administrator) wählen und über den Demo-Banner im Betrieb jederzeit die Rolle wechseln.
* **Eingebaute Schutzsperren:** Sämtliche Schnittstellen-, Webhook-, Verzeichnisdienst- (LDAP/SSO/SCIM), E-Mail-Postfach-, externe CMDB-, Discovery-/Monitoring-API-, KI-/LLM- und SSL-Konfigurationen stehen im Demo-Modus ausschließlich als Leseansicht zur Verfügung (alle Schreib-, Test- und Sync-Aktionen sowie ausgehende Netzwerkverbindungen sind blockiert). Ebenso sind Markenidentität & White-Labeling (Defacing-Schutz), Standard-Benutzerkonten, Standard-/Systemrollen, das IP-Einsichtsrecht (`audit.view_ip`), der Wartungsmodus sowie die Live-Datenbank-Migration geschützt.
* **Automatisierter Reset:** Über `php cli/reset_demo.php` (Cronjob/SSH) oder – bei Shared Webhosting ohne Hintergrundworker – über den optionalen, per `DEMO_RESET_TOKEN` (mind. 32 Zeichen) geschützten Endpunkt `POST /api/demo/reset` (unterstützt `Authorization: Bearer` sowie `X-Demo-Reset-Token` und nutzt automatisch die konfigurierten Migrations-Zugangsdaten `DB_MIGRATION_USERNAME`) lässt sich die Demo-Instanz regelmäßig (z. B. täglich nachts) komplett zurücksetzen. Ein exklusiver Datei-Lock verhindert parallele Reset-Läufe (HTTP 409), ein temporäres Wartungs-Flag schützt aktive Besucher während der Neuinitialisierung vor Fehlermeldungen, und neben allen Datenbanktabellen werden auch hochgeladene Anhänge (`storage/attachments/`, `storage/uploads/`, `storage/procurement_attachments/`) sowie benutzerdefinierte Farbschemata (`storage/appearance.json`, `storage/appearance/custom-scheme.css`) sauber auf den Auslieferungszustand zurückgesetzt.
