# Module Manual (User): 01. Incident & Request Management (Ticketing)

> **Version:** 1.1.0  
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
| **Status Transitions, Assignment & Transfer** | `/tickets/{id}/status`, `/tickets/{id}/assign`, `/tickets/{id}/transfer` | `TicketController` | Agent, Teamlead, Requester (Reopen/Close) |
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
    pending_vendor --> in_progress : Vendor response received
    pending_approval --> in_progress : Approved
    pending_approval --> rejected : Rejected
    in_progress --> resolved : Solution documented
    resolved --> closed : Solution confirmed (Requester/Auto)
    resolved --> in_progress : Reopened
```

### 2.3 Net SLA Times & Clock Pausing
* **First Response Time** and **Resolution Time** count exclusively within the business hours of the responsible Service Center (excluding weekends and regional public holidays).
* **Automatic SLA Pause:** Whenever a ticket is in `pending_customer`, `pending_vendor`, or `pending_approval` status — or when a linked CMDB asset is inside an active maintenance window — the SLA clock pauses down to the exact second.
* **SLA-Exempt Templates (`is_sla_exempt`):** Specific catalog templates can be marked as SLA-exempt by an Administrator and display the badge *"No SLA Target (SLA disabled)"* in the sidebar.

---

## 3. Step-by-Step Workflows by Role

### 3.1 For End Users (Requesters): Reporting Incidents & Ordering Services
1. **Report an Incident (`/tickets/create-incident`):**
   * Select the responsible **Service Center** and **Category**.
   * Enter a **Title**. Review the automatically displayed Knowledge Base suggestions (*Smart-Search Ticket Deflection*). If an article solves your issue, click **"Problem solved (no ticket needed)"**.
   * Otherwise, add a description, choose *Impact* and *Urgency*, optionally attach files, and click **Submit Incident**.
2. **Submit a Service Request (`/tickets/create-request`):**
   * Choose the desired offering from the Service Catalog.
   * Complete the dynamic custom fields (including any CMDB asset selection or conditionally required fields) and submit the request.
3. **Answer Follow-Up Questions & Confirm Resolution (`/tickets/{id}`):**
   * If your ticket is in *Waiting for Reply* status, post a comment or reply directly via email — this automatically transitions the ticket back to *In Progress*.
   * Once the ticket is *Resolved*, click **"Confirm Solution & Close"** or, if the issue persists, click **"Problem still persists (Reopen)"**.

### 3.2 For Agents & Teamleads: Efficient Ticket Handling
1. **Use Queues, Column-Header Filters & Custom Columns (`/tickets`):**
   * Search via the unified search field in the top-left toolbar (shortcut `/`), filter in one click directly inside the column headers (*Service Center*, *Type*, *Priority*, *Status* incl. *All Open* / *SLA Paused*, *Assignee*), and switch view tabs (**"Action Required"** with *Customer Reply* badge, **"Unread"** with blue dot, or **"Waiting for Reply"**).
   * Click **"Columns"** in the table header to toggle optional columns (including *Created*) and reorder columns via Drag & Drop or Up/Down buttons, saved per user account. The KPI bar strictly reflects the tickets visible to you (including any selected Service Center).
2. **Claim Tickets & Observe Collision Protection (`/tickets/{id}`):**
   * Click **"Assign to Me"** in the Sticky Action Bar at the bottom of the screen.
   * If a colleague is already viewing or editing the same ticket, a yellow warning banner (*Agent Collision Detection*) alerts you in real time.
3. **Communication: Public, Internal & Email Threading:**
   * **Public Comment:** Visible to the requester in the portal and sent via notification.
   * **Internal Note:** Visible only to support staff (ideal for technical handoffs).
   * **Send / Reply / Forward Email:** Use the **Reply** (`Re:`) or **Forward** (`Fwd:`) buttons directly on an inbound email in the ticket history to correspond with the requester or external third parties (e.g., vendor support) using the official Service Center email address.
4. **Subtasks & Service Center Transfer:**
   * Create **Subtasks** in the right-hand sidebar and check them off step by step (*Important:* A ticket cannot be resolved until all mandatory subtasks are completed).
   * If an item belongs in a different domain (e.g., from *IT* to *HR*), click **"Transfer"** in the footer bar, choose the target Service Center, and provide a handoff note.

### 3.3 For Approvers: Deciding on Approval Steps
1. Open the ticket via the email deep link or the *My Open Approvals* dashboard widget.
2. Review the request details in the top approval banner (and, if acting as a deputy, verify the notice indicating which Approver you are representing).
3. Enter an optional comment (a justification is mandatory when rejecting) and click **Approve** or **Reject**.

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
