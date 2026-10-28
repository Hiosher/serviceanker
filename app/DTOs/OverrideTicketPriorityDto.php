<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\Impact;
use App\Enums\Urgency;
use App\Enums\UserRole;

final readonly class OverrideTicketPriorityDto
{
    public function __construct(
        public int $ticketId,
        public Impact $impact,
        public Urgency $urgency,
        public string $reason,
        public int $expectedVersion,
        public int $actorUserId,
        public UserRole $actorRole,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
        public ?bool $enableSla = null,
    ) {}
}
