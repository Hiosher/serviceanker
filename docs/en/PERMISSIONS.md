# ServiceAnker – Permissions & Roles Reference (RBAC Guide)

> **Version:** 1.7.0  
> **Target Audience:** System Administrators, Security Officers, Auditors (Revisors) & Developers  
> **Scope:** RBAC permission model (140 active permissions across 22 functional modules, 7 ITIL base types & dual-control governance)  
> **Related Documents:** [Complete Technical Documentation](TECHNICAL_DOCUMENTATION.md) · [Administrator Manual](ADMIN_MANUAL.md) · [User Manual](USER_MANUAL.md) · [Security & Hardening Guide](hardening.md)

---

## Table of Contents

1. [Architecture & Mechanics of the Permission System (RBAC)](#1-architecture--mechanics-of-the-permission-system-rbac)
    - [1.1 Three-Tier Authorization Model](#11-three-tier-authorization-model)
    - [1.2 Technical Enforcement (Defense-in-Depth)](#12-technical-enforcement-defense-in-depth)
    - [1.3 Security Invariants & Governance Safeguards](#13-security-invariants--governance-safeguards)
2. [The 7 ITIL Base Types (`UserRole`) & Standard System Roles](#2-the-7-itil-base-types-userrole--standard-system-roles)
3. [Overview of the 22 Permission Modules](#3-overview-of-the-22-permission-modules)
4. [Detailed Reference of All 140 Permissions by Module](#4-detailed-reference-of-all-140-permissions-by-module)
    - [4.1 Module `ticket` – Tickets (Incidents, Requests & Processing)](#41-module-ticket--tickets-incidents-requests--processing)
    - [4.2 Module `approval` – Approvals (Service Requests & CAB)](#42-module-approval--approvals-service-requests--cab)
    - [4.3 Module `sla` – Deadlines, Service Levels & Priority Override](#43-module-sla--deadlines-service-levels--priority-override)
    - [4.4 Module `change` – Enterprise Change Management (RfC & CAB)](#44-module-change--enterprise-change-management-rfc--cab)
    - [4.5 Module `problem` – Problem Management, Root Cause Analysis (RCA) & KEDB](#45-module-problem--problem-management-root-cause-analysis-rca--kedb)
    - [4.6 Module `major_incidents` – Major Incident Management (MIM) & Live War Room](#46-module-major_incidents--major-incident-management-mim--live-war-room)
    - [4.7 Module `canned_responses_macros` – Canned Responses & 1-Click Action Macros](#47-module-canned_responses_macros--canned-responses--1-click-action-macros)
    - [4.8 Module `cmdb` – Configuration Management Database (Inventory & Discovery)](#48-module-cmdb--configuration-management-database-inventory--discovery)
    - [4.9 Module `kb` – Knowledge Base](#49-module-kb--knowledge-base)
    - [4.10 Module `deflection` – Smart Search & Ticket Deflection](#410-module-deflection--smart-search--ticket-deflection)
    - [4.11 Module `llm` – AI & Large Language Model Configuration](#411-module-llm--ai--large-language-model-configuration)
    - [4.12 Module `service_status` – Service Status Page & Incident Communication](#412-module-service_status--service-status-page--incident-communication)
    - [4.13 Module `irm` – Identity & Rights Management (IGA / Access Governance)](#413-module-irm--identity--rights-management-iga--access-governance)
    - [4.14 Module `data` – Configurable Data Import & Export Module](#414-module-data--configurable-data-import--export-module)
    - [4.15 Module `report` – Metrics, KPI Dashboards & Reports](#415-module-report--metrics-kpi-dashboards--reports)
    - [4.16 Module `webhooks` – Webhook & Event Automation Engine](#416-module-webhooks--webhook--event-automation-engine)
    - [4.17 Module `audit` – Audit Cockpit, Audit Trail & Compliance Read Access](#417-module-audit--audit-cockpit-audit-trail--compliance-read-access)
    - [4.18 Module `admin` – System, User, Role, LDAP & Mail Administration](#418-module-admin--system-user-role-ldap--mail-administration)
    - [4.19 Module `scim` – SCIM 2.0 Enterprise Identity Provisioning (RFC 7643 / RFC 7644)](#419-module-scim--scim-20-enterprise-identity-provisioning-rfc-7643--rfc-7644)
    - [4.20 Module `auth_security` – Single Sign-On (OIDC/OAuth2) & Multi-Factor Authentication (MFA)](#420-module-auth_security--single-sign-on-oidcoauth2--multi-factor-authentication-mfa)
    - [4.21 Module `contract_and_license_management` – IT Contract Management & Software License Compliance (SAM)](#421-module-contract_and_license_management--it-contract-management--software-license-compliance-sam)
    - [4.22 Module `app_procurement` – Application Procurement & Software Onboarding](#422-module-app_procurement--application-procurement--software-onboarding)
5. [Complete Role-Permission Matrix (Master Overview)](#5-complete-role-permission-matrix-master-overview)
6. [Roadmap Status & Extension Process for Future Permissions](#6-roadmap-status--extension-process-for-future-permissions)

---

## 1. Architecture & Mechanics of the Permission System (RBAC)

ServiceAnker implements strict, audit-proof **Role-Based Access Control (RBAC)** following the **Principle of Least Privilege (PoLP)** in accordance with ISO/IEC 27001, BSI IT-Grundschutz (ORP.4), and BAIT/VAIT.

### 1.1 Three-Tier Authorization Model

Access control architecturally separates **systemic baseline behavior** (ITIL base type), **organizational role**, and **fine-grained individual permissions**:

```mermaid
flowchart LR
    U["User (users)<br/>role_id"] --> R["Role (roles)<br/>System or Custom Role"]
    R --> B["ITIL Base Type (UserRole Enum)<br/>isStaff() / isReadOnly() / isAdmin()"]
    R --> RP["Join Table (role_permissions)<br/>n:m Mapping"]
    RP --> P["Permission (permissions)<br/>slug (e.g. ticket.work)"]
```

1. **Tier 1 – ITIL Base Type ([`App\Enums\UserRole`](../../app/Enums/UserRole.php)):**  
   Every role (including every custom-defined role) strictly inherits one of the 7 fixed ITIL base types (`base_role`). This controls fundamental domain properties such as staff membership (`isStaff()`), immutable read-only protection for auditors (`isReadOnly()`), or system administrator authority (`isAdmin()`).
2. **Tier 2 – Role (`roles` / [`App\Models\Role`](../../app/Models/Role.php)):**  
   ServiceAnker ships with 6 protected ITIL system roles (`is_system = 1`) and allows administrators under `/admin/roles` to create any number of custom **Custom Roles** (`is_system = 0`, e.g., *"1st-Level Support"*, *"Facility Manager"*, *"HR Specialist"*, or *"Data Protection Officer"*) or assign them automatically via LDAP/Active Directory group mappings (`ldap_group_mappings`).
3. **Tier 3 – Fine-Grained Permission (`permissions` / [`App\Models\Permission`](../../app/Models/Permission.php)):**  
   Every operational or administrative action is represented by a unique technical identifier (`slug` following `<domain>.<action>`, e.g., `ticket.assign` or `audit.view_ip`). On login, [`AuthService`](../../app/Services/AuthService.php) and [`LdapAuthService`](../../app/Services/LdapAuthService.php) load all slugs assigned to the role into the user session (`Session::get('permissions')`).

### 1.2 Technical Enforcement (Defense-in-Depth)

Permissions are enforced across four coordinated layers:

* **Router & Middleware Layer ([`App\Middleware\RbacMiddleware`](../../app/Middleware/RbacMiddleware.php)):**  
  Routes in [`app/Config/routes.php`](../../app/Config/routes.php) declare required rights using the middleware parameter `'can:<slug>'` (or as a logical OR `'can:<slug1>,<slug2>'`). If the permission is missing, the request aborts before controller execution with **HTTP 403 Forbidden**.
* **Module Coupling ([`App\Middleware\ModuleEnabledMiddleware`](../../app/Middleware/ModuleEnabledMiddleware.php)):**  
  Optional functional modules (`module:<system_module>`) verify upfront whether the respective module is enabled system-wide. Even if a user holds e.g. `problem.view`, access remains blocked when the `problem_management` module is disabled (exception: administrators with `system.settings` or `system.modules.manage` for configuration purposes).
* **Service & Controller Layer ([`App\Core\Session::hasPermission()`](../../app/Core/Session.php)):**  
  Complex context-dependent checks (e.g., *"May the user view other users' tickets in a confidential Service Center?"* in [`TicketTransferService`](../../app/Services/TicketTransferService.php) or *"Are IP addresses masked in CSV exports?"* in [`ReportingService`](../../app/Services/ReportingService.php)) are performed directly in domain logic.
* **Presentation Layer (`views/`):**  
  Buttons, navigation entries ([`views/partials/sidebar.php`](../../views/partials/sidebar.php)), and form controls are rendered only when the corresponding permission is present.

### 1.3 Security Invariants & Governance Safeguards

> [!IMPORTANT]
> **Mandatory Security Rules in the Permission Core:**  
> The following three safeguards are hardcoded into [`RbacMiddleware`](../../app/Middleware/RbacMiddleware.php), [`RoleService`](../../app/Services/RoleService.php), and [`UserService`](../../app/Services/UserService.php) and cannot be bypassed even by administrators:

1. **Strict Write Prohibition for Auditors (`Read-Only Invariant`):**  
   Every role with base type `UserRole::REVISOR` (`isReadOnly() === true`) is rejected at the application layer in [`RbacMiddleware`](../../app/Middleware/RbacMiddleware.php) with `HTTP 403 Forbidden` for all state-changing HTTP methods (`POST`, `PUT`, `PATCH`, `DELETE`), with `POST /logout` (plus permitted employee self-service/approval paths as governed by `RevisorReadOnlyMiddleware`) as the sole technical exception. An auditor can never inadvertently receive operational IT write privileges via the permission matrix.
2. **Non-Revocable Core Permissions (`Lockout Protection`):**  
   The three core permissions **`user.manage`**, **`role.manage`**, and **`system.settings`** (`RoleService::CORE_ADMIN_PERMISSIONS`) can never be stripped from the `admin` system role—neither through the WebGUI nor via crafted POST requests. In addition, [`UserService`](../../app/Services/UserService.php) prevents the last active administrator account from being deactivated or reassigned to a non-admin role.
3. **Technical Four-Eyes Principle (`Dual Control`) & Strict Permissions (`STRICT_PERMISSIONS`):**  
   Highly sensitive permissions such as **`audit.view_ip`** and **`approval.override`** (both permanently anchored in `RoleService::DUAL_CONTROL_PERMISSIONS` and `Session::STRICT_PERMISSIONS` without admin wildcard) as well as security-critical administrative permissions (`user.manage`, `role.manage`, `system.settings`, `auth_security.manage`, `ldap.manage`, `scim.manage`, `admin.database.manage`, `mail_account.manage`, `webhook.manage`, `cmdb.external.manage`, `system.modules.manage`) are protected by Dual Control by default (`requires_dual_control = 1`). Granting them in the permission matrix (`/admin/roles/{id}/permissions`) or removing the Dual-Control flag under `/admin/roles/dual-control` generates an approval request in `permission_grant_requests` (`status = 'pending'`). Only when a **second, distinct administrator** (`reviewer_user_id !== requested_by_user_id` and `reviewer_user_id !== target_user_id`) reviews and approves the request under `/admin/roles` does the change take effect. Removing Dual Control from `audit.view_ip` or `approval.override` is permanently blocked; `approval.override` is assigned to **no** role by default (not even `admin`). Likewise, **`system.modules.manage`** enforces Technical Dual Control when enabling or disabling system modules.

---

## 2. The 7 ITIL Base Types (`UserRole`) & Standard System Roles

Every role in ServiceAnker is grounded in one of the 7 ITIL base types defined in [`App\Enums\UserRole`](../../app/Enums/UserRole.php):

| Base Type (`UserRole`) | Display Name | `isStaff()` | `isReadOnly()` | `isAdmin()` | System Role (`roles.slug`) | Business Purpose & ITIL Responsibility |
| :--- | :--- | :---: | :---: | :---: | :---: | :--- |
| **`requester`** | Requester | ❌ No | ❌ No | ❌ No | `requester` (*System Role*) | End user in the Self-Service Portal. Reports incidents, submits service requests from the catalog, uses Smart Search / Knowledge Base, and tracks own tickets. |
| **`agent`** | Agent | ✅ Yes | ❌ No | ❌ No | `agent` (*System Role*) | Operational 1st-/2nd-/3rd-level Service Desk support. Processes assigned tickets, writes internal notes and emails, maintains CMDB assets, and uses canned responses/macros. |
| **`teamlead`** | Team Lead | ✅ Yes | ❌ No | ❌ No | `teamlead` (*System Role*) | Service Owner & Team Lead (Hybrid **"Capability × Mandate"** model, `F-095`). Global leadership permissions apply fail-closed strictly in Service Centers with an explicit team lead mandate (`member_role = 'lead'`); in other assigned centers (`agent`), the user acts purely as a regular agent. |
| **`approver`** | Approver | ❌ No | ❌ No | ❌ No | `approver` (*System Role*) | Line manager, cost center owner, or Change Advisory Board (CAB) member. Decides on approval requests for Service Requests, Changes, and IRM access requests. |
| **`revisor`** | Auditor (Revisor) | ❌ No | ✅ **Yes** | ❌ No | `revisor` (*System Role*) | Internal IT auditor, external financial auditor, or Data Protection Officer. Holds system-wide read access to tickets, audit logs, configurations, IRM, and reports, retains employee self-service (report tickets, view/request own access), and may render departmental approvals for direct reports. Operational processing of third-party tickets and IT mutations are strictly blocked. |
| **`asset_manager`** | Asset Manager | ✅ Yes | ❌ No | ❌ No | `asset_manager` (*System Role*) | Full-featured role for hardware, software, contract, and license managers (`isStaff() = true`): maintains Configuration Items (CMDB including SACM baselines, drifts, topology & external sync), IT contracts & software licenses (SAM including DIN 66399 disposal), CMDB import/export, QR labels, discovery scanners, Go-Live transitions (`procurement.transition`), and personal employee self-service. |
| **`admin`** | Administrator | ✅ Yes | ❌ No | ✅ **Yes** | `admin` (*System Role*) | Overall platform administrator. Holds full access to all system, security, user, role, integration, and database settings. |

> [!IMPORTANT]
> **Service-Center-Scoped Teamlead Governance (`F-095`, Option A "Capability × Mandate"):**  
> Global RBAC (`roles` / `role_permissions`) always remains the **capability ceiling**—assigning `member_role = 'lead'` in a Service Center **never** grants hidden RBAC permissions outside the role matrix. Conversely, SC-scoped leadership actions (`sla.override`, `canned_response.manage`, `macro.manage`, `template.manage`, `service_status.manage`, `problem.close`, `major_incident.declare/manage/broadcast/close`, `procurement.manage/gate.*`) and leadership views (`csat.view`, `mail_monitor.view`, `report.view`, `procurement.reporting`, `vulnerability.report` without `service_center.view_all`) are enforced **fail-closed** via `ServiceCenterScopeService` strictly to Service Centers where the user holds `member_role = 'lead'` (directly, via a custom group, or via LDAP mapping). Only true System Administrators (`role_slug === 'admin'`, never custom roles with `base_role = 'admin'`) bypass this mandate check. Disciplinary IRM team views (`/irm/team-access`) remain intentionally tied to the organizational position hierarchy (`supervisor_position_id`).

---

## 3. Overview of the 22 Permission Modules

In the database (`permissions.module`) and the visual permission matrix (`/admin/roles/{id}/permissions`), the **140 permissions** are organized into the following **22 functional modules**:

| No. | Module Key (`module`) | Display Name in Permission Matrix | Permission Count | Coupled System Module (`SystemModule`) | Brief Description of Functional Area |
| :---: | :--- | :--- | :---: | :--- | :--- |
| **1** | `ticket` | Tickets (Incidents, Requests, Changes) | **13** | `ticketing` | Creating, viewing, working, assigning, reclassifying, linking, collaborating, ad-hoc approvals, transferring, and replying to tickets. |
| **2** | `approval` | Approvals | **2** | `ticketing` | Business and financial approval or rejection of assigned workflows plus optional Dual-Control override privilege for exceptional approvals. |
| **3** | `sla` | Deadlines & Priorities | **1** | `sla_escalation` | Manual override of calculated priorities and SLA targets with mandatory justification. |
| **4** | `change` | Change Management (RfC & CAB) | **7** | `change_management` | Planning, submission, CAB control, editing, approval, implementation, and emergency authorization of infrastructure changes. |
| **5** | `problem` | Problem Management & RCA | **8** | `problem_management` | Root Cause Analysis (RCA), incident grouping, workaround broadcasts, and KEDB maintenance. |
| **6** | `major_incidents` | Major Incident Management & War Room | **6** | `major_incidents` | Escalating critical major outages, live war-room coordination, stakeholder broadcasts, and PIR. |
| **7** | `canned_responses_macros` | Canned Responses & Action Macros | **6** | `canned_responses_macros` | Using and maintaining standardized reply templates and multi-step 1-click ticket macros. |
| **8** | `cmdb` | Inventory (CMDB & Discovery) | **11** | `cmdb` | Viewing and managing Configuration Items, baselines, drifts, topology, external federation, and discovery ingest keys. |
| **9** | `kb` | Knowledge Base | **2** | `knowledge_base` | Reading, authoring, and publishing resolution articles and guides in the Knowledge Base. |
| **10** | `deflection` | Search & Resolution Suggestions | **2** | `knowledge_base` | Using intelligent pre-ticket search (Ticket Deflection) and analyzing deflection rates. |
| **11** | `llm` | AI & Language Models (LLM) | **2** | *(Core / AI)* | Viewing and configuring local/hybrid LLM integrations (Ollama / OpenAI-compatible) and AI tasks. |
| **12** | `service_status` | Service Status & Maintenance Windows | **1** | `status_page` | Read access to the service health dashboard, scheduled maintenance windows, and active incident banners. |
| **13** | `irm` | Identity & Rights Management (IRM) | **12** | `irm` | Position-based target entitlements, access requests, target-system reconciliation, and recertifications. |
| **14** | `data` | Data Import & Export | **6** | *(Core / Data)* | Field mapping templates, CSV/JSON/Excel bulk imports, exports, and audit-proof import history. |
| **15** | `report` | Metrics & Reports | **2** | `reporting` | Viewing management KPIs, SLA compliance rates, and exporting compliance/performance reports (CSV/PDF). |
| **16** | `webhooks` | Webhooks & Event Automation | **2** | `webhooks` | Outbound event webhooks (HMAC-SHA256) and inbound monitoring tokens (Zabbix, Checkmk, Prometheus). |
| **17** | `audit` | Audit Trail & Compliance Review | **6** | *(Core / Governance)* | Audit Cockpit, append-only audit trail, unmasked IP inspection (Dual Control), and read-only audit access. |
| **18** | `admin` | System & Users (Administration) | **24** | *(Core / Admin)* | Users, roles, Service Centers, categories, templates, LDAP, mail servers, SSL/TLS, GDPR, database, modules & notifications. |
| **19** | `scim` | SCIM 2.0 Identity Provisioning | **2** | `scim` | Standardized REST endpoints for IdP user and group provisioning (RFC 7643 / RFC 7644). |
| **20** | `auth_security` | Single Sign-On & MFA | **3** | *(Core / Security)* | OIDC Single Sign-On, role-based MFA enforcement, and personal TOTP second-factor management. |
| **21** | `contract_and_license_management` | IT Contract & License Management (SAM) | **9** | `contract_and_license_management` | Maintenance contracts, deadline monitoring, software license pools, assignments, and disposal certificates. |
| **22** | `app_procurement` | Application Procurement & Software Onboarding | **13** | `app_procurement` | Software/SaaS procurement requests, WebGUI blueprints, specialist gates (ISO, DPO, Architecture), Go-Live transition, email workflow, and PDF dossier. |
| **$\sum$** | **22 Modules** | **Total Active Permissions** | **140** | | |

---

## 4. Detailed Reference of All 140 Permissions by Module

Below, all **140 active permissions** are documented grouped by their functional module. Each table lists the exact technical slug, official short description, specific business and technical effect (including protected routes and controller actions), and default role assignment.

---

### 4.1 Module `ticket` – Tickets (Incidents, Requests & Processing)

Controls the complete operational lifecycle of **Incidents** and **Service Requests** in the `ticketing` module.

| Permission Slug | Official Short Description | Detailed Purpose & Technical Effect | Default Roles |
| :--- | :--- | :--- | :--- |
| **`ticket.create`** | Create new incidents and service requests | Allows opening intake forms and submitting new incidents (`GET/POST /tickets/create-incident`, `POST /tickets/incident`), service requests (`GET/POST /tickets/create-request`, `POST /tickets/request`), and changes (`GET/POST /tickets/create-change`). Displays ticket creation buttons in the portal and sidebar. | `requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`ticket.view.own`** | View own submitted tickets | Baseline permission for end users in the Self-Service Portal (`/tickets`, `/tickets/{id}`): allows viewing, tracking, commenting on, and replying exclusively to tickets where the logged-in user is recorded as the requester (`requester_id`). | `requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`ticket.view.all`** | View all tickets in the system | Unlocks the agent and auditor views in the ticket list (`/tickets`) and on the dashboard (`/`). Users with this permission see not only their own submissions, but all tickets in their assigned Service Centers (or, combined with `service_center.view_all`, all tickets system-wide including confidential areas). | `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`ticket.work`** | Work on tickets, change status, and write internal notes | Primary operational agent permission: allows transitioning ticket status along the State Machine, posting internal agent notes (`is_internal = 1`), toggling subtasks (`POST /tickets/{id}/subtasks/{subtaskId}/toggle`), applying KEDB workarounds (`POST /tickets/{id}/apply-workaround`), using AI ticket assistants (summary, triage, KB draft under `/api/tickets/{id}/ai/*`), and operationally maintaining CMDB items and KB articles. | `agent`, `teamlead`, `admin` |
| **`ticket.assign`** | Assign tickets to agents or groups | Allows assigning a ticket to a specific agent (`assigned_agent_id`) or assignment group (`assigned_group`) via `POST /tickets/{id}/assign` and via the Sticky Action Bar in the ticket detail view. | `agent`, `teamlead`, `admin` |
| **`ticket.link_master`** | Group incidents into Master/Child tickets | During widespread outages, allows linking individual incidents (child tickets) to a parent Master Incident (`parent_ticket_id`) so status updates and resolutions can be managed centrally from the master ticket. | `agent`, `teamlead`, `admin` |
| **`ticket.transfer_center`** | Move/transfer tickets to another Service Center | Enables cross-departmental routing (Enterprise Service Management, `F-002`) of a ticket to another Service Center (e.g., from *IT Service* to *HR* or *Operations*) via `POST /tickets/{id}/transfer-center` or `POST /api/tickets/{id}/transfer-center`, including automatic SLA and numbering adjustments. | `agent`, `teamlead`, `admin` |
| **`ticket.reclassify`** | Reclassify tickets between Incident and Service Request | Enables audit-proof in-place reclassification between Service Request (`SRQ#`) and Incident (`INC#`) via `POST /tickets/{id}/reclassify`, AI triage (`POST /api/tickets/{id}/ai/apply-triage`), and the combined escalation endpoints `POST /tickets/{id}/reclassify-and-declare-major` (additionally requires `major_incident.declare` + SC lead mandate) and `POST /tickets/{id}/reclassify-and-problem` (additionally requires `problem.create`/`problem.link_incident`, `F-117`). Issues a new type-conformant ticket number, permanently archives the previous number as an alias (`ticket_number_aliases`), and preserves `sla.override`/`F-095` as well as all integrity guardrails. | `agent`, `teamlead`, `admin` |
| **`ticket.collaborate`** | Invite additional users, groups, IRM positions, or Service Centers to collaborate on tickets | Allows agents of the leading Service Center to invite active users (including non-staff domain experts, excluding the original requester), ServiceAnker Custom Groups, LDAP groups, IRM positions, and other Service Centers for collaboration without transferring the ticket (`POST /tickets/{id}/collaborations`), as well as removing collaborations (`POST /tickets/{id}/collaborations/{collaborationId}/remove`, `F-077`). Confidential Service Centers require explicit disclosure confirmation (`confidential_acknowledged`). | `agent`, `teamlead`, `admin` |
| **`ticket.approval.request`** | Request ad-hoc approvals during ticket handling and cancel pending ad-hoc requests | Allows agents of the leading Service Center to request one or more ad-hoc approvals on Incidents and Service Requests (person + optional deputy, requester's IRM supervisor, IRM position, Custom Group, or LDAP group with configurable multi-eye quorum via `POST /tickets/{id}/approvals/request`) and cancel pending ad-hoc approvals with a mandatory reason (`POST /tickets/{id}/approvals/{approvalId}/cancel`, `F-077`). | `agent`, `teamlead`, `admin` |
| **`ticket.email.send`** | Compose and send emails from incidents and requests to requesters and third parties | Unlocks the integrated email composer in the ticket view (`POST /tickets/{id}/email`, `F-013` / `F-022`) and the AI reply assistant (`POST /api/tickets/{id}/ai/suggest-reply`, `F-028`) to send outbound emails (including CC, quoted history, and attachments) directly via the Service Center mailbox. | `agent`, `teamlead`, `admin` |
| **`template.use`** | Apply templates for incidents and service requests | Enables selecting and applying predefined ticket and Service Catalog templates during ticket creation and processing (`/api/templates/{id}`, `F-001`), automatically prepopulating mandatory fields, checklists (subtasks), and default priorities. | `agent`, `teamlead`, `admin` |
| **`category.view`** | View categories and Service Center mappings | Grants read access to categories and their Service Center assignments via the WebGUI (`/admin/categories`) and REST API (`GET /api/categories`) for consistent classification of tickets and templates (F-044). | `agent`, `teamlead`, `approver`, `revisor`, `admin` |

---

### 4.2 Module `approval` – Approvals (Service Requests & CAB)

Controls formal approval workflows within Service Requests requiring authorization and workflow steps.

| Permission Slug | Official Short Description | Detailed Purpose & Technical Effect | Default Roles |
| :--- | :--- | :--- | :--- |
| **`approval.decide`** | Approve or reject Service Requests and Changes | Authorizes managers, cost center owners, department heads, and CAB members to formally **approve (`approved`)** or **reject (`rejected`)** (with mandatory rationale) pending approval requests (`ticket_approvals`) **explicitly assigned to them** (or delegated via active deputyship) via `POST /tickets/{id}/approvals/decide`. Every decision is recorded immutably in the audit trail and automatically advances the ticket status. **Important (F-079):** Neither `approval.decide` nor the `admin` role grants blanket override authority over unassigned approvals. | `approver`, `revisor`, `admin` |
| **`approval.override`** | Decide unassigned approvals, CAB sign-offs, procurement review gates, and IRM recertifications with mandatory justification (Dual Control) | **High-Sensitivity Privilege (Opt-In, Permanently Dual-Control-Protected & `STRICT_PERMISSIONS`, F-079):** Enables explicitly authorized roles to decide pending approvals across all four domains (Tickets/Service Requests incl. ad-hoc approvals, Change Management/CAB, Application Procurement review gates, and IRM recertification campaigns) without being regularly assigned. **Mandatory Safeguards:** (1) Assigned to **no** role by default (not even `admin`), excluded from the admin wildcard; granting requires Technical Dual Control (`RoleService::DUAL_CONTROL_PERMISSIONS`), which cannot be disabled; (2) enforces a **mandatory justification** even on positive approval; (3) self-approval locks and confidential Service Center isolation remain strictly enforced (read-only auditors excluded); (4) counts as a single regular vote in multi-eye quorums; (5) never floods personal pending lists and is transparently marked via `is_override = 1`, `decision_mode = 'override'` in `audit_logs`, and a dedicated UI badge. | `–` *(Opt-In; Dual-Control grant required)* |

---

### 4.3 Module `sla` – Deadlines, Service Levels & Priority Override

Protects calculated Service Level deadlines against unauthorized tampering.

| Permission Slug | Official Short Description | Detailed Purpose & Technical Effect | Default Roles |
| :--- | :--- | :--- | :--- |
| **`sla.override`** | Override SLA profile or priority with mandatory justification | By default, ServiceAnker calculates ticket priority (`P1` through `P4`) deterministically from *Impact × Urgency*. This permission allows team leads and administrators via `POST /tickets/{id}/priority` to manually override Impact, Urgency, or Priority retroactively. The system enforces a **mandatory justification**, recalculates target deadlines (`response_due_at`, `resolution_due_at`), and writes an immutable audit log entry. | `teamlead`, `admin` |

---

### 4.4 Module `change` – Enterprise Change Management (RfC & CAB)

Controls ITIL-compliant Change Management (`F-018`, system module `change_management`) including the Change Calendar, collision detection, phase model, and emergency patches.

| Permission Slug | Official Short Description | Detailed Purpose & Technical Effect | Default Roles |
| :--- | :--- | :--- | :--- |
| **`change.view`** | Access Change overview, Change Calendar, and Change details | Grants read access to the Change Management cockpit (`/changes`), visual change and maintenance calendar (`/changes/calendar`), collision check (`/api/changes/conflicts`), and all Request for Change (RfC) details such as risk assessment, rollback plan, and CAB votes. | `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`change.create`** | Create and submit Change Requests (RfC) | Allows creating and submitting new Standard, Normal, and Emergency Changes via `/tickets/create-change` or `POST /tickets/change` (and standalone `/changes/create`), as well as spawning an RfC directly from a Problem ticket. | `agent`, `teamlead`, `admin` |
| **`change.implement`** | Execute Changes, transition phases, and complete Post-Implementation Review (PIR) | Authorizes change implementers to move approved changes through operational phases (`scheduled` $\rightarrow$ `implementing` $\rightarrow$ `pir_review` $\rightarrow$ `completed`) via `POST /tickets/{id}/change-phase` / `/changes/{id}/phase`, record the implementation outcome (`ChangeOutcome`), and complete the Post-Implementation Review (PIR). | `agent`, `teamlead`, `admin` |
| **`change.manage`** | Manage deployment types, Change templates, and emergency escalations | Process-owner permission (Change Manager): permits overarching governance of all changes, administration of deployment types (`/admin/change-deployment-types`), coordination of CAB reviews, and overriding phase holds during escalations. | `teamlead`, `admin` |
| **`change.approve_emergency`** | Expedited and post-hoc approval for Emergency Patches | Specialized emergency authority for the Emergency CAB (ECAB): permits expedited approval or mandatory **retrospective approval (Post-hoc Approval)** for critical Emergency Changes that had to be deployed immediately to avert active security breaches or production outages. | `teamlead`, `approver`, `admin` |
| **`change.edit`** | Edit Change Requests, assignments, comments, attachments, subtasks, and emails | Authorizes staff to maintain standalone Changes (`/changes/{id}`), including assignment, checklists/subtasks, file attachments, bidirectional email communication, SACM CI attributes, and optional ticket links (F-071). | `agent`, `teamlead`, `admin` |
| **`change.approve`** | Approve and reject Change Requests in CAB and workflow approvals | Authorizes Change Advisory Board (CAB) members and business approvers to formally review and decide open change approval steps **assigned to them** (or delegated via active deputyship) on `/changes/{id}` and in the Order Hub `/orders` (F-071 / F-079). Without assignment, neither `change.approve` nor `teamlead` or `admin` permits deciding unassigned steps (except with explicitly granted Dual-Control `approval.override`). | `teamlead`, `approver`, `admin` |

---

### 4.5 Module `problem` – Problem Management, Root Cause Analysis (RCA) & KEDB

Controls ITIL Problem Management (`F-031`, system module `problem_management`) for sustainably eliminating recurring incident root causes and maintaining the Known Error Database (KEDB).

| Permission Slug | Official Short Description | Detailed Purpose & Technical Effect | Default Roles |
| :--- | :--- | :--- | :--- |
| **`problem.view`** | View Problem tickets and root cause analyses | Grants read access to the Problem register (`/problems`), individual Problem detail views (`/problems/{id}`), documented Root Cause Analysis (RCA), KEDB entries, and search APIs (`/api/problems/search`, `/api/problems/search-incidents`). | `agent`, `teamlead`, `revisor`, `admin` |
| **`problem.create`** | Create new Problem tickets | Allows creating new Problem records (`PRB-YYYY-NNNN` / `PRB#...`) via `GET /problems/create` and `POST /problems`—both standalone and directly from an existing incident. | `agent`, `teamlead`, `admin` |
| **`problem.edit`** | Edit Problem tickets and RCA | Allows maintaining the Root Cause Analysis (`POST /problems/{id}/rca`), changing problem status (`POST /problems/{id}/status`), linking/unlinking affected CMDB assets (`POST /problems/{id}/link-asset`), publishing a Known Error to the KEDB (`POST /problems/{id}/publish-kedb`), and generating a follow-up Change Request (`POST /problems/{id}/create-change`). | `agent`, `teamlead`, `admin` |
| **`problem.link_incident`** | Link and unlink Incidents with Problems | Allows support agents and team leads to associate individual incidents with an existing Problem ticket or detach the link (`POST /tickets/{id}/link-problem`, `POST /tickets/{id}/unlink-problem`, `POST /problems/{id}/link-incident`). | `agent`, `teamlead`, `admin` |
| **`problem.broadcast`** | Broadcast workaround to linked Incidents | Allows distributing a documented KEDB workaround or resolution via `POST /problems/{id}/broadcast-workaround` with a single click to **all** open incidents linked to the problem (bulk update including comment and optional status change). | `agent`, `teamlead`, `admin` |
| **`problem.close`** | Close Problem tickets | Authorizes formally resolving (`POST /problems/{id}/resolve`) and finally closing (`POST /problems/{id}/close`) a Problem ticket once root cause remediation succeeds. | `teamlead`, `admin` |
| **`problem.manage`** | Fully manage Problem Management | Overarching process-owner permission for the Problem Manager providing unrestricted control over all Problem records and KEDB lifecycles. | `admin` |
| **`problem.delete`** | Permanently delete Problem tickets | Critical permission (`POST /problems/{id}/delete`): permits deleting erroneously created Problem tickets (provided no audit-relevant locks apply) with full audit log recording. | `admin` |

---

### 4.6 Module `major_incidents` – Major Incident Management (MIM) & Live War Room

Controls crisis and major outage management (`F-033`, system module `major_incidents`) including swarming teams, real-time War Room, and Post-Incident Review (PIR).

| Permission Slug | Official Short Description | Detailed Purpose & Technical Effect | Default Roles |
| :--- | :--- | :--- | :--- |
| **`major_incident.view`** | View Major Incidents and War Rooms | Grants access to the Major Incident cockpit (`/major-incidents`), Live War Room view (`/major-incidents/{id}/war-room`), real-time timeline (`/api/major-incidents/{id}/timeline`), and Post-Incident Review (`/major-incidents/{id}/pir`). | `agent`, `teamlead`, `revisor`, `admin` |
| **`major_incident.declare`** | Escalate Incidents to Major Incidents | Authorizes incident managers and team leads to officially promote a standard incident ticket to a **Major Incident** (`MIM`) via `POST /tickets/{id}/declare-major`, automatically opening a dedicated War Room. | `teamlead`, `admin` |
| **`major_incident.contribute`** | Collaborate in the War Room and post timeline entries | Allows technical swarming team members to record diagnostic findings, hypotheses, and actions into the chronological crisis timeline (`POST /major-incidents/{id}/timeline`, `POST /api/major-incidents/{id}/timeline`). | `agent`, `teamlead`, `admin` |
| **`major_incident.broadcast`** | Send stakeholder broadcasts | Permits composing and sending official executive and stakeholder status bulletins (`POST /major-incidents/{id}/broadcast`) from the War Room, coupled with outage banners on the Status Page. | `teamlead`, `admin` |
| **`major_incident.manage`** | Coordinate Major Incident Management and swarm teams | Incident Commander permission (Major Incident Manager): allows steering MIM phase status (`POST /major-incidents/{id}/status`), pinning critical timeline findings (`POST /major-incidents/{id}/timeline/{entryId}/pin`), and adding/removing responders with specific crisis roles (`POST /major-incidents/{id}/responders`). | `teamlead`, `admin` |
| **`major_incident.close`** | Close Major Incidents and approve PIR | Authorizes formally closing a Major Incident and saving/approving the mandatory **Post-Incident Review (PIR)** (`POST /major-incidents/{id}/pir` including lessons learned, outage metrics, and follow-up Problems). | `teamlead`, `admin` |

---

### 4.7 Module `canned_responses_macros` – Canned Responses & 1-Click Action Macros

Controls Service Desk productivity tools (`F-032`, system module `canned_responses_macros`).

| Permission Slug | Official Short Description | Detailed Purpose & Technical Effect | Default Roles |
| :--- | :--- | :--- | :--- |
| **`canned_response.view`** | View Canned Responses | Grants read access to the standardized reply template library (`/admin/canned-responses`, `/api/canned-responses`) including placeholder preview and Service Center scoping. | `agent`, `teamlead`, `revisor`, `admin` |
| **`canned_response.use`** | Use Canned Responses in ticket editor and email composer | Unlocks the quick picker for canned responses in the ticket comment editor and email composer (`/api/canned-responses`), including automatic substitution of ticket variables (e.g., `{{ticket.number}}`, `{{requester.first_name}}`). | `agent`, `teamlead`, `admin` |
| **`canned_response.manage`** | Create, edit, and delete Canned Responses | Permits creating, editing, enabling/disabling, and deleting global or Service Center-specific canned responses via `POST /admin/canned-responses*`. | `teamlead`, `admin` |
| **`macro.view`** | View 1-Click Action Macros and their action chains | Grants read access to configured 1-click macros and their defined action sequences under `/admin/macros` and `/api/macros`. | `agent`, `teamlead`, `revisor`, `admin` |
| **`macro.use`** | Execute 1-Click Action Macros on tickets | Allows agents to transactionally execute a multi-step action macro (e.g., *"Set status to Resolved + insert standard reply + assign to 2nd-Level"*) on a ticket with a single click via `POST /tickets/{id}/apply-macro` or `POST /api/tickets/{id}/apply-macro`. | `agent`, `teamlead`, `admin` |
| **`macro.manage`** | Create, edit, and delete 1-Click Action Macros | Permits creating, modifying, enabling/disabling, and deleting macro definitions and action chains via `POST /admin/macros*`. | `teamlead`, `admin` |

---

### 4.8 Module `cmdb` – Configuration Management Database (Inventory & Discovery)

Controls management of hardware, software, network, and infrastructure assets (`Configuration Items`, `F-010`, system module `cmdb`).

| Permission Slug | Official Short Description | Detailed Purpose & Technical Effect | Default Roles |
| :--- | :--- | :--- | :--- |
| **`cmdb.view`** | View Configuration Items (assets) and dependencies | Grants read access to the CMDB asset directory (`/cmdb`), asset detail view (`/cmdb/{id}`) including topology/dependency tree (`ci_relationships`), the Configuration Health Dashboard (`/cmdb/health`, read-only, F-113), QR/barcode label printing (`/cmdb/{id}/label`), and mobile scan view (`/cmdb/scan/{assetTag}`). | `agent`, `teamlead`, `approver`, `revisor`, `asset_manager`, `admin` |
| **`cmdb.manage`** | Create and edit Configuration Items | Permits full administration of Configuration Items, maintenance of type-specific JSON attribute templates (`/admin/cmdb/templates`, `/admin/cmdb/templates/{type}`), and management of API keys for external discovery scanners (`/admin/cmdb/api-keys`). | `agent`, `teamlead`, `asset_manager`, `admin` |
| **`cmdb.api_ingest`** | Use CMDB Ingest API for discovery scanners | Technical permission for automated ingestion of hardware and software inventory data via the REST endpoint `POST /api/v1/cmdb/ingest` (e.g., from Lansweeper, Microsoft Intune, OCS Inventory, or Ansible Facts). | `asset_manager`, `admin` |
| **`cmdb.baseline_manage`** | Create, freeze, approve, and compare configuration baselines | Allows creating and managing target configuration states (`/cmdb/baselines`), approving baselines (`POST /cmdb/baselines/{id}/approve`), and calculating side-by-side diffs (`/cmdb/baselines/{id}/diff`, F-043). | `teamlead`, `approver`, `admin` |
| **`cmdb.drift_manage`** | Resolve, accept, or remediate detected Configuration Drifts | Authorizes resolving unauthorized changes in the Drift Cockpit (`/cmdb/drifts`, `POST /cmdb/drifts/{id}/resolve`) by accepting the drift into the baseline or triggering rollback (F-043). | `admin` |
| **`cmdb.drift_view`** | View detected Configuration Drifts and deviations | Grants visibility into open and historical Configuration Drifts in the cockpit (`/cmdb/drifts`) and drift alerts on individual CIs (F-043). | `agent`, `teamlead`, `revisor`, `admin` |
| **`cmdb.policy_manage`** | Manage and manually run Configuration Health & Policy rules | Authorizes creating, editing, enabling/disabling, and deleting (custom) CMDB policy rules (`POST /cmdb/health/rules*`) as well as running manual policy audits (`POST /cmdb/health/run`, F-043, F-113). Read-only access to `/cmdb/health` is already covered by `cmdb.view`. | `teamlead`, `asset_manager`, `admin` |
| **`cmdb.topology_view`** | View interactive topology and blast-radius maps | Grants access to the interactive topology graph (`/cmdb/{id}/topology`, `/api/v1/cmdb/{id}/topology`) and cascade blast-radius analysis (F-043). | `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`cmdb.external.manage`** | Manage external CMDB connectors and credentials | Permits full administration of external CMDB connections (`/admin/cmdb/external`), adding/editing providers (e.g., i-doit), storing encrypted API tokens, and configuring sync intervals (F-045). | `admin` |
| **`cmdb.external.sync`** | Trigger manual CMDB synchronization and check status | Permits triggering manual inbound synchronizations (`POST /admin/cmdb/external/{id}/sync-now`) and reviewing sync status and connection diagnostics (F-045). | `teamlead`, `admin` |
| **`cmdb.external.resolve_conflicts`** | View and resolve CMDB attribute conflicts | Authorizes viewing the conflict queue (`/admin/cmdb/external/conflicts`) and applying manual conflict resolutions (`local_wins`, `remote_wins`, `ignore`, F-045). | `teamlead`, `admin` |
| **`location.view`** | View sites, buildings, floors, and rooms | Grants read access to the module-independent **Locations & Rooms** section (`/locations`, `LocationController`, F-126) including hierarchy and usage counts. | `agent`, `teamlead`, `asset_manager`, `revisor`, `admin` |
| **`location.manage`** | Create, edit, deactivate, and delete sites, buildings, floors, and rooms | Allows full maintenance of the location hierarchy (`POST /locations*`, F-126) – deliberately decoupled from `system.settings` and `cmdb.manage` so teams such as Facility Management can maintain locations via a dedicated custom role. | `asset_manager`, `admin` |

---

### 4.9 Module `kb` – Knowledge Base

Controls access to resolution articles, FAQs, and operational guides (`knowledge_base`).

| Permission Slug | Official Short Description | Detailed Purpose & Technical Effect | Default Roles |
| :--- | :--- | :--- | :--- |
| **`kb.view`** | Read Knowledge Base articles | Permits searching and reading Knowledge Base articles (`/kb`, `/kb/{id}`) and submitting helpfulness ratings (`POST /kb/{id}/helpful`). Note: Requesters (`requester`) see only articles marked public (`is_public = 1`), whereas internal roles can also view internal runbooks (`is_public = 0`). | `requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`kb.manage`** | Author and publish Knowledge Base articles | Permits creating, editing, and publishing Knowledge Base articles (`POST /kb`) including keyword maintenance (`keywords`) for ticket deflection as well as adopting AI-generated article drafts from resolved tickets. | `agent`, `teamlead`, `admin` |

---

### 4.10 Module `deflection` – Smart Search & Ticket Deflection

Controls AI- and full-text-assisted pre-submission search to prevent avoidable tickets (`F-012`).

| Permission Slug | Official Short Description | Detailed Purpose & Technical Effect | Default Roles |
| :--- | :--- | :--- | :--- |
| **`deflection.use`** | Use Smart Search and Ticket Deflection | Permits using real-time Smart Search (`/api/smart-search`, `/api/deflection`) before submitting a ticket and confirming *"This article solved my issue"* (`POST /api/deflection/track`), thereby deflecting a ticket. | `requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`deflection.view`** | View Ticket Deflection statistics and logs | Allows team leads, auditors, and administrators to review deflection analytics (`deflection_logs`): which search queries were entered, which KB articles successfully deflected tickets, and where knowledge gaps exist. | `teamlead`, `revisor`, `admin` |

---

### 4.11 Module `llm` – AI & Large Language Model Configuration

Controls configuration of the modular AI core (`F-012`, `F-027`, `F-028`) in compliance with the 6 AI Governance Guardrails ([`docs/ai_guidelines.md`](../ai_guidelines.md)).

| Permission Slug | Official Short Description | Detailed Purpose & Technical Effect | Default Roles |
| :--- | :--- | :--- | :--- |
| **`llm_config.view`** | View LLM configuration and test status | Grants read access to configured language models (on-premise Ollama / OpenAI-compatible endpoints), timeout parameters, per-task model mappings (`AiTask`), and connectivity status under `/admin/llm`. | `teamlead`, `revisor`, `admin` |
| **`llm_config.manage`** | Manage LLM configuration for Smart Search and Intent Detection | Permits configuring LLM endpoints, API keys (AES-256-GCM encrypted), temperature and token limits, customizing or resetting task-specific system prompts (`POST /admin/llm/task`, `POST /admin/llm/task/reset-prompt`), and running live model tests (`/api/admin/llm/test-connection`, `/api/admin/llm/test-task`). | `admin` |

---

### 4.12 Module `service_status` – Service Status Page & Incident Communication

Controls visibility of the central Service Health Dashboard (`F-009`, system module `status_page`).

| Permission Slug | Official Short Description | Detailed Purpose & Technical Effect | Default Roles |
| :--- | :--- | :--- | :--- |
| **`service_status.view`** | View Status Page, maintenance windows, and outages | Grants access to the administration overview of monitored IT services, scheduled maintenance windows, and active incident broadcast banners at `GET /admin/services` (in addition to the public Status Page `/status`). | `agent`, `teamlead`, `revisor`, `admin` |

*(Note: The write counterpart `service_status.manage` resides in the [`admin`](#418-module-admin--system-user-role-ldap--mail-administration) module.)*

---

### 4.13 Module `irm` – Identity & Rights Management (IGA / Access Governance)

Controls the Enterprise Identity Governance & Administration module (`F-014` & `F-032`, system module `irm`) for position-based target entitlements, access request workflows, target-system reconciliation, and periodic recertifications.

| Permission Slug | Official Short Description | Detailed Purpose & Technical Effect | Default Roles |
| :--- | :--- | :--- | :--- |
| **`irm.catalog.request`** | Request entitlements via the Service Catalog | Allows employees to request individual entitlements (`Entitlements`) for themselves or others via the IRM Self-Service Portal (`GET/POST /irm/request`) and view their own active permissions under `/irm/my-access`. | `requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`irm.team.view_rights`** | View actual entitlements of direct reports | Allows managers and team leads under `GET /irm/team-access` to transparently inspect all currently assigned entitlements (`user_entitlements`) of employees in their department or team. | `teamlead`, `admin` |
| **`irm.requests.approve_supervisor`** | Line-manager approval of entitlement requests | Authorizes supervisors and approvers to issue or reject the first-level disciplinary approval (Supervisor Approval) for requested system entitlements within the multi-stage IRM request workflow. | `teamlead`, `approver`, `revisor`, `admin` |
| **`irm.ci.manage_entitlements`** | Manage target matrix of owned CIs and approve exceptions | Permission for **System/Application Owners (CI Owners)**: grants access to `GET /irm/entitlements`, maintenance of entitlement profiles for systems they own, and business approval of exceptions outside the position baseline matrix. | `teamlead`, `admin` |
| **`irm.entitlements.manage`** | Manage CI entitlements and target matrix | Permits system-wide creation and editing of entitlement definitions (`entitlements`, including risk level `IrmRiskLevel`, provisioning type, and Segregation of Duties / SoD) via `POST /irm/entitlements` and `POST /irm/entitlements/{id}`. | `admin` |
| **`irm.positions.manage`** | Create and maintain organizational positions and assign staff | Permits managing organizational positions (`org_positions`) under `/irm/positions*` (and fallback `/admin/settings/positions*`): creating and editing position profiles, assigning employees (`POST .../assign`, Joiner), recording position changes (`POST .../mover` & `POST .../{id}/mover`, Mover), ending individual position assignments (`POST .../{id}/end-assignment`), processing departures (`POST .../leaver` & `POST .../{id}/leaver`, Leaver; optional account deactivation additionally requires `user.manage`, or System Admin for privileged accounts), and synchronizing position-based target entitlements (`POST /irm/positions/{id}/sync-entitlements`). | `admin` |
| **`irm.fulfillment.process`** | Process manual grant and revocation orders | Authorizes agents and administrators to access the Provisioning Queue (`/irm/queue`, `POST /irm/queue/{id}/retry`, `POST /irm/queue/run-batch`) and the Order Overview (`/orders`) to execute `GRANT` and `REVOKE` tasks in target systems. | `agent`, `admin` |
| **`irm.certification.review`** | Perform periodic recertifications (Access Reviews) | Authorizes reviewers, line managers, and system owners to view and launch recertification campaigns under `/irm/certification*` and record binding decisions for each entitlement (`Confirm` / `Revoke` via `POST /irm/certification/{id}/decide` or regularization via `POST /irm/certification/{id}/regularize`). | `teamlead`, `approver`, `revisor` *(Read-Only)*, `admin` |
| **`irm.target_systems.import`** | Import target-system actual entitlements and manage templates | Permits uploading actual-entitlement snapshots from external target systems (AD, SAP, databases) under `/irm/actual-entitlements*` (`F-032`), maintaining import mapping templates, and running automated **target-vs-actual delta reconciliation** to uncover shadow privileges (*Orphaned / Unmanaged Rights*). | `teamlead`, `admin` |
| **`irm.audit.view`** | View audit-proof IRM analytics and recertification history | Grants auditors and reviewers complete read access to all historical entitlement grants, recertification decisions, target-vs-actual deviations, and SoD conflicts. | `revisor`, `admin` |
| **`irm.reports.export`** | Export IRM reports and target-vs-actual deviations | Permits exporting IRM compliance evidence, recertification protocols, and entitlement matrices as CSV/PDF for external audits. | `revisor`, `admin` |
| **`irm.admin`** | Full access: position management, target concepts, connector setup, queue inspection | Top-level IGA administrator permission unlocking all management, configuration, and queue control functions throughout the IRM module. | `admin` |

---

### 4.14 Module `data` – Configurable Data Import & Export Module

Controls generic bulk data import and export (`F-017`, `F-134`) featuring hybrid permission control (domain RBAC + granular target-object matrix under `/data/permissions`), Quick Import with column auto-mapping, Quick Export with dynamic filters, 1-click sample files, dry-run preview, and transactional execution.

| Permission Slug | Official Short Description | Detailed Purpose & Technical Effect | Default Roles |
| :--- | :--- | :--- | :--- |
| **`data.templates.manage`** | Manage import and export templates for all domains | Permits creating, editing, and deleting reusable column-mapping and filter templates under `/data/templates/*` and `POST /data/templates` for authorized domains and target objects. | `admin` |
| **`data.policies.manage`** *(4-Eyes)* | Manage granular target-object import, export, and template policies per role | Allows configuring and resetting per-role, per-target-object import, export, and template permissions under `/data/permissions` (`POST /data/permissions`, `POST /data/permissions/reset`). Protected by 4-eyes dual control by default. | `admin` |
| **`data.history.view`** | View history and audit logs of all data imports | Grants access to the audit-proof import archive (`/data/history`), including downloading original source files (`/data/history/{id}/source`) and row-level error logs (`/data/history/{id}/errors`), scoped to authorized domains and target objects (auditors additionally get read-only access to `/data/permissions`). | `teamlead`, `revisor`, `asset_manager`, `admin` |
| **`data.cmdb.import`** | Import Configuration Items and inventory data | Authorizes bulk import and update of CMDB objects from CSV/JSON files via the Import Wizard (`/data/import`, including Quick Import & sample downloads; optionally narrowed per target object via `/data/permissions`). | `asset_manager`, `admin` |
| **`data.cmdb.export`** | Export Configuration Items and inventory data | Authorizes structured export of CMDB inventory data via the Export Center (`/data/export`, including Quick Export & filters). | `teamlead`, `asset_manager`, `admin` |
| **`data.locations.import`** | Import hierarchical locations, buildings, floors, and rooms | Authorizes bulk import and update of hierarchical locations in the *Locations & Rooms* domain (optionally scoped per target object via `/data/permissions`). | `asset_manager`, `admin` |
| **`data.locations.export`** | Export hierarchical locations, buildings, floors, and rooms | Authorizes structured export of the location hierarchy in the Export Center. | `teamlead`, `asset_manager`, `admin` |
| **`data.irm.import`** | Import organizational positions and entitlements (IRM) | Authorizes bulk import of organizational positions, entitlement profiles, and assignments for the IRM module via `/data/import` (separately controllable per target object via `/data/permissions`). | `admin` |
| **`data.irm.export`** | Export organizational positions and entitlements (IRM) | Authorizes exporting IRM position charts, target matrices, and entitlement assignments via `/data/export`. | `teamlead`, `admin` |
| **`data.contracts.import`** | Import contracts and software licenses | Authorizes bulk import and update of IT contracts and software licenses in the *Contracts & Licenses* domain. | `asset_manager`, `admin` |
| **`data.contracts.export`** | Export contracts and software licenses | Authorizes structured export of contracts and software licenses. | `teamlead`, `asset_manager`, `admin` |
| **`data.users.import`** *(4-Eyes)* | Import user master data and custom groups | Authorizes bulk import of user master data and custom groups (strictly without credentials or 4-eyes privilege escalation). Protected by 4-eyes dual control by default. | `admin` |
| **`data.users.export`** | Export user master data and custom groups | Authorizes exporting user master data and group memberships (excluding password hashes and MFA secrets). | `admin` |
| **`data.knowledge.import`** | Import knowledge base articles | Authorizes bulk import and update of knowledge base articles. | `admin` |
| **`data.knowledge.export`** | Export knowledge base articles | Authorizes structured export of knowledge base articles. | `teamlead`, `admin` |
| **`data.service_desk.import`** | Import service desk master data | Authorizes bulk import of ticket categories, canned responses, and service center master data. | `admin` |
| **`data.service_desk.export`** | Export service desk master data | Authorizes structured export of service desk master data. | `admin` |

---

### 4.15 Module `report` – Metrics, KPI Dashboards & Reports

Controls management reporting and SLA analytics (system module `reporting`).

| Permission Slug | Official Short Description | Detailed Purpose & Technical Effect | Default Roles |
| :--- | :--- | :--- | :--- |
| **`report.view`** | View KPI dashboards and SLA analytics | Grants visibility into performance and SLA metrics (MTTR, First Response Time, SLA compliance rate by priority and Service Center, ticket volume trends). | `teamlead`, `revisor`, `admin` |
| **`report.export`** | Export reports as CSV or PDF | Permits generating and downloading management and audit reports in CSV or print-optimized PDF format (`/reports/export`). | `teamlead`, `revisor`, `admin` |

---

### 4.16 Module `webhooks` – Webhook & Event Automation Engine

Controls outbound event webhooks and inbound monitoring alerts (`F-011`, system module `webhooks`).

| Permission Slug | Official Short Description | Detailed Purpose & Technical Effect | Default Roles |
| :--- | :--- | :--- | :--- |
| **`webhook.view`** | View webhook configurations, logs, and queue status | Grants read access to the Webhook Cockpit (`GET /admin/webhooks`), subscribed domain events, delivery history (HTTP status codes, payloads, retry counters), and configured inbound monitoring tokens. | `teamlead`, `revisor`, `admin` |
| **`webhook.manage`** | Manage webhook subscriptions, inbound API tokens, and webhook queue | Permits creating, editing, testing, and deleting outbound webhooks (`POST /admin/webhooks*` including HMAC-SHA256 secret configuration), retrying failed queue items (`POST /admin/webhooks/queue/{id}/retry`), and issuing/revoking API tokens for external monitoring tools such as Zabbix, Checkmk, or Prometheus (`POST /admin/webhooks/tokens*`). | `admin` |

---

### 4.17 Module `audit` – Audit Cockpit, Audit Trail & Compliance Read Access

Groups all permissions for internal/external auditing, compliance reviews, and data privacy.

| Permission Slug | Official Short Description | Detailed Purpose & Technical Effect | Default Roles |
| :--- | :--- | :--- | :--- |
| **`audit.view`** | Search and review the tamper-evident audit trail | Unlocks access to the **Audit Log** (`GET /audit`), dedicated **Audit Cockpit** (`GET /revisor`), reports (`GET /reports`, `GET /reports/export`, `GET /api/kpi`), and the dashboard audit widget. Permits filtering all system events by entity, date range, actor, and action including JSON diff (`old_values` vs. `new_values`). **Important:** Without the additional `audit.view_ip` permission, IP addresses are privacy-masked (e.g., `192.168.178.xxx`). | `revisor`, `admin` |
| **`audit.view_ip`** | View unmasked IP addresses in the audit log and Audit Cockpit (Dual Control) | **Highly Sensitive Privacy Permission (`Dual Control`):** Reveals **unmasked IPv4/IPv6 addresses** for forensic investigation in the audit log (`/audit`), Audit Cockpit (`/revisor`), and audit CSV exports (`ReportingService`). **Special Safeguard:** Strictly governed by Technical Dual Control (`RoleService::DUAL_CONTROL_PERMISSIONS`)—granting it to any role requires explicit approval from a second administrator! | `admin` *(New grants require Dual Control)* |
| **`service_center.view_all`** | System-wide read access across all Service Centers | Lifts tenant-like visibility isolation between Service Centers (`F-002`) for oversight/audit purposes: holders can view records in ticket lists and transfers from Service Centers to which they are not personally assigned as agents (including areas flagged confidential such as *HR*). | `revisor`, `admin` |
| **`template.view`** | View template configurations and changes | Grants read access to configured Incident and Service Catalog templates (`GET /admin/templates`, `F-001`) and Change deployment types (`GET /admin/change-deployment-types`, `F-018`) to audit mandatory fields, approval flags, and workflow schemas. | `agent`, `teamlead`, `revisor`, `admin` |
| **`mail_account.view`** | Audit-proof read access to email mailboxes | Grants read access to connected Microsoft Graph and IMAP/SMTP mailboxes (`GET /admin/mail-accounts`, `GET /admin/mail`, `F-005`), their ingest status, and target Service Center mappings (client secrets and passwords remain permanently masked). | `revisor`, `admin` |
| **`csat.view`** | View CSAT KPIs, feedback scores, and satisfaction reports | Grants access to the Customer Satisfaction analytics dashboard (`GET /admin/csat`, `F-008`) displaying average ratings, 1–5 star distribution, response rates, and requester free-text comments. | `teamlead`, `revisor`, `admin` |

---

### 4.18 Module `admin` – System, User, Role, LDAP & Mail Administration

Encompasses all administrative control and configuration permissions for platform operations, IAM, communication, and infrastructure.

| Permission Slug | Official Short Description | Detailed Purpose & Technical Effect | Default Roles |
| :--- | :--- | :--- | :--- |
| **`user.view`** | View user and role directories | Grants read access to User Management (`GET /admin/users`), Role Overview (`GET /admin/roles`), and read-only inspection of the permission matrix (`GET /admin/roles/{id}/permissions`). | `teamlead`, `revisor`, `admin` |
| **`user.notifications.manage`** | Modularly configure own email notification preferences and apply presets | Allows logged-in users of all roles to modularly configure email notifications by event and domain in their profile (`GET/POST /profile/notifications`, `F-038`) and apply 1-click presets ("Emergencies & Assignments Only", "My Records", "All", "No Emails"). | `requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`user.quick_links.manage`** | Create, sort, and manage personal topbar quick links | Allows logged-in users of all roles to pin, reorder, rename, and delete personal quick-access chips (pins) in the topbar (`F-040`, `/api/quick-links*`) pointing to favorite ticket lists, filters, or views. | `requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`search.global`** | Use cross-module Global Search in the topbar | Allows logged-in users of all roles to use cross-module spotlight search in the topbar (`F-040`, `Ctrl + K` / Spotlight, `/api/search/global`) querying tickets, Service Catalog, Major Incidents, Application Procurement, IT Contracts, Software Licenses (SAM), CMDB assets, Knowledge Base articles, users, Changes, Problems, IRM (positions & recertifications), and System Status strictly scoped to their active modules, RBAC, and tenant permissions. | `requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`user.deputies.manage`** | Manage personal deputies for approval workflows and absences | Allows logged-in users of all roles in their own profile (`GET/POST /profile/deputies`, `F-039`) to register, activate, deactivate, and remove deputies for approval workflows (Service Requests, Changes) with optional validity windows and inspect active delegations. | `requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`user.manage`** | Create, edit, lock users, and assign roles | **Protected Core Admin Permission:** Permits creating new users (`POST /admin/users`), editing profile details and role assignments (`GET/POST /admin/users/{id}/edit`), bulk-assigning users to a role (`POST /admin/roles/{id}/users`), deactivating/reactivating accounts including ticket handoff (`POST /admin/users/{id}/toggle-active`), and triggering password reset emails (`POST /admin/users/{id}/send-password-reset`). *Cannot be revoked from the `admin` role.* | `admin` *(Locked)* |
| **`role.manage`** | Manage roles and the permission matrix | **Protected Core Admin Permission:** Permits creating, editing (name, description & base role of custom roles via `POST /admin/roles/{id}`, `F-097`), and deleting custom roles (`POST /admin/roles`, `POST /admin/roles/{id}/delete`), modifying the permission matrix (`POST /admin/roles/{id}/permissions`), and approving or rejecting Dual-Control grant requests (`POST /admin/roles/permission-grants/{id}/approve` or `reject`). *Cannot be revoked from the `admin` role.* | `admin` *(Locked)* |
| **`system.settings`** | Manage system configuration, SLA profiles, holidays, and workflows | **Protected Core Admin Permission:** Central system administration permission unlocking System Settings (`/admin/settings*`), SLA profiles, priority matrix, and holiday calendars (`/admin/sla*`), ticket routing rules (`/admin/routing*`), configurable ticket status transitions (`F-036`), Maintenance Mode (`/api/admin/maintenance/*`), the Admin Manual (`/kb/manual/admin`), and the Documentation Explorer (`/documentation/admin`). *Cannot be revoked from the `admin` role.* | `admin` *(Locked)* |
| **`system.logs.view`** | View, search, and download redacted system log files under `storage/logs/` in the web GUI | **Dual-Control Operations Permission (`requires_dual_control = 1`, blocked in demo mode):** Unlocks the *"System logs"* tab under `/admin/settings/system?tab=logs`, log viewer APIs (`/api/admin/logs/{files,entries,tail}`), redacted streaming downloads (`/admin/settings/system/logs/download`), and the one-click log search link on HTTP 500 error pages (`F-128`). Can be delegated without `system.settings` (displays only the *System logs* tab); manual log rotation (`POST /admin/settings/system/logs/rotate`) additionally requires `system.settings`. | `admin` |
| **`system.modules.manage`** | Manage modules and functional areas under Dual Control | Permits requesting and reviewing (second-approver sign-off under Technical Dual Control) module activations and deactivations (`F-019`, `/admin/settings/modules/request`, `/admin/settings/modules/review`) as well as accessing disabled modules for administrative configuration. | `admin` |
| **`service_center.manage`** | Create and edit Service Centers and assign agents | Permits managing Service Centers (`F-002`, `/admin/service-centers*`): creating and editing business units (including numbering prefix and `is_confidential` flag), assigning agents (`POST /admin/service-centers/{id}/agents`), managing agent groups (`/admin/service-centers/groups*`), and orderly decommissioning (`decommission`) and reactivation. | `admin` |
| **`template.manage`** | Manage ticket and Service Catalog templates | Permits creating, editing, enabling/disabling, and deleting Incident and Service Request templates (`/admin/templates*`, `F-001` / `F-015` / `F-029`, including JSON form builder, CMDB field types, multi-stage approval workflows, and optional SLA exemption) as well as Change deployment types (`/admin/change-deployment-types*`). | `teamlead`, `admin` |
| **`category.manage`** | Centrally manage categories, assign Service Centers, and control ordering | Unlocks administrative management of categories (`/admin/categories`, `F-044`): creating, editing, deleting, configuring icons/colors, n:m Service Center links, and toggling global availability. | `admin` |
| **`ldap.view`** | View LDAP configuration, group mappings, and sync history | Grants read access to directory service settings (`GET /admin/ldap`, `F-003`), configured AD/LDAP group-to-role mappings, and synchronization logs. | `revisor`, `admin` |
| **`ldap.manage`** | Manage LDAP configuration and group mappings | Permits configuring LDAP/LDAPS connection parameters (`POST /admin/ldap`), adding and deleting group mappings (`POST /admin/ldap/mappings*`), and executing live diagnostic tests (`/api/ldap/test-connection`, `/api/ldap/test-bind`, `/api/ldap/test-query`, `/api/ldap/browse-groups`). | `admin` |
| **`ldap.sync`** | Manually trigger LDAP synchronization | Permits immediately launching a full LDAP user and group synchronization run from the WebGUI (`POST /api/ldap/sync-now`). | `admin` |
| **`mail_account.manage`** | Create, edit, and test email mailboxes | Permits creating, editing, enabling/disabling, and deleting email accounts (`/admin/mail-accounts*`, `F-005`, Microsoft Graph OAuth2 & IMAP/SMTP), as well as running connection tests, test emails, and manual immediate polling (`/api/admin/mail-accounts/*`). | `admin` |
| **`mail.manage`** | Manage general mailing administration, global limits & templates | Permits central email administration (`/admin/mail*`, `F-006`): mapping inbound and outbound mailboxes to Service Center profiles (`/admin/mail/center-profiles*`), configuring sender names, signatures, subject prefixes, attachment limits, and spam/auto-reply filters (`/admin/mail/settings`). | `admin` |
| **`mail_monitor.view`** | View Mail Monitor: analyze queue status and ingest logs | Grants access to the **Mail Monitor** (`GET /admin/mail/monitor`, `F-006`) for inspecting the outbound mail queue (`mail_queue`) and inbound email processing logs (`mail_ingest_logs`). | `teamlead`, `revisor`, `admin` |
| **`mail_queue.manage`** | Mail Monitor: retry or cancel pending queue emails | Permits operational intervention in the Mail Monitor (`F-006`): re-queuing individual or all failed outbound emails (`POST /api/admin/mail/queue/{id}/retry`, `POST /api/admin/mail/queue/retry-failed`), canceling queued emails (`cancel`), or reprocessing filtered inbound emails into tickets (`POST /api/admin/mail/ingest/{id}/reprocess`). | `admin` |
| **`service_status.manage`** | Manage maintenance windows, monitored services, and broadcasts | Permits creating, editing, and deleting monitored IT services under `/admin/services*` (`F-009`), updating live health states (`operational`, `degraded`, `outage`, `maintenance`), and posting, updating, or closing system-wide incident broadcast banners and maintenance announcements. | `teamlead`, `admin` |
| **`csat.manage`** | Manage CSAT surveys, global settings, and questionnaires | Permits configuring Customer Satisfaction surveys (`F-008`, `/admin/csat/settings`): enabling/disabling surveys, token expiration, anti-fatigue cooldown days, and percentage sampling rate. | `admin` |
| **`ssl.manage`** | Manage SSL/TLS certificates and HTTPS enforcement | Authorizes managing X.509 SSL/TLS certificates, private keys, and certificate chains, as well as configuring HTTPS enforcement and HSTS headers (`F-014`, `/admin/settings/ssl*`, `/admin/settings/https`). | `admin` |
| **`admin.database.manage`** | Connect external enterprise databases, run connection tests & launch live migration | Highly critical infrastructure permission (`F-016`): permits testing external MariaDB/MySQL/PostgreSQL/SQL Server clusters in the Database Wizard (`/admin/settings?tab=database`, `/api/admin/database/*`), initializing target schemas, and executing chunked live data migrations during maintenance mode. | `admin` |
| **`gdpr.execute`** | Execute GDPR pseudonymization for aged data | Authorizes triggering irreversible GDPR historical data pseudonymization (`/admin/gdpr`, `POST /admin/gdpr/run`), anonymizing personal master data of expired inactive accounts while preserving referential integrity. | `admin` |

---

### 4.19 Module `scim` – SCIM 2.0 Enterprise Identity Provisioning (RFC 7643 / RFC 7644)

Encompasses permissions for standardized identity provisioning via cloud IdPs (Entra ID, Okta, PingIdentity).

| Permission Slug | Official Short Description | Detailed Purpose & Technical Effect | Default Roles |
| :--- | :--- | :--- | :--- |
| **`scim.manage`** | Manage SCIM 2.0 Identity Provisioning interface, tokens, and group mappings | Permits creating and revoking SCIM API Bearer tokens, configuring IdP group-to-role mappings (`/admin/scim`), and executing administrative provisioning overrides. | `admin` |
| **`scim.view`** | Audit-proof read access to SCIM configurations, tokens, and provisioning logs | Audit-proof read access to active SCIM tokens, token prefixes, expiration dates, usage timestamps, and audit logs (`GET /admin/scim`). | `revisor`, `admin` |

---

### 4.20 Module `auth_security` – Single Sign-On (OIDC/OAuth2) & Multi-Factor Authentication (MFA)

Controls authentication and protection mechanisms for Single Sign-On and Two-Factor Authentication (`F-007`).

| Permission Slug | Official Short Description | Detailed Purpose & Technical Effect | Default Roles |
| :--- | :--- | :--- | :--- |
| **`auth_security.manage`** | Manage OIDC Single Sign-On and global MFA policies, and reset user MFA | Allows administrators under `/admin/security/sso` (`OidcSecurityController`) to configure OpenID Connect providers (Discovery URL, Client ID, encrypted secret, scopes, attribute mappings), enforce role-specific MFA requirements (`enforce_mfa_roles` via `POST /admin/security/sso`), and administratively reset TOTP second factors for user accounts (`POST /admin/users/{id}/reset-mfa`). | `admin` |
| **`auth_security.view`** | Audit-proof read access to security configurations and SSO/MFA audit logs | Audit-proof read access to OIDC SSO settings, claim mappings, MFA rollout statistics, and security-relevant audit logs under `GET /admin/security/sso` and in the Audit Cockpit. | `revisor`, `admin` |
| **`user.self_mfa`** | Enroll own account in TOTP two-factor authentication and generate recovery codes | Allows logged-in users of all roles in their own profile (`GET/POST /profile/mfa`, `POST /profile/mfa/enable`, `POST /profile/mfa/disable`) to set up, verify, and disable TOTP two-factor authentication via authenticator app (QR code / secret) and generate/print single-use emergency recovery codes. | `requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin` |

---

### 4.21 Module `contract_and_license_management` – IT Contract Management & Software License Compliance (SAM)

Controls IT Contract Management and Software License Compliance (`F-035`, system module `contract_and_license_management`) including DIN 66399 hardware decommissioning.

| Permission Slug | Official Short Description | Detailed Purpose & Technical Effect | Default Roles |
| :--- | :--- | :--- | :--- |
| **`contract.view`** | View contracts and associated assets/licenses | Grants read access to the contract register (`GET /contracts`), contract details (`GET /contracts/{id}`), linked CMDB assets (`contract_asset_links`), associated software licenses, and cancellation/renewal deadlines. | `agent`, `teamlead`, `revisor`, `admin` |
| **`contract.create`** | Create new contracts | Allows registering new contracts (maintenance, leasing, SaaS, framework, or support agreements) via `GET /contracts/create` and `POST /contracts` including cost centers, notice periods, and auto-renewal rules. | `agent`, `teamlead`, `admin` |
| **`contract.edit`** | Edit and link existing contracts | Permits updating contract master data, linking or detaching CMDB Configuration Items (`GET/POST /contracts/{id}/edit`), and updating contract status (`active`, `terminating`, `expired`, `cancelled`). | `agent`, `teamlead`, `admin` |
| **`contract.delete`** | Delete contracts | Audit-protected permission (`POST /contracts/{id}/delete`): permits deleting contracts (provided no active licenses block deletion) with full recording in the audit log. | `admin` |
| **`contract.manage`** | Complete contract administration | Overarching departmental and process-owner permission for IT Contract Management granting unrestricted administration of all contract types, notice periods, alert thresholds, and deleting contract document attachments (`POST /contracts/{id}/attachments/{attachmentId}/delete`). | `teamlead`, `asset_manager`, `admin` |
| **`contract.policy_manage`** | Manage contract health policy rules and run audits manually | Allows manually triggering Contract Health audits (`POST /contracts/health/run`) as well as creating, editing, enabling/disabling, and deleting custom contract policy rules (`POST /contracts/health/rules*`, F-110). Read-only access to `/contracts/health` is already granted via `contract.view`. | `teamlead`, `asset_manager`, `admin` |
| **`license.view`** | View license pools and compliance dashboard | Grants access to the license and compliance dashboard (`GET /licenses`), license pool details (`GET /licenses/{id}`), target-vs-actual reconciliation (over-/under-licensing), and assignment histories. | `agent`, `teamlead`, `revisor`, `admin` |
| **`license.assign`** | Assign or revoke licenses for users or CIs | Permits assigning software license seats to specific employees (`users`) or CMDB devices (`configuration_items`) and reclaiming assigned seats (`POST /licenses/{id}/assign`, `POST /licenses/{id}/unassign`). | `teamlead`, `admin` |
| **`license.manage`** | Create, edit, and manage license pools | Permits creating new license pools (`POST /licenses`) and maintaining license models (Named User, Device, Per Core, Enterprise), total seat counts, expiration dates, and maintenance contract links. | `teamlead`, `admin` |
| **`asset.dispose`** | Record DIN 66399 disposal certificate and decommission assets | Audit-relevant ITAM/CMDB permission: authorizes formally decommissioning hardware assets (`POST /cmdb/{id}/dispose`) while recording a certified destruction certificate (DIN 66399 protection class & security level H-5, certified disposal vendor, certificate number). | `agent`, `teamlead`, `admin` |

---

### 4.22 Module `app_procurement` – Application Procurement & Software Onboarding

Controls the module for introducing new applications and Cloud/SaaS solutions (`F-046`, system module `app_procurement`) including the WebGUI Blueprint Designer, parallel specialist review gates, AI document analysis, 1-click Go-Live transition, and PDF approval dossier.

| Permission Slug | Official Short Description | Detailed Purpose & Technical Effect | Default Roles |
| :--- | :--- | :--- | :--- |
| **`procurement.create`** | Submit new Application Procurement (software onboarding) requests and track own requests | Permits creating and submitting new software procurement requests (`GET/POST /app-procurement/create`), uploading vendor documentation (`POST /app-procurement/{id}/attachments`), using AI prefill during intake (`POST /api/app-procurement/ai/prefill-intake`), running live duplicate checks (`GET /api/app-procurement/duplicate-check`), and viewing/commenting on own procurement requests (`GET /app-procurement`, `GET /app-procurement/{id}`). | `requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`procurement.view.all`** | View all Application Procurement requests and review gates system-wide | Unlocks system-wide visibility of all in-progress and completed procurement dossiers (`GET /app-procurement`, `GET /app-procurement/{id}`) including all review gates, checklist responses, and operating conditions. **Note:** Users without this right still automatically see submitted dossiers whenever a non-skipped review gate is assigned to them via role (including Custom Roles), Service Center, IRM position, direct assignment, or active deputyship (`user_deputies`) (`AppProcurementAccessService`). | `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`procurement.gate.decide`** | Process and decide assigned specialist review gates (e.g., Architecture, ISO, DPO, Purchasing) | Authorizes specialist reviewers (IT Architecture, Information Security Officer/ISO, Data Protection Officer/DPO, Works Council, Purchasing, Management) to fill in **their assigned** review gates (`POST /app-procurement/{id}/gates/{gateId}/decide`), run AI document analysis for gate checklists (`POST /api/app-procurement/{id}/gates/{gateId}/ai-prefill`, e.g., TOM or DPA evaluation), and approve, approve with mandatory conditions, send back for rework, or reject the gate. **Note (F-079):** Neither `procurement.gate.decide` nor `procurement.manage` or `admin` allows deciding unassigned gates (except with explicitly granted Dual-Control `approval.override`). Users directly assigned to a gate (via role, Service Center, IRM position, individual user, or active deputy) may decide their own gate and perform related clarifications, PDF exports, and delegations even without this permission. | `agent`, `teamlead`, `approver`, `admin` |
| **`procurement.gate.assign`** | Reassign or delegate procurement review gates to any user, role, Service Center, or IRM position | Allows authorized roles (`POST /app-procurement/{id}/gates/{gateId}/reassign`) to reallocate or delegate responsibility for any active review gate (assigned reviewers may always delegate their own gate even without this overarching permission). Every transfer is recorded immutably in the audit log (`procurement.gate.reassigned`) and dossier comments. | `teamlead`, `admin` |
| **`procurement.manage`** | Operationally steer procurement processes, reassign gates, and manage status | Process-owner permission for Software Onboarding: grants overarching governance of procurement dossiers, gate reassignment/reopening/ad-hoc gate creation during escalations, and Go-Live transitions—does **not** authorize overriding decisions on unassigned specialist gates (F-079; requires the Dual-Control `approval.override` privilege). | `teamlead`, `admin` |
| **`procurement.blueprint.manage`** | Manage procurement blueprints, phases, review gates, and checklists in the WebGUI Designer | Administrative permission for the visual Process & Blueprint Designer (`/admin/app-procurement/blueprints`): permits creating, editing, versioning, and enabling/disabling procurement blueprints including phases, DAG gate dependencies, quorum/Dual Control, activation conditions, and custom gate checklists. | `admin` |
| **`procurement.gate.reopen`** | Reopen already decided review gates with justification | Allows authorized roles (`POST /app-procurement/{id}/gates/{gateId}/reopen`) to reopen a previously approved or rejected review gate back to `PENDING` with justification when new facts or risks emerge. | `teamlead`, `admin` |
| **`procurement.gate.adhoc`** | Insert ad-hoc review gates into a procurement workflow at runtime | Allows authorized roles (`POST /app-procurement/{id}/adhoc-gate`) to dynamically inject additional review steps (e.g., Works Council, Export Control, specialized compliance) with configurable quorum requirements and DAG wiring at runtime into an active dossier. | `teamlead`, `admin` |
| **`procurement.clarification.request`** | Raise clarifications and rework loops with the requester | Allows reviewers (`POST /app-procurement/{id}/gates/{gateId}/clarify`) to submit structured clarification questions to the requester, transitioning the gate to `clarification_requested` and automatically pausing the dossier's net SLA until answered. | `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`procurement.transition`** | Execute 1-Click Go-Live Transition (CMDB CI, SAM contract, license pool & rollout Change) | Authorizes atomically provisioning the new CMDB Configuration Item (`CI#`), SAM contract (`CTR#`), software license pool, and rollout Change (`CHG#`) via `POST /app-procurement/{id}/transition` after final approval of a procurement request. | `teamlead`, `asset_manager`, `admin` |
| **`procurement.pdf.export`** | Generate and download the complete PDF review and approval dossier | Permits generating and downloading the multi-page, audit-proof PDF approval dossier via `GET /app-procurement/{id}/pdf`, including management summary, all specialist gate checklists, conditions register, and SHA-256 integrity seal. | `requester`, `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| **`procurement.reporting`** | View procurement & process reporting, analyze SLA KPIs, and export data | Grants access to Procurement & Process Reporting (`GET /app-procurement/reporting`), analysis of aggregated KPIs, lead times, and bottlenecks, and CSV export (`GET /app-procurement/reporting/export`, F-053). | `teamlead`, `admin` |
| **`procurement.email.send`** | Send, reply to, and forward emails directly from procurement dossiers and manage vendor SLA pauses | Allows involved reviewers and agents (`POST /app-procurement/{id}/emails/send`, `POST /app-procurement/{id}/sla/resume-vendor-pause`, `POST /app-procurement/{id}/vendor-contact`) to send emails to vendors or stakeholders directly from accessible procurement dossiers (`APP#`), reply to inbound responses, maintain vendor contact details, and manage optional "Waiting for Vendor" SLA pauses (F-072). | `agent`, `teamlead`, `approver`, `admin` |

---

## 5. Complete Role-Permission Matrix (Master Overview)

The following matrix shows the out-of-the-box default assignment to the ITIL system roles for all **139 active permissions** (`DatabaseSeeder` & SQL migrations).

**Legend:**
* ✅ = Assigned by default
* 🔒 = Non-revocable core admin permission (`RoleService::CORE_ADMIN_PERMISSIONS`)
* 👁️‍🗨️ = Subject to the technical **Four-Eyes Principle** (`Dual Control`) on new grants
* 📖 = Assigned, but strictly restricted to read operations (`GET`) by the **Read-Only Invariant** of the `revisor` role
* `–` = Not assigned by default (can be granted if needed via `/admin/roles/{id}/permissions` or Custom Roles)

| No. | Permission Slug | Module | `requester` | `agent` | `teamlead` | `approver` | `revisor` (Read-Only) | `asset_manager` | `admin` |
| :---: | :--- | :--- | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| 1 | `admin.database.manage` | `admin` | – | – | – | – | – | – | ✅ 👁️‍🗨️ |
| 2 | `approval.decide` | `approval` | – | – | – | ✅ | ✅ | – | ✅ |
| 2a | `approval.override` | `approval` | – | – | – | – | – | – | – 👁️‍🗨️ *(Opt-In)* |
| 3 | `asset.dispose` | `contract_and_license_management` | – | ✅ | ✅ | – | – | ✅ | ✅ |
| 4 | `audit.view` | `audit` | – | – | – | – | 📖 | – | ✅ |
| 5 | `audit.view_ip` | `audit` | – | – | – | – | – | – | ✅ 👁️‍🗨️ |
| 6 | `auth_security.manage` | `auth_security` | – | – | – | – | – | – | ✅ 👁️‍🗨️ |
| 7 | `auth_security.view` | `auth_security` | – | – | – | – | 📖 | – | ✅ |
| 8 | `canned_response.manage` | `canned_responses_macros` | – | – | ✅ | – | – | – | ✅ |
| 9 | `canned_response.use` | `canned_responses_macros` | – | ✅ | ✅ | – | – | – | ✅ |
| 10 | `canned_response.view` | `canned_responses_macros` | – | ✅ | ✅ | – | 📖 | – | ✅ |
| 11 | `category.manage` | `admin` | – | – | – | – | – | – | ✅ |
| 12 | `category.view` | `ticket` | – | ✅ | ✅ | ✅ | 📖 | – | ✅ |
| 13 | `change.approve_emergency` | `change` | – | – | ✅ | ✅ | – | – | ✅ |
| 14 | `change.edit` | `change` | – | ✅ | ✅ | – | – | – | ✅ |
| 15 | `change.approve` | `change` | – | – | ✅ | ✅ | – | – | ✅ |
| 16 | `change.create` | `change` | ✅ | ✅ | ✅ | – | – | – | ✅ |
| 17 | `change.implement` | `change` | – | ✅ | ✅ | – | – | – | ✅ |
| 18 | `change.manage` | `change` | – | – | ✅ | – | – | – | ✅ |
| 19 | `change.view` | `change` | – | ✅ | ✅ | ✅ | 📖 | – | ✅ |
| 20 | `cmdb.api_ingest` | `cmdb` | – | – | – | – | – | ✅ | ✅ |
| 21 | `cmdb.baseline_manage` | `cmdb` | – | – | ✅ | ✅ | – | ✅ | ✅ |
| 22 | `cmdb.drift_manage` | `cmdb` | – | – | – | – | – | ✅ | ✅ |
| 23 | `cmdb.drift_view` | `cmdb` | – | ✅ | ✅ | – | 📖 | ✅ | ✅ |
| 24 | `cmdb.external.manage` | `cmdb` | – | – | – | – | – | – | ✅ 👁️‍🗨️ |
| 25 | `cmdb.external.resolve_conflicts` | `cmdb` | – | – | ✅ | – | – | ✅ | ✅ |
| 26 | `cmdb.external.sync` | `cmdb` | – | – | ✅ | – | – | ✅ | ✅ |
| 27 | `cmdb.manage` | `cmdb` | – | ✅ | ✅ | – | – | ✅ | ✅ |
| 28 | `cmdb.policy_manage` | `cmdb` | – | – | ✅ | – | – | ✅ | ✅ |
| 29 | `cmdb.topology_view` | `cmdb` | – | ✅ | ✅ | ✅ | 📖 | ✅ | ✅ |
| 30 | `cmdb.view` | `cmdb` | – | ✅ | ✅ | ✅ | 📖 | ✅ | ✅ |
| 31 | `contract.create` | `contract_and_license_management` | – | ✅ | ✅ | – | – | ✅ | ✅ |
| 32 | `contract.delete` | `contract_and_license_management` | – | – | – | – | – | – | ✅ |
| 33 | `contract.edit` | `contract_and_license_management` | – | ✅ | ✅ | – | – | ✅ | ✅ |
| 34 | `contract.manage` | `contract_and_license_management` | – | – | ✅ | – | – | ✅ | ✅ |
| 35 | `contract.policy_manage` | `contract_and_license_management` | – | – | ✅ | – | – | ✅ | ✅ |
| 36 | `contract.view` | `contract_and_license_management` | – | ✅ | ✅ | – | 📖 | ✅ | ✅ |
| 36 | `csat.manage` | `admin` | – | – | – | – | – | – | ✅ |
| 37 | `csat.view` | `audit` | – | – | ✅ | – | 📖 | – | ✅ |
| 38 | `data.cmdb.export` | `data` | – | – | ✅ | – | – | ✅ | ✅ |
| 39 | `data.cmdb.import` | `data` | – | – | – | – | – | ✅ | ✅ |
| 40 | `data.contracts.export` | `data` | – | – | ✅ | – | – | ✅ | ✅ |
| 41 | `data.contracts.import` | `data` | – | – | – | – | – | ✅ | ✅ |
| 42 | `data.history.view` | `data` | – | – | ✅ | – | 📖 | ✅ | ✅ |
| 43 | `data.irm.export` | `data` | – | – | ✅ | – | – | – | ✅ |
| 44 | `data.irm.import` | `data` | – | – | – | – | – | – | ✅ |
| 45 | `data.knowledge.export` | `data` | – | – | ✅ | – | – | – | ✅ |
| 46 | `data.knowledge.import` | `data` | – | – | – | – | – | – | ✅ |
| 47 | `data.locations.export` | `data` | – | – | ✅ | – | – | ✅ | ✅ |
| 48 | `data.locations.import` | `data` | – | – | – | – | – | ✅ | ✅ |
| 49 | `data.policies.manage` | `data` | – | – | – | – | – | – | ✅ |
| 50 | `data.service_desk.export` | `data` | – | – | – | – | – | – | ✅ |
| 51 | `data.service_desk.import` | `data` | – | – | – | – | – | – | ✅ |
| 52 | `data.templates.manage` | `data` | – | – | – | – | – | – | ✅ |
| 53 | `data.users.export` | `data` | – | – | – | – | – | – | ✅ |
| 54 | `data.users.import` | `data` | – | – | – | – | – | – | ✅ |
| 44 | `deflection.use` | `deflection` | ✅ | ✅ | ✅ | ✅ | 📖 | ✅ | ✅ |
| 45 | `deflection.view` | `deflection` | – | – | ✅ | – | 📖 | – | ✅ |
| 46 | `gdpr.execute` | `admin` | – | – | – | – | – | – | ✅ |
| 47 | `irm.admin` | `irm` | – | – | – | – | – | – | ✅ |
| 48 | `irm.audit.view` | `irm` | – | – | – | – | 📖 | – | ✅ |
| 49 | `irm.catalog.request` | `irm` | ✅ | ✅ | ✅ | ✅ | ✅ | – | ✅ |
| 50 | `irm.certification.review` | `irm` | – | – | ✅ | ✅ | 📖 | – | ✅ |
| 51 | `irm.ci.manage_entitlements` | `irm` | – | – | ✅ | – | – | – | ✅ |
| 52 | `irm.entitlements.manage` | `irm` | – | – | – | – | – | – | ✅ |
| 53 | `irm.fulfillment.process` | `irm` | – | ✅ | – | – | – | – | ✅ |
| 54 | `irm.positions.manage` | `irm` | – | – | – | – | – | – | ✅ |
| 55 | `irm.reports.export` | `irm` | – | – | – | – | 📖 | – | ✅ |
| 56 | `irm.requests.approve_supervisor` | `irm` | – | – | ✅ | ✅ | ✅ | – | ✅ |
| 57 | `irm.target_systems.import` | `irm` | – | – | ✅ | – | – | – | ✅ |
| 58 | `irm.team.view_rights` | `irm` | – | – | ✅ | – | – | – | ✅ |
| 59 | `kb.manage` | `kb` | – | ✅ | ✅ | – | – | – | ✅ |
| 60 | `kb.view` | `kb` | ✅ | ✅ | ✅ | ✅ | 📖 | ✅ | ✅ |
| 61 | `ldap.manage` | `admin` | – | – | – | – | – | – | ✅ 👁️‍🗨️ |
| 62 | `ldap.sync` | `admin` | – | – | – | – | – | – | ✅ |
| 63 | `ldap.view` | `admin` | – | – | – | – | 📖 | – | ✅ |
| 64 | `license.assign` | `contract_and_license_management` | – | – | ✅ | – | – | ✅ | ✅ |
| 65 | `license.manage` | `contract_and_license_management` | – | – | ✅ | – | – | ✅ | ✅ |
| 66 | `license.view` | `contract_and_license_management` | – | ✅ | ✅ | – | 📖 | ✅ | ✅ |
| 67 | `llm_config.manage` | `llm` | – | – | – | – | – | – | ✅ |
| 68 | `llm_config.view` | `llm` | – | – | ✅ | – | 📖 | – | ✅ |
| 69 | `macro.manage` | `canned_responses_macros` | – | – | ✅ | – | – | – | ✅ |
| 70 | `macro.use` | `canned_responses_macros` | – | ✅ | ✅ | – | – | – | ✅ |
| 71 | `macro.view` | `canned_responses_macros` | – | ✅ | ✅ | – | 📖 | – | ✅ |
| 72 | `mail.manage` | `admin` | – | – | – | – | – | – | ✅ |
| 73 | `mail_account.manage` | `admin` | – | – | – | – | – | – | ✅ 👁️‍🗨️ |
| 74 | `mail_account.view` | `audit` | – | – | – | – | 📖 | – | ✅ |
| 75 | `mail_monitor.view` | `admin` | – | – | ✅ | – | 📖 | – | ✅ |
| 76 | `mail_queue.manage` | `admin` | – | – | – | – | – | – | ✅ |
| 77 | `major_incident.broadcast` | `major_incidents` | – | – | ✅ | – | – | – | ✅ |
| 78 | `major_incident.close` | `major_incidents` | – | – | ✅ | – | – | – | ✅ |
| 79 | `major_incident.contribute` | `major_incidents` | – | ✅ | ✅ | – | – | – | ✅ |
| 80 | `major_incident.declare` | `major_incidents` | – | – | ✅ | – | – | – | ✅ |
| 81 | `major_incident.manage` | `major_incidents` | – | – | ✅ | – | – | – | ✅ |
| 82 | `major_incident.view` | `major_incidents` | – | ✅ | ✅ | – | 📖 | – | ✅ |
| 83 | `problem.broadcast` | `problem` | – | ✅ | ✅ | – | – | – | ✅ |
| 84 | `problem.close` | `problem` | – | – | ✅ | – | – | – | ✅ |
| 85 | `problem.create` | `problem` | – | ✅ | ✅ | – | – | – | ✅ |
| 86 | `problem.delete` | `problem` | – | – | – | – | – | – | ✅ |
| 87 | `problem.edit` | `problem` | – | ✅ | ✅ | – | – | – | ✅ |
| 88 | `problem.link_incident` | `problem` | – | ✅ | ✅ | – | – | – | ✅ |
| 89 | `problem.manage` | `problem` | – | – | – | – | – | – | ✅ |
| 90 | `problem.view` | `problem` | – | ✅ | ✅ | – | 📖 | – | ✅ |
| 91 | `procurement.blueprint.manage` | `app_procurement` | – | – | – | – | – | – | ✅ |
| 92 | `procurement.clarification.request` | `app_procurement` | – | ✅ | ✅ | ✅ | 📖 | – | ✅ |
| 93 | `procurement.create` | `app_procurement` | ✅ | ✅ | ✅ | ✅ | 📖 | – | ✅ |
| 94 | `procurement.gate.adhoc` | `app_procurement` | – | – | ✅ | – | – | – | ✅ |
| 95 | `procurement.gate.assign` | `app_procurement` | – | – | ✅ | – | – | – | ✅ |
| 96 | `procurement.gate.decide` | `app_procurement` | – | ✅ | ✅ | ✅ | – | – | ✅ |
| 97 | `procurement.gate.reopen` | `app_procurement` | – | – | ✅ | – | – | – | ✅ |
| 98 | `procurement.manage` | `app_procurement` | – | – | ✅ | – | – | – | ✅ |
| 99 | `procurement.pdf.export` | `app_procurement` | ✅ | ✅ | ✅ | ✅ | 📖 | – | ✅ |
| 100 | `procurement.transition` | `app_procurement` | – | – | ✅ | – | – | ✅ | ✅ |
| 101 | `procurement.view.all` | `app_procurement` | – | ✅ | ✅ | ✅ | 📖 | – | ✅ |
| 102 | `procurement.reporting` | `app_procurement` | – | – | ✅ | – | 📖 | – | ✅ |
| 103 | `procurement.email.send` | `app_procurement` | – | ✅ | ✅ | ✅ | – | – | ✅ |
| 104 | `report.export` | `report` | – | – | ✅ | – | 📖 | – | ✅ |
| 105 | `report.view` | `report` | – | – | ✅ | – | 📖 | – | ✅ |
| 106 | `role.manage` | `admin` | – | – | – | – | – | – | 🔒 |
| 107 | `scim.manage` | `scim` | – | – | – | – | – | – | ✅ 👁️‍🗨️ |
| 108 | `scim.view` | `scim` | – | – | – | – | 📖 | – | ✅ |
| 109 | `search.global` | `admin` | ✅ | ✅ | ✅ | ✅ | 📖 | ✅ | ✅ |
| 110 | `service_center.manage` | `admin` | – | – | – | – | – | – | ✅ |
| 111 | `service_center.view_all` | `audit` | – | – | – | – | 📖 | – | ✅ |
| 112 | `service_status.manage` | `admin` | – | – | ✅ | – | – | – | ✅ |
| 113 | `service_status.view` | `service_status` | – | ✅ | ✅ | – | 📖 | – | ✅ |
| 114 | `sla.override` | `sla` | – | – | ✅ | – | – | – | ✅ |
| 115 | `ssl.manage` | `admin` | – | – | – | – | – | – | ✅ |
| 116 | `system.modules.manage` | `admin` | – | – | – | – | – | – | ✅ 👁️‍🗨️ |
| 117 | `system.settings` | `admin` | – | – | – | – | – | – | 🔒 |
| 118 | `template.manage` | `admin` | – | – | ✅ | – | – | – | ✅ |
| 119 | `template.use` | `ticket` | – | ✅ | ✅ | – | – | – | ✅ |
| 120 | `template.view` | `audit` | – | ✅ | ✅ | – | 📖 | – | ✅ |
| 121 | `ticket.approval.request` | `ticket` | – | ✅ | ✅ | – | – | – | ✅ |
| 122 | `ticket.assign` | `ticket` | – | ✅ | ✅ | – | – | – | ✅ |
| 123 | `ticket.collaborate` | `ticket` | – | ✅ | ✅ | – | – | – | ✅ |
| 124 | `ticket.create` | `ticket` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| 125 | `ticket.email.send` | `ticket` | – | ✅ | ✅ | – | – | – | ✅ |
| 126 | `ticket.link_master` | `ticket` | – | ✅ | ✅ | – | – | – | ✅ |
| 127 | `ticket.transfer_center` | `ticket` | – | ✅ | ✅ | – | – | – | ✅ |
| 127b | `ticket.reclassify` | `ticket` | – | ✅ | ✅ | – | – | – | ✅ |
| 128 | `ticket.view.all` | `ticket` | – | ✅ | ✅ | ✅ | 📖 | – | ✅ |
| 129 | `ticket.view.own` | `ticket` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| 130 | `ticket.work` | `ticket` | – | ✅ | ✅ | – | – | – | ✅ |
| 131 | `user.manage` | `admin` | – | – | – | – | – | – | 🔒 |
| 132 | `user.notifications.manage` | `admin` | ✅ | ✅ | ✅ | ✅ | 📖 | ✅ | ✅ |
| 133 | `user.quick_links.manage` | `admin` | ✅ | ✅ | ✅ | ✅ | 📖 | ✅ | ✅ |
| 134 | `user.deputies.manage` | `admin` | ✅ | ✅ | ✅ | ✅ | 📖 | ✅ | ✅ |
| 135 | `user.self_mfa` | `auth_security` | ✅ | ✅ | ✅ | ✅ | 📖 | ✅ | ✅ |
| 136 | `user.view` | `admin` | – | – | ✅ | – | 📖 | – | ✅ |
| 137 | `webhook.manage` | `webhooks` | – | – | – | – | – | – | ✅ 👁️‍🗨️ |
| 138 | `webhook.view` | `webhooks` | – | – | ✅ | – | 📖 | – | ✅ |
| 139 | `cmdb.sbom.manage` | `cmdb` | – | ✅ | ✅ | – | – | ✅ | ✅ |
| 140 | `vulnerability.view` | `vulnerability` | – | ✅ | ✅ | ✅ | 📖 | ✅ | ✅ |
| 141 | `vulnerability.view_own_assets` | `vulnerability` | ✅ | ✅ | ✅ | ✅ | 📖 | ✅ | ✅ |
| 142 | `vulnerability.view_all` | `vulnerability` | – | – | ✅ | – | 📖 | – | ✅ |
| 143 | `vulnerability.triage` | `vulnerability` | – | ✅ | ✅ | – | – | – | ✅ |
| 144 | `vulnerability.manage` | `vulnerability` | – | ✅ | ✅ | – | – | – | ✅ |
| 145 | `vulnerability.exception.request` | `vulnerability` | – | ✅ | ✅ | – | – | – | ✅ |
| 146 | `vulnerability.exception.approve` | `vulnerability` | – | – | ✅ | ✅ | – | – | 🔒 |
| 147 | `vulnerability.report` | `vulnerability` | – | – | ✅ | – | 📖 | – | ✅ |
| 148 | `vulnerability.settings.manage` | `vulnerability` | – | – | – | – | – | – | ✅ |
| 149 | `location.view` | `location` | – | ✅ | ✅ | – | 📖 | ✅ | ✅ |
| 150 | `location.manage` | `location` | – | – | – | – | – | ✅ | ✅ |

---

## 6. Roadmap Status & Extension Process for Future Permissions

### 6.1 Product Roadmap Status
All 55 ITSM extensions specified on the [`Product Roadmap`](../roadmap.md) (**F-001 through F-055**, as well as subsequent releases through F-074) are fully implemented, tested, and integrated into the standard system scope.

The permissions previously tracked as roadmap previews for:
* **F-007 (OIDC SSO & MFA):** `auth_security.manage`, `auth_security.view`, `user.self_mfa` (module `auth_security`)
* **F-034 (SCIM 2.0 Identity Provisioning):** `scim.manage`, `scim.view` (module `scim`)
* **F-035 & F-110 (Contract Management, Contract Documents, Contract Health & SAM):** `contract.view`, `contract.create`, `contract.edit`, `contract.delete`, `contract.manage`, `contract.policy_manage`, `license.view`, `license.assign`, `license.manage`, `asset.dispose` (module `contract_and_license_management`)

are now full parts of the active permission modules (see [Section 4](#4-detailed-reference-of-all-140-permissions-by-module)) and the role matrix (see [Section 5](#5-complete-role-permission-matrix-master-overview)).

### 6.2 Governance Process for Future Permissions
Whenever new functional extensions are designed for ServiceAnker, the following **Documentation-as-Code process** applies:
1. **Feature Specification:** Define the new permissions in the feature specification under `docs/features/XXX-feature-name.md` based on [`docs/features/_template.md`](../features/_template.md).
2. **Roadmap Registration:** Add the feature to [`docs/roadmap.md`](../roadmap.md) under *"2. Geplante funktionale Erweiterungen"*.
3. **RBAC Registration:** Register the new slugs in this document (and its German counterpart `docs/PERMISSIONS.md`) prior to starting implementation.
4. **Implementation & Activation:** Together with migration and seeder updates, the permissions move into the active module tables and the master matrix; `bin/verify_docs.php` validates seamless coverage.
