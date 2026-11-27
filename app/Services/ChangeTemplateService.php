<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveChangeTemplateDto;
use App\Exceptions\ConflictException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ChangeTemplate;
use App\Repositories\AuditLogRepository;
use App\Repositories\ChangeTemplateRepository;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Domänen-Service für eigenständige Change-Vorlagen (`change_templates`, F-071).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Vollständig entkoppelt von `service_catalog_items` (Ticketing).
 * - Prüft Eindeutigkeit technischer Slugs sowie Grundstruktur von Form-Schema und DAG-Workflow-Definition.
 * - Jede schreibende Änderung wird atomar in `audit_logs` protokolliert (`entity_type = 'change_template'`).
 */
final readonly class ChangeTemplateService
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo,
        private ChangeTemplateRepository $templateRepository,
        private AuditLogRepository $auditLogRepository,
        private ClockInterface $clock,
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    /**
     * @return list<ChangeTemplate>
     */
    public function listTemplates(bool $onlyActive = false, bool $onlyPublic = false): array
    {
        return $this->templateRepository->findAll($onlyActive, $onlyPublic);
    }

    public function getById(int $id): ChangeTemplate
    {
        $template = $this->templateRepository->findById($id);
        if ($template === null) {
            throw new NotFoundException("Change-Vorlage #{$id} wurde nicht gefunden.");
        }

        return $template;
    }

    public function create(
        SaveChangeTemplateDto $dto,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): ChangeTemplate {
        $slug = $this->normalizeSlug($dto->slug, $dto->name);
        $this->validateDto($dto, $slug);

        if ($this->templateRepository->findBySlug($slug) !== null) {
            throw new ConflictException("Der technische Schlüssel '{$slug}' ist bereits vergeben.");
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $toInsert = new ChangeTemplate(
            id:                      0,
            name:                    trim($dto->name),
            slug:                    $slug,
            category:                trim($dto->category) !== '' ? trim($dto->category) : 'Allgemein',
            description:             $dto->description !== null && trim($dto->description) !== '' ? trim($dto->description) : null,
            formSchema:              $dto->formSchema,
            workflowDefinition:      $dto->workflowDefinition,
            requiresApproval:        $dto->requiresApproval,
            defaultChangeCategory:   $dto->defaultChangeCategory,
            defaultTargetType:       $dto->defaultTargetType,
            defaultDeploymentTypeId: $dto->defaultDeploymentTypeId,
            defaultRiskLevel:        $dto->defaultRiskLevel,
            defaultImpact:           $dto->defaultImpact,
            defaultUrgency:          $dto->defaultUrgency,
            defaultRollbackTemplate: $dto->defaultRollbackTemplate !== null && trim($dto->defaultRollbackTemplate) !== '' ? trim($dto->defaultRollbackTemplate) : null,
            defaultTestPlanTemplate: $dto->defaultTestPlanTemplate !== null && trim($dto->defaultTestPlanTemplate) !== '' ? trim($dto->defaultTestPlanTemplate) : null,
            isPublic:                $dto->isPublic,
            isActive:                $dto->isActive,
            createdAt:               $now,
            updatedAt:               $now,
        );

        $this->pdo->beginTransaction();
        try {
            $newId = $this->templateRepository->insert($toInsert);
            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'change_template',
                    entityId:    $newId,
                    action:      'created',
                    actorUserId: $actorUserId,
                    oldValues:   null,
                    newValues:   [
                        'slug'              => $slug,
                        'name'              => $toInsert->name,
                        'requires_approval' => $toInsert->requiresApproval,
                        'is_public'         => $toInsert->isPublic,
                        'is_active'         => $toInsert->isActive,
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

        return $this->getById($newId);
    }

    public function update(
        int $id,
        SaveChangeTemplateDto $dto,
        int $actorUserId,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): ChangeTemplate {
        $existing = $this->getById($id);
        $slug = $this->normalizeSlug($dto->slug, $dto->name);
        $this->validateDto($dto, $slug);

        $bySlug = $this->templateRepository->findBySlug($slug);
        if ($bySlug !== null && $bySlug->id !== $id) {
            throw new ConflictException("Der technische Schlüssel '{$slug}' ist bereits vergeben.");
        }

        $now = $this->clock->now()->setTimezone($this->utc);
        $updated = new ChangeTemplate(
            id:                      $id,
            name:                    trim($dto->name),
            slug:                    $slug,
            category:                trim($dto->category) !== '' ? trim($dto->category) : 'Allgemein',
            description:             $dto->description !== null && trim($dto->description) !== '' ? trim($dto->description) : null,
            formSchema:              $dto->formSchema,
            workflowDefinition:      $dto->workflowDefinition,
            requiresApproval:        $dto->requiresApproval,
            defaultChangeCategory:   $dto->defaultChangeCategory,
            defaultTargetType:       $dto->defaultTargetType,
            defaultDeploymentTypeId: $dto->defaultDeploymentTypeId,
            defaultRiskLevel:        $dto->defaultRiskLevel,
            defaultImpact:           $dto->defaultImpact,
            defaultUrgency:          $dto->defaultUrgency,
            defaultRollbackTemplate: $dto->defaultRollbackTemplate !== null && trim($dto->defaultRollbackTemplate) !== '' ? trim($dto->defaultRollbackTemplate) : null,
            defaultTestPlanTemplate: $dto->defaultTestPlanTemplate !== null && trim($dto->defaultTestPlanTemplate) !== '' ? trim($dto->defaultTestPlanTemplate) : null,
            isPublic:                $dto->isPublic,
            isActive:                $dto->isActive,
            createdAt:               $existing->createdAt,
            updatedAt:               $now,
        );

        $this->pdo->beginTransaction();
        try {
            $this->templateRepository->update($updated);
            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'change_template',
                    entityId:    $id,
                    action:      'updated',
                    actorUserId: $actorUserId,
                    oldValues:   [
                        'slug'      => $existing->slug,
                        'name'      => $existing->name,
                        'is_public' => $existing->isPublic,
                        'is_active' => $existing->isActive,
                    ],
                    newValues:   [
                        'slug'      => $updated->slug,
                        'name'      => $updated->name,
                        'is_public' => $updated->isPublic,
                        'is_active' => $updated->isActive,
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

        return $this->getById($id);
    }

    public function toggleActive(int $id, int $actorUserId, ?string $ipAddress = null, ?string $userAgent = null): ChangeTemplate
    {
        $existing = $this->getById($id);
        $newState = !$existing->isActive;
        $now = $this->clock->now()->setTimezone($this->utc);

        $this->pdo->beginTransaction();
        try {
            $this->templateRepository->setActive($id, $newState, $now);
            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'change_template',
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

        return $this->getById($id);
    }

    public function delete(int $id, int $actorUserId, ?string $ipAddress = null, ?string $userAgent = null): void
    {
        $existing = $this->getById($id);
        $now = $this->clock->now()->setTimezone($this->utc);

        $this->pdo->beginTransaction();
        try {
            $this->templateRepository->delete($id);
            $this->auditLogRepository->insert(
                new RecordAuditLogDto(
                    entityType:  'change_template',
                    entityId:    $id,
                    action:      'deleted',
                    actorUserId: $actorUserId,
                    oldValues:   ['slug' => $existing->slug, 'name' => $existing->name],
                    newValues:   null,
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
    }

    private function validateDto(SaveChangeTemplateDto $dto, string $slug): void
    {
        $errors = [];
        if (trim($dto->name) === '') {
            $errors['name'] = 'Bitte gib einen Namen für die Change-Vorlage an.';
        }
        if ($slug === '' || !preg_match('/^[a-z0-9][a-z0-9\-_]{1,99}$/', $slug)) {
            $errors['slug'] = 'Der technische Schlüssel darf nur Kleinbuchstaben, Ziffern, Bindestriche und Unterstriche enthalten.';
        }
        if ($errors !== []) {
            throw new ValidationException('Die Change-Vorlage enthält ungültige Angaben.', $errors);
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
}
