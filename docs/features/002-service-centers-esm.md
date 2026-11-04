# [F-002] Multi-Service-Center (IT, Orga, HR etc.), Agent-Zuordnung & Ticket-Verschiebung

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Incident Management & Service Request Fulfillment (Enterprise Service Management / ESM)
* **Verwandte Features:** [`F-001 (Ticket- & Katalog-Vorlagen über WebGUI)`](001-ticket-templates-webgui.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
In vielen Organisationen bearbeiten neben der klassischen **IT** weitere zentrale Bereiche wie **Organisation (Orga)**, **Personalwesen (HR)** oder **Facility Management** strukturierte Service-Anfragen und Störungsmeldungen (Enterprise Service Management).
ServiceAnker soll deshalb mehrere **Service-Center** unterstützen:
1. **n:m-Zuweisung von Bearbeitern:** Ein Agent oder Teamlead kann einem oder mehreren Service-Centern angehören (z. B. ein Mitarbeiter betreut sowohl *IT* als auch *Orga*).
2. **Zielgerichtetes Eingangs-Routing:** Jedes Ticket (Incident oder Service Request) wird bei der Erstellung einem zuständigen Service-Center zugewiesen – entweder automatisch über die gewählte Vorlage (`F-001`), über die Regel-Engine (`routing_rules`) oder durch Auswahl des Melders.
3. **Verschieben zwischen Service-Centern (Transfer / Weiterleitung):** Stellt sich während der Bearbeitung heraus, dass ein anderes Service-Center zuständig ist (oder ein nachgelagerter Schritt dort erfolgen muss), kann das Ticket mit einer Übergabenotiz an ein anderes Service-Center verschoben werden.

```mermaid
flowchart LR
    R["Requester erstellt Ticket<br/>(Incident / Service Request)"] --> V{"Vorlage / Routing-Regel"}
    V -->|Standard-Zuweisung| SC_IT["Service-Center: IT"]
    V -->|Standard-Zuweisung| SC_HR["Service-Center: HR"]
    V -->|Standard-Zuweisung| SC_ORGA["Service-Center: Orga"]
    SC_IT <-->|"Ticket verschieben (Transfer)<br/>inkl. Audit-Log & Übergabenotiz"| SC_ORGA
    SC_IT <-->|"Ticket verschieben (Transfer)<br/>inkl. Audit-Log & Übergabenotiz"| SC_HR
```

### User Stories
* **Als Admin** möchte ich beliebige Service-Center (z. B. `IT`, `Orga`, `HR`, `Facility`) über die WebGUI anlegen, konfigurieren und diesen jeweils Agents sowie Teamleads (1:n / n:m) zuweisen können.
* **Als Requester** möchte ich, dass mein Ticket anhand der gewählten Vorlage oder Kategorie automatisch beim richtigen Service-Center (z. B. *HR* bei einem Zeugnisantrag, *IT* bei einer VPN-Störung) landet.
* **Als Agent** möchte ich in meinem Arbeitsvorrat (Queue) standardmäßig nur die Tickets derjenigen Service-Center sehen, denen ich zugewiesen bin (Schutz vertraulicher Bereiche wie *HR*).
* **Als Agent oder Teamlead** möchte ich ein falsch adressiertes oder bereichsübergreifendes Ticket mit einer verpflichtenden Übergabenotiz an ein anderes Service-Center **verschieben** können, wobei der bisherige Einzel-Bearbeiter (`assigned_agent_id`) automatisch freigegeben (oder ein neuer Ziel-Agent gewählt) wird.
* **Als Revisor** möchte ich jeden Wechsel des Service-Centers mit altem und neuem Service-Center, ausführendem Benutzer und Zeitstempel im Audit-Trail einsehen können.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Anlegen/Bearbeiten von Service-Centern sowie Zuweisung von Agents/Teamleads zu Service-Centern. | `service_center.manage` |
| **Teamlead** | Einsicht & Steuerung aller Tickets der ihm zugewiesenen Service-Center; Verschieben von Tickets. | `ticket.transfer_center` |
| **Agent** | Bearbeitung von Tickets seiner zugewiesenen Service-Center; Verschieben von Tickets an andere Service-Center. | `ticket.transfer_center` |
| **Approver** | Freigabe von Tickets, für die er als Approver eingetragen ist (unabhängig vom Service-Center). | – |
| **Requester** | Sieht weiterhin ausschließlich seine eigenen gemeldeten Tickets (inkl. aktuellem Service-Center). | – |
| **Revisor** | Systemweiter Lesezugriff über alle Service-Center hinweg zur Revisionsprüfung. | `service_center.view_all` |

---

## 3. Datenbank-Design & Migrationen

```sql
-- Geplante Migration: database/migrations/007_create_service_centers.sql

-- 1. Tabelle: service_centers (Organisationseinheiten: IT, Orga, HR, etc.)
CREATE TABLE IF NOT EXISTS `service_centers` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `slug` VARCHAR(50) NOT NULL UNIQUE COMMENT 'Technischer Schlüssel, z.B. it, orga, hr, facility',
    `code_prefix` VARCHAR(10) NOT NULL DEFAULT 'IT' COMMENT 'Optionales Kürzel für Anzeigen/Filter',
    `name` VARCHAR(100) NOT NULL COMMENT 'Anzeigename, z.B. IT-Service, Organisation, Personal (HR)',
    `description` VARCHAR(255) NULL,
    `contact_email` VARCHAR(191) NULL COMMENT 'Gruppen-E-Mail für Eingangs-Ingest & Benachrichtigungen',
    `default_sla_profile_id` INT UNSIGNED NULL COMMENT 'Optionales abweichendes Standard-SLA-Profil des Centers',
    `is_confidential` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Strenge Sichtbarkeitssperre für fremde Agents (z.B. HR)',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_sc_active` (`is_active`),
    CONSTRAINT `fk_sc_sla` FOREIGN KEY (`default_sla_profile_id`) REFERENCES `sla_profiles` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Kreuztabelle: service_center_users (n:m Zuweisung von Agents/Teamleads zu Service-Centern)
CREATE TABLE IF NOT EXISTS `service_center_users` (
    `service_center_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `is_primary` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Primäres Heimat-Service-Center des Agents',
    `assigned_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`service_center_id`, `user_id`),
    INDEX `idx_scu_user` (`user_id`),
    CONSTRAINT `fk_scu_center` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_scu_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Erweiterung: service_catalog_items (Vorgegebenes Ziel-Service-Center pro Vorlage)
ALTER TABLE `service_catalog_items`
    ADD COLUMN `default_service_center_id` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `id`,
    ADD INDEX `idx_catalog_sc` (`default_service_center_id`),
    ADD CONSTRAINT `fk_catalog_sc` FOREIGN KEY (`default_service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;

-- 4. Erweiterung: routing_rules (Routing an ein Ziel-Service-Center)
ALTER TABLE `routing_rules`
    ADD COLUMN `target_service_center_id` INT UNSIGNED NULL AFTER `match_catalog_slug`,
    ADD CONSTRAINT `fk_routing_sc` FOREIGN KEY (`target_service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

-- 5. Erweiterung: tickets (Zugeordnetes Service-Center pro Ticket)
ALTER TABLE `tickets`
    ADD COLUMN `service_center_id` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `catalog_item_id`,
    ADD INDEX `idx_tickets_sc_status` (`service_center_id`, `status`),
    ADD CONSTRAINT `fk_tickets_sc` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;
```

*(Beim Seeding werden initial die Service-Center `IT` [ID 1], `Orga` [ID 2] und `HR` [ID 3] angelegt, sodass bestehende Datensätze nahtlos auf `IT` [ID 1] zeigen).*

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

* **Models (`App\Models\*`):**
  * `ServiceCenter` (`id`, `slug`, `codePrefix`, `name`, `description`, `contactEmail`, `defaultSlaProfileId`, `isConfidential`, `isActive`, `createdAt`, `updatedAt`).
  * Erweiterung von `Ticket` um `readonly int $serviceCenterId`.
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `SaveServiceCenterDto` (für das Anlegen/Bearbeiten eines Service-Centers inkl. zugewiesener Agent-IDs).
  * `TransferTicketServiceCenterDto`:
    * `int $ticketId`
    * `int $targetServiceCenterId`
    * `?int $targetAgentId` *(optional, falls direkt ein Agent des Ziel-Centers zugewiesen wird; sonst `null`)*
    * `string $transferReason` *(Pflichtfeld: interne Übergabenotiz für das aufnehmende Service-Center)*
    * `int $actorUserId`
    * `int $expectedVersion` *(für Optimistic Locking gemäß Architekturregel 4)*
* **Repositories (`App\Repositories\*`):**
  * `ServiceCenterRepository` (`findById()`, `findAllActive()`, `findCentersForUser(int $userId)`, `syncAgentsForCenter(int $centerId, array $userIds)`).
  * Erweiterung von `TicketRepository`: Filterung von Ticket-Listen nach `service_center_id IN (...)` anhand der dem Agent zugewiesenen Service-Center.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Eingangs-Routing beim Erstellen (`TicketService::createTicket`):**
  1. Wird ein Ticket über eine Vorlage (`catalog_item_id`) erstellt, übernimmt es automatisch deren `default_service_center_id`.
  2. Greift zusätzlich eine spezifische `RoutingRule` mit `target_service_center_id`, überschreibt diese das Ziel-Center.
  3. Bei freien Incidents ohne Vorlage wählt der Ersteller das Service-Center (Standard: `IT`).
* **Verschieben eines Tickets (`TicketTransferService::transferToServiceCenter`):**
  1. **Berechtigungs- & Vorbedingungsprüfung:**
     * Hat der aktuelle Benutzer Zugriff auf das Quell-Service-Center und die Berechtigung `ticket.transfer_center`?
     * Ist das Ziel-Service-Center aktiv (`is_active = 1`) und verschieden vom aktuellen Service-Center?
     * Ist das Ticket noch geöffnet (kein Transfer im Status `closed`)?
     * Falls `targetAgentId` übergeben wurde: Gehört dieser Ziel-Agent tatsächlich dem Ziel-Service-Center an?
  2. **Atomare Datenbank-Transaktion (`beginTransaction` $\rightarrow$ `commit`):**
     * Aktualisierung von `tickets.service_center_id = $targetServiceCenterId`.
     * Falls der bisherige `assigned_agent_id` **nicht** Mitglied des neuen Ziel-Service-Centers ist und kein neuer `targetAgentId` gewählt wurde: Setzen von `assigned_agent_id = NULL` und (falls Status `in_progress`/`assigned` war) Rückstufung auf `new` (oder Beibehaltung gemäß Team-Queue), damit das Ticket im Ziel-Service-Center sofort als unzugewiesen sichtbar wird.
     * Inkrementieren von `tickets.version` (Optimistic Locking; bei Versionskonflikt `409 Conflict`).
     * Anlegen eines internen Übergabe-Kommentars (`ticket_comments` mit `is_internal = 1`): *„Ticket verschoben von [Quell-Center] nach [Ziel-Center]: {transferReason}“*.
     * **Audit-Trail-Zwang (`AuditLogRepository::insert`):**
       * `entity_type = 'ticket'`
       * `action = 'service_center_transferred'`
       * `old_values = {'service_center_id': 1, 'service_center_name': 'IT', 'assigned_agent_id': 4}`
       * `new_values = {'service_center_id': 2, 'service_center_name': 'Orga', 'assigned_agent_id': null, 'reason': '...'}`
  3. **Domain-Event (`EventDispatcher`):**
     * Feuert `TicketTransferredEvent` $\rightarrow$ Listener reiht eine Benachrichtigungs-E-Mail an das Postfach des Ziel-Service-Centers (`contact_email` bzw. zugewiesene Agents) in die asynchrone `mail_queue` ein.

---

## 6. Controller, Views & API-Endpunkte

* **Admin-Oberfläche (`App\Controllers\Admin\ServiceCenterController`):**
  * `GET /admin/service-centers` – Liste aller Service-Center (IT, Orga, HR etc.) inkl. Status (Aktiv / Außer Betrieb), Anzahl zugewiesener Bearbeiter/Gruppen und offener Tickets.
  * `POST /admin/service-centers` – Neues Service-Center anlegen.
  * `POST /admin/service-centers/{id}` – Service-Center Stammdaten aktualisieren.
  * `POST /admin/service-centers/{id}/agents` – Zuweisung von Einzel-Bearbeitern, benutzerdefinierten Gruppen und LDAP-Gruppen an das Service-Center (mittels ergonomischer, durchsuchbarer Multi-Select-Auswahllisten).
  * `POST /admin/service-centers/{id}/decommission` – Außerbetriebnahme eines Service-Centers mit Zwang zur Übernahme offener Tickets auf ein aktives Ziel-Center.
  * `POST /admin/service-centers/{id}/reactivate` – Wiederinbetriebnahme eines außer Betrieb genommenen Service-Centers.
  * `POST /admin/service-centers/groups` – Benutzerdefinierte Gruppen verwalten (anlegen, bearbeiten, löschen, Mitglieder zuweisen).
* **Ticket-Detailansicht & Queue (`views/tickets/*`):**
  * Filter-Tabs oder Dropdown in der Ticket-Übersicht für Agents, die mehreren Service-Centern angehören (*„Alle meine Center“*, *„IT“*, *„Orga“*, *„HR“*).
  * In der Ticket-Detailansicht: Dialog / Inline-Aktion **„An anderes Service-Center übergeben“** (Auswahl Ziel-Center, optionaler Ziel-Agent, Pflichtfeld Übergabenotiz).
* **API-Endpunkt (`App\Controllers\Api\TicketApiController`):**
  * `POST /api/tickets/{id}/transfer-center` – Asynchroner Transfer inkl. Optimistic-Locking-Prüfung (`409 Conflict` bei paralleler Bearbeitung).

---

## 7. Abnahmekriterien & Testfälle

- [x] Ein Agent kann gleichzeitig Mitglied in mehreren Service-Centern sein (z. B. `IT` und `Orga`).
- [x] Ein Agent, der **nur** dem Service-Center `IT` zugewiesen ist, sieht in seiner Queue keine vertraulichen Tickets des Service-Centers `HR` (`is_confidential = 1`).
- [x] Als Bearbeiter eines Service-Centers können neben Einzelbenutzern auch **benutzerdefinierte Gruppen** (Custom Groups) und **LDAP-Gruppen** zugewiesen werden.
- [x] Benutzer, die einer zugewiesenen Gruppe angehören, erhalten automatisch Bearbeiterrechte für das entsprechende Service-Center.
- [x] Ein Service-Center kann **außer Betrieb genommen** werden; existieren noch offene Tickets, müssen diese verpflichtend auf ein aktives Ziel-Service-Center übertragen werden.
- [x] Das letzte verbleibende aktive Service-Center kann nicht außer Betrieb genommen werden.
- [x] Außer Betrieb genommene Service-Center können über die WebGUI wieder reaktiviert werden.
- [x] Alle Statusänderungen (Außerbetriebnahme, Reaktivierung, Zuweisung von Gruppen/Bearbeitern) werden lückenlos im revisionssicheren Audit-Trail protokolliert.
- [x] Beim Verschieben eines Tickets in ein anderes Service-Center wird ein bisher zugewiesener Agent (sofern er nicht im Ziel-Center Mitglied ist) automatisch entkoppelt, eine interne Übergabenotiz erzeugt und ein Eintrag im `AuditLogRepository` geschrieben.
- [x] Schlägt das Schreiben des Audit-Logs fehl, wird die gesamte Ticket-Verschiebung per `rollBack()` zurückgerollt.
