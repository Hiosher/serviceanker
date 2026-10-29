<?php
declare(strict_types=1);

namespace App\DTOs\MajorIncident;

use App\Enums\MajorIncidentStatus;

final readonly class UpdateMajorIncidentStatusDto
{
    public function __construct(
        public int $majorIncidentId,
        public MajorIncidentStatus $newStatus,
        public int $userId,
        public ?string $note = null,
    ) {}
}
