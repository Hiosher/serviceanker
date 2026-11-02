<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class SaveUserDeputyDto
{
    public function __construct(
        public int $userId,
        public int $deputyUserId,
        public ?string $validFrom = null,
        public ?string $validUntil = null,
        public bool $isActive = true,
    ) {}
}

