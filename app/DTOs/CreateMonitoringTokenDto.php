<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class CreateMonitoringTokenDto
{
    public function __construct(
        public string $name,
        public ?int $defaultServiceCenterId = null,
        public bool $isActive = true,
    ) {}
}
