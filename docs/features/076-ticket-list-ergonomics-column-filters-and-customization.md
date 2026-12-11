# [F-076] Ticket-Übersicht Ergonomie: Einheitliche Suche, Spaltenkopf-Filter, Individualisierbare Spalten & Sichtbarkeits-Statistiken

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Incident Management, Service Request Management, Continual Improvement
* **Verwandte Features:** F-002, F-024, F-040, F-069, F-074

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Die Ticket-Übersicht (`/tickets`) wies bisher redundante Elemente (doppelte Ticket-Zähler-Badges, zwei parallele Suchfelder für normale Suche und Inline-Schnellsuche sowie eine separate Filter-Karte über der Tabelle) auf. Zudem berücksichtigte die Kennzahlen-Leiste (`.stat-bar`) nicht die Service-Center-Sichtbarkeit (`allowedServiceCenterIds`) bzw. den gewählten Service-Center-Filter, und die 1-Klick-Drilldowns deckten sich nicht exakt mit den angezeigten Kachel-Zahlen (z. B. zeigten „Offene Störungen“ beim Klick auch gelöste/geschlossene Störungen). Außerdem konnten Benutzer weder Spalten ein-/ausblenden noch deren Reihenfolge an ihre Arbeitsweise anpassen.

### User Stories
* **Als Bearbeiter (Agent / Teamlead)** möchte ich in der Ticket-Übersicht über ein einziges Suchfeld links oben suchen und direkt in den Spaltenköpfen nach Service-Center, Typ, Priorität, Status (inkl. *Alle offenen* / *Frist pausiert*) und Bearbeiter filtern können, damit ich maximal viel Platz für die Ticket-Liste habe.
* **Als Bearbeiter oder Melder** möchte ich Spalten meiner Ticket-Tabelle ein- und ausblenden sowie per Drag & Drop oder Hoch/Runter-Buttons umsortieren können und diese Einstellung geräteübergreifend in meinem Benutzerkonto gespeichert wissen, damit ich nur die für mich relevanten Informationen in meiner bevorzugten Reihenfolge sehe.
* **Als Bearbeiter mit eingeschränkter Service-Center-Zuordnung** möchte ich, dass die Kennzahlen-Leiste (`.stat-bar` sowie die Dashboard-Kacheln) ausschließlich Tickets zählt, die ich tatsächlich sehen darf (und auf `/tickets` mein aktiv gewähltes Service-Center berücksichtigt), und dass jeder 1-Klick-Drilldown exakt die gezählte Menge anzeigt.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen Berechtigungs-Slugs eingeführt. Die bestehende Berechtigungs- und Service-Center-Isolation wird konsequent auf Statistiken, Filter und persönliche UI-Präferenzen angewendet.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Globale Sicht auf alle Tickets & Service-Center; alle Spaltenkopf-Filter (inkl. Bearbeiter) & persönliche Spaltenkonfiguration | – |
| **Teamlead** | Sicht auf zugewiesene Service-Center (oder global mit `service_center.view_all`); Spaltenkopf-Filter inkl. Bearbeiter; persönliche Spaltenkonfiguration | – |
| **Agent** | Sicht auf zugewiesene Service-Center (oder global mit `service_center.view_all`); Spaltenkopf-Filter inkl. Bearbeiter; persönliche Spaltenkonfiguration | – |
| **Approver** | Wie zugewiesene Rollenrechte (`ticket.view.own` / `ticket.view.all`); persönliche Spaltenkonfiguration | – |
| **Requester** | Nur eigene Tickets (`ticket.view.own`); passende Spaltenkopf-Filter (ohne Bearbeiter-Liste); persönliche Spaltenkonfiguration | – |
| **Revisor** | Lesezugriff auf alle Tickets & Service-Center; persönliche UI-Spaltenpräferenzen ausdrücklich zulässig (`RevisorReadOnlyMiddleware`) | – |

---

## 3. Datenbank-Design & Migrationen

Synchron für MySQL/MariaDB (`database/migrations/073_add_user_ui_preferences.sql` & `database/migrations/mysql/073_add_user_ui_preferences.sql`), PostgreSQL (`database/migrations/pgsql/073_add_user_ui_preferences.sql`) und MS SQL Server (`database/migrations/sqlsrv/073_add_user_ui_preferences.sql`):

```sql
-- Wiederverwendbare JSON-Spalte für persönliche UI-Präferenzen (z. B. Tabellen-Spalten & Reihenfolge)
ALTER TABLE `users`
    ADD COLUMN `ui_preferences` TEXT NULL DEFAULT NULL
    COMMENT 'JSON-kodierte persönliche UI-Präferenzen (z. B. tables.tickets: order, visible)'
    AFTER `locale`;
```

*(PostgreSQL: `TEXT NULL DEFAULT NULL`; MS SQL Server: `NVARCHAR(MAX) NULL DEFAULT NULL`; kein neuer Tabelleneintrag in `DatabaseMigrationService::TRANSFER_ORDER` erforderlich, da bestehende Tabelle `users` erweitert wird.)*

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, keine losen Arrays, reine Models ohne SQL):

* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `TicketFilterDto`: Erweitert um `public ?string $statusGroup = null` (`open` = alle nicht gelösten/geschlossenen, `pending` = `pending_customer`/`pending_vendor`) sowie `public bool $onlyUnassigned = false` (für Bearbeiter-Filter „Nicht zugewiesen“).
  * `TablePreferencesDto`: Typisiertes `readonly class` DTO für benutzerdefinierte Tabellenspalten (`tableKey`, `order`, `visible`).
* **Repositories (`App\Repositories\*`):**
  * `UserRepository`: Neue Methoden `findUiPreferencesById(int $userId): array` und `updateUiPreferences(int $userId, array $preferences, ?DateTimeImmutable $nowUtc = null): void`.
  * `TicketRepository`:
    * `findByFilter(TicketFilterDto $filter)` unterstützt `statusGroup`, `onlyUnassigned` und härtet die Kombination `serviceCenterId` + `allowedServiceCenterIds` (Schnittmenge statt Bypass).
    * `getSummaryStats(?int $requesterId = null, ?array $allowedServiceCenterIds = null, ?int $serviceCenterId = null)` zählt strikt im erlaubten Sichtbarkeitsbereich.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5, 6 & 7**:

* **Betroffene / Neue Services (`App\Services\*`):**
  * `UserUiPreferenceService`: Verwaltet Validierung, Normalisierung (Whitelist erlaubter Spalten, Schutz der Pflichtspalten `number` & `subject`, Fallback auf Standardkonfiguration je Kontext) und Persistierung persönlicher Tabellen-Präferenzen (`getTablePreferences`, `saveTablePreferences`, `resetTablePreferences`, `getTicketColumnDefinitions`).
  * `TicketService`:
    * Extrahiert gemeinsame Sichtbarkeits-Auflösung (`resolveAllowedServiceCenterIds(int $viewerUserId, bool $canViewAll): ?array`).
    * `getSummaryStatsForUser(int $userId, bool $canViewAll, ?int $serviceCenterId = null)` nutzt exakt dieselbe Service-Center-Isolation wie `listTicketsForUser()` (inkl. Schnittmenge bei gesetztem `serviceCenterId`).
* **Atomare Transaktionen & Audit-Log:**
  * Reine persönliche UI-Ansichtspräferenzen (analog zu `users.locale` und Theme) verändern keine fachlichen ITSM-Objekte; Schreibvorgänge werden durch `UserUiPreferenceService` validiert, auf den angemeldeten Benutzer (`$userId`) beschränkt und atomar gespeichert.

---

## 6. Controller, Views & API-Endpunkte

Gemäß **Architekturregel 4 & 8** und **GUI-Richtlinien (`docs/gui_guidelines.md`)**:

* **Web-Controller (`App\Controllers\*`) & Views (`views/*`):**
  * `GET /tickets` (`TicketController::index`):
    * Entfernt Zähler-Badges aus `.page-toolbar-left` und `.card-header`.
    * Platziert das vereinheitlichte Suchfeld (normale Suche + Schnellsuche, `/` Shortcut, `<datalist>` Suchhistorie, Clear-`×`, Session-Persistenz) in `.page-toolbar-left`.
    * Entfernt die separate `.filter-card`.
    * Rendert die `.stat-bar` mit sichtbarkeits- & service-center-gefilterten Zahlen und 1:1-Drilldowns (`status=open`, `status=pending`).
    * Rendert den Tabellen-`.card-header` mit Ansichts-Tabs links, **„Spalten“**-Konfigurator rechts sowie einer bedingten aktiven Filter-Chip-Leiste (mit einzeln abwählbaren Chips + „Alle zurücksetzen“).
    * Rendert Spalten serverseitig flackerfrei in persönlicher Sichtbarkeit & Reihenfolge (`number`, `service_center`, `type`, `subject`, `priority`, `status`, `due_date`, `requester`, `assignee`, `created_at`, `updated_at`, `actions`) inkl. 1-Klick-Filter-Popovers im `<th>` für Service-Center, Typ, Priorität, Status und Bearbeiter.
* **API-Controller (`App\Controllers\Api\UserUiPreferenceApiController`) & ES6-Modul (`public/assets/js/modules/tickets.js`):**
  * `POST /api/ui-preferences/tables/{tableKey}`: Speichert validierte Spaltenreihenfolge & -sichtbarkeit für den angemeldeten Benutzer (JSON-Envelope, CSRF-geschützt, in `RevisorReadOnlyMiddleware` freigegeben).
  * `POST /api/ui-preferences/tables/{tableKey}/reset`: Stellt Standard-Spalten wieder her.
  * Clientseitiges Live-Umschalten & Umsortieren (Checkboxen, Drag & Drop + Hoch/Runter-Buttons) mit sofortigem DOM-Update, Aktualisierung des Leerzustands-`colspan` und asynchroner Persistenz.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Keine `user_id = 1`- oder `ADMIN`-Fallbacks; neue API-Endpunkte prüfen `AuthMiddleware` und `$userId > 0` (HTTP 401 bei fehlender Session) und beschränken Änderungen strikt auf das eigene Konto; Bearbeiter-Filter-Liste wird nur bei `ticket.view.all` geladen.
- [x] **Vertrauliche Service-Center & 4AP:** Sowohl `TicketService::getSummaryStatsForUser()` als auch `TicketRepository::findByFilter()` erzwingen strikt die Schnittmenge von `serviceCenterId` und `allowedServiceCenterIds`, sodass Kennzahlen und Listen niemals Daten vertraulicher Service-Center preisgeben.
- [x] **SSRF, Secrets & Anti-Credential-Rebinding:** Nicht betroffen (keine externen Requests oder Secrets).
- [x] **Uploads, Downloads & XSS:** Strikte Trennung ohne `<script>`/`<style>`/`on*=` in Views; alle Ausgaben via `e(...)` bzw. `_e(...)`, JS-Escaping maskiert auch `'`; Spalten-Keys werden gegen eine feste Server-Whitelist validiert.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen PHP-Klassen.
- [x] Synchronisierte Migration `073` für MySQL, PostgreSQL und MS SQL Server.
- [x] Unit-Tests für `TicketService::getSummaryStatsForUser()`, `TicketRepository::findByFilter()` (`statusGroup`, `onlyUnassigned`, `center_id` ∩ `allowedServiceCenterIds`) und `UserUiPreferenceService` (Whitelist, Pflichtspalten-Schutz, Reihenfolge, Reset).
- [x] Vollständige DE/EN-i18n-Parität (`lang/de/` & `lang/en/`).
- [x] `php bin/verify_docs.php` (`Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`).
