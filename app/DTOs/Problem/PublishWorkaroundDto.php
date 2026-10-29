<?php
declare(strict_types=1);

namespace App\DTOs\Problem;

final readonly class PublishWorkaroundDto
{
    public function __construct(
        public int $problemId,
        public string $workaround,
        public bool $notifyIncidents,
        public int $actorUserId,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
