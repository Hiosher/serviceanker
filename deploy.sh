#!/usr/bin/env bash
set -eo pipefail

ENV_FILE=".env"
ENV_EXAMPLE=".env.example"
ENV_APP_LOCALE="${APP_LOCALE:-}"
ENV_SEED_TEST_DATA="${SEED_TEST_DATA:-}"
DEPLOY_LANG="de"

normalize_locale() {
    local raw
    raw=$(printf '%s' "${1:-}" | tr '[:upper:]' '[:lower:]' | tr -d '[:space:]')
    case "$raw" in
        2|en|en_*|en-*|english)
            echo "en"
            ;;
        *)
            echo "de"
            ;;
    esac
}

detect_default_locale() {
    if [ -f "$ENV_FILE" ]; then
        local env_val
        env_val=$( (grep -E '^APP_LOCALE=' "$ENV_FILE" 2>/dev/null || true) | head -n 1 | cut -d '=' -f2- | tr -d '"'\'' \r')
        if [ -n "$env_val" ]; then
            normalize_locale "$env_val"
            return
        fi
    fi

    local sys_loc
    sys_loc=$(printf '%s' "${LC_ALL:-${LC_MESSAGES:-${LANG:-}}}" | tr '[:upper:]' '[:lower:]')
    case "$sys_loc" in
        en|en_*|en-*)
            echo "en"
            ;;
        *)
            echo "de"
            ;;
    esac
}

t_echo() {
    if [ "$DEPLOY_LANG" = "en" ]; then
        printf '%s\n' "$2"
    else
        printf '%s\n' "$1"
    fi
}

t_err() {
    if [ "$DEPLOY_LANG" = "en" ]; then
        printf '%s\n' "$2" >&2
    else
        printf '%s\n' "$1" >&2
    fi
}

t_prompt() {
    if [ "$DEPLOY_LANG" = "en" ]; then
        printf '%s' "$2"
    else
        printf '%s' "$1"
    fi
}

# CLI-Argumente in beliebiger Reihenfolge parsen (--lang/--locale, --bare-metal/-b, --allow-snap-docker)
ALLOW_SNAP_DOCKER_OVERRIDE=false
BARE_METAL_MODE=false
CLI_LOCALE=""
BARE_METAL_ARGS=()

while [ "$#" -gt 0 ]; do
    case "$1" in
        --bare-metal|-b)
            BARE_METAL_MODE=true
            shift
            ;;
        --allow-snap-docker)
            ALLOW_SNAP_DOCKER_OVERRIDE=true
            shift
            ;;
        --lang=*|--locale=*)
            CLI_LOCALE="${1#*=}"
            shift
            ;;
        --lang|--locale)
            if [ "$#" -ge 2 ]; then
                CLI_LOCALE="$2"
                shift 2
            else
                shift
            fi
            ;;
        *)
            BARE_METAL_ARGS+=("$1")
            shift
            ;;
    esac
done

echo "=================================================="
echo "⚓ ServiceAnker – Zero-Touch Deployment & Setup"
echo "=================================================="

# Sprache zu Beginn festlegen (CLI > APP_LOCALE-Env > interaktive Auswahl > .env / System-Locale)
if [ -n "$CLI_LOCALE" ]; then
    DEPLOY_LANG=$(normalize_locale "$CLI_LOCALE")
    t_echo \
        "🌍 Sprache per Parameter gewählt: Deutsch (de)" \
        "🌍 Language selected via CLI option: English (en)"
elif [ -n "$ENV_APP_LOCALE" ]; then
    DEPLOY_LANG=$(normalize_locale "$ENV_APP_LOCALE")
    t_echo \
        "🌍 Sprache aus Umgebungsvariable übernommen: Deutsch (APP_LOCALE=de)" \
        "🌍 Language loaded from environment variable: English (APP_LOCALE=en)"
elif [ -t 0 ]; then
    DEFAULT_LOCALE=$(detect_default_locale)
    DEFAULT_LANG_CHOICE="1"
    if [ "$DEFAULT_LOCALE" = "en" ]; then
        DEFAULT_LANG_CHOICE="2"
    fi
    echo ""
    echo "🌍 Sprache / Language:"
    echo "   [1] Deutsch (de)"
    echo "   [2] English (en)"
    read -r -p "Auswahl / Choice [1/2, de/en] (Standard/Default: ${DEFAULT_LANG_CHOICE}): " lang_choice
    lang_choice="${lang_choice:-$DEFAULT_LANG_CHOICE}"
    DEPLOY_LANG=$(normalize_locale "$lang_choice")
else
    DEPLOY_LANG=$(detect_default_locale)
    t_echo \
        "🌍 Nicht-interaktiver Modus: Sprache Deutsch (de) gewählt." \
        "🌍 Non-interactive mode: Language English (en) selected."
fi

APP_LOCALE="$DEPLOY_LANG"

# Native Bare-Metal Installation an setup_baremetal.php weiterleiten (inkl. gewählter Sprache)
if [ "$BARE_METAL_MODE" = "true" ]; then
    t_echo \
        "🚀 Starte nativen Bare-Metal-Setup-Assistenten..." \
        "🚀 Launching native bare-metal setup wizard..."
    exec php cli/setup_baremetal.php "--locale=${APP_LOCALE}" "${BARE_METAL_ARGS[@]}"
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
    t_echo \
        "⚠️  Ubuntu Snap-Docker erkannt (${SNAP_ROOT_DIR})!" \
        "⚠️  Ubuntu Snap Docker detected (${SNAP_ROOT_DIR})!"
    t_echo \
        "   Unter Snap-Docker blockiert das Snap-AppArmor-Profil Container mit" \
        "   Under Snap Docker, the Snap AppArmor profile blocks containers using"
    t_echo \
        "   'security_opt: no-new-privileges:true' beim Start ('operation not permitted')." \
        "   'security_opt: no-new-privileges:true' at startup ('operation not permitted')."
    t_echo \
        "   Empfehlung (Produktion): Auf das offizielle Docker-Engine-APT-Paket (docker-ce)" \
        "   Recommendation (Production): Switch to the official Docker Engine APT package (docker-ce)"
    t_echo \
        "   wechseln, damit 'no-new-privileges:true' aktiv bleiben kann (siehe docs/hardening.md)." \
        "   so that 'no-new-privileges:true' can remain active (see docs/en/hardening.md)."

    if [ ! -f "docker-compose.snap.yml" ]; then
        t_err \
            "❌ Abbruch: Kompatibilitäts-Override 'docker-compose.snap.yml' nicht gefunden." \
            "❌ Abort: Compatibility override 'docker-compose.snap.yml' not found."
        exit 1
    fi

    if [ "$ALLOW_SNAP_DOCKER_OVERRIDE" = "true" ]; then
        t_echo \
            "-> Explizites Opt-in (--allow-snap-docker): Aktiviere docker-compose.snap.yml" \
            "-> Explicit opt-in (--allow-snap-docker): Enabling docker-compose.snap.yml"
        t_echo \
            "   (entfernt nur 'no-new-privileges:true'; cap_drop, read_only, tmpfs & Limits bleiben aktiv)." \
            "   (removes only 'no-new-privileges:true'; cap_drop, read_only, tmpfs & limits remain active)."
        USE_SNAP_OVERRIDE=true
    elif [ -t 0 ]; then
        echo ""
        t_echo \
            "   [1] Abbrechen und zuerst auf offizielles Docker CE (APT) wechseln (Empfohlen)" \
            "   [1] Abort and switch to official Docker CE (APT) first (Recommended)"
        t_echo \
            "   [2] Mit Snap-Kompatibilitäts-Override (docker-compose.snap.yml) fortfahren" \
            "   [2] Continue with Snap compatibility override (docker-compose.snap.yml)"
        t_echo \
            "       (entfernt nur 'no-new-privileges:true'; cap_drop, read_only & Limits bleiben aktiv)" \
            "       (removes only 'no-new-privileges:true'; cap_drop, read_only & limits remain active)"
        read -r -p "$(t_prompt "Auswahl [1/2] (Standard: 1): " "Choice [1/2] (Default: 1): ")" snap_choice
        snap_choice="${snap_choice:-1}"
        if [ "$snap_choice" = "2" ]; then
            t_echo \
                "-> Snap-Kompatibilitäts-Override aktiviert (docker-compose.snap.yml)." \
                "-> Snap compatibility override enabled (docker-compose.snap.yml)."
            USE_SNAP_OVERRIDE=true
        else
            t_echo \
                "🛑 Deployment abgebrochen. Migrationshinweise: docs/hardening.md (Abschnitt 4)." \
                "🛑 Deployment aborted. Migration instructions: docs/en/hardening.md (Section 4)."
            exit 1
        fi
    else
        t_err \
            "❌ Abbruch (Fail-Closed im nicht-interaktiven Modus):" \
            "❌ Abort (fail-closed in non-interactive mode):"
        t_err \
            "   Für Snap-Docker entweder auf offizielles Docker CE (APT) wechseln (empfohlen)" \
            "   For Snap Docker, either switch to official Docker CE (APT) (recommended)"
        t_err \
            "   oder explizit './deploy.sh --allow-snap-docker' ausführen." \
            "   or explicitly run './deploy.sh --allow-snap-docker'."
        exit 1
    fi
fi

# 1. Sicherstellen, dass .env existiert
if [ ! -f "$ENV_FILE" ]; then
    if [ -f "$ENV_EXAMPLE" ]; then
        t_echo \
            "📄 Erstelle .env aus .env.example..." \
            "📄 Creating .env from .env.example..."
        # SA-AUD-L09: .env von Beginn an mit umask 077 (0600) anlegen (kein TOCTOU-Fenster vor chmod)
        (umask 077 && cp "$ENV_EXAMPLE" "$ENV_FILE")
        chmod 600 "$ENV_FILE" 2>/dev/null || true
    else
        t_err \
            "❌ Fehler: Weder .env noch .env.example gefunden!" \
            "❌ Error: Neither .env nor .env.example was found!"
        exit 1
    fi
fi
chmod 600 "$ENV_FILE" 2>/dev/null || true

# Hilfsfunktion: Wert in .env sicher & atomar setzen ohne sed-Sonderzeichen-Interpolation (MED-16, SA-M21)
set_env_var() {
    local key="$1"
    local value="$2"
    local tmp_file
    tmp_file="$(umask 077 && mktemp "${ENV_FILE}.tmp.XXXXXX")"
    (
        umask 077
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
    ) || { rm -f "$tmp_file"; return 1; }
    mv -f "$tmp_file" "$ENV_FILE"
    chmod 600 "$ENV_FILE" 2>/dev/null || true
}

get_env_var() {
    local key="$1"
    local default_val="$2"
    local val
    val=$( (grep -E "^${key}=" "$ENV_FILE" 2>/dev/null || true) | head -n 1 | cut -d '=' -f2- | tr -d '"'\'' \r')
    echo "${val:-$default_val}"
}

# Gewählte Sprache direkt in .env sichern
set_env_var "APP_LOCALE" "$APP_LOCALE"
set_env_var "APP_FALLBACK_LOCALE" "de"
t_echo \
    "-> Sprache konfiguriert: APP_LOCALE=${APP_LOCALE}, APP_FALLBACK_LOCALE=de" \
    "-> Language configured: APP_LOCALE=${APP_LOCALE}, APP_FALLBACK_LOCALE=de"

# 2. Prüfen und Generieren des kryptografischen APP_KEY falls leer
CURRENT_APP_KEY=$(get_env_var "APP_KEY" "")
if [ -z "$CURRENT_APP_KEY" ]; then
    t_echo \
        "🔑 Generiere sicheren APP_KEY für AES-256-GCM Verschlüsselung..." \
        "🔑 Generating secure APP_KEY for AES-256-GCM encryption..."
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
        t_echo \
            "⚠️  Port-Konflikt: Port ${current_port} (${label}) ist auf dem Host bereits belegt!" \
            "⚠️  Port conflict: Port ${current_port} (${label}) is already in use on the host!"
        t_echo \
            "   [1] Vorgeschlagenen freien Port verwenden: ${suggested_port}" \
            "   [1] Use suggested free port: ${suggested_port}"
        t_echo \
            "   [2] Anderen Port manuell eingeben" \
            "   [2] Enter another port manually"
        t_echo \
            "   [3] Deployment abbrechen" \
            "   [3] Abort deployment"

        if [ -t 0 ]; then
            read -r -p "$(t_prompt "Auswahl [1/2/3] (Standard: 1): " "Choice [1/2/3] (Default: 1): ")" choice
            choice="${choice:-1}"
        else
            t_echo \
                "-> Nicht-interaktiver Modus: Übernehme vorgeschlagenen Port ${suggested_port}" \
                "-> Non-interactive mode: Applying suggested port ${suggested_port}"
            choice="1"
        fi

        case "$choice" in
            1)
                t_echo \
                    "-> Setze ${var_name}=${suggested_port} in ${ENV_FILE}" \
                    "-> Setting ${var_name}=${suggested_port} in ${ENV_FILE}"
                set_env_var "$var_name" "$suggested_port"
                ;;
            2)
                read -r -p "$(t_prompt "Bitte gewünschten Port eingeben (1-65535): " "Please enter desired port (1-65535): ")" custom_port
                while ! is_valid_port "$custom_port" || is_port_in_use "$custom_port"; do
                    if ! is_valid_port "$custom_port"; then
                        t_echo \
                            "❌ Ungültige Portnummer! Bitte eine Zahl zwischen 1 und 65535 eingeben." \
                            "❌ Invalid port number! Please enter a number between 1 and 65535."
                    else
                        t_echo \
                            "❌ Port ${custom_port} ist ebenfalls belegt!" \
                            "❌ Port ${custom_port} is also in use!"
                    fi
                    read -r -p "$(t_prompt "Bitte einen anderen Port eingeben (1-65535): " "Please enter another port (1-65535): ")" custom_port
                done
                t_echo \
                    "-> Setze ${var_name}=${custom_port} in ${ENV_FILE}" \
                    "-> Setting ${var_name}=${custom_port} in ${ENV_FILE}"
                set_env_var "$var_name" "$custom_port"
                ;;
            3|*)
                t_echo \
                    "🛑 Deployment durch Benutzer abgebrochen." \
                    "🛑 Deployment aborted by user."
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
        read -r -s -p "$(t_prompt "Neues DB-Passwort eingeben: " "Enter new DB password: ")" new_pw
        echo ""
        read -r -s -p "$(t_prompt "Passwort bestätigen: " "Confirm password: ")" new_pw_confirm
        echo ""

        if [ -z "$new_pw" ]; then
            t_echo \
                "⚠️  Passwort darf nicht leer sein. Bitte erneut versuchen." \
                "⚠️  Password cannot be empty. Please try again."
        elif [ "$new_pw" = "secret_password" ]; then
            t_echo \
                "⚠️  Das Standard-Passwort 'secret_password' darf im Produktivbetrieb nicht verwendet werden!" \
                "⚠️  The default password 'secret_password' must not be used in production!"
        elif [ "$new_pw" != "$new_pw_confirm" ]; then
            t_echo \
                "❌ Passwörter stimmen nicht überein. Bitte erneut versuchen." \
                "❌ Passwords do not match. Please try again."
        else
            PASSWORD_CHANGED=true
            NEW_DB_PASSWORD="$new_pw"
            # Unabhängiges kryptografisches Root-Passwort erzeugen statt deterministischer Ableitung (LOW-10)
            NEW_ROOT_PASSWORD=$(generate_random_secret)
            set_env_var "DB_PASSWORD" "$new_pw"
            set_env_var "DB_ROOT_PASSWORD" "$NEW_ROOT_PASSWORD"
            t_echo \
                "✅ Datenbank-Passwort und unabhängiges Root-Passwort in ${ENV_FILE} aktualisiert." \
                "✅ Database password and independent root password updated in ${ENV_FILE}."
            break
        fi
    done
}

# ---------------------------------------------------------
# SCHRITT 1: Einsatzmodus wählen (Produktion vs. Entwicklung)
# ---------------------------------------------------------
echo ""
t_echo \
    "🎯 [1/4] Einsatzmodus wählen:" \
    "🎯 [1/4] Select deployment mode:"
t_echo \
    "   [1] Produktivbetrieb (Standard – gehärtet, ohne Dev-Tools)" \
    "   [1] Production mode (Default - hardened, no dev tools)"
t_echo \
    "   [2] Entwicklungsumgebung (inkl. Mailpit & Debugging)" \
    "   [2] Development mode (includes Mailpit & debugging)"

if [ -t 0 ]; then
    read -r -p "$(t_prompt "Auswahl [1/2] (Standard: 1): " "Choice [1/2] (Default: 1): ")" deploy_mode
    deploy_mode="${deploy_mode:-1}"
else
    t_echo \
        "-> Nicht-interaktiver Modus: Standard [1] Produktivbetrieb gewählt." \
        "-> Non-interactive mode: Default [1] Production mode selected."
    deploy_mode="1"
fi

if [ "$deploy_mode" = "2" ]; then
    t_echo \
        "-> Entwicklungsmodus aktiviert." \
        "-> Development mode enabled."
    set_env_var "APP_ENV" "local"
    set_env_var "APP_DEBUG" "true"
    set_env_var "DISPLAY_ERRORS" "On"
    IS_DEV=true
else
    t_echo \
        "-> Produktivbetrieb aktiviert (gehärtet, Dev-Tools deaktiviert)." \
        "-> Production mode enabled (hardened, dev tools disabled)."
    set_env_var "APP_ENV" "production"
    set_env_var "APP_DEBUG" "false"
    set_env_var "DISPLAY_ERRORS" "Off"
    IS_DEV=false
fi

# ---------------------------------------------------------
# SCHRITT 1b: Seeding-Umfang wählen (Core vs. Testdaten)
# ---------------------------------------------------------
echo ""
t_echo \
    "🌱 [1b] Seeding-Umfang für Erstinstallation wählen:" \
    "🌱 [1b] Select seeding scope for initial setup:"
t_echo \
    "   [1] Nur Basis: 6 ITIL-Standardrollen, Standardberechtigungen & Admin-Konto (Empfohlen für Produktion)" \
    "   [1] Core only: 6 standard ITIL roles, default permissions & admin accounts (Recommended for production)"
t_echo \
    "   [2] Zusätzliche Testdaten einspielen (Demo-Tickets, Test-Accounts aller Rollen, CMDB, KEDB & IRM)" \
    "   [2] Include demo/test data (sample tickets, test accounts for all roles, CMDB, KEDB & IRM)"

if [ -t 0 ]; then
    default_seed="1"
    if [ "$IS_DEV" = "true" ]; then
        default_seed="2"
    fi
    read -r -p "$(t_prompt "Auswahl [1/2] (Standard: ${default_seed}): " "Choice [1/2] (Default: ${default_seed}): ")" seed_choice
    seed_choice="${seed_choice:-$default_seed}"
else
    if [ -n "$ENV_SEED_TEST_DATA" ]; then
        case "$(printf '%s' "$ENV_SEED_TEST_DATA" | tr '[:upper:]' '[:lower:]' | tr -d '[:space:]')" in
            1|true|yes|on)
                t_echo \
                    "-> Nicht-interaktiver Modus: Testdaten-Seeding aus Umgebungsvariable übernommen (SEED_TEST_DATA=true)." \
                    "-> Non-interactive mode: Demo/test data seeding loaded from environment variable (SEED_TEST_DATA=true)."
                seed_choice="2"
                ;;
            *)
                t_echo \
                    "-> Nicht-interaktiver Modus: Basis-Seeding aus Umgebungsvariable übernommen (SEED_TEST_DATA=false)." \
                    "-> Non-interactive mode: Core-only seeding loaded from environment variable (SEED_TEST_DATA=false)."
                seed_choice="1"
                ;;
        esac
    elif [ "$IS_DEV" = "true" ]; then
        t_echo \
            "-> Nicht-interaktiver Modus (Entwicklung): Testdaten-Seeding aktiviert." \
            "-> Non-interactive mode (development): Demo/test data seeding enabled."
        seed_choice="2"
    else
        t_echo \
            "-> Nicht-interaktiver Modus (Produktion): Nur Basis-Seeding (Standardrollen & Admin-Konto)." \
            "-> Non-interactive mode (production): Core-only seeding (standard roles & admin accounts)."
        seed_choice="1"
    fi
fi

if [ "$seed_choice" = "2" ]; then
    t_echo \
        "-> Zusätzliche Testdaten werden bereitgestellt (SEED_TEST_DATA=true)." \
        "-> Demo/test data will be seeded (SEED_TEST_DATA=true)."
    set_env_var "SEED_TEST_DATA" "true"
else
    t_echo \
        "-> Nur Basis-Seeding (Standardrollen, Berechtigungen & Admin-Konto) aktiviert (SEED_TEST_DATA=false)." \
        "-> Core-only seeding (standard roles, permissions & admin accounts) enabled (SEED_TEST_DATA=false)."
    set_env_var "SEED_TEST_DATA" "false"
fi

# ---------------------------------------------------------
# SCHRITT 2: Ports prüfen
# ---------------------------------------------------------
echo ""
t_echo \
    "🔍 [2/4] Prüfe Host-Ports..." \
    "🔍 [2/4] Checking host ports..."
check_and_configure_port "APP_PORT" "$(t_prompt "Web-App" "Web App")" 8080

if [ "$IS_DEV" = "true" ]; then
    check_and_configure_port "DB_EXTERNAL_PORT" "$(t_prompt "MySQL extern" "MySQL external")" 3306
    check_and_configure_port "MAILPIT_UI_PORT" "Mailpit Web-UI" 8025
    check_and_configure_port "MAILPIT_SMTP_PORT" "Mailpit SMTP" 1025
else
    # Im Produktivbetrieb: MySQL an 127.0.0.1 binden (bei docker-compose.prod.yml gar nicht am Host veröffentlicht)
    set_env_var "DB_BIND_IP" "127.0.0.1"
    if [ ! -f "docker-compose.prod.yml" ]; then
        check_and_configure_port "DB_EXTERNAL_PORT" "$(t_prompt "MySQL lokal (127.0.0.1)" "MySQL local (127.0.0.1)")" 3306
    fi
fi
t_echo \
    "✅ Alle benötigten Ports sind frei und konfiguriert." \
    "✅ All required ports are available and configured."

# ---------------------------------------------------------
# SCHRITT 3: Datenbank-Konfiguration (Lokal vs. Extern)
# ---------------------------------------------------------
echo ""
echo "===================================================================="
t_echo \
    "               Datenbank-Konfiguration für ServiceAnker" \
    "               Database Configuration for ServiceAnker"
echo "===================================================================="
t_echo \
    " [1] Integrierte Docker-Datenbank (MySQL 8.4) verwenden [Standard]" \
    " [1] Use integrated Docker database (MySQL 8.4) [Default]"
t_echo \
    " [2] Externe Unternehmens-Datenbank anbinden (MS-SQL, PostgreSQL, MySQL)" \
    " [2] Connect external enterprise database (MS SQL, PostgreSQL, MySQL)"
echo "--------------------------------------------------------------------"

if [ -t 0 ]; then
    read -r -p "$(t_prompt "Deine Auswahl [1/2] (Standard: 1): " "Your choice [1/2] (Default: 1): ")" db_choice
    db_choice="${db_choice:-1}"
else
    t_echo \
        "-> Nicht-interaktiver Modus: Integrierte Docker-Datenbank [1] gewählt." \
        "-> Non-interactive mode: Integrated Docker database [1] selected."
    db_choice="1"
fi

if [ "$db_choice" = "2" ]; then
    echo ""
    t_echo \
        "Wähle das Datenbanksystem:" \
        "Select database system:"
    echo " [1] Microsoft SQL Server (T-SQL / sqlsrv)"
    echo " [2] PostgreSQL"
    t_echo \
        " [3] Externes MySQL / MariaDB" \
        " [3] External MySQL / MariaDB"

    if [ -t 0 ]; then
        read -r -p "$(t_prompt "Auswahl [1/2/3] (Standard: 1): " "Choice [1/2/3] (Default: 1): ")" rdbms_choice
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
        read -r -p "$(t_prompt "Host / IP-Adresse: " "Host / IP address: ")" ext_host
        read -r -p "Port [${DEF_PORT}]: " ext_port
        ext_port="${ext_port:-$DEF_PORT}"
        read -r -p "$(t_prompt "Datenbankname [serviceanker]: " "Database name [serviceanker]: ")" ext_db
        ext_db="${ext_db:-serviceanker}"
        read -r -p "$(t_prompt "Benutzername: " "Username: ")" ext_user
        read -r -s -p "$(t_prompt "Passwort: " "Password: ")" ext_pass
        echo ""

        set_env_var "DB_HOST" "$ext_host"
        set_env_var "DB_PORT" "$ext_port"
        set_env_var "DB_DATABASE" "$ext_db"
        set_env_var "DB_USERNAME" "$ext_user"
        set_env_var "DB_PASSWORD" "$ext_pass"

        if [ "$TARGET_DRIVER" = "sqlsrv" ]; then
            echo ""
            t_echo \
                "ℹ️  Hinweis (MS SQL Server): Der Microsoft ODBC Driver 18 (msodbcsql18) ist proprietär" \
                "ℹ️  Notice (MS SQL Server): Microsoft ODBC Driver 18 (msodbcsql18) is proprietary"
            t_echo \
                "   und im Standard-Docker-Image aus Lizenzgründen deaktiviert." \
                "   and disabled in the standard Docker image for licensing reasons."
            t_echo \
                "   Lizenzbedingungen: https://learn.microsoft.com/sql/connect/odbc/linux-mac/installing-the-microsoft-odbc-driver-for-sql-server" \
                "   License terms: https://learn.microsoft.com/sql/connect/odbc/linux-mac/installing-the-microsoft-odbc-driver-for-sql-server"
            read -r -p "$(t_prompt "Microsoft ODBC EULA akzeptieren und Treiber im Docker-Build installieren? [j/N]: " "Accept Microsoft ODBC EULA and install driver in Docker build? [y/N]: ")" accept_mssql_eula
            if [[ "$accept_mssql_eula" =~ ^[jJyY] ]]; then
                set_env_var "INSTALL_MSSQL" "true"
                set_env_var "ACCEPT_MSSQL_EULA" "Y"
            else
                set_env_var "INSTALL_MSSQL" "false"
                set_env_var "ACCEPT_MSSQL_EULA" "N"
                t_err \
                    "❌ Abbruch: Ohne Zustimmung zur Microsoft ODBC EULA kann der sqlsrv-Treiber im Docker-Container nicht installiert werden." \
                    "❌ Abort: Without accepting the Microsoft ODBC EULA, the sqlsrv driver cannot be installed in the Docker container."
                exit 1
            fi

            read -r -p "$(t_prompt "Server-Zertifikat ungeprüft vertrauen (nur für Self-Signed / interne CA)? [j/N]: " "Trust server certificate without CA verification (Self-Signed / internal CA only)? [y/N]: ")" trust_cert
            trust_cert="${trust_cert:-N}"
            if [[ "$trust_cert" =~ ^[jJyY] ]]; then
                set_env_var "DB_TRUST_SERVER_CERTIFICATE" "true"
            else
                set_env_var "DB_TRUST_SERVER_CERTIFICATE" "false"
            fi
            set_env_var "DB_ENCRYPT" "true"
        elif [ "$TARGET_DRIVER" = "pgsql" ]; then
            set_env_var "INSTALL_MSSQL" "false"
            set_env_var "ACCEPT_MSSQL_EULA" "N"
            set_env_var "DB_SSL_MODE" "require"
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
    t_echo \
        "✅ Externe Unternehmens-Datenbank (${TARGET_DRIVER}) konfiguriert." \
        "✅ External enterprise database (${TARGET_DRIVER}) configured."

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
            t_echo \
                "⚠️  Sicherheitshinweis: Im Produktivbetrieb MUSS ein individuelles Kennwort gesetzt werden!" \
                "⚠️  Security notice: Production mode REQUIRES a custom database password!"
            if [ -t 0 ]; then
                prompt_new_password
            else
                t_err \
                    "❌ Abbruch: Im nicht-interaktiven Produktivmodus muss DB_PASSWORD in ${ENV_FILE} vorkonfiguriert sein." \
                    "❌ Abort: In non-interactive production mode, DB_PASSWORD must be preconfigured in ${ENV_FILE}."
                exit 1
            fi
        else
            if [ -t 0 ]; then
                t_echo \
                    "Aktuelles DB-Passwort ist bereits gesetzt." \
                    "Current DB password is already configured."
                t_echo \
                    "   [1] Bestehendes Passwort beibehalten (Standard)" \
                    "   [1] Keep existing password (Default)"
                t_echo \
                    "   [2] Neues Passwort vergeben" \
                    "   [2] Set a new password"
                read -r -p "$(t_prompt "Auswahl [1/2] (Standard: 1): " "Choice [1/2] (Default: 1): ")" pw_choice
                pw_choice="${pw_choice:-1}"
                if [ "$pw_choice" = "2" ]; then
                    prompt_new_password
                else
                    t_echo \
                        "-> Bestehendes Passwort wird beibehalten." \
                        "-> Keeping existing password."
                fi
            else
                t_echo \
                    "-> Nicht-interaktiver Modus: Bestehendes Passwort wird beibehalten." \
                    "-> Non-interactive mode: Keeping existing password."
            fi
        fi
    else
        # Entwicklungsmodus
        if [ -t 0 ]; then
            t_echo \
                "Möchtest du das Datenbank-Passwort ändern? (Aktuell: '$current_pw')" \
                "Do you want to change the database password? (Current: '$current_pw')"
            t_echo \
                "   [1] Mit Vorgabe fortfahren (Standard)" \
                "   [1] Continue with current password (Default)"
            t_echo \
                "   [2] Neues Passwort vergeben" \
                "   [2] Set a new password"
            read -r -p "$(t_prompt "Auswahl [1/2] (Standard: 1): " "Choice [1/2] (Default: 1): ")" pw_choice
            pw_choice="${pw_choice:-1}"

            if [ "$pw_choice" = "2" ]; then
                prompt_new_password
            else
                t_echo \
                    "-> Vorgabe-Passwort wird beibehalten." \
                    "-> Keeping current password."
            fi
        else
            t_echo \
                "-> Nicht-interaktiver Modus: Vorgabe-Passwort wird beibehalten." \
                "-> Non-interactive mode: Keeping current password."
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
    t_echo \
        "⏳ Warte auf Datenbank-Bereitschaft (serviceanker_db)..." \
        "⏳ Waiting for database readiness (serviceanker_db)..."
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
        if [ -n "$candidate" ] && MYSQL_PWD="$candidate" docker compose "${COMPOSE_ARGS[@]}" exec -T -e MYSQL_PWD db mysql -u root -e "SELECT 1;" >/dev/null 2>&1; then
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
            | MYSQL_PWD="$root_pw" docker compose "${COMPOSE_ARGS[@]}" exec -T -e MYSQL_PWD db mysql -u root >/dev/null
    else
        docker compose "${COMPOSE_ARGS[@]}" run --rm -T --no-deps --entrypoint php app \
            cli/generate_db_grants.php --driver=mysql --env=docker-local "$@" \
            | MYSQL_PWD="$root_pw" docker compose "${COMPOSE_ARGS[@]}" exec -T -e MYSQL_PWD db mysql -u root >/dev/null
    fi
}

wait_for_app_ready() {
    t_echo \
        "⏳ Warte auf Start, Migrationen und Erreichbarkeit der Web-App (serviceanker_app)..." \
        "⏳ Waiting for startup, migrations and availability of the web app (serviceanker_app)..."
    local i state restarts http_code
    for i in $(seq 1 45); do
        state=$(docker inspect -f '{{.State.Status}}' serviceanker_app 2>/dev/null || echo "unknown")
        restarts=$(docker inspect -f '{{.RestartCount}}' serviceanker_app 2>/dev/null || echo "0")

        if [ "$state" = "restarting" ] || [ "$state" = "exited" ] || [ "$state" = "dead" ] || [ "${restarts:-0}" -gt 0 ]; then
            echo "" >&2
            t_err \
                "❌ Fehler: Container 'serviceanker_app' wurde unerwartet beendet (Status: ${state}, Restarts: ${restarts})." \
                "❌ Error: Container 'serviceanker_app' exited unexpectedly (Status: ${state}, Restarts: ${restarts})."
            t_err \
                "📋 Letzte Protokollausgaben (serviceanker_app):" \
                "📋 Recent log output (serviceanker_app):"
            docker compose "${COMPOSE_ARGS[@]}" logs --tail=40 app >&2 || true
            return 1
        fi

        if [ "$state" = "running" ]; then
            http_code=$(docker compose "${COMPOSE_ARGS[@]}" exec -T app curl -sS -o /dev/null -w '%{http_code}' http://127.0.0.1:8080/login 2>/dev/null || true)
            if [[ "$http_code" =~ ^[23][0-9][0-9]$ ]]; then
                return 0
            fi
            if [[ "$http_code" =~ ^5[0-9][0-9]$ ]]; then
                echo "" >&2
                t_err \
                    "❌ Fehler: Web-App antwortet mit HTTP ${http_code} auf /login." \
                    "❌ Error: Web app responded with HTTP ${http_code} on /login."
                t_err \
                    "📋 Letzte Protokollausgaben (serviceanker_app):" \
                    "📋 Recent log output (serviceanker_app):"
                docker compose "${COMPOSE_ARGS[@]}" logs --tail=40 app >&2 || true
                return 1
            fi
        fi

        sleep 2
    done

    echo "" >&2
    t_err \
        "❌ Fehler: Web-App war innerhalb von 90 Sekunden nicht erreichbar." \
        "❌ Error: Web app did not become reachable within 90 seconds."
    t_err \
        "📋 Letzte Protokollausgaben (serviceanker_app):" \
        "📋 Recent log output (serviceanker_app):"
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
        t_echo \
            "🚀 [4/4] Starte Produktions-Stack mit Snap-Kompatibilitäts-Override (docker-compose.yml + docker-compose.prod.yml + docker-compose.snap.yml)..." \
            "🚀 [4/4] Starting production stack with Snap compatibility override (docker-compose.yml + docker-compose.prod.yml + docker-compose.snap.yml)..."
    else
        t_echo \
            "🚀 [4/4] Starte gehärteten Produktions-Stack (docker-compose.yml + docker-compose.prod.yml)..." \
            "🚀 [4/4] Starting hardened production stack (docker-compose.yml + docker-compose.prod.yml)..."
    fi
else
    if [ "$USE_SNAP_OVERRIDE" = "true" ]; then
        t_echo \
            "🚀 [4/4] Starte Container mit Docker Compose + Snap-Kompatibilitäts-Override (docker-compose.yml + docker-compose.snap.yml)..." \
            "🚀 [4/4] Starting containers with Docker Compose + Snap compatibility override (docker-compose.yml + docker-compose.snap.yml)..."
    else
        t_echo \
            "🚀 [4/4] Starte Container mit Docker Compose..." \
            "🚀 [4/4] Starting containers with Docker Compose..."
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
            t_err \
                "❌ Fehler: DB_MIGRATION_USERNAME='${DB_MIG_USER}' ist in ${ENV_FILE} gesetzt, aber DB_MIGRATION_PASSWORD fehlt oder ist ein Platzhalter." \
                "❌ Error: DB_MIGRATION_USERNAME='${DB_MIG_USER}' is set in ${ENV_FILE}, but DB_MIGRATION_PASSWORD is missing or a placeholder."
            exit 1
        fi
        HAS_LP_MIGRATOR=true
    fi
    if [ -n "$DB_AUD_USER" ]; then
        if is_placeholder_secret "$DB_AUD_PASS"; then
            t_err \
                "❌ Fehler: DB_AUDIT_READONLY_USERNAME='${DB_AUD_USER}' ist in ${ENV_FILE} gesetzt, aber DB_AUDIT_READONLY_PASSWORD fehlt oder ist ein Platzhalter." \
                "❌ Error: DB_AUDIT_READONLY_USERNAME='${DB_AUD_USER}' is set in ${ENV_FILE}, but DB_AUDIT_READONLY_PASSWORD is missing or a placeholder."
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
        t_err \
            "❌ Fehler: Datenbank-Container 'serviceanker_db' ist nicht bereit." \
            "❌ Error: Database container 'serviceanker_db' is not ready."
        docker compose "${COMPOSE_ARGS[@]}" logs --tail=30 db >&2 || true
        exit 1
    fi

    ACTIVE_ROOT_PW=$(find_working_root_password "$DB_ROOT_PASS" "$OLD_ROOT_PASSWORD" "$NEW_ROOT_PASSWORD" "root_secret" "${OLD_DB_PASSWORD}_root" || true)

    # 4.2 Zugangsdaten gegen das MySQL-Volumen prüfen & bei Bedarf synchronisieren
    NEED_DB_SYNC=false
    if [ "$PASSWORD_CHANGED" = "true" ]; then
        NEED_DB_SYNC=true
    elif ! MYSQL_PWD="$DB_PASS" docker compose "${COMPOSE_ARGS[@]}" exec -T -e MYSQL_PWD db mysql -u "$DB_USER" -e "SELECT 1;" >/dev/null 2>&1; then
        NEED_DB_SYNC=true
    fi

    if [ "$NEED_DB_SYNC" = "true" ]; then
        if [ -n "$ACTIVE_ROOT_PW" ]; then
            t_echo \
                "🔄 Synchronisiere Datenbank-Zugangsdaten im MySQL-Volumen..." \
                "🔄 Synchronizing database credentials in MySQL volume..."
            SAFE_SQL_DB=${DB_NAME//\`/\`\`}
            SAFE_SQL_USER=$(sql_escape_literal "$DB_USER")
            SAFE_SQL_PW=$(sql_escape_literal "$DB_PASS")
            SAFE_SQL_ROOT_PW=$(sql_escape_literal "$DB_ROOT_PASS")
            SYNC_SQL="CREATE DATABASE IF NOT EXISTS \`${SAFE_SQL_DB}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE USER IF NOT EXISTS '${SAFE_SQL_USER}'@'%' IDENTIFIED BY '${SAFE_SQL_PW}'; ALTER USER '${SAFE_SQL_USER}'@'%' IDENTIFIED BY '${SAFE_SQL_PW}';"
            if [ "$HAS_LP_MIGRATOR" != "true" ]; then
                SYNC_SQL="${SYNC_SQL} GRANT ALL PRIVILEGES ON \`${SAFE_SQL_DB}\`.* TO '${SAFE_SQL_USER}'@'%';"
            fi
            SYNC_SQL="${SYNC_SQL} ALTER USER 'root'@'%' IDENTIFIED BY '${SAFE_SQL_ROOT_PW}'; ALTER USER 'root'@'localhost' IDENTIFIED BY '${SAFE_SQL_ROOT_PW}'; FLUSH PRIVILEGES;"
            if printf '%s\n' "$SYNC_SQL" | MYSQL_PWD="$ACTIVE_ROOT_PW" docker compose "${COMPOSE_ARGS[@]}" exec -T -e MYSQL_PWD db mysql -u root >/dev/null 2>&1; then
                ACTIVE_ROOT_PW="$DB_ROOT_PASS"
                t_echo \
                    "✅ Datenbank-Passwörter im MySQL-Volumen erfolgreich synchronisiert." \
                    "✅ Database passwords successfully synchronized in MySQL volume."
            else
                t_err \
                    "❌ Fehler: Automatischer Passwort-Abgleich gegen das MySQL-Volumen fehlgeschlagen." \
                    "❌ Error: Automatic password synchronization against the MySQL volume failed."
                exit 1
            fi
        else
            echo "" >&2
            t_err \
                "❌ Fehler: Anmeldung an der integrierten MySQL-Datenbank fehlgeschlagen!" \
                "❌ Error: Failed to authenticate against the integrated MySQL database!"
            t_err \
                "   Ein bestehendes Docker-Volume (db_data) enthält andere Zugangsdaten als in ${ENV_FILE}." \
                "   An existing Docker volume (db_data) contains different credentials than ${ENV_FILE}."
            t_err \
                "   Lösungswege:" \
                "   Resolution options:"
            t_err \
                "   • Für eine komplette Neuinstallation (löscht alte DB-Daten):" \
                "   • For a clean reinstall (deletes existing DB data):"
            echo "     ${COMPOSE_CMD_HINT} down -v && ./deploy.sh" >&2
            t_err \
                "   • Zum Erhalt bestehender Daten: DB_PASSWORD / DB_ROOT_PASSWORD in ${ENV_FILE} an das Volume anpassen." \
                "   • To preserve existing data: adjust DB_PASSWORD / DB_ROOT_PASSWORD in ${ENV_FILE} to match the volume."
            exit 1
        fi
    fi

    # 4.3 Least-Privilege-Benutzer aus .env vor dem App-Start anlegen (Pass 1: Migration-User, Runtime-User, optional Revisor)
    if [ "$HAS_LP_MIGRATOR" = "true" ]; then
        LP_DESC="Migration: ${DB_MIG_USER}, Runtime: ${DB_USER}"
        if [ "$HAS_LP_AUDITOR" = "true" ]; then
            LP_DESC="${LP_DESC}, $(t_prompt "Revisor" "Auditor"): ${DB_AUD_USER}"
        fi
        if [ -n "$ACTIVE_ROOT_PW" ]; then
            t_echo \
                "🔐 Provisioniere Least-Privilege-Datenbankbenutzer aus ${ENV_FILE} (${LP_DESC})..." \
                "🔐 Provisioning least-privilege database users from ${ENV_FILE} (${LP_DESC})..."
            if ! apply_mysql_least_privilege_grants "run" "$ACTIVE_ROOT_PW" "${GRANT_EXTRA_ARGS[@]}"; then
                t_err \
                    "❌ Fehler: Anlegen der Least-Privilege-Benutzer über cli/generate_db_grants.php fehlgeschlagen." \
                    "❌ Error: Creating least-privilege users via cli/generate_db_grants.php failed."
                exit 1
            fi
            if ! MYSQL_PWD="$DB_MIG_PASS" docker compose "${COMPOSE_ARGS[@]}" exec -T -e MYSQL_PWD db mysql -u "$DB_MIG_USER" -e "SELECT 1;" >/dev/null 2>&1; then
                t_err \
                    "❌ Fehler: Anmeldung des Migrations-Users '${DB_MIG_USER}' nach Provisionierung fehlgeschlagen." \
                    "❌ Error: Login of migration user '${DB_MIG_USER}' failed after provisioning."
                exit 1
            fi
            LP_APPLIED=true
            t_echo \
                "✅ Least-Privilege-Datenbankbenutzer erfolgreich angelegt." \
                "✅ Least-privilege database users created successfully."
        elif MYSQL_PWD="$DB_MIG_PASS" docker compose "${COMPOSE_ARGS[@]}" exec -T -e MYSQL_PWD db mysql -u "$DB_MIG_USER" -e "SELECT 1;" >/dev/null 2>&1; then
            t_echo \
                "ℹ️  Migrations-User '${DB_MIG_USER}' ist bereits aktiv (ohne Root-Abgleich)." \
                "ℹ️  Migration user '${DB_MIG_USER}' is already active (without root reconciliation)."
        else
            t_err \
                "❌ Fehler: DB_MIGRATION_USERNAME='${DB_MIG_USER}' ist gesetzt, konnte aber ohne gültiges DB_ROOT_PASSWORD nicht angelegt werden." \
                "❌ Error: DB_MIGRATION_USERNAME='${DB_MIG_USER}' is set, but could not be created without a valid DB_ROOT_PASSWORD."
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
    t_echo \
        "🔐 Finalisiere Tabellen-Grants & Audit-Trail-Härtung (audit_logs strikt Append-Only)..." \
        "🔐 Finalizing table grants & audit-trail hardening (audit_logs strictly append-only)..."
    if ! apply_mysql_least_privilege_grants "exec" "$ACTIVE_ROOT_PW" "${GRANT_EXTRA_ARGS[@]}"; then
        t_err \
            "❌ Fehler: Finalisierung der Least-Privilege-Tabellen-Grants fehlgeschlagen." \
            "❌ Error: Finalizing least-privilege table grants failed."
        exit 1
    fi
    if [ "$HAS_LP_AUDITOR" = "true" ]; then
        if ! MYSQL_PWD="$DB_AUD_PASS" docker compose "${COMPOSE_ARGS[@]}" exec -T -e MYSQL_PWD db mysql -u "$DB_AUD_USER" "$DB_NAME" -e "SELECT COUNT(*) FROM audit_logs;" >/dev/null 2>&1; then
            t_err \
                "⚠️  Hinweis: Revisor-Lesezugriff für '${DB_AUD_USER}' auf audit_logs konnte nicht bestätigt werden." \
                "⚠️  Notice: Read-only auditor access for '${DB_AUD_USER}' on audit_logs could not be verified."
        fi
    fi
    t_echo \
        "✅ Least-Privilege-Rechte aktiv (Runtime ohne DDL, audit_logs Append-Only)." \
        "✅ Least-privilege permissions active (runtime without DDL, audit_logs append-only)."
elif [ "${db_choice:-1}" = "1" ] && [ "$HAS_LP_AUDITOR" = "true" ] && [ -n "$ACTIVE_ROOT_PW" ]; then
    t_echo \
        "🔐 Provisioniere Read-Only Revisor-User '${DB_AUD_USER}' auf audit_logs..." \
        "🔐 Provisioning read-only auditor user '${DB_AUD_USER}' on audit_logs..."
    SAFE_SQL_DB=${DB_NAME//\`/\`\`}
    SAFE_SQL_AUD_USER=$(sql_escape_literal "$DB_AUD_USER")
    SAFE_SQL_AUD_PW=$(sql_escape_literal "$DB_AUD_PASS")
    AUD_SQL="CREATE USER IF NOT EXISTS '${SAFE_SQL_AUD_USER}'@'%' IDENTIFIED BY '${SAFE_SQL_AUD_PW}'; ALTER USER '${SAFE_SQL_AUD_USER}'@'%' IDENTIFIED BY '${SAFE_SQL_AUD_PW}'; REVOKE ALL PRIVILEGES, GRANT OPTION FROM '${SAFE_SQL_AUD_USER}'@'%'; GRANT SELECT ON \`${SAFE_SQL_DB}\`.\`audit_logs\` TO '${SAFE_SQL_AUD_USER}'@'%'; FLUSH PRIVILEGES;"
    if printf '%s\n' "$AUD_SQL" | MYSQL_PWD="$ACTIVE_ROOT_PW" docker compose "${COMPOSE_ARGS[@]}" exec -T -e MYSQL_PWD db mysql -u root >/dev/null 2>&1; then
        t_echo \
            "✅ Revisor-User '${DB_AUD_USER}' erfolgreich eingerichtet." \
            "✅ Auditor user '${DB_AUD_USER}' provisioned successfully."
    else
        t_err \
            "⚠️  Hinweis: Revisor-User '${DB_AUD_USER}' konnte nicht automatisch eingerichtet werden." \
            "⚠️  Notice: Auditor user '${DB_AUD_USER}' could not be provisioned automatically."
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
    t_echo \
        "🌱 Synchronisiere Stammdaten & Initialsprache (--locale=${APP_LOCALE})..." \
        "🌱 Synchronizing baseline data & initial language (--locale=${APP_LOCALE})..."
    if ! SEED_OUTPUT=$(docker compose "${COMPOSE_ARGS[@]}" exec -T app php cli/seed.php "$SEED_FLAG" --locale="$APP_LOCALE" 2>&1); then
        t_err \
            "⚠️  Hinweis: Stammdaten-Seeding meldete einen Fehler. Prüfe Details via '${COMPOSE_CMD_HINT} exec app php cli/seed.php ${SEED_FLAG} --locale=${APP_LOCALE}'." \
            "⚠️  Notice: Baseline seeding reported an error. Check details via '${COMPOSE_CMD_HINT} exec app php cli/seed.php ${SEED_FLAG} --locale=${APP_LOCALE}'."
    fi
fi

APP_P=$(get_env_var "APP_PORT" "8080")
MAIL_P=$(get_env_var "MAILPIT_UI_PORT" "8025")
DB_P=$(get_env_var "DB_EXTERNAL_PORT" "3306")

echo ""
echo "=================================================="
t_echo \
    "🎉 ServiceAnker erfolgreich gestartet!" \
    "🎉 ServiceAnker started successfully!"
echo "=================================================="
t_echo \
    "🌐 Web-App:        http://localhost:${APP_P}" \
    "🌐 Web App:        http://localhost:${APP_P}"
t_echo \
    "🌍 Sprache:        ${APP_LOCALE}" \
    "🌍 Language:       ${APP_LOCALE}"

if [ "$IS_DEV" = "true" ]; then
    echo "✉️  Mailpit:        http://localhost:${MAIL_P}"
    t_echo \
        "🗄️  MySQL (extern): localhost:${DB_P} (DB: ${DB_NAME}, User: ${DB_USER})" \
        "🗄️  MySQL (ext.):   localhost:${DB_P} (DB: ${DB_NAME}, User: ${DB_USER})"
    t_echo \
        "🛠️  Modus:          Entwicklung (Debug aktiv, Dev-Tools online)" \
        "🛠️  Mode:           Development (debug active, dev tools online)"
else
    t_echo \
        "🔒 Modus:          Produktivbetrieb (gehärtet: read-only, 127.0.0.1:${APP_P}, display_errors=Off)" \
        "🔒 Mode:           Production (hardened: read-only, 127.0.0.1:${APP_P}, display_errors=Off)"
    t_echo \
        "🛡️  Dev-Tools:      Deaktiviert (Mailpit offline)" \
        "🛡️  Dev Tools:      Disabled (Mailpit offline)"
    t_echo \
        "🗄️  MySQL:          Nur intern im Docker-Netzwerk (nicht am Host veröffentlicht)" \
        "🗄️  MySQL:          Internal to Docker network only (not exposed on host)"
fi

if [ "$USE_SNAP_OVERRIDE" = "true" ]; then
    t_echo \
        "⚠️  Snap-Override:  Aktiv (docker-compose.snap.yml – ohne no-new-privileges; für Produktion Docker CE via APT empfohlen)" \
        "⚠️  Snap Override:  Active (docker-compose.snap.yml - without no-new-privileges; Docker CE via APT recommended for production)"
    t_echo \
        "📌 Compose-Befehl: ${COMPOSE_CMD_HINT}" \
        "📌 Compose Cmd:    ${COMPOSE_CMD_HINT}"
fi

if [ "$LP_APPLIED" = "true" ]; then
    if [ "$HAS_LP_AUDITOR" = "true" ]; then
        t_echo \
            "🔐 DB-Härtung:     Stufe C (Least-Privilege + Revisor: ${DB_USER} / ${DB_MIG_USER} / ${DB_AUD_USER})" \
            "🔐 DB Hardening:   Level C (Least-Privilege + Auditor: ${DB_USER} / ${DB_MIG_USER} / ${DB_AUD_USER})"
    else
        t_echo \
            "🔐 DB-Härtung:     Stufe B (Least-Privilege: ${DB_USER} / ${DB_MIG_USER})" \
            "🔐 DB Hardening:   Level B (Least-Privilege: ${DB_USER} / ${DB_MIG_USER})"
    fi
fi

INITIAL_ADMIN_PASSWORDS=$(extract_initial_admin_passwords "$SEED_OUTPUT")
if [ -n "$INITIAL_ADMIN_PASSWORDS" ]; then
    echo ""
    if [ -t 1 ] && [ -z "${CI:-}" ] && [ -z "${GITHUB_ACTIONS:-}" ]; then
        t_echo \
            "🔑 Initial-Zugangsdaten (Erstinstallation – bitte sicher ablegen):" \
            "🔑 Initial credentials (first installation - please store securely):"
        while IFS= read -r pw_line; do
            [ -n "$pw_line" ] && echo "   • ${pw_line}"
        done <<< "$INITIAL_ADMIN_PASSWORDS"
        t_echo \
            "   ℹ️  Passwortwechsel beim ersten Login erzwungen; nicht im Installationsbericht gespeichert." \
            "   ℹ️  Password change enforced on first login; not stored in the installation report."
    else
        t_echo \
            "🔑 Initial-Zugangsdaten (Erstinstallation):" \
            "🔑 Initial credentials (first installation):"
        t_echo \
            "   • Aus Sicherheitsgründen nicht in nicht-interaktiven/CI-Logs ausgegeben." \
            "   • Omitted from non-interactive/CI logs for security reasons."
        t_echo \
            "   • Abruf im Terminal: ${COMPOSE_CMD_HINT} logs app | grep -E \"Initialpasswort|initial password\"" \
            "   • Retrieve in terminal: ${COMPOSE_CMD_HINT} logs app | grep -E \"Initialpasswort|initial password\""
    fi
fi

# Automatischen Installationsbericht im laufenden App-Container erzeugen & im Prod-Modus auf Host synchronisieren
echo ""
t_echo \
    "📄 Erstelle automatischen Installationsbericht..." \
    "📄 Generating automatic installation report..."
if docker compose "${COMPOSE_ARGS[@]}" exec -T app php cli/generate_install_report.php --type=docker --quiet; then
    if [ "$IS_DEV" != "true" ] && [ -f "docker-compose.prod.yml" ]; then
        mkdir -p storage/install
        docker compose "${COMPOSE_ARGS[@]}" cp app:/var/www/html/storage/install/installation_report.md storage/install/installation_report.md >/dev/null 2>&1 || true
        docker compose "${COMPOSE_ARGS[@]}" cp app:/var/www/html/storage/install/installation_report.json storage/install/installation_report.json >/dev/null 2>&1 || true
    fi
else
    t_err \
        "⚠️  Hinweis: Installationsbericht konnte im App-Container nicht erstellt werden." \
        "⚠️  Notice: Could not generate installation report inside the app container."
fi

if [ -f "storage/install/installation_report.md" ]; then
    t_echo \
        "✅ Installationsbericht abgelegt unter:" \
        "✅ Installation report saved to:"
    echo "   • storage/install/installation_report.md"
    echo "   • storage/install/installation_report.json"
fi
echo "=================================================="
