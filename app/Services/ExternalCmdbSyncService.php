<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\SystemClock;
use App\DTOs\RecordAuditLogDto;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\CmdbSyncStatus;
use App\Exceptions\NotFoundException;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbExternalConnectorRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\CmdbSyncConflictRepository;
use App\Services\Cmdb\ExternalCmdbAdapterFactory;
use PDO;
use Throwable;

/**
 * Domänen-Service für die Inbound-Synchronisation externer CMDB-Konnektoren (F-045).
 *
 * Verantwortlichkeiten & Invarianten:
 * - Berechnet pro externem Asset einen deterministischen MD5-Hash über die Kernattribute,
 *   um unveränderte Datensätze ohne Datenbank-Write und ohne Audit-Log-Rauschen zu überspringen.
 * - Erkennt konkurrierende Änderungen (`concurrent_modification`): Steht für ein lokales CI
 *   noch ein unversendeter Write-Back aus (`sync_status = 'pending_writeback'`), wird das CI
 *   nicht überschrieben, sondern ein `CmdbSyncConflict` zur manuellen Klärung angelegt.
 */
class ExternalCmdbSyncService
{
    protected ClockInterface $clock;

    public function __construct(
        protected PDO $pdo,
        protected CmdbExternalConnectorRepository $connectorRepository,
        protected CmdbRepository $cmdbRepository,
        protected CmdbSyncConflictRepository $conflictRepository,
        protected AuditLogRepository $auditLogger,
        protected ExternalCmdbAdapterFactory $adapterFactory,
        /** @var (callable(string, string, array<string, string>, array<string, mixed>): array<string, mixed>)|null */
        protected $httpTransport = null,
        ?ClockInterface $clock = null,
    ) {
        $this->clock = $clock ?? new SystemClock();
    }

    /**
     * Führt die Inbound-Synchronisation für einen Connector aus.
     *
     * @return array{created: int, updated: int, conflicts: int, total: int}
     */
    public function syncConnector(int $connectorId, ?int $actorUserId = null): array
    {
        $connector = $this->connectorRepository->findById($connectorId);
        if (!$connector) {
            throw new NotFoundException("Connector #{$connectorId} nicht gefunden.");
        }

        if (!$connector->isActive) {
            throw new \RuntimeException("Connector '{$connector->name}' ist deaktiviert.");
        }

        $adapter = $this->adapterFactory->create($connector, $this->httpTransport);

        try {
            $assets = $adapter->fetchAssets($connector->filterCriteria ?? []);
        } catch (Throwable $e) {
            $this->connectorRepository->updateSyncRun($connectorId, 'failed', $e->getMessage());
            throw $e;
        }

        $created = 0;
        $updated = 0;
        $conflicts = 0;
        $this->syncedCiIdsInRun = [];

        foreach ($assets as $asset) {
            $res = $this->syncSingleAsset($connectorId, $connector->provider->value, $asset, $actorUserId);
            if ($res === 'created') {
                $created++;
            } elseif ($res === 'updated') {
                $updated++;
            } elseif ($res === 'conflict') {
                $conflicts++;
            }
        }

        $this->connectorRepository->updateSyncRun($connectorId, 'success');

        if ($this->syncedCiIdsInRun !== []) {
            $this->reEvaluateCiPoliciesSafely($this->syncedCiIdsInRun);
        }

        return [
            'created'   => $created,
            'updated'   => $updated,
            'conflicts' => $conflicts,
            'total'     => count($assets),
        ];
    }

    /**
     * @return 'created'|'updated'|'conflict'|'unchanged'
     */
    protected function syncSingleAsset(
        int $connectorId,
        string $provider,
        \App\DTOs\ExternalAssetDto $asset,
        ?int $actorUserId
    ): string {
        $hash = md5(json_encode([
            'name'       => $asset->name,
            'status'     => $asset->status,
            'ip_address' => $asset->ipAddress,
            'location'   => $asset->location,
            'asset_tag'  => $asset->assetTag,
        ]));

        $stmt = $this->pdo->prepare("
            SELECT * FROM `configuration_items`
            WHERE `external_source` = :source AND `external_id` = :ext_id
            LIMIT 1
        ");
        $stmt->execute(['source' => $provider, 'ext_id' => $asset->externalId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $now = $this->clock->now()->format('Y-m-d H:i:s');

        if ($row) {
            $ciId = (int) $row['id'];
            $currentHash = (string) ($row['external_sync_hash'] ?? '');
            $syncStatus = (string) ($row['sync_status'] ?? 'synced');

            if ($currentHash === $hash && $syncStatus === 'synced') {
                return 'unchanged';
            }

            // Konfliktprüfung: Wenn lokal ein Write-Back aussteht und Remote-Daten geändert wurden
            if ($syncStatus === 'pending_writeback') {
                $this->conflictRepository->createConflict(
                    ciId: $ciId,
                    localPayload: [
                        'name'       => $row['name'],
                        'status'     => $row['status'],
                        'ip_address' => $row['ip_address'],
                        'location'   => $row['location'],
                    ],
                    remotePayload: [
                        'name'       => $asset->name,
                        'status'     => $asset->status,
                        'ip_address' => $asset->ipAddress,
                        'location'   => $asset->location,
                    ],
                    type: 'concurrent_modification'
                );

                $updateStmt = $this->pdo->prepare("
                    UPDATE `configuration_items`
                    SET `sync_status` = 'conflict', `updated_at` = :now
                    WHERE `id` = :id
                ");
                $updateStmt->execute(['now' => $now, 'id' => $ciId]);

                return 'conflict';
            }

            // Normales Update
            $updateStmt = $this->pdo->prepare("
                UPDATE `configuration_items` SET
                    `name` = :name,
                    `status` = :status,
                    `ip_address` = :ip,
                    `location` = :loc,
                    `asset_tag` = :tag,
                    `external_url` = :url,
                    `external_sync_hash` = :hash,
                    `sync_status` = 'synced',
                    `last_synced_at` = :last_sync,
                    `updated_at` = :now
                WHERE `id` = :id
            ");
            $updateStmt->execute([
                'name'      => $asset->name,
                'status'    => $asset->status,
                'ip'        => $asset->ipAddress,
                'loc'       => $asset->location,
                'tag'       => $asset->assetTag,
                'url'       => $asset->externalUrl,
                'hash'      => $hash,
                'last_sync' => $now,
                'now'       => $now,
                'id'        => $ciId,
            ]);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType: 'configuration_item',
                entityId: $ciId,
                action: 'external_cmdb_sync_update',
                oldValues: [
                    'name'   => $row['name'],
                    'status' => $row['status'],
                ],
                newValues: [
                    'name'            => $asset->name,
                    'status'          => $asset->status,
                    'external_source' => $provider,
                ],
            ));

            $this->syncedCiIdsInRun[] = $ciId;
            return 'updated';
        }

        // Neues CI anlegen
        $ciNumber = 'EXT-' . strtoupper($provider) . '-' . $asset->externalId;
        $insertStmt = $this->pdo->prepare("
            INSERT INTO `configuration_items` (
                `ci_number`, `name`, `type`, `status`, `ip_address`, `location`,
                `asset_tag`, `external_source`, `external_id`, `external_url`,
                `sync_status`, `last_synced_at`, `external_sync_hash`,
                `created_at`, `updated_at`
            ) VALUES (
                :ci_num, :name, :type, :status, :ip, :loc,
                :tag, :ext_source, :ext_id, :ext_url,
                'synced', :last_sync, :hash,
                :created_at, :updated_at
            )
        ");

        $ciType = in_array($asset->type, ['server', 'workstation', 'network', 'software', 'cloud_service', 'database'], true)
            ? $asset->type
            : 'server';

        $ciStatus = in_array($asset->status, ['operational', 'degraded', 'maintenance', 'decommissioned'], true)
            ? $asset->status
            : 'operational';

        $insertStmt->execute([
            'ci_num'     => $ciNumber,
            'name'       => $asset->name,
            'type'       => $ciType,
            'status'     => $ciStatus,
            'ip'         => $asset->ipAddress,
            'loc'        => $asset->location,
            'tag'        => $asset->assetTag,
            'ext_source' => $provider,
            'ext_id'     => $asset->externalId,
            'ext_url'    => $asset->externalUrl,
            'last_sync'  => $now,
            'hash'       => $hash,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $newId = (int) $this->pdo->lastInsertId();

        $this->auditLogger->record(new RecordAuditLogDto(
            actorUserId: $actorUserId,
            entityType: 'configuration_item',
            entityId: $newId,
            action: 'external_cmdb_sync_create',
            oldValues: null,
            newValues: [
                'ci_number'       => $ciNumber,
                'name'            => $asset->name,
                'external_source' => $provider,
                'external_id'     => $asset->externalId,
            ],
        ));

        $this->syncedCiIdsInRun[] = $newId;
        return 'created';
    }

    /** @var list<int> */
    private array $syncedCiIdsInRun = [];

    /**
     * @param list<int> $ciIds
     */
    private function reEvaluateCiPoliciesSafely(array $ciIds): void
    {
        try {
            $policyService = new CiPolicyEvaluationService(
                policyRepository: new \App\Repositories\CiPolicyRepository($this->pdo),
                cmdbRepository:   new \App\Repositories\CmdbRepository($this->pdo),
                auditLogger:      $this->auditLogger,
                pdo:              $this->pdo,
            );
            $policyService->evaluateCisByIds($ciIds);
        } catch (Throwable) {
            // Best-Effort bei isolierten Schemas ohne CMDB-Policy-Tabellen
        }
    }
}

