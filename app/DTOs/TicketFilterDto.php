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
        public ?string $sortBy = 'updated_at',
        public string $sortOrder = 'desc',
        public ?string $activityFilter = null,
        public ?int $viewerUserId = null,
        /** @var 'open'|'pending'|null */
        public ?string $statusGroup = null,
        public bool $onlyUnassigned = false,
        /** @var 'collaborations'|'pending_approvals'|null */
        public ?string $involvementFilter = null,
        /** @var list<int> */
        public array $extraVisibleTicketIds = [],
        /** @var list<int>|null */
        public ?array $onlyTicketIds = null,
        public bool $isRequesterPerspective = false,
        public bool $hideScheduledFollowUps = false,
        /** @var 'mine'|'center'|null */
        public ?string $followUpScope = null,
    ) {}
}
