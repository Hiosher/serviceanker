<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class CreateMonitoringTokenDto
{
    /**
     * @param list<string>|null $allowedCiTypes
     * @param list<string>|null $allowedLocations
     * @param list<string>|null $allowedCiNumberPrefixes
     */
    public function __construct(
        public string $name,
        public ?int $defaultServiceCenterId = null,
        public bool $isActive = true,
        public bool $allowCmdbAutoLink = true,
        public ?array $allowedCiTypes = null,
        public ?array $allowedLocations = null,
        public ?array $allowedCiNumberPrefixes = null,
    ) {}
}
