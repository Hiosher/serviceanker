<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

final readonly class ProcurementKpiSummaryDto
{
    /**
     * @param list<array{blueprint_id: int, blueprint_name: string, total: int, compliant: int, breached: int, compliance_rate: float, avg_duration_days: float}> $blueprintMetrics
     * @param list<array{gate_key: string, gate_title: string, assignee_value: string, total_evaluations: int, overdue_count: int, overdue_rate: float, avg_net_days: float}> $gateBottlenecks
     * @param list<array<string, mixed>> $recentOverdueRequests
     */
    public function __construct(
        public int $totalRequests,
        public int $activeRequests,
        public int $completedRequests,
        public int $breachedRequests,
        public float $overallComplianceRate,
        public float $avgCompletionWorkdays,
        public float $avgApplicantWaitWorkdays,
        public array $blueprintMetrics,
        public array $gateBottlenecks,
        public array $recentOverdueRequests,
    ) {}
}
