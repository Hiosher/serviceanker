<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class UpdateUserLocationDto
{
    public function __construct(
        public int $userId,
        public ?int $locationId,
        public int $actorUserId = 0,
        public string $ipAddress = '',
        public string $userAgent = '',
    ) {}
}
