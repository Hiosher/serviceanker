# ServiceAnker – Ticket Agent & Support Team Guide (Desk & Agents)

> **Version:** 1.6.2  
> **Target Audience:** First- & Second-Level Support (Agents), Service Desk Dispatchers, Teamleads & IT Staff  
> **Scope:** Ticket Processing, Assignment & Status Management, SLA Management, Communication, Macros & AI Assistance  
> **Related Documents:** [User Manual (Complete Reference)](../USER_MANUAL.md) · [Module Manual: Ticketing](../modules/user/01_ticketing.md) · [Module Manual: Canned Responses & Macros](../modules/user/11_canned_responses_macros.md) · [End-User & Requester Guide](01_requester_guide.md)

---

## Table of Contents

1. [Ticket Queues, Activity Tracking & Ticket Overview Ergonomics](#1-ticket-queues-activity-tracking--ticket-overview-ergonomics)
2. [Claiming Tickets & Managing Assignments](#2-claiming-tickets--managing-assignments)
3. [The ITIL Ticket Lifecycle, Status Transitions & Role Permissions](#3-the-itil-ticket-lifecycle-status-transitions--role-permissions)
    - 3.1 [Status Transition Diagram](#31-status-transition-diagram)
    - 3.2 [Allowed Status Transitions by Role and Mode (ITIL vs. Pragmatic / Custom)](#32-allowed-status-transitions-by-role-and-mode-itil-vs-pragmatic--custom)
    - 3.3 [Required Fields & Conditions for Status Changes](#33-required-fields--conditions-for-status-changes)
    - 3.4 [Automatic Status Transitions Triggered by Side Actions](#34-automatic-status-transitions-triggered-by-side-actions)
    - 3.5 [Complete Ticket Permission Matrix by Role (RBAC)](#35-complete-ticket-permission-matrix-by-role-rbac)
4. [Ergonomic Sticky Action Bar & Collapsible Sidebar](#4-ergonomic-sticky-action-bar--collapsible-sidebar)
5. [Net SLA Deadlines & Automatic Pausing](#5-net-sla-deadlines--automatic-pausing)
6. [Public Comments vs. Internal Notes](#6-public-comments-vs-internal-notes)
7. [Timeline Ergonomics: Collapsible Entries & Focus on the Latest Message](#7-timeline-ergonomics-collapsible-entries--focus-on-the-latest-message)
8. [Sending, Replying to & Forwarding Emails Directly from a Ticket](#8-sending-replying-to--forwarding-emails-directly-from-a-ticket)
9. [Agent Collision Detection](#9-agent-collision-detection)
10. [Completing & Managing Subtasks](#10-completing--managing-subtasks)
11. [Linking Master/Child Tickets & Workarounds](#11-linking-masterchild-tickets--workarounds)
12. [Transferring Tickets Between Service Centers & Reclassifying Tickets](#12-transferring-tickets-between-service-centers--reclassifying-tickets)
13. [Canned Responses & 1-Click Action Macros](#13-canned-responses--1-click-action-macros)
14. [Authoring Knowledge Base Articles & Known Errors](#14-authoring-knowledge-base-articles--known-errors)
15. [AI Assistance Features in Daily Agent Workflows (Human-in-the-Loop)](#15-ai-assistance-features-in-daily-agent-workflows-human-in-the-loop)
16. [Frequently Asked Questions & Troubleshooting for Agents](#16-frequently-asked-questions--troubleshooting-for-agents)

---

## 1. Ticket Queues, Activity Tracking & Ticket Overview Ergonomics

In the ticket overview (`/tickets`, `TicketController`), agents always have full transparency into current activity and pending responses:

* **Unified Search Input in the Top-Left Toolbar (with Search History & Session Persistence):**
  * Directly in the top-left page toolbar, one unified search field searches by ticket number, subject, or description (press `Enter` to submit).
  * **Session Persistence & History:** The last entered search term stays active across your working session; recent queries are suggested automatically.
  * **Quick Reset & Shortcut:** Clicking the `×` button inside the search field or dismissing the search chip clears the search immediately. Pressing `/` focuses the ticket search input (`Ctrl + K` remains reserved for the global Spotlight search).
* **Visibility-Aware KPI Bar with Exact 1-Click Drill-Down:**
  * The single-row KPI bar (*Total Tickets*, *Open Incidents*, *Open Requests*, *SLA Paused*) strictly counts tickets within your visible scope (assigned Service Centers or the currently selected Service Center).
  * Each metric is clickable and filters the table to the exact ticket count shown on the tile.
* **1-Click Column-Header Filters & Active Filter Chips:**
  * Click the filter icon directly in the column headers to filter in a single click by **Service Center** (when assigned to more than one center), **Type**, **Priority**, **Status** (including *All Open* and *SLA Paused* groups), and **Assignee** (*All*, *Assigned to Me*, *Unassigned*, or specific colleagues).
  * Active filters are shown as individually dismissible chips below the table header (with **"Reset all"**) — even if the filtered column is currently hidden.
* **Customizable Columns (Visibility & Ordering):**
  * Click **"Columns"** on the right side of the table header to toggle optional columns (including the optional *Created* column; *Number* and *Subject* remain required) and change column order via **Drag & Drop** or **Up/Down buttons**. Settings are saved to your user account and can be restored anytime with **"Reset"**.
* **Sortable Column Headers (Click-to-Sort):**
  * Column headers (*Number*, *Priority*, *Status & Activity*, *Due*, *Created*, *Updated*) can be sorted ascending or descending with a single click.
* **Full-Row Click Target & Visual SLA Urgency Strip:**
  * Clicking anywhere on a table row opens the ticket directly (accessible via keyboard navigation).
  * A 3.5px color indicator strip along the left edge of each row immediately signals urgency (Red = SLA breached / Emergency, Yellow/Orange = SLA warning / Paused).
* **Default Sorting by Latest Activity (`updated_at`):** Tickets with recent changes, new customer replies, or internal updates automatically appear at the top.
* **Activity Quick Filters (View Tabs with Session Persistence):**
  * **Persistent View Selection:** Your chosen view (*All Tickets*, *Action Required*, *Waiting for Reply*, *Unread*) in the table header persists throughout your working session—for example, when you open and work on a ticket and then return to the list.
  * **All Tickets:** Complete backlog of your visible scope (clears any view filter).
  * **Action Required:** Highlights all tickets with a new customer response, unread updates, or a **due follow-up**. Tickets with a future scheduled follow-up are snoozed from this view until due.
  * **Waiting for Reply:** Shows tickets in *"Pending Customer"* or *"Pending Vendor"* status where the ball is currently with the requester or third party.
  * **Unread:** Filters for tickets with updates you have not yet viewed since your last visit.
  * **Follow-ups:** Displays all due and scheduled internal follow-ups (*Mine & unassigned* or *All in service center* for team leads and vacation coverage). In the ticket view, you can create, snooze, or complete follow-ups via the footer drawer (*"Follow-up"*), the sidebar card, directly during waiting status transitions, when sending an email, or via bulk actions and macros. When due, a one-time email reminder is sent and waiting tickets can optionally resume silently to *In Progress* without emailing the requester.
* **Visual Reply & Unread Indicators:**
  * **Blue dot:** Marks tickets with new activity you have not yet opened.
  * **`Customer Reply` badge:** Immediately signals that the requester has responded to a follow-up question—ideal for spotting which paused tickets have new information.
  * **`Waiting for Reply` badge:** Signals that the ticket is waiting for input from the requester.

---

## 2. Claiming Tickets & Managing Assignments

* **Claim a ticket:** In the sticky quick-action bar at the bottom of the screen, one click on **"Assign to Me"** atomically assigns the ticket to your user account.
* **Reassign:** In the footer under *Assignment*, select the desired colleague and click **"Assign"**.
* **Switch Service Center:** Clicking **"Switch Center ▾"** in the footer opens the transfer panel. After selecting the target Service Center and entering a justification, the ticket is handed off to the responsible department.

---

## 3. The ITIL Ticket Lifecycle, Status Transitions & Role Permissions

ServiceAnker enforces the ticket lifecycle via [`TicketStateMachine`](../../../app/Services/TicketStateMachine.php). In **System Settings (`/admin/settings?tab=transitions`)**, administrators can configure whether the system enforces the **strict ITIL v4 ruleset (`itil`)** or uses **customizable status transitions (`custom`)** (such as the *Pragmatic / SMB preset*).

### 3.1 Status Transition Diagram

```mermaid
stateDiagram-v2
    [*] --> New: Ticket created
    New --> Assigned: Assigned to agent/group
    New --> InProgress: Direct work started
    Assigned --> InProgress: Work started
    InProgress --> PendingCustomer: Pending customer response (SLA paused)
    PendingCustomer --> InProgress: Customer replies
    InProgress --> PendingVendor: Pending vendor (SLA paused)
    PendingVendor --> InProgress: Vendor delivers
    InProgress --> Resolved: Resolution documented (required field!)
    Resolved --> Closed: Customer confirms / Auto-Close
    Resolved --> InProgress: Customer reopens
    Closed --> [*]
```

### 3.2 Allowed Status Transitions by Role and Mode (ITIL vs. Pragmatic / Custom)

[`TicketStateMachine`](../../../app/Services/TicketStateMachine.php) distinguishes four role groups for status transitions. Important: in day-to-day ticket operations, **Agent (`agent`)**, **Teamlead (`teamlead`)**, **Asset Manager (`asset_manager`)**, and **Administrator (`admin`)** share the same operational staff transition matrix (IT Staff).

| Current Status | IT Staff (`agent`, `teamlead`, `asset_manager`, `admin`)<br>**Mode: Strict ITIL Ruleset (`itil`)** | IT Staff (`agent`, `teamlead`, `asset_manager`, `admin`)<br>**Mode: Pragmatic / SMB Preset (`custom`)** | Requester / End User (`requester`)<br>*(own tickets only)* | Approver (`approver`) & Auditor (`revisor`) |
| :--- | :--- | :--- | :--- | :--- |
| **New (`new`)** | &rarr; `Assigned`<br>&rarr; `In Progress`<br>&rarr; `Resolved`<br>*(No direct transition to "Pending Customer" or "Closed")* | &rarr; `Assigned`<br>&rarr; `In Progress`<br>&rarr; `Pending Customer`<br>&rarr; `Pending Vendor`<br>&rarr; `Resolved`<br>&rarr; `Closed` | *No status change allowed* | *No status change allowed* |
| **Assigned (`assigned`)** | &rarr; `In Progress`<br>&rarr; `Pending Customer`<br>&rarr; `Pending Vendor`<br>&rarr; `Resolved` | &rarr; `New`<br>&rarr; `In Progress`<br>&rarr; `Pending Customer`<br>&rarr; `Pending Vendor`<br>&rarr; `Resolved`<br>&rarr; `Closed` | *No status change allowed* | *No status change allowed* |
| **In Progress (`in_progress`)** | &rarr; `Assigned`<br>&rarr; `Pending Customer`<br>&rarr; `Pending Vendor`<br>&rarr; `Resolved` | &rarr; `New`<br>&rarr; `Assigned`<br>&rarr; `Pending Customer`<br>&rarr; `Pending Vendor`<br>&rarr; `Resolved`<br>&rarr; `Closed` | *No status change allowed* | *No status change allowed* |
| **Pending Customer (`pending_customer`)** | &rarr; `In Progress`<br>&rarr; `Resolved`<br>&rarr; `Closed` *(e.g., after timeout)* | &rarr; `Assigned`<br>&rarr; `In Progress`<br>&rarr; `Pending Vendor`<br>&rarr; `Resolved`<br>&rarr; `Closed` | &rarr; `In Progress`<br>*(via response/reply)* | *No status change allowed* |
| **Pending Vendor (`pending_vendor`)** | &rarr; `In Progress`<br>&rarr; `Pending Customer`<br>&rarr; `Resolved` | &rarr; `Assigned`<br>&rarr; `In Progress`<br>&rarr; `Pending Customer`<br>&rarr; `Resolved`<br>&rarr; `Closed` | *No status change allowed* | *No status change allowed* |
| **Resolved (`resolved`)** | &rarr; `In Progress` *(Reopen)*<br>&rarr; `Closed` | &rarr; `In Progress` *(Reopen)*<br>&rarr; `Pending Customer`<br>&rarr; `Closed` | &rarr; `Closed` *(Confirm resolution)*<br>&rarr; `In Progress` *(Reopen)* | *No status change allowed* |
| **Closed (`closed`)** | **Final status** *(no further changes allowed)* | &rarr; `In Progress` *(reopening by IT Staff allowed)* | **Final status** *(optionally unlockable in custom mode)* | *No status change allowed* |

### 3.3 Required Fields & Conditions for Status Changes

Depending on the target status, [`TicketStateMachine`](../../../app/Services/TicketStateMachine.php) validates domain-specific required fields:

| Target Status / Transition | Default Condition / Required Field | Rationale |
| :--- | :--- | :--- |
| &rarr; **Resolved (`resolved`)** or **Closed (`closed`)** | **Resolution Summary (`resolution_summary`) is required** *(Exception: `resolved` &rarr; `closed`, since the resolution summary was already recorded)*. | Traceable documentation of the fix for requesters, the Knowledge Base, and auditors. |
| &rarr; **Pending Customer (`pending_customer`)** or **Pending Vendor (`pending_vendor`)** | **Comment / Follow-Up Question (`comment`) is required** | Explains what input or reply is being awaited, as the net SLA clock pauses in this status. |
| **Resolved (`resolved`) / Closed (`closed`)** &rarr; **Open Status (Reopen)** | **Comment (`comment`) is required** | Explains why the provided solution has not resolved the issue. In addition, `resolved_at` and `closed_at` are automatically cleared. |

> [!IMPORTANT]
> **Required Field on Resolution:**  
> Changing status to **Resolved** strictly requires filling in the **Resolution Summary** field by default. When you select *Resolved* in the sticky quick-action bar, the action drawer automatically opens so you can enter the resolution. In addition, all mandatory subtasks must be completed!

### 3.4 Automatic Status Transitions Triggered by Side Actions

To eliminate redundant manual work, ServiceAnker performs automatic status transitions during specific user interactions and waiting periods:
* **Requester reply, verified contacts, or inbound email:** When a ticket is in `pending_customer` (Pending Customer) or `resolved` (Resolved) status and the primary requester or an active co-requester posts a public portal comment or sends a verified inbound email reply, the ticket **automatically transitions back to `in_progress`** (for `resolved`, respecting the requester transition matrix; public portal comments by staff do not reopen a resolved ticket). In `pending_vendor` status, actively contacted outbound email recipients (`known contacts`) also automatically resume the ticket. Inbound emails from unknown third parties on non-confidential Service Centers are recorded strictly as internal notes (and internal attachments) without modifying status or triggering notifications; unauthorized or spoofed senders on confidential Service Centers are routed to the ingest quarantine. Any SLA pause only resumes for authorized replies.
* **Automatic closure of resolved tickets (`resolved` → `closed`):** Resolved tickets of enabled types are automatically closed with a public system comment once the waiting period configured under `/admin/transitions` expires (optionally preceded by a one-time warning email), provided no blocker is open (pending approvals, open collaborations, open subtasks, or open child tickets). Authorized agents can permanently exempt individual tickets directly on the ticket page using **"Pause automatic closure"**.
* **Initial assignment of a new ticket:** When a ticket in `new` status is assigned to an agent for the first time (e.g., via the *"Assign to Me"* button), its status automatically changes to `assigned` in strict ITIL mode (or directly to `in_progress` in pragmatic mode).

### 3.5 Complete Ticket Permission Matrix by Role (RBAC)

Authorization in ticket operations is governed by fine-grained permissions (a full reference of all **133 system permissions** across all 22 modules is available in [`docs/en/PERMISSIONS.md`](../PERMISSIONS.md)):

| Capability / Permission | Permission Key | Requester (`requester`) | Approver (`approver`) | Agent (`agent`) | Teamlead (`teamlead`) | Auditor (`revisor`) | Administrator (`admin`) |
| :--- | :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| **View own tickets** | `ticket.view.own` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| **View all tickets in Service Center / system** | `ticket.view.all` | ❌ | ✅ *(read-only)* | ✅ | ✅ | ✅ *(Read-Only)* | ✅ |
| **Report Incident / submit Service Request** | `ticket.create` | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| **Work on ticket & change status** | `ticket.work` | ⚠️ *(own reply / confirmation / reopen only)* | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Post public comment** | *(Requester or `ticket.work`)* | ✅ *(own)* | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Read & write internal notes** | `ticket.internal_note` | ❌ | ❌ | ✅ | ✅ | ✅ *(read-only)* | ✅ |
| **Send emails directly from ticket** | `ticket.email.send` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Self-assign ticket ("Assign to Me")** | `ticket.work` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Assign ticket to any agent** | `ticket.assign` | ❌ | ❌ | ❌ *(self-assignment only)* | ✅ | ❌ | ✅ |
| **Transfer ticket to another Service Center** | `ticket.transfer_center` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Reclassify ticket between Service Request and Incident** | `ticket.reclassify` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Manually override priority / SLA** | `sla.override` | ❌ | ❌ | ❌ | ✅ | ❌ | ✅ |
| **Declare / manage Major Incident** | `major_incident.declare` / `.manage` | ❌ | ❌ | ✅ *(contribute)* | ✅ | ❌ | ✅ |
| **Use Canned Responses & 1-Click Macros** | `canned_response.use` / `macro.use` | ❌ | ❌ | ✅ | ✅ | ❌ | ✅ |
| **Decide approvals (Approvals / CAB)** | `approval.decide` | ❌ | ✅ | ❌ | ✅ | ❌ | ✅ |
| **Configure status transition rules** | `system.settings` | ❌ | ❌ | ❌ | ❌ | ❌ | ✅ |

---

## 4. Ergonomic Sticky Action Bar & Collapsible Sidebar

To prevent excessive scrolling in long ticket timelines:
* **Persistent Quick-Action Footer (Sticky Action Bar):** Remains anchored to the bottom of the viewport while scrolling. Provides immediate access to **status changes**, **assignment** including the 1-click **"Assign to Me"** button, **reclassification**, and **Service Center transfer**.
* **Action Drawer for Follow-Up Details:** Clicking *"Details ▾"*—or automatically on status transitions with required fields (e.g., resolution summary for *Resolved* or pause justification)—opens a compact drawer above the footer for extended input and internal note options.
* **Collapsible Sidebar Cards:** Information cards in the right-hand sidebar (*Deadlines / SLA*, *Requesters & Co-Requesters*, *Subtasks*, *Classification*, *Major Incidents*, *Attachments*) are collapsed by default. Compact badges in each card header (e.g., SLA consumption in %, count of co-requesters, open subtasks, or attachments) provide instant orientation; clicking expands the card. Inside **Requesters & Co-Requesters**, you manage up to 20 active co-requesters (with explicit confirmation in confidential centers) and can switch the primary requester on open tickets (optionally keeping the previous primary requester as a co-requester); in the email composer, active co-requesters are automatically prefilled into `CC` when emailing the *Requester*, and transferring to a confidential or restricted center prompts an explicit remove-or-keep decision.

---

## 5. Net SLA Deadlines & Automatic Pausing

* The system calculates deadlines strictly according to the business hours defined in the SLA profile (e.g., Mon–Fri 08:00–17:00).
* **Automatic Pausing:** Setting the status to `pending_customer` or `pending_vendor` **stops** the SLA clock. The deadline is automatically extended by the duration of the pause.
* **Resumption:** As soon as the customer replies or you switch the status back to `in_progress`, the SLA clock resumes running.
* **SLA-Exempt Records:** If a ticket was created from a template with deadlines disabled, the record is **SLA-exempt** (`is_sla_exempt`). The Deadlines card in the sidebar neutrally displays *"No deadline agreed"*, and the ticket list shows a neutral dash `–` in the deadline column. No escalations or SLA warnings are triggered.
* **Optional SLA Reactivation & Team Lead Mandate:** Team leads holding the `sla.override` permission can override priority and deadlines with justification in Service Centers where they hold an active Team Lead mandate, and can check *"Enable deadlines & SLA for this ticket"* on SLA-exempt records to assign a regular SLA profile.
* **Targeted SLA Escalation:** On approaching or actual SLA breaches, ServiceAnker automatically notifies the active team leads of the ticket's responsible Service Center (honoring personal notification preferences).

---

## 6. Public Comments vs. Internal Notes

When adding a comment, you can choose its visibility mode:
* **Public Comment:** Visible to the customer in the portal and sent to the customer via email.
* **Internal Note (highlighted in yellow):** **Visible to support staff only!** Use internal notes for technical coordination with colleagues, vendor ticket references, or documenting intermediate troubleshooting steps.

---

## 7. Timeline Ergonomics: Collapsible Entries & Focus on the Latest Message

For maximum clarity in long conversation threads, the ticket timeline is built as a smart accordion:
* **Default View:** When opening a ticket, older timeline entries are collapsed by default. Only the **latest (most recent) entry** is expanded automatically so you can immediately see what was discussed last.
* **Compact Text Preview (Snippet):** Collapsed cards display a subtly truncated preview snippet of the message right in the header next to the sender, role, badge (*Public*, *Internal*, or *Email*), and timestamp.
* **Individual Expand & Collapse:** Clicking the header of any entry expands or collapses it.
* **Global "Expand All" / "Collapse All" Toggle:** Whenever there is more than one entry, a button in the timeline header lets you expand or minimize the entire thread with a single click.
* **Action Safety:** Clicking quick actions such as *Reply* or *Forward* directly triggers the corresponding email action without unintentionally toggling the card's collapsed state.

---

## 8. Sending, Replying to & Forwarding Emails Directly from a Ticket

Via the **"Email"** tab or the quick actions in the ticket timeline (`/tickets/{id}`):
* **Compose general email:** Send emails to the requester or external vendors from the authorized sender address of the responsible Service Center.
* **Reply to inbound emails:**
  * Click **"Reply"** on an inbound email in the timeline or in the initial ticket request box.
  * The system automatically switches to the email form, selects the appropriate recipient (requester or external third party), prepends `Re:` to the subject (preserving the ticket tag such as `[INC#2026-10-27-0001]`), and cleanly quotes the original email text with sender and timestamp header.
  * The cursor is placed right at the top of the message body, and RFC 5322 threading headers (`In-Reply-To`, `References`) seamlessly thread your reply in the recipient's email client.
* **Forward inbound emails:**
  * Click **"Forward"** to forward an email to colleagues or external partners (e.g., 2nd-level support, vendor technicians).
  * The system switches recipient mode to *External Recipient*, clears the address field so you can enter the target email address, prepends `Fwd:` to the subject, and inserts the full forwarding header.
* **Context Banner & Reset:** A notice banner above the form displays the active reply or forward context. Click *"Reset"* at any time to return the form to standard mode.
* **Sender Attribution in the Timeline:** Replies from the requester appear under their name with the `Requester` badge. If the inbound email address differs from the requester's (e.g., a reply from an external third party or vendor), the timeline entry is automatically labeled with the sender's display name (or email address) and the `External` badge. Outbound replies and forwards are logged explicitly in the timeline as `[Email Reply to ...]` and `[Email Forward to ...]`.

---

## 9. Agent Collision Detection

If two agents open the same ticket simultaneously in their browsers, a warning notice appears:
> *"Attention: Colleague John Doe is also currently viewing/editing this ticket."*
This prevents agents from accidentally duplicating work on the same incident or overwriting each other's changes.

---

## 10. Completing & Managing Subtasks

Complex tickets can include structured subtasks:
* Check off completed steps using the checkboxes.
* The ticket cannot be set to Resolved until all mandatory subtasks are completed.

---

## 11. Linking Master/Child Tickets & Workarounds

During major outages (e.g., a corporate network outage generating 50 identical user tickets):
1. Designate the primary ticket as the **Master Ticket**.
2. Link the remaining tickets as **Child Tickets**.
3. **Resolution Inheritance:** When the Master Ticket is resolved, all linked Child Tickets are automatically closed with the same resolution summary.
4. **Workarounds:** If a temporary workaround exists, it can be applied to all linked incidents with a single click.

---

## 12. Transferring Tickets Between Service Centers & Reclassifying Tickets

If a ticket was submitted to the wrong Service Center (e.g., IT instead of Facility Management):
* Use the **"Transfer Ticket to Another Service Center"** function.
* Select the target Service Center and enter a transfer justification. The ticket is reassigned and recorded in the Audit Log.

If an acute disruption was submitted as a Service Request (`SRQ#`)—or a regular request was reported as an Incident (`INC#`):
* Open **"Reclassify"** in the sticky footer bar (or inside the **"Classification"** sidebar card; requires `ticket.reclassify`).
* The ticket receives a new type-conformant number while the previous number remains permanently valid as a **number alias** (preserving inbound email threading, global and ticket search, and direct links via `/tickets/ref/{number}`). Original catalog custom fields remain visible read-only, and converting `SRQ → INC` automatically activates Incident SLA targets based on Impact × Urgency.
* **Guided Escalation & Change Visibility:** Inside the **"Escalation & Links"** sidebar card, Service Requests can also be reclassified as an Incident and immediately declared as a **Major Incident** or linked to a **Problem (RCA)** in a single atomic step. The card also lists all linked **Change Requests (`CHG#`)** and provides direct access to create a new Change.

---

## 13. Canned Responses & 1-Click Action Macros

When the **Canned Responses & Action Macros** module is enabled, agents have two ergonomic productivity tools right inside the ticket detail view:
* **Inserting Canned Responses in the Comment & Email Editor:**
  * Use the **"+ Insert canned response..."** dropdown above the comment or email textarea, or type a forward slash `/` directly in the textarea (e.g., `/pwdreset`, `/asklogs`) to pick a matching reply template.
  * All included placeholders (`{{requester.name}}`, `{{ticket.number}}`, `{{agent.name}}`, etc.) are resolved automatically with live ticket and agent data upon insertion and can be edited freely before sending.
* **1-Click Action Macros in the Sticky Action Bar:**
  * In the sticky footer at the bottom of the screen, agents can pick a preconfigured action bundle in the **Macro** section and execute it by clicking **"Run Macro"** (`/tickets/{id}/apply-macro`).
  * The macro executes all configured steps (e.g., claim ticket + set status to *Pending Customer* + send follow-up comment/email) in a single, atomic operation.

---

## 14. Authoring Knowledge Base Articles & Known Errors

Once you have worked out a reusable solution:
* In the resolved ticket, click **"Convert to Knowledge Article"**.
* The system copies the title and resolution summary into a draft under `/kb`.

---

## 15. AI Assistance Features in Daily Agent Workflows (Human-in-the-Loop)

ServiceAnker provides agents with specialized AI assistants. In accordance with the binding AI guidelines, the **Human-in-the-Loop principle** always applies: the AI **never** executes autonomous actions, status changes, or outbound emails, serving strictly as an intelligent drafting and analysis assistant.

> [!NOTE]
> **Service Center Governance:**  
> If an administrator has disabled *"Enable AI Assistance"* for a specific Service Center (e.g., sensitive departments such as HR or Legal), all AI features are automatically hidden for tickets in that Service Center.

* **15.1 Intelligent 3-Point Ticket Summary (`ticket_summary`):**
  * Above the ticket timeline, you will find the **"AI Summary"** card.
  * Clicking **"Summarize"** generates a concise 3-point overview (1. Core issue/request, 2. Current status/actions taken, 3. Next open step).
  * The summary is cached on the ticket. If new messages or comments arrive after generation, an *"Outdated"* badge signals that you can refresh the summary with one click.

* **15.2 Writing Assistant & Reply Suggestions (`ticket_reply`):**
  * In the **"Email"** tab, the **"AI Writing Assistant"** bar offers intent presets:
    * *Explain Solution* (explains the fix clearly for the requester)
    * *Ask Follow-Up Question* (drafts focused, polite questions for missing details)
    * *Provide Status Update* (informs the requester factually about ongoing analysis)
  * Clicking a preset populates the draft directly into the message box. You can edit or refine the text freely before sending.
  * Upon sending, the Audit Log records that the reply was AI-assisted (`ai_assisted: true`).

* **15.3 Triage & Classification Recommendations (`ticket_triage`):**
  * In the right-hand sidebar under **"Classification"**, click **"Request Suggestion"** to request an AI analysis of the ticket.
  * The AI evaluates the title, initial message, and Service Center and recommends record type, priority, category, and rationale.
  * Clicking **"Apply"** applies the recommended values with one click.

* **15.4 Drafting Knowledge Articles from Resolved Tickets (`kb_draft`):**
  * For tickets in *Resolved* or *Closed* status, the resolution drawer provides the **"Draft Knowledge Article (AI)"** action.
  * The system extracts the problem description and resolution summary, redacts personal data (PII filter), and generates a structured Knowledge Base draft.

---

## 16. Frequently Asked Questions & Troubleshooting for Agents

### Why can a ticket not be set to "Resolved"?
**Answer:** 
1. Is the **Resolution Summary** field filled in?
2. Are all mandatory subtasks completed?
3. Is the ticket still in *New* status while the system enforces the strict ITIL profile? In that case, it must first be assigned or moved to *In Progress*.

### Why is the SLA clock not advancing on some tickets?
**Answer:** The ticket is in `pending_customer` or `pending_vendor` status (net SLA paused), or the ticket was created from an SLA-exempt template (`is_sla_exempt`).

### Why does a collision warning appear?
**Answer:** A colleague is viewing or editing the same ticket at the same time. Coordinate with them to avoid overwriting each other's changes.
