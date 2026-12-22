# Module Manual (Administration): 06. Reports, KPIs & CSAT

> **Version:** 1.3.0  
> **Target Audience:** System Administrators (`admin`), Quality & Service Desk Managers (`teamlead`), Auditors (`revisor`)  
> **Scope:** Administration of system module `SystemModule::REPORTING_CSAT` (`reporting_csat`) – Switch: `module.reporting_csat.enabled` · `.env`: `MODULE_REPORTING_CSAT_ENABLED`  
> **Related Documents:** [User Manual: Reports & CSAT](../user/06_reporting_csat.md) · [Administrator Manual](../../ADMIN_MANUAL.md) · [Complete Technical Documentation](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architecture, Module Switches & Dependencies

The **Reports, KPIs & CSAT (`reporting_csat`)** module covers administration of the automated **Customer Satisfaction Survey (CSAT)**, central KPI and management reports, and integration with the **GDPR retention and pseudonymization engine**.

| Administration Area | URL Path | Responsible Admin / Domain Controller | Core Services & Tables |
| :--- | :--- | :--- | :--- |
| **CSAT Analytics & Settings** | `/admin/csat` (`?tab=overview\|settings`) | `CsatController`, `SystemSettingsController` | `CsatService` (`ticket_feedback`, `csat_options`) |
| **GDPR Retention & Metrics Preservation** | `/admin/gdpr` | `GdprController` | `GdprService` (`gdpr_settings`, `gdpr_cleanup_logs`) |
| **Operational & Strategic Reporting** | `/reports`, `/reports/export`, `/api/kpi/summary` | `ReportController`, `KpiController` | `ReportingService` |

---

## 2. Admin GUI & Module Configuration

### 2.1 Configuring the CSAT Customer Survey (`/admin/csat?tab=settings` & `/admin/csat`)
1. **Global & Service Center–Specific Activation:**
   * Open `/admin/csat?tab=settings` (the **Settings** tab directly inside CSAT administration).
   * Define whether CSAT survey invitations are sent after ticket closure globally or only for selected **Service Centers**.
   * Configure the **token validity period** (e.g., 14 days) as well as an optional **cooldown period** per Requester (so frequent Requesters do not receive a survey email for every single ticket on the same day).
2. **Maintain Structured Feedback Options (`/admin/csat`):**
   * Define selectable response tags for **positive ratings (4–5 stars)** (e.g., *Fast assistance*, *Competent resolution*, *Friendly communication*) and for **critical ratings (1–3 stars)** (e.g., *Long handling time*, *Issue not fully resolved*, *Unclear response*).
   * Optionally assign options to specific Service Centers.
3. **Quality Monitoring under `/admin/csat`:**
   * Analyze the average CSAT score, the *Response Rate*, and individual critical ratings in detail to derive targeted *Continual Improvement* measures.

### 2.2 GDPR-Compliant Long-Term Statistics (`/admin/gdpr`)
To keep historical KPI time series (MTTR, SLA compliance rate, ticket volume, average CSAT) comparable over multiple years without violating the storage limitation principle (Art. 5(1)(e) GDPR), `GdprService` separates personal identifiers from statistical data:
* Once the retention period configured under `/admin/gdpr` expires (e.g., 365 days after ticket closure), free-text fields, attachments, and Requester references are pseudonymized, while numeric metrics, timestamps, categories, and aggregated CSAT star ratings remain intact.

---

## 3. RBAC Permission Matrix

| Permission Slug | Description | Default Roles |
| :--- | :--- | :--- |
| `reports.view` / `reports.export` | View the KPI cockpit at `/reports` and export reports as CSV/JSON | `teamlead`, `revisor`, `admin` |
| `csat.manage` | Evaluate individual CSAT ratings under `/admin/csat` and maintain response tags | `admin`, `teamlead` |
| `system.settings` | Adjust global CSAT parameters under `/admin/csat?tab=settings` | `admin` |
| `gdpr.manage` | Manage GDPR retention periods and pseudonymization runs under `/admin/gdpr` | `admin` |

---

## 4. CLI Workers, Cron Jobs & Automation

| CLI Script | Recommended Interval | Task & Functionality |
| :--- | :--- | :--- |
| `cli/cron_mail_queue.php` | Every minute | Dispatches the CSAT invitation emails generated upon ticket closure with their secure single-use token link (`/feedback/{token}`). |
| `cli/cron_gdpr_cleanup.php` | Daily (nightly) | Purges and pseudonymizes personal data of expired records while fully preserving all reporting and CSAT metrics. |

---

## 5. Operations, Audit Logging & Troubleshooting

* **Troubleshooting – No CSAT email is sent after ticket closure:**  
  Check the following:
  1. Is `SystemModule::REPORTING_CSAT` enabled?
  2. Is the CSAT survey enabled for the relevant Service Center under `/admin/csat?tab=settings`?
  3. Has the Requester already received a CSAT invitation within the configured cooldown period, or disabled feedback emails under `/profile/notifications`?
