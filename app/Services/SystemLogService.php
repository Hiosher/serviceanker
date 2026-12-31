<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DemoMode;
use App\DTOs\LogDirectoryDiagnosticDto;
use App\DTOs\LogEntryDto;
use App\DTOs\LogFileInfoDto;
use App\DTOs\LogReadRequestDto;
use App\DTOs\LogReadResultDto;
use App\DTOs\LogRotationResultDto;
use App\DTOs\RecordAuditLogDto;
use App\Enums\LogSeverity;
use App\Exceptions\ValidationException;
use Throwable;

/**
 * Gehärteter Service für die Web-GUI-Einsicht, Suche, Redaction, Streaming-Downloads
 * und manuelle Rotation von System-Logdateien unter `storage/logs/` (F-128).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Striktes Pfad-Containment via `realpath()`, Symlink-Ausschluss (`is_link()`) und
 *   Dateinamen-Allowlist ausschließlich für reguläre `*.log`-Dateien sowie rotierte
 *   Generationen `*.log.<N>` und `*.log.<N>.gz` (keine `.lock`, `.gitkeep`, Dotfiles oder
 *   `install_report_*`).
 * - Automatische Secret-Redaction erfolgt konsequent VOR jeder Such-/Filterauswertung sowie
 *   beim Streaming-Download (verhindert Such-Orakel auf maskierte Secrets); IP-Adressen bleiben
 *   für die technische Diagnose ungekürzt lesbar.
 * - Konstanter Speicherverbrauch durch 64-KiB-Rückwärts-Chunking bei unkomprimierten Dateien
 *   sowie begrenztes Streaming-Dekomprimieren (Gzip-Bomb-Schutz) bei `.gz`-Archiven.
 * - Revisionssichere Protokollierung (`audit_logs`) für Downloads und manuelle Rotationen;
 *   reines Lesen erzeugt keinen Audit-Noise.
 */
final class SystemLogService
{
    public const ALLOWED_FILENAME_REGEX = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,120}\.log(?:\.[1-9]\d{0,2}(?:\.gz)?)?$/';

    private const READ_CHUNK_BYTES               = 65536;    // 64 KiB
    private const STACKTRACE_BACKTRACK_BYTES     = 16384;    // 16 KiB für vollständigen Stacktrace-Kopf
    private const EXACT_LINE_COUNT_MAX_OFFSET    = 26214400; // 25 MiB Grenze für exakte 1-basierte Zeilennummern
    private const MAX_VIEWER_GZ_UNCOMPRESSED     = 26214400; // 25 MiB Gzip-Cap für Online-Ansicht
    private const MAX_VIEWER_GZ_LINES            = 250000;
    private const MAX_DOWNLOAD_GZ_UNCOMPRESSED   = 52428800; // 50 MiB Gzip-Cap für Downloads
    private const MAX_LINE_BYTES                 = 8192;

    private string $logDirectory;
    private LogRotationService $logRotationService;

    public function __construct(
        ?string $logDirectory = null,
        private readonly ?AuditLoggerService $auditLogger = null,
        ?LogRotationService $logRotationService = null,
        private readonly ?string $phpErrorLogOverride = null,
        private readonly ?bool $demoModeOverride = null,
    ) {
        $this->logDirectory = $logDirectory ?? (dirname(__DIR__, 2) . '/storage/logs');
        $this->logRotationService = $logRotationService ?? new LogRotationService($this->logDirectory);
    }

    // =========================================================================
    // 1. DATEI-INVENTAR, CONTAINMENT & DIAGNOSE
    // =========================================================================

    /**
     * Listet alle zulässigen aktiven `*.log`-Dateien und rotierten Archive unter `storage/logs/`.
     *
     * @return list<LogFileInfoDto>
     */
    public function listFiles(): array
    {
        $resolvedDir = realpath($this->logDirectory);
        if ($resolvedDir === false || !is_dir($resolvedDir)) {
            return [];
        }

        $entries = @scandir($resolvedDir);
        if (!is_array($entries)) {
            return [];
        }

        $files = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $resolved = $this->resolveSafeFileInternal($resolvedDir, $entry);
            if ($resolved === null) {
                continue;
            }
            $files[] = $resolved['info'];
        }

        usort($files, static function (LogFileInfoDto $a, LogFileInfoDto $b): int {
            if ($a->isArchive !== $b->isArchive) {
                return $a->isArchive ? 1 : -1;
            }

            if (!$a->isArchive) {
                $priority = static fn(string $name): int => match ($name) {
                    'php_error.log' => 0,
                    'worker.log'    => 1,
                    'cron.log'      => 2,
                    default         => 10,
                };
                $pa = $priority($a->name);
                $pb = $priority($b->name);
                if ($pa !== $pb) {
                    return $pa <=> $pb;
                }
                return strcasecmp($a->name, $b->name);
            }

            $baseCmp = strcasecmp($a->baseName, $b->baseName);
            if ($baseCmp !== 0) {
                return $baseCmp;
            }

            return ($a->archiveGeneration ?? 0) <=> ($b->archiveGeneration ?? 0);
        });

        return $files;
    }

    /**
     * Ermittelt eine kompakte Verzeichnis-Zusammenfassung für die Log-Kopfzeile.
     *
     * @return array{
     *     total_bytes: int,
     *     total_human: string,
     *     active_count: int,
     *     archive_count: int,
     *     status: 'ok'|'warning'|'danger'
     * }
     */
    public function getDirectorySummary(): array
    {
        $summary = $this->logRotationService->getLogDirectorySummary();

        return [
            'total_bytes'   => (int) $summary['total_bytes'],
            'total_human'   => self::formatBytes((int) $summary['total_bytes']),
            'active_count'  => (int) $summary['active_log_count'],
            'archive_count' => (int) $summary['archive_count'],
            'status'        => (string) $summary['status'],
        ];
    }

    /**
     * Löst einen vom Client übergebenen Dateinamen fail-closed innerhalb von `storage/logs/` auf.
     *
     * @return array{path: string, info: LogFileInfoDto}|null
     */
    public function resolveSafeFile(string $fileName): ?array
    {
        $resolvedDir = realpath($this->logDirectory);
        if ($resolvedDir === false || !is_dir($resolvedDir)) {
            return null;
        }

        return $this->resolveSafeFileInternal($resolvedDir, $fileName);
    }

    /**
     * Prüft, ob das konfigurierte PHP `error_log` innerhalb von `storage/logs/` liegt (Bare-Metal-Hinweis).
     */
    public function getPhpErrorLogDiagnostic(): LogDirectoryDiagnosticDto
    {
        if ($this->isDemoModeEnabled()) {
            return new LogDirectoryDiagnosticDto(
                errorLogSetting:         '',
                pointsInsideStorageLogs: true,
                showWarning:             false,
                recommendedDirective:    '',
                hiddenInDemo:            true,
            );
        }

        $resolvedDir = realpath($this->logDirectory);
        $rawSetting = $this->phpErrorLogOverride !== null
            ? trim($this->phpErrorLogOverride)
            : trim((string) ini_get('error_log'));

        $recommendedPath = ($resolvedDir !== false ? $resolvedDir : $this->logDirectory) . DIRECTORY_SEPARATOR . 'php_error.log';
        $recommendedDirective = 'error_log = "' . $recommendedPath . '"';

        if ($rawSetting === '' || strtolower($rawSetting) === 'syslog' || $resolvedDir === false) {
            return new LogDirectoryDiagnosticDto(
                errorLogSetting:         $rawSetting,
                pointsInsideStorageLogs: false,
                showWarning:             true,
                recommendedDirective:    $recommendedDirective,
            );
        }

        $normalizedDir = rtrim(str_replace('\\', '/', $resolvedDir), '/') . '/';
        $candidatePath = realpath($rawSetting);
        if ($candidatePath === false) {
            $parentReal = realpath(dirname($rawSetting));
            if ($parentReal !== false) {
                $candidatePath = $parentReal . DIRECTORY_SEPARATOR . basename($rawSetting);
            }
        }

        $pointsInside = false;
        if (is_string($candidatePath) && $candidatePath !== '') {
            $normalizedCandidate = str_replace('\\', '/', $candidatePath);
            $pointsInside = str_starts_with($normalizedCandidate, $normalizedDir);
        }

        return new LogDirectoryDiagnosticDto(
            errorLogSetting:         $rawSetting,
            pointsInsideStorageLogs: $pointsInside,
            showWarning:             !$pointsInside,
            recommendedDirective:    $recommendedDirective,
        );
    }

    /**
     * Erzeugt eine eindeutige, kompakte Fehler-Referenz-ID für HTTP-500-Meldungen (`ERR-YYYYMMDD-XXXXXX`).
     */
    public static function generateErrorReferenceId(): string
    {
        return 'ERR-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    // =========================================================================
    // 2. LOG-LESEN, RÜCKWÄRTS-SUCHE & STRUKTURIERTES PARSEN
    // =========================================================================

    public function readLog(LogReadRequestDto $request): LogReadResultDto
    {
        $resolved = $this->resolveSafeFile($request->fileName);
        if ($resolved === null) {
            throw new ValidationException('Die angeforderte Logdatei ist ungültig oder existiert nicht.');
        }

        $filePath = $resolved['path'];
        $fileInfo = $resolved['info'];

        if ($fileInfo->isCompressed) {
            return $this->readCompressedFile($filePath, $fileInfo, $request);
        }

        return $this->readUncompressedFile($filePath, $fileInfo, $request);
    }

    /**
     * Liest unkomprimierte `.log`- und `.log.<N>`-Dateien speicherschonend rückwärts in 64-KiB-Chunks.
     */
    private function readUncompressedFile(string $filePath, LogFileInfoDto $fileInfo, LogReadRequestDto $request): LogReadResultDto
    {
        $fh = @fopen($filePath, 'rb');
        if ($fh === false) {
            throw new ValidationException('Die Logdatei konnte nicht zum Lesen geöffnet werden.');
        }

        try {
            $stat = fstat($fh);
            $fileSize = is_array($stat) ? (int) ($stat['size'] ?? 0) : 0;

            if ($fileSize <= 0) {
                return new LogReadResultDto(
                    file:                   $fileInfo,
                    entries:                [],
                    rawLines:               [],
                    totalReturnedLines:     0,
                    hasOlder:               false,
                    nextBeforeOffset:       null,
                    nextBeforeLine:         null,
                    scanLimitReached:       false,
                    scannedBytes:           0,
                    scannedLines:           0,
                    redactedMatches:        0,
                    decompressionTruncated: false,
                    sortOrder:              $request->sortOrder,
                    isFiltered:             $request->isFiltered(),
                );
            }

            $endOffset = $request->beforeOffsetBytes !== null
                ? min($fileSize, max(0, $request->beforeOffsetBytes))
                : $fileSize;

            if ($endOffset <= 0) {
                return new LogReadResultDto(
                    file:                   $fileInfo,
                    entries:                [],
                    rawLines:               [],
                    totalReturnedLines:     0,
                    hasOlder:               false,
                    nextBeforeOffset:       null,
                    nextBeforeLine:         null,
                    scanLimitReached:       false,
                    scannedBytes:           0,
                    scannedLines:           0,
                    redactedMatches:        0,
                    decompressionTruncated: false,
                    sortOrder:              $request->sortOrder,
                    isFiltered:             $request->isFiltered(),
                );
            }

            $isFiltered = $request->isFiltered();
            $targetLineBuffer = $isFiltered ? $request->maxScanLines : ($request->limitLines + 40);
            $maxScanBytes = $request->maxScanBytes;

            $cursor = $endOffset;
            $scannedBytes = 0;
            $newlineCount = 0;
            $chunks = [];

            while ($cursor > 0 && $scannedBytes < $maxScanBytes) {
                $bytesToRead = min(self::READ_CHUNK_BYTES, $cursor, $maxScanBytes - $scannedBytes);
                $cursor -= $bytesToRead;
                if (fseek($fh, $cursor, SEEK_SET) !== 0) {
                    break;
                }

                $chunk = fread($fh, $bytesToRead);
                if (!is_string($chunk) || $chunk === '') {
                    break;
                }

                $chunks[] = $chunk;
                $scannedBytes += strlen($chunk);
                $newlineCount += substr_count($chunk, "\n");

                if ($newlineCount >= $targetLineBuffer) {
                    break;
                }
            }

            $buffer = implode('', array_reverse($chunks));
            $windowStart = $cursor;

            // Falls wir mitten in einer Datei begonnen haben, ggf. abgeschnittene erste Zeile sauber überspringen
            $actualStartOffset = $windowStart;
            if ($windowStart > 0) {
                $firstNl = strpos($buffer, "\n");
                if ($firstNl === false) {
                    $buffer = '';
                    $actualStartOffset = $endOffset;
                } else {
                    $buffer = substr($buffer, $firstNl + 1);
                    $actualStartOffset = $windowStart + $firstNl + 1;
                }
            }

            // Falls das Fenster mit einer Stacktrace-Fortsetzungszeile beginnt, bis zu 16 KiB zurücklesen,
            // um den zugehörigen Fehlerkopf nicht abzuschneiden.
            if ($actualStartOffset > 0 && $buffer !== '') {
                $firstLineEnd = strpos($buffer, "\n");
                $firstLine = $firstLineEnd === false ? $buffer : substr($buffer, 0, $firstLineEnd);
                if ($this->isContinuationLine(rtrim($firstLine, "\r"))) {
                    $extraBytes = min(self::STACKTRACE_BACKTRACK_BYTES, $actualStartOffset);
                    $extraStart = $actualStartOffset - $extraBytes;
                    if (fseek($fh, $extraStart, SEEK_SET) === 0) {
                        $extraChunk = fread($fh, $extraBytes);
                        if (is_string($extraChunk) && $extraChunk !== '') {
                            if ($extraStart > 0) {
                                $nlPos = strpos($extraChunk, "\n");
                                if ($nlPos !== false) {
                                    $extraChunk = substr($extraChunk, $nlPos + 1);
                                    $extraStart += $nlPos + 1;
                                } else {
                                    $extraChunk = '';
                                    $extraStart = $actualStartOffset;
                                }
                            }
                            if ($extraChunk !== '') {
                                $buffer = $extraChunk . $buffer;
                                $actualStartOffset = $extraStart;
                                $scannedBytes += strlen($extraChunk);
                            }
                        }
                    }
                }
            }

            // Zeilen mit exaktem Byte-Offset aufspalten
            $rawRecords = $this->splitBufferWithOffsets($buffer, $actualStartOffset);
            $scannedLines = count($rawRecords);

            // Exakte 1-basierte Start-Zeilennummer für Dateien bis 25 MiB Offset ermitteln
            $baseLineNumber = 1;
            if ($actualStartOffset > 0 && $actualStartOffset <= self::EXACT_LINE_COUNT_MAX_OFFSET) {
                $baseLineNumber = 1 + $this->countNewlinesBeforeOffset($fh, $actualStartOffset);
            }

            // Redaction vor Parsen & Filtern (verhindert Such-Orakel auf maskierte Secrets)
            $redactedRecords = [];
            $totalRedacted = 0;
            $inPemBlock = false;
            foreach ($rawRecords as $idx => $rec) {
                $rawText = $rec['text'];
                // SA-AUD-M13: Beginnt ein 64-KiB-Rueckwaerts-Chunk mitten in einem mehrzeiligen PEM-Private-Key,
                // erscheint die END-Markierung ohne vorangehendes BEGIN -> vorangehende Base64-Restzeilen redaktieren.
                if (
                    !$inPemBlock
                    && preg_match('/-----END\s+[A-Z0-9 ]*PRIVATE KEY-----/i', $rawText) === 1
                    && preg_match('/-----BEGIN\s+[A-Z0-9 ]*PRIVATE KEY-----/i', $rawText) !== 1
                ) {
                    for ($back = count($redactedRecords) - 1; $back >= 0; $back--) {
                        $prevTrim = trim((string) $redactedRecords[$back]['text']);
                        if ($prevTrim === '' || preg_match('/^[A-Za-z0-9+\/=]{16,}$/', $prevTrim) !== 1) {
                            break;
                        }
                        $redactedRecords[$back]['text'] = '[REDACTED_PRIVATE_KEY]';
                        $redactedRecords[$back]['redacted_count']++;
                        $totalRedacted++;
                    }
                }

                $redacted = $this->redactLine($rawText, $inPemBlock);
                $totalRedacted += $redacted['count'];
                $redactedRecords[] = [
                    'line'           => $baseLineNumber + $idx,
                    'byte_offset'    => $rec['byte_offset'],
                    'text'           => $redacted['text'],
                    'redacted_count' => $redacted['count'],
                ];
            }

            $allEntries = $this->parseEntries($redactedRecords);
            $filteredEntries = $this->filterEntries($allEntries, $request->severity, $request->searchQuery);

            // Neueste Einträge bis zum Zeilenlimit behalten (Einträge inkl. Stacktrace bleiben ungeteilt)
            $selectedEntries = $this->selectNewestEntriesByLineLimit($filteredEntries, $request->limitLines);

            // Nächster Offset für „Ältere Zeilen laden“
            $nextBeforeOffset = null;
            $hasOlder = false;
            if ($isFiltered) {
                $hasOlder = $actualStartOffset > 0;
                $nextBeforeOffset = $hasOlder ? $actualStartOffset : null;
            } elseif ($selectedEntries !== []) {
                $firstSelectedLine = $selectedEntries[0]->startLine;
                $firstRecordOffset = $this->findByteOffsetForLine($redactedRecords, $firstSelectedLine) ?? $actualStartOffset;
                $hasOlder = $firstRecordOffset > 0;
                $nextBeforeOffset = $hasOlder ? $firstRecordOffset : null;
            } else {
                $hasOlder = $actualStartOffset > 0;
                $nextBeforeOffset = $hasOlder ? $actualStartOffset : null;
            }

            $scanLimitReached = $isFiltered
                && $actualStartOffset > 0
                && ($scannedBytes >= $maxScanBytes || $scannedLines >= $request->maxScanLines);

            return $this->finalizeReadResult(
                fileInfo:               $fileInfo,
                selectedEntries:        $selectedEntries,
                hasOlder:               $hasOlder,
                nextBeforeOffset:       $nextBeforeOffset,
                nextBeforeLine:         null,
                scanLimitReached:       $scanLimitReached,
                scannedBytes:           $scannedBytes,
                scannedLines:           $scannedLines,
                redactedMatches:        $totalRedacted,
                decompressionTruncated: false,
                request:                $request,
            );
        } finally {
            fclose($fh);
        }
    }

    /**
     * Liest `.gz`-komprimierte Log-Archive zeilenweise per Streaming-Dekomprimierung mit Gzip-Bomb-Schutz.
     */
    private function readCompressedFile(string $filePath, LogFileInfoDto $fileInfo, LogReadRequestDto $request): LogReadResultDto
    {
        if (!function_exists('gzopen') || !function_exists('gzgets') || !function_exists('gzclose')) {
            throw new ValidationException('Die PHP-Zlib-Erweiterung ist nicht verfügbar – .gz-Archive können nicht dekomprimiert werden.');
        }

        $gz = @gzopen($filePath, 'rb');
        if ($gz === false) {
            throw new ValidationException('Das komprimierte Log-Archiv konnte nicht geöffnet werden.');
        }

        try {
            $isFiltered = $request->isFiltered();
            $maxUncompressed = max($request->maxScanBytes, self::MAX_VIEWER_GZ_UNCOMPRESSED);
            $windowCapLines = $isFiltered ? $request->maxScanLines : ($request->limitLines + 80);

            $ring = [];
            $lineNo = 0;
            $scannedBytes = 0;
            $totalRedacted = 0;
            $decompressionTruncated = false;
            $inPemBlock = false;

            while (!gzeof($gz)) {
                $rawLine = gzgets($gz, self::MAX_LINE_BYTES);
                if (!is_string($rawLine)) {
                    break;
                }

                $lineLen = strlen($rawLine);
                if ($scannedBytes + $lineLen > $maxUncompressed || $lineNo >= self::MAX_VIEWER_GZ_LINES) {
                    $decompressionTruncated = true;
                    break;
                }

                $scannedBytes += $lineLen;
                $lineNo++;

                if ($request->beforeLine !== null && $lineNo >= $request->beforeLine) {
                    break;
                }

                $cleanLine = rtrim($rawLine, "\r\n");
                $redacted = $this->redactLine($cleanLine, $inPemBlock);
                $totalRedacted += $redacted['count'];

                $ring[] = [
                    'line'           => $lineNo,
                    'byte_offset'    => 0,
                    'text'           => $redacted['text'],
                    'redacted_count' => $redacted['count'],
                ];

                if (count($ring) > $windowCapLines) {
                    array_shift($ring);
                }
            }

            $scannedLines = $lineNo;
            $windowFirstLine = $ring !== [] ? (int) $ring[0]['line'] : 1;

            $allEntries = $this->parseEntries($ring);
            $filteredEntries = $this->filterEntries($allEntries, $request->severity, $request->searchQuery);
            $selectedEntries = $this->selectNewestEntriesByLineLimit($filteredEntries, $request->limitLines);

            $nextBeforeLine = null;
            $hasOlder = false;
            if ($isFiltered) {
                $hasOlder = $windowFirstLine > 1;
                $nextBeforeLine = $hasOlder ? $windowFirstLine : null;
            } elseif ($selectedEntries !== []) {
                $firstSelectedLine = $selectedEntries[0]->startLine;
                $hasOlder = $firstSelectedLine > 1;
                $nextBeforeLine = $hasOlder ? $firstSelectedLine : null;
            } else {
                $hasOlder = $windowFirstLine > 1;
                $nextBeforeLine = $hasOlder ? $windowFirstLine : null;
            }

            $scanLimitReached = $decompressionTruncated || ($isFiltered && $windowFirstLine > 1);

            return $this->finalizeReadResult(
                fileInfo:               $fileInfo,
                selectedEntries:        $selectedEntries,
                hasOlder:               $hasOlder,
                nextBeforeOffset:       null,
                nextBeforeLine:         $nextBeforeLine,
                scanLimitReached:       $scanLimitReached,
                scannedBytes:           $scannedBytes,
                scannedLines:           $scannedLines,
                redactedMatches:        $totalRedacted,
                decompressionTruncated: $decompressionTruncated,
                request:                $request,
            );
        } finally {
            gzclose($gz);
        }
    }

    // =========================================================================
    // 3. SECRET-REDACTION (VOR SUCHE & BEI DOWNLOADS)
    // =========================================================================

    /**
     * Maskiert bekannte Secret-Muster in einer Logzeile mit `[REDACTED]`.
     * IPv4-/IPv6-Adressen bleiben für die technische Fehlerdiagnose bewusst ungekürzt erhalten.
     *
     * @return array{text: string, count: int}
     */
    public function redactLine(string $line, bool &$inPemBlock = false): array
    {
        $count = 0;

        // 1. Mehrzeilige & einzeilige PEM-Private-Key-Blöcke
        if ($inPemBlock) {
            $count++;
            if (preg_match('/-----END\s+[A-Z0-9 ]*PRIVATE KEY-----/i', $line) === 1) {
                $inPemBlock = false;
            }
            return ['text' => '[REDACTED_PRIVATE_KEY]', 'count' => $count];
        }

        if (preg_match('/-----BEGIN\s+[A-Z0-9 ]*PRIVATE KEY-----/i', $line) === 1) {
            $count++;
            if (preg_match('/-----END\s+[A-Z0-9 ]*PRIVATE KEY-----/i', $line) !== 1) {
                $inPemBlock = true;
            }
            $replaced = preg_replace(
                '/-----BEGIN\s+[A-Z0-9 ]*PRIVATE KEY-----.*?(?:-----END\s+[A-Z0-9 ]*PRIVATE KEY-----|$)/is',
                '[REDACTED_PRIVATE_KEY]',
                $line
            );
            return ['text' => is_string($replaced) ? $replaced : '[REDACTED_PRIVATE_KEY]', 'count' => $count];
        }

        // SA-AUD-M13: Verwaiste PEM-Endmarkierung (z. B. nach Chunk-Grenze) stets maskieren
        if (preg_match('/-----END\s+[A-Z0-9 ]*PRIVATE KEY-----/i', $line) === 1) {
            $count++;
            $replaced = preg_replace('/-----END\s+[A-Z0-9 ]*PRIVATE KEY-----/i', '[REDACTED_PRIVATE_KEY]', $line);
            return ['text' => is_string($replaced) ? $replaced : '[REDACTED_PRIVATE_KEY]', 'count' => $count];
        }

        // 2. HTTP Authorization / Proxy-Authorization Header (Klartext & JSON)
        $line = $this->replaceCount(
            '/(["\']?\b(?:Proxy-)?Authorization\b["\']?\s*[:=]\s*)(?:"(?:(?:Bearer|Basic|Digest|Token)\s+)?[^"\r\n]+"|\'(?:(?:Bearer|Basic|Digest|Token)\s+)?[^\'\r\n]+\'|(?:(?:Bearer|Basic|Digest|Token)\s+)?[^\s"\',;\]\}]+)/i',
            '$1[REDACTED]',
            $line,
            $count
        );

        // 3. Freistehende Bearer-Tokens
        $line = $this->replaceCount(
            '/\bBearer\s+(?!\[REDACTED\])[A-Za-z0-9\-._~+\/]{10,}=*/i',
            'Bearer [REDACTED]',
            $line,
            $count
        );

        // 4. HTTP Cookie / Set-Cookie Header
        $line = $this->replaceCount(
            '/\b(Set-Cookie|Cookie)\s*:\s*[^\r\n]+/i',
            '$1: [REDACTED]',
            $line,
            $count
        );

        // 5. Benannte Session-/CSRF-Cookies & Tokens in URLs/Logs
        $line = $this->replaceCount(
            '/\b(SERVICEANKER_SID|SERVICEANKER_GCSRF|SERVICEANKER_OIDC_TX|PHPSESSID|_csrf_token|csrf_token|remember_token)\s*=\s*(?!\[REDACTED\])[^;\s"\',&\]\}]+/i',
            '$1=[REDACTED]',
            $line,
            $count
        );

        // 5b. Sensible Einmal-Token-URLs (/password-reset/<token>, /feedback/<token>, SA-AUD-M13)
        $line = $this->replaceCount(
            '/(\/(?:password-reset|feedback)\/)(?!\[REDACTED\])[A-Za-z0-9\-._~]{12,}/i',
            '$1[REDACTED]',
            $line,
            $count
        );

        // 5c. Bekannte Provider-API-Keys & Cloud-Credentials (OpenAI, GitHub, Slack, AWS, SA-AUD-M13)
        $line = $this->replaceCount(
            '/\b(?:sk-[A-Za-z0-9_\-]{20,}|gh[pousr]_[A-Za-z0-9]{20,}|xox[baprs]-[A-Za-z0-9\-]{10,}|AKIA[0-9A-Z]{16})\b/',
            '[REDACTED]',
            $line,
            $count
        );

        // 6. JWT-Tokens (Header.Payload.Signature)
        $line = $this->replaceCount(
            '/\beyJ[A-Za-z0-9_-]{8,}\.eyJ[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}\b/',
            '[REDACTED]',
            $line,
            $count
        );

        // 7. URL-/DSN-Credentials (scheme://user:pass@host -> scheme://user:[REDACTED]@host)
        $line = $this->replaceCount(
            '/\b([a-z][a-z0-9+.-]{1,15}:\/\/[^\/\s:@"\'<>]{1,100}:)(?!\[REDACTED\])([^\/\s@"\'<>]{1,200})(@)/i',
            '$1[REDACTED]$3',
            $line,
            $count
        );

        // 8. Key-Value-Secrets (JSON, ENV, Query-Strings, PHP-Arrays; inkl. SA-AUD-M13-Erweiterungen)
        $line = (string) preg_replace_callback(
            '/(["\']?\b(?:db_password|db_pass|smtp_password|smtp_pass|imap_password|ldap_bind_password|client_secret|oidc_client_secret|app_key|encryption_key|api_key|apikey|api_secret|secret_key|secret_token|signing_secret|access_token|refresh_token|id_token|reset_token|scim_token|scim_bearer_token|bearer_token|totp_secret|mfa_secret|recovery_code|backup_codes|private_key|passphrase|webhook_secret|webhook_token|auth_token|x-api-key|x_api_key|password|passwd|pwd)\b["\']?\s*(?:=>|=|:)\s*)(?:"([^"\r\n]*)"|\'([^\'\r\n]*)\'|([^\s,&;\]\}"\']+))/i',
            static function (array $m) use (&$count): string {
                $prefix = $m[1];
                $rawVal = $m[2] !== '' ? $m[2] : ($m[3] !== '' ? $m[3] : ($m[4] ?? ''));
                $normalized = strtolower(trim($rawVal));
                if (
                    $normalized === ''
                    || $normalized === '[redacted]'
                    || $normalized === 'null'
                    || $normalized === 'true'
                    || $normalized === 'false'
                    || $normalized === '0'
                    || $normalized === '1'
                ) {
                    return $m[0];
                }

                $count++;
                if ($m[2] !== '') {
                    return $prefix . '"[REDACTED]"';
                }
                if ($m[3] !== '') {
                    return $prefix . "'[REDACTED]'";
                }
                return $prefix . '[REDACTED]';
            },
            $line
        );

        return ['text' => $line, 'count' => $count];
    }

    // =========================================================================
    // 4. STREAMING-DOWNLOAD & MANUELLE ROTATION (MIT AUDIT-TRAIL)
    // =========================================================================

    /**
     * Erzeugt einen sicheren ASCII-Dateinamen für den Download (entfernt `.gz`, da redaktiert als Klartext gestreamt).
     */
    public function buildDownloadFilename(LogFileInfoDto $fileInfo, bool $filtered): string
    {
        $name = $fileInfo->isCompressed && str_ends_with($fileInfo->name, '.gz')
            ? substr($fileInfo->name, 0, -3)
            : $fileInfo->name;

        $sanitized = preg_replace('/[^A-Za-z0-9._-]/', '_', $name) ?? 'system.log';
        if ($filtered) {
            $sanitized .= '.filtered.log';
        } elseif (!str_ends_with($sanitized, '.log')) {
            $sanitized .= '.log';
        }

        return $sanitized;
    }

    /**
     * Entfernt ANSI-Escape-Sequenzen und C0-Steuerzeichen (außer Tab) vor dem Log-Download,
     * um Terminal-Injection beim lokalen Öffnen mit `cat`/`less` zu verhindern (SA-AUD-M13).
     */
    public static function sanitizeDownloadLine(string $line): string
    {
        $line = preg_replace('/\x1B(?:\[[0-9;?]*[ -\/]*[@-~]|\][^\x07\x1B]*(?:\x07|\x1B\\\\)|[@-Z\\\\-_])/', '', $line) ?? $line;
        $line = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $line) ?? $line;
        return $line;
    }

    /**
     * Streamt eine Logdatei (komplett oder als gefilterten Ausschnitt) redaktiert in einen Ausgabestream
     * und protokolliert den Download revisionssicher im Audit-Trail.
     *
     * @param resource $outputStream
     * @return array{
     *     file_name: string,
     *     download_filename: string,
     *     bytes_written: int,
     *     redacted_matches: int,
     *     decompression_truncated: bool,
     *     mode: 'full'|'filtered'
     * }
     */
    public function streamDownload(
        string $fileName,
        bool $filtered,
        LogReadRequestDto $filterRequest,
        mixed $outputStream,
        int $actorUserId,
        string $ipAddress,
        string $userAgent,
    ): array {
        $resolved = $this->resolveSafeFile($fileName);
        if ($resolved === null) {
            throw new ValidationException('Die angeforderte Logdatei ist ungültig oder existiert nicht.');
        }

        $filePath = $resolved['path'];
        $fileInfo = $resolved['info'];
        $downloadFilename = $this->buildDownloadFilename($fileInfo, $filtered);
        $bytesWritten = 0;
        $redactedMatches = 0;
        $decompressionTruncated = false;

        if ($filtered) {
            $result = $this->readLog($filterRequest);
            $redactedMatches = $result->redactedMatches;
            $decompressionTruncated = $result->decompressionTruncated;

            foreach ($result->entries as $entry) {
                foreach ($entry->rawLines as $rawLine) {
                    $chunk = self::sanitizeDownloadLine($rawLine) . "\n";
                    fwrite($outputStream, $chunk);
                    $bytesWritten += strlen($chunk);
                }
            }
        } elseif ($fileInfo->isCompressed) {
            if (!function_exists('gzopen') || !function_exists('gzgets') || !function_exists('gzclose')) {
                throw new ValidationException('Die PHP-Zlib-Erweiterung ist nicht verfügbar.');
            }
            $gz = @gzopen($filePath, 'rb');
            if ($gz === false) {
                throw new ValidationException('Das komprimierte Log-Archiv konnte nicht geöffnet werden.');
            }
            try {
                $uncompressedBytes = 0;
                $inPemBlock = false;
                while (!gzeof($gz)) {
                    $rawLine = gzgets($gz, self::MAX_LINE_BYTES);
                    if (!is_string($rawLine)) {
                        break;
                    }
                    $uncompressedBytes += strlen($rawLine);
                    if ($uncompressedBytes > self::MAX_DOWNLOAD_GZ_UNCOMPRESSED) {
                        $decompressionTruncated = true;
                        $notice = "\n[ServiceAnker] Download-Limit (50 MiB entpackt) erreicht – Ausgabe zum Schutz vor Ressourcenüberlastung beendet.\n";
                        fwrite($outputStream, $notice);
                        $bytesWritten += strlen($notice);
                        break;
                    }

                    $clean = rtrim($rawLine, "\r\n");
                    $redacted = $this->redactLine($clean, $inPemBlock);
                    $redactedMatches += $redacted['count'];
                    $out = self::sanitizeDownloadLine($redacted['text']) . "\n";
                    fwrite($outputStream, $out);
                    $bytesWritten += strlen($out);
                }
            } finally {
                gzclose($gz);
            }
        } else {
            $fh = @fopen($filePath, 'rb');
            if ($fh === false) {
                throw new ValidationException('Die Logdatei konnte nicht geöffnet werden.');
            }
            try {
                $inPemBlock = false;
                while (!feof($fh)) {
                    $rawLine = fgets($fh, self::MAX_LINE_BYTES);
                    if (!is_string($rawLine)) {
                        break;
                    }
                    $clean = rtrim($rawLine, "\r\n");
                    $redacted = $this->redactLine($clean, $inPemBlock);
                    $redactedMatches += $redacted['count'];
                    $out = self::sanitizeDownloadLine($redacted['text']) . "\n";
                    fwrite($outputStream, $out);
                    $bytesWritten += strlen($out);
                }
            } finally {
                fclose($fh);
            }
        }

        $this->recordAudit(new RecordAuditLogDto(
            actorUserId: $actorUserId > 0 ? $actorUserId : null,
            entityType:  'system_log',
            entityId:    0,
            action:      'log_downloaded',
            oldValues:   null,
            newValues:   [
                'file_name'               => $fileInfo->name,
                'mode'                    => $filtered ? 'filtered' : 'full',
                'severity'                => $filterRequest->severity?->value,
                'has_search_query'        => $filterRequest->searchQuery !== '',
                'bytes_written'           => $bytesWritten,
                'redacted_matches'        => $redactedMatches,
                'decompression_truncated' => $decompressionTruncated,
            ],
            ipAddress:   $ipAddress,
            userAgent:   $userAgent,
        ));

        return [
            'file_name'               => $fileInfo->name,
            'download_filename'       => $downloadFilename,
            'bytes_written'           => $bytesWritten,
            'redacted_matches'        => $redactedMatches,
            'decompression_truncated' => $decompressionTruncated,
            'mode'                    => $filtered ? 'filtered' : 'full',
        ];
    }

    /**
     * Stößt die atomare `copytruncate`-Log-Rotation (`LogRotationService`) an und protokolliert sie im Audit-Trail.
     */
    public function rotateLogsNow(int $actorUserId, string $ipAddress, string $userAgent): LogRotationResultDto
    {
        $result = $this->logRotationService->rotate(force: true);

        $this->recordAudit(new RecordAuditLogDto(
            actorUserId: $actorUserId > 0 ? $actorUserId : null,
            entityType:  'system_log',
            entityId:    0,
            action:      'log_rotated',
            oldValues:   null,
            newValues:   [
                'scanned_log_files'      => $result->scannedLogFiles,
                'rotated_files'          => $result->rotatedFiles,
                'rotated_names'          => $result->rotatedNames,
                'deleted_archives'       => $result->deletedArchives,
                'pruned_install_reports' => $result->prunedInstallReports,
                'bytes_freed'            => $result->bytesFreed,
                'errors'                 => $result->errors,
            ],
            ipAddress:   $ipAddress,
            userAgent:   $userAgent,
        ));

        return $result;
    }

    // =========================================================================
    // 5. INTERNE PARSER-, FILTER- & HELFERMETHODEN
    // =========================================================================

    /**
     * @return array{path: string, info: LogFileInfoDto}|null
     */
    private function resolveSafeFileInternal(string $resolvedDir, string $fileName): ?array
    {
        $cleanName = trim($fileName);
        if (
            $cleanName === ''
            || str_contains($cleanName, '/')
            || str_contains($cleanName, '\\')
            || str_contains($cleanName, "\0")
            || str_contains($cleanName, '..')
            || preg_match(self::ALLOWED_FILENAME_REGEX, $cleanName) !== 1
        ) {
            return null;
        }

        $candidate = $resolvedDir . DIRECTORY_SEPARATOR . $cleanName;
        if (is_link($candidate) || !is_file($candidate) || !is_readable($candidate)) {
            return null;
        }

        $resolvedFile = realpath($candidate);
        if ($resolvedFile === false) {
            return null;
        }

        $dirPrefix = rtrim($resolvedDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($resolvedFile, $dirPrefix)) {
            return null;
        }

        clearstatcache(true, $resolvedFile);
        $size = (int) (@filesize($resolvedFile) ?: 0);
        $mtime = (int) (@filemtime($resolvedFile) ?: 0);
        $modifiedAtUtc = $mtime > 0 ? gmdate('Y-m-d H:i:s', $mtime) . ' UTC' : '';

        $isArchive = false;
        $isCompressed = false;
        $archiveGeneration = null;
        $baseName = $cleanName;

        if (preg_match('/^(.+\.log)\.([1-9]\d{0,2})(\.gz)?$/', $cleanName, $m) === 1) {
            $isArchive = true;
            $baseName = $m[1];
            $archiveGeneration = (int) $m[2];
            $isCompressed = isset($m[3]) && $m[3] === '.gz';
        }

        return [
            'path' => $resolvedFile,
            'info' => new LogFileInfoDto(
                name:              $cleanName,
                baseName:          $baseName,
                isArchive:         $isArchive,
                isCompressed:      $isCompressed,
                archiveGeneration: $archiveGeneration,
                sizeBytes:         $size,
                sizeHuman:         self::formatBytes($size),
                modifiedAtUtc:     $modifiedAtUtc,
            ),
        ];
    }

    /**
     * @return list<array{text: string, byte_offset: int}>
     */
    private function splitBufferWithOffsets(string $buffer, int $startOffset): array
    {
        if ($buffer === '') {
            return [];
        }

        $records = [];
        $len = strlen($buffer);
        $pos = 0;

        while ($pos < $len) {
            $nl = strpos($buffer, "\n", $pos);
            if ($nl === false) {
                $line = rtrim(substr($buffer, $pos), "\r");
                if ($line !== '') {
                    $records[] = [
                        'text'        => $this->clampLine($line),
                        'byte_offset' => $startOffset + $pos,
                    ];
                }
                break;
            }

            $line = rtrim(substr($buffer, $pos, $nl - $pos), "\r");
            $records[] = [
                'text'        => $this->clampLine($line),
                'byte_offset' => $startOffset + $pos,
            ];
            $pos = $nl + 1;
        }

        return $records;
    }

    /**
     * @param resource $fh
     */
    private function countNewlinesBeforeOffset(mixed $fh, int $offset): int
    {
        if ($offset <= 0 || fseek($fh, 0, SEEK_SET) !== 0) {
            return 0;
        }

        $remaining = $offset;
        $count = 0;
        while ($remaining > 0) {
            $chunk = fread($fh, min(self::READ_CHUNK_BYTES, $remaining));
            if (!is_string($chunk) || $chunk === '') {
                break;
            }
            $count += substr_count($chunk, "\n");
            $remaining -= strlen($chunk);
        }

        return $count;
    }

    /**
     * @param list<array{line: int, byte_offset: int, text: string, redacted_count: int}> $records
     * @return list<LogEntryDto>
     */
    private function parseEntries(array $records): array
    {
        /** @var list<array{
         *     timestamp: ?string,
         *     severity: LogSeverity,
         *     message: string,
         *     stackTrace: list<string>,
         *     rawLines: list<string>,
         *     startLine: int,
         *     endLine: int,
         *     errorReference: ?string,
         *     redactedCount: int
         * }> $grouped */
        $grouped = [];

        foreach ($records as $rec) {
            $line = $rec['text'];
            $lineNo = $rec['line'];
            $redactedCount = $rec['redacted_count'];

            if ($line === '' && $grouped !== []) {
                continue;
            }

            $header = $this->parseHeaderLine($line);
            $isContinuation = $header === null && $this->isContinuationLine($line);

            if ($isContinuation && $grouped !== []) {
                $lastIdx = count($grouped) - 1;
                $grouped[$lastIdx]['stackTrace'][] = $line;
                $grouped[$lastIdx]['rawLines'][] = $line;
                $grouped[$lastIdx]['endLine'] = $lineNo;
                $grouped[$lastIdx]['redactedCount'] += $redactedCount;
                if ($grouped[$lastIdx]['errorReference'] === null) {
                    $grouped[$lastIdx]['errorReference'] = $this->extractErrorReference($line);
                }
                continue;
            }

            $timestamp = $header !== null ? $header['timestamp'] : null;
            $message = $header !== null ? $header['message'] : $line;
            $severity = $this->detectSeverity($line, $header['level_hint'] ?? null);
            $errorRef = $this->extractErrorReference($line);

            $grouped[] = [
                'timestamp'      => $timestamp,
                'severity'       => $severity,
                'message'        => $message,
                'stackTrace'     => [],
                'rawLines'       => [$line],
                'startLine'      => $lineNo,
                'endLine'        => $lineNo,
                'errorReference' => $errorRef,
                'redactedCount'  => $redactedCount,
            ];
        }

        $entries = [];
        foreach ($grouped as $idx => $g) {
            $entries[] = new LogEntryDto(
                id:             'entry-' . $g['startLine'] . '-' . $idx,
                timestamp:      $g['timestamp'],
                severity:       $g['severity'],
                message:        $g['message'],
                stackTrace:     $g['stackTrace'],
                rawLines:       $g['rawLines'],
                startLine:      $g['startLine'],
                endLine:        $g['endLine'],
                errorReference: $g['errorReference'],
                redactedCount:  $g['redactedCount'],
            );
        }

        return $entries;
    }

    /**
     * @return array{timestamp: string, message: string, level_hint: ?string}|null
     */
    private function parseHeaderLine(string $line): ?array
    {
        // 1. PHP error_log: [02-Nov-2026 17:10:39 UTC] ...
        if (preg_match('/^\[(\d{2}-[A-Za-z]{3}-\d{4}\s+\d{2}:\d{2}:\d{2}(?:\s+[^\]]+)?)\]\s*(.*)$/', $line, $m) === 1) {
            return [
                'timestamp'  => $m[1],
                'message'    => $m[2],
                'level_hint' => null,
            ];
        }

        // 2. ISO / Docker-Worker: [2026-12-30 14:33:58 UTC] ... oder 2026-12-30 14:33:58 ...
        if (preg_match('/^\[?(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:\s*UTC|Z|[+-]\d{2}:?\d{2})?)\]?\s+(.*)$/', $line, $m) === 1) {
            return [
                'timestamp'  => $m[1],
                'message'    => $m[2],
                'level_hint' => null,
            ];
        }

        // 3. Nginx error_log: 2026/12/30 14:33:58 [error] ...
        if (preg_match('/^(\d{4}\/\d{2}\/\d{2}\s+\d{2}:\d{2}:\d{2})\s+\[([a-zA-Z]+)\]\s*(.*)$/', $line, $m) === 1) {
            return [
                'timestamp'  => $m[1],
                'message'    => '[' . $m[2] . '] ' . $m[3],
                'level_hint' => strtolower($m[2]),
            ];
        }

        // 4. Apache error_log: [Wed Dec 30 14:33:58.123456 2026] [php:error] ...
        if (preg_match('/^\[([A-Za-z]{3}\s+[A-Za-z]{3}\s+\d{2}\s+\d{2}:\d{2}:\d{2}(?:\.\d+)?\s+\d{4})\]\s*(?:\[[^:\]]+:([a-zA-Z]+)\]\s*)?(.*)$/', $line, $m) === 1) {
            return [
                'timestamp'  => $m[1],
                'message'    => $m[3],
                'level_hint' => $m[2] !== '' ? strtolower($m[2]) : null,
            ];
        }

        return null;
    }

    private function isContinuationLine(string $line): bool
    {
        return preg_match('/^(?:#\d+\s|Stack trace:|thrown in\s|\s+at\s|\s{2,}\S)/', $line) === 1;
    }

    private function detectSeverity(string $line, ?string $levelHint = null): LogSeverity
    {
        if ($levelHint !== null) {
            if (in_array($levelHint, ['emerg', 'alert', 'crit', 'error', 'fatal'], true)) {
                return LogSeverity::ERROR;
            }
            if (in_array($levelHint, ['warn', 'warning'], true)) {
                return LogSeverity::WARNING;
            }
            if ($levelHint === 'notice') {
                return LogSeverity::NOTICE;
            }
        }

        if (preg_match('/(?:PHP Fatal error|PHP Parse error|PHP Catchable fatal error|Uncaught\s|\[500 Internal Error\]|\[ERROR\]|\[CRITICAL\]|\[ALERT\]|\[EMERGENCY\]|SQLSTATE\[|PDOException|ErrorException|Fail-closed|Fehler in\s)/i', $line) === 1) {
            return LogSeverity::ERROR;
        }

        if (preg_match('/(?:PHP Warning|\[WARNING\]|\[WARN\]|\bWarning:)/i', $line) === 1) {
            return LogSeverity::WARNING;
        }

        if (preg_match('/(?:PHP Notice|PHP Deprecated|PHP Strict Standards|\[NOTICE\]|\bDeprecated:|\bNotice:)/i', $line) === 1) {
            return LogSeverity::NOTICE;
        }

        return LogSeverity::INFO;
    }

    private function extractErrorReference(string $line): ?string
    {
        if (preg_match('/\b(ERR-\d{8}-[A-F0-9]{6,12})\b/i', $line, $m) === 1) {
            return strtoupper($m[1]);
        }

        return null;
    }

    /**
     * @param list<LogEntryDto> $entries
     * @return list<LogEntryDto>
     */
    private function filterEntries(array $entries, ?LogSeverity $severity, string $searchQuery): array
    {
        if ($severity === null && $searchQuery === '') {
            return $entries;
        }

        $hasMb = function_exists('mb_strtolower') && function_exists('mb_stripos');
        $needle = $hasMb ? mb_strtolower($searchQuery, 'UTF-8') : strtolower($searchQuery);
        $matched = [];

        foreach ($entries as $entry) {
            if ($severity !== null && $entry->severity !== $severity) {
                continue;
            }

            if ($needle !== '') {
                $found = false;
                foreach ($entry->rawLines as $rawLine) {
                    $pos = $hasMb
                        ? mb_stripos($rawLine, $needle, 0, 'UTF-8')
                        : stripos($rawLine, $needle);
                    if ($pos !== false) {
                        $found = true;
                        break;
                    }
                }
                if (!$found) {
                    continue;
                }
            }

            $matched[] = $entry;
        }

        return $matched;
    }

    /**
     * Wählt die neuesten Einträge (chronologisch am Ende) bis zum Zeilenlimit aus,
     * ohne mehrzeilige Stacktraces zu zerreißen.
     *
     * @param list<LogEntryDto> $entries Chronologisch (älteste -> neueste)
     * @return list<LogEntryDto> Chronologisch (älteste -> neueste)
     */
    private function selectNewestEntriesByLineLimit(array $entries, int $limitLines): array
    {
        if ($entries === []) {
            return [];
        }

        $selectedRev = [];
        $lineCount = 0;

        for ($i = count($entries) - 1; $i >= 0; $i--) {
            $entry = $entries[$i];
            $entryLines = count($entry->rawLines);

            if ($selectedRev !== [] && ($lineCount + $entryLines) > $limitLines) {
                break;
            }

            $selectedRev[] = $entry;
            $lineCount += $entryLines;

            if ($lineCount >= $limitLines) {
                break;
            }
        }

        return array_reverse($selectedRev);
    }

    /**
     * @param list<array{line: int, byte_offset: int, text: string, redacted_count: int}> $records
     */
    private function findByteOffsetForLine(array $records, int $lineNumber): ?int
    {
        foreach ($records as $rec) {
            if ($rec['line'] === $lineNumber) {
                return $rec['byte_offset'];
            }
        }

        return null;
    }

    /**
     * @param list<LogEntryDto> $selectedEntries Chronologisch (älteste -> neueste)
     */
    private function finalizeReadResult(
        LogFileInfoDto $fileInfo,
        array $selectedEntries,
        bool $hasOlder,
        ?int $nextBeforeOffset,
        ?int $nextBeforeLine,
        bool $scanLimitReached,
        int $scannedBytes,
        int $scannedLines,
        int $redactedMatches,
        bool $decompressionTruncated,
        LogReadRequestDto $request,
    ): LogReadResultDto {
        $orderedEntries = $request->sortOrder === 'desc'
            ? array_reverse($selectedEntries)
            : $selectedEntries;

        $rawLines = [];
        $totalReturnedLines = 0;
        foreach ($orderedEntries as $entry) {
            $lineCursor = $entry->startLine;
            foreach ($entry->rawLines as $rawText) {
                $rawLines[] = [
                    'line'     => $lineCursor,
                    'text'     => $rawText,
                    'severity' => $entry->severity->value,
                ];
                $lineCursor++;
                $totalReturnedLines++;
            }
        }

        return new LogReadResultDto(
            file:                   $fileInfo,
            entries:                $orderedEntries,
            rawLines:               $rawLines,
            totalReturnedLines:     $totalReturnedLines,
            hasOlder:               $hasOlder,
            nextBeforeOffset:       $nextBeforeOffset,
            nextBeforeLine:         $nextBeforeLine,
            scanLimitReached:       $scanLimitReached,
            scannedBytes:           $scannedBytes,
            scannedLines:           $scannedLines,
            redactedMatches:        $redactedMatches,
            decompressionTruncated: $decompressionTruncated,
            sortOrder:              $request->sortOrder,
            isFiltered:             $request->isFiltered(),
        );
    }

    private function clampLine(string $line): string
    {
        if (strlen($line) <= self::MAX_LINE_BYTES) {
            return $line;
        }

        return substr($line, 0, self::MAX_LINE_BYTES - 24) . ' ... [truncated]';
    }

    private function replaceCount(string $pattern, string $replacement, string $subject, int &$count): string
    {
        $replaced = preg_replace($pattern, $replacement, $subject, -1, $hits);
        if (is_string($replaced)) {
            $count += $hits;
            return $replaced;
        }

        return $subject;
    }

    private function recordAudit(RecordAuditLogDto $dto): void
    {
        if ($this->auditLogger === null) {
            return;
        }

        try {
            $this->auditLogger->record($dto);
        } catch (Throwable $e) {
            error_log('[SystemLogService] Audit-Log-Eintrag fehlgeschlagen: ' . $e->getMessage());
        }
    }

    private function isDemoModeEnabled(): bool
    {
        return $this->demoModeOverride ?? DemoMode::isEnabled();
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            return number_format($bytes / 1024, 1, ',', '.') . ' KB';
        }
        if ($bytes < 1073741824) {
            return number_format($bytes / 1048576, 2, ',', '.') . ' MB';
        }

        return number_format($bytes / 1073741824, 2, ',', '.') . ' GB';
    }
}
