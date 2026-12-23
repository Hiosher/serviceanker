<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class ProcessUserDepartureDto
{
    public function __construct(
        public int $userId,
        public bool $deactivateAccount = true,
        public string $effectiveDate = '', // Y-m-d, empty = today
        public string $comment = '',
    ) {}
}
