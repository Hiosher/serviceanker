<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class DeactivateUserDto
{
    public function __construct(
        public int $userId,
        public bool $deactivate,
        public ?int $reassignTicketsToUserId,
        public int $actorUserId,
        public string $ipAddress,
        public string $userAgent,
    ) {}
}
