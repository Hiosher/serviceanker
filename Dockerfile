FROM php:8.2-apache-bookworm

# 1. System-Pakete und PHP-Erweiterungen (inkl. PDO-MySQL, Intl, Zip, Opcache & IMAP) installieren
RUN apt-get update && apt-get install -y --no-install-recommends \
        libicu-dev \
        libzip-dev \
        libc-client-dev \
        libkrb5-dev \
        unzip \
        git \
    && docker-php-ext-configure imap --with-kerberos --with-imap-ssl \
    && docker-php-ext-install -j"$(nproc)" \
        pdo \
        pdo_mysql \
        intl \
        zip \
        imap \
        opcache \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# 2. Apache-Module für MVC-Routing und Security-Header aktivieren
RUN a2enmod rewrite headers

# 3. DocumentRoot strikt auf das /public Verzeichnis setzen (Security Best Practice)
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && sed -i '/<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf

# 4. PHP-Konfiguration (UTC als Standard gemäß Architekturregel 6, display_errors standardmäßig Off)
RUN printf "date.timezone = UTC\ndisplay_errors = Off\nerror_reporting = E_ALL\nupload_max_filesize = 20M\npost_max_size = 25M\n" \
    > /usr/local/etc/php/conf.d/serviceanker.ini

# 5. Automatischer Entrypoint für Zero-Touch-Deployment (Migrationen, Seeds, Storage-Rechte & Worker-Modus)
RUN cat <<'EOF' > /usr/local/bin/serviceanker-entrypoint.sh
#!/usr/bin/env bash
set -e

if [ ! -f /var/www/html/.env ] && [ -f /var/www/html/.env.example ]; then
    cp /var/www/html/.env.example /var/www/html/.env
fi

# Sicherstellen, dass ein gültiger APP_KEY existiert
if [ -f /var/www/html/.env ]; then
    CURRENT_KEY=$(grep -E '^APP_KEY=' /var/www/html/.env | cut -d '=' -f2- | tr -d '"'\'' ' || true)
    if [ -z "$CURRENT_KEY" ]; then
        GEN_KEY=$(php -r 'echo bin2hex(random_bytes(32));' 2>/dev/null || true)
        if [ -n "$GEN_KEY" ]; then
            if grep -q '^APP_KEY=' /var/www/html/.env; then
                sed -i "s|^APP_KEY=.*|APP_KEY=${GEN_KEY}|" /var/www/html/.env
            else
                echo "APP_KEY=${GEN_KEY}" >> /var/www/html/.env
            fi
        fi
    fi
fi

# Dynamische PHP-Konfiguration anhand APP_ENV / DISPLAY_ERRORS
PHP_DISP="${DISPLAY_ERRORS}"
if [ -z "$PHP_DISP" ]; then
    if [ "${APP_ENV:-production}" = "production" ]; then
        PHP_DISP="Off"
    else
        PHP_DISP="On"
    fi
fi
sed -i "s/^display_errors = .*/display_errors = ${PHP_DISP}/" /usr/local/etc/php/conf.d/serviceanker.ini 2>/dev/null || true

# Storage-Ordner sicherstellen & Schreibrechte für www-data vergeben
mkdir -p /var/www/html/storage/attachments \
         /var/www/html/storage/exports \
         /var/www/html/storage/logs \
         /var/www/html/storage/ssl
chown -R www-data:www-data /var/www/html/storage || true
chmod -R 775 /var/www/html/storage || true

ROLE="${CONTAINER_ROLE:-app}"

if [ "$ROLE" = "worker" ]; then
    echo "⚙️  [ServiceAnker Worker] Starte Hintergrund-Worker-Schleife (UTC)..."
    trap 'echo "🛑 [ServiceAnker Worker] Beende Worker..."; exit 0' SIGTERM SIGINT

    LAST_GDPR_RUN=0
    while true; do
        for script in cron_sla_check.php cron_mail_ingest.php cron_mail_queue.php; do
            if [ -s "/var/www/html/cli/${script}" ]; then
                php "/var/www/html/cli/${script}" || echo "⚠️  Fehler in ${script}"
            fi
        done

        NOW=$(date +%s)
        if [ $((NOW - LAST_GDPR_RUN)) -ge 86400 ]; then
            if [ -s "/var/www/html/cli/cron_gdpr_cleanup.php" ]; then
                php "/var/www/html/cli/cron_gdpr_cleanup.php" || echo "⚠️  Fehler in cron_gdpr_cleanup.php"
            fi
            LAST_GDPR_RUN=$NOW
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
        echo "🌱 [ServiceAnker] Synchronisiere Stammdaten & Rollen (Seeder)..."
        php /var/www/html/cli/seed.php
    fi

    echo "🚀 [ServiceAnker] Starte Apache Webserver..."
    exec "$@"
fi
EOF
RUN chmod +x /usr/local/bin/serviceanker-entrypoint.sh

WORKDIR /var/www/html

ENTRYPOINT ["/usr/local/bin/serviceanker-entrypoint.sh"]
CMD ["apache2-foreground"]