# [F-112] Automatisches Schließen gelöster Tickets (Auto-Close `Gelöst → Geschlossen`) & automatische Wiedereröffnung bei Rückmeldung

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Incident Management, Service Request Management, Service Desk, Continual Improvement
* **Verwandte Features:** F-036 (Konfigurierbare Ticket-Statusübergänge), F-038 (Modulare Benachrichtigungs-Präferenzen), F-068 (Bearbeitbare System-E-Mail-Vorlagen), F-074 (Internationalisierung), F-077 (Ticket-Kollaboration & Ad-hoc-Genehmigungen), F-099 (Restrukturierung Admin-Navigation)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Im täglichen Service-Desk-Betrieb verbleiben viele gelöste Tickets dauerhaft im Status **Gelöst** (`resolved`), weil Melder eine erfolgreiche Lösung selten aktiv bestätigen und manuell auf **Geschlossen** (`closed`) setzen. Gleichzeitig ist ein geregeltes Zeitfenster nach der Lösung nach ITIL v4 wichtig, damit Melder bei fortbestehenden Problemen unkompliziert reagieren können. Bisher fehlte eine automatisierte, zentral unter `/admin/transitions` steuerbare Übergangslogik von `Gelöst` nach `Geschlossen` inklusive Vorwarnung, Schutz vor vorzeitigem Schließen offener Teilvorgänge und automatischer Wiedereröffnung bei erneuter Rückmeldung.

### User Stories
* **Als Administrator** möchte ich auf `/admin/transitions` unabhängig vom State-Machine-Modus (*ITIL-Standard* vs. *Individuell*) das automatische Schließen gelöster Tickets nach einer konfigurierbaren Anzahl Kalendertage, selektiv pro Ticket-Typ (`Incident`, `Service Request`, `Problem`), mit optionaler Vorwarn-E-Mail, optionaler Abschluss-E-Mail und anpassbarem Systemkommentar steuern und eine Live-Vorschau aktuell fälliger Tickets sehen.
* **Als Bearbeiter** möchte ich am gelösten Ticket direkt das voraussichtliche automatische Schließdatum sowie eventuelle Sperrgründe sehen und das automatische Schließen für einzelne Sonderfälle dauerhaft aussetzen (Opt-out) und bei Bedarf wieder aktivieren können.
* **Als Melder** möchte ich rechtzeitig vor der automatischen Schließung eine einmalige Erinnerungs-E-Mail erhalten und ein gelöstes Ticket durch eine einfache öffentliche Antwort im Portal oder per E-Mail automatisch wieder in den Status *In Bearbeitung* überführen können.
* **Als Revisor** möchte ich jede Konfigurationsänderung, jede Per-Ticket-Ausnahme, jede versandte Vorwarnung und jede automatische Schließung lückenlos und revisionssicher im Audit-Trail nachvollziehen können.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen RBAC-Berechtigungen eingeführt; alle Endpunkte nutzen bestehende, strikt fail-closed geprüfte Berechtigungen und Service-Center-Isolationen:

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Konfiguration auf `/admin/transitions` (`system.settings`) sowie Per-Ticket-Opt-out bei Center-Zugehörigkeit | – (nutzt `system.settings`) |
| **Teamlead** | Anzeige des geplanten Schließdatums & Per-Ticket-Opt-out für zugängliche Tickets | – |
| **Agent** | Anzeige des geplanten Schließdatums & Per-Ticket-Opt-out für zugängliche Tickets (inkl. Isolation vertraulicher Center) | – |
| **Approver** | Nur Leseanzeige am Ticket; kein Per-Ticket-Opt-out | – |
| **Requester** | Leseanzeige des geplanten Schließdatums am eigenen gelösten Ticket; automatische Wiedereröffnung durch Antwort (gemäß Melder-Matrix) | – |
| **Revisor** | Strikt schreibgeschützte Einsicht in Ticketstatus, Konfiguration und Audit-Trail | – |

---

## 3. Datenbank-Design & Migrationen

Neue synchronisierte Multi-DBMS-Migration **`094_add_ticket_auto_close.sql`** unter:
* `database/migrations/094_add_ticket_auto_close.sql` (MySQL/MariaDB)
* `database/migrations/mysql/094_add_ticket_auto_close.sql` (MySQL/MariaDB-Spiegel)
* `database/migrations/pgsql/094_add_ticket_auto_close.sql` (PostgreSQL 14+)
* `database/migrations/sqlsrv/094_add_ticket_auto_close.sql` (MS SQL Server 2017+)

Änderungen:
1. **`tickets`**:
   * `auto_close_warning_sent_at` (`TIMESTAMP NULL` / `DATETIME2 NULL`): Zeitstempel der einmalig versandten Vorwarn-E-Mail für die aktuelle Gelöst-Phase (wird bei Wiedereröffnung oder erneuter Lösung zurückgesetzt).
   * `auto_close_exempt` (`TINYINT(1)` / `SMALLINT` / `BIT`, `NOT NULL DEFAULT 0`): Dauerhafte Per-Ticket-Ausnahme gegen automatisches Schließen.
   * Index `idx_tickets_status_resolved_at` auf `(status, resolved_at)` für effiziente Worker- und Vorschau-Abfragen.
2. **`ticket_comments`**:
   * `author_id` wird nullable (`NULL` erlaubt), damit automatische Systemkommentare revisionssicher ohne `user_id = 1`-Fallback gespeichert werden können.
3. **`system_settings`** (idempotenter Initial-Seed, falls Schlüssel noch nicht existieren):
   * `ticket.auto_close.enabled` = `'1'`
   * `ticket.auto_close.close_after_days` = `'7'`
   * `ticket.auto_close.enabled_types` = `'["incident","service_request"]'`
   * `ticket.auto_close.warning_enabled` = `'1'`
   * `ticket.auto_close.warning_days_before` = `'2'`
   * `ticket.auto_close.send_closure_email` = `'1'`
   * `ticket.auto_close.closure_comment` = `''`

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, typisierte `readonly class` DTOs, reine Models ohne SQL):

* **Backed Enums (`App\Enums\*`):**
  * `App\Enums\SystemEmailTemplate`: neue Cases `TICKET_AUTO_CLOSE_WARNING` (`ticket.auto_close_warning`) und `TICKET_AUTO_CLOSED` (`ticket.auto_closed`)
  * `App\Enums\NotificationEvent`: neue Cases `TICKET_AUTO_CLOSE_WARNING` (`ticket.auto_close_warning`) und `TICKET_AUTO_CLOSED` (`ticket.auto_closed`)
* **Models (`App\Models\*`):**
  * `App\Models\Ticket`: erweitert um `?DateTimeImmutable $autoCloseWarningSentAt = null` und `bool $autoCloseExempt = false`
  * `App\Models\TicketComment`: `authorId` auf `?int` erweitert inkl. `isSystem(): bool`
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `App\DTOs\TicketAutoCloseConfigDto`
  * `App\DTOs\TicketAutoClosePreviewDto`
  * `App\DTOs\TicketAutoCloseStatusDto`
  * `App\DTOs\TicketAutoCloseRunResultDto`
* **Repositories (`App\Repositories\*`):**
  * `App\Repositories\TicketRepository`: Erweiterung um Abfragen für gelöste Auto-Close-Kandidaten, Setzen/Zurücksetzen von `auto_close_warning_sent_at`, Umschalten von `auto_close_exempt`, Prüfungen auf offene Subtasks/Kollaborationen/Child-Tickets sowie nullable `author_id` bei `insertComment()` und `hydrateComment()`.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Neuer Service (`App\Services\TicketAutoCloseService`):**
  * Lädt und speichert die Auto-Close-Konfiguration revisionssicher in `system_settings` (Validierung: `closeAfterDays` 1–365; wenn `warningEnabled`, dann `1 <= warningDaysBefore < closeAfterDays`; `enabledTypes` gegen `TicketType::cases()`).
  * Berechnet Live-Vorschau (`getPreviewStats()`) und Einzel-Ticket-Status (`getTicketStatusSummary()`) inkl. Sperrgründen:
    1. Per-Ticket-Ausnahme (`auto_close_exempt`)
    2. Offene Genehmigungen (`ApprovalWorkflowService::hasPendingApprovalsForTicket()`)
    3. Offene Kollaborationen (`TicketCollaborationService` / Repository)
    4. Offene Unteraufgaben (`ticket_subtasks` mit `is_completed = 0`)
    5. Master-Tickets mit noch offenen Child-Tickets (`TicketRepository::findOpenChildTickets()`)
  * **Schonfrist-Schutz für Bestands- & Alttickets:** Ist die Vorwarnung aktiv und `auto_close_warning_sent_at IS NULL`, wird ab `resolved_at + (closeAfterDays - warningDaysBefore)` zuerst einmalig gewarnt (`auto_close_warning_sent_at = now`); das Schließen erfolgt frühestens, wenn sowohl `now >= resolved_at + closeAfterDays` als auch `now >= auto_close_warning_sent_at + warningDaysBefore` erfüllt sind. Blockierte Tickets werden weder vorgewarnt noch geschlossen.
  * **Atomares Schließen (`processDueTickets()`):** Optimistic Locking (`version`), öffentlicher Systemkommentar (`author_id = NULL`, Standardtext über i18n oder konfigurierter Text mit `{days}`), Audit-Log (`actor_user_id = null`, `action = 'auto_closed'`), dedizierte E-Mail `ticket.auto_closed` (wenn `sendClosureEmail = true` & Benutzerpräferenz aktiv) sowie reguläres `TicketStatusChangedEvent(..., isAutoClose: true)` für `WorkflowChildTicketListener` und Webhooks (`auto_closed: true`).
  * **Per-Ticket-Opt-out (`setTicketExempt()`):** Prüft Center-Isolation (`assertConfidentialAccess`, reguläre Staff-Mitgliedschaft, kein Revisor/Approver), aktualisiert `tickets.auto_close_exempt` und protokolliert atomar `auto_close_exempt_updated` im Audit-Log.
* **Anpassung `App\Services\TicketService`:**
  * Automatische Wiedereröffnung (`RESOLVED → IN_PROGRESS`) in `addComment()` bei nicht-internen Kommentaren des Melders oder eingehenden E-Mails (Melder & externe Dritte), sofern `TicketStateMachine::canTransition(RESOLVED, IN_PROGRESS, REQUESTER)` erlaubt ist; öffentliche Portal-Kommentare von Bearbeitern eröffnen nicht wieder. Setzt `resolved_at`, `closed_at` und `auto_close_warning_sent_at` zurück (`auto_close_exempt` bleibt dauerhaft erhalten) und feuert `TicketStatusChangedEvent`.
  * `changeStatus()` setzt `auto_close_warning_sent_at` bei Wiedereröffnung oder erneuter Lösung zurück.
* **Anpassung Event-Listener:**
  * `QueueNotificationMailListener`: überspringt generische `ticket.status_changed`-Mail bei `$event->isAutoClose === true` (verhindert Doppelversand und respektiert die Abschaltbarkeit der Abschluss-Mail).
  * `QueueWebhookEventListener`: ergänzt `'auto_closed' => $event->isAutoClose` im Payload von `ticket.status_changed`.
* **CLI-Worker & Wartungsmodus:**
  * `cli/cron_ticket_auto_close.php` (mit `cli/bootstrap_cli.php`, `flock()`, Modul-Check `SystemModule::TICKETING`), registriert in `bin/worker.php` (`$periodicScripts` + `ticket:auto-close`) und `MaintenanceModeService`.

---

## 6. Controller, Views & API-Endpunkte

* **Web-Controller & Routen:**
  * `GET /admin/transitions` (`SystemSettingsController::transitions`): zeigt zusätzlich die eigenständige Karte *„Automatisches Schließen gelöster Tickets“* mit Live-Vorschau an.
  * `POST /admin/settings/transitions/auto-close` (`SystemSettingsController::saveAutoClose`, Middleware `AuthMiddleware`, `can:system.settings`, `module:ticketing`): speichert Auto-Close-Einstellungen unabhängig vom Modus und vom Matrix-Reset.
  * `POST /tickets/{id}/auto-close-exempt` (`TicketController::toggleAutoCloseExempt`, Middleware `AuthMiddleware`, `module:ticketing`): schaltet die dauerhafte Per-Ticket-Ausnahme für berechtigte Bearbeiter um.
* **Views (`views/`):**
  * `views/admin/transitions/index.php`: eigene Karte mit separatem `<form>` (strikt ohne Inline-JS/CSS, ohne Modus-Umschaltung auf `CUSTOM`, Live-Vorschau-Kennzahlen).
  * `views/tickets/show.php`: kompakter Hinweis im Lösungsbereich zu geplantem Schließdatum, versandter Vorwarnung, Sperrgründen bzw. aktivem Opt-out sowie Toggle-Formular für berechtigte Bearbeiter; lokalisierte Darstellung von Systemkommentaren (`author_id === null`).
* **JS (`public/assets/js/modules/admin_settings.js`):**
  * Deklarative Ein-/Ausblendung bzw. Aktivierung der abhängigen Vorwarnungs- und Detailfelder ohne Beeinflussung des `ITIL`/`CUSTOM`-Modus.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

- [x] **Fail-Closed Auth & RBAC:** Keine `user_id = 1`-Fallbacks (`ticket_comments.author_id` nullable, `audit_logs.actor_user_id = null`); `/admin/settings/transitions/auto-close` durch `can:system.settings` & `module:ticketing` geschützt; Per-Ticket-Opt-out prüft Staff-Status, `revisor`/`approver`-Sperre und Center-Mitgliedschaft fail-closed.
- [x] **Vertrauliche Service-Center:** Per-Ticket-Opt-out und Ticket-Anzeige erzwingen strikt `assertConfidentialAccess()` und `hasRegularStaffCenterMembership()`. Die Live-Vorschau auf `/admin/transitions` gibt ausschließlich aggregierte Kennzahlen ohne Ticketnummern oder Inhalte aus.
- [x] **CSRF, XSS & CSP:** Alle POST-Routen sind CSRF-geschützt; alle Ausgaben nutzen `e()`, `_e()` und `format_datetime()`; keine Inline-Skripte oder Inline-Styles.
- [x] **CLI-Sicherheit & Multi-DBMS:** `cli/cron_ticket_auto_close.php` bindet `cli/bootstrap_cli.php` (inkl. `CliGuard::assertCli()` und Wartungsmodus-Drain-Guard) sowie exklusives `flock()` ein; sämtliche SQL-Abfragen verzichten auf Dialekt-Lock-ins und mehrfach genutzte benannte PDO-Parameter.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen und geänderten PHP-Dateien.
- [x] Synchronisierte Migration `094` für MySQL, PostgreSQL und MS SQL Server inkl. Default-Werten.
- [x] Revisionssichere Audit-Log-Einträge für Konfiguration, Per-Ticket-Opt-out, Vorwarnungen, Auto-Schließung und Auto-Wiedereröffnung.
- [x] Unit-Tests (`tests/Unit/TicketAutoCloseTest.php`) decken Konfiguration, Validierung, Altticket-Vorwarnungs-Schonfrist, alle 5 Sperren, Per-Ticket-Opt-out (inkl. Dauerhaftigkeit über Wiedereröffnung), Systemkommentar, E-Mail-Templates/Unterdrückung von `ticket.status_changed`, Auto-Wiedereröffnung (Melder/E-Mail vs. Bearbeiter & Melder-Matrix) sowie Migrations-Konsistenz ab.
- [x] `php bin/verify_docs.php` (`Alle 15 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`) laufen fehlerfrei durch.
