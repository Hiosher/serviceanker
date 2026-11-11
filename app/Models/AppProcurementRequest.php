<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ApplicationDeploymentModel;
use App\Enums\ProcurementStatus;
use DateTimeImmutable;

final readonly class AppProcurementRequest
{
    /**
     * @param array<string, mixed> $intakeData
     * @param array<string, mixed> $blueprintSnapshot
     * @param list<string> $completionRecipients
     */
    public function __construct(
        public int $id,
        public string $requestNumber,
        public int $blueprintId,
        public string $title,
        public string $applicationName,
        public string $vendorName,
        public ?string $targetVersion,
        public ApplicationDeploymentModel $deploymentModel,
        public ProcurementStatus $status,
        public ?string $currentStageKey,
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
        public array $blueprintSnapshot,
        public ?string $finalDecisionSummary,
        public ?string $compiledConditionsText,
        public ?int $linkedCmdbCiId,
        public ?int $linkedContractId,
        public ?int $linkedLicenseId,
        public ?int $linkedChangeTicketId,
        public ?string $finalPdfStoragePath,
        public ?string $finalPdfSha256,
        public ?DateTimeImmutable $submittedAt,
        public ?DateTimeImmutable $completedAt,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public array $completionRecipients = [],
        public ?int $slaProfileId = null,
        public ?DateTimeImmutable $slaPausedAt = null,
        public int $totalSlaPauseMinutes = 0,
        public ?int $slaTargetDays = null,
        public ?DateTimeImmutable $slaDueAt = null,
        public int $totalApplicantWaitMinutes = 0,
        public int $slaEscalationLevel = 0,
        public ?DateTimeImmutable $lastSlaEscalatedAt = null,
        public string $businessOwnerType = 'role',
        public string $businessOwnerValue = '',
        public ?int $functionalAdminUserId = null,
        public string $functionalAdminType = 'role',
        public string $functionalAdminValue = '',
        public string $technicalOwnerType = 'role',
        public string $technicalOwnerValue = '',
        public string $targetCiType = 'software',
        public ?int $replacesProcurementId = null,
        public ?string $blueprintName = null,
        public ?string $requesterName = null,
        public ?string $businessOwnerName = null,
        public ?string $functionalAdminName = null,
        public ?string $technicalOwnerName = null,
        public ?string $serviceCenterName = null,
        public ?string $replacesRequestNumber = null,
    ) {}

    public function getTotalFirstYearCost(): float
    {
        return ($this->estimatedOneTimeCost ?? 0.0) + ($this->estimatedAnnualCost ?? 0.0);
    }

    public function calculateThreeYearTco(): float
    {
        return ($this->estimatedOneTimeCost ?? 0.0) + (($this->estimatedAnnualCost ?? 0.0) * 3.0);
    }

    public function hasLinkedTransitionArtifacts(): bool
    {
        return $this->linkedCmdbCiId !== null
            || $this->linkedContractId !== null
            || $this->linkedLicenseId !== null
            || $this->linkedChangeTicketId !== null;
    }

    public function isSlaPaused(): bool
    {
        return $this->slaPausedAt !== null;
    }
}
