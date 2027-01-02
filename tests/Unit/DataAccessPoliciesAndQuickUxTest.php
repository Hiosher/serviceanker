<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\DTOs\AdHocExportRequestDto;
use App\DTOs\AdHocImportPreviewRequestDto;
use App\DTOs\DataAccessPolicyEntryDto;
use App\DTOs\ExportExecutionRequestDto;
use App\DTOs\FieldMappingItemDto;
use App\DTOs\ImportExecutionRequestDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveImportExportTemplateDto;
use App\DTOs\SaveRoleDataAccessPoliciesDto;
use App\Enums\DataAccessAction;
use App\Enums\ExportFormat;
use App\Enums\ImportExportDomain;
use App\Enums\ImportExportType;
use App\Enums\ImportJobStatus;
use App\Enums\ImportMode;
use App\Enums\ImportTransactionMode;
use App\Enums\SystemModule;
use App\Enums\UserRole;
use App\Exceptions\ValidationException;
use App\Models\DataAccessPolicy;
use App\Models\ImportExportTemplate;
use App\Models\Role;
use App\Repositories\AuditLogRepository;
use App\Repositories\DataAccessPolicyRepository;
use App\Repositories\ImportExportTemplateRepository;
use App\Repositories\ImportJobRepository;
use App\Repositories\RoleRepository;
use App\Services\DataAccessPolicyService;
use App\Services\DataSampleGeneratorService;
use App\Services\ExportService;
use App\Services\ImportExport\CmdbImportExportHandler;
use App\Services\ImportExport\CsvParser;
use App\Services\ImportExport\ImportExportRegistry;
use App\Services\ImportExport\ImportFieldAutoMapper;
use App\Services\ImportExport\IrmImportExportHandler;
use App\Services\ImportExport\JsonParser;
use App\Services\ImportExportTemplateService;
use App\Services\ImportService;
use App\Services\ModuleManagementService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\F134MockPdo')) {
    final class F134MockPdo extends PDO
    {
        public bool $inTx = false;
        public int $lastId = 0;

        /** @var array<int, array<string, mixed>> */
        public array $positions = [];
        /** @var array<int, array<string, mixed>> */
        public array $cis = [];
        /** @var array<int, array<string, mixed>> */
        public array $entitlements = [];
        /** @var array<int, array<string, mixed>> */
        public array $templates = [];
        /** @var array<int, array<string, mixed>> */
        public array $jobs = [];
        /** @var list<array<string, mixed>> */
        public array $auditLogs = [];

        public function __construct() {}
        public function beginTransaction(): bool { $this->inTx = true; return true; }
        public function commit(): bool { $this->inTx = false; return true; }
        public function rollBack(): bool { $this->inTx = false; return true; }
        public function inTransaction(): bool { return $this->inTx; }
        public function lastInsertId(?string $name = null): string { return (string) $this->lastId; }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            return new class($this, $query) extends PDOStatement {
                /** @var list<array<string, mixed>> */
                private array $rows = [];
                private int $idx = 0;

                public function __construct(private F134MockPdo $pdo, private string $sql) {}

                public function execute(?array $params = null): bool
                {
                    $this->rows = $this->pdo->execSql($this->sql, $params ?? []);
                    $this->idx = 0;
                    return true;
                }

                public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                {
                    return $this->rows[$this->idx++] ?? false;
                }

                public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
                {
                    return $this->rows;
                }

                public function fetchColumn(int $column = 0): mixed
                {
                    $r = $this->rows[$this->idx++] ?? false;
                    if (!is_array($r)) {
                        return false;
                    }
                    $vals = array_values($r);
                    return $vals[$column] ?? false;
                }

                public function rowCount(): int
                {
                    return count($this->rows);
                }
            };
        }

        /**
         * @param array<string, mixed> $params
         * @return list<array<string, mixed>>
         */
        public function execSql(string $sql, array $params): array
        {
            $s = preg_replace('/\s+/', ' ', trim($sql)) ?? $sql;

            // org_positions lookup / insert / export
            if (preg_match('/SELECT id FROM `org_positions` WHERE `code` = :val/i', $s)) {
                $val = (string) ($params[':val'] ?? '');
                foreach ($this->positions as $p) {
                    if ($p['code'] === $val) {
                        return [['id' => $p['id']]];
                    }
                }
                return [];
            }
            if (preg_match('/SELECT id FROM `org_positions` WHERE `code` = :code/i', $s)) {
                $val = (string) ($params[':code'] ?? '');
                foreach ($this->positions as $p) {
                    if ($p['code'] === $val) {
                        return [['id' => $p['id']]];
                    }
                }
                return [];
            }
            if (preg_match('/INSERT INTO `org_positions`/i', $s)) {
                $this->lastId++;
                $this->positions[$this->lastId] = [
                    'id'                       => $this->lastId,
                    'code'                     => $params[':code'] ?? '',
                    'name'                     => $params[':name'] ?? '',
                    'department'               => $params[':department'] ?? null,
                    'description'              => $params[':description'] ?? null,
                    'supervisor_position_id'   => $params[':supervisor_position_id'] ?? null,
                    'is_active'                => (int) ($params[':is_active'] ?? 1),
                    'created_at'               => $params[':created_at'] ?? '2026-12-30 10:00:00',
                    'updated_at'               => $params[':updated_at'] ?? '2026-12-30 10:00:00',
                ];
                return [];
            }
            if (preg_match('/FROM `org_positions` p/i', $s)) {
                $out = [];
                foreach ($this->positions as $p) {
                    if (isset($params[':is_active']) && (int) $p['is_active'] !== (int) $params[':is_active']) {
                        continue;
                    }
                    if (isset($params[':dept'])) {
                        $needle = strtolower(trim(str_replace(['!%', '!_', '!!', '%'], ['%', '_', '!', ''], (string) $params[':dept'])));
                        if (!str_contains(strtolower((string) ($p['department'] ?? '')), $needle)) {
                            continue;
                        }
                    }
                    if (isset($params[':q1'])) {
                        $needle = strtolower(trim(str_replace(['!%', '!_', '!!', '%'], ['%', '_', '!', ''], (string) $params[':q1'])));
                        $hay = strtolower(($p['code'] ?? '') . ' ' . ($p['name'] ?? '') . ' ' . ($p['department'] ?? ''));
                        if (!str_contains($hay, $needle)) {
                            continue;
                        }
                    }
                    $supCode = null;
                    if (!empty($p['supervisor_position_id']) && isset($this->positions[(int) $p['supervisor_position_id']])) {
                        $supCode = $this->positions[(int) $p['supervisor_position_id']]['code'];
                    }
                    $out[] = [
                        'code'                     => $p['code'],
                        'name'                     => $p['name'],
                        'department'               => $p['department'],
                        'description'              => $p['description'],
                        'supervisor_position_code' => $supCode,
                        'is_active'                => $p['is_active'],
                        'created_at'               => $p['created_at'],
                        'updated_at'               => $p['updated_at'],
                    ];
                }
                return $out;
            }

            // configuration_items export
            if (preg_match('/FROM `configuration_items` ci/i', $s)) {
                $out = [];
                foreach ($this->cis as $ci) {
                    if (isset($params[':type']) && $ci['type'] !== $params[':type']) {
                        continue;
                    }
                    if (isset($params[':status']) && $ci['status'] !== $params[':status']) {
                        continue;
                    }
                    if (isset($params[':q1'])) {
                        $needle = strtolower(trim(str_replace(['!%', '!_', '!!', '%'], ['%', '_', '!', ''], (string) $params[':q1'])));
                        $hay = strtolower(($ci['name'] ?? '') . ' ' . ($ci['ci_number'] ?? '') . ' ' . ($ci['asset_tag'] ?? '') . ' ' . ($ci['ip_address'] ?? '') . ' ' . ($ci['location'] ?? ''));
                        if (!str_contains($hay, $needle)) {
                            continue;
                        }
                    }
                    $out[] = $ci;
                }
                return $out;
            }

            // irm_entitlements export
            if (preg_match('/FROM `irm_entitlements` e/i', $s)) {
                $out = [];
                foreach ($this->entitlements as $ent) {
                    if (isset($params[':is_active']) && (int) $ent['is_active'] !== (int) $params[':is_active']) {
                        continue;
                    }
                    if (isset($params[':risk_level']) && $ent['risk_level'] !== $params[':risk_level']) {
                        continue;
                    }
                    if (isset($params[':provisioning_type']) && $ent['provisioning_type'] !== $params[':provisioning_type']) {
                        continue;
                    }
                    if (isset($params[':q1'])) {
                        $needle = strtolower(trim(str_replace(['!%', '!_', '!!', '%'], ['%', '_', '!', ''], (string) $params[':q1'])));
                        $hay = strtolower(($ent['identifier'] ?? '') . ' ' . ($ent['name'] ?? '') . ' ' . ($ent['ci_name'] ?? ''));
                        if (!str_contains($hay, $needle)) {
                            continue;
                        }
                    }
                    $out[] = $ent;
                }
                return $out;
            }

            // cmdb_type_templates fallback
            if (str_contains($s, 'cmdb_type_templates')) {
                return [];
            }

            return [];
        }
    }
}

/**
 * Unit-Tests für F-134: Hybride Zielobjekt-Berechtigungsmatrix (`/data/permissions`),
 * 1-Klick-Musterdateien (`GET /data/sample`), deterministisches Spalten-Auto-Mapping,
 * vorlagenfreier Schnell-Import (`quick-inspect` -> `quick-preview` -> `execute`)
 * sowie Schnell-Export & dynamische/gespeicherte Export-Filter.
 */
final class DataAccessPoliciesAndQuickUxTest
{
    private int $assertions = 0;
    private DateTimeImmutable $now;
    private ClockInterface $clock;
    private string $tempRoot;

    public function __construct()
    {
        if (getenv('APP_ENV') === false && !isset($_ENV['APP_ENV'])) {
            putenv('APP_ENV=testing');
            $_ENV['APP_ENV'] = 'testing';
        }
        $this->now = new DateTimeImmutable('2027-01-02 02:30:00', new DateTimeZone('UTC'));
        $this->clock = new class($this->now) implements ClockInterface {
            public function __construct(private DateTimeImmutable $now) {}
            public function now(): DateTimeImmutable { return $this->now; }
        };
        $this->tempRoot = sys_get_temp_dir() . '/sa_f134_test_' . bin2hex(random_bytes(4));
        @mkdir($this->tempRoot, 0750, true);
    }

    public function __destruct()
    {
        $this->removeDir($this->tempRoot);
    }

    public function runAll(): void
    {
        $this->testEnumsAndRegistryRegisteredDomains();
        $this->testHybridPolicyEngineAndSecurityGuards();
        $this->testImportFieldAutoMapper();
        $this->testDataSampleGenerator();
        $this->testAdHocQuickImportLifecycleAndReplayProtection();
        $this->testAdHocQuickExportAndSavedRuntimeFilters();
        $this->testMigrationsViewsJsAndI18nInvariants();

        echo "✅ [OK] DataAccessPoliciesAndQuickUxTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(sprintf(
                'Assertion failed: %s (expected %s, got %s)',
                $message,
                var_export($expected, true),
                var_export($actual, true)
            ));
        }
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_dir($path)) {
                $this->removeDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildHarness(array $disabledModules = []): array
    {
        $pdo = new F134MockPdo();
        $auditLogs = [];
        $auditRepo = new class($pdo, $auditLogs) extends AuditLogRepository {
            /** @var array<int, array<string, mixed>> */
            public array $logs = [];
            public function __construct(PDO $pdo, array &$ref) { parent::__construct($pdo); }
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int
            {
                $this->logs[] = [
                    'actor'       => $dto->actorUserId,
                    'entity_type' => $dto->entityType,
                    'entity_id'   => $dto->entityId,
                    'action'      => $dto->action,
                    'old_values'  => $dto->oldValues,
                    'new_values'  => $dto->newValues,
                ];
                return count($this->logs);
            }
        };

        $cmdbHandler = new CmdbImportExportHandler($pdo, $auditRepo, $this->clock);
        $irmHandler = new IrmImportExportHandler($pdo, $auditRepo, $this->clock);
        $registry = new ImportExportRegistry([$cmdbHandler, $irmHandler]);

        $roles = [
            1 => new Role(1, 'admin', 'Administrator', null, true, UserRole::ADMIN, $this->now, ['data.cmdb.import', 'data.cmdb.export', 'data.irm.import', 'data.irm.export', 'data.templates.manage', 'data.policies.manage']),
            2 => new Role(2, 'hr_positions', 'HR Stellenpflege', null, false, UserRole::AGENT, $this->now, ['data.irm.import', 'data.irm.export', 'data.templates.manage']),
            3 => new Role(3, 'custom_admin_like', 'Delegierter Admin', null, false, UserRole::ADMIN, $this->now, ['data.cmdb.export']),
            4 => new Role(4, 'revisor', 'Revisor', null, true, UserRole::REVISOR, $this->now, ['data.history.view', 'data.irm.export']),
        ];

        $roleRepo = new class($pdo, $roles) extends RoleRepository {
            /** @param array<int, Role> $roles */
            public function __construct(PDO $pdo, private array $roles) { parent::__construct($pdo); }
            public function findAll(): array { return array_values($this->roles); }
            public function findById(int $id): ?Role { return $this->roles[$id] ?? null; }
            public function findBySlug(string $slug): ?Role
            {
                foreach ($this->roles as $r) {
                    if ($r->slug === $slug) {
                        return $r;
                    }
                }
                return null;
            }
        };

        $policyRepo = new class($pdo, $this->now) extends DataAccessPolicyRepository {
            /** @var array<int, array<string, list<DataAccessPolicy>>> */
            public array $store = [];
            private int $seq = 1;
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findByRoleId(int $roleId): array
            {
                $all = [];
                foreach ($this->store[$roleId] ?? [] as $list) {
                    foreach ($list as $p) {
                        $all[] = $p;
                    }
                }
                return $all;
            }
            public function findByRoleAndDomain(int $roleId, ImportExportDomain $domain): array
            {
                return $this->store[$roleId][$domain->value] ?? [];
            }
            public function replaceForRoleAndDomain(int $roleId, ImportExportDomain $domain, array $entries, ?int $updatedBy, DateTimeImmutable $nowUtc): void
            {
                $rows = [];
                foreach ($entries as $e) {
                    $rows[] = new DataAccessPolicy(
                        id:                 $this->seq++,
                        roleId:             $roleId,
                        domain:             $domain,
                        entityType:         $e->entityType,
                        canImport:          $e->canImport,
                        canExport:          $e->canExport,
                        canManageTemplates: $e->canManageTemplates,
                        updatedBy:          $updatedBy,
                        createdAt:          $nowUtc,
                        updatedAt:          $nowUtc,
                    );
                }
                $this->store[$roleId][$domain->value] = $rows;
            }
            public function deleteByRoleAndDomain(int $roleId, ImportExportDomain $domain): int
            {
                $count = count($this->store[$roleId][$domain->value] ?? []);
                unset($this->store[$roleId][$domain->value]);
                return $count;
            }
        };

        $moduleService = new class($pdo, $disabledModules) extends ModuleManagementService {
            /** @param list<string> $disabled */
            public function __construct(PDO $pdo, private array $disabled)
            {
                parent::__construct(pdo: $pdo);
            }
            public function isEnabled(SystemModule|string $module): bool
            {
                $val = $module instanceof SystemModule ? $module->value : (string) $module;
                return !in_array($val, $this->disabled, true);
            }
        };

        $policyService = new DataAccessPolicyService(
            pdo:                     $pdo,
            policyRepository:        $policyRepo,
            roleRepository:          $roleRepo,
            registry:                $registry,
            auditLogRepository:      $auditRepo,
            moduleManagementService: $moduleService,
            clock:                   $this->clock,
        );

        $templateRepo = new class($pdo, $this->now) extends ImportExportTemplateRepository {
            /** @var array<int, ImportExportTemplate> */
            public array $store = [];
            private int $seq = 1;
            public function __construct(PDO $pdo, private DateTimeImmutable $now) { parent::__construct($pdo); }
            public function findById(int $id): ?ImportExportTemplate { return $this->store[$id] ?? null; }
            public function findAll(?ImportExportDomain $domain = null, ?ImportExportType $type = null): array
            {
                return array_values(array_filter($this->store, static function (ImportExportTemplate $t) use ($domain, $type): bool {
                    if ($domain !== null && $t->domain !== $domain) return false;
                    if ($type !== null && $t->type !== $type) return false;
                    return true;
                }));
            }
            public function insert(SaveImportExportTemplateDto $dto): int
            {
                $id = $this->seq++;
                $this->store[$id] = new ImportExportTemplate(
                    id:             $id,
                    name:           $dto->name,
                    type:           $dto->type,
                    domain:         $dto->domain,
                    entityType:     $dto->entityType,
                    format:         $dto->format,
                    matchingKey:    $dto->matchingKey,
                    fieldMappings:  $dto->fieldMappings,
                    filterCriteria: $dto->filterCriteria,
                    description:    $dto->description,
                    createdBy:      $dto->createdBy,
                    createdAt:      $this->now,
                    updatedAt:      $this->now,
                );
                return $id;
            }
            public function update(SaveImportExportTemplateDto $dto): void {}
            public function delete(int $id): bool { unset($this->store[$id]); return true; }
        };

        $jobRepo = new class($pdo) extends ImportJobRepository {
            /** @var array<int, array<string, mixed>> */
            public array $rows = [];
            private int $seq = 1;
            public function __construct(PDO $pdo) { parent::__construct($pdo); }
            public function insert(array $data): int
            {
                $id = $this->seq++;
                $this->rows[$id] = $data;
                return $id;
            }
            public function update(int $id, array $data): void
            {
                if (isset($this->rows[$id])) {
                    $this->rows[$id] = array_merge($this->rows[$id], $data);
                }
            }
        };

        $storageDir = $this->tempRoot . '/imports_' . bin2hex(random_bytes(3));
        $templateService = new ImportExportTemplateService($templateRepo, $registry, $auditRepo);
        $importService = new ImportService($pdo, $templateRepo, $jobRepo, $auditRepo, $registry, $this->clock, new CsvParser(), new JsonParser(), $storageDir);
        $exportService = new ExportService($templateRepo, $registry, $auditRepo, $this->clock);
        $sampleService = new DataSampleGeneratorService($registry);

        return compact('pdo', 'auditRepo', 'registry', 'roles', 'policyRepo', 'policyService', 'templateRepo', 'templateService', 'jobRepo', 'importService', 'exportService', 'sampleService');
    }

    private function testEnumsAndRegistryRegisteredDomains(): void
    {
        $this->assertSame(7, count(ImportExportDomain::cases()), 'ImportExportDomain umfasst alle 7 Fachbereiche');
        $this->assertSame('data.locations.import', ImportExportDomain::LOCATIONS->importPermission(), 'LOCATIONS Import-Slug korrekt');
        $this->assertSame('data.contracts.export', ImportExportDomain::CONTRACTS->exportPermission(), 'CONTRACTS Export-Slug korrekt');
        $this->assertSame(SystemModule::CONTRACT_AND_LICENSE_MANAGEMENT, ImportExportDomain::CONTRACTS->requiredModule(), 'CONTRACTS erfordert SAM-Modul');
        $this->assertSame(null, ImportExportDomain::LOCATIONS->requiredModule(), 'LOCATIONS ist modulunabhängig');
        $this->assertSame(14, count(ImportExportDomain::allDomainPermissions()), '14 Fachbereichs-Import-/Export-Slugs');
        $this->assertSame('Import', DataAccessAction::IMPORT->label('de'), 'DataAccessAction::IMPORT Label DE');
        $this->assertSame('Manage Templates', DataAccessAction::MANAGE_TEMPLATES->label('en'), 'DataAccessAction::MANAGE_TEMPLATES Label EN');

        $h = $this->buildHarness();
        /** @var ImportExportRegistry $registry */
        $registry = $h['registry'];
        $regDomains = array_map(static fn(ImportExportDomain $d): string => $d->value, $registry->getRegisteredDomains());
        $this->assertSame(['cmdb', 'irm'], $regDomains, 'getRegisteredDomains() liefert nur registrierte Handler (keine leeren Enum-Leichen)');
    }

    private function testHybridPolicyEngineAndSecurityGuards(): void
    {
        $h = $this->buildHarness();
        /** @var DataAccessPolicyService $svc */
        $svc = $h['policyService'];
        /** @var array<int, Role> $roles */
        $roles = $h['roles'];
        $auditRepo = $h['auditRepo'];

        // 1. Default-Modus (keine data_access_policies): HR darf beide IRM-Entitäten importieren & exportieren
        $hrPerms = $roles[2]->permissionSlugs;
        $this->assert($svc->canAccessEntity(2, 'hr_positions', $hrPerms, false, ImportExportDomain::IRM, 'org_position', DataAccessAction::IMPORT), 'Default: HR darf org_position importieren');
        $this->assert($svc->canAccessEntity(2, 'hr_positions', $hrPerms, false, ImportExportDomain::IRM, 'irm_entitlement', DataAccessAction::IMPORT), 'Default: HR darf irm_entitlement importieren');
        $this->assert(!$svc->canAccessEntity(2, 'hr_positions', $hrPerms, false, ImportExportDomain::CMDB, 'configuration_item', DataAccessAction::IMPORT), 'Default: HR darf CMDB nicht importieren');
        $this->assert(!$svc->canAccessEntity(2, 'hr_positions', $hrPerms, false, ImportExportDomain::CMDB, 'configuration_item', DataAccessAction::MANAGE_TEMPLATES), 'Default: data.templates.manage gilt nicht für unberechtigte Domänen');

        // 2. System-Admin-Wildcard gilt strikt nur für role_slug === 'admin', NICHT für base_role === 'admin'
        $this->assert($svc->canAccessEntity(1, 'admin', [], false, ImportExportDomain::IRM, 'irm_entitlement', DataAccessAction::IMPORT), 'System-Admin hat Vollzugriff');
        $this->assert(!$svc->canAccessEntity(3, 'custom_admin_like', ['data.cmdb.export'], false, ImportExportDomain::CMDB, 'configuration_item', DataAccessAction::IMPORT), 'Custom-Rolle mit base_role=admin erhält KEINE Admin-Wildcard');
        $this->assert($svc->canAccessEntity(3, 'custom_admin_like', ['data.cmdb.export'], false, ImportExportDomain::CMDB, 'configuration_item', DataAccessAction::EXPORT), 'Custom-Rolle darf explizit gewährtes data.cmdb.export nutzen');

        // 3. Revisor-Schreibsperre (stets Fail-Closed)
        $this->assert(!$svc->canAccessEntity(4, 'revisor', ['data.irm.import', 'data.irm.export', 'data.templates.manage'], true, ImportExportDomain::IRM, 'org_position', DataAccessAction::IMPORT), 'Revisor darf niemals importieren');
        $this->assert(!$svc->canAccessEntity(4, 'revisor', ['data.irm.import', 'data.irm.export', 'data.templates.manage'], true, ImportExportDomain::IRM, 'org_position', DataAccessAction::MANAGE_TEMPLATES), 'Revisor darf niemals Vorlagen verwalten');
        $this->assert($svc->canAccessEntity(4, 'revisor', ['data.irm.export'], true, ImportExportDomain::IRM, 'org_position', DataAccessAction::EXPORT), 'Revisor darf freigegebene Exporte nutzen');

        // 4. Granularer Modus: HR darf nur org_position importieren/Vorlagen pflegen, irm_entitlement nur exportieren
        $svc->saveRolePolicies(
            new SaveRoleDataAccessPoliciesDto(
                roleId: 2,
                entries: [
                    new DataAccessPolicyEntryDto(ImportExportDomain::IRM, 'org_position', true, true, true),
                    new DataAccessPolicyEntryDto(ImportExportDomain::IRM, 'irm_entitlement', false, true, false),
                ],
                actorUserId: 1,
            ),
            [ImportExportDomain::IRM]
        );

        $this->assert($svc->canAccessEntity(2, 'hr_positions', $hrPerms, false, ImportExportDomain::IRM, 'org_position', DataAccessAction::IMPORT), 'Granular: HR darf org_position importieren');
        $this->assert(!$svc->canAccessEntity(2, 'hr_positions', $hrPerms, false, ImportExportDomain::IRM, 'irm_entitlement', DataAccessAction::IMPORT), 'Granular: HR darf irm_entitlement NICHT importieren');
        $this->assert($svc->canAccessEntity(2, 'hr_positions', $hrPerms, false, ImportExportDomain::IRM, 'irm_entitlement', DataAccessAction::EXPORT), 'Granular: HR darf irm_entitlement weiterhin exportieren');
        $this->assert(!$svc->canAccessEntity(2, 'hr_positions', $hrPerms, false, ImportExportDomain::IRM, 'irm_entitlement', DataAccessAction::MANAGE_TEMPLATES), 'Granular: HR darf irm_entitlement-Vorlagen NICHT verwalten');
        $this->assertSame(['org_position' => 'Organisatorische Stellen'], $svc->getAllowedEntitiesForDomain(2, 'hr_positions', $hrPerms, false, ImportExportDomain::IRM, DataAccessAction::IMPORT), 'getAllowedEntitiesForDomain filtert zielobjektfein');

        $lastAudit = end($auditRepo->logs);
        $this->assertSame('data_access_policy_updated', $lastAudit['action'] ?? null, 'Policy-Änderung wird auditiert');

        // 5. Matrix-Aufbereitung spiegelt Granular-Zustand exakt wider
        $matrix = $svc->buildMatrixForRole($roles[2]);
        $this->assertSame(true, $matrix['irm']['is_granular'] ?? false, 'Matrix kennzeichnet IRM als granular');
        $this->assertSame(false, $matrix['cmdb']['is_granular'] ?? true, 'Matrix kennzeichnet CMDB als Default');

        // 6. Reset stellt Domain-RBAC-Standard wieder her + auditiert
        $svc->resetRoleDomainPolicies(2, ImportExportDomain::IRM, 1);
        $this->assert($svc->canAccessEntity(2, 'hr_positions', $hrPerms, false, ImportExportDomain::IRM, 'irm_entitlement', DataAccessAction::IMPORT), 'Nach Reset gilt wieder Domain-RBAC-Standard');
        $lastAuditReset = end($auditRepo->logs);
        $this->assertSame('data_access_policy_reset', $lastAuditReset['action'] ?? null, 'Policy-Reset wird auditiert');

        // 7. Schutz-Guardrails: admin unveränderlich & Revisor darf keine Schreibrechte erhalten
        $adminRejected = false;
        try {
            $svc->saveRolePolicies(new SaveRoleDataAccessPoliciesDto(1, [], 1), [ImportExportDomain::CMDB]);
        } catch (ValidationException) {
            $adminRejected = true;
        }
        $this->assert($adminRejected, 'Systemrolle admin kann nicht eingeschränkt werden');

        $revisorWriteRejected = false;
        try {
            $svc->saveRolePolicies(
                new SaveRoleDataAccessPoliciesDto(4, [new DataAccessPolicyEntryDto(ImportExportDomain::IRM, 'org_position', true, true, false)], 1),
                [ImportExportDomain::IRM]
            );
        } catch (ValidationException) {
            $revisorWriteRejected = true;
        }
        $this->assert($revisorWriteRejected, 'Revisor-Rolle lehnt canImport=true fail-closed ab');

        // 8. Deaktiviertes Fachmodul sperrt Domäne fail-closed (auch für Admin!)
        $hDisabled = $this->buildHarness(disabledModules: ['irm']);
        /** @var DataAccessPolicyService $svcDisabled */
        $svcDisabled = $hDisabled['policyService'];
        $this->assert(!$svcDisabled->canAccessEntity(1, 'admin', [], false, ImportExportDomain::IRM, 'org_position', DataAccessAction::IMPORT), 'Deaktiviertes IRM-Modul blockiert auch Admin fail-closed');
        $this->assert($svcDisabled->canAccessEntity(1, 'admin', [], false, ImportExportDomain::CMDB, 'configuration_item', DataAccessAction::IMPORT), 'Aktives CMDB-Modul bleibt erreichbar');
    }

    private function testImportFieldAutoMapper(): void
    {
        $h = $this->buildHarness();
        /** @var ImportExportRegistry $registry */
        $registry = $h['registry'];
        $cmdb = $registry->getHandler(ImportExportDomain::CMDB);
        $mapper = new ImportFieldAutoMapper();

        $headers = ['Hostname', 'Inventarnummer', 'ci_number', 'Gerätetyp', 'IP', 'Unbekannte_Spalte'];
        $sampleRows = [
            ['Hostname' => 'web-01', 'Inventarnummer' => 'INV-100', 'ci_number' => 'CI-SRV-1', 'Gerätetyp' => 'server', 'IP' => '10.0.0.5', 'Unbekannte_Spalte' => 'xyz'],
        ];
        $suggestions = $mapper->suggestMappings(
            $headers,
            $sampleRows,
            $cmdb->getAvailableFields('configuration_item'),
            $cmdb instanceof \App\Services\ImportExport\DomainImportExportCapabilitiesInterface ? $cmdb->getFieldAliases('configuration_item') : [],
        );

        $byCol = [];
        foreach ($suggestions as $s) {
            $byCol[$s->sourceColumn] = $s;
        }

        $this->assertSame('name', $byCol['Hostname']->targetField, 'Alias Hostname -> name');
        $this->assertSame('alias', $byCol['Hostname']->confidence, 'Hostname Konfidenz alias');
        $this->assertSame('asset_tag', $byCol['Inventarnummer']->targetField, 'Label Inventarnummer -> asset_tag');
        $this->assertSame('exact', $byCol['Inventarnummer']->confidence, 'Inventarnummer Konfidenz exact');
        $this->assertSame('ci_number', $byCol['ci_number']->targetField, 'Key ci_number -> ci_number');
        $this->assertSame('type', $byCol['Gerätetyp']->targetField, 'Umlaut-Alias Gerätetyp -> type');
        $this->assertSame('ip_address', $byCol['IP']->targetField, 'Alias IP -> ip_address');
        $this->assertSame(null, $byCol['Unbekannte_Spalte']->targetField, 'Unbekannte Spalte bleibt unzugeordnet');
        $this->assertSame('none', $byCol['Unbekannte_Spalte']->confidence, 'Unbekannte Spalte Konfidenz none');
        $this->assertSame(['web-01'], $byCol['Hostname']->sampleValues, 'Beispielwerte werden extrahiert');
    }

    private function testDataSampleGenerator(): void
    {
        $h = $this->buildHarness();
        /** @var DataSampleGeneratorService $sampleSvc */
        $sampleSvc = $h['sampleService'];

        $csvDoc = $sampleSvc->generateForEntity(ImportExportDomain::CMDB, 'configuration_item', ExportFormat::CSV);
        $this->assert(str_starts_with($csvDoc->content, "\xEF\xBB\xBF"), 'Muster-CSV startet mit UTF-8 BOM');
        $this->assert(str_contains($csvDoc->content, 'name;asset_tag;ci_number'), 'Muster-CSV enthält CMDB-Kopfzeilen');
        $this->assert(str_contains($csvDoc->content, 'app-srv-01'), 'Muster-CSV enthält realistische Beispielzeile');

        $jsonDoc = $sampleSvc->generateForEntity(ImportExportDomain::IRM, 'org_position', ExportFormat::JSON);
        $decoded = json_decode($jsonDoc->content, true);
        $this->assert(is_array($decoded) && count($decoded) === 2, 'Muster-JSON für org_position liefert 2 valide Beispielzeilen');
        $this->assertSame('POS-IT-LEAD', $decoded[0]['code'] ?? null, 'Muster-JSON enthält Stellencode');

        $tpl = new ImportExportTemplate(
            id: 5, name: 'Eigene Stellen-CSV', type: ImportExportType::IMPORT,
            domain: ImportExportDomain::IRM, entityType: 'org_position', format: ExportFormat::CSV,
            matchingKey: 'code',
            fieldMappings: [
                new FieldMappingItemDto('Kürzel', 'code', null, true, true),
                new FieldMappingItemDto('Stellenname', 'name', null, true, false),
            ],
            filterCriteria: null, description: null, createdBy: 1, createdAt: $this->now, updatedAt: $this->now
        );
        $tplSample = $sampleSvc->generateForTemplate($tpl);
        $this->assert(str_contains($tplSample->content, 'Kürzel;Stellenname'), 'Vorlagen-Musterdatei übernimmt benutzerdefinierte Spaltenüberschriften');
    }

    private function testAdHocQuickImportLifecycleAndReplayProtection(): void
    {
        $h = $this->buildHarness();
        /** @var ImportService $importSvc */
        $importSvc = $h['importService'];
        /** @var ImportExportTemplateService $tplSvc */
        $tplSvc = $h['templateService'];
        /** @var F134MockPdo $pdo */
        $pdo = $h['pdo'];
        $jobRepo = $h['jobRepo'];

        $csvFile = $this->tempRoot . '/positions_quick.csv';
        file_put_contents($csvFile, "Kürzel;Stellenbezeichnung;Abteilung;Aktiv\nPOS-FIN-01;Buchhalter;Finanzen;1\nPOS-FIN-02;Controlling;Finanzen;1\n");

        // Schritt 1: Inspect & Auto-Mapping
        $inspect = $importSvc->inspectForQuickImport(
            domain:           ImportExportDomain::IRM,
            entityType:       'org_position',
            uploadedTmpPath:  $csvFile,
            originalFilename: 'positions_quick.csv',
            userId:           1,
        );
        $this->assertSame(2, $inspect->totalRows, 'Quick-Inspect zählt 2 Datenzeilen');
        $this->assertSame('code', $inspect->suggestedMatchingKey, 'Quick-Inspect schlägt code als Matching-Key vor');

        $mappings = [];
        foreach ($inspect->suggestions as $s) {
            if ($s->targetField !== null) {
                $mappings[] = new FieldMappingItemDto($s->sourceColumn, $s->targetField, null, false, $s->targetField === 'code');
            }
        }
        $this->assertSame(4, count($mappings), 'Alle 4 Spalten wurden automatisch gemappt');

        // Schritt 2: Ad-hoc Dry-Run Preview (ohne Vorlage speichern)
        $preview = $importSvc->previewAdHoc(new AdHocImportPreviewRequestDto(
            stagingToken:    $inspect->stagingToken,
            domain:          ImportExportDomain::IRM,
            entityType:      'org_position',
            matchingKey:     'code',
            fieldMappings:   $mappings,
            mode:            ImportMode::UPSERT,
            transactionMode: ImportTransactionMode::ROLLBACK_ON_ERROR,
            userId:          1,
            saveAsTemplate:  false,
        ));
        $this->assertSame(true, $preview->isAdHoc, 'Ad-hoc-Preview markiert isAdHoc=true');
        $this->assertSame(0, $preview->templateId, 'Ad-hoc-Preview ohne Speichern hat templateId=0');
        $this->assertSame(2, $preview->insertCount, 'Dry-Run erkennt 2 Neuanlagen');
        $this->assertSame(0, $preview->errorCount, 'Dry-Run meldet 0 Fehler');
        $this->assertSame(true, $preview->canExecute, 'Ad-hoc-Preview ist ausführbar');

        // Fremder Benutzer darf Staging-Meta nicht lesen
        $this->assertSame(null, $importSvc->readStagingMeta($inspect->stagingToken, 999), 'Staging-Token ist strikt an Owner-User-ID gebunden');
        $this->assert(is_array($importSvc->readStagingMeta($inspect->stagingToken, 1)), 'Owner darf Staging-Meta prüfen');

        // Schritt 3: Ad-hoc Ausführung (templateId = 0)
        $execResult = $importSvc->execute(new ImportExecutionRequestDto(
            stagingToken:    $inspect->stagingToken,
            templateId:      0,
            mode:            ImportMode::UPSERT,
            transactionMode: ImportTransactionMode::ROLLBACK_ON_ERROR,
            userId:          1,
        ));
        $this->assertSame(ImportJobStatus::COMPLETED, $execResult->status, 'Ad-hoc-Import erfolgreich abgeschlossen');
        $this->assertSame(2, $execResult->insertedCount, '2 Stellen wurden angelegt');
        $this->assertSame(2, count($pdo->positions), 'Beide Stellen existieren in DB');
        $this->assertSame(null, $jobRepo->rows[$execResult->jobId]['template_id'], 'Ad-hoc-Job speichert template_id=NULL');

        // Replay-Schutz
        $replayBlocked = false;
        try {
            $importSvc->execute(new ImportExecutionRequestDto(
                stagingToken:    $inspect->stagingToken,
                templateId:      0,
                mode:            ImportMode::UPSERT,
                transactionMode: ImportTransactionMode::ROLLBACK_ON_ERROR,
                userId:          1,
            ));
        } catch (RuntimeException) {
            $replayBlocked = true;
        }
        $this->assert($replayBlocked, 'Ad-hoc Staging-Token kann nicht zweimal ausgeführt werden');

        // Schritt 4: Quick-Preview mit gleichzeitigem Speichern als Vorlage
        $inspect2 = $importSvc->inspectForQuickImport(ImportExportDomain::IRM, 'org_position', $csvFile, 'positions_quick.csv', 1);
        $previewSaved = $importSvc->previewAdHoc(
            new AdHocImportPreviewRequestDto(
                stagingToken:        $inspect2->stagingToken,
                domain:              ImportExportDomain::IRM,
                entityType:          'org_position',
                matchingKey:         'code',
                fieldMappings:       $mappings,
                mode:                ImportMode::UPSERT,
                transactionMode:     ImportTransactionMode::ROLLBACK_ON_ERROR,
                userId:              1,
                saveAsTemplate:      true,
                templateName:        'Finanz-Stellen Import',
                templateDescription: 'Gespeichert aus Schnell-Import',
            ),
            $tplSvc
        );
        $this->assert($previewSaved->templateId > 0, 'saveAsTemplate legt neue wiederverwendbare Import-Vorlage an');
        $this->assertSame(false, $previewSaved->isAdHoc, 'Nach Vorlagen-Speicherung ist isAdHoc=false');
        $this->assertSame(2, $previewSaved->updateCount, 'Wiederholter Dry-Run erkennt bestehende 2 Stellen als Update');
    }

    private function testAdHocQuickExportAndSavedRuntimeFilters(): void
    {
        $h = $this->buildHarness();
        /** @var F134MockPdo $pdo */
        $pdo = $h['pdo'];
        /** @var ExportService $exportSvc */
        $exportSvc = $h['exportService'];
        /** @var ImportExportTemplateService $tplSvc */
        $tplSvc = $h['templateService'];
        $auditRepo = $h['auditRepo'];

        $pdo->cis = [
            1 => ['ci_number' => 'CI-SRV-01', 'name' => 'app-prod-01', 'type' => 'server', 'status' => 'operational', 'asset_tag' => 'INV-1', 'attributes' => json_encode(['serial_number' => 'SN-1']), 'location' => 'RZ1', 'ip_address' => '10.0.0.1', 'owner_email' => 'a@example.org', 'discovery_source' => 'manual', 'created_at' => '2026-01-01', 'updated_at' => '2026-01-01'],
            2 => ['ci_number' => 'CI-WS-01', 'name' => 'laptop-01', 'type' => 'workstation', 'status' => 'decommissioned', 'asset_tag' => 'INV-2', 'attributes' => null, 'location' => 'Büro', 'ip_address' => null, 'owner_email' => 'b@example.org', 'discovery_source' => 'manual', 'created_at' => '2026-01-01', 'updated_at' => '2026-01-01'],
        ];

        // 1. Schnell-Export mit Spaltenauswahl, Filter & saveAsTemplate
        $doc = $exportSvc->generateAdHocExport(
            new AdHocExportRequestDto(
                domain:         ImportExportDomain::CMDB,
                entityType:     'configuration_item',
                format:         ExportFormat::JSON,
                selectedFields: ['ci_number', 'name', 'type'],
                filters:        ['type' => 'server', 'status' => 'operational'],
                userId:         1,
                saveAsTemplate: true,
                templateName:   'Aktive Server',
            ),
            $tplSvc
        );

        $rows = json_decode($doc->content, true);
        $this->assert(is_array($rows) && count($rows) === 1, 'Schnell-Export filtert auf genau 1 aktiven Server');
        $this->assertSame(['ci_number', 'name', 'type'], array_keys($rows[0]), 'Schnell-Export enthält exakt die gewählten Spalten');
        $this->assertSame('app-prod-01', $rows[0]['name'] ?? null, 'Gefilterter Datensatz korrekt');

        $savedTemplates = $tplSvc->listTemplates(ImportExportDomain::CMDB, ImportExportType::EXPORT);
        $this->assertSame(1, count($savedTemplates), 'Schnell-Export hat Export-Vorlage mit Filtern gespeichert');
        $this->assertSame(['type' => 'server', 'status' => 'operational'], $savedTemplates[0]->filterCriteria, 'Gespeicherte Vorlage übernimmt filter_criteria');

        // 2. Vorlagen-Export wendet gespeicherte Filter an UND lässt Laufzeit-Override zu
        $tplDocDefault = $exportSvc->generateExport(new ExportExecutionRequestDto(templateId: $savedTemplates[0]->id, filters: null, userId: 1));
        $tplRowsDefault = json_decode($tplDocDefault->content, true);
        $this->assertSame(1, count($tplRowsDefault), 'Vorlagen-Export wendet gespeicherte filter_criteria an');

        $tplDocOverride = $exportSvc->generateExport(new ExportExecutionRequestDto(
            templateId: $savedTemplates[0]->id,
            filters:    ['type' => 'workstation', 'status' => 'decommissioned'],
            userId:     1,
        ));
        $tplRowsOverride = json_decode($tplDocOverride->content, true);
        $this->assertSame(1, count($tplRowsOverride), 'Laufzeit-Filter übersteuern gespeicherte Standard-Filter');
        $this->assertSame('laptop-01', $tplRowsOverride[0]['name'] ?? null, 'Laufzeit-Override liefert erwartete Workstation');

        $adHocAudits = array_filter($auditRepo->logs, static fn(array $l): bool => ($l['action'] ?? '') === 'ad_hoc_export_generated');
        $this->assert(count($adHocAudits) >= 1, 'Schnell-Export schreibt ad_hoc_export_generated Audit-Log');
    }

    private function testMigrationsViewsJsAndI18nInvariants(): void
    {
        $root = dirname(__DIR__, 2);

        foreach ([
            'database/migrations/111_add_data_access_policies_and_permissions.sql',
            'database/migrations/mysql/111_add_data_access_policies_and_permissions.sql',
            'database/migrations/pgsql/111_add_data_access_policies_and_permissions.sql',
            'database/migrations/sqlsrv/111_add_data_access_policies_and_permissions.sql',
        ] as $rel) {
            $path = $root . '/' . $rel;
            $this->assert(is_file($path), "Migration existiert: {$rel}");
            $sql = (string) file_get_contents($path);
            $this->assert(str_contains($sql, 'data_access_policies') && str_contains($sql, 'data.policies.manage') && str_contains($sql, 'data.service_desk.export'), "Migration enthält Tabelle und neue Permissions: {$rel}");
        }

        $sqlsrvSql = (string) file_get_contents($root . '/database/migrations/sqlsrv/111_add_data_access_policies_and_permissions.sql');
        $this->assert(str_contains($sqlsrvSql, 'ON DELETE NO ACTION'), 'SQL Server Migration vermeidet Multiple Cascade Paths (Msg 1785)');

        $migSvc = (string) file_get_contents($root . '/app/Services/DatabaseMigrationService.php');
        $this->assert(str_contains($migSvc, "'data_access_policies'"), 'data_access_policies ist in DatabaseMigrationService::TRANSFER_ORDER registriert');

        $routesSrc = (string) file_get_contents($root . '/app/Config/routes.php');
        foreach (['/data/sample', '/data/import/quick-inspect', '/data/import/quick-preview', '/data/export/quick-download', '/data/permissions', '/data/permissions/reset', '/api/data/template-meta'] as $route) {
            $this->assert(str_contains($routesSrc, "'{$route}'"), "Route registriert: {$route}");
        }

        $jsPath = $root . '/public/assets/js/modules/data_management.js';
        $this->assert(is_file($jsPath), 'ES6-Modul data_management.js existiert');
        $jsSrc = (string) file_get_contents($jsPath);
        $jsDe = require $root . '/lang/de/js.php';
        $jsEn = require $root . '/lang/en/js.php';
        preg_match_all("/\bt\(\s*'(data\.[^']+)'/", $jsSrc, $m);
        $usedKeys = array_values(array_unique($m[1] ?? []));
        $this->assert(count($usedKeys) >= 3, 'data_management.js nutzt i18n-Schlüssel unter data.*');
        foreach ($usedKeys as $dotKey) {
            $parts = explode('.', $dotKey);
            $valDe = $jsDe;
            $valEn = $jsEn;
            foreach ($parts as $p) {
                $valDe = is_array($valDe) && array_key_exists($p, $valDe) ? $valDe[$p] : null;
                $valEn = is_array($valEn) && array_key_exists($p, $valEn) ? $valEn[$p] : null;
            }
            $this->assert(is_string($valDe) && $valDe !== '', "JS-Key '{$dotKey}' existiert in lang/de/js.php");
            $this->assert(is_string($valEn) && $valEn !== '', "JS-Key '{$dotKey}' existiert in lang/en/js.php");
        }
    }
}
