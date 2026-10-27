<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\AiTask;
use App\Enums\LlmProvider;

final readonly class UpdateAiTaskConfigDto
{
    public function __construct(
        public AiTask $task,
        public bool $isEnabled,
        public LlmProvider $provider,
        public ?string $apiUrl,
        public string $modelName,
        public float $temperature,
        public int $maxTokens,
        public int $timeoutSeconds,
        public string $systemPrompt,
    ) {}
}
