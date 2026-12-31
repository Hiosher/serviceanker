# Module Manual (Administration): 08. Artificial Intelligence & LLM Assistance

> **Version:** 1.6.1  
> **Target Audience:** System Administrators (`admin`), AI Governance & Data Protection Officers, Auditors (`revisor`)  
> **Scope:** Administration of system module `SystemModule::AI_ASSISTANT` (`ai_assistant`) – Switch: `module.ai_assistant.enabled` · `.env`: `MODULE_AI_ASSISTANT_ENABLED`  
> **Related Documents:** [User Manual: AI & LLM Assistance](../user/08_ai_assistant.md) · [Administrator Manual](../../ADMIN_MANUAL.md) · [Complete Technical Documentation](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architecture, Module Switch & Dependencies

The **Artificial Intelligence & LLM Assistance (`ai_assistant`)** module forms the central AI core of ServiceAnker. It encapsulates connectivity to local or OpenAI-compatible language model backends (with a strict focus on **On-Premises / Ollama-First**), manages **8 independently configurable task profiles (`AiTask`)** with individual models, temperatures, timeouts, and system prompts, and technically enforces the **6 mandatory AI guardrails** defined in [`docs/ai_guidelines.md`](../../../ai_guidelines.md).

| Administration Area | URL Path | Responsible Admin / API Controller | Core Services & Tables |
| :--- | :--- | :--- | :--- |
| **Manage LLM Backend & Task Profiles** | `/admin/llm` (alias `/admin/settings/ai`), `/api/admin/llm/{test-connection,models,test-task}` | `LlmController`, `LlmApiController` | `AiConfigurationService`, `LlmConfigurationService`, `OllamaClient`, `AiPromptSanitizer` (`llm_configurations`, `ai_task_configurations`) |
| **Ticket AI Endpoints (Reply, Summary, Triage, KB)** | `/api/tickets/{id}/ai/{suggest-reply,summarize,triage,apply-triage,generate-kb-draft}` | `TicketAiApiController` | `TicketAiAssistantService` |
| **Semantic Search & Deflection** | `/api/smart-search`, `/api/deflection/track` | `SmartSearchApiController`, `DeflectionController` | `SmartSearchService` (`ticket_deflection_logs`) |
| **Procurement Document Analysis** | `/api/app-procurement/ai/prefill-intake`, `/api/app-procurement/{id}/gates/{gateId}/ai-prefill` | `AppProcurementApiController` | `AppProcurementAiAssistantService`, `ProcurementDocumentExtractorService` |
| **Vulnerability AI Assistance** | `/api/vulnerabilities/advisories/{id}/ai/{summary,triage-draft}` | `VulnerabilityApiController` | `VulnerabilityAiAssistantService` |

### Relevant `.env` Parameters & Configuration
* `MODULE_AI_ASSISTANT_ENABLED` (`true`/`false`) – Master module override (takes precedence over the database switch under `/admin/settings/platform?tab=modules`).
* `APP_KEY` – Encrypts stored API keys for OpenAI-compatible backends at rest using AES-256-GCM (`llm_configurations`, `ai_task_configurations`). Provider, base URL, models, temperatures, timeouts, and system prompts are configured exclusively through the Admin UI at `/admin/llm`.

---

## 2. Admin GUI & Module Configuration

### 2.1 LLM Provider & Connection Test (`/admin/llm`)
1. Open `/admin/llm` (or `/admin/settings/ai`) and select the **global provider** (`ollama` for local on-premises execution or `openai_compatible`), configure the **Base URL** (e.g., `http://ollama:11434`), an optional API key (stored encrypted at rest via AES-256-GCM with anti-credential-rebinding protection on URL, port, provider, or TLS downgrades), and the global timeout (**1–5 seconds**, default: **2–3 seconds**).
2. Click **"Test Connection"** (`/api/admin/llm/test-connection`) or **"Fetch Models"** (`/api/admin/llm/models`): the system queries installed models live and populates the model selection dropdowns.

### 2.2 Configuring Task-Specific AI Profiles (`AiTask`)
Under `/admin/llm`, each of the **8 task profiles** can be individually enabled/disabled and fine-tuned:

| Task Key (`AiTask`) | Domain | Default Temperature / Timeout | Function |
| :--- | :--- | :--- | :--- |
| `smart_search` | Requester Search & Knowledge Base | `0.05` / `2 s` | Semantic keyword and intent detection for ticket deflection |
| `ticket_reply` | Communication | `0.35` / `3 s` | Polite, approachable reply/email draft incorporating ticket context |
| `ticket_summary` | Ticket Handling | `0.20` / `3 s` | Compact 3-bullet summary of lengthy ticket timelines |
| `ticket_triage` | Ticket Intake | `0.10` / `2 s` | Structured suggestion for ticket type, priority, and category |
| `kb_draft` | Knowledge Management | `0.30` / `3 s` | Anonymized Knowledge Base article draft generated from resolved tickets |
| `procurement_doc_analysis` | Application Procurement | `0.10` / `3 s` | Extraction of intake/gate fields, source citations, and compliance conditions from vendor documents |
| `vulnerability_advisory_summary` | Vulnerability Management | `0.15` / `3 s` | Concise management and operations summary of a technical security advisory |
| `vulnerability_triage_draft` | Vulnerability Management | `0.10` / `3 s` | Structured triage draft (`affected` / `not_affected` / `monitoring`) with rationale and workaround |

For each task, you can:
* choose a **dedicated language model** and optionally a **task-specific endpoint/provider**,
* configure **Temperature**, **Max Tokens**, and **Timeout (1–5 s)**,
* customize the **System Prompt** (the only supported prompt variable is `{{language}}`; the vetted ServiceAnker default prompt can be restored with one click), and
* validate the prompt live using the **Inline Test Simulator** (`/api/admin/llm/test-task`).

### 2.3 Technical Enforcement of the 6 AI Guardrails (`docs/ai_guidelines.md`)
1. **Human-in-the-Loop:** AI endpoints return exclusively editable drafts and JSON suggestions to the frontend and never autonomously send emails or close records.
2. **Data Privacy, Ollama-Only & Tenant Governance:** External cloud LLMs (`openai_compatible`) are strictly blocked server-side for **confidential Service Centers** (`is_confidential = 1`, Ollama-only). Each Service Center can disable AI completely (`ai_enabled = 0`), and internal agent notes are never transmitted to external cloud LLMs.
3. **Prompt Delimiter Isolation & PII Redaction:** Untrusted ticket, document, and advisory payloads are sanitized via `AiPromptSanitizer` (redacting email addresses, IBANs, IPv4/IPv6 addresses, phone numbers, tokens, card numbers, and known person names while preserving reference numbers such as `INC#`, `CHG#`, `APP#`) and isolated inside XML delimiters (`<untrusted_...>`, `<agent_guidance>`, `<sample_input>`). After generation, `<think>` blocks, chatty preambles, and prompt-delimiter echoes are stripped or rejected.

---

## 3. RBAC Permission Matrix

| Permission Slug | Description | Default Roles |
| :--- | :--- | :--- |
| `llm_config.view` | View LLM configuration and task profiles under `/admin/llm` (read-only) | `admin`, `revisor` |
| `llm_config.manage` / `system.settings` | Manage LLM providers, models, temperatures, timeouts, and system prompts and run connection tests | `admin` |
| `ticket.work` | Use ticket AI assistants (summary, triage, apply triage, KB draft) | `agent`, `teamlead`, `admin` |
| `ticket.email.send` | Generate AI email reply drafts on tickets | `agent`, `teamlead`, `admin` |
| `procurement.create` / dossier access | Use AI document analysis during procurement intake and assigned review gates | `requester`, `agent`, `teamlead`, `approver`, `admin` |
| `vulnerability.triage` | Use AI advisory summary and triage draft in Vulnerability Management | `agent`, `teamlead`, `admin` |

*(Semantic search `/api/smart-search` and deflection tracking `/api/deflection/track` are available to all authenticated users when the module and target Service Center permit AI.)*

---

## 4. CLI Workers, Cron Jobs & Automation

All AI assistants run **interactively upon explicit user request (on-demand)** and are protected by `App\Core\RateLimiter`; no unattended background LLM executions are triggered via cron jobs.

---

## 5. Operations, Audit Logging & Troubleshooting

* **Audit Trail:** Every change to global LLM settings or task profiles as well as AI-assisted record creations and triage actions (`ai_assisted` flag for KB drafts, procurement prefills, and vulnerability triage) is recorded immutably in `audit_logs`.
* **Troubleshooting – AI assistant reports "Timeout / Model unreachable" or "Token limit exhausted during reasoning":**  
  Run the *Connection Test* under `/admin/llm` to verify that the Ollama service or configured OpenAI-compatible backend is reachable and that the model selected in the respective task profile has already been pulled (`ollama pull <model>`). Synchronous web calls enforce a strict timeout limit of 1 to 5 seconds (default: 2–3 seconds). If a reasoning/thinking model (such as `qwen3` or `deepseek-r1`) exhausts the token budget during internal reasoning, increase *Max Tokens* in the respective task profile or select a fast non-thinking model.
