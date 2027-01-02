# ServiceAnker – Administrator Manual

> **Version:** 1.7.0  
> **Target Audience:** System Administrators, IT Operations Managers, Security Officers & ESM Functional Administrators  
> **Scope:** Administration, configuration, security, and operations of ServiceAnker  
> **Related Documents:** [User Manual](USER_MANUAL.md) · [Permissions & Roles Reference](PERMISSIONS.md) · [Security & Hardening Guide](hardening.md) · [Complete Technical Documentation](TECHNICAL_DOCUMENTATION.md)

---

## Module Manuals for Administration & Operations (`docs/en/modules/admin/`)

In addition to this comprehensive administrative reference, standalone, in-depth **Administrator Module Manuals** are available for the **Application Core** and for **each of the 16 system modules** (`App\Enums\SystemModule`) — including a 1-click toggle to the corresponding User Manual at `/documentation/admin` and direct links in `/admin/settings/platform?tab=modules`:

| No. | Module / Area | SystemModule Key | Administrative Focus (Configuration, RBAC & Workers) | Admin Manual |
| :--- | :--- | :--- | :--- | :--- |
| **00** | **Application Core & Base Functions** | *(System Core)* | System settings, Module Dual Control, RBAC/Dual Control, LDAP, OIDC/MFA, SSL, Maintenance, Live DB Migration, GDPR, Webhooks | [`docs/en/modules/admin/00_base.md`](modules/admin/00_base.md) |
| **01** | **Incident & Request Management** | `ticketing` | Dynamic templates & DAG workflows, SLA matrix, routing rules, state machine, MS Graph / IMAP mail monitor | [`docs/en/modules/admin/01_ticketing.md`](modules/admin/01_ticketing.md) |
| **02** | **Enterprise Change Management** | `change_management` | Deployment types (`/admin/deployment-types`), change templates, CAB rules, Status Page & SACM integration | [`docs/en/modules/admin/02_change_management.md`](modules/admin/02_change_management.md) |
| **03** | **CMDB, Inventory Management & SACM** | `cmdb` | Dynamic CI type templates, discovery API keys, SACM compliance cron job, bidirectional i-doit connector | [`docs/en/modules/admin/03_cmdb.md`](modules/admin/03_cmdb.md) |
| **04** | **Identity & Rights Management (IRM)** | `irm` | Org chart & position target blueprints, entitlement catalog, LDAP auto-provisioning, reconciliation, campaigns | [`docs/en/modules/admin/04_irm.md`](modules/admin/04_irm.md) |
| **05** | **Knowledge Base** | `knowledge_base` | Category scopes (`kb`/`both`), Service Center mapping, Ticket Deflection optimization, KEDB governance | [`docs/en/modules/admin/05_knowledge_base.md`](modules/admin/05_knowledge_base.md) |
| **06** | **Reports, KPIs & CSAT** | `reporting_csat` | CSAT configuration (sample rate, cooldown, token validity), response tags (`/admin/csat`), GDPR statistics retention | [`docs/en/modules/admin/06_reporting_csat.md`](modules/admin/06_reporting_csat.md) |
| **07** | **System Status & Service Monitoring** | `status_page` | Monitored services (`/admin/services`), maintenance windows, portal broadcast banners, monitoring alert API | [`docs/en/modules/admin/07_status_page.md`](modules/admin/07_status_page.md) |
| **08** | **Artificial Intelligence & LLM Assistance** | `ai_assistant` | Ollama/OpenAI providers (`/admin/llm`), 6 task profiles (`AiTask`), system prompts, enforcement of the 6 AI guardrails | [`docs/en/modules/admin/08_ai_assistant.md`](modules/admin/08_ai_assistant.md) |
| **09** | **Problem Management & Root Cause Analysis** | `problem_management` | Problem governance, transactional workaround broadcasting, KEDB & RFC integration, Incident auto-close | [`docs/en/modules/admin/09_problem_management.md`](modules/admin/09_problem_management.md) |
| **10** | **Major Incident Management & War Room** | `major_incidents` | Crisis webhooks, War Room permissions, Status Page integration, Post-Incident Review governance | [`docs/en/modules/admin/10_major_incidents.md`](modules/admin/10_major_incidents.md) |
| **11** | **Canned Responses & Action Macros** | `canned_responses_macros` | Managing `/`-shortcuts & placeholders (`/admin/canned-responses`) and 1-Click Macros (`/admin/macros`) | [`docs/en/modules/admin/11_canned_responses_macros.md`](modules/admin/11_canned_responses_macros.md) |
| **12** | **IT Contract Management & License Compliance** | `contract_and_license_management` | 90/60/30-day deadline cron job (`cron_contract_monitor.php`), SAM compliance thresholds, DIN 66399 disposal records | [`docs/en/modules/admin/12_contract_and_license_management.md`](modules/admin/12_contract_and_license_management.md) |
| **13** | **Application Procurement & Onboarding** | `app_procurement` | Visual Blueprint Designer, condition engine, gate SLAs (`cron_procurement_sla_check.php`), PDF dossier standards | [`docs/en/modules/admin/13_app_procurement.md`](modules/admin/13_app_procurement.md) |
| **14** | **SCIM 2.0 Identity Provisioning** | `scim` | SHA-256 bearer tokens (`/admin/scim`), RFC 7643/7644 endpoints, Entra ID / Okta integration, sync monitor | [`docs/en/modules/admin/14_scim.md`](modules/admin/14_scim.md) |
| **15** | **Self-Service Orders & Requests** | `self_service_orders` | Interaction between `ticketing` vs. `self_service_orders`, home page widget `navigation_tiles` (`NavigationService`) | [`docs/en/modules/admin/15_self_service_orders.md`](modules/admin/15_self_service_orders.md) |
| **16** | **Vulnerability Management** | `vulnerability_management` | Remediation SLA matrix, public feeds (CERT-Bund, CSAF, CISA KEV, NVD, EPSS, OSV) & air-gap import, product watchlists, scanner connectors, ITSM auto-escalation (`VulnerabilityAdminController`) | [`docs/en/modules/admin/16_vulnerability_management.md`](modules/admin/16_vulnerability_management.md) |

---

## Table of Contents

1. [Introduction & Getting Started](#1-introduction--getting-started)
    - 1.1 [Purpose of This Manual & Security Philosophy](#11-purpose-of-this-manual--security-philosophy)
    - 1.2 [Initial Login, Credentials & Seeding Options](#12-initial-login-credentials--seeding-options)
    - 1.3 [Overview of Administration Areas](#13-overview-of-administration-areas)
    - 1.4 [Ergonomics: Standardized Confirmation Dialogs & Toast Notifications](#14-ergonomics-standardized-confirmation-dialogs--toast-notifications)
2. [System Setup & Base Configuration](#2-system-setup--base-configuration)
    - 2.1 [Environment Configuration (.env)](#21-environment-configuration-env)
    - 2.2 [Cryptographic Key (APP_KEY)](#22-cryptographic-key-app_key)
    - 2.3 [SSL/TLS Certificates & HTTPS Enforcement (HSTS)](#23-ssltls-certificates--https-enforcement-hsts)
    - 2.4 [Maintenance Mode & Worker Drain Guard](#24-maintenance-mode--worker-drain-guard)
    - 2.5 [Native Bare-Metal & On-Premises Setup Wizard (Linux & Windows Server IIS/FastCGI)](#25-native-bare-metal--on-premises-setup-wizard-linux--windows-server-iisfastcgi)
    - 2.6 [Central Documentation Center & Master Catalog (/docs)](#26-central-documentation-center--master-catalog-docs)
    - 2.7 [Modular Architecture & Controlling Individual System Modules](#27-modular-architecture--controlling-individual-system-modules)
    - 2.8 [Home Page & Dashboard Personalization (Widget Control)](#28-home-page--dashboard-personalization-widget-control)
    - 2.9 [Configurable Ticket Status Transitions: ITIL Rulebook vs. Custom](#29-configurable-ticket-status-transitions-itil-rulebook-vs-custom)
    - 2.10 [Global Appearance, Color Schemes & Corporate Design](#210-global-appearance-color-schemes--corporate-design)
    - 2.11 [Central Standard for Procurement & Compliance PDF Dossiers](#211-central-standard-for-procurement--compliance-pdf-dossiers)
3. [User, Role & Permission Management (RBAC)](#3-user-role--permission-management-rbac)
    - 3.1 [User Management & Lifecycle](#31-user-management--lifecycle)
    - 3.2 [The 7 Standard ITIL Roles & Custom Roles](#32-the-7-standard-itil-roles--custom-roles)
    - 3.3 [Granular Permissions & Self-Lockout Protection](#33-granular-permissions--self-lockout-protection)
    - 3.4 [Dual Control (4-Eyes Principle) for Critical Permissions & Privileged Roles (PAM)](#34-dual-control-4-eyes-principle-for-critical-permissions--privileged-roles-pam)
    - 3.5 [Password Policies & Secure Reset Tokens](#35-password-policies--secure-reset-tokens)
    - 3.6 [Overview of Ticket Permissions & Status Transitions by Role](#36-overview-of-ticket-permissions--status-transitions-by-role)
    - 3.7 [Interplay of Users, Roles, Groups, Service Centers and Organizational Positions](#37-interplay-of-users-roles-groups-service-centers-and-organizational-positions)
4. [Enterprise Service Management (ESM) & Service Centers](#4-enterprise-service-management-esm--service-centers)
    - 4.1 [Multi-Tenancy via Service Centers](#41-multi-tenancy-via-service-centers)
    - 4.2 [Team Leads, Assignment Groups & Scalable User Assignment](#42-team-leads-assignment-groups--scalable-user-assignment)
    - 4.3 [Decommissioning Service Centers](#43-decommissioning-service-centers)
5. [Service Catalog & Template Management](#5-service-catalog--template-management)
    - 5.1 [Ticket Templates for Incidents, Service Requests & Changes](#51-ticket-templates-for-incidents-service-requests--changes)
    - 5.2 [Dynamic Service Catalog Forms & JSON Schema Validation](#52-dynamic-service-catalog-forms--json-schema-validation)
    - 5.3 [Central Category Management & Many-to-Many Service Center Assignment](#53-central-category-management--many-to-many-service-center-assignment)
    - 5.4 [CMDB CI Type Templates, Custom Asset Types, Numbering Schemes & Attribute Definitions](#54-cmdb-ci-type-templates-custom-asset-types-numbering-schemes--attribute-definitions)
    - 5.5 [Deployment Types for Change Management](#55-deployment-types-for-change-management)
    - 5.6 [Standardized ITIL Ticket Numbering Schema](#56-standardized-itil-ticket-numbering-schema)
    - 5.7 [Canned Responses & 1-Click Action Macros](#57-canned-responses--1-click-action-macros)
    - 5.8 [Procurement Blueprints & Workflow Designer (Software Onboarding)](#58-procurement-blueprints--workflow-designer-software-onboarding)
6. [SLA Profiles, Priority Matrix & Holiday Calendar](#6-sla-profiles-priority-matrix--holiday-calendar)
    - 6.1 [Net SLA Profiles & Business Hours (Mon-Fri)](#61-net-sla-profiles--business-hours-mon-fri)
    - 6.2 [Calculating the Priority Matrix (Impact × Urgency)](#62-calculating-the-priority-matrix-impact--urgency)
    - 6.3 [Holiday Calendar & Pause Compensation](#63-holiday-calendar--pause-compensation)
    - 6.4 [Dynamic Routing & Dispatching Rules](#64-dynamic-routing--dispatching-rules)
7. [CMDB & Asset Administration](#7-cmdb--asset-administration)
    - 7.1 [Configuring CI Classes & Attributes](#71-configuring-ci-classes--attributes)
    - 7.2 [Asset Labels & QR Code Printing](#72-asset-labels--qr-code-printing)
    - 7.3 [Auto-Discovery API Keys & Scan Agent Security](#73-auto-discovery-api-keys--scan-agent-security)
    - 7.4 [Service Configuration Management (SACM)](#74-service-configuration-management-sacm)
    - 7.5 [External CMDB Connectors & i-doit Federation](#75-external-cmdb-connectors--i-doit-federation)
8. [Identity & Rights Management (IRM) Administration](#8-identity--rights-management-irm-administration)
    - 8.1 [Target Systems (CMDB CIs) & Actual-State Import (`TargetSystemImportController`)](#81-target-systems-cmdb-cis--actual-state-import-targetsystemimportcontroller)
    - 8.2 [Entitlement Catalog, Provisioning Connectors, Organizational Positions & Access Requests](#82-entitlement-catalog-provisioning-connectors-organizational-positions--access-requests)
    - 8.3 [Target-vs-Actual Reconciliation & Shadow Access Detection](#83-target-vs-actual-reconciliation--shadow-access-detection)
    - 8.4 [Recertification Campaigns, Combined Phases, Access Control Classification & Schedule Planning (`CertificationController`)](#84-recertification-campaigns-combined-phases-access-control-classification--schedule-planning-certificationcontroller)
    - 8.5 [Provisioning Queue & Fulfillment (`ProvisioningQueueController`)](#85-provisioning-queue--fulfillment-provisioningqueuecontroller)
9. [Enterprise Change Management & CAB Administration](#9-enterprise-change-management--cab-administration)
    - 9.1 [Change Classification: Standard, Normal, Emergency](#91-change-classification-standard-normal-emergency)
    - 9.2 [Change Advisory Boards (CAB) & Approval Thresholds](#92-change-advisory-boards-cab--approval-thresholds)
    - 9.3 [Emergency Changes & Post-Implementation Audit Review](#93-emergency-changes--post-implementation-audit-review)
10. [Email & Mailbox Administration](#10-email--mailbox-administration)
    - 10.1 [Connecting IMAP & POP3 Mailboxes](#101-connecting-imap--pop3-mailboxes)
    - 10.2 [Microsoft 365 / MS Graph API (OAuth2)](#102-microsoft-365--ms-graph-api-oauth2)
    - 10.3 [Mailbox Monitor, Ingest Logs & Troubleshooting](#103-mailbox-monitor-ingest-logs--troubleshooting)
    - 10.4 [SMTP Delivery & Email Templates](#104-smtp-delivery--email-templates)
    - 10.5 [Modular Notification Preferences & Email Controls](#105-modular-notification-preferences--email-controls)
11. [LDAP / Active Directory Integration](#11-ldap--active-directory-integration)
    - 11.1 [LDAP Connection Parameters & Transport Encryption](#111-ldap-connection-parameters--transport-encryption)
    - 11.2 [Mapping Groups to ServiceAnker Roles & Service Centers](#112-mapping-groups-to-serviceanker-roles--service-centers)
    - 11.3 [Synchronization Diagnostics & CLI Execution](#113-synchronization-diagnostics--cli-execution)
    - 11.4 [OpenID Connect (OIDC) Single Sign-On (SSO) & Multi-Factor Authentication](#114-openid-connect-oidc-single-sign-on-sso--multi-factor-authentication)
    - 11.5 [SCIM 2.0 Enterprise Identity Provisioning](#115-scim-20-enterprise-identity-provisioning)
12. [Knowledge Base, Ticket Deflection & LLM](#12-knowledge-base-ticket-deflection--llm)
    - 12.1 [Maintaining Knowledge Base Articles & Keywords](#121-maintaining-knowledge-base-articles--keywords)
    - 12.2 [Ticket Deflection (Self-Service Deflection Rate)](#122-ticket-deflection-self-service-deflection-rate)
    - 12.3 [LLM Assistant (Ollama / Cloud APIs) & Task-Based Prompt Configuration](#123-llm-assistant-ollama--cloud-apis--task-based-prompt-configuration)
    - 12.4 [System Manuals in Knowledge Management (/kb)](#124-system-manuals-in-knowledge-management-kb)
13. [Customer Satisfaction (CSAT)](#13-customer-satisfaction-csat)
    - 13.1 [Configuring the CSAT Feedback Loop](#131-configuring-the-csat-feedback-loop)
    - 13.2 [Analytics, KPI Metrics & Trend Analysis](#132-analytics-kpi-metrics--trend-analysis)
14. [Status Page & Incident Communication](#14-status-page--incident-communication)
    - 14.1 [Defining Services & Components](#141-defining-services--components)
    - 14.2 [Publishing Incidents & Scheduled Maintenance Windows](#142-publishing-incidents--scheduled-maintenance-windows)
    - 14.3 [Major Incident Management (MIM) Governance & Permissions](#143-major-incident-management-mim-governance--permissions)
15. [Data Management, Import/Export & GDPR](#15-data-management-importexport--gdpr)
    - 15.1 [Configurable CSV/JSON Import with Field Mapping](#151-configurable-csvjson-import-with-field-mapping)
    - 15.2 [Secure Exports & Formula Injection Protection](#152-secure-exports--formula-injection-protection)
    - 15.3 [GDPR Pseudonymization of Legacy Data](#153-gdpr-pseudonymization-of-legacy-data)
    - 15.4 [External Multi-Database Migration](#154-external-multi-database-migration)
    - 15.5 [Database Privilege Separation (Least Privilege) & RDBMS-Level Audit Hardening](#155-database-privilege-separation-least-privilege--rdbms-level-audit-hardening)
    - 15.6 [Module Management & Home Page Widgets](#156-module-management--home-page-widgets)
16. [Webhooks & External Monitoring Alerts](#16-webhooks--external-monitoring-alerts)
    - 16.1 [Inbound Monitoring Tokens (Nagios, Zabbix, Prometheus)](#161-inbound-monitoring-tokens-nagios-zabbix-prometheus)
    - 16.2 [Outbound Webhooks, Retry Queue & SSRF Protection](#162-outbound-webhooks-retry-queue--ssrf-protection)
17. [System Health, Diagnostics & Troubleshooting](#17-system-health-diagnostics--troubleshooting)
    - 17.1 [System Health Diagnostics (/admin/settings?tab=system)](#171-system-health-diagnostics-adminsettingstabsystem)
    - 17.2 [Background Workers & Lockfile Management](#172-background-workers--lockfile-management)
    - 17.3 [Audit Trail & Auditor Inspection](#173-audit-trail--auditor-inspection)
    - 17.4 [Emergency Routines, Backup & Restore](#174-emergency-routines-backup--restore)
    - 17.5 [Legal Footer Links & Public Demo Mode](#175-legal-footer-links--public-demo-mode)

---

## 1. Introduction & Getting Started

### 1.1 Purpose of This Manual & Security Philosophy
This Administrator Manual describes the setup, hardening, configuration, and day-to-day operation of **ServiceAnker**.
ServiceAnker follows the ITIL v4 standard and implements strict security concepts (BSI IT-Grundschutz, audit-proof immutability, Least Privilege, Zero Trust, and GDPR compliance).

All administrative functions are protected by role-based access control (RBAC). Write operations require the `admin` role or specific functional permissions (`can:user.manage`, `can:system.settings`, etc.). Users with the `revisor` (Auditor) role have system-wide read access as well as personal employee self-service and approval capabilities, but are technically prevented by [`RevisorReadOnlyMiddleware`](../../app/Middleware/RevisorReadOnlyMiddleware.php) from performing any operational edits on other users' tickets or IT changes.

### 1.2 Initial Login, Credentials & Seeding Options

During deployment (via `./deploy.sh`, `deploy.ps1`, `deploy.bat`, `php cli/setup_baremetal.php`, or declaratively via `.env` using `SEED_TEST_DATA` and `APP_LOCALE`), all deployment scripts run fully in German or English (selected interactively at startup or via `--locale=de|en` / `--lang=de|en`). The selected language drives both the deployment wizard output and the instance initial language (`APP_LOCALE` and seeding), alongside choosing the desired seeding scope:

1. **Option 1: Base / Core Only (`SEED_TEST_DATA=false` or `php cli/seed.php --core-only --locale=de|en`):**
   * **Recommended for production:** Initializes only the 6 standard ITIL roles, permissions, and the system administrator account `admin` (along with operational templates, blueprints, and SLA profiles in the chosen initial language).
   * **No test data:** No test users, sample locations, sample tickets, CMDB assets, or IRM test data are loaded.
2. **Option 2: Full with Test Data (`SEED_TEST_DATA=true` or `php cli/seed.php --with-test-data --locale=de|en`):**
   * **Recommended for development, demo, and staging environments:** Initializes all 6 preconfigured role accounts, a multi-level sample location hierarchy (3 sites, 5 buildings, 7 floors, and 18 rooms including user and asset assignments), 2 sample tickets (`INC-2026-00001` and `SRQ-2026-00002`), 24 CMDB assets across all 6 asset types including 46 topology dependencies, cross-links (tickets, changes, contracts, status page) as well as a sample baseline with configuration drifts, KEDB entries, Knowledge Base articles, and IRM test data.

* **URL:** `http://localhost:8080/login`
* **Initial Passwords (`admin` & `admin2`):** Can be configured via `ADMIN_INITIAL_PASSWORD=...` (and optionally `ADMIN2_INITIAL_PASSWORD=...`); if left empty, seeding automatically generates two independent random one-time passwords and enforces a password change on first login (`must_change_password = 1`). During an interactive initial installation, `./deploy.sh` and `deploy.ps1` display these one-time passwords directly in the terminal summary (in non-interactive/CI runs, only the `docker compose logs app` retrieval command is shown; passwords are never written to the installation report). `SEED_TEST_DATA=true` additionally creates optional demo test accounts for the remaining roles.

| Username | Role | Default Email | Provided In | Purpose |
| :--- | :--- | :--- | :--- | :--- |
| `admin` | **Administrator** | `admin@serviceanker.local` | Base & Test Data | Full system administration & configuration |
| `admin2` | **Administrator** | `admin2@serviceanker.local` | Base & Test Data | Second system administrator account for Dual Control |
| `revisor` | **Auditor (Revisor)** | `revisor@serviceanker.local` | Test Data Only | Immutable audit inspection & compliance review |
| `teamlead` | **Teamlead** | `teamlead@serviceanker.local` | Test Data Only | Functional leadership, ticket assignments & escalations |
| `agent` | **Agent** | `agent@serviceanker.local` | Test Data Only | Ticket processing, CI maintenance & Knowledge Base articles |
| `approver` | **Approver** | `approver@serviceanker.local` | Test Data Only | CAB approvals & IRM access requests |
| `requester` | **Requester** | `requester@serviceanker.local` | Test Data Only | End user, ticket creation & CSAT feedback |

> [!CAUTION]
> **Critical Production Security Notice:**  
> Change the password of the `admin` user immediately after your first login under `/profile` (or preconfigure `ADMIN_INITIAL_PASSWORD` in `.env`). Always select Option 1 (`SEED_TEST_DATA=false`) in production and disable `AUTO_SEED=false` after initial installation.

### 1.3 Overview of Administration Areas
The administration navigation is organized into four clear domain groups: **Service Configuration**, **Automation & AI**, **Users & Access**, and **System & Operations** (legacy `/admin/settings` and `?tab=...` URLs redirect transparently to their new canonical destinations):

| Area | URL Path | Responsible Controller | Required Permission |
| :--- | :--- | :--- | :--- |
| **Platform & Interface** (Modules, Appearance & White-Labeling, Language & Region, Home & Widgets, Manual Visibility) | `/admin/settings/platform` (`?tab=modules\|appearance\|localization\|dashboard\|documentation`) | `SystemSettingsController` (`ModuleManagementService`, `BrandingService`, `ColorSchemeService`, `LocaleService`, `DocumentationVisibilityService`) | `can:system.settings` / `can:system.modules.manage` |
| **System & Infrastructure** (System Health & Components, Update Check, Maintenance Mode & Drain, SSL/TLS & HTTPS, Database & Migration, System Logs) | `/admin/settings/system` (`?tab=system\|maintenance\|ssl\|database\|logs`) | `SystemSettingsController`, `SystemLogController` (`SystemHealthService`, `SystemUpdateCheckService`, `MaintenanceModeService`, `SslCertificateService`, `DatabaseMigrationService`, `SystemLogService`) | `can:system.settings` / `can:system.logs.view` |
| **Ticket Status Transitions** | `/admin/transitions` | `SystemSettingsController` (`TicketStateMachine`) | `can:system.settings` |
| **Organizational Positions (Fallback when IRM disabled)** | `/admin/settings/positions` | `PositionController` | `can:system.settings` / `can:irm.positions.manage` |
| **Documentation Center (/docs)** | `/documentation/admin` (Sidebar footer `/documentation`, alias `/admin/documentation`) | `DocumentationController` | `can:system.settings` or role `admin`/`revisor` |
| **Access & Organization Overview** (Impact Chain, Diagnostics, User Inspector, Impact Analysis) | `/admin/access-overview` | `AccessGovernanceController` (`AccessGovernanceService`) | `can:user.view` / `can:service_center.manage` / `can:irm.positions.manage` / `can:audit.view` / `can:system.settings` (read-only) |
| **User Management** | `/admin/users` | `UserController` | `can:user.view` / `can:user.manage` |
| **Roles & Permissions** | `/admin/roles` | `RoleController` | `can:user.view` / `can:role.manage` |
| **Custom Groups** | `/admin/groups` (legacy redirect from `/admin/service-centers?tab=groups`) | `CustomGroupController` (`CustomGroupService`) | `can:service_center.manage` (read-only also `can:user.view` / `can:audit.view`) |
| **Service Centers (ESM & 1st/2nd Support Level)** | `/admin/service-centers` | `ServiceCenterController` | `can:system.settings` |
| **Incident Intake Areas (Step 1)** | `/admin/incident-intake-areas` | `IncidentIntakeAreaController` | `can:system.settings` (max. 8 active areas to prevent sprawl) |
| **Category Management** | `/admin/categories` | `CategoryController` | `can:category.view` / `can:category.manage` |
| **Ticket & Catalog Templates** | `/admin/templates` | `TemplateController` | `can:template.manage` |
| **Procurement Configuration (Blueprints & Compliance PDF)** | `/admin/app-procurement/blueprints` (`?tab=blueprints\|pdf`) | `AppProcurementBlueprintController`, `SystemSettingsController` | `can:procurement.blueprint.manage` / `can:system.settings` |
| **Canned Responses** | `/admin/canned-responses` | `CannedResponseAdminController` | `can:canned_response.manage` / `can:canned_response.view` |
| **1-Click Action Macros** | `/admin/macros` | `MacroAdminController` | `can:macro.manage` / `can:macro.view` |
| **Ticket Routing & Dispatching** | `/admin/routing` | `RoutingRuleController` | `can:system.settings` |
| **SLA Profiles & Deadlines** | `/admin/sla` | `SlaProfileController` | `can:system.settings` |
| **CMDB Templates & API Keys** | `/admin/cmdb/templates`, `/admin/cmdb/templates/create`, `/admin/cmdb/api-keys` | `CmdbTemplateController`, `CmdbApiKeyController` | `can:cmdb.manage` |
| **External CMDB Connectors & Federation** | `/admin/cmdb/external` | `ExternalCmdbController` | `can:cmdb.external.manage` / `can:cmdb.external.sync` |
| **Locations & Rooms (Hierarchy)** | `/locations` | `LocationController` | `can:location.view` / `can:location.manage` (can also be delegated to departments such as Facility Management) |
| **Change Deployment Types** | `/admin/change-deployment-types` | `DeploymentTypeController` | `can:change.manage` |
| **Change Templates** | `/admin/change-templates` | `ChangeTemplateController` | `can:change.manage` |
| **Email Administration** | `/admin/mail` (Tabs: Overview, Mailboxes, Service Centers, Templates, Queue, Settings) | `MailAdministrationController`, `MailAccountController`, `MailMonitorController` | `can:mail.manage` / `can:mail_account.view` / `can:mail_monitor.view` |
| **LDAP / Active Directory** | `/admin/ldap` | `LdapController` | `can:ldap.view` / `can:ldap.manage` |
| **OIDC Single Sign-On (SSO) & MFA** | `/admin/security/sso` | `OidcSecurityController` | `can:auth_security.view` / `can:auth_security.manage` |
| **SCIM 2.0 Identity Provisioning** | `/admin/scim` | `ScimAdminController` | `can:scim.view` / `can:scim.manage` |
| **LLM & AI Configuration** | `/admin/llm` | `LlmController` | `can:system.settings` |
| **CSAT Satisfaction & Settings** | `/admin/csat` (`?tab=overview\|settings`, alias `/admin/csat/settings`) | `CsatController` | `can:csat.view` / `can:system.settings` |
| **Status Page & Broadcasts** | `/admin/services` | `StatusController` | `can:service_status.manage` |
| **GDPR Cleanup & Privacy** | `/admin/gdpr` | `GdprController` | `can:gdpr.execute` / `can:system.settings` |
| **Webhooks & Token Monitoring** | `/admin/webhooks` | `WebhookController` | `can:webhook.manage` |
| **Vulnerability Management Configuration** | `/admin/vulnerabilities` (`?tab=sla\|feeds\|watchlists\|scanners\|automation`) | `VulnerabilityAdminController` | `can:vulnerability.settings.manage` |

### 1.4 Ergonomics: Standardized Confirmation Dialogs & Toast Notifications
Instead of native browser popups, the administration interface uses a unified, accessible modal dialog and toast notification system (`public/assets/js/modules/modal.js`):
* **Safety Confirmations Before Critical Actions:** Before deleting or disabling roles, mailboxes, templates, certificates, or SCIM tokens, a clear modal dialog with a danger icon is displayed. For destructive actions, the default focus is placed on the **"Cancel"** button to prevent accidental submission via the Enter key. Dialogs can be dismissed at any time using the `Escape` key.
* **Click-Saving Toast Notifications:** Brief status confirmations (e.g., *"API key copied to clipboard!"*, *"Quick access saved"*) appear as non-blocking toast cards in the bottom-right corner of the screen and automatically fade out after 3.5 seconds.

---

## 2. System Setup & Base Configuration

### 2.1 Environment Configuration (.env)
Core system settings are defined in the `.env` file in the application root directory. Use `.env.example` as your template:

```bash
# Secure production settings:
APP_ENV=production
APP_DEBUG=false
DISPLAY_ERRORS=Off
APP_URL=https://itsm.example.com
APP_PORT=8080
APP_TIMEZONE=UTC
APP_DISPLAY_TIMEZONE=Europe/Berlin
APP_LOCALE=en
APP_FALLBACK_LOCALE=en
# Optional override of enabled locales (empty = controlled via /admin/settings/platform?tab=localization):
APP_ENABLED_LOCALES=
```

* **Application Version, Docker Drift & Online Update Check (`/admin/settings/system?tab=system`):** The currently installed ServiceAnker version is read centrally from the `VERSION` file and displayed in the System Health diagnostics banner under **System & Operations → System & Infrastructure** as well as in the footer for authenticated users. For security hardening, the public login screen intentionally omits the version number. The **“Versions & update check”** card automatically detects whether ServiceAnker runs inside a **Docker container** or on **Bare-Metal** and, in Docker deployments, compares the running PHP and MySQL runtimes completely offline against the pinned `@sha256` base images in `Dockerfile` and `docker-compose.yml` (flagging container rebuild drift immediately with copyable `docker compose` commands). Clicking **“Check for updates now”** explicitly triggers a hardened HTTPS check against GitHub Releases (ServiceAnker), `php.net`, and Docker Hub (including multi-arch digest verification for base-image security rebuilds, the active database engine, and the optional Mailpit dev container) — no outbound requests happen automatically on page load, any configured `OUTBOUND_HTTP_PROXY` is respected automatically, and the latest result is cached locally (triggering online checks is disabled in public demo mode and for read-only Auditors).
* **System Logs in the Web GUI (`/admin/settings/system?tab=logs`, `SystemLogController`):** Controlled by the dedicated dual-control permission `system.logs.view` (assigned to administrators by default and fully blocked in public demo mode), you can inspect all regular `*.log` files under `storage/logs/` (such as `php_error.log`, `worker.log`, `cron.log`, Apache/Nginx logs) as well as rotated archives (`*.log.<N>` and on-the-fly decompressed `.gz` files) right in your browser. The viewer provides a structured view with collapsible PHP stack traces, a switchable raw-line view, fullscreen focus mode, server-side backward search (full-text and severity within a 10 MiB / 50,000-line scan window), loading older lines, optional live tail (5 s interval without extending session idle timeouts), and redacted streaming downloads of either the complete file or the filtered excerpt (`GET /admin/settings/system/logs/download`). Tokens, one-time token URLs (such as password-reset and feedback links), provider API keys, passwords, session cookies, PEM private key blocks, and DSN credentials are automatically masked as `[REDACTED]` in both view and downloads while keeping IP addresses readable for troubleshooting; downloads also strip ANSI escape and control characters, and all log endpoints enforce rate limiting. Administrators who also hold `system.settings` can trigger atomic `copytruncate` log rotation with one click (`POST /admin/settings/system/logs/rotate`); downloads and manual rotations are recorded in the Audit Log. Unhandled HTTP 500 errors automatically generate a unique error reference ID (`ERR-YYYYMMDD-XXXXXX`) logged in `php_error.log` and shown on the error page, where authorized users get a one-click button to search the logs immediately. In Docker deployments, the background worker also appends its output to `storage/logs/worker.log`.
* **Language & Region (`/admin/settings/platform?tab=localization`):** In the dedicated *"Language & Region"* tab under **System & Operations → Platform & Interface**, you set the instance default language, enable or disable installed language packs (**German** and **English** are enabled by default, including a translation coverage indicator), and optionally control automatic browser language detection (`Accept-Language`) for guests and the demo environment. Every change is logged in the Audit Log. If `APP_ENABLED_LOCALES` is set in `.env`, it takes precedence over the database toggles.
* **Performance & Worker Scaling (`.env`):** PHP OPcache is enabled by default in the Docker container (`OPCACHE_VALIDATE_TIMESTAMPS` automatically defaults to `0` in production and `1` in dev/test). For higher email throughput, adjust `MAIL_QUEUE_BATCH_SIZE` (default `50`, up to `500`) and separate latency-sensitive background queues from long-running sync jobs using `WORKER_PROFILE` (`all` = all jobs, `fast` = SLA, mail, webhooks, follow-ups & IRM provisioning, `slow` = vulnerability feeds, CMDB sync, audits & GDPR cleanup; CLI: `php bin/worker.php run-all --profile=fast` or `list-fast`/`list-slow`).

### 2.2 Cryptographic Key (APP_KEY)
The `APP_KEY` is the fundamental master secret for AES-256-GCM encryption of all third-party system credentials (LDAP, IMAP, SMTP, MS Graph secrets).
* Generate a key with 32 random bytes (64 hex characters):
  ```bash
  openssl rand -hex 32
  ```
* Add this key to `.env`:
  ```env
  APP_KEY=d8f1e4b8c9a0...
  ```
> [!IMPORTANT]
> **Key Security:** Never lose the `APP_KEY`! Without this key, encrypted passwords stored in the database cannot be decrypted. Changing the key requires re-entering all external account passwords.

### 2.3 SSL/TLS Certificates & HTTPS Enforcement (HSTS)
Under **System & Operations → System & Infrastructure → SSL/TLS & HTTPS** (`/admin/settings/system?tab=ssl`), you can store custom PEM-format certificates:

1. **Certificate Chain (PEM):** Paste the server certificate and any intermediate CAs.
2. **Private Key (PEM):** Paste the unencrypted RSA or EC private key.
3. **Pre-Save Validation:** The system automatically executes `openssl_x509_check_private_key()`. If the key and certificate do not match, saving is rejected with an error message.
4. **Enable HTTPS Enforcement & HSTS:**
   * Check *"Enforce HTTPS for all requests"*.
   * The system redirects unencrypted HTTP requests via HTTP 301 to HTTPS and sends the header `Strict-Transport-Security: max-age=31536000; includeSubDomains`.
   * **Lockout Protection:** HTTPS enforcement can only be enabled when a valid, non-expired certificate is stored. Deleting the certificate automatically disables HTTPS enforcement.

### 2.4 Maintenance Mode & Worker Drain Guard
For planned updates or database migrations, Maintenance Mode can be enabled through the Web GUI or CLI:

* **Enable via Web GUI:** Under **System & Operations → System & Infrastructure → Maintenance Mode & Drain** (`/admin/settings/system?tab=maintenance`), optionally set a date and time in *"Expected maintenance completion (optional)"* (or use the quick presets `+15 min`, `+30 min`, `+1 hr`, `+2 hrs`), then click *"Enable maintenance mode"*. If left empty, the maintenance page continues to show the default *"a few minutes"* notice.
* **Update Expected Completion While Active:** If ongoing maintenance takes longer than planned, you can adjust the timestamp at any time via *"Update time"* (`POST /api/admin/maintenance/schedule`) or clear it via *"Clear"* without disabling maintenance mode. Once the scheduled time has passed while maintenance is still active, the admin banner flags the overrun and the maintenance page informs users transparently that maintenance is taking slightly longer.
* **Enable via API / CLI:**
  ```bash
  # Create the flag file in the storage directory:
  touch storage/maintenance.flag
  ```
* **Effects:**
  * **Web Users:** Non-administrators receive HTTP 503 with a maintenance notice page (including the optional expected completion time and matching `Retry-After` header). Logged-in administrators can continue operating the system and also see the configured completion target in the global maintenance banner.
  * **Background Workers (Drain Guard):** All periodic CLI scripts (`cron_sla_check.php`, `cron_mail_ingest.php`, etc.) detect the flag via `cli/bootstrap_cli.php` and pause cleanly to prevent data inconsistencies during maintenance.
  * **Recovering Stale Queue Jobs:** If an entry in any of the four queues (`mail_queue`, `webhook_queue`, `irm_provisioning_queue`, `cmdb_sync_queue`) remains in *processing*/*sending* state for more than 15 minutes after an unclean worker termination while its worker is confirmed idle, the drain check flags it as **stale**, links directly to the affected queue, and provides the audit-logged **“Reset stale queue jobs”** action so the drain phase can finish cleanly.
* **Disable:** Turn off the toggle in the GUI or run `rm storage/maintenance.flag`.

### 2.5 Native Bare-Metal & On-Premises Setup Wizard (Linux & Windows Server IIS/FastCGI)
For native operation on dedicated Linux servers (e.g., Debian 12, Ubuntu 24.04, RHEL/Rocky Linux 9) or **Microsoft Windows Server (2019 / 2022 / 2025) with IIS 10+ and PHP-FastCGI** without Docker, ServiceAnker provides a guided CLI wizard:

* **Launch the Wizard:**
  ```bash
  # Directly via PHP (interactive selection between Apache 2.4, Nginx, and IIS 10+):
  php cli/setup_baremetal.php

  # On Linux via the deployment script:
  ./deploy.sh --bare-metal

  # On Windows Server (PowerShell / CMD) directly in IIS mode:
  .\deploy.ps1 --iis
  # (Or interactively when running .\deploy.ps1 via Option [2])
  ```

* **Key CLI Flags:**
  * `--check`: Runs only the pre-flight check (PHP ≥ 8.2, drivers `pdo_mysql`/`pdo_pgsql`/`pdo_sqlsrv`, `intl`, `imap`, `zip`, `openssl`, write permissions) and exits with code 0 or 1.
  * `--generate-only`: Generates all web server and worker configuration files from the existing `.env` in `storage/install/` without modifying the system.
  * `--iis` / `--webserver=iis`: Pre-selects Microsoft IIS 10+ & PHP-FastCGI as the target platform and automatically detects the path to `php-cgi.exe` (Non-Thread-Safe x64).

* **Generated Configuration Files in `storage/install/`:**
  1. `serviceanker-apache.conf`: Hardened Apache 2.4 VirtualHost with `DocumentRoot /public`, security headers, and path restrictions.
  2. `serviceanker-nginx.conf`: Nginx server block with FastCGI pass to PHP-FPM.
  3. `serviceanker-worker.service`: Systemd service unit for continuous background worker execution (`bin/worker.php daemon`).
  4. `serviceanker-crontab.txt` & `serviceanker-logrotate.conf`: Templates for Cron (`bin/worker.php run-all` & `gdpr:cleanup`) and log rotation.
  5. `serviceanker-web.config`: Hardened IIS 10+ configuration (matches `public/web.config` in the repository with URL Rewrite, Request Filtering, `removeServerHeader="true"`, and security headers).
  6. `serviceanker-iis-setup.ps1`: Executable PowerShell provisioning script (run as Administrator) to configure the isolated Application Pool (`ApplicationPoolIdentity`), PHP-FastCGI process pool, IIS website (Physical Path set to `public\`), optional HTTPS binding from `Cert:\LocalMachine\My`, whitelisting of the `HTTP_AUTHORIZATION` rewrite server variable (for SCIM 2.0 bearer tokens), and restrictive NTFS permissions via `icacls.exe` (Read & Execute on code, Modify exclusively on `storage\`).
  7. `serviceanker-windows-worker-tasks.ps1`: PowerShell script to register scheduled background tasks in Windows Task Scheduler (`ServiceAnker-Worker-Cycle` every 1 minute running `bin/worker.php run-all`, and `ServiceAnker-GDPR-Cleanup` daily at 02:30 running `bin/worker.php gdpr:cleanup`).
  8. `serviceanker-php-iis.ini`: Hardened PHP INI profile tailored for Windows Server & IIS FastCGI (`cgi.force_redirect=0`, `cgi.fix_pathinfo=1`, `fastcgi.impersonate=1`, `fastcgi.logging=0`, `open_basedir`, `disable_functions`).

* **Automated Installation Report (`storage/install/` & `storage/logs/`):**
  After every deployment (both Docker and Bare-Metal) and whenever `php cli/generate_install_report.php` is run, a structured installation report is generated:
  * `storage/install/installation_report.md`: Human-readable Markdown report for system documentation.
  * `storage/install/installation_report.json`: Machine-readable JSON summary.
  * `storage/logs/installation_report_<timestamp>.md`: Archived, audit-proof log file in the storage archive.
  * **Contents:** PHP SAPI & module check, database connection, server version, count of applied migrations, directory permissions, security check (masked `APP_KEY`, debug status), and concrete activation commands.

### 2.6 Central Documentation Center & Master Catalog (/docs)
The complete system, architecture, and feature documentation is seamlessly integrated into the main navigation and Knowledge Base as a unified Documentation Center (`DocumentationController`):
* **Administrative Document Explorer:** Under `/documentation/admin` (accessible via the sidebar footer *"ServiceAnker Documentation"* and the compatibility alias `/admin/documentation`), the full-height Documentation Center provides access to:
  * **Master Documentation:** Technical Documentation, Administrator Manual, User Manual, Permissions Reference, Roadmap, Changelog (`CHANGELOG.md`, also reachable directly for internal roles via the version number `vX.Y.Z` in the authenticated app footer).
  * **Architecture & Guidelines:** Architecture Decision Records (ADRs), Specifications v3, GUI Guidelines, AI Governance (`ai_guidelines.md`), Hardening Guide, Directory Tree.
  * **Feature Specifications:** All detailed specification documents for direct reference.
* **Automatic Language Resolution & Fallback Notice:** The Documentation Center automatically loads manuals matching the user's active display language (`docs/en/` for English, `docs/` for German). If an individual document (such as a historical specification or architecture guideline) is not yet available in the active language, ServiceAnker seamlessly falls back to the reference edition and displays a contextual language-fallback banner above the document. All internal cross-references stay canonical so the active language is preserved when navigating between manuals.
* **Automatic Link Standardization:** All internal cross-references to `.md` files (e.g., `hardening.md`, `PERMISSIONS.md`, `TECHNICAL_DOCUMENTATION.md`) as well as legacy manual paths are dynamically rewritten by the Markdown renderer to `/documentation/admin?doc=...` (or `/documentation/user?doc=...`). Broken relative browser links such as `/admin/hardening.md` are completely prevented.
* **Role-Based Access Isolation:** Requesters and Agents receive a role-tailored view via `/documentation/user`, while unauthorized document requests are rejected with an error message.
* **Configurable Visibility of User Manuals:** Under **System & Operations → Platform & Interface → Manual Visibility** (`/admin/settings/platform?tab=documentation`), Administrators (`system.settings`) can individually show or hide each of the 25 user-facing documents (master manuals incl. `CHANGELOG.md`, role guides, Application Core, and 16 module manuals) via `POST /admin/settings/documentation/visibility` (saved directly with Audit Log recording) and jump directly into the full-screen Documentation Center (`/documentation/admin`). The technical module status always acts as the upper bound (disabled modules remain hidden automatically). Hiding `CHANGELOG.md` also turns the version number in the app footer into plain text for non-Admin/non-Auditor roles; hiding an active module manual (e.g., IRM when only organizational positions are used) also strips the corresponding sections from the main User Manual (`USER_MANUAL.md`); if a role has 0 visible documents, the entry links in the sidebar and Knowledge Base are hidden and `/documentation/user` shows an empty state. Administrators and Auditors always retain full access in the administrative Documentation Center (`/documentation/admin`).
* **Clean Collapsible Document Sidebar:** All categories (Master, Role Guides, Module Manuals, Architecture, Feature Specifications) can be collapsed or expanded individually with per-category counts (persisted locally in the browser; for large catalogs, only Master documentation and the active document's category start expanded). Module manuals display clean multi-line titles without redundant category or numeric prefixes, feature specifications show a compact ID chip before the title, and the entire sidebar can be collapsed on desktop for full reading width (while starting collapsed as a compact header bar on narrow screens). Live multi-word search matches titles, filenames, and categories, automatically expands matching groups, and hides empty categories.
* **Focused Full-Screen & Print View:** Every document can be addressed directly at `/documentation/admin?doc=<filepath>` and offers 1-click printing and PDF export.

### 2.7 Modular Architecture & Controlling Individual System Modules
ServiceAnker supports a modular architecture so organizations can roll out the platform incrementally (for example, starting with pure Identity & Rights Management via IRM before enabling Ticketing or CMDB):

* **Management Interface:** Under **System & Operations → Platform & Interface → Modules & Features** (`/admin/settings/platform?tab=modules`), configurable functional modules are managed:
  * `ticketing` (Incidents, Service Requests, assignments, email ingest)
  * `change_management` (RFCs, approval chains, phase transitions)
  * `problem_management` (Problem Management, Root Cause Analysis / RCA, 5-Why, workaround broadcasting, KEDB)
  * `major_incidents` (Major Incident Management, crisis workflow, incident swarming, stakeholder broadcasts, live War Room, PIR)
  * `cmdb` (Configuration Items, relationships, asset tracking)
  * `irm` (Identity & Rights Management, entitlement catalog, recertification)
  * `knowledge_base` (Knowledge Base, solution articles, Ticket Deflection)
  * `reporting_csat` (Enterprise Reporting, CSAT satisfaction analytics, GDPR)
  * `status_page` (Public Service Status Page, incident broadcasts)
  * `ai_assistant` (AI assistants, automated triage, 3-bullet summaries, reply drafts)
  * `canned_responses_macros` (Canned Responses & 1-Click Action Macros)
  * `contract_and_license_management` (IT Contract Management, notice-period monitor, SAM license pools, DIN 66399 retirement)
* **Technical Dual Control (4-Eyes Principle):**
  * Every status change (both deactivation and reactivation) strictly requires two independent Administrators.
  * **First Eye (Requester):** An Administrator submits a request with an objective justification (at least 10 characters) via `POST /admin/settings/modules/request`.
  * **Second Eye (Reviewer):** A second Administrator reviews the request in the *"Pending Approval Requests"* panel and approves or rejects it (`POST /admin/settings/modules/review`).
  * **Self-Approval Block:** The requesting Administrator is technically prevented from approving their own request (`requestedByUserId !== reviewerUserId`).
* **Precedence of Environment Variables (`.env`):**
  * In hosting or multi-tenant environments, modules can be pinned using `MODULE_*_ENABLED=true|false`.
  * Values set in `.env` override the database and lock the toggle in the UI with the badge *"Locked via .env"*.
* **Access Protection & Degradation Behavior:**
  * Requests to routes of disabled modules are intercepted by `ModuleEnabledMiddleware` with HTTP 403 and display an informative notice page (`views/errors/module_disabled.php`).
  * When Ticketing is disabled, email ingest (`cli/cron_mail_ingest.php`) pauses cleanly with a log entry and a warning banner appears in Email Administration.
  * In the sidebar, the *"Tickets"* menu is replaced by the lightweight *"Orders"* menu item (`/orders`) when Ticketing is inactive and IRM is active.

### 2.8 Home Page & Dashboard Personalization (Widget Control)
Under **System & Operations → Platform & Interface → Home & Widgets** (`/admin/settings/platform?tab=dashboard`), Administrators can configure the central home page for all users:

* **Widget Selection:**
  * `smart_search`: Smart quick search & Knowledge Base
  * `action_tiles`: Action tiles & direct entry points
  * `ticket_stats`: Ticket statistics (Incidents & Service Requests)
  * `irm_stats`: Access & entitlement statistics (IRM)
  * `audit_logs`: Recent audit log entries (Audit Trail)
* **Automatic Dependency Check:**
  * Each widget checks its underlying functional module. If the module is inactive, the widget is automatically suppressed on the home page.
  * In Administration, dependency status is transparently displayed as a warning or success badge.
* **Role-Adaptive Home Cockpit & Four-Eyes Focus:** The home page (`/`) automatically adapts its primary workspace to the signed-in user's ITIL role profile (Requester, Agent, Teamlead, Approver, Asset Manager, Auditor, Administrator) and displays a priority action banner for System Administrators whenever four-eyes permission or module toggle requests await second-eye review. All configured widget toggles remain enforced.
* **Audit Logging:** Every change to the home page configuration is recorded immutably in the Audit Log under `dashboard_widget_toggled`.

### 2.9 Configurable Ticket Status Transitions: ITIL Rulebook vs. Custom
Under **Service Configuration → Ticket Status Transitions** (`/admin/transitions`, backwards-compatible alias `/admin/settings?tab=transitions`), Administrators control which rulebook [`TicketStateMachine`](../../app/Services/TicketStateMachine.php) uses to validate ticket status changes:

1. **Mode 1: Strict ITIL v4 Rulebook (`itil` – Default):**
   * Enforces the classic multi-stage ITIL lifecycle model.
   * A new ticket (`new`) must first be assigned (`assigned`) or moved into progress (`in_progress`) before an inquiry can be sent (`pending_customer` / `pending_vendor`) or the ticket can be closed (`closed`).
   * A closed ticket (`closed`) is final and cannot be reopened.
2. **Mode 2: Custom Configurable Status Transitions (`custom`):**
   * Ideal for small and medium-sized businesses (SMBs) or flat service desk structures where Agents and Administrators want to send a customer inquiry directly from *"New"* (*"Pending Customer"*) or close completed tickets immediately without artificial intermediate steps.
   * **1-Click Quick Presets:**
     * **Load "Practical / SMB (Flexible)" Preset:** Enables direct transitions from *New* to *Pending Customer*, *Pending Vendor*, and *Closed*, as well as reopening closed tickets by IT staff.
     * **Load "ITIL Standard" Preset:** Loads the classic ITIL transition matrix as a starting baseline into the checkboxes.
   * **Interactive Transition Matrices:**
     * **Matrix 1 – IT Staff (`agent`, `teamlead`, `asset_manager`, `admin`):** Freely define for each of the 7 source statuses (*From Status*) which target statuses (*To Status*) are permitted.
     * **Matrix 2 – Requester / End User (`requester`):** Control from which statuses the ticket creator may trigger a status transition themselves (default: `pending_customer` &rarr; `in_progress`, `resolved` &rarr; `closed`, `resolved` &rarr; `in_progress`).
   * **Configurable Required-Field Rules:**
     * *Require resolution summary (`resolution_summary`) when transitioning to "Resolved" or "Closed"* (default: enabled).
     * *Require justification / inquiry comment when transitioning to "Pending Customer" or "Pending Vendor"* (default: enabled).
     * *Require justification comment when reopening from "Resolved" or "Closed"* (default: enabled).
3. **Immutable Security Invariant for Auditors:**
   * Regardless of the selected mode, the `revisor` role (`UserRole::REVISOR`) always remains technically and functionally read-only (`allowedNextStatuses()` always returns `[]`).
4. **Audit Trail & Reset:**
   * Every modification (`POST /admin/settings/transitions`) and reset to the ITIL standard (`POST /admin/settings/transitions/reset`) is saved atomically in `system_settings` and recorded in the Audit Log as `ticket_state_machine_updated` or `ticket_state_machine_reset`.
5. **Automatic Closure of Resolved Tickets (`Resolved` → `Closed`):**
   * Directly below the transition matrices on `/admin/transitions`, a **standalone configuration card** with its own Save button (`POST /admin/settings/transitions/auto-close`) operates **independently of the state machine mode** (*ITIL Standard* or *Custom*) and remains untouched when resetting the transition matrices.
   * **Parameters & Defaults:** Master enable toggle (default: active), shared waiting period in calendar days from the resolution timestamp (`1–365`, default: `7`), checkboxes per ticket type (default: **Incident** & **Service Request** active, **Problem** off), optional one-time **pre-closure warning email** (default: active, `2` days prior; protects already overdue legacy tickets by always sending a warning and waiting out the warning grace period first), toggle for the **closure email** (default: active, uses two dedicated editable system email templates without sending duplicate generic status emails), and an optional customizable public system comment (`{days}` placeholder).
   * **Live Preview & Closure Guards:** An aggregated preview displays counts of resolved tickets due for warning, due for closure, skipped due to open blockers (pending approvals, open collaborations, open subtasks, or master tickets with open child tickets), or permanently exempted per ticket — without exposing confidential details.
   * **Background Worker:** Periodic execution runs via `cli/cron_ticket_auto_close.php` (or `php bin/worker.php ticket:auto-close`) with maintenance drain guard and `flock()` overlap protection; all configuration changes, warnings, and closures are recorded immutably in the Audit Log.
6. **Ticket Follow-ups & Reminders:**
   * Directly below the auto-close card on `/admin/transitions`, a **standalone configuration card** (`POST /admin/settings/transitions/follow-up`) displays an aggregated live preview (due and scheduled follow-ups).
   * **Parameters & Defaults:** Master enable toggle (default: active), default time of day for quick presets and date-only inputs (default: `09:00`), default toggle for **silently resuming** *Waiting* back to *In Progress* when due (restarting the SLA clock without sending a status email to the requester), default toggle for **automatically resolving on an incoming reply** (requester, co-requester, or known contact), and an optional toggle to **require a follow-up when switching to a waiting status** (default: off).
   * **Email Template & Background Worker:** The one-time reminder email (*Ticket: Follow-up Due*) can be customized under `/admin/mail?tab=templates`. Periodic execution runs via `cli/cron_ticket_follow_up.php` (`php bin/worker.php ticket:follow-up`) with `ProcessLock` overlap protection, strict requester & confidentiality isolation, and team-lead / Service Center fallback for unassigned tickets.

#### Comparison of Status Transitions: Strict ITIL Rulebook vs. Practical/SMB Preset

| Current Status | IT Staff (`agent`, `teamlead`, `asset_manager`, `admin`)<br>**Mode: Strict ITIL Rulebook (`itil`)** | IT Staff (`agent`, `teamlead`, `asset_manager`, `admin`)<br>**Mode: Practical / SMB Preset (`custom`)** | Requester (`requester`)<br>*(Default Matrix)* | `approver` & `revisor` |
| :--- | :--- | :--- | :--- | :--- |
| **New (`new`)** | `assigned`, `in_progress`, `resolved` | `assigned`, `in_progress`, `pending_customer`, `pending_vendor`, `resolved`, `closed` | – | – |
| **Assigned (`assigned`)** | `in_progress`, `pending_customer`, `pending_vendor`, `resolved` | `new`, `in_progress`, `pending_customer`, `pending_vendor`, `resolved`, `closed` | – | – |
| **In Progress (`in_progress`)** | `assigned`, `pending_customer`, `pending_vendor`, `resolved` | `new`, `assigned`, `pending_customer`, `pending_vendor`, `resolved`, `closed` | – | – |
| **Pending Customer (`pending_customer`)** | `in_progress`, `resolved`, `closed` | `assigned`, `in_progress`, `pending_vendor`, `resolved`, `closed` | `in_progress` | – |
| **Pending Vendor (`pending_vendor`)** | `in_progress`, `pending_customer`, `resolved` | `assigned`, `in_progress`, `pending_customer`, `resolved`, `closed` | – | – |
| **Resolved (`resolved`)** | `in_progress`, `closed` | `in_progress`, `pending_customer`, `closed` | `closed`, `in_progress` | – |
| **Closed (`closed`)** | *(Terminal status)* | `in_progress` *(Reopen)* | *(Terminal status)* | – |

### 2.10 Global Appearance, Color Schemes & Corporate Design
Under **System & Operations → Platform & Interface → Appearance & Colors** (`/admin/settings/platform?tab=appearance`), brand identity (white-labeling) and the color scheme studio are organized in two separate cards:

1. **Brand Identity & White-Labeling (`BrandingService`, scheme-independent):**
   * **Portal Name / App Title & Login Tagline:** Applies independently of the selected color scheme to the sidebar, browser tab (`<title>`), login/auth pages, footer, public pages (maintenance page, status page, error pages), unmodified default email templates, fallback sender name, MFA TOTP issuer, and headers/footers, filenames, and metadata of generated PDF dossiers (while preserving the neutral print layout).
   * **Logos & Favicon:** Upload a light/default logo, an optional dark/sidebar logo (automatically active on dark sidebars and in dark login mode), and a custom favicon (also used as the compact icon when the sidebar is collapsed). Allowed formats are `PNG`, `WebP`, and strictly sanitized `SVG` (max 512 KB), plus `ICO` for favicons (max 256 KB); any uploaded asset can be removed individually upon saving.
   * **Display & Footer Attribution:** Switch between *"Logo + Portal Title side by side"* and *"Logo only (Wordmark)"*; when using a custom portal name, the *"Powered by ServiceAnker"* attribution next to the preserved AGPL-3.0 license and source links always remains active (`POST /admin/settings/branding`, audit log `appearance.branding.updated`).
   * **Public Demo Mode Protection:** When public demo mode is active (`APP_DEMO_MODE=true`), the *Brand Identity & White-Labeling* card is disabled / read-only (including server-side blocking of `POST /admin/settings/branding`) to prevent defacing; the Corporate Design Studio below remains available for testing.
2. **Curated Enterprise Color Palettes (WCAG 2.1 AA, `ColorSchemeService`):**
   * **ServiceAnker Blue (`blue` – Default):** Classic ITSM blue (`#2563eb`) with a dark slate sidebar (`#0f172a`).
   * **Ocean & Teal (`teal`):** Calm teal and ocean blue tones (`#0d9488`) suited for shift and operations center environments.
   * **Emerald & Nature (`emerald`):** Confident emerald green (`#059669`) with a deep forest sidebar (`#0b241c`).
   * **Royal Indigo (`indigo`):** Modern indigo-violet (`#4f46e5`) with a midnight-blue sidebar (`#131633`).
   * **Amber & Copper (`amber`):** Warm copper and amber palette (`#b45309`) with an anthracite sidebar (`#1c1917`).
   * **Slate & Monochrome (`slate`):** Understated graphite and slate theme (`#334155`) for maximum content focus.
3. **Corporate Design Studio (`custom` – Separate Light & Dark Configuration):**
   * **Independent Light & Dark Palettes:** Dedicated editor tabs (*Light Mode* / *Dark Mode*) expose **7 core colors** per mode (primary color, button text, page background, card surface, main text, sidebar surface, sidebar text) directly. Across **5 collapsible fine-tuning groups** (*Surfaces & Tables*, *Borders & Forms*, *Typography Nuances*, *Sidebar & Topbar* incl. dedicated topbar colors, and *Primary & Accent Nuances*), 20 additional detail tokens default to "Auto" and can be individually overridden.
   * **Starter Presets & 1-Click Dark Derivation:** Load any of the 6 curated palettes into the studio as a starting point. Dark Mode remains auto-synced until you manually adjust a dark color; at any time you can re-derive Dark Mode from Light Mode using three base moods (*Neutral Charcoal*, *Deep Slate*, *Subtly Brand-Tinted*).
   * **Combined Live Preview, 5-Point WCAG Verification & JSON Export/Import:** An embedded interactive mini-UI preview (Light, Dark, or Side by Side) plus optional live preview on the current page give instant feedback. Five real surface contrast pairs per mode (main text/card, secondary text/card, sidebar text/sidebar, button text/primary, topbar text/topbar) are evaluated against WCAG 2.1 with 1-click contrast auto-fix. Use **Export JSON** (`GET /admin/settings/appearance/export`) and **Import JSON** to transfer corporate color concepts between staging and production (`POST /admin/settings/appearance`, audit log `appearance.settings.updated`).
   * Individual users continue to control their preferred display brightness mode independently (System / Light / Dark). Print views (`@media print`) and generated compliance PDF dossiers always stay in a neutral standard print layout for document authenticity.

### 2.11 Central Standard for Procurement & Compliance PDF Dossiers
Under **Service Configuration → Procurement Configuration → Compliance PDF** (`/admin/app-procurement/blueprints?tab=pdf`, permission `can:system.settings`, backwards-compatible alias `/admin/settings?tab=procurement`), you configure the organization-wide metadata for the generated Application Procurement completion and approval PDF dossier:
* **Fixed Completeness Standard:** Every generated dossier invariably follows a uniform 10-stage audit and compliance standard at maximum detail (summary profile, intake questionnaire, stages & gates including skipped reviews with justification, checklist answers, consolidated conditions, approval table with individual quorum votes, QA test protocol, clarification loops, linked follow-up artifacts, and complete attachment index).
* **No Manual Signature Blocks:** Analog paper signature lines are omitted entirely; auditability is ensured digitally via the cryptographic SHA-256 integrity seal and timestamps.
* **Chronology & Audit Trail (Chapter 9):** The dossier automatically prints a chronological history of all status changes and phase transitions with timestamps (UTC) and acting users.
* **Centrally Configurable Metadata:**
  * **Document Title (`document_title`):** Main heading in the dossier header (default: *Application Procurement Review, Compliance & Approval Dossier*).
  * **Subtitle & Governance Reference (`document_subtitle`):** Regulatory compliance framework (default: *Audit-proof record in accordance with IT Governance, Information Security & GDPR*).
  * **Footer Text (`footer_text`):** Footer printed on every page with automatic replacement of the `{request_number}` placeholder (default: *ServiceAnker Compliance Dossier | Request: {request_number}*).
* **Audit Trail:** Changes to these settings (`POST /admin/settings/procurement-pdf`) are atomically logged in the Audit Log under `procurement.pdf_settings.updated`.

---

## 3. User, Role & Permission Management (RBAC)

### 3.1 User Management & Lifecycle
Under **Administration → Users** (`/admin/users`), you manage local user accounts:

* **Create Users:** Required fields are username, email address, first and last name, and primary role. You can assign an initial password directly or send an email invitation.
* **Reset Failed Login Counter & Unlock Accounts:** Whenever failed login or MFA attempts are recorded for an account (`failed_login_attempts > 0`) or the account is temporarily locked (`locked_until`), you can reset the counter to `0` and immediately lift an active temporary lock from both the user list (`/admin/users`) and the edit view (`/admin/users/{id}/edit`) via **"Reset Failed Attempts"** (`POST /admin/users/{id}/reset-failed-logins`, permission `can:user.manage`). This action is atomically logged in the Audit Log (`action: 'failed_logins_reset'`).
* **Unified Table Standard Across Administration (Pagination, Viewport Frame, Lean Table Footer & Fullscreen Mode):** All growing and searchable administrative tables—including User Management (`/admin/users`), Audit Trail (`/audit`, `/revisor`), and Data Import History (`/data/history`) as well as Categories, Macros, Canned Responses, Ticket Templates, Mail Accounts, CMDB API Keys, External CMDB, CMDB Templates, Procurement Blueprints, GDPR retention lists (`/admin/gdpr`), Mail Monitor (`/admin/mail`), CSAT Feedback (`/admin/csat`), and the server-side SQL-paginated Webhook Delivery Queue (`/admin/webhooks`)—use unified pagination (`Auto / 25 / 50 / 100`, or `Auto / 50 / 100 / 250 / 500` in the Audit Log), with standalone single-table views fitting the desktop viewport with a sticky header and device-local **"Auto"** sizing (fully compatible with read-only Auditor mode). Fixed configuration, master-data, and multi-tab tables (such as Roles, Dual-Control rules, Service Centers, Services, SLA Profiles, Change Templates & Deployment Types, Incident Intake Areas, LDAP, SCIM, Vulnerability Feeds, and Platform/System Settings including Worker status) share the identical lean footer bar showing the item count (updating live to *"X of Y items"* when client-side filters are active) and the same **"Fullscreen"** button. On any screen size, **"Fullscreen"** opens the slightly inset focus overlay with a sticky header, collapsible filter bar (with active filter count badge for both server and client filters), flicker-free paging, automatic fullscreen **"Auto"** sizing (without overwriting your normal-mode row count), and tab-scoped persistence until you explicitly click **"Exit fullscreen"** or press `Esc`.
* **Deactivate Accounts:** Deactivated users can no longer sign in and receive no notifications. Existing ticket assignments are preserved for audit traceability.

### 3.2 The 7 Standard ITIL Roles & Custom Roles
ServiceAnker provides 7 built-in core roles ([`App\Enums\UserRole`](../../app/Enums/UserRole.php)):

1. **Administrator (`admin`):** Full access to all system settings, users, roles, templates, and integrations.
2. **Auditor / Revisor (`revisor`):** Statutory audit and inspection mode. Full visibility into tickets, CMDB, IRM, and Audit Logs, technically blocked by middleware from making any data modifications.
3. **Teamlead (`teamlead`):** Functional and disciplinary team lead. Assigns tickets within the Service Center, adjusts priorities, handles approvals, and manages escalations.
4. **Agent (`agent`):** Operational specialist handling Incidents, Service Requests, and asset maintenance.
5. **Asset Manager (`asset_manager`):** Full-featured inventory, contract, and license manager (`isStaff() = true`) for Configuration Items (CMDB including SACM baselines, drifts, topology & external sync), IT contracts & software licenses (SAM including DIN 66399 disposal), CMDB import/export, QR code labels, discovery scanners, Go-Live transitions, and personal self-service.
6. **Approver (`approver`):** Member of the Change Advisory Board (CAB) or designated approver for Service Requests and IRM entitlements.
7. **Requester (`requester`):** End user / customer. Can report incidents, track own requests, and submit CSAT ratings.

Additional custom roles can be created under **Administration → Roles & Permissions** (`/admin/roles`) and updated later via **Edit** to adjust their name, description, and technical **Base Role**:
* **System roles remain protected:** The 7 built-in system roles keep their metadata and base role immutable.
* **Immediate effect & Service Center visibility:** Changing the base role of a custom role takes effect immediately on the next request for all assigned users (for example, switching from *Requester* or *Asset Manager* to *Agent* or *Teamlead* immediately makes assigned users selectable in Service Center and ticket assignee lists). Before saving, the dialog highlights affected users as well as any existing direct Service Center assignments when switching away from an agent-capable base role.
* **Protection for privileged base roles:** While users are assigned to a custom role, switching the base role into or out of the privileged **Administrator** or **Auditor** base roles is blocked to protect Dual Control, read-only auditor enforcement, and the minimum administrator count. Name and description remain editable, and every update is recorded in the Audit Log.
* **Assigning multiple users directly to a role (`/admin/roles` → "Users"):** Authorized administrators (`user.manage`) can use the **Users** action on any role to switch multiple active users into that role in one step via a Dual-List picker (with search and current-role filter) and inspect all current role members in the second tab. Existing memberships in custom groups are highlighted transparently per user badge and in a live impact notice—role changes remain allowed and existing group memberships are preserved (with additional notices when switching to a non-staff base role or for externally synced directory accounts). Privileged / dual-control target roles automatically create individual 4-eyes approval requests instead of applying immediately, and the minimum-two-active-administrators invariant is enforced across the entire batch.

### 3.3 Granular Permissions & Self-Lockout Protection
Each role can be assigned fine-grained permissions under `/admin/roles/{id}/permissions` (e.g., `ticket.create`, `ticket.assign`, `cmdb.manage`, `irm.admin`, `system.settings`).

For clarity, the permission matrix is organized into collapsible functional sections (`<details class="card-collapsible">`):
* **Expand / Collapse Sections:** Global buttons (*"Expand All"* / *"Collapse All"*) or clicking individual section headers keep large lists compact. State is persisted locally in the browser (`localStorage`).
* **Active Counters & Sticky Save Bar:** Each section shows how many permissions are actually active even when collapsed (pending four-eyes grant requests are clearly badged as *"Pending (4AP)"* instead of falsely checked). A sticky save bar at the bottom displays the live total of active permissions and lets you save without scrolling back down.
* **Live & Status Filtering:** Alongside text search across keys and descriptions, a status filter lets you narrow down to *All*, *Active only*, *Inactive only*, *Dual-control protected*, or *Pending dual control* while automatically expanding matching sections. Pending dual-control requests also surface directly as a counter badge on the **Roles & Permissions** sidebar link for administrators.

> **Detailed Permissions & Role Reference (`docs/en/PERMISSIONS.md`):**  
> A complete description of all **133 active permissions** across 22 functional modules, their exact technical and business purpose, and the full matrix across all system roles is documented in [`docs/en/PERMISSIONS.md`](PERMISSIONS.md) (also directly accessible in the Documentation Explorer at `/documentation/admin?doc=PERMISSIONS.md`).

> [!IMPORTANT]
> **Protection Against Administrative Self-Lockout & Dual-Control Deadlock:**  
> The platform guarantees at the service layer ([`UserService`](../../app/Services/UserService.php), [`RoleService`](../../app/Services/RoleService.php), [`ScimProvisioningService`](../../app/Services/ScimProvisioningService.php), [`LdapSyncService`](../../app/Services/LdapSyncService.php), [`IrmService`](../../app/Services/IrmService.php)) that **at least two active system administrators** (`UserService::MIN_ACTIVE_ADMINS = 2`) always remain active. In addition, seeding (`DatabaseSeeder`) creates two administrators (`admin` and `admin2`) out of the box so Dual Control approvals work immediately after installation.

### 3.4 Dual Control (4-Eyes Principle) for Critical Permissions & Privileged Roles (PAM)
For highly sensitive permissions, ServiceAnker enforces a strict technical **Dual Control (4-Eyes Principle)**:

1. **Dynamic Configuration (`/admin/roles/dual-control`):**
   * Under **Administration → Roles & Permissions → Manage Dual Control** (and via the direct *"Manage Dual Control"* link inside every role permission matrix `/admin/roles/{id}/permissions`), you can configure individually for each permission whether granting it requires Dual Control (`permissions.requires_dual_control`).
   * **Default Pre-Configuration & Permanently Protected Strict Permissions:** Alongside the permanently protected strict permissions `audit.view_ip` and **`approval.override`** (both excluded from the administrator wildcard; `approval.override` is assigned to **no** role out of the box), core administrative and infrastructure permissions (`user.manage`, `role.manage`, `system.settings`, `auth_security.manage`, `ldap.manage`, `scim.manage`, `admin.database.manage`, `mail_account.manage`, `webhook.manage`, `cmdb.external.manage`, and `system.modules.manage`) are protected by Dual Control out of the box.
   * **Override Approvals (`approval.override`):** Administrators, team leads, and process owners are **not** permitted to decide approvals assigned to other users, groups, organizational positions, or roles across tickets, Changes/CAB, procurement review gates, or IRM recertifications by default. Only roles explicitly granted `approval.override` via Technical Dual Control may issue override decisions on accessible records with a **mandatory justification** (while strictly enforcing self-approval locks, confidential Service Center isolation, multi-eye quorums, and transparent audit/UI tagging).
   * **Dual-Control-Protected Removal:** Adding Dual Control to a permission takes effect immediately. **Removing** an existing Dual Control requirement itself requires second-person review (`grant_type = 'dual_control_removal'`) by another Administrator — protection remains active until approved.
   * The configuration view includes live search and collapsible module cards; every change is atomically recorded in the Audit Log.

2. **Privileged Roles (Cascading / Inherited Dual Control):**
   * Any role containing at least one Dual-Control-protected permission is automatically flagged as a **Privileged Dual-Control Role** (`🛡️ Dual-Control Role`).
   * Adding or modifying permissions on such a privileged role automatically generates a Dual Control approval request.

3. **Privilege Escalation Protection During User Assignment:**
   * When an Administrator assigns a privileged Dual-Control role to a user in User Management (`/admin/users/{id}/edit`), the role change does **not take effect immediately**; instead, it creates an assignment request (`permission_grant_requests` with `grant_type = 'role_assignment'`).
   * The user remains in their previous role until second-person approval is granted.

4. **Review & Decision in the Dual Control Cockpit (`/admin/roles`):**
   * All pending requests (both new permission grants and privileged role assignments) are prominently listed in the cockpit.
   * A second Administrator reviews the request, enters a justification note, and either approves (`approvePermissionGrant`) or rejects (`rejectPermissionGrant`) it.
   * **Strict Self-Approval Prevention:** The requesting Administrator can never approve their own request.

### 3.5 Password Policies & Secure Reset Tokens
* Passwords are hashed via `password_hash()` using **Bcrypt** or **Argon2id**.
* Password reset requests generate single-use tokens valid for 30 minutes.
* Tokens are never stored in plaintext in the database — only as a cryptographic **SHA-256 hash**.

### 3.6 Overview of Ticket Permissions & Status Transitions by Role

The following table authoritatively documents which system role holds which permissions across the ticket lifecycle:

| Function / Action on Ticket | Permission Slug | `requester` | `approver` | `agent` | `teamlead` | `revisor` | `admin` |
| :--- | :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| **Create tickets** (Incident / Service Request) | `ticket.create` | ✅ | ✅ | ✅ | ✅ | ❌ | ✅ |
| **View own tickets** | `ticket.view.own` | ✅ | ✅ | ✅ | ✅ | ❌ | ✅ |
| **View all tickets (system-wide / Service Center)** | `ticket.view.all` | ❌ | ✅ *(read-only)* | ✅ | ✅ | ✅ *(Read-Only)* | ✅ |
| **Work on tickets & change status** | `ticket.work` | ⚠️ *(own reply / confirm / reopen only)* | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Post public comments & attachments** | *(Creator / `ticket.work`)* | ✅ *(own)* | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Read & write internal notes** | `ticket.internal_note` | ❌ | ❌ | ✅ | ✅ | ✅ *(read-only)* | ✅ |
| **Send / reply to emails from ticket** | `ticket.email.send` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Self-assign ticket ("Assign to me")** | `ticket.work` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Assign ticket to any agent** | `ticket.assign` | ❌ | ❌ | ❌ *(self-assign only)* | ✅ | ❌ | ✅ |
| **Transfer ticket to another Service Center** | `ticket.transfer` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Manually override priority / SLA** | `sla.override` | ❌ | ❌ | ❌ | ✅ | ❌ | ✅ |
| **Declare / manage Major Incident** | `major_incident.declare` / `.manage` | ❌ | ❌ | ✅ *(contribute)* | ✅ | ❌ | ✅ |
| **Use Canned Responses & 1-Click Macros** | `canned_response.use` / `macro.use` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Decide approvals (Approvals / CAB)** | `approval.decide` | ❌ | ✅ | ❌ | ✅ | ❌ | ✅ |
| **Manage status transition matrix & mode** | `system.settings` | ❌ | ❌ | ❌ | ❌ | ❌ | ✅ |

### 3.7 Interplay of Users, Roles, Groups, Service Centers and Organizational Positions

Five core governance and organizational concepts interlock closely in ServiceAnker. Changes in one area can have both direct and indirect effects on visibility, approval chains, escalations, and directory synchronization.

Under **Users & Access → Access Overview** (`/admin/access-overview`, served by `AccessGovernanceController`), you have a strictly read-only analysis cockpit (also fully available to Auditors) with direct jump links to every responsible administration screen:
* **Impact Chain & Diagnostics:** Visualizes live metrics across all five pillars and automatically detects common misconfigurations (such as Service Center team leads lacking RBAC lead permissions, active Service Centers without a team lead or agents, vacant or inactive organizational positions referenced in active workflows/blueprints/CMDB items, empty or inactive custom groups still actively referenced, LDAP mappings targeting four-eyes privileged roles or confidential/inactive Service Centers, and ineffective deputy rules).
* **Effective User Inspector (`/admin/access-overview?tab=user`):** Displays for any selected user their assigned role, base type, special flags (four-eyes privileged status, global center visibility, `approval.override`), groups, effective Service Centers including function (*Agent* / *Team Lead*) and provenance (*Manual*, *LDAP*, *SCIM*, *IRM Connector*, *Group*), organizational positions with supervisor, deputies in both directions, and direct CMDB or workflow responsibilities.
* **Usage & Impact Analysis (`/admin/access-overview?tab=impact`):** Shows all dependent users, Service Centers, ticket/change templates, procurement blueprints, LDAP mappings, CMDB responsibilities, and IRM target blueprints for any role, group, Service Center, or position before you modify or deactivate it. Compact inline links across the user, role, group, Service Center, and position screens jump directly to the selected object.
* **Confidentiality Isolation:** Confidential Service Centers outside your assigned scope remain strictly hidden for scoped viewers (anyone other than System Admins, Auditors, or holders of global Service Center visibility).

#### Impact Matrix Across All Five Pillars

| Pillar & Administration Screen | Directly Controls | Indirectly Impacts | Typical Pitfalls Before Changes |
| :--- | :--- | :--- | :--- |
| **Users** (`/admin/users`) | Account status, auth source (`local`/`ldap`/`oidc`), primary role, location, profile deputies | Ticket/Change assignments, approval & deputy chains, personally assigned CMDB devices | Deactivating an account disables active deputy rules; external accounts are updated on directory sync. |
| **Roles & 4-Eyes** (`/admin/roles`) | Granular permissions, technical base type (`base_role`), Dual Control flags | Service Center staff eligibility, four-eyes privileged status, capability for SC Team Lead actions | Switching `base_role` away from *Agent/Team Lead* removes staff eligibility in Service Centers; adding four-eyes permissions blocks automated LDAP/SCIM/OIDC mappings. |
| **Groups** (`/admin/groups`, `/admin/ldap`) | Bundled user sets (Custom Groups & LDAP Group Mappings) | Service Center memberships (`agent`/`lead`), workflow approval pools, ticket collaborations, built-in IRM connector targets | Emptying or disabling a group simultaneously affects Service Centers, active approval pools, and collaborations. |
| **Service Centers** (`/admin/service-centers`) | Tenant boundaries, confidentiality, support level (1st/2nd), Team Lead mandate (`lead`) | Record visibility, SLA escalations, SC-Lead approvals, routing, templates, mail profiles, CI routing, procurement whitelists | Under *Capability × Mandate*, a `lead` mandate only works alongside matching RBAC lead permissions; missing team leads leave SLA escalations without recipients. |
| **Organizational Positions** (`/irm/positions` or `/admin/settings/positions`) | Position staffing (primary/secondary), supervisor hierarchy, IRM target blueprints | Supervisor & position approvals, procurement gates, CMDB responsibilities, JML deltas, and (with the internal connector active) feedback into roles, groups, and Service Centers | Vacant or inactive positions break approval chains, supervisor resolution, and CMDB ownership governance. |

---

## 4. Enterprise Service Management (ESM) & Service Centers

### 4.1 Multi-Tenancy via Service Centers
Under **Service Configuration → Service Centers** (`/admin/service-centers`), you partition your organization into logical service domains (cross-domain **Custom Groups** are managed independently under **Users & Access → Groups** at `/admin/groups`, with an automatic redirect from `/admin/service-centers?tab=groups`):
* Examples: *IT Service Desk*, *Facility Management*, *Human Resources (HR)*, *Finance / Procurement*.
* Each Service Center has a technical slug, ticket code prefix (e.g., `IT`, `HR`), description, as well as confidentiality, CSAT, and AI toggles.
* **Centralized Email Configuration:** Mailboxes, sender display name, signatures, receipt confirmations, and transfer notifications are managed centrally in the Service Center's mail profile under **Administration → Email → Service Centers** (`/admin/mail?tab=center-profiles`). The Service Center overview table displays the configured mailbox and transfer notification mode directly and provides a quick link to the mail profile when authorized.
* **AI Governance & Tenant Isolation (Guardrail 6):** Using the *"Allow AI assistants for this Service Center"* toggle (`ai_enabled`), AI-powered capabilities (reply drafts, summaries, triage) can be selectively and completely disabled for privacy- or confidentiality-sensitive departments (such as HR or Executive Management).
* **Co-Requesters & "Report on Behalf Of" for End Users (`allow_requester_co_requesters`):** Per Service Center, you control whether end users (Requesters) may add additional active users as **co-requesters** or submit tickets **on behalf of** someone else. Enabled by default for regular Service Centers and disabled by default for **confidential** Service Centers (`is_confidential`) to protect privacy (authorized staff may still add co-requesters after explicit confidentiality confirmation).
* Tickets and service catalogs are scoped to their respective Service Center, protecting sensitive records (such as HR requests) from unauthorized access.

### 4.2 Team Leads, Assignment Groups & Scalable User Assignment
Within a Service Center, you manage team leads, specialized agents, and teams via a structured 4-tab modal (**Team Lead**, **Groups & LDAP**, **Direct Agents**, **Effective Agents**):
* **Service Center-Scoped Team Lead Governance (Capability × Mandate):** Global roles (e.g., `teamlead`) define the functional capability, while the actual leadership mandate is granted directly within each Service Center via the membership function (*Agent* or *Team Lead*). Outside the System Administrator role, leadership and configuration actions (such as SLA overrides, template, macro, canned response, status page, CSAT, mail monitor, major incident, problem, and procurement approvals) apply strictly in Service Centers where the user holds an active Team Lead mandate. The overview table at `/admin/service-centers` displays assigned team leads in a dedicated column and highlights active Service Centers without any team lead via a warning badge.
* **Dedicated "Team Lead" Tab & Two-Column Dual-List:** Both direct team leads and direct Service Center agents, as well as custom group memberships (managed independently under **Users & Access → Groups**, `/admin/groups`), use a two-column transfer picker: **Available** on the left with full-text search, role filter, and *"Add all visible"*; **Assigned (N)** on the right with its own search, role/email metadata, 1-click remove, and *"Remove all"*.
* **Custom & LDAP Security Groups with Role Selection:** Custom groups (with member counts and Service Center usage indicators) and LDAP security groups are managed via searchable checkbox lists; for each selected group, a dropdown sets whether members act as **Agent** or **Team Lead** in that Service Center. Additional LDAP group names can be added right inside the modal.
* **Transparent Effective Overview:** Direct assignments and group memberships stay strictly separated in storage. The read-only **Effective Agents** tab displays all resulting members live with source and role badges (*Direct* / *Group: …*, highlighted for *Team Lead*), making duplicate assignments and effective team leads immediately visible.
* **Dynamic SLA Escalation:** On approaching or actual SLA breaches, ServiceAnker automatically notifies all active team leads of the affected Service Center (honoring individual notification preferences and language settings, deduplicating when the assigned agent is also a team lead; if no active team lead is configured, the transfer notification address of the Service Center's mail profile serves as an optional fallback).
* Agents can belong to multiple groups; when editing a group, all current members are preloaded and can also be cleared completely if required.

### 4.3 Decommissioning Service Centers
When a Service Center must be retired or merged, ServiceAnker provides a guided **Decommissioning Wizard** (`DecommissionServiceCenterDto`):
1. **Open Item Check:** The system checks all active tickets, CIs, and workflows.
2. **Transfer Target:** Select a destination Service Center for existing tickets.
3. **Archival:** After successful transfer, the Service Center is marked as decommissioned and blocked for new requests.

---

## 5. Service Catalog & Template Management

### 5.1 Ticket Templates for Incidents, Service Requests & Changes
Under **Service Configuration → Ticket Templates** (`/admin/templates`), you create and maintain standardized templates:
* Pre-population of title, default descriptions/checklists, ticket type, category, priority, and estimated effort.
* **Self-Service Portal Availability:** Use *"Offer in Self-Service Portal"* to control whether end users (Requesters) can order the service from the Service Catalog. When disabled, the template remains visible only internally to IT Agents.
* **Controlled Workflow & Approvals:** Enabling *"Enable Controlled Workflow / Approval Process"* unlocks the visual workflow builder for multi-stage DAG chains with approvals, dependent child tickets, sub-tasks, and automated webhooks:
  * **Approver Sources (`WorkflowApproverSource`):**
    * *Role:* Approval by a defined system or custom role (e.g., `approver`, `teamlead`, CAB).
    * *User:* Direct assignment to a specific individual, optionally with an explicit **Step Deputy** who is immediately authorized to decide.
    * *IRM Position:* Assignment to an organizational position from Identity & Rights Management (e.g., *"Head of IT"*, *"Data Protection Officer"*). Any currently active holder of that position (as well as their registered deputies) may approve.
    * *Permission Group (Custom Group):* Assignment to a custom group configured in ServiceAnker; all members of the group are authorized to decide.
    * *LDAP Group:* Assignment to a security group synced from the directory service (e.g., `SG-IT-Approvers`).
    * *CI Data Owner:* Dynamic assignment based on the Configuration Item selected on the ticket.
    * *Supervisor (Manager):* Dynamic assignment to the Requester's direct manager.
    * *Responsible Service Center Team Lead:* Dynamic assignment to all active team leads of the Service Center responsible for the ticket (including automatic profile deputy resolution and self-approval blocking).
  * **Deputies & Auditability:** Alongside step-level deputies, personal approvers automatically leverage profile-based deputies (`/profile/deputies`). For delegated decisions, the actual acting user is immutably stored in `decided_by_user_id` and recorded in the Audit Log. If no custom steps are defined, standard role-based approval applies automatically.
* **CSAT Customer Satisfaction Survey:** Enables automatic dispatch of a satisfaction survey strictly to the primary requester after resolution confirmation.
* **Co-Requesters & "On Behalf Of" per Template:** Two dedicated switches — *"Allow additional requesters (co-requesters)"* (`allow_co_requesters`) and *"Allow end users to submit on behalf of others"* (`allow_on_behalf_of`) — control whether end users may add co-requesters or order the template on someone else's behalf (enabled by default; disable for sensitive personal requests while staff remain able to log tickets on behalf of users).
* **Deadlines & SLA Monitoring:** The *"Enable Deadlines & SLA Monitoring"* switch (default: enabled) controls whether response and resolution deadlines are calculated and monitored for tickets created from this template. Disabling it creates SLA-exempt tickets (`is_sla_exempt = 1`) that are excluded from the SLA monitor and treated neutrally in SLA compliance metrics, avoiding false alarms on purely informational or non-time-critical requests. Applies to all template types (Service Request, Incident, and Change templates). Changes take effect on newly created tickets only (snapshot principle).
* **Default Service Center:** Predefined target routing to the responsible Service Center.
* **Automatic Sub-Tasks:** Each template can include predefined sub-tasks (checklists including responsible group) that are automatically generated when a ticket is created from the template.

### 5.2 Dynamic Service Catalog Forms & JSON Schema Validation
Structured forms can be defined in the Service Catalog for specific requests (e.g., *"New Workstation"*, *"Request Software License"*):
* **Field Types:** Text input, textarea, dropdown select, checkbox, date picker, file upload, CMDB CI selector, and derived attributes.
* **Unified Form & Workflow Builder:** Custom fields and workflow steps share a consistent structure (*Label*, *Key*, *Type*). Typing a label automatically suggests the technical key.
* **Conditional Visibility & Workflow Dependencies:** Both custom fields (`depends_on`) and workflow steps (conditional execution) let you pick dependencies comfortably from a dropdown of already defined custom fields.
* **Required Fields & Validation:** Field definitions are stored as a JSON schema. Upon submission, [`ServiceCatalogValidator`](../../app/Services/ServiceCatalogValidator.php) validates all inputs server-side against the schema.

### 5.3 Central Category Management & Many-to-Many Service Center Assignment
Under **Service Configuration → Categories** (`/admin/categories`, managed via `CategoryController`), you maintain the unified category master list for tickets and Knowledge Base articles:
* **Central Maintenance & Naming Consistency:** Categories are defined with a name, unique slug, optional description, icon, and color badge — preventing typos and taxonomy sprawl during ticket intake.
* **Many-to-Many (n:m) Service Center Mapping:** A category can be assigned flexibly to one or more Service Centers (e.g., IT and Facilities can share *"Workplace & Ergonomics"*).
* **Global Categories (`is_global`):** Cross-cutting topics (*"General Inquiry"*, *"Feedback"*) can be marked global so they are automatically available in every Service Center.
* **Cascading Form Dropdowns:** When an Administrator creates a template (`/admin/templates`) or a user selects a Service Center on the incident form (`/tickets/create-incident`), the category dropdown dynamically filters to categories valid for that Service Center (plus global categories).
* **Scopes:** Categories can be enabled granularly for Tickets (Incidents & Service Requests), the Knowledge Base (KB), or both.
* **Auditability & Lifecycle:** Every creation, edit, deactivation, and deletion is atomically logged in the Audit Log (`entity_type = 'category'`). Obsolete categories can be deactivated so historical tickets stay intact while new tickets can no longer select them.

### 5.4 CMDB CI Type Templates, Custom Asset Types, Numbering Schemes & Attribute Definitions
Under **CMDB → CMDB Templates** (`/admin/cmdb/templates`), you manage both the 6 built-in standard asset types and **any number of custom asset types** (e.g., *Printer*, *Smartphone*, *Monitor*, *UPS*), including **automatic numbering schemes** and custom attributes:
* **Overview of All Asset Types:** Displays all 6 built-in types (`server`, `workstation`, `network`, `software`, `cloud_service`, `database`, protected as *Standard*) alongside all custom asset types (*Custom*), including icon, configured CI number and asset tag schemes (with next-number preview, lock indicator, and shared-counter badge), and defined custom fields.
* **Create, Edit & Delete Custom Asset Types:**
  * Use *"+ New Asset Type"* (`/admin/cmdb/templates/create`) to create a new custom asset type with display name, automatically derived (and editable before saving) technical key (slug), SVG icon (with live preview), numbering schemes, and structured custom fields. Existing keys are strictly protected against accidental overwriting during creation.
  * Use *"Edit Template"* (`/admin/cmdb/templates/{type}`) to maintain numbering schemes and custom fields for any type; for custom asset types, you can also update the display name and icon (the technical key remains immutable to protect references).
  * Unused custom asset types without assigned inventory items can be deleted directly from the overview (`POST /admin/cmdb/templates/{type}/delete`, fully audited). Standard types and custom types currently referenced by CIs are protected from deletion.
* **Automatic Numbering Schemes (CI Number & Asset Tag):**
  * **Placeholders & Syntax:** Supports `{JJ}`/`{YY}` (2-digit year), `{JJJJ}`/`{YYYY}` (4-digit year), `{MM}` (month), `{TT}`/`{DD}` (day), and exactly one contiguous `#` sequence (`1–10` digits, e.g., `CI-SRV-{JJ}####` → `CI-SRV-260001`). Overflows expand cleanly (e.g., `9999` → `10000`), bounded by the column limit (CI number max. 32 chars, asset tag max. 60 chars). All 6 standard types ship with yearly default CI number patterns; asset tag patterns are optional (opt-in).
  * **Persistent Counters, Reset & Start Value:** Each scheme uses a persistent sequence counter (deleted numbers are never reused; collisions with existing manual numbers are automatically skipped). Counter resets are configurable per scheme (*Never*, *Yearly* with year placeholder, *Monthly* with year and month placeholders); the next counter value can be adjusted directly in the template form (fully audited).
  * **Shared Inventory Counter Circle:** For asset tags, you can choose per type (both standard and custom types) between a *Per-Type Counter* and a *Shared Inventory Counter Circle*. Participating CI types share their reset mode and sequence counter centrally and are listed transparently in the template form.
  * **Override Lock & Automated Channels:** Each field can allow or lock manual overrides on creation. All 5 internal creation channels (Web UI, CSV Import, Discovery API, Application Procurement, Vulnerability Scanner) automatically apply the configured CI number schemes whenever no number is supplied (external CMDB sync connectors retain their external IDs); automated asset tag assignment on non-UI channels is controlled per template via a dedicated toggle.
* **Custom Field Examples:**
  * Server: CPU cores, RAM (GB), IP address, Operating System, Virtual Machine.
  * Workstation: Model, Monitor count, Docking station, Keyboard layout.
  * Software: Version, License model, Validity period.
  * Network: Model/Series, Port count, Management VLAN, Firmware version.
  * Cloud Service: Cloud provider, Region, Tenant ID, Service tier.
  * Database: DB engine, Version, Port, Backup retention period.
  * Custom asset types (e.g., Printer, Smartphone, Monitor, UPS): Toner model, IMEI, screen diagonal, battery replacement date.

### 5.5 Deployment Types for Change Management
Under **Service Configuration → Change Configuration** (`/admin/change-templates`, `ChangeTemplateController` & `DeploymentTypeController`), a unified two-tab interface manages both **Change Templates** (`?tab=templates`) and **Deployment Types** (`?tab=deployment-types`, redirected from `/admin/change-deployment-types`). For template-based Changes, the template's risk level, approval requirement, and workflow take precedence (pre-authorized Standard Changes remain approval-free); the risk and CAB parameters of a Deployment Type serve as the fallback for free-form Changes created without a template.

### 5.6 Standardized ITIL Ticket Numbering Schema
All records in ServiceAnker receive daily sequential, atomically generated numbers following a uniform schema (`PREFIX#YYYY-MM-DD-seq`):
* **Service Requests:** `SRQ#YYYY-MM-DD-seq` (e.g., `SRQ#2026-10-27-0001`)
* **Incidents:** `INC#YYYY-MM-DD-seq` (e.g., `INC#2026-10-27-0001`)
* **Changes:** `CHG#YYYY-MM-DD-seq` (e.g., `CHG#2026-10-27-0001`)
* **IRM Orders (Permissions & Recertification):** `IRM#YYYY-MM-DD-seq` (e.g., `IRM#2026-10-27-0001`)
* **Problems:** `PRB#YYYY-MM-DD-seq` (e.g., `PRB#2026-10-27-0001`)

The sequence counter increments automatically per prefix on the same calendar day (`0001`, `0002`, etc.) and resets to `0001` at the start of each new day. The email ingest engine (`ImapIngestService`) reliably matches incoming replies via subject tags in both the new schema and legacy ticket formats.

### 5.7 Canned Responses & 1-Click Action Macros
To speed up recurring inquiries and standard workflows, ServiceAnker provides two tightly integrated automation tools:
* **Module Control:** The `canned_responses_macros` module (`SystemModule::CANNED_RESPONSES_MACROS`) can be enabled or disabled under **Administration → System Settings → Modules & Features** (`/admin/settings?tab=modules`) via Dual Control or via `.env` (`MODULE_CANNED_RESPONSES_MACROS_ENABLED=true|false`).
* **Managing Canned Responses (`CannedResponseAdminController`, `/admin/canned-responses`):**
  * Administrators maintain global and Service-Center-specific canned responses; Teamleads (`teamlead`) manage templates for their assigned Service Centers.
  * Each canned response supports a category, an optional slash shortcut (e.g., `/pwdreset`, `/asklogs`), and dynamic placeholders (`{{requester.name}}`, `{{requester.first_name}}`, `{{ticket.number}}`, `{{ticket.title}}`, `{{ticket.service_center}}`, `{{agent.name}}`, `{{date.today}}`; backward-compatible aliases such as `{{requester_name}}`, `{{ticket_number}}`, `{{agent_name}}`, and `{{service_center.name}}` are also resolved).
* **Managing 1-Click Action Macros (`MacroAdminController`, `/admin/macros`):**
  * The macro modal also provides a collapsible placeholder picker to insert variables with one click into comment, email, or resolution fields.
  * A macro bundles 1..n ordered action steps (`MacroActionType`):
    1. `set_status`: Change ticket status (including `TicketStateMachine` validation and optional resolution summary).
    2. `assign_user`: Assign ticket to the executing agent (`current_user`), to a specific user, or unassign.
    3. `set_priority`: Adjust Impact/Urgency or Priority (`P1`–`P4`) with automatic Net SLA recalculation.
    4. `add_comment`: Insert a public comment or internal note (free text or linked canned response with placeholder resolution).
    5. `send_email`: Send an outbound email with resolved placeholders to the Requester or third parties.
    6. `transfer_service_center`: Transfer the ticket to another Service Center.
  * All steps of a macro execute within a single atomic database transaction and are logged in the Audit Log as `macro_executed`.

### 5.8 Procurement Blueprints & Workflow Designer (Software Onboarding)
Under **Service Configuration → Procurement Blueprints** (`/admin/app-procurement/blueprints`, `AppProcurementBlueprintController`, permission `procurement.blueprint.manage`), you manage process templates for collaborative software and cloud onboarding:
* **Blueprint Overview & Cloning:** Lists all active and inactive blueprints (e.g., *Standard SaaS/Cloud Procurement*, *On-Premise Business Application*, *AI System under EU AI Act*). Clicking **"Clone"** duplicates any existing blueprint as a new draft in one click for rapid variant authoring.
* **Dual Editor Mode (Visual vs. JSON Editor):** The mode switcher in the header seamlessly toggles between the **Visual Blueprint Designer** and the **{ } JSON Editor** (`public/assets/js/modules/procurement_blueprint_designer.js`). The JSON editor lets you edit, copy, and format the entire process template structure (stages, review gates, dependencies, governance/intake questions, and PDF delivery) directly with automatic syntax checking and validation safeguards before saving or switching back.
* **Base Configuration & Inventory Defaults:**
  * **Lead Default Service Center (`default_service_center_id`):** Mandatory field pre-populating the coordinating Service Center responsible for initial triage and process coordination.
  * **Allowed Service Centers (Requester Whitelist, `allowed_service_center_ids_json`):** Checkbox matrix of all active Service Centers (including *"Select All"* and *"Invert Selection"* quick actions) defining which Service Centers may be chosen for this blueprint. The default Service Center dropdown stays dynamically synchronized with checked boxes; at least one Service Center must always remain allowed.
  * **Default Inventory CI Type (`default_ci_type`):** Default CI class (`CiType`: e.g., `cloud_service` for SaaS, `software` or `server` for On-Premise, `database`, `workstation`, `network`) pre-selected on the request form and used as the target CI class during Go-Live transition.
  * **SLA Configuration, Target Deadlines & Escalation:**
    * **Overall Target Lead Time (`target_completion_days`):** Defines the desired end-to-end processing duration of the procurement request in days.
    * **Net SLA Profile (`sla_profile_id`):** Links to a central SLA profile (business hours Mon–Fri, working time windows, and regional holiday calendar via `SlaCalculatorService`). Without an assigned profile, calendar days (24/7) apply.
    * **Gate-Specific Target Durations (`target_duration_days` / `sla_target_minutes`):** Individual turnaround target per review gate in days or minutes.
    * **Multi-Level Escalation Rules (`escalation_config`):** Automated alerting at 80% (warning), 100% (SLA breach), and +2 days overdue (critical escalation) via the periodic background worker (`cli/cron_procurement_sla_check.php`).
* **Part A – Responsibilities, Scope & Budget (Step 2 Builder, `governance_form_schema`):** Visual form builder for Step 2 of the request wizard.
  * The 4 core governance role fields (*Lead Service Center* `service_center_id`, *Application / Business Owner* `business_owner`, *Functional Administration* `functional_admin`, and *Technical Administration* `technical_owner`, defined in `AppProcurementBlueprintService::PERMANENT_GOVERNANCE_KEYS`) are permanently locked as mandatory active fields (remove, disable, and required toggles are locked). This guarantees that these roles are always available as dynamic gate assignees across all downstream stages.
  * The remaining 4 standard commercial fields (*User Count*, *Cost Center*, *One-Time Costs*, *Recurring Annual Costs*) can be customized individually (label, help text, placeholder, required yes/no, or visibility active/inactive) or removed completely from Step 2 via **"Remove"**. Removed standard fields can be restored with their original configuration at any time via the dynamic **"+ Re-add Standard Field"** dropdown. Standard fields that are inactive or not marked required do not block submission.
  * Unlimited custom governance and budget fields (e.g., WBS/project account, internal billing unit, operating model details, target dates) can be added (text, textarea, number, date, or dynamic select fields backed by IRM positions, roles, users, or Service Centers).
* **Part B – Functional & Regulatory Intake Questionnaire (`intake_form_schema`):** Visual form builder for baseline and compliance intake questions (label, field key, type such as text, textarea, number, date, or select, help text, conditional visibility via inline condition builder, required flag).
  * **Conditional Visibility (`depends_on`):** Structured inline builder supporting single rules as well as combined **AND/OR rule groups (`match: all | any`)** (field selector, operator, context-sensitive comparison value with live rule preview) to show follow-up questions conditionally.
  * **Dynamic Master-Data Select Lists:** For *Select* fields, in addition to static key-value options, you can bind directly to a dynamic data source:
    * 🏛️ **Organizational Positions (IRM):** Automatically populates the request dropdown with active positions.
    * 👥 **System Roles:** Offers all configured user roles.
    * 👤 **Active Users:** Allows choosing from all active employees.
* **Part C – Stages & Review Gates (DAG Designer):**
  * **Color-Coded Card Borders, Collapsibility & Sticky Outline:**
    * **Cyclic Stage & Gate Accent Borders:** Stage cards feature a `5px` left color border in a 4-color cycle (primary, purple, green, amber), while review gates inside each stage alternate a `4px` left border (stage accent color vs. neutral contrast tone).
    * **Collapsible Steps 2 & 3, Stages & Gates:** Collapse controls on Step 2 (*Governance & Budget*), Step 3 (*Intake Questionnaire*), individual stages, and gates — plus global *"Collapse All / Expand All"* buttons — condense large blueprints into compact headers without losing inputs or configuration.
    * **Sticky Structure Outline on the Right:** On desktop screens (`>= 1201px`), a compact outline stays pinned alongside the Visual Designer, live-mirroring all sections (1–5), stages, and gates with matching color dots as you type, tracking your current position via scrollspy and focus tracking, smooth-scrolling on click (auto-expanding collapsed targets), and providing a quick **"Save"** button in its action footer (collapses above the designer on viewports `<= 1200px`; automatically hidden in JSON Editor mode).
  * **Configurable Stage 0 Triage (`stage_0_triage`):** Initial triage (*Stage 0: Triage & Role Acceptance* with `gate_triage_sc` and the 3 role acceptance gates `gate_acceptance_business_owner`, `gate_acceptance_functional_admin`, `gate_acceptance_technical_owner`) is no longer a hidden pre-process — it appears as a standard first stage in the designer and can be customized freely (custom questions, SLAs, quorums, conditions, or partial/complete removal for fast-track blueprints via `custom_stages_include_triage`). Clicking **"Insert Template: Standard Triage Stage"** restores the default triage stage in one click at any time.
  * Unlimited stages (e.g., *Triage*, *Architecture*, *Security & Compliance*, *Purchasing*, *Go-Live*) freely reorderable via arrow buttons (**▲ / ▼**); add buttons for new stages, gates, checklist questions, and test cases sit consistently at the bottom of each list as subtle insertion zones and automatically focus the newly added input.
  * Ergonomic column layout (Department / Gate Title before Gate Key).
  * **Ergonomic DAG Dependencies (`depends_on_gate_keys`):**
    * Each gate includes a clear DAG dependency bar with a status badge (`🟢 Start Gate` or `N Predecessor Gates`) and interactive chips (showing stage prefix, gate title, key, and quick removal via `×`).
    * **Stage-Grouped Selection Modal with Full-Text Filter:** Clicking *"⚙️ Select / Edit Predecessors"* opens a modal grouping all gates by stage, distinguishing prior stages, parallel gates, and later stages, visually flagging cycles, and offering quick actions (*"All from Prior Stages"*, *"Clear Selection"*, stage presets).
    * **Interactive DAG Flowchart:** Above the stages, clicking *"🗺️ Visualize DAG Flow Graph"* displays a horizontal flowchart rendering stages, parallel gates, DAG edges, and automatic cycle detection live.
  * **Quorum & Dual Control (`required_approvals_count`):** Configures how many independent approval votes are required per gate (e.g., 2 votes for the Information Security gate).
  * **Target SLA Time per Gate (`sla_target_minutes`):** Defines the target processing time for the responsible department.
  * **Ergonomic & Dynamic Assignee Selection (`assignee_type`):** Dynamically controls `assignee_value` based on `assignee_type`:
    * Role (`role`): Dropdown of all system roles (`admin`, `teamlead`, `agent`, `approver`, `revisor`).
    * Service Center (`service_center`): Dropdown of all active Service Centers.
    * Organizational Position (`position`): Dropdown of all IRM positions including code.
    * User (`user`): Dropdown of all active users.
    * Requester (`requester`): Dynamic assignment directly to the submitting Requester (e.g., for acceptance sign-offs, data-protection acknowledgments, or follow-up uploads; the general self-approval block is explicitly lifted when a gate is intentionally assigned to the Requester).
    * **Dynamic Request Roles (`business_owner`, `functional_admin`, `technical_owner`):** Any gate across any stage can be dynamically assigned to the *Business Owner*, *Functional Administrator*, or *Technical Administrator* selected on the request. Upon submission and draft updates, ServiceAnker automatically resolves these references to the IRM position, role, or person entered in the request.
  * **Advanced Gate Condition Builder (`condition`):** Each gate features a guided inline condition builder supporting **AND/OR rule groups (`match: all | any`)** and references to request master data, governance fields, intake questions, **and review outcomes of upstream gates (`gate.<gate_key>.<field_key>` or `gate.<gate_key>.status`)**. When a condition references an upstream gate that has not yet been decided at request creation, the dependent gate starts in status `LOCKED` (*Deferred Evaluation*) and is evaluated automatically as soon as the upstream gate is decided (transitioning to either `PENDING` or `SKIPPED_BY_CONDITION`).
  * **Automatic Gate Approval (`auto_approve_condition`):** Optional second condition builder per gate (*"Auto-approve gate when condition is met"*). Once all predecessor gates are complete and the auto-approval rule matches (e.g., `estimated_annual_cost <= 1000`), the gate is automatically set to `APPROVED` with a system note and recorded in the Audit Log (`procurement.gate.auto_approved`).
  * **Gate-Specific Checklists, Preferred & Mandatory Document Categories (`required_document_categories`):** Dedicated form designer per gate supporting select, textarea, text, and date (`date`) fields, pre-selection of recommended document categories (`preferred_document_categories`), and enforcement of **mandatory evidence documents (`required_document_categories`)**. Approving the gate is blocked server-side until at least one file has been uploaded for every required category.
  * **Standard Test Cases & Test Matrix (`default_test_cases`):** Any review gate (especially in test and QA stages) can be preconfigured with arbitrary test rows (*Feature / Test Case* and *Expected Behavior*). When a new procurement request is created from the blueprint, these test cases automatically populate the gate's test matrix so testers can immediately execute, rate, and attach screenshot evidence for standardized checks. Existing or custom blueprints can be retrofitted with the full Stage 3 — including all three test gates (`test_technical`, `test_functional_integration`, `test_functional_features`) and standard test cases — in one click via **"Insert Standard Test Stage"**.
* **Part D – Completion, Go-Live Transition & Notifications (`completion_recipients`, `transition_config`):**
  * **Configurable Go-Live Transition (`pdf_config['transition_config']`):** In Section 5 of the Blueprint Designer, you configure per target artifact (*CMDB Configuration Item `CI#`*, *SAM Contract `CTR#`*, *Software License Pool*, and *Rollout Change `CHG#`*) whether it is pre-selected by default (`default`) or **mandatory (`required`)** for completion in the Go-Live Transition Cockpit. Mandatory artifacts are locked on in the Go-Live form and enforced server-side.
  * **Recipient List (`completion_recipients` / `notification_recipients`):** Email addresses (e.g., Purchasing, Executive Management, Controlling) that automatically receive the final PDF dossier as an email attachment upon full approval and are notified of completion.
  * **Asynchronous Email Workflow:** Automatic notifications on gate activation/assignment, reviewer clarifications, requester replies, approvals, and rejections via the asynchronous ServiceAnker mail queue while respecting user notification preferences.
  * **Standardized PDF Dossier:** Dossier scope is standardized organization-wide at maximum detail; document title, subtitle, and footers are maintained centrally under **Administration → System Settings → Procurement & Compliance PDF**.
* **Operational Gate Assignment, Delegation & Permission (`procurement.gate.assign`):**
  Review gates are initially assigned per blueprint. For vacations, cover arrangements, or shifting responsibilities, assigned reviewers can delegate their active gate themselves. Elevated roles (`admin`, `teamlead` with `procurement.gate.assign` or `procurement.manage`) can reassign any open gate directly in the procurement dossier (`/app-procurement/{id}`) via **"Assign / Delegate"** to other IRM positions, roles, Service Centers, or specific users. Every change is logged immutably in the Audit Log (`procurement.gate.reassigned`) and the request timeline.
* **Restarting a Rejected Request with Intake Carry-Over:**
  If a procurement request is rejected by a review gate (`status = rejected`), Administrators and Procurement Managers (`procurement.manage`) can click **"Start New Request from Template"** directly inside the dossier to launch a new draft on behalf of the original requester (`POST /app-procurement/{id}/restart`). All intake data, responsibilities, and general attachments are carried over atomically; the new draft shows the requester the official rejection rationale from the predecessor while linking both records traceably via `replaces_procurement_id`.

---

## 6. SLA Profiles, Priority Matrix & Holiday Calendar

### 6.1 Net SLA Profiles & Business Hours (Mon-Fri)
Under **Service Configuration → SLAs & Deadlines** (`/admin/sla`), you manage Service Level Agreements:
* **Deadlines by Priority:** Define maximum response time (*First Response*) and resolution time (*Resolution Time*) in minutes for P1 (Critical) through P4 (Low).
* **Business Hours Calendar:** Define working hours (e.g., Mon–Fri 08:00–17:00). SLA clocks pause outside configured business hours.
* **24/7 Support:** Enable a round-the-clock profile for mission-critical systems.

### 6.2 Calculating the Priority Matrix (Impact × Urgency)
ServiceAnker calculates ticket priority automatically using the ITIL matrix:
$$\text{Priority} = f(\text{Impact}, \text{Urgency})$$

Under `/admin/sla`, the matrix can be customized to organizational policies if needed:

| Impact \ Urgency | High | Medium | Low |
| :--- | :--- | :--- | :--- |
| **High** | P1 - Critical | P2 - High | P3 - Medium |
| **Medium** | P2 - High | P3 - Medium | P4 - Low |
| **Low** | P3 - Medium | P4 - Low | P4 - Low |

### 6.3 Holiday Calendar & Pause Compensation
* **Manage Holidays:** Enter public holidays under `/admin/sla/holidays`. On these dates, SLA timers are paused automatically.
* **Dynamic Pause Compensation:** Whenever a ticket is in status `pending_customer` (Pending Customer) or `pending_vendor` (Pending Vendor), SLA elapsed time stops automatically (`sla_pauses`). The due date (`due_at`) is automatically extended by the exact pause duration.

### 6.4 Dynamic Routing & Dispatching Rules
Under **Service Configuration → Ticket Routing** (`/admin/routing`), managed by `RoutingRuleController` and `RoutingRuleService`, you define event-driven dispatching and routing rules:
* Filter by ticket category, keywords, or Service Catalog items.
* Automatically assign tickets to target Service Centers and agents.
* Automatically create parallel sub-tasks for cross-functional fulfillment workflows.
* Example: *If Category = "Network" and Impact = "High", automatically route to Service Center "Infrastructure" and create sub-task "Check switch port" for group "NetOps".*

---

## 7. CMDB & Asset Administration

### 7.1 Configuring CI Classes & Attributes
In the CMDB (`/cmdb`), you manage your IT infrastructure:
* Configuration Items (CIs) are tracked with status (*Operational*, *Maintenance*, *In Stock*, *Decommissioned*), criticality, serial number, location, and organizational position.
* Relationships (`runs_on`, `depends_on`, `backup_of`) let you visualize dependency trees and run impact analyses prior to Changes.

### 7.2 Asset Labels & QR Code Printing
* For every asset, a barcode/QR code label can be generated at `/cmdb/{id}/label`.
* The label includes the asset tag, serial number, and a QR code for mobile inventory scans with smartphones or barcode scanners.

### 7.3 Auto-Discovery API Keys & Scan Agent Security
For automated network scanners, discovery, and SBOM ingest agents:
* Generate dedicated tokens under **CMDB → API Keys** (`/admin/cmdb/api-keys`, `CmdbApiKeyController`).
* Tokens are stored solely as cryptographic hashes and can be scoped to specific **endpoints** (*CMDB Discovery* and/or *SBOM Upload*), **asset types**, **locations**, and **CI number prefixes** (principle of least privilege).
* Scan agents submit inventory payloads via `POST /api/v1/cmdb/ingest` (`CmdbDiscoveryApiController`) or SBOMs via `POST /api/v1/cmdb/sbom/ingest` / `POST /api/v1/cmdb/cis/{id}/sbom` while strictly enforcing the configured key scopes.

### 7.4 Service Configuration Management (SACM)
Under `/cmdb/baselines`, `/cmdb/drifts`, and `/cmdb/health`, Administrators and Configuration Managers govern logical integrity and target configurations:
* **Configuration Baselines (`/cmdb/baselines`):** Freeze verified target configurations for business-critical IT services, including snapshot archiving and status lifecycle (`Draft` &rarr; `Active` &rarr; `Superseded`). Perform visual target-vs-actual comparisons at `/cmdb/baselines/{id}/diff`.
* **Drift Cockpit (`/cmdb/drifts`):** Gradual configuration drift or unauthorized changes detected by discovery scans are automatically recorded as drifts. Users with `cmdb.drift_manage` can accept new values as the updated target baseline or revert the CI to its expected value.
* **Interactive Topology & Blast Radius (`/cmdb/{id}/topology`):** Native SVG diagrams visualize cascading outage impacts and directly list endangered business services.
* **Configuration Health & Policies (`/cmdb/health`):** Configurable policy ruleset with 10 check types (missing owners, inactive owners or vacant positions, missing relationships, missing maintenance contracts, stale records, missing core or custom template fields, missing approved baselines, open configuration drifts, unclassified access control status, and exposed/high-criticality CIs lacking safeguards). Pre-installed default rules can be edited (name, severity, multi-device-type filter, CI status filter, parameters) and disabled; custom rules can be freely created and deleted. Decommissioned CIs are always excluded; rule and CI updates trigger immediate evaluation in addition to periodic full audits via `cli/cron_sacm_policy_audit.php`. Read-only access is granted via `cmdb.view`, while rule management and manual audit runs require `cmdb.policy_manage` (assigned by default to Admin, Teamlead, and Asset Manager).
* **Change Attribute Synchronization:** CI attribute updates planned inside Change tickets (`ci_change_attributes`) are automatically and atomically written back into the CMDB upon Change completion.

### 7.5 External CMDB Connectors & i-doit Federation
Under **CMDB → External CMDB** (`/admin/cmdb/external`, managed via `ExternalCmdbController`), you configure bidirectional integrations with external asset management and documentation platforms:
* **System Integration & Providers:** Supports i-doit via JSON-RPC 2.0 API (`src/jsonrpc.php`) with encrypted API key storage and an interactive 1-click connection test.
* **Webhook Security:** Inbound push triggers to `POST /api/cmdb/external/webhook` are authenticated per connector strictly via the AES-256-GCM-encrypted webhook secret using `HMAC-SHA256("<timestamp>.<body>")` (`X-Webhook-Signature` or `X-Hub-Signature-256`) together with the mandatory `X-Webhook-Timestamp` header (±300 s window) and an atomic replay cache; unsigned requests or replayed signatures are rejected with HTTP 401.
* **Inbound Synchronization (Shadow Cache):** Automated import and continuous sync of external CIs into the local `configuration_items` table (`external_source`, `external_id`). Synced CIs include deep links (*"Open in i-doit"*) and are immediately available across tickets, templates, and Changes.
* **Outbound Write-Back:** Upon Change completion (`CiChangeExecutionService`) or status changes, updated attribute values are queued asynchronously and pushed back to the source system (`cli/worker_cmdb_sync_queue.php`).
* **Conflict Management:** Detects concurrent modifications with guided resolution (`/admin/cmdb/external/conflicts`) — choose whether ServiceAnker wins (*Local wins*), the source system wins (*Remote wins*), or the conflict is ignored.

---

## 8. Identity & Rights Management (IRM) Administration

### 8.1 Target Systems (CMDB CIs) & Actual-State Import (`TargetSystemImportController`)
In ServiceAnker, CMDB Configuration Items (`/cmdb`, e.g., *Active Directory*, *SAP ERP*, *Salesforce*, *GitHub Enterprise*) act directly as IRM target systems:
* **Entitlement Objects & Connectors on the CI:** In the CI detail view (`/cmdb/{id}`), directly bound IRM provisioning connectors are displayed read-only with a direct link to IRM, while the available roles, groups, and system privileges are maintained centrally in the entitlement catalog.
* **Actual-State Import, Editable Mapping Templates & ServiceAnker Live Snapshot (`/irm/actual-entitlements`, `/irm/actual-entitlements/templates`):** Using `TargetSystemImportController`, import CSV exports of actual entitlement assignments from target systems; existing column mapping templates can be edited or deleted directly from the list. Once the built-in ServiceAnker system connector is bound to a CMDB CI, system administrators can additionally capture a **Live Actual Snapshot directly from ServiceAnker** without CSV export/import (configurable scope: RBAC roles including privileged/dual-control roles, Service Center memberships including confidential centers, custom groups, and optionally inactive users).

### 8.2 Entitlement Catalog, Provisioning Connectors, Organizational Positions & Access Requests
* **Entitlements (`EntitlementController`, `/irm/entitlements`):** Maintain and edit individual roles, groups, or system privileges (e.g., *SAP_FI_ACCOUNTANT*, *AD_VPN_ACCESS*) including criticality, provisioning method (*Manual Task*, *LDAP/AD Group*, *REST Webhook*, *ServiceAnker (Built-in)*), and optional assignment of a provisioning connector. For *ServiceAnker (Built-in)*, system administrators get a structured target selector (all RBAC roles including dual-control roles labeled `[Dual Control]`, active Service Centers as Agent/Team Lead, and active custom groups) plus a **1-click catalog sync** (*"Import Missing ServiceAnker Entitlements"*) to idempotently create all missing ServiceAnker targets on the bound CI.
* **Application Provisioning Connectors (`ProvisioningConnectorController`, `/irm/entitlements/connectors`):** Central management of webhook connectors bound to specific applications (CIs) or global middleware endpoints (`POST`/`PUT`/`PATCH`, authentication via *Bearer*, *API Key Header*, or *HMAC-SHA256* with encrypted secrets, SSRF/TLS protection, anti-credential-rebinding on URL changes, and live connection tests) alongside the built-in, non-deletable **ServiceAnker system connector** (`ServiceAnker (Built-in)`). It starts inactive, requires a concrete CMDB CI binding before activation, runs directly in-process without HTTP loopback or tokens, includes an internal configuration/target self-test as well as the 1-click catalog sync, and can be configured, toggled, synced, or tested exclusively by system administrators (`admin`). When granting (`GRANT`) privileged or dual-control roles (`admin`, `revisor`, dual-control roles), the connector never changes the user's role directly (unless the user already holds that exact role idempotently); instead, it creates or links a dual-control role assignment request under `/admin/roles` (queue status *Awaiting 4-Eyes Approval*) whose approval or rejection atomically updates both the queue job and the user entitlement. Revoking (`REVOKE`) a dual-control role executes immediately while enforcing the minimum of two active administrators and automatically cancelling any open pending approval requests; adding or removing dual-control ServiceAnker roles in position target blueprints is reserved exclusively to system administrators. Service Center assignments use dedicated `irm` provenance without overwriting manual or LDAP/SCIM memberships. Directly linked from the CMDB CI detail page (`/cmdb/{id}`) and from `/admin/webhooks`.
* **Organizational Positions & JML Lifecycle (`PositionController`, `/irm/positions` or `/admin/settings/positions`):** Maintain position profiles (e.g., *Financial Accountant*, *Software Engineer*) with reporting hierarchy (`supervisor_position_id`), complete employee lifecycle management (**Onboarding/Joiner**, **Position Change/Mover**, **Single-Position End**, and **Departure/Leaver** including optional user account deactivation when holding `user.manage`, directly from both the positions overview and the position detail page), and — when the IRM module is active — an application-filterable target entitlement matrix (`/irm/positions/{id}`, synchronized via `POST /irm/positions/{id}/sync-entitlements`) with a mandatory change comment, inline audit change history, and automated target-delta queuing (`GRANT`/`REVOKE`) into `/irm/queue`. If the IRM module is disabled, maintaining position master data and organizational lifecycle changes remains available under **Users & Access → Organizational Positions** (`/admin/settings/positions` and `/admin/settings/positions/{id}`).
* **Access Requests & Overviews (`AccessRequestController`, `/irm/request`, `/irm/my-access`, `/irm/team-access`):** Recipient-first individual or position-based access request flow (*1. Access Recipient → 2. Application / System → 3. Entitlement / Role → 4. Validity Period → 5. Justification including conditional exception justification*) with automatic CI filtering to systems with active entitlements, live detection of already assigned or pending rights (disabled display of fully covered applications and existing/pending entitlements plus server-side duplicate protection), personal access overview (*"My Permissions"*), and manager subordinate overview (*"Team Permissions"*).

### 8.3 Target-vs-Actual Reconciliation & Shadow Access Detection
When an actual-state snapshot is imported at `/irm/actual-entitlements` (`TargetSystemImportController`, `TargetSystemImportService`), ServiceAnker automatically reconciles the target system's real state against the approved target concept:
* **Shadow Access / Unauthorized Wild Growth (`unauthorized_wild_growth`):** A user holds privileges in the target system backed by neither a position assignment nor an approved individual request in ServiceAnker.
* **Orphan Accounts (`orphan_account`):** An account exists in the target system that cannot be matched to any active employee.
* **Missing Provisioning (`missing_in_target`):** An approved target entitlement has not yet been provisioned in the target system.
* From any snapshot, Administrators can launch a **Target-vs-Actual Reconciliation Campaign** (`POST /irm/certification`) or generate remediation tasks in one click.

### 8.4 Recertification Campaigns, Combined Phases, Access Control Classification & Schedule Planning (`CertificationController`)
* Under `/irm/certification` (`CertificationController`), Administrators launch manual or scheduled reviews as **Target-Target recertification**, **Target-Actual target-system reconciliation**, or **two-phase Combined campaigns (`Target-Target + Target-Actual`)**, inspect campaign origin (*Scheduled* vs. *Manual*), active phase, and completion timestamps, and monitor progress at `/irm/certification/{id}`.
* **CI Classification "Has Access Control System" (`POST /cmdb/{id}/access-control`):** Every CMDB CI records a three-state access control classification (*Unchecked*, *Yes*, *No*). Both CMDB editors (`cmdb.manage`) and IRM governance roles (`irm.admin`, `irm.entitlements.manage`, or `irm.ci.manage_entitlements` for their own CIs) can update this classification. Switching from *Yes* to *No* requires an audited justification and is blocked while active user entitlements, position blueprints, active campaigns, or an active schedule exist; *No* blocks schedules and campaigns, while starting a schedule or campaign on an *Unchecked* CI automatically promotes it to *Yes* with an audit entry.
* **In-Review Target Capture, Zero-Target & Two-Phase Advancement (`POST /irm/certification/{id}/{capture-soll,add-entitlement,confirm-zero-soll,complete,advance-phase}`):** During an active Target-Target review (and Phase 1 of a Combined campaign, even with 0 existing target entitlements), reviewers can directly capture missing target entitlements for positions or individual users (document-only or queued as `GRANT` provisioning jobs) and add missing CI catalog entitlements. To build a complete target blueprint, document-only capture (without provisioning) is always permitted for the reviewer's own account and active position (transparently flagged in the audit trail), while regular decisions on existing review items remain strictly subject to dual-control self-review blocks. Active provisioning for oneself or one's own position—as well as business owner self-grant requests at `/irm/request`—are disabled by default and permitted only when explicitly enabled in the global IRM settings, strictly requiring a distinct active access manager on the CI, excluding dual-control ServiceAnker roles, and always forcing a manual task to the access manager (bypassing automated connectors). Without a target blueprint, a justified Zero-Target confirmation is required before completion. Advancing *Phase 1 → Phase 2* archives Phase 1 read-only, runs the Target-Actual reconciliation against the chosen (or optionally updated) snapshot excluding Phase-1 revocations, auto-adopts confirmed compliant rights, evaluates Phase-1 revocations by snapshot timestamp, and auto-completes immediately when zero open deviations remain. The CSV audit report (`/irm/certification/{id}/export`) covers both phases including capture and Phase-1 adoption flags.
* In the **Recertification Schedules** tab (`/irm/certification?tab=schedules`, default filter *Relevant: Yes & Unchecked*) as well as directly on each CMDB CI detail page (`/cmdb/{id}`), IRM administrators and authorized business owners (`irm.admin`, `irm.entitlements.manage`, or `irm.ci.manage_entitlements` for their own CIs; plain `cmdb.manage` users have read-only schedule visibility) configure per-CI intervals (*No Schedule*, *Quarterly*, *Semi-Annual*, *Annual*), campaign type (*Target-Target*, *Target-Actual*, *Combined*), fixed due date, optional default reviewer (with deterministic position fallback and fail-closed admin alerting), and optional per-CI review deadline. Disabling an active schedule or postponing a due date enforces an audited justification, and the full planning table can be exported as a sanitized CSV report (`/irm/certification/schedules/export`).
* Via **IRM Defaults** in the toolbar of `/irm/certification` (available on both the *Campaigns* and *Recertification Schedules* tabs, `POST /irm/certification/schedules/settings`, `irm.admin` only), administrators configure the global default review deadline, Target-Actual / Combined advance reminder window, snapshot freshness window, campaign deadline warning threshold, and the central governance toggle **"Allow business owner self-grant"** (`irm.governance.allow_business_owner_self_grant`, disabled by default / fail-closed). When enabled, business owners may request or queue entitlements for themselves or their own active position only if a distinct active access manager is configured on the CI and no dual-control ServiceAnker role is involved; all automated connectors (LDAP, webhook, built-in ServiceAnker connector) are bypassed and a manual ticket is always created for the access manager. The daily background worker (`cli/cron_irm_lifecycle.php`) automatically starts due Target-Target campaigns (and Target-Actual / Combined campaigns when a fresh snapshot is present), queues deduplicated notifications via `mail_queue` (campaign launch to reviewers & deputies, snapshot reminders to access managers & IRM admins, deadline/overdue escalations, and blocker alerts), and advances the fixed calendar anchor date without drift upon campaign completion.
* Managers and reviewers certify, revoke, or document time-bounded justified exceptions individually or in bulk via the bulk selection bar (`POST /irm/certification/{id}/decide`, `POST /irm/certification/{id}/bulk-decide`, or `POST /irm/certification/{id}/regularize`).

### 8.5 Provisioning Queue & Fulfillment (`ProvisioningQueueController`)
Under `/irm/queue` (`ProvisioningQueueController`), Administrators and IT staff view all pending, processing, awaiting-approval, completed, and failed grant and revocation tasks (`POST /irm/queue/{id}/retry`, `POST /irm/queue/{id}/reset-stuck`, `POST /irm/queue/run-batch`). Directly created manual tasks link their service request ticket (`IRM#...`) right inside the queue table; jobs in *Awaiting 4-Eyes Approval* status link directly to `/admin/roles`. Failed regular automatic jobs (LDAP, webhook, or non-dual-control ServiceAnker tasks) can be converted into a manual ticket for the access manager including full failure context via **"Convert to Manual"** (`POST /irm/queue/{id}/convert-manual`); dual-control ServiceAnker role jobs cannot be bypassed via manual conversion. Orphaned jobs stuck in *Processing* (> 15 minutes) are recovered automatically by the worker on its next run and can also be released manually via **"Reset"** in `/irm/queue` whenever the worker is idle.

---

## 9. Enterprise Change Management & CAB Administration

### 9.1 Change Classification: Standard, Normal, Emergency
ServiceAnker distinguishes 3 ITIL Change types (subdivided into functional categories via [`App\Enums\ChangeCategory`](../../app/Enums/ChangeCategory.php)):
* **Standard Change:** Pre-approved, low-risk routine changes (e.g., standard patching). Does not require separate CAB approval.
* **Normal Change:** Requires full risk analysis, implementation and rollback plans, and formal Change Advisory Board approval.
* **Emergency Change:** Urgent remediation of a severe outage (P1). Follows an expedited approval flow via the Emergency CAB (ECAB).

### 9.2 Change Advisory Boards (CAB) & Approval Thresholds
* Administrators assign domain reviewers to the CAB.
* Supported approval thresholds: *Unanimous Approval Required*, *Simple Majority*, or *At Least One Functional Approval*.

### 9.3 Emergency Changes & Post-Implementation Audit Review
After emergency implementation, the Change transitions to the `pir_review` phase. A **Post-Implementation Review (PIR)** is mandatory here to guarantee full audit compliance.

---

## 10. Email & Mailbox Administration

Email processing is engineered as **module-independent core infrastructure** and remains fully available to Administrators under **Administration → Email** (`/admin/mail`) even when the `ticketing` module is disabled. Outbound emails (`cron_mail_queue.php`) serve all modules across the platform (including Application Procurement, contract deadlines, Status Page, Change Management, approvals, and password resets). When `ticketing` is disabled, only inbound ticket ingestion (`cron_mail_ingest.php` and manual fetch) and ticket post-processing (*"Release as Ticket"*) pause, while historical ingest logs remain readable for audit purposes.

Email functions are consolidated under **Administration → Email** (`/admin/mail`) in a central tabbed layout matching System Settings:
* **Overview:** Metrics covering queue backlog, failures, and 24-hour throughput alongside quick links.
* **Mailboxes:** Manage and connect Microsoft Graph and IMAP/SMTP accounts (`MailAccountController`).
* **Service Centers:** Matrix assigning inbound and outbound mailboxes, sender display names, email signatures, automatic receipt confirmations, and **per-Service-Center ticket transfer notifications** (choosing between *all active agents* respecting personal notification preferences, a dedicated *distribution email address*, or *disabled*).
* **Queue & Ingest:** Monitor the asynchronous SMTP queue, batch-retry failed messages, and inspect inbound email audit logs (`MailMonitorController`).
* **Templates (System Email Templates):** Central multilingual editor for all automated system emails (Ticketing including ticket reclassification with number alias `ticket.reclassified`, collaboration invitations/completions, and approval requests/decisions, SLA, CSAT, Application Procurement including notifications of inbound vendor emails, Status Page, password reset — filtered by enabled modules). Supports a language selector for all enabled locales, global templates, optional per-Service-Center overrides (4-tier cascade: Service Center + Language → Global + Language → System default for target language → Fallback language), active/inactive toggles (locked on for mandatory security emails such as `auth.password_reset`), clickable placeholder chips including `{signature}` and optional conditional blocks (`{#key}...{/key}`), and 1-click reset to system default or removal of Service Center overrides (`MailAdministrationController`). Internal recipients automatically receive system emails in their personal display language; external recipients and completion distribution lists receive them in the instance default language.
* **Settings:** Global loop-protection parameters, rate limits, attachment restrictions, and fallback sender details (`MailAdministrationController`).

### 10.1 Connecting IMAP & POP3 Mailboxes
In the **Mailboxes** tab (`/admin/mail?tab=accounts`), configure mailboxes for automated ticket import:
* Server address, port (993 for IMAP-SSL), encryption, and credentials.
* Assigned Service Center, default priority, and per-mailbox **Sender Authentication (`Authentication-Results` / DMARC / DKIM / SPF)** in mode **Off**, **Soft** (logs an in-item warning), or **Strict** (quarantines failed or missing proofs on known users and blocks spoofing even on new ticket creation), optionally pinned to a comma-separated allowlist of trusted **Authserv IDs** (e.g., `mx1.company.com`).
* Mailbox polling is driven by the CLI worker `cron_mail_ingest.php` (or triggered manually via *"Fetch Now"*). In addition to tickets, fetching processes incoming replies to Change Requests (`[CHG#...]`) and Application Procurement dossiers (`[APP#...]`, including automatic import of attached vendor documents via both Microsoft Graph and IMAP) — even when the Ticketing module is disabled.
* **Thread Protection & Confidentiality:** Unknown third parties on non-confidential Service Centers are recorded strictly as internal notes and internal attachments without status/SLA changes or AI text extraction; on confidential Service Centers, unauthorized senders are consistently intercepted into the ingest quarantine even when matching `In-Reply-To`/`References` headers.

### 10.2 Microsoft 365 / MS Graph API (OAuth2)
For modern cloud mailboxes without insecure Basic Auth:
1. Register ServiceAnker in the Microsoft Azure Portal as an App Registration.
2. Grant the `Mail.ReadWrite` permission (Application Permission).
3. Configure the email account in ServiceAnker:
   * **Type:** `ms_graph`
   * **Tenant ID:** Your Microsoft 365 tenant GUID
   * **Client ID:** Application (client) ID
   * **Client Secret:** Secret generated in Azure Portal (stored encrypted with AES-256-GCM).

### 10.3 Mailbox Monitor, Ingest Logs & Troubleshooting
In the **Queue & Ingest** tab (`/admin/mail?tab=queue`), you can monitor:
* Connection status of all mailboxes and pending outbound delivery jobs in real time.
* Failed emails can be requeued individually or in bulk (*"Retry All Failed"*).
* Log of imported emails as well as the **Unified Ingest Quarantine** (filter *"Quarantine (Pending)"*): Suspicious, spoofed, or confidentially unauthorized inbound messages are listed along with their body text and safely stored attachments and can be released directly to the detected target record (Ticket, Change, Procurement dossier), created as a new Incident ticket, or explicitly discarded with audit trail.

### 10.4 SMTP Delivery & Email Templates
* In the **Settings** tab (`/admin/mail?tab=settings`), manage global sender settings (`MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`), system-wide disclaimers, and the **Ingest Quarantine retention period in days** (default: 30 days; expired payloads and attachments are purged automatically).
* **Automatic Inbound Mailbox Check for the Default Sender Address:** Directly beneath the *Sender Email Address (Default)* field, ServiceAnker checks server-side and live (while typing or via the **"Check"** button) whether a mailbox (primary address or Microsoft Graph Shared Mailbox UPN) is configured and active for inbound email polling. If no mailbox exists or polling is disabled, a non-blocking warning (plus a warning toast on save) is shown with a direct link to create (pre-filled with the address) or edit the mailbox; when active, an additional note highlights a failed last poll or globally paused receiving modules if applicable.
* Outbound emails are dispatched asynchronously via `mail_queue` by `cron_mail_queue.php`.

### 10.5 Modular Notification Preferences & Email Controls
To prevent email overload (**Notification Fatigue**), users manage their email preferences modularly in their own profile (`/profile/notifications`, `ProfileNotificationController`):
* **Role-Based System Defaults:** Until a user saves custom preferences, role-specific defaults apply (for example, 1st/2nd-level agents receive notifications for assignments `ticket.assigned`, customer replies, and SLA escalations, while Requesters receive receipt and status confirmations).
* **Immutable Security Emails (Mandatory):** Transactional security emails such as password resets (`auth.password_reset`) can never be opted out of by users (`isMandatory()`).
* **Module-Aware Filtering:** `/profile/notifications` displays only notification categories belonging to currently active system modules. Previously saved user preferences for temporarily disabled modules remain intact in the database.
* **Audit Trail:** Every modification of notification preferences is logged immutably in the append-only Audit Trail (`audit_logs`) under `user_notification_preferences_updated` with both previous and updated values.

---

## 11. LDAP / Active Directory Integration

### 11.1 LDAP Connection Parameters & Transport Encryption
Under **Administration → Directory Service** (`/admin/ldap`), integrate your enterprise directory:
* **Server Host:** IP address or FQDN of the Domain Controller.
* **Port & Security:** Port 636 with LDAPS (recommended) or Port 389 with StartTLS.
* **Bind User:** Service account for directory searches (e.g., `CN=svc_serviceanker,OU=Services,DC=company,DC=local`).
* **Base DN:** Search base for users (e.g., `OU=Employees,DC=company,DC=local`).

### 11.2 Mapping Groups to ServiceAnker Roles & Service Centers
Under `/admin/ldap/mappings`, map Active Directory security groups to ServiceAnker roles and optionally directly to a target Service Center along with a Service Center function (**Agent** or **Team Lead**):
* `CN=IT-Teamleads,OU=Groups...` → Role `Teamlead`, Service Center `IT Service Desk` (Function: `Team Lead`)
* `CN=IT-Support,OU=Groups...` → Role `Agent`, Service Center `IT Service Desk` (Function: `Agent`)
* `CN=All-Employees,OU=Groups...` → Role `Requester`
* **Automatic Demotion (Fail-Closed):** When a user leaves an Active Directory security group mapped to `Team Lead`, LDAP sync and login automatically revoke that Service Center team lead mandate unless another active group assignment grants it.
* **Security Note:** Privileged system roles (`admin`, `revisor`), custom roles holding Dual Control permissions, and **confidential service centers** cannot be granted automatically via LDAP mappings, SCIM group mappings, or OIDC claims; they must always be assigned inside ServiceAnker under controlled governance (in the built-in IRM connector, confidential service centers are hidden from the general self-service catalog and require dual-control approval by confidential team leads or system administrators).

### 11.3 Synchronization Diagnostics & CLI Execution
* **Connection Test:** Click *"Test Connection"* to verify LDAP BIND and TLS certificate validation.
* **Automatic Sync:** The CLI worker `cli/ldap_sync.php` synchronizes users and group assignments hourly.
* **Manual CLI Invocation:**
  ```bash
  docker compose exec app php cli/ldap_sync.php
  ```

### 11.4 OpenID Connect (OIDC) Single Sign-On (SSO) & Multi-Factor Authentication
Under **Administration → SSO & MFA** (`/admin/security/sso`, `OidcSecurityController`), Administrators configure central Identity Providers and global two-factor authentication policies:
* **IdP Integration:** Supports Microsoft Entra ID (Azure AD), Keycloak, Okta, and Google Workspace using the OAuth 2.0 Authorization Code Flow with **PKCE (RFC 7636, S256)**.
* **Discovery Metadata:** Enter the Well-Known URL (`/.well-known/openid-configuration`) with an interactive connection test (`/api/security/sso/test`).
* **Redirect URI:** `https://<domain>/auth/oidc/callback` must be registered in the Identity Provider as an authorized redirect URI.
* **Just-in-Time (JIT) Provisioning & Claim Mapping:** Automatic user creation upon first sign-in. Maps email, first and last name, and derives roles from IdP groups or assigns a default role.
* **MFA Enforcement for Local Logins:** Designate roles (e.g., `admin`, `revisor`) for which a second factor (**TOTP per RFC 6238**) is mandatory during local authentication.
* **Resetting User MFA:** If a user loses their smartphone or authenticator app, Administrators can reset the second factor auditably under `/admin/users` via **"MFA Reset"** (`POST /admin/users/{id}/reset-mfa`).

### 11.5 SCIM 2.0 Enterprise Identity Provisioning
ServiceAnker implements the standardized SCIM 2.0 protocol (System for Cross-domain Identity Management, RFC 7643 and RFC 7644) for automated user and group provisioning from leading Identity Providers (e.g., Microsoft Entra ID / Azure AD, Okta, PingFederate, Keycloak).

* **Module Control & Dual Control:**
  * The SCIM module (`SystemModule::SCIM`) is disabled by default (opt-in).
  * Activation takes place via Dual Control (4-Eyes Principle) under **Administration → System Settings → Modules & Features** (`/admin/settings?tab=modules`) or via the `.env` variable `MODULE_SCIM_ENABLED=true|false`.
* **Management Interface (`ScimAdminController`, `/admin/scim`):**
  * Requires permission `scim.manage` (read-only audit view via `scim.view`).
  * **API Endpoint Overview:**
    * Discovery endpoints: `GET /api/scim/v2/ServiceProviderConfig`, `GET /api/scim/v2/Schemas`, `GET /api/scim/v2/ResourceTypes`
    * Resource endpoints: `/api/scim/v2/Users`, `/api/scim/v2/Groups`
  * **SCIM API Tokens (Bearer Authentication):**
    * Generates cryptographically secure tokens (64 hex characters / 256 bits of entropy).
    * The plaintext token is displayed to the Administrator **exactly once** in a warning banner right after creation; only a SHA-256 hash (`token_hash`) is persisted in the database.
    * Configurable expiration date (or non-expiring) plus immediate manual revocation (`POST /admin/scim/tokens/{id}/revoke`).
    * Tracks `last_used_at` on every successful API request.
  * **Group & Role Mapping (`scim_group_mappings`):**
    * Maps SCIM group names (`scim_group_name`, e.g., `IT-Service-Desk`, `Key-User`) to internal roles (`role_name`, e.g., `service_agent`, `customer`) and optional default Service Centers (`service_center_id`).
    * When syncing groups (`PUT /api/scim/v2/Groups/{id}`) or creating users, ServiceAnker automatically applies the configured role and Service Center assignment.
* **Deprovisioning & Instant Offboarding Lockout:**
  * Identity Providers deprovision departing users via `PATCH /api/scim/v2/Users/{id}` with `{"Operations": [{"op": "replace", "path": "active", "value": false}]}`.
  * **Security Automation:**
    1. The user account is immediately deactivated (`is_active = 0`).
    2. Open assigned tickets are automatically unassigned (`assigned_to_user_id = NULL`) to prevent stalled work.
    3. Logged immutably in the Audit Log under action `scim_user_disabled`.
* **Last-Administrator Lockout Protection (Self-Lockout Prevention):**
  * If an IdP attempts via SCIM to deactivate the last active administrator or revoke their admin role, the service atomically blocks the operation with an RFC 7644 SCIM error (`403 Forbidden`, `mutability`).

---

## 12. Knowledge Base, Ticket Deflection & LLM

### 12.1 Maintaining Knowledge Base Articles & Keywords
Under **Knowledge → Knowledge Base** (`/kb`, `KnowledgeBaseController`), you author and maintain FAQ articles and solution guides:
* Every article can be scoped to specific Service Centers or published publicly.
* Assign relevant search keywords to optimize match accuracy.

### 12.2 Ticket Deflection (Self-Service Deflection Rate)
As a user types an incident title, ServiceAnker queries matching solution articles live via the Fetch API (`/api/smart-search`, `/api/deflection`):
* When the user clicks *"Problem Solved (No Ticket Needed)"*, the event is logged in `ticket_deflection_logs` (`/api/deflection/track`).
* Under `/reports` (`ReportController`), Administrators can evaluate the ticket deflection rate.

### 12.3 LLM Assistant (Ollama / Cloud APIs) & Task-Based Prompt Configuration
Under **Automation & AI → AI & Search** (`/admin/llm`, `LlmController`):
* **Module Control (`SystemModule::AI_ASSISTANT`):** The AI subsystem can be disabled globally in Module Management (`/admin/settings?tab=modules`). Disabling triggers immediate graceful degradation (no error messages; clean hiding of all AI buttons).
* **Global Provider Base:** Local on-premises operation via **Ollama** (full data sovereignty) or OpenAI-compatible APIs. Clicking *"Fetch Models"* queries installed models live via `GET /api/tags` (`/api/admin/llm/models`) and populates the model dropdown.
* **Task-Specific Profiles (`ai_task_configurations`, 8 tasks):** Each functional task can be tuned independently (strict synchronous timeout: 1–5 s, default: 2–3 s):
  * **Search & Ticket Deflection (`smart_search`):** Fast model (e.g., `llama3.2`), low temperature (`0.05`).
  * **Email & Reply Suggestions (`ticket_reply`):** Articulate model (e.g., `mistral`), moderate temperature (`0.35`) for empathetic support replies.
  * **Ticket Summary (`ticket_summary`):** Structured 3-bullet executive summary for agents.
  * **Triage & Auto-Classification (`ticket_triage`):** Deterministic classification of Incident vs. Service Request.
  * **Knowledge Article Draft (`kb_draft`):** Editorial, anonymized synthesis of resolved tickets for the Knowledge Base.
  * **Vendor Document & Gate Analysis (`procurement_doc_analysis`):** Structured extraction of security, data-protection, and architecture attributes from PDF/text documents for Application Procurement.
  * **Vulnerability Advisory Summary (`vulnerability_advisory_summary`):** Concise management and operations summary of technical security advisories.
  * **Vulnerability Triage Draft (`vulnerability_triage_draft`):** Structured triage draft (`affected` / `not_affected` / `monitoring`) with rationale and workaround.
* **Prompt Editor with Language Variable (`{{language}}`):** Built-in default system prompts automatically adapt to the user's active display language; for custom admin prompts, the `{{language}}` placeholder dynamically controls the AI output language (e.g., *English* or *German*). To prevent prompt injection, untrusted ticket, document, and advisory payloads are never interpolated into system prompts via variables—the backend strictly isolates them inside XML delimiters (`<untrusted_...>`). A 1-click reset to factory defaults is always available.
* **Inline Test Simulator:** Dry-run any prompt with sample inputs for instant quality verification.

### 12.4 System Manuals in Knowledge Management (/kb)
To make documentation available directly in day-to-day workflows, both the **Administrator Manual** and the **User Manual** are embedded directly in Knowledge Management (`/kb`):
* **Opening the Administrator Manual:** `/kb/manual/admin` displays the complete Administrator Manual with formatted Table of Contents, code highlighting, and print functionality.
* **Access Protection:** `/kb/manual/admin` is RBAC-protected (`can:system.settings` or role `admin`). Unauthorized requests are redirected to `/kb` with a security notice.
* **User Manual:** Directly available to all authenticated users at `/kb/manual/user`.
* **Rendering Engine:** Documents are rendered via [`App\Core\MarkdownHelper`](../../app/Core/MarkdownHelper.php) directly from the version-controlled source files (`docs/en/ADMIN_MANUAL.md` / `docs/ADMIN_MANUAL.md` and `docs/en/USER_MANUAL.md` / `docs/USER_MANUAL.md`), so Markdown updates appear in the web portal without delay. Embedded architecture, flow, state, and sequence diagrams are dynamically rendered server-side—localized (German/English) and light/dark-mode aware—via [`App\Core\NativeDiagramRenderer`](../../app/Core/NativeDiagramRenderer.php) completely offline as vector SVGs (Zero-Dependency & Zero-JS).

---

## 13. Customer Satisfaction (CSAT)

### 13.1 Configuring the CSAT Feedback Loop
Under **Reports & Audit → Satisfaction (CSAT) → Settings** (`/admin/csat/settings`):
* **Automated Dispatch:** After a ticket is closed, the Requester receives an email containing a personalized survey link.
* **Token Security:** The survey link uses a cryptographically hashed single-use token. Once submitted, the token is immediately invalidated.
* **Validity Period:** Configurable in days (default: 14 days).
* **Options:** Supports 1–5 star ratings as well as optional free-text comments (anonymous or attributed).

### 13.2 Analytics, KPI Metrics & Trend Analysis
Under `/admin/csat`, Administrators analyze:
* Average satisfaction score (CSAT score in %).
* Survey response rate.
* Filtering by date range, Service Center, and support team.

---

## 14. Status Page & Incident Communication

### 14.1 Defining Services & Components
Under **Administration → Status & Maintenance** (`/admin/services`, `StatusController`), you define publicly or internally visible system components:
* Examples: *Email Server*, *ERP System*, *VPN Access*, *Wi-Fi Infrastructure*.
* Status levels: *Operational*, *Degraded*, *Partial Outage*, *Major Outage*.

### 14.2 Publishing Incidents & Scheduled Maintenance Windows
* During major disruptions, Administrators can publish incident announcements that appear prominently in the Self-Service Portal.
* Scheduled maintenance windows proactively inform users about planned downtime.

### 14.3 Major Incident Management (MIM) Governance & Permissions
Administrators govern and supervise the MIM crisis workflow for business-critical outages (P1 Critical):
* **Module Activation:** Under **Administration → System Settings → Modules & Features** (`/admin/settings?tab=modules`), the `major_incidents` module can be enabled or disabled (subject to technical Dual Control or the `.env` flag `MODULE_MAJOR_INCIDENTS_ENABLED`).
* **RBAC Permissions:**
  - `major_incident.view`: View Crisis Cockpit, live War Rooms, and Post-Incident Reviews (default: Auditor, Teamlead, Agent).
  - `major_incident.declare`: Escalate regular Incidents into Major Incidents (`/tickets/{id}/declare-major`) (default: Admin, Teamlead, Agent).
  - `major_incident.contribute`: Post live ticker updates and assign responder roles (default: Admin, Teamlead, Agent).
  - `major_incident.broadcast`: Publish stakeholder updates on the Status Page and portal banner (default: Admin, Teamlead).
  - `major_incident.manage`: Appoint Incident Commanders, Tech Leads, and Scribes, and manage conference bridges (default: Admin, Teamlead).
  - `major_incident.close`: Close Major Incidents with Lessons Learned and PIR sign-off (default: Admin, Teamlead).
* **Multi-Channel Integration:** Declaring a Major Incident and publishing stakeholder broadcasts automatically generate Status Page updates and dispatch webhook events (`major_incident.declared`, `major_incident.broadcast`) through the SSRF-hardened webhook queue.

---

## 15. Data Management, Import/Export & GDPR

### 15.1 Configurable CSV/JSON Import with Field Mapping
Under **Data Management** (`/data/import`, `/data/export`, `/data/packages`, `/data/templates/import`, `/data/templates/export`, `/data/history`, `/data/permissions`, `DataManagementController`):
1. **Reusable Templates or Quick Import (Auto-Mapping):** Work either with reusable import templates or switch to **Quick Import** to select a domain and target object and upload a CSV/JSON file directly. ServiceAnker inspects the headers, automatically maps columns to system attributes using keys, labels, and synonyms (displaying sample values and match confidence badges), and lets you optionally save the mapping as a reusable template.
2. **1-Click Sample File (`GET /data/sample`):** Every authorized target object and import template provides a downloadable CSV or JSON sample file with valid headers and realistic example rows.
3. **Validation Preview (Dry Run) & Transactional Safety:** Prior to writing any data, ServiceAnker validates types, required fields, and referential integrity. Choose between *Upsert*, *Insert Only*, or *Update Only* as well as strict full rollback (default) or row-by-row processing with a downloadable error CSV and audit-proof file archive under `/data/history`.
4. **Quick Export & Dynamic Export Filters (`/data/export`):** In addition to reusable export templates (whose default filters can now be configured in the template form and refined at download time), **Quick Export** lets you choose any authorized target object, format (CSV/JSON), individual columns, and dynamic filters (e.g., CI type, status, search term, risk level, active flag) — optionally saving the configuration as a new export template.
5. **Granular Target-Object Permissions (`/data/permissions`):** Using the hybrid permission model, you can decide per role and domain whether the domain RBAC permission covers all target objects or whether an explicit target-object matrix (separately controlling **Import**, **Export**, and **Templates**, fail-closed) applies. For example, a role can be allowed to import organizational positions while entitlement imports remain blocked. The `admin` system role always retains full access; auditor roles remain strictly read-only. Every change is recorded in the audit log.
6. **Supported Domains, Target Objects & Inline References:** All 7 core domains covering 16 target objects are available for import, export, and sample downloads:
   - **CMDB:** *Configuration Items* (including hierarchical `location_path`, personal device assignment with handover history, business/technical/access responsibilities by user or position, security criticality, network exposure, access-control status, 1st/2nd-level service centers, linked `contract_numbers`, and dynamic type-template attributes `attr:<key>`) plus *CI Relationships & Topology* (`ci_relationship`).
   - **Locations:** 4-level hierarchy (*Site → Building → Floor → Room*) with path/code resolution, level and cycle validation, and tree-ordered exports for clean round-trip re-imports.
   - **IRM (Identity & Rights Management):** *Organizational Positions*, *Entitlements*, *User-Position Assignments*, *Target Matrix (Position ↔ Entitlement)*, and *Actual User Entitlements* with strict protection for technical and internal provisioning channels.
   - **Contracts & Software Licenses:** *Contracts* (including optional costs, deadlines, and `linked_ci_numbers`) and *Software Licenses* (including contract link, `assigned_user_emails`, and `assigned_ci_numbers`).
   - **Users & Groups:** *User Master Data* (including `location_path` and `group_slugs` — strictly excluding passwords/MFA secrets from exports and blocking any dual-control/admin/auditor role escalation on import) plus *Custom Groups* (including `member_emails`).
   - **Knowledge Base:** *Knowledge Base Articles* (including automatic slug generation, category, keywords, content, solution, and visibility).
   - **Service Desk Master Data:** *Ticket Categories* (including service-center links), *Canned Responses*, and *Service Centers* (including support level and custom groups) with strict isolation of confidential service centers.
7. **Cross-Domain Data Packages (`/data/packages`):** Via the **Data Packages** tab you can export and import linked records across multiple domains in a single operation — either using **5 curated 1-click presets** (*CMDB & IT Assets Complete*, *IRM & Access Governance*, *Organization, Users & Service Desk*, *Knowledge Base & Canned Responses*, *Full Snapshot*) or by assembling a custom target-object set. Packages are available as a **ZIP archive** (`manifest.json` with SHA-256 checksums + Excel-compatible UTF-8 CSVs per target object) or as a compact **Multi-Entity JSON bundle** (including 1-click sample package downloads). During package import, all included target objects are first validated in strict dependency order (#1 Locations through #16 Knowledge Base) using a transactional **Cross-Entity Dry Run** (accurately resolving references to records newly created earlier in the same package without modifying the database) and then executed atomically (all-or-nothing) or row by row. Every individual target object inside a package is strictly checked against your permission matrix (fail-closed); auditor roles may only export authorized packages.

### 15.2 Secure Exports & Formula Injection Protection
* Exports across all supported domains (CMDB, Locations, IRM, Contracts & Licenses, Users & Groups, Knowledge Base, Service Desk master data, as well as tickets/reports) can be generated as CSV or JSON.
* **CSV Formula Injection Protection (CWE-1236):** Values starting with formula trigger characters (`=`, `+`, `-`, `@`, `\t`, `\r`) are automatically neutralized with a leading apostrophe (`'`).

### 15.3 GDPR Pseudonymization of Legacy Data
Under **Administration → Privacy & GDPR** (`/admin/gdpr`):
* In accordance with data protection regulations, personally identifiable information in closed legacy tickets must not be retained indefinitely past the retention window.
* **Automated Run:** The CLI worker `cron_gdpr_cleanup.php` runs daily at 02:00 and anonymizes tickets older than `GDPR_RETENTION_DAYS` (default: 365 days).
* **Manual Execution:** Can be triggered immediately on demand via **"Run Cleanup Now"**.
* Personal fields (name, email, phone, IP address, cached AI summaries, mail queue and inbound/quarantine logs, ticket/change/procurement email correspondence, collaborations, follow-ups, approval comments, password-reset metadata, and status broadcast subscriptions) are replaced with neutral pseudonyms or purged, while ticket metadata is preserved for statistical reporting.

### 15.4 External Multi-Database Migration
ServiceAnker supports wizard-guided switching of the database backend:
* Via the `/api/admin/database/*` endpoints, you can execute a seamless schema transfer and chunked data migration, for example from MySQL to PostgreSQL or Microsoft SQL Server.

### 15.5 Database Privilege Separation (Least Privilege) & RDBMS-Level Audit Hardening
To harden the production database and satisfy compliance standards (BSI IT-Grundschutz, ISO/IEC 27001), ServiceAnker provides a **3-user role model** at the RDBMS layer:

1. **Migration User (`serviceanker_migrator`):**
   * Holds DDL and DML privileges (`ALL PRIVILEGES` or `db_owner`).
   * Used exclusively by `bin/migrate.php` / `cli/migrate.php` for schema migrations.
   * Configured via `DB_MIGRATION_USERNAME` and `DB_MIGRATION_PASSWORD` in `.env`.
2. **Runtime / Application User (`serviceanker_app`):**
   * Holds minimal DML privileges (`SELECT, INSERT, UPDATE, DELETE`) on operational tables.
   * **No DDL privileges** (no `CREATE TABLE`, `ALTER TABLE`, `DROP TABLE`).
   * **Strict Audit Log Immutability (Append-Only):** On the `audit_logs` table, `UPDATE`, `DELETE`, `DROP`, and `TRUNCATE` are revoked at the database level (on MySQL/MariaDB via `REVOKE ALL PRIVILEGES` + `SELECT, INSERT, EXECUTE` on `db.*` plus explicit `UPDATE, DELETE` grants per base table excluding `audit_logs`, since MySQL does not allow table-level `REVOKE` on `db.*`; on PostgreSQL/MS SQL via `REVOKE`/`DENY`). The runtime user may exclusively execute `SELECT` and `INSERT` on `audit_logs` (on MySQL/MariaDB, re-run the grant script once after initial `migrate.php` or after upgrades introducing new tables).
   * Prevents tampering with audit evidence even in the hypothetical event of SQL injection or web server compromise.
   * Configured via standard `DB_USERNAME` and `DB_PASSWORD`.
3. **Optional Auditor / Audit User (`serviceanker_auditor`):**
   * Strict read-only access (`SELECT`) exclusively on `audit_logs`.
   * Ideal for external auditors, SIEM, and SOC integrations.
   * Configured via `DB_AUDIT_READONLY_USERNAME` and `DB_AUDIT_READONLY_PASSWORD`.

#### Integrated WebGUI Wizard (/admin/settings?tab=database)
Directly inside the web interface under **Administration → System Settings → External DB & Migration**, Administrators have a guided wizard for switching role models and verifying hardening:
1. **Live Status Indicator:** Automatically detects the active hardening tier (a, b, or c), deployment environment (`Docker Compose`, `Linux Bare-Metal`, `Windows Server IIS`), and `.env` writability, displaying the current hardening level with color-coded badges.
2. **Interactive Script, `.env` & Environment Generator:**
   - Select the target tier via radio button:
     - `a) DDL User Only` (Single user with full privileges)
     - `b) with Runtime User` (2-user Least Privilege with append-only protection on `audit_logs`)
     - `c) with Runtime + Audit User` (3-user Enterprise Compliance with isolated SIEM user)
   - Select the **Deployment Environment** (`Docker Compose Integrated DB`, `Docker Compose External DB`, `Linux Bare-Metal`, `Windows Server IIS`) with automatic detection and appropriate pre-filling of the **MySQL Host Filter** (`%` inside the Docker network vs. `localhost` on Bare-Metal/IIS) or **Database Schema** (`public` / `dbo`).
   - 1-click generation of SQL grant statements, a commented `.env` snippet, and a switchable **step-by-step guide with copyable commands** per environment (including `docker compose exec -T db ...`, reminders to use `docker compose up -d --force-recreate app worker` rather than `restart`, `AUTO_MIGRATE=true`, and `docker-compose.prod.yml` variants).
3. **Live Privilege Diagnostics Test:**
   - Clicking *"Verify Hardening Status & Privileges Live"* tests the active database connection against Least Privilege criteria:
     - Verifies `SELECT` and atomic `INSERT` on `audit_logs`.
     - Verifies tamper protection (confirming `UPDATE` on `audit_logs` is properly denied).
     - Verifies DDL restriction (confirming `CREATE TABLE` is properly blocked for the runtime user).
     - Tests connectivity for separate migrator and auditor accounts.

#### Generating SQL Grant Scripts via CLI (`bin/generate_db_grants.php`)
Administrators can generate matching SQL grant scripts, `.env` snippets, and environment-specific instructions for their RDBMS automatically:

```bash
# Docker Compose (integrated DB) – write SQL to restricted directory (0600) + display .env & steps:
php bin/generate_db_grants.php --driver=mysql --db=serviceanker --env=docker-local --output=./storage/locks/serviceanker_grants.sql

# Docker Compose (pipe directly into MySQL container):
php bin/generate_db_grants.php --driver=mysql --db=serviceanker --env=docker-local | docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -u root'

# PostgreSQL (with --env-snippet and --instructions):
php bin/generate_db_grants.php --driver=pgsql --db=serviceanker --app-user=sa_app --migrator-user=sa_migrator --env=linux --env-snippet --instructions

# Microsoft SQL Server (Windows IIS):
php bin/generate_db_grants.php --driver=sqlsrv --db=serviceanker --app-user=sa_app --migrator-user=sa_migrator --env=windows --instructions
```

> [!TIP]
> **Automatic Docker Provisioning & Backward Compatibility:** When `DB_MIGRATION_USERNAME`/`DB_MIGRATION_PASSWORD` (and optionally `DB_AUDIT_READONLY_USERNAME`/`DB_AUDIT_READONLY_PASSWORD`) are already configured in `.env`, `./deploy.sh` and `deploy.ps1` automatically provision these Least-Privilege accounts on the integrated Docker MySQL database in two passes (before starting `app` for migrations and afterward to finalize per-table grants including append-only protection on `audit_logs`) and verify web app reachability. If the migration variables are left blank in `.env`, `bin/migrate.php` transparently executes schema migrations using `DB_USERNAME` as before. Existing development or single-user environments are not forced to migrate.

### 15.6 Module Management & Home Page Widgets
Under **Administration → System Settings → Modules & Features** (`/admin/settings?tab=modules`), Administrators can enable or disable all core modules of ServiceAnker via technical Dual Control:
- **"Self-Service Orders & Requests" Module (`self_service_orders`):** Allows completely disabling the lightweight order view (`/orders`) and its corresponding sidebar group. When disabled while Ticketing is also turned off, no unused menu entries remain in the navigation and requests to `/orders` are rejected with HTTP 403 (*"Feature not enabled"*).
- **"Navigation & Quick Access" Home Page Widget (`navigation_tiles`):** Configurable under **Administration → System Settings → Home & Widgets** (`/admin/settings?tab=dashboard`). Displays all navigation areas available to the logged-in user (respecting RBAC and active modules) as clean quick-launch tiles directly on the home page.

---

## 16. Webhooks & External Monitoring Alerts

### 16.1 Inbound Monitoring Tokens (Nagios, Zabbix, Prometheus)
Under **Automation & AI → Interfaces & Webhooks → Monitoring Tokens** (`/admin/webhooks`):
* Create dedicated tokens for external monitoring systems with fixed Service Center binding and optional CMDB linking boundaries (toggle **automatic CMDB CI matching** on/off and optionally restrict allowed CI types, locations, and CI number prefixes).
* External platforms submit alerts via HTTP POST to `/api/v1/inbound/monitoring-alert` (`MonitoringAlertApiController`):
  ```bash
  curl -X POST https://itsm.example.com/api/v1/inbound/monitoring-alert \
       -H "Authorization: Bearer <MONITORING_TOKEN>" \
       -H "Content-Type: application/json" \
       -d '{"service": "Webserver-01", "state": "CRITICAL", "message": "High Memory Usage"}'
  ```
* ServiceAnker automatically creates an Incident in the responsible Service Center and only links a CI matched by hostname/IP when permitted by the token's scope.

### 16.2 Outbound Webhooks, Retry Queue & SSRF Protection
* Under `/admin/webhooks`, register and edit outbound webhooks (via the **"Edit"** button in the shared create/edit dialog) for domain events (e.g., `ticket.created`, `ticket.reclassified`, `change.approved`). Leaving the secret key blank keeps the existing HMAC key intact.
* **SSRF Protection, Proxy & Session Hardening:** The platform blocks outbound target URLs pointing to private IP ranges (`127.0.0.0/8`, `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`), HTTP redirects, embedded URL credentials, and cloud metadata endpoints (`169.254.169.254`). For internal on-premises endpoints, specific IPs, CIDR subnets, or hostnames can be allowlisted via `PRIVATE_NETWORK_ALLOWLIST` (or `ALLOW_PRIVATE_NETWORK_URLS=true`) in `.env`; reverse-proxy headers (`X-Forwarded-Proto` and `X-Forwarded-For`) are trusted exclusively from `TRUSTED_PROXIES`, permitted `Host` headers are validated system-wide via `TRUSTED_HOSTS` (failing closed to the `APP_URL` host in production when unset), and server-side session lifetimes are controlled via `SESSION_IDLE_TIMEOUT` (default: 3600 s) and `SESSION_ABSOLUTE_TIMEOUT` (default: 43200 s). API keys for Discovery and Monitoring endpoints are accepted exclusively via HTTP headers (`Authorization: Bearer` or `X-API-Key`). External cloud LLMs are blocked by default for confidential Service Centers (only local on-premises operation with Ollama is permitted).
* **Retry Queue:** If a webhook delivery fails, it is retried with exponential backoff up to 5 times (`cron_webhook_queue.php`).

---

## 17. System Health, Diagnostics & Troubleshooting

### 17.1 System Health Diagnostics (/admin/settings?tab=system)
Provides Administrators with a real-time overview of overall system health:
* **Database:** Connectivity test, round-trip latency, and active connections.
* **Filesystem, Code Protection & Log Volume:** Write permissions across all 12 runtime directories under `storage/` (`storage/`, `appearance`, `attachments`, `cache/rate_limits`, `exports`, `imports`, `install`, `locks`, `logs`, `procurement_attachments`, `ssl`, `uploads`, including on-demand detection), dedicated read-only hardening checks for application code and configuration (`.`, `public/`, `public/index.php`, `.htaccess`/`web.config`, `app/`, `views/`, `cli/`, `bin/`, `database/`, `lang/`, `.env`) with environment- and demo-aware remediation steps, plus automatic size monitoring of `storage/logs/` with actionable steps when log growth becomes abnormal.
* **Queues:** Backlog counts for `mail_queue`, `webhook_queue`, and `provisioning_queue`.
* **Migration Status:** Displays pending database migrations.

### 17.2 Background Workers & Lockfile Management
Background processing runs via CLI scripts guarded by centralized exclusive process locks under `storage/locks/*.lock` (OS kernel `flock` by default).

Diagnostic commands inside a running Docker deployment:
```bash
# Check container status
docker compose ps

# Tail worker logs in real time
docker compose logs -f worker

# Tail web application logs
docker compose logs -f app

# Manually test a CLI worker
docker compose exec app php cli/cron_sla_check.php
docker compose exec app php cli/cron_mail_ingest.php

# Inspect lock directory, permissions & stale-lock hygiene (works even during maintenance mode)
docker compose exec app php bin/worker.php locks:check --prune

# Trigger log rotation manually (without container restart, copytruncate + gzip)
docker compose exec app php bin/worker.php logs:rotate --force
```

**Automatic Log Rotation & Overflow Protection:**
* The background worker inspects `storage/logs/*.log` (including `php_error.log`, `worker.log`, `cron.log`) independently of the database on every cycle (`cron_log_rotation.php`), rotates files reaching `LOG_MAX_SIZE_MB` (default: `20` MiB) in place via `copytruncate` into up to `LOG_MAX_FILES` (default: `5`) gzip-compressed generations (`LOG_COMPRESS=true`), and safely prunes unlocked stale ephemeral locks (`osv_ci_sync_*.lock`) as well as superseded legacy locks. Older archived installation reports (`install_report_*.{md,json}`) are pruned according to `LOG_INSTALL_REPORT_RETENTION` (default: `10`).
* In Docker deployments, container `stdout`/`stderr` logs are additionally capped via `DOCKER_LOG_MAX_SIZE` (default: `10m`) and `DOCKER_LOG_MAX_FILE` (default: `5`); on Linux bare-metal systems, the generated `serviceanker-logrotate.conf` includes both `maxsize 25M` and `copytruncate`.

**Behavior After Unclean Restarts & Cluster / NFS Deployments:**
* **Automatic kernel release on crash/reboot:** On local filesystems (Docker, Linux bare-metal, Windows Server NTFS), active `flock` locks are immediately released by the OS kernel whenever a process crashes, is killed, or the host reboots. The mere presence of a `.lock` file on disk never blocks subsequent runs — **do not manually delete `.lock` files while workers may be running**, as `rm` breaks mutual exclusion across inodes.
* **Diagnosing permission conflicts:** If a worker reports a lock error (`STDERR` / exit code `1`) or the maintenance drain view displays a red *“Lock error”* badge, the cause is typically a file ownership or permission mismatch (e.g., after manually running a CLI script as `root` instead of `www-data`). Verify lock health with:
  ```bash
  docker compose exec app php bin/worker.php locks:check --prune --strict
  ```
* **Network filesystems (NFS/SMB), shared-hosting clusters & multi-node setups:** When `storage/` resides on network storage or multiple nodes share a database, set `LOCK_BACKEND=db` in `.env`. ServiceAnker then uses session-scoped database advisory locks (MySQL/MariaDB, PostgreSQL, MS SQL Server) that are automatically released by the database server as soon as a crashed node disconnects, preventing stale NFS locks.

### 17.3 Audit Trail & Auditor Inspection
Under **Auditor Review Cockpit** (`/revisor`) and **Reports & Audit → Audit Log** (`/audit`, `AuditLogController`):
* Complete, chronological record of all actions with live cockpit KPIs, pagination, and pretty-printed JSON diffs.
* Filterable by full-text search, actor, action type, entity, object ID (with direct clickable drilldown links into audited entities), and date range.
* Filtered CSV evidence export (`/revisor/export` and `/audit/export`) works independently of the Reporting module (with CSV formula-injection protection and `audit.view_ip` enforcement). Access to the global audit log and its export requires global audit clearance in addition to `audit.view` (system administrator, auditor, or `service_center.view_all`) to protect confidential service centers.
* Auditors (role `revisor`) hold unrestricted read access (including an object-scoped audit trail on ticket detail pages) but cannot alter or delete any record.

### 17.4 Emergency Routines, Backup & Restore
* **Create a database backup (without plaintext passwords in process or shell arguments):**
  ```bash
  docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysqldump --single-transaction -u "$MYSQL_USER" "$MYSQL_DATABASE"' > backup_$(date +%Y%m%d).sql
  ```
* **Back up file attachments:**
  Back up the `storage/attachments/` directory along with your protected `.env` configuration file (permissions `0600`).
* **Restore from backup:**
  ```bash
  docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysql -u "$MYSQL_USER" "$MYSQL_DATABASE"' < backup_20261025.sql
  ```

### 17.5 Legal Footer Links & Public Demo Mode
For publicly reachable instances (especially in the EU/DACH region), optional footer links can be configured in `.env` alongside the AGPL-3.0 source code link (`APP_SOURCE_URL`):
* `APP_HOMEPAGE_URL` – Link to the project or documentation website (default: `https://serviceanker.org`, leave empty to hide)
* `APP_IMPRINT_URL` – Link to the legal notice / imprint (displayed in the app and login footer)
* `APP_PRIVACY_URL` – Link to the privacy policy (displayed in the app and login footer)

For dedicated evaluation or public demo instances, an opt-in **Demo Mode** (`APP_DEMO_MODE=true`) is also available (strictly leave at `false` in regular production deployments):
* **1-Click Login & Role Switcher:** Visitors can select any of the 6 standard roles (Requester, Agent, Teamlead, Approver, Auditor, Administrator) directly on the login page and switch roles at any time during operation via the demo banner.
* **Built-In Safety Locks:** All integration, webhook, directory service (LDAP/SSO/SCIM), email mailbox, external CMDB, discovery/monitoring API, AI/LLM, and SSL configurations are strictly read-only in Demo Mode (all write, test, and sync actions as well as outbound network calls are blocked). Brand identity & white-labeling (defacing protection), default user accounts, system roles, IP visibility (`audit.view_ip`), Maintenance Mode, and live database migration are likewise locked against modification.
* **Automated Reset:** Via `php cli/reset_demo.php` (cron job/SSH) or — on shared hosting without background workers — via the optional endpoint `POST /api/demo/reset` protected by `DEMO_RESET_TOKEN` (minimum 32 characters; supports `Authorization: Bearer` as well as `X-Demo-Reset-Token` and automatically uses the configured `DB_MIGRATION_USERNAME` credentials), the demo instance can be completely reset on a schedule (e.g., nightly). An exclusive file lock prevents concurrent resets (HTTP 409), a temporary maintenance flag shields active visitors from errors during re-initialization, and alongside all database tables, uploaded attachments (`storage/attachments/`, `storage/uploads/`, `storage/procurement_attachments/`) as well as custom color schemes (`storage/appearance.json`, `storage/appearance/custom-scheme.css`) are cleanly restored to factory defaults.
