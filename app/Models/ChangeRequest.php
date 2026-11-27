<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\ChangeCategory;
use App\Enums\ChangeOutcome;
use App\Enums\ChangePhase;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\Impact;
use App\Enums\Priority;
use App\Enums\Urgency;
use DateTimeImmutable;

/**
 * Eigenständige Change-Request-Entität (RfC, F-071).
 */
final readonly class ChangeRequest
{
    /**
     * @param array<string, mixed>|null $customFields
     */
    public function __construct(
        public int $id,
        public string $changeNumber,
        public ?int $templateId,
        public ?int $serviceCenterId,
        public int $requesterId,
        public ?int $assignedUserId,
        public string $title,
        public string $description,
        public ChangeCategory $changeCategory,
        public ChangeTargetType $targetType,
        public ?int $deploymentTypeId,
        public ChangeRiskLevel $riskLevel,
        public Impact $impact,
        public Urgency $urgency,
        public Priority $priority,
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
        public ?array $customFields,
        public bool $publishMaintenanceWindow,
        public ?int $monitoredServiceId,
        public ?int $broadcastId,
        public ?int $relatedProblemId,
        public ?int $relatedKnownErrorId,
        public ?string $pirSummary,
        public ?ChangeOutcome $outcome,
        public ?int $pirCompletedByUserId,
        public ?DateTimeImmutable $pirCompletedAt,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?string $templateName = null,
        public ?string $serviceCenterName = null,
        public ?string $requesterName = null,
        public ?string $requesterEmail = null,
        public ?string $assignedUserName = null,
        public ?string $deploymentTypeName = null,
        public ?string $deploymentTypeIcon = null,
        public ?string $monitoredServiceName = null,
        public ?string $relatedProblemNumber = null,
        public ?string $relatedKnownErrorTitle = null,
        public ?string $pirCompletedByUserName = null,
        public int $affectedCiCount = 0,
    ) {}

    public function targetsCmdbAssets(): bool
    {
        return $this->targetType === ChangeTargetType::CMDB_ASSETS;
    }

    public function targetsDeploymentType(): bool
    {
        return $this->targetType === ChangeTargetType::DEPLOYMENT_TYPE;
    }

    public function isTerminal(): bool
    {
        return $this->changePhase->isTerminal();
    }
}
