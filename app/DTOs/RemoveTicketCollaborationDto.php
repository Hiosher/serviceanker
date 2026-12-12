<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * Typisiertes DTO zum Entfernen einer Ticket-Beteiligung inkl. sofortigem Zugriffsentzug (F-077).
 */
final readonly class RemoveTicketCollaborationDto
{
    public function __construct(
        public int $ticketId,
        public int $collaborationId,
        public ?string $removalReason,
        public int $actorUserId,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
