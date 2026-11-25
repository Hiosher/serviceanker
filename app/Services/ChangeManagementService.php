<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\EventDispatcher;
use App\DTOs\AdvanceChangePhaseDto;
use App\DTOs\CreateChangeRequestDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveBroadcastDto;
use App\DTOs\SaveDeploymentTypeDto;
use App\DTOs\UploadedFileDto;
use App\Enums\BroadcastSeverity;
use App\Enums\BroadcastStatus;
use App\Enums\ChangeCategory;
use App\Enums\ChangeOutcome;
use App\Enums\ChangePhase;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\CiStatus;
use App\Enums\CustomFieldType;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Events\TicketCreatedEvent;
use App\Events\TicketStatusChangedEvent;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ChangeDeploymentType;
use App\Models\ChangeRequestDetail;
use App\Models\Ticket;
use App\Repositories\AuditLogRepository;
use App\Repositories\ChangeManagementRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\StatusPageRepository;
use App\Repositories\TicketRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Zentraler Service für das Enterprise Change Management (Change Enablement, F-018).
 * Kapselt:
 * - Verwaltbare Ausbringungstypen (Deployment Types)
 * - Entweder-Oder-Zielzuordnung (1..n CMDB-Assets ODER Ausbringungstyp)
 * - Change-Arten (Release, Update, Wartung, Notfallpatch inkl. Fast-Track)
 * - Individuelle Change-Vorlagen mit Custom Fields & DAG-Workflows
 * - Termin- und Ressourcen-Konfliktprüfung (Change-Kalender)
 * - Automatische Status-Page-Wartungsfenster (F-009) & CMDB-Wartungsstatus
 * - Post-Implementation Review (PIR)
 */
final readonly class ChangeManagementService
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo,
        private ChangeManagementRepository $changeRepository,
        private TicketRepository $ticketRepository,
        private CmdbRepository $cmdbRepository,
        private AuditLogRepository $auditLogRepository,
        private PriorityMatrixService $priorityMatrix,
        private ServiceCatalogValidator $catalogValidator,
        private ApprovalWorkflowService $approvalWorkflowService,
        private ClockInterface $clock,
        private ?EventDispatcher $eventDispatcher = null,
        private ?AttachmentService $attachmentService = null,
        private ?StatusPageRepository $statusPageRepository = null,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    // =========================================================================
    // 1. Ausbringungstypen (Deployment Types)
    // =========================================================================

    /**
     * @return list<ChangeDeploymentType>
     */
    public function listDeploymentTypes(bool $onlyActive = true): array
    {
        return $this->changeRepository->findAllDeploymentTypes($onlyActive);
    }

    public function getDeploymentTypeById(int $id): ChangeDeploymentType
    {
        $type = $this->changeRepository->findDeploymentTypeById($id);
        if ($type === null) {
            throw new NotFoundException("Ausbringungstyp #{$id} wurde nicht gefunden.");
        }

        return $type;
    }

    public function createDeploymentType(
        SaveDeploymentTypeDto $dto,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): ChangeDeploymentType {
        $slug = $this->normalizeSlug($dto->slug, $dto->name);
        $this->validateDeploymentTypeDto($dto, $slug);

        if ($this->changeRepository->findDeploymentTypeBySlug($slug) !== null) {
            throw new ConflictException("Der technische Schlüssel '{$slug}' ist bereits vergeben.");
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $toInsert = new ChangeDeploymentType(
            id:                   0,
            slug:                 $slug,
            name:                 trim($dto->name),
            description:          $dto->description !== null && trim($dto->description) !== '' ? trim($dto->description) : null,
            icon:                 trim($dto->icon) !== '' ? trim($dto->icon) : 'layers',
            defaultRiskLevel:     $dto->defaultRiskLevel,
            requiresCabByDefault: $dto->requiresCabByDefault,
            sortOrder:            $dto->sortOrder,
            isActive:             $dto->isActive,
            createdAt:            $now,
            updatedAt:            $now,
        );

        $this->pdo->beginTransaction();
        try {
            $newId = $this->changeRepository->insertDeploymentType($toInsert);
            $created = new ChangeDeploymentType(
                id:                   $newId,
                slug:                 $toInsert->slug,
                name:                 $toInsert->name,
                description:          $toInsert->description,
                icon:                 $toInsert->icon,
                defaultRiskLevel:     $toInsert->defaultRiskLevel,
                requiresCabByDefault: $toInsert->requiresCabByDefault,
                sortOrder:            $toInsert->sortOrder,
                isActive:             $toInsert->isActive,
                createdAt:            $now,
                updatedAt:            $now,
            );

            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'change_deployment_type',
                    entityId:    $newId,
                    action:      'created',
                    actorUserId: $actorUserId,
                    oldValues:   null,
                    newValues:   [
                        'slug'                    => $created->slug,
                        'name'                    => $created->name,
                        'default_risk_level'      => $created->defaultRiskLevel->value,
                        'requires_cab_by_default' => $created->requiresCabByDefault,
                        'sort_order'              => $created->sortOrder,
                        'is_active'               => $created->isActive,
                    ],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ),
                $now
            );

            $this->pdo->commit();
            return $created;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function updateDeploymentType(
        int $id,
        SaveDeploymentTypeDto $dto,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): ChangeDeploymentType {
        $existing = $this->getDeploymentTypeById($id);
        $slug = $this->normalizeSlug($dto->slug, $dto->name);
        $this->validateDeploymentTypeDto($dto, $slug);

        $bySlug = $this->changeRepository->findDeploymentTypeBySlug($slug);
        if ($bySlug !== null && $bySlug->id !== $id) {
            throw new ConflictException("Der technische Schlüssel '{$slug}' wird bereits von einem anderen Ausbringungstyp verwendet.");
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $updated = new ChangeDeploymentType(
            id:                   $id,
            slug:                 $slug,
            name:                 trim($dto->name),
            description:          $dto->description !== null && trim($dto->description) !== '' ? trim($dto->description) : null,
            icon:                 trim($dto->icon) !== '' ? trim($dto->icon) : 'layers',
            defaultRiskLevel:     $dto->defaultRiskLevel,
            requiresCabByDefault: $dto->requiresCabByDefault,
            sortOrder:            $dto->sortOrder,
            isActive:             $dto->isActive,
            createdAt:            $existing->createdAt,
            updatedAt:            $now,
        );

        $this->pdo->beginTransaction();
        try {
            $this->changeRepository->updateDeploymentType($updated);

            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'change_deployment_type',
                    entityId:    $id,
                    action:      'updated',
                    actorUserId: $actorUserId,
                    oldValues:   [
                        'slug'                    => $existing->slug,
                        'name'                    => $existing->name,
                        'default_risk_level'      => $existing->defaultRiskLevel->value,
                        'requires_cab_by_default' => $existing->requiresCabByDefault,
                        'sort_order'              => $existing->sortOrder,
                        'is_active'               => $existing->isActive,
                    ],
                    newValues:   [
                        'slug'                    => $updated->slug,
                        'name'                    => $updated->name,
                        'default_risk_level'      => $updated->defaultRiskLevel->value,
                        'requires_cab_by_default' => $updated->requiresCabByDefault,
                        'sort_order'              => $updated->sortOrder,
                        'is_active'               => $updated->isActive,
                    ],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ),
                $now
            );

            $this->pdo->commit();
            return $updated;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function toggleDeploymentType(
        int $id,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): ChangeDeploymentType {
        $existing = $this->getDeploymentTypeById($id);
        $newState = !$existing->isActive;
        $now = $this->clock->now()->setTimezone($this->utc);

        $this->pdo->beginTransaction();
        try {
            $this->changeRepository->toggleDeploymentType($id, $newState, $now);

            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'change_deployment_type',
                    entityId:    $id,
                    action:      'status_changed',
                    actorUserId: $actorUserId,
                    oldValues:   ['is_active' => $existing->isActive],
                    newValues:   ['is_active' => $newState],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ),
                $now
            );

            $this->pdo->commit();
            return $this->getDeploymentTypeById($id);
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // =========================================================================
    // 2. Change Request Erstellung (RfC) inkl. Entweder-Oder & Konfliktprüfung
    // =========================================================================

    /**
     * Erstellt einen neuen Change Request (RfC) atomar mit:
     * - Entweder-Oder-Zielprüfung (1..n CMDB-Assets ODER Ausbringungstyp)
     * - Vorlagen-Validierung (Custom Fields + mehrstufige DAG-Workflows)
     * - Notfallpatch-Fast-Track (Sofortstart in IMPLEMENTING + Eil-Genehmigung)
     * - Termin- und Ressourcen-Konfliktprüfung
     *
     * @return array{
     *     ticket: Ticket,
     *     detail: ChangeRequestDetail,
     *     conflicts: list<array{ticket: Ticket, detail: ChangeRequestDetail, conflict_reason: string}>
     * }
     */
    public function createChangeRequest(CreateChangeRequestDto $dto): array
    {
        [
            'title'                  => $title,
            'description'            => $description,
            'implementationPlan'     => $implementationPlan,
            'rollbackPlan'           => $rollbackPlan,
            'testPlan'               => $testPlan,
            'communicationPlan'      => $communicationPlan,
            'emergencyReason'        => $emergencyReason,
            'cleanCiIds'             => $cleanCiIds,
            'resolvedDeploymentType' => $resolvedDeploymentType,
            'isFastTrack'            => $isFastTrack,
            'catalogItem'            => $catalogItem,
            'validatedCustomFields'  => $validatedCustomFields,
        ] = $this->validateAndPrepareChangeInput($dto);

        $now      = $this->clock->now()->setTimezone($this->utc);
        $priority = $this->priorityMatrix->calculatePriority($dto->impact, $dto->urgency);
        $category = trim($dto->category) !== '' ? trim($dto->category) : ($catalogItem?->category ?? 'Change Enablement');
        $tempNum  = 'TMP-' . bin2hex(random_bytes(8));

        $requiresCabFromTarget = $resolvedDeploymentType !== null && $resolvedDeploymentType->requiresCabByDefault;
        $isPreAuthorizedStandardChange = !$isFastTrack
            && $catalogItem !== null
            && !$catalogItem->requiresApproval
            && $catalogItem->getWorkflowSteps() === []
            && !$requiresCabFromTarget
            && $dto->riskLevel === ChangeRiskLevel::LOW;

        if ($isFastTrack) {
            $initialPhase        = ChangePhase::IMPLEMENTING;
            $initialTicketStatus = TicketStatus::IN_PROGRESS;
            $actualStartAt       = $now;
        } elseif ($isPreAuthorizedStandardChange) {
            $initialPhase        = ChangePhase::SCHEDULED;
            $initialTicketStatus = TicketStatus::ASSIGNED;
            $actualStartAt       = null;
        } else {
            $initialPhase        = ChangePhase::CAB_REVIEW;
            $initialTicketStatus = TicketStatus::NEW;
            $actualStartAt       = null;
        }

        $conflicts = $this->changeRepository->findConflictingChanges(
            startUtc:         $dto->plannedStartAt,
            endUtc:           $dto->plannedEndAt,
            ciIds:            $cleanCiIds,
            deploymentTypeId: $resolvedDeploymentType?->id,
        );

        $storedAttachment = null;
        $this->pdo->beginTransaction();
        try {
            $ticketId = $this->ticketRepository->insertTicket(
                ticketNumber:    $tempNum,
                type:            TicketType::CHANGE,
                catalogItemId:   $catalogItem?->id,
                requesterId:     $dto->requesterId,
                assignedAgentId: $isFastTrack ? $dto->requesterId : null,
                title:           $title,
                description:     $description,
                category:        $category,
                status:          $initialTicketStatus,
                impact:          $dto->impact,
                urgency:         $dto->urgency,
                priority:        $priority,
                customFields:    $validatedCustomFields,
                nowUtc:          $now,
                serviceCenterId: $dto->serviceCenterId > 0 ? $dto->serviceCenterId : ($catalogItem?->defaultServiceCenterId ?? 1),
            );

            $ticketNumber = $this->ticketRepository->nextTicketNumber(TicketType::CHANGE->prefix(), $now);
            $this->ticketRepository->updateTicketNumber($ticketId, $ticketNumber);

            $cleanCiIds = $this->linkChangeTargetAssets(
                ticketId:              $ticketId,
                cleanCiIds:            $cleanCiIds,
                catalogItem:           $catalogItem,
                validatedCustomFields: $validatedCustomFields,
                isFastTrack:           $isFastTrack,
                requiresDowntime:      $dto->requiresDowntime,
            );

            $detailToInsert = new ChangeRequestDetail(
                ticketId:                   $ticketId,
                changeCategory:             $dto->changeCategory,
                targetType:                 $dto->targetType,
                deploymentTypeId:           $resolvedDeploymentType?->id,
                deploymentTypeName:         $resolvedDeploymentType?->name,
                deploymentTypeIcon:         $resolvedDeploymentType?->icon,
                riskLevel:                  $dto->riskLevel,
                changePhase:                $initialPhase,
                isEmergencyFastTrack:       $isFastTrack,
                emergencyJustification:     $isFastTrack ? $emergencyReason : null,
                plannedStartAt:             $dto->plannedStartAt->setTimezone($this->utc),
                plannedEndAt:               $dto->plannedEndAt->setTimezone($this->utc),
                actualStartAt:              $actualStartAt,
                actualEndAt:                null,
                requiresDowntime:           $dto->requiresDowntime,
                estimatedDowntimeMinutes:   $dto->requiresDowntime ? max(0, $dto->estimatedDowntimeMinutes) : 0,
                implementationPlan:         $implementationPlan,
                rollbackPlan:               $rollbackPlan,
                testPlan:                   $testPlan,
                communicationPlan:          $communicationPlan,
                publishMaintenanceWindow:   $dto->publishMaintenanceWindow,
                monitoredServiceId:         $dto->monitoredServiceId,
                monitoredServiceName:       null,
                broadcastId:                null,
                relatedProblemTicketId:     $dto->relatedProblemTicketId,
                relatedProblemTicketNumber: null,
                relatedKnownErrorId:        $dto->relatedKnownErrorId,
                relatedKnownErrorTitle:     null,
                pirSummary:                 null,
                outcome:                    null,
                pirCompletedByUserId:       null,
                pirCompletedByUserName:     null,
                pirCompletedAt:             null,
                createdAt:                  $now,
                updatedAt:                  $now,
            );

            $this->changeRepository->insertChangeDetails($detailToInsert);

            if ($dto->uploadedFile !== null && $this->attachmentService !== null) {
                $fileDto = UploadedFileDto::fromFilesArray($dto->uploadedFile);
                if (!$fileDto->isEmptyUpload()) {
                    $storedAttachment = $this->attachmentService->storeUploadedAttachment(
                        ticketId:         $ticketId,
                        commentId:        null,
                        uploadedByUserId: $dto->requesterId,
                        file:             $fileDto,
                        isInternal:       false,
                    );
                }
            }

            if ($isFastTrack) {
                $this->approvalWorkflowService->initializeEmergencyFastTrackApproval($ticketId);
            } elseif ($isPreAuthorizedStandardChange) {
                if ($dto->publishMaintenanceWindow) {
                    $this->createMaintenanceBroadcastForChange($ticketId, $title, $description, $detailToInsert, $dto->requesterId, $now);
                }
            } else {
                $this->approvalWorkflowService->initializeApprovalsForTicket(
                    ticketId:         $ticketId,
                    type:             TicketType::CHANGE,
                    requiresApproval: true,
                    catalogItem:      $catalogItem,
                    customFields:     $validatedCustomFields ?? [],
                );
            }

            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'ticket',
                    entityId:    $ticketId,
                    action:      $isFastTrack ? 'emergency_change_fast_track_created' : 'change_created',
                    actorUserId: $dto->requesterId,
                    oldValues:   null,
                    newValues:   [
                        'ticket_number'           => $ticketNumber,
                        'title'                   => $title,
                        'change_category'         => $dto->changeCategory->value,
                        'target_type'             => $dto->targetType->value,
                        'affected_ci_ids'         => $cleanCiIds,
                        'deployment_type_id'      => $resolvedDeploymentType?->id,
                        'risk_level'              => $dto->riskLevel->value,
                        'change_phase'            => $initialPhase->value,
                        'is_emergency_fast_track' => $isFastTrack,
                        'emergency_justification' => $isFastTrack ? $emergencyReason : null,
                        'planned_start_at'        => $dto->plannedStartAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
                        'planned_end_at'          => $dto->plannedEndAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
                        'detected_conflicts'      => count($conflicts),
                    ],
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ),
                $now
            );

            $createdTicket = $this->requireTicket($ticketId);
            $createdDetail = $this->requireChangeDetail($ticketId);

            if ($this->eventDispatcher !== null) {
                $this->eventDispatcher->dispatch(new TicketCreatedEvent(
                    ticket:      $createdTicket,
                    actorUserId: $dto->requesterId,
                    occurredAt:  $now,
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ));
            }

            $this->pdo->commit();

            return [
                'ticket'    => $createdTicket,
                'detail'    => $createdDetail,
                'conflicts' => $conflicts,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($storedAttachment !== null && $this->attachmentService !== null) {
                $this->attachmentService->deletePhysicalFile($storedAttachment->storedUuidFilename);
            }
            throw $e;
        }
    }

    /**
     * @return array{
     *     title: string,
     *     description: string,
     *     implementationPlan: string,
     *     rollbackPlan: string,
     *     testPlan: ?string,
     *     communicationPlan: ?string,
     *     emergencyReason: ?string,
     *     cleanCiIds: list<int>,
     *     resolvedDeploymentType: ?ChangeDeploymentType,
     *     isFastTrack: bool,
     *     catalogItem: ?\App\Models\ServiceCatalogItem,
     *     validatedCustomFields: ?array<string, mixed>
     * }
     */
    private function validateAndPrepareChangeInput(CreateChangeRequestDto $dto): array
    {
        $title              = trim($dto->title);
        $description        = trim($dto->description);
        $implementationPlan = trim($dto->implementationPlan);
        $rollbackPlan       = trim($dto->rollbackPlan);
        $testPlan           = $dto->testPlan !== null && trim($dto->testPlan) !== '' ? trim($dto->testPlan) : null;
        $communicationPlan  = $dto->communicationPlan !== null && trim($dto->communicationPlan) !== '' ? trim($dto->communicationPlan) : null;
        $emergencyReason    = $dto->emergencyJustification !== null && trim($dto->emergencyJustification) !== ''
            ? trim($dto->emergencyJustification)
            : null;

        $errors = [];

        if ($this->strLen($title) < 5 || $this->strLen($title) > 255) {
            $errors['title'] = 'Bitte einen aussagekräftigen Titel (5 bis 255 Zeichen) angeben.';
        }
        if ($this->strLen($description) < 10) {
            $errors['description'] = 'Bitte Anlass und Ziel der Änderung beschreiben (mindestens 10 Zeichen).';
        }
        if ($this->strLen($implementationPlan) < 10) {
            $errors['implementation_plan'] = 'Bitte einen nachvollziehbaren Durchführungsplan angeben (mindestens 10 Zeichen).';
        }
        if ($this->strLen($rollbackPlan) < 10) {
            $errors['rollback_plan'] = 'Ein dokumentierter Rückfallplan (Rollback-Plan, mindestens 10 Zeichen) ist für jeden Change verpflichtend.';
        }
        if ($dto->plannedEndAt <= $dto->plannedStartAt) {
            $errors['planned_end_at'] = 'Das geplante Durchführungsende muss zeitlich nach dem geplanten Beginn liegen.';
        }

        $cleanCiIds = [];
        $resolvedDeploymentType = null;

        if ($dto->targetType === ChangeTargetType::CMDB_ASSETS) {
            $candidateIds = array_values(array_unique(array_filter(array_map('intval', $dto->affectedCiIds), static fn(int $id): bool => $id > 0)));
            foreach ($candidateIds as $ciId) {
                $ci = $this->cmdbRepository->findById($ciId);
                if ($ci !== null) {
                    $cleanCiIds[] = $ci->id;
                }
            }
            if ($cleanCiIds === []) {
                $errors['affected_ci_ids'] = 'Bei Zielzuordnung „CMDB-Assets“ muss mindestens ein gültiges Configuration Item (Asset) aus dem Inventar ausgewählt werden.';
            }
        } else {
            if ($dto->deploymentTypeId === null || $dto->deploymentTypeId <= 0) {
                $errors['deployment_type_id'] = 'Bei Zielzuordnung „Ausbringungstyp“ muss ein gültiger Ausbringungstyp ausgewählt werden.';
            } else {
                $resolvedDeploymentType = $this->changeRepository->findDeploymentTypeById($dto->deploymentTypeId);
                if ($resolvedDeploymentType === null || !$resolvedDeploymentType->isActive) {
                    $errors['deployment_type_id'] = 'Der gewählte Ausbringungstyp existiert nicht oder ist deaktiviert.';
                }
            }
        }

        $isFastTrack = $dto->isEmergencyFastTrack && $dto->changeCategory->allowsFastTrack();
        if ($dto->isEmergencyFastTrack && !$dto->changeCategory->allowsFastTrack()) {
            $errors['is_emergency_fast_track'] = 'Das Fast-Track-Notfallverfahren ist ausschließlich für die Change-Art „Notfallpatch“ zulässig.';
        }
        if ($isFastTrack && ($emergencyReason === null || $this->strLen($emergencyReason) < 10)) {
            $errors['emergency_justification'] = 'Für einen Notfallpatch im Fast-Track-Verfahren ist eine ausführliche Notfallbegründung (mindestens 10 Zeichen) zwingend erforderlich.';
        }

        $catalogItem = null;
        $validatedCustomFields = null;
        if ($dto->catalogItemId !== null && $dto->catalogItemId > 0) {
            $catalogItem = $this->ticketRepository->findCatalogItemById($dto->catalogItemId);
            if ($catalogItem === null || !$catalogItem->isActive || $catalogItem->templateType !== TicketType::CHANGE) {
                $errors['catalog_item_id'] = 'Die gewählte Change-Vorlage ist ungültig oder inaktiv.';
            }
        }

        if ($errors !== []) {
            throw new ValidationException(reset($errors), $errors);
        }

        if ($catalogItem !== null && $catalogItem->formSchema !== []) {
            $validatedCustomFields = $this->catalogValidator->validateAndNormalize($catalogItem, $dto->customFields ?? []);
        } elseif ($dto->customFields !== null && $dto->customFields !== []) {
            $validatedCustomFields = $dto->customFields;
        }

        return [
            'title'                  => $title,
            'description'            => $description,
            'implementationPlan'     => $implementationPlan,
            'rollbackPlan'           => $rollbackPlan,
            'testPlan'               => $testPlan,
            'communicationPlan'      => $communicationPlan,
            'emergencyReason'        => $emergencyReason,
            'cleanCiIds'             => $cleanCiIds,
            'resolvedDeploymentType' => $resolvedDeploymentType,
            'isFastTrack'            => $isFastTrack,
            'catalogItem'            => $catalogItem,
            'validatedCustomFields'  => $validatedCustomFields,
        ];
    }

    /**
     * @param list<int> $cleanCiIds
     * @param array<string, mixed>|null $validatedCustomFields
     * @return list<int>
     */
    private function linkChangeTargetAssets(
        int $ticketId,
        array $cleanCiIds,
        ?\App\Models\ServiceCatalogItem $catalogItem,
        ?array $validatedCustomFields,
        bool $isFastTrack,
        bool $requiresDowntime,
    ): array {
        foreach ($cleanCiIds as $ciId) {
            $this->cmdbRepository->linkTicketToAsset($ticketId, $ciId, 'change_target');
        }

        if ($catalogItem !== null && is_array($validatedCustomFields)) {
            foreach ($catalogItem->formSchema as $field) {
                $fieldName = (string) ($field['name'] ?? $field['key'] ?? '');
                $fieldType = (string) ($field['type'] ?? '');
                if ($fieldType === CustomFieldType::CMDB_CI->value && !empty($validatedCustomFields[$fieldName])) {
                    $ciId = (int) $validatedCustomFields[$fieldName];
                    if ($ciId > 0 && !in_array($ciId, $cleanCiIds, true)) {
                        $this->cmdbRepository->linkTicketToAsset($ticketId, $ciId, 'change_target');
                        $cleanCiIds[] = $ciId;
                    }
                }
            }
        }

        if ($isFastTrack && $requiresDowntime && $cleanCiIds !== []) {
            foreach ($cleanCiIds as $ciId) {
                $ci = $this->cmdbRepository->findById($ciId);
                if ($ci !== null && $ci->status === CiStatus::OPERATIONAL) {
                    $this->cmdbRepository->updateStatus($ciId, CiStatus::MAINTENANCE);
                }
            }
        }

        return $cleanCiIds;
    }

    // =========================================================================
    // 3. Phasenübergänge, Durchführung & Post-Implementation Review (PIR)
    // =========================================================================

    public function advanceChangePhase(AdvanceChangePhaseDto $dto): ChangeRequestDetail
    {
        $ticket = $this->requireTicket($dto->ticketId);
        $detail = $this->requireChangeDetail($dto->ticketId);

        $this->assertValidPhaseTransition($detail->changePhase, $dto->targetPhase);

        // Sicherheits-Gate: Durchführung/Abschluss blockieren, falls CAB-Genehmigung abgelehnt oder noch ausstehend ist
        if (in_array($dto->targetPhase, [ChangePhase::SCHEDULED, ChangePhase::IMPLEMENTING, ChangePhase::PIR_REVIEW, ChangePhase::COMPLETED], true)) {
            if ($this->approvalService !== null) {
                if ($this->approvalService->hasRejectedApproval($ticket->id) || $this->approvalService->isWorkflowBlockedOrAborted($ticket->id)) {
                    throw new ValidationException('Dieser Change kann nicht weitergeführt werden, da eine erforderliche Genehmigung abgelehnt oder abgebrochen wurde.');
                }
                if ($detail->changeCategory !== ChangeCategory::STANDARD && !$this->approvalService->isTicketFullyApproved($ticket->id)) {
                    throw new ValidationException('Dieser Change erfordert vor der Einplanung/Durchführung alle ausstehenden CAB- oder Workflow-Freigaben.');
                }
            }
        }

        $now           = $this->clock->now()->setTimezone($this->utc);
        $actualStartAt = $dto->actualStartAt?->setTimezone($this->utc) ?? $detail->actualStartAt;
        $actualEndAt   = $dto->actualEndAt?->setTimezone($this->utc) ?? $detail->actualEndAt;
        $outcome       = $dto->outcome ?? $detail->outcome;
        $pirSummary    = $dto->pirSummary !== null && trim($dto->pirSummary) !== ''
            ? trim($dto->pirSummary)
            : $detail->pirSummary;
        $pirUserId     = $detail->pirCompletedByUserId;
        $pirAt         = $detail->pirCompletedAt;

        if ($dto->targetPhase === ChangePhase::IMPLEMENTING && $actualStartAt === null) {
            $actualStartAt = $now;
        }

        if ($dto->targetPhase === ChangePhase::PIR_REVIEW && $actualEndAt === null) {
            $actualEndAt = $now;
        }

        if ($dto->targetPhase === ChangePhase::COMPLETED) {
            $actualStartAt ??= $now;
            $actualEndAt   ??= $now;

            if ($outcome === null) {
                throw new ValidationException('Für den Abschluss eines Changes muss ein Durchführungsergebnis (Outcome) ausgewählt werden.', [
                    'outcome' => 'Bitte Ergebnis auswählen.',
                ]);
            }
            if ($pirSummary === null || $this->strLen($pirSummary) < 10) {
                throw new ValidationException('Für den Abschluss eines Changes ist ein dokumentierter Abschlussbericht (Post-Implementation Review, mindestens 10 Zeichen) verpflichtend.', [
                    'pir_summary' => 'Abschlussbericht (mindestens 10 Zeichen) erforderlich.',
                ]);
            }
            $pirUserId = $dto->actorUserId;
            $pirAt     = $now;
        }

        if ($dto->targetPhase === ChangePhase::CANCELLED) {
            $outcome ??= ChangeOutcome::CANCELLED;
        }

        $targetTicketStatus = $dto->targetPhase->correspondingTicketStatus();
        $resolvedAt         = $ticket->resolvedAt;
        $closedAt           = $ticket->closedAt;
        $resolutionSummary  = $ticket->resolutionSummary;

        if ($targetTicketStatus === TicketStatus::RESOLVED) {
            $resolvedAt        = $now;
            $resolutionSummary = $pirSummary ?? $resolutionSummary;
        } elseif ($targetTicketStatus === TicketStatus::CLOSED) {
            $resolvedAt        ??= $now;
            $closedAt          = $now;
            $resolutionSummary = $pirSummary ?? 'Change wurde abgebrochen / abgelehnt.';
        }

        $this->pdo->beginTransaction();
        try {
            $updated = $this->ticketRepository->updateStatusWithOptimisticLock(
                ticketId:          $ticket->id,
                newStatus:         $targetTicketStatus,
                resolutionSummary: $resolutionSummary,
                resolvedAtUtc:     $resolvedAt,
                closedAtUtc:       $closedAt,
                expectedVersion:   $dto->expectedVersion,
                nowUtc:            $now,
            );

            if (!$updated) {
                throw new ConflictException(
                    'Bearbeitungskonflikt (HTTP 409): Der Change wurde zwischenzeitlich aktualisiert. Bitte Seite neu laden.'
                );
            }

            $this->changeRepository->updateChangePhaseAndOutcome(
                ticketId:             $ticket->id,
                phase:                $dto->targetPhase,
                actualStartAtUtc:     $actualStartAt,
                actualEndAtUtc:       $actualEndAt,
                outcome:              $outcome,
                pirSummary:           $pirSummary,
                pirCompletedByUserId: $pirUserId,
                pirCompletedAtUtc:    $pirAt,
                nowUtc:               $now,
            );

            // Verknüpfte CMDB-Assets bei Durchführung optional auf MAINTENANCE bzw. zurück auf OPERATIONAL schalten
            if ($detail->targetsCmdbAssets() && $dto->setCiMaintenanceStatus) {
                $linkedAssets = $this->cmdbRepository->findAssetsByTicketId($ticket->id);
                if ($dto->targetPhase === ChangePhase::IMPLEMENTING) {
                    foreach ($linkedAssets as $assetLink) {
                        $ciId = $assetLink->ciId;
                        $ci = $this->cmdbRepository->findById($ciId);
                        if ($ci !== null && $ci->status === CiStatus::OPERATIONAL) {
                            $this->cmdbRepository->updateStatus($ciId, CiStatus::MAINTENANCE);
                        }
                    }
                } elseif (in_array($dto->targetPhase, [ChangePhase::PIR_REVIEW, ChangePhase::COMPLETED, ChangePhase::CANCELLED], true)) {
                    foreach ($linkedAssets as $assetLink) {
                        $ciId = $assetLink->ciId;
                        $ci = $this->cmdbRepository->findById($ciId);
                        if ($ci !== null && $ci->status === CiStatus::MAINTENANCE) {
                            $this->cmdbRepository->updateStatus($ciId, CiStatus::OPERATIONAL);
                        }
                    }
                }
            }

            // Verknüpftes Status-Page-Wartungsfenster bei Abschluss/Abbruch auf RESOLVED setzen
            if (
                $detail->broadcastId !== null
                && $this->statusPageRepository !== null
                && in_array($dto->targetPhase, [ChangePhase::COMPLETED, ChangePhase::CANCELLED], true)
            ) {
                $broadcast = $this->statusPageRepository->findBroadcastById($detail->broadcastId);
                if ($broadcast !== null && $broadcast->status !== BroadcastStatus::RESOLVED) {
                    $this->statusPageRepository->updateBroadcastStatus($broadcast->id, BroadcastStatus::RESOLVED, $now, $now);
                }
            }

            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'ticket',
                    entityId:    $ticket->id,
                    action:      'change_phase_changed',
                    actorUserId: $dto->actorUserId,
                    oldValues:   [
                        'change_phase'  => $detail->changePhase->value,
                        'ticket_status' => $ticket->status->value,
                        'outcome'       => $detail->outcome?->value,
                    ],
                    newValues:   [
                        'change_phase'    => $dto->targetPhase->value,
                        'ticket_status'   => $targetTicketStatus->value,
                        'actual_start_at' => $actualStartAt?->format('Y-m-d H:i:s'),
                        'actual_end_at'   => $actualEndAt?->format('Y-m-d H:i:s'),
                        'outcome'         => $outcome?->value,
                        'pir_summary'     => $pirSummary,
                    ],
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ),
                $now
            );

            $updatedTicket = $this->requireTicket($ticket->id);
            if ($this->eventDispatcher !== null && $ticket->status !== $targetTicketStatus) {
                $this->eventDispatcher->dispatch(new TicketStatusChangedEvent(
                    ticket:         $updatedTicket,
                    previousStatus: $ticket->status,
                    newStatus:      $targetTicketStatus,
                    actorUserId:    $dto->actorUserId,
                    comment:        $pirSummary,
                    occurredAt:     $now,
                    ipAddress:      $dto->ipAddress,
                    userAgent:      $dto->userAgent,
                ));
            }

            $this->pdo->commit();
            return $this->requireChangeDetail($ticket->id);
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // =========================================================================
    // 4. Event-Kopplung mit Genehmigungsworkflow (TicketFullyApproved / Rejected)
    // =========================================================================

    /**
     * Wird aufgerufen, sobald alle Genehmigungsschritte eines Change-Tickets erfolgreich abgeschlossen wurden.
     * Schaltet reguläre Changes von CAB_REVIEW auf SCHEDULED und veröffentlicht ggf. das Wartungsfenster.
     */
    public function onTicketFullyApproved(int $ticketId, int $actorUserId): void
    {
        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null || !$ticket->isChange()) {
            return;
        }

        $detail = $this->changeRepository->findChangeDetailByTicketId($ticketId);
        if ($detail === null) {
            return;
        }

        $now = $this->clock->now()->setTimezone($this->utc);

        // Bei Fast-Track-Notfallpatches befindet sich der Change bereits in IMPLEMENTING/COMPLETED;
        // wir dokumentieren die nachträgliche Genehmigung im Audit-Trail.
        if (in_array($detail->changePhase, [ChangePhase::SUBMITTED, ChangePhase::CAB_REVIEW], true)) {
            $this->changeRepository->updateChangePhaseAndOutcome(
                ticketId:             $ticketId,
                phase:                ChangePhase::SCHEDULED,
                actualStartAtUtc:     $detail->actualStartAt,
                actualEndAtUtc:       $detail->actualEndAt,
                outcome:              $detail->outcome,
                pirSummary:           $detail->pirSummary,
                pirCompletedByUserId: $detail->pirCompletedByUserId,
                pirCompletedAtUtc:    $detail->pirCompletedAt,
                nowUtc:               $now,
            );

            $this->ticketRepository->updateStatusWithOptimisticLock(
                ticketId:          $ticket->id,
                newStatus:         TicketStatus::ASSIGNED,
                resolutionSummary: $ticket->resolutionSummary,
                resolvedAtUtc:     $ticket->resolvedAt,
                closedAtUtc:       $ticket->closedAt,
                expectedVersion:   $ticket->version,
                nowUtc:            $now,
            );
        }

        if ($detail->publishMaintenanceWindow && $detail->broadcastId === null) {
            $this->createMaintenanceBroadcastForChange(
                ticketId:    $ticketId,
                title:       $ticket->title,
                description: $ticket->description,
                detail:      $detail,
                actorUserId: $actorUserId,
                now:         $now,
            );
        }
    }

    /**
     * Wird aufgerufen, wenn ein Genehmigungsschritt eines Change-Tickets abgelehnt wurde.
     */
    public function onTicketApprovalRejected(int $ticketId, int $actorUserId, string $reason = ''): void
    {
        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null || !$ticket->isChange()) {
            return;
        }

        $detail = $this->changeRepository->findChangeDetailByTicketId($ticketId);
        if ($detail === null) {
            return;
        }

        $now = $this->clock->now()->setTimezone($this->utc);

        $ownTx = !$this->pdo->inTransaction();
        if ($ownTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->changeRepository->updateChangePhaseAndOutcome(
                ticketId:             $ticketId,
                phase:                ChangePhase::REJECTED,
                actualStartAtUtc:     $detail->actualStartAt,
                actualEndAtUtc:       $detail->actualEndAt,
                outcome:              ChangeOutcome::CANCELLED,
                pirSummary:           $reason !== '' ? 'Freigabe abgelehnt: ' . $reason : $detail->pirSummary,
                pirCompletedByUserId: $actorUserId,
                pirCompletedAtUtc:    $now,
                nowUtc:               $now,
            );

            if ($ticket->status !== TicketStatus::CLOSED) {
                $this->ticketRepository->updateStatusWithOptimisticLock(
                    ticketId:          $ticket->id,
                    newStatus:         TicketStatus::CLOSED,
                    resolutionSummary: $reason !== '' ? 'Change abgelehnt: ' . $reason : 'Change-Freigabe abgelehnt.',
                    resolvedAtUtc:     $ticket->resolvedAt ?? $now,
                    closedAtUtc:       $now,
                    expectedVersion:   $ticket->version,
                    nowUtc:            $now,
                );
            }

            if ($ownTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // =========================================================================
    // 5. Abfragen für Change-Übersicht, Kalender & Konflikt-API
    // =========================================================================

    public function getChangeDetailForTicket(int $ticketId): ?ChangeRequestDetail
    {
        return $this->changeRepository->findChangeDetailByTicketId($ticketId);
    }

    /**
     * @return list<array{ticket: Ticket, detail: ChangeRequestDetail, asset_names: list<string>}>
     */
    public function listChanges(
        ?ChangeCategory $category = null,
        ?ChangePhase $phase = null,
        ?ChangeRiskLevel $riskLevel = null,
        ?ChangeTargetType $targetType = null,
        ?string $searchQuery = null,
        int $limit = 100
    ): array {
        return $this->changeRepository->findChangesByFilter(
            category:    $category,
            phase:       $phase,
            riskLevel:   $riskLevel,
            targetType:  $targetType,
            searchQuery: $searchQuery,
            limit:       $limit,
        );
    }

    /**
     * @return array{
     *     upcoming_scheduled: int,
     *     pending_cab_review: int,
     *     currently_implementing: int,
     *     emergency_patches_30d: int
     * }
     */
    public function getKpis(): array
    {
        return $this->changeRepository->getChangeKpis($this->clock->now()->setTimezone($this->utc));
    }

    /**
     * Lädt alle Changes für den Kalender inkl. automatischer Konfliktmarkierung untereinander.
     *
     * @return list<array{
     *     ticket: Ticket,
     *     detail: ChangeRequestDetail,
     *     asset_names: list<string>,
     *     asset_ids: list<int>,
     *     conflicts_with: list<string>
     * }>
     */
    public function getCalendarEntries(
        DateTimeImmutable $fromUtc,
        DateTimeImmutable $toUtc,
        ?ChangeCategory $category = null,
        ?ChangePhase $phase = null
    ): array {
        $entries = $this->changeRepository->findChangesForCalendar($fromUtc, $toUtc, $category, $phase);
        $count = count($entries);

        $enriched = [];
        for ($i = 0; $i < $count; $i++) {
            $a = $entries[$i];
            $conflictsWith = [];

            if ($a['detail']->changePhase->isActiveForConflict()) {
                for ($j = 0; $j < $count; $j++) {
                    if ($i === $j) {
                        continue;
                    }
                    $b = $entries[$j];
                    if (!$b['detail']->changePhase->isActiveForConflict()) {
                        continue;
                    }

                    // Zeitliche Überlappung
                    $overlapsTime = $a['detail']->plannedStartAt < $b['detail']->plannedEndAt
                        && $a['detail']->plannedEndAt > $b['detail']->plannedStartAt;
                    if (!$overlapsTime) {
                        continue;
                    }

                    // Fachliche Überlappung: gleiches Asset oder gleicher Ausbringungstyp
                    $sameDeployment = $a['detail']->targetsDeploymentType()
                        && $b['detail']->targetsDeploymentType()
                        && $a['detail']->deploymentTypeId !== null
                        && $a['detail']->deploymentTypeId === $b['detail']->deploymentTypeId;

                    $sharedAssets = array_intersect($a['asset_ids'], $b['asset_ids']);
                    if ($sameDeployment || $sharedAssets !== []) {
                        $conflictsWith[] = $b['ticket']->ticketNumber;
                    }
                }
            }

            $enriched[] = [
                'ticket'         => $a['ticket'],
                'detail'         => $a['detail'],
                'asset_names'    => $a['asset_names'],
                'asset_ids'      => $a['asset_ids'],
                'conflicts_with' => array_values(array_unique($conflictsWith)),
            ];
        }

        return $enriched;
    }

    /**
     * @param list<int> $ciIds
     * @return list<array{ticket: Ticket, detail: ChangeRequestDetail, conflict_reason: string}>
     */
    public function detectConflicts(
        DateTimeImmutable $startUtc,
        DateTimeImmutable $endUtc,
        array $ciIds,
        ?int $deploymentTypeId,
        ?int $excludeTicketId = null
    ): array {
        if ($endUtc <= $startUtc) {
            return [];
        }

        return $this->changeRepository->findConflictingChanges(
            startUtc:         $startUtc,
            endUtc:           $endUtc,
            ciIds:            $ciIds,
            deploymentTypeId: $deploymentTypeId,
            excludeTicketId:  $excludeTicketId,
        );
    }

    // =========================================================================
    // Private Hilfsmethoden
    // =========================================================================

    private function createMaintenanceBroadcastForChange(
        int $ticketId,
        string $title,
        string $description,
        ChangeRequestDetail $detail,
        int $actorUserId,
        DateTimeImmutable $now,
    ): void {
        if ($this->statusPageRepository === null) {
            return;
        }

        $broadcastDto = new SaveBroadcastDto(
            id:                 null,
            serviceId:          $detail->monitoredServiceId,
            title:              'Geplante Wartung: ' . $title,
            message:            $detail->communicationPlan !== null && trim($detail->communicationPlan) !== ''
                ? $detail->communicationPlan
                : $description,
            severity:           $detail->requiresDowntime ? BroadcastSeverity::WARNING : BroadcastSeverity::INFO,
            status:             BroadcastStatus::SCHEDULED,
            startTime:          $detail->plannedStartAt,
            endTime:            $detail->plannedEndAt,
            pauseSla:           $detail->requiresDowntime,
            showBannerInPortal: true,
            userId:             $actorUserId,
        );

        $broadcastId = $this->statusPageRepository->insertBroadcast($broadcastDto, $now);
        $this->statusPageRepository->linkTicket($broadcastId, $ticketId, $now);
        $this->changeRepository->updateBroadcastId($ticketId, $broadcastId, $now);
    }

    private function assertValidPhaseTransition(ChangePhase $from, ChangePhase $to): void
    {
        if ($from === $to) {
            return;
        }

        $allowed = match ($from) {
            ChangePhase::SUBMITTED, ChangePhase::CAB_REVIEW => [
                ChangePhase::SCHEDULED,
                ChangePhase::IMPLEMENTING,
                ChangePhase::REJECTED,
                ChangePhase::CANCELLED,
            ],
            ChangePhase::SCHEDULED => [
                ChangePhase::IMPLEMENTING,
                ChangePhase::CANCELLED,
            ],
            ChangePhase::IMPLEMENTING => [
                ChangePhase::PIR_REVIEW,
                ChangePhase::COMPLETED,
                ChangePhase::CANCELLED,
            ],
            ChangePhase::PIR_REVIEW => [
                ChangePhase::COMPLETED,
            ],
            ChangePhase::COMPLETED, ChangePhase::REJECTED, ChangePhase::CANCELLED => [],
        };

        if (!in_array($to, $allowed, true)) {
            throw new ValidationException(sprintf(
                'Ungültiger Phasenübergang von „%s“ nach „%s“.',
                $from->label(),
                $to->label()
            ));
        }
    }

    private function validateDeploymentTypeDto(SaveDeploymentTypeDto $dto, string $slug): void
    {
        $errors = [];
        $nameLen = $this->strLen(trim($dto->name));
        if ($nameLen < 2 || $nameLen > 120) {
            $errors['name'] = 'Der Name des Ausbringungstyps muss zwischen 2 und 120 Zeichen lang sein.';
        }
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
            $errors['slug'] = 'Der technische Schlüssel darf nur Kleinbuchstaben, Ziffern und Bindestriche enthalten.';
        }

        if ($errors !== []) {
            throw new ValidationException(reset($errors), $errors);
        }
    }

    private function normalizeSlug(string $slug, string $fallbackName): string
    {
        $raw = trim($slug) !== '' ? trim($slug) : trim($fallbackName);
        $lower = function_exists('mb_strtolower') ? mb_strtolower($raw, 'UTF-8') : strtolower($raw);
        $lower = str_replace(
            ['ä', 'ö', 'ü', 'ß', 'Ä', 'Ö', 'Ü'],
            ['ae', 'oe', 'ue', 'ss', 'ae', 'oe', 'ue'],
            $lower
        );
        $clean = preg_replace('/[^a-z0-9]+/', '-', $lower);
        $clean = trim((string) $clean, '-');

        return $clean !== '' ? $clean : 'deployment-' . time();
    }

    private function requireTicket(int $ticketId): Ticket
    {
        $ticket = $this->ticketRepository->findById($ticketId);
        if ($ticket === null) {
            throw new NotFoundException("Ticket #{$ticketId} wurde nicht gefunden.");
        }
        return $ticket;
    }

    private function requireChangeDetail(int $ticketId): ChangeRequestDetail
    {
        $detail = $this->changeRepository->findChangeDetailByTicketId($ticketId);
        if ($detail === null) {
            throw new NotFoundException("Change-Details für Ticket #{$ticketId} wurden nicht gefunden.");
        }
        return $detail;
    }

    private function strLen(string $str): int
    {
        return function_exists('mb_strlen') ? mb_strlen($str) : strlen($str);
    }
}
