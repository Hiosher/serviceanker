# Module Manual (User): 01. Incident & Request Management (Ticketing)

> **Version:** 1.8.1  
> **Target Audience:** Requester, Agent, Teamlead, Approver, Auditor (Revisor)  
> **Scope:** Operational use of system module `SystemModule::TICKETING` (`ticketing`)  
> **Related Documents:** [Admin Manual: Ticketing](../admin/01_ticketing.md) · [User Manual](../../USER_MANUAL.md)

---

## 1. Module Overview & Routes

The **Incident & Request Management (`ticketing`)** module is the operational heart of the IT and Enterprise Service Desk in ServiceAnker. It draws a strict distinction between **Incidents** for restoring disrupted services as quickly as possible and **Service Requests** for the standardized fulfillment of new offerings from the Service Catalog — including dynamic forms, parallel DAG workflows, net SLA monitoring, and bidirectional email communication.

| Functional Area | URL Path | Responsible Controller | Primary Target Audience |
| :--- | :--- | :--- | :--- |
| **Ticket Overview & Queues** | `/tickets` | `TicketController` | Requester, Agent, Teamlead, Auditor (Revisor) |
| **Report Incident** | `/tickets/create-incident` | `TicketController` | Requester, Agent |
| **Submit Service Request (Catalog)** | `/tickets/create-request` | `TicketController` | Requester, Agent |
| **Ticket Detail View & Processing** | `/tickets/{id}` | `TicketController` | Requester, Agent, Teamlead, Approver |
| **Status Transitions, Assignment, Reclassification & Transfer** | `/tickets/{id}/status`, `/tickets/{id}/assign`, `/tickets/{id}/reclassify`, `/tickets/{id}/transfer` | `TicketController` | Agent, Teamlead, Requester (Reopen/Close) |
| **Comments, Email Reply & Attachments** | `/tickets/{id}/comments`, `/tickets/{id}/email`, `/tickets/attachments/{id}` | `TicketController` | Requester, Agent, Teamlead |
| **Subtasks & Links** | `/tickets/{id}/subtasks`, `/tickets/{id}/link` | `TicketController` | Agent, Teamlead |
| **Real-Time Collision Detection (Locking)** | `/api/tickets/{id}/heartbeat` | `CollisionController` | Agent, Teamlead |

---

## 2. Concepts, Data Model & Status Lifecycle

### 2.1 Ticket Types & Numbering Scheme
* **Incident (`INC#YYYY-MM-DD-SeqNo`):** Unplanned interruption or quality degradation of an IT service. Priority (`P1 Critical` to `P4 Low`) is automatically calculated from **Impact** × **Urgency**.
* **Service Request (`SRQ#YYYY-MM-DD-SeqNo`):** Standardized order from the Service Catalog (e.g., hardware, software, facility access) based on configured form and workflow templates.

### 2.2 The ITIL Ticket Lifecycle (`TicketStatus`)
Depending on the system configuration (`/admin/settings?tab=transitions`), the platform operates in strict **ITIL Mode** or **Custom / Practical Mode**:

```mermaid
stateDiagram-v2
    [*] --> new : Ticket created
    new --> in_progress : Claimed / Assigned
    in_progress --> pending_customer : Question to requester (SLA paused)
    in_progress --> pending_vendor : Waiting on vendor (SLA paused)
    in_progress --> pending_approval : Approval requested (SLA paused)
    pending_customer --> in_progress : Requester replies (Auto-Resume)
    pending_vendor --> in_progress : Verified thread contact replies
    pending_approval --> in_progress : Approved
    pending_approval --> rejected : Rejected
    in_progress --> resolved : Solution documented
    resolved --> closed : Solution confirmed (Requester/Auto)
    resolved --> in_progress : Reopened (by Requester)
```

### 2.3 Net SLA Times & Clock Pausing
* **First Response Time** and **Resolution Time** count exclusively within the business hours of the responsible Service Center (excluding weekends and regional public holidays).
* **Automatic SLA Pause:** Whenever a ticket is in `pending_customer`, `pending_vendor`, or `pending_approval` status — or when a linked CMDB asset is inside an active maintenance window — the SLA clock pauses down to the exact second. Inbound emails from unknown third parties on non-confidential Service Centers are stored strictly as internal notes and attachments without changing status or triggering notifications; in `pending_vendor`, only actively contacted thread participants or requesters automatically resume the ticket.
* **SLA-Exempt Templates (`is_sla_exempt`):** Specific catalog templates can be marked as SLA-exempt by an Administrator and display the badge *"No SLA Target (SLA disabled)"* in the sidebar.

---

## 3. Step-by-Step Workflows by Role

### 3.1 For End Users (Requesters): Reporting Incidents & Ordering Services
1. **Report an Incident (`/tickets/create-incident`):**
   * The creation form follows the same **two-column layout** as the ticket detail view: on the left, the guided 3-step intake leads through **Step 1 (Intake Area)**, **Step 2 (optional Incident Template, data-minimized Device/Application picker & live routing banner with explicit required Service Center choice when ≥ 2 centers exist and no required Category)**, and **Step 3 (Subject with *Smart-Search Ticket Deflection* & Description supporting `Ctrl+V` screenshot paste)**; in the sticky right sidebar are the collapsible cards **Requester & Co-Requesters**, **Classification**, **Linked Devices / Systems (CMDB)**, and **Attachments**.
   * If a suggested Knowledge Base article solves your issue, click **"Problem solved (no ticket needed)"**. Otherwise, complete the description, answer the two objective questions right below in Step 3 (**"Who is affected?"** and **"Can you continue working?"**, intentionally preselected at their lowest levels for conscious escalation — the **Classification** card on the right mirrors Impact, Urgency, and Priority live), optionally specify another user (*On Behalf Of*) or up to 20 **Co-Requesters** in **Requester & Co-Requesters** (when permitted by the target Service Center), attach files under **Attachments**, and click **Report Incident** in the sticky footer bar. Inside the opened ticket, your original submission details (both answers, intake area, template, selected device / application, and your location at submission time) appear immutably below the description under **"Submitted Intake Details"**; for linked devices, agents also see any configured **2nd-level Service Center** on the ticket detail page and in the transfer panel.
2. **Submit a Service Request (`/tickets/create-request`):**
   * Choose the desired offering from the Service Catalog.
   * In the matching two-column form, fill out **Subject**, **Justification** (also supporting `Ctrl+V` screenshot paste), and—when defined—the separate **Additional Information** card directly below on the left (including any CMDB asset selection and conditionally required fields). On the right, manage **Requester & Co-Requesters** (when permitted by the Service Center and template), **Classification**, and **Attachments** in the exact same positions, then submit via the sticky footer bar.
3. **Answer Follow-Up Questions, Manage Co-Requesters & Confirm Resolution (`/tickets/{id}`):**
   * If your ticket is in *Waiting for Reply* status, both primary requesters and active co-requesters can post a comment or reply directly via email — automatically transitioning the ticket back to *In Progress*.
   * In the ticket list, co-requested tickets appear in **"My Tickets"** (with *Co-Requester* / *On Behalf Of* badges) and under the **"Co-Requested"** quick filter. Primary requesters manage co-requesters on open tickets in the **"Requesters & Co-Requesters"** sidebar card; co-requesters can remove themselves anytime via **"Leave Ticket"**.
   * Once the ticket is *Resolved*, click **"Confirm Solution & Close"** or post a public portal/email reply to automatically reopen it (whenever permitted by the requester transition matrix). If no reply is received by the displayed scheduled auto-close date, the ticket is closed automatically (optionally preceded by a reminder email to all active requesters); agents can permanently pause automatic closure on individual tickets when required.

### 3.2 For Agents & Teamleads: Efficient Ticket Handling
1. **Use Queues, Column-Header Filters & Custom Columns (`/tickets`):**
   * Search via the unified search field in the top-left toolbar (shortcut `/`), filter in one click directly inside the column headers (*Service Center*, *Type*, *Priority*, *Status* incl. *All Open* / *SLA Paused*, *Assignee*), and switch view tabs (**"Action Required"** with *Customer Reply* badge and due follow-ups; future follow-ups are snoozed until due), **"Unread"** with blue dot, **"Waiting for Reply"**, **"Follow-ups"** (*Mine & unassigned* / *All in service center*, plus optional *"Hide scheduled"* toggle), **"Collaborations"**, and **"Pending Approvals"**).
   * Click **"Columns"** in the table header to toggle optional columns (including *Follow-up* and *Created*) and reorder columns via Drag & Drop or Up/Down buttons, saved per user account. The KPI bar strictly reflects the tickets visible to you (including any selected Service Center).
2. **Claim Tickets, Schedule Follow-ups, Use Sticky Sidebar & Observe Collision Protection (`/tickets/{id}`):**
   * Click **"Assign to Me"** directly on the right side of the single-row Sticky Action Bar at the bottom, or open the respective drawer panel via **"Follow-up"**, **"Assign"**, **"Collaborate"**, **"Approval"**, **"Switch Center"**, or **"Macro"**. Follow-ups (strictly internal, never visible to requesters) can be scheduled with date/time, business-day quick presets, and an internal note directly from the drawer, during waiting status changes, when sending ticket emails, or via bulk actions and macros; once due, they resurface with a banner, dashboard pill, sidebar badge, and one-time email reminder (with optional silent resume to *In Progress* and auto-resolve on incoming replies).
   * The right sidebar (*SLA Deadlines* with status and compact SLA badge, *Collaborators & Input*, *Classification*, consolidated *Escalation & Links* card, *Attachments*) follows along as you scroll down long threads.
   * If a colleague is already viewing/editing the same ticket or it has been updated in the meantime, the yellow or red warning banner (*Agent Collision Detection*) stays pinned at the top of the viewport while scrolling.
3. **Communication: Public, Internal & Email Threading:**
   * **Public Comment:** Visible to the requester in the portal and sent via notification.
   * **Internal Note:** Visible only to support staff (ideal for technical handoffs).
   * **Send / Reply / Forward Email:** Use the **Reply** (`Re:`) or **Forward** (`Fwd:`) buttons directly on an inbound email in the ticket history to correspond with the requester or external third parties (e.g., vendor support) using the official Service Center email address. When emailing the *Requester*, active co-requesters are automatically prefilled into `CC` (and automatically cleared when switching to *External Third Party* to prevent accidental leaks).
4. **Co-Requesters & Primary Requester, Collaborations, Ad-hoc Approvals, Subtasks & Service Center Transfer:**
   * **Requesters & Co-Requesters:** Inside the **"Requesters & Co-Requesters"** sidebar card, manage up to 20 active co-requesters (requiring explicit confirmation in confidential Service Centers) and **change the primary requester** on open tickets (optionally keeping the previous primary requester as a co-requester). Primary requester, creator, and co-requesters remain strictly barred from approvals and internal collaborations on the same ticket (four-eyes & anti-leak).
   * **Collaborators & Input:** Click **"Collaborate"** to invite people (including domain experts), groups, organizational positions, or another Service Center for internal input without giving up ownership. Collaborators can post internal notes and mark their input completed; open collaborations do not block ticket closure.
   * **Ad-hoc Approvals:** Click **"Approval"** to request runtime approvals from individuals (including deputies), the requester's supervisor, organizational positions, or groups (with optional multi-eye quorum). While an approval is pending, resolving or closing the ticket is blocked; open requests can be cancelled with a mandatory reason.
   * **Subtasks, Reclassification & Transfer:** Create **Subtasks** in the right-hand sidebar and check them off step by step. If an outage was mistakenly submitted as a Service Request (`SRQ#`) or a request as an Incident (`INC#`), convert the record in place via **"Reclassify"** (`ticket.reclassify`) — the previous number stays permanently valid as a **number alias** (preserving inbound emails, search, and `/tickets/ref/{number}`), original catalog custom fields remain visible read-only, and **"Escalation & Links"** also offers single-step Major Incident / Problem escalation on Service Requests alongside linked Change Requests (`CHG#`). If an item permanently belongs in a different domain (e.g., from *IT* to *HR*), click **"Switch Center"** in the footer bar, choose the target Service Center, and provide a handoff note. If the ticket has active co-requesters and the target center is confidential or restricted, explicitly choose whether to remove them (default) or keep them.

### 3.3 For Approvers: Deciding on Approval Steps
1. Open the ticket via the email deep link, the *Open Collaborations & Approvals* dashboard card, or the **"Pending Approvals"** ticket filter.
2. Review the request details, quorum progress (`X / Y votes`), and any deputy indicators using the personal focus banner at the top and the approval section.
3. Enter an optional comment (a justification is mandatory when rejecting) and click **Approve** or **Reject** (a rejection acts as an immediate veto even in multi-eye quorums).

---

## 4. Module Integrations, SLAs & Notifications

* **CMDB & SACM (`03_cmdb`):** Tickets can be linked to 1..n Configuration Items. During active Changes or maintenance windows on an asset, the ticket SLA pauses automatically.
* **Problem Management (`09_problem_management`):** Recurring Incidents can be linked to a Problem (`PRB#`); workarounds and Problem resolutions can be pushed to all linked Incidents in a single click.
* **Major Incidents (`10_major_incidents`):** Critical P1 disruptions can be escalated to a Major Incident directly from the ticket and coordinated in the Live War Room.
* **Canned Responses & 1-Click Macros (`11_canned_responses_macros`):** Press `/` in the comment editor to insert Canned Responses, or run 1-Click Macros from the footer bar.
* **AI Assistant (`08_ai_assistant`):** Supports Agents on demand with a 3-point summary of long ticket histories, triage recommendations, email reply drafts, and Knowledge Base article draft generation from resolved tickets.

---

## 5. Best Practices & Frequently Asked Questions (FAQ)

* **Why is the "Resolved" status grayed out or rejected?**  
  Check two conditions: First, all open **Subtasks** and active workflow steps must be completed. Second, transitioning to *Resolved* requires a meaningful **Resolution Summary**.
* **Why does a ticket automatically switch from "Waiting for Reply" to "In Progress"?**  
  As soon as the requester submits a comment in the portal or replies to a ticket email, ServiceAnker automatically reactivates the ticket, restarts the net SLA clock, and sets the **"Customer Reply"** badge.
* **How do I expand all older messages in very long tickets?**  
  By default, ServiceAnker collapses older timeline entries to save space and focuses on the latest message. Click **"Expand All"** above the timeline to read the entire history continuously.
