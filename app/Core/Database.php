<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;
use Throwable;

final class Database
{
    private static ?PDO $instance = null;
    private static ?PDO $migrationInstance = null;
    private static ?PDO $auditReadOnlyInstance = null;
    private static ?string $activeDriver = null;

    private function __construct() {}

    public static function hasConnection(): bool
    {
        return self::$instance !== null;
    }

    /**
     * Gibt die Standardkonfiguration der Datenbank basierend auf Umgebungsvariablen zurück.
     *
     * @return array<string, mixed>
     */
    public static function getDefaultConfig(): array
    {
        return [
            'driver'                   => (string) Env::get('DB_DRIVER', 'mysql'),
            'host'                     => (string) Env::get('DB_HOST', '127.0.0.1'),
            'port'                     => Env::get('DB_PORT'),
            'database'                 => (string) Env::get('DB_DATABASE', 'serviceanker'),
            'username'                 => (string) Env::get('DB_USERNAME', 'serviceanker_user'),
            'password'                 => (string) Env::get('DB_PASSWORD', 'secret_password'),
            'socket'                   => Env::get('DB_SOCKET'),
            'trust_server_certificate' => Env::get('DB_TRUST_SERVER_CERTIFICATE', 'true'),
            'encrypt'                  => Env::get('DB_ENCRYPT', 'true'),
            'ssl_mode'                 => Env::get('DB_SSL_MODE', 'prefer'),
        ];
    }

    /**
     * Gibt die aktive Hauptverbindung zurück oder baut eine Ad-hoc-Verbindung mit benutzerdefinierter Konfiguration auf.
     *
     * @param array<string, mixed>|null $customConfig
     */
    public static function getConnection(?array $customConfig = null): PDO
    {
        if ($customConfig !== null) {
            return self::createConnection($customConfig);
        }

        if (self::$instance === null) {
            $config = self::getDefaultConfig();

            self::$instance = self::createConnection($config);
            self::$activeDriver = strtolower((string) ($config['driver'] ?? 'mysql'));
        }

        return self::$instance;
    }

    /**
     * Ermittelt die Datenbankkonfiguration für Migrations- und DDL-Operationen.
     * Greift auf DB_MIGRATION_USERNAME/PASSWORD zurück, falls konfiguriert;
     * andernfalls auf die Standard-Zugangsdaten.
     *
     * @return array<string, mixed>
     */
    public static function getMigrationConfig(?string $driverOverride = null): array
    {
        $config = self::getDefaultConfig();
        if ($driverOverride !== null && $driverOverride !== '') {
            $config['driver'] = $driverOverride;
        }

        $migrationUser = Env::get('DB_MIGRATION_USERNAME');
        $migrationPass = Env::get('DB_MIGRATION_PASSWORD');

        if (!empty($migrationUser) && $migrationPass !== null) {
            $config['username'] = (string) $migrationUser;
            $config['password'] = (string) $migrationPass;
        }

        return $config;
    }

    /**
     * Gibt eine PDO-Verbindung mit Migrations-Berechtigungen (DDL) zurück.
     * Greift auf DB_MIGRATION_USERNAME/PASSWORD zurück, falls konfiguriert;
     * andernfalls transparent auf die Standard-Verbindung.
     *
     * @param array<string, mixed>|null $customConfig
     */
    public static function getMigrationConnection(?array $customConfig = null): PDO
    {
        if ($customConfig !== null) {
            return self::createConnection($customConfig);
        }

        if (self::$migrationInstance !== null) {
            return self::$migrationInstance;
        }

        $migrationUser = Env::get('DB_MIGRATION_USERNAME');
        $migrationPass = Env::get('DB_MIGRATION_PASSWORD');

        if (!empty($migrationUser) && $migrationPass !== null) {
            $config = self::getDefaultConfig();
            $config['username'] = (string) $migrationUser;
            $config['password'] = (string) $migrationPass;
            self::$migrationInstance = self::createConnection($config);
            return self::$migrationInstance;
        }

        return self::getConnection();
    }

    /**
     * Ermittelt die Datenbankkonfiguration für den optionalen Read-Only-Audit-Benutzer.
     *
     * @return array<string, mixed>
     */
    public static function getAuditReadOnlyConfig(): array
    {
        $config = self::getDefaultConfig();

        $auditUser = Env::get('DB_AUDIT_READONLY_USERNAME');
        $auditPass = Env::get('DB_AUDIT_READONLY_PASSWORD');

        if (!empty($auditUser) && $auditPass !== null) {
            $config['username'] = (string) $auditUser;
            $config['password'] = (string) $auditPass;
        }

        return $config;
    }

    /**
     * Gibt eine PDO-Verbindung für den optionalen Read-Only-Audit-Zugriff zurück.
     * Greift auf DB_AUDIT_READONLY_USERNAME/PASSWORD zurück, falls konfiguriert;
     * andernfalls auf die Standard-Verbindung.
     *
     * @param array<string, mixed>|null $customConfig
     */
    public static function getAuditReadOnlyConnection(?array $customConfig = null): PDO
    {
        if ($customConfig !== null) {
            return self::createConnection($customConfig);
        }

        if (self::$auditReadOnlyInstance !== null) {
            return self::$auditReadOnlyInstance;
        }

        $auditUser = Env::get('DB_AUDIT_READONLY_USERNAME');
        $auditPass = Env::get('DB_AUDIT_READONLY_PASSWORD');

        if (!empty($auditUser) && $auditPass !== null) {
            $config = self::getDefaultConfig();
            $config['username'] = (string) $auditUser;
            $config['password'] = (string) $auditPass;
            self::$auditReadOnlyInstance = self::createConnection($config);
            return self::$auditReadOnlyInstance;
        }

        return self::getConnection();
    }

    /**
     * Baut eine dedizierte neue PDO-Verbindung auf Basis des angegebenen Konfigurations-Arrays auf.
     *
     * @param array<string, mixed> $config
     */
    public static function createConnection(array $config): PDO
    {
        $driver = strtolower((string) ($config['driver'] ?? 'mysql'));
        if ($driver === 'mariadb') {
            $driver = 'mysql';
        }

        // Invariant (F-030 / Hardening): Im Produktionsbetrieb darf keine Netzwerk-Datenbank
        // mit bekannten Entwicklungs-Defaults oder leerem Passwort geöffnet werden.
        $appEnv = strtolower((string) Env::get('APP_ENV', ''));
        $rawPassword = (string) ($config['password'] ?? '');
        if ($appEnv === 'production' && $driver !== 'sqlite' && in_array($rawPassword, ['secret_password', 'root_secret', ''], true)) {
            throw new RuntimeException(
                'Sicherheitsfehler: Standard- oder leeres Datenbank-Passwort ist im Produktionsmodus (APP_ENV=production) unzulässig.'
            );
        }

        [$dsn, $user, $pass, $options] = self::buildDsnAndOptions($config);

        try {
            $pdo = new DatabaseConnection($dsn, $user, $pass, $options, $driver);

            // Dialekt-spezifische Initialisierungs-Befehle
            if ($driver === 'sqlsrv') {
                $pdo->exec("SET QUOTED_IDENTIFIER ON;");
            } elseif ($driver === 'pgsql') {
                $pdo->exec("SET NAMES 'UTF8';");
            } elseif ($driver === 'mysql') {
                // ANSI_QUOTES + strikte SQL-Modi kombinieren, da das Setzen von sql_mode bestehende Defaults sonst ueberschreibt
                $pdo->exec("SET sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION,ANSI_QUOTES';");
            }

            return $pdo;
        } catch (PDOException $e) {
            error_log("Database Connection Error ({$driver}): " . $e->getMessage());
            throw new RuntimeException("Datenbankverbindung ({$driver}) konnte nicht hergestellt werden: " . $e->getMessage(), (int) $e->getCode(), $e);
        }
    }

    /**
     * Generiert DSN, Benutzername, Passwort und Basis-Optionen für den jeweiligen RDBMS-Treiber.
     *
     * @param array<string, mixed> $config
     * @return array{0: string, 1: ?string, 2: ?string, 3: array<int, mixed>}
     */
    public static function buildDsnAndOptions(array $config): array
    {
        $driver   = strtolower(trim((string) ($config['driver'] ?? 'mysql')));
        if ($driver === 'mariadb') {
            $driver = 'mysql';
        }
        if (!in_array($driver, ['mysql', 'pgsql', 'sqlsrv', 'sqlite'], true)) {
            throw new RuntimeException('Nicht unterstützter Datenbanktreiber.');
        }

        $host     = (string) ($config['host'] ?? '127.0.0.1');
        $port     = $config['port'] ?? null;
        $database = (string) ($config['database'] ?? 'serviceanker');
        $user     = isset($config['username']) ? (string) $config['username'] : null;
        $pass     = isset($config['password']) ? (string) $config['password'] : null;
        $socket   = $config['socket'] ?? null;
        $sslMode  = (string) ($config['ssl_mode'] ?? 'prefer');

        if ($driver !== 'sqlite') {
            foreach (['host' => $host, 'database' => $database, 'ssl_mode' => $sslMode] as $field => $val) {
                if ($val !== '' && strpbrk($val, ";\0\r\n") !== false) {
                    throw new RuntimeException("Ungültige Zeichen im Datenbank-Parameter '{$field}'.");
                }
            }
            if ($socket !== null && $socket !== '' && strpbrk((string) $socket, ";\0\r\n") !== false) {
                throw new RuntimeException("Ungültige Zeichen im Datenbank-Parameter 'socket'.");
            }
        } elseif ($database === '' || strpbrk($database, "\0\r\n") !== false) {
            throw new RuntimeException("Ungültiger SQLite-Datenbankpfad.");
        }

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        switch ($driver) {
            case 'sqlsrv':
                $portPart = (!empty($port) && (string) $port !== '0') ? ',' . (int) $port : '';
                $dsn = "sqlsrv:Server={$host}{$portPart};Database={$database}";

                $trustCert = $config['trust_server_certificate'] ?? true;
                if ($trustCert === true || $trustCert === 'true' || $trustCert === '1' || $trustCert === 1) {
                    $dsn .= ";TrustServerCertificate=true";
                }

                $encrypt = $config['encrypt'] ?? true;
                if ($encrypt === true || $encrypt === 'true' || $encrypt === '1' || $encrypt === 1) {
                    $dsn .= ";Encrypt=true";
                } else {
                    $dsn .= ";Encrypt=false";
                }
                break;

            case 'pgsql':
                $options[PDO::ATTR_TIMEOUT] = 5;
                $dsn = "pgsql:host={$host};dbname={$database}";
                if (!empty($port) && (string) $port !== '0') {
                    $dsn .= ';port=' . (int) $port;
                }
                if ($sslMode !== '') {
                    $dsn .= ";sslmode={$sslMode}";
                }
                break;

            case 'sqlite':
                $dsn = "sqlite:{$database}";
                $user = null;
                $pass = null;
                break;

            case 'mysql':
            default:
                $options[PDO::ATTR_TIMEOUT] = 5;
                if (defined('PDO::MYSQL_ATTR_LOCAL_INFILE')) {
                    $options[PDO::MYSQL_ATTR_LOCAL_INFILE] = false;
                }
                if (!empty($socket)) {
                    $dsn = "mysql:unix_socket={$socket};dbname={$database};charset=utf8mb4";
                } else {
                    $dsn = "mysql:host={$host};dbname={$database};charset=utf8mb4";
                    if (!empty($port) && (string) $port !== '0') {
                        $dsn .= ';port=' . (int) $port;
                    }
                }
                break;
        }

        return [$dsn, $user, $pass, $options];
    }

    /**
     * Führt einen Diagnose- und Berechtigungstest gegen eine Ziel-Datenbank aus (DDL-Prüfung).
     *
     * @param array<string, mixed> $config
     * @return array{success: bool, message: string, server_version: ?string, driver: string}
     */
    public static function testConnection(array $config): array
    {
        $driver = strtolower((string) ($config['driver'] ?? 'mysql'));
        try {
            $pdo = self::createConnection($config);

            // Server-Version ermitteln
            $version = 'Unbekannt';
            try {
                if ($driver === 'sqlsrv') {
                    $version = (string) $pdo->query("SELECT @@VERSION")->fetchColumn();
                } else {
                    $version = (string) $pdo->query("SELECT VERSION()")->fetchColumn();
                }
            } catch (Throwable) {
                // Fallback
            }

            // DDL-Berechtigungstest (Erstellen und Löschen einer temporären Tabelle)
            $testTableName = '_sa_test_ddl_' . bin2hex(random_bytes(4));
            if ($driver === 'sqlsrv') {
                $pdo->exec("CREATE TABLE [{$testTableName}] (id INT PRIMARY KEY);");
                $pdo->exec("DROP TABLE [{$testTableName}];");
            } elseif ($driver === 'pgsql') {
                $pdo->exec("CREATE TABLE \"{$testTableName}\" (id INT PRIMARY KEY);");
                $pdo->exec("DROP TABLE \"{$testTableName}\";");
            } else {
                $pdo->exec("CREATE TABLE `{$testTableName}` (id INT PRIMARY KEY) ENGINE=InnoDB;");
                $pdo->exec("DROP TABLE `{$testTableName}`;");
            }

            return [
                'success'        => true,
                'message'        => "Verbindung erfolgreich hergestellt und DDL-Schreibberechtigungen (CREATE/DROP) bestätigt.",
                'server_version' => $version,
                'driver'         => $driver,
            ];
        } catch (Throwable $e) {
            return [
                'success'        => false,
                'message'        => $e->getMessage(),
                'server_version' => null,
                'driver'         => $driver,
            ];
        }
    }

    /**
     * Generiert den passenden SQL-Pagination-Ausdruck für den jeweiligen Treiber.
     */
    public static function formatPagination(int $offset, int $limit, ?string $driver = null): string
    {
        $driver = strtolower($driver ?? self::getDriver());
        $offset = max(0, $offset);
        $limit  = max(1, $limit);

        if ($driver === 'sqlsrv' || $driver === 'pgsql') {
            return "OFFSET {$offset} ROWS FETCH NEXT {$limit} ROWS ONLY";
        }

        return "LIMIT {$limit} OFFSET {$offset}";
    }

    public static function getDriver(): string
    {
        if (self::$activeDriver !== null) {
            return self::$activeDriver;
        }
        return strtolower((string) Env::get('DB_DRIVER', 'mysql'));
    }

    /**
     * Setzt die aktive Singleton-Instanz (z. B. in Tests).
     */
    public static function setInstance(?PDO $pdo, ?string $driver = null): void
    {
        self::$instance = $pdo;
        self::$activeDriver = $driver;
    }

    /**
     * Setzt die aktive Migrations-Singleton-Instanz (z. B. in Tests).
     */
    public static function setMigrationInstance(?PDO $pdo): void
    {
        self::$migrationInstance = $pdo;
    }

    /**
     * Setzt die aktive Audit-ReadOnly-Singleton-Instanz (z. B. in Tests).
     */
    public static function setAuditReadOnlyInstance(?PDO $pdo): void
    {
        self::$auditReadOnlyInstance = $pdo;
    }

    /**
     * Setzt alle aktiven Singleton-Instanzen zurück (z. B. nach Konfigurationsänderung oder in Tests).
     */
    public static function resetInstance(): void
    {
        self::$instance = null;
        self::$migrationInstance = null;
        self::$auditReadOnlyInstance = null;
        self::$activeDriver = null;
    }
}
