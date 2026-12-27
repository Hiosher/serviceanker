<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Crypto;
use App\DTOs\SaveExternalConnectorDto;
use App\Models\CmdbExternalConnector;
use PDO;

class CmdbExternalConnectorRepository
{
    public function __construct(
        protected PDO $pdo,
    ) {}

    public function findById(int $id): ?CmdbExternalConnector
    {
        $stmt = $this->pdo->prepare("SELECT * FROM `cmdb_external_connectors` WHERE `id` = :id LIMIT 1");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? CmdbExternalConnector::fromDatabaseRow($row) : null;
    }

    /**
     * @return list<CmdbExternalConnector>
     */
    public function findAll(bool $onlyActive = false): array
    {
        $sql = "SELECT * FROM `cmdb_external_connectors`";
        if ($onlyActive) {
            $sql .= " WHERE `is_active` = 1";
        }
        $sql .= " ORDER BY `name` ASC";

        $stmt = $this->pdo->query($sql);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $connectors = [];
        foreach ($rows as $row) {
            $connectors[] = CmdbExternalConnector::fromDatabaseRow($row);
        }

        return $connectors;
    }

    public function insert(SaveExternalConnectorDto $dto): int
    {
        $encryptedApiKey = ($dto->apiKey !== null && $dto->apiKey !== '')
            ? Crypto::encrypt($dto->apiKey)
            : '';
        $encryptedWebhookSecret = ($dto->webhookSecret !== null && $dto->webhookSecret !== '')
            ? Crypto::encrypt($dto->webhookSecret)
            : null;

        $nowUtc = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            INSERT INTO `cmdb_external_connectors` (
                `name`, `provider`, `api_url`, `api_key_encrypted`, `webhook_secret_encrypted`, `tenant_id`,
                `is_active`, `sync_mode`, `sync_interval_minutes`,
                `attribute_mapping_json`, `filter_criteria_json`, `created_at`, `updated_at`
            ) VALUES (
                :name, :provider, :api_url, :api_key_encrypted, :webhook_secret_encrypted, :tenant_id,
                :is_active, :sync_mode, :sync_interval_minutes,
                :attribute_mapping_json, :filter_criteria_json, :created_at, :updated_at
            )
        ");

        $stmt->execute([
            'name'                     => $dto->name,
            'provider'                 => $dto->provider->value,
            'api_url'                  => $dto->apiUrl,
            'api_key_encrypted'        => $encryptedApiKey,
            'webhook_secret_encrypted' => $encryptedWebhookSecret,
            'tenant_id'                => $dto->tenantId,
            'is_active'                => $dto->isActive ? 1 : 0,
            'sync_mode'                => $dto->syncMode->value,
            'sync_interval_minutes'    => $dto->syncIntervalMinutes,
            'attribute_mapping_json'   => $dto->attributeMapping !== null ? json_encode($dto->attributeMapping) : null,
            'filter_criteria_json'     => $dto->filterCriteria !== null ? json_encode($dto->filterCriteria) : null,
            'created_at'               => $nowUtc,
            'updated_at'               => $nowUtc,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, SaveExternalConnectorDto $dto): bool
    {
        $fields = [
            'name'                   => $dto->name,
            'provider'               => $dto->provider->value,
            'api_url'                => $dto->apiUrl,
            'tenant_id'              => $dto->tenantId,
            'is_active'              => $dto->isActive ? 1 : 0,
            'sync_mode'              => $dto->syncMode->value,
            'sync_interval_minutes'  => $dto->syncIntervalMinutes,
            'attribute_mapping_json' => $dto->attributeMapping !== null ? json_encode($dto->attributeMapping) : null,
            'filter_criteria_json'   => $dto->filterCriteria !== null ? json_encode($dto->filterCriteria) : null,
            'id'                     => $id,
        ];

        $keyUpdate = '';
        if ($dto->apiKey !== null && $dto->apiKey !== '') {
            $keyUpdate .= ", `api_key_encrypted` = :api_key_encrypted";
            $fields['api_key_encrypted'] = Crypto::encrypt($dto->apiKey);
        }
        if ($dto->webhookSecret !== null && $dto->webhookSecret !== '') {
            $keyUpdate .= ", `webhook_secret_encrypted` = :webhook_secret_encrypted";
            $fields['webhook_secret_encrypted'] = Crypto::encrypt($dto->webhookSecret);
        }

        $fields['updated_at'] = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `cmdb_external_connectors` SET
                `name` = :name,
                `provider` = :provider,
                `api_url` = :api_url,
                `tenant_id` = :tenant_id,
                `is_active` = :is_active,
                `sync_mode` = :sync_mode,
                `sync_interval_minutes` = :sync_interval_minutes,
                `attribute_mapping_json` = :attribute_mapping_json,
                `filter_criteria_json` = :filter_criteria_json
                {$keyUpdate},
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");

        return $stmt->execute($fields);
    }

    public function updateSyncRun(int $id, string $status, ?string $errorMessage = null): void
    {
        $nowUtc = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `cmdb_external_connectors` SET
                `last_sync_run_at` = :last_sync_run_at,
                `last_sync_status` = :status,
                `last_error_message` = :error,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");
        $stmt->execute([
            'last_sync_run_at' => $nowUtc,
            'status'           => $status,
            'error'            => $errorMessage,
            'updated_at'       => $nowUtc,
            'id'               => $id,
        ]);
    }

    public function toggleActive(int $id): bool
    {
        $nowUtc = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("
            UPDATE `cmdb_external_connectors`
            SET `is_active` = CASE WHEN `is_active` = 1 THEN 0 ELSE 1 END,
                `updated_at` = :updated_at
            WHERE `id` = :id
        ");
        return $stmt->execute(['updated_at' => $nowUtc, 'id' => $id]);
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM `cmdb_external_connectors` WHERE `id` = :id");
        return $stmt->execute(['id' => $id]);
    }
}

