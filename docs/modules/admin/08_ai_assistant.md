# Modul-Handbuch (Administration): 08. Künstliche Intelligenz & LLM-Assistenz

> **Version:** 1.6.1  
> **Zielgruppe:** Systemadministratoren (`admin`), KI-Governance- & Datenschutzbeauftragte, Revisoren (`revisor`)  
> **Gültigkeitsbereich:** Administration des Systemmoduls `SystemModule::AI_ASSISTANT` (`ai_assistant`) – Schalter: `module.ai_assistant.enabled` · `.env`: `MODULE_AI_ASSISTANT_ENABLED`  
> **Verwandte Dokumente:** [Benutzer-Handbuch: KI & LLM-Assistenz](../user/08_ai_assistant.md) · [Administrator-Handbuch](../../ADMIN_MANUAL.md) · [Technische Gesamtdokumentation](../../TECHNICAL_DOCUMENTATION.md) · [KI- & LLM-Leitplanken](../../ai_guidelines.md)

---

## 1. Architektur, Modul-Schalter & Abhängigkeiten

Das Modul **Künstliche Intelligenz & LLM-Assistenz (`ai_assistant`)** bildet den zentralen KI-Core von ServiceAnker. Es kapselt die Anbindung lokaler oder OpenAI-kompatibler Sprachmodell-Backends (mit striktem Fokus auf **On-Premises / Ollama-First**), verwaltet **8 unabhängig konfigurierbare Aufgabenprofile (`AiTask`)** mit individuellen Modellen, Temperaturen, Timeouts und System-Prompts und setzt die **6 verbindlichen KI-Leitplanken** aus `docs/ai_guidelines.md` technisch durch.

| Verwaltungsbereich | URL-Pfad | Zuständiger Admin-/API-Controller | Kern-Services & Tabellen |
| :--- | :--- | :--- | :--- |
| **LLM-Backend & Task-Profile verwalten** | `/admin/llm` (Alias `/admin/settings/ai`), `/api/admin/llm/{test-connection,models,test-task}` | `LlmController`, `LlmApiController` | `AiConfigurationService`, `LlmConfigurationService`, `OllamaClient`, `AiPromptSanitizer` (`llm_configurations`, `ai_task_configurations`) |
| **Ticket-KI-Endpunkte (Antwort, Zusammenfassung, Triage, KB)** | `/api/tickets/{id}/ai/{suggest-reply,summarize,triage,apply-triage,generate-kb-draft}` | `TicketAiApiController` | `TicketAiAssistantService` |
| **Semantische Suche & Deflection** | `/api/smart-search`, `/api/deflection/track` | `SmartSearchApiController`, `DeflectionController` | `SmartSearchService` (`ticket_deflection_logs`) |
| **Beschaffungs-Dokumentenauswertung** | `/api/app-procurement/ai/prefill-intake`, `/api/app-procurement/{id}/gates/{gateId}/ai-prefill` | `AppProcurementApiController` | `AppProcurementAiAssistantService`, `ProcurementDocumentExtractorService` |
| **Schwachstellen-KI-Assistenz** | `/api/vulnerabilities/advisories/{id}/ai/{summary,triage-draft}` | `VulnerabilityApiController` | `VulnerabilityAiAssistantService` |

### Relevante `.env`-Parameter & Konfiguration
* `MODULE_AI_ASSISTANT_ENABLED` (`true`/`false`) – Übergeordneter Modul-Override (hat Vorrang vor dem Datenbank-Schalter unter `/admin/settings/platform?tab=modules`).
* `APP_KEY` – Verschlüsselt gespeicherte API-Keys für OpenAI-kompatible Backends per AES-256-GCM in der Datenbank (`llm_configurations`, `ai_task_configurations`). Provider, Basis-URL, Modelle, Temperaturen, Timeouts und System-Prompts werden vollständig über die Admin-Weboberfläche unter `/admin/llm` verwaltet.

---

## 2. Admin-GUI & Modul-Konfiguration

### 2.1 LLM-Provider & Verbindungstest (`/admin/llm`)
1. Öffne `/admin/llm` (oder `/admin/settings/ai`) und wähle den **globalen Provider** (`ollama` für lokalen On-Premises-Betrieb oder `openai_compatible`), konfiguriere die **Basis-URL** (z. B. `http://ollama:11434`), einen optionalen API-Key (wird AES-256-GCM verschlüsselt gespeichert; bei URL-, Port-, Provider- oder TLS-Downgrade-Änderung greift Anti-Credential-Rebinding) sowie das globale Timeout (**1–5 Sekunden**, Standard: **2–3 Sekunden**).
2. Klicke auf **„Verbindung testen“** (`/api/admin/llm/test-connection`) bzw. **„Modelle abrufen“** (`/api/admin/llm/models`): Das System fragt live die installierten Modelle ab und füllt die Modell-Auswahllisten.

### 2.2 Aufgabenspezifische KI-Profile konfigurieren (`AiTask`)
Unter `/admin/llm` lässt sich jedes der **8 Aufgabenprofile** einzeln aktivieren/deaktivieren und feinjustieren:

| Task-Schlüssel (`AiTask`) | Fachbereich | Standard-Temperatur / Timeout | Funktion |
| :--- | :--- | :--- | :--- |
| `smart_search` | Melder-Suche & KB | `0.05` / `2 s` | Semantische Keyword- & Absichtserkennung für Ticket-Deflection |
| `ticket_reply` | Kommunikation | `0.35` / `3 s` | Höflicher E-Mail-/Antwortentwurf im „Du“-Stil inkl. Kontext |
| `ticket_summary` | Ticket-Bearbeitung | `0.20` / `3 s` | Kompakte 3-Punkte-Zusammenfassung langer Ticket-Verläufe |
| `ticket_triage` | Ticket-Eingang | `0.10` / `2 s` | Strukturierter Vorschlag für Typ, Priorität & Kategorie |
| `kb_draft` | Wissensmanagement | `0.30` / `3 s` | Anonymisierter Wissensartikel-Entwurf aus gelösten Tickets |
| `procurement_doc_analysis` | Anwendungsbeschaffung | `0.10` / `3 s` | Extraktion von Intake-/Gate-Feldern, Quellenbelegen & Auflagen aus Herstellerdokumenten |
| `vulnerability_advisory_summary` | Schwachstellenmanagement | `0.15` / `3 s` | Sachliche Management-/Betriebs-Zusammenfassung eines Advisories |
| `vulnerability_triage_draft` | Schwachstellenmanagement | `0.10` / `3 s` | Strukturierter Triage-Entwurf (`affected` / `not_affected` / `monitoring`) samt Begründung & Workaround |

Für jeden Task kannst du:
* ein **eigenes Sprachmodell** und optional einen **abweichenden Endpunkt/Provider** wählen,
* **Temperatur**, **Max. Tokens** und **Timeout (1–5 s)** festlegen,
* den **System-Prompt** anpassen (einzig zulässige Prompt-Variable ist `{{language}}`; per 1-Klick lässt sich jederzeit der geprüfte Standard-Prompt wiederherstellen) sowie
* den Prompt über den **Inline-Test-Simulator** (`/api/admin/llm/test-task`) mit Beispieltext prüfen.

### 2.3 Technische Durchsetzung der 6 KI-Leitplanken (`docs/ai_guidelines.md`)
1. **Human-in-the-Loop:** KI-Endpunkte liefern ausschließlich Entwürfe und JSON-Vorschläge an das Frontend zurück und versenden niemals autonom E-Mails oder schließen Vorgänge.
2. **Datenschutz, Ollama-Only & Mandanten-Governance:** Externe Cloud-LLMs (`openai_compatible`) werden für **vertrauliche Service-Center** (`is_confidential = 1`) serverseitig hart blockiert (Ollama-Only). Jedes Service-Center kann KI-Funktionen über `ai_enabled = 0` vollständig abschalten; interne Bearbeiternotizen werden nicht an Cloud-LLMs übertragen.
3. **Prompt-Delimiter-Isolation & PII-Redaction:** Unvertrauenswürdige Ticket-, Dokument- und Advisory-Daten werden über `AiPromptSanitizer` bereinigt (Maskierung von E-Mail-Adressen, IBANs, IPv4-/IPv6-Adressen, Telefonnummern, Tokens, Kreditkartennummern und bekannten Personennamen unter Erhalt von Vorgangsnummern wie `INC#`, `CHG#`, `APP#`) und strikt in XML-Delimitern (`<untrusted_...>`, `<agent_guidance>`, `<sample_input>`) isoliert. Nach der Generierung werden `<think>`-Blöcke, Chat-Einleitungen und Prompt-Delimiter-Echos verworfen.

---

## 3. RBAC-Berechtigungsmatrix

| Permission-Slug | Beschreibung | Standard-Rollen |
| :--- | :--- | :--- |
| `llm_config.view` | LLM-Konfiguration und Aufgabenprofile unter `/admin/llm` einsehen (schreibgeschützt) | `admin`, `revisor` |
| `llm_config.manage` / `system.settings` | LLM-Provider, Modelle, Temperaturen, Timeouts und System-Prompts verwalten sowie Verbindungstests ausführen | `admin` |
| `ticket.work` | Ticket-KI-Assistenten (Zusammenfassung, Triage, Triage-Übernahme, KB-Entwurf) nutzen | `agent`, `teamlead`, `admin` |
| `ticket.email.send` | KI-E-Mail-Antwortvorschläge im Ticket generieren | `agent`, `teamlead`, `admin` |
| `procurement.create` / Dossier-Zugriff | KI-Dokumentenanalyse im Beschaffungs-Intake und in zugewiesenen Prüf-Gates nutzen | `requester`, `agent`, `teamlead`, `approver`, `admin` |
| `vulnerability.triage` | KI-Advisory-Zusammenfassung und Triage-Entwurf im Schwachstellenmanagement nutzen | `agent`, `teamlead`, `admin` |

*(Die semantische Melder-Suche `/api/smart-search` und das Deflection-Tracking `/api/deflection/track` stehen allen angemeldeten Benutzern bei aktivem Modul und freigegebenem Service-Center zur Verfügung.)*

---

## 4. CLI-Worker, Cronjobs & Automatisierung

Alle KI-Assistenten werden **interaktiv auf explizite Benutzeranforderung (On-Demand)** ausgeführt und über `App\Core\RateLimiter` begrenzt; es finden keine unbeaufsichtigten Hintergrund-LLM-Läufe über Cronjobs statt.

---

## 5. Betrieb, Audit-Logging & Troubleshooting

* **Audit-Trail:** Jede Änderung an globaler Konfiguration oder Aufgabenprofilen sowie jede KI-Übernahme (inkl. `ai_assisted`-Kennzeichnung bei KB-Entwürfen, Beschaffungs-Prefills und Schwachstellen-Triage) wird revisionssicher im `audit_logs`-Stream erfasst.
* **Troubleshooting – KI-Assistent meldet „Zeitüberschreitung / Modell nicht erreichbar“ oder „Token-Limit während der Denkphase ausgeschöpft“:**  
  Prüfe unter `/admin/llm` per *Verbindungstest*, ob der Ollama-Dienst bzw. das konfigurierte OpenAI-kompatible Backend erreichbar ist und das im jeweiligen Task-Profil gewählte Modell bereits geladen (`ollama pull <model>`) wurde. Für synchrone Web-Aufrufe gilt ein striktes Zeitlimit von 1 bis 5 Sekunden (Standard: 2–3 Sekunden). Falls ein Reasoning-/Thinking-Modell (z. B. `qwen3` oder `deepseek-r1`) das Token-Limit bereits in der internen Denkphase ausschöpft, erhöhe *Max. Tokens* im jeweiligen Task-Profil oder wähle ein kompaktes Standardmodell ohne Denkmodus.
