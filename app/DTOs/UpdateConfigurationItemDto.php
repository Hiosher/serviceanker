<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\CiAccessControlStatus;
use App\Enums\CiStatus;
use App\Enums\CiType;
use App\Models\CustomCiType;

final readonly class UpdateConfigurationItemDto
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
        public ?string $location = null,
        public ?string $ipAddress = null,
        public ?array $attributes = null,
        public ?string $assetTag = null,
        public ?string $barcodeData = null,
        public ?int $businessOwnerPositionId = null,
        public ?int $technicalOwnerPositionId = null,
        public ?int $accessManagerPositionId = null,
        public ?int $ownerId = null,
        public ?int $businessOwnerId = null,
        public ?int $accessManagerId = null,
        public ?CiAccessControlStatus $accessControlStatus = null,
        public ?string $accessControlChangeReason = null,
        public bool $generateAssetTag = false,
        public ?int $locationId = null,
        public bool $locationIdProvided = false,
        public ?int $assignedUserId = null,
        public bool $assignedUserIdProvided = false,
        public ?string $assignmentNote = null,
        public ?int $firstLevelServiceCenterId = null,
        public ?int $secondLevelServiceCenterId = null,
        public ?bool $incidentSelectable = null,
        public bool $routingFieldsProvided = false,
    ) {}
}
