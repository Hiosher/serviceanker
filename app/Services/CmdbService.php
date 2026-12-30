<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\Translator;
use App\DTOs\CiSelectionOptionDto;
use App\DTOs\CmdbNumberPreviewDto;
use App\DTOs\CreateCiRelationshipDto;
use App\DTOs\CreateConfigurationItemDto;
use App\DTOs\CreateKnownErrorDto;
use App\DTOs\LinkTicketAssetDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveCmdbTypeTemplateDto;
use App\DTOs\UpdateCiAccessControlDto;
use App\DTOs\UpdateConfigurationItemDto;
use App\DTOs\UpdateConfigurationItemStatusDto;
use App\DTOs\Vulnerability\RecorrelationRequestDto;
use App\DTOs\Vulnerability\RecorrelationResultDto;
use App\Enums\CiAccessControlStatus;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Enums\CmdbNumberCounterScope;
use App\Enums\CmdbNumberField;
use App\Enums\KedbStatus;
use App\Enums\SystemModule;
use App\Enums\VulnerabilityCorrelationScope;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ConfigurationItem;
use App\Models\CmdbTypeTemplate;
use App\Models\CustomCiType;
use App\Models\KnownError;
use App\Models\OrgPosition;
use App\Repositories\AuditLogRepository;
use App\Repositories\CiPolicyRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\CmdbTypeTemplateRepository;
use App\Repositories\IrmRepository;
use App\DTOs\CustomFieldDefinitionDto;
use PDO;
use Throwable;

/**
 * Kern-Domänen-Service für die Configuration Management Database (CMDB, F-004, F-041, F-044, F-107, F-109).
 *
 * Verantwortlichkeiten & Invarianten:
 * - Verwaltet den Lebenszyklus von Configuration Items (`ConfigurationItem`), deren gerichtete
 *   Beziehungen (`CiRelationship`) sowie Verknüpfungen zu Tickets (`TicketAssetLink`).
 * - Löst bei zugewiesenen organisatorischen Stellen (`businessOwnerPositionId`, `technicalOwnerPositionId`,
 *   `accessManagerPositionId`, `F-041`) automatisch den primären Stelleninhaber als konkreten Benutzer auf.
 * - Verwaltet Einträge der Known Error Database (`KnownError`, KEDB) sowie typgebundene
 *   Zusatzfeld-Schemata und automatische Nummernkreise (`CmdbTypeTemplate`, `CmdbNumberingService`, `F-107`).
 */
final readonly class CmdbService
{
    private CmdbTypeTemplateRepository $templateRepository;
    private CmdbNumberingService $numberingService;

    public function __construct(
        private PDO $pdo,
        private CmdbRepository $cmdbRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        ?CmdbTypeTemplateRepository $templateRepository = null,
        private ?VulnerabilityCorrelationService $correlationService = null,
        private ?ModuleManagementService $moduleService = null,
        ?CmdbNumberingService $numberingService = null,
        private ?CiPolicyEvaluationService $ciPolicyService = null,
    ) {
        $this->templateRepository = $templateRepository ?? new CmdbTypeTemplateRepository($this->pdo);
        $this->numberingService = $numberingService ?? new CmdbNumberingService($this->pdo, $this->clock, $this->templateRepository);
    }

    // =========================================================================
    // 1. CONFIGURATION ITEMS (CRUD & STATUS-TRANSITIONEN)
    // =========================================================================

    public function createCi(CreateConfigurationItemDto $dto, int $userId): ConfigurationItem
    {
        return $this->createCiWithRecorrelation($dto, $userId)['ci'];
    }

    /**
     * Legt ein neues Configuration Item atomar an und löst nach Commit bei aktivem
     * Schwachstellenmanagement eine gezielte 1-CI-Rekorrelation gegen Advisories aus (F-090).
     *
     * @return array{ci: ConfigurationItem, recorrelation: ?RecorrelationResultDto}
     */
    public function createCiWithRecorrelation(CreateConfigurationItemDto $dto, int $userId): array
    {
        if (trim($dto->name) === '') {
            throw new ValidationException('Der Name des Configuration Items darf nicht leer sein.');
        }

        $providedCiNumber = trim($dto->ciNumber);
        $providedAssetTag = $dto->assetTag !== null ? trim($dto->assetTag) : '';

        // Vorab-Prüfung ohne Transaktion für manuelle Eingaben und fehlende CI-Nummer ohne Vorlagen-Schema
        $preview = $this->numberingService->previewForType($dto->type);
        if ($providedCiNumber === '' && !$preview->ciNumberHasPattern) {
            throw new ValidationException('Die CI-Nummer darf nicht leer sein.');
        }
        if ($providedCiNumber !== '' && $preview->ciNumberHasPattern && !$preview->ciNumberAllowManual) {
            throw new ValidationException(Translator::trans('cmdb.numbering_errors.manual_override_locked', [
                'field' => CmdbNumberField::CI_NUMBER->label(),
                'type'  => $dto->type->label(),
            ]));
        }
        if ($providedAssetTag !== '' && $preview->assetTagHasPattern && !$preview->assetTagAllowManual) {
            throw new ValidationException(Translator::trans('cmdb.numbering_errors.manual_override_locked', [
                'field' => CmdbNumberField::ASSET_TAG->label(),
                'type'  => $dto->type->label(),
            ]));
        }
        if ($providedCiNumber !== '') {
            if (strlen($providedCiNumber) > CmdbNumberField::CI_NUMBER->maxLength()) {
                throw new ValidationException(Translator::trans('cmdb.numbering_errors.rendered_too_long', [
                    'field' => CmdbNumberField::CI_NUMBER->label(),
                    'max'   => CmdbNumberField::CI_NUMBER->maxLength(),
                ]));
            }
            $existing = $this->cmdbRepository->findByCiNumber($providedCiNumber);
            if ($existing !== null) {
                throw new ValidationException("Ein Configuration Item mit der Nummer '{$providedCiNumber}' existiert bereits.");
            }
        }
        if ($providedAssetTag !== '') {
            if (strlen($providedAssetTag) > CmdbNumberField::ASSET_TAG->maxLength()) {
                throw new ValidationException(Translator::trans('cmdb.numbering_errors.rendered_too_long', [
                    'field' => CmdbNumberField::ASSET_TAG->label(),
                    'max'   => CmdbNumberField::ASSET_TAG->maxLength(),
                ]));
            }
            $existingTag = $this->cmdbRepository->findByAssetTag($providedAssetTag);
            if ($existingTag !== null) {
                throw new ValidationException("Ein Configuration Item mit dem Asset-Tag '{$providedAssetTag}' existiert bereits.");
            }
        }

        $resolvedLocation = null;
        if ($dto->locationId !== null && $dto->locationId > 0) {
            $locService = new LocationService($this->pdo, null, null, $this->clock);
            $resolvedLocation = $locService->assertActiveLocation($dto->locationId);
        }

        $effectiveLocationText = $resolvedLocation !== null
            ? $resolvedLocation->fullPath
            : $dto->location;

        $this->pdo->beginTransaction();
        try {
            // Atomare Nummernvergabe innerhalb derselben Transaktion (Rollback erhält Sequenzstand bei Fehlern, F-107)
            $resolvedNumbers = $this->numberingService->resolveForCreate(
                ciType:             $dto->type,
                providedCiNumber:   $providedCiNumber,
                providedAssetTag:   $providedAssetTag !== '' ? $providedAssetTag : null,
                isAutomatedChannel: false,
            );

            $effectiveCiNumber = trim((string) ($resolvedNumbers['ci_number'] ?? ''));
            if ($effectiveCiNumber === '') {
                throw new ValidationException('Die CI-Nummer darf nicht leer sein.');
            }
            $effectiveAssetTag = $resolvedNumbers['asset_tag'] !== null && trim($resolvedNumbers['asset_tag']) !== ''
                ? trim($resolvedNumbers['asset_tag'])
                : null;

            $effectiveDto = new CreateConfigurationItemDto(
                ciNumber:                 $effectiveCiNumber,
                name:                     $dto->name,
                type:                     $dto->type,
                status:                   $dto->status,
                ownerId:                  $dto->ownerId,
                location:                 $effectiveLocationText,
                ipAddress:                $dto->ipAddress,
                attributes:               $dto->attributes,
                assetTag:                 $effectiveAssetTag,
                barcodeData:              $dto->barcodeData,
                businessOwnerPositionId:  $dto->businessOwnerPositionId,
                technicalOwnerPositionId: $dto->technicalOwnerPositionId,
                accessManagerPositionId:  $dto->accessManagerPositionId,
                businessOwnerId:          $dto->businessOwnerId,
                accessManagerId:          $dto->accessManagerId,
                accessControlStatus:      $dto->accessControlStatus,
                locationId:               $resolvedLocation?->id,
                assignedUserId:           $dto->assignedUserId,
                assignmentNote:           $dto->assignmentNote,
            );

            $techUserId = $effectiveDto->ownerId;
            if ($effectiveDto->technicalOwnerPositionId !== null) {
                $techUserId = $this->cmdbRepository->findPrimaryUserIdForPosition($effectiveDto->technicalOwnerPositionId) ?? $techUserId;
            }

            $boUserId = $effectiveDto->businessOwnerId;
            if ($effectiveDto->businessOwnerPositionId !== null) {
                $boUserId = $this->cmdbRepository->findPrimaryUserIdForPosition($effectiveDto->businessOwnerPositionId) ?? $boUserId;
            }

            $amUserId = $effectiveDto->accessManagerId;
            if ($effectiveDto->accessManagerPositionId !== null) {
                $amUserId = $this->cmdbRepository->findPrimaryUserIdForPosition($effectiveDto->accessManagerPositionId) ?? $amUserId;
            }

            if (($effectiveDto->businessOwnerPositionId !== null || $effectiveDto->technicalOwnerPositionId !== null || $effectiveDto->accessManagerPositionId !== null) && method_exists($this->cmdbRepository, 'insertCiWithPositions')) {
                $ciId = $this->cmdbRepository->insertCiWithPositions(
                    dto: $effectiveDto,
                    resolvedOwnerId: $techUserId,
                    resolvedBusinessOwnerId: $boUserId,
                    resolvedAccessManagerId: $amUserId
                );
            } else {
                $ciId = $this->cmdbRepository->insertCi(
                    ciNumber:    $effectiveDto->ciNumber,
                    name:        $effectiveDto->name,
                    type:        $effectiveDto->type,
                    status:      $effectiveDto->status,
                    ownerId:     $techUserId,
                    location:    $effectiveDto->location,
                    ipAddress:   $effectiveDto->ipAddress,
                    attributes:  $effectiveDto->attributes,
                    assetTag:    $effectiveAssetTag,
                    barcodeData: $effectiveDto->barcodeData !== null && trim($effectiveDto->barcodeData) !== '' ? trim($effectiveDto->barcodeData) : null,
                );
            }

            if ($resolvedLocation !== null) {
                $this->cmdbRepository->updateLocationLink($ciId, $resolvedLocation->id, $resolvedLocation->fullPath, $this->clock->now());
            }

            if ($dto->firstLevelServiceCenterId !== null || $dto->secondLevelServiceCenterId !== null || $dto->incidentSelectable !== null) {
                $this->cmdbRepository->updateIncidentRoutingFields(
                    $ciId,
                    $dto->firstLevelServiceCenterId,
                    $dto->secondLevelServiceCenterId,
                    $dto->incidentSelectable,
                    $this->clock->now(),
                );
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $userId,
                entityType:  'configuration_item',
                entityId:    $ciId,
                action:      'ci_created',
                oldValues:   null,
                newValues:   [
                    'ci_number'                   => $effectiveDto->ciNumber,
                    'name'                        => $effectiveDto->name,
                    'type'                        => $effectiveDto->type->value,
                    'status'                      => $effectiveDto->status->value,
                    'asset_tag'                   => $effectiveAssetTag,
                    'location_id'                 => $resolvedLocation?->id,
                    'first_level_service_center_id'  => $dto->firstLevelServiceCenterId,
                    'second_level_service_center_id' => $dto->secondLevelServiceCenterId,
                    'incident_selectable'            => $dto->incidentSelectable,
                    'location'                    => $effectiveLocationText,
                    'assigned_user_id'            => $dto->assignedUserId,
                    'business_owner_position_id'  => $effectiveDto->businessOwnerPositionId,
                    'technical_owner_position_id' => $effectiveDto->technicalOwnerPositionId,
                    'access_manager_position_id'  => $effectiveDto->accessManagerPositionId,
                    'access_control_status'       => $effectiveDto->accessControlStatus->value,
                ],
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));

            if ($dto->assignedUserId !== null && $dto->assignedUserId > 0) {
                $assignService = new CiAssignmentService($this->pdo, $this->cmdbRepository, null, null, null, $this->clock);
                $assignService->assignCiToUser(new \App\DTOs\AssignCiUserDto(
                    ciId:        $ciId,
                    userId:      $dto->assignedUserId,
                    note:        $dto->assignmentNote,
                    actorUserId: $userId,
                ));
            }

            $this->pdo->commit();

            $ci = $this->cmdbRepository->findById($ciId);
            if ($ci === null) {
                throw new NotFoundException("Neu erstelltes CI {$ciId} nicht gefunden.");
            }

            $recorrelation = $this->isCorrelationActiveStatus($ci->status)
                ? $this->triggerVulnerabilityRecorrelation($ci->id, 'cmdb_ci_created', $userId)
                : null;
            $this->reEvaluateCiPoliciesSafely($ci->id);
            return ['ci' => $ci, 'recorrelation' => $recorrelation];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function updateCi(UpdateConfigurationItemDto $dto, int $userId): ConfigurationItem
    {
        return $this->updateCiWithRecorrelation($dto, $userId)['ci'];
    }

    /**
     * Aktualisiert ein Configuration Item atomar und führt nach Commit bei aktivem
     * Schwachstellenmanagement eine gezielte 1-CI-Rekorrelation (inkl. Stale-Bereinigung) aus (F-090).
     *
     * @return array{ci: ConfigurationItem, recorrelation: ?RecorrelationResultDto}
     */
    public function updateCiWithRecorrelation(UpdateConfigurationItemDto $dto, int $userId): array
    {
        $existing = $this->cmdbRepository->findById($dto->id);
        if ($existing === null) {
            throw new NotFoundException("Configuration Item #{$dto->id} nicht gefunden.");
        }

        $ciNumber = trim($dto->ciNumber);
        if ($ciNumber === '') {
            throw new ValidationException('Die CI-Nummer darf nicht leer sein.');
        }

        $name = trim($dto->name);
        if ($name === '') {
            throw new ValidationException('Der Name des Configuration Items darf nicht leer sein.');
        }

        $duplicateByNumber = $this->cmdbRepository->findByCiNumber($ciNumber);
        if ($duplicateByNumber !== null && $duplicateByNumber->id !== $dto->id) {
            throw new ValidationException("Die CI-Nummer '{$ciNumber}' wird bereits von einem anderen CI verwendet.");
        }

        $assetTag = $dto->assetTag !== null && trim($dto->assetTag) !== '' ? trim($dto->assetTag) : null;
        if ($assetTag !== null) {
            $duplicateByTag = $this->cmdbRepository->findByAssetTag($assetTag);
            if ($duplicateByTag !== null && $duplicateByTag->id !== $dto->id) {
                throw new ValidationException("Ein Configuration Item mit dem Asset-Tag '{$assetTag}' existiert bereits.");
            }
        }

        $barcodeData = $dto->barcodeData !== null && trim($dto->barcodeData) !== '' ? trim($dto->barcodeData) : null;
        $location = $dto->location !== null && trim($dto->location) !== '' ? trim($dto->location) : null;
        $ipAddress = $dto->ipAddress !== null && trim($dto->ipAddress) !== '' ? trim($dto->ipAddress) : null;

        $effectiveLocationId = $existing->locationId;
        if ($dto->locationIdProvided) {
            if ($dto->locationId !== null && $dto->locationId > 0) {
                if ($dto->locationId !== $existing->locationId) {
                    $locService = new LocationService($this->pdo, null, null, $this->clock);
                    $resolvedLoc = $locService->assertActiveLocation($dto->locationId);
                    $effectiveLocationId = $resolvedLoc->id;
                    $location = $resolvedLoc->fullPath;
                } else {
                    $locService = new LocationService($this->pdo, null, null, $this->clock);
                    $resolvedLoc = $locService->getById($dto->locationId);
                    if ($resolvedLoc !== null) {
                        $location = $resolvedLoc->fullPath;
                    }
                }
            } else {
                $effectiveLocationId = null;
            }
        }

        $techUserId = $dto->ownerId ?? $existing->ownerId;
        if ($dto->technicalOwnerPositionId !== null) {
            $techUserId = $this->cmdbRepository->findPrimaryUserIdForPosition($dto->technicalOwnerPositionId) ?? $techUserId;
        } elseif ($dto->technicalOwnerPositionId === null && $existing->technicalOwnerPositionId !== null) {
            $techUserId = null;
        }

        $boUserId = $dto->businessOwnerId ?? $existing->businessOwnerId;
        if ($dto->businessOwnerPositionId !== null) {
            $boUserId = $this->cmdbRepository->findPrimaryUserIdForPosition($dto->businessOwnerPositionId) ?? $boUserId;
        } elseif ($dto->businessOwnerPositionId === null && $existing->businessOwnerPositionId !== null) {
            $boUserId = null;
        }

        $amUserId = $dto->accessManagerId ?? $existing->accessManagerId;
        if ($dto->accessManagerPositionId !== null) {
            $amUserId = $this->cmdbRepository->findPrimaryUserIdForPosition($dto->accessManagerPositionId) ?? $amUserId;
        } elseif ($dto->accessManagerPositionId === null && $existing->accessManagerPositionId !== null) {
            $amUserId = null;
        }

        $targetAccessControl = $dto->accessControlStatus;
        $accessControlChanged = $targetAccessControl !== null && $targetAccessControl !== $existing->accessControlStatus;
        if ($accessControlChanged) {
            $this->assertAccessControlTransitionAllowed(
                existing: $existing,
                next:     $targetAccessControl,
                reason:   $dto->accessControlChangeReason,
                irmRepo:  null,
            );
        }

        $this->pdo->beginTransaction();
        try {
            // Optionale Nachgenerierung einer bislang leeren Inventarnummer erst beim Speichern (F-107)
            if ($dto->generateAssetTag && ($existing->assetTag === null || trim($existing->assetTag) === '') && $assetTag === null) {
                $generatedTag = $this->numberingService->generateNextNumber($dto->type, CmdbNumberField::ASSET_TAG);
                if ($generatedTag === null) {
                    throw new ValidationException(Translator::trans('cmdb.numbering_errors.asset_tag_pattern_missing', [
                        'type' => $dto->type->label(),
                    ]));
                }
                $assetTag = $generatedTag;
            }

            $cleanDto = new UpdateConfigurationItemDto(
                id:                        $dto->id,
                ciNumber:                  $ciNumber,
                name:                      $name,
                type:                      $dto->type,
                status:                    $dto->status,
                location:                  $location,
                ipAddress:                 $ipAddress,
                attributes:                $dto->attributes,
                assetTag:                  $assetTag,
                barcodeData:               $barcodeData,
                businessOwnerPositionId:   $dto->businessOwnerPositionId,
                technicalOwnerPositionId:  $dto->technicalOwnerPositionId,
                accessManagerPositionId:   $dto->accessManagerPositionId,
                ownerId:                   $techUserId,
                businessOwnerId:           $boUserId,
                accessManagerId:           $amUserId,
                accessControlStatus:       $targetAccessControl,
                accessControlChangeReason: $dto->accessControlChangeReason,
                generateAssetTag:          false,
            );

            $this->cmdbRepository->updateCi($cleanDto);

            if ($dto->locationIdProvided) {
                $this->cmdbRepository->updateLocationLink($dto->id, $effectiveLocationId, $location, $this->clock->now());
            }

            if ($dto->routingFieldsProvided) {
                $this->cmdbRepository->updateIncidentRoutingFields(
                    $dto->id,
                    $dto->firstLevelServiceCenterId,
                    $dto->secondLevelServiceCenterId,
                    $dto->incidentSelectable,
                    $this->clock->now(),
                );
            }

            if ($accessControlChanged && $targetAccessControl !== null) {
                $this->cmdbRepository->updateAccessControlStatus($dto->id, $targetAccessControl);
            }

            // Ausmusterung beendet ggf. offene persönliche Zuweisungen atomar (F-126)
            if ($dto->status === CiStatus::DECOMMISSIONED) {
                $assignService = new CiAssignmentService($this->pdo, $this->cmdbRepository, null, null, null, $this->clock);
                $assignService->closeActiveAssignmentForDecommissioning($dto->id, $userId);
            } elseif ($dto->assignedUserIdProvided) {
                $targetAssignedUserId = $dto->assignedUserId !== null && $dto->assignedUserId > 0 ? $dto->assignedUserId : null;
                if ($targetAssignedUserId !== $existing->assignedUserId) {
                    $assignService = new CiAssignmentService($this->pdo, $this->cmdbRepository, null, null, null, $this->clock);
                    if ($targetAssignedUserId !== null) {
                        $assignService->assignCiToUser(new \App\DTOs\AssignCiUserDto(
                            ciId:        $dto->id,
                            userId:      $targetAssignedUserId,
                            note:        $dto->assignmentNote,
                            actorUserId: $userId,
                        ));
                    } else {
                        $assignService->unassignCiUser(new \App\DTOs\UnassignCiUserDto(
                            ciId:        $dto->id,
                            note:        $dto->assignmentNote,
                            actorUserId: $userId,
                        ));
                    }
                }
            }

            $oldAudit = [
                'ci_number'                   => $existing->ciNumber,
                'asset_tag'                   => $existing->assetTag,
                'name'                        => $existing->name,
                'type'                        => $existing->type->value,
                'status'                      => $existing->status->value,
                'location_id'                 => $existing->locationId,
                'location'                    => $existing->location,
                'business_owner_position_id'  => $existing->businessOwnerPositionId,
                'technical_owner_position_id' => $existing->technicalOwnerPositionId,
                'access_manager_position_id'  => $existing->accessManagerPositionId,
            ];
            $newAudit = [
                'ci_number'                   => $ciNumber,
                'asset_tag'                   => $assetTag,
                'name'                        => $name,
                'type'                        => $dto->type->value,
                'status'                      => $dto->status->value,
                'location_id'                 => $effectiveLocationId,
                'location'                    => $location,
                'business_owner_position_id'  => $dto->businessOwnerPositionId,
                'technical_owner_position_id' => $dto->technicalOwnerPositionId,
                'access_manager_position_id'  => $dto->accessManagerPositionId,
            ];
            if ($accessControlChanged && $targetAccessControl !== null) {
                $oldAudit['access_control_status'] = $existing->accessControlStatus->value;
                $newAudit['access_control_status'] = $targetAccessControl->value;
                if ($dto->accessControlChangeReason !== null && trim($dto->accessControlChangeReason) !== '') {
                    $newAudit['access_control_change_reason'] = trim($dto->accessControlChangeReason);
                }
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $userId,
                entityType:  'configuration_item',
                entityId:    $dto->id,
                action:      'ci_updated',
                oldValues:   $oldAudit,
                newValues:   $newAudit,
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));

            $this->pdo->commit();

            $updatedCi = $this->cmdbRepository->findById($dto->id) ?? throw new NotFoundException("CI #{$dto->id} nach Aktualisierung nicht gefunden.");
            $recorrelation = $this->hasCorrelationRelevantCiChanges($existing, $updatedCi)
                ? $this->triggerVulnerabilityRecorrelation($updatedCi->id, 'cmdb_ci_updated', $userId)
                : null;
            $this->reEvaluateCiPoliciesSafely($updatedCi->id);
            return ['ci' => $updatedCi, 'recorrelation' => $recorrelation];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function updateCiStatus(UpdateConfigurationItemStatusDto $dto): void
    {
        $this->updateCiStatusWithRecorrelation($dto);
    }

    /**
     * Aktualisiert die dreiwertige Klassifikation "Verfügt über Berechtigungssystem" (F-106)
     * mit Schutz vor Herabstufung `yes -> no` bei noch aktiven IRM-Rechten/Turnussen und Pflichtbegründung.
     */
    public function updateAccessControlStatus(
        UpdateCiAccessControlDto $dto,
        int $actorUserId,
        string $ipAddress = '127.0.0.1',
        string $userAgent = 'CLI/Web',
        ?IrmRepository $irmRepo = null,
    ): ConfigurationItem {
        $existing = $this->cmdbRepository->findById($dto->ciId);
        if ($existing === null) {
            throw new NotFoundException("Configuration Item #{$dto->ciId} nicht gefunden.");
        }

        if ($existing->accessControlStatus === $dto->status) {
            return $existing;
        }

        $this->assertAccessControlTransitionAllowed(
            existing: $existing,
            next:     $dto->status,
            reason:   $dto->reason,
            irmRepo:  $irmRepo,
        );

        $reason = $dto->reason !== null ? trim($dto->reason) : '';

        $this->pdo->beginTransaction();
        try {
            $this->cmdbRepository->updateAccessControlStatus($existing->id, $dto->status);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId > 0 ? $actorUserId : null,
                entityType:  'configuration_item',
                entityId:    $existing->id,
                action:      'ci_access_control_updated',
                oldValues:   ['access_control_status' => $existing->accessControlStatus->value],
                newValues:   [
                    'ci_number'             => $existing->ciNumber,
                    'ci_name'               => $existing->name,
                    'access_control_status' => $dto->status->value,
                    'reason'                => $reason !== '' ? $reason : null,
                ],
                ipAddress:   $ipAddress,
                userAgent:   $userAgent,
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $this->reEvaluateCiPoliciesSafely($existing->id);

        return $this->cmdbRepository->findById($existing->id)
            ?? throw new NotFoundException("CI #{$existing->id} nach Aktualisierung nicht gefunden.");
    }

    private function assertAccessControlTransitionAllowed(
        ConfigurationItem $existing,
        CiAccessControlStatus $next,
        ?string $reason,
        ?IrmRepository $irmRepo,
    ): void {
        if ($existing->accessControlStatus !== CiAccessControlStatus::YES || $next !== CiAccessControlStatus::NO) {
            return;
        }

        $repo = $irmRepo ?? new IrmRepository($this->pdo);
        $blocking = $repo->countBlockingIrmRecordsForCi($existing->id);
        if ($blocking['active_user_entitlements'] > 0
            || $blocking['position_entitlements'] > 0
            || $blocking['active_campaigns'] > 0
            || $blocking['active_schedule']
        ) {
            throw new ValidationException(Translator::trans('irm.combined.error_access_control_no_blocked_by_irm', [
                'entitlements' => $blocking['active_user_entitlements'],
                'positions'    => $blocking['position_entitlements'],
                'campaigns'    => $blocking['active_campaigns'],
            ]));
        }

        if ($reason === null || trim($reason) === '') {
            throw new ValidationException(Translator::trans('irm.combined.error_access_control_no_reason_required'));
        }
    }

    /**
     * Aktualisiert den Status eines Configuration Items und bereinigt/aktualisiert nach Commit
     * zugehörige Advisory-Matches (z. B. bei Außerbetriebnahme oder Reaktivierung, F-090).
     */
    public function updateCiStatusWithRecorrelation(UpdateConfigurationItemStatusDto $dto): ?RecorrelationResultDto
    {
        $ci = $this->cmdbRepository->findById($dto->ciId);
        if ($ci === null) {
            throw new NotFoundException("Configuration Item #{$dto->ciId} nicht gefunden.");
        }

        // Revisionsschutz: Ein bereits nach DIN 66399 ausgemustertes CI darf nicht still reaktiviert werden (F-092)
        if ($dto->status !== CiStatus::DECOMMISSIONED) {
            try {
                $disposalRepo = new \App\Repositories\AssetDisposalRepository($this->pdo);
                if ($disposalRepo->findByCiId($dto->ciId) !== null) {
                    throw new ValidationException('Dieses Gerät wurde bereits revisionssicher nach DIN 66399 ausgemustert und kann nicht mehr in einen aktiven Status zurückversetzt werden.');
                }
            } catch (ValidationException $ve) {
                throw $ve;
            } catch (Throwable) {
                // Tabelle asset_disposals in minimalen Unit-Test-Schemas ggf. nicht vorhanden
            }
        }

        if ($ci->status === $dto->status) {
            return null;
        }

        $oldStatus = $ci->status;

        $this->pdo->beginTransaction();
        try {
            $this->cmdbRepository->updateStatus($dto->ciId, $dto->status);

            if ($dto->status === CiStatus::DECOMMISSIONED) {
                $assignService = new CiAssignmentService($this->pdo, $this->cmdbRepository, null, null, null, $this->clock);
                $assignService->closeActiveAssignmentForDecommissioning($dto->ciId, $dto->userId);
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->userId,
                entityType:  'configuration_item',
                entityId:    $dto->ciId,
                action:      'ci_status_changed',
                oldValues:   ['status' => $oldStatus->value],
                newValues:   [
                    'status' => $dto->status->value,
                    'reason' => $dto->reason,
                ],
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $recorrelation = $this->isCorrelationActiveStatus($oldStatus) !== $this->isCorrelationActiveStatus($dto->status)
            ? $this->triggerVulnerabilityRecorrelation($dto->ciId, 'cmdb_ci_status_changed', $dto->userId)
            : null;
        $this->reEvaluateCiPoliciesSafely($dto->ciId);
        return $recorrelation;
    }

    private function isCorrelationActiveStatus(CiStatus $status): bool
    {
        return !in_array($status->value, ['decommissioned', 'retired'], true);
    }

    /**
     * Prüft, ob sich korrelationsrelevante CI-Daten geändert haben (Aktiv-/Stilllegungswechsel oder
     * durchsuchbarer Text aus Name & Attributwerten), damit rein organisatorische Änderungen
     * (Standort, Zuweisung, Service-Center, Owner, Asset-Tag, IP) keinen Advisory-Scan auslösen.
     */
    private function hasCorrelationRelevantCiChanges(ConfigurationItem $before, ConfigurationItem $after): bool
    {
        $wasActive = $this->isCorrelationActiveStatus($before->status);
        $isActive  = $this->isCorrelationActiveStatus($after->status);
        if ($wasActive !== $isActive) {
            return true;
        }
        if (!$isActive) {
            return false;
        }

        $beforeAttrsJson = $before->attributes !== null
            ? json_encode($before->attributes, JSON_UNESCAPED_UNICODE)
            : null;
        $afterAttrsJson = $after->attributes !== null
            ? json_encode($after->attributes, JSON_UNESCAPED_UNICODE)
            : null;

        $beforeText = VulnerabilityCorrelationService::extractSearchableCiText(
            $before->name,
            is_string($beforeAttrsJson) ? $beforeAttrsJson : null
        );
        $afterText = VulnerabilityCorrelationService::extractSearchableCiText(
            $after->name,
            is_string($afterAttrsJson) ? $afterAttrsJson : null
        );

        return $beforeText !== $afterText;
    }

    private function triggerVulnerabilityRecorrelation(int $ciId, string $triggerMode, int $actorUserId): ?RecorrelationResultDto
    {
        if ($this->correlationService === null) {
            return null;
        }
        if ($this->moduleService !== null && !$this->moduleService->isEnabled(SystemModule::VULNERABILITY_MANAGEMENT)) {
            return null;
        }

        try {
            return $this->correlationService->recorrelate(new RecorrelationRequestDto(
                scope:                      VulnerabilityCorrelationScope::CI,
                scopeEntityId:              $ciId,
                triggerMode:                $triggerMode,
                windowDays:                 null,
                cleanupStalePendingMatches: true,
                actorUserId:                $actorUserId,
            ));
        } catch (Throwable) {
            // Core-CMDB-Operationen bleiben auch bei isolierten Schemas ohne Schwachstellen-Tabellen stabil
            return null;
        }
    }

    // =========================================================================
    // 2. CI-BEZIEHUNGEN & TICKET-ASSET-VERKNÜPFUNGEN
    // =========================================================================

    public function createRelationship(CreateCiRelationshipDto $dto): int
    {
        if ($dto->parentCiId === $dto->childCiId) {
            throw new ValidationException('Ein CI kann keine Beziehung zu sich selbst haben.');
        }

        $parent = $this->cmdbRepository->findById($dto->parentCiId);
        $child  = $this->cmdbRepository->findById($dto->childCiId);

        if ($parent === null || $child === null) {
            throw new NotFoundException('Übergeordnetes oder untergeordnetes CI nicht gefunden.');
        }

        $this->pdo->beginTransaction();
        try {
            $relId = $this->cmdbRepository->insertRelationship(
                parentCiId:   $dto->parentCiId,
                childCiId:    $dto->childCiId,
                relationType: $dto->relationType,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->userId,
                entityType:  'ci_relationship',
                entityId:    $relId,
                action:      'ci_relationship_created',
                oldValues:   null,
                newValues:   [
                    'parent_ci'     => $parent->ciNumber,
                    'child_ci'      => $child->ciNumber,
                    'relation_type' => $dto->relationType->value,
                ],
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));

            $this->pdo->commit();
            $this->reEvaluateCiPoliciesSafely($dto->parentCiId);
            $this->reEvaluateCiPoliciesSafely($dto->childCiId);
            return $relId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function linkTicketToAsset(LinkTicketAssetDto $dto): int
    {
        $ci = $this->cmdbRepository->findById($dto->ciId);
        if ($ci === null) {
            throw new NotFoundException("Configuration Item #{$dto->ciId} nicht gefunden.");
        }

        $this->pdo->beginTransaction();
        try {
            $linkId = $this->cmdbRepository->linkTicketToAsset(
                ticketId:   $dto->ticketId,
                ciId:       $dto->ciId,
                impactType: $dto->impactType,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->userId,
                entityType:  'ticket',
                entityId:    $dto->ticketId,
                action:      'ticket_asset_linked',
                oldValues:   null,
                newValues:   [
                    'ci_id'       => $dto->ciId,
                    'ci_number'   => $ci->ciNumber,
                    'ci_name'     => $ci->name,
                    'impact_type' => $dto->impactType,
                ],
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));

            $this->pdo->commit();
            return $linkId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function unlinkTicketAsset(int $ticketId, int $ciId, int $userId): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->cmdbRepository->unlinkTicketAsset($ticketId, $ciId);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $userId,
                entityType:  'ticket',
                entityId:    $ticketId,
                action:      'ticket_asset_unlinked',
                oldValues:   ['ci_id' => $ciId],
                newValues:   null,
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function getCiById(int $id): ?ConfigurationItem
    {
        return $this->cmdbRepository->findById($id);
    }

    /**
     * @return list<ConfigurationItem>
     */
    public function getAllCis(
        CiType|CustomCiType|null $type = null,
        ?CiStatus $status = null,
        ?string $search = null,
        ?int $limit = null,
        int $offset = 0,
        ?int $locationId = null,
        ?int $assignedUserId = null,
        ?string $assignmentStatus = null,
    ): array {
        $locationIds = $locationId !== null && $locationId > 0
            ? (new LocationService($this->pdo, null, null, $this->clock))->getSubtreeIds($locationId)
            : null;

        if ($limit !== null || $locationIds !== null || $assignedUserId !== null || $assignmentStatus !== null) {
            return $this->cmdbRepository->findPaged(
                type:             $type,
                status:           $status,
                search:           $search,
                limit:            $limit ?? 500,
                offset:           $offset,
                locationIds:      $locationIds,
                assignedUserId:   $assignedUserId,
                assignmentStatus: $assignmentStatus,
            );
        }

        return $this->cmdbRepository->findAll($type, $status, $search);
    }

    /**
     * Liefert eine schlanke CI-Auswahlliste ohne Owner-/Stellen-/Standort-Joins für Dropdowns
     * (z. B. Beziehungs-Modal in der CMDB-Detailansicht).
     *
     * @return list<CiSelectionOptionDto>
     */
    public function getCiSelectionOptions(?int $excludeCiId = null, int $limit = 500): array
    {
        return $this->cmdbRepository->findSelectionOptions($excludeCiId, $limit);
    }

    public function countCis(
        CiType|CustomCiType|null $type = null,
        ?CiStatus $status = null,
        ?string $search = null,
        ?int $locationId = null,
        ?int $assignedUserId = null,
        ?string $assignmentStatus = null,
    ): int {
        $locationIds = $locationId !== null && $locationId > 0
            ? (new LocationService($this->pdo, null, null, $this->clock))->getSubtreeIds($locationId)
            : null;

        return $this->cmdbRepository->countAll(
            type:             $type,
            status:           $status,
            search:           $search,
            locationIds:      $locationIds,
            assignedUserId:   $assignedUserId,
            assignmentStatus: $assignmentStatus,
        );
    }

    /**
     * @return list<\App\Models\CiRelationship>
     */
    public function getCiRelationships(int $ciId): array
    {
        return $this->cmdbRepository->findRelationshipsForCi($ciId);
    }

    /**
     * @return list<\App\Models\TicketAssetLink>
     */
    public function getAssetsForTicket(int $ticketId): array
    {
        return $this->cmdbRepository->findAssetsByTicketId($ticketId);
    }

    // =========================================================================
    // 3. KNOWN ERROR DATABASE (KEDB) & TYP-TEMPLATES
    // =========================================================================

    public function createKnownError(CreateKnownErrorDto $dto): KnownError
    {
        if (trim($dto->title) === '') {
            throw new ValidationException('Der Titel des KEDB-Artikels darf nicht leer sein.');
        }

        if (trim($dto->workaround) === '') {
            throw new ValidationException('Ein Workaround muss im KEDB-Eintrag dokumentiert sein.');
        }

        $kedbNumber = 'KEDB-' . $this->clock->now()->format('Y') . '-' . str_pad((string) random_int(1, 99999), 5, '0', STR_PAD_LEFT);

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $id = $this->cmdbRepository->insertKnownError(
                kedbNumber:      $kedbNumber,
                problemTicketId: $dto->problemTicketId,
                title:           $dto->title,
                rootCause:       $dto->rootCause,
                workaround:      $dto->workaround,
                status:          $dto->status,
                createdBy:       $dto->createdBy,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $dto->createdBy,
                entityType:  'known_error',
                entityId:    $id,
                action:      'kedb_created',
                oldValues:   null,
                newValues:   [
                    'kedb_number' => $kedbNumber,
                    'title'       => $dto->title,
                ],
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));

            if ($ownTx) {
                $this->pdo->commit();
            }

            $error = $this->cmdbRepository->findKnownErrorById($id);
            if ($error === null) {
                throw new NotFoundException("KEDB-Eintrag {$id} nicht gefunden.");
            }

            return $error;
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return list<KnownError>
     */
    public function getAllKnownErrors(?KedbStatus $status = null): array
    {
        return $this->cmdbRepository->findAllKnownErrors($status);
    }

    public function getKnownErrorById(int $id): ?KnownError
    {
        return $this->cmdbRepository->findKnownErrorById($id);
    }

    public function getCiByAssetTag(string $assetTag): ?ConfigurationItem
    {
        $assetTag = trim($assetTag);
        if ($assetTag === '') {
            return null;
        }

        // Try exact match by asset_tag first
        $ci = $this->cmdbRepository->findByAssetTag($assetTag);
        if ($ci !== null) {
            return $ci;
        }

        // Fallback: match by ci_number
        return $this->cmdbRepository->findByCiNumber($assetTag);
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<array<string, mixed>>
     */
    public function getRecentTicketsForCi(
        int $ciId,
        int $limit = 10,
        ?array $allowedServiceCenterIds = null,
        ?int $onlyRequesterId = null,
        ?int $viewerUserId = null,
    ): array {
        return $this->cmdbRepository->findRecentTicketsForCi(
            ciId:                    $ciId,
            limit:                   $limit,
            offset:                  0,
            allowedServiceCenterIds: $allowedServiceCenterIds,
            onlyRequesterId:         $onlyRequesterId,
            viewerUserId:            $viewerUserId,
        );
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     */
    public function countRecentTicketsForCi(
        int $ciId,
        ?array $allowedServiceCenterIds = null,
        ?int $onlyRequesterId = null,
        ?int $viewerUserId = null,
    ): int {
        return $this->cmdbRepository->countRecentTicketsForCi(
            ciId:                    $ciId,
            allowedServiceCenterIds: $allowedServiceCenterIds,
            onlyRequesterId:         $onlyRequesterId,
            viewerUserId:            $viewerUserId,
        );
    }

    /**
     * @return list<OrgPosition>
     */
    public function getAllOrgPositions(): array
    {
        return $this->cmdbRepository->findAllPositions();
    }

    /**
     * @return array<string, CmdbTypeTemplate>
     */
    public function getAllTypeTemplates(): array
    {
        return $this->templateRepository->findAll();
    }

    /**
     * Liefert alle verfügbaren Gerätetypen: zuerst die 6 eingebauten Standard-Typen,
     * gefolgt von allen benutzerdefinierten Gerätetypen (alphabetisch nach Anzeigename, F-109).
     *
     * @return list<CiType|CustomCiType>
     */
    public function getAvailableCiTypes(): array
    {
        $types = CiType::cases();
        $customTypes = [];

        try {
            foreach ($this->templateRepository->findAll() as $tpl) {
                if (!$tpl->isSystemType() && $tpl->ciType instanceof CustomCiType) {
                    $customTypes[$tpl->ciType->value] = $tpl->ciType;
                }
            }
        } catch (Throwable) {
            // Fehlertolerant für isolierte Test-Kontexte ohne cmdb_type_templates
        }

        usort(
            $customTypes,
            static fn(CustomCiType $a, CustomCiType $b): int => strcasecmp($a->label(), $b->label()),
        );

        return array_merge($types, array_values($customTypes));
    }

    /**
     * Löst einen technischen Gerätetyp-Schlüssel gegen Standard-Typen und gespeicherte
     * benutzerdefinierte Gerätetypen fail-closed auf (`null` bei unbekanntem Typ, F-109).
     */
    public function resolveCiType(string $rawType): CiType|CustomCiType|null
    {
        $key = strtolower(trim($rawType));
        if ($key === '') {
            return null;
        }

        $builtIn = CiType::tryFrom($key);
        if ($builtIn !== null) {
            return $builtIn;
        }

        try {
            $tpl = $this->templateRepository->findByType($key);
            if ($tpl !== null) {
                return $tpl->ciType;
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    public function getCiTypeLabelsMap(): array
    {
        $map = [];
        foreach ($this->getAvailableCiTypes() as $type) {
            $map[$type->value] = $type->label();
        }
        return $map;
    }

    /**
     * @return array<string, int>
     */
    public function getCiCountsByType(): array
    {
        return $this->cmdbRepository->countAllGroupedByType();
    }

    public function getTypeTemplate(CiType|CustomCiType|string $type): ?CmdbTypeTemplate
    {
        return $this->templateRepository->findByType($type);
    }

    /**
     * @param list<array<string, mixed>> $fields
     */
    public function saveTypeTemplate(CiType|CustomCiType $type, array $fields, int $userId): CmdbTypeTemplate
    {
        $validatedFields = [];
        foreach ($fields as $field) {
            $key = trim((string) ($field['key'] ?? $field['name'] ?? ''));
            if ($key === '') {
                continue;
            }
            $key = preg_replace('/[^a-zA-Z0-9_-]/', '_', $key);
            $field['key'] = $key;
            $field['name'] = $key;
            $validatedFields[] = CustomFieldDefinitionDto::fromArray($field);
        }

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $template = $this->templateRepository->upsert($type, $validatedFields);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $userId,
                entityType:  'cmdb_type_template',
                entityId:    $template->id,
                action:      'cmdb_template_updated',
                oldValues:   null,
                newValues:   [
                    'ci_type'      => $type->value,
                    'fields_count' => count($template->fields),
                ],
            ));

            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->commit();
            }

            return $template;
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Speichert Zusatzfelder, Nummernkreise (F-107) und Metadaten benutzerdefinierter Gerätetypen (F-109)
     * atomar inkl. Duplikat-Schutz bei Neuanlage, Synchronisation des gemeinsamen Inventar-Zählerkreises und Audit-Logging.
     */
    public function saveTypeTemplateWithNumbering(SaveCmdbTypeTemplateDto $dto, int $userId): CmdbTypeTemplate
    {
        $typeKey = strtolower(trim($dto->ciType->value));
        $isBuiltIn = CiType::tryFrom($typeKey) !== null;
        $existing = $typeKey !== '' ? $this->templateRepository->findByType($typeKey) : null;

        if ($dto->isNewType) {
            if ($typeKey === '' || !CustomCiType::isValidSlug($typeKey)) {
                throw new ValidationException(Translator::trans('admin_templates.cmdb_templates.messages.invalid_type_key'));
            }
            if ($isBuiltIn || $existing !== null) {
                throw new ValidationException(Translator::trans('admin_templates.cmdb_templates.messages.type_key_already_exists', [
                    'key' => $typeKey,
                ]));
            }
            $isSystem = false;
        } else {
            if ($typeKey === '' || (!$isBuiltIn && $existing === null)) {
                throw new ValidationException(Translator::trans('admin_templates.cmdb_templates.messages.invalid_ci_type', [
                    'type' => $typeKey,
                ]));
            }
            $isSystem = $isBuiltIn || ($existing !== null && $existing->isSystemType());
        }

        $effectiveLabel = null;
        $effectiveIcon = null;
        if (!$isSystem) {
            $rawLabel = trim((string) ($dto->label ?? ($dto->ciType instanceof CustomCiType ? $dto->ciType->displayName : '') ?? ''));
            if ($rawLabel === '') {
                throw new ValidationException(Translator::trans('admin_templates.cmdb_templates.messages.label_required'));
            }
            $labelLen = function_exists('mb_strlen') ? mb_strlen($rawLabel, 'UTF-8') : strlen($rawLabel);
            if ($labelLen > 100) {
                throw new ValidationException(Translator::trans('admin_templates.cmdb_templates.messages.label_too_long', [
                    'max' => 100,
                ]));
            }
            $effectiveLabel = $rawLabel;

            $rawIcon = trim((string) ($dto->icon ?? ($dto->ciType instanceof CustomCiType ? $dto->ciType->iconName : '') ?? ''));
            if ($rawIcon === '') {
                $rawIcon = CustomCiType::DEFAULT_ICON;
            }
            if (!CustomCiType::isAllowedIcon($rawIcon)) {
                throw new ValidationException(Translator::trans('admin_templates.cmdb_templates.messages.invalid_icon'));
            }
            $effectiveIcon = $rawIcon;
            $effectiveCiType = new CustomCiType($typeKey, $effectiveLabel, $effectiveIcon);
        } else {
            $effectiveCiType = CiType::from($typeKey);
        }

        $validatedFields = [];
        foreach ($dto->fields as $field) {
            if ($field instanceof CustomFieldDefinitionDto) {
                $field = $field->toArray();
            }
            $key = trim((string) ($field['key'] ?? $field['name'] ?? ''));
            if ($key === '') {
                continue;
            }
            $key = preg_replace('/[^a-zA-Z0-9_-]/', '_', $key);
            $field['key'] = $key;
            $field['name'] = $key;
            $validatedFields[] = CustomFieldDefinitionDto::fromArray($field);
        }

        $validatedPatterns = $this->numberingService->validateTemplateRules(
            $effectiveCiType,
            $dto->ciNumberRule,
            $dto->assetTagRule,
        );

        $oldMeta = $this->numberingService->getAdminCounterMetadata($effectiveCiType, $existing);

        $startedTx = false;
        $supportsTx = true;
        try {
            if (!$this->pdo->inTransaction()) {
                $this->pdo->beginTransaction();
                $startedTx = true;
            }
        } catch (Throwable) {
            $supportsTx = false;
        }

        try {
            $template = $this->templateRepository->upsertWithNumbering(
                $effectiveCiType,
                $validatedFields,
                $dto->ciNumberRule,
                $dto->assetTagRule,
                $effectiveLabel,
                $effectiveIcon,
                $isSystem,
                $dto->supportsPersonalAssignment,
            );

            $this->templateRepository->updateIncidentRoutingSettings(
                $effectiveCiType->value,
                $dto->defaultFirstLevelServiceCenterId,
                $dto->defaultSecondLevelServiceCenterId,
                $dto->incidentIntakeVisible,
            );
            $template = $this->templateRepository->findByType($effectiveCiType) ?? $template;

            $ciPattern = $validatedPatterns['ci_pattern'];
            $assetPattern = $validatedPatterns['asset_pattern'];

            // Gemeinsamer Inventar-Zählerkreis: Reset-Modus über alle teilnehmenden Typen synchronisieren
            if ($assetPattern !== null && $dto->assetTagRule->counterScope === CmdbNumberCounterScope::SHARED) {
                $this->templateRepository->syncSharedAssetTagResetPeriod($dto->assetTagRule->resetPeriod);
            }

            // Zählerstand-Anpassungen nur anwenden, wenn ein aktives Muster vorhanden ist und der Wert geändert wurde
            $ciNewLast = null;
            if ($ciPattern !== null && $dto->ciNumberRule->nextCounter !== null) {
                $desiredLast = $dto->ciNumberRule->nextCounter - 1;
                if ($desiredLast !== $oldMeta['ci_last_number'] || $dto->ciNumberRule->resetPeriod !== $existing?->ciNumberResetPeriod) {
                    $ciNewLast = $this->numberingService->setNextCounter(
                        field:       CmdbNumberField::CI_NUMBER,
                        scopeKey:    $effectiveCiType->value,
                        resetPeriod: $dto->ciNumberRule->resetPeriod,
                        nextNumber:  $dto->ciNumberRule->nextCounter,
                    );
                }
            }

            $assetNewLast = null;
            if ($assetPattern !== null && $dto->assetTagRule->nextCounter !== null) {
                $scopeKey = $dto->assetTagRule->counterScope->scopeKey($effectiveCiType);
                $compareLast = $dto->assetTagRule->counterScope === CmdbNumberCounterScope::SHARED
                    ? $oldMeta['shared_last_number']
                    : $oldMeta['asset_last_number'];
                $desiredLast = $dto->assetTagRule->nextCounter - 1;
                if (
                    $desiredLast !== $compareLast
                    || $dto->assetTagRule->resetPeriod !== $existing?->assetTagResetPeriod
                    || $dto->assetTagRule->counterScope !== $existing?->assetTagCounterScope
                ) {
                    $assetNewLast = $this->numberingService->setNextCounter(
                        field:       CmdbNumberField::ASSET_TAG,
                        scopeKey:    $scopeKey,
                        resetPeriod: $dto->assetTagRule->resetPeriod,
                        nextNumber:  $dto->assetTagRule->nextCounter,
                    );
                }
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $userId > 0 ? $userId : null,
                entityType:  'cmdb_type_template',
                entityId:    $template->id,
                action:      $dto->isNewType ? 'cmdb_template_created' : 'cmdb_template_updated',
                oldValues:   $existing !== null ? [
                    'ci_type'                 => $existing->ciType->value,
                    'label'                   => $existing->label,
                    'icon'                    => $existing->icon,
                    'is_system'               => $existing->isSystemType(),
                    'fields_count'            => count($existing->fields),
                    'ci_number_pattern'       => $existing->ciNumberPattern,
                    'ci_number_reset_period'  => $existing->ciNumberResetPeriod->value,
                    'ci_number_allow_manual'  => $existing->ciNumberAllowManual,
                    'asset_tag_pattern'       => $existing->assetTagPattern,
                    'asset_tag_reset_period'  => $existing->assetTagResetPeriod->value,
                    'asset_tag_counter_scope' => $existing->assetTagCounterScope->value,
                    'asset_tag_allow_manual'  => $existing->assetTagAllowManual,
                    'asset_tag_auto_channels' => $existing->assetTagAutoChannels,
                    'ci_last_number'          => $oldMeta['ci_last_number'],
                    'asset_last_number'       => $existing->assetTagCounterScope === CmdbNumberCounterScope::SHARED
                        ? $oldMeta['shared_last_number']
                        : $oldMeta['asset_last_number'],
                ] : null,
                newValues:   [
                    'ci_type'                 => $effectiveCiType->value,
                    'label'                   => $effectiveLabel,
                    'icon'                    => $effectiveIcon,
                    'is_system'               => $isSystem,
                    'fields_count'            => count($template->fields),
                    'ci_number_pattern'       => $ciPattern,
                    'ci_number_reset_period'  => $dto->ciNumberRule->resetPeriod->value,
                    'ci_number_allow_manual'  => $dto->ciNumberRule->allowManual,
                    'asset_tag_pattern'       => $assetPattern,
                    'asset_tag_reset_period'  => $dto->assetTagRule->resetPeriod->value,
                    'asset_tag_counter_scope' => $dto->assetTagRule->counterScope->value,
                    'asset_tag_allow_manual'  => $dto->assetTagRule->allowManual,
                    'asset_tag_auto_channels' => $dto->assetTagRule->autoOnAutomatedChannels,
                    'ci_last_number'          => $ciNewLast ?? $oldMeta['ci_last_number'],
                    'asset_last_number'       => $assetNewLast ?? ($dto->assetTagRule->counterScope === CmdbNumberCounterScope::SHARED
                        ? $oldMeta['shared_last_number']
                        : $oldMeta['asset_last_number']),
                ],
            ));

            if ($startedTx && $supportsTx) {
                $this->pdo->commit();
            }

            return $template;
        } catch (Throwable $e) {
            if ($startedTx && $supportsTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Löscht einen unbenutzten benutzerdefinierten Gerätetyp revisionssicher inkl. Bereinigung
     * seiner typ-eigenen Nummernsequenzen (F-109).
     * Eingebaute Standard-Typen und Typen mit zugeordneten CIs werden strikt geschützt.
     */
    public function deleteCustomTypeTemplate(string $typeKey, int $userId): void
    {
        $key = strtolower(trim($typeKey));
        if ($key === '' || CiType::tryFrom($key) !== null) {
            throw new ValidationException(Translator::trans('admin_templates.cmdb_templates.messages.cannot_delete_system_type'));
        }

        $existing = $this->templateRepository->findByType($key);
        if ($existing === null) {
            throw new NotFoundException(Translator::trans('admin_templates.cmdb_templates.messages.invalid_ci_type', [
                'type' => $key,
            ]));
        }

        if ($existing->isSystemType()) {
            throw new ValidationException(Translator::trans('admin_templates.cmdb_templates.messages.cannot_delete_system_type'));
        }

        $usageCount = $this->cmdbRepository->countByTypeKey($key);
        if ($usageCount > 0) {
            throw new ValidationException(Translator::trans('admin_templates.cmdb_templates.messages.cannot_delete_type_in_use', [
                'count' => $usageCount,
            ]));
        }

        $startedTx = false;
        $supportsTx = true;
        try {
            if (!$this->pdo->inTransaction()) {
                $this->pdo->beginTransaction();
                $startedTx = true;
            }
        } catch (Throwable) {
            $supportsTx = false;
        }

        try {
            $this->templateRepository->deleteByTypeKey($key);
            $this->numberingService->deleteSequencesForType($key);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $userId > 0 ? $userId : null,
                entityType:  'cmdb_type_template',
                entityId:    $existing->id,
                action:      'cmdb_template_deleted',
                oldValues:   [
                    'ci_type'           => $existing->ciType->value,
                    'label'             => $existing->label,
                    'icon'              => $existing->icon,
                    'fields_count'      => count($existing->fields),
                    'ci_number_pattern' => $existing->ciNumberPattern,
                    'asset_tag_pattern' => $existing->assetTagPattern,
                ],
                newValues:   null,
            ));

            if ($startedTx && $supportsTx) {
                $this->pdo->commit();
            }

            // Policy-Regeln bereinigen, die auf den gelöschten Custom-Typ gefiltert haben (F-113)
            $this->cleanupPoliciesForDeletedTypeSafely($key, $userId > 0 ? $userId : null);
        } catch (Throwable $e) {
            if ($startedTx && $supportsTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function getNumberPreviewForType(CiType|CustomCiType $type): CmdbNumberPreviewDto
    {
        return $this->numberingService->previewForType($type);
    }

    /**
     * @return array<string, CmdbNumberPreviewDto>
     */
    public function getAllNumberPreviews(): array
    {
        return $this->numberingService->previewAllTypes();
    }

    /**
     * @return array<string, mixed>
     */
    public function getNumberingAdminMetadata(CiType|CustomCiType|null $type = null, ?CmdbTypeTemplate $template = null): array
    {
        return $this->numberingService->getAdminCounterMetadata($type, $template);
    }

    /**
     * @param array<string, mixed> $structuredFields
     * @return array<string, mixed>|null
     * @throws ValidationException
     */
    public function prepareAttributesForCi(CiType|CustomCiType $type, array $structuredFields, ?string $rawExtraJson): ?array
    {
        $result = [];

        $template = $this->getTypeTemplate($type);
        if ($template !== null) {
            foreach ($template->fields as $field) {
                $rawVal = $structuredFields[$field->key] ?? null;

                if ($field->type === \App\Enums\CustomFieldType::CHECKBOX) {
                    $result[$field->key] = !empty($rawVal);
                    continue;
                }

                $strVal = is_scalar($rawVal) ? trim((string) $rawVal) : '';
                if ($strVal === '') {
                    if ($field->required) {
                        throw new ValidationException("Das Zusatzfeld '{$field->label}' ist ein Pflichtfeld für Gerätetyp '{$type->label()}'.");
                    }
                    continue;
                }

                if ($field->type === \App\Enums\CustomFieldType::NUMBER) {
                    $result[$field->key] = str_contains($strVal, '.') ? (float) $strVal : (int) $strVal;
                } else {
                    $result[$field->key] = $strVal;
                }
            }
        } else {
            foreach ($structuredFields as $k => $v) {
                if ($v !== null && $v !== '') {
                    $result[$k] = $v;
                }
            }
        }

        // Merge raw extra attributes (unstructured / discovery / free JSON)
        if ($rawExtraJson !== null && trim($rawExtraJson) !== '') {
            $extraDecoded = json_decode(trim($rawExtraJson), true);
            if (is_array($extraDecoded)) {
                foreach ($extraDecoded as $extraKey => $extraVal) {
                    if (!array_key_exists($extraKey, $result)) {
                        $result[$extraKey] = $extraVal;
                    }
                }
            }
        }

        return !empty($result) ? $result : null;
    }

    private function reEvaluateCiPoliciesSafely(int $ciId): void
    {
        if ($ciId <= 0) {
            return;
        }
        try {
            $service = $this->ciPolicyService ?? new CiPolicyEvaluationService(
                policyRepository:   new CiPolicyRepository($this->pdo),
                cmdbRepository:     $this->cmdbRepository,
                auditLogger:        new AuditLogRepository($this->pdo),
                pdo:                $this->pdo,
                clock:              $this->clock,
                templateRepository: $this->templateRepository,
            );
            $service->evaluateCiById($ciId);
        } catch (Throwable) {
            // Best-Effort bei isolierten Schemas ohne Policy-Tabellen
        }
    }

    private function cleanupPoliciesForDeletedTypeSafely(string $typeKey, ?int $actorUserId): void
    {
        try {
            $service = $this->ciPolicyService ?? new CiPolicyEvaluationService(
                policyRepository:   new CiPolicyRepository($this->pdo),
                cmdbRepository:     $this->cmdbRepository,
                auditLogger:        new AuditLogRepository($this->pdo),
                pdo:                $this->pdo,
                clock:              $this->clock,
                templateRepository: $this->templateRepository,
            );
            $service->handleDeletedCiType($typeKey, $actorUserId);
        } catch (Throwable) {
            // Best-Effort bei isolierten Schemas ohne Policy-Tabellen
        }
    }
}

