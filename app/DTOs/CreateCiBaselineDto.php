<?php
declare(strict_types=1);

namespace App\DTOs;

final readonly class CreateCiBaselineDto
{
    /**
     * @param list<int> $ciIds
     */
    public function __construct(
        public string $name,
        public ?string $description = null,
        public ?int $serviceCiId = null,
        public array $ciIds = [],
    ) {}
}

