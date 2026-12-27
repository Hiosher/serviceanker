<?php
declare(strict_types=1);

/**
 * ServiceAnker CLI-Worker: Zyklische SLA-Überwachung (Meilenstein 3 / Architekturregel 9)
 *
 * Einstiegspunkt für den Cronjob. Erwirbt einen exklusiven Dateisperr-Lock (flock),
 * um überlappende Läufe zu verhindern, und delegiert die Prüfung auf Vorwarnstufen
 * und SLA-Brüche (Breaches) vollständig an den SlaCalculatorService.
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
use App\Services\ModuleManagementService;
use App\Services\SlaCalculatorService;

require_once __DIR__ . '/bootstrap_cli.php';

$basePath = dirname(__DIR__);
$lock     = null;

try {
    $lock = ProcessLock::acquire('cron_sla_check', $basePath);
    if ($lock === null) {
        echo "[SKIP] cron_sla_check: Eine andere Instanz läuft bereits (Überlappungsschutz aktiv)." . PHP_EOL;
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
    if (!$moduleService->isEnabled(SystemModule::TICKETING)) {
        echo sprintf("[%s UTC] [SKIP] cron_sla_check: Modul Ticketing ist deaktiviert.%s", gmdate('Y-m-d H:i:s'), PHP_EOL);
        exit(0);
    }

    /** @var SlaCalculatorService $slaService */
    $slaService = $container->get(SlaCalculatorService::class);
    $result     = $slaService->checkAndEscalateActiveTickets();

    echo sprintf(
        "[%s UTC] [OK] cron_sla_check: %d offene Tickets geprüft | %d Vorwarnungen | %d SLA-Brüche eskaliert.%s",
        gmdate('Y-m-d H:i:s'),
        $result['checked'],
        $result['warningsSent'],
        $result['breachesRecorded'],
        PHP_EOL
    );
} catch (Throwable $e) {
    fwrite(STDERR, "[FEHLER] cron_sla_check: " . $e->getMessage() . PHP_EOL);
    exit(1);
} finally {
    $lock?->release();
}
