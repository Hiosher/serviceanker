# User Module Manual: 09. Problem Management & Root Cause Analysis (RCA)

> **Version:** 1.6.0  
> **Target Audience:** Agent, Teamlead, Problem Manager, Asset Manager, Auditor  
> **Scope:** Operational use of system module `SystemModule::PROBLEM_MANAGEMENT` (`problem_management`)  
> **Related Documents:** [Admin Manual: Problem Management](../admin/09_problem_management.md) · [User Manual](../../USER_MANUAL.md)

---

## 1. Module Overview & Routes

While Incident Management aims to restore service for individual disruptions as quickly as possible, the **Problem Management & Root Cause Analysis (`problem_management`)** module focuses on permanently identifying and eliminating the **underlying root cause** of recurring or severe outages. It provides a structured **5-Why Root Cause Analysis**, **Workaround Broadcasting** to all linked Incidents, and direct promotion into the **Known Error Database (KEDB)** and **Change Management (RFC)**.

| Feature Area | URL Path | Responsible Controller | Primary Target Audience |
| :--- | :--- | :--- | :--- |
| **Problem Overview & Filtering** | `/problems` | `ProblemController` | Agent, Teamlead, Auditor |
| **Create New Problem (`PRB#`)** | `/problems/create` | `ProblemController` | Agent, Teamlead |
| **Problem Detail View & 5-Why RCA** | `/problems/{id}` | `ProblemController` | Agent, Teamlead, Auditor |
| **Link Incidents & CMDB Assets** | `/problems/{id}/link-incident`, `/problems/{id}/link-ci` | `ProblemController` | Agent, Teamlead |
| **Broadcast Workaround to Incidents** | `/problems/{id}/broadcast-workaround` | `ProblemController` | Agent, Teamlead |
| **Publish KEDB Entry / Create Change (RFC)** | `/problems/{id}/publish-kedb`, `/problems/{id}/create-change` | `ProblemController` | Agent, Teamlead |
| **Resolve Problem (incl. Incident Auto-Close)** | `/problems/{id}/resolve` | `ProblemController` | Agent, Teamlead |
| **Problem API (Search & Quick Linking)** | `/api/problems/*` | `ProblemApiController` | Agent, Teamlead |

---

## 2. Concepts, Data Model & Status Lifecycle

### 2.1 Distinction: Incident vs. Problem vs. Known Error
* **Incident (`INC#`):** An individual symptom or acute disruption experienced by a user (e.g., *"PDF printing from ERP fails with timeout"*).
* **Problem (`PRB#YYYY-MM-DD-SeqNo`):** The still-unknown or under-investigation technical cause behind one or more similar Incidents.
* **Known Error (KEDB):** A Problem whose **root cause** has been identified and for which a working **workaround** has been documented, while the permanent fix (e.g., a software patch via Change Request) is still pending.

### 2.2 The 5-Stage Problem Lifecycle (`ProblemStatus`)

```mermaid
stateDiagram-v2
    [*] --> new : Problem recorded (PRB#)
    new --> rca_in_progress : Root cause analysis started (5-Why)
    rca_in_progress --> known_error : Root cause & workaround documented (KEDB)
    known_error --> pending_change : RFC submitted for permanent fix (CHG#)
    pending_change --> resolved : Change successfully deployed
    rca_in_progress --> resolved : Directly resolved
    resolved --> closed : Post-resolution verification completed
```

---

## 3. Step-by-Step Workflows by Role

### 3.1 For Problem Managers, Teamleads & 2nd/3rd-Level Agents
1. **Create a Problem & group related Incidents (`/problems/create`):**
   * Create a new Problem (or click **"Create Problem from Incident"** directly inside an Incident, or link an existing **open Problem** right away using the searchable dropdown). If the underlying ticket was initially logged as a **Service Request (`SRQ#`)**, you can use the combined single-step action (*Reclassify as Incident & Create/Link Problem*) inside its **"Escalation & Links"** card to perform both steps atomically — using the same searchable dropdown of open Problems.
   * In the **Linked Incidents** section, attach all individual reports (`INC#`) sharing the same symptom pattern, as well as the affected **CMDB assets** (`/problems/{id}/link-ci`).
2. **Conduct a structured Root Cause Analysis using the 5-Why method (`/problems/{id}`):**
   * Transition the status to **Root Cause Analysis in Progress (`rca_in_progress`)**.
   * Step by step, document the **5-Why causal chain** (*Why did the service fail? -> Why did the transaction log storage fill up? -> Why did log rotation not trigger? ...*) until the true technical or organizational **Root Cause** is established.
3. **Document a workaround & broadcast it in 1 click (`/problems/{id}/broadcast-workaround`):**
   * Once an interim solution is found, enter it in the **Workaround** field.
   * Click **"Broadcast Workaround to All Linked Incidents"**. You can choose whether the text is posted as an *internal agent note* or a *public customer comment* across all linked Incidents.
4. **Publish to the KEDB & initiate a Change Request (RFC):**
   * Click **"Publish to KEDB"** (`/problems/{id}/publish-kedb`) so the workaround is immediately searchable across the entire Service Desk and in the Knowledge Base.
   * If the permanent fix requires modifying production systems, click **"Create Change Request (RFC)"** (`/problems/{id}/create-change`). The Problem automatically transitions to `pending_change`.
5. **Resolve the Problem & auto-close linked Incidents (`/problems/{id}/resolve`):**
   * Once the underlying cause has been permanently eliminated, document the **Permanent Fix**.
   * Optionally enable the checkbox **"Automatically mark all open linked Incidents as Resolved with this resolution"** — saving the Service Desk from manually closing dozens of individual tickets.

---

## 4. Module Integrations, SLAs & Notifications

* **Ticketing (`01_ticketing`):** Bidirectional 1:n linkage between a Problem and its Incidents, including workaround broadcasting and cascading resolution.
* **Knowledge Base (`05_knowledge_base`):** Synchronizes Known Errors (`is_known_error = 1`) directly with the Knowledge Base for fast reuse in 1st-level support.
* **Enterprise Change Management (`02_change_management`):** Links the remediating Change (`CHG#`) directly to the Problem record.
* **Major Incident Management (`10_major_incidents`):** Upon completing a Post-Incident Review (PIR) after a Major Incident, a follow-up Problem (`PRB#`) can be automatically created for in-depth root cause elimination.

---

## 5. Best Practices & Frequently Asked Questions (FAQ)

* **When should I create a Problem instead of a regular Incident?**  
  Whenever **multiple similar Incidents** occur within a short timeframe (trend), when a **Major Incident (`P1`)** requires thorough post-outage investigation after immediate service restoration, or when an outage was temporarily bypassed (e.g., via restart) while the true underlying cause remains unknown.
* **What happens to already closed Incidents when I broadcast a workaround?**  
  Workaround broadcasting and automatic cascading closure specifically target currently **open** linked Incidents; historical tickets that are already closed remain untouched.
