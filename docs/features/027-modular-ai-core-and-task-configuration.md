# [F-027] Modularer KI-Core & Task-basierte Modell- und Prompt-Konfiguration

* **Status:** 📝 Konzeption / Geplant
* **ITIL v4 Practice:** Continual Improvement, Service Desk, Incident Management, Knowledge Management
* **Verwandte Features:** [`F-012 (Smart Search & Ticket Deflection)`](012-smart-search-ticket-deflection-and-llm.md), [`F-019 (Modulare Architektur & Modul-Management)`](019-modular-architecture-and-module-management.md), [`Leitplanken KI`](../ai_guidelines.md), [`Architekturregel 14`](../architecture_decisions.md#14-ki--llm-integration-leitplanken-datenschutz--human-in-the-loop)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Bislang war die LLM-Anbindung in ServiceAnker (eingeführt mit F-012) als monolithische Einzeleinstellung (`llm_configurations`) konzipiert, die primär auf die Keyword- und Intent-Extraktion bei der Suche im Melderportal zugeschnitten war.

Im modernen IT-Service-Management erfordern unterschiedliche Aufgabenstellungen jedoch fundamental unterschiedliche Sprachmodelle, Parametrisierungen und Instruktionen:
1. **Suche & Ticket-Deflection (`smart_search`):** Erfordert minimale Latenz (< 1–2 Sekunden), deterministische Extraktion (sehr niedrige Temperatur, z. B. 0.05) und ein kleines, schnelles Modell (z. B. `llama3.2:1b`, `phi-3`).
2. **Mail- & Antwort-Entwürfe (`ticket_reply`):** Erfordert hohe Sprachgewandtheit, Empathie und differenziertes Deutsch (z. B. `mistral:7b`, `llama3.2:3b`, `qwen2.5:7b`), moderate Kreativität (Temperatur 0.3–0.4) und Platzhalter-Handling für Kundennamen und Ticket-Historie.
3. **Ticket-Zusammenfassungen (`ticket_summary`):** Erfordert strukturierte Informationskondensation (Ursache, Status, Next Steps) bei mittlerer Temperatur (0.2).
4. **Triage & Auto-Klassifikation (`ticket_triage`):** Erfordert striktes Schema-Mapping auf ITIL-Typen, Prioritäten und CMDB-Assets im JSON-Format.
5. **Wissensartikel-Entwurf (`kb_draft`):** Erfordert didaktische Aufbereitung eines gelösten Tickets für die Knowledge Base.

Zudem muss die KI im Einklang mit der **modularen Architektur von ServiceAnker (Regel 13 & 14)** stehen:
* **Vollständige Modulsteuerung:** KI muss als eigenständiges System-Modul (`SystemModule::AI_ASSISTANT`) über das Modul-Management aktivierbar und deaktivierbar sein – inklusive Governance über das Vier-Augen-Prinzip (Dual Control) und `.env`-Override (`MODULE_AI_ASSISTANT_ENABLED=false`).
* **Granulare Task-Schalter:** Jede KI-Aufgabe kann separat ein- oder ausgeschaltet werden.
* **Flexibles Modell- und Prompt-Mapping:** Für jede Aufgabe kann der Administrator individuell das passende Modell, die Temperatur, das Token-Limit und den System-Prompt festlegen.

```mermaid
flowchart TD
    subgraph Governance["1. Modul- & Systemebene"]
        Toggle["SystemModule::AI_ASSISTANT<br>(Global Aktiv / Inaktiv / .env)"]
        ProviderConfig["Zentrale Provider-Basis<br>(Ollama URL, Timeout, Globaler Key)"]
    end

    subgraph Tasks["2. Task-basierte Profile (ai_task_configurations)"]
        T1["smart_search<br>Modell: llama3.2:1b | Temp: 0.05"]
        T2["ticket_reply<br>Modell: mistral:7b | Temp: 0.35"]
        T3["ticket_summary<br>Modell: llama3.2:3b | Temp: 0.20"]
        T4["ticket_triage<br>Modell: llama3.2:3b | Temp: 0.10"]
        T5["kb_draft<br>Modell: mistral:7b | Temp: 0.30"]
    end

    subgraph Consumers["3. Fachbereiche & UI"]
        UI_Search["Melder-Portal (Suche)"]
        UI_Editor["Ticket-Detail (Mail-Editor)"]
        UI_Timeline["Ticket-Detail (Kopf/Verlauf)"]
        UI_Ingest["Mail-Ingest & Triage"]
        UI_KB["Wissensdatenbank (Redaktion)"]
    end

    Toggle --> ProviderConfig
    ProviderConfig --> Tasks
    T1 -.-> UI_Search
    T2 -.-> UI_Editor
    T3 -.-> UI_Timeline
    T4 -.-> UI_Ingest
    T5 -.-> UI_KB
```

### User Stories
* **Als Administrator** möchte ich KI als gesamtes System-Modul mit einem Klick (unter Beachtung des Vier-Augen-Prinzips) deaktivieren können, damit in sicherheitskritischen Umgebungen keinerlei KI-Aufrufe erfolgen.
* **Als Administrator** möchte ich für die Melder-Suche ein extrem schnelles, leichtes Modell (z. B. `llama3.2:1b`) und für E-Mail-Antworten ein sprachstarkes Modell (z. B. `mistral:7b`) hinterlegen können, um Latenz und Antwortqualität optimal auszubalancieren.
* **Als Administrator** möchte ich die System-Prompts jeder Aufgabe direkt im WebGUI-Editor anpassen, mit Variablen anreichern und mit einem Klick auf die Standard-Vorlagen zurücksetzen können.
* **Als Administrator** möchte ich eine Live-Modellliste meiner Ollama-Instanz abrufen können, um installierte Modelle direkt per Dropdown auszuwählen, anstatt Modellnamen manuell tippen zu müssen.
* **Als Bearbeiter / Agent** möchte ich mich darauf verlassen können, dass alle KI-Funktionen bei deaktiviertem Modul oder Offline-Status der KI geräuschlos ausblenden (Graceful Degradation), ohne die reguläre Arbeit zu behindern.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Berechtigungs-Slug |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Modul-Aktivierung, Provider-Setup, Modell- & Prompt-Konfiguration je Task, Test-Runner. | `can:system.settings`, `can:module.manage` |
| **Revisor** | Lesender Zugriff auf Konfigurationen und lückenlosen Audit-Trail über geänderte Prompts und Modelle. | `can:audit.read` |
| **Teamlead / Agent** | Anwender der konfigurierten KI-Aufgaben im Ticket (sofern Task & Modul aktiv); kein Konfigurationszugriff. | `can:ticket.reply` |
| **Requester** | Indirekte Nutzung des Tasks `smart_search` im Portal; keine Kenntnis von Backend-Parametern. | – |

---

## 3. Datenbank-Design & Migrationen

### Geplante Migration: `database/migrations/036_create_ai_task_configurations.sql`

```sql
-- ----------------------------------------------------------------------------
-- 1. Tabelle für granulare KI-Task-Profile
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ai_task_configurations` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `task_key` VARCHAR(50) NOT NULL UNIQUE COMMENT 'App\\Enums\\AiTask: smart_search, ticket_reply, ticket_summary, ticket_triage, kb_draft',
    `is_enabled` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Task aktiv, 0 = Task deaktiviert',
    `provider` VARCHAR(50) NOT NULL DEFAULT 'ollama' COMMENT 'App\\Enums\\LlmProvider: ollama, openai_compatible',
    `api_url` VARCHAR(255) NULL COMMENT 'Optionale abweichende URL (NULL = erbt globale Provider-URL)',
    `model_name` VARCHAR(100) NOT NULL COMMENT 'Zugeordnetes Sprachmodell, z. B. llama3.2:1b, mistral:7b',
    `temperature` DECIMAL(3,2) NOT NULL DEFAULT 0.20 COMMENT 'Temperatur für diesen spezifischen Task',
    `max_tokens` SMALLINT UNSIGNED NOT NULL DEFAULT 500 COMMENT 'Maximale Antwortlänge',
    `timeout_seconds` SMALLINT UNSIGNED NOT NULL DEFAULT 3 COMMENT 'Timeout in Sekunden',
    `system_prompt` TEXT NOT NULL COMMENT 'Aufgabenspezifischer System-Prompt mit Variablen',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_task_active` (`task_key`, `is_enabled`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Initialdaten für alle Standard-Tasks bereitstellen
-- ----------------------------------------------------------------------------
INSERT INTO `ai_task_configurations` 
    (`task_key`, `is_enabled`, `provider`, `model_name`, `temperature`, `max_tokens`, `timeout_seconds`, `system_prompt`)
VALUES 
    ('smart_search', 1, 'ollama', 'llama3.2', 0.05, 200, 2, 
     'Du bist ein ITIL-Klassifikationsassistent. Analysiere das Anliegen des Anwenders und gib prägnante Suchbegriffe und den ITIL-Typ (incident oder service_request) als kompaktes JSON im Format {"intent":"incident|service_request","keywords":["wort1","wort2"]} zurück.'),
    
    ('ticket_reply', 1, 'ollama', 'mistral', 0.35, 600, 4, 
     'Du bist ein freundlicher, professioneller IT-Support-Mitarbeiter im Service Desk. Verfasse basierend auf dem Anliegen, der Historie und den bereitgestellten Lösungshinweisen einen verständlichen, lösungsorientierten E-Mail-Antwortentwurf an den Melder. Antworte auf Deutsch und wahre eine respektvolle, hilfsbereite Tonalität.'),
    
    ('ticket_summary', 1, 'ollama', 'llama3.2', 0.20, 300, 3, 
     'Du bist ein präziser Ticket-Analyst. Fasse den folgenden Ticketverlauf kompakt in genau 3 Stichpunkten zusammen:\n1. Gemeldetes Kernproblem\n2. Bisher durchgeführte Maßnahmen\n3. Aktueller Stand / Nächster empfohlener Schritt.'),
    
    ('ticket_triage', 1, 'ollama', 'llama3.2', 0.10, 250, 2, 
     'Du bist ein ITIL-Triage-Experte. Klassifiziere das Ticket anhand von Titel und Beschreibung. Gib ausschließlich kompaktes JSON zurück mit den Schlüsseln "ticket_type" (incident|service_request), "priority" (low|medium|high|critical) und "suggested_category".'),
    
    ('kb_draft', 1, 'ollama', 'mistral', 0.30, 800, 5, 
     'Erstelle aus der Lösung dieses gelösten Tickets einen strukturierten Wissensdatenbank-Artikelentwurf (Markdown). Gliedere in: 1. Symptom / Problembeschreibung, 2. Ursache, 3. Schritt-für-Schritt-Lösung. Entferne alle personenbezogenen Daten (PII).')
ON DUPLICATE KEY UPDATE `task_key` = `task_key`;
```

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

### 4.1 SystemModule Erweiterung (`App\Enums\SystemModule`)
```php
case AI_ASSISTANT = 'ai_assistant';

// label(): 'Künstliche Intelligenz & LLM-Assistenz'
// description(): 'Task-basierte Sprachmodelle für Suche, Mail-Antworten, Ticket-Zusammenfassungen und Triage.'
// icon(): 'sparkles'
```

### 4.2 Neuer Enum: `App\Enums\AiTask`
```php
namespace App\Enums;

enum AiTask: string
{
    case SMART_SEARCH    = 'smart_search';
    case TICKET_REPLY    = 'ticket_reply';
    case TICKET_SUMMARY  = 'ticket_summary';
    case TICKET_TRIAGE   = 'ticket_triage';
    case KB_DRAFT        = 'kb_draft';

    public function label(): string { ... }
    public function description(): string { ... }
    public function defaultModel(): string { ... }
    public function defaultTemperature(): float { ... }
    public function defaultSystemPrompt(): string { ... }
    /** @return list<string> */
    public function supportedVariables(): array { ... }
}
```

### 4.3 Model: `App\Models\AiTaskConfiguration`
* Unveränderliche Entität (`readonly` Properties).
* Kapselt `id`, `task` (`AiTask`), `isEnabled`, `provider` (`LlmProvider`), `apiUrl`, `modelName`, `temperature`, `maxTokens`, `timeoutSeconds`, `systemPrompt`.

### 4.4 DTOs (`App\DTOs\*`)
* `UpdateAiTaskConfigDto`: Validiere Modellname, Temperaturbereich (0.00–1.00), Tokengrenzen und Timeout.
* `AiTaskExecutionRequestDto`: Übergabe von `AiTask`, Kontextvariablen (z. B. `['ticket_title' => '...', 'history' => '...']`) und aufrufendem Kontext.
* `AiTaskExecutionResultDto`: Kapselt `success`, `textResult`, `structuredData`, `modelUsed`, `durationMs`, `error`.

---

## 5. Service-Layer & Revisionssicherheit

### 5.1 `App\Services\AiConfigurationService`
* Verwaltet das Speichern und Laden der globalen Provider-Einstellungen und aufgabenspezifischen Profile.
* Stellt `getActiveTaskConfig(AiTask $task): ?AiTaskConfiguration` bereit:
  * Prüft zuerst, ob das Gesamtsystem-Modul `ModuleManagementService::isEnabled(SystemModule::AI_ASSISTANT)` aktiv ist.
  * Prüft anschließend, ob der spezifische Task aktiv ist.
  * Gibt `null` zurück, falls Modul oder Task inaktiv sind $\rightarrow$ Graceful Degradation im aufrufenden Service!
* Transaktionssichere Speicherung mit lückenlosem Eintrag im `AuditLogRepository` (`entityType: 'ai_task_config'`).

### 5.2 Erweiteter `App\Services\Llm\OllamaClient`
* Neue Methode `listAvailableModels(string $apiUrl, ?string $apiKey = null): array`:
  * Fragt `GET /api/tags` ab und gibt eine saubere Liste installierter Modellnamen zurück (z. B. `['llama3.2:latest', 'mistral:latest', 'phi3:mini']`), damit der Administrator im Dropdown nicht blind tippen muss.
* Neue Methode `executeTask(AiTaskConfiguration $config, array $variables, string $userContent): AiTaskExecutionResultDto`:
  * Führt Template-Ersetzung der Variablen im System-Prompt durch (`{{ticket_title}}` etc.).
  * Härtet den Prompt gemäß Leitplanke 4 (Delimiter-Isolation).
  * Führt den HTTP-Aufruf mit aufgabenspezifischem Timeout und aufgabenspezifischer Temperatur aus.

---

## 6. Benutzeroberfläche & WebGUI (Admin-Cockpit)

Unter **Administration $\rightarrow$ Systemeinstellungen $\rightarrow$ KI & Sprachmodelle** (`/admin/settings/ai`):
1. **Status-Header & Modul-Indikator:**
   * Zeigt aktuellen Modulstatus (`SystemModule::AI_ASSISTANT`) an. Ist das Modul global deaktiviert, wird ein deutlicher Hinweis mit Link zum Modul-Management (Vier-Augen-Freigabe) eingeblendet.
2. **Tab 1: Globaler Provider (Basisverbindung):**
   * Provider-Wahl (Ollama lokal / OpenAI-kompatibel), Basis-URL, optionaler API-Key, Standard-Timeout.
   * Schaltfläche *„Verbindung testen & Modelle abrufen“* mit Live-Statusanzeige und Anzeige gefundener Modelle.
3. **Tab 2: Aufgaben-Profile (Task-Karten):**
   * Übersichtliche Kacheln für jeden `AiTask`:
     * Toggle: *Aktiv / Deaktiviert*.
     * Modell-Auswahl per Dropdown (automatisch befüllt aus den via Ollama ermittelten Modellen).
     * Schieberegler für Temperatur (z. B. 0.05 für strikt, 0.35 für kreativ).
     * Textarea für System-Prompt mit Badges für anklickbare Platzhalter (`{{ticket_title}}`, `{{customer_message}}`, `{{history}}`).
     * Button *„Auf Standard-Prompt zurücksetzen“*.
     * Button *„Testlauf simulieren“* (öffnet ein Modal zur Eingabe eines Beispieltexts und zeigt die Modellantwort live an).

---

## 7. Verifikationsplan & Akzeptanzkriterien

* [ ] `SystemModule::AI_ASSISTANT` ist im Modul-Management steuerbar (inkl. `.env`-Override `MODULE_AI_ASSISTANT_ENABLED=false`).
* [ ] Bei deaktiviertem Modul sind alle KI-Trigger im System transparent deaktiviert.
* [ ] Die Tabelle `ai_task_configurations` wird per Migration angelegt und initialisiert.
* [ ] Jede Aufgabe kann mit eigenem Modell, Temperatur und Prompt konfiguriert werden.
* [ ] Dropdown für installierte Ollama-Modelle funktioniert via `GET /api/tags`.
* [ ] Jede Konfigurationsänderung wird im `AuditLogRepository` historisiert.
* [ ] `php bin/verify_docs.php` schließt mit `[ERFOLG]` ab.
