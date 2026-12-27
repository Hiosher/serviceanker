<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\SystemClock;
use App\DTOs\CreateCiBaselineDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\CiBaselineStatus;
use App\Exceptions\ValidationException;
use App\Models\CiBaseline;
use App\Repositories\AuditLogRepository;
use App\Repositories\CiBaselineRepository;
use App\Repositories\CiPolicyRepository;
use App\Repositories\CmdbRepository;
use PDO;
use Throwable;

/**
 * Domänen-Service für ITIL Configuration Baselines und Snapshot-Vergleiche (F-044).
 *
 * Verantwortlichkeiten & Invarianten:
 * - Erstellt unveränderliche JSON-Snapshots ausgewählter Configuration Items inkl. ihrer
 *   Beziehungen und Zusatzattribute im Entwurfsstatus (`CiBaselineStatus::DRAFT`).
 * - Setzt bei Freigabe (`approveBaseline`) eine eventuell bereits aktive Baseline desselben
 *   Service-CIs atomar auf `SUPERSEDED` (Single-Active-Baseline-Invariante pro Service).
 * - Führt Feld-für-Feld-Vergleiche zwischen einer Baseline und dem Live-CMDB-Zustand
 *   oder einer zweiten Referenz-Baseline durch.
 */
class CiBaselineService
{
    private ClockInterface $clock;

    public function __construct(
        private CiBaselineRepository $baselineRepository,
        private CmdbRepository $cmdbRepository,
        private AuditLogRepository $auditLogger,
        private PDO $pdo,
        ?ClockInterface $clock = null,
    ) {
        $this->clock = $clock ?? new SystemClock();
    }

    public function createBaseline(CreateCiBaselineDto $dto, int $userId): CiBaseline
    {
        $name = trim($dto->name);
        if ($name === '') {
            throw new ValidationException('Der Name der Konfigurations-Baseline darf nicht leer sein.');
        }

        if (empty($dto->ciIds)) {
            throw new ValidationException('Es muss mindestens ein Configuration Item für die Baseline ausgewählt werden.');
        }

        $baselineNumber = $this->baselineRepository->generateBaselineNumber();

        $this->pdo->beginTransaction();
        try {
            $baselineId = $this->baselineRepository->create(
                baselineNumber: $baselineNumber,
                name:           $name,
                description:    $dto->description,
                serviceCiId:    $dto->serviceCiId,
                status:         CiBaselineStatus::DRAFT->value,
                createdBy:      $userId,
            );

            // Snapshot für jedes CI erstellen
            foreach (array_unique($dto->ciIds) as $ciId) {
                $ci = $this->cmdbRepository->findById((int) $ciId);
                if (!$ci) {
                    continue;
                }

                $relationships = $this->cmdbRepository->findRelationshipsForCi((int) $ciId);
                $relArray = [];
                foreach ($relationships as $rel) {
                    $relArray[] = [
                        'parent_ci_id'  => $rel->parentCiId,
                        'child_ci_id'   => $rel->childCiId,
                        'relation_type' => $rel->relationType->value,
                    ];
                }

                $snapshotData = [
                    'ci_id'         => $ci->id,
                    'ci_number'     => $ci->ciNumber,
                    'name'          => $ci->name,
                    'type'          => $ci->type->value,
                    'status'        => $ci->status->value,
                    'owner_id'      => $ci->ownerId,
                    'location'      => $ci->location,
                    'ip_address'    => $ci->ipAddress,
                    'asset_tag'     => $ci->assetTag,
                    'attributes'    => $ci->attributes ?? [],
                    'relationships' => $relArray,
                    'snapshot_at'   => $this->clock->now()->format('Y-m-d H:i:s'),
                ];

                $this->baselineRepository->createItem(
                    baselineId:   $baselineId,
                    ciId:         $ci->id,
                    snapshotData: json_encode($snapshotData, JSON_THROW_ON_ERROR),
                );
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $userId,
                entityType:  'ci_baseline',
                entityId:    $baselineId,
                action:      'create',
                oldValues:   null,
                newValues:   [
                    'baseline_number' => $baselineNumber,
                    'name'            => $name,
                    'service_ci_id'   => $dto->serviceCiId,
                    'ci_count'        => count($dto->ciIds),
                ],
            ));

            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        return $this->baselineRepository->findById($baselineId)
            ?? throw new \RuntimeException('Erstellte Baseline konnte nicht geladen werden.');
    }

    public function approveBaseline(int $baselineId, int $userId): void
    {
        $baseline = $this->baselineRepository->findById($baselineId);
        if (!$baseline) {
            throw new ValidationException('Die angeforderte Baseline existiert nicht.');
        }

        if ($baseline->status !== CiBaselineStatus::DRAFT) {
            throw new ValidationException('Nur Baselines im Status Entwurf können freigegeben werden.');
        }

        $this->pdo->beginTransaction();
        try {
            // Wenn für den Service bereits eine aktive Baseline existiert, diese auf 'superseded' setzen
            if ($baseline->serviceCiId !== null) {
                $activeBaseline = $this->baselineRepository->findActiveByServiceCi($baseline->serviceCiId);
                if ($activeBaseline && $activeBaseline->id !== $baselineId) {
                    $this->baselineRepository->updateStatus(
                        id:     $activeBaseline->id,
                        status: CiBaselineStatus::SUPERSEDED->value
                    );
                }
            }

            $this->baselineRepository->updateStatus(
                id:          $baselineId,
                status:      CiBaselineStatus::ACTIVE->value,
                approvedBy:  $userId,
                approvedAt:  $this->clock->now()->format('Y-m-d H:i:s'),
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $userId,
                entityType:  'ci_baseline',
                entityId:    $baselineId,
                action:      'approve',
                oldValues:   ['status' => $baseline->status->value],
                newValues:   [
                    'status'      => CiBaselineStatus::ACTIVE->value,
                    'approved_by' => $userId,
                ],
            ));

            $this->pdo->commit();

            // Betroffene CIs unmittelbar gegen aktive CMDB-Policies (z. B. missing_baseline) neu bewerten (F-113)
            $this->reEvaluateBaselineCisSafely($baselineId);
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Vergleicht eine Baseline mit dem aktuellen Ist-Zustand der CIs oder mit einer anderen Baseline.
     * @return array{
     *     baseline_a: CiBaseline,
     *     baseline_b: ?CiBaseline,
     *     is_live_compare: bool,
     *     differences: list<array<string, mixed>>,
     *     summary: array{total_items: int, identical_items: int, modified_items: int, missing_items: int}
     * }
     */
    public function compareBaseline(int $baselineId, ?int $compareBaselineId = null): array
    {
        $baseA = $this->baselineRepository->findById($baselineId);
        if (!$baseA) {
            throw new ValidationException('Basis-Baseline wurde nicht gefunden.');
        }

        $itemsA = $this->baselineRepository->findItems($baselineId);
        $baseB = null;
        $itemsBByCiId = [];

        if ($compareBaselineId !== null) {
            $baseB = $this->baselineRepository->findById($compareBaselineId);
            if (!$baseB) {
                throw new ValidationException('Vergleichs-Baseline wurde nicht gefunden.');
            }
            $itemsB = $this->baselineRepository->findItems($compareBaselineId);
            foreach ($itemsB as $ib) {
                $itemsBByCiId[$ib->ciId] = $ib;
            }
        }

        $isLiveCompare = ($compareBaselineId === null);
        $differences = [];
        $identicalCount = 0;
        $modifiedCount = 0;
        $missingCount = 0;

        foreach ($itemsA as $itemA) {
            $ciId = $itemA->ciId;
            $snapA = $itemA->snapshotData;

            if ($isLiveCompare) {
                $liveCi = $this->cmdbRepository->findById($ciId);
                if (!$liveCi) {
                    $missingCount++;
                    $differences[] = [
                        'ci_id'     => $ciId,
                        'ci_number' => $itemA->ciNumber,
                        'ci_name'   => $itemA->ciName,
                        'status'    => 'missing',
                        'changes'   => ['CI wurde im Live-System gelöscht oder deaktiviert.'],
                    ];
                    continue;
                }

                $fieldChanges = $this->diffSnapshotWithLive($snapA, $liveCi);
                if (!empty($fieldChanges)) {
                    $modifiedCount++;
                    $differences[] = [
                        'ci_id'     => $ciId,
                        'ci_number' => $liveCi->ciNumber,
                        'ci_name'   => $liveCi->name,
                        'status'    => 'modified',
                        'changes'   => $fieldChanges,
                    ];
                } else {
                    $identicalCount++;
                }
            } else {
                if (!isset($itemsBByCiId[$ciId])) {
                    $missingCount++;
                    $differences[] = [
                        'ci_id'     => $ciId,
                        'ci_number' => $itemA->ciNumber,
                        'ci_name'   => $itemA->ciName,
                        'status'    => 'missing_in_target',
                        'changes'   => ['CI ist in der Vergleichs-Baseline nicht vorhanden.'],
                    ];
                    continue;
                }

                $snapB = $itemsBByCiId[$ciId]->snapshotData;
                $fieldChanges = $this->diffTwoSnapshots($snapA, $snapB);
                if (!empty($fieldChanges)) {
                    $modifiedCount++;
                    $differences[] = [
                        'ci_id'     => $ciId,
                        'ci_number' => $itemA->ciNumber,
                        'ci_name'   => $itemA->ciName,
                        'status'    => 'modified',
                        'changes'   => $fieldChanges,
                    ];
                } else {
                    $identicalCount++;
                }
            }
        }

        return [
            'baseline_a'      => $baseA,
            'baseline_b'      => $baseB,
            'is_live_compare' => $isLiveCompare,
            'differences'     => $differences,
            'summary'         => [
                'total_items'     => count($itemsA),
                'identical_items' => $identicalCount,
                'modified_items'  => $modifiedCount,
                'missing_items'   => $missingCount,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $snap
     * @param \App\Models\ConfigurationItem $live
     * @return list<array{field: string, baseline_value: string, current_value: string}>
     */
    private function diffSnapshotWithLive(array $snap, \App\Models\ConfigurationItem $live): array
    {
        $changes = [];

        $checkFields = [
            'name'       => $live->name,
            'status'     => $live->status->value,
            'type'       => $live->type->value,
            'location'   => (string) ($live->location ?? ''),
            'ip_address' => (string) ($live->ipAddress ?? ''),
            'asset_tag'  => (string) ($live->assetTag ?? ''),
        ];

        foreach ($checkFields as $field => $liveVal) {
            $baseVal = (string) ($snap[$field] ?? '');
            if ($baseVal !== $liveVal) {
                $changes[] = [
                    'field'          => $field,
                    'baseline_value' => $baseVal,
                    'current_value'  => $liveVal,
                ];
            }
        }

        // Custom attributes comparison
        $baseAttrs = (array) ($snap['attributes'] ?? []);
        $liveAttrs = (array) ($live->attributes ?? []);

        $allKeys = array_unique(array_merge(array_keys($baseAttrs), array_keys($liveAttrs)));
        foreach ($allKeys as $key) {
            $bVal = isset($baseAttrs[$key]) ? (is_scalar($baseAttrs[$key]) ? (string) $baseAttrs[$key] : json_encode($baseAttrs[$key])) : '';
            $lVal = isset($liveAttrs[$key]) ? (is_scalar($liveAttrs[$key]) ? (string) $liveAttrs[$key] : json_encode($liveAttrs[$key])) : '';
            if ($bVal !== $lVal) {
                $changes[] = [
                    'field'          => "attribut:{$key}",
                    'baseline_value' => $bVal,
                    'current_value'  => $lVal,
                ];
            }
        }

        return $changes;
    }

    /**
     * @param array<string, mixed> $snapA
     * @param array<string, mixed> $snapB
     * @return list<array{field: string, baseline_value: string, current_value: string}>
     */
    private function diffTwoSnapshots(array $snapA, array $snapB): array
    {
        $changes = [];

        $checkFields = ['name', 'status', 'type', 'location', 'ip_address', 'asset_tag'];
        foreach ($checkFields as $field) {
            $valA = (string) ($snapA[$field] ?? '');
            $valB = (string) ($snapB[$field] ?? '');
            if ($valA !== $valB) {
                $changes[] = [
                    'field'          => $field,
                    'baseline_value' => $valA,
                    'current_value'  => $valB,
                ];
            }
        }

        $attrsA = (array) ($snapA['attributes'] ?? []);
        $attrsB = (array) ($snapB['attributes'] ?? []);
        $allKeys = array_unique(array_merge(array_keys($attrsA), array_keys($attrsB)));
        foreach ($allKeys as $key) {
            $bVal = isset($attrsA[$key]) ? (is_scalar($attrsA[$key]) ? (string) $attrsA[$key] : json_encode($attrsA[$key])) : '';
            $lVal = isset($attrsB[$key]) ? (is_scalar($attrsB[$key]) ? (string) $attrsB[$key] : json_encode($attrsB[$key])) : '';
            if ($bVal !== $lVal) {
                $changes[] = [
                    'field'          => "attribut:{$key}",
                    'baseline_value' => $bVal,
                    'current_value'  => $lVal,
                ];
            }
        }

        return $changes;
    }

    public function getBaseline(int $id): ?CiBaseline
    {
        return $this->baselineRepository->findById($id);
    }

    /**
     * @return list<CiBaseline>
     */
    public function getAllBaselines(?string $status = null): array
    {
        return $this->baselineRepository->findAll($status);
    }

    /**
     * @return list<\App\Models\CiBaselineItem>
     */
    public function getBaselineItems(int $baselineId): array
    {
        return $this->baselineRepository->findItems($baselineId);
    }

    private function reEvaluateBaselineCisSafely(int $baselineId): void
    {
        try {
            $items = $this->baselineRepository->findItems($baselineId);
            $ciIds = array_map(static fn($item): int => $item->ciId, $items);
            if ($ciIds === []) {
                return;
            }
            $policyService = new CiPolicyEvaluationService(
                policyRepository: new CiPolicyRepository($this->pdo),
                cmdbRepository:   $this->cmdbRepository,
                auditLogger:      $this->auditLogger,
                pdo:              $this->pdo,
            );
            $policyService->evaluateCisByIds($ciIds);
        } catch (Throwable) {
            // Best-Effort bei isolierten Schemas ohne CMDB-Policy-Tabellen
        }
    }
}

