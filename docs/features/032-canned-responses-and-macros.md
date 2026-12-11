# [F-032] Textbausteine (Canned Responses) & 1-Klick-Aktions-Makros für die Ticketbearbeitung

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Incident Management, Service Request Management, Continual Improvement
* **Verwandte Features:** [`F-001 (Ticket-Vorlagen)`](001-ticket-templates-webgui.md), [`F-013 (Ticket-Mail-Kommunikation)`](013-ticket-email-communication-and-replies.md), [`F-019 (Modulverwaltung)`](019-modular-architecture-and-module-management.md), [`F-022 (Mail-Antworten & Weiterleiten)`](022-ticket-email-reply-and-forward.md), [`F-023 (Ticket-Ergonomie)`](023-ticket-ergonomics-sticky-actions-and-collapsible-sidebar.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Service-Desk-Mitarbeiter bearbeiten täglich eine Vielzahl repetitiver Anfragen (z. B. Passwort-Resets, VPN-Einrichtungsanleitungen, Nachfragen zu fehlenden Logdateien). Die manuelle Beantwortung bindet erhebliche Arbeitszeit und führt zu inkonsistenter Kommunikation.
Gleichzeitig erfordern wiederkehrende Arbeitsabläufe mehrere aufeinanderfolgende Klicks (z. B. Status auf `pending_customer` setzen + Frist pausieren + Nachfrage-Textbaustein in das Antwortfeld einfügen + dem Anrufer per Mail senden).

Für eine maximale Steigerung der Bearbeiter-Ergonomie und Antwortgeschwindigkeit werden zwei eng verzahnte Werkzeuge eingeführt:
1. **Zentrale & Service-Center-spezifische Textbausteine (Canned Responses):** Wiederverwendbare Antwort- und Kommentarvorlagen mit dynamischer Platzhalter-Interpolation (`{{requester.name}}`, `{{ticket.number}}`, `{{agent.name}}`, etc.), filterbar nach Service-Center und über Schnellbefehl (z. B. Slash `/` im Editor) abrufbar.
2. **1-Klick-Aktions-Makros:** Konfigurierbare Aktionsbündel, die mit einem Klick eine Kette von Aktionen atomar ausführen (Statuswechsel, Zuweisung, Einsetzen von Antworten, Zuweisen von Service-Centern, Tags oder Prioritäten).
3. **Optionale Modul-Steuerung:** Das Modul kann als eigenständige Einheit in den Systemeinstellungen aktiviert oder deaktiviert werden (`SystemModule::CANNED_RESPONSES_MACROS`).

```mermaid
flowchart TD
    Agent["Bearbeiter im Ticket"] --> ActionSelect{"Aktion wählen"}
    
    ActionSelect -->|"Textbaustein einfügen"| CR["Textbaustein-Auswahl\n(Suche oder Slash-Befehl)"]
    CR --> Interpolate["Platzhalter auflösen\n{{requester.name}} -> Max Mustermann\n{{ticket.number}} -> INC#2026-10-29-0042"]
    Interpolate --> Editor["Text landet im Kommentar-/Mail-Editor"]

    ActionSelect -->|"Makro ausführen"| Macro["1-Klick-Makro auswählen\n(z. B. 'Rückfrage an Kunden & Warten')"]
    Macro --> Exec["Atomare Ausführung im Service:\n1. Status -> pending_customer\n2. Zuweisen -> aktueller Bearbeiter\n3. Antworttext einfügen & versenden\n4. Audit-Log mit Makro-Name schreiben"]
```

### User Stories
* **Als Agent** möchte ich im Kommentar- und E-Mail-Editor über ein Dropdown oder einen Schnellbefehl vorkonfigurierte Textbausteine mit dynamischen Platzhaltern einfügen können, um Anfragen schnell und standardisiert zu beantworten.
* **Als Agent** möchte ich mit einem Klick ein Makro ausführen (z. B. *„Kunde antwortet nicht – Reminder 1“* oder *„Standard-Lösung & Schließen“*), das Statuswechsel, Mail-Versand und Zuweisung in einem Arbeitsschritt bündelt.
* **Als Teamlead** möchte ich Textbausteine und Makros für mein Service-Center (z. B. IT oder HR) erstellen und verwalten können.
* **Als Administrator** möchte ich globale Textbausteine definieren und das gesamte Modul in den Systemeinstellungen über das Vier-Augen-Prinzip aktivieren oder deaktivieren können.
* **Als Revisor** möchte ich im Audit-Trail lückenlos nachvollziehen können, wenn ein Makro ausgeführt wurde und welche Teilaktionen dabei getätigt wurden.

---

## 2. Modul-Steuerung & Feature-Toggle (Systemeinstellungen)

* **Enum-Erweiterung:** `App\Enums\SystemModule::CANNED_RESPONSES_MACROS = 'canned_responses_macros'`
* **Konfigurations-Key (`system_settings`):** `module.canned_responses_macros.enabled` (Standard: `1`)
* **Umgebungsvariable (`.env`):** `MODULE_CANNED_RESPONSES_MACROS_ENABLED=true|false`
* **Vier-Augen-Prinzip (Dual Control):** Deaktivierung oder Aktivierung erfordert Freigabe durch einen zweiten Administrator.
* **Verhalten bei Deaktivierung (`isEnabled() === false`):**
  * In der Ticket-Detailansicht und im E-Mail-Composer werden die Schnellaktions-Menüs für Textbausteine und Makros ausgeblendet.
  * Die Administrationsmenüs `/admin/canned-responses` und `/admin/macros` werden ausgeblendet und per Middleware mit HTTP 403 geschützt.
  * Die entsprechenden API-Endpunkte unter `/api/canned-responses` und `/api/macros` liefern HTTP 404 / 503.

---

## 3. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Modul-Aktivierung, Verwaltung globaler und center-spezifischer Textbausteine & Makros. | `macro.manage`, `canned_response.manage`, `module.manage` |
| **Teamlead** | Erstellen und Bearbeiten von Makros und Textbausteinen für das eigene Service-Center. | `macro.manage`, `canned_response.manage` |
| **Agent** | Nutzen aller verfügbaren Textbausteine und Makros bei der Ticketbearbeitung; Erstellen persönlicher Vorlagen. | `macro.use`, `canned_response.use` |
| **Requester** | Keine Sichtbarkeit (reines Bearbeiter-Werkzeug). | – |
| **Revisor** | Lesender Zugriff auf Makro-Konfigurationen und Audit-Logging der Ausführungen. | `macro.view`, `canned_response.view`, `audit.view` |

---

## 4. Datenbank-Design & Migrationen

Migration: `database/migrations/042_create_canned_responses_and_macros.sql`:

```sql
-- 1. Tabelle für Textbausteine (Canned Responses)
CREATE TABLE IF NOT EXISTS `canned_responses` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `service_center_id` INT UNSIGNED NULL COMMENT 'NULL = global für alle Service-Center',
    `category` VARCHAR(64) NOT NULL DEFAULT 'Allgemein',
    `title` VARCHAR(150) NOT NULL,
    `shortcut` VARCHAR(32) NULL UNIQUE COMMENT 'z. B. /pwdreset für Schnellauswahl',
    `content` MEDIUMTEXT NOT NULL COMMENT 'Inhalt mit {{placeholder}} Syntax',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by_user_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_cr_sc` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cr_user` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabelle für Aktions-Makros
CREATE TABLE IF NOT EXISTS `ticket_macros` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `service_center_id` INT UNSIGNED NULL COMMENT 'NULL = global',
    `name` VARCHAR(150) NOT NULL,
    `description` VARCHAR(255) NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by_user_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_macro_sc` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_macro_user` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabelle für Einzelschritte eines Makros
CREATE TABLE IF NOT EXISTS `ticket_macro_actions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `macro_id` INT UNSIGNED NOT NULL,
    `action_type` VARCHAR(64) NOT NULL COMMENT 'set_status, assign_user, set_priority, add_comment, send_email, add_tags',
    `action_value` JSON NOT NULL COMMENT 'Parameter der Aktion',
    `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    CONSTRAINT `fk_tma_macro` FOREIGN KEY (`macro_id`) REFERENCES `ticket_macros` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## 5. Domänen-Schicht & Architekturmuster

* **Backed Enums (`App\Enums\*`):**
  * `MacroActionType: string`: `SET_STATUS = 'set_status'`, `ASSIGN_USER = 'assign_user'`, `SET_PRIORITY = 'set_priority'`, `ADD_COMMENT = 'add_comment'`, `SEND_EMAIL = 'send_email'`, `TRANSFER_SERVICE_CENTER = 'transfer_service_center'`.
* **Models (`App\Models\*`):**
  * `CannedResponse`: Repräsentiert eine Textvorlage mit Platzhaltern.
  * `TicketMacro`: Aggregat für ein Makro inkl. Liste von `TicketMacroAction`.
* **DTOs (`App\DTOs\Macro\*`, `readonly class`):**
  * `CreateCannedResponseDto`, `UpdateCannedResponseDto`.
  * `CreateTicketMacroDto`, `ExecuteMacroDto`.
* **Repositories (`App\Repositories\*`):**
  * `CannedResponseRepository`: Abruf nach Service-Center, Suche nach Titel/Shortcut.
  * `TicketMacroRepository`: Abruf aktiver Makros mit zugehörigen Aktionen.
* **Services (`App\Services\*`):**
  * `CannedResponseService`: Interpolation dynamischer Platzhalter (`PlaceholderEngine`, inkl. abwärtskompatibler Unterstrich- und `service_center.name`-Aliase sowie Erhalt von Ticket-/Melder-Platzhaltern bei fehlendem Ticket-Kontext).
  * `MacroExecutionService`: Atomare Transaktionssteuerung bei der Makro-Ausführung, Validierung von Statusübergängen (`TicketStateMachine`), Auslösen von E-Mails und Schreiben des aggregierten Audit-Log-Eintrags.

---

## 6. Controller, Views & Schnittstellen

* **Admin-Controller (`App\Controllers\Admin\MacroAdminController` & `CannedResponseAdminController`):**
  * `GET /admin/canned-responses`: Liste und Editor für Textbausteine.
  * `POST /admin/canned-responses`: Anlegen / Bearbeiten.
  * `GET /admin/macros`: Verwaltung von Makros und deren Aktionsketten.
* **API-Controller (`App\Controllers\Api\MacroApiController`):**
  * `GET /api/canned-responses?service_center_id=...`: Abruf für Schnellsuche/Typeahead im Editor.
  * `POST /api/tickets/{id}/apply-macro`: Führt ein Makro atomar auf dem Ticket aus und gibt den aktualisierten Ticket-Status zurück.

---

## 7. Abnahmekriterien & Testfälle

- [x] Modul kann in `/admin/modules` deaktiviert werden; UI-Elemente und Routen werden bei Inaktivität sofort blockiert.
- [x] Platzhalter (`{{requester.name}}`, etc.) werden fehlerfrei und ohne HTML-Injections gerendert.
- [x] Makro-Ausführungen laufen in einer atomaren Datenbanktransaktion ab (Rollback bei Validierungsfehlern).
- [x] Ein `audit_logs`-Eintrag dokumentiert die Ausführung des Makros inklusive aller modifizierten Felder.
- [x] Unit- und Integrationstests unter `tests/Unit/CannedResponsesAndMacrosTest.php` sind erfolgreich.
