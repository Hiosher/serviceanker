<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class SmartSearchRequestDto
{
    public function __construct(
        public string $query,
        public ?int $serviceCenterId = null,
        public ?int $userId = null,
        public int $limitKb = 4,
        public int $limitServices = 4,
    ) {}
}
