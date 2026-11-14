<?php
declare(strict_types=1);

namespace App\Services\ImportExport;

use App\Enums\ImportExportDomain;
use App\Enums\ImportMode;

/**
 * Strategie-Schnittstelle für domänenspezifische Import- und Export-Handler (F-019).
 *
 * Kapselt Feldschemata, Identifikator-Abgleich, Einzelzeilen-Validierung sowie
 * die Schreib- und Leseoperationen einer Fachdomäne (z. B. CMDB oder IRM).
 */
interface DomainImportExportHandlerInterface
{
    public function getDomain(): ImportExportDomain;

    /**
     * @return array<string, string> entity_type => Label
     */
    public function getSupportedEntities(): array;

    /**
     * @return array<string, array{label: string, type: string, required: bool, is_identifier?: bool, options?: array}>
     */
    public function getAvailableFields(string $entityType): array;

    /**
     * Validiert eine gemappte Zeile im Speicher.
     *
     * @param string $entityType
     * @param array<string, mixed> $data
     * @param string|null $matchingKey
     * @param ImportMode $mode
     * @return ValidationResultDto
     */
    public function validateRow(string $entityType, array $data, ?string $matchingKey, ImportMode $mode): ValidationResultDto;

    /**
     * Ermittelt, ob ein Datensatz mit dem Matching-Key bereits existiert.
     */
    public function findExistingIdentifier(string $entityType, string $matchingKey, mixed $value): ?int;

    /**
     * @param array<string, mixed> $data
     */
    public function executeInsert(string $entityType, array $data, int $userId): int;

    /**
     * @param array<string, mixed> $data
     */
    public function executeUpdate(string $entityType, int $id, array $data, int $userId): void;

    /**
     * @param array<string, mixed>|null $filters
     * @return list<array<string, mixed>>
     */
    public function getExportData(string $entityType, ?array $filters = null): array;
}
