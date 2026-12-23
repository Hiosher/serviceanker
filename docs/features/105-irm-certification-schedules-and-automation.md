# [F-105] IRM-Rezertifizierungs-Turnus an Anwendungen / CIs, Hybrid-Automatik & Planungs-Cockpit

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Information Security Management, Service Configuration Management (SACM / CMDB), Service Request Management, Continual Improvement
* **Verwandte Features:** F-014, F-032, F-038, F-041, F-074, F-079, F-094, F-100, F-101, F-102

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Bisher mussten IRM-Rezertifizierungs-Kampagnen (`Soll-Soll` und `Soll-Ist`) unter `/irm/certification` vollständig manuell angestoßen werden. Für wiederkehrende Nachweispflichten (z. B. ISO 27001, BAIT/DORA, NIS2, interne Revisionsvorgaben) fehlte die Möglichkeit, pro Anwendung / Configuration Item (CI) einen verbindlichen **Rezertifizierungs-Turnus** (quartalsweise, halbjährlich, jährlich) inkl. festem Stichtags-Ankerdatum, Kampagnentyp, Standard-Prüfer und automatischer Auslösung bzw. Erinnerung zu hinterlegen. Dadurch konnten fällige Access Reviews übersehen werden, Audit-Stichtage nach hinten wandern (Termin-Drift) oder benötigte `Soll-Ist`-Zielsystem-Snapshots zu spät eingespielt werden.

### User Stories
* **Als IRM-Administrator / Fachverantwortlicher** möchte ich an jeder Anwendung / jedem CI einen Rezertifizierungs-Turnus (Kein Turnus, Quartalsweise, Halbjährlich, Jährlich), den Kampagnentyp (`Soll-Soll` / `Soll-Ist`), ein festes Fälligkeitsdatum, einen optionalen Standard-Rezertifizierer und optional eine eigene Bearbeitungsfrist hinterlegen, damit periodische Access Reviews verlässlich geplant und überwacht werden.
* **Als IRM-Administrator** möchte ich, dass der tägliche Lifecycle-Worker (`cli/cron_irm_lifecycle.php`) fällige `Soll-Soll`-Kampagnen automatisch am Fälligkeitstag startet, bei `Soll-Ist`-CIs vorab an den Snapshot-Upload erinnert (und bei vorliegendem frischem Snapshot optional automatisch startet) sowie Prüfer, Stellvertreter, Berechtigungsmanager und IRM-Admins revisionssicher über `mail_queue` benachrichtigt.
* **Als Prüfer / Fachverantwortlicher** möchte ich beim Start einer Turnus-Kampagne sowie bei nahender oder überschrittener Deadline per E-Mail erinnert werden und nach vollständigem Abschluss einer Kampagne (manuell oder automatisch) sehen, dass das feste Kalender-Raster ohne Termin-Drift weitergeschaltet wird.
* **Als IRM-Koordinator / Revisor** möchte ich im zentralen Planungs-Tab unter `/irm/certification?tab=schedules` sowie direkt in der CI-Detailansicht (`/cmdb/{id}`) eine sofortige Compliance-Ampel (*Aktuell*, *Bald fällig*, *Überfällig*, *Kampagne aktiv*, *Wartet auf Snapshot*, *Blocker*, *Kein Turnus*), 1-Klick-Start-Aktionen, ein lückenloses Vorher/Nachher-Audit-Log (inkl. Pflichtbegründung bei Deaktivierung oder Stichtags-Verschiebung nach hinten) und einen revisionssicheren CSV-Export erhalten.

---

## 2. Rollen & Berechtigungen (RBAC)

Keine neuen Permission-Slugs erforderlich – das Feature greift strikt auf die bestehende IRM-Governance-Berechtigungsarchitektur zu:

| Rolle | Berechtigung / Sichtbarkeit | Relevante Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff: Turnus an allen CIs pflegen, globale Standardwerte (`system_settings`) anpassen, 1-Klick-Start, CSV-Export | `irm.admin`, `irm.entitlements.manage`, `irm.certification.review`, `irm.reports.export` |
| **Teamlead** | Turnus für eigene CIs (als Fachverantwortlicher oder Berechtigungsmanager) pflegen; Planungsübersicht & Kampagnen-Start für eigene Verantwortungsbereiche | `irm.ci.manage_entitlements`, `irm.certification.review`, `irm.target_systems.import` |
| **Approver** | Kampagnen durchführen (eigene & Stellvertretung); Turnus am CI nur lesend (sofern keine IRM-Pflegerechte) | `irm.certification.review`, `cmdb.view` |
| **Agent / Asset Manager** | Nur Lesezugriff auf den Turnus-Status in der CMDB-Detailansicht (`/cmdb/{id}`) – `cmdb.manage` berechtigt **nicht** zur Änderung von Compliance-Turnussen | `cmdb.view`, `cmdb.manage` *(nur lesend für Turnus)* |
| **Revisor** | Strikt Read-Only: Vollständige Einsicht in Kampagnen, Turnus-Planung, CI-Turnus-Status, Audit-Log und revisionssicherer CSV-Export | `irm.audit.view`, `irm.reports.export`, `cmdb.view` |
| **Requester** | Kein Zugriff | – |

---

## 3. Datenbank-Design & Migrationen

Neue Multi-DBMS-Migration **`089_create_irm_certification_schedules.sql`** synchron unter `database/migrations/`, `database/migrations/mysql/`, `database/migrations/pgsql/` und `database/migrations/sqlsrv/` sowie Registrierung von `irm_certification_schedules` in `DatabaseMigrationService::TRANSFER_ORDER`:

1. **Neue Tabelle `irm_certification_schedules`** (`UNIQUE(ci_id)`):
   * `id`, `ci_id` (FK `configuration_items`), `interval_type` (`none` | `quarterly` | `semi_annual` | `annual`), `campaign_type` (`soll_soll` | `soll_ist`), `next_due_date` (`DATE NULL`), `default_reviewer_id` (FK `users` NULL), `deadline_days_override` (`INT NULL`), `auto_start_on_fresh_snapshot` (`TINYINT(1)`/`SMALLINT`/`BIT` DEFAULT `1`), `last_completed_at` (`TIMESTAMP`/`DATETIME2` NULL), `last_completed_campaign_id` (FK `irm_certification_campaigns` NULL), `last_blocker_code` (`VARCHAR(60)` NULL), `last_blocker_message` (`TEXT` NULL), `updated_by` (FK `users` NULL), `created_at`, `updated_at`.
2. **Erweiterung `irm_certification_campaigns`:**
   * `trigger_source` (`VARCHAR(20)` NOT NULL DEFAULT `'manual'`: `manual` | `scheduled`)
   * `scheduled_due_date` (`DATE NULL`, dokumentiert den erfüllten Planungs-Stichtag)
   * `completed_at` (`TIMESTAMP`/`DATETIME2` NULL, gesetzt bei Statusübergang auf `completed`)
3. **Globale Standardwerte in `system_settings` (On-Demand-Defaults + Audit-Log):**
   * `irm.certification.default_deadline_days` (Default: `14`)
   * `irm.certification.soll_ist_reminder_days` (Default: `14`)
   * `irm.certification.snapshot_freshness_days` (Default: `14`)
   * `irm.certification.deadline_warning_days` (Default: `3`)

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, typisierte `readonly class` DTOs, reine Models ohne SQL):

* **Backed Enums (`App\Enums\*`):**
  * `IrmCertificationInterval`: `NONE`, `QUARTERLY` (3M), `SEMI_ANNUAL` (6M), `ANNUAL` (12M) inkl. `months()`, `label()`, `badgeClass()`
  * `IrmCampaignTriggerSource`: `MANUAL`, `SCHEDULED` inkl. `label()`, `badgeClass()`
  * `IrmScheduleComplianceStatus`: `UNSCHEDULED`, `ON_TRACK`, `DUE_SOON`, `OVERDUE`, `ACTIVE_CAMPAIGN`, `AWAITING_SNAPSHOT`, `BLOCKED`, `PAUSED_DECOMMISSIONED` inkl. `label()`, `badgeClass()`
* **Models (`App\Models\*`):**
  * `IrmCertificationSchedule` (inkl. aggregierter View-Metadaten wie CI-Name/-Nummer/-Status, aktiver Berechtigungsanzahl, aktiver Kampagne, neuestem Snapshot und aufgelöstem Standard-Prüfer)
  * Erweiterung `IrmCertificationCampaign` um `triggerSource`, `scheduledDueDate`, `completedAt`
* **DTOs (`App\DTOs\*`):**
  * `SaveCertificationScheduleDto` (inkl. optionaler/pflichtiger `changeReason`)
  * `CertificationScheduleSettingsDto` (globale Standardwerte)
  * Erweiterung `CreateCertificationCampaignDto` um `triggerSource` & `scheduledDueDate`
* **Repositories (`App\Repositories\*`):**
  * `IrmCertificationScheduleRepository` (CRUD für `irm_certification_schedules`, Planungs-Abfragen mit Multi-DBMS-kompatiblen Joins/Aggregationen, CI-Verantwortlichkeitsprüfung für `irm.ci.manage_entitlements`, Ermittlung von IRM-Admins & Stelleninhabern)
  * Erweiterung `IrmRepository` (`insertCampaign`, `checkAndUpdateCampaignCompletion` inkl. `completed_at` & Rückgabewert `bool` bei Abschlussübergang, `findActiveCampaignByCiId`, `findLatestCompletedCampaignByCiId`, `findActiveCampaignsForDeadlineAlerts`, `countActiveEntitlementsByCiIds`)

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Neuer Domain-Service: `App\Services\IrmCertificationScheduleService`**
  * `saveSchedule(SaveCertificationScheduleDto, int $actorUserId, ...)`: Prüft RBAC (inkl. Own-CI-Guard bei reinem `irm.ci.manage_entitlements`), erzwingt **Pflichtbegründung** bei Deaktivierung (`!= none` → `none`) oder Verschieben von `next_due_date` nach hinten, berechnet automatische Erst-Fälligkeit (*letzter Abschluss + Turnus* oder *Heute + Turnus*), schreibt atomar + `audit_logs` (`irm_certification_schedule_updated`).
  * `getGlobalSettings()` / `saveGlobalSettings(CertificationScheduleSettingsDto, ...)`: Verwaltung der 4 globalen Parameter in `system_settings` (nur `irm.admin`, atomares Audit-Log).
  * `resolveEffectiveReviewer(ConfigurationItem $ci, ?IrmCertificationSchedule $schedule)`: Deterministische, fail-closed 3-Stufen-Kette (`default_reviewer_id` → aktiver Inhaber von `business_owner_position_id` [primär zuerst] → `business_owner_id` → sonst `null`, niemals User-1-Fallback!).
  * `advanceScheduleOnCampaignCompletion(int $campaignId, DateTimeImmutable $completedAt, ...)`: Schreibt `last_completed_at`, `last_completed_campaign_id` fort und hebt `next_due_date` bei aktivem Turnus in exakten Kalender-Raster-Schritten (`+3`/`+6`/`+12` Monate mit Monatsend-Clamping) bis strikt `> Abschlussdatum` weiter (ohne Termin-Drift und ohne sofortige Doppel-Kampagne).
  * `processScheduledCertifications(...)`: Tägliche Automatik-Engine (aufgerufen aus `IrmLifecycleService::runDailyLifecycle()` / `cli/cron_irm_lifecycle.php`):
    1. Prüft fällige Turnusse (`today >= next_due_date`): überspringt `decommissioned` CIs mit 0 aktiven Rechten; Duplikatschutz bei laufender `active`-Kampagne; Fail-Closed-Blocker bei fehlendem Prüfer oder 0 aktiven Rechten (`Soll-Soll`); automatischer Start für `Soll-Soll` sowie für `Soll-Ist` mit aktiviertem `auto_start_on_fresh_snapshot` und frischem Snapshot (`snapshot_date >= today - snapshot_freshness_days`).
    2. Versendet alle 4 E-Mail-Kategorien deterministisch dedupliziert über `mail_queue` (`<irm-cert-...>`): Kampagnenstart (Prüfer + aktive `user_deputies`), `Soll-Ist`-Snapshot-Vorwarnung & Fälligkeitserinnerung (Berechtigungsmanager + IRM-Admins), Deadline-Vorwarnung & Überfälligkeits-Eskalation (Prüfer + IRM-Admins), Blocker-Warnung (IRM-Admins).
* **Kopplung in `IrmService` & `IrmLifecycleService`:**
  * `IrmService::decideCertificationItem()` & `regularizeCertificationItem()` rufen beim automatischen Übergang einer Kampagne auf `completed` (manuell wie automatisch) die Turnus-Fortschreibung innerhalb derselben Transaktion auf.
  * `IrmService::createCampaign()` unterstützt `triggerSource` & `scheduledDueDate` und versendet bei `SCHEDULED` die Start-E-Mail nach `commit()`.
  * `IrmLifecycleService` führt im täglichen Lauf sowohl `expireTemporaryEntitlements()` als auch `IrmCertificationScheduleService::processScheduledCertifications()` aus (respektiert Modulstatus `SystemModule::IRM`).

---

## 6. Controller, Views & Routen

* **`App\Controllers\Irm\CertificationController` & `app/Config/routes.php`:**
  * `GET /irm/certification` (unterstützt `?tab=campaigns` [Default] und `?tab=schedules` inkl. Filter & Paginierung)
  * `POST /irm/certification/schedules/{ciId}` (Speichern/Aktualisieren eines CI-Turnus aus Planungs-Tab oder CMDB-Detailseite; Return-Redirect sicher validiert)
  * `POST /irm/certification/schedules/{ciId}/start` (1-Klick-Start einer fälligen/geplanten Kampagne mit vorbelegtem Typ, Reviewer, Frist & frischem Snapshot)
  * `POST /irm/certification/schedules/settings` (Globale Standardwerte speichern, nur `irm.admin`)
  * `GET /irm/certification/schedules/export` (Revisionssicherer CSV-Export der Turnus-Planung mit `CsvSafetyHelper` + `CSP: sandbox`)
* **`App\Controllers\CmdbController` & `views/cmdb/show.php`:**
  * Lädt bei aktivem Modul `SystemModule::IRM` den Turnus-Status (`IrmCertificationSchedule`) für das CI und rendert eine kompakte IRM-Rezertifizierungs-Turnus-Karte inkl. Bearbeitungs-Modal für IRM-Berechtigte (lesend für `cmdb.manage` & `revisor`).
* **Frontend JS (`public/assets/js/modules/irm.js`) & i18n (`lang/{de,en}/{irm,cmdb,enums}.php`):**
  * Modal-Steuerung für Turnus-Bearbeitung (inkl. dynamischer Erst-Fälligkeits-Vorbelegung, Pflichtbegründungs-Logik bei Deaktivierung / Nach-hinten-Verschieben, `Soll-Ist`-Toggle) und Einstellungs-Modal, strikt ohne Inline-Scripts/-Styles/-Handler.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

- [x] **Fail-Closed Auth & RBAC:** Keine `user_id = 1`- oder `ADMIN`-Fallbacks; `cmdb.manage` erhält keinen Schreibzugriff auf Compliance-Turnusse; `irm.ci.manage_entitlements` prüft strikt die Verantwortlichkeit für das Ziel-CI; `revisor` bleibt strikt Read-Only.
- [x] **4AP & Stellvertreter:** Bestehende F-079-Regeln (Reviewer, `user_deputies`, `approval.override`, Selbstprüfungs-Sperre) gelten unverändert für automatisch gestartete Kampagnen.
- [x] **Revisionssicherheit:** Vollständiges Vorher/Nachher-Audit-Log in `audit_logs`, Pflichtbegründung bei Deaktivierung oder Verschieben nach hinten, sichere CSV-Exporte (`CsvSafetyHelper`, `escape: ''`, `Content-Security-Policy: sandbox`).
- [x] **Multi-DBMS & Portabilität:** Keine dialektspezifischen SQL-Konstrukte (`INSERT IGNORE`, `ON DUPLICATE KEY UPDATE`, `DATE_ADD`, doppelte benannte PDO-Parameter); `ESCAPE '!'` für Suchfilter; synchrone Migrationen für MySQL, PostgreSQL und MS SQL Server.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen PHP-Klassen.
- [x] Multi-DBMS-Migrationen (`089_create_irm_certification_schedules.sql`) für MySQL, PostgreSQL und MS SQL Server + `DatabaseMigrationService::TRANSFER_ORDER`.
- [x] Unit-/Integrationstests (`tests/Unit/IrmCertificationScheduleTest.php`) für:
  - Intervall-/Stichtagsberechnung (inkl. Monatsend-Clamping, starker Verspätung, Erst-Vorbelegung aus Historie)
  - Pflichtbegründung bei Deaktivierung & Nach-hinten-Verschieben sowie Audit-Log-Integrität
  - Fail-Closed-Reviewer-Auflösung (Standard-Prüfer → Stelle → Legacy → Blocker ohne User-1-Fallback)
  - Hybrid-Cronjob: `Soll-Soll` Auto-Start, Duplikatsschutz, 0-Rechte-Blocker, `decommissioned`-Schutz, `Soll-Ist` Vorwarnung / Auto-Start bei frischem Snapshot / Warten ohne frischen Snapshot
  - Deduplizierte `mail_queue`-Benachrichtigungen für alle 4 Kategorien (inkl. Stellvertreter & Deadline-Eskalation)
  - Fortschreibung des Stichtags beim Abschluss automatischer und manueller Kampagnen
  - RBAC-Prüfung (`irm.admin`, `irm.entitlements.manage`, `irm.ci.manage_entitlements` eigene vs. fremde CIs, `cmdb.manage` abgelehnt)
- [x] `php bin/verify_docs.php` (`[ERFOLG] Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`).
