<?php
declare(strict_types=1);

namespace App\DTOs\Csat;

use DateTimeImmutable;

/**
 * Filterkriterien für CSAT-Auswertungen und Dashboards (F-008).
 */
final readonly class CsatReportFilterDto
{
    public function __construct(
        public ?DateTimeImmutable $dateFrom = null,
        public ?DateTimeImmutable $dateTo = null,
        public ?int $serviceCenterId = null,
        public ?int $agentId = null,
        public ?int $catalogItemId = null,
        public ?int $rating = null,
    ) {}
}
