# [F-064] Umgebungsspezifische Installations- & Härtungsanleitungen für Datenbank-Grants & `.env`

* **Status:** ✅ Abgeschlossen
* **ITIL v4 Practice:** Information Security Management, Service Design, Release & Deployment Management, Continual Improvement
* **Verwandte Features:** F-016 (Externe Unternehmens-Datenbanken & Live-Migrationsassistent), F-020 (Nativer Bare-Metal-Setup-Assistent), F-030 (Datenbank-Privilegien-Trennung & Audit-Härtung), F-059 (Windows Server IIS & PHP-FastCGI Deployment)

---

## 1. Fachliche Zielsetzung & User Stories

### Problemstellung / Motivation
Im Administrationsbereich unter `/admin/settings?tab=database` (sowie im CLI-Generator `cli/generate_db_grants.php`) generiert ServiceAnker SQL-Berechtigungsskripte und `.env`-Snippets für das 3-User-Rollenmodell (`F-030`). Der bisherige Hinweis (*„Führe das SQL-Skript … aus, hinterlege die Zeilen in deiner `.env`-Datei und führe `php bin/migrate.php` aus“*) ist jedoch plattformneutral gehalten und berücksichtigt entscheidende Betriebsbesonderheiten nicht:
* **Docker Compose (`docker-compose.yml` & `docker-compose.prod.yml`):**
  * `.env`-Änderungen auf dem Host greifen nicht durch `docker compose restart`, weil `env_file` / `environment:` die Variablen beim Container-Start bereits im Prozess setzen (`Env::load()` überschreibt gesetzte Umgebungsvariablen nicht; in `docker-compose.prod.yml` existiert zudem kein Bind-Mount auf `.env` und `read_only: true`). Es ist zwingend ein **Container-Recreate** (`docker compose up -d --force-recreate app worker`) nötig.
  * Im integrierten Docker-MySQL-Profil (`local-db`) ist Port `3306` nur an `127.0.0.1` gebunden bzw. in `docker-compose.prod.yml` via `ports: !reset []` komplett geschlossen; das Grant-Skript wird per `MYSQL_ROOT_PASSWORD` über `docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -u root' < serviceanker_grants.sql` eingespielt. Existierende DB-User (wie `serviceanker_user` aus `MYSQL_USER`) erhalten bei expliziten Passwörtern automatisch `ALTER USER` / `ALTER LOGIN`, während bestehende `.env`-Einträge ersetzt (nicht doppelt angehängt) werden müssen.
  * Im Docker-Netzwerk verbinden sich `app` und `worker` über Container-IPs; der MySQL-Host-Filter muss daher `%` (bzw. das Docker-Subnetz) statt `localhost` lauten.
  * Bei aktivem `AUTO_MIGRATE=true` (`docker-compose.yml`) führt der Entrypoint beim Start automatisch `cli/migrate.php` aus (inkl. `CREATE TABLE IF NOT EXISTS schema_migrations` als DDL) – `DB_MIGRATION_*` muss daher **vor** dem Recreate in `.env` eingetragen sein; der manuelle Aufruf lautet `docker compose exec app php bin/migrate.php`.
* **Linux Bare-Metal (Apache/Nginx + Systemd) & Windows Server (IIS + PHP-FastCGI):**
  * Auf Bare-Metal/IIS gelten eigene Befehle für `mysql`/`psql`/`sqlcmd`, Dateischutz (`chmod 600 .env`), Service-Neustarts (`systemctl restart serviceanker-worker.service` bzw. `Restart-WebAppPool`) und die direkte Ausführung von `php bin/migrate.php`.
* **Host-Filter vs. Schema im UI:**
  * Das kombinierte Feld `#gen-host` übergab bisher immer `host` statt bei PostgreSQL/MS SQL Server `schema` zu befüllen, und schlug für Bare-Metal nicht automatisch `localhost` bzw. für Docker `%` vor.

### User Stories
* **Als Systemadministrator im Docker-Betrieb** möchte ich beim Generieren von Grant-Skripten und `.env`-Snippets sofort die exakten `docker compose`-Befehle (inkl. Hinweis auf `--force-recreate`, `exec -T db` und `docker-compose.prod.yml`) erhalten, damit keine stillen Fehlkonfigurationen entstehen.
* **Als Administrator auf Linux Bare-Metal oder Windows IIS** möchte ich zielgerichtete Anweisungen und passende Standardwerte (`Host-Filter` bzw. `Schema`) für meine Infrastruktur erhalten und bei Bedarf zwischen allen Umgebungen umschalten können.
* **Als DevOps-Ingenieur** möchte ich über `php bin/generate_db_grants.php --env=...` auch auf der Kommandozeile umgebungsspezifische Hinweise und `.env`-Snippets erzeugen lassen können.

---

## 2. Rollen & Berechtigungen (RBAC)

Es werden keine neuen Berechtigungen benötigt; der Zugriff bleibt an die bestehenden Datenbank- und Systemverwaltungsrechte geknüpft:

| Rolle | Berechtigung / Sichtbarkeit | Betroffene Berechtigungen |
| :--- | :--- | :--- |
| **Admin** | Vollzugriff auf `/admin/settings?tab=database`, `POST /api/admin/database/generate-grants` und `cli/generate_db_grants.php` | `system.settings`, `admin.database.manage` |
| **Teamlead / Agent / Approver / Requester / Revisor** | Kein Zugriff auf Datenbank-Härtung & Migration | – |

---

## 3. Datenbank-Design & Migrationen

Für diese Konfigurations-, Service- und GUI-Erweiterung sind **keine Datenbank-Migrationen** erforderlich.

---

## 4. Domänen-Schicht (Enums, Models, DTOs)

Gemäß **Architekturregel 1, 2 & 3** (`declare(strict_types=1);`, Backed Enums, `readonly class` DTOs):

* **Backed Enum (`App\Enums\DeploymentEnvironment`):**
  * `docker_local` (*Docker Compose – Integrierte DB (`local-db`)*)
  * `docker_external` (*Docker Compose – Externe DB*)
  * `linux_bare_metal` (*Linux Bare-Metal – Apache / Nginx*)
  * `windows_iis` (*Windows Server – IIS & PHP-FastCGI*)
  * Methoden: `label()`, `shortLabel()`, `isDocker()`, `defaultMysqlHostFilter()`, `fromString(?string $value)`, `detectCurrent(...)`.
* **DTO (`App\DTOs\Database\GenerateDatabaseGrantsDto`):**
  * Abwärtskompatible Erweiterung um `public ?string $environment = null`.

---

## 5. Service-Layer, CLI & Schnittstellen

* **`App\Services\DatabaseGrantGeneratorService`:**
  * Automatische Erkennung der aktiven Installationsumgebung (`detectEnvironment()`, prüft `/.dockerenv`, `CONTAINER_ROLE`, `DB_DRIVER`, `DB_HOST`, `COMPOSE_PROFILES`, OS/IIS).
  * Generierung strukturierter, umgebungs- und treiberspezifischer Anweisungen (`buildEnvironmentInstructions()`) für alle 4 Umgebungen (inkl. konkreter SQL-Ausführungs-, `.env`-Aktivierungs- und Migrationsbefehle sowie kontextbezogener Warnungen, z. B. bei `docker_local` mit PostgreSQL/MSSQL, MySQL `Host-Filter = localhost` im Docker-Betrieb oder `APP_ENV=production`).
  * Umgebungsspezifische Kommentar-Header im generierten SQL-Skript und in `generateEnvSnippet()`.
* **`App\Services\DatabaseMigrationService`:**
  * Erweiterung von `getMaskedActiveDatabaseInfo()` um Laufzeitumgebung (`environment`, `environment_label`, `is_docker`, `env_writable`) sowie klare Rückmeldung in `validateAndFinalize()`, falls `.env` in einem schreibgeschützten Docker-Container (`docker-compose.prod.yml`) nicht beschreibbar ist oder Container via `docker compose up -d --force-recreate app worker` neu erstellt werden müssen.
* **CLI (`cli/generate_db_grants.php` / `bin/generate_db_grants.php`):**
  * Neue Optionen `--env=<docker-local|docker-external|linux|windows>`, `--env-snippet` und `--instructions` (Ausgabe nach `--output=<file>` bzw. explizit anforderbar, während Standard-`stdout` für SQL-Pipes sauber ausführbares SQL bleibt).

---

## 6. Controller, Views & API-Endpunkte

* **`App\Controllers\Admin\SystemSettingsController`:**
  * Übergibt die automatisch erkannte Umgebung (`$dbEnvironment`, `$dbEnvironments`, `$isDockerEnv`, `$envWritable`) an `views/admin/settings/index.php`.
* **`App\Controllers\Api\DatabaseMigrationApiController`:**
  * `POST /api/admin/database/generate-grants` verarbeitet `environment` (und korrekt getrennt `host` für MySQL vs. `schema` für PostgreSQL/MSSQL) und liefert `environment`, `environment_label`, `detected_environment` sowie `instructions` für alle 4 Umgebungen im JSON-Response.
* **View & Vanilla JS (`views/admin/settings/index.php`, `public/assets/js/modules/admin_settings.js`, `public/assets/css/components.css`):**
  * Auswahlfeld `Installationsumgebung *` (`#gen-environment`) im Grant-Generator mit automatischer Vorbelegung und intelligenter Synchronisation von `MySQL Host-Filter` (`%` vs. `localhost`) bzw. `Datenbank-Schema` (`public` / `dbo`).
  * Interaktiver Umgebungs-Umschalter im Ergebnisbereich (`#hardening-env-tabs`) für *Docker (Integrierte DB)*, *Docker (Externe DB)*, *Linux Bare-Metal* und *Windows IIS* mit Schritt-für-Schritt-Anleitung und 1-Klick-Kopier-Buttons je Kommando.
  * Kompakte Umgebungs- & `.env`-Schreibstatus-Metadaten in Tab 9 sowie Docker-Recreate-Hinweis im Live-Migrationsassistenten (strikt ohne `<script>`, `<style>`, Inline-Event-Handler, `#hex`-Werte oder Emojis gemäß `docs/gui_guidelines.md`).

---

## 7. Abnahmekriterien & Testfälle

- [x] Strikte Typisierung (`declare(strict_types=1);`) in `DeploymentEnvironment` sowie allen angepassten DTOs, Services und Controllern.
- [x] Keine Superglobals außerhalb der Controller-Schicht.
- [x] `DatabasePrivilegeHardeningTest` deckt Umgebungserkennung, Host-Filter-Vorgaben, `.env`-Snippets, strukturierte Umgebungsanleitungen (Docker Local, Docker External, Linux Bare-Metal, Windows IIS) sowie neue CLI-Flags ab.
- [x] Alle Views erfüllen `docs/gui_guidelines.md` (0 Verstöße).
- [x] `php bin/verify_docs.php && php bin/test.php` laufen ohne Fehler durch.
