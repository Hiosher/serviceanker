<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class UnassignCiUserDto
{
    public function __construct(
        public int $ciId,
        public ?string $note = null,
        public int $actorUserId = 0,
        public string $ipAddress = '',
        public string $userAgent = '',
    ) {}
}
