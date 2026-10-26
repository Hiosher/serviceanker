<?php
declare(strict_types=1);

/**
 * ServiceAnker – Installationsbericht-Generator
 *
 * Erstellt einen vollständigen, revisionssicheren Installations- und
 * Statusbericht (JSON & Markdown) für die Dokumentation und das Deployment.
 *
 * Aufruf:
 *   php cli/generate_install_report.php [--type=bare-metal|docker] [--quiet]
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

if (PHP_SAPI !== 'cli' && isset($_SERVER['REMOTE_ADDR'])) {
    http_response_code(403);
    exit('Dieses Skript darf ausschließlich über die Kommandozeile (CLI) ausgeführt werden.' . PHP_EOL);
}

// .env laden, falls vorhanden
$envFile = $baseDir . '/.env';
if (file_exists($envFile)) {
    \App\Core\Env::load($envFile);
}

$args = array_slice($argv, 1);
$deploymentType = 'bare-metal';
$quiet = false;

foreach ($args as $arg) {
    if (str_starts_with($arg, '--type=')) {
        $deploymentType = substr($arg, 7);
    } elseif ($arg === '--quiet' || $arg === '-q') {
        $quiet = true;
    }
}

// Fallback Erkennung: Wenn .dockerenv existiert, Default auf docker setzen
if (file_exists('/.dockerenv') && !in_array('--type=bare-metal', $args, true)) {
    $deploymentType = 'docker';
}

$service = new \App\Services\BareMetalSetupService($baseDir);

$dbDriver   = (string) \App\Core\Env::get('DB_DRIVER', 'mysql');
$dbHost     = (string) \App\Core\Env::get('DB_HOST', '127.0.0.1');
$dbPort     = (int) \App\Core\Env::get('DB_PORT', ($dbDriver === 'pgsql' ? 5432 : ($dbDriver === 'sqlsrv' ? 1433 : 3306)));
$dbDatabase = (string) \App\Core\Env::get('DB_DATABASE', 'serviceanker');
$dbUsername = (string) \App\Core\Env::get('DB_USERNAME', 'serviceanker_user');
$dbPassword = (string) \App\Core\Env::get('DB_PASSWORD', '');
$appUrl     = (string) \App\Core\Env::get('APP_URL', 'http://localhost:8080');
$appEnv     = (string) \App\Core\Env::get('APP_ENV', 'production');
$appPort    = (int) \App\Core\Env::get('APP_PORT', 8080);

$cfg = new \App\DTOs\BareMetalSetupConfigDto(
    appUrl:       $appUrl,
    appEnv:       $appEnv,
    appPort:      $appPort,
    dbDriver:     $dbDriver,
    dbHost:       $dbHost,
    dbPort:       $dbPort,
    dbDatabase:   $dbDatabase,
    dbUsername:   $dbUsername,
    dbPassword:   $dbPassword,
    basePath:     $baseDir,
);

$preflight = $service->runPreFlightCheck($dbDriver);
$dbTest    = $service->testDatabaseConnection($cfg);

$report = $service->createInstallationReport(
    config:          $cfg,
    deploymentType:  $deploymentType,
    preflight:       $preflight,
    dbTest:          $dbTest,
    generatedFiles:  [
        'Apache VirtualHost' => $baseDir . '/storage/install/serviceanker-apache.conf',
        'Nginx Serverblock'  => $baseDir . '/storage/install/serviceanker-nginx.conf',
        'Systemd Worker'     => $baseDir . '/storage/install/serviceanker-worker.service',
    ],
);

$written = $service->writeInstallationReport($report);

if (!$quiet) {
    echo "=========================================================" . PHP_EOL;
    echo "  ServiceAnker – Installationsbericht generiert         " . PHP_EOL;
    echo "=========================================================" . PHP_EOL;
    echo " • Status:          " . ($report->status === 'success' ? '[OK] Erfolgreich' : '[WARNUNG] Hinweise beachten') . PHP_EOL;
    echo " • Deployment-Typ:  " . strtoupper($deploymentType) . PHP_EOL;
    echo " • Anwendungs-URL:  " . $report->appUrl . PHP_EOL;
    echo " • Datenbank:       " . $dbDriver . " (" . ($dbTest['success'] ? 'verbunden' : 'nicht verbunden') . ")" . PHP_EOL;
    echo " • Markdown-Bericht: " . $written['markdown_path'] . PHP_EOL;
    echo " • JSON-Bericht:     " . $written['json_path'] . PHP_EOL;
    echo " • Archiv-Log:       " . $written['archive_markdown_path'] . PHP_EOL;
    echo "=========================================================" . PHP_EOL;
}

exit(0);
