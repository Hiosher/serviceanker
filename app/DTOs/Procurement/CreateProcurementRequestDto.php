<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

use App\Enums\ApplicationDeploymentModel;

final readonly class CreateProcurementRequestDto
{
    /**
     * @param array<string, mixed> $intakeData
     */
    public function __construct(
        public int $blueprintId,
        public string $title,
        public string $applicationName,
        public string $vendorName,
        public ?string $targetVersion,
        public ApplicationDeploymentModel $deploymentModel,
        public int $requesterUserId,
        public ?int $businessOwnerUserId,
        public ?int $technicalOwnerUserId,
        public ?int $serviceCenterId,
        public ?string $costCenter,
        public ?int $estimatedUsersCount,
        public ?float $estimatedOneTimeCost,
        public ?float $estimatedAnnualCost,
        public string $currency,
        public array $intakeData,
        public bool $submitImmediately = true,
    ) {}
}

