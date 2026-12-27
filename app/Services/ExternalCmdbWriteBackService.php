<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\SystemClock;
use App\DTOs\CmdbWriteBackPayloadDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\CmdbSyncMode;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbExternalConnectorRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\CmdbSyncQueueRepository;
use App\Services\Cmdb\ExternalCmdbAdapterFactory;
use PDO;
use Throwable;

/**
 * Domänen-Service für die asynchrone Outbound-Rückschreibung (Write-Back) an externe CMDBs (F-045).
 *
 * Verantwortlichkeiten & Invarianten:
 * - Ignoriert rein lokale CIs sowie Konnektoren im Modus `CmdbSyncMode::READ_ONLY`.
 * - Markiert CIs beim Einstellen in die Queue als `pending_writeback`, damit ein paralleler
 *   Inbound-Sync lokale Änderungen nicht unbeabsichtigt überschreibt.
 * - Verarbeitet ausstehende Queue-Einträge über den jeweiligen Provider-Adapter und setzt den
 *   Status nach erfolgreicher Übertragung auf `synced`.
 */
class ExternalCmdbWriteBackService
{
    protected ClockInterface $clock;

    public function __construct(
        protected PDO $pdo,
        protected CmdbRepository $cmdbRepository,
        protected CmdbExternalConnectorRepository $connectorRepository,
        protected CmdbSyncQueueRepository $queueRepository,
        protected AuditLogRepository $auditLogger,
        protected ExternalCmdbAdapterFactory $adapterFactory,
        /** @var (callable(string, string, array<string, string>, array<string, mixed>): array<string, mixed>)|null */
        protected $httpTransport = null,
        ?ClockInterface $clock = null,
    ) {
        $this->clock = $clock ?? new SystemClock();
    }

    /**
     * Stellt eine Attribut- oder Statusänderung in die Write-Back-Queue ein.
     */
    public function queueWriteBack(CmdbWriteBackPayloadDto $dto, ?int $actorUserId = null): ?int
    {
        $ci = $this->cmdbRepository->findById($dto->ciId);
        if (!$ci || empty($ci->externalSource) || empty($ci->externalId)) {
            // Reines natives CI ohne externe Anbindung
            return null;
        }

        $connectors = $this->connectorRepository->findAll(onlyActive: true);
        $connector = null;
        foreach ($connectors as $c) {
            if ($c->provider->value === $ci->externalSource) {
                $connector = $c;
                break;
            }
        }

        if (!$connector || $connector->syncMode === CmdbSyncMode::READ_ONLY) {
            return null;
        }

        $queueId = $this->queueRepository->enqueue(
            connectorId: $connector->id,
            ciId: $ci->id,
            direction: 'outbound',
            operation: $dto->operation,
            payload: [
                'external_id' => $ci->externalId,
                'attributes'  => $dto->attributes,
                'comment'     => $dto->comment,
            ]
        );

        $nowUtc = $this->clock->now()->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `configuration_items`
            SET `sync_status` = 'pending_writeback', `updated_at` = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute(['updated_at' => $nowUtc, 'id' => $ci->id]);

        $this->auditLogger->record(new RecordAuditLogDto(
            actorUserId: $actorUserId,
            entityType: 'cmdb_sync_queue',
            entityId: $queueId,
            action: 'writeback_queued',
            oldValues: null,
            newValues: [
                'ci_id'       => $ci->id,
                'external_id' => $ci->externalId,
                'operation'   => $dto->operation,
                'attributes'  => $dto->attributes,
            ],
        ));

        return $queueId;
    }

    /**
     * Verarbeitet einen einzelnen Queue-Eintrag und pusht ihn an das Quellsystem.
     */
    public function processQueueItem(int $queueItemId): bool
    {
        $item = $this->queueRepository->findById($queueItemId);
        if (!$item) {
            return false;
        }

        $connector = $this->connectorRepository->findById($item->connectorId);
        if (!$connector) {
            $this->queueRepository->markFailed($queueItemId, 'Connector existiert nicht mehr.');
            return false;
        }

        $ci = $this->cmdbRepository->findById($item->ciId);
        if (!$ci || empty($ci->externalId)) {
            $this->queueRepository->markFailed($queueItemId, 'Zugehöriges CI oder externe ID nicht vorhanden.');
            return false;
        }

        $this->queueRepository->markProcessing($queueItemId);

        $adapter = $this->adapterFactory->create($connector, $this->httpTransport);

        try {
            $attributes = $item->payload['attributes'] ?? [];
            $success = $adapter->pushAttributeChanges($ci->externalId, $attributes);

            if ($success) {
                $this->queueRepository->markCompleted($queueItemId);

                $nowUtc = $this->clock->now()->format('Y-m-d H:i:s');
                $stmt = $this->pdo->prepare("
                    UPDATE `configuration_items`
                    SET `sync_status` = 'synced', `last_synced_at` = :last_synced_at, `updated_at` = :updated_at
                    WHERE `id` = :id
                ");
                $stmt->execute(['last_synced_at' => $nowUtc, 'updated_at' => $nowUtc, 'id' => $ci->id]);

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: null,
                    entityType: 'cmdb_sync_queue',
                    entityId: $queueItemId,
                    action: 'writeback_dispatched',
                    oldValues: null,
                    newValues: [
                        'ci_id'       => $ci->id,
                        'external_id' => $ci->externalId,
                        'attributes'  => $attributes,
                    ],
                ));

                return true;
            }

            $this->queueRepository->markFailed($queueItemId, 'Quellsystem meldete keinen Erfolg.');
            return false;
        } catch (Throwable $e) {
            $this->queueRepository->markFailed($queueItemId, $e->getMessage());
            return false;
        }
    }

    /**
     * Verarbeitet alle fälligen Queue-Einträge.
     *
     * @return array{processed: int, successful: int, failed: int}
     */
    public function processPendingQueue(int $limit = 50): array
    {
        $pending = $this->queueRepository->fetchPending($limit);
        $success = 0;
        $failed = 0;

        foreach ($pending as $item) {
            if ($this->processQueueItem($item->id)) {
                $success++;
            } else {
                $failed++;
            }
        }

        return [
            'processed'  => count($pending),
            'successful' => $success,
            'failed'     => $failed,
        ];
    }
}

