<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class RequestEntitlementDto
{
    public function __construct(
        public int $requesterId,
        public int $targetUserId,
        public int $ciId,
        public int $entitlementId,
        public string $validityType, // 'permanent' | 'temporary'
        public ?string $validUntil, // Y-m-d
        public string $justification,
        public string $ipAddress = '127.0.0.1',
        public string $userAgent = 'CLI/Web',
    ) {}
}
