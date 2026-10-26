<?php
declare(strict_types=1);

/**
 * ServiceAnker CLI-Worker: IMAP E-Mail-Ingest inkl. Loop-Protection (Meilenstein 3 / Architekturregel 9)
 *
 * Einstiegspunkt für den Cronjob. Erwirbt einen exklusiven Dateisperr-Lock (flock)
 * gegen parallele Ausführung und delegiert den E-Mail-Import, die Loop-Filterung
 * sowie das Thread-Matching vollständig an den ImapIngestService.
 */

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Container;
use App\Core\Database;
use App\Core\Env;
use App\Core\EventDispatcher;
use App\Core\SystemClock;
use App\Services\ImapIngestService;

require_once __DIR__ . '/bootstrap_cli.php';

$basePath = dirname(__DIR__);
$lockDir  = $basePath . '/storage/logs';
if (!is_dir($lockDir)) {
    mkdir($lockDir, 0775, true);
}

$lockFile   = $lockDir . '/cron_mail_ingest.lock';
$lockHandle = fopen($lockFile, 'c+');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    echo "[SKIP] cron_mail_ingest: Eine andere Instanz läuft bereits (Überlappungsschutz aktiv)." . PHP_EOL;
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
    $container->singleton(
        \App\Services\MsGraphClientService::class,
        static fn(Container $c): \App\Services\MsGraphClientService => new \App\Services\MsGraphClientService(
            $c->get(ClockInterface::class)
        )
    );
    $container->singleton(
        \App\Services\Contracts\MsGraphClientInterface::class,
        static fn(Container $c): \App\Services\Contracts\MsGraphClientInterface => $c->get(\App\Services\MsGraphClientService::class)
    );

    /** @var \App\Services\ModuleManagementService $moduleService */
    $moduleService = new \App\Services\ModuleManagementService($container->get(PDO::class));
    if (!$moduleService->isEnabled(\App\Enums\SystemModule::TICKETING)) {
        echo sprintf(
            "[%s UTC] [INFO] cron_mail_ingest: Modul 'ticketing' ist deaktiviert. E-Mail-Ingest pausiert.%s",
            gmdate('Y-m-d H:i:s'),
            PHP_EOL
        );
        exit(0);
    }

    /** @var ImapIngestService $ingestService */
    $ingestService = $container->get(ImapIngestService::class);
    $result        = $ingestService->pollAllActiveMailboxes();

    echo sprintf(
        "[%s UTC] [OK] cron_mail_ingest: %d Mails abgerufen | %d neue Tickets | %d Thread-Antworten | %d Loop/Duplikat-Filter.%s",
        gmdate('Y-m-d H:i:s'),
        $result['polled'],
        $result['created'],
        $result['commented'],
        $result['suppressed'],
        PHP_EOL
    );
} catch (Throwable $e) {
    fwrite(STDERR, "[FEHLER] cron_mail_ingest: " . $e->getMessage() . PHP_EOL);
    exit(1);
} finally {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
}
