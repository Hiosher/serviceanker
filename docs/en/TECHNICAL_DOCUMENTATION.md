# ServiceAnker – Complete Technical Documentation

> **Version:** 1.4.0  
> **Target Audience:** Software Developers, System Architects, DevOps Engineers & System Administrators  
> **Scope:** Entire system (architecture, web app, API, services, CLI workers, databases & container infrastructure)  
> **Related Documents:** [Administrator Manual](ADMIN_MANUAL.md) · [Permissions & Roles Reference](PERMISSIONS.md) · [Security & Hardening Guide](hardening.md) · [User Manual](USER_MANUAL.md)

---

## Table of Contents

1. [System Overview & Architecture Vision](#1-system-overview--architecture-vision)
2. [Technology Stack & System Requirements](#2-technology-stack--system-requirements)
3. [Architectural Patterns & Code Conventions](#3-architectural-patterns--code-conventions)
4. [Core Framework & Request Lifecycle](#4-core-framework--request-lifecycle)
5. [Database Layer & Multi-DB Support](#5-database-layer--multi-db-support)
6. [Domain Model & ITIL Business Modules](#6-domain-model--itil-business-modules)
   - 6.1 [Ticketing Core & State Machine](#61-ticketing-core--state-machine)
   - 6.2 [Net SLA & Holiday Calendar](#62-net-sla--holiday-calendar)
   - 6.3 [Enterprise Change Management (ECM), Approval Workflows & Delegates](#63-enterprise-change-management-ecm-approval-workflows--delegates)
   - 6.4 [CMDB / Asset Tracking & Auto-Discovery](#64-cmdb--asset-tracking--auto-discovery)
   - 6.5 [Identity & Rights Management (IRM)](#65-identity--rights-management-irm)
   - 6.6 [Enterprise Service Management (ESM) & Service Centers](#66-enterprise-service-management-esm--service-centers)
   - 6.7 [Knowledge Base, Smart Search & LLM Deflection](#67-knowledge-base-smart-search--llm-deflection)
   - 6.8 [Customer Satisfaction (CSAT)](#68-customer-satisfaction-csat)
   - 6.9 [Status Page & Maintenance Mode](#69-status-page--maintenance-mode)
   - 6.10 [Configurable Import/Export Module](#610-configurable-importexport-module)
   - 6.11 [Problem Management & Root Cause Analysis (RCA)](#611-problem-management--root-cause-analysis-rca-f-031)
   - 6.12 [Major Incident Management (MIM) & Live War Room](#612-major-incident-management-mim--live-war-room-f-033)
   - 6.13 [Canned Responses & 1-Click Action Macros](#613-canned-responses--1-click-action-macros-f-032)
   - 6.14 [IT Contract Management & Software License Compliance (SAM)](#614-it-contract-management--software-license-compliance-sam-f-035-f-110)
   - 6.15 [Application Procurement & Software Onboarding](#615-application-procurement--software-onboarding-f-046-f-047-f-048-f-049-f-050-f-052-f-053-f-055-f-063)
   - 6.16 [Global Corporate Design, Color Schemes & Display Modes](#616-global-corporate-design-color-schemes--display-modes-f-061-f-062)
   - 6.17 [Internationalization (i18n) & Multilingual Support](#617-internationalization-i18n--multilingual-support-f-074)
7. [Interfaces & External Integrations](#7-interfaces--external-integrations)
   - 7.1 [Email Integration (IMAP, SMTP Queue, MS Graph API)](#71-email-integration-imap-smtp-queue-ms-graph-api)
   - 7.2 [LDAP / Active Directory Integration](#72-ldap--active-directory-integration)
   - 7.3 [REST & Asynchronous Fetch APIs](#73-rest--asynchronous-fetch-apis)
   - 7.4 [Webhooks & Monitoring Ingest](#74-webhooks--monitoring-ingest)
8. [Background Workers & Scheduling](#8-background-workers--scheduling)
9. [Security, Compliance & Audit Architecture](#9-security-compliance--audit-architecture)
10. [Configuration Reference (.env) & Service Catalog](#10-configuration-reference-env)
    - 10.1 [Complete Service & Component Catalog](#101-complete-service--component-catalog)
11. [Operations, Deployment & Monitoring](#11-operations-deployment--monitoring)
12. [Developer Guide, Test Suite & Documentation-as-Code](#12-developer-guide-test-suite--documentation-as-code)

---

## 1. System Overview & Architecture Vision

**ServiceAnker** is a highly secure, multi-tenant Enterprise ITSM and CMDB system compliant with ITIL v4 standards. The system was built following the **Zero-Dependency Principle** for the backend core: it deliberately avoids heavyweight third-party frameworks in the application core to guarantee maximum performance, complete independence from external release cycles, and uncompromising audit security (BSI IT-Grundschutz, GDPR).

### Core Principles
* **Zero-Dependency Core:** Custom, lightweight PSR-4 autoloader, Dependency Injection container, router, and CSRF/session engine.
* **Strict Type Safety:** Consistent use of `declare(strict_types=1);`, typed Data Transfer Objects (`readonly class`), and PHP 8.2+ Backed Enums for all fixed domain states.
* **Strict Layer Separation:** Clear boundaries between Controllers (HTTP handling), Services (business logic & transaction boundaries), Repositories (persistence via PDO), and Models (pure domain entities without SQL).
* **Multi-Database Capability:** Equal first-class support for MySQL 8.4 LTS, PostgreSQL 14+, and Microsoft SQL Server (sqlsrv).
* **Audit-Proof Immutability (Append-Only):** Complete audit logging of all state-changing actions within the same database transaction.

### High-Level Architecture Diagram

```mermaid
graph TD
    Client["Browser / REST API Client / Monitoring Webhook"] -->|HTTP / HTTPS| WebServer["Web Server / Entrypoint (public/index.php)"]
    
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
        WebCtrl --> DTOs["Typed DTOs"]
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
        Services --> MailQueue["mail_queue (Asynchronous Dispatch)"]
        Services --> WebhookQueue["webhook_queue (Outbound Events)"]
    end
```

---

## 2. Technology Stack & System Requirements

### Backend & Runtime Environment
* **PHP:** Version 8.2 or higher (production standard in containers: **PHP 8.4 CLI & FPM/Apache**).
* **Required PHP Extensions:**
  * `pdo`, `pdo_mysql` (default)
  * `pdo_pgsql` (for PostgreSQL deployments)
  * `pdo_sqlsrv` (for MS SQL Server deployments)
  * `openssl` (AES-256-GCM cryptography, certificate validation)
  * `fileinfo` (MIME-type magic-byte validation for uploads)
  * `json` (structured data, envelope serialization)
  * `ldap` (Active Directory / OpenLDAP integration)
  * `curl` (MS Graph API, outbound webhooks, LLM integration)
  * `mbstring`, `iconv` (multibyte string processing)

### Supported Databases
* **MySQL 8.4 LTS** / MySQL 8.0+ (default in the bundled Docker Compose stack)
* **PostgreSQL 14+** (dialect support via `QueryNormalizer`)
* **Microsoft SQL Server 2019+** (Azure SQL / On-Premise)

### Frontend
* **Standard:** Semantic HTML5, native CSS Custom Properties (`--bg-surface`, `--primary`, etc.) including a tiered **Slate Dark Mode (F-061)** (`html[data-theme="dark"]` plus automatic OS detection via `@media (prefers-color-scheme: dark)` and flicker-free server-side rendering via the `serviceanker_theme` cookie).
* **JavaScript:** Modular Vanilla JS (ES6+ modules under `public/assets/js/modules/`: static core modules `api.js`, `i18n.js`, `forms.js`, `scroll_preservation.js`, `searchable_select.js`, `sidebar.js`, `topbar.js`, `user_menu.js`, `theme.js`, `modal.js`, plus dynamically loaded business and admin modules `table_viewport.js`, `portal_profile.js`, `smart_search.js`, `deflection.js`, `catalog.js`, `collision.js`, `ticket_collaboration.js`, `ticket_actions.js`, `tickets.js` including `public/assets/js/ticket-ai-assistant.js`, `major_incidents.js`, `ldap.js`, `docs.js`, `procurement.js`, `procurement_email.js`, `procurement_blueprint_designer.js`, `cmdb_assets.js`, `contracts.js`, `irm.js`, `vulnerability.js`, `admin_users_rbac.js`, `admin_service_routing.js`, `admin_templates.js`, `admin_catalog_macros.js`, `admin_mail.js`, `admin_integrations.js`, and `admin_settings.js`; central entrypoint `public/assets/js/app.js` with on-demand dynamic `import()` based on DOM markers), Fetch API, zero external CDN dependencies (100% GDPR-compliant and offline-capable).
* **Declarative UI Actions, Unified Toast System & Scroll Preservation (F-041, F-066, F-111):** Centralized dialog and notification system (`modal.js`) for accessible confirmations (`confirm`, `alert`, `prompt`), hybrid HTTP error modals (`initServerErrorModal` combined with `Session::flashErrorModal()`, `Response::abort()`, and `views/errors/http_error.php`), and the mandatory unified bottom-right toast notification system (`toast`, `toast.success/info/warning/error/dismissAll`, `initServerFlashToasts`): all server-side `Session::flash()` messages (both app and guest layouts via `views/partials/flash_messages.php` using zero-FOUC markers plus a `<noscript>` fallback) and all client-side JS toasts share one stack (differentiated auto-dismiss: success 4.5s, info 5s, warning 8s with progress bar and hover/focus pause; errors persist until manually closed; max 5 visible, duplicate protection, "Dismiss all" at 3+ toasts; WCAG 2.1 AA; CI-enforced in `bin/verify_docs.php`). Complemented by global automatic scroll preservation (`scroll_preservation.js`, `ServiceAnker.preserveScroll()`, one-time `sessionStorage` with 15s TTL) for `.app-scroll-area`, `window`, and `.table-responsive` across same-page `POST` reloads, `data-confirm` actions, and JS reloads (yielding to explicit `#hash` anchors, tab/page switches, and `data-scroll-reset="true"`), plus global declarative event delegation (`forms.js`) for `data-confirm`, `data-modal-open`, `data-modal-close`, `data-dismiss-alert`, `data-toggle-target`, `data-hide-target`, `data-scroll-to`, `data-stop-propagation`, `data-submit-on-change`, `data-copy-text`, `data-copy-target`, `data-print-page`, `data-reload-page`, and `data-history-back` without inline JavaScript, including centralized same-origin URL validation (`buildSafeInternalUrl()`) against DOM XSS and open redirects.
* **View Rendering & Layout Enrichment:** `App\Core\View::render()` centrally prepares cross-cutting layout data (`navigationGroups`, `navigationTiles`, `quickLinks`, `currentPath`), and domain controllers (e.g., `TicketController::show()` with `$decidableApprovalIds`) pass precomputed decision flags instead of service instances so templates under `views/` remain completely free of service/container calls.
* **Icons:** Inline SVG rendering via `App\Core\IconHelper`.

### Containers & Infrastructure
* **Docker Engine:** 24+ with Docker Compose v2.
* **Hardware Requirements:** Min. 2 GB RAM (4 GB recommended), 2 cores, 2 GB disk space for container images & volumes.
* **Default Ports:**
  * `8080`: Web application
  * `3306`: MySQL database
  * `8025`: Mailpit Web UI (development/test environment)
  * `1025`: Mailpit SMTP server

---

## 3. Architectural Patterns & Code Conventions

The system follows strict architectural rules (as defined in `docs/architecture_decisions.md`):

### 3.1 Strict Types & Mandatory DTOs
* Every PHP class declares `declare(strict_types=1);` on its first line.
* **Magic arrays are forbidden:** Data passed between controllers and services is transmitted exclusively in typed, immutable Data Transfer Objects (e.g., `CreateIncidentDto`, `ChangeTicketStatusDto`, `SubmitFeedbackDto`).
* **Superglobal Encapsulation:** Direct access to `$_GET`, `$_POST`, `$_FILES`, and `$_SERVER` is forbidden in the service and repository layers. Input is abstracted through `App\Core\Request`.

### 3.2 PHP 8.2+ Backed Enums
All domain states, classifications, and roles are defined as native Backed Enums under `App\Enums\`:
* `TicketStatus`: `new`, `assigned`, `in_progress`, `pending_customer`, `pending_vendor`, `resolved`, `closed`
* `StateMachineMode`: `itil`, `custom`
* `Priority`: `low`, `medium`, `high`, `critical`
* `Impact`: `low`, `medium`, `high`
* `Urgency`: `low`, `medium`, `high`
* `TicketType`: `incident`, `service_request`, `problem` (Change Management has been a standalone domain in `changes` since F-071)
* `UserRole`: `admin`, `revisor`, `teamlead`, `agent`, `approver`, `asset_manager`, `requester`
* `ChangeCategory`: `release`, `update`, `maintenance`, `emergency_patch` (complemented by `ChangeRiskLevel`, `ChangeTargetType`, `ChangeOutcome`)
* `ChangePhase`: `submitted`, `cab_review`, `scheduled`, `implementing`, `pir_review`, `completed`, `rejected`, `cancelled`

### 3.3 Three-Layer Separation (Model vs. Repository vs. Service)
| Layer | Namespace | Responsibility | Permitted | Forbidden |
| :--- | :--- | :--- | :--- | :--- |
| **Model** | `App\Models` | Domain entity, data encapsulation (`readonly` properties) | Getters, state checks | SQL queries, PDO, business logic |
| **Repository** | `App\Repositories` | Persistence & database access | Prepared statements, hydration | Transaction control, status validation, events |
| **Service** | `App\Services` | ITIL business logic, orchestration | Transaction authority (`beginTransaction`), event dispatching | Direct HTML output, superglobals |

---

## 4. Core Framework & Request Lifecycle

The core framework resides under `app/Core/` and provides the foundational base infrastructure:

### 4.1 Autoloader (`App\Core\Autoloader`)
A high-performance PSR-4-compatible autoloader. It maps namespaces such as `App\` to `app/` and `Tests\` to `tests/`. Registration takes place in `public/index.php` and `cli/bootstrap_cli.php`.

### 4.2 Dependency Injection Container (`App\Core\Container`)
A lightweight IoC container with singleton and factory support:
* Supports automatic constructor reflection for services and controllers including circular-dependency detection (`$resolving` stack preventing infinite recursion).
* Registers foundational interfaces such as `PDO`, `ClockInterface`, `EventDispatcher`, `MsGraphClientInterface`, and `LdapClientInterface`.

### 4.3 Request & Response (`App\Core\Request`, `App\Core\Response`)
* `Request::capture()` encapsulates the HTTP request (method, URI, headers, body, query parameters, uploaded files, and IP address considering trusted proxies) and natively supports both Apache/Nginx and Microsoft IIS FastCGI (`HTTP_X_ORIGINAL_URL`, `UNENCODED_URL`, and `REDIRECT_HTTP_AUTHORIZATION`, F-059).
* `Response` generates HTTP responses (HTML views, redirects, binary downloads, or JSON envelopes) and sends security headers by default (`X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`; complemented by `Permissions-Policy: camera=(), microphone=(), geolocation=()` in `public/.htaccess` as well as COOP/CORP/CSP in `docker/apache-security.conf` and `public/web.config`).

### 4.4 Router & Middleware Pipeline (`App\Core\Router`, `App\Middleware\MiddlewareInterface`)
The router registers HTTP routes (`GET`, `POST`, `PUT`, `PATCH`, `DELETE`) and manages two middleware tiers based on `App\Middleware\MiddlewareInterface`:
1. **Global Middleware (executed on every request):**
   * `HttpsEnforcementMiddleware`: Enforces HTTPS and HSTS when configured.
   * `MaintenanceModeMiddleware`: Checks the maintenance flag (`storage/maintenance.flag`) and redirects regular users to a maintenance lockout page (admins with bypass permission remain permitted).
   * `CsrfMiddleware`: Validates CSRF tokens for all state-changing HTTP methods (`POST`, `PUT`, `PATCH`, `DELETE`).
   * `RevisorReadOnlyMiddleware`: Blocks operational agent and IT mutation actions for users with the `revisor` role (HTTP 403 Read-Only Enforced), while personal employee self-service and approval paths remain enabled.
2. **Route-Specific Middleware:**
   * `AuthMiddleware`: Authentication check and session validation. Supports **Deep-Link & Intended-URL Preservation (F-051)**: unauthenticated GET requests are stored session-bound (`$_SESSION['intended_url']`) and navigated to after successful authentication via `AuthMiddleware::consumeIntendedUrl('/')`. Built-in open-redirect prevention (`AuthMiddleware::isSafeRedirectUrl()`) blocks protocol-relative URLs (`//`, `/\`), external schemes, CR/LF injections, and auth redirect loops.
   * `RbacMiddleware` (`can:<permission>`): Granular RBAC permission enforcement (e.g., `can:ticket.create`, `can:irm.admin`).
   * `ModuleEnabledMiddleware` (`module:<moduleKey>`): Verifies before controller invocation that the corresponding optional business module (`App\Enums\SystemModule`) is enabled (F-019).

### 4.5 Session Management (`App\Core\Session`)
Secure PHP session wrapper with hardened flags:
* `cookie_httponly = true`
* `cookie_samesite = 'Strict'`
* `cookie_secure = true` (in HTTPS and production environments)
* Automatic session ID regeneration on login/re-authentication to prevent session fixation.

### 4.6 Cryptography Engine (`App\Core\Crypto`)
* **Encryption (AES-256-GCM):** All sensitive credentials (SMTP/IMAP passwords, LDAP binds, OAuth secrets, SSL private keys) are encrypted via `Crypto::encrypt()` and decrypted via `Crypto::decrypt()`.
* **APP_KEY Protection:** The key must provide at least 32 bytes (256 bits of entropy).
* **Cryptographic Token Hashing:** Security-critical one-time tokens (password resets, CSAT links, monitoring tokens) are never stored in plaintext—exclusively as SHA-256 hashes (`hash('sha256', $token)`).

### 4.7 Event Dispatcher (`App\Core\EventDispatcher`)
Decouples core domain workflows from downstream side effects:
* Supports synchronous listeners (e.g., SLA recalculation on ticket assignment, status change logging).
* **No blocking I/O calls:** Operations such as email delivery or outbound webhook calls write exclusively to database queues (`mail_queue`, `webhook_queue`) and are processed asynchronously by CLI workers.

### 4.8 Time Abstraction (`App\Core\ClockInterface`, `App\Core\SystemClock`)
* All timestamps are handled exclusively as `DateTimeImmutable` in the **UTC** time zone.
* Services receive timestamps through the injected `ClockInterface`, enabling deterministic testing of SLA escalations and holiday boundaries.

### 4.9 Documentation & Markdown Engine (`App\Core\MarkdownHelper`, `App\Core\NativeDiagramRenderer`)
* **MarkdownHelper (`App\Core\MarkdownHelper`):** Lightweight zero-dependency Markdown-to-HTML converter for the central Documentation Center (`/documentation/admin`, `/documentation/user`, `/documentation`) and Knowledge Base articles.
  * **Dynamic Link Normalization (`normalizeDocLink`):** Context-sensitively transforms Markdown file references (`.md`), relative cross-references, and legacy manual paths into the appropriate target route (`{$docBasePath}?doc=<relative_path>#<anchor>`), preventing broken paths like `/admin/hardening.md`.
  * **List & Enumeration Rendering:** Supports ordered (`1. `, `2. `) and unordered (`- `, `* `, `+ `) lists, multi-level hierarchical nesting, list continuations, and task checklists (`- [ ]`, `- [x]`).
  * **GitHub-Style Alerts:** Converts `> [!NOTE]`, `> [!IMPORTANT]`, `> [!TIP]`, `> [!WARNING]`, and `> [!CAUTION]` into semantic alert boxes.
  * **Mathematical Formulas:** Converts LaTeX formulas (`$$...$$` and `$...$`) into readable Unicode expressions and formula cards.
  * **Dynamic URL Replacement:** Replaces static host URIs at runtime with `APP_URL`.
* **NativeDiagramRenderer (`App\Core\NativeDiagramRenderer`):** Renders Mermaid architecture and flow diagrams offline—without Node.js or JavaScript—into fast, scalable SVG vector graphics.

### 4.10 Security, SSRF & Export Helpers (`UrlSafetyValidator`, `CsvSafetyHelper`)
* **SSRF Protection & Proxy Validation (`App\Core\UrlSafetyValidator`):** Central validation of all outbound HTTP(S) connections (webhooks, OIDC Discovery/JWKS, external CMDB connectors, LLM endpoints) against CWE-918. Rejects non-HTTP(S) protocols, embedded credentials, HTTP redirects, DNS rebinding (`CURLOPT_RESOLVE` IP pinning), and cloud metadata endpoints (`169.254.169.254`, `metadata.google.internal`). On-premise networks can be explicitly allowlisted via `ALLOW_PRIVATE_NETWORK_URLS` and `PRIVATE_NETWORK_ALLOWLIST`; `ipMatchesAllowlist()` also validates `TRUSTED_PROXIES` (IPs & CIDRs) for `X-Forwarded-Proto`. `assertSafeHttpUrl()` blocks unsafe UI links such as `javascript:`/`data:`.
* **CSV Formula Injection Protection (`App\Core\CsvSafetyHelper`):** Central neutralization helper (`sanitizeCell()`, `sanitizeRow()`) against Excel/Calc formula injection (CWE-1236) across all CSV export paths (`=`, `+`, `-`, `@`, tabs, line breaks including leading whitespace).

---

## 5. Database Layer & Multi-DB Support

### 5.1 Multi-DB Architecture (`Database`, `DatabaseConnection`, `QueryNormalizer`)
ServiceAnker supports **MySQL**, **PostgreSQL**, and **Microsoft SQL Server**.
* The `App\Core\Database` class manages PDO connections with `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION` enabled.
* `QueryNormalizer` dynamically translates database-specific SQL dialects at runtime:
  * Boolean literals (`TRUE`/`FALSE` vs. `1`/`0`)
  * Identifier quoting (backticks `` ` ` `` for MySQL, double quotes `" "` for PostgreSQL/SQL Server)
  * String concatenation (`CONCAT()` vs. `||` vs. `+`)
  * Date/time functions (`NOW()`, `CURRENT_TIMESTAMP`, `DATEADD`, `INTERVAL`)
  * JSON column operators

### 5.2 Migration Engine (`cli/migrate.php`, `App\Services\DatabaseMigrationService`)
* The system executes SQL migrations from `database/migrations/` in strict numerical order.
* Dedicated subdirectories exist for non-MySQL dialects (`database/migrations/pgsql/`, `database/migrations/sqlsrv/`).
* **Migrations Table:** `schema_migrations` records the version, filename, and execution timestamp.
* **Portable Migration Executor (`Database::executeMigrationSql()`, `Database::splitMysqlStatements()`):** Because `Database::buildDsnAndOptions()` enforces `PDO::ATTR_EMULATE_PREPARES => false` (`COM_STMT_PREPARE`), `Database::executeMigrationSql()` lexically splits MySQL/MariaDB migration scripts into individual statements, temporarily switches `ATTR_EMULATE_PREPARES` to `true` (restored in `finally`) to execute via MySQL's text protocol (`COM_QUERY` — compatible with `SET NAMES` and `PREPARE`/`EXECUTE`/`DEALLOCATE PREPARE`), and drains all resultsets (`nextRowset()`/`closeCursor()`) to prevent both SQLSTATE `1064`/`1295` errors and PDO Error `2014` across `cli/migrate.php`, `DatabaseMigrationService`, and `DemoModeService`.
* **ETL Table Transfer (`DatabaseMigrationService::TRANSFER_ORDER`):** Covers all domain, workflow, AI, problem, major incident, and macro tables in topological foreign-key order.
* **Concurrency Lock:** An atomic lock prevents simultaneous migration runs during parallel container startups.
* **RDBMS Least-Privilege & Audit Hardening (F-030, F-064):** `cli/migrate.php` (as well as the CLI wrapper `bin/migrate.php`) connects via `Database::getMigrationConnection()`. If `DB_MIGRATION_USERNAME` and `DB_MIGRATION_PASSWORD` are configured, DDL migrations execute using those dedicated credentials; otherwise, the system falls back transparently to `DB_USERNAME`. After successful MySQL migrations (and explicitly via `--sync-grants`), `cli/migrate.php` automatically reconciles missing `UPDATE`/`DELETE` privileges for the runtime user (`DB_USERNAME`) on all base tables except `audit_logs` as well as `SELECT` on `audit_logs` when `DB_AUDIT_READONLY_USERNAME` is configured (`FLUSH PRIVILEGES` runs best-effort because database-scoped migration accounts intentionally lack global `RELOAD`), provided the migration user holds `GRANT OPTION` (otherwise a notice points to `cli/generate_db_grants.php`). For Docker deployments using the integrated MySQL container, `deploy.sh` and `deploy.ps1` start `db` first, verify existing volume credentials against `.env`, automatically provision pre-configured Least-Privilege accounts (`DB_MIGRATION_*`, optional `DB_AUDIT_READONLY_*`) in two passes via `cli/generate_db_grants.php` (pass 1 before `app` startup, pass 2 after initial migrations), and verify actual HTTP readiness of `serviceanker_app` (`/login`) with container log output on startup failure. For interactive selection of the role model (Tier a: Single-User, Tier b: Least Privilege 2-User, Tier c: Compliance 3-User) and target deployment environment (`App\Enums\DeploymentEnvironment`: `docker_local`, `docker_external`, `linux_bare_metal`, `windows_iis`), a guided WebGUI wizard is available under System Settings (`/admin/settings?tab=database`) featuring live diagnostic checks, automatic host-filter/schema prefilling (`%` for Docker vs. `localhost` for Bare-Metal/IIS), an environment-specific SQL/`.env` generator, and step-by-step activation instructions (endpoints: `POST /api/admin/database/generate-grants`, `POST /api/admin/database/verify-hardening`). For Docker stacks, it explicitly calls out container recreation (`docker compose up -d --force-recreate app worker` instead of `restart`), `docker compose exec -T db`, and read-only constraints in `docker-compose.prod.yml`. For shell-based administration, `cli/generate_db_grants.php` (`bin/generate_db_grants.php` including `--env=...`, `--env-snippet`, `--instructions`) works together with `DatabaseGrantGeneratorService`.

### 5.3 Seeder (`cli/seed.php`, `cli/seed_irm.php`, `Database\Seeds\DatabaseSeeder`)
* **Selective Seeding:** Supports two distinct operating modes:
  1. **Base / Core (`--core-only` / `SEED_TEST_DATA=false`):** Initializes exclusively the 6 standard ITIL roles (`roles`), default permissions (`permissions` & `role_permissions`), the system admin account (`admin`), the default service center (`it`), service catalog templates, as well as SLA profiles and routing rules. Zero test data (no dummy users, no sample tickets, no test CIs, no IRM demo seeding) is created.
  2. **Full with Test Data (`--with-test-data` / `SEED_TEST_DATA=true`):** Initializes all core data plus test users for all roles (`revisor`, `teamlead`, `agent`, `approver`, `requester`), 2 sample tickets (`INC-2026-00001` & `SRQ-2026-00002`), 24 CMDB assets across all 6 CI types and 4 statuses (20 infrastructure/application/workplace CIs including `CI-SRV-001`, `CI-DB-001`, `CI-DB-002`, `CI-NET-001`, `CI-GW-001`, `CI-SW-001`..`003`, `CI-CLD-001`..`002`, `CI-WKS-001`..`002` plus 4 IRM CIs) with 46 multi-tier topology relationships (`depends_on`, `connects_to`, `runs_on`, `installed_on`, `backup_of`), ticket/change/contract/status-page asset links, an active SACM production baseline (`BASE#20261001-0001`) with 2 demo drifts, Known Errors (`KEDB-2026-0001`), Knowledge Base articles, and IRM demo data (`IrmSeeder`).
* **Control:** Controlled via the environment variable `AUTO_SEED=true`, the mode `SEED_TEST_DATA=false|true`, and optionally `ADMIN_INITIAL_PASSWORD` (and `ADMIN2_INITIAL_PASSWORD`) to assign custom admin passwords. If no passwords are provided, `DatabaseSeeder` generates independent random one-time passwords (`random_bytes`) for `admin` and `admin2` and enforces a password change on first login (`must_change_password = 1`); `deploy.sh` and `deploy.ps1` display these one-time passwords directly on interactive non-CI terminals upon initial installation (printing only a `docker compose logs app` retrieval hint in non-interactive/CI runs and never persisting them into installation reports). In `APP_ENV=production`, weak default database passwords (`secret_password`, `root_secret`, empty) are strictly rejected by `Database::createConnection()` and the CLI seeders.
* **CLI Invocation:** `php cli/seed.php [--core-only | --with-test-data] [--locale=de|en] [--admin-password=PW]`. Both modes are fully idempotent and support bilingual initial seeding (core templates, role/permission descriptions, SLA profiles, blueprints, IRM master data, and optional demo data according to `APP_LOCALE` or `--locale`, F-074).
* **Automated Demo Reset (`cli/reset_demo.php`, F-073):** Completely and exclusively resets a public demo instance (`APP_DEMO_MODE=true`) via `DemoModeService::resetDemoInstance()` protected by `storage/locks/demo_reset.lock` (`flock`) and a temporary maintenance flag during drop/migrate (Fail-Closed: aborts when demo mode is disabled). Cleans up temporary demo files under `storage/` (including `procurement_attachments/`, `appearance.json`, and `maintenance.flag`), resets `storage/appearance/custom-scheme.css` to default colors, replays all migrations (MySQL/MariaDB, PostgreSQL, MS SQL Server; under SQLite selective data truncation preserving migration master data), and runs `DatabaseSeeder` with the complete 136-permission matrix, system role flags (`is_system`, `base_role`), Dual-Control defaults, and ephemeral random passwords for all 7 demo accounts. Alternatively, when `DEMO_RESET_TOKEN` (>= 32 characters) is set, the Bearer/`X-Demo-Reset-Token`-protected endpoint `POST /api/demo/reset` (`DemoApiController`, with `ignore_user_abort(true)`, HTTP 409 on concurrent runs, `Database::getMigrationConnection()` for DDL least-privilege separation, and an exception in `MaintenanceModeMiddleware`) is available.

### 5.4 Native Bare-Metal Setup Wizard (`cli/setup_baremetal.php`, `App\Services\BareMetalSetupService`)
* **Pre-Flight Check:** Validates PHP version (min. PHP 8.2), loaded database drivers (`pdo_mysql`, `pdo_pgsql`, `pdo_sqlsrv`), required modules (`intl`, `zip`, `imap`, `curl`, `openssl`, `mbstring`, `json`, `fileinfo`), and write permissions in `storage/`.
* **Automated Configuration Generation:** Writes hardened vHosts for Apache 2.4 (`serviceanker-apache.conf`), Nginx (`serviceanker-nginx.conf`), `systemd` units (`serviceanker-worker.service`), logrotate, and crontab to `storage/install/`.
* **Automated Installation Report (`cli/generate_install_report.php`, `InstallationReportDto`):** Generates a complete deployment report in `storage/install/installation_report.md` (Markdown) and `.json` on every deployment (bare-metal or Docker), including a timestamped archive in `storage/logs/`. When Least Privilege (`DB_MIGRATION_USERNAME`) is active, the script verifies runtime connectivity via `SELECT 1` and DDL checks against `Database::getMigrationConfig()`, reads `APP_KEY` directly from container environment variables in read-only production containers, and `deploy.sh`/`deploy.ps1` copy the generated report out of the `app_storage` volume onto the host.
* **Invocation Modes:** Interactive (`php cli/setup_baremetal.php`, including selection of initial language `de`/`en` and writing `APP_LOCALE`/`APP_FALLBACK_LOCALE`), diagnostic mode (`--check`), explicit language selection (`--locale=de|en`), or generation-only (`--generate-only`). Also invocable directly via `./deploy.sh --bare-metal`.

### 5.5 Overview of All Database Migrations
| Migration | Purpose |
| :--- | :--- |
| `001_init_core_rbac_audit.sql` | Base tables: `users`, `roles`, `permissions`, `role_permissions`, `audit_logs` |
| `002_create_tickets_and_comments.sql` | `tickets`, `ticket_comments`, `ticket_attachments`, `ticket_locks` |
| `003_create_sla_and_holidays.sql` | `sla_profiles`, `sla_pauses`, `sla_holidays` |
| `004_create_cmdb_and_approvals.sql` | `cmdb_cis`, `cmdb_ci_relations`, `ticket_asset_links`, `ticket_approvals` |
| `005_enterprise_reporting_and_gdpr.sql` | Reporting structures, GDPR anonymization logs |
| `006_extend_templates_and_catalog.sql` | `service_catalog_items`, ticket templates |
| `007_create_service_centers.sql` | ESM structure: `service_centers`, center assignments |
| `008_create_ldap_configuration.sql` | `ldap_configurations`, `ldap_group_mappings` |
| `009_extend_rbac_and_user_management.sql` | Extended user attributes, deactivation deadlines |
| `010_create_mail_accounts_ms_graph.sql` | `mail_accounts` (IMAP/MS Graph), `mail_queue` |
| `011_create_mail_administration_and_monitor.sql` | `mail_monitor_logs`, mailbox statistics |
| `012_create_status_page_and_maintenance.sql` | `status_page_services`, `status_incidents`, `maintenance_windows` |
| `013_create_cmdb_qr_and_discovery.sql` | CMDB API keys, QR metadata, Auto-Discovery payloads |
| `014_create_webhooks.sql` | `webhook_subscriptions`, `webhook_queue` |
| `015_add_keywords_and_llm_deflection.sql` | Knowledge Base keywords, LLM configuration, deflection logs |
| `017_ticket_email_communication.sql` | `ticket_emails`, thread keys, Message-IDs |
| `018_assign_deflection_use_to_all_roles.sql` | Role permissions for Self-Service Deflection |
| `019_create_csat_feedback_and_options.sql` | `ticket_feedbacks`, CSAT configuration & metrics |
| `020_sla_matrix_and_rules_enhancements.sql` | Customer-specific SLA priority matrices |
| `021_service_center_decommission_and_groups.sql` | Service Center decommissioning, assignment groups |
| `022_create_password_resets.sql` | Secure one-time tokens for password resets |
| `023_create_ssl_settings.sql` | SSL/TLS certificate store & HTTPS enforcement |
| `024_extend_catalog_templates_and_workflows.sql` | Complex Service Catalog workflows |
| `025_create_identity_and_rights_management_irm.sql` | IRM: target systems, entitlements, positions, access requests |
| `026_create_external_database_permissions.sql` | Permissions for external database management |
| `027_create_import_export_module.sql` | `import_jobs`, `import_export_templates`, field mappings |
| `028_complex_workflows_and_orchestration.sql` | Multi-stage approval chains, subtask definitions |
| `029_create_audit_view_ip_permission_and_dual_control.sql` | Audit IP view permission, Dual-Control (four-eyes principle) tables |
| `030_create_enterprise_change_management.sql` | `changes`, CAB boards, change assessments, phase tracking |
| `031_add_positions_to_cmdb_cis.sql` | Linking CMDB assets with organizational positions |
| `032_create_irm_target_system_imports_and_reconciliation.sql` | IRM snapshots, target-vs-actual reconciliation tables |
| `033_create_cmdb_type_templates.sql` | Dynamic attribute templates for CMDB CI types |
| `034_add_subtask_templates_to_service_catalog_items.sql` | Addition of `subtask_templates` to Service Catalog templates for automatic sub-tasks |
| `035_create_module_management_and_dual_control.sql` | Table `module_activation_requests` for technical Dual Control & module flags in `system_settings` |
| `036_ticket_activity_and_user_reads.sql` | Columns `last_activity_at`, `last_activity_author_name`, `last_activity_is_requester` on `tickets` plus `ticket_user_reads` table for agent unread tracking |
| `037_create_ai_task_configurations.sql` | Table `ai_task_configurations` for task-specific AI profiles (model, prompt, temperature, tokens) |
| `038_integrate_ai_domain_assistants.sql` | Addition of `ai_enabled` on `service_centers` (center governance) plus `ai_summary` and `ai_summary_generated_at` on `tickets` (3-bullet condensation cache) |
| `039_add_is_sla_enabled_to_service_catalog_items.sql` | Optional disabling of SLAs at the template level (`is_sla_enabled` on `service_catalog_items` and `is_sla_exempt` on `tickets`) |
| `040_create_problem_management.sql` | Tables `problems`, `problem_incident_links`, `problem_asset_links`, system setting `module.problem_management.enabled`, and RBAC permissions (`problem.view`, `problem.create`, `problem.update`, `problem.delete`, `problem.resolve`) |
| `041_create_major_incident_management.sql` | Tables `major_incidents`, `major_incident_responders`, `major_incident_timeline`, system setting `module.major_incidents.enabled`, and RBAC permissions (`major_incident.view`, `major_incident.declare`, `major_incident.contribute`, `major_incident.broadcast`, `major_incident.manage`, `major_incident.close`) |
| `042_create_canned_responses_and_macros.sql` | Tables `canned_responses`, `ticket_macros`, `ticket_macro_actions`, system setting `module.canned_responses_macros.enabled`, RBAC permissions (`canned_response.view`, `canned_response.use`, `canned_response.manage`, `macro.view`, `macro.use`, `macro.manage`), and initial seeding of default canned responses and 1-click macros |
| `043_create_contracts_and_licenses.sql` | Tables `contracts`, `contract_asset_links`, `software_licenses`, `license_assignments`, `asset_disposals`, system setting `module.contract_and_license_management.enabled`, and RBAC permissions (`contract.view`, `contract.create`, `contract.edit`, `contract.delete`, `contract.manage`, `license.view`, `license.assign`, `license.manage`, `asset.dispose`) |
| `044_create_oidc_and_mfa.sql` | Table `oidc_configs` for Enterprise OpenID Connect / OAuth2 SSO with PKCE, extension of `users` with `oidc_sub`, `totp_secret_encrypted`, `totp_enabled`, `totp_recovery_codes_hash`, and RBAC permissions (`auth_security.manage`, `auth_security.view`, `user.self_mfa`) |
| `045_create_scim_provisioning.sql` | Tables `scim_api_tokens` (SHA-256 hashes) and `scim_group_mappings` for SCIM 2.0 inbound provisioning (RFC 7643 / RFC 7644), `scim_external_id` column on `users`, module default `module.scim.enabled` = 0, and RBAC permissions (`scim.manage`, `scim.view`) |
| `046_create_user_notification_preferences.sql` | Table `user_notification_preferences` for modular per-user email notification preferences by domain and event (F-038), plus RBAC permission `user.notifications.manage` for all standard roles |
| `047_extend_approvals_with_positions_groups_and_deputies.sql` | Extension of `ticket_approvals` with `approver_source`, `deputy_user_id`, `decided_by_user_id`, `position_id`, `custom_group_id`, `ldap_group_name`, plus `user_deputies` table for profile- and step-based delegations (F-039) and RBAC permission `user.deputies.manage` |
| `048_create_user_quick_links.sql` | Table `user_quick_links` for user-defined topbar quick-access pins (F-040), plus RBAC permissions `user.quick_links.manage` and `search.global` for all standard roles |
| `049_create_dynamic_dual_control_and_privileged_roles.sql` | Dynamic Dual Control management (`requires_dual_control` in `permissions`) and extension of `permission_grant_requests` with `grant_type` and `target_user_id` for privileged role assignments (F-042) |
| `050_create_service_configuration_management_sacm.sql` | Service Configuration Management (SACM) – tables for baselines (`ci_baselines`, `ci_baseline_items`), drift tracking (`ci_drifts`), planned change attributes (`ci_change_attributes`), and policy rules/violations (`ci_policy_rules`, `ci_policy_violations`) (F-043) |
| `051_create_category_management_and_service_center_mapping.sql` | Central Category Management & n:m Service Center assignment – tables `ticket_categories` and `category_service_centers` including scopes (`tickets`, `kb`), default category seeding, and RBAC permissions (`category.manage`, `category.view`) (F-044) |
| `052_external_cmdb_connectors_and_sync_queue.sql` | Bidirectional External CMDB Connector & i-doit integration (Federated ITAM/SACM) – tables `cmdb_external_connectors`, `cmdb_sync_queue`, and `cmdb_sync_conflicts`, extension of `configuration_items` with `external_source`, `external_id`, `sync_status`, etc., plus RBAC permissions `cmdb.external.manage`, `cmdb.external.sync`, `cmdb.external.resolve_conflicts` (F-045) |
| `053_create_application_procurement_and_onboarding.sql` | Application Procurement & Software Onboarding – tables `app_procurement_blueprints`, `app_procurement_requests`, `app_procurement_gate_instances`, `app_procurement_comments`, `app_procurement_attachments`, system setting `module.app_procurement.enabled`, AI task profile `procurement_doc_analysis`, default blueprints (SaaS & On-Premise), and RBAC permissions `procurement.*` (F-046) |
| `054_update_application_procurement_enterprise_governance.sql` | Enterprise Governance for Application Procurement – columns for quorum/Dual Control (`required_approvals_count`, `approvals_received_count`), reopening, ad-hoc gates, net SLA & clarification loops (`completion_recipients_json`, `sla_profile_id`, `sla_paused_at`, `total_sla_pause_minutes`), tables `app_procurement_gate_votes` and `app_procurement_clarifications`, plus RBAC permissions `procurement.gate.reopen`, `procurement.gate.adhoc`, `procurement.clarification.request` (F-046) |
| `055_add_procurement_ownership_and_triage_support.sql` | Extension of procurement requests (`app_procurement_requests`) with typed business and technical owners (`business_owner_type`, `business_owner_value`, `technical_owner_type`, `technical_owner_value` prioritizing IRM positions over roles), Phase 0 triage support (Service Center pre-screening and role sign-off before workflow start), and persistent draft resumption (`UpdateProcurementRequestDto`) (F-046) |
| `056_add_target_ci_type_to_procurement.sql` | CMDB CI type mapping for Application Procurement – addition of `default_ci_type` in `app_procurement_blueprints` and `target_ci_type` in `app_procurement_requests` for flexibly defining the target CI type (`CiType`) during 1-click Go-Live transition (F-046) |
| `057_add_governance_form_schema_to_blueprints.sql` | Form builder for Step 2 (Responsibilities, Volume & Budget) – addition of `governance_form_schema_json` in `app_procurement_blueprints` for visual customization of standard governance fields and custom additional fields in the intake wizard (F-046) |
| `058_add_procurement_gate_assign_permission.sql` | RBAC permission `procurement.gate.assign` for reassigning and delegating review gates in application procurement workflows to any role, Service Center, IRM position, or user (F-046) |
| `059_add_procurement_functional_admin_and_roles.sql` | Differentiation of the 3 standard application roles in procurement intake (Business Owner `business_owner`, Functional Administrator `functional_admin`, Technical Owner `technical_owner`) – addition of `functional_admin_user_id`, `functional_admin_type`, and `functional_admin_value` columns in `app_procurement_requests` plus header presentation in the procurement dossier (F-046) |
| `060_create_app_procurement_test_cases.sql` | Application Procurement Testing & QA Documentation – table `app_procurement_test_cases` for structured capture of test cases per gate (Technical Test, Functional Integration, Functional Acceptance), outcome status (`pending`, `passed`, `passed_with_conditions`, `failed`), approval lock on failures, addition of `test_case_id` in `app_procurement_attachments` for screenshot evidence with SHA-256 hashes and clipboard paste (`Ctrl+V`), plus audit-proof test delegation (F-047) |
| `061_add_procurement_notifications_and_blueprint_recipients.sql` | Application Procurement Email Notification Workflow & Stakeholder Dispatch – addition of `notification_recipients_json` in `app_procurement_blueprints` for configuring additional completion and notification distribution lists (Purchasing, Controlling), plus asynchronous notification workflow (F-048) |
| `062_add_replaces_procurement_id.sql` | Application Procurement Resubmission from Rejected Request with Intake Carry-Over – addition of `replaces_procurement_id` in `app_procurement_requests` for audit-proof linking of successor drafts to rejected predecessors (F-049) |
| `063_add_procurement_blueprint_allowed_service_centers.sql` | Blueprint Service Center Restriction & Required-Field Coupling – addition of `allowed_service_center_ids_json` in `app_procurement_blueprints` to define eligible Service Centers per blueprint and establish the lead default Service Center as a mandatory field (F-050) |
| `064_add_procurement_slas_and_reporting.sql` | Procurement SLAs, Stakeholder Time Tracking & Reporting – schema extensions for blueprint and request SLAs, dwell times, gate target durations, stopwatch pause intervals (`app_procurement_sla_pauses`), and RBAC permission `procurement.reporting` (F-053) |
| `065_add_webhook_secret_to_cmdb_connectors.sql` | Hardening of the external CMDB webhook endpoint (`POST /api/cmdb/external/webhook`) – addition of `webhook_secret_encrypted` column in `cmdb_external_connectors` for per-connector AES-256-GCM encryption and verification via `X-Webhook-Signature` (HMAC-SHA256), `Authorization: Bearer`, or `X-Webhook-Secret` |
| `066_add_email_notification_templates.sql` | Editable System Email Templates (`email_notification_templates`) with global templates and optional Service Center overrides (`scope_key`), active toggle, and multi-DBMS compatibility (F-068) |
| `067_harden_dual_control_defaults_and_removal.sql` | Dual Control Hardening: default `requires_dual_control = 1` for `user.manage`, `role.manage`, and `system.settings`, plus nullability of `permission_grant_requests.role_id` for global Dual-Control removal requests (`grant_type = 'dual_control_removal'`, F-070) |
| `068_decouple_change_management.sql` | Full Decoupling of Change Management from Ticketing: standalone tables `changes`, `change_templates`, `change_asset_links`, `change_ticket_links`, `change_comments`, `change_attachments`, `change_subtasks`, `change_approvals`, `change_workflow_steps`, `change_emails`, re-pointing of all module FKs (`problems`, `app_procurement_requests`, `ci_drifts`, `ci_change_attributes`), cleanup of `change_request_details`, plus new permissions `change.edit` and `change.approve` (F-071) |
| `069_harden_security_dual_control_permissions.sql` | Extension of Technical Dual Control (`requires_dual_control = 1`) to security-critical infrastructure and integration permissions (`auth_security.manage`, `ldap.manage`, `scim.manage`, `admin.database.manage`, `mail_account.manage`, `webhook.manage`, `cmdb.external.manage`, `system.modules.manage`) |
| `070_cleanup_legacy_change_tickets.sql` | Clean-Cut Post-Cleanup for F-071: resolves dependencies and removes orphaned legacy change entries (`type = 'change'`) from `tickets` (MySQL/MariaDB, PostgreSQL, MS SQL Server) without touching the append-only `audit_logs` table |
| `071_add_procurement_email_communication.sql` | Bidirectional Email Communication in Application Procurement (F-072): new table `app_procurement_emails`, optional vendor contact details (`vendor_contact_name`, `vendor_contact_email`) on `app_procurement_requests`, attachment link (`procurement_email_id`) on `app_procurement_attachments`, and RBAC permission `procurement.email.send` (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `072_add_internationalization_support.sql` | Internationalization & Multilingual Support (F-074): new optional column `users.locale` for personal language preferences and `email_notification_templates.locale` including widening `scope_key` to `VARCHAR(96)` and index `idx_email_tpl_key_sc_locale` (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `073_add_user_ui_preferences.sql` | Ticket List Ergonomics & Personal Table Preferences (F-076): new optional JSON column `users.ui_preferences` (`TEXT` / `NVARCHAR(MAX)`) for cross-device saved table column visibility and ordering (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `074_add_ticket_collaboration_and_adhoc_approvals.sql` | Ticket Collaboration & Ad-hoc Approvals (F-077): new tables `ticket_collaborations` (5 target types, lifecycle, confidentiality confirmation) and `ticket_approval_votes` (per-voter quorum audit log), extensions to `ticket_approvals` (`is_adhoc`, `title`, `request_reason`, `requested_by_user_id`, `required_approvals_count`, cancellation fields, `confidential_acknowledged`), and new RBAC permissions `ticket.collaborate` and `ticket.approval.request` (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server without Msg 1785 conflicts) |
| `075_harden_approval_authorization_and_override.sql` | Approval Authorization Hardening & Dual-Control Override Permission `approval.override` (F-079): registers the permanently Dual-Control-protected, unassigned-by-default `approval.override` permission (`requires_dual_control = 1`) and adds the audit-proof `is_override` flag (`TINYINT(1)` / `BOOLEAN` / `BIT`, default `0`) across `ticket_approvals`, `ticket_approval_votes`, `change_approvals`, `app_procurement_gate_instances`, `app_procurement_gate_votes`, and `irm_certification_items` (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `076_add_center_transfer_notification_mode.sql` | Configurable per-Service-Center Ticket Transfer Notifications (F-080): adds `transfer_notification_mode` (`agents` \| `distribution_email` \| `disabled`, default `agents`) and `transfer_notification_email` to `mail_center_profiles` and performs a one-time backfill of existing `service_centers.contact_email` addresses as `distribution_email` (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `077_create_vulnerability_management_core.sql` | Vulnerability Management Core, SBOM Components & Risk Governance (F-081): extends `configuration_items` with `security_criticality` & `network_exposure`, creates `ci_software_components`, `vulnerability_advisories`, `vulnerability_findings`, `vulnerability_finding_sources`, `vulnerability_exceptions`, `vulnerability_sla_policies` & `vulnerability_comments`, and seeds default SLA policies and 10 RBAC permissions (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `078_create_vulnerability_feeds_and_watchlists.sql` | Public Vulnerability Feeds (CERT-Bund/BSI WID, CSAF 2.0, CISA KEV, NVD, EPSS, OSV) & Product Watchlists (F-082): creates `vulnerability_feed_sources`, `vulnerability_feed_sync_runs`, `vulnerability_advisory_products`, `vulnerability_watchlists` & `vulnerability_advisory_matches` and seeds preconfigured opt-in feeds (`is_enabled = 0`) (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `079_create_vulnerability_scanner_connectors.sql` | External Vulnerability Scanners, Asset Matching & Shadow IT Triage (F-083): creates `vulnerability_scanner_connectors`, `vulnerability_scan_runs`, `ci_scanner_host_mappings` & `vulnerability_unmatched_hosts` and extends `vulnerability_finding_sources` with `connector_id`, `last_scan_run_id` & `is_active` (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `080_create_vulnerability_campaigns_and_automation.sql` | Patch Campaigns, ITSM Bridge, Auto-Escalation & AI Tasks (F-084): creates `vulnerability_campaigns`, `vulnerability_campaign_findings`, `vulnerability_itsm_links` & `vulnerability_automation_rules` and seeds the 2 optional AI tasks `vulnerability_advisory_summary` & `vulnerability_triage_draft` (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `081_create_vulnerability_exclusion_rules.sql` | Scalable Advisory Triage & Periodic Exclusion Rules (F-085): creates `vulnerability_exclusion_rules`, adds `vulnerability_advisories.exclusion_rule_id` and normalized grouping columns `vendor_norm`/`product_norm` (with backfill) to `vulnerability_advisory_products` (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `082_create_vulnerability_correlation_runs.sql` | Inventory Recorrelation, Automatic Advisory Reopening & Exclusion Conflict Detection (F-086): creates `vulnerability_correlation_runs`, adds `vulnerability_advisories.reopened_at`/`reopened_reason` and `vulnerability_exclusion_rules.conflict_detected_at`/`conflict_details` (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `083_create_vulnerability_mitigation_templates_and_renewals.sql` | Dual-Control Exception Renewal Chain & Mitigation Templates (F-088): creates `vulnerability_mitigation_templates` with 4 idempotent default templates and adds `vulnerability_exceptions.renewed_from_exception_id` and `superseded_by_exception_id` (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server without Msg 1785 cascade paths) |
| `084_create_vulnerability_metric_snapshots.sql` | Tenant-Isolated Historical Risk Trend Snapshots (F-089): creates `vulnerability_metric_snapshots` (`UNIQUE (snapshot_date, service_center_id)`) for daily per-Service-Center KPI, SLA & MTTR trend tracking (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `085_widen_vulnerability_cvss_vector_columns.sql` | Bugfix CVSS v4.0 vector length: widens `vulnerability_advisories.cvss_v3_vector` (from `128`) and `cvss_v4_vector` (from `160`) to `VARCHAR(255)` / `NVARCHAR(255)` so full CVSS v4.0 vectors (174–178+ characters from NVD 2.0 / CSAF 2.0 / OSV including Threat, Environmental & Supplemental metrics) are stored without truncation or `SQLSTATE[22001]` errors (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `086_expand_asset_manager_role_permissions.sql` | Complete RBAC expansion of the `asset_manager` role (F-092): idempotently adds 26 existing permission slugs for SACM (topology, baselines, drifts, external CMDB sync & conflict resolution), SAM (contracts, licenses, DIN 66399 disposal), CMDB import/export (`data.cmdb.*`, `data.history.view`), `procurement.transition`, and basic employee self-service (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `087_add_service_center_teamlead_scope.sql` | Service-Center-scoped Teamlead Governance (F-095, Option A "Capability × Mandate"): adds `service_center_users.member_role`, `service_center_groups.member_role` (`agent` \| `lead`, with indexes `idx_scu_center_role`, `idx_scg_center_role`), and `ldap_group_mappings.target_member_role`, and idempotently backfills existing `teamlead` assignments as `'lead'` (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `088_irm_provisioning_connectors_and_queue_tickets.sql` | Application Provisioning Connectors & Queue Ticket Linking (F-100): creates `irm_provisioning_connectors` (target URL, HTTP method, auth type, encrypted secret, timeout, test status, optional CI binding) and adds `irm_entitlements.provisioning_connector_id` and `irm_provisioning_queue.manual_ticket_id` with foreign keys and indexes (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `089_create_irm_certification_schedules.sql` | Periodic IRM Recertification Schedules per Application/CI (F-105): creates `irm_certification_schedules` (1:1 per CI via `UNIQUE(ci_id)` with `interval_type`, `campaign_type`, fixed anchor `next_due_date`, optional `default_reviewer_id`, `deadline_days_override`, `auto_start_on_fresh_snapshot`, completion & blocker metadata) and extends `irm_certification_campaigns` with `trigger_source`, `scheduled_due_date`, and `completed_at` (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `090_add_combined_certification_and_access_control.sql` | Two-Phase Combined Recertification (`Target-Target + Target-Actual`), CI Access Control System Classification & In-Review Target Capture (F-106): adds `configuration_items.access_control_status` (`unknown`/`yes`/`no` with backfill of existing IRM CIs to `yes`), extends `irm_certification_campaigns` (`campaign_type` incl. `combined`, `current_phase`, `phase1_completed_at`, `phase1_completed_by`, `zero_soll_justification`), and extends `irm_certification_items` (`review_phase`, `is_auto_resolved`, `is_captured_in_review`) (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `091_add_cmdb_numbering_templates.sql` | Configurable CMDB Numbering Schemes in Type Templates (F-107): extends `cmdb_type_templates` with `ci_number_pattern`, `ci_number_reset_period`, `ci_number_allow_manual`, `asset_tag_pattern`, `asset_tag_reset_period`, `asset_tag_counter_scope`, `asset_tag_allow_manual`, and `asset_tag_auto_channels` (incl. idempotent default seed `CI-{SRV|WS|NET|SW|CLD|DB}-{JJ}####` with yearly reset; asset tag opt-in) and creates the persistent `cmdb_number_sequences` table (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server; registered in `DatabaseMigrationService::TRANSFER_ORDER`) |
| `092_add_custom_cmdb_device_types.sql` | Custom CMDB Device Types & Templates (F-109): extends `cmdb_type_templates` with `label`, `icon`, and `is_system` (marking the 6 built-in standard types as protected system types) to allow creating, editing, and deleting custom CI types alongside `CiType` (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `093_extend_contracts_documents_and_policies.sql` | Contract Management Extension (F-110): adds `contracts.has_costs` (with one-time backfill to `0` where `cost_amount IS NULL`), creates `contract_attachments` (categorized contract documents), `contract_policy_rules` (seeded with 9 protected default rules), and `contract_policy_violations`, and registers `contract.policy_manage` for `admin`, `teamlead`, and `asset_manager` (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server; registered in `DatabaseMigrationService::TRANSFER_ORDER`) |
| `094_add_ticket_auto_close.sql` | Automatic Closure of Resolved Tickets (F-112): adds `tickets.auto_close_warning_sent_at`, `tickets.auto_close_exempt`, and index `idx_tickets_status_resolved_at`, makes `ticket_comments.author_id` nullable for audit-safe system comments without `user_id = 1` fallbacks, and seeds default `ticket.auto_close.*` settings (enabled, 7 calendar days, 2-day warning, `incident`/`service_request`, closure email enabled) idempotently into `system_settings` (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server) |
| `095_extend_cmdb_health_policies.sql` | Configurable CMDB Health & Policies (F-113): extends `ci_policy_rules` with `filter_ci_status`, `is_system`, `updated_at`, multi-CI-type JSON filtering (`filter_ci_type` widened to `TEXT`), and widened `code`/`rule_type`/`violation_message` columns, marks the 4 existing default rules as `is_system = 1`, migrates the legacy `RULE_CONTRACT` filter (`hardware` → `["server","workstation","network"]` + `operational`), seeds 6 new initially disabled protected system rules (`RULE_INACTIVE_OWNER`, `RULE_MISSING_ASSET_TAG`, `RULE_MISSING_BASELINE`, `RULE_OPEN_DRIFT`, `RULE_UNKNOWN_ACCESS_CONTROL`, `RULE_EXPOSED_CRITICAL`), and grants `cmdb.policy_manage` to `teamlead` and `asset_manager` (synchronized for MySQL/MariaDB, PostgreSQL & MS SQL Server) |

---

## 6. Domain Model & ITIL Business Modules

### 6.1 Ticketing Core & State Machine
The Ticket module (`App\Services\TicketService`, `App\Services\TicketStateMachine`) implements the ITIL v4 lifecycle:
* **Ticket Types:** `incident` (Incident), `service_request` (Service Request), `problem` (Problem); Changes have been managed independently in the `changes` domain since F-071. `TicketRepository` additionally filters ticket queries strictly to valid `TicketType` enum values to prevent HTTP 500 errors from any legacy records prior to applying Migration `070`.
* **State Machine (`App\Services\TicketStateMachine`, `App\Enums\StateMachineMode`, `App\DTOs\TicketStateMachineConfigDto`, F-036, F-099):** Controls permitted status transitions on a role basis and supports two switchable modes under **Service Configuration → Ticket Status Transitions** (`/admin/transitions`, backwards-compatible alias `/admin/settings?tab=transitions`):
* **Automatic Ticket Closure & Auto-Reopen (`App\Services\TicketAutoCloseService`, `TicketAutoCloseConfigDto`, `cli/cron_ticket_auto_close.php`, F-112):** Managed via a decoupled card on `/admin/transitions` (`POST /admin/settings/transitions/auto-close`) independent of the state machine mode (`ITIL`/`CUSTOM`) and matrix reset. Automatically transitions resolved tickets of enabled types to `CLOSED` after configurable calendar days (default: 7 days, `incident` & `service_request`) with optional one-time pre-closure warning (default: 2 days prior, including a warning grace period for overdue legacy tickets), 5 closure guards (permanent per-ticket exemption `POST /tickets/{id}/auto-close-exempt`, pending approvals, open collaborations, open subtasks, master tickets with open child tickets), public system comment (`author_id = NULL`), two dedicated system email templates (`ticket.auto_close_warning`, `ticket.auto_closed`, suppressing duplicate `ticket.status_changed` mails), and `TicketStatusChangedEvent(isAutoClose: true)`. Public requester comments and inbound emails on `RESOLVED` tickets automatically reopen the ticket to `IN_PROGRESS` whenever allowed by the requester transition matrix (public portal comments by staff do not reopen).
  * **Strict ITIL v4 Ruleset (`StateMachineMode::ITIL` – Default):** Phase-based transition model (a ticket in `new` must transition to `assigned` or `in_progress` before `pending_customer`, `pending_vendor`, or `closed` is allowed; `closed` is a terminal state).
  * **Custom Transition Model (`StateMachineMode::CUSTOM`):** Freely configurable transition matrix in `system_settings` (`ticket.state_machine.*`) for IT staff (`agent`, `teamlead`, `asset_manager`, `admin`) and requesters (`requester`), including 1-click presets (*Practical / SMB (Flexible)* via `getFlexibleDefaultStaffTransitions()` and *ITIL Standard* via `getItilDefaultStaffTransitions()`). As a security invariant, the `revisor` role remains strictly read-only in every mode (`allowedNextStatuses` returns `[]`).
* **Mandatory Field Validation on Status Transitions:** Transitioning to `resolved` or `closed` enforces providing a substantive resolution summary (`resolution_summary`) by default; moving to `pending_customer`/`pending_vendor` as well as reopening (`Reopen`) from `resolved`/`closed` enforces a comment (`comment`). In `custom` mode, these three mandatory field rules (`require_resolution_summary`, `require_pending_comment`, `require_reopen_comment`) can be toggled individually. When reopening a resolved or closed ticket, `TicketService::changeStatus()` automatically clears the `resolved_at` and `closed_at` timestamps.
* **SLA Pause Status:** In `pending_customer` and `pending_vendor`, the SLA clock is automatically paused and an entry is recorded in `sla_pauses`.
* **Agent Collision Detection (`App\Controllers\Api\CollisionController`, F-078):** Detects via heartbeats in `ticket_locks` when multiple agents are working on the same ticket concurrently or when the ticket version is outdated, displaying alerts in a top-sticky live container (`.ticket-live-alerts-sticky`) that stays visible while scrolling.
* **Ergonomic Single-Row Action Bar, Sticky Sidebar & De-Duplicated Header (F-023 / F-078):** The ticket detail view (`views/tickets/show.php`) features a clean header focused on ticket number, status badge, and title (without duplicate type/priority/version badges or the redundant SLA-paused info box), a sticky right sidebar (`.ticket-detail-sidebar` with independent overflow scrolling, a *Deadlines* summary displaying the ticket status plus a compact SLA badge, and a consolidated *Escalation & Links* card for broadcasts, Problem RCA, and Major Incidents), and a single-row Sticky Action Bar (`.ticket-sticky-bar`) with primary status controls on the left plus 1-click "Assign to Me" and unified drawer panels (*Status Details*, *Assign*, *Collaborate*, *Approval*, *Switch Center*, *Macro* via `ticket_actions.js` & `ticket_collaboration.js` with `Escape` close) on the right.
* **Ticket Collaboration & Ad-hoc Approvals with Quorum (F-077):**
  * **Collaborations without Service Center Transfer (`TicketCollaborationService`, `TicketCollaborationRepository`):** Agents of the leading Service Center (`ticket.collaborate`) can invite active users (including non-staff domain experts, never the original requester), Custom Groups, LDAP groups, IRM positions, and other Service Centers via `POST /tickets/{id}/collaborations` (`open` → `completed` / `removed`). Active collaborators receive read access including internal notes and internal attachments, may post internal notes/attachments only, and can mark their input completed (`POST /tickets/{id}/collaborations/{collaborationId}/complete`); removing a collaboration (`POST /tickets/{id}/collaborations/{collaborationId}/remove`) revokes special access immediately. Open collaborations do not block ticket closure, and requesters only see a neutral status hint without internal request notes.
  * **Runtime Ad-hoc Approvals (`ApprovalWorkflowService`, `CmdbRepository`):** Via `POST /tickets/{id}/approvals/request` (`ticket.approval.request`), agents can request independent ad-hoc approvals on both Incidents and Service Requests from individuals (with optional explicit & automatic personal deputies), Custom Groups, LDAP groups, IRM positions, or the requester's supervisor resolved from `org_positions.supervisor_position_id` (`WorkflowApproverSource::IRM_SUPERVISOR`). Group and IRM position approvals support configurable multi-eye quorums (`required_approvals_count = 1..10`) backed by `ticket_approval_votes` (no double voting, immediate veto on rejection without aborting unrelated template DAG steps). A double four-eyes self-approval lock blocks both requester and requesting agent (even as `admin`), pending approvals enforce a hard closure lock against `RESOLVED`/`CLOSED` (without pausing SLAs), and pending ad-hoc approvals can be cancelled with a mandatory reason (`POST /tickets/{id}/approvals/{approvalId}/cancel`, `ApprovalStatus::CANCELLED`). Confidential Service Centers require explicit disclosure confirmation (`confidential_acknowledged = 1`) audited in `audit_logs`.
  * **Discoverability & Async Notifications:** Quick filters *"Collaborations"* (`involvement=collaborations`) and *"Pending Approvals"* (`involvement=pending_approvals`) on `/tickets`, action widget on `/dashboard`, personal focus banner on `/tickets/{id}`, and 4 localized system email templates (`ticket.collaborator_added`, `ticket.collaborator_completed`, `approval.requested`, `approval.decided` via `QueueNotificationMailListener` + `NotificationPreferenceService`).
* **Strict Approval Authorization & Dual-Control Override Permission `approval.override` (F-079):** Across all four approval domains (Tickets/Service Requests, Change Management/CAB, Application Procurement review gates, and IRM recertification campaigns), approvals may exclusively be decided by the explicitly assigned user, group, role, IRM position, or active deputies (`user_deputies` for individuals and IRM positions, with harmonized decision routes without blocking `can:*` gates for deputies). Blanket overrides for administrators, `teamlead`, `procurement.manage`, `procurement.gate.decide`, and IRM fallbacks to `admin` (now `teamlead`/`approver`) have been removed. For justified exceptional situations, the new opt-in permission `approval.override` (assigned to **no** role by default, listed in `Session::STRICT_PERMISSIONS` without admin wildcard, and permanently locked in `RoleService::DUAL_CONTROL_PERMISSIONS`) is provided: every decision via `approval.override` enforces a **mandatory justification**, strictly preserves self-approval locks and confidential Service Center isolation, counts as a single regular vote in multi-eye quorums, does not flood personal pending lists, and is recorded via `is_override = 1`, `decision_mode = 'override'` in `audit_logs`, and a dedicated UI badge.
* **Collapsible Ticket History & Focus on Latest Message (F-026):** All history entries in `views/tickets/show.php` use the native HTML5 `<details class="comment-card comment-collapsible">` element. Older entries are collapsed by default (showing a subtle excerpt `.comment-collapsed-preview` in the card header) while only the newest/latest entry is expanded (`open`) by default. Via `#btn-toggle-all-comments` and `toggleAllTicketComments()` in `ticket_actions.js`, all history entries can be expanded or collapsed in a single click. Deep links (`#comment-{id}`) automatically expand the target comment.
* **Standardized Ticket Numbering Scheme (F-025):** Ticket numbers are generated daily and atomically by `TicketRepository::nextTicketNumber()` following a unified scheme:
  * **Service Requests:** `SRQ#YYYY-MM-DD-seq` (e.g., `SRQ#2026-10-27-0001`)
  * **Incidents:** `INC#YYYY-MM-DD-seq` (e.g., `INC#2026-10-27-0001`)
  * **Changes:** `CHG#YYYY-MM-DD-seq` (e.g., `CHG#2026-10-27-0001`)
  * **IRM Orders:** `IRM#YYYY-MM-DD-seq` (e.g., `IRM#2026-10-27-0001`)
  * **Problems:** `PRB#YYYY-MM-DD-seq` (e.g., `PRB#2026-10-27-0001`)
  Email parsing (`ImapIngestService`) recognizes incoming subject tags in both the new format (`[PREFIX#YYYY-MM-DD-...]`) and the legacy format (`[PREFIX-YYYY-...]`).

### 6.2 Net SLA & Holiday Calendar
`SlaCalculatorService` calculates response and resolution deadlines strictly based on net business hours:
* **Business Hours Profiles:** Configurable working hours per weekday (e.g., Mon–Fri 08:00–17:00).
* **Holiday Calendar:** Regional public holidays are maintained in `sla_holidays` and deducted from SLA elapsed time.
* **Dynamic Pause Compensation:** Periods spent in `pending_customer` extend the computed SLA due date (`due_at`) by the exact pause duration.
* **Escalation Warning:** Automatic threshold detection (e.g., at 75% elapsed deadline) for proactive notifications.

### 6.3 Enterprise Change Management (ECM), Approval Workflows & Delegates
Change and Approval Management (`App\Services\ChangeManagementService`, `App\Services\ApprovalWorkflowService`, `App\Services\UserDeputyService`, F-039) models multi-stage, DAG-based approvals for Service Requests, Changes, and administrative processes:
* **Extended Approver Sources (`App\Enums\WorkflowApproverSource`):** Beyond static roles (`role`) and individual users (`user`), approval steps can be flexibly bound to organizational positions from IRM (`irm_position`, `org_positions`), ServiceAnker custom permission groups (`custom_group`, `custom_groups`), or LDAP-imported security groups (`ldap_group`, `ldap_group_mappings`).
* **Dynamic Delegation Rules (Dual Mode):**
  * *Step-Level Deputy:* Direct assignment of an explicit deputy (`deputy_user_id`) on the workflow step (especially useful for individual user assignments).
  * *Personal / Profile-Based Delegation (`user_deputies`, `App\Services\UserDeputyService`):* Every user can configure time-limited or permanent delegates with automatic active-window enforcement under `/profile/deputies`.
* **Audit-Proof Decision-Maker Tracking:** When an approval or rejection is executed by a delegate, `approver_id` remains tied to the primary owner while the actual acting user is immutably recorded in `decided_by_user_id` and logged in the audit trail (`ticket_approval_decided`) with `is_deputy_decision = true` and `deputy_type`.
* **Change Advisory Board (CAB):** Configurable approval boards with threshold logic (Unanimous, Majority, Minimum Votes).
* **Phase Workflow (`App\Enums\ChangePhase`):** `submitted` $\rightarrow$ `cab_review` $\rightarrow$ `scheduled` $\rightarrow$ `implementing` $\rightarrow$ `pir_review` $\rightarrow$ `completed` (plus `rejected` / `cancelled`).
* **Emergency Changes:** Allow expedited approval paths (e.g., Emergency CAB) with retrospective audit review.
* **PIR (Post-Implementation Review):** Mandatory documentation of implementation outcome and any incidents encountered prior to final closure.

### 6.4 CMDB / Asset Tracking & Auto-Discovery
The CMDB module (`App\Services\CmdbService`, `App\Services\CmdbDiscoveryService`, `App\Services\AssetLabelService`) manages IT assets and their relationships:
* **Configuration Items (CIs):** Hardware, software, services, and licenses with status, criticality, serial number, position, and ownership.
* **Relationship Model:** Bidirectional relationships (e.g., `runs_on`, `depends_on`, `connected_to`) for visualizing dependencies and impact analyses.
* **Auto-Discovery API (`POST /api/v1/cmdb/ingest`):** Authenticated endpoint (`CmdbDiscoveryApiController`) for network scanners and ingest agents. Supports upsert logic based on MAC address, serial number, or UUID.
* **QR Codes & Asset Labels:** On-the-fly QR code generation for mobile inventory checks and print-optimized PDF/SVG labels.
* **Dynamic CI Type Templates & Numbering Schemes (F-107):** Custom JSON attribute schemas and configurable numbering patterns for CI numbers and asset tags per CI type (`App\Repositories\CmdbTypeTemplateRepository`, `App\Repositories\CmdbNumberSequenceRepository`, `App\Services\CmdbNumberingService`) with date placeholders (`{JJ}`/`{YY}`, `{JJJJ}`/`{YYYY}`, `{MM}`, `{TT}`/`{DD}`, `####`), selectable reset policies (`never`/`yearly`/`monthly`), optional shared inventory counter circle (`_shared`), automatic collision skipping, optional manual-override locking, live preview (`GET /cmdb/number-preview`), on-save generation for empty asset tags during edit, and unified adoption across all 5 internal CI creation channels (Web UI, CSV Import, Discovery API, Application Procurement, Vulnerability Scanner; External CMDB Sync remains unchanged).
* **Service Configuration Management (SACM, F-043):**
  * **Configuration Baselines (`ci_baselines`, `ci_baseline_items`):** Audit-proof freezing of approved target states (`CiBaselineService`) for services or CI clusters including versioning (`draft`, `active`, `superseded`) and a side-by-side diff engine against live inventory.
  * **Drift Detection Engine (`ci_drifts`, `CiDriftDetectionService`):** Automated comparison of incoming discovery scanner data and manual edits against active baselines; detection of unauthorized deviations (*Unauthorized Changes*) with 1-click actions to accept as target state or roll back.
  * **Interactive Topology & Blast Radius Graph (`CiTopologyService`, `SacmController`):** Native SVG-based graph visualization with recursive cascade analysis to identify endangered upstream business services and SLAs during outages.
  * **Configuration Health & Policies (`ci_policy_rules`, `ci_policy_violations`, `CiPolicyEvaluationService`, `SaveCiPolicyRuleDto`, F-043 & F-113):** Configurable ruleset with 10 rule types (`missing_owner`, `missing_relationship`, `unlinked_contract`, `lifecycle_stale`, `inactive_owner` including vacant positions, `missing_field` for core and custom template attributes, `missing_baseline`, `open_drift`, `unknown_access_control`, `exposed_critical_ci`), protected default rules (`is_system = 1`), multi-CI-type filtering including custom F-109 device types, optional CI status filtering with automatic exclusion of decommissioned CIs, full rule CRUD at `/cmdb/health` (`POST /cmdb/health/rules*`), real-time incremental CI evaluation, filter bar, and CLI runner (`cli/cron_sacm_policy_audit.php`).
  * **Change Attribute Synchronization (`ci_change_attributes`, `CiChangeExecutionService`):** Capture of planned target values on the Change record and atomic commit into the CMDB upon Change completion.

### 6.5 Identity & Rights Management (IRM)
The IRM module (`App\Services\IrmService`, `App\Services\IrmTargetSystemService`, `App\Services\IrmLifecycleService`, `App\Services\IrmCertificationScheduleService`, `App\Services\IrmProvisioningService`, `App\Services\IrmProvisioningConnectorService`) and its specialized controllers under `App\Controllers\Irm\` (`AccessRequestController`, `CertificationController`, `EntitlementController`, `PositionController`, `ProvisioningConnectorController`, `ProvisioningQueueController`, `TargetSystemImportController`) handle access governance and compliance:
* **Target Systems, Entitlement Catalog & Application Provisioning Connectors (`EntitlementController`, `ProvisioningConnectorController`, `/irm/entitlements`, `/irm/entitlements/connectors`, F-100):** Modeling external systems (Active Directory, SAP, Entra ID, Jira, etc.) as CIs in the CMDB, managing and editing fine-grained permissions (`IrmEntitlement`), and managing application-specific or global provisioning webhooks (Bearer, API Key Header, HMAC-SHA256) with `Crypto::encrypt()` secret storage, anti-credential-rebinding, SSRF/TLS hardening (`UrlSafetyValidator`), live connection tests, read-only display with direct link on the CMDB CI detail page (`/cmdb/{id}`), and cross-link from `/admin/webhooks`.
* **Organizational Positions, JML Lifecycle & Roles (`PositionController`, `/irm/positions` or `/admin/settings/positions`, F-058, F-099, F-100, F-103):** Modeling job descriptions, reporting hierarchies (`supervisor_position_id`), and full position assignment lifecycle (`user_positions`: **Joiner** `POST .../assign`, **Mover** `POST .../mover` & `POST .../{id}/mover` via `MoveUserPositionDto`, **Single-Position End** `POST .../{id}/end-assignment` via `EndUserPositionDto`, and **Leaver** `POST .../leaver` & `POST .../{id}/leaver` via `ProcessUserDepartureDto` with optional account deactivation enforcing `user.manage`, System Admin privilege protection, self-deactivation prevention, min-2-admin lockout protection, DemoMode guards, and inclusive `valid_until` end-date semantics at `effective_date - 1 day`). When the IRM module is active, the position target blueprint (`/irm/positions/{id}`) provides a client-side application filter with live counters, a server- and UI-enforced mandatory change comment, and an audit-proof change history from `audit_logs`; Joiner, Mover, position-end, and Leaver workflows automatically evaluate the target entitlement delta and enqueue `GRANT`/`REVOKE` jobs into `irm_provisioning_queue` (`evaluateSollEntitlements: true`). When the IRM module is disabled, maintaining positions and organizational JML transitions moves seamlessly into a standalone view under **Users & Access → Organizational Positions** (`/admin/settings/positions` and `/admin/settings/positions/{id}`, alias `/admin/settings?tab=positions`, skipping entitlement evaluation).
* **Access Requests & Overviews (`AccessRequestController`, `/irm/request`, `/irm/request/recipient-entitlements`, `/irm/my-access`, `/irm/team-access`, F-100, F-104):** Recipient-first access request workflow (*1. Access Recipient → 2. Application / System → 3. Entitlement / Role → 4. Validity Period → 5. Justification including conditional exception justification*) with CI filtering to CIs having active entitlements, dynamic assignment lookup via `GET /irm/request/recipient-entitlements` (`IrmService::getRecipientEntitlementStatuses()`, `IrmRepository::{findPendingPositionEntitlementIds,findActiveOrPendingEntitlementStatusesForUser}` without `JSON_EXTRACT`), disabled fully covered applications in step 2, `<optgroup>` separation of available vs. already assigned/pending entitlements in step 3, synchronous fail-closed duplicate enforcement in `IrmService::requestEntitlement()`, as well as self-service and team access overviews.
* **Target-vs-Actual Reconciliation & Target System Snapshots (`TargetSystemImportController`, `/irm/actual-entitlements`, F-051, F-100):** Import of target system snapshots via creatable and editable mapping templates (`/irm/actual-entitlements/templates`), detection of unauthorized privileges (Shadow Access) and orphaned accounts (Orphans), and generation of remediation and recertification tasks.
* **Recertification Campaigns, Two-Phase Combined Reviews, Target Capture & Schedule Planning (`CertificationController`, `IrmCertificationScheduleService`, `CmdbController::updateAccessControl()`, `/irm/certification`, F-105, F-106) & Provisioning Queue (`ProvisioningQueueController`, `/irm/queue`, F-100):** Periodic Target-Target, Target-Actual, and two-phase Combined reviews (`IrmCampaignType::COMBINED`, Phase 1 Target-Target → Phase 2 Target-Actual with auto-adoption of Phase-1 confirmed compliant items, timestamp-intelligent revocation matching, zero-deviation auto-completion, frozen Phase-1 audit protocol, and unified phase CSV export) including bulk decisions, in-review target entitlement capture (organizational position blueprint, individual user exception with `document_only`/`provision` mode, and in-campaign CI entitlement creation under strict 4-eyes self-benefit blocks), target-blueprint requirement with justified Zero-Target confirmation, three-state CI classification (`CiAccessControlStatus`: `unknown`/`yes`/`no` with `yes -> no` IRM-dependency & justification guard and `unknown -> yes` auto-promotion), per-CI recertification schedules with drift-free fixed calendar anchors (`irm_certification_schedules`), hybrid automation in `cli/cron_irm_lifecycle.php`, two-tab planning cockpit with CSV export & CMDB detail card (`/cmdb/{id}`), plus provisioning queue monitoring, webhook/LDAP dispatch, direct ticket linking (`manual_ticket_id`), and manual fallback conversion for failed automatic jobs (`POST /irm/queue/{id}/convert-manual`).

### 6.6 Enterprise Service Management (ESM) & Service Centers
* **Multi-Tenancy:** Partitioning the organization into independent Service Centers (e.g., IT Service, HR, Facility Management).
* **Assignment Groups (`App\Services\CustomGroupService`):** Flexible routing groups within Service Centers.
* **Dynamic Service Catalogs:** Structured service request forms with JSON schema validation (`ServiceCatalogValidator`).

### 6.7 Knowledge Base, Smart Search & LLM Deflection
* **Knowledge Base Articles:** FAQ and resolution articles with an approval workflow and keyword index under `/kb`.
* **Integrated System Manuals in Knowledge Management (/kb) & Documentation Center (`DocumentationController`, `/documentation`):** Via the role-based Documentation Center and the `/documentation/user` and `/documentation/admin` routes, the version-controlled documents [`docs/en/USER_MANUAL.md`](USER_MANUAL.md), the four modular role guides under [`docs/en/user_manual/`](user_manual/) (`01_requester_guide.md`, `02_agent_guide.md`, `03_approver_guide.md`, `04_itil_specialist_guide.md`), and [`docs/en/ADMIN_MANUAL.md`](ADMIN_MANUAL.md) are served directly as formatted system manuals via [`App\Core\MarkdownHelper`](../../app/Core/MarkdownHelper.php). Architecture and state diagrams are rendered server-side by [`App\Core\NativeDiagramRenderer`](../../app/Core/NativeDiagramRenderer.php) as zero-dependency vector SVGs (without external Mermaid.js or CDNs).
* **Smart Search Deflection (`App\Services\SmartSearchService`, `App\Services\TicketDeflectionService`):** Automatically suggests relevant articles during ticket creation to prevent duplicate tickets.
* **LLM Integration (`App\Services\LlmConfigurationService`, `App\Services\AiConfigurationService`, `App\Services\TicketAiAssistantService`, `App\Services\Llm\OllamaClient`, `App\Services\Llm\AiPromptSanitizer`):** Modular integration of local (Ollama) or cloud-based language models with task-specific profiles (`ai_task_configurations`) for search, reply drafts, ticket summaries, triage, and KB article drafts under strict compliance with the AI Governance Guidelines ([`docs/ai_guidelines.md`](../ai_guidelines.md)). `AiPromptSanitizer` centralizes boundary-aware PII masking (email, IBAN, IPv4, and phone numbers without corrupting business IDs such as `CHG#`/`APP#`/`INC#` or ISO dates), XML delimiter neutralization, stripping of `<think>` reasoning blocks, balanced JSON extraction, and output hygiene / prompt-echo rejection (preventing broken XML output from being cached). Tasks without a custom `api_url` consistently inherit both endpoint URL and provider protocol (`ollama` vs. `openai_compatible`) from the global configuration (`AiConfigurationService::resolveEndpointForTask()`) with strict anti-credential-rebinding. The AI subsystem can be completely and auditably disabled at runtime via `SystemModule::AI_ASSISTANT`, the global LLM switch (`llm_configurations.is_enabled`), and per Service Center (`service_centers.ai_enabled`); all UI buttons for AI actions in ticketing (`TicketAiAssistantService::getUiAvailabilityForTicket()`) and application procurement (`AppProcurementAiAssistantService::isAiAnalysisAvailable()`) are rendered only when the AI module is active, the respective Service Center permits AI, and the corresponding AI task is enabled.

### 6.8 Customer Satisfaction (CSAT)
* After ticket closure, the requester receives a cryptographically hashed one-time link (`App\Services\CsatService`).
* Anonymous or named rating on a 1–5 star scale with optional free-text feedback.
* Reporting dashboards showing CSAT score, response rate, and trend analyses.

### 6.9 Status Page & Maintenance Mode
* **Public & Internal Status Page (`App\Services\StatusPageService`):** Displays system operational states, active incidents, and scheduled maintenance windows.
* **Maintenance Mode (`App\Services\MaintenanceModeService`):**
  * Sets the maintenance flag (`storage/maintenance.flag`).
  * **Drain Guard:** CLI workers immediately and gracefully pause new runs (`cli/bootstrap_cli.php`).
  * Regular user web requests receive HTTP 503 with a maintenance notice; administrators can continue working via privileged sessions.

### 6.10 Configurable Import/Export Module
* **Export (`App\Services\ExportService`):** Exports tickets, CIs, and IRM data as CSV or JSON with CSV Formula Injection protection.
* **Import (`App\Services\ImportService`, `App\Services\ImportExport\ImportExportRegistry`, `App\Services\ImportExport\DomainImportExportHandlerInterface`, `App\Services\ImportExport\CmdbImportExportHandler`, `App\Services\ImportExport\IrmImportExportHandler`, `App\Services\ImportExport\CsvParser`, `App\Services\ImportExport\JsonParser`, `App\Services\ImportExport\ValidationResultDto`):** CSV and JSON imports featuring validation preview, configurable field mapping, and conflict resolution strategies (`skip`, `overwrite`).

### 6.11 Problem Management & Root Cause Analysis (RCA) (F-031)
Problem Management (`App\Services\ProblemService`, `App\Controllers\ProblemController`) implements the ITIL v4 standard for sustainably preventing recurring incidents and eliminating root causes:
* **Numbering Scheme & Lifecycle:** Generates atomic identifiers formatted as `PRB#YYYY-MM-DD-xxxx`. Managed via the `ProblemStatus` enum (`draft`, `under_investigation`, `workaround_found`, `known_error`, `resolved`, `closed`).
* **Root Cause Analysis (RCA) & 5-Why Methodology:** Structured capture of root cause category, root cause description, and 5-Why causal chains (stored as a valid JSON array `five_whys`).
* **Workaround Broadcasting:** Identified workarounds can be distributed with a single click to all linked active incidents (as an internal or public note, optionally changing status to `pending_customer`).
* **Bulk Resolution (Auto-Closing):** When resolving a problem (`resolve`), all linked open incidents can be atomically transitioned to `resolved` with the final resolution text within the same transaction.
* **KEDB & Change Linkage:** 1-click publication to the Known Error Database (KEDB) as a Knowledge Base article plus prefilling and linking of Change Requests (`CHG#`) for permanent remediation.
* **Incident & CI Links:** Bidirectional associations between Problems and Incidents (`problem_incident_links`) as well as affected CMDB CIs (`problem_asset_links`).
* **Module Governance:** Fully encapsulated as an optional system module (`SystemModule::PROBLEM_MANAGEMENT`), controlled via Admin Dual Control (`module.problem_management.enabled`) and `.env` (`MODULE_PROBLEM_MANAGEMENT_ENABLED`).

### 6.12 Major Incident Management (MIM) & Live War Room (F-033)
Major Incident Management (`App\Services\MajorIncidentService`, `App\Controllers\MajorIncidentController`, `App\Controllers\Api\MajorIncidentApiController`) models the ITIL v4 process for handling critical P1 outages:
* **Declaration & P1 Orchestration:** An incident can be promoted to a Major Incident by specifying business impact, conference bridge (MS Teams, Webex, Zoom), and update cadence. The underlying ticket is automatically escalated to Priority P1 Critical.
* **Live War Room:** Full-screen crisis dashboard (`/major-incidents/{id}/war-room`) with a second-precision, audit-proof timeline (`major_incident_timeline`), milestone pinning, and polling API (`/api/major-incidents/{id}/timeline`).
* **Swarm Crisis Team:** Dynamic assignment of specialists via dedicated roles (`MIMResponderRole`: `COMMANDER`, `TECH_LEAD`, `COMMUNICATIONS`, `SCRIBE`) in `major_incident_responders`.
* **Multichannel Stakeholder Broadcast:** Configurable cadence (15/30/60 minutes) for status updates with automatic synchronization to the Status Page (`StatusPageService`) and outbound webhooks to crisis channels (`WebhookQueueService`).
* **Post-Incident Review (PIR):** Structured post-mortem (`/major-incidents/{id}/pir`) with automatic MTTR and mitigation-time calculation, chronological event log, and audit-proof print/PDF export.
* **Module Governance:** Optional module (`SystemModule::MAJOR_INCIDENTS`), configurable via Dual Control (`module.major_incidents.enabled`) and `.env` (`MODULE_MAJOR_INCIDENTS_ENABLED`).

### 6.13 Canned Responses & 1-Click Action Macros (F-032)
The Canned Responses & Action Macros module (`App\Services\CannedResponseService`, `App\Services\MacroExecutionService`, `App\Controllers\Admin\CannedResponseAdminController`, `App\Controllers\Admin\MacroAdminController`, `App\Controllers\Api\MacroApiController`) accelerates recurring communication and handling workflows at the Service Desk:
* **Canned Responses (`canned_responses`):** Global or Service Center-specific reply and comment templates with optional slash commands (e.g., `/pwdreset`, `/asklogs`) and dynamic placeholder interpolation (`{{requester.name}}`, `{{requester.first_name}}`, `{{ticket.number}}`, `{{ticket.title}}`, `{{ticket.service_center}}`, `{{agent.name}}`, `{{date.today}}`). The `PlaceholderEngine` inside `CannedResponseService::interpolate()` runs in a single pass (no recursive re-evaluation), sanitizes all substituted values against HTML/script injection, supports backward-compatible aliases (underscore variants such as `{{requester_name}}`, `{{ticket_number}}`, `{{agent_name}}` as well as `{{service_center.name}}`), resolves missing ticket/user attributes gracefully via repository fallbacks, and preserves ticket/requester tokens when invoked without ticket context (`$ticket === null`) instead of blanking them out.
* **1-Click Action Macros (`ticket_macros`, `ticket_macro_actions`):** Configurable, ordered action chains built on the `App\Enums\MacroActionType` Backed Enum (`set_status`, `assign_user`, `set_priority`, `add_comment`, `send_email`, `transfer_service_center`), including a click-to-insert placeholder picker in the macro modal (`views/admin/macros/index.php`, `public/assets/js/modules/admin_catalog_macros.js`).
* **Atomic Transactional Execution:** `MacroExecutionService::executeMacro()` executes all steps of a macro inside a single database transaction (`PDO::beginTransaction()`), strictly validates status changes against `TicketStateMachine`, enqueues outbound emails transactionally, and records the entire execution in an aggregated `audit_logs` entry (`action = 'macro_executed'`). If any single step fails, all prior steps are rolled back completely.
* **Module Governance:** Optional system module (`SystemModule::CANNED_RESPONSES_MACROS`), controlled via Dual Control (`module.canned_responses_macros.enabled`) and `.env` (`MODULE_CANNED_RESPONSES_MACROS_ENABLED`).

### 6.14 IT Contract Management & Software License Compliance (SAM, F-035, F-110)
The Contract Management & License Compliance module (`App\Services\ContractService`, `App\Services\ContractAttachmentService`, `App\Services\ContractPolicyEvaluationService`, `App\Services\LicenseComplianceService`, `App\Services\AssetDisposalService`, `App\Controllers\ContractController`, `App\Controllers\LicenseController`) extends the CMDB with commercial, legal, and audit-proof ITAM capabilities:
* **Contract Administration & Optional Costs (`contracts`, `contract_asset_links`, F-110):** Structured tracking of maintenance, leasing, SaaS, framework, and support agreements with per-contract optional cost toggle (`has_costs`, automatic nulling of `cost_amount` for cost-free contracts, conditional cost column & cost filter on `/contracts`, independent optional cost center), contract terms, notice periods (`cancellation_period_days`), and automatic deadline calculation (`getCancellationDeadline()`, red/amber/green traffic light status). CMDB CIs can be linked 1..n to contracts.
* **Categorized Contract Documents (`contract_attachments`, `ContractAttachmentService`, F-110):** Audit-proof document storage outside `public/` under `storage/contract_attachments/` (`0750`/`0640`, `finfo` magic-byte allowlist, 20 MB limit, SHA-256 hash, `realpath()` containment + `CSP: sandbox` downloads) across 8 categories (`ContractDocumentCategory`: Main Contract, Addendum, SLA, DPA/GDPR, TOMs/Security, Termination Confirmation, Offer/Price List, Other). Approved Application Procurement transitions (`AppProcurementService`) automatically carry over relevant documents (DPA, Offer, TOMs/Certificates).
* **Contract Health & Policies (`/contracts/health`, `ContractPolicyEvaluationService`, F-110):** Configurable governance rule engine (`contract_policy_rules`, `contract_policy_violations`, `contract.policy_manage`) with 9 protected default rules (`is_system = 1`) and a custom rule builder (`ContractPolicyRuleType` including configurable day thresholds, required document categories, and optional `unlinked_contract` checks). Violations are evaluated on demand, daily via cron, and immediately upon contract, document, or asset changes, surfaced on `/contracts/health`, in sidebar/toolbar badges, and directly on `/contracts/{id}`.
* **Automated Deadline & Policy Monitor (`cli/cron_contract_monitor.php`):** Daily check of active contracts for approaching cancellation deadlines (90-, 60-, and 30-day advance warnings) with automatic notification queueing in `mail_queue`, plus daily full Contract Health policy audit execution.
* **Software License Compliance (`software_licenses`, `license_assignments`):** Management of software pools by licensing model (`named_user`, `device`, `per_core`, `site_enterprise`). Target-vs-actual reconciliation (`calculateComplianceQuotient()`, `getComplianceOverview()`) calculates utilization ratios, visualizes KPIs on the SAM dashboard, and triggers alerts upon under-licensing (`assigned > total_quantity`).
* **DIN 66399 Disposal Certificate (`asset_disposals`):** When decommissioning endpoints and storage media, the CI status is irreversibly set to `decommissioned` and an official destruction certificate recording security level (e.g., `H-5`), certified vendor, and date is permanently stored in the audit trail.
* **Module Governance:** Optional module (`SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT`), controlled via Dual Control (`module.contract_and_license_management.enabled`) and `.env` (`MODULE_CONTRACT_AND_LICENSE_MANAGEMENT_ENABLED`).

### 6.15 Application Procurement & Software Onboarding (F-046, F-047, F-048, F-049, F-050, F-052, F-053, F-055, F-063)
The Application Procurement & Software Onboarding module (`App\Services\AppProcurementService`, `App\Services\AppProcurementBlueprintService`, `App\Services\AppProcurementTestService`, `App\Services\AppProcurementAiAssistantService`, `App\Services\AppProcurementPdfService`, `App\Controllers\AppProcurementController`, `App\Controllers\ProcurementReportingController`, `App\Controllers\Admin\AppProcurementBlueprintController`) digitizes the organization-wide approval workflow for software solutions (SaaS, On-Premise, Cloud PaaS). All frontend UI interactions are implemented completely free of inline JS via modular ES6 components `public/assets/js/modules/procurement.js` (filter bars, 4-step wizard, AI prefill, dossier dialogs, and QA test matrix) and `public/assets/js/modules/procurement_blueprint_designer.js` (visual blueprint, condition, and DAG designer including bidirectional JSON editor, color-coded phase/gate cards, `WeakSet`-backed expand/collapse state, and sticky structure outline with combined `.app-scroll-area` scrollspy and focus tracking per `F-063`) alongside semantic CSS components (`public/assets/css/components.css`) compliant with `docs/gui_guidelines.md`:
* **Process Blueprints & DAG Orchestration:** Versionable procurement blueprints (`app_procurement_blueprints`) structured into phases with directed acyclic gate dependencies (DAG). Review gates can execute conditionally (`condition`), run in parallel, or enforce quorum/Dual Control. Supported assignee types (`assignee_type`) include `role`, `service_center`, `position`, `user`, and `requester` (dynamic assignment to the applicant). Form and checklist schemas support text (`text`), textarea (`textarea`), number (`number`), date (`date`), and dropdown (`select`) field types.
* **Service Center Restriction & Mandatory Field Coupling (F-050):**
  * **Mandatory Default Service Center:** Every blueprint strictly requires a lead default Service Center (`default_service_center_id`).
  * **Allowlist of Permitted Service Centers:** Using a checkbox matrix (`allowed_service_center_ids_json`), administrators specify in the Blueprint Designer which Service Centers are authorized for a given procurement process. The default Service Center must belong to this set (dynamically synchronized).
  * **Guided Request Submission:** If exactly 1 Service Center is permitted, it is automatically locked and displayed read-only in the request form; when multiple Service Centers are permitted, a filtered dropdown preselected with the default is offered. In the Governance Schema Editor, the `service_center_id` field is protected against removal or deactivation. Server-side validation strictly checks every submission against the blueprint allowlist.
* **Ergonomic 4-Step Intake Wizard with Draft Resumption:**
  * Dedicated blueprint selection screen (`/app-procurement/create`) featuring blueprint cards with phase and gate overviews.
  * Step 1: Master data (with optional AI document analysis collapsed by default) automatically preselecting the blueprint's lead Service Center as a mandatory field.
  * Step 2: Responsibilities, user volume & budget. For business and IT ownership, organizational positions from the IRM module (`OrgPosition`) take precedence over system roles (`Role`).
  * Step 3: Intake questionnaire with dynamic checklist fields.
  * Step 4: Summary & completion with options to save as draft (`formnovalidate`) or submit formally.
  * Drafts can be fully resumed, edited, and re-saved at any time via `/app-procurement/{id}/edit` (`UpdateProcurementRequestDto`) without losing intake questionnaire responses.
* **Resubmission from Rejected Request with Intake Carry-Over (F-049):**
  When a procurement request is rejected at a review gate (`ProcurementStatus::REJECTED`), the original requester, administrators, and procurement managers (`procurement.manage`) can use the quick action *"Start new request from template"* (`POST /app-procurement/{id}/restart`, `restartFromRejected()`, `RestartProcurementFromRejectedDto`) to immediately create a new request in draft state (`DRAFT`). All master data, responsibilities, volume/budget data, structured intake questionnaire answers (`intakeData`), and all general intake attachments (not bound to a gate) are atomically copied into the new draft. Complete lineage is preserved via the `replaces_procurement_id` foreign key: the new draft displays an info banner indicating the rejecting gate and rejection rationale of its predecessor, while the rejected request links to all resulting successor requests along with their current status.
* **Phase 0: Triage & Role Acceptance Prior to Process Start:**
  Before entering functional review phases, every request passes through a mandatory Phase 0 (`stage_0_triage`):
  1. *Service Center Triage & Process Clearance (`gate_triage_sc`):* The lead Service Center reviews completeness and strategic fit. Rejection terminates the request (`REJECTED`).
  2. *Business Ownership Acceptance (`gate_acceptance_business_owner`):* Assigned to the selected IRM position or business role; unlocked only after successful Service Center triage.
  3. *Technical Ownership Acceptance (`gate_acceptance_technical_owner`):* Assigned to the selected IT operations position or role; unlocked in parallel with Business Ownership after triage.
  Only once both owners formally confirm ownership are the Phase 1 gates of the chosen blueprint unlocked.
* **AI Document Analysis & 1-Click Transition:** Local AI extraction from product sheets and TOM documents (`AppProcurementAiAssistantService`) plus atomic 1-click transition after final approval into CMDB (`CI#`, `/cmdb/{id}`), SAM (`CTR#` `/contracts/{id}`, license pool `/licenses/{id}`), and standalone Change Management (`CHG#`, `/changes/{id}`, `linked_change_id` / `Change-ID #` in the PDF dossier per `F-071`) with a cryptographically sealed audit PDF (`final_pdf_sha256`).
* **Strict Jurisdiction Enforcement & Quorum Simplification (F-079):** Exclusively the user, role, Service Center unit, or IRM position assigned to a gate (as well as active deputies for individuals and IRM positions) may regularly issue review decisions or cast quorum votes; blanket overrides for administrators, `procurement.manage`, and `procurement.gate.decide` have been removed. Exceptional override decisions require the explicitly Dual-Control-granted `approval.override` permission with mandatory justification (`is_override = 1`), while strictly maintaining self-approval locks and confidential Service Center isolation. To prevent user error, quorum voting UI (`SubmitGateVoteDto`) is shown only for multi-person quorums (`requiredApprovalsCount > 1`); standard single-reviewer gates directly present the standardized approval and conditions form.
* **Gate Reassignment & Delegation (`reassignGate()`):** Assigned reviewers can transfer their review gate to other roles, IRM positions, Service Centers, or specific users in case of absence or reassignment. Users holding `procurement.gate.assign` (or `procurement.manage` / `admin`) can reallocate any open gate (`POST /app-procurement/{id}/gates/{gateId}/reassign`, `ReassignProcurementGateDto`). Every reassignment is automatically recorded in request comments and the audit log (`procurement.gate.reassigned`).
* **Testing & Quality Assurance Phase (F-047):** Following completion of specialist reviews (Architecture, ISO, DPO, Works Council), the workflow executes an integrated testing phase prior to commercial sign-off and Go-Live:
  * **3 Parallel Test Tracks:** *Technical Test* (`test_technical`, owned by the lead Service Center), *Functional Integration* (`test_functional_integration`, owned by the requester/business unit), and *Functional Acceptance* (`test_functional_features`, owned by the requester/business unit).
  * **Structured Test Matrix (`AppProcurementTestCase`, `app_procurement_test_cases`):** Standardized column structure (*Function / Test Case*, *Expected Behavior*, *Test Result* [`pending`, `passed`, `passed_with_conditions`, `failed`], *Observed Result / Remarks*, *Screenshots*). Default test cases from blueprints are auto-populated on request creation; testers can add and edit unlimited additional test cases inline.
  * **Screenshot Evidence & Clipboard Paste (`Ctrl+V`):** Screenshots can be uploaded via file dialog, drag-and-drop, or directly from the clipboard (`Ctrl+V`). Image files are persisted tamper-evidently with SHA-256 hashes in `app_procurement_attachments` (linked via `test_case_id`) and offer an inline preview with lightbox.
  * **Ergonomic Test Delegation:** Reviewers can delegate their test gate via a dedicated modal to any functional testers or teams (`delegateTestGate()`, `DelegateProcurementTestGateDto`), complete with justification, dossier comment, and audit trail (`procurement.gate.delegated`).
  * **Validation & Approval Lock:** A test gate cannot be approved until at least one test case is documented. Whenever at least one test case remains in `failed` status, a technical approval lock (`ValidationException`) prevents sign-off and is visually highlighted in the web frontend.
  * **PDF Dossier Chapter:** The approval dossier (`AppProcurementPdfService`) includes a complete "Testing & Quality Assurance Protocol" chapter containing the tabular test matrix and references to all screenshots including SHA-256 hashes.
* **Standardized PDF Compliance & Approval Dossier (F-052):** The approval dossier (`AppProcurementPdfService`) is generated consistently organization-wide at maximum detail and in corporate styling conforming to [`docs/gui_guidelines.md`](../gui_guidelines.md) (design tokens `#0f172a`, `#2563eb`, `#f1f5f9`, `#e2e8f0`, semantic status badges as colored pills, monospace `Courier` font, and dynamic multi-line word wrapping with hanging indent without text truncation). It always encompasses all 10 chapters (Profile & TCO, Business Justification, all specialist reviews and gates including skipped checks with condition proof, consolidated operating conditions, approval table with individual quorum votes, QA test protocol, clarification loops, linked follow-up artifacts, complete attachment index, and a chronological status transition history from `audit_logs`). Physical signature lines are completely omitted in favor of the cryptographic SHA-256 integrity seal. Editorial metadata (document title, subtitle, footer text) is managed centrally under Administration → Settings (`/admin/settings?tab=procurement`).
* **Progressive Dossier Layout, Intake Consolidation & LIFO Phase Relocation (F-055):**
  * **Intake Consolidation:** All master data and intake questionnaire responses (`intakeData`) captured by the requester are consolidated directly in the upper dossier header area as a collapsible detail card displaying complete labels and values, eliminating the previously redundant box at the bottom of the page.
  * **Priority Reviewer Cockpit:** The action banner ("My Review Focus") is positioned at the very top above the dossier header card to immediately spotlight pending tasks for the logged-in reviewer.
  * **Progressive Phase Relocation:** Once a review phase is fully decided (approved, approved with conditions, or rejected), it leaves the lower active workspace and moves into the dossier body in the header section, forming a chronological approval record focused primarily on captured technical/business content and form values with a subtle reviewer note.
  * **LIFO Reopen Rule (Last-In-First-Out):** Only the most recently closed phase can be reopened (`reopenGate()`). Upon reopening, the phase immediately relocates from the upper dossier section back down into the active workspace; downstream gates are automatically re-locked (`ProcurementGateStatus::LOCKED`).
  * **Consolidated Communication Area:** General process comments and documented clarifications (clarification loops with net SLA pausing) are unified at the bottom of the page in a single communication section.
* **Procurement SLAs, Stakeholder Time Tracking & Process Reporting (F-053):**
  * **Hierarchical SLA Definition:** Overall blueprint target (`target_completion_days`) connected to the flexible SLA profile (`sla_profile_id`, business hours/holiday calendar via `SlaCalculatorService`) plus granular gate target durations (`target_duration_days`).
  * **Stopwatch Pause Management (`AppProcurementSlaService`, `app_procurement_sla_pauses`):** Automatic suspension of SLA clock tracking during clarification loops (`clarification_requested`) and applicant-assigned gates (`applicant_task`). Audit-proof persistence of all pause intervals and tracking of cumulative applicant dwell time (`total_applicant_wait_minutes`).
  * **Blameless Transparency:** Reviewers see their individual deadline status and net processing times inside active gates, plus—if overdue—an aggregated delay notice summarizing delays from other stakeholders without naming individuals.
  * **Multi-Stage Escalation & Cron Job (`cli/cron_procurement_sla_check.php`):** Cyclical deadline checks every 15 minutes with automatic escalation emails (Tier 1: 80% advance warning, Tier 2: 100% SLA breach, Tier 3: +2 days critical escalation to process owners).
  * **Process Management Reporting (`AppProcurementReportingService`, `ProcurementReportingController`):** Central dashboard (`/app-procurement/reporting`) with KPI cards (net lead times, SLA compliance rates, dwell times), bottleneck analysis by gates/departments, blueprint comparisons including chronological step-by-step detail analysis (`/app-procurement/reporting/blueprint/{id}`), and formatted CSV export (`procurement.reporting`).
* **Module Governance:** Fully configurable module (`SystemModule::APP_PROCUREMENT`, `module.app_procurement.enabled`, `MODULE_APP_PROCUREMENT_ENABLED`).

### 6.16 Global Corporate Design, Color Schemes & Display Modes (F-061, F-062)
The platform's visual presentation combines a globally administrator-defined corporate color scheme (`F-062`) with an individual brightness preference per end user (`F-061`):
* **Global Color Scheme (`App\Services\ColorSchemeService`, `App\Enums\ColorScheme`, `App\DTOs\AppearanceSettingsDto`, `App\DTOs\SaveAppearanceSettingsDto`):**
  * Under `/admin/settings?tab=appearance` (`SystemSettingsController::saveAppearance`, `POST /admin/settings/appearance`), administrators choose instance-wide among six curated enterprise palettes tuned to WCAG 2.1 AA (`blue`, `teal`, `emerald`, `indigo`, `amber`, `slate`) or `custom` mode (*Custom Corporate Design*).
  * In `custom` mode, administrators pick the primary/accent color (`appearance.custom_primary_color`), sidebar background color (`appearance.custom_sidebar_color`), and the 3 text colors (`appearance.custom_text_main_color`, `appearance.custom_text_sidebar_color`, `appearance.custom_text_on_primary_color`) via color pickers or use the 1-click helper (`ColorSchemeService::suggestOptimalTextColors()`). `ColorSchemeService::computeDerivedTokens()` automatically computes all light- and dark-mode shades (`--primary-hover`, `--primary-light`, `--primary-subtle`, `--primary-border`, `--primary-text-strong`, `--text-on-primary`, `--text-main`, `--text-secondary`, `--text-muted`, `--bg-sidebar-elevated`, `--border-sidebar`, `--text-sidebar-main`, `--text-sidebar-muted`) including intelligent hue-preserving dark-mode adaptation and 3-way WCAG 2.1 contrast ratio calculation (`calculateContrastRatio()`).
  * Every change is atomically logged in `system_settings` and `audit_logs` (`action = 'appearance.settings.updated'`) and synchronized flicker-free (Zero-FOUC) into `storage/appearance.json` and `storage/appearance/custom-scheme.css` (inside writable runtime storage outside read-only `public/` code). `App\Controllers\AppearanceController` delivers the stylesheet CSP-compliantly with caching via `GET /appearance/custom-scheme.css` (plus legacy alias `GET /assets/css/custom-scheme.css`, including maintenance-mode allowlisting and automatic fallback generation) through `Response::css()`; `App\Core\View` automatically injects `data-color-scheme` into `views/layouts/app.php` and `views/layouts/guest.php`.
* **Individual Brightness Mode (`public/assets/js/modules/theme.js`, `F-061`):** Independently of the global color scheme, every user chooses between `system` (`prefers-color-scheme`), `light`, and `dark` (`data-theme`) in the topbar user menu or under `/profile`. Print views (`@media print`) and PDF dossiers (`AppProcurementPdfService`) always stay in the neutral standard print layout for documentary authenticity.

### 6.17 Internationalization (i18n) & Multilingual Support (F-074)
ServiceAnker employs a zero-dependency i18n and l10n architecture with German (`de`) and English (`en`, international 24-hour format) as equal first-party languages (`strict => true`, default enabled list `['de', 'en']`) alongside manifest-based extensibility for community language packs (`strict => false`):
* **Language Pack Structure (`lang/{locale}/`):** Each locale contains a `manifest.php` (code, native name, `direction`, `intl_locale`, date/time formats, `fallback_chain`, `strict`) plus 23 lazily loaded domain files (`common`, `auth`, `navigation`, `enums`, `roles_permissions`, `validation`, `errors`, `portal`, `tickets`, `changes`, `problems`, `cmdb`, `irm`, `kb`, `procurement`, `reports`, `admin`, `admin_templates`, `admin_settings`, `emails`, `pdf`, `ai`, `js`).
* **Core Engine & Formatting:** `LocaleRegistry` (with `realpath()` containment and strict code allowlist), `LocaleContext` (including `runWithLocale()` for isolated background rendering), `Translator` (dot notation, `{placeholder}` interpolation, ICU pluralization via `ext-intl` `MessageFormatter`, and multi-tier fallback chain), and `LocaleFormatter` (`format_date()`, `format_datetime()`, `format_number()`, `format_currency()`). All 94 Backed Enums delegate `label()`/`description()` to `enums.*`, and all 136 RBAC permission descriptions are localized via `lang/{locale}/roles_permissions.php` (`Permission::localizedDescription()` / `Permission::translateDescription()`) with database fallback.
* **Hybrid Locale Resolution & CSP-Compliant Frontend:** `LocaleMiddleware` and `LocaleService` deterministically resolve the request locale (Demo Mode & Revisor strictly isolated via session/cookie without DB mutation; authenticated users via `users.locale`; guests via cookie + optional `Accept-Language` header). `LocaleController` exposes `POST /locale` (CSRF- and open-redirect-protected) as well as `GET /i18n/{locale}.js` as a cached ES6 module (`public/assets/js/modules/i18n.js`) for all frontend modules.
* **System Emails, Exports & AI Assistants:** `EmailTemplateService` resolves all 17 `SystemEmailTemplate` templates along a 4-tier cascade (*SC Override + Locale → Global Override + Locale → `lang/{locale}/emails.php` → Fallback Chain → `de`*); all 8 dispatch callers render in the recipient's locale (`LocaleContext::runWithLocale()`), while completion distribution lists and archived PDF dossiers use the instance default locale. `AppProcurementPdfService`, `AssetDisposalService`, `ReportingService`, `ExportService`, and `AppProcurementReportingService` support localized output including hardened WinAnsi transliteration. All 6 `AiTask` profiles pull default prompts from `lang/{locale}/ai.php` and support the `{{language}}` placeholder for custom admin prompts.
* **Multilingual In-App Documentation & Project Portal (`F-075`):** `DocumentationLocaleService` (with `ResolvedDocumentationFileDto`) resolves all 41 translated core documents under `docs/en/` (38 user/admin/role/module manuals plus `TECHNICAL_DOCUMENTATION.md`, `hardening.md`, and `PERMISSIONS.md`) along `LocaleRegistry::resolveFallbackChain()` with strict `realpath()` containment and pre-whitelist canonical path normalization (`DocumentationController`, `SystemSettingsController`, `MarkdownHelper`). When a translation does not exist (e.g., historical `docs/features/*.md`), `views/admin/settings/documentation.php` renders a contextual fallback notice banner. The public project portal `serviceanker.org` is built via `website/prepare_docs.py` as a bilingual dual build (`mkdocs.yml` for `/` and `mkdocs.en.yml` for `/en/`, `extra.alternate`, isolated search indexes, `font: false`) alongside `README.en.md` and fail-closed link/anchor validation across both trees.
* **Automated Quality Assurance:** Checks #6, #7, #10, and #13 in `bin/verify_docs.php` as well as `DocumentationIntegrityTest`, `I18nIntegrityTest`, `LocaleAndTranslatorTest`, and `DocumentationLocaleTest` enforce 100% key and placeholder parity, valid ICU syntax, informal German "Du" tone in `lang/de/*.php`, and completeness, controller/permission coverage, and absence of internal development IDs in `docs/en/`.

---

## 7. Interfaces & External Integrations

### 7.1 Email Integration (IMAP, SMTP Queue, MS Graph API)
* **IMAP Ingest (`App\Services\ImapIngestService`):** Polls configured mailboxes, parses sender, subject, and MIME multipart bodies, extracts attachments, and automatically creates incidents (including persistence in `ticket_emails`) or appends replies to existing ticket threads.
* **Microsoft Graph API (`App\Services\MsGraphClientService`):** Modern Microsoft 365 integration via the OAuth2 Client Credentials Flow without insecure Basic Auth.
* **Asynchronous SMTP Queue (`App\Services\SmtpQueueService`) & Central SMTP Client (`App\Core\SmtpClient`):** Outbound emails are saved transactionally in `mail_queue` and dispatched asynchronously. Both queue delivery and mailbox test sending (`MailAccountService`) use the central, RFC 5321/5322-compliant `App\Core\SmtpClient` (Plain/STARTTLS/SSL with SNI, `AUTH LOGIN` & `AUTH PLAIN` negotiated via `EHLO` capabilities, CRLF normalization & dot-stuffing, plus structured error diagnostics for timeouts, dropped connections, and port/encryption mismatches).
* **Ticket Email Threading, Reply & Forward (`App\Services\TicketEmailService`):** Supports targeted replies (`reply`) and forwarding (`forward`) of emails received on a ticket. Generates proper RFC 5322 threading headers (`In-Reply-To`, `References`), formats quoted messages, adds subject prefixes (`Re:`, `Fwd:`), and records actions audit-proof in `audit_logs` and `ticket_comments`.

### 7.2 LDAP / Active Directory Integration
* **Authentication (`App\Services\LdapAuthService`):** Secure authentication against Windows Server Active Directory or OpenLDAP (LDAPS on port 636 or StartTLS on port 389).
* **User & Group Synchronization (`App\Services\LdapSyncService`, `cli/ldap_sync.php`):** Automated reconciliation of users, Organizational Units (OUs), and group memberships with role mapping.

### 7.3 REST & Asynchronous Fetch APIs
All API endpoints under `/api/` communicate using JSON with a uniform envelope:
```json
{
  "success": true,
  "data": { ... },
  "error": null
}
```
On error:
```json
{
  "success": false,
  "data": null,
  "error": {
    "code": "VALIDATION_FAILED",
    "message": "The submitted input data is invalid.",
    "details": { "email": "Invalid email format" }
  }
}
```

Key API endpoints and their controllers under `App\Controllers\Api\`:
* `POST /api/v1/cmdb/ingest` (`CmdbDiscoveryApiController`): Ingestion of hardware and network scans.
* `GET /api/v1/cmdb/{id}/topology` & `GET /api/v1/cmdb/{id}/blast-radius` (`CiTopologyApiController`): Topology graph and cascade impact analysis.
* `POST /api/cmdb/external/webhook` & `GET /api/cmdb/options` (`ExternalCmdbApiController`): External CMDB synchronization webhooks (e.g., i-doit) and dynamic CI selection.
* `POST|GET /api/tickets/{id}/heartbeat` (`CollisionController`): Agent Collision Detection heartbeat.
* `POST /api/tickets/{id}/*` (`TicketApiController`) & `POST /api/tickets/{id}/ai/*` (`TicketAiApiController`): Asynchronous ticket actions and AI assistance (reply draft, 3-bullet summary, triage, KB article draft).
* `GET /api/deflection` & `POST /api/deflection/track` (`DeflectionController`) as well as `GET /api/smart-search` (`SmartSearchApiController`): Smart-Search ticket deflection suggestions and deflection tracking.
* `GET /api/search/global` (`GlobalSearchController`) & `GET|POST|DELETE /api/quick-links*` (`UserQuickLinkController`): Spotlight search and personal topbar quick links.
* `POST /api/ui-preferences/tables/{tableKey}` & `POST /api/ui-preferences/tables/{tableKey}/reset` (`UserUiPreferenceApiController`, F-076): Persist and reset personal table column visibility and ordering (`users.ui_preferences`, explicitly allowed for read-only Revisor accounts in `RevisorReadOnlyMiddleware`).
* `GET /api/kpi` (`KpiController`): Aggregated KPIs (MTTR, SLA compliance).
* `POST /api/v1/inbound/monitoring-alert` (`MonitoringAlertApiController`): Ingestion of monitoring alerts (Nagios, Zabbix, Prometheus).
* `GET|POST|PUT|PATCH|DELETE /api/scim/v2/*` (`ScimApiController`): SCIM 2.0 Enterprise Identity Provisioning.
* `GET /api/canned-responses`, `GET /api/macros` & `POST /api/tickets/{id}/apply-macro` (`MacroApiController`), `GET /api/categories` (`CategoryApiController`), `GET /api/templates/{id}` (`TemplateApiController`), `GET /api/changes/conflicts` (`ChangeApiController`), `GET /api/problems/search*` (`ProblemApiController`), `GET|POST /api/major-incidents/{id}/timeline` (`MajorIncidentApiController`), `GET|POST /api/broadcasts*` (`StatusApiController`), `GET /api/data/*` (`DataManagementApiController`).
* Administrative Diagnostic & Control APIs: `LdapApiController` (`/api/ldap/*`), `LlmApiController` (`/api/admin/llm/*`), `MailAccountApiController` (`/api/admin/mail-accounts/*`), `MailMonitorApiController` (`/api/admin/mail/*`), `MaintenanceModeApiController` (`/api/admin/maintenance/*`), `DatabaseMigrationApiController` (`/api/admin/database/*`), `AppProcurementApiController` (`/api/app-procurement/*`), `VulnerabilityApiController` (`/api/v1/vulnerabilities/ingest`, `/api/v1/cmdb/cis/{id}/sbom`, `/api/v1/cmdb/sbom/ingest`, `/api/vulnerabilities/advisories/{id}/ai-*`, F-081–F-084, F-108), `DemoApiController` (`/api/demo/reset`, active only when `APP_DEMO_MODE=true` + strong `DEMO_RESET_TOKEN`).

### 7.4 Webhooks & Monitoring Ingest
* **Inbound Webhooks:** Endpoints secured via SHA-256 hashed monitoring tokens for automated incident creation from third-party systems.
* **Outbound Webhooks (`App\Services\WebhookQueueService`):** Event-driven delivery of webhooks on ticket and change events. Includes SSRF protection (blocking private IP addresses such as `127.0.0.1`, `10.0.0.0/8`, `192.168.0.0/16`, and Docker subnets).

---

## 8. Background Workers & Scheduling

To keep web requests responsive and reliably execute periodic tasks, ServiceAnker provides a CLI-based worker system.

### 8.1 Worker Architecture (`bin/worker.php`)
The central worker dispatcher `bin/worker.php` serves as the **Single Source of Truth** for all periodic background jobs: on bare-metal deployments (Linux systemd/cron, Windows Task Scheduler) it runs them via `run-all` or `daemon`; inside the Docker worker container (`CONTAINER_ROLE=worker`, `Dockerfile`), the entrypoint queries the authoritative job list via `php /var/www/html/bin/worker.php list-periodic` and invokes each CLI script in an isolated shell subprocess (fully compatible with hardened `disable_functions = exec,...` in `docker/php-security.ini`). It orchestrates the following specialized background scripts:

| CLI Script | Default Interval | Description |
| :--- | :--- | :--- |
| `cli/cron_sla_check.php` | Every minute | Checks open tickets against SLA deadlines, computes escalation levels, and triggers notifications. |
| `cli/cron_ticket_auto_close.php` | Periodic (via `bin/worker.php ticket:auto-close` / Cron) | Evaluates resolved tickets against the auto-close rule configured under `/admin/transitions` (F-112), sends one-time pre-closure warnings (with legacy grace period), and atomically closes due tickets with system comment, audit log, and event. |
| `cli/cron_mail_ingest.php` | Every minute | Polls new emails via IMAP / MS Graph and converts them into tickets or thread replies. |
| `cli/cron_mail_queue.php` | Every minute | Dispatches pending emails from `mail_queue` via SMTP. |
| `cli/cron_webhook_queue.php` | Every minute | Processes pending outbound webhooks with exponential backoff. |
| `cli/cron_irm_lifecycle.php` | Daily / Every 15 minutes | Checks time-limited IRM entitlements (`valid_until`) and executes the periodic recertification schedule cycle (Target-Target auto-start, Target-Actual snapshot reminders & fresh-snapshot auto-start, deadline warnings/escalations, and blocker alerts via `mail_queue`, F-105). |
| `cli/cron_irm_provision.php` | Every 5 minutes | Executes queued automatic provisioning jobs for target systems. |
| `cli/cron_contract_monitor.php` | Daily | Checks active IT contracts for approaching cancellation deadlines (90-, 60-, 30-day advance warnings) and enqueues alerts in `mail_queue`. |
| `cli/cron_procurement_sla_check.php` | Every 15 minutes | Evaluates SLA targets for active procurement requests and review gates, detects overruns factoring in business hours and pauses, and sends multi-stage escalation emails (F-053). |
| `cli/cron_vulnerability_sla_check.php` | Every 15–30 minutes | Monitors remediation SLAs for open vulnerability findings (`warning`/`breached`), sends 14-day reminders for expiring dual-control exceptions, and automatically reopens expired risk acceptances (`php bin/worker.php vuln:sla`, F-081). |
| `cli/cron_vulnerability_feed_sync.php` | Hourly | Synchronizes enabled public vulnerability feeds (CERT-Bund/BSI WID, CSAF 2.0, CISA KEV, NVD, EPSS, OSV) and executes automated CMDB/SBOM/SAM/watchlist correlation (`php bin/worker.php vuln:feeds`, F-082). |
| `cli/cron_vulnerability_recorrelate.php` | Daily (cooldown via `VULN_RECORRELATION_INTERVAL_HOURS`, `--force`, `--days=N`) | Runs a batch-optimized full inventory reconciliation of all (including closed) advisories against CMDB, SBOM, SAM, and product watchlists with automatic reopening, obsolete pending-match cleanup, F-085 conflict flagging, and consolidated notification (`php bin/worker.php vuln:recorrelate`, F-086). |
| `cli/cron_vulnerability_scanner_sync.php` | Hourly | Pulls scan results from active pull scanner connectors (OpenVAS, Tenable, Defender TVM, Qualys, Wazuh) and processes deduplication, auto-close, and regression reopening (`php bin/worker.php vuln:scanners`, F-083). |
| `cli/import_vulnerability_feed_offline.php` | On-demand (CLI) | Air-gap offline import of local feed bundles (`.json`, `.xml`, `.rss`, `.csv`, `.zip`) without internet access including automated correlation (F-082). |
| `cli/cron_sacm_policy_audit.php` | Daily / Periodic | Runs automated evaluations of all active Configuration Policy Rules and updates data quality violations in the CMDB (F-043). |
| `cli/cron_external_cmdb_sync.php` | Periodic / Cyclic | Runs inbound synchronization for all active external CMDB connectors (e.g., i-doit) into the local shadow cache (F-045). |
| `cli/worker_cmdb_sync_queue.php` | Continuous / Cron | Processes due outbound write-backs to source systems from the asynchronous synchronization queue (F-045). |
| `cli/cron_gdpr_cleanup.php` | Daily (02:00) | Pseudonymizes closed historical data according to configured GDPR retention periods. |
| `cli/cron_log_rotation.php` | Every minute / Periodic (Worker) | Checks `storage/logs/*.log` independently of the database against `LOG_MAX_SIZE_MB`, rotates via `flock`-protected `copytruncate` with optional gzip compression (`LOG_MAX_FILES`, `LOG_COMPRESS`), and prunes historical `install_report_*.{md,json}` archives (`php bin/worker.php logs:rotate [--force]`, F-096). |
| `cli/ldap_sync.php` | Hourly | Performs automated full synchronization with configured LDAP / Active Directory servers. |
| `cli/setup_baremetal.php` | One-time / On-demand | Native Bare-Metal Setup Wizard (pre-flight checks, DB init, vHost & systemd generators). |
| `cli/generate_install_report.php` | One-time / On-demand | Generates an automated, audit-proof installation and status report (Markdown & JSON). |
| `cli/generate_db_grants.php` | One-time / On-demand | Generates RDBMS-specific Least-Privilege & Audit-Hardening SQL grants (F-030). |

### 8.2 Process Safety & Protection Mechanisms
* **Central CLI SAPI Protection (`App\Core\CliGuard`):** All CLI scripts and wrappers execute `CliGuard::assertCli()` at startup. Web SAPIs (`fpm-fcgi`, `apache2handler`, `litespeed`, `cli-server`) as well as HTTP/CGI invocations are blocked with `HTTP 403`, while shared-hosting SSH/cron invocations via `cgi-fcgi`/`cgi` without HTTP context variables remain supported.
* **Exclusive File Locking (`flock`):** Each CLI worker acquires an exclusive lock file on startup (`storage/locks/cron_*.lock`). If another instance is already running, the new process terminates immediately.
* **Drain Guard / Maintenance Protection:** Via `cli/bootstrap_cli.php`, all workers check whether `storage/maintenance.flag` is set. If active, no new runs are started.
* **Idempotency:** All worker routines are fault-tolerant and produce zero duplicates when re-executed after network interruptions.

---

## 9. Security, Compliance & Audit Architecture

### 9.1 Role-Based Access Control (RBAC) & 7 Standard ITIL Roles
> **Complete Permission Reference:** A detailed catalog of all **136 fine-grained permission slugs** (organized across 22 functional modules), their purpose, protected routes, and the complete role-permission matrix is available in the dedicated reference [`docs/en/PERMISSIONS.md`](PERMISSIONS.md).

| Role | Description | Scope of Permissions |
| :--- | :--- | :--- |
| **Admin** | System Administrator | Full access to configuration, users, roles, templates, and system diagnostics. |
| **Revisor** | Audit & Compliance Auditor | System-wide read access to tickets, CMDB, IRM, and audit trails; operational write actions technically blocked. |
| **Teamlead** | Service Team Lead | Ticket administration, team assignments, escalation handling, and reports. |
| **Agent** | Support & ITIL Agent | Handling assigned tickets, CI administration, Knowledge Base. |
| **Approver** | Approver / CAB Member | Approving Changes, Service Requests, procurement gates, and IRM access requests. |
| **Asset Manager** | ITAM & License Manager | Management of CMDB assets, IT contracts, software licenses (SAM), and baselines. |
| **Requester** | End User / Customer | Submitting own requests, viewing own tickets and orders, confirming resolutions. |

### 9.2 Auditability & Append-Only Audit Trail
* Every modification to core entities is seamlessly recorded in `audit_logs` (user, action, entity, ID, timestamp, IP address, `old_values`, `new_values`).
* **Transactional Binding:** Writing the audit log occurs within the exact same database transaction as the data change.
* **Append-Only:** The `audit_logs` table allows neither `UPDATE` nor `DELETE`.
* **Secrets-at-Rest Protection:** Passwords, hashes, API keys, webhook secrets, and LLM credentials are stored encrypted via `App\Core\Crypto` (AES-256-GCM with purpose-bound HKDF/HMAC key derivation `derivePurposeKey()`) and automatically masked in the audit log (`[GEÄNDERT]`). Outside explicit dev/test modes (`local`, `dev`, `development`, `testing`), `Crypto` and `Database` strictly reject insecure defaults or a missing `APP_KEY` (Fail-Closed).
* **Transport, Header & SSRF Protection:** Strict Content Security Policy (`script-src 'self'` without `'unsafe-inline'`), `Content-Security-Policy: sandbox` on download endpoints, `View::safeHref()` blocking `javascript:`/`data:` links, and centralized SSRF defense (`App\Core\UrlSafetyValidator` including IPv4-mapped/NAT64/Teredo/6to4 IPv6 filtering and DNS pinning via `CURLOPT_RESOLVE`).
* **Self-Lockout Prevention:** The last active system administrator can never be deactivated, deleted, or demoted.

### 9.3 Web Vulnerability Protections (OWASP Top 10)
* **Cross-Site Scripting (XSS):** Consistent output escaping of all dynamic variables via `e($val)` (`htmlspecialchars` with `ENT_QUOTES | ENT_SUBSTITUTE`). In JavaScript contexts, `json_encode()` with hex flags is used.
* **Cross-Site Request Forgery (CSRF):** Cryptographic CSRF tokens in all forms, verified server-side in `CsrfMiddleware`. For additional controller-level verification (e.g., `ProblemController`, `TicketController::linkProblem()`), `App\Core\Session::verifyCsrfToken(string $token): bool` provides a timing-safe comparison (`hash_equals`) against the session token.
* **Server-Side Request Forgery (SSRF):** All outbound connections (webhooks, OIDC, external CMDB, LLM APIs) are centrally validated via `App\Core\UrlSafetyValidator`. Cloud metadata endpoints (`169.254.169.254`), redirects, and unsafe schemes are always blocked; private networks (`127.0.0.0/8`, `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`, link-local) are blocked by default and can only be explicitly enabled via `ALLOW_PRIVATE_NETWORK_URLS` or `PRIVATE_NETWORK_ALLOWLIST`.
* **CSV Formula Injection (CWE-1236):** Export cells starting with `=`, `+`, `-`, `@`, `\t`, `\r`, or `\n` (even after leading spaces) are centrally neutralized via `App\Core\CsvSafetyHelper` with a leading apostrophe (`'`).
* **OIDC ID-Token & Webhook Authentication:** `OidcAuthService` cryptographically verifies JWS signatures against the Identity Provider's JWKS including `iss`/`aud`/`exp`/`nonce` claims; `ExternalCmdbApiController` mandates an encrypted `webhook_secret_encrypted` (HMAC-SHA256 / Bearer).
* **Secure File Management:** Uploads are validated via `finfo_file` magic bytes, stored outside the web root (`storage/attachments/`) under random UUIDs, and streamed exclusively through authenticated controllers with `Content-Disposition: attachment`.
* **Transport Encryption:** HSTS (`Strict-Transport-Security`) with automatic HTTPS enforcement after cryptographic key validation.

### 9.4 Technical Four-Eyes Principle (Dual Control) & Privileged Roles (PAM, F-042, F-070)
* **Dynamic Dual-Control Configuration & Default Pre-Selection:** For each fine-grained permission, administrators can configure under `/admin/roles/dual-control` (also linked directly from `/admin/roles/{id}/permissions`) whether granting it requires Dual Control (`permissions.requires_dual_control = 1`). By default, in addition to `audit.view_ip` (non-removable) and the core permissions `user.manage`, `role.manage`, and `system.settings`, critical infrastructure and integration permissions (`auth_security.manage`, `ldap.manage`, `scim.manage`, `admin.database.manage`, `mail_account.manage`, `webhook.manage`, `cmdb.external.manage`, `system.modules.manage`) are pre-flagged for Dual Control.
* **Dual-Control-Protected Removal of Dual Control:** Enabling Dual Control on additional permissions (security hardening) takes effect immediately; removing an existing Dual-Control requirement keeps it active and instead creates a global approval request (`permission_grant_requests` with `grant_type = 'dual_control_removal'`, `role_id = NULL`) that must be approved or rejected by a second administrator.
* **Minimum Two Active Administrators (Dual-Control Deadlock Prevention):** Seeding (`DatabaseSeeder`) always creates two admin accounts (`admin`, `admin2`). `UserService::MIN_ACTIVE_ADMINS = 2` guarantees across `UserService`, `RoleService`, `ScimProvisioningService`, `LdapSyncService`, and `IrmService` that the count of active administrators can never drop below 2.
* **Privileged Roles (Cascading Protection):** Any role containing at least one Dual-Control permission (`$role->isPrivileged($dualControlSlugs)`) is automatically classified as a privileged Dual-Control role.
* **Privilege Escalation Prevention (User-to-Role Assignment):** When an administrator assigns a privileged Dual-Control role to a user in `/admin/users`, it does not take effect immediately; instead, it creates an approval request (`permission_grant_requests` with `grant_type = 'role_assignment'`). Only after approval by a second administrator in the Dual-Control cockpit does the user receive the target role.
* **Strict Self-Approval Prevention:** The requesting administrator can never approve or process their own grant request (technically enforced in `RoleService::decidePermissionGrant`).
* **Controlled Custom Role Editing & Base Role Changes (`F-097`):** Under `POST /admin/roles/{id}` (`RoleController::update()` → `RoleService::updateRole()`), administrators can update the name, description, and `base_role` of custom roles (`is_system = 0`) with atomic audit logging. System roles remain immutable, non-system-admins are restricted to non-privileged roles and targets, and any base role transition into or out of privileged base roles (`admin`, `revisor`) is symmetrically blocked while users are assigned to the role (protecting Dual Control, read-only auditor enforcement, and `UserService::MIN_ACTIVE_ADMINS`). Live impact hints backed by `RoleRepository::countServiceCenterAssignmentsForRole()` alert administrators to affected users and direct Service Center assignments.

---

## 10. Configuration Reference (.env)

System configuration is managed via standardized environment variables or the project `.env` file (template: `.env.example`). All settings are loaded at startup via `App\Core\Env::load()`:

| Environment Variable | Type | Default (`.env.example`) | Description & Security Policy |
| :--- | :--- | :--- | :--- |
| **APP_ENV** | string | `production` | Runtime environment: `production` (live operations) or `local` / `development` (development). |
| **APP_DEBUG** | bool | `false` | Enables verbose error output with stack traces. Strictly `false` in production! |
| **DISPLAY_ERRORS** | string | `Off` | PHP directive for direct HTML error display (`On` / `Off`). Strictly `Off` in production. |
| **COMPOSE_PROFILES** | string | `local-db` | Docker Compose profiles: `local-db` (bundled MySQL container), leave blank for external DB, `dev` for Mailpit. |
| **APP_URL** | string | `http://localhost:8080` | Full base URL of the web application (required for email links, CSAT tokens, and redirects). |
| **APP_PORT** | int | `8080` | Host port for the web container. Automatically adjusted by deployment scripts on conflict. |
| **APP_SOURCE_URL** | string | `https://github.com/Hiosher/serviceanker` | Public source code URL for the AGPL-3.0 notice in the app and login footer (Section 13 AGPL-3.0: point to your own source repository for modified network deployments). |
| **APP_HOMEPAGE_URL** | string | `https://serviceanker.org` | Optional project/documentation URL for the UI footer and demo banner (validated via `safe_href()`; leave empty to hide). |
| **APP_IMPRINT_URL** | string | *(empty)* | Optional URL for Legal Notice / Imprint in the app and login footer (DACH compliance; leave empty to hide). |
| **APP_PRIVACY_URL** | string | *(empty)* | Optional URL for Privacy Policy in the app and login footer (DACH compliance; leave empty to hide). |
| **APP_DEMO_MODE** | bool | `false` | Enables Public Demo Mode (F-073): 1-click role login, demo banner with role switcher, and safeguards (outbound block, seed-account protection, blocking maintenance mode & live DB migration). Strictly `false` in production! |
| **DEMO_RESET_TOKEN** | string | *(empty)* | Optional Bearer secret (min. 32 characters) for the automated reset endpoint `POST /api/demo/reset` (Fail-Closed: effective only when `APP_DEMO_MODE=true` and key length is sufficient). |
| **DEMO_RESET_SCHEDULE_LABEL** | string | *(empty / localized)* | Optional human-readable notice text for the automatic reset interval displayed in the demo banner and demo login page; empty = automatic DE/EN localization (`täglich ca. 03:00 Uhr MEZ/MESZ` / `daily around 03:00 CET/CEST`). |
| **APP_TIMEZONE** | string | `UTC` | Time zone of the PHP backend and database. Strictly `UTC` per Architecture Rule 6. |
| **APP_DISPLAY_TIMEZONE** | string | `Europe/Berlin` | Local time zone for formatted display of date and time values in views. |
| **APP_LOCALE** | string | `de` | Instance default language for fresh installations, background workers, and fallback when no system setting is saved (F-074). |
| **APP_FALLBACK_LOCALE** | string | `de` | Technical fallback locale for missing language keys in translation catalogs (`lang/{locale}/`, F-074). |
| **APP_ENABLED_LOCALES** | string | *(empty)* | Optional `.env` override for enabled locales (comma-separated, e.g., `de,en`); empty = controlled via `/admin/settings/platform?tab=localization` (F-074, F-099). |
| **APP_KEY** | string | *(empty)* | 32-byte cryptographic key for AES-256-GCM (`openssl rand -hex 32`). Mandatory in production! |
| **AUTO_MIGRATE** | bool | `true` | Automatically executes all pending SQL migrations via `cli/migrate.php` on container startup. |
| **AUTO_SEED** | bool | `true` | Initializes standard roles, permissions, and master data via `cli/seed.php`. Optionally `false` in production. |
| **SEED_TEST_DATA** | bool | `false` | Controls seeding scope during deployment: `false` = only 6 ITIL standard roles, permissions, and admin account (hardened production); `true` = includes additional test data (test users for all roles, demo tickets, CMDB, KEDB & IRM). |
| **ADMIN_INITIAL_PASSWORD** | string | *(empty)* | Optional initial password for the system administrator (`admin`) during initial seeding (if omitted, a random one-time password is generated and `must_change_password = 1` is enforced). |
| **WORKER_INTERVAL_SECONDS** | int | `60` | Execution interval of the supervisor worker (`bin/worker.php`) in seconds. |
| **GDPR_RETENTION_DAYS** | int | `365` | Statutory retention period for closed tickets in days prior to pseudonymization by `cron_gdpr_cleanup.php`. |
| **DB_DRIVER** | string | `mysql` | Database driver. Supported: `mysql` (default), `pgsql` (PostgreSQL), or `sqlsrv` (MS SQL Server). |
| **DB_HOST** | string | `db` | Hostname or IP address of the database server (`db` or `mysql` by default inside Docker). |
| **DB_PORT** | int | `3306` | Network port of the database server (`3306` for MySQL, `5432` for PostgreSQL, `1433` for MS SQL). |
| **DB_BIND_IP** | string | `127.0.0.1` | Host IP binding for the exposed database port (prevents unauthorized external access). |
| **DB_EXTERNAL_PORT** | int | `3306` | Host port for external database tools (DBeaver, TablePlus, DataGrip). |
| **DB_DATABASE** | string | `serviceanker` | Name of the primary ServiceAnker database. |
| **DB_USERNAME** | string | `serviceanker_user` | Database user account with privileges on `DB_DATABASE`. |
| **DB_PASSWORD** | string | `secret_password` | Password of the database user. |
| **DB_ROOT_PASSWORD** | string | `root_secret` | Administrative (root) password for the MySQL container. |
| **DB_MIGRATION_USERNAME** | string | *(empty)* | Optional migration user with DDL privileges for `bin/migrate.php` (Least Privilege per F-030). |
| **DB_MIGRATION_PASSWORD** | string | *(empty)* | Password for the migration user. |
| **DB_AUDIT_READONLY_USERNAME** | string | *(empty)* | Optional auditor user with read-only access exclusively to `audit_logs` (SIEM/auditors). |
| **DB_AUDIT_READONLY_PASSWORD** | string | *(empty)* | Password for the read-only audit user. |
| **INSTALL_MSSQL** | bool | `false` | Opt-in Docker build argument for Microsoft SQL Server (`sqlsrv`/`pdo_sqlsrv` + `msodbcsql18`). Defaults to `false` so the base image remains 100% FOSS. |
| **ACCEPT_MSSQL_EULA** | string | `N` | Explicit acceptance (`Y`) of the proprietary Microsoft ODBC Driver 18 EULA during Docker build; mandatory whenever `INSTALL_MSSQL=true`. |
| **DB_TRUST_SERVER_CERTIFICATE** | bool | `true` | Specific to `sqlsrv`: server certificate validation for encrypted TLS connections. |
| **DB_ENCRYPT** | bool | `true` | Specific to `sqlsrv`: enforces TLS encryption for the database connection. |
| **DB_SSL_MODE** | string | `prefer` | Specific to `pgsql`: SSL connection mode (`disable`, `prefer`, `require`, `verify-ca`, `verify-full`). |
| **MAILPIT_UI_PORT** | int | `8025` | Host port for the Mailpit webmail test UI (active under `dev` profile). |
| **MAILPIT_SMTP_PORT** | int | `1025` | Host port for the Mailpit SMTP server (active under `dev` profile). |
| **SMTP_HOST** | string | `mailpit` | Hostname of the outbound SMTP server (e.g., `mailpit` locally or corporate mail server). |
| **SMTP_PORT** | int | `1025` | Port of the outbound SMTP server (`1025` Mailpit, `587` StartTLS, `465` SMTPS). |
| **MAIL_FROM_ADDRESS** | string | `itsm@serviceanker.local` | Default sender email address for system notifications and ticket updates. |
| **MAIL_FROM_NAME** | string | `ServiceAnker Helpdesk` | Default sender display name for outbound emails. |
| **MODULE_TICKETING_ENABLED** | bool | `true` | Hard feature toggle for the Ticketing module (overrides Admin DB). |
| **MODULE_CHANGE_MANAGEMENT_ENABLED** | bool | `true` | Hard feature toggle for Change Management (RFCs, phases, calendar). |
| **MODULE_CMDB_ENABLED** | bool | `true` | Hard feature toggle for Configuration Items & Asset Tracking. |
| **MODULE_IRM_ENABLED** | bool | `true` | Hard feature toggle for Identity & Rights Management (IGA/IAM). |
| **MODULE_KNOWLEDGE_BASE_ENABLED** | bool | `true` | Hard feature toggle for Knowledge Base (FAQ, KB articles, deflection). |
| **MODULE_REPORTING_ENABLED** | bool | `true` | Hard feature toggle for Reporting, CSAT analytics & GDPR. |
| **MODULE_STATUS_PAGE_ENABLED** | bool | `true` | Hard feature toggle for Service Status Page & incident broadcasts. |
| **MODULE_PROBLEM_MANAGEMENT_ENABLED** | bool | `true` | Hard feature toggle for the Problem Management module (RCA, Known Errors, workarounds; overrides Admin DB). |
| **MODULE_MAJOR_INCIDENTS_ENABLED** | bool | `true` | Hard feature toggle for Major Incident Management & Live War Room (overrides Admin DB). |
| **MODULE_CANNED_RESPONSES_MACROS_ENABLED** | bool | `true` | Hard feature toggle for Canned Responses & 1-Click Action Macros (overrides Admin DB). |
| **MODULE_CONTRACT_AND_LICENSE_MANAGEMENT_ENABLED** | bool | `true` | Hard feature toggle for IT Contract Management & Software License Compliance (SAM; overrides Admin DB). |
| **MODULE_SCIM_ENABLED** | bool | `false` | Hard feature toggle for SCIM 2.0 Identity Provisioning REST API (RFC 7643 / RFC 7644; overrides Admin DB). |
| **MODULE_APP_PROCUREMENT_ENABLED** | bool | `true` | Hard feature toggle for Application Procurement & Software Onboarding (`SystemModule::APP_PROCUREMENT`, F-046; overrides Admin DB). |
| **MODULE_SELF_SERVICE_ORDERS_ENABLED** | bool | `true` | Hard feature toggle for the Self-Service Orders view (`SystemModule::SELF_SERVICE_ORDERS`, F-054; overrides Admin DB). |
| **MODULE_VULNERABILITY_MANAGEMENT_ENABLED** | bool | `true` | Hard feature toggle for Enterprise Vulnerability Management (`SystemModule::VULNERABILITY_MANAGEMENT`, F-081; overrides Admin DB). |
| **OUTBOUND_HTTP_PROXY** | string | *(empty)* | Optional global corporate HTTP(S) proxy for outbound feed and scanner requests (SSRF-validated via `UrlSafetyValidator`, F-082). |
| **OUTBOUND_PROXY_NO_PROXY** | string | `localhost,127.0.0.1,::1` | Comma-separated host/domain bypass list (`NO_PROXY`) for direct connections without proxy (F-082). |
| **VULN_RECORRELATION_INTERVAL_HOURS** | int | `24` | Minimum interval in hours for the periodic full inventory reconciliation in `cli/cron_vulnerability_recorrelate.php` / `bin/worker.php` (overridable via `--force`, F-086). |
| **LOG_MAX_SIZE_MB** | int | `20` | Maximum size (in MiB, range `1`–`1024`) per active `storage/logs/*.log` file before automatic `copytruncate` rotation (`LogRotationService` / `cli/cron_log_rotation.php`, F-096). |
| **LOG_MAX_FILES** | int | `5` | Maximum number of retained rotated generations (`*.log.1[.gz]` to `*.log.N[.gz]`, range `1`–`100`) per log file (F-096). |
| **LOG_COMPRESS** | bool | `true` | Enables gzip compression (`zlib`) for rotated log archives under `storage/logs/` (F-096). |
| **LOG_INSTALL_REPORT_RETENTION** | int | `10` | Number of historical installation reports retained per file extension (`install_report_*.md` / `*.json`, range `1`–`200`) under `storage/logs/` (F-096). |
| **DOCKER_LOG_MAX_SIZE** | string | `10m` | Maximum size of a Docker `json-file` container log file (`stdout`/`stderr`) per service in `docker-compose.yml` (F-096). |
| **DOCKER_LOG_MAX_FILE** | int | `5` | Maximum number of rotated Docker `json-file` container log files per service in `docker-compose.yml` (F-096). |
| **TRUSTED_PROXIES** | string | *(empty)* | Comma-separated list of trusted reverse proxy IPs or CIDR ranges (e.g., `127.0.0.1,10.0.0.0/8`). Only requests from listed proxies may evaluate `X-Forwarded-Proto` for HTTPS detection and Secure cookies. |
| **ALLOW_PRIVATE_NETWORK_URLS** | bool | `false` | Global on-premise exception for private RFC 1918 / loopback networks in outbound webhooks/connectors. Cloud metadata endpoints (`169.254.169.254`) remain permanently blocked. |
| **PRIVATE_NETWORK_ALLOWLIST** | string | *(empty)* | Comma-separated list of explicitly permitted internal hostnames, IPs, or CIDR subnets for outbound connections in on-premise deployments (recommended over `ALLOW_PRIVATE_NETWORK_URLS=true`). |

---

## 10.1 Complete Service & Component Catalog

To ensure maintainability and documentation integrity, the following table lists all core components of the service layer:

| Service Class | Domain / Responsibility | Associated Repositories & Models |
| :--- | :--- | :--- |
| `AiConfigurationService` | Management of granular AI task profiles (model, multilingual default prompts from `lang/{locale}/ai.php` including `{{language}}` interpolation & automatic upgrade of unmodified built-in defaults, provider/endpoint inheritance with anti-credential-rebinding, temperature) & module governance (F-027, F-074) | `AiTaskConfigurationRepository`, `LlmConfigurationRepository` |
| `AiPromptSanitizer` | Central boundary-aware PII masking (email, IBAN, IPv4, phone numbers while preserving business IDs such as `CHG#`/`APP#`/`INC#` and ISO dates), XML delimiter neutralization, `<think>` stripping, balanced JSON extraction, and output validation / prompt-echo defense (`App\Services\Llm\AiPromptSanitizer`, F-027, F-028, F-046) | `OllamaClient`, `TicketAiAssistantService`, `AppProcurementAiAssistantService` |
| `AppProcurementAccessService` | Central authorization and access logic (Single Source of Truth) for procurement dossiers and review gates: resolves custom role slugs including `base_role`, Service Center memberships, active IRM positions, and time-bounded deputies (`user_deputies`), and provides multi-DBMS-portable SQL predicates for list queries and Global Search (F-046) | `UserRepository`, `RoleRepository`, `ServiceCenterRepository`, `IrmRepository`, `UserDeputyRepository` |
| `AppProcurementAiAssistantService` | AI-assisted document analysis of uploaded vendor materials (product sheets, quotes, TOMs, DPAs, certificates) to prefill request and specialist gate forms including source citations and condition drafts (`AiTask::PROCUREMENT_DOC_ANALYSIS`, F-046) | `ProcurementDocumentExtractorService`, `AiConfigurationService`, `AuditLogRepository` |
| `AppProcurementBlueprintService` | Management, versioning, and DAG validation of flexible procurement blueprints (configurable Phase 0 triage `stage_0_triage`, permanent mandatory governance roles, parallel/conditional review gates, advanced AND/OR condition engine, `auto_approve_condition`, `required_document_categories`, Go-Live `transition_config`, F-046, F-056) | `AppProcurementBlueprintRepository`, `AuditLogRepository` |
| `AppProcurementPdfService` | Generation of the multi-page, print-ready, standardized PDF review and approval dossier compliant with `docs/gui_guidelines.md` (design tokens, semantic status badges, dynamic multi-line wrapping without truncation, all 10 review and QA chapters including status chronology), central metadata management (`system_settings`), and cryptographic SHA-256 integrity seal (F-046, F-052) | `AppProcurementRepository`, `AppProcurementGateRepository`, `AuditLogRepository` |
| `AppProcurementReportingService` | Aggregation and analysis of procurement KPIs, lead times, SLA compliance rates, departmental bottlenecks, and structured CSV export for process management (F-053) | `AppProcurementRepository`, `AppProcurementGateRepository`, `AppProcurementBlueprintRepository`, `AuditLogRepository` |
| `AppProcurementService` | End-to-end lifecycle of Application Procurement (`APP#`), DAG gate orchestration, advanced condition evaluation (AND/OR rule groups, deferred gate references `gate.<key>.<field>`), automatic gate approval (`auto_approve_condition`), required document enforcement (`required_document_categories`), live duplicate detection, LIFO reopen rule (F-055), and configurable 1-click Go-Live transition (`transition_config`, F-046, F-056) into CMDB (`CI#`), SAM (`CTR#`, license pool), and Change Management (`CHG#`) | `AppProcurementRepository`, `AppProcurementGateRepository`, `AppProcurementBlueprintRepository`, `AuditLogRepository` |
| `AppProcurementSlaService` | Calculation, monitoring, and stopwatch pause control for SLAs across procurement requests and gates, cumulative dwell-time tracking, and escalation tier triggering (F-053) | `SlaCalculatorService`, `AppProcurementRepository`, `AppProcurementGateRepository`, `AppProcurementBlueprintRepository`, `AppProcurementSlaRepository`, `SlaRepository`, `UserRepository`, `AuditLogRepository` |
| `AppProcurementTestService` | Complete testing and quality assurance documentation for application procurement workflows: structured test-case matrix management, screenshot evidence capture with SHA-256 hash and inline preview, approval lock validation, gate delegation, and auto-population of standard blueprint test cases (F-047) | `AppProcurementTestCaseRepository`, `AppProcurementRepository`, `AppProcurementGateRepository`, `AuditLogRepository` |
| `ApprovalHubService` | Module- and confidentiality-aware aggregation of all pending approvals for a user (including deputies and four-eyes self-approval exclusion) across Tickets, Changes/CAB, Application Procurement, Vulnerability 4AP exceptions, and active IRM recertification campaigns for the Dashboard and central `/orders?tab=approvals` hub (F-092) | `ApprovalHubSummaryDto`, `TicketService`, `ChangeWorkflowRepository`, `AppProcurementService`, `VulnerabilityExceptionRepository`, `IrmRepository` |
| `ApprovalWorkflowService` | Multi-stage approval chains for Changes & Service Requests | `WorkflowRepository`, `UserDeputyRepository`, `TicketApproval` |
| `AssetDisposalService` | Audit-proof DIN 66399 disposal documentation and irreversible CI status transition to `decommissioned` | `AssetDisposalRepository`, `CmdbRepository`, `AuditLogRepository` |
| `AssetLabelService` | Barcode & QR code generation for CMDB asset labels | `CmdbRepository`, `cmdb_cis` |
| `AttachmentService` | Secure storage & streaming of file uploads with magic-byte validation | `TicketRepository`, `TicketAttachment` |
| `AuditLoggerService` | Transaction-safe writing, filtering (including date range, actor, entity ID & Multi-DBMS full-text search), counting (`countByFilter`), and KPI aggregation (`getSummaryStats`) for the tamper-proof audit trail (F-094) | `AuditLogRepository`, `AuditLog`, `AuditLogFilterDto` |
| `AuthService` | User authentication, session initialization & brute-force protection | `UserRepository`, `User` |
| `BareMetalSetupService` | Pre-flight verification, `.env` setup & configuration generators for Linux bare-metal (Apache/Nginx/Systemd) and Windows Server with IIS 10+, PHP-FastCGI & Windows Task Scheduler (F-020, F-059) | `BareMetalPreFlightResultDto`, `BareMetalSetupConfigDto`, `GeneratedConfigFilesDto`, `storage/install/` |
| `CannedResponseService` | Management of reusable canned responses, shortcut validation & XSS-safe single-pass placeholder interpolation (`PlaceholderEngine`, F-032) | `CannedResponseRepository`, `ServiceCenterRepository`, `UserRepository`, `AuditLoggerService` |
| `CategoryService` | Central category management, validation, slug generation, n:m Service Center assignment, scopes, and transaction-safe audit logging (F-044) | `TicketCategoryRepository`, `AuditLoggerService` |
| `ChangeManagementService` | Standalone ITIL Enterprise Change Management (F-018 / F-071 / F-090 / F-093 / F-101): RFCs (`changes`) including server-side pagination (`countChanges`, `listChanges` with `OFFSET` replacing the hard 150-row cap), draft/change editing (`/changes/{id}/edit`), live conflict detection (`detectConflicts`), composable transactional delegation from Vulnerability Management, phase transitions (`ChangePhase` including `draft`), comments, attachments, subtasks, CI change listings (`listChangesForCi`), ticket links & deployment types | `ChangeManagementRepository`, `ChangeRequest`, `UpdateChangeRequestDto`, `PaginationDto`, `ChangeDeploymentType` |
| `ChangeTemplateService` | Management of standalone change templates (`change_templates`, including `is_public` for end users, form schemas & DAG workflows, F-071) | `ChangeTemplateRepository`, `ChangeTemplate` |
| `ChangeWorkflowService` | Standalone CAB approval and DAG workflow engine for Changes (`change_approvals`, `change_workflow_steps`, F-071) | `ChangeWorkflowRepository`, `ChangeApproval`, `ChangeWorkflowStep` |
| `ChangeEmailService` | Bidirectional email communication directly from Changes including `[CHG#...]` reply matching during ingest (works even when Ticketing is disabled, F-071) | `ChangeEmailRepository`, `ChangeEmail`, `SmtpQueueService` |
| `ProcurementEmailService` | Bidirectional email communication directly from procurement dossiers (`APP#YYYY-MM-DD-XXXX`): tenant-scoped dispatch via the Service Center mailbox, F-022 reply/forward, optional gate binding & "Waiting for Vendor" SLA pause, inbound matching including confidential Service Center isolation and secure attachment import (MS Graph & IMAP) with text extraction (works even when Ticketing is disabled, F-072) | `AppProcurementEmailRepository`, `AppProcurementRepository`, `AppProcurementGateRepository`, `AppProcurementSlaService`, `SmtpQueueService`, `AuditLogRepository` |
| `CmdbDiscoveryService` | Auto-Discovery ingest for hardware scans & network agents | `CmdbApiKeyRepository`, `CmdbRepository` |
| `CmdbService` | CI inventory including server-side pagination (`getAllCis`/`countCis`, F-101), relationships, lifecycles, ownership, automatic 1-CI vulnerability recorrelation on CI create/update/status change (F-090), and type-based automatic numbering including on-save asset tag generation (F-107) | `CmdbRepository`, `CmdbTypeTemplateRepository`, `CmdbNumberingService`, `VulnerabilityCorrelationService`, `PaginationDto` |
| `CmdbNumberingService` | Configurable CMDB numbering schemes (CI number & asset tag) per CI type (F-107): pattern validation (`{JJ}`/`{JJJJ}`/`{MM}`/`{TT}` + `#` sequence), reset plausibility checks, persistent atomic multi-DBMS sequences, optional shared inventory counter circle (`_shared`), collision skipping, manual-override locking & side-effect-free preview (`GET /cmdb/number-preview`) | `CmdbTypeTemplateRepository`, `CmdbNumberSequenceRepository`, `CmdbNumberingRuleDto`, `CmdbNumberPreviewDto`, `ClockInterface` |
| `CiBaselineService` | Creation, approval, versioning, and side-by-side diffs of configuration baselines (target states, F-043) | `CiBaselineRepository`, `CmdbRepository`, `AuditLogRepository` |
| `CiDriftDetectionService` | Automated detection of unauthorized deviations (Configuration Drift) from discovery/ingest, status-group filtering (`getDrifts`), resolution notes, and rollback workflows including validated status/type reverts (F-043, F-094) | `CiDriftRepository`, `CiBaselineRepository`, `CmdbRepository`, `AuditLogRepository` |
| `CiTopologyService` | Recursive graph traversal for interactive topology maps and calculation of cascade impact scope (Blast Radius, F-043) | `CiTopologyRepository`, `CmdbRepository` |
| `CiPolicyEvaluationService` | Configurable CMDB Health & Policy engine (F-043, F-113): manages protected default and custom policy rules (`CiPolicyRuleType`, `SaveCiPolicyRuleDto`), 10 rule types with multi-CI-type & status filters, `decommissioned` exclusion, full audits (`evaluateAllRules`), incremental rule/CI evaluation (`evaluateSingleRule`, `evaluateCiById`, `evaluateCisByIds`), and deleted custom type cleanup (`handleDeletedCiType`) | `CiPolicyRepository`, `CmdbRepository`, `CmdbTypeTemplateRepository`, `AuditLogRepository`, `ClockInterface` |
| `CiChangeExecutionService` | Management of planned CI attribute modifications in Change Management and atomic commit to the CMDB on Change completion (F-043) | `CiChangeAttributeRepository`, `CmdbRepository`, `AuditLogRepository` |
| `ContractService` | IT contract lifecycle including optional costs (`has_costs`, F-110), server-side pagination (`getAllContracts`/`countContracts`, F-101), deadline calculation (90/60/30-day cancellation warnings), asset linking, attachment cleanup on delete, and immediate policy re-evaluation | `ContractRepository`, `ContractAttachmentRepository`, `ContractAttachmentService`, `ContractPolicyEvaluationService`, `UserRepository`, `AuditLogRepository`, `PaginationDto` |
| `ContractAttachmentService` | Audit-proof upload, download, and deletion of categorized contract documents (`storage/contract_attachments/`, `finfo` allowlist, 20 MB limit, SHA-256, `realpath()` containment, procurement document carry-over, and policy re-evaluation, F-110) | `ContractAttachmentRepository`, `ContractRepository`, `AuditLogRepository`, `ContractPolicyEvaluationService`, `UploadContractAttachmentDto` |
| `ContractPolicyEvaluationService` | Configurable Contract Health & Policy engine (F-110): manages protected default and custom policy rules (`ContractPolicyRuleType`, `SaveContractPolicyRuleDto`), full audits (`evaluateAllRules`), incremental single-contract checks (`evaluateContractById`), and dashboard KPIs | `ContractPolicyRepository`, `ContractRepository`, `ContractAttachmentRepository`, `UserRepository`, `AuditLogRepository`, `EvaluateContractPolicyResultDto` |
| `CsatService` | Customer Satisfaction feedback loops with cryptographic tokens | `CsatRepository`, `TicketFeedback` |
| `CustomGroupService` | Assignment groups within Service Centers (ESM) | `CustomGroupRepository`, `ServiceCenterGroup` |
| `DatabaseGrantGeneratorService` | Generation of RDBMS privilege scripts for the 3-user role model (Principle of Least Privilege & Audit Hardening, F-030) | MySQL, PostgreSQL, SQL Server dialects |
| `DatabaseMigrationService` | Execution & logging of multi-DB migrations | `schema_migrations`, DDL dialects |
| `DemoModeService` | Public Demo Mode (F-073): Fail-Closed 1-click role login, quick role switcher with audit trail, and complete lock- & maintenance-protected multi-DBMS demo reset (`MySQL`/`PgSQL`/`SQLSRV`/`SQLite`, fresh seeding with ephemeral passwords, `storage/` & `custom-scheme.css` cleanup) | `App\Core\DemoMode`, `ColorSchemeService`, `UserRepository`, `AuditLogRepository`, `DemoLoginRequestDto`, `DemoResetResultDto` |
| `DocumentationLocaleService` | Multilingual resolution of in-app documentation files (`docs/{locale}/`) along `LocaleRegistry::resolveFallbackChain()` with canonical path normalization, strict `realpath()` path-traversal protection, fallback detection (`ResolvedDocumentationFileDto`), and unified sidebar catalog & short-title formatting (`formatSidebarEntryTitle()`, `buildCatalogEntry()`, F-075) | `LocaleRegistry`, `LocaleContext`, `ResolvedDocumentationFileDto` |
| `DocumentationVisibilityService` | Configurable visibility of user manuals (master manual, role guides, 16 module manuals) including module-state ceiling, role whitelist resolution, `USER_MANUAL.md` chapter filtering, and audit logging (F-067) | `ModuleRepository` (`system_settings`), `ModuleManagementService`, `AuditLoggerService` |
| `ExportService` | CSV & JSON exports with Formula Injection protection | `ImportExportTemplateRepository` |
| `ExternalCmdbConflictService` | Detection and resolution of synchronization conflicts between ServiceAnker and source systems (`local_wins`, `remote_wins`, `ignore`, F-045) | `CmdbSyncConflictRepository`, `CmdbRepository`, `ExternalCmdbWriteBackService`, `AuditLogRepository` |
| `ExternalCmdbSyncService` | Inbound synchronization of external CIs (e.g., from i-doit JSON-RPC) into the local shadow cache including hashing and conflict detection (F-045) | `CmdbExternalConnectorRepository`, `CmdbRepository`, `CmdbSyncConflictRepository`, `AuditLogRepository`, `ExternalCmdbAdapterFactory`, `ExternalCmdbAdapterInterface`, `IdoitJsonRpcAdapter` |
| `ExternalCmdbWriteBackService` | Asynchronous queuing and API pushing of operational CI updates (e.g., Change completion, status change) to external source systems (F-045) | `CmdbRepository`, `CmdbExternalConnectorRepository`, `CmdbSyncQueueRepository`, `AuditLogRepository`, `ExternalCmdbAdapterFactory`, `ExternalCmdbAdapterInterface`, `IdoitJsonRpcAdapter` |
| `GdprAnonymizerService` | BSI/GDPR pseudonymization of closed historical data | `UserRepository`, `TicketRepository` |
| `GlobalSearchService` | Cross-module, fully localized spotlight search across all active modules (Tickets, Service Catalog, Major Incidents, Procurement, Contracts, Licenses, CMDB, Knowledge Base, Users, Changes, Problems, IRM, System Status, Vulnerabilities) strictly enforcing module activation, RBAC, and tenant boundaries (F-040, F-084, F-094) | `ServiceCenterRepository`, `ModuleManagementService`, `MajorIncidentRepository` (`tickets`, `service_catalog_items`, `major_incidents`, `app_procurement_requests`, `contracts`, `software_licenses`, `configuration_items`, `kb_articles`, `users`, `change_request_details`, `problems`, `org_positions`, `irm_certification_campaigns`, `monitored_services`, `service_centers`, `vulnerability_*`) |
| `ImapIngestService` | Automated email parsing & ticket creation via IMAP | `MailAccountRepository`, `MailIngestLog` |
| `LocaleService` | Hybrid language & localization control (F-074): resolution chain (demo/cookie, `users.locale`, `Accept-Language`, instance default), admin configuration in `system_settings` with audit trail, and coverage metrics for installed language packs (`lang/*/manifest.php`) | `LocaleRegistry`, `LocaleContext`, `Translator`, `LocaleFormatter`, `LocaleMiddleware`, `LocaleController`, `UserRepository`, `AuditLogRepository` |
| `ImportService` | CSV & JSON imports with validation & conflict handling | `ImportJobRepository`, `ImportExportRegistry` |
| `ImportExportTemplateService` | Management of field-mapping templates for data exchange | `ImportExportTemplateRepository` |
| `IrmCertificationScheduleService` | Periodic recertification schedules per application/CI (`irm_certification_schedules`, Migration `089`), global schedule defaults (`system_settings`), fail-closed reviewer resolution, drift-free fixed-calendar due-date advancement on campaign completion, hybrid automation, 4 deduplicated `mail_queue` notification categories, and mandatory justification on deactivation/postponement (F-105) | `IrmCertificationScheduleRepository`, `IrmRepository`, `CmdbRepository`, `UserRepository`, `AuditLoggerService`, `IrmService` |
| `IrmLifecycleService` | Monitoring of time-limited roles & orchestration of the daily recertification schedule run (F-105) | `IrmRepository`, `IrmCertificationScheduleService` |
| `IrmProvisioningConnectorService` | Management, SSRF/TLS-hardened connection tests, and webhook dispatch (`GRANT`/`REVOKE`) for application-specific or global IRM provisioning connectors including `Crypto::encrypt()` and anti-credential-rebinding (F-100) | `IrmProvisioningConnectorRepository`, `CmdbRepository`, `AuditLoggerService`, `UrlSafetyValidator` |
| `IrmProvisioningService` | Automated provisioning of entitlements to target systems (LDAP, webhook connectors, manual tickets including `manual_ticket_id` linking & manual fallback for failed jobs, F-100) | `IrmRepository`, `IrmProvisioningConnectorService`, `TicketRepository`, `IrmProvisioningQueueItem` |
| `IrmService` | Identity & Rights Management, entitlement requests, JML workflows, in-review target capture, Zero-Target confirmation & two-phase combined recertification campaigns (`Target-Target -> Target-Actual`, F-014, F-103, F-104, F-106) | `IrmRepository`, `IrmTargetSystemService`, `PermissionGrantRequest`, `CaptureSollEntitlementDto` |
| `IrmTargetSystemService` | Target-vs-actual reconciliation for target system snapshots including exclusion of Phase-1 revoked entitlements (F-106) | `IrmTargetSystemRepository` |
| `KnowledgeBaseService` | Management, Multi-DBMS-portable full-text/category search & server-side pagination (`countArticles`, `countSearchArticles`, `ESCAPE '!'`, 2-character terms & internal runbooks, F-093 / F-101), and transactional editing/deletion of Knowledge Base articles, FAQs & resolutions including deflection | `UpdateKbArticleDto`, `PaginationDto`, `KbArticle`, `AuditLogRepository` |
| `LicenseComplianceService` | Software License Compliance (SAM) including server-side pagination (`getAllLicenses`/`countLicenses`, F-101), target-vs-actual reconciliation, under-/over-licensing checks, seat assignments | `SoftwareLicenseRepository`, `AuditLogRepository`, `PaginationDto` |
| `LdapAuthService` | Authentication of Active Directory / OpenLDAP users | `LdapConfigRepository` |
| `LdapClientService` | Bind and search operations against LDAP directories | `LdapClientInterface` |
| `LdapSyncService` | Periodic user & group synchronization run | `LdapGroupMappingRepository`, `UserRepository` |
| `LlmConfigurationService` | Management of LLM prompts & connection settings (Ollama/APIs) | `LlmConfigurationRepository` |
| `LogRotationService` | Platform-independent, database-free `copytruncate` log rotation (64 KiB streaming, gzip, symlink/path containment), archive pruning, `install_report_*` retention, and log directory sizing for `SystemHealthService` (F-096) | `LogRotationConfigDto`, `LogRotationResultDto`, `storage/logs/` |
| `MailAccountService` | Configuration & health checks for inbound mailboxes | `MailAccountRepository` |
| `MailAdministrationService` | Global email settings & dispatch profiles | `MailSettingsRepository`, `MailCenterProfileRepository` |
| `EmailTemplateService` | Multilingual editable system email templates (`email_notification_templates.locale`), 4-tier cascade (SC+Locale → Global+Locale → `lang/{locale}/emails.php` → Fallback Chain), placeholder/block rendering (`{#key}...{/key}`, `{signature}`) & dispatch control (F-068, F-074) | `EmailNotificationTemplateRepository`, `MailAdministrationService`, `AuditLoggerService` |
| `MailMonitorService` | Monitoring of ingest errors, queue status & logs including Ticketing module guard during ticket reprocessing (F-065) | `MailMonitorRepository`, `ModuleManagementService` |
| `MacroExecutionService` | Management and atomic transactional execution of multi-step 1-click action macros on tickets including `TicketStateMachine` validation and aggregated audit logging (`macro_executed`, F-032) | `TicketMacroRepository`, `CannedResponseService`, `TicketRepository`, `UserRepository`, `TicketStateMachine`, `PriorityMatrixService`, `SlaCalculatorService`, `AuditLoggerService` |
| `MajorIncidentService` | ITIL v4 Major Incident Management (crisis workflow, incident swarming, stakeholder broadcasts, war room coordination, PIR generation) | `MajorIncidentRepository`, `MajorIncidentTimelineRepository`, `TicketRepository`, `StatusPageService`, `WebhookQueueService`, `AuditLogRepository` |
| `ModuleManagementService` | Modular architecture, feature toggles & Dual-Control approvals | `ModuleRepository`, `system_settings` |
| `NavigationService` | Single Source of Truth for main navigation & home widget "Navigation & Quick Access" (F-054): RBAC & module filtering into typed DTOs including admin 4-eyes badge counters (`NavigationItemDto::$badgeCount`, F-094), Email Administration as module-independent core infrastructure (F-065), and clearly separated admin domains (*Service Configuration*, *Automation & AI*, *Users & Access*, *System & Operations* with split *Platform & Interface* `/admin/settings/platform` and *System & Infrastructure* `/admin/settings/system` views, F-099) | `ModuleManagementService`, `MajorIncidentRepository`, `PermissionGrantRequestRepository` |
| `MaintenanceModeService` | Activation/deactivation of maintenance mode (including flag write-permission check) & Drain Guard for workers | `storage/maintenance.flag` |
| `MonitoringIngestService` | Ingestion of external monitoring alerts via webhook | `MonitoringTokenRepository` |
| `MsGraphClientService` | Microsoft 365 Graph API client via OAuth2 Client Credentials | `MsGraphClientInterface` |
| `NotificationPreferenceService` | Modular notification preferences by domain and event, 1-click presets, protection of non-suppressible security emails, pre-enqueue evaluation (F-038), module filtering (F-065), and role/permission-based event filtering (`isEventRelevantForUser`) preserving stored preferences for disabled modules or hidden events (F-093) | `NotificationPreferenceRepository`, `UserRepository`, `AuditLogRepository`, `ModuleManagementService` |
| `OidcAuthService` | OpenID Connect / OAuth2 SSO with PKCE, Discovery, JIT provisioning & claim mapping | `OidcConfigRepository`, `UserRepository`, `RoleRepository`, `AuditLoggerService` |
| `PasswordResetService` | Secure password reset workflows using SHA-256 tokens | `PasswordResetRepository`, `PasswordReset` |
| `ProblemService` | ITIL v4 Problem Management (root cause analysis, 5-Why methodology, workaround broadcasting to incidents, auto-closing linked incidents, KEDB drafts & Change Request linking) | `ProblemRepository`, `ProblemLinkRepository`, `CmdbRepository`, `AuditLogRepository`, `TicketRepository`, `KnowledgeBaseRepository`, `ChangeManagementRepository` |
| `ProcurementDocumentExtractorService` | Secure local text extraction from uploaded vendor documents (PDF, DOCX, TXT, Markdown) including page/section markers and prompt-delimiter sanitization for AI procurement analysis (F-046) | `app_procurement_attachments`, `storage/attachments/procurement/` |
| `PriorityMatrixService` | Priority computation from Impact and Urgency | `SlaRepository` |
| `ReportingService` | Aggregation of ITSM KPIs (MTTR, First Contact Resolution) | `ReportingRepository` |
| `RoleService` | Management of RBAC roles (including custom role editing & base role transitions `F-097`), permissions & Dual Control (four-eyes principle) | `RoleRepository`, `PermissionRepository`, `PermissionGrantRequestRepository`, `UserRepository` |
| `RoutingRuleService` | Event-driven dispatching & assignment rules to Service Centers and agents | `SlaRepository`, `RoutingRule` |
| `ScimProvisioningService` | Standardized SCIM 2.0 inbound provisioning REST API (RFC 7643 / RFC 7644) for cloud IdPs (Entra ID, Okta), Bearer token validation (SHA-256), immediate deprovisioning on offboarding, PATCH handling, role/center mappings, and audit logging | `ScimTokenRepository`, `ScimMappingRepository`, `UserRepository`, `RoleRepository`, `AuditLoggerService`, `ModuleManagementService` |
| `ServiceCatalogValidator` | JSON schema validation of dynamic Service Catalog fields | `ServiceCatalogRepository` |
| `ServiceCenterScopeService` | Central fail-closed governance service for Service Center access and team lead mandates (F-095, Option A "Capability × Mandate": `resolveAccessibleCenterIds()`, `resolveLeadCenterIds()`, `canLeadCenter()`, `assertCanLeadCenter()`, `resolveActiveCenterLeadUsers()`, never granting admin wildcard to custom roles) | `ServiceCenterRepository`, `UserRepository`, `ServiceCenterMemberRole` |
| `ServiceCenterService` | Management of Enterprise Service Centers (tenants) including separate assignment of team leads (`lead`) and agents (`agent`) across users, custom groups, and LDAP groups (`SyncServiceCenterHandlersDto`, F-095) | `ServiceCenterRepository`, `UserRepository` |
| `SlaCalculatorService` | Precise net SLA calculation with business hours, pauses & dynamic Service Center team lead escalation (F-095, replacing static fallback address, honoring user locale, opt-out preferences, deduplication & distribution fallback) | `SlaRepository`, `SlaProfile`, `SlaPause`, `ServiceCenterScopeService`, `MailCenterProfileRepository` |
| `SmartSearchService` | Full-text search & keyword-based resolution suggestions | `KnowledgeBaseRepository` |
| `SmtpQueueService` | Asynchronous queuing & dispatch of outbound emails | `MailQueueItem` |
| `SslCertificateService` | SSL/TLS certificate management & PEM key validation | `SslSettingsRepository` |
| `StatusPageService` | Management of monitored services, incidents & public status pages | `StatusPageRepository`, `MonitoredService` |
| `SystemHealthService` | Real-time checks of database, all 12 `storage/` runtime directories (incl. on-demand detection), read-only code/configuration protection (`APP_ENV`- & demo-aware, F-098), log volume (`LogRotationService`, F-096) & queues including actionable remediation steps (`action_items`) | System metrics, `LogRotationService` |
| `TemplateManagementService` | Dynamic ticket and form templates | `ServiceCatalogRepository` |
| `TicketDeflectionService` | Measurement & logging of self-service ticket deflection | `TicketDeflectionLogRepository` |
| `TicketEmailService` | Email communication inside ticket threads, Reply & Forward including RFC 5322 threading | `TicketEmailRepository`, `TicketEmail` |
| `TicketAiAssistantService` | ITIL domain service for AI assistants (reply suggestions, 3-bullet summaries, triage & KB drafts) complying with the 6 AI guardrails | `TicketRepository`, `ServiceCenterRepository`, `AiTaskConfigurationRepository`, `AuditLogRepository` |
| `TicketService` | Core logic for Incident & Service Request management including tenant-isolated list/pagination counts (`countTicketsForUser`, F-094 / F-101 / F-102), bulk delegation, net SLA, and atomic audit logging; shares central `PaginationDto` + `views/partials/pagination.php` across all 29 paginated list and reporting views (including desktop viewport table frames `.table-viewport-card`, `View::tableViewportClass()`/`tableViewportAttrs()`, `Auto` default row-count mode via device-local `sa_vp_rows` cookie, and `public/assets/js/modules/table_viewport.js` across all 22 single-table and 3 conditional views) | `TicketRepository`, `Ticket`, `TicketFilterDto`, `PaginationDto` |
| `TicketStateMachine` | Role-based ITIL & custom state transitions (`StateMachineMode`), transition matrices, presets & mandatory field validations (F-036) | `TicketStatus`, `StateMachineMode`, `TicketStateMachineConfigDto`, `AuditLoggerService`, `system_settings` |
| `TicketAutoCloseService` | Automatic closure of resolved tickets (`Resolved → Closed`), pre-warning grace period, 5 closure guards, live preview, permanent per-ticket exemption & email dispatch (F-112) | `TicketRepository`, `SlaRepository`, `UserRepository`, `ApprovalWorkflowService`, `ServiceCenterRepository`, `EmailTemplateService`, `NotificationPreferenceService`, `EventDispatcher`, `AuditLoggerService` |
| `TicketCollaborationService` | Direct ticket collaboration / input management (5 target types, lifecycle, confidentiality confirmation, recipient resolution, F-077) | `TicketCollaborationRepository`, `TicketRepository`, `UserRepository`, `ServiceCenterRepository`, `CustomGroupRepository`, `IrmRepository`, `AuditLoggerService` |
| `TicketCustomFieldFormatterService` | Localized presentation formatting for validated Service Request and IRM custom fields (`FormattedCustomFieldDto`, `TicketCustomFieldsViewDto`): resolves IDs (`ci_id`/`cmdb_ci`, `entitlement_id`, `target_position_id`, `target_user_id`, `irm_queue_item_id`, `campaign_id`, `cert_item_id`) into entity names, translates enum/option codes (`position`/`user`, `permanent`/`temporary`, `IrmQueueAction`, `IrmProvisioningType`, `IrmDeltaStatus`), deduplicates ID/name pairs, formats calendar dates locale-aware, and omits empty optional fields | `CmdbRepository`, `IrmRepository`, `UserRepository`, `FormattedCustomFieldDto`, `TicketCustomFieldsViewDto` |
| `TicketTransferService` | Transfer of tickets between teams & Service Centers | `TicketRepository`, `AuditLogRepository` |
| `TotpService` | RFC 6238 TOTP multi-factor authentication, local SVG QR code generation & emergency recovery codes | `UserRepository`, `AuditLoggerService`, `AssetLabelService` |
| `UserDeputyService` | Management of personal and time-limited deputy rules for approvals and authorizations (F-039) | `UserDeputyRepository`, `UserRepository`, `AuditLoggerService` |
| `UserService` | User management, self-lockout protection, resetting failed login attempts (`resetFailedLoginAttempts`) & profile maintenance | `UserRepository`, `User`, `ResetFailedLoginAttemptsDto` |
| `UserQuickLinkService` | Management of user-defined topbar quick links (pins), URL safety validation, ordering, and audit logging (F-040) | `UserQuickLinkRepository`, `AuditLoggerService`, `UserQuickLink` |
| `UserUiPreferenceService` | Management, whitelist validation, required-column protection, and reset of per-user UI table preferences (10 configurable ticket metadata columns beneath the full-width subject row, `TablePreferencesDto`, F-076) | `UserRepository`, `TablePreferencesDto` |
| `WebhookQueueService` | SSRF-protected asynchronous delivery of webhook events | `WebhookRepository`, `WebhookQueueItem` |
| `SbomImportService` | Zero-dependency CycloneDX/SPDX SBOM parser (including gzip-bomb protection & chunked multi-DBMS pruning), fail-closed fleet CI resolution (`resolveTargetCiForFleetIngest`, `404`/`409`), optional audited OS/kernel/architecture sync with SACM drift check, per-document deletion (`deleteSbomDocument`), manual component maintenance with 1-CI recorrelation, CMDB security classification & SHA-256 audit logging (F-081 / F-086 / F-088 / F-090 / F-108) | `CmdbRepository`, `CiSoftwareComponentRepository`, `VulnerabilityCorrelationService`, `VulnerabilityService`, `CiDriftDetectionService`, `AuditLoggerService` |
| `VulnerabilityAccessService` | Hybrid access & confidentiality isolation for vulnerability findings (Service Centers, CI ownership/IRM position, Auditor read-only, F-081) | `ServiceCenterRepository`, `CmdbRepository` |
| `VulnerabilityRiskScoringService` | Context-based risk scoring combining CVSS v3/v4, CISA KEV auto-escalation, FIRST EPSS, CI criticality, network exposure & CISO override (F-081) | `VulnerabilityAdvisory`, `ConfigurationItem` |
| `VulnerabilityService` | Core lifecycle for advisories & findings (`VUL#`), risk overrides, assignments, comments & atomic audit logging (F-081) | `VulnerabilityFindingRepository`, `VulnerabilityAdvisoryRepository`, `VulnerabilitySlaPolicyRepository`, `AuditLoggerService` |
| `VulnerabilityExceptionService` | Formal time-limited risk acceptances & compensating exceptions with 4-eyes dual control (self-approval block, atomic `pending` update, SLA pause, F-081) | `VulnerabilityExceptionRepository`, `VulnerabilityFindingRepository`, `AuditLoggerService` |
| `VulnerabilitySlaService` | Management of remediation SLA policies, cyclical warning/breach evaluation, 14-day exception expiry reminders & auto-reopening (F-081) | `VulnerabilitySlaPolicyRepository`, `VulnerabilityFindingRepository`, `VulnerabilityExceptionRepository`, `WebhookQueueService` |
| `VulnerabilityCorrelationService` | Multi-stage advisory correlation, batch correlation (`correlateAdvisories` with single inventory index build, cached PURL metadata & inverted word index `comp_by_title_word`) & batch-optimized inventory reconciliation (word-boundary/stopword CMDB matching, SBOM CPE 2.3/PURL with Linux distro-release matching, `upstream` source-package resolution, dpkg/rpm/apk version comparison & backport-aware `low` downgrade for upstream-only advisories, SAM, watchlists) with ping-pong-safe reopening, obsolete pending-match cleanup, F-085 conflict flagging & consolidated notification (F-082, F-086, F-108) | `VulnerabilityAdvisoryRepository`, `VulnerabilityFeedRepository`, `CiSoftwareComponentRepository`, `CmdbRepository`, `VulnerabilityCorrelationRunRepository`, `VulnerabilityExclusionRuleRepository`, `PurlHelper`, `PackageVersionComparator`, `AuditLoggerService`, `NotificationPreferenceService` |
| `VulnerabilityFeedSyncService` | Orchestration of public feed sync runs (including uncapped `DISTINCT` OSV PURL batching with delta skip, single-flight file locking, transaction batching, shutdown safety net, web/worker time budgets & single-CI OSV sync `syncOsvForCi`), anti-credential-rebinding & air-gap offline bundle imports (JSON/XML/CSV/ZIP, F-082, F-108) | `VulnerabilityFeedRepository`, `VulnerabilityFeedAdapterFactory`, `VulnerabilityCorrelationService`, `CiSoftwareComponentRepository` |
| `VulnerabilityTriageService` | Advisory triage workflow (`affected` → findings, `not_affected` with mandatory BSI/NIS2 rationale), grouped & flat bulk triage with fail-safe protection and consolidated audit logging, and watchlist management (F-082, F-085) | `VulnerabilityAdvisoryRepository`, `VulnerabilityFeedRepository`, `VulnerabilityService`, `VulnerabilityExclusionService`, `AuditLoggerService` |
| `VulnerabilityExclusionService` | Management, fail-closed expiration (`review_due_at`), 14-day review reminders, 1-click renewal, and automated/retroactive fail-safe evaluation of periodically reviewed product/vendor exclusion rules (including CISA KEV when 0 inventory matches & 100% multi-product coverage, F-085) | `VulnerabilityExclusionRuleRepository`, `VulnerabilityAdvisoryRepository`, `VulnerabilityFeedRepository`, `AuditLoggerService`, `ClockInterface` |
| `VulnerabilityNotificationService` | Hybrid vulnerability notification dispatcher (F-087): renders all 7 editable DE/EN system email templates (`SystemEmailTemplate` + `EmailTemplateService`) in recipient locale, honors `NotificationPreferenceService`, isolates confidential Service Centers, excludes requesters from dual-control approver notifications, and queues immediate (4AP/manual critical) or consolidated digest emails (scanner, SLA, expiry, recorrelation) idempotently in `mail_queue` | `PDO`, `ClockInterface`, `EmailTemplateService`, `NotificationPreferenceService`, `ServiceCenterRepository` |
| `VulnerabilityMitigationTemplateService` | Audited CRUD management of reusable compensating-control, justification, and default-duration templates for dual-control vulnerability exceptions (F-088) | `PDO`, `VulnerabilityMitigationTemplateRepository`, `AuditLoggerService`, `ClockInterface` |
| `VulnerabilityVexExportService` | Privacy-sanitized, SHA-256-audited VEX exporter for **OpenVEX v0.2.0 JSON** and **CSAF 2.0 VEX JSON** (F-089), strictly omitting internal CMDB hostnames, IP addresses, and user names, automatically mapping `fixed` when all tracked findings are resolved, and supporting rationale anonymization | `VulnerabilityAdvisoryRepository`, `AuditLoggerService`, `ClockInterface` |
| `Vulnerability\VulnerabilityProductNormalizer` | Cross-feed vendor/product normalization (`vendor_norm`/`product_norm`), OSV ecosystem fallback, and heuristic title extraction for CERT-Bund RSS feeds (F-085) | – (static domain helper) |
| `VulnerabilityAssetMatcherService` | 5-stage deterministic host-to-CMDB correlation, persistent mapping, Shadow IT queue & module-aware 1-click linking/CI creation guarded by `SystemModule::CMDB` (F-083 / F-090) | `CmdbRepository`, `VulnerabilityScannerRepository`, `VulnerabilityFindingRepository`, `ModuleManagementService`, `AuditLoggerService` |
| `VulnerabilityScannerIngestService` | Push/pull/upload ingestion for external scanners, dry-run preview, multi-scanner deduplication, full-scan auto-close & regression reopening (F-083) | `VulnerabilityScannerRepository`, `ScannerAdapterFactory`, `VulnerabilityAssetMatcherService`, `VulnerabilityService` |
| `VulnerabilityItsmBridgeService` | Module-aware 1-click creation of Changes (delegated to `ChangeManagementService`), Incidents & Problems, patch campaigns (`VCMP#`), module-guarded closed-loop Change completion hook & auto-escalation (F-084 / F-090) | `VulnerabilityCampaignRepository`, `VulnerabilityFindingRepository`, `ChangeManagementService`, `ModuleManagementService` |
| `VulnerabilityReportingService` | Tenant-isolated security KPIs, aging buckets, MTTR, top CVEs/assets & formula-injection-safe CSV compliance export (F-084) | `VulnerabilityFindingRepository`, `VulnerabilityAdvisoryRepository`, `VulnerabilityExceptionRepository`, `VulnerabilityScannerRepository` |
| `VulnerabilityPdfReportService` | Zero-dependency ISO-32000-1 PDF compliance reports (BSI/ISO 27001/NIS2) with SHA-256 audit log evidence (F-084) | `VulnerabilityReportingService`, `VulnerabilityAdvisoryRepository`, `VulnerabilityExceptionRepository`, `AuditLoggerService` |
| `VulnerabilityAiAssistantService` | Optional human-in-the-loop AI drafts (`vulnerability_advisory_summary`, `vulnerability_triage_draft`), Ollama-only enforcement for confidential centers & prompt sanitization (F-084) | `VulnerabilityAdvisoryRepository`, `VulnerabilityFeedRepository`, `LlmConfigurationRepository`, `ServiceCenterRepository` |
| `Vulnerability\VulnerabilityHttpClient`, `VulnerabilityFeedAdapterInterface`, `VulnerabilityFeedAdapterFactory`, `CsafFeedAdapter`, `CertBundRssFeedAdapter`, `CisaKevFeedAdapter`, `NvdCveFeedAdapter`, `FirstEpssFeedAdapter`, `OsvFeedAdapter`, `PurlHelper`, `PackageVersionComparator` | SSRF/XXE/proxy-hardened feed adapter framework including `curl_multi` batch client (`requestBatch` with per-host DNS caching, IP pinning, response size cap, monotonic deadline & circuit breaker) for CERT-Bund/BSI WID (CSAF 2.0 & RSS), generic CSAF providers, CISA KEV, NVD 2.0, FIRST EPSS & OSV.dev (including source-package deduplication, 500-query batch chunks, waved `GET /v1/vulns/{id}` full hydration with delta skip & time budget, PURL parsing & spec-compliant dpkg/rpm/apk version comparison, F-082, F-108) | `UrlSafetyValidator`, `NormalizedAdvisoryDto`, `ParsedPurlDto` |
| `Vulnerability\ScannerAdapterInterface`, `ScannerAdapterFactory`, `GenericJsonScannerAdapter`, `SarifScannerAdapter`, `ConfigurableCsvScannerAdapter`, `OpenVasScannerAdapter`, `TenableScannerAdapter`, `DefenderTvmScannerAdapter`, `QualysVmdrScannerAdapter`, `WazuhScannerAdapter` | Unified scanner adapter framework (push/pull/upload, XXE-safe XML, CSV parser) for Generic JSON, SARIF 2.1.0, CSV, OpenVAS/Greenbone, Tenable/Nessus, Defender TVM, Qualys VMDR & Wazuh (F-083) | `VulnerabilityHttpClient`, `CsvParser`, `NormalizedScanBatchDto` |

---

## 11. Operations, Deployment & Monitoring

### 11.1 Container Architecture
Official deployment uses Docker and Docker Compose:
* **Service `app`:** Web server and PHP runtime for user and API requests.
* **Service `worker`:** Dedicated container for periodic background jobs (`/usr/local/bin/serviceanker-entrypoint.sh` / CLI dispatcher `bin/worker.php`).
* **Service `db`:** MySQL 8.4 LTS database (`serviceanker_db`) with persistent volume (`db_data`).
* **Service `mailpit`:** Local test mail server with web UI (in development environments).

### 11.2 Zero-Touch Deployment & Native Bare-Metal/IIS Operations (F-020, F-059, F-091)
ServiceAnker provides fully bilingual (German & English) deployment scripts for all operating systems as well as container-free operations on Linux and Windows Server. Language is selected interactively right at startup (defaulting to existing `.env` or OS/UI locale) or declaratively via `--locale=de|en` / `--lang=de|en` (PowerShell also supports `-Locale`/`-Lang`) or `APP_LOCALE`, and automatically propagates to `.env`, seeding (`cli/seed.php --locale=...`), and `cli/setup_baremetal.php`:
* **Linux / macOS / WSL 2:** `./deploy.sh` (container stack, optional `--locale=en` / `--lang=en`) or `./deploy.sh --bare-metal` (Apache 2.4 / Nginx + Systemd)
* **Windows (PowerShell):** `.\deploy.ps1` (UTF-8 with BOM for Windows PowerShell 5.1 & PowerShell 7+; optional `--locale=en` / `-Lang en`; choose between `[1] Docker Compose` and `[2] Native Windows Server Installation with IIS 10+ & PHP-FastCGI`; writes `.env` as UTF-8 without BOM with LF line endings) or direct launch via `.\deploy.ps1 --iis`
* **Windows (Explorer):** Double-click `deploy.bat` (pure ASCII with bilingual error output)
* **IIS 10+ & PHP-FastCGI Artifacts:** `public/web.config` provides URL rewriting to `index.php`, dotfile protection, request filtering (`removeServerHeader="true"`, 25 MB limit, HTTP method restrictions, protection of sensitive file extensions and segments), and all security headers. `BareMetalSetupService` additionally generates locale-aware (`de`/`en`) `serviceanker-iis-setup.ps1` (AppPool, FastCGI pool, `icacls` NTFS hardening), `serviceanker-windows-worker-tasks.ps1` (`Register-ScheduledTask` for `bin/worker.php run-all` and `gdpr:cleanup`) — both written with UTF-8 BOM for Windows PowerShell 5.1 compatibility — and `serviceanker-php-iis.ini`.

### 11.3 System Health Monitoring
Under `/admin/settings` (*"System Diagnostics & Lifecycle"* tab / `?tab=system`) and via `SystemHealthService`, the system provides real-time operational metrics:
* Database connection health and latency.
* Queue backlogs (`mail_queue`, `webhook_queue`, `provisioning_queue`).
* Filesystem permission diagnostics across all 12 runtime `storage/` directories (`storage/`, `appearance`, `attachments`, `cache/rate_limits`, `exports`, `imports`, `install`, `locks`, `logs`, `procurement_attachments`, `ssl`, `uploads`) including side-effect-free on-demand checks, plus read-only hardening verification for application code and configuration (`.`, `public/`, `public/index.php`, `.htaccess`/`web.config`, `app/`, `views/`, `cli/`, `bin/`, `database/`, `lang/`, `.env`; F-098) with actionable Docker, Linux bare-metal, and Windows/IIS remediation commands.
* Pending database migrations.

---

## 12. Developer Guide, Test Suite & Documentation-as-Code

### 12.1 Running the Test Suite
ServiceAnker ships with an autonomous, ultra-fast test suite with zero external framework dependencies. All tests reside under `tests/Unit/`.

Running an individual test class:
```bash
php -r "require 'tests/Unit/StateMachineTest.php'; (new \Tests\Unit\StateMachineTest())->runAll();"
```

Running the entire test suite:
```bash
php bin/test.php
```

### 12.2 Documentation-as-Code: Mandatory Synchronization Policy
Technical documentation is an integral part of the source code (**Documentation-as-Code**).

> **Mandatory Rule for Developers and AI Assistants:**  
> On every code change affecting controllers, services, repositories, models, migrations, seeders, CLI scripts, or environment variables, this documentation (`docs/TECHNICAL_DOCUMENTATION.md` and `docs/en/TECHNICAL_DOCUMENTATION.md`) as well as `CHANGELOG.md` (under `## [Unreleased]`) **must** be updated in the same commit or turn!

#### Automated Verification of Documentation, GUI & Security Integrity
The script `bin/verify_docs.php` automatically validates across **15 criteria** that all classes, CLI workers, migrations, configuration parameters, manuals, features, RBAC permissions, project structure (`docs/FolderTree.md`), GUI & view guidelines (`docs/gui_guidelines.md`), core security & hardening invariants (CLI SAPI guards, Fail-Closed session, TLS verification, strict CSP), i18n language packs (`lang/{locale}/`), the **central SemVer project version (`VERSION` ↔ `CHANGELOG.md`) together with the unified 4-line header schema across all managed DE/EN documents (`App\Core\AppVersion`, `App\Core\DocumentationHeaderValidator`)**, and **all DE/EN MkDocs links, TOC anchors, and `mkdocs*.yml` navigation targets (`website/prepare_docs.py --check`, side-effect-free in a temporary directory)** remain synchronized and compliant:
```bash
php bin/verify_docs.php
```
The central project version (`VERSION`) serves as the single source of truth for both the running application (`App\Core\AppVersion`, surfaced in the authenticated app footer and in `/admin/settings` via `SystemHealthService`, while the unauthenticated login/guest footer intentionally omits version banners for hardening) and all managed documentation files. On releases, all managed DE/EN document headers and `docs/FolderTree.md` can be synchronized atomically:
```bash
php bin/sync_doc_version.php              # Synchronizes all managed documents with VERSION
php bin/sync_doc_version.php --check      # Verifies version alignment without modifying files
php bin/sync_doc_version.php --set=X.Y.Z  # Updates VERSION and synchronizes all documents
php bin/generate_folder_tree.php          # Regenerates docs/FolderTree.md (.gitignore-aware via git ls-files + fallback)
php bin/generate_folder_tree.php --check  # Verifies up-to-date status with line diff (exit 0 or 1)
python3 website/prepare_docs.py --check   # Verifies all DE/EN MkDocs links, TOC anchors & nav targets side-effect-free
```
This check is anchored in the Git pre-commit hook (`.githooks/pre-commit`, installed via `bash bin/install-hooks.sh` — also directly covering all `pages.yml` paths such as `website/`, `mkdocs*.yml`, `README*.md`, `CHANGELOG.md`, and `LICENSE`) and in the CI/CD pipeline (`.github/workflows/documentation-check.yml`, including a dedicated parallel `verify-mkdocs-site` job executing `mkdocs build --strict` for DE and EN). Inside a Git repository, `FolderTreeGenerator` uses `git ls-files --cached --others --exclude-standard` (with a hardened filesystem fallback when Git is unavailable) so locally present `.gitignore` artifacts (such as `.help_local`, `.env.*`, `site/`, or runtime files under `storage/`) never drift from the CI checkout; on mismatches, `--check` and `bin/verify_docs.php` print the exact differing lines. Commits or pull requests containing undocumented components, broken MkDocs anchors, or an outdated `FolderTree.md` are automatically rejected or refreshed by the hook.

#### Availability in the UI & Module Manuals (F-037, F-060)
This complete technical documentation along with all specifications, role guides, and the **32 detailed module manuals** from `/docs` are available inside the central Documentation Center (`DocumentationController`):
* **Entry Router (`/documentation`):** Redirects administrators and auditors to `/documentation/admin`, and all other roles to `/documentation/user`.
* **Dual-Track Module Manuals (`docs/modules/user/00..15` & `docs/modules/admin/00..15`, mirrored in `docs/en/`, F-060):** For the application base (`00_base.md`) and each of the 15 system modules (`App\Enums\SystemModule`, methods `manualBasename()`, `userManualDocPath()`, `adminManualDocPath()`), both a dedicated **User Manual** and an **Administrator Manual** follow a uniform 5-chapter template.
* **Administrative Documentation Explorer (`/documentation/admin`):** Full view featuring all 16 user and 16 admin module manuals, 1-click toggle between the user and admin manual of the same module (`counterpartDoc`), unified collapsible navigation sidebar (`views/partials/doc_explorer_sidebar.php`), collapsible category groups (with count badges, smart default expansion, and `localStorage` persistence), multi-line cleaned document titles (stripping redundant category/module-number prefixes and displaying compact feature ID badges), multi-word live search with auto-expand, print view, direct manual buttons on each module tile in `/admin/settings/platform?tab=modules`, and focused manual visibility toggles under `/admin/settings/platform?tab=documentation` (F-099).
* **User Documentation Explorer (`/documentation/user`):** Role- and module-status-filtered catalog for requesters and agents (disabled system modules are dynamically hidden via `is_module_enabled()`).
* **Sidebar Footer Entry:** Direct access via the *"ServiceAnker Documentation"* link (or responsive SVG icon when collapsed) at the bottom of the left navigation bar.
* **Knowledge Base:** Central *"Documentation Center & Manuals"* tile in `/kb`.
