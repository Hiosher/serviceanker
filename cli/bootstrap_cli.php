<?php
declare(strict_types=1);

// CLI-Streams sicherstellen (auch bei php-cgi auf Shared Webhosting wie Strato/1&1)
if (!defined('STDERR')) {
    call_user_func('define', 'STDERR', fopen('php://stderr', 'w') ?: fopen('php://output', 'w'));
}
if (!defined('STDOUT')) {
    call_user_func('define', 'STDOUT', fopen('php://stdout', 'w') ?: fopen('php://output', 'w'));
}
if (!defined('STDIN')) {
    call_user_func('define', 'STDIN', fopen('php://stdin', 'r'));
}

// Zugriff über Browser unterbinden, Terminal/SSH-Aufrufe (auch als CGI-Binary) erlauben
if (PHP_SAPI !== 'cli' && isset($_SERVER['REMOTE_ADDR'])) {
    http_response_code(403);
    exit('Dieses Skript darf ausschließlich über die Kommandozeile (CLI) ausgeführt werden.' . PHP_EOL);
}

// Wartungsmodus-Schutz (Drain-Guard): Wenn /storage/maintenance.flag gesetzt ist,
// starten Hintergrund-Worker (cron_*, ldap_sync, worker.php) keine neuen Läufe mehr.
$cliBaseDir = dirname(__DIR__);
$maintenanceFlagFile = getenv('SERVICEANKER_MAINTENANCE_FLAG') ?: ($cliBaseDir . '/storage/maintenance.flag');
$altMaintenanceFlag  = $cliBaseDir . '/app/storage/maintenance.flag';

if (
    getenv('ALLOW_DURING_MAINTENANCE') !== '1'
    && (file_exists($maintenanceFlagFile) || file_exists($altMaintenanceFlag))
) {
    echo '[SKIP] Wartungsmodus aktiv (storage/maintenance.flag) – Hintergrund-Worker pausiert.' . PHP_EOL;
    exit(0);
}

require_once $cliBaseDir . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register($cliBaseDir);
\App\Core\Env::load($cliBaseDir . '/.env');
date_default_timezone_set((string) \App\Core\Env::get('APP_TIMEZONE', 'UTC'));
