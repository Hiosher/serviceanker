<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class AiModelDto
{
    public function __construct(
        public string $name,
        public ?string $size = null,
        public ?string $modifiedAt = null,
    ) {}
}
