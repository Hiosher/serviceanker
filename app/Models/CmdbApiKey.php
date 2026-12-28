<?php
declare(strict_types=1);

namespace App\Models;

use DateTimeImmutable;

final readonly class CmdbApiKey
{
    public const ENDPOINT_DISCOVERY = 'discovery';
    public const ENDPOINT_SBOM      = 'sbom';
    public const VALID_ENDPOINTS    = [self::ENDPOINT_DISCOVERY, self::ENDPOINT_SBOM];

    /**
     * @param list<string>|null $allowedCiTypes
     * @param list<string>|null $allowedEndpoints
     * @param list<string>|null $allowedLocations
     * @param list<string>|null $allowedCiNumberPrefixes
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $apiKeyHash,
        public ?array $allowedCiTypes,
        public bool $isActive,
        public ?DateTimeImmutable $lastUsedAt,
        public DateTimeImmutable $createdAt,
        public ?array $allowedEndpoints = null,
        public ?array $allowedLocations = null,
        public ?array $allowedCiNumberPrefixes = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $lastUsed = null;
        if (!empty($data['last_used_at'])) {
            $lastUsed = new DateTimeImmutable((string) $data['last_used_at']);
        }

        return new self(
            id:                      (int) $data['id'],
            name:                    (string) $data['name'],
            apiKeyHash:              (string) $data['api_key_hash'],
            allowedCiTypes:          self::decodeStringList($data['allowed_ci_types'] ?? null),
            isActive:                (bool) ($data['is_active'] ?? true),
            lastUsedAt:              $lastUsed,
            createdAt:               new DateTimeImmutable((string) ($data['created_at'] ?? 'now')),
            allowedEndpoints:        self::decodeStringList($data['allowed_endpoints'] ?? null),
            allowedLocations:        self::decodeStringList($data['allowed_locations'] ?? null),
            allowedCiNumberPrefixes: self::decodeStringList($data['allowed_ci_number_prefixes'] ?? null),
        );
    }

    public function allowsEndpoint(string $endpoint): bool
    {
        if ($this->allowedEndpoints === null || $this->allowedEndpoints === []) {
            return true;
        }
        $normalized = strtolower(trim($endpoint));
        foreach ($this->allowedEndpoints as $allowed) {
            if (strtolower(trim($allowed)) === $normalized) {
                return true;
            }
        }
        return false;
    }

    public function allowsCiType(?string $ciType): bool
    {
        if ($this->allowedCiTypes === null || $this->allowedCiTypes === []) {
            return true;
        }
        if ($ciType === null || trim($ciType) === '') {
            return false;
        }
        $normalized = strtolower(trim($ciType));
        foreach ($this->allowedCiTypes as $allowed) {
            if (strtolower(trim($allowed)) === $normalized) {
                return true;
            }
        }
        return false;
    }

    public function allowsLocation(?string $location): bool
    {
        if ($this->allowedLocations === null || $this->allowedLocations === []) {
            return true;
        }
        if ($location === null || trim($location) === '') {
            return false;
        }
        $normalized = self::toLower(trim($location));
        foreach ($this->allowedLocations as $allowed) {
            if (self::toLower(trim($allowed)) === $normalized) {
                return true;
            }
        }
        return false;
    }

    public function allowsCiNumber(?string $ciNumber): bool
    {
        if ($this->allowedCiNumberPrefixes === null || $this->allowedCiNumberPrefixes === []) {
            return true;
        }
        if ($ciNumber === null || trim($ciNumber) === '') {
            return false;
        }
        $normalized = self::toLower(trim($ciNumber));
        foreach ($this->allowedCiNumberPrefixes as $prefix) {
            $cleanPrefix = self::toLower(trim($prefix));
            if ($cleanPrefix !== '' && str_starts_with($normalized, $cleanPrefix)) {
                return true;
            }
        }
        return false;
    }

    private static function toLower(string $value): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }

    /**
     * @return list<string>|null
     */
    private static function decodeStringList(mixed $raw): ?array
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
        if (!is_array($decoded)) {
            return null;
        }
        $clean = array_values(array_filter(
            array_map(static fn(mixed $item): string => trim((string) $item), $decoded),
            static fn(string $item): bool => $item !== ''
        ));
        return $clean !== [] ? $clean : null;
    }
}
