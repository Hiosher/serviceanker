# ServiceAnker - Zero-Touch Deployment & Setup (Windows / PowerShell)
$ErrorActionPreference = "Stop"
Set-Location $PSScriptRoot

$EnvFile = ".env"
$EnvExample = ".env.example"
$script:DeployLang = "de"

function Normalize-Locale($raw) {
    if ([string]::IsNullOrWhiteSpace($raw)) {
        return "de"
    }
    $clean = $raw.Trim().ToLowerInvariant()
    if ($clean -eq "2" -or $clean -eq "en" -or $clean -eq "english" -or $clean.StartsWith("en-") -or $clean.StartsWith("en_")) {
        return "en"
    }
    return "de"
}

function T([string]$De, [string]$En) {
    if ($script:DeployLang -eq "en") {
        return $En
    }
    return $De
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

function Get-DefaultLocale {
    $envPath = Join-Path $PSScriptRoot $EnvFile
    if (Test-Path $envPath) {
        $existingLocale = Get-EnvVar "APP_LOCALE" ""
        if (-not [string]::IsNullOrWhiteSpace($existingLocale)) {
            return (Normalize-Locale $existingLocale)
        }
    }
    try {
        $uiLang = [System.Globalization.CultureInfo]::CurrentUICulture.TwoLetterISOLanguageName.ToLowerInvariant()
        if ($uiLang -eq "en") {
            return "en"
        }
    } catch {
        # Fallback auf Standard-Locale
    }
    return "de"
}

# CLI-Argumente in beliebiger Reihenfolge parsen (--lang/--locale/-Lang/-Locale, --bare-metal/-b/--iis)
$cliLocale = ""
$bareMetalMode = $false
$bareMetalExtraArgs = @()

for ($idx = 0; $idx -lt $args.Count; $idx++) {
    $arg = [string]$args[$idx]
    $argLower = $arg.ToLowerInvariant()
    if ($argLower -in @("--bare-metal", "-b", "--iis", "-baremetal", "-iis")) {
        $bareMetalMode = $true
    } elseif ($argLower.StartsWith("--lang=")) {
        $cliLocale = $arg.Substring(7)
    } elseif ($argLower.StartsWith("--locale=")) {
        $cliLocale = $arg.Substring(9)
    } elseif ($argLower -in @("--lang", "--locale", "-lang", "-locale")) {
        if (($idx + 1) -lt $args.Count) {
            $idx++
            $cliLocale = [string]$args[$idx]
        }
    } else {
        $bareMetalExtraArgs += $arg
    }
}

Write-Host "==================================================" -ForegroundColor Cyan
Write-Host "ServiceAnker - Zero-Touch Deployment (Windows)" -ForegroundColor Cyan
Write-Host "==================================================" -ForegroundColor Cyan

# Sprache zu Beginn festlegen (CLI > APP_LOCALE-Env > interaktive Auswahl > .env / Windows-UI-Sprache)
$inputRedirected = $false
try { $inputRedirected = [Console]::IsInputRedirected } catch { $inputRedirected = $false }

if (-not [string]::IsNullOrWhiteSpace($cliLocale)) {
    $script:DeployLang = Normalize-Locale $cliLocale
    Write-Host (T "Sprache per Parameter gewählt: Deutsch (de)" "Language selected via CLI option: English (en)") -ForegroundColor Cyan
} elseif (-not [string]::IsNullOrWhiteSpace($env:APP_LOCALE)) {
    $script:DeployLang = Normalize-Locale $env:APP_LOCALE
    Write-Host (T "Sprache aus Umgebungsvariable übernommen: Deutsch (APP_LOCALE=de)" "Language loaded from environment variable: English (APP_LOCALE=en)") -ForegroundColor Cyan
} elseif (-not $inputRedirected) {
    $defaultLocale = Get-DefaultLocale
    $defaultLangChoice = if ($defaultLocale -eq "en") { "2" } else { "1" }
    Write-Host ""
    Write-Host "Sprache / Language:" -ForegroundColor Cyan
    Write-Host "   [1] Deutsch (de)"
    Write-Host "   [2] English (en)"
    $langChoice = Read-Host "Auswahl / Choice [1/2, de/en] (Standard/Default: $defaultLangChoice)"
    if ([string]::IsNullOrWhiteSpace($langChoice)) { $langChoice = $defaultLangChoice }
    $script:DeployLang = Normalize-Locale $langChoice
} else {
    $script:DeployLang = Get-DefaultLocale
    Write-Host (T "Nicht-interaktiver Modus: Sprache Deutsch (de) gewählt." "Non-interactive mode: Language English (en) selected.") -ForegroundColor Cyan
}

$AppLocale = $script:DeployLang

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
        Write-Host (T "[FEHLER] 'php.exe' wurde weder im PATH noch unter C:\Program Files\PHP\ gefunden!" "[ERROR] 'php.exe' was not found in PATH or under C:\Program Files\PHP\!") -ForegroundColor Red
        Write-Host (T "   Bitte installiere PHP 8.4 (Non-Thread-Safe x64 für Windows) und binde das Verzeichnis in den System-PATH ein." "   Please install PHP 8.4 (Non-Thread-Safe x64 for Windows) and add the directory to the system PATH.") -ForegroundColor Yellow
        exit 1
    }

    Write-Host (T "[IIS/FastCGI] Starte nativen Windows Server / IIS Setup-Assistenten mit '$phpBin'..." "[IIS/FastCGI] Launching native Windows Server / IIS setup wizard with '$phpBin'...") -ForegroundColor Cyan
    $wizardArgs = @("cli/setup_baremetal.php", "--iis", "--locale=$AppLocale") + $ExtraArgs
    & $phpBin @wizardArgs
    if ($LASTEXITCODE -ne 0) {
        exit $LASTEXITCODE
    }

    $iisScript  = Join-Path $PSScriptRoot "storage\install\serviceanker-iis-setup.ps1"
    $taskScript = Join-Path $PSScriptRoot "storage\install\serviceanker-windows-worker-tasks.ps1"

    if ((Test-Path $iisScript) -and -not ($ExtraArgs -contains "--check") -and -not ($ExtraArgs -contains "--generate-only")) {
        Write-Host ""
        $applyPrompt = T "Sollen IIS-Website, FastCGI-Pool & Geplante Worker-Aufgaben jetzt direkt eingerichtet werden (erfordert Administratorrechte)? [j/N]" "Configure IIS website, FastCGI pool & Scheduled Worker Tasks now (requires administrator privileges)? [y/N]"
        $applyNow = Read-Host $applyPrompt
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
if ($bareMetalMode) {
    Invoke-NativeWindowsIisSetup $bareMetalExtraArgs
}

# 0. Bereitstellungs-Architektur wählen (Docker vs. Native Windows Server IIS + FastCGI)
Write-Host ""
Write-Host (T "[0/4] Bereitstellungs-Architektur wählen:" "[0/4] Select deployment architecture:") -ForegroundColor Cyan
Write-Host (T "   [1] Docker Compose Deployment (Container-Stack via Docker Desktop) [Standard]" "   [1] Docker Compose Deployment (Container stack via Docker Desktop) [Default]")
Write-Host (T "   [2] Native Windows Server Installation mit IIS 10+ & PHP-FastCGI (Guided Wizard ohne Docker)" "   [2] Native Windows Server installation with IIS 10+ & PHP-FastCGI (Guided wizard without Docker)")
$archChoice = Read-Host (T "Deine Auswahl [1/2] (Standard: 1)" "Your choice [1/2] (Default: 1)")
if ([string]::IsNullOrWhiteSpace($archChoice)) { $archChoice = "1" }

if ($archChoice -eq "2") {
    Invoke-NativeWindowsIisSetup @()
}

function Protect-EnvFileAcl([string]$Path) {
    if (-not (Test-Path $Path)) { return }
    # Locale-unabhängige Windows-Well-Known-SIDs (SYSTEM & Builtin Administrators, SA-H21)
    & icacls.exe $Path /inheritance:r /grant:r "*S-1-5-18:(F)" "*S-1-5-32-544:(F)" /C /Q 2>&1 | Out-Null
}

function Invoke-DockerMysql([string[]]$ComposeArgs, [string]$Password, [string[]]$MysqlArgs, [string]$StdInPayload = $null) {
    # Passwort ausschließlich über Prozess-Environment weiterreichen, niemals als Wert in argv (SA-H20)
    $prevPwd = $env:MYSQL_PWD
    try {
        $env:MYSQL_PWD = $Password
        $ErrorActionPreference = "Continue"
        if ($null -ne $StdInPayload) {
            $StdInPayload | docker compose @ComposeArgs exec -T -e MYSQL_PWD db mysql @MysqlArgs 2>&1 | Out-Null
        } else {
            docker compose @ComposeArgs exec -T -e MYSQL_PWD db mysql @MysqlArgs 2>&1 | Out-Null
        }
        return ($LASTEXITCODE -eq 0)
    } finally {
        if ($null -eq $prevPwd) {
            Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue
        } else {
            $env:MYSQL_PWD = $prevPwd
        }
    }
}

# 1. Sicherstellen, dass .env existiert
if (-not (Test-Path $EnvFile)) {
    if (Test-Path $EnvExample) {
        Write-Host (T "[INFO] Erstelle .env aus .env.example..." "[INFO] Creating .env from .env.example...") -ForegroundColor Yellow
        # SA-AUD-L09: Zieldatei erst leer anlegen, ACL härten und danach Inhalt schreiben
        New-Item -ItemType File -Path $EnvFile -Force | Out-Null
        Protect-EnvFileAcl $EnvFile
        Set-Content -Path $EnvFile -Value (Get-Content -Path $EnvExample -Raw) -NoNewline -Encoding UTF8
        Protect-EnvFileAcl $EnvFile
    } else {
        Write-Error (T "Weder .env noch .env.example gefunden!" "Neither .env nor .env.example was found!")
        exit 1
    }
} else {
    Protect-EnvFileAcl $EnvFile
}

# Gewählte Sprache direkt in .env sichern
Set-EnvVar "APP_LOCALE" $AppLocale
Set-EnvVar "APP_FALLBACK_LOCALE" "de"
Write-Host (T "-> Sprache konfiguriert: APP_LOCALE=$AppLocale, APP_FALLBACK_LOCALE=de" "-> Language configured: APP_LOCALE=$AppLocale, APP_FALLBACK_LOCALE=de") -ForegroundColor Green

$CurrentAppKey = Get-EnvVar "APP_KEY" ""
if ([string]::IsNullOrWhiteSpace($CurrentAppKey)) {
    Write-Host (T "[KEY] Generiere sicheren APP_KEY für AES-256-GCM..." "[KEY] Generating secure APP_KEY for AES-256-GCM...") -ForegroundColor Cyan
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
        Write-Host (T "[WARN] Port-Konflikt: Port $currPort ($label) ist auf dem Host bereits belegt!" "[WARN] Port conflict: Port $currPort ($label) is already in use on the host!") -ForegroundColor Yellow
        Write-Host (T "   [1] Vorgeschlagenen freien Port verwenden: $suggested" "   [1] Use suggested free port: $suggested")
        Write-Host (T "   [2] Anderen Port manuell eingeben" "   [2] Enter another port manually")
        Write-Host (T "   [3] Deployment abbrechen" "   [3] Abort deployment")
        $choice = Read-Host (T "Auswahl [1/2/3] (Standard: 1)" "Choice [1/2/3] (Default: 1)")
        if ([string]::IsNullOrWhiteSpace($choice)) { $choice = "1" }

        switch ($choice) {
            "1" {
                Write-Host (T "   Setze $varName=$suggested" "   Setting $varName=$suggested") -ForegroundColor Green
                Set-EnvVar $varName $suggested
            }
            "2" {
                $custom = Read-Host (T "Bitte gewünschten Port eingeben (1-65535)" "Please enter desired port (1-65535)")
                while (($custom -notmatch '^\d+$') -or ([int]$custom -lt 1) -or ([int]$custom -gt 65535) -or (Test-PortInUse ([int]$custom))) {
                    if (($custom -notmatch '^\d+$') -or ([int]$custom -lt 1) -or ([int]$custom -gt 65535)) {
                        Write-Host (T "[FEHLER] Ungültige Portnummer! Bitte eine Zahl zwischen 1 und 65535 eingeben." "[ERROR] Invalid port number! Please enter a number between 1 and 65535.") -ForegroundColor Red
                    } else {
                        Write-Host (T "[FEHLER] Port $custom ist ebenfalls belegt!" "[ERROR] Port $custom is also in use!") -ForegroundColor Red
                    }
                    $custom = Read-Host (T "Bitte einen anderen Port eingeben (1-65535)" "Please enter another port (1-65535)")
                }
                Write-Host (T "   Setze $varName=$custom" "   Setting $varName=$custom") -ForegroundColor Green
                Set-EnvVar $varName $custom
            }
            default {
                Write-Host (T "[ABBRUCH] Deployment durch Benutzer abgebrochen." "[ABORT] Deployment aborted by user.") -ForegroundColor Red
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
        $sec1 = Read-Host (T "Neues DB-Passwort eingeben" "Enter new DB password") -AsSecureString
        $newPw = [System.Net.NetworkCredential]::new("", $sec1).Password
        $sec2 = Read-Host (T "Passwort bestätigen" "Confirm password") -AsSecureString
        $confirmPw = [System.Net.NetworkCredential]::new("", $sec2).Password

        if ([string]::IsNullOrWhiteSpace($newPw)) {
            Write-Host (T "[WARN] Passwort darf nicht leer sein! Bitte erneut versuchen." "[WARN] Password cannot be empty! Please try again.") -ForegroundColor Yellow
        } elseif ($newPw -eq "secret_password") {
            Write-Host (T "[WARN] Das Standard-Passwort 'secret_password' darf im Produktivbetrieb nicht verwendet werden!" "[WARN] The default password 'secret_password' must not be used in production!") -ForegroundColor Yellow
        } elseif ($newPw -ne $confirmPw) {
            Write-Host (T "[FEHLER] Passwörter stimmen nicht überein! Bitte erneut versuchen." "[ERROR] Passwords do not match! Please try again.") -ForegroundColor Red
        } else {
            $script:PasswordChanged = $true
            $script:NewDbPassword = $newPw
            # Unabhängiges kryptografisches Root-Passwort erzeugen statt deterministischer Ableitung (LOW-10)
            $script:NewRootPassword = New-RandomHexSecret 24
            Set-EnvVar "DB_PASSWORD" $newPw
            Set-EnvVar "DB_ROOT_PASSWORD" $script:NewRootPassword
            Write-Host (T "[OK] Datenbank-Passwort und unabhängiges Root-Passwort in .env aktualisiert." "[OK] Database password and independent root password updated in .env.") -ForegroundColor Green
            break
        }
    }
}

# ---------------------------------------------------------
# SCHRITT 1: Einsatzmodus wählen
# ---------------------------------------------------------
Write-Host ""
Write-Host (T "[1/4] Einsatzmodus wählen:" "[1/4] Select deployment mode:") -ForegroundColor Cyan
Write-Host (T "   [1] Produktivbetrieb (Standard - gehärtet, ohne Dev-Tools)" "   [1] Production mode (Default - hardened, no dev tools)")
Write-Host (T "   [2] Entwicklungsumgebung (inkl. Mailpit & Debugging)" "   [2] Development mode (includes Mailpit & debugging)")
$modeChoice = Read-Host (T "Auswahl [1/2] (Standard: 1)" "Choice [1/2] (Default: 1)")
if ([string]::IsNullOrWhiteSpace($modeChoice)) { $modeChoice = "1" }

$isDev = $false
if ($modeChoice -eq "2") {
    Write-Host (T "   Entwicklungsmodus aktiviert." "   Development mode enabled.") -ForegroundColor Green
    Set-EnvVar "APP_ENV" "local"
    Set-EnvVar "APP_DEBUG" "true"
    Set-EnvVar "DISPLAY_ERRORS" "On"
    Set-EnvVar "COMPOSE_PROFILES" "dev"
    $isDev = $true
} else {
    Write-Host (T "   Produktivbetrieb aktiviert (gehärtet, Dev-Tools deaktiviert)." "   Production mode enabled (hardened, dev tools disabled).") -ForegroundColor Green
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
Write-Host (T "[1b] Seeding-Umfang für Erstinstallation wählen:" "[1b] Select seeding scope for initial setup:") -ForegroundColor Cyan
Write-Host (T "   [1] Nur Basis: 6 ITIL-Standardrollen, Standardberechtigungen & Admin-Konto (Empfohlen für Produktion)" "   [1] Core only: 6 standard ITIL roles, default permissions & admin accounts (Recommended for production)")
Write-Host (T "   [2] Zusätzliche Testdaten einspielen (Demo-Tickets, Test-Accounts aller Rollen, CMDB, KEDB & IRM)" "   [2] Include demo/test data (sample tickets, test accounts for all roles, CMDB, KEDB & IRM)")
$defaultSeed = if ($isDev) { "2" } else { "1" }
$seedChoice = Read-Host (T "Auswahl [1/2] (Standard: $defaultSeed)" "Choice [1/2] (Default: $defaultSeed)")
if ([string]::IsNullOrWhiteSpace($seedChoice)) { $seedChoice = $defaultSeed }

if ($seedChoice -eq "2") {
    Write-Host (T "-> Zusätzliche Testdaten werden bereitgestellt (SEED_TEST_DATA=true)." "-> Demo/test data will be seeded (SEED_TEST_DATA=true).") -ForegroundColor Green
    Set-EnvVar "SEED_TEST_DATA" "true"
} else {
    Write-Host (T "-> Nur Basis-Seeding (Standardrollen, Berechtigungen & Admin-Konto) aktiviert (SEED_TEST_DATA=false)." "-> Core-only seeding (standard roles, permissions & admin accounts) enabled (SEED_TEST_DATA=false).") -ForegroundColor Green
    Set-EnvVar "SEED_TEST_DATA" "false"
}

# ---------------------------------------------------------
# SCHRITT 2: Ports prüfen
# ---------------------------------------------------------
Write-Host ""
Write-Host (T "[2/4] Prüfe Host-Ports..." "[2/4] Checking host ports...") -ForegroundColor Cyan
Check-Port "APP_PORT" (T "Web-App" "Web App") 8080

if ($isDev) {
    Check-Port "DB_EXTERNAL_PORT" (T "MySQL extern" "MySQL external") 3306
    Check-Port "MAILPIT_UI_PORT" "Mailpit Web-UI" 8025
    Check-Port "MAILPIT_SMTP_PORT" "Mailpit SMTP" 1025
} else {
    Set-EnvVar "DB_BIND_IP" "127.0.0.1"
    if (-not (Test-Path "docker-compose.prod.yml")) {
        Check-Port "DB_EXTERNAL_PORT" (T "MySQL lokal (127.0.0.1)" "MySQL local (127.0.0.1)") 3306
    }
}
Write-Host (T "[OK] Alle benötigten Ports sind frei und vorkonfiguriert." "[OK] All required ports are available and preconfigured.") -ForegroundColor Green

# ---------------------------------------------------------
# SCHRITT 3: Datenbank-Konfiguration (Lokal vs. Extern)
# ---------------------------------------------------------
Write-Host ""
Write-Host "====================================================================" -ForegroundColor Cyan
Write-Host (T "               Datenbank-Konfiguration für ServiceAnker" "               Database Configuration for ServiceAnker") -ForegroundColor Cyan
Write-Host "====================================================================" -ForegroundColor Cyan
Write-Host (T " [1] Integrierte Docker-Datenbank (MySQL 8.4) verwenden [Standard]" " [1] Use integrated Docker database (MySQL 8.4) [Default]")
Write-Host (T " [2] Externe Unternehmens-Datenbank anbinden (MS-SQL, PostgreSQL, MySQL)" " [2] Connect external enterprise database (MS SQL, PostgreSQL, MySQL)")
Write-Host "--------------------------------------------------------------------"

$dbChoice = Read-Host (T "Deine Auswahl [1/2] (Standard: 1)" "Your choice [1/2] (Default: 1)")
if ([string]::IsNullOrWhiteSpace($dbChoice)) { $dbChoice = "1" }

if ($dbChoice -eq "2") {
    Write-Host ""
    Write-Host (T "Wähle das Datenbanksystem:" "Select database system:")
    Write-Host " [1] Microsoft SQL Server (T-SQL / sqlsrv)"
    Write-Host " [2] PostgreSQL"
    Write-Host (T " [3] Externes MySQL / MariaDB" " [3] External MySQL / MariaDB")

    $rdbmsChoice = Read-Host (T "Auswahl [1/2/3] (Standard: 1)" "Choice [1/2/3] (Default: 1)")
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

    $extHost = Read-Host (T "Host / IP-Adresse" "Host / IP address")
    $extPort = Read-Host "Port [$defPort]"
    if ([string]::IsNullOrWhiteSpace($extPort)) { $extPort = $defPort }
    $extDb = Read-Host (T "Datenbankname [serviceanker]" "Database name [serviceanker]")
    if ([string]::IsNullOrWhiteSpace($extDb)) { $extDb = "serviceanker" }
    $extUser = Read-Host (T "Benutzername" "Username")
    $extPass = Read-Host (T "Passwort" "Password") -AsSecureString
    $bstr = [System.Runtime.InteropServices.Marshal]::SecureStringToBSTR($extPass)
    try {
        $extPassPlain = [System.Runtime.InteropServices.Marshal]::PtrToStringAuto($bstr)
    } finally {
        [System.Runtime.InteropServices.Marshal]::ZeroFreeBSTR($bstr)
    }

    Set-EnvVar "DB_HOST" $extHost
    Set-EnvVar "DB_PORT" $extPort
    Set-EnvVar "DB_DATABASE" $extDb
    Set-EnvVar "DB_USERNAME" $extUser
    Set-EnvVar "DB_PASSWORD" $extPassPlain

    if ($targetDriver -eq "sqlsrv") {
        Write-Host ""
        Write-Host (T "[INFO] Der Microsoft ODBC Driver 18 (msodbcsql18) ist proprietaer und im Standard-Docker-Image deaktiviert." "[INFO] Microsoft ODBC Driver 18 (msodbcsql18) is proprietary and disabled in the standard Docker image.") -ForegroundColor Yellow
        Write-Host (T "       Lizenzbedingungen: https://learn.microsoft.com/sql/connect/odbc/linux-mac/installing-the-microsoft-odbc-driver-for-sql-server" "       License terms: https://learn.microsoft.com/sql/connect/odbc/linux-mac/installing-the-microsoft-odbc-driver-for-sql-server") -ForegroundColor Gray
        $acceptMssqlEula = Read-Host (T "Microsoft ODBC EULA akzeptieren und Treiber im Docker-Build installieren? [j/N]" "Accept Microsoft ODBC EULA and install driver in Docker build? [y/N]")
        if ($acceptMssqlEula -match "^[jJyY]") {
            Set-EnvVar "INSTALL_MSSQL" "true"
            Set-EnvVar "ACCEPT_MSSQL_EULA" "Y"
        } else {
            Set-EnvVar "INSTALL_MSSQL" "false"
            Set-EnvVar "ACCEPT_MSSQL_EULA" "N"
            Write-Host (T "[FEHLER] Ohne Zustimmung zur Microsoft ODBC EULA kann der sqlsrv-Treiber im Docker-Container nicht installiert werden." "[ERROR] Without accepting the Microsoft ODBC EULA, the sqlsrv driver cannot be installed in the Docker container.") -ForegroundColor Red
            exit 1
        }

        $trustCert = Read-Host (T "Server-Zertifikat ungeprueft vertrauen (nur fuer Self-Signed / interne CA)? [j/N]" "Trust server certificate without CA verification (Self-Signed / internal CA only)? [y/N]")
        if ($trustCert -match "^[jJyY]") {
            Set-EnvVar "DB_TRUST_SERVER_CERTIFICATE" "true"
        } else {
            Set-EnvVar "DB_TRUST_SERVER_CERTIFICATE" "false"
        }
        Set-EnvVar "DB_ENCRYPT" "true"
    } elseif ($targetDriver -eq "pgsql") {
        Set-EnvVar "INSTALL_MSSQL" "false"
        Set-EnvVar "ACCEPT_MSSQL_EULA" "N"
        Set-EnvVar "DB_SSL_MODE" "require"
    } else {
        Set-EnvVar "INSTALL_MSSQL" "false"
        Set-EnvVar "ACCEPT_MSSQL_EULA" "N"
    }

    if ($isDev) {
        Set-EnvVar "COMPOSE_PROFILES" "dev"
    } else {
        Set-EnvVar "COMPOSE_PROFILES" ""
    }
    Write-Host (T "[OK] Externe Unternehmens-Datenbank ($targetDriver) erfolgreich konfiguriert." "[OK] External enterprise database ($targetDriver) configured successfully.") -ForegroundColor Green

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
            Write-Host (T "[WARN] Sicherheitshinweis: Im Produktivbetrieb MUSS ein individuelles Kennwort gesetzt werden!" "[WARN] Security notice: Production mode REQUIRES a custom database password!") -ForegroundColor Yellow
            Prompt-NewPassword
        } else {
            Write-Host (T "Aktuelles DB-Passwort ist bereits gesetzt." "Current DB password is already configured.")
            Write-Host (T "   [1] Bestehendes Passwort beibehalten (Standard)" "   [1] Keep existing password (Default)")
            Write-Host (T "   [2] Neues Passwort vergeben" "   [2] Set a new password")
            $pwChoice = Read-Host (T "Auswahl [1/2] (Standard: 1)" "Choice [1/2] (Default: 1)")
            if ($pwChoice -eq "2") {
                Prompt-NewPassword
            } else {
                Write-Host (T "   Bestehendes Passwort wird beibehalten." "   Keeping existing password.")
            }
        }
    } else {
        Write-Host (T "Möchtest du das Datenbank-Passwort ändern? (Aktuell: '$currPw')" "Do you want to change the database password? (Current: '$currPw')")
        Write-Host (T "   [1] Mit Vorgabe fortfahren (Standard)" "   [1] Continue with current password (Default)")
        Write-Host (T "   [2] Neues Passwort vergeben" "   [2] Set a new password")
        $pwChoice = Read-Host (T "Auswahl [1/2] (Standard: 1)" "Choice [1/2] (Default: 1)")

        if ($pwChoice -eq "2") {
            Prompt-NewPassword
        } else {
            Write-Host (T "   Vorgabe-Passwort wird beibehalten." "   Keeping current password.")
        }
    }
}

# ---------------------------------------------------------
# SCHRITT 4: Docker Compose starten
# ---------------------------------------------------------
Write-Host ""
Write-Host (T "[4/4] Prüfe Docker und starte Container mit Docker Compose..." "[4/4] Checking Docker and starting containers with Docker Compose...") -ForegroundColor Cyan

# 4.1 Prüfen, ob docker im PATH vorhanden ist
if (-not (Get-Command "docker" -ErrorAction SilentlyContinue)) {
    Write-Host (T "[FEHLER] Befehl 'docker' wurde nicht gefunden!" "[ERROR] Command 'docker' was not found!") -ForegroundColor Red
    Write-Host (T "   Bitte installiere Docker Desktop (https://www.docker.com/products/docker-desktop/) oder nutze Option [2] für IIS & FastCGI." "   Please install Docker Desktop (https://www.docker.com/products/docker-desktop/) or use option [2] for IIS & FastCGI.") -ForegroundColor Yellow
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
    Write-Host (T "[FEHLER] Docker-Daemon läuft nicht!" "[ERROR] Docker daemon is not running!") -ForegroundColor Red
    Write-Host (T "   Bitte starte Docker Desktop und warte, bis der Dienst betriebsbereit ist." "   Please start Docker Desktop and wait until the service is ready.") -ForegroundColor Yellow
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
    Write-Host (T "Warte auf Datenbank-Bereitschaft (serviceanker_db)..." "Waiting for database readiness (serviceanker_db)...") -ForegroundColor Cyan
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
            if (Invoke-DockerMysql $ComposeArgs $cand @("-u", "root", "-e", "SELECT 1;")) {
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
    return (Invoke-DockerMysql $ComposeArgs $RootPw @("-u", "root") $sqlPayload)
}

function Wait-ForAppReady([string[]]$ComposeArgs) {
    Write-Host (T "Warte auf Start, Migrationen und Erreichbarkeit der Web-App (serviceanker_app)..." "Waiting for startup, migrations and availability of the web app (serviceanker_app)...") -ForegroundColor Cyan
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
            Write-Host (T "[FEHLER] Container 'serviceanker_app' wurde unerwartet beendet (Status: $state, Restarts: $restarts)." "[ERROR] Container 'serviceanker_app' exited unexpectedly (Status: $state, Restarts: $restarts).") -ForegroundColor Red
            Write-Host (T "Letzte Protokollausgaben (serviceanker_app):" "Recent log output (serviceanker_app):") -ForegroundColor Yellow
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
                Write-Host (T "[FEHLER] Web-App antwortet mit HTTP $httpCode auf /login." "[ERROR] Web app responded with HTTP $httpCode on /login.") -ForegroundColor Red
                Write-Host (T "Letzte Protokollausgaben (serviceanker_app):" "Recent log output (serviceanker_app):") -ForegroundColor Yellow
                & { $ErrorActionPreference = "Continue"; docker compose @ComposeArgs logs --tail=40 app }
                return $false
            }
        }
        Start-Sleep -Seconds 2
    }

    Write-Host ""
    Write-Host (T "[FEHLER] Web-App war innerhalb von 90 Sekunden nicht erreichbar." "[ERROR] Web app did not become reachable within 90 seconds.") -ForegroundColor Red
    Write-Host (T "Letzte Protokollausgaben (serviceanker_app):" "Recent log output (serviceanker_app):") -ForegroundColor Yellow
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
    Write-Host (T "Starte gehärteten Produktions-Stack (docker-compose.yml + docker-compose.prod.yml)..." "Starting hardened production stack (docker-compose.yml + docker-compose.prod.yml)...") -ForegroundColor Cyan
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
            Write-Host (T "[FEHLER] DB_MIGRATION_USERNAME='$dbMigUser' ist in .env gesetzt, aber DB_MIGRATION_PASSWORD fehlt oder ist ein Platzhalter." "[ERROR] DB_MIGRATION_USERNAME='$dbMigUser' is set in .env, but DB_MIGRATION_PASSWORD is missing or a placeholder.") -ForegroundColor Red
            exit 1
        }
        $hasLpMigrator = $true
    }
    if (-not [string]::IsNullOrWhiteSpace($dbAudUser)) {
        if (Test-IsPlaceholderSecret $dbAudPass) {
            Write-Host (T "[FEHLER] DB_AUDIT_READONLY_USERNAME='$dbAudUser' ist in .env gesetzt, aber DB_AUDIT_READONLY_PASSWORD fehlt oder ist ein Platzhalter." "[ERROR] DB_AUDIT_READONLY_USERNAME='$dbAudUser' is set in .env, but DB_AUDIT_READONLY_PASSWORD is missing or a placeholder.") -ForegroundColor Red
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
        Write-Host (T "[FEHLER] Fehler beim Bauen der Docker-Images (Exit-Code: $LASTEXITCODE)!" "[ERROR] Failed to build Docker images (Exit code: $LASTEXITCODE)!") -ForegroundColor Red
        exit 1
    }

    & {
        $ErrorActionPreference = "Continue"
        docker compose @composeFileArgs up -d db
    }
    if ($LASTEXITCODE -ne 0) {
        Write-Host (T "[FEHLER] Fehler beim Starten des Datenbank-Containers (Exit-Code: $LASTEXITCODE)!" "[ERROR] Failed to start database container (Exit code: $LASTEXITCODE)!") -ForegroundColor Red
        exit 1
    }

    if (-not (Wait-ForDbReady)) {
        Write-Host (T "[FEHLER] Datenbank-Container 'serviceanker_db' ist nicht bereit." "[ERROR] Database container 'serviceanker_db' is not ready.") -ForegroundColor Red
        & { $ErrorActionPreference = "Continue"; docker compose @composeFileArgs logs --tail=30 db }
        exit 1
    }

    $activeRootPw = Find-WorkingRootPassword $composeFileArgs @($dbRootPass, $script:OldRootPassword, $script:NewRootPassword, "root_secret", "$($script:OldDbPassword)_root")

    # Zugangsdaten gegen das MySQL-Volumen prüfen & bei Bedarf synchronisieren
    $needDbSync = $script:PasswordChanged
    if (-not $needDbSync) {
        $loginOk = Invoke-DockerMysql $composeFileArgs $dbPass @("-u", $dbUser, "-e", "SELECT 1;")
        if (-not $loginOk) { $needDbSync = $true }
    }

    if ($needDbSync) {
        if (-not [string]::IsNullOrWhiteSpace($activeRootPw)) {
            Write-Host (T "Synchronisiere Datenbank-Zugangsdaten im MySQL-Volumen..." "Synchronizing database credentials in MySQL volume...") -ForegroundColor Yellow
            $safeDb = $dbName.Replace('`', '``')
            $safeUser = ConvertTo-MysqlLiteral $dbUser
            $safePw = ConvertTo-MysqlLiteral $dbPass
            $safeRootPw = ConvertTo-MysqlLiteral $dbRootPass
            $syncSql = "CREATE DATABASE IF NOT EXISTS ``$safeDb`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE USER IF NOT EXISTS '$safeUser'@'%' IDENTIFIED BY '$safePw'; ALTER USER '$safeUser'@'%' IDENTIFIED BY '$safePw';"
            if (-not $hasLpMigrator) {
                $syncSql += " GRANT ALL PRIVILEGES ON ``$safeDb``.* TO '$safeUser'@'%';"
            }
            $syncSql += " ALTER USER 'root'@'%' IDENTIFIED BY '$safeRootPw'; ALTER USER 'root'@'localhost' IDENTIFIED BY '$safeRootPw'; FLUSH PRIVILEGES;"
            $syncOk = Invoke-DockerMysql $composeFileArgs $activeRootPw @("-u", "root") $syncSql
            if ($syncOk) {
                $activeRootPw = $dbRootPass
                Write-Host (T "[OK] Datenbank-Passwörter im MySQL-Volumen erfolgreich synchronisiert." "[OK] Database passwords successfully synchronized in MySQL volume.") -ForegroundColor Green
            } else {
                Write-Host (T "[FEHLER] Automatischer Passwort-Abgleich gegen das MySQL-Volumen fehlgeschlagen." "[ERROR] Automatic password synchronization against the MySQL volume failed.") -ForegroundColor Red
                exit 1
            }
        } else {
            Write-Host ""
            Write-Host (T "[FEHLER] Anmeldung an der integrierten MySQL-Datenbank fehlgeschlagen!" "[ERROR] Failed to authenticate against the integrated MySQL database!") -ForegroundColor Red
            Write-Host (T "   Ein bestehendes Docker-Volume (db_data) enthält andere Zugangsdaten als in .env." "   An existing Docker volume (db_data) contains different credentials than .env.") -ForegroundColor Yellow
            Write-Host (T "   Lösungswege:" "   Resolution options:") -ForegroundColor Yellow
            Write-Host (T "   - Für eine komplette Neuinstallation (löscht alte DB-Daten): $composeCmdHint down -v" "   - For a clean reinstall (deletes existing DB data): $composeCmdHint down -v") -ForegroundColor Yellow
            Write-Host (T "   - Zum Erhalt bestehender Daten: DB_PASSWORD / DB_ROOT_PASSWORD in .env an das Volume anpassen." "   - To preserve existing data: adjust DB_PASSWORD / DB_ROOT_PASSWORD in .env to match the volume.") -ForegroundColor Yellow
            exit 1
        }
    }

    # Least-Privilege-Benutzer aus .env vor dem App-Start anlegen (Pass 1)
    if ($hasLpMigrator) {
        $lpDesc = "Migration: $dbMigUser, Runtime: $dbUser"
        if ($hasLpAuditor) { $lpDesc += ", $(T 'Revisor' 'Auditor'): $dbAudUser" }
        if (-not [string]::IsNullOrWhiteSpace($activeRootPw)) {
            Write-Host (T "Provisioniere Least-Privilege-Datenbankbenutzer aus .env ($lpDesc)..." "Provisioning least-privilege database users from .env ($lpDesc)...") -ForegroundColor Cyan
            if (-not (Invoke-ApplyMysqlLeastPrivilegeGrants $composeFileArgs "run" $activeRootPw $grantExtraArgs)) {
                Write-Host (T "[FEHLER] Anlegen der Least-Privilege-Benutzer über cli/generate_db_grants.php fehlgeschlagen." "[ERROR] Creating least-privilege users via cli/generate_db_grants.php failed.") -ForegroundColor Red
                exit 1
            }
            $migOk = Invoke-DockerMysql $composeFileArgs $dbMigPass @("-u", $dbMigUser, "-e", "SELECT 1;")
            if (-not $migOk) {
                Write-Host (T "[FEHLER] Anmeldung des Migrations-Users '$dbMigUser' nach Provisionierung fehlgeschlagen." "[ERROR] Login of migration user '$dbMigUser' failed after provisioning.") -ForegroundColor Red
                exit 1
            }
            $lpApplied = $true
            Write-Host (T "[OK] Least-Privilege-Datenbankbenutzer erfolgreich angelegt." "[OK] Least-privilege database users created successfully.") -ForegroundColor Green
        } else {
            $migAlreadyOk = Invoke-DockerMysql $composeFileArgs $dbMigPass @("-u", $dbMigUser, "-e", "SELECT 1;")
            if ($migAlreadyOk) {
                Write-Host (T "[INFO] Migrations-User '$dbMigUser' ist bereits aktiv (ohne Root-Abgleich)." "[INFO] Migration user '$dbMigUser' is already active (without root reconciliation).") -ForegroundColor Yellow
            } else {
                Write-Host (T "[FEHLER] DB_MIGRATION_USERNAME='$dbMigUser' ist gesetzt, konnte aber ohne gültiges DB_ROOT_PASSWORD nicht angelegt werden." "[ERROR] DB_MIGRATION_USERNAME='$dbMigUser' is set, but could not be created without a valid DB_ROOT_PASSWORD.") -ForegroundColor Red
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
        Write-Host (T "[FEHLER] Fehler beim Ausführen von 'docker compose up' (Exit-Code: $LASTEXITCODE)!" "[ERROR] Failed to execute 'docker compose up' (Exit code: $LASTEXITCODE)!") -ForegroundColor Red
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
        Write-Host (T "[FEHLER] Fehler beim Ausführen von 'docker compose up' (Exit-Code: $LASTEXITCODE)!" "[ERROR] Failed to execute 'docker compose up' (Exit code: $LASTEXITCODE)!") -ForegroundColor Red
        exit 1
    }
}

# Warten, bis Migrationen & Apache im App-Container stabil laufen
if (-not (Wait-ForAppReady $composeFileArgs)) {
    exit 1
}

# Least-Privilege Pass 2: Tabellen-Grants & Audit-Trail-Härtung nach Migrationen finalisieren
if ($lpApplied -and (-not [string]::IsNullOrWhiteSpace($activeRootPw))) {
    Write-Host (T "Finalisiere Tabellen-Grants & Audit-Trail-Härtung (audit_logs strikt Append-Only)..." "Finalizing table grants & audit-trail hardening (audit_logs strictly append-only)...") -ForegroundColor Cyan
    if (-not (Invoke-ApplyMysqlLeastPrivilegeGrants $composeFileArgs "exec" $activeRootPw $grantExtraArgs)) {
        Write-Host (T "[FEHLER] Finalisierung der Least-Privilege-Tabellen-Grants fehlgeschlagen." "[ERROR] Finalizing least-privilege table grants failed.") -ForegroundColor Red
        exit 1
    }
    if ($hasLpAuditor) {
        $audOk = Invoke-DockerMysql $composeFileArgs $dbAudPass @("-u", $dbAudUser, $dbName, "-e", "SELECT COUNT(*) FROM audit_logs;")
        if (-not $audOk) {
            Write-Host (T "[WARN] Revisor-Lesezugriff für '$dbAudUser' auf audit_logs konnte nicht bestätigt werden." "[WARN] Read-only auditor access for '$dbAudUser' on audit_logs could not be verified.") -ForegroundColor Yellow
        }
    }
    Write-Host (T "[OK] Least-Privilege-Rechte aktiv (Runtime ohne DDL, audit_logs Append-Only)." "[OK] Least-privilege permissions active (runtime without DDL, audit_logs append-only).") -ForegroundColor Green
} elseif (($dbChoice -eq "1") -and $hasLpAuditor -and (-not [string]::IsNullOrWhiteSpace($activeRootPw))) {
    Write-Host (T "Provisioniere Read-Only Revisor-User '$dbAudUser' auf audit_logs..." "Provisioning read-only auditor user '$dbAudUser' on audit_logs...") -ForegroundColor Cyan
    $safeDb = $dbName.Replace('`', '``')
    $safeAudUser = ConvertTo-MysqlLiteral $dbAudUser
    $safeAudPw = ConvertTo-MysqlLiteral $dbAudPass
    $audSql = "CREATE USER IF NOT EXISTS '$safeAudUser'@'%' IDENTIFIED BY '$safeAudPw'; ALTER USER '$safeAudUser'@'%' IDENTIFIED BY '$safeAudPw'; REVOKE ALL PRIVILEGES, GRANT OPTION FROM '$safeAudUser'@'%'; GRANT SELECT ON ``$safeDb``.``audit_logs`` TO '$safeAudUser'@'%'; FLUSH PRIVILEGES;"
    $audCreated = Invoke-DockerMysql $composeFileArgs $activeRootPw @("-u", "root") $audSql
    if ($audCreated) {
        Write-Host (T "[OK] Revisor-User '$dbAudUser' erfolgreich eingerichtet." "[OK] Auditor user '$dbAudUser' provisioned successfully.") -ForegroundColor Green
    } else {
        Write-Host (T "[WARN] Revisor-User '$dbAudUser' konnte nicht automatisch eingerichtet werden." "[WARN] Auditor user '$dbAudUser' could not be provisioned automatically.") -ForegroundColor Yellow
    }
}

# Idempotentes Seeding explizit mit gewählter Initialsprache sicherstellen (erst nach erfolgreicher Migration)
$seedOutputLines = @()
$autoSeedVal = Get-EnvVar "AUTO_SEED" "true"
if ($autoSeedVal -eq "true") {
    $seedFlag = if ((Get-EnvVar "SEED_TEST_DATA" "false") -eq "true") { "--with-test-data" } else { "--core-only" }
    Write-Host (T "Synchronisiere Stammdaten & Initialsprache (--locale=$AppLocale)..." "Synchronizing baseline data & initial language (--locale=$AppLocale)...") -ForegroundColor Cyan
    $seedOutputLines = & {
        $ErrorActionPreference = "Continue"
        docker compose @composeFileArgs exec -T app php cli/seed.php $seedFlag "--locale=$AppLocale" 2>&1
    }
    if ($LASTEXITCODE -ne 0) {
        Write-Host (T "[WARN] Stammdaten-Seeding meldete einen Fehler. Prüfe Details via '$composeCmdHint exec app php cli/seed.php $seedFlag --locale=$AppLocale'." "[WARN] Baseline seeding reported an error. Check details via '$composeCmdHint exec app php cli/seed.php $seedFlag --locale=$AppLocale'.") -ForegroundColor Yellow
    }
}

$appP = Get-EnvVar "APP_PORT" "8080"
$mailP = Get-EnvVar "MAILPIT_UI_PORT" "8025"
$dbP = Get-EnvVar "DB_EXTERNAL_PORT" "3306"

Write-Host ""
Write-Host "==================================================" -ForegroundColor Green
Write-Host (T "[OK] ServiceAnker erfolgreich gestartet!" "[OK] ServiceAnker started successfully!") -ForegroundColor Green
Write-Host "==================================================" -ForegroundColor Green
Write-Host (T "Web-App:        http://localhost:$appP" "Web App:        http://localhost:$appP")
Write-Host (T "Sprache:        $AppLocale" "Language:       $AppLocale")

if ($isDev) {
    Write-Host "Mailpit:        http://localhost:$mailP"
    Write-Host (T "MySQL (extern): localhost:$dbP (DB: $dbName, User: $dbUser)" "MySQL (ext.):   localhost:$dbP (DB: $dbName, User: $dbUser)")
    Write-Host (T "Modus:          Entwicklung (Debug aktiv, Dev-Tools online)" "Mode:           Development (debug active, dev tools online)")
} else {
    Write-Host (T "Modus:          Produktivbetrieb (gehärtet: read-only, 127.0.0.1:$appP, display_errors=Off)" "Mode:           Production (hardened: read-only, 127.0.0.1:$appP, display_errors=Off)")
    Write-Host (T "Dev-Tools:      Deaktiviert (Mailpit offline)" "Dev Tools:      Disabled (Mailpit offline)")
    Write-Host (T "MySQL:          Nur intern im Docker-Netzwerk (nicht am Host veröffentlicht)" "MySQL:          Internal to Docker network only (not exposed on host)")
}

if ($lpApplied) {
    if ($hasLpAuditor) {
        Write-Host (T "DB-Härtung:     Stufe C (Least-Privilege + Revisor: $dbUser / $dbMigUser / $dbAudUser)" "DB Hardening:   Level C (Least-Privilege + Auditor: $dbUser / $dbMigUser / $dbAudUser)")
    } else {
        Write-Host (T "DB-Härtung:     Stufe B (Least-Privilege: $dbUser / $dbMigUser)" "DB Hardening:   Level B (Least-Privilege: $dbUser / $dbMigUser)")
    }
}

$initialAdminPasswords = Get-InitialAdminPasswords $composeFileArgs $seedOutputLines
if ($initialAdminPasswords -and $initialAdminPasswords.Count -gt 0) {
    $outputRedirected = $false
    try { $outputRedirected = [Console]::IsOutputRedirected } catch { $outputRedirected = $false }
    $isInteractiveStdout = (-not $outputRedirected) -and [string]::IsNullOrWhiteSpace($env:CI) -and [string]::IsNullOrWhiteSpace($env:GITHUB_ACTIONS)

    Write-Host ""
    if ($isInteractiveStdout) {
        Write-Host (T "[KEY] Initial-Zugangsdaten (Erstinstallation - bitte sicher ablegen):" "[KEY] Initial credentials (first installation - please store securely):") -ForegroundColor Yellow
        foreach ($pwLine in $initialAdminPasswords) {
            if (-not [string]::IsNullOrWhiteSpace($pwLine)) {
                Write-Host "   - $pwLine" -ForegroundColor Yellow
            }
        }
        Write-Host (T "   [INFO] Passwortwechsel beim ersten Login erzwungen; nicht im Installationsbericht gespeichert." "   [INFO] Password change enforced on first login; not stored in the installation report.") -ForegroundColor Gray
    } else {
        Write-Host (T "[KEY] Initial-Zugangsdaten (Erstinstallation):" "[KEY] Initial credentials (first installation):") -ForegroundColor Yellow
        Write-Host (T "   - Aus Sicherheitsgründen nicht in nicht-interaktiven/CI-Logs ausgegeben." "   - Omitted from non-interactive/CI logs for security reasons.") -ForegroundColor Yellow
        Write-Host (T "   - Abruf im Terminal: $composeCmdHint logs app | Select-String -Pattern 'Initialpasswort|initial password'" "   - Retrieve in terminal: $composeCmdHint logs app | Select-String -Pattern 'Initialpasswort|initial password'") -ForegroundColor Yellow
    }
}

Write-Host ""
Write-Host (T "Erstelle automatischen Installationsbericht..." "Generating automatic installation report...") -ForegroundColor Cyan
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
    Write-Host (T "[OK] Installationsbericht abgelegt unter:" "[OK] Installation report saved to:") -ForegroundColor Green
    Write-Host "   - storage/install/installation_report.md"
    Write-Host "   - storage/install/installation_report.json"
}
Write-Host "=================================================="
