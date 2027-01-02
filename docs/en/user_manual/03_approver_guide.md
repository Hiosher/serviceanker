# ServiceAnker – Approver & Manager Guide (Approver / CAB)

> **Version:** 1.8.0  
> **Target Audience:** Line Managers, Cost Center & Budget Owners, Change Advisory Board (CAB) Members & IRM Reviewers  
> **Scope:** Service Request Approvals, RFC Approvals in the CAB, Permission Recertification & Deputy Rules  
> **Related Documents:** [User Manual (Complete Reference)](../USER_MANUAL.md) · [Module Manual: Change Management](../modules/user/02_change_management.md) · [Module Manual: IRM](../modules/user/04_irm.md) · [Module Manual: Application Procurement](../modules/user/13_app_procurement.md)

---

## Table of Contents

1. [Roles & Responsibilities in the Approval Process](#1-roles--responsibilities-in-the-approval-process)
2. [Approving Service Requests & Orders](#2-approving-service-requests--orders)
    - 2.1 [Email Notification with Direct Link](#21-email-notification-with-direct-link)
    - 2.2 [Decision in the Web Portal (including Central Approval Hub, Ad-hoc Approvals & Multi-Eye Quorum)](#22-decision-in-the-web-portal-including-central-approval-hub-ad-hoc-approvals--multi-eye-quorum)
    - 2.3 [Rejection with Mandatory Justification](#23-rejection-with-mandatory-justification)
3. [Change Advisory Board (CAB): Approving Changes](#3-change-advisory-board-cab-approving-changes)
    - 3.1 [Review Criteria for CAB Members](#31-review-criteria-for-cab-members)
    - 3.2 [Voting & Decision Workflow](#32-voting--decision-workflow)
    - 3.3 [Collision Check in the Change Calendar](#33-collision-check-in-the-change-calendar)
4. [Permission Recertification (IRM Campaigns)](#4-permission-recertification-irm-campaigns)
    - 4.1 [Background: Periodic Audit Review & Target-vs-Actual Reconciliation](#41-background-periodic-audit-review--target-vs-actual-reconciliation)
    - 4.2 [Structured Campaign View](#42-structured-campaign-view)
    - 4.3 [Decision-Making (Single-Action)](#43-decision-making-single-action)
    - 4.4 [Correcting Decisions During Active Campaigns](#44-correcting-decisions-during-active-campaigns)
    - 4.5 [Audit-Proof Completion](#45-audit-proof-completion)
5. [Personal Deputy Rules (Vacation & Absences)](#5-personal-deputy-rules-vacation--absences)
6. [Frequently Asked Questions for Approvers](#6-frequently-asked-questions-for-approvers)

---

## 1. Roles & Responsibilities in the Approval Process

ServiceAnker enforces strict ITIL and compliance requirements based on **Dual Control (4-Eyes Principle)**:
* **Strict Assignment Binding:** Approvals for Tickets/Service Requests, Changes (CAB), Application Procurement review gates, and IRM recertifications may regularly only be decided by the explicitly assigned users, groups, roles, organizational positions, or their active deputies. Administrators cannot blanket-approve unassigned records either. Only roles explicitly granted the Dual-Control-protected `approval.override` privilege may submit an override decision with a **mandatory justification** in justified exceptions (explicitly tagged as *"Override Approval (Privilege)"* in both the UI and Audit Log, counting as a single vote in multi-eye quorums).
* **No Self-Approvals:** A requester can never approve their own Service Request, Change, access request, or recertification item—even with the override privilege.
* **Transparent Audit Trail:** Every approval and rejection is logged tamper-proof in the Audit Log with timestamp, user ID, and justification.
* **Timely Decisions:** Pending approvals block downstream fulfillment steps (such as procurement or rollout)—prompt review ensures smooth business operations.

---

## 2. Approving Service Requests & Orders

As a line manager or cost center owner, requests are routed to you whenever an employee orders a paid or approval-gated service (e.g., a new smartphone, software license, or hardware upgrade).

### 2.1 Email Notification with Direct Link
* When a request arrives, you automatically receive a formatted email notification.
* The email contains:
  * Name and department of the requester
  * Service description and estimated cost
  * Requester's business justification
  * A secure direct link to the record in the portal.

### 2.2 Decision in the Web Portal (including Central Approval Hub, Ad-hoc Approvals & Multi-Eye Quorum)
1. Use the permanent **"My Approvals"** menu item (`/orders?tab=approvals`) under *Overview* or your Approver Dashboard (`/`) to access all pending approvals bundled across modules in a single view (Tickets & Service Requests, Changes/CAB, Application Procurement review gates, four-eyes Vulnerability exceptions, and active IRM recertification campaigns—including your active deputy delegations). Alternatively, open individual tickets directly via the email deep link or the **"Pending Approvals"** filter on `/tickets`.
2. At the top of the ticket, the **personal focus banner** directs you straight to your pending decision; the approval section displays both workflow approvals and **ad-hoc approvals** (including live quorum progress `X / Y votes` and the vote log).
3. Review the ticket history including internal notes and attachments. Under the four-eyes principle, you cannot vote on tickets you submitted yourself or approvals you requested yourself.
4. Click **"Approve"**. For single approvals, or once the required multi-eye quorum is reached, the status transitions to *Approved*, allowing the support team to proceed and close the ticket.

### 2.3 Rejection with Mandatory Justification
* If the request is unjustified or exceeds budget, click **"Reject"**.
* **Mandatory Justification:** The system strictly requires entering a reason for rejection.
* The requester automatically receives a notification containing your justification, and the ticket is closed or cancelled.

---

## 3. Change Advisory Board (CAB): Approving Changes

The **Change Advisory Board (CAB)** is the central governance body for evaluating risk-bearing IT changes (`/changes`, `ChangeController`).

### 3.1 Review Criteria for CAB Members
Before approving a Normal Change, members evaluate the following core questions:
* **Business Justification:** What value does the change deliver, and what risk exists if it is not performed?
* **Risk & Impact Analysis:** Which systems, business units, or customer services could potentially be affected?
* **Maintenance Window:** Is the planned rollout window scheduled outside core business hours?
* **Rollback & Contingency Plan:** Is there a proven fallback plan to revert the change if implementation fails?
* **Test Evidence:** Has the change been successfully verified in a test or staging environment?

### 3.2 Voting & Decision Workflow
1. Open the **Change Management** section (`/changes`, `ChangeController`).
2. Select the **"Pending CAB Approval"** filter and open the corresponding Change Request (`/tickets/{id}`).
3. In the approval section, submit your vote (*Approve* or *Reject*) along with optional conditions or constraints (`POST /tickets/{id}/approvals/decide` or phase progression via `POST /tickets/{id}/change-phase`).
4. Once the required CAB quorum is reached, the Change automatically advances to *Scheduled (`scheduled`)* / *Ready for Implementation*.

### 3.3 Collision Check in the Change Calendar
* Switch to the **Change Calendar** (`/changes/calendar`) to detect scheduling overlaps with other infrastructure work.
* Concurrent changes targeting the same network or server segments (or freeze windows) are visually highlighted in the calendar.

---

## 4. Permission Recertification (IRM Campaigns)

Managers and IT auditors are required to periodically review the system permissions of employees reporting to them (`/irm/certification`, `CertificationController`).

### 4.1 Background: Periodic Audit Review & Target-vs-Actual Reconciliation
* **Security & Compliance:** Prevents privilege creep and unauthorized accounts belonging to departed employees (Orphan Accounts).
* **Target-vs-Actual Reconciliation:** The system compares target permissions defined in the authorization blueprint against actual snapshots imported from target systems (`/irm/actual-entitlements`, `TargetSystemImportController`, e.g., Active Directory or SAP).

### 4.2 Structured Campaign View
1. Open **Identity & Rights → Recertification** (`/irm/certification`) and select your active campaign (`/irm/certification/{id}`).
2. Permissions are clearly grouped into categories:
   * **Privileged & Admin Permissions:** Elevated access requiring heightened scrutiny.
   * **Standard Rights:** Role-based baseline permissions.
   * **Unauthorized Privilege Creep (Rogue Accounts):** Entitlements discovered in the target system without a business request.
   * **Orphaned Accounts (Orphans):** Accounts without an active employee association.

### 4.3 Decision-Making (Single-Action)
For each entry, make an unambiguous decision:
* **"Confirm":** The permission is legitimately required for the business role and is renewed for the next review cycle.
* **"Revoke" / "Clean Up / Delete":** The permission is flagged for immediate deprovisioning. A remediation task is automatically generated for IT Operations.
* **"Legitimize":** For unauthorized privilege creep, the access can be retroactively approved as a documented exception by specifying a justification and expiration date.

### 4.4 Correcting Decisions During Active Campaigns
* As long as a campaign remains active, accidental clicks can be corrected at any time.
* Using the **"Reopen for Review"** button, a previously decided item can be reset to *Pending*.

### 4.5 Audit-Proof Completion
* Once all items are decided or the campaign end date is reached, the campaign is closed in read-only mode.
* A detailed audit report can be downloaded as PDF/CSV for internal and external auditors.

---

## 5. Personal Deputy Rules (Vacation & Absences)

To ensure approvals are not stalled during your vacation or illness:
1. Open **Profile → Deputies** (`/profile/deputies`, `ProfileDeputyController`).
2. Click **"Add Deputy"**.
3. Select the covering colleague and enter a start and end date.
4. During that timeframe, your deputy can approve or reject all requests addressed to you personally or via your IRM position across Tickets/Service Requests, Changes/CAB, Application Procurement review gates, and IRM recertification campaigns with full authority. Group, role, and Service Center assignments remain pool-based without transitive deputy inheritance. The Audit Log transparently records every deputy action (e.g., *"Approved by John Doe acting as deputy for Jane Smith"*).

---

## 6. Frequently Asked Questions for Approvers

### What happens if I accidentally reject an approval?
**Answer:** For compliance reasons, a rejection takes effect immediately and closes the approval record. The requester must submit a new request, or an administrator can manually adjust the ticket status if warranted.

### Can I complete approvals on my smartphone?
**Answer:** Yes, the ServiceAnker interface is fully responsive. You can make decisions directly on your mobile device using the link in the notification email.

### Why can I not approve a review gate in Application Procurement yet?
**Answer:** Check the gate card in the procurement dossier (`/app-procurement/{id}`) to see whether **mandatory evidence documents (`required_document_categories`)** (e.g., *DPA*, *TOMs*, or *Quote*) or **mandatory test cases** are configured for your gate. Missing required documents are highlighted directly on the gate with the `missing` badge and must be uploaded to the dossier before approval can be granted.
