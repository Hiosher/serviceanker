<?php
declare(strict_types=1);

namespace App\DTOs\Problem;

use App\Enums\Priority;

final readonly class CreateProblemDto
{
    /**
     * @param list<int> $incidentIds
     * @param list<int> $ciItemIds
     */
    public function __construct(
        public int $serviceCenterId,
        public string $title,
        public string $description,
        public Priority $priority,
        public ?int $assignedUserId,
        public int $createdByUserId,
        public array $incidentIds = [],
        public array $ciItemIds = [],
        public ?string $rootCause = null,
        public ?string $workaround = null,
    ) {}
}
