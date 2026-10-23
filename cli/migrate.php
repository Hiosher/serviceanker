<?php
declare(strict_types=1);

/**
 * ServiceAnker CLI Migration Runner
 * Aufruf im Container: docker compose exec app php cli/migrate.php
 * Aufruf lokal/extern: php cli/migrate.php
 */

// CLI-Streams sicherstellen (auch bei Ausführung via php-cgi auf Shared Webhosting wie Strato/1&1)
if (!defined('STDERR')) {
    define('STDERR', fopen('php://stderr', 'w') ?: fopen('php://output', 'w'));
}
if (!defined('STDOUT')) {
    define('STDOUT', fopen('php://stdout', 'w') ?: fopen('php://output', 'w'));
}
if (!defined('STDIN')) {
    define('STDIN', fopen('php://stdin', 'r'));
}

// Zugriff über Webbrowser unterbinden, Ausführung über SSH-Terminal (auch bei CGI-SAPI) erlauben
if (PHP_SAPI !== 'cli' && isset($_SERVER['REMOTE_ADDR'])) {
    http_response_code(403);
    exit('Dieses Skript darf ausschließlich über die Kommandozeile (CLI) ausgeführt werden.' . PHP_EOL);
}

$envFile = dirname(__DIR__) . '/.env';
$envFound = false;
if (!file_exists($envFile) && file_exists(dirname(__DIR__) . '/.env.serviceanker')) {
    $envFile = dirname(__DIR__) . '/.env.serviceanker';
}
if (file_exists($envFile)) {
    $envFound = true;
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines !== false) {
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$key, $val] = explode('=', $line, 2);
            $key = trim($key);
            $val = trim($val);
            if (strlen($val) >= 2 && (($val[0] === '"' && $val[-1] === '"') || ($val[0] === "'" && $val[-1] === "'"))) {
                $val = substr($val, 1, -1);
            }
            if (getenv($key) === false) {
                putenv("{$key}={$val}");
                $_ENV[$key] = $val;
            }
        }
    }
}

$host   = getenv('DB_HOST') ?: '127.0.0.1';
$port   = getenv('DB_PORT');
if ($port === false || trim((string) $port) === '') {
    $port = null;
}
$db     = getenv('DB_DATABASE') ?: 'serviceanker';
$user   = getenv('DB_USERNAME') ?: 'serviceanker_user';
$pass   = getenv('DB_PASSWORD') ?: 'secret_password';
$socket = getenv('DB_SOCKET');

if (!empty($socket)) {
    $dsn = "mysql:unix_socket={$socket};dbname={$db};charset=utf8mb4";
} else {
    $dsn = "mysql:host={$host};dbname={$db};charset=utf8mb4";
    if (!empty($port) && (string) $port !== '0') {
        $dsn .= ";port={$port}";
    }
}

try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    fwrite(STDERR, "❌ Datenbankverbindung fehlgeschlagen: " . $e->getMessage() . PHP_EOL);
    if (!$envFound) {
        fwrite(STDERR, PHP_EOL . "⚠️  Hinweis: Die Konfigurationsdatei '.env' (oder '.env.serviceanker') wurde nicht gefunden ({$envFile})." . PHP_EOL);
        fwrite(STDERR, "   Bitte stellen Sie sicher, dass eine Datei namens '.env' existiert." . PHP_EOL);
    } else {
        fwrite(STDERR, PHP_EOL . "ℹ️  Verwendete Verbindungsdaten (aus " . basename($envFile) . "):" . PHP_EOL);
        fwrite(STDERR, "   DB_HOST:     {$host}" . PHP_EOL);
        fwrite(STDERR, "   DB_PORT:     " . ($port !== null ? $port : '(kein Port / Standard)') . PHP_EOL);
        fwrite(STDERR, "   DB_DATABASE: {$db}" . PHP_EOL);
        fwrite(STDERR, "   DB_USERNAME: {$user}" . PHP_EOL);
    }
    exit(1);
}

// 1. Migrations-Tracking-Tabelle erstellen, falls sie noch nicht existiert
$pdo->exec("
    CREATE TABLE IF NOT EXISTS schema_migrations (
        version VARCHAR(191) PRIMARY KEY,
        executed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
");

// 2. Bereits ausgeführte Migrationen abrufen
$executed = $pdo->query("SELECT version FROM schema_migrations")->fetchAll(PDO::FETCH_COLUMN);

// 3. Alle .sql Dateien im Ordner database/migrations/ suchen
$migrationDir = dirname(__DIR__) . '/database/migrations';
if (!is_dir($migrationDir)) {
    mkdir($migrationDir, 0775, true);
}

$files = glob($migrationDir . '/*.sql');
sort($files);

$count = 0;
foreach ($files as $file) {
    $filename = basename($file);

    if (in_array($filename, $executed, true)) {
        continue;
    }

    echo "⏳ Führe Migration aus: {$filename} ... ";
    $rawSql = (string) file_get_contents($file);
    // Entferne reine SQL-Kommentare für den Leertest
    $cleanSql = trim(preg_replace('/--.*$/m', '', $rawSql));

    try {
        if ($cleanSql !== '') {
            $pdo->exec($rawSql);
        }
        $stmt = $pdo->prepare("INSERT INTO schema_migrations (version) VALUES (:version)");
        $stmt->execute(['version' => $filename]);
        echo "✅ OK" . PHP_EOL;
        $count++;
    } catch (Throwable $e) {
        echo "❌ FEHLER!" . PHP_EOL;
        fwrite(STDERR, $e->getMessage() . PHP_EOL);
        exit(1);
    }
}

if ($count === 0) {
    echo "✨ Datenbank ist bereits auf dem neuesten Stand." . PHP_EOL;
} else {
    echo "🚀 {$count} Migration(en) erfolgreich ausgeführt." . PHP_EOL;
}