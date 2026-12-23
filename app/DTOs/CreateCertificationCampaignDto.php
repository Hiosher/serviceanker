<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\IrmCampaignTriggerSource;
use App\Enums\IrmCampaignType;

final readonly class CreateCertificationCampaignDto
{
    public function __construct(
        public string $name,
        public int $ciId,
        public int $reviewerId,
        public string $deadline, // Y-m-d
        public IrmCampaignType $campaignType = IrmCampaignType::SOLL_SOLL,
        public ?int $targetSnapshotId = null,
        public IrmCampaignTriggerSource $triggerSource = IrmCampaignTriggerSource::MANUAL,
        public ?string $scheduledDueDate = null,
    ) {}
}
