# [F-114] Mehrere Melder (Mitmelder / Co-Requester) & „Im Auftrag melden“ bei Incidents und Service Requests

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Incident Management, Service Request Management, Service Desk, Information Security Management
* **Verwandte Features:** F-002 (Multi-Service-Center ESM), F-008 (CSAT-Feedback), F-013/F-022 (Ticket-E-Mail-Kommunikation & CC), F-036 (Konfigurierbare Ticket-State-Machine), F-038 (Benachrichtigungs-Präferenzen), F-039 (Erweiterte Genehmiger & Stellvertreter), F-068 (Editierbare System-E-Mail-Vorlagen), F-074 (i18n), F-076 (Ticket-Übersicht Ergonomie), F-077 (Ticket-Kollaboration & Ad-hoc-Genehmigungen), F-078 (Ticket-Detailansicht Ergonomie), F-112 (Automatisches Schließen gelöster Tickets)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Bisher besaß jedes Ticket (`tickets.requester_id`) genau **einen** Melder. Das vorhandene Feature **Ticket-Kollaboration (`F-077`)** richtet sich gezielt an *interne* Zuarbeiter (inkl. Sicht auf interne Bearbeiter-Notizen und Anti-Leak-Sperre für Melder), während **Master/Child-Tickets** für getrennte Einzeltickets bei Massenstörungen gedacht sind. Auf der **Melderseite** fehlte bislang eine sichere Möglichkeit für:

1. **Vertretung & Mitbetreuung:** Kollegen, Assistenzen oder Vorgesetzte müssen am Ticket im Loop bleiben und bei Rückfragen mitantworten können, ohne jemals interne Bearbeiter-Notizen einzusehen.
2. **Mehrere Betroffene an einem Ticket:** Team-Störungen oder gemeinsame Serviceanfragen lassen sich mit mehreren beteiligten Meldern an einem Ticket bündeln.
3. **„Im Auftrag melden“ für Endanwender:** Bisher durften nur Bearbeiter (Staff) Tickets im Auftrag einer anderen Person anlegen. Assistenzen oder Kollegen benötigen diese Funktion ebenfalls – wobei der ursprüngliche Ersteller automatisch als Mitmelder beteiligt bleibt und der eigentliche Hauptmelder transparent informiert wird.

### User Stories
* **Als Melder (Hauptmelder)** möchte ich beim Erstellen eines Incidents oder Service Requests sowie nachträglich am offenen Ticket weitere aktive Benutzer als **Mitmelder** hinzufügen und entfernen können, damit Kollegen oder Vertreter den Fortschritt verfolgen und auf Rückfragen antworten können.
* **Als Endanwender (z. B. Assistenz)** möchte ich Incidents und Service Requests **im Auftrag** einer anderen Person anlegen können und dabei automatisch als Mitmelder am Ticket bleiben, während im Ticket und Audit-Trail transparent steht *„Erstellt von X im Auftrag von Y“*.
* **Als Mitmelder** möchte ich das Ticket in meiner Übersicht *„Meine Tickets“* (mit Badge *„Mitmelder“* sowie über den Schnellfilter *„Mitgemeldet“*) finden, den öffentlichen Verlauf einsehen, öffentlich kommentieren, Anhänge hochladen, auf Rückfragen (`Warten auf Rückmeldung`) reagieren, die Lösung bestätigen oder das Ticket wiedereröffnen sowie mich selbst über *„Ticket verlassen“* austragen können.
* **Als Ticket-Bearbeiter (Agent / Teamlead / Admin)** möchte ich Mitmelder verwalten, den Hauptmelder nachträglich wechseln (optional direkt aus der Mitmelder-Liste unter Beibehaltung des bisherigen Hauptmelders als Mitmelder), ausgehende Ticket-E-Mails automatisch mit allen Mitmeldern im `CC` vorbefüllen und bei einem Transfer in ein vertrauliches Service-Center bewusst entscheiden können, ob bestehende Mitmelder entfernt oder behalten werden.
* **Als Administrator / Sicherheitsverantwortlicher** möchte ich Mitmelder- und „Im Auftrag“-Funktionen pro Service-Center (Standard: deaktiviert bei `is_confidential`-Centern für Endanwender) und pro Katalogvorlage steuern sowie strikt sicherstellen, dass weder Hauptmelder noch Ersteller noch Mitmelder sich per 4-Augen-Prinzip selbst genehmigen oder als interne Zuarbeiter (`F-077`) interne Notizen einsehen können.

---

## 2. Rollen & Berechtigungen (RBAC)

Es wird bewusst **keine** neue Sonderberechtigung eingeführt; die Bearbeiter-Verwaltung von Mitmeldern und Hauptmelder-Wechsel erfolgt über die bestehende operative Berechtigung `ticket.work` (zzgl. Service-Center-Zugehörigkeit).

| Rolle | Berechtigung / Sichtbarkeit | Betroffene Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf Mitmelder-Verwaltung, Hauptmelder-Wechsel, Center-/Vorlagen-Konfiguration und globale Sicht; unterliegt dennoch der strikten 4AP-Selbstgenehmigungssperre für alle Melder | `ticket.work`, `service_center.manage`, `template.manage` |
| **Teamlead** | Mitmelder hinzufügen/entfernen (in vertraulichen Centern mit Bestätigung), Hauptmelder wechseln, Transfer-Entscheidung für zugängliche Service-Center | `ticket.work`, `ticket.transfer_center` |
| **Agent** | Mitmelder hinzufügen/entfernen (in vertraulichen Centern mit Bestätigung), Hauptmelder wechseln, E-Mail-CC-Vorbefüllung, Transfer-Entscheidung für zugängliche Service-Center | `ticket.work`, `ticket.email.send`, `ticket.transfer_center` |
| **Approver** | Wie Requester bei eigenen/mitgemeldeten Tickets; strikte 4AP-Sperre verhindert Genehmigung an Tickets, bei denen der Benutzer Hauptmelder, Ersteller oder Mitmelder ist | `ticket.create`, `ticket.view.own` |
| **Requester** | Hauptmelder verwaltet Mitmelder (sofern im Service-Center und in der Vorlage erlaubt); jeder aktive Benutzer darf „Im Auftrag von“ melden (sofern erlaubt) und bleibt automatisch Mitmelder; Mitmelder besitzen alle öffentlichen Melder-Rechte inkl. Requester-Statusübergängen und Selbst-Austritt (*„Ticket verlassen“*) | `ticket.create`, `ticket.view.own` |
| **Revisor** | Lesezugriff auf Hauptmelder, Ersteller, Mitmelder und Audit-Trail; keinerlei Schreibaktionen (`RevisorReadOnlyMiddleware`) | `ticket.view.all` |

### Fachliche & Sicherheits-Invarianten
* **Strukturmodell:** Exakt **1 Hauptmelder** (`tickets.requester_id`) + **0..20 aktive Mitmelder** (`ticket_co_requesters`, ausschließlich aktive ServiceAnker-Benutzerkonten). Der Hauptmelder bleibt alleiniger Anker für IRM-Vorgesetzten-Auflösung, Abteilungs-Reporting und CSAT-Bewertungen (`F-008`).
* **Ersteller-Nachweis:** `tickets.created_by_user_id` dokumentiert dauerhaft den tatsächlichen Ersteller bei „Im Auftrag von“.
* **Strikte 4AP- & Anti-Leak-Sperre (beidseitig):**
  * Hauptmelder, Ersteller (`created_by_user_id`) und alle aktiven Mitmelder sind am selben Ticket als **Genehmiger** (direkt, Stellvertreter, Gruppe, LDAP-Gruppe, IRM-Stelle) **und** als **interne Zuarbeiter (`F-077`)** gesperrt.
  * Bereits aktive interne Zuarbeiter (`F-077`) sowie aktive oder bereits entschiedene Genehmiger desselben Tickets dürfen nicht als Mitmelder oder neuer Hauptmelder hinzugefügt werden.
* **Vertrauliche Service-Center (`is_confidential`):**
  * Standardmäßig ist `allow_requester_co_requesters = 0` bei vertraulichen Service-Centern (konfigurierbar in der Service-Center-Verwaltung).
  * Berechtigter Staff kann Mitmelder bzw. einen neuen externen Hauptmelder in vertraulichen Centern nur nach expliziter Vertraulichkeits-Bestätigung (`confidential_acknowledged = 1`) eintragen.
  * Beim Service-Center-Transfer eines Tickets mit Mitmeldern in ein vertrauliches bzw. restriktives Ziel-Center erzwingt der Service eine bewusste Entscheidung: bestehende Mitmelder entfernen (Standard) oder bewusst behalten (Audit-Trail).
* **Geschlossene Tickets (`CLOSED`):** Keine Änderungen an Mitmeldern oder Hauptmelder mehr zulässig.

---

## 3. Datenbank-Design & Migrationen

Synchronisierte, idempotente Migration `096_add_ticket_co_requesters.sql` für alle vier Dialekt-Pfade:
* `database/migrations/096_add_ticket_co_requesters.sql`
* `database/migrations/mysql/096_add_ticket_co_requesters.sql`
* `database/migrations/pgsql/096_add_ticket_co_requesters.sql`
* `database/migrations/sqlsrv/096_add_ticket_co_requesters.sql` (strikt ohne Multiple-Cascade-Paths / Msg 1785: `ticket_id` mit `ON DELETE CASCADE`, Benutzer-FKs mit `ON DELETE NO ACTION`).

Aufnahme der neuen Tabelle `ticket_co_requesters` in `DatabaseMigrationService::TRANSFER_ORDER` unmittelbar nach `tickets`.

```sql
-- 1. Ersteller-Nachweis auf tickets
ALTER TABLE `tickets`
    ADD COLUMN `created_by_user_id` INT UNSIGNED NULL DEFAULT NULL AFTER `requester_id`,
    ADD INDEX `idx_tickets_created_by` (`created_by_user_id`),
    ADD CONSTRAINT `fk_tickets_created_by` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

-- 2. Neue Tabelle: ticket_co_requesters (0..20 aktive Mitmelder pro Ticket)
CREATE TABLE IF NOT EXISTS `ticket_co_requesters` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `added_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `confidential_acknowledged` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_ticket_co_requester` (`ticket_id`, `user_id`),
    INDEX `idx_tcr_user` (`user_id`),
    INDEX `idx_tcr_ticket` (`ticket_id`),
    CONSTRAINT `fk_tcr_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tcr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tcr_added_by` FOREIGN KEY (`added_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Service-Center- & Vorlagen-Steuerung
ALTER TABLE `service_centers`
    ADD COLUMN `allow_requester_co_requesters` TINYINT(1) NOT NULL DEFAULT 1 AFTER `is_confidential`;
-- Für bestehende vertrauliche Center initial auf 0 setzen:
UPDATE `service_centers` SET `allow_requester_co_requesters` = 0 WHERE `is_confidential` = 1;

ALTER TABLE `service_catalog_items`
    ADD COLUMN `allow_co_requesters` TINYINT(1) NOT NULL DEFAULT 1 AFTER `is_sla_enabled`,
    ADD COLUMN `allow_on_behalf_of` TINYINT(1) NOT NULL DEFAULT 1 AFTER `allow_co_requesters`;
```

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3**:

* **Backed Enums (`App\Enums\*`):**
  * `NotificationEvent` (erweitert): `TICKET_CO_REQUESTER_ADDED = 'ticket.co_requester_added'` (sowie aktive Anbindung von `TICKET_COMMENTED = 'ticket.commented'`).
  * `SystemEmailTemplate` (erweitert): `TICKET_CO_REQUESTER_ADDED = 'ticket.co_requester_added'` und `TICKET_COMMENTED = 'ticket.commented'` (editierbar per `F-068` in DE & EN, Service-Center-Override-fähig).
* **Models (`App\Models\*`):**
  * `TicketCoRequester` (neu, `readonly class`): `id`, `ticketId`, `userId`, `userName`, `userEmail`, `userDepartment`, `addedByUserId`, `addedByName`, `confidentialAcknowledged`, `createdAt`.
  * `Ticket` (erweitert): `createdByUserId`, `createdByName`, `coRequesterCount`.
  * `ServiceCenter` (erweitert): `allowRequesterCoRequesters`.
  * `ServiceCatalogItem` (erweitert): `allowCoRequesters`, `allowOnBehalfOf`.
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `AddTicketCoRequesterDto`, `RemoveTicketCoRequesterDto`, `ChangePrimaryRequesterDto` (neu).
  * `CreateIncidentDto`, `CreateServiceRequestDto` (erweitert um `createdByUserId`, `coRequesterUserIds`).
  * `TransferTicketServiceCenterDto` (erweitert um `removeCoRequesters`, `keepCoRequestersAcknowledged`).
  * `SaveServiceCenterDto`, `CreateTemplateDto` / `UpdateTemplateDto` (erweitert um `allowRequesterCoRequesters` bzw. `allowCoRequesters`, `allowOnBehalfOf`).
  * `TicketFilterDto` (unterstützt `involvementFilter = 'co_requested'`).
* **Repositories (`App\Repositories\*`):**
  * `TicketCoRequesterRepository` (neu): CRUD, Existenz-, Anzahl- und E-Mail-Prüfungen (`isCoRequester`, `isEmailCoRequesterOnTicket`, `findTicketIdsForCoRequesterUser`, `findByTicketId`, `deleteAllByTicketId`), Multi-DBMS-kompatibel.
  * `TicketRepository` (erweitert): Persistenz/Hydrierung von `created_by_user_id`/`created_by_name`/`co_requester_count`, Primärmelder-Update (`updateRequesterId`), Mitmelder-Einbindung in Suche (`ESCAPE '!'`) und Filter.
  * `ServiceCenterRepository`, `CatalogRepository` / `TemplateManagementService` (erweitert um die neuen Konfigurations-Flags).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Neue & Betroffene Services (`App\Services\*`):**
  * `TicketCoRequesterService` (neu): Zentrale Verwaltung aller Mitmelder-Regeln (Limit 20, Vertraulichkeit, Anti-Leak gegen `TicketCollaborationRepository`, 4AP-Prüfung gegen `CmdbRepository`, Hinzufügen, Entfernen/Selbst-Austritt, Hauptmelder-Wechsel, Empfänger-Auflösung).
  * `TicketService` (erweitert): Durchgängige Melder-Gleichstellung für Mitmelder (Portal-Zugriff, öffentliches Kommentieren inkl. `TicketCommentedEvent`, Anhänge, `PENDING_CUSTOMER`-Aufwecken & `RESOLVED`-Auto-Reopen, Requester-Statusübergänge, Listen/Schnellfilter `co_requested`, „Im Auftrag“-Erstellung inkl. automatischem Mitmelder für Endanwender).
  * `TicketCollaborationService` (gehärtet): Blockiert Hauptmelder, `createdByUserId` und alle aktiven Mitmelder gegen interne Zuarbeiten (Anti-Leak).
  * `ApprovalWorkflowService` (gehärtet): Blockiert Hauptmelder, `createdByUserId` und alle aktiven Mitmelder per 4AP gegen alle Genehmigungsformen (direkt, Stellvertreter, Gruppe, LDAP, IRM-Stelle).
  * `TicketTransferService` (erweitert): Erzwingt bei Transfer mit bestehenden Mitmeldern in ein vertrauliches/restriktives Ziel-Center eine bewusste Entfernen-oder-Behalten-Entscheidung inkl. Audit-Log.
  * `TicketAutoCloseService` (erweitert): Sendet Vorwarnungen und Abschluss-Mails an alle aktiven Melder (Haupt- & Mitmelder) in deren jeweiliger Sprache & Präferenz.
  * `ImapIngestService` (erweitert): Erkennt eingehende E-Mail-Antworten aktiver Mitmelder als reguläre Melder-Antwort (`EmailRecipientType::REQUESTER`).
  * `CsatService` (unverändert auf Hauptmelder): Bewertungsanfragen gehen weiterhin ausschließlich an `tickets.requester_id`.
* **Atomare Transaktionen & Audit-Log (`AuditLogRepository`):**
  * `ticket_co_requester` / `ticket_co_requester_added`
  * `ticket_co_requester` / `ticket_co_requester_removed`
  * `ticket_co_requester` / `ticket_co_requester_self_left`
  * `ticket` / `primary_requester_changed`
  * `ticket` / `service_center_transferred` (erweitert um `co_requesters_removed` / `co_requesters_kept_acknowledged`)
* **Domain-Events (`EventDispatcher`) & Mail-Queue (`QueueNotificationMailListener`):**
  * `TicketCoRequesterAddedEvent` → `SystemEmailTemplate::TICKET_CO_REQUESTER_ADDED` (`NotificationEvent::TICKET_CO_REQUESTER_ADDED`).
  * `TicketCommentedEvent` → `SystemEmailTemplate::TICKET_COMMENTED` (`NotificationEvent::TICKET_COMMENTED`) an alle übrigen aktiven Melder außer Autor (nur öffentliche Portal-Kommentare).
  * Bestehende Events `TicketCreatedEvent`, `TicketStatusChangedEvent`, `TicketTransferredEvent` benachrichtigen alle aktiven Melder (Haupt- & Mitmelder) individuell in `LocaleContext::runWithLocale()` gemäß `NotificationPreferenceService`.

---

## 6. Controller, Views & API-Endpunkte

* **Web-Controller (`App\Controllers\TicketController`) & Routen (`app/Config/routes.php`):**
  * `POST /tickets/{id}/co-requesters` → `addCoRequester`
  * `POST /tickets/{id}/co-requesters/{targetUserId}/remove` → `removeCoRequester`
  * `POST /tickets/{id}/primary-requester` → `changePrimaryRequester` (`can:ticket.work`)
* **Admin-Controller:**
  * `ServiceCenterController`: Verarbeitung von `allow_requester_co_requesters`
  * `TemplateController`: Verarbeitung von `allow_co_requesters` und `allow_on_behalf_of`
* **Views & Vanilla ES6-JS (`docs/gui_guidelines.md`-konform, null Inline-Skripte/-Styles):**
  * `views/tickets/create_incident.php`, `views/tickets/create_request.php`: Auswahl *„Im Auftrag von“* (auch für Endanwender, sofern zulässig) und *„Weitere Melder (Mitmelder)“* mit dynamischer Center-/Vorlagen-Steuerung.
  * `views/tickets/show.php`: Header-Hinweis *„Erstellt von X im Auftrag von Y“*, Sidebar-Karte *„Melder & Mitmelder“*, Vertraulichkeits-Bestätigung für Staff, automatische `CC`-Vorbefüllung im E-Mail-Composer, Transfer-Warnung bei vertraulichem Ziel-Center.
  * `views/tickets/index.php` & `views/dashboard/index.php`: Badges *„Mitmelder“* / *„Im Auftrag“*, Schnellfilter *„Mitgemeldet“* (`involvement=co_requested`), Mitmelder-Indikator in der Bearbeiter-Liste.
  * `public/assets/js/modules/ticket_co_requesters.js`: Deklarative Chip-Auswahl, Center-Vertraulichkeits-Steuerung, E-Mail-CC-Vorbefüllung und Transfer-Warnung.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Keine `user_id = 1`- oder `ADMIN`-Fallbacks; neue Endpunkte durch `AuthMiddleware`, `module:ticketing` sowie serverseitige Service-Prüfungen (`ticket.work` / Hauptmelder / Selbst-Austritt) geschützt; `RevisorReadOnlyMiddleware` sperrt alle Schreibaktionen.
- [x] **Vertrauliche Service-Center & 4AP:** Vertrauliche Service-Center deaktivieren Endanwender-Mitmelder standardmäßig; Staff benötigt explizite `confidential_acknowledged`-Bestätigung; Transfers in vertrauliche Center erfordern bewusste Entscheidung; strikte beidseitige 4AP- & Anti-Leak-Sperre für Hauptmelder, Ersteller und alle aktiven Mitmelder.
- [x] **Multi-DBMS & Portables SQL:** Synchronisierte Migration `096` für MySQL, PostgreSQL und MS SQL Server ohne Multiple-Cascade-Paths; `LIKE`-Suchen über Mitmelder mit `ESCAPE '!'` und eindeutigen PDO-Parameternamen.
- [x] **XSS, CSRF & GUI-Richtlinien:** Konsequentes `e()`-Escaping, CSRF-Token auf allen `POST`-Formularen, null `<script>`/`<style>`/`on*=` in Views, 100 % DE/EN-i18n-Parität und informelle „Du“-Ansprache.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen und geänderten PHP-Klassen.
- [x] Keine Superglobals außerhalb der Controller-Schicht.
- [x] Jede schreibende Änderung (Hinzufügen, Entfernen, Selbst-Austritt, Hauptmelder-Wechsel, Transfer-Entscheidung) erzeugt atomar einen `audit_logs`-Eintrag.
- [x] Automatisierte Unit-/Integrationstests unter `tests/Unit/TicketCoRequestersTest.php` decken alle Geschäfts-, Sicherheits-, 4AP-, Anti-Leak-, Vertraulichkeits-, Transfer-, E-Mail-, Auto-Close- und CSAT-Regeln ab.
- [x] `php bin/verify_docs.php` (`Alle 15 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`) laufen fehlerfrei durch.
