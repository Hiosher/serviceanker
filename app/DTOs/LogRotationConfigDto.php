<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Core\Env;

/**
 * Konfigurations-DTO für die automatische Log-Rotation und Überlaufsicherung (F-096).
 */
final readonly class LogRotationConfigDto
{
    public const DEFAULT_MAX_SIZE_MB = 20;
    public const DEFAULT_MAX_FILES = 5;
    public const DEFAULT_COMPRESS = true;
    public const DEFAULT_INSTALL_REPORT_RETENTION = 10;

    public function __construct(
        public int $maxSizeBytes = self::DEFAULT_MAX_SIZE_MB * 1024 * 1024,
        public int $maxFiles = self::DEFAULT_MAX_FILES,
        public bool $compress = self::DEFAULT_COMPRESS,
        public int $installReportRetention = self::DEFAULT_INSTALL_REPORT_RETENTION,
    ) {}

    public static function fromEnv(): self
    {
        $rawMaxMb = Env::get('LOG_MAX_SIZE_MB', (string) self::DEFAULT_MAX_SIZE_MB);
        $maxMb = is_numeric($rawMaxMb) ? (int) $rawMaxMb : self::DEFAULT_MAX_SIZE_MB;
        $maxMb = max(1, min(1024, $maxMb));

        $rawMaxFiles = Env::get('LOG_MAX_FILES', (string) self::DEFAULT_MAX_FILES);
        $maxFiles = is_numeric($rawMaxFiles) ? (int) $rawMaxFiles : self::DEFAULT_MAX_FILES;
        $maxFiles = max(1, min(100, $maxFiles));

        $rawCompress = strtolower(trim((string) Env::get('LOG_COMPRESS', 'true')));
        $compress = !in_array($rawCompress, ['0', 'false', 'no', 'off'], true);

        $rawRetention = Env::get('LOG_INSTALL_REPORT_RETENTION', (string) self::DEFAULT_INSTALL_REPORT_RETENTION);
        $retention = is_numeric($rawRetention) ? (int) $rawRetention : self::DEFAULT_INSTALL_REPORT_RETENTION;
        $retention = max(1, min(200, $retention));

        return new self(
            maxSizeBytes:           $maxMb * 1024 * 1024,
            maxFiles:               $maxFiles,
            compress:               $compress,
            installReportRetention: $retention,
        );
    }
}
