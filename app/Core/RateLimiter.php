<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Dateibasierter Sliding-Window-Rate-Limiter ohne externe Abhängigkeiten (flock-synchronisiert).
 *
 * Schützt Authentifizierungs-Endpunkte (IP-basiert gegen Password-Spraying/Lockout-DoS)
 * sowie KI-Endpunkte (benutzerbasiert gegen Billing-/Worker-DoS).
 */
final class RateLimiter
{
    private const DEFAULT_SUBDIR = 'storage/cache/rate_limits';

    /**
     * Registriert einen Versuch im Sliding-Window und gibt zurück, ob die Anfrage zulässig ist.
     *
     * @return array{allowed: bool, remaining: int, retry_after: int}
     */
    public static function attempt(
        string $bucket,
        string $subjectKey,
        int $maxAttempts,
        int $windowSeconds,
        ?int $nowTs = null,
        ?string $storageDir = null,
        bool $failClosed = false,
    ): array {
        $now = $nowTs ?? time();
        $maxAttempts = max(1, $maxAttempts);
        $windowSeconds = max(1, $windowSeconds);

        $filePath = self::resolveBucketFilePath($bucket, $subjectKey, $storageDir, createDir: true, allowTempFallback: !$failClosed);
        if ($filePath === null) {
            return self::handleStorageFailure($bucket, $maxAttempts, $failClosed, 'storage_dir_unavailable');
        }

        // SA-AUD-M07: Probabilistische Bereinigung abgelaufener Rate-Limit-Dateien gegen Disk-/Inode-Wachstum
        if ($nowTs === null && mt_rand(1, 100) === 1) {
            self::pruneExpired($storageDir, max(3600, $windowSeconds * 2), 100, $now);
        }

        if (is_link($filePath)) {
            return self::handleStorageFailure($bucket, $maxAttempts, $failClosed, 'symlink_rejected');
        }

        $fp = @fopen($filePath, 'c+');
        if ($fp === false) {
            return self::handleStorageFailure($bucket, $maxAttempts, $failClosed, 'fopen_failed');
        }

        try {
            if (!@flock($fp, LOCK_EX)) {
                return self::handleStorageFailure($bucket, $maxAttempts, $failClosed, 'flock_failed');
            }

            @chmod($filePath, 0640);
            $raw = stream_get_contents($fp);
            $timestamps = [];
            if (is_string($raw) && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $ts) {
                        if (is_int($ts) || is_float($ts)) {
                            $tsInt = (int) $ts;
                            if ($tsInt > ($now - $windowSeconds) && $tsInt <= ($now + 5)) {
                                $timestamps[] = $tsInt;
                            }
                        }
                    }
                }
            }

            sort($timestamps, SORT_NUMERIC);
            $count = count($timestamps);

            if ($count >= $maxAttempts) {
                $oldestInWindow = $timestamps[0] ?? $now;
                $retryAfter = max(1, ($oldestInWindow + $windowSeconds) - $now);
                return [
                    'allowed'     => false,
                    'remaining'   => 0,
                    'retry_after' => $retryAfter,
                ];
            }

            $timestamps[] = $now;
            // Begrenze gespeicherte Einträge sicherheitshalber auf $maxAttempts + 5
            if (count($timestamps) > $maxAttempts + 5) {
                $timestamps = array_slice($timestamps, -$maxAttempts);
            }

            rewind($fp);
            ftruncate($fp, 0);
            fwrite($fp, (string) json_encode(array_values($timestamps)));
            fflush($fp);

            return [
                'allowed'     => true,
                'remaining'   => max(0, $maxAttempts - count($timestamps)),
                'retry_after' => 0,
            ];
        } finally {
            @flock($fp, LOCK_UN);
            @fclose($fp);
        }
    }

    /**
     * Löscht einen Rate-Limit-Eintrag (z. B. für deterministische Tests).
     */
    public static function clear(string $bucket, string $subjectKey, ?string $storageDir = null): void
    {
        $filePath = self::resolveBucketFilePath($bucket, $subjectKey, $storageDir, createDir: false);
        if ($filePath !== null && is_file($filePath)) {
            @unlink($filePath);
        }
    }

    /**
     * Löscht abgelaufene Rate-Limit-Dateien älter als `$maxAgeSeconds` (Schutz vor unbegrenztem Inode-Wachstum, SA-AUD-M07).
     */
    public static function pruneExpired(
        ?string $storageDir = null,
        int $maxAgeSeconds = 3600,
        int $maxFilesPerPass = 250,
        ?int $nowTs = null,
    ): int {
        $dir = $storageDir !== null && trim($storageDir) !== ''
            ? rtrim($storageDir, '/\\')
            : self::defaultStorageDir();

        if (!is_dir($dir) || is_link($dir)) {
            return 0;
        }

        $now = $nowTs ?? time();
        $cutoff = $now - max(60, $maxAgeSeconds);
        $limit = max(1, $maxFilesPerPass);
        $deleted = 0;
        $scanned = 0;

        $handle = @opendir($dir);
        if ($handle === false) {
            return 0;
        }

        try {
            while (($entry = readdir($handle)) !== false) {
                if ($entry === '.' || $entry === '..' || !str_ends_with($entry, '.json')) {
                    continue;
                }
                if (++$scanned > $limit) {
                    break;
                }
                $fullPath = $dir . DIRECTORY_SEPARATOR . $entry;
                if (is_link($fullPath) || !is_file($fullPath)) {
                    continue;
                }
                $mtime = @filemtime($fullPath);
                if ($mtime !== false && $mtime < $cutoff) {
                    if (@unlink($fullPath)) {
                        $deleted++;
                    }
                }
            }
        } finally {
            @closedir($handle);
        }

        return $deleted;
    }

    private static function resolveBucketFilePath(
        string $bucket,
        string $subjectKey,
        ?string $storageDir = null,
        bool $createDir = true,
        bool $allowTempFallback = true,
    ): ?string {
        $safeBucket = preg_replace('/[^a-zA-Z0-9_-]/', '_', $bucket) ?: 'default';
        $dir = $storageDir !== null && trim($storageDir) !== ''
            ? rtrim($storageDir, '/\\')
            : self::defaultStorageDir();

        if ($createDir && !is_dir($dir)) {
            if (!@mkdir($dir, 0750, true) && !is_dir($dir)) {
                // SA-AUD-M07: Bei failClosed (allowTempFallback=false) niemals auf geteiltes /tmp ausweichen
                if (!$allowTempFallback || ($storageDir !== null && trim($storageDir) !== '')) {
                    return null;
                }
                $fallback = rtrim(sys_get_temp_dir(), '/\\') . '/serviceanker_ratelimit';
                if (is_link($fallback)) {
                    return null;
                }
                if (!is_dir($fallback) && !@mkdir($fallback, 0750, true) && !is_dir($fallback)) {
                    return null;
                }
                $dir = $fallback;
            }
        }

        if (!is_dir($dir) || is_link($dir)) {
            return null;
        }

        $hash = hash('sha256', $safeBucket . '|' . trim($subjectKey));
        return $dir . DIRECTORY_SEPARATOR . $safeBucket . '_' . $hash . '.json';
    }

    /**
     * @return array{allowed: bool, remaining: int, retry_after: int}
     */
    private static function handleStorageFailure(
        string $bucket,
        int $maxAttempts,
        bool $failClosed,
        string $reason
    ): array {
        if ($failClosed) {
            error_log('[Security/RateLimiter] Fail-closed triggered for bucket "' . $bucket . '": ' . $reason);
            return [
                'allowed'     => false,
                'remaining'   => 0,
                'retry_after' => 60,
            ];
        }

        return [
            'allowed'     => true,
            'remaining'   => $maxAttempts - 1,
            'retry_after' => 0,
        ];
    }

    private static function defaultStorageDir(): string
    {
        $base = defined('BASE_PATH') ? (string) BASE_PATH : dirname(__DIR__, 2);
        return rtrim($base, '/\\') . DIRECTORY_SEPARATOR . self::DEFAULT_SUBDIR;
    }
}
