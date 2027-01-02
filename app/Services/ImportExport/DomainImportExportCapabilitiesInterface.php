<?php
declare(strict_types=1);

namespace App\Services\ImportExport;

/**
 * Optionale Erweiterungs-Schnittstelle für Fachbereichs-Handler mit Quick-UX-Fähigkeiten (F-134).
 *
 * Hält `DomainImportExportHandlerInterface` vollständig rückwärtskompatibel und liefert:
 * - Export-Filterschemata (Typ, Label, erlaubte Optionen) für Export-Center und Vorlagen-Editor,
 * - realistische Musterzeilen für 1-Klick-Beispiel-CSVs/-JSONs,
 * - DE/EN-Feld-Synonyme für das automatische Spalten-Mapping im Schnell-Import,
 * - den empfohlenen Standard-Identifikator (Matching-Key) je Zielobjekt.
 */
interface DomainImportExportCapabilitiesInterface
{
    /**
     * Liefert die verfügbaren Export-Filterdefinitionen je Zielobjekt.
     *
     * @return array<string, array{
     *     label: string,
     *     type: 'select'|'boolean'|'text',
     *     options?: array<string, string>,
     *     placeholder?: string
     * }>
     */
    public function getExportFilterDefinitions(string $entityType): array;

    /**
     * Liefert 1–2 realistische Beispiel-Datensätze (Feld-Key => Beispielwert) für Musterdateien.
     *
     * @return list<array<string, mixed>>
     */
    public function getSampleRows(string $entityType): array;

    /**
     * Liefert optionale DE/EN-Spalten-Synonyme je Zielfeld-Key für das Auto-Mapping.
     *
     * @return array<string, list<string>>
     */
    public function getFieldAliases(string $entityType): array;

    /**
     * Liefert den empfohlenen Standard-Matching-Key eines Zielobjekts (z. B. 'asset_tag', 'code').
     */
    public function getDefaultMatchingKey(string $entityType): ?string;
}
