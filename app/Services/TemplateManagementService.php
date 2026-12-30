<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\CustomFieldDefinitionDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveTicketTemplateDto;
use App\Enums\CustomFieldType;
use App\Enums\Priority;
use App\Enums\TicketType;
use App\Exceptions\AuthorizationException;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ServiceCatalogItem;
use App\Repositories\AuditLogRepository;
use App\Repositories\ServiceCatalogRepository;
use App\Repositories\UserRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Service für das Erstellen, Bearbeiten, Deaktivieren und Löschen von Vorlagen
 * für Incident Management und Service Request Fulfillment (F-001).
 *
 * Verwaltet Datenbank-Transaktionen und gewährleistet einen lückenlosen,
 * atomaren Audit-Trail (Architekturregeln 3 und 5).
 */
final readonly class TemplateManagementService
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo,
        private ServiceCatalogRepository $repository,
        private AuditLogRepository $auditLogRepository,
        private ClockInterface $clock,
        private ?ServiceCenterScopeService $scopeService = null,
        private ?UserRepository $userRepository = null,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    // =========================================================================
    // 1. VORLAGEN-ABFRAGEN & KATEGORIEN
    // =========================================================================

    /**
     * @return list<ServiceCatalogItem>
     */
    public function listTemplatesForAdmin(?TicketType $type = null): array
    {
        return $this->repository->findAllForAdmin($type);
    }

    /**
     * @return list<ServiceCatalogItem>
     */
    public function listActiveTemplates(TicketType $type, bool $onlyPublic = true): array
    {
        return $this->repository->findActiveByType($type, $onlyPublic);
    }

    /**
     * @return list<string>
     */
    public function listCategories(): array
    {
        return $this->repository->findDistinctCategories();
    }

    public function getTemplateById(int $id): ServiceCatalogItem
    {
        $item = $this->repository->findById($id);
        if ($item === null) {
            throw new NotFoundException("Vorlage mit ID {$id} wurde nicht gefunden.");
        }

        return $item;
    }

    public function findTemplateById(int $id): ?ServiceCatalogItem
    {
        return $this->repository->findById($id);
    }

    // =========================================================================
    // 2. VORLAGEN-PFLEGE (CREATE, UPDATE, TOGGLE, DELETE) & VALIDIERUNG
    // =========================================================================

    /**
     * Erstellt eine neue Vorlage atomar mit Audit-Log.
     *
     * @throws ValidationException
     * @throws ConflictException
     */
    public function createTemplate(
        SaveTicketTemplateDto $dto,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): ServiceCatalogItem {
        $this->assertActorCanManageTemplateCenter($actorUserId, $dto->defaultServiceCenterId);

        $normalizedSlug = trim($dto->slug) !== '' ? trim($dto->slug) : $this->normalizeSlug('', $dto->name);
        $this->validateDto($dto, $normalizedSlug);

        $existing = $this->repository->findBySlug($normalizedSlug);
        if ($existing !== null) {
            throw new ConflictException("Der Vorlagen-Slug '{$normalizedSlug}' wird bereits verwendet.");
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $priority = Priority::fromImpactAndUrgency($dto->defaultImpact, $dto->defaultUrgency);
        $formSchema = array_map(fn(CustomFieldDefinitionDto $f): array => $f->toArray(), $dto->fields);

        $itemToInsert = new ServiceCatalogItem(
            id:                         0,
            slug:                       $normalizedSlug,
            name:                       trim($dto->name),
            category:                   trim($dto->category),
            description:                trim($dto->description),
            formSchema:                 $formSchema,
            defaultImpact:              $dto->defaultImpact,
            defaultUrgency:             $dto->defaultUrgency,
            defaultPriority:            $priority,
            requiresApproval:           $dto->requiresApproval,
            isActive:                   true,
            createdAt:                  $now,
            updatedAt:                  $now,
            templateType:               $dto->templateType,
            defaultTitlePrefix:         $dto->defaultTitlePrefix !== null && trim($dto->defaultTitlePrefix) !== '' ? $dto->defaultTitlePrefix : null,
            defaultDescriptionTemplate: $dto->defaultDescriptionTemplate !== null && trim($dto->defaultDescriptionTemplate) !== '' ? $dto->defaultDescriptionTemplate : null,
            isPublic:                   $dto->isPublic,
            sortOrder:                  $dto->sortOrder,
            defaultServiceCenterId:     $dto->defaultServiceCenterId,
            keywords:                   $dto->keywords !== null && trim($dto->keywords) !== '' ? trim($dto->keywords) : null,
            isCsatEnabled:              $dto->isCsatEnabled,
            workflowDefinition:         $dto->workflowDefinition,
            defaultChangeCategory:      $dto->defaultChangeCategory,
            defaultTargetType:          $dto->defaultTargetType,
            defaultDeploymentTypeId:    $dto->defaultDeploymentTypeId,
            defaultRiskLevel:           $dto->defaultRiskLevel,
            defaultRollbackTemplate:    $dto->defaultRollbackTemplate !== null && trim($dto->defaultRollbackTemplate) !== '' ? trim($dto->defaultRollbackTemplate) : null,
            defaultTestPlanTemplate:    $dto->defaultTestPlanTemplate !== null && trim($dto->defaultTestPlanTemplate) !== '' ? trim($dto->defaultTestPlanTemplate) : null,
            subtaskTemplates:           $dto->subtaskTemplates,
            isSlaEnabled:               $dto->isSlaEnabled,
            allowCoRequesters:          $dto->allowCoRequesters,
            allowOnBehalfOf:            $dto->allowOnBehalfOf,
            intakeAreaId:               $dto->templateType === TicketType::INCIDENT ? $dto->intakeAreaId : null,
        );

        $this->pdo->beginTransaction();
        try {
            $newId = $this->repository->insert($itemToInsert);

            $createdItem = new ServiceCatalogItem(
                id:                         $newId,
                slug:                       $itemToInsert->slug,
                name:                       $itemToInsert->name,
                category:                   $itemToInsert->category,
                description:                $itemToInsert->description,
                formSchema:                 $itemToInsert->formSchema,
                defaultImpact:              $itemToInsert->defaultImpact,
                defaultUrgency:             $itemToInsert->defaultUrgency,
                defaultPriority:            $itemToInsert->defaultPriority,
                requiresApproval:           $itemToInsert->requiresApproval,
                isActive:                   $itemToInsert->isActive,
                createdAt:                  $itemToInsert->createdAt,
                updatedAt:                  $itemToInsert->updatedAt,
                templateType:               $itemToInsert->templateType,
                defaultTitlePrefix:         $itemToInsert->defaultTitlePrefix,
                defaultDescriptionTemplate: $itemToInsert->defaultDescriptionTemplate,
                isPublic:                   $itemToInsert->isPublic,
                sortOrder:                  $itemToInsert->sortOrder,
                defaultServiceCenterId:     $itemToInsert->defaultServiceCenterId,
                keywords:                   $itemToInsert->keywords,
                isCsatEnabled:              $itemToInsert->isCsatEnabled,
                workflowDefinition:         $itemToInsert->workflowDefinition,
                defaultChangeCategory:      $itemToInsert->defaultChangeCategory,
                defaultTargetType:          $itemToInsert->defaultTargetType,
                defaultDeploymentTypeId:    $itemToInsert->defaultDeploymentTypeId,
                defaultRiskLevel:           $itemToInsert->defaultRiskLevel,
                defaultRollbackTemplate:    $itemToInsert->defaultRollbackTemplate,
                defaultTestPlanTemplate:    $itemToInsert->defaultTestPlanTemplate,
                subtaskTemplates:           $itemToInsert->subtaskTemplates,
                isSlaEnabled:               $itemToInsert->isSlaEnabled,
                allowCoRequesters:          $itemToInsert->allowCoRequesters,
                allowOnBehalfOf:            $itemToInsert->allowOnBehalfOf,
                intakeAreaId:               $itemToInsert->intakeAreaId,
            );

            // Audit-Trail gemäß Architekturregel 5
            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'ticket_template',
                    entityId:    $newId,
                    action:      'created',
                    actorUserId: $actorUserId,
                    oldValues:   null,
                    newValues:   $this->extractAuditValues($createdItem),
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ),
                $now
            );

            $this->pdo->commit();
            return $createdItem;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Aktualisiert eine bestehende Vorlage atomar mit Audit-Log.
     *
     * @throws NotFoundException
     * @throws ValidationException
     * @throws ConflictException
     */
    public function updateTemplate(
        int $id,
        SaveTicketTemplateDto $dto,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): ServiceCatalogItem {
        $existing = $this->getTemplateById($id);
        $this->assertActorCanManageTemplateCenter($actorUserId, $existing->defaultServiceCenterId);
        if ($dto->defaultServiceCenterId !== $existing->defaultServiceCenterId) {
            $this->assertActorCanManageTemplateCenter($actorUserId, $dto->defaultServiceCenterId);
        }

        $normalizedSlug = trim($dto->slug) !== '' ? trim($dto->slug) : $this->normalizeSlug('', $dto->name);
        $this->validateDto($dto, $normalizedSlug);

        $slugMatch = $this->repository->findBySlug($normalizedSlug);
        if ($slugMatch !== null && $slugMatch->id !== $id) {
            throw new ConflictException("Der Vorlagen-Slug '{$normalizedSlug}' wird bereits von einer anderen Vorlage verwendet.");
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $priority = Priority::fromImpactAndUrgency($dto->defaultImpact, $dto->defaultUrgency);
        $formSchema = array_map(fn(CustomFieldDefinitionDto $f): array => $f->toArray(), $dto->fields);

        $updatedItem = new ServiceCatalogItem(
            id:                         $id,
            slug:                       $normalizedSlug,
            name:                       trim($dto->name),
            category:                   trim($dto->category),
            description:                trim($dto->description),
            formSchema:                 $formSchema,
            defaultImpact:              $dto->defaultImpact,
            defaultUrgency:             $dto->defaultUrgency,
            defaultPriority:            $priority,
            requiresApproval:           $dto->requiresApproval,
            isActive:                   $existing->isActive,
            createdAt:                  $existing->createdAt,
            updatedAt:                  $now,
            templateType:               $dto->templateType,
            defaultTitlePrefix:         $dto->defaultTitlePrefix !== null && trim($dto->defaultTitlePrefix) !== '' ? $dto->defaultTitlePrefix : null,
            defaultDescriptionTemplate: $dto->defaultDescriptionTemplate !== null && trim($dto->defaultDescriptionTemplate) !== '' ? $dto->defaultDescriptionTemplate : null,
            isPublic:                   $dto->isPublic,
            sortOrder:                  $dto->sortOrder,
            defaultServiceCenterId:     $dto->defaultServiceCenterId,
            keywords:                   $dto->keywords !== null && trim($dto->keywords) !== '' ? trim($dto->keywords) : null,
            isCsatEnabled:              $dto->isCsatEnabled,
            workflowDefinition:         $dto->workflowDefinition,
            defaultChangeCategory:      $dto->defaultChangeCategory,
            defaultTargetType:          $dto->defaultTargetType,
            defaultDeploymentTypeId:    $dto->defaultDeploymentTypeId,
            defaultRiskLevel:           $dto->defaultRiskLevel,
            defaultRollbackTemplate:    $dto->defaultRollbackTemplate !== null && trim($dto->defaultRollbackTemplate) !== '' ? trim($dto->defaultRollbackTemplate) : null,
            defaultTestPlanTemplate:    $dto->defaultTestPlanTemplate !== null && trim($dto->defaultTestPlanTemplate) !== '' ? trim($dto->defaultTestPlanTemplate) : null,
            subtaskTemplates:           $dto->subtaskTemplates,
            isSlaEnabled:               $dto->isSlaEnabled,
            allowCoRequesters:          $dto->allowCoRequesters,
            allowOnBehalfOf:            $dto->allowOnBehalfOf,
            intakeAreaId:               $dto->templateType === TicketType::INCIDENT ? $dto->intakeAreaId : null,
        );

        $this->pdo->beginTransaction();
        try {
            $this->repository->update($updatedItem);

            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'ticket_template',
                    entityId:    $id,
                    action:      'updated',
                    actorUserId: $actorUserId,
                    oldValues:   $this->extractAuditValues($existing),
                    newValues:   $this->extractAuditValues($updatedItem),
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ),
                $now
            );

            $this->pdo->commit();
            return $updatedItem;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Aktiviert oder deaktiviert eine Vorlage atomar mit Audit-Log.
     *
     * @throws NotFoundException
     */
    public function toggleActive(
        int $id,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): ServiceCatalogItem {
        $existing = $this->getTemplateById($id);
        $this->assertActorCanManageTemplateCenter($actorUserId, $existing->defaultServiceCenterId);
        $newActiveState = !$existing->isActive;
        $now = $this->clock->now()->setTimezone($this->utc);

        $this->pdo->beginTransaction();
        try {
            $this->repository->toggleActive($id, $newActiveState, $now);

            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'ticket_template',
                    entityId:    $id,
                    action:      'status_changed',
                    actorUserId: $actorUserId,
                    oldValues:   ['is_active' => $existing->isActive],
                    newValues:   ['is_active' => $newActiveState],
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ),
                $now
            );

            $this->pdo->commit();

            return new ServiceCatalogItem(
                id:                         $existing->id,
                slug:                       $existing->slug,
                name:                       $existing->name,
                category:                   $existing->category,
                description:                $existing->description,
                formSchema:                 $existing->formSchema,
                defaultImpact:              $existing->defaultImpact,
                defaultUrgency:             $existing->defaultUrgency,
                defaultPriority:            $existing->defaultPriority,
                requiresApproval:           $existing->requiresApproval,
                isActive:                   $newActiveState,
                createdAt:                  $existing->createdAt,
                updatedAt:                  $now,
                templateType:               $existing->templateType,
                defaultTitlePrefix:         $existing->defaultTitlePrefix,
                defaultDescriptionTemplate: $existing->defaultDescriptionTemplate,
                isPublic:                   $existing->isPublic,
                sortOrder:                  $existing->sortOrder,
                defaultServiceCenterId:     $existing->defaultServiceCenterId,
                keywords:                   $existing->keywords,
                isCsatEnabled:              $existing->isCsatEnabled,
                workflowDefinition:         $existing->workflowDefinition,
                defaultChangeCategory:      $existing->defaultChangeCategory,
                defaultTargetType:          $existing->defaultTargetType,
                defaultDeploymentTypeId:    $existing->defaultDeploymentTypeId,
                defaultRiskLevel:           $existing->defaultRiskLevel,
                defaultRollbackTemplate:    $existing->defaultRollbackTemplate,
                defaultTestPlanTemplate:    $existing->defaultTestPlanTemplate,
                subtaskTemplates:           $existing->subtaskTemplates,
                isSlaEnabled:               $existing->isSlaEnabled,
                allowCoRequesters:          $existing->allowCoRequesters,
                allowOnBehalfOf:            $existing->allowOnBehalfOf,
            );
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Löscht eine Vorlage, sofern sie von keinen historischen Tickets referenziert wird.
     *
     * @throws NotFoundException
     * @throws ConflictException
     */
    public function deleteTemplate(
        int $id,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): void {
        $existing = $this->getTemplateById($id);
        $this->assertActorCanManageTemplateCenter($actorUserId, $existing->defaultServiceCenterId);

        if ($this->repository->hasReferencedTickets($id)) {
            throw new ConflictException(
                "Die Vorlage '{$existing->name}' kann nicht gelöscht werden, da sie von bestehenden Tickets referenziert wird. Deaktiviere die Vorlage stattdessen."
            );
        }

        $now = $this->clock->now()->setTimezone($this->utc);

        $this->pdo->beginTransaction();
        try {
            $this->repository->delete($id);

            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'ticket_template',
                    entityId:    $id,
                    action:      'deleted',
                    actorUserId: $actorUserId,
                    oldValues:   $this->extractAuditValues($existing),
                    newValues:   null,
                    ipAddress:   $ipAddress,
                    userAgent:   $userAgent,
                ),
                $now
            );

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * @throws ValidationException
     */
    private function validateDto(SaveTicketTemplateDto $dto, string $slug): void
    {
        $errors = [];

        $nameLen = function_exists('mb_strlen') ? mb_strlen(trim($dto->name)) : strlen(trim($dto->name));
        if ($nameLen < 3 || $nameLen > 150) {
            $errors['name'] = 'Der Vorlagen-Name muss zwischen 3 und 150 Zeichen lang sein.';
        }

        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
            $errors['slug'] = 'Der technische Slug darf nur Kleinbuchstaben, Ziffern und einfache Bindestriche enthalten (z.B. hardware-order).';
        }

        $catTrimmed = trim($dto->category);
        $catLen = function_exists('mb_strlen') ? mb_strlen($catTrimmed) : strlen($catTrimmed);
        if ($dto->templateType === TicketType::INCIDENT) {
            // Bei Störungsvorlagen ist die Kategorie seit F-127 optional (Option A)
            if ($catTrimmed !== '' && ($catLen < 2 || $catLen > 100)) {
                $errors['category'] = 'Die Kategorie muss zwischen 2 und 100 Zeichen lang sein.';
            }
        } elseif ($catLen < 2 || $catLen > 100) {
            $errors['category'] = 'Die Kategorie muss zwischen 2 und 100 Zeichen lang sein.';
        }

        if (trim($dto->description) === '') {
            $errors['description'] = 'Die Beschreibung darf nicht leer sein.';
        }

        // Validierung der dynamischen Formularfelder
        $seenKeys = [];
        foreach ($dto->fields as $index => $field) {
            $key = trim($field->key);
            if (!preg_match('/^[a-z0-9_]{2,50}$/', $key)) {
                $errors["field_{$index}_key"] = "Feld #{$index}: Der Feld-Schlüssel '{$key}' ist ungültig (nur a-z, 0-9, Unterstrich, 2-50 Zeichen).";
            }
            if (isset($seenKeys[$key])) {
                $errors["field_{$index}_duplicate"] = "Feld #{$index}: Der Schlüssel '{$key}' ist doppelt vorhanden.";
            }
            $seenKeys[$key] = true;

            if (trim($field->label) === '') {
                $errors["field_{$index}_label"] = "Feld #{$index}: Die Feld-Bezeichnung darf nicht leer sein.";
            }

            if ($field->type === CustomFieldType::SELECT && $field->options === []) {
                $errors["field_{$index}_options"] = "Feld #{$index}: Für ein Auswahlfeld müssen mindestens zwei Optionen definiert werden.";
            }
        }

        if ($dto->workflowDefinition !== null) {
            $rawSteps = $dto->workflowDefinition['steps'] ?? (is_array($dto->workflowDefinition) && array_is_list($dto->workflowDefinition) ? $dto->workflowDefinition : []);
            $wfSteps = [];
            foreach ($rawSteps as $s) {
                if (is_array($s)) {
                    $wfSteps[] = \App\DTOs\WorkflowStepDefinitionDto::fromArray($s);
                }
            }
            \App\DTOs\WorkflowStepDefinitionDto::validateDag($wfSteps);
        }

        if ($errors !== []) {
            throw new ValidationException(reset($errors), $errors);
        }
    }

    private function normalizeSlug(string $slug, string $fallbackName): string
    {
        $raw = trim($slug) !== '' ? trim($slug) : trim($fallbackName);
        $slug = function_exists('mb_strtolower') ? mb_strtolower($raw, 'UTF-8') : strtolower($raw);

        // Umlaute ersetzen
        $slug = str_replace(
            ['ä', 'ö', 'ü', 'ß', 'Ä', 'Ö', 'Ü'],
            ['ae', 'oe', 'ue', 'ss', 'ae', 'oe', 'ue'],
            $slug
        );

        // Sonderzeichen durch Bindestrich ersetzen
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim((string) $slug, '-');

        return $slug !== '' ? $slug : 'template-' . time();
    }

    /**
     * @return array<string, mixed>
     */
    private function extractAuditValues(ServiceCatalogItem $item): array
    {
        return [
            'id'                           => $item->id,
            'slug'                         => $item->slug,
            'template_type'                => $item->templateType->value,
            'name'                         => $item->name,
            'category'                     => $item->category,
            'description'                  => $item->description,
            'default_title_prefix'         => $item->defaultTitlePrefix,
            'default_description_template' => $item->defaultDescriptionTemplate,
            'form_schema'                  => $item->formSchema,
            'default_impact'               => $item->defaultImpact->value,
            'default_urgency'              => $item->defaultUrgency->value,
            'default_priority'             => $item->defaultPriority->value,
            'requires_approval'            => $item->requiresApproval,
            'is_public'                    => $item->isPublic,
            'is_active'                    => $item->isActive,
            'sort_order'                   => $item->sortOrder,
            'default_service_center_id'    => $item->defaultServiceCenterId,
            'keywords'                     => $item->keywords,
            'is_csat_enabled'              => $item->isCsatEnabled,
            'workflow_definition'          => $item->workflowDefinition,
            'default_change_category'      => $item->defaultChangeCategory?->value,
            'default_target_type'          => $item->defaultTargetType?->value,
            'default_deployment_type_id'   => $item->defaultDeploymentTypeId,
            'default_risk_level'           => $item->defaultRiskLevel?->value,
            'default_rollback_template'    => $item->defaultRollbackTemplate,
            'default_test_plan_template'   => $item->defaultTestPlanTemplate,
            'subtask_templates'            => $item->subtaskTemplates,
            'is_sla_enabled'               => $item->isSlaEnabled,
            'allow_co_requesters'          => $item->allowCoRequesters,
            'allow_on_behalf_of'           => $item->allowOnBehalfOf,
            'intake_area_id'               => $item->intakeAreaId,
        ];
    }

    /**
     * Erzwingt das SC-Lead-Mandat für Vorlagenverwaltung (`template.manage`, F-095).
     */
    private function assertActorCanManageTemplateCenter(int $actorUserId, ?int $serviceCenterId): void
    {
        if ($this->scopeService === null) {
            return;
        }
        $uRepo = $this->userRepository ?? new UserRepository($this->pdo);
        $actor = $actorUserId > 0 ? $uRepo->findById($actorUserId) : null;
        if ($actor === null || !$actor->isActive || $actor->isAnonymized) {
            throw new AuthorizationException('Zugriff verweigert: Kein aktives Benutzerkonto für die Vorlagenverwaltung.');
        }
        $perms = $actor->isSystemAdmin() ? [] : $uRepo->findPermissionSlugsByRoleId($actor->roleId);
        $this->scopeService->assertCanLeadCenter(
            userId:             $actor->id,
            roleSlug:           $actor->roleSlug,
            serviceCenterId:    $serviceCenterId,
            requiredPermission: 'template.manage',
            permissions:        $perms,
            isReadOnlyRevisor:  $actor->role->isReadOnly(),
        );
    }
}
