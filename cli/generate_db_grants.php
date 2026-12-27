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
 *   --host=<mask>                  Host-Maske für MySQL (Standard: je nach Umgebung '%' oder 'localhost')
 *   --schema=<name>                Schema für PostgreSQL/MSSQL (Standard: public bzw. dbo)
 *   --env=<target>                 Zielumgebung (docker-local, docker-external, linux, windows)
 *   --no-auditor                   Revisor-User im Skript weglassen
 *   --env-snippet                  Passendes .env-Konfigurationssnippet zusätzlich ausgeben
 *   --instructions                 Umgebungsspezifische Schritt-für-Schritt-Anleitung ausgeben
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

require_once dirname(__DIR__) . '/app/Core/CliGuard.php';
\App\Core\CliGuard::assertCli();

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
    'env::',
    'no-auditor',
    'env-snippet',
    'instructions',
    'output::',
    'help',
];

$cliOpts = getopt('d::h', $longOptions);

if (isset($cliOpts['help']) || isset($cliOpts['h'])) {
    echo <<<HELP
ServiceAnker – RDBMS SQL-Grant Generator (F-030 Least Privilege & F-064)
========================================================================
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
  --host=<maske>                 Host-Filter für MySQL-User (Standard: '%' bei Docker, 'localhost' bei Bare-Metal/IIS)
  --schema=<schema>              Schema für PostgreSQL/MSSQL (Standard: 'public' bzw. 'dbo')
  --env=<zielumgebung>           Zielumgebung: docker-local | docker-external | linux | windows (Standard: Auto-Erkennung)
  --no-auditor                   Generiert keine Befehle für den Revisor-User
  --env-snippet                  Gibt zusätzlich die passenden .env-Einträge aus
  --instructions                 Gibt zusätzlich die umgebungsspezifischen Schritte aus
  --output=<datei>               Schreibt SQL in Datei und zeigt .env + Schritte auf stdout an
  --help                         Zeigt diese Hilfe an

Beispiele:
  php bin/generate_db_grants.php --driver=mysql --db=serviceanker --app-user=sa_app --migrator-user=sa_migrator
  php bin/generate_db_grants.php --env=docker-local --output=storage/install/serviceanker_grants.sql

Sicherheitshinweis: Passwörter bevorzugt über Umgebungsvariablen (DB_PASSWORD, DB_MIGRATION_PASSWORD,
DB_AUDIT_READONLY_PASSWORD) übergeben statt über CLI-Parameter (--app-pass etc., sichtbar in ps aux).

HELP;
    exit(0);
}

$service = new \App\Services\DatabaseGrantGeneratorService();

$rawDriver   = (string) ($cliOpts['driver'] ?? \App\Core\Env::get('DB_DRIVER', 'mysql'));
$database    = (string) ($cliOpts['db'] ?? ($cliOpts['database'] ?? \App\Core\Env::get('DB_DATABASE', 'serviceanker')));
$envOption   = isset($cliOpts['env']) && is_string($cliOpts['env']) ? trim($cliOpts['env']) : null;
$targetEnv   = \App\Enums\DeploymentEnvironment::fromString($envOption) ?? $service->detectEnvironment();

if (isset($cliOpts['app-pass']) || isset($cliOpts['migrator-pass']) || isset($cliOpts['auditor-pass'])) {
    fwrite(STDERR, "⚠️  [SICHERHEIT] Passwörter wurden per CLI-Parameter übergeben (sichtbar in Prozesslisten). Nutze bevorzugt Umgebungsvariablen (DB_PASSWORD, DB_MIGRATION_PASSWORD, DB_AUDIT_READONLY_PASSWORD)." . PHP_EOL);
}

$appUser     = (string) ($cliOpts['app-user'] ?? \App\Core\Env::get('DB_USERNAME', 'serviceanker_app'));
$appPass     = (string) ($cliOpts['app-pass'] ?? \App\Core\Env::get('DB_PASSWORD', ''));

$migUser     = (string) ($cliOpts['migrator-user'] ?? \App\Core\Env::get('DB_MIGRATION_USERNAME', 'serviceanker_migrator'));
$migPass     = (string) ($cliOpts['migrator-pass'] ?? \App\Core\Env::get('DB_MIGRATION_PASSWORD', ''));

$noAuditor   = isset($cliOpts['no-auditor']);
$audUser     = $noAuditor ? null : (string) ($cliOpts['auditor-user'] ?? \App\Core\Env::get('DB_AUDIT_READONLY_USERNAME', 'serviceanker_auditor'));
$audPass     = $noAuditor ? null : (string) ($cliOpts['auditor-pass'] ?? \App\Core\Env::get('DB_AUDIT_READONLY_PASSWORD', ''));

$host        = (string) ($cliOpts['host'] ?? $targetEnv->defaultMysqlHostFilter());
$schema      = (string) ($cliOpts['schema'] ?? ($rawDriver === 'sqlsrv' ? 'dbo' : 'public'));
$output      = isset($cliOpts['output']) && is_string($cliOpts['output']) ? trim($cliOpts['output']) : null;
$showEnv     = isset($cliOpts['env-snippet']);
$showSteps   = isset($cliOpts['instructions']);

$dto = new \App\DTOs\Database\GenerateDatabaseGrantsDto(
    tier:             $noAuditor ? 'b' : 'c',
    driver:           $rawDriver,
    database:         $database,
    appUser:          $appUser,
    appPassword:      $appPass !== '' ? $appPass : null,
    migratorUser:     $migUser,
    migratorPassword: $migPass !== '' ? $migPass : null,
    auditorUser:      $audUser,
    auditorPassword:  $audPass !== null && $audPass !== '' ? $audPass : null,
    host:             $host,
    schema:           $schema,
    environment:      $targetEnv->value,
);

try {
    $result = $service->generateFromDto($dto);
    $sql = $result['sql'];
} catch (\Throwable $e) {
    fwrite(STDERR, "❌ Fehler: " . $e->getMessage() . PHP_EOL);
    exit(1);
}

$renderCliGuide = static function (array $res) use ($targetEnv): string {
    $lines = [];
    $envData = $res['instructions'][$targetEnv->value] ?? null;
    if (is_array($envData)) {
        $lines[] = "--- Anleitung ({$envData['full_label']}) ---";
        foreach ($envData['warnings'] ?? [] as $warn) {
            $lines[] = "⚠️  {$warn}";
        }
        foreach ($envData['steps'] ?? [] as $step) {
            $lines[] = "";
            $lines[] = $step['title'];
            $lines[] = "   " . $step['description'];
            if (!empty($step['command'])) {
                $lines[] = "   $ " . $step['command'];
            }
            if (!empty($step['alt_command'])) {
                $lines[] = "   " . ($step['alt_label'] ?? 'Alternative:');
                $lines[] = "   $ " . $step['alt_command'];
            }
        }
    }
    return implode(PHP_EOL, $lines) . PHP_EOL;
};

if ($output !== null && $output !== '') {
    // SA-M21: Symlink-Ziel ablehnen und atomar über exklusive Temp-Datei (xb, 0600) + rename() schreiben
    if (is_link($output)) {
        fwrite(STDERR, "❌ Fehler: Ausgabepfad '{$output}' darf kein Symlink sein." . PHP_EOL);
        exit(1);
    }
    $targetDir = dirname($output);
    if (!is_dir($targetDir) || is_link($targetDir)) {
        fwrite(STDERR, "❌ Fehler: Zielverzeichnis '{$targetDir}' ist ungültig." . PHP_EOL);
        exit(1);
    }
    $tmpPath = $targetDir . DIRECTORY_SEPARATOR . '.' . basename($output) . '.' . bin2hex(random_bytes(8)) . '.tmp';

    $oldUmask = umask(0077);
    $written = false;
    try {
        $fp = @fopen($tmpPath, 'xb');
        if ($fp === false) {
            fwrite(STDERR, "❌ Fehler: Konnte temporäre Ausgabedatei in '{$targetDir}' nicht exklusiv anlegen." . PHP_EOL);
            exit(1);
        }
        @chmod($tmpPath, 0600);
        $written = fwrite($fp, $sql);
        fflush($fp);
        fclose($fp);
        if ($written === false || is_link($output) || !@rename($tmpPath, $output)) {
            @unlink($tmpPath);
            fwrite(STDERR, "❌ Fehler: Konnte SQL-Skript nicht atomar in Datei '{$output}' schreiben." . PHP_EOL);
            exit(1);
        }
        @chmod($output, 0600);
    } finally {
        umask($oldUmask);
    }
    echo "✅ SQL-Berechtigungsskript erfolgreich (0600) in '{$output}' gespeichert (" . number_format($written, 0, ',', '.') . " Bytes)." . PHP_EOL . PHP_EOL;
    echo "--- .env-Konfiguration ---" . PHP_EOL;
    echo $result['env_snippet'] . PHP_EOL;
    echo $renderCliGuide($result);
    exit(0);
}

echo $sql;

if ($showEnv) {
    echo PHP_EOL . "# --- .env-Konfiguration ---" . PHP_EOL;
    echo $result['env_snippet'];
}

if ($showSteps) {
    echo PHP_EOL . $renderCliGuide($result);
}

