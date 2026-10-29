<?php
declare(strict_types=1);

namespace App\DTOs\MajorIncident;

final readonly class CloseMajorIncidentDto
{
    public function __construct(
        public int $majorIncidentId,
        public int $userId,
        public string $pirSummary,
        public bool $closeBasisTicket = false,
    ) {}
}
