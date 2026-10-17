<?php
declare(strict_types=1);

namespace App\Repositories;

use App\DTOs\UpdateLlmConfigDto;
use App\Models\LlmConfiguration;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

class LlmConfigurationRepository
{
    private DateTimeZone $utc;

    public function __construct(
        private PDO $pdo
    ) {
        $this->utc = new DateTimeZone('UTC');
    }

    public function findConfig(): ?LlmConfiguration
    {
        $stmt = $this->pdo->query("
            SELECT *
            FROM `llm_configurations`
            ORDER BY `id` ASC
            LIMIT 1
        ");

        $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
        return is_array($row) ? LlmConfiguration::fromDatabaseRow($row) : null;
    }

    public function find(int $id): ?LlmConfiguration
    {
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM `llm_configurations`
            WHERE `id` = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? LlmConfiguration::fromDatabaseRow($row) : null;
    }

    public function save(UpdateLlmConfigDto $dto, int $id = 1): void
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO `llm_configurations`
                (`id`, `is_enabled`, `provider`, `api_url`, `model_name`, `api_key`, `timeout_seconds`, `temperature`, `system_prompt`, `created_at`, `updated_at`)
            VALUES
                (:id, :is_enabled, :provider, :api_url, :model_name, :api_key, :timeout_seconds, :temperature, :system_prompt, UTC_TIMESTAMP(), UTC_TIMESTAMP())
            ON DUPLICATE KEY UPDATE
                `is_enabled`      = VALUES(`is_enabled`),
                `provider`        = VALUES(`provider`),
                `api_url`         = VALUES(`api_url`),
                `model_name`      = VALUES(`model_name`),
                `api_key`         = VALUES(`api_key`),
                `timeout_seconds` = VALUES(`timeout_seconds`),
                `temperature`     = VALUES(`temperature`),
                `system_prompt`   = VALUES(`system_prompt`),
                `updated_at`      = UTC_TIMESTAMP()
        ");

        $stmt->execute([
            ':id'              => $id,
            ':is_enabled'      => $dto->isEnabled ? 1 : 0,
            ':provider'        => $dto->provider->value,
            ':api_url'         => $dto->apiUrl,
            ':model_name'      => $dto->modelName,
            ':api_key'         => $dto->apiKey !== null && $dto->apiKey !== '' ? $dto->apiKey : null,
            ':timeout_seconds' => $dto->timeoutSeconds,
            ':temperature'     => $dto->temperature,
            ':system_prompt'   => $dto->systemPrompt,
        ]);
    }

    public function updateTestStatus(int $id, string $status, ?string $message, DateTimeImmutable $testedAt): void
    {
        $stmt = $this->pdo->prepare("
            UPDATE `llm_configurations`
            SET `last_test_status`  = :status,
                `last_test_message` = :message,
                `last_tested_at`    = :tested_at,
                `updated_at`        = UTC_TIMESTAMP()
            WHERE `id` = :id
        ");

        $stmt->execute([
            ':id'        => $id,
            ':status'    => $status,
            ':message'   => $message,
            ':tested_at' => $testedAt->setTimezone($this->utc)->format('Y-m-d H:i:s'),
        ]);
    }
}
