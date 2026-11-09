<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

final readonly class RestartProcurementFromRejectedDto
{
    public function __construct(
        public int $sourceProcurementId,
        public int $actorUserId,
    ) {}
}
