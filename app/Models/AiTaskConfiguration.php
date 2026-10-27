<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\AiTask;
use App\Enums\LlmProvider;
use DateTimeImmutable;
use DateTimeZone;

final readonly class AiTaskConfiguration
{
    public function __construct(
        public int $id,
        public AiTask $task,
        public bool $isEnabled,
        public LlmProvider $provider,
        public ?string $apiUrl,
        public string $modelName,
        public float $temperature,
        public int $maxTokens,
        public int $timeoutSeconds,
        public string $systemPrompt,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $utc = new DateTimeZone('UTC');

        $task = is_string($data['task_key'] ?? null)
            ? AiTask::tryFrom($data['task_key']) ?? AiTask::SMART_SEARCH
            : AiTask::SMART_SEARCH;

        $provider = is_string($data['provider'] ?? null)
            ? LlmProvider::tryFrom($data['provider']) ?? LlmProvider::OLLAMA
            : LlmProvider::OLLAMA;

        return new self(
            id:             (int) ($data['id'] ?? 0),
            task:           $task,
            isEnabled:      (bool) ($data['is_enabled'] ?? false),
            provider:       $provider,
            apiUrl:         isset($data['api_url']) && trim((string) $data['api_url']) !== '' ? (string) $data['api_url'] : null,
            modelName:      (string) ($data['model_name'] ?? $task->defaultModel()),
            temperature:    (float) ($data['temperature'] ?? $task->defaultTemperature()),
            maxTokens:      (int) ($data['max_tokens'] ?? $task->defaultMaxTokens()),
            timeoutSeconds: (int) ($data['timeout_seconds'] ?? $task->defaultTimeoutSeconds()),
            systemPrompt:   (string) ($data['system_prompt'] ?? $task->defaultSystemPrompt()),
            createdAt:      new DateTimeImmutable((string) ($data['created_at'] ?? 'now'), $utc),
            updatedAt:      new DateTimeImmutable((string) ($data['updated_at'] ?? 'now'), $utc),
        );
    }
}
