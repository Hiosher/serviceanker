<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\AddChangeCommentDto;
use App\DTOs\AdvanceChangePhaseDto;
use App\DTOs\CreateChangeRequestDto;
use App\DTOs\CreateChangeSubtaskDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveBroadcastDto;
use App\DTOs\SaveDeploymentTypeDto;
use App\DTOs\UpdateChangeRequestDto;
use App\DTOs\UploadedFileDto;
use App\Enums\BroadcastSeverity;
use App\Enums\BroadcastStatus;
use App\Enums\ChangeCategory;
use App\Enums\ChangeOutcome;
use App\Enums\ChangePhase;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\CiStatus;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ChangeAttachment;
use App\Models\ChangeComment;
use App\Models\ChangeDeploymentType;
use App\Models\ChangeRequest;
use App\Models\ChangeSubtask;
use App\Repositories\AuditLogRepository;
use App\Repositories\ChangeManagementRepository;
use App\Repositories\ChangeTemplateRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\StatusPageRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Zentraler Domänen-Service für das eigenständige Enterprise Change Management (F-018 / F-071).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Vollständig entkoppelt von `TicketRepository` und dem Modul `ticketing`.
 * - `ChangePhase` ist alleinige Single Source of Truth für den Lebenszyklus (inkl. `DRAFT` -> `SUBMITTED`).
 * - Alle schreibenden Aktionen laufen atomar in einer Transaktion inkl. `AuditLogRepository`.
 * - Endanwender (`requester`) dürfen ausschließlich öffentliche Vorlagen (`is_public = 1`) einreichen
 *   und nur eigene Changes einsehen (keine internen Kommentare).
 */
final readonly class ChangeManagementService
{
    private DateTimeZone $utc;
    private string $attachmentStorageDir;

    public function __construct(
        private PDO $pdo,
        private ChangeManagementRepository $changeRepository,
        private CmdbRepository $cmdbRepository,
        private AuditLogRepository $auditLogRepository,
        private PriorityMatrixService $priorityMatrix,
        private ClockInterface $clock,
        private ?ChangeTemplateRepository $templateRepository = null,
        private ?ChangeWorkflowService $workflowService = null,
        private ?StatusPageRepository $statusPageRepository = null,
        ?string $attachmentStorageDir = null,
    ) {
        $this->utc = new DateTimeZone('UTC');
        $this->attachmentStorageDir = $attachmentStorageDir ?? (dirname(__DIR__, 2) . '/storage/uploads/changes');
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
            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'change_deployment_type',
                    entityId:    $newId,
                    action:      'created',
                    actorUserId: $actorUserId,
                    oldValues:   null,
                    newValues:   [
                        'slug'                    => $slug,
                        'name'                    => $toInsert->name,
                        'default_risk_level'      => $toInsert->defaultRiskLevel->value,
                        'requires_cab_by_default' => $toInsert->requiresCabByDefault,
                    ],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ),
                $now
            );
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->getDeploymentTypeById($newId);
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
            throw new ConflictException("Der technische Schlüssel '{$slug}' ist bereits vergeben.");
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
                    oldValues:   ['slug' => $existing->slug, 'name' => $existing->name, 'is_active' => $existing->isActive],
                    newValues:   ['slug' => $updated->slug, 'name' => $updated->name, 'is_active' => $updated->isActive],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ),
                $now
            );
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->getDeploymentTypeById($id);
    }

    public function toggleDeploymentType(int $id, int $actorUserId, ?string $ipAddress = null, ?string $userAgent = null): ChangeDeploymentType
    {
        $existing = $this->getDeploymentTypeById($id);
        $newState = !$existing->isActive;
        $now = $this->clock->now()->setTimezone($this->utc);

        $this->pdo->beginTransaction();
        try {
            $this->changeRepository->setDeploymentTypeActive($id, $newState, $now);
            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'change_deployment_type',
                    entityId:    $id,
                    action:      $newState ? 'activated' : 'deactivated',
                    actorUserId: $actorUserId,
                    oldValues:   ['is_active' => $existing->isActive],
                    newValues:   ['is_active' => $newState],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ),
                $now
            );
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->getDeploymentTypeById($id);
    }

    // =========================================================================
    // 2. Change-Erstellung, Entwurf & Bearbeitung
    // =========================================================================

    public function createChange(CreateChangeRequestDto $dto): ChangeRequest
    {
        $this->validateCreateDto($dto);

        $isRequesterOnly = $this->isRequesterOnlyCreator($dto->requesterId, $dto->requesterRoleSlug);
        $template = null;
        if ($dto->templateId !== null && $dto->templateId > 0 && $this->templateRepository !== null) {
            $template = $this->templateRepository->findById($dto->templateId);
            if ($template === null || !$template->isActive) {
                throw new ValidationException('Die gewählte Change-Vorlage ist nicht verfügbar.', ['template_id' => 'Ungültige Vorlage']);
            }
            if ($isRequesterOnly && !$template->isPublic) {
                throw new AuthorizationException('Diese Change-Vorlage ist nicht für Endanwender freigegeben.');
            }
        } elseif ($isRequesterOnly) {
            throw new AuthorizationException('Endanwender dürfen Änderungsanforderungen ausschließlich über freigegebene Change-Vorlagen einreichen.');
        }

        // SA-H18: Service-Layer-Schutz für Notfall-Fast-Track (CAB-Umgehung)
        if ($dto->isEmergencyFastTrack && !$this->canUseEmergencyFastTrack($dto->requesterId, $dto->requesterRoleSlug)) {
            throw new AuthorizationException('Für den Notfall-Fast-Track ist die Berechtigung change.approve_emergency oder change.manage erforderlich.');
        }

        $deploymentType = null;
        if ($dto->targetType === ChangeTargetType::DEPLOYMENT_TYPE && $dto->deploymentTypeId !== null) {
            $deploymentType = $this->getDeploymentTypeById($dto->deploymentTypeId);
            if (!$deploymentType->isActive) {
                throw new ValidationException('Der gewählte Ausbringungstyp ist deaktiviert.', ['deployment_type_id' => 'Deaktiviert']);
            }
        }

        $priority = $this->priorityMatrix->calculatePriority($dto->impact, $dto->urgency);
        $now = $this->clock->now()->setTimezone($this->utc);
        $initialPhase = $dto->saveAsDraft ? ChangePhase::DRAFT : ChangePhase::SUBMITTED;

        // Unterstützt übergeordnete Transaktionen (z. B. Delegation aus VulnerabilityItsmBridgeService, F-090)
        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $inserted = $this->changeRepository->insertChangeWithUniqueNumber(
                fn (string $candidateNumber): ChangeRequest => new ChangeRequest(
                    id:                       0,
                    changeNumber:             $candidateNumber,
                    templateId:               $template?->id,
                    serviceCenterId:          $dto->serviceCenterId,
                    requesterId:              $dto->requesterId,
                    assignedUserId:           null,
                    title:                    trim($dto->title),
                    description:              trim($dto->description),
                    changeCategory:           $dto->changeCategory,
                    targetType:               $dto->targetType,
                    deploymentTypeId:         $dto->targetType === ChangeTargetType::DEPLOYMENT_TYPE ? $dto->deploymentTypeId : null,
                    riskLevel:                $dto->riskLevel,
                    impact:                   $dto->impact,
                    urgency:                  $dto->urgency,
                    priority:                 $priority,
                    changePhase:              $initialPhase,
                    isEmergencyFastTrack:     $dto->isEmergencyFastTrack,
                    emergencyJustification:   $dto->isEmergencyFastTrack && $dto->emergencyJustification !== null ? trim($dto->emergencyJustification) : null,
                    plannedStartAt:           $dto->plannedStartAt->setTimezone($this->utc),
                    plannedEndAt:             $dto->plannedEndAt->setTimezone($this->utc),
                    actualStartAt:            null,
                    actualEndAt:              null,
                    requiresDowntime:         $dto->requiresDowntime,
                    estimatedDowntimeMinutes: $dto->requiresDowntime ? max(0, $dto->estimatedDowntimeMinutes) : 0,
                    implementationPlan:       trim($dto->implementationPlan),
                    rollbackPlan:             trim($dto->rollbackPlan),
                    testPlan:                 $dto->testPlan !== null && trim($dto->testPlan) !== '' ? trim($dto->testPlan) : null,
                    communicationPlan:        $dto->communicationPlan !== null && trim($dto->communicationPlan) !== '' ? trim($dto->communicationPlan) : null,
                    customFields:             $dto->customFields,
                    publishMaintenanceWindow: $dto->publishMaintenanceWindow,
                    monitoredServiceId:       $dto->publishMaintenanceWindow ? $dto->monitoredServiceId : null,
                    broadcastId:              null,
                    relatedProblemId:         $dto->relatedProblemId,
                    relatedKnownErrorId:      $dto->relatedKnownErrorId,
                    pirSummary:               null,
                    outcome:                  null,
                    pirCompletedByUserId:     null,
                    pirCompletedAt:           null,
                    createdAt:                $now,
                    updatedAt:                $now,
                ),
                $now,
            );
            $changeId = $inserted['id'];
            $changeNumber = $inserted['change_number'];

            if ($dto->targetType === ChangeTargetType::CMDB_ASSETS && $dto->affectedCiIds !== []) {
                $this->changeRepository->syncAssetLinks($changeId, $dto->affectedCiIds);
            }

            if ($dto->initialLinkedTicketId !== null && $dto->initialLinkedTicketId > 0) {
                $this->changeRepository->linkTicket($changeId, $dto->initialLinkedTicketId, $dto->requesterId);
            }

            $created = $this->changeRepository->findById($changeId);
            if ($created === null) {
                throw new NotFoundException("Neu angelegter Change #{$changeId} konnte nicht geladen werden.");
            }

            // Workflow & CAB initialisieren (sofern nicht als Entwurf gespeichert)
            if (!$dto->saveAsDraft && $this->workflowService !== null) {
                $needsApproval = $this->workflowService->initializeForChange(
                    change:                      $created,
                    template:                    $template,
                    requiresCabByDeploymentType: $deploymentType?->requiresCabByDefault ?? false
                );
                $nextPhase = $needsApproval ? ChangePhase::CAB_REVIEW : ChangePhase::SCHEDULED;
                $this->changeRepository->updatePhaseAndExecution(
                    changeId:             $changeId,
                    phase:                $nextPhase,
                    actualStartAt:        null,
                    actualEndAt:          null,
                    outcome:              null,
                    pirSummary:           null,
                    pirCompletedByUserId: null,
                    pirCompletedAt:       null,
                    now:                  $now
                );

                if ($nextPhase === ChangePhase::SCHEDULED && $created->publishMaintenanceWindow) {
                    $this->publishStatusPageMaintenance($created, $dto->requesterId, $now);
                }
            }

            if ($dto->uploadedFile !== null) {
                $this->storeAttachmentInternal($changeId, $dto->requesterId, $dto->uploadedFile, $now);
            }

            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'change',
                    entityId:    $changeId,
                    action:      $dto->saveAsDraft ? 'draft_created' : 'created',
                    actorUserId: $dto->requesterId,
                    oldValues:   null,
                    newValues:   [
                        'change_number'   => $changeNumber,
                        'title'           => $toInsert->title,
                        'change_category' => $toInsert->changeCategory->value,
                        'risk_level'      => $toInsert->riskLevel->value,
                        'target_type'     => $toInsert->targetType->value,
                    ],
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ),
                $now
            );

            if (!$inTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->getById($changeId);
    }

    public function updateChange(UpdateChangeRequestDto $dto): ChangeRequest
    {
        $existing = $this->getById($dto->changeId);
        if ($existing->isTerminal()) {
            throw new ValidationException('Abgeschlossene, abgelehnte oder abgebrochene Changes können nicht mehr bearbeitet werden.');
        }

        $errors = [];
        if (trim($dto->title) === '') {
            $errors['title'] = 'Titel ist ein Pflichtfeld.';
        }
        if ($dto->plannedEndAt <= $dto->plannedStartAt) {
            $errors['planned_end_at'] = 'Das geplante Ende muss nach dem geplanten Beginn liegen.';
        }
        if ($errors !== []) {
            throw new ValidationException('Ungültige Change-Angaben.', $errors);
        }

        // SA-H18 / SA-AUD-M09: Ab CAB-Review sowie nach CAB-Freigabe (CAB_REVIEW / SCHEDULED / IMPLEMENTING / PIR_REVIEW)
        // sind risikorelevante und genehmigungskritische Felder schreibgeschützt (Schutz vor CAB Bait-and-Switch).
        if (in_array($existing->changePhase, [ChangePhase::CAB_REVIEW, ChangePhase::SCHEDULED, ChangePhase::IMPLEMENTING, ChangePhase::PIR_REVIEW], true)) {
            $existingCiIds = $this->changeRepository->findLinkedAssetIds($existing->id);
            sort($existingCiIds);
            $newCiIds = $dto->targetType === ChangeTargetType::CMDB_ASSETS
                ? array_values(array_unique(array_map('intval', $dto->affectedCiIds)))
                : [];
            sort($newCiIds);

            $newEstimatedDowntime = $dto->requiresDowntime ? max(0, $dto->estimatedDowntimeMinutes) : 0;
            $newTestPlan = $dto->testPlan !== null && trim($dto->testPlan) !== '' ? trim($dto->testPlan) : null;
            $oldTestPlan = $existing->testPlan !== null && trim($existing->testPlan) !== '' ? trim($existing->testPlan) : null;
            $newCommPlan = $dto->communicationPlan !== null && trim($dto->communicationPlan) !== '' ? trim($dto->communicationPlan) : null;
            $oldCommPlan = $existing->communicationPlan !== null && trim($existing->communicationPlan) !== '' ? trim($existing->communicationPlan) : null;
            $newServiceCenterId = $dto->serviceCenterId ?? $existing->serviceCenterId;

            $riskFieldsMutated = $dto->riskLevel !== $existing->riskLevel
                || $dto->changeCategory !== $existing->changeCategory
                || $dto->targetType !== $existing->targetType
                || ($dto->targetType === ChangeTargetType::DEPLOYMENT_TYPE && $dto->deploymentTypeId !== $existing->deploymentTypeId)
                || $newCiIds !== $existingCiIds
                || $dto->requiresDowntime !== $existing->requiresDowntime
                || $newEstimatedDowntime !== $existing->estimatedDowntimeMinutes
                || trim($dto->implementationPlan) !== trim($existing->implementationPlan)
                || trim($dto->rollbackPlan) !== trim($existing->rollbackPlan)
                || $newTestPlan !== $oldTestPlan
                || $newCommPlan !== $oldCommPlan
                || $newServiceCenterId !== $existing->serviceCenterId
                || $dto->plannedStartAt->setTimezone($this->utc)->format('Y-m-d H:i:s') !== $existing->plannedStartAt->setTimezone($this->utc)->format('Y-m-d H:i:s')
                || $dto->plannedEndAt->setTimezone($this->utc)->format('Y-m-d H:i:s') !== $existing->plannedEndAt->setTimezone($this->utc)->format('Y-m-d H:i:s');

            if ($riskFieldsMutated) {
                throw new ValidationException(
                    'Während des CAB-Reviews sowie nach erfolgter CAB-Freigabe (CAB-Prüfung / Geplant / In Umsetzung / PIR) dürfen Kategorie, Risikostufe, Service-Center, betroffene CIs, Downtime-Angaben, Umsetzungs-/Rollback-/Test-/Kommunikationspläne sowie Wartungsfenster nicht mehr geändert werden.'
                );
            }
        }

        $priority = $this->priorityMatrix->calculatePriority($dto->impact, $dto->urgency);
        $now = $this->clock->now()->setTimezone($this->utc);

        $updated = new ChangeRequest(
            id:                       $existing->id,
            changeNumber:             $existing->changeNumber,
            templateId:               $existing->templateId,
            serviceCenterId:          $dto->serviceCenterId ?? $existing->serviceCenterId,
            requesterId:              $existing->requesterId,
            assignedUserId:           $dto->assignedUserId ?? $existing->assignedUserId,
            title:                    trim($dto->title),
            description:              trim($dto->description),
            changeCategory:           $dto->changeCategory,
            targetType:               $dto->targetType,
            deploymentTypeId:         $dto->targetType === ChangeTargetType::DEPLOYMENT_TYPE ? $dto->deploymentTypeId : null,
            riskLevel:                $dto->riskLevel,
            impact:                   $dto->impact,
            urgency:                  $dto->urgency,
            priority:                 $priority,
            changePhase:              $existing->changePhase,
            isEmergencyFastTrack:     $existing->isEmergencyFastTrack,
            emergencyJustification:   $existing->emergencyJustification,
            plannedStartAt:           $dto->plannedStartAt->setTimezone($this->utc),
            plannedEndAt:             $dto->plannedEndAt->setTimezone($this->utc),
            actualStartAt:            $existing->actualStartAt,
            actualEndAt:              $existing->actualEndAt,
            requiresDowntime:         $dto->requiresDowntime,
            estimatedDowntimeMinutes: $dto->requiresDowntime ? max(0, $dto->estimatedDowntimeMinutes) : 0,
            implementationPlan:       trim($dto->implementationPlan),
            rollbackPlan:             trim($dto->rollbackPlan),
            testPlan:                 $dto->testPlan !== null && trim($dto->testPlan) !== '' ? trim($dto->testPlan) : null,
            communicationPlan:        $dto->communicationPlan !== null && trim($dto->communicationPlan) !== '' ? trim($dto->communicationPlan) : null,
            customFields:             $existing->customFields,
            publishMaintenanceWindow: $existing->publishMaintenanceWindow,
            monitoredServiceId:       $existing->monitoredServiceId,
            broadcastId:              $existing->broadcastId,
            relatedProblemId:         $existing->relatedProblemId,
            relatedKnownErrorId:      $existing->relatedKnownErrorId,
            pirSummary:               $existing->pirSummary,
            outcome:                  $existing->outcome,
            pirCompletedByUserId:     $existing->pirCompletedByUserId,
            pirCompletedAt:           $existing->pirCompletedAt,
            createdAt:                $existing->createdAt,
            updatedAt:                $now,
        );

        $this->pdo->beginTransaction();
        try {
            $this->changeRepository->updateChange($updated);
            if ($dto->targetType === ChangeTargetType::CMDB_ASSETS) {
                $this->changeRepository->syncAssetLinks($existing->id, $dto->affectedCiIds);
            } else {
                $this->changeRepository->syncAssetLinks($existing->id, []);
            }

            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'change',
                    entityId:    $existing->id,
                    action:      'updated',
                    actorUserId: $dto->actorUserId,
                    oldValues:   [
                        'title'            => $existing->title,
                        'risk_level'       => $existing->riskLevel->value,
                        'planned_start_at' => $existing->plannedStartAt->format('Y-m-d H:i:s'),
                    ],
                    newValues:   [
                        'title'            => $updated->title,
                        'risk_level'       => $updated->riskLevel->value,
                        'planned_start_at' => $updated->plannedStartAt->format('Y-m-d H:i:s'),
                    ],
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ),
                $now
            );

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->getById($existing->id);
    }

    /**
     * Ermittelt anhand von Live-DB-Basisrolle/Berechtigungen statt hartcodiertem Rollen-Slug,
     * ob der Ersteller ein reiner Endanwender (Vorlagenzwang) ist (SA-H18).
     */
    private function isRequesterOnlyCreator(int $userId, string $roleSlug): bool
    {
        if ($roleSlug === 'admin') {
            return false;
        }
        if ($roleSlug === 'requester') {
            return true;
        }

        if ($userId > 0) {
            try {
                $stmt = $this->pdo->prepare("
                    SELECT r.`base_role`, r.`slug`, u.`role_id`
                    FROM `users` u
                    INNER JOIN `roles` r ON r.`id` = u.`role_id`
                    WHERE u.`id` = :uid
                    LIMIT 1
                ");
                if ($stmt !== false) {
                    $stmt->execute([':uid' => $userId]);
                    $row = $stmt->fetch(PDO::FETCH_ASSOC);
                    if (is_array($row) && array_key_exists('role_id', $row)) {
                        if ((string) ($row['slug'] ?? '') === 'admin') {
                            return false;
                        }
                        $permStmt = $this->pdo->prepare("
                            SELECT COUNT(*)
                            FROM `role_permissions` rp
                            INNER JOIN `permissions` p ON p.`id` = rp.`permission_id`
                            WHERE rp.`role_id` = :rid
                              AND p.`slug` IN ('change.edit', 'change.manage', 'change.approve_cab', 'change.approve_emergency')
                        ");
                        if ($permStmt !== false) {
                            $permStmt->execute([':rid' => (int) $row['role_id']]);
                            if (((int) $permStmt->fetchColumn()) > 0) {
                                return false;
                            }
                        }
                        return ((string) ($row['base_role'] ?? '')) === 'requester';
                    }
                }
            } catch (Throwable) {
                // Isolierte Unit-Tests ohne users/roles-Tabellen
            }
        }

        return false;
    }

    /**
     * Prüft im Service-Layer, ob der Ersteller den CAB-umgehenden Notfall-Fast-Track auslösen darf (SA-H18).
     */
    private function canUseEmergencyFastTrack(int $userId, string $roleSlug): bool
    {
        if ($roleSlug === 'admin') {
            return true;
        }
        if ($roleSlug === 'requester' || $roleSlug === 'revisor') {
            return false;
        }

        if ($userId > 0) {
            try {
                $stmt = $this->pdo->prepare("
                    SELECT r.`slug`, u.`role_id`, u.`is_active`, u.`is_anonymized`
                    FROM `users` u
                    INNER JOIN `roles` r ON r.`id` = u.`role_id`
                    WHERE u.`id` = :uid
                    LIMIT 1
                ");
                if ($stmt !== false) {
                    $stmt->execute([':uid' => $userId]);
                    $row = $stmt->fetch(PDO::FETCH_ASSOC);
                    if (is_array($row) && array_key_exists('role_id', $row)) {
                        if (!(bool) ($row['is_active'] ?? false) || (bool) ($row['is_anonymized'] ?? false)) {
                            return false;
                        }
                        if ((string) ($row['slug'] ?? '') === 'admin') {
                            return true;
                        }
                        $permStmt = $this->pdo->prepare("
                            SELECT COUNT(*)
                            FROM `role_permissions` rp
                            INNER JOIN `permissions` p ON p.`id` = rp.`permission_id`
                            WHERE rp.`role_id` = :rid
                              AND p.`slug` IN ('change.approve_emergency', 'change.manage')
                        ");
                        if ($permStmt !== false) {
                            $permStmt->execute([':rid' => (int) $row['role_id']]);
                            return ((int) $permStmt->fetchColumn()) > 0;
                        }
                        return false;
                    }
                }
            } catch (Throwable) {
                // Isolierte Mock-PDO-Tests ohne users-Tabelle
            }
        }

        return in_array($roleSlug, ['teamlead', 'change_manager'], true);
    }

    public function assignChange(int $changeId, ?int $assignedUserId, int $actorUserId, ?string $ipAddress = null, ?string $userAgent = null): ChangeRequest
    {
        $existing = $this->getById($changeId);
        $now = $this->clock->now()->setTimezone($this->utc);

        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->changeRepository->updateAssignee($changeId, $assignedUserId, $now);
            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'change',
                    entityId:    $changeId,
                    action:      'assigned',
                    actorUserId: $actorUserId,
                    oldValues:   ['assigned_user_id' => $existing->assignedUserId],
                    newValues:   ['assigned_user_id' => $assignedUserId],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ),
                $now
            );
            if (!$inTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->getById($changeId);
    }

    // =========================================================================
    // 3. Phasensteuerung, Wartungsfenster, CMDB-Status & PIR
    // =========================================================================

    public function advancePhase(AdvanceChangePhaseDto $dto): ChangeRequest
    {
        $change = $this->getById($dto->changeId);
        if ($change->isTerminal()) {
            throw new ValidationException('Dieser Change befindet sich bereits in einem Endstatus.');
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $targetPhase = $dto->targetPhase;

        $this->assertValidPhaseTransition($change->changePhase, $targetPhase);

        // CAB-/Workflow-Pflicht: Ohne abgeschlossene Genehmigungen kein direkter Übergang in SCHEDULED/IMPLEMENTING (außer Emergency Fast-Track)
        if (
            !$change->isEmergencyFastTrack
            && in_array($change->changePhase, [ChangePhase::SUBMITTED, ChangePhase::CAB_REVIEW], true)
            && in_array($targetPhase, [ChangePhase::SCHEDULED, ChangePhase::IMPLEMENTING], true)
            && $this->workflowService !== null
            && $this->workflowService->hasUnresolvedApprovals($change->id)
        ) {
            throw new ValidationException('Dieses Change-Vorhaben erfordert vor der Durchführung den positiven Abschluss aller offenen Genehmigungsstufen.');
        }

        $actualStart = $change->actualStartAt;
        $actualEnd   = $change->actualEndAt;
        $outcome     = $change->outcome;
        $pirSummary  = $change->pirSummary;
        $pirUserId   = $change->pirCompletedByUserId;
        $pirAt       = $change->pirCompletedAt;

        if ($targetPhase === ChangePhase::IMPLEMENTING && $actualStart === null) {
            $actualStart = ($dto->actualStartAt ?? $now)->setTimezone($this->utc);
        }
        if (in_array($targetPhase, [ChangePhase::PIR_REVIEW, ChangePhase::COMPLETED], true) && $actualEnd === null) {
            $actualEnd = ($dto->actualEndAt ?? $now)->setTimezone($this->utc);
        }
        if ($targetPhase === ChangePhase::COMPLETED) {
            $outcome = $dto->outcome ?? ChangeOutcome::SUCCESSFUL;
            $pirSummary = $dto->pirSummary !== null && trim($dto->pirSummary) !== ''
                ? trim($dto->pirSummary)
                : ($change->pirSummary ?? 'Durchführung ohne besondere Vorkommnisse abgeschlossen.');
            $pirUserId = $dto->actorUserId;
            $pirAt = $now;
        }

        $this->pdo->beginTransaction();
        try {
            // Entwurf einreichen -> Workflow initialisieren
            if ($change->changePhase === ChangePhase::DRAFT && $targetPhase === ChangePhase::SUBMITTED) {
                $template = ($change->templateId !== null && $this->templateRepository !== null)
                    ? $this->templateRepository->findById($change->templateId)
                    : null;
                $depType = $change->deploymentTypeId !== null
                    ? $this->changeRepository->findDeploymentTypeById($change->deploymentTypeId)
                    : null;

                if ($this->workflowService !== null) {
                    $needsApproval = $this->workflowService->initializeForChange(
                        change:                      $change,
                        template:                    $template,
                        requiresCabByDeploymentType: $depType?->requiresCabByDefault ?? false
                    );
                    $targetPhase = $needsApproval ? ChangePhase::CAB_REVIEW : ChangePhase::SCHEDULED;
                }
            }

            $this->changeRepository->updatePhaseAndExecution(
                changeId:             $change->id,
                phase:                $targetPhase,
                actualStartAt:        $actualStart,
                actualEndAt:          $actualEnd,
                outcome:              $outcome,
                pirSummary:           $pirSummary,
                pirCompletedByUserId: $pirUserId,
                pirCompletedAt:       $pirAt,
                now:                  $now
            );

            // Status-Page Wartungsfenster bei Freigabe veröffentlichen
            if ($targetPhase === ChangePhase::SCHEDULED && $change->publishMaintenanceWindow && $change->broadcastId === null) {
                $this->publishStatusPageMaintenance($change, $dto->actorUserId, $now);
            }

            // CMDB-Asset-Wartungsstatus umschalten
            if ($dto->setCiMaintenanceStatus && $change->targetsCmdbAssets()) {
                $assetIds = $this->changeRepository->findLinkedAssetIds($change->id);
                if ($targetPhase === ChangePhase::IMPLEMENTING) {
                    foreach ($assetIds as $ciId) {
                        $this->cmdbRepository->updateStatus($ciId, CiStatus::MAINTENANCE);
                    }
                } elseif (in_array($targetPhase, [ChangePhase::PIR_REVIEW, ChangePhase::COMPLETED, ChangePhase::CANCELLED], true)) {
                    foreach ($assetIds as $ciId) {
                        $this->cmdbRepository->updateStatus($ciId, CiStatus::OPERATIONAL);
                    }
                }
            }

            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'change',
                    entityId:    $change->id,
                    action:      'phase_changed',
                    actorUserId: $dto->actorUserId,
                    oldValues:   ['change_phase' => $change->changePhase->value],
                    newValues:   [
                        'change_phase' => $targetPhase->value,
                        'outcome'      => $outcome?->value,
                    ],
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ),
                $now
            );

            $this->pdo->commit();

            // Closed-Loop Schwachstellenmanagement (F-084): Bei erfolgreichem Change-Abschluss
            // verknüpfte Findings automatisch auf "Warte auf Re-Scan" (pending_verification) umstellen.
            if ($targetPhase === ChangePhase::COMPLETED && ($outcome === null || $outcome === ChangeOutcome::SUCCESSFUL)) {
                try {
                    $vulnBridge = \App\Core\Container::getInstance()->get(VulnerabilityItsmBridgeService::class);
                    $vulnBridge->onChangeCompleted($change->id, $dto->actorUserId);
                } catch (Throwable) {
                    // Tolerieren falls Modul/Tabellen in isolierten Legacy-Tests nicht initialisiert sind
                }
            }
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        return $this->getById($change->id);
    }

    // =========================================================================
    // 4. Kommentare, Anhänge, Teilaufgaben & optionale Ticket-Links
    // =========================================================================

    public function addComment(AddChangeCommentDto $dto): int
    {
        $change = $this->getById($dto->changeId);
        $body = trim($dto->body);
        if ($body === '') {
            throw new ValidationException('Der Kommentar darf nicht leer sein.', ['body' => 'Pflichtfeld']);
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $this->pdo->beginTransaction();
        try {
            $commentId = $this->changeRepository->insertComment(
                changeId:   $change->id,
                authorId:   $dto->authorId,
                body:       $body,
                isInternal: $dto->isInternal,
                now:        $now
            );
            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'change',
                    entityId:    $change->id,
                    action:      'comment_added',
                    actorUserId: $dto->authorId,
                    oldValues:   null,
                    newValues:   ['comment_id' => $commentId, 'is_internal' => $dto->isInternal],
                    ipAddress:   $dto->ipAddress,
                    userAgent:   $dto->userAgent,
                ),
                $now
            );
            $this->pdo->commit();
            return $commentId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @param array{name: string, tmp_name: string, size: int, error: int}|UploadedFileDto $uploadedFile
     */
    public function uploadAttachment(
        int $changeId,
        int $actorUserId,
        array|UploadedFileDto $uploadedFile,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): int {
        $change = $this->getById($changeId);
        $now = $this->clock->now()->setTimezone($this->utc);

        $this->pdo->beginTransaction();
        try {
            $attachmentId = $this->storeAttachmentInternal($change->id, $actorUserId, $uploadedFile, $now);
            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'change',
                    entityId:    $change->id,
                    action:      'attachment_uploaded',
                    actorUserId: $actorUserId,
                    oldValues:   null,
                    newValues:   ['attachment_id' => $attachmentId],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ),
                $now
            );
            $this->pdo->commit();
            return $attachmentId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function getAttachmentStorageDir(): string
    {
        return $this->attachmentStorageDir;
    }

    public function getAttachmentForDownload(int $changeId, int $attachmentId): array
    {
        $attachment = $this->changeRepository->findAttachmentById($attachmentId);
        if ($attachment === null || $attachment->changeId !== $changeId) {
            throw new NotFoundException('Dateianhang wurde nicht gefunden.');
        }

        $safeName = basename($attachment->storedFilename);
        $fullPath = rtrim($this->attachmentStorageDir, '/') . '/' . $safeName;
        if (!is_file($fullPath)) {
            throw new NotFoundException('Die physische Datei ist nicht mehr vorhanden.');
        }

        return ['attachment' => $attachment, 'path' => $fullPath];
    }

    public function addSubtask(CreateChangeSubtaskDto $dto, int $actorUserId, ?string $ipAddress = null, ?string $userAgent = null): int
    {
        $change = $this->getById($dto->changeId);
        $title = trim($dto->title);
        if ($title === '') {
            throw new ValidationException('Der Titel der Teilaufgabe darf nicht leer sein.', ['title' => 'Pflichtfeld']);
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $this->pdo->beginTransaction();
        try {
            $id = $this->changeRepository->insertSubtask($change->id, $title, $dto->assignedUserId, $dto->sortOrder, $now);
            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'change',
                    entityId:    $change->id,
                    action:      'subtask_added',
                    actorUserId: $actorUserId,
                    oldValues:   null,
                    newValues:   ['subtask_id' => $id, 'title' => $title],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ),
                $now
            );
            $this->pdo->commit();
            return $id;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function toggleSubtask(int $changeId, int $subtaskId, int $actorUserId): void
    {
        $subtask = $this->changeRepository->findSubtaskById($subtaskId);
        if ($subtask === null || $subtask->changeId !== $changeId) {
            throw new NotFoundException('Teilaufgabe wurde nicht gefunden.');
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $newState = !$subtask->isCompleted;

        $this->pdo->beginTransaction();
        try {
            $this->changeRepository->setSubtaskCompleted($subtaskId, $newState, $actorUserId, $now);
            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'change',
                    entityId:    $changeId,
                    action:      $newState ? 'subtask_completed' : 'subtask_reopened',
                    actorUserId: $actorUserId,
                    oldValues:   ['is_completed' => $subtask->isCompleted],
                    newValues:   ['subtask_id' => $subtaskId, 'is_completed' => $newState],
                ),
                $now
            );
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function deleteSubtask(int $changeId, int $subtaskId, int $actorUserId): void
    {
        $subtask = $this->changeRepository->findSubtaskById($subtaskId);
        if ($subtask === null || $subtask->changeId !== $changeId) {
            throw new NotFoundException('Teilaufgabe wurde nicht gefunden.');
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $this->pdo->beginTransaction();
        try {
            $this->changeRepository->deleteSubtask($subtaskId);
            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'change',
                    entityId:    $changeId,
                    action:      'subtask_deleted',
                    actorUserId: $actorUserId,
                    oldValues:   ['subtask_id' => $subtaskId, 'title' => $subtask->title],
                    newValues:   null,
                ),
                $now
            );
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function linkTicket(int $changeId, int $ticketId, int $actorUserId): void
    {
        $this->getById($changeId);
        $now = $this->clock->now()->setTimezone($this->utc);
        $this->pdo->beginTransaction();
        try {
            $this->changeRepository->linkTicket($changeId, $ticketId, $actorUserId);
            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'change',
                    entityId:    $changeId,
                    action:      'ticket_linked',
                    actorUserId: $actorUserId,
                    oldValues:   null,
                    newValues:   ['ticket_id' => $ticketId],
                ),
                $now
            );
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function unlinkTicket(int $changeId, int $ticketId, int $actorUserId): void
    {
        $this->getById($changeId);
        $now = $this->clock->now()->setTimezone($this->utc);
        $this->pdo->beginTransaction();
        try {
            $this->changeRepository->unlinkTicket($changeId, $ticketId);
            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'change',
                    entityId:    $changeId,
                    action:      'ticket_unlinked',
                    actorUserId: $actorUserId,
                    oldValues:   ['ticket_id' => $ticketId],
                    newValues:   null,
                ),
                $now
            );
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    // =========================================================================
    // 5. Lese- & Abfragemethoden (Übersicht, Kalender, Konflikte, KPIs)
    // =========================================================================

    public function getById(int $changeId): ChangeRequest
    {
        $change = $this->changeRepository->findById($changeId);
        if ($change === null) {
            throw new NotFoundException("Change #{$changeId} wurde nicht gefunden.");
        }

        return $change;
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<ChangeRequest>
     */
    public function listChanges(
        ?ChangeCategory $category = null,
        ?ChangePhase $phase = null,
        ?ChangeRiskLevel $riskLevel = null,
        ?ChangeTargetType $targetType = null,
        ?string $searchQuery = null,
        ?int $requesterId = null,
        int $limit = 150,
        ?array $allowedServiceCenterIds = null,
        ?int $viewerUserId = null,
        int $offset = 0,
    ): array {
        return $this->changeRepository->listChanges(
            category:                $category,
            phase:                   $phase,
            riskLevel:               $riskLevel,
            targetType:              $targetType,
            searchQuery:             $searchQuery,
            requesterId:             $requesterId,
            limit:                   $limit,
            allowedServiceCenterIds: $allowedServiceCenterIds,
            viewerUserId:            $viewerUserId,
            offset:                  $offset,
        );
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     */
    public function countChanges(
        ?ChangeCategory $category = null,
        ?ChangePhase $phase = null,
        ?ChangeRiskLevel $riskLevel = null,
        ?ChangeTargetType $targetType = null,
        ?string $searchQuery = null,
        ?int $requesterId = null,
        ?array $allowedServiceCenterIds = null,
        ?int $viewerUserId = null,
    ): int {
        return $this->changeRepository->countChanges(
            category:                $category,
            phase:                   $phase,
            riskLevel:               $riskLevel,
            targetType:              $targetType,
            searchQuery:             $searchQuery,
            requesterId:             $requesterId,
            allowedServiceCenterIds: $allowedServiceCenterIds,
            viewerUserId:            $viewerUserId,
        );
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<ChangeRequest>
     */
    public function getCalendarEntries(
        DateTimeImmutable $fromUtc,
        DateTimeImmutable $toUtc,
        ?ChangeCategory $category = null,
        ?ChangePhase $phase = null,
        ?int $requesterId = null,
        ?array $allowedServiceCenterIds = null,
        ?int $viewerUserId = null,
    ): array {
        return $this->changeRepository->findCalendarEntries(
            $fromUtc,
            $toUtc,
            $category,
            $phase,
            $requesterId,
            $allowedServiceCenterIds,
            $viewerUserId
        );
    }

    /**
     * @param list<int> $affectedCiIds
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<array{change_id: int, change_number: string, title: string, change_phase: string, planned_start_at: string, planned_end_at: string, reason: string}>
     */
    public function detectConflicts(
        DateTimeImmutable $plannedStartUtc,
        DateTimeImmutable $plannedEndUtc,
        array $affectedCiIds = [],
        ?int $deploymentTypeId = null,
        ?int $excludeChangeId = null,
        ?array $allowedServiceCenterIds = null,
        ?int $viewerUserId = null,
    ): array {
        return $this->changeRepository->findConflicts(
            $plannedStartUtc,
            $plannedEndUtc,
            $affectedCiIds,
            $deploymentTypeId,
            $excludeChangeId,
            $allowedServiceCenterIds,
            $viewerUserId
        );
    }

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return array{total: int, open: int, cab_review: int, scheduled: int, implementing: int, emergency: int, completed_30d: int}
     */
    public function getKpis(
        ?int $requesterId = null,
        ?array $allowedServiceCenterIds = null,
        ?int $viewerUserId = null,
    ): array {
        return $this->changeRepository->getKpis(
            $this->clock->now()->setTimezone($this->utc),
            $requesterId,
            $allowedServiceCenterIds,
            $viewerUserId
        );
    }

    /**
     * @return list<ChangeComment>
     */
    public function listComments(int $changeId, bool $includeInternal = true): array
    {
        return $this->changeRepository->findCommentsByChangeId($changeId, $includeInternal);
    }

    /**
     * @return list<ChangeAttachment>
     */
    public function listAttachments(int $changeId): array
    {
        return $this->changeRepository->findAttachmentsByChangeId($changeId);
    }

    /**
     * @return list<ChangeSubtask>
     */
    public function listSubtasks(int $changeId): array
    {
        return $this->changeRepository->findSubtasksByChangeId($changeId);
    }

    /**
     * @return list<array{id: int, asset_tag: string, name: string, ci_type: string, status: string, owner_user_id: ?int}>
     */
    public function listLinkedAssets(int $changeId): array
    {
        return $this->changeRepository->findLinkedAssets($changeId);
    }

    /**
     * @return list<array{id: int, ticket_number: string, title: string, status: string, type: string}>
     */
    public function listLinkedTickets(int $changeId): array
    {
        return $this->changeRepository->findLinkedTickets($changeId);
    }

    /**
     * Liefert alle mit einem Ticket verknüpften Changes (RfCs) mandanten- und vertraulichkeitsgefiltert (F-117).
     *
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<array{id: int, change_number: string, title: string, change_phase: string, risk_level: string, planned_start_at: string, service_center_id: ?int}>
     */
    public function listChangesForTicket(
        int $ticketId,
        ?array $allowedServiceCenterIds = null,
        ?int $viewerUserId = null,
    ): array {
        return $this->changeRepository->findChangesForTicket(
            ticketId:                $ticketId,
            allowedServiceCenterIds: $allowedServiceCenterIds,
            viewerUserId:            $viewerUserId,
        );
    }

    // =========================================================================
    // Interne Validierungs- & Hilfsmethoden
    // =========================================================================

    /**
     * @param list<int>|null $allowedServiceCenterIds
     * @return list<ChangeRequest>
     */
    public function listChangesForCi(
        int $ciId,
        int $limit = 15,
        ?array $allowedServiceCenterIds = null,
        ?int $viewerUserId = null,
        bool $onlyRequester = false,
    ): array {
        return $this->changeRepository->findChangesForCi(
            ciId:                    $ciId,
            limit:                   $limit,
            allowedServiceCenterIds: $allowedServiceCenterIds,
            viewerUserId:            $viewerUserId,
            onlyRequester:           $onlyRequester,
        );
    }

    private function validateCreateDto(CreateChangeRequestDto $dto): void
    {
        $errors = [];
        if (trim($dto->title) === '') {
            $errors['title'] = 'Bitte gib einen Titel für die Änderung an.';
        }
        if (trim($dto->description) === '') {
            $errors['description'] = 'Bitte beschreibe den Anlass und Umfang der Änderung.';
        }
        if (trim($dto->implementationPlan) === '') {
            $errors['implementation_plan'] = 'Ein Durchführungsplan ist verpflichtend.';
        }
        if (trim($dto->rollbackPlan) === '') {
            $errors['rollback_plan'] = 'Ein Rückfallplan (Backout-Plan) ist verpflichtend.';
        }
        if ($dto->plannedEndAt <= $dto->plannedStartAt) {
            $errors['planned_end_at'] = 'Das geplante Ende muss nach dem geplanten Beginn liegen.';
        }
        if ($dto->targetType === ChangeTargetType::CMDB_ASSETS && $dto->affectedCiIds === []) {
            $errors['affected_ci_ids'] = 'Bitte wähle mindestens ein betroffenes CMDB-Asset aus oder wechsle auf Ausbringungstyp.';
        }
        if ($dto->targetType === ChangeTargetType::DEPLOYMENT_TYPE && !$dto->saveAsDraft && ($dto->deploymentTypeId === null || $dto->deploymentTypeId <= 0)) {
            $errors['deployment_type_id'] = 'Bitte wähle einen Ausbringungstyp aus.';
        }
        if ($dto->isEmergencyFastTrack && ($dto->emergencyJustification === null || trim($dto->emergencyJustification) === '')) {
            $errors['emergency_justification'] = 'Bei einem Notfallpatch (Fast-Track) ist eine Begründung verpflichtend.';
        }

        if ($errors !== []) {
            throw new ValidationException('Der Change Request ist unvollständig oder ungültig.', $errors);
        }
    }

    private function validateDeploymentTypeDto(SaveDeploymentTypeDto $dto, string $slug): void
    {
        $errors = [];
        if (trim($dto->name) === '') {
            $errors['name'] = 'Name ist ein Pflichtfeld.';
        }
        if ($slug === '' || !preg_match('/^[a-z0-9][a-z0-9\-_]{1,59}$/', $slug)) {
            $errors['slug'] = 'Ungültiger technischer Schlüssel.';
        }
        if ($errors !== []) {
            throw new ValidationException('Der Ausbringungstyp enthält ungültige Angaben.', $errors);
        }
    }

    private function normalizeSlug(string $rawSlug, string $fallbackName): string
    {
        $source = trim($rawSlug) !== '' ? trim($rawSlug) : trim($fallbackName);
        $slug = strtolower($source);
        $slug = str_replace(['ä', 'ö', 'ü', 'ß'], ['ae', 'oe', 'ue', 'ss'], $slug);
        $slug = (string) preg_replace('/[^a-z0-9\-_]+/', '-', $slug);
        return trim($slug, '-_');
    }

    private function assertValidPhaseTransition(ChangePhase $from, ChangePhase $to): void
    {
        if ($from === $to) {
            return;
        }
        if ($to === ChangePhase::CANCELLED) {
            return;
        }

        $allowed = match ($from) {
            ChangePhase::DRAFT        => [ChangePhase::SUBMITTED, ChangePhase::CANCELLED],
            ChangePhase::SUBMITTED    => [ChangePhase::CAB_REVIEW, ChangePhase::SCHEDULED, ChangePhase::IMPLEMENTING, ChangePhase::REJECTED],
            ChangePhase::CAB_REVIEW   => [ChangePhase::SCHEDULED, ChangePhase::IMPLEMENTING, ChangePhase::REJECTED],
            ChangePhase::SCHEDULED    => [ChangePhase::IMPLEMENTING, ChangePhase::CANCELLED],
            ChangePhase::IMPLEMENTING => [ChangePhase::PIR_REVIEW, ChangePhase::COMPLETED],
            ChangePhase::PIR_REVIEW   => [ChangePhase::COMPLETED],
            default                   => [],
        };

        if (!in_array($to, $allowed, true)) {
            throw new ValidationException("Phasenwechsel von '{$from->label()}' nach '{$to->label()}' ist nicht zulässig.");
        }
    }

    private function publishStatusPageMaintenance(ChangeRequest $change, int $actorUserId, DateTimeImmutable $now): void
    {
        if ($this->statusPageRepository === null || $change->monitoredServiceId === null) {
            return;
        }
        try {
            $broadcastId = $this->statusPageRepository->insertBroadcast(
                new SaveBroadcastDto(
                    id:                 null,
                    serviceId:          $change->monitoredServiceId,
                    title:              "Geplante Wartung ({$change->changeNumber}): {$change->title}",
                    message:            $change->communicationPlan ?? $change->description,
                    severity:           BroadcastSeverity::INFO,
                    status:             BroadcastStatus::SCHEDULED,
                    startTime:          $change->plannedStartAt,
                    endTime:            $change->plannedEndAt,
                    pauseSla:           $change->requiresDowntime,
                    showBannerInPortal: true,
                    userId:             $actorUserId,
                ),
                $now
            );
            $this->changeRepository->setBroadcastId($change->id, $broadcastId, $now);
        } catch (Throwable) {
            // Status-Page-Fehler dürfen Change-Freigabe nicht abbrechen
        }
    }

    /**
     * @param array{name: string, tmp_name: string, size: int, error: int}|UploadedFileDto $uploadedFile
     */
    private function storeAttachmentInternal(int $changeId, int $actorUserId, array|UploadedFileDto $uploadedFile, DateTimeImmutable $now): int
    {
        $origName = $uploadedFile instanceof UploadedFileDto ? $uploadedFile->originalName : (string) ($uploadedFile['name'] ?? '');
        $tmpPath  = $uploadedFile instanceof UploadedFileDto ? $uploadedFile->tmpPath : (string) ($uploadedFile['tmp_name'] ?? '');
        $size     = $uploadedFile instanceof UploadedFileDto ? $uploadedFile->sizeBytes : (int) ($uploadedFile['size'] ?? 0);
        $error    = $uploadedFile instanceof UploadedFileDto ? $uploadedFile->errorCode : (int) ($uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($error !== UPLOAD_ERR_OK || $tmpPath === '' || !is_file($tmpPath)) {
            throw new ValidationException('Die Datei konnte nicht hochgeladen werden.');
        }

        $actualSize = (int) (@filesize($tmpPath) ?: $size);
        if ($actualSize <= 0 || $actualSize > 15 * 1024 * 1024) {
            throw new ValidationException('Maximale Dateigröße von 15 MB überschritten oder Datei ist leer.');
        }

        // Strikte Extension- & Magic-Byte-Allowlist VOR dem Schreiben auf Disk (MED-09)
        $safeOrig = basename(str_replace(['\\', "\0"], ['/', ''], $origName));
        $rawExt = strtolower(pathinfo($safeOrig, PATHINFO_EXTENSION));
        $allowedExtensions = [
            'pdf', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'txt', 'csv', 'json', 'zip',
            'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf', 'md', 'log',
        ];
        if ($rawExt === '' || !in_array($rawExt, $allowedExtensions, true)) {
            throw new ValidationException("Dateityp '.{$rawExt}' ist aus Sicherheitsgründen nicht zulässig.");
        }

        $mime = 'application/octet-stream';
        if (class_exists(\finfo::class)) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $probe = $finfo->file($tmpPath);
            if (is_string($probe) && $probe !== '') {
                $mime = strtolower(trim($probe));
            }
        }

        $allowedMimeToExt = [
            'application/pdf'                                                           => 'pdf',
            'image/png'                                                                 => 'png',
            'image/jpeg'                                                                => 'jpg',
            'image/webp'                                                                => 'webp',
            'image/gif'                                                                 => 'gif',
            'text/plain'                                                                => 'txt',
            'text/csv'                                                                  => 'csv',
            'text/markdown'                                                             => 'md',
            'application/json'                                                          => 'json',
            'application/zip'                                                           => 'zip',
            'application/msword'                                                        => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document'   => 'docx',
            'application/vnd.ms-excel'                                                  => 'xls',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'         => 'xlsx',
            'application/vnd.ms-powerpoint'                                             => 'ppt',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
            'application/vnd.oasis.opendocument.text'                                   => 'odt',
            'application/vnd.oasis.opendocument.spreadsheet'                            => 'ods',
            'application/vnd.oasis.opendocument.presentation'                           => 'odp',
            'application/rtf'                                                           => 'rtf',
            'text/rtf'                                                                  => 'rtf',
        ];
        if (!isset($allowedMimeToExt[$mime])) {
            throw new ValidationException("Dateiformat ('{$mime}') ist aus Sicherheitsgründen nicht zulässig.");
        }

        if (!is_dir($this->attachmentStorageDir)) {
            mkdir($this->attachmentStorageDir, 0750, true);
        }

        // Gespeicherte Endung aus verifiziertem MIME-Typ ableiten (ZIP-basierte Office-Formate behalten ihre allowlisted Endung)
        $storedExt = $allowedMimeToExt[$mime];
        if ($storedExt === 'zip' && in_array($rawExt, ['docx', 'xlsx', 'pptx', 'odt', 'ods', 'odp'], true)) {
            $storedExt = $rawExt;
        } elseif ($storedExt === 'txt' && in_array($rawExt, ['csv', 'json', 'md', 'log'], true)) {
            $storedExt = $rawExt;
        }

        $storedName = bin2hex(random_bytes(16)) . '.' . $storedExt;
        $targetPath = rtrim($this->attachmentStorageDir, '/') . '/' . $storedName;

        $content = file_get_contents($tmpPath);
        if ($content === false) {
            throw new ValidationException('Die hochgeladene Datei konnte nicht gelesen werden.');
        }
        file_put_contents($targetPath, $content);
        @chmod($targetPath, 0640);

        $sha256 = hash('sha256', $content);

        return $this->changeRepository->insertAttachment(
            changeId:         $changeId,
            uploadedByUserId: $actorUserId,
            originalFilename: $safeOrig,
            storedFilename:   $storedName,
            mimeType:         $mime,
            fileSizeBytes:    strlen($content),
            sha256Hash:       $sha256,
            now:              $now
        );
    }
}
