<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\DemoMode;
use App\Core\Env;
use App\DTOs\DemoLoginRequestDto;
use App\DTOs\DemoResetResultDto;
use App\DTOs\RecordAuditLogDto;
use App\Exceptions\ValidationException;
use App\Models\User;
use App\Repositories\AuditLogRepository;
use App\Repositories\UserRepository;
use Database\Seeds\DatabaseSeeder;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Geschäftslogik für den opt-in öffentlichen Demo-Modus (F-073).
 *
 * Verantwortlichkeiten & Sicherheits-Invarianten:
 * - 1-Klick-Demo-Anmeldung und direkter Rollenwechsel im Demo-Banner ausschließlich
 *   bei explizit gesetztem `APP_DEMO_MODE=true` (Fail-Closed).
 * - Revisionssichere Protokollierung jedes Demo-Logins und Rollenwechsels im Audit-Log.
 * - Vollständiger, portabler Demo-Reset (MySQL, PostgreSQL, SQLite) inkl. Bereinigung
 *   temporärer Upload-/Cache-Artefakte unter `storage/` und anschließendem Frische-Seeding
 *   ohne schwache Standardpasswörter und ohne Kennwortwechsel-Zwang auf Seed-Konten.
 */
final class DemoModeService
{
    /** @var list<string> Unterverzeichnisse unter storage/, die beim Demo-Reset geleert werden */
    private const CLEANABLE_STORAGE_DIRS = [
        'attachments',
        'uploads',
        'imports',
        'exports',
        'procurement',
        'tmp',
    ];

    /** @var list<string> Einzeldateien unter storage/, die beim Demo-Reset entfernt werden */
    private const CLEANABLE_STORAGE_FILES = [
        'appearance.json',
        'maintenance.flag',
    ];

    public function __construct(
        private readonly PDO $pdo,
        private readonly UserRepository $userRepository,
        private readonly AuditLogRepository $auditLogRepository,
        private readonly ClockInterface $clock,
        private readonly ?string $baseDir = null,
    ) {}

    /**
     * Authentifiziert eine der 6 vordefinierten Demo-Rollen ohne Klartext-Passwort.
     *
     * @return array{user: User, permissions: list<string>}
     */
    public function authenticateDemoRole(DemoLoginRequestDto $dto): array
    {
        if (!DemoMode::isEnabled()) {
            throw new ValidationException('Der Demo-Modus ist für diese Instanz deaktiviert.');
        }

        $roleKey = strtolower(trim($dto->roleUsername));
        $allowedRoles = DemoMode::demoRoleAccounts();
        if (!isset($allowedRoles[$roleKey])) {
            throw new ValidationException('Ungültige Demo-Rolle ausgewählt.');
        }

        $targetUsername = $allowedRoles[$roleKey]['username'];
        $user = $this->userRepository->findByUsername($targetUsername);
        if ($user === null || !$user->isActive || $user->isAnonymized) {
            throw new ValidationException(
                "Das Demo-Konto '{$targetUsername}' ist nicht verfügbar. Bitte die Demo-Datenbank neu initialisieren."
            );
        }

        $nowUtc = $this->clock->now();
        $action = $dto->isRoleSwitch ? 'demo.role_switch' : 'demo.login';

        $inExternalTx = $this->pdo->inTransaction();
        if (!$inExternalTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $this->userRepository->recordSuccessfulLogin($user->id, $nowUtc);
            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    actorUserId: $dto->actorUserId ?? $user->id,
                    entityType:  'user',
                    entityId:    $user->id,
                    action:      $action,
                    oldValues:   $dto->isRoleSwitch ? ['from_user_id' => $dto->actorUserId] : null,
                    newValues:   [
                        'username'  => $user->username,
                        'role_slug' => $user->role->value,
                        'demo_mode' => true,
                    ],
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ),
                $nowUtc
            );

            if (!$inExternalTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if (!$inExternalTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $permissions = DemoMode::filterRuntimePermissions(
            $this->userRepository->findPermissionSlugsByRoleId($user->roleId)
        );

        return [
            'user'        => $user,
            'permissions' => $permissions,
        ];
    }

    /**
     * Setzt die gesamte Demo-Instanz auf einen definierten Ausgangszustand zurück.
     *
     * Sicherheitsinvariante: Bricht strikt fail-closed ab, falls `APP_DEMO_MODE` nicht `true` ist.
     *
     * @param (callable(string): void)|null $logger
     */
    public function resetDemoInstance(
        string $triggerSource,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'cli/reset_demo',
        ?callable $logger = null
    ): DemoResetResultDto {
        if (!DemoMode::isEnabled()) {
            throw new ValidationException(
                'Demo-Reset abgebrochen: APP_DEMO_MODE ist nicht aktiviert (Fail-Closed-Schutz).'
            );
        }

        $log = $logger ?? static function (string $msg): void {};
        $startedAt = microtime(true);
        $baseDir = $this->baseDir ?? dirname(__DIR__, 2);
        $driver = strtolower((string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'mariadb') {
            $driver = 'mysql';
        }

        $log("[Demo-Reset] Starte Reset (Treiber: {$driver}, Auslöser: {$triggerSource})...");

        // 1. Temporäre Demo-Dateien unter storage/ entfernen
        $storageFilesRemoved = $this->cleanupDemoStorage($baseDir);
        $log("[Demo-Reset] {$storageFilesRemoved} temporäre Demo-Dateien unter storage/ bereinigt.");

        // 2. Datenbank komplett zurücksetzen (DDL-Drop + Migrationen bei MySQL/PgSQL, Tabellen-Truncate bei SQLite)
        $tablesCleared = 0;
        $migrationsExecuted = 0;

        if ($driver === 'sqlite') {
            $tablesCleared = $this->truncateAllTablesSqlite();
        } else {
            $tablesCleared = $this->dropAllTablesAndMigrate($driver, $baseDir, $log, $migrationsExecuted);
        }

        // 3. Seed mit frischen Testdaten & zufälligem starkem Admin-Passwort ausführen
        require_once $baseDir . '/database/seeds/DatabaseSeeder.php';
        $ephemeralAdminPassword = 'Demo!' . bin2hex(random_bytes(16));
        $seedStats = DatabaseSeeder::run($this->pdo, true, $ephemeralAdminPassword, $log);

        // 4. Für alle Demo-Seed-Konten Kennwortwechsel-Zwang und etwaige Lockouts zurücksetzen
        $this->normalizeDemoSeedAccounts();

        // 4b. Datenschutz im öffentlichen Demo-Modus: Verbotene Rechte (z. B. audit.view_ip) aus allen Rollen entfernen
        $this->revokeForbiddenDemoPermissions();

        // 5. Reset revisionssicher im frischen Audit-Log festhalten
        $nowUtc = $this->clock->now();
        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
        $this->auditLogRepository->insert(
            new RecordAuditLogDto(
                actorUserId: null,
                entityType:  'system',
                entityId:    0,
                action:      'demo.reset',
                oldValues:   null,
                newValues:   [
                    'trigger_source'        => $triggerSource,
                    'driver'                => $driver,
                    'tables_cleared'        => $tablesCleared,
                    'migrations_executed'   => $migrationsExecuted,
                    'storage_files_removed' => $storageFilesRemoved,
                    'duration_ms'           => $durationMs,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ),
            $nowUtc
        );

        $log("[Demo-Reset] Erfolgreich abgeschlossen in {$durationMs} ms.");

        return new DemoResetResultDto(
            driver: $driver,
            tablesCleared: $tablesCleared,
            migrationsExecuted: $migrationsExecuted,
            storageFilesRemoved: $storageFilesRemoved,
            usersSeeded: (int) ($seedStats['users_created'] ?? 0),
            durationMs: $durationMs,
            completedAtUtc: $nowUtc->format('Y-m-d\TH:i:s\Z'),
        );
    }

    private function cleanupDemoStorage(string $baseDir): int
    {
        $removed = 0;
        $storageRoot = rtrim($baseDir, '/\\') . '/storage';
        if (!is_dir($storageRoot)) {
            return 0;
        }

        foreach (self::CLEANABLE_STORAGE_FILES as $relFile) {
            $path = $storageRoot . '/' . $relFile;
            if (is_file($path) && @unlink($path)) {
                $removed++;
            }
        }

        foreach (self::CLEANABLE_STORAGE_DIRS as $subDir) {
            $dirPath = $storageRoot . '/' . $subDir;
            if (!is_dir($dirPath)) {
                continue;
            }
            $removed += $this->clearDirectoryContents($dirPath);
        }

        return $removed;
    }

    private function clearDirectoryContents(string $dirPath): int
    {
        $removed = 0;
        $entries = @scandir($dirPath);
        if (!is_array($entries)) {
            return 0;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === '.gitkeep' || $entry === '.htaccess') {
                continue;
            }
            $fullPath = $dirPath . '/' . $entry;
            if (is_dir($fullPath) && !is_link($fullPath)) {
                $removed += $this->clearDirectoryContents($fullPath);
                @rmdir($fullPath);
            } elseif (is_file($fullPath) || is_link($fullPath)) {
                if (@unlink($fullPath)) {
                    $removed++;
                }
            }
        }

        return $removed;
    }

    private function truncateAllTablesSqlite(): int
    {
        $this->pdo->exec('PRAGMA foreign_keys = OFF');
        $tables = $this->pdo->query(
            "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"
        )->fetchAll(PDO::FETCH_COLUMN);

        $cleared = 0;
        foreach ($tables as $tableName) {
            $name = (string) $tableName;
            if ($name === 'schema_migrations') {
                continue;
            }
            $quoted = '"' . str_replace('"', '""', $name) . '"';
            $this->pdo->exec("DELETE FROM {$quoted}");
            $cleared++;
        }

        $hasSeq = (int) $this->pdo->query(
            "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'sqlite_sequence'"
        )->fetchColumn();
        if ($hasSeq > 0) {
            $this->pdo->exec('DELETE FROM sqlite_sequence');
        }

        $this->pdo->exec('PRAGMA foreign_keys = ON');
        return $cleared;
    }

    /**
     * @param callable(string): void $log
     */
    private function dropAllTablesAndMigrate(string $driver, string $baseDir, callable $log, int &$migrationsExecuted): int
    {
        $cleared = 0;

        if ($driver === 'mysql') {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            $tables = $this->pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
            foreach ($tables as $tableName) {
                $quoted = '`' . str_replace('`', '``', (string) $tableName) . '`';
                $this->pdo->exec("DROP TABLE IF EXISTS {$quoted}");
                $cleared++;
            }
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS `schema_migrations` (
                    `version` VARCHAR(191) PRIMARY KEY,
                    `executed_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            $migrationDir = $baseDir . '/database/migrations';
        } elseif ($driver === 'pgsql') {
            $tables = $this->pdo->query(
                "SELECT tablename FROM pg_tables WHERE schemaname = 'public'"
            )->fetchAll(PDO::FETCH_COLUMN);
            foreach ($tables as $tableName) {
                $quoted = '"' . str_replace('"', '""', (string) $tableName) . '"';
                $this->pdo->exec("DROP TABLE IF EXISTS {$quoted} CASCADE");
                $cleared++;
            }

            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS schema_migrations (
                    version VARCHAR(191) PRIMARY KEY,
                    executed_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
                )
            ");
            $migrationDir = $baseDir . '/database/migrations/pgsql';
        } else {
            throw new RuntimeException("Automatisierter Demo-Reset unterstützt den Treiber '{$driver}' nicht.");
        }

        $files = glob($migrationDir . '/*.sql') ?: [];
        sort($files);

        $insertMig = $this->pdo->prepare('INSERT INTO schema_migrations (version) VALUES (:version)');
        foreach ($files as $file) {
            $version = basename($file);
            $rawSql = (string) file_get_contents($file);
            $cleanSql = trim((string) preg_replace('/--.*$/m', '', $rawSql));
            if ($cleanSql !== '') {
                $this->pdo->exec($rawSql);
            }
            $insertMig->execute([':version' => $version]);
            $migrationsExecuted++;
        }

        $log("[Demo-Reset] {$cleared} Tabellen zurückgesetzt und {$migrationsExecuted} Migrationen eingespielt.");
        return $cleared;
    }

    private function normalizeDemoSeedAccounts(): void
    {
        $usernames = DemoMode::protectedUsernames();
        $stmt = $this->pdo->prepare(
            "UPDATE users
             SET must_change_password = 0,
                 failed_login_attempts = 0,
                 locked_until = NULL,
                 totp_enabled = 0,
                 totp_secret_encrypted = NULL,
                 totp_recovery_codes_hash = NULL,
                 is_active = 1
             WHERE username = :username"
        );

        foreach ($usernames as $username) {
            $stmt->execute([':username' => $username]);
        }
    }

    /**
     * Entfernt im Demo-Modus strikt verbotene Berechtigungen (z. B. `audit.view_ip`)
     * aus allen Rollenzuordnungen und etwaigen Freigabeanträgen.
     */
    private function revokeForbiddenDemoPermissions(): void
    {
        $forbiddenSlugs = DemoMode::forbiddenPermissions();
        if ($forbiddenSlugs === []) {
            return;
        }

        $stmtFindPerm = $this->pdo->prepare('SELECT id FROM permissions WHERE slug = :slug');
        $stmtDeleteRp = $this->pdo->prepare('DELETE FROM role_permissions WHERE permission_id = :permission_id');
        $stmtDeleteGrant = $this->pdo->prepare('DELETE FROM permission_grant_requests WHERE permission_slug = :slug');

        foreach ($forbiddenSlugs as $slug) {
            $stmtFindPerm->execute([':slug' => $slug]);
            $permId = $stmtFindPerm->fetchColumn();
            if ($permId !== false && (int) $permId > 0) {
                $stmtDeleteRp->execute([':permission_id' => (int) $permId]);
            }
            try {
                $stmtDeleteGrant->execute([':slug' => $slug]);
            } catch (Throwable) {
                // Tabelle ggf. in älterem/minimalem Test-Schema nicht vorhanden
            }
        }
    }
}
