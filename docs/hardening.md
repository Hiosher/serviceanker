# Härtung: PHP, Apache, IIS & Docker

> **Version:** 1.7.0  
> **Zielgruppe:** Systemadministratoren, IT-Sicherheitsbeauftragte, DevOps-Ingenieure & Revisoren  
> **Gültigkeitsbereich:** Produktions-Härtung für Docker, Linux (Apache/Nginx), Windows Server (IIS/PHP-FastCGI), Datenbanken & Transport-/Session-Sicherheit  
> **Verwandte Dokumente:** [Administrator-Handbuch](ADMIN_MANUAL.md) · [Technische Gesamtdokumentation](TECHNICAL_DOCUMENTATION.md) · [Berechtigungs- & Rollenreferenz](PERMISSIONS.md)

---

Dieses Dokument beschreibt die Sicherheitsmaßnahmen für den Betrieb von ServiceAnker in Docker sowie nativ unter Linux (Apache/Nginx) und Windows Server (IIS 10+ & PHP-FastCGI).

| Datei | Zweck |
|---|---|
| `Dockerfile` | Image-Aufbau, Modul-Härtung, Code-Rechte |
| `docker/apache-security.conf` | Apache-Härtung (via `a2enconf security-hardening`) |
| `docker/php-security.ini` | PHP-Härtung (geladen als `zz-security.ini`) |
| `public/.htaccess` | Apache Security-Header, Front-Controller-Routing |
| `public/web.config` | IIS 10+ Security-Header, Request-Filtering, URL-Rewrite auf `index.php` (F-059) |
| `docker-compose.yml` | Basis-Stack (Entwicklung/Test) mit Container-Härtung |
| `docker-compose.prod.yml` | Produktions-Override (ohne Bind-Mount, read-only) |
| `docker-compose.snap.yml` | Optionales Opt-in-Kompatibilitäts-Override für Ubuntu Snap-Docker (`security_opt: !reset []`) |

---

## 1. Apache

| Maßnahme | Wirkung |
|---|---|
| DocumentRoot = `/var/www/html/public` | Nur `public/` ist erreichbar, nicht `app/`, `.env`, `storage/` |
| Default-Seite (`index.html`) und `/icons` entfernt | Keine Standard-Seite, kein Fingerprinting |
| `ServerTokens Prod`, `ServerSignature Off` | Keine Versions-/OS-Informationen |
| `TraceEnable Off` | Kein Cross-Site-Tracing |
| `FileETag None` | Kein Inode-Leak über ETags |
| Module `autoindex`, `status`, `negotiation` deaktiviert | Kein Verzeichnislisting, kein `server-status` |
| `Options -Indexes` (`.htaccess`) | Doppelte Absicherung gegen Listing |
| Dotfiles und Endungen `.env .sql .bak .old .log .lock .md .ini .yml .sh …` gesperrt | Verhindert Auslieferung sensibler Dateien (`.well-known` ausgenommen) |
| `.git`, `.svn`, `.hg` gesperrt | Kein Repository-Leak |
| Nur Methoden `GET POST HEAD OPTIONS PUT PATCH DELETE` | Unbekannte Methoden werden abgewiesen |
| `Timeout 30`, `KeepAliveTimeout 5`, Limits für Header/Zeilen | Schutz gegen Slowloris und überlange Requests |
| `LimitRequestBody 25 MB` | Passend zu `post_max_size` |

### Security-Header

Gesetzt in `public/.htaccess`, `docker/apache-security.conf` und `app/Core/Response.php`:

| Header | Wert |
|---|---|
| `X-Frame-Options` | `DENY` |
| `X-Content-Type-Options` | `nosniff` |
| `Referrer-Policy` | `strict-origin-when-cross-origin` |
| `Permissions-Policy` | `geolocation=(), microphone=(), camera=(), payment=(), usb=()` |
| `Cross-Origin-Opener-Policy` | `same-origin` (`public/.htaccess`, `docker/apache-security.conf`) |
| `Cross-Origin-Resource-Policy` | `same-origin` (`public/.htaccess`, `docker/apache-security.conf`) |
| `Content-Security-Policy` | `default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'` (`public/.htaccess`, `docker/apache-security.conf` via `Header setifempty`, `public/web.config` via `<outboundRules>` auf `RESPONSE_Content_Security_Policy` `pattern="^$"`, `app/Core/Response.php`, `BareMetalSetupService`) |
| `Strict-Transport-Security` | Setzt `HttpsEnforcementMiddleware` (nur bei HTTPS, konfigurierbar) |

> [!NOTE]
> Sämtliche PHP-Views unter `views/` sind vollständig frei von `<script>`-Tags, `<style>`-Tags und Inline-Event-Handlern (`onclick=`, `onerror=`, `onload=`, `onchange=`, `onsubmit=` etc.), dynamische Link-Ziele werden über `safe_href()` bereinigt – dies wird durch Prüfungen 11 & 12 in `bin/verify_docs.php` erzwungen. Neue Inline-`style="..."`-Attribute sind untersagt (bestehende Legacy-Attribute werden schrittweise migriert). Externe Ressourcen, Framing und Plugins sind über die strikte CSP (`script-src 'self'`) gesperrt.

---

## 2. PHP

| Einstellung | Zweck |
|---|---|
| `php.ini-production` als Basis | Produktive Standardwerte |
| `expose_php = Off` | Kein `X-Powered-By` |
| `display_errors` (Entrypoint, abhängig von `APP_ENV`/`DISPLAY_ERRORS`) | In Produktion `Off` |
| `log_errors = On`, `ignore_repeated_errors = On`, `ignore_repeated_source = On`, `error_log` in `storage/logs/` | Fehler gehen in Logdatei statt zum Client; identische Wiederholungen pro Request werden gedämpft, und `LogRotationService` (`cli/cron_log_rotation.php`) rotiert `storage/logs/*.log` automatisch per `copytruncate` & Gzip |
| `allow_url_include = Off`, `allow_url_fopen = Off` | Keine Remote-Includes/-Dateizugriffe, Outbound läuft über cURL |
| `disable_functions` = `exec, passthru, shell_exec, system, proc_open, popen, pcntl_exec, show_source, highlight_file, dl` | Kein Shell-Zugriff bei Code-Injection |
| `open_basedir = /var/www/html:/tmp:/usr/local/lib/php` | Dateizugriffe auf die Anwendung beschränkt |
| `session.use_strict_mode`, `use_only_cookies`, `use_trans_sid=0` | Kein Session-Fixation über URL/fremde IDs |
| `session.cookie_httponly`, `cookie_samesite=Strict` | Cookie-Schutz, strikte Session-Sicherheit |
| `max_execution_time=30`, `max_input_time=30`, `max_input_vars=2000`, `memory_limit=256M`, `max_file_uploads=10` | Ressourcenlimits |
| `zend.assertions = -1`, `zend.exception_ignore_args = On` | Keine Assertions und keine Funktionsargumente in Exception-Stacktraces in Produktion |
| `imap.enable_insecure_rsh = Off` | Deaktiviert unsicheres IMAP-rsh/ssh-Tunneling auf PHP-Ebene |

Das `secure`-Flag des Session-Cookies setzt `app/Core/Session.php` abhängig von HTTPS, `APP_URL=https://…` oder `X-Forwarded-Proto: https` – Letzteres (ebenso wie `Request::isSecure()` und die Auflösung der realen Client-IP über den rechten nicht-vertrauenswürdigen Hop in `X-Forwarded-For`) jedoch ausschließlich, wenn `REMOTE_ADDR` in `TRUSTED_PROXIES` (IPs/CIDR-Netze über `UrlSafetyValidator::ipMatchesAllowlist()`) gelistet ist. Zusätzlich erzwingt `AuthMiddleware` serverseitige Idle- (`SESSION_IDLE_TIMEOUT`, Standard 60 Min., ohne Verlängerung durch Hintergrund-Polls) und Absolute-Session-Timeouts (`SESSION_ABSOLUTE_TIMEOUT`, Standard 12 Std.), prüft `RevisorReadOnlyMiddleware::enforce()` unmittelbar nach dem Live-DB-Rollensync und verhindert `public/index.php` das Anlegen von Session-Dateien für zustandslose APIs (`/api/v1/*`, `/api/scim/*`) sowie unauthentifizierte 404-Anfragen. `App\Core\RateLimiter` begrenzt zusätzlich Anmelde-, MFA-, Passwort-Reset- und KI-Anfragen per Sliding-Window.

> [!WARNING]
> `allow_url_fopen=Off` unterbindet direkte URL-Wrapper; sämtliche ausgehenden HTTP-Verbindungen in `OllamaClient` und `WebhookQueueService` nutzen ausschließlich gehärtetes cURL mit `UrlSafetyValidator` (DNS-Pinning, `execCurlBounded()`, keine `file_get_contents()`-Fallbacks). Passt ein Feature nicht zu `open_basedir`, muss die Zeile in `docker/php-security.ini` erweitert werden.

---

## 3. Docker-Image

- Das Image enthält kein `git` und kein `unzip` mehr, damit weniger Werkzeuge für Angreifer verfügbar sind.
- Der Anwendungscode, `/usr/local/etc/php/conf.d/serviceanker.ini` (`display_errors = ${DISPLAY_ERRORS}` ohne Laufzeit-`sed`) und `/usr/local/bin/serviceanker-entrypoint.sh` gehören `root` und sind für `www-data` ausschließlich les- bzw. ausführbar (`u=rwX,g=rX,o=` bzw. `644`/`755`).
- Schreibbar ist ausschließlich `storage/` (Owner `www-data`, Modus `770`; `storage/ssl/` wird beim Start strikt auf `700` und enthaltene Zertifikate/Keys auf `600` beschränkt). Sämtliche 12 Laufzeitverzeichnisse unter `storage/` sowie der Read-Only-Schutz aller Code- und Konfigurationspfade (`.`, `public/`, `public/index.php`, `.htaccess`/`web.config`, `app/`, `views/`, `cli/`, `bin/`, `database/`, `lang/`, `.env`) lassen sich im laufenden Betrieb direkt unter `/admin/settings/system?tab=system` verifizieren (`SystemHealthService`, `F-098`).
- Der Container läuft standardmäßig vollständig als Nicht-Root-Benutzer (`USER www-data`). Apache lauscht auf Port `8080` (kein `NET_BIND_SERVICE` erforderlich).
- `.dockerignore` hält `.env`, `.git`, `website/`, `site/`, `mkdocs*.yml`, `tests/`, `.agents/`, `AGENTS.md`, `GEMINI.md`, `storage/install/*`, `storage/procurement_attachments/*`, `storage/appearance/*`, `*.sqlite`/`*.db`, `*.crt`/`*.p12`/`*.pfx` und Laufzeitdaten aus dem Image. Das Verzeichnis `docs/` wird bewusst schreibgeschützt (`root:www-data`, außerhalb von `public/`) in das Image eingebettet, damit das RBAC-geschützte In-App-Dokumentations-Center (`/documentation/*`) auch im gehärteten Produktiv-Container (`docker-compose.prod.yml` ohne Bind-Mount) funktioniert.
- Der Entrypoint bricht außerhalb expliziter Dev-/Test-Modi (`local`, `dev`, `development`, `testing`) fail-closed mit Exit-Code `1` ab, wenn Standard-/leere Datenbankpasswörter (`secret_password`, `root_secret`, leer) oder kein `APP_KEY` gesetzt sind, liest `DB_HOST`/`DB_PORT` im Socket-Check über `getenv()` ohne Shell-Interpolation und überspringt `chown`-Aufrufe im unprivilegierten Modus. Ebenso verweigern `Database::createConnection()`, `cli/seed_irm.php` und `cli/seed.php` im Produktionsmodus Standard- oder leere DB-Passwörter per `RuntimeException`/Exit `1`.
- Das Basis-Image regelmäßig neu bauen (`docker compose build --pull --no-cache`) und scannen, z. B. mit Trivy.

---

## 4. Docker Compose

### Basis (`docker-compose.yml`)

| Maßnahme | Wirkung |
|---|---|
| `cap_drop: ALL` & `security_opt: no-new-privileges:true` | Vollständiger Entzug aller Linux-Capabilities (inkl. Bounding-Set) und Blockade von Privilegienerweiterungen (`setuid`/`setgid`) auf allen Services (`app`, `worker`, `db`, `mailpit`) |
| `pids_limit: 256` & `mem_limit` | Schutz gegen Fork-Bombs und Speichererschöpfung (inkl. `db` mit `1g` Limit und minimalen MySQL-Capabilities) |
| `logging: json-file` (`DOCKER_LOG_MAX_SIZE=10m`, `DOCKER_LOG_MAX_FILE=5`) | Begrenzt `stdout`/`stderr`-Containerlogs für alle Services (`app`, `worker`, `db`, `mailpit`) gegen Datenträger-Überlauf |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD` in `.env` + Entrypoint-Check & `MYSQL_PWD`-Healthcheck | Unabhängige kryptografische Passwörter (`deploy.sh`/`deploy.ps1`); in `APP_ENV=production` brechen Entrypoint, `Database::createConnection()` und Seeder bei Standard- oder leeren Passwörtern sowie fehlendem `APP_KEY` strikt ab; der DB-Healthcheck nutzt `MYSQL_PWD` statt CLI-`-p`-Argumenten |
| Datenbank-Port an `127.0.0.1` gebunden (`DB_BIND_IP`) | DB nicht von außen erreichbar |
| Mailpit nur im Profil `dev`, an `127.0.0.1` gebunden & gepinnt (`v1.35.2`) | Kein Mailpit in Produktion; auch im Dev-Modus nur lokal erreichbar |
| Begrenztes `tmpfs` (`docker-compose.prod.yml`) | `/tmp:rw,noexec,nosuid,nodev,size=64m` (`app`) bzw. `size=32m` (`worker`) verhindert Speicher-/Inode-DoS |
| Harmonisierte Security-Header & `Header setifempty` | Einheitliches `X-Frame-Options: DENY` und `frame-ancestors 'none'` über PHP (`Response`), Apache (`.htaccess`/`apache-security.conf` via `Header setifempty`, bewahrt `CSP: sandbox` bei Downloads) und IIS (`web.config`) |
| Healthcheck für die App | Erkennt ausgefallene Container (Port 8080 `/login`) |

### Produktion (`docker-compose.prod.yml`)

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build
```

Die Deployment-Skripte `deploy.sh` und `deploy.ps1` aktivieren `docker-compose.prod.yml` bei Auswahl des Produktivbetriebs automatisch (und übergeben MySQL-Passwörter ausschließlich über `MYSQL_PWD`/Stdin statt per `-p` auf der Kommandozeile). Voraussetzung ist Docker Compose ab Version 2.24 (wegen `!override` und `!reset`). Bei Verwendung der integrierten MySQL-Datenbank starten beide Skripte zunächst `db`, prüfen bestehende Volume-Zugangsdaten gegen `.env`, provisionieren in `.env` bereits konfigurierte Least-Privilege-Benutzer (`DB_MIGRATION_*` sowie optional `DB_AUDIT_READONLY_*`) automatisch in zwei Durchläufen über `cli/generate_db_grants.php` (vor dem App-Start für DDL-Migrationen und nach dem App-Start zur Finalisierung der Tabellen-Grants inkl. Append-Only-Schutz auf `audit_logs`), warten auf einen fehlerfreien HTTP-Start (`2xx`/`3xx` auf `/login`), geben bei einer interaktiven Erstinstallation außerhalb von CI-Umgebungen die generierten Einmal-Initialpasswörter für `admin` und `admin2` im Terminal aus (ohne Dateipersistenz) und synchronisieren den Container-Installationsbericht zurück auf den Host.

| Maßnahme | Wirkung |
|---|---|
| Kein Bind-Mount, Code aus dem Image | Quellcode im Container nicht veränderbar |
| `storage` als benanntes Volume | Nur Laufzeitdaten sind persistent und schreibbar |
| `read_only: true` + `tmpfs` für `/tmp`, `/var/run/apache2`, `/var/lock/apache2` | Unveränderbares Root-Dateisystem mit berechtigten Runtime-Verzeichnissen (`uid=33,gid=33,mode=0775`) |
| App-Port nur an `127.0.0.1` | Zugriff nur über den Reverse Proxy (`127.0.0.1:${APP_PORT:-8080}:8080`) |
| DB-Port wird nicht veröffentlicht | Datenbank nur im Docker-Netz erreichbar |
| `AUTO_MIGRATE` und `AUTO_SEED` standardmäßig `false` | Migrationen nur kontrolliert (`docker compose exec app php cli/migrate.php`) |
| `mem_limit: 512m` | Ressourcenbegrenzung |

### Ubuntu Snap-Docker & AppArmor (`docker-compose.snap.yml`)

Bei Docker-Installationen über **Ubuntu Snap** (`/var/snap/docker/...`) läuft der Docker-Daemon im strikten Snap-AppArmor-Profil (`snap.docker.dockerd`). In Kombination mit `security_opt: [no-new-privileges:true]` lehnt der Linux-Kernel den AppArmor-Profilwechsel beim ersten `execve()` aller Container mit `exec ...: operation not permitted` (Exit-Code `255`) ab.

* **Empfohlene Lösung für den Produktivbetrieb:** Wechsle vom Snap-Paket auf das offizielle **Docker-Engine-APT-Paket (`docker-ce`, `docker-ce-cli`, `containerd.io`, `docker-compose-plugin`)** (bestehende Docker-Volumes vor `sudo snap remove docker` sichern!). Damit greifen `no-new-privileges:true`, `cap_drop: ALL` und das `docker-default`-AppArmor-Profil ohne Einschränkung zusammen.
* **Explizites Opt-in-Override für Snap-Docker-Hosts:** `deploy.sh` erkennt Snap-Docker automatisch im Pre-Flight-Check (`docker info --format '{{.DockerRootDir}}'`) und bricht standardmäßig **fail-closed** mit Migrationshinweis ab. Für lokale oder vorübergehende Snap-Docker-Umgebungen lässt sich das Override `docker-compose.snap.yml` explizit bestätigen (interaktive Auswahl `[2]` bzw. `./deploy.sh --allow-snap-docker`). Es setzt ausschließlich `security_opt` via `!reset []` zurück; alle übrigen Härtungen (`cap_drop: ALL`, minimale `cap_add` für `db`, `read_only: true`, begrenzte `tmpfs`, `USER www-data`, `pids_limit`, `mem_limit` und Localhost-Bindung) bleiben unverändert wirksam:

```bash
# Produktion (nur als Übergangslösung auf Snap-Docker; Compose >= 2.24):
docker compose -f docker-compose.yml -f docker-compose.prod.yml -f docker-compose.snap.yml up -d --build

# Entwicklung auf Snap-Docker:
docker compose -f docker-compose.yml -f docker-compose.snap.yml up -d --build
```

---

---

## 5. RDBMS-Härtung, Privilegientrennung & Audit-Trail-Schutz (F-030)

Zur Einhaltung von BSI IT-Grundschutz, CIS Database Benchmarks und ISO/IEC 27001 unterstützt ServiceAnker ein striktes **3-User-Rollenmodell** auf Datenbankebene nach dem **Principle of Least Privilege**:

| Rolle / Benutzer | Zweck & Berechtigungsebene | Typische Credentials in `.env` |
|---|---|---|
| **1. Migration-User** (`serviceanker_migrator`) | Volle DDL- & DML-Rechte (`ALL PRIVILEGES` bzw. `db_owner`). Wird exklusiv von `bin/migrate.php` zur Schema-Erstellung und -Aktualisierung genutzt. | `DB_MIGRATION_USERNAME`, `DB_MIGRATION_PASSWORD` |
| **2. Runtime- / App-User** (`serviceanker_app`) | Minimale DML-Rechte (`SELECT, INSERT, UPDATE, DELETE`) für Web-Applikation und Hintergrund-Worker. **DDL-Rechte sind vollständig entzogen.** Auf der Tabelle `audit_logs` sind jegliches `UPDATE`, `DELETE`, `DROP` und `TRUNCATE` RDBMS-seitig untersagt (**Append-Only**). | `DB_USERNAME`, `DB_PASSWORD` |
| **3. Auditor- / Revisor-User** (`serviceanker_auditor`) | Reiner Lesezugriff (`SELECT`) auf `audit_logs` für externe Auditoren, Compliance-Beauftragte und SIEM-Kopplungen. | `DB_AUDIT_READONLY_USERNAME`, `DB_AUDIT_READONLY_PASSWORD` |

### 5.1 Erhalt der Transaktions-Atomarität (ACID)
Damit Fachänderungen (z. B. Statuswechsel eines Tickets) und der zugehörige Eintrag in `audit_logs` in derselben Datenbanktransaktion (`$pdo->beginTransaction()`) festgeschrieben werden können, schreibt der Runtime-User beide Tabellen über dieselbe Datenbankverbindung. Durch den RDBMS-seitigen Entzug von Modifikations- und Löschrechten auf `audit_logs` ist das Revisions-Log dennoch manipulationssicher geschützt.

### 5.2 Automatischer SQL-Grant-Generator (`bin/generate_db_grants.php`)
Vorgefertigte Berechtigungsskripte für MySQL/MariaDB, PostgreSQL und MS SQL Server können über die WebGUI (`/admin/settings?tab=database`) oder die CLI generiert werden (`F-030`, `F-064`):

```bash
# Docker Compose (integrierte MySQL-DB) – inkl. .env-Snippet & Schritt-für-Schritt-Anleitung:
php bin/generate_db_grants.php --driver=mysql --db=serviceanker --env=docker-local --output=/tmp/serviceanker_grants.sql
docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -u root' < /tmp/serviceanker_grants.sql

# PostgreSQL (z. B. Linux Bare-Metal oder externe DB)
php bin/generate_db_grants.php --driver=pgsql --db=serviceanker --app-user=serviceanker_app --migrator-user=serviceanker_migrator --env=linux --instructions

# Microsoft SQL Server (z. B. Windows Server IIS)
php bin/generate_db_grants.php --driver=sqlsrv --db=serviceanker --app-user=serviceanker_app --migrator-user=serviceanker_migrator --env=windows --instructions
```

### 5.3 Konfiguration in `.env` & Aktivierung im Docker-Stack
Werden `DB_MIGRATION_USERNAME` und `DB_MIGRATION_PASSWORD` nicht gesetzt, greift `bin/migrate.php` transparent auf `DB_USERNAME` zurück (volle Rückwärtskompatibilität):

```dotenv
# Runtime-User (Least Privilege)
DB_USERNAME=serviceanker_app
DB_PASSWORD=StarkesAppPasswort123!

# Dedizierter Migrations-User (DDL)
DB_MIGRATION_USERNAME=serviceanker_migrator
DB_MIGRATION_PASSWORD=StarkesMigratorPasswort123!

# Optionaler Read-Only Revisor-User
DB_AUDIT_READONLY_USERNAME=serviceanker_auditor
DB_AUDIT_READONLY_PASSWORD=StarkesAuditorPasswort123!
```

> [!IMPORTANT]
> **Docker Compose & MySQL/MariaDB (`.env`-Übernahme, `AUTO_MIGRATE`, Tabellen-Grants):**
> 1. In `docker-compose.yml` und `docker-compose.prod.yml` werden `DB_*`-Variablen beim Container-Start per `env_file` / `environment:` gesetzt (`Env::load()` überschreibt gesetzte Prozess-Variablen nicht). Nach Anpassung der Host-`.env` müssen die Container daher zwingend neu erzeugt werden (`docker compose up -d --force-recreate app worker`, bzw. mit `-f docker-compose.yml -f docker-compose.prod.yml`) – ein bloßes `docker compose restart` reicht nicht.
> 2. Da `cli/migrate.php` beim Start `CREATE TABLE IF NOT EXISTS schema_migrations` (DDL) ausführt und in `docker-compose.yml` `AUTO_MIGRATE=true` aktiv ist, müssen `DB_MIGRATION_USERNAME` und `DB_MIGRATION_PASSWORD` **vor** dem Container-Recreate in der Host-`.env` stehen.
> 3. Im Docker-Netzwerk verbinden sich `app` und `worker` über Container-IPs; bei MySQL ist daher als Host-Filter `'%'` (oder das Docker-Subnetz) statt `'localhost'` erforderlich.
> 4. **MySQL/MariaDB Append-Only-Umsetzung:** Da MySQL/MariaDB kein `REVOKE UPDATE, DELETE ON db.audit_logs` gegen `db.*` erlaubt (`ERROR 1147`), setzt das generierte Skript vorherige Vollrechte zurück (`REVOKE ALL PRIVILEGES, GRANT OPTION`), vergibt `SELECT, INSERT, EXECUTE ON db.*` und erteilt `UPDATE, DELETE` per temporärer Stored Procedure nur auf bestehende Nicht-Audit-Tabellen. Nach Erst-Migrationen oder Updates mit neuen Tabellen das idempotente Skript einfach erneut ausführen.
> 5. **Bestehende Benutzer & `.env`-Duplikate:** Beim Setzen eigener Passwörter synchronisiert der Generator bestehende Konten (`ALTER USER` / `ALTER LOGIN`). In `.env` bestehende `DB_*`-Zeilen stets **ersetzen** (nicht doppelt anhängen), da Docker Compose sonst den letzten Wert nutzt, PHP CLI-Skripte (`Env::load()`) jedoch den ersten.

---

## 6. Betrieb & Checkliste

- [ ] `.env` mit eigenen, starken Werten für `DB_PASSWORD`, `DB_ROOT_PASSWORD` und `APP_KEY` (`openssl rand -hex 32`) sowie Dateirechten `0600` anlegen (`BareMetalSetupService`, `DatabaseMigrationService` und `deploy.sh` setzen `0600` automatisch). In `APP_ENV=production` und jeder anderen Umgebung außerhalb expliziter Dev-/Test-Modi (`local`, `dev`, `development`, `testing`) verweigern `Crypto`, `Database`, Entrypoint und Seeder unsichere Defaults bzw. fehlenden `APP_KEY` strikt (Fail-Closed).
- [ ] **Geheimnisschutz at-rest & SSRF-Schutz:** Sämtliche Integrations-Secrets (u. a. Webhooks, LLM-API-Keys, LDAP/Mail/SCIM/CMDB) werden AES-256-GCM-verschlüsselt mit zweckgebundener Schlüsselableitung (`Crypto::derivePurposeKey`) gespeichert; ausgehende Verbindungen und Host-Prüfungen durchlaufen `UrlSafetyValidator` (inkl. IPv4-mapped/NAT64/Teredo/6to4-IPv6-Filterung und DNS-Pinning via `CURLOPT_RESOLVE`).
- [ ] **Downloads & Links:** Unvertrauenswürdige Anhänge und SVG-Outputs werden mit `Content-Security-Policy: sandbox` und `X-Content-Type-Options: nosniff` ausgeliefert; dynamische UI-Links durchlaufen `View::safeHref()`.
- [ ] RDBMS-Privilegientrennung (F-030) über `php bin/generate_db_grants.php` generieren und in der Datenbank ausführen.
- [ ] `DB_MIGRATION_USERNAME` und `DB_MIGRATION_PASSWORD` in `.env` hinterlegen und `bin/migrate.php` testen.
- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `DISPLAY_ERRORS=Off`, `COMPOSE_PROFILES` leer.
- [ ] Reverse Proxy (Traefik, Caddy oder nginx) mit TLS vorschalten, `X-Forwarded-Proto` sowie `X-Forwarded-For` setzen und Proxy-IP bzw. Subnetz zwingend in `TRUSTED_PROXIES` eintragen. `APP_URL=https://…` und bei Bedarf `TRUSTED_HOSTS` sowie `SESSION_IDLE_TIMEOUT`/`SESSION_ABSOLUTE_TIMEOUT` konfigurieren.
- [ ] Produktive Datenbank-TLS-Parameter prüfen (`DB_TRUST_SERVER_CERTIFICATE=false` für MSSQL, `DB_SSL_MODE=require` oder `verify-full` für PostgreSQL, optional `DB_SSL_CA` für MySQL/MariaDB).
- [ ] Bei aktiviertem KI-Modul sicherstellen, dass vertrauliche Service-Center ausschließlich mit lokalem Ollama betrieben werden (externe Cloud-LLMs werden für vertrauliche Center automatisch blockiert; bei nicht-vertraulichen Centern maskiert `AiPromptSanitizer` zusätzlich IPv6, Tokens, Karten und Personennamen und schließt interne Notizen aus).
- [ ] HTTPS-Erzwingung und HSTS in den Systemeinstellungen aktivieren, sobald TLS stabil läuft.
- [ ] Für ausgehende Webhooks/Konnektoren in On-Premise-Netzen `ALLOW_PRIVATE_NETWORK_URLS=false` belassen und interne Ziele gezielt über `PRIVATE_NETWORK_ALLOWLIST` freigeben (Cloud-Metadaten bleiben immer blockiert).
- [ ] Für jeden aktiven externen CMDB-Connector ein verschlüsseltes Webhook-Secret (`webhook_secret_encrypted`) hinterlegen (`POST /api/cmdb/external/webhook` erzwingt `X-Webhook-Timestamp` ±300 s, `HMAC-SHA256("<timestamp>.<body>")` und 360-s-Replay-Cache; keine unsignierten Bearer-/Secret-Fallbacks).
- [ ] CMDB-API-Keys (`/admin/cmdb/api-keys`) und Monitoring-Tokens (`/admin/webhooks`) nach dem Least-Privilege-Prinzip auf erlaubte Endpunkte (`discovery`/`sbom`), Gerätetypen, Standorte, CI-Nummernpräfixe bzw. gezieltes CMDB-Auto-Link einschränken.
- [ ] API-Endpunkte (`X-API-Key`, SCIM 2.0) zusätzlich per IP-Allowlist am Proxy einschränken (z. B. auf interne Monitoring-/ERP-/IdP-Netze); die Applikation erzwingt zusätzlich Fail-Closed-Rate-Limits auf Login, `(IP + Identifier)`-Paaren, MFA, OIDC, SCIM (inkl. 2-MiB-Body-Limit), Monitoring und Webhooks sowie Lazy Sessions ohne Session-Datei-Anlage bei anonymen `GET`-Aufrufen.
- [ ] Rate-Limiting für `/login` und `/forgot-password` am Proxy ergänzen (Schutz vor DoS/Brute-Force vor dem DB-Zugriff).
- [ ] Backups von `db_data` (via `mysqldump --single-transaction`) und `app_storage` einrichten.
- [ ] Bei Multi-Node-Setups, Kubernetes oder geteiltem Netzwerkspeicher (`storage/` auf NFS/SMB/CIFS bzw. Shared-Webhosting-Cluster) `LOCK_BACKEND=db` in `.env` setzen (verbindungsgebundene Datenbank-Advisory-Locks statt `flock` auf Netzlaufwerken) und die Lock-Hygiene per `php bin/worker.php locks:check --prune --strict` verifizieren.
- [ ] Images regelmäßig aktualisieren und scannen (z. B. via Trivy).

### Verifikation

```bash
curl -sI http://localhost:8080/ | grep -iE "server|x-powered|content-security|x-frame"
curl -s -o /dev/null -w "%{http_code}\n" http://localhost:8080/index.html   # erwartet 404 (Front-Controller)
curl -s -o /dev/null -w "%{http_code}\n" http://localhost:8080/.env         # erwartet 403
curl -s -o /dev/null -w "%{http_code}\n" http://localhost:8080/icons/       # erwartet 404
docker compose exec app php -i | grep -E "expose_php|disable_functions|open_basedir"
docker compose exec app apache2ctl -M | grep -E "autoindex|status|negotiation"   # keine Treffer
docker compose exec app whoami   # erwartet: www-data
```

---

## 7. Windows Server mit IIS 10+ & PHP-FastCGI (F-059)

Für den nativen Betrieb unter Microsoft Windows Server (2019 / 2022 / 2025) mit IIS 10+ und PHP (Non-Thread-Safe x64 via FastCGI) stellt ServiceAnker eine gehärtete `public/web.config` sowie automatisierte Generatoren im `BareMetalSetupService` (`.\deploy.ps1 --iis` bzw. `php cli/setup_baremetal.php --iis`) bereit:

| Maßnahme | Umsetzung & Wirkung |
|---|---|
| Physical Path = `<BasePath>\public` | Nur `public\` ist über IIS erreichbar; `app\`, `storage\`, `database\` und `.env` liegen außerhalb des Webroots |
| `<requestFiltering removeServerHeader="true">` | Unterdrückt den `Server: Microsoft-IIS/...`-Header ab IIS 10.0 |
| `<remove name="X-Powered-By" />` | Entfernt `X-Powered-By` im IIS Response-Header |
| `<directoryBrowse enabled="false" />` | Verhindert jegliches Verzeichnislisting im IIS |
| `<verbs allowUnlisted="false">` | Erlaubt strikt nur `GET, POST, HEAD, OPTIONS, PUT, PATCH, DELETE` |
| `<fileExtensions>` & `<hiddenSegments>` | Blockiert `.env .sql .bak .old .orig .swp .log .lock .md .dist .ini .yml .yaml .sh .ps1 .bat` sowie `.git`, `.svn`, `.hg`, `storage`, `app`, `database`, `cli`, `bin` |
| `maxAllowedContentLength="26214400"` | Begrenzt Request-Bodies auf 25 MB (synchron zu `post_max_size = 25M`) |
| `<outboundRules>` (`RESPONSE_Content_Security_Policy`, `pattern="^$"`) | Setzt die strikte Default-CSP nur dann, wenn PHP noch keinen eigenen Header gesetzt hat – bewahrt `Content-Security-Policy: sandbox` bei Downloads und SVG-Vorschauen (CI-geprüft in `bin/verify_docs.php`) |
| Isolierte `ApplicationPoolIdentity` & `icacls` (`serviceanker-iis-setup.ps1`) | AppPool läuft ohne Managed Code (`managedRuntimeVersion=""`) unter `IIS AppPool\<SiteName>`; NTFS-Rechte gewähren `RX` (Read & Execute) auf den Code und `M` (Modify) ausschließlich auf `storage\` und `var\run\` |
| `serviceanker-php-iis.ini` | Setzt `cgi.force_redirect = 0`, `cgi.fix_pathinfo = 1`, `fastcgi.impersonate = 1`, `fastcgi.logging = 0`, `open_basedir` und `disable_functions` |
| `serviceanker-windows-worker-tasks.ps1` | Registriert die Hintergrund-Jobs (`bin/worker.php run-all` jede Minute, `MultipleInstances IgnoreNew`, sowie `gdpr:cleanup` täglich um 02:30 Uhr) in der Windows-Aufgabenplanung |

---

## 8. Betrieb einer öffentlichen Demo-Instanz (F-073)

Wenn ServiceAnker öffentlich als Evaluierungs- oder Demo-Instanz (z. B. `demo.serviceanker.org`, auch auf Shared Webhosting ohne Hintergrundworker) bereitgestellt wird, gelten folgende Härtungsmaßnahmen:

| Maßnahme | Umsetzung & Sicherheitswirkung |
|---|---|
| `APP_ENV=production` + `APP_DEMO_MODE=true` | Behält Fail-Closed-Sicherheitsstandards (`APP_KEY`, gehärtete Cookies, CSP) bei und aktiviert gleichzeitig die Demo-Sandbox |
| Automatische Outbound-Sperre | `UrlSafetyValidator`, `SmtpQueueService` und `ImapIngestService` blockieren im Demo-Modus sämtliche ausgehenden HTTP-, SMTP-, IMAP-, MS-Graph-, LDAP-, OIDC-, Webhook-, i-doit- und KI-Verbindungen (Schutz vor Spam-Relaying & SSRF) |
| Geschützte Demo-Standardkonten & -Rollen | Bearbeitung, Kennwort-/MFA-Änderung, Rollenwechsel und Deaktivierung für alle 7 Seed-Konten sowie Änderungen an Standard-/Systemrollen (`RoleService`) sind serverseitig und in der UI schreibgeschützt |
| Datenschutz-Sperre (`audit.view_ip`) | Das Recht `audit.view_ip` wird im Demo-Modus weder bei Seeding/Reset noch an eigene Rollen vergeben und in `Session::hasPermission()` strikt auf `false` gezwungen (kein Auslesen fremder Besucher-IPs im Audit-Log) |
| Schnittstellen-, Webhook- & Verzeichnisdienst-Sperre | `DemoModeRestrictionMiddleware` schaltet LDAP/AD, OIDC/SSO, SCIM 2.0, Webhooks, E-Mail-Postfächer, externe CMDB/Discovery-APIs, KI-/LLM-Backends, SSL/HTTPS und DSGVO-Bereinigung im Demo-Modus serverseitig auf Leseansicht (HTTP 403 für Schreib-/Trigger-Requests) |
| System-Schutzsperren | Wartungsmodus (`MaintenanceModeService`) und Live-Datenbank-Migration (`DatabaseMigrationService`) sind im Demo-Modus gesperrt; reale DB-Hosts, -Namen und -Benutzer werden in `DatabaseMigrationService`, `DatabaseGrantGeneratorService` und `DatabaseMigrationApiController` durch neutrale Demo-Platzhalter ersetzt |
| Automatisierter Reset | Tägliche Bereinigung über `php cli/reset_demo.php` oder optional per `POST /api/demo/reset` mit starkem `DEMO_RESET_TOKEN` (`openssl rand -hex 32`, mindestens 32 Zeichen, zeitkonstanter Vergleich via `hash_equals()`, `DB_MIGRATION_USERNAME`-Unterstützung, `flock`-Schutz gegen parallele Läufe, temporäres Wartungs-Flag, `ignore_user_abort(true)` und ephemere Zufallspasswörter auf allen 7 Demo-Konten) |
| Rechtliche Transparenz | `APP_SOURCE_URL` (AGPL-3.0 § 13), `APP_HOMEPAGE_URL`, `APP_IMPRINT_URL` und `APP_PRIVACY_URL` im Footer verlinken |

---

## 9. Anwendungs-, Identitäts- & Transport-Invarianten (Security-Audit Phase 1 & 2)

Über die Container- und Webserver-Härtung hinaus erzwingt ServiceAnker im Anwendungskern folgende produktive Sicherheitsinvarianten:

| Bereich | Produktive Sicherheitsinvariante |
|---|---|
| **Fail-Closed Kryptografie & DB** | `Crypto`, `Database::createConnection()`, Seeder (`cli/seed.php`, `cli/seed_irm.php`) und Container-Entrypoint verweigern fehlende `APP_KEY`- oder Standard-Passwörter einheitlich außerhalb expliziter Dev-/Test-Umgebungen (`local`, `dev`, `development`, `testing`). Entschlüsselungsfehler in LLM-, Webhook- und i-doit-Konnektoren schlagen strikt fail-closed fehl (kein Klartext-/Chiffretext-Fallback). |
| **Anti-Credential-Rebinding** | Gespeicherte Secrets für OIDC, LDAP und E-Mail-Postfächer werden bei Host-, Port-, Client-ID-, Bind-DN-, CA- oder TLS-Downgrade-Änderungen verworfen bzw. blockiert; OAuth-Token-Caches werden bei Client-/Secret-Wechsel geleert. |
| **OIDC & MFA** | OIDC erzwingt außerhalb Dev/Test strikt `https://`, bindet JWKs an `alg` und EC-Kurve (`ES256`/`P-256`, `ES384`/`P-384`, `ES512`/`P-521`), übernimmt UserInfo nur bei exaktem `sub`-Treffer (OIDC Core 5.3.2) und verschlüsselt das `SERVICEANKER_OIDC_TX`-Cookie per AES-256-GCM. MFA-Resets privilegierter Konten erfordern einen aktiven Systemadministrator; TOTP-Setup-Codes sind sofort gegen Replay gesperrt. |
| **Ausgehender Transport & SSRF** | Ausgehende HTTP-Clients nutzen ausschließlich cURL mit DNS-Auflösungspflicht (`requireDnsResolution: true`), IP-Pinning (`CURLOPT_RESOLVE`), Redirect-Sperre und Antwortgrößen-Obergrenzen (`UrlSafetyValidator::execCurlBounded()`). `ImapIngestService` nutzt `/validate-cert` + Flag-Allowlist; `SmtpClient` erzwingt explizit TLS 1.2+/1.3 mit Zertifikatsprüfung; `Database::buildDsnAndOptions()` prüft `ssl_mode`, `host` und `database` strikt. |
| **4AP, Rollen & Vertrauliche Center** | `User::$roleSlug` trennt System-Admin (`roles.slug === 'admin'`) strikt von `base_role`; SCIM/LDAP/OIDC können keine 4AP-Rollen automatisch vergeben; 4AP-Übergänge laufen atomar (`WHERE status = 'pending'`). Vertrauliche Service-Center (`is_confidential = 1`) sind fail-closed über Tickets, Changes, Problems, Beschaffung, CMDB, Status-Broadcasts, Mail-Monitor, KI-Zusammenfassungen und KPI-Reporting isoliert. |

### 9.1 Vertiefte Härtung (Security-Audit Phase 4)

Im Rahmen des umfassenden Code- & Infrastruktur-Audits wurden zusätzliche Defense-in-Depth-Invarianten über alle Schichten verankert:

| Bereich | Produktive Sicherheitsinvariante |
|---|---|
| **Verzeichnis-Sync & Service-Center-Provenienz** | `service_center_users.source` (Migration `098`) trennt `manual`-, `ldap`- und `scim`-Zuweisungen explizit. LDAP- und SCIM-Synchronisationen prunen ausschließlich eigene verwaltete Einträge, fügen niemals vertrauliche Service-Center (`is_confidential = 1`) automatisch hinzu und schützen manuelle Mitgliedschaften. |
| **CAB-Integrität & Mandantengrenzen** | Risiko-relevante Change-Felder (`risk_level`, `impact_analysis`, `implementation_plan`, `backout_plan`, `service_center_id`, `category`, `change_type`) sind nach CAB-Freigabe (`SCHEDULED`/`IMPLEMENTING`/`PIR_REVIEW`) schreibgeschützt (Änderungen erfordern Rücksetzung nach `ASSESSMENT`). Cross-Entity-Endpunkte (CMDB-Graph, Mail-Monitor, VEX/CSV/PDF-Berichte, Webhook-Tokens, Problem-Bulk-Resolve, Beschaffungs-Interne-Kommentare, IRM-Kampagnen) erzwingen durchgängig `allowedServiceCenterIds` und `role_slug === 'admin'`. |
| **Atomarer Lockout & Fail-Closed-Krypto** | Login- und MFA-Fehlversuche werden atomar in der Datenbank hochgezählt (`UserRepository::incrementFailedLoginAttempt()`). Webhooks (`WebhookQueueItem`, `WebhookSubscription`) und LLM-Konfigurationen (`LlmConfiguration`) halten rohen Chiffretext im Speicher und erzwingen strikt fail-closed Entschlüsselung (`resolveSecretTokenOrFail()`, `resolveApiKeyOrFail()`). |
| **Ausgehender Transport, Uploads & Parser** | CSAF-Feed-Discovery und Defender-TVM-Pagination begrenzen Folgeabrufe auf Same-Origin (Auth-Header werden bei Origin-Wechsel entfernt) und deckeln Request-Anzahlen. ZIP-Imports nutzen Streaming-Extraktion (`getStreamIndex`), PDF-Extraktion prüft ein kumulatives 10-MB-/100-Stream-Budget, `JsonParser` begrenzt Größe/Tiefe/Zeilen und `Request::rawBody()` deckelt JSON-Payloads auf 5 MB. `MarkdownHelper` setzt `rel="noopener noreferrer"` nach der Attribut-Schleife, blockiert `/\`/`/%5c` und expandiert Codeblock-Platzhalter niemals innerhalb von HTML-Tags. |
| **CI/CD, Webserver, Container & CLI** | Alle GitHub-Actions-Workflows pinnen Actions auf verifizierte 40-stellige Commit-SHAs und setzen Top-Level `permissions: {}`. Apache/IIS nutzen case-insensitive Dotfile-Sperren mit `(?!well-known(?:/|$))` und `Header always setifempty` inkl. Fehlerseiten-CSP. `docker-compose.yml` bindet den Web-Port standardmäßig auf `127.0.0.1` (`APP_BIND_IP`), `bin/serviceanker-linux-sbom.sh` erzwingt `--proto '=https'` standardmäßig, und `cli/generate_db_grants.php` schützt Zieldateien gegen Symlinks (`is_link` + `xb` + `rename()`). |

---

## 10. Offene Punkte & Roadmap

- [x] **Eliminierung von Inline-JS & Strikte Script-CSP:** Vollständig umgesetzt über alle PHP-Views (`0` `<script>`, `0` `<style>`, `0` `on*=`-Handler; automatisiert geprüft durch Check 11 & 12 in `bin/verify_docs.php`).
- [ ] **Legacy-CSP-Ratchet `style-src 'unsafe-inline'`:** Verbleibende Inline-`style="..."`-Attribute in Legacy-Views sowie dynamische Chart-/Fortschrittsbalken werden schrittweise auf Token-Klassen umgestellt, sodass `style-src 'unsafe-inline'` perspektivisch entfallen kann. Alle nicht-sensitiven UI-Status-Cookies (`theme.js`, `table_viewport.js`, `sidebar.js`) setzen bei HTTPS bedingt das `; Secure`-Flag.
- **Web Application Firewall (WAF):** ModSecurity / OWASP Core Rule Set bzw. Coraza WAF sollte am **Reverse Proxy** (Caddy/Nginx) implementiert werden, um den Anwendungscontainer schlank zu halten.
- [x] **Container als Nicht-Root betreiben:** Vollständig umgesetzt (`USER www-data`, Apache `Listen 8080`, `cap_drop: ALL`, Standard-Bindung `APP_BIND_IP=127.0.0.1`).
- [x] **Docker-Basis-Images & MkDocs-Build-Abhängigkeiten per SHA-256 pinnen:** Umgesetzt für `php:8.4.29-apache-bookworm`, `mysql:8.4.13.1` und `axllent/mailpit:v1.35.2` in `Dockerfile` und `docker-compose.yml` sowie via `pip install --require-hashes -r website/requirements-docs.txt` in den GitHub-Actions-Workflows (automatisiert geprüft durch Check 12 in `bin/verify_docs.php`).
