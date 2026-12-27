<?php
declare(strict_types=1);

/**
 * ServiceAnker CLI Migration Runner
 * Unterstützt MySQL, Microsoft SQL Server (sqlsrv) und PostgreSQL (pgsql).
 *
 * Aufruf im Container: docker compose exec app php cli/migrate.php
 * Aufruf lokal/extern: php cli/migrate.php [--status] [--driver=mysql|sqlsrv|pgsql]
 */

require_once dirname(__DIR__) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register(dirname(__DIR__));

if (!defined('STDERR')) {
    call_user_func('define', 'STDERR', fopen('php://stderr', 'w') ?: fopen('php://output', 'w'));
}
if (!defined('STDOUT')) {
    call_user_func('define', 'STDOUT', fopen('php://stdout', 'w') ?: fopen('php://output', 'w'));
}
if (!defined('STDIN')) {
    call_user_func('define', 'STDIN', fopen('php://stdin', 'r'));
}

require_once dirname(__DIR__) . '/app/Core/CliGuard.php';
\App\Core\CliGuard::assertCli();

// 1. .env laden
$baseDir = dirname(__DIR__);
$envFile = $baseDir . '/.env';
$envFound = false;
if (!file_exists($envFile) && file_exists($baseDir . '/.env.serviceanker')) {
    $envFile = $baseDir . '/.env.serviceanker';
}
if (file_exists($envFile)) {
    $envFound = true;
    \App\Core\Env::load($envFile);
}

// CLI Argumente parsen
$options = getopt('', ['status', 'driver:', 'sync-grants', 'help']);
if (isset($options['help'])) {
    echo "Verwendung: php cli/migrate.php [Optionen]\n";
    echo "Optionen:\n";
    echo "  --status          Zeigt den aktuellen Migrationsstatus an\n";
    echo "  --driver=<name>   Treiber übersteuern (mysql, sqlsrv, pgsql)\n";
    echo "  --sync-grants     Aktualisiert MySQL UPDATE/DELETE-Rechte für den Runtime-User (außer audit_logs)\n";
    echo "  --help            Zeigt diese Hilfe an\n";
    exit(0);
}

$isStatusOnly = isset($options['status']);
$forceSyncGrants = isset($options['sync-grants']);
$driverOverride = $options['driver'] ?? null;

$migrationLock = null;
if (!$isStatusOnly) {
    $migrationLock = \App\Core\ProcessLock::acquire('cli_migrate', $baseDir);
    if ($migrationLock === null) {
        echo "[SKIP] cli_migrate: Eine andere Migrations-Instanz läuft bereits (Überlappungsschutz aktiv)." . PHP_EOL;
        exit(0);
    }
    register_shutdown_function(static function () use (&$migrationLock): void {
        $migrationLock?->release();
        $migrationLock = null;
    });
}

$driver = strtolower((string) ($driverOverride ?: \App\Core\Env::get('DB_DRIVER', 'mysql')));
if ($driver === 'mariadb') {
    $driver = 'mysql';
}

$dbConfig = \App\Core\Database::getMigrationConfig($driver);
$host     = (string) ($dbConfig['host'] ?? '127.0.0.1');
$port     = $dbConfig['port'] ?? null;
$db       = (string) ($dbConfig['database'] ?? 'serviceanker');
$user     = (string) ($dbConfig['username'] ?? 'serviceanker_user');
$isMigrationUser = !empty(\App\Core\Env::get('DB_MIGRATION_USERNAME'));

try {
    $pdo = \App\Core\Database::getMigrationConnection($dbConfig);
} catch (Throwable $e) {
    fwrite(STDERR, "❌ Datenbankverbindung fehlgeschlagen ({$driver}): " . $e->getMessage() . PHP_EOL);
    $hasRuntimeEnv = $envFound || getenv('DB_HOST') !== false || getenv('DB_USERNAME') !== false || file_exists('/.dockerenv');
    if (!$hasRuntimeEnv) {
        fwrite(STDERR, PHP_EOL . "⚠️  Hinweis: Die Konfigurationsdatei '.env' wurde nicht gefunden ({$envFile})." . PHP_EOL);
    } else {
        fwrite(STDERR, PHP_EOL . "ℹ️  Verwendete Verbindungsdaten:" . PHP_EOL);
        fwrite(STDERR, "   DB_DRIVER:   {$driver}" . PHP_EOL);
        fwrite(STDERR, "   DB_HOST:     {$host}" . PHP_EOL);
        fwrite(STDERR, "   DB_PORT:     " . ($port !== null ? $port : '(Standard)') . PHP_EOL);
        fwrite(STDERR, "   DB_DATABASE: {$db}" . PHP_EOL);
        fwrite(STDERR, "   DB_USERNAME: {$user}" . ($isMigrationUser ? ' (Migrations-User / DDL)' : ' (Standard-User)') . PHP_EOL);
    }
    exit(1);
}

// 2. Dialektspezifische Migrations-Tracking-Tabelle erstellen
switch ($driver) {
    case 'sqlsrv':
        $pdo->exec("
            IF OBJECT_ID(N'schema_migrations', N'U') IS NULL
            BEGIN
                CREATE TABLE schema_migrations (
                    version NVARCHAR(191) PRIMARY KEY,
                    executed_at DATETIME2 DEFAULT CURRENT_TIMESTAMP
                );
            END
        ");
        break;

    case 'pgsql':
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS schema_migrations (
                version VARCHAR(191) PRIMARY KEY,
                executed_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
            );
        ");
        break;

    case 'mysql':
    default:
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS schema_migrations (
                version VARCHAR(191) PRIMARY KEY,
                executed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        break;
}

// 3. Bereits ausgeführte Migrationen abrufen
$stmt = $pdo->query("SELECT version FROM schema_migrations");
$executed = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

// 4. Dialektspezifisches Verzeichnis wählen
$migrationDir = $baseDir . '/database/migrations/' . $driver;
if (!is_dir($migrationDir)) {
    $migrationDir = $baseDir . '/database/migrations';
}

$files = glob($migrationDir . '/*.sql') ?: [];
sort($files);

if ($isStatusOnly) {
    echo "📊 Migrations-Status ({$driver}):\n";
    echo str_repeat('-', 60) . "\n";
    foreach ($files as $file) {
        $fn = basename($file);
        $isDone = in_array($fn, $executed, true);
        echo ($isDone ? "  ✅ [ANGEWANDT] " : "  ⏳ [AUSSTEHEND] ") . $fn . "\n";
    }
    echo str_repeat('-', 60) . "\n";
    echo "Gesamt: " . count($files) . " | Angewandt: " . count($executed) . " | Ausstehend: " . max(0, count($files) - count($executed)) . "\n";
    exit(0);
}

$count = 0;
foreach ($files as $file) {
    $filename = basename($file);

    if (in_array($filename, $executed, true)) {
        continue;
    }

    echo "⏳ Führe Migration aus [{$driver}]: {$filename} ... ";
    $rawSql = (string) file_get_contents($file);

    try {
        \App\Core\Database::executeMigrationSql($pdo, $driver, $rawSql);
        $insertStmt = $pdo->prepare("INSERT INTO schema_migrations (version) VALUES (:version)");
        $insertStmt->execute(['version' => $filename]);
        echo "✅ OK" . PHP_EOL;
        $count++;
    } catch (Throwable $e) {
        echo "❌ FEHLER!" . PHP_EOL;
        fwrite(STDERR, $e->getMessage() . PHP_EOL);
        exit(1);
    }
}

if ($count === 0) {
    echo "✨ Datenbank ({$driver}) ist bereits auf dem neuesten Stand." . PHP_EOL;
} else {
    echo "🚀 {$count} Migration(en) erfolgreich für Treiber '{$driver}' ausgeführt." . PHP_EOL;
}

// 5. MySQL Least-Privilege Grant-Nachführung für neu angelegte Tabellen (außer audit_logs)
if ($driver === 'mysql' && ($count > 0 || $forceSyncGrants)) {
    $runtimeUser = trim((string) \App\Core\Env::get('DB_USERNAME', ''));
    if ($runtimeUser !== '' && ($runtimeUser !== $user || $forceSyncGrants)) {
        echo "🔐 Prüfe MySQL UPDATE/DELETE-Rechte für Runtime-User '{$runtimeUser}' (audit_logs bleibt Append-Only) ... ";
        try {
            $hosts = [];
            try {
                $hostStmt = $pdo->prepare("SELECT `Host` FROM `mysql`.`user` WHERE `User` = :u");
                $hostStmt->execute([':u' => $runtimeUser]);
                $hosts = array_values(array_filter(array_map('strval', $hostStmt->fetchAll(PDO::FETCH_COLUMN) ?: [])));
            } catch (Throwable) {
                // Kein Lesezugriff auf mysql.user -> Fallback auf '%' bzw. DB_GRANT_HOST
            }
            if ($hosts === []) {
                $fallbackHost = trim((string) \App\Core\Env::get('DB_GRANT_HOST', '%'));
                $hosts = [$fallbackHost !== '' ? $fallbackHost : '%'];
            }

            $tblStmt = $pdo->prepare("
                SELECT `table_name`
                FROM `information_schema`.`tables`
                WHERE `table_schema` = :db
                  AND `table_type` = 'BASE TABLE'
                  AND `table_name` <> 'audit_logs'
                ORDER BY `table_name` ASC
            ");
            $tblStmt->execute([':db' => $db]);
            $tables = $tblStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

            $escapedDb = str_replace('`', '``', $db);
            $granted = 0;
            foreach ($hosts as $grantHost) {
                $quotedUser = $pdo->quote($runtimeUser);
                $quotedHost = $pdo->quote($grantHost);
                foreach ($tables as $tbl) {
                    $tblName = (string) $tbl;
                    if ($tblName === '' || $tblName === 'audit_logs') {
                        continue;
                    }
                    $escapedTbl = str_replace('`', '``', $tblName);
                    $pdo->exec("GRANT UPDATE, DELETE ON `{$escapedDb}`.`{$escapedTbl}` TO {$quotedUser}@{$quotedHost}");
                    $granted++;
                }
            }
            $auditUser = trim((string) \App\Core\Env::get('DB_AUDIT_READONLY_USERNAME', ''));
            $auditGranted = 0;
            if ($auditUser !== '' && $auditUser !== $user && $auditUser !== $runtimeUser) {
                try {
                    $auditTblStmt = $pdo->prepare("
                        SELECT COUNT(*)
                        FROM `information_schema`.`tables`
                        WHERE `table_schema` = :db
                          AND `table_name` = 'audit_logs'
                    ");
                    $auditTblStmt->execute([':db' => $db]);
                    if ((int) $auditTblStmt->fetchColumn() > 0) {
                        $auditHosts = [];
                        try {
                            $auditHostStmt = $pdo->prepare("SELECT `Host` FROM `mysql`.`user` WHERE `User` = :u");
                            $auditHostStmt->execute([':u' => $auditUser]);
                            $auditHosts = array_values(array_filter(array_map('strval', $auditHostStmt->fetchAll(PDO::FETCH_COLUMN) ?: [])));
                        } catch (Throwable) {
                            // Kein Lesezugriff auf mysql.user -> Fallback auf '%' bzw. DB_GRANT_HOST
                        }
                        if ($auditHosts === []) {
                            $fallbackHost = trim((string) \App\Core\Env::get('DB_GRANT_HOST', '%'));
                            $auditHosts = [$fallbackHost !== '' ? $fallbackHost : '%'];
                        }
                        $quotedAuditUser = $pdo->quote($auditUser);
                        foreach ($auditHosts as $auditHost) {
                            $quotedAuditHost = $pdo->quote($auditHost);
                            $pdo->exec("GRANT SELECT ON `{$escapedDb}`.`audit_logs` TO {$quotedAuditUser}@{$quotedAuditHost}");
                            $auditGranted++;
                        }
                    }
                } catch (Throwable) {
                    // Best-Effort: Revisor-User existiert ggf. noch nicht oder hat abweichenden Host
                }
            }

            if ($granted > 0 || $auditGranted > 0) {
                // GRANT wirkt in MySQL sofort; FLUSH PRIVILEGES erfordert globales RELOAD-Recht und bleibt daher Best-Effort.
                try {
                    $pdo->exec("FLUSH PRIVILEGES");
                } catch (Throwable) {
                    // Erwartet bei Least-Privilege-Migrations-Usern ohne globale RELOAD-Berechtigung
                }
            }
            $auditSuffix = $auditGranted > 0 ? ", Revisor-SELECT auf audit_logs bestätigt" : "";
            echo "✅ OK ({$granted} Tabellen-Grants aktualisiert{$auditSuffix})." . PHP_EOL;
        } catch (Throwable $grantErr) {
            echo "⚠️  Übersprungen (Migrations-User besitzt keine GRANT-Berechtigung)." . PHP_EOL;
            echo "   Hinweis: Falls neue Tabellen erstellt wurden, aktualisiere die Rechte einmalig als root via 'php cli/generate_db_grants.php'." . PHP_EOL;
        }
    }
}
