<?php
declare(strict_types=1);

namespace App\DTOs\Scim;

use DateTimeImmutable;

final readonly class CreateScimTokenDto
{
    public function __construct(
        public string $name,
        public ?DateTimeImmutable $expiresAt,
        public int $actorUserId,
    ) {}
}

