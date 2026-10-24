<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\Priority;
use App\Enums\TicketStatus;
use App\Enums\TicketType;

final readonly class TicketFilterDto
{
    public function __construct(
        public ?TicketType $type = null,
        public ?TicketStatus $status = null,
        public ?Priority $priority = null,
        public ?int $requesterId = null,
        public ?int $assignedAgentId = null,
        public ?string $searchQuery = null,
        public int $limit = 100,
        public ?int $serviceCenterId = null,
        /** @var list<int>|null */
        public ?array $allowedServiceCenterIds = null,
        public int $offset = 0,
    ) {}
}
