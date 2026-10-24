<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class ExportExecutionRequestDto
{
    /**
     * @param array<string, mixed>|null $filters
     */
    public function __construct(
        public int $templateId,
        public ?array $filters = null,
        public int $userId = 1
    ) {}
}
