# User Module Manual: 11. Canned Responses & 1-Click Action Macros

> **Version:** 1.1.0  
> **Target Audience:** Agent, Teamlead, Auditor, Administrator  
> **Scope:** Operational use of system module `SystemModule::CANNED_RESPONSES_MACROS` (`canned_responses_macros`)  
> **Related Documents:** [Admin Manual: Canned Responses & Macros](../admin/11_canned_responses_macros.md) · [User Manual](../../USER_MANUAL.md)

---

## 1. Module Overview & Routes

The **Canned Responses & Action Macros (`canned_responses_macros`)** module dramatically speeds up recurring communication and ticket-handling steps in the Service Desk. It combines **reusable reply templates (Canned Responses)** with dynamic placeholders (triggered via slash command `/shortcut` or selection menu) and **1-Click Action Macros** that execute multiple ticket operations (e.g., status change + comment + assignment + Service Center transfer) in a single atomic transaction.

| Feature Area | URL Path | Responsible Controller | Primary Target Audience |
| :--- | :--- | :--- | :--- |
| **Canned Response Picker & `/` Search in Ticket** | `/tickets/{id}` | `TicketController`, `MacroApiController` | Agent, Teamlead |
| **Apply 1-Click Action Macro to Ticket** | `/tickets/{id}/apply-macro`, `/api/macros/*` | `TicketController`, `MacroApiController` | Agent, Teamlead |

---

## 2. Concepts, Data Model & Status Lifecycle

### 2.1 Canned Responses & Dynamic Placeholders
A Canned Response is a pre-approved text template for frequent standard situations (e.g., *Requesting a remote support appointment*, *Asking for a screenshot*, *Standard password reset resolution confirmation*).
When inserted into the comment or email field, ServiceAnker automatically replaces the following **placeholder variables** with the live context data of the current ticket:
* `{{ticket.number}}` – Formatted ticket number (e.g., `INC#2026-11-13-0042`)
* `{{ticket.title}}` – Ticket subject
* `{{ticket.status}}` – Current status label
* `{{requester.name}}` – Full name of the Requester
* `{{requester.email}}` – Email address of the Requester
* `{{agent.name}}` – Name of the currently signed-in Agent
* `{{ticket.service_center}}` – Name of the responsible Service Center (alias: `{{service_center.name}}`)

### 2.2 1-Click Action Macros (`Macro`)
While a Canned Response only inserts text into your editor, a **Macro** executes a predefined **action chain** at the click of a button, for example:
1. Assign the ticket to the executing Agent (`assign_to = current_user`)
2. Add a public comment or internal note using a Canned Response
3. Set the ticket status to *Pending Customer (`pending_customer`)* (which also pauses the net SLA clock)
4. Optionally adjust the priority or transfer the ticket to another Service Center.

### 2.3 Service Center Scopes
Both Canned Responses and Macros are scoped either **globally** (available across all Service Centers) or **per Service Center** (e.g., exclusively for *IT Service Desk* or exclusively for *HR Employee Services*). Inside a ticket, you automatically see only the templates that match the ticket's Service Center.

---

## 3. Step-by-Step Workflows by Role

### 3.1 For Agents & Teamleads: Using Canned Responses in the Editor
1. **Via keyboard shortcut (Slash Command `/`):**
   * Click inside the comment or email text area of a ticket (`/tickets/{id}`).
   * Type a forward slash followed by the shortcut, e.g., **`/remote`** or **`/info`**.
   * Select the desired template with the `Up`/`Down` arrow keys and confirm with `Enter` or `Tab`.
   * The text is immediately inserted into the editor with all placeholders resolved (`Hi Alex Taylor, regarding your ticket INC#...`) and can still be tailored before sending.
2. **Via the selection dropdown:**
   * In the toolbar above the text field, click **"Insert Canned Response"**, pick the desired template from the category-grouped list, and insert it.

### 3.2 For Agents & Teamleads: Executing a 1-Click Action Macro
1. In the ticket detail view (`/tickets/{id}`), open the **"Run Macro..."** dropdown in the bottom Sticky Action Bar or action panel.
2. Select the appropriate macro (e.g., *"Follow-Up with Requester + Pause SLA"* or *"Standard Resolution & Close"*).
3. **Preview & Confirmation:** A modal confirmation dialog transparently displays every individual step the macro will perform.
4. Confirm with **Apply Macro**. All actions are executed atomically and recorded in both the ticket activity stream and the Audit Log.

---

## 4. Module Integrations, SLAs & Notifications

* **Ticketing (`01_ticketing`):** Macros strictly honor the configured **Ticket State Machine (`TicketStateMachine`)**. If a status transition is currently not permitted by workflow rules (for example, because mandatory subtasks are still open), the macro aborts cleanly with a clear validation message.
* **Net SLA & Notifications:** When a macro sets the status to `pending_customer` or posts a public comment, SLA pausing and email dispatch behave identically to manual single-step actions.

---

## 5. Best Practices & Frequently Asked Questions (FAQ)

* **When should I use a Canned Response vs. a Macro?**  
  Use a **Canned Response** when you want to insert a standard text skeleton into your reply and still add custom technical details or follow-up questions. Use a **Macro** when a complete standard routine (such as *Initial Acknowledgment + Take Ownership* or *Escalate to 2nd Level*) should be completed in one click without manual intermediate steps.
* **Who can create new Canned Responses or Macros for our team?**  
  New templates and macros are created and maintained centrally under `/admin/canned-responses` and `/admin/macros` (see [Canned Responses & Macros Admin Manual](../admin/11_canned_responses_macros.md)).
