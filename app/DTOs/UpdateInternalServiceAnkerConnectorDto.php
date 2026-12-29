<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class UpdateInternalServiceAnkerConnectorDto
{
    public function __construct(
        public int $id,
        public string $name,
        public ?int $ciId,
        public bool $isActive,
    ) {}
}
