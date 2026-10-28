<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class KpiDashboardDto
{
    /**
     * @param array<string, int> $backlogByPriority
     * @param array<string, int> $backlogByStatus
     * @param array<string, int> $volumeByType
     */
    public function __construct(
        public float $mttrHours,
        public int $mttrMinutes,
        public float $firstContactResolutionRatePercent,
        public float $slaComplianceRatePercent,
        public int $totalResolvedTickets,
        public int $totalBreachedTickets,
        public int $totalOpenBacklog,
        public array $backlogByPriority,
        public array $backlogByStatus,
        public array $volumeByType,
        public int $slaExemptTickets = 0,
        public float $slaExemptPercentage = 0.0,
    ) {}
}
