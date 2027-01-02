# Module Manual (Administration): 00. Application Base & Core Functions

> **Version:** 1.8.0  
> **Target Audience:** System Administrators (`admin`), Security Officers, Auditors (`revisor`)  
> **Scope:** Administration of the Application Base & Core Functions (System Core, always active)  
> **Related Documents:** [User Manual: Application Base](../user/00_base.md) · [Administrator Manual](../../ADMIN_MANUAL.md) · [Complete Technical Documentation](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architecture, Module Switches & Dependencies

The **Application Base** encompasses central system administration, the Role-Based Access Control system (RBAC including dynamic Dual Control / 4-Eyes Principle), module controls (`SystemModule`), user and Service Center management, authentication backends (local DB, LDAP/LDAPS, OIDC SSO, TOTP MFA), SSL/TLS management, maintenance mode, external live database migration, GDPR cleanup, outbound/inbound webhooks, and the configurable import/export module.

| Administration Area | URL Path | Responsible Admin / Core Controller | Core Services |
| :--- | :--- | :--- | :--- |
| **Platform & Interface** (Modules, Colors & Branding, Language, Home, Manual Visibility) | `/admin/settings/platform` | `SystemSettingsController` | `ModuleManagementService`, `BrandingService`, `ColorSchemeService`, `LocaleService`, `DocumentationVisibilityService` |
| **System & Infrastructure** (Diagnostics, Update Check, Maintenance Mode, SSL/TLS, Database, System Logs) | `/admin/settings/system` (`?tab=system\|maintenance\|ssl\|database\|logs`) | `SystemSettingsController`, `SystemLogController`, `SystemLogApiController`, `SystemUpdateApiController`, `DatabaseMigrationApiController`, `MaintenanceModeApiController` | `SystemHealthService`, `SystemUpdateCheckService`, `SystemLogService`, `MaintenanceModeService`, `SslCertificateService`, `DatabaseMigrationService`, `DatabaseGrantGeneratorService`, `BareMetalSetupService` |
| **Access & Organization Overview** (Impact Chain, Diagnostics, User Inspector, Impact Analysis) | `/admin/access-overview` | `AccessGovernanceController` | `AccessGovernanceService`, `ServiceCenterScopeService` |
| **User Management** | `/admin/users` | `UserController` | `UserService`, `TotpService`, `PasswordResetService`, `UserDeputyService`, `NotificationPreferenceService` |
| **Roles, RBAC & Dual Control (4-Eyes Principle)** | `/admin/roles`, `/admin/roles/dual-control` | `RoleController` | `RoleService`, `NavigationService` |
| **Custom Groups** | `/admin/groups` | `CustomGroupController` | `CustomGroupService`, `AccessGovernanceService` |
| **Service Centers (Tenants / ESM)** | `/admin/service-centers` | `ServiceCenterController` | `ServiceCenterService`, `ServiceCenterScopeService` |
| **Central Category Management** | `/admin/categories` | `CategoryController`, `CategoryApiController` | `CategoryService` |
| **LDAP / Active Directory Integration** | `/admin/ldap` | `LdapController`, `LdapApiController` | `LdapService` |
| **OIDC Single Sign-On & MFA Policy** | `/admin/oidc` | `OidcSecurityController` | `OidcAuthService`, `TotpService` |
| **Webhooks & Event Automation** | `/admin/webhooks` | `WebhookController`, `MonitoringAlertApiController` | `WebhookQueueService`, `MonitoringIngestService` |
| **GDPR Retention & Pseudonymization** | `/admin/gdpr` | `GdprController` | `GdprService` |
| **Data Management (Import, Export, Data Packages & Target-Object Permissions)** | `/data`, `/data/packages`, `/data/permissions`, `/api/data/*` | `DataManagementController`, `DataManagementApiController` | `ImportService`, `ExportService`, `DataPackageService`, `DataAccessPolicyService`, `DataSampleGeneratorService` |
| **Audit Log & Documentation Center** | `/audit`, `/documentation/admin` | `AuditLogController`, `DocumentationController` | `MarkdownHelper` |

### Important `.env` Parameters of the Application Base
* `APP_ENV`, `APP_DEBUG`, `APP_URL`, `APP_TIMEZONE` – Runtime environment and base URL.
* `DB_DRIVER` (`mysql`, `pgsql`, `sqlsrv`), `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` – Primary database connection.
* `DB_MIGRATE_USERNAME` / `DB_REVISOR_USERNAME` – Optional 3-user privilege separation.
* `APP_KEY` / `ENCRYPTION_KEY` – AES-256-GCM key used to encrypt passwords, tokens, and secrets in the database.

---

## 2. Admin GUI & Module Configuration

### 2.1 Platform & Interface (`/admin/settings/platform`) and System & Infrastructure (`/admin/settings/system`)
Global system settings are divided into two focused areas under **System & Operations** (legacy `/admin/settings?tab=...` URLs redirect transparently):

**Platform & Interface (`/admin/settings/platform`):**
1. **“Modules & Features” Tab:** Enable or disable all 15 functional modules (`App\Enums\SystemModule`) under **Technical Dual Control** (request with at least 10 characters justification + approval by a second Administrator without self-approval; `.env` overrides such as `MODULE_IRM_ENABLED=true` lock the toggle).
2. **“Appearance & Colors” Tab:** Organized into **Brand Identity & White-Labeling** (scheme-independent portal title, login tagline, light/dark logos, favicon including collapsed sidebar icon, and wordmark mode with permanently active *"Powered by ServiceAnker"* footer attribution; disabled in public demo mode to prevent defacing) and the **Global Color Scheme & Corporate Design Studio** featuring 6 curated WCAG 2.1 AA enterprise palettes or independent Light & Dark customization (7 core colors + 20 optional fine-tuning tokens incl. topbar, 3 dark base moods, interactive mini-UI & live page preview, 5-point WCAG verification, and JSON export/import).
3. **“Language & Region” Tab:** Central configuration of the instance default language, language packs enabled for users (with translation coverage indicator), and automatic browser language detection (`Accept-Language`) via `POST /admin/settings/localization` (`LocaleService`).
4. **“Home & Widgets” Tab:** Enabling and disabling dashboard widgets (including `navigation_tiles` for quick-access tiles).
5. **“Manual Visibility” Tab:** Granular show/hide controls for all 25 user-facing documents (including the `CHANGELOG.md` release history, automatically controlling the clickable version number in the app footer) with a direct link to the full-screen Documentation Center (`/documentation/admin`).

**System & Infrastructure (`/admin/settings/system`):**
1. **“System Health & Components” Tab:** Real-time monitoring of the installed ServiceAnker version (read centrally from `VERSION`), integrated **Versions & update check** (automatic Docker container vs. Bare-Metal detection, immediate offline container drift check against pinned `@sha256` images in `Dockerfile`/`docker-compose.yml` with copyable `docker compose` commands, and an explicit one-click online check against GitHub Releases, `php.net`, and Docker Hub with multi-arch digest verification and `OUTBOUND_HTTP_PROXY` support without automatic phone-home), PHP support status, filesystem write permissions across all 12 runtime `storage/` directories as well as read-only code and configuration protection (`.`, `public/`, `app/`, `views/`, `cli/`, `bin/`, `database/`, `lang/`, `.env` with hardening steps), database migration status, OPcache hit rate, and worker heartbeats.
2. **“Maintenance Mode & Drain” Tab:** Runs a pre-flight blocker check (open transactions, active ticket locks, running workers), supports optionally setting and updating an expected completion time (manually or via quick presets), and switches the system to `HTTP 503` for non-Administrators.
3. **“SSL/TLS & HTTPS” Tab:** Certificate inspector, upload of custom certificate chains, and HSTS management (`SslCertificateService`).
4. **“Database & Migration” Tab:** Guided live migration wizard for zero-downtime chunked ETL transfer between MySQL/MariaDB, PostgreSQL 14+, and MS SQL Server 2017+, plus an environment-aware SQL grant & `.env` generator (`docker_local`, `docker_external`, `linux_bare_metal`, `windows_iis`) with step-by-step commands and live privilege verification.

*(When the IRM module is disabled, maintaining organizational positions is available directly under **Users & Access → Organizational Positions** at `/admin/settings/positions`.)*

### 2.2 Roles, Permissions & Dynamic Dual Control (4-Eyes Principle) (`/admin/roles`)
* Under `/admin/roles`, you manage system roles and user-defined roles. Custom roles can be updated via **Edit** to change their name, description, and base role (including live notices for affected users and existing Service Center assignments; switching into or out of the privileged *Administrator* and *Auditor* base roles is blocked while users are assigned to protect Dual Control and read-only enforcement).
* Under `/admin/roles/dual-control` (also accessible directly from each role's permission matrix at `/admin/roles/{id}/permissions`), you configure for each permission whether assigning it to a role is subject to **Dual Control (4-Eyes Principle)**. In addition to `audit.view_ip`, security-critical administration, authentication, and integration permissions (`user.manage`, `role.manage`, `system.settings`, `auth_security.manage`, `ldap.manage`, `scim.manage`, `admin.database.manage`, `mail_account.manage`, `webhook.manage`, `cmdb.external.manage`, `system.modules.manage`) are pre-configured with Dual Control by default; removing a Dual Control requirement itself requires secondary review by a second Administrator. Roles that contain at least one Dual Control–protected permission are automatically classified as **privileged roles**—as a result, assigning a user to that role also requires confirmation by a second Administrator.

### 2.3 Authentication: LDAP (`/admin/ldap`) & OIDC/MFA (`/admin/oidc`)
* **LDAP/LDAPS:** Configuration of host, port (389/636), Bind DN, Base DN, search filter, and group-to-role / Service Center mapping (including Service Center function *Agent* / *Team Lead*), plus a live connection test.
* **OIDC Single Sign-On:** Configuration of the discovery URL (`.well-known/openid-configuration`), Client ID, Client Secret, scopes, and JIT provisioning rules.

### 2.4 Access & Organization Overview (`/admin/access-overview`) & Custom Groups (`/admin/groups`)
* **Access Overview (`AccessGovernanceController`):** Read-only analysis interface (also usable by Auditors) under **Users & Access → Access Overview** featuring automated plausibility and conflict diagnostics (including *Capability × Mandate* for Service Center team leads, vacant referenced positions, empty groups, four-eyes-blocked LDAP mappings, and ineffective deputies), an effective 360° User Inspector, and entity-level impact analysis for roles, groups, Service Centers, and organizational positions — strictly enforcing confidential Service Center isolation.
* **Custom Groups (`CustomGroupController`):** Dedicated administration under **Users & Access → Groups** with active status toggle, dual-list member picker, cross-domain usage overview (Service Centers, workflow templates, IRM connector targets, active ticket collaborations), and direct impact jump links (`/admin/service-centers?tab=groups` redirects transparently).

---

## 3. RBAC Permission Matrix (Core Permissions)

| Permission Slug | Description | Default Roles | Dual Control Recommendation |
| :--- | :--- | :--- | :--- |
| `system.settings` | Full access to system settings, modules, SSL, maintenance & DB | `admin` | **Yes (Critical, Dual Control default)** |
| `user.manage` | Create, edit, and deactivate user accounts & assign roles | `admin` | **Yes (Critical, Dual Control default)** |
| `role.manage` | Manage roles, permission matrices, and Dual Control configuration | `admin` | **Yes (Critical, Dual Control default)** |
| `system.modules.manage` | Manage modules and functional areas under Dual Control | `admin` | **Yes (Dual Control default)** |
| `auth_security.manage` / `ldap.manage` / `scim.manage` | Control OIDC/MFA policies, LDAP/LDAPS integration, and SCIM provisioning | `admin` | **Yes (Dual Control default)** |
| `admin.database.manage` | Connect external databases & control chunk-based live migration | `admin` | **Yes (Dual Control default)** |
| `mail_account.manage` / `webhook.manage` | Configure email accounts, outbound webhooks & monitoring tokens | `admin` | **Yes (Dual Control default)** |
| `service_center.manage` | Maintain Service Centers (tenants) and Agent assignments | `admin` | Optional |
| `category.manage` | Manage global and Service Center–specific categories | `admin`, `teamlead` | No |
| `audit.view` / `audit.view_ip` | View & export tamper-evident Audit Log (including IP addresses) | `admin`, `revisor` | **Yes (`audit.view_ip` fixed)** |
| `data.import` / `data.export` | Run guided data import (dry run) and data export | `admin`, `teamlead`, `asset_manager` | Optional |
| `gdpr.execute` | Execute GDPR pseudonymization run for legacy data | `admin` | **Yes** |

---

## 4. CLI Workers, Cron Jobs & Automation

| CLI Script | Recommended Interval | Task & Functionality |
| :--- | :--- | :--- |
| `bin/worker.php` | Daemon / 1 min | Central orchestration worker (`run-all` / `daemon`) for Linux systemd & Windows Task Scheduler. |
| `cli/migrate.php` | On deployment | Runs pending SQL migrations (`mysql`, `pgsql`, `sqlsrv`) transactionally. |
| `cli/seed.php` | On initial installation | Seeds core roles/permissions (`--core-only`) or complete demo data (`--with-test-data`). |
| `cli/setup_baremetal.php` | On initial installation | Interactive on-premises setup wizard including generation of Apache/Nginx/IIS/systemd configurations. |
| `cli/ldap_sync.php` | Hourly / Daily | Synchronizes users and groups from Active Directory / OpenLDAP. |
| `cli/cron_webhook_queue.php` | Every minute | Delivers asynchronous outbound webhooks with HMAC-SHA256 signatures and exponential backoff. |
| `cli/cron_gdpr_cleanup.php` | Daily (nightly) | Pseudonymizes personal data of expired legacy records while preserving statistical KPIs. |
| `cli/generate_db_grants.php` | During DB hardening | Generates the SQL privilege script, `.env` snippet, and environment-specific steps for 3-user database separation (`--env`, `--env-snippet`, `--instructions`). |

---

## 5. Operations, Audit Logging & Troubleshooting

* **Audit Trail Hardening (`audit_logs`):** All write operations in the Application Base atomically generate an `audit_logs` entry within the same PDO transaction. When DB privilege separation is active, the runtime database user has strictly `INSERT` and `SELECT` privileges on `audit_logs` (no `UPDATE`/`DELETE`).
* **Troubleshooting – Administrator locked out / Account locked / MFA lost:**  
  ServiceAnker protects the last active Administrator account against deactivation (*Admin Lockout Prevention*). After failed login attempts or a temporary brute-force lockout, an Administrator can navigate to `/admin/users` (or `/admin/users/{id}/edit`) and click **“Reset Failed Logins”** (`POST /admin/users/{id}/reset-failed-logins`) to reset the failed login counter to `0` and lift the lock immediately. If a second factor is lost, a second Administrator can reset the affected account's MFA secret under `/admin/users`.
* **Troubleshooting – Worker status shows “Delayed” in `/admin/settings`:**  
  Check whether the `serviceanker_worker` container or, on bare metal, the systemd service (`serviceanker-worker.service`) or Windows Task Scheduler job (`serviceanker-windows-worker-tasks.ps1`) is actively running.
