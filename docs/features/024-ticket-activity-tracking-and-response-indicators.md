# [F-024] Ticket-Aktivitätstracking, Antwortindikatoren & Zuletzt-Aktualisiert-Ergonomie

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Incident Management, Service Request Management
* **Verwandte Features:** F-002, F-004, F-006, F-013, F-022, F-023

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Wenn Support-Bearbeiter mehrere Tickets im Status *„Warten auf Kunde“* (`pending_customer`) oder *„Warten auf Drittanbieter“* (`pending_vendor`) bzw. in Bearbeitung haben, war in der Gesamtübersicht nicht auf einen Blick erkennbar, bei welchen Vorgängen zwischenzeitlich neue Aktivitäten stattgefunden haben (z. B. eingehende Kundenantwort, E-Mail-Rückmeldung oder Kollegennote).

Zudem war die Ticketübersicht standardmäßig rein nach Erstellungsdatum (`created_at DESC`) sortiert, wodurch ältere Tickets trotz aktueller Kundenantworten nach hinten rutschten. Es fehlte eine prominente Spalte für die letzte Aktivität, eine Angabe des letzten Antwortenden sowie ein Ungelesen-Status (Read/Unread Indicator) für Bearbeiter.

### User Stories
* **Als Ticket-Bearbeiter** möchte ich in der Ticket-Übersicht auf einen Blick sehen, in welchen Tickets sich kürzlich etwas getan hat und von wem die letzte Nachricht stammt (Kunde vs. Bearbeiter), damit ich Tickets mit neu eingegangenen Kundenantworten sofort identifizieren und bearbeiten kann.
* **Als Ticket-Bearbeiter** möchte ich sehen, welche Tickets seit meinem letzten Besuch neu aktualisiert wurden (Ungelesen-Indikator), damit keine Rückmeldung übersehen wird.
* **Als Support-Teamlead** möchte ich Tickets nach *„Zuletzt aktualisiert“* sortieren und nach *„Aktion erforderlich / Ball bei mir“* filtern können, um Liegezeiten und SLA-Verzögerungen effektiv zu verhindern.

---

## 2. Rollen & Berechtigungen (RBAC)

Die Erweiterung steht allen Rollen mit Ticket-Sicht zur Verfügung (`ticket.view.all` für Staff/Agents/Admins/Revisoren sowie `ticket.view.own` für Melder im Self-Service).

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf Queue, alle Service-Center & Filter | – (nutzt bestehende Berechtigungen) |
| **Teamlead** | Queue-Übersicht, Aktivitäts- & Ungelesen-Filter über alle zugewiesenen Center | – |
| **Agent** | Queue-Übersicht, Aktivitäts- & Ungelesen-Filter, Lese-Tracking | – |
| **Requester** | Übersicht eigener Tickets mit Information über letzte Bearbeiter-Antwort | – |
| **Revisor** | Revisionssichere Sicht auf Aktivitätszeitpunkte und Update-Historie | – |

---

## 3. Datenbank-Design & Migrationen

Neue SQL-Migration: `database/migrations/036_ticket_activity_and_user_reads.sql` (sowie plattformspezifische Pendants unter `mysql/`, `pgsql/`, `sqlsrv/`).

1. **Erweiterung der Tabelle `tickets`**:
   * `last_activity_at TIMESTAMP NULL DEFAULT NULL` – Exakter Zeitpunkt der letzten Aktion (Kommentar, E-Mail, Statuswechsel).
   * `last_activity_author_name VARCHAR(150) NULL DEFAULT NULL` – Name des letzten Akteurs (Melder oder Bearbeiter).
   * `last_activity_is_requester TINYINT(1) NOT NULL DEFAULT 0` – Flag: Wurde die letzte Aktion durch den Melder bzw. extern per Mail ausgelöst?
   * Indizes auf `last_activity_at` und `last_activity_is_requester`.

2. **Neue Tabelle `ticket_user_reads` (Ungelesen-Tracking)**:
   * `ticket_id INT UNSIGNED NOT NULL` (FK -> `tickets.id` ON DELETE CASCADE)
   * `user_id INT UNSIGNED NOT NULL` (FK -> `users.id` ON DELETE CASCADE)
   * `last_read_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP`
   * `PRIMARY KEY (ticket_id, user_id)`
   * Index auf `user_id`.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **Models (`App\Models\Ticket`):**
  * Ergänzung der Attribute:
    * `public ?DateTimeImmutable $lastActivityAt = null`
    * `public ?string $lastActivityAuthorName = null`
    * `public bool $lastActivityIsRequester = false`
    * `public bool $hasUnreadUpdate = false`
* **Data Transfer Objects (`App\DTOs\TicketFilterDto`):**
  * `public ?string $sortBy = 'updated_at'` (Unterstützt `'updated_at'`, `'created_at'`, `'priority'`, `'status'`)
  * `public string $sortOrder = 'desc'`
  * `public ?string $activityFilter = null` (Unterstützt `'needs_attention'`, `'waiting_on_others'`, `'unread'`)
  * `public ?int $viewerUserId = null`

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **`App\Repositories\TicketRepository`:**
  * `recordTicketActivity(int $ticketId, DateTimeImmutable $nowUtc, ?string $authorName, bool $isRequester): void`: Aktualisiert `updated_at`, `last_activity_at`, `last_activity_author_name` und `last_activity_is_requester`.
  * `markTicketReadByUser(int $ticketId, int $userId, DateTimeImmutable $nowUtc): void`: Aktualisiert oder fügt `ticket_user_reads` ein.
  * `findByFilter(TicketFilterDto $filter)`:
    * LEFT JOIN auf `ticket_user_reads` für den aktuellen Betrachter (`viewerUserId`).
    * Projektion von `has_unread_update = (tur.last_read_at IS NULL OR t.updated_at > tur.last_read_at)`.
    * Filterung nach `activityFilter` (`needs_attention`, `waiting_on_others`, `unread`).
    * Dynamische Sortierung (`ORDER BY t.updated_at DESC` als neuer Standard).
* **`App\Services\TicketService`:**
  * Bei Ticketerstellung (`createIncident` / `createServiceRequest`): Initialisierung von `last_activity_at` mit `last_activity_author_name = null` und `last_activity_is_requester = false` (Erstanlage ohne Kommentarverlauf ist noch keine Kundenantwort; Anzeige in `/tickets` über *„Erstellt: …“* ohne Badge *„Kundenantwort“*).
  * Bei `addComment`: Aktualisierung von Ticket-Aktivität (`updated_at`, Name des Autors, Melder-Flag – interne Notizen markieren niemals eine Kundenantwort).
  * Bei Status-/Bearbeiter-Änderung: Aktualisierung von `updated_at` und Aktivitätsstatus (nur echte Melder-Statuswechsel ohne Staff-Center-Hoheit setzen das Melder-Flag).
  * Neue Methode `markTicketRead(int $ticketId, int $userId): void`.

---

## 6. Controller, Views & Ergonomie

* **`App\Controllers\TicketController`:**
  * `index()`: Bindet `viewerUserId`, `sort_by`, `sort_order` und `activity_filter` in das `TicketFilterDto` ein.
  * `show()`: Markiert das geöffnete Ticket für den aktuellen Benutzer atomar als gelesen.
* **Views (`views/tickets/index.php`):**
  * Spalte **„Letzte Aktivität / Aktualisiert“** mit relativer Zeitangabe (`vor 10 Min.`, Datum) und Akteur (*„vom Melder“* bzw. Name).
  * **Status- & Reaktions-Badges**:
    * 🟢 **„Kundenantwort“** (`badge-success`), wenn die letzte Aktion vom Melder/Kunden kam.
    * ⏳ **„Warten auf Antwort“** (`badge-warning`), wenn das Ticket wartet und der Ball beim Kunden liegt.
  * **Ungelesen-Indikator**: Prominenter Indikatorpunkt 🔵 und Hervorhebung ungelesener Tickets.
  * **Schnellfilter**: Klickbare Tabs / Filteroptionen für *„Alle Tickets“*, *„⚡ Aktion erforderlich“*, *„⏳ Warten auf Rückmeldung“* und *„📬 Ungelesen“*.

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen betroffenen Klassen.
- [x] Standardmäßige Sortierung der Queue nach `updated_at DESC`.
- [x] Bei neuen Kommentaren wird `tickets.updated_at` und `tickets.last_activity_at` zuverlässig aktualisiert.
- [x] Tickets mit Antworten von Meldern werden eindeutig als solche hervorgehoben.
- [x] Lesestatus wird pro Bearbeiter in `ticket_user_reads` gespeichert und bei Öffnen aktualisiert.
- [x] Unit- & Integrationstests (`tests/Unit/TicketActivityTrackingTest.php`) und Dokumentationsverifikation (`php bin/verify_docs.php`) fehlerfrei.
