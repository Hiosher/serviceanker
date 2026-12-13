<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\Vulnerability\CiSoftwareComponentDto;
use App\DTOs\Vulnerability\RecorrelationRequestDto;
use App\DTOs\Vulnerability\RecorrelationResultDto;
use App\DTOs\Vulnerability\SbomImportResultDto;
use App\Enums\CiNetworkExposure;
use App\Enums\CiSecurityCriticality;
use App\Enums\SoftwareComponentSource;
use App\Enums\SystemModule;
use App\Enums\VulnerabilityCorrelationScope;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Repositories\CiSoftwareComponentRepository;
use App\Repositories\CmdbRepository;
use PDO;
use Throwable;

/**
 * Abhängigkeitsfreier SBOM-Parser & Synchronisations-Service für CycloneDX (1.4–1.6 JSON)
 * und SPDX (2.2/2.3 JSON) pro CMDB-Configuration-Item (F-081).
 *
 * Sicherheits-Invarianten:
 * - Begrenzt Payload-Größe (`MAX_SBOM_BYTES = 10 MiB`), JSON-Tiefe (`64`) und Komponenten-Anzahl (`5000`).
 * - Synchronisiert atomar mit `ci_software_components`, entfernt veraltete Einträge derselben SBOM-Quelle
 *   und dokumentiert den SHA-256-Hash im revisionssicheren Audit-Trail.
 */
final readonly class SbomImportService
{
    public const MAX_SBOM_BYTES = 10485760; // 10 MiB
    public const MAX_COMPONENTS = 5000;

    public function __construct(
        private PDO $pdo,
        private CmdbRepository $cmdbRepository,
        private CiSoftwareComponentRepository $componentRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        private ?VulnerabilityCorrelationService $correlationService = null,
        private ?VulnerabilityService $vulnerabilityService = null,
        private ?ModuleManagementService $moduleService = null,
    ) {}

    public function importSbomJson(
        int $ciId,
        string $rawJson,
        string $documentName,
        int $actorUserId = 0,
        bool $pruneMissing = true
    ): SbomImportResultDto {
        if (strlen($rawJson) > self::MAX_SBOM_BYTES) {
            throw new ValidationException('Die SBOM-Datei überschreitet das maximale Größenlimit von 10 MB.');
        }

        $ci = $this->cmdbRepository->findById($ciId);
        if ($ci === null) {
            throw new NotFoundException('Ziel-CMDB-Asset nicht gefunden.');
        }

        try {
            $decoded = json_decode($rawJson, true, 64, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new ValidationException('Ungültiges JSON-Format in der SBOM-Datei.');
        }

        if (!is_array($decoded)) {
            throw new ValidationException('SBOM-Inhalt muss ein JSON-Objekt sein.');
        }

        $docHash = hash('sha256', $rawJson);
        $cleanDocName = (function_exists('mb_substr') ? mb_substr(trim($documentName) !== '' ? trim($documentName) : 'sbom.json', 0, 191) : substr(trim($documentName) !== '' ? trim($documentName) : 'sbom.json', 0, 191));

        if (($decoded['bomFormat'] ?? null) === 'CycloneDX' || isset($decoded['components'])) {
            $format = SoftwareComponentSource::SBOM_CYCLONEDX;
            $components = $this->parseCycloneDx($ciId, $decoded, $cleanDocName, $docHash);
        } elseif (isset($decoded['spdxVersion']) || isset($decoded['packages'])) {
            $format = SoftwareComponentSource::SBOM_SPDX;
            $components = $this->parseSpdx($ciId, $decoded, $cleanDocName, $docHash);
        } else {
            throw new ValidationException('Unbekanntes SBOM-Format. Unterstützt werden CycloneDX JSON (1.4–1.6) und SPDX JSON (2.2/2.3).');
        }

        $now = $this->clock->now();
        $inserted = 0;
        $updated = 0;
        $retainedIds = [];

        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }
        try {
            foreach ($components as $compDto) {
                $res = $this->componentRepository->upsertComponent($compDto, $now);
                $retainedIds[] = $res['id'];
                if ($res['action'] === 'inserted') {
                    $inserted++;
                } else {
                    $updated++;
                }
            }

            $removed = $pruneMissing
                ? $this->componentRepository->pruneStaleSbomComponents($ciId, $format->value, $cleanDocName, $retainedIds)
                : 0;

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId > 0 ? $actorUserId : null,
                entityType:  'ci_software_component',
                entityId:    $ciId,
                action:      'cmdb_sbom_imported',
                oldValues:   null,
                newValues:   [
                    'ci_id'         => $ciId,
                    'format'        => $format->value,
                    'document_name' => $cleanDocName,
                    'document_hash' => $docHash,
                    'parsed'        => count($components),
                    'inserted'      => $inserted,
                    'updated'       => $updated,
                    'removed'       => $removed,
                ],
            ));

            if (!$inTx) {
                $this->pdo->commit();
            }

            // F-086 / F-090: Nach Commit gezielter Bestandsabgleich nur bei aktivem Schwachstellenmanagement
            $recorrelation = $this->triggerCiRecorrelation($ciId, 'sbom_import', $actorUserId);

            return new SbomImportResultDto(
                ciId:               $ciId,
                format:             $format,
                documentName:       $cleanDocName,
                documentHash:       $docHash,
                componentsParsed:   count($components),
                componentsInserted: $inserted,
                componentsUpdated:  $updated,
                componentsRemoved:  $removed,
                recorrelation:      $recorrelation,
            );
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $doc
     * @return list<CiSoftwareComponentDto>
     */
    private function parseCycloneDx(int $ciId, array $doc, string $docName, string $docHash): array
    {
        $rawList = [];
        if (isset($doc['metadata']['component']) && is_array($doc['metadata']['component'])) {
            $rawList[] = $doc['metadata']['component'];
        }
        if (isset($doc['components']) && is_array($doc['components'])) {
            foreach ($doc['components'] as $c) {
                if (is_array($c)) {
                    $rawList[] = $c;
                }
            }
        }

        $result = [];
        foreach (array_slice($rawList, 0, self::MAX_COMPONENTS) as $comp) {
            $name = trim((string) ($comp['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $vendor = trim((string) ($comp['publisher'] ?? $comp['group'] ?? ''));
            $version = trim((string) ($comp['version'] ?? ''));
            $cpe = trim((string) ($comp['cpe'] ?? ''));
            $purl = trim((string) ($comp['purl'] ?? ''));
            $eco = self::extractEcosystemFromPurl($purl);

            $result[] = new CiSoftwareComponentDto(
                ciId:             $ciId,
                product:          (function_exists('mb_substr') ? mb_substr($name, 0, 191) : substr($name, 0, 191)),
                vendor:           $vendor !== '' ? (function_exists('mb_substr') ? mb_substr($vendor, 0, 191) : substr($vendor, 0, 191)) : null,
                version:          $version !== '' ? (function_exists('mb_substr') ? mb_substr($version, 0, 120) : substr($version, 0, 120)) : null,
                cpe23:            $cpe !== '' ? (function_exists('mb_substr') ? mb_substr($cpe, 0, 255) : substr($cpe, 0, 255)) : null,
                purl:             $purl !== '' ? (function_exists('mb_substr') ? mb_substr($purl, 0, 255) : substr($purl, 0, 255)) : null,
                ecosystem:        $eco,
                sourceType:       SoftwareComponentSource::SBOM_CYCLONEDX,
                sbomDocumentName: $docName,
                sbomDocumentHash: $docHash,
            );
        }
        return $result;
    }

    /**
     * @param array<string, mixed> $doc
     * @return list<CiSoftwareComponentDto>
     */
    private function parseSpdx(int $ciId, array $doc, string $docName, string $docHash): array
    {
        $packages = isset($doc['packages']) && is_array($doc['packages']) ? $doc['packages'] : [];
        $result = [];

        foreach (array_slice($packages, 0, self::MAX_COMPONENTS) as $pkg) {
            if (!is_array($pkg)) {
                continue;
            }
            $name = trim((string) ($pkg['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $supplier = trim((string) ($pkg['supplier'] ?? $pkg['originator'] ?? ''));
            $supplier = preg_replace('/^(?:Organization|Person):\s*/i', '', $supplier) ?? $supplier;
            if (strtoupper($supplier) === 'NOASSERTION') {
                $supplier = '';
            }
            $version = trim((string) ($pkg['versionInfo'] ?? ''));
            if (strtoupper($version) === 'NOASSERTION') {
                $version = '';
            }

            $cpe = '';
            $purl = '';
            if (isset($pkg['externalRefs']) && is_array($pkg['externalRefs'])) {
                foreach ($pkg['externalRefs'] as $ref) {
                    if (!is_array($ref)) {
                        continue;
                    }
                    $refType = strtolower((string) ($ref['referenceType'] ?? ''));
                    $locator = trim((string) ($ref['referenceLocator'] ?? ''));
                    if ($locator === '') {
                        continue;
                    }
                    if ($refType === 'purl' && $purl === '') {
                        $purl = $locator;
                    } elseif (($refType === 'cpe23type' || $refType === 'cpe22type') && $cpe === '') {
                        $cpe = $locator;
                    }
                }
            }

            $result[] = new CiSoftwareComponentDto(
                ciId:             $ciId,
                product:          (function_exists('mb_substr') ? mb_substr($name, 0, 191) : substr($name, 0, 191)),
                vendor:           $supplier !== '' ? (function_exists('mb_substr') ? mb_substr($supplier, 0, 191) : substr($supplier, 0, 191)) : null,
                version:          $version !== '' ? (function_exists('mb_substr') ? mb_substr($version, 0, 120) : substr($version, 0, 120)) : null,
                cpe23:            $cpe !== '' ? (function_exists('mb_substr') ? mb_substr($cpe, 0, 255) : substr($cpe, 0, 255)) : null,
                purl:             $purl !== '' ? (function_exists('mb_substr') ? mb_substr($purl, 0, 255) : substr($purl, 0, 255)) : null,
                ecosystem:        self::extractEcosystemFromPurl($purl),
                sourceType:       SoftwareComponentSource::SBOM_SPDX,
                sbomDocumentName: $docName,
                sbomDocumentHash: $docHash,
            );
        }
        return $result;
    }

    public static function extractEcosystemFromPurl(string $purl): ?string
    {
        if (preg_match('/^pkg:([a-z0-9+.-]+)\//i', trim($purl), $m) === 1) {
            return strtolower($m[1]);
        }
        return null;
    }

    /**
     * Aktualisiert Schutzbedarf und Netzexposition eines CIs und berechnet nach Commit bei aktivem
     * Schwachstellenmanagement automatisch Risiko-Scores und SLA-Fristen aller aktiven Findings neu (F-090).
     *
     * @return int Anzahl neu bewerteter aktiver Findings
     */
    public function updateSecurityClassification(
        int $ciId,
        CiSecurityCriticality $criticality,
        CiNetworkExposure $exposure,
        int $actorUserId
    ): int {
        $ci = $this->cmdbRepository->findById($ciId);
        if ($ci === null) {
            throw new NotFoundException('Ziel-CMDB-Asset nicht gefunden.');
        }
        $now = $this->clock->now();
        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->cmdbRepository->updateSecurityClassification($ciId, $criticality, $exposure, $now);
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId > 0 ? $actorUserId : null,
                entityType:  'configuration_item',
                entityId:    $ciId,
                action:      'cmdb_security_classification_updated',
                oldValues:   [
                    'security_criticality' => $ci->securityCriticality->value,
                    'network_exposure'     => $ci->networkExposure->value,
                ],
                newValues:   [
                    'security_criticality' => $criticality->value,
                    'network_exposure'     => $exposure->value,
                ],
            ));
            if (!$inTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        if ($this->vulnerabilityService === null || !$this->isVulnerabilityModuleEnabled()) {
            return 0;
        }

        try {
            $updatedCi = $this->cmdbRepository->findById($ciId);
            if ($updatedCi === null) {
                return 0;
            }
            return $this->vulnerabilityService->recalculateFindingsForCi($updatedCi, $now);
        } catch (Throwable) {
            // Klassifizierungs-Speicherung bleibt auch in isolierten Schemas stabil
            return 0;
        }
    }

    public function addManualComponent(CiSoftwareComponentDto $dto, int $actorUserId): int
    {
        return $this->addManualComponentWithRecorrelation($dto, $actorUserId)['id'];
    }

    /**
     * Speichert eine manuell gepflegte SBOM-Komponente am CI und löst nach Commit
     * automatisch eine gezielte 1-CI-Rekorrelation gegen alle Advisories aus (F-088).
     *
     * @return array{id: int, recorrelation: ?RecorrelationResultDto}
     */
    public function addManualComponentWithRecorrelation(CiSoftwareComponentDto $dto, int $actorUserId): array
    {
        $ci = $this->cmdbRepository->findById($dto->ciId);
        if ($ci === null) {
            throw new NotFoundException('Ziel-CMDB-Asset nicht gefunden.');
        }
        if (trim($dto->product) === '') {
            throw new ValidationException('Produktname der Software-Komponente ist erforderlich.');
        }

        $now = $this->clock->now();
        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $res = $this->componentRepository->upsertComponent($dto, $now);
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId > 0 ? $actorUserId : null,
                entityType:  'ci_software_component',
                entityId:    (int) $res['id'],
                action:      'cmdb_software_component_saved',
                oldValues:   null,
                newValues:   [
                    'ci_id'   => $dto->ciId,
                    'product' => $dto->product,
                    'version' => $dto->version,
                    'cpe23'   => $dto->cpe23,
                    'purl'    => $dto->purl,
                ],
            ));
            if (!$inTx) {
                $this->pdo->commit();
            }

            $recorrelation = $this->triggerCiRecorrelation($dto->ciId, 'sbom_manual_edit', $actorUserId);
            return ['id' => (int) $res['id'], 'recorrelation' => $recorrelation];
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function deleteComponent(int $ciId, int $componentId, int $actorUserId): void
    {
        $this->deleteComponentWithRecorrelation($ciId, $componentId, $actorUserId);
    }

    /**
     * Löscht eine SBOM-Komponente am CI und bereinigt veraltete `pending`-Matches
     * per gezielter 1-CI-Rekorrelation nach Commit (F-088).
     */
    public function deleteComponentWithRecorrelation(int $ciId, int $componentId, int $actorUserId): ?RecorrelationResultDto
    {
        $existing = $this->componentRepository->findById($componentId);
        if ($existing === null || $existing->ciId !== $ciId) {
            throw new NotFoundException('Software-Komponente nicht gefunden.');
        }

        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->componentRepository->delete($componentId);
            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId > 0 ? $actorUserId : null,
                entityType:  'ci_software_component',
                entityId:    $componentId,
                action:      'cmdb_software_component_deleted',
                oldValues:   [
                    'ci_id'   => $ciId,
                    'product' => $existing->product,
                    'version' => $existing->version,
                ],
                newValues:   null,
            ));
            if (!$inTx) {
                $this->pdo->commit();
            }
            return $this->triggerCiRecorrelation($ciId, 'sbom_manual_delete', $actorUserId);
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function triggerCiRecorrelation(int $ciId, string $triggerMode, int $actorUserId): ?RecorrelationResultDto
    {
        if ($this->correlationService === null || !$this->isVulnerabilityModuleEnabled()) {
            return null;
        }
        try {
            return $this->correlationService->recorrelate(new RecorrelationRequestDto(
                scope:                      VulnerabilityCorrelationScope::CI,
                scopeEntityId:              $ciId,
                triggerMode:                $triggerMode,
                windowDays:                 null,
                cleanupStalePendingMatches: true,
                actorUserId:                $actorUserId,
            ));
        } catch (Throwable) {
            // Core-CMDB-Pflege bleibt auch in isolierten Test-Schemas ohne Advisory-Tabellen stabil
            return null;
        }
    }

    private function isVulnerabilityModuleEnabled(): bool
    {
        if ($this->moduleService === null) {
            return true;
        }
        return $this->moduleService->isEnabled(SystemModule::VULNERABILITY_MANAGEMENT);
    }
}
