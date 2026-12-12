#!/usr/bin/env bash
set -eo pipefail

ENV_FILE=".env"
ENV_EXAMPLE=".env.example"
ENV_APP_LOCALE="${APP_LOCALE:-}"
ENV_SEED_TEST_DATA="${SEED_TEST_DATA:-}"

echo "=================================================="
echo "⚓ ServiceAnker – Zero-Touch Deployment & Setup"
echo "=================================================="

# Native Bare-Metal Installation oder explizites Snap-Docker-Opt-in unterstützen
ALLOW_SNAP_DOCKER_OVERRIDE=false
if [ "${1:-}" = "--bare-metal" ] || [ "${1:-}" = "-b" ]; then
    echo "🚀 Starte nativen Bare-Metal-Setup-Assistenten..."
    shift || true
    exec php cli/setup_baremetal.php "$@"
elif [ "${1:-}" = "--allow-snap-docker" ]; then
    ALLOW_SNAP_DOCKER_OVERRIDE=true
    shift || true
fi

# Pre-Flight: Ubuntu Snap-Docker + AppArmor-Konflikt mit `no-new-privileges:true` erkennen
is_snap_docker() {
    local root_dir docker_bin
    root_dir=$(docker info --format '{{.DockerRootDir}}' 2>/dev/null || true)
    if [ -n "$root_dir" ]; then
        case "$root_dir" in
            */snap/docker/*|/var/snap/docker*)
                return 0
                ;;
            *)
                return 1
                ;;
        esac
    fi
    docker_bin=$(command -v docker 2>/dev/null || true)
    case "$docker_bin" in
        /snap/bin/docker|/snap/docker/*)
            return 0
            ;;
    esac
    return 1
}

USE_SNAP_OVERRIDE=false
if is_snap_docker; then
    SNAP_ROOT_DIR=$(docker info --format '{{.DockerRootDir}}' 2>/dev/null || echo "/var/snap/docker")
    echo ""
    echo "⚠️  Ubuntu Snap-Docker erkannt (${SNAP_ROOT_DIR})!"
    echo "   Unter Snap-Docker blockiert das Snap-AppArmor-Profil Container mit"
    echo "   'security_opt: no-new-privileges:true' beim Start ('operation not permitted')."
    echo "   Empfehlung (Produktion): Auf das offizielle Docker-Engine-APT-Paket (docker-ce)"
    echo "   wechseln, damit 'no-new-privileges:true' aktiv bleiben kann (siehe docs/hardening.md)."

    if [ ! -f "docker-compose.snap.yml" ]; then
        echo "❌ Abbruch: Kompatibilitäts-Override 'docker-compose.snap.yml' nicht gefunden." >&2
        exit 1
    fi

    if [ "$ALLOW_SNAP_DOCKER_OVERRIDE" = "true" ]; then
        echo "-> Explizites Opt-in (--allow-snap-docker): Aktiviere docker-compose.snap.yml"
        echo "   (entfernt nur 'no-new-privileges:true'; cap_drop, read_only, tmpfs & Limits bleiben aktiv)."
        USE_SNAP_OVERRIDE=true
    elif [ -t 0 ]; then
        echo ""
        echo "   [1] Abbrechen und zuerst auf offizielles Docker CE (APT) wechseln (Empfohlen)"
        echo "   [2] Mit Snap-Kompatibilitäts-Override (docker-compose.snap.yml) fortfahren"
        echo "       (entfernt nur 'no-new-privileges:true'; cap_drop, read_only & Limits bleiben aktiv)"
        read -r -p "Auswahl [1/2] (Standard: 1): " snap_choice
        snap_choice="${snap_choice:-1}"
        if [ "$snap_choice" = "2" ]; then
            echo "-> Snap-Kompatibilitäts-Override aktiviert (docker-compose.snap.yml)."
            USE_SNAP_OVERRIDE=true
        else
            echo "🛑 Deployment abgebrochen. Migrationshinweise: docs/hardening.md (Abschnitt 4)."
            exit 1
        fi
    else
        echo "❌ Abbruch (Fail-Closed im nicht-interaktiven Modus):" >&2
        echo "   Für Snap-Docker entweder auf offizielles Docker CE (APT) wechseln (empfohlen)" >&2
        echo "   oder explizit './deploy.sh --allow-snap-docker' ausführen." >&2
        exit 1
    fi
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
    if [ -n "$ENV_SEED_TEST_DATA" ]; then
        case "$(printf '%s' "$ENV_SEED_TEST_DATA" | tr '[:upper:]' '[:lower:]' | tr -d '[:space:]')" in
            1|true|yes|on)
                echo "-> Nicht-interaktiver Modus: Testdaten-Seeding aus Umgebungsvariable übernommen (SEED_TEST_DATA=true)."
                seed_choice="2"
                ;;
            *)
                echo "-> Nicht-interaktiver Modus: Basis-Seeding aus Umgebungsvariable übernommen (SEED_TEST_DATA=false)."
                seed_choice="1"
                ;;
        esac
    elif [ "$IS_DEV" = "true" ]; then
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
    # Im Produktivbetrieb: MySQL an 127.0.0.1 binden (bei docker-compose.prod.yml gar nicht am Host veröffentlicht)
    set_env_var "DB_BIND_IP" "127.0.0.1"
    if [ ! -f "docker-compose.prod.yml" ]; then
        check_and_configure_port "DB_EXTERNAL_PORT" "MySQL lokal (127.0.0.1)" 3306
    fi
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
# SCHRITT 4: Docker Compose starten, DB-Härtung & Readiness-Check
# ---------------------------------------------------------
is_placeholder_secret() {
    local val="$1"
    if [ -z "$val" ] || [ "$val" = "secret_password" ] || [ "$val" = "root_secret" ]; then
        return 0
    fi
    case "$val" in
        StarkesPasswort_*) return 0 ;;
    esac
    return 1
}

sql_escape_literal() {
    local val="$1"
    val=${val//\\/\\\\}
    val=${val//\'/\'\'}
    printf '%s' "$val"
}

wait_for_db_ready() {
    echo "⏳ Warte auf Datenbank-Bereitschaft (serviceanker_db)..."
    local i status
    for i in $(seq 1 60); do
        status=$(docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' serviceanker_db 2>/dev/null || echo "starting")
        if [ "$status" = "healthy" ]; then
            return 0
        fi
        if [ "$status" = "exited" ] || [ "$status" = "dead" ] || [ "$status" = "unhealthy" ]; then
            return 1
        fi
        sleep 1
    done
    return 1
}

find_working_root_password() {
    local candidate
    for candidate in "$@"; do
        if [ -n "$candidate" ] && docker compose "${COMPOSE_ARGS[@]}" exec -T -e MYSQL_PWD="$candidate" db mysql -u root -e "SELECT 1;" >/dev/null 2>&1; then
            printf '%s' "$candidate"
            return 0
        fi
    done
    return 1
}

apply_mysql_least_privilege_grants() {
    local mode="$1"
    local root_pw="$2"
    shift 2
    if [ "$mode" = "exec" ]; then
        docker compose "${COMPOSE_ARGS[@]}" exec -T app php \
            cli/generate_db_grants.php --driver=mysql --env=docker-local "$@" \
            | docker compose "${COMPOSE_ARGS[@]}" exec -T -e MYSQL_PWD="$root_pw" db mysql -u root >/dev/null
    else
        docker compose "${COMPOSE_ARGS[@]}" run --rm -T --no-deps --entrypoint php app \
            cli/generate_db_grants.php --driver=mysql --env=docker-local "$@" \
            | docker compose "${COMPOSE_ARGS[@]}" exec -T -e MYSQL_PWD="$root_pw" db mysql -u root >/dev/null
    fi
}

wait_for_app_ready() {
    echo "⏳ Warte auf Start, Migrationen und Erreichbarkeit der Web-App (serviceanker_app)..."
    local i state restarts http_code
    for i in $(seq 1 45); do
        state=$(docker inspect -f '{{.State.Status}}' serviceanker_app 2>/dev/null || echo "unknown")
        restarts=$(docker inspect -f '{{.RestartCount}}' serviceanker_app 2>/dev/null || echo "0")

        if [ "$state" = "restarting" ] || [ "$state" = "exited" ] || [ "$state" = "dead" ] || [ "${restarts:-0}" -gt 0 ]; then
            echo ""
            echo "❌ Fehler: Container 'serviceanker_app' wurde unerwartet beendet (Status: ${state}, Restarts: ${restarts})." >&2
            echo "📋 Letzte Protokollausgaben (serviceanker_app):" >&2
            docker compose "${COMPOSE_ARGS[@]}" logs --tail=40 app >&2 || true
            return 1
        fi

        if [ "$state" = "running" ]; then
            http_code=$(docker compose "${COMPOSE_ARGS[@]}" exec -T app curl -sS -o /dev/null -w '%{http_code}' http://127.0.0.1:8080/login 2>/dev/null || true)
            if [[ "$http_code" =~ ^[23][0-9][0-9]$ ]]; then
                return 0
            fi
            if [[ "$http_code" =~ ^5[0-9][0-9]$ ]]; then
                echo ""
                echo "❌ Fehler: Web-App antwortet mit HTTP ${http_code} auf /login." >&2
                echo "📋 Letzte Protokollausgaben (serviceanker_app):" >&2
                docker compose "${COMPOSE_ARGS[@]}" logs --tail=40 app >&2 || true
                return 1
            fi
        fi

        sleep 2
    done

    echo ""
    echo "❌ Fehler: Web-App war innerhalb von 90 Sekunden nicht erreichbar." >&2
    echo "📋 Letzte Protokollausgaben (serviceanker_app):" >&2
    docker compose "${COMPOSE_ARGS[@]}" logs --tail=40 app >&2 || true
    return 1
}

extract_initial_admin_passwords() {
    local seed_out="$1"
    local raw_lines=""
    if [ -n "$seed_out" ]; then
        raw_lines=$(printf '%s\n' "$seed_out" | grep -E '\[!\] (Einmal-Initialpasswort|One-time initial password)' || true)
    fi
    if [ -z "$raw_lines" ]; then
        raw_lines=$(docker compose "${COMPOSE_ARGS[@]}" logs --no-log-prefix app 2>/dev/null \
            | grep -E '\[!\] (Einmal-Initialpasswort|One-time initial password)' || true)
    fi
    if [ -n "$raw_lines" ]; then
        printf '%s\n' "$raw_lines" | tr -d '\r'
    fi
}

COMPOSE_ARGS=()
COMPOSE_CMD_HINT="docker compose"
if [ "$IS_DEV" != "true" ] && [ -f "docker-compose.prod.yml" ]; then
    COMPOSE_ARGS=(-f docker-compose.yml -f docker-compose.prod.yml)
    COMPOSE_CMD_HINT="docker compose -f docker-compose.yml -f docker-compose.prod.yml"
fi

if [ "$USE_SNAP_OVERRIDE" = "true" ]; then
    if [ "${#COMPOSE_ARGS[@]}" -eq 0 ]; then
        COMPOSE_ARGS=(-f docker-compose.yml -f docker-compose.snap.yml)
        COMPOSE_CMD_HINT="docker compose -f docker-compose.yml -f docker-compose.snap.yml"
    else
        COMPOSE_ARGS+=(-f docker-compose.snap.yml)
        COMPOSE_CMD_HINT="${COMPOSE_CMD_HINT} -f docker-compose.snap.yml"
    fi
fi

echo ""
if [ "$IS_DEV" != "true" ] && [ -f "docker-compose.prod.yml" ]; then
    if [ "$USE_SNAP_OVERRIDE" = "true" ]; then
        echo "🚀 [4/4] Starte Produktions-Stack mit Snap-Kompatibilitäts-Override (docker-compose.yml + docker-compose.prod.yml + docker-compose.snap.yml)..."
    else
        echo "🚀 [4/4] Starte gehärteten Produktions-Stack (docker-compose.yml + docker-compose.prod.yml)..."
    fi
else
    if [ "$USE_SNAP_OVERRIDE" = "true" ]; then
        echo "🚀 [4/4] Starte Container mit Docker Compose + Snap-Kompatibilitäts-Override (docker-compose.yml + docker-compose.snap.yml)..."
    else
        echo "🚀 [4/4] Starte Container mit Docker Compose..."
    fi
fi

DB_NAME=$(get_env_var "DB_DATABASE" "serviceanker")
DB_USER=$(get_env_var "DB_USERNAME" "serviceanker_user")
DB_PASS=$(get_env_var "DB_PASSWORD" "secret_password")
DB_ROOT_PASS=$(get_env_var "DB_ROOT_PASSWORD" "root_secret")
DB_MIG_USER=$(get_env_var "DB_MIGRATION_USERNAME" "")
DB_MIG_PASS=$(get_env_var "DB_MIGRATION_PASSWORD" "")
DB_AUD_USER=$(get_env_var "DB_AUDIT_READONLY_USERNAME" "")
DB_AUD_PASS=$(get_env_var "DB_AUDIT_READONLY_PASSWORD" "")

HAS_LP_MIGRATOR=false
HAS_LP_AUDITOR=false
GRANT_EXTRA_ARGS=(--no-auditor)

if [ "${db_choice:-1}" = "1" ]; then
    if [ -n "$DB_MIG_USER" ] && [ "$DB_MIG_USER" != "$DB_USER" ]; then
        if is_placeholder_secret "$DB_MIG_PASS"; then
            echo "❌ Fehler: DB_MIGRATION_USERNAME='${DB_MIG_USER}' ist in ${ENV_FILE} gesetzt, aber DB_MIGRATION_PASSWORD fehlt oder ist ein Platzhalter." >&2
            exit 1
        fi
        HAS_LP_MIGRATOR=true
    fi
    if [ -n "$DB_AUD_USER" ]; then
        if is_placeholder_secret "$DB_AUD_PASS"; then
            echo "❌ Fehler: DB_AUDIT_READONLY_USERNAME='${DB_AUD_USER}' ist in ${ENV_FILE} gesetzt, aber DB_AUDIT_READONLY_PASSWORD fehlt oder ist ein Platzhalter." >&2
            exit 1
        fi
        HAS_LP_AUDITOR=true
        GRANT_EXTRA_ARGS=()
    fi
fi

docker compose "${COMPOSE_ARGS[@]}" down --remove-orphans >/dev/null 2>&1 || true

ACTIVE_ROOT_PW=""
LP_APPLIED=false

if [ "${db_choice:-1}" = "1" ]; then
    # 4.1 Images bauen und MySQL zuerst starten, damit Zugangsdaten & Least-Privilege-User vor dem App-Start existieren
    docker compose "${COMPOSE_ARGS[@]}" build
    docker compose "${COMPOSE_ARGS[@]}" up -d db

    if ! wait_for_db_ready; then
        echo "❌ Fehler: Datenbank-Container 'serviceanker_db' ist nicht bereit." >&2
        docker compose "${COMPOSE_ARGS[@]}" logs --tail=30 db >&2 || true
        exit 1
    fi

    ACTIVE_ROOT_PW=$(find_working_root_password "$DB_ROOT_PASS" "$OLD_ROOT_PASSWORD" "$NEW_ROOT_PASSWORD" "root_secret" "${OLD_DB_PASSWORD}_root" || true)

    # 4.2 Zugangsdaten gegen das MySQL-Volumen prüfen & bei Bedarf synchronisieren
    NEED_DB_SYNC=false
    if [ "$PASSWORD_CHANGED" = "true" ]; then
        NEED_DB_SYNC=true
    elif ! docker compose "${COMPOSE_ARGS[@]}" exec -T -e MYSQL_PWD="$DB_PASS" db mysql -u "$DB_USER" -e "SELECT 1;" >/dev/null 2>&1; then
        NEED_DB_SYNC=true
    fi

    if [ "$NEED_DB_SYNC" = "true" ]; then
        if [ -n "$ACTIVE_ROOT_PW" ]; then
            echo "🔄 Synchronisiere Datenbank-Zugangsdaten im MySQL-Volumen..."
            SAFE_SQL_DB=${DB_NAME//\`/\`\`}
            SAFE_SQL_USER=$(sql_escape_literal "$DB_USER")
            SAFE_SQL_PW=$(sql_escape_literal "$DB_PASS")
            SAFE_SQL_ROOT_PW=$(sql_escape_literal "$DB_ROOT_PASS")
            SYNC_SQL="CREATE DATABASE IF NOT EXISTS \`${SAFE_SQL_DB}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE USER IF NOT EXISTS '${SAFE_SQL_USER}'@'%' IDENTIFIED BY '${SAFE_SQL_PW}'; ALTER USER '${SAFE_SQL_USER}'@'%' IDENTIFIED BY '${SAFE_SQL_PW}';"
            if [ "$HAS_LP_MIGRATOR" != "true" ]; then
                SYNC_SQL="${SYNC_SQL} GRANT ALL PRIVILEGES ON \`${SAFE_SQL_DB}\`.* TO '${SAFE_SQL_USER}'@'%';"
            fi
            SYNC_SQL="${SYNC_SQL} ALTER USER 'root'@'%' IDENTIFIED BY '${SAFE_SQL_ROOT_PW}'; ALTER USER 'root'@'localhost' IDENTIFIED BY '${SAFE_SQL_ROOT_PW}'; FLUSH PRIVILEGES;"
            if printf '%s\n' "$SYNC_SQL" | docker compose "${COMPOSE_ARGS[@]}" exec -T -e MYSQL_PWD="$ACTIVE_ROOT_PW" db mysql -u root >/dev/null 2>&1; then
                ACTIVE_ROOT_PW="$DB_ROOT_PASS"
                echo "✅ Datenbank-Passwörter im MySQL-Volumen erfolgreich synchronisiert."
            else
                echo "❌ Fehler: Automatischer Passwort-Abgleich gegen das MySQL-Volumen fehlgeschlagen." >&2
                exit 1
            fi
        else
            echo "" >&2
            echo "❌ Fehler: Anmeldung an der integrierten MySQL-Datenbank fehlgeschlagen!" >&2
            echo "   Ein bestehendes Docker-Volume (db_data) enthält andere Zugangsdaten als in ${ENV_FILE}." >&2
            echo "   Lösungswege:" >&2
            echo "   • Für eine komplette Neuinstallation (löscht alte DB-Daten):" >&2
            echo "     ${COMPOSE_CMD_HINT} down -v && ./deploy.sh" >&2
            echo "   • Zum Erhalt bestehender Daten: DB_PASSWORD / DB_ROOT_PASSWORD in ${ENV_FILE} an das Volume anpassen." >&2
            exit 1
        fi
    fi

    # 4.3 Least-Privilege-Benutzer aus .env vor dem App-Start anlegen (Pass 1: Migration-User, Runtime-User, optional Revisor)
    if [ "$HAS_LP_MIGRATOR" = "true" ]; then
        LP_DESC="Migration: ${DB_MIG_USER}, Runtime: ${DB_USER}"
        if [ "$HAS_LP_AUDITOR" = "true" ]; then
            LP_DESC="${LP_DESC}, Revisor: ${DB_AUD_USER}"
        fi
        if [ -n "$ACTIVE_ROOT_PW" ]; then
            echo "🔐 Provisioniere Least-Privilege-Datenbankbenutzer aus ${ENV_FILE} (${LP_DESC})..."
            if ! apply_mysql_least_privilege_grants "run" "$ACTIVE_ROOT_PW" "${GRANT_EXTRA_ARGS[@]}"; then
                echo "❌ Fehler: Anlegen der Least-Privilege-Benutzer über cli/generate_db_grants.php fehlgeschlagen." >&2
                exit 1
            fi
            if ! docker compose "${COMPOSE_ARGS[@]}" exec -T -e MYSQL_PWD="$DB_MIG_PASS" db mysql -u "$DB_MIG_USER" -e "SELECT 1;" >/dev/null 2>&1; then
                echo "❌ Fehler: Anmeldung des Migrations-Users '${DB_MIG_USER}' nach Provisionierung fehlgeschlagen." >&2
                exit 1
            fi
            LP_APPLIED=true
            echo "✅ Least-Privilege-Datenbankbenutzer erfolgreich angelegt."
        elif docker compose "${COMPOSE_ARGS[@]}" exec -T -e MYSQL_PWD="$DB_MIG_PASS" db mysql -u "$DB_MIG_USER" -e "SELECT 1;" >/dev/null 2>&1; then
            echo "ℹ️  Migrations-User '${DB_MIG_USER}' ist bereits aktiv (ohne Root-Abgleich)."
        else
            echo "❌ Fehler: DB_MIGRATION_USERNAME='${DB_MIG_USER}' ist gesetzt, konnte aber ohne gültiges DB_ROOT_PASSWORD nicht angelegt werden." >&2
            exit 1
        fi
    fi

    # 4.4 Web-App, Worker (und ggf. Mailpit) starten
    docker compose "${COMPOSE_ARGS[@]}" up -d
else
    docker compose "${COMPOSE_ARGS[@]}" up -d --build
fi

# 4.5 Warten, bis Migrationen & Apache im App-Container stabil laufen
if ! wait_for_app_ready; then
    exit 1
fi

# 4.6 Least-Privilege Pass 2: Nach Erst-Migrationen Tabellen-Grants (UPDATE/DELETE außer audit_logs & Revisor-SELECT) finalisieren
if [ "$LP_APPLIED" = "true" ] && [ -n "$ACTIVE_ROOT_PW" ]; then
    echo "🔐 Finalisiere Tabellen-Grants & Audit-Trail-Härtung (audit_logs strikt Append-Only)..."
    if ! apply_mysql_least_privilege_grants "exec" "$ACTIVE_ROOT_PW" "${GRANT_EXTRA_ARGS[@]}"; then
        echo "❌ Fehler: Finalisierung der Least-Privilege-Tabellen-Grants fehlgeschlagen." >&2
        exit 1
    fi
    if [ "$HAS_LP_AUDITOR" = "true" ]; then
        if ! docker compose "${COMPOSE_ARGS[@]}" exec -T -e MYSQL_PWD="$DB_AUD_PASS" db mysql -u "$DB_AUD_USER" "$DB_NAME" -e "SELECT COUNT(*) FROM audit_logs;" >/dev/null 2>&1; then
            echo "⚠️  Hinweis: Revisor-Lesezugriff für '${DB_AUD_USER}' auf audit_logs konnte nicht bestätigt werden." >&2
        fi
    fi
    echo "✅ Least-Privilege-Rechte aktiv (Runtime ohne DDL, audit_logs Append-Only)."
elif [ "${db_choice:-1}" = "1" ] && [ "$HAS_LP_AUDITOR" = "true" ] && [ -n "$ACTIVE_ROOT_PW" ]; then
    echo "🔐 Provisioniere Read-Only Revisor-User '${DB_AUD_USER}' auf audit_logs..."
    SAFE_SQL_DB=${DB_NAME//\`/\`\`}
    SAFE_SQL_AUD_USER=$(sql_escape_literal "$DB_AUD_USER")
    SAFE_SQL_AUD_PW=$(sql_escape_literal "$DB_AUD_PASS")
    AUD_SQL="CREATE USER IF NOT EXISTS '${SAFE_SQL_AUD_USER}'@'%' IDENTIFIED BY '${SAFE_SQL_AUD_PW}'; ALTER USER '${SAFE_SQL_AUD_USER}'@'%' IDENTIFIED BY '${SAFE_SQL_AUD_PW}'; REVOKE ALL PRIVILEGES, GRANT OPTION FROM '${SAFE_SQL_AUD_USER}'@'%'; GRANT SELECT ON \`${SAFE_SQL_DB}\`.\`audit_logs\` TO '${SAFE_SQL_AUD_USER}'@'%'; FLUSH PRIVILEGES;"
    if printf '%s\n' "$AUD_SQL" | docker compose "${COMPOSE_ARGS[@]}" exec -T -e MYSQL_PWD="$ACTIVE_ROOT_PW" db mysql -u root >/dev/null 2>&1; then
        echo "✅ Revisor-User '${DB_AUD_USER}' erfolgreich eingerichtet."
    else
        echo "⚠️  Hinweis: Revisor-User '${DB_AUD_USER}' konnte nicht automatisch eingerichtet werden." >&2
    fi
fi

# 4.7 Idempotentes Seeding explizit mit gewählter Initialsprache sicherstellen (erst nach erfolgreicher Migration)
SEED_OUTPUT=""
AUTO_SEED_VAL=$(get_env_var "AUTO_SEED" "true")
if [ "$AUTO_SEED_VAL" = "true" ]; then
    SEED_FLAG="--core-only"
    if [ "$(get_env_var "SEED_TEST_DATA" "false")" = "true" ]; then
        SEED_FLAG="--with-test-data"
    fi
    echo "🌱 Synchronisiere Stammdaten & Initialsprache (--locale=${APP_LOCALE})..."
    if ! SEED_OUTPUT=$(docker compose "${COMPOSE_ARGS[@]}" exec -T app php cli/seed.php "$SEED_FLAG" --locale="$APP_LOCALE" 2>&1); then
        echo "⚠️  Hinweis: Stammdaten-Seeding meldete einen Fehler. Prüfe Details via '${COMPOSE_CMD_HINT} exec app php cli/seed.php ${SEED_FLAG} --locale=${APP_LOCALE}'." >&2
    fi
fi

APP_P=$(get_env_var "APP_PORT" "8080")
MAIL_P=$(get_env_var "MAILPIT_UI_PORT" "8025")
DB_P=$(get_env_var "DB_EXTERNAL_PORT" "3306")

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

if [ "$USE_SNAP_OVERRIDE" = "true" ]; then
    echo "⚠️  Snap-Override:  Aktiv (docker-compose.snap.yml – ohne no-new-privileges; für Produktion Docker CE via APT empfohlen)"
    echo "📌 Compose-Befehl: ${COMPOSE_CMD_HINT}"
fi

if [ "$LP_APPLIED" = "true" ]; then
    if [ "$HAS_LP_AUDITOR" = "true" ]; then
        echo "🔐 DB-Härtung:     Stufe C (Least-Privilege + Revisor: ${DB_USER} / ${DB_MIG_USER} / ${DB_AUD_USER})"
    else
        echo "🔐 DB-Härtung:     Stufe B (Least-Privilege: ${DB_USER} / ${DB_MIG_USER})"
    fi
fi

INITIAL_ADMIN_PASSWORDS=$(extract_initial_admin_passwords "$SEED_OUTPUT")
if [ -n "$INITIAL_ADMIN_PASSWORDS" ]; then
    echo ""
    if [ -t 1 ] && [ -z "${CI:-}" ] && [ -z "${GITHUB_ACTIONS:-}" ]; then
        echo "🔑 Initial-Zugangsdaten (Erstinstallation – bitte sicher ablegen):"
        while IFS= read -r pw_line; do
            [ -n "$pw_line" ] && echo "   • ${pw_line}"
        done <<< "$INITIAL_ADMIN_PASSWORDS"
        echo "   ℹ️  Passwortwechsel beim ersten Login erzwungen; nicht im Installationsbericht gespeichert."
    else
        echo "🔑 Initial-Zugangsdaten (Erstinstallation):"
        echo "   • Aus Sicherheitsgründen nicht in nicht-interaktiven/CI-Logs ausgegeben."
        echo "   • Abruf im Terminal: ${COMPOSE_CMD_HINT} logs app | grep -E \"Initialpasswort|initial password\""
    fi
fi

# Automatischen Installationsbericht im laufenden App-Container erzeugen & im Prod-Modus auf Host synchronisieren
echo ""
echo "📄 Erstelle automatischen Installationsbericht..."
if docker compose "${COMPOSE_ARGS[@]}" exec -T app php cli/generate_install_report.php --type=docker --quiet; then
    if [ "$IS_DEV" != "true" ] && [ -f "docker-compose.prod.yml" ]; then
        mkdir -p storage/install
        docker compose "${COMPOSE_ARGS[@]}" cp app:/var/www/html/storage/install/installation_report.md storage/install/installation_report.md >/dev/null 2>&1 || true
        docker compose "${COMPOSE_ARGS[@]}" cp app:/var/www/html/storage/install/installation_report.json storage/install/installation_report.json >/dev/null 2>&1 || true
    fi
else
    echo "⚠️  Hinweis: Installationsbericht konnte im App-Container nicht erstellt werden." >&2
fi

if [ -f "storage/install/installation_report.md" ]; then
    echo "✅ Installationsbericht abgelegt unter:"
    echo "   • storage/install/installation_report.md"
    echo "   • storage/install/installation_report.json"
fi
echo "=================================================="
