<?php
declare(strict_types=1);

namespace App\Models;

use App\Models\ConfigurationItem;
use DateTimeImmutable;

final readonly class MonitoringApiToken
{
    /**
     * @param list<string>|null $allowedCiTypes
     * @param list<string>|null $allowedLocations
     * @param list<string>|null $allowedCiNumberPrefixes
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $tokenHash,
        public ?int $defaultServiceCenterId,
        public bool $isActive,
        public ?DateTimeImmutable $lastUsedAt,
        public DateTimeImmutable $createdAt,
        public ?string $serviceCenterName = null,
        public bool $allowCmdbAutoLink = true,
        public ?array $allowedCiTypes = null,
        public ?array $allowedLocations = null,
        public ?array $allowedCiNumberPrefixes = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        return new self(
            id:                      (int) $data['id'],
            name:                    (string) $data['name'],
            tokenHash:               (string) $data['token_hash'],
            defaultServiceCenterId:  isset($data['default_service_center_id']) ? (int) $data['default_service_center_id'] : null,
            isActive:                (bool) ($data['is_active'] ?? true),
            lastUsedAt:              !empty($data['last_used_at']) ? new DateTimeImmutable((string) $data['last_used_at']) : null,
            createdAt:               new DateTimeImmutable((string) ($data['created_at'] ?? 'now')),
            serviceCenterName:       isset($data['service_center_name']) ? (string) $data['service_center_name'] : null,
            allowCmdbAutoLink:       array_key_exists('allow_cmdb_auto_link', $data) ? (bool) $data['allow_cmdb_auto_link'] : true,
            allowedCiTypes:          self::decodeStringList($data['allowed_ci_types'] ?? null),
            allowedLocations:        self::decodeStringList($data['allowed_locations'] ?? null),
            allowedCiNumberPrefixes: self::decodeStringList($data['allowed_ci_number_prefixes'] ?? null),
        );
    }

    /**
     * Prüft, ob ein per Host/IP gefundenes Configuration Item automatisch mit einem Monitoring-Ticket
     * verknüpft werden darf (M-03 / F-119: Schutz vor globalem CMDB-Asset-Oracle).
     */
    public function allowsCiAutoLink(ConfigurationItem $ci): bool
    {
        if (!$this->allowCmdbAutoLink) {
            return false;
        }

        if ($this->allowedCiTypes !== null && $this->allowedCiTypes !== []) {
            $ciType = strtolower($ci->type->value);
            $matched = false;
            foreach ($this->allowedCiTypes as $allowed) {
                if (strtolower(trim($allowed)) === $ciType) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                return false;
            }
        }

        if ($this->allowedLocations !== null && $this->allowedLocations !== []) {
            $ciLoc = $ci->location !== null ? self::toLower(trim($ci->location)) : '';
            if ($ciLoc === '') {
                return false;
            }
            $matched = false;
            foreach ($this->allowedLocations as $allowed) {
                if (self::toLower(trim($allowed)) === $ciLoc) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                return false;
            }
        }

        if ($this->allowedCiNumberPrefixes !== null && $this->allowedCiNumberPrefixes !== []) {
            $ciNum = self::toLower(trim($ci->ciNumber));
            if ($ciNum === '') {
                return false;
            }
            $matched = false;
            foreach ($this->allowedCiNumberPrefixes as $prefix) {
                $cleanPrefix = self::toLower(trim($prefix));
                if ($cleanPrefix !== '' && str_starts_with($ciNum, $cleanPrefix)) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                return false;
            }
        }

        return true;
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
