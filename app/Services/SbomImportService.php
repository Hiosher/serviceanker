<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\ClockInterface;
use App\DTOs\RecordAuditLogDto;
use App\DTOs\Vulnerability\CiSoftwareComponentDto;
use App\DTOs\Vulnerability\RecorrelationRequestDto;
use App\DTOs\Vulnerability\RecorrelationResultDto;
use App\DTOs\Vulnerability\SbomHostMetadataDto;
use App\DTOs\Vulnerability\SbomImportResultDto;
use App\Enums\CiNetworkExposure;
use App\Enums\CiSecurityCriticality;
use App\Enums\SoftwareComponentSource;
use App\Enums\SystemModule;
use App\Enums\VulnerabilityCorrelationScope;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Models\ConfigurationItem;
use App\Repositories\CiSoftwareComponentRepository;
use App\Repositories\CmdbRepository;
use PDO;
use Throwable;

/**
 * Abhängigkeitsfreier SBOM-Parser, OS-Metadaten-Sync & Flotten-Ingest-Service für CycloneDX (1.4–1.6 JSON)
 * und SPDX (2.2/2.3 JSON) pro CMDB-Configuration-Item (F-081, F-086, F-090, F-108).
 *
 * Sicherheits-Invarianten:
 * - Begrenzt Payload-Größe (`MAX_SBOM_BYTES = 10 MiB`, inkl. inkrementellem Gzip-Bomb-Schutz), JSON-Tiefe (`64`)
 *   und Komponenten-Anzahl (`MAX_COMPONENTS = 10000`).
 * - Synchronisiert atomar mit `ci_software_components`, entfernt veraltete Einträge derselben SBOM-Quelle
 *   (`source_type` + `sbom_document_name`) gebatcht und dokumentiert den SHA-256-Hash im revisionssicheren Audit-Trail.
 * - Optionaler OS-/Kernel-Metadaten-Sync aktualisiert gezielt nur `attributes[os|kernel|architecture]` (audit-protokolliert).
 * - Flotten-CI-Auflösung arbeitet strikt fail-closed (`404` unbekannt, `409` mehrdeutig).
 */
final readonly class SbomImportService
{
    public const MAX_SBOM_BYTES = 10485760; // 10 MiB
    public const MAX_COMPONENTS = 10000;

    public function __construct(
        private PDO $pdo,
        private CmdbRepository $cmdbRepository,
        private CiSoftwareComponentRepository $componentRepository,
        private AuditLoggerService $auditLogger,
        private ClockInterface $clock,
        private ?VulnerabilityCorrelationService $correlationService = null,
        private ?VulnerabilityService $vulnerabilityService = null,
        private ?ModuleManagementService $moduleService = null,
        private ?CiDriftDetectionService $driftDetectionService = null,
    ) {}

    public function importSbomJson(
        int $ciId,
        string $rawJson,
        string $documentName,
        int $actorUserId = 0,
        bool $pruneMissing = true,
        bool $syncOsMetadata = true
    ): SbomImportResultDto {
        if (strlen($rawJson) > self::MAX_SBOM_BYTES) {
            throw new ValidationException('Die SBOM-Datei überschreitet das maximale Größenlimit von 10 MB.');
        }

        $ci = $this->cmdbRepository->findById($ciId);
        if ($ci === null) {
            throw new NotFoundException('Ziel-CMDB-Asset nicht gefunden.');
        }

        $decoded = self::decodeSbomJson($rawJson);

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

        $hostMeta = $this->extractHostMetadata($decoded);
        $now = $this->clock->now();
        $inserted = 0;
        $updated = 0;
        $retainedIds = [];
        $osMetadataUpdated = false;
        $osMetadataChanges = [];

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

            // Optionaler OS-/Kernel-/Architektur-Sync am CI (F-108): berührt ausschließlich diese drei Attribut-Schlüssel
            if ($syncOsMetadata && $hostMeta->hasOsInfo()) {
                $oldAttrs = is_array($ci->attributes) ? $ci->attributes : [];
                $newAttrs = $oldAttrs;

                if ($hostMeta->osPrettyName !== null && $hostMeta->osPrettyName !== '') {
                    $oldOs = $oldAttrs['os'] ?? null;
                    if ($oldOs !== $hostMeta->osPrettyName) {
                        $newAttrs['os'] = $hostMeta->osPrettyName;
                        $osMetadataChanges['os'] = ['old' => $oldOs, 'new' => $hostMeta->osPrettyName];
                    }
                }
                if ($hostMeta->kernel !== null && $hostMeta->kernel !== '') {
                    $oldKernel = $oldAttrs['kernel'] ?? null;
                    if ($oldKernel !== $hostMeta->kernel) {
                        $newAttrs['kernel'] = $hostMeta->kernel;
                        $osMetadataChanges['kernel'] = ['old' => $oldKernel, 'new' => $hostMeta->kernel];
                    }
                }
                if ($hostMeta->architecture !== null && $hostMeta->architecture !== '') {
                    $oldArch = $oldAttrs['architecture'] ?? null;
                    if ($oldArch !== $hostMeta->architecture) {
                        $newAttrs['architecture'] = $hostMeta->architecture;
                        $osMetadataChanges['architecture'] = ['old' => $oldArch, 'new' => $hostMeta->architecture];
                    }
                }

                if ($osMetadataChanges !== []) {
                    $this->cmdbRepository->updateAttributes($ciId, $newAttrs, $now);
                    $osMetadataUpdated = true;
                    $this->auditLogger->record(new RecordAuditLogDto(
                        actorUserId: $actorUserId > 0 ? $actorUserId : null,
                        entityType:  'configuration_item',
                        entityId:    $ciId,
                        action:      'cmdb_sbom_os_synced',
                        oldValues:   array_map(static fn(array $c): mixed => $c['old'], $osMetadataChanges),
                        newValues:   array_map(static fn(array $c): mixed => $c['new'], $osMetadataChanges),
                    ));
                }
            }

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
                    'os_synced'     => $osMetadataUpdated,
                ],
            ));

            if (!$inTx) {
                $this->pdo->commit();
            }

            // Optionaler SACM-Drift-Check bei geänderten OS-/Kernel-Attributen (flache Attribut-Schlüssel für CiDriftDetectionService)
            if ($osMetadataUpdated && $this->driftDetectionService !== null) {
                try {
                    $driftPayload = [];
                    foreach ($osMetadataChanges as $k => $diff) {
                        $driftPayload[$k] = $diff['new'];
                    }
                    $this->driftDetectionService->checkDiscoveryDrift($ciId, $driftPayload);
                } catch (Throwable) {
                }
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
                osMetadataUpdated:  $osMetadataUpdated,
                osMetadataChanges:  $osMetadataChanges,
            );
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Extrahiert Host- & OS-Metadaten aus einem SBOM-JSON-String (z. B. vor Flotten-CI-Auflösung, F-108).
     */
    public function extractHostMetadataFromJson(string $rawJson): SbomHostMetadataDto
    {
        if (strlen($rawJson) > self::MAX_SBOM_BYTES) {
            throw new ValidationException('Die SBOM-Datei überschreitet das maximale Größenlimit von 10 MB.');
        }
        return $this->extractHostMetadata(self::decodeSbomJson($rawJson));
    }

    /**
     * Löst für den Flotten-SBOM-Ingest (`POST /api/v1/cmdb/sbom/ingest`) deterministisch und fail-closed
     * genau ein aktives CMDB-CI auf (F-108).
     *
     * Kaskade: `ci_number` -> `asset_tag` -> `hostname` -> `ip_address` -> `serial_number` -> `mac_address`.
     * - 0 Treffer über alle Stufen -> `NotFoundException` (HTTP 404).
     * - >1 Treffer auf einer Stufe -> `ValidationException` mit Code `409` (HTTP 409 Conflict).
     *
     * @param array{ci_number?: ?string, asset_tag?: ?string, hostname?: ?string, ip_address?: ?string, serial_number?: ?string, mac_address?: ?string} $headerHints
     */
    public function resolveTargetCiForFleetIngest(SbomHostMetadataDto $meta, array $headerHints = []): ConfigurationItem
    {
        /** @var list<array{kind: 'ci_number'|'asset_tag'|'hostname'|'ip_address'|'serial_number'|'mac_address', value: ?string}> $stages */
        $stages = [
            ['kind' => 'ci_number',     'value' => $this->firstNonEmpty($headerHints['ci_number'] ?? null, $meta->ciNumber)],
            ['kind' => 'asset_tag',     'value' => $this->firstNonEmpty($headerHints['asset_tag'] ?? null, $meta->assetTag)],
            ['kind' => 'hostname',      'value' => $this->firstNonEmpty($headerHints['hostname'] ?? null, $meta->hostname)],
            ['kind' => 'ip_address',    'value' => $this->firstNonEmpty($headerHints['ip_address'] ?? null, $meta->ipAddress)],
            ['kind' => 'serial_number', 'value' => $this->firstNonEmpty($headerHints['serial_number'] ?? null, $meta->serialNumber)],
            ['kind' => 'mac_address',   'value' => $this->firstNonEmpty($headerHints['mac_address'] ?? null, $meta->macAddress)],
        ];

        $hasAnyIdentifier = false;
        foreach ($stages as $stage) {
            if ($stage['value'] === null) {
                continue;
            }
            $hasAnyIdentifier = true;
            $matches = $this->cmdbRepository->findActiveByIdentifier($stage['kind'], $stage['value']);
            if (count($matches) === 1) {
                return $matches[0];
            }
            if (count($matches) > 1) {
                throw new ValidationException(
                    sprintf(
                        'Mehrdeutige CMDB-Asset-Zuordnung über %s „%s“ (%d aktive CIs gefunden). Bitte übergib X-CI-Number oder X-Asset-Tag.',
                        $stage['kind'],
                        $stage['value'],
                        count($matches)
                    ),
                    [],
                    409
                );
            }
        }

        if (!$hasAnyIdentifier) {
            throw new ValidationException('Keine Host-Identifikatoren (CI-Nummer, Asset-Tag, Hostname, IP, Seriennummer oder MAC) im SBOM-Request enthalten.');
        }

        throw new NotFoundException('Kein aktives CMDB-Asset für diesen Host gefunden (Fail-Closed).');
    }

    /**
     * Entfernt sämtliche Komponenten eines importierten SBOM-Dokuments an einem CI atomar
     * inkl. Audit-Log und gezielter 1-CI-Rekorrelation (Stale-Match-Cleanup, F-108).
     *
     * @return array{removed: int, recorrelation: ?RecorrelationResultDto}
     */
    public function deleteSbomDocument(
        int $ciId,
        SoftwareComponentSource $sourceType,
        string $documentName,
        int $actorUserId
    ): array {
        $ci = $this->cmdbRepository->findById($ciId);
        if ($ci === null) {
            throw new NotFoundException('Ziel-CMDB-Asset nicht gefunden.');
        }

        $cleanDoc = trim($documentName);
        if ($cleanDoc === '') {
            throw new ValidationException('Dokumentname des SBOM-Dokuments darf nicht leer sein.');
        }

        $inTx = $this->pdo->inTransaction();
        if (!$inTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $removed = $this->componentRepository->deleteByDocument($ciId, $sourceType->value, $cleanDoc);
            if ($removed === 0) {
                throw new NotFoundException('Kein passendes SBOM-Dokument an diesem CMDB-Asset gefunden.');
            }

            $this->auditLogger->record(new RecordAuditLogDto(
                actorUserId: $actorUserId > 0 ? $actorUserId : null,
                entityType:  'ci_software_component',
                entityId:    $ciId,
                action:      'cmdb_sbom_document_deleted',
                oldValues:   [
                    'ci_id'         => $ciId,
                    'source_type'   => $sourceType->value,
                    'document_name' => $cleanDoc,
                    'removed_count' => $removed,
                ],
                newValues:   null,
            ));

            if (!$inTx) {
                $this->pdo->commit();
            }

            $recorrelation = $this->triggerCiRecorrelation($ciId, 'sbom_document_delete', $actorUserId);
            return ['removed' => $removed, 'recorrelation' => $recorrelation];
        } catch (Throwable $e) {
            if (!$inTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Entpackt `Content-Encoding: gzip` strikt speicherbegrenzt gegen Gzip-Bombs (F-108).
     */
    public static function decodeBoundedGzipPayload(string $rawBytes, int $maxBytes = self::MAX_SBOM_BYTES): string
    {
        if ($rawBytes === '') {
            throw new ValidationException('Leerer komprimierter SBOM-Body.');
        }
        if (strlen($rawBytes) > $maxBytes) {
            throw new ValidationException('Die komprimierte SBOM-Datei überschreitet das Größenlimit von 10 MB.');
        }

        if (function_exists('inflate_init') && function_exists('inflate_add')) {
            $ctx = @inflate_init(ZLIB_ENCODING_GZIP);
            if ($ctx === false) {
                throw new ValidationException('Gzip-Dekompression konnte nicht initialisiert werden.');
            }
            $out = '';
            $len = strlen($rawBytes);
            $chunkSize = 32768;
            for ($offset = 0; $offset < $len; $offset += $chunkSize) {
                $chunk = substr($rawBytes, $offset, $chunkSize);
                $decoded = @inflate_add($ctx, $chunk, ($offset + $chunkSize >= $len) ? ZLIB_FINISH : ZLIB_NO_FLUSH);
                if ($decoded === false) {
                    throw new ValidationException('Ungültige Gzip-Komprimierung im SBOM-Body.');
                }
                $out .= $decoded;
                if (strlen($out) > $maxBytes) {
                    throw new ValidationException('Die entpackte SBOM-Datei überschreitet das maximale Größenlimit von 10 MB (Gzip-Bomb-Schutz).');
                }
            }
            return $out;
        }

        if (function_exists('gzdecode')) {
            $decoded = @gzdecode($rawBytes, $maxBytes + 1);
            if ($decoded === false) {
                throw new ValidationException('Ungültige oder zu große Gzip-SBOM-Datei.');
            }
            if (strlen($decoded) > $maxBytes) {
                throw new ValidationException('Die entpackte SBOM-Datei überschreitet das maximale Größenlimit von 10 MB.');
            }
            return $decoded;
        }

        throw new ValidationException('Gzip-Dekompression (ext-zlib) ist auf dem Server nicht verfügbar.');
    }

    /**
     * @param array<string, mixed> $doc
     */
    private function extractHostMetadata(array $doc): SbomHostMetadataDto
    {
        $props = [];
        if (isset($doc['metadata']['properties']) && is_array($doc['metadata']['properties'])) {
            foreach ($doc['metadata']['properties'] as $prop) {
                if (is_array($prop) && !empty($prop['name']) && isset($prop['value'])) {
                    $k = strtolower(trim((string) $prop['name']));
                    $v = trim((string) $prop['value']);
                    if ($k !== '' && $v !== '') {
                        $props[$k] = $v;
                    }
                }
            }
        }

        $metaComp = isset($doc['metadata']['component']) && is_array($doc['metadata']['component'])
            ? $doc['metadata']['component']
            : [];
        $metaType = strtolower(trim((string) ($metaComp['type'] ?? '')));

        $osPretty = $this->firstNonEmpty(
            $props['serviceanker:os_pretty_name'] ?? null,
            $props['syft:distro:prettyname'] ?? null,
            ($metaType === 'operating-system' && !empty($metaComp['description'])) ? (string) $metaComp['description'] : null
        );
        $osId = $this->firstNonEmpty(
            $props['serviceanker:os_id'] ?? null,
            $props['syft:distro:id'] ?? null
        );
        $osVersionId = $this->firstNonEmpty(
            $props['serviceanker:os_version_id'] ?? null,
            $props['syft:distro:versionid'] ?? null,
            ($metaType === 'operating-system' && !empty($metaComp['version'])) ? (string) $metaComp['version'] : null
        );

        // Fallback: falls eine `operating-system`-Komponente in `components` liegt (z. B. Syft)
        if ($osPretty === null && isset($doc['components']) && is_array($doc['components'])) {
            foreach ($doc['components'] as $c) {
                if (!is_array($c) || strtolower((string) ($c['type'] ?? '')) !== 'operating-system') {
                    continue;
                }
                $cName = trim((string) ($c['name'] ?? ''));
                if ($cName !== '' && strtolower($cName) !== 'linux-kernel') {
                    $cVer = trim((string) ($c['version'] ?? ''));
                    $osPretty = trim((string) ($c['description'] ?? '')) ?: trim($cName . ($cVer !== '' ? ' ' . $cVer : ''));
                    break;
                }
            }
        }
        if ($osPretty === null && $osId !== null) {
            $osPretty = ucfirst($osId) . ($osVersionId !== null ? ' ' . $osVersionId : '');
        }

        $kernel = $this->firstNonEmpty($props['serviceanker:kernel'] ?? null);
        if ($kernel === null && isset($doc['components']) && is_array($doc['components'])) {
            foreach ($doc['components'] as $c) {
                if (is_array($c) && strtolower(trim((string) ($c['name'] ?? ''))) === 'linux-kernel' && !empty($c['version'])) {
                    $kernel = trim((string) $c['version']);
                    break;
                }
            }
        }

        $hostname = $this->firstNonEmpty(
            $props['serviceanker:hostname'] ?? null,
            ($metaType === 'operating-system' || $metaType === 'device') && !empty($metaComp['name']) ? (string) $metaComp['name'] : null
        );

        return new SbomHostMetadataDto(
            osPrettyName: $osPretty !== null ? self::truncateStr($osPretty, 191) : null,
            osId:         $osId !== null ? self::truncateStr(strtolower($osId), 64) : null,
            osVersionId:  $osVersionId !== null ? self::truncateStr($osVersionId, 64) : null,
            kernel:       $kernel !== null ? self::truncateStr($kernel, 120) : null,
            architecture: isset($props['serviceanker:architecture']) ? self::truncateStr($props['serviceanker:architecture'], 64) : null,
            hostname:     $hostname !== null ? self::truncateStr($hostname, 191) : null,
            ipAddress:    isset($props['serviceanker:ip_address']) ? self::truncateStr($props['serviceanker:ip_address'], 64) : null,
            macAddress:   isset($props['serviceanker:mac_address']) ? self::truncateStr($props['serviceanker:mac_address'], 64) : null,
            serialNumber: isset($props['serviceanker:serial_number']) ? self::truncateStr($props['serviceanker:serial_number'], 120) : null,
            ciNumber:     isset($props['serviceanker:ci_number']) ? self::truncateStr($props['serviceanker:ci_number'], 64) : null,
            assetTag:     isset($props['serviceanker:asset_tag']) ? self::truncateStr($props['serviceanker:asset_tag'], 64) : null,
        );
    }

    /**
     * @param array<string, mixed> $doc
     * @return list<CiSoftwareComponentDto>
     */
    private function parseCycloneDx(int $ciId, array $doc, string $docName, string $docHash): array
    {
        $rawList = [];
        if (isset($doc['metadata']['component']) && is_array($doc['metadata']['component'])) {
            $mc = $doc['metadata']['component'];
            $mcType = strtolower(trim((string) ($mc['type'] ?? '')));
            $hasIdent = trim((string) ($mc['purl'] ?? '')) !== '' || trim((string) ($mc['cpe'] ?? '')) !== '';
            // Root-Host-Deskriptor (`operating-system` / `device` ohne PURL/CPE) nicht als falsche Software-Bibliothek aufnehmen
            if ($hasIdent || !in_array($mcType, ['operating-system', 'device'], true)) {
                $rawList[] = $mc;
            }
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
            if ($eco === null && strtolower(trim((string) ($comp['type'] ?? ''))) === 'operating-system') {
                $eco = 'os';
            }

            $result[] = new CiSoftwareComponentDto(
                ciId:             $ciId,
                product:          self::truncateStr($name, 191),
                vendor:           $vendor !== '' ? self::truncateStr($vendor, 191) : null,
                version:          $version !== '' ? self::truncateStr($version, 120) : null,
                cpe23:            $cpe !== '' ? self::truncateStr($cpe, 255) : null,
                purl:             $purl !== '' ? self::truncateStr($purl, 255) : null,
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
                product:          self::truncateStr($name, 191),
                vendor:           $supplier !== '' ? self::truncateStr($supplier, 191) : null,
                version:          $version !== '' ? self::truncateStr($version, 120) : null,
                cpe23:            $cpe !== '' ? self::truncateStr($cpe, 255) : null,
                purl:             $purl !== '' ? self::truncateStr($purl, 255) : null,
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

    /** @return array<string, mixed> */
    private static function decodeSbomJson(string $rawJson): array
    {
        try {
            $decoded = json_decode($rawJson, true, 64, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new ValidationException('Ungültiges JSON-Format in der SBOM-Datei.');
        }
        if (!is_array($decoded)) {
            throw new ValidationException('SBOM-Inhalt muss ein JSON-Objekt sein.');
        }
        return $decoded;
    }

    private function firstNonEmpty(?string ...$candidates): ?string
    {
        foreach ($candidates as $c) {
            if ($c !== null && trim($c) !== '') {
                return trim($c);
            }
        }
        return null;
    }

    private static function truncateStr(string $value, int $maxLen): string
    {
        return function_exists('mb_substr') ? mb_substr($value, 0, $maxLen) : substr($value, 0, $maxLen);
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
