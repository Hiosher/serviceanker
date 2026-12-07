# User Module Manual: 13. Application Procurement & Software Onboarding

> **System Module:** `SystemModule::APP_PROCUREMENT` (`app_procurement`)  
> **Target Audience:** Requester, Agent, Teamlead, Approver (Triage, Architecture, InfoSec, Data Protection, Works Council, Purchasing), Asset Manager, Auditor  
> **Corresponding Admin Manual:** [`docs/en/modules/admin/13_app_procurement.md`](../admin/13_app_procurement.md)  
> **Complete Reference:** [`docs/en/USER_MANUAL.md`](../../USER_MANUAL.md)

---

## 1. Module Overview & Routes

The **Application Procurement & Software Onboarding (`app_procurement`)** module orchestrates the legally, security-, and architecture-compliant introduction of business applications, cloud/SaaS services, and software products (`APP#`). It guides Requesters and interdisciplinary review bodies (Service Center Triage, Enterprise Architecture, Information Security / InfoSec, Data Protection / DPO, Works / Staff Council, Purchasing, and Technical & Functional QA) through a multi-stage governance workflow — all the way to a 1-click Go-Live Transition and a cryptographically sealed **PDF Compliance Dossier**.

| Feature Area | URL Path | Responsible Controller | Primary Target Audience |
| :--- | :--- | :--- | :--- |
| **Procurement Overview & My Review Focus** | `/app-procurement` | `AppProcurementController` | Requester, Agent, Approver, Teamlead, Auditor |
| **Submit New Procurement Request (`APP#`)** | `/app-procurement/create` | `AppProcurementController` | Requester, Agent, Teamlead |
| **Progressive Procurement Dossier & Review Gates** | `/app-procurement/{id}` | `AppProcurementController` | Requester, Agent, Approver, Auditor |
| **Gate Review, Clarifications & Voting** | `/app-procurement/{id}/gates/{gateId}/*` | `AppProcurementController` | Approver (Departmental Reviewer), Teamlead |
| **Test & QA Matrix (Screenshots, Delegation)** | `/app-procurement/{id}/tests/*` | `AppProcurementController` | Agent (Technical Test), Requester (Functional Test) |
| **Re-Apply from Rejected Request** | `/app-procurement/{id}/restart` | `AppProcurementController` | Requester, Agent |
| **1-Click Go-Live Transition (CMDB/SAM/IRM)** | `/app-procurement/{id}/transition` | `AppProcurementController` | Agent, Asset Manager, Teamlead |
| **Export Standardized PDF Dossier** | `/app-procurement/{id}/dossier` | `AppProcurementController` | All Participants, Auditor, Administrator |
| **Process Management & SLA Reporting** | `/app-procurement/reporting` | `ProcurementReportingController` | Teamlead, Process Manager, Auditor, Administrator |
| **Blueprint Drill-Down Analysis (Per Review Gate)** | `/app-procurement/reporting/blueprint/{id}` | `ProcurementReportingController` | Teamlead, Process Manager, Auditor, Administrator |

---

## 2. Concepts, Data Model & Status Lifecycle

### 2.1 The 3 Mandatory Governance Roles
Every application being onboarded requires clear assignment of three responsible roles no later than triage completion:
1. **Business Owner (Business Lead / Organizational Unit):** Holds overall business and budgetary responsibility for operating the software.
2. **Functional Admin (Application Administrator):** Supports the application functionally in day-to-day operations (e.g., user setup and master data maintenance inside the application).
3. **Technical Owner (Technical Lead):** Responsible for operations, hosting, interfaces, patch management, and technical integration within the Service Center.

### 2.2 Multi-Stage Governance Lifecycle & Progressive Dossier Layout

```mermaid
stateDiagram-v2
    [*] --> draft : Draft created (APP#)
    draft --> stage_0_triage : Request submitted (Triage & duplicate check)
    stage_0_triage --> in_review : Triage approved (Departmental review gates start)
    in_review --> clarification_needed : Reviewer requests clarification (Gate SLA paused)
    clarification_needed --> in_review : Requester answers clarification request
    in_review --> testing : Departmental gates passed (QA & testing phase starts)
    testing --> approved : Technical & functional tests succeeded
    in_review --> rejected : Gate rejection (Veto)
    rejected --> draft : 1-click re-application with data carryover
    approved --> transitioned : 1-click Go-Live Transition (CMDB / SAM / IRM / RFC)
```

* **Progressive Dossier & Right Split-Screen Sidebar:**
  * The main area always keeps your personal reviewer cockpit (**"My Review Focus"**) and the **currently active stage** front and center.
  * Via the collapsible **right-hand Procurement Dossier (split-screen sidebar)**, you have side-by-side access while filling out your review checklist to **3 tabs**: *1. Request & Intake*, *2. Completed Stages (incl. LIFO reopening)*, and *3. Attachments & Operating Conditions*.

---

## 3. Step-by-Step Workflows by Role

### 3.1 For Requesters: Requesting Software, Answering Clarifications & Documenting Functional Tests
1. **Submit a request (`/app-procurement/create`):**
   * Select the matching **Process Blueprint** (e.g., *SaaS / Cloud Application* or *On-Premises Business Application*) and the **lead Service Center**.
   * Enter the application name, vendor (optionally including vendor contact person and vendor email address), and business purpose. Pay attention to the **Live CMDB Duplicate Check**: if the system indicates that comparable software already exists, first check whether shared use is possible.
   * Complete the intake questionnaire, upload available vendor documents (quote, service description, TOMs, DPA) — optionally assisted by **AI Document Analysis** — and submit the request.
2. **Respond to reviewer clarifications (`clarification_needed`):**
   * When a departmental reviewer (e.g., Data Protection or InfoSec) asks a clarification question, you receive an email with a direct link (`#gate-{id}`).
   * While waiting for your input, the SLA for that review gate is paused. Answer the question in the communication stream and upload any requested evidence to immediately reactivate the gate.
3. **Document functional integration & acceptance testing:**
   * During the testing stage, record the verified business functions in the structured **Test Case Matrix**, attach evidence screenshots directly from the clipboard (**`Ctrl + V`**) or via drag-and-drop, and grant functional sign-off (*Note:* You can also delegate individual test gates to a colleague via the modal dialog if needed).
4. **In case of rejection: Start a 1-click re-application:**
   * If a request was rejected, click **"Create New Request Based on This One"** to copy all intake data and general attachments into a new draft and specifically remediate the flagged findings.

### 3.2 For Triage Agents & Departmental Reviewers (Approvers: Architecture, InfoSec, DPO, Works Council, Purchasing)
1. **Stage 0 – Triage & completing Governance Roles:**
   * The lead Service Center verifies completeness, sets the target Configuration Item (CI) type, and formally assigns the *Business Owner*, *Functional Admin*, and *Technical Owner*.
2. **Review parallel & conditional departmental gates (`/app-procurement/{id}`):**
   * Click your assigned gate in the **"My Review Focus"** banner at the top.
   * Open the **Procurement Dossier** on the right (split screen) to inspect vendor documents or results from prior stages in parallel.
   * Complete the gate-specific **review checklist**, verify that all required **mandatory document categories** (e.g., *DPA* for the Data Protection gate) are present, and record binding **Operating Conditions (Conditions)** if necessary.
   * Decide: **Approve**, **Approve with Conditions**, **Request Clarification from Requester** (pauses the gate SLA), or **Reject**.
   * *Quorum & Dual Control (4-Eyes Principle):* If a gate requires multiple votes (`required_approvals_count > 1`), each individual vote is logged until the quorum is reached.
3. **Direct email communication with vendors (`#procurement-emails`):**
   * Using the **"Email Communication"** card, email the vendor, Requester, or external parties directly from the procurement dossier via the Service Center mailbox (with optional association to your review gate and optional **"Pending Vendor" net SLA pause**).
   * Replies containing `[APP#YYYY-MM-DD-XXXX]` in the subject line or sent via the mail client's Reply function are automatically filed in the dossier's email history, resume any active vendor wait pause, import attached PDF/vendor documents automatically into the document pool (including text extraction), and notify you by email.
   * Every message provides 1-click **"Reply"** and **"Forward"** actions. The correspondence is transparently visible to all participants of the dossier.
4. **LIFO reopening of completed stages:**
   * If a completed stage needs correction, the **most recently completed stage (Last-In-First-Out)** can be reopened from the *Completed Stages* tab with a mandatory justification.

### 3.3 For Service Centers & Asset Managers: 1-Click Go-Live Transition & PDF Dossier
1. **Execute Go-Live Transition (`/app-procurement/{id}/transition`):**
   * Once all departmental and testing gates have been passed (`approved`), click **"Execute Go-Live Transition"**.
   * Depending on the blueprint configuration, ServiceAnker creates the following in a single transaction:
     * the production **CMDB Configuration Item (CI)** (including transfer of all 3 governance roles and operating conditions),
     * the **Contract and SAM License Pool entry**,
     * initial **IRM permissions**, and
     * a linked **Rollout Change (RFC)**.
2. **Download standardized PDF Compliance Dossier (`/app-procurement/{id}/pdf`):**
   * Generates a complete, 10-section audit and compliance document (including all gate votes, operating conditions, test screenshots, SLA chronology, a compact summary table of email correspondence, and a cryptographic **SHA-256 integrity seal**).

---

## 4. Module Integrations, SLAs & Notifications

* **Procurement SLAs & Escalation Engine:** Each review gate has its own net SLA target times (yellow warning and red escalation via `cron_procurement_sla_check.php`). Requester wait times during clarification loops are tracked separately and fairly.
* **Process Reporting (`/app-procurement/reporting` & `/app-procurement/reporting/blueprint/{id}`):** Provides Process Managers, Teamleads, and Auditors with detailed lead-time analyses per blueprint (including drill-down into the chronological review-gate analysis of every gate in a process template) as well as a dedicated bottleneck view (**"Bottlenecks by Review Gate"** lists exclusively review gates with at least one overdue instance `overdue_count > 0`) including CSV export.

---

## 5. Best Practices & Frequently Asked Questions (FAQ)

* **Why is the Approve button disabled in my departmental review gate or test gate?**  
  In departmental review gates, the system validates that every required field in the gate questionnaire has been completed and that all **mandatory document categories** required for that gate (e.g., *Security Concept / TOMs*) have been uploaded. In **test gates**, an automatic approval lock also applies as long as at least one documented test case still has the status *Failed (`failed`)* or *Open*.
* **Can departmental reviewers see the personal names of overdue reviewers from other departments in the waiting-time overview?**  
  No. For data protection and co-determination compliance, the transparency banner for departmental reviewers only displays aggregated gate dwell times at the functional level (without naming individuals); the detailed breakdown is restricted to the lead Service Center and process reporting (`procurement.reporting`).
