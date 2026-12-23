<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\IrmCampaignType;
use App\Enums\IrmCertificationInterval;

final readonly class SaveCertificationScheduleDto
{
    public function __construct(
        public int $ciId,
        public IrmCertificationInterval $intervalType,
        public IrmCampaignType $campaignType = IrmCampaignType::SOLL_SOLL,
        public ?string $nextDueDate = null,
        public ?int $defaultReviewerId = null,
        public ?int $deadlineDaysOverride = null,
        public bool $autoStartOnFreshSnapshot = true,
        public ?string $changeReason = null,
    ) {}
}
