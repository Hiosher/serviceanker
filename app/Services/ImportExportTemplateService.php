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
        private ImportExportRegistry $registry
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

        if ($dto->id !== null) {
            $this->templateRepository->update($dto);
            return $dto->id;
        }

        return $this->templateRepository->insert($dto);
    }

    public function deleteTemplate(int $id): bool
    {
        return $this->templateRepository->delete($id);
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
}
