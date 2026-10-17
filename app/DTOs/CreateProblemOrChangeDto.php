<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\Impact;
use App\Enums\TicketType;
use App\Enums\Urgency;

final readonly class CreateProblemOrChangeDto
{
    /**
     * @param list<int>|null $affectedCiIds
     * @param array<string, mixed>|null $customFields
     */
    public function __construct(
        public TicketType $type, // PROBLEM or CHANGE
        public string $title,
        public string $description,
        public string $category,
        public Impact $impact,
        public Urgency $urgency,
        public int $creatorId,
        public ?array $affectedCiIds = null,
        public ?array $customFields = null,
        public ?int $serviceCenterId = null,
    ) {}
}
