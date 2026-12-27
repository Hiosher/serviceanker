<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\Core\LocaleContext;
use App\Core\Translator;
use App\DTOs\ExportDocumentDto;
use App\DTOs\ExportExecutionRequestDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\ExportFormat;
use App\Repositories\AuditLogRepository;
use App\Repositories\ImportExportTemplateRepository;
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
        $rawRows = $handler->getExportData($template->entityType, $dto->filters);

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
}
