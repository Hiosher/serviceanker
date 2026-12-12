# Module Manual (Administration): 11. Canned Responses & Action Macros

> **Version:** 1.2.0  
> **Target Audience:** System Administrators (`admin`), Service Desk Teamleads (`teamlead`), Auditors (`revisor`)  
> **Scope:** Administration of system module `SystemModule::CANNED_RESPONSES_MACROS` (`canned_responses_macros`) – Switch: `module.canned_responses_macros.enabled` · `.env`: `MODULE_CANNED_RESPONSES_MACROS_ENABLED`  
> **Related Documents:** [User Manual: Canned Responses & Macros](../user/11_canned_responses_macros.md) · [Administrator Manual](../../ADMIN_MANUAL.md) · [Complete Technical Documentation](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architecture, Module Switch & Dependencies

The **Canned Responses & Action Macros (`canned_responses_macros`)** module enables Administrators and Teamleads to centrally provide standardized response templates with placeholder interpolation as well as transactional 1-Click Macros for ticket handling.

| Administration Area | URL Path | Responsible Admin / API Controller | Core Services & Tables |
| :--- | :--- | :--- | :--- |
| **Manage Canned Responses** | `/admin/canned-responses` | `CannedResponseAdminController` | `CannedResponseService` (`canned_responses`) |
| **Manage 1-Click Macros** | `/admin/macros` | `MacroAdminController`, `MacroApiController` | `MacroService` (`ticket_macros`) |

---

## 2. Admin GUI & Module Configuration

### 2.1 Creating Canned Responses & Using Placeholders (`/admin/canned-responses`)
1. Open `/admin/canned-responses` and click **New Canned Response**.
2. Configure the following properties:
   * **Title & Category:** Clear, descriptive name for the selection menu.
   * **Slash Shortcut (`shortcut`):** Unique shorthand without spaces (e.g., `greeting`, `remote-support`, `pw-reset`), allowing Agents to insert the template directly inside the editor by typing `/remote-support`.
   * **Scope (Service Center):** Select *Global (All Service Centers)* or restrict the Canned Response to a specific Service Center.
   * **Content with Dynamic Variables:** Use the supported placeholders `{{ticket.number}}`, `{{ticket.title}}`, `{{ticket.status}}`, `{{ticket.priority}}`, `{{ticket.category}}`, `{{ticket.service_center}}`, `{{requester.name}}`, `{{requester.first_name}}`, `{{requester.email}}`, `{{requester.department}}`, `{{agent.name}}`, `{{agent.first_name}}`, `{{agent.email}}`, and `{{date.today}}` (backward-compatible aliases such as `{{requester_name}}`, `{{ticket_number}}`, `{{agent_name}}`, and `{{service_center.name}}` are also resolved).
   * Both the canned response modal and the macro modal include a collapsible click-to-insert placeholder picker.

### 2.2 Configuring 1-Click Macros (`/admin/macros`)
1. Open `/admin/macros` and click **New Macro**.
2. Assign a name, description, and optional Service Center scope.
3. In the **Action Configurator (`actions_json`)**, assemble the individual steps to be executed together when the macro runs:
   * **Change Status (`set_status`):** e.g., transition to `in_progress`, `pending_customer`, or `resolved`.
   * **Control Assignment (`assign_to`):** `current_user` (*Assign to the executing Agent*), `unassign` (*Clear assignment*), or a fixed Agent ID.
   * **Adjust Priority / Urgency (`set_priority`):** Optional escalation or de-escalation.
   * **Add Comment / Note (`add_comment`):** Either a *Public Comment* or an *Internal Note* with free text or a linked Canned Response (including placeholder resolution).
   * **Service Center Transfer (`transfer_service_center`):** Hand off the ticket to a designated target Service Center.

---

## 3. RBAC Permission Matrix

| Permission Slug | Description | Default Roles |
| :--- | :--- | :--- |
| `tickets.edit` | Apply existing Canned Responses and 1-Click Macros to tickets | `agent`, `teamlead`, `admin` |
| `canned_responses.manage` | Manage Canned Responses and `/` shortcuts under `/admin/canned-responses` | `admin`, `teamlead` |
| `macros.manage` | Create, edit, and delete 1-Click Macros under `/admin/macros` | `admin`, `teamlead` |

---

## 4. CLI Workers, Cron Jobs & Automation

Canned Responses and 1-Click Macros execute synchronously during ticket handling. If a macro triggers a public comment or a notification-worthy status transition, `MacroService` automatically queues the resulting emails in the asynchronous `mail_queue` (`cli/cron_mail_queue.php`).

---

## 5. Operations, Audit Logging & Troubleshooting

* **Atomic Transactional Integrity:** Every macro execution runs within a single PDO transaction in `MacroService` and validates every step against the active `TicketStateMachine`. If any single step fails (for example, a disallowed status transition), the entire macro is cleanly rolled back.
* **Audit Trail:** The `audit_logs` stream records both template maintenance (`canned_response.created`, `macro.updated`) and every application of a macro to a ticket (`ticket.macro.applied` including `macro_id` and executed actions).
