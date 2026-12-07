# Module Manual (User): 07. System Status & Service Monitoring (Status Page)

> **System Module:** `SystemModule::STATUS_PAGE` (`status_page`)  
> **Target Audience:** All Roles (Requester, Agent, Teamlead, Approver, Asset Manager, Auditor (Revisor), Administrator)  
> **Corresponding Admin Manual:** [`docs/en/modules/admin/07_status_page.md`](../admin/07_status_page.md)  
> **Full Reference:** [`docs/en/USER_MANUAL.md`](../../USER_MANUAL.md)

---

## 1. Module Overview & Routes

The **System Status & Service Monitoring (`status_page`)** module informs end users and support teams in real time about the current availability of core IT and enterprise services (e.g., Email/Exchange, ERP system, VPN access, telephony, file storage) as well as scheduled maintenance windows. Through prominent **Incident Broadcast Banners** in the portal and during ticket creation, it prevents a flood of redundant individual tickets during major outages (*Proactive Ticket Deflection*).

| Functional Area | URL Path | Responsible Controller | Primary Target Audience |
| :--- | :--- | :--- | :--- |
| **Service Status Page & Maintenance Calendar** | `/status` | `StatusPageController` | All Users / Customers |
| **Real-Time Status Query (JSON API)** | `/api/status/current` | `StatusApiController` | All Users / Monitoring Widgets |

---

## 2. Concepts, Data Model & Status Lifecycle

### 2.1 The 5 Availability States of an IT Service (`ServiceStatus`)
Every monitored service on `/status` is represented by a clear color and status indicator:
* **Operational (`operational` – Green):** The service is operating normally without restrictions.
* **Scheduled Maintenance (`maintenance` – Blue):** Planned maintenance or release work is currently underway on the service; temporary interruptions have been announced.
* **Degraded Performance (`degraded` – Yellow):** The service is reachable but responding slowly or with reduced functionality.
* **Partial Outage (`partial_outage` – Orange):** Specific locations, user groups, or sub-features of the service are disrupted.
* **Major Outage (`major_outage` – Red):** The service is unavailable organization-wide; restoration has top priority.

### 2.2 Global Broadcast Banners & SLA Coupling
* **Portal Alert Banner:** As soon as a service enters Partial or Major Outage status — or an Administrator / Incident Commander activates a global broadcast banner — a prominent notice appears at the top of the screen displaying the estimated time to resolution (ETA).
* **Automatic SLA Pause During Maintenance Windows:** Whenever a service or a linked CMDB asset is inside an active, approved maintenance window, ServiceAnker automatically pauses SLA timers on associated tickets.

---

## 3. Step-by-Step Workflows by Role

### 3.1 For End Users (Requesters): Checking System Status During Disruptions
1. **Open the Status Page (`/status`):**
   * Click **System Status** (`/status`) in the left sidebar.
   * Check the overall status indicator at the top (*"All Systems Operational"* vs. *"Active Service Disruptions"*).
2. **Read Details on Known Outages & Maintenance Windows:**
   * If the service you use is already marked as **Partial Outage** or **Major Outage**, the IT team is already actively working on restoration. In this case, you do **not need to open an additional individual ticket**.
   * In the **Scheduled Maintenance Windows** section below, you can see ahead of time when services will be briefly unavailable for updates.

### 3.2 For Support Agents & Service Desk Teams (Agents & Teamleads): Informing Users & Grouping Tickets
1. **Quick Check in Daily Support Operations:**
   * Before starting individual troubleshooting with a user, check for an active **Broadcast Banner** or glance at `/status` to see whether a broader infrastructure disruption is already underway.
2. **Link Individual Tickets to a Master Incident or Problem:**
   * If user tickets still arrive for the same major disruption despite the status notice, link them as **Child Tickets** to the leading Master Incident (`/tickets/{id}/link`) or the corresponding Problem (`PRB#`). Once the major outage is resolved, all linked tickets can be resolved together.

---

## 4. Module Integrations, SLAs & Notifications

* **Enterprise Change Management (`02_change_management`):** When a Change with a maintenance window is scheduled (`scheduled`) and Status Page integration is enabled, the maintenance window automatically appears under `/status` and switches the service to `maintenance` at the start time.
* **Major Incident Management (`10_major_incidents`):** When declaring a Major Incident in the War Room, the Incident Commander can immediately set the affected service to `major_outage` and publish regular stakeholder updates directly to the Status Page.
* **Ticketing (`01_ticketing`):** Displays active outage banners directly on the `/tickets/create-incident` form to prevent duplicate ticket submissions.

---

## 5. Best Practices & Frequently Asked Questions (FAQ)

* **Should I still open a ticket if my issue is already listed on the Status Page?**  
  No, as long as your symptoms match the described outage. Once the central service returns to *Operational (Green)*, functionality will automatically be restored for you.
* **Who is authorized to change a service status on `/status` or create maintenance windows?**  
  Manual management of services, status transitions, and broadcast banners is performed by authorized Administrators and service owners under `/admin/services` (see [Status Page Administrator Manual](../admin/07_status_page.md)).
