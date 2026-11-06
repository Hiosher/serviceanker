<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class ExternalAssetDto
{
    /**
     * @param array<string, mixed> $attributes
     */
    public function __construct(
        public string $externalId,
        public string $name,
        public string $type,
        public string $status,
        public ?string $ipAddress = null,
        public ?string $location = null,
        public ?string $assetTag = null,
        public ?string $ownerEmail = null,
        public ?string $externalUrl = null,
        public array $attributes = [],
        public ?string $updatedAt = null,
    ) {}
}

