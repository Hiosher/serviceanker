# Module Manual (User): 06. Reports, KPIs & CSAT

> **System Module:** `SystemModule::REPORTING_CSAT` (`reporting_csat`)  
> **Target Audience:** Requester (CSAT Feedback), Teamlead, Auditor (Revisor), Administrator  
> **Corresponding Admin Manual:** [`docs/en/modules/admin/06_reporting_csat.md`](../admin/06_reporting_csat.md)  
> **Full Reference:** [`docs/en/USER_MANUAL.md`](../../USER_MANUAL.md)

---

## 1. Module Overview & Routes

The **Reports, KPIs & CSAT (`reporting_csat`)** module combines operational and strategic **ITSM Reporting** (ticket volume, MTTR, SLA compliance rates, deflection success, Service Center performance) with automated **Customer Satisfaction (CSAT)** measurement aligned with ITIL v4 (*Continual Improvement* & *Service Level Management*).

| Functional Area | URL Path | Responsible Controller | Primary Target Audience |
| :--- | :--- | :--- | :--- |
| **KPI Cockpit & Management Reports** | `/reports` | `ReportController` | Teamlead, Auditor (Revisor), Admin |
| **Report Export (CSV / JSON)** | `/reports/export` | `ReportController` | Teamlead, Auditor (Revisor), Admin |
| **Submit CSAT Rating (1-Click Token)** | `/feedback/{token}` | `FeedbackController` | Requester (End User) |
| **Dashboard KPI Data (API)** | `/api/kpi/summary` | `KpiController` | Agent, Teamlead, Auditor (Revisor), Admin |

---

## 2. Concepts, Data Model & Status Lifecycle

### 2.1 Core KPIs in Service Management
* **MTTR (Mean Time To Resolve):** Average net resolution time of closed tickets within defined business hours (excluding paused durations such as *Waiting for Customer*).
* **SLA Compliance Rate (%):** Percentage of tickets whose first-response and resolution targets were met without an SLA breach (*Note:* Templates marked as SLA-exempt via `is_sla_exempt` are treated neutrally and do not skew this rate).
* **Ticket Deflection Rate:** Number of inquiries resolved through Knowledge Base self-help suggestions prior to ticket submission.
* **CSAT Score (Avg. 1.0 to 5.0 Stars):** Average rating of support quality submitted by requesters along with the percentage of positive ratings (4 and 5 stars).

### 2.2 The CSAT Feedback Loop
1. Once a ticket is permanently closed (`closed`), ServiceAnker checks whether CSAT surveys are enabled for the corresponding Service Center.
2. The requester receives a cryptographically secured **one-time token link** (`/feedback/{token}`).
3. Via this link, the requester can submit a star rating (1–5), structured reason tags (e.g., *Fast Response Time*, *Friendly Support*, or for negative ratings *Incomplete Resolution*, *Long Wait Time*), and an optional free-text comment in one click **without logging in again**.
4. Immediately after submission, the token is invalidated (*Single-Use*) to prevent duplicate votes.

---

## 3. Step-by-Step Workflows by Role

### 3.1 For End Users (Requesters): Submitting a Satisfaction Rating
1. **Via the Closure Email or Directly in the Ticket (`/feedback/{token}`):**
   * Click the desired star rating in the ticket closure notification or click **"Rate Support"** inside the closed ticket.
2. **Add Details & Submit:**
   * Optionally select applicable feedback tags (the options adapt dynamically based on your star selection) and add a comment if desired.
   * Click **Submit Rating**.

### 3.2 For Teamleads, Process Owners & Auditors: Analyzing Reports (`/reports`)
1. **Filter Timeframe & Service Center (`/reports`):**
   * At the top of the reporting cockpit, select the desired **Analysis Period** (e.g., *Last 30 Days*, *Current Quarter*, or a custom date range) and optionally a specific **Service Center**.
2. **Analyze KPI Sections:**
   * **Volume & Trend:** Comparison of newly opened vs. resolved Incidents and Service Requests.
   * **SLA Compliance & Bottlenecks:** Breakdown of SLA breaches by priority (`P1`–`P4`) and category.
   * **CSAT Analysis:** Satisfaction score trend and distribution of feedback reasons.
   * **Knowledge Base & Deflection:** Most-viewed articles and tickets avoided through self-help.
3. **Management & Audit Export (`/reports/export`):**
   * Click **CSV Export** or **JSON Export** in the top right to download aggregated KPIs for management reviews or external audits.

---

## 4. Module Integrations, SLAs & Notifications

* **Ticketing (`01_ticketing`):** Provides the real-time data foundation for handling times, status transitions, and SLA compliance metrics, and fires the CSAT trigger upon ticket closure.
* **GDPR Pseudonymization (`00_base` / `cron_gdpr_cleanup.php`):** When personal data in old, closed tickets is pseudonymized after the statutory retention period expires, all statistical timestamps, SLA values, and CSAT scores remain completely intact for long-term trend analysis.
* **Application Procurement (`13_app_procurement`):** Complementing general reporting, `/app-procurement/reporting` (`ProcurementReportingController`) provides a dedicated process dashboard for procurement SLAs and gate turnaround times.

---

## 5. Best Practices & Frequently Asked Questions (FAQ)

* **Why does the total ticket count differ from the number of SLA-relevant tickets?**  
  Service Requests whose template is configured as **SLA-exempt (`is_sla_exempt = 1`)** (such as long-lead hardware orders with external vendor delivery times) are included in overall ticket volume but deliberately excluded from SLA compliance calculations.
* **Can a submitted CSAT rating be modified afterwards?**  
  No. For auditability and tamper resistance, each feedback token is valid strictly once; once submitted, the record is stored immutably.
* **Can individual Agents see every individual rating directly on a standard ticket?**  
  Detailed evaluation of individual ratings and free-text criticism is intentionally restricted to **Teamleads** and **Administrators** (`/admin/csat`) to foster constructive team quality assurance.
