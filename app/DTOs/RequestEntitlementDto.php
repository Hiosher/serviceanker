<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class RequestEntitlementDto
{
    public function __construct(
        public int $requesterId,
        public ?int $targetUserId = null,
        public int $ciId = 0,
        public int $entitlementId = 0,
        public string $validityType = 'permanent', // 'permanent' | 'temporary'
        public ?string $validUntil = null, // Y-m-d
        public string $justification = '',
        public ?int $targetPositionId = null,
        public string $recipientType = 'user', // 'position' | 'user'
        public ?string $exceptionJustification = null,
        public string $ipAddress = '127.0.0.1',
        public string $userAgent = 'CLI/Web',
    ) {}
}
