<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

final readonly class DelegateProcurementTestGateDto
{
    public function __construct(
        public int $procurementId,
        public int $gateInstanceId,
        public string $assigneeType,
        public string $assigneeValue,
        public ?string $reason,
        public int $actorUserId,
    ) {}
}
