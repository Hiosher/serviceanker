<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\UserRole;

/**
 * DTO zum Hinzufügen eines aktiven Mitmelders (Co-Requester) an einem Ticket (F-114).
 */
final readonly class AddTicketCoRequesterDto
{
    public function __construct(
        public int $ticketId,
        public int $targetUserId,
        public int $actorUserId,
        public UserRole $actorRole,
        public bool $confidentialAcknowledged = false,
        public string $ipAddress = '127.0.0.1',
        public string $userAgent = '',
    ) {}
}
