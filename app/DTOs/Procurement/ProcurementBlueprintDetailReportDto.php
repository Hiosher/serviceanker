<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

final readonly class ProcurementBlueprintDetailReportDto
{
    /**
     * @param list<array{
     *     stage_key: string,
     *     stage_title: string,
     *     stage_order: int,
     *     gate_key: string,
     *     gate_title: string,
     *     gate_order: int,
     *     target_days: float|null,
     *     total_evaluations: int,
     *     compliant_count: int,
     *     overdue_count: int,
     *     compliance_rate: float,
     *     overdue_rate: float,
     *     avg_net_days: float,
     *     avg_pause_days: float,
     *     is_adhoc: bool
     * }> $gateAnalysis
     */
    public function __construct(
        public int $blueprintId,
        public string $blueprintName,
        public string $blueprintSlug,
        public ?int $targetCompletionDays,
        public int $totalRequests,
        public int $activeRequests,
        public int $completedRequests,
        public int $compliantRequests,
        public int $breachedRequests,
        public float $complianceRate,
        public float $avgCompletionWorkdays,
        public float $avgApplicantWaitWorkdays,
        public array $gateAnalysis,
    ) {}
}
