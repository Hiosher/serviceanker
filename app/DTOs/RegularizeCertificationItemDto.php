<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class RegularizeCertificationItemDto
{
    public function __construct(
        public int $campaignId,
        public int $itemId,
        public int $reviewerId,
        public ?string $validUntil, // Y-m-d or null for permanent
        public string $justification,
        public string $ipAddress = '127.0.0.1',
        public string $userAgent = 'CLI/Web',
    ) {}
}
