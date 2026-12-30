<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class LogReadResultDto
{
    /**
     * @param list<LogEntryDto> $entries
     * @param list<array{line: int, text: string, severity: string}> $rawLines
     */
    public function __construct(
        public LogFileInfoDto $file,
        public array $entries,
        public array $rawLines,
        public int $totalReturnedLines,
        public bool $hasOlder,
        public ?int $nextBeforeOffset,
        public ?int $nextBeforeLine,
        public bool $scanLimitReached,
        public int $scannedBytes,
        public int $scannedLines,
        public int $redactedMatches,
        public bool $decompressionTruncated,
        public string $sortOrder,
        public bool $isFiltered,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'file'                    => $this->file->toArray(),
            'entries'                 => array_map(static fn(LogEntryDto $e): array => $e->toArray(), $this->entries),
            'entries_count'           => count($this->entries),
            'raw_lines'               => $this->rawLines,
            'total_returned_lines'    => $this->totalReturnedLines,
            'has_older'               => $this->hasOlder,
            'next_before_offset'      => $this->nextBeforeOffset,
            'next_before_line'        => $this->nextBeforeLine,
            'scan_limit_reached'      => $this->scanLimitReached,
            'scanned_bytes'           => $this->scannedBytes,
            'scanned_lines'           => $this->scannedLines,
            'redacted_matches'        => $this->redactedMatches,
            'decompression_truncated' => $this->decompressionTruncated,
            'sort_order'              => $this->sortOrder,
            'is_filtered'             => $this->isFiltered,
        ];
    }
}
