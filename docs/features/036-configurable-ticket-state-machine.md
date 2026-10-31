# [F-036] Konfigurierbare Ticket-Statusübergänge (ITIL-Regelwerk vs. Individuelles Übergangsmodell)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Incident Management, Service Request Management, Service Desk, Continual Improvement
* **Verwandte Features:** F-004 (RBAC), F-013 (Ticket-E-Mail-Kommunikation), F-023 (Sticky Action Bar), F-032 (Makros)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Im strikten ITIL-v4-Regelwerk müssen neu eingegangene Tickets (`new` / *Neu*) zwingend zuerst zugewiesen (`assigned`) oder aktiv in Bearbeitung genommen (`in_progress`) werden, bevor eine Rückfrage gestellt (`pending_customer` / `pending_vendor`) oder das Ticket geschlossen (`closed`) werden kann.
In der Praxis – insbesondere in kleineren und mittleren Betrieben (KMU) oder bei flachen Service-Desk-Strukturen, in denen auch Administratoren direkt in die operative Ticketbearbeitung eingebunden sind – ist dieses starre Phasenmodell oft zu unflexibel (z. B. wenn direkt auf ein neues Ticket per E-Mail mit einer Rückfrage geantwortet und der Status sofort auf *„Warten auf Kunde“* gesetzt werden soll).

Ziel von **F-036** ist es, die Ticket-Statusübergänge in den **Systemeinstellungen (`/admin/settings?tab=transitions`)** flexibel steuerbar zu machen:
1. **Modus „Striktes ITIL-v4-Regelwerk“ (`itil` – Standard):** Bewahrt das klassische, phasenweise ITIL-Zustandsmodell.
2. **Modus „Individuell steuerbare Statusübergänge“ (`custom`):** Erlaubt Administratoren, über eine übersichtliche Übergangs-Matrix (Von-Status &rarr; Nach-Status) sowohl für **IT-Personal (`agent`, `teamlead`, `asset_manager`, `admin`)** als auch für **Melder (`requester`)** sowie für die **Pflichtfeld-Regeln** (Lösungstext-Pflicht, Rückfrage-Kommentar-Pflicht, Wiedereröffnungs-Kommentar-Pflicht) festzulegen, welche Statuswechsel zulässig sind – inklusive Schnellvorlagen (*„ITIL-Standard“* und *„Praxis / KMU (Flexibel)“*).

### User Stories
* **Als Systemadministrator** möchte ich in den Systemeinstellungen zwischen dem strikten ITIL-Regelwerk und einer individuellen Statusübergangs-Matrix umschalten können, damit unser Service-Desk ohne künstliche Zwischenschritte direkt aus dem Status *„Neu“* auf *„Warten auf Kunde“* oder *„Geschlossen“* wechseln kann.
* **Als Bearbeiter oder Administrator** möchte ich beim Beantworten eines neuen Tickets per E-Mail nur erlaubte Ziel-Status vorausgewählt bekommen bzw. im individuellen Modus sofort in *„Warten auf Kunde“* wechseln können, ohne eine Fehlermeldung zu erhalten.
* **Als IT-Revisor** möchte ich sicherstellen, dass jede Änderung der Statusübergangs-Regeln revisionssicher im `audit_logs` protokolliert wird und die Rolle `revisor` unabhängig von der Matrix stets schreibgeschützt (Read-Only) bleibt.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Konfiguration des Übergangsmodus & der Matrix in `/admin/settings?tab=transitions`; operative Statuswechsel gemäß IT-Staff-Matrix | `system.settings`, `ticket.work` |
| **Teamlead** | Operative Statuswechsel gemäß aktiver IT-Staff-Matrix | `ticket.work` |
| **Agent** | Operative Statuswechsel gemäß aktiver IT-Staff-Matrix | `ticket.work` |
| **Approver** | Keine operativen Ticket-Statusübergänge (entscheidet über Genehmigungsschritte) | `approval.decide` |
| **Requester** | Statuswechsel an eigenen Tickets gemäß aktiver Melder-Matrix (Standard: `pending_customer -> in_progress`, `resolved -> closed`, `resolved -> in_progress`) | `ticket.create`, `ticket.view.own` |
| **Revisor** | Unveränderlich schreibgeschützt (Read-Only Invariante); Lesezugriff auf Audit-Logs | `audit.view`, `ticket.view.all` |

---

## 3. Datenbank-Design & Migrationen

Die Persistenz nutzt die bestehende Tabelle `system_settings` (`setting_key`, `setting_value`). Es sind keine neuen Tabellen erforderlich; optionale Standardwerte werden falls nicht vorhanden aus den Code-Defaults geladen:
* `ticket.state_machine.mode`: `'itil'` (Standard) oder `'custom'`
* `ticket.state_machine.staff_transitions`: JSON-Map `array<string, list<string>>` (Erlaubte Zielstatus je Ausgangsstatus für IT-Staff)
* `ticket.state_machine.requester_transitions`: JSON-Map `array<string, list<string>>` (Erlaubte Zielstatus je Ausgangsstatus für Melder)
* `ticket.state_machine.require_resolution_summary`: `'1'` (Standard) oder `'0'`
* `ticket.state_machine.require_pending_comment`: `'1'` (Standard) oder `'0'`
* `ticket.state_machine.require_reopen_comment`: `'1'` (Standard) oder `'0'`

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **Backed Enums (`App\Enums\*`):**
  * `App\Enums\StateMachineMode`: `ITIL = 'itil'`, `CUSTOM = 'custom'`
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `App\DTOs\TicketStateMachineConfigDto`: Kapselt den aktiven Modus (`StateMachineMode`), die Übergangsmatrizen (`staffTransitions`, `requesterTransitions`) sowie die drei Pflichtfeld-Flags (`requireResolutionSummary`, `requirePendingComment`, `requireReopenComment`).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Betroffene Services (`App\Services\*`):**
  * `App\Services\TicketStateMachine`:
    * Lädt die aktive Konfiguration (mit statischem Request-Cache und optionalem `PDO`-Injection-Fallback, sodass Unit-Tests ohne DB-Verbindung weiterhin deterministisch mit dem ITIL-Standard laufen).
    * Stellt neben `getItilDefaultStaffTransitions()` und `getItilDefaultRequesterTransitions()` auch das Praxis-Preset `getFlexibleDefaultStaffTransitions()` bereit (inkl. `new -> pending_customer`, `new -> pending_vendor`, Direkt-Schließung etc.).
    * Speichert und setzt die Konfiguration über `saveConfiguration()` und `resetToItilDefaults()` atomar in einer Datenbanktransaktion inkl. `AuditLoggerService`-Protokollierung (`entity_type = 'system_settings'`, `action = 'ticket_state_machine_updated'` bzw. `'ticket_state_machine_reset'`).

---

## 6. Controller, Views & API-Endpunkte

* **Web-Controller (`App\Controllers\Admin\SystemSettingsController`):**
  * `GET /admin/settings?tab=transitions`: Rendert den Reiter *„Ticket-Statusübergänge“* mit Modus-Umschalter (`ITIL-Regelwerk` vs. `Individuell`), Vorlagen-Buttons (*ITIL-Standard*, *Praxis/KMU Flexibel*), interaktiver Übergangs-Matrix und Pflichtfeld-Optionen.
  * `POST /admin/settings/transitions`: Speichert die Statusübergangs-Konfiguration.
  * `POST /admin/settings/transitions/reset`: Setzt die Statusübergänge auf das ITIL-Standardregelwerk zurück.
* **Ticket-Detailansicht (`views/tickets/show.php`):**
  * Im E-Mail-Tab (*„Status nach Versand“*) werden die Optionen gegen `$allowedNextStatuses` abgeglichen, sodass `pending_customer` nur dann automatisch vorausgewählt ist, wenn der Übergang aus dem aktuellen Ticket-Status auch erlaubt ist.

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen und geänderten PHP-Klassen.
- [x] Keine Superglobals außerhalb der Controller-Schicht; Übergabe über `TicketStateMachineConfigDto`.
- [x] Jede Änderung der Statusübergangs-Konfiguration erzeugt atomar einen `audit_logs`-Eintrag.
- [x] `Revisor` (`UserRole::REVISOR`) bleibt in jedem Modus unveränderlich schreibgeschützt.
- [x] Vollständige Dokumentation der Statusübergänge und Rollenberechtigungen in `docs/USER_MANUAL.md`, `docs/ADMIN_MANUAL.md` und `docs/TECHNICAL_DOCUMENTATION.md`.
- [x] Unit-Tests in `tests/Unit/StateMachineTest.php` prüfen sowohl den ITIL-Modus als auch den individuellen Modus und das Praxis-Preset.
