# Module Manual (Administration): 07. System Status & Service Monitoring (Status Page)

> **System Module:** `SystemModule::STATUS_PAGE` (`status_page`)  
> **Module Switch:** `module.status_page.enabled` · `.env`: `MODULE_STATUS_PAGE_ENABLED`  
> **Target Audience:** System Administrators (`admin`), Service Owners (`teamlead`), Incident Commanders, Auditors (`revisor`)  
> **Corresponding User Manual:** [`docs/en/modules/user/07_status_page.md`](../user/07_status_page.md)  
> **Master References:** [`docs/en/ADMIN_MANUAL.md`](../../ADMIN_MANUAL.md) · [`docs/en/TECHNICAL_DOCUMENTATION.md`](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architecture, Module Switches & Dependencies

The **System Status & Service Monitoring (`status_page`)** module enables administration of monitored IT and business services, manual or automated control of the 5 availability states, scheduling of maintenance windows (with automatic ticket SLA pausing), and publishing global **Incident Broadcast Banners** for proactive ticket deflection.

| Administration Area | URL Path | Responsible Admin / Domain Controller | Core Services & Tables |
| :--- | :--- | :--- | :--- |
| **Services, Status, Maintenance Windows & Banners** | `/admin/services` | `StatusController` | `StatusPageService` (`monitored_services`, `maintenance_windows`, `incident_broadcasts`) |
| **Monitoring Alert Ingest (Zabbix / Checkmk)** | `/api/webhooks/monitoring-alert` | `MonitoringAlertApiController` | `MonitoringIngestService` |
| **Public / Internal Status Page** | `/status`, `/api/status/current` | `StatusPageController`, `StatusApiController` | `StatusPageService` |

---

## 2. Admin GUI & Module Configuration

### 2.1 Creating Monitored IT Services & Managing Status (`/admin/services`)
1. **Add a Service to the Catalog:**
   * Open `/admin/services` and click **Create New Service**.
   * Enter a name (e.g., *Email & Calendar (Exchange)*, *SAP S/4HANA Production*, *VPN Access / Remote Work*), description, and display order, and optionally link the primary **CMDB Service Configuration Item (CI)**.
2. **Switch Operational Status:**
   * During disruptions, click to set the status to `operational` (*Operational*), `degraded` (*Degraded Performance*), `partial_outage` (*Partial Outage*), `major_outage` (*Major Outage*), or `maintenance` (*Under Maintenance*).
   * Every status change becomes visible immediately on `/status` and is recorded in the Audit Log.

### 2.2 Scheduling Maintenance Windows & Using SLA Pausing (`/admin/services`)
1. Under `/admin/services`, go to the **Maintenance Windows** section and create a new window specifying the start time, end time, affected services/CMDB assets, and notice text (*or have it generated automatically from an approved Change under `/changes`*).
2. **Automatic Net SLA Coupling:** During an active maintenance window, `SlaCalculatorService` automatically pauses the SLA clocks of all open tickets linked to the affected services or assets.

### 2.3 Publishing Global Incident Broadcast Banners
* During widespread disruptions, you can activate a **portal warning banner** under `/admin/services` (or directly from a Major Incident War Room).
* Select the severity (*Information*, *Warning*, *Critical*), write the brief announcement including the estimated time to resolution (ETA), and optionally link the leading Master Ticket. The banner appears immediately across the entire portal and on the Incident reporting form `/tickets/create-incident`.

---

## 3. RBAC Permission Matrix

| Permission Slug | Description | Default Roles |
| :--- | :--- | :--- |
| `status.view` | View the Status Page (`/status`) and scheduled maintenance windows | All roles |
| `status.manage` | Manage monitored services, availability statuses, maintenance windows, and broadcast banners under `/admin/services` | `admin`, `teamlead` |

---

## 4. CLI Workers, Cron Jobs & Automation

* **`cli/cron_sla_check.php`:** Evaluates active maintenance windows (`maintenance_windows`) every 5 minutes and factors them into net SLA calculation and pause control.
* **Automated Monitoring Ingest (`POST /api/webhooks/monitoring-alert`):** External monitoring systems (e.g., Checkmk, Zabbix, Prometheus Alertmanager) can push alerts using a Bearer token, automatically creating a P1/P2 ticket and updating the linked service status.

---

## 5. Operations, Audit Logging & Troubleshooting

* **Audit Trail:** All status changes on monitored services (`service.status.changed`), creating/ending maintenance windows, and toggling broadcast banners are documented in the Audit Log.
* **Troubleshooting – An expired broadcast banner is still displayed:**  
  Check under `/admin/services` whether the broadcast banner either has an expiration timestamp (`expires_at`) set in the future or still has the *Active* flag turned on, and end the banner by clicking **Disable**.
