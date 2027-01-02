<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Database;
use App\Core\DatabaseConnection;
use App\Core\Env;
use App\Core\QueryNormalizer;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\SystemClock;
use App\DTOs\AuditLogFilterDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\TicketFilterDto;
use App\Middleware\MaintenanceModeMiddleware;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\TicketRepository;
use App\Services\AuditLoggerService;
use App\Services\DatabaseMigrationService;
use PDO;
use RuntimeException;
use Throwable;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

final class ExternalDatabaseSupportTest
{
    private int $assertions = 0;
    private string $tempStorageDir;

    public function __construct()
    {
        $this->tempStorageDir = sys_get_temp_dir() . '/sa_test_storage_' . bin2hex(random_bytes(4));
        @mkdir($this->tempStorageDir, 0775, true);
    }

    public function __destruct()
    {
        $this->cleanupDir($this->tempStorageDir);
    }

    public function runAll(): void
    {
        echo "⏳ Starte Tests für F-016: Externe Unternehmens-Datenbanken & Live-Migrationsassistent...\n";

        $this->testDsnFactorySupport();
        $this->testQueryNormalizerIdentifierQuoting();
        $this->testQueryNormalizerDatetimeFunctions();
        $this->testQueryNormalizerPagination();
        $this->testDatabasePaginationHelper();
        $this->testMaintenanceModeLifecycle();
        $this->testTableTransferOrderTopology();
        $this->testMaintenanceModeMiddlewareAccessControl();
        $this->testMigrationsDirectoryParity();
        $this->testEnvFileAtomicUpdate();
        $this->testAuditLogRegistrationOnMigration();
        $this->testRepositoryQueryAnsiPagination();
        $this->testDatabaseConfigurationMasking();

        echo "✅ [OK] ExternalDatabaseSupportTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function testDsnFactorySupport(): void
    {
        // 1. PostgreSQL DSN
        [$dsnPg] = Database::buildDsnAndOptions([
            'driver'   => 'pgsql',
            'host'     => 'pg-cluster.corp.local',
            'port'     => 5432,
            'database' => 'itsm_prod',
            'ssl_mode' => 'require',
        ]);
        $this->assertStringContains('pgsql:host=pg-cluster.corp.local', $dsnPg, 'PostgreSQL Host in DSN');
        $this->assertStringContains('port=5432', $dsnPg, 'PostgreSQL Port in DSN');
        $this->assertStringContains('dbname=itsm_prod', $dsnPg, 'PostgreSQL DB in DSN');
        $this->assertStringContains('sslmode=require', $dsnPg, 'PostgreSQL SSL-Mode in DSN');

        // 2. Microsoft SQL Server DSN
        [$dsnMs] = Database::buildDsnAndOptions([
            'driver'                   => 'sqlsrv',
            'host'                     => 'sql-alwayson.internal',
            'port'                     => 1433,
            'database'                 => 'serviceanker_db',
            'trust_server_certificate' => true,
            'encrypt'                  => true,
        ]);
        $this->assertStringContains('sqlsrv:Server=sql-alwayson.internal,1433', $dsnMs, 'MS-SQL Server & Port in DSN');
        $this->assertStringContains('Database=serviceanker_db', $dsnMs, 'MS-SQL Database in DSN');
        $this->assertStringContains('TrustServerCertificate=true', $dsnMs, 'MS-SQL TrustServerCertificate in DSN');
        $this->assertStringContains('Encrypt=true', $dsnMs, 'MS-SQL Encrypt in DSN');

        // 3. MySQL DSN
        [$dsnMy] = Database::buildDsnAndOptions([
            'driver'   => 'mysql',
            'host'     => '127.0.0.1',
            'port'     => 3306,
            'database' => 'serviceanker',
        ]);
        $this->assertStringContains('mysql:host=127.0.0.1', $dsnMy, 'MySQL Host in DSN');
        $this->assertStringContains('dbname=serviceanker', $dsnMy, 'MySQL DB in DSN');
        $this->assertStringContains('charset=utf8mb4', $dsnMy, 'MySQL Charset in DSN');
    }

    private function testQueryNormalizerIdentifierQuoting(): void
    {
        $sql = "SELECT `id`, `name`, `status` FROM `tickets` WHERE `service_center_id` = 1";

        // In PostgreSQL: Backticks werden zu ANSI-Quotes
        $pgSql = QueryNormalizer::normalize($sql, 'pgsql');
        $this->assertStringContains('SELECT "id", "name", "status" FROM "tickets" WHERE "service_center_id" = 1', $pgSql, 'PG Quoting');

        // In MS-SQL: Backticks werden zu ANSI-Quotes
        $msSql = QueryNormalizer::normalize($sql, 'sqlsrv');
        $this->assertStringContains('SELECT "id", "name", "status" FROM "tickets" WHERE "service_center_id" = 1', $msSql, 'MS-SQL Quoting');

        // In MySQL: bleibt unverändert kompatibel
        $mySql = QueryNormalizer::normalize($sql, 'mysql');
        $this->assertSame($sql, $mySql, 'MySQL Quoting unverändert');
    }

    private function testQueryNormalizerDatetimeFunctions(): void
    {
        $sql = "SELECT `id` FROM `tickets` WHERE `created_at` > UTC_TIMESTAMP() AND `updated_at` < NOW()";

        $msSql = QueryNormalizer::normalize($sql, 'sqlsrv');
        $this->assertStringContains('SYSUTCDATETIME()', $msSql, 'MS-SQL SYSUTCDATETIME normalisiert');
        $this->assertStringContains('GETUTCDATE()', $msSql, 'MS-SQL GETUTCDATE normalisiert');

        $pgSql = QueryNormalizer::normalize($sql, 'pgsql');
        $this->assertStringContains("(NOW() AT TIME ZONE 'UTC')", $pgSql, 'PG UTC Zeitstempel normalisiert');
    }

    private function testQueryNormalizerPagination(): void
    {
        // 1. MySQL LIMIT x OFFSET y -> MS-SQL OFFSET y ROWS FETCH NEXT x ROWS ONLY
        $sql1 = "SELECT id FROM tickets ORDER BY id DESC LIMIT 50 OFFSET 100";
        $ms1 = QueryNormalizer::normalize($sql1, 'sqlsrv');
        $this->assertStringContains('OFFSET 100 ROWS FETCH NEXT 50 ROWS ONLY', $ms1, 'MS-SQL Offset Fetch');

        // 2. MySQL LIMIT x (ohne Offset) mit ORDER BY -> MS-SQL OFFSET 0 ROWS FETCH NEXT x ROWS ONLY
        $sql2 = "SELECT id FROM tickets ORDER BY id ASC LIMIT 25";
        $ms2 = QueryNormalizer::normalize($sql2, 'sqlsrv');
        $this->assertStringContains('OFFSET 0 ROWS FETCH NEXT 25 ROWS ONLY', $ms2, 'MS-SQL Fetch next');

        // 3. ANSI OFFSET x ROWS FETCH NEXT y ROWS ONLY -> MySQL LIMIT y OFFSET x
        $sql3 = "SELECT id FROM tickets ORDER BY id ASC OFFSET 10 ROWS FETCH NEXT 20 ROWS ONLY";
        $my3 = QueryNormalizer::normalize($sql3, 'mysql');
        $this->assertStringContains('LIMIT 20 OFFSET 10', $my3, 'MySQL übersetzt von ANSI');

        // 4. ANSI FETCH NEXT y ROWS ONLY -> MySQL LIMIT y
        $sql4 = "SELECT id FROM tickets ORDER BY id ASC FETCH NEXT 15 ROWS ONLY";
        $my4 = QueryNormalizer::normalize($sql4, 'mysql');
        $this->assertStringContains('LIMIT 15', $my4, 'MySQL übersetzt FETCH NEXT zu LIMIT');
    }

    private function testDatabasePaginationHelper(): void
    {
        $pgPag = Database::formatPagination(20, 10, 'pgsql');
        $this->assertSame('OFFSET 20 ROWS FETCH NEXT 10 ROWS ONLY', $pgPag, 'PG formatPagination');

        $msPag = Database::formatPagination(0, 50, 'sqlsrv');
        $this->assertSame('OFFSET 0 ROWS FETCH NEXT 50 ROWS ONLY', $msPag, 'MS-SQL formatPagination');

        $myPag = Database::formatPagination(15, 5, 'mysql');
        $this->assertSame('LIMIT 5 OFFSET 15', $myPag, 'MySQL formatPagination');
    }

    private function testMaintenanceModeLifecycle(): void
    {
        $flagFile = $this->tempStorageDir . '/maintenance.flag';
        $service = new DatabaseMigrationService(null, $this->tempStorageDir, $flagFile);

        $this->assertTrue(!$service->isMaintenanceMode(), 'Initial kein Wartungsmodus');

        // Aktivieren
        $service->setMaintenanceMode(true, 'Test-Migration auf AlwaysOn Cluster', 42);
        $this->assertTrue($service->isMaintenanceMode(), 'Wartungsmodus ist aktiv');
        $this->assertTrue(file_exists($flagFile), 'Flag-Datei existiert auf Platte');

        $details = $service->getMaintenanceDetails();
        $this->assertTrue(is_array($details), 'Details als Array vorhanden');
        $this->assertSame('Test-Migration auf AlwaysOn Cluster', $details['reason'] ?? '', 'Grund übereinstimmend');
        $this->assertSame(42, $details['actor_user_id'] ?? 0, 'Actor User ID übereinstimmend');

        // Deaktivieren
        $service->setMaintenanceMode(false);
        $this->assertTrue(!$service->isMaintenanceMode(), 'Wartungsmodus erfolgreich beendet');
        $this->assertTrue(!file_exists($flagFile), 'Flag-Datei wurde gelöscht');
    }

    private function testTableTransferOrderTopology(): void
    {
        $service = new DatabaseMigrationService();
        $order = $service->getTableTransferOrder();

        $this->assertSame(159, count($order), 'Genau 159 Tabellen im geordneten ETL-Transfer');
        $idxDataAccessPolicies = array_search('data_access_policies', $order, true);
        $idxRolesF134 = array_search('roles', $order, true);
        $idxUsersF134 = array_search('users', $order, true);
        $this->assertTrue($idxDataAccessPolicies !== false && $idxRolesF134 !== false && $idxRolesF134 < $idxDataAccessPolicies, 'roles muss vor data_access_policies übertragen werden');
        $this->assertTrue($idxDataAccessPolicies !== false && $idxUsersF134 !== false && $idxUsersF134 < $idxDataAccessPolicies, 'users muss vor data_access_policies übertragen werden');
        $idxScF127 = array_search('service_centers', $order, true);
        $idxIntakeAreasF127 = array_search('incident_intake_areas', $order, true);
        $idxCatalogItemsF127 = array_search('service_catalog_items', $order, true);
        $this->assertTrue($idxScF127 !== false && $idxIntakeAreasF127 !== false && $idxScF127 < $idxIntakeAreasF127, 'service_centers muss vor incident_intake_areas übertragen werden');
        $this->assertTrue($idxCatalogItemsF127 !== false && $idxIntakeAreasF127 < $idxCatalogItemsF127, 'incident_intake_areas muss vor service_catalog_items übertragen werden');
        $idxLocations = array_search('locations', $order, true);
        $idxUsersF126 = array_search('users', $order, true);
        $idxCisF126 = array_search('configuration_items', $order, true);
        $idxCiUserAssignments = array_search('ci_user_assignments', $order, true);
        $this->assertTrue($idxLocations !== false && $idxUsersF126 !== false && $idxLocations < $idxUsersF126, 'locations muss vor users übertragen werden');
        $this->assertTrue($idxLocations !== false && $idxCisF126 !== false && $idxLocations < $idxCisF126, 'locations muss vor configuration_items übertragen werden');
        $this->assertTrue($idxCisF126 !== false && $idxCiUserAssignments !== false && $idxCisF126 < $idxCiUserAssignments, 'configuration_items muss vor ci_user_assignments übertragen werden');
        $idxTicketsF117 = array_search('tickets', $order, true);
        $idxTicketFollowUps = array_search('ticket_follow_ups', $order, true);
        $this->assertTrue($idxTicketsF117 !== false && $idxTicketFollowUps !== false && $idxTicketsF117 < $idxTicketFollowUps, 'tickets muss vor ticket_follow_ups übertragen werden');
        $idxTicketAliases = array_search('ticket_number_aliases', $order, true);
        $this->assertTrue($idxTicketsF117 !== false && $idxTicketAliases !== false && $idxTicketsF117 < $idxTicketAliases, 'tickets muss vor ticket_number_aliases übertragen werden');
        $idxMailIngestLogs = array_search('mail_ingest_logs', $order, true);
        $idxMailQuarAtt = array_search('mail_quarantine_attachments', $order, true);
        $this->assertTrue($idxMailIngestLogs !== false && $idxMailQuarAtt !== false && $idxMailIngestLogs < $idxMailQuarAtt, 'mail_ingest_logs muss vor mail_quarantine_attachments übertragen werden');
        $this->assertTrue(!in_array('data_transfer_profiles', $order, true), 'Geistertabelle data_transfer_profiles nicht in TRANSFER_ORDER');
        $this->assertTrue(!in_array('data_transfer_logs', $order, true), 'Geistertabelle data_transfer_logs nicht in TRANSFER_ORDER');
        $this->assertTrue(!in_array('system_modules', $order, true), 'Geistertabelle system_modules nicht in TRANSFER_ORDER');

        // Abhängigkeitsprüfungen (Foreign Key Reihenfolge)
        $idxRoles = array_search('roles', $order, true);
        $idxUsers = array_search('users', $order, true);
        $idxDeputies = array_search('user_deputies', $order, true);
        $idxPgr = array_search('permission_grant_requests', $order, true);
        $idxDeploymentTypes = array_search('change_deployment_types', $order, true);
        $idxChangeTemplates = array_search('change_templates', $order, true);
        $idxChanges = array_search('changes', $order, true);
        $idxTickets = array_search('tickets', $order, true);
        $idxWorkflowSteps = array_search('ticket_workflow_steps', $order, true);
        $idxComments = array_search('ticket_comments', $order, true);
        $idxAttachments = array_search('ticket_attachments', $order, true);
        $idxServiceCenters = array_search('service_centers', $order, true);
        $idxCatalog = array_search('service_catalog_items', $order, true);
        $idxCmdb = array_search('configuration_items', $order, true);
        $idxIrmConnectors = array_search('irm_provisioning_connectors', $order, true);
        $idxEntitlements = array_search('irm_entitlements', $order, true);
        $idxIrmQueue = array_search('irm_provisioning_queue', $order, true);

        $this->assertTrue($idxCmdb < $idxIrmConnectors && $idxIrmConnectors < $idxEntitlements, 'irm_provisioning_connectors muss nach configuration_items und vor irm_entitlements übertragen werden');
        $this->assertTrue($idxTickets < $idxIrmQueue, 'tickets muss vor irm_provisioning_queue übertragen werden');

        $this->assertTrue($idxDeploymentTypes < $idxChangeTemplates, 'change_deployment_types muss vor change_templates übertragen werden');
        $this->assertTrue($idxChangeTemplates < $idxChanges, 'change_templates muss vor changes übertragen werden');
        $this->assertTrue($idxWorkflowSteps > $idxTickets, 'ticket_workflow_steps muss nach tickets übertragen werden');
        $this->assertTrue($idxPgr > $idxUsers, 'permission_grant_requests muss nach users übertragen werden');

        $this->assertTrue($idxRoles < $idxUsers, 'roles muss vor users geladen werden');
        $this->assertTrue($idxServiceCenters < $idxUsers, 'service_centers muss vor users geladen werden');
        $this->assertTrue($idxUsers < $idxTickets, 'users muss vor tickets geladen werden');
        $this->assertTrue($idxDeputies > $idxUsers, 'user_deputies muss nach users geladen werden');
        $this->assertTrue($idxCatalog < $idxTickets, 'catalog muss vor tickets geladen werden');
        $this->assertTrue($idxTickets < $idxComments, 'tickets muss vor comments geladen werden');
        $this->assertTrue($idxComments < $idxAttachments, 'comments muss vor attachments geladen werden');
        $this->assertTrue($idxCmdb < $idxEntitlements, 'cmdb muss vor irm_entitlements geladen werden');
        $this->assertTrue($idxEntitlements < $idxIrmQueue, 'entitlements muss vor irm_provisioning_queue geladen werden');
    }

    private function testMaintenanceModeMiddlewareAccessControl(): void
    {
        $flagFile = $this->tempStorageDir . '/test_maintenance.flag';
        file_put_contents($flagFile, json_encode(['active' => true, 'reason' => 'Unit-Test']));

        try {
            $middleware = new MaintenanceModeMiddleware($flagFile);

            // 1. Admin darf passieren
            Session::set('role_slug', 'admin');
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REQUEST_URI'] = '/tickets';
            $request = new Request();
            $this->assertTrue($middleware->isAllowed($request), 'Admin darf während Wartung auf /tickets zugreifen');

            // 2. Erlaubte Pfade (/login, /api/admin/database)
            Session::set('role_slug', 'agent');
            $_SERVER['REQUEST_URI'] = '/login';
            $loginReq = new Request();
            $this->assertTrue($middleware->isAllowed($loginReq), 'Login-Pfad ist erlaubt');

            $_SERVER['REQUEST_URI'] = '/api/admin/database/test-connection';
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $apiReq = new Request();
            $this->assertTrue($middleware->isAllowed($apiReq), 'Database API ist erlaubt');

            // 3. Regulärer Agent auf /tickets wird blockiert
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REQUEST_URI'] = '/tickets';
            $ticketReq = new Request();
            $this->assertTrue(!$middleware->isAllowed($ticketReq), 'Regulärer Agent wird während Wartung blockiert');

            // 4. Requester auf /tickets wird blockiert
            Session::set('role_slug', 'requester');
            $this->assertTrue(!$middleware->isAllowed($ticketReq), 'Requester wird während Wartung blockiert');

        } finally {
            if (file_exists($flagFile)) {
                @unlink($flagFile);
            }
        }
    }

    private function testMigrationsDirectoryParity(): void
    {
        $base = dirname(__DIR__, 2) . '/database/migrations';
        $mysqlFiles = glob($base . '/mysql/*.sql') ?: [];
        $sqlsrvFiles = glob($base . '/sqlsrv/*.sql') ?: [];
        $pgsqlFiles = glob($base . '/pgsql/*.sql') ?: [];

        $this->assertSame(count($mysqlFiles), count($sqlsrvFiles), 'Gleiche Anzahl Migrationsdateien MySQL vs SQLSRV');
        $this->assertSame(count($mysqlFiles), count($pgsqlFiles), 'Gleiche Anzahl Migrationsdateien MySQL vs PGSQL');
        $this->assertTrue(count($mysqlFiles) >= 25, 'Mindestens 25 Migrationsdateien vorhanden');

        // Berechtigungs-Migration 026 prüfen
        $permSql = file_get_contents($base . '/026_create_external_database_permissions.sql');
        $this->assertStringContains('admin.database.manage', $permSql, 'Permission-Slug in Migration 026 enthalten');
    }

    private function testEnvFileAtomicUpdate(): void
    {
        $tempEnv = $this->tempStorageDir . '/.env.test';
        file_put_contents($tempEnv, "APP_ENV=production\nDB_DRIVER=mysql\nDB_HOST=127.0.0.1\nDB_PORT=3306\nDB_DATABASE=sa_old\nCOMPOSE_PROFILES=local-db\n");

        $service = new DatabaseMigrationService(null, $this->tempStorageDir);
        // Wir nutzen Reflektion oder überschreiben den Pfad temporär
        $method = new \ReflectionMethod(DatabaseMigrationService::class, 'updateEnvFile');
        $prop = new \ReflectionProperty(DatabaseMigrationService::class, 'basePath');

        $oldBase = $prop->getValue($service);
        $prop->setValue($service, $this->tempStorageDir);

        // Umbenennen für Test
        rename($tempEnv, $this->tempStorageDir . '/.env');

        $written = $method->invoke($service, [
            'driver'                   => 'sqlsrv',
            'host'                     => 'db-cluster.corp.net',
            'port'                     => 1433,
            'database'                 => 'sa_enterprise',
            'username'                 => 'sa_app_user',
            'password'                 => 'SuperSecret123!',
            'trust_server_certificate' => true,
            'encrypt'                  => true,
        ]);

        $this->assertTrue($written === true, 'updateEnvFile liefert true bei beschreibbarer .env');
        $updatedContent = file_get_contents($this->tempStorageDir . '/.env');
        $this->assertStringContains('DB_DRIVER=sqlsrv', $updatedContent, 'Treiber auf sqlsrv umgeschrieben');
        $this->assertStringContains('DB_HOST=db-cluster.corp.net', $updatedContent, 'Host umgeschrieben');
        $this->assertStringContains('DB_PORT=1433', $updatedContent, 'Port umgeschrieben');
        $this->assertStringContains('DB_DATABASE=sa_enterprise', $updatedContent, 'DB umgeschrieben');
        $this->assertStringContains('DB_USERNAME=sa_app_user', $updatedContent, 'User umgeschrieben');
        $this->assertStringContains('COMPOSE_PROFILES=', $updatedContent, 'local-db Profil entfernt');
        $this->assertStringContains('DB_TRUST_SERVER_CERTIFICATE=true', $updatedContent, 'Trust cert umgeschrieben');

        // Schreibgeschützte .env simulieren
        chmod($this->tempStorageDir . '/.env', 0444);
        try {
            $readOnlyWrite = $method->invoke($service, [
                'driver'   => 'mysql',
                'host'     => '127.0.0.1',
                'port'     => 3306,
                'database' => 'sa_ro',
                'username' => 'sa_ro_u',
                'password' => 'Pass123!',
            ]);
            if (function_exists('posix_geteuid') && posix_geteuid() !== 0) {
                $this->assertTrue($readOnlyWrite === false, 'updateEnvFile liefert false bei schreibgeschützter .env');
            }
        } finally {
            @chmod($this->tempStorageDir . '/.env', 0644);
        }

        $prop->setValue($service, $oldBase);
    }

    private function testAuditLogRegistrationOnMigration(): void
    {
        // Mock-Audit-Service
        $auditLogged = false;
        $mockRepo = new class extends AuditLogRepository {
            public bool $inserted = false;
            public function __construct() {}
            public function insert(RecordAuditLogDto $dto, \DateTimeImmutable $now): int {
                $this->inserted = true;
                if ($dto->action === 'database.migrated' && $dto->entityType === 'system_database') {
                    return 999;
                }
                return 0;
            }
        };

        $auditService = new AuditLoggerService($mockRepo, new SystemClock());
        $migrationService = new DatabaseMigrationService($auditService, $this->tempStorageDir);

        // Validierung mit Mock-Verbindung
        $res = $migrationService->validateAndFinalize(
            [
                'driver'   => 'pgsql',
                'host'     => 'postgres.corp.local',
                'database' => 'itsm',
                'port'     => 5432,
            ],
            1,
            '10.0.0.1',
            'PHPUnit/Test',
            new class extends PDO {
                public function __construct() {}
                public function prepare(string $query, array $options = []): \PDOStatement|false {
                    return new class extends \PDOStatement {
                        public function execute(?array $params = null): bool { return true; }
                        public function fetchColumn(int $column = 0): mixed { return 0; }
                    };
                }
            },
            new class extends PDO {
                public function __construct() {}
                public function prepare(string $query, array $options = []): \PDOStatement|false {
                    return new class extends \PDOStatement {
                        public function execute(?array $params = null): bool { return true; }
                        public function fetchColumn(int $column = 0): mixed { return 0; }
                    };
                }
            }
        );

        $this->assertTrue($res['success'], 'Finalize mit gleichen Zählerwerten erfolgreich');
        $this->assertTrue($mockRepo->inserted, 'Audit-Eintrag für database.migrated wurde generiert');
    }

    private function testRepositoryQueryAnsiPagination(): void
    {
        // TicketRepository Pagination prüfen
        $ticketRepo = new TicketRepository(new class extends PDO {
            public string $lastSql = '';
            public function __construct() {}
            public function prepare(string $q, array $o = []): \PDOStatement|false {
                $this->lastSql = $q;
                return new class extends \PDOStatement {
                    public function execute(?array $p = null): bool { return true; }
                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return false; }
                };
            }
        });

        $filter = new TicketFilterDto(limit: 25, offset: 50);
        $ticketRepo->findByFilter($filter);
        $refProp = new \ReflectionProperty(TicketRepository::class, 'pdo');
        $pdoMock = $refProp->getValue($ticketRepo);

        $this->assertStringContains('OFFSET 50 ROWS FETCH NEXT 25 ROWS ONLY', $pdoMock->lastSql, 'TicketRepository nutzt ANSI Pagination');

        // AuditLogRepository Pagination prüfen
        $auditRepo = new AuditLogRepository(new class extends PDO {
            public string $lastSql = '';
            public function __construct() {}
            public function prepare(string $q, array $o = []): \PDOStatement|false {
                $this->lastSql = $q;
                return new class extends \PDOStatement {
                    public function execute(?array $p = null): bool { return true; }
                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return false; }
                };
            }
        });

        $aFilter = new AuditLogFilterDto(limit: 30, offset: 60);
        $auditRepo->findByFilter($aFilter);
        $refPropA = new \ReflectionProperty(AuditLogRepository::class, 'pdo');
        $pdoMockA = $refPropA->getValue($auditRepo);

        $this->assertStringContains('OFFSET 60 ROWS FETCH NEXT 30 ROWS ONLY', $pdoMockA->lastSql, 'AuditLogRepository nutzt ANSI Pagination');
    }

    private function testDatabaseConfigurationMasking(): void
    {
        // 1. Host-Maskierung
        $this->assertSame('dat***.com', DatabaseMigrationService::maskHost('database.com'), 'Host database.com');
        $this->assertSame('dat***.com', DatabaseMigrationService::maskHost('database.example.com'), 'Host database.example.com');
        $this->assertSame('dat***.com', DatabaseMigrationService::maskHost('data.com'), 'Host data.com');
        $this->assertSame('db***.de', DatabaseMigrationService::maskHost('db.hosting.de'), 'Host db.hosting.de');
        $this->assertSame('127.***.1', DatabaseMigrationService::maskHost('127.0.0.1'), 'Host 127.0.0.1');
        $this->assertSame('192.***.100', DatabaseMigrationService::maskHost('192.168.1.100'), 'Host 192.168.1.100');
        $this->assertSame('loc***st', DatabaseMigrationService::maskHost('localhost'), 'Host localhost');
        $this->assertSame('d***b', DatabaseMigrationService::maskHost('db'), 'Host db');

        // 2. Datenbank- und Benutzernamen-Maskierung
        $this->assertSame('db***12', DatabaseMigrationService::maskIdentifier('db12345612'), 'Identifier db12345612');
        $this->assertSame('db***12', DatabaseMigrationService::maskIdentifier('db_customer_12'), 'Identifier db_customer_12');
        $this->assertSame('db***12', DatabaseMigrationService::maskIdentifier('db12'), 'Identifier db12');
        $this->assertSame('se***er', DatabaseMigrationService::maskIdentifier('serviceanker'), 'Identifier serviceanker');
        $this->assertSame('se***er', DatabaseMigrationService::maskIdentifier('serviceanker_user'), 'Identifier serviceanker_user');
        $this->assertSame('ro***ot', DatabaseMigrationService::maskIdentifier('root'), 'Identifier root');
        $this->assertSame('s***', DatabaseMigrationService::maskIdentifier('sa'), 'Identifier sa');

        // 3. Maskiertes Gesamt-Array
        $service = new DatabaseMigrationService();
        $masked = $service->getMaskedActiveDatabaseInfo();
        $this->assertTrue(is_array($masked), 'getMaskedActiveDatabaseInfo liefert ein Array');
        $this->assertTrue(isset($masked['driver']), 'driver vorhanden');
        $this->assertTrue(isset($masked['host']), 'host vorhanden');
        $this->assertTrue(isset($masked['port']), 'port vorhanden');
        $this->assertTrue(isset($masked['database']), 'database vorhanden');
        $this->assertTrue(isset($masked['username']), 'username vorhanden');
        $this->assertTrue(isset($masked['environment']), 'environment vorhanden');
        $this->assertTrue(isset($masked['environment_label']), 'environment_label vorhanden');
        $this->assertTrue(isset($masked['is_docker']), 'is_docker vorhanden');
        $this->assertTrue(isset($masked['env_writable']), 'env_writable vorhanden');
        $this->assertStringContains('***', $masked['host'], 'host ist maskiert');
        $this->assertStringContains('***', $masked['database'], 'database ist maskiert');
        $this->assertStringContains('***', $masked['username'], 'username ist maskiert');
    }

    private function cleanupDir(string $dir): void
    {
        if (!is_dir($dir)) return;
        $files = scandir($dir) ?: [];
        foreach ($files as $f) {
            if ($f === '.' || $f === '..') continue;
            $path = $dir . '/' . $f;
            if (is_dir($path)) {
                $this->cleanupDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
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

    private function assertStringContains(string $needle, string $haystack, string $message = ''): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException("Assertion failed: {$message}\nNeedle '{$needle}' not found in:\n{$haystack}");
        }
    }
}

(new ExternalDatabaseSupportTest())->runAll();
