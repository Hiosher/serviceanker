<?php
declare(strict_types=1);

/**
 * ServiceAnker CLI Seeder: Identity & Rights Management (Feature 014: IRM)
 *
 * Befüllt alle IRM-Tabellen idempotent mit realistischen Test- und Stammdaten:
 * - Stellenstruktur & Vorgesetztenhierarchie
 * - Mitarbeiter-Stellenzuordnungen
 * - CIs mit Fachverantwortlichen & Berechtigungsmanagern
 * - Entitlements (SAP, Active Directory, Jira, HR)
 * - Soll-Berechtigungsmatrix
 * - Ist-Berechtigungen (inkl. Sonderrechte / Exceptions)
 * - Dual-Mode Provisionierungs-Queue (completed, pending, processing, failed)
 * - Periodische Access Reviews & Rezertifizierungs-Items
 *
 * Aufruf im Container: docker compose exec app php cli/seed_irm.php
 * Aufruf lokal:        php cli/seed_irm.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Dieses Skript darf ausschließlich über die Kommandozeile (CLI) ausgeführt werden.' . PHP_EOL);
}

$baseDir = dirname(__DIR__);

// 1. .env Datei laden (falls vorhanden)
$envFile = $baseDir . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $val] = explode('=', $line, 2);
        $key = trim($key);
        $val = trim($val, " \t\n\r\0\x0B\"'");
        if (!getenv($key)) {
            putenv("{$key}={$val}");
            $_ENV[$key] = $val;
        }
    }
}

$dbHost = getenv('DB_HOST') ?: '127.0.0.1';
$dbPort = getenv('DB_PORT') ?: '3306';
$dbName = getenv('DB_DATABASE') ?: 'serviceanker';
$dbUser = getenv('DB_USERNAME') ?: 'serviceanker_user';
$dbPass = getenv('DB_PASSWORD') ?: 'secret_password';

$dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4";

try {
    $pdo = new PDO($dsn, $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    fwrite(STDERR, "[FEHLER] Datenbankverbindung fehlgeschlagen: " . $e->getMessage() . PHP_EOL);
    exit(1);
}

echo "=============================================================" . PHP_EOL;
echo " ServiceAnker - Database Seeder: Identity & Rights Management" . PHP_EOL;
echo " (Feature 014: IRM / IGA - Stellen, Rechte, Soll, Reviews)   " . PHP_EOL;
echo "=============================================================" . PHP_EOL;

// Prüfen ob IRM-Tabellen existieren
$hasIrmTables = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'org_positions'")->fetchColumn();
if ($hasIrmTables === 0) {
    fwrite(STDERR, "[FEHLER] IRM-Tabellen nicht gefunden. Bitte führen Sie zuerst die Migrationen aus: php cli/migrate.php" . PHP_EOL);
    exit(1);
}

require_once $baseDir . '/database/seeds/IrmSeeder.php';

try {
    $pdo->beginTransaction();
    $stats = \Database\Seeds\IrmSeeder::run($pdo);
    $pdo->commit();

    echo "-------------------------------------------------------------" . PHP_EOL;
    echo "[ERFOLG] IRM-Seeding erfolgreich abgeschlossen!" . PHP_EOL;
    echo "  - Organisatorische Stellen neu angelegt:       {$stats['positions']}" . PHP_EOL;
    echo "  - Mitarbeiter-Stellenzuordnungen neu:          {$stats['user_positions']}" . PHP_EOL;
    echo "  - CIs mit IRM-Rollen aktualisiert / angelegt:  {$stats['cis_updated']}" . PHP_EOL;
    echo "  - Berechtigungen (Entitlements) neu angelegt:  {$stats['entitlements']}" . PHP_EOL;
    echo "  - Sollkonzept-Einträge neu zugeordnet:         {$stats['position_entitlements']}" . PHP_EOL;
    echo "  - Ist-Berechtigungen (inkl. Sonderrechte) neu: {$stats['user_entitlements']}" . PHP_EOL;
    echo "  - Provisionierungs-Queue Aufträge neu:         {$stats['queue_items']}" . PHP_EOL;
    echo "  - Rezertifizierungs-Kampagnen neu:             {$stats['campaigns']}" . PHP_EOL;
    echo "  - Kampagnen-Prüfpositionen (Items) neu:        {$stats['campaign_items']}" . PHP_EOL;
    echo "=============================================================" . PHP_EOL;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "[FEHLER] IRM-Seeding abgebrochen: " . $e->getMessage() . PHP_EOL);
    exit(1);
}
