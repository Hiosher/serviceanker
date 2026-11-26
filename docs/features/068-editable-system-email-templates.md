# [F-068] Bearbeitbare System-E-Mail-Vorlagen in der E-Mail-Administration

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Service Desk, Incident Management, Service Request Management, Service Level Management, Continual Improvement
* **Verwandte Features:** F-005, F-006, F-008, F-009, F-038, F-048, F-053, F-065

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Automatisch versendete System-E-Mails in ServiceAnker (z. B. Ticket-Zuweisung `ticket.assigned`, Eingangsbestätigung `ticket.created`, Statusänderungen `ticket.status_changed`, SLA-Warnungen und -Brüche `sla.warning`/`sla.breached`, CSAT-Umfragen, Beschaffungs-Benachrichtigungen, Statusseiten-Entwarnungen und Kennwort-Reset) waren bislang fest im Quellcode hinterlegt. Organisationen mit unterschiedlichen Service-Centern, Corporate-Wording oder individuellen Eskalationshinweisen konnten Betreff, Textkörper und Versandstatus dieser Vorlagen nicht über die WebGUI anpassen.

### User Stories
* **Als Administrator** möchte ich alle aktivierten System-E-Mail-Vorlagen direkt in der E-Mail-Administration (`/admin/mail?tab=templates`) bearbeiten, aktivieren/deaktivieren und auf den Systemstandard zurücksetzen können, damit Betreff und Text exakt zur Unternehmenskommunikation passen.
* **Als Teamlead (mit `mail.manage`)** möchte ich für meine zugewiesenen Service-Center eigene Überschreibungen (Overrides) für Service-Center-fähige Benachrichtigungen pflegen können, während alle übrigen Vorlagen automatisch auf die globale Vorlage zurückfallen.
* **Als Administrator** möchte ich beim Bearbeiten einer Vorlage verfügbare Platzhalter und optionale Bedingungsblöcke (`{#key}...{/key}`) per Klick einfügen können, um Tippfehler zu vermeiden und optionale Abschnitte (z. B. Kommentar, Lösung, SLA-Pause) sauber darzustellen.
* **Als Sicherheitsverantwortlicher / Revisor** möchte ich, dass Pflicht-Sicherheitsmails (`auth.password_reset`) nicht deaktiviert werden können und jede Änderung an einer Vorlage revisionssicher im Audit-Log protokolliert wird.

---

## 2. Rollen & Berechtigungen (RBAC)

Es wird die bestehende Berechtigung `mail.manage` (inkl. Teamlead-Scoping auf eigene Service-Center und Read-Only-Einsicht für Revisoren) wiederverwendet; es sind keine neuen Permission-Slugs erforderlich.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf globale Systemvorlagen und alle Service-Center-Overrides (`mail.manage`) | – (bestehend: `mail.manage`) |
| **Teamlead** | Bearbeitung von Service-Center-Overrides für die eigenen Service-Center (sofern `mail.manage` zugewiesen); globale Vorlagen nur lesend | – (bestehend: `mail.manage`) |
| **Agent** | Kein Zugriff | – |
| **Approver** | Kein Zugriff | – |
| **Requester** | Kein Zugriff | – |
| **Revisor** | Nur Lesezugriff auf Vorlagenübersicht und Audit-Trail | – |

---

## 3. Datenbank-Design & Migrationen

Neue Multi-DBMS-Migration `066_add_email_notification_templates.sql` (synchron in `database/migrations/`, `pgsql/` und `sqlsrv/` sowie Ergänzung in `DatabaseMigrationService::TRANSFER_ORDER`):

```sql
CREATE TABLE IF NOT EXISTS `email_notification_templates` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `template_key` VARCHAR(64) NOT NULL,
    `service_center_id` INT UNSIGNED NULL DEFAULT NULL,
    `scope_key` VARCHAR(80) NOT NULL,
    `subject_template` VARCHAR(255) NOT NULL,
    `body_template` TEXT NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `updated_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    `updated_at` TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
    UNIQUE KEY `uq_email_tpl_scope_key` (`scope_key`),
    KEY `idx_email_tpl_key_sc` (`template_key`, `service_center_id`),
    CONSTRAINT `fk_email_tpl_sc` FOREIGN KEY (`service_center_id`) REFERENCES `service_centers`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_email_tpl_user` FOREIGN KEY (`updated_by_user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

*Hinweis zur Multi-DBMS-Portabilität:* `scope_key` (`global:<template_key>` bzw. `sc:<id>:<template_key>`) garantiert ein konsistentes `UNIQUE`-Verhalten ohne NULL-Sonderfälle über MySQL/MariaDB, PostgreSQL, MS SQL Server und SQLite. System-Defaults sind als Code-Definition im Enum `SystemEmailTemplate` hinterlegt; ein Reset löscht den DB-Datensatz und stellt den jeweiligen Fallback (Global bzw. Systemstandard) wieder her.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3**:

* **Backed Enums (`App\Enums\*`):**
  * `App\Enums\SystemEmailTemplate` – 16 Vorlagen-Schlüssel (`ticket.created`, `ticket.assigned`, `ticket.status_changed`, `ticket.transferred`, `ticket.csat_survey`, `sla.warning`, `sla.breached`, `procurement.gate_assigned`, `procurement.clarification_requested`, `procurement.clarification_answered`, `procurement.completed`, `procurement.completed_distribution`, `procurement.rejected`, `procurement.sla.escalation`, `broadcast.resolved`, `auth.password_reset`) inkl. Label, Kategorie, Modul-Zuordnung (`SystemModule`), Pflicht-Flag (`isMandatory`), Service-Center-Override-Flag, Default-Betreff/Text und Platzhalter-Metadaten.
* **Models (`App\Models\*`):**
  * `App\Models\EmailNotificationTemplate`
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `App\DTOs\SaveEmailNotificationTemplateDto`
  * `App\DTOs\RenderedEmailTemplateDto`
* **Repositories (`App\Repositories\*`):**
  * `App\Repositories\EmailNotificationTemplateRepository`

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

Gemäß **Architekturregel 3, 5, 6 & 7**:

* **Neue Services (`App\Services\*`):**
  * `App\Services\EmailTemplateService` – Auflösung (Service-Center-Override → Global → Systemstandard), Rendering von `{platzhalter}`, optionalen Blöcken `{#key}...{/key}` und `{signature}` (über `MailAdministrationService::resolveEffectiveSender`), Versandsteuerung (`shouldSend`) mit Pflicht-Schutz (`auth.password_reset`) sowie transaktionales Speichern/Zurücksetzen.
* **Angebundene Versand-Services & Listener:**
  * `QueueNotificationMailListener` (`ticket.created`, `ticket.assigned`, `ticket.status_changed`, `ticket.transferred`)
  * `SlaCalculatorService` (`sla.warning`, `sla.breached`)
  * `CsatService` (`ticket.csat_survey`)
  * `QueueProcurementNotificationMailListener` (`procurement.gate_assigned`, `procurement.clarification_requested`, `procurement.clarification_answered`, `procurement.completed`, `procurement.completed_distribution`, `procurement.rejected`)
  * `AppProcurementSlaService` (`procurement.sla.escalation`)
  * `AppProcurementService` (`procurement.completed_distribution`)
  * `StatusPageService` (`broadcast.resolved`)
  * `PasswordResetService` (`auth.password_reset`)
* **Atomare Transaktionen & Audit-Log (`AuditLogRepository`):**
  * `entity_type`: `email_notification_template`
  * `action`: `created`, `updated`, `reset`
  * Protokollierung von `old_values` und `new_values` innerhalb derselben Transaktion.

---

## 6. Controller, Views & API-Endpunkte

* **Web-Controller (`App\Controllers\Admin\MailAdministrationController`):**
  * `GET /admin/mail?tab=templates` – Vorlagenübersicht im neuen Reiter „Vorlagen“ (mit Modulfilter nach F-065 und Scope-Auswahl Global / Service-Center).
  * `GET /admin/mail/templates/{key}/edit` – Vorlagen-Editor inkl. klickbarer Platzhalter-Chips und Bedingungsblöcke.
  * `POST /admin/mail/templates/{key}` – Speichern einer Vorlage (Global oder Service-Center-Override).
  * `POST /admin/mail/templates/{key}/reset` – Zurücksetzen auf Systemstandard bzw. Entfernen eines Service-Center-Overrides.
* **Views (`views/admin/mail/`):**
  * Erweiterung von `views/admin/mail/index.php` um Tab „Vorlagen“.
  * Neue View `views/admin/mail/template_edit.php` (strikte Einhaltung von `docs/gui_guidelines.md`, kein Inline-JS/CSS).
* **Frontend-Modul (`public/assets/js/modules/admin_mail.js`):**
  * Klickbare Platzhalter-Chips zum Einfügen an der Cursor-Position im zuletzt fokussierten Feld (Betreff oder Textkörper).

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen PHP-Klassen.
- [x] Keine Superglobals außerhalb der Controller-Schicht.
- [x] Jede schreibende Änderung (Speichern, Zurücksetzen) erzeugt atomar einen `audit_logs`-Eintrag.
- [x] Multi-DBMS-Migrationen (`mysql`, `pgsql`, `sqlsrv`) sowie `DatabaseMigrationService::TRANSFER_ORDER` synchron.
- [x] Pflicht-Vorlage `auth.password_reset` lässt sich serverseitig nicht deaktivieren.
- [x] Service-Center-Override überschreibt Global; nach Reset greift wieder Global bzw. Systemstandard.
- [x] Bedingungsblöcke `{#key}...{/key}` blenden leere Abschnitte sauber aus und erhalten gefüllte Abschnitte.
- [x] Unit-Tests unter `tests/Unit/EmailTemplateServiceTest.php` erfolgreich.
- [x] `php bin/verify_docs.php` und `php bin/test.php` ohne Fehler bestanden.
