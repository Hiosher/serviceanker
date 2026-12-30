<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class AssignCiUserDto
{
    public function __construct(
        public int $ciId,
        public int $userId,
        public ?string $note = null,
        public int $actorUserId = 0,
        public string $ipAddress = '',
        public string $userAgent = '',
    ) {}
}
