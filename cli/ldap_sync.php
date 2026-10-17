<?php
declare(strict_types=1);

/**
 * ServiceAnker CLI-Worker: Zyklischer LDAP/AD-Benutzerabgleich (F-003 / Architekturregel 9)
 *
 * Einstiegspunkt für den Cronjob. Erwirbt einen exklusiven Dateisperr-Lock (flock),
 * um überlappende Läufe zu verhindern, und delegiert die Synchronisation vollständig
 * an den LdapSyncService.
 */

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Container;
use App\Core\Database;
use App\Core\Env;
use App\Core\EventDispatcher;
use App\Core\SystemClock;
use App\Services\Contracts\LdapClientInterface;
use App\Services\LdapClientService;
use App\Services\LdapSyncService;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Dieses Skript darf ausschließlich über die Kommandozeile (CLI) ausgeführt werden.');
}

$basePath = dirname(__DIR__);
$lockDir  = $basePath . '/storage/locks';
if (!is_dir($lockDir)) {
    mkdir($lockDir, 0775, true);
}

$lockFile   = $lockDir . '/ldap_sync.lock';
$lockHandle = fopen($lockFile, 'c+');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    echo "[SKIP] ldap_sync: Eine andere Instanz läuft bereits (Überlappungsschutz aktiv)." . PHP_EOL;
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
        LdapClientInterface::class,
        static fn(Container $c): LdapClientInterface => $c->get(LdapClientService::class)
    );

    /** @var LdapSyncService $syncService */
    $syncService = $container->get(LdapSyncService::class);
    $result      = $syncService->sync(null);

    echo sprintf(
        "[%s UTC] [%s] ldap_sync in %.2fs: %d importiert | %d aktualisiert | %d deaktiviert | %d übersprungen%s",
        gmdate('Y-m-d H:i:s'),
        strtoupper($result->status->value),
        $result->durationSeconds,
        $result->usersImported,
        $result->usersUpdated,
        $result->usersDeactivated,
        $result->usersSkipped,
        PHP_EOL
    );

    if (!empty($result->errors)) {
        foreach ($result->errors as $err) {
            echo "  [ERROR] " . $err . PHP_EOL;
        }
    }
    if (!empty($result->warnings)) {
        foreach ($result->warnings as $warn) {
            echo "  [WARN]  " . $warn . PHP_EOL;
        }
    }

    $exitCode = $result->status === \App\Enums\LdapSyncStatus::FAILED ? 1 : 0;
} catch (Throwable $e) {
    echo sprintf(
        "[%s UTC] [FATAL] ldap_sync abgebrochen: %s in %s:%d%s",
        gmdate('Y-m-d H:i:s'),
        $e->getMessage(),
        $e->getFile(),
        $e->getLine(),
        PHP_EOL
    );
    $exitCode = 1;
} finally {
    if (is_resource($lockHandle)) {
        flock($lockHandle, LOCK_UN);
        fclose($lockHandle);
    }
}

exit($exitCode);
