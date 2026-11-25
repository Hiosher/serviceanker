<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\CmdbProviderType;
use App\Enums\CmdbSyncMode;

final readonly class SaveExternalConnectorDto
{
    /**
     * @param array<string, mixed>|null $attributeMapping
     * @param array<string, mixed>|null $filterCriteria
     */
    public function __construct(
        public string $name,
        public CmdbProviderType $provider,
        public string $apiUrl,
        public ?string $apiKey,
        public ?string $tenantId = null,
        public bool $isActive = true,
        public CmdbSyncMode $syncMode = CmdbSyncMode::BIDIRECTIONAL,
        public int $syncIntervalMinutes = 30,
        public ?array $attributeMapping = null,
        public ?array $filterCriteria = null,
        public ?string $webhookSecret = null,
    ) {}
}

