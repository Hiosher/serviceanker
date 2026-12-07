# Module Manual (Administration): 15. Self-Service Orders & Requests (`/orders`)

> **System Module:** `SystemModule::SELF_SERVICE_ORDERS` (`self_service_orders`)  
> **Module Switch:** `module.self_service_orders.enabled` · `.env`: `MODULE_SELF_SERVICE_ORDERS_ENABLED`  
> **Target Audience:** System Administrators (`admin`), Process Owners (`teamlead`), Auditors (`revisor`)  
> **Corresponding User Manual:** [`docs/en/modules/user/15_self_service_orders.md`](../user/15_self_service_orders.md)  
> **Master References:** [`docs/en/ADMIN_MANUAL.md`](../../ADMIN_MANUAL.md) · [`docs/en/TECHNICAL_DOCUMENTATION.md`](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architecture, Module Switch & Dependencies

The **Self-Service Orders & Requests (`self_service_orders`)** module controls the availability of the streamlined order and request hub at `/orders` (`OrderController`) as well as its automatic integration into the main navigation and the **Navigation & Quick Access (`navigation_tiles`)** home widget via the central `NavigationService`.

| Administration Area | URL Path | Responsible Admin / Domain Controller | Core Services & Tables |
| :--- | :--- | :--- | :--- |
| **Module Activation (Dual Control / 4-Eyes Principle)** | `/admin/settings?tab=modules` | `SystemSettingsController` | `ModuleManagementService` (`system_settings`, `module_state_change_requests`) |
| **Home Widget "Navigation & Quick Access"** | `/admin/settings?tab=dashboard` | `SystemSettingsController` | `NavigationService` |
| **Orders & Requests Hub** | `/orders` | `OrderController` | `AccessRequestService`, `IrmProvisioningService` |

---

## 2. Admin GUI & Module Configuration

### 2.1 Operating Modes & Interplay with `ticketing` and `irm` (`/admin/settings?tab=modules`)
By combining the `ticketing` and `self_service_orders` module switches, you can tailor the portal layout precisely to your deployment scenario:

| Scenario | `ticketing` | `self_service_orders` | Effect in Sidebar & Home Widgets (`NavigationService`) |
| :--- | :---: | :---: | :--- |
| **1. Full ITSM Suite** | Active | Active | The classic **Tickets** menu remains primary; `/orders` is available as a compact supplementary view for IRM orders. |
| **2. Focused IGA / IRM Operations** | **Inactive** | **Active** | The Helpdesk ticket menu is hidden; in its place, the **Orders (`/orders`)** menu entry takes primary prominence. |
| **3. Pure Domain-Module Operations (e.g., Application Procurement & CMDB only)** | **Inactive** | **Inactive** | Neither *Tickets* nor *Orders* is shown in the navigation or in the quick-access widget; full focus on procurement and CMDB. |

### 2.2 Configuring the `navigation_tiles` Home Widget (`/admin/settings?tab=dashboard`)
1. Open `/admin/settings?tab=dashboard`.
2. Enable and position the **"Navigation & Quick Access (`navigation_tiles`)"** widget.
3. Because this widget uses the exact same data source (`NavigationService`) as the left sidebar, it automatically displays to each user on the dashboard only the tiles for modules that are both globally enabled and permitted for their role.

---

## 3. RBAC Permission Matrix

`OrderController` (`/orders`) does not require a separate dedicated permission slug; instead, it aggregates content strictly based on the logged-in user's existing role and IRM permissions:
* **Personal Orders & Active Entitlements:** Visible to every logged-in user (`irm.request`).
* **Pending Approvals:** Visible to managers, domain owners, and roles holding `irm.approve`.
* **Provisioning Queue:** Visible to Agents holding `irm.provision` (`agent`, `teamlead`, `admin`).

---

## 4. CLI Workers, Cron Jobs & Automation

Background processing for the items displayed in `/orders` (sending emails upon request approvals and performing automated target-system provisioning) is handled by the workers `cli/cron_mail_queue.php`, `cli/cron_irm_provision.php`, and `cli/cron_irm_lifecycle.php`.

---

## 5. Operations, Audit Logging & Troubleshooting

* **Audit Trail:** Every activation or deactivation of the `self_service_orders` module goes through technical Dual Control (4-Eyes Principle) and is logged with requester, reviewer, and justification in both `module_state_change_requests` and `audit_logs`.
* **Troubleshooting – Navigating to `/orders` displays "Feature Not Enabled" / "Module Disabled":**  
  When `SystemModule::SELF_SERVICE_ORDERS` has been disabled in System Settings or via `.env` (`MODULE_SELF_SERVICE_ORDERS_ENABLED=false`), the central module middleware cleanly intercepts direct URL requests to `/orders` and renders the notice view `views/errors/module_disabled.php`.
