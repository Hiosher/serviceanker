<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\DemoMode;
use App\Core\Env;
use App\Core\MarkdownHelper;
use App\Core\SystemClock;
use App\DTOs\ExportExecutionRequestDto;
use App\DTOs\FieldMappingItemDto;
use App\DTOs\ImportPreviewRequestDto;
use App\DTOs\SaveImportExportTemplateDto;
use App\DTOs\UpdateDualControlPermissionsDto;
use App\DTOs\UpdateRolePermissionsDto;
use App\Enums\ExportFormat;
use App\Enums\ImportExportDomain;
use App\Enums\ImportExportType;
use App\Enums\ImportMode;
use App\Enums\ImportTransactionMode;
use App\Enums\UserRole;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ValidationException;
use App\Models\ImportExportTemplate;
use App\Models\Role;
use App\Repositories\AuditLogRepository;
use App\Repositories\ImportExportTemplateRepository;
use App\Repositories\ImportJobRepository;
use App\Repositories\PermissionGrantRequestRepository;
use App\Repositories\PermissionRepository;
use App\Repositories\RoleRepository;
use App\Repositories\UserRepository;
use App\Services\AuditLoggerService;
use App\Services\DatabaseGrantGeneratorService;
use App\Services\DatabaseMigrationService;
use App\Services\ExportService;
use App\Services\ImportExport\CsvParser;
use App\Services\ImportExport\DomainImportExportHandlerInterface;
use App\Services\ImportExport\ImportExportRegistry;
use App\Services\ImportExport\JsonParser;
use App\Services\ImportExport\ValidationResultDto;
use App\Services\ImportExportTemplateService;
use App\Services\ImportService;
use App\Services\RoleService;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;
use PDOStatement;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\Wave4StubStmt')) {
    final class Wave4StubStmt extends PDOStatement
    {
        /** @var list<array<string, mixed>> */
        private array $rows;

        /**
         * @param list<array<string, mixed>> $rows
         */
        public function __construct(
            private Wave4StubPdo $owner,
            private string $sql,
            array $rows = [],
        ) {
            $this->rows = $rows;
        }

        public function execute(?array $params = null): bool
        {
            $this->owner->executed[] = ['sql' => $this->sql, 'params' => $params ?? []];
            if ($this->owner->resolver !== null) {
                $resolved = ($this->owner->resolver)($this->sql, $params ?? []);
                if (is_array($resolved)) {
                    $this->rows = $resolved;
                }
            }
            return true;
        }

        public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
        {
            return array_shift($this->rows) ?? false;
        }

        public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
        {
            return $this->rows;
        }

        public function fetchColumn(int $column = 0): mixed
        {
            $row = $this->fetch();
            if (!is_array($row)) {
                return false;
            }
            $vals = array_values($row);
            return $vals[$column] ?? false;
        }

        public function rowCount(): int
        {
            return 1;
        }
    }
}

if (!class_exists('Tests\Unit\Wave4StubPdo')) {
    final class Wave4StubPdo extends PDO
    {
        /** @var list<array{sql: string, params: array<mixed>}> */
        public array $executed = [];
        public ?\Closure $resolver = null;
        private bool $inTx = false;

        public function __construct() {}

        public function beginTransaction(): bool
        {
            $this->inTx = true;
            return true;
        }

        public function commit(): bool
        {
            $this->inTx = false;
            return true;
        }

        public function rollBack(): bool
        {
            $this->inTx = false;
            return true;
        }

        public function inTransaction(): bool
        {
            return $this->inTx;
        }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            return new Wave4StubStmt($this, $query);
        }

        public function lastInsertId(?string $name = null): string|false
        {
            return '42';
        }
    }
}

/**
 * Regressionstests für das Security-Audit Phase 4 – Welle 4
 * (SA-L01 bis SA-L09 sowie SA-I01 Multi-DBMS-Portabilität & Limit-Clamping).
 */
final class SecurityAuditPhase4Wave4Test
{
    private int $passed = 0;
    private int $failed = 0;
    private string $rootDir;

    public function __construct()
    {
        $this->rootDir = dirname(__DIR__, 2);
    }

    public function runAll(): void
    {
        echo "=== SecurityAuditPhase4Wave4Test (Welle 4: Hygiene, Markdown, Infra & Docs) ===\n";

        $this->testSaL01DatabaseMigrationEnvQuotingAndMysqlGrantEscaping();
        $this->testSaL02RoleServiceDemoDualControlSubsetParityAndRoutes();
        $this->testSaL03ImportExportTemplateTypeValidationAndModuleGuard();
        $this->testSaL04VulnerabilityVerifyTlsForcedAndMailAdminScoping();
        $this->testSaL05MarkdownHelperRelOrderBackslashAndCodeBlockSafety();
        $this->testSaL06DockerIgnoreAndLoopbackBindDefault();
        $this->testSaL07LinuxSbomHttpsDefaultGlobHardeningAndDeployPs1();
        $this->testSaL08SidebarCookieConditionalSecureFlag();
        $this->testSaL09FeedbackRateLimitKbOracleAndProcurementFallback();
        $this->testSaI01MultiDbmsPortabilityAndLimitClamping();

        echo "\nErgebnis SecurityAuditPhase4Wave4Test: {$this->passed} bestanden, {$this->failed} fehlgeschlagen.\n";
        if ($this->failed > 0) {
            exit(1);
        }
    }

    private function assert(bool $condition, string $message): void
    {
        if ($condition) {
            $this->passed++;
            echo "  [OK] {$message}\n";
        } else {
            $this->failed++;
            echo "  [FAIL] {$message}\n";
        }
    }

    private function testSaL01DatabaseMigrationEnvQuotingAndMysqlGrantEscaping(): void
    {
        echo "\n-- SA-L01: .env-Quoting, Host-Validierung & MySQL-SQL-Escaping --\n";

        $tmpDir = sys_get_temp_dir() . '/sa_wave4_env_' . bin2hex(random_bytes(4));
        mkdir($tmpDir, 0700, true);
        $envFile = $tmpDir . '/.env';
        file_put_contents($envFile, "DB_DRIVER=mysql\nDB_HOST=db\nDB_PORT=3306\nDB_DATABASE=serviceanker\nDB_USERNAME=app\nDB_PASSWORD=old\n");

        $origEnvValues = [];
        foreach (['DB_DRIVER', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'] as $k) {
            $origEnvValues[$k] = getenv($k);
        }

        try {
            $service = new DatabaseMigrationService(null, $tmpDir);
            $ok = $service->updateEnvFile([
                'driver'   => 'mysql',
                'host'     => '127.0.0.1',
                'port'     => 3306,
                'database' => 'serviceanker',
                'username' => 'sa_user',
                'password' => 'p#ss $with "quotes" \\slash',
            ]);
            $this->assert($ok === true, 'SA-L01: DatabaseMigrationService::updateEnvFile() akzeptiert Passwort mit Sonderzeichen');
            $written = (string) file_get_contents($envFile);
            $this->assert(
                str_contains($written, 'DB_PASSWORD="p#ss \$with \"quotes\" \\\\slash"'),
                'SA-L01: Sonderzeichen (#, $, ", \\, Leerzeichen) werden in .env sauber in doppelte Anführungszeichen gequotet'
            );
            $this->assert(
                str_contains($written, "DB_HOST=127.0.0.1\n"),
                'SA-L01: Einfache Werte ohne Sonderzeichen bleiben unquoted'
            );
        } finally {
            @unlink($envFile);
            @rmdir($tmpDir);
            foreach ($origEnvValues as $k => $v) {
                if ($v === false) {
                    putenv($k);
                    unset($_ENV[$k]);
                } else {
                    putenv("{$k}={$v}");
                    $_ENV[$k] = $v;
                }
            }
        }

        $grantService = new DatabaseGrantGeneratorService();
        $sql = $grantService->generateMysql(
            database: 'serviceanker',
            appUser: 'sa_app',
            appPassword: "pass'word\\test\r\n",
            migratorUser: 'sa_mig',
            migratorPassword: "mig'pass",
            host: '%',
        );
        $this->assert(
            str_contains($sql, "IDENTIFIED BY 'pass''word\\\\test'") && !str_contains($sql, "\\'"),
            'SA-L01: DatabaseGrantGeneratorService::escapeMysqlString() nutzt standardkonformes \'\'-Doubling statt Backslash-Escaping für Apostrophe'
        );

        $migCtrlSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/Api/DatabaseMigrationApiController.php');
        $this->assert(
            str_contains($migCtrlSrc, "trim((string) (\$src['host'] ?? ''))") && str_contains($migCtrlSrc, "if (\$host === '')"),
            'SA-L01: DatabaseMigrationApiController prüft leeren Datenbank-Host fail-closed'
        );
    }

    private function testSaL02RoleServiceDemoDualControlSubsetParityAndRoutes(): void
    {
        echo "\n-- SA-L02: DemoMode SSO-Test, 4AP-Demo-Sperre, Subset-Parität & Modul-Routen --\n";

        $origDemo = getenv('APP_DEMO_MODE');
        putenv('APP_DEMO_MODE=true');
        $_ENV['APP_DEMO_MODE'] = 'true';
        try {
            $this->assert(
                DemoMode::isBlockedIntegrationRequest('POST', '/api/security/sso/test') === true,
                'SA-L02: DemoMode blockiert POST /api/security/sso/test'
            );

            $pdo = new Wave4StubPdo();
            $roleService = new RoleService(
                pdo:                       $pdo,
                roleRepository:            new RoleRepository($pdo),
                permissionRepository:      new PermissionRepository($pdo),
                auditLogger:               new AuditLoggerService(new AuditLogRepository($pdo), new SystemClock()),
                clock:                     new SystemClock(),
                permissionGrantRepository: new PermissionGrantRequestRepository($pdo),
                userRepository:            new UserRepository($pdo),
            );

            $blockedInDemo = false;
            try {
                $roleService->updateDualControlPermissions(new UpdateDualControlPermissionsDto(
                    dualControlSlugs: ['role.manage'],
                    actorUserId:      1,
                ));
            } catch (ValidationException) {
                $blockedInDemo = true;
            }
            $this->assert($blockedInDemo, 'SA-L02: RoleService::updateDualControlPermissions() blockiert Schreibzugriffe im Demo-Modus');
        } finally {
            if ($origDemo === false) {
                putenv('APP_DEMO_MODE');
                unset($_ENV['APP_DEMO_MODE']);
            } else {
                putenv("APP_DEMO_MODE={$origDemo}");
                $_ENV['APP_DEMO_MODE'] = $origDemo;
            }
        }

        // Delegiertes role.manage: Darf keine Rolle verändern, die Rechte außerhalb der eigenen Berechtigungen enthält
        $pdo2 = new Wave4StubPdo();
        $customRole = new Role(
            id:          99,
            slug:        'custom_ops',
            name:        'Custom Ops',
            description: null,
            baseRole:    UserRole::AGENT,
            isSystem:    false,
            createdAt:   new DateTimeImmutable('2026-01-01 00:00:00', new DateTimeZone('UTC')),
        );
        $mockRoleRepo = new class($pdo2, $customRole) extends RoleRepository {
            public function __construct(PDO $pdo, private Role $role)
            {
                parent::__construct($pdo);
            }
            public function findById(int $id): ?Role
            {
                return $id === $this->role->id ? $this->role : null;
            }
            public function findPermissionSlugsByRoleId(int $roleId): array
            {
                return ['ticket.work', 'cmdb.manage'];
            }
        };
        $mockPermRepo = new class($pdo2) extends PermissionRepository {
            public function findDualControlSlugs(): array
            {
                return ['audit.view_ip'];
            }
        };

        $roleService2 = new RoleService(
            pdo:                       $pdo2,
            roleRepository:            $mockRoleRepo,
            permissionRepository:      $mockPermRepo,
            auditLogger:               new AuditLoggerService(new AuditLogRepository($pdo2), new SystemClock()),
            clock:                     new SystemClock(),
            permissionGrantRepository: new PermissionGrantRequestRepository($pdo2),
            userRepository:            new UserRepository($pdo2),
        );

        $blockedForeignPerm = false;
        try {
            $roleService2->updatePermissions(new UpdateRolePermissionsDto(
                roleId:           99,
                permissionSlugs:  ['ticket.work'],
                actorUserId:      55,
                ipAddress:        '127.0.0.1',
                userAgent:        'Wave4Test',
                actorBaseRole:    UserRole::AGENT,
                actorPermissions: ['role.manage', 'ticket.work'],
            ));
        } catch (AuthorizationException) {
            $blockedForeignPerm = true;
        }
        $this->assert(
            $blockedForeignPerm,
            'SA-L02: Delegiertes role.manage darf bestehende Fremdberechtigungen (cmdb.manage) einer Rolle nicht entziehen'
        );

        $roleServiceSrc = (string) file_get_contents($this->rootDir . '/app/Services/RoleService.php');
        $this->assert(
            str_contains($roleServiceSrc, 'revokeDualControlRemoval('),
            'SA-L02: RoleService widerruft offene Aufhebungsanträge bei Re-Aktivierung von 4AP-Rechten'
        );

        $routesSrc = (string) file_get_contents($this->rootDir . '/app/Config/routes.php');
        $this->assert(
            preg_match("#/admin/settings/modules/request[^\n]*can:system\.settings,system\.modules\.manage#", $routesSrc) === 1
            && preg_match("#/admin/settings/modules/review[^\n]*can:system\.settings,system\.modules\.manage#", $routesSrc) === 1,
            'SA-L02: Modul-Antrags- und Prüf-Routen sind mit can:system.settings,system.modules.manage geschützt'
        );
    }

    private function testSaL03ImportExportTemplateTypeValidationAndModuleGuard(): void
    {
        echo "\n-- SA-L03: Import-/Export-Vorlagentyp, Feld-Validierung, Audit & Modul-Guard --\n";

        $pdo = new Wave4StubPdo();
        $pdo->resolver = static function (string $sql, array $params): ?array {
            if (!str_contains($sql, 'import_export_templates')) {
                return null;
            }
            $id = (int) ($params[':id'] ?? $params['id'] ?? 0);
            if ($id === 10) {
                return [[
                    'id'              => 10,
                    'name'            => 'CMDB Import',
                    'type'            => 'import',
                    'domain'          => 'cmdb',
                    'entity_type'     => 'ci',
                    'format'          => 'csv',
                    'matching_key'    => 'name',
                    'field_mappings'  => json_encode([['source_column' => 'name', 'target_field' => 'name']]),
                    'filter_criteria' => null,
                    'description'     => null,
                    'created_by'      => 1,
                    'created_at'      => '2026-01-01 00:00:00',
                    'updated_at'      => '2026-01-01 00:00:00',
                ]];
            }
            if ($id === 11) {
                return [[
                    'id'              => 11,
                    'name'            => 'CMDB Export',
                    'type'            => 'export',
                    'domain'          => 'cmdb',
                    'entity_type'     => 'ci',
                    'format'          => 'csv',
                    'matching_key'    => null,
                    'field_mappings'  => json_encode([['source_column' => 'name', 'target_field' => 'name']]),
                    'filter_criteria' => null,
                    'description'     => null,
                    'created_by'      => 1,
                    'created_at'      => '2026-01-01 00:00:00',
                    'updated_at'      => '2026-01-01 00:00:00',
                ]];
            }
            return [];
        };

        $mockTplRepo = new ImportExportTemplateRepository($pdo);

        $mockHandler = new class implements DomainImportExportHandlerInterface {
            public function getDomain(): ImportExportDomain { return ImportExportDomain::CMDB; }
            public function getSupportedEntities(): array { return ['ci' => 'CI']; }
            public function getAvailableFields(string $entityType): array
            {
                return ['name' => ['label' => 'Name', 'type' => 'string', 'required' => true]];
            }
            public function getExportData(string $entityType, ?array $filters = null): array { return []; }
            public function validateRow(string $entityType, array $data, ?string $matchingKey, ImportMode $mode): ValidationResultDto
            {
                return new ValidationResultDto(true, 'insert', []);
            }
            public function findExistingIdentifier(string $entityType, string $matchingKey, mixed $value): ?int
            {
                return null;
            }
            public function executeInsert(string $entityType, array $data, int $userId): int
            {
                return 1;
            }
            public function executeUpdate(string $entityType, int $id, array $data, int $userId): void {}
        };

        $registry = new ImportExportRegistry([$mockHandler]);
        $auditRepo = new AuditLogRepository($pdo);

        // ExportService muss IMPORT-Vorlage abweisen
        $exportService = new ExportService($mockTplRepo, $registry, $auditRepo, new SystemClock());
        $exportRejected = false;
        try {
            $exportService->generateExport(new ExportExecutionRequestDto(templateId: 10, userId: 1));
        } catch (InvalidArgumentException) {
            $exportRejected = true;
        }
        $this->assert($exportRejected, 'SA-L03: ExportService lehnt eine IMPORT-Vorlage strikt ab');

        // ImportService::preview muss EXPORT-Vorlage abweisen
        $tmpCsv = tempnam(sys_get_temp_dir(), 'sa_imp_');
        $tmpStorage = sys_get_temp_dir() . '/sa_wave4_imp_' . bin2hex(random_bytes(4));
        file_put_contents($tmpCsv, "name\nServer01\n");
        try {
            $importService = new ImportService(
                $pdo,
                $mockTplRepo,
                new ImportJobRepository($pdo),
                $auditRepo,
                $registry,
                new SystemClock(),
                new CsvParser(),
                new JsonParser(),
                $tmpStorage,
            );
            $importRejected = false;
            try {
                $importService->preview(new ImportPreviewRequestDto(
                    templateId:       11,
                    uploadedTmpPath:  $tmpCsv,
                    originalFilename: 'test.csv',
                    mode:             ImportMode::INSERT_ONLY,
                    transactionMode:  ImportTransactionMode::ROLLBACK_ON_ERROR,
                    userId:           1,
                ));
            } catch (InvalidArgumentException) {
                $importRejected = true;
            }
            $this->assert($importRejected, 'SA-L03: ImportService::preview() lehnt eine EXPORT-Vorlage strikt ab');
        } finally {
            @unlink($tmpCsv);
            foreach (['/staging', '/archive', '/errors', ''] as $sub) {
                @rmdir($tmpStorage . $sub);
            }
        }

        // ImportExportTemplateService validiert Entität, Felder & auditiert Save/Delete
        $tplService = new ImportExportTemplateService($mockTplRepo, $registry, $auditRepo);
        $badEntityRejected = false;
        try {
            $tplService->saveTemplate(new SaveImportExportTemplateDto(
                id:            null,
                name:          'Bad Entity',
                type:          ImportExportType::IMPORT,
                domain:        ImportExportDomain::CMDB,
                entityType:    'unknown_entity',
                format:        ExportFormat::CSV,
                matchingKey:   null,
                fieldMappings: [new FieldMappingItemDto('name', 'name')],
                description:   null,
                createdBy:     1,
            ));
        } catch (InvalidArgumentException) {
            $badEntityRejected = true;
        }
        $this->assert($badEntityRejected, 'SA-L03: ImportExportTemplateService lehnt unbekannten Entitätstyp ab');

        $badFieldRejected = false;
        try {
            $tplService->saveTemplate(new SaveImportExportTemplateDto(
                id:            null,
                name:          'Bad Field',
                type:          ImportExportType::IMPORT,
                domain:        ImportExportDomain::CMDB,
                entityType:    'ci',
                format:        ExportFormat::CSV,
                matchingKey:   null,
                fieldMappings: [new FieldMappingItemDto('col', 'nonexistent_field')],
                description:   null,
                createdBy:     1,
            ));
        } catch (InvalidArgumentException) {
            $badFieldRejected = true;
        }
        $this->assert($badFieldRejected, 'SA-L03: ImportExportTemplateService lehnt unbekanntes Zielfeld ab');

        $beforeCount = count($pdo->executed);
        $savedId = $tplService->saveTemplate(new SaveImportExportTemplateDto(
            id:            null,
            name:          'Valid CMDB Import',
            type:          ImportExportType::IMPORT,
            domain:        ImportExportDomain::CMDB,
            entityType:    'ci',
            format:        ExportFormat::CSV,
            matchingKey:   'name',
            fieldMappings: [new FieldMappingItemDto('Name', 'name')],
            description:   null,
            createdBy:     1,
        ));
        $tplService->deleteTemplate($savedId, 1);
        $this->assert(
            $savedId === 42 && count($pdo->executed) >= $beforeCount + 2,
            'SA-L03: ImportExportTemplateService schreibt Audit-Logs bei Vorlagen-Speicherung und -Löschung'
        );

        $dataCtrlSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/DataManagementController.php');
        $this->assert(
            str_contains($dataCtrlSrc, 'assertDomainModuleEnabled('),
            'SA-L03: DataManagementController prüft aktives CMDB-/IRM-Systemmodul pro Domäne'
        );
    }

    private function testSaL04VulnerabilityVerifyTlsForcedAndMailAdminScoping(): void
    {
        echo "\n-- SA-L04: Erzwungenes verify_tls & MailAdministrationController SC-Scoping --\n";

        $ingestSrc = (string) file_get_contents($this->rootDir . '/app/Services/VulnerabilityScannerIngestService.php');
        $vulnCtrlSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/Admin/VulnerabilityAdminController.php');
        $vulnViewSrc = (string) file_get_contents($this->rootDir . '/views/admin/vulnerabilities/index.php');

        $this->assert(
            str_contains($ingestSrc, "'verify_tls'") && !str_contains($ingestSrc, "'verify_tls' => false"),
            'SA-L04: VulnerabilityScannerIngestService erzwingt verify_tls => true'
        );
        $this->assert(
            preg_match('/verifyTls:\s*true\b/', $vulnCtrlSrc) === 1 && !str_contains($vulnCtrlSrc, "input('verify_tls'"),
            'SA-L04: VulnerabilityAdminController erzwingt verifyTls: true unabhängig vom Request'
        );
        $this->assert(
            !str_contains($vulnViewSrc, 'name="verify_tls"'),
            'SA-L04: views/admin/vulnerabilities/index.php bietet keinen unwirksamen verify_tls-Toggle mehr an'
        );

        $mailAdminSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/Admin/MailAdministrationController.php');
        $this->assert(
            str_contains($mailAdminSrc, 'isUserLeadOfCenter(') && str_contains($mailAdminSrc, "\$isSystemAdmin = (\$userRole === 'admin')"),
            'SA-L04: MailAdministrationController prüft System-Admin / Service-Center-Leitung konsistent über role_slug'
        );
    }

    private function testSaL05MarkdownHelperRelOrderBackslashAndCodeBlockSafety(): void
    {
        echo "\n-- SA-L05: MarkdownHelper rel-Reihenfolge, Backslash-URLs & Codeblock-Schutz --\n";

        $htmlRel = MarkdownHelper::render('<a href="https://example.com" target="_blank" rel="opener">Extern</a>');
        $this->assert(
            str_contains($htmlRel, 'rel="noopener noreferrer"') && !str_contains($htmlRel, 'rel="opener"'),
            'SA-L05: MarkdownHelper erzwingt rel="noopener noreferrer" auch bei nachgelagertem rel="opener"'
        );

        $htmlBackslash = MarkdownHelper::render('<a href="/\\evil.example">Bad1</a> <a href="/%5cevil.example">Bad2</a>');
        $this->assert(
            !str_contains($htmlBackslash, 'evil.example') && substr_count($htmlBackslash, 'href="#"') >= 2,
            'SA-L05: MarkdownHelper neutralisiert /\\ und /%5c zu href="#"'
        );

        $mdCode = "Text mit ```php\necho '<b>raw</b>';\n```\n<a href=\"https://example.com\" title=\"safe\">Ok</a>";
        $htmlCode = MarkdownHelper::render($mdCode);
        $this->assert(
            str_contains($htmlCode, '&lt;b&gt;raw&lt;/b&gt;') && str_contains($htmlCode, 'title="safe"'),
            'SA-L05: MarkdownHelper erhält geschützte Codeblöcke und expandiert keine Platzhalter innerhalb von HTML-Tags'
        );

        $mdHelperSrc = (string) file_get_contents($this->rootDir . '/app/Core/MarkdownHelper.php');
        $this->assert(
            str_contains($mdHelperSrc, "preg_split('/(<[^>]+>)/'") && str_contains($mdHelperSrc, 'PREG_SPLIT_DELIM_CAPTURE'),
            'SA-L05: MarkdownHelper nutzt Segment-Splitting, um Platzhalter niemals innerhalb von <...>-Tags zu expandieren'
        );
    }

    private function testSaL06DockerIgnoreAndLoopbackBindDefault(): void
    {
        echo "\n-- SA-L06: .dockerignore & Loopback-Port-Bindung in docker-compose.yml --\n";

        $dockerIgnore = (string) file_get_contents($this->rootDir . '/.dockerignore');
        foreach (['.github/', 'deploy.sh', 'deploy.ps1', 'storage/maintenance.flag', 'storage/*.json', 'var/run/*'] as $entry) {
            $this->assert(
                str_contains($dockerIgnore, $entry),
                "SA-L06: .dockerignore enthält '{$entry}'"
            );
        }

        $compose = (string) file_get_contents($this->rootDir . '/docker-compose.yml');
        $this->assert(
            str_contains($compose, '${APP_BIND_IP:-127.0.0.1}:${APP_PORT:-8080}:8080'),
            'SA-L06: docker-compose.yml bindet Web-Port standardmäßig an 127.0.0.1 (${APP_BIND_IP:-127.0.0.1})'
        );
    }

    private function testSaL07LinuxSbomHttpsDefaultGlobHardeningAndDeployPs1(): void
    {
        echo "\n-- SA-L07: Linux-SBOM HTTPS-Default/Glob-Härtung & deploy.ps1 ZeroFreeBSTR --\n";

        $sbomSh = (string) file_get_contents($this->rootDir . '/bin/serviceanker-linux-sbom.sh');
        $this->assert(
            str_contains($sbomSh, 'CURL_PROTO="=https"') && str_contains($sbomSh, '--proto "$CURL_PROTO"') && str_contains($sbomSh, '--insecure-http'),
            'SA-L07: serviceanker-linux-sbom.sh erzwingt standardmäßig HTTPS (CURL_PROTO="=https") mit explizitem --insecure-http Opt-in'
        );
        $this->assert(
            str_contains($sbomSh, 'set -f') && str_contains($sbomSh, 'ls -Ld'),
            'SA-L07: serviceanker-linux-sbom.sh deaktiviert Globbing um SCAN_PATHS (set -f) und dereferenziert Symlinks via ls -Ld'
        );

        $deployPs1 = (string) file_get_contents($this->rootDir . '/deploy.ps1');
        $this->assert(
            str_contains($deployPs1, 'ZeroFreeBSTR') && str_contains($deployPs1, 'finally'),
            'SA-L07: deploy.ps1 bereinigt BSTR-Passwortpuffer deterministisch im try/finally-Block'
        );
    }

    private function testSaL08SidebarCookieConditionalSecureFlag(): void
    {
        echo "\n-- SA-L08: Bedingtes ; Secure-Flag im Sidebar-Cookie --\n";

        $sidebarJs = (string) file_get_contents($this->rootDir . '/public/assets/js/modules/sidebar.js');
        $this->assert(
            str_contains($sidebarJs, "window.location.protocol === 'https:' ? '; Secure' : ''"),
            'SA-L08: sidebar.js setzt ; Secure bedingt bei HTTPS-Protokoll'
        );
    }

    private function testSaL09FeedbackRateLimitKbOracleAndProcurementFallback(): void
    {
        echo "\n-- SA-L09: Feedback Rate-Limit/500-Sanitizing, KB-Oracle & Procurement-SC-Fallback --\n";

        $fbSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/FeedbackController.php');
        $this->assert(
            str_contains($fbSrc, "RateLimiter::attempt('csat_feedback'")
            && str_contains($fbSrc, "RateLimiter::attempt('csat_feedback_submit'"),
            'SA-L09: FeedbackController begrenzt show() und submit() per RateLimiter'
        );
        $this->assert(
            preg_match('/catch\s*\(Throwable\s+\$e\)\s*\{[^}]*Translator::trans\(\'errors\.http\.500_message\'\)/s', $fbSrc) === 1,
            'SA-L09: FeedbackController gibt bei unerwarteten 500-Fehlern keine rohe Exception-Nachricht aus'
        );

        $kbSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/KnowledgeBaseController.php');
        $this->assert(
            str_contains($kbSrc, 'getArticleById((int) $slugOrId, false)')
            && str_contains($kbSrc, 'getArticleBySlug((string) $slugOrId, false)')
            && str_contains($kbSrc, 'getArticleById($article->id, true)')
            && !str_contains($kbSrc, 'kb.messages.internal_only'),
            'SA-L09: KnowledgeBaseController prüft Autorisierung vor view_count-Inkrement und meldet einheitlich kb.messages.not_found'
        );

        $procSvcSrc = (string) file_get_contents($this->rootDir . '/app/Services/AppProcurementService.php');
        $procCtrlSrc = (string) file_get_contents($this->rootDir . '/app/Controllers/AppProcurementController.php');
        $this->assert(
            !preg_match('/service_center_id[^\n]*\?\?\s*1\b/', $procSvcSrc)
            && !preg_match('/service_center_id[^\n]*\?\?\s*1\b/', $procCtrlSrc),
            'SA-L09: AppProcurementService und AppProcurementController enthalten keinen blinden ?? 1 Service-Center-Fallback mehr'
        );
    }

    private function testSaI01MultiDbmsPortabilityAndLimitClamping(): void
    {
        echo "\n-- SA-I01: Multi-DBMS-Portabilität (kein CURRENT_DATE) & LIMIT-Clamping --\n";

        $stripComments = static fn(string $src): string => (string) preg_replace('/\/\/[^\n]*|\/\*.*?\*\//s', '', $src);
        $irmTsSrc = $stripComments((string) file_get_contents($this->rootDir . '/app/Services/IrmTargetSystemService.php'));
        $irmSrc = $stripComments((string) file_get_contents($this->rootDir . '/app/Services/IrmService.php'));
        $this->assert(
            !str_contains($irmTsSrc, 'CURRENT_DATE') && !str_contains($irmSrc, 'CURRENT_DATE'),
            'SA-I01: IrmTargetSystemService und IrmService nutzen parametrisierte UTC-Daten statt nicht-portablem CURRENT_DATE'
        );

        $probLinkSrc = (string) file_get_contents($this->rootDir . '/app/Repositories/ProblemLinkRepository.php');
        $webhookRepoSrc = (string) file_get_contents($this->rootDir . '/app/Repositories/WebhookRepository.php');
        $this->assert(
            str_contains($probLinkSrc, 'max(1, min(500, $limit))') && str_contains($webhookRepoSrc, 'max(1, min(500'),
            'SA-I01: ProblemLinkRepository und WebhookRepository begrenzen SQL-LIMIT-Werte defensiv (1..500)'
        );
    }
}
