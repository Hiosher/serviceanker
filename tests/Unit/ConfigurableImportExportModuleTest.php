<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\ExportExecutionRequestDto;
use App\DTOs\FieldMappingItemDto;
use App\DTOs\ImportExecutionRequestDto;
use App\DTOs\ImportPreviewRequestDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveImportExportTemplateDto;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\ExportFormat;
use App\Enums\ImportExportDomain;
use App\Enums\ImportExportType;
use App\Enums\ImportJobStatus;
use App\Enums\ImportMode;
use App\Enums\ImportTransactionMode;
use App\Enums\IrmProvisioningType;
use App\Enums\IrmRiskLevel;
use App\Models\ImportExportTemplate;
use App\Models\ImportJob;
use App\Repositories\AuditLogRepository;
use App\Repositories\ImportExportTemplateRepository;
use App\Repositories\ImportJobRepository;
use App\Services\ExportService;
use App\Services\ImportExport\CmdbImportExportHandler;
use App\Services\ImportExport\CsvParser;
use App\Services\ImportExport\ImportExportRegistry;
use App\Services\ImportExport\IrmImportExportHandler;
use App\Services\ImportExport\JsonParser;
use App\Services\ImportExportTemplateService;
use App\Services\ImportService;
use DateTimeImmutable;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockDataMgmtPdo')) {
    final class MockDataMgmtPdo extends PDO
    {
        public int $beginTransactionCalls = 0;
        public int $commitCalls = 0;
        public int $rollBackCalls = 0;
        public bool $inTx = false;

        public array $templates = [];
        public array $jobs = [];
        public array $auditLogs = [];
        public array $cis = [];
        public array $positions = [];
        public array $entitlements = [];
        public array $users = [
            'admin@serviceanker.local' => 1,
            'user@serviceanker.local'  => 2,
        ];

        public int $lastInsertId = 0;
        public ?string $lastExecutedSql = null;
        public ?array $lastExecutedParams = null;

        public function __construct() {}

        public function beginTransaction(): bool
        {
            $this->beginTransactionCalls++;
            $this->inTx = true;
            return true;
        }

        public function commit(): bool
        {
            $this->commitCalls++;
            $this->inTx = false;
            return true;
        }

        public function rollBack(): bool
        {
            $this->rollBackCalls++;
            $this->inTx = false;
            return true;
        }

        public function inTransaction(): bool
        {
            return $this->inTx;
        }

        public function lastInsertId(?string $name = null): string
        {
            return (string) $this->lastInsertId;
        }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            return new class($this, $query) extends PDOStatement {
                private array $fetchedRows = [];
                private int $fetchIndex = 0;

                public function __construct(
                    private MockDataMgmtPdo $pdo,
                    private string $sql
                ) {}

                public function execute(?array $params = null): bool
                {
                    $res = $this->pdo->handleExecute($this->sql, $params);
                    $this->fetchedRows = $this->pdo->handleFetchAll($this->sql);
                    $this->fetchIndex = 0;
                    return $res;
                }

                public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                {
                    $row = $this->pdo->handleFetch($this->sql);
                    if ($row !== false) {
                        return $row;
                    }

                    if (isset($this->fetchedRows[$this->fetchIndex])) {
                        return $this->fetchedRows[$this->fetchIndex++];
                    }
                    return false;
                }

                public function fetchColumn(?int $column = 0): mixed
                {
                    return $this->pdo->handleFetchColumn($this->sql);
                }
            };
        }

        public function handleExecute(string $sql, ?array $params): bool
        {
            $this->lastExecutedSql = $sql;
            $this->lastExecutedParams = $params;

            // Template INSERT
            if (str_contains($sql, 'INSERT INTO `import_export_templates`')) {
                $this->lastInsertId++;
                $this->templates[$this->lastInsertId] = array_merge([
                    'id'         => $this->lastInsertId,
                    'created_at' => gmdate('Y-m-d H:i:s'),
                    'updated_at' => gmdate('Y-m-d H:i:s'),
                ], array_combine(
                    array_map(static fn($k) => ltrim($k, ':'), array_keys($params ?? [])),
                    array_values($params ?? [])
                ));
                return true;
            }

            // Template UPDATE
            if (str_contains($sql, 'UPDATE `import_export_templates`')) {
                $id = (int) ($params[':id'] ?? 0);
                if (isset($this->templates[$id])) {
                    foreach ($params as $k => $v) {
                        $this->templates[$id][ltrim($k, ':')] = $v;
                    }
                }
                return true;
            }

            // Job INSERT
            if (str_contains($sql, 'INSERT INTO `import_jobs`')) {
                $this->lastInsertId++;
                $this->jobs[$this->lastInsertId] = array_merge([
                    'id' => $this->lastInsertId,
                ], array_combine(
                    array_map(static fn($k) => ltrim($k, ':'), array_keys($params ?? [])),
                    array_values($params ?? [])
                ));
                return true;
            }

            // Job UPDATE
            if (str_contains($sql, 'UPDATE `import_jobs`')) {
                $id = (int) ($params[':id'] ?? 0);
                if (isset($this->jobs[$id])) {
                    foreach ($params as $k => $v) {
                        $this->jobs[$id][ltrim($k, ':')] = $v;
                    }
                }
                return true;
            }

            // AuditLog INSERT
            if (str_contains($sql, 'INSERT INTO `audit_logs`')) {
                $this->auditLogs[] = $params;
                return true;
            }

            // CI INSERT
            if (str_contains($sql, 'INSERT INTO `configuration_items`')) {
                $this->lastInsertId++;
                $this->cis[$this->lastInsertId] = array_merge([
                    'id' => $this->lastInsertId,
                ], array_combine(
                    array_map(static fn($k) => ltrim($k, ':'), array_keys($params ?? [])),
                    array_values($params ?? [])
                ));
                return true;
            }

            // CI UPDATE
            if (str_contains($sql, 'UPDATE `configuration_items`')) {
                $id = (int) ($params[':id'] ?? 0);
                if (isset($this->cis[$id])) {
                    foreach ($params as $k => $v) {
                        $this->cis[$id][ltrim($k, ':')] = $v;
                    }
                }
                return true;
            }

            // OrgPosition INSERT
            if (str_contains($sql, 'INSERT INTO `org_positions`')) {
                $this->lastInsertId++;
                $this->positions[$this->lastInsertId] = array_merge([
                    'id' => $this->lastInsertId,
                ], array_combine(
                    array_map(static fn($k) => ltrim($k, ':'), array_keys($params ?? [])),
                    array_values($params ?? [])
                ));
                return true;
            }

            // IrmEntitlement INSERT
            if (str_contains($sql, 'INSERT INTO `irm_entitlements`')) {
                $this->lastInsertId++;
                $this->entitlements[$this->lastInsertId] = array_merge([
                    'id' => $this->lastInsertId,
                ], array_combine(
                    array_map(static fn($k) => ltrim($k, ':'), array_keys($params ?? [])),
                    array_values($params ?? [])
                ));
                return true;
            }

            return true;
        }

        public function handleFetch(string $sql): mixed
        {
            if (str_contains($sql, 'FROM `import_export_templates`') && str_contains($sql, 'WHERE t.id = :id')) {
                $id = (int) ($this->lastExecutedParams[':id'] ?? 0);
                return $this->templates[$id] ?? false;
            }

            if (str_contains($sql, 'FROM `import_jobs`') && str_contains($sql, 'WHERE j.id = :id')) {
                $id = (int) ($this->lastExecutedParams[':id'] ?? 0);
                return $this->jobs[$id] ?? false;
            }

            if (str_contains($sql, 'FROM `configuration_items` WHERE id = :id')) {
                $id = (int) ($this->lastExecutedParams[':id'] ?? 0);
                return $this->cis[$id] ?? false;
            }

            return false;
        }

        public function handleFetchColumn(string $sql): mixed
        {
            if (str_contains($sql, 'SELECT id FROM `configuration_items` WHERE `asset_tag` = :val')) {
                $val = $this->lastExecutedParams[':val'] ?? '';
                foreach ($this->cis as $id => $ci) {
                    if (($ci['asset_tag'] ?? null) === $val) {
                        return $id;
                    }
                }
                return false;
            }

            if (str_contains($sql, 'SELECT id FROM `configuration_items` WHERE `name` = :ci_name OR `ci_number` = :ci_num')) {
                $val = $this->lastExecutedParams[':ci_name'] ?? '';
                foreach ($this->cis as $id => $ci) {
                    if (($ci['name'] ?? null) === $val || ($ci['ci_number'] ?? null) === $val) {
                        return $id;
                    }
                }
                return false;
            }

            if (str_contains($sql, 'SELECT id FROM `users` WHERE `email` = :email')) {
                $email = $this->lastExecutedParams[':email'] ?? '';
                return $this->users[$email] ?? false;
            }

            if (str_contains($sql, 'SELECT id FROM `org_positions` WHERE `code` = :val')) {
                $val = $this->lastExecutedParams[':val'] ?? '';
                foreach ($this->positions as $id => $p) {
                    if (($p['code'] ?? null) === $val) {
                        return $id;
                    }
                }
                return false;
            }

            if (str_contains($sql, 'SELECT id FROM `org_positions` WHERE `code` = :code')) {
                $code = $this->lastExecutedParams[':code'] ?? '';
                foreach ($this->positions as $id => $p) {
                    if (($p['code'] ?? null) === $code) {
                        return $id;
                    }
                }
                return false;
            }

            if (str_contains($sql, 'SELECT id FROM `irm_entitlements` WHERE `identifier` = :val')) {
                $val = $this->lastExecutedParams[':val'] ?? '';
                foreach ($this->entitlements as $id => $e) {
                    if (($e['identifier'] ?? null) === $val) {
                        return $id;
                    }
                }
                return false;
            }

            return false;
        }

        public function handleFetchAll(string $sql): array
        {
            if (str_contains($sql, 'FROM `import_export_templates`')) {
                return array_values($this->templates);
            }

            if (str_contains($sql, 'FROM `import_jobs`')) {
                return array_values($this->jobs);
            }

            if (str_contains($sql, 'FROM `configuration_items`')) {
                return array_values($this->cis);
            }

            if (str_contains($sql, 'FROM `org_positions`')) {
                return array_values($this->positions);
            }

            if (str_contains($sql, 'FROM `irm_entitlements`')) {
                return array_values($this->entitlements);
            }

            return [];
        }
    }
}

/**
 * Unit-Test-Suite für Feature 017:
 * Konfigurierbares Import- & Export-Modul (F-017)
 */
final class ConfigurableImportExportModuleTest
{
    private int $assertions = 0;
    private MockDataMgmtPdo $pdo;
    private ClockInterface $clock;
    private string $testStoragePath;

    public function __construct()
    {
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-24 12:00:00');
            }
        };
        $this->pdo = new MockDataMgmtPdo();
        $this->testStoragePath = sys_get_temp_dir() . '/serviceanker_test_imports_' . bin2hex(random_bytes(6));
    }

    public function __destruct()
    {
        $this->removeDirectory($this->testStoragePath);
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $files = array_diff(scandir($dir) ?: [], ['.', '..']);
        foreach ($files as $file) {
            $path = "$dir/$file";
            is_dir($path) ? $this->removeDirectory($path) : @unlink($path);
        }
        @rmdir($dir);
    }

    public function runAll(): void
    {
        echo "⏳ Starte Tests für F-017: Konfigurierbares Import- & Export-Modul..." . PHP_EOL;

        $this->testEnumsAndDtoStructures();
        $this->testCsvParserDelimiterDetectionAndBomHandling();
        $this->testJsonParserObjectListAndDataEnvelope();
        $this->testCmdbImportExportHandlerValidationAndCrud();
        $this->testIrmImportExportHandlerValidationAndCrud();
        $this->testTemplateRepositoryAndService();
        $this->testImportServiceDryRunPreview();
        $this->testImportServiceStrictAtomicRollbackOnError();
        $this->testImportServiceBestEffortGeneratesErrorCsv();
        $this->testExportServiceGeneratesCsvAndJsonWithAudit();

        echo "✅ [OK] ConfigurableImportExportModuleTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function testEnumsAndDtoStructures(): void
    {
        // 1. Enums
        $this->assertSame('import', ImportExportType::IMPORT->value, 'ImportExportType::IMPORT value');
        $this->assertSame('export', ImportExportType::EXPORT->value, 'ImportExportType::EXPORT value');
        $this->assertSame('Import', ImportExportType::IMPORT->label(), 'ImportExportType label');

        $this->assertSame('cmdb', ImportExportDomain::CMDB->value, 'ImportExportDomain::CMDB');
        $this->assertSame('irm', ImportExportDomain::IRM->value, 'ImportExportDomain::IRM');
        $this->assertSame('Inventar (CMDB)', ImportExportDomain::CMDB->label(), 'ImportExportDomain label');

        $this->assertSame('upsert', ImportMode::UPSERT->value, 'ImportMode::UPSERT');
        $this->assertSame('insert_only', ImportMode::INSERT_ONLY->value, 'ImportMode::INSERT_ONLY');
        $this->assertSame('update_only', ImportMode::UPDATE_ONLY->value, 'ImportMode::UPDATE_ONLY');

        $this->assertSame('rollback_on_error', ImportTransactionMode::ROLLBACK_ON_ERROR->value, 'ROLLBACK_ON_ERROR');
        $this->assertSame('skip_errors', ImportTransactionMode::SKIP_ERRORS->value, 'SKIP_ERRORS');

        $this->assertSame('json', ExportFormat::JSON->value, 'ExportFormat::JSON');
        $this->assertSame('application/json; charset=UTF-8', ExportFormat::JSON->mimeType(), 'JSON mimeType');

        // 2. FieldMappingItemDto
        $mapping = new FieldMappingItemDto(
            sourceColumn: 'Seriennummer',
            targetField: 'serial_number',
            defaultValue: 'N/A',
            isRequired: true,
            isIdentifier: true
        );
        $this->assertSame('Seriennummer', $mapping->sourceColumn, 'FieldMappingItemDto sourceColumn');
        $this->assertSame('serial_number', $mapping->targetField, 'FieldMappingItemDto targetField');
        $this->assertTrue($mapping->isRequired, 'FieldMappingItemDto isRequired');
        $this->assertTrue($mapping->isIdentifier, 'FieldMappingItemDto isIdentifier');

        $array = $mapping->toArray();
        $restored = FieldMappingItemDto::fromArray($array);
        $this->assertSame($mapping->sourceColumn, $restored->sourceColumn, 'FieldMappingItemDto restore');
        $this->assertSame($mapping->defaultValue, $restored->defaultValue, 'FieldMappingItemDto restore defaultValue');
    }

    private function testCsvParserDelimiterDetectionAndBomHandling(): void
    {
        $parser = new CsvParser();

        // CSV 1: Semicolon mit UTF-8 BOM
        $tmpFile1 = tempnam(sys_get_temp_dir(), 'test_csv_1_');
        $bom = pack('H*', 'EFBBBF');
        $csvContent1 = $bom . "Name;Typ;AssetTag;IP\nNotebook Pro;workstation;AT-1001;192.168.1.50\nServer Alpha;server;AT-1002;192.168.1.10\n\n";
        file_put_contents($tmpFile1, $csvContent1);

        $res1 = $parser->parseFile($tmpFile1);
        @unlink($tmpFile1);

        $this->assertSame(['Name', 'Typ', 'AssetTag', 'IP'], $res1['headers'], 'CSV 1 headers parsed without BOM');
        $this->assertSame(2, count($res1['rows']), 'CSV 1 rows count (empty line skipped)');
        $this->assertSame('Notebook Pro', $res1['rows'][0]['Name'], 'CSV 1 row 0 Name');
        $this->assertSame('192.168.1.10', $res1['rows'][1]['IP'], 'CSV 1 row 1 IP');

        // CSV 2: Comma-delimited
        $tmpFile2 = tempnam(sys_get_temp_dir(), 'test_csv_2_');
        $csvContent2 = "code,name,department\nPOS-01,Lead Developer,Engineering\nPOS-02,DevOps Engineer,Infrastructure\n";
        file_put_contents($tmpFile2, $csvContent2);

        $res2 = $parser->parseFile($tmpFile2);
        @unlink($tmpFile2);

        $this->assertSame(['code', 'name', 'department'], $res2['headers'], 'CSV 2 comma headers');
        $this->assertSame(2, count($res2['rows']), 'CSV 2 rows count');
        $this->assertSame('POS-01', $res2['rows'][0]['code'], 'CSV 2 row 0 code');
    }

    private function testJsonParserObjectListAndDataEnvelope(): void
    {
        $parser = new JsonParser();

        // JSON 1: Standard Array
        $tmpFile1 = tempnam(sys_get_temp_dir(), 'test_json_1_');
        $jsonContent1 = json_encode([
            ['name' => 'Switch-01', 'type' => 'network'],
            ['name' => 'Router-01', 'type' => 'network'],
        ]);
        file_put_contents($tmpFile1, $jsonContent1);

        $res1 = $parser->parseFile($tmpFile1);
        @unlink($tmpFile1);

        $this->assertSame(['name', 'type'], $res1['headers'], 'JSON 1 headers');
        $this->assertSame(2, count($res1['rows']), 'JSON 1 rows count');
        $this->assertSame('Switch-01', $res1['rows'][0]['name'], 'JSON 1 row 0 name');

        // JSON 2: Wrapped in { "data": [...] }
        $tmpFile2 = tempnam(sys_get_temp_dir(), 'test_json_2_');
        $jsonContent2 = json_encode([
            'data' => [
                ['identifier' => 'sap_read', 'name' => 'SAP Read Access'],
            ]
        ]);
        file_put_contents($tmpFile2, $jsonContent2);

        $res2 = $parser->parseFile($tmpFile2);
        @unlink($tmpFile2);

        $this->assertSame(['identifier', 'name'], $res2['headers'], 'JSON 2 headers');
        $this->assertSame(1, count($res2['rows']), 'JSON 2 rows count');
        $this->assertSame('sap_read', $res2['rows'][0]['identifier'], 'JSON 2 identifier');
    }

    private function testCmdbImportExportHandlerValidationAndCrud(): void
    {
        $auditRepo = new AuditLogRepository($this->pdo);
        $handler = new CmdbImportExportHandler($this->pdo, $auditRepo, $this->clock);

        $this->assertSame(ImportExportDomain::CMDB, $handler->getDomain(), 'CmdbHandler domain');
        $fields = $handler->getAvailableFields('configuration_item');
        $this->assertTrue(isset($fields['name']), 'Field name exists');
        $this->assertTrue(isset($fields['type']), 'Field type exists');

        // 1. Valide Zeile für Insert
        $val1 = $handler->validateRow(
            'configuration_item',
            ['name' => 'ThinkPad T14', 'type' => 'workstation', 'status' => 'operational', 'asset_tag' => 'AT-777', 'ip_address' => '10.0.0.15'],
            'asset_tag',
            ImportMode::UPSERT
        );
        $this->assertTrue($val1->isValid, 'CmdbHandler valid row isValid');
        $this->assertSame('insert', $val1->action, 'CmdbHandler action is insert');
        $this->assertSame('ThinkPad T14', $val1->normalizedData['name'], 'Normalized name');

        // 2. Insert ausführen
        $newId = $handler->executeInsert('configuration_item', $val1->normalizedData, 1);
        $this->assertSame(1, $newId, 'Inserted CI ID is 1');
        $this->assertTrue(isset($this->pdo->cis[1]), 'CI recorded in mock DB');
        $this->assertSame('ThinkPad T14', $this->pdo->cis[1]['name'], 'CI name stored');

        // 3. Update-Prüfung via AssetTag (jetzt vorhanden)
        $val2 = $handler->validateRow(
            'configuration_item',
            ['name' => 'ThinkPad T14 Gen2', 'type' => 'workstation', 'status' => 'operational', 'asset_tag' => 'AT-777'],
            'asset_tag',
            ImportMode::UPSERT
        );
        $this->assertTrue($val2->isValid, 'CmdbHandler existing CI isValid');
        $this->assertSame('update', $val2->action, 'CmdbHandler action is update');
        $this->assertSame(1, $val2->existingId, 'CmdbHandler matches existing ID 1');

        // 4. Invalider Typ wird abgewiesen
        $valInvalid = $handler->validateRow(
            'configuration_item',
            ['name' => 'Bad Item', 'type' => 'quantum_computer'],
            'asset_tag',
            ImportMode::UPSERT
        );
        $this->assertFalse($valInvalid->isValid, 'Invalid CI type fails validation');
        $this->assertNotEmpty($valInvalid->errors, 'Validation errors returned');

        // 5. Invalide IP-Adresse wird abgewiesen
        $valBadIp = $handler->validateRow(
            'configuration_item',
            ['name' => 'Good Item', 'type' => 'server', 'ip_address' => '999.999.999.999'],
            'asset_tag',
            ImportMode::UPSERT
        );
        $this->assertFalse($valBadIp->isValid, 'Bad IP fails validation');

        // 6. Update ausführen
        $handler->executeUpdate('configuration_item', 1, ['name' => 'ThinkPad T14 Gen2'], 1);
        $this->assertSame('ThinkPad T14 Gen2', $this->pdo->cis[1]['name'], 'CI updated in mock DB');
    }

    private function testIrmImportExportHandlerValidationAndCrud(): void
    {
        $auditRepo = new AuditLogRepository($this->pdo);
        $handler = new IrmImportExportHandler($this->pdo, $auditRepo, $this->clock);

        $this->assertSame(ImportExportDomain::IRM, $handler->getDomain(), 'IrmHandler domain');

        // 1. OrgPosition validieren & einfügen
        $valPos = $handler->validateRow(
            'org_position',
            ['code' => 'DEV-LEAD', 'name' => 'Lead Developer', 'department' => 'Software'],
            'code',
            ImportMode::UPSERT
        );
        $this->assertTrue($valPos->isValid, 'OrgPosition valid');
        $posId = $handler->executeInsert('org_position', $valPos->normalizedData, 1);
        $this->assertSame(2, $posId, 'OrgPosition inserted with ID 2');

        // 2. IrmEntitlement validieren (mit CI-Referenz zu ThinkPad T14 Gen2)
        $valEnt = $handler->validateRow(
            'irm_entitlement',
            [
                'identifier'        => 'git_repo_admin',
                'name'              => 'Git Admin Rights',
                'ci_name'           => 'ThinkPad T14 Gen2',
                'risk_level'        => 'medium',
                'provisioning_type' => 'ldap_group'
            ],
            'identifier',
            ImportMode::UPSERT
        );
        $this->assertTrue($valEnt->isValid, 'IrmEntitlement valid');
        $entId = $handler->executeInsert('irm_entitlement', $valEnt->normalizedData, 1);
        $this->assertSame(3, $entId, 'IrmEntitlement inserted with ID 3');

        // 3. Unbekanntes CI schlägt fehl
        $valUnknownCi = $handler->validateRow(
            'irm_entitlement',
            [
                'identifier' => 'vpn_access',
                'name'       => 'VPN Access',
                'ci_name'    => 'NonExistentCI',
            ],
            'identifier',
            ImportMode::UPSERT
        );
        $this->assertFalse($valUnknownCi->isValid, 'Unknown CI fails validation');
    }

    private function testTemplateRepositoryAndService(): void
    {
        $tplRepo = new ImportExportTemplateRepository($this->pdo);
        $auditRepo = new AuditLogRepository($this->pdo);
        $registry = new ImportExportRegistry([
            new CmdbImportExportHandler($this->pdo, $auditRepo, $this->clock),
            new IrmImportExportHandler($this->pdo, $auditRepo, $this->clock),
        ]);
        $service = new ImportExportTemplateService($tplRepo, $registry);

        // Template speichern
        $dto = new SaveImportExportTemplateDto(
            id: null,
            name: 'CMDB Hardware-Import Test',
            type: ImportExportType::IMPORT,
            domain: ImportExportDomain::CMDB,
            entityType: 'configuration_item',
            format: ExportFormat::CSV,
            matchingKey: 'asset_tag',
            fieldMappings: [
                new FieldMappingItemDto('Geraetename', 'name', null, true, false),
                new FieldMappingItemDto('InventarNr', 'asset_tag', null, false, true),
                new FieldMappingItemDto('Kategorie', 'type', 'workstation', true, false),
                new FieldMappingItemDto('NetzwerkIP', 'ip_address', null, false, false),
            ],
            filterCriteria: null,
            description: 'Test Vorlage für Unit-Tests',
            createdBy: 1
        );

        $tplId = $service->saveTemplate($dto);
        $this->assertSame(4, $tplId, 'Template ID created');

        $loaded = $service->getTemplate($tplId);
        $this->assertNotNull($loaded, 'Template loaded by ID');
        $this->assertSame('CMDB Hardware-Import Test', $loaded->name, 'Template name matched');
        $this->assertSame('asset_tag', $loaded->matchingKey, 'Template matchingKey matched');
        $this->assertSame(4, count($loaded->fieldMappings), 'Template mappings count');
    }

    private function testImportServiceDryRunPreview(): void
    {
        $tplRepo = new ImportExportTemplateRepository($this->pdo);
        $jobRepo = new ImportJobRepository($this->pdo);
        $auditRepo = new AuditLogRepository($this->pdo);
        $cmdbHandler = new CmdbImportExportHandler($this->pdo, $auditRepo, $this->clock);
        $irmHandler = new IrmImportExportHandler($this->pdo, $auditRepo, $this->clock);
        $registry = new ImportExportRegistry([$cmdbHandler, $irmHandler]);
        $csvParser = new CsvParser();
        $jsonParser = new JsonParser();

        $importService = new ImportService(
            pdo: $this->pdo,
            templateRepository: $tplRepo,
            jobRepository: $jobRepo,
            auditLogRepository: $auditRepo,
            registry: $registry,
            clock: $this->clock,
            csvParser: $csvParser,
            jsonParser: $jsonParser,
            storageBasePath: $this->testStoragePath
        );

        // Test-CSV erstellen: 1 existierendes CI (Update), 1 neues CI (Insert), 1 fehlerhaftes CI (Error wegen ungültigem Typ)
        $tmpCsv = tempnam(sys_get_temp_dir(), 'preview_test_');
        $csvData = "Geraetename;InventarNr;Kategorie;NetzwerkIP\n" .
            "ThinkPad T14 Gen2;AT-777;workstation;10.0.0.15\n" .       // Update (AT-777 existiert bereits in mock DB)
            "Server Omega;AT-888;server;10.0.0.99\n" .                 // Insert (Neu)
            "Bad Device;AT-999;invalid_type;10.0.0.100\n";             // Error (Ungültiger Typ)
        file_put_contents($tmpCsv, $csvData);

        $previewReq = new ImportPreviewRequestDto(
            templateId: 4,
            uploadedTmpPath: $tmpCsv,
            originalFilename: 'hardware_import.csv',
            mode: ImportMode::UPSERT,
            transactionMode: ImportTransactionMode::ROLLBACK_ON_ERROR,
            userId: 1
        );

        $previewRes = $importService->preview($previewReq);
        @unlink($tmpCsv);

        $this->assertSame(3, $previewRes->totalRows, 'Dry-run total rows');
        $this->assertSame(1, $previewRes->insertCount, 'Dry-run insert count (Server Omega)');
        $this->assertSame(1, $previewRes->updateCount, 'Dry-run update count (ThinkPad T14)');
        $this->assertSame(1, $previewRes->errorCount, 'Dry-run error count (Bad Device)');
        $this->assertFalse($previewRes->canExecute, 'canExecute is false under ROLLBACK_ON_ERROR when errorCount > 0');
    }

    private function testImportServiceStrictAtomicRollbackOnError(): void
    {
        $tplRepo = new ImportExportTemplateRepository($this->pdo);
        $jobRepo = new ImportJobRepository($this->pdo);
        $auditRepo = new AuditLogRepository($this->pdo);
        $cmdbHandler = new CmdbImportExportHandler($this->pdo, $auditRepo, $this->clock);
        $irmHandler = new IrmImportExportHandler($this->pdo, $auditRepo, $this->clock);
        $registry = new ImportExportRegistry([$cmdbHandler, $irmHandler]);

        $importService = new ImportService(
            pdo: $this->pdo,
            templateRepository: $tplRepo,
            jobRepository: $jobRepo,
            auditLogRepository: $auditRepo,
            registry: $registry,
            clock: $this->clock,
            csvParser: new CsvParser(),
            jsonParser: new JsonParser(),
            storageBasePath: $this->testStoragePath
        );

        // Erstelle Staging-Datei mit Fehler
        $tmpCsv = tempnam(sys_get_temp_dir(), 'rollback_test_');
        $csvData = "Geraetename;InventarNr;Kategorie;NetzwerkIP\n" .
            "Server Delta;AT-333;server;10.0.0.5\n" .
            "Faulty Device;AT-444;unknown_type;10.0.0.6\n";
        file_put_contents($tmpCsv, $csvData);

        $previewReq = new ImportPreviewRequestDto(
            templateId: 4,
            uploadedTmpPath: $tmpCsv,
            originalFilename: 'rollback_test.csv',
            mode: ImportMode::UPSERT,
            transactionMode: ImportTransactionMode::ROLLBACK_ON_ERROR,
            userId: 1
        );
        $previewRes = $importService->preview($previewReq);
        @unlink($tmpCsv);

        $execReq = new ImportExecutionRequestDto(
            stagingToken: $previewRes->stagingToken,
            templateId: 4,
            mode: ImportMode::UPSERT,
            transactionMode: ImportTransactionMode::ROLLBACK_ON_ERROR,
            userId: 1
        );

        $initialRollbacks = $this->pdo->rollBackCalls;
        $execRes = $importService->execute($execReq);

        $this->assertSame(ImportJobStatus::ROLLED_BACK, $execRes->status, 'Job status is ROLLED_BACK');
        $this->assertSame($initialRollbacks + 1, $this->pdo->rollBackCalls, 'PDO rollBack was called exactly once');
        $this->assertFalse(isset($this->pdo->cis[5]), 'Server Delta was rolled back and not persisted');
    }

    private function testImportServiceBestEffortGeneratesErrorCsv(): void
    {
        $tplRepo = new ImportExportTemplateRepository($this->pdo);
        $jobRepo = new ImportJobRepository($this->pdo);
        $auditRepo = new AuditLogRepository($this->pdo);
        $cmdbHandler = new CmdbImportExportHandler($this->pdo, $auditRepo, $this->clock);
        $irmHandler = new IrmImportExportHandler($this->pdo, $auditRepo, $this->clock);
        $registry = new ImportExportRegistry([$cmdbHandler, $irmHandler]);

        $importService = new ImportService(
            pdo: $this->pdo,
            templateRepository: $tplRepo,
            jobRepository: $jobRepo,
            auditLogRepository: $auditRepo,
            registry: $registry,
            clock: $this->clock,
            csvParser: new CsvParser(),
            jsonParser: new JsonParser(),
            storageBasePath: $this->testStoragePath
        );

        $tmpCsv = tempnam(sys_get_temp_dir(), 'best_effort_test_');
        $csvData = "Geraetename;InventarNr;Kategorie;NetzwerkIP\n" .
            "Server Sigma;AT-555;server;10.0.0.88\n" .              // Valide
            "Corrupt Item;AT-666;invalid_type;10.0.0.89\n";          // Invalide
        file_put_contents($tmpCsv, $csvData);

        $previewReq = new ImportPreviewRequestDto(
            templateId: 4,
            uploadedTmpPath: $tmpCsv,
            originalFilename: 'best_effort_test.csv',
            mode: ImportMode::UPSERT,
            transactionMode: ImportTransactionMode::SKIP_ERRORS,
            userId: 1
        );
        $previewRes = $importService->preview($previewReq);
        @unlink($tmpCsv);

        $this->assertTrue($previewRes->canExecute, 'canExecute is true under SKIP_ERRORS if valid rows exist');

        $execReq = new ImportExecutionRequestDto(
            stagingToken: $previewRes->stagingToken,
            templateId: 4,
            mode: ImportMode::UPSERT,
            transactionMode: ImportTransactionMode::SKIP_ERRORS,
            userId: 1
        );

        $execRes = $importService->execute($execReq);

        $this->assertSame(ImportJobStatus::COMPLETED, $execRes->status, 'Job completed with partial errors');
        $this->assertSame(1, $execRes->insertedCount, '1 valid row inserted');
        $this->assertSame(1, $execRes->failedCount, '1 invalid row skipped');
        $this->assertNotNull($execRes->errorDownloadUrl, 'Error download URL provided');

        // Prüfen, ob Fehler-CSV auf Festplatte existiert
        $errorFile = $this->testStoragePath . '/errors/errors_job_' . $execRes->jobId . '.csv';
        $this->assertTrue(file_exists($errorFile), 'Error CSV file was created');
        $errorContent = file_get_contents($errorFile);
        $this->assertTrue(str_contains((string) $errorContent, 'Corrupt Item'), 'Corrupt Item listed in error CSV');
        $this->assertTrue(str_contains((string) $errorContent, 'Zeile;Fehlermeldung'), 'Error CSV header exists');
    }

    private function testExportServiceGeneratesCsvAndJsonWithAudit(): void
    {
        $tplRepo = new ImportExportTemplateRepository($this->pdo);
        $auditRepo = new AuditLogRepository($this->pdo);
        $cmdbHandler = new CmdbImportExportHandler($this->pdo, $auditRepo, $this->clock);
        $irmHandler = new IrmImportExportHandler($this->pdo, $auditRepo, $this->clock);
        $registry = new ImportExportRegistry([$cmdbHandler, $irmHandler]);
        $exportService = new ExportService($tplRepo, $registry, $auditRepo, $this->clock);

        // 1. Export CSV Template erstellen (SA-L03: ExportService akzeptiert nur EXPORT-Vorlagen)
        $csvExportDto = new SaveImportExportTemplateDto(
            id: null,
            name: 'CMDB CSV Export',
            type: ImportExportType::EXPORT,
            domain: ImportExportDomain::CMDB,
            entityType: 'configuration_item',
            format: ExportFormat::CSV,
            matchingKey: null,
            fieldMappings: [
                new FieldMappingItemDto('Name', 'name'),
                new FieldMappingItemDto('Typ', 'type'),
            ],
            filterCriteria: null,
            description: 'CSV Export',
            createdBy: 1
        );
        $csvTplId = $tplRepo->insert($csvExportDto);

        $exportReqCsv = new ExportExecutionRequestDto(
            templateId: $csvTplId,
            filters: null,
            userId: 1
        );
        $docCsv = $exportService->generateExport($exportReqCsv);

        $this->assertSame('text/csv; charset=UTF-8', $docCsv->mimeType, 'CSV export mimeType');
        $this->assertTrue(str_ends_with($docCsv->filename, '.csv'), 'CSV filename ends with .csv');
        $this->assertTrue(str_contains($docCsv->content, 'ThinkPad T14'), 'CSV content contains ThinkPad');

        // UTF-8 BOM prüfen
        $bom = pack('H*', 'EFBBBF');
        $this->assertTrue(str_starts_with($docCsv->content, $bom), 'CSV has Excel-compatible UTF-8 BOM');

        // 2. Export JSON Template erstellen
        $jsonDto = new SaveImportExportTemplateDto(
            id: null,
            name: 'CMDB JSON Export',
            type: ImportExportType::EXPORT,
            domain: ImportExportDomain::CMDB,
            entityType: 'configuration_item',
            format: ExportFormat::JSON,
            matchingKey: null,
            fieldMappings: [
                new FieldMappingItemDto('device_name', 'name'),
                new FieldMappingItemDto('hardware_type', 'type'),
            ],
            filterCriteria: null,
            description: 'JSON Export',
            createdBy: 1
        );
        $jsonTplId = $tplRepo->insert($jsonDto);

        $exportReqJson = new ExportExecutionRequestDto(
            templateId: $jsonTplId,
            filters: null,
            userId: 1
        );
        $docJson = $exportService->generateExport($exportReqJson);

        $this->assertSame('application/json; charset=UTF-8', $docJson->mimeType, 'JSON export mimeType');
        $this->assertTrue(str_ends_with($docJson->filename, '.json'), 'JSON filename ends with .json');

        $decoded = json_decode($docJson->content, true);
        $this->assertTrue(is_array($decoded), 'JSON content successfully decodes');
        $this->assertNotEmpty($decoded, 'Decoded JSON not empty');
        $this->assertTrue(isset($decoded[0]['device_name']), 'Mapped key device_name in JSON export');
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf(
                "Assertion failed: %s. Expected: %s, Actual: %s",
                $message,
                var_export($expected, true),
                var_export($actual, true)
            ));
        }
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function assertFalse(bool $condition, string $message): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function assertNotNull(mixed $val, string $message): void
    {
        $this->assertions++;
        if ($val === null) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function assertNotEmpty(mixed $val, string $message): void
    {
        $this->assertions++;
        if (empty($val)) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new ConfigurableImportExportModuleTest())->runAll();
}
