<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class LinkBroadcastTicketDto
{
    public function __construct(
        public int $broadcastId,
        public int $ticketId,
        public int $userId,
    ) {}
}
