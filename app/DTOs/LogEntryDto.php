<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\LogSeverity;

final readonly class LogEntryDto
{
    /**
     * @param list<string> $stackTrace
     * @param list<string> $rawLines
     */
    public function __construct(
        public string $id,
        public ?string $timestamp,
        public LogSeverity $severity,
        public string $message,
        public array $stackTrace,
        public array $rawLines,
        public int $startLine,
        public int $endLine,
        public ?string $errorReference,
        public int $redactedCount,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id'              => $this->id,
            'timestamp'       => $this->timestamp,
            'severity'        => $this->severity->value,
            'severity_label'  => $this->severity->label(),
            'badge_class'     => $this->severity->badgeClass(),
            'message'         => $this->message,
            'stack_trace'     => $this->stackTrace,
            'stack_count'     => count($this->stackTrace),
            'raw_lines'       => $this->rawLines,
            'start_line'      => $this->startLine,
            'end_line'        => $this->endLine,
            'error_reference' => $this->errorReference,
            'redacted_count'  => $this->redactedCount,
        ];
    }
}
