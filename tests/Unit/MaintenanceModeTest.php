<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\Request;
use App\Core\Session;
use App\Middleware\MaintenanceModeMiddleware;
use App\Services\MaintenanceModeService;
use PDO;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

final class MaintenanceModeTest
{
    private int $assertions = 0;
    private string $tempBaseDir;

    public function __construct()
    {
        $this->tempBaseDir = sys_get_temp_dir() . '/serviceanker_maint_test_' . uniqid();
        @mkdir($this->tempBaseDir . '/storage/logs', 0775, true);
        @mkdir($this->tempBaseDir . '/storage/locks', 0775, true);
    }

    public function __destruct()
    {
        $this->cleanupDir($this->tempBaseDir);
    }

    public function runAll(): void
    {
        $this->testEnableDisableFlagLifecycle();
        $this->testWorkerFlockDetectionAndDrainToReadyTransition();
        $this->testInProgressQueuesAndTicketLocksBlockReadiness();
        $this->testCliProcessScannerBlocksReadiness();
        $this->testMiddlewareRedirectsNonAdminsAndAllowsMaintenanceApi();
        $this->testCliBootstrapSkipsExecutionWhenFlagIsSet();
        $this->testEnableAndDisableThrowWhenFlagFileIsNotWritable();
        $this->testMaintenanceUiAndJsHooksPresent();

        echo "[OK] MaintenanceModeTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    /**
     * Erstellt ein leichtgewichtiges In-Memory-Mock-PDO ohne Treiberabhängigkeit.
     *
     * @param array<string, list<array<string, mixed>>> $queueRows
     * @param list<array<string, mixed>> $ticketLockRows
     * @param list<array<string, mixed>> $dbProcessRows
     */
    private function createMockPdo(
        array &$queueRows = [],
        array &$ticketLockRows = [],
        array &$dbProcessRows = []
    ): PDO {
        return new class($queueRows, $ticketLockRows, $dbProcessRows) extends PDO {
            /** @var array<string, list<array<string, mixed>>> */
            private array $queues;
            /** @var list<array<string, mixed>> */
            private array $locks;
            /** @var list<array<string, mixed>> */
            private array $procs;

            public function __construct(array &$queues, array &$locks, array &$procs)
            {
                $this->queues = &$queues;
                $this->locks  = &$locks;
                $this->procs  = &$procs;
            }

            public function getAttribute(int $attribute): mixed
            {
                if ($attribute === PDO::ATTR_DRIVER_NAME) {
                    return 'mysql';
                }
                return null;
            }

            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
            {
                if (str_contains($query, 'PROCESSLIST')) {
                    $rows = $this->procs;
                } else {
                    $rows = [];
                }

                return new class($rows) extends \PDOStatement {
                    /** @var list<array<string, mixed>> */
                    private array $rows;
                    public function __construct(array $rows) { $this->rows = $rows; }
                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                    {
                        return array_shift($this->rows) ?: false;
                    }
                };
            }

            public function prepare(string $query, array $options = []): \PDOStatement|false
            {
                $queuesRef = &$this->queues;
                $locksRef  = &$this->locks;

                return new class($query, $queuesRef, $locksRef) extends \PDOStatement {
                    private string $sql;
                    /** @var array<string, list<array<string, mixed>>> */
                    private array $queues;
                    /** @var list<array<string, mixed>> */
                    private array $locks;
                    /** @var list<array<string, mixed>> */
                    private array $results = [];

                    public function __construct(string $sql, array &$queues, array &$locks)
                    {
                        $this->sql    = $sql;
                        $this->queues = &$queues;
                        $this->locks  = &$locks;
                    }

                    public function execute(?array $params = null): bool
                    {
                        $this->results = [];

                        foreach (['mail_queue', 'webhook_queue', 'irm_provisioning_queue'] as $tbl) {
                            if (str_contains($this->sql, $tbl)) {
                                $this->results = $this->queues[$tbl] ?? [];
                                return true;
                            }
                        }

                        if (str_contains($this->sql, 'ticket_locks')) {
                            $excludeUser = $params[':exclude_user_id'] ?? null;
                            foreach ($this->locks as $l) {
                                if ($excludeUser !== null && (int) $l['user_id'] === (int) $excludeUser) {
                                    continue;
                                }
                                $this->results[] = $l;
                            }
                            return true;
                        }

                        return true;
                    }

                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                    {
                        return array_shift($this->results) ?: false;
                    }
                };
            }
        };
    }

    private function testEnableDisableFlagLifecycle(): void
    {
        $queues = [];
        $locks  = [];
        $procs  = [];
        $pdo = $this->createMockPdo($queues, $locks, $procs);
        $flagFile = $this->tempBaseDir . '/storage/maintenance.flag';

        $service = new MaintenanceModeService(
            pdo:            $pdo,
            auditLogger:    null,
            basePath:       $this->tempBaseDir,
            flagFile:       $flagFile,
            processScanner: static fn(): array => []
        );

        $this->assertFalse($service->isActive(), 'Initial ist Wartungsmodus deaktiviert');
        $status0 = $service->getReadinessStatus();
        $this->assertSame('inactive', $status0['state'], 'Status im Normalbetrieb ist inactive');
        $this->assertFalse($status0['ready_for_maintenance'], 'Ohne Flag keine Wartungsfreigabe');

        // Aktivieren
        $details = $service->enable(1, 'Admin User', 'Planmäßige Systemwartung');
        $this->assertTrue($service->isActive(), 'Wartungsmodus nach enable() aktiv');
        $this->assertTrue(file_exists($flagFile), 'maintenance.flag Datei existiert');
        $this->assertSame('Planmäßige Systemwartung', $details['reason'] ?? '');

        // Da keine Worker/Queues laufen -> sofort 'ready'
        $status1 = $service->getReadinessStatus();
        $this->assertSame('ready', $status1['state'], 'Bei Ruhe und gesetztem Flag ist Status ready');
        $this->assertTrue($status1['is_quiet'], 'System ist ruhig');
        $this->assertTrue($status1['ready_for_maintenance'], 'Freigabe für Wartungsarbeiten erteilt');

        // Deaktivieren
        $service->disable(1);
        $this->assertFalse($service->isActive(), 'Wartungsmodus nach disable() deaktiviert');
        $this->assertFalse(file_exists($flagFile), 'maintenance.flag Datei wurde entfernt');
    }

    private function testWorkerFlockDetectionAndDrainToReadyTransition(): void
    {
        $queues = [];
        $locks  = [];
        $procs  = [];
        $pdo = $this->createMockPdo($queues, $locks, $procs);
        $flagFile = $this->tempBaseDir . '/storage/maintenance.flag';

        $service = new MaintenanceModeService(
            pdo:            $pdo,
            auditLogger:    null,
            basePath:       $this->tempBaseDir,
            flagFile:       $flagFile,
            processScanner: static fn(): array => []
        );

        $service->enable(1, 'Admin');

        // Simuliere laufenden Hintergrund-Worker durch exklusiven Dateisperr-Lock (flock)
        // in einem separaten Kindprozess, da flock() innerhalb desselben Prozesses auf manchen Kerneln reentrant ist
        $mailQueueLockFile = $this->tempBaseDir . '/storage/locks/cron_mail_queue.lock';
        $holderScript = sprintf(
            '$f = fopen(%s, "c+"); flock($f, LOCK_EX); echo "LOCKED\n"; fflush(STDOUT); fgets(STDIN); flock($f, LOCK_UN); fclose($f);',
            var_export($mailQueueLockFile, true)
        );
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = proc_open(['php', '-r', $holderScript], $descriptors, $pipes);
        $this->assertTrue(is_resource($proc), 'Hintergrund-Lock-Prozess gestartet');

        $line = fgets($pipes[1]);
        $this->assertSame("LOCKED\n", $line, 'Kindprozess hält exklusiven flock');

        try {
            $statusDraining = $service->getReadinessStatus();
            $this->assertSame('draining', $statusDraining['state'], 'Während Worker-Lock gehalten wird -> draining');
            $this->assertFalse($statusDraining['is_quiet'], 'is_quiet ist false solange Worker läuft');
            $this->assertFalse($statusDraining['ready_for_maintenance'], 'Noch keine Freigabe solange Worker läuft');
            $this->assertSame(1, $statusDraining['workers']['active_count'], 'Genau 1 aktiver Worker erkannt');
        } finally {
            fwrite($pipes[0], "RELEASE\n");
            fclose($pipes[0]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($proc);
        }

        // Nachdem der Worker seinen Lock freigegeben hat -> Status wechselt auf 'ready' (Grünes OK)
        $statusReady = $service->getReadinessStatus();
        $this->assertSame('ready', $statusReady['state'], 'Nach Freigabe des Worker-Locks wechselt Status auf ready');
        $this->assertTrue($statusReady['is_quiet'], 'System ist jetzt ruhig');
        $this->assertTrue($statusReady['ready_for_maintenance'], 'Wartungsfreigabe ist jetzt true');
        $this->assertSame(0, $statusReady['workers']['active_count'], '0 aktive Worker');

        $service->disable(1);
    }

    private function testInProgressQueuesAndTicketLocksBlockReadiness(): void
    {
        $queues = [];
        $locks  = [];
        $procs  = [];
        $pdo = $this->createMockPdo($queues, $locks, $procs);
        $flagFile = $this->tempBaseDir . '/storage/maintenance.flag';

        $service = new MaintenanceModeService(
            pdo:            $pdo,
            auditLogger:    null,
            basePath:       $this->tempBaseDir,
            flagFile:       $flagFile,
            processScanner: static fn(): array => []
        );

        $service->enable(1, 'Admin');

        // 1. Queue-Eintrag im Status 'sending'
        $queues['mail_queue'] = [['status' => 'sending', 'cnt' => 1]];
        $statusQueueBusy = $service->getReadinessStatus(1);
        $this->assertSame('draining', $statusQueueBusy['state'], 'Laufender Mail-Versand hält System in draining');
        $this->assertSame(1, $statusQueueBusy['queues']['in_progress_count'], '1 Queue-Job in Arbeit');

        // Queue-Job abgeschlossen ('sent')
        $queues['mail_queue'] = [];
        $this->assertSame('ready', $service->getReadinessStatus(1)['state'], 'Nach Abschluss des Queue-Jobs -> ready');

        // 2. Aktive DB-Abfrage in PROCESSLIST
        $procs[] = ['ID' => 77, 'COMMAND' => 'Query', 'STATE' => 'Updating', 'TIME' => 2, 'INFO' => 'UPDATE tickets SET status = ...'];
        $statusDbBusy = $service->getReadinessStatus(1);
        $this->assertSame('draining', $statusDbBusy['state'], 'Laufende DB-Query hält System in draining');
        $this->assertSame(1, $statusDbBusy['database']['active_count'], '1 aktive DB-Operation erkannt');
        $procs = [];

        // 3. Aktiver Ticket-Heartbeat eines Agenten (User #2)
        $nowUtc = gmdate('Y-m-d H:i:s');
        $locks[] = [
            'ticket_id'         => 101,
            'user_id'           => 2,
            'username'          => 'agent_smith',
            'mode'              => 'editing',
            'last_heartbeat_at' => $nowUtc,
        ];

        $statusLockBusy = $service->getReadinessStatus(1);
        $this->assertSame('draining', $statusLockBusy['state'], 'Aktive Ticket-Bearbeitung durch Agent hält System in draining');
        $this->assertSame(1, $statusLockBusy['ticket_locks']['active_count'], '1 aktiver Ticket-Lock erkannt');

        // Eigener Lock des Admins (User #1) blockiert nicht
        $locks = [[
            'ticket_id'         => 101,
            'user_id'           => 1,
            'username'          => 'admin',
            'mode'              => 'viewing',
            'last_heartbeat_at' => $nowUtc,
        ]];
        $statusAdminOnly = $service->getReadinessStatus(1);
        $this->assertSame('ready', $statusAdminOnly['state'], 'Eigene Sitzung des Admins blockiert die Freigabe nicht');

        $service->disable(1);
    }

    private function testCliProcessScannerBlocksReadiness(): void
    {
        $queues = [];
        $locks  = [];
        $procs  = [];
        $pdo = $this->createMockPdo($queues, $locks, $procs);
        $flagFile = $this->tempBaseDir . '/storage/maintenance.flag';

        $service = new MaintenanceModeService(
            pdo:            $pdo,
            auditLogger:    null,
            basePath:       $this->tempBaseDir,
            flagFile:       $flagFile,
            processScanner: static fn(): array => [
                ['pid' => 99999, 'command' => 'php /var/www/html/cli/cron_sla_check.php'],
            ]
        );

        $service->enable(1, 'Admin');
        $status = $service->getReadinessStatus(1);

        $this->assertSame('draining', $status['state'], 'Erkannter CLI-Prozess hält System in draining');
        $this->assertSame(1, $status['cli_processes']['active_count'], '1 CLI-Prozess gemeldet');
        $this->assertFalse($status['ready_for_maintenance'], 'Keine Freigabe solange CLI-Prozess aktiv');

        $service->disable(1);
    }

    private function testMiddlewareRedirectsNonAdminsAndAllowsMaintenanceApi(): void
    {
        $flagFile = $this->tempBaseDir . '/storage/maintenance.flag';
        file_put_contents($flagFile, (string) json_encode(['active' => true, 'reason' => 'Wartungstest']));

        $middleware = new MaintenanceModeMiddleware($flagFile);

        // Regulärer Agent wird auf /tickets blockiert
        Session::set('role_slug', 'agent');
        Session::set('permissions', ['ticket.view']);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/tickets';
        $reqAgent = new Request();
        $this->assertFalse($middleware->isAllowed($reqAgent), 'Agent wird bei aktivem Flag umgeleitet/blockiert');

        // Wartungs-API ist erlaubt (damit Admin-UI Status abfragen kann)
        $_SERVER['REQUEST_URI'] = '/api/admin/maintenance/status';
        $reqApi = new Request();
        $this->assertTrue($middleware->isAllowed($reqApi), '/api/admin/maintenance/status ist in Middleware freigegeben');

        // Admin darf alle Pfade aufrufen
        Session::set('role_slug', 'admin');
        $_SERVER['REQUEST_URI'] = '/tickets';
        $reqAdmin = new Request();
        $this->assertTrue($middleware->isAllowed($reqAdmin), 'Admin darf während Wartung weiterarbeiten');

        @unlink($flagFile);
    }

    private function testCliBootstrapSkipsExecutionWhenFlagIsSet(): void
    {
        $flagFile = $this->tempBaseDir . '/storage/maintenance.flag';
        file_put_contents($flagFile, '{"active":true}');

        $bootstrapPath = dirname(__DIR__, 2) . '/cli/bootstrap_cli.php';
        $cmd = sprintf(
            'SERVICEANKER_MAINTENANCE_FLAG=%s php -r %s',
            escapeshellarg($flagFile),
            escapeshellarg('require ' . var_export($bootstrapPath, true) . '; echo "RAN_WORKER";')
        );

        $output = (string) shell_exec($cmd);
        $this->assertStringContains('[SKIP] Wartungsmodus aktiv', $output, 'CLI-Bootstrap bricht bei gesetztem Flag kontrolliert ab');
        $this->assertFalse(str_contains($output, 'RAN_WORKER'), 'Worker-Code nach bootstrap_cli wird bei aktivem Flag nicht ausgeführt');

        @unlink($flagFile);
    }

    private function testEnableAndDisableThrowWhenFlagFileIsNotWritable(): void
    {
        $queues = [];
        $locks  = [];
        $procs  = [];
        $pdo = $this->createMockPdo($queues, $locks, $procs);

        // Zielpfad ist ein Verzeichnis -> file_put_contents schlägt deterministisch (auch als root) fehl
        $dirAsFlag = $this->tempBaseDir . '/storage/not_a_file_dir';
        @mkdir($dirAsFlag, 0775, true);

        $service = new MaintenanceModeService(
            pdo:            $pdo,
            auditLogger:    null,
            basePath:       $this->tempBaseDir,
            flagFile:       $dirAsFlag,
            processScanner: static fn(): array => []
        );

        $enableThrew = false;
        try {
            $service->enable(1, 'Admin');
        } catch (RuntimeException $e) {
            $enableThrew = str_contains($e->getMessage(), 'konnte nicht geschrieben werden');
        }
        $this->assertTrue($enableThrew, 'enable() wirft RuntimeException bei fehlgeschlagener Flag-Erstellung');

        $disableThrew = false;
        try {
            $service->disable(1);
        } catch (RuntimeException $e) {
            $disableThrew = str_contains($e->getMessage(), 'konnte nicht entfernt werden');
        }
        $this->assertTrue($disableThrew, 'disable() wirft RuntimeException wenn Flag nicht entfernt werden kann');

        @rmdir($dirAsFlag);
    }

    private function testMaintenanceUiAndJsHooksPresent(): void
    {
        $rootDir = dirname(__DIR__, 2);
        $viewHtml = (string) file_get_contents($rootDir . '/views/admin/settings/system.php');
        $jsSource = (string) file_get_contents($rootDir . '/public/assets/js/modules/admin_settings.js');

        $this->assertStringContains('id="btn-maint-refresh"', $viewHtml, 'Prüf-Button in Settings-View vorhanden');
        $this->assertStringContains('id="maint-toggle-form"', $viewHtml, 'Toggle-Formular in Settings-View vorhanden');
        $this->assertStringContains('id="btn-maint-toggle"', $viewHtml, 'Aktivieren/Beenden-Button in Settings-View vorhanden');
        $this->assertStringContains('id="maint-queues-list"', $viewHtml, 'Queue-Liste mit ID für Live-Updates vorhanden');

        $this->assertStringContains('toast.error', $jsSource, 'admin_settings.js meldet Fehler per Toast');
        $this->assertStringContains('toast.success', $jsSource, 'admin_settings.js meldet Erfolge per Toast');
        $this->assertStringContains('X-Requested-With', $jsSource, 'admin_settings.js sendet X-Requested-With-Header');
        $this->assertStringContains('maint-queues-list', $jsSource, 'admin_settings.js aktualisiert Queue-Liste live');
    }

    private function cleanupDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $p = $dir . '/' . $item;
            if (is_dir($p)) {
                $this->cleanupDir($p);
            } else {
                @unlink($p);
            }
        }
        @rmdir($dir);
    }

    private function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(
                ($message !== '' ? $message . ' - ' : '') .
                'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
            );
        }
    }

    private function assertTrue(bool $condition, string $message = ''): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException('Assertion failed: ' . ($message !== '' ? $message : 'Condition is false'));
        }
    }

    private function assertFalse(bool $condition, string $message = ''): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException('Assertion failed: ' . ($message !== '' ? $message : 'Condition is true'));
        }
    }

    private function assertStringContains(string $needle, string $haystack, string $message = ''): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException(
                ($message !== '' ? $message . ': ' : '') . "String does not contain '{$needle}'. Got: {$haystack}"
            );
        }
    }
}

if (php_sapi_name() === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    (new MaintenanceModeTest())->runAll();
}

