<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\CmdbDiscoveryPayloadDto;
use App\DTOs\CreateCmdbApiKeyDto;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\UpdateCmdbApiKeyDto;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Exceptions\AuthorizationException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\CmdbApiKey;
use App\Models\ConfigurationItem;
use App\Models\CustomCiType;
use App\Repositories\AuditLogRepository;
use App\Repositories\CiPolicyRepository;
use App\Repositories\CmdbApiKeyRepository;
use App\Repositories\CmdbRepository;
use App\Repositories\CmdbTypeTemplateRepository;
use PDO;
use Throwable;

/**
 * Domänen-Service für die agentenlose CMDB-Discovery-API und Scanner-Schlüsselverwaltung (F-013).
 *
 * Verantwortlichkeiten & Invarianten:
 * - Verwaltet API-Schlüssel (`sa_disc_...`), speichert ausschließlich deren SHA-256-Hash und erzwingt
 *   optionale CI-Typ-Einschränkungen (`allowedCiTypes`) pro Scanner.
 * - Korreliert eingehende Einzel- oder Batch-Payloads deterministisch in 4 Stufen:
 *   `1. Asset-Tag -> 2. CI-Nummer -> 3. Seriennummer -> 4. MAC-Adresse`.
 * - Protokolliert im Audit-Trail nur echte Feldänderungen (kein Rauschen bei reinen Heartbeat-Syncs)
 *   und triggert bei Abweichungen automatisch den `CiDriftDetectionService` (`F-044`).
 */
final readonly class CmdbDiscoveryService
{
    private CmdbNumberingService $numberingService;

    public function __construct(
        private PDO $pdo,
        private CmdbRepository $cmdbRepository,
        private CmdbApiKeyRepository $apiKeyRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        private ?CiDriftDetectionService $driftDetectionService = null,
        ?CmdbNumberingService $numberingService = null,
    ) {
        $this->numberingService = $numberingService ?? new CmdbNumberingService($this->pdo, $this->clock);
    }

    // =========================================================================
    // 1. API-SCHLÜSSEL-AUTHENTIFIZIERUNG & VERWALTUNG
    // =========================================================================

    /**
     * Authentifiziert einen Scanner-API-Schlüssel und aktualisiert den Zeitstempel der letzten Nutzung.
     */
    public function authenticateApiKey(?string $rawApiKey): CmdbApiKey
    {
        if ($rawApiKey === null || trim($rawApiKey) === '') {
            throw new AuthorizationException('API-Schlüssel erforderlich (Header X-API-Key oder Authorization: Bearer).', 401);
        }

        $rawKey = trim($rawApiKey);
        if (str_starts_with(strtolower($rawKey), 'bearer ')) {
            $rawKey = trim(substr($rawKey, 7));
        }

        $hash = hash('sha256', $rawKey);
        $apiKey = $this->apiKeyRepository->findByKeyHash($hash);

        if ($apiKey === null || !$apiKey->isActive) {
            // SA-AUD-L10: Einheitlicher HTTP-401-Fehler gegen Valid-Key-Status-Orakel (401 vs. 403)
            throw new AuthorizationException('Ungültiger oder deaktivierter API-Schlüssel.', 401);
        }

        // Aktualisiere last_used_at
        $this->apiKeyRepository->updateLastUsed($apiKey->id, $this->clock->now());

        return $apiKey;
    }

    /**
     * Erzwingt granulare API-Schlüssel-Scopes für Endpunkt, CI-Typ, Standort und CI-Nummernpräfix (M-03 / F-119).
     */
    public function assertApiKeyScope(CmdbApiKey $apiKey, string $endpoint, ?ConfigurationItem $targetCi = null): void
    {
        if (!$apiKey->allowsEndpoint($endpoint)) {
            throw new AuthorizationException(
                "Endpunkt '{$endpoint}' ist für diesen API-Schlüssel nicht zugelassen.",
                403
            );
        }

        if ($targetCi === null) {
            return;
        }

        if (!$apiKey->allowsCiType($targetCi->type->value)) {
            throw new AuthorizationException(
                "Ziel-CI-Typ '{$targetCi->type->value}' ist für diesen API-Schlüssel nicht zugelassen.",
                403
            );
        }

        if (!$apiKey->allowsLocation($targetCi->location)) {
            throw new AuthorizationException(
                'Standort des Ziel-CIs liegt außerhalb des zulässigen API-Schlüssel-Scopes.',
                403
            );
        }

        if (!$apiKey->allowsCiNumber($targetCi->ciNumber)) {
            throw new AuthorizationException(
                'CI-Nummer des Ziel-CIs liegt außerhalb der zulässigen Präfixe dieses API-Schlüssels.',
                403
            );
        }
    }

    /**
     * Generiert einen neuen kryptografischen API-Schlüssel für Inventarisierungsscanner.
     * @return array{key: string, apiKey: CmdbApiKey}
     */
    public function createApiKey(CreateCmdbApiKeyDto $dto, int $actorUserId): array
    {
        if (trim($dto->name) === '') {
            throw new ValidationException('Der Name des API-Schlüssels darf nicht leer sein.');
        }

        $allowedEndpoints = $this->normalizeAllowedEndpoints($dto->allowedEndpoints);
        $allowedLocations = $this->normalizeStringList($dto->allowedLocations);
        $allowedPrefixes  = $this->normalizeStringList($dto->allowedCiNumberPrefixes);

        $rawKey = 'sa_disc_' . bin2hex(random_bytes(24));
        $hash = hash('sha256', $rawKey);

        $this->pdo->beginTransaction();
        try {
            $id = $this->apiKeyRepository->insert(
                name:                    trim($dto->name),
                apiKeyHash:              $hash,
                allowedCiTypes:          $dto->allowedCiTypes,
                isActive:                $dto->isActive,
                allowedEndpoints:        $allowedEndpoints,
                allowedLocations:        $allowedLocations,
                allowedCiNumberPrefixes: $allowedPrefixes,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'cmdb_api_key',
                entityId:    $id,
                action:      'api_key_created',
                oldValues:   null,
                newValues:   [
                    'name'                       => $dto->name,
                    'allowed_ci_types'           => $dto->allowedCiTypes,
                    'allowed_endpoints'          => $allowedEndpoints,
                    'allowed_locations'          => $allowedLocations,
                    'allowed_ci_number_prefixes' => $allowedPrefixes,
                    'is_active'                  => $dto->isActive,
                ],
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));

            $this->pdo->commit();

            $created = $this->apiKeyRepository->findById($id);
            if ($created === null) {
                throw new NotFoundException("Erstellter API-Schlüssel #{$id} nicht gefunden.");
            }

            return [
                'key'    => $rawKey,
                'apiKey' => $created,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function updateApiKey(UpdateCmdbApiKeyDto $dto, int $actorUserId): CmdbApiKey
    {
        $existing = $this->apiKeyRepository->findById($dto->id);
        if ($existing === null) {
            throw new NotFoundException("API-Schlüssel #{$dto->id} nicht gefunden.");
        }

        $allowedEndpoints = $this->normalizeAllowedEndpoints($dto->allowedEndpoints);
        $allowedLocations = $this->normalizeStringList($dto->allowedLocations);
        $allowedPrefixes  = $this->normalizeStringList($dto->allowedCiNumberPrefixes);

        $this->pdo->beginTransaction();
        try {
            $this->apiKeyRepository->update(
                id:                      $dto->id,
                name:                    trim($dto->name),
                allowedCiTypes:          $dto->allowedCiTypes,
                isActive:                $dto->isActive,
                allowedEndpoints:        $allowedEndpoints,
                allowedLocations:        $allowedLocations,
                allowedCiNumberPrefixes: $allowedPrefixes,
            );

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'cmdb_api_key',
                entityId:    $dto->id,
                action:      'api_key_updated',
                oldValues:   [
                    'name'                       => $existing->name,
                    'allowed_ci_types'           => $existing->allowedCiTypes,
                    'allowed_endpoints'          => $existing->allowedEndpoints,
                    'allowed_locations'          => $existing->allowedLocations,
                    'allowed_ci_number_prefixes' => $existing->allowedCiNumberPrefixes,
                    'is_active'                  => $existing->isActive,
                ],
                newValues:   [
                    'name'                       => $dto->name,
                    'allowed_ci_types'           => $dto->allowedCiTypes,
                    'allowed_endpoints'          => $allowedEndpoints,
                    'allowed_locations'          => $allowedLocations,
                    'allowed_ci_number_prefixes' => $allowedPrefixes,
                    'is_active'                  => $dto->isActive,
                ],
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));

            $this->pdo->commit();

            $updated = $this->apiKeyRepository->findById($dto->id);
            if ($updated === null) {
                throw new NotFoundException("API-Schlüssel #{$dto->id} nicht gefunden.");
            }

            return $updated;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function deleteApiKey(int $id, int $actorUserId): void
    {
        $existing = $this->apiKeyRepository->findById($id);
        if ($existing === null) {
            throw new NotFoundException("API-Schlüssel #{$id} nicht gefunden.");
        }

        $this->pdo->beginTransaction();
        try {
            $this->apiKeyRepository->delete($id);

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'cmdb_api_key',
                entityId:    $id,
                action:      'api_key_deleted',
                oldValues:   [
                    'name' => $existing->name,
                ],
                newValues:   null,
                ipAddress:   '127.0.0.1',
                userAgent:   'CLI/App',
            ));

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return list<CmdbApiKey>
     */
    public function getAllApiKeys(): array
    {
        return $this->apiKeyRepository->findAll();
    }

    // =========================================================================
    // 2. DISCOVERY-INGEST & ASSET-KORRELATION
    // =========================================================================

    /**
     * Verarbeitet eingehende Discovery-Payloads (Einzel-Asset oder Batch) atomar.
     *
     * @param array<string, mixed> $payload
     * @return array{processed: int, created: int, updated: int, unchanged: int, items: list<array<string, mixed>>}
     */
    public function ingest(array $payload, ?CmdbApiKey $authenticatedKey = null, ?int $actorUserId = null): array
    {
        if ($authenticatedKey !== null) {
            $this->assertApiKeyScope($authenticatedKey, CmdbApiKey::ENDPOINT_DISCOVERY);
        }

        // Ermittle Liste von Einträgen
        $rawItems = [];
        $defaultSource = 'discovery_api';

        if (isset($payload['items']) && is_array($payload['items'])) {
            $rawItems = $payload['items'];
            $defaultSource = (string) ($payload['source'] ?? 'discovery_api');
        } elseif (isset($payload[0]) && is_array($payload[0])) {
            $rawItems = $payload;
        } else {
            // Einzel-Asset
            $rawItems = [$payload];
            $defaultSource = (string) ($payload['source'] ?? $payload['discovery_source'] ?? 'discovery_api');
        }

        if (empty($rawItems)) {
            throw new ValidationException('Keine Asset-Daten zur Inventarisierung übergeben.');
        }
        if (count($rawItems) > 500) {
            throw new ValidationException('Ein Discovery-Batch darf maximal 500 Assets umfassen.');
        }

        $now = $this->clock->now();
        $results = [];
        $createdCount = 0;
        $updatedCount = 0;
        $unchangedCount = 0;

        $this->pdo->beginTransaction();
        try {
            foreach ($rawItems as $idx => $rawItem) {
                if (!is_array($rawItem)) {
                    continue;
                }

                $dto = CmdbDiscoveryPayloadDto::fromArray($rawItem, $defaultSource);

                // CI-Typ Berechtigung prüfen falls im API-Key eingeschränkt
                if ($authenticatedKey !== null && !$authenticatedKey->allowsCiType($dto->type?->value ?? 'workstation')) {
                    $ciTypeVal = $dto->type?->value ?? 'workstation';
                    $results[] = [
                        'index'  => $idx,
                        'name'   => $dto->name,
                        'status' => 'skipped',
                        'reason' => "CI-Typ '{$ciTypeVal}' für diesen API-Schlüssel nicht zugelassen.",
                    ];
                    continue;
                }

                // Match finden (Asset-Tag, CI-Nummer, Seriennummer, MAC-Adresse)
                $matchedCi = $this->findMatchingCi($dto);

                if ($matchedCi !== null) {
                    if ($authenticatedKey !== null) {
                        if (!$authenticatedKey->allowsCiType($matchedCi->type->value)) {
                            $results[] = [
                                'index'  => $idx,
                                'name'   => $matchedCi->name,
                                'status' => 'skipped',
                                'reason' => "Ziel-CI-Typ '{$matchedCi->type->value}' für diesen API-Schlüssel nicht zugelassen.",
                            ];
                            continue;
                        }
                        if (!$authenticatedKey->allowsLocation($matchedCi->location)
                            || ($dto->location !== null && !$authenticatedKey->allowsLocation($dto->location))) {
                            $results[] = [
                                'index'  => $idx,
                                'name'   => $matchedCi->name,
                                'status' => 'skipped',
                                'reason' => 'Standort liegt außerhalb des zulässigen API-Schlüssel-Scopes.',
                            ];
                            continue;
                        }
                        if (!$authenticatedKey->allowsCiNumber($matchedCi->ciNumber)) {
                            $results[] = [
                                'index'  => $idx,
                                'name'   => $matchedCi->name,
                                'status' => 'skipped',
                                'reason' => "CI-Nummer '{$matchedCi->ciNumber}' liegt außerhalb der zulässigen Präfixe dieses API-Schlüssels.",
                            ];
                            continue;
                        }
                    }
                    // Vorhandenes CI aktualisieren
                    $res = $this->syncExistingCi($matchedCi, $dto, $now, $actorUserId);
                    if ($res['changed']) {
                        $updatedCount++;
                        if ($this->driftDetectionService !== null) {
                            $incomingDiff = [];
                            foreach ($res['changes'] as $fName => $valDiff) {
                                $incomingDiff[$fName] = is_array($valDiff) && array_key_exists('new', $valDiff) ? $valDiff['new'] : $valDiff;
                            }
                            $this->driftDetectionService->checkDiscoveryDrift($matchedCi->id, $incomingDiff);
                        }
                    } else {
                        $unchangedCount++;
                    }
                    $results[] = [
                        'index'     => $idx,
                        'ci_id'     => $matchedCi->id,
                        'ci_number' => $matchedCi->ciNumber,
                        'name'      => $matchedCi->name,
                        'status'    => $res['changed'] ? 'updated' : 'unchanged',
                        'changes'   => $res['changes'],
                    ];
                } else {
                    if ($authenticatedKey !== null) {
                        if (!$authenticatedKey->allowsLocation($dto->location)) {
                            $results[] = [
                                'index'  => $idx,
                                'name'   => $dto->name,
                                'status' => 'skipped',
                                'reason' => 'Standort liegt außerhalb des zulässigen API-Schlüssel-Scopes.',
                            ];
                            continue;
                        }
                        if (!$authenticatedKey->allowsCiNumber($dto->ciNumber)) {
                            $results[] = [
                                'index'  => $idx,
                                'name'   => $dto->name,
                                'status' => 'skipped',
                                'reason' => 'CI-Nummer liegt außerhalb der zulässigen Präfixe dieses API-Schlüssels.',
                            ];
                            continue;
                        }
                    }
                    // Neues CI anlegen
                    $newCi = $this->createDiscoveredCi($dto, $now, $actorUserId);
                    $createdCount++;
                    $results[] = [
                        'index'     => $idx,
                        'ci_id'     => $newCi->id,
                        'ci_number' => $newCi->ciNumber,
                        'name'      => $newCi->name,
                        'status'    => 'created',
                    ];
                }
            }

            $this->pdo->commit();

            // Betroffene CIs nach Discovery-Ingest gegen aktive CMDB-Policies neu bewerten (F-113)
            $touchedCiIds = [];
            foreach ($results as $item) {
                if (isset($item['ci_id']) && (int) $item['ci_id'] > 0) {
                    $touchedCiIds[] = (int) $item['ci_id'];
                }
            }
            if ($touchedCiIds !== []) {
                $this->reEvaluateCiPoliciesSafely($touchedCiIds);
            }

            return [
                'processed' => count($results),
                'created'   => $createdCount,
                'updated'   => $updatedCount,
                'unchanged' => $unchangedCount,
                'items'     => $results,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @param list<string>|null $endpoints
     * @return list<string>|null
     */
    private function normalizeAllowedEndpoints(?array $endpoints): ?array
    {
        if ($endpoints === null || $endpoints === []) {
            return null;
        }
        $clean = [];
        foreach ($endpoints as $ep) {
            $norm = strtolower(trim((string) $ep));
            if ($norm !== '' && in_array($norm, CmdbApiKey::VALID_ENDPOINTS, true) && !in_array($norm, $clean, true)) {
                $clean[] = $norm;
            }
        }
        return $clean !== [] ? $clean : null;
    }

    /**
     * @param list<string>|null $values
     * @return list<string>|null
     */
    private function normalizeStringList(?array $values): ?array
    {
        if ($values === null || $values === []) {
            return null;
        }
        $clean = [];
        foreach ($values as $v) {
            $trimmed = trim((string) $v);
            if ($trimmed !== '' && !in_array($trimmed, $clean, true)) {
                $clean[] = $trimmed;
            }
        }
        return $clean !== [] ? $clean : null;
    }

    private function findMatchingCi(CmdbDiscoveryPayloadDto $dto): ?ConfigurationItem
    {
        // 1. Suche nach asset_tag
        if ($dto->assetTag !== null && trim($dto->assetTag) !== '') {
            $ci = $this->cmdbRepository->findByAssetTag(trim($dto->assetTag));
            if ($ci !== null) {
                return $ci;
            }
        }

        // 2. Suche nach ci_number
        if ($dto->ciNumber !== null && trim($dto->ciNumber) !== '') {
            $ci = $this->cmdbRepository->findByCiNumber(trim($dto->ciNumber));
            if ($ci !== null) {
                return $ci;
            }
        }

        // 3. Suche nach Seriennummer in attributes
        if ($dto->serialNumber !== null && trim($dto->serialNumber) !== '') {
            $ci = $this->cmdbRepository->findBySerialNumber(trim($dto->serialNumber));
            if ($ci !== null) {
                return $ci;
            }
        }

        // 4. Suche nach MAC-Adresse in attributes
        if ($dto->macAddress !== null && trim($dto->macAddress) !== '') {
            $ci = $this->cmdbRepository->findByMacAddress(trim($dto->macAddress));
            if ($ci !== null) {
                return $ci;
            }
        }

        return null;
    }

    /**
     * @return array{changed: bool, changes: array<string, mixed>}
     */
    private function syncExistingCi(
        ConfigurationItem $ci,
        CmdbDiscoveryPayloadDto $dto,
        \DateTimeImmutable $now,
        ?int $actorUserId
    ): array {
        $oldAttrs = $ci->attributes ?? [];
        $newAttrs = $oldAttrs;

        if ($dto->serialNumber !== null) {
            $newAttrs['serial_number'] = $dto->serialNumber;
        }
        if ($dto->macAddress !== null) {
            $newAttrs['mac_address'] = $dto->macAddress;
        }
        if ($dto->manufacturer !== null) {
            $newAttrs['manufacturer'] = $dto->manufacturer;
        }
        if ($dto->model !== null) {
            $newAttrs['model'] = $dto->model;
        }
        if ($dto->os !== null) {
            $newAttrs['os'] = $dto->os;
        }
        if ($dto->cpu !== null) {
            $newAttrs['cpu'] = $dto->cpu;
        }
        if ($dto->ramGb !== null) {
            $newAttrs['ram_gb'] = $dto->ramGb;
        }
        if ($dto->storageGb !== null) {
            $newAttrs['storage_gb'] = $dto->storageGb;
        }
        if ($dto->rawAttributes !== null) {
            $newAttrs = array_merge($newAttrs, $dto->rawAttributes);
        }

        $updateData = [];
        $changes = [];

        // Prüfe Namensänderung
        if ($dto->name !== '' && $dto->name !== $ci->name) {
            $changes['name'] = ['old' => $ci->name, 'new' => $dto->name];
            $updateData['name'] = $dto->name;
        }

        // Prüfe IP-Adresse
        if ($dto->ipAddress !== null && $dto->ipAddress !== $ci->ipAddress) {
            $changes['ip_address'] = ['old' => $ci->ipAddress, 'new' => $dto->ipAddress];
            $updateData['ip_address'] = $dto->ipAddress;
        }

        // Prüfe Standort
        if ($dto->location !== null && $dto->location !== $ci->location) {
            $changes['location'] = ['old' => $ci->location, 'new' => $dto->location];
            $updateData['location'] = $dto->location;
        }

        // Prüfe Asset-Tag
        if ($dto->assetTag !== null && $dto->assetTag !== $ci->assetTag) {
            $changes['asset_tag'] = ['old' => $ci->assetTag, 'new' => $dto->assetTag];
            $updateData['asset_tag'] = $dto->assetTag;
        }

        // Prüfe Attribute-Änderungen
        if ($newAttrs !== $oldAttrs) {
            $changes['attributes'] = ['old' => $oldAttrs, 'new' => $newAttrs];
            $updateData['attributes'] = $newAttrs;
        }

        // Sync-Zeitstempel und Source immer aktualisieren
        $updateData['last_discovery_sync_at'] = $now;
        $updateData['discovery_source'] = $dto->discoverySource ?? 'discovery_api';

        $this->cmdbRepository->updateCiDiscovery($ci->id, $updateData);

        // Audit-Log schreiben falls fachliche Felder geändert wurden
        if (!empty($changes)) {
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId,
                entityType:  'configuration_item',
                entityId:    $ci->id,
                action:      'discovery_synced',
                oldValues:   array_map(static fn($c) => $c['old'], $changes),
                newValues:   array_map(static fn($c) => $c['new'], $changes),
                ipAddress:   $dto->ipAddress ?? '127.0.0.1',
                userAgent:   'DiscoveryScanner/' . ($dto->discoverySource ?? 'API'),
            ));
        }

        return [
            'changed' => !empty($changes),
            'changes' => $changes,
        ];
    }

    private function createDiscoveredCi(
        CmdbDiscoveryPayloadDto $dto,
        \DateTimeImmutable $now,
        ?int $actorUserId
    ): ConfigurationItem {
        $ciType = $dto->type ?? CiType::WORKSTATION;
        if ($ciType instanceof CustomCiType) {
            $tplRepo = new CmdbTypeTemplateRepository($this->pdo);
            $ciType = $tplRepo->resolveType($ciType->value) ?? CiType::WORKSTATION;
        }

        // Nummernkreis der CMDB-Typ-Vorlage nutzen (F-107), Fallback auf Discovery-Schema falls kein Muster hinterlegt ist
        $resolvedNumbers = $this->numberingService->resolveForCreate(
            ciType:             $ciType,
            providedCiNumber:   $dto->ciNumber,
            providedAssetTag:   $dto->assetTag,
            isAutomatedChannel: true,
            now:                $now,
        );

        $ciNumber = $resolvedNumbers['ci_number'];
        if ($ciNumber === null || trim($ciNumber) === '') {
            $prefix = match ($ciType) {
                CiType::SERVER        => 'CI-SRV',
                CiType::WORKSTATION   => 'CI-WS',
                CiType::NETWORK       => 'CI-NET',
                CiType::DATABASE      => 'CI-DB',
                CiType::CLOUD_SERVICE => 'CI-CLOUD',
                default               => 'CI-DEV',
            };
            $ciNumber = $prefix . '-' . $now->format('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        }
        $assetTag = $resolvedNumbers['asset_tag'];

        $attrs = [];
        if ($dto->serialNumber !== null) {
            $attrs['serial_number'] = $dto->serialNumber;
        }
        if ($dto->macAddress !== null) {
            $attrs['mac_address'] = $dto->macAddress;
        }
        if ($dto->manufacturer !== null) {
            $attrs['manufacturer'] = $dto->manufacturer;
        }
        if ($dto->model !== null) {
            $attrs['model'] = $dto->model;
        }
        if ($dto->os !== null) {
            $attrs['os'] = $dto->os;
        }
        if ($dto->cpu !== null) {
            $attrs['cpu'] = $dto->cpu;
        }
        if ($dto->ramGb !== null) {
            $attrs['ram_gb'] = $dto->ramGb;
        }
        if ($dto->storageGb !== null) {
            $attrs['storage_gb'] = $dto->storageGb;
        }
        if ($dto->rawAttributes !== null) {
            $attrs = array_merge($attrs, $dto->rawAttributes);
        }

        $id = $this->cmdbRepository->insertCi(
            ciNumber:             $ciNumber,
            name:                 $dto->name,
            type:                 $ciType,
            status:               CiStatus::OPERATIONAL,
            ownerId:              null,
            location:             $dto->location,
            ipAddress:            $dto->ipAddress,
            attributes:           !empty($attrs) ? $attrs : null,
            assetTag:             $assetTag,
            barcodeData:          $assetTag ?: $ciNumber,
            discoverySource:      $dto->discoverySource ?? 'discovery_api',
            lastDiscoverySyncAt:  $now,
        );

        $this->auditLogger->record(new RecordAuditLogDto(
            actorUserId: $actorUserId,
            entityType:  'configuration_item',
            entityId:    $id,
            action:      'discovery_created',
            oldValues:   null,
            newValues:   [
                'ci_number'        => $ciNumber,
                'name'             => $dto->name,
                'type'             => $ciType->value,
                'status'           => CiStatus::OPERATIONAL->value,
                'asset_tag'        => $assetTag,
                'discovery_source' => $dto->discoverySource ?? 'discovery_api',
            ],
            ipAddress:   $dto->ipAddress ?? '127.0.0.1',
            userAgent:   'DiscoveryScanner/' . ($dto->discoverySource ?? 'API'),
        ));

        $created = $this->cmdbRepository->findById($id);
        if ($created === null) {
            throw new NotFoundException("Neu angelegtes CI #{$id} konnte nicht gefunden werden.");
        }

        return $created;
    }

    /**
     * @param list<int> $ciIds
     */
    private function reEvaluateCiPoliciesSafely(array $ciIds): void
    {
        try {
            $policyService = new CiPolicyEvaluationService(
                policyRepository: new CiPolicyRepository($this->pdo),
                cmdbRepository:   $this->cmdbRepository,
                auditLogger:      new AuditLogRepository($this->pdo),
                pdo:              $this->pdo,
                clock:            $this->clock,
            );
            $policyService->evaluateCisByIds($ciIds);
        } catch (Throwable) {
            // Best-Effort bei isolierten Schemas ohne CMDB-Policy-Tabellen
        }
    }
}
