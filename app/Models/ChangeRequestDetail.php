<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ChangeCategory;
use App\Enums\ChangeOutcome;
use App\Enums\ChangePhase;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use DateTimeImmutable;

/**
 * Fachliche Change-Spezifika (1:1 verknüpft mit einem Ticket vom Typ CHANGE).
 */
final readonly class ChangeRequestDetail
{
    public function __construct(
        public int $ticketId,
        public ChangeCategory $changeCategory,
        public ChangeTargetType $targetType,
        public ?int $deploymentTypeId,
        public ?string $deploymentTypeName,
        public ?string $deploymentTypeIcon,
        public ChangeRiskLevel $riskLevel,
        public ChangePhase $changePhase,
        public bool $isEmergencyFastTrack,
        public ?string $emergencyJustification,
        public DateTimeImmutable $plannedStartAt,
        public DateTimeImmutable $plannedEndAt,
        public ?DateTimeImmutable $actualStartAt,
        public ?DateTimeImmutable $actualEndAt,
        public bool $requiresDowntime,
        public int $estimatedDowntimeMinutes,
        public string $implementationPlan,
        public string $rollbackPlan,
        public ?string $testPlan,
        public ?string $communicationPlan,
        public bool $publishMaintenanceWindow,
        public ?int $monitoredServiceId,
        public ?string $monitoredServiceName,
        public ?int $broadcastId,
        public ?int $relatedProblemTicketId,
        public ?string $relatedProblemTicketNumber,
        public ?int $relatedKnownErrorId,
        public ?string $relatedKnownErrorTitle,
        public ?string $pirSummary,
        public ?ChangeOutcome $outcome,
        public ?int $pirCompletedByUserId,
        public ?string $pirCompletedByUserName,
        public ?DateTimeImmutable $pirCompletedAt,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}

    public function targetsCmdbAssets(): bool
    {
        return $this->targetType === ChangeTargetType::CMDB_ASSETS;
    }

    public function targetsDeploymentType(): bool
    {
        return $this->targetType === ChangeTargetType::DEPLOYMENT_TYPE;
    }
}
