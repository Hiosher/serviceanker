# [F-031] Problem Management & Ursachenanalyse (RCA / Root Cause Analysis)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Problem Management, Incident Management, Knowledge Management, Change Enablement, Continual Improvement
* **Verwandte Features:** [`F-001 (Ticket-Vorlagen)`](001-ticket-templates-webgui.md), [`F-015 (Dynamische Vorlagen & Workflows)`](015-dynamic-templates-cmdb-workflows.md), [`F-018 (Change Management)`](018-enterprise-change-management.md), [`F-019 (Modulverwaltung)`](019-modular-architecture-and-module-management.md), [`F-025 (Ticketnummern-Schema)`](025-ticket-numbering-scheme.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Aktuell verwaltet **ServiceAnker** Störungen (`INC#`), Standard-Serviceanfragen (`SRQ#`), Änderungen (`CHG#`) und Berechtigungsaufträge (`IRM#`). Zwar existiert eine Bekannte-Fehler-Datenbank (KEDB) zur Dokumentation bekannter Fehlerbilder, es fehlt jedoch die fundamentale ITIL v4-Kernpraxis des **Problem Managements**:
1. **Keine Bündelung wiederkehrender Incidents:** Treten wiederholt identische oder verwandte Störungen auf (z. B. VPN-Verbindungsabbrüche oder Datenbank-Deadlocks), müssen diese bisher einzeln bearbeitet werden. Es fehlt die Möglichkeit, diese Störungen unter einem gemeinsamen Dachvorgang (**Problem Ticket**) zusammenzufassen.
2. **Fehlende strukturierte Ursachenanalyse (RCA):** Die tiefgehende Ursachenforschung (Root Cause Analysis, 5-Why-Methodik, Ishikawa) kann nicht formal erfasst, versioniert und nachvollziehbar dokumentiert werden.
3. **Mangelnde Kopplung an Workarounds und Changes:** Findet das Problem-Team einen Workaround oder eine endgültige Lösung, gibt es keinen automatisierten Mechanismus, um den Workaround per 1-Klick an alle verknüpften Incidents zu kommunizieren oder direkt einen Change Request (`CHG#`) zur Behebung anzustoßen.
4. **Optionale Modul-Steuerung:** Da kleinere Organisationen oft rein Incident-getrieben arbeiten, muss das Problem Management als **optionales Modul** in den Systemeinstellungen aktiviert oder deaktiviert werden können (`SystemModule::PROBLEM_MANAGEMENT`).

```mermaid
flowchart TD
    Inc1["Incident #1 (INC#)"] -->|Verknüpfen| Prb["Problem-Ticket (PRB#)\nStatus: Under Investigation"]
    Inc2["Incident #2 (INC#)"] -->|Verknüpfen| Prb
    Inc3["Incident #3 (INC#)"] -->|Verknüpfen| Prb

    Prb --> Analysis["Root Cause Analysis (RCA)\n5-Why, Auslösende Assets (CMDB)"]
    Analysis --> Workaround{"Workaround gefunden?"}
    
    Workaround -->|"Ja"| Broadcast["Workaround-Broadcasting\n(1-Klick-Aktualisierung aller Incidents)"]
    Workaround -->|"KEDB Eintrag"| Kedb["Übernahme in KEDB\n(known_error_database)"]
    
    Analysis --> ChangeCheck{"Permanente Behebung erfordert RFC?"}
    ChangeCheck -->|"Ja"| CreateChange["1-Klick Change erstellen (CHG#)\nVerknüpfung Problem <-> Change"]
    
    CreateChange --> Resolve["Problem gelöst (Resolved / Closed)\n-> Alle offenen Incidents schließen"]
```

### User Stories
* **Als Problem Manager / Teamlead** möchte ich wiederkehrende Incidents zu einem **Problem-Ticket (`PRB#YYYY-MM-DD-xxxx`)** zusammenfassen, um die zugrundeliegende Ursache koordiniert zu analysieren.
* **Als Agent / Problem-Bearbeiter** möchte ich strukturierte RCA-Felder (Root Cause, 5-Why-Kette, auslösende CIs) pflegen, um eine nachhaltige Fehlerbeseitigung zu dokumentieren.
* **Als Problem Manager** möchte ich einen dokumentierten Workaround mit einem Klick als Notiz oder Lösung an alle verknüpften Incidents ausrollen (*Workaround Broadcasting*).
* **Als Problem Manager** möchte ich aus einem Problem heraus direkt einen KEDB-Artikel veröffentlichen oder einen RFC (`CHG#`) für die permanente Behebung anlegen.
* **Als Administrator** möchte ich das Modul *Problem Management* in den Systemeinstellungen über das Vier-Augen-Prinzip oder via `.env` (`MODULE_PROBLEM_MANAGEMENT_ENABLED`) aktivieren oder deaktivieren können.

---

## 2. Modul-Steuerung & Feature-Toggle (Systemeinstellungen)

Das Feature wird als eigenständiges, optionales Systemmodul gemäß Architektur von **F-019** implementiert:

* **Enum-Erweiterung:** `App\Enums\SystemModule::PROBLEM_MANAGEMENT = 'problem_management'`
* **Konfigurations-Key (`system_settings`):** `module.problem_management.enabled` (Standard: `1`)
* **Umgebungsvariable (`.env`):** `MODULE_PROBLEM_MANAGEMENT_ENABLED=true|false`
* **Vier-Augen-Prinzip (Dual Control):** Deaktivierung oder Reaktivierung über `/admin/modules` erfordert Freigabe durch einen zweiten Administrator.
* **Verhalten bei Deaktivierung (`isEnabled() === false`):**
  * Der Hauptnavigationspunkt **„Problem Management“** (`/problems`) wird vollständig ausgeblendet.
  * Direkte Aufrufe von `/problems/*` werden von der `ModuleToggleMiddleware` mit HTTP 403 / Redirect und Hinweismeldung blockiert.
  * In der Incident-Detailansicht werden die Schaltflächen *„Neues Problem aus Incident erstellen“* und *„Mit bestehendem Problem verknüpfen“* ausgeblendet.
  * Dashboard-Widgets für offene Problem-Tickets werden unterdrückt.

---

## 3. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Modul-Aktivierung, Problem-Kategorien, Schließung und Löschung. | `problem.manage`, `problem.delete`, `module.manage` |
| **Teamlead / Problem Manager** | Erstellen, Bearbeiten, Zuweisen, RCA-Freigabe, Workaround-Broadcasting, Schließen. | `problem.view`, `problem.create`, `problem.edit`, `problem.broadcast`, `problem.close` |
| **Agent** | Einsehen aller Problems, Erstellen neuer Problems aus Incidents, Verknüpfen von Incidents, Pflege von RCA-Notizen. | `problem.view`, `problem.create`, `problem.link_incident` |
| **Requester** | Kein Zugriff auf Problem-Management (rein interne IT-Praxis). | – |
| **Revisor** | Lückenloser Lesezugriff auf alle Problem-Tickets, RCA-Verläufe, verknüpfte Incidents/Changes und den Audit-Trail. | `problem.view`, `audit.view` |

---

## 4. Datenbank-Design & Migrationen

Geplante Migration: `database/migrations/039_create_problem_management.sql` (unterstützt MySQL 8.4, PostgreSQL 14+ und MS SQL Server 2017+ gemäß **F-016**):

```sql
-- 1. Tabelle für Problem-Tickets
CREATE TABLE IF NOT EXISTS `problems` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `problem_number` VARCHAR(32) NOT NULL UNIQUE COMMENT 'Format PRB#YYYY-MM-DD-xxxx',
    `service_center_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `description` MEDIUMTEXT NOT NULL,
    `status` VARCHAR(32) NOT NULL DEFAULT 'draft' COMMENT 'draft, under_investigation, workaround_found, known_error, resolved, closed',
    `priority` VARCHAR(16) NOT NULL DEFAULT 'medium',
    `assigned_user_id` INT UNSIGNED NULL,
    `root_cause` MEDIUMTEXT NULL COMMENT 'Dokumentierte Grundursache',
    `five_whys` JSON NULL COMMENT 'Strukturierte 5-Why Kette als JSON-Array',
    `workaround` MEDIUMTEXT NULL COMMENT 'Temporäre Umgehungslösung',
    `workaround_published_at` TIMESTAMP NULL,
    `resolution` MEDIUMTEXT NULL COMMENT 'Endgültige Behebung',
    `resolved_at` TIMESTAMP NULL,
    `closed_at` TIMESTAMP NULL,
    `kedb_article_id` INT UNSIGNED NULL,
    `change_ticket_id` INT UNSIGNED NULL,
    `created_by_user_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_problem_sc` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_problem_assignee` FOREIGN KEY (`assigned_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_problem_creator` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Verknüpfungstabelle n:m zwischen Incidents und Problems
CREATE TABLE IF NOT EXISTS `problem_incident_links` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `problem_id` INT UNSIGNED NOT NULL,
    `incident_id` INT UNSIGNED NOT NULL,
    `linked_by_user_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_pil_problem` FOREIGN KEY (`problem_id`) REFERENCES `problems` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pil_incident` FOREIGN KEY (`incident_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pil_user` FOREIGN KEY (`linked_by_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    UNIQUE KEY `uk_problem_incident` (`problem_id`, `incident_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Verknüpfungstabelle zwischen Problems und CMDB-Assets
CREATE TABLE IF NOT EXISTS `problem_asset_links` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `problem_id` INT UNSIGNED NOT NULL,
    `ci_item_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_pal_problem` FOREIGN KEY (`problem_id`) REFERENCES `problems` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pal_asset` FOREIGN KEY (`ci_item_id`) REFERENCES `configuration_items` (`id`) ON DELETE CASCADE,
    UNIQUE KEY `uk_problem_asset` (`problem_id`, `ci_item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## 5. Domänen-Schicht & Architekturmuster

* **Backed Enums (`App\Enums\*`):**
  * `ProblemStatus: string`: `DRAFT = 'draft'`, `UNDER_INVESTIGATION = 'under_investigation'`, `WORKAROUND_FOUND = 'workaround_found'`, `KNOWN_ERROR = 'known_error'`, `RESOLVED = 'resolved'`, `CLOSED = 'closed'`.
  * `TicketType::PROBLEM = 'problem'` (Ergänzung in `App\Enums\TicketType` für Nummernkreis `PRB#`).
* **Models (`App\Models\*`):**
  * `Problem`: Reine Entität mit typisierten Eigenschaften (`id`, `problemNumber`, `title`, `status`, `rootCause`, `fiveWhys`, etc.).
  * `ProblemIncidentLink`: Entität für die Verknüpfung zwischen Problem und Ticket.
* **DTOs (`App\DTOs\Problem\*`, `readonly class`):**
  * `CreateProblemDto`: Validierte Eingabedaten zur Ticketerstellung.
  * `UpdateProblemRcaDto`: Eingabe von Root Cause, 5-Whys und CMDB-Assets.
  * `PublishWorkaroundDto`: Verteilung des Workarounds an verknüpfte Incidents inkl. Checkbox für automatisches Benachrichtigen.
  * `LinkIncidentDto`, `UnlinkIncidentDto`.
* **Repositories (`App\Repositories\*`):**
  * `ProblemRepository`: CRUD-Operationen, Filterung nach Status und Service-Center, Zählung offener Incidents.
  * `ProblemLinkRepository`: Verwaltung von `problem_incident_links` und `problem_asset_links`.
* **Services (`App\Services\*`):**
  * `ProblemService`: Steuerung des Problem-Lebenszyklus, Transaktionshoheit, Audit-Log-Erstellung, Workaround-Broadcasting via `TicketEmailService` / `TicketService`.

---

## 6. Controller, Views & Schnittstellen

* **Web-Controller (`App\Controllers\ProblemController`):**
  * `GET /problems`: Übersicht aller Problems (Queue-Filter, Suchfeld, Status-Karten).
  * `GET /problems/create`: Erfassungsformular (optional vorbefüllt mit Incident-ID).
  * `POST /problems`: Speichern eines neuen Problem-Tickets.
  * `GET /problems/{id}`: Detailansicht mit Tabs (Details & RCA, Verknüpfte Incidents, Betroffene CMDB-Assets, Audit-Historie).
  * `POST /problems/{id}/rca`: Aktualisieren von Ursache und 5-Whys.
  * `POST /problems/{id}/broadcast-workaround`: Workaround an alle verknüpften Incidents senden.
  * `POST /problems/{id}/link-incident`: Incident verknüpfen.
  * `POST /problems/{id}/create-change`: Direkter Sprung zur Change-Erstellung mit Vorausfüllung.
* **API-Controller (`App\Controllers\Api\ProblemApiController`):**
  * `GET /api/problems/search`: Schnellsuche für Autocomplete beim Verknüpfen in der Incident-Maske.

---

## 7. Abnahmekriterien & Testfälle

- [x] Modul kann in den Systemeinstellungen über das Vier-Augen-Prinzip deaktiviert und reaktiviert werden.
- [x] Bei inaktivem Modul werden Menüpunkte und Verknüpfungs-Buttons im Incident sauber ausgeblendet.
- [x] Problem-Nummern folgen strikt dem Format `PRB#YYYY-MM-DD-xxxx`.
- [x] Verknüpfung von 1..n Incidents zu einem Problem funktioniert konsistent in derselben DB-Transaktion.
- [x] Das Ausrollen eines Workarounds aktualisiert auf Wunsch alle verknüpften Incidents und erzeugt revisionssichere Audit-Log-Einträge.
- [x] Vollständige Multi-DB-Kompatibilität (MySQL, PostgreSQL, MS SQL).
- [x] Unit- und Integrationstests unter `tests/Unit/ProblemManagementTest.php` laufen fehlerfrei durch.
