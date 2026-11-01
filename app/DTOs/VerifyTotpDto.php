<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class VerifyTotpDto
{
    public function __construct(
        public int $userId,
        public string $code,
    ) {}
}

