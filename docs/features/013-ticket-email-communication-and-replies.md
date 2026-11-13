# [F-013] Ticket-basierte E-Mail-Kommunikation mit Meldern und Dritten (Outbound Mailing & Inbound Reply-Threading)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Incident Management, Service Request Management, Information Security Management
* **Verwandte Features:** [`F-002 (Multi-Service-Center)`](002-service-centers-esm.md), [`F-005 (Microsoft Graph & Multi-Account E-Mail-Integration)`](005-ms-graph-mail-integration.md), [`F-006 (Mail-Administration & Monitor)`](006-mail-administration-and-monitor.md), [`M2 (Ticketing & Comments)`](../../database/migrations/002_create_tickets_and_comments.sql), [`M3 (Netto-SLA & Mail-Queue)`](../../database/migrations/003_create_sla_and_holidays.sql)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Im täglichen Incident- und Request-Fulfillment müssen Support-Mitarbeiter (*Agents*) regelmäßig mit Personen außerhalb des Ticket-Portals oder gezielt per E-Mail mit dem Melder kommunizieren. Bislang beschränkt sich die Ticket-Kommunikation in ServiceAnker auf interne Notizen und öffentliche Portal-Kommentare, während automatische E-Mails nur als Systembenachrichtigungen (Eingangsbestätigung, Statuswechsel) versendet werden.

In der Praxis treten zwei wesentliche Anforderungen auf:
1. **Gezielte E-Mail an den Melder (*Requester*):** Der Agent möchte dem Melder eine individuelle E-Mail schreiben (z. B. Rückfrage zu Details, Terminvorschlag für Vor-Ort-Service), die dieser direkt in seinem Mail-Client beantworten kann.
2. **Kommunikation mit externen Dritten (*Third Parties*):** Zur Störungsbehebung oder Leistungserbringung müssen externe Dienstleister, Hersteller-Support (z. B. Dell/HP Garantieabwicklung), Telekommunikationsprovider (Leitungsentstörung) oder interne Fachverantwortliche ohne Login im ServiceAnker kontaktiert werden.

**Kernanforderungen des Features:**
* **Automatische Absenderadresse des Service-Centers:** Als Absender (`From`) wird zwingend und unveränderlich die E-Mail-Adresse verwendet, die dem Service-Center des aktuellen Tickets zugewiesen ist (konfiguriert in `mail_center_profiles.outbound_account_id` bzw. `mail_accounts`, z. B. `it-support@unternehmen.de` für IT-Tickets, `personal@unternehmen.de` für HR-Tickets). Die persönliche Adresse des Agents bleibt verborgen.
* **Empfängerauswahl (Melder oder Freitext-Dritter):** Der Agent kann mit einem Klick den Melder auswählen oder eine beliebige externe E-Mail-Adresse (inkl. Name und optionalem CC) eingeben.
* **Eindeutiges Threading & Message-ID:** Jede ausgehende E-Mail erhält eine RFC-5322-konforme `Message-ID` (`<ticket-{id}-{uuid}@{center-domain}>`) sowie das obligatorische Ticket-Tag im Betreff (z. B. `[INC-2026-00042] Rechner startet nicht`).
* **Automatisches Zuordnen von Antworten (Inbound Ingest):**
  * Antwortet der Empfänger (Melder oder Dritter) auf die E-Mail, erkennt der Ingest-Worker (`cron_mail_ingest.php` via `ImapIngestService` oder `MsGraphIngestService`) über die Header `In-Reply-To` / `References` sowie das Betreff-Tag automatisch das zugehörige Ticket.
  * Die eingehende E-Mail wird als neuer Eintrag im Ticketverlauf erfasst (mit sichtbarer Kennzeichnung als E-Mail-Antwort, Absenderadresse und Zeitstempel).
  * Dateianhänge (Screenshots, Fehlerprotokolle, Kostenvoranschläge) werden automatisch im geschützten Storage abgelegt und am Verlaufseintrag verknüpft.
* **ITIL-Status- und Netto-SLA-Integration:**
  * Beim Versand kann der Agent optional direkt einen Statuswechsel anstoßen:
    * E-Mail an Melder $\rightarrow$ Statuswechsel auf `pending_customer` (*Warten auf Kunde*, pausiert Netto-SLA).
    * E-Mail an Dritten/Lieferanten $\rightarrow$ Statuswechsel auf `pending_vendor` (*Warten auf Lieferant/Dritter*, pausiert Netto-SLA).
  * Geht eine Antwort ein, wird das Ticket automatisch wieder auf `in_progress` reaktiviert, die SLA-Pause beendet und der zuständige Agent benachrichtigt.

```mermaid
flowchart TD
    subgraph TicketUI["Ticket-Detailansicht (Agent)"]
        Agent["Support-Agent"] -->|Klick: 'E-Mail senden'| Form["E-Mail-Dialog"]
        Form -->|Auswahl| Recipient{"Empfänger"}
        Recipient -->|Melder| ReqMail["Melder-E-Mail (automatisch)"]
        Recipient -->|Dritter| ExtMail["Freitext-E-Mail (z. B. Dell Support)"]
    end

    subgraph Outbound["Outbound Mail-Pipeline"]
        Form -->|"SendTicketEmailDto"| Svc["TicketEmailService"]
        Svc --> CenterMail["Absenderadresse des Service-Centers (mail_center_profiles)"]
        Svc --> MsgId["Generiert Message-ID & Tag: [INC-2026-xxxxx]"]
        Svc --> DBTrans["DB-Transaktion:<br/>1. ticket_emails & ticket_comments eintragen<br/>2. Audit-Log (ticket_email_sent)<br/>3. Status: pending_customer / pending_vendor<br/>4. In mail_queue einreihen"]
        DBTrans --> MailQueue["mail_queue (DB)"]
        MailQueue --> WorkerOut["cron_mail_queue.php"]
        WorkerOut -->|MS Graph / SMTP| ExternalRecipient["Empfänger (Melder oder Dritter)"]
    end

    subgraph Inbound["Inbound Reply-Pipeline"]
        ExternalRecipient -->|Antwortet per E-Mail| InboundMail["Eingehende E-Mail (In-Reply-To / References)"]
        InboundMail --> WorkerIn["cron_mail_ingest.php<br/>(ImapIngestService / MsGraphClientService)"]
        WorkerIn --> Matching{"Thread-Matching<br/>1. In-Reply-To = ticket_emails.message_id<br/>2. References-Header<br/>3. Betreff-Tag [INC-...]"}
        Matching -->|Ticket gefunden| AttachComment["Ticket-Kommentar eintragen<br/>'[E-Mail-Antwort von sender@...]'"]
        AttachComment --> SaveAtt["Anhänge im Storage speichern"]
        AttachComment --> ResumeSLA["Status: in_progress<br/>Netto-SLA reaktivieren"]
        AttachComment --> NotifyAgent["Agent benachrichtigen"]
    end
```

### User Stories
* **Als Agent** möchte ich direkt aus einem Ticket eine E-Mail an den Melder oder an einen externen Dienstleister verfassen können, ohne mein persönliches E-Mail-Programm öffnen zu müssen.
* **Als Agent** möchte ich sicherstellen, dass als Absender immer die offizielle Service-Center-Adresse des Tickets verwendet wird, damit die externe Kommunikation einheitlich und DSGVO-konform bleibt.
* **Als Agent** möchte ich beim Versenden einer Rückfrage an den Melder das Ticket direkt in den Status `pending_customer` versetzen können, damit die SLA-Reaktionszeit automatisch pausiert.
* **Als Agent** möchte ich beim Anfragen eines externen Dienstleisters (z. B. Hardware-Techniker) das Ticket in den Status `pending_vendor` versetzen können.
* **Als externer Dritter (Lieferant / Dienstleister)** möchte ich auf eine erhaltene E-Mail einfach mit *„Antworten“* reagieren können, ohne ein Benutzerkonto im ServiceAnker-Portal zu benötigen.
* **Als Agent** möchte ich, dass eingehende Antworten sofort als formatierter Verlaufseintrag mit Absenderangabe am Ticket erscheinen und der Ticket-Status automatisch wieder auf `in_progress` springt.
* **Als Revisor** möchte ich im Audit-Trail lückenlos nachvollziehen können, welche E-Mails mit welchen Empfängern, Betreffzeilen und Message-IDs aus dem Ticket versendet wurden.

---

## 2. Rollen & Berechtigungen (RBAC)

Welche Systemrollen (`App\Enums\UserRole`) und feingranularen Berechtigungen (`permissions.slug`) sind betroffen?

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: E-Mails aus Tickets versenden, Absenderprofile konfigurieren, E-Mail-Audit-Logs und Queue einsehen. | `ticket.email.send` |
| **Teamlead** | E-Mails für Tickets des eigenen Service-Centers versenden, Verlauf einsehen. | `ticket.email.send` |
| **Agent** | E-Mails für zugewiesene Tickets oder Tickets des eigenen Service-Centers an Melder/Dritte senden. | `ticket.email.send` |
| **Approver** | Sieht im Ticketverlauf den bisherigen E-Mail-Austausch zur Entscheidungsfindung. | – |
| **Requester** | Erhält an ihn adressierte E-Mails und sieht Antworten im Kundenportal; kann per Mail antworten. | – |
| **Revisor** | Revisionssicherer Lesezugriff auf alle E-Mail-Vorgänge inkl. vollständigem Header- und Ingest-Nachweis. | `audit.view` |

---

## 3. Datenbank-Design & Migrationen

*(Geplante Migration: `database/migrations/017_ticket_email_communication.sql` in 3NF, InnoDB, `utf8mb4_unicode_ci`, UTC-Zeitstempel).*

```sql
-- ============================================================================
-- Migration: 017_ticket_email_communication.sql
-- Beschreibung: Outbound Ticket-Mailing an Melder & Dritte sowie Inbound Reply-Threading
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Tabelle: ticket_emails (Protokollierung aller ein- und ausgehenden E-Mails pro Ticket)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ticket_emails` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ticket_id` INT UNSIGNED NOT NULL COMMENT 'Zugehöriges Ticket (FK tickets)',
    `comment_id` INT UNSIGNED NULL COMMENT 'Verknüpfter Verlaufseintrag (FK ticket_comments)',
    `direction` VARCHAR(20) NOT NULL COMMENT 'Backed Enum EmailDirection: outbound, inbound',
    `recipient_type` VARCHAR(30) NOT NULL DEFAULT 'requester' COMMENT 'Backed Enum EmailRecipientType: requester, third_party',
    `sender_email` VARCHAR(191) NOT NULL COMMENT 'Absenderadresse (bei Outbound: Center-Adresse; bei Inbound: Melder/Dritter)',
    `sender_name` VARCHAR(150) NULL COMMENT 'Anzeigename des Absenders',
    `recipient_email` VARCHAR(191) NOT NULL COMMENT 'Primäre Empfängeradresse',
    `recipient_name` VARCHAR(150) NULL COMMENT 'Anzeigename des Empfängers',
    `cc_emails` TEXT NULL COMMENT 'JSON-Array oder kommagetrennte Liste zusätzlicher CC-Empfänger',
    `subject` VARCHAR(255) NOT NULL COMMENT 'Vollständiger Betreff inkl. [INC-...] Tag',
    `body_text` MEDIUMTEXT NOT NULL COMMENT 'Reiner Textkörper der E-Mail',
    `body_html` MEDIUMTEXT NULL COMMENT 'Optionaler HTML-Body',
    `message_id` VARCHAR(191) NOT NULL UNIQUE COMMENT 'RFC-5322 Message-ID zur Thread-Identifikation',
    `in_reply_to` VARCHAR(191) NULL COMMENT 'Message-ID der vorherigen Nachricht im Thread',
    `references_header` TEXT NULL COMMENT 'Verkettete Referenz-Message-IDs',
    `mail_account_id` INT UNSIGNED NULL COMMENT 'Verwendetes Mail-Konto (FK mail_accounts)',
    `service_center_id` INT UNSIGNED NOT NULL COMMENT 'Zuständiges Service-Center (FK service_centers)',
    `created_by_user_id` INT UNSIGNED NULL COMMENT 'Erstellender Agent bei Outbound, NULL/System bei Inbound',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_te_ticket` (`ticket_id`),
    INDEX `idx_te_in_reply_to` (`in_reply_to`),
    INDEX `idx_te_recipient` (`recipient_email`),
    INDEX `idx_te_created_at` (`created_at`),
    CONSTRAINT `fk_te_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_te_comment` FOREIGN KEY (`comment_id`) REFERENCES `ticket_comments` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_te_mail_account` FOREIGN KEY (`mail_account_id`) REFERENCES `mail_accounts` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_te_sc` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_te_user` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Erweiterung der Tabelle ticket_comments um E-Mail-Herkunfts-Metadaten
-- ----------------------------------------------------------------------------
SET @col_tc_is_email_exists = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'ticket_comments' AND column_name = 'is_email'
);

SET @sql_tc_is_email = IF(
    @col_tc_is_email_exists = 0,
    'ALTER TABLE `ticket_comments` 
     ADD COLUMN `is_email` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_internal`,
     ADD COLUMN `email_id` BIGINT UNSIGNED NULL AFTER `is_email`,
     ADD CONSTRAINT `fk_tc_email` FOREIGN KEY (`email_id`) REFERENCES `ticket_emails` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;',
    'SELECT "Spalte is_email existiert bereits";'
);
PREPARE stmt_tc_is_email FROM @sql_tc_is_email;
EXECUTE stmt_tc_is_email;
DEALLOCATE PREPARE stmt_tc_is_email;

-- ----------------------------------------------------------------------------
-- 3. Neue Permission: ticket.email.send
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `name`, `description`, `created_at`)
VALUES
    ('ticket.email.send', 'E-Mails aus Tickets versenden', 'Erlaubt das Verfassen und Versenden von E-Mails aus Incidents und Requests an Melder und Dritte.', NOW())
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- Rollen-Zuweisung für admin, teamlead, agent
INSERT INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.id, p.id
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.name IN ('admin', 'teamlead', 'agent')
  AND p.slug = 'ticket.email.send'
ON DUPLICATE KEY UPDATE `role_id` = `role_id`;

SET FOREIGN_KEY_CHECKS = 1;
```

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, `readonly class`, keine unstrukturierten Arrays, Models ohne Datenbanklogik):

* **Backed Enums (`App\Enums\*`):**
  * `EmailDirection: string`:
    * `OUTBOUND = 'outbound'` (Vom Agenten aus dem Ticket versendet)
    * `INBOUND = 'inbound'` (Als Antwort von Melder oder Drittem empfangen)
  * `EmailRecipientType: string`:
    * `REQUESTER = 'requester'` (Direkte Nachricht an den Ticketersteller)
    * `THIRD_PARTY = 'third_party'` (Nachricht an externe Partner, Lieferanten, Fachbereiche)
* **Models (`App\Models\*`):**
  * `TicketEmail`: Unveränderliche Entität (`readonly`) mit Feldern:
    * `id`, `ticketId`, `commentId`, `direction`, `recipientType`, `senderEmail`, `senderName`, `recipientEmail`, `recipientName`, `ccEmails`, `subject`, `bodyText`, `bodyHtml`, `messageId`, `inReplyTo`, `referencesHeader`, `mailAccountId`, `serviceCenterId`, `createdByUserId`, `createdAt`.
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `SendTicketEmailDto`:
    * `ticketId: int`
    * `authorId: int`
    * `authorRole: UserRole`
    * `recipientType: EmailRecipientType`
    * `recipientEmail: string`
    * `recipientName: ?string`
    * `ccEmails: ?string`
    * `subject: string`
    * `body: string`
    * `transitionStatus: ?TicketStatus` (z. B. `PENDING_CUSTOMER` oder `PENDING_VENDOR`)
    * `attachment: ?UploadedFileDto`
    * `ipAddress: string`
    * `userAgent: string`
* **Repositories (`App\Repositories\*`):**
  * `TicketEmailRepository`:
    * `insert(TicketEmail $email): int`
    * `findById(int $id): ?TicketEmail`
    * `findByMessageId(string $messageId): ?TicketEmail`
    * `findByInReplyTo(string $inReplyTo): array`
    * `findThreadByTicketId(int $ticketId): array`
    * `findLatestOutboundByTicketId(int $ticketId): ?TicketEmail`

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5, 6 & 7**:

* **Services (`App\Services\*`):**
  * **`TicketEmailService`:**
    * Kapselt die Validierung (E-Mail-Syntax, Berechtigungsprüfung via RBAC `ticket.email.send`, Service-Center-Zugehörigkeit).
    * Ermittelt die autorisierte Absenderadresse des Service-Centers über `MailCenterProfileRepository` bzw. `MailAccountRepository`:
      * Findet das `outbound_account_id` des Service-Centers.
      * Verwendet die E-Mail-Adresse und den `sender_display_name` des Kontos.
      * Falls kein spezifisches Profil existiert, greift der Fallback auf das Standard-Konto des Centers.
    * Generiert eine kryptografisch sichere, weltweite RFC-Message-ID:
      `sprintf('<ticket-%d-%s@%s>', $ticket->id, bin2hex(random_bytes(8)), $senderDomain)`
    * Stellt sicher, dass der Betreff das Tag `[{ticket_number}]` enthält (z. B. `[INC-2026-00042] Details zur Störungsmeldung`).
    * **Atomare Transaktion:**
      1. Einfügen eines `ticket_comments`-Eintrags mit `is_email = 1` und `is_internal = 0` (sodass der Verlauf chronologisch konsistent bleibt).
      2. Einfügen des `ticket_emails`-Datensatzes (`direction = OUTBOUND`).
      3. Speichern eines optionalen Dateianhangs via `AttachmentService::storeUploadedAttachment()`.
      4. Falls `transitionStatus` angegeben (z. B. `pending_customer` oder `pending_vendor`): Statuswechsel via `TicketStateMachine` und `TicketRepository::updateStatusWithOptimisticLock()`.
      5. Revisionssicheres Logging in `AuditLogRepository::insert()` mit Aktion `ticket_email_sent` und Details (Empfänger, Betreff, Message-ID, Service-Center).
      6. Einreihen der E-Mail in `mail_queue` via `SmtpQueueService::enqueue()` unter Mitgabe von `mailAccountId`, `serviceCenterId`, `messageIdHeader` und `inReplyToHeader`.
    * Feuert das Domain-Event `TicketEmailSentEvent`.
  * **Erweiterung von `ImapIngestService` & `MsGraphIngestService`:**
    * Beim Eingang einer E-Mail prüft die Methode `matchExistingTicket()`:
      1. Primär: `ticket_emails.message_id` über `In-Reply-To` oder `References`.
      2. Sekundär: `mail_queue.message_id_header`.
      3. Tertiär: Betreff-Tag `[INC-...]` bzw. `[SRQ-...]`.
    * Wird ein Treffer gefunden:
      * Ermittlung des Absenders: Ist es der Melder (`requesterId`) oder eine externe E-Mail-Adresse (*Dritter*)?
      * Speichern eines `ticket_emails`-Datensatzes mit `direction = INBOUND` und Verknüpfung zur vorherigen `in_reply_to` Message-ID.
      * Einfügen des Kommentars mit formatierter Kennzeichnung:
        * Bei Melder: `"[E-Mail-Antwort von Melder: {$email->fromEmail}]\n\n{$body}"`
        * Bei Drittem: `"[E-Mail-Antwort von externem Dritten: {$email->fromEmail}]\n\n{$body}"`
      * **Absendernamen-Attribution im Verlauf:** Weicht die eingehende E-Mail-Adresse von der Melder-Adresse des Tickets ab, wird der Verlaufseintrag im Kopf nicht mit dem Namen des Melders versehen, sondern mit dem tatsächlichen Absendernamen (`sender_name`, Fallback: `sender_email`) sowie dem Status-Badge `Extern`.
      * Reaktivierungs-Logik:
        * Stand das Ticket auf `pending_customer` und die Antwort kommt vom Melder $\rightarrow$ Automatischer Wechsel auf `in_progress` (Netto-SLA läuft weiter).
        * Stand das Ticket auf `pending_vendor` und die Antwort kommt von der zuvor kontaktierten Lieferantenadresse $\rightarrow$ Automatischer Wechsel auf `in_progress`.
      * Speichern aller E-Mail-Dateianhänge im gesicherten Storage.
      * Feuert das Domain-Event `TicketEmailReceivedEvent`.

---

## 6. Controller, Views & API-Endpunkte

Gemäß **Architekturregel 4 & 8** (Trennung Web vs. API, CSRF-Schutz, Escaping via `e()`):

* **Web-Controller (`App\Controllers\TicketEmailController` oder `TicketController`):**
  * `POST /tickets/{id}/email`
    * Parameter: `recipient_type` (`requester` oder `third_party`), `recipient_email`, `recipient_name`, `cc_emails`, `subject`, `body`, `transition_status`, `attachment`.
    * Prüft CSRF-Token und Berechtigung `ticket.email.send`.
    * Ruft `TicketEmailService::sendEmail()` auf.
    * Bei Erfolg: Redirect zurück auf `/tickets/{id}` mit Erfolgsmeldung (*„E-Mail erfolgreich versendet und im Verlauf protokolliert.“*).
* **View-Integration (`views/tickets/show.php`):**
  * Ergänzung der Ticket-Detailansicht um einen Reiter oder Button **„✉️ E-Mail verfassen“** neben *„Kommentar“* und *„Interne Notiz“*.
  * **Absender-Anzeige:** Fester Badge mit dem Absenderkonto des Service-Centers:
    * *„Absender: IT-Support <it-support@firma.de> (Service-Center: IT)“* (read-only, verhindert Verwechslungen).
  * **Empfänger-Steuerung:**
    * Radio-Buttons:
      1. `◉ Melder:` Max Mustermann `<max@beispiel.de>` (bereits vorausgewählt).
      2. `○ Externer Dritter / Lieferant:` Freitextfelder für E-Mail-Adresse und Name.
    * Optionales `CC:`-Feld für weitere Projekt- oder Team-Mailadressen.
  * **Betreffzeile:** Automatisch vorbefüllt mit `[{ticket_number}] {ticket_title}`.
  * **Statuswechsel-Option:** Checkbox / Dropdown:
    * *„Status nach Versand ändern auf: Warten auf Kunde (pending_customer)“* (bei Melder).
    * *„Status nach Versand ändern auf: Warten auf Lieferant (pending_vendor)“* (bei Drittem).
  * **Center-Signatur:** Automatische Vorschau der in `mail_center_profiles` hinterlegten Signatur.
  * **Anhang-Upload:** Upload-Feld für relevante Dokumente oder Fehlerbeschreibungen.
* **Verlaufs-Darstellung:**
  * E-Mail-Einträge im Ticketverlauf werden optisch durch ein Briefumschlag-Icon und klare Badges hervorgehoben:
    * `[Ausgehende E-Mail an: dell-support@dell.com]`
    * `[Eingehende E-Mail von: dell-support@dell.com]`
  * Vollständige Metadaten (Message-ID, In-Reply-To, CC) können per Klick aufklappbar eingesehen werden.

---

## 7. Abnahmekriterien & Testfälle

- [x] **Strikte Typisierung:** Alle neuen Klassen und Methoden nutzen `declare(strict_types=1);` und typisierte DTOs (`SendTicketEmailDto`).
- [x] **Absender-Zuweisung:** Ausgehende E-Mails nutzen ausschließlich das Postfach des Service-Centers des aktuellen Tickets (`mail_center_profiles` / `mail_accounts`).
- [x] **Empfänger-Flexibilität:** E-Mails können sowohl an den hinterlegten Melder als auch an beliebige dritte E-Mail-Adressen (Lieferanten, Partner) versendet werden.
- [x] **RFC-konformes Threading:** Jede gesendete E-Mail besitzt eine eindeutige Message-ID und enthält das Ticket-Tag `[INC-...]` bzw. `[SRQ-...]` im Betreff.
- [x] **Inbound-Matching & Verlauf:** Antworten auf gesendete E-Mails werden über `In-Reply-To`, `References` oder das Betreff-Tag automatisch dem richtigen Ticket zugeordnet und als Kommentar erfasst.
- [x] **Dateianhänge:** Sowohl beim Versand als auch beim Ingest von Antworten werden Dateianhänge über `AttachmentService` sicher außerhalb des Webroots gespeichert.
- [x] **SLA-Pausierung & Resume:** Bei Versand an Melder/Lieferant kann der Status auf `pending_customer` bzw. `pending_vendor` gesetzt werden; eingehende Antworten reaktivieren den Status auf `in_progress`.
- [x] **Revisionssicherheit:** Jeder Versand und jeder Ingest erzeugt atomar einen entsprechenden Eintrag im `audit_logs`.
- [x] **Unit- und Integrationstests:** Testen von `TicketEmailService`, `TicketEmailRepository`, Thread-Matching und Status-Übergängen unter `tests/`.
