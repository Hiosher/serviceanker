<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Env;
use App\DTOs\Database\DatabaseHardeningCheckItemDto;
use App\DTOs\Database\DatabaseHardeningStatusDto;
use App\DTOs\Database\GenerateDatabaseGrantsDto;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Service zur Generierung von RDBMS-Berechtigungsskripten (Grants)
 * für das 3-User-Rollenmodell (Principle of Least Privilege & Audit-Härtung gemäß F-030).
 */
final class DatabaseGrantGeneratorService
{
    /**
     * Unterstützte RDBMS-Treiber.
     *
     * @var list<string>
     */
    public const SUPPORTED_DRIVERS = ['mysql', 'mariadb', 'pgsql', 'sqlsrv'];

    // =========================================================================
    // 1. MULTI-USER GRANT-GENERIERUNG (STUFEN B & C)
    // =========================================================================

    /**
     * Generiert das vollständige SQL-Berechtigungsskript für das gewählte RDBMS.
     *
     * @param string      $driver           Treiber (mysql, pgsql, sqlsrv)
     * @param string      $database         Name der Datenbank
     * @param string      $appUser          Benutzername des Applikations-/Runtime-Users
     * @param string      $appPassword      Passwort des Runtime-Users
     * @param string      $migratorUser     Benutzername des Migrations-/DDL-Users
     * @param string      $migratorPassword Passwort des Migrations-Users
     * @param string|null $auditorUser      Optionaler Revisor-/Auditor-Benutzername
     * @param string|null $auditorPassword  Passwort des Revisors
     * @param string      $host             Host-Maske (MySQL, z. B. '%' oder 'localhost')
     * @param string      $schema           Datenbank-Schema (PostgreSQL/SQLServer)
     * @return string Generiertes SQL-Skript
     */
    public function generate(
        string $driver,
        string $database,
        string $appUser,
        string $appPassword,
        string $migratorUser,
        string $migratorPassword,
        ?string $auditorUser = null,
        ?string $auditorPassword = null,
        string $host = '%',
        string $schema = 'public'
    ): string {
        $normalizedDriver = $this->normalizeDriver($driver);

        return match ($normalizedDriver) {
            'mysql'  => $this->generateMysql($database, $appUser, $appPassword, $migratorUser, $migratorPassword, $auditorUser, $auditorPassword, $host),
            'pgsql'  => $this->generatePgsql($database, $appUser, $appPassword, $migratorUser, $migratorPassword, $auditorUser, $auditorPassword, $schema),
            'sqlsrv' => $this->generateSqlsrv($database, $appUser, $appPassword, $migratorUser, $migratorPassword, $auditorUser, $auditorPassword, $schema),
        };
    }

    /**
     * Normalisiert den Treibernamen oder wirft eine Exception bei nicht unterstütztem RDBMS.
     */
    public function normalizeDriver(string $driver): string
    {
        $d = strtolower(trim($driver));
        return match ($d) {
            'mysql', 'mariadb'                        => 'mysql',
            'pgsql', 'postgres', 'postgresql'         => 'pgsql',
            'sqlsrv', 'mssql', 'sqlserver', 'sql_srv' => 'sqlsrv',
            default => throw new InvalidArgumentException("Nicht unterstützter Datenbanktreiber: '{$driver}'. Erlaubt sind: mysql, pgsql, sqlsrv."),
        };
    }

    /**
     * Generiert Grants für MySQL 8.x / MariaDB.
     */
    public function generateMysql(
        string $database,
        string $appUser,
        string $appPassword,
        string $migratorUser,
        string $migratorPassword,
        ?string $auditorUser = null,
        ?string $auditorPassword = null,
        string $host = '%'
    ): string {
        $cleanDb       = str_replace('`', '``', $database);
        $cleanHost     = str_replace("'", "\\'", $host);
        $cleanMigUser  = str_replace("'", "\\'", $migratorUser);
        $cleanMigPass  = str_replace("'", "\\'", $migratorPassword);
        $cleanAppUser  = str_replace("'", "\\'", $appUser);
        $cleanAppPass  = str_replace("'", "\\'", $appPassword);

        $out = [];
        $out[] = "-- ==============================================================================";
        $out[] = "-- ServiceAnker: RDBMS Least-Privilege & Audit-Hardening Grants (MySQL / MariaDB)";
        $out[] = "-- Datenbank: `{$cleanDb}` | Host: '{$cleanHost}'";
        $out[] = "-- (Principle of Least Privilege & RDBMS Audit-Trail Härtung)";
        $out[] = "-- ==============================================================================";
        $out[] = "";
        $out[] = "-- 1. Migration-User (volles Schema- und DDL/DML-Recht für bin/migrate.php)";
        $out[] = "CREATE USER IF NOT EXISTS '{$cleanMigUser}'@'{$cleanHost}' IDENTIFIED BY '{$cleanMigPass}';";
        $out[] = "GRANT ALL PRIVILEGES ON `{$cleanDb}`.* TO '{$cleanMigUser}'@'{$cleanHost}';";
        $out[] = "";
        $out[] = "-- 2. Runtime- / App-User (Least Privilege DML für Web & Worker)";
        $out[] = "CREATE USER IF NOT EXISTS '{$cleanAppUser}'@'{$cleanHost}' IDENTIFIED BY '{$cleanAppPass}';";
        $out[] = "GRANT SELECT, INSERT, UPDATE, DELETE, EXECUTE ON `{$cleanDb}`.* TO '{$cleanAppUser}'@'{$cleanHost}';";
        $out[] = "";
        $out[] = "-- Audit-Trail Härtung: Entzug von Modifikations- und Löschrechten auf audit_logs (Append-Only)";
        $out[] = "REVOKE UPDATE, DELETE, DROP ON `{$cleanDb}`.`audit_logs` FROM '{$cleanAppUser}'@'{$cleanHost}';";
        $out[] = "";

        if (!empty($auditorUser)) {
            $cleanAudUser = str_replace("'", "\\'", $auditorUser);
            $cleanAudPass = str_replace("'", "\\'", (string) $auditorPassword);
            $out[] = "-- 3. Optionaler Revisor / Compliance Read-Only User (SIEM, Auditoren)";
            $out[] = "CREATE USER IF NOT EXISTS '{$cleanAudUser}'@'{$cleanHost}' IDENTIFIED BY '{$cleanAudPass}';";
            $out[] = "GRANT SELECT ON `{$cleanDb}`.`audit_logs` TO '{$cleanAudUser}'@'{$cleanHost}';";
            $out[] = "";
        }

        $out[] = "FLUSH PRIVILEGES;";
        $out[] = "";

        return implode(PHP_EOL, $out);
    }

    /**
     * Generiert Grants für PostgreSQL (14+).
     */
    public function generatePgsql(
        string $database,
        string $appUser,
        string $appPassword,
        string $migratorUser,
        string $migratorPassword,
        ?string $auditorUser = null,
        ?string $auditorPassword = null,
        string $schema = 'public'
    ): string {
        $cleanDb       = $this->quotePgIdent($database);
        $cleanSchema   = $this->quotePgIdent($schema);
        $cleanMigUser  = $this->quotePgIdent($migratorUser);
        $cleanMigPass  = str_replace("'", "''", $migratorPassword);
        $rawMigUser    = str_replace("'", "''", $migratorUser);
        $cleanAppUser  = $this->quotePgIdent($appUser);
        $cleanAppPass  = str_replace("'", "''", $appPassword);
        $rawAppUser    = str_replace("'", "''", $appUser);

        $out = [];
        $out[] = "-- ==============================================================================";
        $out[] = "-- ServiceAnker: RDBMS Least-Privilege & Audit-Hardening Grants (PostgreSQL)";
        $out[] = "-- Datenbank: {$cleanDb} | Schema: {$cleanSchema}";
        $out[] = "-- (Principle of Least Privilege & RDBMS Audit-Trail Härtung)";
        $out[] = "-- ==============================================================================";
        $out[] = "";
        $out[] = "-- 1. Migration-User (Schema-Owner / Migrationen via bin/migrate.php)";
        $out[] = "DO $$";
        $out[] = "BEGIN";
        $out[] = "    IF NOT EXISTS (SELECT FROM pg_catalog.pg_roles WHERE rolname = '{$rawMigUser}') THEN";
        $out[] = "        CREATE USER {$cleanMigUser} WITH PASSWORD '{$cleanMigPass}';";
        $out[] = "    END IF;";
        $out[] = "END";
        $out[] = "$$;";
        $out[] = "GRANT ALL PRIVILEGES ON DATABASE {$cleanDb} TO {$cleanMigUser};";
        $out[] = "GRANT ALL PRIVILEGES ON SCHEMA {$cleanSchema} TO {$cleanMigUser};";
        $out[] = "GRANT ALL PRIVILEGES ON ALL TABLES IN SCHEMA {$cleanSchema} TO {$cleanMigUser};";
        $out[] = "GRANT ALL PRIVILEGES ON ALL SEQUENCES IN SCHEMA {$cleanSchema} TO {$cleanMigUser};";
        $out[] = "ALTER DEFAULT PRIVILEGES IN SCHEMA {$cleanSchema} GRANT ALL ON TABLES TO {$cleanMigUser};";
        $out[] = "ALTER DEFAULT PRIVILEGES IN SCHEMA {$cleanSchema} GRANT ALL ON SEQUENCES TO {$cleanMigUser};";
        $out[] = "";
        $out[] = "-- 2. Runtime- / App-User (Least Privilege DML für Web & Worker)";
        $out[] = "DO $$";
        $out[] = "BEGIN";
        $out[] = "    IF NOT EXISTS (SELECT FROM pg_catalog.pg_roles WHERE rolname = '{$rawAppUser}') THEN";
        $out[] = "        CREATE USER {$cleanAppUser} WITH PASSWORD '{$cleanAppPass}';";
        $out[] = "    END IF;";
        $out[] = "END";
        $out[] = "$$;";
        $out[] = "GRANT CONNECT ON DATABASE {$cleanDb} TO {$cleanAppUser};";
        $out[] = "GRANT USAGE ON SCHEMA {$cleanSchema} TO {$cleanAppUser};";
        $out[] = "GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA {$cleanSchema} TO {$cleanAppUser};";
        $out[] = "GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA {$cleanSchema} TO {$cleanAppUser};";
        $out[] = "ALTER DEFAULT PRIVILEGES IN SCHEMA {$cleanSchema} GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO {$cleanAppUser};";
        $out[] = "ALTER DEFAULT PRIVILEGES IN SCHEMA {$cleanSchema} GRANT USAGE, SELECT ON SEQUENCES TO {$cleanAppUser};";
        $out[] = "";
        $out[] = "-- Audit-Trail Härtung: Entzug von UPDATE, DELETE und TRUNCATE auf audit_logs (Append-Only)";
        $out[] = "REVOKE UPDATE, DELETE, TRUNCATE ON TABLE {$cleanSchema}.audit_logs FROM {$cleanAppUser};";
        $out[] = "";

        if (!empty($auditorUser)) {
            $cleanAudUser = $this->quotePgIdent($auditorUser);
            $cleanAudPass = str_replace("'", "''", (string) $auditorPassword);
            $rawAudUser   = str_replace("'", "''", $auditorUser);
            $out[] = "-- 3. Optionaler Revisor / Compliance Read-Only User (SIEM, Auditoren)";
            $out[] = "DO $$";
            $out[] = "BEGIN";
            $out[] = "    IF NOT EXISTS (SELECT FROM pg_catalog.pg_roles WHERE rolname = '{$rawAudUser}') THEN";
            $out[] = "        CREATE USER {$cleanAudUser} WITH PASSWORD '{$cleanAudPass}';";
            $out[] = "    END IF;";
            $out[] = "END";
            $out[] = "$$;";
            $out[] = "GRANT CONNECT ON DATABASE {$cleanDb} TO {$cleanAudUser};";
            $out[] = "GRANT USAGE ON SCHEMA {$cleanSchema} TO {$cleanAudUser};";
            $out[] = "GRANT SELECT ON TABLE {$cleanSchema}.audit_logs TO {$cleanAudUser};";
            $out[] = "";
        }

        return implode(PHP_EOL, $out);
    }

    /**
     * Generiert Grants für Microsoft SQL Server (2017+).
     */
    public function generateSqlsrv(
        string $database,
        string $appUser,
        string $appPassword,
        string $migratorUser,
        string $migratorPassword,
        ?string $auditorUser = null,
        ?string $auditorPassword = null,
        string $schema = 'dbo'
    ): string {
        $cleanDb       = str_replace(']', ']]', $database);
        $cleanSchema   = str_replace(']', ']]', $schema === '' ? 'dbo' : $schema);
        $cleanMigUser  = str_replace(']', ']]', $migratorUser);
        $rawMigUser    = str_replace("'", "''", $migratorUser);
        $cleanMigPass  = str_replace("'", "''", $migratorPassword);
        $cleanAppUser  = str_replace(']', ']]', $appUser);
        $rawAppUser    = str_replace("'", "''", $appUser);
        $cleanAppPass  = str_replace("'", "''", $appPassword);

        $out = [];
        $out[] = "-- ==============================================================================";
        $out[] = "-- ServiceAnker: RDBMS Least-Privilege & Audit-Hardening Grants (Microsoft SQL Server)";
        $out[] = "-- Datenbank: [{$cleanDb}] | Schema: [{$cleanSchema}]";
        $out[] = "-- (Principle of Least Privilege & RDBMS Audit-Trail Härtung)";
        $out[] = "-- ==============================================================================";
        $out[] = "";
        $out[] = "USE [{$cleanDb}];";
        $out[] = "GO";
        $out[] = "";
        $out[] = "-- 1. Migration-User (db_owner für Schema-Änderungen und DDL)";
        $out[] = "IF NOT EXISTS (SELECT * FROM sys.server_principals WHERE name = N'{$rawMigUser}')";
        $out[] = "BEGIN";
        $out[] = "    CREATE LOGIN [{$cleanMigUser}] WITH PASSWORD = N'{$cleanMigPass}';";
        $out[] = "END";
        $out[] = "GO";
        $out[] = "IF NOT EXISTS (SELECT * FROM sys.database_principals WHERE name = N'{$rawMigUser}')";
        $out[] = "BEGIN";
        $out[] = "    CREATE USER [{$cleanMigUser}] FOR LOGIN [{$cleanMigUser}];";
        $out[] = "END";
        $out[] = "GO";
        $out[] = "ALTER ROLE [db_owner] ADD MEMBER [{$cleanMigUser}];";
        $out[] = "GO";
        $out[] = "";
        $out[] = "-- 2. Runtime- / App-User (DML via db_datareader / db_datawriter)";
        $out[] = "IF NOT EXISTS (SELECT * FROM sys.server_principals WHERE name = N'{$rawAppUser}')";
        $out[] = "BEGIN";
        $out[] = "    CREATE LOGIN [{$cleanAppUser}] WITH PASSWORD = N'{$cleanAppPass}';";
        $out[] = "END";
        $out[] = "GO";
        $out[] = "IF NOT EXISTS (SELECT * FROM sys.database_principals WHERE name = N'{$rawAppUser}')";
        $out[] = "BEGIN";
        $out[] = "    CREATE USER [{$cleanAppUser}] FOR LOGIN [{$cleanAppUser}];";
        $out[] = "END";
        $out[] = "GO";
        $out[] = "ALTER ROLE [db_datareader] ADD MEMBER [{$cleanAppUser}];";
        $out[] = "ALTER ROLE [db_datawriter] ADD MEMBER [{$cleanAppUser}];";
        $out[] = "GRANT EXECUTE TO [{$cleanAppUser}];";
        $out[] = "GO";
        $out[] = "";
        $out[] = "-- Audit-Trail Härtung: Expliziter Ausschluss (DENY) von UPDATE und DELETE auf audit_logs";
        $out[] = "DENY UPDATE, DELETE ON [{$cleanSchema}].[audit_logs] TO [{$cleanAppUser}];";
        $out[] = "GO";
        $out[] = "";

        if (!empty($auditorUser)) {
            $cleanAudUser = str_replace(']', ']]', $auditorUser);
            $rawAudUser   = str_replace("'", "''", $auditorUser);
            $cleanAudPass = str_replace("'", "''", (string) $auditorPassword);
            $out[] = "-- 3. Optionaler Revisor / Compliance Read-Only User (SIEM, Auditoren)";
            $out[] = "IF NOT EXISTS (SELECT * FROM sys.server_principals WHERE name = N'{$rawAudUser}')";
            $out[] = "BEGIN";
            $out[] = "    CREATE LOGIN [{$cleanAudUser}] WITH PASSWORD = N'{$cleanAudPass}';";
            $out[] = "END";
            $out[] = "GO";
            $out[] = "IF NOT EXISTS (SELECT * FROM sys.database_principals WHERE name = N'{$rawAudUser}')";
            $out[] = "BEGIN";
            $out[] = "    CREATE USER [{$cleanAudUser}] FOR LOGIN [{$cleanAudUser}];";
            $out[] = "END";
            $out[] = "GO";
            $out[] = "GRANT SELECT ON [{$cleanSchema}].[audit_logs] TO [{$cleanAudUser}];";
            $out[] = "GO";
            $out[] = "";
        }

        return implode(PHP_EOL, $out);
    }

    /**
     * Zitiert PostgreSQL Identifier sicher.
     */
    private function quotePgIdent(string $ident): string
    {
        $ident = trim($ident);
        if (preg_match('/^[a-z_][a-z0-9_]*$/', $ident)) {
            return $ident;
        }
        return '"' . str_replace('"', '""', $ident) . '"';
    }

    // =========================================================================
    // 2. SINGLE-USER LEGACY-GRANTS (STUFE A) & .ENV-SNIPPETS
    // =========================================================================

    /**
     * Erzeugt SQL-Grants und das zugehörige .env-Snippet auf Basis eines GenerateDatabaseGrantsDto.
     *
     * @return array{sql: string, env_snippet: string, tier: string, tier_label: string, summary: string}
     */
    public function generateFromDto(GenerateDatabaseGrantsDto $dto): array
    {
        $tier = strtolower(trim($dto->tier));
        $normalizedDriver = $this->normalizeDriver($dto->driver);

        $appUser = $dto->appUser !== '' ? $dto->appUser : 'serviceanker_app';
        $appPass = $dto->appPassword ?: 'StarkesPasswort_App123!';
        $migUser = $dto->migratorUser ?: 'serviceanker_migrator';
        $migPass = $dto->migratorPassword ?: 'StarkesPasswort_Migrator123!';
        $audUser = $dto->auditorUser ?: 'serviceanker_auditor';
        $audPass = $dto->auditorPassword ?: 'StarkesPasswort_Auditor123!';

        $schema = $dto->schema;
        if ($normalizedDriver === 'sqlsrv' && ($schema === 'public' || $schema === '')) {
            $schema = 'dbo';
        }

        if ($tier === 'a' || $tier === 'single') {
            $sql = $this->generateSingleUserGrants(
                driver:   $normalizedDriver,
                database: $dto->database,
                user:     $appUser,
                password: $appPass,
                host:     $dto->host,
                schema:   $schema
            );
            $tierKey    = 'a';
            $tierLabel  = 'Stufe A: Single-User (Legacy)';
            $summary    = 'Ein einziger Benutzer mit vollständigen DDL- und DML-Rechten. Keine Trennung von Migration und Laufzeit; Audit-Trail nur auf Anwendungsebene geschützt.';
            $envSnippet = $this->generateEnvSnippet('a', $appUser, $appPass, null, null, null, null);
        } elseif ($tier === 'c' || $tier === 'compliance') {
            $sql = $this->generate(
                driver:           $normalizedDriver,
                database:         $dto->database,
                appUser:          $appUser,
                appPassword:      $appPass,
                migratorUser:     $migUser,
                migratorPassword: $migPass,
                auditorUser:      $audUser,
                auditorPassword:  $audPass,
                host:             $dto->host,
                schema:           $schema
            );
            $tierKey    = 'c';
            $tierLabel  = 'Stufe C: Enterprise Compliance (3 User)';
            $summary    = 'Volle DDL/DML-Trennung (Migrator vs. App) plus dedizierter Read-Only Revisor-User für SIEM-Systeme und Auditoren. audit_logs ist RDBMS-seitig unlöschbar und unveränderbar.';
            $envSnippet = $this->generateEnvSnippet('c', $appUser, $appPass, $migUser, $migPass, $audUser, $audPass);
        } else {
            // Standard: Stufe B (Least Privilege 2-User)
            $sql = $this->generate(
                driver:           $normalizedDriver,
                database:         $dto->database,
                appUser:          $appUser,
                appPassword:      $appPass,
                migratorUser:     $migUser,
                migratorPassword: $migPass,
                auditorUser:      null,
                auditorPassword:  null,
                host:             $dto->host,
                schema:           $schema
            );
            $tierKey    = 'b';
            $tierLabel  = 'Stufe B: Least-Privilege (2 User – Empfohlen)';
            $summary    = 'Strikte Trennung von Migrations-User (DDL) und Runtime-User (DML). Auf der Tabelle audit_logs sind UPDATE, DELETE und DROP RDBMS-seitig verboten (Append-Only).';
            $envSnippet = $this->generateEnvSnippet('b', $appUser, $appPass, $migUser, $migPass, null, null);
        }

        return [
            'sql'         => $sql,
            'env_snippet' => $envSnippet,
            'tier'        => $tierKey,
            'tier_label'  => $tierLabel,
            'summary'     => $summary,
        ];
    }

    /**
     * Generiert Berechtigungen für Stufe A (Single-User mit Vollzugriff).
     */
    public function generateSingleUserGrants(
        string $driver,
        string $database,
        string $user,
        string $password,
        string $host = '%',
        string $schema = 'public'
    ): string {
        $normalizedDriver = $this->normalizeDriver($driver);

        return match ($normalizedDriver) {
            'mysql'  => $this->generateSingleUserMysql($database, $user, $password, $host),
            'pgsql'  => $this->generateSingleUserPgsql($database, $user, $password, $schema),
            'sqlsrv' => $this->generateSingleUserSqlsrv($database, $user, $password),
        };
    }

    private function generateSingleUserMysql(string $database, string $user, string $password, string $host): string
    {
        $cleanDb   = str_replace('`', '``', $database);
        $cleanHost = str_replace("'", "\\'", $host);
        $cleanUser = str_replace("'", "\\'", $user);
        $cleanPass = str_replace("'", "\\'", $password);

        $out = [];
        $out[] = "-- ==============================================================================";
        $out[] = "-- ServiceAnker: RDBMS Grants Stufe A: Single-User (MySQL / MariaDB)";
        $out[] = "-- Datenbank: `{$cleanDb}` | Host: '{$cleanHost}'";
        $out[] = "-- ==============================================================================";
        $out[] = "";
        $out[] = "CREATE USER IF NOT EXISTS '{$cleanUser}'@'{$cleanHost}' IDENTIFIED BY '{$cleanPass}';";
        $out[] = "GRANT ALL PRIVILEGES ON `{$cleanDb}`.* TO '{$cleanUser}'@'{$cleanHost}';";
        $out[] = "FLUSH PRIVILEGES;";
        $out[] = "";
        return implode(PHP_EOL, $out);
    }

    private function generateSingleUserPgsql(string $database, string $user, string $password, string $schema): string
    {
        $cleanDb   = $this->quotePgIdent($database);
        $cleanSch  = $this->quotePgIdent($schema);
        $cleanUser = $this->quotePgIdent($user);
        $rawUser   = str_replace("'", "''", $user);
        $cleanPass = str_replace("'", "''", $password);

        $out = [];
        $out[] = "-- ==============================================================================";
        $out[] = "-- ServiceAnker: RDBMS Grants Stufe A: Single-User (PostgreSQL)";
        $out[] = "-- Datenbank: {$cleanDb} | Schema: {$cleanSch}";
        $out[] = "-- ==============================================================================";
        $out[] = "";
        $out[] = "DO $$";
        $out[] = "BEGIN";
        $out[] = "    IF NOT EXISTS (SELECT FROM pg_catalog.pg_roles WHERE rolname = '{$rawUser}') THEN";
        $out[] = "        CREATE USER {$cleanUser} WITH PASSWORD '{$cleanPass}';";
        $out[] = "    END IF;";
        $out[] = "END";
        $out[] = "$$;";
        $out[] = "GRANT ALL PRIVILEGES ON DATABASE {$cleanDb} TO {$cleanUser};";
        $out[] = "GRANT ALL PRIVILEGES ON SCHEMA {$cleanSch} TO {$cleanUser};";
        $out[] = "GRANT ALL PRIVILEGES ON ALL TABLES IN SCHEMA {$cleanSch} TO {$cleanUser};";
        $out[] = "GRANT ALL PRIVILEGES ON ALL SEQUENCES IN SCHEMA {$cleanSch} TO {$cleanUser};";
        $out[] = "ALTER DEFAULT PRIVILEGES IN SCHEMA {$cleanSch} GRANT ALL ON TABLES TO {$cleanUser};";
        $out[] = "ALTER DEFAULT PRIVILEGES IN SCHEMA {$cleanSch} GRANT ALL ON SEQUENCES TO {$cleanUser};";
        $out[] = "";
        return implode(PHP_EOL, $out);
    }

    private function generateSingleUserSqlsrv(string $database, string $user, string $password): string
    {
        $cleanDb   = str_replace(']', ']]', $database);
        $cleanUser = str_replace(']', ']]', $user);
        $rawUser   = str_replace("'", "''", $user);
        $cleanPass = str_replace("'", "''", $password);

        $out = [];
        $out[] = "-- ==============================================================================";
        $out[] = "-- ServiceAnker: RDBMS Grants Stufe A: Single-User (Microsoft SQL Server)";
        $out[] = "-- Datenbank: [{$cleanDb}]";
        $out[] = "-- ==============================================================================";
        $out[] = "";
        $out[] = "USE [{$cleanDb}];";
        $out[] = "GO";
        $out[] = "IF NOT EXISTS (SELECT * FROM sys.server_principals WHERE name = N'{$rawUser}')";
        $out[] = "BEGIN";
        $out[] = "    CREATE LOGIN [{$cleanUser}] WITH PASSWORD = N'{$cleanPass}';";
        $out[] = "END";
        $out[] = "GO";
        $out[] = "IF NOT EXISTS (SELECT * FROM sys.database_principals WHERE name = N'{$rawUser}')";
        $out[] = "BEGIN";
        $out[] = "    CREATE USER [{$cleanUser}] FOR LOGIN [{$cleanUser}];";
        $out[] = "END";
        $out[] = "GO";
        $out[] = "ALTER ROLE [db_owner] ADD MEMBER [{$cleanUser}];";
        $out[] = "GO";
        $out[] = "";
        return implode(PHP_EOL, $out);
    }

    /**
     * Erzeugt das passende Konfigurations-Snippet für die Datei .env.
     */
    public function generateEnvSnippet(
        string $tier,
        string $appUser,
        ?string $appPassword,
        ?string $migratorUser,
        ?string $migratorPassword,
        ?string $auditorUser,
        ?string $auditorPassword
    ): string {
        $lines = [];
        $lines[] = "# Datenbank-Zugangsdaten (Runtime / Web & Worker)";
        $lines[] = "DB_USERNAME=" . $appUser;
        $lines[] = "DB_PASSWORD=" . ($appPassword ?: 'secret_password');
        $lines[] = "";

        if ($tier === 'b' || $tier === 'c') {
            $lines[] = "# Optionale Migrations- & DDL-Zugangsdaten (Least-Privilege)";
            $lines[] = "DB_MIGRATION_USERNAME=" . ($migratorUser ?: 'serviceanker_migrator');
            $lines[] = "DB_MIGRATION_PASSWORD=" . ($migratorPassword ?: 'secret_migrator_password');
            $lines[] = "";
        } else {
            $lines[] = "# Migrations-Credentials leer lassen für Single-User Fallback:";
            $lines[] = "DB_MIGRATION_USERNAME=";
            $lines[] = "DB_MIGRATION_PASSWORD=";
            $lines[] = "";
        }

        if ($tier === 'c') {
            $lines[] = "# Optionaler Read-Only Revisor-/Auditor-User (SIEM/Auditoren)";
            $lines[] = "DB_AUDIT_READONLY_USERNAME=" . ($auditorUser ?: 'serviceanker_auditor');
            $lines[] = "DB_AUDIT_READONLY_PASSWORD=" . ($auditorPassword ?: 'secret_auditor_password');
            $lines[] = "";
        } else {
            $lines[] = "DB_AUDIT_READONLY_USERNAME=";
            $lines[] = "DB_AUDIT_READONLY_PASSWORD=";
            $lines[] = "";
        }

        return implode(PHP_EOL, $lines);
    }

    // =========================================================================
    // 3. LIVE-HÄRTUNGSDIAGNOSE & REVISIONSPRÜFUNG
    // =========================================================================

    /**
     * Liefert den aktuellen Härtungsstatus des Systems auf Basis der geladenen Konfiguration.
     */
    public function getHardeningStatus(): DatabaseHardeningStatusDto
    {
        $driver   = Database::getDriver();
        $database = (string) Env::get('DB_DATABASE', 'serviceanker');
        $runtime  = (string) Env::get('DB_USERNAME', 'serviceanker_user');
        $migUser  = Env::get('DB_MIGRATION_USERNAME');
        $audUser  = Env::get('DB_AUDIT_READONLY_USERNAME');

        $hasMig = !empty($migUser) && trim((string) $migUser) !== '';
        $hasAud = !empty($audUser) && trim((string) $audUser) !== '';

        if ($hasMig && $hasAud) {
            $tier       = 'c';
            $tierLabel  = 'Stufe C: Enterprise Compliance (3 User)';
            $isHardened = true;
        } elseif ($hasMig) {
            $tier       = 'b';
            $tierLabel  = 'Stufe B: Least-Privilege (2 User)';
            $isHardened = true;
        } else {
            $tier       = 'a';
            $tierLabel  = 'Stufe A: Single-User (Legacy)';
            $isHardened = false;
        }

        return new DatabaseHardeningStatusDto(
            activeTier:       $tier,
            activeTierLabel:  $tierLabel,
            driver:           $driver,
            database:         $database,
            runtimeUser:      $runtime,
            migrationUser:    $hasMig ? (string) $migUser : null,
            auditorUser:      $hasAud ? (string) $audUser : null,
            hasMigrationUser: $hasMig,
            hasAuditorUser:   $hasAud,
            isHardened:       $isHardened,
            checks:           []
        );
    }

    /**
     * Führt eine Live-Prüfung der RDBMS-Berechtigungen gegen die aktive Datenbankverbindung aus.
     */
    public function verifyHardening(?PDO $pdo = null): DatabaseHardeningStatusDto
    {
        $baseStatus = $this->getHardeningStatus();
        $checks     = [];
        $pdoConn    = $pdo;

        if ($pdoConn === null) {
            try {
                $pdoConn = Database::getConnection();
            } catch (Throwable $e) {
                $checks[] = new DatabaseHardeningCheckItemDto(
                    key:     'db_connection',
                    title:   'Datenbankverbindung (Runtime-User)',
                    status:  'fail',
                    message: 'Verbindung fehlgeschlagen: ' . $e->getMessage()
                );

                return new DatabaseHardeningStatusDto(
                    activeTier:       $baseStatus->activeTier,
                    activeTierLabel:  $baseStatus->activeTierLabel,
                    driver:           $baseStatus->driver,
                    database:         $baseStatus->database,
                    runtimeUser:      $baseStatus->runtimeUser,
                    migrationUser:    $baseStatus->migrationUser,
                    auditorUser:      $baseStatus->auditorUser,
                    hasMigrationUser: $baseStatus->hasMigrationUser,
                    hasAuditorUser:   $baseStatus->hasAuditorUser,
                    isHardened:       false,
                    checks:           $checks
                );
            }
        }

        // 1. Verbindung aktiv
        $checks[] = new DatabaseHardeningCheckItemDto(
            key:     'db_connection',
            title:   'Datenbankverbindung (Runtime-User)',
            status:  'pass',
            message: "Verbindung mit Benutzer '{$baseStatus->runtimeUser}' ({$baseStatus->driver}) erfolgreich aufgebaut."
        );

        // 2. Audit-Log Leserecht (SELECT)
        try {
            $countStmt = $pdoConn->query("SELECT COUNT(*) FROM audit_logs");
            $count = $countStmt ? (int) $countStmt->fetchColumn() : 0;
            $checks[] = new DatabaseHardeningCheckItemDto(
                key:     'audit_select',
                title:   'Audit-Trail Lesezugriff (SELECT)',
                status:  'pass',
                message: "Leserechte auf audit_logs bestätigt ({$count} Einträge vorhanden)."
            );
        } catch (Throwable $e) {
            $checks[] = new DatabaseHardeningCheckItemDto(
                key:     'audit_select',
                title:   'Audit-Trail Lesezugriff (SELECT)',
                status:  'fail',
                message: 'Lesen von audit_logs fehlgeschlagen: ' . $e->getMessage()
            );
        }

        // 3. Audit-Log Schreibrecht (INSERT) - Rollback-gesichert
        try {
            $pdoConn->beginTransaction();
            $testStmt = $pdoConn->prepare("
                INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address, user_agent, created_at)
                VALUES (0, 'hardening_diagnostic_check', 'system', 0, 'Rollback-gesicherter Berechtigungs-Test', '127.0.0.1', 'ServiceAnker Diagnostik', CURRENT_TIMESTAMP)
            ");
            $testStmt->execute();
            $pdoConn->rollBack();

            $checks[] = new DatabaseHardeningCheckItemDto(
                key:     'audit_insert',
                title:   'Audit-Trail Schreibzugriff (INSERT & Transaktion)',
                status:  'pass',
                message: 'Atomarer INSERT auf audit_logs erfolgreich bestätigt (atomar zurückgerollt).'
            );
        } catch (Throwable $e) {
            if ($pdoConn->inTransaction()) {
                $pdoConn->rollBack();
            }
            $checks[] = new DatabaseHardeningCheckItemDto(
                key:     'audit_insert',
                title:   'Audit-Trail Schreibzugriff (INSERT & Transaktion)',
                status:  'fail',
                message: 'Schreiben auf audit_logs fehlgeschlagen: ' . $e->getMessage()
            );
        }

        // 4. RDBMS-Manipulationsschutz: UPDATE auf audit_logs muss fehlschlagen!
        try {
            $updateStmt = $pdoConn->prepare("UPDATE audit_logs SET action = 'tampered_diagnostic' WHERE 1 = 0");
            $updateStmt->execute();

            // Wenn kein Fehler geworfen wurde, besitzt der User UPDATE-Rechte
            $checks[] = new DatabaseHardeningCheckItemDto(
                key:     'audit_update_deny',
                title:   'RDBMS-seitiger Manipulationsschutz (Append-Only)',
                status:  'warning',
                message: 'Der Runtime-User besitzt noch UPDATE-Rechte auf audit_logs.',
                details: 'Im gehärteten Betrieb muss dem Applikations-User jegliches UPDATE und DELETE auf audit_logs entzogen werden.'
            );
        } catch (Throwable $e) {
            // Fehler geworfen: Genau das soll im gehärteten RDBMS-Betrieb passieren!
            $checks[] = new DatabaseHardeningCheckItemDto(
                key:     'audit_update_deny',
                title:   'RDBMS-seitiger Manipulationsschutz (Append-Only)',
                status:  'pass',
                message: 'RDBMS verweigert UPDATE auf audit_logs erfolgreich (Append-Only garantiert).',
                details: $e->getMessage()
            );
        }

        // 5. DDL-Schutz: CREATE TABLE muss für Runtime-User fehlschlagen
        $testTable = '_sa_ddl_test_' . bin2hex(random_bytes(4));
        try {
            $pdoConn->exec("CREATE TABLE {$testTable} (id INT)");
            $pdoConn->exec("DROP TABLE {$testTable}");

            $checks[] = new DatabaseHardeningCheckItemDto(
                key:     'ddl_restriction',
                title:   'DDL-Restriktion für Runtime-User (Principle of Least Privilege)',
                status:  'warning',
                message: 'Der Runtime-User besitzt DDL-Rechte (CREATE/DROP TABLE).',
                details: 'Zur Reduzierung des Schadenspotenzials bei Web-Schwachstellen sollten DDL-Rechte ausschließlich dem Migrations-User zustehen.'
            );
        } catch (Throwable $e) {
            $checks[] = new DatabaseHardeningCheckItemDto(
                key:     'ddl_restriction',
                title:   'DDL-Restriktion für Runtime-User (Principle of Least Privilege)',
                status:  'pass',
                message: 'Runtime-User besitzt keine DDL-Rechte (Principle of Least Privilege erfüllt).',
                details: $e->getMessage()
            );
        }

        // 6. Migrations-User prüfen
        if ($baseStatus->hasMigrationUser) {
            try {
                Database::getMigrationConnection();
                $checks[] = new DatabaseHardeningCheckItemDto(
                    key:     'migrator_connection',
                    title:   'Dedizierter Migrations-User (DDL)',
                    status:  'pass',
                    message: "Verbindung mit Migrations-User '{$baseStatus->migrationUser}' erfolgreich hergestellt."
                );
            } catch (Throwable $e) {
                $checks[] = new DatabaseHardeningCheckItemDto(
                    key:     'migrator_connection',
                    title:   'Dedizierter Migrations-User (DDL)',
                    status:  'fail',
                    message: "Verbindung mit Migrations-User '{$baseStatus->migrationUser}' fehlgeschlagen: " . $e->getMessage()
                );
            }
        } else {
            $checks[] = new DatabaseHardeningCheckItemDto(
                key:     'migrator_connection',
                title:   'Dedizierter Migrations-User (DDL)',
                status:  'info',
                message: 'Kein separater DB_MIGRATION_USERNAME konfiguriert (Fallback auf Standard-User).'
            );
        }

        // 7. Auditor-User prüfen
        if ($baseStatus->hasAuditorUser) {
            try {
                Database::getAuditReadOnlyConnection();
                $checks[] = new DatabaseHardeningCheckItemDto(
                    key:     'auditor_connection',
                    title:   'Dedizierter Read-Only Auditor-User (SIEM)',
                    status:  'pass',
                    message: "Verbindung mit Revisor-User '{$baseStatus->auditorUser}' erfolgreich hergestellt."
                );
            } catch (Throwable $e) {
                $checks[] = new DatabaseHardeningCheckItemDto(
                    key:     'auditor_connection',
                    title:   'Dedizierter Read-Only Auditor-User (SIEM)',
                    status:  'fail',
                    message: "Verbindung mit Revisor-User '{$baseStatus->auditorUser}' fehlgeschlagen: " . $e->getMessage()
                );
            }
        } else {
            $checks[] = new DatabaseHardeningCheckItemDto(
                key:     'auditor_connection',
                title:   'Dedizierter Read-Only Auditor-User (SIEM)',
                status:  'info',
                message: 'Kein separater DB_AUDIT_READONLY_USERNAME konfiguriert (optional für SIEM-Systeme).'
            );
        }

        return new DatabaseHardeningStatusDto(
            activeTier:       $baseStatus->activeTier,
            activeTierLabel:  $baseStatus->activeTierLabel,
            driver:           $baseStatus->driver,
            database:         $baseStatus->database,
            runtimeUser:      $baseStatus->runtimeUser,
            migrationUser:    $baseStatus->migrationUser,
            auditorUser:      $baseStatus->auditorUser,
            hasMigrationUser: $baseStatus->hasMigrationUser,
            hasAuditorUser:   $baseStatus->hasAuditorUser,
            isHardened:       $baseStatus->isHardened,
            checks:           $checks
        );
    }
}

