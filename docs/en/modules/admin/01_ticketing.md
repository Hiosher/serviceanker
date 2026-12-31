# Module Manual (Administration): 01. Incident & Request Management (Ticketing)

> **Version:** 1.6.0  
> **Target Audience:** System Administrators (`admin`), Service Desk Managers (`teamlead`), Auditors (`revisor`)  
> **Scope:** Administration of system module `SystemModule::TICKETING` (`ticketing`) – Switch: `module.ticketing.enabled` · `.env`: `MODULE_TICKETING_ENABLED`  
> **Related Documents:** [User Manual: Ticketing](../user/01_ticketing.md) · [Administrator Manual](../../ADMIN_MANUAL.md) · [Complete Technical Documentation](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architecture, Module Switches & Dependencies

The **Incident & Request Management (`ticketing`)** module controls the entire template, form, and workflow engine, net SLA calculation (including business hours and holiday calendars), the rule-based inbound routing engine, the configurable ticket state machine, and multi-account email integration (Microsoft Graph API OAuth 2.0 & IMAP/SMTP).

| Administration Area | URL Path | Responsible Admin Controller | Core Services & Tables |
| :--- | :--- | :--- | :--- |
| **Incident & Service Catalog Templates (DAG Workflows)** | `/admin/templates` | `TemplateController`, `TemplateApiController` | `TemplateManagementService`, `ServiceCatalogValidator` (`service_catalog_items`) |
| **SLA Profiles, Business Hours & Holidays** | `/admin/sla` | `SlaProfileController` | `SlaCalculatorService`, `PriorityMatrixService` (`sla_profiles`, `holidays`) |
| **Automated Routing Rules** | `/admin/routing-rules` | `RoutingRuleController` | `RoutingRuleService` (`routing_rules`) |
| **Ticket State Machine, Auto-Close & Follow-ups** | `/admin/transitions` | `SystemSettingsController` | `TicketStateMachine`, `TicketAutoCloseService`, `TicketFollowUpService` (`system_settings`) |
| **Incident Intake Areas (Step 1)** | `/admin/incident-intake-areas` | `IncidentIntakeAreaController` | `IncidentIntakeAreaService`, `IncidentIntakeService` (`incident_intake_areas`) |
| **Service Centers (1st/2nd Level) & Category Mapping** | `/admin/service-centers`, `/admin/categories` | `ServiceCenterController`, `CategoryController` | `ServiceCenterService`, `CategoryService` |
| **Email Accounts (MS Graph & IMAP/SMTP)** | `/admin/mail-accounts` | `MailAccountController`, `MailAccountApiController` | `MailAccountService`, `MsGraphClientService` (`mail_accounts`) |
| **Central Email Administration & Signatures** | `/admin/mail` | `MailAdministrationController` | `TicketEmailService`, `SmtpQueueService` |
| **Interactive Mail Monitor (Ingest & Queue)** | `/admin/mail-monitor` | `MailMonitorController`, `MailMonitorApiController` | `MailIngestService`, `SmtpQueueService` (`mail_queue`, `mail_ingest_logs`) |

### Behavior When Disabled (`MODULE_TICKETING_ENABLED=false`)
When `ticketing` is disabled, automatic and manual email ingest (`cron_mail_ingest.php`, on-demand fetch) as well as ticket post-processing (*“Release as Ticket”*) pause automatically. Email administration (`/admin/mail`, `/admin/mail-accounts`) and outbound email dispatch (`cron_mail_queue.php`) remain fully operational as module-independent core infrastructure for all other modules. Provided `self_service_orders` is active, `NavigationService` seamlessly replaces the Tickets menu with streamlined order management (`/orders`).

---

## 2. Admin GUI & Module Configuration

### 2.1 Dynamic Templates, Incident Intake Areas & Parallel DAG Workflows (`/admin/templates`, `/admin/incident-intake-areas`)
1. **Configure Incident Intake Areas & Service Center Support Levels:**
   * Classify Service Centers under `/admin/service-centers` as **1st-Level** (first contact) or **2nd-Level** (specialist team / escalation). During incident reporting, requesters may manually pick active 1st-level Service Centers only.
   * Maintain slim Step 1 intake cards under **Service Configuration → Incident Intake Areas** (`/admin/incident-intake-areas`, exclusively for administrators with `system.settings`, e.g., *Hardware & Workplace*, *Software & Applications*, *Other*, or additional departments like *Facility Management*; capped at 8 active areas to prevent sprawl).
   * Optionally configure default **1st-level** and **2nd-level Service Centers** plus requester visibility on **CMDB Type Templates** (`/admin/cmdb/templates`) and individual **assets/systems** (`/cmdb/{id}`). Incident routing enforces: **Asset (CI) wins over Template** (1st-level first; direct 2nd-level if 1st-level is empty), followed by the optional template Service Center or manual 1st-level selection.
2. **Define Template Type, Area & Service Center (`/admin/templates`):**
   * Create templates for **Incidents** (Service Center and category are optional; optional **Intake Area** for Step 1 filtering) or **Service Requests** (with Service Center and category).
   * **SLA-Exempt Templates (`is_sla_exempt`):** Disable the *“SLA & Deadline Calculation Active”* toggle when needed for templates without fixed turnaround times (e.g., long-term procurements).
   * **Co-Requesters & "On Behalf Of" (`allow_co_requesters`, `allow_on_behalf_of`):** Control per template whether end users may attach co-requesters or submit the offering on behalf of another person (working alongside the Service Center switch `allow_requester_co_requesters`, which defaults to disabled on confidential centers).
2. **Dynamic Form Designer (`form_schema`):**
   * Define input fields (`text`, `textarea`, `select`, `checkbox`, `date`, `number`, `cmdb_ci`).
   * **Conditional Fields (`depends_on`):** Display follow-up fields only when a parent field matches a specific value.
   * **CMDB Auto-Fill (`cmdb_ci`):** Automatically links the selected asset to the ticket and can expose attributes (such as the Data Owner) directly to approval steps.
3. **Parallel Workflow Engine (Directed Acyclic Graph – DAG):**
   * Model multi-stage or parallel process steps with fork-join synchronization:
     * `approval` (approval by supervisor, specific user, IRM position, Custom Group, or LDAP group including deputy substitution),
     * `subtask` (review or work task within the ticket),
     * `sub_request` (automatic child ticket in another Service Center),
     * `webhook` (callout to an external system).

### 2.2 Configurable Ticket Status Transitions & Automatic Closure (`/admin/transitions`)
* **Strict ITIL Standard Mode (`itil`):** Strictly enforces ITIL lifecycle phases (for example, a new ticket must first be accepted into `in_progress` before requesting clarification via `pending_customer` or resolving the ticket).
* **Custom Mode (`custom` / Practical SMB Preset):** Allows free configuration of the transition matrix via a checkbox grid (e.g., direct customer inquiry or immediate resolution from status `new`) as well as control over mandatory field rules (*Resolution text on Resolved*, *Comment on Waiting on Customer*, *Justification on Reopen*).
* **Automatic Closure of Resolved Tickets (`Resolved` → `Closed`):** Independent configuration card with its own Save button (`POST /admin/settings/transitions/auto-close`) and aggregated live preview. Controls calendar days (default: 7), included ticket types (default: Incident & Service Request), optional one-time pre-closure warning email (default: 2 days prior, including legacy grace period), closure email (two dedicated system email templates), and an optional public system comment. Pending approvals, open collaborations, open subtasks, open child tickets, and per-ticket exemptions reliably skip automatic closure.
* **Ticket Follow-ups & Reminders:** Independent configuration card (`POST /admin/settings/transitions/follow-up`) with an aggregated preview of due and scheduled follow-ups. Controls master activation, default time of day (`09:00`), default options for silently resuming Waiting tickets to In Progress and auto-resolving on incoming replies, plus an optional toggle to require a follow-up when switching to a waiting status. The associated email template (*Ticket: Follow-up Due*) is editable under `/admin/mail?tab=templates`.

### 2.3 SLA Matrix (`/admin/sla`) & Routing Rules (`/admin/routing-rules`)
* **SLA Profiles:** Define response and resolution targets for `P1` through `P4`, business hours per weekday (e.g., Mon–Fri 08:00–17:00), and regional public holidays.
* **Routing Rules:** Automatically route incoming tickets to the appropriate Service Center or team based on category, keywords, email sender domain, or priority.

### 2.4 Email Integration & Mail Monitor (`/admin/mail*`)
* **Mailboxes (`/admin/mail-accounts`):** Integration via **Microsoft Graph API** (Tenant ID, Client ID, Client Secret) or **IMAP/SMTP**, including configurable sender verification (`Authentication-Results` in **Off**, **Soft**, or **Strict** mode plus optional `Authserv ID` allowlist).
* **Email Administration (`/admin/mail`):** Assignment of sender addresses (including live and save-time verification whether an active inbound polling mailbox is configured for the global default sender address), HTML/plain-text signatures, auto-reply templates, all editable system email templates per Service Center, and the ingest quarantine retention period.
* **Mail Monitor (`/admin/mail-monitor`):** Real-time monitoring of `mail_queue` (outbound) and `mail_ingest_logs` (inbound including loop detection & quarantine queue) with 1-click actions for **Retry**, **Cancel**, **Release** to Ticket/Change/Procurement, and **Discard**.

---

## 3. RBAC Permission Matrix

| Permission Slug | Description | Default Roles |
| :--- | :--- | :--- |
| `tickets.create` | Create own Incidents and Service Requests | All roles |
| `tickets.view_all` / `tickets.edit` | View and edit tickets in assigned Service Centers | `agent`, `teamlead`, `admin` (`revisor` view only) |
| `tickets.assign` / `tickets.transfer` | Assign tickets and transfer them between Service Centers | `agent`, `teamlead`, `admin` |
| `ticket.reclassify` | Reclassify tickets between Service Request (`SRQ#`) and Incident (`INC#`) with persistent number aliases | `agent`, `teamlead`, `admin` |
| `tickets.approve` | Decide on approval steps in Service Requests | `approver`, `teamlead`, `admin` |
| `templates.manage` | Manage templates, form schemas, and DAG workflows | `admin`, `teamlead` |
| `sla.manage` / `routing.manage` | Configure SLA profiles, holidays, and routing rules | `admin` |
| `mail.manage` | Manage email accounts, signatures, and the Mail Monitor | `admin` |

---

## 4. CLI Workers, Cron Jobs & Automation

| CLI Script | Recommended Interval | Task & Functionality |
| :--- | :--- | :--- |
| `cli/cron_mail_ingest.php` | Every 1–2 minutes | Fetches incoming emails via MS Graph / IMAP, checks sender authentication, thread permissions, and confidentiality isolation, quarantines suspicious entries, and purges expired quarantine payloads. |
| `cli/cron_mail_queue.php` | Every minute | Processes outbound emails from `mail_queue` using the mail account assigned to the respective Service Center. |
| `cli/cron_sla_check.php` | Every 5 minutes | Calculates remaining net SLA times accounting for business hours/pauses and sends pre-warnings (80%) as well as SLA breach escalations. |
| `cli/cron_ticket_auto_close.php` | Periodic (`bin/worker.php ticket:auto-close`) | Checks resolved tickets against the configured auto-close period, sends one-time pre-closure warning emails (including a grace period for legacy tickets), and atomically closes due tickets with a public system comment and audit entry. |
| `cli/cron_ticket_follow_up.php` | Periodic (`bin/worker.php ticket:follow-up`) | Atomically triggers due internal ticket follow-ups, optionally resumes Waiting tickets silently back to In Progress, adds an internal system comment, and sends one-time due reminder emails to authorized staff (fallback: team leads / Service Center). |

---

## 5. Operations, Audit Logging & Troubleshooting

* **Incoming email was flagged as “Loop / Ignored”:**  
  `MailIngestService` protects against infinite auto-responder loops by inspecting headers such as `Auto-Submitted` and `X-Loop` as well as high-frequency messages from the same sender address. In the **Mail Monitor (`/admin/mail-monitor`)**, a falsely rejected email can be processed manually using **Reprocess**.
* **SLA deadlines keep ticking overnight:**  
  Check under `/admin/sla` whether the Service Center is assigned an SLA profile with configured business hours (instead of 24/7).
