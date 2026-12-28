# [F-118] Sicheres E-Mail-Thread-Matching, Mail-Auth-Prüfung & einheitliche Ingest-Quarantäne

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Incident Management, Service Request Management, Change Enablement, Service Desk, Information Security Management
* **Verwandte Features:** F-005, F-006, F-013, F-022, F-071, F-072, F-074

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Im Inbound-E-Mail-Gateway (`ImapIngestService`, `ChangeEmailService`, `ProcurementEmailService`) bestanden bislang zwei zentrale Sicherheitslücken im Thread-Matching (Sicherheitsanalyse H-01):
1. Bei **nicht-vertraulichen Service-Centern** reichte allein das Erraten einer sequenziellen Vorgangsnummer im Betreff (`INC-...`, `SRQ-...`, `CHG#...`, `APP#...`), damit beliebige unbeteiligte Dritte öffentliche Kommentare und Anhänge in fremde Vorgänge einschleusen, Tickets aus `PENDING_CUSTOMER` / `PENDING_VENDOR` / `RESOLVED` automatisch zurück auf `IN_PROGRESS` setzen oder Hersteller-SLA-Pausen in Beschaffungsakten aufheben konnten.
2. Bei **vertraulichen Service-Centern** wurde keine kryptografische Absenderprüfung (`Authentication-Results` / SPF / DKIM / DMARC) durchgeführt; `From:`-Spoofing blieb unerkannt und ein Treffer über `In-Reply-To`/`References` (`$matchedViaHeader`) umging in Change- und Beschaffungs-Mails die Teilnehmerprüfung vollständig. Zudem speicherten `mail_ingest_logs` bei unterdrückten/abgewiesenen Mails bislang keine Nachrichtentexte und keine Anhänge.

### User Stories
* **Als Security Officer / Administrator** möchte ich pro Postfach (`mail_accounts`) die Auswertung von `Authentication-Results` (`off`, `soft`, `strict`) inklusive vertrauenswürdiger `authserv-id` konfigurieren, damit gespoofte `From:`-Adressen sowohl bei bestehenden Threads als auch bei Ticket-Neueröffnungen abgefangen werden.
* **Als Bearbeiter (Ticket, Change, Beschaffung)** möchte ich, dass unbeteiligte Dritte bei nicht-vertraulichen Service-Centern ausschließlich als interne Notiz (`is_internal = 1`) ohne Status- oder SLA-Änderung und ohne KI-Textextraktion auf Dritt-Anhängen abgelegt werden, während verifizierte Teilnehmer und aktiv angeschriebene Thread-Kontakte regulär kommunizieren können.
* **Als Service-Center-Leitung / Mail-Administrator** möchte ich verdächtige, gespoofte oder bei vertraulichen Centern unautorisierte E-Mails inklusive Text und Anhängen in der einheitlichen Quarantäne unter `/admin/mail` prüfen und mit einem Klick in das Zielobjekt (Ticket, Change, Beschaffung) freigeben, als neues Ticket eröffnen oder verwerfen.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen Permission-Slugs eingeführt; alle Funktionen nutzen das gehärtete bestehende RBAC- und Scope-Modell:

| Rolle | Berechtigung / Sichtbarkeit | Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Volle Konfiguration der Mail-Auth-Modi, Aufbewahrungsfrist sowie Zugriff auf alle Quarantäne-Einträge | `mail.manage`, `mail_queue.manage` |
| **Teamlead (SC-Lead)** | Sichten, Freigeben und Verwerfen von Quarantäne-Mails der geführten Service-Center (inkl. Zielzuordnung zu Ticket/Change/Beschaffung) | `mail_monitor.view`, `mail_queue.manage` |
| **Agent** | Einsicht in interne Dritt-Notizen (`is_internal = 1`) und Dritt-Anhänge in Tickets, Changes & Beschaffungsakten | Bestehende Fachrechte (`ticket.work`, `change.view`, `procurement.gate.decide` etc.) |
| **Approver** | Wie fachliche Beteiligung; interne Dritt-Notizen bei Beschaffung nur mit Gate-/Prüfberechtigung | – |
| **Requester** | Sieht **keine** internen Dritt-Notizen und **keine** Dritt-Anhänge (`is_internal = 1`) in Ticket, Change oder Beschaffung (UI, Download & PDF) | – |
| **Revisor** | Strikt lesender Zugriff auf Mail-Monitor, Quarantäne-Protokolle und Audit-Trail | `mail_monitor.view`, `audit.view` |

---

## 3. Datenbank-Design & Migrationen

Die Schema-Erweiterungen erfolgen multi-DBMS-kompatibel (MySQL/MariaDB, PostgreSQL 14+, MS SQL Server 2017+) in [`database/migrations/099_secure_inbound_mail_threading_and_quarantine.sql`](../../database/migrations/099_secure_inbound_mail_threading_and_quarantine.sql) (synchron unter `mysql/`, `pgsql/`, `sqlsrv/`):

* **`mail_accounts`:** Neue Spalten `auth_check_mode VARCHAR(20) NOT NULL DEFAULT 'off'` (`off | soft | strict`) und `trusted_authserv_id VARCHAR(191) NULL DEFAULT NULL`.
* **`mail_ingest_logs`:** Erweiterung um `quarantine_status` (`pending | released | discarded | expired`), `quarantine_reason`, `matched_entity_type` (`ticket | change | app_procurement`), `matched_entity_id`, `matched_via` (`in_reply_to | references | subject_tag | new_ticket`), `auth_verification_status`, `quarantine_body_text`, `quarantine_from_name`, `quarantine_cc_emails`, `quarantine_expires_at`, `quarantine_purged_at` + Index `idx_mil_quarantine`.
* **`mail_quarantine_attachments` (neu):** Speichert validierte Quarantäne-Anhänge außerhalb von `public/` (`storage/mail_quarantine/`) mit FK auf `mail_ingest_logs(id)` (`ON DELETE CASCADE`), `original_filename`, `storage_filename`, `mime_type`, `file_size_bytes`, `sha256_hash`, `is_purged`, `created_at`.
* **`change_emails` / `app_procurement_emails` / `app_procurement_attachments`:** Neue Spalte `is_internal` (`TINYINT(1)` / `SMALLINT` / `BIT`, Default `0`) analog zu `ticket_comments`/`ticket_attachments` zur durchgängigen Maskierung interner Dritt-Kommunikation vor Antragstellern.
* **`system_settings`:** Initialwert `mail_quarantine_retention_days = '30'`.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3**:

* **Backed Enums (`App\Enums\*`):**
  * `App\Enums\MailAuthCheckMode` (`off`, `soft`, `strict`)
  * `App\Enums\MailQuarantineStatus` (`pending`, `released`, `discarded`, `expired`)
* **Models (`App\Models\*`):**
  * `MailAccount`: `authCheckMode`, `trustedAuthservId`
  * `MailIngestLog`: optionale Quarantäne- & Auth-Attribute
  * `MailQuarantineAttachment`: neues `readonly class` Model
  * `ChangeEmail`, `AppProcurementEmail`, `AppProcurementAttachment`: `isInternal`
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `EmailAuthEvaluationDto`: Ergebnis der RFC-8601-`Authentication-Results`-Auswertung (`status`, `dmarcResult`, `spfResult`, `dkimResult`, `authservId`, `detailNote`)
  * `InboundEmailDto`: optionales Multi-Value-Header-Array `headerLines` (`array<string, list<string>>`)
  * `AddTicketCommentDto`: optional `participantRole` (`requester` | `co_requester` | `staff` | `known_contact` | `third_party`) zur präzisen Auto-Resume-Steuerung
  * `SaveMailAccountDto`: `authCheckMode`, `trustedAuthservId`
  * `SaveGlobalMailSettingsDto`: `quarantineRetentionDays`
* **Repositories (`App\Repositories\*`):**
  * `MailAccountRepository`, `MailMonitorRepository`, `SlaRepository`, `TicketEmailRepository`, `ChangeEmailRepository`, `AppProcurementEmailRepository`, `AppProcurementRepository`

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Neuer Domain-Service [`App\Services\EmailAuthenticationService`](../../app/Services/EmailAuthenticationService.php):**
  * Wertet mehrere `Authentication-Results`-Header in Eingangsreihenfolge aus (Schutz vor eingeschleusten Fake-Headern), validiert optional die konfigurierte `trusted_authserv_id` und prüft DMARC/DKIM/SPF-Alignment gegen die Absender-Domain.
* **Erweiterte Services (`App\Services\*`):**
  * `ImapIngestService`: Multi-Header-Erhalt in IMAP & `MsGraphClientService`; einheitliche Teilnehmerklassifikation (inkl. To/CC-Empfänger aus `ticket_emails`); Quarantäne-Routing bei vertraulichen Centern, `In-Reply-To`-Umgehungsversuch, `strict`-Auth-Fail/-Missing oder VIP-/Benutzer-Spoofing bei Neueröffnungen; interne Dritt-Notizen (`isInternal: true`) bei nicht-vertraulichen Centern.
  * `TicketService::addComment()`: Auto-Resume für `PENDING_CUSTOMER` & `RESOLVED` ausschließlich für verifizierte Melder/Mitmelder; `PENDING_VENDOR`-Resume zusätzlich für aktiv angeschriebene Thread-Kontakte (`known_contact`); interne Dritt-Notizen lösen weder Statuswechsel noch Melder-E-Mails aus.
  * `ChangeEmailService` & `ProcurementEmailService`: Vereinheitlichtes Teilnehmer-Matching ohne `$matchedViaHeader`-Bypass bei vertraulichen Centern, Fail-Closed im `catch`-Block, `is_internal = 1` bei unbekannten Dritten, Verzicht auf KI-Textextraktion und Verzicht auf `resumeVendorWaitPauses()` bei Dritten sowie Ausfilterung interner Dritt-Mails in `AppProcurementController` & `AppProcurementPdfService`.
  * `MailMonitorService`: Quarantäne-Freigabe für Ticket, Change und Beschaffung (inkl. Übernahme von Text-Body und Quarantäne-Anhängen), explizites Verwerfen (`discardQuarantineMail()`) sowie automatische Aufbewahrungs-Bereinigung (`purgeExpiredQuarantine()`), eingebunden in `cron_mail_ingest.php` und `cron_gdpr_cleanup.php`.

---

## 6. Controller, Views & API-Endpunkte

* **Web-Controller & Views:**
  * `MailAccountController` / `views/admin/mail_accounts/form.php`: Konfiguration von `auth_check_mode` und `trusted_authserv_id`.
  * `MailAdministrationController` / `views/admin/mail/index.php`: Konfiguration von `quarantine_retention_days`, Quarantäne-Badge/-Filter im Subtab Ingest & Mail-Details-Vorschau.
  * `AppProcurementController`: Filterung von `isInternal`-E-Mails und -Anhängen für Antragsteller in Detailansicht, Download und Dossier-PDF.
* **API-Endpunkte (`MailMonitorApiController`):**
  * `POST /api/admin/mail/ingest/{id}/reprocess`: Unterstützung von Zielmodus (`auto_target` an erkannten Vorgang vs. neues Incident-Ticket), Übernahme von Quarantäne-Body und -Anhängen.
  * `POST /api/admin/mail/ingest/{id}/discard`: Explizites Verwerfen & physisches Löschen von Quarantäne-Payload/-Anhängen mit Audit-Log.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

- [x] **Fail-Closed Auth & RBAC:** Vertraulichkeits-`catch`-Blöcke und `Authentication-Results`-Prüfung im `strict`-Modus arbeiten strikt fail-closed; Quarantäne-Zugriff unterliegt `mail_queue.manage` + SC-Lead-Mandat.
- [x] **Anti-Spoofing & Isolierung:** Mehrwertige Header-Auswertung mit `authserv-id`-Anker; kein `$matchedViaHeader`-Bypass; interne Dritt-Notizen & -Anhänge sind für Antragsteller vollständig verborgen und von KI-Textextraktion ausgenommen.
- [x] **Upload-/Quarantäne-Sicherheit:** Quarantäne-Anhänge werden per `finfo`-Allowlist und 10-MB-Limit validiert, UUID-basiert unterhalb `storage/mail_quarantine/` (`0750`/`0640`) abgelegt, mit `realpath()`-Containment geschützt und nach Ablauf der Aufbewahrungsfrist physisch bereinigt.

---

## 8. Abnahmekriterien & Testfälle

- [x] Unit- & Integrationstests für `EmailAuthenticationService` (Multi-Header, `authserv-id`, Alignment, `off`/`soft`/`strict`).
- [x] Tests für `ImapIngestService`, `TicketService`, `ChangeEmailService`, `ProcurementEmailService` und `MailMonitorService` (Dritt-Isolation, Auto-Resume-Grenzen, Quarantäne-Freigabe, Verwerfen & Retention-Purge).
- [x] `php bin/verify_docs.php` und `php bin/test.php` ohne Fehler bestanden.
