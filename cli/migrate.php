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

if (PHP_SAPI !== 'cli' && isset($_SERVER['REMOTE_ADDR'])) {
    http_response_code(403);
    exit('Dieses Skript darf ausschließlich über die Kommandozeile (CLI) ausgeführt werden.' . PHP_EOL);
}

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
$options = getopt('', ['status', 'driver:', 'help']);
if (isset($options['help'])) {
    echo "Verwendung: php cli/migrate.php [Optionen]\n";
    echo "Optionen:\n";
    echo "  --status          Zeigt den aktuellen Migrationsstatus an\n";
    echo "  --driver=<name>   Treiber übersteuern (mysql, sqlsrv, pgsql)\n";
    echo "  --help            Zeigt diese Hilfe an\n";
    exit(0);
}

$isStatusOnly = isset($options['status']);
$driverOverride = $options['driver'] ?? null;

$driver = strtolower((string) ($driverOverride ?: \App\Core\Env::get('DB_DRIVER', 'mysql')));
if ($driver === 'mariadb') {
    $driver = 'mysql';
}

$host       = (string) \App\Core\Env::get('DB_HOST', '127.0.0.1');
$port       = \App\Core\Env::get('DB_PORT');
$db         = (string) \App\Core\Env::get('DB_DATABASE', 'serviceanker');
$user       = (string) \App\Core\Env::get('DB_USERNAME', 'serviceanker_user');
$pass       = (string) \App\Core\Env::get('DB_PASSWORD', 'secret_password');
$socket     = \App\Core\Env::get('DB_SOCKET');
$trustCert  = \App\Core\Env::get('DB_TRUST_SERVER_CERTIFICATE', 'true');
$encrypt    = \App\Core\Env::get('DB_ENCRYPT', 'true');
$sslMode    = \App\Core\Env::get('DB_SSL_MODE', 'prefer');

$dbConfig = [
    'driver'                   => $driver,
    'host'                     => $host,
    'port'                     => $port,
    'database'                 => $db,
    'username'                 => $user,
    'password'                 => $pass,
    'socket'                   => $socket,
    'trust_server_certificate' => $trustCert,
    'encrypt'                  => $encrypt,
    'ssl_mode'                 => $sslMode,
];

try {
    $pdo = \App\Core\Database::createConnection($dbConfig);
} catch (Throwable $e) {
    fwrite(STDERR, "❌ Datenbankverbindung fehlgeschlagen ({$driver}): " . $e->getMessage() . PHP_EOL);
    if (!$envFound) {
        fwrite(STDERR, PHP_EOL . "⚠️  Hinweis: Die Konfigurationsdatei '.env' wurde nicht gefunden ({$envFile})." . PHP_EOL);
    } else {
        fwrite(STDERR, PHP_EOL . "ℹ️  Verwendete Verbindungsdaten:" . PHP_EOL);
        fwrite(STDERR, "   DB_DRIVER:   {$driver}" . PHP_EOL);
        fwrite(STDERR, "   DB_HOST:     {$host}" . PHP_EOL);
        fwrite(STDERR, "   DB_PORT:     " . ($port !== null ? $port : '(Standard)') . PHP_EOL);
        fwrite(STDERR, "   DB_DATABASE: {$db}" . PHP_EOL);
        fwrite(STDERR, "   DB_USERNAME: {$user}" . PHP_EOL);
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
    $cleanSql = trim(preg_replace('/--.*$/m', '', $rawSql));

    try {
        if ($cleanSql !== '') {
            $pdo->exec($rawSql);
        }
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
