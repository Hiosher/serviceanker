# [F-096] Automatische Log-Rotation & Überlaufschutz (Docker, Bare-Metal & Windows/IIS)

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Infrastructure and Platform Management, Monitoring and Event Management, Availability Management, Information Security Management
* **Verwandte Features:** F-014 (Systemeinstellungen & Health-Check), F-021 (Bare-Metal-Setup), F-030 (Produktions-Härtung), F-059 (Windows/IIS-Support)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Im Docker-Betrieb schreibt PHP Fehlerprotokolle über `docker/php-security.ini` in `/var/www/html/storage/logs/php_error.log`, ohne dass im schlanken Container-Image ein externes `logrotate`-Paket läuft. Gleichzeitig begrenzte `docker-compose.yml` bislang die Docker-`json-file`-Containerlogs (`stdout`/`stderr`) nicht, und die Bare-Metal-`logrotate`-Vorlage besaß weder `maxsize` noch `copytruncate`. Bei einem Fehler- oder Warnungssturm (z. B. fehlende Dateirechte oder externe Dienstausfälle) können Logdateien und Container-Logs dadurch unbegrenzt anwachsen und das Volume bzw. den Host-Speicherplatz vollständig füllen (Verfügbarkeits-DoS).

Mit `F-096` erhält ServiceAnker einen dreischichtigen, plattformunabhängigen und abhängigkeitsfreien Überlaufschutz:
1. **PHP- & Docker-Sofortschutz:** `ignore_repeated_errors = On` & `ignore_repeated_source = On` in `docker/php-security.ini` sowie `logging:`-Limits (`json-file`, `max-size`, `max-file`) für alle Services in `docker-compose.yml`.
2. **Eingebaute, plattformunabhängige Log-Rotation im Worker (`LogRotationService` + `cli/cron_log_rotation.php`):** Periodische, datenbankunabhängige Größenprüfung und atomare `copytruncate`-Rotation (inkl. optionaler Gzip-Komprimierung) aller `storage/logs/*.log`-Dateien sowie Retention-Bereinigung historischer `install_report_*.{md,json}`-Archive.
3. **Bare-Metal-`logrotate`-Härtung & System-Health-Warnung:** Ergänzung von `maxsize 25M` und `copytruncate` in `BareMetalSetupService` sowie Überwachung des Log-Verzeichnisvolumens im `SystemHealthService`.

### User Stories
* **Als Systemadministrator im Docker-Betrieb** möchte ich, dass `storage/logs/php_error.log` sowie alle Container-Logs automatisch rotiert und in ihrer Gesamtgröße begrenzt werden, damit das Volume bzw. der Docker-Host auch bei unerwarteten Fehlerstürmen niemals vollläuft.
* **Als Administrator auf Linux Bare-Metal oder Windows IIS** möchte ich eine eingebaute, datenbankunabhängige Log-Rotation über `bin/worker.php logs:rotate` sowie eine gehärtete `logrotate`-Vorlage, damit laufende Webserver-/Worker-Prozesse nahtlos weiterloggen und Alt-Archive zuverlässig bereinigt werden.
* **Als Betriebsteam** möchte ich in der System-Diagnose (`/admin/settings?tab=system`) frühzeitig gewarnt werden, wenn Logdateien unter `storage/logs/` ungewöhnlich stark anwachsen oder die Rotation nicht greift.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen Web-Routen oder neuen RBAC-Berechtigungen eingeführt. Die bestehende System-Diagnose nutzt unverändert `system.settings`.

| Rolle | Berechtigung / Sichtbarkeit | Neue Permission-Slugs |
| :--- | :--- | :--- |
| **Admin** | Einsicht in System-Health-Hinweise zu `storage/logs/` (`/admin/settings?tab=system`) sowie CLI-/`.env`-Konfiguration | – *(nutzt `system.settings`)* |
| **Teamlead** | – | – |
| **Agent** | – | – |
| **Approver** | – | – |
| **Requester** | – | – |
| **Revisor** | Unverändert schreibgeschützter Lesezugriff auf bestehende System- & Audit-Daten | – |

---

## 3. Datenbank-Design & Migrationen

**Keine Datenbank-Migration erforderlich.**  
Die Log-Rotation arbeitet bewusst **datenbankunabhängig** auf Dateisystemebene (`storage/logs/`), sodass sie auch während eines Datenbankausfalls (wenn Fehlerprotokolle am schnellsten anwachsen) zuverlässig rotiert und den Datenträger schützt.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1)`, typisierte `readonly class` DTOs):

* **Backed Enums (`App\Enums\*`):** –
* **Models (`App\Models\*`):** –
* **Data Transfer Objects (`App\DTOs\*`, `readonly class`):**
  * `App\DTOs\LogRotationConfigDto` (`maxSizeBytes`, `maxFiles`, `compress`, `installReportRetention`; inkl. `fromEnv()`-Factory aus `LOG_MAX_SIZE_MB`, `LOG_MAX_FILES`, `LOG_COMPRESS`, `LOG_INSTALL_REPORT_RETENTION` mit sicheren Grenzen).
  * `App\DTOs\LogRotationResultDto` (`scannedLogFiles`, `rotatedFiles`, `deletedArchives`, `prunedInstallReports`, `bytesFreed`, `rotatedNames`, `errors`).
* **Repositories (`App\Repositories\*`):** –

---

## 5. Service-Layer, Transaktionen & CLI-Orchestrierung

* **Neue Services (`App\Services\*`):**
  * `App\Services\LogRotationService`:
    * Prüft alle regulären `*.log`-Dateien direkt im Zielverzeichnis (`realpath()`-Containment, striktes Überspringen von Symlinks und `.lock`-Dateien).
    * Führt bei Überschreitung von `$config->maxSizeBytes` (oder `--force` bei nicht-leerer Datei) eine exklusive `flock(LOCK_EX)`-gesicherte **`copytruncate`**-Rotation durch:
      1. Erneute Größenprüfung via `fstat()` unter aktivem Lock (Race-Condition-Schutz).
      2. Verschieben bestehender Generationen von alt nach neu (`N` entfernen, `N-1 → N`, …, `1 → 2`), tolerant für gemischte `.gz`- und unkomprimierte Archive bei geänderter `LOG_COMPRESS`-Konfiguration.
      3. Chunk-weises Streaming (64 KiB Puffer, konstanter RAM-Verbrauch auch bei großen Logdateien) in `<datei>.1.gz` (`gzopen(..., 'wb6')`, sofern `zlib` verfügbar) bzw. `<datei>.1` mit Dateirechten `0640`.
      4. In-Place-Trunkierung der aktiven Datei via `ftruncate($fh, 0)` + `rewind()` + `fflush()`, damit offene File-Handles von Apache/PHP/Worker nahtlos weiterloggen.
      5. Bereinigung überzähliger Generationen `> maxFiles` sowie Retention-Pruning für `install_report_YYYYMMDD_HHMMSS.{md,json}` (behält jeweils die neuesten `$installReportRetention` Dateien pro Endung).
    * Stellt `getLogDirectorySummary(?LogRotationConfigDto $config = null)` für `SystemHealthService` bereit.
* **Erweiterte Services (`App\Services\*`):**
  * `App\Services\SystemHealthService`: Ergänzt `getStorageInfo()` um Log-Verzeichnis-Metriken (`logs_total_bytes`, `logs_total_human`, `logs_largest_file`, `logs_largest_bytes`, `logs_status`) und erzeugt bei stark angewachsenen Logs (aktive Datei > 2× `LOG_MAX_SIZE_MB` oder Gesamtgröße > `max(250 MiB, 2 × maxSizeBytes × maxFiles)`) einen konkreten Handlungsschritt in `buildActionItems()`.
  * `App\Services\BareMetalSetupService`: Erweitert die generierte `logrotate`-Vorlage um `maxsize 25M` und `copytruncate`.
  * `App\Services\MaintenanceModeService`: Registriert `cron_log_rotation.lock` in `checkWorkerLocks()` für die Wartungsmodus-Drain-Prüfung.
* **CLI-Worker (`cli/`, `bin/`):**
  * `cli/cron_log_rotation.php`: Geschützt durch `CliGuard::assertCli()` (via `bootstrap_cli.php`) und exklusiven Überlappungs-Lock (`storage/logs/cron_log_rotation.lock`); unterstützt `--force`.
  * `bin/worker.php`: Registriert `cron_log_rotation.php` in `$periodicScripts` (damit automatisch aktiv in Docker `list-periodic`, `run-all` und `daemon`) sowie neues Subkommando `php bin/worker.php logs:rotate [--force]`.
* **Infrastruktur & Konfiguration:**
  * `docker/php-security.ini`: `ignore_repeated_errors = On`, `ignore_repeated_source = On`.
  * `docker-compose.yml`: `logging:`-Begrenzung (`driver: json-file`, `max-size: "${DOCKER_LOG_MAX_SIZE:-10m}"`, `max-file: "${DOCKER_LOG_MAX_FILE:-5}"`) auf allen Services (`app`, `worker`, `db`, `mailpit`).
  * `.env.example`: Neue Variablen `LOG_MAX_SIZE_MB=20`, `LOG_MAX_FILES=5`, `LOG_COMPRESS=true`, `LOG_INSTALL_REPORT_RETENTION=10`, `DOCKER_LOG_MAX_SIZE=10m`, `DOCKER_LOG_MAX_FILE=5`.

---

## 6. Controller, Views & API-Endpunkte

Keine neuen Web- oder API-Endpunkte. Bestehende System-Diagnose (`/admin/settings?tab=system`) zeigt neue `action_items` automatisch über die vorhandene Diagnose-Komponente an.

---

## 7. Sicherheits- & Datenschutzbewertung (Security by Design)

Gemäß [`.agents/rules/security_guidelines.md`](../../.agents/rules/security_guidelines.md) und [`docs/architecture_decisions.md`](../architecture_decisions.md):

- [x] **CLI-Guard & Lock-Schutz:** `cli/cron_log_rotation.php` nutzt `bootstrap_cli.php` (`CliGuard::assertCli()`) und `flock(LOCK_EX | LOCK_NB)`.
- [x] **Pfad-Containment & Symlink-Schutz:** `LogRotationService` prüft Zielverzeichnis via `realpath()`, ignoriert Symlinks (`is_link()`), fasst ausschließlich reguläre `*.log`-Dateien sowie strikt per Regex geprüfte Rotations-/Installationsbericht-Dateien innerhalb von `storage/logs/` an und setzt restriktive Dateirechte (`0640`).
- [x] **Ressourcen- & DoS-Schutz:** Chunk-basiertes Streaming (64 KiB) statt Voll-Einlesen in den RAM, geklemmte `.env`-Grenzwerte, Docker-`json-file`-Limits und PHP-Wiederholungsdämpfung (`ignore_repeated_errors`).
- [x] **Kein Zugriff auf Audit-Trail:** Revisionssichere Datenbank-Audit-Logs (`audit_logs`) bleiben vollständig unberührt (Append-Only gemäß Architekturregel 5).

---

## 8. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in allen neuen PHP-Klassen (`LogRotationConfigDto`, `LogRotationResultDto`, `LogRotationService`, `cli/cron_log_rotation.php`).
- [x] `copytruncate`-Rotation rotiert Dateien `>= maxSizeBytes` verlustfrei (inkl. Gzip-Komprimierung, Generationen-Shift, Bereinigung überzähliger Archive, gemischter `.gz`/unkomprimierter Bestände und `--force`).
- [x] Symlinks und `.lock`-Dateien werden strikt ignoriert.
- [x] `install_report_*.{md,json}` Retention behält exakt die neuesten N Berichte pro Dateityp.
- [x] `SystemHealthService` erkennt überdimensionierte Logs und erzeugt Handlungsempfehlungen.
- [x] `BareMetalSetupService` erzeugt `maxsize` + `copytruncate`; `docker/php-security.ini` & `docker-compose.yml` enthalten PHP-/Docker-Limits; `bin/worker.php list-periodic` enthält `cron_log_rotation.php`.
- [x] `php bin/verify_docs.php` (`Alle 14 Prüfungen bestanden!`) und `php bin/test.php` (`Fehlgeschlagen: 0`).
