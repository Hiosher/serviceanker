<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\Admin\CmdbTemplateController;
use App\Controllers\CmdbController;
use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\DTOs\CmdbDiscoveryPayloadDto;
use App\DTOs\CmdbNumberingRuleDto;
use App\DTOs\CreateConfigurationItemDto;
use App\DTOs\CustomFieldDefinitionDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveCmdbTypeTemplateDto;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\CmdbNumberCounterScope;
use App\Enums\CmdbNumberField;
use App\Enums\CmdbNumberResetPeriod;
use App\Enums\ImportMode;
use App\Exceptions\ValidationException;
use App\Models\CmdbTypeTemplate;
use App\Models\ConfigurationItem;
use App\Models\CustomCiType;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbNumberSequenceRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\CmdbTypeTemplateRepository;
use App\Services\AssetLabelService;
use App\Services\AuditLoggerService;
use App\Services\CmdbNumberingService;
use App\Services\CmdbService;
use App\Services\ImportExport\CmdbImportExportHandler;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));
require_once dirname(__DIR__, 2) . '/app/Core/View.php';

/**
 * Unit- & Integrationstests für benutzerdefinierte CMDB-Gerätetypen & Vorlagen (F-109).
 */
final class CustomCmdbDeviceTypesTest
{
    private int $assertions = 0;

    public function runAll(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_save_path('/tmp');
            @Session::start();
        }

        echo "⏳ Starte Tests für benutzerdefinierte CMDB-Gerätetypen (F-109)...\n";

        $this->testMigration092IntegrityAcrossAllDialects();
        $this->testCustomCiTypeSlugValidationAndIcons();
        $this->testRepositoryLazyHydrationOfCustomTypeMetadata();
        $this->testCreateEditCiLifecycleAndDeleteProtection();
        $this->testControllerCreateStoreRedirectAndDeleteFlows();
        $this->testImportExportAndDiscoveryWithCustomDeviceType();

        echo "✅ [OK] CustomCmdbDeviceTypesTest: Alle {$this->assertions} Assertions erfolgreich bestanden.\n";
    }

    /**
     * @return array<string, mixed>
     */
    private function createInMemoryHarness(): array
    {
        CustomCiType::clearMetadataCache();

        $store = new \stdClass();
        /** @var array<int, ConfigurationItem> */
        $store->cis = [];
        /** @var array<string, CmdbTypeTemplate> */
        $store->templates = [];
        /** @var array<string, int> */
        $store->sequences = [];
        /** @var list<RecordAuditLogDto> */
        $store->auditLogs = [];
        $store->nextCiId = 1;
        $store->nextTplId = 1;

        $clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable
            {
                return new DateTimeImmutable('2026-12-26 10:00:00', new DateTimeZone('UTC'));
            }
        };

        $defaults = [
            'server'        => 'CI-SRV-{JJ}####',
            'workstation'   => 'CI-WS-{JJ}####',
            'network'       => 'CI-NET-{JJ}####',
            'software'      => 'CI-SW-{JJ}####',
            'cloud_service' => 'CI-CLD-{JJ}####',
            'database'      => 'CI-DB-{JJ}####',
        ];
        foreach ($defaults as $typeVal => $pat) {
            $store->templates[$typeVal] = new CmdbTypeTemplate(
                id:                  $store->nextTplId++,
                ciType:              CiType::from($typeVal),
                fields:              [],
                ciNumberPattern:     $pat,
                ciNumberResetPeriod: CmdbNumberResetPeriod::YEARLY,
                ciNumberAllowManual: true,
                isSystem:            true,
            );
        }

        $pdo = new class($store, $clock) extends PDO {
            private bool $inTx = false;
            public int $lastInsertIdVal = 0;

            public function __construct(
                private \stdClass $store,
                private ClockInterface $clock,
            ) {}

            public function beginTransaction(): bool { $this->inTx = true; return true; }
            public function commit(): bool { $this->inTx = false; return true; }
            public function rollBack(): bool { $this->inTx = false; return true; }
            public function inTransaction(): bool { return $this->inTx; }
            public function lastInsertId(?string $name = null): string|false { return (string) $this->lastInsertIdVal; }
            public function getAttribute(int $attribute): mixed
            {
                return $attribute === PDO::ATTR_DRIVER_NAME ? 'mysql' : null;
            }

            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
            {
                $stmt = $this->prepare($query);
                if ($stmt !== false) {
                    $stmt->execute();
                }
                return $stmt;
            }

            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                return new class($query, $this->store, $this->clock, $this) extends PDOStatement {
                    /** @var list<array<string, mixed>> */
                    private array $rows = [];
                    private int $cursor = 0;

                    public function __construct(
                        private string $sql,
                        private \stdClass $store,
                        private ClockInterface $clock,
                        private object $pdoRef,
                    ) {}

                    public function execute(?array $params = null): bool
                    {
                        $params = $params ?? [];
                        $this->rows = [];
                        $this->cursor = 0;

                        if (str_contains($this->sql, 'FROM `cmdb_type_templates`')) {
                            if (isset($params[':ci_type'])) {
                                $tpl = $this->store->templates[$params[':ci_type']] ?? null;
                                if ($tpl instanceof CmdbTypeTemplate) {
                                    $this->rows = [$this->templateToRow($tpl)];
                                }
                            } else {
                                foreach ($this->store->templates as $tpl) {
                                    $this->rows[] = $this->templateToRow($tpl);
                                }
                            }
                            return true;
                        }

                        if (str_contains($this->sql, 'INSERT INTO `configuration_items`')) {
                            $id = $this->store->nextCiId++;
                            $typeRaw = strtolower(trim((string) ($params[':type'] ?? 'server')));
                            $tpl = $this->store->templates[$typeRaw] ?? null;
                            $type = CustomCiType::resolve(
                                $typeRaw,
                                $tpl instanceof CmdbTypeTemplate ? $tpl->label : null,
                                $tpl instanceof CmdbTypeTemplate ? $tpl->icon : null,
                            );
                            $status = CiStatus::tryFrom((string) ($params[':status'] ?? 'operational')) ?? CiStatus::OPERATIONAL;
                            $now = $this->clock->now();
                            $attrsRaw = $params[':attributes'] ?? null;
                            $attrs = is_string($attrsRaw) ? json_decode($attrsRaw, true) : (is_array($attrsRaw) ? $attrsRaw : null);

                            $this->store->cis[$id] = new ConfigurationItem(
                                id:         $id,
                                ciNumber:   (string) ($params[':ci_number'] ?? ''),
                                name:       (string) ($params[':name'] ?? ''),
                                type:       $type,
                                status:     $status,
                                ownerId:    isset($params[':owner_id']) ? (int) $params[':owner_id'] : null,
                                ownerName:  null,
                                location:   isset($params[':location']) ? (string) $params[':location'] : null,
                                ipAddress:  isset($params[':ip_address']) ? (string) $params[':ip_address'] : null,
                                attributes: is_array($attrs) ? $attrs : null,
                                createdAt:  $now,
                                updatedAt:  $now,
                                assetTag:   isset($params[':asset_tag']) && trim((string) $params[':asset_tag']) !== '' ? trim((string) $params[':asset_tag']) : null,
                            );
                            $this->pdoRef->lastInsertIdVal = $id;
                            return true;
                        }

                        return true;
                    }

                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                    {
                        return $this->rows[$this->cursor++] ?? false;
                    }

                    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
                    {
                        return $this->rows;
                    }

                    public function fetchColumn(int $column = 0): mixed
                    {
                        $row = $this->rows[$this->cursor++] ?? null;
                        if (!is_array($row)) {
                            return false;
                        }
                        $vals = array_values($row);
                        return $vals[$column] ?? false;
                    }

                    /**
                     * @return array<string, mixed>
                     */
                    private function templateToRow(CmdbTypeTemplate $tpl): array
                    {
                        return [
                            'id'                      => $tpl->id,
                            'ci_type'                 => $tpl->ciType->value,
                            'label'                   => $tpl->label,
                            'icon'                    => $tpl->icon,
                            'is_system'               => $tpl->isSystemType() ? 1 : 0,
                            'schema_definition'       => json_encode($tpl->toSchemaArray(), JSON_UNESCAPED_UNICODE),
                            'ci_number_pattern'       => $tpl->ciNumberPattern,
                            'ci_number_reset_period'  => $tpl->ciNumberResetPeriod->value,
                            'ci_number_allow_manual'  => $tpl->ciNumberAllowManual ? 1 : 0,
                            'asset_tag_pattern'       => $tpl->assetTagPattern,
                            'asset_tag_reset_period'  => $tpl->assetTagResetPeriod->value,
                            'asset_tag_counter_scope' => $tpl->assetTagCounterScope->value,
                            'asset_tag_allow_manual'  => $tpl->assetTagAllowManual ? 1 : 0,
                            'asset_tag_auto_channels' => $tpl->assetTagAutoChannels ? 1 : 0,
                            'created_at'              => '2026-12-26 10:00:00',
                            'updated_at'              => '2026-12-26 10:00:00',
                        ];
                    }
                };
            }
        };

        $auditRepo = new class($store) extends AuditLogRepository {
            public function __construct(private \stdClass $store) {}
            public function insert(RecordAuditLogDto $dto, ?DateTimeImmutable $recordedAt = null): int
            {
                $this->store->auditLogs[] = $dto;
                return count($this->store->auditLogs);
            }
        };
        $auditLogger = new AuditLoggerService($auditRepo, $clock);

        $cmdbRepo = new class($pdo, $store, $clock) extends CmdbRepository {
            public function __construct(PDO $p, private \stdClass $store, private ClockInterface $clock)
            {
                parent::__construct($p);
            }

            public function findById(int $id): ?ConfigurationItem { return $this->store->cis[$id] ?? null; }
            public function findByCiNumber(string $ciNumber): ?ConfigurationItem
            {
                foreach ($this->store->cis as $ci) {
                    if ($ci->ciNumber === $ciNumber) {
                        return $ci;
                    }
                }
                return null;
            }
            public function findByAssetTag(string $assetTag): ?ConfigurationItem
            {
                foreach ($this->store->cis as $ci) {
                    if ($ci->assetTag === $assetTag) {
                        return $ci;
                    }
                }
                return null;
            }
            public function findAll(CiType|CustomCiType|null $type = null, ?CiStatus $status = null, ?string $search = null): array
            {
                return array_values(array_filter(
                    $this->store->cis,
                    static fn(ConfigurationItem $ci): bool => ($type === null || $ci->type->value === $type->value)
                        && ($status === null || $ci->status === $status),
                ));
            }
            public function countByTypeKey(string $typeKey): int
            {
                $key = strtolower(trim($typeKey));
                $cnt = 0;
                foreach ($this->store->cis as $ci) {
                    if ($ci->type->value === $key) {
                        $cnt++;
                    }
                }
                return $cnt;
            }
            public function countAllGroupedByType(): array
            {
                $counts = [];
                foreach ($this->store->cis as $ci) {
                    $k = $ci->type->value;
                    $counts[$k] = ($counts[$k] ?? 0) + 1;
                }
                return $counts;
            }
            public function insertCi(
                string $ciNumber,
                string $name,
                CiType|CustomCiType $type,
                CiStatus $status,
                ?int $ownerId,
                ?string $location,
                ?string $ipAddress,
                ?array $attributes,
                ?string $assetTag = null,
                ?string $barcodeData = null,
                ?string $discoverySource = null,
                ?DateTimeImmutable $lastDiscoverySyncAt = null
            ): int {
                $id = $this->store->nextCiId++;
                $now = $this->clock->now();
                $this->store->cis[$id] = new ConfigurationItem(
                    id:         $id,
                    ciNumber:   $ciNumber,
                    name:       $name,
                    type:       $type,
                    status:     $status,
                    ownerId:    $ownerId,
                    ownerName:  null,
                    location:   $location,
                    ipAddress:  $ipAddress,
                    attributes: $attributes,
                    createdAt:  $now,
                    updatedAt:  $now,
                    assetTag:   $assetTag,
                    barcodeData: $barcodeData,
                );
                return $id;
            }
        };

        $tplRepo = new class($pdo, $store) extends CmdbTypeTemplateRepository {
            public function __construct(PDO $p, private \stdClass $store) { parent::__construct($p); }
            public function findAll(): array { return $this->store->templates; }
            public function findByType(CiType|CustomCiType|string $type): ?CmdbTypeTemplate
            {
                $key = is_string($type) ? strtolower(trim($type)) : $type->value;
                return $this->store->templates[$key] ?? null;
            }
            public function syncSharedAssetTagResetPeriod(CmdbNumberResetPeriod $resetPeriod): void
            {
                foreach ($this->store->templates as $k => $tpl) {
                    if ($tpl->assetTagCounterScope === CmdbNumberCounterScope::SHARED) {
                        $this->store->templates[$k] = new CmdbTypeTemplate(
                            id:                   $tpl->id,
                            ciType:               $tpl->ciType,
                            fields:               $tpl->fields,
                            createdAt:            $tpl->createdAt,
                            updatedAt:            $tpl->updatedAt,
                            ciNumberPattern:      $tpl->ciNumberPattern,
                            ciNumberResetPeriod:  $tpl->ciNumberResetPeriod,
                            ciNumberAllowManual:  $tpl->ciNumberAllowManual,
                            assetTagPattern:      $tpl->assetTagPattern,
                            assetTagResetPeriod:  $resetPeriod,
                            assetTagCounterScope: $tpl->assetTagCounterScope,
                            assetTagAllowManual:  $tpl->assetTagAllowManual,
                            assetTagAutoChannels: $tpl->assetTagAutoChannels,
                            label:                $tpl->label,
                            icon:                 $tpl->icon,
                            isSystem:             $tpl->isSystem,
                        );
                    }
                }
            }
            public function upsertWithNumbering(
                CiType|CustomCiType $type,
                array $fields,
                ?CmdbNumberingRuleDto $ciNumberRule = null,
                ?CmdbNumberingRuleDto $assetTagRule = null,
                ?string $label = null,
                ?string $icon = null,
                ?bool $isSystem = null,
                ?bool $supportsPersonalAssignment = null,
            ): CmdbTypeTemplate {
                $existing = $this->store->templates[$type->value] ?? null;
                $normalized = [];
                foreach ($fields as $f) {
                    $normalized[] = $f instanceof CustomFieldDefinitionDto ? $f : CustomFieldDefinitionDto::fromArray((array) $f);
                }
                $effectiveIsSystem = $isSystem ?? ($type instanceof CiType || ($existing !== null && $existing->isSystemType()));
                $effectiveLabel = $effectiveIsSystem ? null : ($label ?? $existing?->label);
                $effectiveIcon = $effectiveIsSystem ? null : ($icon ?? $existing?->icon ?? CustomCiType::DEFAULT_ICON);
                $resolvedType = CustomCiType::resolve($type->value, $effectiveLabel, $effectiveIcon);

                $ciRule = $ciNumberRule ?? $existing?->ciNumberRule() ?? new CmdbNumberingRuleDto(null, CmdbNumberResetPeriod::YEARLY, true);
                $assetRule = $assetTagRule ?? $existing?->assetTagRule() ?? new CmdbNumberingRuleDto(null, CmdbNumberResetPeriod::NEVER, true);

                $tpl = new CmdbTypeTemplate(
                    id:                   $existing?->id ?? $this->store->nextTplId++,
                    ciType:               $resolvedType,
                    fields:               $normalized,
                    ciNumberPattern:      $ciRule->hasPattern() ? trim((string) $ciRule->pattern) : null,
                    ciNumberResetPeriod:  $ciRule->resetPeriod,
                    ciNumberAllowManual:  $ciRule->allowManual,
                    assetTagPattern:      $assetRule->hasPattern() ? trim((string) $assetRule->pattern) : null,
                    assetTagResetPeriod:  $assetRule->resetPeriod,
                    assetTagCounterScope: $assetRule->counterScope,
                    assetTagAllowManual:  $assetRule->allowManual,
                    assetTagAutoChannels: $assetRule->autoOnAutomatedChannels,
                    label:                $effectiveLabel,
                    icon:                 $effectiveIcon,
                    isSystem:             $effectiveIsSystem,
                );
                $this->store->templates[$type->value] = $tpl;
                return $tpl;
            }
            public function deleteByTypeKey(string $typeKey): bool
            {
                $key = strtolower(trim($typeKey));
                if ($key === '' || CiType::tryFrom($key) !== null || !isset($this->store->templates[$key])) {
                    return false;
                }
                unset($this->store->templates[$key]);
                return true;
            }
        };

        $seqRepo = new class($pdo, $store) extends CmdbNumberSequenceRepository {
            public function __construct(PDO $p, private \stdClass $store) { parent::__construct($p); }
            private function k(CmdbNumberField $f, string $sk, string $pk): string { return $f->value . '|' . $sk . '|' . $pk; }
            public function findLastNumber(CmdbNumberField $field, string $scopeKey, string $periodKey): int
            {
                return (int) ($this->store->sequences[$this->k($field, $scopeKey, $periodKey)] ?? 0);
            }
            public function ensureAndLockLastNumber(CmdbNumberField $field, string $scopeKey, string $periodKey): int
            {
                $k = $this->k($field, $scopeKey, $periodKey);
                if (!isset($this->store->sequences[$k])) {
                    $this->store->sequences[$k] = 0;
                }
                return $this->store->sequences[$k];
            }
            public function saveLastNumber(CmdbNumberField $field, string $scopeKey, string $periodKey, int $lastNumber): void
            {
                $this->store->sequences[$this->k($field, $scopeKey, $periodKey)] = max(0, $lastNumber);
            }
            public function existsInConfigurationItems(CmdbNumberField $field, string $value): bool
            {
                foreach ($this->store->cis as $ci) {
                    if ($field === CmdbNumberField::CI_NUMBER && $ci->ciNumber === $value) {
                        return true;
                    }
                    if ($field === CmdbNumberField::ASSET_TAG && $ci->assetTag === $value) {
                        return true;
                    }
                }
                return false;
            }
            public function deleteByScopeKey(string $scopeKey): void
            {
                $key = strtolower(trim($scopeKey));
                if ($key === '' || $key === CmdbNumberCounterScope::SHARED_SCOPE_KEY) {
                    return;
                }
                foreach (array_keys($this->store->sequences) as $seqKey) {
                    if (str_contains($seqKey, '|' . $key . '|')) {
                        unset($this->store->sequences[$seqKey]);
                    }
                }
            }
        };

        $numberingService = new CmdbNumberingService($pdo, $clock, $tplRepo, $seqRepo);
        $cmdbService = new CmdbService(
            pdo:                $pdo,
            cmdbRepository:     $cmdbRepo,
            auditLogger:        $auditLogger,
            clock:              $clock,
            templateRepository: $tplRepo,
            numberingService:   $numberingService,
        );

        return [
            'pdo'              => $pdo,
            'store'            => $store,
            'clock'            => $clock,
            'auditRepo'        => $auditRepo,
            'cmdbRepo'         => $cmdbRepo,
            'tplRepo'          => $tplRepo,
            'seqRepo'          => $seqRepo,
            'numberingService' => $numberingService,
            'cmdbService'      => $cmdbService,
        ];
    }

    private function testMigration092IntegrityAcrossAllDialects(): void
    {
        $root = dirname(__DIR__, 2);
        $files = [
            $root . '/database/migrations/092_add_custom_cmdb_device_types.sql',
            $root . '/database/migrations/mysql/092_add_custom_cmdb_device_types.sql',
            $root . '/database/migrations/pgsql/092_add_custom_cmdb_device_types.sql',
            $root . '/database/migrations/sqlsrv/092_add_custom_cmdb_device_types.sql',
        ];

        foreach ($files as $file) {
            $this->assertTrue(file_exists($file), "Migration 092 existiert: {$file}");
            $sql = (string) file_get_contents($file);
            $this->assertTrue(str_contains($sql, 'cmdb_type_templates'), "Zieltabelle in {$file}");
            $this->assertTrue(str_contains($sql, 'label'), "Spalte label in {$file}");
            $this->assertTrue(str_contains($sql, 'icon'), "Spalte icon in {$file}");
            $this->assertTrue(str_contains($sql, 'is_system'), "Spalte is_system in {$file}");
            foreach (CiType::cases() as $case) {
                $this->assertTrue(str_contains($sql, "'{$case->value}'"), "Systemtyp {$case->value} markiert in {$file}");
            }
        }
    }

    private function testCustomCiTypeSlugValidationAndIcons(): void
    {
        $this->assertSame('netzwerk-drucker', CustomCiType::normalizeSlug('Netzwerk-Drucker'), 'Normalisierung Bindestrich bleibt erhalten');
        $this->assertSame('buero_geraet_01', CustomCiType::normalizeSlug('Büro Gerät #01!'), 'Normalisierung Umlaute & Sonderzeichen');
        $this->assertTrue(CustomCiType::isValidSlug('printer'), 'Valider Slug printer');
        $this->assertTrue(CustomCiType::isValidSlug('smart_phone-2'), 'Valider Slug mit _ und -');
        $this->assertFalse(CustomCiType::isValidSlug('create'), 'Reservierter Slug create gesperrt');
        $this->assertFalse(CustomCiType::isValidSlug('_shared'), 'Reservierter Slug _shared gesperrt');
        $this->assertFalse(CustomCiType::isValidSlug('delete'), 'Reservierter Slug delete gesperrt');
        $this->assertFalse(CustomCiType::isValidSlug('123printer'), 'Slug mit Ziffer am Anfang gesperrt');
        $this->assertFalse(CustomCiType::isValidSlug('A'), 'Zu kurzer/großer Slug gesperrt');

        $resolvedBuiltIn = CustomCiType::resolve('server');
        $this->assertSame(CiType::SERVER, $resolvedBuiltIn, 'Standardtyp bleibt CiType-Enum');

        $resolvedCustom = CustomCiType::resolve('printer', 'Drucker', 'printer');
        $this->assertTrue($resolvedCustom instanceof CustomCiType, 'Custom-Typ ist CustomCiType');
        $this->assertSame('printer', $resolvedCustom->value, 'Custom-Typ value');
        $this->assertSame('Drucker', $resolvedCustom->label(), 'Custom-Typ label');
        $this->assertSame('printer', $resolvedCustom->iconKey(), 'Custom-Typ iconKey');
        $this->assertTrue(str_contains($resolvedCustom->svg(), '<svg'), 'Custom-Typ rendert SVG');
        $this->assertTrue(CustomCiType::isAllowedIcon('monitor'), 'Neues Monitor-Icon erlaubt');
        $this->assertFalse(CustomCiType::isAllowedIcon('javascript:alert(1)'), 'Ungültiges Icon abgelehnt');
    }

    private function testRepositoryLazyHydrationOfCustomTypeMetadata(): void
    {
        CustomCiType::clearMetadataCache();

        $mockPdo = new class extends PDO {
            public array $executedSql = [];
            public function __construct() {}
            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                $this->executedSql[] = $query;
                return new class($query) extends PDOStatement {
                    private array $rows = [];
                    private int $cursor = 0;
                    public function __construct(private string $sql) {}
                    public function execute(?array $params = null): bool
                    {
                        $this->cursor = 0;
                        if (str_contains($this->sql, 'FROM `configuration_items`')) {
                            $this->rows = [[
                                'id'         => 55,
                                'ci_number'  => 'CI-PRT-260001',
                                'name'       => 'HP Color LaserJet',
                                'type'       => 'printer',
                                'status'     => 'operational',
                                'owner_id'   => null,
                                'location'   => 'Flur 2. OG',
                                'ip_address' => '10.0.5.20',
                                'attributes' => null,
                                'created_at' => '2026-12-26 10:00:00',
                                'updated_at' => '2026-12-26 10:00:00',
                            ]];
                        } elseif (str_contains($this->sql, 'FROM `cmdb_type_templates`')) {
                            $this->rows = [[
                                'ci_type' => 'printer',
                                'label'   => 'Netzwerkdrucker',
                                'icon'    => 'printer',
                            ]];
                        }
                        return true;
                    }
                    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
                    {
                        return $this->rows[$this->cursor++] ?? false;
                    }
                };
            }
        };

        $repo = new CmdbRepository($mockPdo);
        $ci = $repo->findById(55);

        $this->assertTrue($ci !== null, 'CI per findById geladen');
        $this->assertSame('printer', $ci->type->value, 'Lazy-Hydration Typ-Schlüssel');
        $this->assertSame('Netzwerkdrucker', $ci->type->label(), 'Lazy-Hydration löst Custom-Label aus DB auf');
        $this->assertSame('printer', $ci->type->iconKey(), 'Lazy-Hydration löst Custom-Icon aus DB auf');
        $this->assertSame(2, count($mockPdo->executedSql), 'Genau 1 CI-Query + 1 gebündelter Metadaten-Query');
    }

    private function testCreateEditCiLifecycleAndDeleteProtection(): void
    {
        $h = $this->createInMemoryHarness();
        /** @var CmdbService $service */
        $service = $h['cmdbService'];
        /** @var CmdbNumberSequenceRepository $seqRepo */
        $seqRepo = $h['seqRepo'];
        /** @var \stdClass $store */
        $store = $h['store'];

        // 1. Neuen benutzerdefinierten Gerätetyp „Drucker“ anlegen
        $printerTpl = $service->saveTypeTemplateWithNumbering(
            new SaveCmdbTypeTemplateDto(
                ciType:       new CustomCiType('printer', 'Drucker', 'printer'),
                fields:       [
                    ['key' => 'toner_model', 'label' => 'Toner-Modell', 'type' => 'text', 'required' => true],
                    ['key' => 'is_color', 'label' => 'Farbdrucker', 'type' => 'checkbox', 'required' => false],
                ],
                ciNumberRule: new CmdbNumberingRuleDto(
                    pattern:     'CI-PRT-{JJ}####',
                    resetPeriod: CmdbNumberResetPeriod::YEARLY,
                    allowManual: true,
                ),
                assetTagRule: new CmdbNumberingRuleDto(
                    pattern:                 'INV-{JJ}-#####',
                    resetPeriod:             CmdbNumberResetPeriod::YEARLY,
                    allowManual:             true,
                    counterScope:            CmdbNumberCounterScope::SHARED,
                    autoOnAutomatedChannels: true,
                ),
                label:        'Drucker',
                icon:         'printer',
                isNewType:    true,
            ),
            userId: 7,
        );

        $this->assertSame('printer', $printerTpl->ciType->value, 'Custom-Typ printer gespeichert');
        $this->assertSame('Drucker', $printerTpl->displayLabel(), 'Custom-Typ Label gespeichert');
        $this->assertSame('printer', $printerTpl->iconKey(), 'Custom-Typ Icon gespeichert');
        $this->assertFalse($printerTpl->isSystemType(), 'Custom-Typ ist kein Systemtyp');

        $createdLogs = array_filter($store->auditLogs, static fn(RecordAuditLogDto $a): bool => $a->action === 'cmdb_template_created');
        $this->assertSame(1, count($createdLogs), 'Audit-Log cmdb_template_created geschrieben');

        // 2. Duplikat-Schutz bei Neuanlage (bestehender Custom-Typ und eingebauter Systemtyp)
        $this->assertThrowsValidation(function () use ($service): void {
            $service->saveTypeTemplateWithNumbering(
                new SaveCmdbTypeTemplateDto(
                    ciType:       new CustomCiType('printer'),
                    fields:       [],
                    ciNumberRule: new CmdbNumberingRuleDto(null, CmdbNumberResetPeriod::YEARLY, true),
                    assetTagRule: new CmdbNumberingRuleDto(null, CmdbNumberResetPeriod::NEVER, true),
                    label:        'Drucker 2',
                    icon:         'printer',
                    isNewType:    true,
                ),
                userId: 7,
            );
        }, 'Duplikat eines bestehenden Custom-Typs wird abgelehnt');

        $this->assertThrowsValidation(function () use ($service): void {
            $service->saveTypeTemplateWithNumbering(
                new SaveCmdbTypeTemplateDto(
                    ciType:       new CustomCiType('server'),
                    fields:       [],
                    ciNumberRule: new CmdbNumberingRuleDto(null, CmdbNumberResetPeriod::YEARLY, true),
                    assetTagRule: new CmdbNumberingRuleDto(null, CmdbNumberResetPeriod::NEVER, true),
                    label:        'Eigener Server',
                    icon:         'server',
                    isNewType:    true,
                ),
                userId: 7,
            );
        }, 'Überschreiben eines Standard-Typs im Create-Modus wird abgelehnt');

        // 3. Bearbeiten von Bezeichnung & Symbol des Custom-Typs
        $updatedTpl = $service->saveTypeTemplateWithNumbering(
            new SaveCmdbTypeTemplateDto(
                ciType:       new CustomCiType('printer'),
                fields:       $printerTpl->toSchemaArray(),
                ciNumberRule: $printerTpl->ciNumberRule(),
                assetTagRule: $printerTpl->assetTagRule(),
                label:        'Netzwerkdrucker',
                icon:         'wifi',
                isNewType:    false,
            ),
            userId: 7,
        );
        $this->assertSame('Netzwerkdrucker', $updatedTpl->displayLabel(), 'Custom-Typ umbenannt');
        $this->assertSame('wifi', $updatedTpl->iconKey(), 'Custom-Typ Icon aktualisiert');

        // 4. Verfügbare Gerätetypen & Auflösen
        $available = $service->getAvailableCiTypes();
        $this->assertSame(7, count($available), '6 Standard-Typen + 1 Custom-Typ verfügbar');
        $this->assertSame('printer', $available[6]->value, 'Custom-Typ nach Standard-Typen gelistet');
        $this->assertSame('Netzwerkdrucker', $service->resolveCiType('printer')?->label(), 'resolveCiType liefert Custom-Label');
        $this->assertSame(null, $service->resolveCiType('unbekannt'), 'resolveCiType fail-closed bei unbekanntem Typ');

        // 5. CI mit Custom-Typ + automatischem Nummernkreis anlegen & prüfen
        $resolvedPrinter = $service->resolveCiType('printer');
        $this->assertTrue($resolvedPrinter !== null, 'Printer-Typ aufgelöst');

        $attrs = $service->prepareAttributesForCi($resolvedPrinter, ['toner_model' => 'HP 58A', 'is_color' => '1'], null);
        $this->assertSame('HP 58A', $attrs['toner_model'] ?? null, 'Custom-Typ Pflichtfeld geparst');
        $this->assertSame(true, $attrs['is_color'] ?? null, 'Custom-Typ Checkbox geparst');

        $createdCi = $service->createCi(
            new CreateConfigurationItemDto(
                ciNumber:   '',
                name:       'Drucker 2. OG',
                type:       $resolvedPrinter,
                status:     CiStatus::OPERATIONAL,
                attributes: $attrs,
            ),
            userId: 7,
        );

        $this->assertSame('CI-PRT-260001', $createdCi->ciNumber, 'Automatische CI-Nummer für Custom-Typ');
        $this->assertSame('INV-26-00001', $createdCi->assetTag, 'Automatische geteilte Inventarnummer für Custom-Typ');

        $filtered = $service->getAllCis($resolvedPrinter);
        $this->assertSame(1, count($filtered), 'Filter nach Custom-Typ findet 1 CI');
        $labelSvg = (new AssetLabelService())->generateAssetLabelSvg($createdCi);
        $this->assertTrue(str_contains($labelSvg, 'Netzwerkdrucker'), 'QR-Etikett enthält Custom-Typ-Namen');

        // 6. Löschschutz: Systemtyp und verwendeter Custom-Typ sind geschützt
        $this->assertThrowsValidation(function () use ($service): void {
            $service->deleteCustomTypeTemplate('server', 7);
        }, 'Eingebauter Systemtyp kann nicht gelöscht werden');

        $this->assertThrowsValidation(function () use ($service): void {
            $service->deleteCustomTypeTemplate('printer', 7);
        }, 'Verwendeter Custom-Typ kann nicht gelöscht werden');

        // 7. Unbenutzten Custom-Typ anlegen, Sequenz anlegen und sauber löschen (ohne _shared anzutasten)
        $service->saveTypeTemplateWithNumbering(
            new SaveCmdbTypeTemplateDto(
                ciType:       new CustomCiType('monitor', 'Monitor', 'monitor'),
                fields:       [],
                ciNumberRule: new CmdbNumberingRuleDto('CI-MON-{JJ}####', CmdbNumberResetPeriod::YEARLY, true, CmdbNumberCounterScope::PER_TYPE, true, 5),
                assetTagRule: new CmdbNumberingRuleDto(null, CmdbNumberResetPeriod::NEVER, true),
                label:        'Monitor',
                icon:         'monitor',
                isNewType:    true,
            ),
            userId: 7,
        );
        $this->assertSame(4, $seqRepo->findLastNumber(CmdbNumberField::CI_NUMBER, 'monitor', '2026'), 'Sequenz für Monitor gesetzt');

        $service->deleteCustomTypeTemplate('monitor', 7);
        $this->assertSame(null, $service->getTypeTemplate('monitor'), 'Unbenutzter Custom-Typ gelöscht');
        $this->assertSame(0, $seqRepo->findLastNumber(CmdbNumberField::CI_NUMBER, 'monitor', '2026'), 'Typ-eigene Sequenz bereinigt');
        $this->assertSame(1, $seqRepo->findLastNumber(CmdbNumberField::ASSET_TAG, '_shared', '2026'), 'Geteilter Zählerkreis _shared blieb erhalten');

        $deletedLogs = array_filter($store->auditLogs, static fn(RecordAuditLogDto $a): bool => $a->action === 'cmdb_template_deleted');
        $this->assertSame(1, count($deletedLogs), 'Audit-Log cmdb_template_deleted geschrieben');
    }

    private function testControllerCreateStoreRedirectAndDeleteFlows(): void
    {
        $h = $this->createInMemoryHarness();
        /** @var CmdbService $service */
        $service = $h['cmdbService'];
        $tplController = new CmdbTemplateController($service);
        $cmdbController = new CmdbController($service);

        // 1. GET /admin/cmdb/templates/create?type=server -> leitet sauber auf /admin/cmdb/templates/server um
        $redirectUrl = null;
        Response::$redirectHandler = static function (string $url, int $code = 302) use (&$redirectUrl): never {
            $redirectUrl = $url;
            throw new RuntimeException('EXIT_REDIRECT');
        };
        try {
            $_GET['type'] = 'server';
            $tplController->create(new Request());
        } catch (RuntimeException $e) {
            if ($e->getMessage() !== 'EXIT_REDIRECT') {
                throw $e;
            }
        } finally {
            Response::$redirectHandler = null;
            unset($_GET['type']);
        }
        $this->assertSame('/admin/cmdb/templates/server', $redirectUrl, 'Legacy ?type=server leitet direkt in Edit um');

        // 2. GET /admin/cmdb/templates/create -> rendert Neuanlage-Formular für eigenen Gerätetyp
        $html = null;
        Response::$htmlHandler = static function (string $content, int $status) use (&$html): never {
            $html = $content;
            throw new RuntimeException('EXIT_HTML');
        };
        try {
            $tplController->create(new Request());
        } catch (RuntimeException $e) {
            if ($e->getMessage() !== 'EXIT_HTML') {
                throw $e;
            }
        } finally {
            Response::$htmlHandler = null;
        }
        $this->assertTrue($html !== null && str_contains($html, 'id="ci_type_label"'), 'Create-View zeigt Bezeichnung-Feld');
        $this->assertTrue($html !== null && str_contains($html, 'id="ci_type_key"'), 'Create-View zeigt Schlüssel-Feld');
        $this->assertTrue($html !== null && str_contains($html, 'id="ci_type_icon"'), 'Create-View zeigt Symbol-Auswahl');
        $this->assertFalse($html !== null && str_contains($html, 'id="ci_type_select"'), 'Create-View hat kein irreführendes Bestands-Dropdown mehr');

        // 3. POST /admin/cmdb/templates -> legt „Smartphone“ an (Slug automatisch abgeleitet)
        $redirectUrl = null;
        Response::$redirectHandler = static function (string $url, int $code = 302) use (&$redirectUrl): never {
            $redirectUrl = $url;
            throw new RuntimeException('EXIT_REDIRECT');
        };
        try {
            $_POST = [
                'label'                     => 'Smartphone',
                'ci_type'                   => '',
                'icon'                      => 'smartphone',
                'numbering_section_present' => '1',
                'ci_number_pattern'         => 'CI-MOB-{JJ}####',
                'ci_number_reset_period'    => 'yearly',
                'ci_number_allow_manual'    => '1',
                'form_schema_json'          => json_encode([
                    ['key' => 'imei', 'label' => 'IMEI', 'type' => 'text', 'required' => true],
                ]),
            ];
            $tplController->store(new Request());
        } catch (RuntimeException $e) {
            if ($e->getMessage() !== 'EXIT_REDIRECT') {
                throw $e;
            }
        } finally {
            Response::$redirectHandler = null;
            $_POST = [];
        }
        $this->assertSame('/admin/cmdb/templates', $redirectUrl, 'Neuer Gerätetyp leitet auf Übersicht um');
        $smartTpl = $service->getTypeTemplate('smartphone');
        $this->assertTrue($smartTpl !== null && $smartTpl->displayLabel() === 'Smartphone', 'Smartphone gespeichert');

        // 4. POST /admin/cmdb/templates mit bestehendem Schlüssel „server“ -> wird abgelehnt, überschreibt nicht!
        $redirectUrl = null;
        Response::$redirectHandler = static function (string $url, int $code = 302) use (&$redirectUrl): never {
            $redirectUrl = $url;
            throw new RuntimeException('EXIT_REDIRECT');
        };
        try {
            $_POST = [
                'label'                     => 'Überschriebener Server',
                'ci_type'                   => 'server',
                'icon'                      => 'printer',
                'numbering_section_present' => '1',
                'form_schema_json'          => '[]',
            ];
            $tplController->store(new Request());
        } catch (RuntimeException $e) {
            if ($e->getMessage() !== 'EXIT_REDIRECT') {
                throw $e;
            }
        } finally {
            Response::$redirectHandler = null;
            $_POST = [];
        }
        $this->assertSame('/admin/cmdb/templates/create', $redirectUrl, 'Duplikat im Store leitet zurück zu /create');
        $this->assertTrue($service->getTypeTemplate('server')?->isSystemType() === true, 'Systemtyp server blieb unverändert');

        // 5. GET /cmdb/number-preview?type=smartphone -> liefert Live-Vorschau für Custom-Typ
        $jsonPayload = null;
        Response::$jsonHandler = static function (array $payload, int $status) use (&$jsonPayload): never {
            $jsonPayload = $payload;
            throw new RuntimeException('EXIT_JSON');
        };
        try {
            $_GET['type'] = 'smartphone';
            $cmdbController->numberPreview(new Request());
        } catch (RuntimeException $e) {
            if ($e->getMessage() !== 'EXIT_JSON') {
                throw $e;
            }
        } finally {
            Response::$jsonHandler = null;
            unset($_GET['type']);
        }
        $this->assertSame('smartphone', $jsonPayload['data']['ci_type'] ?? null, 'Preview API unterstützt Custom-Typ');
        $this->assertSame('CI-MOB-260001', $jsonPayload['data']['ci_number_next'] ?? null, 'Preview API rendert nächste Nummer');

        // 6. POST /admin/cmdb/templates/smartphone/delete -> löscht unbenutzten Custom-Typ
        $redirectUrl = null;
        Response::$redirectHandler = static function (string $url, int $code = 302) use (&$redirectUrl): never {
            $redirectUrl = $url;
            throw new RuntimeException('EXIT_REDIRECT');
        };
        try {
            $tplController->delete(new Request(), 'smartphone');
        } catch (RuntimeException $e) {
            if ($e->getMessage() !== 'EXIT_REDIRECT') {
                throw $e;
            }
        } finally {
            Response::$redirectHandler = null;
        }
        $this->assertSame('/admin/cmdb/templates', $redirectUrl, 'Delete leitet auf Übersicht um');
        $this->assertSame(null, $service->getTypeTemplate('smartphone'), 'Smartphone per Controller gelöscht');
    }

    private function testImportExportAndDiscoveryWithCustomDeviceType(): void
    {
        $h = $this->createInMemoryHarness();
        /** @var CmdbService $service */
        $service = $h['cmdbService'];
        /** @var PDO $pdo */
        $pdo = $h['pdo'];
        /** @var AuditLogRepository $auditRepo */
        $auditRepo = $h['auditRepo'];
        /** @var ClockInterface $clock */
        $clock = $h['clock'];
        /** @var CmdbNumberingService $numberingService */
        $numberingService = $h['numberingService'];

        $service->saveTypeTemplateWithNumbering(
            new SaveCmdbTypeTemplateDto(
                ciType:       new CustomCiType('ups', 'USV', 'battery-charging'),
                fields:       [],
                ciNumberRule: new CmdbNumberingRuleDto('CI-UPS-{JJ}####', CmdbNumberResetPeriod::YEARLY, true),
                assetTagRule: new CmdbNumberingRuleDto(null, CmdbNumberResetPeriod::NEVER, true),
                label:        'USV',
                icon:         'battery-charging',
                isNewType:    true,
            ),
            userId: 1,
        );

        $handler = new CmdbImportExportHandler($pdo, $auditRepo, $clock, $numberingService);
        $fields = $handler->getAvailableFields('configuration_item');
        $this->assertTrue(in_array('ups', $fields['type']['options'] ?? [], true), 'Import-Handler listet Custom-Typ ups');

        $okRow = $handler->validateRow('configuration_item', ['name' => 'APC Smart-UPS 3000', 'type' => 'ups'], null, ImportMode::INSERT_ONLY);
        $this->assertTrue($okRow->isValid, 'Import-Validierung akzeptiert Custom-Typ ups');

        $badRow = $handler->validateRow('configuration_item', ['name' => 'Unbekannt', 'type' => 'ghost_device'], null, ImportMode::INSERT_ONLY);
        $this->assertFalse($badRow->isValid, 'Import-Validierung lehnt nicht registrierten Typ ab');

        $insertedId = $handler->executeInsert('configuration_item', $okRow->normalizedData, 1);
        $ci = $service->getCiById($insertedId);
        $this->assertTrue($ci !== null, 'Importiertes Custom-CI gefunden');
        $this->assertSame('ups', $ci->type->value, 'Importiertes CI hat Typ ups');
        $this->assertSame('USV', $ci->type->label(), 'Importiertes CI zeigt Label USV');
        $this->assertSame('CI-UPS-260001', $ci->ciNumber, 'Import nutzt Nummernschema des Custom-Typs');

        $discDto = CmdbDiscoveryPayloadDto::fromArray(['name' => 'APC-USV-02', 'type' => 'ups']);
        $this->assertTrue($discDto->type instanceof CustomCiType && $discDto->type->value === 'ups', 'Discovery-Payload erkennt Custom-Typ-Slug');
    }

    private function assertThrowsValidation(callable $fn, string $message): void
    {
        $caught = false;
        try {
            $fn();
        } catch (ValidationException) {
            $caught = true;
        }
        $this->assertTrue($caught, $message);
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: " . var_export($expected, true) . ", Erhalten: " . var_export($actual, true) . ")");
        }
    }

    private function assertTrue(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: true)");
        }
    }

    private function assertFalse(bool $condition, string $message): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Erwartet: false)");
        }
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new CustomCmdbDeviceTypesTest())->runAll();
}
