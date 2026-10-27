<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class AiTaskExecutionResultDto
{
    /**
     * @param array<string, mixed>|null $structuredData
     */
    public function __construct(
        public bool $success,
        public ?string $textResult,
        public ?array $structuredData,
        public string $modelUsed,
        public int $durationMs,
        public ?string $error = null,
    ) {}
}
