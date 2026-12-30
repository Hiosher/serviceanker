<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\CiAccessControlStatus;
use App\Enums\CiNetworkExposure;
use App\Enums\CiSecurityCriticality;
use App\Enums\CiStatus;
use App\Enums\CiType;
use DateTimeImmutable;

final readonly class ConfigurationItem
{
    /**
     * @param array<string, mixed>|null $attributes
     */
    public function __construct(
        public int $id,
        public string $ciNumber,
        public string $name,
        public CiType|CustomCiType $type,
        public CiStatus $status,
        public ?int $ownerId,
        public ?string $ownerName,
        public ?string $location,
        public ?string $ipAddress,
        public ?array $attributes,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $assetTag = null,
        public ?string $barcodeData = null,
        public ?DateTimeImmutable $lastDiscoverySyncAt = null,
        public ?string $discoverySource = null,
        public ?int $businessOwnerId = null,
        public ?int $accessManagerId = null,
        public ?string $businessOwnerName = null,
        public ?string $accessManagerName = null,
        public ?int $businessOwnerPositionId = null,
        public ?string $businessOwnerPositionName = null,
        public ?string $businessOwnerPositionCode = null,
        public ?int $technicalOwnerPositionId = null,
        public ?string $technicalOwnerPositionName = null,
        public ?string $technicalOwnerPositionCode = null,
        public ?int $accessManagerPositionId = null,
        public ?string $accessManagerPositionName = null,
        public ?string $accessManagerPositionCode = null,
        public ?string $externalSource = null,
        public ?string $externalId = null,
        public ?string $externalUrl = null,
        public ?string $syncStatus = null,
        public ?DateTimeImmutable $lastSyncedAt = null,
        public ?string $externalSyncHash = null,
        public CiSecurityCriticality $securityCriticality = CiSecurityCriticality::NORMAL,
        public CiNetworkExposure $networkExposure = CiNetworkExposure::INTERNAL,
        public CiAccessControlStatus $accessControlStatus = CiAccessControlStatus::UNKNOWN,
        public ?int $locationId = null,
        public ?string $locationPath = null,
        public ?int $assignedUserId = null,
        public ?string $assignedUserName = null,
        public ?string $assignedUserEmail = null,
        public ?int $firstLevelServiceCenterId = null,
        public ?string $firstLevelServiceCenterName = null,
        public ?int $secondLevelServiceCenterId = null,
        public ?string $secondLevelServiceCenterName = null,
        public ?bool $incidentSelectable = null,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromDatabaseRow(array $data): self
    {
        $attrs = null;
        if (!empty($data['attributes'])) {
            $attrs = is_string($data['attributes'])
                ? json_decode($data['attributes'], true)
                : $data['attributes'];
        }

        $ownerName = null;
        if (!empty($data['first_name']) || !empty($data['last_name'])) {
            $ownerName = trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''));
        } elseif (!empty($data['owner_name'])) {
            $ownerName = (string) $data['owner_name'];
        }

        $businessOwnerName = null;
        if (!empty($data['bo_first_name']) || !empty($data['bo_last_name'])) {
            $businessOwnerName = trim(($data['bo_first_name'] ?? '') . ' ' . ($data['bo_last_name'] ?? ''));
        } elseif (!empty($data['business_owner_name'])) {
            $businessOwnerName = (string) $data['business_owner_name'];
        }

        $accessManagerName = null;
        if (!empty($data['am_first_name']) || !empty($data['am_last_name'])) {
            $accessManagerName = trim(($data['am_first_name'] ?? '') . ' ' . ($data['am_last_name'] ?? ''));
        } elseif (!empty($data['access_manager_name'])) {
            $accessManagerName = (string) $data['access_manager_name'];
        }

        $lastSync = null;
        if (!empty($data['last_discovery_sync_at'])) {
            $lastSync = new DateTimeImmutable((string) $data['last_discovery_sync_at']);
        }

        $lastExternalSync = null;
        if (!empty($data['last_synced_at'])) {
            $lastExternalSync = new DateTimeImmutable((string) $data['last_synced_at']);
        }

        $typeLabel = isset($data['type_label']) && trim((string) $data['type_label']) !== ''
            ? trim((string) $data['type_label'])
            : null;
        $typeIcon = isset($data['type_icon']) && trim((string) $data['type_icon']) !== ''
            ? trim((string) $data['type_icon'])
            : null;

        return new self(
            id: (int) $data['id'],
            ciNumber: (string) $data['ci_number'],
            name: (string) $data['name'],
            type: CustomCiType::resolve((string) $data['type'], $typeLabel, $typeIcon),
            status: CiStatus::from((string) $data['status']),
            ownerId: isset($data['owner_id']) && $data['owner_id'] !== null ? (int) $data['owner_id'] : null,
            ownerName: $ownerName,
            location: isset($data['location']) && $data['location'] !== null ? (string) $data['location'] : null,
            ipAddress: isset($data['ip_address']) && $data['ip_address'] !== null ? (string) $data['ip_address'] : null,
            attributes: is_array($attrs) ? $attrs : null,
            createdAt: new DateTimeImmutable((string) $data['created_at']),
            updatedAt: new DateTimeImmutable((string) $data['updated_at']),
            assetTag: isset($data['asset_tag']) && $data['asset_tag'] !== null ? (string) $data['asset_tag'] : null,
            barcodeData: isset($data['barcode_data']) && $data['barcode_data'] !== null ? (string) $data['barcode_data'] : null,
            lastDiscoverySyncAt: $lastSync,
            discoverySource: isset($data['discovery_source']) && $data['discovery_source'] !== null ? (string) $data['discovery_source'] : null,
            businessOwnerId: isset($data['business_owner_id']) && $data['business_owner_id'] !== null ? (int) $data['business_owner_id'] : null,
            accessManagerId: isset($data['access_manager_id']) && $data['access_manager_id'] !== null ? (int) $data['access_manager_id'] : null,
            businessOwnerName: $businessOwnerName,
            accessManagerName: $accessManagerName,
            businessOwnerPositionId: isset($data['business_owner_position_id']) && $data['business_owner_position_id'] !== null ? (int) $data['business_owner_position_id'] : null,
            businessOwnerPositionName: isset($data['business_owner_position_name']) && $data['business_owner_position_name'] !== null ? (string) $data['business_owner_position_name'] : null,
            businessOwnerPositionCode: isset($data['business_owner_position_code']) && $data['business_owner_position_code'] !== null ? (string) $data['business_owner_position_code'] : null,
            technicalOwnerPositionId: isset($data['technical_owner_position_id']) && $data['technical_owner_position_id'] !== null ? (int) $data['technical_owner_position_id'] : null,
            technicalOwnerPositionName: isset($data['technical_owner_position_name']) && $data['technical_owner_position_name'] !== null ? (string) $data['technical_owner_position_name'] : null,
            technicalOwnerPositionCode: isset($data['technical_owner_position_code']) && $data['technical_owner_position_code'] !== null ? (string) $data['technical_owner_position_code'] : null,
            accessManagerPositionId: isset($data['access_manager_position_id']) && $data['access_manager_position_id'] !== null ? (int) $data['access_manager_position_id'] : null,
            accessManagerPositionName: isset($data['access_manager_position_name']) && $data['access_manager_position_name'] !== null ? (string) $data['access_manager_position_name'] : null,
            accessManagerPositionCode: isset($data['access_manager_position_code']) && $data['access_manager_position_code'] !== null ? (string) $data['access_manager_position_code'] : null,
            externalSource: isset($data['external_source']) && $data['external_source'] !== null ? (string) $data['external_source'] : null,
            externalId: isset($data['external_id']) && $data['external_id'] !== null ? (string) $data['external_id'] : null,
            externalUrl: isset($data['external_url']) && $data['external_url'] !== null ? (string) $data['external_url'] : null,
            syncStatus: isset($data['sync_status']) && $data['sync_status'] !== null ? (string) $data['sync_status'] : null,
            lastSyncedAt: $lastExternalSync,
            externalSyncHash: isset($data['external_sync_hash']) && $data['external_sync_hash'] !== null ? (string) $data['external_sync_hash'] : null,
            securityCriticality: isset($data['security_criticality']) && is_string($data['security_criticality'])
                ? (CiSecurityCriticality::tryFrom($data['security_criticality']) ?? CiSecurityCriticality::NORMAL)
                : CiSecurityCriticality::NORMAL,
            networkExposure: isset($data['network_exposure']) && is_string($data['network_exposure'])
                ? (CiNetworkExposure::tryFrom($data['network_exposure']) ?? CiNetworkExposure::INTERNAL)
                : CiNetworkExposure::INTERNAL,
            accessControlStatus: isset($data['access_control_status']) && is_string($data['access_control_status'])
                ? (CiAccessControlStatus::tryFrom($data['access_control_status']) ?? CiAccessControlStatus::UNKNOWN)
                : CiAccessControlStatus::UNKNOWN,
            locationId: isset($data['location_id']) && $data['location_id'] !== null && (int) $data['location_id'] > 0
                ? (int) $data['location_id']
                : null,
            locationPath: isset($data['location_path']) && trim((string) $data['location_path']) !== ''
                ? trim((string) $data['location_path'])
                : null,
            assignedUserId: isset($data['assigned_user_id']) && $data['assigned_user_id'] !== null && (int) $data['assigned_user_id'] > 0
                ? (int) $data['assigned_user_id']
                : null,
            assignedUserName: isset($data['assigned_user_name']) && trim((string) $data['assigned_user_name']) !== ''
                ? trim((string) $data['assigned_user_name'])
                : null,
            assignedUserEmail: isset($data['assigned_user_email']) && trim((string) $data['assigned_user_email']) !== ''
                ? trim((string) $data['assigned_user_email'])
                : null,
            firstLevelServiceCenterId: isset($data['first_level_service_center_id']) && $data['first_level_service_center_id'] !== null && (int) $data['first_level_service_center_id'] > 0
                ? (int) $data['first_level_service_center_id']
                : null,
            firstLevelServiceCenterName: isset($data['first_level_service_center_name']) && trim((string) $data['first_level_service_center_name']) !== ''
                ? trim((string) $data['first_level_service_center_name'])
                : null,
            secondLevelServiceCenterId: isset($data['second_level_service_center_id']) && $data['second_level_service_center_id'] !== null && (int) $data['second_level_service_center_id'] > 0
                ? (int) $data['second_level_service_center_id']
                : null,
            secondLevelServiceCenterName: isset($data['second_level_service_center_name']) && trim((string) $data['second_level_service_center_name']) !== ''
                ? trim((string) $data['second_level_service_center_name'])
                : null,
            incidentSelectable: array_key_exists('incident_selectable', $data) && $data['incident_selectable'] !== null && $data['incident_selectable'] !== ''
                ? (bool) ((int) $data['incident_selectable'])
                : null,
        );
    }

    public function displayLocation(): ?string
    {
        if ($this->locationPath !== null && trim($this->locationPath) !== '') {
            return $this->locationPath;
        }
        return $this->location !== null && trim($this->location) !== '' ? $this->location : null;
    }

    public function getFachverantwortlicherLabel(): string
    {
        if (!empty($this->businessOwnerPositionName)) {
            return $this->businessOwnerPositionName . (!empty($this->businessOwnerPositionCode) ? " ({$this->businessOwnerPositionCode})" : '');
        }
        return $this->businessOwnerName ?? $this->ownerName ?? '—';
    }

    public function getTechnischerVerantwortlicherLabel(): string
    {
        if (!empty($this->technicalOwnerPositionName)) {
            return $this->technicalOwnerPositionName . (!empty($this->technicalOwnerPositionCode) ? " ({$this->technicalOwnerPositionCode})" : '');
        }
        return $this->ownerName ?? '—';
    }

    public function getBerechtigungsmanagerLabel(): string
    {
        if (!empty($this->accessManagerPositionName)) {
            return $this->accessManagerPositionName . (!empty($this->accessManagerPositionCode) ? " ({$this->accessManagerPositionCode})" : '');
        }
        return $this->accessManagerName ?? '—';
    }
}
