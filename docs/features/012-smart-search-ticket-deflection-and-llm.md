# [F-012] Intelligenter Melder-Einstieg, Ticket-Deflection (KB & Services) & Optionale LLM-Anbindung (Ollama)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Knowledge Management, Service Catalogue Management, Incident Management, Continual Improvement
* **Verwandte Features:** [`F-001 (Vorlagen & Service-Katalog)`](001-ticket-templates-webgui.md), [`F-002 (Multi-Service-Center)`](002-service-centers-esm.md), [`F-004 (RBAC)`](004-user-role-permission-management.md), [`F-009 (Status-Page & Wartungsfenster)`](009-maintenance-and-status-page.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Endanwender und Melder (*Requester*) stehen beim Öffnen eines Service-Desk-Portals häufig vor der Hürde, ihr Anliegen selbst in die formalen ITIL-Strukturen einordnen zu müssen:
* *„Ist das jetzt eine Störung (Incident) oder ein Service-Antrag (Service Request)?“*
* *„Gibt es dafür bereits eine fertige Bestellanforderung im Katalog oder muss ich eine Freitext-Meldung schreiben?“*
* *„Gibt es in der Wissensdatenbank bereits eine Lösung zur schnellen Selbsthilfe?“*

Dies führt oft zu Fehlkategorisierungen, redundanten Tickets für bereits dokumentierte Standardprobleme (hohe Belastung des First-Level-Supports) und Frustration auf Anwenderseite.

**Ziel des Features F-012:**
1. **Zentraler „Single Search“-Einstiegspunkt für Melder:** Das Portal empfängt den Anwender mit einem prominenten, aufgeräumten Eingabefeld (*„Wie können wir Ihnen heute helfen?“*), in das das Anliegen in natürlicher Sprache eingegeben werden kann.
2. **Duale Ticket-Deflection (KB-Artikel & Katalog-Leistungen):**
   * **Wissensdatenbank (Self-Service):** Treffende Lösungsartikel werden sofort angezeigt. Ein Klick auf *„Das hat mein Problem gelöst!“* verhindert die Ticketerstellung (Deflection-Erfolg) und erhöht den Hilfreich-Zähler.
   * **Service-Katalog-Leistungen:** Passende standardisierte Vorlagen (z. B. *„Neues Headset bestellen“*, *„VPN-Zugang beantragen“*) werden direkt vorgeschlagen und leiten den Anwender mit einem Klick in das strukturierte Antragsformular.
   * **1-Klick-Incident-Fallback:** Findet der Anwender keine passende Lösung oder Leistung, kann mit einem Klick direkt ein Incident eröffnet werden; der bisher getippte Text wird automatisch als Betreff und Beschreibung übernommen.
3. **Schlagwort-Verwaltung (Keywords/Tags):** An KB-Artikeln und Service-Katalog-Vorlagen können Administratoren und Redakteure gezielt Schlagwörter, Synonyme und typische Fehlermeldungen hinterlegen, um die Treffergenauigkeit der Suche maßgeblich zu steigern.
4. **Optionale LLM-Anbindung (z. B. Ollama / On-Premise):**
   * In den Systemeinstellungen kann optional ein lokales Large Language Model (z. B. via **Ollama** mit Modellen wie `llama3.2`, `mistral` oder `phi-3`) oder ein kompatibles REST-API-Backend angebunden werden.
   * **Aufgabe der KI:** Verstehen von umgangssprachlichen Freitexten, Synonymen und Absichten (*Intent Detection*), um die Eingabe semantisch auf die treffenden Service-Leistungen oder KB-Kategorien zu mappen.
   * **Datenschutz & DSGVO (On-Premise First):** Durch die Unterstützung lokaler Ollama-Instanzen verlassen keine Unternehmens- oder Melderdaten das Firmennetzwerk.
   * **Resilienz & Graceful Degradation:** Das System funktioniert vollständig autonom ohne LLM (über optimierten SQL-Fulltext- und Keyword-Abgleich). Ist ein LLM angebunden, aber nicht erreichbar oder antwortet nicht innerhalb des harten Timeouts (z. B. 2 Sekunden), greift das System nahtlos und unbemerkt auf die interne Suche zurück.

```mermaid
flowchart TD
    Requester["Melder / Endanwender"] -->|Gibt Freitext ein| Input["Zentrales Eingabefeld (Smart Search)"]
    Input --> HybridSearch{"Suche & Analyse"}
    
    subgraph Engine["Such- & Klassifikations-Engine"]
        HybridSearch --> SQL["SQL Fulltext & Schlagwort-Matching (KB & Services)"]
        HybridSearch -.->|Optional aktiv| LLM["Ollama / LLM Intent & Keyword-Extraction"]
        LLM -.->|Semantische Tags| SQL
    end

    SQL --> Results["Strukturierte Live-Vorschläge"]
    
    Results --> KB["Wissensdatenbank-Artikel (Soforthilfe)"]
    Results --> Services["Service-Katalog-Leistungen (Formulare)"]
    Results --> Fallback["Keine Lösung? ➔ Incident melden"]
    
    KB -->|Klick: 'Hat geholfen'| Deflected["✅ Ticket vermieden (Deflection Log)"]
    Services -->|Klick: 'Auswählen'| Form["🛒 Strukturiertes Bestellformular"]
    Fallback -->|Klick: 'Weiter'| Incident["🚨 Incident-Ticket mit Textübernahme"]
```

### User Stories
* **Als Melder / Endanwender** möchte ich mein Problem einfach in ein zentrales Eingabefeld tippen können, um sofort passende Schritt-für-Schritt-Anleitungen oder passende Bestellformulare zu erhalten, ohne das System verstehen zu müssen.
* **Als Melder** möchte ich bei KB-Treffern markieren können, dass der Artikel geholfen hat, damit ich kein überflüssiges Ticket anlegen muss.
* **Als Melder** möchte ich, falls keine KB-Lösung oder Leistung passt, mit einem Klick ein reguläres Ticket erstellen können, ohne meinen eingegebenen Text erneut tippen zu müssen.
* **Als Service-Desk-Administrator / Redakteur** möchte ich Schlagwörter (z. B. `excel, absturz, bluescreen`, `vpn, homeoffice, token`) an Leistungen und KB-Artikeln hinterlegen können, um häufige Suchbegriffe gezielt abzufangen.
* **Als Administrator** möchte ich eine lokale Ollama-Instanz konfigurieren und testen können, um die semantische Erkennung bei komplexen Freitexteingaben datenschutzkonform zu verbessern.
* **Als Service-Desk-Lead** möchte ich in Kennzahlen sehen, wie viele Tickets durch KB-Artikel und direkte Katalogzuweisungen erfolgreich abgewendet wurden (Deflection-Quote nach ITIL Continual Improvement).

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Konfiguration der LLM-Anbindung (Ollama), Verwaltung von Schlagwörtern an Services & KB-Artikeln, Deflection-Statistiken, Einstiegssuche nutzen. | `system_settings.manage`, `llm_config.manage`, `service_catalog.manage`, `kb.manage`, `deflection.use` |
| **Teamlead** | Pflege von Schlagwörtern an Vorlagen und KB-Artikeln, Auswertung der Deflection-Statistiken, Einstiegssuche nutzen. | `service_catalog.manage`, `kb.manage`, `reports.view`, `deflection.use` |
| **Agent** | Einsicht in KB-Schlagwörter und Nutzung der Suche. | `kb.view`, `ticket.create`, `deflection.use` |
| **Requester** | Nutzung des zentralen Einstiegsfelds, Live-Vorschläge für KB und Services, Feedback-Button (*„Gelöst“*). | `deflection.use` |
| **Approver** | Einsicht in Wissensartikel und Nutzung der Einstiegssuche. | `approval.decide`, `deflection.use` |
| **Revisor** | Revisionssichere Einsicht in Audit-Logs und Deflection-Logs, Nutzung der Einstiegssuche. | `audit.view`, `deflection.view`, `deflection.use` |

*Hinweis: Die Berechtigung `deflection.use` ist im Standard in allen Rollen aktiv.*

---

## 3. Datenbank-Design & Migrationen

*(Migration: `database/migrations/015_add_keywords_and_llm_deflection.sql` in 3NF, InnoDB, `utf8mb4_unicode_ci`, UTC).*

```sql
-- ============================================================================
-- Migration: 015_add_keywords_and_llm_deflection.sql
-- Beschreibung: Schlagwörter für KB & Services, LLM-Konfiguration und Deflection-Logs
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Schlagwörter (Keywords) an kb_articles erweitern
-- ----------------------------------------------------------------------------
SET @col_kb_kw_exists = (
    SELECT COUNT(*) FROM information_schema.columns 
    WHERE table_schema = DATABASE() AND table_name = 'kb_articles' AND column_name = 'keywords'
);
SET @sql_kb_kw = IF(@col_kb_kw_exists = 0,
    'ALTER TABLE `kb_articles` ADD COLUMN `keywords` VARCHAR(500) NULL COMMENT \'Kommaseparierte Schlagwörter & Synonyme für Deflection-Suche\' AFTER `category`',
    'SELECT 1'
);
PREPARE stmt_kb_kw FROM @sql_kb_kw;
EXECUTE stmt_kb_kw;
DEALLOCATE PREPARE stmt_kb_kw;

-- Volltext-Index auf KB-Artikel um Keywords erweitern
SET @idx_kb_search_exists = (
    SELECT COUNT(*) FROM information_schema.statistics 
    WHERE table_schema = DATABASE() AND table_name = 'kb_articles' AND index_name = 'idx_kb_search_v2'
);
SET @sql_kb_idx = IF(@idx_kb_search_exists = 0,
    'ALTER TABLE `kb_articles` ADD FULLTEXT INDEX `idx_kb_search_v2` (`title`, `content`, `keywords`)',
    'SELECT 1'
);
PREPARE stmt_kb_idx FROM @sql_kb_idx;
EXECUTE stmt_kb_idx;
DEALLOCATE PREPARE stmt_kb_idx;

-- ----------------------------------------------------------------------------
-- 2. Schlagwörter (Keywords) an service_catalog_items erweitern
-- ----------------------------------------------------------------------------
SET @col_sci_kw_exists = (
    SELECT COUNT(*) FROM information_schema.columns 
    WHERE table_schema = DATABASE() AND table_name = 'service_catalog_items' AND column_name = 'keywords'
);
SET @sql_sci_kw = IF(@col_sci_kw_exists = 0,
    'ALTER TABLE `service_catalog_items` ADD COLUMN `keywords` VARCHAR(500) NULL COMMENT \'Kommaseparierte Schlagwörter & Synonyme für Katalogsuche\' AFTER `description`',
    'SELECT 1'
);
PREPARE stmt_sci_kw FROM @sql_sci_kw;
EXECUTE stmt_sci_kw;
DEALLOCATE PREPARE stmt_sci_kw;

SET @idx_sci_search_exists = (
    SELECT COUNT(*) FROM information_schema.statistics 
    WHERE table_schema = DATABASE() AND table_name = 'service_catalog_items' AND index_name = 'idx_sci_search'
);
SET @sql_sci_idx = IF(@idx_sci_search_exists = 0,
    'ALTER TABLE `service_catalog_items` ADD FULLTEXT INDEX `idx_sci_search` (`name`, `description`, `keywords`)',
    'SELECT 1'
);
PREPARE stmt_sci_idx FROM @sql_sci_idx;
EXECUTE stmt_sci_idx;
DEALLOCATE PREPARE stmt_sci_idx;

-- ----------------------------------------------------------------------------
-- 3. LLM-Konfiguration für optionale KI-Unterstützung (Ollama / OpenAI-kompatibel)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `llm_configurations` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `is_enabled` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '0 = Aus (nur SQL), 1 = Aktiv',
    `provider` VARCHAR(50) NOT NULL DEFAULT 'ollama' COMMENT 'App\\Enums\\LlmProvider: ollama, openai_compatible',
    `api_url` VARCHAR(255) NOT NULL DEFAULT 'http://localhost:11434' COMMENT 'URL des Ollama-Daemons oder API-Gateways',
    `model_name` VARCHAR(100) NOT NULL DEFAULT 'llama3.2' COMMENT 'Name des Modells, z.B. llama3.2, mistral, phi3',
    `api_key` VARCHAR(255) NULL COMMENT 'Optionaler Bearer-Token / API-Key',
    `timeout_seconds` SMALLINT UNSIGNED NOT NULL DEFAULT 2 COMMENT 'Strikter Timeout für Web-Requests (Sekunden)',
    `temperature` DECIMAL(3,2) NOT NULL DEFAULT 0.10 COMMENT 'Niedrige Temperatur für deterministische Klassifikation',
    `system_prompt` TEXT NULL COMMENT 'Instruktionen für die Keyword-/Intent-Extraktion',
    `last_tested_at` TIMESTAMP NULL DEFAULT NULL,
    `last_test_status` VARCHAR(50) NULL COMMENT 'success, connection_failed, timeout, model_not_found',
    `last_test_message` VARCHAR(255) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Standard-Konfiguration vorbereiten (inaktiv)
INSERT INTO `llm_configurations` 
    (`id`, `is_enabled`, `provider`, `api_url`, `model_name`, `timeout_seconds`, `temperature`, `system_prompt`)
VALUES 
    (1, 0, 'ollama', 'http://localhost:11434', 'llama3.2', 2, 0.10, 
     'Du bist ein ITIL-Klassifikationsassistent. Analysiere das Anliegen des Anwenders und gib prägnante Suchbegriffe und den ITIL-Typ (incident oder service_request) als kompaktes JSON zurück.')
ON DUPLICATE KEY UPDATE `id` = `id`;

-- ----------------------------------------------------------------------------
-- 4. Tracking für Ticket-Deflection (Erfolgsmessung nach ITIL Continual Improvement)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ticket_deflection_logs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NULL COMMENT 'FK users.id (NULL bei anonymem Zugriff)',
    `search_query` VARCHAR(255) NOT NULL COMMENT 'Ursprüngliche Eingabe des Melders',
    `matched_kb_article_id` INT UNSIGNED NULL COMMENT 'FK kb_articles.id',
    `matched_catalog_item_id` INT UNSIGNED NULL COMMENT 'FK service_catalog_items.id',
    `result_action` VARCHAR(40) NOT NULL COMMENT 'App\\Enums\\DeflectionAction: resolved_by_kb, service_selected, incident_created, abandoned',
    `llm_boosted` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Wurden Treffer durch LLM-Analyse beeinflusst?',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_tdl_action` (`result_action`),
    INDEX `idx_tdl_created` (`created_at`),
    CONSTRAINT `fk_tdl_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_tdl_kb` FOREIGN KEY (`matched_kb_article_id`) REFERENCES `kb_articles` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_tdl_item` FOREIGN KEY (`matched_catalog_item_id`) REFERENCES `service_catalog_items` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
```

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, `readonly class`, strikte DTOs, reine Models ohne SQL):

### Backed Enums (`App\Enums\*`)
* **`App\Enums\LlmProvider: string`**:
  * `OLLAMA = 'ollama'`
  * `OPENAI_COMPATIBLE = 'openai_compatible'`
* **`App\Enums\DeflectionAction: string`**:
  * `RESOLVED_BY_KB = 'resolved_by_kb'`
  * `SERVICE_SELECTED = 'service_selected'`
  * `INCIDENT_CREATED = 'incident_created'`
  * `ABANDONED = 'abandoned'`
* **`App\Enums\DeflectionResultType: string`**:
  * `KB_ARTICLE = 'kb_article'`
  * `SERVICE_ITEM = 'service_item'`

### Models (`App\Models\*`)
* **`App\Models\LlmConfiguration`**: `id`, `isEnabled`, `provider`, `apiUrl`, `modelName`, `apiKey`, `timeoutSeconds`, `temperature`, `systemPrompt`, `lastTestedAt`, `lastTestStatus`, `lastTestMessage`.
* **`App\Models\TicketDeflectionLog`**: `id`, `userId`, `searchQuery`, `matchedKbArticleId`, `matchedCatalogItemId`, `resultAction`, `llmBoosted`, `createdAt`.
* Ergänzung an bestehenden Models:
  * `KbArticle`: Eigenschaft `public ?string $keywords`.
  * `ServiceCatalogItem`: Eigenschaft `public ?string $keywords`.

### Data Transfer Objects (`App\DTOs\*`, `readonly class`)
* **`App\DTOs\SmartSearchRequestDto`**:
  ```php
  declare(strict_types=1);
  namespace App\DTOs;

  final readonly class SmartSearchRequestDto
  {
      public function __construct(
          public string $query,
          public ?int $serviceCenterId = null,
          public ?int $userId = null,
          public int $limitKb = 4,
          public int $limitServices = 4,
      ) {}
  }
  ```
* **`App\DTOs\DeflectionSuggestionDto`**:
  ```php
  declare(strict_types=1);
  namespace App\DTOs;

  use App\Enums\DeflectionResultType;

  final readonly class DeflectionSuggestionDto
  {
      public function __construct(
          public DeflectionResultType $type,
          public int $id,
          public string $title,
          public string $snippet,
          public ?string $category,
          public ?string $icon,
          public string $actionUrl,
          public float $score,
          public array $matchedKeywords = [],
      ) {}
  }
  ```
* **`App\DTOs\SmartSearchResponseDto`**:
  ```php
  declare(strict_types=1);
  namespace App\DTOs;

  final readonly class SmartSearchResponseDto
  {
      /**
       * @param list<DeflectionSuggestionDto> $kbArticles
       * @param list<DeflectionSuggestionDto> $services
       */
      public function __construct(
          public string $originalQuery,
          public array $kbArticles,
          public array $services,
          public bool $llmEnhanced,
          public ?string $detectedIntent = null,
          public array $extractedKeywords = [],
      ) {}
  }
  ```
* **`App\DTOs\UpdateLlmConfigDto`**: Typisierte Validierung der Admin-Eingaben für die LLM-Konfiguration.
* **`App\DTOs\TrackDeflectionEventDto`**: Daten für den asynchronen Deflection-Feedback-Aufruf.

### Repositories (`App\Repositories\*`)
* **`LlmConfigurationRepository`**: `findConfig(): LlmConfiguration`, `save(LlmConfiguration $config): void`, `updateTestStatus(...)`.
* **`TicketDeflectionLogRepository`**: `insert(TicketDeflectionLog $log): void`, `getDeflectionStats(?DateTimeImmutable $from, ?DateTimeImmutable $to): array`.
* **Erweiterung `KnowledgeBaseRepository`**: `searchWithKeywords(string $query, array $keywords, int $limit): array`.
* **Erweiterung `ServiceCatalogRepository`**: `searchWithKeywords(string $query, array $keywords, ?int $serviceCenterId, int $limit): array`.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5, 6 & 7**:

### Neue & betroffene Services (`App\Services\*`)
1. **`LlmClientService` (bzw. `App\Services\Llm\OllamaClient`):**
   * Kapselt die HTTP-Kommunikation gegen die Ollama REST-API (`POST /api/generate` oder `/api/chat`).
   * Konfigurierbarer, strikter Socket- und cURL-Timeout (Standard: maximal 2.0 Sekunden), um Latenzen für den Endanwender auszuschließen.
   * Sendet den Melder-Freitext mit dem Systemprompt und parst strukturierte JSON-Tags (extrahierte Kernbegriffe und vermuteter Typ `incident` oder `service_request`).
   * **Graceful Degradation:** Fängt alle Netzwerkfehler, Timeouts oder ungültige JSON-Antworten sauber ab, loggt eine Debug-Meldung und liefert leere Schlagwörter zurück, sodass die lokale Suche ohne Fehler fortgesetzt wird.
2. **`SmartSearchService`:**
   * Steuert die hybride Deflection-Suche:
     1. Aufbereitung der Eingabe (Normalisierung, Tokenisierung).
     2. Falls LLM aktiv: Asynchrone Anfrage an `LlmClientService` zur Extraktion semantischer Tags.
     3. Parallele SQL-Abfrage auf `kb_articles` (Wissensdatenbank) und `service_catalog_items` (Service-Katalog) unter Berücksichtigung von Titel, Beschreibung und den neuen `keywords`-Feldern.
     4. Gewichtung & Scoring (Übereinstimmung in Keywords erhält Bonusfaktor).
     5. Zusammenstellung des typisierten `SmartSearchResponseDto`.
3. **`TicketDeflectionService`:**
   * Verarbeitet Deflection-Events: Wenn ein Melder *„Problem gelöst“* anklickt, wird der Zähler `helpful_count` des KB-Artikels inkrementiert und ein Eintrag im `TicketDeflectionLogRepository` erzeugt.
   * Berechnet Kennzahlen zur Ticketvermeidung für das Reporting-Dashboard.

### Transaktionen & Audit-Trail (`AuditLogRepository`)
* Konfigurationsänderungen an der LLM-Anbindung (Aktivierung, URL, Modellwechsel) erfolgen innerhalb einer atomaren Transaktion mit Pflichteintrag im `AuditLogRepository` (`entity_type: 'llm_config'`, `action: 'update'`).
* Änderungen an Schlagwörtern (`keywords`) von KB-Artikeln und Service-Vorlagen werden im Audit-Trail bei der jeweiligen Entität revisionssicher protokolliert.

---

## 6. Controller, Views & API-Endpunkte

Gemäß **Architekturregel 4 & 8** (Trennung Web- vs. API-Controller, einheitliches JSON-Envelope, striktes XSS-Escaping):

### Web-Controller (`App\Controllers\*`) & Views
* **Melder-Portal-Startseite (`views/dashboard/index.php` bzw. `views/portal/index.php`):**
  * Wenn der angemeldete Benutzer die Rolle `Requester` hat, erscheint prominent im oberen Bereich die **Smart Search Box** (*„Wie können wir Ihnen heute helfen?“*).
  * Darunter: Schnelleinstieg in die wichtigsten Kategorien und Übersicht über die eigenen offenen Tickets.
* **Service-Vorlagen-Editor (`views/admin/templates/form.php`):**
  * Neues Formularfeld: *„Such-Schlagwörter / Tags (kommagetrennt, z. B. maus, tastatur, peripherie, display)“*.
* **KB-Artikel-Editor (`views/kb/form.php` bzw. `views/admin/kb/form.php`):**
  * Neues Formularfeld: *„Such-Schlagwörter / Synonyme (z. B. passwort, reset, gesperrt, mfa)“*.
* **LLM-Administration (`views/admin/llm/index.php`):**
  * WebGUI zur Konfiguration: Toggle An/Aus, Provider-Auswahl, API-URL, Modellname, Timeout, System-Prompt.
  * Interaktiver Button *„Verbindung testen & Modell prüfen“* mit sofortiger Rückmeldung über Erfolg oder Fehler.

### API-Controller (`App\Controllers\Api\*`) & Vanilla JS
* **`GET /api/smart-search?q=...&center_id=...`** (`App\Controllers\Api\SmartSearchApiController`):
  * Asynchroner Endpunkt für Live-Vorschläge während des Tippens (Debounce: 300ms).
  * Gibt standardisiertes JSON zurück:
    ```json
    {
      "success": true,
      "data": {
        "original_query": "Drucker druckt nur noch Streifen",
        "llm_enhanced": true,
        "detected_intent": "incident",
        "kb_articles": [
          {
            "id": 14,
            "title": "Drucker reinigen und Druckkopf ausrichten",
            "snippet": "Wenn der Ausdruck Streifen aufweist, führen Sie folgende Schritte aus...",
            "category": "Hardware / Peripherie",
            "action_url": "/kb/14-drucker-reinigen"
          }
        ],
        "services": [
          {
            "id": 5,
            "title": "Neuen Toner / Tintenpatrone anfordern",
            "snippet": "Standard-Verbrauchsmaterial für Netzwerkdrucker bestellen",
            "category": "Arbeitsplatz & Zubehör",
            "action_url": "/tickets/create-request?template_id=5"
          }
        ],
        "fallback_incident_url": "/tickets/create-incident?title=Drucker%20druckt%20nur%20noch%20Streifen"
      },
      "error": null
    }
    ```
* **`POST /api/deflection/track`**:
  * Registriert Klicks auf KB-Artikel, *„Problem gelöst“* oder Abbruch.
* **`POST /api/admin/llm/test-connection`**:
  * Pingt die konfigurierte Ollama-URL an und prüft, ob das angegebene Modell vorhanden ist.
* **Frontend-Modul (`public/assets/js/modules/smart_search.js`):**
  * Leichtgewichtiges Vanilla-JS-Modul ohne externe Bibliotheken.
  * Tastatur-Navigation (Pfeiltasten, Enter, Esc).
  * Getrennte Darstellung von Wissensartikeln (Buch-Symbol 📖) und Bestell-Leistungen (Katalog-Symbol 🛒).

---

## 7. Abnahmekriterien & Testfälle

- [ ] **Strikte Typisierung & Architektur:** Alle neuen Klassen besitzen `declare(strict_types=1);`, DTOs sind `readonly class`, Superglobals ausschließlich in Controllern.
- [ ] **Datenbankmigration:** Migration `015_add_keywords_and_llm_deflection.sql` läuft fehlerfrei durch und fügt Spalten sowie Tabellen idempotent hinzu.
- [ ] **Schlagwort-Verwaltung:** Schlagwörter können an KB-Artikeln und Service-Vorlagen in der WebGUI gepflegt und gespeichert werden.
- [ ] **Duale Vorschlagsanzeige:** Die Suche liefert bei Treffern sowohl passende KB-Artikel als auch Service-Katalog-Vorlagen in getrennten Bereichen.
- [ ] **Incident-Fallback:** Klick auf *„Keine passende Lösung gefunden – Ticket erstellen“* öffnet das Incident-Formular mit vorausgefülltem Betreff/Text.
- [ ] **Deflection-Feedback:** Ein Klick auf *„Das hat mein Problem gelöst“* erhöht den Hilfreich-Zähler des KB-Artikels und protokolliert das Event in `ticket_deflection_logs`.
- [ ] **Optionale Ollama-Anbindung:**
  - Standardmäßig deaktiviert; Suchfunktion funktioniert autark über SQL.
  - Wenn aktiviert, werden Freitexte an Ollama gesendet und die extrahierten Tags zur Trefferverbesserung genutzt.
  - Bei Nichterreichbarkeit oder Timeout von Ollama (> 2 Sek.) bricht der Request nicht ab, sondern fällt geräuschlos auf die SQL-Suche zurück.
  - Ein interaktiver Verbindungstest in der Admin-WebGUI zeigt den Status der Ollama-Verbindung an.
- [ ] **Revisionssicherheit:** Änderungen an der LLM-Konfiguration und Schlagwörtern werden atomar im Audit-Log festgehalten.
- [ ] **Automatisierte Unit-Tests:** Unit-Tests für `SmartSearchService`, `OllamaClient` (mit Mock-HTTP/Timeout) und `TicketDeflectionService` unter `tests/Unit/` sind implementiert und erfolgreich.
