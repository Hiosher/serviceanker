<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\UserRole;

final readonly class AssignTicketDto
{
    public function __construct(
        public int $ticketId,
        public ?int $assignedAgentId,
        public int $expectedVersion,
        public int $actorUserId,
        public UserRole $actorRole,
        public string $ipAddress,
        public string $userAgent,
    ) {}
}
