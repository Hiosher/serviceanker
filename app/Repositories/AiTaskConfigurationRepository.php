<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\UpdateAiTaskConfigDto;
use App\Enums\AiTask;
use App\Models\AiTaskConfiguration;
use PDO;

class AiTaskConfigurationRepository
{
    public function __construct(
        private PDO $pdo
    ) {}

    /**
     * @return array<string, AiTaskConfiguration>
     */
    public function findAll(): array
    {
        $stmt = $this->pdo->query("
            SELECT *
            FROM `ai_task_configurations`
            ORDER BY `id` ASC
        ");

        if (!$stmt) {
            return [];
        }

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $result = [];
        foreach ($rows as $row) {
            $config = AiTaskConfiguration::fromDatabaseRow($row);
            $result[$config->task->value] = $config;
        }

        return $result;
    }

    public function findByTask(AiTask $task): ?AiTaskConfiguration
    {
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM `ai_task_configurations`
            WHERE `task_key` = :task_key
            LIMIT 1
        ");
        $stmt->execute([':task_key' => $task->value]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? AiTaskConfiguration::fromDatabaseRow($row) : null;
    }

    public function save(UpdateAiTaskConfigDto $dto): void
    {
        $existing = $this->findByTask($dto->task);

        if ($existing !== null) {
            $stmt = $this->pdo->prepare("
                UPDATE `ai_task_configurations`
                SET `is_enabled`      = :is_enabled,
                    `provider`        = :provider,
                    `api_url`         = :api_url,
                    `model_name`      = :model_name,
                    `temperature`     = :temperature,
                    `max_tokens`      = :max_tokens,
                    `timeout_seconds` = :timeout_seconds,
                    `system_prompt`   = :system_prompt,
                    `updated_at`      = CURRENT_TIMESTAMP
                WHERE `task_key` = :task_key
            ");
            $stmt->execute([
                ':task_key'        => $dto->task->value,
                ':is_enabled'      => $dto->isEnabled ? 1 : 0,
                ':provider'        => $dto->provider->value,
                ':api_url'         => $dto->apiUrl,
                ':model_name'      => $dto->modelName,
                ':temperature'     => $dto->temperature,
                ':max_tokens'      => $dto->maxTokens,
                ':timeout_seconds' => $dto->timeoutSeconds,
                ':system_prompt'   => $dto->systemPrompt,
            ]);
        } else {
            $stmt = $this->pdo->prepare("
                INSERT INTO `ai_task_configurations`
                    (`task_key`, `is_enabled`, `provider`, `api_url`, `model_name`, `temperature`, `max_tokens`, `timeout_seconds`, `system_prompt`, `created_at`, `updated_at`)
                VALUES
                    (:task_key, :is_enabled, :provider, :api_url, :model_name, :temperature, :max_tokens, :timeout_seconds, :system_prompt, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ");
            $stmt->execute([
                ':task_key'        => $dto->task->value,
                ':is_enabled'      => $dto->isEnabled ? 1 : 0,
                ':provider'        => $dto->provider->value,
                ':api_url'         => $dto->apiUrl,
                ':model_name'      => $dto->modelName,
                ':temperature'     => $dto->temperature,
                ':max_tokens'      => $dto->maxTokens,
                ':timeout_seconds' => $dto->timeoutSeconds,
                ':system_prompt'   => $dto->systemPrompt,
            ]);
        }
    }

    /**
     * Stellt sicher, dass für alle definierten AiTasks ein Datensatz existiert.
     */
    public function ensureDefaultTasksExist(): void
    {
        foreach (AiTask::cases() as $task) {
            $existing = $this->findByTask($task);
            if ($existing === null) {
                $this->save(new UpdateAiTaskConfigDto(
                    task:           $task,
                    isEnabled:      true,
                    provider:       \App\Enums\LlmProvider::OLLAMA,
                    apiUrl:         null,
                    modelName:      $task->defaultModel(),
                    temperature:    $task->defaultTemperature(),
                    maxTokens:      $task->defaultMaxTokens(),
                    timeoutSeconds: $task->defaultTimeoutSeconds(),
                    systemPrompt:   $task->defaultSystemPrompt(),
                ));
            }
        }
    }
}
