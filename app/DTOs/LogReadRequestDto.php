<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\LogSeverity;

final readonly class LogReadRequestDto
{
    public const DEFAULT_LIMIT_LINES   = 200;
    public const MIN_LIMIT_LINES       = 10;
    public const MAX_LIMIT_LINES       = 1000;
    public const DEFAULT_MAX_SCAN_BYTES = 10485760; // 10 MiB
    public const DEFAULT_MAX_SCAN_LINES = 50000;
    public const MAX_SEARCH_LENGTH     = 200;

    public string $fileName;
    public int $limitLines;
    public ?LogSeverity $severity;
    public string $searchQuery;
    public ?int $beforeOffsetBytes;
    public ?int $beforeLine;
    public string $sortOrder;
    public int $maxScanBytes;
    public int $maxScanLines;

    public function __construct(
        string $fileName,
        int $limitLines = self::DEFAULT_LIMIT_LINES,
        ?LogSeverity $severity = null,
        string $searchQuery = '',
        ?int $beforeOffsetBytes = null,
        ?int $beforeLine = null,
        string $sortOrder = 'desc',
        int $maxScanBytes = self::DEFAULT_MAX_SCAN_BYTES,
        int $maxScanLines = self::DEFAULT_MAX_SCAN_LINES,
    ) {
        $this->fileName = trim($fileName);
        $this->limitLines = max(self::MIN_LIMIT_LINES, min(self::MAX_LIMIT_LINES, $limitLines));
        $this->severity = $severity;

        $trimmedQuery = trim($searchQuery);
        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            if (mb_strlen($trimmedQuery, 'UTF-8') > self::MAX_SEARCH_LENGTH) {
                $trimmedQuery = mb_substr($trimmedQuery, 0, self::MAX_SEARCH_LENGTH, 'UTF-8');
            }
        } elseif (strlen($trimmedQuery) > self::MAX_SEARCH_LENGTH) {
            $trimmedQuery = substr($trimmedQuery, 0, self::MAX_SEARCH_LENGTH);
        }
        $this->searchQuery = $trimmedQuery;

        $this->beforeOffsetBytes = ($beforeOffsetBytes !== null && $beforeOffsetBytes > 0) ? $beforeOffsetBytes : null;
        $this->beforeLine = ($beforeLine !== null && $beforeLine > 1) ? $beforeLine : null;
        $this->sortOrder = strtolower(trim($sortOrder)) === 'asc' ? 'asc' : 'desc';
        $this->maxScanBytes = max(65536, min(20971520, $maxScanBytes));
        $this->maxScanLines = max(500, min(100000, $maxScanLines));
    }

    public function isFiltered(): bool
    {
        return $this->severity !== null || $this->searchQuery !== '';
    }
}
