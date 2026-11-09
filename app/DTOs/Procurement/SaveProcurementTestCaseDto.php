<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

use App\Enums\ProcurementTestStatus;

final readonly class SaveProcurementTestCaseDto
{
    public function __construct(
        public ?int $id,
        public int $procurementId,
        public int $gateInstanceId,
        public int $sortOrder,
        public string $testCaseTitle,
        public ?string $expectedBehavior,
        public ProcurementTestStatus $testStatus,
        public ?string $actualResult,
        public int $actorUserId,
    ) {}
}
