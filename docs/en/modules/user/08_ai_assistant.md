# User Module Manual: 08. Artificial Intelligence & LLM Assistance

> **System Module:** `SystemModule::AI_ASSISTANT` (`ai_assistant`)  
> **Target Audience:** Requester (Semantic Search), Agent, Teamlead, Approver (Procurement Departmental Reviewer), Auditor  
> **Corresponding Admin Manual:** [`docs/en/modules/admin/08_ai_assistant.md`](../admin/08_ai_assistant.md)  
> **Complete Reference:** [`docs/en/USER_MANUAL.md`](../../USER_MANUAL.md)

---

## 1. Module Overview & Routes

The **Artificial Intelligence & LLM Assistance (`ai_assistant`)** module supports end users, support agents, and departmental reviewers with six specialized, task-specific AI assistants. All features strictly comply with ServiceAnker's **6 mandatory AI guardrails** ([`docs/ai_guidelines.md`](../../../ai_guidelines.md)): **Human-in-the-Loop** (no autonomous write actions without human confirmation), **Assistance Doctrine** (editable drafts only), **On-Premise / Ollama-First** (data sovereignty), **Prompt Delimiter Isolation**, and complete **auditability** in the Audit Log.

| Feature Area | URL Path | Responsible Controller | Primary Target Audience |
| :--- | :--- | :--- | :--- |
| **Semantic Solution Search & Deflection** | `/api/deflection/suggest`, `/api/search/smart` | `DeflectionController`, `SmartSearchApiController` | Requester, Agent |
| **AI Ticket Summary (3-Point Digest)** | `/api/tickets/{id}/ai/summary` | `TicketAiApiController` | Agent, Teamlead, Approver |
| **AI Triage & Categorization Suggestion** | `/api/tickets/{id}/ai/triage` | `TicketAiApiController` | Agent, Teamlead |
| **AI Reply & Email Draft** | `/api/tickets/{id}/ai/reply` | `TicketAiApiController` | Agent, Teamlead |
| **AI Knowledge Base Article Draft (KB Draft)** | `/api/tickets/{id}/ai/kb-draft` | `TicketAiApiController` | Agent, Teamlead |
| **AI Document Analysis in Application Procurement** | `/api/app-procurement/{id}/analyze-doc` | `AppProcurementApiController` | Requester, Agent, Approver |

---

## 2. Concepts, Data Model & Status Lifecycle

### 2.1 The 6 AI Task Profiles (`AiTask`)
1. **Semantic Search & Deflection (`search_deflection`):** Translates everyday problem descriptions submitted by the Requester into precise technical terms and keywords to recommend matching Knowledge Base articles and Service Catalog items.
2. **Ticket Summary (`ticket_summary`):** Condenses long ticket histories into three structured key takeaways: *1. Initial Issue*, *2. Steps Taken So Far*, and *3. Next Open Action*.
3. **Intelligent Triage (`ticket_triage`):** Suggests the appropriate category, urgency, impact, and responsible Service Center based on the ticket's title and description, complete with a brief rationale.
4. **Email & Comment Reply Suggestion (`reply_suggestion`):** Formulates a polite, approachable, technically sound reply draft incorporating linked Knowledge Base articles.
5. **KB Article Generator (`kb_draft`):** Turns a successfully resolved ticket into an anonymized Knowledge Base draft (Problem Description, Root Cause, Step-by-Step Resolution).
6. **Procurement Document Analysis (`procurement_doc_analysis`):** Extracts structured fields from uploaded vendor documents (TOMs, Data Processing Agreements / DPAs, architecture sheets, quotes) for the intake questionnaire or departmental review gates (InfoSec, Data Protection, Architecture, Purchasing), including exact source citations.

### 2.2 Mandatory Human-in-the-Loop Principle
No AI assistant ever autonomously changes a ticket status, sends an email, or makes an approval decision. Every AI output appears as an **editable draft** in your form field. Only after you have reviewed the suggestion, adjusted it as needed, and actively saved or submitted it does the action take effect.

---

## 3. Step-by-Step Workflows by Role

### 3.1 For Support Agents & Teamleads: Using AI in Daily Ticket Handling
1. **Grasp long tickets in seconds (`/tickets/{id}`):**
   * When taking over a ticket with many comments (e.g., during a shift handover or escalation), click **"AI Summary"** in the ticket header.
   * The system displays a compact 3-point overview without requiring you to read through dozens of individual messages.
2. **Review & apply a triage suggestion:**
   * In a new, unclassified ticket, click **"Suggest AI Triage"**.
   * Review the suggested category, priority, and target Service Center. One click on **"Apply Suggestion to Form"** prefills the corresponding dropdown fields.
3. **Generate a reply draft:**
   * Above the comment or email editor, click **"Suggest Reply"** (optionally adding a brief cue such as *"Ask for reboot and screenshot"*).
   * The generated text is inserted directly into the text field. Always review the content carefully before sending.
4. **Derive a Knowledge Base article from a resolved ticket:**
   * In a resolved ticket, click **"AI: Create KB Draft"**. You are taken directly to the Knowledge Base creation page (`/kb/create`) with prefilled, anonymized fields.

### 3.2 For Requesters & Departmental Reviewers in Application Procurement (`/app-procurement/{id}`)
1. Upload a vendor document (e.g., *Security Concept / TOMs*, *Data Processing Agreement (DPA)*, *Service Description*) as a PDF or text file in the procurement dossier.
2. In the intake form or your active review gate (e.g., *Information Security* or *Data Protection*), click **"Analyze Document with AI"**.
3. The extracted values are displayed as suggestions with **source citations (exact passage in the document)** and can be copied into the review fields with a single click.

---

## 4. Module Integrations, SLAs & Notifications

* **Graceful Degradation (Resilience):** If the local LLM backend (e.g., Ollama) is temporarily unreachable or an individual task profile has been disabled by an Administrator, ServiceAnker continues operating without interruption — for example, Smart Search seamlessly falls back to deterministic full-text and keyword search.
* **Auditability (`AuditLogController`):** Every invocation of an AI assistant transparently records the task type used, the model, the response time, and whether a suggestion was generated in the Audit Log.

---

## 5. Best Practices & Frequently Asked Questions (FAQ)

* **Is ticket data sent to external cloud providers when using AI features?**  
  ServiceAnker follows a strict **On-Premise / Ollama-First architecture**. By default, processing takes place locally on your own infrastructure. In addition, built-in PII redaction removes sensitive patterns before passing content to the language model.
* **Why don't I see the "Suggest Reply" button in my ticket?**  
  An Administrator can individually enable or disable each of the six AI task profiles under `/admin/llm`. Furthermore, the feature is only available to users with the `ai.assistant.use` permission.
