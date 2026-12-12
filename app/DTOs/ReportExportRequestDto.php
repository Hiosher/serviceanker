<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\ExportFormat;
use App\Enums\ReportType;

final readonly class ReportExportRequestDto
{
    public function __construct(
        public ReportType $reportType,
        public ExportFormat $format,
        public ?string $startDate = null,
        public ?string $endDate = null,
        public int $userId = 0,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
