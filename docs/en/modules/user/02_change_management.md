# Module Manual (User): 02. Enterprise Change Management (ECM)

> **Version:** 1.2.0  
> **Target Audience:** Agent, Teamlead, Approver (CAB), Asset Manager, Auditor (Revisor)  
> **Scope:** Operational use of system module `SystemModule::CHANGE_MANAGEMENT` (`change_management`)  
> **Related Documents:** [Admin Manual: Change Management](../admin/02_change_management.md) · [User Manual](../../USER_MANUAL.md)

---

## 1. Module Overview & Routes

The **Enterprise Change Management (`change_management`)** module governs the controlled, low-risk planning, assessment, approval, and execution of Changes across IT infrastructure, applications, and services in accordance with ITIL v4 (*Change Enablement*). It supports multiple Change models, multi-stage CAB (Change Advisory Board) voting, a visual Change Calendar with real-time conflict detection, and automated publishing of maintenance windows to the Status Page.

| Functional Area | URL Path | Responsible Controller | Primary Target Audience |
| :--- | :--- | :--- | :--- |
| **Change Overview (RFC List)** | `/changes` | `ChangeController` | Agent, Teamlead, Approver, Auditor (Revisor) |
| **Change Calendar & Maintenance Windows** | `/changes/calendar` | `ChangeController` | Agent, Teamlead, Approver, Auditor (Revisor) |
| **Create New Request for Change (RFC)** | `/changes/create` | `ChangeController` | Agent, Teamlead |
| **Change Detail View & Phase Control** | `/changes/{id}` | `ChangeController` | Agent, Teamlead, Approver, Auditor (Revisor) |
| **CAB Voting (Approve / Reject)** | `/changes/{id}/vote` | `ChangeController` | Approver (CAB), Teamlead |
| **Advance Phase & Document PIR** | `/changes/{id}/advance`, `/changes/{id}/pir` | `ChangeController` | Agent, Teamlead |
| **Real-Time Conflict Detection (API)** | `/api/changes/conflicts` | `ChangeApiController` | Agent, Teamlead, Approver |

---

## 2. Concepts, Data Model & Status Lifecycle

### 2.1 Change Classifications & Deployment Targets
Every Request for Change (`CHG#YYYY-MM-DD-SeqNo`) is classified by risk profile and Change scope:
* **Standard Change (Pre-Approved):** Low-risk, recurring routine Change based on an approved template — bypasses manual CAB voting.
* **Normal Change:** Regular Change (e.g., software release, database upgrade, firewall rule set) requiring formal risk assessment and approval by the **Change Advisory Board (CAB)**.
* **Emergency Change (Emergency Patch):** Urgent Change to resolve a critical Major Incident or acute security vulnerability via an accelerated fast-track procedure (ECAB).
* **Target Scope (CIs vs. Deployment Type):** A Change can be assigned either to specific **CMDB Assets** (e.g., `srv-erp-01`) or to a broader **Deployment Type** (e.g., *Microsoft Intune Rollout*, *Active Directory GPO*, *CI/CD Cloud Pipeline*).

### 2.2 The 7-Phase Change Lifecycle (`ChangePhase`)

```mermaid
stateDiagram-v2
    [*] --> draft : RFC created
    draft --> assessment : Submit for review
    assessment --> cab_approval : Risk assessment completed
    assessment --> scheduled : Standard Change (Auto-Approval)
    cab_approval --> scheduled : CAB quorum reached
    cab_approval --> rejected : CAB veto / Rejection
    scheduled --> implementation : Maintenance window started
    implementation --> pir : Rollout / Rollback finished
    pir --> closed : PIR documented & closed
```

1. **Draft (`draft`):** Preparation of the implementation plan, backout/rollback plan, and time window.
2. **Assessment (`assessment`):** Technical evaluation of dependencies, blast radius, and schedule conflicts.
3. **CAB Approval (`cab_approval`):** Formal voting by designated CAB members (or their deputies).
4. **Scheduled (`scheduled`):** Approved and firmly booked on the Change Calendar.
5. **Implementation (`implementation`):** Active execution during the maintenance window.
6. **Review / PIR (`pir`):** *Post-Implementation Review* — verification that the Change objective was achieved without side effects.
7. **Closed (`closed`):** Archived in an audit-proof state.

---

## 3. Step-by-Step Workflows by Role

### 3.1 For Agents & Change Submitters (Agents & Teamleads): Creating & Executing an RFC
1. **Submit a Request for Change (`/changes/create`):**
   * Optionally choose a **Change Template**, select the **Change Type** (*Standard*, *Normal*, *Emergency*), and pick the Change category (*Release*, *Update*, *Maintenance*, *Emergency Patch*).
   * Define the planned **Start and End Time Window** (`scheduled_start`, `scheduled_end`).
   * Select the affected **CMDB Assets** or the **Deployment Type**.
   * **Mandatory Quality Assurance Fields:** Clearly document the **Implementation Plan**, **Risk & Impact Analysis**, and **Rollback/Backout Plan** (detailing how the prior state will be restored within the maintenance window if deployment fails).
2. **Review Conflict Checks in the Change Calendar (`/changes/calendar`):**
   * While selecting your schedule, ServiceAnker automatically checks whether other Changes overlap on the same CMDB assets, dependent downstream systems, or a configured *Change Freeze* period, and displays conflict warnings immediately.
3. **Implementation & Post-Implementation Review (`/changes/{id}`):**
   * At the start of the maintenance window, transition the Change to **Implementation (`implementation`)**.
   * Once work completes, advance to **Review (`pir`)**, select the outcome (*Successful*, *Successful with Follow-Up*, or *Failed / Rolled Back*), document your findings, and close the Change (`closed`).

### 3.2 For CAB Members & Approvers: Reviewing & Voting on Changes
1. Open the Change via your approval overview or email link (`/changes/{id}`).
2. Review in particular:
   * Is the **Rollback Plan** realistic and thoroughly documented?
   * Does the **SACM Topology / Blast-Radius Analysis** reveal critical dependent business services?
   * Are there any overlapping maintenance activities in the **Change Calendar**?
3. Cast your vote (**Approve** or **Reject**) in the **CAB Voting** panel along with a clear rationale. A justified rejection (veto) halts the Change and flags it for revision.

---

## 4. Module Integrations, SLAs & Notifications

* **Status Page & Maintenance Windows (`07_status_page`):** When scheduling a Change, you can enable *"Publish maintenance window on Status Page"*. During the active window, net SLAs on affected tickets pause automatically.
* **CMDB & SACM (`03_cmdb`):** Approved Changes can automatically write planned attribute updates (e.g., new operating system or release version) back into the CMDB and capture a new SACM baseline upon completion (and sync them via outbound write-back to external CMDBs such as i-doit). When the CMDB module is disabled, Changes remain fully usable via configurable Deployment Types.
* **Vulnerability Management (`16_vulnerability_management`):** On the Change detail view (`/changes/{id}`), linked vulnerability findings (`VUL#`) and patch campaigns (`VCMP#`) are displayed according to your permissions and Service Center scope. When a Change completes successfully, linked findings automatically move to *Pending Verification (Re-Scan)*.
* **Problem Management (`09_problem_management`) & Application Procurement (`13_app_procurement`):** A pre-filled RFC can be generated directly from a completed Root Cause Analysis (Known Error) or an approved Application Procurement request.
* **Standalone Operation & Optional Ticket Linking:** Change Management runs completely independently of the Ticketing module. When Ticketing is also enabled, Incidents or Service Requests can optionally be loosely linked to a Change. You can also send emails directly from the Change detail page (`/changes/{id}`), with replies automatically matched back to the Change via its `[CHG#...]` number. End users can submit their own change requests through published Change templates and track their status under `/orders`.

---

## 5. Best Practices & Frequently Asked Questions (FAQ)

* **When should an Emergency Change be selected?**  
  Exclusively for acute P1 Major Incidents or critical zero-day vulnerabilities where waiting for the standard CAB cycle would cause immediate business harm. Even for an Emergency Change, full documentation in the PIR is mandatory afterwards.
* **Why can't I advance a Change to the "CAB Approval" phase?**  
  For Normal Changes, ServiceAnker verifies prior to the phase transition that a **Rollback Plan**, an **Implementation Plan**, and a valid **Execution Time Window** have been provided.
* **What happens when a conflict warning appears in the Change Calendar?**  
  A conflict warning does not hard-block saving, but it prominently flags the overlap for both the submitter and all CAB reviewers so maintenance windows can be staggered or coordinated.
