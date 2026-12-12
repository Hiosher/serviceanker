#!/usr/bin/env bash
set -eo pipefail

ENV_FILE=".env"
ENV_EXAMPLE=".env.example"
ENV_APP_LOCALE="${APP_LOCALE:-}"

echo "=================================================="
echo "⚓ ServiceAnker – Zero-Touch Deployment & Setup"
echo "=================================================="

# Native Bare-Metal Installation unterstützen
if [ "$1" = "--bare-metal" ] || [ "$1" = "-b" ]; then
    echo "🚀 Starte nativen Bare-Metal-Setup-Assistenten..."
    shift || true
    exec php cli/setup_baremetal.php "$@"
fi

# 1. Sicherstellen, dass .env existiert
if [ ! -f "$ENV_FILE" ]; then
    if [ -f "$ENV_EXAMPLE" ]; then
        echo "📄 Erstelle .env aus .env.example..."
        cp "$ENV_EXAMPLE" "$ENV_FILE"
        chmod 600 "$ENV_FILE" 2>/dev/null || true
    else
        echo "❌ Fehler: Weder .env noch .env.example gefunden!"
        exit 1
    fi
fi
chmod 600 "$ENV_FILE" 2>/dev/null || true

# Hilfsfunktion: Wert in .env sicher & atomar setzen ohne sed-Sonderzeichen-Interpolation (MED-16)
set_env_var() {
    local key="$1"
    local value="$2"
    local tmp_file
    tmp_file="${ENV_FILE}.tmp.$$"
    (
        umask 077
        : > "$tmp_file"
        chmod 600 "$tmp_file" 2>/dev/null || true
        local found=false
        while IFS= read -r line || [ -n "$line" ]; do
            if [ "${line%%=*}" = "$key" ] && [ "$line" != "${line#*=}" ]; then
                printf '%s=%s\n' "$key" "$value" >> "$tmp_file"
                found=true
            else
                printf '%s\n' "$line" >> "$tmp_file"
            fi
        done < "$ENV_FILE"
        if [ "$found" != "true" ]; then
            printf '%s=%s\n' "$key" "$value" >> "$tmp_file"
        fi
    )
    mv "$tmp_file" "$ENV_FILE"
    chmod 600 "$ENV_FILE" 2>/dev/null || true
}

get_env_var() {
    local key="$1"
    local default_val="$2"
    local val
    val=$( (grep -E "^${key}=" "$ENV_FILE" 2>/dev/null || true) | head -n 1 | cut -d '=' -f2- | tr -d '"'\'' ')
    echo "${val:-$default_val}"
}

normalize_locale() {
    local raw
    raw=$(printf '%s' "${1:-}" | tr '[:upper:]' '[:lower:]' | tr -d '[:space:]')
    case "$raw" in
        2|en|english)
            echo "en"
            ;;
        *)
            echo "de"
            ;;
    esac
}

# 2. Prüfen und Generieren des kryptografischen APP_KEY falls leer
CURRENT_APP_KEY=$(get_env_var "APP_KEY" "")
if [ -z "$CURRENT_APP_KEY" ]; then
    echo "🔑 Generiere sicheren APP_KEY für AES-256-GCM Verschlüsselung..."
    NEW_APP_KEY=$(openssl rand -hex 32 2>/dev/null || php -r 'echo bin2hex(random_bytes(32));' 2>/dev/null || head -c 32 /dev/urandom | xxd -p -c 32 2>/dev/null || true)
    if [ -n "$NEW_APP_KEY" ]; then
        set_env_var "APP_KEY" "$NEW_APP_KEY"
    fi
fi

# Hilfsfunktion: Prüfen ob ein Port eine gültige Portnummer (1-65535) ist (MED-16)
is_valid_port() {
    local port="$1"
    [[ "$port" =~ ^[0-9]+$ ]] && [ "$port" -ge 1 ] && [ "$port" -le 65535 ]
}

# Hilfsfunktion: Prüfen ob ein Port auf dem Host belegt ist
is_port_in_use() {
    local port="$1"
    if ! is_valid_port "$port"; then
        return 1
    fi
    if command -v ss >/dev/null 2>&1; then
        ss -tuln | grep -q ":${port} "
    elif command -v lsof >/dev/null 2>&1; then
        lsof -iTCP:"${port}" -sTCP:LISTEN >/dev/null 2>&1
    elif command -v nc >/dev/null 2>&1; then
        nc -z 127.0.0.1 "$port" >/dev/null 2>&1
    else
        (timeout 1 bash -c 'cat < /dev/null > "/dev/tcp/127.0.0.1/$1"' _ "$port") >/dev/null 2>&1
    fi
}

# Hilfsfunktion: Nächsten freien Port ab einem Startwert suchen
find_free_port() {
    local port="$1"
    while is_port_in_use "$port"; do
        ((port++))
    done
    echo "$port"
}

# Port prüfen und bei Konflikt Auswahl anbieten
check_and_configure_port() {
    local var_name="$1"
    local label="$2"
    local default_port="$3"
    local current_port
    current_port=$(get_env_var "$var_name" "$default_port")

    if is_port_in_use "$current_port"; then
        local suggested_port
        suggested_port=$(find_free_port "$((current_port + 1))")

        echo ""
        echo "⚠️  Port-Konflikt: Port ${current_port} (${label}) ist auf dem Host bereits belegt!"
        echo "   [1] Vorgeschlagenen freien Port verwenden: ${suggested_port}"
        echo "   [2] Anderen Port manuell eingeben"
        echo "   [3] Deployment abbrechen"

        if [ -t 0 ]; then
            read -r -p "Auswahl [1/2/3] (Standard: 1): " choice
            choice="${choice:-1}"
        else
            echo "-> Nicht-interaktiver Modus: Übernehme vorgeschlagenen Port ${suggested_port}"
            choice="1"
        fi

        case "$choice" in
            1)
                echo "-> Setze ${var_name}=${suggested_port} in ${ENV_FILE}"
                set_env_var "$var_name" "$suggested_port"
                ;;
            2)
                read -r -p "Bitte gewünschten Port eingeben (1-65535): " custom_port
                while ! is_valid_port "$custom_port" || is_port_in_use "$custom_port"; do
                    if ! is_valid_port "$custom_port"; then
                        echo "❌ Ungültige Portnummer! Bitte eine Zahl zwischen 1 und 65535 eingeben."
                    else
                        echo "❌ Port ${custom_port} ist ebenfalls belegt!"
                    fi
                    read -r -p "Bitte einen anderen Port eingeben (1-65535): " custom_port
                done
                echo "-> Setze ${var_name}=${custom_port} in ${ENV_FILE}"
                set_env_var "$var_name" "$custom_port"
                ;;
            3|*)
                echo "🛑 Deployment durch Benutzer abgebrochen."
                exit 1
                ;;
        esac
    fi
}

OLD_DB_PASSWORD=$(get_env_var "DB_PASSWORD" "secret_password")
OLD_ROOT_PASSWORD=$(get_env_var "DB_ROOT_PASSWORD" "root_secret")
PASSWORD_CHANGED=false
NEW_DB_PASSWORD=""
NEW_ROOT_PASSWORD=""

generate_random_secret() {
    openssl rand -hex 24 2>/dev/null \
        || php -r 'echo bin2hex(random_bytes(24));' 2>/dev/null \
        || tr -dc 'A-Za-z0-9' < /dev/urandom | head -c 32
}

prompt_new_password() {
    while true; do
        read -r -s -p "Neues DB-Passwort eingeben: " new_pw
        echo ""
        read -r -s -p "Passwort bestätigen: " new_pw_confirm
        echo ""

        if [ -z "$new_pw" ]; then
            echo "⚠️  Passwort darf nicht leer sein. Bitte erneut versuchen."
        elif [ "$new_pw" = "secret_password" ]; then
            echo "⚠️  Das Standard-Passwort 'secret_password' darf im Produktivbetrieb nicht verwendet werden!"
        elif [ "$new_pw" != "$new_pw_confirm" ]; then
            echo "❌ Passwörter stimmen nicht überein. Bitte erneut versuchen."
        else
            PASSWORD_CHANGED=true
            NEW_DB_PASSWORD="$new_pw"
            # Unabhängiges kryptografisches Root-Passwort erzeugen statt deterministischer Ableitung (LOW-10)
            NEW_ROOT_PASSWORD=$(generate_random_secret)
            set_env_var "DB_PASSWORD" "$new_pw"
            set_env_var "DB_ROOT_PASSWORD" "$NEW_ROOT_PASSWORD"
            echo "✅ Datenbank-Passwort und unabhängiges Root-Passwort in ${ENV_FILE} aktualisiert."
            break
        fi
    done
}

# ---------------------------------------------------------
# SCHRITT 1: Einsatzmodus wählen (Produktion vs. Entwicklung)
# ---------------------------------------------------------
echo ""
echo "🎯 [1/4] Einsatzmodus wählen:"
echo "   [1] Produktivbetrieb (Standard – gehärtet, ohne Dev-Tools)"
echo "   [2] Entwicklungsumgebung (inkl. Mailpit & Debugging)"

if [ -t 0 ]; then
    read -r -p "Auswahl [1/2] (Standard: 1): " deploy_mode
    deploy_mode="${deploy_mode:-1}"
else
    echo "-> Nicht-interaktiver Modus: Standard [1] Produktivbetrieb gewählt."
    deploy_mode="1"
fi

if [ "$deploy_mode" = "2" ]; then
    echo "-> Entwicklungsmodus aktiviert."
    set_env_var "APP_ENV" "local"
    set_env_var "APP_DEBUG" "true"
    set_env_var "DISPLAY_ERRORS" "On"
    IS_DEV=true
else
    echo "-> Produktivbetrieb aktiviert (gehärtet, Dev-Tools deaktiviert)."
    set_env_var "APP_ENV" "production"
    set_env_var "APP_DEBUG" "false"
    set_env_var "DISPLAY_ERRORS" "Off"
    IS_DEV=false
fi

# ---------------------------------------------------------
# SCHRITT 1b: Seeding-Umfang wählen (Core vs. Testdaten)
# ---------------------------------------------------------
echo ""
echo "🌱 [1b] Seeding-Umfang für Erstinstallation wählen:"
echo "   [1] Nur Basis: 6 ITIL-Standardrollen, Standardberechtigungen & Admin-Konto (Empfohlen für Produktion)"
echo "   [2] Zusätzliche Testdaten einspielen (Demo-Tickets, Test-Accounts aller Rollen, CMDB, KEDB & IRM)"

if [ -t 0 ]; then
    default_seed="1"
    if [ "$IS_DEV" = "true" ]; then
        default_seed="2"
    fi
    read -r -p "Auswahl [1/2] (Standard: ${default_seed}): " seed_choice
    seed_choice="${seed_choice:-$default_seed}"
else
    if [ "$IS_DEV" = "true" ]; then
        echo "-> Nicht-interaktiver Modus (Entwicklung): Testdaten-Seeding aktiviert."
        seed_choice="2"
    else
        echo "-> Nicht-interaktiver Modus (Produktion): Nur Basis-Seeding (Standardrollen & Admin-Konto)."
        seed_choice="1"
    fi
fi

if [ "$seed_choice" = "2" ]; then
    echo "-> Zusätzliche Testdaten werden bereitgestellt (SEED_TEST_DATA=true)."
    set_env_var "SEED_TEST_DATA" "true"
else
    echo "-> Nur Basis-Seeding (Standardrollen, Berechtigungen & Admin-Konto) aktiviert (SEED_TEST_DATA=false)."
    set_env_var "SEED_TEST_DATA" "false"
fi

# ---------------------------------------------------------
# SCHRITT 1c: Initialsprache wählen (de = Deutsch [Standard], en = English)
# ---------------------------------------------------------
CURRENT_LOCALE=$(normalize_locale "$(get_env_var "APP_LOCALE" "de")")
if [ -n "$ENV_APP_LOCALE" ]; then
    APP_LOCALE=$(normalize_locale "$ENV_APP_LOCALE")
    echo ""
    echo "🌍 [1c] Initialsprache aus Umgebungsvariable übernommen: ${APP_LOCALE}"
elif [ -t 0 ]; then
    echo ""
    echo "🌍 [1c] Initialsprache / Initial Language wählen:"
    echo "   [1] Deutsch (de) [Standard]"
    echo "   [2] English (en)"
    default_lang_choice="1"
    if [ "$CURRENT_LOCALE" = "en" ]; then
        default_lang_choice="2"
    fi
    read -r -p "Auswahl / Choice [1/2 oder de/en] (Standard: ${default_lang_choice}): " lang_choice
    lang_choice="${lang_choice:-$default_lang_choice}"
    APP_LOCALE=$(normalize_locale "$lang_choice")
else
    APP_LOCALE="$CURRENT_LOCALE"
    echo ""
    echo "🌍 [1c] Nicht-interaktiver Modus: Initialsprache ${APP_LOCALE} gewählt."
fi
set_env_var "APP_LOCALE" "$APP_LOCALE"
set_env_var "APP_FALLBACK_LOCALE" "de"
echo "-> Sprache konfiguriert: APP_LOCALE=${APP_LOCALE}, APP_FALLBACK_LOCALE=de"

# ---------------------------------------------------------
# SCHRITT 2: Ports prüfen
# ---------------------------------------------------------
echo ""
echo "🔍 [2/4] Prüfe Host-Ports..."
check_and_configure_port "APP_PORT" "Web-App" 8080

if [ "$IS_DEV" = "true" ]; then
    check_and_configure_port "DB_EXTERNAL_PORT" "MySQL extern" 3306
    check_and_configure_port "MAILPIT_UI_PORT" "Mailpit Web-UI" 8025
    check_and_configure_port "MAILPIT_SMTP_PORT" "Mailpit SMTP" 1025
else
    # Im Produktivbetrieb: MySQL an 127.0.0.1 binden
    set_env_var "DB_BIND_IP" "127.0.0.1"
    check_and_configure_port "DB_EXTERNAL_PORT" "MySQL lokal (127.0.0.1)" 3306
fi
echo "✅ Alle benötigten Ports sind frei und konfiguriert."

# ---------------------------------------------------------
# SCHRITT 3: Datenbank-Konfiguration (Lokal vs. Extern)
# ---------------------------------------------------------
echo ""
echo "===================================================================="
echo "               Datenbank-Konfiguration für ServiceAnker"
echo "===================================================================="
echo " [1] Integrierte Docker-Datenbank (MySQL 8.4) verwenden [Standard]"
echo " [2] Externe Unternehmens-Datenbank anbinden (MS-SQL, PostgreSQL, MySQL)"
echo "--------------------------------------------------------------------"

if [ -t 0 ]; then
    read -r -p "Ihre Auswahl [1/2] (Standard: 1): " db_choice
    db_choice="${db_choice:-1}"
else
    echo "-> Nicht-interaktiver Modus: Integrierte Docker-Datenbank [1] gewählt."
    db_choice="1"
fi

if [ "$db_choice" = "2" ]; then
    echo ""
    echo "Wählen Sie das Datenbanksystem:"
    echo " [1] Microsoft SQL Server (T-SQL / sqlsrv)"
    echo " [2] PostgreSQL"
    echo " [3] Externes MySQL / MariaDB"

    if [ -t 0 ]; then
        read -r -p "Auswahl [1/2/3] (Standard: 1): " rdbms_choice
        rdbms_choice="${rdbms_choice:-1}"
    else
        rdbms_choice="1"
    fi

    case "$rdbms_choice" in
        2)
            TARGET_DRIVER="pgsql"
            DEF_PORT="5432"
            ;;
        3)
            TARGET_DRIVER="mysql"
            DEF_PORT="3306"
            ;;
        1|*)
            TARGET_DRIVER="sqlsrv"
            DEF_PORT="1433"
            ;;
    esac

    set_env_var "DB_DRIVER" "$TARGET_DRIVER"

    if [ -t 0 ]; then
        read -r -p "Host / IP-Adresse: " ext_host
        read -r -p "Port [${DEF_PORT}]: " ext_port
        ext_port="${ext_port:-$DEF_PORT}"
        read -r -p "Datenbankname [serviceanker]: " ext_db
        ext_db="${ext_db:-serviceanker}"
        read -r -p "Benutzername: " ext_user
        read -r -s -p "Passwort: " ext_pass
        echo ""

        set_env_var "DB_HOST" "$ext_host"
        set_env_var "DB_PORT" "$ext_port"
        set_env_var "DB_DATABASE" "$ext_db"
        set_env_var "DB_USERNAME" "$ext_user"
        set_env_var "DB_PASSWORD" "$ext_pass"

        if [ "$TARGET_DRIVER" = "sqlsrv" ]; then
            echo ""
            echo "ℹ️  Hinweis (MS SQL Server): Der Microsoft ODBC Driver 18 (msodbcsql18) ist proprietär"
            echo "   und im Standard-Docker-Image aus Lizenzgründen deaktiviert."
            echo "   Lizenzbedingungen: https://learn.microsoft.com/sql/connect/odbc/linux-mac/installing-the-microsoft-odbc-driver-for-sql-server"
            read -r -p "Microsoft ODBC EULA akzeptieren und Treiber im Docker-Build installieren? [j/N]: " accept_mssql_eula
            if [[ "$accept_mssql_eula" =~ ^[jJyY] ]]; then
                set_env_var "INSTALL_MSSQL" "true"
                set_env_var "ACCEPT_MSSQL_EULA" "Y"
            else
                set_env_var "INSTALL_MSSQL" "false"
                set_env_var "ACCEPT_MSSQL_EULA" "N"
                echo "❌ Abbruch: Ohne Zustimmung zur Microsoft ODBC EULA kann der sqlsrv-Treiber im Docker-Container nicht installiert werden."
                exit 1
            fi

            read -r -p "Server-Zertifikat vertrauen (Self-Signed / Internal CA)? [J/n]: " trust_cert
            trust_cert="${trust_cert:-J}"
            if [[ "$trust_cert" =~ ^[jJyY] ]]; then
                set_env_var "DB_TRUST_SERVER_CERTIFICATE" "true"
            else
                set_env_var "DB_TRUST_SERVER_CERTIFICATE" "false"
            fi
            set_env_var "DB_ENCRYPT" "true"
        elif [ "$TARGET_DRIVER" = "pgsql" ]; then
            set_env_var "INSTALL_MSSQL" "false"
            set_env_var "ACCEPT_MSSQL_EULA" "N"
            set_env_var "DB_SSL_MODE" "prefer"
        else
            set_env_var "INSTALL_MSSQL" "false"
            set_env_var "ACCEPT_MSSQL_EULA" "N"
        fi
    fi

    # Docker-Container für lokale DB abschalten (Profil local-db weglassen)
    if [ "$IS_DEV" = "true" ]; then
        set_env_var "COMPOSE_PROFILES" "dev"
    else
        set_env_var "COMPOSE_PROFILES" ""
    fi
    echo "✅ Externe Unternehmens-Datenbank (${TARGET_DRIVER}) konfiguriert."

else
    # Integrierte Docker-Datenbank (MySQL 8.4)
    set_env_var "DB_DRIVER" "mysql"
    set_env_var "DB_HOST" "db"
    set_env_var "DB_PORT" "3306"
    set_env_var "INSTALL_MSSQL" "false"
    set_env_var "ACCEPT_MSSQL_EULA" "N"

    if [ "$IS_DEV" = "true" ]; then
        set_env_var "COMPOSE_PROFILES" "local-db,dev"
    else
        set_env_var "COMPOSE_PROFILES" "local-db"
    fi

    current_pw=$(get_env_var "DB_PASSWORD" "secret_password")

    if [ "$IS_DEV" = "false" ]; then
        # Produktivbetrieb: Standardpasswort ablehnen
        if [ "$current_pw" = "secret_password" ] || [ -z "$current_pw" ]; then
            echo "⚠️  Sicherheitshinweis: Im Produktivbetrieb MUSS ein individuelles Kennwort gesetzt werden!"
            if [ -t 0 ]; then
                prompt_new_password
            else
                echo "❌ Abbruch: Im nicht-interaktiven Produktivmodus muss DB_PASSWORD in ${ENV_FILE} vorkonfiguriert sein."
                exit 1
            fi
        else
            if [ -t 0 ]; then
                echo "Aktuelles DB-Passwort ist bereits gesetzt."
                echo "   [1] Bestehendes Passwort beibehalten (Standard)"
                echo "   [2] Neues Passwort vergeben"
                read -r -p "Auswahl [1/2] (Standard: 1): " pw_choice
                pw_choice="${pw_choice:-1}"
                if [ "$pw_choice" = "2" ]; then
                    prompt_new_password
                else
                    echo "-> Bestehendes Passwort wird beibehalten."
                fi
            else
                echo "-> Nicht-interaktiver Modus: Bestehendes Passwort wird beibehalten."
            fi
        fi
    else
        # Entwicklungsmodus
        if [ -t 0 ]; then
            echo "Möchten Sie das Datenbank-Passwort ändern? (Aktuell: '$current_pw')"
            echo "   [1] Mit Vorgabe fortfahren (Standard)"
            echo "   [2] Neues Passwort vergeben"
            read -r -p "Auswahl [1/2] (Standard: 1): " pw_choice
            pw_choice="${pw_choice:-1}"

            if [ "$pw_choice" = "2" ]; then
                prompt_new_password
            else
                echo "-> Vorgabe-Passwort wird beibehalten."
            fi
        else
            echo "-> Nicht-interaktiver Modus: Vorgabe-Passwort wird beibehalten."
        fi
    fi
fi

# ---------------------------------------------------------
# SCHRITT 4: Docker Compose starten
# ---------------------------------------------------------
COMPOSE_ARGS=()
if [ "$IS_DEV" != "true" ] && [ -f "docker-compose.prod.yml" ]; then
    COMPOSE_ARGS=(-f docker-compose.yml -f docker-compose.prod.yml)
    echo ""
    echo "🚀 [4/4] Starte gehärteten Produktions-Stack (docker-compose.yml + docker-compose.prod.yml)..."
else
    echo ""
    echo "🚀 [4/4] Starte Container mit Docker Compose..."
fi
docker compose "${COMPOSE_ARGS[@]}" down --remove-orphans >/dev/null 2>&1 || true
docker compose "${COMPOSE_ARGS[@]}" up -d --build

# 4.1 Falls das Passwort geändert wurde, mit bestehendem MySQL-Datenvolumen synchronisieren
if [ "$PASSWORD_CHANGED" = "true" ] && [ "${db_choice:-1}" = "1" ]; then
    echo "⏳ Warte auf Datenbank-Bereitschaft zur Passwort-Prüfung..."
    for i in $(seq 1 30); do
        if docker compose "${COMPOSE_ARGS[@]}" exec -T -e MYSQL_PWD="${NEW_ROOT_PASSWORD}" db mysqladmin ping -h localhost -u root >/dev/null 2>&1 || \
           docker compose "${COMPOSE_ARGS[@]}" exec -T -e MYSQL_PWD="${OLD_ROOT_PASSWORD}" db mysqladmin ping -h localhost -u root >/dev/null 2>&1 || \
           docker compose "${COMPOSE_ARGS[@]}" exec -T -e MYSQL_PWD="root_secret" db mysqladmin ping -h localhost -u root >/dev/null 2>&1; then
            break
        fi
        sleep 1
    done

    # Prüfen ob MySQL das neue Passwort akzeptiert oder noch das alte hat
    CHECK_USER=$(get_env_var "DB_USERNAME" "serviceanker_user")
    SAFE_SQL_USER=${CHECK_USER//\\/\\\\}
    SAFE_SQL_USER=${SAFE_SQL_USER//\'/\'\'}
    SAFE_SQL_PW=${NEW_DB_PASSWORD//\\/\\\\}
    SAFE_SQL_PW=${SAFE_SQL_PW//\'/\'\'}
    SAFE_SQL_ROOT_PW=${NEW_ROOT_PASSWORD//\\/\\\\}
    SAFE_SQL_ROOT_PW=${SAFE_SQL_ROOT_PW//\'/\'\'}
    if ! docker compose "${COMPOSE_ARGS[@]}" exec -T -e MYSQL_PWD="$NEW_DB_PASSWORD" db mysql -u "$CHECK_USER" -e "SELECT 1;" >/dev/null 2>&1; then
        echo "🔄 Bestehendes MySQL-Datenvolumen erkannt. Synchronisiere Benutzer-Passwort..."
        SYNC_OK=false
        for r_pw in "${OLD_ROOT_PASSWORD}" "root_secret" "${OLD_DB_PASSWORD}_root" "${NEW_ROOT_PASSWORD}"; do
            if [ -n "$r_pw" ] && printf "ALTER USER '%s'@'%%' IDENTIFIED BY '%s'; ALTER USER 'root'@'%%' IDENTIFIED BY '%s'; ALTER USER 'root'@'localhost' IDENTIFIED BY '%s'; FLUSH PRIVILEGES;\n" "$SAFE_SQL_USER" "$SAFE_SQL_PW" "$SAFE_SQL_ROOT_PW" "$SAFE_SQL_ROOT_PW" | docker compose "${COMPOSE_ARGS[@]}" exec -T -e MYSQL_PWD="$r_pw" db mysql -u root >/dev/null 2>&1; then
                SYNC_OK=true
                echo "✅ Datenbank-Passwörter im bestehenden MySQL-Volumen erfolgreich synchronisiert."
                break
            fi
        done

        if [ "$SYNC_OK" = "true" ]; then
            echo "🔄 Starte Anwendungs-Container neu..."
            docker compose "${COMPOSE_ARGS[@]}" restart app worker >/dev/null 2>&1 || true
        else
            echo "⚠️  Automatischer Abgleich fehlgeschlagen. Bitte altes Root-Passwort manuell prüfen."
        fi
    fi
fi

# 4.2 Idempotentes Seeding explizit mit gewählter Initialsprache sicherstellen
AUTO_SEED_VAL=$(get_env_var "AUTO_SEED" "true")
if [ "$AUTO_SEED_VAL" = "true" ]; then
    SEED_FLAG="--core-only"
    if [ "$(get_env_var "SEED_TEST_DATA" "false")" = "true" ]; then
        SEED_FLAG="--with-test-data"
    fi
    echo "🌱 Synchronisiere Stammdaten & Initialsprache (--locale=${APP_LOCALE})..."
    docker compose "${COMPOSE_ARGS[@]}" exec -T app php database/seeds/seed.php "$SEED_FLAG" --locale="$APP_LOCALE" >/dev/null 2>&1 || true
fi

APP_P=$(get_env_var "APP_PORT" "8080")
MAIL_P=$(get_env_var "MAILPIT_UI_PORT" "8025")
DB_P=$(get_env_var "DB_EXTERNAL_PORT" "3306")
DB_USER=$(get_env_var "DB_USERNAME" "serviceanker_user")
DB_NAME=$(get_env_var "DB_DATABASE" "serviceanker")

echo ""
echo "=================================================="
echo "🎉 ServiceAnker erfolgreich gestartet!"
echo "=================================================="
echo "🌐 Web-App:        http://localhost:${APP_P}"
echo "🌍 Sprache:        ${APP_LOCALE}"

if [ "$IS_DEV" = "true" ]; then
    echo "✉️  Mailpit:        http://localhost:${MAIL_P}"
    echo "🗄️  MySQL (extern): localhost:${DB_P} (DB: ${DB_NAME}, User: ${DB_USER})"
    echo "🛠️  Modus:          Entwicklung (Debug aktiv, Dev-Tools online)"
else
    echo "🔒 Modus:          Produktivbetrieb (gehärtet: read-only, 127.0.0.1:${APP_P}, display_errors=Off)"
    echo "🛡️  Dev-Tools:      Deaktiviert (Mailpit offline)"
    echo "🗄️  MySQL:          Nur intern im Docker-Netzwerk (nicht am Host veröffentlicht)"
fi

# Automatischen Installationsbericht erzeugen
echo ""
echo "📄 Erstelle automatischen Installationsbericht..."
docker compose "${COMPOSE_ARGS[@]}" exec -T app php cli/generate_install_report.php --type=docker --quiet 2>/dev/null || \
    php cli/generate_install_report.php --type=docker --quiet 2>/dev/null || true

if [ -f "storage/install/installation_report.md" ]; then
    echo "✅ Installationsbericht abgelegt unter:"
    echo "   • storage/install/installation_report.md"
    echo "   • storage/install/installation_report.json"
fi
echo "=================================================="
