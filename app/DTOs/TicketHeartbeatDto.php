<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\CollisionMode;

final readonly class TicketHeartbeatDto
{
    public function __construct(
        public int $ticketId,
        public int $userId,
        public CollisionMode $mode,
        public int $clientVersion,
    ) {}
}
