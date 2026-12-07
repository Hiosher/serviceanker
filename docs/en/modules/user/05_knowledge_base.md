# Module Manual (User): 05. Knowledge Base

> **System Module:** `SystemModule::KNOWLEDGE_BASE` (`knowledge_base`)  
> **Target Audience:** All Roles (Requester, Agent, Teamlead, Approver, Asset Manager, Auditor (Revisor), Administrator)  
> **Corresponding Admin Manual:** [`docs/en/modules/admin/05_knowledge_base.md`](../admin/05_knowledge_base.md)  
> **Full Reference:** [`docs/en/USER_MANUAL.md`](../../USER_MANUAL.md)

---

## 1. Module Overview & Routes

The **Knowledge Base (`knowledge_base`)** module brings together verified self-help guides (FAQs), technical resolution guides (runbooks), and documented error profiles (**Known Error Database – KEDB**) aligned with ITIL v4 (*Knowledge Management*). Through seamless integration into the incident intake flow (*Smart-Search Ticket Deflection*), it empowers end users to resolve issues themselves before a ticket is ever created.

| Functional Area | URL Path | Responsible Controller | Primary Target Audience |
| :--- | :--- | :--- | :--- |
| **Knowledge Base Portal & Search** | `/kb` | `KnowledgeBaseController` | All Users |
| **Read & Rate Knowledge Articles** | `/kb/{id}` | `KnowledgeBaseController` | All Users |
| **Author New Article / Known Error** | `/kb/create` | `KnowledgeBaseController` | Agent, Teamlead |
| **Edit & Publish Articles** | `/kb/{id}/edit` | `KnowledgeBaseController` | Agent, Teamlead |
| **Live Solution Search (Ticket Deflection)** | `/api/deflection/suggest`, `/api/search/smart` | `DeflectionController`, `SmartSearchApiController` | All Users |

---

## 2. Concepts, Data Model & Status Lifecycle

### 2.1 Visibility Levels & Article Types
* **Public Self-Help Articles (`visibility = public`):** Visible to all signed-in end users (Requesters). Written in clear, accessible language with step-by-step instructions (e.g., *"How to set up a VPN connection on Windows 11"*).
* **Internal Agent Runbooks (`visibility = internal`):** Visible strictly to support staff (`Agent`, `Teamlead`, `Asset Manager`, `Auditor (Revisor)`, `Admin`). Contain technical diagnostic procedures, server paths, or administrative instructions.
* **Known Error Database (`is_known_error = 1` / KEDB):** Documents confirmed root causes from Problem Management along with an immediately actionable **Workaround** until the underlying flaw is permanently resolved via a Change.

### 2.2 Category Scopes & Keywords
* Each Knowledge Base article belongs to a central category controlled by scopes (`kb` or `both`) and optional Service Center assignments.
* Configured **Keywords / Tags** (e.g., `outlook, certificate, password, vpn`) ensure the article surfaces immediately in both exact keyword searches and optional semantic AI intent detection.

---

## 3. Step-by-Step Workflows by Role

### 3.1 For End Users (Requesters): Finding Solutions & Using Self-Help
1. **Direct Search in the Knowledge Portal (`/kb`):**
   * Enter your question or error message into the central search bar, or filter by category (e.g., *Workplace & Hardware*, *Network & VPN*, *Email & Collaboration*).
   * The system simultaneously suggests matching **Knowledge Base Articles** for self-help alongside relevant **Service Catalog** offerings.
2. **Smart Search While Reporting an Incident (`/tickets/create-incident`):**
   * As soon as you start typing a title when reporting an Incident, ServiceAnker displays matching articles automatically.
   * Click a suggestion to read the guide directly in the side panel. If it resolves your issue, click **"Problem solved (no ticket needed)"** — this outcome is recorded anonymously as a *Ticket Deflection*.
3. **Provide Article Feedback (`/kb/{id}`):**
   * At the bottom of an article, click **"Was this article helpful? Yes / No"** so the editorial team can quickly identify outdated instructions.

### 3.2 For Agents & Specialists (Agents & Teamleads): Authoring & Maintaining Knowledge
1. **Create a New Article (`/kb/create`):**
   * Choose the **Category** and **Visibility** (*Public (all users)* vs. *Internal (staff only)*).
   * Add concise **Keywords** for the deflection engine.
   * Write the content in structured Markdown (headings, numbered lists, code blocks).
   * If you are documenting a known error with an interim solution, enable **"Mark as Known Error (KEDB)"** and record the symptom, root cause, and specific **Workaround**.
2. **AI-Assisted KB Article Draft from Resolved Tickets:**
   * Once a ticket has a sustainable resolution documented, click **"AI: Generate KB Article Draft"** inside the ticket view.
   * The AI assistant abstracts the problem and resolution (stripping personally identifiable information) into a structured draft that you can review, refine, and publish in the editor (*Human-in-the-Loop*).

---

## 4. Module Integrations, SLAs & Notifications

* **Ticketing (`01_ticketing`):** Agents can link Knowledge Base articles and Known Error workarounds directly to a ticket (`/tickets/{id}/link`), referencing the resolution text in the ticket timeline.
* **Problem Management (`09_problem_management`):** Any investigated Problem (`PRB#`) can generate or update a KEDB entry in the Knowledge Base with a single click.
* **Global Spotlight Search (`00_base`):** Pressing `Ctrl + K` searches published Knowledge Base articles in real time from anywhere in the application.

---

## 5. Best Practices & Frequently Asked Questions (FAQ)

* **Tip for High Ticket Deflection Rates:** In the article title and keywords, use the exact phrasing and error codes that end users typically type when reporting Incidents (e.g., *"Error 0x800f0922"* or *"Network drive missing"*).
* **Can end users see internal runbooks or technical workarounds?**  
  No. Articles marked *Internal (`internal`)* are strictly filtered out on the server side before delivery to the `requester` role — both in the `/kb` portal and in live search results.
* **Where can I find the ServiceAnker system and module manuals?**  
  Click the highlighted **"ServiceAnker Documentation Center & Manuals"** tile at the top of the Knowledge Base portal (`/kb`) or use the documentation link in the footer of the left sidebar to open the Documentation Center (`/documentation`).
