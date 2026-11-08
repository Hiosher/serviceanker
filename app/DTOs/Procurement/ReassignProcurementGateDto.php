<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

final readonly class ReassignProcurementGateDto
{
    public function __construct(
        public int $procurementId,
        public int $gateInstanceId,
        public int $actorUserId,
        public string $assigneeType,
        public string $assigneeValue,
        public ?string $reason = null,
        public bool $hasGlobalAssignPermission = false,
    ) {}
}
