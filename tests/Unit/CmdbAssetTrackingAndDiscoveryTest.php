<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\Core\ClockInterface;
use App\Core\Request;
use App\DTOs\CmdbDiscoveryPayloadDto;
use App\DTOs\CreateCmdbApiKeyDto;
use App\DTOs\CreateConfigurationItemDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UpdateCmdbApiKeyDto;
use App\Enums\CiRelationType;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\CmdbApiKey;
use App\Models\ConfigurationItem;
use App\Models\CustomCiType;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbApiKeyRepository;
use App\Repositories\CmdbRepository;
use App\Services\AssetLabelService;
use App\Services\AuditLoggerService;
use App\Services\CmdbDiscoveryService;
use App\Services\CmdbService;
use DateTimeImmutable;
use PDO;
use PDOStatement;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockCmdbPdo')) {
    final class MockCmdbPdo extends PDO
    {
        public int $beginTransactionCalls = 0;
        public int $commitCalls = 0;
        public int $rollBackCalls = 0;
        public bool $inTx = false;

        public function __construct() {}
        public function beginTransaction(): bool { $this->beginTransactionCalls++; $this->inTx = true; return true; }
        public function commit(): bool { $this->commitCalls++; $this->inTx = false; return true; }
        public function rollBack(): bool { $this->rollBackCalls++; $this->inTx = false; return true; }
        public function inTransaction(): bool { return $this->inTx; }
    }
}

/**
 * Unit-Test-Suite für Feature F-010:
 * Automatisches Asset- & CMDB-Lifecycle-Tracking (Barcode/QR & Discovery-API)
 */
final class CmdbAssetTrackingAndDiscoveryTest
{
    private MockCmdbPdo $pdo;
    private ClockInterface $clock;
    private int $assertions = 0;

    public function __construct()
    {
        $this->pdo = new MockCmdbPdo();
        $this->clock = new class implements ClockInterface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable('2026-10-17 14:30:00');
            }
        };
    }

    public function runAll(): void
    {
        echo "⏳ Starte Tests für F-010: Asset Tracking & CMDB Discovery..." . PHP_EOL;

        $this->testAssetLabelServiceQrCodeGeneration();
        $this->testAssetLabelServiceBarcodeGeneration();
        $this->testAssetLabelServiceCombinedLabel();
        $this->testAssetLabelServiceScanUrl();
        $this->testConfigurationItemModelWithDiscoveryFields();
        $this->testCmdbApiKeyModelAndHashing();
        $this->testCmdbDiscoveryServiceApiKeyLifecycle();
        $this->testCmdbDiscoveryServiceAuthentication();
        $this->testCmdbDiscoveryServiceIngestNewCi();
        $this->testCmdbDiscoveryServiceIngestExistingCi();
        $this->testCmdbDiscoveryServiceAllowedCiTypesRestriction();
        $this->testCmdbDiscoveryServiceTransactionRollback();
        $this->testCmdbServiceAssetTagCreationAndLookup();
        $this->testCmdbRepositoryAssetTagAndSearchQueries();

        echo "✅ [OK] CmdbAssetTrackingAndDiscoveryTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    public function testAssetLabelServiceQrCodeGeneration(): void
    {
        $service = new AssetLabelService();

        $text = 'https://serviceanker.local/cmdb/scan/TAG-2026-0042';
        $svg = $service->generateQrCodeSvg($text);

        $this->assertTrue(str_starts_with($svg, '<svg'), 'QR SVG beginnt mit <svg');
        $this->assertTrue(str_ends_with($svg, '</svg>'), 'QR SVG schließt mit </svg>');
        $this->assertStringContains('xmlns="http://www.w3.org/2000/svg"', $svg, 'QR SVG enthält XMLNS');
        $this->assertStringContains('viewBox="0 0', $svg, 'QR SVG enthält viewBox');
        $this->assertStringContains('fill="#000000"', $svg, 'QR SVG enthält schwarze Module');
        $this->assertStringContains('fill="#ffffff"', $svg, 'QR SVG enthält weißen Hintergrund');
        $this->assertFalse(str_contains($svg, 'chart.googleapis.com'), 'Keine Google Charts API (DSGVO-konform offline)');
        $this->assertFalse(str_contains($svg, '<script'), 'Kein JavaScript im SVG');
        $this->assertFalse(str_contains($svg, '<image'), 'Keine extern eingebundenen Rasterbilder');

        // Test verschiedene Textlängen
        $shortSvg = $service->generateQrCodeSvg('CI-01');
        $this->assertTrue(strlen($shortSvg) > 500, 'Kurzer QR Code erzeugt gültiges SVG');

        $longSvg = $service->generateQrCodeSvg('https://serviceanker.corp/cmdb/scan/ASSET-VERY-LONG-IDENTIFIER-ABCDEF1234567890-SECURE-ID');
        $this->assertTrue(strlen($longSvg) > 2000, 'Langer QR Code erzeugt gültiges SVG');
    }

    public function testAssetLabelServiceBarcodeGeneration(): void
    {
        $service = new AssetLabelService();

        $barcode = $service->generateBarcodeSvg('TAG-2026-0042', height: 40, barWidth: 2);

        $this->assertTrue(str_starts_with($barcode, '<svg'), 'Barcode SVG beginnt mit <svg');
        $this->assertTrue(str_ends_with($barcode, '</svg>'), 'Barcode SVG schließt mit </svg>');
        $this->assertStringContains('rect', $barcode, 'Barcode SVG enthält rect-Striche');
        $this->assertStringContains('fill="#000000"', $barcode, 'Barcode Striche sind schwarz');
        $this->assertStringContains('height="40"', $barcode, 'Barcode Höhe entspricht Parameter');
    }

    public function testAssetLabelServiceCombinedLabel(): void
    {
        $service = new AssetLabelService();

        $ci = new ConfigurationItem(
            id:                  101,
            ciNumber:            'CI-SRV-001',
            name:                'srv-prod-db01.serviceanker.local',
            type:                CiType::SERVER,
            status:              CiStatus::OPERATIONAL,
            ownerId:             1,
            ownerName:           'Max Mustermann',
            location:            'RZ Frankfurt Rack 4',
            ipAddress:           '10.20.30.40',
            attributes:          ['cpu' => 'AMD EPYC', 'ram_gb' => 128],
            createdAt:           new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt:           new DateTimeImmutable('2026-01-01 10:00:00'),
            assetTag:            'TAG-SRV-2026-001',
            barcodeData:         '100001',
            lastDiscoverySyncAt: null,
            discoverySource:     'intune',
        );

        $label = $service->generateAssetLabelSvg($ci, 'https://serviceanker.local');

        $this->assertTrue(str_starts_with($label, '<svg'), 'Label beginnt mit <svg');
        $this->assertStringContains('SERVICEANKER ITAM', $label, 'Label enthält Branding');
        $this->assertStringContains('CI-SRV-001', $label, 'Label enthält CI-Nummer');
        $this->assertStringContains('TAG-SRV-2026-001', $label, 'Label enthält Asset-Tag');
        $this->assertStringContains('RZ Frankfurt Rack 4', $label, 'Label enthält Standort');
        $this->assertStringContains('Server', $label, 'Label enthält CI-Typ');
    }

    public function testAssetLabelServiceScanUrl(): void
    {
        $service = new AssetLabelService();

        $ciWithTag = new ConfigurationItem(
            id:        1,
            ciNumber:  'CI-101',
            name:      'Workstation 1',
            type:      CiType::WORKSTATION,
            status:    CiStatus::OPERATIONAL,
            ownerId:   null,
            ownerName: null,
            location:  null,
            ipAddress: null,
            attributes:null,
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            assetTag:  'TAG-WS-001',
        );

        $urlWithTag = $service->getScanUrl($ciWithTag, 'https://itsm.company.com');
        $this->assertSame('https://itsm.company.com/cmdb/scan/TAG-WS-001', $urlWithTag, 'Scan-URL nutzt assetTag bevorzugt');

        $ciNoTag = new ConfigurationItem(
            id:        2,
            ciNumber:  'CI-SRV-999',
            name:      'Server 2',
            type:      CiType::SERVER,
            status:    CiStatus::OPERATIONAL,
            ownerId:   null,
            ownerName: null,
            location:  null,
            ipAddress: null,
            attributes:null,
            createdAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt: new DateTimeImmutable('2026-01-01 10:00:00'),
            assetTag:  null,
        );

        $urlNoTag = $service->getScanUrl($ciNoTag, 'https://itsm.company.com');
        $this->assertSame('https://itsm.company.com/cmdb/scan/CI-SRV-999', $urlNoTag, 'Scan-URL nutzt ciNumber als Fallback');
    }

    public function testConfigurationItemModelWithDiscoveryFields(): void
    {
        $row = [
            'id'                     => 55,
            'ci_number'              => 'CI-NB-055',
            'name'                   => 'Laptop Alex',
            'type'                   => 'workstation',
            'status'                 => 'operational',
            'owner_id'               => 12,
            'first_name'             => 'Alex',
            'last_name'              => 'Entwickler',
            'location'               => 'Home Office',
            'ip_address'             => '192.168.1.100',
            'attributes'             => json_encode(['os' => 'Linux Ubuntu 24.04', 'ram_gb' => 32]),
            'asset_tag'              => 'TAG-NB-0055',
            'barcode_data'           => 'NB0055',
            'discovery_source'       => 'lansweeper',
            'last_discovery_sync_at' => '2026-10-17 12:00:00',
            'created_at'             => '2026-10-01 08:00:00',
            'updated_at'             => '2026-10-17 12:00:00',
        ];

        $ci = ConfigurationItem::fromDatabaseRow($row);

        $this->assertSame(55, $ci->id, 'CI ID');
        $this->assertSame('CI-NB-055', $ci->ciNumber, 'CI Nummer');
        $this->assertSame('TAG-NB-0055', $ci->assetTag, 'Asset Tag');
        $this->assertSame('NB0055', $ci->barcodeData, 'Barcode');
        $this->assertSame('lansweeper', $ci->discoverySource, 'Discovery Source');
        $this->assertNotNull($ci->lastDiscoverySyncAt, 'Sync Zeitstempel vorhanden');
        $this->assertSame('2026-10-17 12:00:00', $ci->lastDiscoverySyncAt->format('Y-m-d H:i:s'), 'Sync Zeitstempel Format');
        $this->assertSame('Alex Entwickler', $ci->ownerName, 'Besitzername');
        $this->assertSame(32, $ci->attributes['ram_gb'] ?? 0, 'RAM Attribut');
    }

    public function testCmdbApiKeyModelAndHashing(): void
    {
        $rawKey = 'sa_disc_abcdef1234567890abcdef1234567890';
        $hash = hash('sha256', $rawKey);

        $row = [
            'id'               => 7,
            'name'             => 'Lansweeper RZ1',
            'api_key_hash'     => $hash,
            'allowed_ci_types' => json_encode(['server', 'network']),
            'is_active'        => 1,
            'last_used_at'     => '2026-10-17 13:00:00',
            'created_at'       => '2026-10-10 10:00:00',
        ];

        $apiKey = CmdbApiKey::fromDatabaseRow($row);

        $this->assertSame(7, $apiKey->id, 'API Key ID');
        $this->assertSame('Lansweeper RZ1', $apiKey->name, 'API Key Name');
        $this->assertSame($hash, $apiKey->apiKeyHash, 'API Key Hash');
        $this->assertTrue($apiKey->isActive, 'API Key ist aktiv');
        $this->assertSame(['server', 'network'], $apiKey->allowedCiTypes, 'Erlaubte CI-Typen');
        $this->assertNotNull($apiKey->lastUsedAt, 'Letzte Nutzung vorhanden');
    }

    public function testCmdbDiscoveryServiceApiKeyLifecycle(): void
    {
        $apiKeyRepo = new class($this->pdo) extends CmdbApiKeyRepository {
            public array $keys = [];
            private int $autoId = 1;

            public function insert(
                string $name,
                string $apiKeyHash,
                ?array $allowedCiTypes,
                bool $isActive,
                ?array $allowedEndpoints = null,
                ?array $allowedLocations = null,
                ?array $allowedCiNumberPrefixes = null,
            ): int {
                $id = $this->autoId++;
                $this->keys[$id] = new CmdbApiKey(
                    id:                      $id,
                    name:                    $name,
                    apiKeyHash:              $apiKeyHash,
                    allowedCiTypes:          $allowedCiTypes,
                    isActive:                $isActive,
                    lastUsedAt:              null,
                    createdAt:               new DateTimeImmutable('2026-10-17 14:00:00'),
                    allowedEndpoints:        $allowedEndpoints,
                    allowedLocations:        $allowedLocations,
                    allowedCiNumberPrefixes: $allowedCiNumberPrefixes,
                );
                return $id;
            }
            public function findById(int $id): ?CmdbApiKey {
                return $this->keys[$id] ?? null;
            }
            public function findAll(): array {
                return array_values($this->keys);
            }
            public function update(
                int $id,
                string $name,
                ?array $allowedCiTypes,
                bool $isActive,
                ?array $allowedEndpoints = null,
                ?array $allowedLocations = null,
                ?array $allowedCiNumberPrefixes = null,
            ): void {
                if (isset($this->keys[$id])) {
                    $cur = $this->keys[$id];
                    $this->keys[$id] = new CmdbApiKey(
                        id:                      $id,
                        name:                    $name,
                        apiKeyHash:              $cur->apiKeyHash,
                        allowedCiTypes:          $allowedCiTypes,
                        isActive:                $isActive,
                        lastUsedAt:              $cur->lastUsedAt,
                        createdAt:               $cur->createdAt,
                        allowedEndpoints:        $allowedEndpoints,
                        allowedLocations:        $allowedLocations,
                        allowedCiNumberPrefixes: $allowedCiNumberPrefixes,
                    );
                }
            }
            public function delete(int $id): void {
                unset($this->keys[$id]);
            }
        };

        $auditRepo = new class($this->pdo) extends AuditLogRepository {
            public array $logs = [];
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $createdAtUtc): int {
                $this->logs[] = $dto;
                return count($this->logs);
            }
        };
        $auditLogger = new AuditLoggerService($auditRepo, $this->clock);

        $cmdbRepo = new class($this->pdo) extends CmdbRepository {};

        $discoveryService = new CmdbDiscoveryService($this->pdo, $cmdbRepo, $apiKeyRepo, $auditLogger, $this->clock);

        // 1. Create API Key
        $created = $discoveryService->createApiKey(
            new CreateCmdbApiKeyDto(
                name:           'Intune Discovery Sync',
                allowedCiTypes: ['workstation'],
                isActive:       true,
            ),
            actorUserId: 1
        );

        $this->assertTrue(str_starts_with($created['key'], 'sa_disc_'), 'API Key beginnt mit sa_disc_ Präfix');
        $this->assertSame(1, $created['apiKey']->id, 'Erster Key hat ID 1');
        $this->assertSame('Intune Discovery Sync', $created['apiKey']->name, 'Name korrekt');
        $this->assertSame(1, count($auditRepo->logs), 'Audit-Log für Erstellung geschrieben');
        $this->assertSame('api_key_created', $auditRepo->logs[0]->action, 'Audit-Log Aktion');

        // 2. Update API Key
        $updated = $discoveryService->updateApiKey(
            new UpdateCmdbApiKeyDto(
                id:             1,
                name:           'Intune Discovery Sync (Renamed)',
                allowedCiTypes: ['workstation', 'server'],
                isActive:       false,
            ),
            actorUserId: 1
        );

        $this->assertSame('Intune Discovery Sync (Renamed)', $updated->name, 'Name aktualisiert');
        $this->assertFalse($updated->isActive, 'Status auf inaktiv geändert');
        $this->assertSame(['workstation', 'server'], $updated->allowedCiTypes, 'Erlaubte Typen erweitert');
        $this->assertSame(2, count($auditRepo->logs), 'Audit-Log für Update');

        // 3. Delete API Key
        $discoveryService->deleteApiKey(1, actorUserId: 1);
        $this->assertSame(0, count($apiKeyRepo->findAll()), 'Key nach Löschen entfernt');
        $this->assertSame(3, count($auditRepo->logs), 'Audit-Log für Löschen');
    }

    public function testCmdbDiscoveryServiceAuthentication(): void
    {
        $rawKey = 'sa_disc_secret_token_12345';
        $validHash = hash('sha256', $rawKey);

        $apiKeyRepo = new class($this->pdo, $validHash) extends CmdbApiKeyRepository {
            public ?DateTimeImmutable $updatedLastUsed = null;
            public function __construct(PDO $pdo, private string $hash) { parent::__construct($pdo); }
            public function findByKeyHash(string $hash): ?CmdbApiKey {
                if ($hash === $this->hash) {
                    return new CmdbApiKey(
                        id:             10,
                        name:           'Scanner Key',
                        apiKeyHash:     $this->hash,
                        allowedCiTypes: null,
                        isActive:       true,
                        lastUsedAt:     null,
                        createdAt:      new DateTimeImmutable('2026-10-01 00:00:00'),
                    );
                }
                return null;
            }
            public function updateLastUsed(int $id, DateTimeImmutable $usedAt): void {
                $this->updatedLastUsed = $usedAt;
            }
        };

        $auditLogger = new AuditLoggerService(new class($this->pdo) extends AuditLogRepository {
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $c): int { return 1; }
        }, $this->clock);

        $discoveryService = new CmdbDiscoveryService($this->pdo, new class($this->pdo) extends CmdbRepository {}, $apiKeyRepo, $auditLogger, $this->clock);

        // 1. Valid Key
        $key = $discoveryService->authenticateApiKey($rawKey);
        $this->assertSame(10, $key->id, 'Authentifizierung erfolgreich');
        $this->assertNotNull($apiKeyRepo->updatedLastUsed, 'last_used_at wurde aktualisiert');

        // 2. Valid Key with "Bearer " prefix
        $keyBearer = $discoveryService->authenticateApiKey("Bearer {$rawKey}");
        $this->assertSame(10, $keyBearer->id, 'Bearer-Präfix wird sauber getrimmt');

        // 3. Missing Key
        try {
            $discoveryService->authenticateApiKey(null);
            $this->fail('Erwartete AuthorizationException bei fehlendem Key');
        } catch (AuthorizationException $e) {
            $this->assertSame(401, $e->getCode(), 'HTTP 401 bei fehlendem Key');
        }

        // 4. Invalid Key
        try {
            $discoveryService->authenticateApiKey('sa_disc_wrong_token');
            $this->fail('Erwartete AuthorizationException bei falschem Key');
        } catch (AuthorizationException $e) {
            $this->assertSame(401, $e->getCode(), 'HTTP 401 bei ungültigem Key');
        }
    }

    public function testCmdbDiscoveryServiceIngestNewCi(): void
    {
        $storage = [];
        $cmdbRepo = new class($this->pdo, $storage) extends CmdbRepository {
            public array $inserted = [];
            public function __construct(PDO $pdo, public array &$storageRef) { parent::__construct($pdo); }
            public function findByAssetTag(string $tag): ?ConfigurationItem { return $this->storageRef[$tag] ?? null; }
            public function findByCiNumber(string $num): ?ConfigurationItem { return null; }
            public function findBySerialNumber(string $sn): ?ConfigurationItem { return null; }
            public function findByMacAddress(string $mac): ?ConfigurationItem { return null; }
            public function insertCi(
                string $ciNumber, string $name, CiType|CustomCiType $type, CiStatus $status, ?int $ownerId,
                ?string $location, ?string $ipAddress, ?array $attributes,
                ?string $assetTag = null, ?string $barcodeData = null,
                ?string $discoverySource = null, ?DateTimeImmutable $lastDiscoverySyncAt = null
            ): int {
                $ci = new ConfigurationItem(
                    id: 99,
                    ciNumber: $ciNumber,
                    name: $name,
                    type: $type,
                    status: $status,
                    ownerId: $ownerId,
                    ownerName: null,
                    location: $location,
                    ipAddress: $ipAddress,
                    attributes: $attributes,
                    createdAt: new DateTimeImmutable('2026-10-17 14:30:00'),
                    updatedAt: new DateTimeImmutable('2026-10-17 14:30:00'),
                    assetTag: $assetTag,
                    barcodeData: $barcodeData,
                    lastDiscoverySyncAt: $lastDiscoverySyncAt,
                    discoverySource: $discoverySource,
                );
                $this->inserted[] = $ci;
                $this->storageRef[$assetTag] = $ci;
                return 99;
            }
            public function findById(int $id): ?ConfigurationItem {
                return $this->inserted[0] ?? null;
            }
        };

        $auditRepo = new class($this->pdo) extends AuditLogRepository {
            public array $logs = [];
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $c): int {
                $this->logs[] = $dto;
                return count($this->logs);
            }
        };
        $auditLogger = new AuditLoggerService($auditRepo, $this->clock);
        $apiKeyRepo = new class($this->pdo) extends CmdbApiKeyRepository {};

        $discoveryService = new CmdbDiscoveryService($this->pdo, $cmdbRepo, $apiKeyRepo, $auditLogger, $this->clock);

        $payload = [
            'name'             => 'PC-BUERO-042',
            'asset_tag'        => 'TAG-PC-0042',
            'type'             => 'workstation',
            'ip_address'       => '192.168.10.42',
            'mac_address'      => '00:1A:2B:3C:4D:5E',
            'serial_number'    => 'SN-DELL-987654',
            'manufacturer'     => 'Dell Inc.',
            'model'            => 'OptiPlex 7090',
            'os'               => 'Windows 11 Pro 23H2',
            'cpu'              => 'Intel Core i7-11700',
            'ram_gb'           => 32.0,
            'storage_gb'       => 512.0,
            'location'         => 'Büro München R.204',
            'discovery_source' => 'lansweeper',
        ];

        $res = $discoveryService->ingest($payload, null, actorUserId: 1);

        $this->assertSame(1, $res['processed'], '1 Asset verarbeitet');
        $this->assertSame(1, $res['created'], '1 Asset neu angelegt');
        $this->assertSame(0, $res['updated'], '0 Assets aktualisiert');
        $this->assertSame(1, count($cmdbRepo->inserted), 'Repo insertCi wurde aufgerufen');

        $ci = $cmdbRepo->inserted[0];
        $this->assertSame('PC-BUERO-042', $ci->name, 'CI Name');
        $this->assertSame('TAG-PC-0042', $ci->assetTag, 'CI Asset Tag');
        $this->assertSame(CiType::WORKSTATION, $ci->type, 'CI Typ');
        $this->assertSame('192.168.10.42', $ci->ipAddress, 'CI IP-Adresse');
        $this->assertSame('Dell Inc.', $ci->attributes['manufacturer'], 'Hersteller im JSON');
        $this->assertSame('SN-DELL-987654', $ci->attributes['serial_number'], 'Seriennummer im JSON');
        $this->assertSame('lansweeper', $ci->discoverySource, 'Discovery Quelle');

        $this->assertSame(1, count($auditRepo->logs), 'Audit-Log geschrieben');
        $this->assertSame('discovery_created', $auditRepo->logs[0]->action, 'Audit Action discovery_created');
    }

    public function testCmdbDiscoveryServiceIngestExistingCi(): void
    {
        $existingCi = new ConfigurationItem(
            id:                  200,
            ciNumber:            'CI-WS-0200',
            name:                'PC-ALT',
            type:                CiType::WORKSTATION,
            status:              CiStatus::OPERATIONAL,
            ownerId:             null,
            ownerName:           null,
            location:            'Büro Berlin',
            ipAddress:           '192.168.1.50',
            attributes:          ['os' => 'Windows 10 Pro', 'ram_gb' => 16.0, 'serial_number' => 'SN-112233'],
            createdAt:           new DateTimeImmutable('2026-01-01 10:00:00'),
            updatedAt:           new DateTimeImmutable('2026-01-01 10:00:00'),
            assetTag:            'TAG-WS-0200',
            barcodeData:         'WS0200',
            lastDiscoverySyncAt: null,
            discoverySource:     'manual',
        );

        $updatedData = [];
        $cmdbRepo = new class($this->pdo, $existingCi, $updatedData) extends CmdbRepository {
            public function __construct(PDO $pdo, private ConfigurationItem $ci, public array &$upRef) { parent::__construct($pdo); }
            public function findByAssetTag(string $tag): ?ConfigurationItem {
                return ($tag === $this->ci->assetTag) ? $this->ci : null;
            }
            public function updateCiDiscovery(int $id, array $data): void {
                $this->upRef = $data;
            }
        };

        $auditRepo = new class($this->pdo) extends AuditLogRepository {
            public array $logs = [];
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $c): int {
                $this->logs[] = $dto;
                return count($this->logs);
            }
        };
        $auditLogger = new AuditLoggerService($auditRepo, $this->clock);
        $apiKeyRepo = new class($this->pdo) extends CmdbApiKeyRepository {};

        $discoveryService = new CmdbDiscoveryService($this->pdo, $cmdbRepo, $apiKeyRepo, $auditLogger, $this->clock);

        // Update-Payload (RAM erweitert auf 32 GB, OS auf Windows 11 aktualisiert, neue IP)
        $payload = [
            'asset_tag'        => 'TAG-WS-0200',
            'name'             => 'PC-ALT',
            'ip_address'       => '192.168.1.150', // Geändert!
            'os'               => 'Windows 11 Pro', // Geändert!
            'ram_gb'           => 32.0,            // Geändert!
            'discovery_source' => 'intune_sync',
        ];

        $res = $discoveryService->ingest($payload, null, actorUserId: 1);

        $this->assertSame(1, $res['processed'], '1 Asset verarbeitet');
        $this->assertSame(0, $res['created'], 'Kein neues Asset');
        $this->assertSame(1, $res['updated'], '1 Asset aktualisiert');

        $this->assertSame('192.168.1.150', $updatedData['ip_address'], 'IP wurde aktualisiert');
        $this->assertSame('intune_sync', $updatedData['discovery_source'], 'Discovery-Source aktualisiert');
        $this->assertSame(32.0, $updatedData['attributes']['ram_gb'], 'RAM wurde auf 32 GB aktualisiert');

        $this->assertSame(1, count($auditRepo->logs), 'Audit-Log für Update geschrieben');
        $this->assertSame('discovery_synced', $auditRepo->logs[0]->action, 'Audit Action discovery_synced');
        $this->assertSame('192.168.1.50', $auditRepo->logs[0]->oldValues['ip_address'] ?? '', 'Audit-Log alter Wert');
        $this->assertSame('192.168.1.150', $auditRepo->logs[0]->newValues['ip_address'] ?? '', 'Audit-Log neuer Wert');
    }

    public function testCmdbDiscoveryServiceAllowedCiTypesRestriction(): void
    {
        $apiKey = new CmdbApiKey(
            id:             1,
            name:           'Server-Scanner Only',
            apiKeyHash:     'hash123',
            allowedCiTypes: ['server', 'database'],
            isActive:       true,
            lastUsedAt:     null,
            createdAt:      new DateTimeImmutable('2026-01-01 00:00:00'),
        );

        $cmdbRepo = new class($this->pdo) extends CmdbRepository {
            public array $items = [];
            public function findByAssetTag(string $tag): ?ConfigurationItem { return null; }
            public function findByCiNumber(string $num): ?ConfigurationItem { return null; }
            public function findBySerialNumber(string $sn): ?ConfigurationItem { return null; }
            public function findByMacAddress(string $mac): ?ConfigurationItem { return null; }
            public function insertCi(
                string $ciNumber, string $name, CiType|CustomCiType $type, CiStatus $status, ?int $ownerId,
                ?string $location, ?string $ipAddress, ?array $attributes,
                ?string $assetTag = null, ?string $barcodeData = null,
                ?string $discoverySource = null, ?DateTimeImmutable $lastDiscoverySyncAt = null
            ): int {
                $this->items[] = $name;
                return 1;
            }
            public function findById(int $id): ?ConfigurationItem {
                return new ConfigurationItem(
                    id: 1, ciNumber: 'CI-TEST', name: 'Test', type: CiType::SERVER, status: CiStatus::OPERATIONAL,
                    ownerId: null, ownerName: null, location: null, ipAddress: null, attributes: null,
                    createdAt: new DateTimeImmutable('now'), updatedAt: new DateTimeImmutable('now')
                );
            }
        };

        $auditLogger = new AuditLoggerService(new class($this->pdo) extends AuditLogRepository {
            public function insert(RecordAuditLogDto $dto, DateTimeImmutable $c): int { return 1; }
        }, $this->clock);

        $discoveryService = new CmdbDiscoveryService($this->pdo, $cmdbRepo, new class($this->pdo) extends CmdbApiKeyRepository {}, $auditLogger, $this->clock);

        $payload = [
            'items' => [
                ['name' => 'SRV-01', 'type' => 'server'],      // Erlaubt
                ['name' => 'WS-01', 'type' => 'workstation'],  // NICHT erlaubt -> skip
                ['name' => 'DB-01', 'type' => 'database'],     // Erlaubt
            ],
        ];

        $res = $discoveryService->ingest($payload, $apiKey, actorUserId: 1);

        $this->assertSame(3, $res['processed'], '3 Items evaluiert');
        $this->assertSame(2, $res['created'], '2 Items angelegt');
        $this->assertSame('skipped', $res['items'][1]['status'], 'Zweites Item wurde übersprungen');
    }

    public function testCmdbDiscoveryServiceTransactionRollback(): void
    {
        $failingRepo = new class($this->pdo) extends CmdbRepository {
            public function findByAssetTag(string $tag): ?ConfigurationItem { return null; }
            public function findByCiNumber(string $num): ?ConfigurationItem { return null; }
            public function findBySerialNumber(string $sn): ?ConfigurationItem { return null; }
            public function findByMacAddress(string $mac): ?ConfigurationItem { return null; }
            public function insertCi(
                string $ciNumber, string $name, CiType|CustomCiType $type, CiStatus $status, ?int $ownerId,
                ?string $location, ?string $ipAddress, ?array $attributes,
                ?string $assetTag = null, ?string $barcodeData = null,
                ?string $discoverySource = null, ?DateTimeImmutable $lastDiscoverySyncAt = null
            ): int {
                throw new RuntimeException('Datenbankfehler beim Persistieren.');
            }
        };

        $auditLogger = new AuditLoggerService(new class($this->pdo) extends AuditLogRepository {
            public function insert(RecordAuditLogDto $d, DateTimeImmutable $c): int { return 1; }
        }, $this->clock);

        $discoveryService = new CmdbDiscoveryService($this->pdo, $failingRepo, new class($this->pdo) extends CmdbApiKeyRepository {}, $auditLogger, $this->clock);

        try {
            $discoveryService->ingest(['name' => 'Fail-Item'], null, 1);
            $this->fail('Erwartete Exception wurde nicht geworfen');
        } catch (RuntimeException $e) {
            $this->assertSame('Datenbankfehler beim Persistieren.', $e->getMessage(), 'Fehlermeldung stimmt');
            $this->assertSame(1, $this->pdo->rollBackCalls, 'rollBack() wurde aufgerufen (Architekturregel 5)');
        }
    }

    public function testCmdbServiceAssetTagCreationAndLookup(): void
    {
        $cmdbRepo = new class($this->pdo) extends CmdbRepository {
            public array $cisByTag = [];
            public function findByCiNumber(string $num): ?ConfigurationItem { return null; }
            public function findByAssetTag(string $tag): ?ConfigurationItem { return $this->cisByTag[$tag] ?? null; }
            public function insertCi(
                string $ciNumber, string $name, CiType|CustomCiType $type, CiStatus $status, ?int $ownerId,
                ?string $location, ?string $ipAddress, ?array $attributes,
                ?string $assetTag = null, ?string $barcodeData = null,
                ?string $discoverySource = null, ?DateTimeImmutable $lastDiscoverySyncAt = null
            ): int {
                $ci = new ConfigurationItem(
                    id: 301, ciNumber: $ciNumber, name: $name, type: $type, status: $status,
                    ownerId: $ownerId, ownerName: null, location: $location, ipAddress: $ipAddress,
                    attributes: $attributes, createdAt: new DateTimeImmutable('now'), updatedAt: new DateTimeImmutable('now'),
                    assetTag: $assetTag, barcodeData: $barcodeData
                );
                if ($assetTag) {
                    $this->cisByTag[$assetTag] = $ci;
                }
                return 301;
            }
            public function findById(int $id): ?ConfigurationItem {
                return $this->cisByTag['TAG-VALID-01'] ?? null;
            }
        };

        $auditLogger = new AuditLoggerService(new class($this->pdo) extends AuditLogRepository {
            public function insert(RecordAuditLogDto $d, DateTimeImmutable $c): int { return 1; }
        }, $this->clock);

        $cmdbService = new CmdbService($this->pdo, $cmdbRepo, $auditLogger, $this->clock);

        // Erstelle CI mit Asset-Tag
        $dto = new CreateConfigurationItemDto(
            ciNumber:    'CI-SRV-301',
            name:        'Server 301',
            type:        CiType::SERVER,
            status:      CiStatus::OPERATIONAL,
            ownerId:     null,
            location:    'RZ1',
            ipAddress:   '10.0.0.1',
            attributes:  null,
            assetTag:    'TAG-VALID-01',
            barcodeData: '301001',
        );

        $created = $cmdbService->createCi($dto, userId: 1);
        $this->assertSame('TAG-VALID-01', $created->assetTag, 'Asset-Tag im erstellten CI');

        // Lookup über getCiByAssetTag
        $found = $cmdbService->getCiByAssetTag('TAG-VALID-01');
        $this->assertNotNull($found, 'CI über Asset-Tag gefunden');
        $this->assertSame('CI-SRV-301', $found->ciNumber, 'Gefundenes CI');

        // Doppeltes Asset-Tag führt zu ValidationException
        try {
            $cmdbService->createCi($dto, userId: 1);
            $this->fail('Erwartete ValidationException bei dupliziertem Asset-Tag');
        } catch (ValidationException $e) {
            $this->assertStringContains('TAG-VALID-01', $e->getMessage(), 'Fehlermeldung nennt dupliziertes Tag');
        }
    }

    public function testCmdbRepositoryAssetTagAndSearchQueries(): void
    {
        // Testet ob CmdbRepository Methoden fehlerfrei ausführbar sind
        $mockStmt = new class extends PDOStatement {
            public function execute(?array $params = null): bool { return true; }
            public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed {
                return false;
            }
            public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array {
                return [];
            }
        };

        $mockPdo = new class($mockStmt) extends PDO {
            public ?string $lastSql = null;
            public function __construct(private PDOStatement $stmt) {}
            public function prepare(string $query, array $options = []): PDOStatement {
                $this->lastSql = $query;
                return $this->stmt;
            }
            public function lastInsertId(?string $name = null): string {
                return '1';
            }
        };

        $repo = new CmdbRepository($mockPdo);

        $byTag = $repo->findByAssetTag('TAG-123');
        $this->assertSame(null, $byTag, 'findByAssetTag executes');
        $this->assertStringContains('ci.asset_tag = :asset_tag', $mockPdo->lastSql, 'findByAssetTag SQL');

        $bySn = $repo->findBySerialNumber('SN-999');
        $this->assertSame(null, $bySn, 'findBySerialNumber executes');
        $this->assertStringContains('serial_number', $mockPdo->lastSql, 'findBySerialNumber SQL');

        $byMac = $repo->findByMacAddress('00:11:22:33:44:55');
        $this->assertSame(null, $byMac, 'findByMacAddress executes');
        $this->assertStringContains('mac_address', $mockPdo->lastSql, 'findByMacAddress SQL');

        $all = $repo->findAll(search: 'TAG-123');
        $this->assertSame([], $all, 'findAll executes');
        $this->assertStringContains('ci.asset_tag LIKE :search5', $mockPdo->lastSql, 'findAll enthält asset_tag Suche');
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
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }

    private function assertFalse(bool $condition, string $message): void
    {
        $this->assertions++;
        if ($condition) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message}");
        }
    }

    private function assertNotNull(mixed $val, string $message): void
    {
        $this->assertions++;
        if ($val === null) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} (Wert ist null)");
        }
    }

    private function assertStringContains(string $needle, string $haystack, string $message): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException("Assertion fehlgeschlagen: {$message} ('{$needle}' nicht in '{$haystack}')");
        }
    }

    private function fail(string $message): void
    {
        throw new RuntimeException("Test fehlgeschlagen: {$message}");
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    (new CmdbAssetTrackingAndDiscoveryTest())->runAll();
}
