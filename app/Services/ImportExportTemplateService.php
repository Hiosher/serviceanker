<?php
declare(strict_types=1);

namespace App\Services;

use App\DTOs\SaveImportExportTemplateDto;
use App\Enums\ImportExportDomain;
use App\Enums\ImportExportType;
use App\Models\ImportExportTemplate;
use App\Repositories\ImportExportTemplateRepository;
use App\Services\ImportExport\ImportExportRegistry;
use InvalidArgumentException;

/**
 * Domänen-Service zur Verwaltung wiederverwendbarer Feldzuordnungs-Vorlagen für den Datenimport und -export (F-019).
 */
final class ImportExportTemplateService
{
    public function __construct(
        private ImportExportTemplateRepository $templateRepository,
        private ImportExportRegistry $registry,
        private ?\App\Repositories\AuditLogRepository $auditLogRepository = null,
    ) {}

    public function getTemplate(int $id): ?ImportExportTemplate
    {
        return $this->templateRepository->findById($id);
    }

    /**
     * @return list<ImportExportTemplate>
     */
    public function listTemplates(?ImportExportDomain $domain = null, ?ImportExportType $type = null): array
    {
        return $this->templateRepository->findAll($domain, $type);
    }

    public function saveTemplate(SaveImportExportTemplateDto $dto): int
    {
        if (trim($dto->name) === '') {
            throw new InvalidArgumentException("Der Vorlagenname darf nicht leer sein.");
        }

        if (empty($dto->fieldMappings)) {
            throw new InvalidArgumentException("Mindestens eine Feldzuordnung muss definiert sein.");
        }

        // SA-L03: Entitätstyp und Zielfelder gegen den Domänen-Handler validieren
        $handler = $this->registry->getHandler($dto->domain);
        $supportedEntities = $handler->getSupportedEntities();
        if (!array_key_exists($dto->entityType, $supportedEntities)) {
            throw new InvalidArgumentException("Ungültiger Entitätstyp '{$dto->entityType}' für Domäne '{$dto->domain->value}'.");
        }
        $availableFields = $handler->getAvailableFields($dto->entityType);
        foreach ($dto->fieldMappings as $mapping) {
            if (!array_key_exists($mapping->targetField, $availableFields)) {
                throw new InvalidArgumentException("Ungültiges Zielfeld '{$mapping->targetField}' für Entität '{$dto->entityType}'.");
            }
        }

        $isUpdate = $dto->id !== null;
        if ($isUpdate) {
            $this->templateRepository->update($dto);
            $templateId = $dto->id;
        } else {
            $templateId = $this->templateRepository->insert($dto);
        }

        if ($this->auditLogRepository !== null) {
            try {
                $this->auditLogRepository->insert(new \App\DTOs\RecordAuditLogDto(
                    actorUserId: $dto->createdBy,
                    entityType:  'import_export_template',
                    entityId:    $templateId,
                    action:      $isUpdate ? 'template_updated' : 'template_created',
                    oldValues:   null,
                    newValues:   [
                        'name'        => $dto->name,
                        'type'        => $dto->type->value,
                        'domain'      => $dto->domain->value,
                        'entity_type' => $dto->entityType,
                        'format'      => $dto->format->value,
                    ],
                ));
            } catch (\Throwable) {
            }
        }

        return $templateId;
    }

    public function deleteTemplate(int $id, int $actorUserId = 0): bool
    {
        $existing = $this->templateRepository->findById($id);
        $deleted = $this->templateRepository->delete($id);
        if ($deleted && $this->auditLogRepository !== null) {
            try {
                $this->auditLogRepository->insert(new \App\DTOs\RecordAuditLogDto(
                    actorUserId: $actorUserId > 0 ? $actorUserId : null,
                    entityType:  'import_export_template',
                    entityId:    $id,
                    action:      'template_deleted',
                    oldValues:   $existing !== null ? ['name' => $existing->name, 'domain' => $existing->domain->value] : null,
                    newValues:   null,
                ));
            } catch (\Throwable) {
            }
        }
        return $deleted;
    }

    /**
     * @return array<string, array{label: string, type: string, required: bool, is_identifier?: bool, options?: array}>
     */
    public function getAvailableFields(ImportExportDomain $domain, string $entityType): array
    {
        $handler = $this->registry->getHandler($domain);
        return $handler->getAvailableFields($entityType);
    }

    /**
     * @return array<string, string>
     */
    public function getSupportedEntities(ImportExportDomain $domain): array
    {
        $handler = $this->registry->getHandler($domain);
        return $handler->getSupportedEntities();
    }

    /**
     * @return array<string, array{label: string, type: 'select'|'boolean'|'text', options?: array<string, string>, placeholder?: string}>
     */
    public function getExportFilterDefinitions(ImportExportDomain $domain, string $entityType): array
    {
        $handler = $this->registry->getHandler($domain);
        if ($handler instanceof \App\Services\ImportExport\DomainImportExportCapabilitiesInterface) {
            return $handler->getExportFilterDefinitions($entityType);
        }
        return [];
    }

    public function getDefaultMatchingKey(ImportExportDomain $domain, string $entityType): ?string
    {
        $handler = $this->registry->getHandler($domain);
        if ($handler instanceof \App\Services\ImportExport\DomainImportExportCapabilitiesInterface) {
            return $handler->getDefaultMatchingKey($entityType);
        }
        foreach ($handler->getAvailableFields($entityType) as $key => $meta) {
            if (!empty($meta['is_identifier'])) {
                return (string) $key;
            }
        }
        return null;
    }

    /**
     * @return list<ImportExportDomain>
     */
    public function getRegisteredDomains(): array
    {
        return $this->registry->getRegisteredDomains();
    }
}
