# ServiceAnker - Zero-Touch Deployment & Setup (Windows / PowerShell)
$ErrorActionPreference = "Stop"
Set-Location $PSScriptRoot

$EnvFile = ".env"
$EnvExample = ".env.example"

Write-Host "==================================================" -ForegroundColor Cyan
Write-Host "ServiceAnker - Zero-Touch Deployment (Windows)" -ForegroundColor Cyan
Write-Host "==================================================" -ForegroundColor Cyan

function Find-PhpBinary {
    $cmd = Get-Command "php" -ErrorAction SilentlyContinue
    if ($cmd) {
        return $cmd.Source
    }
    $candidates = @(
        "C:\Program Files\PHP\v8.4\php.exe",
        "C:\Program Files\PHP\v8.3\php.exe",
        "C:\Program Files\PHP\v8.2\php.exe",
        "C:\PHP\php.exe",
        "C:\tools\php84\php.exe"
    )
    foreach ($c in $candidates) {
        if (Test-Path $c) {
            return $c
        }
    }
    return $null
}

function Invoke-NativeWindowsIisSetup([string[]]$ExtraArgs) {
    $phpBin = Find-PhpBinary
    if (-not $phpBin) {
        Write-Host "[FEHLER] 'php.exe' wurde weder im PATH noch unter C:\Program Files\PHP\ gefunden!" -ForegroundColor Red
        Write-Host "   Bitte installiere PHP 8.4 (Non-Thread-Safe x64 für Windows) und binde das Verzeichnis in den System-PATH ein." -ForegroundColor Yellow
        exit 1
    }

    Write-Host "[IIS/FastCGI] Starte nativen Windows Server / IIS Setup-Assistenten mit '$phpBin'..." -ForegroundColor Cyan
    $wizardArgs = @("cli/setup_baremetal.php", "--iis") + $ExtraArgs
    & $phpBin @wizardArgs
    if ($LASTEXITCODE -ne 0) {
        exit $LASTEXITCODE
    }

    $iisScript  = Join-Path $PSScriptRoot "storage\install\serviceanker-iis-setup.ps1"
    $taskScript = Join-Path $PSScriptRoot "storage\install\serviceanker-windows-worker-tasks.ps1"

    if ((Test-Path $iisScript) -and -not ($ExtraArgs -contains "--check") -and -not ($ExtraArgs -contains "--generate-only")) {
        Write-Host ""
        $applyNow = Read-Host "Sollen IIS-Website, FastCGI-Pool & Geplante Worker-Aufgaben jetzt direkt eingerichtet werden (erfordert Administratorrechte)? [j/N]"
        if ($applyNow -match "^[jJyY]") {
            & powershell.exe -NoProfile -ExecutionPolicy Bypass -File $iisScript
            if (Test-Path $taskScript) {
                & powershell.exe -NoProfile -ExecutionPolicy Bypass -File $taskScript
            }
        }
    }
    exit 0
}

# Direkter Aufruf für Native Windows Server / IIS Installation (--bare-metal / -b / --iis)
if ($args.Count -gt 0 -and ($args[0] -in @("--bare-metal", "-b", "--iis", "-BareMetal", "-IIS"))) {
    $remaining = if ($args.Count -gt 1) { $args[1..($args.Count - 1)] } else { @() }
    Invoke-NativeWindowsIisSetup $remaining
}

# 0. Bereitstellungs-Architektur wählen (Docker vs. Native Windows Server IIS + FastCGI)
Write-Host ""
Write-Host "[0/4] Bereitstellungs-Architektur wählen:" -ForegroundColor Cyan
Write-Host "   [1] Docker Compose Deployment (Container-Stack via Docker Desktop) [Standard]"
Write-Host "   [2] Native Windows Server Installation mit IIS 10+ & PHP-FastCGI (Guided Wizard ohne Docker)"
$archChoice = Read-Host "Deine Auswahl [1/2] (Standard: 1)"
if ([string]::IsNullOrWhiteSpace($archChoice)) { $archChoice = "1" }

if ($archChoice -eq "2") {
    Invoke-NativeWindowsIisSetup @()
}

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
    $envPath = Join-Path $PSScriptRoot $EnvFile
    if (-not (Test-Path $envPath)) {
        return $defaultVal
    }
    $escapedKey = [regex]::Escape($key)
    $lines = [System.IO.File]::ReadAllLines($envPath, [System.Text.Encoding]::UTF8)
    $line = $lines | Where-Object { $_ -match "^$escapedKey=" } | Select-Object -First 1
    if ($line) {
        return ($line -replace "^$escapedKey=", "").Trim().Trim('"').Trim("'")
    }
    return $defaultVal
}

function Set-EnvVar($key, $val) {
    $envPath = Join-Path $PSScriptRoot $EnvFile
    $escapedKey = [regex]::Escape($key)
    $content = @([System.IO.File]::ReadAllLines($envPath, [System.Text.Encoding]::UTF8))
    $found = $false
    $newContent = @(foreach ($line in $content) {
        if ($line -match "^$escapedKey=") {
            "$key=$val"
            $found = $true
        } else {
            $line
        }
    })
    if (-not $found) {
        $newContent += "$key=$val"
    }
    $utf8NoBom = New-Object System.Text.UTF8Encoding($false)
    [System.IO.File]::WriteAllText($envPath, (($newContent -join "`n") + "`n"), $utf8NoBom)
}

function Normalize-Locale($raw) {
    if ([string]::IsNullOrWhiteSpace($raw)) {
        return "de"
    }
    switch ($raw.Trim().ToLowerInvariant()) {
        "2"       { return "en" }
        "en"      { return "en" }
        "english" { return "en" }
        default   { return "de" }
    }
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
                $custom = Read-Host "Bitte gewünschten Port eingeben (1-65535)"
                while (($custom -notmatch '^\d+$') -or ([int]$custom -lt 1) -or ([int]$custom -gt 65535) -or (Test-PortInUse ([int]$custom))) {
                    if (($custom -notmatch '^\d+$') -or ([int]$custom -lt 1) -or ([int]$custom -gt 65535)) {
                        Write-Host "[FEHLER] Ungültige Portnummer! Bitte eine Zahl zwischen 1 und 65535 eingeben." -ForegroundColor Red
                    } else {
                        Write-Host "[FEHLER] Port $custom ist ebenfalls belegt!" -ForegroundColor Red
                    }
                    $custom = Read-Host "Bitte einen anderen Port eingeben (1-65535)"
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

$script:OldDbPassword = Get-EnvVar "DB_PASSWORD" "secret_password"
$script:OldRootPassword = Get-EnvVar "DB_ROOT_PASSWORD" "root_secret"
$script:PasswordChanged = $false
$script:NewDbPassword = ""
$script:NewRootPassword = ""

function New-RandomHexSecret([int]$byteCount = 24) {
    $bytes = New-Object byte[] $byteCount
    [System.Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
    return ([System.BitConverter]::ToString($bytes) -replace '-', '').ToLowerInvariant()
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
            $script:PasswordChanged = $true
            $script:NewDbPassword = $newPw
            # Unabhängiges kryptografisches Root-Passwort erzeugen statt deterministischer Ableitung (LOW-10)
            $script:NewRootPassword = New-RandomHexSecret 24
            Set-EnvVar "DB_PASSWORD" $newPw
            Set-EnvVar "DB_ROOT_PASSWORD" $script:NewRootPassword
            Write-Host "[OK] Datenbank-Passwort und unabhängiges Root-Passwort in .env aktualisiert." -ForegroundColor Green
            break
        }
    }
}

# ---------------------------------------------------------
# SCHRITT 1: Einsatzmodus wählen
# ---------------------------------------------------------
Write-Host ""
Write-Host "[1/4] Einsatzmodus wählen:" -ForegroundColor Cyan
Write-Host "   [1] Produktivbetrieb (Standard - gehärtet, ohne Dev-Tools)"
Write-Host "   [2] Entwicklungsumgebung (inkl. Mailpit & Debugging)"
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
# SCHRITT 1b: Seeding-Umfang wählen (Core vs. Testdaten)
# ---------------------------------------------------------
Write-Host ""
Write-Host "[1b] Seeding-Umfang für Erstinstallation wählen:" -ForegroundColor Cyan
Write-Host "   [1] Nur Basis: 6 ITIL-Standardrollen, Standardberechtigungen & Admin-Konto (Empfohlen für Produktion)"
Write-Host "   [2] Zusätzliche Testdaten einspielen (Demo-Tickets, Test-Accounts aller Rollen, CMDB, KEDB & IRM)"
$defaultSeed = if ($isDev) { "2" } else { "1" }
$seedChoice = Read-Host "Auswahl [1/2] (Standard: $defaultSeed)"
if ([string]::IsNullOrWhiteSpace($seedChoice)) { $seedChoice = $defaultSeed }

if ($seedChoice -eq "2") {
    Write-Host "-> Zusätzliche Testdaten werden bereitgestellt (SEED_TEST_DATA=true)." -ForegroundColor Green
    Set-EnvVar "SEED_TEST_DATA" "true"
} else {
    Write-Host "-> Nur Basis-Seeding (Standardrollen, Berechtigungen & Admin-Konto) aktiviert (SEED_TEST_DATA=false)." -ForegroundColor Green
    Set-EnvVar "SEED_TEST_DATA" "false"
}

# ---------------------------------------------------------
# SCHRITT 1c: Initialsprache wählen (de = Deutsch [Standard], en = English)
# ---------------------------------------------------------
$CurrentLocale = Normalize-Locale (Get-EnvVar "APP_LOCALE" "de")
if (-not [string]::IsNullOrWhiteSpace($env:APP_LOCALE)) {
    $AppLocale = Normalize-Locale $env:APP_LOCALE
    Write-Host ""
    Write-Host "[1c] Initialsprache aus Umgebungsvariable übernommen: $AppLocale" -ForegroundColor Cyan
} else {
    Write-Host ""
    Write-Host "[1c] Initialsprache / Initial Language wählen:" -ForegroundColor Cyan
    Write-Host "   [1] Deutsch (de) [Standard]"
    Write-Host "   [2] English (en)"
    $defaultLangChoice = if ($CurrentLocale -eq "en") { "2" } else { "1" }
    $langChoice = Read-Host "Auswahl / Choice [1/2 oder de/en] (Standard: $defaultLangChoice)"
    if ([string]::IsNullOrWhiteSpace($langChoice)) { $langChoice = $defaultLangChoice }
    $AppLocale = Normalize-Locale $langChoice
}
Set-EnvVar "APP_LOCALE" $AppLocale
Set-EnvVar "APP_FALLBACK_LOCALE" "de"
Write-Host "-> Sprache konfiguriert: APP_LOCALE=$AppLocale, APP_FALLBACK_LOCALE=de" -ForegroundColor Green

# ---------------------------------------------------------
# SCHRITT 2: Ports prüfen
# ---------------------------------------------------------
Write-Host ""
Write-Host "[2/4] Prüfe Host-Ports..." -ForegroundColor Cyan
Check-Port "APP_PORT" "Web-App" 8080

if ($isDev) {
    Check-Port "DB_EXTERNAL_PORT" "MySQL extern" 3306
    Check-Port "MAILPIT_UI_PORT" "Mailpit Web-UI" 8025
    Check-Port "MAILPIT_SMTP_PORT" "Mailpit SMTP" 1025
} else {
    Set-EnvVar "DB_BIND_IP" "127.0.0.1"
    if (-not (Test-Path "docker-compose.prod.yml")) {
        Check-Port "DB_EXTERNAL_PORT" "MySQL lokal (127.0.0.1)" 3306
    }
}
Write-Host "[OK] Alle benötigten Ports sind frei und vorkonfiguriert." -ForegroundColor Green

# ---------------------------------------------------------
# SCHRITT 3: Datenbank-Konfiguration (Lokal vs. Extern)
# ---------------------------------------------------------
Write-Host ""
Write-Host "====================================================================" -ForegroundColor Cyan
Write-Host "               Datenbank-Konfiguration für ServiceAnker" -ForegroundColor Cyan
Write-Host "====================================================================" -ForegroundColor Cyan
Write-Host " [1] Integrierte Docker-Datenbank (MySQL 8.4) verwenden [Standard]"
Write-Host " [2] Externe Unternehmens-Datenbank anbinden (MS-SQL, PostgreSQL, MySQL)"
Write-Host "--------------------------------------------------------------------"

$dbChoice = Read-Host "Deine Auswahl [1/2] (Standard: 1)"
if ([string]::IsNullOrWhiteSpace($dbChoice)) { $dbChoice = "1" }

if ($dbChoice -eq "2") {
    Write-Host ""
    Write-Host "Wähle das Datenbanksystem:"
    Write-Host " [1] Microsoft SQL Server (T-SQL / sqlsrv)"
    Write-Host " [2] PostgreSQL"
    Write-Host " [3] Externes MySQL / MariaDB"

    $rdbmsChoice = Read-Host "Auswahl [1/2/3] (Standard: 1)"
    if ([string]::IsNullOrWhiteSpace($rdbmsChoice)) { $rdbmsChoice = "1" }

    switch ($rdbmsChoice) {
        "2" {
            $targetDriver = "pgsql"
            $defPort = "5432"
        }
        "3" {
            $targetDriver = "mysql"
            $defPort = "3306"
        }
        default {
            $targetDriver = "sqlsrv"
            $defPort = "1433"
        }
    }

    Set-EnvVar "DB_DRIVER" $targetDriver

    $extHost = Read-Host "Host / IP-Adresse"
    $extPort = Read-Host "Port [$defPort]"
    if ([string]::IsNullOrWhiteSpace($extPort)) { $extPort = $defPort }
    $extDb = Read-Host "Datenbankname [serviceanker]"
    if ([string]::IsNullOrWhiteSpace($extDb)) { $extDb = "serviceanker" }
    $extUser = Read-Host "Benutzername"
    $extPass = Read-Host "Passwort" -AsSecureString
    $bstr = [System.Runtime.InteropServices.Marshal]::SecureStringToBSTR($extPass)
    $extPassPlain = [System.Runtime.InteropServices.Marshal]::PtrToStringAuto($bstr)

    Set-EnvVar "DB_HOST" $extHost
    Set-EnvVar "DB_PORT" $extPort
    Set-EnvVar "DB_DATABASE" $extDb
    Set-EnvVar "DB_USERNAME" $extUser
    Set-EnvVar "DB_PASSWORD" $extPassPlain

    if ($targetDriver -eq "sqlsrv") {
        Write-Host ""
        Write-Host "[INFO] Der Microsoft ODBC Driver 18 (msodbcsql18) ist proprietaer und im Standard-Docker-Image deaktiviert." -ForegroundColor Yellow
        Write-Host "       Lizenzbedingungen: https://learn.microsoft.com/sql/connect/odbc/linux-mac/installing-the-microsoft-odbc-driver-for-sql-server" -ForegroundColor Gray
        $acceptMssqlEula = Read-Host "Microsoft ODBC EULA akzeptieren und Treiber im Docker-Build installieren? [j/N]"
        if ($acceptMssqlEula -match "^[jJyY]") {
            Set-EnvVar "INSTALL_MSSQL" "true"
            Set-EnvVar "ACCEPT_MSSQL_EULA" "Y"
        } else {
            Set-EnvVar "INSTALL_MSSQL" "false"
            Set-EnvVar "ACCEPT_MSSQL_EULA" "N"
            Write-Host "[FEHLER] Ohne Zustimmung zur Microsoft ODBC EULA kann der sqlsrv-Treiber im Docker-Container nicht installiert werden." -ForegroundColor Red
            exit 1
        }

        $trustCert = Read-Host "Server-Zertifikat vertrauen (Self-Signed / Internal CA)? [J/n]"
        if ([string]::IsNullOrWhiteSpace($trustCert) -or $trustCert -match "^[jJyY]") {
            Set-EnvVar "DB_TRUST_SERVER_CERTIFICATE" "true"
        } else {
            Set-EnvVar "DB_TRUST_SERVER_CERTIFICATE" "false"
        }
        Set-EnvVar "DB_ENCRYPT" "true"
    } elseif ($targetDriver -eq "pgsql") {
        Set-EnvVar "INSTALL_MSSQL" "false"
        Set-EnvVar "ACCEPT_MSSQL_EULA" "N"
        Set-EnvVar "DB_SSL_MODE" "prefer"
    } else {
        Set-EnvVar "INSTALL_MSSQL" "false"
        Set-EnvVar "ACCEPT_MSSQL_EULA" "N"
    }

    if ($isDev) {
        Set-EnvVar "COMPOSE_PROFILES" "dev"
    } else {
        Set-EnvVar "COMPOSE_PROFILES" ""
    }
    Write-Host "[OK] Externe Unternehmens-Datenbank ($targetDriver) erfolgreich konfiguriert." -ForegroundColor Green

} else {
    # Integrierte Docker-Datenbank (MySQL 8.4)
    Set-EnvVar "DB_DRIVER" "mysql"
    Set-EnvVar "DB_HOST" "db"
    Set-EnvVar "DB_PORT" "3306"
    Set-EnvVar "INSTALL_MSSQL" "false"
    Set-EnvVar "ACCEPT_MSSQL_EULA" "N"

    if ($isDev) {
        Set-EnvVar "COMPOSE_PROFILES" "local-db,dev"
    } else {
        Set-EnvVar "COMPOSE_PROFILES" "local-db"
    }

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
        Write-Host "Möchtest du das Datenbank-Passwort ändern? (Aktuell: '$currPw')"
        Write-Host "   [1] Mit Vorgabe fortfahren (Standard)"
        Write-Host "   [2] Neues Passwort vergeben"
        $pwChoice = Read-Host "Auswahl [1/2] (Standard: 1)"

        if ($pwChoice -eq "2") {
            Prompt-NewPassword
        } else {
            Write-Host "   Vorgabe-Passwort wird beibehalten."
        }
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
    Write-Host "   Bitte installiere Docker Desktop (https://www.docker.com/products/docker-desktop/) oder nutze Option [2] für IIS & FastCGI." -ForegroundColor Yellow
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
    Write-Host "   Bitte starte Docker Desktop und warte, bis der Dienst betriebsbereit ist." -ForegroundColor Yellow
    exit 1
}

# 4.3 Hilfsfunktionen für DB-Härtung & Readiness-Prüfung
function Test-IsPlaceholderSecret([string]$val) {
    if ([string]::IsNullOrWhiteSpace($val)) { return $true }
    if ($val -eq "secret_password" -or $val -eq "root_secret") { return $true }
    if ($val.StartsWith("StarkesPasswort_")) { return $true }
    return $false
}

function ConvertTo-MysqlLiteral([string]$val) {
    return $val.Replace('\', '\\').Replace("'", "''")
}

function Wait-ForDbReady {
    Write-Host "Warte auf Datenbank-Bereitschaft (serviceanker_db)..." -ForegroundColor Cyan
    for ($i = 0; $i -lt 60; $i++) {
        $status = & {
            $ErrorActionPreference = "Continue"
            docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' serviceanker_db 2>$null
        }
        $status = if ($status) { ($status | Out-String).Trim() } else { "starting" }
        if ($status -eq "healthy") {
            return $true
        }
        if ($status -in @("exited", "dead", "unhealthy")) {
            return $false
        }
        Start-Sleep -Seconds 1
    }
    return $false
}

function Find-WorkingRootPassword([string[]]$ComposeArgs, [string[]]$Candidates) {
    foreach ($cand in $Candidates) {
        if (-not [string]::IsNullOrWhiteSpace($cand)) {
            $ok = & {
                $ErrorActionPreference = "Continue"
                docker compose @ComposeArgs exec -T -e "MYSQL_PWD=$cand" db mysql -u root -e "SELECT 1;" 2>&1 | Out-Null
                return ($LASTEXITCODE -eq 0)
            }
            if ($ok) {
                return $cand
            }
        }
    }
    return ""
}

function Invoke-ApplyMysqlLeastPrivilegeGrants([string[]]$ComposeArgs, [string]$Mode, [string]$RootPw, [string[]]$ExtraArgs) {
    $genOutput = & {
        $ErrorActionPreference = "Continue"
        if ($Mode -eq "exec") {
            docker compose @ComposeArgs exec -T app php cli/generate_db_grants.php --driver=mysql --env=docker-local @ExtraArgs 2>$null
        } else {
            docker compose @ComposeArgs run --rm -T --no-deps --entrypoint php app cli/generate_db_grants.php --driver=mysql --env=docker-local @ExtraArgs 2>$null
        }
    }
    if ($LASTEXITCODE -ne 0 -or -not $genOutput) {
        return $false
    }
    $sqlPayload = ($genOutput -join "`n") + "`n"
    $applied = & {
        $ErrorActionPreference = "Continue"
        $sqlPayload | docker compose @ComposeArgs exec -T -e "MYSQL_PWD=$RootPw" db mysql -u root 2>&1 | Out-Null
        return ($LASTEXITCODE -eq 0)
    }
    return $applied
}

function Wait-ForAppReady([string[]]$ComposeArgs) {
    Write-Host "Warte auf Start, Migrationen und Erreichbarkeit der Web-App (serviceanker_app)..." -ForegroundColor Cyan
    for ($i = 0; $i -lt 45; $i++) {
        $state = & {
            $ErrorActionPreference = "Continue"
            docker inspect -f '{{.State.Status}}' serviceanker_app 2>$null
        }
        $restartsRaw = & {
            $ErrorActionPreference = "Continue"
            docker inspect -f '{{.RestartCount}}' serviceanker_app 2>$null
        }
        $state = if ($state) { ($state | Out-String).Trim() } else { "unknown" }
        $restarts = 0
        if ($restartsRaw) { [int]::TryParse(($restartsRaw | Out-String).Trim(), [ref]$restarts) | Out-Null }

        if ($state -in @("restarting", "exited", "dead") -or $restarts -gt 0) {
            Write-Host ""
            Write-Host "[FEHLER] Container 'serviceanker_app' wurde unerwartet beendet (Status: $state, Restarts: $restarts)." -ForegroundColor Red
            Write-Host "Letzte Protokollausgaben (serviceanker_app):" -ForegroundColor Yellow
            & { $ErrorActionPreference = "Continue"; docker compose @ComposeArgs logs --tail=40 app }
            return $false
        }

        if ($state -eq "running") {
            $httpCode = & {
                $ErrorActionPreference = "Continue"
                docker compose @ComposeArgs exec -T app curl -sS -o /dev/null -w '%{http_code}' http://127.0.0.1:8080/login 2>$null
            }
            $httpCode = if ($httpCode) { ($httpCode | Out-String).Trim() } else { "" }
            if ($httpCode -match '^[23]\d\d$') {
                return $true
            }
            if ($httpCode -match '^5\d\d$') {
                Write-Host ""
                Write-Host "[FEHLER] Web-App antwortet mit HTTP $httpCode auf /login." -ForegroundColor Red
                Write-Host "Letzte Protokollausgaben (serviceanker_app):" -ForegroundColor Yellow
                & { $ErrorActionPreference = "Continue"; docker compose @ComposeArgs logs --tail=40 app }
                return $false
            }
        }
        Start-Sleep -Seconds 2
    }

    Write-Host ""
    Write-Host "[FEHLER] Web-App war innerhalb von 90 Sekunden nicht erreichbar." -ForegroundColor Red
    Write-Host "Letzte Protokollausgaben (serviceanker_app):" -ForegroundColor Yellow
    & { $ErrorActionPreference = "Continue"; docker compose @ComposeArgs logs --tail=40 app }
    return $false
}

function Get-InitialAdminPasswords([string[]]$ComposeArgs, [string[]]$SeedOutputLines) {
    $pattern = '\[!\] (Einmal-Initialpasswort|One-time initial password)'
    $matchedLines = @()
    if ($SeedOutputLines -and $SeedOutputLines.Count -gt 0) {
        $matchedLines = @($SeedOutputLines | ForEach-Object { ([string]$_).TrimEnd("`r") } | Where-Object { $_ -match $pattern })
    }
    if ($matchedLines.Count -eq 0) {
        $logLines = & {
            $ErrorActionPreference = "Continue"
            docker compose @ComposeArgs logs --no-log-prefix app 2>$null
        }
        if ($logLines) {
            $matchedLines = @($logLines | ForEach-Object { ([string]$_).TrimEnd("`r") } | Where-Object { $_ -match $pattern })
        }
    }
    return $matchedLines
}

# 4.4 Container bereinigen & neu starten (im Produktivbetrieb zwingend mit docker-compose.prod.yml)
$composeFileArgs = @()
$composeCmdHint = "docker compose"
if ((-not $isDev) -and (Test-Path "docker-compose.prod.yml")) {
    $composeFileArgs = @("-f", "docker-compose.yml", "-f", "docker-compose.prod.yml")
    $composeCmdHint = "docker compose -f docker-compose.yml -f docker-compose.prod.yml"
    Write-Host "Starte gehärteten Produktions-Stack (docker-compose.yml + docker-compose.prod.yml)..." -ForegroundColor Cyan
}

$dbName = Get-EnvVar "DB_DATABASE" "serviceanker"
$dbUser = Get-EnvVar "DB_USERNAME" "serviceanker_user"
$dbPass = Get-EnvVar "DB_PASSWORD" "secret_password"
$dbRootPass = Get-EnvVar "DB_ROOT_PASSWORD" "root_secret"
$dbMigUser = Get-EnvVar "DB_MIGRATION_USERNAME" ""
$dbMigPass = Get-EnvVar "DB_MIGRATION_PASSWORD" ""
$dbAudUser = Get-EnvVar "DB_AUDIT_READONLY_USERNAME" ""
$dbAudPass = Get-EnvVar "DB_AUDIT_READONLY_PASSWORD" ""

$hasLpMigrator = $false
$hasLpAuditor = $false
$grantExtraArgs = @("--no-auditor")

if ($dbChoice -eq "1") {
    if ((-not [string]::IsNullOrWhiteSpace($dbMigUser)) -and ($dbMigUser -ne $dbUser)) {
        if (Test-IsPlaceholderSecret $dbMigPass) {
            Write-Host "[FEHLER] DB_MIGRATION_USERNAME='$dbMigUser' ist in .env gesetzt, aber DB_MIGRATION_PASSWORD fehlt oder ist ein Platzhalter." -ForegroundColor Red
            exit 1
        }
        $hasLpMigrator = $true
    }
    if (-not [string]::IsNullOrWhiteSpace($dbAudUser)) {
        if (Test-IsPlaceholderSecret $dbAudPass) {
            Write-Host "[FEHLER] DB_AUDIT_READONLY_USERNAME='$dbAudUser' ist in .env gesetzt, aber DB_AUDIT_READONLY_PASSWORD fehlt oder ist ein Platzhalter." -ForegroundColor Red
            exit 1
        }
        $hasLpAuditor = $true
        $grantExtraArgs = @()
    }
}

$tempOut = [System.IO.Path]::GetTempFileName()
$tempErr = [System.IO.Path]::GetTempFileName()
try {
    # Evtl. bestehende Container stoppen (ohne Konsolenrauschen)
    $downArgs = @("compose") + $composeFileArgs + @("down", "--remove-orphans")
    Start-Process -FilePath "docker" -ArgumentList $downArgs -NoNewWindow -Wait -RedirectStandardOutput $tempOut -RedirectStandardError $tempErr
} catch {
    # Ignorieren
} finally {
    Remove-Item $tempOut, $tempErr -ErrorAction SilentlyContinue
}

$activeRootPw = ""
$lpApplied = $false

if ($dbChoice -eq "1") {
    # Images bauen und MySQL zuerst starten, damit Zugangsdaten & Least-Privilege-User vor dem App-Start existieren
    & {
        $ErrorActionPreference = "Continue"
        docker compose @composeFileArgs build
    }
    if ($LASTEXITCODE -ne 0) {
        Write-Host "[FEHLER] Fehler beim Bauen der Docker-Images (Exit-Code: $LASTEXITCODE)!" -ForegroundColor Red
        exit 1
    }

    & {
        $ErrorActionPreference = "Continue"
        docker compose @composeFileArgs up -d db
    }
    if ($LASTEXITCODE -ne 0) {
        Write-Host "[FEHLER] Fehler beim Starten des Datenbank-Containers (Exit-Code: $LASTEXITCODE)!" -ForegroundColor Red
        exit 1
    }

    if (-not (Wait-ForDbReady)) {
        Write-Host "[FEHLER] Datenbank-Container 'serviceanker_db' ist nicht bereit." -ForegroundColor Red
        & { $ErrorActionPreference = "Continue"; docker compose @composeFileArgs logs --tail=30 db }
        exit 1
    }

    $activeRootPw = Find-WorkingRootPassword $composeFileArgs @($dbRootPass, $script:OldRootPassword, $script:NewRootPassword, "root_secret", "$($script:OldDbPassword)_root")

    # Zugangsdaten gegen das MySQL-Volumen prüfen & bei Bedarf synchronisieren
    $needDbSync = $script:PasswordChanged
    if (-not $needDbSync) {
        $loginOk = & {
            $ErrorActionPreference = "Continue"
            docker compose @composeFileArgs exec -T -e "MYSQL_PWD=$dbPass" db mysql -u $dbUser -e "SELECT 1;" 2>&1 | Out-Null
            return ($LASTEXITCODE -eq 0)
        }
        if (-not $loginOk) { $needDbSync = $true }
    }

    if ($needDbSync) {
        if (-not [string]::IsNullOrWhiteSpace($activeRootPw)) {
            Write-Host "Synchronisiere Datenbank-Zugangsdaten im MySQL-Volumen..." -ForegroundColor Yellow
            $safeDb = $dbName.Replace('`', '``')
            $safeUser = ConvertTo-MysqlLiteral $dbUser
            $safePw = ConvertTo-MysqlLiteral $dbPass
            $safeRootPw = ConvertTo-MysqlLiteral $dbRootPass
            $syncSql = "CREATE DATABASE IF NOT EXISTS ``$safeDb`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE USER IF NOT EXISTS '$safeUser'@'%' IDENTIFIED BY '$safePw'; ALTER USER '$safeUser'@'%' IDENTIFIED BY '$safePw';"
            if (-not $hasLpMigrator) {
                $syncSql += " GRANT ALL PRIVILEGES ON ``$safeDb``.* TO '$safeUser'@'%';"
            }
            $syncSql += " ALTER USER 'root'@'%' IDENTIFIED BY '$safeRootPw'; ALTER USER 'root'@'localhost' IDENTIFIED BY '$safeRootPw'; FLUSH PRIVILEGES;"
            $syncOk = & {
                $ErrorActionPreference = "Continue"
                $syncSql | docker compose @composeFileArgs exec -T -e "MYSQL_PWD=$activeRootPw" db mysql -u root 2>&1 | Out-Null
                return ($LASTEXITCODE -eq 0)
            }
            if ($syncOk) {
                $activeRootPw = $dbRootPass
                Write-Host "[OK] Datenbank-Passwörter im MySQL-Volumen erfolgreich synchronisiert." -ForegroundColor Green
            } else {
                Write-Host "[FEHLER] Automatischer Passwort-Abgleich gegen das MySQL-Volumen fehlgeschlagen." -ForegroundColor Red
                exit 1
            }
        } else {
            Write-Host ""
            Write-Host "[FEHLER] Anmeldung an der integrierten MySQL-Datenbank fehlgeschlagen!" -ForegroundColor Red
            Write-Host "   Ein bestehendes Docker-Volume (db_data) enthält andere Zugangsdaten als in .env." -ForegroundColor Yellow
            Write-Host "   Lösungswege:" -ForegroundColor Yellow
            Write-Host "   - Für eine komplette Neuinstallation (löscht alte DB-Daten): $composeCmdHint down -v" -ForegroundColor Yellow
            Write-Host "   - Zum Erhalt bestehender Daten: DB_PASSWORD / DB_ROOT_PASSWORD in .env an das Volume anpassen." -ForegroundColor Yellow
            exit 1
        }
    }

    # Least-Privilege-Benutzer aus .env vor dem App-Start anlegen (Pass 1)
    if ($hasLpMigrator) {
        $lpDesc = "Migration: $dbMigUser, Runtime: $dbUser"
        if ($hasLpAuditor) { $lpDesc += ", Revisor: $dbAudUser" }
        if (-not [string]::IsNullOrWhiteSpace($activeRootPw)) {
            Write-Host "Provisioniere Least-Privilege-Datenbankbenutzer aus .env ($lpDesc)..." -ForegroundColor Cyan
            if (-not (Invoke-ApplyMysqlLeastPrivilegeGrants $composeFileArgs "run" $activeRootPw $grantExtraArgs)) {
                Write-Host "[FEHLER] Anlegen der Least-Privilege-Benutzer über cli/generate_db_grants.php fehlgeschlagen." -ForegroundColor Red
                exit 1
            }
            $migOk = & {
                $ErrorActionPreference = "Continue"
                docker compose @composeFileArgs exec -T -e "MYSQL_PWD=$dbMigPass" db mysql -u $dbMigUser -e "SELECT 1;" 2>&1 | Out-Null
                return ($LASTEXITCODE -eq 0)
            }
            if (-not $migOk) {
                Write-Host "[FEHLER] Anmeldung des Migrations-Users '$dbMigUser' nach Provisionierung fehlgeschlagen." -ForegroundColor Red
                exit 1
            }
            $lpApplied = $true
            Write-Host "[OK] Least-Privilege-Datenbankbenutzer erfolgreich angelegt." -ForegroundColor Green
        } else {
            $migAlreadyOk = & {
                $ErrorActionPreference = "Continue"
                docker compose @composeFileArgs exec -T -e "MYSQL_PWD=$dbMigPass" db mysql -u $dbMigUser -e "SELECT 1;" 2>&1 | Out-Null
                return ($LASTEXITCODE -eq 0)
            }
            if ($migAlreadyOk) {
                Write-Host "[INFO] Migrations-User '$dbMigUser' ist bereits aktiv (ohne Root-Abgleich)." -ForegroundColor Yellow
            } else {
                Write-Host "[FEHLER] DB_MIGRATION_USERNAME='$dbMigUser' ist gesetzt, konnte aber ohne gültiges DB_ROOT_PASSWORD nicht angelegt werden." -ForegroundColor Red
                exit 1
            }
        }
    }

    # Web-App, Worker (und ggf. Mailpit) starten
    & {
        $ErrorActionPreference = "Continue"
        docker compose @composeFileArgs up -d
    }
    if ($LASTEXITCODE -ne 0) {
        Write-Host ""
        Write-Host "[FEHLER] Fehler beim Ausführen von 'docker compose up' (Exit-Code: $LASTEXITCODE)!" -ForegroundColor Red
        exit 1
    }
} else {
    # Externe Datenbank: Container bauen und starten
    & {
        $ErrorActionPreference = "Continue"
        docker compose @composeFileArgs up -d --build
    }
    if ($LASTEXITCODE -ne 0) {
        Write-Host ""
        Write-Host "[FEHLER] Fehler beim Ausführen von 'docker compose up' (Exit-Code: $LASTEXITCODE)!" -ForegroundColor Red
        exit 1
    }
}

# Warten, bis Migrationen & Apache im App-Container stabil laufen
if (-not (Wait-ForAppReady $composeFileArgs)) {
    exit 1
}

# Least-Privilege Pass 2: Tabellen-Grants & Audit-Trail-Härtung nach Migrationen finalisieren
if ($lpApplied -and (-not [string]::IsNullOrWhiteSpace($activeRootPw))) {
    Write-Host "Finalisiere Tabellen-Grants & Audit-Trail-Härtung (audit_logs strikt Append-Only)..." -ForegroundColor Cyan
    if (-not (Invoke-ApplyMysqlLeastPrivilegeGrants $composeFileArgs "exec" $activeRootPw $grantExtraArgs)) {
        Write-Host "[FEHLER] Finalisierung der Least-Privilege-Tabellen-Grants fehlgeschlagen." -ForegroundColor Red
        exit 1
    }
    if ($hasLpAuditor) {
        $audOk = & {
            $ErrorActionPreference = "Continue"
            docker compose @composeFileArgs exec -T -e "MYSQL_PWD=$dbAudPass" db mysql -u $dbAudUser $dbName -e "SELECT COUNT(*) FROM audit_logs;" 2>&1 | Out-Null
            return ($LASTEXITCODE -eq 0)
        }
        if (-not $audOk) {
            Write-Host "[WARN] Revisor-Lesezugriff für '$dbAudUser' auf audit_logs konnte nicht bestätigt werden." -ForegroundColor Yellow
        }
    }
    Write-Host "[OK] Least-Privilege-Rechte aktiv (Runtime ohne DDL, audit_logs Append-Only)." -ForegroundColor Green
} elseif (($dbChoice -eq "1") -and $hasLpAuditor -and (-not [string]::IsNullOrWhiteSpace($activeRootPw))) {
    Write-Host "Provisioniere Read-Only Revisor-User '$dbAudUser' auf audit_logs..." -ForegroundColor Cyan
    $safeDb = $dbName.Replace('`', '``')
    $safeAudUser = ConvertTo-MysqlLiteral $dbAudUser
    $safeAudPw = ConvertTo-MysqlLiteral $dbAudPass
    $audSql = "CREATE USER IF NOT EXISTS '$safeAudUser'@'%' IDENTIFIED BY '$safeAudPw'; ALTER USER '$safeAudUser'@'%' IDENTIFIED BY '$safeAudPw'; REVOKE ALL PRIVILEGES, GRANT OPTION FROM '$safeAudUser'@'%'; GRANT SELECT ON ``$safeDb``.``audit_logs`` TO '$safeAudUser'@'%'; FLUSH PRIVILEGES;"
    $audCreated = & {
        $ErrorActionPreference = "Continue"
        $audSql | docker compose @composeFileArgs exec -T -e "MYSQL_PWD=$activeRootPw" db mysql -u root 2>&1 | Out-Null
        return ($LASTEXITCODE -eq 0)
    }
    if ($audCreated) {
        Write-Host "[OK] Revisor-User '$dbAudUser' erfolgreich eingerichtet." -ForegroundColor Green
    } else {
        Write-Host "[WARN] Revisor-User '$dbAudUser' konnte nicht automatisch eingerichtet werden." -ForegroundColor Yellow
    }
}

# Idempotentes Seeding explizit mit gewählter Initialsprache sicherstellen (erst nach erfolgreicher Migration)
$seedOutputLines = @()
$autoSeedVal = Get-EnvVar "AUTO_SEED" "true"
if ($autoSeedVal -eq "true") {
    $seedFlag = if ((Get-EnvVar "SEED_TEST_DATA" "false") -eq "true") { "--with-test-data" } else { "--core-only" }
    Write-Host "Synchronisiere Stammdaten & Initialsprache (--locale=$AppLocale)..." -ForegroundColor Cyan
    $seedOutputLines = & {
        $ErrorActionPreference = "Continue"
        docker compose @composeFileArgs exec -T app php cli/seed.php $seedFlag "--locale=$AppLocale" 2>&1
    }
    if ($LASTEXITCODE -ne 0) {
        Write-Host "[WARN] Stammdaten-Seeding meldete einen Fehler. Prüfe Details via '$composeCmdHint exec app php cli/seed.php $seedFlag --locale=$AppLocale'." -ForegroundColor Yellow
    }
}

$appP = Get-EnvVar "APP_PORT" "8080"
$mailP = Get-EnvVar "MAILPIT_UI_PORT" "8025"
$dbP = Get-EnvVar "DB_EXTERNAL_PORT" "3306"

Write-Host ""
Write-Host "==================================================" -ForegroundColor Green
Write-Host "[OK] ServiceAnker erfolgreich gestartet!" -ForegroundColor Green
Write-Host "==================================================" -ForegroundColor Green
Write-Host "Web-App:        http://localhost:$appP"
Write-Host "Sprache:        $AppLocale"

if ($isDev) {
    Write-Host "Mailpit:        http://localhost:$mailP"
    Write-Host "MySQL (extern): localhost:$dbP (DB: $dbName, User: $dbUser)"
    Write-Host "Modus:          Entwicklung (Debug aktiv, Dev-Tools online)"
} else {
    Write-Host "Modus:          Produktivbetrieb (gehärtet: read-only, 127.0.0.1:$appP, display_errors=Off)"
    Write-Host "Dev-Tools:      Deaktiviert (Mailpit offline)"
    Write-Host "MySQL:          Nur intern im Docker-Netzwerk (nicht am Host veröffentlicht)"
}

if ($lpApplied) {
    if ($hasLpAuditor) {
        Write-Host "DB-Härtung:     Stufe C (Least-Privilege + Revisor: $dbUser / $dbMigUser / $dbAudUser)"
    } else {
        Write-Host "DB-Härtung:     Stufe B (Least-Privilege: $dbUser / $dbMigUser)"
    }
}

$initialAdminPasswords = Get-InitialAdminPasswords $composeFileArgs $seedOutputLines
if ($initialAdminPasswords -and $initialAdminPasswords.Count -gt 0) {
    $outputRedirected = $false
    try { $outputRedirected = [Console]::IsOutputRedirected } catch { $outputRedirected = $false }
    $isInteractiveStdout = (-not $outputRedirected) -and [string]::IsNullOrWhiteSpace($env:CI) -and [string]::IsNullOrWhiteSpace($env:GITHUB_ACTIONS)

    Write-Host ""
    if ($isInteractiveStdout) {
        Write-Host "[KEY] Initial-Zugangsdaten (Erstinstallation - bitte sicher ablegen):" -ForegroundColor Yellow
        foreach ($pwLine in $initialAdminPasswords) {
            if (-not [string]::IsNullOrWhiteSpace($pwLine)) {
                Write-Host "   - $pwLine" -ForegroundColor Yellow
            }
        }
        Write-Host "   [INFO] Passwortwechsel beim ersten Login erzwungen; nicht im Installationsbericht gespeichert." -ForegroundColor Gray
    } else {
        Write-Host "[KEY] Initial-Zugangsdaten (Erstinstallation):" -ForegroundColor Yellow
        Write-Host "   - Aus Sicherheitsgründen nicht in nicht-interaktiven/CI-Logs ausgegeben." -ForegroundColor Yellow
        Write-Host "   - Abruf im Terminal: $composeCmdHint logs app | Select-String -Pattern 'Initialpasswort|initial password'" -ForegroundColor Yellow
    }
}

Write-Host ""
Write-Host "Erstelle automatischen Installationsbericht..." -ForegroundColor Cyan
$reportOk = & {
    $ErrorActionPreference = "Continue"
    docker compose @composeFileArgs exec -T app php cli/generate_install_report.php --type=docker --quiet 2>&1 | Out-Null
    return ($LASTEXITCODE -eq 0)
}
if ($reportOk -and (-not $isDev) -and (Test-Path "docker-compose.prod.yml")) {
    New-Item -ItemType Directory -Force -Path "storage\install" | Out-Null
    & {
        $ErrorActionPreference = "Continue"
        docker compose @composeFileArgs cp app:/var/www/html/storage/install/installation_report.md storage/install/installation_report.md 2>&1 | Out-Null
        docker compose @composeFileArgs cp app:/var/www/html/storage/install/installation_report.json storage/install/installation_report.json 2>&1 | Out-Null
    }
}
if (Test-Path "storage\install\installation_report.md") {
    Write-Host "[OK] Installationsbericht abgelegt unter:" -ForegroundColor Green
    Write-Host "   - storage/install/installation_report.md"
    Write-Host "   - storage/install/installation_report.json"
}
Write-Host "=================================================="
