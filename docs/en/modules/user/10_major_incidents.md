# User Module Manual: 10. Major Incident Management (MIM) & Live War Room

> **Version:** 1.6.2  
> **Target Audience:** Agent, Teamlead, Incident Commander, Approver, Auditor  
> **Scope:** Operational use of system module `SystemModule::MAJOR_INCIDENTS` (`major_incidents`)  
> **Related Documents:** [Admin Manual: Major Incidents](../admin/10_major_incidents.md) · [User Manual](../../USER_MANUAL.md)

---

## 1. Module Overview & Routes

The **Major Incident Management & Live War Room (`major_incidents`)** module provides a highly structured crisis workflow for business-critical outages (**Priority P1 / Major Incidents**). It supports formally appointing an **Incident Commander**, coordinates interdisciplinary response teams (*Incident Swarming*) inside a second-accurate **Live War Room**, orchestrates scheduled **Stakeholder Broadcasts** (30/60-minute cadence), and ensures structured follow-up through the **Post-Incident Review (PIR)**.

| Feature Area | URL Path | Responsible Controller | Primary Target Audience |
| :--- | :--- | :--- | :--- |
| **Crisis Cockpit (Major Incident Overview)** | `/major-incidents` | `MajorIncidentController` | Agent, Teamlead, Incident Commander, Auditor |
| **Declare Ticket as Major Incident** | `/tickets/{id}/declare-major` | `MajorIncidentController` | Teamlead, Incident Commander, Agent |
| **Live War Room (Timeline, Swarm & Comms)** | `/major-incidents/{id}/war-room` | `MajorIncidentController` | Incident Commander, Swarm Team, Teamlead |
| **Post-Incident Review (PIR & Lessons Learned)** | `/major-incidents/{id}/pir` | `MajorIncidentController` | Incident Commander, Teamlead, Auditor |
| **Real-Time War Room Updates (API)** | `/api/major-incidents/{id}/*` | `MajorIncidentApiController` | Incident Commander, Swarm Team |

---

## 2. Concepts, Data Model & Status Lifecycle

### 2.1 Crisis Role Allocation (Incident Swarming)
To ensure technical specialists can diagnose and resolve a critical outage without distraction, the MIM module cleanly separates responsibilities:
* **Incident Commander (IC):** Holds overall responsibility for coordination in the War Room, makes escalation decisions, and drives status transitions.
* **Communications Lead (Comms):** Drafts regular management and customer updates (Stakeholder Broadcasts) and maintains the Status Page.
* **Technical Lead / Scribe & Subject Matter Experts (SMEs):** Focus on technical isolation (network, database, application, security) and document hypotheses and findings in the live timeline.

### 2.2 The 4-Phase Crisis Lifecycle (`MajorIncidentStatus`)

```mermaid
stateDiagram-v2
    [*] --> declared : Declared from P1 Incident (War Room opened)
    declared --> investigating : Swarm team investigates & isolates root cause
    investigating --> mitigating : Emergency action / workaround / Emergency Change deployed
    mitigating --> resolved : Normal operations restored (transition to PIR)
    resolved --> pir_completed : Post-Incident Review & Lessons Learned completed
```

---

## 3. Step-by-Step Workflows by Role

### 3.1 Declaring a Major Incident (`/tickets/{id}`)
1. Open the affected Incident ticket (`/tickets/{id}`). If the report was mistakenly logged as a **Service Request (`SRQ#`)**, the **"Escalation & Links"** card also provides the combined single-step action **"Reclassify as Incident & Declare Major Incident"** (`/tickets/{id}/reclassify-and-declare-major`) when both `ticket.reclassify` and `major_incident.declare` (with an active Team Lead mandate) are present.
2. In the sidebar under **Major Incident**, click **"Declare as Major Incident"** or open the combined escalation form.
3. In the modal dialog, confirm the responsible **Incident Commander**, optionally enter a direct link to the audio/video crisis bridge (e.g., Microsoft Teams / Webex conference URL) as well as the estimated business impact, and open the War Room.

### 3.2 Coordination in the Live War Room (`/major-incidents/{id}/war-room`)
1. **Assemble the Swarm Team:**
   * In the **Swarm Roster** panel, assign the required specialists to their crisis roles (*Incident Commander*, *Communications Lead*, *Technical Lead*, *Network/DB/App SME*).
2. **Maintain the second-accurate Crisis Timeline (Log):**
   * Each participant records key observations, ruled-out hypotheses, executed configuration steps, and decisions as typed timeline entries (*Finding*, *Action*, *Decision*, *Milestone*).
   * Every entry is stored with an exact UTC timestamp for the subsequent PIR and audit trail.
3. **Send scheduled Stakeholder Broadcasts (30-/60-minute timer):**
   * A visual countdown in the War Room reminds the *Communications Lead* when the next management update is due.
   * Compose the status update (*Current Impact*, *Ongoing Action*, *Next Update at HH:MM*) and distribute it with one click to the crisis distribution list and optionally as a banner on the **Status Page (`/status`)**.

### 3.3 Concluding Restoration & Completing the Post-Incident Review (`/major-incidents/{id}/pir`)
1. Once normal operations are restored, the Incident Commander updates the War Room status to **Resolved (`resolved`)**.
2. Open the **Post-Incident Review (`/major-incidents/{id}/pir`)**:
   * **Automated Metrics:** The system automatically calculates **Time-to-Detect (TTD)**, **Time-to-Engage (TTE)**, and **Time-to-Mitigate (TTM)** from the War Room timeline.
   * **Document Lessons Learned:** Record *what went well*, *where delays occurred*, and which *preventive actions* were agreed upon.
   * **1-Click Follow-Up Processes:** Generate a **Problem ticket (`PRB#`)** directly from the PIR for deep root cause elimination before marking the PIR as **Completed (`pir_completed`)**.

---

## 4. Module Integrations, SLAs & Notifications

* **Ticketing (`01_ticketing`):** The triggering ticket is marked as the leading Master Incident; affected individual user reports are bundled as child tickets.
* **Status Page (`07_status_page`):** Direct integration for publishing `major_outage` status updates and global portal alert banners.
* **Enterprise Change Management (`02_change_management`):** If service restoration requires an immediate production intervention, an **Emergency Change** can be launched directly from the War Room on a fast-track workflow.
* **Outbound Webhooks (`00_base`):** The `major_incident.declared` event can automatically dispatch real-time alerts into Microsoft Teams, Slack, or PagerDuty channels.

---

## 5. Best Practices & Frequently Asked Questions (FAQ)

* **Why can't entries in the War Room timeline be deleted afterward?**  
  The War Room timeline serves as an audit-proof, real-time operational log (black-box principle). If an earlier assumption turns out to be incorrect, simply append a new timeline entry of type *Finding / Correction*.
* **Can I export a completed Post-Incident Review as a report?**  
  Yes. Clicking **"Print Report / PDF Export"** in the PIR view generates a cleanly formatted executive summary report including the complete chronological timeline and recovery metrics.
