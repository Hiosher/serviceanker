# ServiceAnker – User Manual (Complete Reference & Module Overview)

> **Version:** 1.6.2  
> **Target Audience:** End Users (Requesters), Support Staff (Agents), Team Leads (Teamleads), Approvers (Approver / CAB) & Auditors (Revisors)  
> **Scope:** Operation of all functional areas of the ServiceAnker web interface as well as modular role-based guides  
> **Related Documents:** [End-User & Requester Guide](user_manual/01_requester_guide.md) · [Ticket Agent Guide](user_manual/02_agent_guide.md) · [Approver & Manager Guide](user_manual/03_approver_guide.md) · [ITIL Specialist & Auditor Guide](user_manual/04_itil_specialist_guide.md) · [Administrator Manual](ADMIN_MANUAL.md)

---

## Modular Role-Based Manuals (Audience Guides)

For maximum clarity and role-specific usability, the ServiceAnker user documentation is additionally divided into four specialized role-based manuals:

| Guide | Target Audience & Domain | Core Topics | Direct Link |
| :--- | :--- | :--- | :--- |
| **01. End User Guide (Self-Service)** | Requesters, Customers, Employees | Report incidents, service catalog/orders, track tickets, Knowledge Base & feedback | [`docs/en/user_manual/01_requester_guide.md`](user_manual/01_requester_guide.md) |
| **02. Agent & Support Team Manual** | Service Desk, 1st/2nd Level Agents, Teamleads | Queues, ITIL status matrix, SLAs, notes/email, subtasks, macros & AI assistance | [`docs/en/user_manual/02_agent_guide.md`](user_manual/02_agent_guide.md) |
| **03. Approver & Manager Guide** | Supervisors, Budget Owners, CAB Members | Request approvals, CAB voting, IRM recertification & approval deputies | [`docs/en/user_manual/03_approver_guide.md`](user_manual/03_approver_guide.md) |
| **04. ITIL Specialist & Auditor Manual** | Change/Problem Managers, Incident Commanders, CMDB, SAM, Auditors | ECM (RFCs), War Room (MIM), Problem/KEDB, CMDB, SAM licenses, audit logs | [`docs/en/user_manual/04_itil_specialist_guide.md`](user_manual/04_itil_specialist_guide.md) |

---

## Module Manuals for Users & Specialists (`docs/en/modules/user/`)

In addition to the four role-based guides, standalone, in-depth user manuals following a consistent 5-chapter structure are available for the **Application Core** and for **each of the 16 system modules** (`App\Enums\SystemModule`) (disabled modules are automatically hidden in the Documentation Center at `/documentation/user`):

| No. | Module / Area | SystemModule Key | Core Topics (Users & Specialists) | User Manual |
| :--- | :--- | :--- | :--- | :--- |
| **00** | **Application Core & Base Functions** | *(System Core)* | Login/SSO/MFA, profile, notifications, deputies, `Ctrl+K` search, pins, import/export, Audit Log | [`docs/en/modules/user/00_base.md`](modules/user/00_base.md) |
| **01** | **Incident & Request Management** | `ticketing` | Incidents (`INC#`), Service Requests (`SRQ#`), net SLA, state machine, email threading, subtasks | [`docs/en/modules/user/01_ticketing.md`](modules/user/01_ticketing.md) |
| **02** | **Enterprise Change Management** | `change_management` | 7-phase RFC lifecycle (`CHG#`), CAB voting, deployment types, Change Calendar, PIR | [`docs/en/modules/user/02_change_management.md`](modules/user/02_change_management.md) |
| **03** | **CMDB, Inventory Management & SACM** | `cmdb` | CIs, QR inventory scan, SACM baselines, drift detection, interactive blast-radius topology | [`docs/en/modules/user/03_cmdb.md`](modules/user/03_cmdb.md) |
| **04** | **Identity & Rights Management (IRM)** | `irm` | Position target blueprints, access requests (`IRM#`), target-vs.-actual reconciliation, recertification, queue | [`docs/en/modules/user/04_irm.md`](modules/user/04_irm.md) |
| **05** | **Knowledge Base** | `knowledge_base` | Public self-help FAQs, internal runbooks, Known Errors (KEDB), Smart-Search deflection | [`docs/en/modules/user/05_knowledge_base.md`](modules/user/05_knowledge_base.md) |
| **06** | **Reports, KPIs & CSAT** | `reporting_csat` | MTTR, SLA compliance, 1-click CSAT feedback loop, management reporting & exports | [`docs/en/modules/user/06_reporting_csat.md`](modules/user/06_reporting_csat.md) |
| **07** | **System Status & Service Monitoring** | `status_page` | 5-level availability indicator (`/status`), scheduled maintenance windows, broadcast banners | [`docs/en/modules/user/07_status_page.md`](modules/user/07_status_page.md) |
| **08** | **Artificial Intelligence & LLM Assistants** | `ai_assistant` | 6 Human-in-the-Loop AI assistants (search, 3-bullet digest, triage, reply draft, KB draft, document analysis) | [`docs/en/modules/user/08_ai_assistant.md`](modules/user/08_ai_assistant.md) |
| **09** | **Problem Management & Root Cause Analysis** | `problem_management` | Problem record (`PRB#`), 5-Whys RCA, workaround broadcast, KEDB publication, incident auto-close | [`docs/en/modules/user/09_problem_management.md`](modules/user/09_problem_management.md) |
| **10** | **Major Incident Management & War Room** | `major_incidents` | P1 declaration, Incident Commander, swarm roster, live War Room timeline, stakeholder broadcast, PIR | [`docs/en/modules/user/10_major_incidents.md`](modules/user/10_major_incidents.md) |
| **11** | **Canned Responses & Action Macros** | `canned_responses_macros` | `/` shortcuts with dynamic placeholders, transactional 1-click action chains | [`docs/en/modules/user/11_canned_responses_macros.md`](modules/user/11_canned_responses_macros.md) |
| **12** | **IT Contract Management & License Compliance** | `contract_and_license_management` | Contracts with 90/60/30-day deadline monitor, SAM license pools, DIN 66399 decommissioning certificate | [`docs/en/modules/user/12_contract_and_license_management.md`](modules/user/12_contract_and_license_management.md) |
| **13** | **Application Procurement & Onboarding** | `app_procurement` | Progressive dossier (`APP#`), split-screen dossier drawer, departmental & test gates, Go-Live transition, PDF dossier | [`docs/en/modules/user/13_app_procurement.md`](modules/user/13_app_procurement.md) |
| **14** | **SCIM 2.0 Identity Provisioning** | `scim` | Automated Joiner/Mover/Leaver profile management from cloud IdPs (Entra ID, Okta) | [`docs/en/modules/user/14_scim.md`](modules/user/14_scim.md) |
| **15** | **Self-Service Orders & Requests** | `self_service_orders` | Streamlined order, approval, and provisioning hub (`/orders`) | [`docs/en/modules/user/15_self_service_orders.md`](modules/user/15_self_service_orders.md) |
| **16** | **Vulnerability Management** | `vulnerability_management` | Security cockpit (`VUL#`), advisory triage (CERT-Bund/KEV/NVD/OSV), scanner imports, Shadow IT, patch campaigns, 4-eyes exceptions & compliance reports (`/vulnerabilities`) | [`docs/en/modules/user/16_vulnerability_management.md`](modules/user/16_vulnerability_management.md) |

---

## Table of Contents (Complete Reference)

1. [Getting Started & Navigation](#1-getting-started--navigation)
    - 1.1 [Signing In & Signing Out](#11-signing-in--signing-out)
    - 1.2 [Forgot Password & Password Reset](#12-forgot-password--password-reset)
    - 1.3 [Personal Profile, Appearance Mode (Dark Mode) & Changing Your Password](#13-personal-profile-appearance-mode-dark-mode--changing-your-password)
    - 1.4 [The Dashboard at a Glance](#14-the-dashboard-at-a-glance)
    - 1.5 [Roles & Permissions Concept](#15-roles--permissions-concept)
    - 1.6 [Overview of Application Areas & Controllers](#16-overview-of-application-areas--controllers)
    - 1.7 [Topbar Ergonomics: Global Quick Search (Ctrl + K) & Personal Quick Links](#17-topbar-ergonomics-global-quick-search-ctrl--k--personal-quick-links)
    - 1.8 [Accessible Confirmation Dialogs & Toast Notifications](#18-accessible-confirmation-dialogs--toast-notifications)
2. [For End Users & Customers (Requesters)](#2-for-end-users--customers-requesters)
    - 2.0 [Universal Order & Request Management (/orders)](#20-universal-order--request-management-orders)
    - 2.1 [Reporting an Incident with Live Solution Search](#21-reporting-an-incident-with-live-solution-search)
        - 2.1.1 [Standardized Ticket Number Format](#211-standardized-ticket-number-format)
    - 2.2 [Submitting a Service Request via the Catalog](#22-submitting-a-service-request-via-the-catalog)
    - 2.3 [Viewing & Tracking Your Own Tickets](#23-viewing--tracking-your-own-tickets)
    - 2.4 [Communicating with Support (Comments & Email)](#24-communicating-with-support-comments--email)
    - 2.5 [Uploading & Downloading File Attachments](#25-uploading--downloading-file-attachments)
    - 2.6 [Confirming a Resolution or Reopening a Ticket](#26-confirming-a-resolution-or-reopening-a-ticket)
    - 2.7 [Submitting a Satisfaction Rating (CSAT)](#27-submitting-a-satisfaction-rating-csat)
    - 2.8 [Using the Knowledge Base & FAQ](#28-using-the-knowledge-base--faq)
    - 2.9 [Checking the Status Page During System Outages](#29-checking-the-status-page-during-system-outages)
    - 2.10 [Requesting New Permissions & Viewing Your Access (IRM)](#210-requesting-new-permissions--viewing-your-access-irm)
3. [For Agents & Support Teams (Agents & Teamleads)](#3-for-agents--support-teams-agents--teamleads)
    - 3.1 [Ticket Queues, Activity Tracking & Ticket List Ergonomics](#31-ticket-queues-activity-tracking--ticket-list-ergonomics)
    - 3.2 [Taking Ownership & Managing Ticket Assignments](#32-taking-ownership--managing-ticket-assignments)
    - 3.3 [ITIL Ticket Lifecycle, Status Transitions & Role Permissions](#33-itil-ticket-lifecycle-status-transitions--role-permissions)
        - 3.3.1 [Allowed Status Transitions by Role and Mode (ITIL vs. Practical / Custom)](#331-allowed-status-transitions-by-role-and-mode-itil-vs-practical--custom)
        - 3.3.2 [Mandatory Fields & Conditions for Status Changes](#332-mandatory-fields--conditions-for-status-changes)
        - 3.3.3 [Automatic Status Transitions Triggered by Side Actions](#333-automatic-status-transitions-triggered-by-side-actions)
        - 3.3.4 [Complete Ticket Permissions Matrix by Role (RBAC)](#334-complete-ticket-permissions-matrix-by-role-rbac)
    - 3.4 [Ergonomic Quick-Action Footer & Collapsible Sidebar](#34-ergonomic-quick-action-footer--collapsible-sidebar)
    - 3.5 [Net SLA Deadlines & Automatic Pausing](#35-net-sla-deadlines--automatic-pausing)
    - 3.6 [Public Comments vs. Internal Notes](#36-public-comments-vs-internal-notes)
    - 3.7 [History Ergonomics: Collapsible Entries & Focus on the Latest Message](#37-history-ergonomics-collapsible-entries--focus-on-the-latest-message)
    - 3.8 [Sending, Replying to & Forwarding Emails Directly from a Ticket](#38-sending-replying-to--forwarding-emails-directly-from-a-ticket)
    - 3.9 [Agent Collision Detection](#39-agent-collision-detection)
    - 3.10 [Checking Off & Managing Subtasks](#310-checking-off--managing-subtasks)
    - 3.11 [Linking Master/Child Tickets & Workarounds](#311-linking-masterchild-tickets--workarounds)
    - 3.12 [Transferring Tickets Between Service Centers](#312-transferring-tickets-between-service-centers)
    - 3.13 [Authoring Knowledge Articles & Known Errors](#313-authoring-knowledge-articles--known-errors)
    - 3.14 [AI Assistance Features in Daily Agent Work (Human-in-the-Loop)](#314-ai-assistance-features-in-daily-agent-work-human-in-the-loop)
4. [For Approvers & Managers (Approver / CAB)](#4-for-approvers--managers-approver--cab)
    - 4.1 [Approving Service Requests](#41-approving-service-requests)
    - 4.2 [Change Advisory Board (CAB): Approving Changes](#42-change-advisory-board-cab-approving-changes)
    - 4.3 [Recertification of Permissions (IRM Campaigns)](#43-recertification-of-permissions-irm-campaigns)
5. [Enterprise Change Management (ECM)](#5-enterprise-change-management-ecm)
    - 5.1 [Creating a Request for Change (RFC)](#51-creating-a-request-for-change-rfc)
    - 5.2 [The 8-Phase Lifecycle of a Change](#52-the-8-phase-lifecycle-of-a-change)
    - 5.3 [Change Calendar & Collision Detection](#53-change-calendar--collision-detection)
    - 5.4 [Completing the Post-Implementation Review (PIR)](#54-completing-the-post-implementation-review-pir)
6. [Problem Management & Root Cause Analysis (RCA / KEDB)](#6-problem-management--root-cause-analysis-rca--kedb)
    - 6.1 [Overview & Lifecycle of a Problem](#61-overview--lifecycle-of-a-problem)
    - 6.2 [Logging a Problem & Linking Incidents](#62-logging-a-problem--linking-incidents)
    - 6.3 [Root Cause Analysis (RCA), Master Data & 5-Whys Methodology](#63-root-cause-analysis-rca-master-data--5-whys-methodology)
    - 6.4 [Broadcasting a Workaround & Updating Incidents](#64-broadcasting-a-workaround--updating-incidents)
    - 6.5 [Resolving a Problem & Auto-Closing Linked Incidents](#65-resolving-a-problem--auto-closing-linked-incidents)
    - 6.6 [Known Error Database (KEDB) & Creating a Change Request (RFC)](#66-known-error-database-kedb--creating-a-change-request-rfc)
7. [Major Incident Management (MIM) & Live War Room](#7-major-incident-management-mim--live-war-room)
    - 7.1 [Crisis Cockpit (`/major-incidents`)](#71-crisis-cockpit-major-incidents)
    - 7.2 [Declaring a Major Incident (`/tickets/{id}`)](#72-declaring-a-major-incident-ticketsid)
    - 7.3 [The Live War Room (`/major-incidents/{id}/war-room`)](#73-the-live-war-room-major-incidentsidwar-room)
    - 7.4 [Post-Incident Review (PIR) & Lessons Learned (`/major-incidents/{id}/pir`)](#74-post-incident-review-pir--lessons-learned-major-incidentsidpir)
    - 7.5 [Canned Responses & 1-Click Action Macros in Ticket Processing](#75-canned-responses--1-click-action-macros-in-ticket-processing)
8. [CMDB & Asset Management in Daily Operations](#8-cmdb--asset-management-in-daily-operations)
    - 8.1 [Searching, Creating Assets & Understanding the Detail View](#81-searching-creating-assets--understanding-the-detail-view)
    - 8.2 [Linking Assets to Tickets](#82-linking-assets-to-tickets)
    - 8.3 [Visualizing Relationships & Impact Analysis](#83-visualizing-relationships--impact-analysis)
    - 8.4 [Mobile Inventory Scan via QR Code](#84-mobile-inventory-scan-via-qr-code)
9. [For Auditors & Compliance Reviewers (Auditor / Revisor)](#9-for-auditors--compliance-reviewers-auditor--revisor)
    - 9.1 [Read-Only & Self-Service Behavior of the System](#91-read-only--self-service-behavior-of-the-system)
    - 9.2 [Searching & Filtering the Tamper-Proof Audit Log](#92-searching--filtering-the-tamper-proof-audit-log)
    - 9.3 [Exporting Audit Reports](#93-exporting-audit-reports)
10. [Data Management (Import & Export)](#10-data-management-import--export)
    - 10.1 [Exporting Data (CSV & JSON)](#101-exporting-data-csv--json)
    - 10.2 [Guided Import Wizard](#102-guided-import-wizard)
    - 10.3 [IT Contract Management & Software License Compliance (SAM)](#103-it-contract-management--software-license-compliance-sam)
    - 10.4 [Service Configuration Management (SACM, `SacmController`)](#104-service-configuration-management-sacm-sacmcontroller)
    - 10.5 [Application Procurement & Software Onboarding (`AppProcurementController`, `/app-procurement`)](#105-application-procurement--software-onboarding-appprocurementcontroller-app-procurement)
11. [Frequently Asked Questions & Troubleshooting (FAQ)](#11-frequently-asked-questions--troubleshooting-faq)
    - 11.1 [Why can't a ticket be set to "Resolved", "Closed", or "Pending Customer"?](#111-why-cant-a-ticket-be-set-to-resolved-closed-or-pending-customer)
    - 11.2 [Why is the SLA timer not advancing on some tickets?](#112-why-is-the-sla-timer-not-advancing-on-some-tickets)
    - 11.3 [Why do I see a warning that a colleague is currently editing the ticket?](#113-why-do-i-see-a-warning-that-a-colleague-is-currently-editing-the-ticket)
    - 11.4 [Why do I see the message "Maintenance Mode Active (HTTP 503)"?](#114-why-do-i-see-the-message-maintenance-mode-active-http-503)
    - 11.5 [Where can I find my previously closed tickets?](#115-where-can-i-find-my-previously-closed-tickets)
    - 11.6 [How does the public live demo work?](#116-how-does-the-public-live-demo-work)

---

## 1. Getting Started & Navigation

### 1.1 Signing In & Signing Out
* **Access:** Open the URL of your ServiceAnker instance (e.g., `http://localhost:8080/login`).
* **Sign In:** Enter your username (or email address) and password.
* **Sign Out:** Click your username in the top-right corner of the navigation bar and select **Sign Out**.
* **Direct Links (Deep Links):** If you click a link in a notification email (for example, to a ticket `/tickets/123`, an approval, or a procurement dossier `/app-procurement/45`) while not signed in, you will be directed to the login page. After successful authentication (including optional 2-factor verification or Enterprise SSO), ServiceAnker automatically redirects you straight to the requested record.

### 1.2 Forgot Password & Password Reset
If you have forgotten your password, you can reset it yourself:
1. Click **"Forgot password?"** (`/password-reset`) on the login page.
2. Enter your registered email address and click **"Request Reset Link"**.
3. You will receive an email containing a secure one-time link (valid for 30 minutes).
4. Click the link in the email, set a new password, and confirm your entry.

### 1.3 Personal Profile, Appearance Mode (Dark Mode) & Changing Your Password
Under **My Profile** (`/profile`, `ProfileController`) and directly in the user dropdown at the top right:

* **My Workplace / Location:** You can voluntarily select, update, or clear your current workplace location (e.g., *Headquarters › Building B › 2nd Floor › Room 214*). This helps the service team with on-site support and is shown to agents directly in the requester card of a ticket.
* **My Assigned Devices:** When the CMDB module is enabled, your profile displays a concise list of all devices currently assigned to you personally, including a 1-click *Report Incident* shortcut for each device.
* **Master Data:** View your username, email address, assigned role, and organizational position.
* **Appearance & Theme (System / Light / Dark):** Use the three-state toggle in the expanded user menu at the top right or under *"Appearance & Theme"* at `/profile` to switch instantaneously without a page reload between **System** (default – automatically follows your operating system's light/dark preference), **Light**, and **Dark** (high-contrast Slate dark theme). The centrally configured corporate color scheme is automatically delivered via `AppearanceController` (`/appearance/custom-scheme.css`). Print views and PDF dossiers are always automatically rendered in the light print layout.
* **Switching Display Language (`LocaleController`, `POST /locale`):** ServiceAnker is available in German and English by default (depending on the languages enabled by administration). You can switch your personal display language at any time directly from the user dropdown, under *"My Profile → Language & Region"*, on the login page, or in the demo banner. Your selection is persisted permanently for signed-in accounts (and isolated per session/cookie in demo and audit modes) and controls not only the interface but also date/number formats, personal email notifications, interactive PDF/CSV exports, and AI reply drafts.
* **Change Password:** Enter your current password and your new password twice. The new password must meet your organization's password complexity requirements.

### 1.3.1 Setting Up Two-Factor Authentication (MFA / TOTP)
Under **My Profile → MFA** (`/profile/mfa`, `ProfileMfaController`):
* Protect your user account with time-based one-time passwords (**TOTP per RFC 6238**).
* **Setup via QR Code:** Scan the displayed QR code with an authenticator app (e.g., Microsoft Authenticator, Google Authenticator, 1Password, Bitwarden, or FreeOTP). Enter the current 6-digit code to confirm.
* **Emergency Recovery Codes:** After activation, you receive 8 personal recovery codes (format `xxxx-xxxx`). Store them in a safe place. If you lose your smartphone, you can sign in using a recovery code. Each code is valid exactly once.
* **Managing & Disabling MFA:** You can generate new recovery codes at any time or disable two-factor authentication by entering your password.

### 1.3.2 Modular Notification Preferences (Email Controls)
Under **My Profile → Notifications** (`/profile/notifications`, `ProfileNotificationController`):
* **Granular Control by Module, Role, and Event:** For every active module, you can specify granularly which events trigger email notifications. Only categories and events matching enabled modules and your ITIL role are shown (end users are not cluttered with internal operational, CAB, contract, or vulnerability alerts). Preferences for hidden modules or roles remain preserved in the background.
* **Application Procurement & Onboarding:** Dedicated category for review gate assignments, reviewer clarification requests, applicant replies, as well as approval and rejection notices including direct deep links into the portal (`/procurement/{id}#gate-{gateId}`).
* **1-Click Quick Presets:**
  * **Urgent & Assignments Only (Recommended for 2nd/3rd Level):** Immediately notifies you about tickets assigned directly to you (`ticket.assigned`), assigned procurement gates (`procurement.gate_assigned`), open clarifications, SLA escalations, approval requests, and Major Incident broadcasts – while muting routine emails.
  * **Default / My Records (Recommended for Active Agents):** Enables emails for all records where you are the assignee, requester, reviewer, or approver.
  * **Full Feed (All):** Enables all notifications including Service Center transfers.
  * **No Emails (Mute):** Disables all optional email notifications.
* **Mandatory Security Notifications:** Transactional security and account emails (such as password reset links) are marked as mandatory and can never be disabled for security reasons.

### 1.3.3 Personal Approval Deputies (Approvals & Absences)
Under **My Profile → Approval Deputies** (`/profile/deputies`, `ProfileDeputyController`):
* **Designating Deputies for Approvals:** Add one or more active colleagues who are authorized to decide pending approvals in tickets (Service Requests, Changes) on your behalf during vacations or absences.
* **Validity Period (From / To):** Optionally define a start and end date for the delegation (e.g., your exact vacation dates). Without dates specified, the delegation remains active until disabled or deleted.
* **Instant Activation/Deactivation:** With a single click on *Disable* / *Enable*, any delegation can be paused temporarily without deleting its configuration.
* **Transparent Overview of Active Delegations:** The lower table lists all colleagues for whom you are currently authorized as a deputy, including each validity period.
* **Auditability & Audit Trail:** When a deputy makes a decision, the originally assigned approver remains recorded on the item. The user who actually performed the action is permanently logged in `decided_by_user_id` and transparently displayed in the ticket history and Audit Log with the note *(on behalf of / Deputy)*.

### 1.4 The Dashboard at a Glance
After signing in, you land on the **role-adaptive Dashboard** (`/`), which tailors its cockpit, KPIs, and quick actions to your ITIL role:
* **As a Requester:** You see Smart Search, direct entry points to report an incident or request a service, and your open tickets and orders.
* **As an Agent or Teamlead:** You immediately see assigned, unassigned, and SLA-critical tickets, active Major Incidents, and direct queue/reporting shortcuts; the secondary Self-Service section collapses neatly on demand.
* **As an Approver:** You see a dedicated approval cockpit with direct links into the cross-module **"My Approvals" hub** (`/orders?tab=approvals`) covering Tickets, Changes (CAB), Application Procurement gates, Vulnerability exceptions, and active IRM recertification campaigns.
* **As an Asset Manager:** You see your CMDB and SAM workspace with open drift counts, contract expiry alerts, and license compliance metrics (including overbooked and expired pools).
* **As an Auditor (Revisor):** You see the read-only audit cockpit with immediate shortcuts to Audit Logs, Reports, and Data Exports.
* **As an Administrator (Admin):** You additionally receive a priority **four-eyes focus banner** whenever pending role/permission or module toggle requests await second-eye review.

### 1.5 Roles & Permissions Concept
ServiceAnker dynamically adapts navigation menus and visible functions to your role:
* **Requester:** Can submit and track own requests, comment, and provide feedback.
* **Agent:** Processes tickets, manages Configuration Items (CIs), and maintains the Knowledge Base.
* **Teamlead:** Manages team tickets, prioritizes workloads, handles escalations, and evaluates KPI/SLA and CSAT reports.
* **Asset Manager:** Maintains inventory items (CMDB including SACM baselines, drifts, topology & external sync), IT contracts & software licenses (SAM including DIN 66399 disposal), CMDB imports/exports, QR code labels, discovery scanners, Go-Live transitions, and personal self-service requests.
* **Approver:** Reviews and approves Service Requests, Changes (CAB), procurement review gates, vulnerability exceptions, and IRM permissions centrally via **"My Approvals"** (`/orders?tab=approvals`).
* **Auditor (Revisor):** Full read-only access across all areas and Audit Logs without operational write permissions.
* **Administrator (Admin):** Configures the entire system (see the [Administrator Manual](ADMIN_MANUAL.md)).

### 1.6 Overview of Application Areas & Controllers

For orientation for both users and developers, the following overview maps each area of the user interface to its handling controller:

| Application Area | URL Path | Responsible Controller | Primary Target Audience |
| :--- | :--- | :--- | :--- |
| **Sign-In & Authentication** | `/login`, `/logout` | `AuthController` | All Users |
| **Password Reset** | `/password-reset` | `PasswordResetController` | All Users |
| **Personal Profile** | `/profile` | `ProfileController` | All Users |
| **Language Switch & Frontend Catalog** | `/locale`, `/i18n/{locale}.js` | `LocaleController` | All Users & Guests |
| **Corporate Design Stylesheet** | `/appearance/custom-scheme.css` | `AppearanceController` | All Users & Guests |
| **Two-Factor Authentication (MFA / TOTP)** | `/profile/mfa` | `ProfileMfaController` | All Users |
| **Notification Preferences** | `/profile/notifications` | `ProfileNotificationController` | All Users |
| **Approval Deputies Management** | `/profile/deputies` | `ProfileDeputyController` | All Users |
| **Main Dashboard (Role-Adaptive)** | `/` | `DashboardController` | All Users (adaptive per ITIL role) |
| **Orders & Central Approval Hub** | `/orders`, `/orders?tab=approvals` | `OrderController` | All Users (Self-Service) & Approvers (5-domain hub) |
| **Vulnerability Management (Cockpit, Triage, Scanners & Reports)** | `/vulnerabilities`, `/vulnerabilities/triage`, `/vulnerabilities/imports`, `/vulnerabilities/shadow-it`, `/vulnerabilities/campaigns`, `/vulnerabilities/exceptions`, `/vulnerabilities/reports` | `VulnerabilityController` | CISO, Agent, Team Lead, Approver, Asset Owners, Auditor |
| **Tickets (Incidents & Requests)** | `/tickets/*` | `TicketController` | Requester, Agent, Teamlead |
| **Major Incident Management & War Room** | `/major-incidents/*` | `MajorIncidentController` | Agent, Teamlead, Incident Commander |
| **Problem Management & RCA** | `/problems/*` | `ProblemController` | Agent, Teamlead, Problem Manager |
| **Change Management (ECM & CAB)** | `/changes/*` | `ChangeController` | Agent, Teamlead, Approver |
| **CMDB & Asset Inventory** | `/cmdb/*` | `CmdbController` | Agent, Teamlead, Asset Manager |
| **Locations & Rooms** | `/locations` | `LocationController` | Agent, Teamlead, Asset Manager, Facility Management (Custom Role), Revisor, Admin |
| **Service Configuration Management (SACM)** | `/cmdb/baselines`, `/cmdb/drifts`, `/cmdb/health`, `/cmdb/{id}/topology` | `SacmController` | Agent, Teamlead, Asset Manager, Approver, Revisor, Admin |
| **Identity & Rights Management (IRM)** | `/irm/request`, `/irm/my-access`, `/irm/team-access`, `/irm/entitlements`, `/irm/entitlements/connectors`, `/irm/positions` (fallback when IRM is disabled: `/admin/settings/positions`), `/irm/actual-entitlements`, `/irm/certification`, `/irm/queue` | `AccessRequestController`, `EntitlementController`, `ProvisioningConnectorController`, `PositionController`, `TargetSystemImportController`, `CertificationController`, `ProvisioningQueueController` | Requester, Approver, Agent, Teamlead, Revisor, Admin |
| **IT Contract Management** | `/contracts/*` | `ContractController` | Teamlead, Asset Manager, Revisor |
| **Software License Management (SAM)** | `/licenses/*` | `LicenseController` | Teamlead, Asset Manager, License Manager, Revisor |
| **Application Procurement & Software Onboarding** | `/app-procurement/*` | `AppProcurementController` | Requester, Agent, Teamlead, Approver (InfoSec/DPO/Architecture/Purchasing), Revisor, Admin |
| **Procurement & Process Reporting** | `/app-procurement/reporting` | `ProcurementReportingController` | Teamlead, Revisor, Admin, Process Manager |
| **Knowledge Base** | `/kb/*` | `KnowledgeBaseController` | All Users |
| **Documentation Center & Manuals** | `/documentation/*` | `DocumentationController` | All Users (role-based catalog) |
| **CSAT Satisfaction Rating** | `/feedback/*` | `FeedbackController` | Requester |
| **Public Status Page** | `/status` | `StatusPageController` | All Users / Customers |
| **Reporting & KPIs** | `/reports` | `ReportController` | Teamlead, Revisor, Admin |
| **Tamper-Proof Audit Log** | `/audit` | `AuditLogController` | Revisor, Admin |
| **Data Management (Import/Export)** | `/data/*` | `DataManagementController` | Asset Manager, Teamlead, Revisor (Export/History), Admin |
| **Topbar Quick Links (Pins)** | `/api/quick-links/*` | `UserQuickLinkController` | All Users |
| **Global Spotlight Search (`Ctrl+K`)** | `/api/search/global` | `GlobalSearchController` | All Users |

---

### 1.7 Topbar Ergonomics: Global Quick Search (Ctrl + K) & Personal Quick Links

The application topbar at the top of the screen is permanently available to every user and offers two core productivity tools:

#### 1.7.1 Global Spotlight Search (`GlobalSearchController`, `Ctrl + K`)
* **Keyboard Shortcut:** Press **`Ctrl + K`** (or `Cmd + K` on macOS) anywhere in the system, or click the centered search field in the topbar (`Search...`), to open the floating Spotlight search modal.
* **Cross-Module Instant Results:** Starting at 2 characters, the system simultaneously searches all active areas authorized for your permissions:
  * **Tickets & Service Catalog:** Direct lookup by ticket number (e.g., `#1042` or `INC#2026-001`), keywords in the subject, as well as matching service catalog templates (`/tickets/create-request`).
  * **Major Incidents (MIM):** Direct jump into active crisis War Rooms for authorized agents and assigned responders.
  * **Application Procurement:** Search by procurement number (`APP#...`), title, software name, or vendor (end users only see their own requests).
  * **Contracts & Software Licenses (SAM):** Quick lookup of IT contracts (contract number, title, vendor, cost center) and license pools (product, vendor, license model) if read permission is granted.
  * **CMDB Assets:** Find servers, workstations, and devices by hostname, asset tag, serial number, or IP address.
  * **Knowledge Base:** Quick access to published guides and standard solutions.
  * **Users & Contacts:** Find colleagues and team members by name or email address (requires `user.view`).
  * **Changes & Problems:** Fast access to relevant RFCs and Problem records.
  * **Identity & Rights (IRM):** Direct search for organizational positions and recertification campaigns according to your IRM permissions.
  * **System Status:** Search monitored IT services and their current operational state (`/status`).
* **Keyboard Navigation:** Use the `Up/Down Arrow` keys to navigate through the result list and press `Enter` to jump straight to the selected record. Press `Esc` at any time to close the search modal.

#### 1.7.2 Personal Quick Links & Bookmarks (`UserQuickLinkController`)
* **1-Click Pinning (Pin Icon):** Next to the page title in the topbar is a pushpin icon. Clicking it pins the currently open view (such as a filtered ticket list or a CMDB registry) as a chip in your personal topbar quick-link bar.
* **Permanent Persistence:** Up to 8 personal quick links are stored per user in the database and remain available across all devices.
* **Management & Sorting (`+` Icon):** Clicking the `+` button at the end of the quick-link bar opens the management dialog:
  * Reorder quick links using the up and down arrow controls.
  * Customize link names and associated icons (ticket, server, knowledge, star, folder, etc.).
  * Remove quick links you no longer need with a single click.

### 1.8 Accessible Confirmation Dialogs & Toast Notifications

To ensure a consistent, calm, and secure working environment across all browsers and operating systems, ServiceAnker never uses native browser popups:
* **Modal Confirmation Dialogs:** For security-critical actions (such as deleting a deputy, disabling MFA, transferring a ticket to another Service Center, or opening a crisis War Room), a centered dialog opens in the ServiceAnker design. To prevent accidental deletions, keyboard focus defaults to **"Cancel"** for destructive actions. You can dismiss any dialog at any time with the `Escape` key or confirm it with `Enter`.
* **Unified Toast Notifications & Universal Scroll Preservation:** All feedback on your actions (success, info, warning, and error)—both inside the workspace and on login pages—appears consistently as floating toast cards in the bottom-right corner (full-width at the bottom on mobile screens). Success, info, and warning notifications auto-dismiss after a few seconds with a subtle progress bar (pausing on hover or keyboard focus), whereas error notifications remain visible until you explicitly close them; once three or more notifications are open, a compact **"Dismiss all"** button appears. ServiceAnker also automatically preserves your scroll position across the entire workspace—in both the main navigation sidebar and the Documentation Center sidebar (across page changes and collapsing/expanding, automatically bringing the active item into view if you jumped in via search or quick links), as well as in long views, wide tables, ticket and procurement sidebars, edit dialogs, browser reloads (`F5`), and Back/Forward history navigation.

---

## 2. For End Users & Customers (Requesters)

> [!TIP]
> **Standalone Guide:** A compact, focused guide tailored specifically to requesters and end users is available in [`docs/en/user_manual/01_requester_guide.md`](user_manual/01_requester_guide.md).

### 2.0 Universal Order & Request Management (`/orders`)
If classic helpdesk ticketing is disabled in your ServiceAnker instance (for example, in a pure IRM deployment), the streamlined **Orders** area (`/orders`) replaces the **Tickets** menu item:
* **My Orders & Permissions:** Complete overview of all requested and assigned permissions, their origin (position target blueprint vs. direct request), and current processing status.
* **New Request:** Clicking *"New Request / Request Access"* takes you directly to the access permission catalog (`/irm/request`).
* **Approvals:** Supervisors and reviewers see all requests awaiting secondary approval here.
* **Provisioning:** IT specialists get direct access to pending provisioning tasks.

### 2.1 Reporting an Incident with Live Solution Search
An incident occurs when an existing IT service is interrupted or not working properly (e.g., a printer stops working or Outlook fails to start).

1. In the navigation menu, click **Tickets → Report Incident** (`/tickets/create-incident`). The creation form uses the same **two-column layout** as the ticket detail view: on the left, a guided 3-step structure walks you through reporting, while the sticky right sidebar consistently places **Requester & Co-Requesters**, **Classification**, **Linked Devices / Systems (CMDB)**, and **Attachments** in the exact same positions.
2. **Step 1 — Choose an Intake Area:** Click the matching area card (e.g., *Hardware & Workplace*, *Software & Applications*, or *Other*). Matching incident templates are filtered automatically.
3. **Step 2 — Template, Affected Device / Application & Routing:**
   * Optionally choose an **Incident Template** (prefills subject and troubleshooting checklist) and/or select the **affected device / application** from your data-minimized picker (*My Assigned Devices*, *Devices at My Location*, and approved *Shared Applications & Services*).
   * The **live routing display** immediately shows which support team will receive your report: if the device or application (or its asset type) has a 1st-level Service Center assigned, the incident routes there automatically — or directly to its 2nd-level team if only a 2nd-level team is configured; otherwise the selected template's Service Center or an intake area's default Service Center applies. When none of these determines a team automatically and multiple Service Centers are available, the field intentionally remains empty and requires an explicit selection of a **1st-level Service Center** (agents choose from all active centers; if only one center is selectable, it is preselected automatically). No confusing category dropdown is required for incidents.
4. **Step 3 — Describe the Incident & Live Solution Search (Ticket Deflection):**
   * Enter a descriptive **Title** (e.g., *"2nd floor printer produces streaky pages"*). As you type, matching Knowledge Base articles appear automatically — if one solves your problem, click **"Problem Solved (No Ticket Needed)"** to save waiting time!
   * Describe the issue in the **Description** field (paste screenshots straight from your clipboard via `Ctrl+V` — they appear automatically inside the **Attachments** card on the right).
   * Right below in Step 3, answer the two objective questions (**"Who is affected?"** and **"Can you continue working?"**, intentionally preselected at their lowest levels — *"Only me"* and *"Yes – I can keep working (workaround available)"* — for conscious escalation) — the **Classification** card on the right and the live badge immediately show the calculated ITIL Impact, Urgency, and Priority.
   * **Optional — Requester & Co-Requesters:** Inside **Requester & Co-Requesters**, you see the current primary requester and—when permitted by the target Service Center—can submit **On Behalf Of** another user (end users are automatically added as a **co-requester**) and add up to 20 active users as **Additional Requesters / Co-Requesters**.
   * Optionally upload files up to 10 MB under **Attachments**.
5. Click **"Report Incident"** in the sticky footer bar at the bottom right. You immediately receive a standardized ticket number (e.g., `INC#2026-10-27-0001`). Inside the opened ticket, your original submission details (both answers, intake area, template, selected device/system, and your location at submission time) appear immutably right below the description under **"Submitted Intake Details"** for both you and support staff; for linked assets, agents also see any configured **2nd-level Service Center** directly on the ticket and pre-selected as a transfer recommendation.

### 2.1.1 Standardized Ticket Number Format
ServiceAnker assigns record numbers using a uniform ITIL format:
* **Service Requests:** `SRQ#YYYY-MM-DD-seq` (e.g., `SRQ#2026-10-27-0001`)
* **Incidents:** `INC#YYYY-MM-DD-seq` (e.g., `INC#2026-10-27-0001`)
* **Changes:** `CHG#YYYY-MM-DD-seq` (e.g., `CHG#2026-10-27-0001`)
* **IRM Access Orders:** `IRM#YYYY-MM-DD-seq` (e.g., `IRM#2026-10-27-0001`)

### 2.2 Submitting a Service Request via the Catalog
A Service Request applies when you want to order or request something new (e.g., a new monitor, a software license, or guest Wi-Fi access).

1. Click **Tickets → Service Catalog** (`/tickets/create-request`).
2. Choose the desired offering from the **Service Catalog**.
3. The request form follows the same **two-column layout** as incident creation and the ticket detail view:
   * **Left column:** Selected service header (with quick link back to the catalog), **Subject**, **Justification** (also supporting direct `Ctrl+V` screenshot paste), and—whenever the template defines extra fields—a dedicated **Additional Information** card directly below (e.g., delivery location, cost center, CMDB selection).
   * **Right sidebar:** **Requester & Co-Requesters** (optional *On Behalf Of* and additional co-requesters when permitted by the Service Center and template), **Classification** (Service Center, fixed category, optional workflow indicator, and urgency with live badge), and **Attachments**.
4. Click **"Submit Request"** in the sticky footer bar at the bottom right. If the service requires approval, the ticket is automatically routed to the primary requester's supervisor for authorization.

### 2.3 Viewing & Tracking Your Own Tickets
Under **Tickets** (`/tickets`), you see all of your own as well as your **co-requested** tickets:
* **Co-Requester & "On Behalf Of" Badges:** Tickets where you are listed as a co-requester or that were submitted on someone's behalf display corresponding badges (*Co-Requester* / *On Behalf Of*) and can be isolated with the **"Co-Requested"** quick filter.
* **Full Public Requester Rights for Co-Requesters:** As a co-requester, you can view the public timeline and public attachments, post public comments, upload files, respond to *Pending Customer* follow-ups (automatically resuming the ticket), confirm resolutions or reopen resolved tickets, and reply directly by email. Internal staff notes remain strictly hidden. Using **"Leave Ticket"** in the sidebar, you can remove yourself from open tickets at any time. Primary requesters manage co-requesters on open tickets inside the **"Requesters & Co-Requesters"** card (when permitted by the Service Center and template); satisfaction surveys (CSAT) continue to be sent exclusively to the primary requester.
* **Color-Coded Status Badges:**
  * <span style="color:blue">New:</span> Ticket has been received and is awaiting initial assignment.
  * <span style="color:orange">In Progress:</span> A support agent is actively working on your ticket.
  * <span style="color:purple">Pending Customer:</span> Support needs additional information from you. **Please reply promptly!**
  * <span style="color:green">Resolved:</span> A solution has been provided.
  * <span style="color:gray">Closed:</span> The record is permanently completed.

### 2.4 Communicating with Support (Comments & Email)
You can reply to support follow-up questions at any time:
* **Via the Web Portal:** Open the ticket, scroll to the **Comments** section, enter your message, and click **"Add Comment"**.
* **Via Email:** Simply reply directly to the notification email in your email client. ServiceAnker automatically matches your reply to the ticket.

### 2.5 Uploading & Downloading File Attachments
* Click **"Choose File"** in the comment or ticket creation form.
* Common file formats are supported (PNG, JPG, PDF, TXT, LOG, ZIP).
* For security reasons, uploaded attachments are validated for malicious file content.
* Downloading: Simply click the attachment's filename in the ticket history.

### 2.6 Confirming a Resolution or Reopening a Ticket
Once support sets your ticket to **Resolved**, you receive a notification containing the resolution summary:
* **Is everything working again?** Click the direct quick action **"Confirm Resolution & Close"** inside the ticket.
* **Does the issue persist?** Click **"Issue Still Persists"** or simply post a public reply in the portal or via email — whenever the transition rules allow requester reopening, the ticket automatically returns to **In Progress** and notifies the support team.
* **Automatic closure after waiting period:** When automatic closure is active for the ticket type, the resolved ticket shows the scheduled automatic closure date (and optionally sends a one-time reminder email beforehand). If no reply is received by that date, the ticket is closed automatically with a public system comment. Agents can permanently pause automatic closure on individual tickets when needed.

### 2.7 Submitting a Satisfaction Rating (CSAT)
After a ticket is closed, you receive a brief satisfaction survey:
* Rate the quality and speed of support from **1 to 5 stars** (fully accessible via keyboard and screen readers using native radio controls).
* Optional: Leave praise or suggestions for improvement in the comment box.
* Your feedback helps the support team continuously improve service quality!

### 2.8 Using the Knowledge Base & FAQ
Under **Knowledge Base** (`/kb`):
* Browse guides, software tips, and documented solutions organized by category.
* Use the combined category and full-text search (including short 2-character abbreviations like `AD`, `IP`, or `2FA`) to find answers without waiting. Support staff also see clearly badged internal runbooks and can edit (`/kb/{id}/edit`) or delete articles directly when authorized.
* **Integrated Documentation Center (`DocumentationController`, `/documentation`):** Via the tile *"Open Documentation Center & Manuals"* or the *"ServiceAnker Documentation"* link at the very bottom of the navigation sidebar, you enter the modern 2-column Documentation Center:
  * **End Users & Agents (`/documentation/user`):** Displays the User Manual, role guides, and enabled module manuals (plus Permissions Reference, Roadmap, and the local Changelog `CHANGELOG.md` for internal support and specialist roles, also directly accessible via the version number in the app footer) in a clean, collapsible navigation sidebar with wrapped short titles, collapsible category groups, automatic scroll restoration when browsing between documents, live multi-word search (automatically expanding matching categories), and a print-optimized reading view. On narrow screens, the document list starts collapsed into a compact bar above the article.
  * **Administrators & Auditors (`/documentation/admin`):** Provides comprehensive access to master manuals, architecture documents, guidelines, and feature specifications.
  * **Multilingual Manuals:** The Documentation Center automatically renders all user, role, and module manuals in your active display language (English or German); if a specialized document is only available in a fallback language, a compact notice banner above the document informs you clearly.
  * All internal cross-references and Markdown links are automatically standardized dynamically.

### 2.9 Checking the Status Page During System Outages
Is a central service (e.g., email, ERP, internet) not working?
* Check the **Status Page** (`/status`) first.
* There, IT publishes real-time updates on known major outages, disruptions, and planned maintenance windows.

### 2.10 Requesting New Permissions & Viewing Your Access (IRM)
Under **Identity & Rights → Request Access** (`/irm/request`, `AccessRequestController`):
* First choose the **Access Recipient** – either an **organizational position** (default) or an **individual person** (personal special entitlement with four-eyes approval).
* Once a recipient is chosen, **Application / System** unlocks automatically (showing only systems with active entitlements; applications whose permissions are already fully assigned or pending appear disabled with a clear notice).
* Under **Requested Entitlement / Role**, all available permissions appear cleanly at the top, while already assigned or pending permissions (*In blueprint*, *Already active*, *Already requested*) are separated below as disabled entries to prevent duplicate requests (expired or revoked rights remain selectable again).
* Finally, specify the **Validity Period** (permanent or temporary until a cutoff date) and the **Business Justification** (plus the separate exception justification when requesting for an individual).
* Your supervisor or the system owner automatically receives the request for approval.
* **My Permissions (`/irm/my-access`):** Gives you full visibility into all permissions currently assigned to you, including their source (position target blueprint vs. individual request) and validity period.
* **Team Permissions (`/irm/team-access`):** Supervisors can review the active permissions of their direct reports here.

---

## 3. For Agents & Support Teams (Agents & Teamleads)

> [!TIP]
> **Standalone Manual:** A detailed hands-on handbook tailored specifically to service desk agents and team leads is available in [`docs/en/user_manual/02_agent_guide.md`](user_manual/02_agent_guide.md).

### 3.1 Ticket Queues, Activity Tracking & Ticket List Ergonomics
In the ticket overview (`/tickets`), agents maintain complete visibility into recent activity and pending replies:
* **Unified Search Field in the Top-Left Toolbar (with Search History & Session Persistence):**
  * Directly in the top-left page toolbar, a single search field searches across ticket number, subject, and description (press `Enter` to submit).
  * **Session Persistence & History:** The last entered search term is remembered throughout your session; recent queries are suggested automatically.
  * **Fast Reset & Shortcut:** Clicking the `×` button inside the search field (or dismissing the search chip) clears the search immediately. Pressing `/` focuses the ticket search field directly (`Ctrl + K` remains reserved for global Spotlight search in the topbar).
* **Visibility-Aware KPI Bar with Exact 1-Click Drilldowns:**
  * The single-row KPI bar (*Total Tickets*, *Open Incidents*, *Open Requests*, *SLA Paused*) strictly counts only tickets visible to your account (assigned Service Centers or the currently filtered Service Center; for requesters, only your own tickets).
  * Each metric is clickable and immediately filters the table to the exact ticket count shown on the tile (such as open incidents only or tickets with paused SLA).
* **1-Click Column-Header Filters & Active Filter Chips:**
  * Click the filter icon directly inside the column headers to filter in one click by **Service Center** (when assigned to more than one center), **Type**, **Priority**, **Status** (including quick groups *All Open* and *SLA Paused*), and **Assignee** (*All*, *Assigned to Me*, *Unassigned*, or specific staff members).
  * Whenever at least one filter is active, a compact chip bar below the table header lists every active filter (including filters on currently hidden columns) for single-click removal alongside **"Reset all"**.
* **Full-Width Ticket Subject & Compact Metadata Row:**
  * Each ticket is rendered as a cohesive two-row entry: the **ticket subject together with category, service catalog item, and involvement badges spans the full table width on top**, followed directly underneath by all selected metadata columns (*Number*, *Service Center*, *Type*, *Priority*, *Status & Activity*, *Due*, *Requester*, *Assignee*, optional *Created*, and *Updated*). This keeps all selected columns visible without horizontal scrolling even when the sidebar is expanded.
* **Customizable Table Columns (Show/Hide & Column Order):**
  * Click **"Columns"** on the right side of the table header to show or hide optional metadata columns (such as *Service Center*, *Due*, *Requester*, *Assignee*, or the optional *Created* column; *Number* remains required and the full-width subject is always displayed).
  * Reorder columns freely via **Drag & Drop** or the **Up/Down buttons**, and restore defaults anytime via **"Reset"**. Preferences are saved directly to your user account across browsers and devices.
* **Sortable Column Headers (Click-to-Sort):**
  * Column headers (*Number*, *Priority*, *Status & Activity*, *Due*, *Created*, *Updated*) can be clicked directly to sort ascending or descending.
* **Full-Row Click Target & Visual SLA Urgency Stripe:**
  * Clicking anywhere on a table row opens the ticket directly (accessible with keyboard navigation).
  * A 3.5px-wide color stripe along the left edge of each row immediately signals urgency (Red = SLA breached / critical, Yellow/Orange = SLA warning / paused).
* **Default Sorting by Latest Activity (`updated_at`):** Tickets with recent updates, new customer replies, or internal activity automatically appear at the top.
* **Activity Quick Filters (View Tabs with Session Persistence):**
  * **Persistent View Selection:** Your chosen view (*All Tickets*, *Action Required*, *Waiting for Reply*, *Unread*) in the table header persists throughout your session – e.g., when you open a ticket, update it, and navigate back to the list.
  * **All Tickets:** Full backlog of your visible scope (clears the view restriction).
  * **Action Required:** Highlights all tickets with a new customer response, unread changes, or a **due follow-up**. Tickets with a scheduled future follow-up are snoozed out of this focus view and automatically resurface at the top once due.
  * **Waiting for Reply:** Displays tickets in *"Pending Customer"* or *"Pending Vendor"* status where the ball is currently with the requester or third party.
  * **Unread:** Filters for tickets that have received updates since you last opened them.
  * **Follow-ups (Staff only):** Lists all due/overdue and scheduled follow-ups, switchable between *"Mine & unassigned"* and *"All in service center"*. Use the *"Hide scheduled"* toggle to temporarily hide future follow-ups from *"All Tickets"* as well.
* **Ticket Follow-ups (Strictly Internal):** Via the footer button (*"Follow-up"*), the sidebar card, directly during status changes to *Waiting*, when sending a ticket email, via bulk actions, or as a macro step, you can schedule a follow-up reminder (including business-day quick presets and an internal note) on any open ticket. When due, the ticket is highlighted, triggers a one-time email notification (plus sidebar badge and dashboard pill), and optionally resumes silently from *Waiting* back to *In Progress*. Incoming replies can optionally auto-resolve the follow-up.
* **Visual Reply & Unread Indicators:**
  * **Blue Dot:** Marks tickets with new activity you have not viewed yet.
  * **`Customer Reply` Badge:** Immediately signals that the requester answered a follow-up question – ideal for spotting which paused tickets have new input.
  * **`Waiting for Reply` Badge:** Indicates the ticket is awaiting input from the requester.

### 3.2 Taking Ownership & Managing Ticket Assignments
* **Claim Ticket:** In the sticky Quick-Action Footer at the bottom of the screen, one click on **"Assign to Me"** atomically assigns the ticket to your user account.
* **Reassign:** Choose the desired colleague under *Assignment* in the footer and click **"Assign"**.
* **Transfer Service Center:** Clicking **"Switch Center ▾"** in the footer opens the transfer panel. After choosing the target Service Center and entering a reason, the ticket is transferred to the appropriate team.

### 3.3 ITIL Ticket Lifecycle, Status Transitions & Role Permissions
ServiceAnker governs the ticket lifecycle through the [`TicketStateMachine`](../../app/Services/TicketStateMachine.php). Under **System Settings (`/admin/settings?tab=transitions`)**, the administrator can choose whether the system enforces the **strict ITIL v4 ruleset (`itil`)** or uses **customizable status transitions (`custom`)** (such as the *Practical / SMB Preset*).

```mermaid
stateDiagram-v2
    [*] --> New: Ticket created
    New --> Assigned: Assigned to agent/group
    New --> InProgress: Direct processing started
    Assigned --> InProgress: Processing started
    InProgress --> PendingCustomer: Waiting for customer reply (SLA paused)
    PendingCustomer --> InProgress: Customer replies
    InProgress --> PendingVendor: Waiting for vendor (SLA paused)
    PendingVendor --> InProgress: Vendor responds
    InProgress --> Resolved: Resolution documented (mandatory field!)
    Resolved --> Closed: Customer confirms / Auto-Close
    Resolved --> InProgress: Customer reopens
    Closed --> [*]
```

#### 3.3.1 Allowed Status Transitions by Role and Mode (ITIL vs. Practical / Custom)

The [`TicketStateMachine`](../../app/Services/TicketStateMachine.php) differentiates status transitions across four role groups. Note: In operational ticket handling, **Agent (`agent`)**, **Teamlead (`teamlead`)**, **Asset Manager (`asset_manager`)**, and **Administrator (`admin`)** share the same IT staff transition matrix.

| Current Status | IT Staff (`agent`, `teamlead`, `asset_manager`, `admin`)<br>**Mode: Strict ITIL Ruleset (`itil`)** | IT Staff (`agent`, `teamlead`, `asset_manager`, `admin`)<br>**Mode: Practical / SMB Preset (`custom`)** | Requester / End User (`requester`)<br>*(own tickets only)* | Approver (`approver`) & Auditor (`revisor`) |
| :--- | :--- | :--- | :--- | :--- |
| **New (`new`)** | &rarr; `Assigned`<br>&rarr; `In Progress`<br>&rarr; `Resolved`<br>*(No direct switch to "Pending Customer" or "Closed")* | &rarr; `Assigned`<br>&rarr; `In Progress`<br>&rarr; `Pending Customer`<br>&rarr; `Pending Vendor`<br>&rarr; `Resolved`<br>&rarr; `Closed` | *No status change allowed* | *No status change allowed* |
| **Assigned (`assigned`)** | &rarr; `In Progress`<br>&rarr; `Pending Customer`<br>&rarr; `Pending Vendor`<br>&rarr; `Resolved` | &rarr; `New`<br>&rarr; `In Progress`<br>&rarr; `Pending Customer`<br>&rarr; `Pending Vendor`<br>&rarr; `Resolved`<br>&rarr; `Closed` | *No status change allowed* | *No status change allowed* |
| **In Progress (`in_progress`)** | &rarr; `Assigned`<br>&rarr; `Pending Customer`<br>&rarr; `Pending Vendor`<br>&rarr; `Resolved` | &rarr; `New`<br>&rarr; `Assigned`<br>&rarr; `Pending Customer`<br>&rarr; `Pending Vendor`<br>&rarr; `Resolved`<br>&rarr; `Closed` | *No status change allowed* | *No status change allowed* |
| **Pending Customer (`pending_customer`)** | &rarr; `In Progress`<br>&rarr; `Resolved`<br>&rarr; `Closed` *(e.g., after timeout)* | &rarr; `Assigned`<br>&rarr; `In Progress`<br>&rarr; `Pending Vendor`<br>&rarr; `Resolved`<br>&rarr; `Closed` | &rarr; `In Progress`<br>*(via reply/comment)* | *No status change allowed* |
| **Pending Vendor (`pending_vendor`)** | &rarr; `In Progress`<br>&rarr; `Pending Customer`<br>&rarr; `Resolved` | &rarr; `Assigned`<br>&rarr; `In Progress`<br>&rarr; `Pending Customer`<br>&rarr; `Resolved`<br>&rarr; `Closed` | *No status change allowed* | *No status change allowed* |
| **Resolved (`resolved`)** | &rarr; `In Progress` *(Reopen)*<br>&rarr; `Closed` | &rarr; `In Progress` *(Reopen)*<br>&rarr; `Pending Customer`<br>&rarr; `Closed` | &rarr; `Closed` *(Confirm resolution)*<br>&rarr; `In Progress` *(Reopen)* | *No status change allowed* |
| **Closed (`closed`)** | **Terminal status** *(no further changes allowed)* | &rarr; `In Progress` *(can be reopened by IT staff)* | **Terminal status** *(optionally unlockable in custom mode)* | *No status change allowed* |

#### 3.3.2 Mandatory Fields & Conditions for Status Changes

Depending on the target status, the [`TicketStateMachine`](../../app/Services/TicketStateMachine.php) enforces mandatory fields (in *Custom* mode, administrators can optionally relax these under `/admin/settings?tab=transitions`):

| Target Status / Transition | Default Condition / Mandatory Field | Rationale |
| :--- | :--- | :--- |
| &rarr; **Resolved (`resolved`)** or **Closed (`closed`)** | **Resolution Summary (`resolution_summary`) is required** *(exception: the `resolved` &rarr; `closed` transition, as the resolution summary is already recorded)*. | Traceable documentation of how the issue was fixed for the requester, Knowledge Base, and auditors. |
| &rarr; **Pending Customer (`pending_customer`)** or **Pending Vendor (`pending_vendor`)** | **Comment / Follow-Up Question (`comment`) is required** | Documents what input or response is being awaited, since the net SLA clock pauses in this status. |
| **Resolved (`resolved`) / Closed (`closed`)** &rarr; **Open Status (Reopen)** | **Comment (`comment`) is required** | Documents why the provided resolution did not fix the problem. In addition, `resolved_at` and `closed_at` are automatically cleared. |

> [!IMPORTANT]
> **Mandatory Field When Resolving Tickets:**  
> Changing a ticket's status to **Resolved** requires filling in the **Resolution Summary** field by default. When you choose *Resolved* in the sticky footer, the input field opens automatically inside the action drawer.

#### 3.3.3 Automatic Status Transitions Triggered by Side Actions

Beyond the explicit status dropdown, the following actions trigger an automatic status change:
1. **Assign Ticket (`assignTicket`):** When a ticket in **New (`new`)** status is assigned to an agent, its status automatically transitions from `new` &rarr; **`assigned` (`Assigned`)**.
2. **Send Email from Ticket (`sendEmail`):** On the *"Email"* tab, you can select a target status under *"Status after sending"*. If transitioning to `pending_customer` is allowed from the current status, *"Change status to: Pending Customer (pause SLA)"* is automatically preselected for emails to the requester; if that transition is not allowed in strict ITIL mode (for example, from *New*), *"Keep status unchanged"* remains selected by default.
3. **Customer Reply via Web or Email Ingest:** When the primary requester or an active co-requester replies to a ticket in **Pending Customer (`pending_customer`)** or **Resolved (`resolved`)** status, the ticket automatically switches back to **`in_progress` (`In Progress`)** and the paused SLA clock resumes. In **Pending Vendor (`pending_vendor`)** status, only actively contacted outbound thread recipients resume the ticket; unsolicited unknown third parties on non-confidential Service Centers are recorded strictly as internal notes without status changes or requester notifications.
4. **Approval Decision (`decideApproval`):**
   * **Approved (`approved`):** A ticket in `new`, `assigned`, or `pending_customer` automatically switches to **`in_progress`**.
   * **Rejected (`rejected`):** The ticket is automatically set to **`closed` (`Closed`)** along with the rejection rationale.

#### 3.3.4 Complete Ticket Permissions Matrix by Role (RBAC)

The following overview shows all granular ticket permissions by system role (for a complete master reference of all **133 system permissions** across all 22 modules, see [`docs/en/PERMISSIONS.md`](PERMISSIONS.md)):

| Ticket Feature / Action | Technical Permission (`Permission`) | `requester`<br>(Requester) | `approver`<br>(Approver) | `agent`<br>(Agent) | `teamlead`<br>(Teamlead) | `revisor`<br>(Auditor) | `admin`<br>(Admin) |
| :--- | :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| **Create tickets** (Incident / Service Request) | `ticket.create` | ✅ | ✅ | ✅ | ✅ | ❌ | ✅ |
| **View own tickets** | `ticket.view.own` | ✅ | ✅ | ✅ | ✅ | ❌ | ✅ |
| **View all tickets (system-wide / Service Center)** | `ticket.view.all` | ❌ | ✅ *(read-only)* | ✅ | ✅ | ✅ *(Read-Only)* | ✅ |
| **Work tickets & change status** | `ticket.work` | ⚠️ *(own reply / confirmation / reopen only)* | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Send public comments & attachments** | *(Creator or `ticket.work`)* | ✅ *(own)* | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Read & write internal notes** | `ticket.internal_note` | ❌ | ❌ | ✅ | ✅ | ✅ *(read-only)* | ✅ |
| **Send / reply to emails from a ticket** | `ticket.email.send` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Assign ticket to self ("Assign to Me")** | `ticket.work` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Assign ticket to any agent** | `ticket.assign` | ❌ | ❌ | ❌ *(self-assignment only)* | ✅ | ❌ | ✅ |
| **Transfer ticket to another Service Center** | `ticket.transfer_center` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Reclassify ticket between Service Request and Incident** | `ticket.reclassify` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Manually override priority / SLA** | `sla.override` | ❌ | ❌ | ❌ | ✅ | ❌ | ✅ |
| **Declare / manage Major Incidents** | `major_incident.declare` / `.manage` | ❌ | ❌ | ✅ *(contribute)* | ✅ | ❌ | ✅ |
| **Use Canned Responses & 1-Click Macros** | `canned_response.use` / `macro.use` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Invite collaborators to tickets** | `ticket.collaborate` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Request / cancel ad-hoc ticket approvals** | `ticket.approval.request` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Decide approvals (Approvals / CAB)** | `approval.decide` | ❌ | ✅ | ❌ | ✅ | ❌ | ✅ |
| **Configure status transition rules** | `system.settings` | ❌ | ❌ | ❌ | ❌ | ❌ | ✅ |

### 3.4 Ergonomic Quick-Action Footer & Collapsible Sidebar
To avoid excessive scrolling on long ticket histories:
* **Clean Ticket Header:** Focuses on the ticket number, current status badge, and subject. All classification details (type, priority, Service Center, category, version) are neatly grouped in the right sidebar.
* **Single-Row Sticky Action Bar:** Remains anchored at the bottom of the screen as you scroll. On the left, you have direct access to **status changes** including the *"Details"* drawer (which also opens automatically when mandatory fields such as a resolution summary or pause reason are required); on the right, you find the 1-click **"Assign to Me"** button alongside compact drawer toggles for **Assign**, **Collaborate**, **Approval**, **Reclassify**, **Switch Center**, and **Macro** (closable anytime with `Esc`).
* **Sticky Collapsible Sidebar:** On desktop screens, the right sidebar follows along as you scroll and scrolls independently when several cards are expanded so it never overlaps the footer. Cards (*SLA Deadlines*, *Subtasks*, *Collaborators & Input*, *Classification*, *Escalation & Links*, *Attachments*) start collapsed by default:
  * **SLA Deadlines:** Displays the current ticket status badge (including *Pending Customer / Vendor*) plus a compact SLA badge (such as consumed %, *Paused*, *Breached*, or *SLA-Exempt*) right in the header; the SLA profile and full timing breakdown appear when expanded.
  * **Collaborators & Input:** Lists all invited people, groups, organizational positions, and Service Centers with their collaboration status (*Open*, *Completed*, *Removed*) and inline complete/remove actions. Requesters only see a neutral status indicator without internal instructions.
  * **Requesters & Co-Requesters:** Displays the primary requester, the optional *"Created by … on behalf of …"* reference, and all active co-requesters (up to 20 active accounts). Authorized staff (`ticket.work`) can add or remove co-requesters (requiring explicit confirmation in confidential Service Centers) and **change the primary requester**, optionally keeping the previous primary requester as a co-requester. In the ticket email composer, active co-requesters are automatically prefilled into `CC` when addressing the *Requester* and automatically cleared when switching to *External Third Party* to prevent accidental data leaks. When transferring a ticket with co-requesters to a confidential or restricted Service Center, you explicitly choose whether to remove them (default) or keep them. To enforce the four-eyes principle and prevent internal data leakage, neither the primary requester, the original creator, nor any active co-requester can approve the same ticket or be added as an internal collaborator (and vice versa).
  * **Escalation & Links:** Consolidates *Major Outages & Maintenance*, *Problem Management (RCA)*, *Major Incident*, and *Change Management (RfC)* into a single collapsible card (automatically expanded whenever an active link exists). When a record is still classified as a **Service Request**, the card guides you seamlessly through single-step combined actions to reclassify it as an Incident while declaring a Major Incident or linking/creating a Problem; it also lists linked Change Requests (`CHG#`) and lets you initiate a new Change directly from the ticket.

### 3.4.2 Reclassifying Tickets (Service Request ↔ Incident) & Number Aliases
If an acute outage was submitted as a Service Request (`SRQ#`)—or a regular request was reported as an Incident (`INC#`)—staff with the `ticket.reclassify` permission can reclassify the ticket directly in place without losing history, attachments, emails, co-requesters, or CMDB links:
* **How to trigger:** Open **"Reclassify"** in the sticky footer bar or use the button inside the **"Classification"** sidebar card (AI triage type suggestions automatically delegate to the same protected workflow).
* **Type-Conformant Renumbering & Persistent Alias:** The ticket receives a new type-conformant number (for example `INC#...`), while the previous number is permanently retained as a **number alias**. The ticket header displays the previous number (*"Previously: SRQ#…"*), and global search, ticket search, direct reference links (`/tickets/ref/{number}`), and inbound email replies referencing the old subject number continue resolving to the ticket seamlessly.
* **Original Request Fields & SLA Continuity:** When converting from Service Request to Incident, previously submitted catalog fields remain visible read-only under *"Original Request Details"*; previously SLA-exempt requests automatically receive Incident SLA targets based on Impact × Urgency. Simultaneous manual priority overrides continue to require `sla.override` and an active Service Center Team Lead mandate.
* **Safety Guardrails:** Closed tickets, pending or decided approval/catalog workflows, IRM processes, Master/Child links, and (when converting Incident → Service Request) active Major Incident, Problem, or Vulnerability links deterministically block reclassification with a clear explanation.
* **Notifications:** Primary and active co-requesters can be informed via an optional public timeline entry and an automatic email notification stating both the previous and new ticket number.

### 3.4.1 Inviting Collaborators & Requesting Ad-hoc Approvals
While working on incidents and service requests, you can involve additional specialists or obtain runtime approvals without transferring ownership out of your Service Center:
* **Collaborations:** Use **"Collaborate"** in the footer bar or **"Invite Collaborator"** in the sidebar to invite active users (including non-staff domain experts, excluding the original requester), permission groups, LDAP groups, organizational positions, or another Service Center with an internal request note. Active collaborators receive full read access including internal notes and attachments, may post **internal** notes and attachments, and can mark their input completed. Removing a collaboration immediately revokes temporary access. Open collaborations do not block ticket closure.
* **Ad-hoc Approvals with Multi-Eye Quorum:** Use **"Approval"** in the footer bar to request one or more approvals from a person (with optional explicit and automatic profile deputies), the requester's automatically resolved **organizational supervisor**, the **responsible Service Center's Team Lead**, an organizational position, a permission group, or an LDAP group. For groups, positions, and Service Center team leads, you can configure a multi-eye quorum (`1–10` approving votes); any rejection acts as an immediate veto. Under the four-eyes principle, neither the requester nor the requesting agent may vote. While any approval is pending, resolving or closing the ticket is blocked; open ad-hoc requests can be cancelled with a mandatory justification.
* **Confidential Service Centers:** For tickets belonging to a confidential Service Center, inviting external collaborators or approvers requires explicit disclosure confirmation, which is recorded in the audit trail.
* **Quick Filters & Dashboard:** The dashboard (`/`) and the **"Collaborations"** and **"Pending Approvals"** view tabs in the ticket list (`/tickets`) give collaborators and approvers 1-click access to open tasks, complemented by a personal focus banner at the top of the ticket and email notifications with direct links.

### 3.5 Net SLA Deadlines & Automatic Pausing
* The system calculates deadlines strictly according to the business hours configured in the SLA profile (e.g., Mon–Fri 08:00–17:00).
* **Automatic Pausing:** Setting the status to `pending_customer` or `pending_vendor` **stops** the SLA clock. The deadline is automatically extended by the duration of the pause.
* **Resumption:** As soon as the customer replies or you switch the status back to `in_progress`, the SLA timer resumes running.
* **SLA-Exempt Records:** If a ticket was created from a template with deadlines disabled, the record is treated as **SLA-exempt** (`is_sla_exempt`). The Deadlines card in the sidebar neutrally displays *"No deadline agreed"*, and the ticket list shows a neutral dash `–` in the deadline column. No escalations or SLA warning alerts are triggered.
* **Optional SLA Reactivation & Priority Override:** Team leads holding the `sla.override` permission can override priority and deadlines with justification in Service Centers where they hold an active Team Lead mandate, and can check *"Enable deadlines & SLA for this ticket"* on SLA-exempt records to assign a regular SLA profile. By default, however, an SLA-exempt ticket remains exempt even when its priority changes.
* **Targeted SLA Escalation to Service Center Team Leads:** When an SLA breach approaches or occurs, ServiceAnker automatically alerts the active team leads of the ticket's responsible Service Center (respecting individual notification preferences).

### 3.6 Public Comments vs. Internal Notes
When adding a comment, you choose its visibility mode:
* **Public Comment:** Visible to the requester in the portal and sent to the requester via email.
* **Internal Note (Yellow highlight):** **Visible to support staff only!** Use internal notes for technical coordination with colleagues, vendor reference numbers, or documenting internal troubleshooting steps.

### 3.7 History Ergonomics: Collapsible Entries & Focus on the Latest Message
For maximum readability in long conversation threads, the ticket history works as an intelligent accordion:
* **Default View:** When opening a ticket, older history entries are collapsed by default. Only the **most recent entry** is expanded automatically so you can immediately see the latest update.
* **Compact Text Preview (Snippet):** Collapsed cards display a subtly truncated text preview right in the header alongside the sender, role, badge (*Public*, *Internal*, or *Email*), and timestamp.
* **Individual Expand & Collapse:** Clicking the header of any entry toggles it open or closed.
* **Global "Expand All" / "Collapse All" Toggle:** Whenever there is more than one entry, a button in the history header lets you open or minimize the entire thread in one click.
* **Action Isolation:** Clicking quick actions such as *Reply* or *Forward* directly triggers the corresponding email action without unintentionally toggling the card's collapsed state.

### 3.8 Sending, Replying to & Forwarding Emails Directly from a Ticket
Via the **"Email"** tab or the quick actions in the ticket history (`/tickets/{id}`):
* **Compose General Email:** Send emails to the requester or external vendors using the authorized sender address of the responsible Service Center.
* **Reply to Incoming Emails (Reply):**
  * Click **"Reply"** on an incoming email in the history or in the initial ticket request box.
  * The system automatically switches to the email form, selects the appropriate recipient (requester or external third party), prepends `Re:` to the subject (while preserving the ticket tag such as `[INC#2026-10-27-0001]`), and neatly quotes the original email text with sender and date lines.
  * The cursor is immediately positioned at the top of the message body, and RFC 5322 threading headers (`In-Reply-To`, `References`) seamlessly link your reply inside the recipient's email client.
* **Forward Incoming Emails (Forward):**
  * Click **"Forward"** to pass an email along to colleagues or external partners (e.g., 2nd-level support or vendor engineers).
  * The system switches the recipient mode to *External Recipient*, clears the address field for the target email, sets the subject prefix `Fwd:`, and inserts the full forwarding header.
* **Context Banner & Reset:** A notice banner above the form displays the active reply or forward context. Click *"Reset"* at any time to return the form to its default mode.
* **Sender Attribution in the History:** Replies from the requester appear under their name with the `Requester` badge. If the incoming email address differs from the requester (e.g., a reply from an external third party or vendor), the history entry is automatically tagged with the email sender's name (or email address) and the `External` badge. Outgoing replies and forwards are explicitly logged in the history as `[Email reply to ...]` or `[Email forwarded to ...]`.

### 3.9 Agent Collision Detection
If two agents open the same ticket in their browsers simultaneously, a warning banner appears:
> *"Warning: Colleague Alex Taylor is currently viewing/editing this ticket as well."*
This prevents agents from accidentally duplicating work on the same incident or overwriting each other's changes.

### 3.10 Checking Off & Managing Subtasks
Complex tickets may include structured subtasks:
* Check off completed steps using the checkboxes.
* The ticket cannot be marked as resolved until all mandatory subtasks have been completed.

### 3.11 Linking Master/Child Tickets & Workarounds
During widespread outages (for example, a corporate network outage generating 50 similar user tickets):
1. Designate the primary ticket as the **Master Ticket**.
2. Link the remaining tickets as **Child Tickets**.
3. **Resolution Inheritance:** When the Master Ticket is resolved, all linked Child Tickets are automatically closed with the same resolution summary.
4. **Workarounds:** If a temporary workaround exists, it can be applied to all linked incidents with a single click.

### 3.12 Transferring Tickets Between Service Centers
If a ticket was submitted to the wrong Service Center (e.g., IT instead of Facility Management):
* Use the **"Transfer to Another Service Center"** function.
* Select the target Service Center and enter a transfer reason. The ticket is reassigned and logged in the Audit Log.

### 3.13 Authoring Knowledge Articles & Known Errors
Once you have documented a reusable solution:
* Click **"Convert to Knowledge Article"** inside the resolved ticket.
* The system transfers the title and resolution summary into a draft under `/kb` (`KnowledgeBaseController`).

### 3.14 AI Assistance Features in Daily Agent Work (Human-in-the-Loop)
ServiceAnker provides agents with specialized AI assistants. In accordance with binding AI governance guidelines, the **Human-in-the-Loop principle** always applies: AI **never** executes autonomous actions, status changes, or email dispatches — it acts strictly as an intelligent assistant preparing drafts and suggestions.

> [!NOTE]
> **Area Governance:**  
> If an administrator has disabled the *"Enable AI Assistance"* option for a Service Center (for example, in sensitive departments like HR or Legal), all AI features are automatically hidden on tickets belonging to that Service Center.

* **3.14.1 Intelligent 3-Bullet Ticket Summary (`ticket_summary`):**
  * Above the ticket history you will find the **"AI Summary"** card.
  * Clicking **"Summarize"** generates a concise 3-bullet executive overview (1. Core problem/request, 2. Current status/actions taken, 3. Next pending step).
  * The summary is cached on the ticket. If new messages or comments arrive after generation, an *"Outdated"* badge signals that you can refresh the summary with one click.

* **3.14.2 Writing Assistant & Reply Suggestions (`ticket_reply`):**
  * On the **"Email"** tab, the **"AI Writing Assistant"** bar provides intent presets:
    * *Explain Solution* (explains the fix clearly for the requester)
    * *Ask Follow-Up Question* (drafts targeted, polite questions for missing details)
    * *Provide Status Update* (communicates ongoing analysis factually)
  * Clicking a preset inserts the draft directly into the message box. You can freely edit or refine the text before sending.
  * When sent, the audit trail records that the reply was composed with AI assistance (`ai_assisted: true`).

* **3.14.3 Triage & Classification Recommendations (`ticket_triage`):**
  * In the right sidebar under **"Classification"**, click **"Load AI Suggestion"** to request an analysis of the ticket.
  * The AI analyzes the title, initial description, and Service Center and recommends:
    * Record type (Incident vs. Service Request)
    * Priority (P1 to P4)
    * Business category
    * Transparent rationale
  * Clicking **"1-Click Apply"** applies the suggested values directly and records the change tamper-proof in the Audit Log.

* **3.14.4 Drafting Knowledge Articles from Resolved Tickets (`kb_draft`):**
  * On tickets in *Resolved* or *Closed* status, the resolution drawer offers the action **"Draft Knowledge Article (AI)"**.
  * The system extracts the problem description and resolution summary, automatically strips personally identifiable information (PII masking for names, email addresses, phone numbers, and IPs), and creates a structured draft in Knowledge Base format (Problem, Root Cause, Step-by-Step Resolution).
  * The draft opens in a preview dialog and can be saved with one click as an unpublished draft (`is_public = 0`) in the Knowledge Base for review prior to publication.

---

## 4. For Approvers & Managers (Approver / CAB)

> [!TIP]
> **Standalone Guide:** A concise guide specifically for approvers, budget owners, and CAB members is available in [`docs/en/user_manual/03_approver_guide.md`](user_manual/03_approver_guide.md).

### 4.1 Approving Service Requests
As a cost center owner or supervisor, you receive approval requests:
* **Email Notification:** You receive an email with details about the requester, the requested service, and the associated costs.
* **Decision in the Portal:**
  1. Open the ticket at `/tickets/{id}`.
  2. Review the details in the approval panel.
  3. Click **"Approve"** or **"Reject"**.
  4. When rejecting a request, providing a rejection reason is mandatory.

### 4.2 Change Advisory Board (CAB): Approving Changes
As a member of the Change Advisory Board (CAB):
1. Open the **Change Management** section (`/changes`).
2. Under **"Awaiting CAB Approval"**, you will find pending changes.
3. Review:
   * **Risk & Impact Analysis:** Which systems are affected?
   * **Rollout & Schedule:** Does the change fall within an approved maintenance window?
   * **Rollback Plan:** How quickly can the original state be restored if an error occurs?
4. Cast your vote to approve or reject the change.

### 4.3 Recertification of Permissions (IRM Campaigns)
Supervisors and compliance reviewers must periodically confirm their employees' system permissions or verify target-vs.-actual reconciliations against target system snapshots (`/irm/actual-entitlements`, `TargetSystemImportController`):
1. Open **Identity & Rights → Recertification** (`/irm/certification`, `CertificationController`) and select an active campaign.
2. In the detail view (`/irm/certification/{id}`), permissions are structured by category (including special permissions, position-based standard permissions, and — for target-vs.-actual reconciliations — unauthorized access sprawl, orphaned accounts, and compliant permissions).
3. **Single-Action Decision Making:** Exactly one action can be selected per entry:
   * **"Confirm":** The permission remains justified by business need and stays active.
   * **"Revoke"** or **"Clean Up / Delete":** The permission or orphaned account is flagged for deprovisioning, and a task/ticket is created for the access management team.
   * **"Legitimize":** For unauthorized access sprawl, the permission can be retroactively legitimized as an approved exception by entering a justification and an expiration date.
4. **Bulk Review & Correcting Decisions:** Multiple pending items can be selected via checkboxes and confirmed or revoked in bulk using the action toolbar (with optional comments or mandatory justifications for override reviews, while automatically enforcing the four-eyes self-approval block). As long as a campaign is active, individual decisions can also be reset back to *Pending* via the **"Reset"** button.
5. **In-Review Target Capture, Zero-Target & Two-Phase Combined Campaigns (`Target-Target + Target-Actual`):** During an active Target-Target review (and Phase 1 of a two-phase Combined campaign), you can record missing target entitlements directly via **"Capture Target Entitlement"** for an organizational position or an individual user — either for documentation only (*Document in target blueprint only*) or including a provisioning job (*Document & queue for provisioning*) — and add missing catalog entries directly via **"Add New CI Entitlement"**. To achieve a complete target blueprint, document-only capture (without provisioning) is also permitted for yourself and for positions you actively hold (transparently marked in the audit trail). Active provisioning for yourself or your own position—as well as business owner self-grant requests at `/irm/request`—are disabled by default and permitted only when centrally enabled by IRM administration; in that case a distinct active access manager must be configured on the CI and a manual work order is always created for the access manager (bypassing automated connectors; dual-control ServiceAnker roles remain excluded). If no target entitlements exist yet for a system, you either capture them in Phase 1 or confirm **"Zero-Target"** with a mandatory justification. In a **two-phase Combined campaign**, you explicitly finalize Phase 1 (*Target-Target*) and start Phase 2 (*Target-Actual*) against the selected (or optionally updated) target system snapshot: Phase 1 is archived read-only, previously confirmed compliant rights are adopted automatically, Phase-1 revocations are evaluated by snapshot timestamp, and if zero open deviations remain, the campaign completes immediately.
6. **Audit Evidence (CSV) & Audit-Proof Completion:** Click **"Audit Evidence (CSV)"** (`/irm/certification/{id}/export`) to download a sanitized CSV report across all campaign phases (including flags for items captured in review and items adopted from Phase 1). Once all entries are decided or the campaign is closed, it becomes read-only; if a recertification schedule is configured for the application, the fixed calendar due date advances automatically without date drift (for Combined campaigns only after Phase 2 completes).
7. **Recertification Schedules, Access Control Classification & Planning Cockpit (`/irm/certification?tab=schedules` & `/cmdb/{id}`):** In the **"Recertification Schedules"** tab and directly on every application / CI detail page, you see the live compliance status (*On Track*, *Due Soon*, *Due / Overdue*, *Campaign Active*, *Awaiting Snapshot*, *Blocked*, *No Schedule*) alongside the **"Has Access Control System"** classification (*Unchecked*, *Yes*, *No*). Systems marked *No* are hidden by default and excluded from recertification; the planning cockpit defaults to relevant systems (*Yes & Unchecked*). Authorized business owners and IRM managers maintain fixed intervals (*Quarterly*, *Semi-Annual*, *Annual*), campaign type (*Target-Target*, *Target-Actual*, or *Combined: Target-Target + Target-Actual*), due date, default reviewer, and review deadline, launch due reviews in one click, or export the full schedule as a CSV report. Disabling an active schedule, postponing a due date, or switching access control status from *Yes* to *No* requires a recorded justification for audit compliance.

---

## 5. Enterprise Change Management (ECM)

> [!TIP]
> **Standalone Manual:** A comprehensive manual covering all ITIL specialist disciplines (ECM, MIM, Problem Management, CMDB, SAM & Audit) is available in [`docs/en/user_manual/04_itil_specialist_guide.md`](user_manual/04_itil_specialist_guide.md).

### 5.1 Creating a Request for Change (RFC)
Click **Change Management → Plan Change** (`/tickets/create-change`, `TicketController` / `ChangeController`):
* **Change Type & Category:** Select *Standard* (pre-approved), *Normal* (requires CAB), or *Emergency* (urgent fix), as well as the category (`ChangeCategory`: *Release*, *Update*, *Maintenance*, *Emergency Patch*).
* **Business Justification:** Why is this change necessary?
* **Risk & Criticality:** Low, Medium, High.
* **Planned Schedule:** Start and end date/time.
* **Rollout Plan & Fallback Plan:** Detailed step-by-step instructions for implementation and rollback.
* **Save Draft & Edit Later (`/changes/{id}/edit`):** You can save a change as a draft first, update all fields later, and submit directly from the edit form. On the detail page, a CAB focus banner (when your approval is pending) and an automatic conflict banner (for schedule/asset overlaps) surface priority actions immediately; sent and received emails can be expanded inline, and cancelling a change is protected by a confirmation modal.
* **Unified Table Standard (Pagination, Adaptive Viewport Sizing, Lean Table Footer & Fullscreen Mode):** All growing operational, reporting, and health lists (such as Tickets, Changes, Problems, Major Incidents, Orders & Approvals under `/orders`, CMDB Inventory, CMDB/Contract Health, Baselines/Drifts, Contracts, Licenses, App Procurement & Blueprint Reporting, IRM lists & certifications, Data Templates & Import History, and Vulnerability views & campaigns) provide consistent server-side pagination (`Auto / 25 / 50 / 100`) while preserving all active search and filter criteria; standalone single-table views fit the desktop viewport with a sticky header and automatically adjust the row count to your window height in the default **"Auto"** mode. Compact detail sub-tables, secondary tables, and fixed overview tables (for example inside Ticket, Change, Problem, CI, Contract, License, Vulnerability, PIR, and Position detail views as well as `/status` and `/profile/deputies`) share an identical lean footer bar displaying the item count (updating live to *"X of Y items"* when client-side filters are active) alongside the same **"Fullscreen"** button. Clicking **"Fullscreen"** expands any data table on any screen size (excluding pure card grids like the Knowledge Base and specialized matrices/calendars) into a slightly inset overlay with a sticky header, internal scrolling, compact header bar (title, live item count, collapsible filter bar with active filter count badge), and—for paginated tables—flicker-free paging with automatic fullscreen **"Auto"** row sizing (without overwriting your normal-mode setting); fullscreen persists within your browser tab across filter submits and browser-back navigation until you explicitly click **"Exit fullscreen"** or press `Esc`.

### 5.2 The 8-Phase Lifecycle of a Change
Every change progresses through structured phases ([`App\Enums\ChangePhase`](../../app/Enums/ChangePhase.php)):
1. **Submitted (`submitted`):** Intake, risk analysis, and preparation by the Change Owner.
2. **CAB Review (`cab_review`):** Evaluation and voting within the Change Advisory Board.
3. **Scheduled (`scheduled`):** Approved change with a binding maintenance window on the Change Calendar.
4. **Implementing (`implementing`):** Execution of technical implementation work during the maintenance window.
5. **Post-Implementation Review / PIR (`pir_review`):** Post-implementation evaluation and verification prior to closure.
6. **Completed (`completed`):** Successful closure (including automatic transfer of planned CI attribute updates into the CMDB).
7. **Rejected (`rejected`):** Change request rejected by the CAB.
8. **Cancelled (`cancelled`):** Change cancelled prior to or during implementation, or rolled back.

### 5.3 Change Calendar & Collision Detection
Under `/changes/calendar`:
* Visual calendar overview of all scheduled changes including a highlight for today's date (*Today*) and preserved category/phase filters when switching months.
* **Automatic Collision Detection:** The system warns during planning/editing as well as directly on the Change detail view when two changes overlap on the same CIs or maintenance windows.

### 5.4 Completing the Post-Implementation Review (PIR)
Before closing a change, the Change Owner must document a post-implementation review:
* Was the change successful?
* Were there any unforeseen incidents or unplanned downtime?

---

## 6. Problem Management & Root Cause Analysis (RCA / KEDB)

Problem Management (`App\Controllers\ProblemController`, `/problems`) follows the ITIL v4 standard and supports sustainable Root Cause Analysis (RCA) and permanent elimination of recurring incidents.

### 6.1 Overview & Lifecycle of a Problem
In the Problem Overview (`/problems`), Problem Managers and support teams have access to:
* **KPI Cards:** Quick overview of *Open Problems*, *Under Investigation*, *Workaround Found*, *Known Error (KEDB)*, and *Resolved*.
* **Filter Bar:** Filter by status, priority (P1–P4), Service Center, and full-text search across title, PRB number, and root-cause content.
* **Lifecycle:**
  1. **Draft:** Initial creation of the problem record.
  2. **Under Investigation:** Active root-cause investigation and log analysis.
  3. **Workaround Found:** A temporary workaround is documented and ready for use.
  4. **Known Error:** The underlying root cause has been identified and documented as a Known Error Record (KEDB).
  5. **Resolved:** A permanent fix has been developed and implemented (e.g., via a Change).
  6. **Closed:** Final closure of the problem record after successful verification.

### 6.2 Logging a Problem & Linking Incidents
A new problem can be created in two ways:
1. **Via the Problem Menu:** Click **Problem Management → Create Problem** (`/problems/create`).
2. **Directly from an Incident Ticket:** In the ticket detail view (`/tickets/{id}`), open the **"Escalation & Links"** card in the right sidebar and go to the **"Problem Management (RCA)"** section. Clicking *"Create Problem from Incident"* opens the problem form with the incident pre-linked. Alternatively, you can link the incident directly to an existing **open (unresolved) problem via a searchable dropdown** (prioritizing your ticket's own Service Center at the top, followed by other accessible Service Centers labeled accordingly) — the same dropdown is also available for Service Requests under *"Convert & Link to PRB#"*.
* After creation, additional incidents can be linked or unlinked in one click via an inline search field on the **"Linked Incidents"** tab.
* On the **"Affected CIs"** tab, Configuration Items from the CMDB can be linked directly.

### 6.3 Root Cause Analysis (RCA), Master Data & 5-Whys Methodology
On the **"Root Cause Analysis (RCA)"** tab, specialists can:
* **Edit Master Data & Assignment:** Update title, symptoms/description, priority, and assignee directly via the expandable *"Edit Master Data, Priority & Assignee"* section.
* **Detailed Root Cause Analysis:** Comprehensive technical description of the identified weakness.
* **5-Whys Causal Chain:** Up to five cascading "Why?" questions (*"Why did the incident occur?"* down to *"Why did the safeguard fail to catch it?"*) to trace from the visible symptom to the technical or organizational root cause.

### 6.4 Broadcasting a Workaround & Updating Incidents
When a viable workaround is identified during investigation:
1. Document the workaround in the right-hand **"Workaround"** panel and expand the publish form.
2. Explicitly opt in to notifying linked incidents if desired (unchecked by default, with a clear requester-visibility notice and confirmation modal).
3. When enabled, all linked incidents immediately receive the workaround text in their history with a transparent reference to the PRB number.

### 6.5 Resolving a Problem & Auto-Closing Linked Incidents
Once a permanent fix has been implemented (requires problem-closing permission):
1. Enter the **Permanent Solution** in the resolution panel.
2. Explicitly opt in to **"Automatically close all linked open incidents"** if desired and confirm the safety dialog.
3. In a single atomic database transaction, the system resolves all linked incidents, records the resolution summary, and notifies the affected requesters.

### 6.6 Known Error Database (KEDB) & Creating a Change Request (RFC)
* **Publish & Inspect KEDB Entry:** The **"Publish to KEDB"** action automatically generates a Known Error entry from the problem description, root cause, and workaround; existing KEDB entries can be jumped to via the KEDB badge and expanded inline via *"Show KEDB details"*.
* **Create Change Request (RFC):** Clicking **"Create Change Request"** takes the agent to the Change form (`/tickets/create-change?problem_id={id}`). The problem reference is passed automatically and linked bidirectionally back to the problem once saved.

---

## 7. Major Incident Management (MIM) & Live War Room

The Major Incident Management module supports support and IT crisis teams in handling critical operational disruptions (P1) with severe business impact in a structured manner.

### 7.1 Crisis Cockpit (`/major-incidents`)
Agents and Teamleads access the Crisis Cockpit via **Major Incidents** under Operations & ITIL:
* **KPI Metrics:** Overview of open crises, active Incident Commanders, overdue stakeholder updates, and Mean Time to Resolve (MTTR).
* **Crisis Table:** Listing of all declared major incidents with current status (`Active`, `Monitoring`, `Mitigated`, `Resolved`, `Closed`), ticket reference, business impact, next scheduled broadcast, and quick access to the War Room.
* **Filtering:** Quickly toggle between open (`status=open`) and closed Major Incidents.

### 7.2 Declaring a Major Incident (`/tickets/{id}`)
An authorized agent (`major_incident.declare` with an active Team Lead mandate in the responsible Service Center) can escalate regular incidents directly to a Major Incident from the ticket detail view. If the ticket is still classified as a **Service Request (`SRQ#`)**, the *"Escalation & Links"* card also provides the guided single-step action **"Reclassify as Incident & Declare Major Incident"** (additionally requiring `ticket.reclassify`), atomically combining reclassification and War Room creation:
1. In the ticket detail view, open the **"Escalation & Links"** card in the right sidebar and select **"Declare as Major Incident"** in the *Major Incident* section.
2. Fill out the expandable form:
   - **Business Impact & Severity:** Description of affected locations, customers, or core business processes.
   - **Conference Bridge:** Link to the virtual crisis bridge (MS Teams, Webex, Zoom).
   - **Broadcast Cadence:** Update interval for management and stakeholder communications (e.g., 15, 30, or 60 minutes).
3. Upon submission, the ticket is automatically elevated to priority `P1 (Critical)`, an initial broadcast is published on the Status Page, the Live War Room is initialized, and the incident swarm team is alerted.

### 7.3 The Live War Room (`/major-incidents/{id}/war-room`)
The Live War Room serves as the central collaboration hub for the crisis team during an active incident:
* **Real-Time Situation Ticker:** Chronological, millisecond-accurate log of all actions, decisions, findings, and status changes. The ticker updates automatically in the background (API polling).
* **Incident Swarming & Roles:**
  - **Incident Commander:** Leads the crisis team, makes executive decisions, and moderates the conference bridge.
  - **Tech Lead:** Coordinates technical analysis, tracing, logs, and remediation.
  - **Communications Lead:** Responsible for stakeholder updates, Status Page broadcasts, and user communications.
  - **Scribe:** Documents technical details, test results, and timestamps in the situation log.
* **Triggering Stakeholder Broadcasts:** Directly from the War Room, the communications team can publish timed situation updates, optionally displaying them on the public Status Page and as a portal banner for all end users (for confidential Service Centers, public Status Page synchronization is automatically disabled to protect confidentiality).
* **Status Progression:** Advance the lifecycle from `Active` through `Monitoring` and `Mitigated` to `Resolved`. Formal closure (`Closed`) is enforced exclusively via the Post-Incident Review (PIR).

### 7.4 Post-Incident Review (PIR) & Lessons Learned (`/major-incidents/{id}/pir`)
After successfully restoring service, the Incident Commander formally closes the Major Incident via the PIR workflow (`/major-incidents/{id}/pir`) and documents:
* **Executive Highlights:** All milestones pinned during the War Room are surfaced prominently ahead of the full chronological log.
* **Root Cause Analysis:** Detailed technical identification of the primary trigger plus a 1-click **"Create Follow-Up Problem (RCA)"** action right in the PIR toolbar (`/problems/create?incident_id=...`).
* **Preventive Measures (Action Items):** Planned corrective actions (e.g., monitoring thresholds, redundancy improvements, code fixes) including links to Change Requests (RFC) or Problem records.
* **Automated PIR Report:** Under `/major-incidents/{id}/pir`, a print-optimized ITIL Post-Incident Review report is available with exact timeline, MTTR metrics, responders, and lessons learned.

### 7.5 Canned Responses & 1-Click Action Macros in Ticket Processing
When the **Canned Responses & Action Macros** module is enabled, service desk agents have two ergonomic productivity tools directly inside the ticket detail view (`TicketController`, `MacroApiController`):
* **Inserting Canned Responses in the Comment & Email Editor:**
  * Use the **"+ Insert canned response..."** dropdown above the comment or email text field, or type a forward slash `/` directly in the text area (e.g., `/pwdreset`, `/asklogs`) to pick a matching response template.
  * All embedded placeholders (`{{requester.name}}`, `{{ticket.number}}`, `{{agent.name}}`, etc.) are automatically resolved with real ticket and agent data upon insertion and can be freely edited before sending.
* **1-Click Action Macros in the Sticky Action Bar:**
  * In the sticky footer at the bottom of the screen, agents can select a preconfigured action bundle in the **Macro** area and click **"Run Macro"** (`/tickets/{id}/apply-macro` or `/api/tickets/{id}/apply-macro`).
  * The macro executes all configured steps (for example, claim ticket + set status to *Pending Customer* + send follow-up comment/email) as a single atomic operation.

---

## 8. CMDB & Asset Management in Daily Operations

### 8.1 Searching, Creating Assets & Understanding the Detail View
Under **CMDB** (`/cmdb`):
* Search the entire IT infrastructure by name, serial number, IP address, CI number, or asset tag.
* **Creating a New CI with Automatic Numbering:** Choose the **CI Type** first in the creation modal — ServiceAnker immediately shows a live preview of the next automatic CI number (and optional asset tag) defined by the type template. Leave the field empty for automatic assignment on save, or enter a custom number if manual override is permitted by the template.
* **Generating a Missing Asset Tag on Edit:** Existing numbers remain unchanged when editing a CI or changing its type. If an existing CI does not yet have an asset tag and its type template defines a scheme, you can enable *"Assign asset tag automatically on save"* to generate one without consuming a sequence number if you cancel.
* The detail view displays hardware specifications, status, location, assigned users, and maintenance contracts.

### 8.2 Linking Assets to Tickets
* When creating or editing a ticket, select affected CIs in the **Asset / CI** field.
* Technicians immediately see the full history of past incidents involving that device.

### 8.3 Visualizing Relationships & Impact Analysis
* On the CI topology page (`/cmdb/{id}/topology`), the concentric hop-based graph visualizes all upstream and downstream dependencies with true status/drift coloring and a highlighted root CI:
  * Which server hosts which database?
  * Which application depends on this network switch?
* The right inspector shows the complete cascade impact scope (*Blast Radius*) broken down by **Impacted Business Services**, **Impacted Applications & Databases**, and **Impacted Infrastructure**.
* In the **Drift Cockpit** (`/cmdb/drifts`), deviations can be filtered by status (*Open*, *Resolved*, *All*) and CI, annotated with optional notes, and resolved via *Acknowledge*, *Accept as Target*, or *Revert*.

### 8.4 Mobile Inventory Scan via QR Code
1. Scan the QR code on the device label using your smartphone or tablet.
2. You are taken directly to the mobile asset page (`/cmdb/scan/{assetTag}`).
3. On site, you can update the location, switch the status to *"Maintenance"*, or open an incident ticket immediately.

---

## 9. For Auditors & Compliance Reviewers (Auditor / Revisor)

### 9.1 Read-Only & Self-Service Behavior of the System
Users assigned the `revisor` role are governed by strict controls:
* You have system-wide read-only access to all tickets, changes, assets, contracts, licenses, IRM structures, and Audit Logs.
* As employees, auditors can still report their own incidents and Service Requests (`ticket.create`), track their own requests (`ticket.view.own`), request permissions (`irm.catalog.request`), and — if they are line managers — grant approvals for their direct reports (`approval.decide`, `irm.requests.approve_supervisor`).
* Operational agent actions (such as changing status on other users' tickets, assignments, change implementations, or master data modifications) are hidden in the UI and blocked at the HTTP layer by [`RevisorReadOnlyMiddleware`](../../app/Middleware/RevisorReadOnlyMiddleware.php) with `HTTP 403 Forbidden`.

### 9.2 Searching & Filtering the Tamper-Proof Audit Log
Under **Auditor Review Cockpit** (`/revisor`) and **Audit Log** (`/audit`, `AuditLogController`):
* Live compliance KPIs (total & filtered count, last 24 hours activity, active actors in the last 30 days, oldest record) and full pagination.
* Filterable by:
  * **Full-Text Search:** Search across actors, entities, actions, and old/new payloads.
  * **User (Actor):** Who performed the action?
  * **Action:** e.g., `status_changed`, `assigned`, `approval_granted`, `permission_changed`.
  * **Entity & Object ID:** e.g., Ticket `#42`, CI `#9` — with clickable drilldown links straight into the audited object.
  * **Time Range:** From / To date.
* **Detail Comparison & Ticket Audit Trail:** Pretty-printed JSON diffs of before (`old_values`) and after (`new_values`) values; passwords and cryptographic keys are automatically redacted (`[CHANGED]`). Ticket detail pages (`/tickets/{id}`) also display the object-scoped audit trail directly for auditors.

### 9.3 Exporting Audit Reports
Filtered audit evidence can be exported directly from `/revisor` (`/revisor/export`) or `/audit` (`/audit/export`) — independently of the Reporting module — as formula-safe CSV (honoring `audit.view_ip`) or printed to PDF. IRM recertification campaigns likewise provide a direct CSV evidence export (`/irm/certification/{id}/export`).

---

## 10. Data Management (Import & Export)

### 10.1 Exporting Data (CSV & JSON)
Under **Data Management → Export** (`/data/export`):
* Export tickets, CMDB assets, or IRM roles.
* All exports are protected against CSV Formula Injection by neutralizing leading control characters.

### 10.2 Guided Import Wizard
Under **Data Management → Import** (`/data/import`):
1. **Upload File:** Choose a CSV or JSON file.
2. **Preview & Field Mapping:** Map columns from the source file to target fields in ServiceAnker.
3. **Validation:** The system validates data types and highlights any errors beforehand.
4. **Execution:** The import runs; any invalid rows can be downloaded in a separate error file.

---

## 10.3 IT Contract Management & Software License Compliance (SAM)

The Contract Management and Software License Compliance module extends ServiceAnker with commercial and audit-proof governance capabilities:

### 10.3.1 Contract Management, Contract Documents & Contract Health (`ContractController`, `/contracts`)
* **Contract List, Optional Costs & Traffic-Light Monitor:** Under `/contracts`, you view all maintenance, leasing, SaaS, framework, and support contracts with status, cancellation deadline, traffic-light indicator (red/yellow/green), and counts for linked CIs, licenses, and attached documents. Use the *Costs* filter to switch between cost-bearing and cost-free contracts; if no contract in the current view includes costs, the cost column hides automatically.
* **Creating a Contract (`/contracts/create`):** Record contracts with contract number, vendor/partner, optional cost center, contract term, and cancellation notice period (`cancellation_period_days`, default: 90 days). Toggle *"This contract includes costs"* off for cost-free or framework agreements to hide amount and billing interval fields.
* **Categorized Contract Documents (`/contracts/{id}`):** Upload categorized documents (Main Contract, Addendum, SLA, DPA/GDPR, TOMs/Security, Termination Confirmation, Offer/Price List, Other; up to 20 MB) directly on the contract and download them securely. When transitioning an approved Application Procurement request, relevant documents (DPA, Offer, TOMs) are carried over automatically.
* **Contract Health & Policies (`/contracts/health`):** Evaluates contracts against configurable governance rules (such as expired end date while active, critical/missed cancellation deadlines, inactive contract owners, missing main contract or SaaS DPA, linked decommissioned CIs, missing cost amount on cost-bearing contracts, stale contracts, or non-compliant license pools). Open findings appear in the `/contracts/health` cockpit, as navigation/toolbar badges, and directly on `/contracts/{id}`.
* **Asset & License Linking:** In the contract detail view (`/contracts/{id}`), Configuration Items (CIs) from the CMDB can be linked directly to the contract.
* **Automated Deadline Monitor:** A daily background service automatically alerts stakeholders via email 90, 60, and 30 days prior to the cancellation cut-off date to prevent unintended renewals.

### 10.3.2 Software License Compliance (SAM) (`LicenseController`, `/licenses`)
* **Compliance Cockpit:** Under `/licenses`, the dashboard visualizes key metrics such as total tracked licenses, assigned seats, and overall compliance rate, highlighting under-licensing (`assigned > total_quantity`) in red.
* **Creating a License Pool:** Under `/licenses/create`, define license pools with software name, vendor, license model (`named_user`, `device`, `per_core`, `site_enterprise`), and seat count.
* **Assignments:** In the detail view (`/licenses/{id}`), flexibly assign licenses to named users or endpoint devices (CIs).

### 10.3.3 Audit-Proof DIN 66399 Decommissioning Certificate (`CmdbController`, `/cmdb/{id}`)

> **Note on Locations, Personal Device Assignments & Streamlined Detail View:**  
> Via the dedicated **Locations & Rooms** entry (`/locations`, `LocationController`), sites, buildings, floors, and rooms are maintained centrally — complete with **Site and Building pre-filters** (to quickly scope large trees), unified pagination (`Auto / 25 / 50 / 100`), and **Table Fullscreen Focus Mode** — and can be linked to both CIs and users (including hierarchical filtering in the CMDB inventory). Workplace devices can be personally assigned, reassigned, or returned directly on a CI, with the chronological **Handover History** visible directly in the CI detail view (`/cmdb/{id}`) for authorized staff. To keep the detail page uncluttered, all linked sections on `/cmdb/{id}` start collapsed with summary count/status badges (plus an *Expand all / Collapse all* toggle) and initially load the **10 most recent records** for growing tables such as linked tickets, changes, vulnerabilities, and handover history with an option to show all entries.
* **Asset Decommissioning:** On a CI's CMDB detail page (`/cmdb/{id}`), authorized staff have access to the **"DIN 66399 Decommissioning"** action.
* **Certificate Recording:** By specifying the certified disposal vendor, destruction certificate number, and security level (e.g., `H-5` for hard drives/electronics), the asset is permanently transitioned to `decommissioned` and documented in the Audit Trail.

---

### 10.4 Service Configuration Management (SACM, `SacmController`)

The SACM module extends the asset inventory with comprehensive configuration governance and verification:

* **Configuration Baselines (`/cmdb/baselines`):** Audit-proof freezing of approved target configurations for IT services or system landscapes. Supports versioning (`Draft` &rarr; `Active` &rarr; `Superseded`) and snapshot persistence of all attributes and relationships.
* **Side-by-Side Diff Engine (`/cmdb/baselines/{id}/diff`):** Direct comparison of a baseline against the current live actual state or earlier baselines with visual highlighting of attribute deviations.
* **Drift Cockpit (`/cmdb/drifts`):** Automated detection of unauthorized deviations (*Configuration Drift*) between actual state (e.g., from discovery scans) and approved target state. Provides 1-click actions to accept changes into the baseline or revert them on the CI.
* **Interactive Topology & Blast-Radius Graph (`/cmdb/{id}/topology`):** Native SVG visualization of system and service dependencies with zoom/pan and automated cascade analysis to identify endangered upstream business services and SLAs during outages or maintenance.
* **Configuration Health & Policies (`/cmdb/health`):** Central overview of automated CMDB data-quality policy checks (including missing or inactive owners/vacant positions, missing core or custom fields, orphaned CIs, missing maintenance contracts, stale records, missing baselines, open drifts, unclassified access control, and exposed/high-criticality systems) with a filter bar (severity, rule, device type), real-time evaluation on updates, and — with appropriate permissions — direct rule management (create, edit, enable/disable, delete custom rules) plus manual audit triggers. Decommissioned CIs are automatically excluded.

---

### 10.5 Application Procurement & Software Onboarding (`AppProcurementController`, `/app-procurement`)

The **Application Procurement & Software Onboarding** module (`SystemModule::APP_PROCUREMENT`) (accessible under **Procurement** in the sidebar) supports structured onboarding of applications, cloud/SaaS services, and AI systems (`APP#YYYY-MM-DD-XXXX`):

* **Need Request, Blueprint Selection & Draft Resumption (`/app-procurement/create`, `/app-procurement/{id}/edit`):**
  * **Blueprint Selection & Compact Banner:** If multiple procurement blueprints exist, a dedicated selection screen with visual cards guides the user to the right process. Inside the wizard, a streamlined banner combines icon, blueprint name, and status pill on a single line.
  * **Master Data, Service Center Restriction & Inventory CI Type:** Step 1 captures master data as well as the **Inventory CI Type** (`CiType`: e.g., Software, Cloud Service, Server, Database) and the optional AI document analysis card (collapsed by default). Selecting the lead Service Center in Step 2 is strictly limited to the Service Centers permitted for that blueprint: if exactly one Service Center is configured, it is fixed as read-only; if multiple are allowed, a filtered dropdown is presented.
  * **Responsibilities with IRM Priority:** When assigning business ownership, functional administration, and technical administration, organizational positions from the IRM module (`OrgPosition`) take precedence over generic system roles (`Role`).
  * **Draft Mode & Complete Resumption:** Requests can be saved as a draft (`status = draft`, `formnovalidate` button) at any step without being blocked by required fields on later steps. Via the dossier view (**"Edit Draft"**, `/app-procurement/{id}/edit`) or the table overview, drafts can be resumed completely with all entries and intake questionnaire responses preserved verbatim.
  * While typing the application name, the system performs a live check against the **Inventory** and active procurement requests (`/api/app-procurement/duplicate-check`) to flag whether identical or similar software is already in use.
* **Restarting from a Rejected Request with Full Data Carryover (`POST /app-procurement/{id}/restart`):**
  * If a procurement process is rejected at a review gate (`status = rejected`), the record enters its terminal state.
  * Applicants as well as administrators and procurement managers (`procurement.manage`) can click **"Start New Draft from Request"** to immediately create a fresh draft (`draft`).
  * **Complete Data Carryover:** All master data, responsibilities, user quantities, costs, individual intake questionnaire answers (`intakeData`), and all general file attachments (without gate binding) are copied atomically.
  * **Transparent Rejection Context:** Inside the new draft, a prominent notice banner highlights the rejecting gate and official rejection rationale so the applicant can make targeted revisions (e.g., hosting region, DPA, security requirements).
  * **Full Lineage:** The rejected record clearly lists all successor records created from it along with their current statuses.
* **Phase 0: Triage & Role Acceptance Before Workflow Start (Configurable via Blueprint):**
  * By default, a submitted request first enters Phase 0 (`stage_0_triage`), which can be freely extended in the Blueprint Designer with custom review questions, SLAs, or conditions, or tailored for fast-track workflows:
    1. *Service Center Triage & Process Release (`gate_triage_sc`):* The lead Service Center verifies completeness and strategic fit. Rejection terminates the process.
    2. *Business Owner Acceptance (`gate_acceptance_business_owner`):* Assigned to the IRM position, role, or individual chosen on the request.
    3. *Functional Administration Acceptance (`gate_acceptance_functional_admin`):* Assigned to the chosen position, role, or individual for functional administration.
    4. *Technical Administration Acceptance (`gate_acceptance_technical_owner`):* Assigned to the chosen IT operations position, role, or individual.
    Only after successful triage and role acceptance does the DAG engine unlock the downstream departmental review gates of the chosen blueprint. In addition, any subsequent review gates can be dynamically assigned to request roles (`business_owner`, `functional_admin`, `technical_owner`).
* **Dashboard Filter "My Open Reviews" & Priority "My Review Focus" Cockpit (`/app-procurement`, `/app-procurement/{id}`):**
  * On the dashboard, the *"My Open Reviews (X)"* tab with a counter badge filters all procedures where the signed-in reviewer has a pending review (via role, IRM position, direct user assignment, or Service Center).
  * Inside the dossier view, the **"My Review Focus" Cockpit** prominently surfaces all pending review tasks for the signed-in user right at the top (above the dossier header card) with direct jump links to each gate.
* **Progressive Dossier Layout & Slide-Out Right Procurement Dossier Drawer:**
  * **Compact Header & Immediate Access to Active Review Phases:** The upper header displays concise core master data (request number, status, application name, vendor, and the 4 governance roles); directly below, without lengthy scrolling, begin the **active and open review phases**.
  * **Slide-Out Right Procurement Dossier (Split-Screen Sidebar):** All reference information is consolidated in an expandable right-hand sidebar that slides beside active gates as a true split-screen on desktop viewports (`> 1200px`) and scrolls independently while the gate form on the left remains fully operable:
    1. **"Request" Tab:** Core metadata plus all applicant entries and intake questionnaire responses (`intakeData`).
    2. **"Prior Phases" Tab:** Chronological approval record of all completed phases focusing on documented review findings, operating conditions, test matrices, and LIFO reopening of the most recently closed phase.
    3. **"Documents" Tab:** Consolidated operating conditions from departmental reviews plus the central document pool (download vendor documents and upload new files right inside the sidebar).
  * **Three Ergonomic Entry Points & `localStorage` Persistence:** The procurement dossier can be opened at any time via the **top-right sticky "Show Procurement Dossier" button** (which automatically hides in favor of the drawer's *"Close"* button when open, while *"Add Ad-Hoc Review Gate"* and *"Generate PDF Dossier"* stay above the chevron bar and indent accordingly), via the **quick-access buttons in the dossier header**, or directly via the **"Show Dossier"** (or **"Open Documents"**) button in every active gate header, remembering its state in browser `localStorage`.
  * **Consolidated Communication Section:** Clarification loops (with net SLA pausing) and general procedure communication (comments/statements) are united at the bottom of the page in a cohesive communication section.
* **Bidirectional Email Communication with Vendors & Stakeholders (`#procurement-emails`):**
  * **Direct Dispatch from the Procurement Dossier:** Participating reviewers and agents (`procurement.email.send`) can send emails directly from the dossier via the configured Service Center mailbox to vendors, applicants, or external parties — including quick recipient presets (using optional vendor contact details on the request), CC, optional gate association, and 1-click **Reply** (`Re:`) and **Forward** (`Fwd:`) with quoted thread history and threading headers.
  * **Automatic Ingestion via `APP#YYYY-MM-DD-XXXX` & Attachment Import:** Replies from external partners (e.g., vendors) are automatically matched to the corresponding procurement dossier via the record number in the subject (`[APP#...]`) or email threading headers. Attached files (such as quotes, TOMs, DPAs, or certificates) are safely stored outside the webroot as vendor documents, extracted for AI analysis, and made available for download directly on the email and in the Documents tab.
  * **Optional Vendor SLA Pause & Notifications:** When emailing a vendor, you can optionally pause the processing deadline (net SLA) until a response arrives; upon receiving a reply, the clock automatically resumes (or can be resumed manually at any time) and notifies the original sender or responsible gate reviewers according to their profile preferences.
  * **Transparency & PDF Dossier:** All dossier participants (including applicants and auditors) see the full email correspondence transparently inside the dossier; the generated PDF approval dossier includes a compact summary table of all exchanged emails.
* **Visual Chevron Process Bar & Pipeline Progress (`/app-procurement/{id}`):**
  * The 5-step **Chevron Pipeline** (*1. Draft &rarr; 2. Triage & Roles &rarr; 3. Departmental Review &rarr; 4. Approval &rarr; 5. Go-Live*) gives applicants immediate visibility into overall progress.
  * Once all phases are completed, a completion card appears and unlocks the 1-Click Production Transition (Go-Live) Cockpit.
* **Vendor Documents & Optional AI Prefill (`AiTask::PROCUREMENT_DOC_ANALYSIS`):**
  * Applicants and reviewers can upload categorized vendor documents (**Product Data Sheet**, **Quote**, **TOMs – Technical and Organizational Measures**, **DPA**, **ISO 27001 / BSI C5 Certificates**).
  * Clicking **"AI Analysis from Vendor Documents"** locally extracts the document text and suggests matching field values both for the **initial request** and for **departmental review checklists** (e.g., InfoSec reviewing TOMs for encryption, MFA, and certifications, or DPO reviewing the DPA for server location and subprocessors) — complete with **source citations (quote & location)**, confidence badge, and editable **draft conditions**.
  * In strict compliance with AI governance guidelines, nothing is ever saved or approved automatically; every suggestion is reviewed and explicitly adopted by a human (*Human-in-the-Loop*).
* **Parallel, Conditional & Auto-Approved Departmental Gates (`/app-procurement/{id}`):**
  * Depending on the blueprint, request data (including combined **AND/OR rule groups**), and **review outcomes of upstream gates** (`gate.<gate_key>.<field_key>`, such as a risk rating assigned during triage), responsible review gates (**IT Architecture**, **Information Security / InfoSec**, **Data Protection / DPO**, **Works Council**, **Purchasing**, **Management**) are activated in parallel or across stages — or automatically skipped (`SKIPPED_BY_CONDITION`) when not applicable.
  * **Automatic Gate Approval (`auto_approve_condition`):** If a blueprint defines an auto-approval rule on a gate (for example, automatic purchasing sign-off when annual costs fall below a threshold) and all criteria are satisfied, the system automatically approves the gate with a system note once predecessors complete.
  * **Mandatory Evidence Documents per Gate (`required_document_categories`):** When a review gate requires specific mandatory documents (such as *DPA* for Data Protection or *TOMs* for Information Security), the gate card displays the upload status per category as a live badge (`present` / `missing`). Approving the gate is blocked until all required document categories have been uploaded to the dossier.
  * Each reviewer completes their gate form and records their decision (*Approve*, *Approve with Binding Operating Conditions*, or *Reject*).
* **Quorum & Dual Control / 4-Eyes Principle (`POST /app-procurement/{id}/gates/{gateId}/vote`):**
  * Review gates can require a multi-voter quorum (`required_approvals_count`, e.g., primary and secondary reviewers for critical software). Every vote is recorded individually with rationale, timestamp, and any conditions.
  * **Strict Self-Approval Block with Explicit Requester-Gate Exception:** Applicants cannot self-approve regular departmental or management gates on their own procurement requests (Dual Control / 4-Eyes Principle). However, if a gate is explicitly assigned to the applicant in the blueprint or as an ad-hoc gate (`assignee_type = requester`, e.g., for acceptance confirmations, privacy briefings, or completeness declarations), the applicant is authorized to vote and decide on that specific gate. Both intake forms and gate checklists support native date fields (`date`) alongside text, numeric, and select fields.
  * **Simplified Single-Reviewer Experience:** For standard single-reviewer gates (`required_approvals_count = 1`), only the standard binding gate decision form is shown. The additional quorum voting box appears exclusively for true multi-person quorums (`required_approvals_count > 1`) to avoid user confusion.
* **Strict Authorization Enforcement, Dossier Access for Gate Reviewers & Gate Delegation (`Assign / Delegate`, `procurement.gate.assign`):**
  * **Automatic Dossier & Gate Access Upon Submission:** As soon as a procurement procedure is submitted (no longer in `DRAFT` status), every user assigned to a non-skipped review gate via **system or custom role**, **Service Center**, **organizational IRM position**, **individual user assignment**, or an **active approval deputy (`user_deputies`)** can open the dossier, locate it in the overview (`/app-procurement`) and Global Search, view/upload attachments, export the PDF, post comments, and fully work their assigned gate (decide, vote, request clarifications, maintain test cases, run AI prefill, and delegate) — independent of global `procurement.*` role permissions.
  * A review gate may regularly only be decided by its assigned authority (organizational IRM position, system/custom role, Service Center, named user, or active deputy for individuals and IRM positions); neither administrators nor holders of `procurement.manage` or `procurement.gate.decide` have blanket authority over unassigned gates. For justified exceptional cases, the Dual-Control-protected `approval.override` privilege is available: it enforces a mandatory justification, strictly preserves self-approval locks and confidential Service Center isolation, counts as a single vote in multi-eye quorums, and transparently flags the decision in both the dossier and Audit Log as an override approval.
  * Assigned reviewers can delegate their active gate to another position, role, Service Center, or colleague via **"Assign / Delegate"** when coverage is needed. Process managers with `procurement.gate.assign` (or `procurement.manage`) can reallocate any open gate. Every reassignment is recorded with justification in the dossier comments and tamper-proof in the Audit Log (`procurement.gate.reassigned`).
* **Clarification Loops & Net SLA Stopwatch (`/clarify`, `/clarifications/{clarId}/answer`):**
  * Reviewers can issue structured clarification questions to the applicant. The gate switches to `clarification_requested` and the net SLA processing timer pauses automatically.
  * Once the applicant replies via the form inside the dossier, the SLA stopwatch resumes and the paused duration is transparently documented.
* **Gate Reopening (LIFO Rule) & Ad-Hoc Gates (`/reopen`, `/adhoc-gate`):**
  * **Reopening with LIFO Guarantee:** If new security vulnerabilities (CVEs) or revised contract terms emerge after sign-off, authorized staff (`procurement.gate.reopen`) can reopen a gate with justification. Under the **LIFO rule (Last-In-First-Out)**, only the **most recently closed phase** can be reopened to prevent process inconsistencies with downstream approvals. Upon reopening, the phase automatically moves from the completed dossier history back down into the active workspace, and downstream gates revert to locked (`LOCKED`).
  * **Ad-Hoc Gates:** Via **"+ Add Ad-Hoc Gate"** (`procurement.gate.adhoc`), additional review authorities (e.g., Works Council, Export Control) can be dynamically inserted into a running procedure at runtime.
* **Testing & Quality Assurance Phase:**
  * **3 Parallel Test Gates:** After upstream departmental reviews (Architecture, InfoSec, DPO) complete, 3 parallel test gates start:
    1. *Technical Test (`test_technical`):* Owned by the lead Service Center (SSO, SCIM, interfaces, stability).
    2. *Functional Integration (`test_functional_integration`):* Owned by the applicant / business unit (end-to-end data flows, adjacent systems).
    3. *Functional Features (`test_functional_features`):* Owned by the applicant / business unit (business logic, user interface, roles).
  * **Structured Test Matrix:** Testers document individual test cases row by row with columns for *Feature / Test Case*, *Expected Behavior*, *Test Result* (`pending`, `passed`, `passed_with_conditions`, `failed`), *Actual Result / Notes*, and *Screenshots*.
  * **Clipboard Screenshots (`Ctrl+V`):** Screenshots can be attached directly via keyboard paste (`Ctrl+V`), drag-and-drop, or file upload. Visual evidence is persisted with a SHA-256 hash and offers an interactive lightbox preview.
  * **Ergonomic Test Delegation:** Using *"Delegate Test"*, the responsible tester can hand the test gate off to specialized colleagues or testing teams with justification and full audit trail.
  * **Approval Lock:** A test gate cannot be approved until at least one test case is documented. If at least one test case is rated *Failed (`failed`)*, the system technically blocks approval of the test gate and displays a clear warning banner in the web interface.
  * **Test Protocol in the Approval Dossier:** The exported PDF dossier includes a dedicated chapter containing the complete tabular test matrix and cryptographic SHA-256 hashes of all screenshots.
* **Automated Dossier Dispatch:**
  * Upon final approval, the finalized PDF approval dossier is automatically emailed to all recipients configured in the blueprint or request (Purchasing, Management).
* **1-Click Production Transition / Go-Live (`POST /app-procurement/{id}/transition`):**
  * Once all gates are approved, a single click from the dossier creates and permanently links the new **CMDB Configuration Item (`CI#`)** (using the preselected **CMDB CI Type**, editable if needed), the **SAM Contract (`CTR#`)**, the **Software License Pool**, and a **Rollout Change (`CHG#`)**. Depending on the blueprint's `transition_config`, individual artifacts are preselected by default or enforced as mandatory (*Required by blueprint*).
* **Audit-Proof PDF Approval Dossier (`GET /app-procurement/{id}/pdf`):**
  * Generates a multi-page, print-ready **Application & Approval Dossier** at any time containing an Executive Summary, all departmental gate checklists, quorum and individual vote logs, a consolidated **Conditions Register**, clarification loop history, Go-Live references, and a cryptographic **SHA-256 integrity seal**.
* **Procurement SLAs, Stakeholder Time Tracking & Stopwatch Pauses:**
  * **Hierarchical SLA Targets:** Each procurement blueprint defines an overall target turnaround time (in calendar days or business days according to the configured SLA profile) as well as dedicated gate target turnaround times for individual departmental reviews.
  * **Stopwatch Pause Handling:** Whenever an action rests with the applicant (such as answering clarification questions `clarification_requested` or completing an explicitly assigned `applicant_task` gate), SLA time tracking pauses automatically. Paused durations accumulate in the applicant wait-time counter (`total_applicant_wait_minutes`) and count against neither the gate SLA nor the overall process SLA.
  * **Blame-Free Transparency:** Each gate shows its reviewer how much net working time has elapsed and how much time remains until the target deadline. When overdue, a neutral info box transparently reports the reviewer's own overrun alongside the cumulative overrun of all other stakeholders — without naming other departments.
  * **Multi-Stage Escalation:** A 15-minute background worker (`cli/cron_procurement_sla_check.php`) sends multi-stage warning and escalation alerts (80% early warning, 100% SLA breach, +2 business days critical escalation).
* **Process Management & SLA Reporting Dashboard (`ProcurementReportingController`, `/app-procurement/reporting`):**
  * Clicking **"Process & SLA Reporting"** (requires the `procurement.reporting` permission) takes Teamleads, Auditors, and Process Managers to the interactive analytics dashboard.
  * **KPI Cards:** Total procedures, average total cycle time, average applicant wait time, SLA compliance rate (%), total SLA breaches, as well as total 3-year TCO volume and recurring annual costs.
  * **Bottleneck Analysis & Blueprint Drill-Down:** Visualizes net turnaround times and overruns per review gate to pinpoint organizational bottlenecks, plus a per-blueprint drill-down (`/app-procurement/reporting/blueprint/{id}`) for chronological step-by-step analysis of all defined phases and gates.
  * **Financial & Budget Overview:** 3-year TCO broken down by deployment model (SaaS, On-Premise, etc.) and Service Center, including percentage portfolio share.
  * **CSV Export (`/app-procurement/reporting/export`):** Complete data export of all KPIs, SLA columns, deployment models, and financial metrics (one-time costs, annual costs, 3-year TCO) for downstream BI and spreadsheet analysis.

---

## 11. Frequently Asked Questions & Troubleshooting (FAQ)

### 11.1 Why can't a ticket be set to "Resolved", "Closed", or "Pending Customer"?
**Answer:** Check whether you have filled in the **Resolution Summary** field (required for *Resolved*/*Closed*) or a **follow-up comment** (required for *Pending Customer*). If the ticket is still in **New (`new`)** status and your instance enforces the **strict ITIL ruleset**, the ticket must first be assigned or moved to *In Progress*. Administrators can switch this behavior under **Administration → Settings → Ticket Status Transitions** (`/admin/settings?tab=transitions`) to the flexible **Practical / SMB Preset**. Also verify that all mandatory subtasks have been checked off.

### 11.2 Why is the SLA timer not advancing on some tickets?
**Answer:** The ticket is likely in `pending_customer` (Pending Customer) or `pending_vendor` (Pending Vendor) status. In these statuses, the SLA clock pauses automatically.

### 11.3 Why do I see a warning that a colleague is currently editing the ticket?
**Answer:** This is **Agent Collision Detection**. It prevents two agents from accidentally saving conflicting changes at the same time. Coordinate briefly with your colleague before submitting updates.

### 11.4 Why do I see the message "Maintenance Mode Active (HTTP 503)"?
**Answer:** The system is currently undergoing scheduled maintenance or database updates. Once the administrator finishes maintenance, the system will be fully available again.

### 11.5 Where can I find my previously closed tickets?
**Answer:** Go to **Tickets** (`/tickets`), open the **Status** filter, and select *"Closed"* or *"All Statuses"*.

### 11.6 How does the public live demo work?
**Answer:** When a ServiceAnker instance is running in public demo mode, the login page displays a 1-click selector for all six standard ITIL roles (Requester, Agent, Teamlead, Approver, IT Auditor, Administrator). After signing in, you can switch directly between roles at any time using the demo banner at the top of the page to walk through end-to-end workflows (such as reporting an incident, working it, approving it, and inspecting the Audit Log) without signing out. Outbound emails, external integrations, and password/MFA changes on demo accounts are disabled to protect the demo, and demo data resets automatically on a schedule.
