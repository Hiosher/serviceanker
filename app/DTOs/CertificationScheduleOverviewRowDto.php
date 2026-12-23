<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\IrmScheduleComplianceStatus;
use App\Models\ConfigurationItem;
use App\Models\IrmCertificationCampaign;
use App\Models\IrmCertificationSchedule;
use App\Models\IrmTargetSystemSnapshot;

final readonly class CertificationScheduleOverviewRowDto
{
    /**
     * @param array<string, string> $suggestedDatesByInterval
     */
    public function __construct(
        public ConfigurationItem $ci,
        public ?IrmCertificationSchedule $schedule,
        public IrmScheduleComplianceStatus $complianceStatus,
        public int $activeEntitlementCount,
        public ?IrmCertificationCampaign $activeCampaign,
        public ?IrmCertificationCampaign $latestCompletedCampaign,
        public ?IrmTargetSystemSnapshot $latestSnapshot,
        public bool $hasFreshSnapshot,
        public ?int $effectiveReviewerId,
        public ?string $effectiveReviewerName,
        public string $effectiveReviewerSource,
        public int $effectiveDeadlineDays,
        public string $suggestedInitialDueDate,
        public bool $canEdit,
        public bool $canQuickStart,
        public ?string $blockerMessage = null,
        public array $suggestedDatesByInterval = [],
    ) {}
}
