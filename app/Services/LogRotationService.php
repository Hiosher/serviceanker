<?php
declare(strict_types=1);

namespace App\Services;

use App\DTOs\LogRotationConfigDto;
use App\DTOs\LogRotationResultDto;

/**
 * Plattformunabhängige, datenbankfreie Log-Rotation und Überlaufsicherung für `storage/logs/` (F-096).
 *
 * Architektur- & Sicherheits-Invarianten:
 * - Arbeitet vollständig ohne Datenbankverbindung, damit Fehlerprotokolle auch bei einem DB-Ausfall
 *   zuverlässig rotiert werden und kein Datenträger-DoS entsteht.
 * - Nutzt `copytruncate` unter exklusivem `flock(LOCK_EX)` und 64-KiB-Chunk-Streaming, sodass laufende
 *   Apache-/PHP-FPM-/Worker-Prozesse nahtlos weiter in die trunkierte Datei loggen und der RAM-Verbrauch
 *   konstant bleibt.
 * - Striktes Pfad-Containment via `realpath()` und Symlink-Ausschluss (`is_link()`): bearbeitet ausschließlich
 *   reguläre `*.log`-Dateien, deren Rotations-Generationen (`*.log.<N>[.gz]`) sowie historische
 *   Installationsbericht-Archive (`install_report_YYYYMMDD_HHMMSS.{md,json}`); `.lock`-Dateien bleiben unberührt.
 */
final class LogRotationService
{
    private const STREAM_CHUNK_BYTES = 65536;

    private string $logDirectory;

    public function __construct(?string $logDirectory = null)
    {
        $this->logDirectory = $logDirectory ?? (dirname(__DIR__, 2) . '/storage/logs');
    }

    public function rotate(?LogRotationConfigDto $config = null, bool $force = false): LogRotationResultDto
    {
        $cfg = $config ?? LogRotationConfigDto::fromEnv();
        $resolvedDir = realpath($this->logDirectory);
        if ($resolvedDir === false || !is_dir($resolvedDir)) {
            return new LogRotationResultDto();
        }

        $entries = @scandir($resolvedDir);
        if (!is_array($entries)) {
            return new LogRotationResultDto(errors: ['Log-Verzeichnis konnte nicht gelesen werden.']);
        }

        $scannedLogFiles = 0;
        $rotatedFiles = 0;
        $deletedArchives = 0;
        $bytesFreed = 0;
        $rotatedNames = [];
        $errors = [];

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || !str_ends_with($entry, '.log')) {
                continue;
            }
            if (str_contains($entry, '/') || str_contains($entry, '\\') || str_contains($entry, "\0")) {
                continue;
            }

            $fullPath = $resolvedDir . DIRECTORY_SEPARATOR . $entry;
            if (is_link($fullPath) || !is_file($fullPath)) {
                continue;
            }

            $scannedLogFiles++;
            clearstatcache(true, $fullPath);
            $size = @filesize($fullPath);
            if ($size === false) {
                $errors[] = "Dateigröße konnte nicht ermittelt werden: {$entry}";
                continue;
            }

            $shouldRotate = $force ? ($size > 0) : ($size >= $cfg->maxSizeBytes);
            if ($shouldRotate) {
                $rot = $this->rotateSingleFile($fullPath, $entry, $cfg, $force);
                if ($rot['error'] !== null) {
                    $errors[] = $rot['error'];
                } elseif ($rot['rotated']) {
                    $rotatedFiles++;
                    $rotatedNames[] = $entry;
                    $deletedArchives += $rot['deleted_archives'];
                    $bytesFreed += $rot['bytes_freed'];
                }
            }

            // Überzählige Alt-Archive auch dann entfernen, wenn LOG_MAX_FILES nachträglich reduziert wurde
            [$extraDeleted, $extraFreed] = $this->pruneSurplusArchives($resolvedDir, $entry, $cfg->maxFiles);
            $deletedArchives += $extraDeleted;
            $bytesFreed += $extraFreed;
        }

        [$prunedReports, $reportBytesFreed] = $this->pruneInstallReports($resolvedDir, $cfg->installReportRetention);
        $bytesFreed += $reportBytesFreed;

        return new LogRotationResultDto(
            scannedLogFiles:      $scannedLogFiles,
            rotatedFiles:         $rotatedFiles,
            deletedArchives:      $deletedArchives,
            prunedInstallReports: $prunedReports,
            bytesFreed:           $bytesFreed,
            rotatedNames:         $rotatedNames,
            errors:               $errors,
        );
    }

    /**
     * Ermittelt Kennzahlen und Gesundheitsstatus für `storage/logs/` (für `SystemHealthService`).
     *
     * @return array{
     *     status: 'ok'|'warning'|'danger',
     *     total_bytes: int,
     *     active_log_count: int,
     *     archive_count: int,
     *     largest_file: ?string,
     *     largest_bytes: int
     * }
     */
    public function getLogDirectorySummary(?LogRotationConfigDto $config = null): array
    {
        $cfg = $config ?? LogRotationConfigDto::fromEnv();
        $resolvedDir = realpath($this->logDirectory);
        if ($resolvedDir === false || !is_dir($resolvedDir)) {
            return [
                'status'           => 'ok',
                'total_bytes'      => 0,
                'active_log_count' => 0,
                'archive_count'    => 0,
                'largest_file'     => null,
                'largest_bytes'    => 0,
            ];
        }

        $entries = @scandir($resolvedDir);
        if (!is_array($entries)) {
            return [
                'status'           => 'ok',
                'total_bytes'      => 0,
                'active_log_count' => 0,
                'archive_count'    => 0,
                'largest_file'     => null,
                'largest_bytes'    => 0,
            ];
        }

        $totalBytes = 0;
        $activeCount = 0;
        $archiveCount = 0;
        $largestFile = null;
        $largestBytes = 0;

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $fullPath = $resolvedDir . DIRECTORY_SEPARATOR . $entry;
            if (is_link($fullPath) || !is_file($fullPath)) {
                continue;
            }

            $isActiveLog = str_ends_with($entry, '.log');
            $isArchive = !$isActiveLog && preg_match('/\.log\.\d+(?:\.gz)?$/', $entry) === 1;
            if (!$isActiveLog && !$isArchive) {
                continue;
            }

            clearstatcache(true, $fullPath);
            $size = (int) (@filesize($fullPath) ?: 0);
            $totalBytes += $size;

            if ($isActiveLog) {
                $activeCount++;
                if ($size > $largestBytes) {
                    $largestBytes = $size;
                    $largestFile = $entry;
                }
            } else {
                $archiveCount++;
            }
        }

        $warnTotalThreshold   = max(250 * 1024 * 1024, $cfg->maxSizeBytes * ($cfg->maxFiles + 1) * 2);
        $dangerTotalThreshold = max(500 * 1024 * 1024, $cfg->maxSizeBytes * ($cfg->maxFiles + 1) * 4);

        $status = 'ok';
        if ($largestBytes >= ($cfg->maxSizeBytes * 5) || $totalBytes >= $dangerTotalThreshold) {
            $status = 'danger';
        } elseif ($largestBytes >= ($cfg->maxSizeBytes * 2) || $totalBytes >= $warnTotalThreshold) {
            $status = 'warning';
        }

        return [
            'status'           => $status,
            'total_bytes'      => $totalBytes,
            'active_log_count' => $activeCount,
            'archive_count'    => $archiveCount,
            'largest_file'     => $largestFile,
            'largest_bytes'    => $largestBytes,
        ];
    }

    /**
     * @return array{rotated: bool, deleted_archives: int, bytes_freed: int, error: ?string}
     */
    private function rotateSingleFile(
        string $fullPath,
        string $baseName,
        LogRotationConfigDto $cfg,
        bool $force,
    ): array {
        $fh = @fopen($fullPath, 'c+b');
        if ($fh === false) {
            return ['rotated' => false, 'deleted_archives' => 0, 'bytes_freed' => 0, 'error' => "Logdatei konnte nicht geöffnet werden: {$baseName}"];
        }

        if (!flock($fh, LOCK_EX)) {
            fclose($fh);
            return ['rotated' => false, 'deleted_archives' => 0, 'bytes_freed' => 0, 'error' => "Exklusiver Lock für Logdatei fehlgeschlagen: {$baseName}"];
        }

        try {
            clearstatcache(true, $fullPath);
            $stat = fstat($fh);
            $lockedSize = is_array($stat) ? (int) ($stat['size'] ?? 0) : 0;

            if (($force && $lockedSize <= 0) || (!$force && $lockedSize < $cfg->maxSizeBytes)) {
                return ['rotated' => false, 'deleted_archives' => 0, 'bytes_freed' => 0, 'error' => null];
            }

            $deletedArchives = 0;
            $bytesFreed = 0;

            // Älteste Generation (maxFiles) zuerst entfernen
            foreach (["{$fullPath}.{$cfg->maxFiles}.gz", "{$fullPath}.{$cfg->maxFiles}"] as $oldest) {
                if (!is_link($oldest) && is_file($oldest)) {
                    $oldSize = (int) (@filesize($oldest) ?: 0);
                    if (@unlink($oldest)) {
                        $deletedArchives++;
                        $bytesFreed += $oldSize;
                    }
                }
            }

            // Bestehende Generationen von alt nach neu verschieben (N-1 -> N ... 1 -> 2)
            for ($gen = $cfg->maxFiles - 1; $gen >= 1; $gen--) {
                $nextGen = $gen + 1;
                $srcGz  = "{$fullPath}.{$gen}.gz";
                $srcRaw = "{$fullPath}.{$gen}";
                $dstGz  = "{$fullPath}.{$nextGen}.gz";
                $dstRaw = "{$fullPath}.{$nextGen}";

                if (!is_link($srcGz) && is_file($srcGz)) {
                    if (!is_link($dstRaw) && is_file($dstRaw)) {
                        @unlink($dstRaw);
                    }
                    @rename($srcGz, $dstGz);
                } elseif (!is_link($srcRaw) && is_file($srcRaw)) {
                    if (!is_link($dstGz) && is_file($dstGz)) {
                        @unlink($dstGz);
                    }
                    @rename($srcRaw, $dstRaw);
                }
            }

            $useGzip = $cfg->compress && function_exists('gzopen') && function_exists('gzwrite') && function_exists('gzclose');
            $targetArchive = $useGzip ? "{$fullPath}.1.gz" : "{$fullPath}.1";
            $staleSibling  = $useGzip ? "{$fullPath}.1" : "{$fullPath}.1.gz";
            if (!is_link($staleSibling) && is_file($staleSibling)) {
                @unlink($staleSibling);
            }

            $copyOk = $this->streamCopyToArchive($fh, $targetArchive, $useGzip);
            if (!$copyOk) {
                if (!is_link($targetArchive) && is_file($targetArchive)) {
                    @unlink($targetArchive);
                }
                return ['rotated' => false, 'deleted_archives' => $deletedArchives, 'bytes_freed' => $bytesFreed, 'error' => "Archivierung fehlgeschlagen: {$baseName}"];
            }

            @chmod($targetArchive, 0640);
            $archiveSize = (int) (@filesize($targetArchive) ?: 0);

            // In-Place-Trunkierung bewahrt bestehende File-Handles von Apache/PHP/Worker (copytruncate)
            ftruncate($fh, 0);
            rewind($fh);
            fflush($fh);

            $bytesFreed += max(0, $lockedSize - $archiveSize);

            return [
                'rotated'          => true,
                'deleted_archives' => $deletedArchives,
                'bytes_freed'      => $bytesFreed,
                'error'            => null,
            ];
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    /**
     * @param resource $sourceHandle
     */
    private function streamCopyToArchive($sourceHandle, string $targetPath, bool $useGzip): bool
    {
        if (!rewind($sourceHandle)) {
            return false;
        }

        if ($useGzip) {
            $gz = @gzopen($targetPath, 'wb6');
            if ($gz === false) {
                return false;
            }
            $ok = true;
            while (!feof($sourceHandle)) {
                $chunk = fread($sourceHandle, self::STREAM_CHUNK_BYTES);
                if ($chunk === false) {
                    $ok = false;
                    break;
                }
                if ($chunk === '') {
                    continue;
                }
                if (gzwrite($gz, $chunk) === false) {
                    $ok = false;
                    break;
                }
            }
            if (!gzclose($gz)) {
                $ok = false;
            }
            return $ok;
        }

        $out = @fopen($targetPath, 'wb');
        if ($out === false) {
            return false;
        }
        $ok = true;
        while (!feof($sourceHandle)) {
            $chunk = fread($sourceHandle, self::STREAM_CHUNK_BYTES);
            if ($chunk === false) {
                $ok = false;
                break;
            }
            if ($chunk === '') {
                continue;
            }
            if (fwrite($out, $chunk) === false) {
                $ok = false;
                break;
            }
        }
        fflush($out);
        fclose($out);
        return $ok;
    }

    /**
     * @return array{0: int, 1: int} [deletedCount, bytesFreed]
     */
    private function pruneSurplusArchives(string $resolvedDir, string $baseName, int $maxFiles): array
    {
        $entries = @scandir($resolvedDir);
        if (!is_array($entries)) {
            return [0, 0];
        }

        $pattern = '/^' . preg_quote($baseName, '/') . '\.(\d+)(?:\.gz)?$/';
        $deleted = 0;
        $freed = 0;

        foreach ($entries as $entry) {
            if (preg_match($pattern, $entry, $m) !== 1) {
                continue;
            }
            $gen = (int) $m[1];
            if ($gen <= $maxFiles) {
                continue;
            }

            $path = $resolvedDir . DIRECTORY_SEPARATOR . $entry;
            if (is_link($path) || !is_file($path)) {
                continue;
            }
            $size = (int) (@filesize($path) ?: 0);
            if (@unlink($path)) {
                $deleted++;
                $freed += $size;
            }
        }

        return [$deleted, $freed];
    }

    /**
     * Bereinigt historische Installationsbericht-Archive (`install_report_*` & `installation_report_*`, SA-AUD-M13).
     *
     * @return array{0: int, 1: int} [deletedCount, bytesFreed]
     */
    private function pruneInstallReports(string $resolvedDir, int $keepPerType): array
    {
        $entries = @scandir($resolvedDir);
        if (!is_array($entries)) {
            return [0, 0];
        }

        $grouped = ['md' => [], 'json' => []];
        foreach ($entries as $entry) {
            if (preg_match('/^install(?:ation)?_report_(\d{8}_\d{6})\.(md|json)$/', $entry, $m) === 1) {
                $grouped[$m[2]][] = $entry;
            }
        }

        $deleted = 0;
        $freed = 0;
        foreach ($grouped as $files) {
            if (count($files) <= $keepPerType) {
                continue;
            }
            rsort($files, SORT_STRING);
            $obsolete = array_slice($files, $keepPerType);
            foreach ($obsolete as $name) {
                $path = $resolvedDir . DIRECTORY_SEPARATOR . $name;
                if (is_link($path) || !is_file($path)) {
                    continue;
                }
                $size = (int) (@filesize($path) ?: 0);
                if (@unlink($path)) {
                    $deleted++;
                    $freed += $size;
                }
            }
        }

        return [$deleted, $freed];
    }
}
