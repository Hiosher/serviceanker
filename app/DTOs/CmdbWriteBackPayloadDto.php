<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class CmdbWriteBackPayloadDto
{
    /**
     * @param array<string, mixed> $attributes
     */
    public function __construct(
        public int $ciId,
        public string $operation,
        public array $attributes,
        public ?string $comment = null,
    ) {}
}

