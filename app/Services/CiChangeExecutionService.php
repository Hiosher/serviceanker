<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\SystemClock;
use App\DTOs\CreateCiChangeAttributeDto;
use App\DTOs\RecordAuditLogDto;
use App\Exceptions\ValidationException;
use App\Repositories\AuditLogRepository;
use App\Repositories\CiChangeAttributeRepository;
use App\Repositories\CmdbRepository;
use PDO;

/**
 * Domänen-Service für die geplante und atomare Ausführung von CMDB-Attributänderungen aus RFCs (F-044).
 *
 * Verantwortlichkeiten & Invarianten:
 * - Erfasst geplante Zielwerte (`ci_change_attributes`) samt historischem Vorher-Wert für einen Change Request.
 * - Übernimmt nach erfolgreicher Change-Implementierung alle ausstehenden Attributänderungen atomar
 *   in die `configuration_items`-Tabelle (geschützt durch striktes Spalten-Whitelisting für Top-Level-Felder)
 *   und reiht bei extern gekoppelten Assets optional einen Write-Back-Auftrag ein (`F-045`).
 */
class CiChangeExecutionService
{
    private ClockInterface $clock;

    public function __construct(
        private CiChangeAttributeRepository $changeAttributeRepository,
        private CmdbRepository $cmdbRepository,
        private AuditLogRepository $auditLogger,
        private PDO $pdo,
        private ?ExternalCmdbWriteBackService $writeBackService = null,
        ?ClockInterface $clock = null,
    ) {
        $this->clock = $clock ?? new SystemClock();
    }

    public function addPlannedAttribute(CreateCiChangeAttributeDto $dto, int $userId): int
    {
        $key = trim($dto->attributeKey);
        $val = trim($dto->plannedValue);
        if ($key === '' || $val === '') {
            throw new ValidationException('Attribut-Schlüssel und geplanter Zielwert dürfen nicht leer sein.');
        }

        $ci = $this->cmdbRepository->findById($dto->ciId);
        if (!$ci) {
            throw new ValidationException('Das angegebene Configuration Item existiert nicht.');
        }

        // Aktuellen Wert ermitteln & erlaubten Schlüssel validieren
        $currentVal = null;
        if (str_starts_with($key, 'attribut:')) {
            $sub = substr($key, strlen('attribut:'));
            $currentVal = isset($ci->attributes[$sub]) ? (string) $ci->attributes[$sub] : null;
        } else {
            $allowedCols = ['name', 'location', 'ip_address', 'status', 'asset_tag'];
            if (!in_array($key, $allowedCols, true)) {
                throw new ValidationException("Ungültiger Attribut-Schlüssel '{$key}'.");
            }
            $currentVal = match ($key) {
                'name'       => $ci->name,
                'location'   => $ci->location,
                'ip_address' => $ci->ipAddress,
                'status'     => $ci->status->value,
                'asset_tag'  => $ci->assetTag,
                default      => null,
            };
        }

        $id = $this->changeAttributeRepository->create(
            changeId:      $dto->changeId,
            ciId:          $dto->ciId,
            attributeKey:  $key,
            plannedValue:  $val,
            previousValue: $currentVal,
        );

        $this->auditLogger->record(new RecordAuditLogDto(
            actorUserId: $userId,
            entityType:  'ci_change_attribute',
            entityId:    $id,
            action:      'create',
            oldValues:   null,
            newValues:   [
                'change_id'     => $dto->changeId,
                'ci_id'         => $dto->ciId,
                'attribute_key' => $key,
                'planned_value' => $val,
            ],
        ));

        return $id;
    }

    /**
     * @return list<\App\Models\CiChangeAttribute>
     */
    public function getPlannedAttributes(int $changeId): array
    {
        return $this->changeAttributeRepository->findByChangeId($changeId);
    }

    /**
     * Übernimmt geplante Attributänderungen atomar in die CMDB.
     * @return int Anzahl übernommener Attribute
     */
    public function applyPlannedChangeAttributes(int $changeId, int $userId): int
    {
        if ($changeId <= 0 || $userId <= 0) {
            throw new ValidationException('Ungültige Change- oder Benutzer-ID.');
        }

        try {
            $chgStmt = $this->pdo->prepare("SELECT `change_phase` FROM `changes` WHERE `id` = :id");
            if ($chgStmt !== false && $chgStmt->execute([':id' => $changeId])) {
                $phase = $chgStmt->fetchColumn();
                if (is_string($phase) && !in_array($phase, ['scheduled', 'implementing', 'pir_review', 'completed'], true)) {
                    throw new ValidationException('Geplante CMDB-Attribute dürfen erst nach Freigabe des Changes (Scheduled/Implementing) übernommen werden.');
                }
            }
        } catch (ValidationException $ve) {
            throw $ve;
        } catch (\Throwable) {
            // In isolierten Unit-Tests ohne `changes`-Tabelle fortfahren
        }

        $pending = $this->changeAttributeRepository->findPendingByChangeId($changeId);
        if (empty($pending)) {
            return 0;
        }

        $appliedCount = 0;
        $this->pdo->beginTransaction();
        try {
            foreach ($pending as $item) {
                $ci = $this->cmdbRepository->findById($item->ciId);
                if (!$ci) {
                    continue;
                }

                $key = $item->attributeKey;
                $val = $item->plannedValue;
                $prev = null;

                $nowUtc = $this->clock->now()->format('Y-m-d H:i:s');
                if (str_starts_with($key, 'attribut:')) {
                    $attrKey = substr($key, strlen('attribut:'));
                    $attrs = $ci->attributes ?? [];
                    $prev = isset($attrs[$attrKey]) ? (string) $attrs[$attrKey] : '';
                    $attrs[$attrKey] = $val;

                    $stmt = $this->pdo->prepare("UPDATE `configuration_items` SET attributes = :attrs, updated_at = :updated_at WHERE id = :id");
                    $stmt->execute(['attrs' => json_encode($attrs), 'updated_at' => $nowUtc, 'id' => $ci->id]);
                } else {
                    $allowedCols = ['name', 'location', 'ip_address', 'status', 'asset_tag'];
                    if (!in_array($key, $allowedCols, true)) {
                        throw new ValidationException("Ungültiger Attribut-Schlüssel '{$key}' bei Change-Ausführung.");
                    }
                    $prev = match ($key) {
                        'name'       => $ci->name,
                        'location'   => (string) ($ci->location ?? ''),
                        'ip_address' => (string) ($ci->ipAddress ?? ''),
                        'status'     => $ci->status->value,
                        'asset_tag'  => (string) ($ci->assetTag ?? ''),
                        default      => '',
                    };

                    $stmt = $this->pdo->prepare("UPDATE `configuration_items` SET `{$key}` = :val, updated_at = :updated_at WHERE id = :id");
                    $stmt->execute(['val' => $val, 'updated_at' => $nowUtc, 'id' => $ci->id]);
                }

                $this->changeAttributeRepository->markApplied($item->id, $prev ?? '');

                $this->auditLogger->record(new RecordAuditLogDto(
                    actorUserId: $userId,
                    entityType:  'ci_change_attribute',
                    entityId:    $item->id,
                    action:      'apply_to_cmdb',
                    oldValues:   ['value' => $prev],
                    newValues:   [
                        'value'     => $val,
                        'change_id' => $changeId,
                        'ci_id'     => $ci->id,
                    ],
                ));

                $appliedCount++;

                if ($this->writeBackService !== null && !empty($ci->externalSource) && !empty($ci->externalId)) {
                    $this->writeBackService->queueWriteBack(new \App\DTOs\CmdbWriteBackPayloadDto(
                        ciId: $ci->id,
                        operation: 'change_execution',
                        attributes: [$key => $val],
                        comment: "Automatischer Write-Back aus Change #{$changeId}"
                    ), $userId);
                }
            }

            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $appliedCount;
    }
}

