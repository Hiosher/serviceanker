<?php
declare(strict_types=1);

namespace App\DTOs\Problem;

final readonly class ResolveProblemDto
{
    public function __construct(
        public int $problemId,
        public string $resolution,
        public bool $closeLinkedIncidents,
        public int $actorUserId,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
