<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\DatabaseConnection;
use App\Core\ProcessLock;
use App\DTOs\RecordAuditLogDto;
use PDO;
use Throwable;

/**
 * Service zur Steuerung des globalen Wartungsmodus (/storage/maintenance.flag)
 * sowie zur Durchführung der Ruhe-/Drain-Prüfung (Worker-Locks, Queues,
 * CLI-Prozesse, Datenbank-Transaktionen und aktive Ticket-Bearbeitungen).
 */
final class MaintenanceModeService
{
    private string $basePath;
    private string $flagFile;

    /**
     * @var callable|null Optionaler Callback zur Prozess-Erkennung (für deterministische Tests)
     */
    private $processScanner;

    public function __construct(
        private ?PDO $pdo = null,
        private ?AuditLoggerService $auditLogger = null,
        ?string $basePath = null,
        ?string $flagFile = null,
        ?callable $processScanner = null
    ) {
        $this->basePath       = $basePath ?? dirname(__DIR__, 2);
        $this->flagFile       = $flagFile ?? ($this->basePath . '/storage/maintenance.flag');
        $this->processScanner = $processScanner;
    }

    // =========================================================================
    // 1. WARTUNGS-FLAG-STEUERUNG (ENABLE / DISABLE / DETAILS)
    // =========================================================================

    public function getFlagFilePath(): string
    {
        return $this->flagFile;
    }

    /**
     * Prüft, ob das Wartungs-Flag aktuell gesetzt ist.
     */
    public function isActive(): bool
    {
        if (file_exists($this->flagFile)) {
            return true;
        }

        $alt = $this->basePath . '/app/storage/maintenance.flag';
        return file_exists($alt);
    }

    /**
     * Liest die Metadaten aus der Flag-Datei.
     *
     * @return array<string, mixed>|null
     */
    public function getDetails(): ?array
    {
        $target = file_exists($this->flagFile)
            ? $this->flagFile
            : ($this->basePath . '/app/storage/maintenance.flag');

        if (!file_exists($target)) {
            return null;
        }

        $raw = @file_get_contents($target);
        if ($raw === false || trim($raw) === '') {
            return [
                'active'     => true,
                'reason'     => 'Planmäßige Systemwartung',
                'created_at' => gmdate('Y-m-d\TH:i:s\Z', (int) (@filemtime($target) ?: time())),
            ];
        }

        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        return [
            'active'     => true,
            'reason'     => trim($raw),
            'created_at' => gmdate('Y-m-d\TH:i:s\Z', (int) (@filemtime($target) ?: time())),
        ];
    }

    /**
     * Aktiviert den Wartungsmodus durch Anlegen von /storage/maintenance.flag.
     *
     * @return array<string, mixed>
     */
    public function enable(
        ?int $actorUserId = null,
        ?string $actorName = null,
        ?string $reason = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): array {
        \App\Core\DemoMode::assertNotDemoMode('Wartungsmodus aktivieren');

        $storageDir = dirname($this->flagFile);
        if (!is_dir($storageDir) && !@mkdir($storageDir, 0775, true) && !is_dir($storageDir)) {
            throw new \RuntimeException(
                "Das Verzeichnis für das Wartungs-Flag ({$storageDir}) konnte nicht erstellt werden. Bitte prüfe die Schreibrechte auf /storage."
            );
        }

        $effectiveReason = ($reason !== null && trim($reason) !== '')
            ? trim($reason)
            : 'Planmäßige Systemwartung';

        $details = [
            'active'        => true,
            'reason'        => $effectiveReason,
            'actor_user_id' => $actorUserId,
            'actor_name'    => $actorName,
            'created_at'    => gmdate('Y-m-d\TH:i:s\Z'),
        ];

        $payload = (string) json_encode($details, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (@file_put_contents($this->flagFile, $payload) === false) {
            throw new \RuntimeException(
                "Das Wartungs-Flag ({$this->flagFile}) konnte nicht geschrieben werden. Bitte prüfe die Schreibrechte auf /storage."
            );
        }

        $altDir = $this->basePath . '/app/storage';
        if (is_dir($altDir)) {
            @file_put_contents($altDir . '/maintenance.flag', $payload);
        }

        $this->recordAudit(
            actorUserId: $actorUserId,
            action:      'system.maintenance_enabled',
            oldValues:   ['maintenance_mode' => false],
            newValues:   ['maintenance_mode' => true, 'reason' => $effectiveReason],
            ipAddress:   $ipAddress,
            userAgent:   $userAgent
        );

        return $details;
    }

    /**
     * Deaktiviert den Wartungsmodus durch Entfernen von /storage/maintenance.flag.
     */
    public function disable(
        ?int $actorUserId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): void {
        \App\Core\DemoMode::assertNotDemoMode('Wartungsmodus deaktivieren');

        if (file_exists($this->flagFile) && !@unlink($this->flagFile)) {
            throw new \RuntimeException(
                "Das Wartungs-Flag ({$this->flagFile}) konnte nicht entfernt werden. Bitte prüfe die Schreibrechte auf /storage."
            );
        }

        $altFile = $this->basePath . '/app/storage/maintenance.flag';
        if (file_exists($altFile) && !@unlink($altFile)) {
            throw new \RuntimeException(
                "Das Wartungs-Flag ({$altFile}) konnte nicht entfernt werden. Bitte prüfe die Schreibrechte auf /app/storage."
            );
        }

        $this->recordAudit(
            actorUserId: $actorUserId,
            action:      'system.maintenance_disabled',
            oldValues:   ['maintenance_mode' => true],
            newValues:   ['maintenance_mode' => false],
            ipAddress:   $ipAddress,
            userAgent:   $userAgent
        );
    }

    // =========================================================================
    // 2. SYSTEM-RUHE- & DRAIN-PRÜFUNG (WORKER, QUEUES, PROZESSE, DB & LOCKS)
    // =========================================================================

    /**
     * Prüft sämtliche Hintergrund-Worker, Queues, CLI-Prozesse, DB-Transaktionen
     * und aktive Ticket-Bearbeitungen, um festzustellen, ob das System komplett "ruhig" ist.
     *
     * @return array{
     *     maintenance_active: bool,
     *     flag_file: string,
     *     details: ?array<string, mixed>,
     *     is_quiet: bool,
     *     ready_for_maintenance: bool,
     *     state: 'inactive'|'draining'|'ready',
     *     state_label: string,
     *     blockers_count: int,
     *     blockers: list<string>,
     *     workers: array{active_count: int, error_count: int, total_count: int, items: list<array{key: string, name: string, lock_file: string, is_running: bool, lock_error: ?string, last_activity: ?string}>},
     *     queues: array{in_progress_count: int, items: list<array{key: string, name: string, in_progress: int, queued: int}>},
     *     cli_processes: array{active_count: int, items: list<array{pid: int, command: string}>},
     *     database: array{active_count: int, open_transactions: int, active_queries: int, items: list<array{id: string, state: string, info: string}>},
     *     ticket_locks: array{active_count: int, items: list<array{ticket_id: int, user_id: int, username: string, mode: string, last_heartbeat_at: string}>},
     *     checked_at: string
     * }
     */
    public function getReadinessStatus(?int $excludeAdminUserId = null): array
    {
        $maintenanceActive = $this->isActive();
        $details           = $maintenanceActive ? $this->getDetails() : null;

        $workers       = $this->checkWorkerLocks();
        $queues        = $this->checkInProgressQueues();
        $cliProcesses  = $this->checkCliProcesses();
        $database      = $this->checkDatabaseActivity();
        $ticketLocks   = $this->checkActiveTicketLocks($excludeAdminUserId);

        $blockers = [];

        if ($workers['active_count'] > 0) {
            $runningNames = [];
            foreach ($workers['items'] as $w) {
                if ($w['is_running']) {
                    $runningNames[] = $w['name'];
                }
            }
            $blockers[] = sprintf(
                '%d Hintergrund-Worker noch aktiv (%s)',
                $workers['active_count'],
                implode(', ', $runningNames)
            );
        }

        if (($workers['error_count'] ?? 0) > 0) {
            $errorNames = [];
            foreach ($workers['items'] as $w) {
                if (($w['lock_error'] ?? null) !== null) {
                    $errorNames[] = $w['name'];
                }
            }
            $blockers[] = sprintf(
                '%d Worker-Lock(s) nicht prüfbar – Dateirechte/Backend prüfen (%s)',
                (int) $workers['error_count'],
                implode(', ', $errorNames)
            );
        }

        if ($cliProcesses['active_count'] > 0) {
            $blockers[] = sprintf(
                '%d laufender CLI-Worker-Prozess im System erkannt',
                $cliProcesses['active_count']
            );
        }

        if ($queues['in_progress_count'] > 0) {
            $blockers[] = sprintf(
                '%d Queue-Job(s) befinden sich aktuell mitten im Versand/Processing',
                $queues['in_progress_count']
            );
        }

        if ($database['active_count'] > 0) {
            $blockers[] = sprintf(
                '%d aktive Datenbank-Transaktion(en) / Abfrage(n) laufen noch',
                $database['active_count']
            );
        }

        if ($ticketLocks['active_count'] > 0) {
            $blockers[] = sprintf(
                '%d Benutzer bearbeiten aktuell noch aktiv ein Ticket (Heartbeat < 60s)',
                $ticketLocks['active_count']
            );
        }

        $isQuiet = count($blockers) === 0;
        $readyForMaintenance = $maintenanceActive && $isQuiet;

        if (!$maintenanceActive) {
            $state = 'inactive';
            $stateLabel = 'Normalbetrieb – Wartungsmodus ist nicht aktiviert.';
        } elseif (!$isQuiet) {
            $state = 'draining';
            $stateLabel = 'Drain-Phase läuft – Warte auf den Abschluss laufender Hintergrundprozesse...';
        } else {
            $state = 'ready';
            $stateLabel = 'OK – Alles ruhig! Wartungsarbeiten können jetzt sicher durchgeführt werden.';
        }

        return [
            'maintenance_active'    => $maintenanceActive,
            'flag_file'             => '/storage/maintenance.flag',
            'details'               => $details,
            'is_quiet'              => $isQuiet,
            'ready_for_maintenance' => $readyForMaintenance,
            'state'                 => $state,
            'state_label'           => $stateLabel,
            'blockers_count'        => count($blockers),
            'blockers'              => $blockers,
            'workers'               => $workers,
            'queues'                => $queues,
            'cli_processes'         => $cliProcesses,
            'database'              => $database,
            'ticket_locks'          => $ticketLocks,
            'checked_at'            => gmdate('d.m.Y H:i:s') . ' UTC',
        ];
    }

    /**
     * Prüft alle 19 CLI-Worker nicht-blockierend über `App\Core\ProcessLock::probe()` (OS-`flock` oder DB-Advisory-Lock).
     * Hält ein Prozess einen Lock, gilt der Worker als aktiv; Öffnungs-/Berechtigungsfehler werden explizit als
     * `lock_error` (Blocker) gemeldet statt still als „ruhig“ maskiert zu werden.
     *
     * @return array{
     *     active_count: int,
     *     error_count: int,
     *     total_count: int,
     *     items: list<array{key: string, name: string, lock_file: string, is_running: bool, lock_error: ?string, last_activity: ?string}>
     * }
     */
    public function checkWorkerLocks(): array
    {
        $workerDefinitions = [
            'cron_sla_check' => [
                'name'       => 'SLA-Überwachung (cron_sla_check)',
                'lock_name'  => 'cron_sla_check',
                'legacy_log' => $this->basePath . '/storage/logs/cron_sla_check.lock',
                'allow_db'   => true,
            ],
            'cron_ticket_auto_close' => [
                'name'       => 'Ticket-Auto-Close (cron_ticket_auto_close)',
                'lock_name'  => 'cron_ticket_auto_close',
                'legacy_log' => $this->basePath . '/storage/logs/cron_ticket_auto_close.lock',
                'allow_db'   => true,
            ],
            'cron_mail_ingest' => [
                'name'       => 'E-Mail-Ingest IMAP/Graph (cron_mail_ingest)',
                'lock_name'  => 'cron_mail_ingest',
                'legacy_log' => $this->basePath . '/storage/logs/cron_mail_ingest.lock',
                'allow_db'   => true,
            ],
            'cron_mail_queue' => [
                'name'       => 'E-Mail-Ausgangs-Queue (cron_mail_queue)',
                'lock_name'  => 'cron_mail_queue',
                'legacy_log' => $this->basePath . '/storage/logs/cron_mail_queue.lock',
                'allow_db'   => true,
            ],
            'cron_webhook_queue' => [
                'name'       => 'Webhook-Dispatch-Queue (cron_webhook_queue)',
                'lock_name'  => 'cron_webhook_queue',
                'legacy_log' => $this->basePath . '/storage/logs/cron_webhook_queue.lock',
                'allow_db'   => true,
            ],
            'cron_gdpr_cleanup' => [
                'name'       => 'DSGVO-Bereinigung (cron_gdpr_cleanup)',
                'lock_name'  => 'cron_gdpr_cleanup',
                'legacy_log' => $this->basePath . '/storage/logs/cron_gdpr_cleanup.lock',
                'allow_db'   => true,
            ],
            'cron_irm_provision' => [
                'name'       => 'IRM-Provisionierung (cron_irm_provision)',
                'lock_name'  => 'cron_irm_provision',
                'legacy_log' => null,
                'allow_db'   => true,
            ],
            'cron_irm_lifecycle' => [
                'name'       => 'IRM-Lifecycle & Ablaufprüfung (cron_irm_lifecycle)',
                'lock_name'  => 'cron_irm_lifecycle',
                'legacy_log' => null,
                'allow_db'   => true,
            ],
            'ldap_sync' => [
                'name'       => 'LDAP/AD-Synchronisation (ldap_sync)',
                'lock_name'  => 'ldap_sync',
                'legacy_log' => null,
                'allow_db'   => true,
            ],
            'cron_procurement_sla_check' => [
                'name'       => 'App-Procurement SLA-Überwachung (cron_procurement_sla_check)',
                'lock_name'  => 'cron_procurement_sla_check',
                'legacy_log' => $this->basePath . '/storage/logs/cron_procurement_sla_check.lock',
                'allow_db'   => true,
            ],
            'cron_contract_monitor' => [
                'name'       => 'Vertrags-Überwachung (cron_contract_monitor)',
                'lock_name'  => 'cron_contract_monitor',
                'legacy_log' => $this->basePath . '/storage/logs/cron_contract_monitor.lock',
                'allow_db'   => true,
            ],
            'cron_external_cmdb_sync' => [
                'name'       => 'Externe CMDB-Synchronisation (cron_external_cmdb_sync)',
                'lock_name'  => 'cron_external_cmdb_sync',
                'legacy_log' => $this->basePath . '/storage/logs/cron_external_cmdb_sync.lock',
                'allow_db'   => true,
            ],
            'worker_cmdb_sync_queue' => [
                'name'       => 'CMDB Sync-Queue Worker (worker_cmdb_sync_queue)',
                'lock_name'  => 'worker_cmdb_sync_queue',
                'legacy_log' => $this->basePath . '/storage/logs/worker_cmdb_sync_queue.lock',
                'allow_db'   => true,
            ],
            'cron_sacm_policy_audit' => [
                'name'       => 'SACM Policy-Audit (cron_sacm_policy_audit)',
                'lock_name'  => 'cron_sacm_policy_audit',
                'legacy_log' => $this->basePath . '/storage/logs/cron_sacm_policy_audit.lock',
                'allow_db'   => true,
            ],
            'cron_vulnerability_sla_check' => [
                'name'       => 'Schwachstellen-SLA-Monitor (cron_vulnerability_sla_check)',
                'lock_name'  => 'vulnerability_sla_check',
                'legacy_log' => null,
                'allow_db'   => true,
            ],
            'cron_vulnerability_feed_sync' => [
                'name'       => 'Schwachstellen-Feed-Sync (cron_vulnerability_feed_sync)',
                'lock_name'  => 'vulnerability_feed_sync',
                'legacy_log' => null,
                'allow_db'   => true,
            ],
            'cron_vulnerability_scanner_sync' => [
                'name'       => 'Schwachstellen-Scanner-Sync (cron_vulnerability_scanner_sync)',
                'lock_name'  => 'vulnerability_scanner_sync',
                'legacy_log' => null,
                'allow_db'   => true,
            ],
            'cron_vulnerability_recorrelate' => [
                'name'       => 'Schwachstellen-Bestandsabgleich (cron_vulnerability_recorrelate)',
                'lock_name'  => 'vulnerability_recorrelate',
                'legacy_log' => null,
                'allow_db'   => true,
            ],
            'cron_log_rotation' => [
                'name'       => 'Log-Rotation & Überlaufschutz (cron_log_rotation)',
                'lock_name'  => 'cron_log_rotation',
                'legacy_log' => $this->basePath . '/storage/logs/cron_log_rotation.lock',
                'allow_db'   => false,
            ],
        ];

        $items       = [];
        $activeCount = 0;
        $errorCount  = 0;
        $pdo         = ProcessLock::resolveBackend() === ProcessLock::BACKEND_DB ? $this->getPdo() : null;

        foreach ($workerDefinitions as $key => $def) {
            $probe = ProcessLock::probe(
                name:           $def['lock_name'],
                basePath:       $this->basePath,
                legacyLogPath:  $def['legacy_log'],
                pdo:            $pdo,
                allowDbBackend: $def['allow_db'],
            );

            if ($probe['is_running']) {
                $activeCount++;
            }
            if ($probe['error'] !== null) {
                $errorCount++;
            }

            $items[] = [
                'key'           => $key,
                'name'          => $def['name'],
                'lock_file'     => $probe['lock_file'],
                'is_running'    => $probe['is_running'],
                'lock_error'    => $probe['error'],
                'last_activity' => $probe['last_activity'],
            ];
        }

        return [
            'active_count' => $activeCount,
            'error_count'  => $errorCount,
            'total_count'  => count($items),
            'items'        => $items,
        ];
    }

    /**
     * Prüft die asynchronen Warteschlangen auf Einträge, die gerade aktiv verarbeitet werden
     * ('sending' bzw. 'processing').
     *
     * @return array{
     *     in_progress_count: int,
     *     items: list<array{key: string, name: string, in_progress: int, queued: int}>
     * }
     */
    public function checkInProgressQueues(): array
    {
        $queues = [
            'mail_queue' => [
                'name'               => 'E-Mail-Versand-Queue (mail_queue)',
                'in_progress_status' => 'sending',
                'queued_status'      => 'queued',
            ],
            'webhook_queue' => [
                'name'               => 'Webhook-Queue (webhook_queue)',
                'in_progress_status' => 'sending',
                'queued_status'      => 'queued',
            ],
            'irm_provisioning_queue' => [
                'name'               => 'IRM-Provisioning-Queue (irm_provisioning_queue)',
                'in_progress_status' => 'processing',
                'queued_status'      => 'pending',
            ],
            'cmdb_sync_queue' => [
                'name'               => 'Externe CMDB-Sync-Queue (cmdb_sync_queue)',
                'in_progress_status' => 'processing',
                'queued_status'      => 'pending',
            ],
        ];

        $items = [];
        $totalInProgress = 0;
        $pdo = $this->getPdo();

        foreach ($queues as $table => $meta) {
            $inProgress = 0;
            $queued     = 0;

            if ($pdo !== null) {
                try {
                    $stmt = $pdo->prepare("
                        SELECT `status`, COUNT(*) AS `cnt`
                        FROM `{$table}`
                        WHERE `status` IN (:in_prog, :queued)
                        GROUP BY `status`
                    ");
                    $stmt->execute([
                        ':in_prog' => $meta['in_progress_status'],
                        ':queued'  => $meta['queued_status'],
                    ]);
                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        $st  = (string) ($row['status'] ?? '');
                        $cnt = (int) ($row['cnt'] ?? 0);
                        if ($st === $meta['in_progress_status']) {
                            $inProgress = $cnt;
                        } elseif ($st === $meta['queued_status']) {
                            $queued = $cnt;
                        }
                    }
                } catch (Throwable) {
                    // Tabelle existiert evtl. in minimalem Test-Schema nicht
                }
            }

            $totalInProgress += $inProgress;
            $items[] = [
                'key'         => $table,
                'name'        => $meta['name'],
                'in_progress' => $inProgress,
                'queued'      => $queued,
            ];
        }

        return [
            'in_progress_count' => $totalInProgress,
            'items'             => $items,
        ];
    }

    /**
     * Prüft über /proc (Linux/Container), ob aktuell CLI-Worker-Skripte (cron_*.php, worker.php, ldap_sync.php)
     * als Betriebssystemprozesse ausgeführt werden.
     *
     * @return array{
     *     active_count: int,
     *     items: list<array{pid: int, command: string}>
     * }
     */
    public function checkCliProcesses(): array
    {
        if (\App\Core\DemoMode::isEnabled()) {
            return ['active_count' => 0, 'items' => []];
        }

        if ($this->processScanner !== null) {
            $customItems = ($this->processScanner)();
            return [
                'active_count' => count($customItems),
                'items'        => $customItems,
            ];
        }

        $items = [];
        $myPid = (int) getmypid();

        if (!$this->isPathAllowedByOpenBasedir('/proc') || !@is_dir('/proc') || !@is_readable('/proc')) {
            return ['active_count' => 0, 'items' => []];
        }

        $workerPatterns = [
            'cron_sla_check.php',
            'cron_ticket_auto_close.php',
            'cron_mail_ingest.php',
            'cron_mail_queue.php',
            'cron_webhook_queue.php',
            'cron_gdpr_cleanup.php',
            'cron_irm_provision.php',
            'cron_irm_lifecycle.php',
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
            'ldap_sync.php',
            'bin/worker.php',
        ];

        $entries = @scandir('/proc');
        if (!is_array($entries)) {
            return ['active_count' => 0, 'items' => []];
        }

        foreach ($entries as $entry) {
            if (!ctype_digit($entry)) {
                continue;
            }
            $pid = (int) $entry;
            if ($pid <= 0 || $pid === $myPid) {
                continue;
            }

            $cmdlineFile = "/proc/{$pid}/cmdline";
            if (!@is_readable($cmdlineFile)) {
                continue;
            }

            $rawCmd = @file_get_contents($cmdlineFile);
            if ($rawCmd === false || $rawCmd === '') {
                continue;
            }

            $cmd = trim(str_replace("\0", ' ', $rawCmd));
            if ($cmd === '') {
                continue;
            }

            foreach ($workerPatterns as $pattern) {
                if (str_contains($cmd, $pattern)) {
                    $items[] = [
                        'pid'     => $pid,
                        'command' => $cmd,
                    ];
                    break;
                }
            }
        }

        return [
            'active_count' => count($items),
            'items'        => $items,
        ];
    }

    /**
     * Prüft vor Dateisystemaufrufen, ob ein Pfad durch open_basedir blockiert wird,
     * um PHP-Warnungen (open_basedir restriction in effect) im Output-Stream zu verhindern.
     */
    private function isPathAllowedByOpenBasedir(string $path): bool
    {
        $openBasedir = (string) ini_get('open_basedir');
        if (trim($openBasedir) === '') {
            return true;
        }

        $normalizedTarget = rtrim(str_replace('\\', '/', $path), '/') . '/';
        $allowedDirs = explode(PATH_SEPARATOR, $openBasedir);

        foreach ($allowedDirs as $dir) {
            $dir = trim($dir);
            if ($dir === '') {
                continue;
            }
            $normalizedDir = rtrim(str_replace('\\', '/', $dir), '/') . '/';
            if (str_starts_with($normalizedTarget, $normalizedDir)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Prüft die Datenbank auf offene Transaktionen und aktiv laufende Abfragen
     * (ausgenommen die eigene Prüf-Verbindung).
     *
     * @return array{
     *     active_count: int,
     *     open_transactions: int,
     *     active_queries: int,
     *     items: list<array{id: string, state: string, info: string}>
     * }
     */
    public function checkDatabaseActivity(): array
    {
        if (\App\Core\DemoMode::isEnabled()) {
            return [
                'active_count'      => 0,
                'open_transactions' => 0,
                'active_queries'    => 0,
                'items'             => [],
            ];
        }

        $pdo = $this->getPdo();
        if ($pdo === null) {
            return [
                'active_count'      => 0,
                'open_transactions' => 0,
                'active_queries'    => 0,
                'items'             => [],
            ];
        }

        $driver = $pdo instanceof DatabaseConnection
            ? $pdo->getDriverName()
            : strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

        $openTransactions = 0;
        $activeQueries    = 0;
        $items            = [];

        try {
            if ($driver === 'mysql' || $driver === 'mariadb') {
                // 1. Laufende Abfragen anderer Verbindungen
                $stmt = $pdo->query("
                    SELECT `ID`, `COMMAND`, `STATE`, `TIME`, `INFO`
                    FROM `information_schema`.`PROCESSLIST`
                    WHERE `ID` != CONNECTION_ID()
                      AND `COMMAND` NOT IN ('Sleep', 'Daemon', 'Binlog Dump', 'Binlog Dump GTID', 'Connect')
                ");
                if ($stmt !== false) {
                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        $activeQueries++;
                        // Keine rohen SQL-Texte im Wartungsstatus preisgeben (LOW-08)
                        $cmd = (string) ($row['COMMAND'] ?? 'Query');
                        $items[] = [
                            'id'    => (string) ($row['ID'] ?? ''),
                            'state' => (string) ($row['STATE'] ?: $cmd ?: 'Query'),
                            'info'  => 'Aktive DB-Operation (' . $cmd . ')',
                        ];
                    }
                }

                // 2. Offene InnoDB-Transaktionen (falls vorhanden)
                try {
                    $trxStmt = $pdo->query("
                        SELECT `trx_id`, `trx_state`, `trx_query`, `trx_mysql_thread_id`
                        FROM `information_schema`.`INNODB_TRX`
                        WHERE `trx_mysql_thread_id` != CONNECTION_ID()
                    ");
                    if ($trxStmt !== false) {
                        while ($trx = $trxStmt->fetch(PDO::FETCH_ASSOC)) {
                            $openTransactions++;
                            $items[] = [
                                'id'    => 'TRX-' . (string) ($trx['trx_id'] ?? ''),
                                'state' => 'Transaction (' . (string) ($trx['trx_state'] ?? 'RUNNING') . ')',
                                'info'  => 'Offene Datenbank-Transaktion',
                            ];
                        }
                    }
                } catch (Throwable) {
                    // Optional falls Berechtigung für INNODB_TRX fehlt
                }
            } elseif ($driver === 'pgsql') {
                $stmt = $pdo->query("
                    SELECT pid, state, query
                    FROM pg_stat_activity
                    WHERE pid != pg_backend_pid()
                      AND state IN ('active', 'idle in transaction', 'idle in transaction (aborted)')
                ");
                if ($stmt !== false) {
                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        $st = (string) ($row['state'] ?? '');
                        if (str_starts_with($st, 'idle in transaction')) {
                            $openTransactions++;
                        } else {
                            $activeQueries++;
                        }
                        $items[] = [
                            'id'    => (string) ($row['pid'] ?? ''),
                            'state' => $st,
                            'info'  => str_starts_with($st, 'idle in transaction') ? 'Offene Datenbank-Transaktion' : 'Aktive DB-Operation',
                        ];
                    }
                }
            } elseif ($driver === 'sqlsrv') {
                $stmt = $pdo->query("
                    SELECT session_id, status, command
                    FROM sys.dm_exec_requests
                    WHERE session_id != @@SPID AND session_id > 50
                ");
                if ($stmt !== false) {
                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        $activeQueries++;
                        $items[] = [
                            'id'    => (string) ($row['session_id'] ?? ''),
                            'state' => (string) ($row['status'] ?? 'running'),
                            'info'  => (string) ($row['command'] ?? 'SQL-Request'),
                        ];
                    }
                }
            }
        } catch (Throwable) {
            // Fallback bei eingeschränkten Katalogrechten
        }

        return [
            'active_count'      => count($items),
            'open_transactions' => $openTransactions,
            'active_queries'    => $activeQueries,
            'items'             => $items,
        ];
    }

    /**
     * Prüft, ob aktuell noch Benutzer aktiv in einem Ticket arbeiten
     * (Heartbeat innerhalb der letzten 60 Sekunden).
     *
     * @return array{
     *     active_count: int,
     *     items: list<array{ticket_id: int, user_id: int, username: string, mode: string, last_heartbeat_at: string}>
     * }
     */
    public function checkActiveTicketLocks(?int $excludeAdminUserId = null): array
    {
        $pdo = $this->getPdo();
        if ($pdo === null) {
            return ['active_count' => 0, 'items' => []];
        }

        $items = [];
        try {
            $threshold = gmdate('Y-m-d H:i:s', time() - 60);

            $sql = "
                SELECT
                    tl.`ticket_id`,
                    tl.`user_id`,
                    tl.`mode`,
                    tl.`last_heartbeat_at`,
                    u.`username`
                FROM `ticket_locks` tl
                LEFT JOIN `users` u ON u.`id` = tl.`user_id`
                WHERE tl.`last_heartbeat_at` >= :threshold
            ";
            $params = [':threshold' => $threshold];

            if ($excludeAdminUserId !== null && $excludeAdminUserId > 0) {
                $sql .= " AND tl.`user_id` != :exclude_user_id";
                $params[':exclude_user_id'] = $excludeAdminUserId;
            }

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $items[] = [
                    'ticket_id'         => (int) ($row['ticket_id'] ?? 0),
                    'user_id'           => (int) ($row['user_id'] ?? 0),
                    'username'          => (string) ($row['username'] ?? ('User #' . ($row['user_id'] ?? ''))),
                    'mode'              => (string) ($row['mode'] ?? 'viewing'),
                    'last_heartbeat_at' => (string) ($row['last_heartbeat_at'] ?? ''),
                ];
            }
        } catch (Throwable) {
            // Optional falls Tabelle noch nicht migriert ist
        }

        return [
            'active_count' => count($items),
            'items'        => $items,
        ];
    }

    private function getPdo(): ?PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }

        try {
            return Database::getConnection();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $oldValues
     * @param array<string, mixed> $newValues
     */
    private function recordAudit(
        ?int $actorUserId,
        string $action,
        array $oldValues,
        array $newValues,
        ?string $ipAddress,
        ?string $userAgent
    ): void {
        if ($this->auditLogger === null) {
            return;
        }

        try {
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: ($actorUserId !== null && $actorUserId > 0) ? $actorUserId : null,
                entityType:  'system_maintenance',
                entityId:    1,
                action:      $action,
                oldValues:   $oldValues,
                newValues:   $newValues,
                ipAddress:   $ipAddress ?? '127.0.0.1',
                userAgent:   $userAgent ?? 'CLI/System',
            ));
        } catch (Throwable) {
            // Audit-Log-Fehler darf Aktivierung/Deaktivierung des Wartungsmodus nicht verhindern
        }
    }
}

