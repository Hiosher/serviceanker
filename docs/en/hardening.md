# Hardening: PHP, Apache, IIS & Docker

> **Version:** 1.8.0  
> **Target Audience:** System Administrators, Information Security Officers, DevOps Engineers & Auditors (Revisors)  
> **Scope:** Production hardening for Docker, Linux (Apache/Nginx), Windows Server (IIS/PHP-FastCGI), databases & transport/session security  
> **Related Documents:** [Administrator Manual](ADMIN_MANUAL.md) · [Complete Technical Documentation](TECHNICAL_DOCUMENTATION.md) · [Permissions & Roles Reference](PERMISSIONS.md)

---

This document describes the security hardening measures for running ServiceAnker in Docker as well as natively on Linux (Apache/Nginx) and Windows Server (IIS 10+ & PHP-FastCGI).

| File | Purpose |
|---|---|
| `Dockerfile` | Image build, module hardening, code file permissions |
| `docker/apache-security.conf` | Apache hardening (loaded via `a2enconf security-hardening`) |
| `docker/php-security.ini` | PHP hardening (loaded as `zz-security.ini`) |
| `public/.htaccess` | Apache security headers, front-controller routing |
| `public/web.config` | IIS 10+ security headers, Request Filtering, URL Rewrite to `index.php` (F-059) |
| `docker-compose.yml` | Base stack (development/testing) with container hardening |
| `docker-compose.prod.yml` | Production override (no bind mount, read-only root filesystem) |
| `docker-compose.snap.yml` | Optional opt-in compatibility override for Ubuntu Snap Docker (`security_opt: !reset []`) |

---

## 1. Apache

| Measure | Effect |
|---|---|
| DocumentRoot = `/var/www/html/public` | Only `public/` is web-accessible, never `app/`, `.env`, or `storage/` |
| Default page (`index.html`) and `/icons` removed | No default welcome page, reduced fingerprinting surface |
| `ServerTokens Prod`, `ServerSignature Off` | Suppresses version and OS details |
| `TraceEnable Off` | Prevents Cross-Site Tracing (XST) |
| `FileETag None` | Prevents inode leakage via ETags |
| Modules `autoindex`, `status`, `negotiation` disabled | No directory listing, no `server-status` exposure |
| `Options -Indexes` (`.htaccess`) | Defense-in-depth against directory listing |
| Dotfiles and extensions `.env .sql .bak .old .log .lock .md .ini .yml .sh …` blocked | Prevents serving sensitive files (`.well-known` exempted) |
| `.git`, `.svn`, `.hg` blocked | Prevents repository metadata leakage |
| Only HTTP methods `GET POST HEAD OPTIONS PUT PATCH DELETE` allowed | Unknown or dangerous HTTP methods are rejected |
| `Timeout 30`, `KeepAliveTimeout 5`, header/line limits | Mitigates Slowloris and oversized requests |
| `LimitRequestBody 25 MB` | Aligned with PHP `post_max_size` |

### Security Headers

Configured in `public/.htaccess`, `docker/apache-security.conf`, and `app/Core/Response.php`:

| Header | Value |
|---|---|
| `X-Frame-Options` | `DENY` |
| `X-Content-Type-Options` | `nosniff` |
| `Referrer-Policy` | `strict-origin-when-cross-origin` |
| `Permissions-Policy` | `geolocation=(), microphone=(), camera=(), payment=(), usb=()` |
| `Cross-Origin-Opener-Policy` | `same-origin` (`public/.htaccess`, `docker/apache-security.conf`) |
| `Cross-Origin-Resource-Policy` | `same-origin` (`public/.htaccess`, `docker/apache-security.conf`) |
| `Content-Security-Policy` | `default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'` (`public/.htaccess`, `docker/apache-security.conf` via `Header setifempty`, `public/web.config` via `<outboundRules>` matching `RESPONSE_Content_Security_Policy` `pattern="^$"`, `app/Core/Response.php`, `BareMetalSetupService`) |
| `Strict-Transport-Security` | Set by `HttpsEnforcementMiddleware` (HTTPS only, configurable) |

> [!NOTE]
> All PHP views under `views/` are completely free of `<script>` tags, `<style>` tags, and inline event handlers (`onclick=`, `onerror=`, `onload=`, `onchange=`, `onsubmit=`, etc.), and dynamic link targets are sanitized via `safe_href()`—enforced automatically by Checks 11 & 12 in `bin/verify_docs.php`. New inline `style="..."` attributes are prohibited (existing legacy attributes are being migrated incrementally). External resources, framing, and plugins are blocked via the strict CSP (`script-src 'self'`).

---

## 2. PHP

| Setting | Purpose |
|---|---|
| Based on `php.ini-production` | Hardened production defaults |
| `expose_php = Off` | Suppresses the `X-Powered-By` header |
| `display_errors` (entrypoint, governed by `APP_ENV`/`DISPLAY_ERRORS`) | `Off` in production |
| `log_errors = On`, `ignore_repeated_errors = On`, `ignore_repeated_source = On`, `error_log` in `storage/logs/` | Errors are written to log files instead of sent to the client; duplicate warnings per request are suppressed, and `LogRotationService` (`cli/cron_log_rotation.php`) rotates `storage/logs/*.log` automatically via `copytruncate` & gzip |
| `allow_url_include = Off`, `allow_url_fopen = Off` | Disables remote includes and URL file wrappers; outbound traffic uses cURL |
| `disable_functions` = `exec, passthru, shell_exec, system, proc_open, popen, pcntl_exec, show_source, highlight_file, dl` | Prevents shell execution in case of code injection |
| `open_basedir = /var/www/html:/tmp:/usr/local/lib/php` | Restricts filesystem access to the application paths |
| `session.use_strict_mode`, `use_only_cookies`, `use_trans_sid=0` | Prevents session fixation via URLs or attacker-supplied IDs |
| `session.cookie_httponly`, `cookie_samesite=Strict` | Cookie protection and strict session security |
| `max_execution_time=30`, `max_input_time=30`, `max_input_vars=2000`, `memory_limit=256M`, `max_file_uploads=10` | Resource and DoS limits |
| `zend.assertions = -1`, `zend.exception_ignore_args = On` | Disables assertions and strips function arguments from exception stack traces in production |
| `imap.enable_insecure_rsh = Off` | Disables insecure IMAP rsh/ssh tunneling at the PHP level |

The `secure` flag on the session cookie is set by `app/Core/Session.php` depending on HTTPS, `APP_URL=https://…`, or `X-Forwarded-Proto: https`—the latter (just like `Request::isSecure()` and resolving the real client IP via the right-most untrusted hop in `X-Forwarded-For`) is honored exclusively when `REMOTE_ADDR` is listed in `TRUSTED_PROXIES` (IPs/CIDR subnets checked via `UrlSafetyValidator::ipMatchesAllowlist()`). In addition, `AuthMiddleware` enforces server-side idle (`SESSION_IDLE_TIMEOUT`, default 60 min, excluding background polls) and absolute session timeouts (`SESSION_ABSOLUTE_TIMEOUT`, default 12 h), executes `RevisorReadOnlyMiddleware::enforce()` immediately after live DB role sync, and `public/index.php` avoids creating session files for stateless APIs (`/api/v1/*`, `/api/scim/*`) and unauthenticated 404 requests. `App\Core\RateLimiter` additionally throttles login, MFA, password-reset, and AI endpoints via a sliding window.

> [!WARNING]
> `allow_url_fopen=Off` blocks direct URL file wrappers; all outbound HTTP calls in `OllamaClient` and `WebhookQueueService` exclusively use hardened cURL via `UrlSafetyValidator` (DNS pinning, `execCurlBounded()`, no `file_get_contents()` fallbacks). If a custom feature needs access outside `open_basedir`, extend the directive in `docker/php-security.ini`.

---

## 3. Docker Image

- The image no longer includes `git` or `unzip`, reducing post-exploitation tooling available to an attacker.
- Application source code, `/usr/local/etc/php/conf.d/serviceanker.ini` (`display_errors = ${DISPLAY_ERRORS}` without runtime `sed`), and `/usr/local/bin/serviceanker-entrypoint.sh` are owned by `root` and remain read-/execute-only for `www-data` (`u=rwX,g=rX,o=` / `644` / `755`).
- Only `storage/` is writable (owner `www-data`, mode `770`; `storage/ssl/` is strictly locked down to `700` and contained keys/certificates to `600` on startup). All 12 runtime directories under `storage/` as well as read-only protection for application code and configuration paths (`.`, `public/`, `public/index.php`, `.htaccess`/`web.config`, `app/`, `views/`, `cli/`, `bin/`, `database/`, `lang/`, `.env`) can be verified live under `/admin/settings/system?tab=system` (`SystemHealthService`, `F-098`).
- By default, the container runs entirely as a non-root user (`USER www-data`). Apache listens on port `8080` (no `NET_BIND_SERVICE` capability required).
- `.dockerignore` excludes `.env`, `.git`, `website/`, `site/`, `mkdocs*.yml`, `tests/`, `.agents/`, `AGENTS.md`, `GEMINI.md`, `storage/install/*`, `storage/procurement_attachments/*`, `storage/appearance/*`, `*.sqlite`/`*.db`, `*.crt`/`*.p12`/`*.pfx`, and runtime data from the build context and image. The `docs/` directory is intentionally packaged read-only (`root:www-data`, outside `public/`) so the RBAC-protected in-app Documentation Center (`/documentation/*`) works seamlessly inside hardened production containers (`docker-compose.prod.yml` without bind mounts).
- Outside explicit dev/test modes (`local`, `dev`, `development`, `testing`), the entrypoint fails closed with status code `1` if default or empty database passwords (`secret_password`, `root_secret`, empty) or a missing `APP_KEY` are detected, reads `DB_HOST`/`DB_PORT` via `getenv()` without shell interpolation during the socket check, and skips `chown` calls when running unprivileged. Likewise, `Database::createConnection()`, `cli/seed_irm.php`, and `cli/seed.php` reject default or empty DB passwords in production mode via `RuntimeException`/exit code `1`.
- Rebuild the base image regularly (`docker compose build --pull --no-cache`) and scan it for vulnerabilities (e.g., with Trivy).

---

## 4. Docker Compose

### Base (`docker-compose.yml`)

| Measure | Effect |
|---|---|
| `cap_drop: ALL` & `security_opt: no-new-privileges:true` | Drops all Linux capabilities (including bounding set) and blocks privilege escalation (`setuid`/`setgid`) across all services (`app`, `worker`, `db`, `mailpit`) |
| `pids_limit: 256` & `mem_limit` | Mitigates fork bombs and memory exhaustion (including `db` with `1g` limit and minimal MySQL capabilities) |
| `logging: json-file` (`DOCKER_LOG_MAX_SIZE=10m`, `DOCKER_LOG_MAX_FILE=5`) | Bounds `stdout`/`stderr` container logs across all services (`app`, `worker`, `db`, `mailpit`) to prevent disk exhaustion |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD` in `.env` + entrypoint check & `MYSQL_PWD` healthcheck | Independent cryptographic passwords (`deploy.sh`/`deploy.ps1`); under `APP_ENV=production`, entrypoint, `Database::createConnection()`, and seeders fail closed on default or empty passwords and missing `APP_KEY`; DB healthcheck uses `MYSQL_PWD` instead of `-p` CLI arguments |
| Database port bound to `127.0.0.1` (`DB_BIND_IP`) | Database is not externally reachable |
| Mailpit limited to the `dev` profile, bound to `127.0.0.1` & pinned (`v1.35.2`) | No Mailpit in production; local-only even in dev mode |
| Bounded `tmpfs` (`docker-compose.prod.yml`) | `/tmp:rw,noexec,nosuid,nodev,size=64m` (`app`) and `size=32m` (`worker`) prevent memory/inode exhaustion |
| Harmonized security headers & `Header setifempty` | Consistent `X-Frame-Options: DENY` and `frame-ancestors 'none'` across PHP (`Response`), Apache (`.htaccess`/`apache-security.conf` via `Header setifempty`, preserving `CSP: sandbox` on downloads), and IIS (`web.config`) |
| App healthcheck | Detects unhealthy containers (port 8080 `/login`) |

### Production (`docker-compose.prod.yml`)

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --build
```

Both `deploy.sh` and `deploy.ps1` automatically enable `docker-compose.prod.yml` when Production mode is selected (and pass MySQL credentials strictly via `MYSQL_PWD`/stdin instead of `-p` CLI arguments). Requires Docker Compose v2.24 or later (for `!override` and `!reset` support). When using the integrated MySQL database, both scripts start `db` first, validate existing volume credentials against `.env`, automatically provision any pre-configured Least-Privilege accounts (`DB_MIGRATION_*` and optional `DB_AUDIT_READONLY_*`) in two passes via `cli/generate_db_grants.php` (before starting `app` for DDL migrations and after startup to finalize per-table grants including append-only protection on `audit_logs`), wait for a verified HTTP startup (`2xx`/`3xx` on `/login`), display newly generated one-time initial passwords for `admin` and `admin2` only on interactive non-CI terminals (never persisted to files), and copy the container installation report back to the host.

| Measure | Effect |
|---|---|
| No bind mount; code served from image | Source code inside the container is immutable |
| `storage` as a named volume | Only runtime data is persistent and writable |
| `read_only: true` + `tmpfs` for `/tmp`, `/var/run/apache2`, `/var/lock/apache2` | Immutable root filesystem with properly owned runtime directories (`uid=33,gid=33,mode=0775`) |
| App port bound to `127.0.0.1` only | Access strictly through the reverse proxy (`127.0.0.1:${APP_PORT:-8080}:8080`) |
| DB port not published | Database reachable only inside the Docker network |
| `AUTO_MIGRATE` and `AUTO_SEED` default to `false` | Controlled migrations only (`docker compose exec app php cli/migrate.php`) |
| `mem_limit: 512m` | Memory resource cap |

### Ubuntu Snap Docker & AppArmor (`docker-compose.snap.yml`)

When Docker is installed via the **Ubuntu Snap package** (`/var/snap/docker/...`), `dockerd` runs inside the strict Snap AppArmor profile (`snap.docker.dockerd`). Combining this with `security_opt: [no-new-privileges:true]` causes the Linux kernel to reject the AppArmor profile transition on the first `execve()` for every container with `exec ...: operation not permitted` (exit code `255`).

* **Recommended solution for production:** Migrate from the Snap package to the official **Docker Engine APT repository (`docker-ce`, `docker-ce-cli`, `containerd.io`, `docker-compose-plugin`)** (back up existing Docker volumes before running `sudo snap remove docker`). This allows `no-new-privileges:true`, `cap_drop: ALL`, and the `docker-default` AppArmor profile to work together without compromise.
* **Explicit opt-in override for Snap Docker hosts:** `deploy.sh` automatically detects Snap Docker during its pre-flight check (`docker info --format '{{.DockerRootDir}}'`) and aborts **fail-closed** by default with migration guidance. For local or temporary Snap Docker hosts, `docker-compose.snap.yml` can be enabled explicitly (interactive option `[2]` or `./deploy.sh --allow-snap-docker`). It resets only `security_opt` via `!reset []`; all remaining hardening controls (`cap_drop: ALL`, minimal `cap_add` for `db`, `read_only: true`, bounded `tmpfs`, `USER www-data`, `pids_limit`, `mem_limit`, and localhost-only bindings) remain fully active:

```bash
# Production (temporary workaround on Snap Docker only; Compose >= 2.24):
docker compose -f docker-compose.yml -f docker-compose.prod.yml -f docker-compose.snap.yml up -d --build

# Development on Snap Docker:
docker compose -f docker-compose.yml -f docker-compose.snap.yml up -d --build
```

---

## 5. RDBMS Hardening, Privilege Separation & Audit Trail Protection (F-030)

To comply with BSI IT-Grundschutz, CIS Database Benchmarks, and ISO/IEC 27001, ServiceAnker supports a strict **3-user database role model** following the **Principle of Least Privilege**:

| Role / User | Purpose & Privilege Scope | Typical `.env` Credentials |
|---|---|---|
| **1. Migration User** (`serviceanker_migrator`) | Full DDL & DML privileges (`ALL PRIVILEGES` or `db_owner`). Used exclusively by `bin/migrate.php` for schema creation and upgrades. | `DB_MIGRATION_USERNAME`, `DB_MIGRATION_PASSWORD` |
| **2. Runtime / App User** (`serviceanker_app`) | Minimal DML privileges (`SELECT, INSERT, UPDATE, DELETE`) for the web application and background workers. **All DDL privileges are revoked.** On the `audit_logs` table, any `UPDATE`, `DELETE`, `DROP`, or `TRUNCATE` is prohibited at the RDBMS level (**Append-Only**). | `DB_USERNAME`, `DB_PASSWORD` |
| **3. Auditor / Revisor User** (`serviceanker_auditor`) | Read-only access (`SELECT`) to `audit_logs` for external auditors, compliance officers, and SIEM integrations. | `DB_AUDIT_READONLY_USERNAME`, `DB_AUDIT_READONLY_PASSWORD` |

### 5.1 Preserving Transactional Atomicity (ACID)
So that domain changes (such as a ticket status transition) and the corresponding `audit_logs` entry can be committed within the same database transaction (`$pdo->beginTransaction()`), the Runtime User writes to both tables over the same database connection. Because modification and deletion privileges on `audit_logs` are revoked at the RDBMS level, the Audit Log remains tamper-proof nonetheless.

### 5.2 Automated SQL Grant Generator (`bin/generate_db_grants.php`)
Ready-to-run privilege scripts for MySQL/MariaDB, PostgreSQL, and MS SQL Server can be generated via the Web UI (`/admin/settings?tab=database`) or the CLI (`F-030`, `F-064`):

```bash
# Docker Compose (integrated MySQL DB) – incl. .env snippet & step-by-step instructions:
php bin/generate_db_grants.php --driver=mysql --db=serviceanker --env=docker-local --output=/tmp/serviceanker_grants.sql
docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -u root' < /tmp/serviceanker_grants.sql

# PostgreSQL (e.g., Linux bare-metal or external DB)
php bin/generate_db_grants.php --driver=pgsql --db=serviceanker --app-user=serviceanker_app --migrator-user=serviceanker_migrator --env=linux --instructions

# Microsoft SQL Server (e.g., Windows Server IIS)
php bin/generate_db_grants.php --driver=sqlsrv --db=serviceanker --app-user=serviceanker_app --migrator-user=serviceanker_migrator --env=windows --instructions
```

### 5.3 Configuration in `.env` & Activation in the Docker Stack
If `DB_MIGRATION_USERNAME` and `DB_MIGRATION_PASSWORD` are not set, `bin/migrate.php` transparently falls back to `DB_USERNAME` (full backward compatibility):

```dotenv
# Runtime User (Least Privilege)
DB_USERNAME=serviceanker_app
DB_PASSWORD=StrongAppPassword123!

# Dedicated Migration User (DDL)
DB_MIGRATION_USERNAME=serviceanker_migrator
DB_MIGRATION_PASSWORD=StrongMigratorPassword123!

# Optional Read-Only Auditor User
DB_AUDIT_READONLY_USERNAME=serviceanker_auditor
DB_AUDIT_READONLY_PASSWORD=StrongAuditorPassword123!
```

> [!IMPORTANT]
> **Docker Compose & MySQL/MariaDB (`.env` Reloading, `AUTO_MIGRATE`, Table Grants):**
> 1. In `docker-compose.yml` and `docker-compose.prod.yml`, `DB_*` variables are injected at container startup via `env_file` / `environment:` (`Env::load()` does not overwrite already-set process environment variables). After editing the host `.env`, you must recreate the containers (`docker compose up -d --force-recreate app worker`, or with `-f docker-compose.yml -f docker-compose.prod.yml`)—a simple `docker compose restart` is not sufficient.
> 2. Because `cli/migrate.php` executes `CREATE TABLE IF NOT EXISTS schema_migrations` (DDL) on startup and `docker-compose.yml` defaults to `AUTO_MIGRATE=true`, `DB_MIGRATION_USERNAME` and `DB_MIGRATION_PASSWORD` must be present in the host `.env` **before** recreating the containers.
> 3. Inside the Docker network, `app` and `worker` connect from container IPs; for MySQL, use `'%'` (or the Docker subnet) as the host filter instead of `'localhost'`.
> 4. **MySQL/MariaDB Append-Only Implementation:** Since MySQL/MariaDB does not allow `REVOKE UPDATE, DELETE ON db.audit_logs` against a wildcard `db.*` grant (`ERROR 1147`), the generated script revokes previous blanket privileges (`REVOKE ALL PRIVILEGES, GRANT OPTION`), grants `SELECT, INSERT, EXECUTE ON db.*`, and grants `UPDATE, DELETE` exclusively on existing non-audit tables via a temporary stored procedure. After initial migrations or upgrades introducing new tables, simply re-run the idempotent script.
> 5. **Existing Users & Duplicate `.env` Entries:** When setting custom passwords, the generator updates existing accounts (`ALTER USER` / `ALTER LOGIN`). Always **replace** existing `DB_*` lines in `.env` rather than appending duplicates, because Docker Compose reads the last value whereas PHP CLI scripts (`Env::load()`) read the first.

---

## 6. Operations & Checklist

- [ ] Create `.env` with unique, strong values for `DB_PASSWORD`, `DB_ROOT_PASSWORD`, and `APP_KEY` (`openssl rand -hex 32`) with file mode `0600` (`BareMetalSetupService`, `DatabaseMigrationService`, and `deploy.sh` apply `0600` automatically). Under `APP_ENV=production` and any environment outside explicit dev/test modes (`local`, `dev`, `development`, `testing`), `Crypto`, `Database`, the entrypoint, and seeders strictly reject insecure defaults or a missing `APP_KEY` (Fail-Closed).
- [ ] **Secrets-at-Rest & SSRF Protection:** All integration secrets (including webhooks, LLM API keys, LDAP/Mail/SCIM/CMDB credentials) are encrypted at rest with AES-256-GCM using purpose-bound key derivation (`Crypto::derivePurposeKey`); outbound connections and host validations pass through `UrlSafetyValidator` (including IPv4-mapped/NAT64/Teredo/6to4 IPv6 filtering and DNS pinning via `CURLOPT_RESOLVE`).
- [ ] **Downloads & Links:** Untrusted file attachments and SVG outputs are served with `Content-Security-Policy: sandbox` and `X-Content-Type-Options: nosniff`; dynamic UI links are sanitized through `View::safeHref()`.
- [ ] Generate RDBMS privilege separation scripts (F-030) via `php bin/generate_db_grants.php` and apply them in the database.
- [ ] Configure `DB_MIGRATION_USERNAME` and `DB_MIGRATION_PASSWORD` in `.env` and test `bin/migrate.php`.
- [ ] Set `APP_ENV=production`, `APP_DEBUG=false`, `DISPLAY_ERRORS=Off`, and leave `COMPOSE_PROFILES` empty.
- [ ] Place a TLS-terminating reverse proxy (Traefik, Caddy, or Nginx) in front of the app, forward `X-Forwarded-Proto` and `X-Forwarded-For`, and explicitly add the proxy IP or subnet to `TRUSTED_PROXIES`. Set `APP_URL=https://…` and configure `TRUSTED_HOSTS`, `SESSION_IDLE_TIMEOUT`, and `SESSION_ABSOLUTE_TIMEOUT` as needed.
- [ ] Verify production database TLS settings (`DB_TRUST_SERVER_CERTIFICATE=false` for MSSQL, `DB_SSL_MODE=require` or `verify-full` for PostgreSQL, optional `DB_SSL_CA` for MySQL/MariaDB).
- [ ] When the AI module is enabled, operate confidential service centers exclusively with local Ollama (external cloud LLMs are automatically blocked for confidential centers; for non-confidential centers, `AiPromptSanitizer` additionally masks IPv6, tokens, card numbers, and person names while excluding internal staff notes).
- [ ] Enable HTTPS enforcement and HSTS in System Settings once TLS is running stably.
- [ ] For outbound webhooks and connectors in on-premise networks, keep `ALLOW_PRIVATE_NETWORK_URLS=false` and allowlist specific internal targets via `PRIVATE_NETWORK_ALLOWLIST` (cloud metadata endpoints always remain blocked).
- [ ] Configure an encrypted webhook secret (`webhook_secret_encrypted`) for every active external CMDB connector (`POST /api/cmdb/external/webhook` mandates `X-Webhook-Timestamp` ±300 s, `HMAC-SHA256("<timestamp>.<body>")`, and a 360 s replay cache; unsigned Bearer/Secret fallbacks are rejected).
- [ ] Scope CMDB API keys (`/admin/cmdb/api-keys`) and monitoring tokens (`/admin/webhooks`) per least privilege to specific endpoints (`discovery`/`sbom`), CI types, locations, CI number prefixes, and explicit CMDB auto-link permissions.
- [ ] Additionally restrict API endpoints (`X-API-Key`, SCIM 2.0) via IP allowlisting on the reverse proxy (e.g., internal monitoring/ERP/IdP subnets); the application enforces fail-closed rate limits across login, `(IP + identifier)` pairs, MFA, OIDC, SCIM (including a 2 MiB body cap), monitoring, and webhooks, as well as lazy sessions that never create session files on anonymous `GET` requests.
- [ ] Add rate limiting for `/login` and `/forgot-password` on the reverse proxy (protects against DoS/brute-force attacks before hitting the database).
- [ ] Set up automated backups of `db_data` (using `mysqldump --single-transaction`) and `app_storage`.
- [ ] For multi-node setups, Kubernetes, or shared network storage (`storage/` on NFS/SMB/CIFS or clustered shared webhosting), set `LOCK_BACKEND=db` in `.env` (session-scoped database advisory locks instead of `flock` on network mounts) and verify lock hygiene with `php bin/worker.php locks:check --prune --strict`.
- [ ] Rebuild and scan container images regularly (e.g., with Trivy).

### Verification

```bash
curl -sI http://localhost:8080/ | grep -iE "server|x-powered|content-security|x-frame"
curl -s -o /dev/null -w "%{http_code}\n" http://localhost:8080/index.html   # expected: 404 (front controller)
curl -s -o /dev/null -w "%{http_code}\n" http://localhost:8080/.env         # expected: 403
curl -s -o /dev/null -w "%{http_code}\n" http://localhost:8080/icons/       # expected: 404
docker compose exec app php -i | grep -E "expose_php|disable_functions|open_basedir"
docker compose exec app apache2ctl -M | grep -E "autoindex|status|negotiation"   # expected: no matches
docker compose exec app whoami   # expected: www-data
```

---

## 7. Windows Server with IIS 10+ & PHP-FastCGI (F-059)

For native deployment on Microsoft Windows Server (2019 / 2022 / 2025) with IIS 10+ and PHP (Non-Thread-Safe x64 via FastCGI), ServiceAnker ships a hardened `public/web.config` along with automated configuration generators in `BareMetalSetupService` (`.\deploy.ps1 --iis` or `php cli/setup_baremetal.php --iis`):

| Measure | Implementation & Effect |
|---|---|
| Physical Path = `<BasePath>\public` | Only `public\` is web-accessible via IIS; `app\`, `storage\`, `database\`, and `.env` reside outside the web root |
| `<requestFiltering removeServerHeader="true">` | Suppresses the `Server: Microsoft-IIS/...` response header on IIS 10.0+ |
| `<remove name="X-Powered-By" />` | Removes `X-Powered-By` from IIS response headers |
| `<directoryBrowse enabled="false" />` | Disables directory browsing in IIS |
| `<verbs allowUnlisted="false">` | Strictly permits only `GET, POST, HEAD, OPTIONS, PUT, PATCH, DELETE` |
| `<fileExtensions>` & `<hiddenSegments>` | Blocks `.env .sql .bak .old .orig .swp .log .lock .md .dist .ini .yml .yaml .sh .ps1 .bat` as well as `.git`, `.svn`, `.hg`, `storage`, `app`, `database`, `cli`, `bin` |
| `maxAllowedContentLength="26214400"` | Caps request bodies at 25 MB (aligned with `post_max_size = 25M`) |
| `<outboundRules>` (`RESPONSE_Content_Security_Policy`, `pattern="^$"`) | Applies the strict default CSP only when PHP has not already sent a CSP header, preserving `Content-Security-Policy: sandbox` on downloads and SVG previews (CI-verified in `bin/verify_docs.php`) |
| Isolated `ApplicationPoolIdentity` & `icacls` (`serviceanker-iis-setup.ps1`) | AppPool runs without managed code (`managedRuntimeVersion=""`) under `IIS AppPool\<SiteName>`; NTFS ACLs grant `RX` (Read & Execute) on code and `M` (Modify) strictly on `storage\` and `var\run\` |
| `serviceanker-php-iis.ini` | Configures `cgi.force_redirect = 0`, `cgi.fix_pathinfo = 1`, `fastcgi.impersonate = 1`, `fastcgi.logging = 0`, `open_basedir`, and `disable_functions` |
| `serviceanker-windows-worker-tasks.ps1` | Registers background jobs (`bin/worker.php run-all` every minute with `MultipleInstances IgnoreNew`, plus `gdpr:cleanup` daily at 02:30) in Windows Task Scheduler |

---

## 8. Running a Public Demo Instance (F-073)

When deploying ServiceAnker publicly as an evaluation or demo instance (e.g., `demo.serviceanker.org`, including on shared hosting without background workers), the following hardening controls apply:

| Measure | Implementation & Security Impact |
|---|---|
| `APP_ENV=production` + `APP_DEMO_MODE=true` | Retains fail-closed production security defaults (`APP_KEY`, hardened cookies, strict CSP) while activating the demo sandbox |
| Automatic outbound block | In demo mode, `UrlSafetyValidator`, `SmtpQueueService`, and `ImapIngestService` block all outbound HTTP, SMTP, IMAP, MS Graph, LDAP, OIDC, webhook, i-doit, and AI connections (prevents spam relaying and SSRF) |
| Protected demo seed accounts & system roles | Editing, password/MFA changes, role reassignment, and deactivation of all 7 seed accounts as well as modifications to standard/system roles (`RoleService`) are enforced read-only both server-side and in the UI |
| Privacy lock (`audit.view_ip`) | In demo mode, the `audit.view_ip` permission is never granted during seeding/reset or to custom roles and is strictly forced to `false` in `Session::hasPermission()` (prevents inspecting other visitors' IPs in the Audit Log) |
| Integration, webhook & directory lock | `DemoModeRestrictionMiddleware` switches LDAP/AD, OIDC/SSO, SCIM 2.0, webhooks, email mailboxes, external CMDB/discovery APIs, AI/LLM backends, SSL/HTTPS settings, and GDPR cleanup to server-side read-only mode (HTTP 403 on write/trigger requests) |
| System protection locks | Maintenance mode (`MaintenanceModeService`) and live database migration (`DatabaseMigrationService`) are disabled in demo mode; actual DB hosts, names, and usernames are replaced with neutral demo placeholders in `DatabaseMigrationService`, `DatabaseGrantGeneratorService`, and `DatabaseMigrationApiController` |
| Automated reset | Daily reset via `php cli/reset_demo.php` or optionally via `POST /api/demo/reset` authenticated with a strong `DEMO_RESET_TOKEN` (`openssl rand -hex 32`, minimum 32 characters, constant-time comparison via `hash_equals()`, `DB_MIGRATION_USERNAME` support, `flock` concurrency lock, temporary maintenance flag, `ignore_user_abort(true)`, and ephemeral random passwords on all 7 demo accounts) |
| Legal transparency | Link `APP_SOURCE_URL` (AGPL-3.0 § 13), `APP_HOMEPAGE_URL`, `APP_IMPRINT_URL`, and `APP_PRIVACY_URL` in the footer |

---

## 9. Application, Identity & Transport Invariants (Security Audit Phase 1 & 2)

Beyond container and web server hardening, ServiceAnker enforces the following production security invariants inside the application core:

| Domain | Production Security Invariant |
|---|---|
| **Fail-Closed Crypto & DB** | `Crypto`, `Database::createConnection()`, seeders (`cli/seed.php`, `cli/seed_irm.php`), and the container entrypoint reject missing `APP_KEY` or default database passwords consistently outside explicit dev/test environments (`local`, `dev`, `development`, `testing`). Decryption failures in LLM, webhook, and i-doit connectors fail closed without falling back to raw ciphertext. |
| **Anti-Credential-Rebinding** | Stored secrets for OIDC, LDAP, and mail accounts are rejected or cleared whenever host, port, client ID, bind DN, CA certificate, or TLS settings are modified or downgraded; cached OAuth access tokens are cleared on client/secret rotation. |
| **OIDC & MFA** | Outside dev/test environments, OIDC strictly requires `https://`, binds JWKs to `alg` and EC curve (`ES256`/`P-256`, `ES384`/`P-384`, `ES512`/`P-521`), merges UserInfo only on exact `sub` match (OIDC Core 5.3.2), and encrypts the `SERVICEANKER_OIDC_TX` cookie with AES-256-GCM. MFA resets for privileged accounts require an active built-in system administrator; TOTP setup codes are immediately replay-protected. |
| **Outbound Transport & SSRF** | Outbound HTTP clients exclusively use cURL with mandatory DNS resolution (`requireDnsResolution: true`), IP pinning (`CURLOPT_RESOLVE`), disabled redirects, and response-size caps (`UrlSafetyValidator::execCurlBounded()`). `ImapIngestService` enforces `/validate-cert` plus a strict flag allowlist; `SmtpClient` explicitly requires TLS 1.2+/1.3 with peer verification; `Database::buildDsnAndOptions()` strictly validates `ssl_mode`, `host`, and `database`. |
| **Dual Control, Roles & Confidential Centers** | `User::$roleSlug` strictly separates built-in system admins (`roles.slug === 'admin'`) from `base_role`; SCIM/LDAP/OIDC cannot automatically assign dual-control roles; dual-control transitions execute atomically (`WHERE status = 'pending'`). Confidential service centers (`is_confidential = 1`) are isolated fail-closed across tickets, changes, problems, procurement, CMDB, status broadcasts, mail monitor, AI summaries, and KPI reporting. |

### 9.1 Deep Hardening (Security Audit Phase 4)

Following the comprehensive full-stack security audit, additional defense-in-depth invariants are enforced across all layers:

| Domain | Production Security Invariant |
|---|---|
| **Directory Sync & Service Center Provenance** | `service_center_users.source` (migration `098`) explicitly separates `manual`, `ldap`, and `scim` memberships. LDAP and SCIM synchronizations prune only their own managed entries, never auto-assign confidential service centers (`is_confidential = 1`), and preserve manual memberships. |
| **CAB Integrity & Tenant Boundaries** | Risk-relevant Change fields (`risk_level`, `impact_analysis`, `implementation_plan`, `backout_plan`, `service_center_id`, `category`, `change_type`) are write-protected after CAB approval (`SCHEDULED`/`IMPLEMENTING`/`PIR_REVIEW`; edits require returning to `ASSESSMENT`). Cross-entity endpoints (CMDB graph, mail monitor, VEX/CSV/PDF reports, webhook tokens, problem bulk resolve, internal procurement comments, IRM campaigns) consistently enforce `allowedServiceCenterIds` and `role_slug === 'admin'`. |
| **Atomic Lockout & Fail-Closed Crypto** | Failed login and MFA attempts increment atomically in the database (`UserRepository::incrementFailedLoginAttempt()`). Webhooks (`WebhookQueueItem`, `WebhookSubscription`) and LLM configurations (`LlmConfiguration`) keep encrypted ciphertext in memory and enforce strict fail-closed decryption (`resolveSecretTokenOrFail()`, `resolveApiKeyOrFail()`). |
| **Outbound Transport, Uploads & Parsers** | CSAF feed discovery and Defender TVM pagination restrict follow-up requests to same-origin (stripping auth headers on origin change) and cap request counts. ZIP imports use streaming extraction (`getStreamIndex`), PDF extraction enforces a cumulative 10 MB / 100-stream budget, `JsonParser` bounds size/depth/rows, and `Request::rawBody()` caps JSON payloads at 5 MB. `MarkdownHelper` enforces `rel="noopener noreferrer"` after the attribute loop, blocks `/\`/`/%5c`, and never expands code-block placeholders inside HTML tags. |
| **CI/CD, Web Servers, Containers & CLI** | All GitHub Actions workflows pin actions to verified 40-character commit SHAs with top-level `permissions: {}`. Apache and IIS use case-insensitive dotfile blocks with `(?!well-known(?:/|$))` and `Header always setifempty` including error-page CSP. `docker-compose.yml` binds the web port to `127.0.0.1` by default (`APP_BIND_IP`), `bin/serviceanker-linux-sbom.sh` defaults to `--proto '=https'`, and `cli/generate_db_grants.php` protects output files against symlinks (`is_link` + `xb` + `rename()`). |

---

## 10. Open Items & Roadmap

- [x] **Elimination of Inline JS & Strict Script CSP:** Fully completed across all PHP views (`0` `<script>`, `0` `<style>`, `0` `on*=` handlers; verified automatically by Checks 11 & 12 in `bin/verify_docs.php`).
- [ ] **Legacy CSP Ratchet `style-src 'unsafe-inline'`:** Remaining inline `style="..."` attributes in legacy views and dynamic chart/progress bars are being phased out incrementally so `style-src 'unsafe-inline'` can eventually be removed. All non-sensitive UI state cookies (`theme.js`, `table_viewport.js`, `sidebar.js`) conditionally set the `; Secure` flag over HTTPS.
- **Web Application Firewall (WAF):** ModSecurity / OWASP Core Rule Set or Coraza WAF should be deployed at the **reverse proxy** (Caddy/Nginx) to keep the application container lean.
- [x] **Run Container as Non-Root:** Fully implemented (`USER www-data`, Apache `Listen 8080`, `cap_drop: ALL`, default loopback bind `APP_BIND_IP=127.0.0.1`).
- [x] **Pin Docker Base Images & MkDocs Build Dependencies by SHA-256:** Implemented for `php:8.4.29-apache-bookworm`, `mysql:8.4.13.1`, and `axllent/mailpit:v1.35.2` in `Dockerfile` and `docker-compose.yml` as well as via `pip install --require-hashes -r website/requirements-docs.txt` in the GitHub Actions workflows (automatically verified by Check 12 in `bin/verify_docs.php`).
