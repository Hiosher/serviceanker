# [F-128] Web-GUI-Einsicht in System-Logs, Fehler-Referenz-ID & Docker-Worker-Protokoll

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Monitoring and Event Management, Infrastructure and Platform Management, Incident Management, Information Security Management, Continual Improvement
* **Verwandte Features:** F-014 (Systemeinstellungen & Health-Check), F-073 (Demo-Modus-Schutz), F-096 (Automatische Log-Rotation & Überlaufschutz), F-099 (Aufgeteilte Systemeinstellungen), F-121 (Vollbild-Fokusmodus)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Im Störungs- oder Fehlerfall – sofern ServiceAnker selbst noch erreichbar ist – mussten Administratoren bislang per SSH, Docker-CLI oder RDP auf den Server zugreifen, um PHP-, Worker-, Cron- oder Webserver-Protokolle unter `storage/logs/` einzusehen. Gleichzeitig fehlte auf der HTTP-500-Fehlerseite eine eindeutige Fehler-Referenz-ID, um eine vom Anwender gemeldete Störung gezielt im Protokoll wiederzufinden, und der Docker-Worker schrieb reguläre Konsolenausgaben ausschließlich nach `stdout` statt zusätzlich in `storage/logs/worker.log`.

Mit `F-128` erhalten Administratoren und autorisierte Betriebsrollen eine gehärtete, performante und datenschutzkonforme Log-Einsicht direkt im Browser unter **Systembetrieb & Technik** (`/admin/settings/system?tab=logs`):
1. **Zentrale Web-GUI-Log-Einsicht:** Zugriff auf alle regulären `*.log`-Dateien sowie rotierte Generationen (`*.log.<N>` und `.gz` on-the-fly dekomprimiert) unter `storage/logs/` mit strukturierter Eintragsansicht (einklappbare mehrzeilige PHP-Stacktraces, Schweregrad-Badges, Kopier-Buttons) sowie umschaltbarer Rohzeilen-Ansicht und Vollbild-Fokusmodus.
2. **Speicherschonendes Tail, Rückwärts-Suche & Live-Tail:** Laden der neuesten `N` Zeilen (`100 / 200 / 500 / 1000`), Nachladen älterer Blöcke, serverseitige Rückwärts-Suche (Volltext & Schweregrad bis 10 MiB / 50.000 Zeilen Scan-Budget), optionales Live-Tail-Polling (5 s, standardmäßig aus, ohne Verlängerung des Session-Idle-Timeouts) sowie Bare-Metal-Diagnosehinweis bei abweichendem `php.ini`-`error_log`.
3. **Sicherer Download & Manuelle Rotation:** Streaming-Download der vollständigen (redaktierten) Datei – bei `.gz` on-the-fly dekomprimiert und redaktiert als `.log`-Klartext – sowie des aktuell gefilterten Ausschnitts; zusätzlich 1-Klick-Auslösung von `LogRotationService::rotate(force: true)` (`copytruncate`, kein destruktives Löschen/Truncate) für Inhaber von `system.settings`.
4. **HTTP-500-Fehler-Referenz-ID & Docker-Worker-Log:** Eindeutige Korrelations-ID (`ERR-YYYYMMDD-XXXXXX`) im `[500 Internal Error]`-Log und auf der HTTP-500-Fehlerseite (inkl. Direkt-Button *„In System-Logs suchen“* für Berechtigte) sowie parallele Protokollierung der Docker-Worker-Ausgaben nach `storage/logs/worker.log` (automatisch rotiert via F-096).

### User Stories
* **Als Systemadministrator** möchte ich Fehler-, Worker- und Webserver-Logs direkt unter `/admin/settings/system?tab=logs` filtern, durchsuchen, live verfolgen und redaktiert herunterladen, damit ich Störungen schnell analysieren kann, ohne mich auf den Host oder Container verbinden zu müssen.
* **Als Support-/Betriebsrolle mit delegiertem `system.logs.view`** möchte ich im Fehlerfall Log-Dateien einsehen und herunterladen können, ohne Zugriff auf sicherheitskritische Systemeinstellungen (SSL, Wartungsmodus, Datenbank-Migration) zu erhalten.
* **Als Administrator nach einer 500-Fehlermeldung** möchte ich die auf der Fehlerseite angezeigte Referenz-ID (`ERR-...`) per Klick direkt in den System-Logs suchen, um sofort den zugehörigen Stacktrace zu sehen.
* **Als Datenschutz- und Sicherheitsverantwortlicher** möchte ich, dass Tokens, Passwörter, API-Keys, Session-IDs und DSN-Credentials sowohl in der Web-Ansicht als auch im Download automatisch maskiert (`[REDACTED]`) werden, der Demo-Modus komplett gesperrt bleibt und Downloads sowie manuelle Rotationen revisionssicher im Audit-Trail festgehalten werden.

---

## 2. Rollen & Berechtigungen (RBAC)

Es wird eine neue, dedizierte und 4AP-geschützte Berechtigung **`system.logs.view`** (`requires_dual_control = 1`) eingeführt.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Voller Zugriff auf Tab „System-Logs“ (Lesen, Suchen, Download, Direkt-Link auf 500-Seite) sowie manuelle Log-Rotation (`system.settings`) | `system.logs.view` *(standardmäßig zugewiesen, `requires_dual_control = 1`, Admin-Wildcard gilt)* |
| **Custom-Rolle (Betrieb/Support)** | Bei 4AP-freigegebener Vergabe von `system.logs.view` (ohne `system.settings`): Menüpunkt *Systembetrieb & Technik* führt direkt auf den alleinigen Tab *System-Logs* (Lesen, Suchen, Download; keine Rotation) | `system.logs.view` |
| **Teamlead** | – | – |
| **Agent** | – | – |
| **Approver** | – | – |
| **Requester** | Sieht bei HTTP 500 lediglich die allgemeine Fehlermeldung und die Fehler-Referenz-ID zum Weitergeben an den Support (kein Log-Zugriff) | – |
| **Revisor** | Kein Standard-Zugriff auf System-Logs; schreibende Rotation stets durch `RevisorReadOnlyMiddleware` blockiert | – |

---

## 3. Datenbank-Design & Migrationen

Multi-DBMS-Migration **`109_add_system_logs_permission.sql`** (synchron in `database/migrations/`, `database/migrations/mysql/`, `database/migrations/pgsql/` und `database/migrations/sqlsrv/` sowie in `database/seeds/DatabaseSeeder.php`):

* Legt die Berechtigung `system.logs.view` (`module = 'admin'`, `requires_dual_control = 1`) idempotent in `permissions` an.
* Weist `system.logs.view` idempotent der Systemrolle `admin` in `role_permissions` zu.
* Keine neuen Tabellen erforderlich (`storage/logs/` wird dateisystembasiert ausgelesen; Audit-Einträge nutzen die bestehende Tabelle `audit_logs`).

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, Backed Enums, `readonly class` DTOs):

* **Backed Enums (`App\Enums\*`):**
  * `App\Enums\LogSeverity`: `ERROR` (`error` – Fatal/Critical/Error/Exception), `WARNING` (`warning`), `NOTICE` (`notice` – Notice/Deprecated), `INFO` (`info` – Info/Debug/Sonstiges).
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `App\DTOs\LogFileInfoDto`: Metadaten einer erlaubten Log-Datei (`name`, `baseName`, `isArchive`, `isCompressed`, `archiveGeneration`, `sizeBytes`, `sizeHuman`, `modifiedAtUtc`).
  * `App\DTOs\LogReadRequestDto`: Typisierte Lese-/Suchparameter (`fileName`, `limitLines`, `severity`, `searchQuery`, `beforeOffsetBytes`, `afterLineNumber`, `sortOrder`, `maxScanBytes`, `maxScanLines`).
  * `App\DTOs\LogEntryDto`: Strukturierter Log-Eintrag (`id`, `timestamp`, `severity`, `message`, `stackTrace`, `rawLines`, `startLine`, `endLine`, `errorReference`, `redactedCount`).
  * `App\DTOs\LogReadResultDto`: Ergebnis einer Log-Abfrage (`file`, `entries`, `rawText`, `totalReturnedLines`, `hasOlder`, `nextBeforeOffset`, `scanLimitReached`, `scannedBytes`, `scannedLines`, `redactedMatches`, `decompressionTruncated`, `fileSizeBytes`, `fileModifiedAtUtc`).
* **Repositories (`App\Repositories\*`):** – *(nutzt bestehendes `AuditLogRepository` über `AuditLoggerService`)*.

---

## 5. Service-Layer, Transaktionen & Revisionssicherheit (Audit-Trail)

* **Neuer Service (`App\Services\SystemLogService`):**
  * **Striktes Containment & Allowlist:** Prüft `storage/logs/` via `realpath()`, verwirft Symlinks (`is_link()`), Path-Traversal, NUL-Bytes, `.lock`, `.gitkeep`, `install_report_*` und Dotfiles. Akzeptiert ausschließlich `^[A-Za-z0-9][A-Za-z0-9._-]{0,120}\.log(?:\.[1-9]\d{0,2}(?:\.gz)?)?$`.
  * **Speicherschonendes Rückwärts-Lesen & Bounded Gzip-Streaming:** Liest unkomprimierte Dateien in 64-KiB-Chunks rückwärts (konstanter RAM-Verbrauch) mit Offset-Nachladen (`beforeOffsetBytes`); `.gz`-Archive werden zeilenweise per `gzopen`/`gzgets` mit striktem Dekompressions-Cap (10 MiB / 50.000 Zeilen im Viewer, 50 MiB beim Streaming-Download) gegen Gzip-Bomben geschützt.
  * **Strukturierter Parser:** Erkennt PHP-Zeitstempel (`[DD-Mon-YYYY HH:MM:SS TZ]`), Apache-/Nginx-/Worker-Zeitstempel sowie mehrzeilige Stacktraces (`#0 ...`, `Stack trace:`, `thrown in ...`), extrahiert `ERR-YYYYMMDD-XXXXXX`-Referenzen und klassifiziert den `LogSeverity`.
  * **Automatische Secret-Redaction (`redactLine`):** Maskiert in Ansicht und Download konsistent `Authorization`/Bearer/Basic-Header, Session-/Cookie-Tokens (`SERVICEANKER_SID`, `SERVICEANKER_GCSRF`, `SERVICEANKER_OIDC_TX`, `PHPSESSID`, `Set-Cookie`), `password`/`passwd`/`secret`/`api_key`/`token`/`app_key`-Parameter, URL-/DSN-Credentials (`scheme://user:pass@host`) und PEM-Private-Key-Blöcke durch `[REDACTED]`; IP-Adressen bleiben ungekürzt.
  * **Streaming-Download & Audit-Trail:** Streamt komplette Dateien (inkl. on-the-fly dekomprimierter & redaktierter `.gz`-Archive als `.log`) sowie gefilterte Ausschnitte; protokolliert Downloads (`entity_type = 'system_log'`, `action = 'log_downloaded'`) und manuelle Rotationen (`action = 'log_rotated'`) über `AuditLoggerService`. Reines Lesen wird nicht im Audit-Trail protokolliert.
  * **Bare-Metal-Diagnose:** Vergleicht `ini_get('error_log')` gegen `realpath(storage/logs)` (im Demo-Modus unterdrückt) und liefert einen strukturierten Diagnose-Hinweis, falls PHP außerhalb von `storage/logs/` loggt.
* **Erweiterte Services & Core-Komponenten:**
  * `App\Services\NavigationService`: Blendet *Systembetrieb & Technik* auch bei alleinigem `system.logs.view` ein.
  * `App\Services\SystemHealthService`: Ergänzt Log-Warnungen um einen Web-GUI-Direktlink `/admin/settings/system?tab=logs`.
  * `App\Core\DemoMode`: Ergänzt `system.logs.view` in `FORBIDDEN_DEMO_PERMISSIONS` und blockiert Log-Endpunkte im Demo-Modus.
  * `App\Middleware\AuthMiddleware`: Registriert `/api/admin/logs/tail` in `isBackgroundPollPath()`, sodass Live-Tail-Polls das Session-Idle-Timeout nicht verlängern.
  * `public/index.php` & `App\Core\Response`: Generiert `ERR-YYYYMMDD-XXXXXX` bei unbehandelten HTTP-500-Fehlern, protokolliert `[Ref: ERR-...]` im `error_log` und übergibt die Referenz an `views/errors/http_error.php`.
  * `Dockerfile`: Leitet Docker-Worker-Ausgaben zusätzlich per `tee -a /var/www/html/storage/logs/worker.log` mit (weiterhin auch auf Container-`stdout`).

---

## 6. Controller, Views & API-Endpunkte

* **Web- & Download-Controller:**
  * `GET /admin/settings/system` (`SystemSettingsController::system`, `can:system.settings,system.logs.view`): Bindet den neuen Tab `logs` ein; ohne `system.settings` wird ausschließlich `tab=logs` gerendert.
  * `GET /admin/settings/system/logs/download` (`App\Controllers\Admin\SystemLogController::download`, `can:system.logs.view`): Sicherer Streaming-Download (komplett oder `mode=filtered`) mit `Content-Security-Policy: sandbox`, `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store` und `Content-Disposition: attachment`.
  * `POST /admin/settings/system/logs/rotate` (`App\Controllers\Admin\SystemLogController::rotate`, `can:system.logs.view` + `can:system.settings`, CSRF): Stößt `LogRotationService::rotate(force: true)` an und protokolliert das Ergebnis im Audit-Trail.
* **JSON-API-Endpunkte (`App\Controllers\Api\SystemLogApiController`):**
  * `GET /api/admin/logs/files` (`can:system.logs.view`): Liste der verfügbaren aktiven Logs & Archive, Gesamtbelegung und `php.ini`-Diagnosehinweis.
  * `GET /api/admin/logs/entries` (`can:system.logs.view`): Benutzerinitiierter Abruf (Tail, Suche, Schweregrad-Filter, „Ältere Zeilen laden“).
  * `GET /api/admin/logs/tail` (`can:system.logs.view`, in `AuthMiddleware::isBackgroundPollPath()`): Hintergrund-Polling für Live-Tail ohne Verlängerung des Session-Idle-Timeouts.
* **Frontend & Views:**
  * `views/admin/settings/partials/system_logs_tab.php` (eingebunden in `views/admin/settings/system.php`)
  * `views/errors/http_error.php` (Fehler-Referenz-ID + Kopier-Button + Admin-Direktlink bei `system.logs.view`)
  * `public/assets/js/modules/system_logs.js` (ES6-Modul, kein Inline-JS/CSS, 100 % i18n via `t()`, Vollbild-Fokusmodus, Live-Tail mit `visibilitychange`-Pause)

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **Fail-Closed Auth, RBAC, 4AP & Demo-Modus:** Dedizierte Berechtigung `system.logs.view` (`requires_dual_control = 1`), strikte `user_id`-Prüfung, getrennte `system.settings`-Pflicht für Rotation, Revisor-Schreibschutz, vollständige Sperre in `DemoMode::FORBIDDEN_DEMO_PERMISSIONS`.
- [x] **Pfad-Containment & DoS-/Gzip-Schutz:** Striktes `realpath()`-Containment auf `storage/logs/`, Symlink-Ausschluss (`is_link()`), Regex-Dateinamen-Allowlist, 64-KiB-Chunk-Rückwärtslesen, Scan-Cap (10 MiB / 50.000 Zeilen) und Dekompressions-Cap (50 MiB).
- [x] **Secret-Redaction & Download-Härtung:** Automatische Maskierung von Secrets/Tokens/DSN-Credentials in Ansicht & Download; Download-Header `Content-Security-Policy: sandbox`, `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store`.
- [x] **Session-Timeout-Hygiene & XSS:** Live-Tail-Poll verlängert Idle-Timeout nicht (`AuthMiddleware::isBackgroundPollPath()`); konsequentes Escaping via `e()` bzw. `textContent` im JS, keinerlei Inline-Skripte oder -Styles.
- [x] **Revisionssicherheit:** Downloads und manuelle Rotation erzeugen `audit_logs`-Einträge; Append-Only-Integrität bleibt vollständig gewahrt.

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen PHP-Klassen (`LogSeverity`, DTOs, `SystemLogService`, `SystemLogController`, `SystemLogApiController`).
- [x] Multi-DBMS-Migration `109_add_system_logs_permission.sql` synchron für MySQL/MariaDB, PostgreSQL und MS SQL Server sowie `DatabaseSeeder`.
- [x] Pfad-Traversal-, Symlink-, Dotfile-, `.lock`- und `install_report_*`-Zugriffe werden strikt abgewiesen.
- [x] Strukturierter Parser gruppiert PHP-Stacktraces, erkennt Schweregrade & `ERR-...`-Referenzen; Secret-Redaction maskiert Tokens/Passwörter/DSN-Credentials zuverlässig bei ungekürzten IPs.
- [x] Streaming-Download liefert `.log` & on-the-fly dekomprimierte `.gz`-Archive redaktiert mit Sandbox-CSP aus und schreibt einen `audit_logs`-Eintrag.
- [x] Manuelle Rotation erfordert `system.logs.view` + `system.settings`, rotiert via `LogRotationService` und schreibt einen `audit_logs`-Eintrag.
- [x] Demo-Modus blockiert `system.logs.view`, Endpunkte und `php.ini`-Pfadhinweise vollständig.
- [x] HTTP-500-Fehler generieren `ERR-YYYYMMDD-XXXXXX` im Log und auf `errors/http_error.php` (inkl. Such-Link nur für Berechtigte).
- [x] `node --check public/assets/js/modules/system_logs.js`, `php bin/verify_docs.php` (`Alle 15 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`).
