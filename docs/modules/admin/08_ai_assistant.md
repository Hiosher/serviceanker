# Modul-Handbuch (Administration): 08. Künstliche Intelligenz & LLM-Assistenz

> **Version:** 1.2.0  
> **Zielgruppe:** Systemadministratoren (`admin`), KI-Governance- & Datenschutzbeauftragte, Revisoren (`revisor`)  
> **Gültigkeitsbereich:** Administration des Systemmoduls `SystemModule::AI_ASSISTANT` (`ai_assistant`) – Schalter: `module.ai_assistant.enabled` · `.env`: `MODULE_AI_ASSISTANT_ENABLED`  
> **Verwandte Dokumente:** [Benutzer-Handbuch: KI & LLM-Assistenz](../user/08_ai_assistant.md) · [Administrator-Handbuch](../../ADMIN_MANUAL.md) · [Technische Gesamtdokumentation](../../TECHNICAL_DOCUMENTATION.md) · [KI- & LLM-Leitplanken](../../ai_guidelines.md)

---

## 1. Architektur, Modul-Schalter & Abhängigkeiten

Das Modul **Künstliche Intelligenz & LLM-Assistenz (`ai_assistant`)** bildet den zentralen KI-Core von ServiceAnker. Es kapselt die Anbindung lokaler oder OpenAI-kompatibler Sprachmodell-Backends (mit striktem Fokus auf **On-Premises / Ollama-First**), verwaltet **6 unabhängig konfigurierbare Aufgabenprofile (`AiTask`)** mit individuellen Modellen, Temperaturen, Timeouts und System-Prompts und setzt die **6 verbindlichen KI-Leitplanken** aus `docs/ai_guidelines.md` technisch durch.

| Verwaltungsbereich | URL-Pfad | Zuständiger Admin-/API-Controller | Kern-Services & Tabellen |
| :--- | :--- | :--- | :--- |
| **LLM-Backend & Task-Profile verwalten** | `/admin/llm` | `LlmController`, `LlmApiController` | `LlmAssistantService`, `AiTaskConfigurationService`, `TicketAiAssistantService`, `ProcurementDocumentExtractorService` (`ai_task_configurations`) |
| **Ticket-KI-Endpunkte (Summary, Triage, Reply, KB)** | `/api/tickets/{id}/ai/*` | `TicketAiApiController` | `TicketAiAssistantService` |
| **Semantische Suche & Deflection** | `/api/deflection/suggest`, `/api/search/smart` | `DeflectionController`, `SmartSearchApiController` | `TicketDeflectionService`, `SmartSearchService` |
| **Beschaffungs-Dokumentenauswertung** | `/api/app-procurement/{id}/analyze-doc` | `AppProcurementApiController` | `ProcurementDocumentExtractorService` |

### Relevante `.env`-Parameter
* `MODULE_AI_ASSISTANT_ENABLED` (`true`/`false`) – Übergeordneter Modul-Override.
* `LLM_ENABLED`, `LLM_PROVIDER` (`ollama` / `openai_compatible`), `LLM_BASE_URL` (z. B. `http://ollama:11434`), `LLM_DEFAULT_MODEL` (z. B. `llama3.2:latest` oder `qwen2.5:7b`), `LLM_TIMEOUT_SECONDS`.

---

## 2. Admin-GUI & Modul-Konfiguration

### 2.1 LLM-Provider & Verbindungstest (`/admin/llm`)
1. Öffne `/admin/llm` und konfiguriere den **Basis-Endpunkt** (z. B. lokaler Ollama-Server `http://localhost:11434`), einen optionalen API-Key (wird AES-256-GCM verschlüsselt gespeichert) sowie das globale Timeout (empfohlen: 5–15 Sekunden).
2. Klicke auf **„Verbindung prüfen & Modelle abrufen“** (`/api/admin/llm/models`): Das System fragt live die auf dem Ollama-/LLM-Server installierten Modelle ab und füllt die Modell-Auswahllisten.

### 2.2 Aufgabenspezifische KI-Profile konfigurieren (`AiTask`)
Unter `/admin/llm` lässt sich jedes der **6 Aufgabenprofile** einzeln aktivieren/deaktivieren und feinjustieren:

| Task-Schlüssel (`AiTask`) | Fachbereich | Empfohlene Temperatur | Funktion |
| :--- | :--- | :--- | :--- |
| `search_deflection` | Melder-Suche & KB | `0.1` – `0.2` | Semantische Keyword- & Absichtserkennung für Ticket Deflection |
| `ticket_summary` | Ticket-Bearbeitung | `0.2` | Kompakte 3-Punkte-Zusammenfassung langer Ticket-Chronologien |
| `ticket_triage` | Ticket-Eingang | `0.1` | Strukturierter Vorschlag für Kategorie, Priorität & Service-Center |
| `reply_suggestion` | Kommunikation | `0.3` – `0.4` | Höflicher Antwort-/E-Mail-Entwurf im „Du“-Stil inkl. KB-Kontext |
| `kb_draft` | Wissensmanagement | `0.3` | Anonymisierter Wissensartikel-Entwurf aus gelösten Tickets |
| `procurement_doc_analysis` | Anwendungsbeschaffung | `0.1` | Extraktion von Intake-/Gate-Feldern, Quellenbelegen & Auflagen aus TOMs/AVV/Produktblättern |

Für jeden Task kannst du:
* ein **eigenes Sprachmodell** wählen (z. B. ein schnelles 3B/7B-Modell für Suche/Triage und ein größeres Modell für Dokumentenanalyse),
* **Temperatur** und **Max-Tokens** festlegen sowie
* den **System-Prompt** anpassen (oder per 1-Klick auf den geprüften ServiceAnker-Standardprompt zurücksetzen).

### 2.3 Technische Durchsetzung der 6 KI-Leitplanken (`docs/ai_guidelines.md`)
1. **Human-in-the-Loop:** KI-Endpunkte liefern ausschließlich JSON-Vorschläge an das Frontend zurück und führen niemals direkte Datenbank-Updates auf Fachdaten aus.
2. **Prompt-Delimiter-Isolation:** Benutzereingaben und Dokumenttexte werden strikt in XML-Delimitern (`<user_input>...</user_input>`) gekapselt, um Prompt-Injection-Angriffe abzuwehren.
3. **PII-Redaction & Output-Hygiene:** Vor dem Versand an das Modell maskiert der Service sensible Muster (E-Mail-Adressen, IBANs, IPv4-Adressen und Telefonnummern), ohne Vorgangsnummern (`INC#`, `CHG#`, `APP#`) oder ISO-Datumsangaben zu verfälschen. Nach der Generierung werden eventuelle `<think>`-Blöcke, Chat-Einleitungen sowie fehlerhafte XML-Prompt-Echos bereinigt bzw. verworfen, sodass keine defekten Zusammenfassungen im Cache landen.

---

## 3. RBAC-Berechtigungsmatrix

| Permission-Slug | Beschreibung | Standard-Rollen |
| :--- | :--- | :--- |
| `deflection.use` | Semantische Lösungssuche (Smart-Search) nutzen | Alle Rollen |
| `ai.assistant.use` | Bearbeiter-Assistenten (Zusammenfassung, Triage, Antwortentwurf, KB-Draft, Dokumentenanalyse) aufrufen | `agent`, `teamlead`, `approver`, `admin` |
| `llm.manage` | LLM-Provider, Modelle, Temperaturen und System-Prompts unter `/admin/llm` konfigurieren | `admin` |

---

## 4. CLI-Worker, Cronjobs & Automatisierung

Alle KI-Assistenten werden **interaktiv auf explizite Benutzeranforderung (On-Demand)** ausgeführt; es finden keine unbeaufsichtigten Hintergrund-LLM-Läufe über Cronjobs statt.

---

## 5. Betrieb, Audit-Logging & Troubleshooting

* **Audit-Trail:** Jede Konfigurationsänderung an einem Task-Profil (`ai.task.updated`) sowie jeder produktive KI-Aufruf (`ai.task.executed` mit Task-Name, Modell, Dauer in ms und Erfolgsstatus) wird im `audit_logs`-Stream dokumentiert.
* **Troubleshooting – KI-Assistent meldet „Zeitüberschreitung / Modell nicht erreichbar“ oder „Token-Limit während der Denkphase ausgeschöpft“:**  
  Prüfe unter `/admin/llm` per *Verbindungstest*, ob der Ollama-Dienst bzw. das konfigurierte OpenAI-kompatible Backend erreichbar ist und das im jeweiligen Task-Profil gewählte Modell bereits geladen (`ollama pull <model>`) wurde. Bei großen PDF-Dokumenten in `procurement_doc_analysis` empfiehlt sich ein Timeout von bis zu 30 Sekunden. Falls ein Reasoning-/Thinking-Modell (z. B. `qwen3` oder `deepseek-r1`) das Token-Limit bereits in der internen Denkphase ausschöpft, erhöhe *Max. Tokens* im jeweiligen Task-Profil oder wähle ein kompaktes Standardmodell ohne Denkmodus.
