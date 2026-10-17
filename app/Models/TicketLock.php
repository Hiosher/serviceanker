<?php
declare(strict_types=1);

namespace App\Models;

use App\Enums\CollisionMode;
use App\Enums\UserRole;
use DateTimeImmutable;

final readonly class TicketLock
{
    public function __construct(
        public int $ticketId,
        public int $userId,
        public string $username,
        public string $fullName,
        public UserRole $role,
        public CollisionMode $mode,
        public DateTimeImmutable $lastHeartbeatAt,
    ) {}
}
