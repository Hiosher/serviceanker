<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\LlmProvider;

final readonly class UpdateLlmConfigDto
{
    public function __construct(
        public bool $isEnabled,
        public LlmProvider $provider,
        public string $apiUrl,
        public string $modelName,
        public ?string $apiKey = null,
        public int $timeoutSeconds = 2,
        public float $temperature = 0.10,
        public ?string $systemPrompt = null,
    ) {}
}
