<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class MoveUserPositionDto
{
    public function __construct(
        public int $userId,
        public int $oldPositionId,
        public int $newPositionId,
        public bool $isPrimary = true,
        public string $effectiveDate = '', // Y-m-d, empty = today
        public string $comment = '',
    ) {}
}
