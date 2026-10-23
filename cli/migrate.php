<?php
declare(strict_types=1);

/**
 * ServiceAnker CLI Migration Runner
 * Aufruf im Container: docker compose exec app php cli/migrate.php
 * Aufruf lokal/extern: php cli/migrate.php
 */

$envFile = dirname(__DIR__) . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines !== false) {
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$key, $val] = explode('=', $line, 2);
            $key = trim($key);
            $val = trim($val, " \t\n\r\0\x0B\"'");
            if (getenv($key) === false) {
                putenv("{$key}={$val}");
                $_ENV[$key] = $val;
            }
        }
    }
}

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '3306';
$db   = getenv('DB_DATABASE') ?: 'serviceanker';
$user = getenv('DB_USERNAME') ?: 'serviceanker_user';
$pass = getenv('DB_PASSWORD') ?: 'secret_password';

$dsn = "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4";

try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    fwrite(STDERR, "❌ Datenbankverbindung fehlgeschlagen: " . $e->getMessage() . PHP_EOL);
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