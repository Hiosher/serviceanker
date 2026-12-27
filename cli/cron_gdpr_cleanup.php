<?php
declare(strict_types=1);

/**
 * ServiceAnker CLI-Worker: Nächtliche DSGVO-Bereinigung & Pseudonymisierung (Meilenstein 5 / Architekturregel 9)
 *
 * Erwirbt einen exklusiven Dateisperr-Lock (flock) gegen parallele Läufe und delegiert
 * die Bereinigung von Altdaten und inaktiven Konten an den GdprAnonymizerService.
 */

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Container;
use App\Core\Database;
use App\Core\Env;
use App\Core\EventDispatcher;
use App\Core\ProcessLock;
use App\Core\SystemClock;
use App\DTOs\GdprAnonymizationRequestDto;
use App\Services\GdprAnonymizerService;

require_once __DIR__ . '/bootstrap_cli.php';

$basePath = dirname(__DIR__);
$lock     = null;

try {
    $lock = ProcessLock::acquire('cron_gdpr_cleanup', $basePath);
    if ($lock === null) {
        echo "[SKIP] cron_gdpr_cleanup: Eine andere Instanz läuft bereits (Überlappungsschutz aktiv)." . PHP_EOL;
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

    $retentionDays = (int) Env::get('GDPR_RETENTION_DAYS', '365');

    /** @var GdprAnonymizerService $gdprService */
    $gdprService = $container->get(GdprAnonymizerService::class);
    $result      = $gdprService->runCleanup(new GdprAnonymizationRequestDto(
        retentionDays:      $retentionDays,
        dryRun:             false,
        triggeredByUserId:  0,
    ));

    $statusTag = $result->success ? '[OK]' : '[WARN]';
    echo sprintf(
        "[%s UTC] %s cron_gdpr_cleanup: %d Benutzer pseudonymisiert | %d Tickets bereinigt | %d Anhänge gelöscht.%s",
        gmdate('Y-m-d H:i:s'),
        $statusTag,
        $result->usersAnonymized,
        $result->ticketsScrubbed,
        $result->attachmentsDeleted,
        PHP_EOL
    );
} catch (Throwable $e) {
    fwrite(STDERR, sprintf("[%s UTC] [FEHLER] cron_gdpr_cleanup: %s%s", gmdate('Y-m-d H:i:s'), $e->getMessage(), PHP_EOL));
    exit(1);
} finally {
    $lock?->release();
}
