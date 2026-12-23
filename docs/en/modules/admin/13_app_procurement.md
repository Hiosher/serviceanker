# Module Manual (Administration): 13. Application Procurement & Software Onboarding

> **Version:** 1.4.0  
> **Target Audience:** System Administrators (`admin`), Process & Enterprise Architects, Auditors (`revisor`)  
> **Scope:** Administration of system module `SystemModule::APP_PROCUREMENT` (`app_procurement`) – Switch: `module.app_procurement.enabled` · `.env`: `MODULE_APP_PROCUREMENT_ENABLED`  
> **Related Documents:** [User Manual: Application Procurement](../user/13_app_procurement.md) · [Administrator Manual](../../ADMIN_MANUAL.md) · [Complete Technical Documentation](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architecture, Module Switch & Dependencies

The **Application Procurement & Software Onboarding (`app_procurement`)** module provides a highly flexible **Web GUI Blueprint Designer**, enabling Administrators to model multi-stage review, governance, and testing workflows for new software and cloud services with zero coding effort. It integrates an **advanced condition engine (AND/OR rules & prior gate result dependencies)**, **gate-specific net SLAs**, **AI-assisted document analysis (`AiTask::PROCUREMENT_DOC_ANALYSIS`)**, the **1-Click Go-Live Transition**, and the standardized **10-part PDF Compliance Dossier**.

| Administration Area | URL Path | Responsible Admin / Domain Controller | Core Services & Tables |
| :--- | :--- | :--- | :--- |
| **Visual Blueprint & Process Designer** | `/admin/app-procurement/blueprints` (`?tab=blueprints`) | `AppProcurementBlueprintController`, `AppProcurementApiController` | `AppProcurementService` (`app_procurement_blueprints`) |
| **Global PDF Dossier Governance** | `/admin/app-procurement/blueprints?tab=pdf` | `AppProcurementBlueprintController`, `SystemSettingsController` | `AppProcurementPdfService` (`system_settings`) |
| **Process Management & SLA Reporting** | `/app-procurement/reporting` | `ProcurementReportingController` | `AppProcurementService` (`app_procurements`, `app_procurement_gates`) |
| **Operational Procurement Records & Transition** | `/app-procurement/*` | `AppProcurementController` | `AppProcurementService`, `ProcurementDocumentExtractorService` |

---

## 2. Admin GUI & Module Configuration

### 2.1 Visual Blueprint Designer (`/admin/procurement-blueprints`)
Under `/admin/procurement-blueprints`, you can manage any number of process blueprints (e.g., *SaaS / Cloud Application*, *On-Premises Enterprise Software*, *Low-Risk Desktop Tool*):
* **Ergonomic Orientation & Structure Outline:** Extensive stages and gates are immediately distinguished visually via cyclically color-coded left stage borders (4 design-token accents) and two-tone alternating left gate borders; Step 2, Step 3, as well as all stages and gates can be collapsed or expanded individually or in bulk and navigated directly via the sticky right-hand structure outline (featuring live synchronization, combined scrollspy/focus tracking, direct jump with automatic expansion, and a quick *"Save"* button).
1. **Core Metadata & Service Center Restriction:**
   * Assign title, description, target CI type (e.g., `application`), and use the checkbox matrix to select the **eligible lead Service Centers** (*if exactly 1 Service Center is selected, it is automatically preselected on the request*).
   * Configure a **completion distribution list** (users, roles, groups, positions) that is automatically notified upon final approval.
2. **Intake Questionnaire & Governance Schema:**
   * Configure the request intake fields as well as the **governance form schema** for the 3 mandatory roles (*Business Owner*, *Functional Admin*, *Technical Owner*).
3. **Visible Triage Stage (`stage_0_triage`) & Multi-Stage Review Gates:**
   * **Stage 0 (Triage)** is directly visible and freely customizable inside the designer (including 1-click restoration of the default triage schema).
   * Create any number of **review stages** with parallel **domain gates** (e.g., *Enterprise Architecture*, *Information Security / CISO*, *Data Protection / DPO*, *Works Council*, *Purchasing & Licensing*, *Technical Testing*, *Business Integration Testing*).
4. **Advanced Gate Configuration:**
   * **Assignee:** Fixed role, group, position, or user, or dynamically resolved from governance roles (`governance:business_owner`, `governance:functional_admin`, `governance:technical_owner`, `lead_service_center`).
   * **Quorum & Dual Control (4-Eyes Principle):** Number of required approvals (`required_approvals_count`, e.g., `2` for dual-control approval with self-approval lock).
   * **Combined Activation & Auto-Approve Conditions:** AND/OR rule groups (`match: all` / `any`) based on intake fields (`intake.cloud_hosting == 'ja'`) **or outcomes of prior gates** (`gate.architecture.risk_level == 'high'` with automatic *Deferred Evaluation*).
   * **Mandatory Document Categories (`required_document_categories`):** Enforces the presence of specific document categories (e.g., `avv`, `toms`) before the gate can be approved.
   * **Gate Net SLA:** Target turnaround time in business hours (`sla_target_hours`) and warning threshold (`sla_warning_hours`).
5. **Go-Live Transition Configuration (`transition_config`):**
   * Control per blueprint which target objects may be created during go-live and which are checked by default (*Create CMDB CI*, *Create Contract / SAM Pool*, *Create IRM Entitlements*, *Create Change Request*).

### 2.2 Centralized PDF Dossier Governance (`/admin/app-procurement/blueprints?tab=pdf`)
Under **Service Configuration → Procurement Configuration → Compliance PDF** (`/admin/app-procurement/blueprints?tab=pdf`, alias `/admin/settings?tab=procurement`), you define the system-wide uniform **document title**, **subtitle / organizational unit**, and **footer text** for the generated PDF Compliance Dossier. The dossier always contains all 10 review, QA, and correspondence chapters without gaps (including a compact email overview and a SHA-256 integrity seal).

### 2.3 Email Integration & Template for Vendor Replies (`/admin/mail`)
Outbound emails sent from procurement records automatically use the configured Service Center mailbox (`MailCenterProfile` / `MailAccount`). Inbound replies referencing `[APP#YYYY-MM-DD-XXXX]` (or matched via `In-Reply-To`/`References`) are automatically linked via `cli/cron_mail_ingest.php` (Microsoft Graph and IMAP) — even when the Ticketing module is disabled. In the **Templates** tab under `/admin/mail`, you can also customize the notification email for incoming procurement messages (`procurement.email_received`) globally or per Service Center. For confidential Service Centers, an additional sender and thread verification protects against unauthorized access.

---

## 3. RBAC Permission Matrix

| Permission Slug | Description | Default Roles |
| :--- | :--- | :--- |
| `procurement.create` / `procurement.view` | Submit procurement requests (`APP#`) and view own/participating records | All roles |
| `procurement.triage` | Perform Stage 0 triage and designate governance roles | `agent`, `teamlead`, `admin` |
| `procurement.gate.review` | Review assigned domain and testing gates, submit clarification queries, and vote | `approver`, `agent`, `teamlead`, `admin` |
| `procurement.gate.assign` | Assign reviewers to gates or add ad-hoc gates at runtime | `teamlead`, `admin` |
| `procurement.email.send` | Send, reply to, and forward emails directly from procurement records, maintain vendor contacts, and control vendor SLA pauses | `agent`, `approver`, `teamlead`, `admin` |
| `procurement.transition` | Execute the 1-Click Go-Live Transition (CMDB, SAM, IRM, Change) | `asset_manager`, `teamlead`, `admin` |
| `procurement.reporting` | Use the Process Management & SLA Dashboard (`/app-procurement/reporting`) including per-reviewer timing metrics and CSV export | `teamlead`, `revisor`, `admin` |
| `procurement.blueprints.manage` | Design and manage process blueprints under `/admin/procurement-blueprints` | `admin` |

---

## 4. CLI Workers, Cron Jobs & Automation

| CLI Script | Recommended Interval | Purpose & Behavior |
| :--- | :--- | :--- |
| `cli/cron_procurement_sla_check.php` | Every 15 minutes | Calculates net business-hours SLAs for all active review gates (excluding paused clarification periods `clarification_needed`) and dispatches two-tier escalation emails (warning & SLA breach). |
| `cli/cron_mail_queue.php` | Every minute | Sends gate activations, clarification notifications, direct vendor emails, approval/rejection notices, and completion distribution emails. |
| `cli/cron_mail_ingest.php` | Every 1–5 minutes | Polls configured mailboxes (Microsoft Graph & IMAP), matches replies containing `[APP#YYYY-MM-DD-XXXX]` or thread headers to the procurement record, imports attachments as vendor documents, and automatically ends active vendor SLA pauses. |

---

## 5. Operations, Audit Logging & Troubleshooting

* **End-to-End Governance Audit Trail:** Every blueprint change, stage transition, individual vote in a quorum gate, clarification loop, LIFO reopening, uploaded test screenshot (with SHA-256 hash), and Go-Live Transition is recorded immutably in `audit_logs`.
* **Troubleshooting – A conditional gate in Stage 2 is not activated:**  
  Inspect the gate's condition rule group in the Blueprint Designer. If the condition references a field from a Stage 1 gate (`gate.<key>.<field>`), *Deferred Evaluation* evaluates and starts that gate at the exact moment Stage 1 is fully completed.
