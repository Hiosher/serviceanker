<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

final readonly class ReopenGateDto
{
    public function __construct(
        public int $procurementId,
        public int $gateInstanceId,
        public int $actorUserId,
        public string $reason,
    ) {}
}
