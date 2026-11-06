<?php
declare(strict_types=1);

/**
 * ServiceAnker CLI-Worker: Abarbeitung der asynchronen CMDB Outbound Write-Back Queue
 * Feature: F-045 - Bidirektionaler externer CMDB-Connector & i-doit-Integration
 *
 * Verarbeitet fällige Einträge in der Rückschreibe-Warteschlange mit Exponential-Backoff.
 */

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Container;
use App\Core\Database;
use App\Core\Env;
use App\Core\SystemClock;
use App\Enums\SystemModule;
use App\Services\ExternalCmdbWriteBackService;
use App\Services\ModuleManagementService;

require_once __DIR__ . '/bootstrap_cli.php';

$basePath = dirname(__DIR__);
$lockDir  = $basePath . '/storage/logs';
if (!is_dir($lockDir)) {
    mkdir($lockDir, 0775, true);
}

$lockFile   = $lockDir . '/worker_cmdb_sync_queue.lock';
$lockHandle = fopen($lockFile, 'c+');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    echo "[SKIP] worker_cmdb_sync_queue: Eine andere Instanz läuft bereits (Überlappungsschutz aktiv)." . PHP_EOL;
    exit(0);
}

try {
    require_once $basePath . '/app/Core/Autoloader.php';
    Autoloader::register($basePath);
    Env::load($basePath . '/.env');
    date_default_timezone_set('UTC');

    $container = Container::getInstance();
    $container->singleton(PDO::class, static fn(): PDO => Database::getConnection());
    $container->singleton(ClockInterface::class, static fn(): ClockInterface => new SystemClock());

    /** @var ModuleManagementService $moduleService */
    $moduleService = $container->get(ModuleManagementService::class);
    if (!$moduleService->isEnabled(SystemModule::CMDB)) {
        echo "[SKIP] worker_cmdb_sync_queue: Modul 'CMDB' ist derzeit deaktiviert." . PHP_EOL;
        exit(0);
    }

    /** @var ExternalCmdbWriteBackService $writeBackService */
    $writeBackService = $container->get(ExternalCmdbWriteBackService::class);
    $result = $writeBackService->processPendingQueue(50);

    echo sprintf(
        "[%s UTC] [OK] worker_cmdb_sync_queue: %d Queue-Einträge verarbeitet (%d erfolgreich, %d fehlgeschlagen).%s",
        gmdate('Y-m-d H:i:s'),
        $result['processed'],
        $result['successful'],
        $result['failed'],
        PHP_EOL
    );
} catch (Throwable $e) {
    fwrite(STDERR, "[FEHLER] worker_cmdb_sync_queue: " . $e->getMessage() . PHP_EOL);
    exit(1);
} finally {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
}

