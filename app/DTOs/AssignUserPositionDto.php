<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class AssignUserPositionDto
{
    public function __construct(
        public int $userId,
        public int $positionId,
        public bool $isPrimary = true,
        public string $validFrom = '', // Y-m-d, empty = today
        public ?string $validUntil = null, // Y-m-d
    ) {}
}
