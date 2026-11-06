<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class CreateCiChangeAttributeDto
{
    public function __construct(
        public int $changeId,
        public int $ciId,
        public string $attributeKey,
        public string $plannedValue,
    ) {}
}

