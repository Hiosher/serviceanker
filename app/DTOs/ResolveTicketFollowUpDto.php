<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\UserRole;

/**
 * Eingabe-DTO zum manuellen Erledigen oder Aufheben einer aktiven Ticket-Wiedervorlage (F-122).
 */
final readonly class ResolveTicketFollowUpDto
{
    public function __construct(
        public int $ticketId,
        public bool $asCancelled,
        public int $actorUserId,
        public UserRole $actorRole,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
