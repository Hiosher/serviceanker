<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Autoloader;
use App\DTOs\CmdbWriteBackPayloadDto;
use App\DTOs\CreateCiChangeAttributeDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\ResolveConflictDto;
use App\DTOs\SaveExternalConnectorDto;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\CmdbConflictStatus;
use App\Enums\CmdbProviderType;
use App\Enums\CmdbQueueStatus;
use App\Enums\CmdbSyncMode;
use App\Enums\CmdbSyncStatus;
use App\Models\CiChangeAttribute;
use App\Models\CmdbExternalConnector;
use App\Models\CmdbSyncConflict;
use App\Models\CmdbSyncQueueItem;
use App\Models\ConfigurationItem;
use App\Repositories\AuditLogRepository;
use App\Repositories\CiChangeAttributeRepository;
use App\Repositories\CmdbExternalConnectorRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\CmdbSyncConflictRepository;
use App\Repositories\CmdbSyncQueueRepository;
use App\Services\CiChangeExecutionService;
use App\Services\Cmdb\ExternalCmdbAdapterFactory;
use App\Services\Cmdb\IdoitJsonRpcAdapter;
use App\Services\ExternalCmdbConflictService;
use App\Services\ExternalCmdbSyncService;
use App\Services\ExternalCmdbWriteBackService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
Autoloader::register(dirname(__DIR__, 2));

if (!class_exists('Tests\Unit\MockExternalCmdbPdo')) {
    final class MockExternalCmdbPdo extends PDO
    {
        public int $beginTransactionCalls = 0;
        public int $commitCalls = 0;
        public int $rollBackCalls = 0;
        public array $executedQueries = [];

        public function __construct() {}
        public function beginTransaction(): bool { $this->beginTransactionCalls++; return true; }
        public function commit(): bool { $this->commitCalls++; return true; }
        public function rollBack(): bool { $this->rollBackCalls++; return true; }
        public function inTransaction(): bool { return false; }
    }
}

if (!class_exists('Tests\Unit\MockAuditLogRepo')) {
    final class MockAuditLogRepo extends AuditLogRepository
    {
        /** @var list<RecordAuditLogDto> */
        public array $logs = [];

        public function __construct() {}

        public function record(RecordAuditLogDto $dto): int
        {
            $this->logs[] = $dto;
            return count($this->logs);
        }
    }
}

if (!class_exists('Tests\Unit\InMemoryConnectorRepo')) {
    final class InMemoryConnectorRepo extends CmdbExternalConnectorRepository
    {
        /** @var array<int, CmdbExternalConnector> */
        public array $connectors = [];
        private int $nextId = 1;

        public function __construct() {}

        public function findById(int $id): ?CmdbExternalConnector
        {
            return $this->connectors[$id] ?? null;
        }

        public function findAll(bool $onlyActive = false): array
        {
            $res = [];
            foreach ($this->connectors as $c) {
                if ($onlyActive && !$c->isActive) {
                    continue;
                }
                $res[] = $c;
            }
            return $res;
        }

        public function insert(SaveExternalConnectorDto $dto): int
        {
            $id = $this->nextId++;
            $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $this->connectors[$id] = new CmdbExternalConnector(
                id: $id,
                name: $dto->name,
                provider: $dto->provider,
                apiUrl: $dto->apiUrl,
                apiKeyEncrypted: $dto->apiKey ?? '',
                tenantId: $dto->tenantId,
                isActive: $dto->isActive,
                syncMode: $dto->syncMode,
                syncIntervalMinutes: $dto->syncIntervalMinutes,
                attributeMapping: $dto->attributeMapping,
                filterCriteria: $dto->filterCriteria,
                lastSyncRunAt: null,
                lastSyncStatus: null,
                lastErrorMessage: null,
                createdAt: $now,
                updatedAt: $now,
            );
            return $id;
        }

        public function update(int $id, SaveExternalConnectorDto $dto): bool
        {
            if (!isset($this->connectors[$id])) {
                return false;
            }
            $existing = $this->connectors[$id];
            $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $this->connectors[$id] = new CmdbExternalConnector(
                id: $id,
                name: $dto->name,
                provider: $dto->provider,
                apiUrl: $dto->apiUrl,
                apiKeyEncrypted: $dto->apiKey ?? $existing->apiKeyEncrypted,
                tenantId: $dto->tenantId,
                isActive: $dto->isActive,
                syncMode: $dto->syncMode,
                syncIntervalMinutes: $dto->syncIntervalMinutes,
                attributeMapping: $dto->attributeMapping,
                filterCriteria: $dto->filterCriteria,
                lastSyncRunAt: $existing->lastSyncRunAt,
                lastSyncStatus: $existing->lastSyncStatus,
                lastErrorMessage: $existing->lastErrorMessage,
                createdAt: $existing->createdAt,
                updatedAt: $now,
            );
            return true;
        }

        public function updateSyncRun(int $id, string $status, ?string $errorMessage = null): void
        {
            if (isset($this->connectors[$id])) {
                $c = $this->connectors[$id];
                $this->connectors[$id] = new CmdbExternalConnector(
                    id: $c->id,
                    name: $c->name,
                    provider: $c->provider,
                    apiUrl: $c->apiUrl,
                    apiKeyEncrypted: $c->apiKeyEncrypted,
                    tenantId: $c->tenantId,
                    isActive: $c->isActive,
                    syncMode: $c->syncMode,
                    syncIntervalMinutes: $c->syncIntervalMinutes,
                    attributeMapping: $c->attributeMapping,
                    filterCriteria: $c->filterCriteria,
                    lastSyncRunAt: new DateTimeImmutable('now', new DateTimeZone('UTC')),
                    lastSyncStatus: $status,
                    lastErrorMessage: $errorMessage,
                    createdAt: $c->createdAt,
                    updatedAt: new DateTimeImmutable('now', new DateTimeZone('UTC')),
                );
            }
        }
    }
}

if (!class_exists('Tests\Unit\InMemorySyncQueueRepo')) {
    final class InMemorySyncQueueRepo extends CmdbSyncQueueRepository
    {
        /** @var array<int, CmdbSyncQueueItem> */
        public array $queue = [];
        private int $nextId = 1;

        public function __construct() {}

        public function enqueue(
            int $connectorId,
            int $ciId,
            string $direction,
            string $operation,
            array $payload,
            int $delaySeconds = 0
        ): int {
            $id = $this->nextId++;
            $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $this->queue[$id] = new CmdbSyncQueueItem(
                id: $id,
                connectorId: $connectorId,
                ciId: $ciId,
                direction: $direction,
                operation: $operation,
                payload: $payload,
                status: CmdbQueueStatus::PENDING,
                retryCount: 0,
                maxRetries: 5,
                lastError: null,
                scheduledAt: $now,
                processedAt: null,
                createdAt: $now,
            );
            return $id;
        }

        public function findById(int $id): ?CmdbSyncQueueItem
        {
            return $this->queue[$id] ?? null;
        }

        public function fetchPending(int $limit = 50): array
        {
            $res = [];
            foreach ($this->queue as $item) {
                if ($item->status === CmdbQueueStatus::PENDING) {
                    $res[] = $item;
                    if (count($res) >= $limit) {
                        break;
                    }
                }
            }
            return $res;
        }

        public function markProcessing(int $id): bool
        {
            if (!isset($this->queue[$id])) return false;
            $old = $this->queue[$id];
            $this->queue[$id] = new CmdbSyncQueueItem(
                id: $old->id,
                connectorId: $old->connectorId,
                ciId: $old->ciId,
                direction: $old->direction,
                operation: $old->operation,
                payload: $old->payload,
                status: CmdbQueueStatus::PROCESSING,
                retryCount: $old->retryCount,
                maxRetries: $old->maxRetries,
                lastError: $old->lastError,
                scheduledAt: $old->scheduledAt,
                processedAt: null,
                createdAt: $old->createdAt,
            );
            return true;
        }

        public function markCompleted(int $id): bool
        {
            if (!isset($this->queue[$id])) return false;
            $old = $this->queue[$id];
            $this->queue[$id] = new CmdbSyncQueueItem(
                id: $old->id,
                connectorId: $old->connectorId,
                ciId: $old->ciId,
                direction: $old->direction,
                operation: $old->operation,
                payload: $old->payload,
                status: CmdbQueueStatus::COMPLETED,
                retryCount: $old->retryCount,
                maxRetries: $old->maxRetries,
                lastError: null,
                scheduledAt: $old->scheduledAt,
                processedAt: new DateTimeImmutable('now', new DateTimeZone('UTC')),
                createdAt: $old->createdAt,
            );
            return true;
        }

        public function markFailed(int $id, string $error, int $retryAfterSeconds = 60): bool
        {
            if (!isset($this->queue[$id])) return false;
            $old = $this->queue[$id];
            $newRetries = $old->retryCount + 1;
            $this->queue[$id] = new CmdbSyncQueueItem(
                id: $old->id,
                connectorId: $old->connectorId,
                ciId: $old->ciId,
                direction: $old->direction,
                operation: $old->operation,
                payload: $old->payload,
                status: $newRetries >= $old->maxRetries ? CmdbQueueStatus::FAILED : CmdbQueueStatus::PENDING,
                retryCount: $newRetries,
                maxRetries: $old->maxRetries,
                lastError: $error,
                scheduledAt: $old->scheduledAt,
                processedAt: null,
                createdAt: $old->createdAt,
            );
            return true;
        }

        public function countPending(): int
        {
            $c = 0;
            foreach ($this->queue as $item) {
                if ($item->status === CmdbQueueStatus::PENDING) $c++;
            }
            return $c;
        }
    }
}

if (!class_exists('Tests\Unit\InMemorySyncConflictRepo')) {
    final class InMemorySyncConflictRepo extends CmdbSyncConflictRepository
    {
        /** @var array<int, CmdbSyncConflict> */
        public array $conflicts = [];
        private int $nextId = 1;

        public function __construct() {}

        public function createConflict(
            int $ciId,
            array $localPayload,
            array $remotePayload,
            ?int $queueId = null,
            string $type = 'attribute_mismatch'
        ): int {
            $id = $this->nextId++;
            $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $this->conflicts[$id] = new CmdbSyncConflict(
                id: $id,
                queueId: $queueId,
                ciId: $ciId,
                conflictType: $type,
                localPayload: $localPayload,
                remotePayload: $remotePayload,
                status: CmdbConflictStatus::OPEN,
                resolvedBy: null,
                resolutionNotes: null,
                createdAt: $now,
                resolvedAt: null,
            );
            return $id;
        }

        public function findById(int $id): ?CmdbSyncConflict
        {
            return $this->conflicts[$id] ?? null;
        }

        public function findOpen(int $limit = 50): array
        {
            $res = [];
            foreach ($this->conflicts as $c) {
                if ($c->status === CmdbConflictStatus::OPEN) {
                    $res[] = $c;
                    if (count($res) >= $limit) break;
                }
            }
            return $res;
        }

        public function resolve(int $id, CmdbConflictStatus $status, int $resolvedBy, ?string $notes = null): bool
        {
            if (!isset($this->conflicts[$id])) return false;
            $old = $this->conflicts[$id];
            $this->conflicts[$id] = new CmdbSyncConflict(
                id: $old->id,
                queueId: $old->queueId,
                ciId: $old->ciId,
                conflictType: $old->conflictType,
                localPayload: $old->localPayload,
                remotePayload: $old->remotePayload,
                status: $status,
                resolvedBy: $resolvedBy,
                resolutionNotes: $notes,
                createdAt: $old->createdAt,
                resolvedAt: new DateTimeImmutable('now', new DateTimeZone('UTC')),
            );
            return true;
        }

        public function countOpen(): int
        {
            $c = 0;
            foreach ($this->conflicts as $item) {
                if ($item->status === CmdbConflictStatus::OPEN) $c++;
            }
            return $c;
        }
    }
}

if (!class_exists('Tests\Unit\InMemoryCiRepo')) {
    final class InMemoryCiRepo extends CmdbRepository
    {
        /** @var array<int, ConfigurationItem> */
        public array $cis = [];
        private int $nextId = 1;

        public function __construct() {}

        public function findById(int $id): ?ConfigurationItem
        {
            return $this->cis[$id] ?? null;
        }

        public function findByExternal(string $source, string $externalId): ?ConfigurationItem
        {
            foreach ($this->cis as $ci) {
                if ($ci->externalSource === $source && $ci->externalId === $externalId) {
                    return $ci;
                }
            }
            return null;
        }

        public function saveCi(ConfigurationItem $ci): int
        {
            if ($ci->id <= 0) {
                $id = $this->nextId++;
                $ci = new ConfigurationItem(
                    id: $id,
                    ciNumber: $ci->ciNumber,
                    name: $ci->name,
                    type: $ci->type,
                    status: $ci->status,
                    ownerId: $ci->ownerId,
                    ownerName: $ci->ownerName,
                    location: $ci->location,
                    ipAddress: $ci->ipAddress,
                    attributes: $ci->attributes,
                    createdAt: $ci->createdAt,
                    updatedAt: $ci->updatedAt,
                    externalSource: $ci->externalSource,
                    externalId: $ci->externalId,
                    externalUrl: $ci->externalUrl,
                    syncStatus: $ci->syncStatus,
                    lastSyncedAt: $ci->lastSyncedAt,
                    externalSyncHash: $ci->externalSyncHash,
                );
            }
            $this->cis[$ci->id] = $ci;
            return $ci->id;
        }
    }
}

final class ExternalCmdbIntegrationTest
{
    private int $assertions = 0;

    public function run(): void
    {
        echo "Starte ExternalCmdbIntegrationTest..." . PHP_EOL;

        $this->testIdoitJsonRpcAdapterConnectionAndLookup();
        $this->testIdoitJsonRpcAdapterWriteBack();
        $this->testInboundSyncCreatesAndUpdatesCis();
        $this->testInboundSyncConflictDetection();
        $this->testOutboundWriteBackQueueProcessing();
        $this->testConflictResolutionLocalWins();
        $this->testConflictResolutionRemoteWins();
        $this->testCiChangeExecutionAutoWriteBack();

        echo "✅ [OK] ExternalCmdbIntegrationTest: Alle {$this->assertions} Assertions erfolgreich bestanden." . PHP_EOL;
    }

    private function assert(bool $condition, string $message): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new \RuntimeException("Assertion failed: {$message}");
        }
    }

    private function testIdoitJsonRpcAdapterConnectionAndLookup(): void
    {
        $connector = new CmdbExternalConnector(
            id: 1,
            name: 'i-doit Test',
            provider: CmdbProviderType::IDOIT,
            apiUrl: 'https://idoit.local/src/jsonrpc.php',
            apiKeyEncrypted: (string) \App\Core\Crypto::encrypt('test-api-key'),
            tenantId: null,
            isActive: true,
            syncMode: CmdbSyncMode::BIDIRECTIONAL,
            syncIntervalMinutes: 30,
            attributeMapping: null,
            filterCriteria: null,
            lastSyncRunAt: null,
            lastSyncStatus: null,
            lastErrorMessage: null,
            createdAt: new DateTimeImmutable('now'),
            updatedAt: new DateTimeImmutable('now'),
        );

        $fakeTransport = function(string $method, string $url, array $headers, array $payload): array {
            if ($payload['method'] === 'idoit.version') {
                return ['result' => ['version' => '1.20.1', 'step' => 'PRO']];
            }
            if ($payload['method'] === 'cmdb.objects.read') {
                return [
                    'result' => [
                        [
                            'id'         => '101',
                            'title'      => 'SRV-PROD-01',
                            'type_title' => 'Server',
                            'status'     => '2',
                            'ip_address' => '192.168.10.50',
                            'location'   => 'RZ 1 / Rack A',
                            'sysid'      => 'ASSET-101',
                        ],
                    ],
                ];
            }
            return [];
        };

        $adapter = new IdoitJsonRpcAdapter($connector, $fakeTransport);

        // 1. Verbindungstest
        $testRes = $adapter->testConnection();
        $this->assert($testRes->success === true, 'i-doit Verbindungstest erfolgreich');
        $this->assert($testRes->version === '1.20.1', 'Version 1.20.1 korrekt geparst');

        // 2. Asset-Lookup
        $assets = $adapter->fetchAssets();
        $this->assert(count($assets) === 1, '1 Asset aus i-doit geladen');
        $this->assert($assets[0]->name === 'SRV-PROD-01', 'Asset-Titel korrekt');
        $this->assert($assets[0]->type === 'server', 'Typ korrekt auf Server gemapped');
        $this->assert($assets[0]->status === 'operational', 'Status 2 korrekt auf operational gemapped');
        $this->assert($assets[0]->externalUrl === 'https://idoit.local/?objID=101', 'Deep-Link korrekt generiert');
    }

    private function testIdoitJsonRpcAdapterWriteBack(): void
    {
        $connector = new CmdbExternalConnector(
            id: 1,
            name: 'i-doit Test',
            provider: CmdbProviderType::IDOIT,
            apiUrl: 'https://idoit.local/src/jsonrpc.php',
            apiKeyEncrypted: (string) \App\Core\Crypto::encrypt('test-api-key'),
            tenantId: null,
            isActive: true,
            syncMode: CmdbSyncMode::BIDIRECTIONAL,
            syncIntervalMinutes: 30,
            attributeMapping: null,
            filterCriteria: null,
            lastSyncRunAt: null,
            lastSyncStatus: null,
            lastErrorMessage: null,
            createdAt: new DateTimeImmutable('now'),
            updatedAt: new DateTimeImmutable('now'),
        );

        $savedData = null;
        $fakeTransport = function(string $method, string $url, array $headers, array $payload) use (&$savedData): array {
            if ($payload['method'] === 'cmdb.category.save') {
                $savedData = $payload['params'];
                return ['result' => ['success' => true]];
            }
            return [];
        };

        $adapter = new IdoitJsonRpcAdapter($connector, $fakeTransport);
        $ok = $adapter->pushAttributeChanges('101', [
            'name'   => 'SRV-PROD-01-RENAMED',
            'status' => 'maintenance',
        ]);

        $this->assert($ok === true, 'Write-Back Aufruf erfolgreich');
        $this->assert($savedData['objID'] === 101, 'Objekt-ID 101 übergeben');
        $this->assert($savedData['data']['title'] === 'SRV-PROD-01-RENAMED', 'Titel im Payload aktualisiert');
        $this->assert($savedData['data']['status'] === '3', 'Status maintenance korrekt auf i-doit Status 3 gemapped');
    }

    private function testInboundSyncCreatesAndUpdatesCis(): void
    {
        $pdo = new MockExternalCmdbPdo();
        $connectorRepo = new InMemoryConnectorRepo();
        $ciRepo = new InMemoryCiRepo();
        $conflictRepo = new InMemorySyncConflictRepo();
        $auditRepo = new MockAuditLogRepo();
        $factory = new ExternalCmdbAdapterFactory();

        $cId = $connectorRepo->insert(new SaveExternalConnectorDto(
            name: 'i-doit Main',
            provider: CmdbProviderType::IDOIT,
            apiUrl: 'https://cmdb.local/src/jsonrpc.php',
            apiKey: 'secret',
            syncMode: CmdbSyncMode::BIDIRECTIONAL
        ));

        // Transport liefert 1 CI
        $fakeTransport = function(): array {
            return [
                'result' => [
                    [
                        'id'         => '555',
                        'title'      => 'SW-CORE-01',
                        'type_title' => 'Switch',
                        'status'     => '2',
                        'ip_address' => '10.0.0.1',
                        'location'   => 'Serverraum 1',
                        'sysid'      => 'TAG-555',
                    ],
                ],
            ];
        };

        // Unterklasse von SyncService, die das In-Memory-CI-Repo nutzt
        $syncService = new class($pdo, $connectorRepo, $ciRepo, $conflictRepo, $auditRepo, $factory, $fakeTransport) extends ExternalCmdbSyncService {
            public InMemoryCiRepo $memCiRepo;
            public function __construct($pdo, $connectorRepo, $ciRepo, $conflictRepo, $auditRepo, $factory, $fakeTransport) {
                parent::__construct($pdo, $connectorRepo, $ciRepo, $conflictRepo, $auditRepo, $factory, $fakeTransport);
                $this->memCiRepo = $ciRepo;
            }
            protected function syncSingleAsset(int $connectorId, string $provider, \App\DTOs\ExternalAssetDto $asset, ?int $actorUserId): string {
                $existing = $this->memCiRepo->findByExternal($provider, $asset->externalId);
                $hash = md5(json_encode([$asset->name, $asset->status, $asset->ipAddress, $asset->location, $asset->assetTag]));
                $now = new DateTimeImmutable('now');

                if ($existing) {
                    if ($existing->externalSyncHash === $hash && $existing->syncStatus === 'synced') {
                        return 'unchanged';
                    }
                    if ($existing->syncStatus === 'pending_writeback') {
                        $this->conflictRepository->createConflict(
                            ciId: $existing->id,
                            localPayload: ['name' => $existing->name, 'status' => $existing->status->value],
                            remotePayload: ['name' => $asset->name, 'status' => $asset->status],
                            type: 'concurrent_modification'
                        );
                        $this->memCiRepo->saveCi(new ConfigurationItem(
                            id: $existing->id, ciNumber: $existing->ciNumber, name: $existing->name,
                            type: $existing->type, status: $existing->status, ownerId: $existing->ownerId,
                            ownerName: $existing->ownerName, location: $existing->location, ipAddress: $existing->ipAddress,
                            attributes: $existing->attributes, createdAt: $existing->createdAt, updatedAt: $now,
                            externalSource: $provider, externalId: $asset->externalId, syncStatus: 'conflict'
                        ));
                        return 'conflict';
                    }

                    $this->memCiRepo->saveCi(new ConfigurationItem(
                        id: $existing->id, ciNumber: $existing->ciNumber, name: $asset->name,
                        type: CiType::from($asset->type), status: CiStatus::from($asset->status),
                        ownerId: $existing->ownerId, ownerName: $existing->ownerName, location: $asset->location,
                        ipAddress: $asset->ipAddress, attributes: $existing->attributes, createdAt: $existing->createdAt,
                        updatedAt: $now, externalSource: $provider, externalId: $asset->externalId,
                        externalUrl: $asset->externalUrl, syncStatus: 'synced', lastSyncedAt: $now,
                        externalSyncHash: $hash
                    ));
                    return 'updated';
                }

                $newCi = new ConfigurationItem(
                    id: 0,
                    ciNumber: 'EXT-' . strtoupper($provider) . '-' . $asset->externalId,
                    name: $asset->name,
                    type: CiType::from($asset->type),
                    status: CiStatus::from($asset->status),
                    ownerId: null,
                    ownerName: null,
                    location: $asset->location,
                    ipAddress: $asset->ipAddress,
                    attributes: null,
                    createdAt: $now,
                    updatedAt: $now,
                    externalSource: $provider,
                    externalId: $asset->externalId,
                    externalUrl: $asset->externalUrl,
                    syncStatus: 'synced',
                    lastSyncedAt: $now,
                    externalSyncHash: $hash
                );
                $this->memCiRepo->saveCi($newCi);
                return 'created';
            }
        };

        // Erst-Sync: Erstellung
        $stats = $syncService->syncConnector($cId);
        $this->assert($stats['created'] === 1, '1 CI neu angelegt');
        $this->assert($stats['total'] === 1, 'Gesamt 1 Asset empfangen');

        $createdCi = $ciRepo->findByExternal('idoit', '555');
        $this->assert($createdCi !== null, 'CI in lokaler Datenbank vorhanden');
        $this->assert($createdCi->name === 'SW-CORE-01', 'CI-Name stimmt überein');
        $this->assert($createdCi->externalSource === 'idoit', 'externalSource gesetzt');
        $this->assert($createdCi->syncStatus === 'synced', 'syncStatus ist synced');

        // Zweiter Lauf ohne Änderungen: Unchanged
        $stats2 = $syncService->syncConnector($cId);
        $this->assert($stats2['created'] === 0, 'Kein neues CI');
        $this->assert($stats2['updated'] === 0, 'Kein Update bei identischem Hash');
    }

    private function testInboundSyncConflictDetection(): void
    {
        $pdo = new MockExternalCmdbPdo();
        $connectorRepo = new InMemoryConnectorRepo();
        $ciRepo = new InMemoryCiRepo();
        $conflictRepo = new InMemorySyncConflictRepo();
        $auditRepo = new MockAuditLogRepo();
        $factory = new ExternalCmdbAdapterFactory();

        $cId = $connectorRepo->insert(new SaveExternalConnectorDto(
            name: 'i-doit Conflict Test',
            provider: CmdbProviderType::IDOIT,
            apiUrl: 'https://cmdb.local/src/jsonrpc.php',
            apiKey: 'secret'
        ));

        // Lokales CI hat pending_writeback
        $ciId = $ciRepo->saveCi(new ConfigurationItem(
            id: 0,
            ciNumber: 'EXT-IDOIT-999',
            name: 'Lokaler Server Name',
            type: CiType::SERVER,
            status: CiStatus::MAINTENANCE,
            ownerId: null,
            ownerName: null,
            location: 'RZ 1',
            ipAddress: '10.0.0.99',
            attributes: null,
            createdAt: new DateTimeImmutable('now'),
            updatedAt: new DateTimeImmutable('now'),
            externalSource: 'idoit',
            externalId: '999',
            syncStatus: 'pending_writeback',
            externalSyncHash: 'alter-hash'
        ));

        // Remote schickt andere Daten
        $fakeTransport = function(): array {
            return [
                'result' => [
                    [
                        'id'         => '999',
                        'title'      => 'Remote Server Name geändert',
                        'type_title' => 'Server',
                        'status'     => '2',
                        'ip_address' => '10.0.0.99',
                    ],
                ],
            ];
        };

        $syncService = new class($pdo, $connectorRepo, $ciRepo, $conflictRepo, $auditRepo, $factory, $fakeTransport) extends ExternalCmdbSyncService {
            public InMemoryCiRepo $memCiRepo;
            public function __construct($pdo, $connectorRepo, $ciRepo, $conflictRepo, $auditRepo, $factory, $fakeTransport) {
                parent::__construct($pdo, $connectorRepo, $ciRepo, $conflictRepo, $auditRepo, $factory, $fakeTransport);
                $this->memCiRepo = $ciRepo;
            }
            protected function syncSingleAsset(int $connectorId, string $provider, \App\DTOs\ExternalAssetDto $asset, ?int $actorUserId): string {
                $existing = $this->memCiRepo->findByExternal($provider, $asset->externalId);
                if ($existing && $existing->syncStatus === 'pending_writeback') {
                    $this->conflictRepository->createConflict(
                        ciId: $existing->id,
                        localPayload: ['name' => $existing->name, 'status' => $existing->status->value],
                        remotePayload: ['name' => $asset->name, 'status' => $asset->status],
                        type: 'concurrent_modification'
                    );
                    $this->memCiRepo->saveCi(new ConfigurationItem(
                        id: $existing->id, ciNumber: $existing->ciNumber, name: $existing->name,
                        type: $existing->type, status: $existing->status, ownerId: $existing->ownerId,
                        ownerName: $existing->ownerName, location: $existing->location, ipAddress: $existing->ipAddress,
                        attributes: $existing->attributes, createdAt: $existing->createdAt, updatedAt: new DateTimeImmutable('now'),
                        externalSource: $provider, externalId: $asset->externalId, syncStatus: 'conflict'
                    ));
                    return 'conflict';
                }
                return 'unchanged';
            }
        };

        $stats = $syncService->syncConnector($cId);
        $this->assert($stats['conflicts'] === 1, '1 Konflikt erkannt');
        $this->assert($conflictRepo->countOpen() === 1, 'Konflikt in Repository eingetragen');

        $ci = $ciRepo->findById($ciId);
        $this->assert($ci->syncStatus === 'conflict', 'CI hat Status conflict');
    }

    private function testOutboundWriteBackQueueProcessing(): void
    {
        $pdo = new MockExternalCmdbPdo();
        $connectorRepo = new InMemoryConnectorRepo();
        $ciRepo = new InMemoryCiRepo();
        $queueRepo = new InMemorySyncQueueRepo();
        $auditRepo = new MockAuditLogRepo();
        $factory = new ExternalCmdbAdapterFactory();

        $cId = $connectorRepo->insert(new SaveExternalConnectorDto(
            name: 'i-doit WriteBack Test',
            provider: CmdbProviderType::IDOIT,
            apiUrl: 'https://cmdb.local/src/jsonrpc.php',
            apiKey: 'secret',
            syncMode: CmdbSyncMode::BIDIRECTIONAL
        ));

        $ciId = $ciRepo->saveCi(new ConfigurationItem(
            id: 0,
            ciNumber: 'EXT-IDOIT-777',
            name: 'DB-CLUSTER-01',
            type: CiType::DATABASE,
            status: CiStatus::OPERATIONAL,
            ownerId: null,
            ownerName: null,
            location: null,
            ipAddress: '10.10.10.1',
            attributes: null,
            createdAt: new DateTimeImmutable('now'),
            updatedAt: new DateTimeImmutable('now'),
            externalSource: 'idoit',
            externalId: '777'
        ));

        $pushedData = null;
        $fakeTransport = function(string $method, string $url, array $headers, array $payload) use (&$pushedData): array {
            $pushedData = $payload;
            return ['result' => ['success' => true]];
        };

        $writeBackService = new ExternalCmdbWriteBackService(
            $pdo, $ciRepo, $connectorRepo, $queueRepo, $auditRepo, $factory, $fakeTransport
        );

        // 1. In Queue einstellen
        $qId = $writeBackService->queueWriteBack(new CmdbWriteBackPayloadDto(
            ciId: $ciId,
            operation: 'status_update',
            attributes: ['status' => 'maintenance']
        ), actorUserId: 42);

        $this->assert($qId !== null, 'Queue-ID vergeben');
        $this->assert($queueRepo->countPending() === 1, '1 Eintrag in der Warteschlange');

        // 2. Queue abarbeiten
        $res = $writeBackService->processPendingQueue(10);
        $this->assert($res['processed'] === 1, '1 Eintrag abgearbeitet');
        $this->assert($res['successful'] === 1, '1 Eintrag erfolgreich');
        $this->assert($queueRepo->countPending() === 0, 'Warteschlange ist leer');
        $this->assert($pushedData !== null, 'API-Aufruf wurde getätigt');
    }

    private function testConflictResolutionLocalWins(): void
    {
        $pdo = new MockExternalCmdbPdo();
        $ciRepo = new InMemoryCiRepo();
        $conflictRepo = new InMemorySyncConflictRepo();
        $queueRepo = new InMemorySyncQueueRepo();
        $connectorRepo = new InMemoryConnectorRepo();
        $auditRepo = new MockAuditLogRepo();
        $factory = new ExternalCmdbAdapterFactory();

        $cId = $connectorRepo->insert(new SaveExternalConnectorDto(
            name: 'i-doit Local Wins',
            provider: CmdbProviderType::IDOIT,
            apiUrl: 'https://cmdb.local/src/jsonrpc.php',
            apiKey: 'secret'
        ));

        $ciId = $ciRepo->saveCi(new ConfigurationItem(
            id: 0,
            ciNumber: 'EXT-IDOIT-888',
            name: 'Lokaler Server',
            type: CiType::SERVER,
            status: CiStatus::OPERATIONAL,
            ownerId: null,
            ownerName: null,
            location: 'RZ 1',
            ipAddress: '10.0.0.1',
            attributes: null,
            createdAt: new DateTimeImmutable('now'),
            updatedAt: new DateTimeImmutable('now'),
            externalSource: 'idoit',
            externalId: '888',
            syncStatus: 'conflict'
        ));

        $cfId = $conflictRepo->createConflict(
            ciId: $ciId,
            localPayload: ['name' => 'Lokaler Server'],
            remotePayload: ['name' => 'Remote Server']
        );

        $writeBackService = new ExternalCmdbWriteBackService(
            $pdo, $ciRepo, $connectorRepo, $queueRepo, $auditRepo, $factory
        );

        $conflictService = new ExternalCmdbConflictService(
            $pdo, $conflictRepo, $ciRepo, $writeBackService, $auditRepo
        );

        $ok = $conflictService->resolveConflict(new ResolveConflictDto(
            conflictId: $cfId,
            resolution: CmdbConflictStatus::RESOLVED_LOCAL,
            notes: 'Lokale Konfiguration ist maßgeblich'
        ), actorUserId: 1);

        $this->assert($ok === true, 'Konflikt erfolgreich aufgelöst');
        $cf = $conflictRepo->findById($cfId);
        $this->assert($cf->status === CmdbConflictStatus::RESOLVED_LOCAL, 'Status ist resolved_local');
        $this->assert($queueRepo->countPending() === 1, 'Write-Back wurde durch Lokal-Gewinnt erneut gequeued');
    }

    private function testConflictResolutionRemoteWins(): void
    {
        $pdo = new MockExternalCmdbPdo();
        $ciRepo = new InMemoryCiRepo();
        $conflictRepo = new InMemorySyncConflictRepo();
        $queueRepo = new InMemorySyncQueueRepo();
        $connectorRepo = new InMemoryConnectorRepo();
        $auditRepo = new MockAuditLogRepo();
        $factory = new ExternalCmdbAdapterFactory();

        $ciId = $ciRepo->saveCi(new ConfigurationItem(
            id: 0,
            ciNumber: 'EXT-IDOIT-889',
            name: 'Lokaler Server',
            type: CiType::SERVER,
            status: CiStatus::OPERATIONAL,
            ownerId: null,
            ownerName: null,
            location: 'RZ 1',
            ipAddress: '10.0.0.1',
            attributes: null,
            createdAt: new DateTimeImmutable('now'),
            updatedAt: new DateTimeImmutable('now'),
            externalSource: 'idoit',
            externalId: '889',
            syncStatus: 'conflict'
        ));

        $cfId = $conflictRepo->createConflict(
            ciId: $ciId,
            localPayload: ['name' => 'Lokaler Server'],
            remotePayload: ['name' => 'Remote Server Gewinnt']
        );

        $writeBackService = new ExternalCmdbWriteBackService(
            $pdo, $ciRepo, $connectorRepo, $queueRepo, $auditRepo, $factory
        );

        $conflictService = new ExternalCmdbConflictService(
            $pdo, $conflictRepo, $ciRepo, $writeBackService, $auditRepo
        );

        $ok = $conflictService->resolveConflict(new ResolveConflictDto(
            conflictId: $cfId,
            resolution: CmdbConflictStatus::RESOLVED_REMOTE,
            notes: 'Quellsystem hat Vorrang'
        ), actorUserId: 1);

        $this->assert($ok === true, 'Konflikt mit Remote Wins aufgelöst');
        $cf = $conflictRepo->findById($cfId);
        $this->assert($cf->status === CmdbConflictStatus::RESOLVED_REMOTE, 'Status ist resolved_remote');
    }

    private function testCiChangeExecutionAutoWriteBack(): void
    {
        $pdo = new MockExternalCmdbPdo();
        $ciRepo = new InMemoryCiRepo();
        $connectorRepo = new InMemoryConnectorRepo();
        $queueRepo = new InMemorySyncQueueRepo();
        $auditRepo = new MockAuditLogRepo();
        $factory = new ExternalCmdbAdapterFactory();

        $connectorRepo->insert(new SaveExternalConnectorDto(
            name: 'i-doit Change Sync',
            provider: CmdbProviderType::IDOIT,
            apiUrl: 'https://cmdb.local/src/jsonrpc.php',
            apiKey: 'secret',
            syncMode: CmdbSyncMode::BIDIRECTIONAL
        ));

        $ciId = $ciRepo->saveCi(new ConfigurationItem(
            id: 0,
            ciNumber: 'EXT-IDOIT-321',
            name: 'APP-PROD-01',
            type: CiType::SERVER,
            status: CiStatus::OPERATIONAL,
            ownerId: null,
            ownerName: null,
            location: null,
            ipAddress: null,
            attributes: null,
            createdAt: new DateTimeImmutable('now'),
            updatedAt: new DateTimeImmutable('now'),
            externalSource: 'idoit',
            externalId: '321'
        ));

        $writeBackService = new ExternalCmdbWriteBackService(
            $pdo, $ciRepo, $connectorRepo, $queueRepo, $auditRepo, $factory
        );

        // Mock ChangeAttributeRepo
        $changeAttrRepo = new class extends CiChangeAttributeRepository {
            public array $items = [];
            public function __construct() {}
            public function findPendingByChangeId(int $changeId): array {
                return $this->items;
            }
            public function markApplied(int $id, string $prev): bool {
                return true;
            }
        };

        $changeAttrRepo->items = [
            new CiChangeAttribute(
                id: 1,
                changeId: 10,
                ciId: $ciId,
                attributeKey: 'status',
                plannedValue: 'maintenance',
                previousValue: 'operational',
                isApplied: false,
                appliedAt: null,
                createdAt: new DateTimeImmutable('now')
            ),
        ];

        $changeExecService = new CiChangeExecutionService(
            $changeAttrRepo,
            $ciRepo,
            $auditRepo,
            $pdo,
            $writeBackService
        );

        $applied = $changeExecService->applyPlannedChangeAttributes(10, 1);
        $this->assert($applied === 1, '1 geplantes Attribut übernommen');
        $this->assert($queueRepo->countPending() === 1, 'Automatischer Write-Back aus Change Execution erfolgreich in Queue eingestellt');

        $queuedItem = $queueRepo->fetchPending()[0];
        $this->assert($queuedItem->ciId === $ciId, 'Queue-Eintrag für korrektes CI');
        $this->assert($queuedItem->operation === 'change_execution', 'Operation ist change_execution');
    }
}

