# Module Manual (Administration): 10. Major Incident Management (MIM) & Live War Room

> **System Module:** `SystemModule::MAJOR_INCIDENTS` (`major_incidents`)  
> **Module Switch:** `module.major_incidents.enabled` · `.env`: `MODULE_MAJOR_INCIDENTS_ENABLED`  
> **Target Audience:** System Administrators (`admin`), Incident Commanders, Service Desk Leads (`teamlead`), Auditors (`revisor`)  
> **Corresponding User Manual:** [`docs/en/modules/user/10_major_incidents.md`](../user/10_major_incidents.md)  
> **Master References:** [`docs/en/ADMIN_MANUAL.md`](../../ADMIN_MANUAL.md) · [`docs/en/TECHNICAL_DOCUMENTATION.md`](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architecture, Module Switch & Dependencies

The **Major Incident Management & Live War Room (`major_incidents`)** module provides the technical crisis management platform for P1 major outages. It combines the **Live War Room** (append-only crisis timeline, swarm roster, communication timer) with automated **Stakeholder Broadcasts**, **Status Page integration**, and the structured **Post-Incident Review (PIR)**.

| Administration Area | URL Path | Responsible Admin / Domain Controller | Core Services & Tables |
| :--- | :--- | :--- | :--- |
| **Module Activation** | `/admin/settings?tab=modules` | `SystemSettingsController` | `ModuleManagementService` |
| **Crisis Cockpit, War Room & PIR** | `/major-incidents`, `/major-incidents/{id}/war-room`, `/major-incidents/{id}/pir` | `MajorIncidentController`, `MajorIncidentApiController` | `MajorIncidentService` (`major_incidents`, `major_incident_timeline`, `major_incident_swarm`, `major_incident_broadcasts`) |
| **Crisis Webhooks & Status Integration** | `/admin/webhooks`, `/admin/services` | `WebhookController`, `StatusController` | `WebhookQueueService`, `StatusPageService` |

---

## 2. Admin GUI & Module Configuration

### 2.1 Setting Up Crisis Communication Channels & Webhooks (`/admin/webhooks`)
To ensure all on-call teams and executives are alerted immediately when a Major Incident is declared:
1. Open `/admin/webhooks` and create a new outbound webhook for your crisis channel (e.g., *Microsoft Teams Incident Bridge*, *Slack #ops-war-room*, *PagerDuty / Opsgenie*).
2. Subscribe to the events `major_incident.declared`, `major_incident.broadcast`, and `major_incident.resolved`.
3. In the notification preferences (`/profile/notifications`), assign on-call roles the *"Urgent & Assignments Only"* preset, which enables Major Incident broadcasts by default.

### 2.2 Integration with the Status Page (`/admin/services`)
When the `status_page` module is enabled, Incident Commanders and Communications Leads can act directly from the War Room to:
* set affected IT services on `/status` to **Major Outage (`major_outage`)** or **Partial Outage (`partial_outage`)**, and
* simultaneously publish every stakeholder broadcast as a global **portal warning banner**.

### 2.3 Governance for the Post-Incident Review (PIR)
A Major Incident is only considered fully closed (`pir_completed`) once technical service restoration (`resolved`) has been followed by completion of the **Post-Incident Review (`/major-incidents/{id}/pir`)** (root cause summary, TTD/TTE/TTM metrics, lessons learned, and preventive follow-up Problem `PRB#`).

---

## 3. RBAC Permission Matrix

| Permission Slug | Description | Default Roles |
| :--- | :--- | :--- |
| `major_incidents.view` | View Crisis Cockpit, War Room timeline, and completed PIR reports | `agent`, `teamlead`, `approver`, `revisor`, `admin` |
| `major_incidents.declare` | Escalate a critical ticket to a Major Incident and open the War Room | `teamlead`, `agent`, `admin` |
| `major_incidents.manage` | Assign swarm roles as Incident Commander, send stakeholder broadcasts, control status, and complete the PIR | `teamlead`, `admin` (plus the designated Incident Commander) |

---

## 4. CLI Workers, Cron Jobs & Automation

| CLI Script | Recommended Interval | Purpose & Behavior |
| :--- | :--- | :--- |
| `cli/cron_mail_queue.php` | Every minute | Delivers high-priority stakeholder broadcast emails and War Room invitations. |
| `cli/cron_webhook_queue.php` | Every minute | Fires real-time alerts (`major_incident.declared`, `major_incident.broadcast`) to external ChatOps and alerting platforms. |

---

## 5. Operations, Audit Logging & Troubleshooting

* **Audit Compliance of the Crisis Timeline:** Both the entries in `major_incident_timeline` and the corresponding `audit_logs` records (`major_incident.declared`, `major_incident.swarm_updated`, `major_incident.broadcast_sent`, `major_incident.pir_completed`) are immutable (append-only) and serve as second-accurate evidence during SLA or regulatory audits (e.g., DORA / NIS-2 reporting obligations).
