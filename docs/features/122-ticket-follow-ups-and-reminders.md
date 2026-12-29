# [F-122] Wiedervorlagen für Tickets (Follow-ups, Snooze & Fristerinnerungen)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Incident Management, Service Request Management, Service Desk, Continual Improvement
* **Verwandte Features:** F-023 (Sticky Action Bar), F-024 (Aktivitätstracking & Antwortindikatoren), F-032 (1-Klick-Aktions-Makros), F-036 (Konfigurierbare Ticket-Statusübergänge), F-038 (Modulare Benachrichtigungs-Präferenzen), F-054 (NavigationService), F-068 (Bearbeitbare System-E-Mail-Vorlagen), F-074 (Internationalisierung), F-076 (Spalten-Personalisierung), F-112 (Automatisches Schließen gelöster Tickets), F-118 (Sicheres Inbound-E-Mail-Threading)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Im operativen Service-Desk-Betrieb stehen oft zahlreiche Tickets gleichzeitig in den Zuständen **In Bearbeitung** oder **Warten auf Kunde / Hersteller** (z. B. nach einer Rückfrage an einen externen Hersteller, zu der binnen einer Woche eine Rückmeldung erwartet wird). Ohne zeitgesteuerte Wiedervorlagen geht in größeren Ticket-Queues schnell die Übersicht verloren: offene Warte-Vorgänge geraten in Vergessenheit oder müssen manuell regelmäßig durchgesehen werden.

Mit **Wiedervorlagen für Tickets (F-122)** erhalten Bearbeiter ein statusunabhängiges, rein internes Wiedervorlage- und Snooze-System mit klarer Eindeutigkeit (maximal eine aktive Wiedervorlage pro Ticket), Werktags-/Geschäftszeiten-Schnellwahl, gezieltem Ausblenden im Fokus-Filter (*Aktion erforderlich*), automatischer Fälligkeits-Auslösung per CLI-Worker sowie voller Integration in Statuswechsel, E-Mail-Versand, Massenaktionen, 1-Klick-Makros, Dashboard und Sidebar.

### User Stories
* **Als Bearbeiter (Agent)** möchte ich an jedem offenen Ticket (z. B. *In Bearbeitung*, *Warten auf Hersteller*, *Warten auf Kunde*) eine Wiedervorlage mit Datum/Uhrzeit, 1-Klick-Werktags-Schnellwahl und optionaler interner Notiz setzen können – auch direkt beim Statuswechsel auf *Warten* oder beim Versenden einer E-Mail an Kunde/Hersteller.
* **Als Bearbeiter (Agent)** möchte ich, dass Tickets mit zukünftiger Wiedervorlage in *„Aktion erforderlich“* ausgeblendet bleiben und bei Fälligkeit automatisch ganz nach oben rutschen, mir einmalig per E-Mail sowie über Sidebar-Badge und Dashboard gemeldet werden und optional still von *Warten* zurück auf *In Bearbeitung* gestellt werden (ohne verwirrende Status-E-Mail an den Melder).
* **Als Bearbeiter (Agent)** möchte ich pro Wiedervorlage entscheiden können, ob eine vorzeitige Antwort des Melders oder angeschriebenen Dritten (`known_contact`) die Wiedervorlage automatisch erledigt oder bewusst bestehen lässt (z. B. bei automatischen Eingangsbestätigungen).
* **Als Teamlead** möchte ich im eigenen Tab *„Wiedervorlagen“* zwischen *„Meine & unzugewiesene“* und *„Alle im Service-Center“* wechseln, überfällige Wiedervorlagen auch für abwesende Kollegen verschieben/erledigen und bei unzugewiesenen Tickets als Eskalationsempfänger benachrichtigt werden.
* **Als Administrator** möchte ich unter `/admin/transitions` analog zu Auto-Close die Wiedervorlagen global aktivieren/deaktivieren, Standard-Uhrzeit und Defaults (Auto-Rückwechsel, Auto-Aufheben bei Antwort) pflegen sowie optional eine Pflicht-Wiedervorlage beim Wechsel auf *Warten auf Kunde / Hersteller* aktivieren.
* **Als Revisor** möchte ich jede Anlage, Verschiebung, Fälligkeit, Aufhebung und Konfigurationsänderung revisionssicher im Audit-Trail einsehen können, ohne selbst schreibend eingreifen zu können.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen Pflicht-Permission-Slugs eingeführt; sämtliche Endpunkte nutzen bestehende, fail-closed geprüfte Ticket- und Admin-Berechtigungen sowie strikte Service-Center-Isolation (`allowedServiceCenterIds`):

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Konfiguration auf `/admin/transitions` (`system.settings`), E-Mail-Vorlage unter `/admin/mail?tab=templates` sowie volle Ticket-Wiedervorlage-Steuerung bei Center-Zugriff | – (nutzt `system.settings`, `ticket.work`) |
| **Teamlead** | Anlegen, Bearbeiten, Verschieben & Erledigen für Tickets der eigenen Service-Center (`ticket.work`); Team-Ansicht *„Alle im Service-Center“*; Fallback-Empfänger für unzugewiesene Tickets | – (nutzt `ticket.work`) |
| **Agent** | Anlegen, Bearbeiten, Verschieben & Erledigen für Tickets der eigenen Service-Center (`ticket.work`), inkl. Urlaubsvertretung im selben Center | – (nutzt `ticket.work`) |
| **Approver** | Nur Lesezugriff auf freigegebene Tickets (sofern Staff-Center-Zugriff); kein Schreibzugriff ohne `ticket.work` | – |
| **Requester** | **Vollständig unsichtbar:** Melder und Mitmelder sehen keinerlei Wiedervorlagen, Notizen, Badges, Tabs oder interne System-Einträge und erhalten keine Wiedervorlage-Mails | – |
| **Revisor** | Strikt schreibgeschützte Einsicht in Wiedervorlagen, Konfiguration und Audit-Trail (`RevisorReadOnlyMiddleware`) | – |

---

## 3. Datenbank-Design & Migrationen

Synchronisierte Multi-DBMS-Migration **`103_add_ticket_follow_ups.sql`** unter:
* `database/migrations/103_add_ticket_follow_ups.sql` (MySQL/MariaDB)
* `database/migrations/mysql/103_add_ticket_follow_ups.sql` (MySQL/MariaDB-Spiegel)
* `database/migrations/pgsql/103_add_ticket_follow_ups.sql` (PostgreSQL 14+)
* `database/migrations/sqlsrv/103_add_ticket_follow_ups.sql` (MS SQL Server 2017+, ohne Multiple-Cascade-Paths)

Schema-Erweiterungen:
1. **Neue Tabelle `ticket_follow_ups`** (3NF, InnoDB, `utf8mb4_unicode_ci`, UTC; registriert in `DatabaseMigrationService::TRANSFER_ORDER`):
   * `id` (`INT UNSIGNED AUTO_INCREMENT` / `SERIAL` / `INT IDENTITY(1,1)` PK)
   * `ticket_id` (`INT UNSIGNED NOT NULL`, FK -> `tickets(id)` ON DELETE CASCADE)
   * `status` (`VARCHAR(32) NOT NULL DEFAULT 'scheduled'`: `scheduled`, `due`, `completed`, `cancelled`)
   * `due_at` (`TIMESTAMP NOT NULL` / `DATETIME2 NOT NULL` — UTC)
   * `note` (`VARCHAR(500) NULL DEFAULT NULL` — rein interne Notiz)
   * `auto_resume_on_due` (`TINYINT(1)` / `SMALLINT` / `BIT`, `NOT NULL DEFAULT 1`)
   * `cancel_on_reply` (`TINYINT(1)` / `SMALLINT` / `BIT`, `NOT NULL DEFAULT 1`)
   * `created_by_user_id` (`INT UNSIGNED NULL DEFAULT NULL`, FK -> `users(id)` ON DELETE SET NULL / NO ACTION in SQLSRV)
   * `updated_by_user_id` (`INT UNSIGNED NULL DEFAULT NULL`, FK -> `users(id)` ON DELETE SET NULL / NO ACTION in SQLSRV)
   * `triggered_at` (`TIMESTAMP NULL DEFAULT NULL` — Idempotenz-Guard des Workers)
   * `notified_at` (`TIMESTAMP NULL DEFAULT NULL` — Zeitstempel der einmaligen E-Mail-Benachrichtigung)
   * `resolved_at` (`TIMESTAMP NULL DEFAULT NULL`)
   * `resolved_by_user_id` (`INT UNSIGNED NULL DEFAULT NULL`, FK -> `users(id)` ON DELETE SET NULL / NO ACTION in SQLSRV)
   * `resolution_reason` (`VARCHAR(64) NULL DEFAULT NULL`: `manual_completed`, `manual_cancelled`, `ticket_resolved`, `ticket_closed`, `incoming_reply`, `service_center_transfer`)
   * `reschedule_count` (`INT NOT NULL DEFAULT 0`)
   * `history_json` (`TEXT NULL` — kompakte JSON-Timeline für diese Wiedervorlage)
   * `created_at`, `updated_at` (`TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP`)
   * Indizes: `idx_tfu_ticket_status (ticket_id, status)`, `idx_tfu_status_due_at (status, due_at)`
2. **Denormalisierte Schnellzugriffsspalten auf `tickets`** (für performante Multi-DBMS-Sortierung, Listenfilter, Snooze und Badges ohne Subquery-Lock-in):
   * `follow_up_at` (`TIMESTAMP NULL DEFAULT NULL` / `DATETIME2 NULL DEFAULT NULL`)
   * `follow_up_status` (`VARCHAR(20) NULL DEFAULT NULL`: `'scheduled'`, `'due'` oder `NULL`)
   * `follow_up_set_at` (`TIMESTAMP NULL DEFAULT NULL` / `DATETIME2 NULL DEFAULT NULL`)
   * Index `idx_tickets_follow_up (follow_up_status, follow_up_at)`
3. **Idempotenter Seed in `system_settings`**:
   * `ticket.follow_up.enabled` = `'1'`
   * `ticket.follow_up.default_time` = `'09:00'`
   * `ticket.follow_up.default_auto_resume` = `'1'`
   * `ticket.follow_up.default_cancel_on_reply` = `'1'`
   * `ticket.follow_up.mandatory_on_pending` = `'0'`

---

## 4. Domänen-Schicht (Enums, Models, DTOs, Repositories)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, typisierte `readonly class` DTOs, reine Models ohne SQL):

* **Backed Enums (`App\Enums\*`):**
  * `App\Enums\TicketFollowUpStatus` (`scheduled`, `due`, `completed`, `cancelled`)
  * `App\Enums\NotificationEvent`: neuer Case `TICKET_FOLLOW_UP_DUE` (`ticket.follow_up_due`)
  * `App\Enums\SystemEmailTemplate`: neuer Case `TICKET_FOLLOW_UP_DUE` (`ticket.follow_up_due`)
  * `App\Enums\MacroActionType`: neuer Case `SET_FOLLOW_UP` (`set_follow_up`)
* **Models (`App\Models\*`):**
  * `App\Models\TicketFollowUp` (inkl. typisierter Historien-Auswertung, `isActive()`, `isDue()`, `isScheduled()`)
  * `App\Models\Ticket`: erweitert um `?DateTimeImmutable $followUpAt = null`, `?TicketFollowUpStatus $followUpStatus = null`, `?DateTimeImmutable $followUpSetAt = null`
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `App\DTOs\TicketFollowUpConfigDto`
  * `App\DTOs\SetTicketFollowUpDto`
  * `App\DTOs\ResolveTicketFollowUpDto`
  * `App\DTOs\TicketFollowUpRunResultDto`
  * `App\DTOs\TicketFilterDto`: erweitert um `bool $hideScheduledFollowUps = false` und `?string $followUpScope = null` (`'mine'` | `'center'`)
  * `App\DTOs\Navigation\NavigationItemDto`: erweitert um `?string $badgeTitle = null`
  * `App\DTOs\Navigation\NavigationContextDto`: erweitert um `int $dueFollowUpsCount = 0`
  * `App\DTOs\SendTicketEmailDto` & `App\DTOs\TransferTicketCenterDto`: optionale Wiedervorlage-Felder (`followUpDueAt`, `followUpNote`, `followUpAutoResume`, `followUpCancelOnReply`, `removeFollowUp`)
* **Repositories (`App\Repositories\*`):**
  * `App\Repositories\TicketFollowUpRepository`: reine PDO-Persistenz für `ticket_follow_ups` + Synchronisation der Denormalisierungsfelder auf `tickets`, atomarer Worker-Claim (`claimDueFollowUp()`), Zähler für Sidebar/Dashboard (mit strikter `allowedServiceCenterIds`-Isolation).
  * `App\Repositories\TicketRepository`: Erweiterung um Hydratisierung der `follow_up_*`-Spalten, Sortierung `follow_up_at`, Snooze in `needs_attention`, Tab `follow_ups` (inkl. Scope `mine` / `center`) sowie Toggle `hideScheduledFollowUps`.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Neuer Service (`App\Services\TicketFollowUpService`):**
  * **Konfiguration:** Lädt und speichert `TicketFollowUpConfigDto` revisionssicher in `system_settings` (`ticket_follow_up_config_updated`), inkl. Validierung von `defaultTime` (`HH:MM`).
  * **Zeitberechnung & Presets:** Berechnet 1-Klick-Schnellwahlziele (`+2h`, `tomorrow`, `+3_business_days`, `+1_week`, `+2_weeks`) sowie relative Makro-Offsets (`hours`, `business_days`, `calendar_days`) in der Instanz-Anzeigezeitzone unter Berücksichtigung der Geschäftszeiten & Feiertage des Ticket-SLA-Profils (`SlaCalculatorService` / `SlaRepository`) mit sauberem Mo–Fr-Fallback bei fristfreien Tickets.
  * **Anlegen / Aktualisieren / Verschieben (`setOrUpdateFollowUp()`):** Prüft `ticket.work`, Staff-Center-Schreibzugriff (kein Revisor/Melder), offener Ticketstatus (`$ticket->status->isOpen()`), Zukunftszeitpunkt (max. +365 Tage) und Notizlänge (<= 500 Zeichen). Schreibt atomar in `ticket_follow_ups` + `tickets.follow_up_*`, pflegt `history_json` (inkl. `reschedule_count`), und protokolliert `ticket_follow_up_set` / `ticket_follow_up_rescheduled` im `audit_logs`.
  * **Erledigen / Aufheben (`resolveFollowUp()`):** Markiert aktive Wiedervorlage als `completed` oder `cancelled`, leert `tickets.follow_up_*`, ergänzt `history_json` und protokolliert atomar `ticket_follow_up_completed` / `ticket_follow_up_cancelled`.
  * **Automatische Lebenszyklus-Hooks:**
    * `cancelActiveForTicketStatusChange()`: hebt aktive Wiedervorlagen bei `resolved` / `closed` atomar auf.
    * `handleIncomingExternalReply()`: hebt aktive Wiedervorlagen mit `cancel_on_reply = true` bei verifizierten Antworten (`requester`, `co_requester`, `known_contact`) atomar auf (ignoriert Staff-Notizen, unterdrückte Auto-Replies und `third_party`-Quarantäne).
    * `assertPendingFollowUpRequirement()`: prüft den optionalen Admin-Schalter `mandatory_on_pending` beim Wechsel in `pending_customer` / `pending_vendor`.
  * **Periodischer Worker (`processDueFollowUps()`):**
    * Sucht fällige Wiedervorlagen (`status = 'scheduled' AND due_at <= :now`), führt atomaren Idempotenz-Claim (`WHERE id = :id AND status = 'scheduled' AND triggered_at IS NULL`, `rowCount() === 1`) durch.
    * Falls Ticket inzwischen `resolved`/`closed`: automatisch bereinigen ohne Mail.
    * Setzt `status = 'due'`, `triggered_at = now`, `tickets.follow_up_status = 'due'`.
    * Falls `auto_resume_on_due = true` und Ticket in `pending_customer` / `pending_vendor`: **stiller interner Rückwechsel** auf `in_progress` (inkl. `TicketStatusChangedEvent(..., suppressRequesterNotification: true)` → `PauseSlaOnPendingListener` nimmt SLA-Uhr wieder auf, `QueueNotificationMailListener` sendet **keine** Status-Mail an den Melder).
    * Erstellt kompakten internen Systemkommentar (`is_internal = 1`, `author_id = NULL`), aktualisiert `last_activity_at` (so rutscht das Ticket in *Aktion erforderlich* / *Ungelesen* ganz nach oben) und schreibt `ticket_follow_up_due` in `audit_logs`.
    * Ermittelt Empfänger strikt **fail-closed** gegen aktuelle Aktivität und Service-Center-Mitgliedschaft (1. zugewiesener Bearbeiter, 2. Service-Center-Teamleads, 3. alle aktiven Mitglieder des Service-Centers) und reiht einmalig `NotificationEvent::TICKET_FOLLOW_UP_DUE` (in Empfängersprache, Präferenz-geprüft nach `F-038`) in `mail_queue` ein.
* **Anpassungen bestehender Services & Listener:**
  * `TicketService`: `changeStatus()` (optional inline Wiedervorlage + `mandatory_on_pending`-Check + automatisches Aufheben bei `resolved`/`closed`), `addComment()` (Aufruf `handleIncomingExternalReply()` bei `requester`/`co_requester`/`known_contact`).
  * `TicketEmailService`: optionale atomare Wiedervorlage in `sendEmail()` + `mandatory_on_pending`-Prüfung bei `transition_status` in `pending_*`.
  * `TicketTransferService`: optionale Entfernung (`removeFollowUp`) bei Transfer in vertrauliche Service-Center + Audit-Protokollierung.
  * `MacroExecutionService`: neuer Action-Type `MacroActionType::SET_FOLLOW_UP` mit relativem Zeitversatz + Berücksichtigung von `mandatory_on_pending` innerhalb derselben Makro-Ausführung.
  * `TicketStatusChangedEvent` & `QueueNotificationMailListener`: neues Flag `bool $suppressRequesterNotification = false` für stille interne Rückwechsel.
  * `NotificationPreferenceService`: Registrierung von `NotificationEvent::TICKET_FOLLOW_UP_DUE` (rein internes Staff-Event, Standard aktiv für `agent`/`teamlead`/`admin`, ausgeblendet für reine `requester`).
  * `NavigationService` & `DashboardController`: Zähler für eigene + unzugewiesene fällige Wiedervorlagen (`countDueForStaffUser()`).
  * `UserUiPreferenceService`: neue Spalte `follow_up` in `TABLE_TICKETS` (Standard sichtbar für Staff, ausgeblendet für Requester).
  * `cli/cron_ticket_follow_up.php`, `bin/worker.php` (`ticket:follow-up`), `app/Core/ProcessLock.php`, `app/Services/MaintenanceModeService.php`.

---

## 6. Controller, Views & Frontend

* **Web-Controller & Routen (`app/Config/routes.php`):**
  * `POST /tickets/{id}/follow-up` (`TicketController::saveFollowUp`, `AuthMiddleware`, `can:ticket.work`, `module:ticketing`)
  * `POST /tickets/{id}/follow-up/resolve` (`TicketController::resolveFollowUp`, `AuthMiddleware`, `can:ticket.work`, `module:ticketing`)
  * `POST /tickets/bulk` (`TicketController::bulkAction`, erweitert um Aktionen `follow_up_set`, `follow_up_clear` sowie optionale Wiedervorlage bei Bulk-Statuswechsel auf `pending_*`)
  * `POST /admin/settings/transitions/follow-up` (`SystemSettingsController::saveFollowUp`, `AuthMiddleware`, `can:system.settings`, `module:ticketing`)
* **Views (`views/`):**
  * `views/tickets/index.php`: neuer Aktivitäts-Tab *„Wiedervorlagen“* (inkl. Scope-Umschalter *„Meine & unzugewiesene“* / *„Alle im Service-Center“*), Checkbox-Toggle *„Geplante Wiedervorlagen ausblenden“*, personalisierbare Spalte *„Wiedervorlage“* + Sortieroption, Bulk-Aktion *„Wiedervorlage setzen / aufheben“*.
  * `views/tickets/show.php`: Fällig-/Überfällig-Banner (nur intern), einklappbare Seitenleisten-Karte *„Wiedervorlage“* (Status, Datum, Notiz, Optionen, 1-Klick-Verschieben, Erledigen, kompakte Änderungshistorie), neuer Sticky-Action-Bar-Button & Drawer *„Wiedervorlage“* mit 1-Klick-Presets, aufklappbare Direkt-Option im Statuswechsel-Panel und im E-Mail-Formular sowie Option im Transfer-Dialog (vertrauliche Center).
  * `views/dashboard/index.php`: neue klickbare Pill-Kachel *„Fällige Wiedervorlagen“* in `#dashboard-involvement-widget`.
  * `views/partials/sidebar.php`: dynamisches `title`-Attribut via `$navItem->badgeTitle` für das Zählerbadge am Menüpunkt *„Tickets“*.
  * `views/admin/transitions/index.php`: neue eigenständige Konfigurationskarte *„Wiedervorlagen für Tickets“* analog zu Auto-Close.
  * `views/admin/macros/form.php` (und zugehöriges Makro-JS): Konfigurationsoberfläche für den neuen Makro-Baustein `set_follow_up`.
* **ES6-JS & CSS (`public/assets/`):**
  * `public/assets/js/modules/ticket_actions.js`: Registrierung des `follow_up`-Drawers, 1-Klick-Preset-Buttons, automatisches Einblenden der Direkt-Wiedervorlage bei Status `pending_customer`/`pending_vendor` (inkl. Pflichthinweis bei aktivem `mandatory_on_pending`) sowie im E-Mail-Formular.
  * `public/assets/js/modules/tickets_list.js` (bzw. Bulk-JS): Steuerung der Bulk-Wiedervorlage-Felder.
  * `public/assets/css/main.css`: Design-Token-basierte Klassen für Fällig-/Geplant-Badges, Banner und Historienliste (strikt ohne `#hex`-Literale, ohne Bootstrap-Klassen, ohne Inline-Styles).

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

- [x] **Fail-Closed Auth & RBAC:** Keine `user_id = 1`-Fallbacks (`author_id = NULL`, `actor_user_id = NULL`); Schreibendpunkte über `can:ticket.work` / `can:system.settings` und `module:ticketing` sowie `TicketService::assertStaffCenterWriteAccess()` geschützt; Revisor streng read-only.
- [x] **Strikte Melder- & Vertraulichkeits-Isolation:** Melder und Mitmelder erhalten keinerlei Wiedervorlage-Daten in Views, Filtern, Spalten, Verlaufs-Einträgen oder Mails. Alle Listen-, Tab-, Dashboard- und Sidebar-Zähler erzwingen `allowedServiceCenterIds` fail-closed im Service-/Repository-Layer. Der Worker prüft Empfänger vor E-Mail-Versand live gegen Aktivstatus und aktuelle Service-Center-Mitgliedschaft (auch nach Transfer in ein vertrauliches Center).
- [x] **Stiller Rückwechsel ohne Datenabfluss:** Automatische Rückwechsel (`Warten` → `In Bearbeitung`) durch Wiedervorlagen versenden keine Statuswechsel-Mail an Melder und leaken keine internen Wiedervorlage-Notizen.
- [x] **CSRF, XSS, CSP & CLI-Sicherheit:** Alle POST-Routen sind CSRF-geschützt; Ausgaben nutzen `e()` / `_e()` / `format_datetime()`; keine `<script>`/`<style>`/`on*=` in Views; `cli/cron_ticket_follow_up.php` nutzt `bootstrap_cli.php` (`CliGuard::assertCli()`) und `ProcessLock` mit atomarem DB-Idempotenz-Guard; portables Multi-DBMS-SQL ohne Dialekt-Lock-ins.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen und geänderten PHP-Dateien.
- [x] Synchronisierte Migration `103` für MySQL, PostgreSQL und MS SQL Server sowie Registrierung in `DatabaseMigrationService::TRANSFER_ORDER`.
- [x] Revisionssichere `audit_logs`-Einträge für Konfiguration, Setzen, Verschieben, Fälligkeit, Erledigen/Aufheben und Transfer-Entfernung.
- [x] Umfangreiche Unit-Tests (`tests/Unit/TicketFollowUpTest.php`) für Konfiguration, Zeit-/Werktags-Presets, Setzen/Verschieben/Erledigen, Worker-Idempotenz & stillen Rückwechsel, Empfänger-Fallback & Vertraulichkeits-Isolation, eingehende Antworten (`requester`/`known_contact` vs. `staff`/`third_party`), `resolved`/`closed`-Aufhebung, Pflicht-Wiedervorlage bei Warten, Bulk & Makro `set_follow_up`, Listenfilter/Snooze sowie Multi-DBMS-Migrationskonsistenz.
- [x] 100 % DE/EN-Sprachparität (`lang/de/`, `lang/en/`), synchronisierte Dokumentation & `CHANGELOG.md`, `php bin/verify_docs.php` (`Alle 15 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`).
