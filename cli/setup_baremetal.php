<?php
declare(strict_types=1);

/**
 * ServiceAnker – Nativer Bare-Metal- & On-Premises-Setup-Assistent (Linux & Windows Server IIS)
 *
 * Führt Pre-Flight-Prüfungen durch, testet die Datenbank, schreibt die .env,
 * initialisiert das Schema und generiert gehärtete Konfigurationsdateien
 * für Apache 2.4, Nginx, Systemd-Worker sowie Windows Server (IIS 10+, PHP-FastCGI & Task Scheduler).
 *
 * Aufruf:
 *   php cli/setup_baremetal.php                  (Interaktiver geführter Wizard)
 *   php cli/setup_baremetal.php --locale=en      (Mit vorgewählter Initialsprache de|en)
 *   php cli/setup_baremetal.php --check          (Nur Pre-Flight-Prüfung)
 *   php cli/setup_baremetal.php --generate-only  (Nur VHost-, IIS- & Worker-Dateien erzeugen)
 */

$baseDir = dirname(__DIR__);
require_once $baseDir . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register($baseDir);

if (!defined('STDERR')) {
    call_user_func('define', 'STDERR', fopen('php://stderr', 'w') ?: fopen('php://output', 'w'));
}
if (!defined('STDOUT')) {
    call_user_func('define', 'STDOUT', fopen('php://stdout', 'w') ?: fopen('php://output', 'w'));
}
if (!defined('STDIN')) {
    call_user_func('define', 'STDIN', fopen('php://stdin', 'r'));
}

require_once dirname(__DIR__) . '/app/Core/CliGuard.php';
\App\Core\CliGuard::assertCli();

// .env laden, falls vorhanden
$envFile = $baseDir . '/.env';
if (file_exists($envFile)) {
    \App\Core\Env::load($envFile);
}

$service = new \App\Services\BareMetalSetupService($baseDir);
$isWindowsHost = (DIRECTORY_SEPARATOR === '\\' || stripos(PHP_OS_FAMILY, 'Windows') !== false);

// CLI Argumente auswerten
$args = array_slice($argv, 1);
$modeCheck          = in_array('--check', $args, true);
$modeGenerateOnly   = in_array('--generate-only', $args, true);
$modeNonInteractive = in_array('--non-interactive', $args, true);
$forceIis           = in_array('--iis', $args, true) || in_array('--webserver=iis', $args, true);

$cliLocale = null;
foreach ($args as $argIndex => $argValue) {
    if (str_starts_with($argValue, '--locale=')) {
        $cliLocale = substr($argValue, strlen('--locale='));
    } elseif ($argValue === '--locale' && isset($args[$argIndex + 1])) {
        $cliLocale = $args[$argIndex + 1];
    }
}
$envLocale = (string) \App\Core\Env::get('APP_LOCALE', 'de');
$defaultLocale = \App\Services\BareMetalSetupService::normalizeLocale($cliLocale ?? $envLocale);
$service->setAppLocale($defaultLocale);

echo "=========================================================" . PHP_EOL;
echo "  ServiceAnker – Nativer Bare-Metal-Setup-Assistent     " . PHP_EOL;
echo "=========================================================" . PHP_EOL . PHP_EOL;

// 1. Pre-Flight Prüfung
$initialDriver = (string) \App\Core\Env::get('DB_DRIVER', $isWindowsHost ? 'sqlsrv' : 'mysql');
$preflight = $service->runPreFlightCheck($initialDriver);

echo "1. Pre-Flight Systemprüfung:" . PHP_EOL;
echo "---------------------------------------------------------" . PHP_EOL;
echo " • PHP-Version: " . $preflight->phpVersion . ($preflight->phpVersionOk ? " [OK]" : " [FEHLER - mind. 8.2 erforderlich]") . PHP_EOL;

echo " • PHP-Erweiterungen:" . PHP_EOL;
foreach ($preflight->extensions as $name => $meta) {
    $status = $meta['loaded'] ? "Aktiv" : ($meta['required'] ? "FEHLT (Erforderlich)" : "Optional");
    $icon = $meta['loaded'] ? "[OK]" : ($meta['required'] ? "[FEHLER]" : "[INFO]");
    printf("   %-12s : %-22s %s (%s)\n", $name, $status, $icon, $meta['purpose']);
}

echo " • Dateisystem-Schreibrechte:" . PHP_EOL;
foreach ($preflight->writableDirectories as $dir => $writable) {
    printf("   %-24s : %s\n", $dir, $writable ? "[OK] beschreibbar" : "[FEHLER] nicht beschreibbar");
}

if (!empty($preflight->warnings)) {
    echo PHP_EOL . " Warnungen:" . PHP_EOL;
    foreach ($preflight->warnings as $w) {
        echo "   [!] " . $w . PHP_EOL;
    }
}

if (!empty($preflight->errors)) {
    echo PHP_EOL . " Kritische Fehler:" . PHP_EOL;
    foreach ($preflight->errors as $e) {
        echo "   [X] " . $e . PHP_EOL;
    }
}

if ($modeCheck) {
    echo PHP_EOL;
    if ($preflight->isReady) {
        echo "[ERFOLG] Pre-Flight-Prüfung bestanden! Das System ist bereit für Bare-Metal / IIS." . PHP_EOL;
        exit(0);
    } else {
        echo "[FEHLER] Pre-Flight-Prüfung fehlgeschlagen. Bitte behebe die markierten Punkte." . PHP_EOL;
        exit(1);
    }
}

if ($modeGenerateOnly) {
    echo PHP_EOL . "Generiere Konfigurationsdateien aus aktueller .env..." . PHP_EOL;
    $dbDriver = (string) \App\Core\Env::get('DB_DRIVER', 'mysql');
    $appPort  = (int) \App\Core\Env::get('APP_PORT', 8080);
    $appUrl   = (string) \App\Core\Env::get('APP_URL', 'http://localhost:' . $appPort);
    $webType  = $forceIis || $isWindowsHost ? 'iis' : 'apache';

    $cfg = new \App\DTOs\BareMetalSetupConfigDto(
        appUrl:        $appUrl,
        appPort:       $appPort,
        dbDriver:      $dbDriver,
        webServerType: $webType,
        basePath:      $baseDir,
        phpCgiPath:    $service->detectPhpCgiPath(),
    );

    $files = $service->generateConfigurations($cfg);
    $paths = $service->writeConfigFiles($cfg, $files);

    echo "✅ Folgende Dateien wurden in storage/install/ generiert:" . PHP_EOL;
    foreach ($paths as $name => $p) {
        echo "   • " . $name . " -> " . $p . PHP_EOL;
    }
    exit(0);
}

// Interaktiver Modus
$ask = function (string $prompt, string $default = ''): string {
    echo $prompt . ($default !== '' ? " [{$default}]" : "") . ": ";
    $line = fgets(STDIN);
    $val = $line !== false ? trim($line) : '';
    return $val !== '' ? $val : $default;
};

$askSecret = function (string $prompt): string {
    echo $prompt . ": ";
    $line = fgets(STDIN);
    return $line !== false ? trim($line) : '';
};

echo PHP_EOL . "2. System- & Webserver-Konfiguration:" . PHP_EOL;
echo "---------------------------------------------------------" . PHP_EOL;

if ($cliLocale !== null || $modeNonInteractive) {
    $appLocale = $defaultLocale;
    echo "Initialsprache / Initial Language: {$appLocale}" . PHP_EOL . PHP_EOL;
} else {
    echo "Initialsprache / Initial Language:" . PHP_EOL;
    echo " [1] Deutsch (de) [Standard]" . PHP_EOL;
    echo " [2] English (en)" . PHP_EOL;
    $defaultLangChoice = ($defaultLocale === 'en') ? '2' : '1';
    $langChoice = strtolower($ask("Auswahl / Choice [1/2 oder de/en]", $defaultLangChoice));
    $appLocale = match ($langChoice) {
        '2', 'en', 'english' => 'en',
        default              => 'de',
    };
    echo PHP_EOL;
}
$service->setAppLocale($appLocale);

echo "Ziel-Webserver / Plattform:" . PHP_EOL;
echo " [1] Apache 2.4 (Linux Bare-Metal)" . PHP_EOL;
echo " [2] Nginx + PHP-FPM (Linux Bare-Metal)" . PHP_EOL;
echo " [3] Microsoft IIS 10+ & PHP-FastCGI (Windows Server)" . PHP_EOL;
$defaultWebChoice = ($forceIis || $isWindowsHost) ? '3' : '1';
$webChoice = $ask("Auswahl [1/2/3]", $defaultWebChoice);

$webServerType = match ($webChoice) {
    '2'     => 'nginx',
    '3'     => 'iis',
    default => 'apache',
};

$appUrl = $ask("Vollständige Basis-URL (z. B. https://serviceanker.unternehmen.local)", "http://localhost:8080");
$appPort = (int) $ask("Webserver-Port", "8080");

echo PHP_EOL . "Datenbank-Typ:" . PHP_EOL;
echo " [1] MySQL / MariaDB (Standard)" . PHP_EOL;
echo " [2] PostgreSQL" . PHP_EOL;
echo " [3] Microsoft SQL Server (T-SQL / sqlsrv)" . PHP_EOL;
$defaultDbChoice = ($webServerType === 'iis') ? '3' : '1';
$dbChoice = $ask("Auswahl [1/2/3]", $defaultDbChoice);

$driver = 'mysql';
$defPort = 3306;
if ($dbChoice === '2') {
    $driver = 'pgsql';
    $defPort = 5432;
} elseif ($dbChoice === '3') {
    $driver = 'sqlsrv';
    $defPort = 1433;
}

$dbHost = $ask("Datenbank-Host / IP", "127.0.0.1");
$dbPort = (int) $ask("Datenbank-Port", (string) $defPort);
$dbName = $ask("Datenbankname", "serviceanker");
$dbUser = $ask("Datenbank-Benutzer", "serviceanker_user");
$dbPass = $askSecret("Datenbank-Passwort");

$serverName = $ask("Webserver ServerName / HostHeader (z. B. serviceanker.local)", "localhost");

$serviceUser = 'www-data';
$phpFpmSocket = '/run/php/php8.4-fpm.sock';
$phpCgiPath = $service->detectPhpCgiPath();
$iisSiteName = 'ServiceAnker';
$iisCertThumbprint = '';

if ($webServerType === 'iis') {
    $iisSiteName       = $ask("IIS Website- & AppPool-Name", "ServiceAnker");
    $phpCgiPath        = $ask("Pfad zu php-cgi.exe (Non-Thread-Safe x64)", $phpCgiPath);
    $serviceUser       = $ask("AppPool- / Dienst-Identität (ApplicationPoolIdentity oder DOMAIN\\gMSA$)", "ApplicationPoolIdentity");
    $iisCertThumbprint = $ask("Optionaler TLS-Zertifikats-Thumbprint aus Cert:\\LocalMachine\\My (leer für nur HTTP)", "");
} else {
    $serviceUser = $ask("Webserver System-Benutzer (z. B. www-data, nginx, apache)", "www-data");
    if ($webServerType === 'nginx') {
        $phpFpmSocket = $ask("PHP-FPM Unix-Socket Pfad", "/run/php/php8.4-fpm.sock");
    }
}

$cfg = new \App\DTOs\BareMetalSetupConfigDto(
    appUrl:            $appUrl,
    appPort:           $appPort,
    dbDriver:          $driver,
    dbHost:            $dbHost,
    dbPort:            $dbPort,
    dbDatabase:        $dbName,
    dbUsername:        $dbUser,
    dbPassword:        $dbPass,
    webServerType:     $webServerType,
    serverName:        $serverName,
    phpFpmSocket:      $phpFpmSocket,
    serviceUser:       $serviceUser,
    basePath:          $baseDir,
    phpCgiPath:        $phpCgiPath,
    iisSiteName:       $iisSiteName,
    iisCertThumbprint: $iisCertThumbprint,
);

echo PHP_EOL . "3. Verbindungstest zur Datenbank ({$driver})..." . PHP_EOL;
$test = $service->testDatabaseConnection($cfg);
if ($test['success']) {
    echo "✅ Verbindung erfolgreich hergestellt!" . PHP_EOL;
    if (!empty($test['server_version'])) {
        echo "   Server-Version: " . $test['server_version'] . PHP_EOL;
    }
} else {
    echo "⚠️  Verbindungstest fehlgeschlagen: " . $test['message'] . PHP_EOL;
    $cont = $ask("Möchtest du die Konfiguration trotzdem speichern? [j/N]", "n");
    if (strtolower($cont) !== 'j' && strtolower($cont) !== 'y') {
        echo "Abbruch durch Benutzer." . PHP_EOL;
        exit(1);
    }
}

echo PHP_EOL . "4. Schreibe Konfiguration (.env)..." . PHP_EOL;
$key = $service->writeEnvFile($cfg, appLocale: $appLocale);
echo "✅ .env erfolgreich geschrieben (APP_LOCALE={$appLocale}, APP_KEY: " . substr($key, 0, 8) . "...)" . PHP_EOL;

echo PHP_EOL . "5. Erzeuge produktionsfertige Service- & Webserver-Dateien..." . PHP_EOL;
$files = $service->generateConfigurations($cfg);
$paths = $service->writeConfigFiles($cfg, $files);
foreach ($paths as $name => $p) {
    echo " • " . $name . " -> " . $p . PHP_EOL;
}

echo PHP_EOL . "6. Schema-Initialisierung & Migrationen:" . PHP_EOL;
$doMigrate = $ask("Sollen Datenbank-Migrationen & Basis-Seeding jetzt ausgeführt werden? [J/n]", "j");
if (strtolower($doMigrate) === 'j' || strtolower($doMigrate) === 'y') {
    echo "  Seeding-Umfang wählen:" . PHP_EOL;
    echo "   [1] Nur Basis: 6 ITIL-Standardrollen, Berechtigungen & Admin-Konto (Empfohlen für Produktion)" . PHP_EOL;
    echo "   [2] Zusätzliche Testdaten einspielen (Demo-Tickets, Test-Benutzer, CMDB, KEDB & IRM)" . PHP_EOL;
    $seedScope = $ask("  Deine Auswahl [1/2]", "1");
    $withTestData = ($seedScope === '2');

    // Neu geladene Umgebung sicherstellen
    \App\Core\Env::load($envFile);
    \App\Core\Database::resetInstance();

    $migRes = $service->initializeDatabase($withTestData, $appLocale);
    if ($migRes['success']) {
        echo "✅ " . $migRes['message'] . PHP_EOL;
    } else {
        echo "⚠️ " . $migRes['message'] . PHP_EOL;
        echo $migRes['output'] . PHP_EOL;
    }
}

echo PHP_EOL . "7. Erstelle automatischen Installationsbericht..." . PHP_EOL;
$deploymentType = ($webServerType === 'iis') ? 'windows-iis' : 'bare-metal';
$report = $service->createInstallationReport(
    config:          $cfg,
    deploymentType:  $deploymentType,
    preflight:       $preflight,
    dbTest:          $test,
    generatedFiles:  $paths,
    appKey:          $key,
);
$reportPaths = $service->writeInstallationReport($report);
echo "✅ Installationsbericht gespeichert:" . PHP_EOL;
echo " • Markdown: " . $reportPaths['markdown_path'] . PHP_EOL;
echo " • JSON:     " . $reportPaths['json_path'] . PHP_EOL;
echo " • Archiv:   " . $reportPaths['archive_markdown_path'] . PHP_EOL;

echo PHP_EOL . "=========================================================" . PHP_EOL;
echo "  [ERFOLG] Installation vorbereitet!                     " . PHP_EOL;
echo "=========================================================" . PHP_EOL;
echo "Nächste Schritte zur Inbetriebnahme:" . PHP_EOL . PHP_EOL;

if ($webServerType === 'iis') {
    $winBase = str_replace('/', '\\', $baseDir);
    echo "A. IIS 10+ & PHP-FastCGI Website einrichten (PowerShell als Administrator):" . PHP_EOL;
    echo "   powershell.exe -ExecutionPolicy Bypass -File \"{$winBase}\\storage\\install\\serviceanker-iis-setup.ps1\"" . PHP_EOL . PHP_EOL;
    echo "B. Hintergrund-Worker in der Windows-Aufgabenplanung registrieren:" . PHP_EOL;
    echo "   powershell.exe -ExecutionPolicy Bypass -File \"{$winBase}\\storage\\install\\serviceanker-windows-worker-tasks.ps1\"" . PHP_EOL . PHP_EOL;
    echo "C. Gehärtetes PHP-FastCGI-Profil prüfen und in php.ini übernehmen:" . PHP_EOL;
    echo "   {$winBase}\\storage\\install\\serviceanker-php-iis.ini" . PHP_EOL . PHP_EOL;
} else {
    echo "A. Für Apache 2.4:" . PHP_EOL;
    echo "   sudo cp {$baseDir}/storage/install/serviceanker-apache.conf /etc/apache2/sites-available/serviceanker.conf" . PHP_EOL;
    echo "   sudo a2ensite serviceanker.conf && sudo a2enmod rewrite headers && sudo systemctl reload apache2" . PHP_EOL . PHP_EOL;
    echo "B. Für Nginx:" . PHP_EOL;
    echo "   sudo cp {$baseDir}/storage/install/serviceanker-nginx.conf /etc/nginx/sites-available/serviceanker.conf" . PHP_EOL;
    echo "   sudo ln -s /etc/nginx/sites-available/serviceanker.conf /etc/nginx/sites-enabled/" . PHP_EOL;
    echo "   sudo systemctl reload nginx" . PHP_EOL . PHP_EOL;
    echo "C. Hintergrund-Worker (Systemd):" . PHP_EOL;
    echo "   sudo cp {$baseDir}/storage/install/serviceanker-worker.service /etc/systemd/system/" . PHP_EOL;
    echo "   sudo systemctl daemon-reload && sudo systemctl enable --now serviceanker-worker.service" . PHP_EOL . PHP_EOL;
}

echo "D. RDBMS-Sicherheit & Privilegientrennung (Least Privilege & Audit-Härtung gemäß F-030):" . PHP_EOL;
echo "   Zur Erzeugung gehärteter SQL-Grant-Skripte für dein RDBMS ({$driver}):" . PHP_EOL;
echo "   php bin/generate_db_grants.php --driver={$driver} --db={$dbName} --app-user={$dbUser}" . PHP_EOL;
echo "   Siehe docs/hardening.md für Details zur Datenbank-Privilegientrennung." . PHP_EOL . PHP_EOL;
exit(0);
