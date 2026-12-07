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
use PDOStatement;
use RuntimeException;
use Throwable;

/**
 * Geschäftslogik für den opt-in öffentlichen Demo-Modus (F-073).
 *
 * Verantwortlichkeiten & Sicherheits-Invarianten:
 * - 1-Klick-Demo-Anmeldung und direkter Rollenwechsel im Demo-Banner ausschließlich
 *   bei explizit gesetztem `APP_DEMO_MODE=true` (Fail-Closed).
 * - Revisionssichere Protokollierung jedes Demo-Logins und Rollenwechsels im Audit-Log.
 * - Vollständiger, portabler Demo-Reset (MySQL/MariaDB, PostgreSQL, MS SQL Server, SQLite)
 *   mit exklusivem Datei-Lock (`flock`), temporärem Wartungsschutz während des DDL-Fensters,
 *   Bereinigung von `storage/` inkl. `procurement_attachments/` und `custom-scheme.css`
 *   sowie Frische-Seeding mit ephemeren Zufallspasswörtern auf allen Demo-Konten.
 */
final class DemoModeService
{
    /** @var list<string> Unterverzeichnisse unter storage/, die beim Demo-Reset geleert werden */
    private const CLEANABLE_STORAGE_DIRS = [
        'attachments',
        'uploads',
        'imports',
        'exports',
        'procurement_attachments',
        'tmp',
    ];

    /** @var list<string> Einzeldateien unter storage/, die beim Demo-Reset entfernt werden */
    private const CLEANABLE_STORAGE_FILES = [
        'appearance.json',
    ];

    /**
     * Migrations-Stammdaten-Tabellen, die im SQLite-Modus (ohne SQLite-Migrationsdateien)
     * beim Daten-Truncate erhalten bleiben müssen.
     *
     * @var list<string>
     */
    private const SQLITE_PRESERVED_TABLES = [
        'schema_migrations',
        'ai_task_configurations',
        'change_deployment_types',
        'change_templates',
        'ci_policy_rules',
        'cmdb_type_templates',
        'llm_configurations',
        'system_settings',
        'ticket_categories',
        'category_service_centers',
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

        // Exklusiven Datei-Lock gegen parallele Demo-Reset-Ausführungen (Cron + manueller Trigger) erwerben
        $lockHandle = $this->acquireResetLock($baseDir);
        $dbModified = false;
        $succeeded = false;
        $preexistingMaintenanceFlags = $this->countExistingMaintenanceFlags($baseDir);

        try {
            // Temporäres Wartungs-Flag setzen, damit aktive Besucher während Drop/Migrate keinen 500-Fehler sehen
            $this->writeTemporaryMaintenanceFlag(
                $baseDir,
                $triggerSource,
                'Automatischer Demo-Reset läuft – die Demo ist in wenigen Sekunden wieder verfügbar.'
            );

            // 1. Temporäre Demo-Dateien unter storage/ sowie benutzerdefiniertes Farbschema zurücksetzen
            $storageFilesRemoved = $this->cleanupDemoStorage($baseDir) + $preexistingMaintenanceFlags;
            if ($this->resetCustomSchemeCss($baseDir)) {
                $storageFilesRemoved++;
                $log('[Demo-Reset] public/assets/css/custom-scheme.css auf Standard-Farbschema zurückgesetzt.');
            }
            $log("[Demo-Reset] {$storageFilesRemoved} temporäre Demo-Dateien/Artefakte bereinigt.");

            // 2. Datenbank komplett zurücksetzen (DDL-Drop + Migrationen bei MySQL/PgSQL/SQLSRV, Truncate bei SQLite)
            $tablesCleared = 0;
            $migrationsExecuted = 0;

            if ($driver === 'sqlite') {
                $dbModified = true;
                $tablesCleared = $this->truncateAllTablesSqlite();
            } else {
                if (!in_array($driver, ['mysql', 'pgsql', 'sqlsrv'], true)) {
                    throw new RuntimeException("Automatisierter Demo-Reset unterstützt den Treiber '{$driver}' nicht.");
                }
                $dbModified = true;
                $tablesCleared = $this->dropAllTablesAndMigrate($driver, $baseDir, $log, $migrationsExecuted);
            }

            // 3. Seed mit frischen Testdaten & zufälligen starken Einmalpasswörtern (für Admins & alle Testkonten)
            require_once $baseDir . '/database/seeds/DatabaseSeeder.php';
            $ephemeralAdminPassword = 'Demo!' . bin2hex(random_bytes(16));
            $ephemeralTestPassword  = 'Demo!' . bin2hex(random_bytes(16));
            $seedStats = DatabaseSeeder::run($this->pdo, true, $ephemeralAdminPassword, $log, $ephemeralTestPassword);

            // 4. Für alle Demo-Seed-Konten Kennwortwechsel-Zwang, Lockouts, MFA und Locale zurücksetzen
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

            $succeeded = true;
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
        } catch (Throwable $e) {
            if ($dbModified) {
                $this->writeTemporaryMaintenanceFlag(
                    $baseDir,
                    $triggerSource,
                    'Der Demo-Reset wurde unterbrochen. Ein erneuter Reset-Lauf stellt die Demo-Instanz automatisch wieder her.'
                );
            }
            throw $e;
        } finally {
            if ($succeeded || !$dbModified) {
                $this->removeMaintenanceFlags($baseDir);
            }
            $this->releaseResetLock($lockHandle);
        }
    }

    /**
     * Erwirbt einen exklusiven, nicht-blockierenden Datei-Lock gegen parallele Demo-Resets.
     *
     * @return resource|null
     */
    private function acquireResetLock(string $baseDir)
    {
        $lockDir = rtrim($baseDir, '/\\') . '/storage/locks';
        if (!is_dir($lockDir)) {
            @mkdir($lockDir, 0775, true);
        }

        $lockPath = is_dir($lockDir) && is_writable($lockDir)
            ? $lockDir . '/demo_reset.lock'
            : rtrim(sys_get_temp_dir(), '/\\') . '/serviceanker_demo_reset.lock';

        $handle = @fopen($lockPath, 'c+');
        if ($handle === false) {
            return null;
        }

        if (!@flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            throw new ValidationException('Ein Demo-Reset läuft bereits. Bitte kurz warten.');
        }

        @ftruncate($handle, 0);
        @rewind($handle);
        @fwrite($handle, (string) getmypid() . ' ' . $this->clock->now()->format('Y-m-d\TH:i:s\Z') . PHP_EOL);
        @fflush($handle);

        return $handle;
    }

    /**
     * @param resource|null $handle
     */
    private function releaseResetLock($handle): void
    {
        if (is_resource($handle)) {
            @flock($handle, LOCK_UN);
            @fclose($handle);
        }
    }

    private function countExistingMaintenanceFlags(string $baseDir): int
    {
        $root = rtrim($baseDir, '/\\');
        $count = 0;
        if (is_file($root . '/storage/maintenance.flag')) {
            $count++;
        }
        if (is_file($root . '/app/storage/maintenance.flag')) {
            $count++;
        }
        return $count;
    }

    private function writeTemporaryMaintenanceFlag(string $baseDir, string $triggerSource, string $reason): void
    {
        $storageRoot = rtrim($baseDir, '/\\') . '/storage';
        if (!is_dir($storageRoot)) {
            return;
        }

        $payload = json_encode([
            'activated_at'    => $this->clock->now()->format('Y-m-d\TH:i:s\Z'),
            'activated_by'    => 'demo_reset',
            'trigger_source'  => $triggerSource,
            'reason'          => $reason,
            'temporary_reset' => true,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        if (is_string($payload)) {
            @file_put_contents($storageRoot . '/maintenance.flag', $payload);
        }
    }

    private function removeMaintenanceFlags(string $baseDir): void
    {
        $root = rtrim($baseDir, '/\\');
        foreach ([$root . '/storage/maintenance.flag', $root . '/app/storage/maintenance.flag'] as $flagPath) {
            if (is_file($flagPath)) {
                @unlink($flagPath);
            }
        }
    }

    /**
     * Setzt ein durch Demo-Besucher angepasstes `public/assets/css/custom-scheme.css`
     * wieder auf die ServiceAnker-Standardfarbtokens zurück.
     */
    private function resetCustomSchemeCss(string $baseDir): bool
    {
        $cssPath = rtrim($baseDir, '/\\') . '/public/assets/css/custom-scheme.css';
        if (!is_file($cssPath)) {
            return false;
        }

        $defaultCss = ColorSchemeService::generateCustomSchemeCss(
            ColorSchemeService::DEFAULT_PRIMARY_COLOR,
            ColorSchemeService::DEFAULT_SIDEBAR_COLOR,
            ColorSchemeService::DEFAULT_TEXT_MAIN_COLOR,
            ColorSchemeService::DEFAULT_TEXT_SIDEBAR_COLOR,
            ColorSchemeService::DEFAULT_TEXT_ON_PRIMARY_COLOR,
        );

        $current = @file_get_contents($cssPath);
        if ($current === $defaultCss) {
            return false;
        }

        return @file_put_contents($cssPath, $defaultCss) !== false;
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
        try {
            $tables = $this->pdo->query(
                "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"
            )->fetchAll(PDO::FETCH_COLUMN);

            $cleared = 0;
            $clearedNames = [];
            foreach ($tables as $tableName) {
                $name = (string) $tableName;
                if ($name === 'system_settings') {
                    // Demo-Overrides (Farbschema, Instanz-Sprache) entfernen, Modul-Defaults aus Migrationen erhalten
                    $this->pdo->exec(
                        "DELETE FROM \"system_settings\" WHERE \"setting_key\" LIKE 'appearance.%' OR \"setting_key\" LIKE 'app.%'"
                    );
                    continue;
                }
                if (in_array($name, self::SQLITE_PRESERVED_TABLES, true)) {
                    continue;
                }
                $quoted = '"' . str_replace('"', '""', $name) . '"';
                $this->pdo->exec("DELETE FROM {$quoted}");
                $cleared++;
                $clearedNames[] = $name;
            }

            $hasSeq = (int) $this->pdo->query(
                "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'sqlite_sequence'"
            )->fetchColumn();
            if ($hasSeq > 0 && $clearedNames !== []) {
                $stmtResetSeq = $this->pdo->prepare('DELETE FROM sqlite_sequence WHERE name = :name');
                foreach ($clearedNames as $clearedName) {
                    $stmtResetSeq->execute([':name' => $clearedName]);
                }
            }

            return $cleared;
        } finally {
            $this->pdo->exec('PRAGMA foreign_keys = ON');
        }
    }

    /**
     * @param callable(string): void $log
     */
    private function dropAllTablesAndMigrate(string $driver, string $baseDir, callable $log, int &$migrationsExecuted): int
    {
        $cleared = 0;

        if ($driver === 'mysql') {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            try {
                $entries = $this->pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
                $views = [];
                $baseTables = [];
                foreach ($entries as $entry) {
                    $name = (string) ($entry[0] ?? '');
                    $type = strtoupper((string) ($entry[1] ?? 'BASE TABLE'));
                    if ($name === '') {
                        continue;
                    }
                    if ($type === 'VIEW') {
                        $views[] = $name;
                    } else {
                        $baseTables[] = $name;
                    }
                }
                foreach ($views as $viewName) {
                    $quoted = '`' . str_replace('`', '``', $viewName) . '`';
                    $this->pdo->exec("DROP VIEW IF EXISTS {$quoted}");
                }
                foreach ($baseTables as $tableName) {
                    $quoted = '`' . str_replace('`', '``', $tableName) . '`';
                    $this->pdo->exec("DROP TABLE IF EXISTS {$quoted}");
                    $cleared++;
                }
            } finally {
                $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            }

            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS `schema_migrations` (
                    `version` VARCHAR(191) PRIMARY KEY,
                    `executed_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            $mysqlDir = $baseDir . '/database/migrations/mysql';
            $migrationDir = is_dir($mysqlDir) ? $mysqlDir : ($baseDir . '/database/migrations');
        } elseif ($driver === 'pgsql') {
            $views = $this->pdo->query(
                "SELECT viewname FROM pg_views WHERE schemaname = 'public'"
            )->fetchAll(PDO::FETCH_COLUMN);
            foreach ($views as $viewName) {
                $quoted = '"' . str_replace('"', '""', (string) $viewName) . '"';
                $this->pdo->exec("DROP VIEW IF EXISTS {$quoted} CASCADE");
            }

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
        } elseif ($driver === 'sqlsrv') {
            // Fremdschlüssel vor dem Tabellen-Drop entfernen (T-SQL erlaubt kein DROP TABLE CASCADE)
            $this->pdo->exec("
                DECLARE @fkSql NVARCHAR(MAX) = N'';
                SELECT @fkSql += N'ALTER TABLE ' + QUOTENAME(OBJECT_SCHEMA_NAME(parent_object_id)) + N'.' + QUOTENAME(OBJECT_NAME(parent_object_id))
                    + N' DROP CONSTRAINT ' + QUOTENAME(name) + N';'
                FROM sys.foreign_keys;
                IF @fkSql <> N'' EXEC sp_executesql @fkSql;
            ");

            $views = $this->pdo->query(
                "SELECT name FROM sys.views WHERE schema_id = SCHEMA_ID('dbo')"
            )->fetchAll(PDO::FETCH_COLUMN);
            foreach ($views as $viewName) {
                $quoted = '[' . str_replace(']', ']]', (string) $viewName) . ']';
                $this->pdo->exec("DROP VIEW {$quoted}");
            }

            $tables = $this->pdo->query(
                "SELECT name FROM sys.tables WHERE schema_id = SCHEMA_ID('dbo')"
            )->fetchAll(PDO::FETCH_COLUMN);
            foreach ($tables as $tableName) {
                $quoted = '[' . str_replace(']', ']]', (string) $tableName) . ']';
                $this->pdo->exec("DROP TABLE {$quoted}");
                $cleared++;
            }

            $this->pdo->exec("
                IF OBJECT_ID(N'schema_migrations', N'U') IS NULL
                BEGIN
                    CREATE TABLE schema_migrations (
                        version NVARCHAR(191) PRIMARY KEY,
                        executed_at DATETIME2 DEFAULT CURRENT_TIMESTAMP
                    );
                END
            ");
            $migrationDir = $baseDir . '/database/migrations/sqlsrv';
        } else {
            throw new RuntimeException("Automatisierter Demo-Reset unterstützt den Treiber '{$driver}' nicht.");
        }

        $files = glob($migrationDir . '/*.sql') ?: [];
        sort($files);

        foreach ($files as $file) {
            $version = basename($file);
            $rawSql = (string) file_get_contents($file);
            $cleanSql = trim((string) preg_replace('/--.*$/m', '', $rawSql));
            if ($cleanSql !== '') {
                $this->executeMigrationSql($driver, $rawSql);
            }
            $insertMig = $this->pdo->prepare('INSERT INTO schema_migrations (version) VALUES (:version)');
            $insertMig->execute([':version' => $version]);
            $migrationsExecuted++;
        }

        $log("[Demo-Reset] {$cleared} Tabellen zurückgesetzt und {$migrationsExecuted} Migrationen eingespielt.");
        return $cleared;
    }

    /**
     * Führt eine Multi-Statement-Migrationsdatei aus und leert unter MySQL sämtliche
     * Resultsets (z. B. `SELECT 1` aus dynamischem `PREPARE/EXECUTE`), um PDO Error 2014 zu vermeiden.
     */
    private function executeMigrationSql(string $driver, string $rawSql): void
    {
        if ($driver === 'mysql') {
            $stmt = $this->pdo->query($rawSql);
            if ($stmt instanceof PDOStatement) {
                try {
                    do {
                        if ($stmt->columnCount() > 0) {
                            $stmt->fetchAll(PDO::FETCH_NUM);
                        }
                    } while ($stmt->nextRowset());
                } finally {
                    $stmt->closeCursor();
                }
            }
            return;
        }

        $this->pdo->exec($rawSql);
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

        try {
            $stmtLocale = $this->pdo->prepare('UPDATE users SET locale = NULL WHERE username = :username');
            foreach ($usernames as $username) {
                $stmtLocale->execute([':username' => $username]);
            }
        } catch (Throwable) {
            // Tolerieren falls Minimal-/Mock-Schema users.locale nicht abbildet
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
