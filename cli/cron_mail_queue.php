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
use App\Core\SystemClock;
use App\Services\SmtpQueueService;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Dieses Skript darf ausschließlich über die Kommandozeile (CLI) ausgeführt werden.');
}

$basePath = dirname(__DIR__);
$lockDir  = $basePath . '/storage/logs';
if (!is_dir($lockDir)) {
    mkdir($lockDir, 0775, true);
}

$lockFile   = $lockDir . '/cron_mail_queue.lock';
$lockHandle = fopen($lockFile, 'c+');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    echo "[SKIP] cron_mail_queue: Eine andere Instanz läuft bereits (Überlappungsschutz aktiv)." . PHP_EOL;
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

    /** @var SmtpQueueService $queueService */
    $queueService = $container->get(SmtpQueueService::class);
    $result       = $queueService->processBatch(25);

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
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
}
