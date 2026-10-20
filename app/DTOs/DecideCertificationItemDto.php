<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\IrmDecision;

final readonly class DecideCertificationItemDto
{
    public function __construct(
        public int $campaignId,
        public int $itemId,
        public int $reviewerId,
        public IrmDecision $decision,
        public ?string $comment = null,
        public string $ipAddress = '127.0.0.1',
        public string $userAgent = 'CLI/Web',
    ) {}
}
