<?php
declare(strict_types=1);

namespace App\DTOs;

use App\Enums\UserRole;

final readonly class ResetFailedLoginAttemptsDto
{
    /**
     * @param list<string> $actorPermissions
     */
    public function __construct(
        public int $userId,
        public int $actorUserId,
        public string $ipAddress,
        public string $userAgent,
        public ?UserRole $actorBaseRole = null,
        public array $actorPermissions = [],
    ) {}
}
