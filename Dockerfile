# Verbindliches Multi-Arch-Digest-Pinning (optional überschreibbar per Build-Arg --build-arg PHP_BASE_IMAGE=...)
ARG PHP_BASE_IMAGE=php:8.4.29-apache-bookworm@sha256:98d1970c5c3496f512afbc95e9aca9f7f6aaf901a54429e5dca31c07ab139c24
FROM ${PHP_BASE_IMAGE}

# Optionaler proprietärer MS-SQL-Treiber (msodbcsql18): Standardmäßig deaktiviert, damit das
# Basis-Image zu 100 % aus freier Software (MySQL, PostgreSQL, SQLite) besteht.
# Aktivierung für eigene Builds nur mit expliziter Zustimmung zur Microsoft ODBC EULA:
#   docker compose build --build-arg INSTALL_MSSQL=true --build-arg ACCEPT_MSSQL_EULA=Y
ARG INSTALL_MSSQL=false
ARG ACCEPT_MSSQL_EULA=N

# 1. System-Pakete und PHP-Erweiterungen (Standard-FOSS: MySQL, PostgreSQL, Intl, Zip, Opcache & IMAP; MS-SQL optional)
RUN apt-get update && apt-get install -y --no-install-recommends \
        curl \
        ca-certificates \
        libicu-dev \
        libzip-dev \
        libc-client-dev \
        libkrb5-dev \
        libpq-dev \
    && docker-php-ext-install -j"$(nproc)" \
        pdo \
        pdo_mysql \
        pdo_pgsql \
        intl \
        zip \
        opcache \
    && pecl install imap-1.0.3 \
    && docker-php-ext-enable imap \
    && if [ "$INSTALL_MSSQL" = "true" ]; then \
        if [ "$ACCEPT_MSSQL_EULA" != "Y" ]; then \
            echo "FEHLER: Für INSTALL_MSSQL=true muss ACCEPT_MSSQL_EULA=Y explizit gesetzt werden (Microsoft ODBC Driver 18 EULA)." >&2; \
            exit 1; \
        fi; \
        apt-get install -y --no-install-recommends \
            gnupg2 \
            unixodbc \
            unixodbc-dev \
        && curl -fsSL https://packages.microsoft.com/keys/microsoft.asc | gpg --dearmor -o /usr/share/keyrings/microsoft-prod.gpg \
        && curl -fsSL https://packages.microsoft.com/config/debian/12/prod.list > /etc/apt/sources.list.d/mssql-release.list \
        && apt-get update \
        && ACCEPT_EULA=Y apt-get install -y --no-install-recommends msodbcsql18 \
        && pecl install sqlsrv-5.12.0 pdo_sqlsrv-5.12.0 \
        && docker-php-ext-enable sqlsrv pdo_sqlsrv; \
    fi \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# 2. Apache-Module für MVC-Routing und Security-Header aktivieren
RUN a2enmod rewrite headers

# 3. DocumentRoot strikt auf das /public Verzeichnis setzen & Apache auf Port 8080 für Non-Root-Betrieb konfigurieren
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -i '/<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf \
    && sed -i '/<Directory \/var\/www\/>/,/<\/Directory>/ s/Options Indexes FollowSymLinks/Options -Indexes +FollowSymLinks/' /etc/apache2/apache2.conf \
    && sed -ri -e 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!/var/www/html/public/!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && sed -i 's/Listen 80/Listen 8080/' /etc/apache2/ports.conf \
    && sed -i 's/:80>/:8080>/g' /etc/apache2/sites-available/*.conf \
    && mkdir -p /var/run/apache2 /var/lock/apache2 /var/log/apache2 \
    && chown -R www-data:www-data /var/run/apache2 /var/lock/apache2 /var/log/apache2 \
    && chmod -R 775 /var/run/apache2 /var/lock/apache2 /var/log/apache2

# 4. PHP-Konfiguration (UTC als Standard gemäß Architekturregel 6, display_errors über ENV ohne Laufzeit-Schreibzugriff)
RUN printf "date.timezone = UTC\ndisplay_errors = \${DISPLAY_ERRORS}\nerror_reporting = E_ALL\nupload_max_filesize = 20M\npost_max_size = 25M\n" \
    > /usr/local/etc/php/conf.d/serviceanker.ini \
    && chown root:root /usr/local/etc/php/conf.d/serviceanker.ini \
    && chmod 644 /usr/local/etc/php/conf.d/serviceanker.ini

# 4a. Sicherheits-Härtung & OPcache: Produktions-php.ini als Basis, zusätzliche PHP-/OPcache-/Apache-Konfiguration
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php-security.ini /usr/local/etc/php/conf.d/zz-security.ini
COPY docker/php-opcache.ini /usr/local/etc/php/conf.d/zz-opcache.ini
COPY docker/apache-security.conf /etc/apache2/conf-available/security-hardening.conf
RUN a2enconf security-hardening \
    && a2dismod -f autoindex status negotiation \
    && rm -f /var/www/html/index.html \
    && rm -rf /usr/share/apache2/icons \
    && chown root:root /usr/local/etc/php/conf.d/zz-security.ini /usr/local/etc/php/conf.d/zz-opcache.ini /etc/apache2/conf-available/security-hardening.conf \
    && chmod 644 /usr/local/etc/php/conf.d/zz-security.ini /usr/local/etc/php/conf.d/zz-opcache.ini /etc/apache2/conf-available/security-hardening.conf
RUN a2disconf serve-cgi-bin || true

# 5. Automatischer Entrypoint für Zero-Touch-Deployment (Migrationen, Seeds, Storage-Rechte & Worker-Modus)
RUN cat <<'EOF' > /usr/local/bin/serviceanker-entrypoint.sh
#!/bin/bash
set -e

if [ ! -f /var/www/html/.env ] && [ -f /var/www/html/.env.example ]; then
    (umask 077 && cp /var/www/html/.env.example /var/www/html/.env) 2>/dev/null || true
    chmod 600 /var/www/html/.env 2>/dev/null || true
fi

# Fail-Closed außerhalb expliziter Dev-/Test-Umgebungen (local|dev|development|testing)
APP_ENV_LOWER=$(printf '%s' "${APP_ENV:-production}" | tr '[:upper:]' '[:lower:]' | tr -d '[:space:]')
IS_DEV_ENV=false
case "$APP_ENV_LOWER" in
    local|dev|development|testing) IS_DEV_ENV=true ;;
esac

# Abbruch bei unsicheren Standard-Zugangsdaten oder fehlendem APP_KEY außerhalb von Dev/Test
if [ "$IS_DEV_ENV" != "true" ]; then
    if [ "${DB_PASSWORD:-}" = "secret_password" ] || [ "${DB_ROOT_PASSWORD:-}" = "root_secret" ] || { [ "${DB_DRIVER:-mysql}" != "sqlite" ] && [ -z "${DB_PASSWORD:-}" ]; }; then
        echo "❌ [SICHERHEIT] Unsichere oder leere DB-Passwörter (secret_password/root_secret/leer) sind außerhalb von Dev-/Test-Umgebungen unzulässig!" >&2
        exit 1
    fi
fi

# Sicherstellen, dass ein gültiger APP_KEY existiert
EFFECTIVE_APP_KEY="${APP_KEY:-}"
if [ -z "$EFFECTIVE_APP_KEY" ] && [ -f /var/www/html/.env ]; then
    CURRENT_KEY=$(grep -E '^APP_KEY=' /var/www/html/.env | cut -d '=' -f2- | tr -d '"'\'' ' || true)
    if [ -z "$CURRENT_KEY" ]; then
        (umask 077 && php -r '$f = "/var/www/html/.env"; $c = @file_get_contents($f); if ($c !== false) { $k = bin2hex(random_bytes(32)); $c = preg_match("/^APP_KEY=/m", $c) ? (string) preg_replace("/^APP_KEY=.*/m", "APP_KEY=" . $k, $c, 1) : rtrim($c) . "\nAPP_KEY=" . $k . "\n"; @file_put_contents($f, $c); @chmod($f, 0600); }') 2>/dev/null || true
        EFFECTIVE_APP_KEY=$(grep -E '^APP_KEY=' /var/www/html/.env | cut -d '=' -f2- | tr -d '"'\'' ' || true)
    else
        EFFECTIVE_APP_KEY="$CURRENT_KEY"
    fi
fi
if [ -f /var/www/html/.env ]; then
    chmod 600 /var/www/html/.env 2>/dev/null || true
fi
if [ "$IS_DEV_ENV" != "true" ] && [ -z "$EFFECTIVE_APP_KEY" ]; then
    echo "❌ [SICHERHEIT] APP_KEY fehlt außerhalb von Dev-/Test-Umgebungen und konnte nicht in .env generiert werden!" >&2
    exit 1
fi

# Dynamische PHP-Konfiguration über exportierte ENV-Variablen (INI-Dateien bleiben unveränderlich root:root)
PHP_DISP="${DISPLAY_ERRORS:-}"
if [ -z "$PHP_DISP" ]; then
    if [ "$IS_DEV_ENV" = "true" ]; then
        PHP_DISP="On"
    else
        PHP_DISP="Off"
    fi
fi
export DISPLAY_ERRORS="${PHP_DISP}"

OPCACHE_VAL="${OPCACHE_VALIDATE_TIMESTAMPS:-}"
if [ -z "$OPCACHE_VAL" ]; then
    if [ "$IS_DEV_ENV" = "true" ]; then
        OPCACHE_VAL="1"
    else
        OPCACHE_VAL="0"
    fi
fi
export OPCACHE_VALIDATE_TIMESTAMPS="${OPCACHE_VAL}"

# Storage-Ordner sicherstellen & restriktive Schreibrechte vergeben (SSL-Keys strikt 0700/0600, LOW-08)
mkdir -p /var/www/html/storage/appearance \
         /var/www/html/storage/attachments \
         /var/www/html/storage/cache/rate_limits \
         /var/www/html/storage/contract_attachments \
         /var/www/html/storage/exports \
         /var/www/html/storage/imports \
         /var/www/html/storage/install \
         /var/www/html/storage/locks \
         /var/www/html/storage/logs \
         /var/www/html/storage/mail_quarantine \
         /var/www/html/storage/procurement_attachments \
         /var/www/html/storage/ssl \
         /var/www/html/storage/uploads 2>/dev/null || true
if [ "$(id -u)" = "0" ]; then
    chown -R www-data:www-data /var/www/html/storage 2>/dev/null || true
    chmod -R 770 /var/www/html/storage 2>/dev/null || true
fi
chmod 700 /var/www/html/storage/ssl 2>/dev/null || true
find /var/www/html/storage/ssl -type f -exec chmod 600 {} + 2>/dev/null || true

# Non-Root-sicherer Lock- & Restart-Hygiene-Check (Rechteprüfung, Stale-Lock-Bereinigung & Demo-Reset-Self-Healing)
if [ -s /var/www/html/bin/worker.php ]; then
    php /var/www/html/bin/worker.php locks:check --prune || echo "⚠️  [ServiceAnker] Lock-Diagnose meldete Auffälligkeiten (siehe Meldungen oben)."
fi

# Socket-Check für konfigurierte Datenbank (DB_HOST:DB_PORT) ohne Shell-zu-PHP-Interpolation
DB_H="${DB_HOST:-db}"
DB_P="${DB_PORT:-3306}"
echo "⏳ [ServiceAnker] Prüfe Erreichbarkeit der Datenbank unter ${DB_H}:${DB_P}..."
for i in $(seq 1 30); do
    if DB_H="${DB_H}" DB_P="${DB_P}" php -r '@fsockopen((string) getenv("DB_H"), (int) getenv("DB_P"), $errno, $errstr, 1) ? exit(0) : exit(1);' 2>/dev/null; then
        echo "✅ Datenbank erreichbar (${DB_H}:${DB_P})."
        break
    fi
    sleep 1
done

ROLE="${CONTAINER_ROLE:-app}"

if [ "$ROLE" = "worker" ]; then
    WORKER_LOG_FILE="/var/www/html/storage/logs/worker.log"
    log_worker() {
        TS=$(date -u +"%Y-%m-%d %H:%M:%S UTC")
        LINE="[${TS}] $*"
        printf '%s\n' "$LINE"
        if [ -d "/var/www/html/storage/logs" ] && [ ! -L "$WORKER_LOG_FILE" ] && [ -w "/var/www/html/storage/logs" ]; then
            printf '%s\n' "$LINE" >> "$WORKER_LOG_FILE" 2>/dev/null || true
        fi
    }
    run_worker_script() {
        SCRIPT_PATH="$1"
        SCRIPT_NAME="$2"
        TMP_OUT=$(mktemp 2>/dev/null || true)
        if [ -n "$TMP_OUT" ] && [ -f "$TMP_OUT" ]; then
            if php "$SCRIPT_PATH" > "$TMP_OUT" 2>&1; then
                RC=0
            else
                RC=$?
            fi
            if [ -s "$TMP_OUT" ]; then
                TS=$(date -u +"%Y-%m-%d %H:%M:%S UTC")
                while IFS= read -r out_line || [ -n "$out_line" ]; do
                    LINE="[${TS}] [${SCRIPT_NAME}] ${out_line}"
                    printf '%s\n' "$LINE"
                    if [ -d "/var/www/html/storage/logs" ] && [ ! -L "$WORKER_LOG_FILE" ] && [ -w "/var/www/html/storage/logs" ]; then
                        printf '%s\n' "$LINE" >> "$WORKER_LOG_FILE" 2>/dev/null || true
                    fi
                done < "$TMP_OUT"
            fi
            rm -f "$TMP_OUT"
            if [ "$RC" -ne 0 ]; then
                log_worker "[ERROR] Fehler in ${SCRIPT_NAME} (Exit-Code ${RC})"
            fi
        else
            php "$SCRIPT_PATH" || log_worker "[ERROR] Fehler in ${SCRIPT_NAME}"
        fi
    }

    log_worker "[ServiceAnker Worker] Starte Hintergrund-Worker-Schleife (UTC)..."
    trap 'log_worker "[ServiceAnker Worker] Beende Worker..."; exit 0' SIGTERM SIGINT

    LAST_GDPR_RUN=0
    while true; do
        if [ -f "/var/www/html/storage/maintenance.flag" ]; then
            log_worker "[ServiceAnker Worker] Wartungsmodus aktiv (/storage/maintenance.flag) – überspringe Worker-Zyklus..."
        else
            # Single Source of Truth: bezieht alle periodischen Jobs (inkl. Schwachstellen-Feeds, Scanner, SLA & Rekorrelation)
            # aus bin/worker.php list-periodic und startet sie als Shell-Subprozesse (kompatibel mit disable_functions=exec).
            PERIODIC_SCRIPTS=$(php /var/www/html/bin/worker.php list-periodic 2>/dev/null || true)
            if [ -z "$PERIODIC_SCRIPTS" ]; then
                log_worker "[WARNING] [ServiceAnker Worker] Konnte Job-Liste nicht aus bin/worker.php list-periodic lesen."
            fi
            for script in $PERIODIC_SCRIPTS; do
                if [ -f "/var/www/html/storage/maintenance.flag" ]; then
                    break
                fi
                case "$script" in
                    */*) continue ;;
                    cron_*.php|worker_*.php)
                        if [ -s "/var/www/html/cli/${script}" ]; then
                            run_worker_script "/var/www/html/cli/${script}" "${script}"
                        fi
                        ;;
                esac
            done

            NOW=$(date +%s)
            WORKER_PROFILE_LOWER=$(printf '%s' "${WORKER_PROFILE:-all}" | tr '[:upper:]' '[:lower:]' | tr -d '[:space:]')
            if [ "$WORKER_PROFILE_LOWER" != "fast" ] && [ ! -f "/var/www/html/storage/maintenance.flag" ] && [ $((NOW - LAST_GDPR_RUN)) -ge 86400 ]; then
                if [ -s "/var/www/html/cli/cron_gdpr_cleanup.php" ]; then
                    run_worker_script "/var/www/html/cli/cron_gdpr_cleanup.php" "cron_gdpr_cleanup.php"
                fi
                LAST_GDPR_RUN=$NOW
            fi
        fi

        sleep "${WORKER_INTERVAL_SECONDS:-60}" &
        wait $!
    done
else
    if [ "${AUTO_MIGRATE:-true}" = "true" ] && [ -s /var/www/html/cli/migrate.php ]; then
        echo "🔄 [ServiceAnker] Prüfe und führe Datenbank-Migrationen aus..."
        php /var/www/html/cli/migrate.php
    fi

    if [ "${AUTO_SEED:-true}" = "true" ] && [ -s /var/www/html/cli/seed.php ]; then
        SEED_FLAG="--core-only"
        if [ "${SEED_TEST_DATA:-false}" = "true" ]; then
            SEED_FLAG="--with-test-data"
        fi
        echo "🌱 [ServiceAnker] Synchronisiere Stammdaten & Rollen (Seeder: ${SEED_FLAG})..."
        php /var/www/html/cli/seed.php ${SEED_FLAG}
    fi

    echo "🚀 [ServiceAnker] Starte Apache Webserver..."
    exec "$@"
fi
EOF
RUN chmod 755 /usr/local/bin/serviceanker-entrypoint.sh \
    && chown root:root /usr/local/bin/serviceanker-entrypoint.sh

# 6. Anwendungscode in das Image einbetten (für Produktion ohne Bind-Mount; im Dev-Betrieb überdeckt vom Volume).
#    Code gehört root und ist für www-data nur lesbar, schreibbar bleibt ausschließlich storage/.
WORKDIR /var/www/html
COPY --chown=root:www-data . /var/www/html
RUN chmod -R u=rwX,g=rX,o= /var/www/html \
    && mkdir -p storage/appearance storage/attachments storage/cache/rate_limits storage/contract_attachments storage/exports storage/imports storage/install storage/locks storage/logs storage/mail_quarantine storage/procurement_attachments storage/ssl storage/uploads \
    && chown -R www-data:www-data storage \
    && chmod -R 770 storage

EXPOSE 8080

USER www-data

ENTRYPOINT ["/usr/local/bin/serviceanker-entrypoint.sh"]
CMD ["apache2-foreground"]