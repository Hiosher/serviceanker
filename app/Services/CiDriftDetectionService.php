<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\SystemClock;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\ResolveCiDriftDto;
use App\Enums\CiBaselineStatus;
use App\Enums\CiDriftStatus;
use App\Enums\CiDriftType;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Exceptions\ValidationException;
use App\Repositories\AuditLogRepository;
use App\Repositories\CiBaselineRepository;
use App\Repositories\CiDriftRepository;
use App\Repositories\CiPolicyRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\CmdbTypeTemplateRepository;
use PDO;
use Throwable;

/**
 * Domänen-Service zur Erkennung und Auflösung von Konfigurations-Drifts (Configuration Drift Detection, F-044).
 *
 * Verantwortlichkeiten & Invarianten:
 * - Prüft bei Discovery-Synchronisationen oder manuellen Änderungen gegen alle aktiven Baselines (`CiBaselineStatus::ACTIVE`),
 *   die das betroffene Configuration Item enthalten.
 * - Klassifiziert Abweichungen ohne verknüpften Change Request als `UNAUTHORIZED_CHANGE` und mit Change-Kontext
 *   als `BASELINE_DIVERGENCE`; verhindert Dubletten bei bereits offenen Drifts auf demselben Feld.
 * - Unterstützt die revisionssichere Auflösung durch Zurücksetzen des Live-CI-Werts (`REVERTED`) oder
 *   Fortschreibung des Baseline-Snapshots (`ACCEPTED_AS_BASELINE`).
 */
class CiDriftDetectionService
{
    private ClockInterface $clock;

    public function __construct(
        private CiDriftRepository $driftRepository,
        private CiBaselineRepository $baselineRepository,
        private CmdbRepository $cmdbRepository,
        private AuditLogRepository $auditLogger,
        private PDO $pdo,
        ?ClockInterface $clock = null,
    ) {
        $this->clock = $clock ?? new SystemClock();
    }

    /**
     * Prüft bei Discovery-Ingest oder manueller Änderung, ob eine Abweichung von einer aktiven Baseline vorliegt.
     * @param array<string, mixed> $incomingValues
     * @return list<int> IDs der neu erstellten Drifts
     */
    public function checkDiscoveryDrift(int $ciId, array $incomingValues, ?int $authorizedChangeId = null): array
    {
        $baselines = $this->baselineRepository->findBaselinesContainingCi($ciId);
        $activeBaselines = array_filter($baselines, fn($b) => $b->status === CiBaselineStatus::ACTIVE);

        if (empty($activeBaselines)) {
            return [];
        }

        $createdDriftIds = [];

        foreach ($activeBaselines as $baseline) {
            $item = $this->baselineRepository->findItemByCi($baseline->id, $ciId);
            if (!$item) {
                continue;
            }

            $snap = $item->snapshotData;
            $driftType = ($authorizedChangeId !== null)
                ? CiDriftType::BASELINE_DIVERGENCE
                : CiDriftType::UNAUTHORIZED_CHANGE;

            foreach ($incomingValues as $field => $actualVal) {
                $actualStr = is_scalar($actualVal) ? (string) $actualVal : json_encode($actualVal);

                // Prüfe Top-Level-Felder
                if (array_key_exists($field, $snap)) {
                    $expectedStr = is_scalar($snap[$field]) ? (string) $snap[$field] : json_encode($snap[$field]);
                    if ($expectedStr !== '' && $expectedStr !== $actualStr) {
                        $driftId = $this->recordDriftIfNotExists(
                            ciId:           $ciId,
                            baselineId:     $baseline->id,
                            changeId:       $authorizedChangeId,
                            driftType:      $driftType->value,
                            fieldName:      $field,
                            expectedValue:  $expectedStr,
                            actualValue:    $actualStr,
                        );
                        if ($driftId !== null) {
                            $createdDriftIds[] = $driftId;
                        }
                    }
                }

                // Prüfe benutzerdefinierte Attribute
                $baseAttrs = (array) ($snap['attributes'] ?? []);
                if (array_key_exists($field, $baseAttrs)) {
                    $expectedStr = is_scalar($baseAttrs[$field]) ? (string) $baseAttrs[$field] : json_encode($baseAttrs[$field]);
                    if ($expectedStr !== '' && $expectedStr !== $actualStr) {
                        $driftId = $this->recordDriftIfNotExists(
                            ciId:           $ciId,
                            baselineId:     $baseline->id,
                            changeId:       $authorizedChangeId,
                            driftType:      $driftType->value,
                            fieldName:      "attribut:{$field}",
                            expectedValue:  $expectedStr,
                            actualValue:    $actualStr,
                        );
                        if ($driftId !== null) {
                            $createdDriftIds[] = $driftId;
                        }
                    }
                }
            }
        }

        if ($createdDriftIds !== []) {
            $this->reEvaluateCiPoliciesSafely($ciId);
        }

        return $createdDriftIds;
    }

    private function recordDriftIfNotExists(
        int $ciId,
        int $baselineId,
        ?int $changeId,
        string $driftType,
        string $fieldName,
        string $expectedValue,
        string $actualValue
    ): ?int {
        $existing = $this->driftRepository->findExistingOpen($ciId, $fieldName);
        if ($existing) {
            return null; // Bereits erfasst
        }

        return $this->driftRepository->create(
            ciId:          $ciId,
            baselineId:    $baselineId,
            changeId:      $changeId,
            driftType:     $driftType,
            fieldName:     $fieldName,
            expectedValue: $expectedValue,
            actualValue:   $actualValue,
            status:        CiDriftStatus::DETECTED->value,
        );
    }

    public function resolveDrift(ResolveCiDriftDto $dto, int $userId): void
    {
        $drift = $this->driftRepository->findById($dto->driftId);
        if (!$drift) {
            throw new ValidationException('Der angegebene Drift existiert nicht.');
        }

        $this->pdo->beginTransaction();
        try {
            // Status in Tabelle ci_drifts aktualisieren
            $this->driftRepository->resolve(
                id:              $dto->driftId,
                status:          $dto->status->value,
                resolvedBy:      $userId,
                resolutionNotes: $dto->resolutionNotes,
            );

            // Revert-Aktion: Setzt das CI-Feld auf den erwarteten Wert zurück
            if ($dto->status === CiDriftStatus::REVERTED && $drift->expectedValue !== null) {
                $this->revertCiField($drift->ciId, $drift->fieldName, $drift->expectedValue);
            }

            // Accepted as Baseline: Übernimmt den Ist-Wert in die Baseline
            if ($dto->status === CiDriftStatus::ACCEPTED_AS_BASELINE && $drift->baselineId !== null && $drift->actualValue !== null) {
                $this->updateBaselineSnapshotField(
                    baselineId: $drift->baselineId,
                    ciId:       $drift->ciId,
                    fieldName:  $drift->fieldName,
                    newValue:   $drift->actualValue
                );
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $userId,
                entityType:  'ci_drift',
                entityId:    $drift->id,
                action:      'resolve',
                oldValues:   ['status' => $drift->status->value],
                newValues:   [
                    'status'           => $dto->status->value,
                    'resolution_notes' => $dto->resolutionNotes,
                ],
            ));

            $this->pdo->commit();
            $this->reEvaluateCiPoliciesSafely($drift->ciId);
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function revertCiField(int $ciId, string $fieldName, string $expectedValue): void
    {
        $nowUtc = $this->clock->now()->format('Y-m-d H:i:s');
        if (str_starts_with($fieldName, 'attribut:')) {
            $attrKey = substr($fieldName, strlen('attribut:'));
            $ci = $this->cmdbRepository->findById($ciId);
            if ($ci) {
                $attrs = $ci->attributes ?? [];
                $attrs[$attrKey] = $expectedValue;
                $stmt = $this->pdo->prepare("UPDATE `configuration_items` SET attributes = :attrs, updated_at = :updated_at WHERE id = :id");
                $stmt->execute(['attrs' => json_encode($attrs), 'updated_at' => $nowUtc, 'id' => $ciId]);
            }
            return;
        }

        // Standardfelder wie location, ip_address, asset_tag sowie validierte Enum-Spalten (status, type)
        $allowedColumns = ['name', 'location', 'ip_address', 'asset_tag', 'barcode_data'];
        if ($fieldName === 'status' && CiStatus::tryFrom($expectedValue) !== null) {
            $stmt = $this->pdo->prepare("UPDATE `configuration_items` SET `status` = :val, updated_at = :updated_at WHERE id = :id");
            $stmt->execute(['val' => $expectedValue, 'updated_at' => $nowUtc, 'id' => $ciId]);
            return;
        }
        if ($fieldName === 'type' && (new CmdbTypeTemplateRepository($this->pdo))->resolveType($expectedValue) !== null) {
            $stmt = $this->pdo->prepare("UPDATE `configuration_items` SET `type` = :val, updated_at = :updated_at WHERE id = :id");
            $stmt->execute(['val' => strtolower(trim($expectedValue)), 'updated_at' => $nowUtc, 'id' => $ciId]);
            return;
        }
        if (in_array($fieldName, $allowedColumns, true)) {
            $stmt = $this->pdo->prepare("UPDATE `configuration_items` SET `{$fieldName}` = :val, updated_at = :updated_at WHERE id = :id");
            $stmt->execute(['val' => $expectedValue, 'updated_at' => $nowUtc, 'id' => $ciId]);
        }
    }

    private function updateBaselineSnapshotField(int $baselineId, int $ciId, string $fieldName, string $newValue): void
    {
        $item = $this->baselineRepository->findItemByCi($baselineId, $ciId);
        if (!$item) {
            return;
        }

        $snap = $item->snapshotData;
        if (str_starts_with($fieldName, 'attribut:')) {
            $attrKey = substr($fieldName, strlen('attribut:'));
            $snap['attributes'][$attrKey] = $newValue;
        } else {
            $snap[$fieldName] = $newValue;
        }

        $this->baselineRepository->createItem(
            baselineId:   $baselineId,
            ciId:         $ciId,
            snapshotData: json_encode($snap, JSON_THROW_ON_ERROR),
        );
    }

    /**
     * @return list<\App\Models\CiDrift>
     */
    public function getOpenDrifts(?int $ciId = null): array
    {
        return $this->driftRepository->findAll(status: null, ciId: $ciId);
    }

    /**
     * Liefert Drifts nach Status-Gruppe (`open` | `resolved` | `all`) und optionalem CI (F-094).
     *
     * @return list<\App\Models\CiDrift>
     */
    public function getDrifts(?int $ciId = null, string $statusGroup = 'open'): array
    {
        $normalized = in_array($statusGroup, ['open', 'resolved', 'all'], true) ? $statusGroup : 'open';
        return $this->driftRepository->findByStatusGroup($normalized, $ciId);
    }

    public function getOpenDriftCount(): int
    {
        return $this->driftRepository->countOpen();
    }

    private function reEvaluateCiPoliciesSafely(int $ciId): void
    {
        if ($ciId <= 0) {
            return;
        }
        try {
            $policyService = new CiPolicyEvaluationService(
                policyRepository: new CiPolicyRepository($this->pdo),
                cmdbRepository:   $this->cmdbRepository,
                auditLogger:      $this->auditLogger,
                pdo:              $this->pdo,
            );
            $policyService->evaluateCiById($ciId);
        } catch (Throwable) {
            // Best-Effort bei isolierten Schemas ohne CMDB-Policy-Tabellen
        }
    }
}

