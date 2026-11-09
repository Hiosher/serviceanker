<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

final readonly class ProcurementTestSummaryDto
{
    /**
     * @param list<string> $blockingReasons
     */
    public function __construct(
        public int $totalCount,
        public int $passedCount,
        public int $passedWithConditionsCount,
        public int $failedCount,
        public int $pendingCount,
        public bool $isReadyForApproval,
        public array $blockingReasons = [],
    ) {}
}
