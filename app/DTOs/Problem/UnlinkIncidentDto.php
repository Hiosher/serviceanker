<?php
declare(strict_types=1);

namespace App\DTOs\Problem;

final readonly class UnlinkIncidentDto
{
    public function __construct(
        public int $problemId,
        public int $incidentId,
        public int $actorUserId,
    ) {}
}
