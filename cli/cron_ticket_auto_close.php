<?php
declare(strict_types=1);

/**
 * ServiceAnker CLI-Worker: Automatisches Schließen gelöster Tickets (F-112)
 *
 * Prüft zyklisch gelöste Tickets (status = resolved) gegen die unter /admin/transitions
 * konfigurierte Auto-Close-Frist, versendet bei aktivierter Vorwarnung einmalig eine
 * Erinnerungs-E-Mail (inkl. Altticket-Schonfrist) und schließt fällige Tickets atomar
 * inkl. Systemkommentar, Audit-Log und Domain-Event.
 */

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Container;
use App\Core\Database;
use App\Core\Env;
use App\Core\EventDispatcher;
use App\Core\SystemClock;
use App\Enums\SystemModule;
use App\Services\ModuleManagementService;
use App\Services\TicketAutoCloseService;

require_once __DIR__ . '/bootstrap_cli.php';

$basePath = dirname(__DIR__);
$lockDir  = $basePath . '/storage/logs';
if (!is_dir($lockDir)) {
    mkdir($lockDir, 0775, true);
}

$lockFile   = $lockDir . '/cron_ticket_auto_close.lock';
$lockHandle = fopen($lockFile, 'c+');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    echo "[SKIP] cron_ticket_auto_close: Eine andere Instanz läuft bereits (Überlappungsschutz aktiv)." . PHP_EOL;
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
    if (!$moduleService->isEnabled(SystemModule::TICKETING)) {
        echo sprintf("[%s UTC] [SKIP] cron_ticket_auto_close: Modul Ticketing ist deaktiviert.%s", gmdate('Y-m-d H:i:s'), PHP_EOL);
        exit(0);
    }

    /** @var TicketAutoCloseService $autoCloseService */
    $autoCloseService = $container->get(TicketAutoCloseService::class);
    $result           = $autoCloseService->processDueTickets();

    echo sprintf(
        "[%s UTC] [OK] cron_ticket_auto_close: %d gelöste Tickets geprüft | %d Vorwarnungen | %d automatisch geschlossen | %d ausgenommen | %d blockiert | %d Konflikte.%s",
        gmdate('Y-m-d H:i:s'),
        $result->checked,
        $result->warningsSent,
        $result->closed,
        $result->skippedExempt,
        $result->skippedBlocked,
        $result->conflicts,
        PHP_EOL
    );
} catch (Throwable $e) {
    fwrite(STDERR, "[FEHLER] cron_ticket_auto_close: " . $e->getMessage() . PHP_EOL);
    exit(1);
} finally {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
}
