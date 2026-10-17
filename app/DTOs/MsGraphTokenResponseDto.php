<?php

declare(strict_types=1);

namespace App\DTOs;

use DateTimeImmutable;

final readonly class MsGraphTokenResponseDto
{
    public function __construct(
        public string $accessToken,
        public int $expiresInSeconds,
        public DateTimeImmutable $expiresAtUtc,
    ) {}
}
