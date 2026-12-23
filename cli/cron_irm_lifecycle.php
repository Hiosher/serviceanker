<?php
declare(strict_types=1);

/**
 * ServiceAnker CLI-Worker: IRM Lifecycle, Fristenüberwachung & Rezertifizierungs-Turnus (F-014 / F-105)
 *
 * Einstiegspunkt für den täglichen Cronjob. Erwirbt einen exklusiven Dateisperr-Lock (flock),
 * stößt das Deprovisioning für abgelaufene befristete Berechtigungen an und führt den
 * periodischen Rezertifizierungs-Turnuslauf (Auto-Start, Snapshot-Erinnerungen, Eskalationen) aus.
 */

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Container;
use App\Core\Database;
use App\Core\Env;
use App\Core\EventDispatcher;
use App\Core\SystemClock;
use App\Enums\SystemModule;
use App\Services\IrmLifecycleService;
use App\Services\ModuleManagementService;

require_once __DIR__ . '/bootstrap_cli.php';

$basePath = dirname(__DIR__);
$lockDir  = $basePath . '/storage/locks';
if (!is_dir($lockDir)) {
    mkdir($lockDir, 0775, true);
}

$lockFile   = $lockDir . '/cron_irm_lifecycle.lock';
$lockHandle = fopen($lockFile, 'c+');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    echo "[SKIP] cron_irm_lifecycle: Eine andere Instanz läuft bereits (Überlappungsschutz aktiv)." . PHP_EOL;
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
    $container->singleton(
        EventDispatcher::class,
        static fn(Container $c): EventDispatcher => EventDispatcher::createWithDefaultListeners($c)
    );

    /** @var ModuleManagementService $moduleService */
    $moduleService = $container->get(ModuleManagementService::class);
    if (!$moduleService->isEnabled(SystemModule::IRM)) {
        echo "[SKIP] cron_irm_lifecycle: Modul 'Identity & Rights Management (IRM)' ist derzeit deaktiviert." . PHP_EOL;
        exit(0);
    }

    /** @var IrmLifecycleService $lifecycleService */
    $lifecycleService = $container->get(IrmLifecycleService::class);
    $result           = $lifecycleService->expireTemporaryEntitlements();
    $scheduleResult   = $lifecycleService->processScheduledCertifications();

    echo sprintf(
        "[%s UTC] [OK] cron_irm_lifecycle: %d befristete Berechtigungen abgelaufen | Turnusse geprüft: %d, Kampagnen gestartet: %d, wartend auf Snapshot: %d, blockiert: %d, E-Mails eingereiht: %d.%s",
        gmdate('Y-m-d H:i:s'),
        $result['expired'],
        $scheduleResult['checked'],
        $scheduleResult['started'],
        $scheduleResult['awaiting_snapshot'],
        $scheduleResult['blocked'],
        $scheduleResult['emails_queued'],
        PHP_EOL
    );
} catch (Throwable $e) {
    fwrite(STDERR, "[FEHLER] cron_irm_lifecycle: " . $e->getMessage() . PHP_EOL);
    exit(1);
} finally {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
}
