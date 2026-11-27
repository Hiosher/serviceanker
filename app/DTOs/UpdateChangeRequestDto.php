<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ChangeCategory;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\Impact;
use App\Enums\Urgency;
use DateTimeImmutable;

final readonly class UpdateChangeRequestDto
{
    /**
     * @param list<int> $affectedCiIds
     */
    public function __construct(
        public int $changeId,
        public int $actorUserId,
        public string $title,
        public string $description,
        public ChangeCategory $changeCategory,
        public ChangeTargetType $targetType,
        public array $affectedCiIds,
        public ?int $deploymentTypeId,
        public ChangeRiskLevel $riskLevel,
        public Impact $impact,
        public Urgency $urgency,
        public DateTimeImmutable $plannedStartAt,
        public DateTimeImmutable $plannedEndAt,
        public bool $requiresDowntime,
        public int $estimatedDowntimeMinutes,
        public string $implementationPlan,
        public string $rollbackPlan,
        public ?string $testPlan = null,
        public ?string $communicationPlan = null,
        public ?int $serviceCenterId = null,
        public ?int $assignedUserId = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
