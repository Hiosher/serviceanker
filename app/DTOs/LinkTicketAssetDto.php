<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class LinkTicketAssetDto
{
    public function __construct(
        public int $ticketId,
        public int $ciId,
        public string $impactType,
        public int $userId,
    ) {}
}
