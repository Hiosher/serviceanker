<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\CmdbProviderType;
use App\Enums\CmdbSyncMode;
use DateTimeImmutable;

final readonly class CmdbExternalConnector
{
    /**
     * @param array<string, mixed>|null $attributeMapping
     * @param array<string, mixed>|null $filterCriteria
     */
    public function __construct(
        public int $id,
        public string $name,
        public CmdbProviderType $provider,
        public string $apiUrl,
        public string $apiKeyEncrypted,
        public ?string $tenantId,
        public bool $isActive,
        public CmdbSyncMode $syncMode,
        public int $syncIntervalMinutes,
        public ?array $attributeMapping,
        public ?array $filterCriteria,
        public ?DateTimeImmutable $lastSyncRunAt,
        public ?string $lastSyncStatus,
        public ?string $lastErrorMessage,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $webhookSecretEncrypted = null,
    ) {}

    public function hasWebhookSecret(): bool
    {
        return $this->webhookSecretEncrypted !== null && $this->webhookSecretEncrypted !== '';
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $mapping = null;
        if (!empty($data['attribute_mapping_json'])) {
            $mapping = is_string($data['attribute_mapping_json'])
                ? json_decode($data['attribute_mapping_json'], true)
                : $data['attribute_mapping_json'];
        }

        $filter = null;
        if (!empty($data['filter_criteria_json'])) {
            $filter = is_string($data['filter_criteria_json'])
                ? json_decode($data['filter_criteria_json'], true)
                : $data['filter_criteria_json'];
        }

        $lastSync = null;
        if (!empty($data['last_sync_run_at'])) {
            $lastSync = new DateTimeImmutable((string) $data['last_sync_run_at']);
        }

        return new self(
            id: (int) $data['id'],
            name: (string) $data['name'],
            provider: CmdbProviderType::tryFrom((string) ($data['provider'] ?? 'idoit')) ?? CmdbProviderType::IDOIT,
            apiUrl: (string) $data['api_url'],
            apiKeyEncrypted: (string) $data['api_key_encrypted'],
            tenantId: isset($data['tenant_id']) && $data['tenant_id'] !== '' ? (string) $data['tenant_id'] : null,
            isActive: (bool) ($data['is_active'] ?? 1),
            syncMode: CmdbSyncMode::tryFrom((string) ($data['sync_mode'] ?? 'bidirectional')) ?? CmdbSyncMode::BIDIRECTIONAL,
            syncIntervalMinutes: (int) ($data['sync_interval_minutes'] ?? 30),
            attributeMapping: is_array($mapping) ? $mapping : null,
            filterCriteria: is_array($filter) ? $filter : null,
            lastSyncRunAt: $lastSync,
            lastSyncStatus: isset($data['last_sync_status']) ? (string) $data['last_sync_status'] : null,
            lastErrorMessage: isset($data['last_error_message']) ? (string) $data['last_error_message'] : null,
            createdAt: new DateTimeImmutable((string) ($data['created_at'] ?? 'now')),
            updatedAt: new DateTimeImmutable((string) ($data['updated_at'] ?? 'now')),
            webhookSecretEncrypted: isset($data['webhook_secret_encrypted']) && $data['webhook_secret_encrypted'] !== ''
                ? (string) $data['webhook_secret_encrypted']
                : null,
        );
    }
}

