<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class EndUserPositionDto
{
    public function __construct(
        public int $userId,
        public int $positionId,
        public string $effectiveDate = '', // Y-m-d, empty = today
        public string $comment = '',
    ) {}
}
