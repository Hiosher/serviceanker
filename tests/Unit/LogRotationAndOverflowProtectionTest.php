<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\DTOs\BareMetalSetupConfigDto;
use App\DTOs\LogRotationConfigDto;
use App\Services\BareMetalSetupService;
use App\Services\LogRotationService;
use App\Services\MaintenanceModeService;
use App\Services\SystemHealthService;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit- & Integrations-Testsuite für F-096: Automatische Log-Rotation & Überlaufschutz
 * (LogRotationService, CLI-Worker, Docker/PHP/Bare-Metal-Härtung & SystemHealthService).
 */
final class LogRotationAndOverflowProtectionTest
{
    private int $assertions = 0;
    private string $rootDir;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testConfigFromEnvDefaultsAndClamping();
        $this->testCopytruncateGzipAndMultiGenerationRotation();
        $this->testUncompressedAndMixedCompressionRotationAndSurplusPruning();
        $this->testForceRotationAndEmptyFileSkip();
        $this->testSymlinkAndLockFileContainment();
        $this->testInstallReportArchiveRetention();
        $this->testLogDirectorySummaryAndSystemHealthActionItems();
        $this->testInfrastructurePhpDockerBareMetalAndWorkerIntegration();

        echo "[OK] LogRotationAndOverflowProtectionTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException('Assertion fehlgeschlagen: ' . $message);
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(
                'Assertion fehlgeschlagen: ' . $message
                . ' | Erwartet: ' . var_export($expected, true)
                . ' | Tatsächlich: ' . var_export($actual, true)
            );
        }
    }

    private function createTempDir(): string
    {
        $dir = sys_get_temp_dir() . '/sa_logrot_' . bin2hex(random_bytes(5));
        mkdir($dir, 0700, true);
        return $dir;
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $entry;
            if (is_link($path) || is_file($path)) {
                @unlink($path);
            } elseif (is_dir($path)) {
                $this->removeDir($path);
            }
        }
        @rmdir($dir);
    }

    private function testConfigFromEnvDefaultsAndClamping(): void
    {
        $keys = ['LOG_MAX_SIZE_MB', 'LOG_MAX_FILES', 'LOG_COMPRESS', 'LOG_INSTALL_REPORT_RETENTION'];
        $backup = [];
        foreach ($keys as $k) {
            $backup[$k] = [getenv($k), $_ENV[$k] ?? null];
            putenv($k);
            unset($_ENV[$k]);
        }

        try {
            $defaults = LogRotationConfigDto::fromEnv();
            $this->assertSame(20 * 1024 * 1024, $defaults->maxSizeBytes, 'Default LOG_MAX_SIZE_MB ist 20 MiB');
            $this->assertSame(5, $defaults->maxFiles, 'Default LOG_MAX_FILES ist 5');
            $this->assertSame(true, $defaults->compress, 'Default LOG_COMPRESS ist true');
            $this->assertSame(10, $defaults->installReportRetention, 'Default LOG_INSTALL_REPORT_RETENTION ist 10');

            $_ENV['LOG_MAX_SIZE_MB'] = '0';
            $_ENV['LOG_MAX_FILES'] = '999';
            $_ENV['LOG_COMPRESS'] = 'false';
            $_ENV['LOG_INSTALL_REPORT_RETENTION'] = '-5';
            $clamped = LogRotationConfigDto::fromEnv();
            $this->assertSame(1 * 1024 * 1024, $clamped->maxSizeBytes, 'LOG_MAX_SIZE_MB wird auf mind. 1 MiB geklemmt');
            $this->assertSame(100, $clamped->maxFiles, 'LOG_MAX_FILES wird auf max. 100 geklemmt');
            $this->assertSame(false, $clamped->compress, 'LOG_COMPRESS=false wird korrekt ausgewertet');
            $this->assertSame(1, $clamped->installReportRetention, 'LOG_INSTALL_REPORT_RETENTION wird auf mind. 1 geklemmt');
        } finally {
            foreach ($keys as $k) {
                [$envVal, $superVal] = $backup[$k];
                if ($envVal !== false) {
                    putenv("{$k}={$envVal}");
                } else {
                    putenv($k);
                }
                if ($superVal !== null) {
                    $_ENV[$k] = $superVal;
                } else {
                    unset($_ENV[$k]);
                }
            }
        }
    }

    private function testCopytruncateGzipAndMultiGenerationRotation(): void
    {
        $dir = $this->createTempDir();
        try {
            $logPath = $dir . '/php_error.log';
            file_put_contents($logPath, 'small-entry');
            $service = new LogRotationService($dir);
            $cfg = new LogRotationConfigDto(maxSizeBytes: 100, maxFiles: 3, compress: true, installReportRetention: 5);

            // Unter Limit -> keine Rotation
            $res0 = $service->rotate($cfg);
            $this->assertSame(1, $res0->scannedLogFiles, '1 Logdatei gescannt');
            $this->assertSame(0, $res0->rotatedFiles, 'Datei unter Limit wird nicht rotiert');

            $originalInode = fileinode($logPath);
            $hasZlib = function_exists('gzopen') && function_exists('gzdecode');
            $ext = $hasZlib ? '.gz' : '';

            // 4 Rotationen bei maxFiles=3 -> älteste Generation wird gelöscht
            for ($round = 1; $round <= 4; $round++) {
                $payload = str_repeat("ROUND-{$round}-WARNING-LINE\n", 10);
                file_put_contents($logPath, $payload);
                $res = $service->rotate($cfg);
                $this->assertSame(1, $res->rotatedFiles, "Runde {$round} rotiert php_error.log");
                $this->assertSame(['php_error.log'], $res->rotatedNames, "Runde {$round} meldet php_error.log");
                $this->assertSame([], $res->errors, "Runde {$round} ohne Fehler");

                // copytruncate bewahrt Inode & trunkiert auf 0 Bytes
                clearstatcache(true, $logPath);
                $this->assertSame(0, filesize($logPath), "Runde {$round}: aktive Datei auf 0 Bytes trunkiert");
                $this->assertSame($originalInode, fileinode($logPath), "Runde {$round}: Inode bleibt via copytruncate erhalten");
            }

            $this->assertTrue(is_file("{$logPath}.1{$ext}"), 'Generation .1 existiert');
            $this->assertTrue(is_file("{$logPath}.2{$ext}"), 'Generation .2 existiert');
            $this->assertTrue(is_file("{$logPath}.3{$ext}"), 'Generation .3 existiert');
            $this->assertTrue(!file_exists("{$logPath}.4{$ext}") && !file_exists("{$logPath}.4"), 'Generation .4 wurde bereinigt');

            $readArchive = static function (string $path) use ($hasZlib): string {
                $raw = (string) file_get_contents($path);
                return $hasZlib ? (string) gzdecode($raw) : $raw;
            };
            $this->assertTrue(str_contains($readArchive("{$logPath}.1{$ext}"), 'ROUND-4-'), 'Generation .1 enthält Runde 4');
            $this->assertTrue(str_contains($readArchive("{$logPath}.2{$ext}"), 'ROUND-3-'), 'Generation .2 enthält Runde 3');
            $this->assertTrue(str_contains($readArchive("{$logPath}.3{$ext}"), 'ROUND-2-'), 'Generation .3 enthält Runde 2');
        } finally {
            $this->removeDir($dir);
        }
    }

    private function testUncompressedAndMixedCompressionRotationAndSurplusPruning(): void
    {
        $dir = $this->createTempDir();
        try {
            $logPath = $dir . '/worker.log';
            $service = new LogRotationService($dir);

            // Erst unkomprimiert rotieren
            file_put_contents($logPath, str_repeat('RAW-1', 30));
            $resRaw = $service->rotate(new LogRotationConfigDto(maxSizeBytes: 50, maxFiles: 3, compress: false));
            $this->assertSame(1, $resRaw->rotatedFiles, 'Unkomprimierte Rotation erfolgreich');
            $this->assertTrue(is_file("{$logPath}.1") && !file_exists("{$logPath}.1.gz"), 'Unkomprimiertes Archiv .1 angelegt');
            $this->assertSame(str_repeat('RAW-1', 30), (string) file_get_contents("{$logPath}.1"), 'Unkomprimierter Inhalt exakt erhalten');

            // Anschließend auf compress=true wechseln -> .1 wandert nach .2, neue Generation wird .1.gz (falls zlib aktiv)
            file_put_contents($logPath, str_repeat('GZ-2', 40));
            $resMix = $service->rotate(new LogRotationConfigDto(maxSizeBytes: 50, maxFiles: 3, compress: true));
            $this->assertSame(1, $resMix->rotatedFiles, 'Gemischte Rotation erfolgreich');
            $this->assertTrue(is_file("{$logPath}.2"), 'Vorheriges unkomprimiertes .1 wurde nach .2 verschoben');
            if (function_exists('gzopen')) {
                $this->assertTrue(is_file("{$logPath}.1.gz") && !file_exists("{$logPath}.1"), 'Keine doppelte .1 neben .1.gz');
            }

            // Überzählige Alt-Archive werden auch ohne aktive Rotation bereinigt (z. B. nach Reduktion von LOG_MAX_FILES)
            file_put_contents("{$logPath}.4.gz", 'old-4');
            file_put_contents("{$logPath}.5", 'old-5');
            $resPrune = $service->rotate(new LogRotationConfigDto(maxSizeBytes: 5000, maxFiles: 2, compress: true));
            $this->assertSame(0, $resPrune->rotatedFiles, 'Aktive leere Datei nicht rotiert');
            $this->assertSame(2, $resPrune->deletedArchives, '2 überzählige Alt-Archive (.4.gz, .5) bereinigt');
            $this->assertTrue(!file_exists("{$logPath}.4.gz") && !file_exists("{$logPath}.5"), 'Überzählige Archive entfernt');
        } finally {
            $this->removeDir($dir);
        }
    }

    private function testForceRotationAndEmptyFileSkip(): void
    {
        $dir = $this->createTempDir();
        try {
            $emptyLog = $dir . '/empty.log';
            $tinyLog  = $dir . '/tiny.log';
            file_put_contents($emptyLog, '');
            file_put_contents($tinyLog, "one-line\n");

            $service = new LogRotationService($dir);
            $res = $service->rotate(new LogRotationConfigDto(maxSizeBytes: 1024 * 1024, maxFiles: 3, compress: false), force: true);

            $this->assertSame(2, $res->scannedLogFiles, 'Beide Logdateien gescannt');
            $this->assertSame(1, $res->rotatedFiles, 'Nur nicht-leere Datei bei --force rotiert');
            $this->assertSame(['tiny.log'], $res->rotatedNames, 'tiny.log rotiert, empty.log übersprungen');
            $this->assertTrue(!file_exists("{$emptyLog}.1"), 'Für leere Datei wird kein Archiv angelegt');
            $this->assertSame("one-line\n", (string) file_get_contents("{$tinyLog}.1"), 'tiny.log.1 enthält Inhalt');
        } finally {
            $this->removeDir($dir);
        }
    }

    private function testSymlinkAndLockFileContainment(): void
    {
        $dir = $this->createTempDir();
        $outsideDir = $this->createTempDir();
        try {
            $outsideTarget = $outsideDir . '/sensitive.txt';
            file_put_contents($outsideTarget, str_repeat('SECRET', 50));
            @symlink($outsideTarget, $dir . '/linked.log');

            $lockFile = $dir . '/cron_sla_check.lock';
            file_put_contents($lockFile, str_repeat('LOCK', 50));

            $service = new LogRotationService($dir);
            $res = $service->rotate(new LogRotationConfigDto(maxSizeBytes: 10, maxFiles: 3, compress: false));

            $this->assertSame(0, $res->scannedLogFiles, 'Symlinks und .lock-Dateien werden nicht als Logdateien gezählt');
            $this->assertSame(0, $res->rotatedFiles, 'Keine Rotation für Symlinks oder .lock');
            $this->assertSame(str_repeat('SECRET', 50), (string) file_get_contents($outsideTarget), 'Externes Symlink-Ziel bleibt unberührt');
            $this->assertSame(str_repeat('LOCK', 50), (string) file_get_contents($lockFile), '.lock-Datei bleibt unberührt');
        } finally {
            $this->removeDir($dir);
            $this->removeDir($outsideDir);
        }
    }

    private function testInstallReportArchiveRetention(): void
    {
        $dir = $this->createTempDir();
        try {
            $timestamps = ['20260101_010000', '20260201_010000', '20260301_010000', '20260401_010000', '20260501_010000'];
            foreach ($timestamps as $ts) {
                file_put_contents("{$dir}/install_report_{$ts}.md", "# Report {$ts}\n");
                file_put_contents("{$dir}/install_report_{$ts}.json", '{"ts":"' . $ts . '"}');
            }

            $service = new LogRotationService($dir);
            $res = $service->rotate(new LogRotationConfigDto(maxSizeBytes: 1024 * 1024, maxFiles: 5, compress: true, installReportRetention: 2));

            $this->assertSame(6, $res->prunedInstallReports, '6 ältere Installationsbericht-Archive (3 md + 3 json) bereinigt');
            $this->assertTrue(is_file("{$dir}/install_report_20260501_010000.md"), 'Neuester MD-Bericht erhalten');
            $this->assertTrue(is_file("{$dir}/install_report_20260401_010000.md"), 'Zweitneuester MD-Bericht erhalten');
            $this->assertTrue(!file_exists("{$dir}/install_report_20260301_010000.md"), 'Drittältester MD-Bericht entfernt');
            $this->assertTrue(is_file("{$dir}/install_report_20260501_010000.json"), 'Neuester JSON-Bericht erhalten');
            $this->assertTrue(!file_exists("{$dir}/install_report_20260101_010000.json"), 'Ältester JSON-Bericht entfernt');
        } finally {
            $this->removeDir($dir);
        }
    }

    private function testLogDirectorySummaryAndSystemHealthActionItems(): void
    {
        $dir = $this->createTempDir();
        try {
            $service = new LogRotationService($dir);
            $cfg = new LogRotationConfigDto(maxSizeBytes: 100, maxFiles: 2, compress: true);

            file_put_contents($dir . '/php_error.log', str_repeat('a', 50));
            $ok = $service->getLogDirectorySummary($cfg);
            $this->assertSame('ok', $ok['status'], 'Kleine Logdatei ergibt Status ok');
            $this->assertSame('php_error.log', $ok['largest_file'], 'Größte Datei korrekt gemeldet');

            file_put_contents($dir . '/php_error.log', str_repeat('a', 250));
            $warn = $service->getLogDirectorySummary($cfg);
            $this->assertSame('warning', $warn['status'], 'Aktive Logdatei >= 2x Limit ergibt warning');

            file_put_contents($dir . '/php_error.log', str_repeat('a', 550));
            $danger = $service->getLogDirectorySummary($cfg);
            $this->assertSame('danger', $danger['status'], 'Aktive Logdatei >= 5x Limit ergibt danger');

            $healthSvc = new SystemHealthService(null, $this->rootDir);
            $actions = $healthSvc->buildActionItems(
                phpInfo:        ['status' => 'ok'],
                extensionsInfo: ['items' => []],
                databaseInfo:   ['status' => 'ok', 'connected' => true, 'pending_migrations' => 0],
                storageInfo:    [
                    'unwritable_paths'   => [],
                    'disk_status'        => 'ok',
                    'logs_status'        => 'warning',
                    'logs_total_human'   => '64 MB',
                    'logs_largest_file'  => 'php_error.log',
                    'logs_largest_human' => '48 MB',
                ],
            );
            $hasLogAction = false;
            foreach ($actions as $act) {
                if (str_contains((string) ($act['title'] ?? ''), 'storage/logs/')) {
                    $hasLogAction = true;
                    $cmds = array_column($act['steps'], 'command');
                    $this->assertTrue(in_array('php bin/worker.php logs:rotate --force', $cmds, true), 'Health-Action empfiehlt php bin/worker.php logs:rotate --force');
                }
            }
            $this->assertTrue($hasLogAction, 'SystemHealthService erzeugt Handlungsempfehlung bei großen Logs');
        } finally {
            $this->removeDir($dir);
        }
    }

    private function testInfrastructurePhpDockerBareMetalAndWorkerIntegration(): void
    {
        // 1. docker/php-security.ini: Wiederholungsdämpfung aktiv
        $phpIni = (string) file_get_contents($this->rootDir . '/docker/php-security.ini');
        $this->assertTrue(str_contains($phpIni, 'ignore_repeated_errors = On'), 'php-security.ini aktiviert ignore_repeated_errors');
        $this->assertTrue(str_contains($phpIni, 'ignore_repeated_source = On'), 'php-security.ini aktiviert ignore_repeated_source');

        // 2. docker-compose.yml: logging json-file Limits für alle 4 Services
        $compose = (string) file_get_contents($this->rootDir . '/docker-compose.yml');
        $this->assertSame(4, substr_count($compose, 'driver: "json-file"'), 'docker-compose.yml begrenzt json-file Logging für alle 4 Services');
        $this->assertSame(4, substr_count($compose, 'DOCKER_LOG_MAX_SIZE:-10m'), 'docker-compose.yml setzt max-size 10m Default für alle 4 Services');
        $this->assertSame(4, substr_count($compose, 'DOCKER_LOG_MAX_FILE:-5'), 'docker-compose.yml setzt max-file 5 Default für alle 4 Services');

        // 3. bin/worker.php list-periodic enthält cron_log_rotation.php & logs:rotate Subkommando
        $workerSrc = (string) file_get_contents($this->rootDir . '/bin/worker.php');
        $this->assertTrue(str_contains($workerSrc, "'cron_log_rotation.php'"), 'bin/worker.php registriert cron_log_rotation.php als periodischen Job');
        $this->assertTrue(str_contains($workerSrc, "case 'logs:rotate':"), 'bin/worker.php stellt Subkommando logs:rotate bereit');

        $cronSrc = (string) file_get_contents($this->rootDir . '/cli/cron_log_rotation.php');
        $this->assertTrue(str_contains($cronSrc, 'bootstrap_cli.php'), 'cli/cron_log_rotation.php nutzt bootstrap_cli.php (CliGuard)');
        $this->assertTrue(
            str_contains($cronSrc, 'ProcessLock::acquire') || str_contains($cronSrc, 'LOCK_EX | LOCK_NB'),
            'cli/cron_log_rotation.php nutzt exklusiven Überlappungs-Lock'
        );
        $this->assertTrue(str_contains($cronSrc, 'allowDbBackend: false'), 'cli/cron_log_rotation.php bleibt strikt datenbankunabhängig');

        // 4. BareMetalSetupService logrotate-Vorlage enthält maxsize & copytruncate
        $tmpDir = $this->createTempDir();
        try {
            $bareMetal = new BareMetalSetupService($tmpDir);
            $files = $bareMetal->generateConfigurations(new BareMetalSetupConfigDto(basePath: $tmpDir));
            $this->assertTrue(str_contains($files->logrotateConfig, 'maxsize 25M'), 'Bare-Metal logrotate-Vorlage enthält maxsize 25M');
            $this->assertTrue(str_contains($files->logrotateConfig, 'copytruncate'), 'Bare-Metal logrotate-Vorlage enthält copytruncate');
        } finally {
            $this->removeDir($tmpDir);
        }

        // 5. MaintenanceModeService überwacht cron_log_rotation.lock
        $maint = new MaintenanceModeService(basePath: $this->rootDir);
        $locks = $maint->checkWorkerLocks();
        $keys = array_column($locks['workers'] ?? $locks['items'] ?? [], 'key');
        $this->assertTrue(in_array('cron_log_rotation', $keys, true), 'MaintenanceModeService überwacht cron_log_rotation.lock');
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new LogRotationAndOverflowProtectionTest())->runAll();
}
