<?php
declare(strict_types=1);

/**
 * ServiceAnker CLI-Worker: Fällige Ticket-Wiedervorlagen auslösen (F-122)
 *
 * Prüft zyklisch geplante Wiedervorlagen (`status = scheduled AND due_at <= NOW`),
 * markiert fällige Termine atomar als `due`, führt bei Bedarf einen stillen internen
 * Rückwechsel von Warten auf In Bearbeitung durch (ohne Melder-Mail), erstellt einen
 * kompakten internen Verlaufs- & Audit-Eintrag und reiht einmalig die Fälligkeits-E-Mail ein.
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
use App\Services\TicketFollowUpService;

require_once __DIR__ . '/bootstrap_cli.php';

$basePath = dirname(__DIR__);
$lock     = null;

try {
    $lock = ProcessLock::acquire('cron_ticket_follow_up', $basePath);
    if ($lock === null) {
        echo "[SKIP] cron_ticket_follow_up: Eine andere Instanz läuft bereits (Überlappungsschutz aktiv)." . PHP_EOL;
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
        echo sprintf("[%s UTC] [SKIP] cron_ticket_follow_up: Modul Ticketing ist deaktiviert.%s", gmdate('Y-m-d H:i:s'), PHP_EOL);
        exit(0);
    }

    /** @var TicketFollowUpService $followUpService */
    $followUpService = $container->get(TicketFollowUpService::class);
    $result          = $followUpService->processDueFollowUps();

    if ($result->skippedDisabled > 0) {
        echo sprintf("[%s UTC] [SKIP] cron_ticket_follow_up: Ticket-Wiedervorlagen sind in den Einstellungen deaktiviert.%s", gmdate('Y-m-d H:i:s'), PHP_EOL);
        exit(0);
    }

    echo sprintf(
        "[%s UTC] [OK] cron_ticket_follow_up: %d geprüft | %d fällig ausgelöst | %d still zurückgesetzt | %d E-Mails eingereiht | %d abgeschlossene bereinigt | %d Konflikte.%s",
        gmdate('Y-m-d H:i:s'),
        $result->checked,
        $result->triggered,
        $result->autoResumed,
        $result->emailsQueued,
        $result->cleanedClosed,
        $result->conflicts,
        PHP_EOL
    );
} catch (Throwable $e) {
    fwrite(STDERR, "[FEHLER] cron_ticket_follow_up: " . $e->getMessage() . PHP_EOL);
    exit(1);
} finally {
    $lock?->release();
}
