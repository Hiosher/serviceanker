<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

use DateTimeImmutable;

final readonly class ProcurementReportingFilterDto
{
    /**
     * @param list<int>|null $allowedServiceCenterIds
     */
    public function __construct(
        public ?DateTimeImmutable $dateFrom = null,
        public ?DateTimeImmutable $dateTo = null,
        public ?int $serviceCenterId = null,
        public ?int $blueprintId = null,
        public ?string $status = null,
        public ?array $allowedServiceCenterIds = null,
    ) {}
}
