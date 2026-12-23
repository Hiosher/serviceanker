# ServiceAnker – Vollständige Technische Dokumentation

> **Version:** 1.3.0  
> **Zielgruppe:** Softwareentwickler, Systemarchitekten, DevOps-Ingenieure & Systemadministratoren  
> **Gültigkeitsbereich:** Gesamtsystem (Architektur, Web-App, API, Services, CLI-Worker, Datenbanken & Container-Infrastruktur)  
> **Verwandte Dokumente:** [Administrator-Handbuch](ADMIN_MANUAL.md) · [Berechtigungs- & Rollenreferenz](PERMISSIONS.md) · [Sicherheits- & Härtungsleitfaden](hardening.md) · [Architektur- & Projektregeln](architecture_decisions.md) · [Produkt-Roadmap](roadmap.md)

---

## Inhaltsverzeichnis

1. [Systemübersicht & Architekturvision](#1-systemübersicht--architekturvision)
2. [Technologie-Stack & Systemvoraussetzungen](#2-technologie-stack--systemvoraussetzungen)
3. [Architekturmuster & Code-Konventionen](#3-architekturmuster--code-konventionen)
4. [Core-Framework & Request-Lifecycle](#4-core-framework--request-lifecycle)
5. [Datenbankschicht & Multi-DB-Unterstützung](#5-datenbankschicht--multi-db-unterstützung)
6. [Domänenmodell & ITIL-Fachmodule](#6-domänenmodell--itil-fachmodule)
   - 6.1 [Ticketing-Kern & State Machine](#61-ticketing-kern--state-machine)
   - 6.2 [Netto-SLA & Feiertagskalender](#62-netto-sla--feiertagskalender)
   - 6.3 [Enterprise Change Management (ECM), Approval-Workflows & Stellvertreter](#63-enterprise-change-management-ecm-approval-workflows--stellvertreter)
   - 6.4 [CMDB / Asset-Tracking & Auto-Discovery](#64-cmdb--asset-tracking--auto-discovery)
   - 6.5 [Identity & Rights Management (IRM)](#65-identity--rights-management-irm)
   - 6.6 [Enterprise Service Management (ESM) & Service Center](#66-enterprise-service-management-esm--service-center)
   - 6.7 [Knowledge Base, Smart Search & LLM-Deflection](#67-knowledge-base-smart-search--llm-deflection)
   - 6.8 [Customer Satisfaction (CSAT)](#68-customer-satisfaction-csat)
   - 6.9 [Statusseite & Wartungsmodus](#69-statusseite--wartungsmodus)
   - 6.10 [Konfigurierbares Import-/Export-Modul](#610-konfigurierbares-import-export-modul)
   - 6.11 [Problem Management & Ursachenanalyse (RCA)](#611-problem-management--ursachenanalyse-rca-f-031)
   - 6.12 [Major Incident Management (MIM) & Live-War-Room](#612-major-incident-management-mim--live-war-room-f-033)
   - 6.13 [Textbausteine (Canned Responses) & 1-Klick-Aktions-Makros](#613-textbausteine-canned-responses--1-klick-aktions-makros-f-032)
   - 6.14 [IT-Vertragsmanagement & Software-Lizenz-Compliance (SAM)](#614-it-vertragsmanagement--software-lizenz-compliance-sam-f-035)
   - 6.15 [Anwendungsbeschaffung & Software-Onboarding](#615-anwendungsbeschaffung--software-onboarding-f-046-f-047-f-048-f-049-f-050-f-052-f-053-f-055-f-063)
7. [Schnittstellen & Externe Integrationen](#7-schnittstellen--externe-integrationen)
   - 7.1 [E-Mail-Integration (IMAP, SMTP-Queue, MS Graph API)](#71-e-mail-integration-imap-smtp-queue-ms-graph-api)
   - 7.2 [LDAP / Active Directory Integration](#72-ldap--active-directory-integration)
   - 7.3 [REST- & Asynchrone Fetch-APIs](#73-rest---asynchrone-fetch-apis)
   - 7.4 [Webhooks & Monitoring Ingest](#74-webhooks--monitoring-ingest)
8. [Hintergrund-Worker & Scheduling](#8-hintergrund-worker--scheduling)
9. [Sicherheits-, Compliance- & Revisions-Architektur](#9-sicherheits--compliance---revisions-architektur)
10. [Konfigurationsreferenz (.env) & Service-Katalog](#10-konfigurationsreferenz-env)
    - 10.1 [Vollständiger Service- & Komponenten-Katalog](#101-vollständiger-service---komponenten-katalog)
11. [Betrieb, Deployment & Monitoring](#11-betrieb-deployment--monitoring)
12. [Entwickler-Leitfaden, Test-Suite & Documentation-as-Code](#12-entwickler-leitfaden-test-suite--documentation-as-code)

---

## 1. Systemübersicht & Architekturvision

**ServiceAnker** ist ein hochsicheres, mandantenfähiges Enterprise-ITSM- und CMDB-System nach ITIL-v4-Standard. Das System wurde nach dem **Zero-Dependency-Prinzip** für den Backend-Kern entwickelt: Es verzichtet im Anwendungskern bewusst auf schwergewichtige Drittanbieter-Frameworks, um maximale Performance, vollständige Unabhängigkeit von externen Release-Zyklen und kompromisslose Audit-Sicherheit (BSI IT-Grundschutz, DSGVO) zu gewährleisten.

### Kernprinzipien
* **Zero-Dependency Core:** Eigener, leichtgewichtiger PSR-4-Autoloader, Dependency Injection Container, Router und CSRF/Session-Engine.
* **Strict Type Safety:** Konsequente Nutzung von `declare(strict_types=1);`, typisierten Data Transfer Objects (`readonly class`) und PHP 8.2+ Backed Enums für alle festen Domänenzustände.
* **Strikte Schichtentrennung:** Klare Abgrenzung zwischen Controllern (HTTP-Handling), Services (Fachlogik & Transaktionsgrenzen), Repositories (Persistenz via PDO) und Models (reine Domänenentitäten ohne SQL).
* **Multi-Datenbank-Fähigkeit:** Gleichberechtigte Unterstützung von MySQL 8.4 LTS, PostgreSQL 14+ und Microsoft SQL Server (sqlsrv).
* **Revisionssicherheit (Append-Only):** Vollständiges Audit-Logging aller zustandsverändernden Aktionen in derselben Datenbanktransaktion.

### High-Level Architekturdiagramm

```mermaid
graph TD
    Client["Browser / REST-API Client / Monitoring Webhook"] -->|HTTP / HTTPS| WebServer["Webserver / Entrypoint (public/index.php)"]
    
    subgraph "Core Pipeline & Middleware"
        WebServer --> HttpsMw["HttpsEnforcementMiddleware"]
        HttpsMw --> MaintMw["MaintenanceModeMiddleware"]
        MaintMw --> CsrfMw["CsrfMiddleware"]
        CsrfMw --> RevisorMw["RevisorReadOnlyMiddleware"]
        RevisorMw --> Router["App\\Core\\Router"]
    end
    
    subgraph "Controller Layer"
        Router --> WebCtrl["Web Controllers (HTML Views)"]
        Router --> ApiCtrl["API Controllers (JSON Envelopes)"]
    end
    
    subgraph "Service Layer (Domain Logic & Transactions)"
        WebCtrl --> DTOs["Typisierte DTOs"]
        ApiCtrl --> DTOs
        DTOs --> Services["App\\Services\\* (Ticket, Change, CMDB, IRM, SLA, ...)"]
        Services --> EventDisp["App\\Core\\EventDispatcher"]
    end
    
    subgraph "Persistence Layer"
        Services --> Repos["App\\Repositories\\*"]
        Repos --> QueryNorm["App\\Core\\QueryNormalizer"]
        QueryNorm --> PDO["PDO (MySQL 8.4 / PostgreSQL / SQL Server)"]
    end
    
    subgraph "Background & CLI Processing"
        Cron["Cron / Supervisor (bin/worker.php)"] --> CliScripts["cli/cron_* (Flock, Drain-Guard)"]
        CliScripts --> Services
        Services --> MailQueue["mail_queue (Asynchroner Versand)"]
        Services --> WebhookQueue["webhook_queue (Outbound Events)"]
    end
```

---

## 2. Technologie-Stack & Systemvoraussetzungen

### Backend & Laufzeitumgebung
* **PHP:** Version 8.2 oder höher (Produktivstandard im Container: **PHP 8.4 CLI & FPM/Apache**).
* **Erforderliche PHP-Erweiterungen:**
  * `pdo`, `pdo_mysql` (Standard)
  * `pdo_pgsql` (bei PostgreSQL-Betrieb)
  * `pdo_sqlsrv` (bei MS SQL Server-Betrieb)
  * `openssl` (AES-256-GCM Kryptografie, Zertifikatsvalidierung)
  * `fileinfo` (MIME-Type Magic-Byte Validierung von Uploads)
  * `json` (Strukturierte Daten, Envelope-Serialisierung)
  * `ldap` (Active Directory / OpenLDAP Anbindung)
  * `curl` (MS Graph API, Outbound Webhooks, LLM-Integration)
  * `mbstring`, `iconv` (Multibyte-Stringverarbeitung)

### Unterstützte Datenbanken
* **MySQL 8.4 LTS** / MySQL 8.0+ (Standard im mitgelieferten Docker Compose)
* **PostgreSQL 14+** (Dialektunterstützung über `QueryNormalizer`)
* **Microsoft SQL Server 2019+** (Azure SQL / On-Premise)

### Frontend
* **Standard:** Semantisches HTML5, native CSS Custom Properties (`--bg-surface`, `--primary`, etc.) inklusive abgestuftem **Slate-Dark-Mode (F-061)** (`html[data-theme="dark"]` sowie automatischer System-Erkennung via `@media (prefers-color-scheme: dark)` und flackerfreiem Server-Rendering über das Cookie `serviceanker_theme`).
* **JavaScript:** Modulares Vanilla JS (ES6+ Module unter `public/assets/js/modules/`: statische Kernmodule `api.js`, `forms.js`, `searchable_select.js`, `sidebar.js`, `topbar.js`, `user_menu.js`, `theme.js`, `modal.js` sowie dynamisch nachgeladene Fach- und Administrationsmodule `portal_profile.js`, `smart_search.js`, `deflection.js`, `catalog.js`, `collision.js`, `ticket_actions.js`, `tickets.js` inkl. `public/assets/js/ticket-ai-assistant.js`, `major_incidents.js`, `ldap.js`, `docs.js`, `procurement.js`, `procurement_blueprint_designer.js`, `cmdb_assets.js`, `irm.js`, `admin_users_rbac.js`, `admin_service_routing.js`, `admin_templates.js`, `admin_catalog_macros.js`, `admin_mail.js`, `admin_integrations.js` und `admin_settings.js`; zentraler Einstiegspunkt `public/assets/js/app.js` mit bedarfsgesteuertem dynamischem `import()` anhand von DOM-Markern), Fetch API, keine externen CDN-Abhängigkeiten (100% DSGVO-konform und offline-fähig).
* **Deklarative UI-Aktionen & Dialogsystem (F-041, F-066):** Zentrales Modalsystem (`modal.js`) für barrierefreie Bestätigungen (`confirm`, `alert`, `prompt`), nicht-blockierende Toast-Meldungen (`toast.success/error/warning`) sowie hybride HTTP-Fehler-Modals (`initServerErrorModal` in Kombination mit `Session::flashErrorModal()`, `Response::abort()` und `views/errors/http_error.php` bei Direktaufrufen/HTTP 500) sowie globale deklarative Event-Delegation (`forms.js`) für `data-confirm`, `data-modal-open`, `data-modal-close`, `data-dismiss-alert`, `data-toggle-target`, `data-hide-target`, `data-scroll-to`, `data-stop-propagation`, `data-submit-on-change`, `data-copy-text`, `data-copy-target`, `data-print-page`, `data-reload-page` und `data-history-back` ohne Inline-JavaScript inklusive zentraler Same-Origin-URL-Validierung (`buildSafeInternalUrl()`) gegen DOM-XSS und Open-Redirects.
* **View-Rendering & Layout-Anreicherung:** `App\Core\View::render()` bereitet übergreifende Layout-Daten (`navigationGroups`, `navigationTiles`, `quickLinks`, `currentPath`) zentral vor, und Fach-Controller (z. B. `TicketController::show()` mit `$decidableApprovalIds`) übergeben fertig berechnete Entscheidungsflags statt Service-Instanzen, sodass Templates unter `views/` frei von Service-/Container-Aufrufen bleiben.
* **Icons:** Inline-SVG-Rendering über `App\Core\IconHelper`.

### Container & Infrastruktur
* **Docker Engine:** 24+ mit Docker Compose v2.
* **Hardware-Bedarf:** Mind. 2 GB RAM (4 GB empfohlen), 2 Cores, 2 GB Disk-Speicher für Container-Images & Volumes.
* **Standard-Ports:**
  * `8080`: Web-Applikation
  * `3306`: MySQL-Datenbank
  * `8025`: Mailpit Web-UI (Entwicklungs-/Testumgebung)
  * `1025`: Mailpit SMTP-Server

---

## 3. Architekturmuster & Code-Konventionen

Das System folgt strikten architektonischen Vorgaben (gemäß `docs/architecture_decisions.md`):

### 3.1 Strict Types & DTO-Zwang
* Jede PHP-Klasse deklariert in der ersten Zeile `declare(strict_types=1);`.
* **Magic Arrays sind verboten:** Daten zwischen Controllern und Services werden ausnahmslos in typisierten, unveränderlichen Data Transfer Objects übergeben (z. B. `CreateIncidentDto`, `ChangeTicketStatusDto`, `SubmitFeedbackDto`).
* **Kapselung von Superglobals:** Direkter Zugriff auf `$_GET`, `$_POST`, `$_FILES`, `$_SERVER` ist im Service- und Repository-Layer verboten. Eingaben werden über `App\Core\Request` abstrahiert.

### 3.2 PHP 8.2+ Backed Enums
Alle Domänen-Zustände, Klassifizierungen und Rollen sind als native Backed Enums unter `App\Enums\` definiert:
* `TicketStatus`: `new`, `assigned`, `in_progress`, `pending_customer`, `pending_vendor`, `resolved`, `closed`
* `StateMachineMode`: `itil`, `custom`
* `Priority`: `low`, `medium`, `high`, `critical`
* `Impact`: `low`, `medium`, `high`
* `Urgency`: `low`, `medium`, `high`
* `TicketType`: `incident`, `service_request`, `problem` (Change Management ist seit F-071 eine eigenständige Domäne in `changes`)
* `UserRole`: `admin`, `revisor`, `teamlead`, `agent`, `approver`, `asset_manager`, `requester`
* `ChangeCategory`: `release`, `update`, `maintenance`, `emergency_patch` (ergänzt durch `ChangeRiskLevel`, `ChangeTargetType`, `ChangeOutcome`)
* `ChangePhase`: `submitted`, `cab_review`, `scheduled`, `implementing`, `pir_review`, `completed`, `rejected`, `cancelled`

### 3.3 Dreiteilung der Schichten (Model vs. Repository vs. Service)
| Schicht | Namespace | Verantwortlichkeit | Erlaubt | Verboten |
| :--- | :--- | :--- | :--- | :--- |
| **Model** | `App\Models` | Fachliche Entität, Datenkapselung (`readonly` Properties) | Getter, Statusprüfungen | SQL-Abfragen, PDO, Business-Logik |
| **Repository** | `App\Repositories` | Persistenz & Datenbankzugriff | Prepared Statements, Hydrierung | Transaktionssteuerung, Statusvalidierung, Events |
| **Service** | `App\Services` | ITIL-Geschäftslogik, Orchestrierung | Transaktionshoheit (`beginTransaction`), Event-Dispatching | Direkte HTML-Ausgabe, Superglobals |

---

## 4. Core-Framework & Request-Lifecycle

Das Core-Framework befindet sich unter `app/Core/` und stellt die fundamentale Basisinfrastruktur bereit:

### 4.1 Autoloader (`App\Core\Autoloader`)
Ein performanter PSR-4-kompatibler Autoloader. Er mappt Namespaces wie `App\` auf `app/` und `Tests\` auf `tests/`. Die Registrierung erfolgt in `public/index.php` bzw. `cli/bootstrap_cli.php`.

### 4.2 Dependency Injection Container (`App\Core\Container`)
Ein leichtgewichtiger IoC-Container mit Singleton- und Factory-Unterstützung:
* Unterstützt automatische Konstruktor-Reflection für Services und Controller inklusive Zykluserkennung (`$resolving`-Stack gegen Endlosrekursion bei zirkulären Abhängigkeiten).
* Registriert fundamentale Schnittstellen wie `PDO`, `ClockInterface`, `EventDispatcher`, `MsGraphClientInterface` und `LdapClientInterface`.

### 4.3 Request & Response (`App\Core\Request`, `App\Core\Response`)
* `Request::capture()` kapselt die HTTP-Anfrage (Methode, URI, Headers, Body, Query-Parameter, hochgeladene Dateien und IP-Adresse unter Berücksichtigung von vertrauenswürdigen Proxies) und unterstützt nativ sowohl Apache/Nginx als auch Microsoft IIS FastCGI (`HTTP_X_ORIGINAL_URL`, `UNENCODED_URL` und `REDIRECT_HTTP_AUTHORIZATION`, F-059).
* `Response` erzeugt HTTP-Antworten (HTML-Views, Redirects, Binär-Downloads oder JSON-Envelopes) und sendet standardmäßig Sicherheits-Header (`X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`; ergänzt durch `Permissions-Policy: camera=(), microphone=(), geolocation=()` in `public/.htaccess` sowie COOP/CORP/CSP in `docker/apache-security.conf` und `public/web.config`).

### 4.4 Router & Middleware Pipeline (`App\Core\Router`, `App\Middleware\MiddlewareInterface`)
Der Router registriert HTTP-Routen (`GET`, `POST`, `PUT`, `PATCH`, `DELETE`) und verwaltet zwei Middleware-Ebenen auf Basis von `App\Middleware\MiddlewareInterface`:
1. **Globale Middlewares (greifen bei jedem Request):**
   * `HttpsEnforcementMiddleware`: Erzwingt HTTPS und HSTS, sofern konfiguriert.
   * `MaintenanceModeMiddleware`: Prüft das Wartungsflag (`storage/maintenance.flag`) und leitet reguläre Benutzer auf eine Sperrseite um (Admins mit Bypass-Recht bleiben freigeschaltet).
   * `CsrfMiddleware`: Validiert CSRF-Tokens für alle zustandsverändernden HTTP-Methoden (`POST`, `PUT`, `PATCH`, `DELETE`).
   * `RevisorReadOnlyMiddleware`: Unterbindet operative Bearbeiter- und IT-Änderungsaktionen für Benutzer mit der Rolle `revisor` (HTTP 403 Read-Only Enforced), während persönliche Mitarbeiter-Self-Service- und Genehmigungspfade freigeschaltet bleiben.
2. **Routenspezifische Middlewares:**
   * `AuthMiddleware`: Authentifizierungsprüfung und Session-Validierung. Unterstützt **Deeplink- & Intended-URL-Erhalt (F-051)**: Unauthentifizierte GET-Anfragen werden sitzungsgebunden (`$_SESSION['intended_url']`) zwischengespeichert und nach erfolgreicher Authentifizierung via `AuthMiddleware::consumeIntendedUrl('/')` angesteuert. Integrierte Open-Redirect-Prävention (`AuthMiddleware::isSafeRedirectUrl()`) blockiert protokoll-relative URLs (`//`, `/\`), externe Schemata, CR-LF-Injections sowie Auth-Endlosschleifen.
   * `RbacMiddleware` (`can:<permission>`): Granulare RBAC-Berechtigungsprüfung (z. B. `can:ticket.create`, `can:irm.admin`).
   * `ModuleEnabledMiddleware` (`module:<moduleKey>`): Prüft vor Aufruf eines Controllers, ob das zugehörige optionale Fachmodul (`App\Enums\SystemModule`) aktiv geschaltet ist (F-019).

### 4.5 Session-Management (`App\Core\Session`)
Sichere PHP-Session-Kapselung mit gehärteten Flags:
* `cookie_httponly = true`
* `cookie_samesite = 'Strict'`
* `cookie_secure = true` (in HTTPS- und Produktionsumgebungen)
* Automatische Session-Regenerierung bei Login/Re-Authentifizierung zur Verhinderung von Session-Fixation.

### 4.6 Kryptografie-Engine (`App\Core\Crypto`)
* **Verschlüsselung (AES-256-GCM):** Alle sensiblen Zugangsdaten (SMTP/IMAP-Passwörter, LDAP-Binds, OAuth-Secrets, SSL-Privatschlüssel) werden über `Crypto::encrypt()` und `Crypto::decrypt()` verschlüsselt.
* **APP_KEY-Schutz:** Der Schlüssel muss mindestens 32 Bytes (256 Bit Entropie) aufweisen.
* **Kryptografisches Token-Hashing:** Sicherheitsrelevante Einmal-Tokens (Passwort-Reset, CSAT-Links, Monitoring-Tokens) werden niemals im Klartext gespeichert, sondern ausschließlich als SHA-256-Hash (`hash('sha256', $token)`).

### 4.7 Event-Dispatcher (`App\Core\EventDispatcher`)
Entkoppelt Kerndomänenprozesse von Folgeaktionen:
* Erlaubt synchrone Listener (z. B. SLA-Neuberechnung bei Ticket-Zuweisung, Status-Änderungslog).
* **Keine blockierenden I/O-Aufrufe:** Aktionen wie E-Mail-Versand oder externe Webhook-Aufrufe schreiben ausschließlich in die DB-Queues (`mail_queue`, `webhook_queue`) und werden asynchron von CLI-Workern verarbeitet.

### 4.8 Zeitabstraktion (`App\Core\ClockInterface`, `App\Core\SystemClock`)
* Alle Zeitangaben werden ausnahmslos als `DateTimeImmutable` und in der Zeitzone **UTC** geführt.
* Services erhalten Zeitstempel über das injizierte `ClockInterface`, was deterministische Tests von SLA-Eskalationen und Feiertagsgrenzen ermöglicht.

### 4.9 Dokumentations- & Markdown-Engine (`App\Core\MarkdownHelper`, `App\Core\NativeDiagramRenderer`)
* **MarkdownHelper (`App\Core\MarkdownHelper`):** Leichtgewichtiger Zero-Dependency Markdown-zu-HTML Konverter für das zentrale Dokumentations-Center (`/documentation/admin`, `/documentation/user`, `/documentation`) und Wissensartikel.
  * **Dynamische Link-Standardisierung (`normalizeDocLink`):** Wandelt Markdown-Dateireferenzen (`.md`), relative Querverweise und historische Handbuchpfade kontextsensitiv in die passende Zielroute um (`{$docBasePath}?doc=<relativer_pfad>#<anker>`). Verhindert fehlerhafte Pfade wie `/admin/hardening.md`.
  * **Listen- & Aufzählungsverarbeitung:** Unterstützt geordnete (`1. `, `2. `) und ungeordnete (`- `, `* `, `+ `) Listen, mehrstufige hierarchische Schachtelungen, Listenfortsetzungen sowie Checklisten (`- [ ]`, `- [x]`).
  * **GitHub-Style Alerts:** Wandelt `> [!NOTE]`, `> [!IMPORTANT]`, `> [!TIP]`, `> [!WARNING]` und `> [!CAUTION]` in semantische Alert-Boxen um.
  * **Mathematische Formeln:** Konvertiert LaTeX-Formeln (`$$...$$` und `$...$`) in lesbare Unicode-Ausdrücke und Formelkarten.
  * **Dynamische URL-Ersetzung:** Ersetzt statische Host-URIs zur Laufzeit durch `APP_URL`.
* **NativeDiagramRenderer (`App\Core\NativeDiagramRenderer`):** Wandelt Mermaid-Architektur- und Flussdiagramme offline und ohne Node.js/JavaScript in performante, skalierbare SVG-Vektorgrafiken um.

### 4.10 Sicherheits-, Rate-Limiting-, SSRF- & Export-Hilfsklassen (`UrlSafetyValidator`, `CsvSafetyHelper`, `RateLimiter`)
* **SSRF-Schutz & Proxy-Validierung (`App\Core\UrlSafetyValidator`):** Zentrale Validierung aller ausgehenden HTTP(S)-Verbindungen (Webhooks, OIDC-Discovery/JWKS, externe CMDB-Connectors, LLM-Endpunkte) gegen CWE-918. Verweigert nicht-HTTP(S)-Protokolle, eingebettete Zugangsdaten, HTTP-Redirects, DNS-Rebinding (`CURLOPT_RESOLVE` IP-Pinning), unbegrenzte Antwortgrößen (`execCurlBounded()`) sowie Cloud-Metadaten-Endpunkte (`169.254.169.254`, `metadata.google.internal`). On-Premise-Netze lassen sich über `ALLOW_PRIVATE_NETWORK_URLS` und `PRIVATE_NETWORK_ALLOWLIST` gezielt freischalten; `ipMatchesAllowlist()` validiert zudem `TRUSTED_PROXIES` (IPs & CIDRs) für `X-Forwarded-Proto` und `X-Forwarded-For` (`Request::ip()`, rechter nicht-vertrauenswürdiger Hop). `assertSafeHttpUrl()` blockiert unsichere UI-Links wie `javascript:`/`data:`.
* **Sliding-Window-Rate-Limiting (`App\Core\RateLimiter`):** Dateibasierter, `flock`-synchronisierter Zero-Dependency-Rate-Limiter (`storage/cache/rate_limits/`, Modus `0750`/`0640`) zum IP-basierten Schutz von `/login`, `/auth/mfa` und `/forgot-password` sowie zum benutzerbezogenen Schutz aller KI-Endpunkte (`/api/smart-search`, `/api/tickets/{id}/ai/*`, `/api/app-procurement/.../ai*`).
* **CSV Formula Injection Schutz (`App\Core\CsvSafetyHelper`):** Zentraler Neutralisierungs-Helper (`sanitizeCell()`, `sanitizeRow()`) gegen Excel-/Calc-Formelinjektionen (CWE-1236) für alle CSV-Exportpfade (`=`, `+`, `-`, `@`, Tabs, Zeilenumbrüche inkl. führender Leerzeichen).

---

## 5. Datenbankschicht & Multi-DB-Unterstützung

### 5.1 Multi-DB-Architektur (`Database`, `DatabaseConnection`, `QueryNormalizer`)
ServiceAnker unterstützt **MySQL**, **PostgreSQL** und **Microsoft SQL Server**.
* Die Klasse `App\Core\Database` verwaltet PDO-Verbindungen mit aktiviertem `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`.
* Der `QueryNormalizer` übersetzt datenbankspezifische SQL-Eigenheiten dynamisch zur Laufzeit:
  * Boolean-Literale (`TRUE`/`FALSE` vs. `1`/`0`)
  * Bezeichner-Quoting (Backticks \` \` für MySQL, doppelte Anführungszeichen `" "` für PostgreSQL/SQL Server)
  * String-Konkatenation (`CONCAT()` vs. `||` vs. `+`)
  * Date/Time-Funktionen (`NOW()`, `CURRENT_TIMESTAMP`, `DATEADD`, `INTERVAL`)
  * JSON-Spaltenoperatoren

### 5.2 Migrations-Engine (`cli/migrate.php`, `App\Services\DatabaseMigrationService`)
* Das System führt SQL-Migrationen aus `database/migrations/` in strikt numerischer Reihenfolge aus.
* Für Nicht-MySQL-Dialekte existieren spezialisierte Unterverzeichnisse (`database/migrations/pgsql/`, `database/migrations/sqlsrv/`).
* **Migrations-Tabelle:** `schema_migrations` speichert Version, Dateiname und Ausführungszeitpunkt.
* **Portabler Migrations-Executor (`Database::executeMigrationSql()`, `Database::splitMysqlStatements()`):** Da `Database::buildDsnAndOptions()` verbindlich `PDO::ATTR_EMULATE_PREPARES => false` (`COM_STMT_PREPARE`) setzt, zerlegt `Database::executeMigrationSql()` MySQL/MariaDB-Migrationsskripte lexikalisch in Einzelstatements, schaltet `ATTR_EMULATE_PREPARES` temporär (mit Wiederherstellung im `finally`-Block) auf `true` für das MySQL-Textprotokoll (`COM_QUERY` – kompatibel mit `SET NAMES`, `PREPARE`/`EXECUTE`/`DEALLOCATE PREPARE`) und leert sämtliche Resultsets (`nextRowset()`/`closeCursor()`), um sowohl Syntaxfehler `1064`/`1295` als auch PDO Error `2014` in `cli/migrate.php`, `DatabaseMigrationService` und `DemoModeService` auszuschließen.
* **ETL-Tabellentransfer (`DatabaseMigrationService::TRANSFER_ORDER`):** Umfasst sämtliche Domänen-, Workflow-, KI-, Problem-, Major-Incident- und Makro-Tabellen in topologischer Fremdschlüssel-Reihenfolge.
* **Concurrency Lock:** Ein atomarer Lock verhindert gleichzeitige Migrationen bei parallelem Container-Start.
* **RDBMS Least-Privilege & Audit-Härtung (F-030, F-064):** `cli/migrate.php` (sowie der CLI-Wrapper `bin/migrate.php`) verbindet sich über `Database::getMigrationConnection()`. Sind `DB_MIGRATION_USERNAME` und `DB_MIGRATION_PASSWORD` konfiguriert, werden DDL-Migrationen mit diesen dedizierten Rechten ausgeführt; andernfalls greift das System transparent auf `DB_USERNAME` zurück. Nach erfolgreichen MySQL-Migrationen (sowie explizit per `--sync-grants`) zieht `cli/migrate.php` fehlende `UPDATE`/`DELETE`-Rechte für den Runtime-User (`DB_USERNAME`) automatisch auf allen Basistabellen außer `audit_logs` sowie bei konfiguriertem `DB_AUDIT_READONLY_USERNAME` das `SELECT`-Recht auf `audit_logs` nach (`FLUSH PRIVILEGES` erfolgt Best-Effort, da datenbankbeschränkte Migrations-Konten bewusst kein globales `RELOAD`-Recht tragen), sofern der Migrations-User über `GRANT OPTION` verfügt (andernfalls erscheint ein Hinweis auf `cli/generate_db_grants.php`). Im Docker-Deployment starten `deploy.sh` und `deploy.ps1` bei integrierter MySQL-DB den `db`-Container vorab, prüfen bestehende Volume-Zugangsdaten gegen `.env`, provisionieren in `.env` gesetzte Least-Privilege-Konten (`DB_MIGRATION_*`, optional `DB_AUDIT_READONLY_*`) automatisch zweistufig über `cli/generate_db_grants.php` (Pass 1 vor dem App-Start, Pass 2 nach erfolgreichen Migrationen) und prüfen die reale Erreichbarkeit von `serviceanker_app` (`/login`) samt Log-Ausgabe bei Startfehlern. Zur interaktiven Auswahl des Rollenmodells (Stufe a: Single-User, Stufe b: Least Privilege 2-User, Stufe c: Compliance 3-User) und der Ziel-Installationsumgebung (`App\Enums\DeploymentEnvironment`: `docker_local`, `docker_external`, `linux_bare_metal`, `windows_iis`) steht in den Systemeinstellungen (`/admin/settings?tab=database`) ein geführter WebGUI-Assistent mit Live-Diagnoseprüfung, automatischer Host-Filter-/Schema-Vorbelegung (`%` für Docker vs. `localhost` für Bare-Metal/IIS), umgebungsspezifischem SQL-/.env-Generator und schrittweiser Aktivierungsanleitung bereit (Endpunkte: `POST /api/admin/database/generate-grants`, `POST /api/admin/database/verify-hardening`). Im Docker-Stack wird explizit auf Container-Recreate (`docker compose up -d --force-recreate app worker` statt `restart`), `docker compose exec -T db` sowie auf Schreibschutz bei `docker-compose.prod.yml` hingewiesen. Für die Shell-Verwaltung dient `cli/generate_db_grants.php` (`bin/generate_db_grants.php` inkl. `--env=...`, `--env-snippet`, `--instructions`) zusammen mit dem `DatabaseGrantGeneratorService`.

### 5.3 Seeder (`cli/seed.php`, `cli/seed_irm.php`, `Database\Seeds\DatabaseSeeder`)
* **Selektives Seeding:** Unterstützt zwei getrennte Betriebsmodi:
  1. **Basis / Core (`--core-only` / `SEED_TEST_DATA=false`):** Initialisiert ausschließlich die 6 ITIL-Standardrollen (`roles`), Standardberechtigungen (`permissions` & `role_permissions`), das System-Admin-Konto (`admin`), das Standard-Service-Center (`it`), die Service-Katalog-Vorlagen sowie SLA-Profile und Routing-Regeln. Es werden keinerlei Testdaten (keine Dummy-Benutzer, keine Beispiel-Tickets, keine Test-CIs, kein IRM-Testseeding) angelegt.
  2. **Vollständig mit Testdaten (`--with-test-data` / `SEED_TEST_DATA=true`):** Initialisiert alle Core-Daten plus Test-Benutzer für alle Rollen (`revisor`, `teamlead`, `agent`, `approver`, `requester`), 2 Beispiel-Tickets (`INC-2026-00001` & `SRQ-2026-00002`), 24 CMDB-Assets über alle 6 CI-Typen und 4 Status (20 Infrastruktur-/Anwendungs-/Workplace-CIs inkl. `CI-SRV-001`, `CI-DB-001`, `CI-DB-002`, `CI-NET-001`, `CI-GW-001`, `CI-SW-001`..`003`, `CI-CLD-001`..`002`, `CI-WKS-001`..`002` plus 4 IRM-CIs) mit 46 mehrstufigen Topologie-Beziehungen (`depends_on`, `connects_to`, `runs_on`, `installed_on`, `backup_of`), Ticket-/Change-/Vertrags-/Status-Page-Asset-Verknüpfungen, aktiver SACM-Produktions-Baseline (`BASE#20261001-0001`) samt 2 Demo-Drifts, Known Errors (`KEDB-2026-0001`), Wissensdatenbankartikeln und IRM-Demodaten (`IrmSeeder`).
* **Steuerung:** Gesteuert über die Environment-Variable `AUTO_SEED=true`, den Modus `SEED_TEST_DATA=false|true` sowie optional `ADMIN_INITIAL_PASSWORD` (und `ADMIN2_INITIAL_PASSWORD`) zur Vergabe individueller Admin-Kennwörter. Werden keine Kennwörter vorgegeben, generiert `DatabaseSeeder` jeweils ein zufälliges Einmalpasswort (`random_bytes`) für `admin` und `admin2` und erzwingt einen Passwortwechsel beim ersten Login (`must_change_password = 1`); `deploy.sh` und `deploy.ps1` blenden diese Einmalpasswörter bei einer interaktiven Erstinstallation direkt im Terminal ein (unterdrückt in nicht-interaktiven/CI-Runs zugunsten eines `docker compose logs app`-Hinweises, niemals im Installationsbericht gespeichert). In `APP_ENV=production` werden schwache Standard-DB-Passwörter (`secret_password`, `root_secret`, leer) durch `Database::createConnection()` und CLI-Seeder strikt verweigert.
* **CLI-Aufruf:** `php cli/seed.php [--core-only | --with-test-data] [--locale=de|en] [--admin-password=PW]`. Beide Modi sind vollständig idempotent und unterstützen zweisprachiges Initial-Seeding (Core-Vorlagen, Rollen-/Rechtebeschreibungen, SLA-Profile, Blueprints, IRM-Stammdaten sowie optionale Demo-Daten gemäß `APP_LOCALE` bzw. `--locale`, F-074).
* **Automatisierter Demo-Reset (`cli/reset_demo.php`, F-073):** Setzt eine öffentliche Demo-Instanz (`APP_DEMO_MODE=true`) über `DemoModeService::resetDemoInstance()` vollständig und exklusiv abgesichert (`storage/locks/demo_reset.lock` via `flock`, temporäres Wartungs-Flag während Drop/Migrate) zurück (Fail-Closed: bricht bei deaktiviertem Demo-Modus ab). Bereinigt temporäre Demo-Dateien unter `storage/` (inkl. `procurement_attachments/`, `appearance.json` und `maintenance.flag`), setzt `storage/appearance/custom-scheme.css` auf Standardfarben zurück, spielt alle Migrationen (MySQL/MariaDB, PostgreSQL, MS SQL Server; unter SQLite selektiver Datentruncate unter Erhalt von Migrations-Stammdaten) sowie `DatabaseSeeder` mit vollständiger 136-Rechte-Matrix, Systemrollen-Flags (`is_system`, `base_role`), 4AP-Standards und ephemeren Zufallspasswörtern für alle 7 Demo-Konten neu ein. Alternativ steht bei gesetztem `DEMO_RESET_TOKEN` (>= 32 Zeichen) der Bearer-/`X-Demo-Reset-Token`-geschützte Endpunkt `POST /api/demo/reset` (`DemoApiController`, mit `ignore_user_abort(true)`, HTTP 409 bei parallelem Lauf sowie `Database::getMigrationConnection()` für DDL-Least-Privilege-Trennung und Ausnahme in `MaintenanceModeMiddleware`) zur Verfügung.

### 5.4 Nativer Bare-Metal-Setup-Assistent (`cli/setup_baremetal.php`, `App\Services\BareMetalSetupService`)
* **Pre-Flight-Prüfung:** Valdiert PHP-Version (mind. PHP 8.2), geladene Treiber (`pdo_mysql`, `pdo_pgsql`, `pdo_sqlsrv`), erforderliche Module (`intl`, `zip`, `imap`, `curl`, `openssl`, `mbstring`, `json`, `fileinfo`) sowie Schreibrechte in `storage/`.
* **Automatisierte Konfigurations-Generierung:** Schreibt gehärtete VHosts für Apache 2.4 (`serviceanker-apache.conf`), Nginx (`serviceanker-nginx.conf`), `systemd`-Units (`serviceanker-worker.service`), Logrotate und Crontab nach `storage/install/`.
* **Automatisierter Installationsbericht (`cli/generate_install_report.php`, `InstallationReportDto`):** Erstellt bei jeder Bereitstellung (Bare-Metal oder Docker) einen vollständigen Bericht in `storage/install/installation_report.md` (Markdown) und `.json` inkl. Zeitstempel-Archiv in `storage/logs/`. Bei aktivem Least-Privilege (`DB_MIGRATION_USERNAME`) prüft das Skript die Runtime-Verbindung per `SELECT 1` und den DDL-Test gegen `Database::getMigrationConfig()`, liest `APP_KEY` auch im Read-Only-Container direkt aus der Umgebung, und `deploy.sh`/`deploy.ps1` synchronisieren den generierten Bericht im Produktionsmodus (`app_storage`-Volume) auf den Host.
* **Aufrufmodi:** Interaktiv (`php cli/setup_baremetal.php`, inkl. Auswahl der Initialsprache `de`/`en` und Schreiben von `APP_LOCALE`/`APP_FALLBACK_LOCALE`), Diagnose-Modus (`--check`), gezielte Sprachwahl (`--locale=de|en`) oder Nur-Generierung (`--generate-only`). Auch direkt aufrufbar via `./deploy.sh --bare-metal`.

### 5.5 Übersicht aller Datenbankmigrationen
| Migration | Zweck |
| :--- | :--- |
| `001_init_core_rbac_audit.sql` | Basistabellen: `users`, `roles`, `permissions`, `role_permissions`, `audit_logs` |
| `002_create_tickets_and_comments.sql` | `tickets`, `ticket_comments`, `ticket_attachments`, `ticket_locks` |
| `003_create_sla_and_holidays.sql` | `sla_profiles`, `sla_pauses`, `sla_holidays` |
| `004_create_cmdb_and_approvals.sql` | `cmdb_cis`, `cmdb_ci_relations`, `ticket_asset_links`, `ticket_approvals` |
| `005_enterprise_reporting_and_gdpr.sql` | Reporting-Strukturen, DSGVO-Anonymisierungs-Logs |
| `006_extend_templates_and_catalog.sql` | `service_catalog_items`, Ticket-Vorlagen |
| `007_create_service_centers.sql` | ESM-Struktur: `service_centers`, Center-Zuweisungen |
| `008_create_ldap_configuration.sql` | `ldap_configurations`, `ldap_group_mappings` |
| `009_extend_rbac_and_user_management.sql` | Erweiterte Benutzerattribute, Deaktivierungsfristen |
| `010_create_mail_accounts_ms_graph.sql` | `mail_accounts` (IMAP/MS Graph), `mail_queue` |
| `011_create_mail_administration_and_monitor.sql`| `mail_monitor_logs`, Postfach-Statistiken |
| `012_create_status_page_and_maintenance.sql` | `status_page_services`, `status_incidents`, `maintenance_windows` |
| `013_create_cmdb_qr_and_discovery.sql` | CMDB-API-Keys, QR-Metadaten, Auto-Discovery Payloads |
| `014_create_webhooks.sql` | `webhook_subscriptions`, `webhook_queue` |
| `015_add_keywords_and_llm_deflection.sql` | Knowledge-Base Keywords, LLM-Konfiguration, Deflection-Logs |
| `017_ticket_email_communication.sql` | `ticket_emails`, Thread-Keys, Message-IDs |
| `018_assign_deflection_use_to_all_roles.sql` | Rollenberechtigungen für Self-Service Deflection |
| `019_create_csat_feedback_and_options.sql` | `ticket_feedbacks`, CSAT-Konfiguration & Metriken |
| `020_sla_matrix_and_rules_enhancements.sql` | Kundenspezifische SLA-Prioritätsmatrizen |
| `021_service_center_decommission_and_groups.sql`| Service-Center Stilllegung, Zuweisungsgruppen |
| `022_create_password_resets.sql` | Sichere Einmal-Tokens für Kennwort-Reset |
| `023_create_ssl_settings.sql` | SSL/TLS-Zertifikatsspeicher & HTTPS-Erzwingung |
| `024_extend_catalog_templates_and_workflows.sql`| Komplexe Service-Katalog-Workflows |
| `025_create_identity_and_rights_management_irm.sql`| IRM: Zielsysteme, Berechtigungen, Positionen, Anträge |
| `026_create_external_database_permissions.sql` | Berechtigungen zur Verwaltung externer Datenbanken |
| `027_create_import_export_module.sql` | `import_jobs`, `import_export_templates`, Feld-Mappings |
| `028_complex_workflows_and_orchestration.sql` | Mehrstufige Genehmigungsketten, Subtask-Definitionen |
| `029_create_audit_view_ip_permission_and_dual_control.sql`| Revisions-Audit-IP-Berechtigung, 4-Augen-Prinzip Tabellen |
| `030_create_enterprise_change_management.sql` | `changes`, CAB-Boards, Change-Bewertungen, Phasen-Tracking |
| `031_add_positions_to_cmdb_cis.sql` | Verknüpfung von CMDB-Assets mit Organisationspositionen |
| `032_create_irm_target_system_imports_and_reconciliation.sql`| IRM Snapshots, Soll-Ist-Abgleich Tabellen |
| `033_create_cmdb_type_templates.sql` | Dynamische Attribut-Vorlagen für CMDB CI-Typen |
| `034_add_subtask_templates_to_service_catalog_items.sql` | Ergänzung von `subtask_templates` an Service-Katalog-Vorlagen für automatische Sub-Tasks |
| `035_create_module_management_and_dual_control.sql` | Tabelle `module_activation_requests` für technisches 4-Augen-Prinzip & Modul-Flags in `system_settings` |
| `036_ticket_activity_and_user_reads.sql` | Spalten `last_activity_at`, `last_activity_author_name`, `last_activity_is_requester` an `tickets` sowie Tabelle `ticket_user_reads` für Bearbeiter-Ungelesen-Tracking |
| `037_create_ai_task_configurations.sql` | Tabelle `ai_task_configurations` für aufgabenspezifische KI-Profile (Modell, Prompt, Temperatur, Tokens) |
| `038_integrate_ai_domain_assistants.sql` | Ergänzung von `ai_enabled` an `service_centers` (Center-Governance) sowie `ai_summary` und `ai_summary_generated_at` an `tickets` (3-Punkte-Kondensations-Cache) |
| `039_add_is_sla_enabled_to_service_catalog_items.sql` | Optionale Deaktivierung von Fristen (SLA) auf Vorlagen-Ebene (`is_sla_enabled` an `service_catalog_items` und `is_sla_exempt` an `tickets`) |
| `040_create_problem_management.sql` | Tabellen `problems`, `problem_incident_links`, `problem_asset_links`, System-Einstellung `module.problem_management.enabled` sowie RBAC-Rechte (`problem.view`, `problem.create`, `problem.update`, `problem.delete`, `problem.resolve`) |
| `041_create_major_incident_management.sql` | Tabellen `major_incidents`, `major_incident_responders`, `major_incident_timeline`, System-Einstellung `module.major_incidents.enabled` sowie RBAC-Rechte (`major_incident.view`, `major_incident.declare`, `major_incident.contribute`, `major_incident.broadcast`, `major_incident.manage`, `major_incident.close`) |
| `042_create_canned_responses_and_macros.sql` | Tabellen `canned_responses`, `ticket_macros`, `ticket_macro_actions`, System-Einstellung `module.canned_responses_macros.enabled`, RBAC-Rechte (`canned_response.view`, `canned_response.use`, `canned_response.manage`, `macro.view`, `macro.use`, `macro.manage`) sowie initiales Seeding von Standard-Textbausteinen und 1-Klick-Makros |
| `043_create_contracts_and_licenses.sql` | Tabellen `contracts`, `contract_asset_links`, `software_licenses`, `license_assignments`, `asset_disposals`, System-Einstellung `module.contract_and_license_management.enabled` sowie RBAC-Rechte (`contract.view`, `contract.create`, `contract.edit`, `contract.delete`, `contract.manage`, `license.view`, `license.assign`, `license.manage`, `asset.dispose`) |
| `044_create_oidc_and_mfa.sql` | Tabelle `oidc_configs` für Enterprise OpenID Connect / OAuth2 SSO mit PKCE, Erweiterung von `users` um `oidc_sub`, `totp_secret_encrypted`, `totp_enabled`, `totp_recovery_codes_hash` sowie RBAC-Rechte (`auth_security.manage`, `auth_security.view`, `user.self_mfa`) |
| `045_create_scim_provisioning.sql` | Tabellen `scim_api_tokens` (SHA-256 Hashes) und `scim_group_mappings` für SCIM 2.0 Inbound-Provisioning (RFC 7643 / RFC 7644), Spalte `scim_external_id` an `users`, Modul-Default `module.scim.enabled` = 0 sowie RBAC-Rechte (`scim.manage`, `scim.view`) |
| `046_create_user_notification_preferences.sql` | Tabelle `user_notification_preferences` für modulare benutzerspezifische E-Mail-Benachrichtigungs-Präferenzen nach Fachbereich und Ereignis (F-038) sowie RBAC-Recht `user.notifications.manage` für alle Standardrollen |
| `047_extend_approvals_with_positions_groups_and_deputies.sql` | Erweiterung von `ticket_approvals` um `approver_source`, `deputy_user_id`, `decided_by_user_id`, `position_id`, `custom_group_id`, `ldap_group_name` sowie Tabelle `user_deputies` für profil- und schrittbasierte Stellvertretungen (F-039) und RBAC-Recht `user.deputies.manage` |
| `048_create_user_quick_links.sql` | Tabelle `user_quick_links` für benutzerdefinierte Schnellzugriffs-Pins in der Topbar (F-040) sowie RBAC-Rechte `user.quick_links.manage` und `search.global` für alle Standardrollen |
| `049_create_dynamic_dual_control_and_privileged_roles.sql` | Dynamische 4-Augen-Prinzip-Verwaltung (`requires_dual_control` in `permissions`) sowie Erweiterung von `permission_grant_requests` um `grant_type` und `target_user_id` für privilegierte Rollenzuweisungen (F-042) |
| `050_create_service_configuration_management_sacm.sql` | Service Configuration Management (SACM) – Tabellen für Baselines (`ci_baselines`, `ci_baseline_items`), Drift-Tracking (`ci_drifts`), geplante Change-Attribute (`ci_change_attributes`) und Policy-Regeln/Verstöße (`ci_policy_rules`, `ci_policy_violations`) (F-043) |
| `051_create_category_management_and_service_center_mapping.sql` | Zentrales Kategorien-Management & n:m Service-Center-Zuordnung – Tabellen `ticket_categories` und `category_service_centers` inkl. Scopes (`tickets`, `kb`), Standard-Kategorien-Seeding und RBAC-Rechten (`category.manage`, `category.view`) (F-044) |
| `052_external_cmdb_connectors_and_sync_queue.sql` | Bidirektionaler externer CMDB-Connector & i-doit-Integration (Federated ITAM/SACM) – Tabellen `cmdb_external_connectors`, `cmdb_sync_queue` und `cmdb_sync_conflicts`, Erweiterung von `configuration_items` um `external_source`, `external_id`, `sync_status` etc. sowie RBAC-Rechte `cmdb.external.manage`, `cmdb.external.sync`, `cmdb.external.resolve_conflicts` (F-045) |
| `053_create_application_procurement_and_onboarding.sql` | Anwendungsbeschaffung & Software-Onboarding – Tabellen `app_procurement_blueprints`, `app_procurement_requests`, `app_procurement_gate_instances`, `app_procurement_comments`, `app_procurement_attachments`, System-Einstellung `module.app_procurement.enabled`, KI-Task-Profil `procurement_doc_analysis`, Standard-Blueprints (SaaS & On-Premise) sowie RBAC-Rechte `procurement.*` (F-046) |
| `054_update_application_procurement_enterprise_governance.sql` | Enterprise Governance für Anwendungsbeschaffung – Spalten für Quorum/Vier-Augen-Prinzip (`required_approvals_count`, `approvals_received_count`), Reopening, Ad-hoc Gates, Netto-SLA & Klärungsschleifen (`completion_recipients_json`, `sla_profile_id`, `sla_paused_at`, `total_sla_pause_minutes`), Tabellen `app_procurement_gate_votes` und `app_procurement_clarifications` sowie RBAC-Rechte `procurement.gate.reopen`, `procurement.gate.adhoc`, `procurement.clarification.request` (F-046) |
| `055_add_procurement_ownership_and_triage_support.sql` | Ergänzung der Beschaffungsanträge (`app_procurement_requests`) um typisierte fachliche und technische Verantwortliche (`business_owner_type`, `business_owner_value`, `technical_owner_type`, `technical_owner_value` mit Vorrang für IRM-Stellen vor Rollen) sowie Unterstützung der Phase 0 Triage (Service-Center-Vorprüfung und Rollen-Zustimmung vor Prozessstart) und persistente Entwurfs-Wiederaufnahme (`UpdateProcurementRequestDto`) (F-046) |
| `056_add_target_ci_type_to_procurement.sql` | CMDB-Gerätetyp-Zuordnung für Anwendungsbeschaffung – Ergänzung von `default_ci_type` in `app_procurement_blueprints` und `target_ci_type` in `app_procurement_requests` zur flexiblen Bestimmung des Ziel-Gerätetyps (`CiType`) bei der 1-Klick Go-Live Transition (F-046) |
| `057_add_governance_form_schema_to_blueprints.sql` | Formular-Baukasten für Schritt 2 (Verantwortlichkeiten, Mengengerüst & Budget) – Ergänzung von `governance_form_schema_json` in `app_procurement_blueprints` zur visuellen Anpassung der Standard-Governance-Felder sowie frei definierbarer Zusatzfelder im Antragsassistenten (F-046) |
| `058_add_procurement_gate_assign_permission.sql` | RBAC-Berechtigung `procurement.gate.assign` zur Neuzuweisung und fachlichen Delegation von Prüf-Gates in Anwendungsbeschaffungsverfahren an beliebige Rollen, Service-Center, IRM-Stellen oder Benutzer (F-046) |
| `059_add_procurement_functional_admin_and_roles.sql` | Differenzierung der 3 Standard-Anwendungsrollen im Beschaffungs-Intake (Anwendungsverantwortung `business_owner`, Fachliche Administration `functional_admin`, Technische Administration `technical_owner`) – Ergänzung der Tabellenspalten `functional_admin_user_id`, `functional_admin_type` und `functional_admin_value` in `app_procurement_requests` sowie Header-Präsentation im Beschaffungs-Dossier (F-046) |
| `060_create_app_procurement_test_cases.sql` | Anwendungsbeschaffung Test- & Qualitätssicherungs-Dokumentation – Tabelle `app_procurement_test_cases` zur strukturierten Erfassung von Testfällen je Gate (Technischer Test, Fachliche Integration, Fachliche Funktion), Ergebnis-Status (`pending`, `passed`, `passed_with_conditions`, `failed`), Freigabesperre bei Fehlern, Ergänzung von `test_case_id` in `app_procurement_attachments` für Screenshot-Nachweise mit SHA-256 Hashes und Clipboard-Paste (`Ctrl+V`) sowie revisionssichere Test-Delegation (F-047) |
| `061_add_procurement_notifications_and_blueprint_recipients.sql` | Anwendungsbeschaffung E-Mail-Benachrichtigungsworkflow & Stakeholder-Dispatch – Ergänzung von `notification_recipients_json` in `app_procurement_blueprints` zur Konfiguration zusätzlicher Abschluss- und Informationsverteiler (Einkauf, Controlling) sowie Einführung des asynchronen Benachrichtigungsworkflows (F-048) |
| `062_add_replaces_procurement_id.sql` | Anwendungsbeschaffung Neuantrag aus abgelehntem Vorgang mit Intake-Übernahme – Ergänzung von `replaces_procurement_id` in `app_procurement_requests` zur revisionssicheren Verknüpfung von Nachfolge-Entwürfen mit abgelehnten Vorgängern (F-049) |
| `063_add_procurement_blueprint_allowed_service_centers.sql` | Blueprint Service-Center-Einschränkung & Pflichtfeld-Kopplung – Ergänzung von `allowed_service_center_ids_json` in `app_procurement_blueprints` zur Festlegung zulässiger Service-Center je Blueprint sowie Pflichtfeld-Etablierung des federführenden Standard-Service-Centers (F-050) |
| `064_add_procurement_slas_and_reporting.sql` | Procurement-SLAs, Stakeholder-Zeittracking & Reporting – Schema-Erweiterungen für Blueprint- und Vorgangs-SLAs, Liegezeiten, Gate-Ziellaufzeiten, Stopwatch-Pausenintervalle (`app_procurement_sla_pauses`) sowie RBAC-Berechtigung `procurement.reporting` (F-053) |
| `065_add_webhook_secret_to_cmdb_connectors.sql` | Härtung des externen CMDB-Webhook-Endpunkts (`POST /api/cmdb/external/webhook`) – Ergänzung der Spalte `webhook_secret_encrypted` in `cmdb_external_connectors` zur AES-256-GCM-Verschlüsselung pro Connector sowie Verifikation via `X-Webhook-Signature` (HMAC-SHA256), `Authorization: Bearer` oder `X-Webhook-Secret` |
| `066_add_email_notification_templates.sql` | Bearbeitbare System-E-Mail-Vorlagen (`email_notification_templates`) mit globalen Vorlagen und optionalen Service-Center-Überschreibungen (`scope_key`), Aktiv-Schalter und Multi-DBMS-Kompatibilität (F-068) |
| `067_harden_dual_control_defaults_and_removal.sql` | Härtung des 4-Augen-Prinzips: Standard-Vorbelegung `requires_dual_control = 1` für `user.manage`, `role.manage` und `system.settings` sowie `NULL`-Fähigkeit von `permission_grant_requests.role_id` für globale 4AP-Aufhebungsanträge (`grant_type = 'dual_control_removal'`, F-070) |
| `068_decouple_change_management.sql` | Vollständige Herauslösung des Change Managements aus dem Ticketing: eigenständige Tabellen `changes`, `change_templates`, `change_asset_links`, `change_ticket_links`, `change_comments`, `change_attachments`, `change_subtasks`, `change_approvals`, `change_workflow_steps`, `change_emails`, Umstellung aller Modul-FKs (`problems`, `app_procurement_requests`, `ci_drifts`, `ci_change_attributes`), Bereinigung von `change_request_details` sowie neue Rechte `change.edit` und `change.approve` (F-071) |
| `069_harden_security_dual_control_permissions.sql` | Erweiterung des technischen Vier-Augen-Prinzips (`requires_dual_control = 1`) auf sicherheitskritische Infrastruktur- und Integrationsrechte (`auth_security.manage`, `ldap.manage`, `scim.manage`, `admin.database.manage`, `mail_account.manage`, `webhook.manage`, `cmdb.external.manage`, `system.modules.manage`) |
| `070_cleanup_legacy_change_tickets.sql` | Clean-Cut-Nachbereinigung zu F-071: löst Abhängigkeiten und entfernt verwaiste Legacy-Change-Einträge (`type = 'change'`) aus `tickets` (MySQL/MariaDB, PostgreSQL, MS SQL Server), ohne die Append-Only-Tabelle `audit_logs` anzutasten |
| `071_add_procurement_email_communication.sql` | Bidirektionale E-Mail-Kommunikation in der Anwendungsbeschaffung (F-072): neue Tabelle `app_procurement_emails`, optionale Hersteller-Kontaktdaten (`vendor_contact_name`, `vendor_contact_email`) an `app_procurement_requests`, Anhang-Verknüpfung (`procurement_email_id`) an `app_procurement_attachments` sowie RBAC-Permission `procurement.email.send` (synchron für MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `072_add_internationalization_support.sql` | Internationalisierung & Mehrsprachigkeit (F-074): neue optionale Spalte `users.locale` für persönliche Sprachpräferenzen sowie `email_notification_templates.locale` inkl. Erweiterung von `scope_key` auf `VARCHAR(96)` und Index `idx_email_tpl_key_sc_locale` (synchron für MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `073_add_user_ui_preferences.sql` | Ticket-Übersicht Ergonomie & persönliche Tabellen-Präferenzen (F-076): neue optionale JSON-Spalte `users.ui_preferences` (`TEXT` / `NVARCHAR(MAX)`) für geräteübergreifend gespeicherte Spaltensichtbarkeit & -reihenfolge (synchron für MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `074_add_ticket_collaboration_and_adhoc_approvals.sql` | Ticket-Kollaboration & Ad-hoc-Genehmigungen (F-077): neue Tabellen `ticket_collaborations` (5 Ziel-Typen, Status-Lebenszyklus, Vertraulichkeits-Bestätigung) und `ticket_approval_votes` (Einzelstimmenprotokoll mit Quorum), Erweiterung von `ticket_approvals` (`is_adhoc`, `title`, `request_reason`, `requested_by_user_id`, `required_approvals_count`, Stornierung, `confidential_acknowledged`) sowie neue RBAC-Berechtigungen `ticket.collaborate` und `ticket.approval.request` (synchron für MySQL/MariaDB, PostgreSQL & MS SQL Server ohne Msg-1785-Konflikte) |
| `075_harden_approval_authorization_and_override.sql` | Genehmigungs-Härtung & 4AP-Sonderrecht `approval.override` (F-079): registriert die neue dauerhaft 4AP-geschützte, standardmäßig keiner Rolle zugewiesene Berechtigung `approval.override` (`requires_dual_control = 1`) und ergänzt die revisionssichere Spalte `is_override` (`TINYINT(1)` / `BOOLEAN` / `BIT`, Default `0`) in `ticket_approvals`, `ticket_approval_votes`, `change_approvals`, `app_procurement_gate_instances`, `app_procurement_gate_votes` sowie `irm_certification_items` (synchron für MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `076_add_center_transfer_notification_mode.sql` | Konfigurierbare Weiterleitungs-Benachrichtigungen je Service-Center (F-080): ergänzt `transfer_notification_mode` (`agents` \| `distribution_email` \| `disabled`, Default `agents`) sowie `transfer_notification_email` an `mail_center_profiles` und übernimmt bestehende `service_centers.contact_email`-Adressen einmalig als `distribution_email` ins Center-Profil (synchron für MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `077_create_vulnerability_management_core.sql` | Schwachstellenmanagement-Kern, SBOM-Komponenten & Risiko-Governance (F-081): erweitert `configuration_items` um `security_criticality` & `network_exposure`, legt `ci_software_components`, `vulnerability_advisories`, `vulnerability_findings`, `vulnerability_finding_sources`, `vulnerability_exceptions`, `vulnerability_sla_policies` & `vulnerability_comments` an und seedet Standard-SLA-Richtlinien sowie 10 RBAC-Berechtigungen (synchron für MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `078_create_vulnerability_feeds_and_watchlists.sql` | Öffentliche Schwachstellen-Feeds (CERT-Bund/BSI WID, CSAF 2.0, CISA KEV, NVD, EPSS, OSV) & Produkt-Watchlists (F-082): legt `vulnerability_feed_sources`, `vulnerability_feed_sync_runs`, `vulnerability_advisory_products`, `vulnerability_watchlists` & `vulnerability_advisory_matches` an und seedet vorkonfigurierte Opt-in-Feeds (`is_enabled = 0`) (synchron für MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `079_create_vulnerability_scanner_connectors.sql` | Externe Schwachstellenscanner, Asset-Matching & Shadow-IT-Triage (F-083): legt `vulnerability_scanner_connectors`, `vulnerability_scan_runs`, `ci_scanner_host_mappings` & `vulnerability_unmatched_hosts` an und erweitert `vulnerability_finding_sources` um `connector_id`, `last_scan_run_id` & `is_active` (synchron für MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `080_create_vulnerability_campaigns_and_automation.sql` | Patch-Kampagnen, ITSM-Brücke, Auto-Eskalation & KI-Tasks (F-084): legt `vulnerability_campaigns`, `vulnerability_campaign_findings`, `vulnerability_itsm_links` & `vulnerability_automation_rules` an und seedet die 2 optionalen KI-Tasks `vulnerability_advisory_summary` & `vulnerability_triage_draft` (synchron für MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `081_create_vulnerability_exclusion_rules.sql` | Skalierbare Advisory-Triage & periodische Ausschlussregeln (F-085): legt `vulnerability_exclusion_rules` an, ergänzt `vulnerability_advisories.exclusion_rule_id` sowie normalisierte Gruppierungsspalten `vendor_norm`/`product_norm` (inkl. Backfill) an `vulnerability_advisory_products` (synchron für MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `082_create_vulnerability_correlation_runs.sql` | Bestands-Rekorrelation, automatische Wiedereröffnung & Ausschlussregel-Konflikterkennung (F-086): legt `vulnerability_correlation_runs` an, ergänzt `vulnerability_advisories.reopened_at`/`reopened_reason` sowie `vulnerability_exclusion_rules.conflict_detected_at`/`conflict_details` (synchron für MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `083_create_vulnerability_mitigation_templates_and_renewals.sql` | 4AP-Ausnahme-Verlängerungskette & Maßnahmen-Vorlagen (F-088): legt `vulnerability_mitigation_templates` inkl. 4 idempotenter Best-Practice-Standardvorlagen an und ergänzt `vulnerability_exceptions.renewed_from_exception_id` sowie `superseded_by_exception_id` (synchron für MySQL/MariaDB, PostgreSQL & MS SQL Server ohne Msg-1785-Kaskadenpfade) |
| `084_create_vulnerability_metric_snapshots.sql` | Mandantenisolierte historische Risiko-Trend-Snapshots (F-089): legt `vulnerability_metric_snapshots` (`UNIQUE (snapshot_date, service_center_id)`) für tägliche KPI-, SLA- & MTTR-Verläufe je Service-Center an (synchron für MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `085_widen_vulnerability_cvss_vector_columns.sql` | Bugfix CVSS-v4.0-Vektorlänge: erweitert `vulnerability_advisories.cvss_v3_vector` (von `128`) und `cvss_v4_vector` (von `160`) auf `VARCHAR(255)` / `NVARCHAR(255)`, damit vollständige CVSS-v4.0-Vektoren (174–178+ Zeichen aus NVD 2.0 / CSAF 2.0 / OSV inkl. Threat-, Environmental- & Supplemental-Metriken) verlustfrei ohne `SQLSTATE[22001]` gespeichert werden (synchron für MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `086_expand_asset_manager_role_permissions.sql` | Vollständiger RBAC-Ausbau der Rolle `asset_manager` (F-092): ergänzt idempotent 26 bestehende Berechtigungs-Slugs für SACM (Topologie, Baselines, Drifts, externe CMDB-Synchronisation & Konfliktlösung), SAM (Verträge, Lizenzen, DIN-66399-Ausmusterung), CMDB-Import/-Export (`data.cmdb.*`, `data.history.view`), `procurement.transition` sowie Basis-Self-Service (synchron für MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `087_add_service_center_teamlead_scope.sql` | Service-Center-gebundene Teamlead-Steuerung (F-095, Option A „Fähigkeit × Mandat“): ergänzt `service_center_users.member_role`, `service_center_groups.member_role` (`agent` \| `lead`, inkl. Indizes `idx_scu_center_role`, `idx_scg_center_role`) sowie `ldap_group_mappings.target_member_role` und überführt bestehende `teamlead`-Zuordnungen idempotent als `'lead'` (synchron für MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `088_irm_provisioning_connectors_and_queue_tickets.sql` | Anwendungs-Provisionierungs-Konnektoren & Queue-Ticket-Verlinkung (F-100): legt `irm_provisioning_connectors` (URL, HTTP-Methode, Auth-Typ, verschlüsseltes Secret, Timeout, Teststatus, optionale CI-Bindung) an und ergänzt `irm_entitlements.provisioning_connector_id` sowie `irm_provisioning_queue.manual_ticket_id` inkl. Fremdschlüsseln und Indizes (synchron für MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `089_create_irm_certification_schedules.sql` | Periodischer IRM-Rezertifizierungs-Turnus je Anwendung/CI (F-105): legt `irm_certification_schedules` (1:1 je CI via `UNIQUE(ci_id)` mit `interval_type`, `campaign_type`, festem Anker-Stichtag `next_due_date`, optionalem `default_reviewer_id`, `deadline_days_override`, `auto_start_on_fresh_snapshot`, Abschluss- & Blocker-Metadaten) an und ergänzt `irm_certification_campaigns` um `trigger_source`, `scheduled_due_date` und `completed_at` (synchron für MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `090_add_combined_certification_and_access_control.sql` | Zweistufige Kombi-Rezertifizierung (`Soll-Soll + Soll-Ist`), CI-Berechtigungssystem-Klassifikation & Soll-Nacherfassung (F-106): ergänzt `configuration_items.access_control_status` (`unknown`/`yes`/`no` mit Backfill bestehender IRM-CIs auf `yes`), erweitert `irm_certification_campaigns` (`campaign_type` inkl. `combined`, `current_phase`, `phase1_completed_at`, `phase1_completed_by`, `zero_soll_justification`) sowie `irm_certification_items` (`review_phase`, `is_auto_resolved`, `is_captured_in_review`) (synchron für MySQL/MariaDB, PostgreSQL & MS SQL Server) |

---

## 6. Domänenmodell & ITIL-Fachmodule

### 6.1 Ticketing-Kern & State Machine
Das Ticket-Modul (`App\Services\TicketService`, `App\Services\TicketStateMachine`) implementiert den ITIL-v4-Lebenszyklus:
* **Ticket-Typen:** `incident` (Störung), `service_request` (Serviceanfrage), `problem` (Problem); Änderungen (Changes) werden seit F-071 eigenständig in der Domäne `changes` geführt. `TicketRepository` filtert Ticket-Abfragen zusätzlich strikt auf gültige `TicketType`-Enum-Werte, um HTTP 500 durch etwaige Altlasten vor Anwendung von Migration `070` auszuschließen.
* **State Machine (`App\Services\TicketStateMachine`, `App\Enums\StateMachineMode`, `App\DTOs\TicketStateMachineConfigDto`, F-036, F-099):** Kontrolliert erlaubte Statusübergänge rollenbasiert und unterstützt zwei unter **Service-Konfiguration → Ticket-Statusübergänge** (`/admin/transitions`, kompatibler Alias `/admin/settings?tab=transitions`) umschaltbare Modi:
  * **Striktes ITIL-v4-Regelwerk (`StateMachineMode::ITIL` – Standard):** Phasenweises Übergangsmodell (ein Ticket in `new` muss zuerst nach `assigned` oder `in_progress` wechseln, bevor `pending_customer`, `pending_vendor` oder `closed` erlaubt sind; `closed` ist Endstatus).
  * **Individuelles Übergangsmodell (`StateMachineMode::CUSTOM`):** Frei konfigurierbare Übergangs-Matrix in `system_settings` (`ticket.state_machine.*`) für IT-Personal (`agent`, `teamlead`, `asset_manager`, `admin`) sowie für Melder (`requester`) inkl. 1-Klick-Presets (*Praxis / KMU (Flexibel)* via `getFlexibleDefaultStaffTransitions()` und *ITIL-Standard* via `getItilDefaultStaffTransitions()`). Die Rolle `revisor` bleibt als Sicherheitsinvariante in jedem Modus strikt schreibgeschützt (`allowedNextStatuses` liefert `[]`).
* **Pflichtfeldprüfung bei Statusübergängen:** Der Übergang zu `resolved` oder `closed` erzwingt im Standard die Angabe eines substanziellen Lösungstextes (`resolution_summary`), der Wechsel nach `pending_customer`/`pending_vendor` sowie das Wiedereröffnen (`Reopen`) aus `resolved`/`closed` erzwingt einen Kommentar (`comment`). Im Modus `custom` sind diese drei Pflichtfeld-Regeln (`require_resolution_summary`, `require_pending_comment`, `require_reopen_comment`) individuell steuerbar. Beim Wiedereröffnen eines gelösten oder geschlossenen Tickets setzt `TicketService::changeStatus()` die Zeitstempel `resolved_at` und `closed_at` automatisch zurück.
* **SLA-Pause-Status:** Bei `pending_customer` und `pending_vendor` wird die SLA-Uhr automatisch angehalten und ein Eintrag in `sla_pauses` erzeugt.
* **Agent Collision Detection (`App\Controllers\Api\CollisionController`, F-078):** Erkennt über Heartbeats in `ticket_locks`, wenn mehrere Agenten gleichzeitig an demselben Ticket arbeiten oder die Ticket-Version veraltet ist, und blendet die Hinweise in einem am oberen Scroll-Rand mitlaufenden Container (`.ticket-live-alerts-sticky`) in Echtzeit ein.
* **Ergonomische 1-Zeilen-Aktionsleiste, mitlaufende Seitenleiste & Redundanzabbau (F-023 / F-078):** Die Ticket-Detailansicht (`views/tickets/show.php`) nutzt einen auf Ticketnummer, Status und Titel reduzierten Kopf (ohne doppelte Typ-/Prioritäts-/Versions-Badges und ohne SLA-Pausen-Infobox), eine mitlaufende rechte Seitenleiste (`.ticket-detail-sidebar` mit eigenem Überhöhen-Scrollbereich, *Fristen*-Kopf mit Ticket-Status + kompaktem SLA-Badge sowie konsolidierter Karte *„Eskalation & Verknüpfungen“* für Broadcasts, Problem-RCA und Major Incidents) und eine einzeilige Sticky Action Bar (`.ticket-sticky-bar`) mit Status-Primärfokus links sowie 1-Klick-*„Mir zuweisen“* und einheitlichen Drawer-Panels (*Status-Details*, *Zuweisen*, *Hinzuziehen*, *Genehmigung*, *Center wechseln*, *Makro* via `ticket_actions.js` & `ticket_collaboration.js`, `Escape`-Schließen) rechts.
* **Ticket-Kollaboration (Zuarbeiten) & Ad-hoc-Genehmigungen mit Quorum (F-077):**
  * **Hinzuziehen ohne Transfer (`TicketCollaborationService`, `TicketCollaborationRepository`):** Bearbeiter des federführenden Service-Centers (`ticket.collaborate`) können aktive Benutzer (inkl. Nicht-Staff-Fachexperten, jedoch niemals den Melder), Custom Groups, LDAP-Gruppen, IRM-Stellen und andere Service-Center über `POST /tickets/{id}/collaborations` zur Zuarbeit einladen (`open` → `completed` / `removed`). Aktiv Hinzugezogene erhalten Lesezugriff inkl. interner Notizen/Anhänge, dürfen ausschließlich interne Kommentare/Anhänge ergänzen und ihre Zuarbeit abschließen (`POST /tickets/{id}/collaborations/{collaborationId}/complete`); beim Entfernen (`POST /tickets/{id}/collaborations/{collaborationId}/remove`) erlischt der Sonderzugriff sofort. Offene Zuarbeiten blockieren den Ticket-Abschluss nicht; Melder sehen lediglich einen neutralen Statushinweis ohne interne Fragestellung.
  * **Ad-hoc-Genehmigungen zur Laufzeit (`ApprovalWorkflowService`, `CmdbRepository`):** Über `POST /tickets/{id}/approvals/request` (`ticket.approval.request`) lassen sich auf Incidents und Service Requests unabhängige Ad-hoc-Genehmigungen bei Personen (inkl. explizitem & persönlichem Stellvertreter), ServiceAnker-Gruppen, LDAP-Gruppen, IRM-Stellen oder dem aus `org_positions.supervisor_position_id` aufgelösten Vorgesetzten des Melders (`WorkflowApproverSource::IRM_SUPERVISOR`) einholen. Gruppen und IRM-Stellen unterstützen ein wählbares Mehr-Augen-Quorum (`required_approvals_count = 1..10`) mit Einzelstimmenprotokoll (`ticket_approval_votes`), Verbot von Doppelabstimmungen und sofortigem Veto bei Ablehnung (ohne Abbruch unabhängiger Vorlagen-DAG-Schritte). Eine doppelte 4AP-Selbstgenehmigungssperre schließt sowohl Melder als auch anfordernden Bearbeiter (auch als `admin`) aus; offene Genehmigungen erzwingen eine harte Abschlusssperre gegen `RESOLVED`/`CLOSED` (ohne SLA-Pause) und können begründet storniert werden (`POST /tickets/{id}/approvals/{approvalId}/cancel`, `ApprovalStatus::CANCELLED`). Bei vertraulichen Service-Centern erzwingen beide Funktionen eine ausdrückliche Bestätigung (`confidential_acknowledged = 1`) samt Audit-Eintrag.
  * **Auffindbarkeit & Benachrichtigungen:** Schnellfilter *„Hinzugezogen / Zuarbeiten“* (`involvement=collaborations`) und *„Offene Genehmigungen“* (`involvement=pending_approvals`) auf `/tickets`, Handlungs-Kachel auf `/dashboard`, persönliches Fokusbanner auf `/tickets/{id}` sowie 4 lokalisierte System-E-Mail-Vorlagen (`ticket.collaborator_added`, `ticket.collaborator_completed`, `approval.requested`, `approval.decided` via `QueueNotificationMailListener` + `NotificationPreferenceService`).
* **Strikte Genehmigungs-Autorisierung & 4AP-Sonderrecht `approval.override` (F-079):** Über alle vier Genehmigungsdomänen (Tickets/Service Requests, Change Management/CAB, Anwendungsbeschaffung/Prüf-Gates und IRM-Rezertifizierungen) dürfen Genehmigungen ausschließlich von der explizit zugewiesenen Person, Gruppe, Rolle, IRM-Stelle oder deren aktiven Stellvertretern (`user_deputies` für Personen und IRM-Stellen, inkl. harmonisierter Entscheidungsrouten ohne blockierendes `can:*`-Gate für Stellvertreter) entschieden werden. Pauschal-Overrides für Administratoren, `teamlead`, `procurement.manage`, `procurement.gate.decide` sowie IRM-Fallbacks auf `admin` (nun `teamlead`/`approver`) wurden vollständig entfernt. Für begründete Ausnahmefälle steht das neue, standardmäßig **keiner** Rolle zugewiesene Sonderrecht `approval.override` (`Session::STRICT_PERMISSIONS` ohne Admin-Wildcard, `RoleService::DUAL_CONTROL_PERMISSIONS` mit nicht entfernbarer 4AP-Pflicht) bereit: Jede Entscheidung über `approval.override` erzwingt eine **Pflichtbegründung**, wahrt strikt Selbstgenehmigungssperren und die Isolation vertraulicher Service-Center, zählt in Mehr-Augen-Quoren exakt als eine reguläre Einzelstimme, flutet persönliche Genehmigungslisten nicht und wird über `is_override = 1`, `decision_mode = 'override'` im Audit-Log sowie ein dediziertes UI-Badge transparent ausgewiesen.
* **Einklappbarer Ticket-Verlauf & Fokus auf letzte Nachricht (F-026):** Sämtliche Verlaufseinträge in `views/tickets/show.php` nutzen das native HTML5-Element `<details class="comment-card comment-collapsible">`. Ältere Einträge sind standardmäßig eingeklappt (mit dezentem Textauszug `.comment-collapsed-preview` im Kartenkopf) und nur der neueste/letzte Eintrag ist standardmäßig geöffnet (`open`). Über `#btn-toggle-all-comments` bzw. `toggleAllTicketComments()` in `ticket_actions.js` lassen sich alle Verlaufseinträge mit einem Klick auf- oder zuklappen. Deep Links (`#comment-{id}`) klappen den Zielkommentar automatisch auf.
* **Standardisiertes Ticketnummern-Schema (F-025):** Ticketnummern werden über `TicketRepository::nextTicketNumber()` tagesaktuell und atomar nach einheitlichem Schema generiert:
  * **Service Requests:** `SRQ#YYYY-MM-DD-lfd.Nummer` (z. B. `SRQ#2026-10-27-0001`)
  * **Incidents:** `INC#YYYY-MM-DD-lfd.Nummer` (z. B. `INC#2026-10-27-0001`)
  * **Changes:** `CHG#YYYY-MM-DD-lfd.Nummer` (z. B. `CHG#2026-10-27-0001`)
  * **IRM-Aufträge:** `IRM#YYYY-MM-DD-lfd.Nummer` (z. B. `IRM#2026-10-27-0001`)
  * **Problems:** `PRB#YYYY-MM-DD-lfd.Nummer` (z. B. `PRB#2026-10-27-0001`)
  Das E-Mail-Parsing (`ImapIngestService`) erkennt eingehende Betreff-Tags sowohl im neuen Format (`[PREFIX#YYYY-MM-DD-...]`) als auch im historischen Format (`[PREFIX-YYYY-...]`).

### 6.2 Netto-SLA & Feiertagskalender
Der `SlaCalculatorService` errechnet Reaktions- und Lösungsfristen nach strikten Netto-Arbeitszeiten:
* **Geschäftszeiten-Profile:** Definierbare Arbeitszeiten je Wochentag (z. B. Mo–Fr 08:00–17:00).
* **Feiertagskalender:** Regionale Feiertage werden über `sla_holidays` erfasst und von der SLA-Laufzeit abgezogen.
* **Dynamische Pausen-Kompensation:** Phasen in `pending_customer` verlängern das berechnete SLA-Fälligkeitsdatum (`due_at`) exakt um die Dauer der Pause.
* **Eskalationswarnung:** Automatische Schwellenwert-Erkennung (z. B. bei 75% verstrichener Frist) für proaktive Benachrichtigungen.

### 6.3 Enterprise Change Management (ECM), Approval-Workflows & Stellvertreter
Das Change- und Genehmigungs-Management (`App\Services\ChangeManagementService`, `App\Services\ApprovalWorkflowService`, `App\Services\UserDeputyService`, F-039) bildet mehrstufige, DAG-basierte Freigaben für Service Requests, Changes und administrative Vorgänge ab:
* **Erweiterte Genehmiger-Quellen (`App\Enums\WorkflowApproverSource`):** Neben statischen Rollen (`role`) und Einzelbenutzern (`user`) können Genehmigungsschritte flexibel an organisatorische Stellen aus dem IRM (`irm_position`, `org_positions`), ServiceAnker-Berechtigungsgruppen (`custom_group`, `custom_groups`) oder aus dem LDAP importierte Sicherheitsgruppen (`ldap_group`, `ldap_group_mappings`) gebunden werden.
* **Dynamische Stellvertreter-Regelung (Dual-Modus):**
  * *Schrittbezogener Stellvertreter:* Direkte Hinterlegung eines expliziten Vertreters (`deputy_user_id`) im Workflow-Schritt (besonders relevant bei Einzelpersonen-Zuweisung).
  * *Persönliche / Profilbasierte Stellvertretung (`user_deputies`, `App\Services\UserDeputyService`):* Jeder Anwender kann unter `/profile/deputies` zeitlich befristete oder dauerhafte Vertreter mit automatischer Aktivitätssteuerung hinterlegen.
* **Revisionssicheres Entscheider-Tracking:** Bei Freigabe oder Ablehnung durch einen Vertreter verbleibt `approver_id` beim primär Verantwortlichen, während der tatsächlich Handelnde unveränderbar in `decided_by_user_id` festgehalten und im Audit-Log (`ticket_approval_decided`) mit `is_deputy_decision = true` und `deputy_type` historisiert wird.
* **Change Advisory Board (CAB):** Konfigurierbare Genehmigungsgremien mit Schwellenwert-Logik (Einstimmig, Mehrheit, Mindeststimmen).
* **Phasen-Workflow (`App\Enums\ChangePhase`):** `submitted` $\rightarrow$ `cab_review` $\rightarrow$ `scheduled` $\rightarrow$ `implementing` $\rightarrow$ `pir_review` $\rightarrow$ `completed` (sowie `rejected` / `cancelled`).
* **Notfall-Änderungen (Emergency Changes):** Erlauben beschleunigte Genehmigungspfade (z. B. Emergency CAB) mit nachträglicher Revisionsprüfung.
* **PIR (Post-Implementation Review):** Verpflichtende Dokumentation des Implementierungserfolgs und aufgetretener Zwischenfälle vor dem endgültigen Abschluss.

### 6.4 CMDB / Asset-Tracking & Auto-Discovery
Das CMDB-Modul (`App\Services\CmdbService`, `App\Services\CmdbDiscoveryService`, `App\Services\AssetLabelService`) verwaltet IT-Assets und Beziehungen:
* **Configuration Items (CIs):** Hardware, Software, Services, Lizenzen mit Status, Kritikalität, Seriennummer, Position und Verantwortlichkeiten.
* **Beziehungsmodell:** Bidirektionale Verknüpfungen (z. B. `runs_on`, `depends_on`, `connected_to`) zur Visualisierung von Abhängigkeiten und Auswirkungsanalysen.
* **Auto-Discovery API (`POST /api/v1/cmdb/ingest`):** Authentifizierter Endpunkt (`CmdbDiscoveryApiController`) für Netzwerk-Scanner und Ingest-Agenten. Unterstützt Upsert-Logik basierend auf MAC-Adresse, Seriennummer oder UUID.
* **QR-Codes & Asset-Labels:** On-the-Fly-Generierung von QR-Codes für mobile Inventur und Druckoptimierte PDF/SVG-Etiketten.
* **Dynamische CI-Typ-Vorlagen:** Benutzerdefinierte JSON-Attribut-Schemas je CI-Klasse (`App\Repositories\CmdbTypeTemplateRepository`).
* **Service Configuration Management (SACM, F-043):**
  * **Configuration Baselines (`ci_baselines`, `ci_baseline_items`):** Revisionssicheres Einfrieren freigegebener Soll-Zustände (`CiBaselineService`) für Services oder CI-Verbünde inkl. Versionierung (`draft`, `active`, `superseded`) und Side-by-Side Diff-Engine gegen den Live-Bestand.
  * **Drift Detection Engine (`ci_drifts`, `CiDriftDetectionService`):** Automatisierter Abgleich eingehender Discovery-Scanner-Daten und manueller Änderungen gegen aktive Baselines; Erkennung unautorisierter Abweichungen (*Unauthorized Changes*) mit 1-Klick-Aktionen zur Soll-Übernahme oder Rückabwicklung.
  * **Interaktiver Topologie- & Blast-Radius-Graph (`CiTopologyService`, `SacmController`):** Native SVG-basierte Graphen-Visualisierung mit rekursiver Kaskadenanalyse zur Ermittlung gefährdeter übergeordneter Business Services und SLAs im Störungsfall.
  * **Configuration Health & Policies (`ci_policy_rules`, `ci_policy_violations`, `CiPolicyEvaluationService`):** Automatisiertes Regelwerk (`missing_owner`, `missing_relationship`, `unlinked_contract`, `lifecycle_stale`) mit Severity-Dashboard und CLI-Runner (`cli/cron_sacm_policy_audit.php`).
  * **Change-Attribut-Synchronisation (`ci_change_attributes`, `CiChangeExecutionService`):** Erfassung geplanter Zielwerte im Change-Ticket und atomare Übernahme in die CMDB bei Change-Abschluss.

### 6.5 Identity & Rights Management (IRM)
Das IRM-Modul (`App\Services\IrmService`, `App\Services\IrmTargetSystemService`, `App\Services\IrmLifecycleService`, `App\Services\IrmCertificationScheduleService`, `App\Services\IrmProvisioningService`, `App\Services\IrmProvisioningConnectorService`) und seine spezialisierten Controller unter `App\Controllers\Irm\` (`AccessRequestController`, `CertificationController`, `EntitlementController`, `PositionController`, `ProvisioningConnectorController`, `ProvisioningQueueController`, `TargetSystemImportController`) dienen dem Berechtigungsmanagement und der Compliance:
* **Zielsysteme, Berechtigungskatalog & Anwendungs-Provisionierungs-Konnektoren (`EntitlementController`, `ProvisioningConnectorController`, `/irm/entitlements`, `/irm/entitlements/connectors`, F-100):** Abbildung externer Systeme (Active Directory, SAP, Entra ID, Jira etc.) als CIs in der CMDB, Verwaltung und Bearbeitung feingranularer Berechtigungen (`IrmEntitlement`) sowie zentrales Konnektor-Management für anwendungsbezogene oder globale Provisionierungs-Webhooks (Bearer, API-Key-Header, HMAC-SHA256) inkl. `Crypto::encrypt()`-Secret-Speicherung, Anti-Credential-Rebinding, SSRF-/TLS-Härtung (`UrlSafetyValidator`), Live-Verbindungstest und Read-only-Anzeige mit Direktlink an der CMDB-CI-Detailseite (`/cmdb/{id}`) sowie Querverweis in `/admin/webhooks`.
* **Organisationspositionen, JML-Lebenszyklus & Rollen (`PositionController`, `/irm/positions` bzw. `/admin/settings/positions`, F-058, F-099, F-100, F-103):** Abbildung von Stellenbeschreibungen, Vorgesetzten-Hierarchie (`supervisor_position_id`) und vollständiger Stellenbesetzungs-Lebenszyklus (`user_positions`: **Joiner** `POST .../assign`, **Mover** `POST .../mover` & `POST .../{id}/mover` via `MoveUserPositionDto`, **Einzelstellen-Beendigung** `POST .../{id}/end-assignment` via `EndUserPositionDto` sowie **Leaver** `POST .../leaver` & `POST .../{id}/leaver` via `ProcessUserDepartureDto` mit optionaler Konto-Deaktivierung unter striktem `user.manage`-, System-Admin-, Selbst-, Min-2-Admin-Lockout- und DemoMode-Schutz sowie inklusiver `valid_until`-Tagessemantik auf `effective_date - 1 Tag`). Bei aktivem IRM-Modul stehen im Stellen-Sollkonzept (`/irm/positions/{id}`) ein clientseitiger Anwendungsfilter mit Auswahlzähler, ein server- und UI-seitig erzwungener Pflichtkommentar sowie die revisionssichere Änderungshistorie aus `audit_logs` zur Verfügung; Joiner-, Mover-, Beendigungs- und Leaver-Vorgänge berechnen automatisch das Soll-Delta und reihen `GRANT`/`REVOKE`-Jobs in `irm_provisioning_queue` ein (`evaluateSollEntitlements: true`). Ist das IRM-Modul deaktiviert, wandert die Pflege der Stellen und des organisatorischen JML-Lebenszyklus nahtlos als eigenständige Ansicht unter **Benutzer & Zugriff → Organisatorische Stellen** (`/admin/settings/positions` sowie `/admin/settings/positions/{id}`, Alias `/admin/settings?tab=positions`, ohne Sollkonzept-Auswertung).
* **Antragswesen & Zugriffsübersichten (`AccessRequestController`, `/irm/request`, `/irm/request/recipient-entitlements`, `/irm/my-access`, `/irm/team-access`, F-100, F-104):** Empfänger-geführter Berechtigungsantrag (*1. Berechtigungsempfänger → 2. Anwendung / System → 3. Berechtigung / Rolle → 4. Gültigkeitsdauer → 5. Begründung inkl. bedingter Sonderrechts-Begründung*) mit CI-Filterung auf aktive Berechtigungen, dynamischer Bestandsabfrage via `GET /irm/request/recipient-entitlements` (`IrmService::getRecipientEntitlementStatuses()`, `IrmRepository::{findPendingPositionEntitlementIds,findActiveOrPendingEntitlementStatusesForUser}` ohne `JSON_EXTRACT`), ausgegrauten voll abgedeckten Anwendungen in Schritt 2, `<optgroup>`-Trennung verfügbarer vs. bereits im Sollkonzept enthaltener, aktiver oder laufend beantragter Rechte in Schritt 3, synchronem Fail-Closed-Duplikatsschutz in `IrmService::requestEntitlement()` sowie Selbstauskunfts- und Team-Übersichten.
* **Soll-Ist-Abgleich & Zielsystem-Snapshots (`TargetSystemImportController`, `/irm/actual-entitlements`, F-051, F-100):** Import von Zielsystem-Snapshots über anleg- und editierbare Mapping-Vorlagen (`/irm/actual-entitlements/templates`), Erkennung von unberechtigten Rechten (Shadow Access) und verwaisten Konten (Orphans) sowie Erzeugung von Bereinigungs- und Rezertifizierungsaufträgen.
* **Rezertifizierungskampagnen, Kombi-Phasen, Soll-Nacherfassung, Turnus-Planung (`CertificationController`, `IrmCertificationScheduleService`, `CmdbController::updateAccessControl()`, `/irm/certification`, F-105, F-106) & Provisioning-Queue (`ProvisioningQueueController`, `/irm/queue`, F-100):** Regelmäßige Soll-Soll-, Soll-Ist- und zweistufige Kombi-Überprüfungen (`IrmCampaignType::COMBINED`, Phase 1 Soll-Soll → Phase 2 Soll-Ist mit automatischer Konform-Übernahme, zeitstempel-intelligenter Entzugs-Erkennung, 0-Abweichungen-Auto-Abschluss, eingefrorenem Phase-1-Protokoll & gemeinsamem Phasen-CSV-Export) inkl. gebündelter Sammelentscheidung, direkter Soll-Nacherfassung im Review (Stellen-Sollkonzept, Einzelperson mit `document_only`/`provision`-Modus & Kataloganlage unter strikter 4AP-Selbstbegünstigungssperre), Soll-Konzept-Pflicht mit begründetem Null-Soll-Ausweg, dreiwertiger CI-Klassifikation *Berechtigungssystem* (`CiAccessControlStatus`: `unknown`/`yes`/`no` inkl. `yes -> no`-Schutz mit Pflichtbegründung und `unknown -> yes`-Auto-Hochstufung), pro Anwendung/CI hinterlegbarem Rezertifizierungs-Turnus (quartalsweise, halbjährlich, jährlich) mit festem Kalender-Stichtag ohne Termin-Drift (`irm_certification_schedules`), Hybrid-Automatik über `cli/cron_irm_lifecycle.php`, fail-closed Prüfer-Auflösung, Pflichtbegründung bei Deaktivierung/Verschiebung nach hinten, Zwei-Tab-Planungs-Cockpit inkl. CSV-Export & CMDB-Detailkarte (`/cmdb/{id}`) sowie Überwachung, Webhook-/LDAP-Ausführung, direkte Ticket-Verlinkung (`manual_ticket_id`) und manueller Fallback für fehlgeschlagene automatische Jobs (`POST /irm/queue/{id}/convert-manual`).

### 6.6 Enterprise Service Management (ESM) & Service Center
* **Mandantenfähigkeit:** Unterteilung der Organisation in unabhängige Service-Center (z. B. IT-Service, HR, Facility Management).
* **Zuweisungsgruppen (`App\Services\CustomGroupService`):** Flexible Routing-Gruppen innerhalb der Service-Center.
* **Dynamische Servicekataloge:** Strukturierte Serviceanfrage-Formulare mit JSON-Schema-Validierung (`ServiceCatalogValidator`).

### 6.7 Knowledge Base, Smart Search & LLM-Deflection
* **Knowledge-Base Artikel:** FAQ- und Lösungsartikel mit Freigabeprozess und Schlagwortindex unter `/kb`.
* **Integrierte System-Handbücher im Knowledge-Management (/kb) & Dokumentations-Center (`DocumentationController`, `/documentation`):** Über das rollenbasierte Dokumentations-Center und die Routen `/documentation/user` bzw. `/documentation/admin` werden die Versionskontroll-Dokumente [`docs/USER_MANUAL.md`](USER_MANUAL.md), die vier modularen Zielgruppen-Leitfäden unter [`docs/user_manual/`](user_manual/) (`01_requester_guide.md`, `02_agent_guide.md`, `03_approver_guide.md`, `04_itil_specialist_guide.md`) sowie [`docs/ADMIN_MANUAL.md`](ADMIN_MANUAL.md) via [`App\Core\MarkdownHelper`](../app/Core/MarkdownHelper.php) direkt als formatierte System-Handbücher bereitgestellt. Architektur- und State-Diagramme werden hierbei durch den [`App\Core\NativeDiagramRenderer`](../app/Core/NativeDiagramRenderer.php) serverseitig als Zero-Dependency Vektor-SVGs gerendert (ohne externes Mermaid.js oder CDN).
* **Smart Search Deflection (`App\Services\SmartSearchService`, `App\Services\TicketDeflectionService`):** Schlägt dem Anwender während der Ticketerstellung automatisch relevante Artikel vor, um die Neuerstellung redundanter Tickets zu verhindern.
* **LLM-Integration (`App\Services\LlmConfigurationService`, `App\Services\AiConfigurationService`, `App\Services\TicketAiAssistantService`, `App\Services\Llm\OllamaClient`, `App\Services\Llm\AiPromptSanitizer`):** Modulare Anbindung lokaler (Ollama) oder cloudbasierter Sprachmodelle mit aufgabenspezifischen Profilen (`ai_task_configurations`) für Suche, Antwortentwürfe, Ticket-Zusammenfassungen, Triage und Wissensartikel-Entwürfe unter strikter Einhaltung der KI-Governance-Richtlinien ([`docs/ai_guidelines.md`](ai_guidelines.md)). `AiPromptSanitizer` kapselt die grenzenbewusste PII-Maskierung (E-Mail, IBAN, IPv4, Telefonnummern ohne Verfälschung von Ticket-/Change-/App-Nummern oder ISO-Daten), XML-Delimiter-Neutralisierung, das Entfernen von `<think>`-Blöcken, balancierte JSON-Extraktion sowie die Ausgabebereinigung und Prompt-Echo-Abwehr (verhindert das Caching abgeschnittener XML-Ausgaben). Tasks ohne eigene `api_url` erben konsistent Endpunkt und Provider-Protokoll (`ollama` vs. `openai_compatible`) der globalen Konfiguration (`AiConfigurationService::resolveEndpointForTask()`) bei striktem Anti-Credential-Rebinding. Das KI-Subsystem ist über das System-Modul `SystemModule::AI_ASSISTANT`, den globalen LLM-Schalter (`llm_configurations.is_enabled`) und pro Service-Center (`service_centers.ai_enabled`) im laufenden Betrieb vollständig und revisionssicher deaktivierbar; sämtliche UI-Buttons für KI-Aktionen im Ticketing (`TicketAiAssistantService::getUiAvailabilityForTicket()`) sowie in der Anwendungsbeschaffung (`AppProcurementAiAssistantService::isAiAnalysisAvailable()`) werden nur dann gerendert, wenn das KI-Modul aktiv, das jeweilige Service-Center für KI zugelassen und der zugehörige KI-Task aktiviert ist.

### 6.8 Customer Satisfaction (CSAT)
* Nach Abschluss eines Tickets erhält der Requester einen kryptografisch gehashten Einmal-Link (`App\Services\CsatService`).
* Anonyme oder namentliche Bewertung auf einer Skala (1–5 Sterne) mit optionalem Freitext-Kommentar.
* Reporting-Dashboards mit CSAT-Score, Rücklaufquote und Trendanalysen.

### 6.9 Statusseite & Wartungsmodus
* **Öffentliche & Interne Statusseite (`App\Services\StatusPageService`):** Anzeige von Systemzuständen, aktiven Vorfällen und geplanten Wartungen.
* **Wartungsmodus (`App\Services\MaintenanceModeService`):**
  * Setzen des Wartungsflags (`storage/maintenance.flag`).
  * **Drain-Guard:** CLI-Worker pausieren neue Läufe sofort kontrolliert (`cli/bootstrap_cli.php`).
  * Web-Requests regulärer Benutzer erhalten HTTP 503 mit Wartungshinweis; Administratoren können über spezifische Sessions weiterarbeiten.

### 6.10 Konfigurierbares Import-/Export-Modul
* **Export (`App\Services\ExportService`):** Export von Tickets, CIs und IRM-Daten als CSV oder JSON mit Schutz vor CSV Formula Injection.
* **Import (`App\Services\ImportService`, `App\Services\ImportExport\ImportExportRegistry`, `App\Services\ImportExport\DomainImportExportHandlerInterface`, `App\Services\ImportExport\CmdbImportExportHandler`, `App\Services\ImportExport\IrmImportExportHandler`, `App\Services\ImportExport\CsvParser`, `App\Services\ImportExport\JsonParser`, `App\Services\ImportExport\ValidationResultDto`):** CSV- und JSON-Importe mit Validierungs-Preview, konfigurierbarem Feld-Mapping und Konfliktlösungs-Strategien (`skip`, `overwrite`).

### 6.11 Problem Management & Ursachenanalyse (RCA) (F-031)
Das Problem-Management (`App\Services\ProblemService`, `App\Controllers\ProblemController`) implementiert den ITIL-v4-Standard zur nachhaltigen Vermeidung wiederkehrender Störungen und Ursachenbehebung:
* **Nummernschema & Lebenszyklus:** Generierung atomarer Nummern im Format `PRB#YYYY-MM-DD-xxxx`. Verwaltung über den `ProblemStatus`-Enum (`draft`, `under_investigation`, `workaround_found`, `known_error`, `resolved`, `closed`).
* **Root Cause Analysis (RCA) & 5-Why-Methodik:** Strukturierte Erfassung von Ursachenkategorie, Root-Cause-Beschreibung und 5-Why-Kausalketten (gespeichert als valides JSON-Array `five_whys`).
* **Workaround-Broadcasting:** Gefundene Umgehungslösungen können mit einem Klick an alle verknüpften aktiven Incidents verteilt werden (als interne oder öffentliche Notiz, optional mit Statuswechsel auf `pending_customer`).
* **Sammel-Lösung (Auto-Closing):** Bei Lösung des Problems (`resolve`) können alle verknüpften offenen Incidents atomar in derselben Transaktion mit dem finalen Lösungstext auf `resolved` gesetzt werden.
* **KEDB & Change-Verknüpfung:** 1-Klick-Überführung in die Known Error Database (KEDB) als Wissensartikel sowie Vorbelegung und Verknüpfung von Change Requests (`CHG#`) zur permanenten Störungsbeseitigung.
* **Incident- & CI-Verknüpfungen:** Bidirektionale Assoziationen zwischen Problems und Incidents (`problem_incident_links`) sowie betroffenen CIs aus der CMDB (`problem_asset_links`).
* **Modul-Governance:** Vollständige Kapselung als optionales Systemmodul (`SystemModule::PROBLEM_MANAGEMENT`), steuerbar über Admin-Dual-Control (`module.problem_management.enabled`) und `.env` (`MODULE_PROBLEM_MANAGEMENT_ENABLED`).

### 6.12 Major Incident Management (MIM) & Live-War-Room (F-033)
Das Major Incident Management (`App\Services\MajorIncidentService`, `App\Controllers\MajorIncidentController`, `App\Controllers\Api\MajorIncidentApiController`) bildet den ITIL-v4-Prozess zur Bewältigung kritischer Großstörungen (P1) ab:
* **Deklaration & P1-Orchestrierung:** Ein Incident kann mit Angabe von Business Impact, Konferenz-Bridge (MS Teams, Webex, Zoom) und Fälligkeitstakt zum Major Incident erhoben werden. Das Basis-Ticket wird automatisch auf Priorität P1 Critical gesetzt.
* **Live-War-Room:** Vollbild-Krisen-Dashboard (`/major-incidents/{id}/war-room`) mit sekundengenauer, revisionssicherer Timeline (`major_incident_timeline`), Pinning-Funktion für Meilensteine und Polling-API (`/api/major-incidents/{id}/timeline`).
* **Swarm-Krisenteam:** Dynamische Zuweisung von Spezialisten über dedizierte Rollen (`MIMResponderRole`: `COMMANDER`, `TECH_LEAD`, `COMMUNICATIONS`, `SCRIBE`) in `major_incident_responders`.
* **Multichannel-Stakeholder-Broadcast:** Taktung (15/30/60 Minuten) für Statusberichte mit automatischer Kopplung an die Status-Page (`StatusPageService`) und Webhooks an Krisen-Kanäle (`WebhookQueueService`).
* **Post-Incident Review (PIR):** Strukturierte Nachbereitung (`/major-incidents/{id}/pir`) mit automatischer MTTR- und Mitigationszeit-Berechnung, chronologischem Ablaufprotokoll und revisionssicherem Druck-/PDF-Export.
* **Modul-Governance:** Optionales Modul (`SystemModule::MAJOR_INCIDENTS`), konfigurierbar über Vier-Augen-Prinzip (`module.major_incidents.enabled`) und `.env` (`MODULE_MAJOR_INCIDENTS_ENABLED`).

### 6.13 Textbausteine (Canned Responses) & 1-Klick-Aktions-Makros (F-032)
Das Modul für Textbausteine und Aktions-Makros (`App\Services\CannedResponseService`, `App\Services\MacroExecutionService`, `App\Controllers\Admin\CannedResponseAdminController`, `App\Controllers\Admin\MacroAdminController`, `App\Controllers\Api\MacroApiController`) beschleunigt wiederkehrende Kommunikations- und Bearbeitungsschritte im Service Desk:
* **Textbausteine (`canned_responses`):** Globale oder Service-Center-spezifische Antwort- und Kommentarvorlagen mit optionalem Slash-Befehl (z. B. `/pwdreset`, `/asklogs`) und dynamischer Platzhalter-Interpolation (`{{requester.name}}`, `{{requester.first_name}}`, `{{ticket.number}}`, `{{ticket.title}}`, `{{ticket.service_center}}`, `{{agent.name}}`, `{{date.today}}`). Die `PlaceholderEngine` in `CannedResponseService::interpolate()` arbeitet in einem einzigen Durchgang (Single-Pass, kein rekursives Nachauflösen), bereinigt alle eingesetzten Werte gegen HTML-/Script-Injektionen, löst abwärtskompatible Aliase (Unterstrich-Schreibweisen wie `{{requester_name}}`, `{{ticket_number}}`, `{{agent_name}}` sowie `{{service_center.name}}`) auf, ergänzt fehlende Ticket-/Benutzerfelder fehlertolerant über Repository-Fallbacks und belässt Ticket-/Melder-Platzhalter bei kontextlosen API-Abrufen (`$ticket === null`) unberührt statt sie zu leeren.
* **1-Klick-Aktions-Makros (`ticket_macros`, `ticket_macro_actions`):** Konfigurierbare, geordnete Aktionsketten auf Basis des Backed Enums `App\Enums\MacroActionType` (`set_status`, `assign_user`, `set_priority`, `add_comment`, `send_email`, `transfer_service_center`) inklusive integrierter Platzhalter-Einfügehilfe im Makro-Modal (`views/admin/macros/index.php`, `public/assets/js/modules/admin_catalog_macros.js`).
* **Atomare Transaktionsausführung:** `MacroExecutionService::executeMacro()` führt sämtliche Schritte eines Makros in einer einzigen Datenbanktransaktion (`PDO::beginTransaction()`) aus, prüft Statuswechsel strikt gegen die `TicketStateMachine`, reiht ausgehende E-Mails transaktionssicher ein und protokolliert die Gesamtausführung in einem aggregierten `audit_logs`-Eintrag (`action = 'macro_executed'`). Schlägt ein beliebiger Einzelschritt fehl, erfolgt ein vollständiger Rollback aller vorherigen Schritte.
* **Modul-Governance:** Optionales Systemmodul (`SystemModule::CANNED_RESPONSES_MACROS`), steuerbar über das Vier-Augen-Prinzip (`module.canned_responses_macros.enabled`) und `.env` (`MODULE_CANNED_RESPONSES_MACROS_ENABLED`).

### 6.14 IT-Vertragsmanagement & Software-Lizenz-Compliance (SAM, F-035)
Das Modul für Vertragsmanagement und Lizenz-Compliance (`App\Services\ContractService`, `App\Services\LicenseComplianceService`, `App\Services\AssetDisposalService`, `App\Controllers\ContractController`, `App\Controllers\LicenseController`) erweitert die CMDB um kaufmännische, rechtliche und revisionssichere ITAM-Funktionen:
* **Vertragsverwaltung (`contracts`, `contract_asset_links`):** Strukturierte Erfassung von Wartungs-, Leasing-, SaaS- und Supportvereinbarungen mit Kostenstellen, Zahlungsintervallen, Laufzeiten, Kündigungsfristen (`cancellation_period_days`) und automatischer Fristenberechnung (`getCancellationDeadline()`, Ampel-Status rot/gelb/grün). CIs aus der CMDB können 1..n mit Verträgen verknüpft werden.
* **Automatischer Fristen-Monitor (`cli/cron_contract_monitor.php`):** Tägliche Prüfung aktiver Verträge auf herannahende Kündigungsstichtage (90, 60 und 30 Tage Vorwarnung) mit automatischer Einreihung von Benachrichtigungen in die `mail_queue` und Audit-Logging.
* **Software-Lizenz-Compliance (`software_licenses`, `license_assignments`):** Verwaltung von Softwarepools nach Lizenzmodellen (`named_user`, `device`, `per_core`, `site_enterprise`). Der Soll-Ist-Abgleich (`calculateComplianceQuotient()`, `getComplianceOverview()`) berechnet den Auslastungsquotienten, visualisiert Kennzahlen im SAM-Dashboard und schlägt bei Unterlizenzierung (`assigned > total_quantity`) Alarm.
* **DIN 66399 Entsorgungsnachweis (`asset_disposals`):** Bei der Ausmusterung von Endgeräten und Datenträgern wird der CI-Status irreversibel auf `decommissioned` gesetzt und ein amtliches Vernichtungszertifikat mit Sicherheitsstufe (z. B. `H-5`), Fachbetrieb und Datum revisionssicher im Audit-Trail hinterlegt.
* **Modul-Governance:** Optionales Modul (`SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT`), steuerbar über das Vier-Augen-Prinzip (`module.contract_and_license_management.enabled`) und `.env` (`MODULE_CONTRACT_AND_LICENSE_MANAGEMENT_ENABLED`).

### 6.15 Anwendungsbeschaffung & Software-Onboarding (F-046, F-047, F-048, F-049, F-050, F-052, F-053, F-055, F-063)
Das Modul für Anwendungsbeschaffung und Software-Onboarding (`App\Services\AppProcurementService`, `App\Services\AppProcurementBlueprintService`, `App\Services\AppProcurementTestService`, `App\Services\AppProcurementAiAssistantService`, `App\Services\AppProcurementPdfService`, `App\Controllers\AppProcurementController`, `App\Controllers\ProcurementReportingController`, `App\Controllers\Admin\AppProcurementBlueprintController`) digitalisiert den unternehmensweiten Freigabeprozess von Softwarelösungen (SaaS, On-Premise, Cloud-PaaS). Sämtliche Oberflächeninteraktionen im Frontend werden vollständig inline-JS-frei über die modularen ES6-Komponenten `public/assets/js/modules/procurement.js` (Filterleisten, 4-Schritt-Assistent, KI-Vorbefüllung, Dossier-Dialoge und QS-Testmatrix) sowie `public/assets/js/modules/procurement_blueprint_designer.js` (visueller Blueprint-, Bedingungs- und DAG-Designer inklusive bidirektionalem JSON-Editor, farbkodierter Phasen-/Gate-Karten, `WeakSet`-gestütztem Ein-/Ausklappen sowie sticky Strukturübersicht mit kombiniertem `.app-scroll-area`-Scrollspy und Fokus-Tracking gemäß `F-063`) und semantische CSS-Komponenten (`public/assets/css/components.css`) gemäß `docs/gui_guidelines.md` bereitgestellt:
* **Prozess-Blueprints & DAG-Orchestrierung:** Versionierbare Beschaffungs-Blueprints (`app_procurement_blueprints`) mit phasenweiser Gliederung und gerichteten azyklischen Gate-Abhängigkeiten (DAG). Prüf-Gates können bedingt ausgeführt (`condition`), parallel geschaltet oder mit Quorum/Vier-Augen-Prinzip versehen werden. Als Zuständigkeitstypen (`assignee_type`) werden `role`, `service_center`, `position`, `user` sowie `requester` (dynamische Zuweisung an den Antragsteller) unterstützt. Formular- und Checklisten-Schemata bieten die Feldtypen Text (`text`), Textbereich (`textarea`), Zahl (`number`), Datum (`date`) und Auswahlliste (`select`).
* **Service-Center-Einschränkung & Pflichtfeld-Kopplung (F-050):**
  * **Pflichtfeld Standard-Service-Center:** Jeder Blueprint erfordert zwingend ein federführendes Standard-Service-Center (`default_service_center_id`).
  * **Whitelist zulässiger Service-Center:** Über eine Checkbox-Matrix (`allowed_service_center_ids_json`) legen Administratoren im Blueprint-Designer fest, welche Service-Center für den jeweiligen Beschaffungsprozess autorisiert sind. Das Standard-Service-Center muss zwingend aus dieser Menge stammen (dynamisch synchronisiert).
  * **Geführte Antragserstellung:** Ist genau 1 Service-Center freigegeben, wird dieses im Antragsformular automatisch fest fixiert und schreibgeschützt angezeigt; bei mehreren freigegebenen Service-Centern steht ein gefiltertes Dropdown mit Vorbelegung zur Verfügung. Im Governance-Schema-Editor ist das Feld `service_center_id` gegen Entfernen und Deaktivieren gesperrt. Serverseitig wird jede Einreichung strikt gegen die Blueprint-Whitelist validiert.
* **Ergonomischer 4-Schritt-Antragsassistent mit Entwurfs-Wiederaufnahme:**
  * Dedizierter Blueprint-Auswahlbildschirm (`/app-procurement/create`) mit Blueprint-Karten, Phasen- und Gate-Übersichten.
  * Schritt 1: Stammdaten (mit optionaler, im Standard eingeklappter KI-Dokumentenanalyse) mit automatischer Vorbelegung des im Blueprint hinterlegten federführenden Service-Centers als Pflichtfeld.
  * Schritt 2: Verantwortlichkeiten, Mengengerüst & Budget. Für Fach- und IT-Verantwortung haben organisatorische Stellen aus dem IRM-Modul (`OrgPosition`) Vorrang vor System-Rollen (`Role`).
  * Schritt 3: Intake-Fragebogen mit dynamischen Checklistenfeldern.
  * Schritt 4: Zusammenfassung & Abschluss mit Speichern als Entwurf (`formnovalidate`) oder verbindlicher Einreichung.
  * Entwürfe können über `/app-procurement/{id}/edit` jederzeit vollständig wiederaufgenommen, ergänzt und zwischengespeichert werden (`UpdateProcurementRequestDto`), ohne dass der Intake-Fragebogen verloren geht.
* **Neuantrag aus abgelehntem Vorgang mit Intake-Übernahme (F-049):**
  Wird ein Beschaffungsantrag in einem Prüf-Gate abgelehnt (`ProcurementStatus::REJECTED`), können der ursprüngliche Antragsteller, Administratoren und Procurement-Manager (`procurement.manage`) über die Schnellaktion *„Neuen Vorgang aus Vorlage starten“* (`POST /app-procurement/{id}/restart`, `restartFromRejected()`, `RestartProcurementFromRejectedDto`) direkt einen neuen Vorgang im Entwurfsstatus (`DRAFT`) generieren. Dabei werden alle Stammdaten, Verantwortlichkeiten, Mengengerüste, die strukturierten Antworten des Intake-Fragebogens (`intakeData`) sowie alle allgemeinen Intake-Dateianhänge (ohne Gate-Bindung) atomar in den neuen Entwurf übernommen. Über das Fremdschlüsselfeld `replaces_procurement_id` bleibt die lückenlose Nachvollziehbarkeit (Lineage) gewährleistet: Im neuen Entwurf signalisiert ein Infobanner das ablehnende Gate inklusive Ablehnungsbegründung des Vorgängers; am abgelehnten Vorgang werden alle daraus entstandenen Nachfolge-Vorgänge mit Status verlinkt.
* **Phase 0: Triage & Rollen-Zustimmung vor Prozessstart:**
  Vor Eintritt in die fachlichen Phasen durchläuft jeder Antrag eine verbindliche Phase 0 (`stage_0_triage`):
  1. *Service-Center Triage & Prozess-Freigabe (`gate_triage_sc`):* Das federführende Service-Center prüft Vollständigkeit und strategische Eignung. Eine Ablehnung beendet das Verfahren (`REJECTED`).
  2. *Zustimmung Fachverantwortung (`gate_acceptance_business_owner`):* Zugewiesen an die ausgewählte IRM-Stelle oder Fachrolle. Wird erst nach erfolgreicher Service-Center-Triage entsperrt.
  3. *Zustimmung Technische Betreuung (`gate_acceptance_technical_owner`):* Zugewiesen an die ausgewählte IT-Betriebsstelle oder Rolle. Wird parallel zur Fachverantwortung nach der Triage entsperrt.
  Erst wenn beide Verantwortlichen die Zuständigkeit verbindlich bestätigt haben, werden die Phase-1-Gates des gewählten Blueprints entsperrt.
* **KI-Dokumentenanalyse & 1-Klick Transition:** Lokale KI-Extraktion aus Produktblättern und TOMs (`AppProcurementAiAssistantService`) sowie atomare 1-Klick-Überführung nach erfolgreicher Freigabe in CMDB (`CI#`, `/cmdb/{id}`), SAM (`CTR#` `/contracts/{id}`, Lizenzpool `/licenses/{id}`) und eigenständiges Change Management (`CHG#`, `/changes/{id}`, `linked_change_id` / `Change-ID #` im PDF-Dossier gemäß `F-071`) mit kryptografisch gesiegeltem Revisions-PDF (`final_pdf_sha256`).
* **Strikte Zuständigkeitsprüfung & Quorum-Vereinfachung (F-079):** Ausschließlich die für ein Gate zugewiesene Person, Rolle, Service-Center-Einheit oder IRM-Stelle (sowie aktive Stellvertreter für Personen und IRM-Stellen) darf regulär Prüfentscheidungen oder Quorum-Stimmen abgeben; pauschale Overrides für Administratoren, `procurement.manage` und `procurement.gate.decide` sind entfernt. Übergeordnete Ausnahmefreigaben erfordern das explizit per 4AP vergebene Sonderrecht `approval.override` samt Pflichtbegründung (`is_override = 1`) unter Wahrung der Selbstfreigabe-Sperre und der Isolation vertraulicher Service-Center. Die Quorum-Stimmabgabe (`SubmitGateVoteDto`) wird zur Vermeidung von Fehlbedienungen nur bei Mehrpersonen-Quoren (`requiredApprovalsCount > 1`) eingeblendet; bei regulären Einzelprüfungen dient direkt das standardisierte Freigabe- und Auflagenformular.
* **Gate-Zuweisung & Delegation (`reassignGate()`):** Zugewiesene Prüfer können ihr Prüf-Gate im Vertretungs- oder Zuständigkeitsfall an andere Rollen, IRM-Stellen, Service-Center oder feste Benutzer übertragen. Nutzer mit der Berechtigung `procurement.gate.assign` (bzw. `procurement.manage` / `admin`) können beliebige offene Gates reallozieren (`POST /app-procurement/{id}/gates/{gateId}/reassign`, `ReassignProcurementGateDto`). Jede Neuzuweisung wird automatisch in den Aktenkommentaren und im Audit-Log (`procurement.gate.reassigned`) historisiert.
* **Test- & Qualitätssicherungs-Phase (F-047):** Nach Abschluss der Fachprüfungen (Architektur, ISB, DSB, Betriebsrat) durchläuft das Verfahren vor dem kaufmännischen Abschluss und Go-Live eine integrierte Testphase:
  * **3 parallele Testbereiche:** *Technischer Test* (`test_technical`, zuständig: federführendes Service-Center), *Fachliche Integration* (`test_functional_integration`, zuständig: Antragsteller/Fachbereich) und *Fachliche Funktion* (`test_functional_features`, zuständig: Antragsteller/Fachbereich).
  * **Strukturierte Test-Matrix (`AppProcurementTestCase`, `app_procurement_test_cases`):** Standardisierte Spaltenstruktur (*Funktion / Testfall*, *Erwartetes Verhalten*, *Testergebnis* [`pending`, `passed`, `passed_with_conditions`, `failed`], *Festgestelltes Ergebnis / Bemerkung*, *Screenshots*). Standard-Testfälle aus Blueprints werden bei Antragsanlage automatisch vorbefüllt; Tester können beliebig viele weitere Testfälle inline erfassen und bearbeiten.
  * **Screenshot-Nachweise & Clipboard-Paste (`Ctrl+V`):** Screenshots können via Dateidialog, Drag & Drop oder direkt per Zwischenablage (`Ctrl+V`) hochgeladen werden. Bilddateien werden revisionssicher mit SHA-256-Hash in `app_procurement_attachments` persistiert (über `test_case_id` verknüpft) und bieten eine Inline-Vorschau mit Lightbox.
  * **Ergonomische Test-Delegation:** Prüfer können ihr Test-Gate über ein dezidiertes Modal an beliebige fachliche Tester oder Teams delegieren (`delegateTestGate()`, `DelegateProcurementTestGateDto`), inklusive Begründung, Aktenkommentar und Audit-Trail (`procurement.gate.delegated`).
  * **Validierung & Freigabesperre:** Ein Test-Gate kann erst freigegeben werden, wenn mindestens ein Testfall dokumentiert wurde. Sobald mindestens ein Testfall im Status `failed` (Fehlgeschlagen) verbleibt, greift eine technische Freigabesperre (`ValidationException`), die auch im Web-Frontend visuell signalisiert wird.
  * **PDF-Dossier-Kapitel:** Das Freigabedossier (`AppProcurementPdfService`) enthält ein vollständiges Kapitel „Test- & Qualitätssicherungs-Protokoll“ mit tabellarischer Testmatrix und Referenzen auf alle Screenshots inklusive SHA-256-Hashes.
* **Standardisiertes PDF-Compliance- & Freigabedossier (F-052):** Das Freigabedossier (`AppProcurementPdfService`) wird lückenlos und organisationsweit einheitlich mit maximalem Detaillierungsgrad und im Corporate-Design gemäß [`docs/gui_guidelines.md`](gui_guidelines.md) (Design-Tokens `#0f172a`, `#2563eb`, `#f1f5f9`, `#e2e8f0`, semantische Status-Badges als farbige Pills, Monospace-Schrift `Courier` sowie dynamischer mehrzeiliger Zeilenumbruch mit Hanging Indent ohne Textabschneiden) erzeugt. Es umfasst stets alle 10 Kapitel (Steckbrief & TCO, Fachliche Bedarfsbegründung, alle Fachprüfungen und Gates inklusive übersprungener Prüfungen mit Bedingungsnachweis, konsolidierte Betriebsauflagen, Freigabetabelle mit Quorum-Einzelstimmen, QS-Testprotokoll, Klärungsschleifen, verknüpfte Folge-Artefakte, vollständiges Anlagenverzeichnis sowie eine chronologische Statuswechsel-Historie aus `audit_logs`). Analoge Unterschriftenzeilen entfallen vollständig zugunsten des kryptografischen SHA-256 Integritätssiegels. Redaktionelle Metadaten (Dokumententitel, Untertitel, Fußzeilentext) werden zentral unter Administration → Einstellungen (`/admin/settings?tab=procurement`) verwaltet.
* **Progressives Dossier-Layout, Intake-Konsolidierung & LIFO-Phasen-Verlagerung (F-055):**
  * **Intake-Konsolidierung:** Alle vom Antragsteller erfassten Stammdaten und Fachfragen (`intakeData`) werden direkt im oberen Dossier-Kopfbereich als einklappbare Detailkarte mit vollständigen Labels und Wertedarstellung gebündelt. Die zuvor redundante Box am Seitenende entfällt.
  * **Prioritäres Fachprüfer-Cockpit:** Das Aktions-Banner („Mein Prüf-Fokus“) wird ganz oben noch vor der Dossier-Kopfkarte platziert, um anstehende Aufgaben für den angemeldeten Prüfer unmittelbar in den Blickpunkt zu rücken.
  * **Progressive Phasen-Verlagerung:** Sobald eine Prüfphase vollständig entschieden ist (freigegeben, mit Auflagen oder abgelehnt), verlässt sie den unteren Arbeitsbereich und wandert in den Dossier-Körper des Kopfbereichs. Dort bildet sie ein chronologisches Freigabeprotokoll mit primärem Fokus auf den erfassten fachlichen Inhalten und Formularwerten sowie dezentem Prüfer-Vermerk.
  * **LIFO-Wiedereröffnungsregel (Last-In-First-Out):** Es kann immer nur die zuletzt geschlossene Phase wiedereröffnet werden (`reopenGate()`). Bei Wiedereröffnung wandert die Phase sofort automatisch aus dem oberen Dossierbereich zurück nach unten in den aktiven Arbeitsbereich; nachgelagerte Gates werden automatisch wieder gesperrt (`ProcurementGateStatus::LOCKED`).
  * **Konsolidierter Kommunikationsbereich:** Allgemeine Verfahrenskommunikation und dokumentierte Rückfragen (Klärungsschleifen mit Netto-SLA-Pausierung) werden am Seitenende in einem zusammenhängenden Kommunikationsbereich vereint.
* **Procurement-SLAs, Stakeholder-Zeittracking & Prozess-Reporting (F-053):**
  * **Hierarchische SLA-Definition:** Blueprint-Gesamtziel (`target_completion_days`) unter Anbindung des flexiblen SLA-Profils (`sla_profile_id`, Arbeitszeiten/Feiertagskalender via `SlaCalculatorService`) sowie granulare Gate-Ziellaufzeiten (`target_duration_days`).
  * **Stopwatch-Pausensteuerung (`AppProcurementSlaService`, `app_procurement_sla_pauses`):** Automatische Unterbrechung der SLA-Fristmessung bei Klärungsschleifen (`clarification_requested`) und Antragsteller-Gates (`applicant_task`). Revisionssichere Persistierung sämtlicher Pausenintervalle und Nachverfolgung kumulierter Liegezeiten beim Antragsteller (`total_applicant_wait_minutes`).
  * **Transparenz ohne Schuldzuweisung:** Prüfer sehen in aktiven Gates ihren individuellen Friststatus, Netto-Bearbeitungszeiten sowie bei Überschreitung einen aggregierten Überziehungs-Hinweis über die Verzögerungen aller anderen Stakeholder (ohne namentliche Schuldzuweisung).
  * **Mehrstufige Eskalation & Cronjob (`cli/cron_procurement_sla_check.php`):** Zyklische Fristenüberprüfung alle 15 Minuten mit automatischer Versendung von Eskalations-E-Mails (Stufe 1: 80% Vorwarnung, Stufe 2: 100% SLA-Bruch, Stufe 3: +2 Tage kritisch an Prozess-Verantwortliche).
  * **Prozessmanagement-Reporting (`AppProcurementReportingService`, `ProcurementReportingController`):** Zentrales Dashboard (`/app-procurement/reporting`) mit KPI-Karten (Netto-Durchlaufzeiten, SLA-Einhaltungsquoten, Liegezeiten), Engpass-Analyse nach Gates/Fachbereichen, Blueprint-Vergleichen inkl. chronologischer Prüfschritt-Detailanalyse (`/app-procurement/reporting/blueprint/{id}`) und formatiertem CSV-Export (`procurement.reporting`).
* **Modul-Governance:** Vollständig konfigurierbares Modul (`SystemModule::APP_PROCUREMENT`, `module.app_procurement.enabled`, `MODULE_APP_PROCUREMENT_ENABLED`).

### 6.16 Globales Corporate-Design, Farbschemata & Darstellungsmodi (F-061, F-062)
Die visuelle Ausgestaltung der Plattform kombiniert ein global vom Administrator definiertes Corporate-Farbschema (`F-062`) mit einer individuellen Helligkeitspräferenz je Endanwender (`F-061`):
* **Globales Farbschema (`App\Services\ColorSchemeService`, `App\Enums\ColorScheme`, `App\DTOs\AppearanceSettingsDto`, `App\DTOs\SaveAppearanceSettingsDto`):**
  * Unter `/admin/settings?tab=appearance` (`SystemSettingsController::saveAppearance`, `POST /admin/settings/appearance`) wählt der Administrator instanzweit zwischen sechs kuratierten, auf WCAG 2.1 AA abgestimmten Enterprise-Paletten (`blue`, `teal`, `emerald`, `indigo`, `amber`, `slate`) oder dem Modus `custom` (*Eigenes Corporate-Design*).
  * Im Modus `custom` bestimmt der Administrator Primär-/Akzentfarbe (`appearance.custom_primary_color`), Sidebar-Hintergrundfarbe (`appearance.custom_sidebar_color`) sowie die 3 Schriftfarben (`appearance.custom_text_main_color`, `appearance.custom_text_sidebar_color`, `appearance.custom_text_on_primary_color`) per Color-Picker oder nutzt den 1-Klick-Helfer (`ColorSchemeService::suggestOptimalTextColors()`). `ColorSchemeService::computeDerivedTokens()` berechnet daraus automatisch sämtliche Hell- und Dunkel-Modus-Abstufungen (`--primary-hover`, `--primary-light`, `--primary-subtle`, `--primary-border`, `--primary-text-strong`, `--text-on-primary`, `--text-main`, `--text-secondary`, `--text-muted`, `--bg-sidebar-elevated`, `--border-sidebar`, `--text-sidebar-main`, `--text-sidebar-muted`) inklusive intelligenter Dark-Mode-Adaption mit Farbton-Erhalt sowie das 3-fache Kontrastverhältnis nach WCAG 2.1 (`calculateContrastRatio()`).
  * Jede Änderung wird atomar in `system_settings` und `audit_logs` (`action = 'appearance.settings.updated'`) protokolliert sowie flackerfrei (Zero-FOUC) in `storage/appearance.json` und `storage/appearance/custom-scheme.css` (im beschreibbaren Laufzeit-Speicher außerhalb des schreibgeschützten `public/`-Codes) synchronisiert. `App\Controllers\AppearanceController` liefert das Stylesheet CSP-konform und gecacht über `GET /appearance/custom-scheme.css` (sowie Legacy-Alias `GET /assets/css/custom-scheme.css`, inkl. Wartungsmodus-Ausnahme und automatischer Fallback-Generierung) via `Response::css()` aus; `App\Core\View` übergibt `data-color-scheme` automatisch an `views/layouts/app.php` und `views/layouts/guest.php`.
* **Individueller Helligkeitsmodus (`public/assets/js/modules/theme.js`, `F-061`):** Unabhängig vom globalen Farbschema wählt jeder Benutzer im Topbar-Benutzermenü oder unter `/profile` zwischen `system` (`prefers-color-scheme`), `light` und `dark` (`data-theme`). Druckansichten (`@media print`) und PDF-Dossiers (`AppProcurementPdfService`) verbleiben für Dokumentenechtheit stets im neutralen Standard-Drucklayout.

### 6.17 Internationalisierung (i18n) & Mehrsprachigkeit (F-074)
ServiceAnker nutzt eine Zero-Dependency-i18n- und L10n-Architektur mit Deutsch (`de`) und Englisch (`en`, internationales 24h-Format) als gleichwertigen First-Party-Sprachen (`strict => true`, Standard-Freigabe `['de', 'en']`) sowie manifestbasierter Erweiterbarkeit für Community-Sprachpakete (`strict => false`):
* **Sprachpaket-Struktur (`lang/{locale}/`):** Jede Sprache enthält eine `manifest.php` (Code, Eigenname, `direction`, `intl_locale`, Datums-/Zeitformate, `fallback_chain`, `strict`) sowie 23 lazy geladene Domain-Dateien (`common`, `auth`, `navigation`, `enums`, `roles_permissions`, `validation`, `errors`, `portal`, `tickets`, `changes`, `problems`, `cmdb`, `irm`, `kb`, `procurement`, `reports`, `admin`, `admin_templates`, `admin_settings`, `emails`, `pdf`, `ai`, `js`).
* **Core-Engine & Formatierung:** `LocaleRegistry` (mit `realpath()`-Containment und strenger Code-Whitelist), `LocaleContext` (inkl. `runWithLocale()` für isoliertes Hintergrund-Rendering), `Translator` (Punkt-Notation, `{platzhalter}`-Interpolation, ICU-Pluralisierung via `ext-intl` `MessageFormatter` & mehrstufige Fallback-Kette) sowie `LocaleFormatter` (`format_date()`, `format_datetime()`, `format_number()`, `format_currency()`). Alle 94 Backed Enums delegieren `label()`/`description()` an `enums.*`, und alle 136 RBAC-Berechtigungsbeschreibungen werden über `lang/{locale}/roles_permissions.php` (`Permission::localizedDescription()` / `Permission::translateDescription()`) mit DB-Fallback lokalisiert.
* **Hybride Sprachauflösung & CSP-konformes Frontend:** `LocaleMiddleware` und `LocaleService` lösen die Request-Sprache deterministisch auf (Demo-Modus & Revisor strikt isoliert per Session/Cookie ohne DB-Mutation; angemeldete Benutzer via `users.locale`; Gäste per Cookie + optionalem `Accept-Language`-Header). `LocaleController` stellt `POST /locale` (CSRF- & Open-Redirect-geschützt) sowie `GET /i18n/{locale}.js` als gecachtes ES6-Modul (`public/assets/js/modules/i18n.js`) für alle Frontend-Module bereit.
* **System-E-Mails, Exporte & KI-Assistenten:** `EmailTemplateService` löst alle 17 `SystemEmailTemplate`-Vorlagen entlang der 4-stufigen Kaskade (*SC-Override + Locale → Globaler Override + Locale → `lang/{locale}/emails.php` → Fallback-Kette → `de`*) auf; alle 8 Versand-Aufrufer rendern in der Empfängersprache (`LocaleContext::runWithLocale()`), während Abschlussverteiler & archivierte PDF-Dossiers die Instanz-Standardsprache nutzen. `AppProcurementPdfService`, `AssetDisposalService`, `ReportingService`, `ExportService` und `AppProcurementReportingService` unterstützen lokalisierte Ausgaben inkl. gehärteter WinAnsi-Transliteration. Alle 6 `AiTask`-Profile beziehen ihre Standard-Prompts aus `lang/{locale}/ai.php` und unterstützen den Platzhalter `{{language}}` für benutzerdefinierte Admin-Prompts.
* **Mehrsprachige In-App-Dokumentation & Projektportal (`F-075`):** `DocumentationLocaleService` (mit `ResolvedDocumentationFileDto`) löst alle 41 übersetzten Kerndokumente unter `docs/en/` (38 Benutzer-/Admin-/Rollen-/Modulhandbücher sowie `TECHNICAL_DOCUMENTATION.md`, `hardening.md`, `PERMISSIONS.md`) entlang `LocaleRegistry::resolveFallbackChain()` mit strengem `realpath()`-Containment auf und schützt die bestehende RBAC-Whitelist durch vorgeschaltete Pfad-Kanonisierung (`DocumentationController`, `SystemSettingsController`, `MarkdownHelper`). Fehlt eine Übersetzung (z. B. historische `docs/features/*.md`), blendet `views/admin/settings/documentation.php` einen kontextuellen Fallback-Hinweis ein. Das öffentliche Projektportal `serviceanker.org` wird über `website/prepare_docs.py` als zweisprachiger Dual-Build (`mkdocs.yml` für `/` und `mkdocs.en.yml` für `/en/`, `extra.alternate`, getrennte Suchindizes, `font: false`) inkl. `README.en.md` und Fail-Closed-Linkprüfung über beide Sprachbäume generiert.
* **Automatisierte Qualitätssicherung:** Prüfungen #6, #7, #10 und #13 in `bin/verify_docs.php` sowie `DocumentationIntegrityTest`, `I18nIntegrityTest`, `LocaleAndTranslatorTest` und `DocumentationLocaleTest` erzwingen 100 % Schlüssel- und Platzhalter-Parität, gültige ICU-Syntax, informelle „Du“-Ansprache in `lang/de/*.php` sowie Vollständigkeit, Controller-/Rechteabdeckung und Freiheit von internen Entwicklungs-IDs in `docs/en/`.

---

## 7. Schnittstellen & Externe Integrationen

### 7.1 E-Mail-Integration (IMAP, SMTP-Queue, MS Graph API)
* **IMAP Ingest (`App\Services\ImapIngestService`):** Pollt konfigurierte Postfächer, parst Absender, Betreff und MIME-Multipart-Bodies, extrahiert Anhänge und erzeugt automatisch Incidents (inkl. Persistierung in `ticket_emails`) oder hängt E-Mails an bestehende Ticket-Threads an.
* **Microsoft Graph API (`App\Services\MsGraphClientService`):** Moderne Microsoft 365 Integration über OAuth2 Client-Credentials Flow ohne unsicheres Basic Auth.
* **Asynchrone SMTP-Queue (`App\Services\SmtpQueueService`) & Zentraler SMTP-Client (`App\Core\SmtpClient`):** Ausgehende E-Mails werden transaktionssicher in `mail_queue` gespeichert und asynchron versendet. Sowohl die Queue-Zustellung als auch der Postfach-Testversand (`MailAccountService`) nutzen den zentralen, RFC-5321/5322-konformen `App\Core\SmtpClient` (Plain/STARTTLS/SSL mit SNI, `AUTH LOGIN` & `AUTH PLAIN` anhand von `EHLO`-Capabilities, CRLF-Normalisierung & Dot-Stuffing sowie strukturierte Fehlerdiagnose bei Timeouts, Verbindungsabbrüchen und Port-/Verschlüsselungs-Mismatches).
* **Ticket-E-Mail-Threading, Antworten & Weiterleiten (`App\Services\TicketEmailService`):** Ermöglicht das gezielte Beantworten (`reply`) oder Weiterleiten (`forward`) von im Ticket eingegangenen E-Mails. Generiert saubere RFC-5322 Threading-Header (`In-Reply-To`, `References`), formatiert Zitate, ergänzt Betreffpräfixe (`Re:`, `WG:`) und protokolliert Vorgänge revisionssicher in `audit_logs` und `ticket_comments`.

### 7.2 LDAP / Active Directory Integration
* **Authentifizierung (`App\Services\LdapAuthService`):** Sichere Authentifizierung gegen Windows Server Active Directory oder OpenLDAP (LDAPS auf Port 636 oder StartTLS auf Port 389).
* **Benutzer- & Gruppen-Synchronisation (`App\Services\LdapSyncService`, `cli/ldap_sync.php`):** Automatisierter Abgleich von Benutzern, Organisationseinheiten (OUs) und Gruppenzugehörigkeiten mit Rollenmapping.

### 7.3 REST- & Asynchrone Fetch-APIs
Alle API-Endpunkte unter `/api/` kommunizieren über JSON mit einheitlichem Envelope:
```json
{
  "success": true,
  "data": { ... },
  "error": null
}
```
Bei Fehlern:
```json
{
  "success": false,
  "data": null,
  "error": {
    "code": "VALIDATION_FAILED",
    "message": "Die Eingabedaten sind ungültig.",
    "details": { "email": "Ungültiges E-Mail-Format" }
  }
}
```

Wichtige API-Endpunkte und zugehörige Controller unter `App\Controllers\Api\`:
* `POST /api/v1/cmdb/ingest` (`CmdbDiscoveryApiController`): Ingest von Hardware- und Netzwerk-Scans.
* `GET /api/v1/cmdb/{id}/topology` & `GET /api/v1/cmdb/{id}/blast-radius` (`CiTopologyApiController`): Topologie-Graph und Kaskadenauswirkungsanalyse.
* `POST /api/cmdb/external/webhook` & `GET /api/cmdb/options` (`ExternalCmdbApiController`): Externe CMDB-Synchronisations-Webhooks (z. B. i-doit) und dynamische CI-Auswahl.
* `POST|GET /api/tickets/{id}/heartbeat` (`CollisionController`): Agent Collision Detection Heartbeat.
* `POST /api/tickets/{id}/*` (`TicketApiController`) & `POST /api/tickets/{id}/ai/*` (`TicketAiApiController`): Asynchrone Ticket-Aktionen und KI-Assistenz (Antwortentwurf, 3-Punkte-Zusammenfassung, Triage, KB-Entwurf).
* `GET /api/deflection` & `POST /api/deflection/track` (`DeflectionController`) sowie `GET /api/smart-search` (`SmartSearchApiController`): Smart-Search Ticket Deflection Vorschläge und Vermeidungstracking.
* `GET /api/search/global` (`GlobalSearchController`) & `GET|POST|DELETE /api/quick-links*` (`UserQuickLinkController`): Spotlight-Suche und persönliche Topbar-Schnellzugriffe.
* `POST /api/ui-preferences/tables/{tableKey}` & `POST /api/ui-preferences/tables/{tableKey}/reset` (`UserUiPreferenceApiController`, F-076): Speichern und Zurücksetzen persönlicher Tabellen-Spaltenauswahl & -reihenfolge (`users.ui_preferences`, auch für `RevisorReadOnlyMiddleware` freigegeben).
* `GET /api/kpi` (`KpiController`): Aggregierte Kennzahlen (MTTR, SLA-Compliance).
* `POST /api/v1/inbound/monitoring-alert` (`MonitoringAlertApiController`): Ingestion von Monitoring-Alerts (Nagios, Zabbix, Prometheus).
* `GET|POST|PUT|PATCH|DELETE /api/scim/v2/*` (`ScimApiController`): SCIM 2.0 Enterprise Identity Provisioning.
* `GET /api/canned-responses`, `GET /api/macros` & `POST /api/tickets/{id}/apply-macro` (`MacroApiController`), `GET /api/categories` (`CategoryApiController`), `GET /api/templates/{id}` (`TemplateApiController`), `GET /api/changes/conflicts` (`ChangeApiController`), `GET /api/problems/search*` (`ProblemApiController`), `GET|POST /api/major-incidents/{id}/timeline` (`MajorIncidentApiController`), `GET|POST /api/broadcasts*` (`StatusApiController`), `GET /api/data/*` (`DataManagementApiController`).
* Administrative Diagnose- & Steuerungs-APIs: `LdapApiController` (`/api/ldap/*`), `LlmApiController` (`/api/admin/llm/*`), `MailAccountApiController` (`/api/admin/mail-accounts/*`), `MailMonitorApiController` (`/api/admin/mail/*`), `MaintenanceModeApiController` (`/api/admin/maintenance/*`), `DatabaseMigrationApiController` (`/api/admin/database/*`), `AppProcurementApiController` (`/api/app-procurement/*`), `VulnerabilityApiController` (`/api/v1/vulnerabilities/ingest`, `/api/v1/cmdb/cis/{id}/sbom`, `/api/vulnerabilities/advisories/{id}/ai-*`, F-081–F-084), `DemoApiController` (`/api/demo/reset`, nur aktiv bei `APP_DEMO_MODE=true` + starkem `DEMO_RESET_TOKEN`).

### 7.4 Webhooks & Monitoring Ingest
* **Inbound Webhooks:** Über SHA-256 gehashte Monitoring-Tokens gesicherte Endpunkte zur automatisierten Erstellung von Incidents aus Drittsystemen.
* **Outbound Webhooks (`App\Services\WebhookQueueService`):** Event-gesteuertes Senden von Webhooks bei Ticket- und Change-Ereignissen. Inklusive SSRF-Schutz (Blockierung privater IP-Adressen wie `127.0.0.1`, `10.0.0.0/8`, `192.168.0.0/16`, Docker-Subnetze).

---

## 8. Hintergrund-Worker & Scheduling

Um Web-Requests performant zu halten und periodische Aufgaben zuverlässig abzuarbeiten, verfügt ServiceAnker über ein CLI-basiertes Worker-System.

### 8.1 Worker-Architektur (`bin/worker.php`)
Der zentrale Worker-Dispatcher `bin/worker.php` bildet die **Single Source of Truth** für alle periodischen Hintergrund-Jobs: Auf Bare-Metal-Systemen (Linux Systemd/Cron, Windows Task Scheduler) startet er die Skripte über `run-all` bzw. `daemon`; im Docker-Worker-Container (`CONTAINER_ROLE=worker`, `Dockerfile`) liest das Entrypoint-Skript die autoritative Job-Liste per `php /var/www/html/bin/worker.php list-periodic` aus und führt jedes CLI-Skript als isolierten Shell-Subprozess aus (vollständig kompatibel mit gehärtetem `disable_functions = exec,...` in `docker/php-security.ini`). Folgende spezialisierte Hintergrund-Skripte werden gesteuert:

| CLI-Skript | Standard-Intervall | Beschreibung |
| :--- | :--- | :--- |
| `cli/cron_sla_check.php` | Jede Minute | Überprüft offene Tickets gegen SLA-Fristen, berechnet Eskalationsstufen und löst Benachrichtigungen aus. |
| `cli/cron_mail_ingest.php` | Jede Minute | Ruft neue E-Mails via IMAP / MS Graph ab und konvertiert sie in Tickets oder Thread-Antworten. |
| `cli/cron_mail_queue.php` | Jede Minute | Versendet anstehende E-Mails aus `mail_queue` über SMTP. |
| `cli/cron_webhook_queue.php`| Jede Minute | Arbeitet ausstehende ausgehende Webhooks mit Exponential-Backoff ab. |
| `cli/cron_irm_lifecycle.php`| Täglich / Alle 15 Minuten | Überprüft abgelaufene befristete IRM-Rechte (`valid_until`), führt den periodischen Rezertifizierungs-Turnuslauf (Soll-Soll Auto-Start, Soll-Ist Snapshot-Erinnerungen/Auto-Start, Deadline-Warnungen & Eskalationen, Blocker-Hinweise über `mail_queue`, F-105) aus. |
| `cli/cron_irm_provision.php`| Alle 5 Minuten | Arbeitet anstehende automatische Bereitstellungsaufträge für Zielsysteme ab. |
| `cli/cron_contract_monitor.php`| Täglich | Überprüft aktive IT-Verträge auf Kündigungsfristen (90, 60, 30 Tage Vorwarnung) und stellt Alerts in die mail_queue ein. |
| `cli/cron_procurement_sla_check.php` | Alle 15 Minuten | Überprüft SLA-Zielfristen aktiver Beschaffungsvorgänge und Prüf-Gates, ermittelt Überziehungen unter Berücksichtigung von Arbeitszeiten und Pausen und versendet mehrstufige Eskalations-E-Mails (F-053). |
| `cli/cron_vulnerability_sla_check.php` | Alle 15–30 Minuten | Überwacht Remediation-SLAs offener Schwachstellen-Findings (`warning`/`breached`), erinnert 14 Tage vor Ablauf befristeter 4AP-Ausnahmen und öffnet abgelaufene Risikoakzeptanzen automatisch wieder (`php bin/worker.php vuln:sla`, F-081). |
| `cli/cron_vulnerability_feed_sync.php` | Stündlich | Synchronisiert aktivierte öffentliche Schwachstellen-Feeds (CERT-Bund/BSI WID, CSAF 2.0, CISA KEV, NVD, EPSS, OSV) inkl. automatischer CMDB-/SBOM-/SAM-/Watchlist-Korrelation (`php bin/worker.php vuln:feeds`, F-082). |
| `cli/cron_vulnerability_recorrelate.php` | Täglich (Intervall per `VULN_RECORRELATION_INTERVAL_HOURS`, `--force`, `--days=N`) | Führt einen batch-optimierten Bestands-Vollabgleich aller (auch geschlossener) Advisories gegen CMDB, SBOM, SAM und Produkt-Watchlists inkl. automatischer Wiedereröffnung, Stale-Match-Bereinigung, F-085-Konflikterkennung und konsolidierter Benachrichtigung aus (`php bin/worker.php vuln:recorrelate`, F-086). |
| `cli/cron_vulnerability_scanner_sync.php` | Stündlich | Ruft Ergebnisse von aktiven Pull-Scanner-Connectors (OpenVAS, Tenable, Defender TVM, Qualys, Wazuh) ab und verarbeitet Deduplizierung, Auto-Close & Regressionen (`php bin/worker.php vuln:scanners`, F-083). |
| `cli/import_vulnerability_feed_offline.php` | Bedarfsgesteuert (CLI) | Air-Gap Offline-Import lokal bereitgestellter Feed-Bundles (`.json`, `.xml`, `.rss`, `.csv`, `.zip`) ohne Internetzugang inkl. automatischer Korrelation (F-082). |
| `cli/cron_sacm_policy_audit.php`| Täglich / Periodisch | Führt automatisierte Prüfungen aller aktiven Configuration Policy Rules aus und aktualisiert Datenqualitätsverstöße in der CMDB (F-043). |
| `cli/cron_external_cmdb_sync.php` | Periodisch / Zyklisch | Führt den Inbound-Abgleich aller aktiven externen CMDB-Connectors (z. B. i-doit) in den lokalen Shadow-Cache aus (F-045). |
| `cli/worker_cmdb_sync_queue.php` | Kontinuierlich / Cron | Verarbeitet fällige Outbound-Write-Backs an Quellsysteme aus der asynchronen Synchronisationswarteschlange (F-045). |
| `cli/cron_gdpr_cleanup.php` | Täglich (02:00) | Pseudonymisiert geschlossene Altdaten gemäß den konfigurierten DSGVO-Aufbewahrungsfristen. |
| `cli/cron_log_rotation.php` | Jede Minute / Periodisch (Worker) | Prüft `storage/logs/*.log` datenbankunabhängig auf Überschreitung von `LOG_MAX_SIZE_MB`, rotiert per `flock`-gesichertem `copytruncate` inkl. Gzip-Komprimierung (`LOG_MAX_FILES`, `LOG_COMPRESS`) und bereinigt historische `install_report_*.{md,json}`-Archive (`php bin/worker.php logs:rotate [--force]`, F-096). |
| `cli/ldap_sync.php` | Stündlich | Führt den automatischen Vollabgleich mit konfigurierten LDAP-/Active-Directory-Servern durch. |
| `cli/setup_baremetal.php` | Einmalig / On-Demand | Nativer Bare-Metal-Setup-Assistent (Pre-Flight, DB-Init, VHost- & Systemd-Generatoren). |
| `cli/generate_install_report.php` | Einmalig / On-Demand | Erstellt automatisierten, revisionssicheren Installations- und Statusbericht (Markdown & JSON). |
| `cli/generate_db_grants.php` | Einmalig / On-Demand | Generiert RDBMS-spezifische Least-Privilege- & Audit-Hardening SQL-Grants (F-030). |

### 8.2 Prozesssicherheit & Schutzmechanismen
* **Zentraler CLI-SAPI-Schutz (`App\Core\CliGuard`):** Alle CLI-Skripte und Wrapper prüfen zu Beginn `CliGuard::assertCli()`. Reine Web-SAPIs (`fpm-fcgi`, `apache2handler`, `litespeed`, `cli-server`) sowie HTTP-/CGI-Aufrufe werden mit `HTTP 403` blockiert, während Shared-Webhosting-SSH-/Cron-Aufrufe über `cgi-fcgi`/`cgi` ohne HTTP-Kontextvariablen weiterhin unterstützt werden.
* **Exklusives File-Locking (`flock`):** Jeder CLI-Worker sichert sich beim Start eine exklusive Sperrdatei (`storage/locks/cron_*.lock`). Läuft bereits eine Instanz, bricht der neue Prozess sofort ab.
* **Drain-Guard / Wartungsschutz:** Über `cli/bootstrap_cli.php` prüfen alle Worker, ob `storage/maintenance.flag` gesetzt ist. Ist dies der Fall, werden keine neuen Durchläufe gestartet.
* **Idempotenz:** Alle Worker-Routinen sind fehlertolerant und erzeugen bei wiederholter Ausführung nach Netzwerk-Unterbrechungen keine Duplikate.

---

## 9. Sicherheits-, Compliance- & Revisions-Architektur

### 9.1 Rollenbasierte Zugriffskontrolle (RBAC) & 7 ITIL-Standardrollen
> **Vollständige Berechtigungsreferenz:** Eine detaillierte Übersicht sämtlicher **133 feingranularen Berechtigungs-Slugs** (gegliedert nach 22 Funktionsmodulen), ihres Zwecks, der geschützten Routen sowie der vollständigen Rollen-Berechtigungs-Matrix befindet sich in der dedizierten Referenz [`docs/PERMISSIONS.md`](PERMISSIONS.md).

| Rolle | Beschreibung | Berechtigungsumfang |
| :--- | :--- | :--- |
| **Admin** | Systemadministrator | Vollzugriff auf Konfiguration, Benutzer, Rollen, Vorlagen, System-Diagnose. |
| **Revisor** | Revisions- & Compliance-Prüfer | Systemweiter Lesezugriff auf Tickets, CMDB, IRM und Audit-Trails; operative Schreiboperationen technisch blockiert. |
| **Teamlead** | Service-Teamleiter | Ticket-Verwaltung, Team-Zuweisungen, Eskalations-Handling, Berichte. |
| **Agent** | Support- & ITIL-Bearbeiter | Bearbeitung zugewiesener Tickets, CI-Verwaltung, Wissensdatenbank. |
| **Approver** | Freigabeberechtigter / CAB | Genehmigung von Changes, Serviceanfragen, Beschaffungs-Gates und IRM-Rechteanträgen. |
| **Asset Manager** | ITAM- & Lizenzverantwortlicher | Verwaltung von CMDB-Assets, IT-Verträgen, Softwarelizenzen (SAM) und Baselines. |
| **Requester** | Endanwender / Kunde | Erstellung eigener Anfragen, Einsicht in eigene Tickets und Bestellungen, Bestätigung von Lösungen. |

### 9.2 Revisionssicherheit & Append-Only Audit-Trail
* Jede Änderung an Kernentitäten wird lückenlos in `audit_logs` protokolliert (Benutzer, Aktion, Entität, ID, Zeitstempel, IP-Adresse, `old_values`, `new_values`).
* **Transaktionsbindung:** Das Schreiben des Audit-Logs erfolgt in derselben Datenbanktransaktion wie die Datenänderung.
* **Append-Only:** Die Tabelle `audit_logs` kennt weder `UPDATE` noch `DELETE`.
* **Geheimnisschutz at-rest:** Passwörter, Hashes, API-Keys, Webhook-Secrets und LLM-Credentials werden über `App\Core\Crypto` (AES-256-GCM mit zweckgebundener HKDF/HMAC-Schlüsselableitung `derivePurposeKey()`) verschlüsselt gespeichert und im Audit-Log automatisch maskiert (`[GEÄNDERT]`). Außerhalb expliziter Entwicklungs-/Test-Modi (`local`, `dev`, `development`, `testing`) verweigern `Crypto` und `Database` unsichere Defaults bzw. fehlenden `APP_KEY` strikt (Fail-Closed).
* **Transport-, Header- & SSRF-Schutz:** Strikte Content-Security-Policy (`script-src 'self'` ohne `'unsafe-inline'`), `Content-Security-Policy: sandbox` bei Download-Endpunkten, `View::safeHref()` gegen `javascript:`/`data:`-Links sowie zentrale SSRF-Abwehr (`App\Core\UrlSafetyValidator` inkl. IPv4-mapped/NAT64/Teredo/6to4-IPv6-Filterung und DNS-Pinning via `CURLOPT_RESOLVE`).
* **Self-Lockout-Prevention:** Der letzte aktive Systemadministrator kann weder deaktiviert noch gelöscht noch degradiert werden.

### 9.3 Schutzmechanismen gegen Web-Schwachstellen (OWASP Top 10)
* **Cross-Site Scripting (XSS):** Konsequentes Output-Escaping aller dynamischen Variablen via `e($val)` (`htmlspecialchars` mit `ENT_QUOTES | ENT_SUBSTITUTE`). Im JavaScript-Kontext wird `json_encode()` mit Hex-Flags verwendet.
* **Cross-Site Request Forgery (CSRF):** Kryptografische CSRF-Tokens in allen Formularen, serverseitig in `CsrfMiddleware` geprüft. Für zusätzliche Prüfungen in Controllern (z. B. `ProblemController`, `TicketController::linkProblem()`) stellt `App\Core\Session::verifyCsrfToken(string $token): bool` einen timing-sicheren Vergleich (`hash_equals`) gegen das Session-Token bereit.
* **Server-Side Request Forgery (SSRF):** Alle ausgehenden Verbindungen (Webhooks, OIDC, externe CMDB, LLM-APIs) werden zentral über `App\Core\UrlSafetyValidator` geprüft. Cloud-Metadaten (`169.254.169.254`), Redirects und unsichere Schemata werden immer blockiert; private Netzwerke (`127.0.0.0/8`, `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`, Link-Local) sind standardmäßig gesperrt und nur per `ALLOW_PRIVATE_NETWORK_URLS` oder `PRIVATE_NETWORK_ALLOWLIST` gezielt freischaltbar.
* **CSV Formula Injection (CWE-1236):** Exportfelder, die mit `=`, `+`, `-`, `@`, `\t`, `\r` oder `\n` (auch nach führenden Leerzeichen) beginnen, werden zentral über `App\Core\CsvSafetyHelper` durch ein führendes Apostroph (`'`) neutralisiert.
* **OIDC ID-Token, Transaktions-Cookie & Webhook-Authentifizierung:** `OidcAuthService` verifiziert JWS-Signaturen kryptografisch gegen das JWKS des Identity Providers inkl. `iss`/`aud`/`exp`/`nonce`-Claims, strenger JWK-`alg`- und EC-Kurven-Bindung (`ES256`/`P-256`, `ES384`/`P-384`, `ES512`/`P-521`), HTTPS-Pflicht außerhalb `local|dev|development|testing` sowie striktem `sub`-Abgleich bei UserInfo-Claims (OIDC Core 5.3.2); `AuthController` verschlüsselt `SERVICEANKER_OIDC_TX` authentifiziert mittels AES-256-GCM (`Crypto::derivePurposeKey('oidc_tx')`). `ExternalCmdbApiController` verlangt ein verschlüsseltes `webhook_secret_encrypted` (HMAC-SHA256 / Bearer).
* **Fail-Closed Secrets, Anti-Credential-Rebinding & Transport-Härtung:** Sämtliche Secret-Verarbeitungen (`LlmConfiguration`, `WebhookSubscription`, `WebhookQueueItem`, `IdoitJsonRpcAdapter`, `MailAccountService`, `LdapSyncService`, `OidcSecurityController`) arbeiten fail-closed ohne Klartext-/Chiffretext-Fallbacks und blockieren die Wiederverwendung gespeicherter Secrets bei Host-, Port-, Client-ID-, Bind-DN-, CA- oder TLS-Änderungen (inkl. OAuth-Token-Cache-Invalidierung). Ausgehende HTTP-Clients (`WebhookQueueService`, `OllamaClient`, `MsGraphClientService`, `IdoitJsonRpcAdapter`, `OidcAuthService`) nutzen ausschließlich cURL über `UrlSafetyValidator::applyCurlOptions()` und `execCurlBounded()` (DNS-Pinning, `requireDnsResolution: true`, Größenlimit, kein `file_get_contents()`-Fallback); `ImapIngestService` erzwingt `/validate-cert` + Flag-Allowlist, `SmtpClient` explizites TLS 1.2+/1.3 mit Peer-Verifikation, `Database::buildDsnAndOptions()` strikte `ssl_mode`/`host`/`database`-Validierung, und `DatabaseGrantGeneratorService` sichere Dollar-Tags (`$sa_grant$`) sowie `escapeSqlsrvIdent()`/`escapeSqlsrvString()` über alle Stufen.
* **Durchgängige Isolation vertraulicher Service-Center & Makro-Governance:** Vertrauliche Service-Center (`is_confidential = 1`) werden fail-closed über Tickets, Change Management (Listen, Kalender, Konflikte, KPIs, Genehmigungen, Schreib-Endpunkte, Ticket-Linking, SACM), Problem↔Incident-Linking, Anwendungsbeschaffung & SLA-Reporting, CMDB-Ticketlisten & Status-Broadcast-Verknüpfungen, KI-Ticket-Zusammenfassungen (`summarizeTicket`) sowie das KPI-Reporting (`ReportingRepository::findVisibleServiceCenterIdsForUser()`, `getScopedKpiMetrics()`) hinweg durchgesetzt. `MacroExecutionService` erzwingt die Abschlusssperre bei offenen Ticket-Genehmigungen sowie granulare Fachberechtigungen je Makro-Aktion.
* **Sicheres Dateimanagement:** Uploads werden via `finfo_file` auf Magic-Bytes geprüft, außerhalb des Webroots (`storage/attachments/`) unter zufälligen UUIDs gespeichert und nur über authentifizierte Controller mit `Content-Disposition: attachment` gestreamt.
* **Transportverschlüsselung:** HSTS (`Strict-Transport-Security`) mit automatischer HTTPS-Erzwingung nach kryptografischer Schlüsselvalidierung.

### 9.4 Technisches Vier-Augen-Prinzip (Dual Control) & Privilegierte Rollen (PAM, F-042, F-070)
* **Dynamische 4AP-Konfiguration & Standard-Vorbelegung:** Für jede der feingranularen Berechtigungen kann unter `/admin/roles/dual-control` (auch direkt verlinkt aus `/admin/roles/{id}/permissions`) festgelegt werden, ob deren Zuweisung dem 4-Augen-Prinzip unterliegt (`permissions.requires_dual_control = 1`). Standardmäßig sind neben `audit.view_ip` (unentfernbar) und den Kernrechten `user.manage`, `role.manage` und `system.settings` auch die kritischen Infrastruktur- und Integrationsrechte (`auth_security.manage`, `ldap.manage`, `scim.manage`, `admin.database.manage`, `mail_account.manage`, `webhook.manage`, `cmdb.external.manage`, `system.modules.manage`) mit 4AP vorbelegt.
* **4AP-geschützte Aufhebung der 4AP-Pflicht:** Das Aktivieren neuer 4AP-Berechtigungen (Sicherheitsverschärfung) greift sofort; das Entfernen einer bestehenden 4AP-Pflicht bleibt aktiv und erzeugt stattdessen einen globalen Freigabeantrag (`permission_grant_requests` mit `grant_type = 'dual_control_removal'`, `role_id = NULL`), der durch einen zweiten Administrator genehmigt oder abgelehnt werden muss.
* **Mindestens zwei aktive Administratoren (4AP-Deadlock-Schutz):** Das Seeding (`DatabaseSeeder`) legt immer zwei Admin-Konten (`admin`, `admin2`) an. `UserService::MIN_ACTIVE_ADMINS = 2` stellt über `UserService`, `RoleService`, `ScimProvisioningService`, `LdapSyncService` und `IrmService` hinweg sicher, dass die Anzahl aktiver Administratoren nicht unter 2 fallen kann.
* **Privilegierte Rollen (Kaskadierender Schutz):** Rollen, die mindestens eine 4AP-Berechtigung enthalten (`$role->isPrivileged($dualControlSlugs)`), werden automatisch als privilegierte 4AP-Rollen eingestuft.
* **Schutz vor Privilege Escalation (User-to-Role Assignment):** Weist ein Administrator einem Benutzer in `/admin/users` eine privilegierte 4AP-Rolle zu, wird dies nicht sofort aktiv, sondern erzeugt einen Freigabeantrag (`permission_grant_requests` mit `grant_type = 'role_assignment'`). Erst nach Genehmigung durch einen zweiten Administrator im 4-Augen-Cockpit erhält der Benutzer die Zielrolle.
* **Strikte Selbstfreigabe-Sperre & Freigeber-Privilegienparität (Self-Approval Prevention):** Weder der antragstellende Benutzer noch der begünstigte Ziel-Benutzer (`targetUserId`) können einen Freigabeantrag selbst genehmigen oder bearbeiten; zudem erzwingt `RoleService::decidePermissionGrant()` Fail-Closed-Privilegienparität gegen den Datenbank-Benutzerbestand (Anträge für `dual_control_removal`, privilegierte Rollenzuweisungen sowie 4AP-/Strict-Rechte dürfen ausschließlich durch aktive Systemadministratoren mit `User::isSystemAdmin()` / `roles.slug === 'admin'` entschieden werden).
* **Strikte Trennung von `roles.slug` und `roles.base_role` (`User::$roleSlug`) & kontrolliertes Bearbeiten benutzerdefinierter Rollen (`F-097`):** `UserRepository::hydrateUser()`, `AuthController` und `AuthMiddleware` trennen den echten Rollen-Slug (`User::$roleSlug`) strikt von der Basisrolle (`User::$role`). Benutzerdefinierte Rollen mit `base_role = 'admin'` erhalten keine automatische Admin-Wildcard, und rollenbasierte MFA-Pflichten (`oidc_configs.enforce_mfa_roles`) prüfen in `AuthService`, `OidcAuthService`, `AuthController` und `ProfileMfaController` exakt gegen `$user->roleSlug`. Über `POST /admin/roles/{id}` (`RoleController::update()` → `RoleService::updateRole()`) lassen sich Name, Beschreibung und `base_role` selbst angelegter Rollen (`is_system = 0`) nachträglich anpassen; Systemrollen sind vollständig gesperrt, Nicht-System-Admins unterliegen einer Privilege-Ceiling, und bei bereits zugewiesenen Benutzern ist jeder Basistyp-Wechsel in oder aus den privilegierten Basisrollen `admin`/`revisor` symmetrisch blockiert (4AP-, Revisor-Schreibschutz- & Admin-Mindestbestandsschutz). Live-Auswirkungshinweise und `RoleRepository::countServiceCenterAssignmentsForRole()` informieren transparent über betroffene Benutzer und bestehende Service-Center-Zuordnungen.

---

## 10. Konfigurationsreferenz (.env)

Die Konfiguration des Systems erfolgt über standardisierte Umgebungsvariablen bzw. die Projektdatei `.env` (Vorlage: `.env.example`). Alle Einstellungen werden beim Start über `App\Core\Env::load()` eingelesen:

| Umgebungsvariable | Typ | Standardwert (.env.example) | Beschreibung & Sicherheitsrichtlinie |
| :--- | :--- | :--- | :--- |
| **APP_ENV** | string | `production` | Laufzeitumgebung: `production` (Produktivbetrieb) oder `local` / `development` (Entwicklung). |
| **APP_DEBUG** | bool | `false` | Aktiviert detaillierte Fehlerausgaben mit Stacktrace. Im Produktivbetrieb strikt `false`! |
| **DISPLAY_ERRORS** | string | `Off` | PHP-Direktive zur direkten HTML-Fehlerausgabe (`On` / `Off`). Im Produktivbetrieb strikt `Off`. |
| **COMPOSE_PROFILES** | string | `local-db` | Docker-Compose Profile: `local-db` (integriertes MySQL-Image), leer lassen bei externer DB, `dev` für Mailpit. |
| **APP_URL** | string | `http://localhost:8080` | Vollständige Basis-URL der Webanwendung (wichtig für E-Mail-Links, CSAT-Tokens und Redirects). |
| **APP_PORT** | int | `8080` | Host-Port für den Web-Container. Wird von den Deployment-Skripten bei Konflikten automatisch angepasst. |
| **APP_SOURCE_URL** | string | `https://github.com/Hiosher/serviceanker` | Öffentliche Quellcode-URL für den AGPL-3.0-Hinweis im App- und Login-Footer (Abschnitt 13 AGPL-3.0: bei modifiziertem Netzwerkbetrieb auf das eigene Quellcode-Repository setzen). |
| **APP_HOMEPAGE_URL** | string | `https://serviceanker.org` | Optionale Projekt-/Dokumentations-URL für den UI-Footer und Demo-Banner (wird via `safe_href()` validiert; leer lassen zum Ausblenden). |
| **APP_IMPRINT_URL** | string | *(leer)* | Optionale URL zum Impressum im App- und Login-Footer (DACH-Compliance; leer lassen zum Ausblenden). |
| **APP_PRIVACY_URL** | string | *(leer)* | Optionale URL zur Datenschutzerklärung im App- und Login-Footer (DACH-Compliance; leer lassen zum Ausblenden). |
| **APP_DEMO_MODE** | bool | `false` | Aktiviert den öffentlichen Demo-Modus (F-073): 1-Klick-Rollen-Login, Demo-Banner mit Rollenwechsel sowie Schutzsperren (Outbound-Blockade, Schutz der Seed-Konten, Sperre von Wartungsmodus & Live-DB-Migration). Im Produktivbetrieb strikt `false`! |
| **DEMO_RESET_TOKEN** | string | *(leer)* | Optionales Bearer-Secret (mind. 32 Zeichen) für den automatisierten Reset-Endpunkt `POST /api/demo/reset` (Fail-Closed: nur wirksam bei `APP_DEMO_MODE=true` und ausreichender Schlüssellänge). |
| **DEMO_RESET_SCHEDULE_LABEL** | string | *(leer / lokalisiert)* | Optionaler menschenlesbarer Hinweistext für das automatische Reset-Intervall im Demo-Banner und auf der Demo-Login-Seite; leer = automatische DE/EN-Lokalisierung (`täglich ca. 03:00 Uhr MEZ/MESZ` / `daily around 03:00 CET/CEST`). |
| **APP_TIMEZONE** | string | `UTC` | Zeitzone des PHP-Backends und der Datenbank. Gemäß Architekturregel 6 strikt `UTC`. |
| **APP_DISPLAY_TIMEZONE**| string | `Europe/Berlin` | Lokale Zeitzone zur formatierten Darstellung von Datums- und Uhrzeitwerten in den Views. |
| **APP_LOCALE** | string | `de` | Instanz-Standardsprache für Neuinstallationen, Hintergrund-Worker und Fallback bei nicht gesetzter Systemeinstellung (F-074). |
| **APP_FALLBACK_LOCALE** | string | `de` | Technische Rückfallebene für fehlende Sprachschlüssel in Übersetzungskatalogen (`lang/{locale}/`, F-074). |
| **APP_ENABLED_LOCALES** | string | *(leer)* | Optionaler `.env`-Override freigegebener Sprachen (kommagetrennt, z. B. `de,en`); leer = Steuerung über `/admin/settings/platform?tab=localization` (F-074, F-099). |
| **APP_KEY** | string | *(leer)* | 32-Byte kryptografischer Schlüssel für AES-256-GCM (`openssl rand -hex 32`). Verpflichtend in Produktion! |
| **AUTO_MIGRATE** | bool | `true` | Führt beim Container-Start automatisch alle neuen SQL-Migrationen via `cli/migrate.php` aus. |
| **AUTO_SEED** | bool | `true` | Initialisiert Standard-Rollen, Berechtigungen und Stammdaten via `cli/seed.php`. In Produktion optional `false`. |
| **SEED_TEST_DATA** | bool | `false` | Steuert den Seeding-Umfang im Deployment: `false` = Nur 6 ITIL-Standardrollen, Berechtigungen und Admin-Konto (gehärteter Produktivbetrieb); `true` = Inklusive zusätzlicher Testdaten (Test-Benutzer aller Rollen, Demo-Tickets, CMDB, KEDB & IRM). |
| **ADMIN_INITIAL_PASSWORD** | string | *(leer)* | Optionales Initialpasswort für den Systemadministrator (`admin`) beim Erst-Seeding (ohne Vorgabe wird ein zufälliges Einmalpasswort generiert und `must_change_password = 1` gesetzt). |
| **WORKER_INTERVAL_SECONDS** | int | `60` | Ausführungsintervall des Supervisor-Workers (`bin/worker.php`) in Sekunden. |
| **GDPR_RETENTION_DAYS** | int | `365` | Gesetzliche Aufbewahrungsfrist für geschlossene Tickets in Tagen vor der Pseudonymisierung durch `cron_gdpr_cleanup.php`. |
| **DB_DRIVER** | string | `mysql` | Datenbank-Treiber. Unterstützt: `mysql` (Standard), `pgsql` (PostgreSQL) oder `sqlsrv` (MS SQL Server). |
| **DB_HOST** | string | `db` | Hostname oder IP-Adresse des Datenbankservers (im Docker-Netzwerk standardmäßig `db` bzw. `mysql`). |
| **DB_PORT** | int | `3306` | Netzwerkport des Datenbankservers (`3306` für MySQL, `5432` für PostgreSQL, `1433` für MS-SQL). |
| **DB_BIND_IP** | string | `127.0.0.1` | Host-IP-Bindung für den freigegebenen Datenbank-Port (Schutz vor unbefugtem externen Zugriff). |
| **DB_EXTERNAL_PORT** | int | `3306` | Host-Port für externe Datenbank-Tools (DBeaver, TablePlus, DataGrip). |
| **DB_DATABASE** | string | `serviceanker` | Name der primären ServiceAnker-Datenbank. |
| **DB_USERNAME** | string | `serviceanker_user` | Datenbank-Benutzerkonto mit Rechten auf `DB_DATABASE`. |
| **DB_PASSWORD** | string | `secret_password` | Passwort des Datenbank-Benutzers. |
| **DB_ROOT_PASSWORD** | string | `root_secret` | Administrationspasswort (Root) für den MySQL-Container. |
| **DB_MIGRATION_USERNAME** | string | *(leer)* | Optionaler Migrations-Benutzer mit DDL-Rechten für `bin/migrate.php` (Least Privilege gemäß F-030). |
| **DB_MIGRATION_PASSWORD** | string | *(leer)* | Passwort für den Migrations-Benutzer. |
| **DB_AUDIT_READONLY_USERNAME** | string | *(leer)* | Optionaler Revisor-Benutzer mit alleinigem Lesezugriff auf `audit_logs` (SIEM/Auditoren). |
| **DB_AUDIT_READONLY_PASSWORD** | string | *(leer)* | Passwort für den Read-Only Audit-Benutzer. |
| **INSTALL_MSSQL** | bool | `false` | Opt-in Docker-Build-Argument für Microsoft SQL Server (`sqlsrv`/`pdo_sqlsrv` + `msodbcsql18`). Standardmäßig `false`, damit das Basis-Image 100 % FOSS bleibt. |
| **ACCEPT_MSSQL_EULA** | string | `N` | Explizite Zustimmung (`Y`) zur proprietären Microsoft ODBC Driver 18 EULA beim Docker-Build; zwingend erforderlich, sobald `INSTALL_MSSQL=true` gesetzt ist. |
| **DB_TRUST_SERVER_CERTIFICATE** | bool | `false` | Spezifisch für `sqlsrv`: Server-Zertifikatsvalidierung bei verschlüsselter TLS-Verbindung (Produktiv-Standard `false` = strikte CA-Prüfung; in lokalen Dev-Umgebungen optional `true`). |
| **DB_ENCRYPT** | bool | `true` | Spezifisch für `sqlsrv`: Erzwingt TLS-Verschlüsselung der Datenbankverbindung. |
| **DB_SSL_MODE** | string | `require` | Spezifisch für `pgsql`: SSL-Verbindungsmodus (`disable`, `allow`, `prefer`, `require`, `verify-ca`, `verify-full`; Produktiv-Standard `require`). |
| **DB_SSL_CA** | string | *(leer)* | Optionaler Pfad zu einer CA-Zertifikatsdatei für verschlüsselte MySQL/MariaDB-Verbindungen (`PDO::MYSQL_ATTR_SSL_CA` inkl. Server-Zertifikatsprüfung). |
| **MAILPIT_UI_PORT** | int | `8025` | Host-Port für die Mailpit Webmail-Testoberfläche (aktiv bei Profil `dev`). |
| **MAILPIT_SMTP_PORT** | int | `1025` | Host-Port für den Mailpit SMTP-Server (aktiv bei Profil `dev`). |
| **SMTP_HOST** | string | `mailpit` | Hostname des ausgehenden SMTP-Servers (z. B. `mailpit` lokal oder Firmen-Mailserver). |
| **SMTP_PORT** | int | `1025` | Port des ausgehenden SMTP-Servers (`1025` Mailpit, `587` StartTLS, `465` SMTPS). |
| **MAIL_FROM_ADDRESS** | string | `itsm@serviceanker.local` | Standard-Absender-E-Mail-Adresse für Systembenachrichtigungen und Ticket-Updates. |
| **MAIL_FROM_NAME** | string | `ServiceAnker Helpdesk` | Standard-Absendername für ausgehende E-Mails. |
| **MODULE_TICKETING_ENABLED** | bool | `true` | Fester Feature-Toggle für das Ticketing-Modul (übersteuert Admin-DB). |
| **MODULE_CHANGE_MANAGEMENT_ENABLED** | bool | `true` | Fester Feature-Toggle für Change Management (RFCs, Phasen, Kalender). |
| **MODULE_CMDB_ENABLED** | bool | `true` | Fester Feature-Toggle für Configuration Items & Asset-Tracking. |
| **MODULE_IRM_ENABLED** | bool | `true` | Fester Feature-Toggle für Identity & Rights Management (IGA/IAM). |
| **MODULE_KNOWLEDGE_BASE_ENABLED** | bool | `true` | Fester Feature-Toggle für Wissensdatenbank (FAQ, KB-Artikel, Deflection). |
| **MODULE_REPORTING_ENABLED** | bool | `true` | Fester Feature-Toggle für Reporting, CSAT-Auswertungen & DSGVO. |
| **MODULE_STATUS_PAGE_ENABLED** | bool | `true` | Fester Feature-Toggle für Service-Statusseite & Incident-Broadcasts. |
| **MODULE_PROBLEM_MANAGEMENT_ENABLED** | bool | `true` | Fester Feature-Toggle für das Problem Management Modul (RCA, Known Errors, Workarounds; übersteuert Admin-DB). |
| **MODULE_MAJOR_INCIDENTS_ENABLED** | bool | `true` | Fester Feature-Toggle für Major Incident Management & Live-War-Room (übersteuert Admin-DB). |
| **MODULE_CANNED_RESPONSES_MACROS_ENABLED** | bool | `true` | Fester Feature-Toggle für Textbausteine (Canned Responses) & 1-Klick-Aktions-Makros (übersteuert Admin-DB). |
| **MODULE_CONTRACT_AND_LICENSE_MANAGEMENT_ENABLED** | bool | `true` | Fester Feature-Toggle für IT-Vertragsmanagement & Software-Lizenz-Compliance (SAM; übersteuert Admin-DB). |
| **MODULE_SCIM_ENABLED** | bool | `false` | Fester Feature-Toggle für SCIM 2.0 Identity Provisioning REST-API (RFC 7643 / RFC 7644; übersteuert Admin-DB). |
| **MODULE_APP_PROCUREMENT_ENABLED** | bool | `true` | Fester Feature-Toggle für Anwendungsbeschaffung & Software-Onboarding (`SystemModule::APP_PROCUREMENT`, F-046; übersteuert Admin-DB). |
| **MODULE_SELF_SERVICE_ORDERS_ENABLED** | bool | `true` | Fester Feature-Toggle für die Self-Service-Auftragsansicht (`SystemModule::SELF_SERVICE_ORDERS`, F-054; übersteuert Admin-DB). |
| **MODULE_VULNERABILITY_MANAGEMENT_ENABLED** | bool | `true` | Fester Feature-Toggle für das Enterprise-Schwachstellenmanagement (`SystemModule::VULNERABILITY_MANAGEMENT`, F-081; übersteuert Admin-DB). |
| **OUTBOUND_HTTP_PROXY** | string | *(leer)* | Optionaler globaler Corporate-HTTP(S)-Proxy für ausgehende Feed- und Scanner-Abrufe (SSRF-validiert über `UrlSafetyValidator`, F-082). |
| **OUTBOUND_PROXY_NO_PROXY** | string | `localhost,127.0.0.1,::1` | Kommagetrennte Host-/Domain-Ausnahmeliste (`NO_PROXY`) für direkte Verbindungen ohne Proxy (F-082). |
| **VULN_RECORRELATION_INTERVAL_HOURS** | int | `24` | Mindestintervall in Stunden für den periodischen Bestands-Vollabgleich in `cli/cron_vulnerability_recorrelate.php` / `bin/worker.php` (mit `--force` übersteuerbar, F-086). |
| **LOG_MAX_SIZE_MB** | int | `20` | Maximale Größe (in MiB, Bereich `1`–`1024`) pro aktiver `storage/logs/*.log`-Datei vor automatischer `copytruncate`-Rotation (`LogRotationService` / `cli/cron_log_rotation.php`, F-096). |
| **LOG_MAX_FILES** | int | `5` | Maximale Anzahl aufbewahrter Rotations-Generationen (`*.log.1[.gz]` bis `*.log.N[.gz]`, Bereich `1`–`100`) je Logdatei (F-096). |
| **LOG_COMPRESS** | bool | `true` | Aktiviert Gzip-Komprimierung (`zlib`) für rotierte Logdateien unter `storage/logs/` (F-096). |
| **LOG_INSTALL_REPORT_RETENTION** | int | `10` | Anzahl aufzubewahrender historischer Installationsberichte pro Dateityp (`install_report_*.md` / `*.json`, Bereich `1`–`200`) unter `storage/logs/` (F-096). |
| **DOCKER_LOG_MAX_SIZE** | string | `10m` | Maximale Größe einer Docker-`json-file`-Logdatei (`stdout`/`stderr`) pro Container in `docker-compose.yml` (F-096). |
| **DOCKER_LOG_MAX_FILE** | int | `5` | Maximale Anzahl rotierter Docker-`json-file`-Logdateien pro Container in `docker-compose.yml` (F-096). |
| **TRUSTED_PROXIES** | string | *(leer)* | Kommagetrennte Liste vertrauenswürdiger Reverse-Proxy-IPs oder CIDR-Netze (z. B. `127.0.0.1,10.0.0.0/8`). Nur Anfragen von gelisteten Proxys dürfen `X-Forwarded-Proto` (HTTPS/Secure-Cookies) und `X-Forwarded-For` (`Request::ip()`, rechter nicht-vertrauenswürdiger Hop) auswerten. |
| **TRUSTED_HOSTS** | string | *(leer)* | Optionale kommagetrennte Allowlist zulässiger HTTP-`Host`-Header für 301-HTTPS-Redirects in `HttpsEnforcementMiddleware` (außerhalb Dev/Test fail-closed auf `APP_URL`-Host). |
| **SESSION_IDLE_TIMEOUT** | int | `3600` | Serverseitiger Inaktivitäts-Timeout für angemeldete Sitzungen in Sekunden (Standard: 60 Min.; Hintergrund-Polls wie Ticket-Heartbeat verlängern das Zeitfenster nicht). |
| **SESSION_ABSOLUTE_TIMEOUT** | int | `43200` | Serverseitige maximale Gesamtlaufzeit einer angemeldeten Sitzung in Sekunden (Standard: 12 Std.), unabhängig von laufender Aktivität. |
| **ALLOW_PRIVATE_NETWORK_URLS** | bool | `false` | Globale On-Premise-Ausnahme für private RFC1918-/Loopback-Netze bei ausgehenden Webhooks/Connectors. Cloud-Metadaten-Endpunkte (`169.254.169.254`) bleiben immer gesperrt. |
| **PRIVATE_NETWORK_ALLOWLIST** | string | *(leer)* | Kommagetrennte Liste gezielt erlaubter interner Hostnamen, IPs oder CIDR-Subnetze für ausgehende Verbindungen im On-Premise-Betrieb (Empfehlung gegenüber `ALLOW_PRIVATE_NETWORK_URLS=true`). |

---

## 10.1 Vollständiger Service- & Komponenten-Katalog

Zur Sicherstellung der Wartbarkeit und Dokumentationsintegrität listet die folgende Tabelle alle Kernkomponenten des Service-Layers:

| Service-Klasse | Domäne / Aufgabe | Verknüpfte Repositories & Modelle |
| :--- | :--- | :--- |
| `AiConfigurationService` | Verwaltung granularer KI-Task-Profile (Modell, mehrsprachige Standard-Prompts aus `lang/{locale}/ai.php` inkl. `{{language}}`-Interpolation & Auto-Upgrade unveränderter Werksprompts, Provider-/Endpunkt-Vererbung mit Anti-Credential-Rebinding, Temperatur) & Modul-Governance (F-027, F-074) | `AiTaskConfigurationRepository`, `LlmConfigurationRepository` |
| `AiPromptSanitizer` | Zentrale grenzenbewusste PII-Maskierung (E-Mail, IBAN, IPv4, IPv6, JWT/Bearer/API-Tokens, Luhn-validierte Kartennummern, Telefonnummern sowie bekannte Personennamen unter Erhalt von Fachkennungen wie `CHG#`/`APP#`/`INC#` und ISO-Daten), Zeichenbudget-Begrenzung, XML-Delimiter-Neutralisierung, `<think>`-Bereinigung, balancierte JSON-Extraktion sowie Output-Validierung & Prompt-Echo-Abwehr (`App\Services\Llm\AiPromptSanitizer`, F-027, F-028, F-046) | `OllamaClient`, `TicketAiAssistantService`, `AppProcurementAiAssistantService` |
| `AppProcurementAccessService` | Zentrale Autorisierungs- und Zugriffslogik (Single Source of Truth) für Beschaffungsakten und Prüf-Gates: löst echte Custom-Role-Slugs inkl. `base_role`, Service-Center-Mitgliedschaften, aktive IRM-Stellen sowie zeitlich gültige Stellvertretungen (`user_deputies`) auf und stellt Multi-DBMS-portable SQL-Prädikate für Listenabfragen und Globale Suche bereit (F-046) | `UserRepository`, `RoleRepository`, `ServiceCenterRepository`, `IrmRepository`, `UserDeputyRepository` |
| `AppProcurementAiAssistantService` | KI-gestützte Dokumentenanalyse hochgeladener Herstellerunterlagen (Produktblätter, Angebote, TOMs, AVV, Zertifikate) zur Vorbefüllung von Antrags- und Fachbereichs-Gate-Formularen inkl. Quellenbeleg und Auflagen-Entwurf (`AiTask::PROCUREMENT_DOC_ANALYSIS`, F-046) | `ProcurementDocumentExtractorService`, `AiConfigurationService`, `AuditLogRepository` |
| `AppProcurementBlueprintService` | Verwaltung, Versionierung und DAG-Validierung flexibler Beschaffungs-Blueprints (konfigurierbare Phase 0 Triage `stage_0_triage`, permanente Governance-Pflichtrollen, parallele/bedingte Prüf-Gates, erweiterte UND/ODER-Bedingungs-Engine, `auto_approve_condition`, `required_document_categories`, Go-Live `transition_config`, F-046, F-056) | `AppProcurementBlueprintRepository`, `AuditLogRepository` |
| `AppProcurementPdfService` | Generierung des mehrseitigen, druckfertigen und standardisierten PDF-Prüf- und Freigabe-Dossiers nach `docs/gui_guidelines.md` (Design-Tokens, semantische Status-Badges, dynamischer mehrzeiliger Zeilenumbruch ohne Truncation, alle 10 Prüf- und QS-Abschnitte inkl. Status-Chronologie), zentraler Metadaten-Verwaltung (`system_settings`) und kryptografischem SHA-256-Integritätssiegel (F-046, F-052) | `AppProcurementRepository`, `AppProcurementGateRepository`, `AuditLogRepository` |
| `AppProcurementReportingService` | Aggregation und Auswertung von Beschaffungs-Kennzahlen, Durchlaufzeiten, SLA-Einhaltungsquoten, Fachbereichs-Engpässen sowie strukturierter CSV-Export für das Prozessmanagement (F-053) | `AppProcurementRepository`, `AppProcurementGateRepository`, `AppProcurementBlueprintRepository`, `AuditLogRepository` |
| `AppProcurementService` | Gesamter Lebenszyklus der Anwendungsbeschaffung (`APP#`), DAG-Gate-Orchestrierung, erweiterte Bedingungsauswertung (UND/ODER-Regelgruppen, verzögerte Gate-Referenzen `gate.<key>.<field>`), automatische Gate-Freigabe (`auto_approve_condition`), Pflichtdokumenten-Prüfung (`required_document_categories`), Live-Duplikatprüfung, LIFO-Wiedereröffnungsregel (F-055) sowie konfigurierbare 1-Klick Go-Live Transition (`transition_config`, F-046, F-056) in CMDB (`CI#`), SAM (`CTR#`, Lizenzpool) und Change Management (`CHG#`) | `AppProcurementRepository`, `AppProcurementGateRepository`, `AppProcurementBlueprintRepository`, `AuditLogRepository` |
| `AppProcurementSlaService` | Berechnung, Überwachung und Stopwatch-Pausensteuerung von SLAs in Beschaffungsvorgängen und Gates, Ermittlung kumulierter Liegezeiten und Auslösung von Eskalationsstufen (F-053) | `SlaCalculatorService`, `AppProcurementRepository`, `AppProcurementGateRepository`, `AppProcurementBlueprintRepository`, `AppProcurementSlaRepository`, `SlaRepository`, `UserRepository`, `AuditLogRepository` |
| `AppProcurementTestService` | Vollständige Test- und Qualitätssicherungs-Dokumentation für Anwendungsbeschaffungsverfahren: Verwaltung strukturierter Testfall-Matrizen, Screenshot-Nachweiserfassung mit SHA-256 Hash und Inline-Vorschau, Validierung von Freigabesperren, Gate-Delegation und Vorbefüllung von Standard-Testfällen aus Blueprints (F-047) | `AppProcurementTestCaseRepository`, `AppProcurementRepository`, `AppProcurementGateRepository`, `AuditLogRepository` |
| `ApprovalHubService` | Modul- und vertraulichkeitsbewusste Aggregation aller offenen Genehmigungen eines Benutzers (inkl. Stellvertreter & 4AP-Selbstfreigabesperre) über Tickets, Changes/CAB, Anwendungsbeschaffung, Schwachstellen-4AP-Ausnahmen und aktive IRM-Rezertifizierungskampagnen für Startseite & zentralen Hub `/orders?tab=approvals` (F-092) | `ApprovalHubSummaryDto`, `TicketService`, `ChangeWorkflowRepository`, `AppProcurementService`, `VulnerabilityExceptionRepository`, `IrmRepository` |
| `ApprovalWorkflowService` | Mehrstufige Genehmigungsketten für Changes & Service Requests | `WorkflowRepository`, `UserDeputyRepository`, `TicketApproval` |
| `AssetDisposalService` | Revisionssichere DIN 66399 Entsorgungsdokumentation und irreversibler CI-Statuswechsel auf decommissioned | `AssetDisposalRepository`, `CmdbRepository`, `AuditLogRepository` |
| `AssetLabelService` | Barcode- & QR-Code-Generierung für CMDB-Etiketten | `CmdbRepository`, `cmdb_cis` |
| `AttachmentService` | Sicheres Speichern & Streamen von Datei-Uploads mit Magic-Byte-Prüfung | `TicketRepository`, `TicketAttachment` |
| `AuditLoggerService` | Transaktionssicheres Schreiben, Filtern (inkl. Datumsbereich, Akteur, Entitäts-ID & Multi-DBMS-Volltextsuche), Zählen (`countByFilter`) und Kennzahlen-Aggregation (`getSummaryStats`) des revisionssicheren Audit-Trails (F-094) | `AuditLogRepository`, `AuditLog`, `AuditLogFilterDto` |
| `AuthService` | Benutzerauthentifizierung, Session-Init & Brute-Force-Schutz | `UserRepository`, `User` |
| `BareMetalSetupService` | Pre-Flight-Prüfung, .env-Setup & Konfigurations-Generatoren für Linux Bare-Metal (Apache/Nginx/Systemd) sowie Windows Server mit IIS 10+, PHP-FastCGI & Windows Task Scheduler (F-020, F-059) | `BareMetalPreFlightResultDto`, `BareMetalSetupConfigDto`, `GeneratedConfigFilesDto`, `storage/install/` |
| `CannedResponseService` | Verwaltung wiederverwendbarer Textbausteine (Canned Responses), Shortcut-Validierung & XSS-sichere Single-Pass Platzhalter-Interpolation (`PlaceholderEngine`, F-032) | `CannedResponseRepository`, `ServiceCenterRepository`, `UserRepository`, `AuditLoggerService` |
| `CategoryService` | Zentrales Kategorien-Management, Validierung, Slug-Generierung, n:m Service-Center-Zuordnung, Scopes und transaktionssicheres Audit-Logging (F-044) | `TicketCategoryRepository`, `AuditLoggerService` |
| `ChangeManagementService` | Eigenständiges ITIL Enterprise Change Management (F-018 / F-071 / F-090 / F-093 / F-101): RFCs (`changes`) inkl. serverseitiger Paginierung (`countChanges`, `listChanges` mit `OFFSET` statt 150er-Limit), Entwurfs-/Änderungsbearbeitung (`/changes/{id}/edit`), Live-Konfliktprüfung (`detectConflicts`), transaktionsfähiger Delegation aus dem Schwachstellenmanagement, Phasenübergängen (`ChangePhase` inkl. `draft`), Kommentaren, Anhängen, Teilaufgaben, Asset-/CI-Change-Listen (`listChangesForCi`), Ticket-Links & Ausbringungstypen | `ChangeManagementRepository`, `ChangeRequest`, `UpdateChangeRequestDto`, `PaginationDto`, `ChangeDeploymentType` |
| `ChangeTemplateService` | Verwaltung eigenständiger Change-Vorlagen (`change_templates`, inkl. `is_public` für Endanwender, Form-Schema & DAG-Workflows, F-071) | `ChangeTemplateRepository`, `ChangeTemplate` |
| `ChangeWorkflowService` | Eigenständige CAB-Genehmigungs- und DAG-Workflow-Engine für Changes (`change_approvals`, `change_workflow_steps`, F-071) | `ChangeWorkflowRepository`, `ChangeApproval`, `ChangeWorkflowStep` |
| `ChangeEmailService` | Bidirektionale E-Mail-Kommunikation direkt aus Changes inkl. `[CHG#...]`-Antwort-Matching im Ingest (auch bei deaktiviertem Ticketing, F-071) | `ChangeEmailRepository`, `ChangeEmail`, `SmtpQueueService` |
| `ProcurementEmailService` | Bidirektionale E-Mail-Kommunikation direkt aus Beschaffungsakten (`APP#YYYY-MM-DD-XXXX`): mandantenbezogener Versand über das Service-Center-Postfach, F-022-Antworten/Weiterleiten, optionale Gate-Zuordnung & „Warten auf Hersteller“-SLA-Pause, Inbound-Matching inkl. Schutz vertraulicher Service-Center und sicherem Anhang-Import (MS Graph & IMAP) mit Text-Extraktion (auch bei deaktiviertem Ticketing, F-072) | `AppProcurementEmailRepository`, `AppProcurementRepository`, `AppProcurementGateRepository`, `AppProcurementSlaService`, `SmtpQueueService`, `AuditLogRepository` |
| `CmdbDiscoveryService` | Auto-Discovery-Ingest für Hardwarescans & Netzwerk-Agenten | `CmdbApiKeyRepository`, `CmdbRepository` |
| `CmdbService` | CI-Inventar inkl. serverseitiger Paginierung (`getAllCis`/`countCis`, F-101), Beziehungen, Lebenszyklen, Verantwortlichkeiten & automatische 1-CI-Schwachstellen-Rekorrelation bei CI-Anlage/-Aktualisierung/-Statuswechsel (F-090) | `CmdbRepository`, `CmdbTypeTemplateRepository`, `VulnerabilityCorrelationService`, `PaginationDto` |
| `CiBaselineService` | Erstellung, Freigabe, Versionierung und Side-by-Side Diffs von Konfigurations-Baselines (Soll-Zustände, F-043) | `CiBaselineRepository`, `CmdbRepository`, `AuditLogRepository` |
| `CiDriftDetectionService` | Automatische Erkennung unautorisierter Abweichungen (Configuration Drift) aus Discovery/Ingest, Statusgruppen-Filterung (`getDrifts`), Notizen sowie Auflösungs- und Revert-Workflows inkl. validierter Status-/Typ-Wiederherstellung (F-043, F-094) | `CiDriftRepository`, `CiBaselineRepository`, `CmdbRepository`, `AuditLogRepository` |
| `CiTopologyService` | Rekursive Graphtraversierung für interaktive Topologie-Karten und Berechnung des Kaskadenauswirkungsbereichs (Blast Radius, F-043) | `CiTopologyRepository`, `CmdbRepository` |
| `CiPolicyEvaluationService` | Zyklische Audit-Engine zur Validierung von CMDB-Datenqualitätsregeln (`missing_owner`, `missing_relationship`, etc., F-043) | `CiPolicyRepository`, `CmdbRepository`, `AuditLogRepository` |
| `CiChangeExecutionService` | Verwaltung geplanter CI-Attributänderungen im Change Management und atomare Übernahme in die CMDB bei Change-Abschluss (F-043) | `CiChangeAttributeRepository`, `CmdbRepository`, `AuditLogRepository` |
| `ContractService` | Lifecycle von IT-Verträgen inkl. serverseitiger Paginierung (`getAllContracts`/`countContracts`, F-101), Fristenberechnung (Kündigungsvorwarnung 90/60/30 Tage), Asset-Verknüpfung | `ContractRepository`, `UserRepository`, `AuditLogRepository`, `PaginationDto` |
| `CsatService` | Customer Satisfaction Feedback-Loops mit kryptografischen Tokens | `CsatRepository`, `TicketFeedback` |
| `CustomGroupService` | Zuweisungsgruppen innerhalb von Service-Centern (ESM) | `CustomGroupRepository`, `ServiceCenterGroup` |
| `DatabaseGrantGeneratorService` | Generierung von RDBMS-Berechtigungsskripten für das 3-User-Rollenmodell (Principle of Least Privilege & Audit-Härtung, F-030) | MySQL, PostgreSQL, SQL Server Dialekte |
| `DatabaseMigrationService` | Ausführung & Protokollierung von Multi-DB-Migrationen | `schema_migrations`, DDL-Dialekte |
| `DemoModeService` | Öffentlicher Demo-Modus (F-073): Fail-Closed 1-Klick-Rollen-Login, schneller Rollenwechsel mit Audit-Trail sowie vollständiger, lock- & wartungsgeschützter Multi-DBMS-Demo-Reset (`MySQL`/`PgSQL`/`SQLSRV`/`SQLite`, Frische-Seeding mit ephemeren Passwörtern, `storage/`- & `custom-scheme.css`-Bereinigung) | `App\Core\DemoMode`, `ColorSchemeService`, `UserRepository`, `AuditLogRepository`, `DemoLoginRequestDto`, `DemoResetResultDto` |
| `DocumentationLocaleService` | Mehrsprachige Auflösung der In-App-Dokumentation (`docs/{locale}/`) entlang `LocaleRegistry::resolveFallbackChain()` mit kanonischer Pfadnormalisierung, strengem `realpath()`-Path-Traversal-Schutz, Fallback-Erkennung (`ResolvedDocumentationFileDto`) sowie einheitlicher Sidebar-Katalog- und Kurztitel-Aufbereitung (`formatSidebarEntryTitle()`, `buildCatalogEntry()`, F-075) | `LocaleRegistry`, `LocaleContext`, `ResolvedDocumentationFileDto` |
| `DocumentationVisibilityService` | Konfigurierbare Sichtbarkeit der Benutzer-Handbücher (Master, Rollen-Guides, 16 Modul-Handbücher) inkl. Modulstatus-Obergrenze, Rollen-Whitelist-Auflösung, `USER_MANUAL.md`-Kapitelfilterung und Audit-Logging (F-067) | `ModuleRepository` (`system_settings`), `ModuleManagementService`, `AuditLoggerService` |
| `ExportService` | CSV- & JSON-Exporte mit Schutz vor Formula Injection | `ImportExportTemplateRepository` |
| `ExternalCmdbConflictService` | Erkennung und Auflösung von Synchronisationskollisionen zwischen ServiceAnker und Quellsystemen (`local_wins`, `remote_wins`, `ignore`, F-045) | `CmdbSyncConflictRepository`, `CmdbRepository`, `ExternalCmdbWriteBackService`, `AuditLogRepository` |
| `ExternalCmdbSyncService` | Inbound-Synchronisation externer CIs (z. B. aus i-doit JSON-RPC) in den lokalen Shadow-Cache inkl. Hashing und Konflikterkennung (F-045) | `CmdbExternalConnectorRepository`, `CmdbRepository`, `CmdbSyncConflictRepository`, `AuditLogRepository`, `ExternalCmdbAdapterFactory`, `ExternalCmdbAdapterInterface`, `IdoitJsonRpcAdapter` |
| `ExternalCmdbWriteBackService` | Asynchrones Queuing und API-Pushing operativer CI-Änderungen (z. B. Change-Abschluss, Statuswechsel) an externe Quellsysteme (F-045) | `CmdbRepository`, `CmdbExternalConnectorRepository`, `CmdbSyncQueueRepository`, `AuditLogRepository`, `ExternalCmdbAdapterFactory`, `ExternalCmdbAdapterInterface`, `IdoitJsonRpcAdapter` |
| `GdprAnonymizerService` | BSI-/DSGVO-Pseudonymisierung geschlossener Altdaten | `UserRepository`, `TicketRepository` |
| `GlobalSearchService` | Modulübergreifende, vollständig lokalisierte Spotlight-Schnellsuche über alle aktiven Module (Tickets, Service-Katalog, Major Incidents, Beschaffung, Verträge, Lizenzen, CMDB, Wissensdatenbank, Benutzer, Changes, Problems, IRM, Systemstatus, Schwachstellen) unter strikter Berücksichtigung von Modulaktivierung, RBAC und Mandantengrenzen (F-040, F-084, F-094) | `ServiceCenterRepository`, `ModuleManagementService`, `MajorIncidentRepository` (`tickets`, `service_catalog_items`, `major_incidents`, `app_procurement_requests`, `contracts`, `software_licenses`, `configuration_items`, `kb_articles`, `users`, `change_request_details`, `problems`, `org_positions`, `irm_certification_campaigns`, `monitored_services`, `service_centers`, `vulnerability_*`) |
| `ImapIngestService` | Automatisiertes E-Mail-Parsing & Ticket-Erstellung via IMAP | `MailAccountRepository`, `MailIngestLog` |
| `LocaleService` | Hybride Sprach- & Lokalisierungssteuerung (F-074): Auflösungskette (Demo/Cookie, `users.locale`, `Accept-Language`, Instanz-Standard), Admin-Konfiguration in `system_settings` inkl. Audit-Trail sowie Abdeckungsstatistik installierter Sprachpakete (`lang/*/manifest.php`) | `LocaleRegistry`, `LocaleContext`, `Translator`, `LocaleFormatter`, `LocaleMiddleware`, `LocaleController`, `UserRepository`, `AuditLogRepository` |
| `ImportService` | CSV- & JSON-Importe mit Validierung & Konfliktbehandlung | `ImportJobRepository`, `ImportExportRegistry` |
| `ImportExportTemplateService` | Verwaltung von Feld-Mapping-Vorlagen für Datenaustausch | `ImportExportTemplateRepository` |
| `IrmCertificationScheduleService` | Periodische Rezertifizierungs-Turnusse je Anwendung/CI (`irm_certification_schedules`, Migration `089`), globale Standardwerte (`system_settings`), fail-closed Prüfer-Auflösung, driftfreie Kalender-Stichtagsfortschreibung bei Kampagnenabschluss, Hybrid-Automatik (Soll-Soll Auto-Start / Soll-Ist Snapshot-Erinnerung & Auto-Start), 4 deduplizierte `mail_queue`-Kategorien sowie Pflichtbegründung bei Deaktivierung/Verschiebung (F-105) | `IrmCertificationScheduleRepository`, `IrmRepository`, `CmdbRepository`, `UserRepository`, `AuditLoggerService`, `IrmService` |
| `IrmLifecycleService` | Überwachung von befristeten Rollen & Orchestrierung des täglichen Rezertifizierungs-Turnuslaufs (F-105) | `IrmRepository`, `IrmCertificationScheduleService` |
| `IrmProvisioningConnectorService` | Verwaltung, SSRF-/TLS-gehärteter Verbindungstest und Webhook-Ausführung (`GRANT`/`REVOKE`) für anwendungsbezogene oder globale IRM-Provisionierungs-Schnittstellen inkl. `Crypto::encrypt()` und Anti-Credential-Rebinding (F-100) | `IrmProvisioningConnectorRepository`, `CmdbRepository`, `AuditLoggerService`, `UrlSafetyValidator` |
| `IrmProvisioningService` | Automatisierte Bereitstellung von Rechten auf Zielsystemen (LDAP, Webhook-Konnektoren, manuelle Tickets inkl. `manual_ticket_id`-Verlinkung & manuellem Fallback für fehlgeschlagene Jobs, F-100) | `IrmRepository`, `IrmProvisioningConnectorService`, `TicketRepository`, `IrmProvisioningQueueItem` |
| `IrmService` | Identity & Rights Management, Berechtigungsanträge, JML-Workflows, Soll-Nacherfassung im Review, Null-Soll-Bestätigung & zweistufige Kombi-Rezertifizierungskampagnen (`Soll-Soll -> Soll-Ist`, F-014, F-103, F-104, F-106) | `IrmRepository`, `IrmTargetSystemService`, `PermissionGrantRequest`, `CaptureSollEntitlementDto` |
| `IrmTargetSystemService` | Soll-Ist-Abgleich (Reconciliation) für Zielsystem-Snapshots inkl. Ausschluss in Phase 1 entzogener Rechte (F-106) | `IrmTargetSystemRepository` |
| `KnowledgeBaseService` | Verwaltung, Multi-DBMS-portable Volltext-/Kategorie-Suche & serverseitige Paginierung (`countArticles`, `countSearchArticles`, `ESCAPE '!'`, 2-Zeichen-Suchbegriffe & interne Runbooks, F-093 / F-101) sowie transaktionssichere Bearbeitung/Löschung von Wissensartikeln, FAQs & Lösungen inkl. Deflection | `UpdateKbArticleDto`, `PaginationDto`, `KbArticle`, `AuditLogRepository` |
| `LicenseComplianceService` | Software-Lizenz-Compliance (SAM) inkl. serverseitiger Paginierung (`getAllLicenses`/`countLicenses`, F-101), Soll-Ist-Abgleich, Unter-/Überdeckungsprüfung, Sitzzuweisungen | `SoftwareLicenseRepository`, `AuditLogRepository`, `PaginationDto` |
| `LdapAuthService` | Authentifizierung von Active Directory / OpenLDAP Benutzern | `LdapConfigRepository` |
| `LdapClientService` | Bind- und Suchoperationen gegen LDAP-Verzeichnisse | `LdapClientInterface` |
| `LdapSyncService` | Periodischer Benutzer- & Gruppensynchronisations-Lauf | `LdapGroupMappingRepository`, `UserRepository` |
| `LlmConfigurationService` | Verwaltung von LLM-Prompts & Verbindungsdaten (Ollama/APIs) | `LlmConfigurationRepository` |
| `LogRotationService` | Plattformunabhängige, datenbankfreie `copytruncate`-Log-Rotation (64-KiB-Streaming, Gzip, Symlink-/Pfad-Containment), Generationen-Bereinigung, `install_report_*`-Retention sowie Log-Volumen-Prüfung für `SystemHealthService` (F-096) | `LogRotationConfigDto`, `LogRotationResultDto`, `storage/logs/` |
| `MailAccountService` | Konfiguration & Statusprüfung eingehender Postfächer | `MailAccountRepository` |
| `MailAdministrationService` | Globale E-Mail-Einstellungen & Dispatch-Profile | `MailSettingsRepository`, `MailCenterProfileRepository` |
| `EmailTemplateService` | Mehrsprachige, bearbeitbare System-E-Mail-Vorlagen (`email_notification_templates.locale`), 4-stufige Kaskade (SC+Locale → Global+Locale → `lang/{locale}/emails.php` → Fallback-Kette), Platzhalter-/Block-Rendering (`{#key}...{/key}`, `{signature}`) & Versandsteuerung (F-068, F-074) | `EmailNotificationTemplateRepository`, `MailAdministrationService`, `AuditLoggerService` |
| `MailMonitorService` | Überwachung von Ingest-Fehlern, Queue-Status & Logs inkl. automatischer Token-Redaktion für sensible Sicherheits-/CSAT-Mails (`auth.password_reset`, `ticket.csat_survey`), Mandantenisolation vertraulicher Service-Center sowie Ticketing-Modul-Guard beim Ticket-Reprocessing (F-065) | `MailMonitorRepository`, `ModuleManagementService` |
| `MacroExecutionService` | Verwaltung und atomare Transaktionsausführung mehrstufiger 1-Klick-Aktions-Makros auf Tickets inkl. `TicketStateMachine`-Prüfung und aggregiertem Audit-Logging (`macro_executed`, F-032) | `TicketMacroRepository`, `CannedResponseService`, `TicketRepository`, `UserRepository`, `TicketStateMachine`, `PriorityMatrixService`, `SlaCalculatorService`, `AuditLoggerService` |
| `MajorIncidentService` | ITIL v4 Major Incident Management (Krisen-Workflow, Incident-Swarming, Stakeholder-Broadcasts, War-Room-Koordination, PIR-Generierung) | `MajorIncidentRepository`, `MajorIncidentTimelineRepository`, `TicketRepository`, `StatusPageService`, `WebhookQueueService`, `AuditLogRepository` |
| `ModuleManagementService` | Modulare Architektur, Feature-Toggles & 4-Augen-Freigabe | `ModuleRepository`, `system_settings` |
| `NavigationService` | Single Source of Truth für Hauptnavigation & Startseiten-Widget „Navigation & Schnellzugriff“ (F-054): RBAC- & Modulfilterung in typisierte DTOs inkl. Admin-4AP-Zählerbadge (`NavigationItemDto::$badgeCount`, F-094), E-Mail-Administration als modulunabhängige Kern-Infrastruktur (F-065) sowie klar getrennter Admin-Domänen (*Service-Konfiguration*, *Automatisierung & KI*, *Benutzer & Zugriff*, *System & Betrieb* mit getrennten Ansichten *Plattform & Oberfläche* `/admin/settings/platform` & *Systembetrieb & Technik* `/admin/settings/system`, F-099) | `ModuleManagementService`, `MajorIncidentRepository`, `PermissionGrantRequestRepository` |
| `MaintenanceModeService` | Aktivierung/Deaktivierung des Wartungsmodus (inkl. Schreibrechteprüfung auf das Flag) & Drain-Guard für Worker | `storage/maintenance.flag` |
| `MonitoringIngestService` | Ingestion externer Monitoring-Alarme via Webhook | `MonitoringTokenRepository` |
| `MsGraphClientService` | Microsoft 365 Graph API Client via OAuth2 Client Credentials | `MsGraphClientInterface` |
| `NotificationPreferenceService` | Modulare Benachrichtigungs-Präferenzen nach Fachbereich und Ereignis, 1-Klick-Presets, Schutz unumgehbarer Sicherheits-Mails, Prüfung vor E-Mail-Enqueueing (F-038), Modul-Filterung (F-065) sowie rollen-/berechtigungsabhängige Event-Filterung (`isEventRelevantForUser`) mit Präferenz-Erhalt bei deaktivierten Modulen oder ausgeblendeten Events (F-093) | `NotificationPreferenceRepository`, `UserRepository`, `AuditLogRepository`, `ModuleManagementService` |
| `OidcAuthService` | OpenID Connect / OAuth2 SSO mit PKCE, Discovery, JIT-Provisioning & Claim-Mapping | `OidcConfigRepository`, `UserRepository`, `RoleRepository`, `AuditLoggerService` |
| `PasswordResetService` | Sichere Kennwort-Zurücksetzen-Workflows mit SHA-256 Tokens | `PasswordResetRepository`, `PasswordReset` |
| `ProblemService` | ITIL v4 Problem Management (Ursachenanalyse, 5-Why-Methodik, Workaround-Broadcasting an Incidents, Auto-Closing verknüpfter Störungen, KEDB-Drafts & Change-Request-Verknüpfung) | `ProblemRepository`, `ProblemLinkRepository`, `CmdbRepository`, `AuditLogRepository`, `TicketRepository`, `KnowledgeBaseRepository`, `ChangeManagementRepository` |
| `ProcurementDocumentExtractorService` | Sichere lokale Text-Extraktion aus hochgeladenen Herstellerunterlagen (PDF, DOCX, TXT, Markdown) inkl. Seiten-/Abschnittsmarkern und Prompt-Delimiter-Sanitizing für die KI-Beschaffungsanalyse (F-046) | `app_procurement_attachments`, `storage/attachments/procurement/` |
| `PriorityMatrixService` | Berechnung von Prioritäten aus Impact und Urgency | `SlaRepository` |
| `ReportingService` | Aggregation von ITSM-KPIs (MTTR, First Contact Resolution) | `ReportingRepository` |
| `RoleService` | Verwaltung von RBAC-Rollen (inkl. Bearbeiten von Custom-Rollen & Basistyp-Änderung `F-097`), Rechten, Dual Control (4-Augen inkl. Zielbenutzer-Selbstfreigabesperre, Privilegienparität & `isRolePrivileged()`) | `RoleRepository`, `PermissionRepository`, `PermissionGrantRequestRepository`, `UserRepository` |
| `RoutingRuleService` | Ereignisgesteuerte Dispatching- & Zuweisungs-Regeln an Service-Center und Agenten | `SlaRepository`, `RoutingRule` |
| `ScimProvisioningService` | Standardisierte SCIM 2.0 Inbound-Provisioning REST-API (RFC 7643 / RFC 7644) für Cloud-IdPs (Entra ID, Okta), Bearer-Token-Validierung (SHA-256), Sofort-Deprovisionierung bei Mitarbeiteraustritt, PATCH-Handling, Rollen- und Center-Mappings sowie Audit-Logging | `ScimTokenRepository`, `ScimMappingRepository`, `UserRepository`, `RoleRepository`, `AuditLoggerService`, `ModuleManagementService` |
| `ServiceCatalogValidator` | JSON-Schema-Validierung dynamischer Service-Katalog-Felder | `ServiceCatalogRepository` |
| `ServiceCenterScopeService` | Zentraler Fail-Closed-Governance-Service für Service-Center-Zuständigkeit und Teamlead-Mandate (F-095, Option A „Fähigkeit × Mandat“: `resolveAccessibleCenterIds()`, `resolveLeadCenterIds()`, `canLeadCenter()`, `assertCanLeadCenter()`, `resolveActiveCenterLeadUsers()`, ohne Admin-Wildcard für Custom-Rollen) | `ServiceCenterRepository`, `UserRepository`, `ServiceCenterMemberRole` |
| `ServiceCenterService` | Verwaltung von Enterprise Service Centers (Mandanten) inkl. getrennter Steuerung von Teamleads (`lead`) und Bearbeitern (`agent`) für Personen, Custom- und LDAP-Gruppen (`SyncServiceCenterHandlersDto`, F-095) | `ServiceCenterRepository`, `UserRepository` |
| `SlaCalculatorService` | Präzise Netto-SLA-Berechnung mit Geschäftszeiten, Pausen & dynamischer SC-Lead-Eskalation (F-095, ohne statische Fallback-Adresse, inkl. Locale, Opt-Out, Deduplizierung & Verteiler-Fallback) | `SlaRepository`, `SlaProfile`, `SlaPause`, `ServiceCenterScopeService`, `MailCenterProfileRepository` |
| `SmartSearchService` | Volltextsuche & Keyword-basierte Lösungsvorschläge | `KnowledgeBaseRepository` |
| `SmtpQueueService` | Asynchrones Einreihen & Versenden ausgehender E-Mails | `MailQueueItem` |
| `SslCertificateService` | SSL/TLS-Zertifikatsverwaltung & Validierung von PEM-Schlüsseln | `SslSettingsRepository` |
| `StatusPageService` | Verwaltung von Diensten, Vorfällen & öffentlichen Statusseiten | `StatusPageRepository`, `MonitoredService` |
| `SystemHealthService` | Echtzeitprüfung von Datenbank, allen 12 `storage/`-Verzeichnissen (inkl. On-Demand-Erkennung), Read-Only-Code-/Konfigurationsschutz (`APP_ENV`- & Demo-bewusst, F-098), Log-Volumen (`LogRotationService`, F-096) & Warteschlangen inkl. konkreter Handlungsschritte (`action_items`) | System-Metriken, `LogRotationService` |
| `TemplateManagementService` | Dynamische Ticket- und Formularvorlagen | `ServiceCatalogRepository` |
| `TicketDeflectionService` | Messung & Protokollierung von Self-Service-Ticketvermeidung | `TicketDeflectionLogRepository` |
| `TicketEmailService` | E-Mail-Kommunikation innerhalb von Ticket-Threads, Antworten (Reply) & Weiterleiten (Forward) inkl. RFC-5322 Threading | `TicketEmailRepository`, `TicketEmail` |
| `TicketAiAssistantService` | ITIL-Fachservice für KI-Assistenten (Antwortvorschläge, 3-Punkte-Zusammenfassung, Triage & KB-Drafts) unter Einhaltung der 6 KI-Leitplanken | `TicketRepository`, `ServiceCenterRepository`, `AiTaskConfigurationRepository`, `AuditLogRepository` |
| `TicketService` | Kernlogik für Störungs- & Serviceanfrage-Management inkl. mandantenisoliertem Listen-/Paginierungszähler (`countTicketsForUser`, F-094 / F-101 / F-102), Bulk-Delegation, Netto-SLA und atomarem Audit-Trail; nutzt wie alle 29 paginierten Listen- & Reporting-Ansichten das zentrale `PaginationDto` + `views/partials/pagination.php` (inkl. Viewport-Tabellenrahmen `.table-viewport-card`, `View::tableViewportClass()`/`tableViewportAttrs()`, `Auto`-Standardmodus mit gerätelokalem `sa_vp_rows`-Cookie und `public/assets/js/modules/table_viewport.js` für alle 22 Einzel-Tabellen-Views & 3 bedingte Ansichten) | `TicketRepository`, `Ticket`, `TicketFilterDto`, `PaginationDto` |
| `TicketStateMachine` | Rollenbasierte ITIL- & Individual-Zustandsübergänge (`StateMachineMode`), Übergangs-Matrizen, Presets & Pflichtfeldprüfungen (F-036) | `TicketStatus`, `StateMachineMode`, `TicketStateMachineConfigDto`, `AuditLoggerService`, `system_settings` |
| `TicketCollaborationService` | Verwaltung direkter Ticket-Beteiligungen / Zuarbeiten (5 Ziel-Typen, Lebenszyklus, Vertraulichkeits-Bestätigung, Empfängerauflösung, F-077) | `TicketCollaborationRepository`, `TicketRepository`, `UserRepository`, `ServiceCenterRepository`, `CustomGroupRepository`, `IrmRepository`, `AuditLoggerService` |
| `TicketCustomFieldFormatterService` | Lokalisierte Anzeige-Aufbereitung validierter Service-Request- und IRM-Zusatzfelder (`FormattedCustomFieldDto`, `TicketCustomFieldsViewDto`): löst IDs (`ci_id`/`cmdb_ci`, `entitlement_id`, `target_position_id`, `target_user_id`, `irm_queue_item_id`, `campaign_id`, `cert_item_id`) in Klartext-Entitäten auf, übersetzt Enum-/Auswahlcodes (`position`/`user`, `permanent`/`temporary`, `IrmQueueAction`, `IrmProvisioningType`, `IrmDeltaStatus`), dedupliziert ID-/Namenspaare, formatiert Kalenderdaten locale-bewusst und blendet leere optionale Felder aus | `CmdbRepository`, `IrmRepository`, `UserRepository`, `FormattedCustomFieldDto`, `TicketCustomFieldsViewDto` |
| `TicketTransferService` | Übergabe von Tickets zwischen Teams & Service-Centern | `TicketRepository`, `AuditLogRepository` |
| `TotpService` | RFC 6238 TOTP Multi-Faktor-Authentifizierung, lokale SVG QR-Code-Generierung & Notfall-Wiederherstellungscodes | `UserRepository`, `AuditLoggerService`, `AssetLabelService` |
| `UserDeputyService` | Verwaltung persönlicher und zeitlich befristeter Stellvertreter-Regelungen für Genehmigungen und Freigaben (F-039) | `UserDeputyRepository`, `UserRepository`, `AuditLoggerService` |
| `UserService` | Benutzerverwaltung, Selbstsperrenschutz, Zurücksetzen des Fehlbedienungszählers (`resetFailedLoginAttempts`) & Profilpflege | `UserRepository`, `User`, `ResetFailedLoginAttemptsDto` |
| `UserQuickLinkService` | Verwaltung benutzerspezifischer Schnellzugriffe (Quick-Links / Pins) in der Topbar, URL-Sicherheitsvalidierung, Sortierung und Audit-Logging (F-040) | `UserQuickLinkRepository`, `AuditLoggerService`, `UserQuickLink` |
| `UserUiPreferenceService` | Verwaltung, Whitelist-Validierung, Pflichtspalten-Schutz und Reset benutzerspezifischer UI-Tabellenpräferenzen (10 konfigurierbare Ticket-Metadaten-Spalten unterhalb des vollbreiten Betreffs, `TablePreferencesDto`, F-076) | `UserRepository`, `TablePreferencesDto` |
| `WebhookQueueService` | SSRF-gesicherter asynchroner Versand von Webhook-Ereignissen | `WebhookRepository`, `WebhookQueueItem` |
| `SbomImportService` | Abhängigkeitsfreier CycloneDX-/SPDX-SBOM-Parser, manuelle Komponentenpflege inkl. modulbewusster 1-CI-Rekorrelation, CMDB-Sicherheitsklassifizierung mit automatischer Finding-Risiko-/SLA-Neuberechnung & SHA-256-Auditierung (F-081 / F-086 / F-088 / F-090) | `CmdbRepository`, `CiSoftwareComponentRepository`, `VulnerabilityCorrelationService`, `VulnerabilityService`, `AuditLoggerService` |
| `VulnerabilityAccessService` | Hybride Zugriffs- & Vertraulichkeits-Isolation für Schwachstellen-Findings (Service-Center, CI-Eigentum/IRM-Stelle, Revisor Read-Only, F-081) | `ServiceCenterRepository`, `CmdbRepository` |
| `VulnerabilityRiskScoringService` | Kontextbasierte Risikobewertung aus CVSS v3/v4, CISA-KEV-Eskalation, FIRST EPSS, CI-Schutzbedarf, Netzwerk-Exposition & ISB-Override (F-081) | `VulnerabilityAdvisory`, `ConfigurationItem` |
| `VulnerabilityService` | Kern-Lebenszyklus für Advisories & Findings (`VUL#`), Risiko-Overrides, Zuweisungen, Kommentare & atomares Audit-Logging (F-081) | `VulnerabilityFindingRepository`, `VulnerabilityAdvisoryRepository`, `VulnerabilitySlaPolicyRepository`, `AuditLoggerService` |
| `VulnerabilityExceptionService` | Formale befristete Risikoakzeptanzen & kompensierende Ausnahmen im 4-Augen-Prinzip (Selbstfreigabesperre, atomares `pending`-Update, SLA-Pause, F-081) | `VulnerabilityExceptionRepository`, `VulnerabilityFindingRepository`, `AuditLoggerService` |
| `VulnerabilitySlaService` | Verwaltung der Remediation-SLA-Matrix, zyklische Vorwarn-/Bruchprüfung, 14-Tage-Ausnahme-Erinnerung & automatische Wiedereröffnung (F-081) | `VulnerabilitySlaPolicyRepository`, `VulnerabilityFindingRepository`, `VulnerabilityExceptionRepository`, `WebhookQueueService` |
| `VulnerabilityCorrelationService` | Mehrstufige Advisory-Korrelation & batch-optimierte Bestands-Rekorrelation (CMDB mit Wortgrenzen-/Stoppwort-Filter, SBOM CPE 2.3/PURL, SAM, Watchlists) inkl. Ping-Pong-geschützter Wiedereröffnung, Stale-Match-Hygiene, F-085-Konfliktmarkierung & konsolidierter Benachrichtigung (F-082, F-086) | `VulnerabilityAdvisoryRepository`, `VulnerabilityFeedRepository`, `CiSoftwareComponentRepository`, `CmdbRepository`, `VulnerabilityCorrelationRunRepository`, `VulnerabilityExclusionRuleRepository`, `AuditLoggerService`, `NotificationPreferenceService` |
| `VulnerabilityFeedSyncService` | Orchestrierung öffentlicher Feed-Synchronisationen, Anti-Credential-Rebinding & Air-Gap Offline-Bundle-Importe (JSON/XML/CSV/ZIP, F-082) | `VulnerabilityFeedRepository`, `VulnerabilityFeedAdapterFactory`, `VulnerabilityCorrelationService` |
| `VulnerabilityTriageService` | Advisory-Triage-Workflow (`affected` → Findings, `not_affected` mit Pflichtbegründung für BSI/NIS2), Gruppen-/Listen-Bulk-Triage mit Fail-Safe-Schutz & konsolidiertem Audit-Log sowie Watchlist-Verwaltung (F-082, F-085) | `VulnerabilityAdvisoryRepository`, `VulnerabilityFeedRepository`, `VulnerabilityService`, `VulnerabilityExclusionService`, `AuditLoggerService` |
| `VulnerabilityExclusionService` | Verwaltung, Fail-Closed-Ablaufprüfung (`review_due_at`), 14-Tage-Erinnerungen, 1-Klick-Review und automatische/rückwirkende Fail-Safe-Auswertung periodisch geprüfter Produkt-/Hersteller-Ausschlussregeln (inkl. CISA KEV bei 0 Bestandstreffern & 100 %-Multi-Produkt-Abdeckung, F-085) | `VulnerabilityExclusionRuleRepository`, `VulnerabilityAdvisoryRepository`, `VulnerabilityFeedRepository`, `AuditLoggerService`, `ClockInterface` |
| `VulnerabilityNotificationService` | Hybrid-Benachrichtigungs-Dispatcher für das Schwachstellenmanagement (F-087): rendert alle 7 bearbeitbaren DE/EN-System-E-Mail-Vorlagen (`SystemEmailTemplate` + `EmailTemplateService`) in Empfängersprache, respektiert `NotificationPreferenceService`, isoliert vertrauliche Service-Center, schließt Antragsteller von 4AP-Freigabemails aus und versendet Einzelmails (4AP/manuell kritisch) bzw. konsolidierte Sammel-Mails (Scanner, SLA, Fristen, Rekorrelation) idempotent über `mail_queue` | `PDO`, `ClockInterface`, `EmailTemplateService`, `NotificationPreferenceService`, `ServiceCenterRepository` |
| `VulnerabilityMitigationTemplateService` | CRUD- & Audit-Verwaltung wiederverwendbarer Vorlagen für kompensierende Maßnahmen, Begründungsentwürfe und Standardlaufzeiten im 4-Augen-Ausnahmeprozess (F-088) | `PDO`, `VulnerabilityMitigationTemplateRepository`, `AuditLoggerService`, `ClockInterface` |
| `VulnerabilityVexExportService` | Datenschutzbereinigter, SHA-256-auditierter VEX-Export in **OpenVEX v0.2.0 JSON** und **CSAF 2.0 VEX JSON** (F-089) ohne interne CMDB-Hostnamen, IPs oder Benutzer-Klarnamen inkl. automatischem Status `fixed` bei vollständig behobenen Findings und optionaler Begründungs-Anonymisierung | `VulnerabilityAdvisoryRepository`, `AuditLoggerService`, `ClockInterface` |
| `Vulnerability\VulnerabilityProductNormalizer` | Feed-übergreifende Hersteller-/Produkt-Normalisierung (`vendor_norm`/`product_norm`), OSV-Ökosystem-Fallback sowie heuristische Titel-Extraktion für CERT-Bund-RSS-Feeds (F-085) | – (statischer Domänen-Helper) |
| `VulnerabilityAssetMatcherService` | 5-stufige deterministische Host-zu-CMDB-Korrelation, persistentes Mapping, Shadow-IT-Warteschlange & modulbewusste 1-Klick-Auflösung/CI-Anlage mit `SystemModule::CMDB`-Guard (F-083 / F-090) | `CmdbRepository`, `VulnerabilityScannerRepository`, `VulnerabilityFindingRepository`, `ModuleManagementService`, `AuditLoggerService` |
| `VulnerabilityScannerIngestService` | Push-/Pull-/Upload-Ingestion externer Scanner, Dry-Run, Multi-Scanner-Deduplizierung, Vollscan-Auto-Close & Regressions-Reopen (F-083) | `VulnerabilityScannerRepository`, `ScannerAdapterFactory`, `VulnerabilityAssetMatcherService`, `VulnerabilityService` |
| `VulnerabilityItsmBridgeService` | Modul-bewusste 1-Klick-Erzeugung von Changes (delegiert an `ChangeManagementService`), Incidents & Problems, Patch-Kampagnen (`VCMP#`), modulgeschützter Closed-Loop-Change-Hook & Auto-Eskalation (F-084 / F-090) | `VulnerabilityCampaignRepository`, `VulnerabilityFindingRepository`, `ChangeManagementService`, `ModuleManagementService` |
| `VulnerabilityReportingService` | Mandantenisolierte Security-KPIs, Aging-Buckets, MTTR, Top-CVEs/Assets & CSV-Compliance-Export mit Formula-Injection-Schutz (F-084) | `VulnerabilityFindingRepository`, `VulnerabilityAdvisoryRepository`, `VulnerabilityExceptionRepository`, `VulnerabilityScannerRepository` |
| `VulnerabilityPdfReportService` | Abhängigkeitsfreie ISO-32000-1 PDF-Compliance-Berichte (BSI/ISO 27001/NIS2) inkl. SHA-256-Nachweis im Audit-Log (F-084) | `VulnerabilityReportingService`, `VulnerabilityAdvisoryRepository`, `VulnerabilityExceptionRepository`, `AuditLoggerService` |
| `VulnerabilityAiAssistantService` | Optionale Human-in-the-Loop KI-Entwürfe (`vulnerability_advisory_summary`, `vulnerability_triage_draft`), Ollama-Only für vertrauliche Center & Prompt-Sanitizing (F-084) | `VulnerabilityAdvisoryRepository`, `VulnerabilityFeedRepository`, `LlmConfigurationRepository`, `ServiceCenterRepository` |
| `Vulnerability\VulnerabilityHttpClient`, `VulnerabilityFeedAdapterInterface`, `VulnerabilityFeedAdapterFactory`, `CsafFeedAdapter`, `CertBundRssFeedAdapter`, `CisaKevFeedAdapter`, `NvdCveFeedAdapter`, `FirstEpssFeedAdapter`, `OsvFeedAdapter` | SSRF-/XXE-/Proxy-gesichertes Feed-Adapter-Framework für CERT-Bund/BSI WID (CSAF 2.0 & RSS), generische CSAF-Provider, CISA KEV, NVD 2.0, FIRST EPSS & OSV.dev (F-082) | `UrlSafetyValidator`, `NormalizedAdvisoryDto` |
| `Vulnerability\ScannerAdapterInterface`, `ScannerAdapterFactory`, `GenericJsonScannerAdapter`, `SarifScannerAdapter`, `ConfigurableCsvScannerAdapter`, `OpenVasScannerAdapter`, `TenableScannerAdapter`, `DefenderTvmScannerAdapter`, `QualysVmdrScannerAdapter`, `WazuhScannerAdapter` | Einheitliches Scanner-Adapter-Framework (Push/Pull/Upload, XXE-sicheres XML, CSV-Parser) für Generic JSON, SARIF 2.1.0, CSV, OpenVAS/Greenbone, Tenable/Nessus, Defender TVM, Qualys VMDR & Wazuh (F-083) | `VulnerabilityHttpClient`, `CsvParser`, `NormalizedScanBatchDto` |

---

## 11. Betrieb, Deployment & Monitoring

### 11.1 Container-Architektur
Die offizielle Bereitstellung erfolgt über Docker und Docker Compose:
* **Service `app`:** Webserver und PHP-Laufzeitumgebung für Anwender- und API-Requests.
* **Service `worker`:** Dedizierter Container für periodische Hintergrund-Aufgaben (`/usr/local/bin/serviceanker-entrypoint.sh` / CLI-Dispatcher `bin/worker.php`).
* **Service `db`:** MySQL 8.4 LTS Datenbank (`serviceanker_db`) mit persistentem Volume (`db_data`).
* **Service `mailpit`:** Lokaler Test-Mailserver mit Weboberfläche (in Entwicklungsumgebungen).

### 11.2 Zero-Touch Deployment & Nativer Bare-Metal-/IIS-Betrieb (F-020, F-059, F-091)
ServiceAnker stellt vollständig zweisprachige (Deutsch & Englisch) Deployment-Skripte für alle Betriebssysteme sowie für den containerfreien Betrieb auf Linux und Windows Server bereit. Die Sprache wird direkt beim Skriptstart abgefragt (Vorauswahl anhand `.env` bzw. System-/UI-Locale) oder deklarativ via `--locale=de|en` / `--lang=de|en` (PowerShell auch `-Locale`/`-Lang`) bzw. `APP_LOCALE` gesteuert und automatisch für `.env`, Seeding (`cli/seed.php --locale=...`) sowie `cli/setup_baremetal.php` übernommen:
* **Linux / macOS / WSL 2:** `./deploy.sh` (Container-Stack, optional `--locale=en` / `--lang=en`) bzw. `./deploy.sh --bare-metal` (Apache 2.4 / Nginx + Systemd)
* **Windows (PowerShell):** `.\deploy.ps1` (UTF-8 mit BOM für Windows PowerShell 5.1 & PowerShell 7+; optional `--locale=en` / `-Lang en`; Auswahl zwischen `[1] Docker Compose` und `[2] Native Windows Server Installation mit IIS 10+ & PHP-FastCGI`; schreibt `.env` als UTF-8 ohne BOM mit LF-Zeilenenden) bzw. Direktstart via `.\deploy.ps1 --iis`
* **Windows (Explorer):** Doppelklick auf `deploy.bat` (reines ASCII mit zweisprachiger Fehlerausgabe)
* **IIS 10+ & PHP-FastCGI Artefakte:** `public/web.config` stellt URL-Rewrite auf `index.php`, Dotfile-Schutz, Request-Filtering (`removeServerHeader="true"`, 25-MB-Limit, Methodensperre, Schutz sensibler Dateierweiterungen und Segmente) sowie alle Security-Header bereit. Der `BareMetalSetupService` generiert zusätzlich sprachbewusst (`de`/`en`) `serviceanker-iis-setup.ps1` (AppPool, FastCGI-Pool, `icacls` NTFS-Härtung), `serviceanker-windows-worker-tasks.ps1` (`Register-ScheduledTask` für `bin/worker.php run-all` und `gdpr:cleanup`) – beide mit UTF-8-BOM für Windows PowerShell 5.1 – sowie `serviceanker-php-iis.ini`.

### 11.3 System Health Monitoring
Unter `/admin/settings` (Tab *„System-Diagnose & Lifecycle“* / `?tab=system`) bzw. über den `SystemHealthService` liefert das System Echtzeit-Metriken:
* Status der Datenbankverbindungen und Latenz.
* Füllstand der Warteschlangen (`mail_queue`, `webhook_queue`, `provisioning_queue`).
* Zustand der Dateisystem-Berechtigungen für alle 12 produktiven `storage/`-Laufzeitverzeichnisse (`storage/`, `appearance`, `attachments`, `cache/rate_limits`, `exports`, `imports`, `install`, `locks`, `logs`, `procurement_attachments`, `ssl`, `uploads`) inkl. seiteneffektfreier On-Demand-Prüfung sowie Read-Only-Härtungsprüfung für Anwendungs-Code und Konfiguration (`.`, `public/`, `public/index.php`, `.htaccess`/`web.config`, `app/`, `views/`, `cli/`, `bin/`, `database/`, `lang/`, `.env`; F-098) mit konkreten Härtungsbefehlen für Docker, Linux Bare-Metal und Windows/IIS.
* Ausstehende Datenbankmigrationen.

---

## 12. Entwickler-Leitfaden, Test-Suite & Documentation-as-Code

### 12.1 Ausführen der Test-Suite
ServiceAnker verfügt über eine autonome, extrem schnelle Test-Suite ohne externe Framework-Abhängigkeiten. Alle Tests befinden sich unter `tests/Unit/`.

Ausführung einzelner Tests:
```bash
php -r "require 'tests/Unit/StateMachineTest.php'; (new \Tests\Unit\StateMachineTest())->runAll();"
```

Ausführung der gesamten Test-Suite:
```bash
php bin/test.php
```

### 12.2 Documentation-as-Code: Verbindliche Synchronisationspflicht
Die technische Dokumentation ist integraler Bestandteil des Quellcodes (**Documentation-as-Code**).

> **Verbindliche Regel für Entwickler und KI-Assistenten:**  
> Bei jeder Code-Änderung an Controllern, Services, Repositories, Modellen, Migrationen, Seedern, CLI-Skripten oder Umgebungsvariablen **müssen** die vorliegende Dokumentation (`docs/TECHNICAL_DOCUMENTATION.md`) sowie der Änderungsverlauf in `CHANGELOG.md` (unter `## [Unreleased]`) im selben Commit bzw. Turn aktualisiert werden!

#### Automatisierte Verifikation der Dokumentations-, GUI- & Security-Integrität
Das Skript `bin/verify_docs.php` prüft automatisiert über **14 Kriterien**, ob alle Klassen, CLI-Worker, Migrationen, Konfigurationsparameter, Handbücher, Features, RBAC-Berechtigungen, die Projektstruktur (`docs/FolderTree.md`), die GUI- & View-Richtlinien (`docs/gui_guidelines.md`), die zentralen Security- & Hardening-Invarianten (CLI-SAPI-Guards, Fail-Closed-Session, TLS-Prüfung, strikte CSP), die i18n-Sprachpakete (`lang/{locale}/`) sowie die **zentrale SemVer-Projektversion (`VERSION` ↔ `CHANGELOG.md`) und der einheitliche 4-Zeilen-Kopfbereich aller 86 verwalteten DE-/EN-Dokumente (`App\Core\AppVersion`, `App\Core\DocumentationHeaderValidator`)** synchron und regelkonform gehalten sind:
```bash
php bin/verify_docs.php
```
Die zentrale Projektversion (`VERSION`) wird sowohl von der Anwendung (`App\Core\AppVersion`, Anzeige im angemeldeten App-Footer und in `/admin/settings` über `SystemHealthService`, während der unauthentifizierte Login-Footer aus Härtungsgründen bewusst keine Versionsnummer offenlegt) als auch für alle verwalteten Dokumente genutzt. Bei einem Release lassen sich die Kopfbereiche aller 86 DE-/EN-Dokumente sowie `docs/FolderTree.md` atomar synchronisieren:
```bash
php bin/sync_doc_version.php              # Synchronisiert alle 86 verwalteten Dokumente mit VERSION
php bin/sync_doc_version.php --check      # Verifiziert Versions-Synchronität ohne Schreibzugriff
php bin/sync_doc_version.php --set=X.Y.Z  # Setzt VERSION und synchronisiert alle 86 Dokumente
php bin/generate_folder_tree.php          # Regeneriert docs/FolderTree.md (.gitignore-bewusst via git ls-files + Fallback)
php bin/generate_folder_tree.php --check  # Verifiziert Aktualität inkl. Zeilen-Diff (Exit 0 oder 1)
```
Dieser Check ist im Git Pre-Commit Hook (Installation via `bash bin/install-hooks.sh`) und in der CI/CD Pipeline (`.github/workflows/documentation-check.yml`) verankert. `FolderTreeGenerator` nutzt im Git-Repository `git ls-files --cached --others --exclude-standard` (mit abgesichertem Filesystem-Fallback außerhalb von Git), damit lokal vorhandene `.gitignore`-Dateien (z. B. `.help_local`, `.env.*`, `site/`, Laufzeitdaten unter `storage/`) niemals vom CI-Checkout abweichen; bei Abweichungen geben `--check` und `bin/verify_docs.php` die konkreten Differenzzeilen aus. Commits oder Pull Requests mit undokumentierten Komponenten oder veraltetem `FolderTree.md` werden automatisch abgewiesen bzw. im Hook automatisch aktualisiert.

#### Verfügbarkeit in der Benutzeroberfläche & Modul-Handbücher (F-037, F-060)
Die vorliegende technische Gesamtdokumentation sowie alle Spezifikationen, Rollen-Leitfäden und die **32 detaillierten Modul-Handbücher** aus `/docs` stehen im zentralen Dokumentations-Center (`DocumentationController`) bereit:
* **Einstiegsweiche (`/documentation`):** Leitet Administratoren und Revisoren auf `/documentation/admin`, alle anderen Rollen auf `/documentation/user` weiter.
* **Zweigeteilte Modul-Handbücher (`docs/modules/user/00..15` & `docs/modules/admin/00..15`, F-060):** Für die Anwendungs-Basis (`00_base.md`) sowie für jedes der 15 Systemmodule (`App\Enums\SystemModule`, Methoden `manualBasename()`, `userManualDocPath()`, `adminManualDocPath()`) existieren jeweils ein dediziertes **Benutzer-Handbuch** und ein **Administrator-Handbuch** nach einheitlichem 5-Kapitel-Raster.
* **Administrativer Dokumentations-Explorer (`/documentation/admin`):** Vollansicht mit allen 16 Benutzer- und 16 Admin-Modulhandbüchern, 1-Klick-Umschalter zwischen Benutzer- und Admin-Handbuch desselben Moduls (`counterpartDoc`), vereinheitlichter einklappbarer Navigations-Sidebar (`views/partials/doc_explorer_sidebar.php`), einklappbaren Kategoriegruppen (mit Zähler-Badges, intelligentem Standardzustand und `localStorage`-Persistenz), mehrzeiligen bereinigten Dokumenttiteln (ohne redundante Kategorie-/Modulnummern-Präfixe, mit kompaktem Feature-ID-Kennzeichen), mehrwortfähiger Live-Suche inkl. Auto-Expand und Druckansicht sowie direkten Handbuch-Buttons je Modul-Kachel in `/admin/settings/platform?tab=modules` und fokussierter Handbuch-Sichtbarkeitssteuerung unter `/admin/settings/platform?tab=documentation` (F-099).
* **Benutzer-Dokumentations-Explorer (`/documentation/user`):** Rollen- und modulstatusabhängig gefilterter Katalog für Melder und Fachbearbeiter (deaktivierte Systemmodule werden via `is_module_enabled()` dynamisch ausgeblendet).
* **Sidebar-Footer-Einstieg:** Direktzugriff über den Link *„ServiceAnker Dokumentation“* (bzw. responsives SVG-Icon im eingeklappten Zustand) ganz unten in der linken Navigationsleiste.
* **Wissensdatenbank:** Zentrale Kachel *„Dokumentations-Center & Handbücher“* in `/kb`.
