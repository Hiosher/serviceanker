<?php
declare(strict_types=1);

namespace App\DTOs;

/**
 * Data Transfer Object zum Anwenden eines KEDB-Workarounds auf ein Ticket.
 */
final readonly class ApplyWorkaroundDto
{
    public function __construct(
        public int $ticketId,
        public int $knownErrorId,
        public int $agentId,
        public bool $addPublicComment = false,
    ) {}
}
