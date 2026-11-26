# [F-065] Entkopplung der E-Mail-Verarbeitung vom Modul Ticketing

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Architecture Management, Service Configuration Management, Continual Improvement
* **Verwandte Features:** F-005, F-006, F-035, F-036, F-038, F-054, F-060

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Der ausgehende E-Mail-Versand in ServiceAnker (`SmtpQueueService`, `cli/cron_mail_queue.php`, `mail_queue`) wird modulübergreifend von zahlreichen Fachbereichen genutzt – u. a. Anwendungsbeschaffung (`app_procurement`), Vertragsmanagement (`contract_and_license_management`), Statuspage (`status_page`), Change Management (`change_management`), Genehmigungen sowie Sicherheits-E-Mails (Passwort-Reset).

Bisher war der Navigationspunkt **Administration → E-Mail** (`/admin/mail`) in `NavigationService` an das Modul `ticketing` gekoppelt. Bei deaktiviertem Ticketing verschwand die gesamte E-Mail-Administration (Postfächer, Ausgangs-Warteschlange, Testversand, globale Absender-Einstellungen) aus der Navigation. Gleichzeitig waren manuelle Ingest-Aktionen (`pollNow`, `reprocessIngest`) serverseitig noch nicht gegen ein deaktiviertes Ticketing-Modul abgesichert, und unter **Mein Profil → Benachrichtigungen** (`/profile/notifications`) wurden Ereignisse deaktivierter Module weiterhin angezeigt.

### User Stories
* **Als Administrator** möchte ich die E-Mail-Administration (`/admin/mail` und `/admin/mail-accounts`) auch bei deaktiviertem Modul `ticketing` über die Navigation erreichen können, damit ich SMTP-/Graph-Konten, Ausgangs-Warteschlange und globale Absender für alle anderen Module verwalten kann.
* **Als Administrator / Revisor** möchte ich bei deaktiviertem Modul `ticketing` historische Ingest-Protokolle weiterhin einsehen können, während sowohl der automatische als auch der manuelle E-Mail-Ingest (`pollNow`, `reprocessIngest`) serverseitig zuverlässig blockiert und im UI klar als pausiert gekennzeichnet sind.
* **Als Endanwender / Bearbeiter** möchte ich unter `/profile/notifications` nur E-Mail-Benachrichtigungs-Kategorien aktiver Module sehen, ohne dass meine gespeicherten Präferenzen für vorübergehend deaktivierte Module verloren gehen.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen Permission-Slugs eingeführt; bestehende E-Mail-Berechtigungen wirken künftig unabhängig vom Status des Moduls `ticketing`:

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf `/admin/mail` & `/admin/mail-accounts` unabhängig vom Modul `ticketing`; Ingest-Aktionen nur bei aktivem `ticketing` | – |
| **Teamlead** | Zugriff auf Mail-Administration gemäß zugewiesener Mail-Berechtigungen unabhängig von `ticketing` | – |
| **Agent** | Persönliche Benachrichtigungs-Präferenzen gefiltert nach aktiven Modulen | – |
| **Approver** | Persönliche Benachrichtigungs-Präferenzen gefiltert nach aktiven Modulen | – |
| **Requester** | Persönliche Benachrichtigungs-Präferenzen gefiltert nach aktiven Modulen | – |
| **Revisor** | Lesezugriff auf Mail-Monitor inkl. historischer Ingest-Protokolle auch bei deaktiviertem `ticketing` | – |

---

## 3. Datenbank-Design & Migrationen

Keine Datenbank-Migration erforderlich. Bestehende Tabellen (`mail_accounts`, `mail_center_profiles`, `mail_queue`, `mail_ingest_logs`, `user_notification_preferences`) bleiben unverändert.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, keine losen Arrays, reine Models ohne SQL):

* **Backed Enums (`App\Enums\*`):**
  * `SystemModule::TICKETING->description()`: Verweis auf E-Mail-Postfächer präzisiert auf den Ticket-bezogenen E-Mail-Ingest.
  * `NotificationEvent::requiredModule(): ?SystemModule`: Ordnet modulgebundene Benachrichtigungs-Ereignisse ihrem jeweiligen `SystemModule` zu (`TICKETING`, `CHANGE_MANAGEMENT`, `MAJOR_INCIDENTS`, `CONTRACT_AND_LICENSE_MANAGEMENT`, `APP_PROCUREMENT`; `null` für modulübergreifende Genehmigungen und Pflicht-Sicherheitsmails).
* **Models / DTOs / Repositories:**
  * Unverändert.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5, 6 & 7**:

* **Betroffene Services (`App\Services\*`):**
  * `NavigationService`: Entkoppelt `$canSeeMail` von `$ticketing` – der Menüpunkt **Administration → E-Mail** (`/admin/mail`) ist künftig modulunabhängige Kern-Infrastruktur (analog Benutzer, LDAP, SSO, Webhooks).
  * `ImapIngestService`: `pollAccount()` prüft ebenso wie `pollAllActiveMailboxes()`, ob `SystemModule::TICKETING` aktiv ist, und bricht andernfalls mit einer klaren `ValidationException` bzw. leeren Statistik ab.
  * `MailMonitorService`: `reprocessSuppressedMail()` prüft `SystemModule::TICKETING` und verhindert bei deaktiviertem Modul das Erzeugen oder Kommentieren von Tickets (`ValidationException`).
  * `NotificationPreferenceService`: Filtert in `getPreferencesForUser()` Ereignisse nach aktivem `requiredModule()`. Beim Speichern (`savePreferences()`) bleiben gespeicherte DB-Präferenzen für aktuell deaktivierte Module unverändert erhalten (kein stilles Überschreiben mit `false`).
* **Atomare Transaktionen & Audit-Log (`AuditLogRepository`):**
  * Unverändert; blockierte Ingest-/Reprocess-Aktionen schreiben keine Ticket- oder Audit-Änderungen.

---

## 6. Controller, Views & API-Endpunkte

Gemäß **Architekturregel 4 & 8** (Trennung Web vs. API, einheitliches JSON-Envelope, konsequentes Escaping via `e()`):

* **API-Controller (`App\Controllers\Api\*`):**
  * `POST /api/admin/mail-accounts/{id}/poll-now` (`MailAccountApiController::pollNow`): Gibt HTTP `422` mit verständlicher Meldung zurück, wenn `SystemModule::TICKETING` deaktiviert ist.
  * `POST /api/admin/mail/ingest/{id}/reprocess` (`MailMonitorApiController::reprocessIngest`): Gibt HTTP `422` zurück, wenn `SystemModule::TICKETING` deaktiviert ist.
* **Views (`views/*`):**
  * `views/admin/mail/index.php` & `views/admin/mail_accounts/index.php`: Warnbanner präzisiert (Ausgangsversand läuft weiter, nur Ticket-Ingest pausiert); Buttons **„Abrufen“** (`btn-poll-now`) und **„Als Ticket freigeben“** (`action-reprocess-ingest`) werden bei inaktivem `ticketing` mit `disabled` und erklärendem `title` versehen. Historische Ingest-Logs sowie die Tabs `center-profiles` und `settings` bleiben sichtbar und pflegbar.
* **Dokumentation:**
  * `docs/ADMIN_MANUAL.md` (Anwendungs-Basis) dokumentiert E-Mail als modulunabhängige Kern-Infrastruktur.
  * `docs/modules/admin/01_ticketing.md` grenzt klar den Ticketing-spezifischen E-Mail-Ingest ab.

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen geänderten PHP-Klassen.
- [x] `NavigationService` zeigt **Administration → E-Mail** auch bei deaktiviertem Modul `ticketing`.
- [x] `ImapIngestService::pollAccount()`, `MailAccountApiController::pollNow()` und `MailMonitorService::reprocessSuppressedMail()` blockieren bei deaktiviertem Modul `ticketing`.
- [x] `NotificationPreferenceService` blendet Events deaktivierter Module aus und erhält gespeicherte Präferenzen beim Speichern.
- [x] `php bin/verify_docs.php` und `php bin/test.php` laufen vollständig ohne Fehler durch.
