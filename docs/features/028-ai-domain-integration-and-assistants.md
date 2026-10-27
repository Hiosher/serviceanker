# [F-028] Einbindung der aufgabenspezifischen KI-Module in die ITSM-Fachbereiche

* **Status:** 📝 Konzeption / Geplant
* **ITIL v4 Practice:** Service Desk, Incident Management, Service Request Management, Knowledge Management, Continual Improvement
* **Verwandte Features:** [`F-012 (Smart Search & Ticket Deflection)`](012-smart-search-ticket-deflection-and-llm.md), [`F-013 & F-022 (Ticket-E-Mail-Kommunikation)`](013-ticket-email-communication-and-replies.md), [`F-019 (Modulare Architektur & Modul-Management)`](019-modular-architecture-and-module-management.md), [`F-027 (Modularer KI-Core & Task-Konfiguration)`](027-modular-ai-core-and-task-configuration.md), [`Leitplanken KI`](../ai_guidelines.md), [`Architekturregel 14`](../architecture_decisions.md#14-ki--llm-integration-leitplanken-datenschutz--human-in-the-loop)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Mit dem Feature **F-027** wurde in ServiceAnker das technische Fundament für modulare KI-Assistenz geschaffen: KI ist als Gesamtsystem-Modul (`SystemModule::AI_ASSISTANT`) über das Modul-Management (inklusive Vier-Augen-Freigabe und `.env`-Override) steuerbar, und für fünf dezidierte ITIL-Aufgaben (`AiTask`) können individuelle Sprachmodelle, Hyperparameter (Temperatur, Tokenlimits, Timeouts) und System-Prompts administriert werden.

Bislang agieren die Fachbereiche jedoch noch weitgehend isoliert von diesen Möglichkeiten:
1. **Suche & Ticket-Deflection (`smart_search`):** Nutzt historisch gewachsen noch Mischkonfigurationen und bedarf einer Überprüfung sowie vollständigen Härtung und Umstellung auf den modularen KI-Core.
2. **E-Mail- & Antwortvorschläge (`ticket_reply`):** Bearbeiter müssen Routine- und Status-E-Mails sowie Standardlösungen manuell formulieren, obwohl der Ticketkontext und vorherige Konversationen bereits vorliegen.
3. **Ticket-Zusammenfassung (`ticket_summary`):** Bei komplexen Tickets mit langen E-Mail- und Kommentarverläufen verlieren Bearbeiter bei Schichtwechsel, Übergabe oder Eskalation erhebliche Zeit beim Erfassen des Ist-Zustands.
4. **Triage & Auto-Klassifikation (`ticket_triage`):** Eingehende Freitext-Meldungen und unstrukturierte E-Mails binden wertvolle Zeit im 1st-Level-Support, da Typ (Incident vs. Service Request), Priorität und Kategorie manuell bestimmt werden müssen.
5. **Wissensartikel-Entwurf (`kb_draft`):** Wertvolles Lösungswissen aus erfolgreich abgeschlossenen Tickets verbleibt im Ticketverlauf (*Knowledge Silo*), anstatt strukturiert und anonymisiert in die Knowledge Base überführt zu werden (*Knowledge Harvesting*).

Dieses Feature realisiert die **nahtlose Einbindung der fünf aufgabenspezifischen KI-Module in ihre jeweiligen ITSM-Fachbereiche**, unter strikter Einhaltung der in [`docs/ai_guidelines.md`](../ai_guidelines.md) definierten **6 Leitplanken** (Human-in-the-Loop-Doktrin, DSGVO/On-Premise-First, Resilienz & Graceful Degradation, Prompt-Injection-Schutz, Revisionssicherheit und Mandanten-Governance).

```mermaid
flowchart TD
    subgraph Core["Modularer KI-Core (F-027)"]
        AiService["AiConfigurationService<br>(Modul-Status & Task-Profile)"]
        Ollama["OllamaClient / LlmProvider<br>(On-Premise LLM)"]
    end

    subgraph ServiceLayer["Fachlicher KI-Orchestrator (F-028)"]
        AsstSvc["TicketAiAssistantService<br>• PII-Maskierung & Delimiter-Isolation<br>• Service-Center-Policy-Prüfung<br>• Graceful Degradation & Schema-Validierung"]
    end

    subgraph Areas["ITSM-Fachbereiche & UI"]
        A1["1. Melder-Portal & Deflection<br>(SmartSearchApiController)"]
        A2["2. Mail- & Notiz-Editor<br>(Antwortvorschläge mit Rollen-Tonalität)"]
        A3["3. Ticket-Kopf & Historie<br>(3-Punkte-Kondensation)"]
        A4["4. Seitenleiste Klassifizierung<br>(Triage-Empfehlung mit 1-Klick-Übernahme)"]
        A5["5. Wissensmanagement (KB)<br>(Draft-Generator aus gelösten Incidents)"]
    end

    AiService --> AsstSvc
    Ollama --> AsstSvc
    AsstSvc --> A1
    AsstSvc --> A2
    AsstSvc --> A3
    AsstSvc --> A4
    AsstSvc --> A5
```

---

### User Stories

* **Als Melder** möchte ich bei der Eingabe meines Problems sofort treffsichere Lösungsvorschläge aus der Wissensdatenbank und passende Formulare erhalten, wobei die KI meine Suchabsicht im Hintergrund ohne spürbare Verzögerung präzisiert.
* **Als Bearbeiter (Agent)** möchte ich im E-Mail-Editor per Knopfdruck einen fundierten und freundlichen Antwortentwurf generieren lassen, den ich vor dem Absenden nach Belieben anpassen oder verwerfen kann.
* **Als Bearbeiter (Agent)** möchte ich ein langes, unübersichtliches Ticket mit einem Klick in drei prägnanten Stichpunkten (Kernproblem, bisherige Maßnahmen, aktueller Status / nächste Schritte) zusammenfassen lassen.
* **Als Dispatcher / 1st-Level-Support** möchte ich bei neuen Tickets eine KI-Empfehlung für Ticket-Typ, Priorität und Kategorie sehen und diese mit einem Klick übernehmen können, ohne manuell alle Dropdowns durchsuchen zu müssen.
* **Als Bearbeiter / Knowledge Manager** möchte ich aus einem gelösten Incident per Knopfdruck einen anonymisierten, didaktisch gegliederten Wissensartikel-Entwurf (Markdown) erzeugen, um Wiederholungsstörungen für Kollegen und Melder nachhaltig zu dokumentieren.
* **Als Datenschutzbeauftragter / Revisor** möchte ich mich darauf verlassen können, dass keine KI autonom Aktionen nach außen ausführt, der Einsatz von KI in den Revisions-Logs lückenlos vermerkt wird und hochsensible Service-Center (z. B. HR) von KI-Funktionen ausgenommen werden können.

---

## 2. Die 6 KI-Leitplanken im Architektur-Design

| Leitplanke | Umsetzung in F-028 |
| :--- | :--- |
| **1. Human-in-the-Loop** | **Keine autonome Außenkommunikation:** Antwortvorschläge landen als editierbarer Text im Textarea; Versand erfordert immer den aktiven Klick des Agenten.<br>**Keine autonome Zustandsänderung:** Triage-Ergebnisse sind reine visuelle Empfehlungen, die per Klick manuell bestätigt werden müssen.<br>**Keine Auto-Veröffentlichung:** KB-Artikel werden als nicht-öffentlicher Entwurf (`is_public = 0`) angelegt und bedürfen redaktioneller Freigabe. |
| **2. Datenschutz & DSGVO** | **On-Premise-First:** Standardbetrieb gegen lokale Ollama-Instanzen. Keine Daten verlassen das Kundennetz.<br>**PII-Filterung:** Vorfilterung und Anonymisierung von Namen, E-Mail-Adressen und Telefonnummern vor der Übergabe an Prompts, insbesondere bei KB-Drafts und optionalen externen APIs. |
| **3. Resilienz & Graceful Degradation** | **100 % Autonomie:** Alle Fachbereiche funktionieren vollwertig manuell, wenn das KI-Modul deaktiviert oder der LLM-Server offline ist.<br>**Strikte Timeouts:** 2 bis 3 Sekunden Timeout für interaktive Vorschläge. Bei Timeout geräuschloser Fallback (z. B. Volltextsuche statt LLM-Suche, Ausblenden von Vorschlags-Badges) ohne Blockierung der WebGUI. |
| **4. Schutz vor Prompt Injection** | **Delimiter-Isolation:** Alle Anwendertexte (Tickets, Kommentare, Suchanfragen) werden strikt von Instruktionen getrennt und in isolierenden XML-Tags (`<ticket_content>...</ticket_content>`, `<user_query>...</user_query>`) gekapselt.<br>**Schema-Validierung:** Triage-JSON wird typisiert validiert; ungültige oder halluzinierte Keys werden verworfen. |
| **5. Revisionssicherheit & Transparenz** | **Optische Kennzeichnung:** Alle KI-generierten Entwürfe und Vorschläge tragen ein deutliches visuelles Kennzeichen (z. B. Badge *„KI-Entwurf – Vor dem Absenden prüfen“*).<br>**Audit-Trail-Zwang:** Bei Übernahme von Triage-Vorschlägen oder Versand KI-gestützter E-Mails wird `ai_assisted: true` und das verwendete Modell im `AuditLogRepository` historisiert. |
| **6. Mandanten-Governance** | **Service-Center-spezifische Abschaltung:** Neues Feld `service_centers.ai_enabled` (Standard: `1`). Ist ein Ticket einem Service-Center mit `ai_enabled = 0` (z. B. HR / Personal) zugeordnet, werden alle KI-Aktionen für dieses Ticket strikt unterdrückt. |

---

## 3. Detaillierte Fachbereichs-Konzepte

### 3.1 Bereich 1: Melder-Portal & Ticket-Deflection (`smart_search`)

#### Ist-Analyse & Überprüfung
In F-012 wurde die semantische Absichts- und Keyword-Erkennung eingeführt und in F-027 an `AiTaskConfiguration` angebunden. Der Code in `SmartSearchService` erzeugt jedoch noch ein temporäres Übergangskonstrukt (`mergedConfig`), anstatt direkt den `AiConfigurationService::getActiveTaskConfig(AiTask::SMART_SEARCH)` abzufragen.

#### Soll-Konzeption & Härtung
* **Konsolidierung:** `SmartSearchService` fragt primär `AiConfigurationService::getActiveTaskConfig(AiTask::SMART_SEARCH)` ab. Ist das KI-Modul oder der Task inaktiv, erfolgt sofort die reguläre SQL-Volltextsuche.
* **Delimiter-Isolation:** Der Suchbegriff des Melders wird im User-Prompt in `<search_query>...</search_query>` isoliert, um Prompt-Injection über das Suchfeld auszuschließen.
* **Service-Center-Prüfung:** Ist die Suche auf ein Service-Center gefiltert, für das `ai_enabled = 0` gilt, wird die semantische KI-Erweiterung deaktiviert.
* **Timeout-Garantie:** Maximal 2 Sekunden Timeout. Bei Überschreitung fällt die Suche unbemerkt auf reine Keyword-/Volltexttreffer zurück.

---

### 3.2 Bereich 2: E-Mail- & Antwortvorschläge (`ticket_reply`)

#### Fachlicher Ablauf & Human-in-the-Loop
1. Im Kommunikations-Tab von `views/tickets/show.php` (Abschnitt *„E-Mail an Melder / Beteiligte verfassen“*) befindet sich oberhalb des Nachrichtenfeldes die Aktionsleiste:
   * Button: `Antwort vorschlagen` mit Sparkles-Icon.
   * Optionales Dropdown mit Intent-Presets:
     * *Standard: Hilfreiche Problemlösung / Lösungsansatz*
     * *Rückfrage: Weitere Informationen / Screenshots anfordern*
     * *Zwischenstand: Ticket in Bearbeitung / Dritte eingebunden*
     * *Lösungsbestätigung: Problem behoben, Bitte um Rückmeldung*
2. Beim Klick sendet das JavaScript einen Fetch-Request an `POST /api/tickets/{id}/ai/suggest-reply`.
3. Das Backend stellt den Kontext zusammen:
   * Ticket-Titel & Beschreibung.
   * Historie der letzten Kunden- und Agenten-Nachrichten (chronologisch, bereinigt).
   * Name des Melders und Name des aktuellen Bearbeiters.
   * Delimiter-Kapselung:
     ```text
     <ticket_context>
     Titel: {{ticket_title}}
     Melder: {{requester_name}}
     Bearbeiter: {{agent_name}}
     <conversation_history>
     {{history}}
     </conversation_history>
     </ticket_context>
     ```
4. Das LLM liefert den formulierten deutschen Antworttext.
5. Das JavaScript setzt den generierten Text in das Textarea (`#email-body`) ein und blendet direkt darüber ein editierbares Hinweis-Banner ein:
   > ℹ️ **KI-Antwortvorschlag generiert (Modell: llama3.2 / mistral):** Bitte prüfen Sie den Text sorgfältig und passen Sie ihn bei Bedarf an.
6. Beim Absenden der E-Mail über das reguläre Formular wird ein verstecktes Flag `ai_assisted=1` mitgesendet, das im `AuditLogRepository` für Revisionszwecke vermerkt wird.

---

### 3.3 Bereich 3: Ticket-Zusammenfassung (`ticket_summary`)

#### Fachlicher Ablauf & Ergonomie
1. Bei Tickets mit mehr als 2 Verlaufseinträgen wird im Kopfbereich von `views/tickets/show.php` (direkt unter der Beschreibungsbox und über dem Kommunikations-Stream) eine kompakte Zusammenfassungs-Kachel angeboten:
   * Button: `Zusammenfassung generieren` (bzw. `Aktualisieren` falls bereits vorhanden).
2. Beim Aufruf (`POST /api/tickets/{id}/ai/summarize`) kondensiert das LLM den Verlauf auf genau 3 strukturierte Abschnitte:
   * **1. Kernproblem:** Was ist die ursprüngliche Störung oder Anfrage?
   * **2. Bisherige Maßnahmen:** Welche Tests, Rückfragen oder Workarounds wurden durchgeführt?
   * **3. Aktueller Status & Next Steps:** Worauf wird gewartet, was ist der nächste empfohlene Handlungsschritt?
3. Die generierte Zusammenfassung wird in der Datenbank auf dem Ticket (`tickets.ai_summary`, `tickets.ai_summary_generated_at`) zwischengespeichert, damit nachfolgende Aufrufe desselben Tickets keine erneute Modellabfrage erfordern.
4. Sobald ein neuer Kommentar oder eine neue E-Mail eingeht, wird der Cache als veraltet markiert (optischer Hinweis: *„Zusammenfassung veraltet – Klicken zum Aktualisieren“*).

---

### 3.4 Bereich 4: Triage & Auto-Klassifikation (`ticket_triage`)

#### Fachlicher Ablauf & Assistenz-Modus
1. In der Seitenleiste unter *„Klassifizierung“* (`views/tickets/show.php`) befindet sich für Bearbeiter die Schaltfläche:
   * `KI-Klassifikation anfordern`
2. Das Backend ruft den Task `ticket_triage` auf und erwartet striktes JSON:
   ```json
   {
     "ticket_type": "incident",
     "priority": "high",
     "suggested_category": "Netzwerk / VPN",
     "reasoning": "Der Melder meldet einen kompletten Ausfall des Firmen-VPNs für mehrere Mitarbeiter."
   }
   ```
3. **Strikte Schemavalidierung:** Das Backend prüft, ob `ticket_type` und `priority` gültige Enum-Werte (`TicketType`, `TicketPriority`) sind.
4. **Human-in-the-Loop:** Die Empfehlung wird in der Seitenleiste in einer dezenten Infokarte dargestellt:
   * Vorschlag: *Typ: Störung*, *Priorität: Hoch*, *Kategorie: Netzwerk / VPN*.
   * Begründung: *„Der Melder meldet einen kompletten Ausfall...“*
   * Zwei Aktionsbuttons:
     * `Vorschlag anwenden`: Öffnet den Dialog / überträgt die Werte direkt in die Speichermaske und erzeugt einen Audit-Log-Eintrag (`ai_assisted: true`).
     * `Verwerfen`: Blendet den Vorschlag aus.
5. Es erfolgt **keine unbestätigte automatische Änderung** an Ticket-Typ oder SLA-Priorität.

---

### 3.5 Bereich 5: Wissensartikel-Entwurf (KB) (`kb_draft`)

#### Fachlicher Ablauf & Knowledge Harvesting
1. Sobald ein Incident den Status `resolved` oder `closed` erreicht und ein Lösungstext (`resolution_summary`) hinterlegt ist, erscheint im Ticketkopf sowie im Lösungs-Drawer eine Aktionsschaltfläche:
   * `Wissensartikel entwerfen` (mit Buch-/Wissens-Icon).
2. Aufruf von `POST /api/tickets/{id}/ai/generate-kb-draft`.
3. Der Service anonymisiert den Kontext (entfernt Meldernamen, spezifische Hostnamen, IP-Adressen) und instruiert das Modell, einen didaktisch strukturierten Knowledge-Base-Artikel im Markdown-Format zu erstellen:
   * `# [Titel des Artikels]`
   * `## Symptom / Problembeschreibung`
   * `## Ursache`
   * `## Lösungsschritte`
4. **Übernahme & Redaktionelle Freigabe:**
   * Der Bearbeiter wird auf das Formular `/kb?action=create` weitergeleitet (bzw. ein Modal öffnet sich), in dem Titel, Kategorie und Markdown-Text bereits vorbefüllt sind.
   * Das Häkchen *„Öffentlich sichtbar“* ist standardmäßig **deaktiviert** (`is_public = 0`).
   * Der Artikel kann nun vom Support-Mitarbeiter oder Knowledge Manager gegengelesen, verfeinert und manuell freigegeben werden.

---

## 4. Rollen & Berechtigungen (RBAC)

| Rolle | Fachliche Nutzung der KI-Assistenten | Berechtigungs-Slug |
| :--- | :--- | :--- |
| **Requester** | Indirekte Nutzung via `smart_search` im Melder-Portal. Keine Kenntnis und kein Zugriff auf interne Assistenten. | – |
| **Agent / Bearbeiter** | Aufruf von Antwortvorschlägen (`ticket_reply`), Zusammenfassungen (`ticket_summary`), Triage-Empfehlungen (`ticket_triage`) und KB-Entwürfen (`kb_draft`). | `can:ticket.work`, `can:ticket.email.send` |
| **Teamlead** | Wie Agent; zusätzlich Prüfung von KI-gestützten KB-Entwürfen und Einsicht in Audit-Logs über KI-Nutzung. | `can:ticket.work`, `can:audit.read` |
| **Admin** | Vollzugriff: Aktivierung/Deaktivierung pro Service-Center (`service_centers.ai_enabled`), Modell- und Prompt-Konfiguration (`F-027`). | `can:system.settings`, `can:module.manage` |
| **Revisor** | Lesender Revisionszugriff auf Audit-Logs mit Kennzeichnung `ai_assisted = true`. | `can:audit.read` |

---

## 5. Datenbank-Design & Migrationen

### Migration: `database/migrations/038_integrate_ai_domain_assistants.sql`

```sql
-- ----------------------------------------------------------------------------
-- 1. Governance auf Service-Center-Ebene (Leitplanke 6)
-- ----------------------------------------------------------------------------
ALTER TABLE `service_centers`
    ADD COLUMN `ai_enabled` TINYINT(1) NOT NULL DEFAULT 1 
    COMMENT '1 = KI-Assistenten für dieses Center aktiv, 0 = gesperrt (z. B. HR / Datenschutz)' 
    AFTER `is_active`;

-- ----------------------------------------------------------------------------
-- 2. Caching für Ticket-Zusammenfassungen (Leitplanke 3 & Performance)
-- ----------------------------------------------------------------------------
ALTER TABLE `tickets`
    ADD COLUMN `ai_summary` TEXT NULL 
    COMMENT 'Gecachte 3-Punkte-KI-Zusammenfassung des Verlaufs' 
    AFTER `resolution_summary`,
    ADD COLUMN `ai_summary_generated_at` TIMESTAMP NULL 
    COMMENT 'Zeitstempel der letzten Zusammenfassung' 
    AFTER `ai_summary`;
```

Entsprechende Dialekt-Migrationen für PostgreSQL (`database/migrations/pgsql/038_integrate_ai_domain_assistants.sql`) und Microsoft SQL Server (`database/migrations/sqlsrv/038_integrate_ai_domain_assistants.sql`) werden analog bereitgestellt.

---

## 6. Domänen-Schicht (Enums, Models, DTOs)

### 6.1 DTOs (`App\DTOs\*`)

* **`AiReplySuggestionRequestDto`:**
  * `ticketId`: `int`
  * `intentPreset`: `?string` (z. B. `'solution'`, `'inquiry'`, `'status_update'`)
  * `customNote`: `?string` (optionale Notiz des Bearbeiters als zusätzlicher Leitfaden)
* **`AiReplySuggestionResponseDto`:**
  * `success`: `bool`
  * `suggestedText`: `string`
  * `modelUsed`: `string`
  * `durationMs`: `int`
  * `error`: `?string`
* **`AiSummaryResponseDto`:**
  * `success`: `bool`
  * `summary`: `string`
  * `generatedAt`: `DateTimeImmutable`
  * `modelUsed`: `string`
  * `durationMs`: `int`
  * `isCached`: `bool`
  * `error`: `?string`
* **`AiTriageResponseDto`:**
  * `success`: `bool`
  * `ticketType`: `?TicketType`
  * `priority`: `?TicketPriority`
  * `suggestedCategory`: `?string`
  * `reasoning`: `string`
  * `modelUsed`: `string`
  * `durationMs`: `int`
  * `error`: `?string`
* **`AiKbDraftResponseDto`:**
  * `success`: `bool`
  * `title`: `string`
  * `category`: `string`
  * `markdownContent`: `string`
  * `modelUsed`: `string`
  * `durationMs`: `int`
  * `error`: `?string`

---

## 7. Service-Layer & Revisionssicherheit

### 7.1 Neuer Domänen-Service: `App\Services\TicketAiAssistantService`
Kapselt sämtliche ITIL-Geschäftsregeln und Leitplanken für die fachliche KI-Nutzung:

* **Zentrale Schutzprüfungen (`isAllowedForTicket(int $ticketId): bool`):**
  1. Prüft `SystemModule::AI_ASSISTANT` auf Systemebene.
  2. Prüft `service_centers.ai_enabled` des zuständigen Service-Centers (Leitplanke 6).
  3. Prüft, ob der spezifische `AiTask` in `AiConfigurationService` aktiviert ist.
  4. Liefert bei Nicht-Erfüllung sofort einen strukturierten Fallback (Graceful Degradation).
* **PII-Maskierung & Anonymisierung (`sanitizeContext(string $text): string`):**
  * Erkennt und maskiert E-Mail-Adressen, IP-Adressen und gängige Telefonnummernmuster vor der Übergabe an das Sprachmodell (Leitplanke 2).
* **Methoden:**
  * `suggestReply(int $ticketId, int $actorUserId, ?string $preset = null, ?string $customNote = null): AiReplySuggestionResponseDto`
  * `summarizeTicket(int $ticketId, int $actorUserId, bool $forceRefresh = false): AiSummaryResponseDto`
  * `suggestTriage(int $ticketId, int $actorUserId): AiTriageResponseDto`
  * `draftKnowledgeArticle(int $ticketId, int $actorUserId): AiKbDraftResponseDto`
* **Revisionssichere Protokollierung:**
  * Jede Bestätigung eines KI-Vorschlags durch den Benutzer wird im `AuditLogRepository` mit `ai_assisted: true` und den IDs des Modells und Tickets protokolliert (Leitplanke 5).

---

## 8. Controller, Views & API-Endpunkte

### 8.1 API-Endpunkte (`App\Controllers\Api\TicketAiApiController`)

* `POST /api/tickets/{id}/ai/suggest-reply` (Berechtigung: `can:ticket.email.send`)
* `POST /api/tickets/{id}/ai/summarize` (Berechtigung: `can:ticket.work`)
* `POST /api/tickets/{id}/ai/triage` (Berechtigung: `can:ticket.work`)
* `POST /api/tickets/{id}/ai/generate-kb-draft` (Berechtigung: `can:ticket.work`)

Alle API-Routen geben standardisiertes JSON gemäß Architekturregel 4 zurück:
```json
{
  "success": true,
  "data": { ... },
  "error": null
}
```

### 8.2 UI-Komponenten & Ergonomie (Vanilla JS)

* **Keine externen CDNs:** Vektorgrafiken werden ausschließlich über `svg_icon('sparkles')` und `svg_icon('book-open')` eingebunden (Architekturregel 10).
* **Modulare UI-Einbindung (`public/assets/js/ticket-ai-assistant.js`):**
  * Handhabung von Lade-Animationen (*Spinner* im Button).
  * Einsetzen von Antwortentwürfen in Textareas ohne Zerstörung vorhandener Signaturen.
  * Farbliche Kennzeichnungsboxen (*„KI-Entwurf – Bitte vor dem Absenden prüfen“*).
  * Fehlerbehandlung mit benutzerfreundlichen Toasts bei Timeout oder Offline-Status des LLM-Servers.

---

## 9. Abnahmekriterien & Testplan

* [ ] **Leitplanke 1 (Human-in-the-Loop):** Keine KI-Funktion führt autonome E-Mail-Versendungen, Schließungen oder Klassifikationsänderungen ohne aktiven Bearbeiterklick aus.
* [ ] **Leitplanke 2 (Datenschutz):** Lokaler Ollama-Standard; PII-Filterung maskiert personenbezogene Daten vor der Prompt-Übergabe.
* [ ] **Leitplanke 3 (Graceful Degradation):** Bei deaktiviertem Modul oder unerreichbarem Ollama-Dienst funktionieren Suche, Mailversand und Ticketbearbeitung 100% störungsfrei und ohne Systemfehler.
* [ ] **Leitplanke 4 (Prompt-Injection-Schutz):** Alle Anwendertexte sind in isolierenden Delimiter-Tags gekapselt; Triage-JSON wird typisiert validiert.
* [ ] **Leitplanke 5 (Revisionssicherheit):** Jede übernommene KI-Aktion wird im `AuditLogRepository` mit `ai_assisted: true` historisiert.
* [ ] **Leitplanke 6 (Governance):** Deaktivierung von `service_centers.ai_enabled` blendet alle KI-Trigger für Tickets des betreffenden Centers vollständig aus.
* [ ] **Code-Qualität:** Strikte Typisierung (`declare(strict_types=1);`), typisierte DTOs, reine Models, Transaktionshoheit im Service-Layer.
* [ ] **Dokumentation:** `php bin/verify_docs.php` schließt mit `[ERFOLG]` ab.
