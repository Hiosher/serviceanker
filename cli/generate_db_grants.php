<?php
declare(strict_types=1);

/**
 * ServiceAnker – RDBMS SQL-Grant Generator
 *
 * Generiert vorbereitete SQL-Berechtigungsskripte für das 3-User-Rollenmodell
 * (Migration-User, Runtime-User mit Append-Only Schutz für audit_logs, Revisor-User)
 * gemäß F-030 (Principle of Least Privilege).
 *
 * Aufruf:
 *   php cli/generate_db_grants.php [Optionen]
 *   php bin/generate_db_grants.php [Optionen]
 *
 * Optionen:
 *   --driver=<mysql|pgsql|sqlsrv>  RDBMS-Treiber (Standard: DB_DRIVER aus .env oder mysql)
 *   --db=<name>                    Name der Datenbank (Standard: DB_DATABASE oder serviceanker)
 *   --app-user=<name>              Runtime-User (Standard: DB_USERNAME oder serviceanker_app)
 *   --app-pass=<pass>              Passwort für Runtime-User (Standard: DB_PASSWORD oder Platzhalter)
 *   --migrator-user=<name>         Migrations-User (Standard: DB_MIGRATION_USERNAME oder serviceanker_migrator)
 *   --migrator-pass=<pass>         Passwort für Migrations-User (Standard: DB_MIGRATION_PASSWORD oder Platzhalter)
 *   --auditor-user=<name>          Revisor-User (Standard: DB_AUDIT_READONLY_USERNAME oder serviceanker_auditor)
 *   --auditor-pass=<pass>          Passwort für Revisor-User (Standard: DB_AUDIT_READONLY_PASSWORD oder Platzhalter)
 *   --host=<mask>                  Host-Maske für MySQL (Standard: %)
 *   --schema=<name>                Schema für PostgreSQL/MSSQL (Standard: public bzw. dbo)
 *   --no-auditor                   Revisor-User im Skript weglassen
 *   --output=<file>                SQL-Ausgabe in Datei schreiben statt stdout
 *   --help                         Diese Hilfe anzeigen
 */

$baseDir = dirname(__DIR__);
require_once $baseDir . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register($baseDir);

if (!defined('STDERR')) {
    call_user_func('define', 'STDERR', fopen('php://stderr', 'w') ?: fopen('php://output', 'w'));
}
if (!defined('STDOUT')) {
    call_user_func('define', 'STDOUT', fopen('php://stdout', 'w') ?: fopen('php://output', 'w'));
}

if (PHP_SAPI !== 'cli' && isset($_SERVER['REMOTE_ADDR'])) {
    http_response_code(403);
    exit('Dieses Skript darf ausschließlich über die Kommandozeile (CLI) ausgeführt werden.' . PHP_EOL);
}

// .env laden, falls vorhanden
$envFile = $baseDir . '/.env';
if (file_exists($envFile)) {
    \App\Core\Env::load($envFile);
}

$longOptions = [
    'driver::',
    'db::',
    'database::',
    'app-user::',
    'app-pass::',
    'migrator-user::',
    'migrator-pass::',
    'auditor-user::',
    'auditor-pass::',
    'host::',
    'schema::',
    'no-auditor',
    'output::',
    'help',
];

$cliOpts = getopt('d::h', $longOptions);

if (isset($cliOpts['help']) || isset($cliOpts['h'])) {
    echo <<<HELP
ServiceAnker – RDBMS SQL-Grant Generator (F-030 Least Privilege)
================================================================
Verwendung: php bin/generate_db_grants.php [Optionen]

Optionen:
  --driver=<mysql|pgsql|sqlsrv>  RDBMS-Treiber (Standard: DB_DRIVER oder 'mysql')
  --db=<name>                    Name der Datenbank (Standard: DB_DATABASE oder 'serviceanker')
  --app-user=<name>              Runtime/App-Benutzer (Standard: DB_USERNAME oder 'serviceanker_app')
  --app-pass=<pass>              Passwort für Runtime-User (Standard: DB_PASSWORD oder Vorgabe)
  --migrator-user=<name>         Migrations/DDL-Benutzer (Standard: DB_MIGRATION_USERNAME oder 'serviceanker_migrator')
  --migrator-pass=<pass>         Passwort für Migrations-User (Standard: DB_MIGRATION_PASSWORD oder Vorgabe)
  --auditor-user=<name>          Optionaler Revisor-Benutzer (Standard: 'serviceanker_auditor')
  --auditor-pass=<pass>          Passwort für Revisor-Benutzer
  --host=<maske>                 Host-Filter für MySQL-User (Standard: '%')
  --schema=<schema>              Schema für PostgreSQL/MSSQL (Standard: 'public' bzw. 'dbo')
  --no-auditor                   Generiert keine Befehle für den Revisor-User
  --output=<datei>               Schreibt die SQL-Befehle in die angegebene Datei
  --help                         Zeigt diese Hilfe an

Beispiel:
  php bin/generate_db_grants.php --driver=mysql --db=serviceanker --app-user=sa_app --migrator-user=sa_migrator

HELP;
    exit(0);
}

$rawDriver = (string) ($cliOpts['driver'] ?? \App\Core\Env::get('DB_DRIVER', 'mysql'));
$database  = (string) ($cliOpts['db'] ?? ($cliOpts['database'] ?? \App\Core\Env::get('DB_DATABASE', 'serviceanker')));

$appUser   = (string) ($cliOpts['app-user'] ?? \App\Core\Env::get('DB_USERNAME', 'serviceanker_app'));
$appPass   = (string) ($cliOpts['app-pass'] ?? \App\Core\Env::get('DB_PASSWORD', 'StarkesPasswort_App123!'));

$migUser   = (string) ($cliOpts['migrator-user'] ?? \App\Core\Env::get('DB_MIGRATION_USERNAME', 'serviceanker_migrator'));
$migPass   = (string) ($cliOpts['migrator-pass'] ?? \App\Core\Env::get('DB_MIGRATION_PASSWORD', 'StarkesPasswort_Migrator123!'));

$noAuditor = isset($cliOpts['no-auditor']);
$audUser   = $noAuditor ? null : (string) ($cliOpts['auditor-user'] ?? \App\Core\Env::get('DB_AUDIT_READONLY_USERNAME', 'serviceanker_auditor'));
$audPass   = $noAuditor ? null : (string) ($cliOpts['auditor-pass'] ?? \App\Core\Env::get('DB_AUDIT_READONLY_PASSWORD', 'StarkesPasswort_Auditor123!'));

$host      = (string) ($cliOpts['host'] ?? '%');
$schema    = (string) ($cliOpts['schema'] ?? ($rawDriver === 'sqlsrv' ? 'dbo' : 'public'));
$output    = isset($cliOpts['output']) && is_string($cliOpts['output']) ? trim($cliOpts['output']) : null;

$service = new \App\Services\DatabaseGrantGeneratorService();

try {
    $sql = $service->generate(
        driver:           $rawDriver,
        database:         $database,
        appUser:          $appUser,
        appPassword:      $appPass,
        migratorUser:     $migUser,
        migratorPassword: $migPass,
        auditorUser:      $audUser,
        auditorPassword:  $audPass,
        host:             $host,
        schema:           $schema
    );
} catch (\Throwable $e) {
    fwrite(STDERR, "❌ Fehler: " . $e->getMessage() . PHP_EOL);
    exit(1);
}

if ($output !== null && $output !== '') {
    $written = @file_put_contents($output, $sql);
    if ($written === false) {
        fwrite(STDERR, "❌ Fehler: Konnte SQL-Skript nicht in Datei '{$output}' schreiben." . PHP_EOL);
        exit(1);
    }
    echo "✅ SQL-Berechtigungsskript erfolgreich in '{$output}' gespeichert (" . number_format($written, 0, ',', '.') . " Bytes)." . PHP_EOL;
    exit(0);
}

echo $sql;

