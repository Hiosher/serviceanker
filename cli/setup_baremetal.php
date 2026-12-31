<?php
declare(strict_types=1);

/**
 * ServiceAnker – Nativer Bare-Metal- & On-Premises-Setup-Assistent (Linux & Windows Server IIS)
 *
 * Führt Pre-Flight-Prüfungen durch, testet die Datenbank, schreibt die .env,
 * initialisiert das Schema und generiert gehärtete Konfigurationsdateien
 * für Apache 2.4, Nginx, Systemd-Worker sowie Windows Server (IIS 10+, PHP-FastCGI & Task Scheduler).
 * Unterstützt Deutsch (de) und Englisch (en) für sämtliche Ausgaben und Rückfragen (F-091).
 *
 * Aufruf:
 *   php cli/setup_baremetal.php                  (Interaktiver geführter Wizard / Interactive guided wizard)
 *   php cli/setup_baremetal.php --locale=en      (Mit vorgewählter Sprache de|en / --lang=en)
 *   php cli/setup_baremetal.php --check          (Nur Pre-Flight-Prüfung / Pre-flight check only)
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

// Prozess-Umgebungsvariable vor .env-Import merken (Vorrang gegenüber .env)
$processAppLocale = getenv('APP_LOCALE');
$hasProcessAppLocale = is_string($processAppLocale) && trim($processAppLocale) !== '';

// .env laden, falls vorhanden
$envFile = $baseDir . '/.env';
if (file_exists($envFile)) {
    \App\Core\Env::load($envFile);
}

$service = new \App\Services\BareMetalSetupService($baseDir);
$isWindowsHost = (DIRECTORY_SEPARATOR === '\\' || stripos(PHP_OS_FAMILY, 'Windows') !== false);

// CLI Argumente auswerten (--locale / --lang, --check, --generate-only, --non-interactive, --iis)
$args = array_slice($argv, 1);
$modeCheck          = in_array('--check', $args, true);
$modeGenerateOnly   = in_array('--generate-only', $args, true);
$modeNonInteractive = in_array('--non-interactive', $args, true);
$forceIis           = in_array('--iis', $args, true) || in_array('--webserver=iis', $args, true);

$cliLocale = null;
foreach ($args as $argIndex => $argValue) {
    if (str_starts_with($argValue, '--locale=')) {
        $cliLocale = substr($argValue, strlen('--locale='));
    } elseif (str_starts_with($argValue, '--lang=')) {
        $cliLocale = substr($argValue, strlen('--lang='));
    } elseif (($argValue === '--locale' || $argValue === '--lang') && isset($args[$argIndex + 1])) {
        $cliLocale = $args[$argIndex + 1];
    }
}

$detectSystemLocale = static function (): string {
    foreach (['LC_ALL', 'LC_MESSAGES', 'LANG'] as $envKey) {
        $val = getenv($envKey);
        if (is_string($val) && trim($val) !== '') {
            $lower = strtolower(trim($val));
            if ($lower === 'en' || str_starts_with($lower, 'en_') || str_starts_with($lower, 'en-')) {
                return 'en';
            }
            if ($lower === 'de' || str_starts_with($lower, 'de_') || str_starts_with($lower, 'de-')) {
                return 'de';
            }
        }
    }
    if (class_exists(\Locale::class)) {
        $defaultIntl = strtolower((string) \Locale::getDefault());
        if (str_starts_with($defaultIntl, 'en')) {
            return 'en';
        }
    }
    return 'de';
};

$ask = function (string $prompt, string $default = ''): string {
    echo $prompt . ($default !== '' ? " [{$default}]" : "") . ": ";
    $line = fgets(STDIN);
    $val = $line !== false ? trim($line) : '';
    return $val !== '' ? $val : $default;
};

$askSecret = function (string $prompt): string {
    echo $prompt . ": ";
    $isPosixTty = DIRECTORY_SEPARATOR === '/'
        && function_exists('stream_isatty')
        && @stream_isatty(STDIN)
        && function_exists('shell_exec');
    if ($isPosixTty) {
        @shell_exec('stty -echo 2>/dev/null');
        try {
            $line = fgets(STDIN);
        } finally {
            @shell_exec('stty echo 2>/dev/null');
            echo PHP_EOL;
        }
        return $line !== false ? trim($line) : '';
    }
    $line = fgets(STDIN);
    return $line !== false ? trim($line) : '';
};

$envLocaleRaw = (string) \App\Core\Env::get('APP_LOCALE', '');
$fallbackLocale = trim($envLocaleRaw) !== ''
    ? \App\Services\BareMetalSetupService::normalizeLocale($envLocaleRaw)
    : $detectSystemLocale();

$isInteractiveTty = function_exists('stream_isatty') ? @stream_isatty(STDIN) : true;

if ($cliLocale !== null) {
    $appLocale = \App\Services\BareMetalSetupService::normalizeLocale($cliLocale);
} elseif ($hasProcessAppLocale) {
    $appLocale = \App\Services\BareMetalSetupService::normalizeLocale((string) $processAppLocale);
} elseif (!$modeCheck && !$modeGenerateOnly && !$modeNonInteractive && $isInteractiveTty) {
    echo "=========================================================" . PHP_EOL;
    echo "  ServiceAnker - Native Bare-Metal / IIS Setup Wizard    " . PHP_EOL;
    echo "=========================================================" . PHP_EOL . PHP_EOL;
    echo "Sprache / Language:" . PHP_EOL;
    echo " [1] Deutsch (de)" . PHP_EOL;
    echo " [2] English (en)" . PHP_EOL;
    $defaultLangChoice = ($fallbackLocale === 'en') ? '2' : '1';
    $langChoice = strtolower($ask("Auswahl / Choice [1/2, de/en]", $defaultLangChoice));
    $appLocale = match ($langChoice) {
        '2', 'en', 'english' => 'en',
        default              => 'de',
    };
    echo PHP_EOL;
} else {
    $appLocale = $fallbackLocale;
}

$service->setAppLocale($appLocale);
$t = static fn (string $de, string $en): string => $appLocale === 'en' ? $en : $de;

echo "=========================================================" . PHP_EOL;
echo $t(
    "  ServiceAnker – Nativer Bare-Metal-Setup-Assistent     ",
    "  ServiceAnker - Native Bare-Metal Setup Wizard         "
) . PHP_EOL;
echo "=========================================================" . PHP_EOL . PHP_EOL;

// 1. Pre-Flight Prüfung
$initialDriver = (string) \App\Core\Env::get('DB_DRIVER', $isWindowsHost ? 'sqlsrv' : 'mysql');
$preflight = $service->runPreFlightCheck($initialDriver);

echo $t("1. Pre-Flight Systemprüfung:", "1. Pre-Flight System Check:") . PHP_EOL;
echo "---------------------------------------------------------" . PHP_EOL;
echo $t(" • PHP-Version: ", " • PHP version: ") . $preflight->phpVersion
    . ($preflight->phpVersionOk ? " [OK]" : $t(" [FEHLER - mind. 8.2 erforderlich]", " [ERROR - min. 8.2 required]")) . PHP_EOL;

echo $t(" • PHP-Erweiterungen:", " • PHP extensions:") . PHP_EOL;
foreach ($preflight->extensions as $name => $meta) {
    $status = $meta['loaded']
        ? $t("Aktiv", "Active")
        : ($meta['required'] ? $t("FEHLT (Erforderlich)", "MISSING (Required)") : "Optional");
    $icon = $meta['loaded'] ? "[OK]" : ($meta['required'] ? $t("[FEHLER]", "[ERROR]") : "[INFO]");
    printf("   %-12s : %-22s %s (%s)\n", $name, $status, $icon, $meta['purpose']);
}

echo $t(" • Dateisystem-Schreibrechte:", " • Filesystem write permissions:") . PHP_EOL;
foreach ($preflight->writableDirectories as $dir => $writable) {
    printf(
        "   %-24s : %s\n",
        $dir,
        $writable ? $t("[OK] beschreibbar", "[OK] writable") : $t("[FEHLER] nicht beschreibbar", "[ERROR] not writable")
    );
}

if (!empty($preflight->warnings)) {
    echo PHP_EOL . $t(" Warnungen:", " Warnings:") . PHP_EOL;
    foreach ($preflight->warnings as $w) {
        echo "   [!] " . $w . PHP_EOL;
    }
}

if (!empty($preflight->errors)) {
    echo PHP_EOL . $t(" Kritische Fehler:", " Critical errors:") . PHP_EOL;
    foreach ($preflight->errors as $e) {
        echo "   [X] " . $e . PHP_EOL;
    }
}

if ($modeCheck) {
    echo PHP_EOL;
    if ($preflight->isReady) {
        echo $t(
            "[ERFOLG] Pre-Flight-Prüfung bestanden! Das System ist bereit für Bare-Metal / IIS.",
            "[SUCCESS] Pre-flight check passed! The system is ready for Bare-Metal / IIS."
        ) . PHP_EOL;
        exit(0);
    } else {
        echo $t(
            "[FEHLER] Pre-Flight-Prüfung fehlgeschlagen. Bitte behebe die markierten Punkte.",
            "[ERROR] Pre-flight check failed. Please resolve the highlighted items."
        ) . PHP_EOL;
        exit(1);
    }
}

if ($modeGenerateOnly) {
    echo PHP_EOL . $t("Generiere Konfigurationsdateien aus aktueller .env...", "Generating configuration files from current .env...") . PHP_EOL;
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

    echo $t(
        "✅ Folgende Dateien wurden in storage/install/ generiert:",
        "✅ Generated the following files in storage/install/:"
    ) . PHP_EOL;
    foreach ($paths as $name => $p) {
        echo "   • " . $name . " -> " . $p . PHP_EOL;
    }
    exit(0);
}

echo PHP_EOL . $t("2. System- & Webserver-Konfiguration:", "2. System & Web Server Configuration:") . PHP_EOL;
echo "---------------------------------------------------------" . PHP_EOL;
echo $t("Sprache: {$appLocale} (Deutsch)", "Language: {$appLocale} (English)") . PHP_EOL . PHP_EOL;

echo $t("Ziel-Webserver / Plattform:", "Target web server / platform:") . PHP_EOL;
echo " [1] Apache 2.4 (Linux Bare-Metal)" . PHP_EOL;
echo " [2] Nginx + PHP-FPM (Linux Bare-Metal)" . PHP_EOL;
echo " [3] Microsoft IIS 10+ & PHP-FastCGI (Windows Server)" . PHP_EOL;
$defaultWebChoice = ($forceIis || $isWindowsHost) ? '3' : '1';
$webChoice = $ask($t("Auswahl [1/2/3]", "Choice [1/2/3]"), $defaultWebChoice);

$webServerType = match ($webChoice) {
    '2'     => 'nginx',
    '3'     => 'iis',
    default => 'apache',
};

$appUrl = $ask(
    $t("Vollständige Basis-URL (z. B. https://serviceanker.unternehmen.local)", "Full base URL (e.g. https://serviceanker.company.local)"),
    "http://localhost:8080"
);
$appPort = (int) $ask($t("Webserver-Port", "Web server port"), "8080");

echo PHP_EOL . $t("Datenbank-Typ:", "Database type:") . PHP_EOL;
echo $t(" [1] MySQL / MariaDB (Standard)", " [1] MySQL / MariaDB (Default)") . PHP_EOL;
echo " [2] PostgreSQL" . PHP_EOL;
echo " [3] Microsoft SQL Server (T-SQL / sqlsrv)" . PHP_EOL;
$defaultDbChoice = ($webServerType === 'iis') ? '3' : '1';
$dbChoice = $ask($t("Auswahl [1/2/3]", "Choice [1/2/3]"), $defaultDbChoice);

$driver = 'mysql';
$defPort = 3306;
if ($dbChoice === '2') {
    $driver = 'pgsql';
    $defPort = 5432;
} elseif ($dbChoice === '3') {
    $driver = 'sqlsrv';
    $defPort = 1433;
}

$dbHost = $ask($t("Datenbank-Host / IP", "Database host / IP"), "127.0.0.1");
$dbPort = (int) $ask($t("Datenbank-Port", "Database port"), (string) $defPort);
$dbName = $ask($t("Datenbankname", "Database name"), "serviceanker");
$dbUser = $ask($t("Datenbank-Benutzer", "Database username"), "serviceanker_user");
$dbPass = $askSecret($t("Datenbank-Passwort", "Database password"));

$serverName = $ask(
    $t("Webserver ServerName / HostHeader (z. B. serviceanker.local)", "Web server ServerName / HostHeader (e.g. serviceanker.local)"),
    "localhost"
);

$serviceUser = 'www-data';
$phpFpmSocket = '/run/php/php8.4-fpm.sock';
$phpCgiPath = $service->detectPhpCgiPath();
$iisSiteName = 'ServiceAnker';
$iisCertThumbprint = '';

if ($webServerType === 'iis') {
    $iisSiteName       = $ask($t("IIS Website- & AppPool-Name", "IIS website & AppPool name"), "ServiceAnker");
    $phpCgiPath        = $ask($t("Pfad zu php-cgi.exe (Non-Thread-Safe x64)", "Path to php-cgi.exe (Non-Thread-Safe x64)"), $phpCgiPath);
    $serviceUser       = $ask(
        $t("AppPool- / Dienst-Identität (ApplicationPoolIdentity oder DOMAIN\\gMSA$)", "AppPool / service identity (ApplicationPoolIdentity or DOMAIN\\gMSA$)"),
        "ApplicationPoolIdentity"
    );
    $iisCertThumbprint = $ask(
        $t("Optionaler TLS-Zertifikats-Thumbprint aus Cert:\\LocalMachine\\My (leer für nur HTTP)", "Optional TLS certificate thumbprint from Cert:\\LocalMachine\\My (leave empty for HTTP only)"),
        ""
    );
} else {
    $serviceUser = $ask(
        $t("Webserver System-Benutzer (z. B. www-data, nginx, apache)", "Web server system user (e.g. www-data, nginx, apache)"),
        "www-data"
    );
    if ($webServerType === 'nginx') {
        $phpFpmSocket = $ask($t("PHP-FPM Unix-Socket Pfad", "PHP-FPM Unix socket path"), "/run/php/php8.4-fpm.sock");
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

echo PHP_EOL . $t("3. Verbindungstest zur Datenbank ({$driver})...", "3. Testing database connection ({$driver})...") . PHP_EOL;
$test = $service->testDatabaseConnection($cfg);
if ($test['success']) {
    echo $t("✅ Verbindung erfolgreich hergestellt!", "✅ Connection established successfully!") . PHP_EOL;
    if (!empty($test['server_version'])) {
        echo $t("   Server-Version: ", "   Server version: ") . $test['server_version'] . PHP_EOL;
    }
} else {
    echo $t("⚠️  Verbindungstest fehlgeschlagen: ", "⚠️  Connection test failed: ") . $test['message'] . PHP_EOL;
    $cont = $ask($t("Möchtest du die Konfiguration trotzdem speichern? [j/N]", "Do you want to save the configuration anyway? [y/N]"), "n");
    if (strtolower($cont) !== 'j' && strtolower($cont) !== 'y') {
        echo $t("Abbruch durch Benutzer.", "Aborted by user.") . PHP_EOL;
        exit(1);
    }
}

echo PHP_EOL . $t("4. Schreibe Konfiguration (.env)...", "4. Writing configuration (.env)...") . PHP_EOL;
$service->writeEnvFile($cfg, appLocale: $appLocale);
echo $t(
    "✅ .env erfolgreich geschrieben (APP_LOCALE={$appLocale}, APP_KEY: [configured])",
    "✅ .env written successfully (APP_LOCALE={$appLocale}, APP_KEY: [configured])"
) . PHP_EOL;

echo PHP_EOL . $t("5. Erzeuge produktionsfertige Service- & Webserver-Dateien...", "5. Generating production-ready service & web server files...") . PHP_EOL;
$files = $service->generateConfigurations($cfg);
$paths = $service->writeConfigFiles($cfg, $files);
foreach ($paths as $name => $p) {
    echo " • " . $name . " -> " . $p . PHP_EOL;
}

echo PHP_EOL . $t("6. Schema-Initialisierung & Migrationen:", "6. Schema Initialization & Migrations:") . PHP_EOL;
$doMigrate = $ask(
    $t("Sollen Datenbank-Migrationen & Basis-Seeding jetzt ausgeführt werden? [J/n]", "Run database migrations & initial seeding now? [Y/n]"),
    $t("j", "y")
);
if (strtolower($doMigrate) === 'j' || strtolower($doMigrate) === 'y') {
    echo $t("  Seeding-Umfang wählen:", "  Select seeding scope:") . PHP_EOL;
    echo $t(
        "   [1] Nur Basis: 6 ITIL-Standardrollen, Berechtigungen & Admin-Konto (Empfohlen für Produktion)",
        "   [1] Core only: 6 standard ITIL roles, permissions & admin accounts (Recommended for production)"
    ) . PHP_EOL;
    echo $t(
        "   [2] Zusätzliche Testdaten einspielen (Demo-Tickets, Test-Benutzer, CMDB, KEDB & IRM)",
        "   [2] Include demo/test data (sample tickets, test users, CMDB, KEDB & IRM)"
    ) . PHP_EOL;
    $seedScope = $ask($t("  Deine Auswahl [1/2]", "  Your choice [1/2]"), "1");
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

echo PHP_EOL . $t("7. Erstelle automatischen Installationsbericht...", "7. Generating automatic installation report...") . PHP_EOL;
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
echo $t("✅ Installationsbericht gespeichert:", "✅ Installation report saved:") . PHP_EOL;
echo " • Markdown: " . $reportPaths['markdown_path'] . PHP_EOL;
echo " • JSON:     " . $reportPaths['json_path'] . PHP_EOL;
echo $t(" • Archiv:   ", " • Archive:  ") . $reportPaths['archive_markdown_path'] . PHP_EOL;

echo PHP_EOL . "=========================================================" . PHP_EOL;
echo $t(
    "  [ERFOLG] Installation vorbereitet!                     ",
    "  [SUCCESS] Installation prepared!                       "
) . PHP_EOL;
echo "=========================================================" . PHP_EOL;
echo $t("Nächste Schritte zur Inbetriebnahme:", "Next steps to go live:") . PHP_EOL . PHP_EOL;

if ($webServerType === 'iis') {
    $winBase = str_replace('/', '\\', $baseDir);
    echo $t(
        "A. IIS 10+ & PHP-FastCGI Website einrichten (PowerShell als Administrator):",
        "A. Configure IIS 10+ & PHP-FastCGI website (PowerShell as Administrator):"
    ) . PHP_EOL;
    echo "   powershell.exe -ExecutionPolicy Bypass -File \"{$winBase}\\storage\\install\\serviceanker-iis-setup.ps1\"" . PHP_EOL . PHP_EOL;
    echo $t(
        "B. Hintergrund-Worker in der Windows-Aufgabenplanung registrieren:",
        "B. Register background workers in Windows Task Scheduler:"
    ) . PHP_EOL;
    echo "   powershell.exe -ExecutionPolicy Bypass -File \"{$winBase}\\storage\\install\\serviceanker-windows-worker-tasks.ps1\"" . PHP_EOL . PHP_EOL;
    echo $t(
        "C. Gehärtetes PHP-FastCGI-Profil prüfen und in php.ini übernehmen:",
        "C. Review hardened PHP-FastCGI profile and apply to php.ini:"
    ) . PHP_EOL;
    echo "   {$winBase}\\storage\\install\\serviceanker-php-iis.ini" . PHP_EOL . PHP_EOL;
} else {
    echo $t("A. Für Apache 2.4:", "A. For Apache 2.4:") . PHP_EOL;
    echo "   sudo cp {$baseDir}/storage/install/serviceanker-apache.conf /etc/apache2/sites-available/serviceanker.conf" . PHP_EOL;
    echo "   sudo a2ensite serviceanker.conf && sudo a2enmod rewrite headers && sudo systemctl reload apache2" . PHP_EOL . PHP_EOL;
    echo $t("B. Für Nginx:", "B. For Nginx:") . PHP_EOL;
    echo "   sudo cp {$baseDir}/storage/install/serviceanker-nginx.conf /etc/nginx/sites-available/serviceanker.conf" . PHP_EOL;
    echo "   sudo ln -s /etc/nginx/sites-available/serviceanker.conf /etc/nginx/sites-enabled/" . PHP_EOL;
    echo "   sudo systemctl reload nginx" . PHP_EOL . PHP_EOL;
    echo $t("C. Hintergrund-Worker (Systemd):", "C. Background Worker (Systemd):") . PHP_EOL;
    echo "   sudo cp {$baseDir}/storage/install/serviceanker-worker.service /etc/systemd/system/" . PHP_EOL;
    echo "   sudo systemctl daemon-reload && sudo systemctl enable --now serviceanker-worker.service" . PHP_EOL . PHP_EOL;
}

echo $t(
    "D. RDBMS-Sicherheit & Privilegientrennung (Least Privilege & Audit-Härtung gemäß F-030):",
    "D. RDBMS Security & Privilege Separation (Least Privilege & Audit Hardening per F-030):"
) . PHP_EOL;
echo $t(
    "   Zur Erzeugung gehärteter SQL-Grant-Skripte für dein RDBMS ({$driver}):",
    "   To generate hardened SQL grant scripts for your RDBMS ({$driver}):"
) . PHP_EOL;
echo "   php bin/generate_db_grants.php --driver={$driver} --db={$dbName} --app-user={$dbUser}" . PHP_EOL;
echo $t(
    "   Siehe docs/hardening.md für Details zur Datenbank-Privilegientrennung.",
    "   See docs/en/hardening.md for details on database privilege separation."
) . PHP_EOL . PHP_EOL;
exit(0);
