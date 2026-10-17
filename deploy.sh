#!/usr/bin/env bash
set -eo pipefail

ENV_FILE=".env"
ENV_EXAMPLE=".env.example"

echo "=================================================="
echo "⚓ ServiceAnker – Zero-Touch Deployment & Setup"
echo "=================================================="

# 1. Sicherstellen, dass .env existiert
if [ ! -f "$ENV_FILE" ]; then
    if [ -f "$ENV_EXAMPLE" ]; then
        echo "📄 Erstelle .env aus .env.example..."
        cp "$ENV_EXAMPLE" "$ENV_FILE"
    else
        echo "❌ Fehler: Weder .env noch .env.example gefunden!"
        exit 1
    fi
fi

# Hilfsfunktion: Wert in .env setzen / aktualisieren
set_env_var() {
    local key="$1"
    local value="$2"
    if grep -q "^${key}=" "$ENV_FILE"; then
        sed -i "s|^${key}=.*|${key}=${value}|" "$ENV_FILE"
    else
        echo "${key}=${value}" >> "$ENV_FILE"
    fi
}

get_env_var() {
    local key="$1"
    local default_val="$2"
    local val
    val=$(grep -E "^${key}=" "$ENV_FILE" 2>/dev/null | head -n 1 | cut -d '=' -f2- | tr -d '"'\'' ')
    echo "${val:-$default_val}"
}

# Hilfsfunktion: Prüfen ob ein Port auf dem Host belegt ist
is_port_in_use() {
    local port="$1"
    if command -v ss >/dev/null 2>&1; then
        ss -tuln | grep -q ":${port} "
    elif command -v lsof >/dev/null 2>&1; then
        lsof -iTCP:"${port}" -sTCP:LISTEN >/dev/null 2>&1
    elif command -v nc >/dev/null 2>&1; then
        nc -z 127.0.0.1 "$port" >/dev/null 2>&1
    else
        (timeout 1 bash -c "cat < /dev/null > /dev/tcp/127.0.0.1/${port}") >/dev/null 2>&1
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

# ---------------------------------------------------------
# ANFORDERUNG 1: Ports prüfen, Änderung vorschlagen oder Abbruch
# ---------------------------------------------------------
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
                read -r -p "Bitte gewünschten Port eingeben: " custom_port
                while is_port_in_use "$custom_port"; do
                    echo "❌ Port ${custom_port} ist ebenfalls belegt!"
                    read -r -p "Bitte einen anderen Port eingeben: " custom_port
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

echo "🔍 [1/3] Prüfe Host-Ports..."
check_and_configure_port "APP_PORT" "Web-App" 8080
check_and_configure_port "DB_EXTERNAL_PORT" "MySQL extern" 3306
check_and_configure_port "PMA_PORT" "phpMyAdmin" 8081
check_and_configure_port "MAILPIT_UI_PORT" "Mailpit Web-UI" 8025
check_and_configure_port "MAILPIT_SMTP_PORT" "Mailpit SMTP" 1025
echo "✅ Alle benötigten Ports sind frei und vorkonfiguriert."

# ---------------------------------------------------------
# ANFORDERUNG 2: Abfrage Datenbank-Passwort
# ---------------------------------------------------------
echo ""
echo "🔐 [2/3] Datenbank-Sicherheit"
current_pw=$(get_env_var "DB_PASSWORD" "secret_password")

if [ -t 0 ]; then
    echo "Möchten Sie das Datenbank-Passwort ändern? (Aktuell: '$current_pw')"
    echo "   [1] Mit Vorgabe fortfahren (Standard)"
    echo "   [2] Neues Passwort vergeben"
    read -r -p "Auswahl [1/2] (Standard: 1): " pw_choice
    pw_choice="${pw_choice:-1}"

    if [ "$pw_choice" = "2" ]; then
        while true; do
            read -r -s -p "Neues DB-Passwort eingeben: " new_pw
            echo ""
            read -r -s -p "Passwort bestätigen: " new_pw_confirm
            echo ""

            if [ -z "$new_pw" ]; then
                echo "⚠️  Passwort darf nicht leer sein. Bitte erneut versuchen."
            elif [ "$new_pw" != "$new_pw_confirm" ]; then
                echo "❌ Passwörter stimmen nicht überein. Bitte erneut versuchen."
            else
                set_env_var "DB_PASSWORD" "$new_pw"
                set_env_var "DB_ROOT_PASSWORD" "${new_pw}_root"
                echo "✅ Datenbank-Passwort in ${ENV_FILE} aktualisiert."
                break
            fi
        done
    else
        echo "-> Vorgabe-Passwort wird beibehalten."
    fi
else
    echo "-> Nicht-interaktiver Modus: Vorgabe-Passwort wird beibehalten."
fi

# ---------------------------------------------------------
# 3. Docker Compose starten
# ---------------------------------------------------------
echo ""
echo "🚀 [3/3] Starte Container mit Docker Compose..."
docker compose down --remove-orphans >/dev/null 2>&1 || true
docker compose up -d --build

APP_P=$(get_env_var "APP_PORT" "8080")
PMA_P=$(get_env_var "PMA_PORT" "8081")
MAIL_P=$(get_env_var "MAILPIT_UI_PORT" "8025")
DB_P=$(get_env_var "DB_EXTERNAL_PORT" "3306")
DB_USER=$(get_env_var "DB_USERNAME" "serviceanker_user")
DB_NAME=$(get_env_var "DB_DATABASE" "serviceanker")

echo ""
echo "=================================================="
echo "🎉 ServiceAnker erfolgreich gestartet!"
echo "=================================================="
echo "🌐 Web-App:        http://localhost:${APP_P}"
echo "🐬 phpMyAdmin:     http://localhost:${PMA_P}"
echo "✉️  Mailpit:        http://localhost:${MAIL_P}"
echo "🗄️  MySQL (extern): localhost:${DB_P} (DB: ${DB_NAME}, User: ${DB_USER})"
echo "=================================================="
