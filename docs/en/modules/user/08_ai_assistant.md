# User Module Manual: 08. Artificial Intelligence & LLM Assistance

> **Version:** 1.6.0  
> **Target Audience:** Requester (Semantic Search), Agent, Teamlead, Approver (Procurement Departmental Reviewer), Auditor  
> **Scope:** Operational use of system module `SystemModule::AI_ASSISTANT` (`ai_assistant`)  
> **Related Documents:** [Admin Manual: AI & LLM Assistance](../admin/08_ai_assistant.md) · [User Manual](../../USER_MANUAL.md)

---

## 1. Module Overview & Routes

The **Artificial Intelligence & LLM Assistance (`ai_assistant`)** module supports end users, support agents, departmental reviewers, and security analysts with eight specialized, task-specific AI assistants. All features strictly comply with ServiceAnker's **6 mandatory AI guardrails** ([`docs/ai_guidelines.md`](../../../ai_guidelines.md)): **Human-in-the-Loop** (no autonomous write actions without human confirmation), **Assistance Doctrine** (editable drafts only), **On-Premise / Ollama-First** (data sovereignty), **Prompt Delimiter Isolation**, and complete **auditability** in the Audit Log.

| Feature Area | URL Path | Responsible Controller | Primary Target Audience |
| :--- | :--- | :--- | :--- |
| **Semantic Solution Search & Deflection** | `/api/smart-search`, `/api/deflection/track` | `SmartSearchApiController`, `DeflectionController` | Requester, Agent |
| **AI Ticket Summary (3-Point Digest)** | `/api/tickets/{id}/ai/summarize` | `TicketAiApiController` | Agent, Teamlead |
| **AI Triage & Categorization Suggestion** | `/api/tickets/{id}/ai/triage`, `/api/tickets/{id}/ai/apply-triage` | `TicketAiApiController` | Agent, Teamlead |
| **AI Reply & Email Draft** | `/api/tickets/{id}/ai/suggest-reply` | `TicketAiApiController` | Agent, Teamlead |
| **AI Knowledge Base Article Draft (KB Draft)** | `/api/tickets/{id}/ai/generate-kb-draft` | `TicketAiApiController` | Agent, Teamlead |
| **AI Document Analysis in Application Procurement** | `/api/app-procurement/ai/prefill-intake`, `/api/app-procurement/{id}/gates/{gateId}/ai-prefill` | `AppProcurementApiController` | Requester, Agent, Approver |
| **AI Advisory Summary & Triage Draft** | `/api/vulnerabilities/advisories/{id}/ai/{summary,triage-draft}` | `VulnerabilityApiController` | Agent, Teamlead, InfoSec |

---

## 2. Concepts, Data Model & Status Lifecycle

### 2.1 The 8 AI Task Profiles (`AiTask`)
1. **Semantic Search & Deflection (`smart_search`):** Translates everyday problem descriptions submitted by the Requester into precise technical terms and keywords to recommend matching Knowledge Base articles and Service Catalog items.
2. **Email & Reply Suggestion (`ticket_reply`):** Formulates a polite, approachable, technically sound reply draft incorporating the ticket history.
3. **Ticket Summary (`ticket_summary`):** Condenses long ticket histories into three structured key takeaways: *1. Initial Issue*, *2. Steps Taken So Far*, and *3. Next Open Action*.
4. **Intelligent Triage (`ticket_triage`):** Suggests the appropriate ticket type (Incident vs. Service Request), priority, and category based on the ticket's title and description.
5. **KB Article Generator (`kb_draft`):** Turns a successfully resolved ticket into an anonymized Knowledge Base draft (Problem Description, Root Cause, Step-by-Step Resolution).
6. **Procurement Document Analysis (`procurement_doc_analysis`):** Extracts structured fields from uploaded vendor documents (TOMs, Data Processing Agreements / DPAs, architecture sheets, quotes) for the intake questionnaire or departmental review gates (InfoSec, Data Protection, Architecture, Purchasing), including exact source citations.
7. **Advisory Summary (`vulnerability_advisory_summary`):** Produces a concise management and operations summary of incoming security advisories (core risk, affected components, recommended remediation).
8. **Vulnerability Triage Draft (`vulnerability_triage_draft`):** Suggests a non-binding triage assessment (`affected`, `not_affected`, `monitoring`) together with rationale and workaround drafts based on the advisory and local inventory context.

### 2.2 Mandatory Human-in-the-Loop Principle
No AI assistant ever autonomously changes a ticket status, sends an email, or makes an approval or triage decision. Every AI output appears as an **editable draft** in your form field. Only after you have reviewed the suggestion, adjusted it as needed, and actively saved or submitted it does the action take effect.

---

## 3. Step-by-Step Workflows by Role

### 3.1 For Support Agents & Teamleads: Using AI in Daily Ticket Handling
1. **Grasp long tickets in seconds (`/tickets/{id}`):**
   * When taking over a ticket with many comments (e.g., during a shift handover or escalation), click **"AI Summary"** in the AI assistant panel.
   * The system displays a compact 3-point overview without requiring you to read through dozens of individual messages.
2. **Review & apply a triage suggestion:**
   * In a new, unclassified ticket, click **"Suggest AI Triage"**.
   * Review the suggested ticket type, priority, and category, then explicitly confirm to apply it to the ticket.
3. **Generate a reply draft:**
   * In the email editor, click **"Suggest Reply"** (optionally adding brief guidance such as *"Ask for reboot and screenshot"*).
   * The generated text is inserted directly into the text field. Always review the content carefully before sending.
4. **Derive a Knowledge Base article from a resolved ticket:**
   * In a resolved ticket, click **"AI: Create KB Draft"**. The anonymized draft opens in a review modal before you save it as a draft article.

### 3.2 For Requesters & Departmental Reviewers in Application Procurement (`/app-procurement/{id}`)
1. Upload a vendor document (e.g., *Security Concept / TOMs*, *Data Processing Agreement (DPA)*, *Service Description*) during intake or in the procurement dossier.
2. In the intake form or your active review gate (e.g., *Information Security* or *Data Protection*), click **"Analyze Document with AI"**.
3. The extracted values are displayed as suggestions with **source citations (exact passage in the document)** and can be copied into the review fields with a single click.

### 3.3 For InfoSec & Vulnerability Triage (`/vulnerabilities/advisories/{id}`)
1. Open an incoming vulnerability advisory and click **"AI Summary"** or **"AI Triage Draft"**.
2. Review the generated draft against your inventory, refine the rationale and workaround, and only then save your formal triage decision.

---

## 4. Module Integrations, SLAs & Notifications

* **Graceful Degradation (Resilience):** If the local LLM backend (e.g., Ollama) is temporarily unreachable or an individual task profile has been disabled by an Administrator, ServiceAnker continues operating without interruption — for example, Smart Search seamlessly falls back to deterministic full-text and keyword search.
* **Auditability (`AuditLogController`):** Every accepted AI-assisted draft (KB draft, procurement prefill, vulnerability triage) is transparently flagged with `ai_assisted` in the Audit Log.

---

## 5. Best Practices & Frequently Asked Questions (FAQ)

* **Is ticket or procurement data sent to external cloud providers when using AI features?**  
  ServiceAnker follows a strict **On-Premise / Ollama-First architecture**. External cloud LLMs are strictly blocked server-side for confidential Service Centers. In addition, built-in PII redaction removes sensitive patterns before passing content to the language model.
* **Why don't I see the "Suggest Reply" button in my ticket?**  
  An Administrator can individually enable or disable each of the eight AI task profiles under `/admin/llm`, and individual Service Centers can disable AI features completely. Furthermore, ticket assistants require the respective functional permissions (`ticket.work` or `ticket.email.send`).
