<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

use App\Enums\ApplicationDeploymentModel;

final readonly class CreateProcurementRequestDto
{
    /**
     * @param array<string, mixed> $intakeData
     * @param list<string> $completionRecipients
     */
    public function __construct(
        public int $blueprintId,
        public string $title,
        public string $applicationName,
        public string $vendorName,
        public ApplicationDeploymentModel $deploymentModel,
        public int $requesterUserId,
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
        public bool $submitImmediately = true,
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
        public ?int $replacesProcurementId = null,
        public ?string $vendorContactName = null,
        public ?string $vendorContactEmail = null,
        public bool $aiAssisted = false,
    ) {}
}
