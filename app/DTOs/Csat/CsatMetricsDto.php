<?php
declare(strict_types=1);

namespace App\DTOs\Csat;

/**
 * Aggregierte Metriken und KPI-Kennzahlen für CSAT-Reporting (F-008).
 */
final readonly class CsatMetricsDto
{
    /**
     * @param array<int, int> $ratingBreakdown [1 => count, 2 => count, 3 => count, 4 => count, 5 => count]
     */
    public function __construct(
        public int $totalInvitations,
        public int $totalResponses,
        public float $responseRatePercent,
        public float $averageRating,
        public float $positiveRatePercent,
        public float $netCsatScore,
        public array $ratingBreakdown = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0],
    ) {}
}
