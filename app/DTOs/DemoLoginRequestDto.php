<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class DemoLoginRequestDto
{
    public function __construct(
        public string $roleUsername,
        public ?int $actorUserId,
        public string $ipAddress,
        public string $userAgent,
        public bool $isRoleSwitch = false,
    ) {}
}
