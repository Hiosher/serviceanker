# Module Manual (Administration): 05. Knowledge Base

> **System Module:** `SystemModule::KNOWLEDGE_BASE` (`knowledge_base`)  
> **Module Switch:** `module.knowledge_base.enabled` · `.env`: `MODULE_KNOWLEDGE_BASE_ENABLED`  
> **Target Audience:** System Administrators (`admin`), Knowledge Managers (`teamlead`), Auditors (`revisor`)  
> **Corresponding User Manual:** [`docs/en/modules/user/05_knowledge_base.md`](../user/05_knowledge_base.md)  
> **Master References:** [`docs/en/ADMIN_MANUAL.md`](../../ADMIN_MANUAL.md) · [`docs/en/TECHNICAL_DOCUMENTATION.md`](../../TECHNICAL_DOCUMENTATION.md)

---

## 1. Architecture, Module Switches & Dependencies

The **Knowledge Base (`knowledge_base`)** module provides the infrastructure for editorial self-help articles, internal support runbooks, the **Known Error Database (KEDB)**, and the **Smart-Search Ticket Deflection Engine**. It leverages central category management (`CategoryService`) and, when the AI module is enabled, integrates closely with the semantic search and article-drafting assistant.

| Administration Area | URL Path | Responsible Admin / Domain Controller | Core Services & Tables |
| :--- | :--- | :--- | :--- |
| **Categories & Service Center Mapping** | `/admin/categories` | `CategoryController`, `CategoryApiController` | `CategoryService` (`categories`, `category_service_centers`) |
| **Knowledge Articles & KEDB Management** | `/kb`, `/kb/create`, `/kb/{id}/edit` | `KnowledgeBaseController` | `KnowledgeBaseService` (`kb_articles`, `kb_feedback`) |
| **Ticket Deflection & Smart Search API** | `/api/deflection/suggest`, `/api/search/smart` | `DeflectionController`, `SmartSearchApiController` | `TicketDeflectionService`, `SmartSearchService` |

---

## 2. Admin GUI & Module Configuration

### 2.1 Controlling Knowledge Categories & Service Center Scopes (`/admin/categories`)
1. Open `/admin/categories` and create categories with the **Scope** set to `Knowledge Base Only (kb)` or `Tickets & Knowledge Base (both)`.
2. **Global vs. Service Center–Specific Categories:**
   * Enable **“Globally Valid (`is_global`)”** if articles in this category should be visible across all areas.
   * Alternatively, assign the category specifically to individual **Service Centers** (e.g., *IT Service Desk*, *HR People Services*) so that when a user reports an Incident in that Service Center, the most relevant deflection articles are prioritized.

### 2.2 Optimizing the Ticket Deflection Engine
The Deflection Engine operates in two stages:
1. **Deterministic Keyword & Full-Text Matching (always active):**  
   Every published article and service catalog item provides a **Keywords** field. When authors maintain common synonyms and error codes there, live search delivers instant matches with minimal latency even without AI enabled.
2. **Semantic LLM Enhancement (optional via `SystemModule::AI_ASSISTANT`):**  
   When the `search_deflection` task is enabled under `/admin/llm`, the language model additionally analyzes user *intent* and maps everyday problem descriptions to existing categories and keywords.

### 2.3 Governance for Public Articles vs. Internal Runbooks & KEDB
* **`visibility = public`:** Accessible to all roles; included in end-user search and ticket deflection on `/tickets/create-incident`.
* **`visibility = internal`:** Visible only to support staff roles; never returned in end-user search results.
* **`is_known_error = 1` (KEDB):** Flags articles originating from Problem Management (`09_problem_management`) that document verified workarounds for known infrastructure or software defects.

---

## 3. RBAC Permission Matrix

| Permission Slug | Description | Default Roles |
| :--- | :--- | :--- |
| `kb.view` | Read and rate public Knowledge Base articles | All roles |
| `kb.view_internal` | View internal support runbooks and technical KEDB entries | `agent`, `teamlead`, `asset_manager`, `revisor`, `admin` |
| `kb.manage` | Create, edit, and publish Knowledge Base articles and Known Errors | `agent`, `teamlead`, `admin` |
| `deflection.use` | Retrieve live solution suggestions (Smart-Search Ticket Deflection) | All roles |
| `categories.manage` | Maintain categories and Service Center assignments under `/admin/categories` | `admin`, `teamlead` |

---

## 4. CLI Workers, Cron Jobs & Automation

The **Knowledge Base** module operates completely synchronously within the web and API request cycle and does not require a separate background cron job. Statistical deflection events (`deflection_logs`) and article ratings are immediately available in real time for reporting (`/reports`).

---

## 5. Operations, Audit Logging & Troubleshooting

* **Audit Compliance:** Every creation, content edit, visibility toggle (`internal` ↔ `public`), or deletion of a Knowledge Base article is logged in the `audit_logs` stream.
* **Troubleshooting – A newly created article does not appear as a suggestion when reporting an Incident:**  
  Verify the following three settings:
  1. Is the article status set to **Published (`is_published = 1`)**?
  2. Is visibility for end users set to **Public (`visibility = public`)**?
  3. Is the article's category either marked as **Global** or assigned to the selected **Service Center**?
