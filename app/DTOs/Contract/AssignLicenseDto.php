<?php
declare(strict_types=1);

namespace App\DTOs\Contract;

final readonly class AssignLicenseDto
{
    public function __construct(
        public int $licenseId,
        public ?int $userId = null,
        public ?int $ciItemId = null,
    ) {}
}

