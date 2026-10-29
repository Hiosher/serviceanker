# [F-033] Major Incident Management (MIM) – Krisen-Workflow, Incident-Swarming, Stakeholder-Broadcast & Live-War-Room

* **Status:** 📝 Konzeption / Geplant
* **ITIL v4 Practice:** Incident Management, Service Desk, Information Security Management, Relationship Management, Continual Improvement
* **Verwandte Features:** [`F-009 (Wartungsfenster & Status-Page)`](009-maintenance-and-status-page.md), [`F-011 (Webhooks & Event-Automation)`](011-webhook-event-automation.md), [`F-013 (Ticket-Mail-Kommunikation)`](013-ticket-email-communication-and-replies.md), [`F-019 (Modulverwaltung)`](019-modular-architecture-and-module-management.md), [`F-025 (Ticketnummern-Schema)`](025-ticket-numbering-scheme.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Bei schwerwiegenden IT-Ausfällen (Priorität P1 / Critical, z. B. Ausfall des Rechenzentrums, ERP-Stillstand, Cyberangriff) stößt die reguläre, ticketbasierte Bearbeitung an ihre Grenzen:
1. **Mangelnde Krisenkoordination:** Es gibt keine standardisierte Trennung zwischen technischer Störungsbehebung und übergeordneter Krisenkoordination (Incident Commander).
2. **Medienbrüche bei der Zusammenarbeit (Incident Swarming):** Bearbeiter, Netzwerker, DBAs und Führungskräfte koordinieren sich oft unstrukturiert in Telefonkonferenzen, ohne dass Entscheidungen in Echtzeit revisionssicher im Ticket festgehalten werden.
3. **Chaotische Stakeholder-Kommunikation:** Das Management und betroffene Anwender fordern regelmäßige Statusberichte (z. B. alle 30 Minuten). Fehlt ein automatisierter Broadcast, bindet dies wertvolle Ressourcen des technischen Teams.
4. **Fehlender Revisions- und Post-Mortem-Report:** Nach Behebung der Störung muss mühsam aus Chatprotokollen und Logdateien ein Post-Incident Review (PIR) für Wirtschaftsprüfer und C-Level rekonstruiert werden.
5. **Optionale Modul-Steuerung:** Da kleinere Organisationen ohne 24/7-Leitstand keinen formalen MIM-Prozess benötigen, muss das Modul in den Systemeinstellungen optional aktivierbar/deaktivierbar sein (`SystemModule::MAJOR_INCIDENTS`).

```mermaid
flowchart TD
    P1["P1 Incident / Großstörung tritt auf"] --> Declare["Major Incident ausrufen\n(Incident Commander ernennen)"]
    
    Declare --> WarRoom["Virtueller War-Room aktiviert\n- Live-Timeline aller Aktionen\n- Audio-/Video-Bridge-Link (Teams/Webex)\n- Zuweisung Swarm-Team (Technik, Lead, Comms)"]
    
    WarRoom --> AutoSync["Automatische Synchronisation:\n1. Status-Page Broadcast-Banner schalten (F-009)\n2. Webhook-Alarm an Krisen-Channel (F-011)\n3. 30/60-Minuten Takt-Erinnerung für Stakeholder-Mails"]
    
    WarRoom --> Resolve["Störung behoben (Mitigated / Resolved)"]
    Resolve --> PIR["1-Klick Post-Incident Review (PIR)\n- Chronologischer Zeitstrahl\n- Dauer bis Wiederherstellung (MTTR)\n- Revisionssicherer PDF/HTML-Export"]
```

### User Stories
* **Als Incident Commander / Teamlead** möchte ich einen P1-Incident mit einem Klick zum **Major Incident** deklarieren, um den Krisen-Workflow einzuleiten.
* **Als technischer Fachexperte (Swarm Member)** möchte ich im **Live-War-Room** schnelle Zwischenmeldungen und Status-Pins erfassen, die chronologisch mit Timestamp synchronisiert werden.
* **Als Kommunikationsverantwortlicher** möchte ich über vorbereitete Vorlagen alle 30 oder 60 Minuten automatisierte Stakeholder-Updates an Management-Verteiler, MS Teams und die Statusseite senden.
* **Als Chief Information Officer (CIO) / Revisor** möchte ich nach Abschluss der Krise mit einem Klick einen lückenlosen **Post-Incident Review (PIR)** mit sekundengenauer Timeline und MTTR-Kennzahlen exportieren.
* **Als Administrator** möchte ich das Modul *Major Incident Management* in den Systemeinstellungen über das Vier-Augen-Prinzip aktivieren oder deaktivieren können.

---

## 2. Modul-Steuerung & Feature-Toggle (Systemeinstellungen)

* **Enum-Erweiterung:** `App\Enums\SystemModule::MAJOR_INCIDENTS = 'major_incidents'`
* **Konfigurations-Key (`system_settings`):** `module.major_incidents.enabled` (Standard: `1`)
* **Umgebungsvariable (`.env`):** `MODULE_MAJOR_INCIDENTS_ENABLED=true|false`
* **Vier-Augen-Prinzip (Dual Control):** Änderung des Modulstatus über `/admin/modules` erfordert Freigabe durch einen zweiten Administrator.
* **Verhalten bei Deaktivierung (`isEnabled() === false`):**
  * Der Menüpunkt **„Krisen-Cockpit / Major Incidents“** (`/major-incidents`) wird ausgeblendet.
  * In der Incident-Ansicht wird die Schaltfläche *„Als Major Incident ausrufen“* ausgeblendet.
  * Aufrufe von War-Room-URLs werden mit HTTP 403 / Redirect unterbunden.

---

## 3. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Modulverwaltung, Konfiguration von Krisenverteilern und Schwellenwerten. | `major_incident.manage`, `module.manage` |
| **Teamlead / Incident Commander** | Ausrufen und Beenden von Major Incidents, Zuweisung von Swarm-Mitgliedern, Stakeholder-Broadcast, PIR-Freigabe. | `major_incident.declare`, `major_incident.manage`, `major_incident.broadcast`, `major_incident.close` |
| **Agent / Swarm Member** | Teilnahme am War-Room, Verfassen von Timeline-Einträgen, Aktualisierung technischer Details. | `major_incident.view`, `major_incident.contribute` |
| **Requester** | Sieht bei Großstörungen lediglich das öffentliche Status-Banner auf der Startseite bzw. Status-Page. | – |
| **Revisor** | Revisionssicherer Lesezugriff auf War-Room-Timeline, PIR-Berichte und Audit-Logs. | `major_incident.view`, `audit.view` |

---

## 4. Datenbank-Design & Migrationen

Geplante Migration: `database/migrations/041_create_major_incident_management.sql`:

```sql
-- 1. Tabelle für Major Incidents (Erweiterung / Kopplung an ein Ticket)
CREATE TABLE IF NOT EXISTS `major_incidents` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_id` INT UNSIGNED NOT NULL UNIQUE COMMENT 'Basis-Incident (type=incident)',
    `commander_user_id` INT UNSIGNED NOT NULL COMMENT 'Operativer Krisenleiter',
    `bridge_url` VARCHAR(255) NULL COMMENT 'Konferenz-Link (Teams/Webex/Zoom)',
    `business_impact` MEDIUMTEXT NOT NULL COMMENT 'Fachliche Auswirkung auf Geschäftsprozesse',
    `current_status` VARCHAR(32) NOT NULL DEFAULT 'active' COMMENT 'active, monitoring, mitigated, resolved, closed',
    `started_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `mitigated_at` TIMESTAMP NULL,
    `resolved_at` TIMESTAMP NULL,
    `next_broadcast_due_at` TIMESTAMP NULL,
    `pir_summary` MEDIUMTEXT NULL COMMENT 'Post-Incident Review Zusammenfassung',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_mi_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_mi_commander` FOREIGN KEY (`commander_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabelle für beteiligte Swarm-Mitglieder (Krisenteam)
CREATE TABLE IF NOT EXISTS `major_incident_responders` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `major_incident_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `role_in_incident` VARCHAR(64) NOT NULL DEFAULT 'Technical Lead' COMMENT 'Commander, Technical Lead, Comms, Scribe',
    `joined_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_mir_mi` FOREIGN KEY (`major_incident_id`) REFERENCES `major_incidents` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_mir_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    UNIQUE KEY `uk_mi_responder` (`major_incident_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabelle für die sekundengenaue Krisen-Timeline
CREATE TABLE IF NOT EXISTS `major_incident_timeline` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `major_incident_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `event_type` VARCHAR(32) NOT NULL DEFAULT 'status_update' COMMENT 'status_update, action_taken, finding, decision, broadcast_sent',
    `message` MEDIUMTEXT NOT NULL,
    `is_pinned` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    CONSTRAINT `fk_mit_mi` FOREIGN KEY (`major_incident_id`) REFERENCES `major_incidents` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_mit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## 5. Domänen-Schicht & Architekturmuster

* **Backed Enums (`App\Enums\*`):**
  * `MajorIncidentStatus: string`: `ACTIVE = 'active'`, `MONITORING = 'monitoring'`, `MITIGATED = 'mitigated'`, `RESOLVED = 'resolved'`, `CLOSED = 'closed'`.
  * `MIMResponderRole: string`: `COMMANDER = 'commander'`, `TECH_LEAD = 'tech_lead'`, `COMMUNICATIONS = 'communications'`, `SCRIBE = 'scribe'`.
* **Models (`App\Models\*`):**
  * `MajorIncident`: Repräsentiert die Krisen-Instanz mit Kennzahlen und Zeitstempeln.
  * `MajorIncidentTimelineEntry`: Unveränderlicher Eintrag im Krisen-Protokoll mit Millisekunden-Genauigkeit.
* **DTOs (`App\DTOs\MajorIncident\*`, `readonly class`):**
  * `DeclareMajorIncidentDto`, `AddTimelineEntryDto`, `BroadcastStatusUpdateDto`, `CloseMajorIncidentDto`.
* **Repositories (`App\Repositories\*`):**
  * `MajorIncidentRepository`: Abruf aktiver Krisen, MTTR-Statistiken, Zuweisungen.
  * `MajorIncidentTimelineRepository`: Zeitstrahl-Einträge abrufen und einfügen.
* **Services (`App\Services\*`):**
  * `MajorIncidentService`: Koordination des Lebenszyklus, Kopplung an `StatusPageService` (automatische Schaltung von Bannern), Auslösen von `WebhookQueueService` (Alarm an Teams/Slack) und Generierung des PIR-Reports.

---

## 6. Controller, Views & Schnittstellen

* **Web-Controller (`App\Controllers\MajorIncidentController`):**
  * `GET /major-incidents`: Übersicht aller aktiven und vergangenen Großstörungen.
  * `POST /tickets/{id}/declare-major`: Hochstufen eines Tickets zum Major Incident.
  * `GET /major-incidents/{id}/war-room`: Vollbild-Krisen-Dashboard (Live-Timeline, Swarm-Mitglieder, Bridge-Link, Schnellaktionen).
  * `POST /major-incidents/{id}/timeline`: Neuer Timeline-Eintrag.
  * `POST /major-incidents/{id}/broadcast`: Manueller oder automatisierter Status-Broadcast an Stakeholder.
  * `GET /major-incidents/{id}/pir`: Ansicht und Drucklayout des Post-Incident Reviews.
* **API-Controller (`App\Controllers\Api\MajorIncidentApiController`):**
  * `GET /api/major-incidents/{id}/timeline`: Polling / Echtzeit-Stream für das War-Room-Dashboard.

---

## 7. Abnahmekriterien & Testfälle

- [ ] Modul kann in den Systemeinstellungen über das Vier-Augen-Prinzip deaktiviert und reaktiviert werden.
- [ ] Bei Deaktivierung werden alle War-Room-Schaltflächen und Routen zuverlässig maskiert.
- [ ] Ausrufen eines Major Incidents setzt automatisch den Incident-Status auf P1 und schaltet optional ein Banner auf der Status-Page.
- [ ] Timeline-Einträge erfassen Millisekunden-Zeitstempel und sind revisionssicher vor nachträglicher Manipulation geschützt.
- [ ] Post-Incident Review (PIR) aggregiert alle Meilensteine (Ausfallbeginn, Erstdiagnose, Workaround, MTTR) fehlerfrei.
- [ ] Unit- und Integrationstests unter `tests/Unit/MajorIncidentManagementTest.php` bestehen vollständig.
