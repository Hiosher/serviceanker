<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

final readonly class AddProcurementCommentDto
{
    public function __construct(
        public int $procurementId,
        public ?int $gateInstanceId,
        public int $userId,
        public string $commentType,
        public bool $isInternal,
        public string $body,
    ) {}
}

