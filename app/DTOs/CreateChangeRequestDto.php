<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ChangeCategory;
use App\Enums\ChangeRiskLevel;
use App\Enums\ChangeTargetType;
use App\Enums\Impact;
use App\Enums\Urgency;
use DateTimeImmutable;

final readonly class CreateChangeRequestDto
{
    /**
     * @param list<int> $affectedCiIds
     * @param array<string, mixed>|null $customFields
     * @param array{name: string, tmp_name: string, size: int, error: int}|UploadedFileDto|null $uploadedFile
     */
    public function __construct(
        public int $requesterId,
        public string $requesterRoleSlug,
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
        public bool $isEmergencyFastTrack = false,
        public ?string $emergencyJustification = null,
        public bool $publishMaintenanceWindow = false,
        public ?int $monitoredServiceId = null,
        public ?int $relatedProblemId = null,
        public ?int $relatedKnownErrorId = null,
        public ?int $templateId = null,
        public ?array $customFields = null,
        public array|UploadedFileDto|null $uploadedFile = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
        public ?int $serviceCenterId = 1,
        public bool $saveAsDraft = false,
        public ?int $initialLinkedTicketId = null,
    ) {}
}
