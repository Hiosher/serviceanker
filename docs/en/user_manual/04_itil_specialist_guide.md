# ServiceAnker – ITIL Specialist & Auditor Guide (ECM, MIM, Problem, CMDB, SAM & Audit)

> **Version:** 1.8.0  
> **Target Audience:** Change Managers, Problem Managers, Incident Commanders, Asset & License Managers, Auditors (Revisors)  
> **Scope:** Enterprise Change Management (ECM), Major Incident Management (MIM), Root Cause Analysis (RCA), CMDB, Software Asset Management (SAM) & Compliance Audits  
> **Related Documents:** [User Manual (Complete Reference)](../USER_MANUAL.md) · [Module Manual: Change Management](../modules/user/02_change_management.md) · [Module Manual: CMDB & SACM](../modules/user/03_cmdb.md) · [Module Manual: Problem Management](../modules/user/09_problem_management.md) · [Administrator Manual](../ADMIN_MANUAL.md)

---

## Table of Contents

1. [Enterprise Change Management (ECM)](#1-enterprise-change-management-ecm)
    - 1.1 [Creating a Request for Change (RFC)](#11-creating-a-request-for-change-rfc)
    - 1.2 [The 8-Phase Change Lifecycle](#12-the-8-phase-change-lifecycle)
    - 1.3 [Change Calendar & Collision Detection](#13-change-calendar--collision-detection)
    - 1.4 [Completing the Post-Implementation Review (PIR)](#14-completing-the-post-implementation-review-pir)
2. [Problem Management & Root Cause Analysis (RCA / KEDB)](#2-problem-management--root-cause-analysis-rca--kedb)
    - 2.1 [Overview & Lifecycle of a Problem](#21-overview--lifecycle-of-a-problem)
    - 2.2 [Logging a Problem & Linking Incidents](#22-logging-a-problem--linking-incidents)
    - 2.3 [Root Cause Analysis (RCA) & 5-Why Methodology](#23-root-cause-analysis-rca--5-why-methodology)
    - 2.4 [Broadcasting Workarounds & Updating Incidents](#24-broadcasting-workarounds--updating-incidents)
    - 2.5 [Resolving a Problem & Auto-Closing Linked Incidents](#25-resolving-a-problem--auto-closing-linked-incidents)
    - 2.6 [Known Error Database (KEDB) & Creating a Change Request (RFC)](#26-known-error-database-kedb--creating-a-change-request-rfc)
3. [Major Incident Management (MIM) & Live War Room](#3-major-incident-management-mim--live-war-room)
    - 3.1 [Crisis Cockpit (/major-incidents)](#31-crisis-cockpit-major-incidents)
    - 3.2 [Declaring a Major Incident](#32-declaring-a-major-incident)
    - 3.3 [The Live War Room (/major-incidents/{id}/war-room)](#33-the-live-war-room-major-incidentsidwar-room)
    - 3.4 [Post-Incident Review (PIR) & Lessons Learned (`/major-incidents/{id}/pir`)](#34-post-incident-review-pir--lessons-learned-major-incidentsidpir)
4. [Day-to-Day CMDB & Asset Management](#4-day-to-day-cmdb--asset-management)
    - 4.1 [Searching Assets & Understanding the Detail View](#41-searching-assets--understanding-the-detail-view)
    - 4.2 [Linking Assets to Tickets](#42-linking-assets-to-tickets)
    - 4.3 [Visualizing Relationships & Impact Analysis](#43-visualizing-relationships--impact-analysis)
    - 4.4 [Mobile Inventory Scan via QR Code](#44-mobile-inventory-scan-via-qr-code)
    - 4.5 [Audit-Proof DIN 66399 Disposal Certificate](#45-audit-proof-din-66399-disposal-certificate)
5. [IT Contract Management & Software License Compliance (SAM)](#5-it-contract-management--software-license-compliance-sam)
    - 5.1 [Contract Management & Deadline Monitor (ContractController, /contracts)](#51-contract-management--deadline-monitor-contractcontroller-contracts)
    - 5.2 [Software License Compliance (SAM) (LicenseController, /licenses)](#52-software-license-compliance-sam-licensecontroller-licenses)
6. [For Auditors (Revisor)](#6-for-auditors-revisor)
    - 6.1 [Read-Only & Self-Service Behavior of the System](#61-read-only--self-service-behavior-of-the-system)
    - 6.2 [Searching & Filtering the Tamper-Proof Audit Log](#62-searching--filtering-the-tamper-proof-audit-log)
    - 6.3 [Exporting Audit Reports](#63-exporting-audit-reports)
7. [Data Management (Import & Export)](#7-data-management-import--export)
    - 7.1 [Exporting Data (CSV & JSON)](#71-exporting-data-csv--json)
    - 7.2 [Guided Import Wizard](#72-guided-import-wizard)
8. [Reporting & ITIL KPIs (ReportController, /reports)](#8-reporting--itil-kpis-reportcontroller-reports)

---

## 1. Enterprise Change Management (ECM)

Enterprise Change Management (`ChangeController`, `/changes`) governs the controlled, risk-minimized execution of all modifications to IT infrastructure.

### 1.1 Creating a Request for Change (RFC)
Click **Change Management → Plan Change** (`/tickets/create-change`, `TicketController` / `ChangeController`):
* **Change Type & Category:** Select *Standard* (pre-approved, low risk), *Normal* (requires detailed CAB assessment), or *Emergency* (urgent emergency fix to restore critical services) as well as the category (`ChangeCategory`: *Release*, *Update*, *Maintenance*, *Emergency Patch*).
* **Business Justification:** What business need requires this modification?
* **Risk & Criticality:** Classification based on outage probability and potential business impact.
* **Planned Schedule:** Maintenance window with start and end timestamps.
* **Rollout Plan & Fallback Plan:** Step-by-step implementation procedure along with a concrete rollback plan in case unexpected errors occur.

### 1.2 The 8-Phase Change Lifecycle
Every Change moves through eight defined phases ([`App\Enums\ChangePhase`](../../../app/Enums/ChangePhase.php)):
1. **Submitted (`submitted`):** Intake, risk analysis, and elaboration of all technical details by the Change Owner.
2. **CAB Review (`cab_review`):** Evaluation and voting by the Change Advisory Board (`/changes/{id}/approve`).
3. **Scheduled (`scheduled`):** Locking in the binding maintenance window in the Change Calendar (`/changes/{id}/schedule`).
4. **Implementing (`implementing`):** Hands-on execution of the work during the approved window (`/changes/{id}/start-implementation`).
5. **Post-Implementation Review / PIR (`pir_review`):** Verification of goal achievement and lessons learned (`/changes/{id}/pir`).
6. **Completed (`completed`):** Successful, audit-proof completion of the Change, including committing planned CI attribute updates into the CMDB.
7. **Rejected (`rejected`):** Request for Change rejected by the CAB.
8. **Cancelled (`cancelled`):** Change aborted prior to or during execution, or reverted via rollback.

### 1.3 Change Calendar & Collision Detection
Under `/changes/calendar`:
* Visual calendar overview of all upcoming and completed changes.
* **Automatic Collision Detection:** The system automatically raises an alert whenever two changes are scheduled at the same time on the same Configuration Items (CIs) or overlapping system domains (freeze windows).

### 1.4 Completing the Post-Implementation Review (PIR)
Before final closure, the Change Owner completes a standardized Post-Implementation Review:
* Was the change implemented successfully within the scheduled window?
* Did any unexpected outages or service degradations occur?
* Are follow-up updates required for documentation or monitoring?

---

## 2. Problem Management & Root Cause Analysis (RCA / KEDB)

Problem Management (`ProblemController`, `/problems`) enables thorough Root Cause Analysis (RCA) and permanent remediation of recurring incidents in accordance with ITIL v4.

### 2.1 Overview & Lifecycle of a Problem
In the Problem Overview (`/problems`), Problem Managers and support teams have access to:
* **KPI Cards:** At-a-glance overview of *Open Problems*, *Under Investigation*, *Workaround Found*, *Known Error (KEDB)*, and *Resolved*.
* **Filter Bar:** Filter by status, priority (P1–P4), Service Center, and full-text search across titles, PRB numbers, and root cause content.
* **Lifecycle:**
  1. **Draft:** Initial creation of the Problem record.
  2. **Under Investigation:** Active root cause research and log analysis.
  3. **Workaround Found:** A temporary workaround is documented and ready for use.
  4. **Known Error:** The underlying root cause is identified and recorded in the Known Error Database (KEDB).
  5. **Resolved:** The permanent fix has been developed and implemented (e.g., via a Change).
  6. **Closed:** Final closure of the Problem record after successful verification.

### 2.2 Logging a Problem & Linking Incidents
A new Problem can be created in two ways:
1. **Via the Problem Menu:** Click **Problem Management → Create Problem** (`/problems/create`).
2. **Directly from an Incident Ticket:** In the ticket detail view (`/tickets/{id}`), open the **"Escalation & Links"** card in the right-hand sidebar and locate **"Problem Management (RCA)"**. Clicking *"Create Problem from Incident"* opens the Problem form with the incident pre-linked; existing open (unresolved) Problems can be linked directly via a searchable dropdown (your ticket's own Service Center listed first, followed by other accessible Service Centers labeled accordingly).
* After creation, additional Incidents can be linked or unlinked with 1 click via an inline search field in the **"Linked Incidents"** tab.
* In the **"Affected CIs"** tab, Configuration Items from the CMDB can be assigned directly.

### 2.3 Root Cause Analysis (RCA) & 5-Why Methodology
In the **"Root Cause Analysis (RCA)"** tab, specialists record:
* **Root Cause Category:** Software defect, hardware failure, configuration error, network/infrastructure, human error, or third-party/vendor.
* **Detailed Root Cause Analysis:** Comprehensive technical description of the identified flaw.
* **5-Why Causal Chain:** Up to five consecutive causal questions (from *"Why did the incident occur?"* down to *"Why did the safeguard fail to catch it?"*) to drill down from the initial symptom to the organizational or technical root cause.

### 2.4 Broadcasting Workarounds & Updating Incidents
Once a working temporary mitigation is discovered during investigation:
1. Document the workaround in the **"Workaround & Resolution"** tab.
2. Click **"Broadcast Workaround to Linked Incidents"**.
3. Configure the broadcast dialog:
   - **Visibility:** As a *Public Comment* (visible to end users in the portal) or as an *Internal Note* (agents only).
   - **Status Transition:** Optionally transition all still-open linked incidents automatically to *"Pending Customer"* status.
4. All linked Incidents immediately receive the workaround text in their timeline with a transparent reference to the PRB number.

### 2.5 Resolving a Problem & Auto-Closing Linked Incidents
Once a permanent fix has been deployed:
1. Enter the **Permanent Resolution (Resolution Summary)** in the resolution drawer.
2. Optionally check **"Automatically set all linked open Incidents to Resolved"**.
3. In a single atomic database transaction, the system closes all linked Incidents, records the resolution summary, and notifies all affected requesters.

### 2.6 Known Error Database (KEDB) & Creating a Change Request (RFC)
* **Publish to KEDB:** Clicking **"Publish to KEDB"** automatically generates a publication-ready Knowledge Base article in the Service Center populated with the problem description, root cause, and workaround.
* **Create Change Request (RFC):** Clicking **"Create Change Request"** opens the Change form (`/tickets/create-change?problem_id={id}`). The Problem reference is passed automatically and linked bidirectionally in the Problem record upon saving.

---

## 3. Major Incident Management (MIM) & Live War Room

The Major Incident Management module (`MajorIncidentController`, `/major-incidents`) supports support and IT crisis teams in handling critical P1 outages with severe impact on business processes in a structured manner.

### 3.1 Crisis Cockpit (`/major-incidents`)
Via the **Major Incidents** main menu entry under Operations & ITIL, agents and Teamleads reach the Crisis Cockpit:
* **KPI Metrics:** Overview of open crises, active Incident Commanders, overdue stakeholder updates, and Mean Time to Resolve (MTTR).
* **Crisis Table:** Lists all declared Major Incidents with current status (`Active`, `Monitoring`, `Contained`, `Resolved`, `Closed`), ticket reference, business impact, next scheduled broadcast, and quick access to the War Room.
* **Filtering:** Quickly toggle between open (`status=open`) and closed Major Incidents.

### 3.2 Declaring a Major Incident
An authorized agent (`major_incident.declare`) can escalate standard Incidents to a Major Incident directly from the ticket detail view:
1. In the ticket detail view (`/tickets/{id}`), select **"Declare as Major Incident"** from the right-hand sidebar or footer.
2. Fill out the expandable form:
   - **Business Impact & Scope:** Description of affected sites, customers, or core processes.
   - **Conference Bridge:** Link to the virtual crisis room (MS Teams, Webex, Zoom).
   - **Broadcast Cadence:** Update interval for management and stakeholder communications (e.g., 15, 30, or 60 minutes).
3. Upon submission, the ticket is automatically set to priority `P1 (Critical)`, an initial broadcast is published on the Status Page, the Live War Room is initialized, and the incident swarm team is alerted.

### 3.3 The Live War Room (`/major-incidents/{id}/war-room`)
The Live War Room serves as the central collaboration hub for the crisis team during an active incident:
* **Real-Time Situation Ticker:** Chronological, millisecond-accurate timeline of all actions, decisions, findings, and status transitions. The ticker refreshes automatically in the background (polling via API).
* **Incident Swarming & Roles:**
  - **Incident Commander:** Leads the crisis team, makes executive decisions, and moderates the conference bridge.
  - **Tech Lead:** Coordinates technical diagnostics, tracing, log review, and remediation.
  - **Communications Lead:** Responsible for stakeholder updates, Status Page broadcasts, and customer communication.
  - **Scribe:** Documents technical details, test results, and timestamps in the situation log.
* **Trigger Stakeholder Broadcast:** The communications team can publish timed situation updates directly from the War Room, optionally mirroring them to the public Status Page and displaying a portal-wide banner for all end users.
* **Lifecycle Progression:** Advance the incident lifecycle from `Active` through `Monitoring` and `Contained` to `Resolved`.

### 3.4 Post-Incident Review (PIR) & Lessons Learned (`/major-incidents/{id}/pir`)
After resolving the outage, the Incident Commander closes the Major Incident (`POST /major-incidents/{id}/status`) and documents:
* **Root Cause Analysis:** Detailed technical identification of the primary trigger.
* **Preventive Actions (Action Items):** Planned corrective measures (e.g., monitoring thresholds, redundancies, code fixes) including links to Change Requests (RFC) or Problem tickets.
* **Automated PIR Report:** Available at `/major-incidents/{id}/pir` as a print-optimized ITIL Post-Incident Review featuring an exact timeline, MTTR metrics, responders, and lessons learned.

---

## 4. Day-to-Day CMDB & Asset Management

The Configuration Management Database (`CmdbController`, `/cmdb`) maps all IT assets and their dependencies.

### 4.1 Searching Assets & Understanding the Detail View
Under **CMDB** (`/cmdb`):
* Search the entire IT infrastructure by name, serial number, IP address, asset tag, hierarchical location (including all subordinate buildings, floors, and rooms), and personal assignment status or assigned user.
* The detail view (`/cmdb/{id}`) immediately displays master data including the hierarchical location and active personal assignment at the top. All linked detail cards (Personal Assignment & Handover History, Relationships, Contracts & Licenses, Linked Tickets, Linked Changes, Security & SBOM, IRM Certification, Connectors) start collapsed with counter badges and can be opened individually or via **"Expand all / Collapse all"**. Growing tables initially load only the 10 most recent entries along with the total count and a **"Show all"** control.

### 4.2 Linking Assets to Tickets
* When creating or editing a ticket, select affected CIs in the **Asset / CI** field.
* Technicians immediately see the full history of past incidents for that device.

### 4.3 Visualizing Relationships & Impact Analysis
* Inside the CI detail view, the relationship graph visualizes all upstream and downstream dependencies:
  * Which server hosts which database?
  * Which application depends on this network switch?
* Ideal for assessing outage risk before scheduled maintenance.

### 4.4 Mobile Inventory Scan via QR Code
1. Scan the QR code printed on the device asset label using your smartphone or tablet.
2. You are taken directly to the mobile asset page (`/cmdb/scan/{assetTag}`).
3. On site, you can update the location, switch the status to *"Maintenance"*, or open an Incident ticket immediately.

### 4.5 Audit-Proof DIN 66399 Disposal Certificate
* **Asset Decommissioning:** In the CMDB detail view of a CI (`/cmdb/{id}`), authorized staff have access to the **"DIN 66399 Decommissioning"** action.
* **Certificate Recording:** Entering the certified disposal vendor, destruction certificate number, and security level (e.g., `H-5` for hard drives/electronics) irreversibly sets the asset to `decommissioned` and logs the event in the Audit Log.

### 4.6 Service Configuration Management (SACM, `SacmController`)
* **Configuration Baselines (`/cmdb/baselines`):** Audit-proof freezing of approved target configurations for IT services or system clusters with versioning (`Draft` &rarr; `Active` &rarr; `Superseded`) and snapshot storage.
* **Side-by-Side Diff (`/cmdb/baselines/{id}/diff`):** Visual comparison between baseline target state and live actual state to quickly spot modified or deleted CIs.
* **Drift Cockpit (`/cmdb/drifts`):** Monitors unauthorized configuration changes with 1-click remediation (accept into baseline or revert to target value).
* **Interactive Topology & Blast Radius (`/cmdb/{id}/topology`):** Native SVG cascade analysis for identifying impacted services and SLAs during outages or planned maintenance.
* **Health & Policies (`/cmdb/health`):** Central dashboard of configurable CMDB data-quality rules (including filters by severity, rule, and device type, rule management for authorized roles, and manual audit execution).

### 4.7 Locations & Rooms (`LocationController`) & Personal Device Assignment
* **Hierarchical Location Management (`/locations`):** Independently of the CMDB module, authorized roles (such as Admins, Asset Managers, or Facility Management) manage a 4-level location hierarchy (*Site → Building → Floor → Room*) with tree view, **Site & Building pre-filters** for large inventories, unified pagination (`Auto / 25 / 50 / 100`), **Table Fullscreen Focus Mode**, short code, active/inactive status, and deletion protection whenever child nodes, CIs, or users still reference a location.
* **Personal Device Assignment & Handover History (`/cmdb/{id}`):** End-user devices such as laptops, smartphones, or monitors can be personally assigned to an individual user. Issue, reassignment, and return events are recorded chronologically with timestamps, notes, and optional return reasons in the visible handover history; decommissioning (including DIN 66399) automatically closes any open personal assignment.
* **Workplace Location & "My Assigned Devices" (`/profile`):** Every user can voluntarily maintain their workplace location in their profile (with a clear purpose notice for faster on-site support) and review their currently assigned devices including 1-click incident reporting.

---

## 5. IT Contract Management & Software License Compliance (SAM)

### 5.1 Contract Management & Deadline Monitor (`ContractController`, `/contracts`)
* **Contract List & Traffic-Light Monitor:** Under `/contracts`, procurement staff and IT managers view all maintenance, leasing, SaaS, and service contracts with status, cancellation cutoff date, and traffic-light indicator (red/yellow/green).
* **Create Contract:** Under `/contracts/create`, log contracts with contract number, vendor/partner, cost amount, billing cycle, contract term, and notice period (`cancellation_period_days`, default: 90 days).
* **Asset & License Linking:** In the contract detail view (`/contracts/{id}`), Configuration Items (CIs) from the CMDB can be linked directly to the contract.
* **Automated Deadline Monitor:** The daily background worker sends automated email warnings 90, 60, and 30 days prior to the cancellation cutoff date to prevent unintended renewals.

### 5.2 Software License Compliance (SAM) (`LicenseController`, `/licenses`)
* **Compliance Cockpit:** Under `/licenses`, the dashboard visualizes tracked licenses, assigned seats, overall compliance rate, and highlights under-licensing (`assigned > total_quantity`) in red.
* **Create License Pool:** Under `/licenses/create`, register license pools with software name, vendor, license model (`named_user`, `device`, `per_core`, `site_enterprise`), and seat count.
* **Assignments:** In the detail view (`/licenses/{id}`), flexibly assign licenses to named users or endpoint devices (CIs).

### 5.3 Application Procurement & Software Onboarding (`AppProcurementController`, `/app-procurement`)
* **Structured Software Onboarding (`APP#`):** Under `/app-procurement`, IT architects, InfoSec officers (ISB), Data Protection officers (DSB), works council representatives, and procurement govern the onboarding of new applications and cloud/SaaS solutions along customizable process blueprints (`/admin/app-procurement/blueprints`).
* **Phase 0 Triage & Role Acceptance:** Before specialist review phases start, the lead Service Center verifies completeness of the submission (`gate_triage_sc`) and releases the workflow. Next, the designated business owner (`gate_acceptance_business_owner`) and technical owner (`gate_acceptance_technical_owner`) confirm acceptance of their responsibilities before Phase 1 unlocks.
* **Reviewer Focus, Inbox & Collapsible Right-Hand Procurement Sidebar:** The *"My Open Reviews"* tab filters the overview to show all dossiers with a pending review assigned to the signed-in user or their role. Inside the dossier view, the *"Specialist Reviewer Cockpit (My Review Focus)"* surfaces pending tasks at the very top above the dossier header card. In the main pane, active review phases appear directly below the core master data, while all reference material (**Submission Details & Intake**, **Completed Phases incl. LIFO Reopening**, and **Attachments incl. Upload & Operational Conditions**) is consolidated in a collapsible right-hand split-screen sidebar with 3 tabs (accessible at any time via the floating top-right button, the dossier header, or directly inside the gate header).
* **AI-Assisted Vendor Document Analysis (`AiTask::PROCUREMENT_DOC_ANALYSIS`):** Uploaded **TOMs**, **DPAs (AVVs)**, **certifications (ISO 27001 / BSI C5)**, and **quotes** can be analyzed on demand both during initial intake and in downstream review gates to prefill checklist fields complete with source evidence (verbatim quote & page/section citation) and draft operational conditions.
* **Strict Ownership, Quorum Focus & Delegation:** Review decisions and votes are strictly restricted to the assigned IRM position, role, Service Center, or individual. Single-reviewer gates omit the quorum voting box in favor of a direct decision form. Assigned reviewers can hand off their gate via **"Assign / Delegate"** to colleagues or other specialist teams; process owners with `procurement.gate.assign` can centrally reassign any open review gate.
* **Technical Testing & Quality Assurance (Service Center):** As a Service Center specialist, once specialist reviews complete, you own the **Technical Test** (`test_technical`). In the dossier, you document infrastructure, SSO/MFA, and stability tests in a tabular matrix, attach screenshots directly via `Ctrl+V` or drag & drop, and delegate the test to other specialists via *"Delegate Test"* if needed. Approval is locked until at least one test case is documented and all failures are resolved (approval lock).
* **1-Click Go-Live Transition & PDF Dossier:** Once all review gates are approved, `POST /app-procurement/{id}/transition` atomically creates the CMDB CI (`CI#`) using the CMDB device type (`CiType`) chosen in the request (or adjusted in the transition cockpit), the SAM contract (`CTR#`), the license pool, and the rollout Change (`CHG#`), while `GET /app-procurement/{id}/pdf` generates the multi-page review and approval dossier with a SHA-256 integrity seal.
* **Process & SLA Reporting (`ProcurementReportingController`, `/app-procurement/reporting`):** Process managers, Teamleads, and Auditors analyze KPI summaries, SLA compliance rates, cumulative requester wait times, and gate bottlenecks under `/app-procurement/reporting` and export detailed CSV reports (`procurement.reporting`).

### 5.4 Identity & Rights Management (IRM) for Specialists & Permission Managers
* **Entitlement Catalog, Provisioning Connectors & Position Matrix incl. JML (`EntitlementController` `/irm/entitlements`, `ProvisioningConnectorController` `/irm/entitlements/connectors`, `PositionController` `/irm/positions` or `/admin/settings/positions`):** Manage and edit target-system roles, application provisioning webhooks (including encrypted secrets, connection tests, and read-only display on the CMDB CI detail page), and application-filterable position-based target entitlement blueprints (`/irm/positions/{id}`, synchronization via `POST /irm/positions/{id}/sync-entitlements` with mandatory change comment and change history). Directly from `/irm/positions` and `/irm/positions/{id}`, you can record onboarding (*Joiner*), position changes (*Mover*), ending individual position assignments, and departures (*Leaver*, optionally including user account deactivation) with immediate target-delta queuing in `/irm/queue`. When the IRM module is disabled, organizational positions and assignments remain manageable independently under **Users & Access → Organizational Positions** (`/admin/settings/positions` and `/admin/settings/positions/{id}`).
* **Target-System Snapshots & Target-vs-Actual Reconciliation (`TargetSystemImportController` `/irm/actual-entitlements`, `/irm/actual-entitlements/templates`):** Import real entitlement exports (CSV) from target systems (AD, SAP, Entra ID) using creatable and editable column mapping templates with automatic detection of unauthorized privilege creep, orphaned accounts, and missing provisions.
* **Recertification & Provisioning Queue (`CertificationController` `/irm/certification`, `ProvisioningQueueController` `/irm/queue`):** Execute periodic target-target and target-actual access reviews including bulk review decisions and process pending provisioning and deprovisioning tasks with direct ticket linking and manual fallback conversion for failed automatic jobs (`POST /irm/queue/{id}/convert-manual`).

### 5.5 Vulnerability Management (`VulnerabilityController`, `/vulnerabilities`)
* **Security Cockpit & Advisory Triage (`/vulnerabilities`, `/vulnerabilities/triage`):** Central triage of public advisories (CERT-Bund, CSAF 2.0, CISA KEV, NVD, EPSS, OSV) with automated correlation against CMDB assets, SBOM components (`/cmdb/{id}`), SAM licenses, and product watchlists, including mandatory BSI/NIS2 rationale for "Not Affected" decisions.
* **Scanner Imports, Shadow IT & Lifecycle (`/vulnerabilities/imports`, `/vulnerabilities/shadow-it`):** Dry-run preview imports for external scanner reports (OpenVAS, Tenable/Nessus, SARIF, CSV, JSON), 1-click Shadow IT host resolution, multi-scanner deduplication, full-scan auto-close, and regression reopening.
* **Patch Campaigns, 4-Eyes Exceptions & Compliance Reports (`/vulnerabilities/campaigns`, `/vulnerabilities/exceptions`, `/vulnerabilities/reports`):** 1-click creation of Changes, Incidents, and Problems, time-limited dual-control risk acceptances, and tamper-evident PDF/CSV reports (see [User Module Manual: Vulnerability Management](../modules/user/16_vulnerability_management.md)).

---

## 6. For Auditors (Revisor)

Users assigned the `revisor` role operate under strict governance controls:

### 6.1 Read-Only & Self-Service Behavior of the System
* Auditors hold system-wide read access to all tickets, Changes, assets, contracts, licenses, IRM structures, and Audit Logs.
* As employees, Auditors can still report their own incidents (`ticket.create`), track their own requests (`ticket.view.own`), and—when acting as line managers—decide approvals (`approval.decide`).
* Operational staff actions (such as changing status on other users' tickets, assignments, executing Changes, or modifying master data) are hidden in the UI and rejected at the HTTP layer with `HTTP 403 Forbidden` by [`RevisorReadOnlyMiddleware`](../../../app/Middleware/RevisorReadOnlyMiddleware.php).

### 6.2 Searching & Filtering the Tamper-Proof Audit Log
Under **Reports & Audit → Audit Log** (`AuditLogController`, `/audit`):
* Complete, tamper-proof record of all actions across the system (Append-Only).
* Filterable by user, action (`status_change`, `assignment`, `approval_granted`), entity, and date range.
* **Detailed Diff View:** Clicking an entry shows exact previous values (`old_values`) and updated values (`new_values`). Passwords and cryptographic keys are automatically masked (`[REDACTED]`).

### 6.3 Exporting Audit Reports
Audit Logs and ticket lists can be exported as CSV or PDF reports for external financial auditors or BSI compliance audits.

---

## 7. Data Management (Import & Export)

Under **Data Management** (`DataManagementController`, `/data`):

### 7.1 Exporting Data (CSV & JSON)
Under `/data/export`:
* Export tickets, CMDB assets, or IRM roles.
* All exports are protected against CSV Formula Injection by neutralizing leading special characters (`=`, `+`, `-`, `@`).

### 7.2 Guided Import Wizard
Under `/data/import`:
1. **Upload File:** Select a CSV or JSON file.
2. **Preview & Field Mapping:** Map columns from your source file to the corresponding fields in ServiceAnker.
3. **Validation:** The system checks data types and surfaces any errors beforehand.
4. **Execution:** The import runs; any invalid rows can be downloaded in a separate error report file.

---

## 8. Reporting & ITIL KPIs (`ReportController`, `/reports`)

Via **Reports & Audit → KPIs & Reports** (`ReportController`, `/reports`):
* Analyze core ITIL Service Desk metrics:
  * First Contact Resolution (FCR) rate
  * Mean Time to Acknowledge & Mean Time to Resolve (MTTA / MTTR)
  * SLA compliance rates and trend charts
  * Incident distribution by category, Service Center, and priority
* Exportable for executive presentations and Continual Service Improvement (CSI).
