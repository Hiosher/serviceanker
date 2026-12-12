# Module Manual (Administration): 08. Artificial Intelligence & LLM Assistance

> **Version:** 1.2.0  
> **Target Audience:** System Administrators (`admin`), AI Governance & Data Protection Officers, Auditors (`revisor`)  
> **Scope:** Administration of system module `SystemModule::AI_ASSISTANT` (`ai_assistant`) – Switch: `module.ai_assistant.enabled` · `.env`: `MODULE_AI_ASSISTANT_ENABLED`  
> **Related Documents:** [User Manual: AI & LLM Assistance](../user/08_ai_assistant.md) · [Administrator Manual](../../ADMIN_MANUAL.md) · [Complete Technical Documentation](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architecture, Module Switch & Dependencies

The **Artificial Intelligence & LLM Assistance (`ai_assistant`)** module forms the central AI core of ServiceAnker. It encapsulates connectivity to local or OpenAI-compatible language model backends (with a strict focus on **On-Premises / Ollama-First**), manages **6 independently configurable task profiles (`AiTask`)** with individual models, temperatures, timeouts, and system prompts, and technically enforces the **6 mandatory AI guardrails** defined in [`docs/ai_guidelines.md`](../../../ai_guidelines.md).

| Administration Area | URL Path | Responsible Admin / API Controller | Core Services & Tables |
| :--- | :--- | :--- | :--- |
| **Manage LLM Backend & Task Profiles** | `/admin/llm` | `LlmController`, `LlmApiController` | `LlmAssistantService`, `AiTaskConfigurationService`, `TicketAiAssistantService`, `ProcurementDocumentExtractorService` (`ai_task_configurations`) |
| **Ticket AI Endpoints (Summary, Triage, Reply, KB)** | `/api/tickets/{id}/ai/*` | `TicketAiApiController` | `TicketAiAssistantService` |
| **Semantic Search & Deflection** | `/api/deflection/suggest`, `/api/search/smart` | `DeflectionController`, `SmartSearchApiController` | `TicketDeflectionService`, `SmartSearchService` |
| **Procurement Document Analysis** | `/api/app-procurement/{id}/analyze-doc` | `AppProcurementApiController` | `ProcurementDocumentExtractorService` |

### Relevant `.env` Parameters
* `MODULE_AI_ASSISTANT_ENABLED` (`true`/`false`) – Master module override.
* `LLM_ENABLED`, `LLM_PROVIDER` (`ollama` / `openai_compatible`), `LLM_BASE_URL` (e.g., `http://ollama:11434`), `LLM_DEFAULT_MODEL` (e.g., `llama3.2:latest` or `qwen2.5:7b`), `LLM_TIMEOUT_SECONDS`.

---

## 2. Admin GUI & Module Configuration

### 2.1 LLM Provider & Connection Test (`/admin/llm`)
1. Open `/admin/llm` and configure the **Base Endpoint** (e.g., local Ollama server `http://localhost:11434`), an optional API key (stored encrypted at rest using AES-256-GCM), and the global timeout (recommended: 5–15 seconds).
2. Click **"Test Connection & Fetch Models"** (`/api/admin/llm/models`): the system queries the Ollama/LLM server live for installed models and populates the model selection dropdowns.

### 2.2 Configuring Task-Specific AI Profiles (`AiTask`)
Under `/admin/llm`, each of the **6 task profiles** can be individually enabled/disabled and fine-tuned:

| Task Key (`AiTask`) | Domain | Recommended Temperature | Function |
| :--- | :--- | :--- | :--- |
| `search_deflection` | Requester Search & Knowledge Base | `0.1` – `0.2` | Semantic keyword and intent detection for ticket deflection |
| `ticket_summary` | Ticket Handling | `0.2` | Compact 3-bullet summary of lengthy ticket timelines |
| `ticket_triage` | Ticket Intake | `0.1` | Structured suggestion for category, priority, and Service Center |
| `reply_suggestion` | Communication | `0.3` – `0.4` | Polite, approachable reply/email draft incorporating Knowledge Base context |
| `kb_draft` | Knowledge Management | `0.3` | Anonymized Knowledge Base article draft generated from resolved tickets |
| `procurement_doc_analysis` | Application Procurement | `0.1` | Extraction of intake/gate fields, source citations, and compliance conditions from TOMs, DPAs, and vendor product sheets |

For each task, you can:
* choose a **dedicated language model** (for example, a fast 3B/7B model for search/triage and a larger model for document analysis),
* configure **Temperature** and **Max Tokens**, and
* customize the **System Prompt** (or reset it to the vetted ServiceAnker default prompt with one click).

### 2.3 Technical Enforcement of the 6 AI Guardrails (`docs/ai_guidelines.md`)
1. **Human-in-the-Loop:** AI endpoints return exclusively JSON suggestions to the frontend and never perform direct database updates on business records.
2. **Prompt Delimiter Isolation:** User inputs and document text are strictly wrapped in XML delimiters (`<user_input>...</user_input>`) to mitigate prompt injection attacks.
3. **PII Redaction & Output Hygiene:** Before sending payloads to the model, the service masks sensitive patterns (email addresses, IBANs, IPv4 addresses, and phone numbers) while preserving reference numbers (`INC#`, `CHG#`, `APP#`) and ISO dates. After generation, reasoning `<think>` blocks, chatty preambles, and erroneous XML prompt echoes are stripped or rejected so broken summaries are never cached.

---

## 3. RBAC Permission Matrix

| Permission Slug | Description | Default Roles |
| :--- | :--- | :--- |
| `deflection.use` | Use semantic solution search (Smart Search) | All roles |
| `ai.assistant.use` | Invoke Agent assistants (summary, triage, reply draft, KB draft, document analysis) | `agent`, `teamlead`, `approver`, `admin` |
| `llm.manage` | Configure LLM provider, models, temperatures, and system prompts under `/admin/llm` | `admin` |

---

## 4. CLI Workers, Cron Jobs & Automation

All AI assistants run **interactively upon explicit user request (on-demand)**; no unattended background LLM executions are triggered via cron jobs.

---

## 5. Operations, Audit Logging & Troubleshooting

* **Audit Trail:** Every configuration change to a task profile (`ai.task.updated`) as well as every production AI invocation (`ai.task.executed` including task name, model, duration in ms, and success status) is recorded in the `audit_logs` stream.
* **Troubleshooting – AI assistant reports "Timeout / Model unreachable" or "Token limit exhausted during reasoning":**  
  Run the *Connection Test* under `/admin/llm` to verify that the Ollama service or configured OpenAI-compatible backend is reachable and that the model selected in the respective task profile has already been pulled (`ollama pull <model>`). For large PDF documents in `procurement_doc_analysis`, a timeout of up to 30 seconds is recommended. If a reasoning/thinking model (such as `qwen3` or `deepseek-r1`) exhausts the token budget during internal reasoning, increase *Max Tokens* in the respective task profile or select a fast non-thinking model.
