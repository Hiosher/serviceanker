<?php
declare(strict_types=1);

namespace App\DTOs;

use DateTimeImmutable;

final readonly class AiSummaryResponseDto
{
    public function __construct(
        public bool $success,
        public string $summary,
        public ?DateTimeImmutable $generatedAt = null,
        public string $modelUsed = 'none',
        public int $durationMs = 0,
        public bool $isCached = false,
        public bool $isOutdated = false,
        public ?string $error = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'success'     => $this->success,
            'summary'     => $this->summary,
            'generatedAt' => $this->generatedAt?->format('c'),
            'modelUsed'   => $this->modelUsed,
            'durationMs'  => $this->durationMs,
            'isCached'    => $this->isCached,
            'isOutdated'  => $this->isOutdated,
            'error'       => $this->error,
        ];
    }
}
