<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class CreateOrgPositionDto
{
    public function __construct(
        public string $name,
        public string $code,
        public ?string $description = null,
        public ?string $department = null,
        public ?int $supervisorPositionId = null,
        public bool $isActive = true,
    ) {}
}
