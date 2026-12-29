<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Zentraler, neustart- und plattformübergreifender Prozess-Lock-Helper für CLI-Worker und Single-Flight-Jobs.
 *
 * Architektur- & Resilienz-Invarianten:
 * - Einheitliches Lock-Verzeichnis: sämtliche `.lock`-Dateien liegen unter `storage/locks/` (kein stilles
 *   Ausweichen auf `/tmp`, da Systemd `PrivateTmp=true` Web- und Worker-Locks sonst voneinander isolieren würde).
 * - Strikte Fehler-Trennung: Öffnungs-/Berechtigungsfehler (`fopen === false`) werden als `RuntimeException`
 *   eskalierend gemeldet statt still als aktiver Lock (`[SKIP]` / Exit 0) maskiert zu werden.
 * - Neustart-Sicherheit:
 *   - Im Standard-Backend (`LOCK_BACKEND=file`) werden OS-Kernel-Sperren (`flock(LOCK_EX | LOCK_NB)`) genutzt,
 *     die der Betriebssystem-Kernel (Linux, macOS, Windows `LockFileEx`) bei Absturz, `SIGKILL`, OOM oder
 *     unsauberem Neustart automatisch und sofort freigibt. Lock-Dateien bleiben bei normalem `release()` erhalten
 *     (vermeidet `unlink()`-Race-Conditions); Metadaten-Schreibzugriffe aktualisieren `filemtime()` zuverlässig.
 *   - Im Cluster-/Netzlaufwerk-Backend (`LOCK_BACKEND=db`) werden verbindungsgebundene Multi-DBMS-Advisory-Locks
 *     (`MySQL/MariaDB GET_LOCK`, `PostgreSQL pg_try_advisory_lock`, `MS SQL Server sp_getapplock`) über eine
 *     dedizierte PDO-Verbindung je Lock gehalten. Bei unsauberem Crash/Node-Ausfall gibt der DB-Server den Lock
 *     mit dem TCP-Verbindungsabbruch sofort frei – ganz ohne hängende NFSv3-NLM- oder NFSv4-Lease-Locks.
 */
final class ProcessLock
{
    public const BACKEND_FILE = 'file';
    public const BACKEND_DB   = 'db';

    /** @var list<string> Historische Worker-Locknamen, die früher in storage/logs/ abgelegt wurden */
    public const LEGACY_LOG_LOCK_NAMES = [
        'cron_sla_check',
        'cron_ticket_auto_close',
        'cron_ticket_follow_up',
        'cron_mail_ingest',
        'cron_mail_queue',
        'cron_webhook_queue',
        'cron_gdpr_cleanup',
        'cron_procurement_sla_check',
        'cron_contract_monitor',
        'cron_external_cmdb_sync',
        'worker_cmdb_sync_queue',
        'cron_sacm_policy_audit',
        'cron_log_rotation',
    ];

    /** @var resource|null */
    private $fileHandle;
    private ?PDO $dbConnection;
    private ?string $dbDriver;
    private ?string $dbLockKey;
    private ?int $pgKey1;
    private ?int $pgKey2;
    private bool $released = false;

    /**
     * @param resource|null $fileHandle
     */
    private function __construct(
        private readonly string $name,
        private readonly string $backend,
        private readonly string $lockFilePath,
        $fileHandle = null,
        ?PDO $dbConnection = null,
        ?string $dbDriver = null,
        ?string $dbLockKey = null,
        ?int $pgKey1 = null,
        ?int $pgKey2 = null,
    ) {
        $this->fileHandle   = is_resource($fileHandle) ? $fileHandle : null;
        $this->dbConnection = $dbConnection;
        $this->dbDriver     = $dbDriver;
        $this->dbLockKey    = $dbLockKey;
        $this->pgKey1       = $pgKey1;
        $this->pgKey2       = $pgKey2;
    }

    public function __destruct()
    {
        $this->release();
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getBackend(): string
    {
        return $this->backend;
    }

    public function getFilePath(): string
    {
        return $this->lockFilePath;
    }

    /**
     * Gibt das konfigurierte Lock-Backend zurück (`file` oder `db`).
     */
    public static function resolveBackend(?string $override = null): string
    {
        $raw = $override ?? (string) Env::get('LOCK_BACKEND', self::BACKEND_FILE);
        $normalized = strtolower(trim($raw));

        return $normalized === self::BACKEND_DB ? self::BACKEND_DB : self::BACKEND_FILE;
    }

    /**
     * Normalisiert einen Lock-Namen zu einem pfadsicheren Dateistamm.
     */
    public static function sanitizeName(string $name): string
    {
        $trimmed = trim($name);
        if (str_ends_with($trimmed, '.lock')) {
            $trimmed = substr($trimmed, 0, -5);
        }
        $safe = preg_replace('/[^a-zA-Z0-9_-]/', '_', $trimmed) ?? '';
        return $safe !== '' ? $safe : 'default';
    }

    /**
     * Liefert das kanonische Lock-Verzeichnis `<basePath>/storage/locks`.
     */
    public static function lockDirectory(?string $basePath = null): string
    {
        $root = $basePath ?? (defined('BASE_PATH') ? (string) BASE_PATH : dirname(__DIR__, 2));
        return rtrim($root, '/\\') . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'locks';
    }

    /**
     * Liefert den kanonischen Pfad `<basePath>/storage/locks/<safeName>.lock`.
     */
    public static function canonicalLockPath(string $name, ?string $basePath = null): string
    {
        return self::lockDirectory($basePath) . DIRECTORY_SEPARATOR . self::sanitizeName($name) . '.lock';
    }

    /**
     * Erwirbt einen exklusiven, nicht-blockierenden Prozess-Lock.
     *
     * Rückgabe:
     * - `ProcessLock`-Instanz bei Erfolg
     * - `null` ausschließlich, wenn ein anderer aktiver Prozess den Lock bereits hält
     *
     * @param (callable(): PDO)|null $dbConnectionFactory Optionaler Factory-Callback für dedizierte DB-Verbindungen (Tests)
     * @throws RuntimeException Bei Dateisystem-, Berechtigungs-, Verzeichnis- oder DB-Backend-Fehlern
     */
    public static function acquire(
        string $name,
        ?string $basePath = null,
        bool $allowDbBackend = true,
        ?string $backendOverride = null,
        ?callable $dbConnectionFactory = null,
    ): ?self {
        $safeName = self::sanitizeName($name);
        $lockPath = self::canonicalLockPath($safeName, $basePath);
        $backend  = $allowDbBackend ? self::resolveBackend($backendOverride) : self::BACKEND_FILE;

        if ($backend === self::BACKEND_DB) {
            return self::acquireDbLock($safeName, $lockPath, $dbConnectionFactory);
        }

        return self::acquireFileLock($safeName, $lockPath);
    }

    /**
     * Gibt den gehaltenen Lock idempotent frei.
     * Die `.lock`-Datei bleibt bestehen, um `unlink()`-Race-Conditions auszuschließen.
     */
    public function release(): void
    {
        if ($this->released) {
            return;
        }
        $this->released = true;

        if (is_resource($this->fileHandle)) {
            @flock($this->fileHandle, LOCK_UN);
            @fclose($this->fileHandle);
            $this->fileHandle = null;
        }

        if ($this->dbConnection !== null) {
            try {
                self::releaseDbAdvisoryLock(
                    $this->dbConnection,
                    (string) $this->dbDriver,
                    $this->dbLockKey,
                    $this->pgKey1,
                    $this->pgKey2,
                );
            } catch (Throwable) {
                // Verbindung wird unmittelbar geschlossen; der DB-Server gibt Session-Locks dabei ohnehin frei.
            }
            $this->dbConnection = null;
        }
    }

    /**
     * Prüft nicht-blockierend, ob ein Lock aktiv gehalten wird, und trennt dabei sauber zwischen
     * aktivem Lock (`running`), freiem Lock (`idle`) und Öffnungs-/Berechtigungsfehlern (`error`).
     *
     * @return array{
     *     state: 'running'|'idle'|'error',
     *     is_running: bool,
     *     lock_file: string,
     *     last_activity: ?string,
     *     last_activity_ts: ?int,
     *     error: ?string,
     *     backend: string
     * }
     */
    public static function probe(
        string $name,
        ?string $basePath = null,
        ?string $legacyLogPath = null,
        ?PDO $pdo = null,
        bool $allowDbBackend = true,
        ?string $backendOverride = null,
    ): array {
        $safeName      = self::sanitizeName($name);
        $canonicalPath = self::canonicalLockPath($safeName, $basePath);
        $relCanonical  = '/storage/locks/' . $safeName . '.lock';
        $backend       = $allowDbBackend ? self::resolveBackend($backendOverride) : self::BACKEND_FILE;

        // Primär kanonischen Pfad prüfen; bei frischem Upgrade optional einmalig Legacy-Pfad unter storage/logs/ lesen
        $targetPath = $canonicalPath;
        $relPath    = $relCanonical;
        if (!file_exists($canonicalPath) && $legacyLogPath !== null && file_exists($legacyLogPath)) {
            $targetPath = $legacyLogPath;
            $relPath    = '/storage/logs/' . basename($legacyLogPath);
        }

        $lastActivity   = null;
        $lastActivityTs = null;
        if (file_exists($targetPath)) {
            clearstatcache(true, $targetPath);
            $mtime = @filemtime($targetPath);
            if ($mtime !== false && $mtime > 0) {
                $lastActivityTs = $mtime;
                $lastActivity   = gmdate('d.m.Y H:i:s', $mtime) . ' UTC';
            }
        }

        if ($backend === self::BACKEND_DB) {
            $dbProbe = self::probeDbLock($safeName, $pdo);
            if ($dbProbe !== null) {
                return [
                    'state'            => $dbProbe['state'],
                    'is_running'       => $dbProbe['is_running'],
                    'lock_file'        => $relPath,
                    'last_activity'    => $lastActivity,
                    'last_activity_ts' => $lastActivityTs,
                    'error'            => $dbProbe['error'],
                    'backend'          => self::BACKEND_DB,
                ];
            }
        }

        if (!file_exists($targetPath)) {
            return [
                'state'            => 'idle',
                'is_running'       => false,
                'lock_file'        => $relCanonical,
                'last_activity'    => null,
                'last_activity_ts' => null,
                'error'            => null,
                'backend'          => self::BACKEND_FILE,
            ];
        }

        if (is_dir($targetPath) || is_link($targetPath)) {
            return [
                'state'            => 'error',
                'is_running'       => false,
                'lock_file'        => $relPath,
                'last_activity'    => $lastActivity,
                'last_activity_ts' => $lastActivityTs,
                'error'            => "Ungültiger Lock-Pfad (kein reguläres File): {$relPath}",
                'backend'          => self::BACKEND_FILE,
            ];
        }

        $handle = @fopen($targetPath, 'r+');
        if ($handle === false) {
            $osErr = self::lastPhpErrorMessage();
            return [
                'state'            => 'error',
                'is_running'       => false,
                'lock_file'        => $relPath,
                'last_activity'    => $lastActivity,
                'last_activity_ts' => $lastActivityTs,
                'error'            => "Lock-Datei nicht beschreibbar ({$relPath}): {$osErr}",
                'backend'          => self::BACKEND_FILE,
            ];
        }

        try {
            if (!@flock($handle, LOCK_EX | LOCK_NB)) {
                return [
                    'state'            => 'running',
                    'is_running'       => true,
                    'lock_file'        => $relPath,
                    'last_activity'    => $lastActivity,
                    'last_activity_ts' => $lastActivityTs,
                    'error'            => null,
                    'backend'          => self::BACKEND_FILE,
                ];
            }
            @flock($handle, LOCK_UN);
        } finally {
            @fclose($handle);
        }

        return [
            'state'            => 'idle',
            'is_running'       => false,
            'lock_file'        => $relPath,
            'last_activity'    => $lastActivity,
            'last_activity_ts' => $lastActivityTs,
            'error'            => null,
            'backend'          => self::BACKEND_FILE,
        ];
    }

    /**
     * Bereinigt sicher und race-condition-frei:
     * 1. veraltete dynamische Einmal-Locks (`osv_ci_sync_*.lock`) in `storage/locks/` (älter als `$maxAgeSeconds` und ungesperrt)
     * 2. abgelöste Legacy-Lock-Dateien in `storage/logs/`, sobald die kanonische Datei unter `storage/locks/` existiert
     *    und die Altdatei nicht gesperrt ist.
     *
     * @return array{ephemeral_removed: int, legacy_removed: int, errors: list<string>}
     */
    public static function pruneStaleEphemeralLocks(
        ?string $basePath = null,
        int $maxAgeSeconds = 86400,
        ?int $nowTs = null
    ): array {
        $now       = $nowTs ?? time();
        $root      = $basePath ?? (defined('BASE_PATH') ? (string) BASE_PATH : dirname(__DIR__, 2));
        $lockDir   = self::lockDirectory($root);
        $logDir    = rtrim($root, '/\\') . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
        $ephemeral = 0;
        $legacy    = 0;
        $errors    = [];

        // 1. Veraltete dynamische Per-CI-OSV-Locks bereinigen
        if (is_dir($lockDir)) {
            $entries = @scandir($lockDir);
            if (is_array($entries)) {
                foreach ($entries as $entry) {
                    if (preg_match('/^osv_ci_sync_\d+\.lock$/', $entry) !== 1) {
                        continue;
                    }
                    $fullPath = $lockDir . DIRECTORY_SEPARATOR . $entry;
                    if (is_link($fullPath) || !is_file($fullPath)) {
                        continue;
                    }
                    clearstatcache(true, $fullPath);
                    $mtime = @filemtime($fullPath);
                    if ($mtime === false || ($now - $mtime) < max(60, $maxAgeSeconds)) {
                        continue;
                    }
                    $removed = self::unlinkIfUnlocked($fullPath, $errors);
                    if ($removed) {
                        $ephemeral++;
                    }
                }
            }
        }

        // 2. Migrierte Alt-Locks unter storage/logs/ erst entfernen, wenn das kanonische Pendant existiert
        if (is_dir($logDir) && is_dir($lockDir)) {
            foreach (self::LEGACY_LOG_LOCK_NAMES as $workerName) {
                $legacyPath    = $logDir . DIRECTORY_SEPARATOR . $workerName . '.lock';
                $canonicalPath = $lockDir . DIRECTORY_SEPARATOR . $workerName . '.lock';
                if (is_link($legacyPath) || !is_file($legacyPath) || !is_file($canonicalPath)) {
                    continue;
                }
                if (self::unlinkIfUnlocked($legacyPath, $errors)) {
                    $legacy++;
                }
            }
        }

        return [
            'ephemeral_removed' => $ephemeral,
            'legacy_removed'    => $legacy,
            'errors'            => $errors,
        ];
    }

    /**
     * Prüft, ob ein temporäres Demo-Reset-Wartungsflag (`temporary_reset: true`, `phase: pre_db`)
     * nach einem unsauberen Prozessabbruch verwaist zurückblieb, während `demo_reset.lock` frei ist,
     * und entfernt es in diesem sicheren Fall selbstheilend.
     *
     * Flags der Phase `db_modifying` oder `interrupted` werden bewusst NICHT automatisch gelöscht,
     * damit Besucher nach einem Abbruch mitten im DDL-Drop keinen inkonsistenten 500-Zustand sehen.
     *
     * @return array{
     *     found: bool,
     *     phase: ?string,
     *     action: 'none'|'active_reset'|'auto_removed'|'requires_reset'|'error',
     *     message: ?string
     * }
     */
    public static function inspectOrRecoverOrphanedDemoMaintenanceFlag(
        ?string $basePath = null,
        ?PDO $pdo = null,
        ?string $backendOverride = null,
    ): array {
        $root     = rtrim($basePath ?? (defined('BASE_PATH') ? (string) BASE_PATH : dirname(__DIR__, 2)), '/\\');
        $flagPath = $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'maintenance.flag';
        $altPath  = $root . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'maintenance.flag';

        $targetFlag = is_file($flagPath) ? $flagPath : (is_file($altPath) ? $altPath : null);
        if ($targetFlag === null) {
            return ['found' => false, 'phase' => null, 'action' => 'none', 'message' => null];
        }

        $raw = @file_get_contents($targetFlag);
        if (!is_string($raw) || trim($raw) === '') {
            return ['found' => false, 'phase' => null, 'action' => 'none', 'message' => null];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || empty($decoded['temporary_reset'])) {
            return ['found' => false, 'phase' => null, 'action' => 'none', 'message' => null];
        }

        $phase = isset($decoded['phase']) && is_string($decoded['phase']) ? trim($decoded['phase']) : 'db_modifying';
        $probe = self::probe('demo_reset', $root, null, $pdo, true, $backendOverride);

        if ($probe['is_running']) {
            return [
                'found'   => true,
                'phase'   => $phase,
                'action'  => 'active_reset',
                'message' => 'Demo-Reset läuft aktuell regulär (demo_reset.lock aktiv).',
            ];
        }

        if ($probe['state'] === 'error') {
            return [
                'found'   => true,
                'phase'   => $phase,
                'action'  => 'error',
                'message' => $probe['error'] ?? 'Status von demo_reset.lock konnte nicht geprüft werden.',
            ];
        }

        if ($phase === 'pre_db') {
            $removedAny = false;
            foreach ([$flagPath, $altPath] as $candidate) {
                if (is_file($candidate) && @unlink($candidate)) {
                    $removedAny = true;
                }
            }
            if ($removedAny) {
                return [
                    'found'   => true,
                    'phase'   => $phase,
                    'action'  => 'auto_removed',
                    'message' => 'Verwaistes temporäres Demo-Reset-Flag (Phase pre_db, vor DB-Änderung) wurde automatisch bereinigt.',
                ];
            }
            return [
                'found'   => true,
                'phase'   => $phase,
                'action'  => 'error',
                'message' => 'Verwaistes temporäres Demo-Reset-Flag (Phase pre_db) konnte nicht entfernt werden (Schreibrechte prüfen).',
            ];
        }

        return [
            'found'   => true,
            'phase'   => $phase,
            'action'  => 'requires_reset',
            'message' => "Ein Demo-Reset wurde in Phase '{$phase}' unterbrochen (demo_reset.lock ist frei). Bitte 'php cli/reset_demo.php' erneut ausführen.",
        ];
    }

    /**
     * Vollständige Gesundheits- und Hygieneprüfung des Lock-Verzeichnisses (u. a. für
     * `php bin/worker.php locks:check`, Docker-Entrypoint und Systemd `ExecStartPre`).
     *
     * @return array{
     *     ok: bool,
     *     backend: string,
     *     lock_dir: string,
     *     dir_writable: bool,
     *     unwritable_files: list<string>,
     *     orphaned_temp_maintenance: array{found: bool, phase: ?string, action: string, message: ?string},
     *     pruned: array{ephemeral_removed: int, legacy_removed: int, errors: list<string>}
     * }
     */
    public static function inspectHealth(
        ?string $basePath = null,
        bool $prune = false,
        ?PDO $pdo = null,
        ?string $backendOverride = null,
    ): array {
        $root    = rtrim($basePath ?? (defined('BASE_PATH') ? (string) BASE_PATH : dirname(__DIR__, 2)), '/\\');
        $lockDir = self::lockDirectory($root);
        $logDir  = $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
        $backend = self::resolveBackend($backendOverride);

        if (!is_dir($lockDir)) {
            @mkdir($lockDir, 0770, true);
        }

        $dirWritable     = is_dir($lockDir) && is_writable($lockDir);
        $unwritableFiles = [];

        foreach ([$lockDir => 'storage/locks', $logDir => 'storage/logs'] as $dir => $relPrefix) {
            if (!is_dir($dir)) {
                continue;
            }
            $entries = @scandir($dir);
            if (!is_array($entries)) {
                continue;
            }
            foreach ($entries as $entry) {
                if (!str_ends_with($entry, '.lock')) {
                    continue;
                }
                $full = $dir . DIRECTORY_SEPARATOR . $entry;
                if (is_link($full) || is_dir($full)) {
                    $unwritableFiles[] = $relPrefix . '/' . $entry . ' (kein reguläres File)';
                    continue;
                }
                if (!is_writable($full)) {
                    $unwritableFiles[] = $relPrefix . '/' . $entry;
                }
            }
        }

        $pruned = $prune
            ? self::pruneStaleEphemeralLocks($root)
            : ['ephemeral_removed' => 0, 'legacy_removed' => 0, 'errors' => []];

        $orphaned = self::inspectOrRecoverOrphanedDemoMaintenanceFlag($root, $pdo, $backendOverride);

        $ok = $dirWritable
            && $unwritableFiles === []
            && $pruned['errors'] === []
            && !in_array($orphaned['action'], ['requires_reset', 'error'], true);

        return [
            'ok'                        => $ok,
            'backend'                   => $backend,
            'lock_dir'                  => $lockDir,
            'dir_writable'              => $dirWritable,
            'unwritable_files'          => $unwritableFiles,
            'orphaned_temp_maintenance' => $orphaned,
            'pruned'                    => $pruned,
        ];
    }

    // =========================================================================
    // Interne Backend-Implementierungen (OS-Kernel flock & Multi-DBMS Advisory)
    // =========================================================================

    private static function acquireFileLock(string $safeName, string $lockPath): ?self
    {
        $lockDir = dirname($lockPath);
        if (!is_dir($lockDir) && !@mkdir($lockDir, 0770, true) && !is_dir($lockDir)) {
            $osErr = self::lastPhpErrorMessage();
            throw new RuntimeException(
                "Lock-Verzeichnis '{$lockDir}' konnte nicht erstellt werden ({$osErr}). "
                . 'Bitte prüfe Eigentümer und Schreibrechte auf storage/locks/.'
            );
        }

        if (is_dir($lockPath) || is_link($lockPath)) {
            throw new RuntimeException(
                "Lock-Pfad '{$lockPath}' ist kein reguläres File (Verzeichnis oder Symlink)."
            );
        }

        $existedBefore = file_exists($lockPath);
        $handle = @fopen($lockPath, 'c+');
        if ($handle === false) {
            $osErr = self::lastPhpErrorMessage();
            throw new RuntimeException(
                "Lock-Datei '{$lockPath}' konnte nicht zum Schreiben geöffnet werden ({$osErr}). "
                . 'Ursache ist meist ein Eigentümer-/Rechtekonflikt zwischen Webserver-, CLI- oder Host-Benutzer.'
            );
        }

        if (!@flock($handle, LOCK_EX | LOCK_NB)) {
            @fclose($handle);
            return null;
        }

        // Gruppen-Schreibrecht (0660) best-effort setzen, damit geteilte Web-/CLI-Gruppen kompatibel bleiben
        if (!$existedBefore && PHP_OS_FAMILY !== 'Windows') {
            @chmod($lockPath, 0660);
        }

        // Metadaten unter aktivem LOCK_EX schreiben -> aktualisiert filemtime() bei jedem Lauf zuverlässig
        self::writeLockMetadataToHandle($handle, $safeName, self::BACKEND_FILE);

        return new self(
            name:         $safeName,
            backend:      self::BACKEND_FILE,
            lockFilePath: $lockPath,
            fileHandle:   $handle,
        );
    }

    /**
     * @param (callable(): PDO)|null $dbConnectionFactory
     */
    private static function acquireDbLock(string $safeName, string $lockPath, ?callable $dbConnectionFactory): ?self
    {
        $config = Database::getDefaultConfig();
        $driver = self::normalizeDriver((string) ($config['driver'] ?? 'mysql'));

        // SQLite ist stets lokal dateibasiert und besitzt keine serverseitigen Advisory-Locks -> flock nutzen
        if ($driver === 'sqlite' && $dbConnectionFactory === null) {
            return self::acquireFileLock($safeName, $lockPath);
        }

        $pdo = $dbConnectionFactory !== null
            ? $dbConnectionFactory()
            : Database::createConnection($config);

        $actualDriver = self::detectPdoDriver($pdo);
        if ($actualDriver === 'sqlite') {
            $pdo = null;
            return self::acquireFileLock($safeName, $lockPath);
        }

        $dbScope = (string) ($config['database'] ?? 'serviceanker');
        [$lockKey, $pgKey1, $pgKey2] = self::deriveDbLockIdentifiers($dbScope, $safeName);

        try {
            $acquired = self::tryAcquireDbAdvisoryLock($pdo, $actualDriver, $lockKey, $pgKey1, $pgKey2);
        } catch (Throwable $e) {
            $pdo = null;
            throw new RuntimeException(
                "Datenbank-Advisory-Lock für '{$safeName}' ({$actualDriver}) fehlgeschlagen: " . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }

        if (!$acquired) {
            $pdo = null;
            return null;
        }

        // Best-Effort-Heartbeat in storage/locks/ (ohne flock, damit NFSv3-NLM niemals blockiert)
        self::writeBestEffortHeartbeatFile($lockPath, $safeName, self::BACKEND_DB);

        return new self(
            name:         $safeName,
            backend:      self::BACKEND_DB,
            lockFilePath: $lockPath,
            fileHandle:   null,
            dbConnection: $pdo,
            dbDriver:     $actualDriver,
            dbLockKey:    $lockKey,
            pgKey1:       $pgKey1,
            pgKey2:       $pgKey2,
        );
    }

    private static function tryAcquireDbAdvisoryLock(
        PDO $pdo,
        string $driver,
        string $lockKey,
        int $pgKey1,
        int $pgKey2,
    ): bool {
        if ($driver === 'mysql') {
            $stmt = $pdo->prepare('SELECT GET_LOCK(:lock_key, 0) AS acquired');
            $stmt->execute([':lock_key' => $lockKey]);
            $val = $stmt->fetchColumn();
            if ($val === null || $val === false) {
                throw new RuntimeException('MySQL GET_LOCK() lieferte NULL/Fehler zurück.');
            }
            return (int) $val === 1;
        }

        if ($driver === 'pgsql') {
            $stmt = $pdo->prepare('SELECT pg_try_advisory_lock(:k1, :k2) AS acquired');
            $stmt->execute([':k1' => $pgKey1, ':k2' => $pgKey2]);
            $val = $stmt->fetchColumn();
            return $val === true || $val === 1 || $val === '1' || $val === 't';
        }

        if ($driver === 'sqlsrv') {
            $stmt = $pdo->prepare(
                "DECLARE @rc INT; "
                . "EXEC @rc = sp_getapplock @Resource = :lock_key, @LockMode = 'Exclusive', @LockOwner = 'Session', @LockTimeout = 0; "
                . "SELECT @rc AS acquired;"
            );
            $stmt->execute([':lock_key' => $lockKey]);
            $val = $stmt->fetchColumn();
            if ($val === false || $val === null) {
                throw new RuntimeException('SQL Server sp_getapplock lieferte keinen Rückgabecode.');
            }
            $rc = (int) $val;
            if ($rc < -1) {
                throw new RuntimeException("SQL Server sp_getapplock Fehlercode: {$rc}.");
            }
            return $rc >= 0;
        }

        throw new RuntimeException("Nicht unterstützter DB-Treiber für Advisory-Locks: '{$driver}'.");
    }

    private static function releaseDbAdvisoryLock(
        PDO $pdo,
        string $driver,
        ?string $lockKey,
        ?int $pgKey1,
        ?int $pgKey2,
    ): void {
        if ($driver === 'mysql' && $lockKey !== null) {
            $stmt = $pdo->prepare('SELECT RELEASE_LOCK(:lock_key)');
            $stmt->execute([':lock_key' => $lockKey]);
            return;
        }

        if ($driver === 'pgsql' && $pgKey1 !== null && $pgKey2 !== null) {
            $stmt = $pdo->prepare('SELECT pg_advisory_unlock(:k1, :k2)');
            $stmt->execute([':k1' => $pgKey1, ':k2' => $pgKey2]);
            return;
        }

        if ($driver === 'sqlsrv' && $lockKey !== null) {
            $stmt = $pdo->prepare(
                "EXEC sp_releaseapplock @Resource = :lock_key, @LockOwner = 'Session';"
            );
            $stmt->execute([':lock_key' => $lockKey]);
        }
    }

    /**
     * @return array{state: 'running'|'idle'|'error', is_running: bool, error: ?string}|null
     */
    private static function probeDbLock(string $safeName, ?PDO $pdo): ?array
    {
        $conn = $pdo;
        if ($conn === null) {
            try {
                $conn = Database::getConnection();
            } catch (Throwable $e) {
                return [
                    'state'      => 'error',
                    'is_running' => false,
                    'error'      => 'DB-Lock-Prüfung fehlgeschlagen: ' . $e->getMessage(),
                ];
            }
        }

        $driver = self::detectPdoDriver($conn);
        if ($driver === 'sqlite') {
            return null;
        }

        $dbScope = (string) (Database::getDefaultConfig()['database'] ?? 'serviceanker');
        [$lockKey, $pgKey1, $pgKey2] = self::deriveDbLockIdentifiers($dbScope, $safeName);

        try {
            if ($driver === 'mysql') {
                $stmt = $conn->prepare('SELECT IS_FREE_LOCK(:lock_key) AS is_free');
                $stmt->execute([':lock_key' => $lockKey]);
                $val = $stmt->fetchColumn();
                if ($val === null || $val === false) {
                    return ['state' => 'error', 'is_running' => false, 'error' => 'MySQL IS_FREE_LOCK() lieferte NULL.'];
                }
                $isRunning = (int) $val === 0;
                return ['state' => $isRunning ? 'running' : 'idle', 'is_running' => $isRunning, 'error' => null];
            }

            if ($driver === 'pgsql') {
                $stmt = $conn->prepare(
                    "SELECT COUNT(*) FROM pg_locks WHERE locktype = 'advisory' AND classid = :k1 AND objid = :k2 AND granted = true"
                );
                $stmt->execute([':k1' => $pgKey1, ':k2' => $pgKey2]);
                $isRunning = (int) $stmt->fetchColumn() > 0;
                return ['state' => $isRunning ? 'running' : 'idle', 'is_running' => $isRunning, 'error' => null];
            }

            if ($driver === 'sqlsrv') {
                $stmt = $conn->prepare(
                    "SELECT APPLOCK_TEST('public', :lock_key, 'Exclusive', 'Session') AS can_grant"
                );
                $stmt->execute([':lock_key' => $lockKey]);
                $val = $stmt->fetchColumn();
                $isRunning = (int) $val === 0;
                return ['state' => $isRunning ? 'running' : 'idle', 'is_running' => $isRunning, 'error' => null];
            }
        } catch (Throwable $e) {
            return [
                'state'      => 'error',
                'is_running' => false,
                'error'      => 'DB-Lock-Prüfung fehlgeschlagen: ' . $e->getMessage(),
            ];
        }

        return null;
    }

    /**
     * Erzeugt kollisionsfreie, dialektkonforme Lock-Identifikatoren (MySQL <= 64 Zeichen, Postgres 2x int32).
     *
     * @return array{0: string, 1: int, 2: int}
     */
    public static function deriveDbLockIdentifiers(string $dbScope, string $safeName): array
    {
        $hash    = hash('sha256', strtolower(trim($dbScope)) . '|' . $safeName);
        $lockKey = 'sa_lck_' . substr($hash, 0, 50); // 57 Zeichen (MySQL Limit: 64)

        // Zwei nicht-negative 31-Bit-Integer (0..2147483647): kompatibel mit PostgreSQL int4 UND pg_locks.oid (62 Bit Entropie)
        $k1 = (int) (hexdec(substr($hash, 0, 8)) & 0x7FFFFFFF);
        $k2 = (int) (hexdec(substr($hash, 8, 8)) & 0x7FFFFFFF);

        return [$lockKey, $k1, $k2];
    }

    /**
     * Entfernt eine Lock-Datei nur, wenn sie nicht gesperrt ist und während des Unlinks noch denselben Inode trägt.
     *
     * @param list<string> $errors
     */
    private static function unlinkIfUnlocked(string $fullPath, array &$errors): bool
    {
        $handle = @fopen($fullPath, 'r+');
        if ($handle === false) {
            $errors[] = "Konnte Lock-Datei zur Bereinigung nicht öffnen: {$fullPath}";
            return false;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $unlocked = false;
            try {
                if (@flock($handle, LOCK_EX | LOCK_NB)) {
                    $unlocked = true;
                    @flock($handle, LOCK_UN);
                }
            } finally {
                @fclose($handle);
            }
            if (!$unlocked) {
                return false;
            }
            $ok = @unlink($fullPath);
            if (!$ok && file_exists($fullPath)) {
                $errors[] = "Konnte ungesperrte Lock-Datei nicht entfernen: {$fullPath}";
            }
            return $ok;
        }

        try {
            if (!@flock($handle, LOCK_EX | LOCK_NB)) {
                return false;
            }

            $fdStat   = @fstat($handle);
            $pathStat = @lstat($fullPath);
            if (
                is_array($fdStat)
                && is_array($pathStat)
                && (int) ($fdStat['ino'] ?? -1) === (int) ($pathStat['ino'] ?? -2)
                && (int) ($fdStat['dev'] ?? -1) === (int) ($pathStat['dev'] ?? -2)
            ) {
                $ok = @unlink($fullPath);
                if (!$ok) {
                    $errors[] = "Konnte ungesperrte Lock-Datei nicht entfernen: {$fullPath}";
                }
                return $ok;
            }
            return false;
        } finally {
            @flock($handle, LOCK_UN);
            @fclose($handle);
        }
    }

    /**
     * @param resource $handle
     */
    private static function writeLockMetadataToHandle($handle, string $safeName, string $backend): void
    {
        $payload = json_encode([
            'lock'            => $safeName,
            'pid'             => getmypid() ?: 0,
            'host'            => (string) (gethostname() ?: 'unknown'),
            'backend'         => $backend,
            'acquired_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
        ], JSON_UNESCAPED_SLASHES);

        if (is_string($payload)) {
            @ftruncate($handle, 0);
            @rewind($handle);
            @fwrite($handle, $payload . PHP_EOL);
            @fflush($handle);
        }
    }

    private static function writeBestEffortHeartbeatFile(string $lockPath, string $safeName, string $backend): void
    {
        $dir = dirname($lockPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0770, true);
        }
        if (!is_dir($dir) || !is_writable($dir) || is_link($lockPath) || is_dir($lockPath)) {
            return;
        }

        $payload = json_encode([
            'lock'            => $safeName,
            'pid'             => getmypid() ?: 0,
            'host'            => (string) (gethostname() ?: 'unknown'),
            'backend'         => $backend,
            'acquired_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
        ], JSON_UNESCAPED_SLASHES);

        if (is_string($payload)) {
            $existed = file_exists($lockPath);
            @file_put_contents($lockPath, $payload . PHP_EOL);
            if (!$existed && PHP_OS_FAMILY !== 'Windows') {
                @chmod($lockPath, 0660);
            }
        }
    }

    private static function detectPdoDriver(PDO $pdo): string
    {
        if ($pdo instanceof DatabaseConnection) {
            return self::normalizeDriver($pdo->getDriverName());
        }
        return self::normalizeDriver((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    }

    private static function normalizeDriver(string $driver): string
    {
        $d = strtolower(trim($driver));
        return $d === 'mariadb' ? 'mysql' : $d;
    }

    private static function lastPhpErrorMessage(): string
    {
        $err = error_get_last();
        return is_array($err) && !empty($err['message'])
            ? (string) $err['message']
            : 'Unbekannter I/O- oder Berechtigungsfehler';
    }
}
