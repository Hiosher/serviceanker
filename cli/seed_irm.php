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
 * - Dual-Mode Provisionierungs-Queue (completed, pending [LDAP & manuell], failed)
 * - Periodische Access Reviews & Rezertifizierungs-Items
 *
 * Aufruf im Container: docker compose exec app php cli/seed_irm.php
 * Aufruf lokal:        php cli/seed_irm.php
 */

// CLI-Streams sicherstellen (auch bei Ausführung via php-cgi auf Shared Webhosting wie Strato/1&1)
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

$baseDir = dirname(__DIR__);

require_once $baseDir . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register($baseDir);

// 1. .env Datei laden (falls vorhanden)
$envFile = $baseDir . '/.env';
$envFound = false;
if (!file_exists($envFile) && file_exists($baseDir . '/.env.serviceanker')) {
    $envFile = $baseDir . '/.env.serviceanker';
}
if (file_exists($envFile)) {
    $envFound = true;
    \App\Core\Env::load($envFile);
}

$appEnv = strtolower(trim((string) \App\Core\Env::get('APP_ENV', 'production')));
$isDevOrTest = in_array($appEnv, ['local', 'dev', 'development', 'testing'], true);
$driver = strtolower((string) \App\Core\Env::get('DB_DRIVER', 'mysql'));
if ($driver === 'mariadb') {
    $driver = 'mysql';
}
$dbHost = (string) \App\Core\Env::get('DB_HOST', '127.0.0.1');
$dbPort = \App\Core\Env::get('DB_PORT');
if ($dbPort === false || $dbPort === null || trim((string) $dbPort) === '') {
    $dbPort = null;
}
$dbName = (string) \App\Core\Env::get('DB_DATABASE', 'serviceanker');
$dbUser = (string) \App\Core\Env::get('DB_USERNAME', 'serviceanker_user');
$dbPass = (string) \App\Core\Env::get('DB_PASSWORD', !$isDevOrTest ? '' : 'secret_password');

if (!$isDevOrTest) {
    if ($dbPass === 'secret_password' || $dbPass === 'root_secret' || ($driver !== 'sqlite' && $dbPass === '')) {
        fwrite(STDERR, "❌ [SICHERHEIT] Standard- oder leeres DB_PASSWORD ist außerhalb expliziter Dev-/Test-Umgebungen unzulässig." . PHP_EOL);
        exit(1);
    }
    if (trim((string) \App\Core\Env::get('APP_KEY', '')) === '') {
        fwrite(STDERR, "❌ [SICHERHEIT] APP_KEY darf außerhalb expliziter Dev-/Test-Umgebungen nicht leer sein." . PHP_EOL);
        exit(1);
    }
}

try {
    $pdo = \App\Core\Database::createConnection([
        'driver'                   => $driver,
        'host'                     => $dbHost,
        'port'                     => $dbPort,
        'database'                 => $dbName,
        'username'                 => $dbUser,
        'password'                 => $dbPass,
        'socket'                   => \App\Core\Env::get('DB_SOCKET'),
        'trust_server_certificate' => \App\Core\Env::get('DB_TRUST_SERVER_CERTIFICATE', $isDevOrTest ? 'true' : 'false'),
        'encrypt'                  => \App\Core\Env::get('DB_ENCRYPT', 'true'),
        'ssl_mode'                 => \App\Core\Env::get('DB_SSL_MODE', $isDevOrTest ? 'prefer' : 'require'),
        'ssl_ca'                   => \App\Core\Env::get('DB_SSL_CA'),
    ]);
} catch (Throwable $e) {
    fwrite(STDERR, "[FEHLER] Datenbankverbindung fehlgeschlagen ({$driver}): " . $e->getMessage() . PHP_EOL);
    if (!$envFound) {
        fwrite(STDERR, PHP_EOL . "⚠️  Hinweis: Die Konfigurationsdatei '.env' (oder '.env.serviceanker') wurde nicht gefunden ({$envFile})." . PHP_EOL);
    } else {
        fwrite(STDERR, PHP_EOL . "ℹ️  Verwendete Verbindungsdaten (aus " . basename($envFile) . "):" . PHP_EOL);
        fwrite(STDERR, "   DB_DRIVER:   {$driver}" . PHP_EOL);
        fwrite(STDERR, "   DB_HOST:     {$dbHost}" . PHP_EOL);
        fwrite(STDERR, "   DB_PORT:     " . ($dbPort !== null ? $dbPort : '(kein Port / Standard)') . PHP_EOL);
        fwrite(STDERR, "   DB_DATABASE: {$dbName}" . PHP_EOL);
        fwrite(STDERR, "   DB_USERNAME: {$dbUser}" . PHP_EOL);
    }
    exit(1);
}

echo "=============================================================" . PHP_EOL;
echo " ServiceAnker - Database Seeder: Identity & Rights Management" . PHP_EOL;
echo " (Feature 014: IRM / IGA - Stellen, Rechte, Soll, Reviews)   " . PHP_EOL;
echo "=============================================================" . PHP_EOL;

// Prüfen ob IRM-Tabellen existieren (dialektunabhängig über MySQL, PgSQL, SQLSrv & SQLite, ARCH-04)
$hasIrmTables = false;
try {
    $hasIrmTables = $pdo->query('SELECT 1 FROM org_positions WHERE 1 = 0') !== false;
} catch (Throwable) {
    $hasIrmTables = false;
}
if (!$hasIrmTables) {
    fwrite(STDERR, "[FEHLER] IRM-Tabellen nicht gefunden. Bitte führe zuerst die Migrationen aus: php cli/migrate.php" . PHP_EOL);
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
