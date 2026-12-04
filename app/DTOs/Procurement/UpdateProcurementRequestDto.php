<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

use App\Enums\ApplicationDeploymentModel;

final readonly class UpdateProcurementRequestDto
{
    /**
     * @param array<string, mixed> $intakeData
     * @param list<string> $completionRecipients
     */
    public function __construct(
        public int $id,
        public string $title,
        public string $applicationName,
        public string $vendorName,
        public ApplicationDeploymentModel $deploymentModel,
        public int $actorUserId,
        public ?string $targetVersion = null,
        public ?int $businessOwnerUserId = null,
        public ?int $technicalOwnerUserId = null,
        public ?int $serviceCenterId = null,
        public ?string $costCenter = null,
        public ?int $estimatedUsersCount = null,
        public ?float $estimatedOneTimeCost = null,
        public ?float $estimatedAnnualCost = null,
        public string $currency = 'EUR',
        public array $intakeData = [],
        public bool $submitImmediately = false,
        public ?int $slaProfileId = null,
        public array $completionRecipients = [],
        public string $businessOwnerType = 'role',
        public string $businessOwnerValue = '',
        public ?int $functionalAdminUserId = null,
        public string $functionalAdminType = 'role',
        public string $functionalAdminValue = '',
        public string $technicalOwnerType = 'role',
        public string $technicalOwnerValue = '',
        public string $targetCiType = 'software',
        public ?string $vendorContactName = null,
        public ?string $vendorContactEmail = null,
    ) {}
}
