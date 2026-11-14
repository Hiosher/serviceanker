<?php
declare(strict_types=1);

namespace App\Services\Cmdb;

use App\DTOs\ConnectionTestResultDto;
use App\DTOs\ExternalAssetDto;

/**
 * Vertrags-Schnittstelle für externe CMDB-Konnektoren (F-045, z. B. i-doit).
 *
 * Kapselt Verbindungstest, Pull-Synchronisation (Listen- und Einzelabruf),
 * Attribut-Write-Back sowie die Erzeugung direkter Web-UI-Deep-Links zum Drittsystem.
 */
interface ExternalCmdbAdapterInterface
{
    public function testConnection(): ConnectionTestResultDto;

    /**
     * @param array<string, mixed> $criteria
     * @return list<ExternalAssetDto>
     */
    public function fetchAssets(array $criteria = []): array;

    public function fetchAssetDetails(string $externalId): ?ExternalAssetDto;

    /**
     * @param array<string, mixed> $attributes
     */
    public function pushAttributeChanges(string $externalId, array $attributes): bool;

    public function buildDeepLink(string $externalId): string;
}

