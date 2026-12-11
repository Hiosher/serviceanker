# Changelog

Alle wesentlichen Änderungen an **ServiceAnker** werden in dieser Datei dokumentiert.

Das Format orientiert sich an [Keep a Changelog](https://keepachangelog.com/de/1.1.0/), und dieses Projekt folgt [Semantic Versioning](https://semver.org/lang/de/).

---

## [Unreleased]

### Hinzugefügt & Vereinheitlicht
- **Zentrale Projektversion (`VERSION`, `AppVersion`) & einheitliche Dokumentations-Kopfbereiche:** Einführung der zentralen SemVer-Datei [`VERSION`](VERSION) als Single Source of Truth (`App\Core\AppVersion`) mit Anzeige im angemeldeten App-Footer (`ServiceAnker v1.1.0`) und im Systemdiagnose-Banner (`/admin/settings`, `SystemHealthService`) bei bewusst gehärtetem, versionsfreiem Login-/Gast-Footer. Alle 86 verwalteten DE- und EN-Handbücher, Referenzen und Richtlinien tragen nun ein einheitliches 4-Zeilen-Metadaten-Schema (`Version`, `Zielgruppe`/`Target Audience`, `Gültigkeitsbereich`/`Scope`, `Verwandte Dokumente`/`Related Documents`) ohne Editions-Zusatz, automatisierbar über `php bin/sync_doc_version.php` und abgesichert durch CI-Prüfung #14 (`DocumentationHeaderValidator`, `bin/verify_docs.php`, `DocumentationIntegrityTest` und `AppVersionAndDocHeaderTest`).

### Behoben
- **Platzhalter-Auflösung in Textbausteinen & 1-Klick-Aktions-Makros (#9):** Standard-Textbausteine und das Standard-Makro in `DatabaseSeeder` nutzen nun die kanonische Punkt-Syntax (`{{requester.name}}`, `{{ticket.number}}`, `{{agent.name}}`) statt Unterstrich-Platzhaltern. `CannedResponseService::interpolate()` unterstützt abwärtskompatible Aliase (Unterstrich-Varianten sowie `{{service_center.name}}` → `{{ticket.service_center}}`), belässt Ticket-/Melder-Platzhalter ohne Ticket-Kontext (`$ticket === null`) unberührt statt sie leer zu ersetzen, nutzt Repository-Fallbacks bei fehlenden/leeren Feldern und lokalisiert die Platzhalter-Beschreibungen (DE/EN). `TicketRepository` schützt `CONCAT(...)` per `COALESCE` vor `NULL`-Werten, das Makro-Modal (`views/admin/macros/index.php`, `admin_catalog_macros.js`) erhält die klickbare Platzhalter-Einfügehilfe, und `MacroApiController` sowie Admin-Controller lösen `base_role` konsistent für benutzerdefinierte Rollen auf.

---

## [1.1.0] – 2026-12-10

### Hinzugefügt
- **Vollständige Internationalisierung & Mehrsprachigkeit (DE / EN):** Zero-Dependency-i18n-Engine (`LocaleRegistry`, `LocaleContext`, `Translator` mit ICU-Pluralisierung via `ext-intl`, `LocaleFormatter`, `LocaleMiddleware`, `LocaleController` inkl. `/i18n/{locale}.js`), 23 Sprach-Domains unter `lang/{de,en}/`, Lokalisierung aller 94 Enums, aller 17 System-E-Mail-Vorlagen, PDF-/CSV-Exporte, KI-Prompts (`{{language}}`) sowie des Sprachumschalters für angemeldete Benutzer und Gäste.
- **Mehrsprachige In-App-Dokumentation & zweisprachiges Projektportal:** 41 vollständig ins Englische übersetzte Kerndokumente unter `docs/en/` (Benutzer-, Admin-, Rollen- und Modulhandbücher sowie Technik-, Härtungs- und Berechtigungsreferenz), `DocumentationLocaleService` mit `realpath()`-Containment, `README.en.md` sowie zweisprachiger MkDocs-Dual-Build (`/` & `/en/`).
- **Öffentlicher Demo-Modus & Projektportal:** Fail-Closed 1-Klick-Rollen-Login, Demo-Rollenwechsel mit Schutzsperren (Outbound, Standardkonten, Systemrollen, `audit.view_ip`), automatisierter Multi-DBMS-Demo-Reset (`cli/reset_demo.php`, `POST /api/demo/reset` mit `flock`-Lock und temporärem Wartungs-Flag) sowie konfigurierbare rechtliche Footer-Links.

### Behoben & Gehärtet
- **Schreibschutz-kompatibles Corporate-Design-Stylesheet (#5):** Das generierte Stylesheet `custom-scheme.css` wird nicht mehr in das schreibgeschützte `public/assets/css/`-Verzeichnis geschrieben, sondern atomar im beschreibbaren Laufzeitverzeichnis `storage/appearance/custom-scheme.css` abgelegt und über `AppearanceController` (`GET /appearance/custom-scheme.css` inkl. Legacy-Alias `GET /assets/css/custom-scheme.css`, `Response::css()`, Wartungsmodus-Ausnahme und automatischer Fallback-Generierung) ausgeliefert. `public/assets/css/custom-scheme.css` wurde entfernt; `Dockerfile`, `.gitignore`, `BareMetalSetupService`, `SystemHealthService` und `DemoModeService` wurden entsprechend aktualisiert.
- **Lokalisierte RBAC-Berechtigungsbeschreibungen (#6):** Alle 136 granularen RBAC-Berechtigungsbeschreibungen sind nun vollständig und paritätisch in `lang/de/roles_permissions.php` und `lang/en/roles_permissions.php` hinterlegt und werden über `Permission::localizedDescription()` / `Permission::translateDescription()` (mit DB-Fallback für Custom-Berechtigungen) konsistent unter `/admin/roles/{id}/permissions`, `/admin/roles/dual-control` und `/admin/roles` angezeigt.
- **CMDB-Navigation & RBAC-Zugriffsschutz für `requester` (#7):** `NavigationService` filtert alle CMDB-Navigationspunkte (`Inventar`, `Baselines`, `Drift-Cockpit`, `Health & Policies`, Vorlagen, externe CMDB) strikt nach den zugehörigen RBAC-Berechtigungen und blendet die CMDB-Gruppe aus, wenn keine Einträge sichtbar sind. `GET /cmdb` ist nun per `can:cmdb.view,cmdb.manage` (inkl. Defense-in-Depth-Prüfung in `CmdbController::index()`) abgesichert, `GET /cmdb/drifts` erlaubt `cmdb.drift_view,cmdb.drift_manage`, und CMDB-Toolbar-Buttons in `views/cmdb/index.php`, `views/cmdb/show.php` sowie `views/irm/my_access.php` respektieren dieselben Berechtigungen.
- **Portabler MySQL/MariaDB-Migrations-Executor & Härtung:** Lexikalisches Statement-Splitting (`Database::splitMysqlStatements()` / `executeMigrationSql()` mit temporärem `COM_QUERY`-Protokoll trotz `ATTR_EMULATE_PREPARES=false`), zusätzliches Output-Escaping auf `$_SERVER`-Werten sowie verbesserter Dark-Mode-Linkkontrast auf dem Dokumentationsportal.

---

## [1.0.0] – 2026-12-05

Erstes öffentliches Open-Source-Release von **ServiceAnker** unter der **GNU Affero General Public License v3.0 or later (`AGPL-3.0-or-later`)**.

### Hinzugefügt – Open-Source-Veröffentlichung & Governance
- **Lizenzierung & Compliance:** [`LICENSE`](LICENSE) (`AGPL-3.0-or-later`), [`THIRD_PARTY_NOTICES.md`](THIRD_PARTY_NOTICES.md) (Lucide/Feather SVG-Attribution & Hinweise zu optionalen Komponenten) sowie konfigurierbarer AGPL-§13-Quellcode-Link (`APP_SOURCE_URL`) im Anwendungs- und Login-Footer.
- **FOSS-sauberer Container-Build:** Proprietärer Microsoft-SQL-Server-Treiber (`msodbcsql18` / `sqlsrv` / `pdo_sqlsrv`) im [`Dockerfile`](Dockerfile) auf explizites Opt-in (`INSTALL_MSSQL=true` & `ACCEPT_MSSQL_EULA=Y`) umgestellt; Standard-Build unterstützt MySQL/MariaDB, PostgreSQL und SQLite vollständig ohne proprietäre Komponenten.
- **Community & Sicherheit:** [`CONTRIBUTING.md`](CONTRIBUTING.md) (inkl. DCO `Signed-off-by` und `verify_docs.php`-Workflow), [`CODE_OF_CONDUCT.md`](CODE_OF_CONDUCT.md), GitHub Issue-/PR-Templates, automatischer DCO-Workflow (`.github/workflows/dco-check.yml`) sowie Umstellung von [`SECURITY.md`](SECURITY.md) auf GitHub Private Vulnerability Reporting.

### Kernumfang von ServiceAnker 1.0.0
- **Zero-Dependency-Architektur:** Reines PHP 8.2+ (Docker-Standard PHP 8.4) mit `declare(strict_types=1)`, typisierten `readonly`-DTOs, PHP-Enums, strikter MVC-/Service-/Repository-Trennung, Vanilla ES6-JS, CSS Custom Properties und Offline-SVG-Icons (keine externen CDNs oder Frameworks).
- **Multi-DBMS-Portabilität:** Einheitliche Unterstützung von MySQL 8.4 / MariaDB, PostgreSQL 14+ und Microsoft SQL Server (plus SQLite für Tests) inkl. Live-Migrationsassistent und Least-Privilege-Datenbankrollen.
- **Sicherheit, Identität & Revisionssicherheit:** Feingranulares RBAC (7 Standardrollen inkl. Read-Only-Revisor), Append-Only Audit-Trail (`TIMESTAMP(3)`), 4-Augen-Prinzip mit Selbstfreigabesperre, LDAP/Active Directory, OIDC-SSO, TOTP-MFA, SCIM 2.0, AES-256-GCM Secrets-at-Rest, SSRF-Schutz (`UrlSafetyValidator`), strikte CSP (`script-src 'self'`) und DSGVO-Pseudonymisierung.
- **ITSM, ESM & Service Desk:** Störungen (Incidents), Serviceanfragen, dynamischer Service-Katalog, Self-Service-Aufträge, konfigurierbare Netto-SLA-Profile (Geschäftszeiten & Feiertage), Eskalationen, Textbausteine/Makros, Echtzeit-Kollisionsschutz, mehrstufige Freigaben (CAB), Problem Management (RCA & KEDB), Major Incident War-Room sowie Service-Center-Mandantentrennung inkl. Vertraulichkeitssperren.
- **CMDB, SACM & Verträge:** Dynamische CI-Typen, Topologie-Visualisierung, QR-/Barcode-Etiketten, Discovery-API, SACM-Drift-Audits, bidirektionaler i-doit-Connector, IT-Vertragsmanagement (90/60/30-Tage-Fristen), Software Asset Management (SAM) und DIN-66399-Ausmusterungsnachweise.
- **Identity & Rights Management (IRM):** Organigramm, Stellenprofile, Soll-/Ist-Abgleich (Delta-Analyse & Wildwuchs-Erkennung), Berechtigungs-Lifecycle und Rezertifizierung.
- **Anwendungsbeschaffung & Governance:** Flexibler DAG-Blueprint-Designer, parallele/bedingte Fachprüf-Gates (ISB, DSB, Personalrat, IT), QS-Testprotokolle, herstellerseitige E-Mail-Kommunikation, 1-Klick Go-Live Transition und Zero-Dependency Native PDF-Dossier (ISO 32000-1) mit SHA-256-Integritätssiegel.
- **Kommunikation, Wissen & On-Premise KI:** Multi-Postfach-IMAP/MS-Graph-Ingest, asynchrone SMTP-Queue, Webhooks, Statusseite, Wissensdatenbank mit Ticket-Deflection, CSAT-Umfragen und optionale On-Premise-LLM-Assistenz (Ollama-First, Human-in-the-Loop).
- **Betrieb & Dokumentation:** Zero-Touch Docker-Deployment (`deploy.sh`, `deploy.ps1`, `deploy.bat`), Bare-Metal-Installationsassistent (`cli/setup_baremetal.php`), modulare Feature-Toggles, komplettes Admin-/Benutzer-/Technik-Handbuch-Ökosystem und automatisierte Documentation-as-Code-Prüfung (`php bin/verify_docs.php`).
