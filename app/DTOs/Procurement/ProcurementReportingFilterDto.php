<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

use DateTimeImmutable;

final readonly class ProcurementReportingFilterDto
{
    public function __construct(
        public ?DateTimeImmutable $dateFrom = null,
        public ?DateTimeImmutable $dateTo = null,
        public ?int $serviceCenterId = null,
        public ?int $blueprintId = null,
        public ?string $status = null,
    ) {}
}
