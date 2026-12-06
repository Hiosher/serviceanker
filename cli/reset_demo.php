<?php
declare(strict_types=1);

/**
 * ServiceAnker CLI Demo-Reset (F-073)
 *
 * Setzt eine öffentliche Demo-Instanz (APP_DEMO_MODE=true) vollständig auf
 * den definierten Auslieferungszustand (Migrationen + Testdaten-Seeding) zurück
 * und bereinigt temporäre Upload-Dateien unter storage/.
 *
 * Sicherheitsinvariante:
 * - Ausschließlich über CLI ausführbar (CliGuard::assertCli()).
 * - Bricht strikt fail-closed ab, wenn APP_DEMO_MODE nicht explizit 'true' ist.
 *
 * Aufruf:
 *   php cli/reset_demo.php
 */

require_once dirname(__DIR__) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__));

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

$baseDir = dirname(__DIR__);
$envFile = $baseDir . '/.env';
if (!file_exists($envFile) && file_exists($baseDir . '/.env.serviceanker')) {
    $envFile = $baseDir . '/.env.serviceanker';
}
if (file_exists($envFile)) {
    \App\Core\Env::load($envFile);
}

if (!\App\Core\DemoMode::isEnabled()) {
    fwrite(STDERR, "[FEHLER] Demo-Reset abgebrochen: APP_DEMO_MODE ist nicht auf 'true' gesetzt (Fail-Closed-Schutz)." . PHP_EOL);
    exit(1);
}

$driver = strtolower((string) \App\Core\Env::get('DB_DRIVER', 'mysql'));
if ($driver === 'mariadb') {
    $driver = 'mysql';
}

try {
    $dbConfig = \App\Core\Database::getMigrationConfig($driver);
    $pdo = \App\Core\Database::getMigrationConnection($dbConfig);

    $service = new \App\Services\DemoModeService(
        pdo:                $pdo,
        userRepository:     new \App\Repositories\UserRepository($pdo),
        auditLogRepository: new \App\Repositories\AuditLogRepository($pdo),
        clock:              new \App\Core\SystemClock(),
        baseDir:            $baseDir,
    );

    $result = $service->resetDemoInstance(
        triggerSource: 'cli',
        ipAddress:     '127.0.0.1',
        userAgent:     'cli/reset_demo',
        logger:        static function (string $msg): void {
            echo $msg . PHP_EOL;
        }
    );

    echo sprintf(
        "[OK] Demo-Reset abgeschlossen: %d Tabellen, %d Migrationen, %d Storage-Dateien bereinigt (%d ms)." . PHP_EOL,
        $result->tablesCleared,
        $result->migrationsExecuted,
        $result->storageFilesRemoved,
        $result->durationMs
    );
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "[FEHLER] Demo-Reset fehlgeschlagen: " . $e->getMessage() . PHP_EOL);
    exit(1);
}
