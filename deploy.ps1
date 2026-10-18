# ServiceAnker – Zero-Touch Deployment & Setup (Windows / PowerShell)
$ErrorActionPreference = "Stop"
Set-Location $PSScriptRoot

$EnvFile = ".env"
$EnvExample = ".env.example"

Write-Host "==================================================" -ForegroundColor Cyan
Write-Host "ServiceAnker - Zero-Touch Deployment (Windows)" -ForegroundColor Cyan
Write-Host "==================================================" -ForegroundColor Cyan

# 1. Sicherstellen, dass .env existiert
if (-not (Test-Path $EnvFile)) {
    if (Test-Path $EnvExample) {
        Write-Host "[INFO] Erstelle .env aus .env.example..." -ForegroundColor Yellow
        Copy-Item $EnvExample $EnvFile
    } else {
        Write-Error "Weder .env noch .env.example gefunden!"
        exit 1
    }
}

function Get-EnvVar($key, $defaultVal) {
    $line = Get-Content $EnvFile | Where-Object { $_ -match "^$key=" } | Select-Object -First 1
    if ($line) {
        return ($line -replace "^$key=", "").Trim().Trim('"').Trim("'")
    }
    return $defaultVal
}

function Set-EnvVar($key, $val) {
    $content = Get-Content $EnvFile
    $found = $false
    $newContent = foreach ($line in $content) {
        if ($line -match "^$key=") {
            "$key=$val"
            $found = $true
        } else {
            $line
        }
    }
    if (-not $found) {
        $newContent += "$key=$val"
    }
    Set-Content -Path $EnvFile -Value $newContent -Encoding UTF8
}

$CurrentAppKey = Get-EnvVar "APP_KEY" ""
if ([string]::IsNullOrWhiteSpace($CurrentAppKey)) {
    Write-Host "[KEY] Generiere sicheren APP_KEY für AES-256-GCM..." -ForegroundColor Cyan
    $bytes = New-Object byte[] 32
    (New-Object Security.Cryptography.RNGCryptoServiceProvider).GetBytes($bytes)
    $hexKey = -join ($bytes | ForEach-Object { "{0:x2}" -f $_ })
    Set-EnvVar "APP_KEY" $hexKey
}

function Test-PortInUse($port) {
    try {
        $client = New-Object System.Net.Sockets.TcpClient
        $async = $client.BeginConnect("127.0.0.1", [int]$port, $null, $null)
        if ($async.AsyncWaitHandle.WaitOne(400, $false) -and $client.Connected) {
            $client.EndConnect($async)
            $client.Close()
            return $true
        }
        $client.Close()
        return $false
    } catch {
        return $false
    }
}

function Find-FreePort($startPort) {
    $p = [int]$startPort
    while (Test-PortInUse $p) {
        $p++
    }
    return $p
}

function Check-Port($varName, $label, $defaultPort) {
    $currPort = [int](Get-EnvVar $varName $defaultPort)
    if (Test-PortInUse $currPort) {
        $suggested = Find-FreePort ($currPort + 1)
        Write-Host ""
        Write-Host "[WARN] Port-Konflikt: Port $currPort ($label) ist auf dem Host bereits belegt!" -ForegroundColor Yellow
        Write-Host "   [1] Vorgeschlagenen freien Port verwenden: $suggested"
        Write-Host "   [2] Anderen Port manuell eingeben"
        Write-Host "   [3] Deployment abbrechen"
        $choice = Read-Host "Auswahl [1/2/3] (Standard: 1)"
        if ([string]::IsNullOrWhiteSpace($choice)) { $choice = "1" }

        switch ($choice) {
            "1" {
                Write-Host "   Setze $varName=$suggested" -ForegroundColor Green
                Set-EnvVar $varName $suggested
            }
            "2" {
                $custom = Read-Host "Bitte gewünschten Port eingeben"
                while (Test-PortInUse [int]$custom) {
                    Write-Host "[FEHLER] Port $custom ist ebenfalls belegt!" -ForegroundColor Red
                    $custom = Read-Host "Bitte einen anderen Port eingeben"
                }
                Write-Host "   Setze $varName=$custom" -ForegroundColor Green
                Set-EnvVar $varName $custom
            }
            default {
                Write-Host "[ABBRUCH] Deployment durch Benutzer abgebrochen." -ForegroundColor Red
                exit 1
            }
        }
    }
}

function Prompt-NewPassword {
    while ($true) {
        $sec1 = Read-Host "Neues DB-Passwort eingeben" -AsSecureString
        $newPw = [System.Net.NetworkCredential]::new("", $sec1).Password
        $sec2 = Read-Host "Passwort bestätigen" -AsSecureString
        $confirmPw = [System.Net.NetworkCredential]::new("", $sec2).Password

        if ([string]::IsNullOrWhiteSpace($newPw)) {
            Write-Host "[WARN] Passwort darf nicht leer sein! Bitte erneut versuchen." -ForegroundColor Yellow
        } elseif ($newPw -eq "secret_password") {
            Write-Host "[WARN] Das Standard-Passwort 'secret_password' darf im Produktivbetrieb nicht verwendet werden!" -ForegroundColor Yellow
        } elseif ($newPw -ne $confirmPw) {
            Write-Host "[FEHLER] Passwörter stimmen nicht überein! Bitte erneut versuchen." -ForegroundColor Red
        } else {
            Set-EnvVar "DB_PASSWORD" $newPw
            Set-EnvVar "DB_ROOT_PASSWORD" "${newPw}_root"
            Write-Host "[OK] Datenbank-Passwort in .env aktualisiert." -ForegroundColor Green
            break
        }
    }
}

# ---------------------------------------------------------
# SCHRITT 1: Einsatzmodus wählen
# ---------------------------------------------------------
Write-Host ""
Write-Host "[1/4] Einsatzmodus wählen:" -ForegroundColor Cyan
Write-Host "   [1] Produktivbetrieb (Standard – gehärtet, ohne Dev-Tools)"
Write-Host "   [2] Entwicklungsumgebung (inkl. phpMyAdmin, Mailpit & Debugging)"
$modeChoice = Read-Host "Auswahl [1/2] (Standard: 1)"
if ([string]::IsNullOrWhiteSpace($modeChoice)) { $modeChoice = "1" }

$isDev = $false
if ($modeChoice -eq "2") {
    Write-Host "   Entwicklungsmodus aktiviert." -ForegroundColor Green
    Set-EnvVar "APP_ENV" "local"
    Set-EnvVar "APP_DEBUG" "true"
    Set-EnvVar "DISPLAY_ERRORS" "On"
    Set-EnvVar "COMPOSE_PROFILES" "dev"
    $isDev = $true
} else {
    Write-Host "   Produktivbetrieb aktiviert (gehärtet, Dev-Tools deaktiviert)." -ForegroundColor Green
    Set-EnvVar "APP_ENV" "production"
    Set-EnvVar "APP_DEBUG" "false"
    Set-EnvVar "DISPLAY_ERRORS" "Off"
    Set-EnvVar "COMPOSE_PROFILES" ""
    $isDev = $false
}

# ---------------------------------------------------------
# SCHRITT 2: Ports prüfen
# ---------------------------------------------------------
Write-Host ""
Write-Host "[2/4] Prüfe Host-Ports..." -ForegroundColor Cyan
Check-Port "APP_PORT" "Web-App" 8080

if ($isDev) {
    Check-Port "DB_EXTERNAL_PORT" "MySQL extern" 3306
    Check-Port "PMA_PORT" "phpMyAdmin" 8081
    Check-Port "MAILPIT_UI_PORT" "Mailpit Web-UI" 8025
    Check-Port "MAILPIT_SMTP_PORT" "Mailpit SMTP" 1025
} else {
    Set-EnvVar "DB_BIND_IP" "127.0.0.1"
    Check-Port "DB_EXTERNAL_PORT" "MySQL lokal (127.0.0.1)" 3306
}
Write-Host "[OK] Alle benötigten Ports sind frei und vorkonfiguriert." -ForegroundColor Green

# ---------------------------------------------------------
# SCHRITT 3: Datenbank-Sicherheit
# ---------------------------------------------------------
Write-Host ""
Write-Host "[3/4] Datenbank-Sicherheit" -ForegroundColor Cyan
$currPw = Get-EnvVar "DB_PASSWORD" "secret_password"

if (-not $isDev) {
    if ($currPw -eq "secret_password" -or [string]::IsNullOrWhiteSpace($currPw)) {
        Write-Host "[WARN] Sicherheitshinweis: Im Produktivbetrieb MUSS ein individuelles Kennwort gesetzt werden!" -ForegroundColor Yellow
        Prompt-NewPassword
    } else {
        Write-Host "Aktuelles DB-Passwort ist bereits gesetzt."
        Write-Host "   [1] Bestehendes Passwort beibehalten (Standard)"
        Write-Host "   [2] Neues Passwort vergeben"
        $pwChoice = Read-Host "Auswahl [1/2] (Standard: 1)"
        if ($pwChoice -eq "2") {
            Prompt-NewPassword
        } else {
            Write-Host "   Bestehendes Passwort wird beibehalten."
        }
    }
} else {
    Write-Host "Möchten Sie das Datenbank-Passwort ändern? (Aktuell: '$currPw')"
    Write-Host "   [1] Mit Vorgabe fortfahren (Standard)"
    Write-Host "   [2] Neues Passwort vergeben"
    $pwChoice = Read-Host "Auswahl [1/2] (Standard: 1)"

    if ($pwChoice -eq "2") {
        Prompt-NewPassword
    } else {
        Write-Host "   Vorgabe-Passwort wird beibehalten."
    }
}

# ---------------------------------------------------------
# SCHRITT 4: Docker Compose starten
# ---------------------------------------------------------
Write-Host ""
Write-Host "[4/4] Prüfe Docker und starte Container mit Docker Compose..." -ForegroundColor Cyan

# 4.1 Prüfen, ob docker im PATH vorhanden ist
if (-not (Get-Command "docker" -ErrorAction SilentlyContinue)) {
    Write-Host "[FEHLER] Befehl 'docker' wurde nicht gefunden!" -ForegroundColor Red
    Write-Host "   Bitte installieren Sie Docker Desktop (https://www.docker.com/products/docker-desktop/)." -ForegroundColor Yellow
    exit 1
}

# 4.2 Prüfen, ob der Docker-Daemon läuft
$tempOut = [System.IO.Path]::GetTempFileName()
$tempErr = [System.IO.Path]::GetTempFileName()
try {
    $proc = Start-Process -FilePath "docker" -ArgumentList "info" -NoNewWindow -Wait -PassThru -RedirectStandardOutput $tempOut -RedirectStandardError $tempErr
    $dockerRunning = ($proc.ExitCode -eq 0)
} catch {
    $dockerRunning = $false
} finally {
    Remove-Item $tempOut, $tempErr -ErrorAction SilentlyContinue
}

if (-not $dockerRunning) {
    Write-Host "[FEHLER] Docker-Daemon läuft nicht!" -ForegroundColor Red
    Write-Host "   Bitte starten Sie Docker Desktop und warten Sie, bis der Dienst betriebsbereit ist." -ForegroundColor Yellow
    exit 1
}

# 4.3 Container bereinigen & neu starten
$tempOut = [System.IO.Path]::GetTempFileName()
$tempErr = [System.IO.Path]::GetTempFileName()
try {
    # Evtl. bestehende Container stoppen (ohne Konsolenrauschen)
    Start-Process -FilePath "docker" -ArgumentList "compose", "down", "--remove-orphans" -NoNewWindow -Wait -RedirectStandardOutput $tempOut -RedirectStandardError $tempErr
} catch {
    # Ignorieren
} finally {
    Remove-Item $tempOut, $tempErr -ErrorAction SilentlyContinue
}

# Container bauen und im Hintergrund starten (Ausgabe für Anwender sichtbar)
& {
    $ErrorActionPreference = "Continue"
    docker compose up -d --build
}

if ($LASTEXITCODE -ne 0) {
    Write-Host ""
    Write-Host "[FEHLER] Fehler beim Ausführen von 'docker compose up' (Exit-Code: $LASTEXITCODE)!" -ForegroundColor Red
    exit 1
}

$appP = Get-EnvVar "APP_PORT" "8080"
$pmaP = Get-EnvVar "PMA_PORT" "8081"
$mailP = Get-EnvVar "MAILPIT_UI_PORT" "8025"
$dbP = Get-EnvVar "DB_EXTERNAL_PORT" "3306"
$dbUser = Get-EnvVar "DB_USERNAME" "serviceanker_user"
$dbName = Get-EnvVar "DB_DATABASE" "serviceanker"

Write-Host ""
Write-Host "==================================================" -ForegroundColor Green
Write-Host "[OK] ServiceAnker erfolgreich gestartet!" -ForegroundColor Green
Write-Host "==================================================" -ForegroundColor Green
Write-Host "Web-App:        http://localhost:$appP"

if ($isDev) {
    Write-Host "phpMyAdmin:     http://localhost:$pmaP"
    Write-Host "Mailpit:        http://localhost:$mailP"
    Write-Host "MySQL (extern): localhost:$dbP (DB: $dbName, User: $dbUser)"
    Write-Host "Modus:          Entwicklung (Debug aktiv, Dev-Tools online)"
} else {
    Write-Host "Modus:          Produktivbetrieb (gehärtet, display_errors=Off)"
    Write-Host "Dev-Tools:      Deaktiviert (phpMyAdmin & Mailpit offline)"
    Write-Host "MySQL:          Lokal gebunden (127.0.0.1:$dbP)"
}
Write-Host "=================================================="
