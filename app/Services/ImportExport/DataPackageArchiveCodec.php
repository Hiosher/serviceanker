<?php
declare(strict_types=1);

namespace App\Services\ImportExport;

use App\Core\CsvSafetyHelper;
use App\Enums\DataPackageFormat;
use InvalidArgumentException;
use RuntimeException;
use ZipArchive;

/**
 * Gehärteter Codec zum Erstellen und Auslesen fachbereichsübergreifender Datenpakete (ZIP + Multi-Entity-JSON, F-136).
 *
 * Sicherheits-Invarianten (SA-M18 / security_guidelines.md § 5):
 * - ZIP-Dateien werden bei verfügbarem `ext-zip` ausschließlich über Streaming (`ZipArchive::getStreamIndex()`)
 *   entpackt, ohne unverified Header-Größen zu vertrauen; für Minimalumgebungen ohne `ext-zip` existiert ein
 *   reiner PHP-PKZIP-Fallback (`gzdeflate`/`gzinflate` mit hartem C-Längenlimit & `crc32`).
 * - Erzwingt harte Grenzen für Archivgröße (25 MB), Anzahl Einträge (64), Einzeldatei-Größe (10 MB),
 *   kumulatives Entpackungsbudget (30 MB) sowie Zeilenlimits gegen ZIP-/JSON-Bomben.
 * - Striktes Zip-Slip- & Pfad-Containment (nur `manifest.json` sowie `entities/[a-zA-Z0-9._-]+\.csv`).
 * - Alle CSV-Dateien nutzen UTF-8-BOM, Semikolon-Trennzeichen und `CsvSafetyHelper::sanitizeRow()` (`escape: ''`).
 */
final class DataPackageArchiveCodec
{
    public const SCHEMA_VERSION               = '1.0';
    public const FORMAT_SIGNATURE             = 'serviceanker_data_package';
    public const MAX_ARCHIVE_BYTES            = 26_214_400; // 25 MB
    public const MAX_JSON_BYTES               = 20_971_520; // 20 MB
    public const MAX_JSON_DEPTH               = 16;
    public const MAX_ZIP_ENTRIES              = 64;
    public const MAX_ENTRY_UNCOMPRESSED_BYTES = 10_485_760; // 10 MB
    public const MAX_TOTAL_UNCOMPRESSED_BYTES = 31_457_280; // 30 MB
    public const MAX_ROWS_PER_ENTITY          = 25_000;
    public const MAX_TOTAL_ROWS               = 50_000;

    private CsvParser $csvParser;

    public function __construct(?CsvParser $csvParser = null)
    {
        $this->csvParser = $csvParser ?? new CsvParser();
    }

    // =========================================================================
    // 1. FORMAT-ERKENNUNG (MAGIC-BYTES + DATEIENDUNG VOR STAGING)
    // =========================================================================

    public function detectFormat(string $filePath, string $originalFilename): DataPackageFormat
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new RuntimeException('Die hochgeladene Paketdatei konnte nicht gelesen werden.');
        }

        $fileSize = (int) (@filesize($filePath) ?: 0);
        if ($fileSize <= 0 || $fileSize > self::MAX_ARCHIVE_BYTES) {
            throw new InvalidArgumentException('Die Paketdatei ist leer oder überschreitet das Größenlimit von 25 MB.');
        }

        $ext = strtolower(pathinfo($originalFilename, PATHINFO_EXTENSION));
        if (!in_array($ext, ['zip', 'json'], true)) {
            throw new InvalidArgumentException('Ungültiges Dateiformat. Erlaubt sind ausschließlich Datenpakete im Format .zip oder .json.');
        }

        $fh = @fopen($filePath, 'rb');
        if ($fh === false) {
            throw new RuntimeException('Die hochgeladene Paketdatei konnte nicht geöffnet werden.');
        }
        $head = (string) fread($fh, 16);
        fclose($fh);

        if ($ext === 'zip') {
            if (!str_starts_with($head, "PK\x03\x04") && !str_starts_with($head, "PK\x05\x06")) {
                throw new InvalidArgumentException('Die Datei besitzt die Endung .zip, ist aber kein gültiges ZIP-Archiv (Magic-Byte-Prüfung fehlgeschlagen).');
            }
            return DataPackageFormat::ZIP;
        }

        if ($fileSize > self::MAX_JSON_BYTES) {
            throw new InvalidArgumentException('Die JSON-Paketdatei überschreitet das Größenlimit von 20 MB.');
        }
        $cleanHead = preg_replace('/^\xEF\xBB\xBF/', '', $head) ?? $head;
        $trimmedHead = ltrim($cleanHead);
        if (!str_starts_with($trimmedHead, '{')) {
            throw new InvalidArgumentException('Die Datei besitzt die Endung .json, enthält aber kein gültiges ServiceAnker-Datenpaket-Objekt.');
        }

        return DataPackageFormat::JSON;
    }

    // =========================================================================
    // 2. ENKODIERUNG (MULTI-ENTITY-JSON & ZIP MIT MANIFEST + CSVS)
    // =========================================================================

    /**
     * @param array<string, mixed> $meta
     * @param list<array{
     *     domain: string,
     *     entity_type: string,
     *     matching_key: ?string,
     *     columns: list<string>,
     *     records: list<array<string, mixed>>
     * }> $entities
     */
    public function encodeJson(array $meta, array $entities): string
    {
        $payloadEntities = [];
        foreach ($entities as $idx => $entity) {
            $normalizedRecords = [];
            $columns = $entity['columns'];
            foreach ($entity['records'] as $row) {
                $cleanRow = [];
                foreach ($columns as $col) {
                    $cleanRow[$col] = $row[$col] ?? '';
                }
                $normalizedRecords[] = $cleanRow;
            }
            $payloadEntities[] = [
                'order'        => $idx + 1,
                'domain'       => $entity['domain'],
                'entity_type'  => $entity['entity_type'],
                'matching_key' => $entity['matching_key'],
                'columns'      => $columns,
                'row_count'    => count($normalizedRecords),
                'records'      => $normalizedRecords,
            ];
        }

        $bundle = [
            'schema_version' => self::SCHEMA_VERSION,
            'format'         => self::FORMAT_SIGNATURE,
            'app_version'    => (string) ($meta['app_version'] ?? ''),
            'exported_at'    => (string) ($meta['exported_at'] ?? ''),
            'preset'         => $meta['preset'] ?? null,
            'is_sample'      => (bool) ($meta['is_sample'] ?? false),
            'entities'       => $payloadEntities,
        ];

        return (string) json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $meta
     * @param list<array{
     *     domain: string,
     *     entity_type: string,
     *     matching_key: ?string,
     *     columns: list<string>,
     *     records: list<array<string, mixed>>
     * }> $entities
     */
    public function encodeZip(array $meta, array $entities): string
    {
        $manifestEntities = [];
        $zipFiles = [];

        foreach ($entities as $idx => $entity) {
            $orderNum = str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT);
            $safeDomain = preg_replace('/[^a-z0-9_]/', '', strtolower($entity['domain'])) ?: 'domain';
            $safeEntity = preg_replace('/[^a-z0-9_]/', '', strtolower($entity['entity_type'])) ?: 'entity';
            $entryPath = "entities/{$orderNum}_{$safeDomain}__{$safeEntity}.csv";

            $csvBytes = $this->renderCsvBytes($entity['columns'], $entity['records']);
            $zipFiles[$entryPath] = $csvBytes;

            $manifestEntities[] = [
                'order'        => $idx + 1,
                'domain'       => $entity['domain'],
                'entity_type'  => $entity['entity_type'],
                'file'         => $entryPath,
                'matching_key' => $entity['matching_key'],
                'columns'      => $entity['columns'],
                'row_count'    => count($entity['records']),
                'sha256'       => hash('sha256', $csvBytes),
            ];
        }

        $manifest = [
            'schema_version' => self::SCHEMA_VERSION,
            'format'         => self::FORMAT_SIGNATURE,
            'app_version'    => (string) ($meta['app_version'] ?? ''),
            'exported_at'    => (string) ($meta['exported_at'] ?? ''),
            'preset'         => $meta['preset'] ?? null,
            'is_sample'      => (bool) ($meta['is_sample'] ?? false),
            'entities'       => $manifestEntities,
        ];

        $manifestJson = (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $orderedFiles = ['manifest.json' => $manifestJson] + $zipFiles;

        if (class_exists(ZipArchive::class)) {
            return $this->packZipWithExtension($orderedFiles);
        }

        return $this->packZipPurePhp($orderedFiles);
    }

    // =========================================================================
    // 3. DEKODIERUNG (STREAMING-ZIP & VALIDIERTES MULTI-ENTITY-JSON)
    // =========================================================================

    /**
     * @return array{
     *     meta: array<string, mixed>,
     *     entities: list<array{
     *         domain: string,
     *         entity_type: string,
     *         matching_key: ?string,
     *         source_file: string,
     *         records: list<array<string, mixed>>
     *     }>
     * }
     */
    public function decodeFile(string $filePath, DataPackageFormat $format): array
    {
        if ($format === DataPackageFormat::JSON) {
            return $this->decodeJsonFile($filePath);
        }

        return $this->decodeZipFile($filePath);
    }

    /**
     * @return array{
     *     meta: array<string, mixed>,
     *     entities: list<array{
     *         domain: string,
     *         entity_type: string,
     *         matching_key: ?string,
     *         source_file: string,
     *         records: list<array<string, mixed>>
     *     }>
     * }
     */
    private function decodeJsonFile(string $filePath): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new RuntimeException('JSON-Paketdatei ist nicht lesbar.');
        }

        $fileBytes = (int) (@filesize($filePath) ?: 0);
        if ($fileBytes <= 0 || $fileBytes > self::MAX_JSON_BYTES) {
            throw new InvalidArgumentException('JSON-Paketdatei ist leer oder überschreitet das Limit von 20 MB.');
        }

        $raw = file_get_contents($filePath, false, null, 0, self::MAX_JSON_BYTES + 1);
        if ($raw === false || strlen($raw) > self::MAX_JSON_BYTES) {
            throw new InvalidArgumentException('JSON-Paketdatei konnte nicht gelesen werden oder überschreitet 20 MB.');
        }

        $raw = preg_replace('/^\xEF\xBB\xBF/', '', trim($raw)) ?? trim($raw);
        $decoded = json_decode($raw, true, self::MAX_JSON_DEPTH);
        if (!is_array($decoded)) {
            throw new InvalidArgumentException('Ungültiges JSON-Format oder maximale Verschachtelungstiefe überschritten.');
        }

        if (($decoded['format'] ?? '') !== self::FORMAT_SIGNATURE || !isset($decoded['entities']) || !is_array($decoded['entities'])) {
            throw new InvalidArgumentException('Die JSON-Datei ist kein gültiges ServiceAnker-Datenpaket (erwartet format="serviceanker_data_package" und entities[]).');
        }

        if (count($decoded['entities']) === 0) {
            throw new InvalidArgumentException('Das Datenpaket enthält keine Zielobjekte.');
        }
        if (count($decoded['entities']) > self::MAX_ZIP_ENTRIES) {
            throw new InvalidArgumentException('Das Datenpaket überschreitet das Limit von ' . self::MAX_ZIP_ENTRIES . ' Zielobjekten.');
        }

        $entities = [];
        $totalRows = 0;

        foreach ($decoded['entities'] as $idx => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $domain = trim((string) ($entry['domain'] ?? ''));
            $entityType = trim((string) ($entry['entity_type'] ?? ''));
            if ($domain === '' || $entityType === '') {
                throw new InvalidArgumentException('Unvollständiger Paket-Eintrag #' . ($idx + 1) . ': domain oder entity_type fehlt.');
            }
            $rawRecords = $entry['records'] ?? [];
            if (!is_array($rawRecords)) {
                throw new InvalidArgumentException("Ungültige Datensatzliste für {$domain}:{$entityType}.");
            }
            if (count($rawRecords) > self::MAX_ROWS_PER_ENTITY) {
                throw new InvalidArgumentException("Zielobjekt {$domain}:{$entityType} überschreitet das Zeilenlimit von " . self::MAX_ROWS_PER_ENTITY . '.');
            }
            $totalRows += count($rawRecords);
            if ($totalRows > self::MAX_TOTAL_ROWS) {
                throw new InvalidArgumentException('Das Datenpaket überschreitet das Gesamt-Zeilenlimit von ' . self::MAX_TOTAL_ROWS . ' Datensätzen.');
            }

            $records = [];
            foreach ($rawRecords as $r) {
                if (!is_array($r)) {
                    continue;
                }
                $cleanRow = [];
                foreach ($r as $k => $v) {
                    $cleanRow[(string) $k] = is_scalar($v) ? trim((string) $v) : ($v === null ? '' : $v);
                }
                $records[] = $cleanRow;
            }

            $matchingKey = isset($entry['matching_key']) && is_string($entry['matching_key']) && trim($entry['matching_key']) !== ''
                ? trim($entry['matching_key'])
                : null;

            $entities[] = [
                'domain'       => $domain,
                'entity_type'  => $entityType,
                'matching_key' => $matchingKey,
                'source_file'  => "json://{$domain}/{$entityType}",
                'records'      => $records,
            ];
        }

        return [
            'meta' => [
                'schema_version' => (string) ($decoded['schema_version'] ?? self::SCHEMA_VERSION),
                'app_version'    => (string) ($decoded['app_version'] ?? ''),
                'exported_at'    => (string) ($decoded['exported_at'] ?? ''),
                'preset'         => isset($decoded['preset']) && is_string($decoded['preset']) ? $decoded['preset'] : null,
                'is_sample'      => (bool) ($decoded['is_sample'] ?? false),
            ],
            'entities' => $entities,
        ];
    }

    /**
     * @return array{
     *     meta: array<string, mixed>,
     *     entities: list<array{
     *         domain: string,
     *         entity_type: string,
     *         matching_key: ?string,
     *         source_file: string,
     *         records: list<array<string, mixed>>
     *     }>
     * }
     */
    private function decodeZipFile(string $filePath): array
    {
        $entries = class_exists(ZipArchive::class)
            ? $this->extractZipWithExtension($filePath)
            : $this->extractZipPurePhp($filePath);

        if (!isset($entries['manifest.json'])) {
            throw new InvalidArgumentException('Das ZIP-Paket enthält keine gültige manifest.json im Stammverzeichnis.');
        }

        $manifestRaw = preg_replace('/^\xEF\xBB\xBF/', '', trim($entries['manifest.json'])) ?? trim($entries['manifest.json']);
        $manifest = json_decode($manifestRaw, true, self::MAX_JSON_DEPTH);
        if (!is_array($manifest) || ($manifest['format'] ?? '') !== self::FORMAT_SIGNATURE || !isset($manifest['entities']) || !is_array($manifest['entities'])) {
            throw new InvalidArgumentException('Die manifest.json im ZIP-Archiv ist beschädigt oder kein gültiges ServiceAnker-Datenpaket.');
        }
        if (count($manifest['entities']) === 0) {
            throw new InvalidArgumentException('Die manifest.json enthält keine Zielobjekte.');
        }
        if (count($manifest['entities']) > self::MAX_ZIP_ENTRIES) {
            throw new InvalidArgumentException('Die manifest.json überschreitet das Limit von ' . self::MAX_ZIP_ENTRIES . ' Zielobjekten.');
        }

        $entities = [];
        $totalRows = 0;

        foreach ($manifest['entities'] as $idx => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $domain = trim((string) ($entry['domain'] ?? ''));
            $entityType = trim((string) ($entry['entity_type'] ?? ''));
            $relFile = trim((string) ($entry['file'] ?? ''));

            if ($domain === '' || $entityType === '' || $relFile === '') {
                throw new InvalidArgumentException('Unvollständiger Manifest-Eintrag #' . ($idx + 1) . '.');
            }
            $this->assertSafeZipEntryPath($relFile, allowManifest: false);
            if (!array_key_exists($relFile, $entries)) {
                throw new InvalidArgumentException("Im Manifest referenzierte Datei '{$relFile}' fehlt im ZIP-Archiv.");
            }

            $csvBytes = $entries[$relFile];
            if (isset($entry['sha256']) && is_string($entry['sha256']) && trim($entry['sha256']) !== '') {
                $expectedHash = strtolower(trim($entry['sha256']));
                $actualHash = hash('sha256', $csvBytes);
                if (!hash_equals($expectedHash, $actualHash)) {
                    throw new InvalidArgumentException("Prüfsummenfehler (SHA-256) für Paketdatei '{$relFile}'.");
                }
            }

            $records = $this->parseCsvString($csvBytes);
            if (count($records) > self::MAX_ROWS_PER_ENTITY) {
                throw new InvalidArgumentException("Paketdatei '{$relFile}' überschreitet das Zeilenlimit von " . self::MAX_ROWS_PER_ENTITY . '.');
            }
            $totalRows += count($records);
            if ($totalRows > self::MAX_TOTAL_ROWS) {
                throw new InvalidArgumentException('Das Datenpaket überschreitet das Gesamt-Zeilenlimit von ' . self::MAX_TOTAL_ROWS . ' Datensätzen.');
            }

            $matchingKey = isset($entry['matching_key']) && is_string($entry['matching_key']) && trim($entry['matching_key']) !== ''
                ? trim($entry['matching_key'])
                : null;

            $entities[] = [
                'domain'       => $domain,
                'entity_type'  => $entityType,
                'matching_key' => $matchingKey,
                'source_file'  => $relFile,
                'records'      => $records,
            ];
        }

        return [
            'meta' => [
                'schema_version' => (string) ($manifest['schema_version'] ?? self::SCHEMA_VERSION),
                'app_version'    => (string) ($manifest['app_version'] ?? ''),
                'exported_at'    => (string) ($manifest['exported_at'] ?? ''),
                'preset'         => isset($manifest['preset']) && is_string($manifest['preset']) ? $manifest['preset'] : null,
                'is_sample'      => (bool) ($manifest['is_sample'] ?? false),
            ],
            'entities' => $entities,
        ];
    }

    // =========================================================================
    // 4. ZIP-STREAMING (EXT-ZIP) & REINER PHP-PKZIP-FALLBACK
    // =========================================================================

    /**
     * @param array<string, string> $files
     */
    private function packZipWithExtension(array $files): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'sa_pkg_zip_');
        if ($tmp === false) {
            throw new RuntimeException('Temporäre Datei für ZIP-Paket konnte nicht angelegt werden.');
        }

        try {
            $zip = new ZipArchive();
            if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('ZIP-Archiv konnte nicht erstellt werden.');
            }
            try {
                foreach ($files as $entryPath => $content) {
                    $zip->addFromString($entryPath, $content);
                }
            } finally {
                $zip->close();
            }

            $bytes = file_get_contents($tmp);
            if ($bytes === false) {
                throw new RuntimeException('Erzeugtes ZIP-Archiv konnte nicht gelesen werden.');
            }
            return $bytes;
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * @return array<string, string>
     */
    private function extractZipWithExtension(string $filePath): array
    {
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new InvalidArgumentException('ZIP-Archiv ist beschädigt oder kann nicht geöffnet werden.');
        }

        try {
            if ($zip->numFiles <= 0) {
                throw new InvalidArgumentException('ZIP-Archiv enthält keine Dateien.');
            }
            if ($zip->numFiles > self::MAX_ZIP_ENTRIES) {
                throw new InvalidArgumentException('ZIP-Archiv überschreitet das Limit von ' . self::MAX_ZIP_ENTRIES . ' Einträgen.');
            }

            $entries = [];
            $totalBytes = 0;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (!is_array($stat)) {
                    continue;
                }
                $entryName = (string) ($stat['name'] ?? '');
                // Verzeichniseinträge ("entities/") überspringen, aber Pfad-Traversal strikt abweisen
                if (str_ends_with($entryName, '/')) {
                    if ($entryName !== 'entities/') {
                        $this->assertSafeZipEntryPath(rtrim($entryName, '/'), allowManifest: false);
                    }
                    continue;
                }

                $this->assertSafeZipEntryPath($entryName, allowManifest: true);

                // SA-M18: Striktes Streaming über getStreamIndex() statt blindem Vertrauen in $stat['size']
                $stream = $zip->getStreamIndex($i);
                if (!is_resource($stream)) {
                    throw new InvalidArgumentException("ZIP-Eintrag '{$entryName}' konnte nicht gestreamt werden.");
                }

                $entryBytes = 0;
                $content = '';
                try {
                    while (!feof($stream)) {
                        $chunk = fread($stream, 65536);
                        if ($chunk === false) {
                            break;
                        }
                        if ($chunk === '') {
                            continue;
                        }
                        $len = strlen($chunk);
                        $entryBytes += $len;
                        $totalBytes += $len;
                        if ($entryBytes > self::MAX_ENTRY_UNCOMPRESSED_BYTES) {
                            throw new InvalidArgumentException("ZIP-Eintrag '{$entryName}' überschreitet das Entpackungslimit von 10 MB (ZIP-Bomb-Schutz).");
                        }
                        if ($totalBytes > self::MAX_TOTAL_UNCOMPRESSED_BYTES) {
                            throw new InvalidArgumentException('ZIP-Archiv überschreitet das Gesamt-Entpackungslimit von 30 MB (ZIP-Bomb-Schutz).');
                        }
                        $content .= $chunk;
                    }
                } finally {
                    fclose($stream);
                }

                $entries[$entryName] = $content;
            }

            return $entries;
        } finally {
            $zip->close();
        }
    }

    /**
     * Portabler reiner PHP-PKZIP-Writer (DEFLATE via zlib oder STORE) für Umgebungen ohne `ext-zip`.
     *
     * @param array<string, string> $files
     */
    private function packZipPurePhp(array $files): string
    {
        $localData = '';
        $centralDir = '';
        $offset = 0;
        $count = 0;
        $useDeflate = function_exists('gzdeflate');

        foreach ($files as $name => $content) {
            $uncompSize = strlen($content);
            $crc = crc32($content);
            if ($useDeflate) {
                $compressed = gzdeflate($content, 6);
                if ($compressed === false) {
                    $method = 0;
                    $compData = $content;
                } else {
                    $method = 8;
                    $compData = $compressed;
                }
            } else {
                $method = 0;
                $compData = $content;
            }
            $compSize = strlen($compData);
            $nameLen = strlen($name);

            // Local file header (30 bytes + filename + data)
            $localHeader = pack(
                'VvvvvvVVVvv',
                0x04034B50, // signature
                20,         // version needed (2.0)
                0x0800,     // general purpose bit flag (UTF-8 filename)
                $method,    // compression method
                0,          // mod time
                0,          // mod date
                $crc,       // crc32
                $compSize,  // compressed size
                $uncompSize,// uncompressed size
                $nameLen,   // filename length
                0           // extra length
            );
            $localData .= $localHeader . $name . $compData;

            // Central directory header (46 bytes + filename)
            $centralDir .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014B50, // signature
                20,         // version made by
                20,         // version needed
                0x0800,     // UTF-8 flag
                $method,
                0,
                0,
                $crc,
                $compSize,
                $uncompSize,
                $nameLen,
                0,          // extra length
                0,          // comment length
                0,          // disk number
                0,          // internal attr
                0,          // external attr
                $offset     // local header offset
            ) . $name;

            $offset += strlen($localHeader) + $nameLen + $compSize;
            $count++;
        }

        // End of central directory record (22 bytes)
        $eocd = pack(
            'VvvvvVVv',
            0x06054B50,
            0,
            0,
            $count,
            $count,
            strlen($centralDir),
            $offset,
            0
        );

        return $localData . $centralDir . $eocd;
    }

    /**
     * Portabler gehärteter reiner PHP-PKZIP-Reader mit identischen ZIP-Bomb- & Zip-Slip-Schutzgrenzen.
     *
     * @return array<string, string>
     */
    private function extractZipPurePhp(string $filePath): array
    {
        $fileBytes = (int) (@filesize($filePath) ?: 0);
        if ($fileBytes <= 0 || $fileBytes > self::MAX_ARCHIVE_BYTES) {
            throw new InvalidArgumentException('ZIP-Archiv ist leer oder überschreitet 25 MB.');
        }

        $raw = file_get_contents($filePath, false, null, 0, self::MAX_ARCHIVE_BYTES + 1);
        if ($raw === false || strlen($raw) > self::MAX_ARCHIVE_BYTES) {
            throw new InvalidArgumentException('ZIP-Archiv konnte nicht gelesen werden oder überschreitet 25 MB.');
        }

        $eocdPos = strrpos($raw, "PK\x05\x06");
        if ($eocdPos === false || $eocdPos + 22 > strlen($raw)) {
            throw new InvalidArgumentException('ZIP-Archiv ist beschädigt (EOCD-Signatur fehlt).');
        }

        $eocd = unpack('Vsig/vdisk/vcd_disk/ventries_disk/ventries_total/Vcd_size/Vcd_offset/vcomment_len', substr($raw, $eocdPos, 22));
        if (!is_array($eocd)) {
            throw new InvalidArgumentException('ZIP-Archiv-Header konnte nicht gelesen werden.');
        }

        $entryCount = (int) $eocd['entries_total'];
        if ($entryCount <= 0) {
            throw new InvalidArgumentException('ZIP-Archiv enthält keine Dateien.');
        }
        if ($entryCount > self::MAX_ZIP_ENTRIES) {
            throw new InvalidArgumentException('ZIP-Archiv überschreitet das Limit von ' . self::MAX_ZIP_ENTRIES . ' Einträgen.');
        }

        $cdOffset = (int) $eocd['cd_offset'];
        $cdSize = (int) $eocd['cd_size'];
        if ($cdOffset < 0 || $cdSize < 0 || $cdOffset + $cdSize > strlen($raw)) {
            throw new InvalidArgumentException('Ungültige Central-Directory-Grenzen im ZIP-Archiv.');
        }

        $pos = $cdOffset;
        $cdEnd = $cdOffset + $cdSize;
        $entries = [];
        $totalUncompressed = 0;

        for ($i = 0; $i < $entryCount; $i++) {
            if ($pos + 46 > $cdEnd) {
                throw new InvalidArgumentException('Beschädigter Central-Directory-Eintrag im ZIP-Archiv.');
            }
            $cd = unpack(
                'Vsig/vmade/vneeded/vflags/vmethod/vmtime/vmdate/Vcrc/Vcomp_size/Vuncomp_size/vname_len/vextra_len/vcomment_len/vdisk/viattr/Veattr/Vlocal_offset',
                substr($raw, $pos, 46)
            );
            if (!is_array($cd) || (int) $cd['sig'] !== 0x02014B50) {
                throw new InvalidArgumentException('Ungültige Central-Directory-Signatur im ZIP-Archiv.');
            }

            $nameLen = (int) $cd['name_len'];
            $extraLen = (int) $cd['extra_len'];
            $commentLen = (int) $cd['comment_len'];
            if ($pos + 46 + $nameLen + $extraLen + $commentLen > $cdEnd) {
                throw new InvalidArgumentException('Ungültige Eintragsgrenzen im ZIP-Archiv.');
            }

            $entryName = substr($raw, $pos + 46, $nameLen);
            $pos += 46 + $nameLen + $extraLen + $commentLen;

            if (str_ends_with($entryName, '/')) {
                if ($entryName !== 'entities/') {
                    $this->assertSafeZipEntryPath(rtrim($entryName, '/'), allowManifest: false);
                }
                continue;
            }
            $this->assertSafeZipEntryPath($entryName, allowManifest: true);

            $localOffset = (int) $cd['local_offset'];
            if ($localOffset < 0 || $localOffset + 30 > strlen($raw)) {
                throw new InvalidArgumentException("Ungültiger Local-Header-Offset für '{$entryName}'.");
            }
            $lh = unpack(
                'Vsig/vneeded/vflags/vmethod/vmtime/vmdate/Vcrc/Vcomp_size/Vuncomp_size/vname_len/vextra_len',
                substr($raw, $localOffset, 30)
            );
            if (!is_array($lh) || (int) $lh['sig'] !== 0x04034B50) {
                throw new InvalidArgumentException("Ungültige Local-Header-Signatur für '{$entryName}'.");
            }

            $dataOffset = $localOffset + 30 + (int) $lh['name_len'] + (int) $lh['extra_len'];
            $compSize = (int) $cd['comp_size'];
            if ($compSize < 0 || $dataOffset + $compSize > strlen($raw)) {
                throw new InvalidArgumentException("Beschädigte Nutzdaten für '{$entryName}'.");
            }

            $compData = substr($raw, $dataOffset, $compSize);
            $method = (int) $cd['method'];
            $remainingBudget = self::MAX_TOTAL_UNCOMPRESSED_BYTES - $totalUncompressed;
            $maxAllowed = min(self::MAX_ENTRY_UNCOMPRESSED_BYTES, $remainingBudget);

            if ($method === 0) {
                if (strlen($compData) > $maxAllowed) {
                    throw new InvalidArgumentException("ZIP-Eintrag '{$entryName}' überschreitet das Entpackungslimit (ZIP-Bomb-Schutz).");
                }
                $uncompressed = $compData;
            } elseif ($method === 8) {
                if (!function_exists('gzinflate')) {
                    throw new RuntimeException('zlib-Erweiterung (gzinflate) ist zum Entpacken komprimierter ZIP-Pakete erforderlich.');
                }
                // Hartes C-seitiges Längenlimit verhindert RAM-Erschöpfung durch ZIP-Bomben ohne Vertrauen in Header-Größen
                $uncompressed = @gzinflate($compData, $maxAllowed + 1);
                if ($uncompressed === false) {
                    throw new InvalidArgumentException("ZIP-Eintrag '{$entryName}' überschreitet das Entpackungslimit oder ist defekt (ZIP-Bomb-Schutz).");
                }
                if (strlen($uncompressed) > $maxAllowed) {
                    throw new InvalidArgumentException("ZIP-Eintrag '{$entryName}' überschreitet das Entpackungslimit (ZIP-Bomb-Schutz).");
                }
            } else {
                throw new InvalidArgumentException("Nicht unterstützte ZIP-Kompressionsmethode ({$method}) für '{$entryName}'.");
            }

            $expectedCrc = (int) $cd['crc'] & 0xFFFFFFFF;
            $actualCrc = crc32($uncompressed) & 0xFFFFFFFF;
            if ($expectedCrc !== $actualCrc) {
                throw new InvalidArgumentException("CRC32-Prüfsummenfehler für ZIP-Eintrag '{$entryName}'.");
            }

            $totalUncompressed += strlen($uncompressed);
            if ($totalUncompressed > self::MAX_TOTAL_UNCOMPRESSED_BYTES) {
                throw new InvalidArgumentException('ZIP-Archiv überschreitet das Gesamt-Entpackungslimit von 30 MB (ZIP-Bomb-Schutz).');
            }

            $entries[$entryName] = $uncompressed;
        }

        return $entries;
    }

    /**
     * Striktes Zip-Slip- & Pfad-Containment für ZIP-Pakete.
     */
    private function assertSafeZipEntryPath(string $entryName, bool $allowManifest): void
    {
        if (
            $entryName === ''
            || str_contains($entryName, "\0")
            || str_contains($entryName, '\\')
            || str_starts_with($entryName, '/')
            || str_contains($entryName, '..')
            || preg_match('/[\x00-\x1F\x7F]/', $entryName) === 1
        ) {
            throw new InvalidArgumentException("Unsicherer Dateipfad im ZIP-Archiv abgewiesen: '{$entryName}'.");
        }

        if ($allowManifest && $entryName === 'manifest.json') {
            return;
        }

        if (preg_match('#^entities/[a-zA-Z0-9._-]+\.csv$#', $entryName) !== 1) {
            throw new InvalidArgumentException("Unerlaubter Dateipfad im Datenpaket abgewiesen: '{$entryName}'. Zulässig sind ausschließlich manifest.json und entities/*.csv.");
        }
    }

    // =========================================================================
    // 5. CSV-HELFER (BOM, SEMIKOLON, CSV-INJECTION-SCHUTZ)
    // =========================================================================

    /**
     * @param list<string> $columns
     * @param list<array<string, mixed>> $records
     */
    private function renderCsvBytes(array $columns, array $records): string
    {
        $fp = fopen('php://memory', 'r+b');
        if ($fp === false) {
            throw new RuntimeException('Konnte CSV-Speicherstream nicht öffnen.');
        }

        fwrite($fp, pack('H*', 'EFBBBF'));
        fputcsv($fp, CsvSafetyHelper::sanitizeRow($columns), ';', '"', '');

        foreach ($records as $row) {
            $line = [];
            foreach ($columns as $col) {
                $val = $row[$col] ?? '';
                if (is_bool($val)) {
                    $val = $val ? '1' : '0';
                } elseif (is_array($val)) {
                    $val = json_encode($val, JSON_UNESCAPED_UNICODE);
                }
                $line[] = (string) ($val ?? '');
            }
            fputcsv($fp, CsvSafetyHelper::sanitizeRow($line), ';', '"', '');
        }

        rewind($fp);
        $bytes = (string) stream_get_contents($fp);
        fclose($fp);
        return $bytes;
    }

    /**
     * @return list<array<string, string>>
     */
    private function parseCsvString(string $csvBytes): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'sa_pkg_csv_');
        if ($tmp === false) {
            throw new RuntimeException('Temporäre CSV-Datei konnte nicht erstellt werden.');
        }

        try {
            file_put_contents($tmp, $csvBytes);
            $parsed = $this->csvParser->parseFile($tmp);
            return $parsed['rows'];
        } finally {
            @unlink($tmp);
        }
    }
}
