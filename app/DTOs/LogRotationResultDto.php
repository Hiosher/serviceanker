<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * Ergebnis-DTO eines Log-Rotations- und Bereinigungslaufs (F-096).
 */
final readonly class LogRotationResultDto
{
    /**
     * @param list<string> $rotatedNames
     * @param list<string> $errors
     */
    public function __construct(
        public int $scannedLogFiles = 0,
        public int $rotatedFiles = 0,
        public int $deletedArchives = 0,
        public int $prunedInstallReports = 0,
        public int $bytesFreed = 0,
        public array $rotatedNames = [],
        public array $errors = [],
    ) {}
}
