# [F-006] Zentrale Mail-Administration, Mail-Monitor & Service-Center-Postfachverwaltung

* **Status:** ✅ Umgesetzt / Abgenommen
* **ITIL v4 Practice:** Service Desk, Incident Management, Service Request Fulfillment, Information Security Management
* **Verwandte Features:** [`F-005 (Microsoft Graph & Multi-Account E-Mail-Integration)`](005-ms-graph-mail-integration.md), [`F-002 (Multi-Service-Center)`](002-service-centers-esm.md), [`F-004 (Benutzer- & Rollenverwaltung)`](004-user-role-permission-management.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Mit **F-005** wird die technische E-Mail-Anbindung um Microsoft Graph und Multi-Accounts erweitert. Für den produktiven Betrieb in Enterprise- und Multi-Service-Center-Umgebungen (IT, HR, Facility, Orga) reicht die bloße Postfach-Konfiguration jedoch nicht aus:
1. **Fehlende zentrale Administration der E-Mail-Infrastruktur:** Administratoren benötigen einen zentralen Verwaltungsbereich für allgemeine Mailing-Einstellungen (globale Absendernamen, Standard-E-Mail-Vorlagen/Signaturen, globale Loop-Protection-Schwellenwerte, Auto-Reply-Verhalten, Rate-Limits und Dateianhangs-Restriktionen).
2. **Echtzeit-Transparenz & Mail-Monitor:** Bei Fehlern im Mailverkehr (z. B. Rate-Limit überschritten, SMTP-Authentifizierungsfehler, abgelaufenes Client-Secret, Loop-Erkennung, Quota-Probleme) müssen Service-Desk-Leads und Administratoren sofort einsehen können:
   - Welche Mails hängen in der Ausgangswarteschlange (`mail_queue`) fest oder sind nach Fehlversuchen blockiert?
   - Welche eingehenden E-Mails wurden im Ingest-Log (`mail_ingest_logs`) unterdrückt, als Duplikat erkannt oder abgelehnt und warum?
   - Wie ist der aktuelle Durchsatz, Latenz und Health-Status aller angebundenen Postfächer?
3. **Eingriffsmöglichkeiten im Mail-Monitor:** Hängende E-Mails in der Queue müssen manuell erneut angestoßen (*Retry*), abgebrochen (*Cancel/Delete*) oder deren Fehlermeldung eingesehen werden können. Unterdrückte Ingest-Nachrichten müssen im Zweifel manuell in Tickets überführt werden können (*Reprocess*).
4. **Zuweisung & Lifecycle von Mail-Adressen zu Service-Centern (ESM):**
   - Übersichtliche Matrix und Zuweisungsverwaltung, welches Service-Center (aus **F-002**) welche Postfächer (Default Inbound, Default Outbound, Alias-Adressen) nutzt.
   - Konfiguration von bereichsspezifischen E-Mail-Signaturen, Eingangsbestätigungen und Auto-Responder-Texten je Service-Center (z. B. HR-Datenschutzhinweise vs. IT-Ticket-Statusinformationen).

```mermaid
flowchart TD
    subgraph AdminUI["Admin-Bereich: /admin/mail"]
        GenSettings["Allgemeine Mail-Administration<br/>- Globale Loop-Protection & Rate-Limits<br/>- Whitelist/Blacklist & MIME-Filter<br/>- Globale Fallback-Absender"]
        SCMapping["Service-Center Zuweisung<br/>- Zuordnung Postfächer zu Centern<br/>- Center-Signaturen & Mail-Templates<br/>- Alias-Verwaltung"]
        MailMonitor["Mail-Monitor & Queue-Manager<br/>- Live Queue Status (queued, failed, sent)<br/>- Ingest-Monitor (suppressed, created)<br/>- Aktionen: Retry, Cancel, Reprocess"]
    end

    subgraph Backend["ServiceAnker Backend Services"]
        MailAdminSvc["MailAdministrationService"]
        MailMonitorSvc["MailMonitorService"]
        SmtpQueueSvc["SmtpQueueService"]
        IngestSvc["ImapIngestService / MsGraphClientService"]
    end

    subgraph DB["Datenbank"]
        SystemSettings["system_settings (Mailing)"]
        MailAcc["mail_accounts & service_centers"]
        Queue["mail_queue"]
        IngestLogs["mail_ingest_logs"]
    end

    AdminUI -->|"Konfiguration"| MailAdminSvc
    AdminUI -->|"Queue & Log Verwaltung"| MailMonitorSvc
    MailAdminSvc --> DB
    MailMonitorSvc --> Queue
    MailMonitorSvc --> IngestLogs
    SmtpQueueSvc <--> Queue
    IngestSvc <--> IngestLogs
```

### User Stories
* **Als Administrator** möchte ich unter `/admin/mail` ein zentrales Dashboard für das gesamte Mailing aufrufen können, das mir den aktuellen Status der Queue, Ingest-Raten und eventuelle Störungen auf einen Blick anzeigt.
* **Als Administrator** möchte ich allgemeine Mailing-Parameter (z. B. Rate-Limit-Zeitfenster, maximale E-Mails pro Absenderfenster, globale Dateianhangs-Größenlimits, systemweite Footer/Disclaimer) flexibel konfigurieren können.
* **Als Administrator / Service-Desk-Leiter** möchte ich im **Mail-Monitor** hängende oder fehlgeschlagene E-Mails der `mail_queue` einsehen, Fehlerursachen (z. B. SMTP 550, Timeout) im Detail analysieren und ausgewählte oder alle fehlgeschlagenen E-Mails per Klick erneut zur Zustellung anstoßen (`Retry`).
* **Als Administrator** möchte ich im **Ingest-Monitor** filtern können, welche Mails aus welchen Gründen unterdrückt wurden (z. B. `Header Auto-Submitted`, `Rate-Limit`), und eine fälschlicherweise geblockte E-Mail nachträglich manuell in ein Ticket bzw. einen Ticket-Kommentar umwandeln können.
* **Als Administrator** möchte ich für jedes Service-Center (IT, HR, Orga, Facility) festlegen, welche E-Mail-Adresse als Standard-Eingang und welche als Standard-Absender verwendet wird, und für jedes Center individuelle E-Mail-Templates (z. B. Signatur, Bestätigungstext) hinterlegen.
* **Als Revisor** möchte ich im Audit-Trail lückenlos einsehen können, welche manuellen Aktionen im Mail-Monitor (Queue-Retry, Nachrichtenabbruch, Template-Änderungen) von welchem Benutzer durchgeführt wurden.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Berechtigungs-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Allgemeine Mailing-Parameter konfigurieren, Service-Center-Mail-Mappings pflegen, Mail-Monitor bedienen (Queue Retries, Abbruch, Reprocessing). | `mail.manage`, `mail_queue.manage`, `mail_monitor.view` |
| **Teamlead** | Zugriff auf den Mail-Monitor beschränkt auf das eigene Service-Center (Einsicht in Queue-Status und Center-spezifische Ingest-Logs; Retry für eigene Center-Mails). | `mail_monitor.view` (scoped auf Service-Center) |
| **Agent / Requester / Approver** | Kein Zugriff auf Mail-Administration und Mail-Monitor. | – |
| **Revisor** | Revisionssicherer Lesezugriff auf Mail-Einstellungen, Queue-Statistiken, Ingest-Logs und den lückenlosen Audit-Trail. | `mail_monitor.view`, `mail.view` |

*Neue Permission-Slugs:*
* `mail.manage`: Konfiguration allgemeiner Mailing-Einstellungen & Vorlagen.
* `mail_queue.manage`: Manuelle Aktionen auf der Mail-Queue (Retry, Löschen/Abbrechen von Sendungen).
* `mail_monitor.view`: Einsicht in den Mail-Monitor (Queue & Ingest-Logs).

---

## 3. Datenbank-Design & Migrationen

Gemäß **Architekturregel 5 & 6** (3NF, InnoDB, `utf8mb4_unicode_ci`, strikte Foreign Keys, UTC-Zeitstempel).

```sql
-- ============================================================================
-- Geplante Migration: database/migrations/011_create_mail_administration_and_monitor.sql
-- Beschreibung: Allgemeine Mail-Konfiguration, Center-Mail-Profile & Monitor-Erweiterungen
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Tabelle: mail_center_profiles (Center-spezifische E-Mail-Vorlagen & Absenderregeln)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `mail_center_profiles` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `service_center_id` INT UNSIGNED NOT NULL UNIQUE COMMENT '1:1 Beziehung zu service_centers',
    `inbound_account_id` INT UNSIGNED NULL COMMENT 'Primäres Postfach für Ticket-Eingänge (FK mail_accounts)',
    `outbound_account_id` INT UNSIGNED NULL COMMENT 'Primäres Postfach für ausgehende Antworten (FK mail_accounts)',
    `sender_display_name` VARCHAR(150) NULL COMMENT 'Center-spezifischer Absendername, z.B. "ServiceAnker HR Support"',
    `email_signature_html` TEXT NULL COMMENT 'HTML-Signatur / Disclaimer des Service-Centers',
    `email_signature_text` TEXT NULL COMMENT 'Text-Signatur des Service-Centers',
    `auto_reply_enabled` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Eingangsbestätigung versenden, 0 = Deaktiviert',
    `auto_reply_subject_template` VARCHAR(255) NULL DEFAULT 'Eingangsbestätigung: [{ticket_number}] {subject}',
    `auto_reply_body_template` TEXT NULL COMMENT 'Center-spezifischer Text der Eingangsbestätigung',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_mcp_sc` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_mcp_inbound_acc` FOREIGN KEY (`inbound_account_id`) REFERENCES `mail_accounts` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_mcp_outbound_acc` FOREIGN KEY (`outbound_account_id`) REFERENCES `mail_accounts` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Erweiterung der mail_queue für erweiterte Diagnose & Tracking
-- ----------------------------------------------------------------------------
ALTER TABLE `mail_queue`
    ADD COLUMN `service_center_id` INT UNSIGNED NULL DEFAULT NULL AFTER `mail_account_id`,
    ADD COLUMN `cancelled_at` TIMESTAMP NULL DEFAULT NULL AFTER `sent_at`,
    ADD COLUMN `cancelled_by_user_id` INT UNSIGNED NULL DEFAULT NULL AFTER `cancelled_at`,
    ADD COLUMN `last_retried_at` TIMESTAMP NULL DEFAULT NULL AFTER `cancelled_by_user_id`,
    ADD INDEX `idx_mq_sc_status` (`service_center_id`, `status`),
    ADD CONSTRAINT `fk_mq_sc` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    ADD CONSTRAINT `fk_mq_cancelled_user` FOREIGN KEY (`cancelled_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

-- ----------------------------------------------------------------------------
-- 3. Erweiterung der mail_ingest_logs für manuelle Nachbearbeitung (Reprocessing)
-- ----------------------------------------------------------------------------
ALTER TABLE `mail_ingest_logs`
    ADD COLUMN `service_center_id` INT UNSIGNED NULL DEFAULT NULL AFTER `mail_account_id`,
    ADD COLUMN `raw_headers` MEDIUMTEXT NULL COMMENT 'Header für Nachvollziehbarkeit & manuelles Reprocessing' AFTER `suppression_reason`,
    ADD COLUMN `reprocessed_at` TIMESTAMP NULL DEFAULT NULL AFTER `raw_headers`,
    ADD COLUMN `reprocessed_by_user_id` INT UNSIGNED NULL DEFAULT NULL AFTER `reprocessed_at`,
    ADD INDEX `idx_mil_sc` (`service_center_id`),
    ADD CONSTRAINT `fk_mil_sc` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    ADD CONSTRAINT `fk_mil_reprocessed_user` FOREIGN KEY (`reprocessed_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

-- ----------------------------------------------------------------------------
-- 4. Berechtigungen für Mail-Administration & Monitor
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`)
VALUES
    ('mail.manage',        'admin', 'Allgemeine Mailing-Administration, globale Limits & Templates verwalten'),
    ('mail_queue.manage',  'admin', 'Mail-Monitor: Ausstehende Queue-Mails erneut senden (Retry) oder abbrechen'),
    ('mail_monitor.view',  'admin', 'Mail-Monitor einsehen: Queue-Status und Ingest-Logs analysieren')
ON DUPLICATE KEY UPDATE
    `module` = VALUES(`module`),
    `description` = VALUES(`description`);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`slug` IN ('mail.manage', 'mail_queue.manage', 'mail_monitor.view');

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'teamlead' AND p.`slug` = 'mail_monitor.view';

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'revisor' AND p.`slug` IN ('mail.view', 'mail_monitor.view');

SET FOREIGN_KEY_CHECKS = 1;
```

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, keine losen Arrays, reine Models ohne SQL):

* **Backed Enums (`App\Enums\*`):**
  * `App\Enums\MailQueueStatus`:
    * `QUEUED = 'queued'`
    * `SENDING = 'sending'`
    * `SENT = 'sent'`
    * `FAILED = 'failed'`
    * `CANCELLED = 'cancelled'`
  * `App\Enums\IngestFilterReason`:
    * Enum für Ingest-Aktionen (`ticket_created`, `comment_added`, `suppressed_loop_header`, `suppressed_rate_limit`, `ignored_duplicate`, `reprocessed`).

* **Models (`App\Models\*`):**
  * `App\Models\MailCenterProfile`: Repräsentiert die Center-spezifischen Mail-Einstellungen, Signaturen und Inbound/Outbound-Zuweisungen.
  * Erweiterung von `MailQueueItem` und `MailIngestLog` um Service-Center-Bezug, Stornierungs- und Reprozessierungs-Felder.

* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `SaveMailCenterProfileDto`: Validierte Zuweisung von Inbound/Outbound-Konten, Signaturen und Auto-Reply-Vorlagen je Service-Center.
  * `SaveGlobalMailSettingsDto`: Globale Parameter (Rate-Limits, Loop-Protection-Modi, Standard-Absender).
  * `RetryMailQueueBatchDto`: Liste von Queue-IDs zur manuellen Wiedereinreihung.
  * `CancelMailQueueItemDto`: ID und Begründung für den manuellen Abbruch.
  * `ReprocessIngestLogDto`: ID des Ingest-Logs und Ziel-Ticket-Parameter zur manuellen Übernahme abgewiesener Mails.
  * `MailMonitorStatsDto`: Aggregierte Kennzahlen (Queue-Länge, Fehlerrate letzte 24h, Ingest-Durchsatz).

* **Repositories (`App\Repositories\*`):**
  * `App\Repositories\MailCenterProfileRepository`: CRUD für Service-Center-spezifische E-Mail-Profile.
  * Erweiterung `App\Repositories\SlaRepository` (oder Extraktion `MailQueueRepository` & `MailIngestRepository`):
    * Filterbare Abfragen für den Mail-Monitor (`findQueueItems(status, serviceCenterId, limit, offset)`).
    * `findIngestLogs(filterAction, serviceCenterId, senderSearch, limit, offset)`.
    * `retryQueueItems(array $ids, DateTimeImmutable $scheduledAt)`
    * `cancelQueueItem(int $id, int $userId, DateTimeImmutable $cancelledAt)`
    * `markIngestReprocessed(int $logId, int $ticketId, int $userId, DateTimeImmutable $nowUtc)`

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **`MailAdministrationService`:**
  * Verwaltet allgemeine Mailing-Einstellungen und Service-Center-Profile.
  * Validiert, dass jedem aktiven Service-Center mindestens ein valides Inbound- und Outbound-Konto zugewiesen ist (oder auf den System-Default zurückgegriffen wird).
  * Bereitet ausgehende E-Mails mit der passenden Center-Signatur und Absenderadresse vor.
* **`MailMonitorService`:**
  * Bietet Abfrage- und Steuerungsfunktionen für Queue und Ingest-Logs.
  * **Queue-Retry (`retryQueueItem` / `retryFailedBatch`):** Setzt fehlgeschlagene Einträge (`status = 'failed'`) zurück auf `queued`, setzt `attempts = 0` und plant die sofortige Neuausführung.
  * **Queue-Cancel (`cancelQueueItem`):** Storniert festsitzende Mails (`status = 'cancelled'`), um Mail-Loops oder versehentliche Aussendungen zu stoppen.
  * **Ingest-Reprocessing (`reprocessSuppressedMail`):** Ermöglicht dem Administrator, eine vom Rate-Limit oder Loop-Schutz unterdrückte E-Mail nachträglich freizugeben und ein Ticket bzw. Kommentar anzulegen.
  * **Audit-Trail-Zwang:** Jede manuelle Intervention im Monitor (Retry, Stornierung, Reprozessierung) sowie Änderungen an Center-Profilen werden zwingend atomar in `audit_logs` protokolliert.

---

## 6. Controller, Views & API-Endpunkte

* **Web-Controller (`App\Controllers\Admin\MailAdministrationController`) & Views (`views/admin/mail/*`):**
  * `GET /admin/mail` – Zentrale Übersicht: KPI-Kacheln (Queue-Status, Fehlerrate, Ingest-Durchsatz), Schnellzugriff auf Postfächer, Center-Zuweisung und Monitor.
  * `GET /admin/mail/center-profiles` & `POST /admin/mail/center-profiles/{id}` – Zuweisungs-Matrix: Welches Service-Center nutzt welches Inbound-/Outbound-Konto, Pflege von Signaturen und Auto-Reply-Texten.
  * `GET /admin/mail/settings` & `POST /admin/mail/settings` – Allgemeine Systemeinstellungen für Mailing, Rate-Limiting und Loop-Protection.
* **Mail-Monitor WebGUI & API (`App\Controllers\Admin\MailMonitorController` & `App\Controllers\Api\MailMonitorApiController`):**
  * `GET /admin/mail/monitor` – Interaktiver Live-Monitor mit Tabs:
    1. **Ausgehende Queue (`mail_queue`):** Tabelle mit Status-Badges, Empfänger, Betreff, Versuchen, Fehlermeldung, Aktionen (*Details anzeigen*, *Retry*, *Abbrechen*).
    2. **Eingehender Ingest (`mail_ingest_logs`):** Tabelle aller empfangenen Nachrichten, Filter nach Unterdrückungsgrund, Absender-Suchfeld, Detail-Ansicht der Header, Aktion *„Als Ticket freigeben / Reprozessieren“*.
  * `POST /api/admin/mail/queue/{id}/retry` – Asynchroner Retry für einen Queue-Eintrag.
  * `POST /api/admin/mail/queue/retry-failed` – Sammel-Retry aller fehlgeschlagenen Nachrichten.
  * `POST /api/admin/mail/queue/{id}/cancel` – Stornierung einer Queue-Nachricht.
  * `POST /api/admin/mail/ingest/{id}/reprocess` – Manuelles Erzeugen eines Tickets aus einem unterdrückten Ingest-Log.

---

## 7. Abnahmekriterien & Testfälle

- [x] Vollständige Einhaltung der Architekturregeln (`declare(strict_types=1);`, DTOs, UTC, atomare Transaktionen mit `audit_logs`).
- [x] Jedem Service-Center kann ein spezifisches Inbound- und Outbound-Postfach (`mail_accounts`) sowie eine eigene Signatur zugewiesen werden.
- [x] Der Mail-Monitor zeigt den aktuellen Zustand der `mail_queue` und `mail_ingest_logs` echtzeitnah und filterbar an.
- [x] Fehlgeschlagene Mails können per Einzel- und Batch-Retry erneut in die Warteschlange eingereiht werden; alle Aktionen werden im Audit-Trail dokumentiert.
- [x] Unterdrückte Ingest-Mails (z. B. durch Rate-Limiting) können über die WebGUI eingesehen und bei Bedarf manuell in Tickets überführt werden.
- [x] Revisor-Rolle besitzt reinen Lesezugriff auf Einstellungen, Monitor und Queue ohne Ausführungsrechte für Retries oder Stornierungen.
- [x] Unit- und Integrationstests decken Queue-Retry, Cancel, Center-Mapping und Berechtigungsprüfungen ab.
