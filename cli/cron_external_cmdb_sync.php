<?php
declare(strict_types=1);

/**
 * ServiceAnker CLI-Worker: Periodischer Inbound-Sync externer CMDBs
 * Feature: F-045 - Bidirektionaler externer CMDB-Connector & i-doit-Integration
 *
 * Ruft zyklisch alle aktiven externen CMDB-Connectors ab und synchronisiert
 * Konfigurationselemente in den lokalen Shadow-Cache.
 */

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Container;
use App\Core\Database;
use App\Core\Env;
use App\Core\SystemClock;
use App\Enums\SystemModule;
use App\Repositories\CmdbExternalConnectorRepository;
use App\Services\ExternalCmdbSyncService;
use App\Services\ModuleManagementService;

require_once __DIR__ . '/bootstrap_cli.php';

$basePath = dirname(__DIR__);
$lockDir  = $basePath . '/storage/logs';
if (!is_dir($lockDir)) {
    mkdir($lockDir, 0775, true);
}

$lockFile   = $lockDir . '/cron_external_cmdb_sync.lock';
$lockHandle = fopen($lockFile, 'c+');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    echo "[SKIP] cron_external_cmdb_sync: Eine andere Instanz läuft bereits (Überlappungsschutz aktiv)." . PHP_EOL;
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
        echo "[SKIP] cron_external_cmdb_sync: Modul 'CMDB' ist derzeit deaktiviert." . PHP_EOL;
        exit(0);
    }

    /** @var CmdbExternalConnectorRepository $connectorRepo */
    $connectorRepo = $container->get(CmdbExternalConnectorRepository::class);
    $connectors = $connectorRepo->findAll(onlyActive: true);

    if (empty($connectors)) {
        echo "[INFO] cron_external_cmdb_sync: Keine aktiven externen CMDB-Connectors konfiguriert." . PHP_EOL;
        exit(0);
    }

    /** @var ExternalCmdbSyncService $syncService */
    $syncService = $container->get(ExternalCmdbSyncService::class);

    foreach ($connectors as $connector) {
        echo sprintf("[%s UTC] Starte Synchronisation für Connector '%s' (#%d)..." . PHP_EOL, gmdate('Y-m-d H:i:s'), $connector->name, $connector->id);
        $res = $syncService->syncConnector($connector->id);
        echo sprintf(
            "[%s UTC] [OK] Connector '%s': %d empfangen | %d neu angelegt | %d aktualisiert | %d Konflikte.%s",
            gmdate('Y-m-d H:i:s'),
            $connector->name,
            $res['total'],
            $res['created'],
            $res['updated'],
            $res['conflicts'],
            PHP_EOL
        );
    }
} catch (Throwable $e) {
    fwrite(STDERR, "[FEHLER] cron_external_cmdb_sync: " . $e->getMessage() . PHP_EOL);
    exit(1);
} finally {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
}

