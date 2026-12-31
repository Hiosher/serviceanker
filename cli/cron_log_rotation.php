<?php
declare(strict_types=1);

/**
 * ServiceAnker CLI-Worker: Automatische Log-Rotation & Überlaufsicherung (F-096)
 *
 * Rotiert reguläre Logdateien (`storage/logs/*.log`, z. B. `php_error.log`, `worker.log`, `cron.log`)
 * datenbankunabhängig per `copytruncate` inkl. optionaler Gzip-Komprimierung sowie Retention-Pruning
 * historischer Installationsberichte (`install_report_*.{md,json}`).
 *
 * Aufruf:
 *   php cli/cron_log_rotation.php [--force]
 *   php bin/worker.php logs:rotate [--force]
 */

use App\Core\Env;
use App\Core\ProcessLock;
use App\DTOs\LogRotationConfigDto;
use App\Services\LogRotationService;

require_once __DIR__ . '/bootstrap_cli.php';

$basePath = dirname(__DIR__);
$logDir   = $basePath . '/storage/logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0770, true);
}

$lock = null;

try {
    // Log-Rotation muss zwingend datenbankunabhängig bleiben (F-096) -> strikt lokaler OS-flock
    $lock = ProcessLock::acquire('cron_log_rotation', $basePath, allowDbBackend: false);
    if ($lock === null) {
        echo "[SKIP] cron_log_rotation: Eine andere Instanz läuft bereits (Überlappungsschutz aktiv)." . PHP_EOL;
        exit(0);
    }

    Env::load($basePath . '/.env');
    date_default_timezone_set('UTC');

    $force = in_array('--force', array_slice($argv ?? [], 1), true);
    $config = LogRotationConfigDto::fromEnv();
    $service = new LogRotationService($logDir);
    $result = $service->rotate($config, $force);

    if ($result->errors !== []) {
        foreach ($result->errors as $err) {
            fwrite(STDERR, "[WARN] cron_log_rotation: {$err}" . PHP_EOL);
        }
    }

    if ($result->rotatedFiles > 0 || $result->deletedArchives > 0 || $result->prunedInstallReports > 0 || $force) {
        echo sprintf(
            "[%s UTC] [OK] cron_log_rotation: %d geprüft | %d rotiert | %d Alt-Archive & %d Install-Berichte bereinigt | %d Bytes freigegeben.%s",
            gmdate('Y-m-d H:i:s'),
            $result->scannedLogFiles,
            $result->rotatedFiles,
            $result->deletedArchives,
            $result->prunedInstallReports,
            $result->bytesFreed,
            PHP_EOL
        );
    }

    // Veraltete ungesperrte Einmal-Locks (osv_ci_sync_*.lock) & abgelöste Legacy-Locks sicher bereinigen
    ProcessLock::pruneStaleEphemeralLocks($basePath);
    // Abgelaufene Rate-Limit-Dateien gegen Disk-/Inode-Wachstum bereinigen (SA-AUD-M07)
    \App\Core\RateLimiter::pruneExpired(maxAgeSeconds: 3600, maxFilesPerPass: 2000);
} catch (Throwable $e) {
    fwrite(STDERR, "[FEHLER] cron_log_rotation: " . $e->getMessage() . PHP_EOL);
    exit(1);
} finally {
    $lock?->release();
}
