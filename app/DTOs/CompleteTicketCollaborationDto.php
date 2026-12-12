<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * Typisiertes DTO zum Abschließen einer Ticket-Zuarbeit (F-077).
 */
final readonly class CompleteTicketCollaborationDto
{
    public function __construct(
        public int $ticketId,
        public int $collaborationId,
        public ?string $completionNote,
        public int $actorUserId,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
