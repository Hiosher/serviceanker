<?php
declare(strict_types=1);

namespace App\DTOs\Procurement;

use DateTimeImmutable;

final readonly class RequestClarificationDto
{
    public function __construct(
        public int $procurementId,
        public int $gateInstanceId,
        public int $actorUserId,
        public string $question,
        public ?int $targetUserId = null,
        public ?DateTimeImmutable $dueAt = null,
    ) {}
}
