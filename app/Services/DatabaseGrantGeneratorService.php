<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Env;
use App\DTOs\Database\DatabaseHardeningCheckItemDto;
use App\DTOs\Database\DatabaseHardeningStatusDto;
use App\DTOs\Database\GenerateDatabaseGrantsDto;
use App\Enums\DeploymentEnvironment;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Service zur Generierung von RDBMS-Berechtigungsskripten (Grants)
 * für das 3-User-Rollenmodell (Principle of Least Privilege & Audit-Härtung gemäß F-030)
 * sowie umgebungsspezifischer Bereitstellungsanleitungen (F-064).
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
        string $schema = 'public',
        ?DeploymentEnvironment $environment = null
    ): string {
        $normalizedDriver = $this->normalizeDriver($driver);

        return match ($normalizedDriver) {
            'mysql'  => $this->generateMysql($database, $appUser, $appPassword, $migratorUser, $migratorPassword, $auditorUser, $auditorPassword, $host, $environment),
            'pgsql'  => $this->generatePgsql($database, $appUser, $appPassword, $migratorUser, $migratorPassword, $auditorUser, $auditorPassword, $schema, $environment),
            'sqlsrv' => $this->generateSqlsrv($database, $appUser, $appPassword, $migratorUser, $migratorPassword, $auditorUser, $auditorPassword, $schema, $environment),
        };
    }

    public function detectEnvironment(?string $serverSoftware = null): DeploymentEnvironment
    {
        return DeploymentEnvironment::detectCurrent(serverSoftwareOverride: $serverSoftware);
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
        string $host = '%',
        ?DeploymentEnvironment $environment = null
    ): string {
        $cleanDb       = $this->escapeMysqlIdent($database);
        $cleanDbSql    = $this->escapeMysqlString(trim($database));
        $cleanHost     = $this->escapeMysqlString($host);
        $cleanMigUser  = $this->escapeMysqlString($migratorUser);
        $cleanMigPass  = $this->escapeMysqlString($migratorPassword);
        $cleanAppUser  = $this->escapeMysqlString($appUser);
        $cleanAppPass  = $this->escapeMysqlString($appPassword);

        $out = [];
        $out[] = "-- ==============================================================================";
        $out[] = "-- ServiceAnker: RDBMS Least-Privilege & Audit-Hardening Grants (MySQL / MariaDB)";
        $out[] = "-- Datenbank: `{$cleanDb}` | Host: '{$cleanHost}'";
        $out[] = "-- (Principle of Least Privilege & RDBMS Audit-Trail Härtung)";
        foreach ($this->buildSqlEnvironmentHeaderLines($environment, 'mysql', $database) as $hintLine) {
            $out[] = $hintLine;
        }
        $out[] = "-- ==============================================================================";
        $out[] = "";
        $out[] = "CREATE DATABASE IF NOT EXISTS `{$cleanDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;";
        $out[] = "USE `{$cleanDb}`;";
        $out[] = "";
        $out[] = "-- 1. Migration-User (volles Schema- und DDL/DML-Recht für bin/migrate.php)";
        $out[] = "CREATE USER IF NOT EXISTS '{$cleanMigUser}'@'{$cleanHost}' IDENTIFIED BY '{$cleanMigPass}';";
        if (!$this->isPlaceholderPassword($migratorPassword)) {
            $out[] = "ALTER USER '{$cleanMigUser}'@'{$cleanHost}' IDENTIFIED BY '{$cleanMigPass}';";
        }
        $out[] = "GRANT ALL PRIVILEGES ON `{$cleanDb}`.* TO '{$cleanMigUser}'@'{$cleanHost}' WITH GRANT OPTION;";
        $out[] = "";
        $out[] = "-- 2. Runtime- / App-User (Least Privilege DML für Web & Worker)";
        $out[] = "CREATE USER IF NOT EXISTS '{$cleanAppUser}'@'{$cleanHost}' IDENTIFIED BY '{$cleanAppPass}';";
        if (!$this->isPlaceholderPassword($appPassword)) {
            $out[] = "ALTER USER '{$cleanAppUser}'@'{$cleanHost}' IDENTIFIED BY '{$cleanAppPass}';";
        }
        $out[] = "-- Bisherige Breitband-/DDL-Rechte (z. B. Docker MYSQL_USER ALL PRIVILEGES) sauber zurücksetzen";
        $out[] = "REVOKE ALL PRIVILEGES, GRANT OPTION FROM '{$cleanAppUser}'@'{$cleanHost}';";
        $out[] = "-- Basis-DML auf Datenbankebene (SELECT, INSERT, EXECUTE für bestehende & neue Tabellen, OHNE UPDATE/DELETE/DDL)";
        $out[] = "GRANT SELECT, INSERT, EXECUTE ON `{$cleanDb}`.* TO '{$cleanAppUser}'@'{$cleanHost}';";
        $out[] = "";

        $hasAuditor = !empty($auditorUser);
        if ($hasAuditor) {
            $cleanAudUser = $this->escapeMysqlString((string) $auditorUser);
            $cleanAudPass = $this->escapeMysqlString((string) $auditorPassword);
            $out[] = "-- 3. Optionaler Revisor / Compliance Read-Only User (SIEM, Auditoren)";
            $out[] = "CREATE USER IF NOT EXISTS '{$cleanAudUser}'@'{$cleanHost}' IDENTIFIED BY '{$cleanAudPass}';";
            if (!$this->isPlaceholderPassword($auditorPassword)) {
                $out[] = "ALTER USER '{$cleanAudUser}'@'{$cleanHost}' IDENTIFIED BY '{$cleanAudPass}';";
            }
            $out[] = "REVOKE ALL PRIVILEGES, GRANT OPTION FROM '{$cleanAudUser}'@'{$cleanHost}';";
            $out[] = "";
        }

        // MySQL/MariaDB kennt kein DENY und kein REVOKE auf `db`.`table`, wenn Rechte über `db.*` vergeben wurden (Error 1147).
        // Deshalb vergibt eine temporäre Prozedur UPDATE/DELETE gezielt für alle Basistabellen außer `audit_logs`.
        $out[] = "-- Audit-Trail Härtung (MySQL/MariaDB):";
        $out[] = "-- MySQL/MariaDB erlaubt kein REVOKE ... ON `db`.`table` auf ein Datenbank-GRANT (`db.*`) (Fehler 1147).";
        $out[] = "-- Daher werden UPDATE und DELETE gezielt pro Basistabelle außer `audit_logs` vergeben (`audit_logs` bleibt Append-Only).";
        $out[] = "DELIMITER //";
        $out[] = "DROP PROCEDURE IF EXISTS `{$cleanDb}`.`_sa_grant_least_privilege` //";
        $out[] = "CREATE PROCEDURE `{$cleanDb}`.`_sa_grant_least_privilege`()";
        $out[] = "BEGIN";
        $out[] = "    DECLARE v_done INT DEFAULT 0;";
        $out[] = "    DECLARE v_tbl VARCHAR(128);";
        $out[] = "    DECLARE v_db VARCHAR(128) DEFAULT '{$cleanDbSql}';";
        $out[] = "    DECLARE v_app_grantee VARCHAR(512) DEFAULT CONCAT(QUOTE('{$cleanAppUser}'), '@', QUOTE('{$cleanHost}'));";
        if ($hasAuditor) {
            $out[] = "    DECLARE v_aud_grantee VARCHAR(512) DEFAULT CONCAT(QUOTE('{$cleanAudUser}'), '@', QUOTE('{$cleanHost}'));";
            $out[] = "    DECLARE v_audit_exists INT DEFAULT 0;";
        }
        $out[] = "    DECLARE v_granted INT DEFAULT 0;";
        $out[] = "    DECLARE cur CURSOR FOR";
        $out[] = "        SELECT TABLE_NAME";
        $out[] = "        FROM information_schema.TABLES";
        $out[] = "        WHERE TABLE_SCHEMA = v_db";
        $out[] = "          AND TABLE_TYPE = 'BASE TABLE'";
        $out[] = "          AND TABLE_NAME <> 'audit_logs';";
        $out[] = "    DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = 1;";
        $out[] = "";
        $out[] = "    OPEN cur;";
        $out[] = "    grant_loop: LOOP";
        $out[] = "        FETCH cur INTO v_tbl;";
        $out[] = "        IF v_done = 1 THEN";
        $out[] = "            LEAVE grant_loop;";
        $out[] = "        END IF;";
        $out[] = "        SET @sa_grant_sql = CONCAT(";
        $out[] = "            'GRANT UPDATE, DELETE ON `',";
        $out[] = "            REPLACE(v_db, '`', '``'),";
        $out[] = "            '`.`',";
        $out[] = "            REPLACE(v_tbl, '`', '``'),";
        $out[] = "            '` TO ',";
        $out[] = "            v_app_grantee";
        $out[] = "        );";
        $out[] = "        PREPARE sa_grant_stmt FROM @sa_grant_sql;";
        $out[] = "        EXECUTE sa_grant_stmt;";
        $out[] = "        DEALLOCATE PREPARE sa_grant_stmt;";
        $out[] = "        SET v_granted = v_granted + 1;";
        $out[] = "    END LOOP;";
        $out[] = "    CLOSE cur;";
        if ($hasAuditor) {
            $out[] = "";
            $out[] = "    SELECT COUNT(*) INTO v_audit_exists";
            $out[] = "    FROM information_schema.TABLES";
            $out[] = "    WHERE TABLE_SCHEMA = v_db";
            $out[] = "      AND TABLE_NAME = 'audit_logs';";
            $out[] = "    IF v_audit_exists > 0 THEN";
            $out[] = "        SET @sa_aud_sql = CONCAT('GRANT SELECT ON `', REPLACE(v_db, '`', '``'), '`.`audit_logs` TO ', v_aud_grantee);";
            $out[] = "        PREPARE sa_aud_stmt FROM @sa_aud_sql;";
            $out[] = "        EXECUTE sa_aud_stmt;";
            $out[] = "        DEALLOCATE PREPARE sa_aud_stmt;";
            $out[] = "    END IF;";
        }
        $out[] = "";
        $out[] = "    IF v_granted = 0 THEN";
        $out[] = "        SELECT 'Hinweis: Noch keine Fach-Tabellen vorhanden. Nach bin/migrate.php dieses Skript einmalig erneut ausführen.' AS hinweis;";
        $out[] = "    ELSE";
        $out[] = "        SELECT CONCAT('OK: UPDATE/DELETE auf ', v_granted, ' Tabellen vergeben; audit_logs bleibt strikt Append-Only.') AS status;";
        $out[] = "    END IF;";
        $out[] = "END //";
        $out[] = "DELIMITER ;";
        $out[] = "CALL `{$cleanDb}`.`_sa_grant_least_privilege`();";
        $out[] = "DROP PROCEDURE IF EXISTS `{$cleanDb}`.`_sa_grant_least_privilege`;";
        $out[] = "";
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
        string $schema = 'public',
        ?DeploymentEnvironment $environment = null
    ): string {
        $cleanDb       = $this->quotePgIdent($database);
        $cleanSchema   = $this->quotePgIdent($schema);
        $cleanMigUser  = $this->quotePgIdent($migratorUser);
        $cleanMigPass  = str_replace(["'", "\0", "\r", "\n"], ["''", '', '', ''], $migratorPassword);
        $rawMigUser    = str_replace(["'", "\0", "\r", "\n"], ["''", '', '', ''], $migratorUser);
        $cleanAppUser  = $this->quotePgIdent($appUser);
        $cleanAppPass  = str_replace(["'", "\0", "\r", "\n"], ["''", '', '', ''], $appPassword);
        $rawAppUser    = str_replace(["'", "\0", "\r", "\n"], ["''", '', '', ''], $appUser);
        $dollarTag     = $this->buildSafePgDollarTag([
            $database,
            $schema,
            $appUser,
            $appPassword,
            $migratorUser,
            $migratorPassword,
            (string) $auditorUser,
            (string) $auditorPassword,
        ]);

        $out = [];
        $out[] = "-- ==============================================================================";
        $out[] = "-- ServiceAnker: RDBMS Least-Privilege & Audit-Hardening Grants (PostgreSQL)";
        $out[] = "-- Datenbank: {$cleanDb} | Schema: {$cleanSchema}";
        $out[] = "-- (Principle of Least Privilege & RDBMS Audit-Trail Härtung)";
        foreach ($this->buildSqlEnvironmentHeaderLines($environment, 'pgsql', $database) as $hintLine) {
            $out[] = $hintLine;
        }
        $out[] = "-- ==============================================================================";
        $out[] = "";
        $out[] = "-- 1. Migration-User (Schema-Owner / Migrationen via bin/migrate.php)";
        $out[] = "DO {$dollarTag}";
        $out[] = "BEGIN";
        $out[] = "    IF NOT EXISTS (SELECT FROM pg_catalog.pg_roles WHERE rolname = '{$rawMigUser}') THEN";
        $out[] = "        CREATE USER {$cleanMigUser} WITH PASSWORD '{$cleanMigPass}';";
        if (!$this->isPlaceholderPassword($migratorPassword)) {
            $out[] = "    ELSE";
            $out[] = "        ALTER USER {$cleanMigUser} WITH PASSWORD '{$cleanMigPass}';";
        }
        $out[] = "    END IF;";
        $out[] = "END";
        $out[] = "{$dollarTag};";
        $out[] = "GRANT ALL PRIVILEGES ON DATABASE {$cleanDb} TO {$cleanMigUser};";
        $out[] = "GRANT ALL PRIVILEGES ON SCHEMA {$cleanSchema} TO {$cleanMigUser};";
        $out[] = "GRANT ALL PRIVILEGES ON ALL TABLES IN SCHEMA {$cleanSchema} TO {$cleanMigUser};";
        $out[] = "GRANT ALL PRIVILEGES ON ALL SEQUENCES IN SCHEMA {$cleanSchema} TO {$cleanMigUser};";
        $out[] = "ALTER DEFAULT PRIVILEGES IN SCHEMA {$cleanSchema} GRANT ALL ON TABLES TO {$cleanMigUser};";
        $out[] = "ALTER DEFAULT PRIVILEGES IN SCHEMA {$cleanSchema} GRANT ALL ON SEQUENCES TO {$cleanMigUser};";
        $out[] = "";
        $out[] = "-- 2. Runtime- / App-User (Least Privilege DML für Web & Worker)";
        $out[] = "DO {$dollarTag}";
        $out[] = "BEGIN";
        $out[] = "    IF NOT EXISTS (SELECT FROM pg_catalog.pg_roles WHERE rolname = '{$rawAppUser}') THEN";
        $out[] = "        CREATE USER {$cleanAppUser} WITH PASSWORD '{$cleanAppPass}';";
        if (!$this->isPlaceholderPassword($appPassword)) {
            $out[] = "    ELSE";
            $out[] = "        ALTER USER {$cleanAppUser} WITH PASSWORD '{$cleanAppPass}';";
        }
        $out[] = "    END IF;";
        $out[] = "END";
        $out[] = "{$dollarTag};";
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
            $cleanAudPass = str_replace(["'", "\0", "\r", "\n"], ["''", '', '', ''], (string) $auditorPassword);
            $rawAudUser   = str_replace(["'", "\0", "\r", "\n"], ["''", '', '', ''], $auditorUser);
            $out[] = "-- 3. Optionaler Revisor / Compliance Read-Only User (SIEM, Auditoren)";
            $out[] = "DO {$dollarTag}";
            $out[] = "BEGIN";
            $out[] = "    IF NOT EXISTS (SELECT FROM pg_catalog.pg_roles WHERE rolname = '{$rawAudUser}') THEN";
            $out[] = "        CREATE USER {$cleanAudUser} WITH PASSWORD '{$cleanAudPass}';";
            if (!$this->isPlaceholderPassword($auditorPassword)) {
                $out[] = "    ELSE";
                $out[] = "        ALTER USER {$cleanAudUser} WITH PASSWORD '{$cleanAudPass}';";
            }
            $out[] = "    END IF;";
            $out[] = "END";
            $out[] = "{$dollarTag};";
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
        string $schema = 'dbo',
        ?DeploymentEnvironment $environment = null
    ): string {
        $cleanDb       = $this->escapeSqlsrvIdent($database);
        $cleanSchema   = $this->escapeSqlsrvIdent($schema === '' ? 'dbo' : $schema);
        $cleanMigUser  = $this->escapeSqlsrvIdent($migratorUser);
        $rawMigUser    = $this->escapeSqlsrvString($migratorUser);
        $cleanMigPass  = $this->escapeSqlsrvString($migratorPassword);
        $cleanAppUser  = $this->escapeSqlsrvIdent($appUser);
        $rawAppUser    = $this->escapeSqlsrvString($appUser);
        $cleanAppPass  = $this->escapeSqlsrvString($appPassword);

        $out = [];
        $out[] = "-- ==============================================================================";
        $out[] = "-- ServiceAnker: RDBMS Least-Privilege & Audit-Hardening Grants (Microsoft SQL Server)";
        $out[] = "-- Datenbank: [{$cleanDb}] | Schema: [{$cleanSchema}]";
        $out[] = "-- (Principle of Least Privilege & RDBMS Audit-Trail Härtung)";
        foreach ($this->buildSqlEnvironmentHeaderLines($environment, 'sqlsrv', $database) as $hintLine) {
            $out[] = $hintLine;
        }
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
        if (!$this->isPlaceholderPassword($migratorPassword)) {
            $out[] = "ELSE";
            $out[] = "BEGIN";
            $out[] = "    ALTER LOGIN [{$cleanMigUser}] WITH PASSWORD = N'{$cleanMigPass}';";
            $out[] = "END";
        }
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
        if (!$this->isPlaceholderPassword($appPassword)) {
            $out[] = "ELSE";
            $out[] = "BEGIN";
            $out[] = "    ALTER LOGIN [{$cleanAppUser}] WITH PASSWORD = N'{$cleanAppPass}';";
            $out[] = "END";
        }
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
            $cleanAudUser = $this->escapeSqlsrvIdent($auditorUser);
            $rawAudUser   = $this->escapeSqlsrvString($auditorUser);
            $cleanAudPass = $this->escapeSqlsrvString((string) $auditorPassword);
            $out[] = "-- 3. Optionaler Revisor / Compliance Read-Only User (SIEM, Auditoren)";
            $out[] = "IF NOT EXISTS (SELECT * FROM sys.server_principals WHERE name = N'{$rawAudUser}')";
            $out[] = "BEGIN";
            $out[] = "    CREATE LOGIN [{$cleanAudUser}] WITH PASSWORD = N'{$cleanAudPass}';";
            $out[] = "END";
            if (!$this->isPlaceholderPassword($auditorPassword)) {
                $out[] = "ELSE";
                $out[] = "BEGIN";
                $out[] = "    ALTER LOGIN [{$cleanAudUser}] WITH PASSWORD = N'{$cleanAudPass}';";
                $out[] = "END";
            }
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

    private function escapeMysqlString(string $value): string
    {
        // SA-L01: Standard-SQL-Verdopplung (' -> '') plus Backslash-Escaping (\ -> \\), damit weder Standard-MySQL noch NO_BACKSLASH_ESCAPES aus dem Literal ausbrechen können
        $sanitized = str_replace(["\0", "\r", "\n"], '', $value);
        return str_replace(['\\', "'"], ['\\\\', "''"], $sanitized);
    }

    private function escapeMysqlIdent(string $ident): string
    {
        $sanitized = str_replace(["\0", "\r", "\n"], '', trim($ident));
        return str_replace('`', '``', $sanitized);
    }

    private function formatEnvValue(string $value): string
    {
        $sanitized = str_replace(["\0", "\r", "\n"], '', $value);
        if ($sanitized !== '' && !preg_match('/[\s#"\'$=\\\\]/', $sanitized)) {
            return $sanitized;
        }
        return '"' . strtr($sanitized, ['\\' => '\\\\', '"' => '\\"', '$' => '\\$']) . '"';
    }

    /**
     * Zitiert PostgreSQL Identifier sicher.
     */
    private function quotePgIdent(string $ident): string
    {
        $ident = trim(str_replace(["\0", "\r", "\n"], '', $ident));
        if (preg_match('/^[a-z_][a-z0-9_]*$/', $ident)) {
            return $ident;
        }
        return '"' . str_replace('"', '""', $ident) . '"';
    }

    /**
     * Erzeugt ein kollisionsfreies PostgreSQL Dollar-Quote-Tag ($sa_...$), das in keinem übergebenen Wert vorkommt.
     *
     * @param list<string> $values
     */
    private function buildSafePgDollarTag(array $values): string
    {
        $haystack = implode("\n", $values);
        $candidate = '$sa_grant$';
        $counter = 0;
        while (str_contains($haystack, $candidate)) {
            $counter++;
            $candidate = '$sa_grant_' . $counter . '$';
        }
        return $candidate;
    }

    private function escapeSqlsrvIdent(string $ident): string
    {
        $sanitized = preg_replace('/^\s*GO\b.*$/im', '', str_replace(["\0", "\r", "\n", '--', '/*', '*/'], '', trim($ident))) ?? '';
        return str_replace(']', ']]', $sanitized);
    }

    private function escapeSqlsrvString(string $value): string
    {
        $sanitized = str_replace(["\0", "\r", "\n"], '', $value);
        return str_replace("'", "''", $sanitized);
    }

    // =========================================================================
    // 2. SINGLE-USER LEGACY-GRANTS (STUFE A) & .ENV-SNIPPETS
    // =========================================================================

    /**
     * Erzeugt SQL-Grants, das zugehörige .env-Snippet sowie umgebungsspezifische Anleitungen.
     *
     * @return array{sql: string, env_snippet: string, tier: string, tier_label: string, summary: string, environment: string, environment_label: string, detected_environment: string, instructions: array<string, array{key: string, label: string, full_label: string, is_docker: bool, warnings: list<string>, steps: list<array{title: string, description: string, command: ?string, alt_label: ?string, alt_command: ?string}>}>}
     */
    public function generateFromDto(GenerateDatabaseGrantsDto $dto, ?string $serverSoftware = null): array
    {
        $tier = strtolower(trim($dto->tier));
        $normalizedDriver = $this->normalizeDriver($dto->driver);
        $detectedEnv = $this->detectEnvironment($serverSoftware);
        $targetEnv = DeploymentEnvironment::fromString($dto->environment) ?? $detectedEnv;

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
                driver:      $normalizedDriver,
                database:    $dto->database,
                user:        $appUser,
                password:    $appPass,
                host:        $dto->host,
                schema:      $schema,
                environment: $targetEnv
            );
            $tierKey    = 'a';
            $tierLabel  = 'Stufe A: Single-User (Legacy)';
            $summary    = 'Ein einziger Benutzer mit vollständigen DDL- und DML-Rechten. Keine Trennung von Migration und Laufzeit; Audit-Trail nur auf Anwendungsebene geschützt.';
            $envSnippet = $this->generateEnvSnippet('a', $appUser, $appPass, null, null, null, null, $targetEnv);
            $hasPlaceholderPass = ($dto->appPassword === null || $dto->appPassword === '');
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
                schema:           $schema,
                environment:      $targetEnv
            );
            $tierKey    = 'c';
            $tierLabel  = 'Stufe C: Enterprise Compliance (3 User)';
            $summary    = 'Volle DDL/DML-Trennung (Migrator vs. App) plus dedizierter Read-Only Revisor-User für SIEM-Systeme und Auditoren. audit_logs ist RDBMS-seitig unlöschbar und unveränderbar.';
            $envSnippet = $this->generateEnvSnippet('c', $appUser, $appPass, $migUser, $migPass, $audUser, $audPass, $targetEnv);
            $hasPlaceholderPass = ($dto->appPassword === null || $dto->appPassword === '')
                || ($dto->migratorPassword === null || $dto->migratorPassword === '')
                || ($dto->auditorPassword === null || $dto->auditorPassword === '');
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
                schema:           $schema,
                environment:      $targetEnv
            );
            $tierKey    = 'b';
            $tierLabel  = 'Stufe B: Least-Privilege (2 User – Empfohlen)';
            $summary    = 'Strikte Trennung von Migrations-User (DDL) und Runtime-User (DML). Auf der Tabelle audit_logs sind UPDATE, DELETE und DROP RDBMS-seitig verboten (Append-Only).';
            $envSnippet = $this->generateEnvSnippet('b', $appUser, $appPass, $migUser, $migPass, null, null, $targetEnv);
            $hasPlaceholderPass = ($dto->appPassword === null || $dto->appPassword === '')
                || ($dto->migratorPassword === null || $dto->migratorPassword === '');
        }

        $instructions = $this->buildAllEnvironmentInstructions(
            driver:             $normalizedDriver,
            database:           $dto->database,
            tier:               $tierKey,
            host:               $dto->host,
            hasPlaceholderPass: $hasPlaceholderPass,
        );

        return [
            'sql'                  => $sql,
            'env_snippet'          => $envSnippet,
            'tier'                 => $tierKey,
            'tier_label'           => $tierLabel,
            'summary'              => $summary,
            'environment'          => $targetEnv->value,
            'environment_label'    => $targetEnv->label(),
            'detected_environment' => $detectedEnv->value,
            'instructions'         => $instructions,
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
        string $schema = 'public',
        ?DeploymentEnvironment $environment = null
    ): string {
        $normalizedDriver = $this->normalizeDriver($driver);

        return match ($normalizedDriver) {
            'mysql'  => $this->generateSingleUserMysql($database, $user, $password, $host, $environment),
            'pgsql'  => $this->generateSingleUserPgsql($database, $user, $password, $schema, $environment),
            'sqlsrv' => $this->generateSingleUserSqlsrv($database, $user, $password, $environment),
        };
    }

    private function generateSingleUserMysql(string $database, string $user, string $password, string $host, ?DeploymentEnvironment $environment = null): string
    {
        $cleanDb   = $this->escapeMysqlIdent($database);
        $cleanHost = $this->escapeMysqlString($host);
        $cleanUser = $this->escapeMysqlString($user);
        $cleanPass = $this->escapeMysqlString($password);

        $out = [];
        $out[] = "-- ==============================================================================";
        $out[] = "-- ServiceAnker: RDBMS Grants Stufe A: Single-User (MySQL / MariaDB)";
        $out[] = "-- Datenbank: `{$cleanDb}` | Host: '{$cleanHost}'";
        foreach ($this->buildSqlEnvironmentHeaderLines($environment, 'mysql', $database) as $hintLine) {
            $out[] = $hintLine;
        }
        $out[] = "-- ==============================================================================";
        $out[] = "";
        $out[] = "CREATE USER IF NOT EXISTS '{$cleanUser}'@'{$cleanHost}' IDENTIFIED BY '{$cleanPass}';";
        if (!$this->isPlaceholderPassword($password)) {
            $out[] = "ALTER USER '{$cleanUser}'@'{$cleanHost}' IDENTIFIED BY '{$cleanPass}';";
        }
        $out[] = "GRANT ALL PRIVILEGES ON `{$cleanDb}`.* TO '{$cleanUser}'@'{$cleanHost}';";
        $out[] = "FLUSH PRIVILEGES;";
        $out[] = "";
        return implode(PHP_EOL, $out);
    }

    private function generateSingleUserPgsql(string $database, string $user, string $password, string $schema, ?DeploymentEnvironment $environment = null): string
    {
        $cleanDb   = $this->quotePgIdent($database);
        $cleanSch  = $this->quotePgIdent($schema);
        $cleanUser = $this->quotePgIdent($user);
        $rawUser   = str_replace("'", "''", str_replace(["\0", "\r", "\n"], '', $user));
        $cleanPass = str_replace("'", "''", str_replace(["\0", "\r", "\n"], '', $password));
        $dollarTag = $this->buildSafePgDollarTag([$database, $schema, $user, $password, $rawUser, $cleanPass]);

        $out = [];
        $out[] = "-- ==============================================================================";
        $out[] = "-- ServiceAnker: RDBMS Grants Stufe A: Single-User (PostgreSQL)";
        $out[] = "-- Datenbank: {$cleanDb} | Schema: {$cleanSch}";
        foreach ($this->buildSqlEnvironmentHeaderLines($environment, 'pgsql', $database) as $hintLine) {
            $out[] = $hintLine;
        }
        $out[] = "-- ==============================================================================";
        $out[] = "";
        $out[] = "DO {$dollarTag}";
        $out[] = "BEGIN";
        $out[] = "    IF NOT EXISTS (SELECT FROM pg_catalog.pg_roles WHERE rolname = '{$rawUser}') THEN";
        $out[] = "        CREATE USER {$cleanUser} WITH PASSWORD '{$cleanPass}';";
        if (!$this->isPlaceholderPassword($password)) {
            $out[] = "    ELSE";
            $out[] = "        ALTER USER {$cleanUser} WITH PASSWORD '{$cleanPass}';";
        }
        $out[] = "    END IF;";
        $out[] = "END";
        $out[] = "{$dollarTag};";
        $out[] = "GRANT ALL PRIVILEGES ON DATABASE {$cleanDb} TO {$cleanUser};";
        $out[] = "GRANT ALL PRIVILEGES ON SCHEMA {$cleanSch} TO {$cleanUser};";
        $out[] = "GRANT ALL PRIVILEGES ON ALL TABLES IN SCHEMA {$cleanSch} TO {$cleanUser};";
        $out[] = "GRANT ALL PRIVILEGES ON ALL SEQUENCES IN SCHEMA {$cleanSch} TO {$cleanUser};";
        $out[] = "ALTER DEFAULT PRIVILEGES IN SCHEMA {$cleanSch} GRANT ALL ON TABLES TO {$cleanUser};";
        $out[] = "ALTER DEFAULT PRIVILEGES IN SCHEMA {$cleanSch} GRANT ALL ON SEQUENCES TO {$cleanUser};";
        $out[] = "";
        return implode(PHP_EOL, $out);
    }

    private function generateSingleUserSqlsrv(string $database, string $user, string $password, ?DeploymentEnvironment $environment = null): string
    {
        $cleanDb   = $this->escapeSqlsrvIdent($database);
        $cleanUser = $this->escapeSqlsrvIdent($user);
        $rawUser   = $this->escapeSqlsrvString($user);
        $cleanPass = $this->escapeSqlsrvString($password);

        $out = [];
        $out[] = "-- ==============================================================================";
        $out[] = "-- ServiceAnker: RDBMS Grants Stufe A: Single-User (Microsoft SQL Server)";
        $out[] = "-- Datenbank: [{$cleanDb}]";
        foreach ($this->buildSqlEnvironmentHeaderLines($environment, 'sqlsrv', $database) as $hintLine) {
            $out[] = $hintLine;
        }
        $out[] = "-- ==============================================================================";
        $out[] = "";
        $out[] = "USE [{$cleanDb}];";
        $out[] = "GO";
        $out[] = "IF NOT EXISTS (SELECT * FROM sys.server_principals WHERE name = N'{$rawUser}')";
        $out[] = "BEGIN";
        $out[] = "    CREATE LOGIN [{$cleanUser}] WITH PASSWORD = N'{$cleanPass}';";
        $out[] = "END";
        if (!$this->isPlaceholderPassword($password)) {
            $out[] = "ELSE";
            $out[] = "BEGIN";
            $out[] = "    ALTER LOGIN [{$cleanUser}] WITH PASSWORD = N'{$cleanPass}';";
            $out[] = "END";
        }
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
        ?string $auditorPassword,
        ?DeploymentEnvironment $environment = null
    ): string {
        $lines = [];
        if ($environment !== null) {
            $lines[] = "# Zielumgebung: " . $environment->label();
            if ($environment->isDocker()) {
                $lines[] = "# Docker-Aktivierung: Bestehende DB_*-Zeilen in Host-.env ERSETZEN (nicht doppelt anhängen!) und Container neu erstellen:";
                $lines[] = "#   docker compose up -d --force-recreate app worker";
                $lines[] = "#   (Prod: docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --force-recreate app worker)";
                $lines[] = "# Wichtig: 'docker compose restart' übernimmt KEINE geänderten .env-Variablen!";
                if ($tier === 'b' || $tier === 'c') {
                    $lines[] = "# Hinweis: Bei AUTO_MIGRATE=true müssen DB_MIGRATION_* vor dem Recreate in .env stehen.";
                }
                if ($environment === DeploymentEnvironment::DOCKER_LOCAL) {
                    $lines[] = "# Hinweis (local-db): DB_ROOT_PASSWORD bleibt in .env für Admin-Befehle im DB-Container relevant.";
                }
            } elseif ($environment === DeploymentEnvironment::LINUX_BARE_METAL) {
                $lines[] = "# Hinweis (Bare-Metal): Bestehende DB_*-Zeilen in .env ERSETZEN, mit 'chmod 600 .env' schützen und Worker neu starten:";
                $lines[] = "#   sudo systemctl restart serviceanker-worker.service";
            } else {
                $lines[] = "# Hinweis (Windows IIS): Bestehende DB_*-Zeilen in .env ERSETZEN und den Application Pool recyceln:";
                $lines[] = "#   Restart-WebAppPool -Name \"ServiceAnker\"";
            }

            $hasPlaceholder = $this->isPlaceholderPassword($appPassword)
                || (($tier === 'b' || $tier === 'c') && $this->isPlaceholderPassword($migratorPassword))
                || ($tier === 'c' && $this->isPlaceholderPassword($auditorPassword));
            if ($hasPlaceholder) {
                $lines[] = "# ACHTUNG: Leere Passwortfelder erhielten Beispiel-Passwörter! Existiert ein DB-User bereits (z. B. Docker MYSQL_USER), bleibt sein altes DB-Passwort unverändert.";
            }
            $lines[] = "";
        }

        $lines[] = "# Datenbank-Zugangsdaten (Runtime / Web & Worker)";
        $lines[] = "DB_USERNAME=" . $this->formatEnvValue($appUser);
        $lines[] = "DB_PASSWORD=" . $this->formatEnvValue($appPassword ?: bin2hex(random_bytes(16)));
        $lines[] = "";

        if ($tier === 'b' || $tier === 'c') {
            $lines[] = "# Optionale Migrations- & DDL-Zugangsdaten (Least-Privilege)";
            $lines[] = "DB_MIGRATION_USERNAME=" . $this->formatEnvValue($migratorUser ?: 'serviceanker_migrator');
            $lines[] = "DB_MIGRATION_PASSWORD=" . $this->formatEnvValue($migratorPassword ?: bin2hex(random_bytes(16)));
            $lines[] = "";
        } else {
            $lines[] = "# Migrations-Credentials leer lassen für Single-User Fallback:";
            $lines[] = "DB_MIGRATION_USERNAME=";
            $lines[] = "DB_MIGRATION_PASSWORD=";
            $lines[] = "";
        }

        if ($tier === 'c') {
            $lines[] = "# Optionaler Read-Only Revisor-/Auditor-User (SIEM/Auditoren)";
            $lines[] = "DB_AUDIT_READONLY_USERNAME=" . $this->formatEnvValue($auditorUser ?: 'serviceanker_auditor');
            $lines[] = "DB_AUDIT_READONLY_PASSWORD=" . $this->formatEnvValue($auditorPassword ?: bin2hex(random_bytes(16)));
            $lines[] = "";
        } else {
            $lines[] = "DB_AUDIT_READONLY_USERNAME=";
            $lines[] = "DB_AUDIT_READONLY_PASSWORD=";
            $lines[] = "";
        }

        return implode(PHP_EOL, $lines);
    }

    /**
     * Erstellt umgebungs- und treiberspezifische Schritt-für-Schritt-Anleitungen für alle unterstützten Umgebungen.
     *
     * @return array<string, array{
     *     key: string,
     *     label: string,
     *     full_label: string,
     *     is_docker: bool,
     *     warnings: list<string>,
     *     steps: list<array{title: string, description: string, command: ?string, alt_label: ?string, alt_command: ?string}>
     * }>
     */
    public function buildAllEnvironmentInstructions(
        string $driver,
        string $database,
        string $tier,
        string $host = '%',
        bool $hasPlaceholderPass = false
    ): array {
        $normalizedDriver = $this->normalizeDriver($driver);
        $result = [];

        foreach (DeploymentEnvironment::cases() as $env) {
            $result[$env->value] = $this->buildInstructionForEnvironment(
                env:                $env,
                driver:             $normalizedDriver,
                database:           $database,
                tier:               $tier,
                host:               $host,
                hasPlaceholderPass: $hasPlaceholderPass,
            );
        }

        return $result;
    }

    /**
     * @return array{
     *     key: string,
     *     label: string,
     *     full_label: string,
     *     is_docker: bool,
     *     warnings: list<string>,
     *     steps: list<array{title: string, description: string, command: ?string, alt_label: ?string, alt_command: ?string}>
     * }
     */
    private function buildInstructionForEnvironment(
        DeploymentEnvironment $env,
        string $driver,
        string $database,
        string $tier,
        string $host,
        bool $hasPlaceholderPass
    ): array {
        $warnings = [];
        if ($env === DeploymentEnvironment::DOCKER_LOCAL && $driver !== 'mysql') {
            $warnings[] = "Die integrierte Docker-Datenbank (Profil 'local-db' in docker-compose.yml) stellt ausschließlich MySQL 8.4 bereit. Für '{$driver}' nutze die Anleitung unter 'Docker (Externe DB)'.";
        }
        if ($env->isDocker() && $driver === 'mysql' && in_array(strtolower(trim($host)), ['localhost', '127.0.0.1'], true)) {
            $warnings[] = "Im Docker-Netzwerk verbinden sich 'app' und 'worker' über Container-IPs. Mit MySQL Host-Filter '{$host}' schlägt der Login fehl – wähle '%' oder das Docker-Subnetz.";
        }
        if ($hasPlaceholderPass) {
            $warnings[] = "Mindestens ein Passwortfeld war leer – es wurden Beispiel-Passwörter eingesetzt. Ersetze sie vor dem Ausführen durch eigene starke Kennwörter (in APP_ENV=production sind Standardpasswörter wie 'secret_password' verboten).";
        }
        if ($env->isDocker() && ($tier === 'b' || $tier === 'c')) {
            $warnings[] = "Bei AUTO_MIGRATE=true (Standard in docker-compose.yml) führt der App-Start automatisch 'cli/migrate.php' inkl. DDL ('CREATE TABLE IF NOT EXISTS schema_migrations') aus. Hinterlege DB_MIGRATION_* daher zwingend vor dem Container-Recreate in der Host-.env.";
        }

        $sqlCommand    = $this->buildSqlExecuteCommand($env, $driver, $database);
        $sqlAltLabel   = null;
        $sqlAltCommand = null;

        if ($env === DeploymentEnvironment::DOCKER_LOCAL && $driver === 'mysql') {
            $sqlStepDesc   = "Der Compose-Service 'db' bindet Port 3306 standardmäßig nur an 127.0.0.1 und schließt ihn in docker-compose.prod.yml komplett. Weil '-T' kein TTY für eine '-p'-Passwortabfrage bereitstellt, nutzt der Aufruf direkt die Container-Variable MYSQL_ROOT_PASSWORD (aus DB_ROOT_PASSWORD in .env):";
            $sqlAltLabel   = "Produktiv-Override (docker-compose.prod.yml):";
            $sqlAltCommand = 'docker compose -f docker-compose.yml -f docker-compose.prod.yml exec -T db sh -c \'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -u root\' < serviceanker_grants.sql';
        } elseif ($env === DeploymentEnvironment::DOCKER_EXTERNAL) {
            $sqlStepDesc = "Führe das SQL-Skript mit administrativen DB-Rechten (root / postgres / sa) gegen den externen Datenbank-Host aus. Bei MySQL muss der Host-Filter '%' bzw. die IP des Docker-Hosts erlauben:";
        } elseif ($env === DeploymentEnvironment::LINUX_BARE_METAL) {
            $sqlStepDesc = "Führe das SQL-Skript als Datenbank-Administrator (root / postgres / sa) lokal oder gegen deinen DB-Server aus:";
        } else {
            $sqlStepDesc = "Führe das SQL-Skript als Datenbank-Administrator (z. B. sa / root / postgres) in PowerShell, sqlcmd oder SSMS aus:";
        }

        $envAltLabel   = null;
        $envAltCommand = null;
        $migAltLabel   = null;
        $migAltCommand = null;

        if ($env->isDocker()) {
            $envStepDesc   = "Ersetze die bisherigen DB_*-Einträge in der '.env'-Datei auf dem Docker-Host durch das .env-Snippet (keine doppelten DB_PASSWORD-Zeilen anlegen!) und erzeuge 'app' sowie 'worker' neu. Ein bloßes 'docker compose restart' genügt nicht, da gesetzte Container-Variablen aus env_file erhalten bleiben (und docker-compose.prod.yml die Datei .env nicht mountet):";
            $envCommand    = "docker compose up -d --force-recreate app worker";
            $envAltLabel   = "Produktiv-Override (docker-compose.prod.yml):";
            $envAltCommand = "docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --force-recreate app worker";

            $migStepDesc   = "Prüfe die Schema-Migration direkt im App-Container (in docker-compose.prod.yml ist AUTO_MIGRATE=false) und starte danach oben die Live-Berechtigungsprüfung:";
            if ($driver === 'mysql' && ($tier === 'b' || $tier === 'c')) {
                $migStepDesc .= " (Hinweis für MySQL/MariaDB: Falls die DB bei Schritt 1 noch leer war oder künftig per Migration neue Tabellen entstehen, Grant-Skript nach 'bin/migrate.php' erneut ausführen.)";
            }
            $migCommand    = "docker compose exec app php bin/migrate.php";
            $migAltLabel   = "Produktiv-Override (docker-compose.prod.yml):";
            $migAltCommand = "docker compose -f docker-compose.yml -f docker-compose.prod.yml exec app php bin/migrate.php";
        } elseif ($env === DeploymentEnvironment::LINUX_BARE_METAL) {
            $envStepDesc = "Ersetze bestehende DB_*-Zeilen in deiner '.env' im Anwendungsstammverzeichnis durch das Snippet (keine doppelten Keys anlegen), beschränke die Dateirechte (0600) und starte den Hintergrund-Worker sowie ggf. Apache/PHP-FPM neu:";
            $envCommand  = "chmod 600 .env && sudo systemctl restart serviceanker-worker.service";
            $migStepDesc = "Führe die Migration im Anwendungsstammverzeichnis aus und klicke danach oben auf 'Härtungsstatus & Berechtigungen live prüfen':";
            if ($driver === 'mysql' && ($tier === 'b' || $tier === 'c')) {
                $migStepDesc .= " (Hinweis für MySQL/MariaDB: War die DB bei Schritt 1 noch leer oder entstehen später neue Tabellen, Grant-Skript nach 'bin/migrate.php' erneut einspielen.)";
            }
            $migCommand  = "php bin/migrate.php";
        } else {
            $envStepDesc = "Ersetze bestehende DB_*-Zeilen in deiner '.env' im ServiceAnker-Verzeichnis durch das Snippet (keine doppelten Keys anlegen) und recycle den IIS Application Pool, damit PHP-FastCGI die neuen Werte lädt (geplante Worker-Tasks nutzen .env beim nächsten Lauf):";
            $envCommand  = 'Restart-WebAppPool -Name "ServiceAnker"';
            $migStepDesc = "Führe die Migration in der PowerShell im Installationsverzeichnis aus und klicke danach oben auf 'Härtungsstatus & Berechtigungen live prüfen':";
            if ($driver === 'mysql' && ($tier === 'b' || $tier === 'c')) {
                $migStepDesc .= " (Hinweis für MySQL/MariaDB: War die DB bei Schritt 1 noch leer oder entstehen später neue Tabellen, Grant-Skript nach 'bin/migrate.php' erneut einspielen.)";
            }
            $migCommand  = "php bin/migrate.php";
        }

        return [
            'key'        => $env->value,
            'label'      => $env->shortLabel(),
            'full_label' => $env->label(),
            'is_docker'  => $env->isDocker(),
            'warnings'   => $warnings,
            'steps'      => [
                [
                    'title'       => '1. SQL-Berechtigungsskript im RDBMS ausführen',
                    'description' => $sqlStepDesc,
                    'command'     => $sqlCommand,
                    'alt_label'   => $sqlAltLabel,
                    'alt_command' => $sqlAltCommand,
                ],
                [
                    'title'       => $env->isDocker() ? '2. Host-.env aktualisieren & Container neu erstellen' : '2. .env aktualisieren & Dienste neu laden',
                    'description' => $envStepDesc,
                    'command'     => $envCommand,
                    'alt_label'   => $envAltLabel,
                    'alt_command' => $envAltCommand,
                ],
                [
                    'title'       => '3. Migration testen & Live-Prüfung starten',
                    'description' => $migStepDesc,
                    'command'     => $migCommand,
                    'alt_label'   => $migAltLabel,
                    'alt_command' => $migAltCommand,
                ],
            ],
        ];
    }

    /**
     * @return list<string>
     */
    private function buildSqlEnvironmentHeaderLines(?DeploymentEnvironment $environment, string $driver, string $database): array
    {
        if ($environment === null) {
            return [];
        }

        $lines = [
            "-- Zielumgebung: " . $environment->label(),
            "-- Ausführung:   " . $this->buildSqlExecuteCommand($environment, $driver, $database),
        ];

        if ($environment->isDocker()) {
            $lines[] = "-- Aktivierung:  docker compose up -d --force-recreate app worker";
        }

        return $lines;
    }

    private function buildSqlExecuteCommand(DeploymentEnvironment $env, string $driver, string $database): string
    {
        $cleanDb = preg_replace('/[^a-zA-Z0-9_.-]/', '', $database) ?: 'serviceanker';

        if ($env === DeploymentEnvironment::DOCKER_LOCAL && $driver === 'mysql') {
            return 'docker compose exec -T db sh -c \'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -u root\' < serviceanker_grants.sql';
        }

        return match ($driver) {
            'pgsql' => match ($env) {
                DeploymentEnvironment::LINUX_BARE_METAL => "sudo -u postgres psql -d {$cleanDb} -f serviceanker_grants.sql",
                DeploymentEnvironment::WINDOWS_IIS      => "psql -U postgres -d {$cleanDb} -f serviceanker_grants.sql",
                default                                 => "psql -h <DB_HOST> -p 5432 -U postgres -d {$cleanDb} -f serviceanker_grants.sql",
            },
            'sqlsrv' => match ($env) {
                DeploymentEnvironment::WINDOWS_IIS => 'sqlcmd -S localhost,1433 -U sa -i serviceanker_grants.sql',
                default                            => 'sqlcmd -S <DB_HOST>,1433 -U sa -i serviceanker_grants.sql',
            },
            default => match ($env) {
                DeploymentEnvironment::DOCKER_EXTERNAL => 'mysql -h <DB_HOST> -P 3306 -u root -p < serviceanker_grants.sql',
                default                                => 'mysql -u root -p < serviceanker_grants.sql',
            },
        };
    }

    private function isPlaceholderPassword(?string $password): bool
    {
        if ($password === null || trim($password) === '') {
            return true;
        }

        return $password === 'secret_password'
            || $password === 'root_secret'
            || str_starts_with($password, 'StarkesPasswort_');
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
        $isDemo   = \App\Core\DemoMode::isEnabled();
        $database = $isDemo ? 'serviceanker_demo' : (string) Env::get('DB_DATABASE', 'serviceanker');
        $runtime  = $isDemo ? 'serviceanker_demo_user' : (string) Env::get('DB_USERNAME', 'serviceanker_user');
        $migUser  = Env::get('DB_MIGRATION_USERNAME');
        $audUser  = Env::get('DB_AUDIT_READONLY_USERNAME');

        $hasMig = !empty($migUser) && trim((string) $migUser) !== '';
        $hasAud = !empty($audUser) && trim((string) $audUser) !== '';

        $effectiveMigUser = $hasMig ? ($isDemo ? 'serviceanker_migrator' : (string) $migUser) : null;
        $effectiveAudUser = $hasAud ? ($isDemo ? 'serviceanker_auditor' : (string) $audUser) : null;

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
            migrationUser:    $effectiveMigUser,
            auditorUser:      $effectiveAudUser,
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

        if (\App\Core\DemoMode::isEnabled()) {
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
                checks:           [
                    new DatabaseHardeningCheckItemDto(
                        key:     'demo_mode_notice',
                        title:   'Live-RDBMS-Diagnose im Demo-Modus deaktiviert',
                        status:  'info',
                        message: 'Im öffentlichen Demo-Modus werden reale Datenbanknamen, Benutzerkonten und Live-DDL-Proben zum Schutz der Hosting-Infrastruktur verborgen.'
                    ),
                ]
            );
        }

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
                INSERT INTO audit_logs (actor_user_id, entity_type, entity_id, action, old_values, new_values, ip_address, user_agent, created_at)
                VALUES (NULL, 'system', 0, 'hardening_diagnostic_check', NULL, NULL, '127.0.0.1', 'ServiceAnker Diagnostik', CURRENT_TIMESTAMP)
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

