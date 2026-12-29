<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use PDOStatement;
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
        $appEnv = strtolower(trim((string) Env::get('APP_ENV', 'production')));
        $isDevOrTest = in_array($appEnv, ['local', 'dev', 'development', 'testing'], true);

        return [
            'driver'                   => (string) Env::get('DB_DRIVER', 'mysql'),
            'host'                     => (string) Env::get('DB_HOST', '127.0.0.1'),
            'port'                     => Env::get('DB_PORT'),
            'database'                 => (string) Env::get('DB_DATABASE', 'serviceanker'),
            'username'                 => (string) Env::get('DB_USERNAME', 'serviceanker_user'),
            'password'                 => (string) Env::get('DB_PASSWORD', 'secret_password'),
            'socket'                   => Env::get('DB_SOCKET'),
            'trust_server_certificate' => Env::get('DB_TRUST_SERVER_CERTIFICATE', $isDevOrTest ? 'true' : 'false'),
            'encrypt'                  => Env::get('DB_ENCRYPT', 'true'),
            'ssl_mode'                 => Env::get('DB_SSL_MODE', $isDevOrTest ? 'prefer' : 'require'),
            'ssl_ca'                   => Env::get('DB_SSL_CA'),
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

        // Invariant (F-030 / Hardening): Außerhalb expliziter Dev-/Test-Modi darf keine Netzwerk-Datenbank
        // mit bekannten Entwicklungs-Defaults oder leerem Passwort geöffnet werden (Fail-Closed).
        $appEnv = strtolower(trim((string) Env::get('APP_ENV', 'production')));
        $isDevOrTest = in_array($appEnv, ['local', 'dev', 'development', 'testing'], true);
        $rawPassword = (string) ($config['password'] ?? '');
        if (!$isDevOrTest && $driver !== 'sqlite' && in_array($rawPassword, ['secret_password', 'root_secret', ''], true)) {
            throw new RuntimeException(
                'Sicherheitsfehler: Standard- oder leeres Datenbank-Passwort ist außerhalb expliziter Dev-/Test-Umgebungen unzulässig.'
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
        $appEnv      = strtolower(trim((string) Env::get('APP_ENV', 'production')));
        $isDevOrTest = in_array($appEnv, ['local', 'dev', 'development', 'testing'], true);
        $sslMode     = (string) ($config['ssl_mode'] ?? ($isDevOrTest ? 'prefer' : 'require'));
        $sslCa       = isset($config['ssl_ca']) && is_string($config['ssl_ca']) ? trim($config['ssl_ca']) : '';

        if ($driver !== 'sqlite') {
            foreach (['host' => $host, 'database' => $database, 'ssl_mode' => $sslMode] as $field => $val) {
                if ($val !== '' && strpbrk($val, ";\0\r\n") !== false) {
                    throw new RuntimeException("Ungültige Zeichen im Datenbank-Parameter '{$field}'.");
                }
            }
            if ($host !== '') {
                $lowerHost = strtolower(trim($host));
                if (
                    strpbrk($host, " \t='\",{}") !== false
                    || str_starts_with($lowerHost, 'np:')
                    || str_starts_with($lowerHost, 'lpc:')
                    || ($driver !== 'sqlsrv' && str_contains($host, '\\'))
                ) {
                    throw new RuntimeException("Ungültige Zeichen oder Protokoll-Präfix im Datenbank-Parameter 'host'.");
                }
            }
            if ($database !== '' && strpbrk($database, " \t='\"") !== false) {
                throw new RuntimeException("Ungültige Zeichen im Datenbank-Parameter 'database'.");
            }
            if ($sslMode !== '') {
                $allowedSslModes = ['disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'];
                $sslMode = strtolower(trim($sslMode));
                if (!in_array($sslMode, $allowedSslModes, true)) {
                    throw new RuntimeException("Ungültiger Datenbank-Parameter 'ssl_mode'.");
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

                // Produktiv-Standard Fail-Closed: Server-Zertifikat prüfen, sofern nicht explizit aktiviert (MED-16)
                $trustCert = $config['trust_server_certificate'] ?? $isDevOrTest;
                if ($trustCert === true || $trustCert === 'true' || $trustCert === '1' || $trustCert === 1) {
                    $dsn .= ";TrustServerCertificate=true";
                } else {
                    $dsn .= ";TrustServerCertificate=false";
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
                // Optionale TLS-CA-Zertifikatsprüfung für MySQL/MariaDB-Produktionsverbindungen (MED-16)
                if ($sslCa !== '' && strpbrk($sslCa, "\0\r\n") === false) {
                    if (defined('PDO::MYSQL_ATTR_SSL_CA')) {
                        $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
                    }
                    if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
                        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
                    }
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
     * Führt eine SQL-Migrationsdatei portabel über alle unterstützten Dialekte aus.
     *
     * Warum MySQL/MariaDB gesondert behandelt wird:
     * `Database::buildDsnAndOptions()` erzwingt `PDO::ATTR_EMULATE_PREPARES => false`
     * (native Prepared Statements via `COM_STMT_PREPARE`). MySQL lehnt jedoch sowohl
     * Multi-Statement-Skripte (SQLSTATE 42000 / 1064) als auch dynamische `PREPARE`/`EXECUTE`/
     * `DEALLOCATE PREPARE`-Anweisungen (SQLSTATE HY000 / 1295) im Binary-Prepared-Protokoll ab,
     * während `PDO::exec()` erzeugte Resultsets (z. B. `SELECT 1` aus idempotenten
     * `IF(..., 'ALTER ...', 'SELECT 1')`-Blöcken) nicht entleert und PDO Error 2014 auslöst.
     * MySQL-Migrationen werden daher lexikalisch in Einzelstatements zerlegt, mit temporär
     * aktiviertem `ATTR_EMULATE_PREPARES = true` über das MySQL-Textprotokoll (`COM_QUERY`)
     * ausgeführt und sämtliche Resultsets sauber geleert.
     */
    public static function executeMigrationSql(PDO $pdo, string $driver, string $rawSql): void
    {
        $normalizedDriver = strtolower(trim($driver));
        if ($normalizedDriver === 'mariadb') {
            $normalizedDriver = 'mysql';
        }

        if ($normalizedDriver !== 'mysql') {
            $cleanSql = trim((string) preg_replace('/--.*$/m', '', $rawSql));
            if ($cleanSql !== '') {
                $pdo->exec($rawSql);
            }
            return;
        }

        $statements = self::splitMysqlStatements($rawSql);
        if ($statements === []) {
            return;
        }

        $previousEmulate = false;
        try {
            $attr = $pdo->getAttribute(PDO::ATTR_EMULATE_PREPARES);
            if (is_bool($attr) || is_int($attr)) {
                $previousEmulate = (bool) $attr;
            }
        } catch (Throwable) {
            $previousEmulate = false;
        }

        $emulateChanged = false;
        if (!$previousEmulate) {
            try {
                $emulateChanged = $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
            } catch (Throwable) {
                $emulateChanged = false;
            }
        }

        try {
            foreach ($statements as $statement) {
                $stmt = $pdo->query($statement);
                if ($stmt instanceof PDOStatement) {
                    try {
                        do {
                            if ($stmt->columnCount() > 0) {
                                $stmt->fetchAll(PDO::FETCH_NUM);
                            }
                        } while ($stmt->nextRowset());
                    } finally {
                        $stmt->closeCursor();
                    }
                }
            }
        } finally {
            if ($emulateChanged) {
                try {
                    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
                } catch (Throwable) {
                    // Best-Effort-Wiederherstellung bei Verbindungsabbruch
                }
            }
        }
    }

    /**
     * Zerlegt eine MySQL/MariaDB-Migrationsdatei lexikalisch in einzelne SQL-Statements.
     *
     * Berücksichtigt Single-/Double-Quotes (inkl. `\`-Escapes und verdoppelter Quotes),
     * Backtick-Identifier, `--`-, `#`- und Block-Kommentare (unter Erhalt ausführbarer
     * MySQL-Kommentare `/*! ... *\/`) sowie einen optionalen UTF-8-BOM.
     *
     * @return list<string>
     */
    public static function splitMysqlStatements(string $sql): array
    {
        if (str_starts_with($sql, "\xEF\xBB\xBF")) {
            $sql = substr($sql, 3);
        }

        $statements = [];
        $buffer = '';
        $len = strlen($sql);
        $inSingle = false;
        $inDouble = false;
        $inBacktick = false;
        $inLineComment = false;
        $inBlockComment = false;

        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

            if ($inLineComment) {
                if ($ch === "\n") {
                    $inLineComment = false;
                    $buffer .= "\n";
                }
                continue;
            }

            if ($inBlockComment) {
                if ($ch === '*' && $next === '/') {
                    $inBlockComment = false;
                    $i++;
                    $buffer .= ' ';
                }
                continue;
            }

            if ($inSingle) {
                $buffer .= $ch;
                if ($ch === '\\' && $next !== '') {
                    $buffer .= $next;
                    $i++;
                    continue;
                }
                if ($ch === "'") {
                    if ($next === "'") {
                        $buffer .= $next;
                        $i++;
                        continue;
                    }
                    $inSingle = false;
                }
                continue;
            }

            if ($inDouble) {
                $buffer .= $ch;
                if ($ch === '\\' && $next !== '') {
                    $buffer .= $next;
                    $i++;
                    continue;
                }
                if ($ch === '"') {
                    if ($next === '"') {
                        $buffer .= $next;
                        $i++;
                        continue;
                    }
                    $inDouble = false;
                }
                continue;
            }

            if ($inBacktick) {
                $buffer .= $ch;
                if ($ch === '`') {
                    if ($next === '`') {
                        $buffer .= $next;
                        $i++;
                        continue;
                    }
                    $inBacktick = false;
                }
                continue;
            }

            if ($ch === '-' && $next === '-') {
                $third = ($i + 2 < $len) ? $sql[$i + 2] : '';
                if ($third === ' ' || $third === "\t" || $third === "\r" || $third === "\n" || $third === '' || $third === '-') {
                    $inLineComment = true;
                    $i++;
                    continue;
                }
            }

            if ($ch === '#') {
                $inLineComment = true;
                continue;
            }

            if ($ch === '/' && $next === '*') {
                $third = ($i + 2 < $len) ? $sql[$i + 2] : '';
                if ($third !== '!') {
                    $inBlockComment = true;
                    $i++;
                    continue;
                }
            }

            if ($ch === "'") {
                $inSingle = true;
                $buffer .= $ch;
                continue;
            }

            if ($ch === '"') {
                $inDouble = true;
                $buffer .= $ch;
                continue;
            }

            if ($ch === '`') {
                $inBacktick = true;
                $buffer .= $ch;
                continue;
            }

            if ($ch === ';') {
                $trimmed = trim($buffer);
                if ($trimmed !== '') {
                    $statements[] = $trimmed;
                }
                $buffer = '';
                continue;
            }

            $buffer .= $ch;
        }

        $trimmed = trim($buffer);
        if ($trimmed !== '') {
            $statements[] = $trimmed;
        }

        return $statements;
    }

    /**
     * Erhöht den abschließenden numerischen Sequenzteil einer Vorgangsnummer (z. B. `INC#2026-12-29-0001`
     * + Offset 2 -> `INC#2026-12-29-0003`) unter Beibehaltung von Präfix und Null-Auffüllung (F-123).
     * Ermöglicht kollisionssichere Retries auch bei InnoDB-`REPEATABLE READ`-Snapshots ohne Änderung
     * bestehender Repository-Methodensignaturen (`nextTicketNumber`, `nextChangeNumber`, `nextProblemNumber`).
     */
    public static function incrementSequentialNumber(string $number, int $offset): string
    {
        if ($offset <= 0) {
            return $number;
        }

        if (preg_match('/^(.*-)(\d+)$/', $number, $matches) === 1) {
            $prefix = $matches[1];
            $digits = $matches[2];
            $nextVal = (int) $digits + $offset;
            return $prefix . str_pad((string) $nextVal, strlen($digits), '0', STR_PAD_LEFT);
        }

        return $number . '-' . $offset;
    }

    /**
     * Erkennt portabel über MySQL/MariaDB, PostgreSQL, MS SQL Server und SQLite hinweg,
     * ob eine Datenbank-Exception durch eine UNIQUE-/PRIMARY-KEY-Verletzung ausgelöst wurde (F-123).
     */
    public static function isUniqueConstraintViolation(Throwable $e): bool
    {
        if (!$e instanceof PDOException) {
            return false;
        }

        $sqlState = '';
        $driverCode = 0;
        if (is_array($e->errorInfo)) {
            $sqlState = (string) ($e->errorInfo[0] ?? '');
            $driverCode = (int) ($e->errorInfo[1] ?? 0);
        }
        if ($sqlState === '') {
            $sqlState = (string) $e->getCode();
        }

        // PostgreSQL: 23505 (unique_violation)
        if ($sqlState === '23505') {
            return true;
        }

        // MySQL/MariaDB (1062), MS SQL Server (2627, 2601)
        if (in_array($driverCode, [1062, 2627, 2601], true)) {
            return true;
        }

        $msg = strtolower($e->getMessage());

        // SQLite: SQLSTATE 23000 / driverCode 19 (nur UNIQUE/PRIMARY, keine FK-/NOT-NULL-Fehler)
        if ($sqlState === '23000') {
            if ($driverCode === 19 || $driverCode === 0) {
                return str_contains($msg, 'unique')
                    || str_contains($msg, 'duplicate')
                    || str_contains($msg, 'primary key');
            }
        }

        return false;
    }

    /**
     * Führt einen Callback innerhalb eines Multi-DBMS-Savepoints aus, sofern bereits eine Transaktion aktiv ist.
     * Verhindert insbesondere unter PostgreSQL, dass ein abfangbarer UNIQUE-Konflikt die gesamte
     * laufende Transaktion in den Zustand `aborted` versetzt (F-123).
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public static function runWithSavepoint(PDO $pdo, callable $callback): mixed
    {
        $inTransaction = false;
        try {
            $inTransaction = $pdo->inTransaction();
        } catch (Throwable) {
            $inTransaction = false;
        }

        if (!$inTransaction) {
            return $callback();
        }

        $driver = '';
        try {
            $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        } catch (Throwable) {
            $driver = self::getDriver();
        }

        $spName = 'sp_sa_' . bin2hex(random_bytes(4));
        $isSqlSrv = ($driver === 'sqlsrv');

        $savepointCreated = false;
        try {
            $pdo->exec($isSqlSrv ? "SAVE TRANSACTION {$spName}" : "SAVEPOINT {$spName}");
            $savepointCreated = true;
        } catch (Throwable) {
            // Toleranter Fallback für minimale Mock-PDOs in isolierten Unit-Tests
            return $callback();
        }

        try {
            $result = $callback();
            if ($savepointCreated && !$isSqlSrv) {
                try {
                    $pdo->exec("RELEASE SAVEPOINT {$spName}");
                } catch (Throwable) {
                    // Best-Effort-Freigabe
                }
            }
            return $result;
        } catch (Throwable $e) {
            if ($savepointCreated) {
                try {
                    $pdo->exec($isSqlSrv ? "ROLLBACK TRANSACTION {$spName}" : "ROLLBACK TO SAVEPOINT {$spName}");
                    if (!$isSqlSrv) {
                        $pdo->exec("RELEASE SAVEPOINT {$spName}");
                    }
                } catch (Throwable) {
                    // Best-Effort-Rollback auf Savepoint
                }
            }
            throw $e;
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
