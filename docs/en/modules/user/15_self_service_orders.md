# User Module Manual: 15. Self-Service Orders & Requests (`/orders`)

> **System Module:** `SystemModule::SELF_SERVICE_ORDERS` (`self_service_orders`)  
> **Target Audience:** Requester, Approver, Agent, Teamlead, Auditor  
> **Corresponding Admin Manual:** [`docs/en/modules/admin/15_self_service_orders.md`](../admin/15_self_service_orders.md)  
> **Complete Reference:** [`docs/en/USER_MANUAL.md`](../../USER_MANUAL.md)

---

## 1. Module Overview & Routes

The **Self-Service Orders & Requests (`self_service_orders`)** module provides a clean, focused order and request hub under `/orders`. It is particularly useful when ServiceAnker is primarily deployed for **Identity & Rights Management (IRM)** or **Application Procurement** and classic helpdesk ticketing (`SystemModule::TICKETING`) is disabled — or as a centralized quick overview for active access and service orders.

| Feature Area | URL Path | Responsible Controller | Primary Target Audience |
| :--- | :--- | :--- | :--- |
| **Central Orders & Requests View** | `/orders` | `OrderController` | Requester, Approver, Agent, Teamlead, Auditor |
| **Quick Entry: New Access Request** | `/irm/request` (linked from `/orders`) | `AccessRequestController` | Requester, Agent |
| **Quick Entry: Approvals & Provisioning** | `/irm/team-access`, `/irm/queue` | `AccessRequestController`, `ProvisioningQueueController` | Approver, Agent, Teamlead |

---

## 2. Concepts, Data Model & Status Lifecycle

### 2.1 Interplay Between Ticketing (`ticketing`) and Orders (`self_service_orders`)
ServiceAnker intelligently adapts its main navigation to the active modules via the central `NavigationService`:
* **Scenario A – Classic Ticketing is disabled, Self-Service Orders is enabled:**  
  Instead of the full helpdesk menu (*Tickets*, *Report Incident*, *Service Request*), the left-hand sidebar and home page tiles (`navigation_tiles`) display the streamlined **Orders (`/orders`)** menu entry.
* **Scenario B – Both modules are disabled (e.g., pure Application Procurement or CMDB deployment):**  
  Both the ticket and order menu entries are hidden completely so users only see the modules actually in use.

### 2.2 The 3 Functional Areas Under `/orders`
Depending on your role, the `/orders` view is organized into up to three clear workspaces:
1. **My Orders & Active Permissions:** Shows every user their own active requests (`IRM#`) with the current review status (*Pending Manager*, *Pending Data Owner*, *Provisioning*, *Active*, *Rejected*) as well as all permissions currently assigned to them.
2. **Open Approvals (for Managers & Business/Data Owners):** Consolidates all requests currently awaiting your first- or second-level approval.
3. **Pending Provisioning Tasks (for IT Agents):** Displays open provisioning and revocation tasks from the IRM queue that need to be fulfilled in the target system.

---

## 3. Step-by-Step Workflows by Role

### 3.1 For End Users (Requesters): Tracking Orders & Submitting New Requests
1. **Open the orders overview (`/orders`):**
   * Click **Orders** in the left sidebar or in the *Navigation & Quick Access* home page widget.
   * In the top table, monitor the real-time status of your submitted requests including request date and completed approval steps.
2. **Submit a new request:**
   * Click **"New Request / Request Access"** in the top right.
   * You are taken directly to the request form (`/irm/request`), where you select the desired permission and submit the order.

### 3.2 For Approvers & IT Agents: Direct Processing from `/orders`
1. **Review & approve requests (Approver):**
   * In the **Open Approvals** section, view all requests for your team or for the applications you own.
   * Review the Requester, requested permission, and justification, then decide directly with a single click on **Approve** or **Reject**.
2. **Execute provisioning (Agent):**
   * In the **Provisioning Queue** section, view all fully approved orders (`Grant` / `Revoke`).
   * After implementing the change in the target system, confirm completion directly via the queue action.

---

## 4. Module Integrations, SLAs & Notifications

* **Identity & Rights Management (`04_irm`):** `/orders` directly reads from the IRM module's data stores (requests, active assignments, approvals, and provisioning queue) without duplicating data.
* **Dashboard & Quick Access Widget (`00_base`):** The `navigation_tiles` dashboard widget automatically shows the *Orders (`/orders`)* tile only when `self_service_orders` is enabled.

---

## 5. Best Practices & Frequently Asked Questions (FAQ)

* **Why do I see "Orders" instead of "Tickets" in the sidebar?**  
  Your organization runs ServiceAnker in a streamlined configuration (e.g., for access management and software onboarding) where classic incident ticketing has been disabled. Via **Orders (`/orders`)**, you can reach all your requests and approvals from one central place.
* **What happens if we don't need `/orders` either?**  
  An Administrator can disable the `self_service_orders` module under `/admin/settings?tab=modules` (using Dual Control / 4-Eyes Principle, or via `.env` `MODULE_SELF_SERVICE_ORDERS_ENABLED=false`), which removes `/orders` completely from the navigation and dashboard.
