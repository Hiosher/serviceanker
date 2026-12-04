# [F-072] Bidirektionale E-Mail-Kommunikation in der Anwendungsbeschaffung (Hersteller-Dialog & APP#-Threading)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Supplier Management, Service Request Management, Portfolio Management, Information Security Management, Service Desk
* **Verwandte Features:** F-005, F-006, F-013, F-022, F-038, F-046, F-048, F-052, F-053, F-065, F-068, F-071

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Im Rahmen der Anwendungsbeschaffung (`APP#YYYY-MM-DD-XXXX`) stehen Fachprüfer (z. B. ISB, DSB, Enterprise Architecture, Einkauf, Betriebsrat) und Koordinatoren regelmäßig in direktem Austausch mit Software-Herstellern, Lieferanten oder externen Dienstleistern, um Angebote, TOMs, AVVs, Sicherheitszertifikate (ISO 27001, BSI C5) oder Architekturdetails nachzufordern.

Bislang musste diese Kommunikation außerhalb von ServiceAnker in regulären E-Mail-Clients geführt werden. Antworten und nachgereichte PDF-Unterlagen landeten verstreut in persönlichen Postfächern, gingen für Mitprüfer und Revision verloren und pausierten die Netto-Bearbeitungsfrist (SLA) während des Wartens auf den Hersteller nicht.

Mit **F-072** wird eine vollständige, revisionssichere, bidirektionale E-Mail-Kommunikation direkt in die Beschaffungsakte integriert – vollständig unabhängig vom Modul `ticketing`:
* Ausgehende E-Mails werden direkt aus `/app-procurement/{id}` über das konfigurierte Service-Center-Postfach versendet und automatisch mit `[APP#YYYY-MM-DD-XXXX]` sowie RFC-5322-Message-ID versehen.
* Eingehende Antworten werden über `ImapIngestService` (MS Graph & IMAP) anhand von `APP#YYYY-MM-DD-XXXX` im Betreff oder `In-Reply-To`/`References` automatisch der Beschaffungsakte zugeordnet.
* Eingehende Dateianhänge werden sicher außerhalb `public/` als Herstellerunterlagen (`app_procurement_attachments`, Kategorie `general`) inkl. SHA-256-Prüfsumme und automatischer Text-Extraktion für KI-Analysen abgelegt.
* Beim Versand kann optional die Netto-SLA-Uhr („Warten auf Hersteller“, `waiting_for_vendor`) pausiert werden; bei E-Mail-Eingang läuft sie automatisch weiter.

### User Stories
* **Als Fachprüfer (ISB / DSB / Einkauf / Architektur)** möchte ich direkt aus einer Beschaffungsakte eine E-Mail an den Hersteller senden (inkl. optionaler Zuordnung zu meinem Prüf-Gate und optionaler SLA-Pause), damit Rückfragen nachvollziehbar dokumentiert sind und die Wartezeit auf den Hersteller nicht zulasten meiner Bearbeitungsfrist geht.
* **Als Fachprüfer / Bearbeiter** möchte ich Antworten eines Herstellers (inkl. angehängter PDFs wie Angebote, TOMs oder AVV) automatisch über `[APP#YYYY-MM-DD-XXXX]` bzw. `In-Reply-To` in der Beschaffungsakte empfangen, per E-Mail darüber benachrichtigt werden und mit 1 Klick darauf *antworten* oder sie *weiterleiten* können.
* **Als Antragsteller** möchte ich die Hersteller-Kommunikation in meiner Beschaffungsakte transparent mitlesen können, ohne selbst unautorisiert externe Mails im Namen des Service-Centers auszulösen.
* **Als Administrator** möchte ich die E-Mail-Verarbeitung für Beschaffungen auch bei deaktiviertem Ticketing-Modul betreiben und die Benachrichtigungsvorlage für eingehende Beschaffungs-E-Mails unter `/admin/mail` anpassen können.
* **Als Revisor** möchte ich sowohl im Audit-Trail als auch als kompakte Übersichtstabelle im PDF-Compliance-Dossier nachvollziehen können, wann welche Herstellerkorrespondenz geführt wurde.

---

## 2. Rollen & Berechtigungen (RBAC)

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: E-Mails einsehen, senden, antworten, weiterleiten, Hersteller-SLA-Pause verwalten | `procurement.email.send` |
| **Teamlead** | E-Mails einsehen, senden, antworten, weiterleiten, Hersteller-SLA-Pause verwalten (alle Akten) | `procurement.email.send` |
| **Agent** | E-Mails einsehen, senden, antworten, weiterleiten für zugängliche Beschaffungsakten | `procurement.email.send` |
| **Approver** | E-Mails einsehen, senden, antworten, weiterleiten für zugewiesene/zugängliche Beschaffungsakten | `procurement.email.send` |
| **Requester** | Transparenter Lesezugriff auf alle E-Mails & Anhänge eigener Beschaffungsakten (kein Versand) | – |
| **Revisor** | Revisionssicherer Lesezugriff auf alle E-Mails, Audit-Trail & PDF-Dossier (kein Versand) | – |

---

## 3. Datenbank-Design & Migrationen

Migration **`071_add_procurement_email_communication.sql`** (synchron für `database/migrations/`, `mysql/`, `pgsql/` und `sqlsrv/` sowie `DatabaseMigrationService::TRANSFER_ORDER`):

* **Erweiterung `app_procurement_requests`:**
  * `vendor_contact_name VARCHAR(255) NULL`
  * `vendor_contact_email VARCHAR(255) NULL`
* **Neue Tabelle `app_procurement_emails`:**
  * `id`, `procurement_id` (FK → `app_procurement_requests.id`, `ON DELETE CASCADE`), `gate_instance_id` (FK → `app_procurement_gate_instances.id`, `ON DELETE SET NULL` bzw. `NO ACTION` in SQL Server wegen Multiple-Cascade-Path-Schutz), `direction` (`outbound` / `inbound`), `recipient_type` (`requester` / `third_party`), `action_type` (`compose` / `reply` / `forward` / `inbound`), `from_email`, `from_name`, `to_email`, `to_name`, `cc_emails`, `subject`, `body_text`, `message_id`, `in_reply_to`, `references_header`, `reply_to_email_id`, `sent_by_user_id` (FK → `users.id`), `mail_account_id` (FK → `mail_accounts.id`), `created_at` (`TIMESTAMP(3)` UTC).
  * Indizes auf `(procurement_id, created_at)`, `(message_id)`, `(gate_instance_id)`.
* **Erweiterung `app_procurement_attachments`:**
  * `procurement_email_id BIGINT UNSIGNED NULL` (Verknüpfung importierter E-Mail-Anhänge zur auslösenden E-Mail; `ON DELETE SET NULL` bzw. `NO ACTION` in SQL Server).
* **Permission-Seed:**
  * Anlage von `procurement.email.send` in `permissions` und Zuweisung an `admin`, `teamlead`, `agent`, `approver` in `role_permissions` (idempotent).

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, keine losen Arrays, reine Models ohne SQL):

* **Backed Enums (`App\Enums\*`):**
  * `NotificationEvent::PROCUREMENT_EMAIL_RECEIVED = 'procurement.email_received'` (Kategorie `procurement`, Modul `SystemModule::APP_PROCUREMENT`).
  * `SystemEmailTemplate::PROCUREMENT_EMAIL_RECEIVED = 'procurement.email_received'` (inkl. Standard-Betreff, Textkörper und Platzhaltern).
* **Models (`App\Models\*`):**
  * `AppProcurementEmail` (neues readonly Domänenmodell für ausgehende & eingehende Beschaffungs-E-Mails).
  * `AppProcurementRequest`: erweitert um `vendorContactName` und `vendorContactEmail`.
  * `AppProcurementAttachment`: erweitert um `procurementEmailId`.
* **Data Transfer Objects (`App\DTOs\Procurement\*`, `readonly class`):**
  * `SendProcurementEmailDto` (`procurementId`, `actorUserId`, `toEmail`, `toName`, `ccEmails`, `subject`, `bodyText`, `recipientType`, `gateInstanceId`, `replyToEmailId`, `actionType`, `pauseSlaForVendor`, `ipAddress`, `userAgent`).
  * `CreateProcurementRequestDto` & `UpdateProcurementRequestDto`: erweitert um `vendorContactName` & `vendorContactEmail`.
* **Domain-Events (`App\Events\*`):**
  * `ProcurementEmailReceivedEvent`: transportiert `AppProcurementRequest`, `AppProcurementEmail`, optionales `AppProcurementGateInstance`, optionalen Parent-Absender (`parentSentByUserId`), Anzahl Anhänge und Zeitstempel.
* **Repositories (`App\Repositories\*`):**
  * `AppProcurementEmailRepository`: Persistenz und Abfragen für `app_procurement_emails` (inkl. Thread-Matching über `message_id`, Nachladen nach `procurement_id`).
  * `AppProcurementRepository`: Persistenz der Felder `vendor_contact_name`, `vendor_contact_email` sowie `procurement_email_id` bei Anhängen.
  * `AppProcurementSlaRepository`: Abfragen für offene `waiting_for_vendor`-Pausen (pro Vorgang und pro Gate).

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5, 6 & 7**:

* **Neue / Erweiterte Services (`App\Services\*`):**
  * `ProcurementEmailService`:
    * `sendEmail(SendProcurementEmailDto $dto)`: validiert Empfänger/CC/Text, prüft Aktenzugriff & Berechtigung `procurement.email.send` sowie Vertraulichkeitssperre, löst Absenderkontext über `MailCenterProfile` / `MailAccount` des Service-Centers auf, erzwingt `[APP#YYYY-MM-DD-XXXX]` im Betreff, erzeugt RFC-5322 `Message-ID` & `In-Reply-To`/`References`, persistiert `app_procurement_emails`, startet optional eine `waiting_for_vendor`-SLA-Pause, reiht Haupt- und CC-Empfänger in `mail_queue` ein und protokolliert atomar in `audit_logs` (`entity_type = 'app_procurement_request'`, `action = 'procurement.email.sent'`).
    * `ingestInboundReply(...)`: ordnet eingehende E-Mails per `APP#\d{4}-\d{2}-\d{2}-\d+` oder `In-Reply-To`/`References` zu (statusoffen inkl. `draft` und abgeschlossener Akten), schützt vertrauliche Service-Center über Thread-Header oder bekannte Kontakte/Herstelleradresse, speichert `app_procurement_emails` (inkl. Vererbung der `gate_instance_id` aus dem Thread), persistiert eingehende Dateianhänge über die gehärtete Upload-/Extraktions-Pipeline (`app_procurement_attachments`, Kategorie `general`), beendet ggf. offene `waiting_for_vendor`-SLA-Pausen automatisch, protokolliert atomar in `audit_logs` (`action = 'procurement.email.received'`) und feuert nach `commit()` das `ProcurementEmailReceivedEvent`.
  * `ImapIngestService`:
    * Prüft `SystemModule::APP_PROCUREMENT` vor dem Ticketing-Fallback (analog `CHANGE_MANAGEMENT` aus F-071) und erlaubt Postfach-Polling, sobald mindestens eines der Module `TICKETING`, `CHANGE_MANAGEMENT` oder `APP_PROCUREMENT` aktiv ist.
    * Erweitert `pollImapAccount()` um sichere MIME-Multipart-Extraktion von Textkörper und Dateianhängen (analog MS Graph).
    * Erkennt `APP#YYYY-MM-DD-XXXX` im Betreff und protokolliert im `mail_ingest_logs` mit `action_taken = 'commented_procurement'`.
  * `AppProcurementSlaService`:
    * `startVendorWaitPause(int $procurementId, ?int $gateInstanceId, ?int $actorUserId)` und `resumeVendorWaitPauses(int $procurementId, ?int $gateInstanceId = null, ?int $actorUserId = null)`: bucht Netto-Wartezeiten auf `total_sla_pause_minutes` (getrennt von `total_applicant_wait_minutes`) und verschiebt aktive Gate-Fristen um die Netto-Pausenzeit.
  * `QueueProcurementNotificationMailListener`:
    * Verarbeitet `ProcurementEmailReceivedEvent` unter Beachtung von `NotificationPreferenceService` und `EmailTemplateService` (F-038 / F-068). Bei Thread-Antwort werden ursprünglicher Absender + ggf. verknüpfte Gate-Prüfer benachrichtigt; ohne Thread-Bezug die aktuell offenen Gate-Prüfer (Fallback: Antragsteller).
  * `AppProcurementPdfService`:
    * Ergänzt das standardisierte Compliance-Dossier um ein kompaktes Kapitel **„E-Mail-Korrespondenz“** (Tabellenübersicht mit Datum, Richtung, Absender/Empfänger, Betreff, Gate, Anzahl Anhänge – ohne Volltexte).

---

## 6. Controller, Views & API-Endpunkte

Gemäß **Architekturregel 4 & 8** sowie [`docs/gui_guidelines.md`](../gui_guidelines.md):

* **Web-Controller (`App\Controllers\*`) & Routen (`app/Config/routes.php`):**
  * `AppProcurementController`:
    * `POST /app-procurement/{id}/emails/send` (geschützt via `auth`, `module:app_procurement`, `can:procurement.email.send`)
    * `POST /app-procurement/{id}/sla/resume-vendor-pause` (geschützt via `auth`, `module:app_procurement`, `can:procurement.email.send`)
    * `POST /app-procurement/{id}/vendor-contact` (optionales Nachpflegen von Hersteller-Ansprechpartner & E-Mail in der laufenden Akte durch berechtigte Bearbeiter)
    * Übergibt `$emails`, `$canSendEmail`, `$activeVendorPauses`, `$emailAttachmentsMap` und `$senderContext` an `views/procurement/show.php`.
* **Views (`views/*`) & ES6-Frontend (`public/assets/js/modules/`):**
  * `views/procurement/create.php` & `views/procurement/edit.php`: Optionale Eingabefelder `vendor_contact_name` und `vendor_contact_email`.
  * `views/procurement/show.php`:
    * Hersteller-Kontakt in der Beschaffungsakten-Seitenleiste (inkl. Schnellpflege für berechtigte Bearbeiter).
    * Neue Karte **„E-Mail-Kommunikation“** mit Konversationsverlauf, Richtungs-/Gate-Badges, importierten Anhängen (Download-Link), 1-Klick **„Antworten“** und **„Weiterleiten“**, Schnellauswahl (Hersteller / Antragsteller / Extern), CC, optionaler Gate-Zuordnung, optionaler SLA-Pause („Warten auf Hersteller“) und Button „Bearbeitungsfrist fortsetzen“ bei aktiver Hersteller-Pause.
  * `public/assets/js/modules/procurement_email.js`: ES6-Modul ohne Inline-JS für Empfänger-Schnellauswahl, Reply/Forward-Vorbefüllung (Zitat, `Re:`/`WG:` unter Erhalt von `[APP#...]`, `reply_to_email_id`, `action_type`, Kontext-Banner & Zurücksetzen).
  * `views/admin/mail/index.php` & `views/admin/mail_accounts/index.php`: Freigabe der Polling-Buttons und präzise Statushinweise bei aktivem `ticketing`, `change_management` oder `app_procurement`.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Keine `user_id = 1`- oder `ADMIN`-Fallbacks; Versand- und SLA-Fortsetzen-Routen erzwingen `auth`, `module:app_procurement`, `can:procurement.email.send` sowie `AppProcurementAccessService::canViewProcurement()`.
- [x] **Vertrauliche Service-Center & 4AP:** Eingehende Mails für Akten in vertraulichen Service-Centern werden nur bei gültigem Thread-Header (`In-Reply-To`/`References`) oder bekanntem Absender (bisheriger Thread-Teilnehmer, `vendor_contact_email`, Antragsteller) akzeptiert.
- [x] **SSRF, Secrets & Anti-Credential-Rebinding:** Keine neuen ausgehenden HTTP-Clients; Versand und Abruf nutzen ausschließlich bestehende gehärtete `SmtpQueueService`- und `ImapIngestService`-Infrastruktur.
- [x] **Uploads, Downloads & XSS:** Eingehende E-Mail-Anhänge durchlaufen zwingend die Endungs-Sperrliste, `finfo`-MIME-Prüfung, Größenbegrenzung und `0640`-Ablage außerhalb `public/`; alle View-Ausgaben sind via `e(...)` escaped, ohne Inline-Skripte/-Styles oder `#hex`-Werte.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen und geänderten PHP-Klassen.
- [x] Keine Superglobals außerhalb der Controller-Schicht.
- [x] Jede schreibende Änderung erzeugt atomar einen `audit_logs`-Eintrag (`procurement.email.sent`, `procurement.email.received`, `procurement.sla.vendor_pause_*`).
- [x] E-Mail-Versand, Inbound-Matching (`APP#YYYY-MM-DD-XXXX` & `In-Reply-To`/`References`), Anhang-Import (MS Graph & IMAP), Benachrichtigungen, SLA-Pause und PDF-Kapitel funktionieren auch bei deaktiviertem `ticketing`-Modul.
- [x] Alle SQL-Dialekte (`database/migrations/`, `mysql/`, `pgsql/`, `sqlsrv/`) sowie `DatabaseMigrationService::TRANSFER_ORDER` sind synchron und frei von Multiple-Cascade-Paths.
- [x] `php bin/verify_docs.php` (alle 12 Prüfungen) und `php bin/test.php` (0 Fehler) laufen erfolgreich durch.
