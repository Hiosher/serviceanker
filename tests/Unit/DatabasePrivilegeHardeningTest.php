<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\Database;
use App\Core\Env;
use App\DTOs\Database\DatabaseHardeningCheckItemDto;
use App\DTOs\Database\DatabaseHardeningStatusDto;
use App\DTOs\Database\GenerateDatabaseGrantsDto;
use App\Repositories\AuditLogRepository;
use App\Services\DatabaseGrantGeneratorService;
use InvalidArgumentException;
use PDO;
use ReflectionClass;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

final class DatabasePrivilegeHardeningTest
{
    private int $assertions = 0;
    private string $tempDir;

    public function __construct()
    {
        $this->tempDir = sys_get_temp_dir() . '/sa_privilege_test_' . bin2hex(random_bytes(4));
        @mkdir($this->tempDir, 0775, true);
    }

    public function __destruct()
    {
        $this->cleanupDir($this->tempDir);
    }

    public function runAll(): void
    {
        echo "⏳ Starte Tests für F-030: Datenbank-Privilegien-Trennung & Audit-Härtung...\n";

        $this->testDatabaseDefaultConfig();
        $this->testMigrationConfigFallback();
        $this->testMigrationConfigExplicit();
        $this->testAuditReadOnlyConfigFallbackAndExplicit();
        $this->testDatabaseSingletonReset();
        $this->testGrantGeneratorDriverNormalization();
        $this->testGrantGeneratorMysql();
        $this->testGrantGeneratorPgsql();
        $this->testGrantGeneratorSqlsrv();
        $this->testGrantGeneratorAuditorOmission();
        $this->testCliGenerateDbGrantsExecution();
        $this->testCliGenerateDbGrantsFileWriting();
        $this->testAuditLogRepositoryAppendOnlyContract();
        $this->testGenerateFromDtoAllTiers();
        $this->testGenerateSingleUserAllDrivers();
        $this->testGenerateEnvSnippetAllTiers();
        $this->testHardeningStatusAndVerifyHardening();

        echo "✅ [OK] DatabasePrivilegeHardeningTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function testDatabaseDefaultConfig(): void
    {
        $config = Database::getDefaultConfig();
        $this->assertTrue(is_array($config), 'getDefaultConfig liefert Array');
        $this->assertTrue(isset($config['driver']), 'driver in Default-Config vorhanden');
        $this->assertTrue(isset($config['database']), 'database in Default-Config vorhanden');
        $this->assertTrue(isset($config['username']), 'username in Default-Config vorhanden');
    }

    private function testMigrationConfigFallback(): void
    {
        // Sicherstellen, dass Migrations-Credentials leer sind
        putenv('DB_MIGRATION_USERNAME=');
        putenv('DB_MIGRATION_PASSWORD=');
        unset($_ENV['DB_MIGRATION_USERNAME'], $_ENV['DB_MIGRATION_PASSWORD'], $_SERVER['DB_MIGRATION_USERNAME'], $_SERVER['DB_MIGRATION_PASSWORD']);

        $config = Database::getMigrationConfig();
        $defaultConfig = Database::getDefaultConfig();

        $this->assertSame($defaultConfig['username'], $config['username'], 'Migration-Config fällt auf DB_USERNAME zurück');
        $this->assertSame($defaultConfig['password'], $config['password'], 'Migration-Config fällt auf DB_PASSWORD zurück');

        // Treiber-Override prüfen
        $pgsqlConfig = Database::getMigrationConfig('pgsql');
        $this->assertSame('pgsql', $pgsqlConfig['driver'], 'Treiber-Override auf pgsql funktioniert');
    }

    private function testMigrationConfigExplicit(): void
    {
        putenv('DB_MIGRATION_USERNAME=sa_custom_migrator');
        putenv('DB_MIGRATION_PASSWORD=CustomMigratorPass123!');
        $_ENV['DB_MIGRATION_USERNAME'] = 'sa_custom_migrator';
        $_ENV['DB_MIGRATION_PASSWORD'] = 'CustomMigratorPass123!';

        $config = Database::getMigrationConfig();
        $this->assertSame('sa_custom_migrator', $config['username'], 'Expliziter Migrations-Username wird geladen');
        $this->assertSame('CustomMigratorPass123!', $config['password'], 'Explizites Migrations-Passwort wird geladen');

        // Cleanup
        putenv('DB_MIGRATION_USERNAME=');
        putenv('DB_MIGRATION_PASSWORD=');
        unset($_ENV['DB_MIGRATION_USERNAME'], $_ENV['DB_MIGRATION_PASSWORD']);
    }

    private function testAuditReadOnlyConfigFallbackAndExplicit(): void
    {
        putenv('DB_AUDIT_READONLY_USERNAME=');
        putenv('DB_AUDIT_READONLY_PASSWORD=');
        unset($_ENV['DB_AUDIT_READONLY_USERNAME'], $_ENV['DB_AUDIT_READONLY_PASSWORD']);

        $fallbackConfig = Database::getAuditReadOnlyConfig();
        $defaultConfig = Database::getDefaultConfig();
        $this->assertSame($defaultConfig['username'], $fallbackConfig['username'], 'Audit-Config fällt auf DB_USERNAME zurück');

        putenv('DB_AUDIT_READONLY_USERNAME=sa_custom_auditor');
        putenv('DB_AUDIT_READONLY_PASSWORD=CustomAuditorPass123!');
        $_ENV['DB_AUDIT_READONLY_USERNAME'] = 'sa_custom_auditor';
        $_ENV['DB_AUDIT_READONLY_PASSWORD'] = 'CustomAuditorPass123!';

        $explicitConfig = Database::getAuditReadOnlyConfig();
        $this->assertSame('sa_custom_auditor', $explicitConfig['username'], 'Expliziter Audit-Username wird geladen');
        $this->assertSame('CustomAuditorPass123!', $explicitConfig['password'], 'Explizites Audit-Passwort wird geladen');

        putenv('DB_AUDIT_READONLY_USERNAME=');
        putenv('DB_AUDIT_READONLY_PASSWORD=');
        unset($_ENV['DB_AUDIT_READONLY_USERNAME'], $_ENV['DB_AUDIT_READONLY_PASSWORD']);
    }

    private function testDatabaseSingletonReset(): void
    {
        $mockPdo = new class extends PDO {
            public function __construct() {}
        };
        Database::setInstance($mockPdo, 'mock_driver');
        Database::setMigrationInstance($mockPdo);
        Database::setAuditReadOnlyInstance($mockPdo);

        $this->assertSame('mock_driver', Database::getDriver(), 'Mock Treiber aktiv');

        Database::resetInstance();
        $this->assertTrue(Database::getDriver() !== 'mock_driver', 'Singleton zurückgesetzt');
    }

    private function testGrantGeneratorDriverNormalization(): void
    {
        $service = new DatabaseGrantGeneratorService();

        $this->assertSame('mysql', $service->normalizeDriver('mysql'));
        $this->assertSame('mysql', $service->normalizeDriver('MariaDB'));
        $this->assertSame('pgsql', $service->normalizeDriver('PGSQL'));
        $this->assertSame('pgsql', $service->normalizeDriver('PostgreSQL'));
        $this->assertSame('sqlsrv', $service->normalizeDriver('sqlsrv'));
        $this->assertSame('sqlsrv', $service->normalizeDriver('mssql'));
        $this->assertSame('sqlsrv', $service->normalizeDriver('SqlServer'));

        $exceptionThrown = false;
        try {
            $service->normalizeDriver('oracle');
        } catch (InvalidArgumentException) {
            $exceptionThrown = true;
        }
        $this->assertTrue($exceptionThrown, 'Ungültiger Treiber wirft InvalidArgumentException');
    }

    private function testGrantGeneratorMysql(): void
    {
        $service = new DatabaseGrantGeneratorService();
        $sql = $service->generate(
            driver:           'mysql',
            database:         'test_sa_db',
            appUser:          'test_app',
            appPassword:      'AppSecret123!',
            migratorUser:     'test_mig',
            migratorPassword: 'MigSecret123!',
            auditorUser:      'test_aud',
            auditorPassword:  'AudSecret123!',
            host:             '%'
        );

        $this->assertStringContains("CREATE USER IF NOT EXISTS 'test_mig'@'%' IDENTIFIED BY 'MigSecret123!';", $sql);
        $this->assertStringContains("GRANT ALL PRIVILEGES ON `test_sa_db`.* TO 'test_mig'@'%';", $sql);
        $this->assertStringContains("CREATE USER IF NOT EXISTS 'test_app'@'%' IDENTIFIED BY 'AppSecret123!';", $sql);
        $this->assertStringContains("GRANT SELECT, INSERT, UPDATE, DELETE, EXECUTE ON `test_sa_db`.* TO 'test_app'@'%';", $sql);
        $this->assertStringContains("REVOKE UPDATE, DELETE, DROP ON `test_sa_db`.`audit_logs` FROM 'test_app'@'%';", $sql);
        $this->assertStringContains("CREATE USER IF NOT EXISTS 'test_aud'@'%' IDENTIFIED BY 'AudSecret123!';", $sql);
        $this->assertStringContains("GRANT SELECT ON `test_sa_db`.`audit_logs` TO 'test_aud'@'%';", $sql);
        $this->assertStringContains("FLUSH PRIVILEGES;", $sql);
    }

    private function testGrantGeneratorPgsql(): void
    {
        $service = new DatabaseGrantGeneratorService();
        $sql = $service->generate(
            driver:           'pgsql',
            database:         'test_sa_pg',
            appUser:          'test_app',
            appPassword:      'AppSecret123!',
            migratorUser:     'test_mig',
            migratorPassword: 'MigSecret123!',
            auditorUser:      'test_aud',
            auditorPassword:  'AudSecret123!',
            schema:           'public'
        );

        $this->assertStringContains("CREATE USER test_mig WITH PASSWORD 'MigSecret123!';", $sql);
        $this->assertStringContains("GRANT ALL PRIVILEGES ON DATABASE test_sa_pg TO test_mig;", $sql);
        $this->assertStringContains("GRANT ALL PRIVILEGES ON SCHEMA public TO test_mig;", $sql);
        $this->assertStringContains("GRANT CONNECT ON DATABASE test_sa_pg TO test_app;", $sql);
        $this->assertStringContains("GRANT USAGE ON SCHEMA public TO test_app;", $sql);
        $this->assertStringContains("GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO test_app;", $sql);
        $this->assertStringContains("REVOKE UPDATE, DELETE, TRUNCATE ON TABLE public.audit_logs FROM test_app;", $sql);
        $this->assertStringContains("GRANT SELECT ON TABLE public.audit_logs TO test_aud;", $sql);
    }

    private function testGrantGeneratorSqlsrv(): void
    {
        $service = new DatabaseGrantGeneratorService();
        $sql = $service->generate(
            driver:           'sqlsrv',
            database:         'test_sa_mssql',
            appUser:          'test_app',
            appPassword:      'AppSecret123!',
            migratorUser:     'test_mig',
            migratorPassword: 'MigSecret123!',
            auditorUser:      'test_aud',
            auditorPassword:  'AudSecret123!',
            schema:           'dbo'
        );

        $this->assertStringContains("USE [test_sa_mssql];", $sql);
        $this->assertStringContains("ALTER ROLE [db_owner] ADD MEMBER [test_mig];", $sql);
        $this->assertStringContains("ALTER ROLE [db_datareader] ADD MEMBER [test_app];", $sql);
        $this->assertStringContains("ALTER ROLE [db_datawriter] ADD MEMBER [test_app];", $sql);
        $this->assertStringContains("DENY UPDATE, DELETE ON [dbo].[audit_logs] TO [test_app];", $sql);
        $this->assertStringContains("GRANT SELECT ON [dbo].[audit_logs] TO [test_aud];", $sql);
    }

    private function testGrantGeneratorAuditorOmission(): void
    {
        $service = new DatabaseGrantGeneratorService();
        $sql = $service->generate(
            driver:           'mysql',
            database:         'test_sa_db',
            appUser:          'test_app',
            appPassword:      'AppSecret123!',
            migratorUser:     'test_mig',
            migratorPassword: 'MigSecret123!',
            auditorUser:      null,
            auditorPassword:  null
        );

        $this->assertFalse(str_contains($sql, 'Optionaler Revisor'), 'Revisor-Abschnitt bei auditorUser=null weggelassen');
        $this->assertFalse(str_contains($sql, 'test_aud'), 'Kein Auditor-User im SQL');
    }

    private function testCliGenerateDbGrantsExecution(): void
    {
        $cliScript = dirname(__DIR__, 2) . '/bin/generate_db_grants.php';
        $cmd = "php " . escapeshellarg($cliScript) . " --driver=mysql --db=cli_test_db --app-user=cli_app --migrator-user=cli_mig --no-auditor";

        $output = (string) shell_exec($cmd);

        $this->assertStringContains("cli_test_db", $output, 'DB-Name in CLI-Ausgabe');
        $this->assertStringContains("cli_mig", $output, 'Migrator in CLI-Ausgabe');
        $this->assertStringContains("cli_app", $output, 'App-User in CLI-Ausgabe');
        $this->assertStringContains("REVOKE UPDATE, DELETE, DROP", $output, 'REVOKE in CLI-Ausgabe');
    }

    private function testCliGenerateDbGrantsFileWriting(): void
    {
        $outFile = $this->tempDir . '/grants_output.sql';
        $cliScript = dirname(__DIR__, 2) . '/cli/generate_db_grants.php';
        $cmd = "php " . escapeshellarg($cliScript) . " --driver=pgsql --db=file_test_db --output=" . escapeshellarg($outFile);

        shell_exec($cmd);

        $this->assertTrue(file_exists($outFile), 'Output-Datei wurde angelegt');
        $content = (string) file_get_contents($outFile);
        $this->assertStringContains('file_test_db', $content, 'Inhalt der generierten Datei korrekt');
        $this->assertStringContains('REVOKE UPDATE, DELETE, TRUNCATE', $content, 'Audit-Härtung in generierter Datei');
    }

    private function testAuditLogRepositoryAppendOnlyContract(): void
    {
        $ref = new ReflectionClass(AuditLogRepository::class);
        $methods = $ref->getMethods();
        $methodNames = array_map(fn($m) => strtolower($m->getName()), $methods);

        $forbiddenPrefixes = ['update', 'delete', 'truncate', 'drop', 'remove', 'purge'];
        foreach ($methodNames as $name) {
            foreach ($forbiddenPrefixes as $bad) {
                $this->assertFalse(
                    str_starts_with($name, $bad),
                    "AuditLogRepository darf keine {$bad}-Methode besitzen ({$name})"
                );
            }
        }
    }

    private function testGenerateFromDtoAllTiers(): void
    {
        $service = new DatabaseGrantGeneratorService();

        // Stufe A
        $dtoA = new GenerateDatabaseGrantsDto(
            tier: 'a',
            driver: 'mysql',
            database: 'db_a',
            appUser: 'user_a'
        );
        $resA = $service->generateFromDto($dtoA);
        $this->assertSame('a', $resA['tier']);
        $this->assertStringContains('Stufe A', $resA['tier_label']);
        $this->assertStringContains("GRANT ALL PRIVILEGES ON `db_a`.* TO 'user_a'", $resA['sql']);
        $this->assertStringContains('DB_USERNAME=user_a', $resA['env_snippet']);

        // Stufe B
        $dtoB = new GenerateDatabaseGrantsDto(
            tier: 'b',
            driver: 'pgsql',
            database: 'db_b',
            appUser: 'user_b',
            migratorUser: 'mig_b'
        );
        $resB = $service->generateFromDto($dtoB);
        $this->assertSame('b', $resB['tier']);
        $this->assertStringContains('Stufe B', $resB['tier_label']);
        $this->assertStringContains('REVOKE UPDATE, DELETE, TRUNCATE ON TABLE public.audit_logs', $resB['sql']);
        $this->assertStringContains('DB_MIGRATION_USERNAME=mig_b', $resB['env_snippet']);

        // Stufe C
        $dtoC = new GenerateDatabaseGrantsDto(
            tier: 'c',
            driver: 'sqlsrv',
            database: 'db_c',
            appUser: 'user_c',
            migratorUser: 'mig_c',
            auditorUser: 'aud_c'
        );
        $resC = $service->generateFromDto($dtoC);
        $this->assertSame('c', $resC['tier']);
        $this->assertStringContains('Stufe C', $resC['tier_label']);
        $this->assertStringContains('GRANT SELECT ON [dbo].[audit_logs] TO [aud_c]', $resC['sql']);
        $this->assertStringContains('DB_AUDIT_READONLY_USERNAME=aud_c', $resC['env_snippet']);
    }

    private function testGenerateSingleUserAllDrivers(): void
    {
        $service = new DatabaseGrantGeneratorService();

        $mysql = $service->generateSingleUserGrants('mysql', 'my_db', 'my_user', 'MyPass123!');
        $this->assertStringContains("CREATE USER IF NOT EXISTS 'my_user'@'%' IDENTIFIED BY 'MyPass123!';", $mysql);
        $this->assertStringContains("GRANT ALL PRIVILEGES ON `my_db`.* TO 'my_user'@'%';", $mysql);

        $pgsql = $service->generateSingleUserGrants('pgsql', 'pg_db', 'pg_user', 'PgPass123!');
        $this->assertStringContains("CREATE USER pg_user WITH PASSWORD 'PgPass123!';", $pgsql);
        $this->assertStringContains("GRANT ALL PRIVILEGES ON DATABASE pg_db TO pg_user;", $pgsql);

        $sqlsrv = $service->generateSingleUserGrants('sqlsrv', 'ms_db', 'ms_user', 'MsPass123!');
        $this->assertStringContains("USE [ms_db];", $sqlsrv);
        $this->assertStringContains("ALTER ROLE [db_owner] ADD MEMBER [ms_user];", $sqlsrv);
    }

    private function testGenerateEnvSnippetAllTiers(): void
    {
        $service = new DatabaseGrantGeneratorService();

        $envA = $service->generateEnvSnippet('a', 'app_u', 'app_p', null, null, null, null);
        $this->assertStringContains('DB_USERNAME=app_u', $envA);
        $this->assertStringContains('DB_MIGRATION_USERNAME=', $envA);
        $this->assertFalse(str_contains($envA, 'serviceanker_migrator'));

        $envB = $service->generateEnvSnippet('b', 'app_u', 'app_p', 'mig_u', 'mig_p', null, null);
        $this->assertStringContains('DB_USERNAME=app_u', $envB);
        $this->assertStringContains('DB_MIGRATION_USERNAME=mig_u', $envB);
        $this->assertStringContains('DB_AUDIT_READONLY_USERNAME=', $envB);

        $envC = $service->generateEnvSnippet('c', 'app_u', 'app_p', 'mig_u', 'mig_p', 'aud_u', 'aud_p');
        $this->assertStringContains('DB_USERNAME=app_u', $envC);
        $this->assertStringContains('DB_MIGRATION_USERNAME=mig_u', $envC);
        $this->assertStringContains('DB_AUDIT_READONLY_USERNAME=aud_u', $envC);
    }

    private function testHardeningStatusAndVerifyHardening(): void
    {
        $service = new DatabaseGrantGeneratorService();

        // Status DTO testen
        $status = $service->getHardeningStatus();
        $this->assertTrue($status instanceof DatabaseHardeningStatusDto);
        $this->assertTrue(in_array($status->activeTier, ['a', 'b', 'c'], true));
        $this->assertTrue(is_string($status->activeTierLabel));

        // Mock PDO für verifyHardening
        $mockPdo = new class extends \PDO {
            public function __construct() {}
            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false {
                return new class extends \PDOStatement {
                    public function fetchColumn(int $column = 0): mixed {
                        return 42;
                    }
                };
            }
            public function prepare(string $query, array $options = []): \PDOStatement|false {
                return new class extends \PDOStatement {
                    public function execute(?array $params = null): bool {
                        return true;
                    }
                };
            }
            public function beginTransaction(): bool { return true; }
            public function rollBack(): bool { return true; }
            public function exec(string $statement): int|false { return 0; }
        };

        $result = $service->verifyHardening($mockPdo);
        $this->assertTrue($result instanceof DatabaseHardeningStatusDto);
        $this->assertTrue(count($result->checks) >= 5, 'Mindestens 5 Härtungsprüfungen wurden durchgeführt');

        $checkKeys = array_map(fn($c) => $c->key, $result->checks);
        $this->assertTrue(in_array('db_connection', $checkKeys, true), 'db_connection geprüft');
        $this->assertTrue(in_array('audit_select', $checkKeys, true), 'audit_select geprüft');
        $this->assertTrue(in_array('audit_insert', $checkKeys, true), 'audit_insert geprüft');
        $this->assertTrue(in_array('audit_update_deny', $checkKeys, true), 'audit_update_deny geprüft');
        $this->assertTrue(in_array('ddl_restriction', $checkKeys, true), 'ddl_restriction geprüft');
    }

    private function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $exp = var_export($expected, true);
            $act = var_export($actual, true);
            throw new RuntimeException("Assertion failed: {$message}\nExpected: {$exp}\nActual: {$act}");
        }
    }

    private function assertTrue(bool $condition, string $message = ''): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message} (expected true, got false)");
        }
    }

    private function assertFalse(bool $condition, string $message = ''): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException("Assertion failed: {$message} (expected false, got true)");
        }
    }

    private function assertStringContains(string $needle, string $haystack, string $message = ''): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException("Assertion failed: {$message}\nNeedle '{$needle}' not found in:\n{$haystack}");
        }
    }

    private function cleanupDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $files = array_diff(scandir($dir) ?: [], ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            is_dir($path) ? $this->cleanupDir($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}

if (php_sapi_name() === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    (new DatabasePrivilegeHardeningTest())->runAll();
}
