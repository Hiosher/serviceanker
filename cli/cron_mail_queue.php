<?php
declare(strict_types=1);

/**
 * ServiceAnker CLI-Worker: Asynchrone SMTP-Versand-Queue (Meilenstein 3 / Architekturregel 9)
 *
 * Einstiegspunkt für den Cronjob. Erwirbt einen exklusiven Dateisperr-Lock (flock)
 * gegen doppelten Versand und delegiert die Abarbeitung der `mail_queue`-Tabelle
 * vollständig an den SmtpQueueService.
 */

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Container;
use App\Core\Database;
use App\Core\Env;
use App\Core\EventDispatcher;
use App\Core\ProcessLock;
use App\Core\SystemClock;
use App\Services\SmtpQueueService;

require_once __DIR__ . '/bootstrap_cli.php';

$basePath = dirname(__DIR__);
$lock     = null;

try {
    $lock = ProcessLock::acquire('cron_mail_queue', $basePath);
    if ($lock === null) {
        echo "[SKIP] cron_mail_queue: Eine andere Instanz läuft bereits (Überlappungsschutz aktiv)." . PHP_EOL;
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
        \App\Services\MsGraphClientService::class,
        static fn(Container $c): \App\Services\MsGraphClientService => new \App\Services\MsGraphClientService(
            $c->get(ClockInterface::class)
        )
    );
    $container->singleton(
        \App\Services\Contracts\MsGraphClientInterface::class,
        static fn(Container $c): \App\Services\Contracts\MsGraphClientInterface => $c->get(\App\Services\MsGraphClientService::class)
    );

    $rawBatchSize = Env::get('MAIL_QUEUE_BATCH_SIZE', '50');
    $batchSize = is_numeric($rawBatchSize) ? max(1, min(500, (int) $rawBatchSize)) : 50;

    /** @var SmtpQueueService $queueService */
    $queueService = $container->get(SmtpQueueService::class);
    $result       = $queueService->processBatch($batchSize);

    echo sprintf(
        "[%s UTC] [OK] cron_mail_queue: %d Queue-Einträge verarbeitet | %d versendet | %d fehlgeschlagen.%s",
        gmdate('Y-m-d H:i:s'),
        $result['processed'],
        $result['sent'],
        $result['failed'],
        PHP_EOL
    );
} catch (Throwable $e) {
    fwrite(STDERR, "[FEHLER] cron_mail_queue: " . $e->getMessage() . PHP_EOL);
    exit(1);
} finally {
    $lock?->release();
}
