<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class UpdateCmdbApiKeyDto
{
    /**
     * @param list<string>|null $allowedCiTypes
     * @param list<string>|null $allowedEndpoints
     * @param list<string>|null $allowedLocations
     * @param list<string>|null $allowedCiNumberPrefixes
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?array $allowedCiTypes = null,
        public bool $isActive = true,
        public ?array $allowedEndpoints = null,
        public ?array $allowedLocations = null,
        public ?array $allowedCiNumberPrefixes = null,
    ) {}
}
