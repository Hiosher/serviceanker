<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\CsvSafetyHelper;
use App\DTOs\ExportDocumentDto;
use App\Enums\ExportFormat;
use App\Enums\ImportExportDomain;
use App\Models\ImportExportTemplate;
use App\Services\ImportExport\DomainImportExportCapabilitiesInterface;
use App\Services\ImportExport\ImportExportRegistry;
use InvalidArgumentException;

/**
 * Erzeugt schema-konforme CSV- und JSON-Musterdateien für Zielobjekte und Import-Vorlagen (F-134).
 *
 * Alle CSV-Musterdateien nutzen UTF-8-BOM, Semikolon-Trennzeichen und `CsvSafetyHelper::sanitizeRow()`
 * (`escape: ''`) für sicheren, sofortigen Excel-/LibreOffice-Import ohne Formelinjektion.
 */
final readonly class DataSampleGeneratorService
{
    public function __construct(
        private ImportExportRegistry $registry,
    ) {}

    public function generateForEntity(
        ImportExportDomain $domain,
        string $entityType,
        ExportFormat $format = ExportFormat::CSV,
    ): ExportDocumentDto {
        $handler = $this->registry->getHandler($domain);
        $supported = $handler->getSupportedEntities();
        if (!array_key_exists($entityType, $supported)) {
            throw new InvalidArgumentException("Ungültiges Zielobjekt '{$entityType}' für Fachbereich '{$domain->value}'.");
        }

        $fields = $handler->getAvailableFields($entityType);
        $headers = [];
        foreach ($fields as $key => $_meta) {
            $headers[(string) $key] = (string) $key;
        }

        $sampleRows = $this->resolveSampleRows($handler, $entityType, $fields);
        $baseName = 'sample_' . $domain->value . '_' . $entityType;

        return $this->renderDocument($baseName, $format, $headers, $sampleRows);
    }

    public function generateForTemplate(ImportExportTemplate $template): ExportDocumentDto
    {
        $handler = $this->registry->getHandler($template->domain);
        $fields = $handler->getAvailableFields($template->entityType);
        $rawSampleRows = $this->resolveSampleRows($handler, $template->entityType, $fields);

        $headers = [];
        foreach ($template->fieldMappings as $mapping) {
            $headers[$mapping->targetField] = $mapping->sourceColumn;
        }
        if ($headers === []) {
            foreach ($fields as $key => $_meta) {
                $headers[(string) $key] = (string) $key;
            }
        }

        $baseName = 'sample_' . (preg_replace('/[^a-zA-Z0-9_-]/', '_', $template->name) ?: $template->entityType);
        return $this->renderDocument($baseName, $template->format, $headers, $rawSampleRows);
    }

    /**
     * @param array<string, array{label: string, type: string, required: bool, is_identifier?: bool, options?: array}> $fields
     * @return list<array<string, mixed>>
     */
    private function resolveSampleRows(
        \App\Services\ImportExport\DomainImportExportHandlerInterface $handler,
        string $entityType,
        array $fields,
    ): array {
        if ($handler instanceof DomainImportExportCapabilitiesInterface) {
            $rows = $handler->getSampleRows($entityType);
            if ($rows !== []) {
                return $rows;
            }
        }

        $row = [];
        foreach ($fields as $key => $meta) {
            $type = (string) ($meta['type'] ?? 'string');
            $options = $meta['options'] ?? [];
            if ($type === 'enum' && is_array($options) && $options !== []) {
                $first = reset($options);
                $row[$key] = is_string($first) ? $first : '';
            } elseif ($type === 'boolean') {
                $row[$key] = '1';
            } elseif ($type === 'integer' || $type === 'number') {
                $row[$key] = '1';
            } else {
                $row[$key] = 'example_' . $key;
            }
        }
        return [$row];
    }

    /**
     * @param array<string, string> $targetToHeader
     * @param list<array<string, mixed>> $rawRows
     */
    private function renderDocument(
        string $baseName,
        ExportFormat $format,
        array $targetToHeader,
        array $rawRows,
    ): ExportDocumentDto {
        $mappedRows = [];
        foreach ($rawRows as $rawRow) {
            $mapped = [];
            foreach ($targetToHeader as $targetKey => $headerCol) {
                $mapped[$headerCol] = $rawRow[$targetKey] ?? '';
            }
            $mappedRows[] = $mapped;
        }

        $safeBase = substr((string) (preg_replace('/[^a-zA-Z0-9_-]/', '_', $baseName) ?: 'sample'), 0, 80);

        if ($format === ExportFormat::JSON) {
            $content = (string) json_encode($mappedRows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            return new ExportDocumentDto(
                filename:  $safeBase . '.json',
                mimeType:  'application/json; charset=UTF-8',
                content:   $content,
                sizeBytes: strlen($content),
            );
        }

        $fp = fopen('php://memory', 'r+b');
        fwrite($fp, pack('H*', 'EFBBBF'));
        fputcsv($fp, CsvSafetyHelper::sanitizeRow(array_values($targetToHeader)), ';', '"', '');
        foreach ($mappedRows as $row) {
            fputcsv($fp, CsvSafetyHelper::sanitizeRow(array_values($row)), ';', '"', '');
        }
        rewind($fp);
        $content = (string) stream_get_contents($fp);
        fclose($fp);

        return new ExportDocumentDto(
            filename:  $safeBase . '.csv',
            mimeType:  'text/csv; charset=UTF-8',
            content:   $content,
            sizeBytes: strlen($content),
        );
    }
}
