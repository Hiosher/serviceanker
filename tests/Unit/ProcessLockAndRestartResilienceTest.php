<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ProcessLock;
use App\Core\Request;
use App\Core\Session;
use App\DTOs\BareMetalSetupConfigDto;
use App\Middleware\MaintenanceModeMiddleware;
use App\Services\BareMetalSetupService;
use App\Services\MaintenanceModeService;
use App\Services\SystemHealthService;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

/**
 * Unit- & Integrations-Testsuite für App\Core\ProcessLock, unsaubere Neustarts,
 * Rechtefehler-Transparenz, Multi-DBMS-Advisory-Locks, Stale-Lock-Hygiene & Demo-Reset-Self-Healing.
 */
final class ProcessLockAndRestartResilienceTest
{
    private int $assertions = 0;
    private string $rootDir;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        $this->testFileLockAcquireContentionReleaseAndMtimeUpdate();
        $this->testUncleanProcessCrashSigkillReleasesLockImmediately();
        $this->testPermissionErrorThrowsInsteadOfSilentSkipAndBlocksMaintenance();
        $this->testDbAdvisoryLockBackendAcrossAllDialectsAndSqliteFallback();
        $this->testAll19CliWorkersUnifiedAndMonitoredInMaintenanceAndHealth();
        $this->testPruneStaleEphemeralAndLegacyLocksProtectsActiveLocks();
        $this->testOrphanedDemoResetMaintenanceFlagSelfHealing();
        $this->testCliLocksCheckAndInfrastructureHardening();

        echo "[OK] ProcessLockAndRestartResilienceTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testFileLockAcquireContentionReleaseAndMtimeUpdate(): void
    {
        $tmpDir = $this->createTempBaseDir();
        try {
            $lock = ProcessLock::acquire('cron_sla_check', $tmpDir, allowDbBackend: false);
            $this->assertTrue($lock instanceof ProcessLock, 'File-Lock konnte erworben werden');
            $this->assertSame(ProcessLock::BACKEND_FILE, $lock->getBackend(), 'Standard-Backend ist file');

            $expectedPath = $tmpDir . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'locks' . DIRECTORY_SEPARATOR . 'cron_sla_check.lock';
            $this->assertSame($expectedPath, $lock->getFilePath(), 'Lock liegt kanonisch in storage/locks/');
            $this->assertTrue(is_file($expectedPath), 'Lock-Datei wurde angelegt');

            $meta = json_decode((string) file_get_contents($expectedPath), true);
            $this->assertTrue(is_array($meta), 'Lock-Metadaten sind valides JSON');
            $this->assertSame('cron_sla_check', $meta['lock'] ?? null, 'Metadaten enthalten Lock-Namen');
            $this->assertSame('file', $meta['backend'] ?? null, 'Metadaten enthalten Backend');
            $this->assertTrue(((int) ($meta['pid'] ?? 0)) > 0, 'Metadaten enthalten aktive PID');

            // Fremder Prozess kann Lock nicht gleichzeitig erwerben -> ProcessLock::acquire liefert null
            $holder = $this->spawnLockHolderProcess($tmpDir, 'cron_mail_queue');
            try {
                $contended = ProcessLock::acquire('cron_mail_queue', $tmpDir, allowDbBackend: false);
                $this->assertSame(null, $contended, 'Aktiver Lock eines anderen Prozesses liefert null (Contention)');
            } finally {
                $this->stopLockHolderGracefully($holder);
            }

            // Lock-Datei bleibt nach release() erhalten (keine unlink()-Race-Condition) und mtime aktualisiert sich beim nächsten Lauf
            $lock->release();
            $this->assertTrue(is_file($expectedPath), 'Lock-Datei bleibt nach release() erhalten');
            $oldTime = time() - 3600;
            touch($expectedPath, $oldTime);
            clearstatcache(true, $expectedPath);
            $this->assertSame($oldTime, filemtime($expectedPath), 'Test-Vorbedingung: altes mtime gesetzt');

            $lock2 = ProcessLock::acquire('cron_sla_check', $tmpDir, allowDbBackend: false);
            $this->assertTrue($lock2 instanceof ProcessLock, 'Lock kann nach release() erneut erworben werden');
            clearstatcache(true, $expectedPath);
            $this->assertTrue((int) filemtime($expectedPath) > $oldTime, 'filemtime() wird bei erneutem Erwerb aktualisiert');
            $lock2->release();
        } finally {
            $this->cleanupDir($tmpDir);
        }
    }

    private function testUncleanProcessCrashSigkillReleasesLockImmediately(): void
    {
        $tmpDir = $this->createTempBaseDir();
        try {
            $holder = $this->spawnLockHolderProcess($tmpDir, 'crash_recovery_worker');
            $lockFile = $tmpDir . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'locks' . DIRECTORY_SEPARATOR . 'crash_recovery_worker.lock';

            // Während Kindprozess lebt, ist der Lock blockiert
            $this->assertSame(
                null,
                ProcessLock::acquire('crash_recovery_worker', $tmpDir, allowDbBackend: false),
                'Vor Absturz blockiert der Kindprozess den Lock'
            );

            // Harter, unsauberer Abbruch (SIGKILL = 9): kein finally, kein __destruct, kein flock(LOCK_UN)
            proc_terminate($holder['proc'], 9);
            foreach ($holder['pipes'] as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            proc_close($holder['proc']);

            // Lock-Datei existiert weiterhin auf Disk, aber Kernel-Sperre ist sofort wieder frei
            $this->assertTrue(is_file($lockFile), '.lock-Datei verbleibt nach hartem Absturz auf der Platte');

            $recovered = ProcessLock::acquire('crash_recovery_worker', $tmpDir, allowDbBackend: false);
            $this->assertTrue($recovered instanceof ProcessLock, 'Nach SIGKILL gibt der OS-Kernel den Lock sofort wieder frei');
            $recovered->release();
        } finally {
            $this->cleanupDir($tmpDir);
        }
    }

    private function testPermissionErrorThrowsInsteadOfSilentSkipAndBlocksMaintenance(): void
    {
        $tmpDir = $this->createTempBaseDir();
        try {
            // Fall 1: Ziel-Lockpfad ist ein Verzeichnis -> deterministischer Fehler auf allen Plattformen (auch als root)
            $brokenPath = $tmpDir . '/storage/locks/cron_sla_check.lock';
            mkdir($brokenPath, 0775, true);

            $threw = false;
            try {
                ProcessLock::acquire('cron_sla_check', $tmpDir, allowDbBackend: false);
            } catch (RuntimeException $e) {
                $threw = str_contains($e->getMessage(), 'cron_sla_check.lock');
            }
            $this->assertTrue($threw, 'Ungültiger/unbeschreibbarer Lock-Pfad wirft RuntimeException statt null ([SKIP])');

            $probe = ProcessLock::probe('cron_sla_check', $tmpDir, allowDbBackend: false);
            $this->assertSame('error', $probe['state'], 'probe() meldet state=error bei defektem Lock-Pfad');
            $this->assertFalse($probe['is_running'], 'probe() meldet bei Fehler nicht fälschlich is_running=true');
            $this->assertTrue($probe['error'] !== null && $probe['error'] !== '', 'probe() liefert konkrete Fehlermeldung');

            // MaintenanceModeService darf Rechte-/Öffnungsfehler nicht still als "ruhig" verdecken
            $maint = new MaintenanceModeService(
                pdo:            null,
                auditLogger:    null,
                basePath:       $tmpDir,
                flagFile:       $tmpDir . '/storage/maintenance.flag',
                processScanner: static fn(): array => []
            );
            $maint->enable(1, 'Admin');
            $status = $maint->getReadinessStatus();
            $this->assertSame(1, $status['workers']['error_count'], 'MaintenanceModeService zählt 1 Lock-Fehler');
            $this->assertFalse($status['is_quiet'], 'Lock-Fehler verhindert fälschliches is_quiet=true');
            $this->assertFalse($status['ready_for_maintenance'], 'Lock-Fehler verhindert Wartungsfreigabe');
            $this->assertTrue(
                str_contains(implode(' ', $status['blockers']), 'Lock'),
                'Lock-Fehler erscheint explizit als Blocker'
            );
            $maint->disable(1);
            rmdir($brokenPath);

            // Fall 2 (POSIX Non-Root): schreibgeschützte .lock-Datei (0444) -> Permission Denied
            if (PHP_OS_FAMILY !== 'Windows' && (!function_exists('posix_geteuid') || posix_geteuid() !== 0)) {
                $roLock = $tmpDir . '/storage/locks/cron_mail_ingest.lock';
                file_put_contents($roLock, '');
                chmod($roLock, 0444);
                try {
                    $permThrew = false;
                    try {
                        ProcessLock::acquire('cron_mail_ingest', $tmpDir, allowDbBackend: false);
                    } catch (RuntimeException $e) {
                        $permThrew = str_contains($e->getMessage(), 'Eigentümer-/Rechtekonflikt');
                    }
                    $this->assertTrue($permThrew, 'Schreibgeschützte .lock-Datei (0444) wirft RuntimeException mit Rechte-Hinweis');

                    $roProbe = ProcessLock::probe('cron_mail_ingest', $tmpDir, allowDbBackend: false);
                    $this->assertSame('error', $roProbe['state'], 'probe() erkennt 0444-Lockdatei als state=error');

                    $health = ProcessLock::inspectHealth($tmpDir, prune: false);
                    $this->assertFalse($health['ok'], 'inspectHealth() meldet ok=false bei 0444-Lockdatei');
                    $this->assertTrue(
                        in_array('storage/locks/cron_mail_ingest.lock', $health['unwritable_files'], true),
                        'inspectHealth() listet die nicht beschreibbare Lock-Datei exakt auf'
                    );
                } finally {
                    chmod($roLock, 0660);
                }
            }
        } finally {
            $this->cleanupDir($tmpDir);
        }
    }

    private function testDbAdvisoryLockBackendAcrossAllDialectsAndSqliteFallback(): void
    {
        $tmpDir = $this->createTempBaseDir();
        try {
            // 1. Deterministische Identifier-Grenzen (MySQL <= 64 Zeichen, Postgres 2x nicht-negative 31-Bit-Ints)
            [$lockKey, $k1, $k2] = ProcessLock::deriveDbLockIdentifiers('serviceanker_prod', 'vulnerability_feed_sync_src_123456789');
            $this->assertTrue(strlen($lockKey) <= 64, 'MySQL/SQLSRV Lock-Key überschreitet niemals 64 Zeichen');
            $this->assertTrue($k1 >= 0 && $k1 <= 0x7FFFFFFF, 'PostgreSQL Key 1 ist nicht-negativer 31-Bit-Integer (int4 & oid sicher)');
            $this->assertTrue($k2 >= 0 && $k2 <= 0x7FFFFFFF, 'PostgreSQL Key 2 ist nicht-negativer 31-Bit-Integer (int4 & oid sicher)');

            // 2. MySQL / MariaDB: GET_LOCK, IS_FREE_LOCK, RELEASE_LOCK
            $mysqlState = ['held' => false, 'queries' => []];
            $mysqlPdo = $this->createMockAdvisoryPdo('mysql', $mysqlState);
            $myLock = ProcessLock::acquire(
                name:                'cron_sla_check',
                basePath:            $tmpDir,
                allowDbBackend:      true,
                backendOverride:     ProcessLock::BACKEND_DB,
                dbConnectionFactory: static fn(): PDO => $mysqlPdo
            );
            $this->assertTrue($myLock instanceof ProcessLock, 'MySQL DB-Advisory-Lock erworben');
            $this->assertSame(ProcessLock::BACKEND_DB, $myLock->getBackend(), 'Backend ist db');
            $this->assertTrue($mysqlState['held'], 'MySQL GET_LOCK wurde gehalten');

            $myContended = ProcessLock::acquire(
                name:                'cron_sla_check',
                basePath:            $tmpDir,
                allowDbBackend:      true,
                backendOverride:     ProcessLock::BACKEND_DB,
                dbConnectionFactory: static fn(): PDO => $mysqlPdo
            );
            $this->assertSame(null, $myContended, 'Zweiter MySQL GET_LOCK liefert null bei aktivem Lock');

            $myProbeRunning = ProcessLock::probe('cron_sla_check', $tmpDir, null, $mysqlPdo, true, ProcessLock::BACKEND_DB);
            $this->assertSame('running', $myProbeRunning['state'], 'MySQL IS_FREE_LOCK=0 wird als running erkannt');
            $this->assertTrue($myProbeRunning['last_activity'] !== null, 'Heartbeat-Datei aktualisiert last_activity auch im DB-Modus');

            $myLock->release();
            $this->assertFalse($mysqlState['held'], 'MySQL RELEASE_LOCK wurde beim release() aufgerufen');
            $myProbeIdle = ProcessLock::probe('cron_sla_check', $tmpDir, null, $mysqlPdo, true, ProcessLock::BACKEND_DB);
            $this->assertSame('idle', $myProbeIdle['state'], 'Nach RELEASE_LOCK meldet probe() idle');

            // 3. PostgreSQL: pg_try_advisory_lock, pg_locks, pg_advisory_unlock
            $pgState = ['held' => false, 'queries' => []];
            $pgPdo = $this->createMockAdvisoryPdo('pgsql', $pgState);
            $pgLock = ProcessLock::acquire('cron_mail_queue', $tmpDir, true, ProcessLock::BACKEND_DB, static fn(): PDO => $pgPdo);
            $this->assertTrue($pgLock instanceof ProcessLock, 'PostgreSQL Advisory-Lock erworben');
            $this->assertSame('running', ProcessLock::probe('cron_mail_queue', $tmpDir, null, $pgPdo, true, ProcessLock::BACKEND_DB)['state'], 'PostgreSQL pg_locks erkennt aktiven Lock');
            $pgLock->release();
            $this->assertFalse($pgState['held'], 'PostgreSQL pg_advisory_unlock freigegeben');

            // 4. MS SQL Server: sp_getapplock, APPLOCK_TEST, sp_releaseapplock
            $sqlsrvState = ['held' => false, 'queries' => []];
            $sqlsrvPdo = $this->createMockAdvisoryPdo('sqlsrv', $sqlsrvState);
            $msLock = ProcessLock::acquire('cron_webhook_queue', $tmpDir, true, ProcessLock::BACKEND_DB, static fn(): PDO => $sqlsrvPdo);
            $this->assertTrue($msLock instanceof ProcessLock, 'SQL Server sp_getapplock erworben');
            $this->assertSame('running', ProcessLock::probe('cron_webhook_queue', $tmpDir, null, $sqlsrvPdo, true, ProcessLock::BACKEND_DB)['state'], 'SQL Server APPLOCK_TEST=0 erkennt aktiven Lock');
            $msLock->release();
            $this->assertFalse($sqlsrvState['held'], 'SQL Server sp_releaseapplock freigegeben');

            // 5. SQLite fällt transparent auf lokales File-Locking zurück
            $sqliteState = ['held' => false, 'queries' => []];
            $sqlitePdo = $this->createMockAdvisoryPdo('sqlite', $sqliteState);
            $sqLock = ProcessLock::acquire('cron_irm_provision', $tmpDir, true, ProcessLock::BACKEND_DB, static fn(): PDO => $sqlitePdo);
            $this->assertTrue($sqLock instanceof ProcessLock, 'SQLite fällt sauber auf File-Backend zurück');
            $this->assertSame(ProcessLock::BACKEND_FILE, $sqLock->getBackend(), 'SQLite nutzt file-Backend statt Advisory-SQL');
            $sqLock->release();

            // 6. allowDbBackend: false (z. B. cron_log_rotation) bleibt auch bei override=db beim file-Backend
            $rotLock = ProcessLock::acquire('cron_log_rotation', $tmpDir, allowDbBackend: false, backendOverride: ProcessLock::BACKEND_DB);
            $this->assertTrue($rotLock instanceof ProcessLock, 'Datenbankunabhängiger Lock klappt auch bei LOCK_BACKEND=db');
            $this->assertSame(ProcessLock::BACKEND_FILE, $rotLock->getBackend(), 'allowDbBackend=false erzwingt file-Backend');
            $rotLock->release();
        } finally {
            $this->cleanupDir($tmpDir);
        }
    }

    private function testAll19CliWorkersUnifiedAndMonitoredInMaintenanceAndHealth(): void
    {
        $cliWorkerFiles = [
            'cron_sla_check.php',
            'cron_ticket_auto_close.php',
            'cron_ticket_follow_up.php',
            'cron_mail_ingest.php',
            'cron_mail_queue.php',
            'cron_webhook_queue.php',
            'cron_gdpr_cleanup.php',
            'cron_irm_provision.php',
            'cron_irm_lifecycle.php',
            'ldap_sync.php',
            'cron_procurement_sla_check.php',
            'cron_contract_monitor.php',
            'cron_external_cmdb_sync.php',
            'worker_cmdb_sync_queue.php',
            'cron_sacm_policy_audit.php',
            'cron_vulnerability_sla_check.php',
            'cron_vulnerability_feed_sync.php',
            'cron_vulnerability_scanner_sync.php',
            'cron_vulnerability_recorrelate.php',
            'cron_log_rotation.php',
        ];

        foreach ($cliWorkerFiles as $file) {
            $path = $this->rootDir . '/cli/' . $file;
            $this->assertTrue(is_file($path), "CLI-Worker {$file} existiert");
            $src = (string) file_get_contents($path);
            $this->assertTrue(str_contains($src, 'ProcessLock::acquire('), "{$file} nutzt zentrales ProcessLock::acquire()");
            $this->assertFalse(str_contains($src, '$lockDir  = $basePath . \'/storage/logs\'') || str_contains($src, 'flock($lockHandle'), "{$file} verwendet kein verstreutes manuelles flock()/storage/logs-Locking mehr");
        }

        // MaintenanceModeService überwacht alle 19 Worker inkl. aller 4 Schwachstellen-Worker
        $tmpDir = $this->createTempBaseDir();
        try {
            $maint = new MaintenanceModeService(basePath: $tmpDir, processScanner: static fn(): array => []);
            $locks = $maint->checkWorkerLocks();
            $this->assertSame(20, $locks['total_count'], 'MaintenanceModeService überwacht alle 20 CLI-Worker');
            $keys = array_column($locks['items'], 'key');
            foreach ([
                'cron_ticket_follow_up',
                'cron_vulnerability_sla_check',
                'cron_vulnerability_feed_sync',
                'cron_vulnerability_scanner_sync',
                'cron_vulnerability_recorrelate',
                'cron_log_rotation',
            ] as $expectedKey) {
                $this->assertTrue(in_array($expectedKey, $keys, true), "MaintenanceModeService überwacht {$expectedKey}");
            }

            // Upgrade-Kompatibilität: Legacy-Lock in storage/logs/ wird erkannt solange storage/locks/ noch fehlt
            $legacyLock = $tmpDir . '/storage/logs/cron_sla_check.lock';
            file_put_contents($legacyLock, '');
            $health = new SystemHealthService(null, $tmpDir, 'local', false);
            $wInfoLegacy = $health->getWorkersInfo();
            $this->assertTrue($wInfoLegacy['items'][0]['last_run'] !== null, 'SystemHealthService liest Legacy-Lock bei frischem Upgrade');

            // Sobald kanonischer Lock in storage/locks/ existiert, hat dieser Vorrang
            $canonicalLock = $tmpDir . '/storage/locks/cron_sla_check.lock';
            file_put_contents($canonicalLock, '{"lock":"cron_sla_check"}');
            touch($legacyLock, time() - 7200);
            touch($canonicalLock, time());
            clearstatcache(true);
            $wInfoCanonical = $health->getWorkersInfo();
            $this->assertSame('ok', $wInfoCanonical['items'][0]['status'], 'Kanonisches storage/locks/cron_sla_check.lock hat Vorrang vor Legacy-Datei');
        } finally {
            $this->cleanupDir($tmpDir);
        }
    }

    private function testPruneStaleEphemeralAndLegacyLocksProtectsActiveLocks(): void
    {
        $tmpDir = $this->createTempBaseDir();
        try {
            $lockDir = $tmpDir . '/storage/locks';
            $logDir  = $tmpDir . '/storage/logs';

            $oldEphemeral   = $lockDir . '/osv_ci_sync_101.lock';
            $freshEphemeral = $lockDir . '/osv_ci_sync_102.lock';
            file_put_contents($oldEphemeral, '{}');
            file_put_contents($freshEphemeral, '{}');
            touch($oldEphemeral, time() - 172800); // 48h alt

            // Aktiver, gesperrter Einmal-Lock (auch wenn mtime alt ist) darf NICHT gelöscht werden
            $activeHolder = $this->spawnLockHolderProcess($tmpDir, 'osv_ci_sync_103');
            $lockedEphemeral = $lockDir . '/osv_ci_sync_103.lock';
            touch($lockedEphemeral, time() - 172800);

            // Abgelöster Legacy-Lock (kanonisches Pendant existiert) vs. noch nicht migrierter Legacy-Lock
            file_put_contents($logDir . '/cron_sla_check.lock', '');
            file_put_contents($lockDir . '/cron_sla_check.lock', '{}');
            file_put_contents($logDir . '/cron_mail_ingest.lock', '');

            try {
                $pruned = ProcessLock::pruneStaleEphemeralLocks($tmpDir, 86400);
                $this->assertSame(1, $pruned['ephemeral_removed'], 'Genau 1 veralteter ungesperrter osv_ci_sync-Lock bereinigt');
                $this->assertSame(1, $pruned['legacy_removed'], 'Genau 1 abgelöster Legacy-Lock in storage/logs/ bereinigt');
                $this->assertSame([], $pruned['errors'], 'Keine Bereinigungsfehler');

                $this->assertFalse(file_exists($oldEphemeral), 'Alter ungesperrter osv_ci_sync_101.lock wurde entfernt');
                $this->assertTrue(file_exists($freshEphemeral), 'Frischer osv_ci_sync_102.lock bleibt erhalten');
                $this->assertTrue(file_exists($lockedEphemeral), 'Gesperrter osv_ci_sync_103.lock bleibt geschützt');
                $this->assertFalse(file_exists($logDir . '/cron_sla_check.lock'), 'Migrierter Legacy-Lock wurde bereinigt');
                $this->assertTrue(file_exists($logDir . '/cron_mail_ingest.lock'), 'Noch nicht migrierter Legacy-Lock bleibt erhalten');
            } finally {
                $this->stopLockHolderGracefully($activeHolder);
            }
        } finally {
            $this->cleanupDir($tmpDir);
        }
    }

    private function testOrphanedDemoResetMaintenanceFlagSelfHealing(): void
    {
        $tmpDir = $this->createTempBaseDir();
        try {
            $flagPath = $tmpDir . '/storage/maintenance.flag';

            // 1. Temporäres Flag in Phase pre_db bei aktivem demo_reset.lock -> NICHT anfassen
            file_put_contents($flagPath, (string) json_encode([
                'temporary_reset' => true,
                'phase'           => 'pre_db',
                'reason'          => 'Demo-Reset startet',
            ]));
            $holder = $this->spawnLockHolderProcess($tmpDir, 'demo_reset');
            try {
                $active = ProcessLock::inspectOrRecoverOrphanedDemoMaintenanceFlag($tmpDir);
                $this->assertSame('active_reset', $active['action'], 'Während demo_reset.lock aktiv ist -> active_reset');
                $this->assertTrue(is_file($flagPath), 'Aktives Demo-Reset-Flag bleibt während des Laufs erhalten');
            } finally {
                $this->stopLockHolderGracefully($holder);
            }

            // 2. Nach Prozessende (demo_reset.lock frei) -> Phase pre_db heilt sich automatisch über Middleware
            Session::set('role_slug', 'agent');
            Session::set('permissions', ['ticket.view']);
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REQUEST_URI'] = '/tickets';
            $middleware = new MaintenanceModeMiddleware($flagPath);
            $this->assertTrue($middleware->isAllowed(new Request()), 'MaintenanceModeMiddleware heilt verwaistes pre_db-Flag selbstständig');
            $this->assertFalse(is_file($flagPath), 'Verwaistes pre_db-Wartungsflag wurde entfernt');

            // 3. Abbruch mitten in Phase db_modifying -> Flag bleibt zum DB-Schutz stehen und meldet requires_reset
            file_put_contents($flagPath, (string) json_encode([
                'temporary_reset' => true,
                'phase'           => 'db_modifying',
                'reason'          => 'Demo-Reset mitten in DDL',
            ]));
            $dbCrash = ProcessLock::inspectOrRecoverOrphanedDemoMaintenanceFlag($tmpDir);
            $this->assertSame('requires_reset', $dbCrash['action'], 'Unterbrochener DB-Modify-Reset meldet requires_reset');
            $this->assertTrue(is_file($flagPath), 'db_modifying-Flag bleibt zum Schutz vor 500-Fehlern erhalten');
            $this->assertFalse($middleware->isAllowed(new Request()), 'Middleware blockiert reguläre Nutzer bei db_modifying-Flag weiterhin');

            // 4. Reguläres manuelles Wartungsflag (ohne temporary_reset) wird niemals automatisch entfernt
            file_put_contents($flagPath, (string) json_encode([
                'active' => true,
                'reason' => 'Planmäßige Wartung',
            ]));
            $manual = ProcessLock::inspectOrRecoverOrphanedDemoMaintenanceFlag($tmpDir);
            $this->assertSame('none', $manual['action'], 'Reguläres Wartungsflag bleibt unberührt');
            $this->assertTrue(is_file($flagPath), 'Manuelles Wartungsflag existiert weiterhin');
        } finally {
            $this->cleanupDir($tmpDir);
        }
    }

    private function testCliLocksCheckAndInfrastructureHardening(): void
    {
        // 1. CLI-Kommando php bin/worker.php locks:check
        $cmd = escapeshellcmd(PHP_BINARY ?: 'php') . ' ' . escapeshellarg($this->rootDir . '/bin/worker.php') . ' locks:check 2>&1';
        $output = [];
        $exitCode = 0;
        exec($cmd, $output, $exitCode);
        $joined = implode("\n", $output);
        $this->assertSame(0, $exitCode, 'php bin/worker.php locks:check beendet sich mit Exit-Code 0');
        $this->assertTrue(str_contains($joined, '[ServiceAnker Locks]'), 'locks:check gibt Diagnose-Zusammenfassung aus');

        // 2. Dockerfile, docker-compose.yml & .env.example
        $dockerfile = (string) file_get_contents($this->rootDir . '/Dockerfile');
        $this->assertTrue(str_contains($dockerfile, 'bin/worker.php locks:check --prune'), 'Dockerfile führt Non-Root-Lock-Check beim Start aus');

        $compose = (string) file_get_contents($this->rootDir . '/docker-compose.yml');
        $this->assertSame(2, substr_count($compose, 'LOCK_BACKEND: ${LOCK_BACKEND:-file}'), 'docker-compose.yml reicht LOCK_BACKEND an app und worker weiter');

        $envExample = (string) file_get_contents($this->rootDir . '/.env.example');
        $this->assertTrue(str_contains($envExample, 'LOCK_BACKEND=file'), '.env.example dokumentiert LOCK_BACKEND=file');

        // 3. BareMetalSetupService (Systemd ExecStartPre & Windows IIS/Task-Scheduler storage\locks)
        $tmpDir = $this->createTempBaseDir();
        try {
            $bm = new BareMetalSetupService($tmpDir);
            $files = $bm->generateConfigurations(new BareMetalSetupConfigDto(basePath: $tmpDir));
            $this->assertTrue(
                str_contains($files->systemdWorkerService, 'ExecStartPre=/usr/bin/php') && str_contains($files->systemdWorkerService, 'locks:check --prune'),
                'Systemd-Unit enthält ExecStartPre Lock-Check'
            );
            $this->assertTrue(str_contains($files->iisProvisioningScript, '"storage\\locks"'), 'IIS-Provisioning legt storage\\locks explizit an');
            $this->assertTrue(str_contains($files->windowsWorkerTaskScript, '"storage\\locks"'), 'Windows-Task-Skript legt storage\\locks explizit an');
        } finally {
            $this->cleanupDir($tmpDir);
        }

        // 4. Handbücher (DE & EN) empfehlen kein unsicheres `rm storage/locks/cron_*.lock` mehr
        $adminDe = (string) file_get_contents($this->rootDir . '/docs/ADMIN_MANUAL.md');
        $adminEn = (string) file_get_contents($this->rootDir . '/docs/en/ADMIN_MANUAL.md');
        $this->assertFalse(str_contains($adminDe, 'rm storage/locks/cron_*.lock'), 'docs/ADMIN_MANUAL.md empfiehlt kein manuelles rm auf .lock-Dateien mehr');
        $this->assertFalse(str_contains($adminEn, 'rm storage/locks/cron_*.lock'), 'docs/en/ADMIN_MANUAL.md empfiehlt kein manuelles rm auf .lock-Dateien mehr');
        $this->assertTrue(str_contains($adminDe, 'bin/worker.php locks:check'), 'docs/ADMIN_MANUAL.md dokumentiert bin/worker.php locks:check');
        $this->assertTrue(str_contains($adminEn, 'bin/worker.php locks:check'), 'docs/en/ADMIN_MANUAL.md dokumentiert bin/worker.php locks:check');
    }

    /**
     * @return array{proc: resource, pipes: array<int, resource>}
     */
    private function spawnLockHolderProcess(string $tmpDir, string $lockName): array
    {
        $autoloader = $this->rootDir . '/app/Core/Autoloader.php';
        $script = sprintf(
            'require %s; App\Core\Autoloader::register(%s); $l = App\Core\ProcessLock::acquire(%s, %s, false); if ($l === null) { fwrite(STDERR, "CONTENDED\n"); exit(2); } echo "LOCKED\n"; fflush(STDOUT); fgets(STDIN); $l->release();',
            var_export($autoloader, true),
            var_export($this->rootDir, true),
            var_export($lockName, true),
            var_export($tmpDir, true)
        );
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = proc_open([PHP_BINARY ?: 'php', '-r', $script], $descriptors, $pipes);
        $this->assertTrue(is_resource($proc), "Kindprozess für Lock '{$lockName}' gestartet");
        $line = fgets($pipes[1]);
        $this->assertSame("LOCKED\n", $line, "Kindprozess hält Lock '{$lockName}'");

        return ['proc' => $proc, 'pipes' => $pipes];
    }

    /**
     * @param array{proc: resource, pipes: array<int, resource>} $holder
     */
    private function stopLockHolderGracefully(array $holder): void
    {
        if (is_resource($holder['pipes'][0])) {
            @fwrite($holder['pipes'][0], "DONE\n");
            @fclose($holder['pipes'][0]);
        }
        if (is_resource($holder['pipes'][1])) {
            @fclose($holder['pipes'][1]);
        }
        if (is_resource($holder['pipes'][2])) {
            @fclose($holder['pipes'][2]);
        }
        @proc_close($holder['proc']);
    }

    /**
     * @param array{held: bool, queries: list<string>} $state
     */
    private function createMockAdvisoryPdo(string $driver, array &$state): PDO
    {
        return new class($driver, $state) extends PDO {
            private string $driver;
            /** @var array{held: bool, queries: list<string>} */
            private array $state;

            public function __construct(string $driver, array &$state)
            {
                $this->driver = $driver;
                $this->state  = &$state;
            }

            public function getAttribute(int $attribute): mixed
            {
                return $attribute === PDO::ATTR_DRIVER_NAME ? $this->driver : null;
            }

            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                $driver   = $this->driver;
                $stateRef = &$this->state;

                return new class($query, $driver, $stateRef) extends PDOStatement {
                    private string $sql;
                    private string $driver;
                    /** @var array{held: bool, queries: list<string>} */
                    private array $state;
                    private mixed $columnResult = null;

                    public function __construct(string $sql, string $driver, array &$state)
                    {
                        $this->sql    = $sql;
                        $this->driver = $driver;
                        $this->state  = &$state;
                    }

                    public function execute(?array $params = null): bool
                    {
                        $this->state['queries'][] = $this->sql;

                        if (str_contains($this->sql, 'GET_LOCK(')) {
                            if ($this->state['held']) {
                                $this->columnResult = 0;
                            } else {
                                $this->state['held'] = true;
                                $this->columnResult  = 1;
                            }
                            return true;
                        }
                        if (str_contains($this->sql, 'RELEASE_LOCK(')) {
                            $this->state['held'] = false;
                            $this->columnResult  = 1;
                            return true;
                        }
                        if (str_contains($this->sql, 'IS_FREE_LOCK(')) {
                            $this->columnResult = $this->state['held'] ? 0 : 1;
                            return true;
                        }
                        if (str_contains($this->sql, 'pg_try_advisory_lock(')) {
                            if ($this->state['held']) {
                                $this->columnResult = false;
                            } else {
                                $this->state['held'] = true;
                                $this->columnResult  = true;
                            }
                            return true;
                        }
                        if (str_contains($this->sql, 'pg_advisory_unlock(')) {
                            $this->state['held'] = false;
                            $this->columnResult  = true;
                            return true;
                        }
                        if (str_contains($this->sql, 'pg_locks')) {
                            $this->columnResult = $this->state['held'] ? 1 : 0;
                            return true;
                        }
                        if (str_contains($this->sql, 'sp_getapplock')) {
                            if ($this->state['held']) {
                                $this->columnResult = -1;
                            } else {
                                $this->state['held'] = true;
                                $this->columnResult  = 0;
                            }
                            return true;
                        }
                        if (str_contains($this->sql, 'sp_releaseapplock')) {
                            $this->state['held'] = false;
                            $this->columnResult  = 0;
                            return true;
                        }
                        if (str_contains($this->sql, 'APPLOCK_TEST(')) {
                            $this->columnResult = $this->state['held'] ? 0 : 1;
                            return true;
                        }

                        return true;
                    }

                    public function fetchColumn(int $column = 0): mixed
                    {
                        return $this->columnResult;
                    }
                };
            }
        };
    }

    private function createTempBaseDir(): string
    {
        $dir = sys_get_temp_dir() . '/sa_proclock_test_' . bin2hex(random_bytes(5));
        mkdir($dir . '/storage/locks', 0775, true);
        mkdir($dir . '/storage/logs', 0775, true);
        return $dir;
    }

    private function cleanupDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $p = $dir . DIRECTORY_SEPARATOR . $entry;
            if (is_link($p) || is_file($p)) {
                @chmod($p, 0666);
                @unlink($p);
            } elseif (is_dir($p)) {
                @chmod($p, 0777);
                $this->cleanupDir($p);
            }
        }
        @rmdir($dir);
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException('Assertion fehlgeschlagen: ' . $message);
        }
    }

    private function assertFalse(bool $condition, string $message): void
    {
        $this->assertTrue(!$condition, $message);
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
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    (new ProcessLockAndRestartResilienceTest())->runAll();
}
