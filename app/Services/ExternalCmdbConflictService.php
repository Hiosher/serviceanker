<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\SystemClock;
use App\DTOs\CmdbWriteBackPayloadDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\ResolveConflictDto;
use App\Enums\CmdbConflictStatus;
use App\Exceptions\NotFoundException;
use App\Repositories\AuditLogRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\CmdbSyncConflictRepository;
use PDO;

/**
 * Domänen-Service zur manuellen Auflösung von Synchronisationskonflikten mit externen CMDBs (F-045).
 *
 * Unterstützt drei Auflösungsstrategien (`CmdbConflictStatus`):
 * - `RESOLVED_LOCAL` („Lokal gewinnt“): Stellt die lokalen Werte erneut in die Write-Back-Queue ein.
 * - `RESOLVED_REMOTE` („Remote gewinnt“): Überschreibt das lokale Configuration Item mit dem externen Stand.
 * - `IGNORED`: Setzt den Sync-Status ohne Datenänderung auf `synced` zurück.
 */
class ExternalCmdbConflictService
{
    protected ClockInterface $clock;

    public function __construct(
        protected PDO $pdo,
        protected CmdbSyncConflictRepository $conflictRepository,
        protected CmdbRepository $cmdbRepository,
        protected ExternalCmdbWriteBackService $writeBackService,
        protected AuditLogRepository $auditLogger,
        ?ClockInterface $clock = null,
    ) {
        $this->clock = $clock ?? new SystemClock();
    }

    /**
     * Löst einen bestehenden Synchronisationskonflikt auf.
     */
    public function resolveConflict(ResolveConflictDto $dto, int $actorUserId): bool
    {
        $conflict = $this->conflictRepository->findById($dto->conflictId);
        if (!$conflict) {
            throw new NotFoundException("Konflikt #{$dto->conflictId} nicht gefunden.");
        }

        if ($conflict->status !== CmdbConflictStatus::OPEN) {
            return false;
        }

        $ci = $this->cmdbRepository->findById($conflict->ciId);
        if (!$ci) {
            throw new NotFoundException("Zugehöriges Configuration Item #{$conflict->ciId} existiert nicht mehr.");
        }

        $now = $this->clock->now()->format('Y-m-d H:i:s');

        $this->pdo->beginTransaction();
        try {
            if ($dto->resolution === CmdbConflictStatus::RESOLVED_LOCAL) {
                // Lokal gewinnt: Lokale Werte erzwingen und erneut zur Rückschreibung queuen
                $this->writeBackService->queueWriteBack(new CmdbWriteBackPayloadDto(
                    ciId: $ci->id,
                    operation: 'conflict_force_local',
                    attributes: $conflict->localPayload,
                    comment: "Konflikt manuell aufgelöst (Lokal gewinnt): {$dto->notes}"
                ), $actorUserId);

                $stmt = $this->pdo->prepare("
                    UPDATE `configuration_items`
                    SET `sync_status` = 'pending_writeback', `updated_at` = :now
                    WHERE `id` = :id
                ");
                $stmt->execute(['now' => $now, 'id' => $ci->id]);
            } elseif ($dto->resolution === CmdbConflictStatus::RESOLVED_REMOTE) {
                // Remote gewinnt: Externe Werte in ServiceAnker übernehmen
                $remote = $conflict->remotePayload;
                $stmt = $this->pdo->prepare("
                    UPDATE `configuration_items` SET
                        `name` = :name,
                        `status` = :status,
                        `ip_address` = :ip,
                        `location` = :loc,
                        `sync_status` = 'synced',
                        `last_synced_at` = :synced_at,
                        `updated_at` = :updated_at
                    WHERE `id` = :id
                ");
                $stmt->execute([
                    'name'       => $remote['name'] ?? $ci->name,
                    'status'     => $remote['status'] ?? $ci->status->value,
                    'ip'         => $remote['ip_address'] ?? $ci->ipAddress,
                    'loc'        => $remote['location'] ?? $ci->location,
                    'synced_at'  => $now,
                    'updated_at' => $now,
                    'id'         => $ci->id,
                ]);
            } else {
                // Ignorieren: CI-Status wieder auf normal setzen
                $stmt = $this->pdo->prepare("
                    UPDATE `configuration_items`
                    SET `sync_status` = 'synced', `updated_at` = :now
                    WHERE `id` = :id
                ");
                $stmt->execute(['now' => $now, 'id' => $ci->id]);
            }

            $this->conflictRepository->resolve($conflict->id, $dto->resolution, $actorUserId, $dto->notes);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType: 'cmdb_sync_conflict',
                entityId: $conflict->id,
                action: 'conflict_resolved',
                oldValues: ['status' => 'open'],
                newValues: [
                    'status'     => $dto->resolution->value,
                    'resolution' => $dto->resolution->label(),
                    'notes'      => $dto->notes,
                ],
            ));

            $this->pdo->commit();
            return true;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * @return list<\App\Models\CmdbSyncConflict>
     */
    public function listOpenConflicts(int $limit = 50): array
    {
        return $this->conflictRepository->findOpen($limit);
    }
}

