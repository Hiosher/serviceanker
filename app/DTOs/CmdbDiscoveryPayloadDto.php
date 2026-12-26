<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\CiType;
use App\Models\CustomCiType;

final readonly class CmdbDiscoveryPayloadDto
{
    /**
     * @param array<string, mixed>|null $rawAttributes
     */
    public function __construct(
        public string $name,
        public ?string $assetTag = null,
        public ?string $ciNumber = null,
        public CiType|CustomCiType|null $type = null,
        public ?string $ipAddress = null,
        public ?string $macAddress = null,
        public ?string $serialNumber = null,
        public ?string $manufacturer = null,
        public ?string $model = null,
        public ?string $os = null,
        public ?string $cpu = null,
        public ?float $ramGb = null,
        public ?float $storageGb = null,
        public ?string $location = null,
        public ?string $ownerEmail = null,
        public ?string $discoverySource = null,
        public ?array $rawAttributes = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data, ?string $defaultSource = null): self
    {
        $name = trim((string) ($data['name'] ?? $data['hostname'] ?? $data['host_name'] ?? ''));
        if ($name === '') {
            $name = trim((string) ($data['asset_tag'] ?? $data['serial_number'] ?? 'Discovered Asset'));
        }

        $typeRaw = strtolower(trim((string) ($data['type'] ?? $data['ci_type'] ?? '')));
        $type = null;
        if ($typeRaw !== '') {
            $type = CiType::tryFrom($typeRaw)
                ?? (CustomCiType::isValidSlug($typeRaw) ? new CustomCiType($typeRaw) : null);
        }

        $source = (string) ($data['discovery_source'] ?? $data['source'] ?? $defaultSource ?? 'discovery_api');

        $ramGb = null;
        if (isset($data['ram_gb'])) {
            $ramGb = (float) $data['ram_gb'];
        } elseif (isset($data['ram_mb'])) {
            $ramGb = round(((float) $data['ram_mb']) / 1024, 2);
        }

        $storageGb = null;
        if (isset($data['storage_gb'])) {
            $storageGb = (float) $data['storage_gb'];
        }

        $attrs = $data['attributes'] ?? null;
        if (is_string($attrs)) {
            $decoded = json_decode($attrs, true);
            $attrs = is_array($decoded) ? $decoded : null;
        }

        return new self(
            name:            $name,
            assetTag:        isset($data['asset_tag']) && trim((string) $data['asset_tag']) !== '' ? trim((string) $data['asset_tag']) : null,
            ciNumber:        isset($data['ci_number']) && trim((string) $data['ci_number']) !== '' ? trim((string) $data['ci_number']) : null,
            type:            $type,
            ipAddress:       isset($data['ip_address']) && trim((string) $data['ip_address']) !== '' ? trim((string) $data['ip_address']) : ($data['ip'] ?? null),
            macAddress:      isset($data['mac_address']) && trim((string) $data['mac_address']) !== '' ? trim((string) $data['mac_address']) : ($data['mac'] ?? null),
            serialNumber:    isset($data['serial_number']) && trim((string) $data['serial_number']) !== '' ? trim((string) $data['serial_number']) : ($data['serial'] ?? null),
            manufacturer:    isset($data['manufacturer']) && trim((string) $data['manufacturer']) !== '' ? trim((string) $data['manufacturer']) : null,
            model:           isset($data['model']) && trim((string) $data['model']) !== '' ? trim((string) $data['model']) : null,
            os:              isset($data['os']) && trim((string) $data['os']) !== '' ? trim((string) $data['os']) : ($data['operating_system'] ?? null),
            cpu:             isset($data['cpu']) && trim((string) $data['cpu']) !== '' ? trim((string) $data['cpu']) : ($data['processor'] ?? null),
            ramGb:           $ramGb,
            storageGb:       $storageGb,
            location:        isset($data['location']) && trim((string) $data['location']) !== '' ? trim((string) $data['location']) : null,
            ownerEmail:      isset($data['owner_email']) && trim((string) $data['owner_email']) !== '' ? trim((string) $data['owner_email']) : null,
            discoverySource: $source,
            rawAttributes:   is_array($attrs) ? $attrs : null,
        );
    }
}
