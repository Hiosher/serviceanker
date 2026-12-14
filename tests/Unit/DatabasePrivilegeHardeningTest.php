<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\Database;
use App\Core\Env;
use App\DTOs\Database\DatabaseHardeningCheckItemDto;
use App\DTOs\Database\DatabaseHardeningStatusDto;
use App\DTOs\Database\GenerateDatabaseGrantsDto;
use App\Enums\DeploymentEnvironment;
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
        $this->testDeploymentEnvironmentDetectionAndDefaults();
        $this->testEnvironmentAwareGrantAndInstructionGeneration();
        $this->testCliEnvironmentFlagsAndOutput();
        $this->testDeployScriptsLeastPrivilegeAndReadinessHardening();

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

        $this->assertStringContains("USE `test_sa_db`;", $sql);
        $this->assertStringContains("CREATE USER IF NOT EXISTS 'test_mig'@'%' IDENTIFIED BY 'MigSecret123!';", $sql);
        $this->assertStringContains("GRANT ALL PRIVILEGES ON `test_sa_db`.* TO 'test_mig'@'%' WITH GRANT OPTION;", $sql);
        $this->assertStringContains("CREATE USER IF NOT EXISTS 'test_app'@'%' IDENTIFIED BY 'AppSecret123!';", $sql);
        $this->assertStringContains("REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'test_app'@'%';", $sql);
        $this->assertStringContains("GRANT SELECT, INSERT, EXECUTE ON `test_sa_db`.* TO 'test_app'@'%';", $sql);
        $this->assertStringContains("AND TABLE_NAME <> 'audit_logs'", $sql);
        $this->assertStringContains("GRANT UPDATE, DELETE ON `", $sql);
        $this->assertStringContains("CALL `test_sa_db`.`_sa_grant_least_privilege`();", $sql);
        $this->assertFalse(str_contains($sql, "REVOKE UPDATE, DELETE, DROP ON"), 'Kein fehlerhaftes MySQL Table-REVOKE auf DB-Grant (Error 1147)');
        $this->assertStringContains("CREATE USER IF NOT EXISTS 'test_aud'@'%' IDENTIFIED BY 'AudSecret123!';", $sql);
        $this->assertStringContains("REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'test_aud'@'%';", $sql);
        $this->assertStringContains("GRANT SELECT ON `', REPLACE(v_db, '`', '``'), '`.`audit_logs` TO '", $sql);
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
        $this->assertStringContains("REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'cli_app'@", $output, 'Sauberer Rechte-Reset in CLI-Ausgabe');
        $this->assertStringContains("GRANT SELECT, INSERT, EXECUTE ON `cli_test_db`.*", $output, 'Basis-DML ohne DDL/UPDATE/DELETE auf DB-Ebene');
        $this->assertStringContains("AND TABLE_NAME <> 'audit_logs'", $output, 'Append-Only Ausnahme in CLI-Ausgabe');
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
            /** @var list<string> */
            public array $capturedSql = [];
            public function __construct() {}
            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false {
                $this->capturedSql[] = $query;
                return new class extends \PDOStatement {
                    public function fetchColumn(int $column = 0): mixed {
                        return 42;
                    }
                };
            }
            public function prepare(string $query, array $options = []): \PDOStatement|false {
                $this->capturedSql[] = $query;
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

        $joinedSql = implode("\n", $mockPdo->capturedSql);
        $this->assertStringContains('actor_user_id, entity_type, entity_id, action, old_values, new_values', $joinedSql, 'verifyHardening INSERT nutzt echtes audit_logs-Schema');
        $this->assertStringContains('VALUES (NULL,', $joinedSql, 'verifyHardening INSERT nutzt actor_user_id = NULL wegen FK auf users');
        $this->assertFalse(str_contains($joinedSql, 'user_id, action'), 'Keine veraltete Spalte user_id im INSERT');
    }

    private function testDeploymentEnvironmentDetectionAndDefaults(): void
    {
        $this->assertSame(DeploymentEnvironment::DOCKER_LOCAL, DeploymentEnvironment::fromString('docker-local'));
        $this->assertSame(DeploymentEnvironment::DOCKER_EXTERNAL, DeploymentEnvironment::fromString('docker_external'));
        $this->assertSame(DeploymentEnvironment::LINUX_BARE_METAL, DeploymentEnvironment::fromString('linux'));
        $this->assertSame(DeploymentEnvironment::WINDOWS_IIS, DeploymentEnvironment::fromString('iis'));
        $this->assertSame(null, DeploymentEnvironment::fromString('unknown_env'));

        $this->assertSame('%', DeploymentEnvironment::DOCKER_LOCAL->defaultMysqlHostFilter());
        $this->assertSame('%', DeploymentEnvironment::DOCKER_EXTERNAL->defaultMysqlHostFilter());
        $this->assertSame('localhost', DeploymentEnvironment::LINUX_BARE_METAL->defaultMysqlHostFilter());
        $this->assertSame('localhost', DeploymentEnvironment::WINDOWS_IIS->defaultMysqlHostFilter());

        $this->assertTrue(DeploymentEnvironment::DOCKER_LOCAL->isDocker());
        $this->assertTrue(DeploymentEnvironment::DOCKER_EXTERNAL->isDocker());
        $this->assertFalse(DeploymentEnvironment::LINUX_BARE_METAL->isDocker());
        $this->assertFalse(DeploymentEnvironment::WINDOWS_IIS->isDocker());

        $this->assertSame(
            DeploymentEnvironment::DOCKER_LOCAL,
            DeploymentEnvironment::detectCurrent('mysql', 'db', 'local-db', true, 'Linux', 'Apache')
        );
        $this->assertSame(
            DeploymentEnvironment::DOCKER_EXTERNAL,
            DeploymentEnvironment::detectCurrent('pgsql', 'pg.corp.local', '', true, 'Linux', 'Apache')
        );
        $this->assertSame(
            DeploymentEnvironment::LINUX_BARE_METAL,
            DeploymentEnvironment::detectCurrent('mysql', '127.0.0.1', '', false, 'Linux', 'Apache')
        );
        $this->assertSame(
            DeploymentEnvironment::WINDOWS_IIS,
            DeploymentEnvironment::detectCurrent('sqlsrv', 'localhost', '', false, 'Windows', 'Microsoft-IIS/10.0')
        );
    }

    private function testEnvironmentAwareGrantAndInstructionGeneration(): void
    {
        $service = new DatabaseGrantGeneratorService();

        // Docker Local + MySQL + Stufe B
        $resDockerLocal = $service->generateFromDto(new GenerateDatabaseGrantsDto(
            tier:             'b',
            driver:           'mysql',
            database:         'serviceanker',
            appUser:          'sa_app',
            appPassword:      'RealAppPass99!',
            migratorUser:     'sa_mig',
            migratorPassword: 'RealMigPass99!',
            host:             '%',
            environment:      'docker_local',
        ));

        $this->assertSame('docker_local', $resDockerLocal['environment']);
        $this->assertStringContains("ALTER USER 'sa_app'@'%' IDENTIFIED BY 'RealAppPass99!';", $resDockerLocal['sql'], 'Explizites Runtime-Passwort synchronisiert bestehende Docker-/DB-User');
        $this->assertStringContains("ALTER USER 'sa_mig'@'%' IDENTIFIED BY 'RealMigPass99!';", $resDockerLocal['sql'], 'Explizites Migrator-Passwort synchronisiert bestehende DB-User');
        $this->assertStringContains('docker compose exec -T db sh -c \'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -u root\' < serviceanker_grants.sql', $resDockerLocal['sql']);
        $this->assertStringContains('DB_*-Zeilen in Host-.env ERSETZEN', $resDockerLocal['env_snippet']);
        $this->assertStringContains('docker compose up -d --force-recreate app worker', $resDockerLocal['env_snippet']);
        $this->assertStringContains("'docker compose restart' übernimmt KEINE", $resDockerLocal['env_snippet']);
        $this->assertStringContains('AUTO_MIGRATE=true', $resDockerLocal['env_snippet']);

        $instructions = $resDockerLocal['instructions'];
        $this->assertTrue(isset($instructions['docker_local'], $instructions['docker_external'], $instructions['linux_bare_metal'], $instructions['windows_iis']));

        $dockerLocalSteps = $instructions['docker_local']['steps'];
        $this->assertSame(3, count($dockerLocalSteps));
        $this->assertStringContains('exec -T db sh -c', $dockerLocalSteps[0]['command']);
        $this->assertStringContains('MYSQL_PWD="$MYSQL_ROOT_PASSWORD"', $dockerLocalSteps[0]['command']);
        $this->assertStringContains('docker-compose.prod.yml', (string) $dockerLocalSteps[0]['alt_command']);
        $this->assertStringContains('docker compose up -d --force-recreate app worker', $dockerLocalSteps[1]['command']);
        $this->assertStringContains('keine doppelten DB_PASSWORD-Zeilen', $dockerLocalSteps[1]['description']);
        $this->assertStringContains('docker compose exec app php bin/migrate.php', $dockerLocalSteps[2]['command']);

        // Warnung bei MySQL Host-Filter 'localhost' in Docker & Platzhalter-Passwörtern (und KEIN ALTER USER bei Platzhaltern!)
        $resDockerWarn = $service->generateFromDto(new GenerateDatabaseGrantsDto(
            tier:        'b',
            driver:      'mysql',
            database:    'serviceanker',
            appUser:     'sa_app',
            host:        'localhost',
            environment: 'docker_external',
        ));
        $this->assertFalse(str_contains($resDockerWarn['sql'], "ALTER USER 'sa_app'"), 'Leeres Passwort überschreibt bestehende DB-User nicht mit Beispielpasswort');
        $warnJoined = implode("\n", $resDockerWarn['instructions']['docker_external']['warnings']);
        $this->assertStringContains("Host-Filter 'localhost'", $warnJoined);
        $this->assertStringContains('Beispiel-Passwörter', $warnJoined);
        $this->assertStringContains('AUTO_MIGRATE=true', $warnJoined);

        // Warnung bei docker_local + pgsql
        $pgLocalWarns = implode("\n", $resDockerWarn['instructions']['docker_local']['warnings']);
        // Check with pgsql specifically
        $resPg = $service->generateFromDto(new GenerateDatabaseGrantsDto(
            tier:        'b',
            driver:      'pgsql',
            database:    'sa_pg',
            appUser:     'sa_app',
            migratorUser:'sa_mig',
            environment: 'docker_local',
        ));
        $this->assertStringContains('ausschließlich MySQL 8.4', implode("\n", $resPg['instructions']['docker_local']['warnings']));
        $this->assertStringContains('sudo -u postgres psql -d sa_pg -f serviceanker_grants.sql', $resPg['instructions']['linux_bare_metal']['steps'][0]['command']);
        $this->assertStringContains('chmod 600 .env', $resPg['instructions']['linux_bare_metal']['steps'][1]['command']);
        $this->assertStringContains('Restart-WebAppPool', $resPg['instructions']['windows_iis']['steps'][1]['command']);
    }

    private function testCliEnvironmentFlagsAndOutput(): void
    {
        $cliScript = dirname(__DIR__, 2) . '/bin/generate_db_grants.php';

        // 1. Mit --env=docker-local --env-snippet --instructions auf stdout
        $cmd1 = 'php ' . escapeshellarg($cliScript) . ' --driver=mysql --db=sa_cli --env=docker-local --no-auditor --env-snippet --instructions';
        $out1 = (string) shell_exec($cmd1);
        $this->assertStringContains('docker compose exec -T db sh -c \'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -u root\' < serviceanker_grants.sql', $out1);
        $this->assertStringContains('docker compose up -d --force-recreate app worker', $out1);
        $this->assertStringContains('--- .env-Konfiguration ---', $out1);
        $this->assertStringContains('--- Anleitung (Docker Compose (Integrierte DB: local-db)) ---', $out1);

        // 2. Mit --output schreibt reine SQL-Datei und gibt .env + Anleitung auf stdout aus
        $outFile = $this->tempDir . '/docker_grants.sql';
        $cmd2 = 'php ' . escapeshellarg($cliScript) . ' --driver=mysql --db=sa_cli_out --env=docker-local --output=' . escapeshellarg($outFile);
        $out2 = (string) shell_exec($cmd2);
        $this->assertTrue(file_exists($outFile), 'SQL-Datei wurde erzeugt');
        $fileSql = (string) file_get_contents($outFile);
        $this->assertStringContains('CREATE USER IF NOT EXISTS', $fileSql);
        $this->assertFalse(str_contains($fileSql, '--- .env-Konfiguration ---'), 'SQL-Datei enthält keine Nicht-SQL-Texte');
        $this->assertStringContains('--- .env-Konfiguration ---', $out2);
        $this->assertStringContains('docker compose exec app php bin/migrate.php', $out2);
    }

    private function testDeployScriptsLeastPrivilegeAndReadinessHardening(): void
    {
        $root = dirname(__DIR__, 2);
        $deploySh  = (string) file_get_contents($root . '/deploy.sh');
        $deployPs1 = (string) file_get_contents($root . '/deploy.ps1');
        $migratePhp = (string) file_get_contents($root . '/cli/migrate.php');
        $reportPhp = (string) file_get_contents($root . '/cli/generate_install_report.php');

        // deploy.sh: startet DB zuerst, provisioniert Least-Privilege in 2 Durchläufen (vor & nach Migration), prüft App-Readiness & Report-Sync
        $this->assertStringContains('up -d db', $deploySh, 'deploy.sh muss den integrierten DB-Container zuerst starten.');
        $this->assertStringContains('cli/generate_db_grants.php --driver=mysql --env=docker-local', $deploySh, 'deploy.sh muss Least-Privilege-Grants über cli/generate_db_grants.php provisionieren.');
        $this->assertStringContains('apply_mysql_least_privilege_grants "run"', $deploySh, 'deploy.sh muss Least-Privilege-User vor dem App-Start anlegen (Pass 1).');
        $this->assertStringContains('apply_mysql_least_privilege_grants "exec"', $deploySh, 'deploy.sh muss Tabellen-Grants nach Erst-Migrationen finalisieren (Pass 2).');
        $this->assertStringContains('wait_for_app_ready', $deploySh, 'deploy.sh muss vor der Erfolgsmeldung auf die Web-App-Bereitschaft warten.');
        $this->assertStringContains('http://127.0.0.1:8080/login', $deploySh, 'deploy.sh muss die Erreichbarkeit von /login im App-Container prüfen.');
        $this->assertStringContains('DB_MIGRATION_USERNAME', $deploySh, 'deploy.sh muss vorkonfigurierte DB_MIGRATION_USERNAME-Konten erkennen.');
        $this->assertStringContains('DB_AUDIT_READONLY_USERNAME', $deploySh, 'deploy.sh muss vorkonfigurierte DB_AUDIT_READONLY_USERNAME-Konten erkennen.');
        $this->assertStringContains('cp app:/var/www/html/storage/install/installation_report.md', $deploySh, 'deploy.sh muss den Installationsbericht im Prod-Modus vom Container-Volume kopieren.');
        $this->assertStringContains('extract_initial_admin_passwords', $deploySh, 'deploy.sh muss bei Erstinstallation generierte Admin-Einmalpasswörter auslesen können.');
        $this->assertStringContains('[ -t 1 ] && [ -z "${CI:-}" ] && [ -z "${GITHUB_ACTIONS:-}" ]', $deploySh, 'deploy.sh darf Einmalpasswörter nur im interaktiven Terminal außerhalb von CI ausgeben.');

        // deploy.ps1: Parität zu deploy.sh
        $this->assertStringContains('up -d db', $deployPs1, 'deploy.ps1 muss den integrierten DB-Container zuerst starten.');
        $this->assertStringContains('cli/generate_db_grants.php --driver=mysql --env=docker-local', $deployPs1, 'deploy.ps1 muss Least-Privilege-Grants über cli/generate_db_grants.php provisionieren.');
        $this->assertStringContains('Invoke-ApplyMysqlLeastPrivilegeGrants $composeFileArgs "run"', $deployPs1, 'deploy.ps1 muss Least-Privilege-User vor dem App-Start anlegen (Pass 1).');
        $this->assertStringContains('Invoke-ApplyMysqlLeastPrivilegeGrants $composeFileArgs "exec"', $deployPs1, 'deploy.ps1 muss Tabellen-Grants nach Erst-Migrationen finalisieren (Pass 2).');
        $this->assertStringContains('Wait-ForAppReady', $deployPs1, 'deploy.ps1 muss vor der Erfolgsmeldung auf die Web-App-Bereitschaft warten.');
        $this->assertStringContains('http://127.0.0.1:8080/login', $deployPs1, 'deploy.ps1 muss die Erreichbarkeit von /login im App-Container prüfen.');
        $this->assertStringContains('Get-InitialAdminPasswords', $deployPs1, 'deploy.ps1 muss bei Erstinstallation generierte Admin-Einmalpasswörter auslesen können.');
        $this->assertStringContains('[Console]::IsOutputRedirected', $deployPs1, 'deploy.ps1 darf Einmalpasswörter nur im interaktiven Terminal außerhalb von CI ausgeben.');
        $this->assertTrue(str_starts_with($deployPs1, "\xEF\xBB\xBF"), 'deploy.ps1 muss mit UTF-8-BOM beginnen, damit Windows PowerShell 5.1 Umlaute und Sonderzeichen korrekt dekodiert.');
        $this->assertFalse((bool) preg_match('/[\x{2013}\x{2014}\x{2018}\x{2019}\x{201C}\x{201D}\x{201E}]/u', $deployPs1), 'deploy.ps1 darf keine typografischen Gedankenstriche oder Anführungszeichen enthalten (ParserError-Risiko in Windows PowerShell 5.1).');
        $this->assertStringContains('System.Text.UTF8Encoding($false)', $deployPs1, 'deploy.ps1 muss .env als UTF-8 ohne BOM schreiben.');

        // cli/migrate.php: synchronisiert Revisor-SELECT auf audit_logs und behandelt FLUSH PRIVILEGES Best-Effort
        $this->assertStringContains('DB_AUDIT_READONLY_USERNAME', $migratePhp, 'cli/migrate.php muss Revisor-SELECT-Grants auf audit_logs mit synchronisieren.');
        $this->assertStringContains('GRANT SELECT ON `{$escapedDb}`.`audit_logs`', $migratePhp, 'cli/migrate.php muss SELECT auf audit_logs für den Revisor-User nachziehen.');

        // cli/generate_install_report.php: trennt Runtime-Check & Migrator-DDL unter Least-Privilege und übernimmt APP_KEY aus ENV
        $this->assertStringContains('Database::getMigrationConfig($dbDriver)', $reportPhp, 'cli/generate_install_report.php muss DDL-Prüfungen bei aktivem DB_MIGRATION_USERNAME über den Migrator ausführen.');
        $this->assertStringContains("Env::get('APP_KEY'", $reportPhp, 'cli/generate_install_report.php muss APP_KEY im Container-Modus aus ENV übergeben.');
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
