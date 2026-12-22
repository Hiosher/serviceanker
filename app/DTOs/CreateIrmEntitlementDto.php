<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\IrmProvisioningType;
use App\Enums\IrmRiskLevel;

final readonly class CreateIrmEntitlementDto
{
    public function __construct(
        public int $ciId,
        public string $name,
        public string $identifier,
        public ?string $description = null,
        public IrmRiskLevel $riskLevel = IrmRiskLevel::LOW,
        public bool $isAutoProvisionable = false,
        public IrmProvisioningType $provisioningType = IrmProvisioningType::MANUAL_TICKET,
        public ?string $provisioningTarget = null,
        public bool $isActive = true,
        public ?int $provisioningConnectorId = null,
    ) {}
}
