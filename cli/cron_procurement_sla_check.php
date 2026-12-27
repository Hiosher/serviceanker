<?php
declare(strict_types=1);

/**
 * ServiceAnker CLI-Worker: Zyklische Procurement-SLA-Überwachung & Eskalationsstufen (F-053)
 *
 * Einstiegspunkt für den Beschaffungs-SLA-Cronjob. Erwirbt einen exklusiven Dateisperr-Lock (flock),
 * um überlappende Läufe zu verhindern, und delegiert die Prüfung aller aktiven Gates auf
 * Vorwarnung (80%), SLA-Bruch (100%) und kritische Nachläufe (+2 Tage) an den AppProcurementSlaService.
 */

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Container;
use App\Core\Database;
use App\Core\Env;
use App\Core\EventDispatcher;
use App\Core\ProcessLock;
use App\Core\SystemClock;
use App\Enums\SystemModule;
use App\Services\AppProcurementSlaService;
use App\Services\ModuleManagementService;

require_once __DIR__ . '/bootstrap_cli.php';

$basePath = dirname(__DIR__);
$lock     = null;

try {
    $lock = ProcessLock::acquire('cron_procurement_sla_check', $basePath);
    if ($lock === null) {
        echo "[SKIP] cron_procurement_sla_check: Eine andere Instanz läuft bereits (Überlappungsschutz aktiv)." . PHP_EOL;
        exit(0);
    }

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
    if (!$moduleService->isEnabled(SystemModule::APP_PROCUREMENT)) {
        echo sprintf("[%s UTC] [SKIP] cron_procurement_sla_check: Modul Anwendungsbeschaffung ist deaktiviert.%s", gmdate('Y-m-d H:i:s'), PHP_EOL);
        exit(0);
    }

    /** @var AppProcurementSlaService $slaService */
    $slaService = $container->get(AppProcurementSlaService::class);
    $result     = $slaService->checkAndEscalateProcurementSlas();

    echo sprintf(
        "[%s UTC] [OK] cron_procurement_sla_check: %d aktive Gates geprüft | %d Vorwarnungen | %d SLA-Eskalationen versandt.%s",
        gmdate('Y-m-d H:i:s'),
        $result['checked'],
        $result['warningsSent'],
        $result['breachesRecorded'],
        PHP_EOL
    );
} catch (Throwable $e) {
    fwrite(STDERR, "[FEHLER] cron_procurement_sla_check: " . $e->getMessage() . PHP_EOL);
    exit(1);
} finally {
    $lock?->release();
}
