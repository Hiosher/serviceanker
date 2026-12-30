<?php
declare(strict_types=1);

/**
 * ServiceAnker CLI-Worker: Asynchrone IRM Provisioning-Queue (F-014 / Architekturregel 9)
 *
 * Einstiegspunkt für den Cronjob. Erwirbt einen exklusiven Dateisperr-Lock (flock)
 * gegen parallele Ausführung und delegiert die Abarbeitung der `irm_provisioning_queue`-Tabelle
 * vollständig an den IrmProvisioningService (LDAP-Konnektor & Berechtigungsmanager-Tickets).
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
use App\Services\IrmProvisioningService;
use App\Services\ModuleManagementService;

require_once __DIR__ . '/bootstrap_cli.php';

$basePath = dirname(__DIR__);
$lock     = null;

try {
    $lock = ProcessLock::acquire('cron_irm_provision', $basePath);
    if ($lock === null) {
        echo "[SKIP] cron_irm_provision: Eine andere Instanz läuft bereits (Überlappungsschutz aktiv)." . PHP_EOL;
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
    $container->singleton(
        \App\Services\Contracts\LdapClientInterface::class,
        static fn(Container $c): \App\Services\Contracts\LdapClientInterface => $c->get(\App\Services\LdapClientService::class)
    );

    /** @var ModuleManagementService $moduleService */
    $moduleService = $container->get(ModuleManagementService::class);
    if (!$moduleService->isEnabled(SystemModule::IRM)) {
        echo sprintf("[%s UTC] [SKIP] cron_irm_provision: Modul Identitäts- & Berechtigungsmanagement (IRM) ist deaktiviert.%s", gmdate('Y-m-d H:i:s'), PHP_EOL);
        exit(0);
    }

    /** @var IrmProvisioningService $provService */
    $provService = $container->get(IrmProvisioningService::class);
    $result      = $provService->processBatch(50);

    echo sprintf(
        "[%s UTC] [OK] cron_irm_provision: %d Jobs verarbeitet | %d vergeben | %d entzogen | %d warten auf 4AP | %d manuelle Tickets | %d fehlgeschlagen.%s",
        gmdate('Y-m-d H:i:s'),
        $result['processed'],
        $result['granted'],
        $result['revoked'],
        $result['awaiting_approval'] ?? 0,
        $result['manual_tickets'],
        $result['failed'],
        PHP_EOL
    );
} catch (Throwable $e) {
    fwrite(STDERR, "[FEHLER] cron_irm_provision: " . $e->getMessage() . PHP_EOL);
    exit(1);
} finally {
    $lock?->release();
}
