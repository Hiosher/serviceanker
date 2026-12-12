<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\TicketCollaborationTargetType;

/**
 * Typisiertes DTO zum Hinzuziehen eines Zuarbeiters/Beteiligten an einem Ticket (F-077).
 */
final readonly class AddTicketCollaborationDto
{
    public function __construct(
        public int $ticketId,
        public TicketCollaborationTargetType $targetType,
        public string $requestNote,
        public int $actorUserId,
        public ?int $targetUserId = null,
        public ?int $targetCustomGroupId = null,
        public ?string $targetLdapGroupName = null,
        public ?int $targetPositionId = null,
        public ?int $targetServiceCenterId = null,
        public bool $confidentialAcknowledged = false,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
