<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class ResetFailedLoginAttemptsDto
{
    public function __construct(
        public int $userId,
        public int $actorUserId,
        public string $ipAddress,
        public string $userAgent,
    ) {}
}
