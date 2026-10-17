# [F-005] Microsoft Graph & Multi-Account E-Mail-Integration (Ingest & Versand via WebGUI)

* **Status:** ✅ Implementiert
* **ITIL v4 Practice:** Service Desk, Incident Management, Service Request Fulfillment, Information Security Management
* **Verwandte Features:** [`F-002 (Multi-Service-Center)`](002-service-centers-esm.md), [`F-003 (LDAP/LDAPS-Integration)`](003-ldap-integration-webgui.md), [`F-004 (Benutzer- & Rollenverwaltung)`](004-user-role-permission-management.md)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Aktuell bindet ServiceAnker den E-Mail-Kanal statisch über eine einzige `.env`-Konfiguration für klassisches **IMAP** (`ImapIngestService`) und **SMTP** (`SmtpQueueService`) ein. In modernen Unternehmens- und Behördenumgebungen (insbesondere mit **Microsoft 365 / Exchange Online**) stößt dieser Ansatz auf gravierende Hürden:
1. **Abschaltung von Basic Authentication:** Microsoft hat die klassische Benutzername/Passwort-Authentifizierung für IMAP und SMTP in Exchange Online aus Sicherheitsgründen abgekündigt. Der empfohlene und revisionssichere Enterprise-Standard ist die **Microsoft Graph REST API** über **OAuth 2.0 (Entra ID / Azure AD Client Credentials Flow)**.
2. **Mehrere E-Mail-Postfächer für verschiedene Service-Center (F-002):** Im Rahmen des Enterprise Service Managements verfügt jedes Service-Center über eigene Funktionspostfächer (z. B. `it-support@firma.de` $\rightarrow$ *IT*, `hr-service@firma.de` $\rightarrow$ *Personalwesen/HR*, `facility@firma.de` $\rightarrow$ *Organisation*).
3. **Konfiguration ohne Server-Eingriff:** Administratoren sollen Postfächer, Microsoft-Entra-App-Registrierungen (Tenant-ID, Client-ID, Client-Secret) sowie klassische IMAP/SMTP-Konten direkt in der **WebGUI** einrichten, testen und einem Ziel-Service-Center zuordnen können.

Mit **F-005** erhält ServiceAnker eine **mandanten- und postfachfähige E-Mail-Integrationsschicht** mit nativer Unterstützung für **Microsoft Graph API (`v1.0`)** sowie klassisches IMAP/SMTP:
* **Microsoft Graph Integration (OAuth 2.0 Client Credentials):** Abruf eingehender E-Mails inkl. Dateianhängen (`GET /v1.0/users/{mailbox}/mailFolders/{folder}/messages`) und asynchroner Versand ausgehender Benachrichtigungen (`POST /v1.0/users/{mailbox}/sendMail`) ohne Drittanbieter-SDKs rein über natives PHP (`ext-curl`) und strikt typisierte DTOs.
* **Multi-Mailbox & Service-Center-Routing:** Beliebig viele E-Mail-Konten (`mail_accounts`) können verwaltet und jeweils einem Standard-Service-Center (`target_service_center_id` aus **F-002**), einer Standard-Kategorie und einem Ticket-Typ zugeordnet werden.
* **Antworten unter der richtigen Absenderadresse:** Sendet ein Agent eine Antwort aus einem *HR*-Ticket, versendet die `mail_queue` die Nachricht automatisch über das dem HR-Service-Center zugeordnete Postfach (`hr-service@firma.de`).
* **Interaktive Diagnose- & Testwerkzeuge in der WebGUI:** *„OAuth2-Token & Graph-Zugriff testen“*, *„Postfach-Ordner prüfen“*, *„Test-E-Mail senden“* und *„Manuellen Ingest-Lauf starten“*.

```mermaid
flowchart TD
    subgraph M365["Microsoft 365 / Entra ID (Azure AD)"]
        Entra["OAuth 2.0 Token Endpoint<br/>(login.microsoftonline.com)"]
        GraphIn["MS Graph Mail API (Ingest)<br/>/v1.0/users/{mail}/mailFolders/inbox/messages"]
        GraphOut["MS Graph Mail API (Send)<br/>/v1.0/users/{mail}/sendMail"]
    end

    subgraph Legacy["Klassische Mailserver (Optional)"]
        IMAP["IMAP(S) / SMTP(S) Server"]
    end

    subgraph ServiceAnker["ServiceAnker Backend & CLI-Worker"]
        AdminUI["Admin-WebGUI (/admin/mail-accounts)<br/>- MS Graph & IMAP/SMTP Konten<br/>- Service-Center-Zuweisung (IT, HR, Orga)<br/>- Live-Verbindungs- & Versandtest"]
        MailAccountSvc["MailAccountService & MsGraphClientService<br/>(AES-256-GCM Secret-Verschlüsselung & Token-Cache)"]
        IngestWorker["CLI: cron_mail_ingest.php<br/>(ImapIngestService + MsGraphIngestService)"]
        QueueWorker["CLI: cron_mail_queue.php<br/>(SmtpQueueService + MsGraphSendService)"]
        TicketSvc["TicketService & Loop-Protection<br/>- Thread-Matching ([INC-...], In-Reply-To)<br/>- Ziel-Service-Center Routing"]
    end

    AdminUI -->|"Konfiguration & Live-Test"| MailAccountSvc
    MailAccountSvc <-->|"OAuth 2.0 Client Credentials"| Entra
    IngestWorker -->|"Pollt aktive Graph-Postfächer"| GraphIn
    IngestWorker -->|"Pollt aktive IMAP-Postfächer"| IMAP
    IngestWorker -->|"InboundEmailDto"| TicketSvc
    QueueWorker -->|"Versand über Postfach des Service-Centers"| GraphOut
    QueueWorker -->|"Fallback / SMTP-Konto"| IMAP
```

### User Stories
* **Als Administrator** möchte ich in der WebGUI unter `/admin/mail-accounts` ein oder mehrere E-Mail-Postfächer anlegen und dabei zwischen **Microsoft Graph (OAuth 2.0)** und **Klassisch (IMAP / SMTP)** wählen können.
* **Als Administrator** möchte ich für ein Microsoft-Graph-Postfach die `Tenant-ID`, `Client-ID`, das `Client-Secret` sowie die Postfach-Adresse (User Principal Name / Shared Mailbox, z. B. `servicedesk@firma.de`) hinterlegen und das Secret verschlüsselt speichern lassen.
* **Als Administrator** möchte ich jedem eingebundenen Postfach ein **Ziel-Service-Center** (z. B. `it-support@...` $\rightarrow$ *IT*, `personal@...` $\rightarrow$ *HR*) zuordnen können, damit eingehende E-Mails automatisch im richtigen Fachbereich landen.
* **Als Administrator** möchte ich direkt in der WebGUI per Klick prüfen können, ob der OAuth2-Token-Abruf gegen Entra ID funktioniert, ob die Berechtigungen (`Mail.ReadWrite`, `Mail.Send`) für das Postfach vorliegen und eine Test-E-Mail versenden.
* **Als Requester** möchte ich eine E-Mail (inkl. PDF-/Bild-Anhängen) an eine Service-Adresse senden können und eine automatische Eingangsbestätigung von genau dieser Adresse erhalten.
* **Als Revisor** möchte ich im Audit-Trail (`audit_logs`) und im Ingest-Protokoll (`mail_ingest_logs`) jederzeit nachvollziehen können, wer ein E-Mail-Konto angelegt oder geändert hat und über welches Postfach eine Nachricht importiert oder versendet wurde.

---

## 2. Rollen & Berechtigungen (RBAC)

Welche Systemrollen (`App\Enums\UserRole`) und feingranularen Berechtigungen (`permissions.slug`) sind betroffen?

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: E-Mail-Konten (MS Graph / IMAP / SMTP) anlegen, bearbeiten, Secrets rotieren, Verbindungstests & Ingest auslösen. | `mail_account.manage` |
| **Teamlead** | Sieht in seiner Service-Center-Übersicht, welche E-Mail-Adresse dem eigenen Service-Center zugeordnet ist (kein Zugriff auf Secrets). | – |
| **Agent** | Arbeitet transparent mit aus E-Mails erzeugten Tickets und Kommentaren; Antworten werden automatisch über das Center-Postfach versendet. | – |
| **Approver** | Erhält Freigabe-Benachrichtigungen über das konfigurierte Postfach. | – |
| **Requester** | Kann Tickets und Antworten per E-Mail an die eingebundenen Postfächer senden. | – |
| **Revisor** | Revisionssicherer Lesezugriff auf alle eingerichteten E-Mail-Konten (ohne Client-Secrets/Passwörter) sowie auf das Ingest- und Audit-Protokoll. | `mail_account.view` |

---

## 3. Datenbank-Design & Migrationen

Gemäß **Architekturregel 5 & 6** (3NF, InnoDB, `utf8mb4_unicode_ci`, strikte Foreign Keys, UTC-Zeitstempel).
Geheime Zugangsdaten (`client_secret_encrypted`, `password_encrypted`, gecachte OAuth-Access-Tokens) werden analog zu **F-003 (LDAP)** mit **AES-256-GCM** über den App-Encryption-Key verschlüsselt gespeichert.

```sql
-- ============================================================================
-- Geplante Migration: database/migrations/010_create_mail_accounts_ms_graph.sql
-- Beschreibung: Multi-Account E-Mail-Integration (Microsoft Graph API & IMAP/SMTP)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Tabelle: mail_accounts (Konfigurierte E-Mail-Postfächer für Ingest & Versand)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `mail_accounts` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(120) NOT NULL COMMENT 'Anzeigename, z.B. IT-Helpdesk M365 oder HR Shared Mailbox',
    `email_address` VARCHAR(191) NOT NULL UNIQUE COMMENT 'Primäre E-Mail-Adresse / UPN des Postfachs',
    `from_name` VARCHAR(150) NOT NULL DEFAULT 'ServiceAnker Service Desk' COMMENT 'Anzeigename bei ausgehenden E-Mails',
    `provider_type` VARCHAR(30) NOT NULL DEFAULT 'ms_graph' COMMENT 'Backed Enum MailProviderType: ms_graph, imap_smtp',
    `target_service_center_id` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Ziel-Service-Center für neue E-Mail-Tickets (FK service_centers)',
    `default_category` VARCHAR(100) NOT NULL DEFAULT 'E-Mail & Kommunikation' COMMENT 'Standard-Kategorie für neu erzeugte Tickets',
    
    -- Microsoft Graph (OAuth 2.0 Client Credentials Flow)
    `tenant_id` VARCHAR(100) NULL COMMENT 'Microsoft Entra ID (Azure AD) Directory / Tenant ID',
    `client_id` VARCHAR(100) NULL COMMENT 'Application (Client) ID der Entra App-Registrierung',
    `client_secret_encrypted` TEXT NULL COMMENT 'AES-256-GCM verschlüsseltes Client Secret',
    `graph_mailbox_upn` VARCHAR(191) NULL COMMENT 'Abweichender UPN oder Object-ID der Shared Mailbox (Standard: email_address)',
    `graph_folder` VARCHAR(100) NOT NULL DEFAULT 'Inbox' COMMENT 'Abzurufender Mail-Ordner in MS Graph (z.B. Inbox)',
    `graph_post_action` VARCHAR(30) NOT NULL DEFAULT 'mark_read' COMMENT 'Backed Enum MailPostProcessAction: mark_read, move_to_archive, delete',
    `graph_archive_folder` VARCHAR(100) NULL DEFAULT 'Archive' COMMENT 'Zielordner falls graph_post_action = move_to_archive',
    `cached_access_token_encrypted` TEXT NULL COMMENT 'Optional gecachtes OAuth2 Bearer Token (AES-256-GCM)',
    `token_expires_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Ablaufzeitpunkt des gecachten Bearer Tokens in UTC',

    -- Klassisches IMAP / SMTP (Alternative zu MS Graph)
    `imap_host` VARCHAR(191) NULL,
    `imap_port` INT UNSIGNED NULL DEFAULT 993,
    `imap_encryption` VARCHAR(20) NULL DEFAULT 'ssl' COMMENT 'ssl, starttls, none',
    `imap_username` VARCHAR(191) NULL,
    `imap_password_encrypted` TEXT NULL COMMENT 'AES-256-GCM verschlüsseltes IMAP-Passwort',
    `smtp_host` VARCHAR(191) NULL,
    `smtp_port` INT UNSIGNED NULL DEFAULT 587,
    `smtp_encryption` VARCHAR(20) NULL DEFAULT 'starttls' COMMENT 'ssl, starttls, none',
    `smtp_username` VARCHAR(191) NULL,
    `smtp_password_encrypted` TEXT NULL COMMENT 'AES-256-GCM verschlüsseltes SMTP-Passwort',

    -- Steuerung & Betriebsstatus
    `is_ingest_enabled` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Eingehende Mails abrufen',
    `is_outbound_enabled` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Für ausgehende Benachrichtigungen nutzen',
    `is_default_outbound` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Systemweiter Fallback-Absender',
    `import_attachments` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Dateianhänge sicher außerhalb von public/ speichern',
    `last_polled_at` TIMESTAMP NULL DEFAULT NULL,
    `last_poll_status` VARCHAR(30) NULL COMMENT 'success, warning, failed',
    `last_poll_message` TEXT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_mail_acc_ingest` (`is_ingest_enabled`, `provider_type`),
    INDEX `idx_mail_acc_sc` (`target_service_center_id`, `is_outbound_enabled`),
    CONSTRAINT `fk_mail_acc_sc` FOREIGN KEY (`target_service_center_id`) REFERENCES `service_centers` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Erweiterung: mail_queue (Verknüpfung mit dem absendenden Mail-Account)
-- ----------------------------------------------------------------------------
ALTER TABLE `mail_queue`
    ADD COLUMN `mail_account_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Optionales Absender-Postfach (FK mail_accounts.id)' AFTER `ticket_id`,
    ADD INDEX `idx_mail_queue_account` (`mail_account_id`),
    ADD CONSTRAINT `fk_mail_queue_account` FOREIGN KEY (`mail_account_id`) REFERENCES `mail_accounts` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

-- ----------------------------------------------------------------------------
-- 3. Erweiterung: mail_ingest_logs (Nachvollziehbarkeit des Eingangs-Postfachs)
-- ----------------------------------------------------------------------------
ALTER TABLE `mail_ingest_logs`
    ADD COLUMN `mail_account_id` INT UNSIGNED NULL DEFAULT NULL COMMENT 'Empfangendes Postfach (FK mail_accounts.id)' AFTER `id`,
    ADD INDEX `idx_ingest_account` (`mail_account_id`),
    ADD CONSTRAINT `fk_ingest_mail_account` FOREIGN KEY (`mail_account_id`) REFERENCES `mail_accounts` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

-- ----------------------------------------------------------------------------
-- 4. RBAC-Berechtigungen für E-Mail- & MS-Graph-Integration
-- ----------------------------------------------------------------------------
INSERT INTO `permissions` (`slug`, `module`, `description`)
VALUES
    ('mail_account.manage', 'admin', 'E-Mail-Postfächer (Microsoft Graph & IMAP/SMTP) anlegen, bearbeiten und testen'),
    ('mail_account.view',   'audit', 'Revisionssicherer Lesezugriff auf E-Mail-Postfächer und Ingest-Status')
ON DUPLICATE KEY UPDATE
    `module` = VALUES(`module`),
    `description` = VALUES(`description`);

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`slug` IN ('mail_account.manage', 'mail_account.view');

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'revisor' AND p.`slug` = 'mail_account.view';

SET FOREIGN_KEY_CHECKS = 1;
```

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, keine losen Arrays, reine Models ohne SQL):

* **Backed Enums (`App\Enums\*`):**
  * `App\Enums\MailProviderType`:
    * `MS_GRAPH = 'ms_graph'` (Microsoft Graph REST API v1.0 via OAuth 2.0 Client Credentials)
    * `IMAP_SMTP = 'imap_smtp'` (Klassisches IMAP/SMTP Konto)
  * `App\Enums\MailPostProcessAction`:
    * `MARK_READ = 'mark_read'` (Setzt `isRead = true` in MS Graph bzw. `\Seen` in IMAP)
    * `MOVE_TO_ARCHIVE = 'move_to_archive'` (Verschiebt verarbeitete Mail in Archiv-Ordner)
    * `DELETE = 'delete'` (Löscht die Mail nach erfolgreichem Ticket-Import aus dem Postfach)
  * `App\Enums\MailSyncStatus`:
    * `SUCCESS = 'success'`, `WARNING = 'warning'`, `FAILED = 'failed'`

* **Models (`App\Models\*`):**
  * `App\Models\MailAccount`: Immutable Entität (`readonly class`) aller Postfach-Konfigurationsdaten (ohne Klartext-Secrets in Views/Logs).

* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `SaveMailAccountDto`: Typisierte Eingabedaten zum Anlegen oder Aktualisieren eines MS-Graph- oder IMAP/SMTP-Kontos.
  * `TestMsGraphConnectionDto`: Parameter für den Live-Verbindungstest (`tenantId`, `clientId`, `clientSecret` bzw. `accountId`, `mailboxUpn`).
  * `MsGraphTokenResponseDto`: Gekapselte OAuth2-Antwort (`accessToken`, `expiresInSeconds`, `expiresAtUtc`).
  * `InboundEmailAttachmentDto`: Typisierter Dateianhang aus MS Graph (`fileName`, `mimeType`, `contentBytes`, `sizeBytes`, `isInline`).
  * Erweiterung von `InboundEmailDto`:
    * `?int $mailAccountId`
    * `?int $targetServiceCenterId`
    * `string $defaultCategory`
    * `list<InboundEmailAttachmentDto> $attachments`

* **Repositories (`App\Repositories\*`):**
  * `App\Repositories\MailAccountRepository`:
    * `findById(int $id): ?MailAccount`
    * `findByEmail(string $email): ?MailAccount`
    * `findAll(): list<MailAccount>`
    * `findAllActiveForIngest(): list<MailAccount>`
    * `findOutboundAccountForServiceCenter(int $serviceCenterId): ?MailAccount`
    * `insert(SaveMailAccountDto $dto, ?string $encryptedClientSecret, ?string $encryptedImapPass, ?string $encryptedSmtpPass): int`
    * `update(int $id, SaveMailAccountDto $dto, ?string $encryptedClientSecret, ?string $encryptedImapPass, ?string $encryptedSmtpPass): void`
    * `updateCachedToken(int $id, string $encryptedToken, DateTimeImmutable $expiresAtUtc): void`
    * `updatePollStatus(int $id, MailSyncStatus $status, string $message, DateTimeImmutable $polledAtUtc): void`

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5, 6, 7 & 8**:

* **Betroffene / Neue Services (`App\Services\*`):**
  1. **`MsGraphClientService`:**
     * Kapselt die gesamte HTTP-Kommunikation mit Microsoft Entra ID und Microsoft Graph (`v1.0`):
       * **Token-Akquise & Caching:** Fordert über `POST https://login.microsoftonline.com/{tenant_id}/oauth2/v2.0/token` mit `grant_type=client_credentials` und `scope=https://graph.microsoft.com/.default` ein Bearer-Token an. Gültige Tokens werden bis 5 Minuten vor Ablauf verschlüsselt in `mail_accounts` gecacht, um Rate-Limits zu schonen.
       * **Nachrichten-Abruf:** Ruft ungelesene Nachrichten via `GET https://graph.microsoft.com/v1.0/users/{upn}/mailFolders/{folder}/messages?$filter=isRead eq false&$top=25&$select=id,internetMessageId,subject,from,body,bodyPreview,receivedDateTime,hasAttachments,internetMessageHeaders` ab.
       * **HTML-zu-Klartext-Konvertierung:** Falls eine E-Mail nur einen HTML-Body besitzt, wird dieser sicher und ohne XSS-Risiko in lesbaren Plaintext überführt.
       * **Anhang-Abruf & Security-by-Design (Regel 8):** Lädt Anhänge über `/messages/{id}/attachments`, prüft die tatsächlichen Magic-Bytes (`finfo_buffer`) gegen die Whitelist erlaubter MIME-Types und speichert sie außerhalb von `public/` unter einer zufälligen UUID.
       * **Post-Processing:** Markiert verarbeitete Nachrichten per `PATCH .../messages/{id}` (`{"isRead": true}`) als gelesen oder verschiebt sie via `POST .../messages/{id}/move` in das Archiv.
       * **Nachrichten-Versand:** Versendet ausgehende E-Mails aus der `mail_queue` über `POST https://graph.microsoft.com/v1.0/users/{upn}/sendMail` inklusive RFC-3834 Loop-Protection-Headern (`internetMessageHeaders`: `Auto-Submitted: auto-generated`, `X-Auto-Response-Suppress: All`) und Threading-Headern.
  2. **`MailAccountService`:**
     * Verwaltet das Anlegen, Aktualisieren, Aktivieren/Deaktivieren und Löschen von `mail_accounts`.
     * Verschlüsselt `client_secret` sowie IMAP/SMTP-Passwörter mittels AES-256-GCM.
     * Bietet Diagnose-Methoden (`testConnection()`, `sendTestEmail()`) für die Admin-WebGUI.
  3. **Erweiterung von `ImapIngestService` (bzw. vereinheitlichte Pipeline):**
     * `pollAllActiveMailboxes()` iteriert im CLI-Worker (`cli/cron_mail_ingest.php`) über alle aktiven `mail_accounts` (`MS_GRAPH` und `IMAP_SMTP`) sowie optional weiterhin über den `.env`-Fallback.
     * Jede abgerufene Nachricht wird in ein `InboundEmailDto` überführt und durchläuft **dieselbe bewährte Schutz- und Routing-Kette**:
       1. Idempotenz-Check anhand der `internetMessageId` (`mail_ingest_logs`).
       2. Loop-Protection (RFC 3834, `X-Auto-Response-Suppress`, eigene Postfach-Adressen aller `mail_accounts` werden als Eigen-Absender blockiert!).
       3. Rate-Limiting pro Absenderadresse.
       4. Thread-Matching über Ticket-Nummer (`[INC-YYYY-NNNNN]`) oder `In-Reply-To`/`References`.
       5. Bei neuem Ticket: Automatische Zuweisung an `mail_account.target_service_center_id` und `default_category`.
  4. **Erweiterung von `SmtpQueueService`:**
     * Prüft beim Abarbeiten eines `MailQueueItem`, ob dem Ticket-Service-Center ein aktives ausgehendes Postfach (`mail_accounts`) zugeordnet ist.
     * Ist das Konto vom Typ `MS_GRAPH`, erfolgt der Versand über `MsGraphClientService::sendMail()`. Ist es vom Typ `IMAP_SMTP`, werden die kontospezifischen SMTP-Daten genutzt; andernfalls greift der globale `.env`-SMTP-Fallback.

* **Atomare Transaktionen & Audit-Log (`AuditLogRepository`):**
  * Jede Konfigurationsänderung an einem E-Mail-Postfach wird in einer gemeinsamen Datenbank-Transaktion (`beginTransaction` $\rightarrow$ `commit`) mit einem Eintrag in `audit_logs` protokolliert:
    * `entity_type = 'mail_account'`
    * `action = 'created' | 'updated' | 'deleted' | 'status_toggled'`
    * **Wichtig:** `client_secret_encrypted` und Passwörter werden im Audit-Log niemals im Klartext oder Chiffretext protokolliert, sondern als `[REDACTED_SECRET]` maskiert.

---

## 6. Controller, Views & API-Endpunkte

Gemäß **Architekturregel 4 & 8** (Trennung Web vs. API, einheitliches JSON-Envelope, konsequentes Escaping via `e()`):

* **Web-Controller (`App\Controllers\Admin\MailAccountController`) & Views (`views/admin/mail_accounts/*`):**
  * `GET /admin/mail-accounts` – Übersicht aller eingerichteten E-Mail-Postfächer (MS Graph & IMAP/SMTP) mit Provider-Badge, zugeordnetem Service-Center, letztem Abrufzeitpunkt, Status-Ampel und Ingest-Statistik.
  * `GET /admin/mail-accounts/create` & `POST /admin/mail-accounts` – Formular zum Anlegen eines neuen Postfachs (Umschalter zwischen *Microsoft Graph OAuth 2.0* und *Klassisch IMAP/SMTP* inkl. Einrichtungs-Hilfe für Entra ID App-Berechtigungen `Mail.ReadWrite` & `Mail.Send`).
  * `GET /admin/mail-accounts/{id}/edit` & `POST /admin/mail-accounts/{id}` – Bearbeiten eines Postfachs (bestehende Secrets bleiben erhalten, wenn das Geheimnis-Feld leer gelassen wird).
  * `POST /admin/mail-accounts/{id}/toggle` – Schnelles Aktivieren/Deaktivieren des Ingests oder Versands.
* **API-Controller (`App\Controllers\Api\MailAccountApiController`) & Vanilla JS (`public/assets/js/admin-mail-accounts.js`):**
  * `POST /api/admin/mail-accounts/test-connection` – Prüft asynchron den OAuth2-Token-Erwerb gegen Microsoft Entra ID und liest testweise die Postfach-Metadaten (`/v1.0/users/{upn}/mailFolders/Inbox` inkl. `unreadItemCount`) aus; gibt das einheitliche JSON-Envelope zurück.
  * `POST /api/admin/mail-accounts/{id}/send-test` – Versendet eine Diagnose-E-Mail über Microsoft Graph bzw. SMTP an eine vom Admin angegebene Empfängeradresse.
  * `POST /api/admin/mail-accounts/{id}/poll-now` – Stößt einen sofortigen, gelockten Ingest-Durchlauf für dieses Postfach aus der WebGUI an.

---

## 7. Abnahmekriterien & Testfälle

- [ ] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen PHP-Klassen (`MsGraphClientService`, `MailAccountService`, Models, DTOs, Repositories, Controller).
- [ ] Keine Superglobals außerhalb der Controller-Schicht; vollständige Entkopplung der Systemzeit über `ClockInterface` (für deterministische OAuth2-Token-Expiry-Tests).
- [ ] Client-Secrets und Passwörter werden mit AES-256-GCM verschlüsselt in der Datenbank abgelegt und niemals im Klartext in Views, API-Responses oder `audit_logs` ausgegeben.
- [ ] Jede Änderung an einem `MailAccount` erzeugt atomar innerhalb derselben Transaktion einen Eintrag im `AuditLogRepository` (schlägt das Audit-Log fehl, greift `rollBack()`).
- [ ] Mehrere Postfächer (z. B. `it@...`, `hr@...`, `orga@...`) können parallel per Microsoft Graph abgefragt werden und routen neue Tickets zuverlässig in ihr jeweiliges Ziel-Service-Center (`target_service_center_id`).
- [ ] Alle in `mail_accounts` hinterlegten eigenen E-Mail-Adressen werden automatisch in die Loop-Protection aufgenommen, sodass sich ServiceAnker niemals selbst E-Mail-Schleifen schicken kann.
- [ ] Dateianhänge aus Microsoft Graph werden per Magic-Bytes (`finfo`) validiert und außerhalb von `public/` gespeichert.
- [ ] Unit- und Integrationstests unter `tests/` (inkl. Mock-Transport für Microsoft Graph OAuth2 & Mail-Endpunkte) laufen vollständig grün.
