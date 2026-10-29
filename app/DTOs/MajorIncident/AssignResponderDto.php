<?php
declare(strict_types=1);

namespace App\DTOs\MajorIncident;

use App\Enums\MIMResponderRole;

final readonly class AssignResponderDto
{
    public function __construct(
        public int $majorIncidentId,
        public int $userId,
        public MIMResponderRole $role,
        public int $assignedByUserId,
    ) {}
}
