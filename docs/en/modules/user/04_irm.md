# Module Manual (User): 04. Identity & Rights Management (IRM / IGA)

> **Version:** 1.6.1  
> **Target Audience:** Requester, Approver (Managers & Business Owners), Agent, Teamlead, Auditor (Revisor), Administrator  
> **Scope:** Operational use of system module `SystemModule::IRM` (`irm`)  
> **Related Documents:** [Admin Manual: IRM](../admin/04_irm.md) · [User Manual](../../USER_MANUAL.md)

---

## 1. Module Overview & Routes

The **Identity & Rights Management (`irm`)** module provides a full-featured Identity Governance & Administration (IGA) system inside ServiceAnker. It links **organizational positions** to **application-specific target permission blueprints**, orchestrates the multi-stage request and approval workflow (`IRM#`), automates JML (*Joiner, Mover, Leaver*) lifecycle processes, reconciles real target-system exports (target-vs-actual reconciliation), and supports regular **recertification campaigns** compliant with ISO 27001 / BAIT / VAIT.

| Functional Area | URL Path | Responsible Controller | Primary Target Audience |
| :--- | :--- | :--- | :--- |
| **Request Permissions (Self-Service)** | `/irm/request` | `AccessRequestController` | Requester, Agent, Teamlead |
| **My Active Permissions & Requests** | `/irm/my-access` | `AccessRequestController` | All Users |
| **Team Permissions (Managers)** | `/irm/team-access` | `AccessRequestController` | Approver (Managers), Teamlead |
| **Entitlement Catalog & Target Blueprints** | `/irm/entitlements` | `EntitlementController` | Agent, Teamlead, Approver, Auditor (Revisor) |
| **Provisioning Connectors (Webhooks & ServiceAnker)** | `/irm/entitlements/connectors` | `ProvisioningConnectorController` | Teamlead, Auditor (Read-Only), Admin |
| **Organizational Positions & Hierarchy** | `/irm/positions` | `PositionController` | Teamlead, Approver, Auditor (Revisor), Admin |
| **Target System Import & Reconciliation** | `/irm/actual-entitlements` | `TargetSystemImportController` | Agent, Teamlead, Auditor (Revisor), Admin |
| **Recertification Campaigns (Access Review)** | `/irm/certification` | `CertificationController` | Approver, Teamlead, Auditor (Revisor), Admin |
| **Provisioning Queue (Fulfillment)** | `/irm/queue` | `ProvisioningQueueController` | Agent, Teamlead, Admin |

---

## 2. Concepts, Data Model & Status Lifecycle

### 2.1 Position-Based Target Blueprint vs. Individual Request
* **Organizational Position (`OrgPosition`):** Every position in the org chart (e.g., *Senior Accounts Payable Specialist*) has a reporting manager position and a defined **Target Permission Profile** (baseline rights automatically granted to every holder of that position).
* **Application Entitlement (`Entitlement`):** An individual permission within a target system / CMDB application CI (e.g., *SAP FI – Release Payment Run*) with a criticality rating (*Low*, *Medium*, *High*, *Critical*) and optional Dual Control (4-Eyes Principle) / SoD (*Segregation of Duties*) flag.
* **Permission Origin:**
  * `role_based` (Derived from the target blueprint of the assigned organizational position)
  * `direct_request` (Individually requested and approved additional permission `IRM#YYYY-MM-DD-SeqNo`).

### 2.2 The 2-Stage Approval & Provisioning Workflow

```mermaid
stateDiagram-v2
    [*] --> pending_manager : Request submitted (IRM#)
    pending_manager --> pending_owner : Stage 1 (Line Manager) approved
    pending_manager --> rejected : Manager rejected
    pending_owner --> approved : Stage 2 (Business Owner / Data Owner) approved
    pending_owner --> rejected : Business Owner rejected
    approved --> provisioning : Queued for provisioning
    provisioning --> active : Provisioned automatically (LDAP/SCIM) or manually
    active --> revoked : Revoked (Position change / Expiration / Recertification)
```

---

## 3. Step-by-Step Workflows by Role

### 3.1 For End Users (Requesters): Viewing & Requesting Permissions
1. **Review Your Own Access (`/irm/my-access`):**
   * View all permissions currently assigned to you with full transparency (separated into position-based target blueprints and individual requests) along with their expiration dates.
2. **Request a New Permission (`/irm/request`):**
   * First select the **Access Recipient** (an organizational position or an individual person for a special entitlement).
   * Then choose **Application / System** (only systems with active entitlements are listed; already fully covered applications appear disabled) and the **Requested Entitlement / Role** (available rights appear at the top, while rights already in the blueprint, active, or pending appear separated and disabled below; expired and revoked rights remain selectable).
   * Choose the **Validity Period** (*Permanent* or *Temporary until cutoff date*) and enter the **Business Justification** (plus the separate exception justification for individual special entitlements).
   * Click **Submit Access Request**. You receive a tracking number in the format `IRM#YYYY-MM-DD-SeqNo`.

### 3.2 For Managers & Business Owners (Approvers): Reviewing Requests & Recertifying Access
1. **Two-Stage Request Approval (`/irm/team-access` or `/orders`):**
   * **Stage 1 (Line Manager):** Verifies organizational necessity for the employee.
   * **Stage 2 (Application Business Owner / Data Owner):** Reviews criticality, license availability, and any potential Segregation of Duties (SoD) conflicts.
2. **Use the Team Overview (`/irm/team-access`):**
   * As a manager, you see at a glance which team members hold which permissions and can revoke permissions that are no longer needed at any time by clicking **Request Revocation**.
3. **Complete a Recertification Campaign & Use Schedule Planning (`/irm/certification`):**
   * Open an active campaign in the **Campaigns** tab (e.g., *"Recertification ERP System (H1/2026)"*), including origin badges indicating whether it was triggered automatically by a schedule or manually.
   * Decide on each listed entitlement individually or in bulk: **Confirm (Still Required)** or **Revoke** (with a mandatory comment for override reviews). During a Target-Target review (or Phase 1 of a two-phase Combined campaign), you can directly record missing target rights via **Capture Target Entitlement** (position blueprint or individual exception, document-only or with provisioning) or add new CI catalog entitlements; for systems with no target rights, you can confirm **Zero-Target** with a mandatory justification.
   * In two-phase **Combined campaigns (`Target-Target + Target-Actual`)**, once Phase 1 is complete you explicitly advance to Phase 2 (*Target-Actual*) against the target system snapshot: Phase 1 is archived read-only, confirmed compliant rights are adopted automatically, and if zero open deviations remain the campaign completes immediately.
   * Upon revocation, ServiceAnker automatically generates a deprovisioning task in the queue; once a campaign is fully completed (for Combined campaigns after Phase 2), any configured recertification schedule automatically advances to the next fixed calendar due date without drift.
   * In the **Recertification Schedules** tab (`/irm/certification?tab=schedules`) and directly on every application's CMDB detail page (`/cmdb/{id}`), you can view the compliance status of relevant systems (*Yes & Unchecked* for the *Access Control System* classification), classify systems as *Yes / Unchecked / No*, configure intervals (quarterly, semi-annual, annual) and campaign types (*Target-Target*, *Target-Actual*, *Combined*) for your own applications as business owner, launch due campaigns in one click, and export the planning table to CSV.

### 3.3 For Access Managers & IT Agents: Provisioning & Target-Actual Reconciliation
1. **Work Through the Provisioning Queue (`/irm/queue`):**
   * While LDAP / Active Directory groups and configured application webhooks are processed automatically by the background worker, manual target-system tasks (access *Grant* or *Revoke*) generate a service request ticket linked directly inside `/irm/queue` for the access manager.
   * If an automatic job fails, you can either re-run it via **Retry** or convert it into a linked manual work ticket via **Convert to Manual**.
2. **Import & Reconcile Actual Target System Data (`/irm/actual-entitlements`):**
   * Upload a current permission export (CSV) from the target system; existing column mapping templates can be edited at any time under `/irm/actual-entitlements/templates`.
   * ServiceAnker immediately computes the **Delta between Target (IRM) and Actual (Target System)**:
     * **Shadow Permissions (Orphaned / Unapproved):** Present in the target system without a valid IRM approval → create a revocation task in 1 click or retroactively document authorization.
     * **Missing Permissions (Missing in Target):** Approved in IRM but not yet configured in the target system → trigger follow-up provisioning.

---

## 4. Module Integrations, SLAs & Notifications

* **Self-Service Orders & Requests (`15_self_service_orders`):** All IRM requests, pending approvals, and provisioning tasks are also consolidated in the streamlined orders view under `/orders`.
* **CMDB (`03_cmdb`) & Application Procurement (`13_app_procurement`):** Every entitlement is linked to its corresponding application CI in the CMDB. When a newly procured application goes live, initial entitlements can be created directly in IRM.
* **JML Lifecycle (`/irm/positions` & `cron_irm_lifecycle.php`):** Onboarding (*Joiner*), position transfers (*Mover*), ending individual secondary assignments, and departures (*Leaver*) are recorded directly via position management under `/irm/positions`. ServiceAnker immediately calculates the entitlement delta, revokes obsolete position rights or all rights (including direct exceptions) on departure, and revokes expired temporary permissions on schedule via `cron_irm_lifecycle.php`.

---

## 5. Best Practices & Frequently Asked Questions (FAQ)

* **Why should I maintain permissions in position target blueprints rather than via individual requests?**  
  Permissions defined in a position's target blueprint (`/irm/positions`) are automatically granted upon onboarding or department transfers and automatically revoked when changing positions — eliminating manual individual requests and preventing *Privilege Creep*.
* **What happens if the IRM module is disabled, yet organizational positions are still needed for Application Procurement?**  
  In that case, ServiceAnker automatically provides a lightweight fallback management view for organizational positions under `/admin/settings?tab=positions`.
* **Can I approve my own access request if I am also the Data Owner?**  
  No. The technical Dual Control (4-Eyes Principle) blocks any self-approval; in this case, your deputy or the next higher authority must make the decision.
