# [F-120] Optionales voraussichtliches Wartungsende im Wartungsmodus

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Deployment Management, Release Management, Service Desk, Continual Improvement
* **Verwandte Features:** F-009 (Wartungsfenster & Status-Page), F-074 (Internationalisierung), F-099 (Restrukturierung Admin-Navigation), F-111 (Einheitliches Toast-System), F-116 (White-Labeling)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Bisher zeigte die Wartungsseite (`views/maintenance.php`) bei aktiviertem globalem Wartungsmodus pauschal den statischen Hinweis *„Voraussichtliche Dauer: wenige Minuten. Vielen Dank für deine Geduld!“* an. Bei geplanten Upgrades, Infrastrukturarbeiten oder längeren Datenbank-Wartungen fehlte Administratoren die Möglichkeit, bereits bei der Aktivierung des Wartungsmodus (optional) anzugeben, wann die Wartung voraussichtlich abgeschlossen ist – und diesen Zeitpunkt bei Bedarf während einer laufenden Wartung anzupassen oder wieder zu entfernen.

### User Stories
* **Als Administrator** möchte ich bei der Aktivierung des Wartungsmodus optional einen voraussichtlichen Abschlusszeitpunkt (manuell oder per Schnellauswahl `+15 Min.` / `+30 Min.` / `+1 Std.` / `+2 Std.`) angeben können, damit betroffene Anwender sofort wissen, wann das System voraussichtlich wieder erreichbar ist.
* **Als Administrator** möchte ich den voraussichtlichen Abschlusszeitpunkt auch während eines bereits aktiven Wartungsmodus ohne Deaktivierung aktualisieren oder wieder entfernen können, falls Arbeiten länger dauern als zunächst geschätzt.
* **Als Endanwender / Bearbeiter** möchte ich auf der Wartungsseite statt des pauschalen *„wenige Minuten“* den lokalisierten, klaren Abschlusszeitpunkt (bzw. bei Überschreitung einen transparenten Verzögerungshinweis) sehen; bleibt die Angabe leer, erscheint weiterhin der gewohnte Standardhinweis.
* **Als Revisor** möchte ich sowohl die Aktivierung inkl. gesetztem `expected_end_at` als auch nachträgliche Zeitplan-Aktualisierungen lückenlos im Audit-Trail nachvollziehen können.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen RBAC-Berechtigungen eingeführt; alle Endpunkte nutzen das bestehende Recht `system.settings` (fail-closed gegen fehlende `user_id` und schreibgeschützte Revisoren):

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Aktivierung, Deaktivierung & Aktualisierung des voraussichtlichen Wartungsendes (`/admin/settings/system?tab=maintenance`, `/api/admin/maintenance/*`) | – (nutzt `system.settings`) |
| **Teamlead** | Sieht Wartungsseite (HTTP 503) inkl. optionalem Abschlusszeitpunkt (sofern kein `system.settings`) | – |
| **Agent** | Sieht Wartungsseite (HTTP 503) inkl. optionalem Abschlusszeitpunkt | – |
| **Approver** | Sieht Wartungsseite (HTTP 503) inkl. optionalem Abschlusszeitpunkt | – |
| **Requester** | Sieht Wartungsseite (HTTP 503) inkl. optionalem Abschlusszeitpunkt | – |
| **Revisor** | Nur Lesezugriff (Wartungsstatus & Audit-Trail; alle schreibenden Wartungs-Endpunkte sind gesperrt) | – |

---

## 3. Datenbank-Design & Migrationen

Es ist **keine Datenbank-Migration** erforderlich. Der optionale Zeitpunkt wird rückwärtskompatibel als UTC-ISO-8601-String (`expected_end_at`, z. B. `"2026-12-28T10:30:00Z"`, oder `null`) im bestehenden JSON-Payload der Flag-Datei `storage/maintenance.flag` (sowie ggf. `app/storage/maintenance.flag`) persistiert. Bestehende oder leere Flag-Dateien (z. B. `touch storage/maintenance.flag`, Live-Datenbank-Migration, Demo-Reset) ohne `expected_end_at` funktionieren unverändert mit dem Standardhinweis (*„wenige Minuten“*).

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, typisierte `readonly class` DTOs statt Magic Arrays):

* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `App\DTOs\EnableMaintenanceModeDto` – kapselt Akteur (`actorUserId`, `actorName`), optionalen `reason`, optionales UTC-`expectedEndAt` sowie Request-Metadaten (`ipAddress`, `userAgent`).
  * `App\DTOs\UpdateMaintenanceScheduleDto` – kapselt Akteur (`actorUserId`), optionales neues UTC-`expectedEndAt` (`null` entfernt den Zeitpunkt) sowie Request-Metadaten.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Erweiterung `App\Services\MaintenanceModeService`:**
  * `parseExpectedEndAtInput(?string $raw, ?DateTimeImmutable $nowUtc = null): ?DateTimeImmutable` – parst sowohl `datetime-local`-Eingaben (in `APP_DISPLAY_TIMEZONE`) als auch ISO-8601-Strings mit Offset/`Z` streng (inkl. Kalenderdaten-Prüfung gegen PHP-Datum-Rollover), normalisiert nach UTC und wirft `ValidationException` (HTTP 422) bei ungültigem Format, vergangenem Zeitpunkt (`<= now`) oder Überschreitung von +365 Tagen.
  * `parseStoredExpectedEndAt(mixed $raw): ?DateTimeImmutable` – fail-safe-Parsing aus `maintenance.flag`.
  * `computeRetryAfterSeconds(?DateTimeImmutable $expectedEndAtUtc, ?DateTimeImmutable $nowUtc = null): int` – berechnet einen RFC-9110-konformen `Retry-After`-Header-Wert (60–86.400 s für zukünftige Zeitpunkte, 300 s als Fallback ohne Angabe oder bei Überschreitung).
  * `enableFromDto(EnableMaintenanceModeDto $dto): array` (mit voller Abwärtskompatibilität von `enable(...)`) – speichert `expected_end_at` im Flag-JSON (Symlink-Prüfung vor Disk-Write) und protokolliert `system.maintenance_enabled` inkl. `expected_end_at` im `AuditLogRepository`.
  * `updateExpectedEndAt(UpdateMaintenanceScheduleDto $dto): array` – aktualisiert oder entfernt `expected_end_at` bei aktivem Wartungsmodus (DemoMode-geschützt, erhält bestehende Metadaten) und protokolliert `system.maintenance_schedule_updated` mit `old_values`/`new_values` im Audit-Trail.
  * `getReadinessStatus()` liefert zusätzlich den Bereich `schedule` (`expected_end_at`, `expected_end_local_input`, `expected_end_display`, `is_overdue`, `display_timezone`) für eine zeitzonenkonsistente Darstellung in PHP-View und Live-Polling.
* **Erweiterung `App\Middleware\MaintenanceModeMiddleware`:**
  * Liest `expected_end_at` aus `storage/maintenance.flag`, setzt den dynamischen `Retry-After`-Header, ergänzt `expected_end_at` und kontextabhängige Meldung in 503-JSON-Antworten und übergibt `expectedEndFormatted`, `isExpectedEndOverdue` sowie `retryAfterSeconds` an `views/maintenance.php`.

---

## 6. Controller, Views & API-Endpunkte

* **Web-Controller (`App\Controllers\Admin\SystemSettingsController`) & Views:**
  * `POST /admin/settings/maintenance` (`toggleMaintenance`) unterstützt `expected_end_at` bei Aktivierung sowie `maint_submit_action=update_schedule` zur nachträglichen Aktualisierung/Entfernung (Progressive Enhancement ohne JS).
  * `views/admin/settings/system.php` (Tab *Wartungsmodus & Drain*): Kompakter, optionaler Zeitplan-Bereich im Wartungsbanner mit `<input type="datetime-local">`, Schnellauswahl-Chips (`+15 Min.`, `+30 Min.`, `+1 Std.`, `+2 Std.`, `Leeren`), aktiver ETA-Statuszeile (inkl. Überschreitungs-Badge) und Button *„Zeitpunkt aktualisieren“* bei aktivem Wartungsmodus.
  * `views/maintenance.php`: Zeigt bei gesetztem `expected_end_at` eine klar gestaltete Abschlusszeit-Box (bzw. bei Überschreitung den Verzögerungshinweis) statt des pauschalen *„wenige Minuten“*-Texts; ohne Angabe bleibt die bisherige Darstellung unverändert.
  * `views/layouts/app.php`: Ergänzt das globale Admin-Wartungsbanner optional um das gesetzte voraussichtliche Wartungsende.
* **API-Controller (`App\Controllers\Api\MaintenanceModeApiController`) & Vanilla JS (`public/assets/js/modules/admin_settings.js`):**
  * `POST /api/admin/maintenance/enable` akzeptiert optionales `expected_end_at` (und optionales `reason`), liefert bei Validierungsfehlern HTTP 422.
  * `POST /api/admin/maintenance/schedule` (neu, geschützt via `AuthMiddleware::class, 'can:system.settings'` und in `MaintenanceModeMiddleware` über `/api/admin/maintenance` freigegeben) aktualisiert oder entfernt `expected_end_at` bei aktivem Wartungsmodus.
  * `public/assets/js/modules/admin_settings.js` unterstützt Schnellauswahl-Presets in `APP_DISPLAY_TIMEZONE`, schützt Benutzereingaben vor dem Überschreiben beim 2-Sekunden-Polling und meldet Erfolge/Fehler konsistent über `modal.js` (`toast`).

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth & RBAC:** Alle schreibenden Endpunkte (`enable`, `disable`, `updateSchedule`, `toggleMaintenance`) prüfen `$userId > 0`, `can:system.settings`, DemoMode-Sperre und schreibgeschützte Revisoren (`isReadOnlyRevisor()`).
- [x] **Symlink-Schutz & Eingabevalidierung:** Strikte Datums-/Zeitvalidierung (keine Kalender-Rollover, Zukunftspflicht, +365-Tage-Grenze), `is_link()`-Prüfung vor dem Schreiben der Flag-Datei, keine benutzerdefinierte HTML-Ausgabe ohne `e()` bzw. `escapeHtmlText()`.
- [x] **GUI-, CSP- & i18n-Konformität:** Keine Inline-Skripte/-Styles, keine `#hex`-Farben, keine Service-Aufrufe in Views, 100 % DE/EN-Schlüssel- & Platzhalterparität.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) und `readonly class` DTOs.
- [x] Aktivierung ohne Zeitpunkt erhält das bisherige Verhalten (*„wenige Minuten“*) zu 100 %.
- [x] Aktivierung mit zukünftigem Zeitpunkt persistiert UTC-`expected_end_at`, protokolliert im Audit-Trail und rendert den lokalisierten Abschlusszeitpunkt auf der Wartungsseite (inkl. dynamischem `Retry-After` und JSON-Antwort).
- [x] Überschrittener Zeitpunkt rendert auf der Wartungsseite den Verzögerungshinweis statt einer veralteten Zukunftsangabe und markiert die Überschreitung im Admin-Banner.
- [x] Nachträgliche Aktualisierung und Entfernung von `expected_end_at` bei aktivem Wartungsmodus funktioniert revisionssicher per API und Formular-Fallback.
- [x] Unit-Tests in `tests/Unit/MaintenanceModeTest.php`, `php bin/verify_docs.php` und `php bin/test.php` bestehen vollständig.
