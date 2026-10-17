<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class LinkMasterTicketDto
{
    public function __construct(
        public int $childTicketId,
        public int $masterTicketId,
        public int $userId,
    ) {}
}
