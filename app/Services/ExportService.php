<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\LocaleContext;
use App\Core\Translator;
use App\DTOs\AdHocExportRequestDto;
use App\DTOs\ExportDocumentDto;
use App\DTOs\ExportExecutionRequestDto;
use App\DTOs\FieldMappingItemDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\SaveImportExportTemplateDto;
use App\Enums\ExportFormat;
use App\Enums\ImportExportType;
use App\Repositories\AuditLogRepository;
use App\Repositories\ImportExportTemplateRepository;
use App\Services\ImportExport\DomainImportExportCapabilitiesInterface;
use App\Services\ImportExport\ImportExportRegistry;
use InvalidArgumentException;

/**
 * Domänen-Service für den vorlagenbasierten Datenexport aus CMDB und IRM (F-019).
 *
 * Transformiert die vom zuständigen `DomainImportExportHandlerInterface` gelieferten Rohdaten
 * gemäß den Feldzuordnungen der Vorlage wahlweise in formatiertes JSON oder eine
 * Excel-kompatible Semikolon-CSV (inkl. UTF-8 BOM `\xEF\xBB\xBF`) und protokolliert
 * jeden Exportvorgang im Audit-Trail.
 */
final class ExportService
{
    public function __construct(
        private ImportExportTemplateRepository $templateRepository,
        private ImportExportRegistry $registry,
        private AuditLogRepository $auditLogRepository,
        private ClockInterface $clock
    ) {}

    public function generateExport(ExportExecutionRequestDto $dto, ?string $locale = null): ExportDocumentDto
    {
        if ($locale !== null) {
            return LocaleContext::runWithLocale($locale, fn(): ExportDocumentDto => $this->generateExport($dto));
        }

        $template = $this->templateRepository->findById($dto->templateId);
        if ($template === null) {
            throw new InvalidArgumentException(Translator::trans('pdf.export.template_not_found', ['id' => $dto->templateId]));
        }
        // SA-L03: Vorlagentyp strikt auf EXPORT prüfen
        if ($template->type !== \App\Enums\ImportExportType::EXPORT) {
            throw new InvalidArgumentException('Die gewählte Vorlage ist keine Export-Vorlage.');
        }

        $handler = $this->registry->getHandler($template->domain);
        $effectiveFilters = $this->mergeAndSanitizeFilters(
            $handler,
            $template->entityType,
            $template->filterCriteria,
            $dto->filters,
        );
        $rawRows = $handler->getExportData($template->entityType, $effectiveFilters !== [] ? $effectiveFilters : null);

        // Mapped Rows erstellen
        $mappedRows = [];
        $headerColumns = [];

        foreach ($template->fieldMappings as $mapping) {
            $headerColumns[$mapping->targetField] = $mapping->sourceColumn;
        }

        // Falls keine spezifischen Mappings hinterlegt wurden, alle Spalten der ersten Zeile nehmen
        if (empty($headerColumns) && !empty($rawRows)) {
            foreach (array_keys($rawRows[0]) as $k) {
                $headerColumns[$k] = $k;
            }
        }

        foreach ($rawRows as $row) {
            $mapped = [];
            foreach ($headerColumns as $targetField => $sourceCol) {
                $mapped[$sourceCol] = $row[$targetField] ?? '';
            }
            $mappedRows[] = $mapped;
        }

        $timestamp = $this->clock->now()->format('Ymd_His');
        $baseName = preg_replace('/[^a-zA-Z0-9_\.-]/', '_', $template->name);

        if ($template->format === ExportFormat::JSON) {
            $content = json_encode($mappedRows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            $filename = "{$baseName}_{$timestamp}.json";
            $mimeType = 'application/json; charset=UTF-8';
        } else {
            // CSV mit Semikolon & UTF-8 BOM
            $fp = fopen('php://memory', 'r+b');
            fwrite($fp, pack('H*', 'EFBBBF')); // Excel-kompatibles UTF-8 BOM

            // Header
            fputcsv($fp, \App\Core\CsvSafetyHelper::sanitizeRow(array_values($headerColumns)), ';', '"', '');

            foreach ($mappedRows as $row) {
                fputcsv($fp, \App\Core\CsvSafetyHelper::sanitizeRow(array_values($row)), ';', '"', '');
            }

            rewind($fp);
            $content = stream_get_contents($fp);
            fclose($fp);

            $filename = "{$baseName}_{$timestamp}.csv";
            $mimeType = 'text/csv; charset=UTF-8';
        }

        // Audit-Log schreiben
        $this->auditLogRepository->insert(
            new RecordAuditLogDto(
                actorUserId: $dto->userId,
                entityType: 'export_job',
                entityId: $template->id,
                action: 'export_generated',
                oldValues: null,
                newValues: [
                    'template'   => $template->name,
                    'domain'     => $template->domain->value,
                    'format'     => $template->format->value,
                    'rows_count' => count($mappedRows),
                    'filename'   => $filename,
                ]
            ),
            $this->clock->now()
        );

        return new ExportDocumentDto(
            filename: $filename,
            mimeType: $mimeType,
            content: (string) $content,
            sizeBytes: strlen((string) $content)
        );
    }

    /**
     * Erzeugt einen vorlagenfreien Schnell-Export inkl. Spaltenauswahl, validierter Filter
     * und optionalem Speichern als wiederverwendbare Export-Vorlage (F-134).
     */
    public function generateAdHocExport(
        AdHocExportRequestDto $dto,
        ?ImportExportTemplateService $templateService = null,
        ?string $locale = null,
    ): ExportDocumentDto {
        if ($locale !== null) {
            return LocaleContext::runWithLocale($locale, fn(): ExportDocumentDto => $this->generateAdHocExport($dto, $templateService));
        }

        $handler = $this->registry->getHandler($dto->domain);
        $supported = $handler->getSupportedEntities();
        if (!array_key_exists($dto->entityType, $supported)) {
            throw new InvalidArgumentException("Ungültiges Zielobjekt '{$dto->entityType}' für Fachbereich '{$dto->domain->value}'.");
        }

        $availableFields = $handler->getAvailableFields($dto->entityType);
        $headerColumns = [];
        foreach ($dto->selectedFields as $fieldKey) {
            $cleanKey = trim((string) $fieldKey);
            if ($cleanKey !== '' && array_key_exists($cleanKey, $availableFields)) {
                $headerColumns[$cleanKey] = $cleanKey;
            }
        }
        if ($headerColumns === []) {
            foreach ($availableFields as $key => $_meta) {
                $headerColumns[(string) $key] = (string) $key;
            }
        }

        $effectiveFilters = $this->mergeAndSanitizeFilters($handler, $dto->entityType, null, $dto->filters);

        $savedTemplateId = null;
        if ($dto->saveAsTemplate && $templateService !== null) {
            $tplName = trim((string) ($dto->templateName ?? ''));
            if ($tplName === '') {
                $tplName = $supported[$dto->entityType] . ' Export';
            }
            $mappings = [];
            foreach ($headerColumns as $targetField => $sourceCol) {
                $mappings[] = new FieldMappingItemDto(
                    sourceColumn: $sourceCol,
                    targetField:  $targetField,
                    defaultValue: null,
                    isRequired:   false,
                    isIdentifier: !empty($availableFields[$targetField]['is_identifier']),
                );
            }
            $savedTemplateId = $templateService->saveTemplate(new SaveImportExportTemplateDto(
                id:             null,
                name:           $tplName,
                type:           ImportExportType::EXPORT,
                domain:         $dto->domain,
                entityType:     $dto->entityType,
                format:         $dto->format,
                matchingKey:    null,
                fieldMappings:  $mappings,
                filterCriteria: $effectiveFilters !== [] ? $effectiveFilters : null,
                description:    $dto->templateDescription,
                createdBy:      $dto->userId,
            ));
        }

        $rawRows = $handler->getExportData($dto->entityType, $effectiveFilters !== [] ? $effectiveFilters : null);
        $mappedRows = [];
        foreach ($rawRows as $row) {
            $mapped = [];
            foreach ($headerColumns as $targetField => $sourceCol) {
                $mapped[$sourceCol] = $row[$targetField] ?? '';
            }
            $mappedRows[] = $mapped;
        }

        $timestamp = $this->clock->now()->format('Ymd_His');
        $baseName = preg_replace('/[^a-zA-Z0-9_\.-]/', '_', $dto->domain->value . '_' . $dto->entityType) ?: 'export';

        if ($dto->format === ExportFormat::JSON) {
            $content = (string) json_encode($mappedRows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            $filename = "{$baseName}_{$timestamp}.json";
            $mimeType = 'application/json; charset=UTF-8';
        } else {
            $fp = fopen('php://memory', 'r+b');
            fwrite($fp, pack('H*', 'EFBBBF'));
            fputcsv($fp, \App\Core\CsvSafetyHelper::sanitizeRow(array_values($headerColumns)), ';', '"', '');
            foreach ($mappedRows as $row) {
                fputcsv($fp, \App\Core\CsvSafetyHelper::sanitizeRow(array_values($row)), ';', '"', '');
            }
            rewind($fp);
            $content = (string) stream_get_contents($fp);
            fclose($fp);

            $filename = "{$baseName}_{$timestamp}.csv";
            $mimeType = 'text/csv; charset=UTF-8';
        }

        $this->auditLogRepository->insert(
            new RecordAuditLogDto(
                actorUserId: $dto->userId,
                entityType:  'export_job',
                entityId:    $savedTemplateId ?? 0,
                action:      'ad_hoc_export_generated',
                oldValues:   null,
                newValues:   [
                    'domain'            => $dto->domain->value,
                    'entity_type'       => $dto->entityType,
                    'format'            => $dto->format->value,
                    'columns'           => array_keys($headerColumns),
                    'filters'           => $effectiveFilters,
                    'rows_count'        => count($mappedRows),
                    'filename'          => $filename,
                    'saved_template_id' => $savedTemplateId,
                ]
            ),
            $this->clock->now()
        );

        return new ExportDocumentDto(
            filename:  $filename,
            mimeType:  $mimeType,
            content:   $content,
            sizeBytes: strlen($content)
        );
    }

    /**
     * Führt gespeicherte Vorlagen-Filter mit Laufzeit-Filtern zusammen und validiert gegen das Filter-Schema.
     *
     * @param array<string, mixed>|null $templateFilters
     * @param array<string, mixed>|null $runtimeFilters
     * @return array<string, mixed>
     */
    private function mergeAndSanitizeFilters(
        \App\Services\ImportExport\DomainImportExportHandlerInterface $handler,
        string $entityType,
        ?array $templateFilters,
        ?array $runtimeFilters,
    ): array {
        $merged = [];
        if (is_array($templateFilters)) {
            foreach ($templateFilters as $k => $v) {
                $strVal = is_scalar($v) ? trim((string) $v) : '';
                if ($strVal !== '') {
                    $merged[(string) $k] = $strVal;
                }
            }
        }
        if (is_array($runtimeFilters)) {
            foreach ($runtimeFilters as $k => $v) {
                $strVal = is_scalar($v) ? trim((string) $v) : '';
                if ($strVal !== '') {
                    $merged[(string) $k] = $strVal;
                }
            }
        }

        if ($merged === [] || !($handler instanceof DomainImportExportCapabilitiesInterface)) {
            return $merged;
        }

        $defs = $handler->getExportFilterDefinitions($entityType);
        $clean = [];
        foreach ($merged as $key => $val) {
            if (!isset($defs[$key])) {
                continue;
            }
            $def = $defs[$key];
            if (($def['type'] ?? 'text') === 'select' && isset($def['options']) && is_array($def['options'])) {
                if (!array_key_exists($val, $def['options'])) {
                    continue;
                }
            }
            $clean[$key] = $val;
        }
        return $clean;
    }
}
